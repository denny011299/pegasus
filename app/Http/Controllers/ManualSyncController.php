<?php

namespace App\Http\Controllers;

use App\Support\DevManualSync\ArmadaManualService;
use App\Support\DevManualSync\ProductManualService;
use App\Support\DevManualSync\ManualProductCatalog;
use App\Support\DevManualSync\ProductReferenceService;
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

    public function productReferencesPage()
    {
        return view('Backoffice.Integrasi.ManualSyncProductReferences');
    }

    public function productReferencesData(ProductReferenceService $service)
    {
        return response()->json($service->catalog());
    }

    public function productReferencesChange(Request $req, ProductReferenceService $service)
    {
        $action = (string) $req->input('action');
        $pmoId = (string) $req->input('pmo_id');
        $id = (int) $req->input('id');
        try {
            $service->change($action, $pmoId, $id);
        } catch (\Illuminate\Database\QueryException $e) {
            Log::warning('manual_sync.product_reference_conflict', ['sql_state' => $e->getCode()]);
            return response()->json(['status' => -1, 'message' => 'Relasi tidak dapat disimpan. Muat ulang dan coba lagi.'], 409);
        } catch (RuntimeException $e) {
            return response()->json(['status' => -1, 'message' => $e->getMessage()], 409);
        }
        Log::info('manual_sync.product_reference', [
            'staff_id' => Session::get('user')->staff_id ?? null,
            'action' => $action, 'pmo_id' => $pmoId, 'id' => $id,
        ]);
        return response()->json(['status' => 1]);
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
