<?php $page = 'sales_order'; ?>
@extends('layout.mainlayout')
@section('custom_css')
    <link rel="stylesheet" href="{{ asset('assets/plugins/daterangepicker/daterangepicker.css') }}">
    <style>
        /* Theme default .tab-content padding-top: 32px — tighten gap under Pengiriman/Pengembalian tabs */
        .tab-content {
            padding-top: 0px !important;
            margin-top: 10px !important;
        }
        .daterangepicker {
            z-index: 1060 !important;
        }
        .sales-order-filter .cal-icon:after,
        .customer-return-filter .cal-icon:after {
            pointer-events: none;
        }

        #add_sales_order #so_qty_input {
            text-align: center;
        }
        tr.missing-master-row > td {
            background: #fef2f2 !important;
        }
        #tableCustomerReturn tbody tr.shipment-pending-row > td {
            --bs-table-bg: #fee2e2;
            --bs-table-accent-bg: #fee2e2;
            background-color: #fee2e2 !important;
            box-shadow: inset 0 0 0 9999px rgba(254, 226, 226, 0.72) !important;
            border-bottom-color: #fecaca !important;
        }
        #tableCustomerReturn tbody tr.shipment-pending-row > td:first-child {
            box-shadow: inset 3px 0 0 #ef4444, inset 0 0 0 9999px rgba(254, 226, 226, 0.72) !important;
        }
        #tableCustomerReturn tbody tr.shipment-pending-row:hover > td {
            --bs-table-hover-bg: #fecaca;
            background-color: #fecaca !important;
            box-shadow: inset 0 0 0 9999px rgba(254, 202, 202, 0.75) !important;
        }
        #tableCustomerReturn tbody tr.shipment-pending-row:hover > td:first-child {
            box-shadow: inset 3px 0 0 #dc2626, inset 0 0 0 9999px rgba(254, 202, 202, 0.75) !important;
        }
        .shipment-pending-badge {
            display: inline-block;
            margin-top: 4px;
            padding: 2px 8px;
            border-radius: 6px;
            background: #fee2e2;
            color: #b91c1c;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }
        .missing-master-badge {
            display: inline-block;
            margin-left: 6px;
            padding: 2px 6px;
            border-radius: 6px;
            background: #fee2e2;
            color: #b91c1c;
            font-size: 11px;
            font-weight: 700;
        }

        #add_sales_order #so_unit_input {
            min-height: 38px;
        }

        /* Khusus modal Sales Order: body tabel scroll, header tetap terlihat */
        #add_sales_order .col-12.overflow-x-auto.mb-3 {
            max-height: 320px;
            overflow-y: auto;
            overflow-x: auto;
        }

        #add_sales_order .col-12.overflow-x-auto.mb-3 thead th {
            position: sticky;
            top: 0;
            z-index: 2;
            background: #dce8f6;
        }

        /* Footer modal Detail Pengiriman — tombol cetak bergaya Production Planning (.pg-btn-print--soft) */
        #add_sales_order .pg-modal-footer .btn-so-print-detail,
        #add_sales_order .pg-modal-footer .btn-so-print-shortage {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            height: 42px;
            padding: 0 18px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            line-height: 1;
            text-decoration: none;
            white-space: nowrap;
            transition: background-color 0.16s ease, border-color 0.16s ease, color 0.16s ease, box-shadow 0.16s ease, transform 0.16s ease;
        }
        #add_sales_order .pg-modal-footer .btn-so-print-detail i,
        #add_sales_order .pg-modal-footer .btn-so-print-shortage i {
            font-size: 14px;
            line-height: 1;
        }
        #add_sales_order .pg-modal-footer .btn-so-print-detail {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
            box-shadow: 0 1px 2px rgba(29, 78, 216, 0.06);
        }
        #add_sales_order .pg-modal-footer .btn-so-print-detail:hover,
        #add_sales_order .pg-modal-footer .btn-so-print-detail:focus {
            background: #dbeafe;
            border-color: #93c5fd;
            color: #1e40af;
            box-shadow: 0 4px 10px rgba(37, 99, 235, 0.14);
            transform: translateY(-1px);
        }
        #add_sales_order .pg-modal-footer .btn-so-print-detail:active {
            transform: translateY(0);
            background: #bfdbfe;
        }
        #add_sales_order .pg-modal-footer .btn-so-print-shortage {
            background: #fffbeb;
            color: #b45309;
            border: 1px solid #fde68a;
            box-shadow: 0 1px 2px rgba(180, 83, 9, 0.06);
        }
        #add_sales_order .pg-modal-footer .btn-so-print-shortage:hover,
        #add_sales_order .pg-modal-footer .btn-so-print-shortage:focus {
            background: #fef3c7;
            border-color: #fcd34d;
            color: #92400e;
            box-shadow: 0 4px 10px rgba(217, 119, 6, 0.16);
            transform: translateY(-1px);
        }
        #add_sales_order .pg-modal-footer .btn-so-print-shortage:active {
            transform: translateY(0);
            background: #fde68a;
        }

        /* Filter Card Styling — Modern & Serasi dengan Filter Kas Operasional */
        .sales-order-filter,
        .customer-return-filter {
            border: 1px solid #e2e8f0 !important;
            border-radius: 12px !important;
            background: #ffffff !important;
            box-shadow: 0 1px 4px rgba(15, 23, 42, 0.04) !important;
            margin-bottom: 18px !important;
            overflow: visible !important;
        }
        .so-filter-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 13px 20px;
            background: #ffffff;
            border-bottom: 1px solid #f1f5f9;
            border-radius: 12px 12px 0 0;
        }
        .so-filter-title {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            font-weight: 600;
            color: #0f172a;
            margin: 0;
        }
        .so-filter-title-ic {
            color: #2563eb;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            flex-shrink: 0;
        }
        .so-filter-active-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 9px;
            border-radius: 20px;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1d4ed8;
            font-size: 11.5px;
            font-weight: 600;
            line-height: 1.4;
        }
        .so-filter-reset-btn {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            gap: 6px !important;
            height: 34px !important;
            min-height: 34px !important;
            max-height: 34px !important;
            padding: 0 13px !important;
            border-radius: 8px !important;
            border: 1px solid #e2e8f0 !important;
            background: #ffffff !important;
            color: #475569 !important;
            font-size: 12.5px !important;
            font-weight: 600 !important;
            line-height: 1 !important;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease !important;
        }
        .so-filter-reset-btn:hover {
            background: #f8fafc !important;
            border-color: #cbd5e1 !important;
            color: #0f172a !important;
        }
        .so-filter-reset-btn.has-active {
            background: #eff6ff !important;
            border-color: #bfdbfe !important;
            color: #1d4ed8 !important;
        }
        .so-filter-reset-btn.has-active:hover {
            background: #dbeafe !important;
            border-color: #93c5fd !important;
            color: #1e40af !important;
        }
        .sales-order-filter .card-body,
        .customer-return-filter .card-body {
            padding: 16px 20px 20px !important;
        }
        /* Adaptive grid: kolom selalu mengisi penuh 100% (termasuk tab Dijadwalkan saat Status disembunyikan) */
        @media (min-width: 992px) {
            .sales-order-filter .card-body > .row > [class*="col-"],
            .customer-return-filter .card-body > .row > [class*="col-"] {
                flex: 1 1 0%;
                width: auto;
                max-width: none;
            }
        }
        @media (min-width: 768px) and (max-width: 991.98px) {
            .sales-order-filter .card-body > .row > [class*="col-"],
            .customer-return-filter .card-body > .row > [class*="col-"] {
                flex: 1 1 calc(50% - 16px);
                width: auto;
                max-width: none;
            }
        }
        .sales-order-filter .input-block label,
        .customer-return-filter .input-block label {
            display: block !important;
            font-size: 12.5px !important;
            font-weight: 600 !important;
            text-transform: none !important;
            letter-spacing: 0 !important;
            color: #475569 !important;
            margin-bottom: 7px !important;
            line-height: 1.3 !important;
        }
        .so-date-wrap,
        .so-creator-wrap {
            position: relative;
            width: 100%;
        }
        .so-creator-wrap > .select2-container,
        .so-creator-wrap > .select2-container--open {
            position: relative;
            z-index: 1 !important;
        }
        :is(.sales-order-filter, .customer-return-filter) .input-block > .select2-container--open {
            z-index: 1050 !important;
        }
        .so-field-ic {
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
        .so-date-wrap:focus-within .so-field-ic,
        .so-creator-wrap:focus-within .so-field-ic,
        .so-date-wrap.is-filter-active .so-field-ic,
        .so-creator-wrap.is-filter-active .so-field-ic {
            color: #2563eb;
        }
        .so-date-wrap .form-control {
            padding-left: 36px !important;
            cursor: pointer;
        }
        .sales-order-filter .form-control,
        .sales-order-filter .form-select,
        .customer-return-filter .form-control,
        .customer-return-filter .form-select {
            height: 40px !important;
            min-height: 40px !important;
            border-radius: 8px !important;
            border: 1px solid #e2e8f0 !important;
            font-size: 13px !important;
            font-weight: 500 !important;
            color: #1e293b !important;
            background-color: #ffffff !important;
            box-shadow: none !important;
            transition: border-color 0.16s ease, box-shadow 0.16s ease, background-color 0.16s ease !important;
        }
        .sales-order-filter .form-control:hover,
        .sales-order-filter .form-select:hover,
        .customer-return-filter .form-control:hover,
        .customer-return-filter .form-select:hover {
            border-color: #cbd5e1 !important;
        }
        .sales-order-filter .form-control:focus,
        .sales-order-filter .form-select:focus,
        .customer-return-filter .form-control:focus,
        .customer-return-filter .form-select:focus {
            border-color: #2563eb !important;
            background-color: #ffffff !important;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
        }

        /* Custom Modern Dropdown untuk Filter Pengiriman & Pengembalian */
        .pg-filter-dd {
            position: relative;
            width: 100%;
        }
        .sales-order-filter .input-block,
        .customer-return-filter .input-block {
            position: relative;
        }
        :is(.sales-order-filter, .customer-return-filter) .select2-container {
            width: 100% !important;
        }
        :is(.sales-order-filter, .customer-return-filter) .select2-container--default .select2-selection--single {
            height: 40px !important;
            min-height: 40px !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 8px !important;
            background-color: #ffffff !important;
            display: flex !important;
            align-items: center !important;
            transition: border-color 0.16s ease, box-shadow 0.16s ease !important;
        }
        :is(.sales-order-filter, .customer-return-filter) .select2-container--default .select2-selection--single:hover {
            border-color: #cbd5e1 !important;
        }
        :is(.sales-order-filter, .customer-return-filter) .so-creator-wrap .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 38px !important;
            padding-left: 33px !important;
            padding-right: 44px !important;
            font-size: 13px !important;
            font-weight: 500 !important;
            color: #1e293b !important;
        }
        :is(.sales-order-filter, .customer-return-filter) .select2-container--default .select2-selection--single .select2-selection__placeholder {
            color: #94a3b8 !important;
            font-weight: 400 !important;
        }
        :is(.sales-order-filter, .customer-return-filter) .select2-container--default .select2-selection--single .select2-selection__clear {
            position: absolute !important;
            right: 28px !important;
            top: 50% !important;
            transform: translateY(-50%) !important;
            float: none !important;
            margin: 0 !important;
            padding: 0 !important;
            width: 18px !important;
            height: 18px !important;
            border-radius: 50% !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            color: #94a3b8 !important;
            font-size: 14px !important;
            line-height: 1 !important;
            background: transparent !important;
            transition: background-color 0.14s ease, color 0.14s ease !important;
        }
        :is(.sales-order-filter, .customer-return-filter) .select2-container--default .select2-selection--single .select2-selection__clear:hover {
            background-color: #fee2e2 !important;
            color: #dc2626 !important;
        }
        :is(.sales-order-filter, .customer-return-filter) .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 38px !important;
            width: 26px !important;
            right: 6px !important;
            top: 0 !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
        }
        :is(.sales-order-filter, .customer-return-filter) .select2-container--default .select2-selection--single .select2-selection__arrow b {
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
        :is(.sales-order-filter, .customer-return-filter) .select2-container--default.select2-container--open .select2-selection--single .select2-selection__arrow b {
            transform: rotate(-135deg) !important;
            border-color: #2563eb !important;
            margin-top: 2px !important;
        }
        :is(.sales-order-filter, .customer-return-filter) .select2-container--default.select2-container--open .select2-selection--single {
            border-color: #2563eb !important;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
        }
        .select2-dropdown.so-filter-dd,
        :is(.sales-order-filter, .customer-return-filter) .select2-dropdown {
            border: 1px solid #e2e8f0 !important;
            border-radius: 12px !important;
            box-shadow: 0 14px 32px -6px rgba(15, 23, 42, 0.16), 0 4px 10px -2px rgba(15, 23, 42, 0.06) !important;
            padding: 6px !important;
            margin-top: 5px !important;
            background: #ffffff !important;
            overflow: hidden !important;
            z-index: 1050 !important;
        }
        .select2-dropdown.so-filter-dd .select2-search--dropdown,
        :is(.sales-order-filter, .customer-return-filter) .select2-dropdown .select2-search--dropdown {
            padding: 2px 2px 6px !important;
        }
        .select2-dropdown.so-filter-dd .select2-search--dropdown .select2-search__field,
        :is(.sales-order-filter, .customer-return-filter) .select2-dropdown .select2-search--dropdown .select2-search__field {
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
        .select2-dropdown.so-filter-dd .select2-search--dropdown .select2-search__field:focus,
        :is(.sales-order-filter, .customer-return-filter) .select2-dropdown .select2-search--dropdown .select2-search__field:focus {
            background: #ffffff !important;
            border-color: #2563eb !important;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
        }
        .select2-dropdown.so-filter-dd .select2-results__options,
        :is(.sales-order-filter, .customer-return-filter) .select2-dropdown .select2-results__options {
            max-height: 230px !important;
            padding: 0 !important;
        }
        .select2-dropdown.so-filter-dd .select2-results__options::-webkit-scrollbar,
        :is(.sales-order-filter, .customer-return-filter) .select2-dropdown .select2-results__options::-webkit-scrollbar {
            width: 6px;
        }
        .select2-dropdown.so-filter-dd .select2-results__options::-webkit-scrollbar-track,
        :is(.sales-order-filter, .customer-return-filter) .select2-dropdown .select2-results__options::-webkit-scrollbar-track {
            background: transparent;
        }
        .select2-dropdown.so-filter-dd .select2-results__options::-webkit-scrollbar-thumb,
        :is(.sales-order-filter, .customer-return-filter) .select2-dropdown .select2-results__options::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 6px;
        }
        .select2-dropdown.so-filter-dd .select2-results__options::-webkit-scrollbar-thumb:hover,
        :is(.sales-order-filter, .customer-return-filter) .select2-dropdown .select2-results__options::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }
        .select2-dropdown.so-filter-dd .select2-results__option,
        :is(.sales-order-filter, .customer-return-filter) .select2-dropdown .select2-results__option {
            padding: 8px 11px !important;
            border-radius: 8px !important;
            font-size: 13px !important;
            font-weight: 500 !important;
            color: #334155 !important;
            margin-bottom: 2px !important;
            position: relative !important;
            transition: background-color 0.12s ease, color 0.12s ease !important;
        }
        .select2-dropdown.so-filter-dd .select2-results__option:last-child,
        :is(.sales-order-filter, .customer-return-filter) .select2-dropdown .select2-results__option:last-child {
            margin-bottom: 0 !important;
        }
        .select2-dropdown.so-filter-dd .select2-results__option--highlighted[aria-selected],
        .select2-dropdown.so-filter-dd .select2-results__option--highlighted,
        :is(.sales-order-filter, .customer-return-filter) .select2-dropdown .select2-results__option--highlighted[aria-selected] {
            background-color: #eff6ff !important;
            color: #1d4ed8 !important;
        }
        .select2-dropdown.so-filter-dd .select2-results__option[aria-selected="true"],
        :is(.sales-order-filter, .customer-return-filter) .select2-dropdown .select2-results__option[aria-selected="true"] {
            background-color: #f1f5f9 !important;
            color: #0f172a !important;
            font-weight: 600 !important;
            padding-right: 28px !important;
        }
        .select2-dropdown.so-filter-dd .select2-results__option[aria-selected="true"]::after,
        :is(.sales-order-filter, .customer-return-filter) .select2-dropdown .select2-results__option[aria-selected="true"]::after {
            content: "✓";
            position: absolute;
            right: 11px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 12px;
            font-weight: 700;
            color: #2563eb;
        }
        .so-date-wrap.is-filter-active .form-control,
        .pg-filter-dd.is-filter-active .pg-filter-dd-trigger,
        .so-creator-wrap.is-filter-active .select2-container--default .select2-selection--single {
            border-color: #93c5fd !important;
            background-color: #f8fbff !important;
        }
        .pg-filter-dd-trigger {
            width: 100%;
            height: 40px;
            padding: 0 12px 0 13px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #ffffff;
            color: #1e293b;
            font-size: 13px;
            font-weight: 500;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            cursor: pointer;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
            transition: border-color 0.16s ease, box-shadow 0.16s ease, background-color 0.16s ease;
        }
        .pg-filter-dd-trigger:hover {
            border-color: #94a3b8;
            background: #ffffff;
        }
        .pg-filter-dd.is-open .pg-filter-dd-trigger {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .pg-filter-dd-left {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            min-width: 0;
            overflow: hidden;
        }
        .pg-filter-dd-label {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-weight: 600;
            color: #1e293b;
        }
        .pg-filter-dd-chev {
            color: #64748b;
            font-size: 14px;
            flex-shrink: 0;
            transition: transform 0.2s cubic-bezier(0.16, 1, 0.3, 1), color 0.16s ease;
        }
        .pg-filter-dd.is-open .pg-filter-dd-chev {
            transform: rotate(180deg);
            color: #2563eb;
        }
        .pg-filter-dd-menu {
            display: none;
            position: absolute;
            left: 0;
            right: 0;
            top: calc(100% + 5px);
            min-width: 190px;
            padding: 6px;
            border-radius: 12px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            box-shadow: 0 14px 32px -6px rgba(15, 23, 42, 0.16), 0 4px 10px -2px rgba(15, 23, 42, 0.06);
            z-index: 1050;
            transform-origin: top center;
            animation: pgFilterDdPop 0.16s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .pg-filter-dd.is-open .pg-filter-dd-menu {
            display: block;
        }
        @keyframes pgFilterDdPop {
            from { opacity: 0; transform: translateY(-4px) scale(0.98); }
            to   { opacity: 1; transform: translateY(0) scale(1); }
        }
        .pg-filter-dd-item {
            width: 100%;
            border: 0;
            background: transparent;
            border-radius: 8px;
            padding: 8px 11px;
            margin-bottom: 2px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-size: 13px;
            font-weight: 500;
            color: #334155;
            cursor: pointer;
            text-align: left;
            transition: background-color 0.12s ease, color 0.12s ease;
        }
        .pg-filter-dd-item:last-child {
            margin-bottom: 0;
        }
        .pg-filter-dd-item:hover {
            background: #eff6ff;
            color: #1d4ed8;
        }
        .pg-filter-dd-item.is-selected {
            background: #f1f5f9;
            color: #0f172a;
            font-weight: 600;
        }
        .pg-filter-dd-item-left {
            display: inline-flex;
            align-items: center;
            gap: 9px;
        }
        .pg-filter-dd-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            flex-shrink: 0;
        }
        .pg-filter-dd-check {
            font-size: 13px;
            color: #2563eb;
            opacity: 0;
        }
        .pg-filter-dd-item.is-selected .pg-filter-dd-check {
            opacity: 1;
        }

        /* Reset button styling handled by .so-filter-reset-btn in card header */

        #tableSalesOrder tbody td a.btn-action-icon,
        #tableSalesOrderScheduled tbody td a.btn-action-icon,
        #tableSalesOrderShortage tbody td a.btn-action-icon,
        #tableCustomerReturn tbody td a.btn-action-icon {
            width: 34px !important;
            height: 34px !important;
            min-width: 34px !important;
            padding: 0 !important;
            border-radius: 8px !important;
        }

        #tableSalesOrder tbody td a.btn-action-icon.btn_print_detail,
        #tableSalesOrderScheduled tbody td a.btn-action-icon.btn_print_detail,
        #tableSalesOrderShortage tbody td a.btn-action-icon.btn_print_detail,
        #tableCustomerReturn tbody td a.btn-action-icon.cr-print {
            background-color: #f5f3ff !important;
            border: 1px solid #ddd6fe !important;
            color: #7c3aed !important;
        }
        #tableCustomerReturn tbody td a.btn-action-icon.cr-print:hover {
            background-color: #ede9fe !important;
            border-color: #c4b5fd !important;
            color: #6d28d9 !important;
        }

        /* Badge penanda kekurangan stok di kolom Status (status 4 + has_shortage_doc) */
        #tableSalesOrder tbody td .badge.so-shortage-badge,
        #tableSalesOrderScheduled tbody td .badge.so-shortage-badge,
        #tableSalesOrderShortage tbody td .badge.so-shortage-badge {
            display: inline-flex !important;
            align-items: center;
            gap: 4px;
            background-color: #fff7ed;
            color: #c2410c;
            border: 1px solid #fdba74;
            padding: 5px 10px;
            border-radius: 999px;
            font-weight: 700;
            font-size: 11px;
            line-height: 1.1;
            letter-spacing: 0.2px;
            white-space: nowrap;
            cursor: help;
            box-shadow: 0 1px 2px rgba(194, 65, 12, 0.08);
            transition: background-color 0.16s ease, border-color 0.16s ease, box-shadow 0.16s ease;
        }
        #tableSalesOrder tbody td .badge.so-shortage-badge:hover,
        #tableSalesOrderScheduled tbody td .badge.so-shortage-badge:hover,
        #tableSalesOrderShortage tbody td .badge.so-shortage-badge:hover {
            background-color: #ffedd5;
            border-color: #fb923c;
            box-shadow: 0 2px 6px rgba(194, 65, 12, 0.14);
        }
        #tableSalesOrder tbody td .badge.so-shortage-badge i,
        #tableSalesOrderScheduled tbody td .badge.so-shortage-badge i,
        #tableSalesOrderShortage tbody td .badge.so-shortage-badge i {
            font-size: 11px;
            line-height: 1;
        }

        /* Highlight lembut baris dengan kekurangan stok (tidak ganggu baris normal) */
        #tableSalesOrder tbody tr:has(.so-shortage-badge),
        #tableSalesOrderScheduled tbody tr:has(.so-shortage-badge),
        #tableSalesOrderShortage tbody tr:has(.so-shortage-badge) {
            background-color: rgba(255, 247, 237, 0.45);
        }
        #tableSalesOrder tbody tr:has(.so-shortage-badge) td:first-child,
        #tableSalesOrderScheduled tbody tr:has(.so-shortage-badge) td:first-child,
        #tableSalesOrderShortage tbody tr:has(.so-shortage-badge) td:first-child {
            box-shadow: inset 3px 0 0 #fb923c;
        }
        #tableSalesOrder tbody tr:has(.so-shortage-badge):hover,
        #tableSalesOrderScheduled tbody tr:has(.so-shortage-badge):hover,
        #tableSalesOrderShortage tbody tr:has(.so-shortage-badge):hover {
            background-color: rgba(255, 237, 213, 0.55) !important;
        }

        /* Form Kekurangan — ikon PDF merah pastel (gaya soft Production Planning) */
        #tableSalesOrder tbody td a.btn-action-icon.btn_print_shortage,
        #tableSalesOrderScheduled tbody td a.btn-action-icon.btn_print_shortage,
        #tableSalesOrderShortage tbody td a.btn-action-icon.btn_print_shortage {
            background-color: #fef2f2 !important;
            border: 1px solid #fecaca !important;
            color: #dc2626 !important;
            box-shadow: 0 1px 2px rgba(220, 38, 38, 0.08);
            transition: background-color 0.16s ease, border-color 0.16s ease, color 0.16s ease, box-shadow 0.16s ease, transform 0.16s ease;
        }
        #tableSalesOrder tbody td a.btn-action-icon.btn_print_shortage:hover,
        #tableSalesOrderScheduled tbody td a.btn-action-icon.btn_print_shortage:hover,
        #tableSalesOrderShortage tbody td a.btn-action-icon.btn_print_shortage:hover,
        #tableSalesOrder tbody td a.btn-action-icon.btn_print_shortage:focus,
        #tableSalesOrderScheduled tbody td a.btn-action-icon.btn_print_shortage:focus,
        #tableSalesOrderShortage tbody td a.btn-action-icon.btn_print_shortage:focus {
            background-color: #fee2e2 !important;
            border-color: #f87171 !important;
            color: #b91c1c !important;
            box-shadow: 0 4px 10px rgba(220, 38, 38, 0.16);
            transform: translateY(-1px);
        }
        #tableSalesOrder tbody td a.btn-action-icon.btn_print_shortage:active,
        #tableSalesOrderScheduled tbody td a.btn-action-icon.btn_print_shortage:active,
        #tableSalesOrderShortage tbody td a.btn-action-icon.btn_print_shortage:active {
            transform: translateY(0);
            background-color: #fecaca !important;
        }

        /* Form Detail — ikon printer slate (bedakan dari PDF kekurangan merah) */
        #tableSalesOrder tbody td a.btn-action-icon.btn_print_detail,
        #tableSalesOrderScheduled tbody td a.btn-action-icon.btn_print_detail,
        #tableSalesOrderShortage tbody td a.btn-action-icon.btn_print_detail {
            background-color: #f1f5f9 !important;
            border: 1px solid #cbd5e1 !important;
            color: #0f172a !important;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.06);
            transition: background-color 0.16s ease, border-color 0.16s ease, color 0.16s ease, box-shadow 0.16s ease, transform 0.16s ease;
        }
        #tableSalesOrder tbody td a.btn-action-icon.btn_print_detail:hover,
        #tableSalesOrderScheduled tbody td a.btn-action-icon.btn_print_detail:hover,
        #tableSalesOrderShortage tbody td a.btn-action-icon.btn_print_detail:hover,
        #tableSalesOrder tbody td a.btn-action-icon.btn_print_detail:focus,
        #tableSalesOrderScheduled tbody td a.btn-action-icon.btn_print_detail:focus,
        #tableSalesOrderShortage tbody td a.btn-action-icon.btn_print_detail:focus {
            background-color: #e2e8f0 !important;
            border-color: #94a3b8 !important;
            color: #020617 !important;
            box-shadow: 0 4px 10px rgba(15, 23, 42, 0.12);
            transform: translateY(-1px);
        }
        #tableSalesOrder tbody td a.btn-action-icon.btn_print_detail:active,
        #tableSalesOrderScheduled tbody td a.btn-action-icon.btn_print_detail:active,
        #tableSalesOrderShortage tbody td a.btn-action-icon.btn_print_detail:active {
            transform: translateY(0);
            background-color: #cbd5e1 !important;
        }

        /* DataTable styling — match standard Pegasus / Kanakku theme */
        /* min-width >= total lebar kolom (JS columns.width) supaya wrapper scroll, bukan menyempit lalu tumpang-tindih */
        #tableSalesOrder,
        #tableSalesOrderScheduled,
        #tableSalesOrderShortage,
        #tableCustomerReturn {
            width: 100% !important;
            table-layout: fixed;
        }

        #tableSalesOrder,
        #tableSalesOrderScheduled,
        #tableSalesOrderShortage {
            min-width: 1290px; /* >= total lebar kolom JS (columns.width) */
        }

        #tableCustomerReturn {
            min-width: 1405px;
        }

        #tableSalesOrder th,
        #tableSalesOrder td,
        #tableSalesOrderScheduled th,
        #tableSalesOrderShortage th,
        #tableSalesOrderScheduled td,
        #tableSalesOrderShortage td,
        #tableCustomerReturn th,
        #tableCustomerReturn td {
            white-space: normal !important;
            word-wrap: break-word;
            vertical-align: middle;
            box-sizing: border-box;
            overflow: hidden;
        }

        #tableSalesOrder tbody td .badge,
        #tableSalesOrderScheduled tbody td .badge,
        #tableSalesOrderShortage tbody td .badge,
        #tableCustomerReturn tbody td .badge {
            display: inline-block;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            vertical-align: middle;
        }

        #tableSalesOrder tbody td,
        #tableSalesOrderScheduled tbody td,
        #tableSalesOrderShortage tbody td,
        #tableCustomerReturn tbody td {
            color: #475569;
            font-size: 13px;
        }

        #tableSalesOrder td:last-child,
        #tableSalesOrder th:last-child,
        #tableSalesOrderScheduled td:last-child,
        #tableSalesOrderShortage td:last-child,
        #tableSalesOrderScheduled th:last-child,
        #tableSalesOrderShortage th:last-child {
            white-space: nowrap !important;
            width: 155px !important; /* muat 4 ikon aksi @34px + gap, sama JS columns.width */
            text-align: center;
        }

        #tableCustomerReturn td:last-child,
        #tableCustomerReturn th:last-child {
            white-space: nowrap !important;
            width: 145px !important;
            text-align: center;
        }

        #tableSalesOrder td:last-child,
        #tableSalesOrderScheduled td:last-child,
        #tableSalesOrderShortage td:last-child,
        #tableCustomerReturn td:last-child {
            overflow: visible;
        }

        #tableSalesOrder td:last-child a,
        #tableSalesOrderScheduled td:last-child a,
        #tableSalesOrderShortage td:last-child a,
        #tableCustomerReturn td:last-child a {
            display: inline-flex !important;
            align-items: center;
        }

        #tableSalesOrder tbody tr,
        #tableSalesOrderScheduled tbody tr,
        #tableSalesOrderShortage tbody tr,
        #tableCustomerReturn tbody tr {
            border-bottom: 1px solid #f1f5f9;
        }

        /* Search/length DataTables di dalam wrap — jangan sampai float pecah layout */
        #tableSalesOrder_wrapper .dataTables_filter,
        #tableSalesOrderScheduled_wrapper .dataTables_filter,
        #tableSalesOrderShortage_wrapper .dataTables_filter,
        #tableSalesOrder_wrapper .dataTables_length,
        #tableSalesOrderScheduled_wrapper .dataTables_length,
        #tableSalesOrderShortage_wrapper .dataTables_length {
            float: none;
            display: inline-block;
            vertical-align: middle;
        }
        #tableSalesOrder_wrapper,
        #tableSalesOrderScheduled_wrapper,
        #tableSalesOrderShortage_wrapper {
            width: 100%;
        }

        #tableSalesOrder-wrap,
        #tableSalesOrderScheduled-wrap,
        #tableSalesOrderShortage-wrap,
        #tableCustomerReturn-wrap {
            position: relative;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            overflow-x: auto;
            overflow-y: hidden;
        }

        #tableSalesOrder-wrap.is-loading tbody,
        #tableSalesOrderScheduled-wrap.is-loading tbody,
        #tableSalesOrderShortage-wrap.is-loading tbody,
        #tableCustomerReturn-wrap.is-loading tbody {
            opacity: 0.45;
            pointer-events: none;
        }

        #tableSalesOrder_wrapper .dataTables_processing,
        #tableSalesOrderScheduled_wrapper .dataTables_processing,
        #tableSalesOrderShortage_wrapper .dataTables_processing,
        #tableCustomerReturn_wrapper .dataTables_processing {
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

        #tableSalesOrder-wrap:not(.is-loading) .dataTables_processing,
        #tableSalesOrderScheduled-wrap:not(.is-loading) .dataTables_processing,
        #tableSalesOrderShortage-wrap:not(.is-loading) .dataTables_processing,
        #tableCustomerReturn-wrap:not(.is-loading) .dataTables_processing {
            display: none !important;
        }

        #tableSalesOrder-wrap.is-loading .dataTables_processing,
        #tableSalesOrderScheduled-wrap.is-loading .dataTables_processing,
        #tableSalesOrderShortage-wrap.is-loading .dataTables_processing,
        #tableCustomerReturn-wrap.is-loading .dataTables_processing {
            display: flex !important;
        }

        #tableSalesOrder_wrapper .dataTables_processing > div,
        #tableSalesOrderScheduled_wrapper .dataTables_processing > div,
        #tableSalesOrderShortage_wrapper .dataTables_processing > div,
        #tableCustomerReturn_wrapper .dataTables_processing > div {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 16px;
            border-radius: 10px;
            background: #fff;
            border: 1px solid #e2e8f0;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
        }

        /* Select2 invalid (Armada / Gudang Eceran) */
        #add_sales_order .select2-container--default .select2-selection.is-invalids,
        #add_sales_order .select2-container--default .select2-selection--single.is-invalids,
        #row-RetailWarehouse .select2-container--default .select2-selection.is-invalids,
        #row-Armada .select2-container--default .select2-selection.is-invalids {
            border-color: #dc3545 !important;
            box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.15) !important;
        }

        #tableSalesModal .so-retail-warehouse + .select2-container {
            min-width: 200px;
        }

        /* QC buta: baris error (qty/satuan salah) — highlight seluruh row */
        #add_sales_order #tableSalesModal tr.so-confirm-row-error > td {
            background-color: #fef2f2 !important;
        }
        #add_sales_order #tableSalesModal tr.so-confirm-row-error:hover > td {
            background-color: #fee2e2 !important;
        }

        #tableSalesModal .so-main-warehouse {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 10px;
            border: 1px solid #dbeafe;
            border-radius: 8px;
            background: #eff6ff;
            color: #1d4ed8;
            font-size: 12px;
            font-weight: 600;
        }



        .csr-staff-icon {
            display: inline-flex;
            width: 32px;
            height: 32px;
            flex: 0 0 32px;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            color: #64748b;
            font-size: 14px;
        }
        .csr-staff-icon-success {
            border: 1px solid #a7f3d0;
            background: #ecfdf5;
            color: #059669;
        }
        .csr-staff { min-width: 0; }
        .csr-staff-name {
            display: block;
            max-width: 125px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        #customer-return-modal .modal-content {
            max-height: 94vh;
            overflow: hidden;
        }
        #customer-return-modal .modal-body { overflow-y: auto; }
        #customer-return-modal .modal-header,
        #customer-return-modal .modal-footer { flex-shrink: 0; }
        #customer-return-modal .select2-container { width: 100% !important; }
        #customer-return-modal .select2-selection--single {
            height: 38px !important;
            border-radius: 8px !important;
            display: flex;
            align-items: center;
        }
        #customer-return-modal .select2-selection__arrow { height: 36px !important; }
        #customer-return-modal .select2-selection.is-invalids {
            border-color: #dc3545 !important;
            box-shadow: 0 0 0 .2rem rgba(220, 53, 69, .15) !important;
        }
    </style>

@endsection
@section('content')
    @php
        $shipping = \App\Support\WarehouseMenuAccess::canViewModule('Pengiriman');
        $returns = \App\Support\WarehouseMenuAccess::canViewModule('Pengembalian');
    @endphp

    <!-- Page Wrapper -->
    <div class="page-wrapper">
        <div class="content container-fluid">

            <!-- Page Header -->
            @component('components.page-header')
                @slot('title')
                    {{ $shipping ? 'Pengiriman' : 'Pengembalian' }}
                @endslot
            @endcomponent
            <!-- /Page Header -->

            <div class="d-flex mb-2 overflow-x-auto" style="scrollbar-width: none; -ms-overflow-style: none;">
                <ul class="nav custom-premium-tabs flex-nowrap" id="customer-return-tabs" role="tablist">
@if ($shipping)
                    <li class="nav-item flex-shrink-0" role="presentation">
                        <button class="nav-link active d-flex align-items-center gap-2 text-nowrap" id="shipping-tab" data-bs-toggle="tab"
                            data-bs-target="#shipping-pane" type="button" role="tab">
                            <i class="fe fe-truck"></i> Pengiriman
                        </button>
                    </li>
                    <li class="nav-item flex-shrink-0" role="presentation">
                        <button class="nav-link d-flex align-items-center gap-2 text-nowrap" id="scheduled-tab" data-bs-toggle="tab"
                            data-bs-target="#scheduled-pane" type="button" role="tab">
                            <i class="fe fe-calendar"></i> Dijadwalkan
                        </button>
                    </li>
                    <li class="nav-item flex-shrink-0" role="presentation">
                        <button class="nav-link d-flex align-items-center gap-2 text-nowrap" id="shortage-tab" data-bs-toggle="tab"
                            data-bs-target="#shortage-pane" type="button" role="tab">
                            <i class="fe fe-file-text"></i> Form Kekurangan Barang
                        </button>
                    </li>
@endif
@if ($returns)
                    <li class="nav-item flex-shrink-0" role="presentation">
                        <button class="nav-link {{ $shipping ? '' : 'active' }} d-flex align-items-center gap-2 text-nowrap" id="customer-return-tab" data-bs-toggle="tab"
                            data-bs-target="#customer-return-pane" type="button" role="tab">
                            <i class="fe fe-rotate-ccw"></i> Pengembalian
                        </button>
                    </li>
@endif
                </ul>
            </div>

            {{-- Filter di bawah tabs (sama pola Product Issues); kartu SO/CR di-toggle per tab --}}
            @component('components.search-filter')
            @endcomponent

            <div class="tab-content">
@if ($shipping)
                <div class="tab-pane fade show active" id="shipping-pane" role="tabpanel">
            <!-- Table -->
            <div class="row">
                <div class="col-sm-12">
                    <div class="card-table">
                        <div class="card-body">
                            <div class="table-responsive position-relative dt-pending" id="tableSalesOrder-wrap">
                                <div class="dt-skeleton" aria-hidden="true">
                                    <div style="padding: 16px 25px;">
                                        <span class="skel-text" style="width: 250px; height: 38px; border-radius: 20px;"></span>
                                    </div>
                                    <div class="dt-skeleton-head" style="grid-template-columns: 17% 11% 10% 15% 15% 11% 11% 10%;">
                                        <span style="width:50%"></span>
                                        <span style="width:60%"></span>
                                        <span style="width:50%"></span>
                                        <span style="width:60%"></span>
                                        <span style="width:50%"></span>
                                        <span style="width:60%"></span>
                                        <span style="width:60%"></span>
                                        <span style="width:50%"></span>
                                    </div>
                                    <div class="dt-skeleton-body">
                                        @for ($i = 0; $i < 5; $i++)
                                            <div class="dt-skeleton-row" style="grid-template-columns: 17% 11% 10% 15% 15% 11% 11% 10%;">
                                                <span class="skel-text" style="width:70%"></span>
                                                <span class="skel-text" style="width:70%"></span>
                                                <span class="skel-text" style="width:60%"></span>
                                                <span class="skel-text" style="width:80%"></span>
                                                <span class="skel-badge" style="width:60%;justify-self:center"></span>
                                                <span class="skel-text" style="width:60%"></span>
                                                <span class="skel-text" style="width:60%"></span>
                                                <span class="skel-text" style="width:50%"></span>
                                            </div>
                                        @endfor
                                    </div>
                                </div>
                                <table class="table table-center table-hover" id="tableSalesOrder">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>Nama Armada</th>
                                            <th>Tanggal</th>
                                            <th class="text-center">No. Invoice</th>
                                            <th class="text-center">No. Referensi</th>
                                            <th class="text-center">Status</th>
                                            <th>Dibuat Oleh</th>
                                            <th>Disetujui Oleh</th>
                                            <th class="no-sort text-center">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>

                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- /Table -->
                </div>

@endif
@if ($returns)
                <div class="tab-pane fade {{ $shipping ? '' : 'show active' }}" id="customer-return-pane" role="tabpanel">
                    <div class="row">
                        <div class="col-sm-12">
                            <div class="card-table">
                                <div class="card-body">
                                    <div class="table-responsive position-relative dt-pending" id="tableCustomerReturn-wrap">
                                <div class="dt-skeleton" aria-hidden="true">
                                    <div style="padding:16px 25px;">
                                        <span class="skel-text" style="width:250px;height:38px;border-radius:20px;"></span>
                                    </div>
                                    <div class="dt-skeleton-head" style="grid-template-columns: 14% 10% 9% 12% 13% 11% 12% 12% 7%;">
                                        @for ($i = 0; $i < 9; $i++)
                                            <span style="width:55%;height:12px;border-radius:6px;"></span>
                                        @endfor
                                    </div>
                                    <div class="dt-skeleton-body">
                                        @for ($row = 0; $row < 5; $row++)
                                            <div class="dt-skeleton-row" style="grid-template-columns: 14% 10% 9% 12% 13% 11% 12% 12% 7%;">
                                                @for ($col = 0; $col < 9; $col++)
                                                    <span class="skel-text" style="width:65%;height:14px;border-radius:6px;"></span>
                                                @endfor
                                            </div>
                                        @endfor
                                    </div>
                                </div>
                                <table class="table table-center table-hover" id="tableCustomerReturn">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>Nama Armada</th>
                                            <th>Tanggal</th>
                                            <th class="text-center">Nomor</th>
                                            <th class="text-center">Tipe</th>
                                            <th class="text-center">No. Ref</th>
                                            <th class="text-center">Status</th>
                                            <th>Dibuat Oleh</th>
                                            <th>Diproses Oleh</th>
                                            <th class="no-sort text-center">Aksi</th>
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

@endif
@if ($shipping)
                <div class="tab-pane fade" id="scheduled-pane" role="tabpanel">
                    <div class="row">
                        <div class="col-sm-12">
                            <div class="card-table">
                                <div class="card-body">
                                    {{-- Status PMO 4 (Dijadwalkan), ditarik dari /getSalesOrder dengan status dikunci --}}
                                    <div class="table-responsive position-relative dt-pending" id="tableSalesOrderScheduled-wrap">
                                        <div class="dt-skeleton" aria-hidden="true">
                                            <div style="padding: 16px 25px;">
                                                <span class="skel-text" style="width: 250px; height: 38px; border-radius: 20px;"></span>
                                            </div>
                                            <div class="dt-skeleton-head" style="grid-template-columns: 17% 11% 10% 15% 15% 11% 11% 10%;">
                                                <span style="width:50%"></span>
                                                <span style="width:60%"></span>
                                                <span style="width:50%"></span>
                                                <span style="width:60%"></span>
                                                <span style="width:50%"></span>
                                                <span style="width:60%"></span>
                                                <span style="width:60%"></span>
                                                <span style="width:50%"></span>
                                            </div>
                                            <div class="dt-skeleton-body">
                                                @for ($i = 0; $i < 5; $i++)
                                                    <div class="dt-skeleton-row" style="grid-template-columns: 17% 11% 10% 15% 15% 11% 11% 10%;">
                                                        <span class="skel-text" style="width:70%"></span>
                                                        <span class="skel-text" style="width:70%"></span>
                                                        <span class="skel-text" style="width:60%"></span>
                                                        <span class="skel-text" style="width:80%"></span>
                                                        <span class="skel-badge" style="width:60%;justify-self:center"></span>
                                                        <span class="skel-text" style="width:60%"></span>
                                                        <span class="skel-text" style="width:60%"></span>
                                                        <span class="skel-text" style="width:50%"></span>
                                                    </div>
                                                @endfor
                                            </div>
                                        </div>
                                        <table class="table table-center table-hover" id="tableSalesOrderScheduled">
                                            <thead class="thead-light">
                                                <tr>
                                                    <th>Nama Armada</th>
                                                    <th>Tanggal</th>
                                                    <th class="text-center">No. Invoice</th>
                                                    <th class="text-center">No. Referensi</th>
                                                    <th class="text-center">Status</th>
                                                    <th>Dibuat Oleh</th>
                                                    <th>Disetujui Oleh</th>
                                                    <th class="no-sort text-center">Aksi</th>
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

                <div class="tab-pane fade" id="shortage-pane" role="tabpanel">
                    <div class="row">
                        <div class="col-sm-12">
                            <div class="card-table">
                                <div class="card-body">
                                    {{-- History: SO yang punya dokumen kekurangan aktif, status boleh sudah maju dari Dijadwalkan --}}
                                    <div class="table-responsive position-relative dt-pending" id="tableSalesOrderShortage-wrap">
                                        <div class="dt-skeleton" aria-hidden="true">
                                            <div style="padding: 16px 25px;">
                                                <span class="skel-text" style="width: 250px; height: 38px; border-radius: 20px;"></span>
                                            </div>
                                            <div class="dt-skeleton-head" style="grid-template-columns: 17% 11% 10% 15% 15% 11% 11% 10%;">
                                                <span style="width:50%"></span>
                                                <span style="width:60%"></span>
                                                <span style="width:50%"></span>
                                                <span style="width:60%"></span>
                                                <span style="width:50%"></span>
                                                <span style="width:60%"></span>
                                                <span style="width:60%"></span>
                                                <span style="width:50%"></span>
                                            </div>
                                            <div class="dt-skeleton-body">
                                                @for ($i = 0; $i < 5; $i++)
                                                    <div class="dt-skeleton-row" style="grid-template-columns: 17% 11% 10% 15% 15% 11% 11% 10%;">
                                                        <span class="skel-text" style="width:70%"></span>
                                                        <span class="skel-text" style="width:70%"></span>
                                                        <span class="skel-text" style="width:60%"></span>
                                                        <span class="skel-text" style="width:80%"></span>
                                                        <span class="skel-badge" style="width:60%;justify-self:center"></span>
                                                        <span class="skel-text" style="width:60%"></span>
                                                        <span class="skel-text" style="width:60%"></span>
                                                        <span class="skel-text" style="width:50%"></span>
                                                    </div>
                                                @endfor
                                            </div>
                                        </div>
                                        <table class="table table-center table-hover" id="tableSalesOrderShortage">
                                            <thead class="thead-light">
                                                <tr>
                                                    <th>Nama Armada</th>
                                                    <th>Tanggal</th>
                                                    <th class="text-center">No. Invoice</th>
                                                    <th class="text-center">No. Referensi</th>
                                                    <th class="text-center">Status</th>
                                                    <th>Dibuat Oleh</th>
                                                    <th>Disetujui Oleh</th>
                                                    <th class="no-sort text-center">Aksi</th>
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
@endif
            </div>

        </div>
    </div>
    <!-- /Page Wrapper -->

@if ($returns)
    @include('components.modals.customer-return.add-customer-return')
@endif

@endsection

@section('custom_js')
    <script>
        var public = "{{ asset('') }}";

        $(document).ready(function() {
            function syncHeaderButtons(targetId) {
                $('#btn-container-pengiriman').toggle(targetId === 'shipping-tab');
                $('#btn-container-pengembalian').toggle(targetId === 'customer-return-tab');
            }
            syncHeaderButtons($('#customer-return-tabs .active').attr('id'));
            $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function (e) {
                syncHeaderButtons($(e.target).attr('id'));
            });

            function updateSoFilterIndicators() {
                var dateVal = String($('#so_filter_date').val() || '').trim();
                var statusVisible = $('#so_filter_status').closest('.col-xl-3, .col-lg-3, .col-md-6').is(':visible');
                var statusVal = statusVisible ? String($('#so_filter_status').val() || '').trim() : '';
                var sourceVal = String($('#so_filter_source').val() || '').trim();
                var creatorVal = String($('#so_filter_creator').val() || '').trim();

                $('#so_filter_date').closest('.so-date-wrap').toggleClass('is-filter-active', dateVal !== '');
                $('.pg-filter-dd[data-target="#so_filter_status"]').toggleClass('is-filter-active', statusVal !== '');
                $('.pg-filter-dd[data-target="#so_filter_source"]').toggleClass('is-filter-active', sourceVal !== '');
                $('#so_filter_creator').closest('.so-creator-wrap').toggleClass('is-filter-active', creatorVal !== '');

                var count = (dateVal ? 1 : 0) + (statusVal ? 1 : 0) + (sourceVal ? 1 : 0) + (creatorVal ? 1 : 0);
                $('#soFilterActiveBadge').text(count + ' aktif').toggleClass('d-none', count === 0);
                $('.btn-clear-so-filter').toggleClass('has-active', count > 0);
            }

            function updateCrFilterIndicators() {
                var dateVal = String($('#cr_filter_date').val() || '').trim();
                var statusVal = String($('#cr_filter_status').val() || '').trim();
                var typeVal = String($('#cr_filter_type').val() || '').trim();
                var creatorVal = String($('#cr_filter_creator').val() || '').trim();

                $('#cr_filter_date').closest('.so-date-wrap').toggleClass('is-filter-active', dateVal !== '');
                $('.pg-filter-dd[data-target="#cr_filter_status"]').toggleClass('is-filter-active', statusVal !== '');
                $('.pg-filter-dd[data-target="#cr_filter_type"]').toggleClass('is-filter-active', typeVal !== '');
                $('#cr_filter_creator').closest('.so-creator-wrap').toggleClass('is-filter-active', creatorVal !== '');

                var count = (dateVal ? 1 : 0) + (statusVal ? 1 : 0) + (typeVal ? 1 : 0) + (creatorVal ? 1 : 0);
                $('#crFilterActiveBadge').text(count + ' aktif').toggleClass('d-none', count === 0);
                $('.btn-clear-cr-filter').toggleClass('has-active', count > 0);
            }

            $('#so_filter_date').on('apply.daterangepicker cancel.daterangepicker change', updateSoFilterIndicators);
            $('#so_filter_status, #so_filter_source, #so_filter_creator').on('change', updateSoFilterIndicators);
            $(document).on('click', '.btn-clear-so-filter', function () { setTimeout(updateSoFilterIndicators, 0); });
            $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function () { setTimeout(updateSoFilterIndicators, 0); });

            $('#cr_filter_date').on('apply.daterangepicker cancel.daterangepicker change', updateCrFilterIndicators);
            $('#cr_filter_status, #cr_filter_type, #cr_filter_creator').on('change', updateCrFilterIndicators);
            $(document).on('click', '.btn-clear-cr-filter', function () { setTimeout(updateCrFilterIndicators, 0); });

            updateSoFilterIndicators();
            updateCrFilterIndicators();
        });
    </script>
@if ($shipping)
    <script src="{{asset('Custom_js/Backoffice/Customers/Sales_Order.js')}}?v={{time()}}"></script>
@endif
    <script src="{{asset('Custom_js/Backoffice/Customers/Customer_Return.js')}}?v={{time()}}"></script>
@endsection
