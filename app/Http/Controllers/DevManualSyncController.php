<?php

namespace App\Http\Controllers;

use App\Support\DevManualSync\ArmadaManualService;
use App\Support\DevManualSync\ProductManualService;
use App\Support\DevManualSync\UnitRemapService;
use App\Support\DevManualSyncGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use RuntimeException;

class DevManualSyncController extends Controller
{
    public function page()
    {
        return view('Dev.ManualSync', [
            'unlocked' => DevManualSyncGate::unlocked(),
        ]);
    }

    public function unlock(Request $req)
    {
        $ok = DevManualSyncGate::unlock((string) $req->input('password', ''));
        if (! $ok) {
            return ['status' => -1, 'message' => 'Password salah.'];
        }

        return ['status' => 1];
    }

    public function lock()
    {
        DevManualSyncGate::lock();

        return ['status' => 1];
    }

    public function data(UnitRemapService $service)
    {
        return response()->json($service->catalog());
    }

    public function preview(Request $req, UnitRemapService $service)
    {
        return response()->json($service->preview(
            (array) $req->input('mappings', []),
            filter_var($req->input('deactivate', true), FILTER_VALIDATE_BOOLEAN),
            (array) $req->input('creates', []),
        ));
    }

    public function apply(Request $req, UnitRemapService $service)
    {
        try {
            $result = $service->apply(
                (array) $req->input('mappings', []),
                filter_var($req->input('deactivate', true), FILTER_VALIDATE_BOOLEAN),
                (array) $req->input('creates', []),
            );
        } catch (RuntimeException $e) {
            return ['status' => -1, 'message' => $e->getMessage()];
        }

        if (! ($result['ok'] ?? false)) {
            return ['status' => -1, 'message' => $result['message'] ?? 'Gagal menerapkan mapping.'];
        }

        $user = Session::get('user');
        Log::info('dev.manual_sync.unit_remap', [
            'staff_id' => $user->staff_id ?? null,
            'jobs' => $result['jobs'] ?? [],
        ]);

        $result['status'] = 1;

        return $result;
    }

    public function armadaPage()
    {
        return view('Dev.ManualSyncArmada', [
            'unlocked' => DevManualSyncGate::unlocked(),
        ]);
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
        Log::info('dev.manual_sync.armada_link', [
            'staff_id' => $user->staff_id ?? null,
            'jobs' => $result['jobs'] ?? [],
        ]);

        $result['status'] = 1;

        return $result;
    }

    public function productPage()
    {
        return view('Dev.ManualSyncProduct', [
            'unlocked' => DevManualSyncGate::unlocked(),
        ]);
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
            return [
                'status' => -1,
                'message' => $result['message'] ?? 'Gagal menerapkan mapping produk.',
                'pmo_ids' => $result['pmo_ids'] ?? [],
                'variant_ids' => $result['variant_ids'] ?? [],
                'sku' => $result['sku'] ?? null,
            ];
        }

        $user = Session::get('user');
        Log::info('dev.manual_sync.product_link', [
            'staff_id' => $user->staff_id ?? null,
            'jobs' => $result['jobs'] ?? [],
        ]);

        $result['status'] = 1;

        return $result;
    }
}
