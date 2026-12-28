<?php $page = 'supplies'; ?>
@extends('layout.mainlayout')
@section('custom_css')
    <style>
        #tableSupplies {
            width: 100% !important;
            min-width: 800px;
        }

        /* Badge styling untuk Jenis Bahan Mentah */
        .badge.bg-info-transparent,
        .badge-supplies-trading {
            background-color: #e0f2fe !important;
            color: #0369a1 !important;
            border: 1px solid #bae6fd !important;
            font-size: 11.5px !important;
            font-weight: 600 !important;
            padding: 5px 12px !important;
            border-radius: 50rem !important;
            letter-spacing: 0.3px !important;
            display: inline-block !important;
        }

        .badge.bg-secondary-transparent,
        .badge-supplies-supply {
            background-color: #f1f5f9 !important;
            color: #475569 !important;
            border: 1px solid #cbd5e1 !important;
            font-size: 11.5px !important;
            font-weight: 600 !important;
            padding: 5px 12px !important;
            border-radius: 50rem !important;
            letter-spacing: 0.3px !important;
            display: inline-block !important;
        }

        #tableSupplies td {
            white-space: normal !important;
            word-wrap: break-word;
            vertical-align: middle;
        }
        #tableSupplies tbody td {
            font-size: 13.5px;
            color: #1e293b;
        }
        #tableSupplies td:last-child {
            white-space: nowrap !important;
        }

        #tableSupplies td:last-child a {
            display: inline-flex !important;
            align-items: center;
        }

        #tableSupplies-wrap {
            position: relative;
        }

        #tableSupplies_wrapper .dataTables_processing {
            position: absolute !important;
            top: 0 !important;
            left: 0 !important;
            right: 0 !important;
            bottom: 0 !important;
            width: 100% !important;
            height: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            border: 0 !important;
            border-radius: 8px;
            background: rgba(255, 255, 255, 0.72) !important;
            box-shadow: none !important;
            z-index: 20;
            display: flex !important;
            align-items: center;
            justify-content: center;
            color: #1e293b;
            font-weight: 600;
            font-size: 14px;
        }

        #tableSupplies-wrap:not(.is-loading) .dataTables_processing {
            display: none !important;
        }

        #tableSupplies-wrap.is-loading .dataTables_processing {
            display: flex !important;
        }

        #tableSupplies-wrap.is-loading tbody {
            opacity: 0.45;
            pointer-events: none;
        }

        .is-invalid{
            border-color: #dc3545!important;
        }
        .is-invalids {
            border-color: #dc3545!important;
        }
        .td-supplier {
            width: 23%;
            min-width: 200px;
            overflow: hidden;
        }

        .td-supplier .input-block,
        .td-supplier #row-supplier {
            width: 100%;
            overflow: hidden;
        }

        .td-supplier .select2-container {
            width: 100% !important;
            max-width: 100% !important;
            min-width: 0 !important;
            overflow: hidden !important;
        }

        /* ❌ Hapus override display:flex di selection - ini penyebab × ke kiri */
        .td-supplier .select2-selection--single {
            overflow: hidden;
            /* Jangan tambah display:flex di sini */
        }

        .td-supplier .select2-selection__rendered {
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            white-space: nowrap !important;
            max-width: calc(100% - 50px) !important;
            display: block !important; /* ✅ Paksa block bukan flex */
        }

        /* ✅ Pastikan clear button tetap di posisi default select2 */
        .td-supplier .select2-selection__clear {
            position: absolute !important;
            right: 25px !important;
            top: 0 !important;
            bottom: 0 !important;
            transform: none !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
        }

        .td-supplier .select2-selection--single {
            position: relative !important;
        }

        .td-supplier .select2-container--default .select2-selection--single {
            height: 38px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            padding: 0;
            position: relative;
        }

        .td-supplier .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 38px !important;
            padding-left: 8px !important;
            padding-right: 40px !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            white-space: nowrap !important;
            display: block !important;
        }

        .td-supplier .select2-container--default .select2-selection--single .select2-selection__clear {
            position: absolute !important;
            right: 25px !important;
            top: 0 !important;
            bottom: 0 !important;
            transform: none !important;
            margin: 0 !important;
            line-height: 1 !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
        }

        .td-supplier .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 38px !important;
            top: 0 !important;
            right: 4px !important;
        }

        /* ==========================================================
        KHUSUS TABEL VARIASI DINAMIS (#productVariantTable)
        ========================================================== */

        #productVariantTable {
            width: 100% !important;
            table-layout: auto !important; /* Agar min-width input bisa memaksa horizontal scroll */
            border-collapse: collapse;
        }

        /* Header Styling */
        #productVariantTable thead td {
            white-space: nowrap; /* Judul kolom tidak turun ke bawah */
        }

        /* Body Cell Styling */
        #productVariantTable tbody td {
            vertical-align: middle !important;
            padding: 8px !important;
        }

        /* ❌ Hapus ini - penyebab × ke kiri */
        #productVariantTable .select2-container--default .select2-selection--single {
            height: 38px !important;
            padding: 5px;
            border: 1px solid #ced4da;
            display: flex;
            align-items: center;
        }

        /* Input Styling */
        #productVariantTable .form-control {
            min-width: 150px; /* Mencegah input menciut di layar kecil */
            height: 38px;
        }

        /* Kolom Aksi */
        #productVariantTable td:last-child {
            width: 10%;
            min-width: 80px;
            text-align: center;
        }

        .btn_delete_row {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #dc3545;
            padding: 8px;
            transition: transform 0.2s;
        }

        .btn_delete_row:hover {
            color: #a71d2a;
            transform: scale(1.1);
        }

        /* Trading Select2 di-append ke body — jangan ketutup modal (z-index 1055) */
        .select2-dropdown {
            z-index: 1065 !important;
        }
        .select2-results__options {
            max-height: 260px !important;
            overflow-y: auto !important;
        }

        /* ═══ Unified Table Toolbar + Segmented Kind Filter ═══ */
        .supplies-table-shell {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            overflow: hidden;
        }
        .supplies-table-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px 16px;
            padding: 16px 24px;
            background: #ffffff;
            border-bottom: 1px solid #f1f5f9;
        }
        .supplies-table-search {
            flex: 1 1 250px;
            max-width: 300px;
            min-width: 0;
            min-height: 38px;
        }
        #tableSupplies_wrapper > .dataTables_filter {
            display: none !important;
        }
        .supplies-table-search .dataTables_filter {
            margin: 0 !important;
            padding: 0 !important;
            float: none !important;
            text-align: left !important;
            width: 100%;
        }
        .supplies-table-search .dataTables_filter label {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
            margin: 0 !important;
            font-size: 0;
        }
        .supplies-table-search .dataTables_filter label .supplies-search-ic {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            width: 14px;
            height: 14px;
            pointer-events: none;
            z-index: 2;
            transition: color 0.18s ease;
        }
        .supplies-table-search .dataTables_filter label:focus-within .supplies-search-ic {
            color: #2563eb;
        }
        .supplies-table-search .dataTables_filter input[type="search"] {
            width: 100% !important;
            height: 38px !important;
            margin: 0 !important;
            padding: 6px 16px 6px 38px !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 20px !important;
            background-color: #f8fafc !important;
            color: #1e293b !important;
            font-size: 13px !important;
            box-shadow: none !important;
            transition: border-color 0.18s ease, box-shadow 0.18s ease, background-color 0.18s ease;
        }
        .supplies-table-search .dataTables_filter input[type="search"]:hover {
            border-color: #cbd5e1 !important;
            background-color: #ffffff !important;
        }
        .supplies-table-search .dataTables_filter input[type="search"]:focus {
            outline: none !important;
            background-color: #ffffff !important;
            border-color: #93c5fd !important;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12) !important;
        }

        /* ═══ Pastel Blue Sliding Capsule Navtab ═══ */
        .supplies-kind-tabs {
            position: relative;
            display: inline-flex;
            align-items: center;
            gap: 2px;
            padding: 3px;
            height: 38px;
            background: #f4f7fc;
            border: 1px solid #e2e9f5;
            border-radius: 20px;
            box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.03);
            margin-left: auto;
            user-select: none;
        }
        .supplies-kind-slider {
            position: absolute;
            top: 3px;
            left: 0;
            height: 30px;
            border-radius: 17px;
            background: linear-gradient(135deg, #e7f0ff 0%, #dbe8ff 100%);
            border: 1px solid #bfd5fe;
            box-shadow: 0 2px 6px -2px rgba(37, 99, 235, 0.22), inset 0 1px 0 rgba(255, 255, 255, 0.85);
            pointer-events: none;
            z-index: 1;
            opacity: 0;
            transition: transform 0.3s cubic-bezier(0.22, 1, 0.36, 1), width 0.3s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.16s ease;
        }
        .supplies-kind-tabs.has-slider .supplies-kind-slider {
            opacity: 1;
        }
        .supplies-kind-btn {
            position: relative;
            z-index: 2;
            height: 30px;
            padding: 0 15px;
            border: 0;
            border-radius: 17px;
            background: transparent;
            color: #64748b;
            font-size: 13px;
            font-weight: 500;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            cursor: pointer;
            transition: color 0.2s ease, transform 0.12s ease;
        }
        .supplies-kind-btn svg {
            width: 14px;
            height: 14px;
            opacity: 0.72;
            flex-shrink: 0;
            transition: opacity 0.2s ease, transform 0.2s ease, color 0.2s ease;
        }
        .supplies-kind-btn:not(.is-active):hover {
            color: #1e3a8a;
        }
        .supplies-kind-btn:not(.is-active):hover svg {
            opacity: 1;
            transform: translateY(-0.5px);
        }
        .supplies-kind-btn:active {
            transform: scale(0.97);
        }
        .supplies-kind-btn.is-active {
            color: #1d4ed8;
            font-weight: 600;
        }
        .supplies-kind-btn.is-active svg {
            opacity: 1;
            color: #2563eb;
        }
        .supplies-kind-tabs:not(.has-slider) .supplies-kind-btn.is-active {
            background: linear-gradient(135deg, #e7f0ff 0%, #dbe8ff 100%);
            border: 1px solid #bfd5fe;
            box-shadow: 0 2px 6px -2px rgba(37, 99, 235, 0.22);
        }
        #tableSupplies-wrap.table-responsive {
            border: 0 !important;
            border-radius: 0 !important;
        }

        /* Responsive Handling */
        @media (max-width: 767.98px) {
            .supplies-table-toolbar {
                flex-direction: column;
                align-items: stretch;
                padding: 14px 16px;
                gap: 10px;
            }
            .supplies-table-search {
                max-width: 100%;
                width: 100%;
                flex: 1 1 auto;
            }
            .supplies-kind-tabs {
                margin-left: 0;
                width: 100%;
            }
            .supplies-kind-btn {
                flex: 1 1 0;
                padding: 0 8px;
                text-align: center;
            }
            /* Container pembungkus harus ada class ini di HTML */
            .table-responsive {
                overflow-x: auto !important;
                -webkit-overflow-scrolling: touch;
            }

            /* Beri sedikit ruang antar baris di mobile */
            #productVariantTable tbody tr {
                border-bottom: 1px solid #eee;
            }
        }
    </style>
@endsection
@section('content')
    <!-- Page Wrapper -->
    <div class="page-wrapper">
        <div class="content container-fluid">

            <!-- Page Header -->
            @component('components.page-header')
                @slot('title')
                    Bahan Mentah
                @endslot
            @endcomponent
            <!-- /Page Header -->

            <!-- Search Filter -->
            @component('components.search-filter')
            @endcomponent
            <!-- /Search Filter -->

            <!-- Table -->
            <div class="row">
                <div class="col-sm-12">
                    <div class=" card-table">
                        <div class="card-body">
                            <div class="supplies-table-shell">
                                <div class="supplies-table-toolbar">
                                    <div id="suppliesTableSearch" class="supplies-table-search"></div>
                                    <div class="supplies-kind-tabs d-none" id="supplies-kind-filter" data-active-kind="" role="tablist" aria-label="Filter jenis bahan">
                                        <span class="supplies-kind-slider" aria-hidden="true"></span>
                                        <input type="hidden" id="filter_supplies_kind" value="">
                                        <button type="button" class="supplies-kind-btn is-active" data-kind="" role="tab" aria-selected="true">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                                            <span>Semua</span>
                                        </button>
                                        <button type="button" class="supplies-kind-btn" data-kind="supply" role="tab" aria-selected="false">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
                                            <span>Bahan Mentah</span>
                                        </button>
                                        <button type="button" class="supplies-kind-btn" data-kind="trading" role="tab" aria-selected="false">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg>
                                            <span>Trading</span>
                                        </button>
                                    </div>
                                </div>
                                <div class="table-responsive dt-pending" id="tableSupplies-wrap">
                                <div class="dt-skeleton" aria-hidden="true">
                                    <div class="dt-skeleton-head" style="grid-template-columns: 18% 9% 14% 18% 12% 14% 10% 10%;">
                                        <span style="width:70%"></span>
                                        <span style="width:55%"></span>
                                        <span style="width:60%"></span>
                                        <span style="width:65%"></span>
                                        <span style="width:55%"></span>
                                        <span style="width:70%"></span>
                                        <span style="width:65%"></span>
                                        <span style="width:40%;justify-self:center"></span>
                                    </div>
                                    <div class="dt-skeleton-body">
                                        @for ($i = 0; $i < 5; $i++)
                                            <div class="dt-skeleton-row" style="grid-template-columns: 18% 9% 14% 18% 12% 14% 10% 10%;">
                                                <span class="skel-text" style="width:75%"></span>
                                                <span class="skel-text" style="width:70%"></span>
                                                <span class="skel-text" style="width:70%"></span>
                                                <span class="skel-text" style="width:80%"></span>
                                                <span class="skel-text" style="width:60%"></span>
                                                <span class="skel-text" style="width:70%"></span>
                                                <div style="display:flex;align-items:center;gap:8px;">
                                                    <span class="skel-avatar"></span>
                                                    <span class="skel-text" style="width:65%"></span>
                                                </div>
                                                <div style="display:flex;align-items:center;gap:6px;justify-content:center;">
                                                    <span class="skel-btn"></span>
                                                    <span class="skel-btn"></span>
                                                </div>
                                            </div>
                                        @endfor
                                    </div>
                                </div>
                                <table class="table table-center table-hover" id="tableSupplies">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>Nama Bahan Mentah</th>
                                            <th id="th-supplies-kind">Jenis</th>
                                            <th>SKU</th>
                                            <th>Variasi</th>
                                            <th>Satuan</th>
                                            <th>Deskripsi</th>
                                            <th>Dibuat Oleh</th>
                                            <th class="no-sort">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- /Table -->

        </div>
    </div>
    <!-- /Page Wrapper -->
@endsection

@section('custom_js')
    <script>
        var public = "{{ asset('') }}";    
    </script>
    <script src="{{ asset('Custom_js/Backoffice/Product/Supplies.js') }}?v={{ time() }}"></script>
@endsection