<?php

namespace App\Support;

use App\Models\{Bom, BomDetail, LogStock, Product, ProductVariant, ProductionExecutionDocument, ProductionOutputReport,
    ProductionPlanning, ProductionPlanningItem, ProductionWorkOrder, Staff, Supplies, SuppliesStock, Unit};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use RuntimeException;

/** All writes lock the WO before its documents/items; stock moves only at final QC. */
class ProductionExecution
{
    public static function actor(): object
    {
        $user = Session::get('user');
        if (! $user || ! Staff::where('staff_id', $user->staff_id)->where('status', 1)->exists()) {
            throw new RuntimeException('Staf login tidak aktif.');
        }
        return $user;
    }

    public static function snapshot(int $staffId, bool $required = true): array
    {
        $staff = Staff::where('staff_id', $staffId)->where('status', 1)->firstOrFail();
        if ($required && ! $staff->signature_data_uri) {
            throw new RuntimeException('Lengkapi tanda tangan '.$staff->staff_name.' di Master Staf.');
        }
        return ['staff_id' => $staffId, 'name' => $staff->staff_name, 'signature' => $staff->signature_data_uri];
    }

    /** Sama Stock Transfer: kepala cabang gudang aktif, atau Direksi/Developer (elevated). */
    public static function isOps(int $warehouseId): bool
    {
        $user = self::actor();

        return StockTransferApproval::isKepalaOfWarehouse((int) $user->staff_id, $warehouseId)
            || StockTransferApproval::isElevatedApprover($user)
            || (int) $user->role_id === -1;
    }

    /** Sama Stock Transfer: role QC Gudang + assigned gudang aktif, atau Direksi/Developer (elevated). */
    public static function isQc(int $warehouseId): bool
    {
        $user = self::actor();

        return StockTransferApproval::isQcAssignedToWarehouse($user, $warehouseId)
            || StockTransferApproval::isElevatedApprover($user)
            || (int) $user->role_id === -1;
    }

    public static function warehouse(): int
    {
        $user = self::actor();
        $wh = (int) Session::get('active_warehouse_id');
        if ($wh <= 0 || (! in_array((int) $user->role_id, [-1, RoleIds::DEVELOPER], true)
            && ! in_array($wh, Staff::assignedWarehouseIds($user), true))) {
            throw new RuntimeException('Pilih gudang yang ditugaskan kepada Anda.');
        }
        return $wh;
    }

    public static function workOrder(int $id, bool $lock = false, bool $withLabels = false): ProductionWorkOrder
    {
        $wh = self::warehouse();
        $query = ProductionWorkOrder::where('production_work_order_id', $id)->where('warehouse_id', $wh)->where('status', 1);
        if ($withLabels) {
            $query->addSelect([
                'pic_label' => Staff::select('staff_name')
                    ->whereColumn('staff_id', 'production_work_orders.pic_staff_id')->limit(1),
                'planning_label' => ProductionPlanning::select('pp_number')
                    ->whereColumn('production_planning_id', 'production_work_orders.production_planning_id')->limit(1),
            ]);
        }
        if ($lock) $query->lockForUpdate();
        $wo = $query->first();
        if (! $wo) throw new RuntimeException('Work Order tidak ditemukan di gudang aktif.');
        return $wo;
    }

    private static function assertPic(ProductionWorkOrder $wo): void
    {
        $user = self::actor();
        if ((int) $wo->pic_staff_id !== (int) $user->staff_id
            && ! in_array((int) $user->role_id, [-1, RoleIds::DEVELOPER], true)) {
            throw new RuntimeException('Hanya SPV/PIC Work Order yang dapat mengonfirmasi hasil dan bahan.');
        }
    }

    private static function requestId(array $data): string
    {
        $id = trim((string) ($data['request_id'] ?? ''));
        if (! preg_match('/^[A-Za-z0-9_-]{12,64}$/', $id)) throw new RuntimeException('ID konfirmasi tidak valid. Muat ulang form.');
        return $id;
    }

    private static function qty($value, bool $allowZero = false): float
    {
        if (! is_numeric($value) || ! is_finite((float) $value) || (float) $value > 100000000
            || ($allowZero ? (float) $value < 0 : (float) $value <= 0)) {
            throw new RuntimeException('Qty wajib angka positif yang valid.');
        }
        $rounded = round((float) $value, 4);
        if (! $allowZero && $rounded <= 0) throw new RuntimeException('Qty terlalu kecil.');
        return $rounded;
    }

    private static function event(ProductionWorkOrder $wo, string $action, ?int $docId = null, array $meta = []): void
    {
        DB::table('production_execution_events')->insert([
            'production_work_order_id' => $wo->production_work_order_id, 'document_id' => $docId,
            'action' => $action, 'staff_id' => self::actor()->staff_id,
            'meta' => json_encode($meta), 'occurred_at' => now(),
        ]);
    }

    /**
     * Pallet di Hasil WO: dari `qty_per_pallet` master varian, atau infer dari
     * satuan Pallet/Palete/Palet di product_unit + product_relations.
     *
     * @return array{qty:int, base_unit_id:int, base_unit_name:string, pallet_unit_id:?int}
     */
    public static function resolvePalletMeta(?ProductVariant $variant, ?Product $product, int $targetUnitId): array
    {
        $empty = ['qty' => 0, 'base_unit_id' => 0, 'base_unit_name' => '', 'pallet_unit_id' => null];
        if (! $variant || ! $product || $targetUnitId <= 0) {
            return $empty;
        }

        $variantId = (int) $variant->product_variant_id;
        $baseUnitId = (int) $product->unit_id;
        $baseUnit = $baseUnitId > 0 ? Unit::find($baseUnitId) : null;
        $baseName = $baseUnit
            ? (string) ($baseUnit->unit_short_name ?: $baseUnit->unit_name)
            : '';

        $fromVariant = (int) ($variant->qty_per_pallet ?? 0);
        if ($fromVariant > 0 && $baseUnitId > 0) {
            return [
                'qty' => $fromVariant,
                'base_unit_id' => $baseUnitId,
                'base_unit_name' => $baseName,
                'pallet_unit_id' => self::findPalletUnitId($product),
            ];
        }

        $palletUnitId = self::findPalletUnitId($product);
        if ($palletUnitId === null) {
            return $empty;
        }

        foreach ([$baseUnitId, $targetUnitId] as $toUnit) {
            if ($toUnit <= 0) {
                continue;
            }
            if (! ProductUnitStock::canConvertUnits($palletUnitId, $toUnit, $variantId)) {
                continue;
            }
            $n = (int) round(ProductUnitStock::convertQty(1, $palletUnitId, $toUnit, $variantId));
            if ($n <= 0) {
                continue;
            }
            $u = Unit::find($toUnit);

            return [
                'qty' => $n,
                'base_unit_id' => $toUnit,
                'base_unit_name' => $u
                    ? (string) ($u->unit_short_name ?: $u->unit_name)
                    : $baseName,
                'pallet_unit_id' => $palletUnitId,
            ];
        }

        return $empty;
    }

    /** unit_id Pallet/Palete/Palet dari product_unit master (aktif). */
    public static function findPalletUnitId(Product $product): ?int
    {
        $ids = collect(json_decode($product->product_unit ?? '[]', true) ?: [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();
        if ($ids === []) {
            return null;
        }

        $hit = Unit::where('status', 1)
            ->whereIn('unit_id', $ids)
            ->where(function ($q) {
                // pallet / pallete / palette / palet (master satuan)
                $q->whereRaw("LOWER(COALESCE(unit_name,'')) LIKE '%palet%'")
                    ->orWhereRaw("LOWER(COALESCE(unit_short_name,'')) LIKE '%palet%'")
                    ->orWhereRaw("LOWER(COALESCE(unit_name,'')) LIKE '%pallet%'")
                    ->orWhereRaw("LOWER(COALESCE(unit_short_name,'')) LIKE '%pallet%'");
            })
            ->orderBy('unit_id')
            ->first();

        return $hit ? (int) $hit->unit_id : null;
    }

    /** Stock columns are integers: snapshot a representable unit before saving output. */
    private static function stockQuantity(int $variant, int $unit, float $qty): array
    {
        $candidates = array_unique(array_merge(array_reverse(ProductUnitStock::orderedUnitIds($variant)), [$unit]));
        foreach ($candidates as $candidate) {
            if (! ProductUnitStock::canConvertUnits($unit, (int) $candidate, $variant)) continue;
            $converted = ProductUnitStock::convertQty($qty, $unit, (int) $candidate, $variant);
            if ($converted > 0 && $converted <= 100000000 && abs($converted - round($converted)) < 0.000001) {
                return ['stock_unit_id' => (int) $candidate, 'stock_qty' => (int) round($converted)];
            }
        }
        throw new RuntimeException('Qty hasil tidak dapat disimpan utuh pada satuan stok. Gunakan satuan terkecil sesuai master.');
    }

    public static function totals(int $woId): array
    {
        $totals = [];
        foreach (ProductionOutputReport::where('production_work_order_id', $woId)->get() as $report) {
            foreach ($report->items as $row) {
                $totals[$row['ppi_id']] = ($totals[$row['ppi_id']] ?? 0) + $row['target_qty'];
            }
        }
        return $totals;
    }

    public static function report(int $woId, array $data): array
    {
        return DB::transaction(function () use ($woId, $data) {
            $wo = self::workOrder($woId, true);
            self::assertPic($wo);
            $key = self::requestId($data);
            $existing = ProductionOutputReport::where('production_work_order_id', $woId)->where('request_id', $key)->first();
            if ($existing) return ['status' => 1, 'report_id' => $existing->id, 'duplicate' => true];
            if ($wo->production_completed_at || $wo->closed_at) throw new RuntimeException('Hasil WO sudah lengkap; tidak dapat ditambah lagi.');
            self::assertMaterialsTakenBeforeReport($woId);
            $signature = self::snapshot((int) self::actor()->staff_id);
            $items = ProductionPlanningItem::where('production_work_order_id', $woId)->where('status', 1)->lockForUpdate()->get()->keyBy('ppi_id');
            $input = $data['items'] ?? [];
            if (! is_array($input) || ! $input) throw new RuntimeException('Isi minimal satu hasil produksi.');
            ProductUnitStock::clearCache();
            $rows = [];
            foreach ($input as $row) {
                $item = $items->get((int) ($row['ppi_id'] ?? 0));
                if (! $item) throw new RuntimeException('Item bukan milik WO ini.');
                $variant = ProductVariant::where('product_variant_id', $item->product_variant_id)->where('status', 1)->firstOrFail();
                $product = Product::findOrFail($variant->product_id);
                $qty = self::qty($row['qty'] ?? null);
                $unitId = (int) $item->unit_id;
                // Qty hasil dibaca pada satuan planning; satuan lain (pcs, PALLET) ditolak.
                if ((string) ($row['unit_id'] ?? '') === 'pallet'
                    || (int) ($row['unit_id'] ?? 0) !== $unitId) {
                    throw new RuntimeException('Satuan hasil harus sesuai satuan Production Planning.');
                }
                if (! Unit::where('unit_id', $unitId)->where('status', 1)->exists()) {
                    throw new RuntimeException('Satuan Production Planning tidak aktif.');
                }
                $actual = $qty;
                $targetQty = round($actual, 4);
                if ($targetQty <= 0) throw new RuntimeException('Qty hasil terlalu kecil.');
                $stock = self::stockQuantity((int) $variant->product_variant_id, $unitId, $actual);
                $rows[] = $stock + [
                    'ppi_id' => (int) $item->ppi_id, 'product_variant_id' => (int) $variant->product_variant_id,
                    'product_id' => (int) $product->product_id, 'product_name' => $item->product_name,
                    'input_qty' => $qty, 'input_unit' => $unitId,
                    'unit_id' => $unitId, 'qty' => $actual, 'target_unit_id' => $unitId,
                    'target_qty' => $targetQty, 'qty_per_pallet' => null,
                    'pallet_number' => mb_substr(trim((string) ($row['pallet_number'] ?? '')), 0, 100),
                ];
            }
            $report = ProductionOutputReport::create([
                'production_work_order_id' => $woId, 'request_id' => $key, 'items' => $rows,
                'created_by' => self::actor()->staff_id, 'actor_snapshot' => $signature, 'confirmed_at' => now(),
            ]);
            self::event($wo, 'output_confirmed', null, ['report_id' => $report->id]);
            $totals = self::totals($woId);
            // Sync hasil ke item SPK/PP (kolom Hasil di cetak SPKP)
            foreach ($items as $item) {
                $item->actual_qty = round((float) ($totals[$item->ppi_id] ?? 0), 4);
                $item->save();
            }
            $complete = $items->isNotEmpty() && $items->every(fn ($item) => ($totals[$item->ppi_id] ?? 0) + 0.0001 >= (float) $item->qty);
            $fgId = null;
            if ($complete) {
                // Target penuh → Completed + Form Gudang. Stok/jam/Tally baru setelah Ops+QC.
                $fgId = self::issueWarehouseForm($wo, $items, $totals, $signature, $key);
            }

            return [
                'status' => 1,
                'report_id' => $report->id,
                'production_complete' => $complete,
                'wo_done' => $complete,
                'document_id' => $fgId,
            ];
        });
    }

    /**
     * Target tercapai: tandai produksi selesai + terbitkan Form Gudang (awaiting_qc).
     * execution_status tetap inprod — baru done setelah ACC QC → Kepala Ops (kredit stok + closed_at).
     */
    private static function issueWarehouseForm(
        ProductionWorkOrder $wo,
        $items,
        array $totals,
        array $signature,
        string $reportKey
    ): int {
        $woId = (int) $wo->production_work_order_id;
        $existing = ProductionExecutionDocument::where('production_work_order_id', $woId)
            ->where('type', 'warehouse')
            ->whereNotIn('document_status', ['cancelled'])
            ->lockForUpdate()
            ->first();
        if ($existing) {
            return (int) $existing->id;
        }

        // Agregat stock_legs per baris PP dari semua laporan output.
        $legsByPpi = [];
                    foreach (ProductionOutputReport::where('production_work_order_id', $woId)->get() as $output) {
                        foreach ($output->items as $entry) {
                $ppi = (int) $entry['ppi_id'];
                $unit = (int) $entry['stock_unit_id'];
                if (! isset($legsByPpi[$ppi])) {
                    $legsByPpi[$ppi] = [];
                }
                $legsByPpi[$ppi][$unit] = ($legsByPpi[$ppi][$unit] ?? 0) + (int) $entry['stock_qty'];
            }
        }

        $fgItems = [];
        foreach ($items as $item) {
            $ppi = (int) $item->ppi_id;
            $actual = round((float) ($totals[$ppi] ?? 0), 4);
            $variant = ProductVariant::find($item->product_variant_id);
            $fgItems[] = [
                'ppi_id' => $ppi,
                'product_variant_id' => (int) $item->product_variant_id,
                'product_id' => (int) ($variant->product_id ?? 0),
                'product_name' => $item->product_name,
                'unit_id' => (int) $item->unit_id,
                'unit_label' => $item->unit_label,
                'requested_qty' => $actual,
                'received_qty' => null,
                'excess_qty' => max(0, $actual - (float) $item->qty),
                'stock_legs' => $legsByPpi[$ppi] ?? [],
            ];
        }

        $doc = self::createDocument(
            $wo,
            'warehouse',
            'fg-'.$reportKey,
            $fgItems,
            ['pic' => $signature]
        );

        // Produksi selesai, tapi WO/PP belum Completed sampai Form Gudang di-ACC final.
        $wo->production_completed_at = now();
        if ($wo->execution_status !== 'inprod') {
            $wo->execution_status = 'inprod';
        }
        $wo->save();
        self::event($wo, 'production_completed', $doc->id, ['totals' => $totals]);

        return (int) $doc->id;
    }

    /**
     * PP → done hanya bila semua WO aktif sudah closed (Form Gudang ACC QC → Ops).
     */
    private static function syncPlanningDoneIfAllWosComplete(int $ppId): void
    {
        $pp = ProductionPlanning::whereKey($ppId)->lockForUpdate()->firstOrFail();
        if ($pp->pp_status === 'done') {
            return;
        }
        $hasWo = ProductionWorkOrder::where('production_planning_id', $ppId)
            ->where('status', 1)
            ->exists();
        if (! $hasWo) {
            return;
        }
        $incomplete = ProductionWorkOrder::where('production_planning_id', $ppId)
            ->where('status', 1)
            ->whereNull('closed_at')
            ->exists();
        if ($incomplete) {
            return;
        }
        $pp->pp_status = 'done';
        $pp->save();
    }

    /** Setelah ACC final Form Gudang (QC → Ops): WO Completed + sync PP. */
    private static function closeWorkOrderAfterFg(ProductionWorkOrder $wo): void
    {
        if ($wo->closed_at) {
            return;
        }
        $wo->closed_at = now();
        $wo->execution_status = 'done';
        if (! $wo->production_completed_at) {
            $wo->production_completed_at = $wo->closed_at;
        }
        $wo->save();
        self::event($wo, 'closed', null, ['via' => 'fg_ops']);

        self::syncPlanningDoneIfAllWosComplete((int) $wo->production_planning_id);
    }

    private static function createDocument(ProductionWorkOrder $wo, string $type, string $key, array $items, array $signatures): ProductionExecutionDocument
    {
        $doc = ProductionExecutionDocument::create([
            'production_work_order_id' => $wo->production_work_order_id, 'warehouse_id' => $wo->warehouse_id,
            'type' => $type, 'request_id' => $key, 'items' => $items, 'signatures' => $signatures,
            'created_by' => self::actor()->staff_id, 'confirmed_at' => now(),
            // QC dulu, baru Kepala Ops (selaras Sales Order / Pengiriman).
            'document_status' => in_array($type, ['warehouse', 'material_issue', 'material_return'], true)
                ? 'awaiting_qc'
                : 'awaiting_ops',
        ]);
        $prefix = ['warehouse' => 'FG', 'material_issue' => 'STB', 'material_return' => 'KBB'][$type];
        $doc->number = $prefix.'-'.str_pad((string) $doc->id, 4, '0', STR_PAD_LEFT);
        $doc->save();
        self::event($wo, 'document_created', $doc->id, ['type' => $type]);
        return $doc;
    }

    /**
     * Validasi qty terima vs qty PIC; tulis received_qty ke baris dokumen.
     *
     * @param  array<int, mixed>  $received
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private static function applyReceivedQtys(ProductionExecutionDocument $doc, array $received, array $rows): array
    {
        foreach ($rows as $index => &$row) {
            if (! array_key_exists($index, $received)) {
                if (in_array($doc->type, ['warehouse', 'material_issue', 'material_return'], true)) {
                    $qty = self::qty($row['requested_qty'] ?? null);
                } else {
                    throw new RuntimeException('Isi qty terima untuk setiap baris.');
                }
            } else {
                $qty = self::qty($received[$index]);
            }
            if (abs($qty - (float) $row['requested_qty']) > 0.0001) {
                throw new RuntimeException('Qty terima harus sesuai qty yang dikonfirmasi PIC.');
            }
            $row['received_qty'] = $qty;
        }
        unset($row);

        return $rows;
    }

    /** Cek stok cukup sebelum potong (ACC final ambil bahan). */
    private static function assertMaterialIssueStock(ProductionWorkOrder $wo, array $rows): void
    {
        foreach ($rows as $row) {
            $qty = self::qty($row['received_qty'] ?? $row['requested_qty'] ?? null);
            $supply = Supplies::find($row['supplies_id'] ?? 0);
            if (! $supply) {
                throw new RuntimeException('Bahan tidak ditemukan.');
            }
            $available = self::availableSuppliesQty(
                (int) $wo->warehouse_id,
                (int) $supply->supplies_id,
                (int) ($row['unit_id'] ?? 0),
                $supply
            );
            if ($available + 0.0001 < $qty) {
                $unitLabel = $row['unit_label'] ?? '';
                throw new RuntimeException(
                    'Stok tidak cukup untuk ACC: '.$supply->supplies_name
                    .' (butuh '.$qty.($unitLabel ? ' '.$unitLabel : '').', tersedia '.$available.').'
                );
            }
        }
    }

    /** Mutasi stok (FG kredit / STB potong / KBB kembali) setelah approval final. */
    private static function applyDocumentStockMoves(ProductionWorkOrder $wo, ProductionExecutionDocument $doc, array $rows): void
    {
        if ($doc->type === 'material_issue') {
            self::assertMaterialIssueStock($wo, $rows);
        }
        foreach ($rows as $row) {
            $qty = self::qty($row['received_qty'] ?? null);
            if ($doc->type === 'warehouse') {
                ProductVariant::whereKey($row['product_variant_id'])->lockForUpdate()->firstOrFail();
                foreach (($row['stock_legs'] ?? []) as $stockUnit => $stockQty) {
                    $add = ProductUnitStock::addQty(
                        (int) $wo->warehouse_id,
                        $row['product_id'],
                        $row['product_variant_id'],
                        (int) $stockUnit,
                        $stockQty,
                        $doc->number,
                        'Hasil '.$wo->wo_number.' / '.$doc->number,
                        false
                    );
                    if (! $add['ok']) {
                        throw new RuntimeException($add['message'] ?? 'Gagal masuk stok.');
                    }
                }
            } else {
                self::moveMaterial($wo, $doc, $row, $qty);
            }
        }
    }

    public static function approve(int $documentId, string $stage, array $data): array
    {
        return DB::transaction(function () use ($documentId, $stage, $data) {
            $ref = ProductionExecutionDocument::findOrFail($documentId);
            $wo = self::workOrder((int) $ref->production_work_order_id, true);
            $doc = ProductionExecutionDocument::whereKey($documentId)->lockForUpdate()->firstOrFail();
            if (! in_array($stage, ['ops', 'qc'], true)) {
                throw new RuntimeException('Tahap approval tidak valid.');
            }
            if (! ($stage === 'ops' ? self::isOps((int) $wo->warehouse_id) : self::isQc((int) $wo->warehouse_id))) {
                throw new RuntimeException('Anda bukan petugas approval tahap ini di gudang aktif.');
            }
            if ($doc->document_status === 'approved') {
                return ['status' => 1, 'duplicate' => true];
            }
            if ($stage === 'qc' && $doc->qc_approved_at) {
                return ['status' => 1, 'duplicate' => true];
            }
            if ($stage === 'ops' && $doc->ops_approved_at) {
                return ['status' => 1, 'duplicate' => true];
            }
            if ($doc->document_status !== 'awaiting_'.$stage) {
                throw new RuntimeException('Approval harus berurutan: Staf QC Gudang lalu Kepala Operasional.');
            }

            // Legacy mid-flight: Ops sudah ACC → QC masih tahap final + stok.
            $legacyOpsFirst = $stage === 'qc'
                && $doc->document_status === 'awaiting_qc'
                && $doc->ops_approved_at
                && ! $doc->qc_approved_at;

            $signatures = $doc->signatures ?? [];
            $signatures[$stage] = self::snapshot((int) self::actor()->staff_id);
            $now = now();

            if ($stage === 'qc') {
                $rows = self::applyReceivedQtys($doc, $data['received'] ?? [], $doc->items ?? []);
                $doc->items = $rows;
                $doc->qc_approved_by = self::actor()->staff_id;
                $doc->qc_approved_at = $now;
                if ($legacyOpsFirst) {
                $block = PendingStockSoftBlock::messageIfAnyDomainBlocked((int) $wo->warehouse_id);
                    if ($block) {
                        throw new RuntimeException($block);
                    }
                    self::applyDocumentStockMoves($wo, $doc, $rows);
                    $doc->warehouse_at = $now;
                    $doc->document_status = 'approved';
                    if ($doc->type === 'warehouse') {
                        $doc->tally_number = 'TLY-'.$now->format('ymd').'-'.str_pad((string) $doc->id, 4, '0', STR_PAD_LEFT);
                        }
                    } else {
                    $doc->document_status = 'awaiting_ops';
                }
            } else {
                $doc->ops_approved_by = self::actor()->staff_id;
                $doc->ops_approved_at = $now;
                if ($doc->qc_approved_at) {
                    $block = PendingStockSoftBlock::messageIfAnyDomainBlocked((int) $wo->warehouse_id);
                    if ($block) {
                        throw new RuntimeException($block);
                    }
                    $rows = $doc->items ?? [];
                    foreach ($rows as $row) {
                        if ($row['received_qty'] === null || $row['received_qty'] === '') {
                            throw new RuntimeException('Qty QC belum lengkap — ACC QC ulang.');
                        }
                    }
                    self::applyDocumentStockMoves($wo, $doc, $rows);
                $doc->warehouse_at = $now;
                $doc->document_status = 'approved';
                    if ($doc->type === 'warehouse') {
                        $doc->tally_number = 'TLY-'.$now->format('ymd').'-'.str_pad((string) $doc->id, 4, '0', STR_PAD_LEFT);
                    }
                } else {
                    // Legacy: Ops dulu (dokumen lama yang belum dimigrasi).
                    $doc->document_status = 'awaiting_qc';
                }
            }

            $doc->signatures = $signatures;
            $doc->save();
            self::event($wo, $stage.'_approved', $doc->id);
            if ($doc->document_status === 'approved' && $doc->type === 'warehouse') {
                self::closeWorkOrderAfterFg($wo);
            }

            return ['status' => 1, 'document_id' => $doc->id, 'tally_number' => $doc->tally_number];
        });
    }

    public static function initializeMaterials(ProductionWorkOrder $wo): void
    {
        $doc = self::createDocument($wo, 'material_issue', 'assignment-materials', [], []);
        $doc->document_status = 'awaiting_pic';
        $doc->save();
    }

    public static function cancelMaterial(int $documentId): array
    {
        return DB::transaction(function () use ($documentId) {
            $ref = ProductionExecutionDocument::findOrFail($documentId);
            $wo = self::workOrder((int) $ref->production_work_order_id, true);
            self::assertPic($wo);
            $doc = ProductionExecutionDocument::whereKey($documentId)->lockForUpdate()->firstOrFail();
            if (!in_array($doc->type, ['material_issue','material_return'], true) || $doc->document_status === 'approved' || $wo->closed_at) throw new RuntimeException('Hanya permintaan bahan yang belum di-ACC dapat dibatalkan.');
            $doc->document_status = 'cancelled'; $doc->save();
            self::event($wo, 'material_cancelled', $doc->id);
            return ['status'=>1];
        });
    }

    public static function noMaterials(int $woId): array
    {
        return DB::transaction(function () use ($woId) {
            $wo = self::workOrder($woId, true);
            self::assertPic($wo);
            $doc = ProductionExecutionDocument::where('production_work_order_id', $woId)->where('document_status', 'awaiting_pic')->lockForUpdate()->first();
            if (!$doc) throw new RuntimeException('Draft serah terima bahan tidak ditemukan.');
            $doc->document_status = 'approved';
            $doc->notes = 'PIC menyatakan tidak ada bahan yang diminta melalui WO ini.';
            $doc->signatures = ['pic'=>self::snapshot((int) self::actor()->staff_id)];
            $doc->confirmed_at = now();
            $doc->save();
            self::event($wo, 'no_materials_confirmed', $doc->id);
            return ['status'=>1];
        });
    }

    public static function acknowledge(int $documentId, string $role): array
    {
        return DB::transaction(function () use ($documentId, $role) {
            if (! in_array($role, ['hand_pallet', 'palletized'], true)) throw new RuntimeException('Peran konfirmasi tidak valid.');
            $ref = ProductionExecutionDocument::findOrFail($documentId);
            $wo = self::workOrder((int) $ref->production_work_order_id, true);
            $doc = ProductionExecutionDocument::whereKey($documentId)->lockForUpdate()->firstOrFail();
            if ($doc->type !== 'warehouse' || $doc->document_status !== 'awaiting_ops') {
                throw new RuntimeException('Konfirmasi penanganan dilakukan setelah ACC QC, sebelum ACC Kepala Operasional.');
            }
            $signatures = $doc->signatures;
            if (isset($signatures[$role])) {
                if ((int) $signatures[$role]['staff_id'] === (int) self::actor()->staff_id) return ['status' => 1];
                throw new RuntimeException('Peran sudah dikonfirmasi oleh staf lain.');
            }
            $signatures[$role] = self::snapshot((int) self::actor()->staff_id) + ['confirmed_at' => now()->toDateTimeString()];
            $doc->signatures = $signatures;
            $doc->save();
            self::event($wo, $role.'_confirmed', $doc->id);
            return ['status' => 1];
        });
    }

    public static function materialBalance(int $woId): array
    {
        $balance = [];
        foreach (ProductionExecutionDocument::where('production_work_order_id', $woId)->where('document_status', 'approved')->whereIn('type', ['material_issue','material_return'])->get() as $doc) {
            foreach ($doc->items as $row) {
                $key = $row['supplies_id'].':'.$row['unit_id'];
                if (!isset($balance[$key])) {
                    $balance[$key] = [
                        'supplies_id' => (int) $row['supplies_id'],
                        'unit_id' => (int) $row['unit_id'],
                        'name' => $row['product_name'],
                        'unit' => $row['unit_label'],
                        'qty' => 0,
                    ];
                }
                $balance[$key]['qty'] += ($doc->type === 'material_issue' ? 1 : -1) * (float) $row['received_qty'];
            }
        }

        if ($balance === []) {
            return [];
        }

        // Saran dipakai & kembalikan: hasil FG aktual × resep BOM (satuan bahan = satuan di BOM).
        $used = self::materialUsageFromOutput($woId);
        $out = [];
        foreach ($balance as $key => $row) {
            $held = max(0, round((float) $row['qty'], 4));
            if ($held <= 0.0001) {
                continue;
            }
            $usedQty = round((float) ($used[$key] ?? 0), 4);
            $suggestReturn = max(0, round($held - $usedQty, 4));
            if ($suggestReturn > $held) {
                $suggestReturn = $held;
            }
            $out[] = $row + [
                'qty' => $held,
                'used_qty' => $usedQty,
                'suggest_return_qty' => $suggestReturn,
            ];
        }

        return $out;
    }

    /**
     * WO punya resep BOM? Kalau tidak, gate ambil bahan tidak berlaku.
     */
    public static function woHasBomRecipe(int $woId): bool
    {
        $pvIds = ProductionPlanningItem::where('production_work_order_id', $woId)
            ->where('status', 1)
            ->pluck('product_variant_id')
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->filter()
            ->values()
            ->all();
        if ($pvIds === []) {
            return false;
        }

        return Bom::where('status', 1)->whereIn('product_id', $pvIds)->exists();
    }

    /**
     * Sudah ada pengambilan bahan (STB approved / antri ACC) dengan qty > 0.
     */
    public static function hasTakenMaterials(int $woId): bool
    {
        $docs = ProductionExecutionDocument::where('production_work_order_id', $woId)
            ->where('type', 'material_issue')
            ->whereIn('document_status', ['approved', 'awaiting_ops', 'awaiting_qc'])
            ->get(['items']);
        foreach ($docs as $doc) {
            foreach (is_array($doc->items) ? $doc->items : [] as $row) {
                $qty = (float) ($row['received_qty'] ?? $row['requested_qty'] ?? 0);
                if ($qty > 0.0001) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Siap Sudah Diproduksi: kalau ada resep → wajib sudah ambil bahan ≥1×. */
    public static function materialsReadyForReport(int $woId): bool
    {
        if (! self::woHasBomRecipe($woId)) {
            return true;
        }

        return self::hasTakenMaterials($woId);
    }

    public static function assertMaterialsTakenBeforeReport(int $woId): void
    {
        if (! self::materialsReadyForReport($woId)) {
            throw new RuntimeException(
                'Ambil bahan mentah dulu (minimal 1× sesuai resep) sebelum mencatat hasil / Sudah Diproduksi.'
            );
        }
    }

    /**
     * Bahan terpakai dari hasil FG aktual × BOM.
     * Qty FG dikonversi ke satuan BOM, lalu × bom_detail (satuan bahan di resep).
     *
     * @return array<string, float> key "supplies_id:unit_id" => used qty
     */
    public static function materialUsageFromOutput(int $woId): array
    {
        $planItems = ProductionPlanningItem::where('production_work_order_id', $woId)->where('status', 1)->get();
        if ($planItems->isEmpty()) {
            return [];
        }
        $totals = self::totals($woId);
        $pvIds = $planItems->pluck('product_variant_id')->map(fn ($v) => (int) $v)->unique()->filter()->values()->all();
        $bomsByPv = $pvIds
            ? Bom::where('status', 1)->whereIn('product_id', $pvIds)->get()->keyBy(fn ($b) => (int) $b->product_id)
            : collect();
        $bomIds = $bomsByPv->pluck('bom_id')->map(fn ($v) => (int) $v)->unique()->filter()->values()->all();
        $detailsByBom = $bomIds
            ? BomDetail::whereIn('bom_id', $bomIds)->where('status', 1)->get()->groupBy('bom_id')
            : collect();

        $used = [];
        foreach ($planItems as $item) {
            $pvId = (int) $item->product_variant_id;
            $bom = $bomsByPv->get($pvId);
            if (! $bom) {
                continue;
            }
            // Pakai hasil aktual; fallback target kalau belum ada laporan (edge).
            $fgQty = (float) ($totals[$item->ppi_id] ?? 0);
            if ($fgQty <= 0) {
                $fgQty = (float) $item->qty;
            }
            $fgInBomUnit = ProductUnitStock::convertQty(
                $fgQty,
                (int) $item->unit_id,
                (int) $bom->unit_id,
                $pvId
            );
            $bomQty = (float) $bom->bom_qty;
            if ($bomQty <= 0 || $fgInBomUnit <= 0) {
                continue;
            }
            // Proporsional (bukan floor) — hasil 1.5 batch → bahan 1.5×
            $batches = $fgInBomUnit / $bomQty;
            foreach ($detailsByBom->get((int) $bom->bom_id, collect()) as $bd) {
                $sid = (int) $bd->supplies_id;
                $uid = (int) $bd->unit_id;
                if ($sid <= 0 || $uid <= 0) {
                    continue;
                }
                $key = $sid.':'.$uid;
                $used[$key] = ($used[$key] ?? 0) + ((float) $bd->bom_detail_qty) * $batches;
            }
        }

        return $used;
    }

    /**
     * Agregat serah terima FORM-OPS-08: QTY Terima = riwayat ambil ("30 + 40 + 50"), Total = jumlah.
     *
     * @return array{wo: ProductionWorkOrder, pp: ProductionPlanning|null, items: array<int, array<string, mixed>>, pic_name: string|null}
     */
    public static function materialHandoverPayload(int $woId): array
    {
        $wo = self::workOrder($woId);
        $terima = [];
        $kembali = [];
        $docs = ProductionExecutionDocument::where('production_work_order_id', $woId)
            ->whereIn('type', ['material_issue', 'material_return'])
            ->whereNotIn('document_status', ['cancelled', 'awaiting_pic'])
            ->orderBy('id')
            ->get();
        foreach ($docs as $doc) {
            foreach ($doc->items ?? [] as $row) {
                $key = ((int) $row['supplies_id']).':'.((int) $row['unit_id']);
                $qty = (float) ($row['received_qty'] ?? $row['requested_qty'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                if ($doc->type === 'material_issue' && $doc->document_status === 'approved') {
                    if (! isset($terima[$key])) {
                        $terima[$key] = [
                            'supplies_id' => (int) $row['supplies_id'],
                            'unit_id' => (int) $row['unit_id'],
                            'name' => $row['product_name'] ?? '—',
                            'unit' => $row['unit_label'] ?? '',
                            'qty_parts' => [],
                        ];
                    }
                    // Satu baris per ACC ambil (riwayat) — tampil "30 + 40 + 50"
                    $terima[$key]['qty_parts'][] = $qty;
                }
                if ($doc->type === 'material_return') {
                    if (! isset($kembali[$key])) {
                        $kembali[$key] = 0.0;
                    }
                    $kembali[$key] += $qty;
                }
            }
        }
        $items = [];
        $i = 0;
        foreach ($terima as $key => $row) {
            $i++;
            $parts = $row['qty_parts'];
            $total = array_sum($parts);
            $items[] = [
                'no' => $i,
                'name' => $row['name'],
                'qty_terima' => self::formatQtyHistory($parts),
                'total' => $total,
                'qty_kembali' => (float) ($kembali[$key] ?? 0),
                'unit' => $row['unit'],
            ];
        }

        return [
            'wo' => $wo,
            'pp' => ProductionPlanning::find($wo->production_planning_id),
            'items' => $items,
            'pic_name' => Staff::find($wo->pic_staff_id)?->staff_name,
        ];
    }

    /** Format riwayat qty: 30 + 40 + 50 (tanpa desimal sia-sia). */
    private static function formatQtyHistory(array $parts): string
    {
        $fmt = static function (float $n): string {
            if (abs($n - round($n)) < 0.0001) {
                return (string) (int) round($n);
            }

            return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
        };

        return implode(' + ', array_map($fmt, $parts));
    }

    /**
     * Saran bahan dari resep (BOM) item WO — agregat per supplies+unit, stok gudang, sisa vs sudah diambil.
     *
     * Includes the Ambil Bahan header so the modal can skip the full WO detail request.
     */
    public static function materialRecipe(int $woId): array
    {
        $wo = self::workOrder($woId, withLabels: true);
        $whId = (int) $wo->warehouse_id;
        $planItems = ProductionPlanningItem::where('production_work_order_id', $woId)->where('status', 1)
            ->get(['product_variant_id', 'product_name', 'qty', 'unit_id']);
        $needs = [];
        $missingBom = [];

        // Batch BOM + detail — 2 query, bukan 2× per item WO.
        $pvIds = $planItems->pluck('product_variant_id')->map(fn ($v) => (int) $v)->unique()->filter()->values()->all();
        $bomsByPv = $pvIds
            ? Bom::where('status', 1)->whereIn('product_id', $pvIds)->get(['bom_id', 'product_id', 'unit_id', 'bom_qty'])->keyBy(fn ($b) => (int) $b->product_id)
            : collect();
        $bomIds = $bomsByPv->pluck('bom_id')->map(fn ($v) => (int) $v)->unique()->filter()->values()->all();
        $detailsByBom = $bomIds
            ? BomDetail::whereIn('bom_id', $bomIds)->where('status', 1)->get(['bom_id', 'supplies_id', 'unit_id', 'bom_detail_qty'])->groupBy('bom_id')
            : collect();

        $conversionIds = [];
        foreach ($planItems as $item) {
            $bom = $bomsByPv->get((int) $item->product_variant_id);
            if ($bom && (int) $item->unit_id !== (int) $bom->unit_id) {
                $conversionIds[] = (int) $item->product_variant_id;
            }
        }
        ProductUnitStock::preloadRelations($conversionIds);

        foreach ($planItems as $item) {
            $pvId = (int) $item->product_variant_id;
            $bom = $bomsByPv->get($pvId);
            if (! $bom) {
                $missingBom[] = (string) ($item->product_name ?: ('SKU #'.$pvId));
                continue;
            }
            $itemInBomUnit = ProductUnitStock::convertQty(
                (float) $item->qty,
                (int) $item->unit_id,
                (int) $bom->unit_id,
                $pvId
            );
            $bomQty = (float) $bom->bom_qty;
            if ($bomQty <= 0 || $itemInBomUnit <= 0) {
                continue;
            }
            $batches = (int) floor($itemInBomUnit / $bomQty);
            if ($batches <= 0) {
                $batches = 1;
            }

            foreach ($detailsByBom->get((int) $bom->bom_id, collect()) as $bd) {
                $sid = (int) $bd->supplies_id;
                $uid = (int) $bd->unit_id;
                if ($sid <= 0 || $uid <= 0) {
                    continue;
                }
                $key = $sid.':'.$uid;
                if (! isset($needs[$key])) {
                    $needs[$key] = [
                        'supplies_id' => $sid,
                        'unit_id' => $uid,
                        'recipe_qty' => 0.0,
                    ];
                }
                $needs[$key]['recipe_qty'] += ((float) $bd->bom_detail_qty) * $batches;
            }
        }

        // Satu query: agregat "sudah ambil" + riwayat STB (hindari 2× scan dokumen).
        $docs = ProductionExecutionDocument::where('production_work_order_id', $woId)
            ->whereIn('type', ['material_issue', 'material_return'])
            ->whereIn('document_status', ['approved', 'awaiting_ops', 'awaiting_qc'])
            ->orderByDesc('id')
            ->get(['id', 'number', 'type', 'document_status', 'items', 'confirmed_at', 'ops_approved_at', 'qc_approved_at', 'created_at']);

        // Sudah = hanya ACC penuh (approved). Menunggu QC/Ops masuk log + committed (supaya saran ambil tidak dobel).
        $taken = [];
        $committed = [];
        /** @var array<string, list<array<string, mixed>>> $takeLogByKey */
        $takeLogByKey = [];
        $history = [];
        foreach ($docs as $doc) {
            $rows = is_array($doc->items) ? $doc->items : [];
            if ($doc->type === 'material_issue') {
                $histItems = [];
                $takenAt = $doc->confirmed_at ?: $doc->created_at;
                $takenAtStr = $takenAt ? (string) $takenAt : null;
                $isApproved = $doc->document_status === 'approved';
                foreach ($rows as $row) {
                    $sid = (int) ($row['supplies_id'] ?? 0);
                    $uid = (int) ($row['unit_id'] ?? 0);
                    $key = $sid.':'.$uid;
                    $qty = $isApproved
                        ? (float) ($row['received_qty'] ?? $row['requested_qty'] ?? 0)
                        : (float) ($row['requested_qty'] ?? 0);
                    // Qty 0 = tidak ambil — jangan masuk log / agregat
                    if ($qty <= 0 || $sid <= 0) {
                        continue;
                    }
                    $committed[$key] = ($committed[$key] ?? 0) + $qty;
                    if ($isApproved) {
                        $taken[$key] = ($taken[$key] ?? 0) + $qty;
                    }
                    $line = [
                        'supplies_id' => $sid,
                        'unit_id' => $uid,
                        'name' => (string) ($row['product_name'] ?? $row['supplies_name'] ?? '—'),
                        'unit' => (string) ($row['unit_label'] ?? $row['unit'] ?? '—'),
                        'qty' => round($qty, 4),
                    ];
                    $histItems[] = $line;
                    $takeLogByKey[$key][] = [
                        'doc_id' => (int) $doc->id,
                        'number' => (string) ($doc->number ?: '—'),
                        'status' => (string) $doc->document_status,
                        'taken_at' => $takenAtStr,
                        'qty' => round($qty, 4),
                        'unit' => $line['unit'],
                    ];
                }
                if ($histItems !== []) {
                    $history[] = [
                        'id' => (int) $doc->id,
                        'number' => (string) ($doc->number ?: '—'),
                        'status' => (string) $doc->document_status,
                        'taken_at' => $takenAtStr,
                        'ops_approved_at' => $doc->ops_approved_at ? (string) $doc->ops_approved_at : null,
                        'qc_approved_at' => $doc->qc_approved_at ? (string) $doc->qc_approved_at : null,
                        'items_count' => count($histItems),
                        'items' => $histItems,
                    ];
                }
            } elseif ($doc->type === 'material_return' && $doc->document_status === 'approved') {
                foreach ($rows as $row) {
                    $key = ((int) ($row['supplies_id'] ?? 0)).':'.((int) ($row['unit_id'] ?? 0));
                    $qty = (float) ($row['received_qty'] ?? 0);
                    if ($qty <= 0) {
                        continue;
                    }
                    $taken[$key] = ($taken[$key] ?? 0) - $qty;
                    $committed[$key] = ($committed[$key] ?? 0) - $qty;
                }
            }
        }

        $supplyIds = collect($needs)->pluck('supplies_id')->unique()->filter()->values()->all();
        $unitIds = collect($needs)->pluck('unit_id')->unique()->filter()->values()->all();
        $suppliesById = $supplyIds
            ? Supplies::whereIn('supplies_id', $supplyIds)->get()->keyBy('supplies_id')
            : collect();
        $unitsById = $unitIds
            ? Unit::whereIn('unit_id', $unitIds)->get(['unit_id', 'unit_name', 'unit_short_name'])->keyBy('unit_id')
            : collect();

        // Satu agregat stok bahan non-trading (bukan SUM per baris).
        $nonTradingIds = $suppliesById
            ->filter(fn ($s) => ! Supplies::isTradingKind($s->supplies_kind ?? null))
            ->keys()
            ->map(fn ($id) => (int) $id)
            ->all();
        $stockMap = [];
        if ($nonTradingIds !== []) {
            $stockRows = SuppliesStock::withoutGlobalScope('active_warehouse')
                ->where('warehouse_id', $whId)
                ->whereIn('supplies_id', $nonTradingIds)
                ->whereIn('unit_id', $unitIds)
                ->where('status', 1)
                ->selectRaw('supplies_id, unit_id, SUM(ss_stock) as qty')
                ->groupBy('supplies_id', 'unit_id')
                ->get();
            foreach ($stockRows as $sr) {
                $stockMap[((int) $sr->supplies_id).':'.((int) $sr->unit_id)] = (float) $sr->qty;
            }
        }

        $out = [];
        foreach ($needs as $key => $need) {
            $supply = $suppliesById->get($need['supplies_id']);
            $unit = $unitsById->get($need['unit_id']);
            if (! $supply || ! $unit) {
                continue;
            }
            $isTrading = Supplies::isTradingKind($supply->supplies_kind ?? null);
            if ($isTrading) {
                $available = self::availableSuppliesQty($whId, (int) $need['supplies_id'], (int) $need['unit_id'], $supply);
            } else {
                $available = (float) ($stockMap[$key] ?? 0);
            }
            $already = (float) ($taken[$key] ?? 0);
            // Saran ambil kurangi juga antrian ACC (QC/Ops) supaya tidak dobel request
            $suggest = max(0, round($need['recipe_qty'] - (float) ($committed[$key] ?? 0), 4));
            $out[] = [
                'supplies_id' => (int) $need['supplies_id'],
                'name' => (string) $supply->supplies_name,
                'unit_id' => (int) $need['unit_id'],
                'unit' => (string) ($unit->unit_short_name ?: $unit->unit_name),
                'recipe_qty' => round($need['recipe_qty'], 4),
                'taken_qty' => round($already, 4),
                'suggest_qty' => $suggest,
                'available' => round($available, 4),
                'is_trading' => $isTrading ? 1 : 0,
                // Log per bahan (qty > 0 saja) — accordion di baris resep
                'take_log' => $takeLogByKey[$key] ?? [],
            ];
        }

        usort($out, fn ($a, $b) => strcmp($a['name'], $b['name']));

        $user = Session::get('user'); // Validated by workOrder() via warehouse().
        $canIssue = (int) $wo->pic_staff_id === (int) $user->staff_id
            || in_array((int) $user->role_id, [-1, 4], true);

        return [
            'wo' => $wo->only(['production_work_order_id', 'wo_number', 'production_line']),
            'pic' => $wo->pic_label,
            'pp' => $wo->planning_label,
            'can_materials' => $canIssue && ! $wo->closed_at && $wo->execution_status === 'inprod',
            'items' => $out,
            'history' => $history,
            'missing_bom' => array_values(array_unique($missingBom)),
            'warehouse_id' => $whId,
        ];
    }

    /** Stok tersedia di gudang WO (trading → product_variant link). */
    public static function availableSuppliesQty(int $warehouseId, int $suppliesId, int $unitId, ?Supplies $supply = null): float
    {
        $supply ??= Supplies::find($suppliesId);
        if (! $supply) {
            return 0.0;
        }
        if (Supplies::isTradingKind($supply->supplies_kind ?? null)) {
            $pvId = (int) ($supply->trading_product_variant_id ?? 0);

            return $pvId > 0
                ? ProductUnitStock::totalAvailable($warehouseId, $pvId, $unitId, false, true)
                : 0.0;
        }

        return (float) SuppliesStock::withoutGlobalScope('active_warehouse')
            ->where('warehouse_id', $warehouseId)
            ->where('supplies_id', $suppliesId)
            ->where('unit_id', $unitId)
            ->where('status', 1)
            ->sum('ss_stock');
    }

    public static function requestMaterial(int $woId, string $type, array $data): array
    {
        return DB::transaction(function () use ($woId, $type, $data) {
            if (! in_array($type, ['material_issue', 'material_return'], true)) throw new RuntimeException('Jenis dokumen bahan tidak valid.');
            $wo = self::workOrder($woId, true);
            self::assertPic($wo);
            $key = self::requestId($data);
            $existing = ProductionExecutionDocument::where('production_work_order_id', $woId)->where('type', $type)->where('request_id', $key)->first();
            if ($existing) return ['status' => 1, 'document_id' => $existing->id];
            if ($wo->closed_at) throw new RuntimeException('WO sudah ditutup.');
            if ($type === 'material_issue' && $wo->execution_status !== 'inprod') {
                throw new RuntimeException('Ambil bahan hanya saat WO masih In Production.');
            }
            // Kembalikan sisa: setelah produksi selesai (atau masih inprod untuk koreksi).
            if ($type === 'material_return' && ! $wo->production_completed_at && $wo->execution_status !== 'inprod') {
                throw new RuntimeException('Pengembalian bahan hanya setelah produksi selesai / WO aktif.');
            }

            $softBlock = PendingStockSoftBlock::messageIfAnyDomainBlocked((int) $wo->warehouse_id);
            if ($softBlock) {
                throw new RuntimeException($softBlock);
            }

            $rows = [];
            foreach (($data['items'] ?? []) as $row) {
                $supply = Supplies::where('supplies_id', $row['supplies_id'] ?? 0)->where('status', 1)->firstOrFail();
                $unit = Unit::where('unit_id', $row['unit_id'] ?? 0)->where('status', 1)->firstOrFail();
                $qty = self::qty($row['qty'] ?? null);
                if (abs($qty - round($qty)) > 0.000001) throw new RuntimeException('Stok bahan menggunakan jumlah utuh. Pilih satuan lebih kecil untuk pecahan.');

                if ($type === 'material_issue') {
                    $available = self::availableSuppliesQty((int) $wo->warehouse_id, (int) $supply->supplies_id, (int) $unit->unit_id, $supply);
                    if ($available + 0.0001 < $qty) {
                        throw new RuntimeException(
                            'Stok tidak cukup: '.$supply->supplies_name
                            .' (butuh '.$qty.' '.$unit->unit_short_name.', tersedia '.$available.').'
                        );
                    }
                } else {
                    if (! Supplies::isTradingKind($supply->supplies_kind ?? null)
                        && ! SuppliesStock::withoutGlobalScopes()
                            ->where('warehouse_id', $wo->warehouse_id)
                            ->where('supplies_id', $supply->supplies_id)
                            ->where('unit_id', $unit->unit_id)
                            ->where('status', 1)
                            ->exists()) {
                        throw new RuntimeException('Satuan bahan tidak tersedia pada gudang ini.');
                    }
                }

                $rows[] = ['supplies_id' => (int) $supply->supplies_id, 'product_name' => $supply->supplies_name,
                    'unit_id' => (int) $unit->unit_id, 'unit_label' => $unit->unit_short_name ?: $unit->unit_name,
                    'requested_qty' => $qty, 'received_qty' => null];
            }
            if (! $rows) throw new RuntimeException('Isi minimal satu bahan.');
            $signature = self::snapshot((int) self::actor()->staff_id);
            $doc = $type === 'material_issue' ? ProductionExecutionDocument::where('production_work_order_id', $woId)->where('document_status', 'awaiting_pic')->lockForUpdate()->first() : null;
            if ($doc) {
                $doc->request_id = $key; $doc->items = $rows; $doc->signatures = ['pic'=>$signature];
                $doc->document_status = 'awaiting_qc'; $doc->confirmed_at = now(); $doc->created_by = self::actor()->staff_id; $doc->save();
                self::event($wo, 'materials_requested', $doc->id);
            } else {
                $doc = self::createDocument($wo, $type, $key, $rows, ['pic' => $signature]);
            }
            return ['status' => 1, 'document_id' => $doc->id];
        });
    }

    private static function moveMaterial(ProductionWorkOrder $wo, ProductionExecutionDocument $doc, array $row, float $qty): void
    {
        if ($doc->type === 'material_return') {
            $balance = 0.0;
            foreach (ProductionExecutionDocument::where('production_work_order_id', $wo->production_work_order_id)->where('document_status', 'approved')->whereIn('type', ['material_issue', 'material_return'])->get() as $previous) {
                foreach ($previous->items as $entry) {
                    if ($entry['supplies_id'] === $row['supplies_id'] && $entry['unit_id'] === $row['unit_id']) {
                        $balance += ($previous->type === 'material_issue' ? 1 : -1) * $entry['received_qty'];
                    }
                }
            }
            // Include all same-unit lines in this return so duplicate rows cannot over-return.
            $requested = collect($doc->items)->filter(fn ($r) => $r['supplies_id'] === $row['supplies_id'] && $r['unit_id'] === $row['unit_id'])->sum('requested_qty');
            if ($requested > $balance + 0.0001) throw new RuntimeException('Pengembalian melebihi bahan yang diterima oleh PIC.');
            $supply = Supplies::find($row['supplies_id']);
            if ($supply && Supplies::isTradingKind($supply->supplies_kind ?? null)) {
                $pvId = (int) ($supply->trading_product_variant_id ?? 0);
                $pv = $pvId > 0 ? ProductVariant::find($pvId) : null;
                if (! $pv) {
                    throw new RuntimeException('Varian produk Trading tidak ditemukan.');
                }
                $add = ProductUnitStock::addQty(
                    (int) $wo->warehouse_id,
                    (int) $pv->product_id,
                    $pvId,
                    (int) $row['unit_id'],
                    $qty,
                    $doc->number,
                    'Sisa bahan Trading '.$wo->wo_number,
                    true
                );
                if (! ($add['ok'] ?? false)) {
                    throw new RuntimeException($add['message'] ?? 'Gagal mengembalikan stok Trading.');
                }

                return;
            }
            SuppliesUnitStock::addQty((int) $wo->warehouse_id, $row['supplies_id'], $row['unit_id'], $qty, $doc->number, 'Sisa bahan '.$wo->wo_number, false);
            return;
        }

        $supply = Supplies::find($row['supplies_id']);
        if ($supply && Supplies::isTradingKind($supply->supplies_kind ?? null)) {
            $pvId = (int) ($supply->trading_product_variant_id ?? 0);
            if ($pvId <= 0) {
                throw new RuntimeException('Bahan Trading belum terhubung ke produk.');
            }
            $deduct = ProductUnitStock::deductQty(
                (int) $wo->warehouse_id,
                $pvId,
                (int) $row['unit_id'],
                $qty,
                $doc->number,
                'Serah terima bahan Trading '.$wo->wo_number,
                false,
                true,
                'Serah terima bahan'
            );
            if (! ($deduct['ok'] ?? false)) {
                throw new RuntimeException($deduct['message'] ?? 'Stok Trading tidak mencukupi.');
            }

            return;
        }

        $stocks = SuppliesStock::withoutGlobalScope('active_warehouse')->where('warehouse_id', $wo->warehouse_id)
            ->where('supplies_id', $row['supplies_id'])->where('unit_id', $row['unit_id'])->where('status', 1)->lockForUpdate()->get();
        if ((float) $stocks->sum('ss_stock') + 0.0001 < $qty) throw new RuntimeException('Stok bahan pada satuan terpilih tidak mencukupi.');
        $left = $qty;
        foreach ($stocks as $stock) {
            $take = min($left, (float) $stock->ss_stock);
            $stock->ss_stock = round($stock->ss_stock - $take, 4);
            $stock->save();
            $left -= $take;
            if ($left <= 0.0001) break;
        }
        (new LogStock())->insertLog(['log_date' => now(), 'log_kode' => $doc->number, 'log_type' => 2,
            'log_category' => 2, 'log_item_id' => $row['supplies_id'], 'log_jumlah' => $qty,
            'unit_id' => $row['unit_id'], 'warehouse_id' => $wo->warehouse_id,
            'log_saldo' => (float) $stocks->sum('ss_stock'), 'log_notes' => 'Serah terima bahan '.$wo->wo_number]);
    }

    public static function close(int $woId, array $data = []): array
    {
        return DB::transaction(function () use ($woId, $data) {
            $wo = self::workOrder($woId, true);
            if ($wo->closed_at) {
                return ['status' => 1];
            }
            // Tutup WO hanya setelah Form Gudang di-ACC QC → Kepala Ops (stok sudah masuk).
            if (! $wo->production_completed_at) {
                throw new RuntimeException('Isi hasil produksi sampai target tercapai agar Form Gudang terbit.');
            }
            $fg = ProductionExecutionDocument::where('production_work_order_id', $woId)
                ->where('type', 'warehouse')
                ->where('document_status', 'approved')
                ->exists();
            if (! $fg) {
                throw new RuntimeException('Form Gudang harus di-ACC Staf QC lalu Kepala Ops terlebih dahulu.');
            }
            self::closeWorkOrderAfterFg($wo);

            return ['status' => 1];
        });
    }
}
