<?php $page = 'cash_operational'; ?>
@extends('layout.mainlayout')
@section('custom_css')
    <link rel="stylesheet" href="{{ asset('assets/plugins/daterangepicker/daterangepicker.css') }}">
    <style>
        .daterangepicker {
            z-index: 1060 !important;
        }
        /* ═══ Filter Card — Opsi 1 (Proporsi Persis Referensi List Produk) ═══ */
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
        .cash-filter-card .card-body {
            padding: 16px 20px 20px !important;
        }
        .op-filter-scope .form-label {
            display: block !important;
            font-size: 12.5px !important;
            font-weight: 500 !important;
            text-transform: none !important;
            letter-spacing: 0 !important;
            color: #475569 !important;
            margin-bottom: 7px !important;
            line-height: 1.3 !important;
        }

        /* Shared modern 40px controls matching reference */
        .op-filter-scope .form-select,
        .op-filter-scope .form-control {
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
            transition: border-color 0.16s ease, box-shadow 0.16s ease, background-color 0.16s ease !important;
        }
        .op-filter-scope .form-control:hover {
            border-color: #cbd5e1 !important;
        }
        .op-filter-scope .form-control:focus {
            border-color: #2563eb !important;
            background-color: #ffffff !important;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
            outline: none !important;
        }
        .op-filter-scope .select2-container {
            width: 100% !important;
        }
        .op-filter-scope .select2-container--default .select2-selection--single,
        .op-filter-scope .select2-container .select2-selection--single {
            height: 40px !important;
            min-height: 40px !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 8px !important;
            background-color: #ffffff !important;
            box-shadow: none !important;
            display: flex !important;
            align-items: center !important;
            position: relative !important;
            padding: 0 !important;
            transition: border-color 0.16s ease, box-shadow 0.16s ease, background-color 0.16s ease !important;
        }
        .op-filter-scope .select2-container--default .select2-selection--single:hover {
            border-color: #cbd5e1 !important;
        }
        .op-filter-scope .select2-container--default.select2-container--open .select2-selection--single,
        .op-filter-scope .select2-container--default.select2-container--focus .select2-selection--single {
            border-color: #2563eb !important;
            background-color: #ffffff !important;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
        }
        .op-filter-scope .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 38px !important;
            padding-left: 12px !important;
            padding-right: 44px !important;
            font-size: 13px !important;
            font-weight: 500 !important;
            color: #1e293b !important;
            width: 100% !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            white-space: nowrap !important;
        }
        .op-filter-scope .select2-container--default .select2-selection--single .select2-selection__placeholder {
            color: #94a3b8 !important;
            font-weight: 400 !important;
        }
        .op-filter-scope .select2-container--default .select2-selection--single .select2-selection__clear {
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
        .op-filter-scope .select2-container--default .select2-selection--single .select2-selection__clear:hover {
            background-color: #fee2e2 !important;
            color: #dc2626 !important;
        }
        .op-filter-scope .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 38px !important;
            width: 24px !important;
            right: 6px !important;
            top: 0 !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
        }
        .op-filter-scope .select2-container--default .select2-selection--single .select2-selection__arrow b {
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
        .op-filter-scope .select2-container--default.select2-container--open .select2-selection--single .select2-selection__arrow b {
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
        .op-person-wrap {
            position: relative;
            width: 100%;
        }
        .op-person-wrap .select2-container,
        .op-person-wrap .select2-container--open {
            position: relative;
            z-index: 1 !important;
        }
        .op-person-ic {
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
        .op-person-wrap:focus-within .op-person-ic {
            color: #2563eb;
        }
        .op-person-wrap .select2-container--default .select2-selection--single .select2-selection__rendered {
            padding-left: 33px !important;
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
        .cash-st-dot--rej  { background: #ef4444; }
        .cash-type-ic {
            font-size: 13.5px;
            flex-shrink: 0;
        }
        .cash-type-ic--admin  { color: #2563eb; }
        .cash-type-ic--gudang { color: #6366f1; }
        .cash-type-ic--armada { color: #059669; }
        .cash-type-ic--sales  { color: #d97706; }

        /* Adaptive Filter Grid + Header Reset Button (Proporsi Referensi) */
        .cash-filter-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            align-items: flex-end;
        }
        .cash-filter-item {
            flex: 1 1 190px;
            min-width: 0;
        }
        .cash-filter-item--type {
            flex: 1.25 1 225px;
        }
        .cash-filter-date-badge {
            position: absolute;
            left: 11px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            pointer-events: none;
            z-index: 2;
        }
        .op-filter-scope .cash-date-wrap #filter_date_range {
            padding-left: 34px !important;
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
        @media (max-width: 640px) {
            .cash-filter-header {
                padding: 10px 14px !important;
            }
            .cash-filter-card .card-body {
                padding: 12px 14px 14px !important;
            }
            .cash-filter-item,
            .cash-filter-item--type {
                flex: 1 1 100%;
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
            min-width: 1360px;
        }

        #tableCash-wrap[data-cash-type="armada"] #tableCash {
            min-width: 1540px;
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

        #tableCash tbody td.col-cash-ref-stack {
            white-space: normal !important;
            line-height: 1.35;
            font-variant-numeric: tabular-nums;
        }

        #tableCash tbody td.col-cash-ref-stack div + div {
            margin-top: 2px;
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
            grid-template-columns: 3% 7% 8% 9% 16% 9% 9% 8% 8% 8% 6% 6% 3%;
        }

        #tableCash-wrap .dt-skeleton-body {
            padding: 0 24px 8px;
        }

        #tableCash-wrap .dt-skeleton-row {
            gap: 12px;
            grid-template-columns: 3% 7% 8% 9% 16% 9% 9% 8% 8% 8% 6% 6% 3%;
        }

        #tableCash-wrap[data-cash-type="sales"] .dt-skeleton-head,
        #tableCash-wrap[data-cash-type="sales"] .dt-skeleton-row {
            grid-template-columns: 3% 7% 8% 9% 16% 9% 9% 8% 8% 8% 6% 6% 3%;
        }

        #tableCash-wrap[data-cash-type="admin"] .dt-skeleton-head,
        #tableCash-wrap[data-cash-type="admin"] .dt-skeleton-row,
        #tableCash-wrap[data-cash-type="gudang"] .dt-skeleton-head,
        #tableCash-wrap[data-cash-type="gudang"] .dt-skeleton-row {
            grid-template-columns: 3% 9% 9% 11% 21% 10% 10% 10% 7% 7% 3%;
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

        /* ═══ Modal Tambah Aktivitas Armada — Layout Modern & Semua Dropdown Rapi ═══ */
        :is(#add_cash_armada, #add_cash_sales) .armada-modal-content {
            border: none !important;
            border-radius: 16px !important;
            box-shadow: 0 24px 48px -12px rgba(15, 23, 42, 0.24) !important;
            overflow: visible !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .armada-modal-header {
            padding: 18px 24px 15px !important;
            border-bottom: 1px solid #f1f5f9 !important;
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 12px !important;
            background: #ffffff;
            border-radius: 16px 16px 0 0;
        }
        :is(#add_cash_armada, #add_cash_sales) .armada-modal-head-left {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }
        :is(#add_cash_armada, #add_cash_sales) .armada-modal-ic {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: #eff6ff;
            color: #2563eb;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 17px;
            flex-shrink: 0;
        }
        :is(#add_cash_armada, #add_cash_sales) .modal-title {
            font-size: 16.5px !important;
            font-weight: 700 !important;
            color: #0f172a !important;
            letter-spacing: -0.01em;
        }
        :is(#add_cash_armada, #add_cash_sales) .armada-modal-body {
            padding: 20px 24px 22px !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .modal-footer {
            padding: 14px 24px !important;
            background: #f8fafc !important;
            border-top: 1px solid #eef2f7 !important;
            border-radius: 0 0 16px 16px;
        }
        :is(#add_cash_armada, #add_cash_sales) .input-block label,
        :is(#add_cash_armada, #add_cash_sales) .form-label {
            font-size: 12px !important;
            font-weight: 600 !important;
            color: #475569 !important;
            margin-bottom: 6px !important;
            display: block;
        }
        :is(#add_cash_armada, #add_cash_sales) .armada-primary-row {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: flex-start;
        }
        :is(#add_cash_armada, #add_cash_sales) .armada-col-date {
            flex: 0.9 1 170px;
            min-width: 0;
        }
        :is(#add_cash_armada, #add_cash_sales) .armada-col-fleet {
            flex: 1 1 200px;
            min-width: 0;
        }
        :is(#add_cash_armada, #add_cash_sales) .armada-col-docs {
            flex: 1.35 1 235px;
            min-width: 0;
        }
        @media (max-width: 767.98px) {
            :is(#add_cash_armada, #add_cash_sales) .armada-col-date,
            :is(#add_cash_armada, #add_cash_sales) .armada-col-fleet,
            :is(#add_cash_armada, #add_cash_sales) .armada-col-docs {
                flex: 1 1 100%;
            }
        }

        /* Inputs & Input Group inside :is(#add_cash_armada, #add_cash_sales) */
        :is(#add_cash_armada, #add_cash_sales) .form-control,
        :is(#add_cash_armada, #add_cash_sales) .form-select {
            height: 40px !important;
            min-height: 40px !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 9px !important;
            font-size: 13px !important;
            font-weight: 500 !important;
            color: #0f172a !important;
            background-color: #ffffff !important;
            transition: border-color 0.16s ease, box-shadow 0.16s ease !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .form-control:hover,
        :is(#add_cash_armada, #add_cash_sales) .form-select:hover {
            border-color: #94a3b8 !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .form-control:focus,
        :is(#add_cash_armada, #add_cash_sales) .form-select:focus {
            border-color: #2563eb !important;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
            outline: none !important;
        }
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .form-select:disabled,
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .form-control:disabled {
            background-color: #f1f5f9 !important;
            border-color: #e2e8f0 !important;
            color: #64748b !important;
            cursor: not-allowed !important;
            box-shadow: none !important;
            opacity: 1 !important;
        }
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .form-select:disabled:hover,
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .form-control:disabled:hover,
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .form-select:disabled:focus,
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .form-control:disabled:focus {
            border-color: #e2e8f0 !important;
            box-shadow: none !important;
        }
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .fix-nominal:has(.form-control:disabled) .input-group-text {
            background: #f1f5f9 !important;
            border-color: #e2e8f0 !important;
            color: #94a3b8 !important;
            cursor: not-allowed !important;
        }
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales).is-view-mode .pg-popup-table-input {
            display: none !important;
        }

        /* Tombol Bukti Foto (Upload & Lihat Bukti) di semua modal Kas Operasional */
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .cash-photo-btn {
            height: 40px !important;
            padding: 0 16px !important;
            border-radius: 9px !important;
            font-size: 13px !important;
            font-weight: 600 !important;
            line-height: 1 !important;
            transition: background-color 0.16s ease, border-color 0.16s ease, color 0.16s ease, box-shadow 0.16s ease, transform 0.14s ease !important;
        }
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .cash-photo-btn .cash-photo-btn-inner {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            height: 100%;
        }
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .cash-photo-btn i {
            font-size: 15px;
            line-height: 1;
        }
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .cash-photo-btn--upload {
            background: #eff6ff !important;
            border: 1.5px dashed #93c5fd !important;
            color: #1d4ed8 !important;
        }
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .cash-photo-btn--upload:hover {
            background: #dbeafe !important;
            border-color: #2563eb !important;
            border-style: solid !important;
            color: #1e40af !important;
            box-shadow: 0 3px 10px rgba(37, 99, 235, 0.14) !important;
            transform: translateY(-1px);
        }
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .cash-photo-btn--view {
            background: #eff6ff !important;
            border: 1px solid #bfdbfe !important;
            color: #1d4ed8 !important;
        }
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .cash-photo-btn--view:hover {
            background: #2563eb !important;
            border-color: #2563eb !important;
            color: #ffffff !important;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.22) !important;
            transform: translateY(-1px);
        }
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .cash-photo-btn:active {
            transform: translateY(0) !important;
        }
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .cash-photo-btn:disabled,
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .cash-photo-btn:disabled:hover {
            background: #f1f5f9 !important;
            border: 1px solid #e2e8f0 !important;
            color: #94a3b8 !important;
            box-shadow: none !important;
            cursor: not-allowed !important;
            transform: none !important;
            opacity: 1 !important;
        }
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) :is(#check_foto, #check_foto_gudang, #check_foto_armada, #check_foto_sales) p {
            margin-bottom: 0 !important;
            font-size: 12px;
        }
        :is(#add_cash_armada, #add_cash_sales) .fix-nominal .input-group-text {
            height: 40px !important;
            border: 1px solid #cbd5e1 !important;
            border-right: none !important;
            border-radius: 9px 0 0 9px !important;
            background: #f8fafc !important;
            color: #475569 !important;
            font-size: 13px !important;
            font-weight: 600 !important;
            padding: 0 12px !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .fix-nominal .form-control {
            border-radius: 0 9px 9px 0 !important;
        }

        /* Select2 Single & Multiple inside :is(#add_cash_armada, #add_cash_sales) */
        :is(#add_cash_armada, #add_cash_sales) .select2-container {
            width: 100% !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--single {
            height: 40px !important;
            min-height: 40px !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 9px !important;
            background-color: #ffffff !important;
            display: flex !important;
            align-items: center !important;
            position: relative !important;
            padding: 0 !important;
            transition: border-color 0.16s ease, box-shadow 0.16s ease !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--single:hover {
            border-color: #94a3b8 !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--open .select2-selection--single,
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--focus .select2-selection--single {
            border-color: #2563eb !important;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 38px !important;
            padding-left: 12px !important;
            padding-right: 44px !important;
            font-size: 13px !important;
            font-weight: 500 !important;
            color: #0f172a !important;
            width: 100% !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            white-space: nowrap !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--single .select2-selection__placeholder {
            color: #94a3b8 !important;
            font-weight: 400 !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--single .select2-selection__clear {
            position: absolute !important;
            right: 28px !important;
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
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--single .select2-selection__clear:hover {
            background-color: #fee2e2 !important;
            color: #dc2626 !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 38px !important;
            width: 26px !important;
            right: 6px !important;
            top: 0 !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--single .select2-selection__arrow b {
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
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--open .select2-selection--single .select2-selection__arrow b {
            transform: rotate(-135deg) !important;
            border-color: #2563eb !important;
            margin-top: 2px !important;
        }

        /* Select2 Multiple (No. Pengiriman — 1 baris penuh, chip rapi berjejer) */
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--multiple {
            min-height: 40px !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 9px !important;
            background-color: #ffffff !important;
            padding: 5px 32px 5px 10px !important;
            position: relative !important;
            display: flex !important;
            flex-wrap: wrap !important;
            align-items: center !important;
            gap: 5px !important;
            transition: border-color 0.16s ease, box-shadow 0.16s ease !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--multiple .select2-selection__clear {
            position: absolute !important;
            right: 8px !important;
            top: 50% !important;
            transform: translateY(-50%) !important;
            margin: 0 !important;
            padding: 0 !important;
            width: 20px !important;
            height: 20px !important;
            border-radius: 50% !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            color: #94a3b8 !important;
            font-size: 15px !important;
            line-height: 1 !important;
            background: transparent !important;
            border: none !important;
            transition: background-color 0.14s ease, color 0.14s ease !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--multiple .select2-selection__clear:hover {
            background-color: #fee2e2 !important;
            color: #dc2626 !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--multiple:hover {
            border-color: #94a3b8 !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--open .select2-selection--multiple,
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--focus .select2-selection--multiple {
            border-color: #2563eb !important;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--multiple .select2-selection__rendered {
            display: flex !important;
            flex-wrap: wrap !important;
            align-items: center !important;
            gap: 4px !important;
            padding: 0 !important;
            margin: 0 !important;
            width: 100% !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--multiple .select2-selection__choice {
            background: #eff6ff !important;
            border: 1px solid #bfdbfe !important;
            color: #1d4ed8 !important;
            border-radius: 6px !important;
            padding: 2px 8px !important;
            margin: 0 !important;
            font-size: 12px !important;
            font-weight: 600 !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 5px !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
            color: #2563eb !important;
            margin: 0 !important;
            font-weight: 700 !important;
            border-right: none !important;
            padding: 0 !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover {
            color: #dc2626 !important;
            background: transparent !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--multiple .select2-search--inline {
            margin: 0 !important;
            flex: 1 1 110px !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--multiple .select2-search--inline .select2-search__field {
            margin: 0 !important;
            padding: 2px 2px !important;
            height: 28px !important;
            font-size: 13px !important;
            color: #0f172a !important;
            width: 100% !important;
        }

        /* Disabled Select2 state (single & multiple) across all Operational Cash modals */
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--disabled .select2-selection--single,
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--disabled .select2-selection--multiple,
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--disabled .select2-selection--single:hover,
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--disabled .select2-selection--multiple:hover,
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--disabled.select2-container--focus .select2-selection--single,
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--disabled.select2-container--focus .select2-selection--multiple {
            background-color: #f1f5f9 !important;
            border-color: #e2e8f0 !important;
            box-shadow: none !important;
            cursor: not-allowed !important;
        }
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--disabled .select2-selection--single .select2-selection__rendered {
            color: #64748b !important;
            padding-right: 12px !important;
            cursor: not-allowed !important;
        }
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--disabled .select2-selection--single .select2-selection__clear,
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--disabled .select2-selection--single .select2-selection__arrow,
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--disabled .select2-selection--multiple .select2-selection__clear,
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--disabled .select2-selection--multiple .select2-selection__choice__remove,
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--disabled .select2-selection--multiple .select2-search--inline {
            display: none !important;
        }
        :is(#add_cash_admin, #add_cash_gudang, #add_cash_armada, #add_cash_sales) .select2-container--default.select2-container--disabled .select2-selection--multiple .select2-selection__choice {
            background: #e2e8f0 !important;
            border-color: #cbd5e1 !important;
            color: #475569 !important;
        }

        /* Restore Bootstrap & Select2 .is-invalid / .is-invalids validation highlight */
        :is(#add_cash_armada, #add_cash_sales) .form-control.is-invalid,
        :is(#add_cash_armada, #add_cash_sales) .form-select.is-invalid,
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--single.is-invalids,
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--multiple.is-invalids,
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--single.is-invalid,
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default .select2-selection--multiple.is-invalid,
        :is(#add_cash_armada, #add_cash_sales) select.is-invalid + .select2-container--default .select2-selection--single,
        :is(#add_cash_armada, #add_cash_sales) select.is-invalid + .select2-container--default .select2-selection--multiple,
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default.is-invalid .select2-selection--single,
        :is(#add_cash_armada, #add_cash_sales) .select2-container--default.is-invalid .select2-selection--multiple {
            border-color: #dc2626 !important;
            box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.14) !important;
        }
        :is(#add_cash_armada, #add_cash_sales) .fix-nominal:has(.form-control.is-invalid) .input-group-text {
            border-color: #dc2626 !important;
            color: #dc2626 !important;
            background-color: #fef2f2 !important;
        }

        /* Modern Dropdown Panel for ALL Select2 inside :is(#add_cash_armada, #add_cash_sales) */
        .select2-dropdown.armada-modal-dd {
            border: 1px solid #e2e8f0 !important;
            border-radius: 12px !important;
            box-shadow: 0 14px 32px -6px rgba(15, 23, 42, 0.18), 0 4px 10px -2px rgba(15, 23, 42, 0.06) !important;
            padding: 6px !important;
            margin-top: 5px !important;
            background: #ffffff !important;
            overflow: hidden !important;
            z-index: 1065 !important;
        }
        .select2-dropdown.armada-modal-dd .select2-search--dropdown {
            padding: 2px 2px 6px !important;
        }
        .select2-dropdown.armada-modal-dd .select2-search--dropdown .select2-search__field {
            height: 34px !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 8px !important;
            padding: 4px 11px !important;
            font-size: 12.5px !important;
            color: #1e293b !important;
            background: #f8fafc !important;
            outline: none !important;
        }
        .select2-dropdown.armada-modal-dd .select2-search--dropdown .select2-search__field:focus {
            background: #ffffff !important;
            border-color: #2563eb !important;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
        }
        .select2-dropdown.armada-modal-dd .select2-results__options {
            max-height: 220px !important;
            padding: 0 !important;
        }
        .select2-dropdown.armada-modal-dd .select2-results__option {
            padding: 8px 11px !important;
            border-radius: 8px !important;
            font-size: 13px !important;
            font-weight: 500 !important;
            color: #334155 !important;
            margin-bottom: 2px !important;
            position: relative !important;
            transition: background-color 0.12s ease, color 0.12s ease !important;
        }
        .select2-dropdown.armada-modal-dd .select2-results__option:last-child {
            margin-bottom: 0 !important;
        }
        .select2-dropdown.armada-modal-dd .select2-results__option--highlighted[aria-selected],
        .select2-dropdown.armada-modal-dd .select2-results__option--highlighted {
            background-color: #eff6ff !important;
            color: #1d4ed8 !important;
        }
        .select2-dropdown.armada-modal-dd .select2-results__option[aria-selected="true"] {
            background-color: #f1f5f9 !important;
            color: #0f172a !important;
            font-weight: 600 !important;
            padding-right: 28px !important;
        }
        .select2-dropdown.armada-modal-dd .select2-results__option[aria-selected="true"]::after {
            content: "✓";
            position: absolute;
            right: 11px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 12px;
            font-weight: 700;
            color: #2563eb;
        }
        .select2-dropdown.armada-modal-dd .select2-results__message {
            color: #94a3b8 !important;
            font-size: 12.5px !important;
            padding: 8px 10px !important;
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

            {{-- Filter Card (Opsi 1 Modern & Eye-Catching): Header beraksen biru + Reset Filter kanan atas --}}
            <div class="card cash-filter-card op-filter-scope">
                <div class="cash-filter-header">
                    <div class="cash-filter-title">
                        <span class="cash-filter-title-ic"><i class="fe fe-filter" aria-hidden="true"></i></span>
                        <span>Filter Kas Operasional</span>
                    </div>
                    <a href="javascript:void(0);" class="btn btn-clear">
                        <i class="fe fe-rotate-ccw" aria-hidden="true"></i>
                        <span>Reset Filter</span>
                    </a>
                </div>
                <div class="card-body">
                    <div class="cash-filter-grid">
                        <div class="cash-filter-item cash-filter-item--type">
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
                                <span class="cash-filter-date-badge"><i class="fe fe-calendar" aria-hidden="true"></i></span>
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
                                            <th class="text-end">
                                                Sisa
                                                <i class="fe fe-info text-muted ms-1"
                                                   style="font-size:12px;cursor:help"
                                                   data-bs-toggle="tooltip"
                                                   data-bs-placement="top"
                                                   title="Saldo setelah transaksi Diterima. Dompet Virtual dihitung per armada / sales."></i>
                                            </th>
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
                                            <td colspan="3"></td>
                                            <td class="op-foot-sticky"></td>
                                        </tr>
                                        <tr>
                                            <td colspan="8" class="fw-bold text-end">Sisa Kas : </td>
                                            <td class="fw-bold text-end sisa">Rp 0</td>
                                            <td colspan="3"></td>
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