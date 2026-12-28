<?php

namespace App\Http\Controllers;

use App\Models\SalesOrder;
use App\Models\SalesOrderDelivery;
use App\Models\SalesOrderDetailInvoice;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\ProductStock;
use App\Models\Setting;
use App\Models\ShipmentShortageDocument;
use App\Models\Unit;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use App\Models\SalesOrderDeliveryDetail;
use App\Models\SalesOrderDetail;
use App\Models\Staff;
use App\Models\Warehouse;
use App\Support\ProductUnitStock;
use App\Support\SalesOrderApproval;
use App\Support\SalesOrderStock;
use App\Support\ShipmentApproval;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use App\Support\UnitRollUp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;

class CustomerController extends Controller
{
    public function SalesOrder()
    {
        return view('Backoffice.Customers.Sales_Order');
    }

    public function shipmentCreatorOptions(Request $request)
    {
        $warehouseId = (int) Session::get('active_warehouse_id');

        return \App\Support\CreatorFilterOptions::response(
            'shipment',
            $warehouseId,
            $request->input('q'),
            fn () => (new SalesOrder())->shipmentCreators($warehouseId)
        );
    }

    public function SalesOrderDetail($id)
    {
        $param["data"] = (new SalesOrder())->getSalesOrder(["so_id" => $id, "with_items" => true])[0];
        return view('Backoffice.Customers.Sales_Order_Detail')->with($param);
    }

    public function printShipmentShortage(int $soId)
    {
        $doc = ShipmentShortageDocument::query()
            ->where('so_id', $soId)
            ->where('status', 1)
            ->orderByDesc('id')
            ->first();
        if (! $doc) {
            abort(404, 'Dokumen kekurangan tidak ditemukan untuk pengiriman ini.');
        }

        $so = SalesOrder::query()
            ->from('sales_orders')
            ->leftJoin('customers as c', 'c.customer_id', '=', 'sales_orders.so_customer')
            ->where('sales_orders.so_id', $soId)
            ->select([
                'sales_orders.so_id',
                'sales_orders.so_number',
                'sales_orders.so_date',
                'sales_orders.status',
                'sales_orders.ref_shipment_id',
                'sales_orders.so_ref_number',
                'sales_orders.retail_warehouse_id',
                'sales_orders.notes',
                'c.customer_notes as armada_name',
                'c.customer_code as armada_code',
                'c.customer_pic as armada_pic',
            ])
            ->first();
        if (! $so) {
            abort(404, 'Pengiriman tidak ditemukan.');
        }
        // Dokumen kekurangan tetap bisa dicetak setelah status maju. Tombol di tab Pengiriman
        // dan Dijadwalkan tetap hanya muncul saat status Dijadwalkan; tab history yang membuka cetak ini.

        $unitIds = collect($doc->items ?? [])->pluck('unit_id')->filter()->unique()->values()->all();
        // items[].unit_id bisa ref_unit_id (API) ATAU unit_id internal (seeder lokal)
        $unitsByRef = collect();
        $unitsById = collect();
        if ($unitIds !== []) {
            $unitRows = Unit::query()
                ->where(function ($q) use ($unitIds) {
                    $q->whereIn('ref_unit_id', $unitIds)->orWhereIn('unit_id', $unitIds);
                })
                ->get(['unit_id', 'ref_unit_id', 'unit_name', 'unit_short_name']);
            foreach ($unitRows as $u) {
                $label = trim((string) ($u->unit_short_name ?: $u->unit_name)) ?: '—';
                $unitsById->put((int) $u->unit_id, $label);
                if ($u->ref_unit_id !== null && $u->ref_unit_id !== '') {
                    $unitsByRef->put((int) $u->ref_unit_id, $label);
                }
            }
        }

        $skus = collect($doc->items ?? [])->pluck('sku')->filter()->unique()->values()->all();
        // Nama = produk + variasi (bukan variasi saja)
        $namesBySku = $skus === []
            ? collect()
            : ProductVariant::query()
                ->join('products as pr', 'pr.product_id', '=', 'product_variants.product_id')
                ->whereIn('product_variants.product_variant_sku', $skus)
                ->get([
                    'product_variants.product_variant_sku',
                    'pr.product_name',
                    'product_variants.product_variant_name',
                ])
                ->mapWithKeys(function ($v) {
                    $label = trim(($v->product_name ?? '') . ' ' . ($v->product_variant_name ?? ''));

                    return [(string) $v->product_variant_sku => $label !== '' ? $label : (string) $v->product_variant_sku];
                });

        $items = [];
        $totalRequested = 0;
        $totalAvailable = 0;
        $totalShortage = 0;
        foreach ($doc->items ?? [] as $row) {
            $sku = (string) ($row['sku'] ?? '');
            $unitKey = isset($row['unit_id']) ? (int) $row['unit_id'] : null;
            $unitLabel = '—';
            if ($unitKey !== null) {
                $unitLabel = $unitsByRef->get($unitKey)
                    ?: $unitsById->get($unitKey)
                    ?: '—';
            }
            $req = (int) ($row['requested'] ?? 0);
            $avail = (int) ($row['available'] ?? 0);
            $short = (int) ($row['shortage'] ?? 0);

            $totalRequested += $req;
            $totalAvailable += $avail;
            $totalShortage += $short;

            $items[] = [
                'sku' => $sku !== '' ? $sku : '—',
                'nama' => $namesBySku->get($sku) ?: $sku ?: '—',
                'unit' => $unitLabel,
                'requested' => $req,
                'available' => $avail,
                'shortage' => $short,
            ];
        }

        $warehouseId = (int) ($so->retail_warehouse_id ?? 0);
        if ($warehouseId <= 0) {
            $warehouseId = (int) ProductStock::resolveWarehouseId(null);
        }

        $warehouseName = 'Gudang Pusat / Utama';
        if ($warehouseId > 0) {
            $wh = Warehouse::query()->whereKey($warehouseId)->first();
            if ($wh && ! empty($wh->warehouse_name)) {
                $warehouseName = $wh->warehouse_name;
            }
        }
        $kepalaGudangName = Warehouse::kepalaCabangName($warehouseId > 0 ? $warehouseId : null, true);

        $u = session()->get('user') ?? Session::get('user');
        $printedBy = $u ? ($u->staff_name ?? $u->name ?? 'Admin') : 'Admin';
        $printedAt = Carbon::now()->translatedFormat('d F Y H:i');

        // Company Setting (settings table) — logo + identitas perusahaan
        $setting = (new Setting())->getSetting([
            'select' => [
                'logo',
                'company_logo',
                'company_name',
                'company_address',
                'company_phone',
                'company_email',
                'city_name',
                'state_name',
            ],
        ]);
        $companyName = trim((string) ($setting['company_name'] ?? '')) ?: 'PEGASUS HIKARI INDONESIA';
        $companyAddress = trim((string) ($setting['company_address'] ?? '')) ?: 'Pergudangan Meiko Abadi 2, Blok A8 - 9, Jl. Industri, Buduran, Sidoarjo';
        $city = trim((string) ($setting['city_name'] ?? ''));
        $state = trim((string) ($setting['state_name'] ?? ''));
        $phone = trim((string) ($setting['company_phone'] ?? ''));
        $companyContactParts = array_values(array_filter([
            $city !== '' || $state !== '' ? trim($city.($city && $state ? ', ' : '').$state) : null,
            $phone !== '' ? 'Telp. '.$phone : null,
            'Sistem ERP Pegasus',
        ]));
        $companyContact = $companyContactParts !== []
            ? implode(' • ', $companyContactParts)
            : 'Sidoarjo, Jawa Timur • Sistem ERP Pegasus';
        $companyCity = $city !== '' ? $city : 'Sidoarjo';

        // Logo dari Company Setting (settings.logo — path upload hasil Simpan Perubahan)
        $logoBase64 = $this->resolveCompanyLogoBase64(
            $this->resolveCompanyLogoSettingPath($setting)
        );

        $docDate = $doc->created_at ? Carbon::parse($doc->created_at)->translatedFormat('d F Y') : Carbon::now()->translatedFormat('d F Y');
        $docTime = $doc->created_at ? Carbon::parse($doc->created_at)->format('H:i') : Carbon::now()->format('H:i');
        $soDate = $so->so_date ? Carbon::parse($so->so_date)->translatedFormat('d F Y') : '—';

        $param = [
            'company_name' => $companyName,
            'company_address' => $companyAddress,
            'company_contact' => $companyContact,
            'company_city' => $companyCity,
            'doc_number' => $doc->doc_number,
            'doc_date' => $docDate,
            'doc_time' => $docTime,
            'doc_created_at' => $doc->created_at,
            'so_number' => $so->so_number ?? '—',
            'so_date' => $soDate,
            'armada_name' => $so->armada_name ?? '—',
            'armada_code' => $so->armada_code ?? '',
            // Tanda tangan: nama PIC. Fallback parse "(Nama)" dari notes kalau pic kosong (data demo lama).
            'armada_pic' => $this->resolveArmadaPicName(
                trim((string) ($so->armada_pic ?? '')),
                trim((string) ($so->armada_name ?? ''))
            ),
            // Tampilkan no dokumen pengiriman (so_ref_number), bukan id internal PMO.
            'ref_shipment_no' => trim((string) ($so->so_ref_number ?? '')) ?: '—',
            'warehouse_name' => $warehouseName,
            'kepala_gudang_name' => $kepalaGudangName,
            'notes' => $doc->notes ?? $so->notes ?? null,
            'items' => $items,
            'total_requested' => $totalRequested,
            'total_available' => $totalAvailable,
            'total_shortage' => $totalShortage,
            'logo_base64' => $logoBase64,
            'printed_by' => $printedBy,
            'printed_at' => $printedAt,
        ];

        $pdf = Pdf::loadView('Backoffice.PDF.FormKekuranganBarang', $param)
            ->setPaper('a5', 'portrait');

        return $pdf->stream('Form_Kekurangan_Barang_'.$doc->doc_number.'.pdf');
    }

    /** PDF detail lengkap satu pengiriman (semua item). Kode dokumen FORM-OPS-37. */
    public function printShipmentDetail(int $soId)
    {
        $so = SalesOrder::query()
            ->from('sales_orders')
            ->leftJoin('customers as c', 'c.customer_id', '=', 'sales_orders.so_customer')
            ->where('sales_orders.so_id', $soId)
            ->where('sales_orders.status', '>=', 1)
            ->select([
                'sales_orders.so_id',
                'sales_orders.so_number',
                'sales_orders.so_invoice_no',
                'sales_orders.so_ref_number',
                'sales_orders.so_date',
                'sales_orders.ref_shipment_id',
                'sales_orders.retail_warehouse_id',
                'sales_orders.notes',
                'c.customer_notes as armada_name',
                'c.customer_code as armada_code',
                'c.customer_pic as armada_pic',
            ])
            ->first();
        if (! $so) {
            abort(404, 'Pengiriman tidak ditemukan.');
        }

        $details = (new SalesOrderDetail())->enrichDetailsCollection(
            SalesOrderDetail::query()
                ->where('so_id', $soId)
                ->where('status', 1)
                ->orderBy('sod_id')
                ->get()
        );

        $items = [];
        $totalQty = 0;
        foreach ($details as $d) {
            $qty = (float) ($d->sod_qty ?? 0);
            $totalQty += $qty;
            $nama = trim((string) ($d->sod_nama ?? ''));
            $variant = trim((string) ($d->sod_variant ?? ''));
            if ($variant !== '' && stripos($nama, $variant) === false) {
                $nama = trim($nama.' '.$variant);
            }
            $unitLabel = trim((string) ($d->unit_name ?? ''));
            if ($unitLabel === '') {
                $unitLabel = '—';
            }
            $sku = trim((string) ($d->sod_sku ?? ''));
            $items[] = [
                'sku' => $sku !== '' ? $sku : '—',
                'nama' => $nama !== '' ? $nama : ($sku !== '' ? $sku : '—'),
                'unit' => $unitLabel,
                'qty' => $qty,
            ];
        }

        $warehouseId = (int) ($so->retail_warehouse_id ?? 0);
        if ($warehouseId <= 0) {
            $warehouseId = (int) ProductStock::resolveWarehouseId(null);
        }
        $warehouseName = 'Gudang Pusat / Utama';
        if ($warehouseId > 0) {
            $wh = Warehouse::query()->whereKey($warehouseId)->first();
            if ($wh && ! empty($wh->warehouse_name)) {
                $warehouseName = $wh->warehouse_name;
            }
        }
        $kepalaGudangName = Warehouse::kepalaCabangName($warehouseId > 0 ? $warehouseId : null, true);

        $u = session()->get('user') ?? Session::get('user');
        $printedBy = $u ? ($u->staff_name ?? $u->name ?? 'Admin') : 'Admin';
        $printedAt = Carbon::now()->translatedFormat('d F Y H:i');

        $setting = (new Setting())->getSetting([
            'select' => [
                'logo',
                'company_logo',
                'company_name',
                'company_address',
                'company_phone',
                'company_email',
                'city_name',
                'state_name',
            ],
        ]);
        $companyName = trim((string) ($setting['company_name'] ?? '')) ?: 'PEGASUS HIKARI INDONESIA';
        $companyAddress = trim((string) ($setting['company_address'] ?? '')) ?: 'Pergudangan Meiko Abadi 2, Blok A8 - 9, Jl. Industri, Buduran, Sidoarjo';
        $city = trim((string) ($setting['city_name'] ?? ''));
        $state = trim((string) ($setting['state_name'] ?? ''));
        $phone = trim((string) ($setting['company_phone'] ?? ''));
        $companyContactParts = array_values(array_filter([
            $city !== '' || $state !== '' ? trim($city.($city && $state ? ', ' : '').$state) : null,
            $phone !== '' ? 'Telp. '.$phone : null,
            'Sistem ERP Pegasus',
        ]));
        $companyContact = $companyContactParts !== []
            ? implode(' • ', $companyContactParts)
            : 'Sidoarjo, Jawa Timur • Sistem ERP Pegasus';
        $companyCity = $city !== '' ? $city : 'Sidoarjo';
        $logoBase64 = $this->resolveCompanyLogoBase64(
            $this->resolveCompanyLogoSettingPath($setting)
        );

        $soDate = $so->so_date ? Carbon::parse($so->so_date)->translatedFormat('d F Y') : '—';
        $docNumber = 'SO-'.(string) ($so->so_number ?: $so->so_id);

        $param = [
            'company_name' => $companyName,
            'company_address' => $companyAddress,
            'company_contact' => $companyContact,
            'company_city' => $companyCity,
            'doc_number' => $docNumber,
            'doc_date' => Carbon::now()->translatedFormat('d F Y'),
            'doc_time' => Carbon::now()->format('H:i'),
            'so_number' => $so->so_number ?? '—',
            'so_invoice_no' => $so->so_invoice_no ?? '—',
            'so_ref_number' => $so->so_ref_number ?? '—',
            'so_date' => $soDate,
            'armada_name' => $so->armada_name ?? '—',
            'armada_code' => $so->armada_code ?? '',
            'armada_pic' => $this->resolveArmadaPicName(
                trim((string) ($so->armada_pic ?? '')),
                trim((string) ($so->armada_name ?? ''))
            ),
            // Tampilkan no dokumen pengiriman (so_ref_number), bukan id internal PMO.
            'ref_shipment_no' => trim((string) ($so->so_ref_number ?? '')) ?: '—',
            'warehouse_name' => $warehouseName,
            'kepala_gudang_name' => $kepalaGudangName,
            'notes' => $so->notes ?? null,
            'items' => $items,
            'total_qty' => $totalQty,
            'logo_base64' => $logoBase64,
            'printed_by' => $printedBy,
            'printed_at' => $printedAt,
        ];

        $pdf = Pdf::loadView('Backoffice.PDF.FormDetailPengiriman', $param)
            ->setPaper('a5', 'portrait');

        return $pdf->stream('Form_Detail_Pengiriman_'.$docNumber.'.pdf');
    }

    /** Nama sopir untuk tanda tangan: customer_pic, atau isi kurung terakhir di notes. */
    private function resolveArmadaPicName(string $pic, string $notes): ?string
    {
        if ($pic !== '') {
            return $pic;
        }
        if ($notes !== '' && preg_match('/\(([^()]+)\)\s*$/', $notes, $m)) {
            $fromNotes = trim($m[1]);

            return $fromNotes !== '' ? $fromNotes : null;
        }

        return null;
    }

    /**
     * Path logo dari tabel settings (logo / company_logo).
     * Abaikan nilai kosong / "undefined" / "null" (sering tersimpan dari UI).
     */
    private function resolveCompanyLogoSettingPath(array $setting): string
    {
        foreach (['logo', 'company_logo'] as $key) {
            $raw = trim(str_replace('\\', '/', (string) ($setting[$key] ?? '')));
            if ($raw === '' || in_array(strtolower($raw), ['undefined', 'null', 'none'], true)) {
                continue;
            }

            return $raw;
        }

        return '';
    }

    /**
     * Logo PDF dari Company Setting (settings.logo / company_logo).
     * WebP dikonversi ke PNG base64 — DomPDF tidak andal render .webp.
     */
    private function resolveCompanyLogoBase64(string $settingPath): ?string
    {
        $candidates = [];
        $path = trim(str_replace('\\', '/', $settingPath));
        if ($path !== '' && ! in_array(strtolower($path), ['undefined', 'null', 'none'], true)) {
            $path = ltrim($path, '/');
            if (str_starts_with($path, 'public/')) {
                $path = substr($path, 7);
            }
            $candidates[] = public_path($path);
        }
        $candidates = array_merge($candidates, [
            public_path('assets/pegasus_logo.jpg'),
            public_path('upload/logo/pegasus_logo_clean.png'),
            public_path('upload/logo/logo.png'),
            public_path('assets/img/logo.png'),
        ]);

        foreach (array_unique($candidates) as $cand) {
            if (! is_string($cand) || $cand === '' || ! is_file($cand)) {
                continue;
            }

            $ext = strtolower(pathinfo($cand, PATHINFO_EXTENSION) ?: 'png');
            $binary = @file_get_contents($cand);
            if ($binary === false || $binary === '') {
                continue;
            }

            // DomPDF: webp ΓåÆ png
            if ($ext === 'webp' && function_exists('imagecreatefromwebp') && function_exists('imagepng')) {
                $img = @imagecreatefromwebp($cand);
                if ($img !== false) {
                    ob_start();
                    imagepng($img);
                    $binary = (string) ob_get_clean();
                    imagedestroy($img);
                    $ext = 'png';
                }
            }

            if ($ext === 'jpg') {
                $ext = 'jpeg';
            }
            if (! in_array($ext, ['png', 'jpeg', 'gif', 'svg+xml'], true)) {
                // Coba deteksi via getimagesize
                $info = @getimagesize($cand);
                if (! empty($info['mime']) && str_starts_with((string) $info['mime'], 'image/')) {
                    return 'data:'.$info['mime'].';base64,'.base64_encode($binary);
                }
                continue;
            }

            return 'data:image/'.$ext.';base64,'.base64_encode($binary);
        }

        return null;
    }

    function getSalesOrder(Request $req)
    {
        if ($req->has('draw')) {
            try {
                return response()->json((new SalesOrder())->getSalesOrderDataTable($req->all()));
            } catch (\Throwable $e) {
                Log::error('getSalesOrder DataTable failed: ' . $e->getMessage(), [
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ]);
                return response()->json([
                    'draw' => (int) $req->input('draw', 1),
                    'recordsTotal' => 0,
                    'recordsFiltered' => 0,
                    'data' => [],
                    'error' => 'Gagal memuat data pengiriman',
                ]);
            }
        }
        $data = (new SalesOrder())->getSalesOrder($req->all());
        return response()->json($data);
    }

    function insertSalesOrder(Request $req)
    {
        // Blokir insert internal (2026-09, keputusan PM) — Pengiriman baru hanya boleh datang
        // dari PMO lewat POST /api/external/v1/shipments/shipped. Guard di sini, BUKAN cuma
        // menyembunyikan tombol/modal di Sales_Order.blade.php, supaya request langsung ke
        // endpoint ini juga tetap ditolak. Lihat config/pegasus.php.
        if (! config('pegasus.shipment_internal_insert_enabled')) {
            return response()->json([
                'status' => 0,
                'header' => 'Tidak Tersedia',
                'message' => 'Tambah Pengiriman manual sedang dinonaktifkan. Pengiriman baru hanya dibuat lewat sinkronisasi PMO.',
            ]);
        }

        $data = $req->all();

        $productsData = json_decode($data['products'] ?? '[]', true);
        if (! is_array($productsData)) {
            return response()->json([
                'status' => 0,
                'header' => 'Gagal Insert',
                'message' => 'Data produk tidak valid',
            ]);
        }
        $productsData = SalesOrderStock::assignBulkWarehouseToProducts($productsData);
        $retailErr = SalesOrderStock::validateRetailWarehouseUnits($productsData);
        if ($retailErr) {
            return response()->json([
                'status' => 0,
                'header' => 'Satuan tidak valid',
                'message' => $retailErr,
            ]);
        }
        $retailErr = SalesOrderStock::validateRetailSelection($productsData, $data['retail_warehouse_id'] ?? null);
        if ($retailErr) {
            return response()->json([
                'status' => 0,
                'header' => 'Gudang sumber wajib',
                'message' => $retailErr,
            ]);
        }

        // GitHub #99 (2026-09-01): JANGAN tambahkan lagi pengecekan ketersediaan stok di sini.
        // Membuat Pengiriman = mengajukan dokumen (status 1 = "Sedang Diajukan"), stok BELUM
        // dipotong sama sekali — pemotongan + pengecekan stok baru terjadi di accSO()
        // (SalesOrderApproval::confirm(), yang memanggil SalesOrderStock::buildPlan() sendiri di
        // dalam satu DB::transaction()). Memblokir pembuatan dokumen dengan stok SAAT INI salah
        // waktunya: stok bisa bertambah (produksi selesai, PO diterima, transfer masuk) antara
        // pengajuan dan ACC, jadi pengiriman yang terjadwal untuk besok jadi tidak bisa dibuat
        // hari ini. Validasi struktural (satuan eceran + gudang sumber wajib) di atas tetap
        // dipertahankan karena itu tentang bentuk data, bukan jumlah stok.

        $img = [];
        foreach (json_decode($data["so_img"]) as $key => $value) {
            $image = $value;

            // Hilangkan prefix base64
            $image = preg_replace('/^data:image\/\w+;base64,/', '', $image);

            // Decode
            $imageData = base64_decode($image);

            // Nama file
            $imageName = 'photo_' . uniqid() . '.png';

            // Path tujuan di public/produksi
            $path = public_path('issue/' . $imageName);
            // Simpan file
            file_put_contents($path, $imageData);
            array_push($img, $imageName);
        }
        $data["so_img"] = json_encode($img);
        $so = (new SalesOrder())->insertSalesOrder($data);
        if ($so->so_id == -1) {
            return -1;
        }
        foreach ($productsData as $key => $value) {
            $value['so_id'] = $so->so_id;
            (new SalesOrderDetail())->insertSalesOrderDetail($value);
        }
        return 1;
    }

    /**
     * Endpoint dipanggil dari JS setiap kali user menambah SATU baris produk ke
     * "Daftar Produk" pada modal Tambah/Update Pengiriman, atau memilih gudang eceran
     * pada dropdown per baris - GitHub #116, meniru pola checkProductionStock() di
     * Produksi (GitHub #101/#105) tapi disederhanakan ke SATU baris per panggilan
     * (bukan seluruh daftar): mengecek ulang seluruh baris lama tiap kali ada baris
     * baru cuma bikin alert lama nongol lagi berulang-ulang tanpa alasan baru. Client
     * hanya mengirim baris yang baru mau ditambahkan/diubah, dengan warehouse_id yang
     * SUDAH pasti (gudang utama aktif, gudang eceran aktif staf, atau gudang eceran
     * yang baru dipilih di dropdown baris itu) - baris satuan eceran yang gudangnya
     * belum dipilih sama sekali TIDAK memanggil endpoint ini dulu (lihat catatan di
     * #btn-add-product-so/.so-retail-warehouse di Sales_Order.js).
     *
     * Read-only - hanya mensimulasikan ketersediaan lewat SalesOrderStock::buildPlan(),
     * TIDAK memutasi stok. Ini murni peringatan dini di UI: insertSalesOrder()/
     * updateSalesOrder() sendiri SENGAJA tetap tidak diblokir oleh stok saat ini
     * (lihat catatan GitHub #99 di insertSalesOrder() di atas) - pemotongan +
     * pengecekan stok yang sesungguhnya tetap terjadi di accSO(). Baris yang lolos
     * cek ini saat ditambahkan bisa saja tetap gagal di ACC kalau stok berkurang
     * lagi sebelum diterima, dan sebaliknya baris yang gagal di sini bisa saja
     * lolos nanti kalau stok bertambah (produksi/PO/transfer) sebelum ACC.
     *
     * SENGAJA tidak menjalankan validateRetailWarehouseUnits()/validateRetailSelection() di
     * sini - itu tetap khusus submit akhir (insertSalesOrder()/updateSalesOrder()), karena
     * baris yang gudangnya belum dipilih memang tidak sampai ke sini sama sekali (lihat di
     * atas), jadi tidak ada yang perlu digagalkan; "wajib pilih gudang sumber" tetap
     * divalidasi saat klik "Tambah/Update Pengiriman".
     */
    function checkSalesOrderStock(Request $req)
    {
        $productsData = json_decode($req->input('products', '[]'), true);
        if (! is_array($productsData) || empty($productsData)) {
            return response()->json(['status' => 1]);
        }

        $productsData = SalesOrderStock::assignBulkWarehouseToProducts($productsData);

        $hasRetailCol = Schema::hasColumn('product_variants', 'retail_unit');

        $checkableProducts = [];
        foreach ($productsData as $p) {
            $variantId = (int) ($p['product_variant_id'] ?? 0);
            $unitId = (int) ($p['unit_id'] ?? 0);
            if ($variantId <= 0 || $unitId <= 0) {
                continue;
            }
            if ($hasRetailCol && (int) ($p['warehouse_id'] ?? 0) <= 0) {
                $retailUnit = (int) (ProductVariant::where('product_variant_id', $variantId)->value('retail_unit') ?? 0);
                if ($retailUnit > 0 && $unitId === $retailUnit) {
                    // Baris eceran tanpa gudang - seharusnya tidak pernah sampai di sini
                    // (lihat docblock), tapi tetap dilewati alih-alih digagalkan kalau terjadi.
                    continue;
                }
            }
            $checkableProducts[] = $p;
        }

        if (empty($checkableProducts)) {
            return response()->json(['status' => 1]);
        }

        $plan = SalesOrderStock::buildPlan($checkableProducts, null);
        if (! ($plan['ok'] ?? false)) {
            return response()->json([
                'status' => 0,
                'header' => $plan['header'] ?? 'Stok tidak cukup',
                'message' => $plan['message'] ?? 'Stok tidak mencukupi',
                'products' => $plan['products'] ?? [],
                'recommendations' => $plan['recommendations'] ?? [],
            ]);
        }

        return response()->json(['status' => 1]);
    }

    function updateSalesOrder(Request $req)
    {
        $data = $req->all();

        $productsData = json_decode($data['products'] ?? '[]', true);
        if (! is_array($productsData)) {
            return 'Data produk tidak valid';
        }
        $productsData = SalesOrderStock::assignBulkWarehouseToProducts($productsData);

        $soBefore = SalesOrder::find($data['so_id'] ?? null);
        if (! $soBefore) {
            return 'Sales order tidak ditemukan';
        }

        // Mutasi stok/log hanya jika SO sudah disetujui (ACC). Sebelum itu stok belum dipotong (accSO);
        // jika revert+potong dijalankan saat status 1/3, stok ikut berubah padahal belum konfirmasi.
        if ((int) ($soBefore->status ?? 0) !== 2) {
            $retailErr = SalesOrderStock::validateRetailWarehouseUnits($productsData);
            if ($retailErr) {
                return response()->json([
                    'status' => 0,
                    'header' => 'Satuan tidak valid',
                    'message' => $retailErr,
                ]);
            }
            $retailErr = SalesOrderStock::validateRetailSelection($productsData, $data['retail_warehouse_id'] ?? null);
            if ($retailErr) {
                return response()->json([
                    'status' => 0,
                    'header' => 'Gudang sumber wajib',
                    'message' => $retailErr,
                ]);
            }
            // GitHub #99 (2026-09-01): sama seperti insertSalesOrder() — cabang ini hanya jalan
            // saat status != 2 (belum ACC), jadi stok memang belum dipotong dan tidak boleh
            // dicek/diblokir di sini. Pengecekan stok yang sesungguhnya ada di accSO().
            $so = (new SalesOrder())->updateSalesOrder($data);
            $list_id_detail = [];
            foreach ($productsData as $val) {
                $val['so_id'] = $so->so_id;
                $id = isset($val['sod_id'])
                    ? (new SalesOrderDetail())->updateSalesOrderDetail($val)
                    : (new SalesOrderDetail())->insertSalesOrderDetail($val);
                $list_id_detail[] = $id;
            }
            SalesOrderDetail::where('so_id', $so->so_id)->whereNotIn('sod_id', $list_id_detail)->update(['status' => 0]);

            return 1;
        }

        $retailErr = SalesOrderStock::validateRetailWarehouseUnits($productsData);
        if ($retailErr) {
            return response()->json([
                'status' => 0,
                'header' => 'Satuan tidak valid',
                'message' => $retailErr,
            ]);
        }
        $retailErr = SalesOrderStock::validateRetailSelection($productsData, $data['retail_warehouse_id'] ?? $soBefore->retail_warehouse_id);
        if ($retailErr) {
            return response()->json([
                'status' => 0,
                'header' => 'Gudang sumber wajib',
                'message' => $retailErr,
            ]);
        }

        // NB (merged from main's 51684f3/PR #75, 2026-08-28): main's version of this conflict was
        // its OWN inline revert-then-deduct loop (ProductStock reads/writes directly in this
        // method), including a fix making a deleted line's stock revert roll up the unit ladder.
        // fase2's updateSalesOrder() delegates all of that to SalesOrderStock::executeRestore()/
        // buildPlan()/executeDeduct() below -- the equivalent roll-up-on-restore fix has been
        // ported there instead (see SalesOrderStock::executeRestore()'s $rollUp param), since
        // that's what actually writes the revert. $oldLines is split below into kept-vs-removed so
        // only removed lines' revert rolls up (a kept line is re-deducted by executeDeduct() in
        // this same transaction, so rolling it up first is pure churn).
        $oldRetailWh = (int) ($soBefore->retail_warehouse_id ?? 0);
        $newRetailWh = (int) ($data['retail_warehouse_id'] ?? $oldRetailWh);

        $oldLines = [];
        foreach (SalesOrderDetail::where('so_id', $data['so_id'])->where('status', '>=', 1)->get() as $oldDetail) {
            $oldLines[] = [
                'product_variant_id' => $oldDetail->product_variant_id,
                'unit_id' => $oldDetail->unit_id,
                'warehouse_id' => $oldDetail->warehouse_id ?? null,
                'qty' => (float) $oldDetail->sod_qty,
            ];
        }

        $newLines = [];
        foreach ($productsData as $value) {
            $newLines[] = [
                'product_variant_id' => $value['product_variant_id'],
                'unit_id' => $value['unit_id'],
                'warehouse_id' => $value['warehouse_id'] ?? null,
                'qty' => (float) ($value['so_qty'] ?? 0),
            ];
        }

        // Soft-block: edit SO yang sudah ACC mutasi stok — ditolak saat opname produk open.
        $soWhIds = collect($oldLines)->pluck('warehouse_id')
            ->merge(collect($newLines)->pluck('warehouse_id'))
            ->push($oldRetailWh)
            ->push($newRetailWh)
            ->push((int) (\App\Models\ProductStock::resolveWarehouseId() ?: Session::get('active_warehouse_id') ?? 0));
        $softBlock = \App\Support\PendingStockSoftBlock::messageIfAnyWarehouseBlocked(
            $soWhIds,
            \App\Support\StockOpname\OpenOpnameGuard::DOMAIN_PRODUCT
        );
        if ($softBlock !== null) {
            return response()->json([
                'status' => -1,
                'header' => 'Stock Opname',
                'message' => $softBlock,
            ]);
        }

        $newLineKeys = [];
        foreach ($newLines as $newLine) {
            $newLineKeys[$newLine['product_variant_id'] . '_' . $newLine['unit_id']] = true;
        }
        $oldLinesKept = [];
        $oldLinesRemoved = [];
        foreach ($oldLines as $oldLine) {
            $key = $oldLine['product_variant_id'] . '_' . $oldLine['unit_id'];
            if (isset($newLineKeys[$key])) {
                $oldLinesKept[] = $oldLine;
            } else {
                $oldLinesRemoved[] = $oldLine;
            }
        }

        // Diperbaiki (2026-08-08): buildPlan() (cek kecukupan stok untuk item BARU) dulu dijalankan
        // di sini, SEBELUM executeRestore() di bawah mengembalikan stok item LAMA — jadi SO yang
        // stoknya sudah habis terpakai (kasus normal: menjual persis sisa stok) ditolak "Stok tidak
        // cukup" bahkan untuk edit no-op yang sama sekali tidak menambah komitmen stok apa pun.
        // Sekarang plan dibangun DI DALAM transaction, SETELAH restore, supaya mengecek terhadap
        // stok yang sudah benar mencerminkan pengembalian item lama. $plan ditangkap lewat
        // referensi supaya detail respons (products/recommendations) masih bisa dibaca di blok
        // catch kalau gagal.
        $plan = null;
        try {
            DB::transaction(function () use ($data, $productsData, $oldLinesKept, $oldLinesRemoved, $oldRetailWh, $newLines, $newRetailWh, $soBefore, &$plan) {
                if ($oldLinesKept !== []) {
                    $restore = SalesOrderStock::executeRestore(
                        $oldLinesKept,
                        $oldRetailWh > 0 ? $oldRetailWh : null,
                        $data['so_number'] ?? ($soBefore->so_number ?? '-'),
                        'Update Pengiriman (kembalikan stok)'
                    );
                    if (! ($restore['ok'] ?? false)) {
                        throw new \RuntimeException($restore['message'] ?? 'Gagal kembalikan stok lama');
                    }
                }
                if ($oldLinesRemoved !== []) {
                    // rollUp: true -- these lines were deleted from the SO, so this revert is
                    // final (nothing re-deducts them later in this same request).
                    $restore = SalesOrderStock::executeRestore(
                        $oldLinesRemoved,
                        $oldRetailWh > 0 ? $oldRetailWh : null,
                        $data['so_number'] ?? ($soBefore->so_number ?? '-'),
                        'Update Pengiriman (kembalikan stok)',
                        true
                    );
                    if (! ($restore['ok'] ?? false)) {
                        throw new \RuntimeException($restore['message'] ?? 'Gagal kembalikan stok lama');
                    }
                }

                // NB (merged from main's 51684f3/PR #75, 2026-08-28): main's version of this
                // conflict was its OWN inline "bongkar" closure (same position-vs-relation unit
                // bug already fixed elsewhere on 2026-08-05/08-06 -- see
                // ReturnSuppliesBongkarFailsOnStockRowInsertionOrderTest.php). fase2's
                // updateSalesOrder() has no such inline closure -- deduction runs entirely through
                // SalesOrderStock::executeDeduct() below, so this doesn't transplant. Confirmed
                // the actual bongkar logic executeDeduct() delegates to,
                // ProductUnitStock::deductQty()'s ensure() closure, already resolves the parent
                // unit via the ProductRelation lookup (`pr_unit_id_1`), not array position.
                $plan = SalesOrderStock::buildPlan($newLines, $newRetailWh > 0 ? $newRetailWh : null);
                if (! ($plan['ok'] ?? false)) {
                    throw new \RuntimeException($plan['message'] ?? 'Stok tidak mencukupi');
                }

                $deduct = SalesOrderStock::executeDeduct(
                    $plan['plan'],
                    $data['so_invoice_no'] ?? ($soBefore->so_invoice_no ?? '-'),
                    'Update Pengiriman'
                );
                if (! ($deduct['ok'] ?? false)) {
                    throw new \RuntimeException($deduct['message'] ?? 'Gagal potong stok');
                }

                $so = (new SalesOrder())->updateSalesOrder($data);
                $list_id_detail = [];
                foreach ($productsData as $val) {
                    $val['so_id'] = $so->so_id;
                    $id = isset($val['sod_id'])
                        ? (new SalesOrderDetail())->updateSalesOrderDetail($val)
                        : (new SalesOrderDetail())->insertSalesOrderDetail($val);
                    $list_id_detail[] = $id;
                }
                SalesOrderDetail::where('so_id', $so->so_id)->whereNotIn('sod_id', $list_id_detail)->update(['status' => 0]);
            });
        } catch (\Throwable $e) {
            if ($plan && ! ($plan['ok'] ?? false)) {
                return response()->json([
                    'status' => $plan['status'] ?? 0,
                    'header' => $plan['header'] ?? 'Stok tidak cukup',
                    'message' => $plan['message'] ?? 'Stok tidak mencukupi',
                    'products' => $plan['products'] ?? [],
                    'recommendations' => $plan['recommendations'] ?? [],
                ]);
            }
            return response()->json([
                'status' => 0,
                'header' => 'Gagal Update',
                'message' => $e->getMessage(),
            ]);
        }

        return 1;
    }

    function deleteSalesOrder(Request $req)
    {
        $data = $req->all();
        (new SalesOrder())->deleteSalesOrder($data);
        $v = SalesOrderDetail::where('so_id', '=', $data["so_id"])->where('status', 1)->get();
        foreach ($v as $key => $value) {
            (new SalesOrderDetail())->deleteSalesOrderDetail($value);
        }
    }

    /**
     * DIMATIKAN (2026-09, lihat cdocs/docs/specs/shipment-external-api-approval-flow.md): semua
     * Pengiriman berstatus 1 "Pending" sekarang WAJIB lewat approval 2 tahap (approveShipment
     * QC lalu Ops) - tidak ada lagi jalur ACC tunggal admin, termasuk untuk data lama yang sudah
     * terlanjur Pending. Route/tombol lama sengaja dibiarkan memanggil method ini supaya
     * kegagalannya jelas (bukan 404), bukan dihapus.
     */
    function accSO(Request $req)
    {
        return response()->json([
            'status' => -1,
            'header' => 'Tidak Bisa ACC Langsung',
            'message' => 'Pengiriman sekarang wajib melalui approval 2 tahap (Staf QC & Gudang lalu Kepala Operasional). Gunakan tombol Setujui pada baris ini.',
        ]);
    }

    /** DIMATIKAN — lihat docblock accSO(). Gunakan rejectShipment(). */
    function declineSO(Request $req)
    {
        return response()->json([
            'status' => -1,
            'header' => 'Tidak Bisa Tolak Langsung',
            'message' => 'Pengiriman sekarang wajib melalui approval 2 tahap (Staf QC & Gudang lalu Kepala Operasional). Gunakan tombol Tolak pada baris ini.',
        ]);
    }

    /**
     * POST /approveShipment — approval tahap QC (Staf QC & Gudang) atau Ops (Kepala Operasional)
     * untuk satu Pengiriman berstatus 1 "Pending". Berurut: Ops hanya bisa setelah QC approve.
     * Direksi/Developer boleh menggantikan tiap tahap (App\Support\ShipmentApproval).
     *
     * Approval selalu terkait gudang utama SUNGGUHAN, dihitung lewat
     * App\Support\SalesOrderStock::mainWarehouseId() — BUKAN
     * App\Models\ProductStock::resolveWarehouseId(null) yang dipakai sales_order_details, karena
     * fungsi itu ikut membaca active_warehouse_id SESI staf yang sedang approve (bisa gudang
     * eceran), sementara gudang approval harus selalu gudang utama terlepas dari itu. Hanya
     * tahap Ops yang wajib gudang aktif user = gudang utama itu (DIPUTUSKAN 2026-09-23,
     * koreksi dari keputusan awal yang mewajibkan kedua tahap). Tahap QC boleh approve dari
     * gudang aktif mana pun - siapa yang berhak jadi QC untuk gudang utama tetap ditentukan
     * lewat penugasan staff_warehouses (App\Support\ShipmentApproval::resolveActorRole()),
     * bukan gudang aktif sesi.
     *
     * type=ops yang melengkapi approval memicu App\Support\SalesOrderApproval::confirm() (cek
     * stok + potong stok + status -> 2 Diterima) di dalam transaksi yang sama - kalau gagal,
     * approval Ops ITU SENDIRI di-rollback (tetap Pending, ops_approved_by tetap null), bukan
     * cuma potong stoknya yang batal.
     */
    function approveShipment(Request $req)
    {
        $soId = (int) ($req->so_id ?? 0);
        $type = strtolower(trim((string) ($req->type ?? '')));
        if (! in_array($type, ['qc', 'ops'], true)) {
            return response()->json(['status' => -1, 'message' => 'Tipe approval tidak valid']);
        }

        $so = SalesOrder::where('so_id', $soId)->where('status', 1)->first();
        if (! $so) {
            return response()->json(['status' => -1, 'message' => 'Pengiriman tidak ditemukan / sudah tidak bisa di-approve']);
        }

        // BUKAN ProductStock::resolveWarehouseId(null) - itu mengikuti active_warehouse_id
        // SESI staf (bisa gudang eceran), sedangkan gudang approval selalu gudang utama
        // sungguhan terlepas dari gudang aktif staf saat ini.
        $warehouseId = SalesOrderStock::mainWarehouseId();
        if ($warehouseId <= 0) {
            return response()->json(['status' => -1, 'message' => 'Gudang utama tidak ditemukan']);
        }

        if ($type === 'ops' && ! ShipmentApproval::canApproveOps($so)) {
            return response()->json([
                'status' => -1,
                'message' => ShipmentApproval::isOpsApproved($so)
                    ? 'Kepala Operasional sudah approve'
                    : 'Approve QC terlebih dahulu sebelum Kepala Operasional',
            ]);
        }
        if ($type === 'qc' && ShipmentApproval::isQcApproved($so)) {
            return response()->json(['status' => -1, 'message' => 'QC sudah approve']);
        }

        $user = Session::get('user');
        $staffId = (int) ($user->staff_id ?? 0);
        $activeWh = (int) (Session::get('active_warehouse_id') ?? 0);
        if ($staffId <= 0) {
            return response()->json(['status' => -1, 'message' => 'User login tidak valid']);
        }

        // Wajib gudang aktif = gudang utama HANYA untuk tahap Ops (Kepala Operasional) —
        // DIPUTUSKAN 2026-09-23, koreksi dari keputusan awal yang mewajibkan kedua tahap. Tahap
        // QC (Staf QC & Gudang) boleh approve dari gudang aktif mana pun; penentuan siapa QC-nya
        // tetap lewat resolveActorRole() di bawah (assigned ke gudang utama lewat staff_warehouses
        // — itu penugasan data, beda dengan gudang aktif sesi yang dicek di sini).
        if ($type === 'ops') {
            $whName = Warehouse::find($warehouseId)->warehouse_name ?? 'gudang utama';
            if (! ShipmentApproval::isAtWarehouseForApproval($user, $warehouseId, $activeWh)) {
                return response()->json([
                    'status' => -1,
                    'message' => 'Approval Kepala Operasional hanya bisa dilakukan di gudang utama (' . $whName . '). Ganti gudang aktif terlebih dahulu.',
                ]);
            }
        }

        $actorRole = ShipmentApproval::resolveActorRole($user, $warehouseId, $so);
        if ($actorRole !== $type) {
            return response()->json([
                'status' => -1,
                'message' => $type === 'qc'
                    ? 'Hanya Staf QC & Gudang (assigned), Direksi, atau Developer yang boleh approve QC'
                    : 'Hanya Kepala Operasional, Direksi, atau Developer yang boleh approve',
            ]);
        }

        // QC = cek fisik buta: jumlah/satuan yang diinput staf harus cocok dengan data
        // pengiriman (dibandingkan setelah konversi satuan) sebelum approval dicatat.
        if ($type === 'qc') {
            $check = $this->validateShipmentConfirmItems($soId, $req->input('confirm_items'));
            if (! ($check['ok'] ?? false)) {
                return response()->json([
                    'status' => -1,
                    'message' => $check['message'],
                    'confirm_invalid_sod_ids' => $check['invalid_sod_ids'],
                    'confirm_mismatch_sod_ids' => $check['mismatch_sod_ids'],
                ]);
            }
        }

        $confirmResult = ['ok' => true];
        try {
            DB::transaction(function () use ($soId, $type, $staffId, &$confirmResult) {
                $locked = SalesOrder::where('so_id', $soId)->where('status', 1)->lockForUpdate()->first();
                if (! $locked) {
                    throw new \RuntimeException('Pengiriman sudah diproses');
                }

                if ($type === 'qc') {
                    if (ShipmentApproval::isQcApproved($locked)) {
                        throw new \RuntimeException('QC sudah approve');
                    }
                    $locked->qc_approved_by = $staffId;
                    $locked->qc_approved_at = now();
                    $locked->save();

                    return;
                }

                if (ShipmentApproval::isOpsApproved($locked)) {
                    throw new \RuntimeException('Kepala Operasional sudah approve');
                }
                if (! ShipmentApproval::isQcApproved($locked)) {
                    throw new \RuntimeException('Approve QC terlebih dahulu sebelum Kepala Operasional');
                }
                $locked->ops_approved_by = $staffId;
                $locked->ops_approved_at = now();
                $locked->save();

                // Approval tahap kedua lengkap -> cek stok + potong stok + status -> 2 Diterima,
                // logika sama persis dengan accSO() lama (SalesOrderApproval::confirm()). Gagal
                // (stok kurang / soft-block Stock Opname) -> exception, SELURUH transaksi
                // (termasuk ops_approved_by di atas) di-rollback, tetap Pending.
                $confirmResult = SalesOrderApproval::confirm($locked, $staffId);
                if (! ($confirmResult['ok'] ?? false)) {
                    throw new \RuntimeException($confirmResult['message'] ?? 'Stok tidak mencukupi');
                }
            });
        } catch (\Throwable $e) {
            if (! ($confirmResult['ok'] ?? true)) {
                return response()->json([
                    'status' => -1,
                    'header' => $confirmResult['header'] ?? 'Gagal ACC',
                    'message' => $confirmResult['message'] ?? 'Stok tidak mencukupi',
                    'products' => $confirmResult['products'] ?? [],
                    'recommendations' => $confirmResult['recommendations'] ?? [],
                ]);
            }

            return response()->json(['status' => -1, 'message' => $e->getMessage() ?: 'Gagal approve Pengiriman']);
        }

        $label = $type === 'qc' ? 'Staf QC & Gudang' : 'Kepala Operasional';
        $message = $type === 'ops'
            ? 'Approval ' . $label . ' berhasil. Stok dipotong, Pengiriman menjadi Diterima.'
            : 'Approval ' . $label . ' berhasil. Menunggu approval Kepala Operasional.';

        return response()->json(['status' => 1, 'message' => $message]);
    }

    /**
     * Validasi input konfirmasi QC (jumlah + satuan hasil hitung fisik) terhadap
     * sales_order_details. Qty dibandingkan setelah konversi ke satuan data asli,
     * jadi satuan ekuivalen (mis. Pcs vs Dus) tetap dianggap sesuai.
     *
     * @param  mixed  $raw  array item {sod_id, qty, unit_id} atau JSON string
     * @return array{ok: bool, message: string, invalid_sod_ids: array<int, int>, mismatch_sod_ids: array<int, int>}
     */
    private function validateShipmentConfirmItems(int $soId, mixed $raw): array
    {
        $fail = static fn (string $message, array $invalid = [], array $mismatch = []): array => [
            'ok' => false,
            'message' => $message,
            'invalid_sod_ids' => array_values($invalid),
            'mismatch_sod_ids' => array_values($mismatch),
        ];

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }
        if (! is_array($raw) || $raw === []) {
            return $fail('Semua jumlah dan satuan konfirmasi wajib diisi terlebih dahulu.');
        }

        $details = SalesOrderDetail::where('so_id', $soId)
            ->where('status', 1)
            ->orderBy('sod_id')
            ->get();
        if ($details->isEmpty()) {
            return $fail('Item pengiriman tidak ditemukan.');
        }

        $submitted = [];
        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }
            $sodId = (int) ($item['sod_id'] ?? 0);
            if ($sodId <= 0) {
                continue;
            }
            // Duplikat baris yang sama = payload tidak valid.
            if (isset($submitted[$sodId])) {
                return $fail('Data konfirmasi memiliki baris item yang sama lebih dari sekali.');
            }
            $submitted[$sodId] = [
                'qty' => isset($item['qty']) && is_numeric($item['qty']) ? (float) $item['qty'] : 0.0,
                'unit_id' => (int) ($item['unit_id'] ?? 0),
            ];
        }

        $label = static function ($detail): string {
            $name = trim((string) ($detail->sod_nama ?? 'Item'));
            $sku = trim((string) ($detail->sod_sku ?? ''));

            return $sku !== '' ? $name.' ('.$sku.')' : $name;
        };

        $invalid = [];
        $invalidLabels = [];
        $mismatch = [];
        $mismatchLabels = [];

        foreach ($details as $detail) {
            $sodId = (int) $detail->sod_id;
            $input = $submitted[$sodId] ?? null;
            if ($input === null || $input['qty'] <= 0 || $input['unit_id'] <= 0) {
                $invalid[] = $sodId;
                $invalidLabels[] = $label($detail);
                continue;
            }

            $converted = ProductUnitStock::convertQty(
                $input['qty'],
                $input['unit_id'],
                (int) $detail->unit_id,
                (int) $detail->product_variant_id
            );
            if ($converted <= 0 || abs($converted - (float) $detail->sod_qty) > 0.001) {
                $mismatch[] = $sodId;
                $mismatchLabels[] = $label($detail);
            }
        }

        // Item yang dikirim tapi sudah tidak ada di data pengiriman.
        $knownIds = $details->pluck('sod_id')->map(static fn ($id) => (int) $id)->all();
        if (array_diff(array_keys($submitted), $knownIds) !== []) {
            return $fail('Data pengiriman sudah berubah. Muat ulang halaman lalu konfirmasi kembali.');
        }

        if ($invalid !== []) {
            return $fail(
                'Semua jumlah dan satuan konfirmasi wajib diisi dengan benar untuk: '.implode(', ', $invalidLabels).'.',
                $invalid
            );
        }
        if ($mismatch !== []) {
            return $fail(
                'Jumlah/satuan konfirmasi tidak sesuai data pengiriman untuk: '.implode(', ', $mismatchLabels).'. Periksa kembali hasil hitung fisik.',
                [],
                $mismatch
            );
        }

        return ['ok' => true, 'message' => '', 'invalid_sod_ids' => [], 'mismatch_sod_ids' => []];
    }

    /**
     * POST /rejectShipment — tolak Pengiriman berstatus 1 "Pending" di tahap QC atau Ops. Boleh
     * di tahap mana pun (tidak perlu menunggu urutan seperti approve), tidak ada mutasi stok.
     * Alasan penolakan WAJIB diisi (DIPUTUSKAN 2026-09) - pesan galat jelas kalau kosong.
     */
    function rejectShipment(Request $req)
    {
        $soId = (int) ($req->so_id ?? 0);
        $type = strtolower(trim((string) ($req->type ?? '')));
        $reason = trim((string) ($req->reason ?? ''));
        if (! in_array($type, ['qc', 'ops'], true)) {
            return response()->json(['status' => -1, 'message' => 'Tipe approval tidak valid']);
        }
        if ($reason === '') {
            return response()->json(['status' => -1, 'message' => 'Alasan penolakan wajib diisi.']);
        }

        $so = SalesOrder::where('so_id', $soId)->where('status', 1)->first();
        if (! $so) {
            return response()->json(['status' => -1, 'message' => 'Pengiriman tidak ditemukan / sudah tidak bisa ditolak']);
        }

        // BUKAN ProductStock::resolveWarehouseId(null) — lihat catatan di approveShipment().
        $warehouseId = SalesOrderStock::mainWarehouseId();
        $user = Session::get('user');
        $staffId = (int) ($user->staff_id ?? 0);
        $activeWh = (int) (Session::get('active_warehouse_id') ?? 0);
        if ($staffId <= 0) {
            return response()->json(['status' => -1, 'message' => 'User login tidak valid']);
        }

        if ($warehouseId <= 0) {
            return response()->json(['status' => -1, 'message' => 'Gudang utama tidak ditemukan']);
        }

        // Wajib gudang aktif = gudang utama HANYA untuk tahap Ops — lihat catatan yang sama di
        // approveShipment().
        if ($type === 'ops') {
            $whName = Warehouse::find($warehouseId)->warehouse_name ?? 'gudang utama';
            if (! ShipmentApproval::isAtWarehouseForApproval($user, $warehouseId, $activeWh)) {
                return response()->json([
                    'status' => -1,
                    'message' => 'Penolakan tahap Kepala Operasional hanya bisa dilakukan di gudang utama (' . $whName . '). Ganti gudang aktif terlebih dahulu.',
                ]);
            }
        }

        // Guard urutan dan role SAMA seperti approve (resolveActorRole) — tahap Ops hanya bisa
        // menolak setelah QC approve, sama seperti tahap Ops hanya bisa approve setelah QC approve.
        $actorRole = ShipmentApproval::resolveActorRole($user, $warehouseId, $so);
        if ($actorRole !== $type) {
            return response()->json([
                'status' => -1,
                'message' => $type === 'qc'
                    ? 'Hanya Staf QC & Gudang (assigned), Direksi, atau Developer yang boleh menolak di tahap QC'
                    : 'Hanya Kepala Operasional, Direksi, atau Developer yang boleh menolak di tahap Kepala Operasional',
            ]);
        }

        try {
            DB::transaction(function () use ($soId, $type, $staffId, $reason) {
                $locked = SalesOrder::where('so_id', $soId)->where('status', 1)->lockForUpdate()->first();
                if (! $locked) {
                    throw new \RuntimeException('Pengiriman sudah diproses');
                }
                if ($locked->ref_shipment_id !== null) {
                    throw new \RuntimeException('Pengiriman dari PMO hanya bisa di-ACC.');
                }
                if (ShipmentApproval::isRejected($locked)) {
                    throw new \RuntimeException('Pengiriman sudah ditolak sebelumnya');
                }

                $locked->status = 3; // Ditolak
                $locked->rejected_by = $staffId;
                $locked->rejected_at = now();
                $locked->reject_stage = $type;
                $locked->reject_reason = $reason;
                $locked->save();
            });
        } catch (\Throwable $e) {
            return response()->json(['status' => -1, 'message' => $e->getMessage() ?: 'Gagal menolak Pengiriman']);
        }

        return response()->json(['status' => 1, 'message' => 'Pengiriman ditolak']);
    }

    function updateSalesOrderDetail(Request $req)
    {
        foreach (json_decode($req->so_detail, true) as $key => $value) {
            (new SalesOrderDetail())->updateSalesOrderDetail($value);
        }
    }

    function searchProduct(Request $req)
    {
        $data = (new ProductVariant())->getProductVariant(["search" => $req->search]);
        if (count($data) > 0) return response()->json($data[0]);
        else return -1;
    }

    // DEPRECATED (2026-08-04): Sales Order Delivery (getSoDelivery through declineSoDelivery
    // below) is no longer used — its stock mutation double-counted what accSO() already deducts
    // at SO-approval time. Confirmed by product owner as unused, not fixed, not tested. See
    // KNOWN_ISSUES.md.
    function getSoDelivery(Request $req)
    {
        $data = (new SalesOrderDelivery())->getSoDelivery([
            "so_id" => $req->so_id
        ]);
        return response()->json($data);
    }

    function insertSoDelivery(Request $req)
    {
        $data = $req->all();
        $id = (new SalesOrderDelivery())->insertSoDelivery($data);
        foreach (json_decode($data['sdo_detail'], true) as $key => $value) {
            $value['sdo_id'] = $id;
            (new SalesOrderDeliveryDetail())->insertSoDeliveryDetail($value);
        }
    }

    function updateSoDelivery(Request $req)
    {
        $data = $req->all();
        $id = [];
        (new SalesOrderDelivery())->updateSoDelivery($data);
        foreach (json_decode($data['sdo_detail'], true) as $key => $value) {
            $value['sdo_id'] = $data["sdo_id"];
            $value['statusSO'] = $value["status"];
            if (!isset($value["sdod_id"])) $t = (new SalesOrderDeliveryDetail())->insertSoDeliveryDetail($value);
            else {

                $t = (new SalesOrderDeliveryDetail())->updateSoDeliveryDetail($value);
            }
            array_push($id, $t);
        }
        SalesOrderDeliveryDetail::where('sdo_id', '=', $data["sdo_id"])->whereNotIn("sdod_id", $id)->update(["status" => 0]);
    }

    function deleteSoDelivery(Request $req)
    {
        $data = $req->all();
        return (new SalesOrderDelivery())->deleteSoDelivery($data);
    }
    function accSoDelivery(Request $req)
    {
        $data = $req->all();
        $id = [];
        (new SalesOrderDelivery())->updateSoDelivery($data);
        (new SalesOrderDelivery())->statusSoDelivery($data);
        $status = SalesOrderDelivery::find($data["sdo_id"])->status; // approved
        foreach (json_decode($data['sdo_detail'], true) as $key => $value) {
            $value['sdo_id'] = $data["sdo_id"];
            $value['statusSO'] = $status;
            if (!isset($value["sdod_id"])) $t = (new SalesOrderDeliveryDetail())->insertSoDeliveryDetail($value);
            else {
                $t = (new SalesOrderDeliveryDetail())->updateSoDeliveryDetail($value);
            }
            array_push($id, $t);
        }
        SalesOrderDeliveryDetail::where('sdo_id', '=', $data["sdo_id"])->whereNotIn("sdod_id", $id)->update(["status" => 0]);
    }

    function declineSoDelivery(Request $req)
    {
        $data = $req->all();
        return (new SalesOrderDelivery())->statusSoDelivery($data);
    }

    function getSoInvoice(Request $req)
    {
        $data = (new SalesOrderDetailInvoice())->getSoInvoice($req->all());
        return response()->json($data);
    }

    function insertInvoiceSO(Request $req)
    {
        $data = $req->all();
        return (new SalesOrderDetailInvoice())->insertInvoiceSO($data);
    }

    function updateInvoiceSO(Request $req)
    {
        $data = $req->all();
        if (isset($req->image) && $req->image != "undefined") $data["supplier_image"] = (new HelperController)->insertFile($req->image, "supplier");
        return (new SalesOrderDetailInvoice())->updateInvoiceSO($data);
    }

    function deleteInvoiceSO(Request $req)
    {
        $data = $req->all();
        return (new SalesOrderDetailInvoice())->deleteInvoiceSO($data);
    }

    // Customer
    function customer()
    {
        return view('Backoffice.Customer.customer');
    }

    function customerDetail($id)
    {
        // $param["data"] =(new Customer())->getCustomer(["cus_id"=>$id])[0];
        $param["cus_id"] = $id;
        return view('Backoffice.Customer.CustomerDetails')->with($param);
    }
    function viewInsertCustomer()
    {
        $param["mode"] = 1;
        $param["data"] = [];
        return view('Backoffice.Customer.insertCustomer')->with($param);
    }
    function ViewUpdateCustomer($id)
    {
        $param["mode"] = 2; // 1 = insert, 2 = update
        $param["data"] = (new Customer())->getCustomer(["customer_id" => $id])[0];
        return view('Backoffice.Customer.insertCustomer')->with($param);
    }

    function getCustomer(Request $req)
    {
        $data =  (new Customer())->getCustomer([
            "cus_name" => $req->cus_name,
            "city_id" => $req->city_id
        ]);
        return response()->json($data);
    }

    function insertCustomer(Request $req)
    {
        $data = $req->all();
        return (new Customer())->insertCustomer($data);
    }

    function updateCustomer(Request $req)
    {
        $data = $req->all();
        return (new Customer())->updateCustomer($data);
    }

    function deleteCustomer(Request $req)
    {
        $data = $req->all();
        return (new Customer())->deleteCustomer($data);
    }

    function declineInvoiceSO(Request $req)
    {
        $data = $req->all();
        return (new SalesOrderDetailInvoice())->changeStatusInvoiceSO($data);
    }
    function acceptInvoiceSO(Request $req)
    {
        $data = $req->all();
        // Ditambahkan: dulu tidak ada guard sama sekali — menerima 2+ invoice yang gabungan
        // totalnya melebihi so_total selalu berhasil. Mirroring acceptInvoicePO's pattern exactly
        // (SupplierController.php): jumlahkan invoice yang sudah diterima (status=2) + invoice
        // ini sendiri, tolak kalau melebihi so_total.
        $soi = SalesOrderDetailInvoice::find($data["soi_id"]);
        $total = SalesOrderDetailInvoice::where("so_id", "=", $soi->so_id)->where("status", "=", 2)->sum("soi_total");
        $so = SalesOrder::find($soi->so_id);
        if ($total + $soi->soi_total <= $so->so_total) {
            return (new SalesOrderDetailInvoice())->changeStatusInvoiceSO($data);
        } else {
            return -1;
        }
    }
}
