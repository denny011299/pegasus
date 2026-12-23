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
            transition: transform 0.14s ease, box-shadow 0.14s ease, border-color 0.14s ease;
        }
        .reference-kpis .dms-kpi:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 16px -8px rgba(15, 23, 42, 0.16);
            border-color: #cbd5e1;
        }
        .reference-kpis .dms-kpi.is-active {
            border-color: var(--kpi-accent);
            box-shadow: 0 0 0 2px color-mix(in srgb, var(--kpi-accent) 18%, transparent), 0 6px 16px -8px rgba(15, 23, 42, 0.14);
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
            height: 34px !important;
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
            border-color: #2563eb !important;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
        }
        .ref-filter-wrap .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 32px !important;
            padding-left: 11px !important;
            padding-right: 28px !important;
            font-size: 12.5px !important;
            font-weight: 600 !important;
            color: #1e293b !important;
        }
        .ref-filter-wrap .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 32px !important;
            right: 6px !important;
        }
        .select2-dropdown.ref-filter-dd {
            border: 1px solid #e2e8f0 !important;
            border-radius: 10px !important;
            box-shadow: 0 12px 28px -8px rgba(15, 23, 42, 0.16) !important;
            padding: 5px !important;
            margin-top: 4px;
            background: #ffffff;
            overflow: hidden;
        }
        .select2-dropdown.ref-filter-dd .select2-results__option {
            padding: 7px 10px !important;
            border-radius: 7px;
            font-size: 12.5px;
            font-weight: 500;
            color: #334155;
            margin-bottom: 2px;
            transition: background-color 0.12s ease, color 0.12s ease;
        }
        .select2-dropdown.ref-filter-dd .select2-results__option:last-child { margin-bottom: 0; }
        .select2-dropdown.ref-filter-dd .select2-results__option--highlighted[aria-selected] {
            background-color: #eff6ff !important;
            color: #1d4ed8 !important;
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
        .ref-opt-dot--ok   { background: #10b981; }
        .ref-opt-dot--wait { background: #f59e0b; }
        .ref-opt-dot--off  { background: #ef4444; }
        .ref-opt-dot--diff { background: #6366f1; }

        /* ═══ Lively Professional Mapping Table ═══ */
        #product-references .dms-map-table table { table-layout: auto; }
        #product-references .reference-table thead th {
            background: #f3f6fb !important;
            color: #1e3a5f !important;
            font-size: 11px !important;
            font-weight: 700 !important;
            letter-spacing: 0.045em;
            padding: 11px 14px !important;
            border-top: 1px solid #e2e8f0 !important;
            border-bottom: 1px solid #d8e2f0 !important;
        }
        #product-references .reference-table thead th.ref-col-ipm-start {
            border-left: 1px solid #e2e8f0;
        }
        #product-references .reference-table tbody td {
            padding: 11px 14px !important;
            vertical-align: middle !important;
            white-space: normal;
            overflow-wrap: anywhere;
            border-bottom: 1px solid #edf2f7 !important;
            background: #ffffff;
            transition: background-color 0.14s ease, border-color 0.14s ease;
        }
        #product-references .reference-table tbody td.ref-col-ipm-start {
            border-left: 1px solid #f1f5f9;
        }
        #product-references .reference-table tbody tr:nth-child(even) td {
            background: #fbfcfe;
        }
        #product-references .reference-table tbody tr:hover td {
            background: #f2f7ff !important;
        }
        #product-references .reference-table tbody tr:last-child td {
            border-bottom: 0 !important;
        }
        /* Subtle Left Status Rail per Row */
        #product-references .reference-table tbody tr.ref-row--linked td:first-child {
            box-shadow: inset 3px 0 0 #10b981;
        }
        #product-references .reference-table tbody tr.ref-row--empty td:first-child {
            box-shadow: inset 3px 0 0 #f59e0b;
        }
        #product-references .reference-table tbody tr.ref-row--warn td:first-child {
            box-shadow: inset 3px 0 0 #ef4444;
        }
        #product-references .reference-table tbody tr.ref-row--empty td {
            background: #fffdf7;
        }
        #product-references .reference-table tbody tr.ref-row--empty:hover td {
            background: #fef9ec !important;
        }

        /* Connector Column (PMO ↔ IPM) */
        .ref-conn-cell {
            text-align: center;
            padding-left: 4px !important;
            padding-right: 4px !important;
        }
        .ref-conn-ic {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
        }
        .ref-conn-ic--ok {
            background: #ecfdf5;
            color: #059669;
            border: 1px solid #bbf7d0;
        }
        .ref-conn-ic--empty {
            background: #f8fafc;
            color: #94a3b8;
            border: 1px dashed #cbd5e1;
        }

        /* SKU Monospace Chips */
        .ref-sku-stack {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 3px;
        }
        .ref-sku-code {
            display: inline-block;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 11.5px;
            font-weight: 600;
            color: #334155;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            padding: 2px 7px;
            border-radius: 5px;
            letter-spacing: 0.01em;
            line-height: 1.35;
            white-space: nowrap;
        }
        .ref-sku-code--pmo {
            background: #f0f6ff;
            border-color: #dbeafe;
            color: #1e40af;
        }
        .ref-sku-code--diff {
            background: #fffbeb;
            border-color: #fde68a;
            color: #b45309;
        }
        .ref-sku-note {
            font-size: 10.5px;
            font-weight: 600;
            color: #d97706;
            line-height: 1.2;
        }

        /* Empty Relation Interactive Slot */
        .ref-empty-slot {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 10px;
            border-radius: 7px;
            border: 1px dashed #cbd5e1;
            background: #ffffff;
            color: #64748b;
            font-size: 12px;
            font-weight: 500;
            transition: all 0.14s ease;
        }
        button.ref-empty-slot {
            cursor: pointer;
        }
        button.ref-empty-slot:hover {
            border-color: #3b82f6;
            background: #eff6ff;
            color: #1d4ed8;
        }
        .ref-empty-dash {
            font-size: 12.5px;
            color: #94a3b8;
        }
        .ref-owner-item + .ref-owner-item {
            margin-top: 8px;
            padding-top: 8px;
            border-top: 1px dashed #e2e8f0;
        }
        .ref-meta-warn {
            color: #b45309;
            font-weight: 600;
        }
        .ref-meta-off {
            color: #dc2626;
            font-weight: 600;
        }

        /* Understated, Professional Status Indicator */
        .ref-status-cell {
            display: inline-flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 2px;
        }
        .ref-status-main {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-size: 12.5px;
            font-weight: 600;
            color: #1e293b;
            line-height: 1.3;
            white-space: nowrap;
        }
        .ref-status-main--wait { color: #92400e; }
        .ref-status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            flex-shrink: 0;
        }
        .ref-status-dot--ok   { background: #10b981; box-shadow: 0 0 0 2.5px rgba(16, 185, 129, 0.16); }
        .ref-status-dot--wait { background: #f59e0b; box-shadow: 0 0 0 2.5px rgba(245, 158, 11, 0.18); }
        .ref-status-sub {
            font-size: 11px;
            font-weight: 500;
            color: #64748b;
            line-height: 1.2;
            padding-left: 14px;
            white-space: nowrap;
        }
        .ref-status-sub--off  { color: #dc2626; font-weight: 600; }
        .ref-status-sub--warn { color: #b45309; font-weight: 600; }

        /* Centered, Balanced Action Buttons */
        .ref-action-stack {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            gap: 5px;
        }
        .ref-btn-link {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #93c5fd;
        }
        .ref-btn-link:hover {
            background: #2563eb;
            border-color: #2563eb;
            color: #ffffff;
            box-shadow: 0 2px 8px -2px rgba(37, 99, 235, 0.45);
        }
        .ref-btn-unlink {
            background: #ffffff;
            color: #64748b;
            border: 1px solid #cbd5e1;
        }
        .ref-btn-unlink:hover {
            background: #fef2f2;
            border-color: #fca5a5;
            color: #dc2626;
        }
        #product-references .dms-search-wrap { width: 250px; }
        #product-references .dms-btn:disabled { opacity: .48; cursor: not-allowed; }
        #product-references .dms-card-foot {
            background: #ffffff;
            padding-right: 76px !important;
        }

        /* SweetAlert Select2 Variant Dropdown */
        .select2-dropdown.ref-variant-dd {
            border: 1px solid #cbd5e1 !important;
            border-radius: 8px !important;
            box-shadow: 0 12px 24px -8px rgba(15, 23, 42, 0.18) !important;
        }
        .select2-dropdown.ref-variant-dd .select2-results__option {
            font-size: 12.5px;
            padding: 7px 10px;
        }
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
                            <span class="dms-step-num"><i class="fe fe-database" style="font-size:12px;"></i></span>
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
                                <th style="width:26%;">Produk PMO</th>
                                <th style="width:12%;">SKU PMO</th>
                                <th style="width:36px;" class="text-center" aria-label="Relasi"></th>
                                <th style="width:25%;" class="ref-col-ipm-start">Produk &amp; Varian IPM</th>
                                <th style="width:12%;">SKU IPM</th>
                                <th style="width:13%;">Status</th>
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
@endsection

@section('custom_js')
    <script src="{{ asset('Custom_js/Dev/ManualSyncProductReferences.js') }}?v={{ filemtime(public_path('Custom_js/Dev/ManualSyncProductReferences.js')) }}"></script>
@endsection
