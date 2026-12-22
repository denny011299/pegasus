<?php $page = 'dev-manual-sync-product'; ?>
@extends('layout.mainlayout')

@section('custom_css')
    <style>
        .dms-lock { max-width: 420px; margin: 48px auto; }
        .dms-note { font-size: 13px; color: #64748b; }
        .dms-table select { min-width: 0; width: 100%; }
        .dms-preview { white-space: pre-wrap; font-size: 12px; background: #f8fafc; padding: 12px; border-radius: 8px; }
        .dms-badge-off { background: #fee2e2; color: #991b1b; }
        .dms-badge-exact { background: #dcfce7; color: #166534; }
        .dms-badge-similar { background: #fef3c7; color: #92400e; }
        .dms-search { max-width: 280px; min-width: 180px; }
        .dms-nav a { margin-right: 12px; }
        .dms-match-table { max-height: 420px; overflow: auto; }
        .dms-match-table table { min-width: 1120px; }
        .dms-match-table td, .dms-match-table th { white-space: normal; vertical-align: top; }
        .dms-match-ipm { min-width: 240px; }
        .dms-pmo-table { max-height: 360px; overflow: auto; }
        .dms-gap-table { max-height: 480px; overflow: auto; }
        .dms-gap-table td, .dms-gap-table th { white-space: normal; vertical-align: top; }
        .dms-gap-table select { min-width: 180px; }
        .dms-group { border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 12px; margin-bottom: 8px; }
        .dms-group-on { background: #f0fdf4; }
        .dms-map-tools { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .dms-map-table { max-height: min(68vh, 720px); overflow: auto; }
        .dms-map-table table { width: 100%; table-layout: fixed; }
        .dms-map-table td, .dms-map-table th { white-space: normal; vertical-align: middle; padding: 10px 12px; }
        .dms-map-table .dms-map-aksi { width: 42%; }
        .dms-map-table tr.dms-map-filled { background: #f0fdf4; }
        tr.dms-row-error,
        tr.dms-row-error td { background: #fef2f2 !important; }
        tr.dms-row-error td:first-child { box-shadow: inset 3px 0 0 #dc2626; }
        .dms-error-badge { display: inline-flex; align-items: center; justify-content: center; width: 18px; height: 18px; margin-left: 6px; border-radius: 50%; background: #dc2626; color: #fff; font-size: 12px; font-weight: 800; }
        .dms-map-name { font-weight: 600; }
        .dms-map-meta { font-size: 12px; color: #64748b; }
        .dms-map-sku { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; }
        .dms-map-pick { display: flex; flex-direction: column; gap: 6px; }
        .dms-map-pick .btn { align-self: flex-start; }
        .dms-pmo-table thead th,
        .dms-match-table thead th,
        .dms-gap-table thead th,
        .dms-map-table thead th {
            position: sticky;
            top: 0;
            z-index: 2;
            background: #f8fafc;
        }
        #dms-pmo-card, #dms-match-card, #dms-gap-card, #dms-map-card { scroll-margin-top: 76px; }
        .select2-container { width: 100% !important; }
    </style>
@endsection

@section('content')
    <div class="page-wrapper">
        <div class="content container-fluid">
            @component('components.page-header')
                @slot('title')
                    Sinkronisasi Manual Produk (Developer)
                @endslot
            @endcomponent

            @if ($unlocked)
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div class="dms-nav">
                        <a href="{{ route('devManualSync') }}">Satuan</a>
                        <a href="{{ route('devManualSyncArmada') }}">Armada</a>
                        <a href="{{ route('devManualSyncProduct') }}">Produk</a>
                    </div>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="dms-lock">Kunci halaman</button>
                </div>
            @endif

            @unless ($unlocked)
                <div class="card dms-lock">
                    <div class="card-body">
                        <h5 class="mb-2">Halaman terkunci</h5>
                        <p class="dms-note">Khusus developer. Masukkan password untuk membuka mapping produk PMO ↔ IPM.</p>
                        <div class="mb-3">
                            <input type="password" id="dms-password" class="form-control" placeholder="Password" autocomplete="off">
                        </div>
                        <div class="d-flex justify-content-end">
                            <button type="button" class="btn btn-primary" id="dms-unlock">Buka</button>
                        </div>
                    </div>
                </div>
            @else
                <div class="alert alert-warning">
                    Mapping ke varian IPM yang sudah ada menulis <code>product_variants.ref_product_id</code> dan mengganti SKU varian dengan SKU PMO. Nama, kategori, satuan, harga, dan qty stok IPM tidak diubah.
                    Satu varian IPM hanya bisa memegang satu ref PMO. Di live, satu produk IPM sering punya banyak SKU, sementara PMO memecah tiap SKU jadi produk sendiri.
                    Pencocokan memakai <strong>nama produk IPM + nama varian</strong>, bukan SKU. Nama yang sama dan unik bisa dihubungkan.
                    Kalau namanya sama di lebih dari satu varian, atau hanya mirip, cek dulu. Buat produk dan varian baru hanya kalau memang tidak ada. Stok baris baru 0.
                    Jangan jalankan wizard resmi <code>/synchronization/product</code> — itu menimpa identitas produk IPM.
                    Simpan di rehearsal <code>:8003</code>, bukan di DEV. Data live asli tidak disentuh.
                </div>

                <div class="row mb-3" id="dms-snapshot"></div>

                <div class="mb-3">
                    <a href="#dms-match-card">Nama sama</a>
                    <span class="text-muted mx-1">·</span>
                    <a href="#dms-review-card">Perlu dicek</a>
                    <span class="text-muted mx-1">·</span>
                    <a href="#dms-gap-card">Belum ada di IPM</a>
                    <span class="text-muted mx-1">·</span>
                    <a href="#dms-map-card">Mapping IPM</a>
                </div>

                <div class="card mb-3" id="dms-pmo-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3 gap-2 flex-wrap">
                            <div>
                                <h5 class="mb-0">Produk dari PMO</h5>
                                <div class="dms-note" id="dms-pmo-note">Diambil langsung dari /getProducts.</div>
                            </div>
                            <div class="d-flex gap-2 align-items-center">
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="dms-pmo-toggle">Tampilkan</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="dms-check-missing">Centang yang belum ada</button>
                                <input type="search" id="dms-search-pmo" class="form-control form-control-sm dms-search d-none" placeholder="Cari produk / SKU PMO">
                            </div>
                        </div>
                        <div id="dms-pmo-panel" class="d-none">
                        <div id="dms-pmo-error" class="alert alert-warning d-none"></div>
                        <div class="table-responsive dms-pmo-table">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Produk PMO</th>
                                        <th>SKU</th>
                                        <th>Kategori</th>
                                        <th>Satuan</th>
                                        <th>Terhubung di IPM</th>
                                        <th>Buat di IPM</th>
                                    </tr>
                                </thead>
                                <tbody id="dms-pmo-body">
                                    <tr><td colspan="6" class="text-center text-muted py-4">Memuat dari PMO...</td></tr>
                                </tbody>
                            </table>
                        </div>
                        </div>
                    </div>
                </div>

                <div class="card mb-3" id="dms-match-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3 gap-2 flex-wrap">
                            <div>
                                <h5 class="mb-0">Nama sama</h5>
                                <div class="dms-note">Nama dicek ulang. Kalau ref PMO yang sudah ada beda dari hasil cocok nama, baris tetap muncul untuk dipetakan ulang.</div>
                            </div>
                            <div class="d-flex gap-2 align-items-center flex-wrap">
                                <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="dms-match-unique">Centang yang unik</button>
                                <input type="search" id="dms-search-match" class="form-control form-control-sm dms-search d-none" placeholder="Cari produk / varian">
                            </div>
                        </div>
                        <div id="dms-match-empty" class="dms-note">Usulan nama sama muncul setelah data dimuat. Belum ada yang disimpan.</div>
                        <div class="row mb-3 d-none" id="dms-match-summary"></div>
                        <div class="table-responsive dms-match-table d-none" id="dms-match-wrap">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Pakai</th>
                                        <th>Produk PMO</th>
                                        <th>Nama Produk - Nama Varian</th>
                                        <th>Jenis</th>
                                        <th>Produk IPM</th>
                                        <th>Varian IPM</th>
                                    </tr>
                                </thead>
                                <tbody id="dms-match-body"></tbody>
                            </table>
                        </div>
                        <div class="d-flex justify-content-end mt-3 d-none" id="dms-match-save-foot">
                            <button type="button" class="btn btn-primary" id="dms-match-save-bottom">Simpan</button>
                        </div>
                    </div>
                </div>

                <div class="card mb-3" id="dms-review-card">
                    <div class="card-body">
                        <h5 class="mb-0">Perlu dicek</h5>
                        <div class="dms-note mb-2">Nama mirip atau SKU dicek ulang. Kalau ref PMO yang sudah ada beda, baris tetap muncul untuk dipastikan.</div>
                        <div class="table-responsive dms-gap-table">
                            <table class="table table-sm mb-0">
                                <thead><tr><th>Produk PMO</th><th>Catatan</th><th>Kandidat IPM</th><th>Aksi</th></tr></thead>
                                <tbody id="dms-review-body"><tr><td colspan="4" class="text-center text-muted py-4">Memuat...</td></tr></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="card mb-3" id="dms-gap-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3 gap-2 flex-wrap">
                            <div>
                                <h5 class="mb-0">Belum ada di IPM</h5>
                                <div class="dms-note">Nama produk PMO tidak ketemu di IPM. Centang untuk membuat produk dan varian baru, stok 0.</div>
                            </div>
                            <div class="d-flex gap-2 align-items-center flex-wrap">
                                <select id="dms-gap-filter" class="form-select form-select-sm" style="width:auto">
                                    <option value="all">Semua</option>
                                    <option value="active">Aktif</option>
                                    <option value="off">Nonaktif</option>
                                    <option value="note">Ada catatan SKU</option>
                                    <option value="attach">Mirip produk IPM</option>
                                    <option value="group">Bisa digabung</option>
                                </select>
                                <input type="search" id="dms-search-gap" class="form-control form-control-sm dms-search" placeholder="Cari produk / SKU / kategori PMO">
                                <span class="dms-note" id="dms-gap-count"></span>
                            </div>
                        </div>
                        <div id="dms-gap-groups" class="mb-3"></div>
                        <div class="table-responsive dms-gap-table">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Produk PMO</th>
                                        <th>SKU</th>
                                        <th>Kategori</th>
                                        <th>Satuan</th>
                                        <th>Status</th>
                                        <th>Usulan</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="dms-gap-body">
                                    <tr><td colspan="7" class="text-center text-muted py-4">Memuat...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="card" id="dms-map-card">
                    <div class="card-body">
                        <div class="mb-3">
                            <h5 class="mb-1">Mapping produk IPM</h5>
                            <div class="dms-note mb-2">Cari varian IPM di kiri, cocokkan ke PMO di kanan. Kalau namanya sama, klik <strong>Pakai usulan nama</strong>. Belum tersimpan sebelum Simpan.</div>
                            <div class="dms-map-tools">
                                <button type="button" class="btn btn-outline-primary btn-sm" id="dms-map-suggest">Pakai semua usulan nama</button>
                                <select id="dms-map-filter" class="form-select form-select-sm" style="width:auto">
                                    <option value="suggest">Ada usulan nama</option>
                                    <option value="open">Belum terhubung</option>
                                    <option value="all">Semua varian</option>
                                </select>
                                <input type="search" id="dms-search-ipm" class="form-control form-control-sm dms-search" placeholder="Cari produk / varian / SKU IPM">
                                <span class="dms-note" id="dms-map-count"></span>
                            </div>
                        </div>
                        <div class="table-responsive dms-map-table">
                            <table class="table table-sm dms-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Varian IPM</th>
                                        <th class="dms-map-aksi">Hubungkan ke PMO</th>
                                    </tr>
                                </thead>
                                <tbody id="dms-body">
                                    <tr><td colspan="2" class="text-center text-muted py-4">Memuat...</td></tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="d-flex justify-content-end gap-2 mt-3">
                            <button type="button" class="btn btn-outline-primary" id="dms-preview">Preview</button>
                            <button type="button" class="btn btn-primary" id="dms-apply">Simpan</button>
                        </div>
                        <pre class="dms-preview mt-3 d-none" id="dms-preview-box"></pre>
                    </div>
                </div>
            @endunless
        </div>
    </div>
@endsection

@section('custom_js')
    <script src="{{ asset('Custom_js/Dev/ManualSyncProduct.js') }}?v={{ filemtime(public_path('Custom_js/Dev/ManualSyncProduct.js')) }}"></script>
@endsection
