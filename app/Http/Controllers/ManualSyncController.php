<?php

namespace App\Http\Controllers;

use App\Support\DevManualSync\ArmadaManualService;
use App\Support\DevManualSync\ProductManualService;
use App\Support\DevManualSync\ManualProductCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use RuntimeException;

class ManualSyncController extends Controller
{
    public function armadaPage()
    {
        return view('Backoffice.Integrasi.ManualSyncArmada');
    }

    public function armadaData(ArmadaManualService $service)
    {
        return response()->json($service->catalog());
    }

    public function armadaPreview(Request $req, ArmadaManualService $service)
    {
        return response()->json($service->preview(
            (array) $req->input('mappings', []),
            (array) $req->input('creates', []),
        ));
    }

    public function armadaApply(Request $req, ArmadaManualService $service)
    {
        try {
            $result = $service->apply(
                (array) $req->input('mappings', []),
                (array) $req->input('creates', []),
            );
        } catch (RuntimeException $e) {
            return ['status' => -1, 'message' => $e->getMessage()];
        }

        if (! ($result['ok'] ?? false)) {
            return ['status' => -1, 'message' => $result['message'] ?? 'Gagal menerapkan mapping armada.'];
        }

        $user = Session::get('user');
        Log::info('manual_sync.armada_link', [
            'staff_id' => $user->staff_id ?? null,
            'jobs' => $result['jobs'] ?? [],
        ]);

        $result['status'] = 1;

        return $result;
    }

    public function productPage()
    {
        return view('Backoffice.Integrasi.ManualSyncProduct');
    }

    public function productData(ManualProductCatalog $service)
    {
        return response()->json($service->catalog());
    }

    public function refreshProducts(ManualProductCatalog $catalog, ProductManualService $service)
    {
        try {
            $summary = $catalog->refresh($service);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return response()->json($catalog->catalog() + ['refresh' => $summary]);
    }

    public function productPreview(Request $req, ManualProductCatalog $service)
    {
        return response()->json($service->preview($req->all()));
    }

    public function productApply(Request $req, ManualProductCatalog $service)
    {
        try {
            $result = $service->save($req->all());
        } catch (RuntimeException $e) {
            return ['status' => -1, 'message' => $e->getMessage()];
        }

        if (! ($result['ok'] ?? false)) {
            return [
                'status' => -1,
                'message' => $result['message'] ?? 'Gagal menerapkan mapping produk.',
                'pmo_ids' => $result['pmo_ids'] ?? [],
                'variant_ids' => $result['variant_ids'] ?? [],
                'sku' => $result['sku'] ?? null,
            ];
        }

        $user = Session::get('user');
        Log::info('manual_sync.product_link', [
            'staff_id' => $user->staff_id ?? null,
            'jobs' => $result['jobs'] ?? [],
        ]);

        $result['status'] = 1;

        return $result;
    }
}
