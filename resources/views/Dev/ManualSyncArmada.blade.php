<?php $page = 'dev-manual-sync-armada'; ?>
@extends('layout.mainlayout')

@section('custom_css')
    <style>
        .dms-lock { max-width: 420px; margin: 48px auto; }
        .dms-note { font-size: 13px; color: #64748b; }
        .dms-table select { min-width: 220px; }
        .dms-preview { white-space: pre-wrap; font-size: 12px; background: #f8fafc; padding: 12px; border-radius: 8px; }
        .dms-badge-off { background: #fee2e2; color: #991b1b; }
        .dms-search { max-width: 280px; }
        .dms-nav a { margin-right: 12px; }
        .select2-container { width: 100% !important; }
    </style>
@endsection

@section('content')
    <div class="page-wrapper">
        <div class="content container-fluid">
            @component('components.page-header')
                @slot('title')
                    Sinkronisasi Manual Armada (Developer)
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
                        <p class="dms-note">Khusus developer. Masukkan password untuk membuka mapping armada PMO ↔ IPM.</p>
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
                    Mapping ke armada IPM yang sudah ada hanya menulis <code>ref_armada_id</code> — PIC/No Pol IPM tidak diubah.
                    Armada PMO yang belum ada di IPM bisa dicentang <strong>Buat di IPM</strong>; baris baru memakai data PMO.
                    Preview dulu sebelum Simpan.
                </div>

                <div class="row mb-3" id="dms-snapshot"></div>

                <div class="card mb-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3 gap-2 flex-wrap">
                            <div>
                                <h5 class="mb-0">Armada dari PMO</h5>
                                <div class="dms-note" id="dms-pmo-note">Diambil langsung dari /getArmada.</div>
                            </div>
                            <div class="d-flex gap-2 align-items-center">
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="dms-check-missing">Centang yang belum ada</button>
                                <input type="search" id="dms-search-pmo" class="form-control form-control-sm dms-search" placeholder="Cari kode / PIC / No Pol PMO">
                            </div>
                        </div>
                        <div id="dms-pmo-error" class="alert alert-warning d-none"></div>
                        <div class="table-responsive">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Kode</th>
                                        <th>PIC PMO</th>
                                        <th>No Pol</th>
                                        <th>ID PMO</th>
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

                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3 gap-2 flex-wrap">
                            <div>
                                <h5 class="mb-0">Mapping armada IPM</h5>
                                <div class="dms-note">Opsi <strong>PMO</strong> menghubungkan armada ini ke PMO. Nama IPM boleh beda.</div>
                            </div>
                            <input type="search" id="dms-search-ipm" class="form-control form-control-sm dms-search" placeholder="Cari PIC / No Pol / kode IPM">
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm dms-table mb-0">
                                <thead>
                                    <tr>
                                        <th>Armada IPM</th>
                                        <th>No Pol</th>
                                        <th>PMO sekarang</th>
                                        <th>SO</th>
                                        <th>Hubungkan ke</th>
                                        <th>Lepas</th>
                                    </tr>
                                </thead>
                                <tbody id="dms-body">
                                    <tr><td colspan="6" class="text-center text-muted py-4">Memuat...</td></tr>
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
    <script src="{{ asset('Custom_js/Dev/ManualSyncArmada.js') }}?v={{ filemtime(public_path('Custom_js/Dev/ManualSyncArmada.js')) }}"></script>
@endsection
