<?php $page = 'manual-sync-product-references'; ?>
@extends('layout.mainlayout')

@section('custom_css')
    @include('Backoffice.Integrasi.ManualSyncProductStyles')
    <style>
        .reference-kpis {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 16px;
        }
        @media (max-width: 900px) {
            .reference-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        .reference-kpis .dms-kpi {
            cursor: pointer;
            transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
        }
        .reference-kpis .dms-kpi:hover {
            border-color: #94a3b8;
            box-shadow: 0 4px 12px -6px rgba(15, 23, 42, 0.14);
        }
        .reference-kpis .dms-kpi.is-active {
            border-color: #1d3b8b;
            background: #f8fbff;
            box-shadow: 0 4px 12px -6px rgba(29, 59, 139, 0.25);
        }

        /* Card Header Accent Icon (Pegasus Navy) */
        .ref-head-ic {
            width: 30px;
            height: 30px;
            border-radius: 8px;
            background: #1d3b8b;
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            flex-shrink: 0;
        }

        /* ═══ Polished Select2 Status Filter ═══ */
        .ref-filter-wrap {
            width: 215px;
            flex: 0 0 auto;
        }
        .ref-filter-wrap .select2-container {
            width: 100% !important;
        }
        .ref-filter-wrap .select2-container--default .select2-selection--single {
            height: 36px !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 8px !important;
            background-color: #ffffff !important;
            display: flex !important;
            align-items: center !important;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .ref-filter-wrap .select2-container--default .select2-selection--single:hover {
            border-color: #94a3b8 !important;
        }
        .ref-filter-wrap .select2-container--default.select2-container--open .select2-selection--single,
        .ref-filter-wrap .select2-container--default.select2-container--focus .select2-selection--single {
            border-color: #1d3b8b !important;
            box-shadow: 0 0 0 3px rgba(29, 59, 139, 0.12) !important;
        }
        .ref-filter-wrap .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 34px !important;
            padding-left: 11px !important;
            padding-right: 28px !important;
            font-size: 13px !important;
            font-weight: 600 !important;
            color: #1e293b !important;
        }
        .ref-filter-wrap .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 34px !important;
            right: 6px !important;
        }
        .select2-dropdown.ref-filter-dd {
            border: 1px solid #cbd5e1 !important;
            border-radius: 10px !important;
            box-shadow: 0 12px 28px -8px rgba(15, 23, 42, 0.18) !important;
            padding: 5px !important;
            margin-top: 4px;
            background: #ffffff;
            overflow: hidden;
        }
        .select2-dropdown.ref-filter-dd .select2-results__option {
            padding: 8px 10px !important;
            border-radius: 7px;
            font-size: 13px;
            font-weight: 500;
            color: #334155;
            margin-bottom: 2px;
            transition: background-color 0.12s ease, color 0.12s ease;
        }
        .select2-dropdown.ref-filter-dd .select2-results__option:last-child { margin-bottom: 0; }
        .select2-dropdown.ref-filter-dd .select2-results__option--highlighted[aria-selected] {
            background-color: #eff6ff !important;
            color: #1d3b8b !important;
        }
        .select2-dropdown.ref-filter-dd .select2-results__option[aria-selected="true"] {
            background-color: #f1f5f9 !important;
            color: #0f172a !important;
            font-weight: 600;
        }
        .ref-opt {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .ref-opt-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            flex-shrink: 0;
        }
        .ref-opt-dot--all  { background: #94a3b8; }
        .ref-opt-dot--ok   { background: #16a34a; }
        .ref-opt-dot--wait { background: #f59e0b; }
        .ref-opt-dot--off  { background: #dc2626; }
        .ref-opt-dot--diff { background: #2563eb; }

        /* ═══ Authentic Pegasus ERP Table ═══ */
        #product-references .dms-search-wrap { width: 255px; }
        #product-references .dms-search-wrap input { height: 36px; font-size: 13px; }
        #product-references .dms-count-chip { height: 36px; font-size: 12.5px; }
        #product-references .dms-map-table table { table-layout: auto; }
        #product-references .reference-table thead th {
            background: #eef2f9 !important;
            color: #1d3b8b !important;
            font-size: 11.5px !important;
            font-weight: 700 !important;
            letter-spacing: 0.04em;
            padding: 12px 16px !important;
            border-top: 1px solid #dce4f2 !important;
            border-bottom: 2px solid #d5e0f2 !important;
        }
        #product-references .reference-table tbody td {
            padding: 12px 16px !important;
            vertical-align: middle !important;
            white-space: normal;
            overflow-wrap: anywhere;
            border-bottom: 1px solid #eef2f6 !important;
            background: #ffffff;
            transition: background-color 0.12s ease;
        }
        #product-references .reference-table tbody tr:nth-child(even) td {
            background: #f9fbfe;
        }
        #product-references .reference-table tbody tr:hover td {
            background: #eef4ff !important;
        }
        #product-references .reference-table tbody tr:last-child td {
            border-bottom: 0 !important;
        }

        /* Crisp SKU Typography (No Cluttered Pills) */
        .ref-sku-stack {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 2px;
        }
        .ref-sku-pmo {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 12.5px;
            font-weight: 700;
            color: #1d3b8b;
            letter-spacing: 0.015em;
            line-height: 1.35;
        }
        .ref-sku-ipm {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 12.5px;
            font-weight: 600;
            color: #334155;
            letter-spacing: 0.015em;
            line-height: 1.35;
        }
        .ref-sku-ipm--diff {
            color: #c2410c;
            font-weight: 700;
        }
        .ref-sku-diff-note {
            font-size: 11px;
            font-weight: 600;
            color: #ea580c;
            line-height: 1.2;
        }

        /* Product & Owner Typography */
        .ref-prod-name {
            font-size: 13px;
            font-weight: 600;
            color: #0f172a;
            line-height: 1.35;
            word-break: break-word;
        }
        .ref-prod-meta {
            font-size: 11.5px;
            color: #64748b;
            margin-top: 2px;
            line-height: 1.3;
        }
        .ref-empty-dash {
            font-size: 12.5px;
            color: #94a3b8;
        }
        .ref-owner-item + .ref-owner-item {
            margin-top: 8px;
            padding-top: 8px;
            border-top: 1px solid #e2e8f0;
        }
        .ref-meta-warn {
            color: #b45309;
            font-weight: 600;
        }
        .ref-meta-off {
            color: #dc2626;
            font-weight: 600;
        }

        /* Compact Pegasus ERP Status Badges (Consistent with Kas / Operasional) */
        .ref-status-cell {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            gap: 4px;
        }
        .ref-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 5px;
            font-size: 11.5px;
            font-weight: 600;
            line-height: 1.2;
            white-space: nowrap;
            letter-spacing: 0.01em;
        }
        .ref-badge--linked {
            background: #16a34a;
            color: #ffffff;
        }
        .ref-badge--empty {
            background: #f59e0b;
            color: #ffffff;
        }
        .ref-status-flag {
            font-size: 11px;
            font-weight: 600;
            line-height: 1.2;
            white-space: nowrap;
        }
        .ref-status-flag--off  { color: #dc2626; }
        .ref-status-flag--warn { color: #b45309; }

        /* Crisp, Lively Centered Action Buttons */
        .ref-action-stack {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            gap: 5px;
        }
        .ref-btn-link {
            background: #2563eb;
            color: #ffffff;
            border: 1px solid #2563eb;
            box-shadow: 0 1px 3px rgba(37, 99, 235, 0.3);
        }
        .ref-btn-link:hover {
            background: #1d4ed8;
            border-color: #1d4ed8;
            color: #ffffff;
        }
        .ref-btn-unlink {
            background: #fff5f5;
            color: #dc2626;
            border: 1px solid #fecaca;
        }
        .ref-btn-unlink:hover {
            background: #dc2626;
            border-color: #dc2626;
            color: #ffffff;
        }
        #product-references .dms-search-wrap { width: 250px; }
        #product-references .dms-btn:disabled { opacity: .48; cursor: not-allowed; }
        #product-references .dms-card-foot {
            background: #ffffff;
            padding-right: 76px !important;
        }

        #ref-picker .modal-content { max-height: calc(100dvh - 4rem); }
        #ref-picker .modal-body { min-height: 0; overflow-y: auto; }
        #ref-picker .ref-choice { cursor: pointer; overflow-wrap: anywhere; }
        #ref-picker .ref-choice:has(:checked) { background: #eff6ff; border-color: #2563eb; }
        #ref-picker .ref-choice:has(:disabled) { cursor: default; background: #f8fafc; }
        #ref-picker .ref-choice:focus-within { outline: 2px solid #2563eb; outline-offset: -2px; }
        @media (max-width: 767.98px) {
            .ref-filter-wrap,
            #product-references .dms-search-wrap { width: 100%; }
        }
    </style>
@endsection

@section('content')
    <div class="page-wrapper">
        <div class="content container-fluid pb-4" id="product-references"
            data-url="{{ route('manualSyncProductReferencesData') }}"
            data-change="{{ route('manualSyncProductReferencesChange') }}"
            data-token="{{ csrf_token() }}">
            @component('components.page-header')
                @slot('title') Relasi Produk PMO – IPM @endslot
            @endcomponent

            <div class="dms-callout">
                <span class="dms-callout-ic"><i class="fe fe-info"></i></span>
                <div><strong>Untuk mengganti varian:</strong> lepaskan ref lama lalu pilih varian IPM yang masih kosong. Setiap konfirmasi langsung memperbarui ref; nama, SKU, harga, dan stok tetap.</div>
            </div>

            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <span id="reference-date" class="dms-note m-0" role="status">Memuat katalog PMO...</span>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="{{ route('manualSyncProduct') }}" class="dms-btn dms-btn-ghost"><i class="fe fe-arrow-left"></i> Sinkronisasi Manual Produk</a>
                    <button type="button" class="dms-btn dms-btn-soft" id="reference-reload"><i class="fe fe-refresh-cw"></i> Muat ulang daftar</button>
                </div>
            </div>

            <div class="reference-kpis">
                @foreach ([
                    ['total', '', 'Total produk PMO', 'blue', 'package'],
                    ['linked', 'linked', 'Terhubung', 'green', 'link'],
                    ['empty', 'empty', 'Belum terhubung', 'amber', 'link-2'],
                    ['inactive', 'inactive', 'Nonaktif / di luar katalog', 'orange', 'alert-circle'],
                ] as [$key, $filterVal, $label, $color, $icon])
                    <div class="dms-kpi dms-kpi--{{ $color }} ref-kpi-filter{{ $filterVal === '' ? ' is-active' : '' }}" data-filter="{{ $filterVal }}" role="button" tabindex="0" title="Filter: {{ $label }}">
                        <div class="dms-kpi-top">
                            <span class="dms-kpi-lbl">{{ $label }}</span>
                            <span class="dms-kpi-ic"><i class="fe fe-{{ $icon }}"></i></span>
                        </div>
                        <div id="reference-{{ $key }}" class="dms-kpi-val">
                            <span class="dms-shimmer" style="height:24px;width:44%;"></span>
                        </div>
                    </div>
                @endforeach
            </div>

            <div id="reference-error" class="alert alert-warning d-none" role="alert"></div>

            <div class="dms-card">
                <div class="dms-card-head border-bottom-0">
                    <div>
                        <h5 class="dms-card-title">
                            <span class="ref-head-ic"><i class="fe fe-database"></i></span>
                            Produk dari PMO
                        </h5>
                        <div class="dms-note">Bandingkan produk &amp; SKU PMO dengan varian IPM, lalu lepas atau hubungkan relasi.</div>
                    </div>
                    <div class="dms-toolbar-group">
                        <div class="ref-filter-wrap">
                            <select id="reference-filter" class="form-select" aria-label="Filter status">
                                <option value="">Semua status</option>
                                <option value="linked">Terhubung</option>
                                <option value="empty">Belum terhubung</option>
                                <option value="inactive">Nonaktif / luar katalog</option>
                                <option value="different">SKU berbeda</option>
                            </select>
                        </div>
                        <span class="dms-count-chip" id="reference-chip-count">—</span>
                        <div class="dms-search-wrap">
                            <i class="fe fe-search"></i>
                            <input type="search" id="reference-search" aria-label="Cari produk" placeholder="Cari nama, SKU, atau ID...">
                        </div>
                    </div>
                </div>

                <div class="table-responsive dms-map-table">
                    <table class="table dms-table reference-table">
                        <thead>
                            <tr>
                                <th style="width:27%;">Produk PMO</th>
                                <th style="width:13%;">SKU PMO</th>
                                <th style="width:26%;">Produk &amp; Varian IPM</th>
                                <th style="width:13%;">SKU IPM</th>
                                <th style="width:11%;" class="text-center">Status</th>
                                <th style="width:10%;" class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="reference-body"></tbody>
                    </table>
                </div>

                <div class="dms-card-foot">
                    <span id="reference-count" class="dms-foot-hint"></span>
                    <div class="dms-toolbar-group">
                        <button type="button" class="dms-btn dms-btn-ghost dms-btn-sm" id="reference-prev">
                            <i class="fe fe-chevron-left"></i> Sebelumnya
                        </button>
                        <button type="button" class="dms-btn dms-btn-ghost dms-btn-sm" id="reference-next">
                            Berikutnya <i class="fe fe-chevron-right"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal" id="ref-picker" tabindex="-1" aria-labelledby="ref-picker-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 id="ref-picker-title" class="modal-title">Pilih varian IPM</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="px-3 pt-3 text-break">
                    <strong id="ref-source"></strong>
                    <div id="ref-source-meta" class="small mb-2"></div>
                    <div id="ref-controls">
                        <input type="search" id="ref-query" class="form-control mb-2" aria-label="Cari varian IPM" placeholder="Cari produk, varian, SKU, atau ID IPM">
                        <div class="d-flex gap-2 mb-2" role="group" aria-label="Status varian">
                            <button type="button" class="btn btn-sm btn-outline-primary" id="ref-free"></button>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="ref-used"></button>
                        </div>
                    </div>
                </div>
                <div class="modal-body pt-1">
                    <div id="ref-options" class="list-group" role="radiogroup" aria-label="Varian IPM"></div>
                    <div id="ref-review" class="d-none text-break">
                        <div id="ref-target" class="mb-3"></div>
                        <p id="ref-warning" class="alert alert-warning"></p>
                        <p>Hanya ref yang berubah. Nama, SKU, harga, dan stok tetap.</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <span id="ref-summary" class="small me-auto text-break" aria-live="polite"></span>
                    <button type="button" class="btn btn-light" id="ref-back">Batal</button>
                    <button type="button" class="btn btn-primary" id="ref-next" disabled>Tinjau hubungan</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('custom_js')
    <script src="{{ asset('Custom_js/Dev/ManualSyncProductReferences.js') }}?v={{ filemtime(public_path('Custom_js/Dev/ManualSyncProductReferences.js')) }}"></script>
@endsection
