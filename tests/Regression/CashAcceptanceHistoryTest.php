<?php

namespace Tests\Regression;

use App\Models\Cash;
use App\Models\CashAdmin;
use App\Models\CashArmada;
use App\Models\CashGudang;
use App\Models\CashSales;
use App\Models\Customer;
use App\Models\Staff;
use Tests\Support\ActingAsStaff;
use Tests\TestCase;

class CashAcceptanceHistoryTest extends TestCase
{
    use ActingAsStaff;

    public function test_backdated_approval_does_not_rewrite_earlier_balances(): void
    {
        $this->actingAsSuperAdminStaff();
        $staff = Staff::where('status', 1)->firstOrFail();
        foreach (['cash' => Cash::class, 'ca' => CashAdmin::class, 'cg' => CashGudang::class] as $prefix => $model) {
            $name = class_basename($model);
            $insert = 'insert'.$name;
            $url = '/accept'.($prefix === 'cash' ? 'CashBesar' : $name);
            $ids = [];
            foreach (['2025-01-01', '2025-02-01'] as $date) {
                $ids[] = (new $model())->$insert([
                    'staff_id' => $staff->staff_id, 'status' => 1, 'oc_transaksi' => 1,
                    $prefix.'_date' => $date, $prefix.'_nominal' => 7500, $prefix.'_type' => 1,
                    $prefix.'_notes' => 'History test', 'cash_description' => 'History test',
                ]);
            }
            $this->post($url, [$prefix.'_id' => $ids[1]])->assertOk();
            $first = $model::findOrFail($ids[1]);
            $this->assertNotNull($first->cash_accepted_at);
            $balance = $first->cash_saldo;
            $this->assertNull($model::findOrFail($ids[0])->cash_saldo);
            $this->post($url, [$prefix.'_id' => $ids[0]])->assertOk();
            $last = $model::findOrFail($ids[0]);
            $this->assertSame($balance + 7500, (int) $last->cash_saldo, $name);
            $this->assertSame($balance, $first->refresh()->cash_saldo);
            $this->assertGreaterThanOrEqual($first->cash_accepted_at, $last->cash_accepted_at);
        }
    }

    public function test_wallet_history_survives_balance_overwrite(): void
    {
        $this->actingAsSuperAdminStaff();
        foreach (['cr' => CashArmada::class, 'cs' => CashSales::class] as $prefix => $model) {
            $owner = $prefix === 'cr' ? Customer::where('status', 1)->firstOrFail() : Staff::where('status', 1)->firstOrFail();
            $field = $prefix === 'cr' ? 'customer_saldo' : 'staff_saldo';
            $owner->{$field} = 80000;
            $owner->save();
            $name = class_basename($model);
            $insert = 'insert'.$name;
            $id = (new $model())->$insert([
                $owner->getKeyName() => $owner->getKey(), 'cash_id' => 0, 'bank_id' => 0,
                $prefix.'_type' => 1, $prefix.'_aksi' => 1, $prefix.'_nominal' => 5000,
                $prefix.'_notes' => 'History test',
            ]);
            $this->post('/accept'.$name, [$prefix.'_id' => $id])->assertOk();
            $row = $model::findOrFail($id);
            $this->assertSame(85000, (int) $row->cash_saldo);
            $owner->{$field} = 125000;
            $owner->save();
            $this->assertSame(85000, (int) $row->refresh()->cash_saldo);
        }
    }
}
