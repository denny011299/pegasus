<?php

namespace App\Http\Controllers\ExternalApi\V1;

use App\ExternalApi\Errors\ErrorCatalog;
use App\ExternalApi\Http\ApiResponse;
use App\ExternalApi\Support\ShipmentPhotoStore;
use App\ExternalApi\Support\ShipmentStatusMap;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ExternalApi\V1\Concerns\ChecksStockAvailability;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\ProductVariant;
use App\Models\ProductionPlanning;
use App\Models\SalesOrder;
use App\Models\SalesOrderDetail;
use App\Models\ShipmentShortageDocument;
use App\Models\Unit;
use App\ExternalApi\Support\MissingProductProvisioner;
use App\Support\ArmadaUpsert;
use App\Support\Feature;
use App\Support\ProductUnitStock;
use App\Support\SalesOrderApproval;
use App\Support\SalesOrderCancellation;
use App\Support\ShipmentApproval;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Modul Shipment untuk sistem eksternal (API Contract v1 — lihat "private docs/Open API/
 * API_Integration_Specification_PMO_IPM_v1.md": /shipments/scheduled, /shipments/shipped,
 * /shipments/{ref}/change-status, /shipments/{ref}/cancel, GET /shipments/{ref_shipment_id}).
 * scheduled(), shipped(), show(), changeStatus(), dan cancel() dibangun di sini — modul Shipment
 * lengkap sesuai API Contract v1.
 *
 * Tabel yang dipakai TETAP sales_orders/sales_order_details — sama seperti menu admin
 * "Pengiriman" (lihat catatan migrasi retail_warehouse_id: "Menu UI = Pengiriman, tabel =
 * sales_orders"). Shipment yang dijadwalkan/dikirim lewat API ini langsung muncul di halaman
 * admin itu juga — bukan tabel terpisah.
 *
 * ipm_status pada respons SELALU lewat App\ExternalApi\Support\ShipmentStatusMap — bukan
 * sales_orders.status apa adanya, kosakatanya beda (lihat docblock kelas itu).
 */
class ShipmentController extends Controller
{
    use ChecksStockAvailability;

    /**
     * sales_orders.status "Pending" (badge admin Pengiriman) — sejak GitHub shipment-approval-flow
     * v2 (2026-09), SATU-SATUNYA status yang dihasilkan insert/update POST /shipments/shipped.
     * Menunggu approval 2 tahap (Staf QC & Gudang -> Kepala Operasional) di sisi admin — lihat
     * App\Support\ShipmentApproval — sebelum stok dipotong dan status maju ke Confirmed (2).
     */
    private const STATUS_PENDING = 1;

    /** sales_orders.status, lihat migrasi 2026_08_11_130000_* dan model SalesOrder. */
    private const STATUS_CONFIRMED = 2;

    /** sales_orders.status "Ditolak" — hasil reject di salah satu tahap approval (lihat STATUS_PENDING). */
    private const STATUS_REJECTED = 3;

    /**
     * sales_orders.status "Dijadwalkan" — LEGACY, tidak dihasilkan lagi oleh endpoint mana pun
     * (PUT /shipments/scheduled dinonaktifkan lewat menu Status API Eksternal, kodenya sengaja
     * dibiarkan apa adanya). Dipertahankan di sini karena data lama masih memakainya dan
     * ALLOWED_TRANSITIONS/ShipmentStatusMap masih merujuknya.
     */
    private const STATUS_SCHEDULED = 4;

    /**
     * sales_orders.status, lihat migrasi 2026_08_12_110000_*. Belum dihasilkan endpoint manapun
     * saat ini — ALLOWED_TRANSITIONS di bawah belum membuka transisi apa pun menuju "Belum
     * terkirim", dipertahankan untuk kalau pemilik produk membukanya nanti.
     */
    private const STATUS_NOT_DELIVERED = 5;

    /** sales_orders.status untuk ipm_status "Sudah Terkirim" — lihat ALLOWED_TRANSITIONS. */
    private const STATUS_DELIVERED = 6;

    /**
     * Transisi ipm_status yang diizinkan changeStatus() saat ini — DIKONFIRMASI pemilik produk
     * 2026-08-13: HANYA Dijadwalkan -> Sudah Terkirim, kombinasi lain (termasuk mundur, maupun
     * target "Berjalan"/"Belum terkirim") ditolak INVALID_STATUS_TRANSITION. Bentuknya
     * ipm_status_saat_ini => daftar ipm_status_tujuan yang boleh, supaya gampang ditambah kalau
     * pemilik produk membuka transisi lain nanti — bukan berarti sengaja disiapkan buat itu
     * sekarang, cuma bentuk yang paling gampang diperluas tanpa nulis ulang guard-nya.
     */
    private const ALLOWED_TRANSITIONS = [
        ShipmentStatusMap::IPM_SCHEDULED => [ShipmentStatusMap::IPM_DELIVERED],
    ];

    /**
     * PUT /api/external/v1/shipments/scheduled
     *
     * Upsert lewat ref_shipment_id SAJA (bukan lewat path, bodinya sendiri yang menyimpan
     * ref_shipment_id — sama seperti dulu):
     *   - ref_shipment_id BELUM ada -> membuat satu baris sales_orders baru berstatus
     *     "Dijadwalkan" (4) beserta detailnya, respons 201 — perilakunya sama seperti dulu.
     *   - ref_shipment_id SUDAH ada DAN statusnya MASIH "Dijadwalkan" (4) -> baris yang sama
     *     diperbarui (armada_code/scheduled_date/items seluruhnya ditimpa dengan yang dikirim
     *     permintaan ini, sama seperti /shipments/shipped mem-force timpa), respons 200. Baris
     *     detail lama yang tidak ada lagi di items[] baru dinonaktifkan (status = 0), sama
     *     pola replaceDetails() pada shipped().
     *   - ref_shipment_id SUDAH ada TAPI statusnya SUDAH MAJU (Confirmed/Sudah Terkirim/
     *     Dibatalkan, dsb — bukan "Dijadwalkan" lagi) -> DITOLAK SHIPMENT_NOT_UPDATABLE (409),
     *     TIDAK menimpa apa pun. Begitu shipment sudah diproses lewat /shipments/shipped atau
     *     change-status, riwayatnya tidak lagi bisa ditulis ulang lewat endpoint penjadwalan ini.
     *
     * Cek stok SAMA PERSIS dengan POST /stock/check (lewat Concerns\ChecksStockAvailability,
     * dipakai bersama di sini), dijalankan ulang setiap kali endpoint ini dipanggil (baik create
     * maupun update) — item yang dikirim pada permintaan update BUKAN digabung dengan item lama,
     * melainkan MENGGANTI seluruhnya, sama seperti replaceDetails() pada shipped(). Shipment
     * TETAP dijadwalkan/diperbarui, baik ada shortage atau tidak (dikonfirmasi pemilik produk:
     * penjadwalan tetap jalan, pemotongan stok sungguhan baru terjadi nanti di /shipments/shipped).
     *
     * Kalau ADA item yang shortage-nya > 0 DAN auto_create_shortage_doc: true, satu dokumen
     * App\Models\ShipmentShortageDocument BARU dibuat sebagai catatan untuk staf gudang/
     * pembelian (baik pada create maupun update — tidak menimpa/menggabung dokumen sebelumnya
     * kalau permintaan ini adalah update) — bukan syarat, tidak menghalangi shipment tetap
     * dijadwalkan.
     *
     * armada_code merujuk customers.customer_code — sama seperti universal id pada modul Data
     * Armada (lihat MasterArmadaController), BUKAN kolom baru. Diterjemahkan ke
     * sales_orders.so_customer (disimpan sebagai string customer_id, sama seperti alur admin
     * insertSalesOrder()).
     *
     * armada_code yang belum ada di Pegasus DI-UPSERT OTOMATIS (GitHub #187) lewat
     * App\Support\ArmadaUpsert — bukan ditolak VALIDATION_FAILED. Baris yang dibuat SENGAJA minim
     * (cuma customer_code, tanpa PIC/No Pol/telepon/saldo — payload shipment tidak membawa data
     * itu); kalau armada itu nanti disinkronkan sungguhan lewat Pusat Sinkronisasi atau
     * PUT /armada/{code}, baris yang sama diperbarui seperti biasa.
     *
     * Endpoint ini tidak menerima gudang_id — cek stok maupun sales_order_details.warehouse_id
     * selalu memakai gudang utama lewat ProductStock::resolveWarehouseId(null), sama seperti
     * default POST /stock/check ketika gudang_id tidak dikirim.
     *
     * Tidak ada informasi harga pada kontrak permintaan ini (murni penjadwalan logistik) —
     * sod_harga/sod_subtotal/so_total seluruhnya disimpan 0, bukan mengarang harga.
     *
     * items[].ref_nota_id (opsional, GitHub #180) disimpan apa adanya ke
     * sales_order_details.ref_nota_id — id nota (oms_order.id) PMO asal baris item ini, murni
     * untuk penelusuran/relasi di sisi IPM, tidak divalidasi maupun mempengaruhi logika apa pun
     * di sini.
     */
    public function scheduled(Request $request): JsonResponse
    {
        $this->normalizeArmadaLookupInput($request);
        $rules = array_merge([
            'ref_shipment_id' => ['required', 'string', 'max:100'],
            'scheduled_date' => ['required', 'date'],
            'armada_code' => ['required_without:id_armada', 'nullable', 'string', 'max:64'],
            // id armada PMO = customers.ref_armada_id. Kalau terisi, pencarian lewat ref ini.
            'id_armada' => ['nullable', 'regex:/^[0-9]{1,20}$/'],
            // Nomor Referensi di UI admin Pengiriman (= sales_orders.so_ref_number)
            'ref_number' => ['nullable', 'string', 'max:255'],
            'auto_create_shortage_doc' => ['nullable', 'boolean'],
        ], $this->stockItemValidationRules());
        // ref_product_id dicari dulu. Kalau tidak ketemu, SKU dipakai sebagai cadangan.
        $rules['items.*.sku'] = ['nullable', 'string'];
        $rules['items.*.ref_product_id'] = ['nullable', 'regex:/^[0-9]{1,20}$/'];
        $rules['items.*.product_name'] = ['nullable', 'string', 'max:250'];
        $data = $request->validate($rules);

        $so = SalesOrder::where('ref_shipment_id', $data['ref_shipment_id'])->first();

        if ($so !== null && (int) $so->status !== self::STATUS_SCHEDULED) {
            return $this->shipmentNotUpdatableError($data['ref_shipment_id'], (int) $so->status);
        }

        $warehouseId = ProductStock::resolveWarehouseId(null);
        // Cek semua baris dulu. Produk baru belum ditulis di sini.
        $check = $this->checkScheduledItems($warehouseId, $data['items']);

        $customer = ArmadaUpsert::resolveShipmentArmada($data['id_armada'] ?? null, $data['armada_code'] ?? null);
        $autoCreateShortageDoc = (bool) ($data['auto_create_shortage_doc'] ?? false);

        try {
            $result = DB::transaction(function () use ($so, $data, $check, $customer, $warehouseId, $autoCreateShortageDoc) {
                $check = $this->provisionScheduledItems($check);
                $productNames = Product::whereIn('product_id', array_values(array_unique(array_filter(
                    array_column($check['items'], 'product_id')
                ))))->pluck('product_name', 'product_id');

                return $this->saveScheduledSo($so, $data, $check, $customer, $warehouseId, $autoCreateShortageDoc, $productNames);
            });
        } catch (QueryException $e) {
            // Dua permintaan PUT dengan ref_shipment_id BARU yang sama, nyaris bersamaan:
            // keduanya sama-sama tidak menemukan baris di atas, lalu unique index menolak yang
            // kalah cepat. Perlakukan sebagai upsert terhadap baris yang barusan dibuat request
            // lain, sama seperti race yang sudah ditangani shipped()/MasterStaffController dkk.
            $raced = SalesOrder::where('ref_shipment_id', $data['ref_shipment_id'])->first();
            if ($raced === null) {
                throw $e;
            }

            if ((int) $raced->status !== self::STATUS_SCHEDULED) {
                return $this->shipmentNotUpdatableError($data['ref_shipment_id'], (int) $raced->status);
            }

            $result = DB::transaction(function () use ($raced, $data, $check, $customer, $warehouseId, $autoCreateShortageDoc) {
                $check = $this->provisionScheduledItems($check);
                $productNames = Product::whereIn('product_id', array_values(array_unique(array_filter(
                    array_column($check['items'], 'product_id')
                ))))->pluck('product_name', 'product_id');

                return $this->saveScheduledSo($raced, $data, $check, $customer, $warehouseId, $autoCreateShortageDoc, $productNames);
            });
        }

        $ipm = $this->ipmStatusFields($result['so']);

        return ApiResponse::success(array_merge([
            'shipment_internal_id' => (int) $result['so']->so_id,
            'ref_shipment_id' => (string) $data['ref_shipment_id'],
            'ref_number' => $result['so']->so_ref_number,
        ], $ipm, [
            'shortage_doc_created' => $result['shortage_doc_number'] !== null,
            'shortage_doc_number' => $result['shortage_doc_number'],
        ]), [], $result['http_status']);
    }

    /**
     * Simpan (buat atau perbarui) baris sales_orders untuk scheduled() — $so null berarti create,
     * $so terisi berarti update baris yang sudah dipastikan pemanggil masih berstatus
     * "Dijadwalkan". Detail selalu diganti seluruhnya (bukan digabung) lewat pola yang sama
     * dengan ShipmentController::replaceDetails() pada shipped().
     *
     * @param  \Illuminate\Support\Collection<int, string>  $productNames
     * @return array{so: SalesOrder, shortage_doc_number: ?string, http_status: int}
     */
    private function saveScheduledSo(?SalesOrder $so, array $data, array $check, Customer $customer, int $warehouseId, bool $autoCreateShortageDoc, $productNames): array
    {
        $isCreate = $so === null;

        $refNumber = $this->normalizeRefNumber($data);

        if ($isCreate) {
            $so = (new SalesOrder())->insertSalesOrder([
                'so_customer' => (string) $customer->customer_id,
                'so_date' => $data['scheduled_date'],
                'so_total' => 0,
                'so_img' => json_encode([]),
            ]);
            $so->ref_shipment_id = $data['ref_shipment_id'];
            $so->so_ref_number = $refNumber;
            $so->status = self::STATUS_SCHEDULED;
            $so->save();
        } else {
            $so->so_customer = (string) $customer->customer_id;
            $so->so_date = $data['scheduled_date'];
            $so->so_ref_number = $refNumber;
            $so->save();
        }

        $provisionalSkus = [];
        $inactiveSkus = [];
        foreach ($check['items'] as $item) {
            if (! empty($item['provisional'])) {
                $provisionalSkus[] = (string) $item['sku'];
            }
            if (! empty($item['inactive'])) {
                $inactiveSkus[] = (string) $item['sku'];
            }
        }
        if ($provisionalSkus !== [] || $inactiveSkus !== []) {
            $notes = $so->notes;
            if ($provisionalSkus !== []) {
                $notes = MissingProductProvisioner::markText($notes, $provisionalSkus);
            }
            if ($inactiveSkus !== []) {
                $notes = MissingProductProvisioner::inactiveMarkText($notes, $inactiveSkus);
            }
            $so->notes = $notes;
            $so->save();
        }

        $keptIds = [];
        foreach ($check['items'] as $item) {
            $lineName = $productNames->get($item['product_id']) ?? '-';
            if (! empty($item['provisional'])) {
                $lineName = MissingProductProvisioner::markedName((string) $lineName);
            }
            if (! empty($item['inactive'])) {
                $lineName = MissingProductProvisioner::inactiveMarkedName((string) $lineName);
            }
            $keptIds[] = (new SalesOrderDetail())->insertSalesOrderDetail([
                'so_id' => $so->so_id,
                'product_variant_id' => $item['product_variant_id'],
                'product_name' => $lineName,
                'product_variant_name' => $item['product_variant_name'] ?? '',
                'product_variant_sku' => $item['sku'],
                'unit_id' => $item['internal_unit_id'],
                'warehouse_id' => $warehouseId,
                'ref_nota_id' => $item['ref_nota_id'],
                'product_variant_price' => 0,
                'so_qty' => $item['requested'],
                'so_subtotal' => 0,
            ]);
        }

        if (! $isCreate) {
            SalesOrderDetail::where('so_id', $so->so_id)->whereNotIn('sod_id', $keptIds)->update(['status' => 0]);
        }

        $shortageDocNumber = null;
        if ($autoCreateShortageDoc && $check['has_shortage']) {
            $shortageItems = array_values(array_map(
                static fn (array $item) => [
                    'sku' => $item['sku'],
                    'unit_id' => $item['unit_id'],
                    'requested' => $item['requested'],
                    'available' => $item['available'],
                    'shortage' => $item['shortage'],
                ],
                array_filter($check['items'], static fn (array $item) => $item['shortage'] > 0),
            ));

            $doc = ShipmentShortageDocument::createForShortage(
                $so->so_id,
                $data['ref_shipment_id'],
                $shortageItems,
                null,
            );
            $shortageDocNumber = $doc->doc_number;
            // Hanya langkah Dijadwalkan. shipped() memajukan status, tidak membuat PP lagi.
            if (Feature::on('production_planning') && class_exists(ProductionPlanning::class)) {
                ProductionPlanning::createDraftFromShortage($doc);
            }
        }

        return ['so' => $so, 'shortage_doc_number' => $shortageDocNumber, 'http_status' => $isCreate ? 201 : 200];
    }

    /**
     * POST /api/external/v1/shipments/shipped
     *
     * Sejak flow "shipment-approval-flow v2" (2026-09), endpoint ini SATU-SATUNYA pintu masuk
     * shipment dari PMO — PUT /shipments/scheduled dinonaktifkan lewat menu Status API Eksternal.
     * PMO memanggil endpoint ini saat shipment yang tadinya "Dijadwalkan" berubah jadi "Berjalan".
     *
     * body.status WAJIB "onprocess" (kosakata status PMO untuk "Berjalan"), baik insert maupun
     * update — nilai lain ditolak INVALID_STATUS (422). Ini murni penanda dari kontrak, TIDAK
     * menentukan status hasil di Pegasus: hasilnya selalu "Pending" (lihat di bawah).
     *
     * Upsert lewat ref_shipment_id, TIDAK LAGI idempoten/langsung memotong stok seperti
     * sebelumnya:
     *   - ref_shipment_id BELUM ada -> buat baris sales_orders + sales_order_details baru,
     *     status SELALU "Pending" (terlepas dari shortage stok) — menunggu approval 2 tahap
     *     admin (Staf QC & Gudang lalu Kepala Operasional) sebelum stok benar-benar dipotong.
     *   - ref_shipment_id SUDAH ada dan status "Dijadwalkan" (4, hasil PUT /shipments/scheduled)
     *     -> baris yang SAMA dipromote ke "Pending" (1). Di mata PMO = Berjalan (ipm_status 2).
     *     Wajib kirim status="onprocess" + ref_shipment_id yang SAMA + items/armada/shipment_date.
     *   - ref_shipment_id SUDAH ada, status "Pending" DAN belum ada satu pun approval/reject
     *     tercatat -> baris yang sama diperbarui (bukan bikin baru), status TETAP "Pending".
     *     Beda antara data tersimpan vs permintaan ditangani lewat detail_handler:
     *       - "force" (bawaan): timpa (armada_code/shipment_date/notes/photos/items).
     *       - "validate": TOLAK dengan galat informatif shipment_detail_mismatch, tidak ada yang
     *         berubah.
     *   - ref_shipment_id SUDAH ada TAPI sudah pernah di-approve/ditolak / status sudah maju
     *     (bukan Dijadwalkan/Pending-tanpa-approval) -> DITOLAK SHIPMENT_NOT_UPDATABLE (409).
     *
     * Potong stok TIDAK LAGI terjadi di endpoint ini — itu sekarang murni tanggung jawab
     * approval tahap kedua (Kepala Operasional) di sisi admin Pengiriman.
     *
     * Cek stok kekurangan tetap dijalankan (sama seperti PUT /shipments/scheduled dulu, lewat
     * Concerns\ChecksStockAvailability) untuk auto_create_shortage_doc (opsional) — murni catatan
     * untuk staf gudang/pembelian, TIDAK menghalangi shipment tetap tersimpan Pending walau ada
     * kekurangan; stok sungguhan baru dicek ulang (dan wajib cukup) saat approval tahap kedua.
     *
     * variant_sku (BUKAN "sku" seperti /stock/check) di-resolve ke product_variant_id lewat
     * Concerns\ChecksStockAvailability::resolveVariantsAndUnits() — resolusinya sama, cuma nama
     * field bodinya beda di endpoint ini. items[].product_name/variant_name TIDAK di-lookup dari
     * database — dipakai apa adanya dari body permintaan untuk sales_order_details.sod_nama/
     * sod_variant, sama seperti field yang sudah diterima SalesOrderDetail::insertSalesOrderDetail()
     * dari form admin.
     *
     * photos menerima file sungguhan lewat multipart/form-data (photos[] sebagai upload) ATAU
     * data URI base64 lewat JSON murni — lihat App\ExternalApi\Support\ShipmentPhotoStore.
     * Disimpan ke sales_orders.so_img (kolom yang sama dipakai halaman admin), folder
     * public/issue/ (sama persis dengan CustomerController::insertSalesOrder()).
     */
    public function shipped(Request $request): JsonResponse
    {
        $data = $this->validateShippedPayload($request);

        // Kosakata status PMO (p_status): onschedule/onprocess/pending/success — endpoint ini
        // HANYA menerima "onprocess" ("Berjalan"), baik insert maupun update. Ini murni penanda
        // dari kontrak, TIDAK menentukan status hasil di Pegasus (selalu "Pending", lihat
        // docblock method ini) — nilai lain ditolak supaya kesalahan pengiriman dari PMO
        // (mis. masih mengirim status lama) kelihatan jelas, bukan diam-diam diterima.
        if ($data['status'] !== 'onprocess') {
            return ApiResponse::error(
                ErrorCatalog::INVALID_STATUS,
                'Field status harus "onprocess". Nilai lain tidak diterima endpoint ini.',
                422,
            );
        }

        $detailHandler = $data['detail_handler'] ?? 'force';

        // Cek semua baris dulu. Produk baru belum ditulis di sini.
        $resolvedItems = [];
        foreach ($data['items'] as $index => $item) {
            $found = $this->resolveShipmentProduct($item, 'variant_sku', (int) $index, false);
            $resolvedItems[] = [
                'variant_sku' => $found['variant'] !== null
                    ? (string) $found['variant']->product_variant_sku
                    : (string) ($item['variant_sku'] ?? ''),
                'unit_id' => (int) $item['unit_id'],
                'internal_unit_id' => (int) $found['unit']->unit_id,
                'qty' => (int) $item['qty'],
                'product_variant_id' => $found['variant'] !== null ? (int) $found['variant']->product_variant_id : 0,
                'product_name' => $this->markedShipmentName((string) $item['product_name'], $found),
                'variant_name' => $this->markedShipmentName((string) ($item['variant_name'] ?? $item['product_name']), $found, 100),
                'ref_nota_id' => isset($item['ref_nota_id']) ? (int) $item['ref_nota_id'] : null,
                'provisional' => ! empty($found['provisional']),
                'inactive' => ! empty($found['inactive']),
                'pending_sku' => $found['variant'] === null ? trim((string) ($item['variant_sku'] ?? '')) : '',
                'pending_ref' => $found['variant'] === null ? trim((string) ($item['ref_product_id'] ?? '')) : '',
                'pending_name' => $found['variant'] === null ? trim((string) ($item['product_name'] ?? '')) : '',
            ];
        }

        $customer = ArmadaUpsert::resolveShipmentArmada($data['id_armada'] ?? null, $data['armada_code'] ?? null);
        $photos = new ShipmentPhotoStore();
        $httpStatus = 200;

        $so = SalesOrder::where('ref_shipment_id', $data['ref_shipment_id'])->first();
        if ($so !== null && ! $this->isShippedUpdatable($so)) {
            $photos->cleanup();

            return $this->shippedNotUpdatableError($so);
        }

        $warehouseId = ProductStock::resolveWarehouseId(null);
        $shortageCheck = $this->computeShippedShortage($warehouseId, $resolvedItems);
        $autoCreateShortageDoc = (bool) ($data['auto_create_shortage_doc'] ?? false);

        try {
            if ($so === null) {
                $so = DB::transaction(function () use ($data, $customer, $resolvedItems, $photos) {
                    return $this->createShippedSo($data, $customer, $this->provisionResolvedItems($resolvedItems), $photos);
                });
                $httpStatus = 201;
            } else {
                $mismatch = $this->diffAgainstExisting($so, $data, $customer, $resolvedItems);
                // Dijadwalkan (4) selalu di-promote ke Pending walau items/armada sama.
                $mustWrite = $mismatch !== [] || (int) $so->status === self::STATUS_SCHEDULED;
                if ($mustWrite) {
                    if ($mismatch !== [] && $detailHandler === 'validate') {
                        $photos->cleanup();

                        return $this->mismatchError($mismatch);
                    }

                    $so = DB::transaction(function () use ($so, $data, $customer, $resolvedItems, $photos) {
                        return $this->upsertShippedSo($so, $data, $customer, $this->provisionResolvedItems($resolvedItems), $photos);
                    });
                }
            }
        } catch (\InvalidArgumentException $e) {
            $photos->cleanup();

            throw ValidationException::withMessages(['photos' => [$e->getMessage()]]);
        } catch (QueryException $e) {
            $photos->cleanup();

            // Dua permintaan dengan ref_shipment_id baru yang sama, nyaris bersamaan.
            $raced = SalesOrder::where('ref_shipment_id', $data['ref_shipment_id'])->first();
            if ($raced !== null) {
                if (! $this->isShippedUpdatable($raced)) {
                    return $this->shippedNotUpdatableError($raced);
                }

                $mismatch = $this->diffAgainstExisting($raced, $data, $customer, $resolvedItems);
                $mustWrite = $mismatch !== [] || (int) $raced->status === self::STATUS_SCHEDULED;
                if ($mismatch !== [] && $detailHandler === 'validate') {
                    return $this->mismatchError($mismatch);
                }
                $so = $mustWrite
                    ? DB::transaction(function () use ($raced, $data, $customer, $resolvedItems, $photos) {
                        return $this->upsertShippedSo($raced, $data, $customer, $this->provisionResolvedItems($resolvedItems), $photos);
                    })
                    : $raced;
            } else {
                throw $e;
            }
        } catch (\Throwable $e) {
            $photos->cleanup();

            throw $e;
        }

        $shortageDocNumber = null;
        if ($autoCreateShortageDoc && $shortageCheck['has_shortage']) {
            $shortageItems = array_values(array_filter(
                $shortageCheck['items'],
                static fn (array $item) => $item['shortage'] > 0,
            ));

            $doc = ShipmentShortageDocument::createForShortage(
                $so->so_id,
                $data['ref_shipment_id'],
                $shortageItems,
                null,
            );
            $shortageDocNumber = $doc->doc_number;
        }

        return $this->presentShipped($so->fresh(), [
            'shortage_doc_created' => $shortageDocNumber !== null,
            'shortage_doc_number' => $shortageDocNumber,
        ], $httpStatus);
    }

    /**
     * Boleh diupdate lewat POST /shipments/shipped:
     *   - status "Dijadwalkan" (4), ATAU
     *   - status "Pending" (1) DAN belum ada approval/reject.
     * Setelah ACC/tolak / status maju → ditolak.
     */
    private function isShippedUpdatable(SalesOrder $so): bool
    {
        // App\Support\ShipmentApproval::isEditableFromExternalSource() — dipakai bersama dengan
        // Sinkronisasi Pengiriman (SyncShipmentsStep), aturannya harus sama persis di kedua channel.
        return ShipmentApproval::isEditableFromExternalSource($so);
    }

    private function shippedNotUpdatableError(SalesOrder $so): JsonResponse
    {
        $status = (int) $so->status;
        if ($status === self::STATUS_PENDING && ShipmentApproval::isRejected($so)) {
            $stageLabel = 'Ditolak';
        } elseif ($status === self::STATUS_PENDING && ShipmentApproval::isOpsApproved($so)) {
            $stageLabel = 'Pending (sudah disetujui Kepala Operasional)';
        } elseif ($status === self::STATUS_PENDING && ShipmentApproval::isQcApproved($so)) {
            $stageLabel = 'Pending (sudah disetujui Staf QC & Gudang)';
        } else {
            $ipm = ShipmentStatusMap::fromInternal($status);
            $stageLabel = $ipm !== null ? ShipmentStatusMap::label($ipm) : 'Tidak diketahui';
        }

        return ApiResponse::error(
            ErrorCatalog::SHIPMENT_NOT_UPDATABLE,
            'Pengiriman dengan referensi '.$so->ref_shipment_id.' sudah berstatus "'.$stageLabel.'" di sisi IPM '
                .'dan tidak bisa diperbarui lagi lewat endpoint ini — hanya bisa selama masih "Dijadwalkan" '
                .'atau "Pending" tanpa approval/penolakan dari admin.',
            409,
        );
    }

    /**
     * Shortage untuk items[] bentuk shipped() (variant_sku/qty/unit_id sudah di-resolve ke
     * product_variant_id/internal_unit_id) — TIDAK bisa lewat
     * Concerns\ChecksStockAvailability::checkStockAvailability() apa adanya (itu menerima bentuk
     * items[] milik scheduled()/stock/check, field "sku" bukan "variant_sku"), tapi perhitungan
     * ketersediaannya sama persis.
     *
     * @param  array<int, array<string, mixed>>  $resolvedItems
     * @return array{has_shortage: bool, items: array<int, array{sku:string, unit_id:int, requested:int, available:int, shortage:int}>}
     */
    private function computeShippedShortage(int $warehouseId, array $resolvedItems): array
    {
        $hasShortage = false;
        $items = array_map(function (array $item) use ($warehouseId, &$hasShortage) {
            $requested = (int) $item['qty'];
            $available = (int) round(ProductUnitStock::totalAvailable(
                $warehouseId,
                $item['product_variant_id'],
                $item['internal_unit_id'],
            ));
            $shortage = max(0, $requested - $available);
            if ($shortage > 0) {
                $hasShortage = true;
            }

            return [
                'sku' => $item['variant_sku'],
                'unit_id' => $item['unit_id'],
                'requested' => $requested,
                'available' => $available,
                'shortage' => $shortage,
            ];
        }, $resolvedItems);

        return ['has_shortage' => $hasShortage, 'items' => $items];
    }

    /**
     * GET /api/external/v1/shipments/{ref_shipment_id}
     *
     * Detail satu shipment (baik yang baru dijadwalkan lewat /shipments/scheduled maupun yang
     * sudah dikonfirmasi lewat /shipments/shipped) — ref_shipment_id yang sama sekali tidak
     * pernah dipakai dijawab SHIPMENT_NOT_FOUND (404). Bukan cuma status Confirmed — baris
     * apa pun yang benar-benar ada (berapa pun status internalnya) tetap ditemukan; existensi
     * baris dan status "aktif" adalah dua hal berbeda di sini.
     *
     * armada_code, variant_sku, unit_id (ref_unit_id), product_name, variant_name dikembalikan
     * apa adanya dari yang tersimpan — bentuknya SAMA PERSIS dengan yang diterima
     * POST /shipments/shipped (bukan format /shipments/scheduled).
     *
     * ?show_unit=true menambahkan field "unit": {id, unit_name, unit_short_name} hasil resolusi
     * items[].unit_id (ref_unit_id) di tiap item — satu objek per item (bukan daftar), karena
     * satu item memang cuma punya satu satuan. Satuan diambil sekali per permintaan (dikelompokkan
     * lewat whereIn), bukan sekali per item.
     */
    public function show(Request $request, string $refShipmentId): JsonResponse
    {
        $so = SalesOrder::where('ref_shipment_id', $refShipmentId)->first();

        if ($so === null) {
            return ApiResponse::error(
                ErrorCatalog::SHIPMENT_NOT_FOUND,
                ErrorCatalog::message(ErrorCatalog::SHIPMENT_NOT_FOUND, ['ref_shipment_id' => $refShipmentId]),
                404,
            );
        }

        $showUnit = $request->boolean('show_unit');
        $customer = Customer::find((int) $so->so_customer);

        $details = SalesOrderDetail::where('so_id', $so->so_id)->where('status', 1)
            ->orderBy('sod_id', 'asc')->get();

        $unitIds = $details->pluck('unit_id')->filter()->unique()->values()->all();
        $unitsByInternalId = $unitIds !== []
            ? Unit::whereIn('unit_id', $unitIds)->get(['unit_id', 'ref_unit_id', 'unit_name', 'unit_short_name'])->keyBy('unit_id')
            : collect();

        $photoNames = json_decode($so->so_img ?? '[]', true) ?: [];

        return ApiResponse::success(array_merge([
            'shipment_internal_id' => (int) $so->so_id,
            'ref_shipment_id' => (string) $so->ref_shipment_id,
            'ref_number' => $so->so_ref_number,
        ], $this->ipmStatusFields($so), [
            'shipment_date' => (string) $so->so_date,
            'armada_code' => $customer->customer_code ?? null,
            'notes' => $so->notes,
            'photos' => array_map(static fn ($name) => ShipmentPhotoStore::url($name), $photoNames),
            'created_at' => optional($so->created_at)->toIso8601String(),
            'items' => $details->map(function (SalesOrderDetail $detail) use ($unitsByInternalId, $showUnit) {
                $unit = $unitsByInternalId->get((int) $detail->unit_id);

                $item = [
                    'variant_sku' => (string) $detail->sod_sku,
                    'qty' => (int) $detail->sod_qty,
                    'unit_id' => $unit?->ref_unit_id !== null ? (int) $unit->ref_unit_id : null,
                    'product_name' => (string) $detail->sod_nama,
                    'variant_name' => (string) ($detail->sod_variant ?? ''),
                    'ref_nota_id' => $detail->ref_nota_id !== null ? (int) $detail->ref_nota_id : null,
                ];

                if ($showUnit) {
                    $item['unit'] = $unit !== null ? [
                        'id' => (int) $unit->unit_id,
                        'unit_name' => (string) $unit->unit_name,
                        'unit_short_name' => (string) $unit->unit_short_name,
                    ] : null;
                }

                return $item;
            })->values()->all(),
        ]));
    }

    /**
     * PATCH /api/external/v1/shipments/{ref_shipment_id}/change-status
     *
     * body.status adalah LABEL (bukan angka), salah satu dari 4 label yang disepakati kontrak
     * (App\ExternalApi\Support\ShipmentStatusMap::validLabels()): "Dijadwalkan", "Berjalan",
     * "Belum terkirim", "Sudah terkirim". Label yang bukan salah satu dari situ dijawab galat
     * INVALID_STATUS (422) berisi daftar label yang sah.
     *
     * HANYA SATU transisi yang diizinkan saat ini (DIKONFIRMASI pemilik produk 2026-08-13, lihat
     * ALLOWED_TRANSITIONS di atas): Dijadwalkan -> Sudah Terkirim. Kombinasi status-saat-ini/
     * label-tujuan lain (termasuk target "Berjalan"/"Belum terkirim", atau mundur dari status
     * mana pun) ditolak INVALID_STATUS_TRANSITION (409) — beda dari INVALID_STATUS: labelnya
     * SAH secara kontrak, cuma transisinya yang belum dibuka untuk status baris saat ini.
     *
     * Transisi Dijadwalkan -> Sudah Terkirim ini MEMOTONG STOK sungguhan — memakai ulang
     * App\Support\SalesOrderApproval::confirm() PERSIS seperti POST /shipments/shipped, cuma
     * target status akhirnya beda (6 "Sudah Terkirim (API)", bukan 2 "Confirmed/Berjalan").
     * Kalau stok tidak cukup, permintaan gagal INSUFFICIENT_STOCK (409) dan baris TETAP di
     * "Dijadwalkan" — sama seperti kegagalan konfirmasi di /shipments/shipped.
     */
    public function changeStatus(Request $request, string $refShipmentId): JsonResponse
    {
        $so = SalesOrder::where('ref_shipment_id', $refShipmentId)->first();

        if ($so === null) {
            return ApiResponse::error(
                ErrorCatalog::SHIPMENT_NOT_FOUND,
                ErrorCatalog::message(ErrorCatalog::SHIPMENT_NOT_FOUND, ['ref_shipment_id' => $refShipmentId]),
                404,
            );
        }

        $data = $request->validate([
            'status' => ['required', 'string'],
        ]);

        $targetIpm = ShipmentStatusMap::ipmForLabel($data['status']);
        if ($targetIpm === null) {
            return ApiResponse::error(
                ErrorCatalog::INVALID_STATUS,
                ErrorCatalog::message(ErrorCatalog::INVALID_STATUS, [
                    'valid_statuses' => implode(', ', ShipmentStatusMap::validLabels()),
                ]),
                422,
            );
        }

        $currentIpm = ShipmentStatusMap::fromInternal((int) $so->status);
        $allowedTargets = self::ALLOWED_TRANSITIONS[$currentIpm] ?? [];
        if (! in_array($targetIpm, $allowedTargets, true)) {
            return $this->invalidTransitionError($currentIpm, $targetIpm);
        }

        // Satu-satunya transisi yang bisa lolos guard di atas saat ini: Dijadwalkan -> Sudah
        // Terkirim — memotong stok sungguhan lewat proses yang sama dengan /shipments/shipped.
        $result = SalesOrderApproval::confirm($so, null, self::STATUS_DELIVERED);
        if (! ($result['ok'] ?? false)) {
            return ApiResponse::error(
                ErrorCatalog::INSUFFICIENT_STOCK,
                $result['message'] ?? 'Stok tidak mencukupi.',
                409,
                [
                    'products' => $result['products'] ?? [],
                    'recommendations' => $result['recommendations'] ?? [],
                ],
            );
        }

        $label = ShipmentStatusMap::label($targetIpm);

        return ApiResponse::success([
            'ref_shipment_id' => (string) $so->ref_shipment_id,
            'status' => $label,
            'message' => 'Status Pengiriman dengan referensi '.$so->ref_shipment_id.' menjadi '.$label,
        ]);
    }

    private function invalidTransitionError(?int $currentIpm, int $targetIpm): JsonResponse
    {
        $allowedDescriptions = [];
        foreach (self::ALLOWED_TRANSITIONS as $fromIpm => $toIpmList) {
            foreach ($toIpmList as $toIpm) {
                $allowedDescriptions[] = ShipmentStatusMap::label($fromIpm).' -> '.ShipmentStatusMap::label($toIpm);
            }
        }

        return ApiResponse::error(
            ErrorCatalog::INVALID_STATUS_TRANSITION,
            ErrorCatalog::message(ErrorCatalog::INVALID_STATUS_TRANSITION, [
                'current_status' => $currentIpm !== null ? ShipmentStatusMap::label($currentIpm) : 'Tidak diketahui',
                'target_status' => ShipmentStatusMap::label($targetIpm),
                'allowed_transitions' => implode(', ', $allowedDescriptions),
            ]),
            409,
        );
    }

    /**
     * PUT /api/external/v1/shipments/{ref_shipment_id}/cancel
     *
     * Batalkan (pembatalan) satu shipment — SELALU menjalankan proses pembatalan yang sama
     * seperti alur normal, bukan sekadar menulis status seperti changeStatus(): kalau stok
     * shipment ini sebelumnya sudah dipotong (ipm_status "Berjalan" lewat /shipments/shipped,
     * ATAU "Sudah Terkirim" lewat transisi change-status Dijadwalkan -> Sudah Terkirim yang MEMANG
     * memotong stok — DIKONFIRMASI pemilik produk 2026-08-13), stoknya DIKEMBALIKAN lebih dulu.
     * Dari "Dijadwalkan" (stok belum pernah dipotong), cancel cuma mengubah status. Lihat
     * App\Support\SalesOrderCancellation::cancel() (BARU, diekstrak jadi reusable karena TIDAK
     * ADA alur admin yang setara untuk dicontek: CustomerController::declineSO()/
     * deleteSalesOrder() cuma berlaku sebelum Confirmed, jadi tidak pernah perlu mengembalikan
     * stok).
     *
     * IDEMPOTEN: shipment yang statusnya SUDAH Dibatalkan dijawab sukses apa adanya, TIDAK
     * mengembalikan stok lagi (mencegah stok gudang tergelembung kalau permintaan yang sama
     * dikirim ulang) — meta.already_cancelled menandainya.
     *
     * ipm_status -1 "Dibatalkan" HANYA bisa dihasilkan lewat endpoint ini — beda dengan
     * changeStatus() yang cuma menerima 4 label lain (Dijadwalkan/Berjalan/Belum terkirim/Sudah
     * terkirim), "Dibatalkan" sengaja TIDAK ada di ShipmentStatusMap::validLabels().
     */
    public function cancel(Request $request, string $refShipmentId): JsonResponse
    {
        $so = SalesOrder::where('ref_shipment_id', $refShipmentId)->first();

        if ($so === null) {
            return ApiResponse::error(
                ErrorCatalog::SHIPMENT_NOT_FOUND,
                ErrorCatalog::message(ErrorCatalog::SHIPMENT_NOT_FOUND, ['ref_shipment_id' => $refShipmentId]),
                404,
            );
        }

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $result = SalesOrderCancellation::cancel($so, $data['reason'] ?? null);

        if (! ($result['ok'] ?? false)) {
            return ApiResponse::error(
                ErrorCatalog::SERVER_ERROR,
                $result['message'] ?? 'Gagal membatalkan shipment.',
                500,
            );
        }

        $message = ($result['stock_restored'] ?? false)
            ? 'Dokumen berhasil dibatalkan dan stok telah dikembalikan.'
            : 'Dokumen berhasil dibatalkan.';

        return ApiResponse::success(array_merge([
            'ref_shipment_id' => (string) $so->ref_shipment_id,
            'shipment_internal_id' => (int) $so->so_id,
        ], $this->ipmStatusFields($so->fresh()), [
            'message' => $message,
        ]), ['already_cancelled' => $result['already_cancelled'] ?? false]);
    }

    /* ------------------------------------------------------------------ */
    /* shipped() — validasi & penyimpanan                                 */
    /* ------------------------------------------------------------------ */

    /**
     * @return array<string, mixed>
     */
    private function validateShippedPayload(Request $request): array
    {
        // photos[] bisa berupa berkas sungguhan (multipart/form-data) atau data URI base64
        // (JSON murni) — lihat docblock ShipmentPhotoStore. Aturan validasinya beda per bentuk,
        // jadi ditentukan dulu sebelum validate() dipanggil.
        $photoRules = $request->hasFile('photos')
            ? ['file', 'mimes:png,jpg,jpeg', 'max:5120']
            : ['string'];

        $this->normalizeArmadaLookupInput($request);

        return $request->validate([
            'ref_shipment_id' => ['required', 'string', 'max:100'],
            'shipment_date' => ['required', 'date'],
            'armada_code' => ['required_without:id_armada', 'nullable', 'string', 'max:64'],
            'id_armada' => ['nullable', 'regex:/^[0-9]{1,20}$/'],
            'status' => ['required', 'string'],
            'notes' => ['nullable', 'string', 'max:2000'],
            // Nomor Referensi di UI admin Pengiriman (= sales_orders.so_ref_number)
            'ref_number' => ['nullable', 'string', 'max:255'],
            'detail_handler' => ['nullable', 'string', Rule::in(['force', 'validate'])],
            'auto_create_shortage_doc' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_sku' => ['nullable', 'string'],
            'items.*.ref_product_id' => ['nullable', 'regex:/^[0-9]{1,20}$/'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
            'items.*.unit_id' => [
                'required', 'integer',
                Rule::exists('units', 'ref_unit_id')->where('status', 1),
            ],
            'items.*.product_name' => ['required', 'string', 'max:250'],
            'items.*.variant_name' => ['nullable', 'string', 'max:250'],
            'items.*.ref_nota_id' => ['nullable', 'integer'],
            'photos' => ['nullable', 'array'],
            'photos.*' => $photoRules,
        ]);
    }

    private function createShippedSo(array $data, Customer $customer, array $resolvedItems, ShipmentPhotoStore $photos): SalesOrder
    {
        $photoNames = ! empty($data['photos']) ? $photos->store($data['photos']) : [];

        $so = (new SalesOrder())->insertSalesOrder([
            'so_customer' => (string) $customer->customer_id,
            'so_date' => $data['shipment_date'],
            'so_total' => 0,
            'so_img' => json_encode($photoNames),
        ]);
        $so->ref_shipment_id = $data['ref_shipment_id'];
        $so->notes = $this->notesWithProvision($data['notes'] ?? null, $resolvedItems);
        $so->so_ref_number = $this->normalizeRefNumber($data);
        $so->status = self::STATUS_PENDING;
        $so->save();

        $this->replaceDetails($so, $resolvedItems);

        return $so;
    }

    private function upsertShippedSo(SalesOrder $so, array $data, Customer $customer, array $resolvedItems, ShipmentPhotoStore $photos): SalesOrder
    {
        if (array_key_exists('photos', $data) && $data['photos'] !== null) {
            $so->so_img = json_encode($photos->store($data['photos']));
        }

        $so->so_customer = (string) $customer->customer_id;
        $so->so_date = $data['shipment_date'];
        $so->notes = $this->notesWithProvision($data['notes'] ?? null, $resolvedItems);
        $so->so_ref_number = $this->normalizeRefNumber($data);
        // Promote Dijadwalkan (4) → Pending (1); Pending tetap Pending.
        $so->status = self::STATUS_PENDING;
        $so->save();

        $this->replaceDetails($so, $resolvedItems);

        return $so->fresh();
    }

    /**
     * Ganti seluruh sales_order_details milik $so dengan $resolvedItems — baris lama yang tidak
     * ada lagi di daftar baru dinonaktifkan (status = 0), sama persis pola
     * CustomerController::updateSalesOrder(). warehouse_id selalu gudang utama, sama seperti
     * scheduled().
     *
     * @param  array<int, array<string, mixed>>  $resolvedItems
     */
    private function replaceDetails(SalesOrder $so, array $resolvedItems): void
    {
        $warehouseId = ProductStock::resolveWarehouseId(null);
        $keptIds = [];

        foreach ($resolvedItems as $item) {
            $keptIds[] = (new SalesOrderDetail())->insertSalesOrderDetail([
                'so_id' => $so->so_id,
                'product_variant_id' => $item['product_variant_id'],
                'product_name' => $item['product_name'],
                'product_variant_name' => $item['variant_name'],
                'product_variant_sku' => $item['variant_sku'],
                'unit_id' => $item['internal_unit_id'],
                'warehouse_id' => $warehouseId,
                'ref_nota_id' => $item['ref_nota_id'],
                'product_variant_price' => 0,
                'so_qty' => $item['qty'],
                'so_subtotal' => 0,
            ]);
        }

        SalesOrderDetail::where('so_id', $so->so_id)->whereNotIn('sod_id', $keptIds)->update(['status' => 0]);
    }

    /**
     * Bandingkan data tersimpan vs permintaan ini — dipanggil hanya saat SO sudah ada dan BELUM
     * Confirmed (lihat shipped()). Hanya field substantif yang dibandingkan (armada_code/
     * shipment_date/notes/items — identitas + qty + unit_id + ref_nota_id); product_name/variant_name (label
     * dekoratif) TIDAK dibandingkan, supaya perbedaan penulisan nama produk saja tidak memicu
     * shipment_detail_mismatch. photos juga tidak dibandingkan (tidak ada cara membandingkan
     * berkas baru vs nama berkas tersimpan secara berarti) — force selalu menimpanya kalau
     * dikirim, validate mengabaikannya sama sekali.
     *
     * @param  array<int, array<string, mixed>>  $resolvedItems
     * @return array<int, string> nama field yang berbeda, kosong kalau sama persis
     */
    private function diffAgainstExisting(SalesOrder $so, array $data, Customer $customer, array $resolvedItems): array
    {
        $diffs = [];

        if ((string) $so->so_customer !== (string) $customer->customer_id) {
            $diffs[] = 'armada_code';
        }
        if ((string) $so->so_date !== (string) $data['shipment_date']) {
            $diffs[] = 'shipment_date';
        }
        if ((string) ($so->notes ?? '') !== (string) ($data['notes'] ?? '')) {
            $diffs[] = 'notes';
        }
        if ((string) ($so->so_ref_number ?? '') !== (string) ($this->normalizeRefNumber($data) ?? '')) {
            $diffs[] = 'ref_number';
        }

        $existingItems = SalesOrderDetail::where('so_id', $so->so_id)->where('status', 1)
            ->get(['product_variant_id', 'unit_id', 'sod_qty', 'ref_nota_id'])
            ->map(static fn ($row) => ((int) $row->product_variant_id).':'.((int) $row->unit_id).':'.((int) $row->sod_qty).':'.((string) ($row->ref_nota_id ?? '')))
            ->sort()->values()->all();

        $incomingItems = collect($resolvedItems)
            ->map(static fn (array $item) => $item['product_variant_id'].':'.$item['internal_unit_id'].':'.$item['qty'].':'.((string) ($item['ref_nota_id'] ?? '')))
            ->sort()->values()->all();

        if ($existingItems !== $incomingItems) {
            $diffs[] = 'items';
        }

        return $diffs;
    }

    private function mismatchError(array $mismatchedFields): JsonResponse
    {
        return ApiResponse::error(
            ErrorCatalog::SHIPMENT_DETAIL_MISMATCH,
            'Data shipment untuk ref_shipment_id ini sudah tersimpan dan berbeda dari permintaan ini ('
                .implode(', ', $mismatchedFields).'). Kirim detail_handler: "force" untuk menimpa, atau '
                .'samakan data permintaan dengan yang sudah tersimpan.',
            409,
            ['mismatched_fields' => $mismatchedFields],
        );
    }

    /* ------------------------------------------------------------------ */
    /* Respons                                                             */
    /* ------------------------------------------------------------------ */

    private function presentShipped(SalesOrder $so, array $extraData = [], int $httpStatus = 200, array $meta = []): JsonResponse
    {
        return ApiResponse::success(array_merge([
            'ref_shipment_id' => (string) $so->ref_shipment_id,
            'shipment_internal_id' => (int) $so->so_id,
            'ref_number' => $so->so_ref_number,
        ], $this->ipmStatusFields($so), $extraData), $meta, $httpStatus);
    }

    /** ref_number API → sales_orders.so_ref_number (field "Nomor Referensi" di admin). */
    /** Kosong dianggap tidak dikirim. Angka JSON diubah ke digit supaya id 16 digit tidak hilang. */
    private function normalizeArmadaLookupInput(Request $request): void
    {
        $id = $request->input('id_armada');
        if ($id === null || $id === '') {
            $request->merge(['id_armada' => null]);
        } elseif (is_int($id) || (is_string($id) && preg_match('/^[0-9]+$/', trim($id)) === 1)) {
            $request->merge(['id_armada' => trim((string) $id)]);
        }

        $items = $request->input('items');
        if (! is_array($items)) {
            return;
        }
        foreach ($items as $i => $item) {
            if (! is_array($item) || ! array_key_exists('ref_product_id', $item)) {
                continue;
            }
            $ref = $item['ref_product_id'];
            if ($ref === null || $ref === '') {
                $items[$i]['ref_product_id'] = null;
            } elseif (is_int($ref) || (is_string($ref) && preg_match('/^[0-9]+$/', trim($ref)) === 1)) {
                $items[$i]['ref_product_id'] = trim((string) $ref);
            }
        }
        $request->merge(['items' => $items]);
    }

    /**
     * Id produk PMO dicari dulu (varian, lalu produk). Kalau tidak ketemu, varian dicari lewat SKU.
     * Kalau keduanya tidak ketemu, produk, varian, dan stok dibuat sementara.
     *
     * @param  array<string, mixed>  $item
     * @return array{variant: ProductVariant, unit: Unit, provisional: bool, inactive: bool}
     */
    private function resolveShipmentProduct(array $item, string $skuField, int $index, bool $writeMissing = true): array
    {
        $ref = trim((string) ($item['ref_product_id'] ?? ''));
        $sku = trim((string) ($item[$skuField] ?? ''));
        $provisioner = new MissingProductProvisioner();
        // Termasuk produk nonaktif: referensi yang sudah ada tetap dipakai, statusnya tidak diubah.
        $variant = $provisioner->locateExisting($ref, $sku);
        $provisional = false;
        $inactive = false;
        if ($variant !== null && $provisioner->variantNeedsMark($variant)) {
            $provisional = true;
        }
        if ($variant !== null && $provisioner->variantIsInactive($variant)) {
            $inactive = true;
        }

        $unit = Unit::where('ref_unit_id', (int) $item['unit_id'])->where('status', 1)->first();
        if ($unit === null) {
            throw ValidationException::withMessages([
                'items.'.$index.'.unit_id' => 'unit_id tidak merujuk satuan aktif manapun.',
            ]);
        }

        if ($variant === null) {
            if ($sku === '') {
                throw ValidationException::withMessages([
                    'items.'.$index.'.'.($ref !== '' ? 'ref_product_id' : $skuField) => $ref !== ''
                        ? 'ref_product_id tidak ditemukan dan SKU tidak dikirim, jadi produk sementara tidak bisa dibuat.'
                        : $skuField.' atau ref_product_id wajib diisi.',
                ]);
            }
            if (! $writeMissing) {
                return ['variant' => null, 'unit' => $unit, 'provisional' => true, 'inactive' => false];
            }
            $made = (new MissingProductProvisioner())->ensure(
                $sku,
                $ref,
                trim((string) ($item['product_name'] ?? '')),
                (int) $unit->unit_id,
            );
            $variant = $made['variant'];
            $provisional = true;
            $inactive = ! empty($made['inactive']);
        }

        return ['variant' => $variant, 'unit' => $unit, 'provisional' => $provisional, 'inactive' => $inactive];
    }

    /**
     * @param  array{has_shortage: bool, items: array<int, array<string, mixed>>}  $check
     * @return array{has_shortage: bool, items: array<int, array<string, mixed>>}
     */
    private function provisionScheduledItems(array $check): array
    {
        foreach ($check['items'] as $index => $item) {
            if ((int) ($item['product_variant_id'] ?? 0) > 0) {
                continue;
            }
            $made = (new MissingProductProvisioner())->ensure(
                (string) $item['pending_sku'],
                (string) ($item['pending_ref'] ?? ''),
                (string) ($item['pending_name'] ?? ''),
                (int) $item['internal_unit_id'],
            );
            $variant = $made['variant'];
            $check['items'][$index]['sku'] = (string) $variant->product_variant_sku;
            $check['items'][$index]['product_id'] = (int) $variant->product_id;
            $check['items'][$index]['product_variant_id'] = (int) $variant->product_variant_id;
            $check['items'][$index]['product_variant_name'] = (string) $variant->product_variant_name;
            $check['items'][$index]['provisional'] = ! empty($made['provisional']);
            $check['items'][$index]['inactive'] = ! empty($made['inactive']);
        }

        return $check;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function provisionResolvedItems(array $items): array
    {
        foreach ($items as $index => $item) {
            if ((int) ($item['product_variant_id'] ?? 0) > 0) {
                continue;
            }
            $made = (new MissingProductProvisioner())->ensure(
                (string) $item['pending_sku'],
                (string) ($item['pending_ref'] ?? ''),
                (string) ($item['pending_name'] ?? ''),
                (int) $item['internal_unit_id'],
            );
            $variant = $made['variant'];
            $items[$index]['variant_sku'] = (string) $variant->product_variant_sku;
            $items[$index]['product_variant_id'] = (int) $variant->product_variant_id;
            $items[$index]['provisional'] = ! empty($made['provisional']);
            $items[$index]['inactive'] = ! empty($made['inactive']);
        }

        return $items;
    }

    /** @param  array{provisional?: bool, inactive?: bool}  $found */
    private function markedShipmentName(string $name, array $found, int $max = 250): string
    {
        if (! empty($found['provisional'])) {
            $name = MissingProductProvisioner::markedName($name, $max);
        }
        if (! empty($found['inactive'])) {
            $name = MissingProductProvisioner::inactiveMarkedName($name, $max);
        }

        return $name;
    }

    /** @param  array<int, array<string, mixed>>  $items */
    private function notesWithProvision(mixed $notes, array $items): ?string
    {
        $skus = [];
        $inactiveSkus = [];
        foreach ($items as $item) {
            if (! empty($item['provisional'])) {
                $skus[] = (string) ($item['variant_sku'] ?? '');
            }
            if (! empty($item['inactive'])) {
                $inactiveSkus[] = (string) ($item['variant_sku'] ?? '');
            }
        }
        $notes = $notes !== null && $notes !== '' ? (string) $notes : null;
        if ($skus !== []) {
            $notes = MissingProductProvisioner::markText($notes, $skus);
        }
        if ($inactiveSkus !== []) {
            $notes = MissingProductProvisioner::inactiveMarkText($notes, $inactiveSkus);
        }

        return $notes;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{has_shortage: bool, items: array<int, array<string, mixed>>}
     */
    private function checkScheduledItems(int $warehouseId, array $items): array
    {
        $hasShortage = false;
        $results = [];
        foreach ($items as $index => $item) {
            $found = $this->resolveShipmentProduct($item, 'sku', (int) $index, false);
            $requested = (int) $item['qty'];
            $variantId = $found['variant'] !== null ? (int) $found['variant']->product_variant_id : 0;
            $available = $variantId > 0
                ? (int) round(ProductUnitStock::totalAvailable(
                    $warehouseId,
                    $variantId,
                    (int) $found['unit']->unit_id,
                ))
                : 0;
            $shortage = max(0, $requested - $available);
            if ($shortage > 0) {
                $hasShortage = true;
            }
            $results[] = [
                'sku' => $found['variant'] !== null ? (string) $found['variant']->product_variant_sku : trim((string) ($item['sku'] ?? '')),
                'unit_id' => (int) $item['unit_id'],
                'requested' => $requested,
                'available' => $available,
                'shortage' => $shortage,
                'product_id' => $found['variant'] !== null ? (int) $found['variant']->product_id : 0,
                'product_variant_id' => $variantId,
                'product_variant_name' => $found['variant'] !== null ? $found['variant']->product_variant_name : '',
                'internal_unit_id' => (int) $found['unit']->unit_id,
                'ref_nota_id' => isset($item['ref_nota_id']) ? (int) $item['ref_nota_id'] : null,
                'provisional' => ! empty($found['provisional']),
                'inactive' => ! empty($found['inactive']),
                'pending_sku' => $variantId > 0 ? '' : trim((string) ($item['sku'] ?? '')),
                'pending_ref' => $variantId > 0 ? '' : trim((string) ($item['ref_product_id'] ?? '')),
                'pending_name' => $variantId > 0 ? '' : trim((string) ($item['product_name'] ?? '')),
            ];
        }

        return ['has_shortage' => $hasShortage, 'items' => $results];
    }

    private function normalizeRefNumber(array $data): ?string
    {
        $value = trim((string) ($data['ref_number'] ?? ''));

        return $value !== '' ? $value : null;
    }

    /**
     * @return array{ipm_status: ?int, ipm_status_label: ?string}
     */
    private function ipmStatusFields(SalesOrder $so): array
    {
        $ipmStatus = ShipmentStatusMap::fromInternal((int) $so->status);

        return [
            'ipm_status' => $ipmStatus,
            'ipm_status_label' => $ipmStatus !== null ? ShipmentStatusMap::label($ipmStatus) : null,
        ];
    }

    private function shipmentNotUpdatableError(string $refShipmentId, int $currentStatus): JsonResponse
    {
        $currentIpm = ShipmentStatusMap::fromInternal($currentStatus);
        $currentLabel = $currentIpm !== null ? ShipmentStatusMap::label($currentIpm) : 'Tidak diketahui';

        return ApiResponse::error(
            ErrorCatalog::SHIPMENT_NOT_UPDATABLE,
            ErrorCatalog::message(ErrorCatalog::SHIPMENT_NOT_UPDATABLE, [
                'ref_shipment_id' => $refShipmentId,
                'current_status' => $currentLabel,
            ]),
            409,
        );
    }
}
