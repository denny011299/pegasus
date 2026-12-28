<?php $page = 'production-planning'; ?>
@extends(!empty($ppFullscreen) ? 'layout.fullscreen' : 'layout.mainlayout')
@section('custom_css')
    <link rel="stylesheet" href="{{ asset('assets/plugins/daterangepicker/daterangepicker.css') }}">
<style>
    .daterangepicker {
        z-index: 1060 !important;
    }
    /* KPI Strip — Equal-Width Enterprise Cards */
    #pp-summary-cards {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 12px;
        margin-bottom: 16px;
    }
    @media (max-width: 1280px) {
        #pp-summary-cards { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (max-width: 640px) {
        #pp-summary-cards { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    .pp-kpi-card {
        --kpi-accent: #6366f1;
        --kpi-bg: #f5f3ff;
        --kpi-ink: #6d28d9;
        position: relative;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 13px 15px 14px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 10px;
        min-width: 0;
        overflow: hidden;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
        transition: border-color 0.18s ease, box-shadow 0.18s ease, transform 0.18s ease;
    }
    .pp-kpi-card::before {
        content: "";
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 3px;
        background: var(--kpi-accent);
        opacity: 0.85;
    }
    .pp-kpi-card:hover {
        transform: translateY(-1px);
        border-color: #cbd5e1;
        box-shadow: 0 6px 16px -8px rgba(15, 23, 42, 0.14);
    }
    .pp-kpi-card--violet { --kpi-accent: #8b5cf6; --kpi-bg: #f5f3ff; --kpi-ink: #7c3aed; }
    .pp-kpi-card--orange { --kpi-accent: #f97316; --kpi-bg: #fff7ed; --kpi-ink: #ea580c; }
    .pp-kpi-card--blue   { --kpi-accent: #3b82f6; --kpi-bg: #eff6ff; --kpi-ink: #2563eb; }
    .pp-kpi-card--indigo { --kpi-accent: #6366f1; --kpi-bg: #eef2ff; --kpi-ink: #4f46e5; }
    .pp-kpi-card--sky    { --kpi-accent: #0ea5e9; --kpi-bg: #f0f9ff; --kpi-ink: #0284c7; }
    .pp-kpi-card--green  { --kpi-accent: #10b981; --kpi-bg: #ecfdf5; --kpi-ink: #059669; }

    .pp-kpi-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        min-width: 0;
    }
    .pp-kpi-label {
        font-size: 12px;
        font-weight: 600;
        color: #64748b;
        line-height: 1.3;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        min-width: 0;
    }
    .pp-kpi-icon {
        width: 30px;
        height: 30px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 30px;
        font-size: 14px;
        background: var(--kpi-bg);
        color: var(--kpi-ink);
    }
    .pp-kpi-bottom {
        display: flex;
        align-items: baseline;
        gap: 6px;
        min-width: 0;
    }
    .pp-kpi-val {
        font-size: 24px;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.1;
        letter-spacing: -0.02em;
        font-variant-numeric: tabular-nums;
    }
    .pp-kpi-sub {
        font-size: 12px;
        font-weight: 500;
        color: #94a3b8;
        white-space: nowrap;
    }
    /* First load: jangan tampilkan "0" palsu di KPI */
    #pp-summary-cards.is-loading .pp-kpi-val {
        color: transparent !important;
        background: linear-gradient(90deg, #e2e8f0 25%, #f1f5f9 50%, #e2e8f0 75%);
        background-size: 200% 100%;
        animation: ppKpiShimmer 1.1s ease-in-out infinite;
        border-radius: 6px;
        min-width: 2.2rem;
        height: 1.5rem;
        display: inline-block;
        vertical-align: middle;
    }
    #pp-summary-cards.is-loading .pp-kpi-sub {
        opacity: 0.35;
    }
    @keyframes ppKpiShimmer {
        0% { background-position: 200% 0; }
        100% { background-position: -200% 0; }
    }

    /* Filter Bar — seragam, presisi, rapi & ter-align sempurna */
    .pp-filter-box {
        background: #ffffff !important;
        border-bottom: 1px solid #e2e8f0 !important;
        padding: 12px 16px !important;
        position: relative;
        z-index: 5;
        overflow: visible !important;
    }
    .pp-filter-box label {
        display: block !important;
        height: 14px !important;
        line-height: 14px !important;
        font-size: 11px !important;
        font-weight: 700 !important;
        color: #64748b !important;
        text-transform: uppercase !important;
        letter-spacing: 0.35px !important;
        margin-bottom: 6px !important;
        white-space: nowrap !important;
    }

    /* Select2 di filter halaman — dropdown ke body; jangan kepotong tab-pane */
    #pp-pane-planning,
    #pp-pane-planning .tab-pane,
    #pp-pane-job,
    #pp-pane-histori,
    .tab-content:has(#pp-pane-planning) {
        overflow: visible !important;
    }

    /* Standard Height & Sizing for ALL Filter Controls (Date, Select, Select2, Buttons) */
    .pp-filter-box .cal-icon input.form-control,
    .pp-filter-box .cal-icon input,
    .pp-filter-box input.form-control,
    .pp-filter-box .form-control,
    .pp-filter-box .form-select,
    .pp-filter-box .select2-container--default .select2-selection--single,
    .pp-filter-box .select2-container .select2-selection--single,
    .pp-filter-box .btn {
        height: 38px !important;
        min-height: 38px !important;
        max-height: 38px !important;
        font-size: 13px !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 8px !important;
        box-sizing: border-box !important;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.02) !important;
        transition: border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease !important;
    }

    /* Date Range Input */
    .pp-filter-box .cal-icon {
        position: relative !important;
        width: 100% !important;
    }
    .pp-filter-box .cal-icon input.form-control,
    .pp-filter-box .cal-icon input,
    .pp-filter-box #pp_filter_date,
    .pp-filter-box #pp_job_filter_date,
    .pp-filter-box #pp_bahan_filter_date,
    .pp-filter-box #pp_histori_filter_date {
        padding-left: 12px !important;
        padding-right: 38px !important;
        font-weight: 500 !important;
        color: #1e293b !important;
        background: #ffffff !important;
        cursor: pointer !important;
    }
    .pp-filter-box .cal-icon:after,
    .pp-filter-box .cal-icon-info:after {
        top: 50% !important;
        transform: translateY(-50%) !important;
        right: 12px !important;
        font-size: 15px !important;
        color: #64748b !important;
        pointer-events: none !important;
    }
    .pp-filter-box .cal-icon input.form-control:hover,
    .pp-filter-box .cal-icon input:hover,
    .pp-filter-box .form-select:hover,
    .pp-filter-box .select2-container--default .select2-selection--single:hover {
        border-color: #94a3b8 !important;
    }
    .pp-filter-box .cal-icon input.form-control:focus,
    .pp-filter-box .cal-icon input:focus,
    .pp-filter-box .form-select:focus,
    .pp-filter-box .select2-container--default.select2-container--open .select2-selection--single,
    .pp-filter-box .select2-container--default.select2-container--focus .select2-selection--single {
        border-color: #2563eb !important;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
        outline: none !important;
    }

    /* Standard Select Dropdown */
    .pp-filter-box .form-select {
        padding-left: 12px !important;
        padding-right: 32px !important;
        font-weight: 500 !important;
        color: #1e293b !important;
        background-color: #ffffff !important;
        cursor: pointer !important;
    }

    /* Select2 Single Selection */
    .pp-filter-box .select2-container {
        width: 100% !important;
        z-index: 6;
    }
    .pp-filter-box .select2-container--default .select2-selection--single,
    .pp-filter-box .select2-container .select2-selection--single {
        background-color: #ffffff !important;
        display: flex !important;
        align-items: center !important;
        padding: 0 !important;
    }
    .pp-filter-box .select2-container--default .select2-selection--single .select2-selection__rendered,
    .pp-filter-box .select2-container .select2-selection__rendered {
        line-height: 36px !important;
        padding-left: 12px !important;
        padding-right: 28px !important;
        color: #1e293b !important;
        font-size: 13px !important;
        font-weight: 500 !important;
        width: 100% !important;
        display: block !important;
    }
    .pp-filter-box .select2-container--default .select2-selection--single .select2-selection__placeholder,
    .pp-filter-box .select2-container .select2-selection__placeholder {
        color: #94a3b8 !important;
        font-weight: 400 !important;
        font-size: 13px !important;
    }
    .pp-filter-box .select2-container--default .select2-selection--single .select2-selection__arrow,
    .pp-filter-box .select2-container .select2-selection__arrow {
        height: 38px !important;
        width: 26px !important;
        top: 0 !important;
        right: 8px !important;
        position: absolute !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        pointer-events: none !important;
    }
    .pp-filter-box .select2-container--default .select2-selection--single .select2-selection__arrow b {
        position: static !important;
        display: inline-block !important;
        width: 6px !important;
        height: 6px !important;
        padding: 0 !important;
        margin: 0 !important;
        border: none !important;
        border-right: 1.5px solid #64748b !important;
        border-bottom: 1.5px solid #64748b !important;
        transform: rotate(45deg) !important;
        -webkit-transform: rotate(45deg) !important;
        transition: transform 0.2s ease, border-color 0.2s ease !important;
    }
    .pp-filter-box .select2-container--default.select2-container--open .select2-selection--single .select2-selection__arrow b {
        transform: rotate(-135deg) !important;
        -webkit-transform: rotate(-135deg) !important;
        border-color: #2563eb !important;
        margin-top: 2px !important;
    }
    .pp-filter-box .select2-container--default .select2-selection--single .select2-selection__clear,
    .pp-filter-box .select2-container .select2-selection__clear {
        height: 36px !important;
        line-height: 36px !important;
        margin-right: 20px !important;
        font-size: 14px !important;
        color: #94a3b8 !important;
    }

    /* Buttons (Reset & Action) */
    .pp-filter-box .btn {
        padding: 0 14px !important;
        font-weight: 600 !important;
        font-size: 12.5px !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 6px !important;
        white-space: nowrap !important;
    }
    .pp-filter-box .btn.pp-btn-icon-square {
        width: 38px !important;
        min-width: 38px !important;
        max-width: 38px !important;
        padding: 0 !important;
        flex: 0 0 38px !important;
    }
    .pp-filter-box .btn-outline-secondary {
        background-color: #ffffff !important;
        color: #475569 !important;
        border-color: #cbd5e1 !important;
    }
    .pp-filter-box .btn-outline-secondary:hover {
        background-color: #f8fafc !important;
        border-color: #94a3b8 !important;
        color: #0f172a !important;
    }
    .pp-filter-box .btn-outline-primary {
        background-color: #eff6ff !important;
        border-color: #bfdbfe !important;
        color: #2563eb !important;
    }
    .pp-filter-box .btn-outline-primary:hover {
        background-color: #2563eb !important;
        border-color: #2563eb !important;
        color: #ffffff !important;
    }

    /* Segmented Control Tabs — proporsional & nyaman */
    .custom-premium-tabs {
        background-color: #f1f5f9;
        padding: 5px !important;
        border-radius: 12px !important;
        gap: 4px !important;
        box-shadow: inset 0 1px 3px rgba(0,0,0,0.02);
    }
    .custom-premium-tabs .nav-link {
        padding: 8px 18px !important;
        font-size: 13.5px !important;
        border-radius: 8px !important;
        font-weight: 600 !important;
        color: #64748b;
        transition: all 0.2s ease;
    }
    .custom-premium-tabs .nav-link:hover:not(.active) {
        color: #1e293b;
        background: rgba(255,255,255,0.6);
    }
    .custom-premium-tabs .nav-link.active {
        color: #2563eb !important;
        background-color: #ffffff !important;
        box-shadow: 0 2px 6px rgba(0,0,0,0.06), 0 1px 2px rgba(0,0,0,0.04) !important;
    }
    .custom-premium-tabs .nav-link i {
        font-size: 14px !important;
    }

    .pp-status {
        display: inline-flex !important;
        align-items: center !important;
        gap: 6px !important;
        padding: 4px 12px !important;
        border-radius: 999px !important;
        font-size: 12px !important;
        font-weight: 600 !important;
        white-space: nowrap !important;
        line-height: 1.25 !important;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04) !important;
        letter-spacing: 0.2px !important;
    }
    .pp-status::before {
        content: "";
        width: 7px;
        height: 7px;
        border-radius: 50%;
        display: inline-block;
        flex-shrink: 0;
    }
    .pp-status.draft {
        background: #fff7ed !important;
        color: #c2410c !important;
        border: 1px solid #fdba74 !important;
    }
    .pp-status.draft::before {
        background: #ea580c;
        box-shadow: 0 0 0 2px rgba(234, 88, 12, 0.25);
    }
    .pp-status.awaiting_ops,
    .pp-status.waiting_ops,
    .pp-status.warning {
        background: #fefce8 !important;
        color: #854d0e !important;
        border: 1px solid #fef08a !important;
    }
    .pp-status.awaiting_ops::before,
    .pp-status.waiting_ops::before,
    .pp-status.warning::before {
        background: #eab308;
        box-shadow: 0 0 0 2px rgba(234, 179, 8, 0.25);
    }
    .pp-status.awaiting_qc {
        background: #dbeafe !important;
        color: #1d4ed8 !important;
        border: 1px solid #93c5fd !important;
    }
    .pp-status.awaiting_qc::before {
        background: #2563eb;
        box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.25);
    }
    .pp-status.released {
        background: #eff6ff !important;
        color: #1d4ed8 !important;
        border: 1px solid #93c5fd !important;
    }
    .pp-status.released::before {
        background: #2563eb;
        box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.25);
    }
    .pp-status.work_order {
        background: #f5f3ff !important;
        color: #6d28d9 !important;
        border: 1px solid #c4b5fd !important;
    }
    .pp-status.work_order::before {
        background: #7c3aed;
        box-shadow: 0 0 0 2px rgba(124, 58, 237, 0.25);
    }
    .pp-status.inprod {
        background: #dbeafe !important;
        color: #1d4ed8 !important;
        border: 1px solid #93c5fd !important;
    }
    .pp-status.inprod::before {
        background: #2563eb;
        box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.25);
    }
    .pp-status.done {
        background: #f0fdf4 !important;
        color: #15803d !important;
        border: 1px solid #86efac !important;
    }
    .pp-status.done::before {
        background: #16a34a;
        box-shadow: 0 0 0 2px rgba(22, 163, 74, 0.25);
    }

    /* Badge Pill Status Stok Bahan / Produk */
    .pp-stock-pill {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 6px !important;
        padding: 3.5px 11px !important;
        border-radius: 999px !important;
        font-size: 11.5px !important;
        font-weight: 600 !important;
        line-height: 1.25 !important;
        white-space: nowrap !important;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03) !important;
    }
    .pp-stock-pill::before {
        content: "";
        width: 6.5px;
        height: 6.5px;
        border-radius: 50%;
        display: inline-block;
        flex-shrink: 0;
    }
    .pp-stock-pill--ok {
        background: #ecfdf5 !important;
        color: #065f46 !important;
        border: 1px solid #a7f3d0 !important;
    }
    .pp-stock-pill--ok::before {
        background: #10b981;
        box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.25);
    }
    .pp-stock-pill--short {
        background: #fff1f2 !important;
        color: #9f1239 !important;
        border: 1px solid #fecdd3 !important;
    }
    .pp-stock-pill--short::before {
        background: #f43f5e;
        box-shadow: 0 0 0 2px rgba(244, 63, 94, 0.25);
    }

    /* Badge merah total di tab (realtime) */
    .pp-tab-badge {
        display: inline-flex !important;
        align-items: center;
        justify-content: center;
        min-width: 19px;
        height: 19px;
        padding: 0 6px;
        border-radius: 999px !important;
        background: #dc2626 !important;
        color: #fff !important;
        font-size: 10.5px !important;
        font-weight: 700 !important;
        line-height: 1 !important;
        margin-left: 4px;
    }
    .pp-tab-badge.is-empty {
        display: none !important;
    }
    .pp-tab-badge.is-pending {
        display: inline-flex !important;
        background: #e2e8f0 !important;
        color: transparent !important;
        min-width: 22px;
        background-image: linear-gradient(90deg, #e2e8f0 25%, #f8fafc 50%, #e2e8f0 75%);
        background-size: 200% 100%;
        animation: ppKpiShimmer 1.1s ease-in-out infinite;
    }

    /* Table spacing — selaras Stok Produk (#tableStock: th 14/16, td 12/16) */
    #tablePpPlanning,
    #tablePpJob,
    #tablePpHistori {
        width: 100% !important;
    }
    #tablePpPlanning th,
    #tablePpPlanning td,
    #tablePpJob th,
    #tablePpJob td,
    #tablePpHistori th,
    #tablePpHistori td {
        vertical-align: middle;
        padding: 12px 16px !important;
    }
    #tablePpPlanning thead th,
    #tablePpJob thead th,
    #tablePpHistori thead th {
        white-space: nowrap !important;
        color: #0F0033;
        font-size: 13px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .3px;
        background: linear-gradient(320deg, #ddeeff 0%, #DBECFF 100%);
        border-bottom: 0;
        padding: 14px 16px !important;
    }
    #tablePpPlanning tbody td,
    #tablePpJob tbody td,
    #tablePpHistori tbody td {
        color: #334155;
        font-size: 13px;
        font-family: inherit;
        border-bottom: 1px solid #eef2f7;
        background: #fff;
    }
    #tablePpPlanning .pp-cell-text,
    #tablePpPlanning .pp-item-count,
    #tablePpPlanning .pp-qty-num,
    #tablePpPlanning .pp-qty-unit,
    #tablePpHistori .pp-cell-text,
    #tablePpHistori .pp-item-count,
    #tablePpHistori .pp-qty-num,
    #tablePpHistori .pp-qty-unit,
    #tablePpJob .pp-cell-text,
    #tablePpJob .pp-item-count,
    #tablePpJob .pp-qty-num,
    #tablePpJob .pp-qty-unit {
        font-size: 13px !important;
        font-family: inherit !important;
        font-weight: 600;
        line-height: 1.35;
        color: #0f172a;
    }
    #tablePpPlanning .pp-cell-code,
    #tablePpHistori .pp-cell-code,
    #tablePpJob .pp-cell-code,
    .pp-stage-table .pp-cell-code {
        color: #2563eb !important;
    }
    .pp-date-code {
        display: flex;
        flex-direction: column;
        gap: 2px;
        line-height: 1.25;
        min-width: 0;
    }
    .pp-date-code .pp-cell-code {
        font-size: 12.5px !important;
        font-weight: 700;
        white-space: nowrap;
    }
    .pp-date-code .pp-cell-date {
        font-size: 11px !important;
        font-weight: 500;
        color: #64748b !important;
        white-space: nowrap;
    }
    #tablePpPlanning .pp-qty-line,
    #tablePpHistori .pp-qty-line,
    #tablePpJob .pp-qty-line {
        display: flex;
        justify-content: center;
        align-items: baseline;
        gap: 5px;
        white-space: nowrap;
    }
    #tablePpPlanning .pp-qty-unit,
    #tablePpHistori .pp-qty-unit,
    #tablePpJob .pp-qty-unit {
        color: #0f172a !important;
        font-weight: 600 !important;
    }
    #tablePpPlanning .pp-item-count,
    #tablePpHistori .pp-item-count,
    #tablePpJob .pp-item-count {
        color: #334155 !important;
    }
    #tablePpPlanning tbody tr {
        transition: all 0.15s ease;
    }
    #tablePpPlanning tbody tr:hover td {
        background-color: #f8fafc !important;
    }
    #tablePpPlanning-wrap {
        position: relative;
        min-height: 0;
    }
    #tablePpPlanning-wrap.dt-pending {
        min-height: 280px;
    }
    #tablePpPlanning tbody td.dataTables_empty {
        height: 180px;
        vertical-align: middle !important;
        color: #94a3b8;
        font-size: 13px;
    }
    .pp-stages-card .pp-stage-pane .table-responsive,
    .pp-stage-card .table-responsive {
        min-height: 200px;
    }
    .pp-stage-table tbody td.dataTables_empty {
        height: 140px;
        vertical-align: middle !important;
    }
    #tablePpPlanning_wrapper .dataTables_processing {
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
        font-size: 13px;
    }
    #tablePpPlanning-wrap:not(.is-loading) .dataTables_processing {
        display: none !important;
    }
    #tablePpPlanning-wrap.is-loading .dataTables_processing {
        display: flex !important;
        /* Overlay loading jangan makan klik tombol aksi */
        pointer-events: none !important;
    }
    #tablePpPlanning-wrap.is-loading tbody {
        opacity: 0.45;
        /* Tetap bisa klik view/hapus meski sedang refresh */
        pointer-events: auto !important;
    }
    #tablePpPlanning-wrap .dataTables_processing {
        pointer-events: none !important;
    }

    #tablePpPlanning .btn-action-icon,
    #tablePpHistori .btn-action-icon,
    #tablePpJob .btn-action-icon {
        width: 28px;
        height: 28px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 6px;
        color: #64748b;
        background: #fff;
        border: 1px solid #e2e8f0;
        transition: all 0.15s ease;
        pointer-events: auto !important;
        position: relative;
        z-index: 2;
    }
    #tablePpPlanning .btn-action-icon.is-disabled,
    #tablePpPlanning .btn-action-icon[aria-disabled="true"] {
        opacity: 0.4;
        pointer-events: none;
        cursor: not-allowed;
        color: #94a3b8;
        background: #f8fafc;
    }
    #tablePpPlanning .btn-action-icon:hover,
    #tablePpHistori .btn-action-icon:hover,
    #tablePpJob .btn-action-icon:hover {
        color: #2563eb;
        background: #eff6ff;
        border-color: #bfdbfe;
    }
    /* Delete: hover merah (harus setelah rule biru umum) */
    #tablePpPlanning .btn-action-icon.btn-pp-delete:not(.is-disabled):hover,
    #tablePpHistori .btn-action-icon.btn-pp-delete:not(.is-disabled):hover {
        color: #dc2626 !important;
        background: #fef2f2 !important;
        border-color: #fecaca !important;
    }
    /* Kolom Aksi rata tengah */
    #tablePpPlanning th:last-child,
    #tablePpPlanning td:last-child,
    #tablePpJob th:last-child,
    #tablePpJob td:last-child,
    #tablePpHistori th:last-child,
    #tablePpHistori td:last-child {
        text-align: center !important;
        vertical-align: middle !important;
    }
    #tablePpPlanning td:last-child .d-flex,
    #tablePpJob td:last-child .d-flex,
    #tablePpHistori td:last-child .d-flex {
        justify-content: center !important;
    }

    /* Histori / Job — spacing sudah di shared block di atas; sisanya state & processing */
    #tablePpHistori tbody tr:hover td,
    #tablePpJob tbody tr:hover td,
    #tablePpPlanning tbody tr:hover td { background-color: #f8fafc !important; }
    #tablePpHistori-wrap,
    #tablePpJob-wrap {
        position: relative;
        min-height: 0;
    }
    #tablePpHistori-wrap.dt-pending,
    #tablePpJob-wrap.dt-pending {
        min-height: 280px;
    }
    #tablePpHistori tbody td.dataTables_empty,
    #tablePpJob tbody td.dataTables_empty {
        height: 180px;
        vertical-align: middle !important;
        color: #94a3b8;
        font-size: 13px;
    }
    #tablePpHistori_wrapper .dataTables_processing {
        position: absolute !important;
        top: 0 !important; left: 0 !important; right: 0 !important; bottom: 0 !important;
        width: 100% !important; height: 100% !important;
        margin: 0 !important; padding: 0 !important; border: 0 !important;
        border-radius: 8px;
        background: rgba(255, 255, 255, 0.72) !important;
        z-index: 20;
        display: flex !important;
        align-items: center; justify-content: center;
        color: #1e293b; font-weight: 600; font-size: 13px;
    }
    #tablePpHistori-wrap:not(.is-loading) .dataTables_processing { display: none !important; }
    #tablePpHistori-wrap.is-loading .dataTables_processing { display: flex !important; }
    #tablePpHistori-wrap.is-loading tbody { opacity: 0.45; pointer-events: none; }

    #tablePpJob tbody tr {
        transition: all 0.15s ease;
    }
    #tablePpJob_wrapper .dataTables_processing {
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
    #tablePpJob-wrap:not(.is-loading) .dataTables_processing { display: none !important; }
    #tablePpJob-wrap.is-loading .dataTables_processing { display: flex !important; }
    #tablePpJob-wrap.is-loading tbody { opacity: 0.45; pointer-events: none; }
    #tablePpJob .btn-action-icon {
        width: 32px;
        height: 32px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        color: #64748b;
        background: #fff;
        border: 1px solid #e2e8f0;
        transition: all 0.15s ease;
    }
    #tablePpJob .btn-action-icon:hover {
        color: #2563eb;
        background: #eff6ff;
        border-color: #bfdbfe;
    }

    /* 4 Stage Tables (Unified Card Table) */
    .pp-stage-card {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        overflow: hidden;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
    }
    .card.pp-stage-card .card-header,
    .pp-stage-card .card-header {
        background: #fff !important;
        border-bottom: 1px solid #e2e8f0 !important;
        padding: 8px 14px !important;
        min-height: auto !important;
    }
    .pp-stage-icon {
        width: 26px;
        height: 26px;
        border-radius: 6px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 13px;
        flex-shrink: 0;
    }
    .stage-icon-warning { background: #fef3c7; color: #d97706; }
    .stage-icon-primary { background: #eff6ff; color: #2563eb; }
    .stage-icon-info    { background: #e0f2fe; color: #0284c7; }
    .stage-icon-success { background: #dcfce7; color: #15803d; }

    .pp-stage-title {
        font-size: 13.5px;
        font-weight: 700;
        color: #1e293b;
        margin: 0;
    }
    .pp-stage-badge {
        font-size: 11px !important;
        font-weight: 600 !important;
        padding: 3px 8px !important;
        border-radius: 20px !important;
        line-height: 1.2 !important;
    }
    .badge-stage-warning { background: #fef3c7 !important; color: #b45309 !important; border: 1px solid #fde68a !important; }
    .badge-stage-primary { background: #eff6ff !important; color: #1d4ed8 !important; border: 1px solid #bfdbfe !important; }
    .badge-stage-info    { background: #e0f2fe !important; color: #0369a1 !important; border: 1px solid #bae6fd !important; }
    .badge-stage-success { background: #dcfce7 !important; color: #15803d !important; border: 1px solid #bbf7d0 !important; }

    .pp-stage-table {
        width: 100% !important;
        table-layout: fixed;
        margin-bottom: 0 !important;
    }
    .pp-stage-table th,
    .pp-stage-table td {
        vertical-align: middle;
        padding: 8px 12px !important;
    }
    .pp-stage-table thead th {
        color: #475569;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .3px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .pp-stage-table tbody td {
        color: #334155;
        font-size: 12px;
        border-bottom: 1px solid #f1f5f9;
        background: #fff;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .pp-stage-table tbody tr:last-child td {
        border-bottom: none;
    }
    .pp-stage-table tbody tr:hover td {
        background-color: #f8fafc !important;
    }
    .pp-stage-table .btn-action-icon {
        width: 28px !important;
        height: 28px !important;
        min-width: 28px !important;
        font-size: 12px !important;
    }
    .pp-stage-card .table-responsive {
        min-height: 180px;
        overflow-x: hidden !important;
        display: flex;
        flex-direction: column;
        flex: 1 1 auto;
    }
    .pp-stage-card .dataTables_wrapper {
        display: flex !important;
        flex-direction: column;
        flex: 1 1 auto;
        min-height: 100%;
        width: 100%;
    }
    .pp-stage-card .dataTables_wrapper::after {
        display: none !important;
    }
    .pp-stage-card .dataTables_wrapper > table {
        order: 1;
        width: 100% !important;
    }
    .pp-stage-card .dataTables_paginate {
        order: 2;
        margin: auto 0 0 0 !important;
        padding: 8px 6px !important;
        border-top: 1px solid #f1f5f9 !important;
        background: #fff !important;
        display: flex !important;
        justify-content: center !important;
        align-items: center !important;
        gap: 2px !important;
        width: 100%;
        flex-shrink: 0;
        float: none !important;
        overflow-x: auto !important;
        overflow-y: hidden !important;
    }
    .pp-stage-card .dataTables_paginate .pagination {
        display: inline-flex !important;
        flex-wrap: nowrap !important;
        justify-content: center !important;
        align-items: center !important;
        gap: 3px !important;
        margin: 0 !important;
        white-space: nowrap !important;
        flex-shrink: 0 !important;
    }
    .pp-stage-card .dataTables_paginate .paginate_button,
    .pp-stage-card .dataTables_paginate .page-item {
        margin: 0 !important;
        float: none !important;
        flex: 0 0 auto !important;
    }
    .pp-stage-card .dataTables_paginate .paginate_button .page-link,
    .pp-stage-card .dataTables_paginate .page-link,
    .pp-stage-card .dataTables_paginate .paginate_button {
        min-width: 26px !important;
        width: auto !important;
        height: 26px !important;
        padding: 0 6px !important;
        line-height: 24px !important;
        font-size: 11px !important;
        font-weight: 600 !important;
        border-radius: 6px !important;
        margin: 0 !important;
        border: 1px solid #cbd5e1 !important;
        background: #fff !important;
        color: #0f172a !important;
        box-shadow: none !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        white-space: nowrap !important;
    }
    .pp-stage-card .dataTables_paginate .paginate_button.previous .page-link,
    .pp-stage-card .dataTables_paginate .paginate_button.next .page-link {
        margin: 0 !important;
    }
    .pp-stage-card .dataTables_paginate span {
        display: inline-flex !important;
        align-items: center !important;
        flex-wrap: nowrap !important;
        gap: 3px !important;
        flex: 0 0 auto !important;
        white-space: nowrap !important;
    }
    .pp-stage-card .dataTables_paginate .paginate_button.current,
    .pp-stage-card .dataTables_paginate .paginate_button.current .page-link,
    .pp-stage-card .dataTables_paginate .page-item.active .page-link {
        background: #eff6ff !important;
        color: #1d4ed8 !important;
        border-color: #2563eb !important;
        font-weight: 700 !important;
        box-shadow: inset 0 0 0 1px #2563eb !important;
    }
    .pp-stage-card .dataTables_paginate .paginate_button:hover:not(.current):not(.disabled) .page-link,
    .pp-stage-card .dataTables_paginate .paginate_button:hover:not(.current):not(.disabled),
    .pp-stage-card .dataTables_paginate .page-item:not(.active):not(.disabled) .page-link:hover {
        background: #f8fafc !important;
        color: #1d4ed8 !important;
        border-color: #93c5fd !important;
    }
    .pp-stage-card .dataTables_paginate .paginate_button.disabled,
    .pp-stage-card .dataTables_paginate .paginate_button.disabled .page-link,
    .pp-stage-card .dataTables_paginate .page-item.disabled .page-link {
        opacity: 0.45 !important;
        cursor: not-allowed !important;
        background: #f8fafc !important;
        color: #94a3b8 !important;
    }

    /* Footer DT: Show entries kiri + pagination kanan — satu baris di bawah tabel */
    #tablePpPlanning_wrapper,
    #tablePpJob_wrapper,
    #tablePpHistori_wrapper {
        display: grid !important;
        grid-template-columns: 1fr auto;
        grid-template-areas:
            "table table"
            "length paginate";
        align-items: center;
        column-gap: 12px;
        row-gap: 10px;
        width: 100%;
        min-height: 0 !important;
        padding-bottom: 10px;
    }
    #tablePpPlanning_wrapper::after,
    #tablePpJob_wrapper::after,
    #tablePpHistori_wrapper::after {
        display: none !important;
    }
    #tablePpPlanning_wrapper > .dataTables_filter,
    #tablePpJob_wrapper > .dataTables_filter,
    #tablePpHistori_wrapper > .dataTables_filter,
    #tablePpPlanning_wrapper > .dt-buttons,
    #tablePpJob_wrapper > .dt-buttons,
    #tablePpHistori_wrapper > .dt-buttons {
        display: none !important;
    }
    #tablePpPlanning_wrapper > table,
    #tablePpJob_wrapper > table,
    #tablePpHistori_wrapper > table {
        grid-area: table;
        width: 100% !important;
        margin: 0 !important;
    }
    #tablePpPlanning_wrapper > .dataTables_length,
    #tablePpJob_wrapper > .dataTables_length,
    #tablePpHistori_wrapper > .dataTables_length {
        grid-area: length;
        float: none !important;
        margin: 0 0 0 16px !important;
        padding: 0 !important;
        clear: none !important;
        justify-self: start;
    }
    #tablePpPlanning_wrapper > .dataTables_info,
    #tablePpJob_wrapper > .dataTables_info,
    #tablePpHistori_wrapper > .dataTables_info {
        display: none !important;
    }
    #tablePpPlanning_wrapper > .dataTables_paginate,
    #tablePpJob_wrapper > .dataTables_paginate,
    #tablePpHistori_wrapper > .dataTables_paginate {
        grid-area: paginate;
        float: none !important;
        margin: 0 16px 0 0 !important;
        padding: 0 !important;
        clear: none !important;
        width: auto !important;
        justify-self: end;
    }
    #tablePpPlanning_wrapper .dataTables_paginate .pagination,
    #tablePpJob_wrapper .dataTables_paginate .pagination,
    #tablePpHistori_wrapper .dataTables_paginate .pagination {
        display: flex !important;
        flex-wrap: nowrap !important;
        justify-content: flex-end !important;
        gap: 6px !important;
        margin: 0 !important;
        white-space: nowrap !important;
    }
    #tablePpPlanning_wrapper .dataTables_paginate .paginate_button,
    #tablePpJob_wrapper .dataTables_paginate .paginate_button,
    #tablePpHistori_wrapper .dataTables_paginate .paginate_button {
        margin: 0 !important;
        float: none !important;
    }
    #tablePpPlanning_wrapper .dataTables_paginate .page-link,
    #tablePpJob_wrapper .dataTables_paginate .page-link,
    #tablePpHistori_wrapper .dataTables_paginate .page-link {
        min-width: 34px !important;
        height: 34px !important;
        padding: 0 10px !important;
        line-height: 32px !important;
        font-size: 13px !important;
        font-weight: 600 !important;
        border-radius: 8px !important;
        border: 1px solid #cbd5e1 !important;
        background: #fff !important;
        color: #0f172a !important;
        margin: 0 !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        box-shadow: none !important;
    }
    #tablePpPlanning_wrapper .dataTables_paginate .paginate_button.previous .page-link,
    #tablePpPlanning_wrapper .dataTables_paginate .paginate_button.next .page-link,
    #tablePpJob_wrapper .dataTables_paginate .paginate_button.previous .page-link,
    #tablePpJob_wrapper .dataTables_paginate .paginate_button.next .page-link,
    #tablePpHistori_wrapper .dataTables_paginate .paginate_button.previous .page-link,
    #tablePpHistori_wrapper .dataTables_paginate .paginate_button.next .page-link {
        margin: 0 !important;
    }
    #tablePpPlanning_wrapper .dataTables_paginate .page-item.active .page-link,
    #tablePpPlanning_wrapper .dataTables_paginate .paginate_button.current .page-link,
    #tablePpPlanning_wrapper .dataTables_paginate .paginate_button.current,
    #tablePpJob_wrapper .dataTables_paginate .page-item.active .page-link,
    #tablePpJob_wrapper .dataTables_paginate .paginate_button.current .page-link,
    #tablePpJob_wrapper .dataTables_paginate .paginate_button.current,
    #tablePpHistori_wrapper .dataTables_paginate .page-item.active .page-link,
    #tablePpHistori_wrapper .dataTables_paginate .paginate_button.current .page-link,
    #tablePpHistori_wrapper .dataTables_paginate .paginate_button.current {
        background: #eff6ff !important;
        color: #1d4ed8 !important;
        border-color: #2563eb !important;
        font-weight: 700 !important;
        box-shadow: inset 0 0 0 1px #2563eb !important;
    }
    #tablePpPlanning_wrapper .dataTables_paginate .page-item:not(.active):not(.disabled) .page-link:hover,
    #tablePpJob_wrapper .dataTables_paginate .page-item:not(.active):not(.disabled) .page-link:hover,
    #tablePpHistori_wrapper .dataTables_paginate .page-item:not(.active):not(.disabled) .page-link:hover {
        background: #f8fafc !important;
        color: #1d4ed8 !important;
        border-color: #93c5fd !important;
    }
    #tablePpPlanning_wrapper .dataTables_paginate .page-item.disabled .page-link,
    #tablePpJob_wrapper .dataTables_paginate .page-item.disabled .page-link,
    #tablePpHistori_wrapper .dataTables_paginate .page-item.disabled .page-link {
        opacity: 0.45 !important;
        background: #f8fafc !important;
        color: #94a3b8 !important;
    }

    /* Theme default .tab-content padding-top: 32px */
    .tab-content {
        padding-top: 0 !important;
        margin-top: 0 !important;
    }

    /* ═══════════════════════════════════════════════════════
       PRODUCTION PLANNING — Opsi 3 Folder Tabs + Modern Table
       (UI/CSS only — tidak menyentuh backend / realtime)
       ═══════════════════════════════════════════════════════ */
    .pp-folder-topbar {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        justify-content: space-between;
        gap: 12px;
        padding: 0 4px 0 0;
        margin-bottom: -1px !important;
        position: relative;
        z-index: 10;
    }
    #pp-main-tabs.custom-premium-tabs {
        display: inline-flex;
        flex-wrap: wrap;
        align-items: flex-end;
        gap: 0 !important;
        background: transparent !important;
        padding: 4px 0 0 0 !important;
        margin: 0 !important;
        border-radius: 0 !important;
        box-shadow: none !important;
        border-bottom: none !important;
    }
    #pp-main-tabs.custom-premium-tabs .nav-item {
        margin: 0 !important;
        position: relative;
        transition: z-index 0s;
    }
    /* Efek tumpukan arsip: tab berjejer rapat dan sedikit saling menumpuk dari depan ke belakang */
    #pp-main-tabs.custom-premium-tabs .nav-item:nth-child(1) { z-index: 4; }
    #pp-main-tabs.custom-premium-tabs .nav-item:nth-child(2) { z-index: 3; }
    #pp-main-tabs.custom-premium-tabs .nav-item:nth-child(3) { z-index: 2; }
    #pp-main-tabs.custom-premium-tabs .nav-item:nth-child(4) { z-index: 1; }
    #pp-main-tabs.custom-premium-tabs .nav-item:not(:first-child) {
        margin-left: -10px !important;
    }
    #pp-main-tabs.custom-premium-tabs .nav-item:hover {
        z-index: 9;
    }
    #pp-main-tabs.custom-premium-tabs .nav-item:has(.nav-link.active) {
        z-index: 15;
    }
    #pp-main-tabs.custom-premium-tabs .nav-link {
        position: relative;
        display: inline-flex !important;
        align-items: center !important;
        gap: 6px !important;
        padding: 8px 15px 9px 14px !important;
        margin-top: 3px !important;
        margin-bottom: 0 !important;
        border: 1px solid #d5dee9 !important;
        border-bottom: 1px solid #cbd5e1 !important;
        border-radius: 10px 14px 0 0 !important;
        background: linear-gradient(180deg, #f3f6fa 0%, #e7edf5 100%) !important;
        color: #64748b !important;
        font-size: 12.5px !important;
        font-weight: 600 !important;
        box-shadow: inset 0 -3px 5px -3px rgba(15, 23, 42, 0.08), 3px -1px 6px -3px rgba(15, 23, 42, 0.10) !important;
        transition: background 0.18s ease, color 0.18s ease, border-color 0.18s ease, transform 0.18s ease, box-shadow 0.18s ease;
    }
    #pp-main-tabs.custom-premium-tabs .nav-item:not(:first-child) .nav-link {
        padding-left: 20px !important;
    }
    #pp-main-tabs.custom-premium-tabs .nav-link i {
        width: 21px;
        height: 21px;
        border-radius: 6px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 13px !important;
        color: #64748b;
        background: transparent;
        transition: all 0.18s ease;
    }
    #pp-main-tabs.custom-premium-tabs .nav-link:hover:not(.active) {
        background: linear-gradient(180deg, #ffffff 0%, #f1f5f9 100%) !important;
        color: #1e293b !important;
        border-color: #cbd5e1 !important;
        transform: translateY(-2px);
        box-shadow: 0 -2px 8px rgba(15, 23, 42, 0.07), 3px 0 8px -3px rgba(15, 23, 42, 0.12) !important;
    }
    #pp-main-tabs.custom-premium-tabs .nav-link:hover:not(.active) i {
        color: #2563eb;
    }
    #pp-main-tabs.custom-premium-tabs .nav-link.active {
        z-index: 15;
        padding: 10px 17px 12px 15px !important;
        margin-top: 0 !important;
        margin-bottom: -1px !important;
        background: #ffffff !important;
        color: #0f172a !important;
        font-size: 13px !important;
        font-weight: 700 !important;
        border: 1px solid #cbd5e1 !important;
        border-bottom: 0 !important;
        transform: none !important;
        /* Mengapung di depan tumpukan arsip + masking putih ke bawah menyatu ke card */
        box-shadow: 0 -2px 8px rgba(15, 23, 42, 0.06), 4px -1px 10px -4px rgba(15, 23, 42, 0.12), -4px -1px 10px -4px rgba(15, 23, 42, 0.08), 0 4px 0 0 #ffffff !important;
    }
    #pp-main-tabs.custom-premium-tabs .nav-item:not(:first-child) .nav-link.active {
        padding-left: 20px !important;
    }
    #pp-main-tabs.custom-premium-tabs .nav-link.active::before,
    #pp-main-tabs.custom-premium-tabs .nav-link.active::after {
        display: none !important;
    }
    #pp-main-tabs.custom-premium-tabs .nav-link.active i {
        background: #eff6ff;
        color: #2563eb;
    }
    @media (max-width: 575.98px) {
        #pp-main-tabs.custom-premium-tabs {
            gap: 4px !important;
        }
        #pp-main-tabs.custom-premium-tabs .nav-item:not(:first-child) {
            margin-left: 0 !important;
        }
        #pp-main-tabs.custom-premium-tabs .nav-item:not(:first-child) .nav-link,
        #pp-main-tabs.custom-premium-tabs .nav-item:not(:first-child) .nav-link.active {
            padding-left: 14px !important;
        }
    }
    #pp-main-tabs .pp-tab-badge:not(.is-pending) {
        padding: 1px 7px !important;
        min-width: 20px;
        height: 20px;
        border-radius: 999px !important;
        font-size: 11px !important;
        font-weight: 700 !important;
        background: rgba(255, 255, 255, 0.8) !important;
        color: #64748b !important;
        border: 1px solid #d5dee9 !important;
        margin-left: 2px;
        transition: all 0.18s ease;
    }
    #pp-main-tabs .nav-link.active .pp-tab-badge:not(.is-pending) {
        background: #2563eb !important;
        color: #ffffff !important;
        border-color: #2563eb !important;
    }

    /* Card menyatu langsung dengan tab folder aktif */
    #pp-pane-planning > .card.card-table,
    #pp-pane-job > .card.card-table,
    #pp-pane-bahan > .card.card-table,
    #pp-pane-histori > .card.card-table {
        position: relative;
        z-index: 2;
        background: #ffffff !important;
        border: 1px solid #d5dee9 !important;
        border-radius: 0 14px 14px 14px !important;
        overflow: visible !important;
        box-shadow: 0 10px 28px -18px rgba(15, 23, 42, 0.16), 0 1px 3px rgba(15, 23, 42, 0.04) !important;
    }
    #pp-pane-job > .card.card-table,
    #pp-pane-bahan > .card.card-table,
    #pp-pane-histori > .card.card-table {
        border-top-left-radius: 14px !important;
    }
    #pp-pane-planning,
    #pp-pane-job,
    #pp-pane-bahan,
    #pp-pane-histori {
        overflow: visible !important;
    }

    /* Filter Bar — putih bersih menyambung dari tab folder, input terpisah tanpa ruang kosong */
    #pp-pane-planning .pp-filter-box,
    #pp-pane-job .pp-filter-box,
    #pp-pane-bahan .pp-filter-box,
    #pp-pane-histori .pp-filter-box {
        padding: 16px 20px !important;
        background: #ffffff !important;
        border-bottom: none !important;
        border-radius: 0 13px 0 0 !important;
        z-index: 4 !important;
    }
    #pp-pane-job .pp-filter-box,
    #pp-pane-bahan .pp-filter-box,
    #pp-pane-histori .pp-filter-box {
        border-top-left-radius: 13px !important;
    }
    .pp-cmd-bar {
        display: flex;
        align-items: center;
        gap: 10px;
        width: 100%;
    }
    .pp-cmd-seg {
        position: relative;
        display: flex;
        align-items: center;
        min-height: 42px;
    }
    .pp-cmd-seg--search {
        flex: 1 1 auto;
        min-width: 210px;
    }
    .pp-cmd-seg--select2 {
        flex: 0 0 195px;
        min-width: 165px;
    }
    .pp-cmd-seg--select2-grow {
        flex: 1 1 200px;
        min-width: 175px;
    }
    .pp-cmd-seg--status {
        flex: 0 0 210px;
    }
    .pp-cmd-seg--date {
        flex: 0 0 248px;
    }
    .pp-cmd-seg--reset {
        flex: 0 0 auto;
    }
    .pp-cmd-ic {
        position: absolute;
        left: 13px;
        top: 50%;
        transform: translateY(-50%);
        color: #64748b;
        font-size: 14px;
        pointer-events: none;
        z-index: 2;
        transition: color 0.16s ease;
    }
    .pp-cmd-seg:focus-within .pp-cmd-ic {
        color: #2563eb;
    }

    /* Override height & radius control di dalam .pp-cmd-bar (42px / 10px) */
    .pp-cmd-bar input.form-control,
    .pp-cmd-bar .form-control,
    .pp-cmd-bar .select2-container--default .select2-selection--single,
    .pp-cmd-bar .select2-container .select2-selection--single,
    .pp-cmd-bar .btn {
        height: 42px !important;
        min-height: 42px !important;
        max-height: 42px !important;
        border-radius: 10px !important;
        border: 1px solid #cbd5e1 !important;
        background-color: #ffffff !important;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04) !important;
        font-size: 13px !important;
        font-weight: 500 !important;
        color: #0f172a !important;
        transition: border-color 0.16s ease, box-shadow 0.16s ease, background-color 0.16s ease !important;
    }
    .pp-cmd-bar input.form-control:hover,
    .pp-cmd-bar .select2-container--default .select2-selection--single:hover {
        border-color: #94a3b8 !important;
    }
    .pp-cmd-bar input.form-control:focus,
    .pp-cmd-bar .select2-container--default.select2-container--open .select2-selection--single,
    .pp-cmd-bar .select2-container--default.select2-container--focus .select2-selection--single {
        border-color: #2563eb !important;
        box-shadow: 0 0 0 3.5px rgba(37, 99, 235, 0.12) !important;
    }
    .pp-cmd-bar .pp-cmd-input {
        padding: 0 14px 0 38px !important;
    }
    .pp-cmd-bar .pp-cmd-input::placeholder {
        color: #94a3b8 !important;
        font-weight: 400 !important;
    }
    .pp-cmd-bar .select2-container {
        width: 100% !important;
    }
    .pp-cmd-bar .select2-container--default .select2-selection--single,
    .pp-cmd-bar .select2-container .select2-selection--single {
        height: 42px !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 10px !important;
        background: #ffffff !important;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04) !important;
        position: relative !important;
        transition: border-color 0.16s ease, box-shadow 0.16s ease, background-color 0.16s ease !important;
    }
    .pp-cmd-bar .select2-container--default .select2-selection--single:hover {
        border-color: #94a3b8 !important;
        background: #fcfdff !important;
    }
    .pp-cmd-bar .select2-container--default.select2-container--open .select2-selection--single,
    .pp-cmd-bar .select2-container--default.select2-container--focus .select2-selection--single {
        border-color: #2563eb !important;
        box-shadow: 0 0 0 3.5px rgba(37, 99, 235, 0.12) !important;
        background: #ffffff !important;
    }
    .pp-cmd-bar .select2-container--default .select2-selection--single .select2-selection__rendered,
    .pp-cmd-bar .select2-container .select2-selection__rendered {
        line-height: 40px !important;
        padding-left: 13px !important;
        padding-right: 54px !important;
        font-size: 13px !important;
        font-weight: 600 !important;
        color: #1e293b !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
        white-space: nowrap !important;
    }
    .pp-cmd-bar .select2-container--default .select2-selection--single .select2-selection__placeholder {
        color: #64748b !important;
        font-weight: 500 !important;
    }
    .pp-cmd-bar .select2-container--default .select2-selection--single .select2-selection__clear,
    .pp-cmd-bar .select2-container .select2-selection__clear {
        position: absolute !important;
        right: 30px !important;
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
        font-weight: 500 !important;
        background: transparent !important;
        transition: background-color 0.14s ease, color 0.14s ease !important;
    }
    .pp-cmd-bar .select2-container--default .select2-selection--single .select2-selection__clear:hover {
        background-color: #fee2e2 !important;
        color: #dc2626 !important;
    }
    .pp-cmd-bar .select2-container--default .select2-selection--single .select2-selection__arrow,
    .pp-cmd-bar .select2-container .select2-selection__arrow {
        height: 40px !important;
        width: 24px !important;
        right: 6px !important;
        top: 0 !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
    }
    .pp-cmd-bar .select2-container--default .select2-selection--single .select2-selection__arrow b {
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
    .pp-cmd-bar .select2-container--default.select2-container--open .select2-selection--single .select2-selection__arrow b {
        transform: rotate(-135deg) !important;
        border-color: #2563eb !important;
        margin-top: 2px !important;
    }

    /* Modern Panel for Select2 Staff/WO Dropdowns inside .pp-cmd-bar */
    .select2-dropdown.pp-cmd-s2-dd {
        border: 1px solid #e2e8f0 !important;
        border-radius: 12px !important;
        box-shadow: 0 14px 32px -6px rgba(15, 23, 42, 0.16), 0 4px 10px -2px rgba(15, 23, 42, 0.06) !important;
        padding: 6px !important;
        margin-top: 5px !important;
        background: #ffffff !important;
        overflow: hidden !important;
    }
    .select2-dropdown.pp-cmd-s2-dd .select2-search--dropdown {
        padding: 2px 2px 6px !important;
    }
    .select2-dropdown.pp-cmd-s2-dd .select2-search--dropdown .select2-search__field {
        height: 36px !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 8px !important;
        padding: 4px 11px !important;
        font-size: 13px !important;
        color: #1e293b !important;
        background: #f8fafc !important;
        outline: none !important;
        transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease !important;
    }
    .select2-dropdown.pp-cmd-s2-dd .select2-search--dropdown .select2-search__field:focus {
        background: #ffffff !important;
        border-color: #2563eb !important;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
    }
    .select2-dropdown.pp-cmd-s2-dd .select2-results__options {
        max-height: 240px !important;
        padding: 0 !important;
    }
    .select2-dropdown.pp-cmd-s2-dd .select2-results__option {
        padding: 8px 10px !important;
        border-radius: 8px !important;
        font-size: 13px !important;
        font-weight: 500 !important;
        color: #334155 !important;
        margin-bottom: 2px !important;
        transition: background-color 0.12s ease, color 0.12s ease !important;
    }
    .select2-dropdown.pp-cmd-s2-dd .select2-results__option:last-child {
        margin-bottom: 0 !important;
    }
    .select2-dropdown.pp-cmd-s2-dd .select2-results__option--highlighted[aria-selected] {
        background-color: #eff6ff !important;
        color: #1d4ed8 !important;
    }
    .select2-dropdown.pp-cmd-s2-dd .select2-results__option[aria-selected="true"] {
        background-color: #f1f5f9 !important;
        color: #0f172a !important;
        font-weight: 600 !important;
    }

    /* Date input dengan soft-blue calendar icon badge */
    .pp-date-badge {
        position: absolute;
        left: 8px;
        top: 50%;
        transform: translateY(-50%);
        width: 26px;
        height: 26px;
        border-radius: 7px;
        background: #eff6ff;
        color: #2563eb;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 13px;
        pointer-events: none;
        z-index: 2;
    }
    .pp-cmd-bar .pp-cmd-date-input,
    .pp-filter-box #pp_filter_date.pp-cmd-date-input,
    .pp-filter-box #pp_job_filter_date.pp-cmd-date-input,
    .pp-filter-box #pp_bahan_filter_date.pp-cmd-date-input,
    .pp-filter-box #pp_histori_filter_date.pp-cmd-date-input {
        padding: 0 14px 0 42px !important;
        font-size: 12.5px !important;
        font-weight: 600 !important;
        color: #1e293b !important;
        font-variant-numeric: tabular-nums;
        cursor: pointer !important;
    }

    /* Custom Modern Status Dropdown */
    .pp-filter-dd {
        position: relative;
        width: 100%;
    }
    .pp-filter-dd-trigger {
        width: 100%;
        height: 42px;
        padding: 0 12px 0 13px;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        background: #ffffff;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        color: #1e293b;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
        transition: border-color 0.16s ease, box-shadow 0.16s ease, background-color 0.16s ease;
    }
    .pp-filter-dd-trigger:hover {
        border-color: #94a3b8;
        background: #fcfdff;
    }
    .pp-filter-dd.is-open .pp-filter-dd-trigger {
        border-color: #2563eb;
        box-shadow: 0 0 0 3.5px rgba(37, 99, 235, 0.12);
    }
    .pp-filter-dd-left {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        min-width: 0;
        overflow: hidden;
    }
    .pp-filter-dd-left > i {
        color: #64748b;
        font-size: 13.5px;
        flex-shrink: 0;
    }
    .pp-filter-dd.is-open .pp-filter-dd-left > i {
        color: #2563eb;
    }
    .pp-filter-dd-label {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .pp-filter-dd-chev {
        color: #64748b;
        font-size: 14px;
        flex-shrink: 0;
        transition: transform 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .pp-filter-dd.is-open .pp-filter-dd-chev {
        transform: rotate(180deg);
        color: #2563eb;
    }
    .pp-filter-dd-menu {
        display: none;
        position: absolute;
        left: 0;
        right: 0;
        top: calc(100% + 6px);
        min-width: 220px;
        padding: 6px;
        border-radius: 12px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        box-shadow: 0 14px 32px -6px rgba(15, 23, 42, 0.16), 0 4px 10px -2px rgba(15, 23, 42, 0.06);
        z-index: 60;
        transform-origin: top center;
        animation: ppDdPop 0.16s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .pp-filter-dd.is-open .pp-filter-dd-menu {
        display: block;
    }
    @keyframes ppDdPop {
        from { opacity: 0; transform: translateY(-4px) scale(0.98); }
        to   { opacity: 1; transform: translateY(0) scale(1); }
    }
    .pp-filter-dd-item {
        width: 100%;
        border: 0;
        background: transparent;
        border-radius: 8px;
        padding: 8px 10px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        font-size: 12.5px;
        font-weight: 600;
        color: #334155;
        cursor: pointer;
        text-align: left;
        transition: background-color 0.14s ease, color 0.14s ease;
    }
    .pp-filter-dd-item:hover {
        background: #f8fafc;
        color: #0f172a;
    }
    .pp-filter-dd-item.is-selected {
        background: #eff6ff;
        color: #1d4ed8;
    }
    .pp-filter-dd-item-left {
        display: inline-flex;
        align-items: center;
        gap: 9px;
    }
    .pp-filter-dd-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        flex-shrink: 0;
    }
    .pp-filter-dd-check {
        font-size: 13px;
        color: #2563eb;
        opacity: 0;
    }
    .pp-filter-dd-item.is-selected .pp-filter-dd-check {
        opacity: 1;
    }

    /* Reset button modern */
    .pp-cmd-bar .pp-reset-btn {
        padding: 0 16px !important;
        color: #475569 !important;
        font-weight: 600 !important;
    }
    .pp-cmd-bar .pp-reset-btn:hover {
        background: #f1f5f9 !important;
        border-color: #94a3b8 !important;
        color: #0f172a !important;
    }
    .pp-cmd-bar .pp-reset-btn i {
        font-size: 13px;
        transition: transform 0.25s ease;
    }
    .pp-cmd-bar .pp-reset-btn:hover i {
        transform: rotate(-45deg);
    }

    @media (max-width: 1199.98px) {
        .pp-cmd-bar {
            flex-wrap: wrap;
        }
        .pp-cmd-seg--search {
            flex: 1 1 100%;
        }
        .pp-cmd-seg--select2,
        .pp-cmd-seg--select2-grow,
        .pp-cmd-seg--status,
        .pp-cmd-seg--date {
            flex: 1 1 185px;
        }
        .pp-cmd-seg--reset {
            flex: 0 0 auto;
        }
    }
    @media (max-width: 575.98px) {
        .pp-cmd-seg--select2,
        .pp-cmd-seg--select2-grow,
        .pp-cmd-seg--status,
        .pp-cmd-seg--date,
        .pp-cmd-seg--reset {
            flex: 1 1 100%;
        }
        .pp-cmd-bar .pp-reset-btn {
            width: 100%;
        }
    }

    /* Table Header, Hover, Code Pill & Footer Polish (semua 4 tab utama) */
    #tablePpPlanning thead th,
    #tablePpJob thead th,
    #tablePpBahan thead th,
    #tablePpHistori thead th {
        background: #f1f5fe !important;
        color: #1e3a8a !important;
        font-size: 11.5px !important;
        font-weight: 700 !important;
        text-transform: uppercase !important;
        letter-spacing: 0.45px !important;
        border-top: 1px solid #e2e8f0 !important;
        border-bottom: 1px solid #cbd5e1 !important;
        padding: 13px 16px !important;
        white-space: nowrap !important;
    }
    /* DataTables sets aria-sort on the active header after each draw. */
    :is(#tablePpPlanning, #tablePpJob, #tablePpBahan, #tablePpHistori) thead th.sorting {
        position: relative;
        padding-right: 28px !important;
        cursor: pointer;
    }
    :is(#tablePpPlanning, #tablePpJob, #tablePpBahan, #tablePpHistori) thead th.sorting::before,
    :is(#tablePpPlanning, #tablePpJob, #tablePpBahan, #tablePpHistori) thead th.sorting::after {
        content: "" !important;
        position: absolute;
        right: 10px;
        top: 50%;
        bottom: auto;
        width: 0;
        height: 0;
        border: 4px solid transparent;
        opacity: 1;
        pointer-events: none;
    }
    :is(#tablePpPlanning, #tablePpJob, #tablePpBahan, #tablePpHistori) thead th.sorting::before {
        margin-top: -6px;
        border-top: 0;
        border-bottom-color: #94a3b8;
    }
    :is(#tablePpPlanning, #tablePpJob, #tablePpBahan, #tablePpHistori) thead th.sorting::after {
        margin-top: 2px;
        border-bottom: 0;
        border-top-color: #94a3b8;
    }
    :is(#tablePpPlanning, #tablePpJob, #tablePpBahan, #tablePpHistori) thead th.sorting[aria-sort] {
        background: #e0ebff !important;
        color: #1d4ed8 !important;
    }
    :is(#tablePpPlanning, #tablePpJob, #tablePpBahan, #tablePpHistori) thead th[aria-sort="ascending"]::before,
    :is(#tablePpPlanning, #tablePpJob, #tablePpBahan, #tablePpHistori) thead th[aria-sort="descending"]::after {
        margin-top: -3px;
        border-width: 6px;
        right: 8px;
    }
    :is(#tablePpPlanning, #tablePpJob, #tablePpBahan, #tablePpHistori) thead th[aria-sort="ascending"]::before {
        border-top: 0;
        border-bottom-color: #1d4ed8;
    }
    :is(#tablePpPlanning, #tablePpJob, #tablePpBahan, #tablePpHistori) thead th[aria-sort="descending"]::after {
        border-bottom: 0;
        border-top-color: #1d4ed8;
    }
    :is(#tablePpPlanning, #tablePpJob, #tablePpBahan, #tablePpHistori) thead th[aria-sort="ascending"]::after,
    :is(#tablePpPlanning, #tablePpJob, #tablePpBahan, #tablePpHistori) thead th[aria-sort="descending"]::before {
        display: none;
    }
    #tablePpBahan {
        width: 100% !important;
    }
    #tablePpBahan th,
    #tablePpBahan td {
        vertical-align: middle;
        padding: 12px 16px !important;
    }
    #tablePpBahan tbody td {
        color: #334155;
        font-size: 13px;
        border-bottom: 1px solid #eef2f7;
        background: #fff;
    }
    #tablePpPlanning tbody tr:hover td,
    #tablePpJob tbody tr:hover td,
    #tablePpBahan tbody tr:hover td,
    #tablePpHistori tbody tr:hover td {
        background-color: #f8fbff !important;
    }
    #tablePpPlanning tbody td > .pp-cell-code,
    #tablePpJob tbody td > .pp-cell-code,
    #tablePpBahan tbody td > .pp-cell-code,
    #tablePpHistori tbody td > .pp-cell-code {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace !important;
        font-size: 12.5px !important;
        font-weight: 700 !important;
        color: #1d4ed8 !important;
        background: #f8fbff;
        border: 1px solid #dbeafe;
        padding: 3px 9px;
        border-radius: 7px;
        display: inline-block;
        letter-spacing: 0.15px;
    }

    /* Empty state modern untuk semua 4 tabel utama */
    #tablePpPlanning tbody td.dataTables_empty,
    #tablePpJob tbody td.dataTables_empty,
    #tablePpBahan tbody td.dataTables_empty,
    #tablePpHistori tbody td.dataTables_empty {
        height: auto !important;
        padding: 52px 24px !important;
        text-align: center !important;
        vertical-align: middle !important;
        background: #ffffff !important;
        border-bottom: none !important;
    }
    .pp-empty-state {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        max-width: 420px;
        margin: 0 auto;
    }
    .pp-empty-icon {
        width: 52px;
        height: 52px;
        border-radius: 14px;
        background: #eff6ff;
        border: 1px solid #dbeafe;
        color: #2563eb;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 22px;
        margin-bottom: 14px;
    }
    .pp-empty-icon--muted {
        background: #f8fafc;
        border-color: #e2e8f0;
        color: #64748b;
    }
    .pp-empty-title {
        font-size: 14.5px;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.35;
        margin-bottom: 5px;
    }
    .pp-empty-desc {
        font-size: 12.5px;
        font-weight: 400;
        color: #64748b;
        line-height: 1.5;
        margin: 0;
    }
    .pp-stage-empty {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 6px;
        padding: 22px 12px;
        color: #94a3b8;
        font-size: 12px;
        font-weight: 500;
    }
    .pp-stage-empty i {
        width: 34px;
        height: 34px;
        border-radius: 10px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        color: #94a3b8;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 15px;
    }
    #tablePpPlanning tbody tr:has(> td.dataTables_empty):hover td,
    #tablePpJob tbody tr:has(> td.dataTables_empty):hover td,
    #tablePpBahan tbody tr:has(> td.dataTables_empty):hover td,
    #tablePpHistori tbody tr:has(> td.dataTables_empty):hover td {
        background-color: #ffffff !important;
    }

    /* Footer DataTables — bersih menyatu dengan card folder */
    #tablePpPlanning_wrapper,
    #tablePpJob_wrapper,
    #tablePpBahan_wrapper,
    #tablePpHistori_wrapper {
        display: grid !important;
        grid-template-columns: 1fr auto;
        grid-template-areas:
            "table table"
            "length paginate";
        align-items: center;
        column-gap: 0;
        row-gap: 0;
        width: 100%;
        min-height: 0 !important;
        padding-bottom: 0 !important;
    }
    #tablePpBahan_wrapper::after { display: none !important; }
    #tablePpBahan_wrapper > .dataTables_filter,
    #tablePpBahan_wrapper > .dt-buttons,
    #tablePpBahan_wrapper > .dataTables_info { display: none !important; }
    #tablePpBahan_wrapper > table { grid-area: table; width: 100% !important; margin: 0 !important; }
    #tablePpPlanning_wrapper > .dataTables_length,
    #tablePpJob_wrapper > .dataTables_length,
    #tablePpBahan_wrapper > .dataTables_length,
    #tablePpHistori_wrapper > .dataTables_length {
        grid-area: length;
        float: none !important;
        margin: 0 !important;
        padding: 12px 0 12px 20px !important;
        background: #f8fafc !important;
        border-top: 1px solid #e2e8f0 !important;
        border-bottom-left-radius: 13px;
        width: 100%;
        justify-self: stretch;
        align-self: stretch;
        display: flex !important;
        align-items: center;
    }
    #tablePpPlanning_wrapper > .dataTables_paginate,
    #tablePpJob_wrapper > .dataTables_paginate,
    #tablePpBahan_wrapper > .dataTables_paginate,
    #tablePpHistori_wrapper > .dataTables_paginate {
        grid-area: paginate;
        float: none !important;
        margin: 0 !important;
        padding: 12px 20px 12px 0 !important;
        background: #f8fafc !important;
        border-top: 1px solid #e2e8f0 !important;
        border-bottom-right-radius: 13px;
        width: 100% !important;
        display: flex !important;
        justify-content: flex-end;
        align-items: center;
        align-self: stretch;
    }
    #tablePpBahan_wrapper .dataTables_paginate .pagination {
        display: flex !important;
        flex-wrap: nowrap !important;
        justify-content: flex-end !important;
        gap: 6px !important;
        margin: 0 !important;
    }
    #tablePpBahan_wrapper .dataTables_paginate .page-link {
        min-width: 34px !important;
        height: 34px !important;
        padding: 0 10px !important;
        font-size: 13px !important;
        font-weight: 600 !important;
        border-radius: 8px !important;
        border: 1px solid #cbd5e1 !important;
        background: #fff !important;
        color: #0f172a !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
    }
    #tablePpPlanning_wrapper .dataTables_paginate .page-item.active .page-link,
    #tablePpPlanning_wrapper .dataTables_paginate .paginate_button.current .page-link,
    #tablePpPlanning_wrapper .dataTables_paginate .paginate_button.current,
    #tablePpJob_wrapper .dataTables_paginate .page-item.active .page-link,
    #tablePpJob_wrapper .dataTables_paginate .paginate_button.current .page-link,
    #tablePpJob_wrapper .dataTables_paginate .paginate_button.current,
    #tablePpBahan_wrapper .dataTables_paginate .page-item.active .page-link,
    #tablePpBahan_wrapper .dataTables_paginate .paginate_button.current .page-link,
    #tablePpBahan_wrapper .dataTables_paginate .paginate_button.current,
    #tablePpHistori_wrapper .dataTables_paginate .page-item.active .page-link,
    #tablePpHistori_wrapper .dataTables_paginate .paginate_button.current .page-link,
    #tablePpHistori_wrapper .dataTables_paginate .paginate_button.current {
        background: #2563eb !important;
        color: #ffffff !important;
        border-color: #2563eb !important;
        font-weight: 700 !important;
        box-shadow: 0 2px 6px rgba(37, 99, 235, 0.25) !important;
    }

    /* Modal Buat PP */
    #modalAddPlanning.modal { overflow: hidden !important; }
    html:has(#modalAddPlanning.show),
    body:has(#modalAddPlanning.show) { overflow: hidden !important; }
    #modalAddPlanning .modal-dialog {
        height: auto !important;
        max-height: calc(100dvh - 2rem) !important;
        margin: 1rem auto !important;
        display: flex !important;
        align-items: center !important;
    }
    #modalAddPlanning .modal-content {
        height: auto !important;
        max-height: calc(100dvh - 2rem) !important;
        min-height: 0 !important;
        display: flex !important;
        flex-direction: column !important;
        overflow: hidden !important;
    }
    #modalAddPlanning form {
        flex: 1 1 auto !important;
        min-height: 0 !important;
        display: flex !important;
        flex-direction: column !important;
        overflow: hidden !important;
    }
    #modalAddPlanning .modal-header,
    #modalAddPlanning .modal-footer { flex: 0 0 auto !important; }
    #modalAddPlanning .modal-body {
        flex: 1 1 auto !important;
        min-height: 0 !important;
        overflow: hidden !important;
    }
    #modalAddPlanning #pp-table-items-scroll {
        flex: 1 1 auto;
        min-height: 140px;
    }
    #modalAddPlanning .pp-item-sku {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 11px;
        color: #64748b;
    }
</style>
@endsection

@section('content')
<div class="page-wrapper">
    <div class="content container-fluid">

        @component('components.page-header')
            @slot('title')
                Production Planning
            @endslot
        @endcomponent

        <div class="is-loading" id="pp-summary-cards">
            <div class="pp-kpi-card pp-kpi-card--violet">
                <div class="pp-kpi-top">
                    <span class="pp-kpi-label" title="Rekomendasi">Rekomendasi</span>
                    <span class="pp-kpi-icon"><i class="fe fe-calendar"></i></span>
                </div>
                <div class="pp-kpi-bottom">
                    <span class="pp-kpi-val" data-pp-sum="rekomendasi">0</span>
                    <span class="pp-kpi-sub">Order</span>
                </div>
            </div>
            <div class="pp-kpi-card pp-kpi-card--orange">
                <div class="pp-kpi-top">
                    <span class="pp-kpi-label" title="Draft">Draft</span>
                    <span class="pp-kpi-icon"><i class="fe fe-edit-3"></i></span>
                </div>
                <div class="pp-kpi-bottom">
                    <span class="pp-kpi-val" data-pp-sum="draft">0</span>
                    <span class="pp-kpi-sub">Order</span>
                </div>
            </div>
            <div class="pp-kpi-card pp-kpi-card--blue">
                <div class="pp-kpi-top">
                    <span class="pp-kpi-label" title="Released to Production">Released to Production</span>
                    <span class="pp-kpi-icon"><i class="fe fe-clipboard"></i></span>
                </div>
                <div class="pp-kpi-bottom">
                    <span class="pp-kpi-val" data-pp-sum="released">0</span>
                    <span class="pp-kpi-sub">Order</span>
                </div>
            </div>
            <div class="pp-kpi-card pp-kpi-card--indigo">
                <div class="pp-kpi-top">
                    <span class="pp-kpi-label" title="Work Order">Work Order</span>
                    <span class="pp-kpi-icon"><i class="fe fe-truck"></i></span>
                </div>
                <div class="pp-kpi-bottom">
                    <span class="pp-kpi-val" data-pp-sum="work_order">0</span>
                    <span class="pp-kpi-sub">Order</span>
                </div>
            </div>
            <div class="pp-kpi-card pp-kpi-card--sky">
                <div class="pp-kpi-top">
                    <span class="pp-kpi-label" title="In Production">In Production</span>
                    <span class="pp-kpi-icon"><i class="fe fe-activity"></i></span>
                </div>
                <div class="pp-kpi-bottom">
                    <span class="pp-kpi-val" data-pp-sum="inprod">0</span>
                    <span class="pp-kpi-sub">Order</span>
                </div>
            </div>
            <div class="pp-kpi-card pp-kpi-card--green">
                <div class="pp-kpi-top">
                    <span class="pp-kpi-label" title="Completed">Completed</span>
                    <span class="pp-kpi-icon"><i class="fe fe-check-circle"></i></span>
                </div>
                <div class="pp-kpi-bottom">
                    <span class="pp-kpi-val" data-pp-sum="done">0</span>
                    <span class="pp-kpi-sub">Order</span>
                </div>
            </div>
        </div>

        <div class="pp-folder-topbar">
            <ul class="nav custom-premium-tabs" id="pp-main-tabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active d-flex align-items-center gap-2" id="pp-tab-planning" data-bs-toggle="tab"
                        data-bs-target="#pp-pane-planning" type="button" role="tab">
                        <i class="fe fe-list"></i> Daftar Planning
                        <span class="pp-tab-badge is-pending" data-pp-tab-badge="planning">&nbsp;</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link d-flex align-items-center gap-2" id="pp-tab-job" data-bs-toggle="tab"
                        data-bs-target="#pp-pane-job" type="button" role="tab">
                        <i class="fe fe-file-text"></i> Job Order
                        <span class="pp-tab-badge is-pending" data-pp-tab-badge="job">&nbsp;</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link d-flex align-items-center gap-2" id="pp-tab-bahan" data-bs-toggle="tab"
                        data-bs-target="#pp-pane-bahan" type="button" role="tab">
                        <i class="fe fe-package"></i> ACC Bahan
                        <span class="pp-tab-badge is-pending" data-pp-tab-badge="bahan">&nbsp;</span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link d-flex align-items-center gap-2" id="pp-tab-histori" data-bs-toggle="tab"
                        data-bs-target="#pp-pane-histori" type="button" role="tab">
                        <i class="fe fe-clock"></i> Histori Produksi
                        <span class="pp-tab-badge is-pending" data-pp-tab-badge="histori">&nbsp;</span>
                    </button>
                </li>
            </ul>
        </div>

        <div class="tab-content">
            <div class="tab-pane fade show active" id="pp-pane-planning" role="tabpanel">
                <div class="card card-table mb-2">
                    <div class="pp-filter-box">
                        <div class="pp-cmd-bar">
                            <div class="pp-cmd-seg pp-cmd-seg--search">
                                <i class="fe fe-search pp-cmd-ic"></i>
                                <input type="text" class="form-control pp-cmd-input" id="pp_filter_search"
                                    placeholder="Cari kode produksi, produk, atau SKU…" autocomplete="off" aria-label="Cari">
                            </div>
                            <div class="pp-cmd-seg pp-cmd-seg--status">
                                <div class="pp-filter-dd" data-pp-dd="#pp_filter_status">
                                    <button type="button" class="pp-filter-dd-trigger" aria-haspopup="listbox" aria-expanded="false">
                                        <span class="pp-filter-dd-left">
                                            <span class="pp-filter-dd-dot" style="background:#64748b;"></span>
                                            <span class="pp-filter-dd-label">Semua Status</span>
                                        </span>
                                        <i class="fe fe-chevron-down pp-filter-dd-chev"></i>
                                    </button>
                                    <div class="pp-filter-dd-menu" role="listbox">
                                        <button type="button" class="pp-filter-dd-item is-selected" data-val="" data-dot="#64748b" data-label="Semua Status">
                                            <span class="pp-filter-dd-item-left"><span class="pp-filter-dd-dot" style="background:#64748b;"></span> Semua Status</span>
                                            <i class="fe fe-check pp-filter-dd-check"></i>
                                        </button>
                                        <button type="button" class="pp-filter-dd-item" data-val="draft" data-dot="#ea580c" data-label="Draft">
                                            <span class="pp-filter-dd-item-left"><span class="pp-filter-dd-dot" style="background:#ea580c;"></span> Draft</span>
                                            <i class="fe fe-check pp-filter-dd-check"></i>
                                        </button>
                                        <button type="button" class="pp-filter-dd-item" data-val="released" data-dot="#2563eb" data-label="Released to Production">
                                            <span class="pp-filter-dd-item-left"><span class="pp-filter-dd-dot" style="background:#2563eb;"></span> Released to Production</span>
                                            <i class="fe fe-check pp-filter-dd-check"></i>
                                        </button>
                                        <button type="button" class="pp-filter-dd-item" data-val="inprod" data-dot="#0284c7" data-label="In Production">
                                            <span class="pp-filter-dd-item-left"><span class="pp-filter-dd-dot" style="background:#0284c7;"></span> In Production</span>
                                            <i class="fe fe-check pp-filter-dd-check"></i>
                                        </button>
                                    </div>
                                </div>
                                <select class="form-select d-none" id="pp_filter_status" aria-hidden="true" tabindex="-1">
                                    <option value="" selected>Semua</option>
                                    <option value="draft">Draft</option>
                                    <option value="released">Released to Production</option>
                                    <option value="inprod">In Production</option>
                                </select>
                            </div>
                            <div class="pp-cmd-seg pp-cmd-seg--date">
                                <span class="pp-date-badge"><i class="fe fe-calendar"></i></span>
                                <input type="text" class="form-control pp-cmd-date-input" id="pp_filter_date"
                                    placeholder="DD-MM-YYYY — DD-MM-YYYY" readonly aria-label="Tanggal">
                            </div>
                            <div class="pp-cmd-seg pp-cmd-seg--reset">
                                <button type="button" class="btn btn-outline-secondary pp-reset-btn" id="pp_filter_clear">
                                    <i class="fe fe-rotate-ccw"></i> Reset
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="card-body p-0">
                        <div class="table-responsive dt-pending" id="tablePpPlanning-wrap">
                            <div class="dt-skeleton" aria-hidden="true">
                                <div class="dt-skeleton-head" style="grid-template-columns: 11% 13% 16% 12% 14% 10% 10% 14%;">
                                    <span style="width:60%"></span>
                                    <span style="width:60%"></span>
                                    <span style="width:70%"></span>
                                    <span style="width:50%"></span>
                                    <span style="width:60%"></span>
                                    <span style="width:50%"></span>
                                    <span style="width:50%"></span>
                                    <span style="width:60%"></span>
                                </div>
                                <div class="dt-skeleton-body">
                                    @for ($i = 0; $i < 5; $i++)
                                        <div class="dt-skeleton-row" style="grid-template-columns: 11% 13% 16% 12% 14% 10% 10% 14%;">
                                            <span class="skel-text" style="width:60%"></span>
                                            <span class="skel-text" style="width:70%"></span>
                                            <span class="skel-text" style="width:80%"></span>
                                            <span class="skel-text" style="width:50%"></span>
                                            <span class="skel-badge" style="width:65%"></span>
                                            <span class="skel-badge" style="width:55%"></span>
                                            <span class="skel-badge" style="width:50%"></span>
                                            <span class="skel-text" style="width:60%"></span>
                                        </div>
                                    @endfor
                                </div>
                            </div>
                            <table class="table table-center table-hover mb-0" id="tablePpPlanning">
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Kode Produksi</th>
                                        <th>Item</th>
                                        <th class="text-center">Rekomendasi QTY</th>
                                        <th class="text-center">Status</th>
                                        <th class="text-center">WO</th>
                                        <th class="text-center">Sumber</th>
                                        <th>Dibuat Oleh</th>
                                        <th class="no-sort text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="pp-pane-job" role="tabpanel">
                <div class="card card-table mb-2">
                    <div class="pp-filter-box">
                        <div class="pp-cmd-bar">
                            <div class="pp-cmd-seg pp-cmd-seg--search">
                                <i class="fe fe-search pp-cmd-ic"></i>
                                <input type="text" class="form-control pp-cmd-input" id="pp_job_filter_product"
                                    placeholder="Cari kode WO, produk, atau SKU…" autocomplete="off" aria-label="Produk">
                            </div>
                            <div class="pp-cmd-seg pp-cmd-seg--select2">
                                <select class="form-select" id="pp_job_filter_supervisor" aria-label="PIC">
                                    <option value=""></option>
                                </select>
                            </div>
                            <div class="pp-cmd-seg pp-cmd-seg--status">
                                <div class="pp-filter-dd" data-pp-dd="#pp_job_filter_status">
                                    <button type="button" class="pp-filter-dd-trigger" aria-haspopup="listbox" aria-expanded="false">
                                        <span class="pp-filter-dd-left">
                                            <span class="pp-filter-dd-dot" style="background:#64748b;"></span>
                                            <span class="pp-filter-dd-label">Semua (aktif)</span>
                                        </span>
                                        <i class="fe fe-chevron-down pp-filter-dd-chev"></i>
                                    </button>
                                    <div class="pp-filter-dd-menu" role="listbox">
                                        <button type="button" class="pp-filter-dd-item is-selected" data-val="" data-dot="#64748b" data-label="Semua (aktif)">
                                            <span class="pp-filter-dd-item-left"><span class="pp-filter-dd-dot" style="background:#64748b;"></span> Semua (aktif)</span>
                                            <i class="fe fe-check pp-filter-dd-check"></i>
                                        </button>
                                        <button type="button" class="pp-filter-dd-item" data-val="inprod" data-dot="#0284c7" data-label="In Production">
                                            <span class="pp-filter-dd-item-left"><span class="pp-filter-dd-dot" style="background:#0284c7;"></span> In Production</span>
                                            <i class="fe fe-check pp-filter-dd-check"></i>
                                        </button>
                                        <button type="button" class="pp-filter-dd-item" data-val="done" data-dot="#16a34a" data-label="Completed">
                                            <span class="pp-filter-dd-item-left"><span class="pp-filter-dd-dot" style="background:#16a34a;"></span> Completed</span>
                                            <i class="fe fe-check pp-filter-dd-check"></i>
                                        </button>
                                    </div>
                                </div>
                                <select class="form-select d-none" id="pp_job_filter_status" aria-hidden="true" tabindex="-1">
                                    <option value="" selected>Semua (aktif)</option>
                                    <option value="inprod">In Production</option>
                                    <option value="done">Completed</option>
                                </select>
                            </div>
                            <div class="pp-cmd-seg pp-cmd-seg--date">
                                <span class="pp-date-badge"><i class="fe fe-calendar"></i></span>
                                <input type="text" class="form-control pp-cmd-date-input" id="pp_job_filter_date"
                                    placeholder="DD-MM-YYYY — DD-MM-YYYY" readonly aria-label="Tanggal">
                            </div>
                            <div class="pp-cmd-seg pp-cmd-seg--reset">
                                <button type="button" class="btn btn-outline-secondary pp-reset-btn" id="pp_job_filter_clear">
                                    <i class="fe fe-rotate-ccw"></i> Reset
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="card-body p-0">
                        <div class="table-responsive dt-pending" id="tablePpJob-wrap">
                            <div class="dt-skeleton" aria-hidden="true">
                                <div class="dt-skeleton-head" style="grid-template-columns: 12% 16% 28% 20% 14% 10%;">
                                    <span style="width:60%"></span>
                                    <span style="width:60%"></span>
                                    <span style="width:70%"></span>
                                    <span style="width:50%"></span>
                                    <span style="width:60%"></span>
                                    <span style="width:40%"></span>
                                </div>
                                <div class="dt-skeleton-body">
                                    @for ($i = 0; $i < 5; $i++)
                                        <div class="dt-skeleton-row" style="grid-template-columns: 12% 16% 28% 20% 14% 10%;">
                                            <span class="skel-text" style="width:60%"></span>
                                            <span class="skel-text" style="width:70%"></span>
                                            <span class="skel-text" style="width:80%"></span>
                                            <span class="skel-text" style="width:60%"></span>
                                            <span class="skel-badge" style="width:65%"></span>
                                            <span class="skel-btn" style="justify-self:center"></span>
                                        </div>
                                    @endfor
                                </div>
                            </div>
                            <table class="table table-center table-hover mb-0" id="tablePpJob">
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Kode WO</th>
                                        <th>PIC</th>
                                        <th>SPKP / PP</th>
                                        <th class="text-center">Status</th>
                                        <th class="no-sort text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="pp-pane-bahan" role="tabpanel">
                <div class="card card-table mb-2">
                    <div class="pp-filter-box">
                        <div class="pp-cmd-bar">
                            <div class="pp-cmd-seg pp-cmd-seg--select2-grow">
                                <select class="form-select" id="pp_bahan_filter_wo" aria-label="Work Order">
                                    <option value=""></option>
                                </select>
                            </div>
                            <div class="pp-cmd-seg pp-cmd-seg--select2-grow">
                                <select class="form-select" id="pp_bahan_filter_pic" aria-label="PIC">
                                    <option value=""></option>
                                </select>
                            </div>
                            <div class="pp-cmd-seg pp-cmd-seg--status">
                                <div class="pp-filter-dd" data-pp-dd="#pp_bahan_filter_stage">
                                    <button type="button" class="pp-filter-dd-trigger" aria-haspopup="listbox" aria-expanded="false">
                                        <span class="pp-filter-dd-left">
                                            <span class="pp-filter-dd-dot" style="background:#64748b;"></span>
                                            <span class="pp-filter-dd-label">Semua Status</span>
                                        </span>
                                        <i class="fe fe-chevron-down pp-filter-dd-chev"></i>
                                    </button>
                                    <div class="pp-filter-dd-menu" role="listbox">
                                        <button type="button" class="pp-filter-dd-item is-selected" data-val="" data-dot="#64748b" data-label="Semua Status">
                                            <span class="pp-filter-dd-item-left"><span class="pp-filter-dd-dot" style="background:#64748b;"></span> Semua Status</span>
                                            <i class="fe fe-check pp-filter-dd-check"></i>
                                        </button>
                                        <button type="button" class="pp-filter-dd-item" data-val="awaiting_qc" data-dot="#0284c7" data-label="Menunggu QC">
                                            <span class="pp-filter-dd-item-left"><span class="pp-filter-dd-dot" style="background:#0284c7;"></span> Menunggu QC</span>
                                            <i class="fe fe-check pp-filter-dd-check"></i>
                                        </button>
                                        <button type="button" class="pp-filter-dd-item" data-val="awaiting_ops" data-dot="#eab308" data-label="Menunggu Kepala Ops">
                                            <span class="pp-filter-dd-item-left"><span class="pp-filter-dd-dot" style="background:#eab308;"></span> Menunggu Kepala Ops</span>
                                            <i class="fe fe-check pp-filter-dd-check"></i>
                                        </button>
                                    </div>
                                </div>
                                <select class="form-select d-none" id="pp_bahan_filter_stage" aria-hidden="true" tabindex="-1">
                                    <option value="" selected>Semua</option>
                                    <option value="awaiting_qc">Menunggu QC</option>
                                    <option value="awaiting_ops">Menunggu Kepala Ops</option>
                                </select>
                            </div>
                            <div class="pp-cmd-seg pp-cmd-seg--date">
                                <span class="pp-date-badge"><i class="fe fe-calendar"></i></span>
                                <input type="text" class="form-control pp-cmd-date-input" id="pp_bahan_filter_date"
                                    placeholder="DD-MM-YYYY — DD-MM-YYYY" readonly aria-label="Tanggal">
                            </div>
                            <div class="pp-cmd-seg pp-cmd-seg--reset">
                                <button type="button" class="btn btn-outline-secondary pp-reset-btn" id="pp_bahan_filter_clear">
                                    <i class="fe fe-rotate-ccw"></i> Reset
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive dt-pending" id="tablePpBahan-wrap">
                            <div class="dt-skeleton" aria-hidden="true">
                                <div class="dt-skeleton-head" style="grid-template-columns: 16% 16% 18% 16% 16% 18%;">
                                    <span style="width:60%"></span><span style="width:60%"></span>
                                    <span style="width:70%"></span><span style="width:50%"></span>
                                    <span style="width:60%"></span><span style="width:40%"></span>
                                </div>
                                <div class="dt-skeleton-body">
                                    @for ($i = 0; $i < 5; $i++)
                                        <div class="dt-skeleton-row" style="grid-template-columns: 16% 16% 18% 16% 16% 18%;">
                                            <span class="skel-text" style="width:70%"></span>
                                            <span class="skel-text" style="width:60%"></span>
                                            <span class="skel-text" style="width:80%"></span>
                                            <span class="skel-text" style="width:60%"></span>
                                            <span class="skel-badge" style="width:65%"></span>
                                            <span class="skel-btn" style="justify-self:center"></span>
                                        </div>
                                    @endfor
                                </div>
                            </div>
                            <table class="table table-center table-hover mb-0" id="tablePpBahan">
                                <thead>
                                    <tr>
                                        <th>No. STB</th>
                                        <th>WO</th>
                                        <th>PIC</th>
                                        <th>PP</th>
                                        <th class="text-center">Tahap</th>
                                        <th class="no-sort text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="pp-pane-histori" role="tabpanel">
                <div class="card card-table mb-2">
                    <div class="pp-filter-box">
                        <div class="pp-cmd-bar">
                            <div class="pp-cmd-seg pp-cmd-seg--search">
                                <i class="fe fe-search pp-cmd-ic"></i>
                                <input type="text" class="form-control pp-cmd-input" id="pp_histori_filter_product"
                                    placeholder="Cari kode produksi, produk, atau SKU…" autocomplete="off" aria-label="Produk">
                            </div>
                            <div class="pp-cmd-seg pp-cmd-seg--select2">
                                <select class="form-select" id="pp_histori_filter_supervisor" aria-label="Supervisor">
                                    <option value=""></option>
                                </select>
                            </div>
                            <div class="pp-cmd-seg pp-cmd-seg--date">
                                <span class="pp-date-badge"><i class="fe fe-calendar"></i></span>
                                <input type="text" class="form-control pp-cmd-date-input" id="pp_histori_filter_date"
                                    placeholder="DD-MM-YYYY — DD-MM-YYYY" readonly aria-label="Tanggal Selesai">
                            </div>
                            <div class="pp-cmd-seg pp-cmd-seg--reset">
                                <button type="button" class="btn btn-outline-secondary pp-reset-btn" id="pp_histori_filter_clear">
                                    <i class="fe fe-rotate-ccw"></i> Reset
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="card-body p-0">
                        <div class="table-responsive dt-pending" id="tablePpHistori-wrap">
                            <div class="dt-skeleton" aria-hidden="true">
                                <div class="dt-skeleton-head" style="grid-template-columns: 12% 14% 24% 14% 16% 12% 8%;">
                                    <span style="width:60%"></span>
                                    <span style="width:60%"></span>
                                    <span style="width:70%"></span>
                                    <span style="width:50%"></span>
                                    <span style="width:60%"></span>
                                    <span style="width:55%"></span>
                                    <span style="width:40%"></span>
                                </div>
                                <div class="dt-skeleton-body">
                                    @for ($i = 0; $i < 5; $i++)
                                        <div class="dt-skeleton-row" style="grid-template-columns: 12% 14% 24% 14% 16% 12% 8%;">
                                            <span class="skel-text" style="width:60%"></span>
                                            <span class="skel-text" style="width:70%"></span>
                                            <span class="skel-text" style="width:80%"></span>
                                            <span class="skel-text" style="width:50%"></span>
                                            <span class="skel-text" style="width:65%"></span>
                                            <span class="skel-badge" style="width:65%"></span>
                                            <span class="skel-btn" style="justify-self:center"></span>
                                        </div>
                                    @endfor
                                </div>
                            </div>
                            <table class="table table-center table-hover mb-0" id="tablePpHistori">
                                <thead>
                                    <tr>
                                        <th>Tanggal Selesai</th>
                                        <th>Kode Produksi</th>
                                        <th>Item</th>
                                        <th class="text-center">Qty</th>
                                        <th>Supervisor</th>
                                        <th class="text-center">Status</th>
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

        {{-- Ringkasan empat tahap dinonaktifkan. Tanpa #pp-stage-tables, JS melewati request ringkasan.
        <div class="row g-3 mb-4" id="pp-stage-tables">
            <!-- 1. Released -->
            <div class="col-xl-3 col-lg-6 col-md-12 d-flex flex-column">
                <div class="card card-table pp-stage-card h-100 mb-0 d-flex flex-column">
                    <div class="card-header d-flex align-items-center justify-content-between py-2 px-3 bg-white border-bottom">
                        <div class="d-flex align-items-center gap-2">
                            <span class="pp-stage-icon stage-icon-primary"><i class="fe fe-clipboard"></i></span>
                            <h6 class="pp-stage-title mb-0">Released</h6>
                        </div>
                        <span class="badge pp-stage-badge badge-stage-primary" id="countPpReleased">0 Data</span>
                    </div>
                    <div class="card-body p-0 d-flex flex-column justify-content-between flex-grow-1">
                        <div class="table-responsive dt-pending flex-grow-1" id="tablePpReleased-wrap">
                            <div class="dt-skeleton" aria-hidden="true">
                                <div class="dt-skeleton-head" style="grid-template-columns: 72% 28%;">
                                    <span style="width:70%"></span><span style="width:40%"></span>
                                </div>
                                <div class="dt-skeleton-body">
                                    @for ($i = 0; $i < 3; $i++)
                                        <div class="dt-skeleton-row" style="grid-template-columns: 72% 28%;">
                                            <span class="skel-text" style="width:75%"></span>
                                            <span class="skel-btn" style="justify-self:end;width:28px;height:28px;"></span>
                                        </div>
                                    @endfor
                                </div>
                            </div>
                            <table class="table table-hover mb-0 pp-stage-table" id="tablePpReleased">
                                <thead>
                                    <tr>
                                        <th>Kode / Tanggal</th>
                                        <th class="text-end">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Work Order -->
            <div class="col-xl-3 col-lg-6 col-md-12 d-flex flex-column">
                <div class="card card-table pp-stage-card h-100 mb-0 d-flex flex-column">
                    <div class="card-header d-flex align-items-center justify-content-between py-2 px-3 bg-white border-bottom">
                        <div class="d-flex align-items-center gap-2">
                            <span class="pp-stage-icon stage-icon-primary"><i class="fe fe-truck"></i></span>
                            <h6 class="pp-stage-title mb-0">Work Order</h6>
                        </div>
                        <span class="badge pp-stage-badge badge-stage-primary" id="countPpWorkOrder">0 Data</span>
                    </div>
                    <div class="card-body p-0 d-flex flex-column justify-content-between flex-grow-1">
                        <div class="table-responsive dt-pending flex-grow-1" id="tablePpWorkOrder-wrap">
                            <div class="dt-skeleton" aria-hidden="true">
                                <div class="dt-skeleton-head" style="grid-template-columns: 72% 28%;">
                                    <span style="width:70%"></span><span style="width:40%"></span>
                                </div>
                                <div class="dt-skeleton-body">
                                    @for ($i = 0; $i < 3; $i++)
                                        <div class="dt-skeleton-row" style="grid-template-columns: 72% 28%;">
                                            <span class="skel-text" style="width:75%"></span>
                                            <span class="skel-btn" style="justify-self:end;width:28px;height:28px;"></span>
                                        </div>
                                    @endfor
                                </div>
                            </div>
                            <table class="table table-hover mb-0 pp-stage-table" id="tablePpWorkOrder">
                                <thead>
                                    <tr>
                                        <th>Kode / Tanggal</th>
                                        <th class="text-end">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. Produksi -->
            <div class="col-xl-3 col-lg-6 col-md-12 d-flex flex-column">
                <div class="card card-table pp-stage-card h-100 mb-0 d-flex flex-column">
                    <div class="card-header d-flex align-items-center justify-content-between py-2 px-3 bg-white border-bottom">
                        <div class="d-flex align-items-center gap-2">
                            <span class="pp-stage-icon stage-icon-info"><i class="fe fe-activity"></i></span>
                            <h6 class="pp-stage-title mb-0">Produksi</h6>
                        </div>
                        <span class="badge pp-stage-badge badge-stage-info" id="countPpProduksi">0 Data</span>
                    </div>
                    <div class="card-body p-0 d-flex flex-column justify-content-between flex-grow-1">
                        <div class="table-responsive dt-pending flex-grow-1" id="tablePpProduksi-wrap">
                            <div class="dt-skeleton" aria-hidden="true">
                                <div class="dt-skeleton-head" style="grid-template-columns: 72% 28%;">
                                    <span style="width:70%"></span><span style="width:40%"></span>
                                </div>
                                <div class="dt-skeleton-body">
                                    @for ($i = 0; $i < 3; $i++)
                                        <div class="dt-skeleton-row" style="grid-template-columns: 72% 28%;">
                                            <span class="skel-text" style="width:75%"></span>
                                            <span class="skel-btn" style="justify-self:end;width:28px;height:28px;"></span>
                                        </div>
                                    @endfor
                                </div>
                            </div>
                            <table class="table table-hover mb-0 pp-stage-table" id="tablePpProduksi">
                                <thead>
                                    <tr>
                                        <th>Kode / Tanggal</th>
                                        <th class="text-end">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 4. Selesai Produksi -->
            <div class="col-xl-3 col-lg-6 col-md-12 d-flex flex-column">
                <div class="card card-table pp-stage-card h-100 mb-0 d-flex flex-column">
                    <div class="card-header d-flex align-items-center justify-content-between py-2 px-3 bg-white border-bottom">
                        <div class="d-flex align-items-center gap-2">
                            <span class="pp-stage-icon stage-icon-success"><i class="fe fe-check-circle"></i></span>
                            <h6 class="pp-stage-title mb-0">Selesai Produksi</h6>
                        </div>
                        <span class="badge pp-stage-badge badge-stage-success" id="countPpSelesai">0 Data</span>
                    </div>
                    <div class="card-body p-0 d-flex flex-column justify-content-between flex-grow-1">
                        <div class="table-responsive dt-pending flex-grow-1" id="tablePpSelesai-wrap">
                            <div class="dt-skeleton" aria-hidden="true">
                                <div class="dt-skeleton-head" style="grid-template-columns: 72% 28%;">
                                    <span style="width:70%"></span><span style="width:40%"></span>
                                </div>
                                <div class="dt-skeleton-body">
                                    @for ($i = 0; $i < 3; $i++)
                                        <div class="dt-skeleton-row" style="grid-template-columns: 72% 28%;">
                                            <span class="skel-text" style="width:75%"></span>
                                            <span class="skel-btn" style="justify-self:end;width:28px;height:28px;"></span>
                                        </div>
                                    @endfor
                                </div>
                            </div>
                            <table class="table table-hover mb-0 pp-stage-table" id="tablePpSelesai">
                                <thead>
                                    <tr>
                                        <th>Kode / Tanggal</th>
                                        <th class="text-end">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        --}}

    </div>
</div>

<style>
    #modalAddPlanning .modal-dialog {
        max-width: 840px;
        margin: 1.5rem auto;
    }
    #modalAddPlanning .modal-content {
        border-radius: 16px;
        overflow: hidden;
        border: none;
        box-shadow: 0 20px 45px rgba(0, 0, 0, 0.2);
    }
    #modalAddPlanning .modal-header {
        background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%) !important;
        padding: 18px 24px;
        border: 0;
    }
    #modalAddPlanning .modal-body {
        background: #ffffff;
        padding: 24px !important;
    }
    /* Modern Inputs & Selects inside #modalAddPlanning */
    #modalAddPlanning .form-control,
    #modalAddPlanning .form-select {
        height: 40px !important;
        min-height: 40px !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 9px !important;
        font-size: 13px !important;
        font-weight: 500 !important;
        color: #0f172a !important;
        background-color: #ffffff !important;
        box-shadow: none !important;
        transition: border-color 0.16s ease, box-shadow 0.16s ease, background-color 0.16s ease !important;
    }
    #modalAddPlanning .form-control::placeholder {
        color: #94a3b8 !important;
        font-weight: 400 !important;
    }
    #modalAddPlanning .form-control:hover:not(:disabled),
    #modalAddPlanning .form-select:hover:not(:disabled) {
        border-color: #94a3b8 !important;
    }
    #modalAddPlanning .form-control:focus,
    #modalAddPlanning .form-select:focus {
        border-color: #2563eb !important;
        background-color: #ffffff !important;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
        outline: none !important;
    }
    #modalAddPlanning .form-control:disabled,
    #modalAddPlanning .form-select:disabled {
        background-color: #f1f5f9 !important;
        border-color: #e2e8f0 !important;
        color: #64748b !important;
        cursor: not-allowed !important;
    }
    #modalAddPlanning #tablePpFormItems .form-control,
    #modalAddPlanning #tablePpFormItems .form-select {
        height: 34px !important;
        min-height: 34px !important;
        border-radius: 8px !important;
        font-size: 12.5px !important;
    }

    /* Modern Select2 Trigger & Dropdown — berlaku di seluruh halaman & semua modal Production Planning */
    .modal .select2-container {
        width: 100% !important;
    }
    .modal .select2-container--default .select2-selection--single,
    .modal .select2-container .select2-selection--single {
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
    #tablePpFormItems .select2-container--default .select2-selection--single,
    #tablePpFormItems .select2-container .select2-selection--single {
        height: 34px !important;
        min-height: 34px !important;
        border-radius: 8px !important;
    }
    #tablePpFormItems .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 32px !important;
        padding-left: 10px !important;
        padding-right: 28px !important;
        font-size: 12.5px !important;
    }
    #tablePpFormItems .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 32px !important;
        width: 24px !important;
    }
    .modal .select2-container--default .select2-selection--single:hover {
        border-color: #94a3b8 !important;
    }
    .modal .select2-container--default.select2-container--open .select2-selection--single,
    .modal .select2-container--default.select2-container--focus .select2-selection--single {
        border-color: #2563eb !important;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
    }
    .modal .select2-container--default .select2-selection--single .select2-selection__rendered {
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
    .modal .select2-container--default .select2-selection--single .select2-selection__placeholder {
        color: #94a3b8 !important;
        font-weight: 400 !important;
    }
    .modal .select2-container--default .select2-selection--single .select2-selection__clear {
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
    .modal .select2-container--default .select2-selection--single .select2-selection__clear:hover {
        background-color: #fee2e2 !important;
        color: #dc2626 !important;
    }
    .modal .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 38px !important;
        width: 26px !important;
        right: 6px !important;
        top: 0 !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
    }
    .modal .select2-container--default .select2-selection--single .select2-selection__arrow b {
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
    .modal .select2-container--default.select2-container--open .select2-selection--single .select2-selection__arrow b {
        transform: rotate(-135deg) !important;
        border-color: #2563eb !important;
        margin-top: 2px !important;
    }
    .modal .select2-container--default.select2-container--disabled .select2-selection--single {
        background-color: #f1f5f9 !important;
        border-color: #e2e8f0 !important;
        box-shadow: none !important;
        cursor: not-allowed !important;
    }
    .modal .select2-container--default.select2-container--disabled .select2-selection--single .select2-selection__rendered {
        color: #64748b !important;
    }
    .modal .select2-container--default.select2-container--disabled .select2-selection--single .select2-selection__clear,
    .modal .select2-container--default.select2-container--disabled .select2-selection--single .select2-selection__arrow {
        display: none !important;
    }
    .select2-dropdown {
        z-index: 1065 !important;
        border: 1px solid #e2e8f0 !important;
        border-radius: 12px !important;
        box-shadow: 0 14px 32px -6px rgba(15, 23, 42, 0.18), 0 4px 10px -2px rgba(15, 23, 42, 0.06) !important;
        padding: 6px !important;
        margin-top: 5px !important;
        background: #ffffff !important;
        overflow: hidden !important;
    }
    .select2-dropdown .select2-search--dropdown {
        padding: 2px 2px 6px !important;
    }
    .select2-dropdown .select2-search--dropdown .select2-search__field {
        height: 36px !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 8px !important;
        padding: 4px 11px !important;
        font-size: 13px !important;
        color: #1e293b !important;
        background: #f8fafc !important;
        outline: none !important;
        transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease !important;
    }
    .select2-dropdown .select2-search--dropdown .select2-search__field:focus {
        background: #ffffff !important;
        border-color: #2563eb !important;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12) !important;
    }
    .select2-dropdown .select2-results__options {
        max-height: 230px !important;
        padding: 0 !important;
    }
    .select2-dropdown .select2-results__options::-webkit-scrollbar {
        width: 6px;
    }
    .select2-dropdown .select2-results__options::-webkit-scrollbar-track {
        background: transparent;
    }
    .select2-dropdown .select2-results__options::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 6px;
    }
    .select2-dropdown .select2-results__options::-webkit-scrollbar-thumb:hover {
        background: #94a3b8;
    }
    .select2-dropdown .select2-results__option {
        padding: 8px 11px !important;
        border-radius: 8px !important;
        font-size: 13px !important;
        font-weight: 500 !important;
        color: #1e293b !important;
        line-height: 1.4 !important;
        margin-bottom: 2px !important;
        position: relative !important;
        transition: background-color 0.12s ease, color 0.12s ease !important;
    }
    .select2-dropdown .select2-results__option:last-child {
        margin-bottom: 0 !important;
    }
    .select2-dropdown .select2-results__option--highlighted[aria-selected],
    .select2-dropdown .select2-results__option--highlighted {
        background-color: #eff6ff !important;
        color: #1d4ed8 !important;
    }
    .select2-dropdown .select2-results__option[aria-selected="true"] {
        background-color: #f1f5f9 !important;
        color: #0f172a !important;
        font-weight: 600 !important;
        padding-right: 28px !important;
    }
    .select2-dropdown .select2-results__option[aria-selected="true"]::after {
        content: "✓";
        position: absolute;
        right: 11px;
        top: 50%;
        transform: translateY(-50%);
        font-size: 12px;
        font-weight: 700;
        color: #2563eb;
    }
    .select2-dropdown .select2-results__message {
        color: #94a3b8 !important;
        font-size: 12.5px !important;
        padding: 8px 10px !important;
    }
    #tablePpFormItems thead th {
        background: #f8fafc !important;
        color: #475569 !important;
        font-size: 11px !important;
        font-weight: 700 !important;
        text-transform: uppercase !important;
        letter-spacing: 0.4px !important;
        border-bottom: 2px solid #e2e8f0 !important;
        padding: 9px 12px !important;
    }
    #tablePpFormItems tbody td {
        padding: 8px 12px !important;
        vertical-align: middle !important;
        font-size: 13px !important;
        border-bottom: 1px solid #f1f5f9 !important;
    }
    #tablePpFormItems tbody tr:hover td {
        background-color: #f8fafc !important;
    }
    #tablePpFormItems tbody tr.pg-popup-table-empty:hover td,
    #tablePpFormItems tbody tr.pg-popup-table-empty td {
        background-color: #ffffff !important;
        border-bottom: 0 !important;
        padding: 32px 16px !important;
    }
    .pp-items-empty-state {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        gap: 5px;
    }
    .pp-items-empty-ic {
        width: 42px;
        height: 42px;
        border-radius: 12px;
        background: #eff6ff;
        border: 1px solid #dbeafe;
        color: #2563eb;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        margin-bottom: 4px;
    }
    .pp-items-empty-title {
        font-size: 13.5px;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.3;
    }
    .pp-items-empty-sub {
        font-size: 12px;
        color: #64748b;
        line-height: 1.45;
    }
    .pp-items-empty-sub strong {
        color: #2563eb;
        font-weight: 600;
    }

    /* Tombol Tambah Item Modal Buat Planning (Premium Outline) */
    #modalAddPlanning #btn-pp-add-item,
    #modalAddPlanning .btn-outline-primary {
        background-color: #ffffff !important;
        border: 1.5px solid #2563eb !important;
        color: #2563eb !important;
        font-weight: 600 !important;
        border-radius: 9px !important;
        height: 40px !important;
        font-size: 13px !important;
        line-height: 1 !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 6px !important;
        box-shadow: 0 1px 2px rgba(37, 99, 235, 0.08) !important;
        transition: all 0.18s ease-in-out !important;
    }
    #modalAddPlanning #btn-pp-add-item i,
    #modalAddPlanning #btn-pp-add-item span,
    #modalAddPlanning .btn-outline-primary i,
    #modalAddPlanning .btn-outline-primary span {
        color: inherit !important;
        transition: color 0.18s ease-in-out !important;
    }
    #modalAddPlanning #btn-pp-add-item:hover,
    #modalAddPlanning #btn-pp-add-item:focus,
    #modalAddPlanning .btn-outline-primary:hover,
    #modalAddPlanning .btn-outline-primary:focus {
        background-color: #2563eb !important;
        border-color: #2563eb !important;
        color: #ffffff !important;
        transform: translateY(-1px) !important;
        box-shadow: 0 4px 10px rgba(37, 99, 235, 0.28) !important;
    }
    #modalAddPlanning #btn-pp-add-item:active,
    #modalAddPlanning .btn-outline-primary:active {
        background-color: #1d4ed8 !important;
        border-color: #1d4ed8 !important;
        color: #ffffff !important;
        transform: translateY(0) !important;
        box-shadow: 0 2px 4px rgba(37, 99, 235, 0.2) !important;
    }
    #modalAddPlanning #btn-pp-add-item:hover i,
    #modalAddPlanning #btn-pp-add-item:hover span,
    #modalAddPlanning #btn-pp-add-item:focus i,
    #modalAddPlanning #btn-pp-add-item:focus span,
    #modalAddPlanning #btn-pp-add-item:active i,
    #modalAddPlanning #btn-pp-add-item:active span,
    #modalAddPlanning .btn-outline-primary:hover i,
    #modalAddPlanning .btn-outline-primary:hover span,
    #modalAddPlanning .btn-outline-primary:focus i,
    #modalAddPlanning .btn-outline-primary:focus span,
    #modalAddPlanning .btn-outline-primary:active i,
    #modalAddPlanning .btn-outline-primary:active span {
        color: #ffffff !important;
    }
</style>

<div class="modal custom-modal fade pg-modal--form" id="modalAddPlanning" tabindex="-1"
    aria-labelledby="modalAddPlanningLabel" aria-hidden="true" data-bs-backdrop="static" data-bs-focus="false">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content d-flex flex-column">
            <div class="modal-header">
                <div class="d-flex align-items-center gap-3">
                    <div class="pg-modal-icon">
                        <i class="fe fe-calendar"></i>
                    </div>
                    <div>
                        <h5 class="mb-0 fw-bold text-white modal-title" id="modalAddPlanningLabel"
                            style="font-size:16px;letter-spacing:.2px;">Buat Production Planning</h5>
                        <small class="d-block text-white-50">Rencana produksi manual</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="formAddPlanning" class="d-flex flex-column flex-grow-1" style="margin:0;min-height:0;" onsubmit="return false;">
                <div class="modal-body p-4 bg-white d-flex flex-column flex-grow-1" style="overflow:hidden;">
                    <!-- Baris 1: Tanggal Rencana & Catatan -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-5 col-12">
                            <label class="form-label mb-1 text-muted fw-bold text-uppercase" style="font-size:11px;letter-spacing:.3px;" for="add_pp_date">
                                Tanggal Rencana <span class="text-danger">*</span>
                            </label>
                            <div class="cal-icon cal-icon-info">
                                <input type="text" class="form-control" id="add_pp_date"
                                    value="{{ date('d/m/Y') }}" required
                                    style="font-size:13.5px;border-radius:6px;height:38px;">
                            </div>
                        </div>
                        <div class="col-md-7 col-12">
                            <label class="form-label mb-1 text-muted fw-bold text-uppercase" style="font-size:11px;letter-spacing:.3px;" for="add_pp_notes">
                                Catatan (Opsional)
                            </label>
                            <input type="text" class="form-control" id="add_pp_notes"
                                placeholder="Contoh: Lonjakan pesanan, persiapan stok, promo..."
                                style="font-size:13.5px;border-radius:6px;height:38px;">
                        </div>
                    </div>

                    <!-- Divider Section Item -->
                    <div class="d-flex align-items-center justify-content-between mb-2 mt-1 pt-3 border-top">
                        <div class="d-flex align-items-center gap-2">
                            <span class="fw-bold text-dark text-uppercase" style="font-size:11px;letter-spacing:.4px;">
                                <i class="fe fe-layers text-primary me-1"></i> Produk yang Direncanakan
                            </span>
                        </div>
                        <span class="badge bg-light text-secondary border" id="pp-form-item-count">0 item</span>
                    </div>

                    <!-- Input card (tetap di atas) + tabel scroll internal (PG Popup Table) -->
                    <div id="pp-manual-add-wrap" class="pg-popup-table-input">
                        <div class="row g-2 align-items-end">
                            <div class="col-md-5 col-12">
                                <label class="form-label mb-1 text-muted fw-bold text-uppercase" style="font-size:11px;letter-spacing:.3px;" for="add_pp_product">
                                    Produk Jadi <span class="text-danger">*</span>
                                </label>
                                <select class="form-select" id="add_pp_product" style="height:38px;border-radius:6px;"></select>
                            </div>
                            <div class="col-md-2 col-6">
                                <label class="form-label mb-1 text-muted fw-bold text-uppercase" style="font-size:11px;letter-spacing:.3px;" for="add_pp_qty">
                                    Qty <span class="text-danger">*</span>
                                </label>
                                <input type="number" class="form-control text-center" id="add_pp_qty"
                                    placeholder="0" min="1" value="1"
                                    style="font-size:13.5px;border-radius:6px;height:38px;">
                            </div>
                            <div class="col-md-3 col-6">
                                <label class="form-label mb-1 text-muted fw-bold text-uppercase" style="font-size:11px;letter-spacing:.3px;" for="add_pp_unit">
                                    Satuan <span class="text-danger">*</span>
                                </label>
                                <select class="form-select" id="add_pp_unit" style="font-size:13.5px;border-radius:6px;height:38px;">
                                    <option value="">Pilih satuan...</option>
                                </select>
                            </div>
                            <div class="col-md-2 col-12">
                                <label class="mb-1">&nbsp;</label>
                                <button type="button" class="btn btn-outline-primary w-100 d-inline-flex align-items-center justify-content-center gap-1 fw-semibold" id="btn-pp-add-item" style="height:38px;border-radius:6px;">
                                    <i class="fe fe-plus"></i> <span>Tambah</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive border rounded-3 pg-popup-table-scroll" id="pp-table-items-scroll">
                        <table class="table table-center table-hover table-sm mb-0" id="tablePpFormItems">
                            <thead>
                                <tr>
                                    <th style="width:40px;" class="text-center">No</th>
                                    <th>Produk / Variasi</th>
                                    <th class="text-center" style="width:110px;">Qty Rencana</th>
                                    <th style="width:120px;">Satuan</th>
                                    <th class="text-center no-sort" style="width:60px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="pp-form-items-body">
                                <tr class="pg-popup-table-empty">
                                    <td colspan="5">
                                        <div class="pp-items-empty-state">
                                            <div class="pp-items-empty-ic"><i class="fe fe-package"></i></div>
                                            <div class="pp-items-empty-title">Belum ada produk ditambahkan</div>
                                            <div class="pp-items-empty-sub">Pilih produk jadi, isi qty &amp; satuan di atas, lalu klik <strong>+ Tambah</strong>.</div>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer d-flex justify-content-end gap-2 pg-modal-footer">
                    <button type="button" class="btn pg-btn-cancel" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn pg-btn-save" id="btn-save-planning">
                        <i class="fe fe-check me-1"></i> Simpan Planning
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal View: draft = hijau (Release), released/lain = biru (detail / WO) --}}
<style>
    #modalViewPlanning .modal-dialog {
        width: calc(100% - 2rem) !important;
        max-width: 96vw !important;
        margin: 1.5rem auto !important;
    }
    @media (min-width: 992px) {
        #modalViewPlanning .modal-dialog {
            width: 95vw !important;
            max-width: 1140px !important;
            --bs-modal-width: 1140px !important;
        }
    }
    @media (min-width: 1400px) {
        #modalViewPlanning .modal-dialog {
            max-width: 1240px !important;
            --bs-modal-width: 1240px !important;
        }
    }
    #modalViewPlanning .modal-body {
        padding: 20px !important;
    }
    #modalViewPlanning .table {
        table-layout: auto !important;
        width: 100% !important;
        margin-bottom: 0 !important;
    }
    #modalViewPlanning .table th {
        font-size: 11px !important;
        font-weight: 700 !important;
        text-transform: uppercase !important;
        letter-spacing: 0.3px !important;
        padding: 9px 8px !important;
        white-space: nowrap !important;
        color: #475569 !important;
        background: #f8fafc !important;
    }
    #modalViewPlanning .table td {
        padding: 8px 8px !important;
        vertical-align: middle !important;
        font-size: 12.5px !important;
    }
    #modalViewPlanning .pp-pic-cell {
        background-color: #ffffff;
        border-right: 1px solid #eef2f6 !important;
    }
    @media (min-width: 992px) {
        #modalViewPlanning .table-responsive {
            overflow-x: visible !important;
        }
    }
    #modalViewPlanning tr.pp-row-stock-short > td {
        background-color: #fef2f2 !important;
    }
    #modalViewPlanning tr.pp-row-stock-short > td:first-child {
        box-shadow: inset 3px 0 0 #ef4444;
    }
    #modalViewPlanning .pp-stock-cell {
        font-size: 12px;
        line-height: 1.35;
        color: #334155;
    }
    #modalViewPlanning .pp-stock-cell.is-short {
        color: #b91c1c;
        font-weight: 600;
    }
    #modalViewPlanning #pp-view-stock-alert .alert {
        margin-bottom: 0;
        font-size: 13px;
        white-space: pre-wrap;
    }
    /* Unified Tree Table — Tanpa Card Box / Card dalam Card */
    #modalViewPlanning .pp-rel-table,
    #modalViewPlanning #pp-view-items-table {
        width: 100%;
        margin-bottom: 0;
    }
    /* Unified hover di #pp-view-items-table (termasuk sel rowspan per grup PIC) */
    #modalViewPlanning #pp-view-items-table {
        --bs-table-hover-bg: transparent !important;
        --bs-table-accent-bg: transparent !important;
    }
    #modalViewPlanning #pp-view-items-table > tbody > tr > td {
        background-color: #ffffff;
        box-shadow: none !important;
        transition: background-color 0.14s ease;
    }
    #modalViewPlanning #pp-view-items-table > tbody > tr:not(.pp-row-stock-short):hover > td {
        background-color: #ffffff !important;
    }
    #modalViewPlanning #pp-view-items-table > tbody > tr.is-pic-group-hover:not(.pp-row-stock-short) > td {
        background-color: #f3f7ff !important;
    }
    #modalViewPlanning .pp-rel-table > thead > tr > th,
    #modalViewPlanning #pp-view-items-table > thead > tr > th {
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
        border-bottom: 1px solid #e2e8f0;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        color: #64748b;
        padding: 10px 14px;
        white-space: nowrap;
    }
    /* Header Accordion: Baris Produk Utama */
    #modalViewPlanning .pp-rel-table > tbody > tr.pp-rel-prod-row > td {
        padding: 12px 14px;
        vertical-align: middle;
        border-bottom: 1px solid #e2e8f0;
        font-size: 13px;
        background-color: #ffffff;
        cursor: pointer;
        transition: background-color 0.15s ease;
    }
    #modalViewPlanning .pp-rel-table > tbody > tr.pp-rel-prod-row:hover > td {
        background-color: #f8fafc;
    }

    /* Saat Produk Terbuka (Expanded) */
    #modalViewPlanning .pp-rel-table > tbody > tr.pp-rel-prod-row.is-expanded > td {
        background-color: #f0fdf4 !important; /* Hijau pastel halus */
        border-bottom: 1px solid #dcfce7;
    }
    #modalViewPlanning .pp-rel-table > tbody > tr.pp-rel-prod-row.is-expanded:hover > td {
        background-color: #e6f9ed !important;
    }

    /* Saat Produk Kurang Bahan (Shortage) */
    #modalViewPlanning .pp-rel-table > tbody > tr.pp-rel-prod-row.is-short > td {
        background-color: #ffffff;
    }
    #modalViewPlanning .pp-rel-table > tbody > tr.pp-rel-prod-row.is-short:hover > td {
        background-color: #fff5f5;
    }
    #modalViewPlanning .pp-rel-table > tbody > tr.pp-rel-prod-row.is-short.is-expanded > td {
        background-color: #fff1f2 !important; /* Merah pastel halus */
        border-bottom: 1px solid #fecdd3;
    }
    #modalViewPlanning .pp-rel-table > tbody > tr.pp-rel-prod-row.is-short.is-expanded:hover > td {
        background-color: #ffe4e6 !important;
    }

    #modalViewPlanning .pp-rel-prod-name {
        font-weight: 700;
        color: #0f172a;
        line-height: 1.35;
        font-size: 13.5px;
    }
    /* Loading hanya zona tabel — meta No/Tanggal/Status tetap terlihat */
    #modalViewPlanning .pp-view-table-loading {
        display: none;
        position: absolute;
        inset: 0;
        z-index: 5;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 10px;
        background: rgba(255, 255, 255, 0.94);
        border-radius: 8px;
        min-height: 160px;
    }
    #modalViewPlanning #pp-view-table-zone.is-loading .pp-view-table-loading {
        display: flex !important; /* override inline style legacy */
    }
    #modalViewPlanning #pp-view-table-zone.is-loading > *:not(.pp-view-table-loading) {
        opacity: 0.2;
        pointer-events: none;
        visibility: hidden; /* jangan “flash” data lama / tiba-tiba muncul */
    }
    /* Spinner ikuti tema header: confirm=hijau, form=biru */
    #modalViewPlanning.pg-modal--confirm .pp-view-table-loading .spinner-border {
        color: #059669 !important;
    }
    #modalViewPlanning.pg-modal--form .pp-view-table-loading .spinner-border {
        color: #2563eb !important;
    }

    /* Konfirmasi WO: SKU lebih terbaca */
    #modalViewPlanning .pp-wo-sku {
        font-size: 12.5px !important;
        font-weight: 700 !important;
        color: #334155 !important;
        letter-spacing: 0.2px;
        margin-top: 2px;
    }
    #modalViewPlanning .pp-rel-sku {
        font-weight: 600;
        color: #0f172a;
        font-size: 13px;
        line-height: 1.35;
        background: none;
        border: none;
        padding: 0;
        border-radius: 0;
        font-family: inherit;
    }
    #modalViewPlanning .pp-rel-chevron-wrap {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 26px;
        height: 26px;
        border-radius: 50%;
        background-color: #f1f5f9;
        border: 1px solid #e2e8f0;
        color: #64748b;
        transition: all 0.2s ease;
    }
    #modalViewPlanning .pp-rel-prod-row:hover .pp-rel-chevron-wrap {
        background-color: #e2e8f0;
        color: #334155;
    }
    #modalViewPlanning .pp-rel-chevron {
        transition: transform 0.2s ease, color 0.2s ease;
        display: inline-block;
        font-size: 12px;
    }
    #modalViewPlanning .pp-rel-prod-row.is-expanded .pp-rel-chevron-wrap {
        background-color: #16a34a;
        border-color: #16a34a;
        color: #ffffff;
    }
    #modalViewPlanning .pp-rel-prod-row.is-expanded .pp-rel-chevron {
        transform: rotate(180deg);
        color: #ffffff;
    }
    #modalViewPlanning .pp-rel-prod-row.is-short.is-expanded .pp-rel-chevron-wrap {
        background-color: #dc2626;
        border-color: #dc2626;
        color: #ffffff;
    }

    /* Body Accordion: Sub-rows Bahan Mentah (Background Soft Shaded Drawer) */
    #modalViewPlanning .pp-rel-table > tbody > tr.pp-rel-mat-row > td {
        padding: 9px 14px;
        font-size: 12px;
        vertical-align: middle;
        background-color: #f8fafc !important; /* Latar sub-panel shaded */
        border-bottom: 1px solid #edf2f7;
        transition: background-color 0.15s ease;
    }
    #modalViewPlanning .pp-rel-table > tbody > tr.pp-rel-mat-row > td:first-child {
        padding-left: 32px !important;
    }
    #modalViewPlanning .pp-rel-table > tbody > tr.pp-rel-mat-row:hover > td {
        background-color: #f1f5f9 !important;
    }
    #modalViewPlanning .pp-rel-mat-name {
        color: #475569;
        font-weight: 500;
        font-size: 12.5px;
    }
    #modalViewPlanning .pp-rel-table > tbody > tr.pp-rel-mat-row.table-danger > td {
        background-color: #fff7f7 !important;
        border-bottom-color: #fee2e2;
    }
    #modalViewPlanning .pp-rel-table > tbody > tr.pp-rel-mat-row.table-danger:hover > td {
        background-color: #fee2e2 !important;
    }

    /* Batas Bawah Body Accordion (Rapi & Standar) */
    #modalViewPlanning .pp-rel-table > tbody > tr.pp-rel-mat-last > td {
        border-bottom: 2px solid #cbd5e1 !important;
    }
    .pp-wo-chip {
        display: inline-flex;
        flex-direction: column;
        gap: 6px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 7px 13px;
        color: #1e293b;
        min-width: 200px;
        transition: all 0.18s ease;
    }
    .pp-wo-chip--done {
        background: #f0fdf4;
        border-color: #bbf7d0;
    }
    .pp-wo-chip-main {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        color: inherit;
        text-decoration: none;
    }
    .pp-wo-chip:hover {
        background: #eff6ff;
        border-color: #93c5fd;
        color: #1d4ed8;
        box-shadow: 0 2px 8px rgba(37, 99, 235, 0.1);
        transform: translateY(-1px);
    }
    .pp-wo-chip--done:hover {
        background: #ecfdf5;
        border-color: #86efac;
        color: #166534;
    }
    .pp-wo-chip-icon {
        width: 30px;
        height: 30px;
        border-radius: 8px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        color: #2563eb;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 13px;
        flex-shrink: 0;
        transition: all 0.18s ease;
    }
    .pp-wo-chip:hover .pp-wo-chip-icon {
        background: #2563eb;
        color: #ffffff;
        border-color: #2563eb;
    }
    .pp-wo-chip-info {
        display: flex;
        flex-direction: column;
        line-height: 1.25;
        text-align: left;
    }
    .pp-wo-chip-name {
        font-weight: 600;
        font-size: 12.5px;
        color: #1e293b;
    }
    .pp-wo-chip:hover .pp-wo-chip-name {
        color: #1d4ed8;
    }
    .pp-wo-chip-code {
        font-size: 11px;
        color: #64748b;
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    }
    .pp-wo-chip-action {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        font-size: 11px;
        font-weight: 600;
        color: #2563eb;
        background: #ffffff;
        border: 1px solid #bfdbfe;
        padding: 2.5px 8px;
        border-radius: 6px;
        margin-left: 4px;
        transition: all 0.18s ease;
    }
    .pp-wo-chip:hover .pp-wo-chip-action {
        background: #2563eb;
        color: #ffffff;
        border-color: #2563eb;
    }
    .pp-wo-chip-status {
        display: flex;
        justify-content: flex-start;
    }

    /* Tombol Cetak WO di Modal Detail Planning */
    #modalViewPlanning .pp-btn-print-wo,
    #modalViewPlanning .btn-outline-primary {
        background-color: #ffffff !important;
        border: 1.5px solid #2563eb !important;
        color: #2563eb !important;
        font-weight: 600 !important;
        border-radius: 6px !important;
        padding: 5px 12px !important;
        font-size: 11.5px !important;
        line-height: 1.2 !important;
        transition: all 0.18s ease-in-out !important;
        box-shadow: 0 1px 2px rgba(37, 99, 235, 0.08) !important;
    }
    #modalViewPlanning .pp-btn-print-wo i,
    #modalViewPlanning .pp-btn-print-wo span,
    #modalViewPlanning .btn-outline-primary i,
    #modalViewPlanning .btn-outline-primary span {
        color: inherit !important;
        transition: color 0.18s ease-in-out !important;
    }
    #modalViewPlanning .pp-btn-print-wo:hover,
    #modalViewPlanning .pp-btn-print-wo:focus,
    #modalViewPlanning .pp-btn-print-wo:active,
    #modalViewPlanning .btn-outline-primary:hover,
    #modalViewPlanning .btn-outline-primary:focus,
    #modalViewPlanning .btn-outline-primary:active {
        background-color: #2563eb !important;
        border-color: #2563eb !important;
        color: #ffffff !important;
        transform: translateY(-1px) !important;
        box-shadow: 0 4px 10px rgba(37, 99, 235, 0.28) !important;
    }
    #modalViewPlanning .pp-btn-print-wo:hover i,
    #modalViewPlanning .pp-btn-print-wo:hover span,
    #modalViewPlanning .btn-outline-primary:hover i,
    #modalViewPlanning .btn-outline-primary:hover span {
        color: #ffffff !important;
    }

    /* Tombol Cetak SPK — jangan force display (jQuery hide/show harus jalan) */
    #modalViewPlanning #btn-pp-view-print-spk,
    #modalViewPlanning .pg-btn-print--soft {
        align-items: center !important;
        justify-content: center !important;
        gap: 6px !important;
        background: #eff6ff !important;
        color: #1d4ed8 !important;
        border: 1px solid #bfdbfe !important;
        border-radius: 8px !important;
        padding: 9px 20px !important;
        font-size: 13px !important;
        font-weight: 600 !important;
        height: 42px !important;
        line-height: 1 !important;
        box-shadow: 0 1px 2px rgba(37, 99, 235, 0.05) !important;
        transition: all 0.18s ease-in-out !important;
    }
    #modalViewPlanning #btn-pp-view-print-spk:hover,
    #modalViewPlanning .pg-btn-print--soft:hover {
        background: #dbeafe !important;
        border-color: #93c5fd !important;
        color: #1e40af !important;
        box-shadow: 0 2px 6px rgba(37, 99, 235, 0.15) !important;
        transform: translateY(-1px) !important;
    }
    /* Mode Konfirmasi (Header Hijau: Release to Production & Konfirmasi WO) -> Soft Emerald Tint */
    #modalViewPlanning.pg-modal--confirm #btn-pp-view-print-spk {
        background: #ecfdf5 !important;
        color: #065f46 !important;
        border: 1px solid #a7f3d0 !important;
        box-shadow: 0 1px 2px rgba(5, 150, 105, 0.06) !important;
    }
    #modalViewPlanning.pg-modal--confirm #btn-pp-view-print-spk:hover {
        background: #d1fae5 !important;
        border-color: #6ee7b7 !important;
        color: #047857 !important;
        box-shadow: 0 2px 6px rgba(5, 150, 105, 0.16) !important;
        transform: translateY(-1px) !important;
    }
    #modalViewPlanning #btn-pp-view-print-spk i,
    #modalViewPlanning .pg-btn-print--soft i {
        color: inherit !important;
        font-size: 14px !important;
    }

    /* Edit draft / Edit assign — tampil hanya dengan .is-visible */
    #modalViewPlanning #btn-pp-view-edit-planning,
    #modalViewPlanning #btn-pp-view-edit-assign {
        display: none;
        align-items: center !important;
        justify-content: center !important;
        gap: 6px !important;
        background: #ffffff !important;
        color: #334155 !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 8px !important;
        padding: 9px 18px !important;
        font-size: 13px !important;
        font-weight: 600 !important;
        height: 42px !important;
        line-height: 1 !important;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03) !important;
        transition: all 0.18s ease-in-out !important;
    }
    #modalViewPlanning #btn-pp-view-edit-planning.is-visible,
    #modalViewPlanning #btn-pp-view-edit-assign.is-visible {
        display: inline-flex !important;
    }
    #modalViewPlanning #btn-pp-view-edit-planning:disabled,
    #modalViewPlanning #btn-pp-view-edit-planning.disabled,
    #modalViewPlanning #btn-pp-view-edit-assign:disabled,
    #modalViewPlanning #btn-pp-view-edit-assign.disabled {
        opacity: 0.55 !important;
        pointer-events: none !important;
        cursor: not-allowed !important;
        transform: none !important;
        box-shadow: none !important;
    }
    #modalViewPlanning #btn-pp-view-edit-planning:hover,
    #modalViewPlanning #btn-pp-view-edit-assign:hover {
        background: #f8fafc !important;
        border-color: #94a3b8 !important;
        color: #0f172a !important;
        transform: translateY(-1px) !important;
    }
    #modalViewPlanning #btn-pp-view-edit-planning i,
    #modalViewPlanning #btn-pp-view-edit-assign i {
        color: inherit !important;
        font-size: 14px !important;
    }
</style>
<div class="modal custom-modal fade pg-modal--form" id="modalViewPlanning" tabindex="-1"
    aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content d-flex flex-column">
            <div class="modal-header">
                <div class="d-flex align-items-center gap-3">
                    <div class="pg-modal-icon" id="pp-view-icon-wrap"><i class="fe fe-calendar" id="pp-view-modal-icon"></i></div>
                    <div>
                        <h5 class="mb-0 fw-bold text-white modal-title" id="pp-view-modal-title" style="font-size:16px;">Detail Production Planning</h5>
                        <small class="d-block text-white-50" id="pp-view-subtitle">—</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 bg-white" style="overflow-y:auto;min-height:280px;">
                {{-- Meta langsung tampil (dari baris tabel); loading hanya di zona tabel --}}
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 pb-3 mb-3 border-bottom">
                    <div class="d-flex align-items-center gap-4">
                        <div>
                            <span class="text-muted small text-uppercase fw-bold d-block" style="font-size: 11px; letter-spacing: 0.5px;">No. Perencanaan</span>
                            <span class="fw-bold text-dark fs-6 font-monospace" id="pp-view-code">—</span>
                        </div>
                        <div class="border-start ps-4" style="height: 32px;">
                            <span class="text-muted small text-uppercase fw-bold d-block" style="font-size: 11px; letter-spacing: 0.5px;">Tanggal</span>
                            <span class="fw-bold text-dark fs-6" id="pp-view-date">—</span>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="text-muted small text-uppercase fw-bold" style="font-size: 11px; letter-spacing: 0.5px;">Status:</span>
                        <div id="pp-view-status">—</div>
                    </div>
                </div>

                <div id="pp-view-table-zone" class="position-relative" style="min-height:160px;">
                    <div class="pp-view-table-loading" aria-live="polite" aria-busy="true">
                        <div class="spinner-border" role="status"></div>
                        <span class="text-muted fw-semibold" style="font-size:13px;">Memuat item…</span>
                    </div>
                    <div class="table-responsive mb-0" id="pp-view-items-table-wrap">
                        <table class="table table-hover mb-0 align-middle" id="pp-view-items-table">
                            <thead class="bg-light">
                                <tr id="pp-view-items-head">
                                    <th style="width:18%;">PIC / Work Order</th>
                                    <th style="width:24%;">Produk</th>
                                    <th class="text-end" style="width:6%;">Qty</th>
                                    <th style="width:6%;">Satuan</th>
                                    <th style="width:12%;">Skala</th>
                                    <th style="width:12%;">Armada</th>
                                    <th class="text-center" style="width:11%;">Status</th>
                                    <th class="text-center no-sort" style="width:11%;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="pp-view-items-body"></tbody>
                        </table>
                    </div>
                    {{-- Draft Release: Unified table produk & resep bahan --}}
                    <div id="pp-view-release-accordion-wrap" style="display:none;">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <div class="small text-uppercase text-muted fw-bold" style="letter-spacing:.5px; font-size:11px;">
                                PRODUK &amp; BAHAN MENTAH (RESEP) — PENENTU RELEASE
                            </div>
                            <div class="text-muted small" style="font-size:11.5px;">
                                <i class="fe fe-info text-primary me-1"></i> Klik baris produk untuk buka / tutup rincian bahan
                            </div>
                        </div>
                        <div id="pp-view-release-accordion"></div>
                    </div>
                    <div class="mt-3" id="pp-view-materials-wrap" style="display:none;">
                        <div class="table-responsive mb-0">
                            <table class="table table-sm table-hover mb-0 align-middle" id="pp-view-materials-table">
                                <thead class="bg-light">
                                    <tr>
                                        <th>Bahan mentah</th>
                                        <th class="text-end" style="width:120px;">Butuh</th>
                                        <th class="text-end" style="width:120px;">Stok</th>
                                        <th class="text-center" style="width:90px;">Status</th>
                                    </tr>
                                </thead>
                                <tbody id="pp-view-materials-body"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="mt-3" id="pp-view-stock-alert" style="display:none;"></div>
                    <div class="mt-3 small text-muted" id="pp-view-notes"></div>
                    <div id="pp-view-work-orders" style="display:none !important;">
                        <div id="pp-view-work-orders-list"></div>
                    </div>
                </div>
            </div>
            {{-- Urutan kanan: Tutup → Edit → Cetak → aksi utama (Release / Buat WO / Simpan) --}}
            <div class="modal-footer d-flex justify-content-end gap-2 pg-modal-footer">
                <button type="button" class="btn pg-btn-cancel" data-bs-dismiss="modal">Tutup</button>
                <button type="button" class="btn pg-btn-edit-assign" id="btn-pp-view-edit-planning">
                    <i class="fe fe-edit me-1"></i> Edit
                </button>
                <button type="button" class="btn pg-btn-edit-assign" id="btn-pp-view-edit-assign">
                    <i class="fe fe-edit me-1"></i> Edit
                </button>
                <a class="btn pg-btn-print--soft" id="btn-pp-view-print-spk" href="#" target="_blank" rel="noopener" style="display:none;">
                    <i class="fe fe-printer me-1"></i> Cetak Surat Perintah Kerja
                </a>
                <button type="button" class="btn pg-btn-save" id="btn-pp-view-save-assign" style="display:none;">
                    <i class="fe fe-check me-1"></i> Simpan Perubahan
                </button>
                <button type="button" class="btn pg-btn-confirm" id="btn-pp-view-release" style="display:none;">
                    <i class="fe fe-check me-1"></i> Release to Production
                </button>
                <button type="button" class="btn pg-btn-confirm" id="btn-pp-view-work-order" style="display:none;">
                    <i class="fe fe-check-circle me-1"></i> Buat Work Order
                </button>
            </div>
        </div>
    </div>
</div>

{{-- Modal ACC Draft → Released (Release to Production) --}}
<style>
    #modalApprovePlanning .modal-dialog {
        max-width: 1100px;
        width: calc(100% - 2rem);
        margin: 1.5rem auto;
    }
    #modalApprovePlanning .modal-content {
        border-radius: 16px;
        overflow: hidden;
        border: none;
        box-shadow: 0 20px 45px rgba(0, 0, 0, 0.2);
    }
    #modalApprovePlanning .modal-header {
        background: linear-gradient(135deg, #064e3b 0%, #059669 100%) !important;
        padding: 18px 24px;
        border: 0;
    }
    #modalApprovePlanning .modal-body {
        background: #ffffff;
        padding: 24px !important;
    }
    .pp-approve-table thead th {
        background: #f8fafc !important;
        color: #475569 !important;
        font-size: 11px !important;
        font-weight: 700 !important;
        text-transform: uppercase !important;
        letter-spacing: 0.4px !important;
        border-top: none !important;
        border-bottom: 2px solid #e2e8f0 !important;
        padding: 12px 14px !important;
    }
    .pp-approve-table tbody td {
        padding: 12px 14px !important;
        vertical-align: middle !important;
        font-size: 13.5px !important;
        border-bottom: 1px solid #f1f5f9 !important;
        color: #1e293b;
        background: transparent !important;
    }
    .pp-approve-table tbody tr:hover td {
        background-color: #f8fafc !important;
    }
    .pp-approve-table .pp-release-skala {
        height: 38px !important;
        font-size: 13px !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 8px !important;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.02) !important;
    }
    .pp-approve-table .pp-release-skala:focus {
        border-color: #059669 !important;
        box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.15) !important;
    }
    #modalApprovePlanning .table-responsive {
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        overflow: hidden;
    }
    #modalApprovePlanning .select2-container {
        width: 100% !important;
    }
    #modalApprovePlanning .select2-container--default .select2-selection--single,
    #modalApprovePlanning .select2-container .select2-selection--single {
        height: 40px !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 9px !important;
        display: flex !important;
        align-items: center !important;
        background-color: #ffffff !important;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05) !important;
        cursor: pointer !important;
        transition: border-color 0.16s ease, box-shadow 0.16s ease, background-color 0.16s ease !important;
        position: relative !important;
    }
    #modalApprovePlanning .select2-container--default .select2-selection--single:hover,
    #modalApprovePlanning .select2-container .select2-selection--single:hover {
        background-color: #ffffff !important;
        border-color: #34d399 !important;
        box-shadow: 0 2px 6px rgba(5, 150, 105, 0.10) !important;
    }
    #modalApprovePlanning .select2-container--default .select2-selection--single:hover .select2-selection__arrow b {
        border-color: #059669 !important;
    }
    #modalApprovePlanning .select2-container--default .select2-selection--single:has(.select2-selection__clear) {
        border-color: #a7f3d0 !important;
        background-color: #f9fefb !important;
    }
    #modalApprovePlanning .select2-container--default.select2-container--open .select2-selection--single,
    #modalApprovePlanning .select2-container--default.select2-container--focus .select2-selection--single {
        background-color: #ffffff !important;
        border-color: #059669 !important;
        box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.15) !important;
    }
    #modalApprovePlanning .select2-container--default .select2-selection--single .select2-selection__rendered,
    #modalApprovePlanning .select2-container .select2-selection__rendered {
        line-height: 38px !important;
        padding-left: 12px !important;
        padding-right: 54px !important;
        font-size: 13px !important;
        font-weight: 600 !important;
        color: #0f172a !important;
        display: block !important;
        width: 100% !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
        white-space: nowrap !important;
    }
    #modalApprovePlanning .select2-container--default .select2-selection--single .select2-selection__placeholder {
        color: #64748b !important;
        font-weight: 400 !important;
    }
    #modalApprovePlanning .select2-container--default .select2-selection--single .select2-selection__clear {
        position: absolute !important;
        right: 30px !important;
        top: 50% !important;
        transform: translateY(-50%) !important;
        float: none !important;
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
        font-weight: 500 !important;
        line-height: 1 !important;
        background: transparent !important;
        transition: background-color 0.15s ease, color 0.15s ease !important;
    }
    #modalApprovePlanning .select2-container--default .select2-selection--single .select2-selection__clear:hover {
        background-color: #fee2e2 !important;
        color: #dc2626 !important;
    }
    #modalApprovePlanning .select2-container--default .select2-selection--single .select2-selection__arrow,
    #modalApprovePlanning .select2-container .select2-selection__arrow {
        height: 38px !important;
        width: 24px !important;
        top: 0 !important;
        right: 6px !important;
        position: absolute !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        pointer-events: none !important;
    }
    #modalApprovePlanning .select2-container--default .select2-selection--single .select2-selection__arrow b {
        position: static !important;
        display: inline-block !important;
        width: 6px !important;
        height: 6px !important;
        padding: 0 !important;
        margin: -2px 0 0 0 !important;
        border: none !important;
        border-right: 1.5px solid #64748b !important;
        border-bottom: 1.5px solid #64748b !important;
        transform: rotate(45deg) !important;
        -webkit-transform: rotate(45deg) !important;
        transition: transform 0.2s ease, border-color 0.2s ease !important;
    }
    #modalApprovePlanning .select2-container--default.select2-container--open .select2-selection--single .select2-selection__arrow b {
        transform: rotate(-135deg) !important;
        -webkit-transform: rotate(-135deg) !important;
        border-color: #059669 !important;
        margin-top: 2px !important;
    }
    #modalApprovePlanning .select2-dropdown {
        z-index: 1065 !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 10px !important;
        box-shadow: 0 14px 32px -8px rgba(15, 23, 42, 0.20) !important;
        padding: 6px !important;
        margin-top: 4px !important;
        background: #ffffff !important;
        overflow: hidden !important;
    }
    #modalApprovePlanning .select2-search--dropdown {
        padding: 2px 2px 6px !important;
    }
    #modalApprovePlanning .select2-search--dropdown .select2-search__field {
        height: 34px !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 7px !important;
        padding: 4px 10px !important;
        font-size: 13px !important;
        color: #1e293b !important;
        background: #f8fafc !important;
        outline: none !important;
        transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease !important;
    }
    #modalApprovePlanning .select2-search--dropdown .select2-search__field:focus {
        background: #ffffff !important;
        border-color: #059669 !important;
        box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.12) !important;
    }
    #modalApprovePlanning .select2-results__options {
        max-height: 220px !important;
        padding: 0 !important;
    }
    #modalApprovePlanning .select2-results__option {
        padding: 8px 10px !important;
        border-radius: 7px !important;
        font-size: 13px !important;
        font-weight: 500 !important;
        color: #334155 !important;
        margin-bottom: 2px !important;
        transition: background-color 0.12s ease, color 0.12s ease !important;
    }
    #modalApprovePlanning .select2-results__option:last-child {
        margin-bottom: 0 !important;
    }
    #modalApprovePlanning .select2-results__option--highlighted[aria-selected] {
        background-color: #ecfdf5 !important;
        color: #065f46 !important;
    }
    #modalApprovePlanning .select2-results__option[aria-selected="true"] {
        background-color: #f1f5f9 !important;
        color: #0f172a !important;
        font-weight: 600 !important;
    }
</style>

<div class="modal custom-modal fade pg-modal--confirm" id="modalApprovePlanning" tabindex="-1"
    aria-hidden="true" data-bs-backdrop="static" data-bs-focus="false">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <div class="d-flex align-items-center gap-3">
                    <div class="pg-modal-icon"><i class="fe fe-check-circle"></i></div>
                    <div>
                        <h5 class="mb-0 fw-bold text-white modal-title" style="font-size:16px;">Release to Production</h5>
                        <small class="d-block text-white-50 modal-subtitle">ACC draft → Released to Production</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 bg-white">
                {{-- Info Dokumen & Hint (Tanpa Card Box) --}}
                <div class="d-flex align-items-center justify-content-between pb-3 mb-3 border-bottom">
                    <div class="d-flex align-items-center gap-2">
                        <span class="text-muted small text-uppercase fw-bold" style="font-size: 11px; letter-spacing: 0.5px;">No. Perencanaan:</span>
                        <strong class="text-dark fs-6" id="pp-approve-code">—</strong>
                    </div>
                    <div class="text-muted small">
                        <i class="fe fe-info text-success me-1"></i> PIC &amp; Skala wajib (Armada opsional)
                    </div>
                </div>

                {{-- Tabel Item Planning (Tanpa Card Box) --}}
                <div class="table-responsive mb-0">
                    <table class="table table-hover mb-0 align-middle pp-approve-table">
                        <thead>
                            <tr>
                                <th style="width: 28%; min-width: 160px;">Barang</th>
                                <th style="width: 22%; min-width: 140px;">Skala <span class="text-danger">*</span></th>
                                <th style="width: 25%; min-width: 160px;">PIC <span class="text-danger">*</span></th>
                                <th style="width: 25%; min-width: 160px;">Armada</th>
                            </tr>
                        </thead>
                        <tbody id="pp-release-items"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer d-flex justify-content-end gap-2 pg-modal-footer">
                <button type="button" class="btn pg-btn-cancel" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn pg-btn-confirm" id="btn-confirm-approve-planning">
                    <i class="fe fe-check me-1"></i> Release to Production
                </button>
            </div>
        </div>
    </div>
</div>

{{-- Modal Released → Work Order (form: Skala / PIC / Armada) --}}
<div class="modal custom-modal fade pg-modal--form" id="modalWorkOrderPlanning" tabindex="-1"
    aria-hidden="true" data-bs-backdrop="static" data-bs-focus="false">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content d-flex flex-column">
            <div class="modal-header">
                <div class="d-flex align-items-center gap-3">
                    <div class="pg-modal-icon"><i class="fe fe-truck"></i></div>
                    <div>
                        <h5 class="mb-0 fw-bold text-white modal-title" style="font-size:16px;">Work Order</h5>
                        <small class="d-block text-white-50 modal-subtitle">Isi Skala, PIC, Armada — simpan = In Production + cetak WO per PIC</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 bg-white" style="overflow-y:auto;">
                <div class="mb-2 small"><span class="text-muted">No. PP / SPKP:</span> <strong id="pp-wo-code">—</strong></div>
                <div class="table-responsive border rounded">
                    <table class="table table-sm table-hover mb-0 align-middle">
                        <thead class="bg-light">
                            <tr>
                                <th style="min-width:160px;">Produk</th>
                                <th class="text-end" style="width:70px;">Qty</th>
                                <th style="width:80px;">Satuan</th>
                                <th style="min-width:160px;">Skala <span class="text-danger">*</span></th>
                                <th style="min-width:160px;">PIC <span class="text-danger">*</span></th>
                                <th style="min-width:160px;">Armada <span class="text-danger">*</span></th>
                            </tr>
                        </thead>
                        <tbody id="pp-wo-items-body"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer d-flex justify-content-end gap-2 pg-modal-footer">
                <button type="button" class="btn pg-btn-cancel" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn pg-btn-save" id="btn-confirm-work-order">
                    <i class="fe fe-check me-1"></i> Simpan Work Order
                </button>
            </div>
        </div>
    </div>
</div>

@include('components.modals.production.wo-execution')
@include('components.modals.production.wo-fg-acc')
@include('components.modals.production.wo-materials')

@endsection

@section('custom_js')
@include('components.pp-live-echo')
<script>
    window.ppFullscreen = @json(!empty($ppFullscreen));
    // Halaman aktif (normal ATAU view) — untuk replaceState filter, jangan campur.
    window.ppPageBaseUrl = @json(!empty($ppFullscreen) ? route('productionPlanning.view') : route('productionPlanning'));
    // Hanya untuk buka tab baru fullscreen.
    window.ppViewBaseUrl = @json(route('productionPlanning.view'));
    window.ppMainBaseUrl = @json(route('productionPlanning'));
    window.woEmbed = true;
    window.woMonitor = false;
</script>
<script src="{{ asset('Custom_js/Backoffice/Production/WorkOrders.js') }}?v={{ time() }}"></script>
<script src="{{ asset('Custom_js/Backoffice/Production/Production_Planning.js') }}?v={{ time() }}"></script>
<script>
    (function () {
        function syncPpDd($dd) {
            var targetSel = $dd.attr('data-pp-dd');
            if (!targetSel) return;
            var $sel = $(targetSel);
            if (!$sel.length) return;
            var val = String($sel.val() || '');
            var $match = $dd.find('.pp-filter-dd-item').filter(function () {
                return String($(this).attr('data-val') || '') === val;
            }).first();
            if (!$match.length) $match = $dd.find('.pp-filter-dd-item').first();
            $dd.find('.pp-filter-dd-item').removeClass('is-selected');
            $match.addClass('is-selected');
            $dd.find('.pp-filter-dd-label').text($match.attr('data-label') || $.trim($match.text()));
            var dot = $match.attr('data-dot') || '#64748b';
            $dd.find('.pp-filter-dd-trigger .pp-filter-dd-dot').css('background', dot);
        }

        function syncAllPpDd() {
            $('.pp-filter-dd').each(function () { syncPpDd($(this)); });
        }

        $(document).on('click', '.pp-filter-dd-trigger', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var $dd = $(this).closest('.pp-filter-dd');
            var willOpen = !$dd.hasClass('is-open');
            $('.pp-filter-dd.is-open').not($dd).removeClass('is-open').find('.pp-filter-dd-trigger').attr('aria-expanded', 'false');
            $dd.toggleClass('is-open', willOpen);
            $(this).attr('aria-expanded', willOpen ? 'true' : 'false');
        });

        $(document).on('click', '.pp-filter-dd-item', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var $item = $(this);
            var $dd = $item.closest('.pp-filter-dd');
            var targetSel = $dd.attr('data-pp-dd');
            var val = $item.attr('data-val');
            $dd.removeClass('is-open').find('.pp-filter-dd-trigger').attr('aria-expanded', 'false');
            if (targetSel && $(targetSel).length) {
                $(targetSel).val(val).trigger('change');
            }
            syncPpDd($dd);
        });

        $(document).on('click', function (e) {
            if (!$(e.target).closest('.pp-filter-dd').length) {
                $('.pp-filter-dd.is-open').removeClass('is-open').find('.pp-filter-dd-trigger').attr('aria-expanded', 'false');
            }
        });

        $(document).on('keydown', function (e) {
            if (e.key === 'Escape') {
                $('.pp-filter-dd.is-open').removeClass('is-open').find('.pp-filter-dd-trigger').attr('aria-expanded', 'false');
            }
        });

        $(document).on('change', '#pp_filter_status, #pp_job_filter_status, #pp_bahan_filter_stage', function () {
            var id = '#' + this.id;
            $('.pp-filter-dd[data-pp-dd="' + id + '"]').each(function () { syncPpDd($(this)); });
        });

        $(document).on('click', '#pp_filter_clear, #pp_job_filter_clear, #pp_bahan_filter_clear', function () {
            setTimeout(syncAllPpDd, 0);
        });

        $(document).on('select2:open', '#pp_job_filter_supervisor, #pp_bahan_filter_pic, #pp_bahan_filter_wo, #pp_histori_filter_supervisor', function () {
            $('.select2-container--open .select2-dropdown').addClass('pp-cmd-s2-dd');
        });

        $(function () {
            setTimeout(syncAllPpDd, 50);
            setTimeout(syncAllPpDd, 300);
        });
    })();
</script>
@endsection
