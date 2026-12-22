<?php

namespace Tests\Regression;

use App\Support\CashOperasionalDataTable;
use Tests\Support\ActingAsStaff;
use Tests\TestCase;

class CashOperasionalStatusFilterTest extends TestCase
{
    use ActingAsStaff;

    /** @return array<string, callable(array): array> */
    private function loaders(): array
    {
        return [
            'admin' => fn (array $data) => CashOperasionalDataTable::admin($data),
            'gudang' => fn (array $data) => CashOperasionalDataTable::gudang($data),
            'armada' => fn (array $data) => CashOperasionalDataTable::armada($data),
            'sales' => fn (array $data) => CashOperasionalDataTable::sales($data),
        ];
    }

    private function draw(array $extra = []): array
    {
        return array_merge([
            'draw' => 1,
            'start' => 0,
            'length' => 50,
            'search' => ['value' => ''],
        ], $extra);
    }

    public function test_empty_or_invalid_status_keeps_the_old_list(): void
    {
        $this->actingAsSuperAdminStaff();

        foreach ($this->loaders() as $name => $load) {
            $plain = $load($this->draw());
            $empty = $load($this->draw(['status' => '']));
            $invalid = $load($this->draw(['status' => '9']));

            $this->assertSame($plain['recordsFiltered'], $empty['recordsFiltered'], $name.' empty');
            $this->assertSame($plain['recordsFiltered'], $invalid['recordsFiltered'], $name.' invalid');
            $this->assertSame($plain['meta']['sisa_kas'], $empty['meta']['sisa_kas'], $name.' sisa');
            $this->assertSame($plain['meta']['debits'], $empty['meta']['debits'], $name.' footer');
        }
    }

    public function test_status_filter_only_narrows_visible_rows(): void
    {
        $this->actingAsSuperAdminStaff();
        $labels = [1 => 'Sedang Diajukan', 2 => 'Diterima', 3 => 'Ditolak'];

        foreach ($this->loaders() as $name => $load) {
            $plain = $load($this->draw());
            foreach ($labels as $status => $label) {
                $filtered = $load($this->draw(['status' => (string) $status]));
                $this->assertLessThanOrEqual($plain['recordsFiltered'], $filtered['recordsFiltered'], $name.' '.$status);
                $this->assertSame($plain['recordsTotal'], $filtered['recordsTotal'], $name.' total');
                $this->assertSame($plain['meta']['sisa_kas'], $filtered['meta']['sisa_kas'], $name.' sisa '.$status);

                foreach ($filtered['data'] as $row) {
                    $this->assertStringContainsString($label, (string) $row['status_text'], $name.' row '.$status);
                }

                if ($status !== 2) {
                    $this->assertSame(0, $filtered['meta']['debits'], $name.' footer '.$status);
                    $this->assertSame(0, $filtered['meta']['credits'], $name.' footer '.$status);
                }
            }
        }
    }
}
