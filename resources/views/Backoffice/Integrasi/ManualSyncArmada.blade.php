<?php $page = 'manual-sync-armada'; ?>
@extends('layout.mainlayout')

@section('custom_css')
    <style>
        /* ═══ Manual Sync Armada — Clean Enterprise UX ═══ */
        .dms-top-nav {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px;
            background: #e2e8f0;
            border-radius: 10px;
            margin-bottom: 14px;
        }
        .dms-top-nav a {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 16px;
            border-radius: 7px;
            font-size: 13px;
            font-weight: 600;
            color: #475569;
            text-decoration: none;
            transition: all 0.15s ease;
        }
        .dms-top-nav a:hover { color: #0f172a; }
        .dms-top-nav a.is-active {
            background: #ffffff;
            color: #0f172a;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.1);
        }
        .dms-top-nav a.is-active i { color: #2563eb; }

        /* Calm info callout */
        .dms-callout {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 12px 16px;
            border-radius: 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-left: 3px solid #2563eb;
            color: #334155;
            font-size: 13px;
            line-height: 1.5;
            margin-bottom: 16px;
        }
        .dms-callout-ic {
            width: 28px;
            height: 28px;
            border-radius: 8px;
            background: #eff6ff;
            color: #2563eb;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            font-size: 14px;
            margin-top: 1px;
        }

        /* KPI Grid — equal 4 columns */
        #dms-snapshot {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin: 0 0 18px !important;
        }
        @media (max-width: 992px) {
            #dms-snapshot { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        .dms-kpi {
            --kpi-accent: #2563eb;
            --kpi-bg: #eff6ff;
            --kpi-ink: #2563eb;
            position: relative;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 14px 16px;
            overflow: hidden;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
        }
        .dms-kpi::before {
            content: "";
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 3px;
            background: var(--kpi-accent);
        }
        .dms-kpi--blue   { --kpi-accent: #2563eb; --kpi-bg: #eff6ff; --kpi-ink: #2563eb; }
        .dms-kpi--amber  { --kpi-accent: #f59e0b; --kpi-bg: #fffbeb; --kpi-ink: #d97706; }
        .dms-kpi--green  { --kpi-accent: #10b981; --kpi-bg: #ecfdf5; --kpi-ink: #059669; }
        .dms-kpi--indigo { --kpi-accent: #6366f1; --kpi-bg: #eef2ff; --kpi-ink: #4f46e5; }
        .dms-kpi-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 8px;
        }
        .dms-kpi-lbl {
            font-size: 12px;
            font-weight: 600;
            color: #64748b;
        }
        .dms-kpi-ic {
            width: 30px;
            height: 30px;
            border-radius: 8px;
            background: var(--kpi-bg);
            color: var(--kpi-ink);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            flex-shrink: 0;
        }
        .dms-kpi-val {
            font-size: 24px;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.1;
            font-variant-numeric: tabular-nums;
        }

        /* Section Cards */
        .dms-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
            margin-bottom: 18px;
            overflow: hidden;
        }
        .dms-card-head {
            padding: 16px 20px;
            border-bottom: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        .dms-card-title {
            font-size: 15.5px;
            font-weight: 700;
            color: #0f172a;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .dms-step-num {
            width: 22px;
            height: 22px;
            border-radius: 6px;
            background: #eff6ff;
            color: #2563eb;
            font-size: 11.5px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .dms-note { font-size: 12px; color: #64748b; line-height: 1.35; margin-top: 2px; }

        /* Toolbar: filter pills + search + action */
        .dms-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            padding: 11px 20px;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
        }
        .dms-filter-pills {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }
        .dms-pill-btn {
            height: 31px;
            padding: 0 11px;
            border-radius: 7px;
            border: 1px solid #e2e8f0;
            background: #ffffff;
            color: #475569;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .dms-pill-btn:hover { border-color: #cbd5e1; color: #0f172a; }
        .dms-pill-btn.is-active {
            background: #0f172a;
            border-color: #0f172a;
            color: #ffffff;
        }
        .dms-pill-count {
            font-size: 11px;
            font-weight: 700;
            padding: 1px 6px;
            border-radius: 999px;
            background: #f1f5f9;
            color: #475569;
            font-variant-numeric: tabular-nums;
        }
        .dms-pill-btn.is-active .dms-pill-count {
            background: rgba(255, 255, 255, 0.2);
            color: #ffffff;
        }
        .dms-toolbar-right {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .dms-search-wrap {
            position: relative;
            width: 250px;
            max-width: 100%;
        }
        .dms-search-wrap i {
            position: absolute;
            left: 10px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 13.5px;
            pointer-events: none;
        }
        .dms-search-wrap input {
            height: 33px;
            padding: 0 12px 0 32px;
            font-size: 12.5px;
            border-radius: 7px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            width: 100%;
        }
        .dms-search-wrap input:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .dms-btn-nowrap {
            height: 34px;
            padding: 0 13px;
            border-radius: 8px;
            font-size: 12.5px;
            font-weight: 600;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .dms-btn-soft {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }
        .dms-btn-soft:hover {
            background: #dbeafe;
            border-color: #93c5fd;
            color: #1e40af;
        }
        .dms-btn-ghost {
            background: #ffffff;
            color: #475569;
            border: 1px solid #cbd5e1;
        }
        .dms-btn-ghost:hover {
            background: #f8fafc;
            color: #0f172a;
            border-color: #94a3b8;
        }
        .dms-btn-primary {
            height: 36px;
            padding: 0 16px;
            background: #2563eb;
            color: #ffffff;
            border: 1px solid #2563eb;
            box-shadow: 0 2px 6px -2px rgba(37, 99, 235, 0.45);
        }
        .dms-btn-primary:hover {
            background: #1d4ed8;
            border-color: #1d4ed8;
            color: #ffffff;
        }
        .dms-map-control {
            display: flex;
            align-items: center;
            gap: 6px;
            width: 100%;
            min-width: 0;
        }
        .dms-map-select {
            flex: 1 1 auto;
            min-width: 0;
        }
        .dms-btn-unlink {
            height: 32px;
            padding: 0 10px;
            border-radius: 7px;
            border: 1px solid #fecaca;
            background: #fef2f2;
            color: #dc2626;
            font-size: 11.5px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            white-space: nowrap;
            flex-shrink: 0;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .dms-btn-unlink:hover {
            background: #fee2e2;
            border-color: #fca5a5;
            color: #b91c1c;
        }
        .dms-btn-unlink.is-active {
            background: #f1f5f9;
            border-color: #cbd5e1;
            color: #334155;
        }
        .dms-btn-unlink.is-active:hover {
            background: #e2e8f0;
            color: #0f172a;
        }

        /* Clean Tables */
        .dms-table-scroll {
            max-height: 440px;
            overflow-y: auto;
            overflow-x: auto;
        }
        .dms-table {
            font-size: 13px;
            margin: 0;
            width: 100%;
        }
        .dms-table thead th {
            position: sticky;
            top: 0;
            z-index: 5;
            background: #f8fafc !important;
            color: #64748b !important;
            font-size: 11px !important;
            font-weight: 700 !important;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 10px 12px !important;
            border-bottom: 1px solid #e2e8f0 !important;
            white-space: nowrap;
        }
        .dms-table tbody td {
            padding: 10px 12px !important;
            vertical-align: middle !important;
            border-bottom: 1px solid #f1f5f9 !important;
            color: #334155;
        }
        .dms-table tbody tr:last-child td { border-bottom: 0 !important; }
        .dms-table tbody tr:hover td { background: #fafcff; }
        .dms-table tbody tr.is-changed td { background: #eff6ff !important; }
        .dms-table tbody tr.is-unlinked td { background: #fef2f2 !important; }
        .dms-table select { min-width: 140px; }
        .dms-unlink { width: 100%; }
        .dms-armada-name { font-weight: 600; color: #0f172a; line-height: 1.3; }

        /* Badges & Code Chips */
        .dms-code-chip {
            display: inline-block;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 12px;
            font-weight: 700;
            color: #1e293b;
            background: #f1f5f9;
            padding: 2px 8px;
            border-radius: 6px;
        }
        .dms-nopol {
            display: inline-block;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 12px;
            font-weight: 600;
            color: #334155;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 2px 8px;
            border-radius: 6px;
            white-space: nowrap;
        }
        .dms-id-muted {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 11.5px;
            color: #64748b;
        }
        .dms-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 11.5px;
            font-weight: 600;
            padding: 3px 9px;
            border-radius: 999px;
            white-space: nowrap;
        }
        .dms-status-pill--linked { background: #ecfdf5; color: #047857; border: 1px solid #bbf7d0; }
        .dms-status-pill--missing { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
        .dms-badge-off {
            background: #fee2e2;
            color: #991b1b;
            font-size: 10.5px;
            font-weight: 700;
            padding: 2px 6px;
            border-radius: 5px;
            margin-left: 4px;
        }
        .dms-so-pill {
            display: inline-block;
            min-width: 34px;
            text-align: center;
            font-size: 12px;
            font-weight: 700;
            color: #334155;
            background: #f1f5f9;
            padding: 2px 8px;
            border-radius: 999px;
            font-variant-numeric: tabular-nums;
        }
        .dms-create-label {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-size: 12px;
            font-weight: 600;
            color: #1d4ed8;
            cursor: pointer;
            margin: 0;
            user-select: none;
        }
        .dms-create-label input { cursor: pointer; margin: 0; }

        /* Sticky Bottom Action Bar */
        .dms-action-bar {
            position: sticky;
            bottom: 14px;
            z-index: 100;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            padding: 12px 76px 12px 18px;
            border-radius: 12px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            box-shadow: 0 12px 30px -10px rgba(15, 23, 42, 0.18);
            margin-top: 8px;
        }
        .dms-table-scroll .select2-container {
            z-index: 1 !important;
        }
        .dms-pending-info {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 13px;
            font-weight: 600;
            color: #334155;
        }
        .dms-pending-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #94a3b8;
        }
        .dms-pending-dot.has-changes { background: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.2); }
        .dms-preview {
            white-space: pre-wrap;
            font-size: 12px;
            background: #0f172a;
            color: #e2e8f0;
            padding: 14px 16px;
            border-radius: 10px;
            max-height: 280px;
            overflow: auto;
        }
        .select2-container { width: 100% !important; }
    </style>
@endsection

@section('content')
    <div class="page-wrapper">
        <div class="content container-fluid pb-4">
            @component('components.page-header')
                @slot('title')
                    Sinkronisasi Manual Armada
                @endslot
            @endcomponent

            {{-- Nav Armada/Produk ditahan dulu: push armada dulu, produk menyusul.
            <div class="dms-top-nav" role="tablist" aria-label="Menu Sinkronisasi">
                <a href="{{ route('manualSyncArmada') }}" class="is-active">
                    <i class="fe fe-truck"></i> Armada
                </a>
                <a href="{{ route('manualSyncProduct') }}">
                    <i class="fe fe-package"></i> Produk
                </a>
            </div>
            --}}

            <div class="dms-callout">
                <span class="dms-callout-ic"><i class="fe fe-info"></i></span>
                <div>
                    <strong>Cara kerja sinkronisasi:</strong> Hubungkan armada IPM ke armada PMO untuk menulis tautan referensi tanpa mengubah PIC &amp; No Pol di IPM.
                    Untuk armada PMO yang belum terdaftar di IPM, centang <strong>Buat baru</strong> lalu klik <strong>Simpan Perubahan</strong>.
                </div>
            </div>

            <div id="dms-snapshot"></div>

            <!-- Step 1: Armada dari PMO -->
            <div class="dms-card">
                <div class="dms-card-head">
                    <div>
                        <h5 class="dms-card-title">
                            <span class="dms-step-num">1</span> Armada dari PMO
                        </h5>
                        <div class="dms-note" id="dms-pmo-note">Daftar armada langsung dari PMO. Centang yang belum ada untuk dibuat otomatis di IPM.</div>
                    </div>
                </div>
                <div class="dms-toolbar">
                    <div class="dms-filter-pills" id="dms-pmo-filters">
                        <button type="button" class="dms-pill-btn is-active" data-pmo-filter="all">
                            Semua <span class="dms-pill-count" data-pmo-count="all">0</span>
                        </button>
                        <button type="button" class="dms-pill-btn" data-pmo-filter="missing">
                            Belum di IPM <span class="dms-pill-count" data-pmo-count="missing">0</span>
                        </button>
                        <button type="button" class="dms-pill-btn" data-pmo-filter="linked">
                            Sudah Terhubung <span class="dms-pill-count" data-pmo-count="linked">0</span>
                        </button>
                    </div>
                    <div class="dms-toolbar-right">
                        <button type="button" class="dms-btn-nowrap dms-btn-soft" id="dms-check-missing">
                            <i class="fe fe-check-square"></i> Centang belum ada
                        </button>
                        <div class="dms-search-wrap">
                            <i class="fe fe-search"></i>
                            <input type="search" id="dms-search-pmo" placeholder="Cari kode, PIC, No Pol PMO...">
                        </div>
                    </div>
                </div>
                <div id="dms-pmo-error" class="alert alert-warning mx-3 mt-3 mb-0 d-none"></div>
                <div class="table-responsive dms-table-scroll">
                    <table class="table dms-table">
                        <thead>
                            <tr>
                                <th>Kode</th>
                                <th>PIC PMO</th>
                                <th>No Pol</th>
                                <th>ID PMO</th>
                                <th>Terhubung di IPM</th>
                                <th class="text-center">Buat Baru di IPM</th>
                            </tr>
                        </thead>
                        <tbody id="dms-pmo-body">
                            <tr><td colspan="6" class="text-center text-muted py-4">Memuat dari PMO...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Step 2: Mapping Armada IPM -->
            <div class="dms-card">
                <div class="dms-card-head">
                    <div>
                        <h5 class="dms-card-title">
                            <span class="dms-step-num">2</span> Mapping Armada IPM
                        </h5>
                        <div class="dms-note">Pilih armada PMO untuk menautkan baris armada IPM yang sudah ada. Nama PIC boleh berbeda.</div>
                    </div>
                </div>
                <div class="dms-toolbar">
                    <div class="dms-filter-pills" id="dms-ipm-filters">
                        <button type="button" class="dms-pill-btn is-active" data-ipm-filter="all">
                            Semua <span class="dms-pill-count" data-ipm-count="all">0</span>
                        </button>
                        <button type="button" class="dms-pill-btn" data-ipm-filter="unlinked">
                            Belum Terhubung <span class="dms-pill-count" data-ipm-count="unlinked">0</span>
                        </button>
                        <button type="button" class="dms-pill-btn" data-ipm-filter="linked">
                            Sudah Terhubung <span class="dms-pill-count" data-ipm-count="linked">0</span>
                        </button>
                    </div>
                    <div class="dms-toolbar-right">
                        <div class="dms-search-wrap">
                            <i class="fe fe-search"></i>
                            <input type="search" id="dms-search-ipm" placeholder="Cari PIC, No Pol, kode IPM...">
                        </div>
                    </div>
                </div>
                <div class="table-responsive dms-table-scroll">
                    <table class="table dms-table" id="dms-ipm-table">
                        <thead>
                            <tr>
                                <th>Armada IPM</th>
                                <th>No Pol</th>
                                <th>PMO Sekarang</th>
                                <th class="text-center" style="width: 68px;">SO</th>
                                <th style="width: 280px;">Hubungkan ke PMO</th>
                                <th class="text-center" style="width: 110px;">Lepas</th>
                            </tr>
                        </thead>
                        <tbody id="dms-body">
                            <tr><td colspan="6" class="text-center text-muted py-4">Memuat...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            @roleCan('Sinkronisasi', 'others')
                <div class="dms-action-bar">
                    <div class="dms-pending-info">
                        <span class="dms-pending-dot" id="dms-pending-dot"></span>
                        <span id="dms-pending-text">Belum ada perubahan dipilih</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="dms-btn-nowrap dms-btn-ghost d-none" id="dms-reset-changes">
                            <i class="fe fe-rotate-ccw"></i> Reset
                        </button>
                        {{--
                        <button type="button" class="dms-btn-nowrap dms-btn-ghost" id="dms-preview">
                            <i class="fe fe-eye"></i> Preview
                        </button>
                        --}}
                        <button type="button" class="dms-btn-nowrap dms-btn-primary" id="dms-apply">
                            <i class="fe fe-save"></i> Simpan Perubahan
                        </button>
                    </div>
                </div>
                {{-- <pre class="dms-preview mt-3 d-none" id="dms-preview-box"></pre> --}}
            @endroleCan
        </div>
    </div>
@endsection

@section('custom_js')
    <script>
        window.MANUAL_SYNC = {
            data: @json(url('/manualSyncArmada/data')),
            preview: @json(url('/manualSyncArmada/preview')),
            apply: @json(url('/manualSyncArmada/apply')),
        };
    </script>
    <script src="{{ asset('Custom_js/Dev/ManualSyncArmada.js') }}?v={{ filemtime(public_path('Custom_js/Dev/ManualSyncArmada.js')) }}"></script>
@endsection
