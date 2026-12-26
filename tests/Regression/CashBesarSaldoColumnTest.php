<?php

namespace Tests\Regression;

use App\Models\Cash;
use Tests\Support\ActingAsStaff;
use Tests\TestCase;

class CashBesarSaldoColumnTest extends TestCase
{
    use ActingAsStaff;

    public function test_sisa_only_on_accepted_rows_and_follows_kas_balance(): void
    {
        $this->actingAsSuperAdminStaff();

        $before = (int) $this->getJson('/getCash?'.http_build_query([
            'draw' => 1,
            'start' => 0,
            'length' => 1,
        ]))->json('meta.sisa');

        $tag = 'SALDO-UJI-'.uniqid();
        (new Cash())->insertCash([
            'cash_date' => '2099-01-02',
            'cash_description' => $tag.'-masuk',
            'cash_nominal' => 15000,
            'cash_type' => 1,
            'cash_tujuan' => 0,
            'status' => 2,
        ]);

        $accepted = $this->cashRow($tag.'-masuk');
        $this->assertSame(2, (int) $accepted['status']);
        $this->assertSame($before + 15000, (int) $accepted['cash_saldo']);

        (new Cash())->insertCash([
            'cash_date' => '2099-01-03',
            'cash_description' => $tag.'-pending',
            'cash_nominal' => 4000,
            'cash_type' => 1,
            'cash_tujuan' => 0,
            'status' => 1,
        ]);

        $pending = $this->cashRow($tag.'-pending');
        $this->assertSame(1, (int) $pending['status']);
        $this->assertNull($pending['cash_saldo']);

        $this->post('/acceptCashBesar', ['cash_id' => $pending['cash_id']])->assertStatus(200);

        $after = $this->cashRow($tag.'-pending');
        $this->assertSame(2, (int) $after['status']);
        $this->assertSame($before + 19000, (int) $after['cash_saldo']);

        (new Cash())->insertCash([
            'cash_date' => '2099-01-04',
            'cash_description' => $tag.'-setor',
            'cash_nominal' => 2000,
            'cash_type' => 3,
            'cash_tujuan' => 4,
            'status' => 2,
        ]);

        $setor = $this->cashRow($tag.'-setor');
        $this->assertSame($before + 19000, (int) $setor['cash_saldo']);
    }

    /** @return array<string, mixed> */
    private function cashRow(string $description): array
    {
        $json = $this->getJson('/getCash?'.http_build_query([
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => $description],
        ]))->assertOk()->json();

        $row = collect($json['data'] ?? [])->firstWhere('cash_description', $description);
        $this->assertNotNull($row, 'Baris kas '.$description.' tidak ketemu.');

        return $row;
    }
}
