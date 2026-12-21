<?php

namespace App\Http\Controllers;

use App\Support\DevManualSync\ArmadaManualService;
use App\Support\DevManualSync\ProductManualService;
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

    public function productData(ProductManualService $service)
    {
        return response()->json($service->catalog());
    }

    public function productPreview(Request $req, ProductManualService $service)
    {
        return response()->json($service->preview(
            (array) $req->input('mappings', []),
            (array) $req->input('creates', []),
            (array) $req->input('attaches', []),
            (array) $req->input('groups', []),
            (array) $req->input('confirmed_absent', []),
        ));
    }

    public function productApply(Request $req, ProductManualService $service)
    {
        try {
            $result = $service->apply(
                (array) $req->input('mappings', []),
                (array) $req->input('creates', []),
                (array) $req->input('attaches', []),
                (array) $req->input('groups', []),
                (array) $req->input('confirmed_absent', []),
            );
        } catch (RuntimeException $e) {
            return ['status' => -1, 'message' => $e->getMessage()];
        }

        if (! ($result['ok'] ?? false)) {
            return ['status' => -1, 'message' => $result['message'] ?? 'Gagal menerapkan mapping produk.'];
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
