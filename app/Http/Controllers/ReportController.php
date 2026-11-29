<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    /**
     * Ventas por mes e IVA débito fiscal por alícuota, entre dos fechas.
     * Cuenta las facturas emitidas y pagadas (no los borradores ni las anuladas).
     */
    public function sales(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);

        $invoices = Invoice::with('items')
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Paid])
            ->whereBetween('issued_at', [$data['from'], $data['to']])
            ->get();

        $months = [];
        $taxByRate = [];
        foreach ($invoices as $invoice) {
            $month = $invoice->issued_at->format('Y-m');
            $months[$month] ??= ['invoices' => 0, 'subtotal' => 0, 'tax' => 0, 'total' => 0, 'collected' => 0, 'pending' => 0];
            $months[$month]['invoices']++;
            $months[$month]['subtotal'] += $invoice->subtotal_cents;
            $months[$month]['tax'] += $invoice->tax_cents;
            $months[$month]['total'] += $invoice->total_cents;
            $months[$month][$invoice->status === InvoiceStatus::Paid ? 'collected' : 'pending'] += $invoice->total_cents;

            foreach ($invoice->items as $item) {
                $rate = rtrim(rtrim((string) $item->tax_rate, '0'), '.');
                $taxByRate[$rate] ??= ['base' => 0, 'tax' => 0];
                $taxByRate[$rate]['base'] += $item->subtotal_cents;
                $taxByRate[$rate]['tax'] += $item->tax_cents;
            }
        }
        ksort($months);
        ksort($taxByRate, SORT_NUMERIC);

        $format = fn (array $row) => array_map(fn ($v) => is_int($v) ? Money::format($v) : $v, $row);

        return response()->json([
            'from' => $data['from'],
            'to' => $data['to'],
            'by_month' => collect($months)->map(fn ($row, $month) => ['month' => $month, 'invoices' => $row['invoices']] + $format(array_diff_key($row, ['invoices' => 1])))->values(),
            'vat_by_rate' => collect($taxByRate)->map(fn ($row, $rate) => ['rate' => (string) $rate] + $format($row))->values(),
        ]);
    }
}
