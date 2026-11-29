<?php

namespace Tests\Feature;

use App\Enums\Role;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReportTest extends TestCase
{
    #[Test]
    public function resume_ventas_del_mes_e_iva_por_alicuota_sin_borradores_ni_anuladas(): void
    {
        $user = $this->userWithRole(Role::Admin);
        $this->createIssued($user, [
            ['description' => 'A', 'quantity' => 1, 'unit_price' => '1000', 'tax_rate' => '21'],
            ['description' => 'B', 'quantity' => 1, 'unit_price' => '100', 'tax_rate' => '10.5'],
        ]);
        $this->createDraft($user); // no cuenta
        $voided = $this->createIssued($user);
        $this->postJson("/api/invoices/{$voided}/void", ['reason' => 'x'])->assertOk(); // no cuenta

        $month = now()->format('Y-m');
        $report = $this->getJson('/api/reports/sales?from='.now()->startOfMonth()->toDateString().'&to='.now()->endOfMonth()->toDateString())
            ->assertOk();

        $report->assertJsonPath('by_month.0.month', $month)
            ->assertJsonPath('by_month.0.invoices', 1)
            ->assertJsonPath('by_month.0.subtotal', '1100.00')
            ->assertJsonPath('by_month.0.tax', '220.50')
            ->assertJsonPath('by_month.0.pending', '1320.50')
            ->assertJsonPath('vat_by_rate.0.rate', '10.5')
            ->assertJsonPath('vat_by_rate.0.tax', '10.50')
            ->assertJsonPath('vat_by_rate.1.rate', '21')
            ->assertJsonPath('vat_by_rate.1.tax', '210.00');
    }
}
