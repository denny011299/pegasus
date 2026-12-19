<?php

namespace App\Support;

use App\Models\Staff;
use Illuminate\Support\Facades\Session;

final class CustomerReturnAccess
{
    public static function canConfirmQc(): bool
    {
        $user = Session::get('user');
        if (! $user) {
            return false;
        }

        $roleId = (int) ($user->role_id ?? 0);
        if ($roleId === -1 || in_array($roleId, [RoleIds::DIREKSI, RoleIds::DEVELOPER], true)) {
            return true;
        }
        if ($roleId !== RoleIds::QC_GUDANG) {
            return false;
        }

        $staffId = (int) ($user->staff_id ?? 0);
        if ($staffId <= 0) {
            return false;
        }

        $allowed = collect(Staff::qcGudangForWarehouse((int) Session::get('active_warehouse_id')))
            ->pluck('id')
            ->all();

        return in_array($staffId, $allowed, true);
    }
}
