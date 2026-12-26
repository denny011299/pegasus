<?php $page = 'cash'; ?>
@extends('layout.mainlayout')
@section('custom_css')
    <link rel="stylesheet" href="{{ asset('assets/plugins/daterangepicker/daterangepicker.css') }}">
    <style>
        .daterangepicker {
            z-index: 1060 !important;
        }

        /* ═══ Filter Card — Selaras Kas Operasional (Header + Reset Kanan Atas) ═══ */
        .cash-filter-card {
            border: 1px solid #e2e8f0 !important;
            border-radius: 12px !important;
            box-shadow: 0 1px 4px rgba(15, 23, 42, 0.04) !important;
            background: #ffffff !important;
            margin-bottom: 18px !important;
            overflow: visible !important;
        }
        .cash-filter-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 13px 20px !important;
            background: #ffffff;
            border-bottom: 1px solid #f1f5f9;
            border-radius: 12px 12px 0 0;
        }
        .cash-filter-title {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            font-weight: 600;
            color: #0f172a;
            margin: 0;
        }
        .cash-filter-title-ic {
            color: #2563eb;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            flex-shrink: 0;
        }
        .cash-filter-header .btn-clear {
            height: 34px !important;
            padding: 0 13px !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 6px !important;
            border-radius: 8px !important;
            border: 1px solid #e2e8f0 !important;
            background: #ffffff !important;
            color: #475569 !important;
            font-size: 12.5px !important;
            font-weight: 500 !important;
            white-space: nowrap !important;
            box-shadow: none !important;
            transition: background-color 0.16s ease, border-color 0.16s ease, color 0.16s ease !important;
        }
        .cash-filter-header .btn-clear:hover {
            background: #eff6ff !important;
            border-color: #93c5fd !important;
            color: #1d4ed8 !important;
        }
        .cash-filter-header .btn-clear i {
            font-size: 12.5px;
            transition: transform 0.2s ease;
        }
        .cash-filter-header .btn-clear:hover i {
            transform: rotate(-45deg);
        }

        .cash-filter-card .card-body {
            padding: 16px 20px 20px !important;
        }

        .cash-filter-card .form-label {
            font-size: 12.5px !important;
            font-weight: 500 !important;
            color: #475569 !important;
            margin-bottom: 7px !important;
            display: block !important;
            line-height: 1.3 !important;
        }

        .cash-filter-card .form-select,
        .cash-filter-card .form-control {
            height: 40px !important;
            min-height: 40px !important;
            max-height: 40px !important;
            font-size: 13px !important;
            font-weight: 500 !important;
            color: #1e293b !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 8px !important;
            background-color: #ffffff !important;
            box-shadow: none !important;
            transition: border-color 0.16s ease, box-shadow 0.16s ease !important;
        }
        .cash-filter-card .form-control:hover {
            border-color: #cbd5e1 !important;
        }
        .cash-filter-card .form-select:focus,
        .cash-filter-card .form-control:focus {
            border-color: #2563eb !important;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
            outline: none !important;
        }

        /* Polished Select2 Dropdown for Status Filter */
        .cash-filter-card .select2-container {
            width: 100% !important;
        }
        .cash-filter-card .select2-container--default .select2-selection--single,
        .cash-filter-card .select2-container .select2-selection--single {
            height: 40px !important;
            min-height: 40px !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 8px !important;
            background-color: #ffffff !important;
            display: flex !important;
            align-items: center !important;
            position: relative !important;
            padding: 0 !important;
            transition: border-color 0.16s ease, box-shadow 0.16s ease !important;
        }
        .cash-filter-card .select2-container--default .select2-selection--single:hover {
            border-color: #cbd5e1 !important;
        }
        .cash-filter-card .select2-container--default.select2-container--open .select2-selection--single,
        .cash-filter-card .select2-container--default.select2-container--focus .select2-selection--single {
            border-color: #2563eb !important;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
        }
        .cash-filter-card .select2-container--default .select2-selection--single .select2-selection__placeholder {
            color: #94a3b8 !important;
            font-weight: 400 !important;
        }
        .cash-filter-card .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 38px !important;
            padding-left: 12px !important;
            padding-right: 40px !important;
            font-size: 13px !important;
            font-weight: 500 !important;
            color: #1e293b !important;
            width: 100% !important;
        }
        .cash-filter-card .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 38px !important;
            width: 24px !important;
            right: 6px !important;
            top: 0 !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
        }
        .cash-filter-card .select2-container--default .select2-selection--single .select2-selection__arrow b {
            position: static !important;
            display: inline-block !important;
            width: 6px !important;
            height: 6px !important;
            margin: -2px 0 0 0 !important;
            border: none !important;
            border-right: 1.5px solid #64748b !important;
            border-bottom: 1.5px solid #64748b !important;
            transform: rotate(45deg) !important;
            transition: transform 0.2s ease, border-color 0.2s ease !important;
        }
        .cash-filter-card .select2-container--default.select2-container--open .select2-selection--single .select2-selection__arrow b {
            transform: rotate(-135deg) !important;
            border-color: #2563eb !important;
            margin-top: 2px !important;
        }
        .select2-dropdown.cash-status-dd {
            border: 1px solid #e2e8f0 !important;
            border-radius: 12px !important;
            box-shadow: 0 14px 32px -6px rgba(15, 23, 42, 0.16), 0 4px 10px -2px rgba(15, 23, 42, 0.06) !important;
            padding: 6px !important;
            margin-top: 5px !important;
            background: #ffffff !important;
            overflow: hidden !important;
        }
        .select2-dropdown.cash-status-dd .select2-search--dropdown {
            padding: 2px 2px 6px !important;
        }
        .select2-dropdown.cash-status-dd .select2-search--dropdown .select2-search__field {
            height: 34px !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 8px !important;
            padding: 4px 11px !important;
            font-size: 12.5px !important;
            color: #1e293b !important;
            background: #f8fafc !important;
            outline: none !important;
            transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease !important;
        }
        .select2-dropdown.cash-status-dd .select2-search--dropdown .select2-search__field:focus {
            background: #ffffff !important;
            border-color: #2563eb !important;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
        }
        .select2-dropdown.cash-status-dd .select2-results__options {
            max-height: 230px !important;
            padding: 0 !important;
        }
        .select2-dropdown.cash-status-dd .select2-results__option {
            padding: 8px 11px !important;
            border-radius: 8px !important;
            font-size: 13px !important;
            font-weight: 500 !important;
            color: #334155 !important;
            margin-bottom: 2px !important;
            position: relative !important;
            transition: background-color 0.12s ease, color 0.12s ease !important;
        }
        .select2-dropdown.cash-status-dd .select2-results__option:last-child { margin-bottom: 0 !important; }
        .select2-dropdown.cash-status-dd .select2-results__option--highlighted[aria-selected] {
            background-color: #eff6ff !important;
            color: #1d4ed8 !important;
        }
        .select2-dropdown.cash-status-dd .select2-results__option[aria-selected="true"] {
            background-color: #f1f5f9 !important;
            color: #0f172a !important;
            font-weight: 600 !important;
            padding-right: 28px !important;
        }
        .select2-dropdown.cash-status-dd .select2-results__option[aria-selected="true"]::after {
            content: "✓";
            position: absolute;
            right: 11px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 12px;
            font-weight: 700;
            color: #2563eb;
        }
        .cash-st-opt {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .cash-st-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            flex-shrink: 0;
        }
        .cash-st-dot--all  { background: #94a3b8; }
        .cash-st-dot--wait { background: #f59e0b; }
        .cash-st-dot--done { background: #10b981; }
        .cash-opt-ic {
            font-size: 13.5px;
            flex-shrink: 0;
            color: #64748b;
        }
        .cash-opt-ic--manual { color: #2563eb; }
        .cash-opt-ic--admin  { color: #0284c7; }
        .cash-opt-ic--gudang { color: #6366f1; }
        .cash-opt-ic--armada { color: #059669; }
        .cash-opt-ic--sales  { color: #d97706; }
        .cash-person-wrap {
            position: relative;
            width: 100%;
        }
        .cash-person-wrap .select2-container,
        .cash-person-wrap .select2-container--open {
            position: relative;
            z-index: 1 !important;
        }
        .cash-person-ic {
            position: absolute;
            left: 11px;
            top: 50%;
            transform: translateY(-50%);
            color: #64748b;
            font-size: 13.5px;
            pointer-events: none;
            z-index: 10 !important;
            transition: color 0.16s ease;
        }
        .cash-person-wrap:focus-within .cash-person-ic {
            color: #2563eb;
        }
        .cash-person-wrap .select2-container--default .select2-selection--single .select2-selection__rendered {
            padding-left: 33px !important;
            padding-right: 46px !important;
        }
        .cash-filter-card .select2-container--default .select2-selection--single .select2-selection__placeholder {
            color: #94a3b8 !important;
            font-weight: 400 !important;
        }
        .cash-filter-card .select2-container--default .select2-selection--single .select2-selection__clear {
            position: absolute !important;
            right: 26px !important;
            top: 50% !important;
            transform: translateY(-50%) !important;
            float: none !important;
            margin: 0 !important;
            padding: 0 !important;
            width: 18px !important;
            height: 18px !important;
            line-height: 1 !important;
            border-radius: 50% !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            color: #94a3b8 !important;
            font-size: 14px !important;
            background: transparent !important;
            transition: background-color 0.14s ease, color 0.14s ease !important;
        }
        .cash-filter-card .select2-container--default .select2-selection--single .select2-selection__clear:hover {
            background-color: #fee2e2 !important;
            color: #dc2626 !important;
        }

        /* ═══ Unified Table Shell + Toolbar (Selaras Kas Operasional) ═══ */
        .cash-table-shell {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            overflow: hidden;
        }
        .cash-table-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px 16px;
            padding: 16px 24px;
            background: #ffffff;
        }
        .cash-table-search {
            flex: 1 1 240px;
            max-width: 300px;
            min-width: 0;
            min-height: 38px;
        }
        #tableCash_wrapper > .dataTables_filter {
            display: none !important;
        }
        .cash-table-search .dataTables_filter {
            margin: 0 !important;
            padding: 0 !important;
            float: none !important;
            text-align: left !important;
            width: 100%;
        }
        .cash-table-search .dataTables_filter label {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
            margin: 0 !important;
            font-size: 0;
        }
        .cash-table-search .dataTables_filter label i.fa-search {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 13px;
            pointer-events: none;
            z-index: 2;
        }
        .cash-table-search .dataTables_filter input[type="search"] {
            width: 100% !important;
            height: 38px;
            margin: 0 !important;
            padding: 6px 16px 6px 38px !important;
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            background-color: #ffffff;
            color: #1e293b;
            font-size: 13px;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .cash-table-search .dataTables_filter input[type="search"]:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .cash-table-toolbar .total-summary {
            margin-left: auto;
            flex: 0 1 auto;
            max-width: 100%;
        }
        .cash-table-toolbar .info_card {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            min-height: 38px;
            padding: 6px 14px;
            border-radius: 20px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            color: #0f172a;
            font-size: 13px;
            font-weight: 600;
            line-height: 1.3;
            white-space: nowrap;
        }
        .cash-table-toolbar .info_card .cash-summary-icon {
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: #eff6ff;
            color: #2563eb;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            flex-shrink: 0;
        }
        .cash-table-toolbar .info_card .cash-summary-label {
            color: #475569;
            font-weight: 600;
        }
        .cash-table-toolbar .info_card .cash-summary-value {
            color: #0f172a;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
        }
        @media (max-width: 767.98px) {
            .cash-table-toolbar {
                flex-direction: column;
                align-items: stretch;
                gap: 10px;
                padding: 14px 16px;
            }
            .cash-table-search {
                max-width: 100%;
                width: 100%;
                flex: 1 1 auto;
            }
            .cash-table-toolbar .total-summary {
                margin-left: 0;
                width: 100%;
            }
            .cash-table-toolbar .info_card {
                width: 100%;
                justify-content: space-between;
                white-space: normal;
            }
        }

        .cash-date-wrap {
            position: relative;
        }

        .cash-date-wrap .cash-date-icon {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #64748b;
            font-size: 14px;
            pointer-events: none;
            z-index: 2;
        }

        .cash-date-wrap #filter_date_range {
            padding-left: 36px;
            background-color: #ffffff;
            cursor: pointer;
        }

        .cash-filter-card .btn-clear {
            height: 42px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 500;
            white-space: nowrap;
        }

        /* ═══ Compact #tableCash & Detail Child Table (Sejajar dengan Header #tableCash) ═══ */
        #tableCash.table thead th {
            padding: 12px 14px !important;
            border-bottom: 1px solid #e2e8f0 !important;
        }
        #tableCash.table > tbody > tr > td {
            padding: 12px 14px !important;
            border-bottom: 1px solid #f1f5f9 !important;
        }
        #tableCash.table > tbody > tr.cash-child-row > td,
        #tableCash.table > tbody > tr > td[colspan="13"]:not(.dataTables_empty) {
            padding: 0 !important;
            background: #f8fafc !important;
            border-bottom: 1px solid #e2e8f0 !important;
        }

        /* ═══ Sticky / Freeze Kolom Aksi (Kanan) ═══ */
        #tableCash-wrap .dataTables_wrapper {
            overflow: visible !important;
        }
        #tableCash.table > thead > tr > th:last-child {
            position: sticky;
            right: 0;
            z-index: 5;
            min-width: 72px;
            background-color: #f1f5f9 !important;
            border-left: 1px solid #e2e8f0 !important;
            box-shadow: -6px 0 12px -6px rgba(15, 23, 42, 0.14);
        }
        #tableCash.table > tbody > tr > td:last-child:not([colspan]) {
            position: sticky;
            right: 0;
            z-index: 4;
            min-width: 72px;
            background-color: #ffffff !important;
            border-left: 1px solid #eef2f6 !important;
            box-shadow: -6px 0 12px -6px rgba(15, 23, 42, 0.10);
            white-space: nowrap !important;
        }
        #tableCash.table > tbody > tr:hover > td:last-child:not([colspan]) {
            background-color: #f8fafc !important;
        }
        #tableCash.table > tfoot > tr > td.cash-foot-sticky {
            position: sticky;
            right: 0;
            z-index: 4;
            background-color: #ffffff !important;
            border-left: 1px solid #eef2f6 !important;
            box-shadow: -6px 0 12px -6px rgba(15, 23, 42, 0.10);
        }
        .cash-child-wrap {
            width: 100%;
            background: #f8fafc;
        }
        .cash-child-table {
            width: 100% !important;
            margin: 0 !important;
            border-collapse: separate !important;
            border-spacing: 0 !important;
            table-layout: fixed;
            background: transparent;
        }
        #tableCash.table tbody table.cash-child-table tbody tr {
            border-bottom: 0 !important;
        }
        #tableCash.table tbody table.cash-child-table tbody td {
            padding: 6px 10px !important;
            vertical-align: middle !important;
            border-bottom: 1px solid #e9eef5 !important;
            font-size: 12.5px !important;
            line-height: 1.35 !important;
            color: #334155;
            background: transparent !important;
        }
        #tableCash.table tbody table.cash-child-table tbody tr:last-child td {
            border-bottom: 0 !important;
        }
        #tableCash.table tbody table.cash-child-table tbody td.cash-ch-sticky-pad {
            position: sticky;
            right: 0;
            z-index: 4;
            background: #ffffff !important;
            border-left: 1px solid #eef2f6 !important;
            border-bottom: 0 !important;
            box-shadow: -6px 0 12px -6px rgba(15, 23, 42, 0.10);
            padding: 0 !important;
        }
        #tableCash.table tbody table.cash-child-table tbody tr.cash-ch-total td.cash-ch-sticky-pad {
            background: #ffffff !important;
            border-top: 0 !important;
            border-bottom: 0 !important;
        }
        #tableCash.table tbody table.cash-child-table tbody td.cash-ch-date {
            white-space: nowrap !important;
            color: #64748b !important;
            font-variant-numeric: tabular-nums;
            vertical-align: middle !important;
        }
        #tableCash.table tbody table.cash-child-table tbody td.cash-ch-note {
            white-space: normal !important;
            word-break: break-word;
            overflow-wrap: anywhere;
            color: #1e293b !important;
            vertical-align: middle !important;
        }
        #tableCash.table tbody table.cash-child-table tbody td.cash-ch-money {
            text-align: right !important;
            white-space: nowrap !important;
            font-variant-numeric: tabular-nums;
            font-weight: 600;
            vertical-align: middle !important;
        }
        #tableCash.table tbody table.cash-child-table tbody td.cash-ch-money--in   { color: #15803d !important; }
        #tableCash.table tbody table.cash-child-table tbody td.cash-ch-money--out  { color: #dc2626 !important; }
        #tableCash.table tbody table.cash-child-table tbody td.cash-ch-money--out1 { color: #d97706 !important; }
        #tableCash.table tbody table.cash-child-table tbody td.cash-ch-act {
            text-align: center !important;
            white-space: nowrap !important;
            vertical-align: middle !important;
            padding-top: 4px !important;
            padding-bottom: 4px !important;
        }
        #tableCash.table tbody table.cash-child-table tbody td.cash-ch-act a.btn-action-icon {
            width: 26px !important;
            height: 26px !important;
            min-width: 26px !important;
            max-width: 26px !important;
            min-height: 26px !important;
            max-height: 26px !important;
            padding: 0 !important;
            margin: 0 !important;
            border-radius: 7px !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            font-size: 13px !important;
            line-height: 1 !important;
            vertical-align: middle !important;
        }
        #tableCash.table tbody table.cash-child-table tbody tr.cash-ch-total td {
            padding: 7px 14px !important;
            border-top: 1px solid #cbd5e1 !important;
            background: #f1f5f9 !important;
            font-weight: 700;
            color: #0f172a;
        }
        #tableCash.table tbody table.cash-child-table tbody tr.cash-ch-total td.cash-ch-note {
            text-align: right !important;
            color: #334155;
        }

        #tableCash {
            width: 100% !important;
            min-width: 1000px !important;
            border-collapse: separate !important;
            border-spacing: 0 !important;
        }

        #table td {
            white-space: normal !important;
            word-wrap: break-word;
        }

        #table td:last-child {
            white-space: nowrap !important;
        }

        #table td:last-child a {
            display: inline-flex !important;
            align-items: center;
        }

        #tableCash-wrap {
            position: relative;
            min-height: 280px;
        }

        #tableCash tbody td.col-cash-ref-stack {
            white-space: normal !important;
            line-height: 1.35;
        }

        #tableCash tbody td.col-cash-ref-stack div + div {
            margin-top: 2px;
        }

        #tableCash-wrap .dt-skeleton-head,
        #tableCash-wrap .dt-skeleton-row {
            gap: 12px;
            grid-template-columns: 3% 8% 11% 14% 12% 10% 10% 10% 7% 7% 7% 5%;
        }

        #tableCash-wrap .dt-skeleton-head {
            padding: 16px 24px;
            border-radius: 0;
        }

        #tableCash-wrap .dt-skeleton-body {
            padding: 0 24px 8px;
        }

        #tableCash-wrap:not(.is-loading) .dataTables_processing {
            display: none !important;
        }

        #tableCash-wrap.is-loading .dataTables_processing {
            display: flex !important;
        }

        #tableCash-wrap.is-loading tbody {
            opacity: 0.45;
            pointer-events: none;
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
                    Kas
                @endslot
            @endcomponent
            <!-- /Page Header -->

            <div class="card cash-filter-card">
                <div class="cash-filter-header">
                    <div class="cash-filter-title">
                        <span class="cash-filter-title-ic"><i class="fe fe-filter" aria-hidden="true"></i></span>
                        <span>Filter Kas</span>
                    </div>
                    <a href="javascript:void(0);" class="btn btn-clear">
                        <i class="fe fe-rotate-ccw" aria-hidden="true"></i>
                        <span>Reset Filter</span>
                    </a>
                </div>
                <div class="card-body">
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-sm-6 col-xl-3">
                            <label class="form-label" for="filter_date_range">Rentang Tanggal</label>
                            <div class="cash-date-wrap">
                                <i class="fe fe-calendar cash-date-icon" aria-hidden="true"></i>
                                <input type="text" id="filter_date_range" class="form-control" placeholder="Pilih rentang tanggal" autocomplete="off" readonly>
                            </div>
                        </div>
                        <div class="col-12 col-sm-6 col-xl-3">
                            <label class="form-label" for="filter_status">Status</label>
                            <select class="form-select" id="filter_status">
                                <option value="">Semua Status</option>
                                <option value="1">Menunggu Konfirmasi</option>
                                <option value="2">Diterima</option>
                            </select>
                        </div>
                        <div class="col-12 col-sm-6 col-xl-3">
                            <label class="form-label" for="filter_cash_creator">Dibuat Oleh</label>
                            <div class="cash-person-wrap">
                                <i class="fe fe-user cash-person-ic" aria-hidden="true"></i>
                                <select class="form-select" id="filter_cash_creator">
                                    <option value=""></option>
                                    @foreach ($cashCreators as $id => $name)
                                        <option value="{{ $id }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="col-12 col-sm-6 col-xl-3">
                            <label class="form-label" for="filter_cash_source">Sumber Kas</label>
                            <div class="cash-person-wrap">
                                <i class="fe fe-layers cash-person-ic" aria-hidden="true"></i>
                                <select class="form-select" id="filter_cash_source">
                                    <option value=""></option>
                                    <option value="manual">Kas Besar (Manual)</option>
                                    <option value="admin">Admin</option>
                                    <option value="gudang">Gudang</option>
                                    <option value="armada">Armada</option>
                                    <option value="sales">Sales</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Table -->
            <div class="row">
                <div class="col-sm-12">
                    <div class="card-table">
                        <div class="card-body">
                            <div class="cash-table-shell">
                                <div class="cash-table-toolbar">
                                    <div id="tableSearch" class="cash-table-search"></div>
                                    <div class="total-summary">
                                        <div class="info_card">
                                            <span class="cash-summary-icon"><i class="fe fe-dollar-sign"></i></span>
                                            <span class="cash-summary-label">Total Kas :</span>
                                            <span class="cash-summary-value" id="totalAll">Rp 0</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="table-responsive position-relative dt-pending" id="tableCash-wrap">
                                <div class="dt-skeleton" aria-hidden="true">
                                    <div class="dt-skeleton-head" style="grid-template-columns: 3% 8% 11% 12% 10% 9% 9% 9% 9% 7% 7% 7% 5%;">
                                        <span style="width:30%"></span>
                                        <span style="width:60%"></span>
                                        <span style="width:50%"></span>
                                        <span style="width:70%"></span>
                                        <span style="width:70%"></span>
                                        <span style="width:50%"></span>
                                        <span style="width:50%"></span>
                                        <span style="width:50%"></span>
                                        <span style="width:50%"></span>
                                        <span style="width:60%"></span>
                                        <span style="width:60%"></span>
                                        <span style="width:60%"></span>
                                        <span style="width:60%"></span>
                                    </div>
                                    <div class="dt-skeleton-body">
                                        @for ($i = 0; $i < 6; $i++)
                                            <div class="dt-skeleton-row" style="grid-template-columns: 3% 8% 11% 12% 10% 9% 9% 9% 9% 7% 7% 7% 5%;">
                                                <span class="skel-text" style="width:30%"></span>
                                                <span class="skel-text" style="width:70%"></span>
                                                <span class="skel-badge" style="width:70%;justify-self:center"></span>
                                                <span class="skel-text" style="width:85%"></span>
                                                <span class="skel-text" style="width:80%"></span>
                                                <span class="skel-text" style="width:70%;justify-self:end"></span>
                                                <span class="skel-text" style="width:70%;justify-self:end"></span>
                                                <span class="skel-text" style="width:70%;justify-self:end"></span>
                                                <span class="skel-text" style="width:70%;justify-self:end"></span>
                                                <span class="skel-text" style="width:70%"></span>
                                                <span class="skel-text" style="width:70%"></span>
                                                <span class="skel-text" style="width:70%"></span>
                                                <span class="skel-text" style="width:60%"></span>
                                            </div>
                                        @endfor
                                    </div>
                                </div>
                                <table class="table table-center table-hover" id="tableCash">
                                    <thead class="thead-light">
                                        <tr>
                                            <th style="width: 4%"></th>
                                            <th style="width: 9%">Tanggal</th>
                                            <th style="width: 14%" class="text-center">Status</th>
                                            <th style="width: 14%">Deskripsi</th>
                                            <th style="width: 12%">Ref</th>
                                            <th style="width: 10%" class="text-end">Masuk</th>
                                            <th style="width: 12%" class="text-end">Keluar</th>
                                            <th style="width: 12%" class="text-end">Keluar 1</th>
                                            <th style="width: 11%" class="text-end">Sisa</th>
                                            <th>Dibuat Oleh</th>
                                            <th>Diapprove/Ditolak Oleh</th>
                                            <th>Diperbarui Pada</th>
                                            <th style="width: 15%">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <td colspan="5" class="text-end fw-bold" style="text-align: right !important">Total : </td>
                                            <td class="debits text-success"></td>
                                            <td class="credits1 text-danger"></td>
                                            <td class="credits2 text-danger"></td>
                                            <td></td>
                                            <td colspan="3"></td>
                                            <td class="cash-foot-sticky"></td>
                                        </tr>
                                        <tr>
                                            <td colspan="7" class="fw-bold text-end">Sisa Kas : </td>
                                            <td class="fw-bold text-end sisa">Rp 0</td>
                                            <td></td>
                                            <td class="fw-bold text-end">Total Setoran : </td>
                                            <td class="fw-bold text-end setor pe-4">Rp 0</td>
                                            <td></td>
                                            <td class="cash-foot-sticky"></td>
                                        </tr>
                                    </tfoot>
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
    <script src="{{asset('Custom_js/Backoffice/Reports/Cash.js')}}?v={{ time() }}"></script>
@endsection