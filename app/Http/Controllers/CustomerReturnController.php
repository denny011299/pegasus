<?php

namespace App\Http\Controllers;

use App\Models\CustomerProductReturn;
use App\Models\CustomerProductReturnDetail;
use App\Models\CustomerSupplyReturn;
use App\Models\CustomerSupplyReturnDetail;
use App\Models\LogStock;
use App\Models\Staff;
use App\Models\StockTransfer;
use App\Models\StockTransferDetail;
use App\Models\SuppliesStock;
use App\Support\CustomerReturnApproval;
use App\Support\CreatorFilterOptions;
use App\Support\CustomerReturnCreation;
use App\Support\ProductUnitStock;
use App\Support\ReturnShipmentGate;
use App\Support\RoleAccess;
use App\Support\CustomerReturnAccess;
use App\Support\SalesOrderStock;
use App\Support\SuppliesUnitStock;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Unified façade over customer_supply_returns + customer_product_returns.
 * Campuran = both sides linked by return_group (display number PKR####).
 */
class CustomerReturnController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeAbility('view');

        $draw = (int) $request->input('draw', 1);
        $start = max(0, (int) $request->input('start', 0));
        $length = min(100, max(1, (int) $request->input('length', 10)));
        $search = trim((string) data_get($request->all(), 'search.value', ''));
        $orderIndex = (int) data_get($request->all(), 'order.0.column', 2);
        $orderDirection = strtolower((string) data_get($request->all(), 'order.0.dir', 'desc')) === 'asc'
            ? 'asc'
            : 'desc';

        $filters = [
            'date_from' => trim((string) $request->input('date_from', '')),
            'date_to' => trim((string) $request->input('date_to', '')),
            'status' => trim((string) $request->input('status', '')),
            'return_type' => trim((string) $request->input('return_type', '')),
            'created_by' => trim((string) $request->input('created_by', '')),
        ];

        $rows = $this->applyListFilters($this->buildUnifiedRows($search), $filters);
        $recordsTotal = $this->countUnifiedRows('');
        $recordsFiltered = count($rows);

        // Urutan = kolom tabel Pengembalian (Customer_Return.js).
        $sortKeys = [
            'customer_name',
            'return_date',
            'return_number',
            'return_type',
            'ref_number',
            'status',
            'created_by_name',
            'acc_by_name',
        ];
        $sortKey = $sortKeys[$orderIndex] ?? 'return_number';
        usort($rows, function ($a, $b) use ($sortKey, $orderDirection) {
            $cmp = $this->compareReturnSortValue($a, $b, $sortKey);
            if ($cmp === 0) {
                $cmp = $this->compareReturnSortValue($a, $b, 'return_number');
            }
            if ($cmp === 0) {
                $cmp = ((int) ($a['return_id'] ?? 0)) <=> ((int) ($b['return_id'] ?? 0));
            }

            return $orderDirection === 'asc' ? $cmp : -$cmp;
        });

        $page = array_slice($rows, $start, $length);
        $user = Session::get('user');
        $mainWh = SalesOrderStock::mainWarehouseId();
        $activeWh = $this->activeWarehouseId();
        $shipments = ReturnShipmentGate::lookup(array_column($page, 'ref_shipment_id'));
        foreach ($page as &$row) {
            $state = (object) [
                'status' => (int) ($row['status'] ?? 0),
                'qc_approved_by' => (int) ($row['qc_approved_by'] ?? 0),
                'ops_approved_by' => (int) ($row['ops_approved_by'] ?? 0),
                'rejected_by' => (int) ($row['rejected_by'] ?? 0),
            ];
            $actor = CustomerReturnApproval::resolveActorRole($user, $mainWh, $state);
            if ($actor === 'ops' && ! CustomerReturnApproval::isAtWarehouseForApproval($user, $mainWh, $activeWh)) {
                $actor = null;
            }
            $row = array_merge($row, ReturnShipmentGate::flags($row['ref_shipment_id'] ?? null, $state->status, $shipments));
            if ($row['shipment_pending']) {
                $actor = null;
            }
            $row['qc_approved'] = CustomerReturnApproval::isQcApproved($state);
            $row['approval_stage'] = CustomerReturnApproval::stage($state);
            $row['can_approve_qc'] = $actor === 'qc';
            $row['can_approve_ops'] = $actor === 'ops';
            $row['can_confirm_qc'] = $actor !== null;
        }
        unset($row);

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $page,
        ]);
    }

    public function context(): JsonResponse
    {
        $this->authorizeAbility('view');

        return response()->json($this->buildReturnContext());
    }

    public function show(string $docKey): JsonResponse
    {
        $intent = request()->query('intent', 'view');
        $this->authorizeAbility(match ($intent) {
            'edit' => 'edit',
            'confirm' => 'others',
            default => 'view_detail',
        });
        $bundle = $this->resolveBundle($docKey);
        if (! $bundle) {
            return response()->json(['message' => 'Pengembalian tidak ditemukan.'], 404);
        }

        $approval = CustomerReturnApproval::stateFromSides($bundle['supply'], $bundle['product'], (int) ($bundle['status'] ?? 0));
        $shipmentFlags = ReturnShipmentGate::flags($bundle['header']['ref_shipment_id'] ?? null, (int) ($bundle['header']['status'] ?? 0));
        if ($intent === 'edit') {
            abort_if(CustomerReturnApproval::isLocked($approval) || $shipmentFlags['shipment_pending'], 403);
        }
        $actor = $shipmentFlags['shipment_pending'] ? null : $this->returnActorRole($approval);
        if ($intent === 'confirm') {
            abort_unless((int) ($bundle['header']['status'] ?? 0) === 1, 403);
            abort_if($actor === null, 403);
        }

        $header = $bundle['header'];
        $header['doc_key'] = $bundle['doc_key'];
        $header['return_type'] = $bundle['return_type'];
        $header['return_number'] = $bundle['display_number'];
        $header['supply_return_id'] = $bundle['supply']->return_id ?? null;
        $header['product_return_id'] = $bundle['product']->return_id ?? null;
        $header['proof_url'] = ! empty($header['proof_path']) ? asset($header['proof_path']) : null;
        $header['supply_details'] = $bundle['supply_details'];
        $header['product_details'] = $bundle['product_details'];
        $header['context'] = $this->buildReturnContext();
        $header['qc_approved'] = CustomerReturnApproval::isQcApproved($approval);
        $header['approval_stage'] = CustomerReturnApproval::stage($approval);
        $header['can_approve_qc'] = $actor === 'qc';
        $header['can_approve_ops'] = $actor === 'ops';
        $header['can_confirm_qc'] = $actor !== null;
        $header['reject_reason'] = $bundle['supply']->reject_reason ?? $bundle['product']->reject_reason ?? null;
        $header = array_merge($header, $shipmentFlags);

        return response()->json($header);
    }

    public function printForm(string $docKey)
    {
        $bundle = $this->resolveBundle($docKey);
        if (! $bundle) {
            abort(404, 'Pengembalian tidak ditemukan.');
        }

        $param = $this->buildPrintPayload($bundle);
        $pdf = Pdf::loadView('Backoffice.PDF.FormSisaBarang', $param)
            ->setPaper([0, 0, 419.0, 596.0], 'portrait');

        return $pdf->stream('Form_Sisa_Barang_' . $param['nomor_dokumen'] . '.pdf');
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeAbility('create');

        [$data, $supplyDetails, $productDetails] = $this->validatedPayload($request, true);
        $newProofPath = null;

        try {
            $newProofPath = $this->storeProof($request, true);
            $this->validateSupplyDetails($supplyDetails);
            $this->validateProductDetails($productDetails);

            $record = CustomerReturnCreation::create([
                'customer_id' => $data['customer_id'],
                'return_date' => $data['return_date'],
                'ref_number' => $data['ref_number'] ?: null,
                'notes' => $data['notes'] ?: null,
                'proof_path' => $newProofPath,
                'qc_staff_id' => $data['qc_staff_id'],
                'created_by' => $this->userId(),
            ], $supplyDetails, $productDetails);

            return response()->json([
                'success' => true,
                'message' => 'Pengembalian berhasil disimpan.',
                'data' => $record,
            ]);
        } catch (\Throwable $e) {
            $this->deleteProof($newProofPath);
            throw $e;
        }
    }

    public function update(Request $request, string $docKey): JsonResponse
    {
        $this->authorizeAbility('edit');
        [$data, $supplyDetails, $productDetails] = $this->validatedPayload($request, false);
        $newProofPath = null;
        $oldProofPaths = [];

        try {
            if ($request->hasFile('proof') || $request->filled('proof_base64')) {
                $newProofPath = $this->storeProof($request, false);
            }

            DB::transaction(function () use ($docKey, $data, $supplyDetails, $productDetails, $newProofPath, &$oldProofPaths) {
                $bundle = $this->resolveBundle($docKey, true);
                if (! $bundle) {
                    throw ValidationException::withMessages(['doc_key' => 'Pengembalian tidak ditemukan.']);
                }
                if ((int) $bundle['status'] !== 1) {
                    throw ValidationException::withMessages(['status' => 'Hanya pengembalian Pending yang dapat diubah.']);
                }
                $approval = CustomerReturnApproval::stateFromSides($bundle['supply'], $bundle['product'], (int) $bundle['status']);
                if (CustomerReturnApproval::isQcApproved($approval)) {
                    throw ValidationException::withMessages(['status' => 'Pengembalian sudah di-ACC QC dan tidak dapat diubah.']);
                }
                ReturnShipmentGate::assertProcessable($bundle['header']['ref_shipment_id'] ?? null);

                $this->validateSupplyDetails($supplyDetails);
                $this->validateProductDetails($productDetails);

                $group = $bundle['return_group'] ?: $this->generateReturnGroup();
                $proofPath = $newProofPath ?: ($bundle['header']['proof_path'] ?? null);

                if ($supplyDetails !== []) {
                    if ($bundle['supply']) {
                        $oldProofPaths[] = $bundle['supply']->proof_path;
                        $bundle['supply']->fill([
                            'return_group' => $group,
                            'customer_id' => $data['customer_id'],
                            'return_date' => $data['return_date'],
                            'ref_number' => $data['ref_number'] ?: null,
                            'notes' => $data['notes'] ?: null,
                            'qc_staff_id' => $data['qc_staff_id'],
                        ]);
                        if ($newProofPath) {
                            $bundle['supply']->proof_path = $newProofPath;
                        }
                        $bundle['supply']->save();
                        $this->replaceSupplyDetails($bundle['supply']->return_id, $supplyDetails);
                    } else {
                        $supply = CustomerSupplyReturn::create([
                            'return_number' => (new CustomerSupplyReturn())->generateReturnNumber(),
                            'return_group' => $group,
                            'so_id' => null,
                            'customer_id' => $data['customer_id'],
                            'return_date' => $data['return_date'],
                            'ref_number' => $data['ref_number'] ?: null,
                            // GitHub #216: sisi baru ikut membawa No. Pembayaran PMO dokumennya.
                            'ref_payment_number' => $bundle['header']['ref_payment_number'] ?? null,
                            'ref_shipment_id' => $bundle['header']['ref_shipment_id'] ?? null,
                            'notes' => $data['notes'] ?: null,
                            'proof_path' => $proofPath,
                            'status' => 1,
                            'created_by' => $bundle['header']['from_pmo'] ? null : $this->userId(),
                            'qc_staff_id' => $data['qc_staff_id'],
                        ]);
                        $this->replaceSupplyDetails($supply->return_id, $supplyDetails);
                    }
                } elseif ($bundle['supply']) {
                    $oldProofPaths[] = $bundle['supply']->proof_path;
                    $bundle['supply']->status = 0;
                    $bundle['supply']->return_group = $group;
                    $bundle['supply']->save();
                    CustomerSupplyReturnDetail::where('return_id', $bundle['supply']->return_id)->update(['status' => 0]);
                }

                if ($productDetails !== []) {
                    if ($bundle['product']) {
                        $oldProofPaths[] = $bundle['product']->proof_path;
                        $bundle['product']->fill([
                            'return_group' => $group,
                            'customer_id' => $data['customer_id'],
                            'return_date' => $data['return_date'],
                            'ref_number' => $data['ref_number'] ?: null,
                            'notes' => $data['notes'] ?: null,
                            'qc_staff_id' => $data['qc_staff_id'],
                        ]);
                        if ($newProofPath) {
                            $bundle['product']->proof_path = $newProofPath;
                        }
                        $bundle['product']->save();
                        $this->replaceProductDetails($bundle['product']->return_id, $productDetails);
                    } else {
                        $product = CustomerProductReturn::create([
                            'return_number' => (new CustomerProductReturn())->generateReturnNumber(),
                            'return_group' => $group,
                            'customer_id' => $data['customer_id'],
                            'return_date' => $data['return_date'],
                            'ref_number' => $data['ref_number'] ?: null,
                            // GitHub #216: sisi baru ikut membawa No. Pembayaran PMO dokumennya.
                            'ref_payment_number' => $bundle['header']['ref_payment_number'] ?? null,
                            'ref_shipment_id' => $bundle['header']['ref_shipment_id'] ?? null,
                            'notes' => $data['notes'] ?: null,
                            'proof_path' => $proofPath,
                            'status' => 1,
                            'created_by' => $bundle['header']['from_pmo'] ? null : $this->userId(),
                            'qc_staff_id' => $data['qc_staff_id'],
                        ]);
                        $this->replaceProductDetails($product->return_id, $productDetails);
                    }
                } elseif ($bundle['product']) {
                    $oldProofPaths[] = $bundle['product']->proof_path;
                    $bundle['product']->status = 0;
                    $bundle['product']->return_group = $group;
                    $bundle['product']->save();
                    CustomerProductReturnDetail::where('return_id', $bundle['product']->return_id)->update(['status' => 0]);
                }

                // Keep sibling group in sync for remaining active side
                if ($bundle['supply'] && (int) $bundle['supply']->status === 1 && $bundle['supply']->return_group !== $group) {
                    $bundle['supply']->return_group = $group;
                    $bundle['supply']->save();
                }
                if ($bundle['product'] && (int) $bundle['product']->status === 1 && $bundle['product']->return_group !== $group) {
                    $bundle['product']->return_group = $group;
                    $bundle['product']->save();
                }
            });

            if ($newProofPath) {
                foreach (array_unique(array_filter($oldProofPaths)) as $old) {
                    if ($old !== $newProofPath) {
                        $this->deleteProof($old);
                    }
                }
            }

            return response()->json(['success' => true, 'message' => 'Pengembalian berhasil diperbarui.']);
        } catch (\Throwable $e) {
            $this->deleteProof($newProofPath);
            throw $e;
        }
    }

    public function destroy(string $docKey): JsonResponse
    {
        $this->authorizeAbility('delete');

        DB::transaction(function () use ($docKey) {
            $bundle = $this->resolveBundle($docKey, true);
            if (! $bundle) {
                throw ValidationException::withMessages(['doc_key' => 'Pengembalian tidak ditemukan.']);
            }
            if ((int) $bundle['status'] !== 1) {
                throw ValidationException::withMessages(['status' => 'Hanya pengembalian Pending yang dapat dihapus.']);
            }
            $approval = CustomerReturnApproval::stateFromSides($bundle['supply'], $bundle['product'], (int) $bundle['status']);
            if (CustomerReturnApproval::isQcApproved($approval)) {
                throw ValidationException::withMessages(['status' => 'Pengembalian sudah di-ACC QC dan tidak dapat dihapus.']);
            }
            ReturnShipmentGate::assertProcessable($bundle['header']['ref_shipment_id'] ?? null);
            if ($bundle['supply']) {
                $bundle['supply']->status = 0;
                $bundle['supply']->save();
                CustomerSupplyReturnDetail::where('return_id', $bundle['supply']->return_id)->update(['status' => 0]);
            }
            if ($bundle['product']) {
                $bundle['product']->status = 0;
                $bundle['product']->save();
                CustomerProductReturnDetail::where('return_id', $bundle['product']->return_id)->update(['status' => 0]);
            }
        });

        return response()->json(['success' => true, 'message' => 'Pengembalian berhasil dihapus.']);
    }

    public function accept(Request $request, string $docKey): JsonResponse
    {
        $this->authorizeAbility('others');

        $supplyPicks = $this->parseWarehousePicks($request->input('supply_warehouses'));
        $productPicks = $this->parseWarehousePicks($request->input('product_warehouses'));

        $bundle = $this->resolveBundle($docKey, false);
        $approval = $bundle
            ? CustomerReturnApproval::stateFromSides($bundle['supply'], $bundle['product'], (int) $bundle['status'])
            : (object) ['status' => 1, 'qc_approved_by' => 0, 'ops_approved_by' => 0, 'rejected_by' => 0];
        $resolved = CustomerReturnApproval::resolveRequest(Session::get('user'), $request->input('type'), $approval);
        if ($resolved['status'] === 403) {
            return response()->json(['success' => false, 'message' => $resolved['error']], 403);
        }
        if (! $bundle) {
            return response()->json(['success' => false, 'message' => 'Pengembalian tidak ditemukan.'], 404);
        }
        if ($resolved['error']) {
            return response()->json(['success' => false, 'message' => $resolved['error']], $resolved['status']);
        }
        $type = $resolved['type'];

        // Stok baru bergerak di tahap Ops. QC hanya mencatat approval.
        if ($type === 'ops') {
            $blocked = $this->opnameBlockResponse($bundle, $supplyPicks, $productPicks);
            if ($blocked) {
                return $blocked;
            }
        }

        $createdTransferIds = [];
        DB::transaction(function () use ($docKey, $supplyPicks, $productPicks, $type, &$createdTransferIds) {
            $bundle = $this->resolveBundle($docKey, true);
            if (! $bundle) {
                throw ValidationException::withMessages(['doc_key' => 'Pengembalian tidak ditemukan.']);
            }
            if ((int) $bundle['status'] !== 1) {
                throw ValidationException::withMessages(['status' => 'Pengembalian sudah diproses dan tidak dapat di-ACC ulang.']);
            }
            ReturnShipmentGate::assertProcessable($bundle['header']['ref_shipment_id'] ?? null);

            $approval = CustomerReturnApproval::stateFromSides($bundle['supply'], $bundle['product'], (int) $bundle['status']);
            $resolved = CustomerReturnApproval::resolveRequest(Session::get('user'), $type, $approval);
            if ($resolved['error'] || $resolved['type'] !== $type) {
                throw ValidationException::withMessages(['status' => $resolved['error'] ?: 'Tahap approval berubah. Muat ulang.']);
            }

            if ($bundle['supply']) {
                $this->applyWarehousePicks(CustomerSupplyReturnDetail::class, (int) $bundle['supply']->return_id, $supplyPicks, false);
            }
            if ($bundle['product']) {
                $this->applyWarehousePicks(CustomerProductReturnDetail::class, (int) $bundle['product']->return_id, $productPicks, true);
            }

            $staffId = (int) $this->userId();
            if ($type === 'qc') {
                $this->assertBundleWarehousesReady($bundle);
                if ($bundle['supply']) {
                    CustomerReturnApproval::stampQc($bundle['supply'], $staffId);
                }
                if ($bundle['product']) {
                    CustomerReturnApproval::stampQc($bundle['product'], $staffId);
                }

                return;
            }

            $customerName = DB::table('customers')
                ->where('customer_id', $bundle['header']['customer_id'])
                ->value('customer_notes') ?: '-';

            if ($bundle['supply']) {
                $this->acceptSupply($bundle['supply'], $customerName);
                CustomerReturnApproval::stampOps($bundle['supply']->fresh(), $staffId);
            }
            if ($bundle['product']) {
                $createdTransferIds = $this->acceptProduct($bundle['product'], $customerName);
                CustomerReturnApproval::stampOps($bundle['product']->fresh(), $staffId);
            }
        }, 3);

        if ($type === 'qc') {
            return response()->json([
                'success' => true,
                'message' => 'QC menyetujui pengembalian. Selanjutnya menunggu approval Kepala Operasional.',
                'stock_transfer_ids' => [],
            ]);
        }

        $transferController = new StockTransferController();
        foreach ($createdTransferIds as $transferId) {
            $transferController->logProductionTransferCreated((int) $transferId, 'customer_return');
        }

        $stCount = count($createdTransferIds);
        $message = $stCount > 0
            ? 'Pengembalian diterima. Stok masuk gudang utama dan '.$stCount.' Stock Transfer ke gudang eceran dibuat (Pending).'
            : 'Pengembalian diterima dan stok telah ditambahkan.';

        return response()->json(['success' => true, 'message' => $message, 'stock_transfer_ids' => $createdTransferIds]);
    }

    public function decline(Request $request, string $docKey): JsonResponse
    {
        $this->authorizeAbility('others');

        $bundle = $this->resolveBundle($docKey, false);
        $approval = $bundle
            ? CustomerReturnApproval::stateFromSides($bundle['supply'], $bundle['product'], (int) $bundle['status'])
            : (object) ['status' => 1, 'qc_approved_by' => 0, 'ops_approved_by' => 0, 'rejected_by' => 0];
        $resolved = CustomerReturnApproval::resolveRequest(Session::get('user'), $request->input('type'), $approval);
        if ($resolved['status'] === 403) {
            return response()->json(['success' => false, 'message' => $resolved['error']], 403);
        }
        if (! $bundle) {
            return response()->json(['success' => false, 'message' => 'Pengembalian tidak ditemukan.'], 404);
        }
        if ($resolved['error']) {
            return response()->json(['success' => false, 'message' => $resolved['error']], $resolved['status']);
        }
        $reason = trim((string) $request->input('reason', ''));
        if ($reason === '') {
            return response()->json(['success' => false, 'message' => 'Alasan penolakan wajib diisi.'], 422);
        }
        $type = $resolved['type'];

        DB::transaction(function () use ($docKey, $type, $reason) {
            $bundle = $this->resolveBundle($docKey, true);
            if (! $bundle) {
                throw ValidationException::withMessages(['doc_key' => 'Pengembalian tidak ditemukan.']);
            }
            if ((int) $bundle['status'] !== 1) {
                throw ValidationException::withMessages(['status' => 'Pengembalian sudah diproses.']);
            }
            ReturnShipmentGate::assertDeclinable($bundle['supply'], $bundle['product']);
            $approval = CustomerReturnApproval::stateFromSides($bundle['supply'], $bundle['product'], (int) $bundle['status']);
            $resolved = CustomerReturnApproval::resolveRequest(Session::get('user'), $type, $approval);
            if ($resolved['error']) {
                throw ValidationException::withMessages(['status' => $resolved['error']]);
            }
            $staffId = (int) $this->userId();
            if ($bundle['supply']) {
                CustomerReturnApproval::stampReject($bundle['supply'], $staffId, $type, $reason);
            }
            if ($bundle['product']) {
                CustomerReturnApproval::stampReject($bundle['product'], $staffId, $type, $reason);
            }
        });

        return response()->json(['success' => true, 'message' => 'Pengembalian ditolak tanpa perubahan stok.']);
    }

    private function returnActorRole(object $approval): ?string
    {
        $user = Session::get('user');
        $mainWh = SalesOrderStock::mainWarehouseId();
        $actor = CustomerReturnApproval::resolveActorRole($user, $mainWh, $approval);
        if ($actor === 'ops' && ! CustomerReturnApproval::isAtWarehouseForApproval($user, $mainWh, $this->activeWarehouseId())) {
            return null;
        }

        return $actor;
    }

    private function opnameBlockResponse(array $bundle, array $supplyPicks, array $productPicks): ?JsonResponse
    {
        if ($bundle['supply']) {
            $supplyWh = CustomerSupplyReturnDetail::where('return_id', $bundle['supply']->return_id)
                ->where('status', 1)
                ->pluck('warehouse_id')
                ->merge(array_column($supplyPicks, 'warehouse_id'));
            $softBlock = \App\Support\PendingStockSoftBlock::messageIfAnyWarehouseBlocked(
                $supplyWh,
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
        if ($bundle['product']) {
            $productWh = CustomerProductReturnDetail::where('return_id', $bundle['product']->return_id)
                ->where('status', 1)
                ->pluck('warehouse_id')
                ->merge(array_column($productPicks, 'warehouse_id'));
            $softBlock = \App\Support\PendingStockSoftBlock::messageIfAnyWarehouseBlocked(
                $productWh,
                \App\Support\StockOpname\OpenOpnameGuard::DOMAIN_PRODUCT
            );
            if ($softBlock !== null) {
                return response()->json([
                    'success' => false,
                    'header' => 'Stock Opname',
                    'message' => $softBlock,
                ], 422);
            }
        }

        return null;
    }

    private function assertBundleWarehousesReady(array $bundle): void
    {
        if ($bundle['supply']) {
            $details = CustomerSupplyReturnDetail::where('return_id', $bundle['supply']->return_id)
                ->where('status', 1)
                ->get()
                ->map(fn ($detail) => [
                    'supplies_id' => (int) $detail->supplies_id,
                    'unit_id' => (int) $detail->unit_id,
                    'warehouse_id' => (int) $detail->warehouse_id,
                    'qty' => (int) $detail->qty,
                ])->all();
            $this->assertWarehousesFilled($details, 'supply_details');
            $this->validateSupplyDetails($details);
        }
        if ($bundle['product']) {
            $hasDest = Schema::hasColumn('customer_product_return_details', 'destination_warehouse_id');
            $details = CustomerProductReturnDetail::where('return_id', $bundle['product']->return_id)
                ->where('status', 1)
                ->get()
                ->map(function ($detail) use ($hasDest) {
                    $row = [
                        'product_variant_id' => (int) $detail->product_variant_id,
                        'unit_id' => (int) $detail->unit_id,
                        'warehouse_id' => (int) $detail->warehouse_id,
                        'qty' => (int) $detail->qty,
                    ];
                    if ($hasDest) {
                        $row['destination_warehouse_id'] = (int) ($detail->destination_warehouse_id ?? 0);
                    }

                    return $row;
                })->all();
            $this->assertWarehousesFilled($details, 'product_details');
            $this->validateProductDetails($details);
        }
    }

    /**
     * Pilihan gudang dari modal Konfirmasi: [{return_detail_id, warehouse_id, destination_warehouse_id?}].
     *
     * @return array<int, array{return_detail_id:int, warehouse_id:int, destination_warehouse_id:?int}>
     */
    private function parseWarehousePicks($raw): array
    {
        $rows = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($rows)) {
            return [];
        }
        $picks = [];
        foreach ($rows as $row) {
            $detailId = (int) ($row['return_detail_id'] ?? 0);
            $warehouseId = (int) ($row['warehouse_id'] ?? 0);
            if ($detailId <= 0 || $warehouseId <= 0) {
                continue;
            }
            $destId = (int) ($row['destination_warehouse_id'] ?? 0);
            $picks[] = [
                'return_detail_id' => $detailId,
                'warehouse_id' => $warehouseId,
                'destination_warehouse_id' => $destId > 0 ? $destId : null,
            ];
        }

        return $picks;
    }

    /**
     * Simpan pilihan gudang sebelum ACC. Validitas gudang tetap dicek validateSupplyDetails()/
     * validateProductDetails() di acceptSupply()/acceptProduct() (masih di transaksi yang sama).
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     */
    private function applyWarehousePicks(string $model, int $returnId, array $picks, bool $withDestination): void
    {
        $hasDest = $withDestination && Schema::hasColumn('customer_product_return_details', 'destination_warehouse_id');
        foreach ($picks as $pick) {
            $update = ['warehouse_id' => $pick['warehouse_id']];
            if ($hasDest) {
                $update['destination_warehouse_id'] = $pick['destination_warehouse_id'];
            }
            $model::where('return_id', $returnId)
                ->where('return_detail_id', $pick['return_detail_id'])
                ->where('status', 1)
                ->update($update);
        }
    }

    private function assertWarehousesFilled(array $details, string $field): void
    {
        foreach ($details as $index => $detail) {
            if ((int) ($detail['warehouse_id'] ?? 0) <= 0) {
                throw ValidationException::withMessages([
                    "$field.$index.warehouse_id" => 'Gudang tujuan belum dipilih. Pilih gudang di setiap baris sebelum konfirmasi.',
                ]);
            }
        }
    }

    private function acceptSupply(CustomerSupplyReturn $record, string $customerName): void
    {
        $details = CustomerSupplyReturnDetail::where('return_id', $record->return_id)
            ->where('status', 1)
            ->lockForUpdate()
            ->get()
            ->map(fn ($detail) => [
                'supplies_id' => (int) $detail->supplies_id,
                'unit_id' => (int) $detail->unit_id,
                'warehouse_id' => (int) $detail->warehouse_id,
                'qty' => (int) $detail->qty,
            ])->all();
        $this->assertWarehousesFilled($details, 'supply_details');
        $this->validateSupplyDetails($details);

        // Follow-up to GitHub #132/#159 (2026-09-07): kembaran persis acceptProduct() di bawah --
        // dulu di sini cuma `$stock->ss_stock += qty` polos di satuan yang dikembalikan, tanpa
        // roll-up sama sekali (flagged-but-not-fixed saat #132 ditutup, karena belum ada
        // SuppliesUnitStock::addQty() untuk dipakai). Sekarang lewat SuppliesUnitStock::addQty()
        // dengan $rollUp cuma untuk gudang UTAMA -- gudang eceran tetap kredit flat.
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
                $record->return_group ?: $record->return_number,
                'Pengembalian bahan/kemasan dari armada ' . $customerName,
                rollUp: in_array($detail['warehouse_id'], $mainWarehouseIds, true)
            );
        }

        $record->status = 2;
        $record->acc_by = $this->userId();
        $record->save();
    }

    private function acceptProduct(CustomerProductReturn $record, string $customerName): array
    {
        $hasDest = Schema::hasColumn('customer_product_return_details', 'destination_warehouse_id');
        $details = CustomerProductReturnDetail::where('return_id', $record->return_id)
            ->where('status', 1)
            ->lockForUpdate()
            ->get()
            ->map(function ($detail) use ($hasDest) {
                $row = [
                    'product_variant_id' => (int) $detail->product_variant_id,
                    'unit_id' => (int) $detail->unit_id,
                    'warehouse_id' => (int) $detail->warehouse_id,
                    'qty' => (int) $detail->qty,
                ];
                if ($hasDest) {
                    $row['destination_warehouse_id'] = (int) ($detail->destination_warehouse_id ?? 0);
                }

                return $row;
            })->all();
        $this->assertWarehousesFilled($details, 'product_details');
        $this->validateProductDetails($details);

        // GitHub #132 (2026-09-03): kembaran persis CustomerProductReturnController::accept() --
        // lihat komentarnya untuk alasan lengkap kenapa ini sekarang lewat ProductUnitStock::
        // addQty() dengan roll-up khusus gudang utama.
        $mainWarehouseIds = DB::table('warehouses as w')
            ->join('warehouse_types as wt', 'wt.id', '=', 'w.warehouse_type_id')
            ->whereIn('w.id', collect($details)->pluck('warehouse_id')->unique()->all())
            ->where('wt.is_main_warehouse', 1)
            ->pluck('w.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach ($details as $detail) {
            $variant = DB::table('product_variants')
                ->where('product_variant_id', $detail['product_variant_id'])
                ->where('status', 1)
                ->first(['product_variant_id', 'product_id']);
            if (! $variant) {
                $existing = \App\Models\ProductVariant::find((int) $detail['product_variant_id']);
                $label = $existing
                    ? trim((string) \App\Models\Product::where('product_id', $existing->product_id)->value('product_name'))
                    : '';
                throw ValidationException::withMessages([
                    'product_details' => $existing
                        ? 'Produk nonaktif di IPM: ' . ($label !== '' ? $label : $detail['product_variant_id']) . '. Pengembalian tidak bisa diterima.'
                        : 'Varian produk tidak aktif: ' . $detail['product_variant_id'],
                ]);
            }

            ProductUnitStock::addQty(
                $detail['warehouse_id'],
                (int) $variant->product_id,
                $detail['product_variant_id'],
                $detail['unit_id'],
                (float) $detail['qty'],
                $record->return_group ?: $record->return_number,
                'Pengembalian produk jadi dari armada ' . $customerName,
                rollUp: in_array($detail['warehouse_id'], $mainWarehouseIds, true)
            );
        }

        $createdTransferIds = $this->createRetailStockTransfers($record, $details, $customerName);

        $record->status = 2;
        $record->acc_by = $this->userId();
        $record->save();

        return $createdTransferIds;
    }

    /**
     * Opsional: satuan eceran di gudang utama + destination eceran → ST pending.
     * Tanpa destination (mode Stok): stok tetap di gudang tujuan baris saja.
     *
     * @param  array<int, array<string, mixed>>  $details
     * @return array<int, int>
     */
    private function createRetailStockTransfers(CustomerProductReturn $record, array $details, string $customerName): array
    {
        if (
            ! Schema::hasColumn('customer_product_return_details', 'destination_warehouse_id')
            || ! Schema::hasColumn('stock_transfers', 'source_type')
        ) {
            return [];
        }

        $groups = [];
        foreach ($details as $detail) {
            $fromId = (int) $detail['warehouse_id'];
            $toId = (int) ($detail['destination_warehouse_id'] ?? 0);
            if ($toId <= 0 || $toId === $fromId) {
                continue;
            }
            $groups[$toId][] = $detail;
        }
        if ($groups === []) {
            return [];
        }

        $variantIds = [];
        foreach ($details as $detail) {
            $variantIds[(int) $detail['product_variant_id']] = true;
        }
        $variants = DB::table('product_variants')
            ->whereIn('product_variant_id', array_keys($variantIds))
            ->get(['product_variant_id', 'product_id'])
            ->keyBy('product_variant_id');

        $created = [];
        $docCode = $record->return_group ?: $record->return_number;
        foreach ($groups as $destinationId => $items) {
            $fromId = (int) $items[0]['warehouse_id'];
            $transfer = StockTransfer::query()->create([
                'transfer_code' => 'ST-'.$docCode.'-'.$destinationId,
                'transfer_date' => $record->return_date,
                'sender_id' => $this->userId() ?: $record->created_by,
                'from_warehouse_id' => $fromId,
                'to_warehouse_id' => (int) $destinationId,
                'note' => 'Pengembalian '.$docCode.' dari armada '.$customerName,
                'source_type' => 'customer_return',
                'source_id' => (int) $record->return_id,
                'status' => 1,
                'created_by' => $this->userId() ?: null,
            ]);
            foreach ($items as $item) {
                $variant = $variants->get((int) $item['product_variant_id']);
                StockTransferDetail::query()->create([
                    'st_id' => $transfer->st_id,
                    'product_id' => (int) ($variant->product_id ?? 0),
                    'product_variant_id' => (int) $item['product_variant_id'],
                    'unit_id' => (int) $item['unit_id'],
                    'received_unit_id' => null,
                    'qty' => (int) $item['qty'],
                    'qty_received' => null,
                    'status' => 1,
                ]);
            }
            $created[] = (int) $transfer->st_id;
        }

        return $created;
    }

    private function countUnifiedRows(string $search): int
    {
        return count($this->buildUnifiedRows($search));
    }

    public function creatorFilterOptions(Request $request): JsonResponse
    {
        $this->authorizeAbility('view');
        $warehouseId = $this->activeWarehouseId();

        return CreatorFilterOptions::response('return', $warehouseId, $request->input('q'), fn () => $this->creatorOptions($warehouseId));
    }

    /**
     * Staf pembuat Pengembalian non-PMO di gudang aktif (DISTINCT, tanpa membangun list penuh).
     *
     * @return array<int, string> staff_id => staff_name
     */
    public function creatorOptions(int $warehouseId): array
    {
        $ids = [];
        foreach (['customer_supply_returns' => 'csr', 'customer_product_returns' => 'cpr'] as $table => $alias) {
            $query = DB::table("{$table} as {$alias}")
                ->where("{$alias}.status", '>', 0)
                ->whereNull("{$alias}.ref_shipment_id")
                ->whereNotNull("{$alias}.created_by")
                ->distinct();
            $this->applyWarehouseScope($query, $alias, $warehouseId);
            array_push($ids, ...$query->pluck("{$alias}.created_by")->all());
        }
        if ($ids === []) {
            return [];
        }

        return Staff::whereIn('staff_id', array_unique($ids))->orderBy('staff_name')->pluck('staff_name', 'staff_id')->all();
    }

    /**
     * Filter list setelah unify (tipe campuran dihitung di merge).
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array{date_from: string, date_to: string, status: string, return_type: string, created_by?: string}  $filters
     * @return array<int, array<string, mixed>>
     */
    private function applyListFilters(array $rows, array $filters): array
    {
        $dateFrom = $filters['date_from'] ?? '';
        $dateTo = $filters['date_to'] ?? '';
        $status = $filters['status'] ?? '';
        $type = $filters['return_type'] ?? '';
        $creator = $filters['created_by'] ?? '';
        if ($dateFrom === '' && $dateTo === '' && $status === '' && $type === '' && $creator === '') {
            return $rows;
        }

        return array_values(array_filter($rows, function ($row) use ($dateFrom, $dateTo, $status, $type, $creator) {
            // Sama dengan renderCreatedBySync: dokumen ber-ref_shipment_id tampil sebagai "Sinkronisasi PMO".
            $isPmo = trim((string) ($row['ref_shipment_id'] ?? '')) !== '';
            if ($creator === 'pmo' && ! $isPmo) {
                return false;
            }
            if ($creator !== '' && $creator !== 'pmo'
                && ($isPmo || ! ctype_digit($creator) || (int) ($row['created_by'] ?? 0) !== (int) $creator)) {
                return false;
            }
            $date = substr((string) ($row['return_date'] ?? ''), 0, 10);
            if ($dateFrom !== '' && ($date === '' || $date < $dateFrom)) {
                return false;
            }
            if ($dateTo !== '' && ($date === '' || $date > $dateTo)) {
                return false;
            }
            if ($status !== '' && ctype_digit($status) && (int) ($row['status'] ?? 0) !== (int) $status) {
                return false;
            }
            if ($type !== '' && (string) ($row['return_type'] ?? '') !== $type) {
                return false;
            }

            return true;
        }));
    }

    private function activeWarehouseId(): int
    {
        return (int) (Session::get('active_warehouse_id') ?? 0);
    }

    private function assertQcStaffForActiveWarehouse(int $staffId): int
    {
        $allowed = collect(Staff::qcGudangForWarehouse($this->activeWarehouseId()))
            ->pluck('id')
            ->all();
        if (! in_array($staffId, $allowed, true)) {
            throw ValidationException::withMessages([
                'qc_staff_id' => 'Staff QC harus role QC gudang dan sudah di-assign ke gudang aktif.',
            ]);
        }

        return $staffId;
    }

    /**
     * GitHub #205: tombol Konfirmasi & popup approval staff QC hanya untuk role yang berhak —
     * Staf QC & Gudang yang di-assign ke gudang aktif, Direksi/Developer (boleh menggantikan),
     * atau Super Admin (role_id -1, tetap boleh seperti sebelumnya).
     */
    /** Current user, dipakai popup approval staff QC untuk auto-fill (tetap read-only). */
    private function currentQcStaffContext(): ?array
    {
        if (! CustomerReturnAccess::canConfirmQc()) {
            return null;
        }

        $user = Session::get('user');
        $staffId = (int) ($user->staff_id ?? 0);
        if ($staffId <= 0) {
            return null;
        }

        $name = DB::table('staffs')->where('staff_id', $staffId)->value('staff_name');

        return ['id' => $staffId, 'name' => $name !== null ? (string) $name : ''];
    }

    private function qcStaffIdFrom($record): ?int
    {
        if (! $record || ! Schema::hasColumn($record->getTable(), 'qc_staff_id')) {
            return null;
        }
        $id = (int) ($record->qc_staff_id ?? 0);

        return $id > 0 ? $id : null;
    }

    private function qcStaffNameFrom($record): ?string
    {
        $id = $this->qcStaffIdFrom($record);
        if (! $id) {
            return null;
        }

        $name = DB::table('staffs')->where('staff_id', $id)->value('staff_name');

        return $name !== null ? (string) $name : null;
    }

    /**
     * return_group yang punya minimal 1 detail (bahan/produk) di gudang aktif.
     *
     * @return array<int, string>
     */
    private function returnGroupsForWarehouse(int $warehouseId, bool $activeIsMain): array
    {
        if ($warehouseId <= 0) {
            return [];
        }

        $fromSupply = DB::table('customer_supply_return_details as d')
            ->join('customer_supply_returns as h', 'h.return_id', '=', 'd.return_id')
            ->where('d.status', '>', 0)
            ->where('h.status', '>', 0)
            ->whereNotNull('h.return_group');
        $this->applyProductDetailWarehouseFilter($fromSupply, 'd', $warehouseId, $activeIsMain);
        $fromSupply = $fromSupply->distinct()->pluck('h.return_group');

        $fromProduct = DB::table('customer_product_return_details as d')
            ->join('customer_product_returns as h', 'h.return_id', '=', 'd.return_id')
            ->where('d.status', '>', 0)
            ->where('h.status', '>', 0)
            ->whereNotNull('h.return_group');
        $this->applyProductDetailWarehouseFilter($fromProduct, 'd', $warehouseId, $activeIsMain);
        $fromProduct = $fromProduct->distinct()->pluck('h.return_group');

        return $fromSupply->merge($fromProduct)->filter()->unique()->values()->all();
    }

    /**
     * @return array<int, int>
     */
    private function standaloneSupplyReturnIdsForWarehouse(int $warehouseId, bool $activeIsMain): array
    {
        if ($warehouseId <= 0) {
            return [];
        }

        $query = DB::table('customer_supply_return_details as d')
            ->join('customer_supply_returns as h', 'h.return_id', '=', 'd.return_id')
            ->where('d.status', '>', 0)
            ->where('h.status', '>', 0)
            ->whereNull('h.return_group');
        $this->applyProductDetailWarehouseFilter($query, 'd', $warehouseId, $activeIsMain);

        return $query->distinct()
            ->pluck('d.return_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @return array<int, int>
     */
    private function standaloneProductReturnIdsForWarehouse(int $warehouseId, bool $activeIsMain): array
    {
        if ($warehouseId <= 0) {
            return [];
        }

        $query = DB::table('customer_product_return_details as d')
            ->join('customer_product_returns as h', 'h.return_id', '=', 'd.return_id')
            ->where('d.status', '>', 0)
            ->where('h.status', '>', 0)
            ->whereNull('h.return_group');
        $this->applyProductDetailWarehouseFilter($query, 'd', $warehouseId, $activeIsMain);

        return $query->distinct()
            ->pluck('d.return_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Filter baris produk per gudang aktif.
     * - Gudang eceran: hanya warehouse_id = eceran (retur langsung ke gudang itu).
     *   Baris utama + destination eceran (ST setelah ACC) tidak tampil di eceran (9ffd3a09).
     * - Gudang utama: warehouse_id = utama — mencakup stay (dest=utama/null) dan
     *   mixed destinasi eceran (dest=eceran). Dokumen tampil jika ada detail di utama.
     * - warehouse_id NULL (GitHub #203 follow-up, 2026-09-25) — baris produk satuan eceran dari
     *   PMO yang belum diisi gudangnya sama sekali (SATU-SATUNYA kasus yang masih bisa NULL sejak
     *   ShipmentReturnController::resolveProductWarehouses() default ke gudang utama untuk baris
     *   non-eceran). Diperlakukan SEOLAH-OLAH warehouse_id-nya gudang utama UNTUK KEPERLUAN
     *   TAMPILAN SAJA (tidak menulis apa pun ke kolomnya) — jadi HANYA muncul saat staf sedang
     *   melihat gudang utama ($activeIsMain), TIDAK muncul di gudang eceran manapun. Keputusan
     *   pemilik produk 2026-09-25: baris yang belum ditentukan gudangnya dikelola dari gudang
     *   utama (tempat retur pertama kali "mendarat" secara default), bukan bocor ke semua gudang.
     * - Dipakai juga untuk baris BAHAN (GitHub #216 follow-up, 2026-10-13): potongan barang dari
     *   POST /payments/cash sengaja membuat baris bahan dengan warehouse_id NULL supaya staf yang
     *   memilih gudangnya (utama atau eceran). Sebelumnya filter bahan hanya mencocokkan
     *   warehouse_id persis, jadi dokumen itu tidak pernah muncul di daftar gudang mana pun dan
     *   gudangnya tidak bisa dipilih. Aturan tampilannya sama dengan baris produk di atas.
     */
    private function applyProductDetailWarehouseFilter($query, string $alias, int $warehouseId, bool $activeIsMain): void
    {
        $query->where(function ($q) use ($alias, $warehouseId, $activeIsMain) {
            $q->where("{$alias}.warehouse_id", $warehouseId);
            if ($activeIsMain) {
                $q->orWhereNull("{$alias}.warehouse_id");
            }
        });
    }

    private function applyWarehouseScope($query, string $alias, int $warehouseId): void
    {
        if ($warehouseId <= 0) {
            $query->whereRaw('1 = 0');

            return;
        }

        $activeCtx = $this->activeWarehouseContext();
        $activeIsMain = ($activeCtx['is_main_warehouse'] ?? 1) === 1;
        $groups = $this->returnGroupsForWarehouse($warehouseId, $activeIsMain);
        $standaloneIds = $alias === 'csr'
            ? $this->standaloneSupplyReturnIdsForWarehouse($warehouseId, $activeIsMain)
            : $this->standaloneProductReturnIdsForWarehouse($warehouseId, $activeIsMain);

        if ($groups === [] && $standaloneIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function ($scoped) use ($alias, $groups, $standaloneIds) {
            if ($groups !== []) {
                $scoped->whereIn($alias . '.return_group', $groups);
            }
            if ($standaloneIds !== []) {
                $scoped->orWhereIn($alias . '.return_id', $standaloneIds);
            }
        });
    }

    private function buildUnifiedRows(string $search): array
    {
        $like = $search !== '' ? '%' . $search . '%' : null;
        $activeWh = $this->activeWarehouseId();

        $supplyQuery = DB::table('customer_supply_returns as csr')
            ->leftJoin('customers as c', 'c.customer_id', '=', 'csr.customer_id')
            ->leftJoin('staffs as creator', 'creator.staff_id', '=', 'csr.created_by')
            ->leftJoin('staffs as approver', 'approver.staff_id', '=', 'csr.acc_by')
            ->where('csr.status', '>', 0)
            ->select([
                'csr.return_id',
                'csr.return_number',
                'csr.return_group',
                'csr.return_date',
                'csr.ref_number',
                'csr.ref_shipment_id',
                'csr.ref_payment_number',
                'csr.status',
                'csr.notes',
                'csr.created_by',
                'c.customer_notes as customer_name',
                'creator.staff_name as created_by_name',
                'approver.staff_name as acc_by_name',
                DB::raw("'supply' as side"),
            ]);
        $this->selectApprovalColumns($supplyQuery, 'csr');
        $this->applyWarehouseScope($supplyQuery, 'csr', $activeWh);
        if ($like) {
            $supplyQuery->where(function ($query) use ($like) {
                $query->where('csr.return_number', 'like', $like)
                    ->orWhere('csr.return_group', 'like', $like)
                    ->orWhere('csr.ref_number', 'like', $like)
                    ->orWhere('csr.ref_shipment_id', 'like', $like)
                    ->orWhere('csr.ref_payment_number', 'like', $like)
                    ->orWhere('c.customer_notes', 'like', $like)
                    ->orWhere('creator.staff_name', 'like', $like)
                    ->orWhere('approver.staff_name', 'like', $like);
            });
        }

        $productQuery = DB::table('customer_product_returns as cpr')
            ->leftJoin('customers as c', 'c.customer_id', '=', 'cpr.customer_id')
            ->leftJoin('staffs as creator', 'creator.staff_id', '=', 'cpr.created_by')
            ->leftJoin('staffs as approver', 'approver.staff_id', '=', 'cpr.acc_by')
            ->where('cpr.status', '>', 0)
            ->select([
                'cpr.return_id',
                'cpr.return_number',
                'cpr.return_group',
                'cpr.return_date',
                'cpr.ref_number',
                'cpr.ref_shipment_id',
                'cpr.ref_payment_number',
                'cpr.status',
                'cpr.notes',
                'cpr.created_by',
                'c.customer_notes as customer_name',
                'creator.staff_name as created_by_name',
                'approver.staff_name as acc_by_name',
                DB::raw("'product' as side"),
            ]);
        $this->selectApprovalColumns($productQuery, 'cpr');
        $this->applyWarehouseScope($productQuery, 'cpr', $activeWh);
        if ($like) {
            $productQuery->where(function ($query) use ($like) {
                $query->where('cpr.return_number', 'like', $like)
                    ->orWhere('cpr.return_group', 'like', $like)
                    ->orWhere('cpr.ref_number', 'like', $like)
                    ->orWhere('cpr.ref_shipment_id', 'like', $like)
                    ->orWhere('cpr.ref_payment_number', 'like', $like)
                    ->orWhere('c.customer_notes', 'like', $like)
                    ->orWhere('creator.staff_name', 'like', $like)
                    ->orWhere('approver.staff_name', 'like', $like);
            });
        }

        $merged = [];
        foreach ($supplyQuery->get() as $row) {
            $key = $row->return_group ?: ('S:' . $row->return_id);
            if (! isset($merged[$key])) {
                $merged[$key] = $this->emptyUnifiedRow($key, $row);
            }
            $merged[$key]['has_supply'] = true;
            $merged[$key]['supply_return_id'] = (int) $row->return_id;
            $this->enrichUnifiedRow($merged[$key], $row);
        }
        foreach ($productQuery->get() as $row) {
            $key = $row->return_group ?: ('P:' . $row->return_id);
            if (! isset($merged[$key])) {
                $merged[$key] = $this->emptyUnifiedRow($key, $row);
            }
            $merged[$key]['has_product'] = true;
            $merged[$key]['product_return_id'] = (int) $row->return_id;
            $this->enrichUnifiedRow($merged[$key], $row);
        }

        foreach ($merged as &$row) {
            $row['return_type'] = $this->resolveType(! empty($row['has_supply']), ! empty($row['has_product']));
            $row['return_number'] = $row['return_group'] ?: $row['legacy_number'];
            unset($row['has_supply'], $row['has_product'], $row['legacy_number'], $row['return_group']);
        }
        unset($row);

        return array_values($merged);
    }

    private function emptyUnifiedRow(string $key, object $row): array
    {
        return [
            'doc_key' => $key,
            'return_group' => $row->return_group,
            'legacy_number' => $row->return_number,
            'return_number' => $row->return_group ?: $row->return_number,
            'return_date' => $row->return_date,
            'ref_number' => $row->ref_number,
            'ref_shipment_id' => $row->ref_shipment_id,
            'ref_payment_number' => $row->ref_payment_number,
            'customer_name' => $row->customer_name,
            'status' => (int) $row->status,
            'created_by' => (int) ($row->created_by ?? 0) ?: null,
            'created_by_name' => $row->created_by_name,
            'acc_by_name' => $row->acc_by_name,
            'qc_approved_by' => (int) ($row->qc_approved_by ?? 0),
            'ops_approved_by' => (int) ($row->ops_approved_by ?? 0),
            'rejected_by' => (int) ($row->rejected_by ?? 0),
            'has_supply' => false,
            'has_product' => false,
            'supply_return_id' => null,
            'product_return_id' => null,
            'return_id' => (int) $row->return_id,
            'return_type' => 'supply',
            'missing_master' => \App\ExternalApi\Support\MissingProductProvisioner::notesHaveMark($row->notes ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private function compareReturnSortValue(array $a, array $b, string $sortKey): int
    {
        if ($sortKey === 'return_number' || $sortKey === 'doc_key') {
            $an = (int) preg_replace('/\D+/', '', (string) ($a[$sortKey] ?? ''));
            $bn = (int) preg_replace('/\D+/', '', (string) ($b[$sortKey] ?? ''));

            return $an <=> $bn;
        }
        if ($sortKey === 'return_date' || $sortKey === 'status') {
            return ($a[$sortKey] ?? '') <=> ($b[$sortKey] ?? '');
        }

        return strcasecmp((string) ($a[$sortKey] ?? ''), (string) ($b[$sortKey] ?? ''));
    }

    private function enrichUnifiedRow(array &$target, object $row): void
    {
        // Prefer later / richer header fields when merging mixed sides
        if ($row->return_date) {
            $target['return_date'] = $row->return_date;
        }
        if ($row->ref_number) {
            $target['ref_number'] = $row->ref_number;
        }
        if ($row->ref_shipment_id) {
            $target['ref_shipment_id'] = $row->ref_shipment_id;
        }
        if ($row->ref_payment_number) {
            $target['ref_payment_number'] = $row->ref_payment_number;
        }
        if ($row->customer_name) {
            $target['customer_name'] = $row->customer_name;
        }
        if ($row->created_by_name) {
            $target['created_by'] = (int) ($row->created_by ?? 0) ?: null;
            $target['created_by_name'] = $row->created_by_name;
        }
        if ($row->acc_by_name) {
            $target['acc_by_name'] = $row->acc_by_name;
        }
        // Sisi yang belum ACC menahan tahap dokumen campuran.
        foreach (['qc_approved_by', 'ops_approved_by'] as $col) {
            $value = (int) ($row->{$col} ?? 0);
            if (! isset($target[$col]) || $value <= 0) {
                $target[$col] = $value;
            }
        }
        if ((int) ($row->rejected_by ?? 0) > 0) {
            $target['rejected_by'] = (int) $row->rejected_by;
        }
        // If sides diverge on status, surface the more "open" one (pending wins)
        $status = (int) $row->status;
        if (! isset($target['status']) || $status === 1 || ((int) $target['status'] !== 1 && $status < (int) $target['status'])) {
            $target['status'] = $status;
        }
        if ($row->return_group) {
            $target['return_group'] = $row->return_group;
        }
        if (\App\ExternalApi\Support\MissingProductProvisioner::notesHaveMark($row->notes ?? '')) {
            $target['missing_master'] = true;
        }
        $rid = (int) $row->return_id;
        if ($rid > (int) ($target['return_id'] ?? 0)) {
            $target['return_id'] = $rid;
        }
    }

    private function resolveType(bool $hasSupply, bool $hasProduct): string
    {
        return CustomerReturnCreation::resolveType($hasSupply, $hasProduct);
    }

    private function resolveBundle(string $docKey, bool $lock = false): ?array
    {
        $supply = null;
        $product = null;

        if (str_starts_with($docKey, 'S:')) {
            $id = (int) substr($docKey, 2);
            $q = CustomerSupplyReturn::where('return_id', $id)->where('status', '>', 0);
            $supply = $lock ? $q->lockForUpdate()->first() : $q->first();
            if ($supply && $supply->return_group) {
                $pq = CustomerProductReturn::where('return_group', $supply->return_group)->where('status', '>', 0);
                $product = $lock ? $pq->lockForUpdate()->first() : $pq->first();
            }
        } elseif (str_starts_with($docKey, 'P:')) {
            $id = (int) substr($docKey, 2);
            $q = CustomerProductReturn::where('return_id', $id)->where('status', '>', 0);
            $product = $lock ? $q->lockForUpdate()->first() : $q->first();
            if ($product && $product->return_group) {
                $sq = CustomerSupplyReturn::where('return_group', $product->return_group)->where('status', '>', 0);
                $supply = $lock ? $sq->lockForUpdate()->first() : $sq->first();
            }
        } else {
            $sq = CustomerSupplyReturn::where('return_group', $docKey)->where('status', '>', 0);
            $pq = CustomerProductReturn::where('return_group', $docKey)->where('status', '>', 0);
            $supply = $lock ? $sq->lockForUpdate()->first() : $sq->first();
            $product = $lock ? $pq->lockForUpdate()->first() : $pq->first();
        }

        if (! $supply && ! $product) {
            return null;
        }

        $primary = $supply ?: $product;
        $customerId = $primary->customer_id;
        $customer = DB::table('customers')->where('customer_id', $customerId)->first([
            'customer_notes',
            'customer_code',
            'customer_pic',
            'customer_pic_phone',
        ]);
        $customerName = $customer?->customer_notes;
        $createdBy = $primary->created_by;
        $accBy = $primary->acc_by;
        $createdByName = $createdBy
            ? DB::table('staffs')->where('staff_id', $createdBy)->value('staff_name')
            : null;
        $accByName = $accBy
            ? DB::table('staffs')->where('staff_id', $accBy)->value('staff_name')
            : null;

        $group = $supply->return_group ?? $product->return_group ?? null;
        $docKeyResolved = $group ?: ($supply ? ('S:' . $supply->return_id) : ('P:' . $product->return_id));
        $display = $group ?: $primary->return_number;
        $hasSupply = $supply !== null;
        $hasProduct = $product !== null;

        $supplyDetails = [];
        if ($supply) {
            $supplyDetails = DB::table('customer_supply_return_details as d')
                ->join('supplies as s', 's.supplies_id', '=', 'd.supplies_id')
                ->join('units as u', 'u.unit_id', '=', 'd.unit_id')
                // leftJoin (GitHub #203 follow-up) -- warehouse_id boleh NULL (retur dari PMO yang
                // belum diisi admin), sebuah INNER JOIN di sini akan DIAM-DIAM MEMBUANG baris itu
                // dari respons, jadi baris yang justru paling perlu diisi manual tidak pernah
                // muncul di modal Edit sama sekali. Bug lama, baru kelihatan sekarang karena baris
                // dengan warehouse_id NULL sebelumnya cuma bisa terjadi pada kasus produk eceran.
                ->leftJoin('warehouses as w', 'w.id', '=', 'd.warehouse_id')
                ->where('d.return_id', $supply->return_id)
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
                ])->all();
        }

        $productDetails = [];
        if ($product) {
            $hasDest = Schema::hasColumn('customer_product_return_details', 'destination_warehouse_id');
            $hasRetailCol = Schema::hasColumn('product_variants', 'retail_unit');
            $select = [
                'd.return_detail_id',
                'd.product_variant_id',
                'd.unit_id',
                'd.warehouse_id',
                'd.qty',
                'p.product_name',
                'pv.product_variant_name',
                'pv.product_variant_sku',
                'p.category_id',
                'u.unit_name',
                'u.unit_short_name',
                'w.warehouse_name',
            ];
            if ($hasDest) {
                $select[] = 'd.destination_warehouse_id';
                $select[] = 'dw.warehouse_name as destination_warehouse_name';
            }
            if ($hasRetailCol) {
                $select[] = 'pv.retail_unit';
            }
            $query = DB::table('customer_product_return_details as d')
                ->join('product_variants as pv', 'pv.product_variant_id', '=', 'd.product_variant_id')
                ->join('products as p', 'p.product_id', '=', 'pv.product_id')
                ->join('units as u', 'u.unit_id', '=', 'd.unit_id')
                // leftJoin, sama alasan seperti sisi bahan di atas.
                ->leftJoin('warehouses as w', 'w.id', '=', 'd.warehouse_id')
                ->where('d.return_id', $product->return_id)
                ->where('d.status', 1)
                ->orderBy('d.return_detail_id');
            if ($hasDest) {
                $query->leftJoin('warehouses as dw', 'dw.id', '=', 'd.destination_warehouse_id');
            }
            $productDetails = $query->get($select);
            foreach ($productDetails as $detail) {
                $detail->product_label = $this->formatProductVariantLabel(
                    $detail->product_name ?? '',
                    $detail->product_variant_name ?? '',
                    $detail->product_variant_sku ?? ''
                );
                $category = DB::table('categories')->where('category_id', $detail->category_id)->value('category_name');
                $detail->missing_master = \App\ExternalApi\Support\MissingProductProvisioner::isMarked($detail->product_name ?? '')
                    || \App\ExternalApi\Support\MissingProductProvisioner::isMarked($detail->product_variant_name ?? '')
                    || strcasecmp(trim((string) $category), \App\ExternalApi\Support\MissingProductProvisioner::CATEGORY) === 0;
                $variant = \App\Models\ProductVariant::find((int) $detail->product_variant_id);
                $detail->inactive_master = $variant !== null
                    && (new \App\ExternalApi\Support\MissingProductProvisioner())->variantIsInactive($variant);
            }
            $productDetails = $productDetails->all();
        }

        // array_values wajib: array_filter mempertahankan index — dokumen produk-only
        // status 2 jadi [1=>2], lalu $statuses[0]??1 salah jadi 1 (Edit tampil di Diterima).
        $statuses = array_values(array_filter([
            $supply ? (int) $supply->status : null,
            $product ? (int) $product->status : null,
        ], fn ($v) => $v !== null));
        if (in_array(1, $statuses, true)) {
            $status = 1;
        } else {
            $status = (int) ($statuses[0] ?? 1);
        }

        return [
            'doc_key' => $docKeyResolved,
            'return_group' => $group,
            'display_number' => $display,
            'return_type' => $this->resolveType($hasSupply, $hasProduct),
            'status' => $status,
            'supply' => $supply,
            'product' => $product,
            'supply_details' => $supplyDetails,
            'product_details' => $productDetails,
            'header' => [
                'from_pmo' => ReturnShipmentGate::fromPmo($supply, $product),
                'customer_id' => (int) $customerId,
                'customer_name' => $customerName,
                'customer_code' => $customer?->customer_code,
                'customer_pic' => $customer?->customer_pic,
                'customer_pic_phone' => $customer?->customer_pic_phone,
                'return_date' => optional($primary->return_date)->format('Y-m-d') ?? (string) $primary->return_date,
                'ref_number' => $primary->ref_number,
                // GitHub #203 follow-up: ditampilkan sebagai badge "Dari PMO" di daftar & modal --
                // hanya terisi untuk dokumen yang dibuat lewat POST /shipments/returns dengan
                // ref_shipment_id (App\Http\Controllers\ExternalApi\V1\ShipmentReturnController).
                'ref_shipment_id' => $supply->ref_shipment_id ?? $product->ref_shipment_id ?? null,
                // GitHub #216: No. Dokumen Pembayaran PMO, hanya untuk retur dari potongan barang
                // pada POST /payments/cash.
                'ref_payment_number' => $supply->ref_payment_number ?? $product->ref_payment_number ?? null,
                'notes' => $primary->notes,
                'proof_path' => $primary->proof_path,
                'status' => $status,
                'created_by_name' => $createdByName,
                'acc_by_name' => $accByName,
                'qc_staff_id' => $this->qcStaffIdFrom($primary),
                'qc_staff_name' => $this->qcStaffNameFrom($primary),
                'created_at' => $primary->created_at?->toDateTimeString(),
            ],
        ];
    }

    /**
     * Payload FORM-OPS-32 (Formulir Sisa Barang) dari satu dokumen pengembalian.
     *
     * @param  array<string, mixed>  $bundle
     * @return array<string, mixed>
     */
    private function buildPrintPayload(array $bundle): array
    {
        $header = $bundle['header'];
        $tanggal = $this->formatPrintDate($header['return_date'] ?? null);
        $jam = $this->formatPrintTime($header['created_at'] ?? null);
        $items = [];

        foreach ($bundle['supply_details'] ?? [] as $detail) {
            $unit = trim((string) ($detail->unit_short_name ?: $detail->unit_name ?: ''));
            $name = trim((string) ($detail->supplies_name ?? '-'));
            $items[] = [
                'nama' => $name,
                'qty' => (int) ($detail->qty ?? 0),
                'unit' => $unit,
            ];
        }
        foreach ($bundle['product_details'] ?? [] as $detail) {
            $unit = trim((string) ($detail->unit_short_name ?: $detail->unit_name ?: ''));
            $name = trim(preg_replace(
                '/\s+/',
                ' ',
                trim((string) ($detail->product_name ?? '')) . ' ' . trim((string) ($detail->product_variant_name ?? ''))
            ));
            if ($name === '') {
                $label = (string) ($detail->product_label ?? '');
                $name = str_contains($label, ' | ') ? trim(explode(' | ', $label, 2)[1]) : $label;
            }
            $items[] = [
                'nama' => $name !== '' ? $name : '-',
                'qty' => (int) ($detail->qty ?? 0),
                'unit' => $unit,
            ];
        }

        $minRows = 6;
        while (count($items) < $minRows) {
            $items[] = ['nama' => '', 'qty' => null, 'unit' => ''];
        }

        $armadaName = trim((string) ($header['customer_name'] ?? ''));
        $sopirName = trim((string) ($header['customer_pic'] ?? ''));

        return [
            'nomor_dokumen' => $bundle['display_number'] ?: '-',
            'tanggal' => $tanggal,
            'jam' => $jam,
            'pic_name' => $sopirName !== '' ? $sopirName : ($armadaName !== '' ? $armadaName : '-'),
            'sopir_name' => $sopirName,
            'kepala_operasional' => $this->kepalaOperasionalGudangName($bundle),
            'staff_qc' => trim((string) ($header['qc_staff_name'] ?? '')),
            'items' => $items,
        ];
    }

    private function selectApprovalColumns($query, string $alias): void
    {
        $table = $alias === 'csr' ? 'customer_supply_returns' : 'customer_product_returns';
        if (Schema::hasColumn($table, 'qc_approved_by')) {
            $query->addSelect([
                $alias . '.qc_approved_by',
                $alias . '.ops_approved_by',
                $alias . '.rejected_by',
            ]);

            return;
        }
        $query->addSelect([
            DB::raw('NULL as qc_approved_by'),
            DB::raw('NULL as ops_approved_by'),
            DB::raw('NULL as rejected_by'),
        ]);
    }

    private function kepalaOperasionalGudangName(array $bundle): string
    {
        $opsId = (int) ($bundle['product']->ops_approved_by ?? $bundle['supply']->ops_approved_by ?? 0);
        if ($opsId > 0) {
            return trim((string) (DB::table('staffs')->where('staff_id', $opsId)->value('staff_name') ?? ''));
        }
        if (! Schema::hasTable('staff_warehouses') || ! Schema::hasColumn('staff_warehouses', 'is_kepala_cabang')) {
            return '';
        }

        $warehouseIds = [];
        foreach ($bundle['supply_details'] ?? [] as $detail) {
            $id = (int) ($detail->warehouse_id ?? 0);
            if ($id > 0) {
                $warehouseIds[$id] = true;
            }
        }
        foreach ($bundle['product_details'] ?? [] as $detail) {
            $id = (int) ($detail->warehouse_id ?? 0);
            if ($id > 0) {
                $warehouseIds[$id] = true;
            }
        }
        $activeId = $this->activeWarehouseId();
        if ($activeId > 0) {
            $warehouseIds[$activeId] = true;
        }
        if ($warehouseIds === []) {
            return '';
        }

        $staffId = (int) DB::table('staff_warehouses')
            ->whereIn('warehouse_id', array_keys($warehouseIds))
            ->where('is_kepala_cabang', 1)
            ->value('staff_id');
        if ($staffId <= 0) {
            return '';
        }

        return trim((string) (DB::table('staffs')->where('staff_id', $staffId)->value('staff_name') ?? ''));
    }

    private function formatPrintDate($value): string
    {
        if (! $value) {
            return '';
        }
        try {
            return Carbon::parse($value)->format('d/m/Y');
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }

    private function formatPrintTime($value): string
    {
        if (! $value) {
            return '';
        }
        try {
            return Carbon::parse($value)->format('H:i');
        } catch (\Throwable $e) {
            return '';
        }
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
            'supply_details' => ['nullable'],
            'product_details' => ['nullable'],
            'proof' => [$proofRequired ? 'required_without:proof_base64' : 'nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'proof_base64' => [$proofRequired ? 'required_without:proof' : 'nullable', 'string'],
            'qc_staff_id' => ['required', 'integer', 'min:1'],
        ]);
        $validator->validate();

        $qcStaffId = $this->assertQcStaffForActiveWarehouse((int) $request->input('qc_staff_id'));

        $supplyDetails = $this->parseSupplyDetails($request->input('supply_details'));
        $productDetails = $this->parseProductDetails($request->input('product_details'));
        $activeCtx = $this->activeWarehouseContext();
        $activeIsMain = ($activeCtx['is_main_warehouse'] ?? 1) === 1;
        if (! $activeIsMain && $supplyDetails !== []) {
            throw ValidationException::withMessages([
                'supply_details' => 'Gudang eceran tidak menerima pengembalian bahan mentah.',
            ]);
        }
        if (! $activeIsMain && $productDetails === []) {
            throw ValidationException::withMessages([
                'product_details' => 'Minimal satu produk jadi satuan eceran wajib ditambahkan.',
            ]);
        }
        if ($supplyDetails === [] && $productDetails === []) {
            throw ValidationException::withMessages([
                'supply_details' => 'Minimal satu bahan mentah atau produk jadi harus ditambahkan.',
            ]);
        }

        return [[
            'customer_id' => (int) $request->input('customer_id'),
            'return_date' => $request->input('return_date'),
            'ref_number' => trim((string) $request->input('ref_number', '')),
            'notes' => trim((string) $request->input('notes', '')),
            'qc_staff_id' => $qcStaffId,
        ], $supplyDetails, $productDetails];
    }

    private function parseSupplyDetails($raw): array
    {
        $details = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($details) || $details === []) {
            return [];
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
                throw ValidationException::withMessages(["supply_details.$index.qty" => 'Qty harus lebih dari 0.']);
            }
        }

        return array_values($merged);
    }

    private function parseProductDetails($raw): array
    {
        $details = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($details) || $details === []) {
            return [];
        }
        $merged = [];
        foreach ($details as $index => $detail) {
            $rules = [
                'product_variant_id' => ['required', 'integer', 'min:1'],
                'unit_id' => ['required', 'integer', 'min:1'],
                'warehouse_id' => ['required', 'integer', 'min:1'],
                'qty' => ['required', 'integer', 'min:1', 'max:999999999999'],
            ];
            if (Schema::hasColumn('customer_product_return_details', 'destination_warehouse_id')) {
                $rules['destination_warehouse_id'] = ['nullable', 'integer', 'min:1'];
            }
            $line = Validator::make((array) $detail, $rules)->validate();
            $destKey = (int) ($line['destination_warehouse_id'] ?? 0);
            $key = $line['product_variant_id'] . '|' . $line['unit_id'] . '|' . $line['warehouse_id'] . '|' . $destKey;
            if (! isset($merged[$key])) {
                $merged[$key] = $line;
            } else {
                $merged[$key]['qty'] = (int) $merged[$key]['qty'] + (int) $line['qty'];
            }
            if ($merged[$key]['qty'] <= 0) {
                throw ValidationException::withMessages(["product_details.$index.qty" => 'Qty harus lebih dari 0.']);
            }
        }

        return array_values($merged);
    }

    private function validateSupplyDetails(array $details): void
    {
        if ($details === []) {
            return;
        }
        $context = $this->buildReturnContext();
        $allowed = collect($context['supplies'])->keyBy('supplies_id');
        // Gudang utama ATAU eceran (PMO issue #28): potongan barang dari POST /payments/cash
        // (mis. jerigen) datang tanpa gudang dan staf memilih gudang eceran tujuannya.
        // acceptSupply() sudah membedakan keduanya -- roll-up hanya di gudang utama.
        $activeWarehouseIds = DB::table('warehouses')->where('status', 1)->pluck('id')->map(fn ($id) => (int) $id);

        foreach ($details as $index => $detail) {
            $supply = $allowed->get((int) $detail['supplies_id']);
            if (! $supply) {
                throw ValidationException::withMessages(["supply_details.$index.supplies_id" => 'Bahan tidak aktif atau tidak valid.']);
            }
            if (! collect($supply['units'])->contains(fn ($unit) => (int) $unit['unit_id'] === (int) $detail['unit_id'])) {
                throw ValidationException::withMessages(["supply_details.$index.unit_id" => 'Satuan tidak aktif untuk bahan yang dipilih.']);
            }
            if (! $activeWarehouseIds->contains((int) $detail['warehouse_id'])) {
                throw ValidationException::withMessages(["supply_details.$index.warehouse_id" => 'Gudang tujuan bahan harus gudang aktif.']);
            }
        }
    }

    private function validateProductDetails(array $details): void
    {
        if ($details === []) {
            return;
        }
        $context = $this->buildReturnContext();
        $allowed = collect($context['products'])->keyBy('product_variant_id');
        $warehousesById = collect($context['product_warehouses'])->keyBy('id');
        $warehouseIds = $warehousesById->keys()->map(fn ($id) => (int) $id);
        $mainWarehouseIds = collect($context['supply_warehouses'])->pluck('id')->map(fn ($id) => (int) $id);

        foreach ($details as $index => $detail) {
            $product = $allowed->get((int) $detail['product_variant_id']);
            if (! $product) {
                $variant = \App\Models\ProductVariant::find((int) $detail['product_variant_id']);
                $inactive = $variant !== null && (new \App\ExternalApi\Support\MissingProductProvisioner())->variantIsInactive($variant);
                $label = $variant
                    ? trim((string) \App\Models\Product::where('product_id', $variant->product_id)->value('product_name'))
                    : '';
                throw ValidationException::withMessages(["product_details.$index.product_variant_id" => $inactive
                    ? 'Produk nonaktif di IPM: '.($label !== '' ? $label : $detail['product_variant_id']).'. Pengembalian tidak bisa diproses.'
                    : 'Produk tidak aktif atau tidak valid.']);
            }
            $liveVariant = \App\Models\ProductVariant::find((int) $detail['product_variant_id']);
            if ($liveVariant !== null && (new \App\ExternalApi\Support\MissingProductProvisioner())->variantIsInactive($liveVariant)) {
                $label = trim((string) \App\Models\Product::where('product_id', $liveVariant->product_id)->value('product_name'));
                throw ValidationException::withMessages(["product_details.$index.product_variant_id" => 'Produk nonaktif di IPM: '.($label !== '' ? $label : $detail['product_variant_id']).'. Pengembalian tidak bisa diproses.']);
            }
            if (! collect($product['units'])->contains(fn ($unit) => (int) $unit['unit_id'] === (int) $detail['unit_id'])) {
                throw ValidationException::withMessages(["product_details.$index.unit_id" => 'Satuan tidak aktif untuk produk yang dipilih.']);
            }
            if (! $warehouseIds->contains((int) $detail['warehouse_id'])) {
                throw ValidationException::withMessages(["product_details.$index.warehouse_id" => 'Gudang tujuan tidak valid.']);
            }
            $retailUnitId = (int) ($product['retail_unit'] ?? 0);
            $isRetailUnit = $retailUnitId > 0 && (int) $detail['unit_id'] === $retailUnitId;
            if ($isRetailUnit) {
                $receiveWarehouse = $warehousesById->get((int) $detail['warehouse_id']);
                $receiveIsRetail = $receiveWarehouse && (int) ($receiveWarehouse['is_main_warehouse'] ?? 1) === 0;
                // Mirror Produksi: eceran langsung, atau utama (stok) tanpa ST wajib.
                // Destination eceran opsional (Transfer → ST saat ACC); destination non-eceran diabaikan.
                if ($receiveIsRetail || $mainWarehouseIds->contains((int) $detail['warehouse_id'])) {
                    continue;
                }
                throw ValidationException::withMessages([
                    "product_details.$index.warehouse_id" => 'Satuan eceran harus ke gudang utama atau gudang eceran aktif.',
                ]);
            } elseif (! $mainWarehouseIds->contains((int) $detail['warehouse_id'])) {
                throw ValidationException::withMessages([
                    "product_details.$index.warehouse_id" => 'Satuan selain eceran harus dikembalikan ke gudang utama.',
                ]);
            }
        }
    }

    private function buildReturnContext(): array
    {
        return [
            'supplies' => CustomerReturnCreation::suppliesContext(),
            'products' => CustomerReturnCreation::productsContext(),
            'supply_warehouses' => $this->mainWarehouses(),
            'product_warehouses' => $this->allActiveWarehouses(),
            'active_warehouse' => $this->activeWarehouseContext(),
            'qc_staff' => Staff::qcGudangForWarehouse($this->activeWarehouseId()),
            'current_qc_staff' => $this->currentQcStaffContext(),
        ];
    }

    private function activeWarehouseContext(): ?array
    {
        $activeId = (int) (session('active_warehouse_id') ?? 0);
        if ($activeId <= 0) {
            return null;
        }

        $row = DB::table('warehouses as w')
            ->leftJoin('warehouse_types as wt', 'wt.id', '=', 'w.warehouse_type_id')
            ->where('w.id', $activeId)
            ->where('w.status', 1)
            ->first(['w.id', 'w.warehouse_name', 'wt.is_main_warehouse']);

        if (! $row) {
            return null;
        }

        return [
            'id' => (int) $row->id,
            'warehouse_name' => $row->warehouse_name,
            'is_main_warehouse' => (int) ($row->is_main_warehouse ?? 1),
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

    private function allActiveWarehouses(): array
    {
        return DB::table('warehouses as w')
            ->leftJoin('warehouse_types as wt', 'wt.id', '=', 'w.warehouse_type_id')
            ->where('w.status', 1)
            ->orderByDesc('wt.is_main_warehouse')
            ->orderBy('w.warehouse_name')
            ->get(['w.id', 'w.warehouse_name', 'wt.is_main_warehouse'])
            ->map(fn ($warehouse) => [
                'id' => (int) $warehouse->id,
                'warehouse_name' => $warehouse->warehouse_name,
                'is_main_warehouse' => (int) ($warehouse->is_main_warehouse ?? 1),
            ])
            ->values()->all();
    }

    /** @param  array<int, array<string, mixed>>  $details */
    private function replaceSupplyDetails(int $returnId, array $details): void
    {
        CustomerReturnCreation::replaceSupplyDetails($returnId, $details);
    }

    /** @param  array<int, array<string, mixed>>  $details */
    private function replaceProductDetails(int $returnId, array $details): void
    {
        CustomerReturnCreation::replaceProductDetails($returnId, $details);
    }

    private function generateReturnGroup(): string
    {
        return CustomerReturnCreation::generateReturnGroup();
    }

    private function storeProof(Request $request, bool $required): ?string
    {
        return CustomerReturnCreation::storeProofFromInput(
            $request->filled('proof_base64') ? (string) $request->input('proof_base64') : null,
            $request->hasFile('proof') ? $request->file('proof') : null,
            $required,
        );
    }

    private function deleteProof(?string $path): void
    {
        CustomerReturnCreation::deleteProof($path);
    }

    private function formatProductVariantLabel($productName, $variantName = '', $sku = ''): string
    {
        return CustomerReturnCreation::formatProductVariantLabel($productName, $variantName, $sku);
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
