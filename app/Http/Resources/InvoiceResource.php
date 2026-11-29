<?php

namespace App\Http\Resources;

use App\Models\Invoice;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Los importes salen como texto con 2 decimales ("1210.00") y también en
 * centavos, para que ningún cliente de la API tenga que usar números con coma flotante.
 *
 * @mixin Invoice
 */
class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'number' => $this->number === null ? null : str_pad((string) $this->number, 8, '0', STR_PAD_LEFT),
            'status' => $this->status->value,
            'issued_at' => $this->issued_at?->toDateString(),
            'due_at' => $this->due_at?->toDateString(),
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'subtotal' => Money::format($this->subtotal_cents),
            'tax' => Money::format($this->tax_cents),
            'total' => Money::format($this->total_cents),
            'total_cents' => $this->total_cents,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit_price' => Money::format($item->unit_price_cents),
                'tax_rate' => $item->tax_rate,
                'subtotal' => Money::format($item->subtotal_cents),
                'tax' => Money::format($item->tax_cents),
                'total' => Money::format($item->total_cents),
            ])),
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn ($payment) => [
                'provider' => $payment->provider,
                'status' => $payment->status,
                'amount' => Money::format($payment->amount_cents),
            ])),
        ];
    }
}
