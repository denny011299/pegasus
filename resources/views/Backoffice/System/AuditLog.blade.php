<?php $page = 'audit-log'; ?>
@extends('layout.mainlayout')
@section('custom_css')
<link rel="stylesheet" href="{{ asset('assets/plugins/daterangepicker/daterangepicker.css') }}">
<style>
    /* ============================================================
       AUDIT LOG — PENGIRIMAN-STYLE FILTER CARD + TABLE CARD THEME
       ============================================================ */
    .al-page-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-bottom: 18px;
    }
    .al-page-title h4 {
        font-size: 21px;
        font-weight: 700;
        color: #0f172a;
        margin: 0 0 2px;
        letter-spacing: -0.01em;
    }
    .al-page-title p {
        font-size: 13px;
        color: #64748b;
        margin: 0;
    }

    /* Filter Card (mirrors Pengiriman) */
    .al-filter-card {
        background: #ffffff;
        border: 1px solid #e2e8f0 !important;
        border-radius: 14px !important;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04) !important;
        margin-bottom: 18px !important;
        overflow: visible !important;
    }
    .al-filter-card .card-body {
        padding: 18px 22px !important;
    }
    .al-filter-label {
        display: block;
        font-size: 11px;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.45px;
        margin-bottom: 6px;
        white-space: nowrap;
    }

    /* Date input with right calendar icon (matches Pengiriman) */
    .al-date-wrap {
        position: relative;
        width: 100%;
    }
    .al-date-wrap .al-date-ic {
        position: absolute;
        right: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: #64748b;
        font-size: 14px;
        pointer-events: none;
        z-index: 2;
        transition: color 0.16s ease;
    }
    .al-date-wrap:focus-within .al-date-ic {
        color: #2563eb;
    }

    /* Shared 40px / 10px Filter Controls */
    .al-filter-card input.form-control,
    .al-filter-card .select2-container--default .select2-selection--single,
    .al-filter-card .select2-container .select2-selection--single,
    .al-filter-card .al-btn-reset {
        height: 40px !important;
        min-height: 40px !important;
        max-height: 40px !important;
        border-radius: 10px !important;
        font-size: 13px !important;
        box-sizing: border-box !important;
        transition: border-color 0.16s ease, box-shadow 0.16s ease, background-color 0.16s ease !important;
    }
    .al-filter-card .al-input-date {
        border: 1px solid #e2e8f0 !important;
        background-color: #ffffff !important;
        color: #1e293b !important;
        font-weight: 500 !important;
        padding: 0 36px 0 13px !important;
        font-variant-numeric: tabular-nums;
        cursor: pointer !important;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.02) !important;
    }
    .al-filter-card .al-input-date::placeholder {
        color: #64748b !important;
        font-weight: 400 !important;
    }
    .al-filter-card .al-input-date:hover {
        border-color: #94a3b8 !important;
    }
    .al-filter-card .al-input-date:focus {
        border-color: #2563eb !important;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
        outline: none !important;
    }

    /* Select2 inside .al-filter-card */
    .al-filter-card .select2-container {
        width: 100% !important;
    }
    .al-filter-card .select2-container--default .select2-selection--single,
    .al-filter-card .select2-container .select2-selection--single {
        border: 1px solid #e2e8f0 !important;
        background: #ffffff !important;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.02) !important;
        position: relative !important;
        display: flex !important;
        align-items: center !important;
        padding: 0 !important;
    }
    .al-filter-card .select2-container--default .select2-selection--single:hover {
        border-color: #94a3b8 !important;
        background: #fcfdff !important;
    }
    .al-filter-card .select2-container--default.select2-container--open .select2-selection--single,
    .al-filter-card .select2-container--default.select2-container--focus .select2-selection--single {
        border-color: #2563eb !important;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
        background: #ffffff !important;
    }
    .al-filter-card .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 38px !important;
        padding-left: 13px !important;
        padding-right: 44px !important;
        font-size: 13px !important;
        font-weight: 600 !important;
        color: #1e293b !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
        white-space: nowrap !important;
        width: 100% !important;
    }
    .al-filter-card .select2-container--default .select2-selection--single .select2-selection__placeholder {
        color: #475569 !important;
        font-weight: 500 !important;
    }
    .al-filter-card .select2-container--default .select2-selection--single .select2-selection__clear {
        position: absolute !important;
        right: 26px !important;
        top: 50% !important;
        transform: translateY(-50%) !important;
        float: none !important;
        margin: 0 !important;
        padding: 0 !important;
        width: 20px !important;
        height: 20px !important;
        line-height: 1 !important;
        border-radius: 50% !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        color: #94a3b8 !important;
        font-size: 15px !important;
        background: transparent !important;
        transition: background-color 0.14s ease, color 0.14s ease !important;
    }
    .al-filter-card .select2-container--default .select2-selection--single .select2-selection__clear:hover {
        background-color: #fee2e2 !important;
        color: #dc2626 !important;
    }
    .al-filter-card .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 38px !important;
        width: 24px !important;
        right: 6px !important;
        top: 0 !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
    }
    .al-filter-card .select2-container--default .select2-selection--single .select2-selection__arrow b {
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
    .al-filter-card .select2-container--default.select2-container--open .select2-selection--single .select2-selection__arrow b {
        transform: rotate(-135deg) !important;
        border-color: #2563eb !important;
        margin-top: 2px !important;
    }

    /* Reset Button (matches Pengiriman) */
    .al-btn-reset {
        width: 100%;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 6px !important;
        padding: 0 16px !important;
        background: #ffffff !important;
        color: #334155 !important;
        border: 1px solid #cbd5e1 !important;
        font-weight: 600 !important;
        white-space: nowrap !important;
        cursor: pointer;
    }
    .al-btn-reset:hover {
        background: #f8fafc !important;
        border-color: #94a3b8 !important;
        color: #0f172a !important;
    }
    .al-btn-reset:active {
        background: #f1f5f9 !important;
    }

    /* Modern Select2 Dropdown Panel */
    .select2-dropdown.al-s2-dd {
        border: 1px solid #e2e8f0 !important;
        border-radius: 12px !important;
        box-shadow: 0 14px 32px -6px rgba(15, 23, 42, 0.16), 0 4px 10px -2px rgba(15, 23, 42, 0.06) !important;
        padding: 6px !important;
        margin-top: 5px !important;
        background: #ffffff !important;
        overflow: hidden !important;
    }
    .select2-dropdown.al-s2-dd .select2-search--dropdown {
        padding: 2px 2px 6px !important;
    }
    .select2-dropdown.al-s2-dd .select2-search--dropdown .select2-search__field {
        height: 36px !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 8px !important;
        padding: 4px 11px !important;
        font-size: 13px !important;
        color: #1e293b !important;
        background: #f8fafc !important;
        outline: none !important;
    }
    .select2-dropdown.al-s2-dd .select2-search--dropdown .select2-search__field:focus {
        background: #ffffff !important;
        border-color: #2563eb !important;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
    }
    .select2-dropdown.al-s2-dd .select2-results__options {
        max-height: 240px !important;
        padding: 0 !important;
    }
    .select2-dropdown.al-s2-dd .select2-results__option {
        padding: 8px 10px !important;
        border-radius: 8px !important;
        font-size: 13px !important;
        font-weight: 500 !important;
        color: #334155 !important;
        margin-bottom: 2px !important;
    }
    .select2-dropdown.al-s2-dd .select2-results__option:last-child {
        margin-bottom: 0 !important;
    }
    .select2-dropdown.al-s2-dd .select2-results__option--highlighted[aria-selected] {
        background-color: #eff6ff !important;
        color: #1d4ed8 !important;
    }
    .select2-dropdown.al-s2-dd .select2-results__option[aria-selected="true"] {
        background-color: #f1f5f9 !important;
        color: #0f172a !important;
        font-weight: 600 !important;
    }

    /* Status Option Dot */
    .al-opt-dot {
        display: inline-block;
        width: 7px;
        height: 7px;
        border-radius: 50%;
        margin-right: 8px;
        vertical-align: middle;
        flex-shrink: 0;
    }
    .al-opt-dot--all { background: #64748b; }
    .al-opt-dot--success { background: #16a34a; }
    .al-opt-dot--failed { background: #dc2626; }
    .al-opt-dot--redirect { background: #2563eb; }

    /* Table Card (mirrors Pengiriman) */
    .al-table-card {
        background: #ffffff;
        border: 1px solid #e2e8f0 !important;
        border-radius: 14px !important;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04) !important;
        overflow: hidden;
    }
    .al-table-top {
        padding: 16px 20px;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        background: #ffffff;
    }
    .al-search-pill {
        position: relative;
        width: 100%;
        max-width: 290px;
    }
    .al-search-pill .al-search-ic {
        position: absolute;
        left: 14px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 14px;
        pointer-events: none;
        transition: color 0.16s ease;
    }
    .al-search-pill:focus-within .al-search-ic {
        color: #2563eb;
    }
    .al-search-pill input.form-control {
        height: 38px !important;
        border-radius: 999px !important;
        border: 1px solid #e2e8f0 !important;
        background: #f8fafc !important;
        padding: 0 16px 0 38px !important;
        font-size: 13px !important;
        color: #0f172a !important;
        box-shadow: none !important;
        transition: border-color 0.16s ease, box-shadow 0.16s ease, background-color 0.16s ease !important;
    }
    .al-search-pill input.form-control::placeholder {
        color: #94a3b8 !important;
    }
    .al-search-pill input.form-control:hover {
        border-color: #cbd5e1 !important;
        background: #ffffff !important;
    }
    .al-search-pill input.form-control:focus {
        border-color: #2563eb !important;
        background: #ffffff !important;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
        outline: none !important;
    }

    /* DataTable Wrapper & Clean Styling */
    #audit-table-wrap .dataTables_wrapper {
        position: relative;
    }
    #audit-table-wrap .dataTables_filter {
        display: none !important;
    }
    #audit-table-wrap:not(.is-loading) .dataTables_processing {
        display: none !important;
    }
    #audit-table-wrap.is-loading .dataTables_processing {
        display: flex !important;
        justify-content: center;
        align-items: center;
    }
    #audit-table-wrap.is-loading tbody {
        opacity: 0.45;
        pointer-events: none;
        transition: opacity 0.15s ease;
    }
    #audit-table-wrap .dataTables_wrapper > .row:last-child {
        margin: 0 !important;
        padding: 14px 20px !important;
        border-top: 1px solid #eef2f7;
        align-items: center;
    }
    #audit-table-wrap .dataTables_length label,
    #audit-table-wrap .dataTables_info {
        font-size: 12.5px;
        color: #64748b;
        margin: 0;
    }
    #audit-table-wrap .dataTables_paginate .pagination {
        margin: 0;
        gap: 4px;
    }
    #audit-table-wrap .dataTables_paginate .page-link {
        border-radius: 8px !important;
        border: 1px solid #e2e8f0;
        color: #475569;
        font-size: 12.5px;
        font-weight: 600;
        padding: 6px 11px;
        transition: all 0.15s ease;
    }
    #audit-table-wrap .dataTables_paginate .page-item.active .page-link {
        background: #1d4ed8;
        border-color: #1d4ed8;
        color: #ffffff;
    }
    #audit-table-wrap .dataTables_paginate .page-link:hover {
        background: #eff6ff;
        border-color: #bfdbfe;
        color: #1d4ed8;
    }
    #audit-table-wrap .dataTables_paginate .page-item.active .page-link:hover {
        background: #1e40af;
        color: #ffffff;
    }

    /* Table Header & Body */
    #audit-table {
        margin: 0 !important;
        border-collapse: collapse !important;
    }
    #audit-table thead th {
        background: #f8fafc !important;
        color: #1e3a8a !important;
        font-size: 11px !important;
        font-weight: 700 !important;
        text-transform: uppercase !important;
        letter-spacing: 0.45px !important;
        padding: 12px 14px !important;
        border-top: 1px solid #eef2f7 !important;
        border-bottom: 1px solid #e2e8f0 !important;
        white-space: nowrap !important;
    }
    #audit-table thead th:first-child {
        padding-left: 20px !important;
    }
    #audit-table thead th:last-child {
        padding-right: 20px !important;
    }
    #audit-table tbody td {
        padding: 13px 14px !important;
        vertical-align: middle !important;
        border-bottom: 1px solid #f1f5f9 !important;
        color: #1e293b;
        font-size: 13px;
    }
    #audit-table tbody td:first-child {
        padding-left: 20px !important;
    }
    #audit-table tbody td:last-child {
        padding-right: 20px !important;
    }
    #audit-table tbody tr {
        transition: background-color 0.14s ease;
    }
    #audit-table tbody tr:hover td {
        background-color: #f8fbff !important;
    }

    /* Cell Typography & Badges */
    .al-time-date {
        font-weight: 600;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
        font-size: 13px;
    }
    .al-time-clock {
        font-size: 11.5px;
        color: #64748b;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }
    .al-staff-name {
        font-weight: 600;
        color: #0f172a;
    }
    .al-type-pill {
        display: inline-flex;
        align-items: center;
        padding: 3px 10px;
        border-radius: 7px;
        font-size: 11.5px;
        font-weight: 600;
        white-space: nowrap;
        border: 1px solid transparent;
    }
    .al-type-pill--open {
        background: #f1f5f9;
        color: #334155;
        border-color: #e2e8f0;
    }
    .al-type-pill--change {
        background: #eff6ff;
        color: #1d4ed8;
        border-color: #bfdbfe;
    }
    .al-type-pill--request {
        background: #f5f3ff;
        color: #6d28d9;
        border-color: #ddd6fe;
    }
    .al-type-pill--auth {
        background: #fff7ed;
        color: #c2410c;
        border-color: #fed7aa;
    }
    .al-module-title {
        font-weight: 600;
        color: #0f172a;
        line-height: 1.3;
    }
    .al-module-sub {
        font-size: 12px;
        color: #64748b;
        line-height: 1.35;
        margin-top: 2px;
    }
    .al-ip-code {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 6px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        color: #475569;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 12px;
        white-space: nowrap;
    }

    /* Pegasus Dot-Pill Status Badge */
    .al-status {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        padding: 4px 12px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 600;
        white-space: nowrap;
        line-height: 1.25;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
    }
    .al-status::before {
        content: "";
        width: 7px;
        height: 7px;
        border-radius: 50%;
        display: inline-block;
        flex-shrink: 0;
    }
    .al-status--success {
        background: #f0fdf4;
        color: #15803d;
        border: 1px solid #86efac;
    }
    .al-status--success::before {
        background: #16a34a;
        box-shadow: 0 0 0 2px rgba(22, 163, 74, 0.22);
    }
    .al-status--failed {
        background: #fef2f2;
        color: #b91c1c;
        border: 1px solid #fca5a5;
    }
    .al-status--failed::before {
        background: #dc2626;
        box-shadow: 0 0 0 2px rgba(220, 38, 38, 0.22);
    }
    .al-status--redirect {
        background: #dbeafe;
        color: #1d4ed8;
        border: 1px solid #93c5fd;
    }
    .al-status--redirect::before {
        background: #2563eb;
        box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.22);
    }

    /* Action Icon Button (matches Pengiriman / Production Planning) */
    .al-act-btn {
        width: 34px;
        height: 34px;
        padding: 0;
        border-radius: 9px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #475569;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 15px;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .al-act-btn:hover {
        background: #eff6ff;
        border-color: #93c5fd;
        color: #1d4ed8;
        transform: translateY(-1px);
        box-shadow: 0 2px 6px rgba(37, 99, 235, 0.14);
    }
    .al-act-btn:active {
        transform: translateY(0);
    }

    /* Detail Modal — Pegasus Blue Header Theme */
    #audit-detail-modal .modal-content {
        border: none;
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0 24px 48px -12px rgba(15, 23, 42, 0.25);
    }
    #audit-detail-modal .al-modal-header {
        background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 100%);
        color: #ffffff;
        padding: 18px 22px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
    }
    #audit-detail-modal .al-modal-head-left {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }
    #audit-detail-modal .al-modal-icon {
        width: 40px;
        height: 40px;
        border-radius: 11px;
        background: rgba(255, 255, 255, 0.16);
        border: 1px solid rgba(255, 255, 255, 0.24);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        color: #ffffff;
        flex-shrink: 0;
    }
    #audit-detail-modal .al-modal-title {
        font-size: 16px;
        font-weight: 700;
        color: #ffffff;
        margin: 0;
        line-height: 1.25;
    }
    #audit-detail-modal .al-modal-sub {
        font-size: 12.5px;
        color: rgba(255, 255, 255, 0.84);
        margin: 2px 0 0;
    }
    #audit-detail-modal .al-modal-close {
        width: 34px;
        height: 34px;
        border-radius: 50%;
        border: none;
        background: rgba(255, 255, 255, 0.16);
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
        cursor: pointer;
        transition: background-color 0.15s ease;
        flex-shrink: 0;
    }
    #audit-detail-modal .al-modal-close:hover {
        background: rgba(255, 255, 255, 0.28);
    }
    #audit-detail-modal .al-meta-strip {
        display: grid;
        grid-template-columns: minmax(0, 1.05fr) auto minmax(0, 1.5fr) auto;
        align-items: start;
        gap: 16px;
        padding: 0 0 16px 0;
        margin-bottom: 18px;
        background: transparent;
        border-bottom: 1px solid #e2e8f0;
    }
    #audit-detail-modal .al-meta-item {
        min-width: 0;
    }
    #audit-detail-modal .al-meta-item + .al-meta-item {
        border-left: 1px solid #e2e8f0;
        padding-left: 16px;
    }
    #audit-detail-modal .al-meta-item--status {
        border-left: none !important;
        padding-left: 0 !important;
        text-align: right;
    }
    #audit-detail-modal .al-meta-lbl {
        display: block;
        font-size: 10.5px;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.45px;
        margin-bottom: 4px;
        white-space: nowrap;
        line-height: 1.2;
    }
    #audit-detail-modal .al-meta-val {
        font-size: 13px;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.35;
    }
    #audit-detail-modal .al-meta-sub {
        display: block;
        font-size: 11.5px;
        font-weight: 500;
        color: #64748b;
        margin-top: 2px;
    }
    @media (max-width: 767.98px) {
        #audit-detail-modal .al-meta-strip {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }
        #audit-detail-modal .al-meta-item + .al-meta-item {
            border-left: none;
            padding-left: 0;
        }
        #audit-detail-modal .al-meta-item--status {
            text-align: left;
        }
    }
    #audit-detail-modal .modal-body {
        padding: 20px 24px 22px;
        background: #ffffff;
    }
    #audit-detail-modal .al-sec + .al-sec {
        margin-top: 18px;
    }
    #audit-detail-modal .al-sec-head {
        display: flex;
        align-items: center;
        gap: 7px;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.55px;
        color: #1e3a8a;
        background: #f8fafc;
        border: 1px solid #eef2f7;
        border-radius: 8px;
        padding: 7px 12px;
        margin-bottom: 6px;
    }
    #audit-detail-modal .al-sec-head i {
        font-size: 13px;
        color: #2563eb;
    }
    #audit-detail-modal .al-kv-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        column-gap: 28px;
    }
    @media (max-width: 767.98px) {
        #audit-detail-modal .al-kv-grid {
            grid-template-columns: 1fr;
        }
    }
    #audit-detail-modal .al-kv-row {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: 12px;
        padding: 9px 4px;
        border-bottom: 1px solid #f1f5f9;
        min-width: 0;
    }
    #audit-detail-modal .al-kv-row--full {
        grid-column: 1 / -1;
    }
    #audit-detail-modal .al-kv-k {
        flex: 0 0 auto;
        font-size: 12px;
        font-weight: 500;
        color: #64748b;
        white-space: nowrap;
    }
    #audit-detail-modal .al-kv-v {
        font-size: 13px;
        font-weight: 600;
        color: #0f172a;
        text-align: right;
        word-break: break-word;
        line-height: 1.35;
    }
    #audit-detail-modal .al-kv-v.is-muted {
        color: #94a3b8;
        font-weight: 500;
    }
    #audit-detail-modal .al-tech-details {
        margin-top: 18px;
    }
    #audit-detail-modal .al-tech-details summary {
        width: 100%;
        font-size: 12.5px;
        font-weight: 600;
        color: #1e3a8a;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 9px 14px;
        cursor: pointer;
        user-select: none;
        list-style: none;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        transition: background-color 0.15s ease, border-color 0.15s ease;
    }
    #audit-detail-modal .al-tech-details summary:hover {
        background: #eff6ff;
        border-color: #bfdbfe;
    }
    #audit-detail-modal .al-tech-details summary::-webkit-details-marker {
        display: none;
    }
    #audit-detail-modal .al-tech-summary-left {
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
    #audit-detail-modal .al-tech-summary-left i {
        color: #2563eb;
    }
    #audit-detail-modal .al-tech-details[open] summary {
        border-radius: 10px 10px 0 0;
        border-bottom-color: #e2e8f0;
    }
    #audit-detail-modal .al-tech-details[open] .al-tech-chev {
        transform: rotate(180deg);
    }
    #audit-detail-modal .al-tech-chev {
        color: #64748b;
        transition: transform 0.18s ease;
    }
    #audit-detail-modal .al-tech-list {
        margin-top: 0;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-top: none;
        border-radius: 0 0 10px 10px;
        padding: 10px 14px;
    }
    #audit-detail-modal .al-tech-row {
        display: flex;
        gap: 12px;
        padding: 5px 0;
        border-bottom: 1px dashed #e2e8f0;
        font-size: 12px;
    }
    #audit-detail-modal .al-tech-row:last-child {
        border-bottom: none;
    }
    #audit-detail-modal .al-tech-k {
        flex: 0 0 155px;
        font-weight: 600;
        color: #64748b;
    }
    #audit-detail-modal .al-tech-v {
        flex: 1 1 auto;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        color: #1e293b;
        word-break: break-all;
    }
    #audit-detail-modal .modal-footer {
        padding: 12px 22px;
        border-top: 1px solid #e2e8f0;
        background: #ffffff;
    }
    #audit-detail-modal .al-btn-close-footer {
        height: 38px;
        padding: 0 18px;
        border-radius: 9px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        font-size: 13px;
        font-weight: 600;
    }
    #audit-detail-modal .al-btn-close-footer:hover {
        background: #f1f5f9;
        color: #0f172a;
    }
</style>
@endsection
@section('content')
<div class="page-wrapper">
    <div class="content container-fluid">
        <div class="al-page-header">
            <div class="al-page-title">
                <h4>Audit Log</h4>
                <p>Riwayat aktivitas pengguna lintas gudang</p>
            </div>
        </div>

        {{-- Filter Card (mirrors Pengiriman) --}}
        <div class="card al-filter-card" id="audit-filter-card">
            <div class="card-body">
                <form id="audit-filters" class="row g-3 align-items-end" autocomplete="off">
                    <div class="col-12 col-md-6 col-xl-3">
                        <label for="audit-range" class="al-filter-label">Tanggal</label>
                        <div class="al-date-wrap">
                            <input type="text" readonly id="audit-range" class="form-control al-input-date" placeholder="Pilih rentang / hari">
                            <i class="fe fe-calendar al-date-ic"></i>
                        </div>
                    </div>
                    <div class="col-12 col-md-6 col-xl-2">
                        <label for="audit-staff" class="al-filter-label">Pengguna</label>
                        <select id="audit-staff" class="form-select">
                            <option value="">Semua Pengguna</option>
                            @foreach($staff as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-4 col-xl-2">
                        <label for="audit-type" class="al-filter-label">Aktivitas</label>
                        <select id="audit-type" class="form-select">
                            <option value="">Semua</option>
                            <option value="open">Buka halaman</option>
                            <option value="change">Perubahan</option>
                            <option value="request">Request</option>
                            <option value="auth">Login / Logout</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4 col-xl-2">
                        <label for="audit-outcome" class="al-filter-label">Status</label>
                        <select id="audit-outcome" class="form-select">
                            <option value="">Semua Status</option>
                            <option value="success">Berhasil</option>
                            <option value="failed">Gagal</option>
                            <option value="redirect">Dialihkan</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4 col-xl-2">
                        <label for="audit-warehouse" class="al-filter-label">Gudang</label>
                        <select id="audit-warehouse" class="form-select">
                            <option value="">Semua</option>
                            @foreach($warehouses as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-xl-1">
                        <button type="button" id="audit-reset" class="btn al-btn-reset">
                            <i class="fe fe-rotate-ccw"></i> Reset
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Table Card (mirrors Pengiriman) --}}
        <div class="card al-table-card" id="audit-table-card">
            <div class="al-table-top">
                <div class="al-search-pill">
                    <i class="fe fe-search al-search-ic"></i>
                    <input type="text" id="audit-search" class="form-control" placeholder="Cari Audit Log...">
                </div>
            </div>

            <div id="audit-error" class="alert alert-danger d-none mx-3 mb-3" role="alert">Daftar aktivitas gagal dimuat. Coba ulangi filter.</div>

            <div class="table-responsive position-relative dt-pending" id="audit-table-wrap" aria-busy="true">
                <div class="dt-skeleton" aria-hidden="true">
                    <div class="dt-skeleton-head" style="grid-template-columns: 1.1fr 1fr 0.9fr 1.6fr 1.6fr 0.9fr 0.8fr 0.5fr">
                        @for($i = 0; $i < 8; $i++)<span style="width: 65%"></span>@endfor
                    </div>
                    <div class="dt-skeleton-body">
                        @for($i = 0; $i < 6; $i++)
                            <div class="dt-skeleton-row" style="grid-template-columns: 1.1fr 1fr 0.9fr 1.6fr 1.6fr 0.9fr 0.8fr 0.5fr">
                                @for($col = 0; $col < 8; $col++)<span class="{{ $col === 6 ? 'skel-badge' : 'skel-text' }}" style="width: 72%"></span>@endfor
                            </div>
                        @endfor
                    </div>
                </div>
                <table class="table table-hover align-middle w-100" id="audit-table" data-url="{{ route('getAuditLogs') }}">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Pengguna</th>
                            <th>Aktivitas</th>
                            <th>Modul</th>
                            <th>Gudang</th>
                            <th>IP Address</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="audit-detail-modal" tabindex="-1" aria-labelledby="audit-detail-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="al-modal-header">
                <div class="al-modal-head-left">
                    <span class="al-modal-icon"><i class="fe fe-activity"></i></span>
                    <div>
                        <h5 class="al-modal-title" id="audit-detail-title">Detail Aktivitas</h5>
                        <p class="al-modal-sub" id="audit-detail-subtitle">Informasi lengkap catatan audit</p>
                    </div>
                </div>
                <button type="button" class="al-modal-close" data-bs-dismiss="modal" aria-label="Tutup">
                    <i class="fe fe-x"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="al-meta-strip" id="audit-detail-meta"></div>
                <div id="audit-detail-content"></div>
                <details class="al-tech-details">
                    <summary>
                        <span class="al-tech-summary-left">
                            <i class="fe fe-code"></i> Detail Teknis
                        </span>
                        <i class="fe fe-chevron-down al-tech-chev"></i>
                    </summary>
                    <div class="al-tech-list" id="audit-technical-content"></div>
                </details>
            </div>
            <div class="modal-footer">
                <button class="btn al-btn-close-footer" type="button" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
@endsection
@section('custom_js')
<script src="{{ asset('Custom_js/Backoffice/System/AuditLog.js') }}?v={{ filemtime(public_path('Custom_js/Backoffice/System/AuditLog.js')) }}"></script>
@endsection
