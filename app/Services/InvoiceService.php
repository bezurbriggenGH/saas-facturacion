<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Exceptions\InvoiceStateException;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Payments\GatewayPayment;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reglas de negocio de las facturas. Todas las operaciones corren en una
 * transacción y dejan registro en la auditoría.
 */
class InvoiceService
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  list<array{description: string, quantity: string|int|float, unit_price: string|int|float, tax_rate: string|int|float}>  $items
     */
    public function createDraft(User $user, Customer $customer, array $items, ?string $dueAt = null): Invoice
    {
        return DB::transaction(function () use ($user, $customer, $items, $dueAt) {
            $invoice = Invoice::create([
                'uuid' => (string) Str::uuid(),
                'customer_id' => $customer->id,
                'created_by' => $user->id,
                'status' => InvoiceStatus::Draft,
                'due_at' => $dueAt,
            ]);

            $this->replaceItems($invoice, $items);
            $this->audit->log($user, 'invoice.created', $invoice, ['total' => Money::format($invoice->total_cents)]);

            return $invoice;
        });
    }

    /**
     * @param  list<array{description: string, quantity: string|int|float, unit_price: string|int|float, tax_rate: string|int|float}>  $items
     */
    public function updateDraft(User $user, Invoice $invoice, Customer $customer, array $items, ?string $dueAt = null): Invoice
    {
        $this->ensureStatus($invoice, InvoiceStatus::Draft, 'Solo se puede modificar una factura en borrador.');

        return DB::transaction(function () use ($user, $invoice, $customer, $items, $dueAt) {
            $invoice->update(['customer_id' => $customer->id, 'due_at' => $dueAt]);
            $this->replaceItems($invoice, $items);
            $this->audit->log($user, 'invoice.updated', $invoice, ['total' => Money::format($invoice->total_cents)]);

            return $invoice;
        });
    }

    /** Emite la factura: le asigna el próximo número de la empresa y la deja lista para cobrar. */
    public function issue(User $user, Invoice $invoice): Invoice
    {
        $this->ensureStatus($invoice, InvoiceStatus::Draft, 'Solo se puede emitir una factura en borrador.');

        if ($invoice->total_cents <= 0) {
            throw new InvoiceStateException('No se puede emitir una factura sin importe.');
        }

        return DB::transaction(function () use ($user, $invoice) {
            // El filtro por empresa hace que la numeración sea correlativa dentro de cada empresa.
            // lockForUpdate evita que dos emisiones simultáneas tomen el mismo número (MySQL/PostgreSQL).
            $next = (int) Invoice::query()->whereNotNull('number')->lockForUpdate()->max('number') + 1;

            $invoice->update([
                'number' => $next,
                'status' => InvoiceStatus::Issued,
                'issued_at' => now()->toDateString(),
            ]);
            $this->audit->log($user, 'invoice.issued', $invoice, ['number' => $next]);

            return $invoice;
        });
    }

    public function void(User $user, Invoice $invoice, string $reason): Invoice
    {
        if ($invoice->status === InvoiceStatus::Paid) {
            throw new InvoiceStateException('Una factura pagada no se anula: corresponde una nota de crédito.');
        }
        $this->ensureStatus($invoice, InvoiceStatus::Issued, 'Solo se puede anular una factura emitida.');

        return DB::transaction(function () use ($user, $invoice, $reason) {
            $invoice->update(['status' => InvoiceStatus::Void]);
            $this->audit->log($user, 'invoice.voided', $invoice, ['reason' => $reason]);

            return $invoice;
        });
    }

    /**
     * Registra un pago informado por la pasarela. Solo marca la factura como
     * pagada si el pago está aprobado y el monto coincide exactamente.
     *
     * @return string resultado, para dejarlo en el registro del webhook
     */
    public function registerPayment(Invoice $invoice, string $provider, GatewayPayment $payment): string
    {
        return DB::transaction(function () use ($invoice, $provider, $payment) {
            Payment::updateOrCreate(
                ['provider' => $provider, 'provider_payment_id' => $payment->id],
                [
                    'tenant_id' => $invoice->tenant_id,
                    'invoice_id' => $invoice->id,
                    'status' => $payment->status,
                    'amount_cents' => $payment->amountCents,
                ],
            );

            $data = ['payment_id' => $payment->id, 'amount' => Money::format($payment->amountCents), 'provider' => $provider];

            if ($payment->status !== 'approved') {
                $this->audit->log(null, 'payment.'.$payment->status, $invoice, $data);

                return 'payment_'.$payment->status;
            }

            if ($invoice->status === InvoiceStatus::Paid) {
                return 'already_paid';
            }

            if ($invoice->status !== InvoiceStatus::Issued) {
                $this->audit->log(null, 'payment.invoice_not_payable', $invoice, $data + ['status' => $invoice->status->value]);

                return 'invoice_not_payable';
            }

            if ($payment->amountCents !== $invoice->total_cents) {
                $this->audit->log(null, 'payment.amount_mismatch', $invoice, $data + ['expected' => Money::format($invoice->total_cents)]);

                return 'amount_mismatch';
            }

            $invoice->update(['status' => InvoiceStatus::Paid]);
            $this->audit->log(null, 'invoice.paid', $invoice, $data);

            return 'paid';
        });
    }

    /**
     * @param  list<array{description: string, quantity: string|int|float, unit_price: string|int|float, tax_rate: string|int|float}>  $items
     */
    private function replaceItems(Invoice $invoice, array $items): void
    {
        $invoice->items()->delete();

        $lines = [];
        foreach ($items as $item) {
            $unitPriceCents = Money::toCents($item['unit_price']);
            $line = InvoiceCalculator::line($item['quantity'], $unitPriceCents, $item['tax_rate']);

            $invoice->items()->create([
                'description' => $item['description'],
                'quantity' => Money::decimalString($item['quantity']),
                'unit_price_cents' => $unitPriceCents,
                'tax_rate' => Money::decimalString($item['tax_rate']),
                ...$line,
            ]);
            $lines[] = $line;
        }

        $invoice->update(InvoiceCalculator::totals($lines));
    }

    private function ensureStatus(Invoice $invoice, InvoiceStatus $expected, string $message): void
    {
        if ($invoice->status !== $expected) {
            throw new InvoiceStateException($message);
        }
    }
}
