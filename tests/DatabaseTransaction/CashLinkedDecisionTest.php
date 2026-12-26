<?php

namespace Tests\DatabaseTransaction;

use App\Models\{Cash, CashArmada, CashSales, Customer, Staff};
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ActingAsStaff;
use Tests\Support\FakesPmoReturnDocs;
use Tests\TestCase;

class CashLinkedDecisionTest extends TestCase
{
    use ActingAsStaff, FakesPmoReturnDocs;

    public static function decisions(): array
    {
        return [['Armada', 'accept'], ['Sales', 'accept'], ['Armada', 'decline'], ['Sales', 'decline']];
    }

    #[DataProvider('decisions')]
    public function test_failed_final_save_rolls_back_both_statuses_and_balance(string $kind, string $action): void
    {
        $this->actingAsSuperAdminStaff();
        $this->fakePmoReturnDocs();
        $armada = $kind === 'Armada';
        $account = $armada ? Customer::where('status', 1)->firstOrFail() : Staff::where('status', 1)->firstOrFail();
        $field = $armada ? 'customer_saldo' : 'staff_saldo';
        $account->$field = 100000;
        $account->save();
        $payload = $armada ? [
            'customer_id' => $account->customer_id, 'cr_nominal' => 10000, 'cr_notes' => 'Rollback',
            'return_docs' => $this->armadaReturnDocsJson($account),
        ] : [
            'staff_id' => $account->staff_id, 'bank_id' => 0, 'cs_aksi' => '3',
            'cs_nominal' => 10000, 'cs_notes' => 'Rollback',
            'return_docs' => $this->salesReturnDocsJson($account),
        ];
        $this->post('/insertCash'.$kind, $payload + ['oc_transaksi' => 'saldo', 'photo' => ''])->assertOk();
        $entry = $armada ? CashArmada::orderByDesc('cr_id')->firstOrFail() : CashSales::orderByDesc('cs_id')->firstOrFail();
        $cash = Cash::findOrFail($entry->cash_id);
        $url = '/'.$action.'Cash'.$kind;
        $params = ['cash_id' => $cash->cash_id];
        $fail = true;
        $entry::updating(function ($row) use ($entry, &$fail) {
            if ($fail && $row->is($entry)) {
                $fail = false;
                throw new \RuntimeException('Simulasi gagal simpan kas operasional');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->post($url, $params);
            $this->fail('Expected failure on operational save');
        } catch (\RuntimeException $error) {
            $this->assertSame('Simulasi gagal simpan kas operasional', $error->getMessage());
        }
        $this->assertSame(1, (int) $cash->refresh()->status);
        $this->assertSame(1, (int) $entry->refresh()->status);
        $this->assertSame(100000, (int) $account->refresh()->$field);

        $this->post($url, $params)->assertOk();
        $this->post($url, $params)->assertJsonPath('status', -2);
        $expected = $action === 'accept' ? 2 : 3;
        $this->assertSame($expected, (int) $cash->refresh()->status);
        $this->assertSame($expected, (int) $entry->refresh()->status);
        $this->assertSame($action === 'accept' ? 90000 : 100000, (int) $account->refresh()->$field);
    }
}
