<?php $page = 'dev-manual-sync'; ?>
@extends('layout.mainlayout')

@section('custom_css')
    <style>
        .dms-lock { max-width: 420px; margin: 48px auto; }
        .dms-note { font-size: 13px; color: #64748b; }
        .dms-table select { min-width: 220px; }
        .dms-preview { white-space: pre-wrap; font-size: 12px; background: #f8fafc; padding: 12px; border-radius: 8px; }
        .dms-badge-off { background: #fee2e2; color: #991b1b; }
        .dms-search { max-width: 280px; }
        .dms-pmo-row { cursor: pointer; }
        .dms-pmo-row.is-open { background: #eff6ff; }
        .dms-products { max-height: 280px; overflow: auto; }
        .select2-container { width: 100% !important; }
        .dms-nav a { margin-right: 12px; }
    </style>
@endsection

@section('content')
    <div class="page-wrapper">
        <div class="content container-fluid">
            @component('components.page-header')
                @slot('title')
                    Sinkronisasi Manual (Developer)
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
                        <p class="dms-note">Khusus developer. Masukkan password untuk membuka mapping satuan PMO ↔ IPM.</p>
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
                    Remap satuan mengubah identitas unit di produk, stok, dan dokumen.
                    Qty tidak di-roll-up ke satuan lain. Kalau baris stok tujuan sudah ada, qty digabung.
                    Satuan PMO yang belum ada di IPM bisa dicentang <strong>Buat di IPM</strong> — insert baru, stok tidak disentuh.
                    Preview dulu sebelum Simpan.
                </div>

                <div class="row mb-3" id="dms-snapshot"></div>

                <div class="card mb-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3 gap-2 flex-wrap">
                            <div>
                                <h5 class="mb-0">Satuan dari PMO</h5>
                                <div class="dms-note" id="dms-pmo-note">Diambil langsung dari /getUnits dan /getProducts.</div>
                            </div>
                            <div class="d-flex gap-2 align-items-center">
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="dms-check-missing">Centang yang belum ada</button>
                                <input type="search" id="dms-search-pmo" class="form-control form-control-sm dms-search" placeholder="Cari satuan PMO / produk">
                            </div>
                        </div>
                        <div id="dms-pmo-error" class="alert alert-warning d-none"></div>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Satuan PMO</th>
                                        <th>ID PMO</th>
                                        <th>Default produk aktif</th>
                                        <th>Terhubung di IPM</th>
                                        <th>Buat di IPM</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody id="dms-pmo-body">
                                    <tr><td colspan="6" class="text-center text-muted py-4">Memuat dari PMO...</td></tr>
                                </tbody>
                            </table>
                        </div>
                        <div id="dms-pmo-detail" class="mt-3 d-none">
                            <div class="d-flex justify-content-between align-items-center mb-2 gap-2 flex-wrap">
                                <strong id="dms-pmo-detail-title">Produk</strong>
                                <input type="search" id="dms-search-product" class="form-control form-control-sm dms-search" placeholder="Cari nama / SKU">
                            </div>
                            <div class="table-responsive dms-products">
                                <table class="table table-sm mb-0">
                                    <thead>
                                        <tr>
                                            <th>Produk PMO</th>
                                            <th>SKU</th>
                                            <th>Ref</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody id="dms-pmo-products"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3 gap-2 flex-wrap">
                            <div>
                                <h5 class="mb-0">Mapping satuan IPM</h5>
                                <div class="dms-note">Opsi <strong>PMO</strong> menghubungkan satuan ini ke PMO. Opsi <strong>IPM</strong> menggabungkan ke satuan IPM lain yang sudah ada.</div>
                            </div>
                            <input type="search" id="dms-search-ipm" class="form-control form-control-sm dms-search" placeholder="Cari satuan IPM">
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm dms-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Satuan IPM</th>
                                        <th>PMO sekarang</th>
                                        <th>Dipakai</th>
                                        <th>Hubungkan ke</th>
                                    </tr>
                                </thead>
                                <tbody id="dms-body">
                                    <tr><td colspan="4" class="text-center text-muted py-4">Memuat...</td></tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="form-check mt-3">
                            <input class="form-check-input" type="checkbox" id="dms-deactivate" checked>
                            <label class="form-check-label" for="dms-deactivate">Nonaktifkan satuan lama setelah digabung</label>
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
    <script src="{{ asset('Custom_js/Dev/ManualSync.js') }}?v={{ filemtime(public_path('Custom_js/Dev/ManualSync.js')) }}"></script>
@endsection
