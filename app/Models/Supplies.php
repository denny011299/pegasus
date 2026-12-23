<?php

namespace App\Models;

use App\Models\Staff;
use App\Support\UnitStockSorter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Session;

class Supplies extends Model
{
    protected $table = "supplies";
    protected $primaryKey = "supplies_id";
    public $timestamps = true;
    public $incrementing = true;

    public const KIND_SUPPLY = 'supply';
    public const KIND_TRADING = 'trading';

    protected $fillable = [
        'supplies_name',
        'supplies_kind',
        'trading_product_variant_id',
        'supplies_desc',
        'supplies_unit',
        'supplies_alert',
        'supplies_default_unit',
        'lead_time_days',
        'safety_stock',
    ];
    protected $casts = [
        'lead_time_days' => 'integer',
        'safety_stock' => 'integer',
        'trading_product_variant_id' => 'integer',
    ];

    public static function hasKindColumn(): bool
    {
        static $has = null;
        if ($has === null) {
            $has = \Illuminate\Support\Facades\Schema::hasColumn('supplies', 'supplies_kind');
        }

        return $has;
    }

    public static function normalizeKind(?string $kind): string
    {
        return $kind === self::KIND_TRADING
            ? self::KIND_TRADING
            : self::KIND_SUPPLY;
    }

    public static function isTradingKind(?string $kind): bool
    {
        return self::normalizeKind($kind) === self::KIND_TRADING;
    }

    /**
     * Soft-block ACC/tolak PO: trading → domain produk; bahan biasa → domain supplies.
     *
     * @param  iterable<int>  $suppliesIds
     * @return array{0: bool, 1: bool} [hasSupply, hasTrading]
     */
    public static function classifyKindsForSoftBlock(iterable $suppliesIds): array
    {
        $ids = collect($suppliesIds)->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values();
        if ($ids->isEmpty() || ! self::hasKindColumn()) {
            return [true, false];
        }

        $kinds = self::whereIn('supplies_id', $ids->all())
            ->pluck('supplies_kind', 'supplies_id');

        $hasSupply = false;
        $hasTrading = false;
        foreach ($ids as $id) {
            if (self::isTradingKind($kinds->get($id))) {
                $hasTrading = true;
            } else {
                $hasSupply = true;
            }
        }

        return [$hasSupply, $hasTrading];
    }

    /** Bahan Trading aktif lain yang sudah memakai varian produk ini (satu varian = satu bahan Trading). */
    public static function tradingLinkHolder(int $productVariantId, ?int $exceptSuppliesId = null): ?self
    {
        if ($productVariantId <= 0 || ! self::hasKindColumn()) {
            return null;
        }

        return self::where('trading_product_variant_id', $productVariantId)
            ->where('supplies_kind', self::KIND_TRADING)
            ->where('status', 1)
            ->when($exceptSuppliesId, fn ($q) => $q->where('supplies_id', '!=', $exceptSuppliesId))
            ->orderBy('supplies_id')
            ->first(['supplies_id', 'supplies_name']);
    }

    /** Tolak supplies_id trading di konteks BOM / resep produksi (bukan SO Bahan). */
    public static function rejectTradingSuppliesIds(iterable $suppliesIds): ?string
    {
        if (! self::hasKindColumn()) {
            return null;
        }
        $ids = collect($suppliesIds)->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values()->all();
        if ($ids === []) {
            return null;
        }
        $trading = self::whereIn('supplies_id', $ids)
            ->where('supplies_kind', self::KIND_TRADING)
            ->pluck('supplies_name')
            ->all();
        if ($trading === []) {
            return null;
        }

        return 'Bahan Trading tidak boleh di resep/BOM (stok ada di produk). Hapus: '
            .implode(', ', array_slice($trading, 0, 5))
            .(count($trading) > 5 ? '…' : '');
    }

    /**
     * Query dasar untuk Data Bahan External API (App\Http\Controllers\ExternalApi\V1\
     * MasterSuppliesController) — sama pola dengan Product::getProductForExternalApi().
     */
    function getSuppliesForExternalApi()
    {
        return self::where('status', 1)
            ->orderBy('created_at', 'asc')
            ->orderBy('supplies_id', 'asc')
            ->select(['supplies_id', 'ref_supplies_id', 'supplies_name', 'supplies_desc', 'supplies_unit', 'supplies_default_unit']);
    }

    function getSupplies($data = [])
    {
        $data = array_merge([
            "supplies_id" => null,
            "supplies_name" => null,
            "supplies_desc" => null,
            "supplies_kind" => null,
        ], $data);
        $result = Supplies::where('status', '=', 1);
        if ($data["supplies_id"]) $result->where('supplies_id', '=', $data["supplies_id"]);
        if ($data["supplies_name"]) $result->where('supplies_name', 'like', '%' . $data["supplies_name"] . '%');
        if ($data["supplies_desc"]) $result->where('supplies_desc', 'like', '%' . $data["supplies_desc"] . '%');
        if (self::hasKindColumn() && $data["supplies_kind"] !== null && $data["supplies_kind"] !== '') {
            $result->where('supplies_kind', self::normalizeKind($data['supplies_kind']));
        }
        $result->orderBy('supplies_name', 'asc');

        $result = $result->get();
        if ($result->isEmpty()) {
            return $result;
        }

        $bulk = $this->getSuppliesBulk($result->pluck('supplies_id')->all());

        return $result->map(function ($row) use ($bulk) {
            return $bulk->get($row->supplies_id) ?? $row;
        });
    }

    /**
     * Query ringan untuk Select2 autocomplete bahan mentah — aktif saja, paginated.
     * Sertakan units + supplies_relasi (tanpa stok/varian/supplier) agar modal BOM/Production tetap jalan.
     *
     * @param  array<string, mixed>  $data
     * @return array{data: \Illuminate\Support\Collection, more: bool}
     */
    public function searchForAutocomplete(array $data = [], int $limit = 30): array
    {
        $data = array_merge([
            'search' => null,
            'page' => 1,
        ], $data);

        $limit = max(1, min((int) $limit, 50));
        $page = max(1, (int) ($data['page'] ?? 1));
        $offset = ($page - 1) * $limit;

        $query = self::query()
            ->where('status', 1);

        // Default: sembunyikan Trading di autocomplete BOM/produksi (stok = produk).
        // Kirim include_trading=1 kalau caller butuh Trading (jarang).
        if (self::hasKindColumn() && empty($data['include_trading'])) {
            $query->where(function ($q) {
                $q->where('supplies_kind', self::KIND_SUPPLY)
                    ->orWhereNull('supplies_kind')
                    ->orWhere('supplies_kind', '');
            });
        }

        $search = trim((string) ($data['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('supplies_name', 'like', $like)
                    ->orWhere('supplies_desc', 'like', $like);
            });
        }

        $rows = $query
            ->select([
                'supplies_id',
                'supplies_name',
                'supplies_desc',
                'supplies_unit',
                'supplies_default_unit',
                'supplies_alert',
                'status',
            ])
            ->orderBy('supplies_name')
            ->orderBy('supplies_id')
            ->offset($offset)
            ->limit($limit + 1)
            ->get();

        $more = $rows->count() > $limit;
        $rows = $more ? $rows->take($limit)->values() : $rows->values();

        if ($rows->isEmpty()) {
            return ['data' => $rows, 'more' => false];
        }

        $decodeUnit = fn ($val) => is_array($val) ? $val : (json_decode($val ?? '[]', true) ?: []);
        $ids = $rows->pluck('supplies_id')->all();

        $allUnitIds = [];
        foreach ($rows as $row) {
            foreach ($decodeUnit($row->getAttributes()['supplies_unit'] ?? null) as $uid) {
                $allUnitIds[(int) $uid] = true;
            }
        }

        $relations = SuppliesRelation::where('status', 1)
            ->whereIn('supplies_id', $ids)
            ->orderBy('created_at', 'asc')
            ->get();

        foreach ($relations as $rel) {
            $allUnitIds[(int) $rel->su_id_1] = true;
            $allUnitIds[(int) $rel->su_id_2] = true;
        }

        $unitsMap = $allUnitIds !== []
            ? Unit::whereIn('unit_id', array_keys($allUnitIds))->get()->keyBy('unit_id')
            : collect();

        foreach ($relations as $rel) {
            $u1 = $unitsMap->get($rel->su_id_1);
            $u2 = $unitsMap->get($rel->su_id_2);
            $rel->pr_unit_id_1 = $u1 ? $u1->unit_id : $rel->su_id_1;
            $rel->pr_unit_name_1 = $u1 ? $u1->unit_short_name : '-';
            $rel->pr_unit_id_2 = $u2 ? $u2->unit_id : $rel->su_id_2;
            $rel->pr_unit_name_2 = $u2 ? $u2->unit_short_name : '-';
        }

        $relationsBySupply = $relations->groupBy('supplies_id');

        foreach ($rows as $row) {
            $unitArr = $decodeUnit($row->getAttributes()['supplies_unit'] ?? null);
            $row->supplies_unit = $unitArr;
            $row->units = collect($unitArr)
                ->map(fn ($uid) => $unitsMap->get((int) $uid))
                ->filter()
                ->values();
            $row->supplies_relasi = $relationsBySupply->get($row->supplies_id, collect())->values();
            $row->supplies_default_unit = $row->supplies_default_unit
                ? (int) $row->supplies_default_unit
                : null;
        }

        return ['data' => $rows, 'more' => $more];
    }

    // Khusus untuk stock opname bahan — isi field sama seperti getSupplies(), tapi query digabung (tanpa N+1).
    //
    // $warehouseId pins the `->stock` collection to one specific warehouse instead of
    // SuppliesStock's default "ambient session active warehouse" global scope. Needed by
    // Stock Opname (fix/unit-conversion-coverage TODO, 2026-08-24): a document is bound to the
    // warehouse it was created in, but whoever generates its PDF later may have a *different*
    // warehouse active in their own session. Pass null (default) to keep the old ambient-scope
    // behavior for every other caller.
    public function getSuppliesBulk(array $suppliesIds, ?int $warehouseId = null)
    {
        $suppliesIds = array_values(array_unique(array_filter(array_map('intval', $suppliesIds))));
        if ($suppliesIds === []) {
            return collect();
        }

        $result = Supplies::where('status', 1)
            ->whereIn('supplies_id', $suppliesIds)
            ->orderBy('created_at', 'asc')
            ->get();

        if ($result->isEmpty()) {
            return collect();
        }

        // ✅ Helper untuk decode supplies_unit dengan aman (handle kalau sudah array atau masih string JSON)
        $decodeUnit = fn($val) => is_array($val) ? $val : (json_decode($val ?? '[]', true) ?: []);

        $ids = $result->pluck('supplies_id')->all();
        $suppliesById = $result->keyBy('supplies_id');

        $creatorIds = $result->pluck('created_by')->filter()->unique()->map(fn ($id) => (int) $id)->all();
        $staffNames = $creatorIds !== []
            ? Staff::whereIn('staff_id', $creatorIds)->pluck('staff_name', 'staff_id')
            : collect();

        $allUnitIds = [];
        foreach ($result as $s) {
            // ✅ Pakai $decodeUnit, bukan langsung json_decode
            $unitArr = $decodeUnit($s->getAttributes()['supplies_unit'] ?? null);
            foreach ($unitArr as $uid) {
                $allUnitIds[(int) $uid] = true;
            }
        }

        $relations = SuppliesRelation::where('status', 1)
            ->whereIn('supplies_id', $ids)
            ->orderBy('created_at', 'asc')
            ->get();

        foreach ($relations as $rel) {
            $allUnitIds[(int) $rel->su_id_1] = true;
            $allUnitIds[(int) $rel->su_id_2] = true;
        }

        $variants = SuppliesVariant::where('status', 1)
            ->whereIn('supplies_id', $ids)
            ->orderBy('created_at', 'asc')
            ->get();

        $supplierIdSet = [];
        foreach ($variants as $v) {
            if ($v->supplier_id) {
                $supplierIdSet[(int) $v->supplier_id] = true;
            }
        }
        foreach ($result as $s) {
            $supRaw = $s->getAttributes()['supplies_supplier'] ?? null;
            if ($supRaw) {
                // ✅ supplies_supplier juga bisa kena masalah yang sama
                $supArr = is_array($supRaw) ? $supRaw : (json_decode($supRaw, true) ?: []);
                foreach ($supArr as $pid) {
                    $supplierIdSet[(int) $pid] = true;
                }
            }
        }

        $stocks = ($warehouseId !== null
                ? SuppliesStock::withoutGlobalScope('active_warehouse')
                    ->where('warehouse_id', $warehouseId)
                : SuppliesStock::query())
            ->where('status', 1)
            ->whereIn('supplies_id', $ids)
            ->orderBy('created_at', 'asc')
            ->get();

        foreach ($stocks as $stk) {
            $allUnitIds[(int) $stk->unit_id] = true;
        }

        $unitsMap = $allUnitIds !== []
            ? Unit::whereIn('unit_id', array_keys($allUnitIds))->get()->keyBy('unit_id')
            : collect();

        foreach ($relations as $rel) {
            $u1 = $unitsMap->get($rel->su_id_1);
            $u2 = $unitsMap->get($rel->su_id_2);
            if ($u1) {
                $rel->pr_unit_id_1 = $u1->unit_id;
                $rel->pr_unit_name_1 = $u1->unit_short_name;
            } else {
                $rel->pr_unit_id_1 = $rel->su_id_1;
                $rel->pr_unit_name_1 = '-';
            }
            if ($u2) {
                $rel->pr_unit_id_2 = $u2->unit_id;
                $rel->pr_unit_name_2 = $u2->unit_short_name;
            } else {
                $rel->pr_unit_id_2 = $rel->su_id_2;
                $rel->pr_unit_name_2 = '-';
            }
        }

        foreach ($stocks as $stk) {
            $sup = $suppliesById->get($stk->supplies_id);
            $stk->supplies_name = $sup ? $sup->supplies_name : '-';
            $u = $unitsMap->get($stk->unit_id);
            $stk->unit_name = $u ? $u->unit_name : '-';
            $stk->unit_short_name = $u ? $u->unit_short_name : '-';
        }

        $stocksBySupply = $stocks->groupBy('supplies_id');
        $relationsBySupply = $relations->groupBy('supplies_id');
        $variantsBySupply = $variants->groupBy('supplies_id');

        $suppliersById = $supplierIdSet !== []
            ? Supplier::whereIn('supplier_id', array_keys($supplierIdSet))->get()->keyBy('supplier_id')
            : collect();
        $supplierMap = $suppliersById->mapWithKeys(
            fn ($s, $id) => [(int) $id => $s->supplier_name]
        );

        foreach ($result as $value) {
            $sid = $value->supplies_id;

            $supRaw = $value->getAttributes()['supplies_supplier'] ?? null;
            if ($supRaw) {
                $supIds = is_array($supRaw) ? $supRaw : (json_decode($supRaw, true) ?: []);
                $value->supplier = collect($supIds)
                    ->map(fn ($id) => $suppliersById->get((int) $id))
                    ->filter()
                    ->values();
            } else {
                $value->supplier = collect();
            }

            // ✅ Aman untuk supplies_unit
            $value->supplies_unit = $decodeUnit($value->getAttributes()['supplies_unit'] ?? null);

            $unitArr = $decodeUnit($value->getAttributes()['supplies_unit'] ?? null);
            $value->units = collect($unitArr)
                ->map(fn ($uid) => $unitsMap->get((int) $uid))
                ->filter()
                ->values();

            $value->supplies_relasi = $relationsBySupply->get($sid, collect());

            $stockForSupply = UnitStockSorter::sort(
                $stocksBySupply->get($sid, collect())->values(),
                $relationsBySupply->get($sid, collect())
            );

            $value->sup_variant = $variantsBySupply->get($sid, collect())->map(function ($variant) use ($suppliesById, $supplierMap, $unitsMap, $stockForSupply, $decodeUnit) {
                $clone = clone $variant;
                $s = $suppliesById->get($clone->supplies_id);
                $clone->supplies_name = $s ? $s->supplies_name : '-';
                $ssId = $clone->supplier_id;
                $clone->supplier_name = $ssId ? ($supplierMap->get((int) $ssId) ?: null) : null;

                // ✅ Aman untuk supplies_unit di dalam variant
                $uArr = $decodeUnit($s ? ($s->getAttributes()['supplies_unit'] ?? null) : null);
                $clone->supplies_unit = collect($uArr)
                    ->map(fn ($uid) => $unitsMap->get((int) $uid))
                    ->filter()
                    ->values();

                $clone->stock = $stockForSupply;

                return $clone;
            })->values();

            $value->stock = $stockForSupply;

            $value->created_by_name = $value->created_by
                ? ($staffNames->get((int) $value->created_by) ?? '-')
                : '-';

            if (self::hasKindColumn()) {
                $value->supplies_kind = self::normalizeKind($value->supplies_kind ?? self::KIND_SUPPLY);
                $value->is_trading = self::isTradingKind($value->supplies_kind) ? 1 : 0;
            } else {
                $value->supplies_kind = self::KIND_SUPPLY;
                $value->is_trading = 0;
                $value->trading_product_variant_id = null;
            }
        }

        // Label varian produk untuk form Trading
        if (self::hasKindColumn()) {
            $tradingIds = $result
                ->pluck('trading_product_variant_id')
                ->filter(fn ($id) => (int) $id > 0)
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
            $tradingLabels = [];
            if ($tradingIds !== []) {
                $pvRows = ProductVariant::whereIn('product_variant_id', $tradingIds)
                    ->where('status', 1)
                    ->get(['product_variant_id', 'product_id', 'product_variant_name', 'product_variant_sku']);
                $productNames = Product::whereIn('product_id', $pvRows->pluck('product_id')->unique()->all())
                    ->pluck('product_name', 'product_id');
                foreach ($pvRows as $pv) {
                    $pname = $productNames[(int) $pv->product_id] ?? '';
                    $label = trim($pname . ' — ' . ($pv->product_variant_name ?? '') . ' (' . ($pv->product_variant_sku ?? '-') . ')');
                    $tradingLabels[(int) $pv->product_variant_id] = $label !== '' ? $label : ('PV #' . $pv->product_variant_id);
                }
            }
            foreach ($result as $value) {
                $tpid = (int) ($value->trading_product_variant_id ?? 0);
                $value->trading_product_variant_label = $tpid > 0
                    ? ($tradingLabels[$tpid] ?? ('PV #' . $tpid))
                    : null;
            }

            // Trading: stok yang ditampilkan/dihitung = stok produk (bukan supplies_stocks).
            $whPin = $warehouseId !== null
                ? (int) $warehouseId
                : (int) (SuppliesStock::resolveWarehouseId() ?: 0);
            foreach ($result as $value) {
                if (! self::isTradingKind($value->supplies_kind ?? null)) {
                    continue;
                }
                $pvId = (int) ($value->trading_product_variant_id ?? 0);
                if ($pvId <= 0 || $whPin <= 0) {
                    $value->stock = collect();
                    continue;
                }
                $psRows = ProductStock::withoutGlobalScope('active_warehouse')
                    ->where('warehouse_id', $whPin)
                    ->where('product_variant_id', $pvId)
                    ->where('status', 1)
                    ->get();
                $mapped = $psRows->map(function ($ps) use ($unitsMap, $value) {
                    $u = $unitsMap->get((int) $ps->unit_id);
                    $row = (object) [
                        'supplies_id' => $value->supplies_id,
                        'unit_id' => (int) $ps->unit_id,
                        'ss_stock' => (int) $ps->ps_stock,
                        'warehouse_id' => (int) $ps->warehouse_id,
                        'unit_name' => $u ? $u->unit_name : '-',
                        'unit_short_name' => $u ? $u->unit_short_name : '-',
                        'supplies_name' => $value->supplies_name,
                        'is_trading_stock' => 1,
                    ];

                    return $row;
                })->values();
                $value->stock = UnitStockSorter::sort(
                    $mapped,
                    $relationsBySupply->get($value->supplies_id, collect())
                );
            }
        }

        return $result->keyBy('supplies_id');
    }

    function insertSupplies($data)
    {
        $t = new Supplies();
        $t->supplies_name = $data["supplies_name"];
        $t->supplies_desc = $data["supplies_desc"];
        $t->supplies_unit = $data["supplies_unit"];
        $t->supplies_alert = $data["supplies_alert"];
        $t->supplies_default_unit = $data["supplies_default_unit"];
        $t->lead_time_days = max(0, (int) ($data["lead_time_days"] ?? 0));
        $t->safety_stock = max(0, (int) ($data["safety_stock"] ?? 0));
        if (self::hasKindColumn()) {
            $kind = self::normalizeKind($data['supplies_kind'] ?? self::KIND_SUPPLY);
            $t->supplies_kind = $kind;
            $t->trading_product_variant_id = self::isTradingKind($kind)
                ? (int) ($data['trading_product_variant_id'] ?? 0) ?: null
                : null;
        }
        $t->created_by = Session::get('user') ? Session::get('user')->staff_id : null;
        $t->save();
        return $t->supplies_id;
    }

    function updateSupplies($data)
    {
        $t = Supplies::find($data["supplies_id"]);
        $t->supplies_name = $data["supplies_name"];
        $t->supplies_desc = $data["supplies_desc"];
        $t->supplies_unit = $data["supplies_unit"];
        $t->supplies_alert = $data["supplies_alert"];
        $t->supplies_default_unit = $data["supplies_default_unit"];
        $t->lead_time_days = max(0, (int) ($data["lead_time_days"] ?? 0));
        $t->safety_stock = max(0, (int) ($data["safety_stock"] ?? 0));
        if (self::hasKindColumn()) {
            $kind = self::normalizeKind($data['supplies_kind'] ?? self::KIND_SUPPLY);
            $t->supplies_kind = $kind;
            $t->trading_product_variant_id = self::isTradingKind($kind)
                ? (int) ($data['trading_product_variant_id'] ?? 0) ?: null
                : null;
        }
        $t->created_by = Session::get('user') ? Session::get('user')->staff_id : null;
        $t->save();
        return $t->supplies_id;
    }

    function deleteSupplies($data)
    {
        $t = Supplies::find($data["supplies_id"]);
        $t->status = 0;
        $t->created_by = Session::get('user') ? Session::get('user')->staff_id : null;
        $t->save();

        SuppliesVariant::where("supplies_id", "=", $data["supplies_id"])->update(["status" => 0]);
        SuppliesStock::withoutGlobalScope('active_warehouse')
            ->where("supplies_id", "=", $data["supplies_id"])
            ->update(["status" => 0]);

        // QC21: cascade soft-delete resep BOM yang memakai bahan ini
        (new Bom())->softDeleteBySuppliesIds([(int) $data["supplies_id"]]);
    }

    public function getActiveUnitsForSupplies(int $suppliesId)
    {
        $supplies = self::find($suppliesId);
        if (!$supplies) {
            return collect();
        }

        $unitIds = json_decode($supplies->supplies_unit, true) ?: [];

        return Unit::whereIn('unit_id', $unitIds)
            ->where('status', 1)
            ->get(['unit_id', 'unit_name', 'unit_short_name', 'status']);
    }

    public function isSuppliesUnitActive(int $suppliesId, int $unitId): bool
    {
        return $this->getActiveUnitsForSupplies($suppliesId)
            ->contains(fn ($unit) => (int) $unit->unit_id === (int) $unitId);
    }
}
