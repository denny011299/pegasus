<?php $page = 'cash_operational'; ?>
@extends('layout.mainlayout')
@section('custom_css')
    <link rel="stylesheet" href="{{ asset('assets/plugins/daterangepicker/daterangepicker.css') }}">
    <style>
        .daterangepicker {
            z-index: 1060 !important;
        }
        /* ═══ Filter Bar (Rapi & Sejajar Desktop / Mobile) ═══ */
        .cash-filter-card {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        }

        .cash-filter-card .card-body {
            padding: 16px 20px;
        }

        .cash-filter-card .form-label {
            font-size: 12px;
            font-weight: 600;
            color: #475569;
            margin-bottom: 6px;
            display: block;
        }

        .cash-filter-card .form-select,
        .cash-filter-card .form-control {
            height: 42px;
            font-size: 13px;
            border-color: #cbd5e1;
            border-radius: 8px;
        }

        .cash-filter-card #cashType {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            padding-right: 32px;
        }

        .cash-filter-card .form-select:focus,
        .cash-filter-card .form-control:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }

        .cash-filter-card .select2-container {
            width: 100% !important;
        }
        .cash-filter-card .select2-container--default .select2-selection--single {
            height: 42px !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 8px !important;
            background-color: #ffffff !important;
            display: flex;
            align-items: center;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .cash-filter-card .select2-container--default .select2-selection--single:hover {
            border-color: #94a3b8 !important;
        }
        .cash-filter-card .select2-container--default.select2-container--open .select2-selection--single,
        .cash-filter-card .select2-container--default.select2-container--focus .select2-selection--single {
            border-color: #2563eb !important;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
        }
        .cash-filter-card .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 40px !important;
            padding-left: 12px !important;
            padding-right: 32px !important;
            font-size: 13px;
            font-weight: 500;
            color: #1e293b;
        }
        .cash-filter-card .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 40px !important;
            right: 8px !important;
        }
        .select2-dropdown.cash-status-dd {
            border: 1px solid #cbd5e1 !important;
            border-radius: 10px !important;
            box-shadow: 0 12px 28px -8px rgba(15, 23, 42, 0.18) !important;
            padding: 5px !important;
            margin-top: 4px;
            overflow: hidden;
        }
        .select2-dropdown.cash-status-dd .select2-results__option {
            padding: 8px 10px !important;
            border-radius: 7px;
            font-size: 13px;
            font-weight: 500;
            color: #334155;
            margin-bottom: 2px;
        }
        .select2-dropdown.cash-status-dd .select2-results__option:last-child { margin-bottom: 0; }
        .select2-dropdown.cash-status-dd .select2-results__option--highlighted[aria-selected] {
            background-color: #eff6ff !important;
            color: #1d4ed8 !important;
        }
        .select2-dropdown.cash-status-dd .select2-results__option[aria-selected="true"] {
            background-color: #f1f5f9 !important;
            color: #0f172a !important;
            font-weight: 600;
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
        .cash-st-dot--rej  { background: #ef4444; }
        .cash-type-ic {
            font-size: 13.5px;
            flex-shrink: 0;
        }
        .cash-type-ic--admin  { color: #2563eb; }
        .cash-type-ic--gudang { color: #6366f1; }
        .cash-type-ic--armada { color: #059669; }
        .cash-type-ic--sales  { color: #d97706; }

        /* Precision Filter Grid: Tipe Kas lega (tidak kepotong), Clear ringkas */
        .cash-filter-grid {
            display: grid;
            grid-template-columns: minmax(220px, 1.35fr) minmax(185px, 1.1fr) minmax(185px, 1.1fr) minmax(175px, 1fr) auto;
            gap: 12px;
            align-items: end;
        }
        .cash-filter-item { min-width: 0; }
        .cash-filter-card .btn-clear {
            height: 42px;
            padding: 0 16px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 500;
            white-space: nowrap;
        }
        @media (max-width: 1120px) {
            .cash-filter-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .cash-filter-clear { grid-column: 1 / -1; }
            .cash-filter-clear .btn-clear { width: 100%; }
        }
        @media (max-width: 640px) {
            .cash-filter-grid {
                grid-template-columns: 1fr;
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

        /* ═══ Unified Table Card + Toolbar (Padding mengikuti Stock Transfer) ═══ */
        .cash-table-shell {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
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

        /* Sembunyikan filter bawaan saat masih di dalam wrapper sebelum dipindah ke #tableSearch */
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

        /* ═══ Table & Column Proportions (Padding mengikuti Stock Transfer: 14px 24px / 16px 24px) ═══ */
        .cash-table-shell #tableCash-wrap {
            border: none;
            border-radius: 0;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        #tableCash {
            width: 100% !important;
            min-width: 1240px;
        }

        #tableCash-wrap[data-cash-type="armada"] #tableCash {
            min-width: 1420px;
        }

        #tableCash thead th {
            padding: 14px 24px !important;
            white-space: nowrap;
            vertical-align: middle;
        }

        #tableCash tbody td,
        #tableCash tfoot td {
            padding: 16px 24px !important;
            white-space: normal !important;
            word-wrap: break-word;
            vertical-align: middle;
        }

        #tableCash thead th:first-child,
        #tableCash tbody td:first-child {
            padding-left: 16px !important;
            padding-right: 8px !important;
            width: 44px !important;
            text-align: center;
        }

        #tableCash tbody td.dt-control:has(i.fe) {
            cursor: pointer;
        }

        #tableCash tbody td.dt-control i.fe {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            font-size: 16px;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease, transform 0.15s ease;
        }

        #tableCash tbody td.dt-control:hover i.fe {
            background-color: rgba(37, 99, 235, 0.12);
            color: #1d4ed8 !important;
            transform: scale(1.1);
        }

        #tableCash tbody td.dt-control:active i.fe {
            transform: scale(0.95);
        }

        #tableCash tbody td.col-cash-nowrap {
            white-space: nowrap !important;
            font-variant-numeric: tabular-nums;
        }

        #tableCash td.d-flex a {
            display: inline-flex !important;
            align-items: center;
        }

        #tableCash td.d-flex {
            display: table-cell !important; /* override d-flex di td */
        }

        #tableCash td:last-child {
            white-space: nowrap !important;
        }

        #tableCash td:last-child a {
            display: inline-flex !important;
            align-items: center;
            margin-right: 4px;
        }

        /* ═══ Skeleton Loading (Menyesuaikan 10 / 11 / 12 Kolom & Padding Stock Transfer) ═══ */
        #tableCash-wrap .dt-skeleton-head {
            gap: 12px;
            padding: 16px 24px;
            border-radius: 0;
            grid-template-columns: 3% 8% 9% 10% 17% 10% 10% 9% 9% 6% 6% 3%;
        }

        #tableCash-wrap .dt-skeleton-body {
            padding: 0 24px 8px;
        }

        #tableCash-wrap .dt-skeleton-row {
            gap: 12px;
            grid-template-columns: 3% 8% 9% 10% 17% 10% 10% 9% 9% 6% 6% 3%;
        }

        #tableCash-wrap[data-cash-type="sales"] .dt-skeleton-head,
        #tableCash-wrap[data-cash-type="sales"] .dt-skeleton-row {
            grid-template-columns: 3% 9% 9% 11% 20% 11% 10% 10% 7% 7% 3%;
        }

        #tableCash-wrap[data-cash-type="sales"] .skel-col-ref-ship {
            display: none !important;
        }

        #tableCash-wrap[data-cash-type="admin"] .dt-skeleton-head,
        #tableCash-wrap[data-cash-type="admin"] .dt-skeleton-row,
        #tableCash-wrap[data-cash-type="gudang"] .dt-skeleton-head,
        #tableCash-wrap[data-cash-type="gudang"] .dt-skeleton-row {
            grid-template-columns: 3% 10% 10% 12% 24% 11% 11% 8% 8% 3%;
        }

        #tableCash-wrap[data-cash-type="admin"] .skel-col-ref-pay,
        #tableCash-wrap[data-cash-type="admin"] .skel-col-ref-ship,
        #tableCash-wrap[data-cash-type="gudang"] .skel-col-ref-pay,
        #tableCash-wrap[data-cash-type="gudang"] .skel-col-ref-ship {
            display: none !important;
        }

        /* ═══ Sticky / Freeze Kolom Actions (Kanan) ═══ */
        #tableCash-wrap .dataTables_wrapper {
            overflow: visible !important;
        }
        #tableCash {
            border-collapse: separate !important;
            border-spacing: 0 !important;
        }
        #tableCash.table > thead > tr > th {
            border-bottom: 1px solid #e2e8f0 !important;
        }
        #tableCash.table > tbody > tr > td {
            border-bottom: 1px solid #f1f5f9 !important;
        }
        #tableCash.table > thead > tr > th:last-child {
            position: sticky;
            right: 0;
            z-index: 5;
            width: 150px !important;
            min-width: 150px !important;
            max-width: 150px !important;
            box-sizing: border-box !important;
            padding-left: 14px !important;
            padding-right: 14px !important;
            text-align: center !important;
            background-color: #f1f5f9 !important;
            border-left: 1px solid #e2e8f0 !important;
            box-shadow: -6px 0 12px -6px rgba(15, 23, 42, 0.14);
        }
        #tableCash.table > tbody > tr > td:last-child:not([colspan]) {
            position: sticky;
            right: 0;
            z-index: 4;
            width: 150px !important;
            min-width: 150px !important;
            max-width: 150px !important;
            box-sizing: border-box !important;
            padding-left: 14px !important;
            padding-right: 14px !important;
            text-align: center !important;
            background-color: #ffffff !important;
            border-left: 1px solid #eef2f6 !important;
            box-shadow: -6px 0 12px -6px rgba(15, 23, 42, 0.10);
            white-space: nowrap !important;
        }
        .op-aksi-inner {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            white-space: nowrap;
        }
        #tableCash.table > tbody > tr:hover > td:last-child:not([colspan]) {
            background-color: #f8fafc !important;
        }
        #tableCash.table > tfoot > tr > td.op-foot-sticky {
            position: sticky;
            right: 0;
            z-index: 4;
            width: 150px !important;
            min-width: 150px !important;
            max-width: 150px !important;
            box-sizing: border-box !important;
            padding: 0 !important;
            background-color: #ffffff !important;
            border-left: 1px solid #eef2f6 !important;
            box-shadow: -6px 0 12px -6px rgba(15, 23, 42, 0.10);
        }

        #tableCash.table > tbody > tr > td[colspan]:not(.dataTables_empty) {
            padding: 0 !important;
            background: #f8fafc !important;
            text-align: left !important;
            border-bottom: 1px solid #e2e8f0 !important;
        }

        .op-child-wrap {
            width: 100%;
            background: #f8fafc;
        }

        .op-child-table {
            width: 100% !important;
            margin: 0 !important;
            border-collapse: separate !important;
            border-spacing: 0 !important;
            table-layout: fixed !important;
            background: transparent;
        }

        #tableCash.table tbody table.op-child-table tbody tr {
            border-bottom: 0 !important;
        }

        #tableCash.table tbody table.op-child-table tbody td {
            padding: 5px 10px !important;
            vertical-align: middle !important;
            border-bottom: 1px solid #e9eef5 !important;
            font-size: 12.5px !important;
            line-height: 1.35 !important;
            color: #334155;
            background: transparent !important;
            text-align: left !important;
        }

        #tableCash.table tbody table.op-child-table tbody tr:last-child td {
            border-bottom: 0 !important;
        }

        #tableCash.table tbody table.op-child-table tbody td.op-ch-date {
            white-space: nowrap !important;
            color: #64748b;
            font-variant-numeric: tabular-nums;
            vertical-align: top !important;
        }

        #tableCash.table tbody table.op-child-table tbody td.op-ch-note {
            white-space: normal !important;
            word-break: break-word;
            overflow-wrap: anywhere;
            color: #1e293b;
            vertical-align: top !important;
        }

        #tableCash.table tbody table.op-child-table tbody td.op-ch-money {
            text-align: right !important;
            padding-right: 24px !important;
            white-space: nowrap !important;
            font-variant-numeric: tabular-nums;
            font-weight: 500;
            vertical-align: top !important;
        }

        #tableCash.table tbody table.op-child-table tbody td.op-ch-money--in  { color: #46a57c !important; }
        #tableCash.table tbody table.op-child-table tbody td.op-ch-money--out { color: #dc727a !important; }

        #tableCash.table tbody table.op-child-table tbody tr.op-ch-total td {
            padding: 7px 10px !important;
            border-top: 1px solid #cbd5e1 !important;
            background: #f1f5f9 !important;
            font-weight: 700;
            color: #334155;
        }

        #tableCash.table tbody table.op-child-table tbody tr.op-ch-total td.op-ch-note {
            text-align: right !important;
            color: #334155;
        }

        #tableCash.table tbody table.op-child-table tbody td.op-ch-sticky-pad {
            position: sticky;
            right: 0;
            z-index: 4;
            width: 150px !important;
            min-width: 150px !important;
            max-width: 150px !important;
            box-sizing: border-box !important;
            padding: 0 !important;
            border-left: 1px solid #eef2f6 !important;
            background: #ffffff !important;
            box-shadow: -6px 0 12px -6px rgba(15, 23, 42, 0.10);
        }

        #tableCash.table tbody table.op-child-table tbody tr.op-ch-total td.op-ch-sticky-pad {
            background: #ffffff !important;
            border-top: 1px solid #e2e8f0 !important;
        }

        .child-wrapper {
            margin-left: 60px;
            max-width: 80%;
        }

        .child-item {
            display: flex;
            align-items: flex-start;
            gap: 0;
            padding: 7px 0;
            border-bottom: 1px solid #e9eef5;
            text-align: left;
            font-size: 12.5px;
            line-height: 1.4;
        }

        .child-item.fw-semibold {
            padding-top: 9px !important;
            border-top: 1px solid #cbd5e1;
            border-bottom: 0;
            color: #334155;
        }

        .child-left {
            flex: 1 1 auto;
            min-width: 0;
            padding-left: 0;
            padding-right: 12px;
            align-items: flex-start;
            text-align: left;
        }

        .child-col-in {
            flex: 0 0 var(--op-in-w, 120px);
            width: var(--op-in-w, 120px);
            text-align: right !important;
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
            font-weight: 500;
        }

        .child-col-out {
            flex: 0 0 var(--op-out-w, 130px);
            width: var(--op-out-w, 130px);
            text-align: right !important;
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
            font-weight: 500;
        }

        .child-amt-in {
            color: #46a57c !important;
        }

        .child-amt-out {
            color: #dc727a !important;
        }

        .child-item.fw-semibold .child-col-in,
        .child-item.fw-semibold .child-col-out {
            font-weight: 600;
        }

        .child-right {
            flex: 0 0 135px;
            text-align: right !important;
            padding-right: 0;
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
            font-weight: 600;
            color: #1e293b;
        }

        .child-left-total {
            flex: 1 1 auto;
            padding-left: 0;
            padding-right: 12px;
            text-align: right !important;
            color: #475569;
        }

        .left-row {
            display: flex;
            gap: 12px;
            align-items: center;
        }

        .date {
            flex: 0 0 96px;
            width: 96px;
            white-space: nowrap;
            color: #64748b;
            text-align: left;
            font-variant-numeric: tabular-nums;
        }

        .notes {
            max-width: none;
            flex: 1 1 auto;
            min-width: 0;
            white-space: normal;
            word-break: break-word;
            text-align: left;
            color: #1e293b;
        }

        body.modal-open {
            overflow: hidden !important; /* kembalikan ke default Bootstrap */
            padding-right: 0 !important; /* tapi hilangkan padding-right yang bikin geser */
        }

        #tableCash-wrap {
            position: relative;
            min-height: 280px;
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

        /* Tabel detail modal Kas Operasional: Keterangan wrap biar pas tanpa scroll horizontal; Nominal tidak boleh wrap. */
        #tableDetailArmada,
        #tableDetailSales,
        #tableDetailGudang,
        #tableDetail {
            width: 100%;
        }

        #tableDetailArmada td:nth-child(3),
        #tableDetailSales td:nth-child(3),
        #tableDetailGudang td:nth-child(3),
        #tableDetail td:nth-child(2) {
            white-space: normal !important;
            word-break: break-word;
            min-width: 160px;
        }

        #tableDetailArmada td:nth-child(4),
        #tableDetailArmada tfoot td,
        #tableDetailSales td:nth-child(4),
        #tableDetailSales tfoot td,
        #tableDetailGudang td:nth-child(4),
        #tableDetailGudang tfoot td,
        #tableDetail td:nth-child(3),
        #tableDetail tfoot td {
            white-space: nowrap !important;
        }

        #tableDetailArmada th:nth-child(4),
        #tableDetailArmada td:nth-child(4),
        #tableDetailSales th:nth-child(4),
        #tableDetailSales td:nth-child(4),
        #tableDetailGudang th:nth-child(4),
        #tableDetailGudang td:nth-child(4),
        #tableDetail th:nth-child(3),
        #tableDetail td:nth-child(3) {
            width: 1%;
            text-align: right;
        }

    </style>
@endsection
@section('content')
    @php
        $user = Session::get('user');
        $aksesKas = collect(json_decode($user->role_access ?? '[]'));

        $check = static function ($module) use ($aksesKas) {
            $found = $aksesKas->first(fn($row) => strtolower(trim($row->name ?? '')) === strtolower(trim($module)));
            if (!$found) return false;
            $perms = array_map('strtolower', (array)($found->akses ?? []));
            return in_array('view', $perms);
        };

        $isSuper = (int)($user->role_id ?? 0) === -1;
        $all     = $check('Kas Operasional');
        $admin   = $check('Kas Operasional Admin') || $check('Kas Admin');
        $gudang  = $check('Kas Operasional Gudang') || $check('Kas Gudang');
        $armada  = $check('Kas Operasional Armada') || $check('Kas Armada');
        $sales   = $check('Kas Operasional Sales') || $check('Kas Sales');
    @endphp
    <!-- Page Wrapper -->
    <div class="page-wrapper">
        <div class="content container-fluid">

            <!-- Page Header -->
            @component('components.page-header')
                @slot('title')
                    Kas Operasional
                @endslot
            @endcomponent
            <!-- /Page Header -->

            <!-- Filter Bar: Tipe Kas -> Rentang Tanggal -> Filter dinamis sesuai tipe kas -->
            <div class="card cash-filter-card mb-3">
                <div class="card-body">
                    <div class="cash-filter-grid">
                        <div class="cash-filter-item">
                            <label class="form-label" for="cashType">Tipe Kas</label>
                            <select class="form-select" id="cashType">
                                @if ($admin)
                                    <option value="admin">Kas Admin</option>
                                @endif
                                @if ($gudang)
                                    <option value="gudang">Kas Gudang</option>
                                @endif
                                @if ($armada)
                                    <option value="armada">Dompet Virtual Armada</option>
                                @endif
                                @if ($sales)
                                    <option value="sales">Dompet Virtual Sales</option>
                                @endif
                            </select>
                        </div>
                        <div class="cash-filter-item">
                            <label class="form-label" for="filter_date_range">Rentang Tanggal</label>
                            <div class="cash-date-wrap">
                                <i class="fe fe-calendar cash-date-icon" aria-hidden="true"></i>
                                <input type="text" id="filter_date_range" class="form-control" placeholder="Pilih rentang tanggal" autocomplete="off" readonly>
                            </div>
                        </div>
                        <div class="cash-filter-item filter_person">
                            <label class="form-label" for="filter_staff_id">Staff</label>
                            <select class="form-select" id="filter_staff_id"></select>
                        </div>
                        <div class="cash-filter-item">
                            <label class="form-label" for="filter_status">Status</label>
                            <select class="form-select" id="filter_status">
                                <option value="">Semua Status</option>
                                <option value="1">Sedang Diajukan</option>
                                <option value="2">Diterima</option>
                                <option value="3">Ditolak</option>
                            </select>
                        </div>
                        <div class="cash-filter-clear">
                            <a href="javascript:void(0);" class="btn btn-outline-secondary btn-clear">
                                <i class="fe fe-rotate-ccw" aria-hidden="true"></i>
                                <span>Clear</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-sm-12">
                    <div class="card-table">
                        <div class="card-body">
                            <div class="cash-table-shell">
                                <div class="cash-table-toolbar">
                                    <div id="tableSearch" class="cash-table-search"></div>
                                    <div class="total-summary" style="display:none;">
                                        <div class="info_card">
                                            <span class="cash-summary-icon"><i class="fe fe-dollar-sign"></i></span>
                                            <span class="cash-summary-label">Kas Armada :</span>
                                            <span class="cash-summary-value" id="totalArmada">-</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="table-responsive position-relative dt-pending" id="tableCash-wrap" data-cash-type="armada">
                                <div class="dt-skeleton" aria-hidden="true">
                                    <div class="dt-skeleton-head">
                                        <span style="width:45%"></span>
                                        <span style="width:70%"></span>
                                        <span style="width:65%"></span>
                                        <span style="width:70%"></span>
                                        <span style="width:75%"></span>
                                        <span class="skel-col-ref-pay" style="width:80%"></span>
                                        <span class="skel-col-ref-ship" style="width:80%"></span>
                                        <span style="width:65%;justify-self:end"></span>
                                        <span style="width:65%;justify-self:end"></span>
                                        <span style="width:75%"></span>
                                        <span style="width:80%"></span>
                                        <span style="width:70%;justify-self:center"></span>
                                    </div>
                                    <div class="dt-skeleton-body">
                                        @for ($i = 0; $i < 6; $i++)
                                            <div class="dt-skeleton-row">
                                                <span class="skel-text" style="width:45%;justify-self:center"></span>
                                                <span class="skel-text" style="width:80%"></span>
                                                <span class="skel-badge" style="width:85%"></span>
                                                <span class="skel-text" style="width:80%"></span>
                                                <span class="skel-text" style="width:90%"></span>
                                                <span class="skel-text skel-col-ref-pay" style="width:85%"></span>
                                                <span class="skel-text skel-col-ref-ship" style="width:85%"></span>
                                                <span class="skel-text" style="width:80%;justify-self:end"></span>
                                                <span class="skel-text" style="width:80%;justify-self:end"></span>
                                                <span class="skel-text" style="width:75%"></span>
                                                <span class="skel-text" style="width:75%"></span>
                                                <span class="skel-text" style="width:70%;justify-self:center"></span>
                                            </div>
                                        @endfor
                                    </div>
                                </div>
                                <table class="table table-center table-hover" id="tableCash">
                                    <thead class="thead-light">
                                        <tr id="headers">
                                            <th width="20"></th>
                                            <th>Tanggal</th>
                                            <th>Status</th>
                                            <th>Staff</th>
                                            <th>Deskripsi</th>
                                            {{-- GitHub #216: ref dokumen pembayaran API (PB/…); hanya Armada/Sales --}}
                                            <th>
                                                Ref. Pembayaran
                                                <i class="fe fe-info text-muted ms-1"
                                                   style="font-size:12px;cursor:help"
                                                   data-bs-toggle="tooltip"
                                                   data-bs-placement="top"
                                                   title="Referensi dari dokumen pembayaran Pegasus Management Order (PMO)."></i>
                                            </th>
                                            <th>
                                                Ref. Pengiriman
                                                <i class="fe fe-info text-muted ms-1"
                                                   style="font-size:12px;cursor:help"
                                                   data-bs-toggle="tooltip"
                                                   data-bs-placement="top"
                                                   title="No. Dokumen / ID Pengiriman PMO (khusus Dompet Virtual Armada)."></i>
                                            </th>
                                            <th class="text-end">Masuk</th>
                                            <th class="text-end">Keluar</th>
                                            <th>Dibuat Oleh</th>
                                            <th>Diapprove/Ditolak Oleh</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                    <tfoot>
                                        <tr>
                                            <td colspan="7" class="fw-bold">Total : </td>
                                            <td class="fw-bold text-end debits text-success">Rp 0</td>
                                            <td class="fw-bold text-end credits text-danger">Rp 0</td>
                                            <td colspan="2"></td>
                                            <td class="op-foot-sticky"></td>
                                        </tr>
                                        <tr>
                                            <td colspan="8" class="fw-bold text-end">Sisa Kas : </td>
                                            <td class="fw-bold text-end sisa">Rp 0</td>
                                            <td colspan="2"></td>
                                            <td class="op-foot-sticky"></td>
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
        var sessionUser = @json(Session::get('user'));   
    </script>
    <script src="{{asset('Custom_js/Backoffice/Reports/Cash_Operational.js')}}?v={{ time() }}"></script>
@endsection