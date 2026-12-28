<?php

namespace App\Http\Controllers;

use App\Models\CustomerSupplyReturn;
use App\Models\CustomerSupplyReturnDetail;
use App\Models\LogStock;
use App\Models\SuppliesStock;
use App\Support\CustomerReturnAccess;
use App\Support\CustomerReturnApproval;
use App\Support\ReturnShipmentGate;
use App\Support\RoleAccess;
use App\Support\SalesOrderStock;
use App\Support\SuppliesUnitStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomerSupplyReturnController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeAbility('view');

        $draw = (int) $request->input('draw', 1);
        $start = max(0, (int) $request->input('start', 0));
        $length = min(100, max(1, (int) $request->input('length', 10)));
        $search = trim((string) data_get($request->all(), 'search.value', ''));
        $orderIndex = (int) data_get($request->all(), 'order.0.column', 1);
        $orderDirection = strtolower((string) data_get($request->all(), 'order.0.dir', 'desc')) === 'asc'
            ? 'asc'
            : 'desc';
        $columns = [
            'csr.return_number',
            'csr.return_date',
            'csr.ref_number',
            'c.customer_notes',
            'csr.status',
            'creator.staff_name',
            'approver.staff_name',
            'csr.return_id',
        ];

        $base = DB::table('customer_supply_returns as csr')
            ->leftJoin('customers as c', 'c.customer_id', '=', 'csr.customer_id')
            ->leftJoin('staffs as creator', 'creator.staff_id', '=', 'csr.created_by')
            ->leftJoin('staffs as approver', 'approver.staff_id', '=', 'csr.acc_by')
            ->where('csr.status', '>', 0);

        $recordsTotal = DB::table('customer_supply_returns')->where('status', '>', 0)->count();
        if ($search !== '') {
            $like = '%' . $search . '%';
            $base->where(function ($query) use ($like) {
                $query->where('csr.return_number', 'like', $like)
                    ->orWhere('csr.ref_number', 'like', $like)
                    ->orWhere('c.customer_notes', 'like', $like)
                    ->orWhere('creator.staff_name', 'like', $like)
                    ->orWhere('approver.staff_name', 'like', $like);
            });
        }

        $recordsFiltered = (clone $base)->count('csr.return_id');
        $rows = $base
            ->select([
                'csr.return_id',
                'csr.return_group',
                'csr.ref_shipment_id',
                'csr.qc_approved_by',
                'csr.ops_approved_by',
                'csr.return_number',
                'csr.return_date',
                'csr.ref_number',
                'csr.status',
                'c.customer_notes as customer_name',
                'creator.staff_name as created_by_name',
                'approver.staff_name as acc_by_name',
            ])
            ->orderBy($columns[$orderIndex] ?? 'csr.return_date', $orderDirection)
            ->orderByDesc('csr.return_id')
            ->offset($start)
            ->limit($length)
            ->get();

        $groups = $rows->whereNull('ref_shipment_id')->pluck('return_group')->filter()->unique();
        $refs = DB::table('customer_product_returns')->whereIn('return_group', $groups)
            ->where('status', '>', 0)->pluck('ref_shipment_id', 'return_group');
        $lookup = ReturnShipmentGate::lookup($rows->pluck('ref_shipment_id')->concat($refs->values()));
        foreach ($rows as $row) {
            $ref = $row->ref_shipment_id ?: $refs->get($row->return_group);
            $row->shipment_pending = (int) $row->status === 1 && ReturnShipmentGate::blockMessage($ref, $lookup) !== null;
            $row->can_confirm_qc = ! $row->shipment_pending && $this->legacyActorRole($row) !== null;
        }

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ]);
    }

    public function context(): JsonResponse
    {
        $this->authorizeAbility('view');

        return response()->json($this->buildReturnContext());
    }

    public function show(int $returnId): JsonResponse
    {
        $intent = request()->query('intent', 'view');
        $this->authorizeAbility(match ($intent) {
            'edit' => 'edit',
            'confirm' => 'others',
            default => 'view_detail',
        });

        $header = DB::table('customer_supply_returns as csr')
            ->leftJoin('customers as c', 'c.customer_id', '=', 'csr.customer_id')
            ->leftJoin('staffs as creator', 'creator.staff_id', '=', 'csr.created_by')
            ->leftJoin('staffs as approver', 'approver.staff_id', '=', 'csr.acc_by')
            ->where('csr.return_id', $returnId)
            ->where('csr.status', '>', 0)
            ->first([
                'csr.*',
                'c.customer_notes as customer_name',
                'creator.staff_name as created_by_name',
                'approver.staff_name as acc_by_name',
            ]);

        if (! $header) {
            return response()->json(['message' => 'Pengembalian tidak ditemukan.'], 404);
        }

        $sibling = ReturnShipmentGate::sibling($header, 'customer_product_returns');
        $header->from_pmo = ReturnShipmentGate::fromPmo($header, $sibling);
        $ref = $header->ref_shipment_id ?: ($sibling->ref_shipment_id ?? null);
        $header->shipment_pending = (int) $header->status === 1 && ReturnShipmentGate::blockMessage($ref) !== null;
        if (in_array($intent, ['edit', 'confirm'], true)) {
            abort_if($header->shipment_pending, 403);
            if ($intent === 'edit') {
                abort_if(CustomerReturnApproval::isLocked($header), 403);
            }
            if ($intent === 'confirm') {
                abort_unless((int) $header->status === 1, 403);
                abort_if($this->legacyActorRole($header) === null, 403);
            }
        }

        $details = DB::table('customer_supply_return_details as d')
            ->join('supplies as s', 's.supplies_id', '=', 'd.supplies_id')
            ->join('units as u', 'u.unit_id', '=', 'd.unit_id')
            ->join('warehouses as w', 'w.id', '=', 'd.warehouse_id')
            ->where('d.return_id', $returnId)
            ->where('d.status', 1)
            ->orderBy('d.return_detail_id')
            ->get([
                'd.return_detail_id',
                'd.supplies_id',
                'd.unit_id',
                'd.warehouse_id',
                'd.qty',
                's.supplies_name',
                'u.unit_name',
                'u.unit_short_name',
                'w.warehouse_name',
            ]);

        $header->proof_url = $header->proof_path ? asset($header->proof_path) : null;
        $header->details = $details;
        $header->context = $this->buildReturnContext();

        return response()->json($header);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeAbility('create');

        [$data, $details] = $this->validatedPayload($request, true);
        $newProofPath = null;

        try {
            $newProofPath = $this->storeProof($request, true);
            $record = DB::transaction(function () use ($data, $details, $newProofPath) {
                $this->validateDetails($details);
                $record = CustomerSupplyReturn::create([
                    'return_number' => (new CustomerSupplyReturn())->generateReturnNumber(),
                    'so_id' => null,
                    'customer_id' => $data['customer_id'],
                    'return_date' => $data['return_date'],
                    'ref_number' => $data['ref_number'] ?: null,
                    'notes' => $data['notes'] ?: null,
                    'proof_path' => $newProofPath,
                    'status' => 1,
                    'created_by' => $this->userId(),
                ]);
                $this->replaceDetails($record->return_id, $details);

                return $record;
            });

            return response()->json(['success' => true, 'message' => 'Pengembalian berhasil disimpan.', 'data' => $record]);
        } catch (\Throwable $e) {
            $this->deleteProof($newProofPath);
            throw $e;
        }
    }

    public function update(Request $request, int $returnId): JsonResponse
    {
        $this->authorizeAbility('edit');
        [$data, $details] = $this->validatedPayload($request, false);
        $newProofPath = null;
        $oldProofPath = null;

        try {
            if ($request->hasFile('proof') || $request->filled('proof_base64')) {
                $newProofPath = $this->storeProof($request, false);
            }

            DB::transaction(function () use ($returnId, $data, $details, $newProofPath, &$oldProofPath) {
                $record = CustomerSupplyReturn::where('return_id', $returnId)->lockForUpdate()->firstOrFail();
                if ((int) $record->status !== 1 || CustomerReturnApproval::isQcApproved($record)) {
                    throw ValidationException::withMessages(['status' => 'Hanya pengembalian Pending yang belum di-ACC QC yang dapat diubah.']);
                }
                ReturnShipmentGate::assertProcessable(ReturnShipmentGate::refForSide($record, 'customer_product_returns'));

                $this->validateDetails($details);
                $oldProofPath = $record->proof_path;
                $record->fill([
                    'customer_id' => $data['customer_id'],
                    'return_date' => $data['return_date'],
                    'ref_number' => $data['ref_number'] ?: null,
                    'notes' => $data['notes'] ?: null,
                ]);
                if ($newProofPath) {
                    $record->proof_path = $newProofPath;
                }
                $record->save();
                $this->replaceDetails($record->return_id, $details);
            });

            if ($newProofPath && $oldProofPath !== $newProofPath) {
                $this->deleteProof($oldProofPath);
            }

            return response()->json(['success' => true, 'message' => 'Pengembalian berhasil diperbarui.']);
        } catch (\Throwable $e) {
            $this->deleteProof($newProofPath);
            throw $e;
        }
    }

    public function destroy(int $returnId): JsonResponse
    {
        $this->authorizeAbility('delete');

        DB::transaction(function () use ($returnId) {
            $record = CustomerSupplyReturn::where('return_id', $returnId)->lockForUpdate()->firstOrFail();
            if ((int) $record->status !== 1 || CustomerReturnApproval::isQcApproved($record)) {
                throw ValidationException::withMessages(['status' => 'Hanya pengembalian Pending yang belum di-ACC QC yang dapat dihapus.']);
            }
            ReturnShipmentGate::assertProcessable(ReturnShipmentGate::refForSide($record, 'customer_product_returns'));
            $record->status = 0;
            $record->save();
            CustomerSupplyReturnDetail::where('return_id', $returnId)->update(['status' => 0]);
        });

        return response()->json(['success' => true, 'message' => 'Pengembalian berhasil dihapus.']);
    }

    public function accept(Request $request, int $returnId): JsonResponse
    {
        $this->authorizeAbility('others');

        $record = CustomerSupplyReturn::where('return_id', $returnId)->first();
        $probe = $record ?: (object) ['status' => 1, 'qc_approved_by' => 0, 'ops_approved_by' => 0, 'rejected_by' => 0];
        $resolved = CustomerReturnApproval::resolveRequest(Session::get('user'), $request->input('type'), $probe);
        if ($resolved['status'] === 403) {
            return response()->json(['success' => false, 'message' => $resolved['error']], 403);
        }
        if (! $record) {
            return response()->json(['success' => false, 'message' => 'Pengembalian tidak ditemukan.'], 404);
        }
        if ($block = ReturnShipmentGate::blockMessage(ReturnShipmentGate::refForSide($record, 'customer_product_returns'))) {
            return response()->json(['success' => false, 'message' => $block], 422);
        }
        if ($resolved['error']) {
            return response()->json(['success' => false, 'message' => $resolved['error']], $resolved['status']);
        }
        $type = $resolved['type'];

        if ($type === 'ops') {
            $warehouseIds = CustomerSupplyReturnDetail::where('return_id', $returnId)
                ->where('status', 1)
                ->pluck('warehouse_id');
            // Bahan mentah: hanya block saat opname Bahan open (bukan Opname Produk).
            $softBlock = \App\Support\PendingStockSoftBlock::messageIfAnyWarehouseBlocked(
                $warehouseIds,
                \App\Support\StockOpname\OpenOpnameGuard::DOMAIN_SUPPLIES
            );
            if ($softBlock !== null) {
                return response()->json([
                    'success' => false,
                    'header' => 'Stock Opname',
                    'message' => $softBlock,
                ], 422);
            }
        }

        DB::transaction(function () use ($returnId, $type) {
            $record = CustomerSupplyReturn::where('return_id', $returnId)->lockForUpdate()->firstOrFail();
            if ((int) $record->status !== 1) {
                throw ValidationException::withMessages(['status' => 'Pengembalian sudah diproses dan tidak dapat di-ACC ulang.']);
            }
            ReturnShipmentGate::assertProcessable(ReturnShipmentGate::refForSide($record, 'customer_product_returns'));
            $resolved = CustomerReturnApproval::resolveRequest(Session::get('user'), $type, $record);
            if ($resolved['error'] || $resolved['type'] !== $type) {
                throw ValidationException::withMessages(['status' => $resolved['error'] ?: 'Tahap approval berubah. Muat ulang.']);
            }

            $customerName = DB::table('customers')
                ->where('customer_id', $record->customer_id)
                ->value('customer_notes') ?: '-';

            $details = CustomerSupplyReturnDetail::where('return_id', $returnId)
                ->where('status', 1)
                ->lockForUpdate()
                ->get()
                ->map(fn ($detail) => [
                    'supplies_id' => (int) $detail->supplies_id,
                    'unit_id' => (int) $detail->unit_id,
                    'warehouse_id' => (int) $detail->warehouse_id,
                    'qty' => (int) $detail->qty,
                ])->all();
            $this->validateDetails($details);

            if ($type === 'qc') {
                CustomerReturnApproval::stampQc($record, (int) $this->userId());

                return;
            }

            // Follow-up to GitHub #132/#159 (2026-09-07): kembaran persis
            // CustomerReturnController::acceptSupply()/acceptProduct() -- dulu di sini cuma
            // `$stock->ss_stock += qty` polos di satuan yang dikembalikan, tanpa roll-up sama
            // sekali (flagged-but-not-fixed saat #132 ditutup, karena belum ada
            // SuppliesUnitStock::addQty() untuk dipakai). Sekarang lewat SuppliesUnitStock::
            // addQty() dengan $rollUp cuma untuk gudang UTAMA -- gudang eceran tetap kredit flat.
            $mainWarehouseIds = DB::table('warehouses as w')
                ->join('warehouse_types as wt', 'wt.id', '=', 'w.warehouse_type_id')
                ->whereIn('w.id', collect($details)->pluck('warehouse_id')->unique()->all())
                ->where('wt.is_main_warehouse', 1)
                ->pluck('w.id')
                ->map(fn ($id) => (int) $id)
                ->all();

            foreach ($details as $detail) {
                SuppliesUnitStock::addQty(
                    $detail['warehouse_id'],
                    $detail['supplies_id'],
                    $detail['unit_id'],
                    (float) $detail['qty'],
                    $record->return_number,
                    'Pengembalian bahan/kemasan dari armada ' . $customerName,
                    rollUp: in_array($detail['warehouse_id'], $mainWarehouseIds, true)
                );
            }

            $record->status = 2;
            $record->acc_by = $this->userId();
            $record->save();
            CustomerReturnApproval::stampOps($record, (int) $this->userId());
        }, 3);

        if ($type === 'qc') {
            return response()->json(['success' => true, 'message' => 'QC menyetujui pengembalian. Selanjutnya menunggu approval Kepala Operasional.']);
        }

        return response()->json(['success' => true, 'message' => 'Pengembalian diterima dan stok bahan telah ditambahkan.']);
    }

    public function decline(Request $request, int $returnId): JsonResponse
    {
        $this->authorizeAbility('others');
        $record = CustomerSupplyReturn::where('return_id', $returnId)->first();
        $probe = $record ?: (object) ['status' => 1, 'qc_approved_by' => 0, 'ops_approved_by' => 0, 'rejected_by' => 0];
        $resolved = CustomerReturnApproval::resolveRequest(Session::get('user'), $request->input('type'), $probe);
        if ($resolved['status'] === 403) {
            return response()->json(['success' => false, 'message' => $resolved['error']], 403);
        }
        if (! $record) {
            return response()->json(['success' => false, 'message' => 'Pengembalian tidak ditemukan.'], 404);
        }
        if ($block = ReturnShipmentGate::blockMessage(ReturnShipmentGate::refForSide($record, 'customer_product_returns'))) {
            return response()->json(['success' => false, 'message' => $block], 422);
        }
        if ($resolved['error']) {
            return response()->json(['success' => false, 'message' => $resolved['error']], $resolved['status']);
        }
        $reason = trim((string) $request->input('reason', ''));
        if ($reason === '') {
            return response()->json(['success' => false, 'message' => 'Alasan penolakan wajib diisi.'], 422);
        }

        DB::transaction(function () use ($returnId, $resolved, $reason) {
            $record = CustomerSupplyReturn::where('return_id', $returnId)->lockForUpdate()->firstOrFail();
            if ((int) $record->status !== 1) {
                throw ValidationException::withMessages(['status' => 'Pengembalian sudah diproses.']);
            }
            ReturnShipmentGate::assertDeclinable($record, ReturnShipmentGate::sibling($record, 'customer_product_returns'));
            $again = CustomerReturnApproval::resolveRequest(Session::get('user'), $resolved['type'], $record);
            if ($again['error']) {
                throw ValidationException::withMessages(['status' => $again['error']]);
            }
            CustomerReturnApproval::stampReject($record, (int) $this->userId(), $resolved['type'], $reason);
        });

        return response()->json(['success' => true, 'message' => 'Pengembalian ditolak tanpa perubahan stok.']);
    }

    private function legacyActorRole(object $record): ?string
    {
        $user = Session::get('user');
        $mainWh = SalesOrderStock::mainWarehouseId();
        $actor = CustomerReturnApproval::resolveActorRole($user, $mainWh, $record);
        if ($actor === 'ops' && ! CustomerReturnApproval::isAtWarehouseForApproval($user, $mainWh, (int) Session::get('active_warehouse_id'))) {
            return null;
        }

        return $actor;
    }

    private function validatedPayload(Request $request, bool $proofRequired): array
    {
        $validator = Validator::make($request->all(), [
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('customers', 'customer_id')->where(fn ($query) => $query->where('status', 1)),
            ],
            'return_date' => ['required', 'date'],
            'ref_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'details' => ['required'],
            'proof' => [$proofRequired ? 'required_without:proof_base64' : 'nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'proof_base64' => [$proofRequired ? 'required_without:proof' : 'nullable', 'string'],
        ]);
        $validator->validate();

        $rawDetails = $request->input('details');
        $details = is_string($rawDetails) ? json_decode($rawDetails, true) : $rawDetails;
        if (! is_array($details) || $details === []) {
            throw ValidationException::withMessages(['details' => 'Minimal satu bahan harus ditambahkan.']);
        }

        $merged = [];
        foreach ($details as $index => $detail) {
            $line = Validator::make((array) $detail, [
                'supplies_id' => ['required', 'integer', 'min:1'],
                'unit_id' => ['required', 'integer', 'min:1'],
                'warehouse_id' => ['required', 'integer', 'min:1'],
                'qty' => ['required', 'integer', 'min:1', 'max:999999999999'],
            ])->validate();
            $key = $line['supplies_id'] . '|' . $line['unit_id'] . '|' . $line['warehouse_id'];
            if (! isset($merged[$key])) {
                $merged[$key] = $line;
            } else {
                $merged[$key]['qty'] = (int) $merged[$key]['qty'] + (int) $line['qty'];
            }
            if ($merged[$key]['qty'] <= 0) {
                throw ValidationException::withMessages(["details.$index.qty" => 'Qty harus lebih dari 0.']);
            }
        }

        return [[
            'customer_id' => (int) $request->input('customer_id'),
            'return_date' => $request->input('return_date'),
            'ref_number' => trim((string) $request->input('ref_number', '')),
            'notes' => trim((string) $request->input('notes', '')),
        ], array_values($merged)];
    }

    private function validateDetails(array $details): void
    {
        $context = $this->buildReturnContext();
        $allowed = collect($context['supplies'])->keyBy('supplies_id');
        $mainWarehouseIds = collect($context['warehouses'])->pluck('id')->map(fn ($id) => (int) $id);

        foreach ($details as $index => $detail) {
            $supply = $allowed->get((int) $detail['supplies_id']);
            if (! $supply) {
                throw ValidationException::withMessages(["details.$index.supplies_id" => 'Bahan tidak aktif atau tidak valid.']);
            }
            if (! collect($supply['units'])->contains(fn ($unit) => (int) $unit['unit_id'] === (int) $detail['unit_id'])) {
                throw ValidationException::withMessages(["details.$index.unit_id" => 'Satuan tidak aktif untuk bahan yang dipilih.']);
            }
            if (! $mainWarehouseIds->contains((int) $detail['warehouse_id'])) {
                throw ValidationException::withMessages(["details.$index.warehouse_id" => 'Gudang tujuan harus gudang utama aktif.']);
            }
            if ((int) $detail['qty'] <= 0) {
                throw ValidationException::withMessages(["details.$index.qty" => 'Qty harus lebih dari 0.']);
            }
        }
    }

    private function buildReturnContext(): array
    {
        $suppliesRows = DB::table('supplies')
            ->where('status', 1)
            ->orderBy('supplies_name')
            ->get(['supplies_id', 'supplies_name', 'supplies_unit', 'supplies_default_unit']);

        $supplyIds = $suppliesRows->pluck('supplies_id')->map(fn ($id) => (int) $id)->values();
        $relationUnits = $supplyIds->isEmpty()
            ? collect()
            : DB::table('supplies_relations')
                ->where('status', 1)
                ->whereIn('supplies_id', $supplyIds)
                ->get(['supplies_id', 'su_id_1', 'su_id_2'])
                ->groupBy('supplies_id');

        $allUnitIds = [];
        foreach ($suppliesRows as $row) {
            if ((int) ($row->supplies_default_unit ?? 0) > 0) {
                $allUnitIds[(int) $row->supplies_default_unit] = true;
            }
            foreach ((array) (json_decode($row->supplies_unit ?? '[]', true) ?: []) as $unitId) {
                $allUnitIds[(int) $unitId] = true;
            }
            foreach ($relationUnits->get($row->supplies_id, collect()) as $relation) {
                $allUnitIds[(int) $relation->su_id_1] = true;
                $allUnitIds[(int) $relation->su_id_2] = true;
            }
        }

        $units = $allUnitIds === []
            ? collect()
            : DB::table('units')->where('status', 1)->whereIn('unit_id', array_keys($allUnitIds))
                ->get(['unit_id', 'unit_name', 'unit_short_name'])->keyBy('unit_id');

        $supplies = $suppliesRows->map(function ($row) use ($relationUnits, $units) {
            $unitIds = collect(json_decode($row->supplies_unit ?? '[]', true) ?: []);
            $defaultUnitId = (int) ($row->supplies_default_unit ?? 0);
            if ($defaultUnitId > 0) {
                $unitIds->prepend($defaultUnitId);
            }
            foreach ($relationUnits->get($row->supplies_id, collect()) as $relation) {
                $unitIds->push($relation->su_id_1)->push($relation->su_id_2);
            }

            return [
                'supplies_id' => (int) $row->supplies_id,
                'supplies_name' => $row->supplies_name,
                'default_unit_id' => $defaultUnitId,
                'units' => $unitIds->map(fn ($unitId) => $units->get((int) $unitId))
                    ->filter()
                    ->unique('unit_id')
                    ->map(fn ($unit) => [
                        'unit_id' => (int) $unit->unit_id,
                        'unit_name' => $unit->unit_name,
                        'unit_short_name' => $unit->unit_short_name,
                    ])->values()->all(),
            ];
        })->values()->all();

        return [
            'supplies' => $supplies,
            'warehouses' => $this->mainWarehouses(),
        ];
    }

    private function mainWarehouses(): array
    {
        return DB::table('warehouses as w')
            ->join('warehouse_types as wt', 'wt.id', '=', 'w.warehouse_type_id')
            ->where('w.status', 1)
            ->where('wt.status', 1)
            ->where('wt.is_main_warehouse', 1)
            ->orderBy('w.warehouse_name')
            ->get(['w.id', 'w.warehouse_name'])
            ->map(fn ($warehouse) => ['id' => (int) $warehouse->id, 'warehouse_name' => $warehouse->warehouse_name])
            ->values()->all();
    }

    private function replaceDetails(int $returnId, array $details): void
    {
        CustomerSupplyReturnDetail::where('return_id', $returnId)->delete();
        $now = now();
        CustomerSupplyReturnDetail::insert(array_map(fn ($detail) => [
            'return_id' => $returnId,
            'supplies_id' => $detail['supplies_id'],
            'unit_id' => $detail['unit_id'],
            'warehouse_id' => $detail['warehouse_id'],
            'qty' => $detail['qty'],
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ], $details));
    }

    private function storeProof(Request $request, bool $required): ?string
    {
        $binary = null;
        if ($request->hasFile('proof')) {
            $file = $request->file('proof');
            $binary = File::get($file->getRealPath());
        } elseif ($request->filled('proof_base64')) {
            $value = (string) $request->input('proof_base64');
            if (! preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,([A-Za-z0-9+\/=\r\n]+)$/', $value, $matches)) {
                throw ValidationException::withMessages(['proof_base64' => 'Format bukti tidak valid.']);
            }
            $binary = base64_decode($matches[2], true);
            if ($binary === false || strlen($binary) > 5 * 1024 * 1024) {
                throw ValidationException::withMessages(['proof_base64' => 'Ukuran bukti maksimal 5 MB.']);
            }
        }
        if ($binary === null) {
            if ($required) {
                throw ValidationException::withMessages(['proof' => 'Bukti foto wajib diunggah.']);
            }

            return null;
        }

        $imageInfo = @getimagesizefromstring($binary);
        $mime = $imageInfo['mime'] ?? '';
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (! isset($extensions[$mime])) {
            throw ValidationException::withMessages(['proof' => 'Isi file bukti bukan gambar JPEG, PNG, atau WebP yang valid.']);
        }
        $extension = $extensions[$mime];
        $directory = public_path('customer_supply_returns');
        File::ensureDirectoryExists($directory);
        $filename = now()->format('YmdHis') . '_' . Str::random(24) . '.' . $extension;
        if (File::put($directory . DIRECTORY_SEPARATOR . $filename, $binary) === false) {
            throw ValidationException::withMessages(['proof' => 'Bukti gagal disimpan.']);
        }

        return 'customer_supply_returns/' . $filename;
    }

    private function deleteProof(?string $path): void
    {
        if (! $path || ! str_starts_with($path, 'customer_supply_returns/')) {
            return;
        }
        File::delete(public_path(str_replace('/', DIRECTORY_SEPARATOR, $path)));
    }

    private function authorizeAbility(string $ability): void
    {
        abort_unless(RoleAccess::can(Session::get('user'), 'Pengembalian', $ability), 403, 'Akses ditolak.');
    }

    private function userId(): ?int
    {
        $id = Session::get('user')->staff_id ?? null;

        return $id ? (int) $id : null;
    }
}
