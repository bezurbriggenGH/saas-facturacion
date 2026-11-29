<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Http\Resources\InvoiceResource;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Payments\GatewayFactory;
use App\Services\InvoiceCalculator;
use App\Services\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
{
    public function __construct(private InvoiceService $invoices) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', Rule::enum(InvoiceStatus::class)]]);

        $invoices = Invoice::with('customer')
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->latest('id')
            ->paginate(25);

        return InvoiceResource::collection($invoices);
    }

    public function store(Request $request): JsonResponse
    {
        [$customer, $items, $dueAt] = $this->validated($request);

        $invoice = $this->invoices->createDraft($request->user(), $customer, $items, $dueAt);

        return (new InvoiceResource($this->loaded($invoice)))->response()->setStatusCode(201);
    }

    public function show(int $invoice): InvoiceResource
    {
        return new InvoiceResource($this->loaded(Invoice::findOrFail($invoice)));
    }

    public function update(Request $request, int $invoice): InvoiceResource
    {
        $model = Invoice::findOrFail($invoice);
        [$customer, $items, $dueAt] = $this->validated($request);

        $this->invoices->updateDraft($request->user(), $model, $customer, $items, $dueAt);

        return new InvoiceResource($this->loaded($model));
    }

    public function issue(Request $request, int $invoice): InvoiceResource
    {
        $model = $this->invoices->issue($request->user(), Invoice::findOrFail($invoice));

        return new InvoiceResource($this->loaded($model));
    }

    public function void(Request $request, int $invoice): InvoiceResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $model = $this->invoices->void($request->user(), Invoice::findOrFail($invoice), $data['reason']);

        return new InvoiceResource($this->loaded($model));
    }

    /** Genera el link de pago de una factura emitida. */
    public function checkout(Request $request, int $invoice, GatewayFactory $gateways): JsonResponse
    {
        $model = Invoice::findOrFail($invoice);
        if ($model->status !== InvoiceStatus::Issued) {
            return response()->json(['message' => 'Solo se puede cobrar una factura emitida y no pagada.'], 409);
        }

        $tenant = Tenant::findOrFail($model->tenant_id);
        $gateway = $gateways->forTenant($tenant);
        $url = $gateway->createCheckout($model, route('webhooks.mercadopago', ['tenant' => $tenant->id]));

        return response()->json(['provider' => $gateway->name(), 'checkout_url' => $url]);
    }

    /** Historial de la factura: quién hizo qué y cuándo. */
    public function audit(int $invoice): JsonResponse
    {
        $logs = Invoice::findOrFail($invoice)->auditLogs()->with('user:id,name')->orderBy('id')->get()
            ->map(fn ($log) => [
                'action' => $log->action,
                'user' => $log->user?->name ?? 'sistema',
                'data' => $log->data,
                'at' => $log->created_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $logs]);
    }

    /**
     * @return array{0: Customer, 1: list<array<string, mixed>>, 2: ?string}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer'],
            'due_at' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:1000000'],
            'items.*.unit_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999'],
            'items.*.tax_rate' => ['required', Rule::in(InvoiceCalculator::TAX_RATES)],
        ]);

        // El filtro por empresa hace que un cliente de otra empresa "no exista".
        $customer = Customer::find($data['customer_id']);
        if ($customer === null) {
            throw ValidationException::withMessages(['customer_id' => 'El cliente no existe.']);
        }

        return [$customer, array_values($data['items']), $data['due_at'] ?? null];
    }

    private function loaded(Invoice $invoice): Invoice
    {
        return $invoice->load(['customer', 'items', 'payments']);
    }
}
