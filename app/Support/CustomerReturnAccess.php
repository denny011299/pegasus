<?php

namespace App\Support;

use Illuminate\Support\Facades\Session;

final class CustomerReturnAccess
{
    public static function canConfirmQc(): bool
    {
        $user = Session::get('user');
        if (! $user) {
            return false;
        }

        if (CustomerReturnApproval::isElevatedApprover($user)) {
            return true;
        }
        if ((int) ($user->role_id ?? 0) !== RoleIds::QC_GUDANG) {
            return false;
        }

        // Sama seperti pengiriman: QC harus assigned ke gudang utama, gudang aktif sesi tidak dicek.
        return StockTransferApproval::isQcAssignedToWarehouse($user, SalesOrderStock::mainWarehouseId());
    }
}
