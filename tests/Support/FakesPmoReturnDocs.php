<?php

namespace Tests\Support;

use App\Models\Customer;
use App\Models\Staff;
use App\Synchronization\Pmo\PmoClient;
use Illuminate\Support\Facades\Http;

trait FakesPmoReturnDocs
{
    protected string $fakePengirimanNo = '00099/TEST/12/2026';

    protected string $fakePenagihanNo = 'PG/SLS/TEST/12/26/0001';

    protected function fakePmoReturnDocs(): void
    {
        config([
            'synchronization.pmo.base_url' => 'https://pmo.test',
            'synchronization.pmo.api_key' => 'test-key',
        ]);
        $this->app->forgetInstance(PmoClient::class);

        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url, 'getPenagihanNo')) {
                return Http::response([
                    'pagination' => ['total' => 1, 'page' => 1, 'limit' => 10, 'total_pages' => 1],
                    'data' => [[
                        'penagihan_id' => 'DOC-TEST-1',
                        'penagihan_no' => $this->fakePenagihanNo,
                        'status' => 'sudah totalan',
                        'sales_id' => 'SALES-TEST',
                    ]],
                ]);
            }

            return Http::response([
                'pagination' => ['total' => 1, 'page' => 1, 'limit' => 10, 'total_pages' => 1],
                'data' => [[
                    'pengiriman_id' => 'SHP-TEST-1',
                    'pengiriman_no' => $this->fakePengirimanNo,
                    'status' => 'success',
                ]],
            ]);
        });
    }

    protected function armadaReturnDocsJson(Customer $customer): string
    {
        if (trim((string) ($customer->ref_armada_id ?? '')) === '' && trim((string) ($customer->customer_code ?? '')) === '') {
            $customer->customer_code = 'ARM-TEST';
            $customer->save();
        }

        return json_encode([['id' => 'SHP-TEST-1', 'no' => $this->fakePengirimanNo]]);
    }

    protected function salesReturnDocsJson(Staff $staff): string
    {
        if (trim((string) ($staff->external_ref_id ?? '')) === '') {
            $staff->external_ref_id = 'SALES-TEST-'.$staff->staff_id;
            $staff->save();
        }

        return json_encode([['id' => 'DOC-TEST-1', 'no' => $this->fakePenagihanNo]]);
    }
}
