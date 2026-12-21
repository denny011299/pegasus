<?php

namespace App\Support;

use App\Models\Staff;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;

/**
 * Approval berurut Pengembalian status 1: Staf QC & Gudang, lalu Kepala Operasional.
 * Gudang approval selalu gudang utama, sama seperti ShipmentApproval.
 * Stok baru masuk di tahap Ops. Super Admin (role_id -1) tetap boleh, berurut.
 */
class CustomerReturnApproval
{
    public static function columnsReady(): bool
    {
        return Schema::hasColumn('customer_product_returns', 'qc_approved_by')
            && Schema::hasColumn('customer_supply_returns', 'qc_approved_by');
    }

    public static function isQcApproved(object $row): bool
    {
        return (int) ($row->qc_approved_by ?? 0) > 0;
    }

    public static function isOpsApproved(object $row): bool
    {
        return (int) ($row->ops_approved_by ?? 0) > 0;
    }

    public static function isRejected(object $row): bool
    {
        return (int) ($row->status ?? 0) === 3 || (int) ($row->rejected_by ?? 0) > 0;
    }

    public static function canApproveQc(object $row): bool
    {
        return (int) ($row->status ?? 0) === 1
            && ! self::isQcApproved($row)
            && ! self::isRejected($row);
    }

    public static function canApproveOps(object $row): bool
    {
        return (int) ($row->status ?? 0) === 1
            && self::isQcApproved($row)
            && ! self::isOpsApproved($row)
            && ! self::isRejected($row);
    }

    public static function stage(object $row): ?string
    {
        if (self::canApproveQc($row)) {
            return 'qc';
        }
        if (self::canApproveOps($row)) {
            return 'ops';
        }

        return null;
    }

    /** Dokumen Pending yang sudah di-ACC QC tidak boleh diedit atau dihapus. */
    public static function isLocked(object $row): bool
    {
        return (int) ($row->status ?? 0) !== 1 || self::isQcApproved($row);
    }

    public static function isElevatedApprover($user): bool
    {
        if (! $user) {
            return false;
        }

        $roleId = (int) ($user->role_id ?? 0);

        // -1: akses pengembalian lama dan tes memakai super admin. Pengiriman tidak.
        return $roleId === -1 || in_array($roleId, [RoleIds::DIREKSI, RoleIds::DEVELOPER], true);
    }

    public static function isAtWarehouseForApproval($user, int $warehouseId, int $activeWarehouseId): bool
    {
        if ($warehouseId <= 0 || $activeWarehouseId <= 0 || $activeWarehouseId !== $warehouseId) {
            return false;
        }
        if (self::isElevatedApprover($user)) {
            return true;
        }

        $assignedWh = Staff::assignedWarehouseIds($user);

        return $assignedWh === [] || in_array($warehouseId, $assignedWh, true);
    }

    /**
     * @return 'qc'|'ops'|null
     */
    public static function resolveActorRole($user, int $warehouseId, object $row): ?string
    {
        if (! $user || $warehouseId <= 0) {
            return null;
        }

        $staffId = (int) ($user->staff_id ?? 0);
        if ($staffId <= 0) {
            return null;
        }

        if (self::isElevatedApprover($user)) {
            if (self::canApproveQc($row)) {
                return 'qc';
            }
            if (self::canApproveOps($row)) {
                return 'ops';
            }

            return null;
        }

        $isKepala = StockTransferApproval::isKepalaOfWarehouse($staffId, $warehouseId);
        $isQc = StockTransferApproval::isQcAssignedToWarehouse($user, $warehouseId);

        if ($isKepala && $isQc) {
            if (self::canApproveQc($row)) {
                return 'qc';
            }
            if (self::canApproveOps($row)) {
                return 'ops';
            }

            return null;
        }
        if ($isKepala) {
            return self::canApproveOps($row) ? 'ops' : null;
        }
        if ($isQc) {
            return self::canApproveQc($row) ? 'qc' : null;
        }

        return null;
    }

    public static function currentUser(): mixed
    {
        return Session::get('user');
    }

    public static function activeWarehouseId(): int
    {
        return (int) (Session::get('active_warehouse_id') ?? 0);
    }

    /**
     * Tahap yang diminta, atau tahap berikutnya milik aktor bila type kosong.
     *
     * @return array{type:?string, error:?string, status:int}
     */
    public static function resolveRequest($user, ?string $requestedType, object $row): array
    {
        if (! self::columnsReady()) {
            return ['type' => null, 'error' => 'Kolom approval pengembalian belum ada. Jalankan migrasi.', 'status' => 422];
        }

        $warehouseId = SalesOrderStock::mainWarehouseId();
        if ($warehouseId <= 0) {
            return ['type' => null, 'error' => 'Gudang utama tidak ditemukan.', 'status' => 422];
        }

        $requestedType = strtolower(trim((string) $requestedType));
        if ($requestedType !== '' && ! in_array($requestedType, ['qc', 'ops'], true)) {
            return ['type' => null, 'error' => 'Tipe approval tidak valid.', 'status' => 422];
        }

        $actor = self::resolveActorRole($user, $warehouseId, $row);
        if ($actor === null) {
            return ['type' => null, 'error' => 'Anda tidak berhak ACC atau menolak pengembalian ini.', 'status' => 403];
        }

        $type = $requestedType !== '' ? $requestedType : $actor;
        if ($type === 'ops' && ! self::canApproveOps($row)) {
            return [
                'type' => null,
                'error' => self::isOpsApproved($row)
                    ? 'Kepala Operasional sudah approve.'
                    : 'Approve QC terlebih dahulu sebelum Kepala Operasional.',
                'status' => 422,
            ];
        }
        if ($type === 'qc' && ! self::canApproveQc($row)) {
            return ['type' => null, 'error' => 'QC sudah approve atau dokumen tidak lagi menunggu QC.', 'status' => 422];
        }
        if ($actor !== $type) {
            return [
                'type' => null,
                'error' => $type === 'qc'
                    ? 'Hanya Staf QC & Gudang (assigned), Direksi, Developer, atau Super Admin yang boleh ACC QC.'
                    : 'Hanya Kepala Operasional, Direksi, Developer, atau Super Admin yang boleh ACC Kepala Operasional.',
                'status' => 403,
            ];
        }

        if ($type === 'ops' && ! self::isAtWarehouseForApproval($user, $warehouseId, self::activeWarehouseId())) {
            return [
                'type' => null,
                'error' => 'Approval Kepala Operasional hanya bisa dilakukan di gudang utama. Ganti gudang aktif terlebih dahulu.',
                'status' => 422,
            ];
        }

        return ['type' => $type, 'error' => null, 'status' => 200];
    }

    public static function stampQc(object $record, int $staffId): void
    {
        $record->qc_approved_by = $staffId;
        $record->qc_approved_at = now();
        $record->save();
    }

    public static function stampOps(object $record, int $staffId): void
    {
        $record->ops_approved_by = $staffId;
        $record->ops_approved_at = now();
        $record->save();
    }

    public static function stampReject(object $record, int $staffId, string $stage, string $reason): void
    {
        $record->status = 3;
        $record->acc_by = $staffId;
        $record->rejected_by = $staffId;
        $record->rejected_at = now();
        $record->reject_stage = $stage;
        $record->reject_reason = $reason;
        $record->save();
    }

    /** Gabungkan sisi bahan + produk. Satu sisi yang belum ACC menahan tahap. */
    public static function stateFromSides(?object $supply, ?object $product, int $status): object
    {
        $sides = array_values(array_filter([$supply, $product]));
        $qc = $sides !== [];
        $ops = $sides !== [];
        $rejectedBy = 0;
        foreach ($sides as $side) {
            if ((int) ($side->qc_approved_by ?? 0) <= 0) {
                $qc = false;
            }
            if ((int) ($side->ops_approved_by ?? 0) <= 0) {
                $ops = false;
            }
            if ((int) ($side->rejected_by ?? 0) > 0) {
                $rejectedBy = (int) $side->rejected_by;
            }
        }

        return (object) [
            'status' => $status,
            'qc_approved_by' => $qc ? 1 : 0,
            'ops_approved_by' => $ops ? 1 : 0,
            'rejected_by' => $rejectedBy,
        ];
    }
}
