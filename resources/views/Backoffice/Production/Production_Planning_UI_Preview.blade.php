<?php $page = 'production_planning'; ?>
@extends('layout.mainlayout')

@section('custom_css')
<style>
    /* ═══ Sandbox Preview Switcher Banner ═══ */
    .pp-prev-switcher {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
        color: #ffffff;
        padding: 14px 20px;
        border-radius: 14px;
        margin-bottom: 20px;
        box-shadow: 0 8px 24px -10px rgba(15, 23, 42, 0.35);
    }
    .pp-prev-switcher-title {
        font-size: 14px;
        font-weight: 700;
        margin: 0;
        color: #fff;
    }
    .pp-prev-switcher-sub {
        font-size: 12px;
        color: rgba(255, 255, 255, 0.78);
        margin: 2px 0 0;
    }
    .pp-prev-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
    }
    .pp-prev-btn {
        border: 1px solid rgba(255, 255, 255, 0.22);
        background: rgba(255, 255, 255, 0.08);
        color: #e2e8f0;
        font-size: 12.5px;
        font-weight: 600;
        padding: 7px 14px;
        border-radius: 999px;
        cursor: pointer;
        transition: all 0.18s ease;
    }
    .pp-prev-btn:hover {
        background: rgba(255, 255, 255, 0.18);
        color: #fff;
    }
    .pp-prev-btn.active {
        background: #ffffff;
        color: #1e3a8a;
        border-color: #ffffff;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
    }

    .pp-option-section {
        margin-bottom: 34px;
    }
    .pp-option-section.is-hidden {
        display: none;
    }
    .pp-option-label {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 12px;
        font-weight: 700;
        color: #1e40af;
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        padding: 5px 12px;
        border-radius: 999px;
        margin-bottom: 12px;
    }

    /* ═══ Shared Mock KPI Strip (mengikuti tampilan asli) ═══ */
    .pp-mock-kpi-grid {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 12px;
        margin-bottom: 18px;
    }
    @media (max-width: 1199.98px) {
        .pp-mock-kpi-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (max-width: 575.98px) {
        .pp-mock-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    .pp-mock-kpi {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 12px 14px;
        display: flex;
        align-items: center;
        gap: 11px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
    }
    .pp-mock-kpi-ic {
        width: 34px;
        height: 34px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 15px;
        flex-shrink: 0;
    }
    .pp-mock-kpi-lbl {
        font-size: 10px;
        font-weight: 700;
        color: #64748b;
        letter-spacing: 0.4px;
        text-transform: uppercase;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .pp-mock-kpi-val {
        font-size: 17px;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.2;
    }
    .pp-mock-kpi-val small {
        font-size: 11px;
        font-weight: 500;
        color: #94a3b8;
        margin-left: 2px;
    }

    /* ═══ Shared Table Elements (Action Icons, Badges, User Chip) ═══ */
    .pp-code-link {
        font-weight: 700;
        color: #2563eb;
        text-decoration: none;
        font-variant-numeric: tabular-nums;
    }
    .pp-code-link:hover { text-decoration: underline; }

    .pp-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 11px;
        border-radius: 999px;
        font-size: 11.5px;
        font-weight: 600;
        white-space: nowrap;
    }
    .pp-status-pill .dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: currentColor;
    }
    .pp-status-pill--inprod {
        background: #eff6ff;
        color: #1d4ed8;
        border: 1px solid #bfdbfe;
    }

    .pp-wo-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 11.5px;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }
    .pp-wo-pill--partial {
        background: #fffbeb;
        color: #b45309;
        border: 1px solid #fde68a;
    }
    .pp-wo-pill--zero {
        background: #f1f5f9;
        color: #475569;
        border: 1px solid #cbd5e1;
    }

    .pp-source-chip {
        display: inline-flex;
        align-items: center;
        padding: 3px 9px;
        border-radius: 6px;
        font-size: 11px;
        font-weight: 700;
        background: #f1f5f9;
        color: #334155;
        border: 1px solid #e2e8f0;
    }

    .pp-user-chip {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        font-weight: 600;
        color: #1e293b;
        font-size: 12.5px;
    }
    .pp-user-chip-av {
        width: 26px;
        height: 26px;
        border-radius: 8px;
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        color: #2563eb;
        font-size: 11px;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .pp-act-group {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
    }
    .pp-act-btn {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 13.5px;
        text-decoration: none;
        transition: all 0.16s ease;
    }
    .pp-act-btn:hover { transform: translateY(-1px); }
    .pp-act-btn--view {
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        color: #2563eb;
    }
    .pp-act-btn--view:hover {
        background: #dbeafe;
        border-color: #93c5fd;
        color: #1d4ed8;
    }
    .pp-act-btn--print {
        background: #f5f3ff;
        border: 1px solid #ddd6fe;
        color: #7c3aed;
    }
    .pp-act-btn--print:hover {
        background: #ede9fe;
        border-color: #c4b5fd;
        color: #6d28d9;
    }
    .pp-act-btn--delete {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #dc2626;
    }
    .pp-act-btn--delete:hover {
        background: #fee2e2;
        border-color: #fca5a5;
        color: #b91c1c;
    }

    /* Shared mock table pagination footer */
    .pp-tbl-footer {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 20px;
        border-top: 1px solid #e2e8f0;
        background: #ffffff;
        font-size: 12.5px;
        color: #64748b;
    }
    .pp-pg-nav {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .pp-pg-btn {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        background: #fff;
        color: #475569;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 12px;
        font-weight: 600;
    }
    .pp-pg-btn.active {
        background: #2563eb;
        border-color: #2563eb;
        color: #fff;
        box-shadow: 0 2px 8px rgba(37, 99, 235, 0.25);
    }

    /* ═══════════════════════════════════════════════════════
       OPSI 1 — Segmented Pill Tabs + Integrated Card Toolbar
       ═══════════════════════════════════════════════════════ */
    .opt1-tabs {
        display: inline-flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 4px;
        padding: 5px;
        border-radius: 12px;
        background: #e2e8f0;
        background: rgba(226, 232, 240, 0.72);
        margin-bottom: 14px;
    }
    .opt1-tab {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 8px 15px;
        border: 0;
        border-radius: 9px;
        background: transparent;
        color: #475569;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.18s ease;
    }
    .opt1-tab:hover { color: #0f172a; background: rgba(255, 255, 255, 0.55); }
    .opt1-tab.active {
        background: #ffffff;
        color: #1d4ed8;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08);
    }
    .opt1-cnt {
        padding: 1px 7px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        background: #cbd5e1;
        color: #334155;
    }
    .opt1-tab.active .opt1-cnt {
        background: #eff6ff;
        color: #1d4ed8;
        border: 1px solid #bfdbfe;
    }
    .opt1-cnt--warn {
        background: #fef3c7;
        color: #b45309;
    }

    .opt1-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        overflow: hidden;
        box-shadow: 0 4px 18px -8px rgba(15, 23, 42, 0.08);
    }
    .opt1-filter-bar {
        display: grid;
        grid-template-columns: minmax(220px, 1.8fr) minmax(160px, 0.9fr) minmax(210px, 1.1fr) auto;
        gap: 12px;
        align-items: end;
        padding: 16px 20px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
    }
    @media (max-width: 991.98px) {
        .opt1-filter-bar { grid-template-columns: 1fr 1fr; }
    }
    @media (max-width: 575.98px) {
        .opt1-filter-bar { grid-template-columns: 1fr; }
    }
    .opt1-filter-bar label {
        font-size: 11px;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        margin-bottom: 5px;
        display: block;
    }
    .opt1-input-wrap { position: relative; }
    .opt1-input-wrap i {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 14px;
        pointer-events: none;
    }
    .opt1-filter-bar .form-control,
    .opt1-filter-bar .form-select {
        height: 40px;
        border-radius: 9px;
        border: 1px solid #cbd5e1;
        font-size: 13px;
        background-color: #ffffff;
    }
    .opt1-input-wrap .form-control { padding-left: 35px; }
    .opt1-reset-btn {
        height: 40px;
        padding: 0 16px;
        border-radius: 9px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #475569;
        font-size: 13px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        white-space: nowrap;
    }
    .opt1-reset-btn:hover { background: #f1f5f9; color: #0f172a; }

    /* ═══════════════════════════════════════════════════════
       OPSI 2 — Attached Card Tabs (Menyambung ke Card Tabel)
       ═══════════════════════════════════════════════════════ */
    .opt2-shell {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        overflow: hidden;
        box-shadow: 0 4px 18px -8px rgba(15, 23, 42, 0.08);
    }
    .opt2-tabs-header {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        justify-content: space-between;
        gap: 10px;
        padding: 10px 20px 0;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
    }
    .opt2-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 4px;
    }
    .opt2-tab {
        position: relative;
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 10px 16px;
        border: 1px solid transparent;
        border-bottom: 0;
        border-radius: 10px 10px 0 0;
        background: transparent;
        color: #64748b;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
        margin-bottom: -1px;
        transition: all 0.16s ease;
    }
    .opt2-tab:hover { color: #0f172a; background: rgba(255, 255, 255, 0.65); }
    .opt2-tab.active {
        background: #ffffff;
        color: #1d4ed8;
        border-color: #e2e8f0;
        border-top: 2.5px solid #2563eb;
    }
    .opt2-cnt {
        padding: 1px 7px;
        border-radius: 6px;
        font-size: 11px;
        font-weight: 700;
        background: #e2e8f0;
        color: #475569;
    }
    .opt2-tab.active .opt2-cnt {
        background: #dbeafe;
        color: #1d4ed8;
    }
    .opt2-filter-bar {
        display: grid;
        grid-template-columns: minmax(220px, 1.8fr) minmax(160px, 0.9fr) minmax(210px, 1.1fr) auto;
        gap: 12px;
        align-items: end;
        padding: 16px 20px;
        background: #ffffff;
        border-bottom: 1px solid #f1f5f9;
    }
    @media (max-width: 991.98px) {
        .opt2-filter-bar { grid-template-columns: 1fr 1fr; }
    }
    .opt2-filter-bar label {
        font-size: 11px;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        margin-bottom: 5px;
        display: block;
    }
    .opt2-filter-bar .form-control,
    .opt2-filter-bar .form-select {
        height: 39px;
        border-radius: 8px;
        border: 1px solid #cbd5e1;
        font-size: 13px;
    }

    /* ═══════════════════════════════════════════════════════
       OPSI 3 — Modern Clean Folder Tabs + Elevated Table
       ═══════════════════════════════════════════════════════ */
    .opt3-folder-wrap {
        position: relative;
    }
    .opt3-topbar {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        justify-content: space-between;
        gap: 12px;
        padding: 0 4px 0 0;
        background: transparent;
        position: relative;
        z-index: 3;
    }
    .opt3-tabs {
        display: inline-flex;
        flex-wrap: wrap;
        align-items: flex-end;
        gap: 6px;
    }
    .opt3-tab {
        position: relative;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 9px 15px 10px;
        margin-bottom: -1px;
        border: 1px solid #dde5ef;
        border-bottom: 1px solid #d5dee9;
        border-radius: 12px 12px 0 0;
        background: #eef2f7;
        color: #64748b;
        font-size: 12.5px;
        font-weight: 600;
        cursor: pointer;
        transition: background-color 0.18s ease, color 0.18s ease, border-color 0.18s ease, padding 0.18s ease;
    }
    .opt3-tab i {
        width: 22px;
        height: 22px;
        border-radius: 6px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 13px;
        color: #64748b;
        background: transparent;
        transition: all 0.18s ease;
    }
    .opt3-tab:hover:not(.active) {
        background: #f6f8fc;
        color: #1e293b;
        border-color: #cbd5e1;
    }
    .opt3-tab:hover:not(.active) i {
        color: #2563eb;
    }
    .opt3-tab.active {
        z-index: 5;
        padding: 10px 18px 12px;
        background: #ffffff;
        color: #0f172a;
        font-size: 13px;
        font-weight: 700;
        border-color: #d5dee9;
        border-bottom-color: #ffffff;
        box-shadow: 0 -3px 10px -6px rgba(15, 23, 42, 0.1);
    }
    .opt3-tab.active i {
        background: #eff6ff;
        color: #2563eb;
    }
    .opt3-cnt {
        padding: 1px 7px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        background: rgba(255, 255, 255, 0.7);
        color: #64748b;
        border: 1px solid #d5dee9;
        transition: all 0.18s ease;
    }
    .opt3-tab.active .opt3-cnt {
        background: #2563eb;
        color: #ffffff;
        border-color: #2563eb;
    }
    .opt3-live-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 11px;
        margin-bottom: 8px;
        border-radius: 999px;
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        color: #047857;
        font-size: 11.5px;
        font-weight: 700;
    }
    .opt3-live-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #10b981;
        box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.22);
    }
    .opt3-card {
        position: relative;
        z-index: 2;
        background: #ffffff;
        border: 1px solid #d5dee9;
        border-radius: 0 14px 14px 14px;
        overflow: visible;
        box-shadow: 0 10px 28px -18px rgba(15, 23, 42, 0.16), 0 1px 3px rgba(15, 23, 42, 0.04);
        transition: border-top-left-radius 0.18s ease;
    }
    .opt3-card.is-nonfirst-tab {
        border-top-left-radius: 14px;
    }
    .opt3-card .pp-prev-table thead th {
        background: #f1f5fe !important;
        color: #1e3a8a !important;
        border-top: 1px solid #e2e8f0 !important;
        border-bottom: 1px solid #cbd5e1 !important;
        letter-spacing: 0.45px !important;
    }
    .opt3-card .pp-prev-table tbody tr:hover {
        background-color: #f8fbff !important;
    }
    .opt3-card .pp-tbl-footer {
        border-radius: 0 0 13px 13px;
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
    }

    /* Filter Bar — putih menyambung langsung dari tab folder aktif */
    .opt3-inline-filters {
        padding: 16px 20px;
        background: #ffffff;
        border-radius: 13px 13px 0 0;
    }
    .opt3-command-bar {
        display: flex;
        align-items: center;
        gap: 10px;
        width: 100%;
    }
    .opt3-cmd-seg {
        position: relative;
        display: flex;
        align-items: center;
        min-height: 42px;
    }
    .opt3-cmd-seg--search {
        flex: 1 1 auto;
        min-width: 220px;
    }
    .opt3-cmd-seg--status {
        flex: 0 0 195px;
    }
    .opt3-cmd-seg--date {
        flex: 0 0 248px;
    }
    .opt3-cmd-seg--reset {
        flex: 0 0 auto;
    }
    .opt3-cmd-ic {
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
    .opt3-cmd-seg:focus-within .opt3-cmd-ic {
        color: #2563eb;
    }
    .opt3-cmd-input,
    .opt3-cmd-select,
    .opt3-cmd-date-input {
        width: 100%;
        height: 42px;
        border: 1px solid #cbd5e1 !important;
        border-radius: 10px !important;
        background-color: #ffffff !important;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04) !important;
        color: #0f172a;
        font-size: 13px;
        font-weight: 500;
        outline: none !important;
        transition: border-color 0.16s ease, box-shadow 0.16s ease;
    }
    .opt3-cmd-input:hover,
    .opt3-cmd-select:hover,
    .opt3-cmd-date-input:hover {
        border-color: #94a3b8 !important;
    }
    .opt3-cmd-input:focus,
    .opt3-cmd-select:focus,
    .opt3-cmd-date-input:focus {
        border-color: #2563eb !important;
        box-shadow: 0 0 0 3.5px rgba(37, 99, 235, 0.12) !important;
    }
    .opt3-cmd-input {
        padding: 0 14px 0 38px !important;
    }
    .opt3-cmd-input::placeholder {
        color: #94a3b8;
        font-weight: 400;
    }
    .opt3-cmd-select {
        padding: 0 34px 0 36px !important;
        font-weight: 600;
        color: #1e293b;
        cursor: pointer;
    }
    /* Custom Modern Status Dropdown (pengganti popup <select> bawaan OS) */
    .opt3-dd {
        position: relative;
        width: 100%;
    }
    .opt3-dd-trigger {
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
    .opt3-dd-trigger:hover {
        border-color: #94a3b8;
        background: #fcfdff;
    }
    .opt3-dd.is-open .opt3-dd-trigger {
        border-color: #2563eb;
        box-shadow: 0 0 0 3.5px rgba(37, 99, 235, 0.12);
    }
    .opt3-dd-left {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        min-width: 0;
        overflow: hidden;
    }
    .opt3-dd-left i {
        color: #64748b;
        font-size: 13.5px;
        flex-shrink: 0;
    }
    .opt3-dd.is-open .opt3-dd-left i {
        color: #2563eb;
    }
    .opt3-dd-label {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .opt3-dd-chev {
        color: #64748b;
        font-size: 14px;
        flex-shrink: 0;
        transition: transform 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .opt3-dd.is-open .opt3-dd-chev {
        transform: rotate(180deg);
        color: #2563eb;
    }
    .opt3-dd-menu {
        display: none;
        position: absolute;
        left: 0;
        right: 0;
        top: calc(100% + 6px);
        min-width: 210px;
        padding: 6px;
        border-radius: 12px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        box-shadow: 0 14px 32px -6px rgba(15, 23, 42, 0.16), 0 4px 10px -2px rgba(15, 23, 42, 0.06);
        z-index: 60;
        transform-origin: top center;
        animation: opt3DdPop 0.16s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .opt3-dd.is-open .opt3-dd-menu {
        display: block;
    }
    @keyframes opt3DdPop {
        from { opacity: 0; transform: translateY(-4px) scale(0.98); }
        to   { opacity: 1; transform: translateY(0) scale(1); }
    }
    .opt3-dd-item {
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
    .opt3-dd-item:hover {
        background: #f8fafc;
        color: #0f172a;
    }
    .opt3-dd-item.is-selected {
        background: #eff6ff;
        color: #1d4ed8;
    }
    .opt3-dd-item-left {
        display: inline-flex;
        align-items: center;
        gap: 9px;
    }
    .opt3-dd-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        flex-shrink: 0;
    }
    .opt3-dd-check {
        font-size: 13px;
        color: #2563eb;
        opacity: 0;
    }
    .opt3-dd-item.is-selected .opt3-dd-check {
        opacity: 1;
    }

    .opt3-date-badge {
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
    .opt3-cmd-date-input {
        padding: 0 14px 0 42px !important;
        color: #1e293b;
        font-size: 12.5px;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        cursor: pointer;
    }
    .opt3-reset-btn {
        height: 42px;
        padding: 0 16px;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        background: #ffffff;
        color: #475569;
        font-size: 13px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        cursor: pointer;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        transition: all 0.16s ease;
        white-space: nowrap;
    }
    .opt3-reset-btn:hover {
        background: #f1f5f9;
        border-color: #94a3b8;
        color: #0f172a;
    }
    .opt3-reset-btn i {
        font-size: 13px;
        transition: transform 0.25s ease;
    }
    .opt3-reset-btn:hover i {
        transform: rotate(-45deg);
    }

    @media (max-width: 991.98px) {
        .opt3-command-bar {
            flex-wrap: wrap;
        }
        .opt3-cmd-seg--search {
            flex: 1 1 100%;
        }
        .opt3-cmd-seg--status,
        .opt3-cmd-seg--date {
            flex: 1 1 180px;
        }
        .opt3-cmd-seg--reset {
            flex: 0 0 auto;
        }
    }
    @media (max-width: 575.98px) {
        .opt3-cmd-seg--status,
        .opt3-cmd-seg--date,
        .opt3-cmd-seg--reset {
            flex: 1 1 100%;
        }
        .opt3-reset-btn {
            width: 100%;
            justify-content: center;
        }
    }

    .opt3-wo-meter {
        display: inline-flex;
        flex-direction: column;
        align-items: center;
        gap: 4px;
        min-width: 76px;
    }
    .opt3-wo-meter-txt {
        font-size: 11.5px;
        font-weight: 700;
        color: #334155;
        font-variant-numeric: tabular-nums;
    }
    .opt3-wo-bar {
        width: 68px;
        height: 6px;
        border-radius: 999px;
        background: #e2e8f0;
        overflow: hidden;
    }
    .opt3-wo-bar span {
        display: block;
        height: 100%;
        border-radius: 999px;
        background: linear-gradient(90deg, #3b82f6, #1d4ed8);
    }
    .opt3-code-badge {
        display: inline-flex;
        align-items: center;
        padding: 4px 10px;
        border-radius: 8px;
        background: #eff6ff;
        border: 1px solid #dbeafe;
        color: #1d4ed8;
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        font-size: 12px;
        font-weight: 700;
        text-decoration: none;
        transition: all 0.15s ease;
    }
    .opt3-code-badge:hover {
        background: #dbeafe;
        border-color: #93c5fd;
        color: #1e40af;
    }

    /* Polish table padding inside preview cards */
    .pp-prev-table thead th {
        padding: 12px 16px !important;
        font-size: 11px !important;
        white-space: nowrap;
    }
    .pp-prev-table tbody td {
        padding: 13px 16px !important;
        font-size: 13px !important;
        vertical-align: middle;
    }
</style>
@endsection

@section('content')
@php
    $sampleRows = [
        ['date' => '07 Dec 2026', 'code' => 'PP-261006-001', 'item' => '4 Item', 'qty' => '1 Jerigen<br>3 DOS', 'status' => 'In Production', 'wo' => '1/3 WO', 'wo_pct' => 33, 'source' => 'IPM', 'by' => 'Okejob 1', 'init' => 'O1'],
        ['date' => '05 Dec 2026', 'code' => 'PP-261006-003', 'item' => '4 Item', 'qty' => '4 DOS', 'status' => 'In Production', 'wo' => '2/3 WO', 'wo_pct' => 67, 'source' => 'IPM', 'by' => 'Okejob 1', 'init' => 'O1'],
        ['date' => '03 Dec 2026', 'code' => 'PP-281027-002', 'item' => '2 Item', 'qty' => '2 DOS', 'status' => 'In Production', 'wo' => '0/2 WO', 'wo_pct' => 0,  'source' => 'IPM', 'by' => 'Okejob 1', 'init' => 'O1'],
        ['date' => '03 Dec 2026', 'code' => 'PP-281020-001', 'item' => '3 Item', 'qty' => '4 DOS', 'status' => 'In Production', 'wo' => '0/2 WO', 'wo_pct' => 0,  'source' => 'IPM', 'by' => 'Okejob 1', 'init' => 'O1'],
    ];
@endphp

<div class="page-wrapper">
    <div class="content container-fluid">
        {{-- Header mirip halaman Production Planning asli --}}
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <h4 class="mb-0 fw-bold text-dark">Production Planning <span class="badge bg-primary-light text-primary ms-2" style="font-size:11px;">UI Preview Sandbox</span></h4>
            <a href="{{ route('productionPlanning') }}" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1" style="border-radius:8px;height:36px;padding:0 14px;">
                <i class="fe fe-arrow-left"></i> Kembali ke Production Planning Asli
            </a>
        </div>

        {{-- Mode Switcher --}}
        <div class="pp-prev-switcher">
            <div>
                <div class="pp-prev-switcher-title">Pilih Gaya Tab & DataTable Production Planning</div>
                <div class="pp-prev-switcher-sub">Halaman sandbox terpisah — klik tab di dalam tiap opsi untuk merasakan interaksi & tampilannya.</div>
            </div>
            <div class="pp-prev-pills" id="pp-prev-mode-pills">
                <button type="button" class="pp-prev-btn active" data-show="all">Lihat Semua (3 Opsi)</button>
                <button type="button" class="pp-prev-btn" data-show="opt1">Opsi 1: Segmented Pill</button>
                <button type="button" class="pp-prev-btn" data-show="opt2">Opsi 2: Attached Card Tabs</button>
                <button type="button" class="pp-prev-btn" data-show="opt3">Opsi 3: Elevated Modern</button>
            </div>
        </div>

        {{-- Mock KPI strip biar kerasa konteks visual aslinya --}}
        <div class="pp-mock-kpi-grid">
            <div class="pp-mock-kpi"><span class="pp-mock-kpi-ic" style="background:#f5f3ff;color:#7c3aed;"><i class="fe fe-calendar"></i></span><div><div class="pp-mock-kpi-lbl">Rekomendasi</div><div class="pp-mock-kpi-val">4<small>Order</small></div></div></div>
            <div class="pp-mock-kpi"><span class="pp-mock-kpi-ic" style="background:#fffbeb;color:#d97706;"><i class="fe fe-edit-3"></i></span><div><div class="pp-mock-kpi-lbl">Draft</div><div class="pp-mock-kpi-val">0<small>Order</small></div></div></div>
            <div class="pp-mock-kpi"><span class="pp-mock-kpi-ic" style="background:#eef2ff;color:#4338ca;"><i class="fe fe-clipboard"></i></span><div><div class="pp-mock-kpi-lbl">Released</div><div class="pp-mock-kpi-val">0<small>Order</small></div></div></div>
            <div class="pp-mock-kpi"><span class="pp-mock-kpi-ic" style="background:#f3e8ff;color:#9333ea;"><i class="fe fe-truck"></i></span><div><div class="pp-mock-kpi-lbl">Work Order</div><div class="pp-mock-kpi-val">5<small>Order</small></div></div></div>
            <div class="pp-mock-kpi"><span class="pp-mock-kpi-ic" style="background:#ecfeff;color:#0891b2;"><i class="fe fe-activity"></i></span><div><div class="pp-mock-kpi-lbl">In Production</div><div class="pp-mock-kpi-val">4<small>Order</small></div></div></div>
            <div class="pp-mock-kpi"><span class="pp-mock-kpi-ic" style="background:#ecfdf5;color:#059669;"><i class="fe fe-check-circle"></i></span><div><div class="pp-mock-kpi-lbl">Completed</div><div class="pp-mock-kpi-val">0<small>Order</small></div></div></div>
        </div>

        {{-- ═══════════════════════════════════════════════════
             OPSI 1 — SEGMENTED PILL + INTEGRATED TOOLBAR
             ═══════════════════════════════════════════════════ --}}
        <div class="pp-option-section" data-opt="opt1">
            <div class="pp-option-label"><i class="fe fe-star"></i> Opsi 1 (Recommended) — Segmented Pill Tabs + Integrated Card Toolbar</div>
            <div>
                <div class="opt1-tabs js-demo-tabs">
                    <button type="button" class="opt1-tab active"><i class="fe fe-list"></i> Daftar Planning <span class="opt1-cnt">4</span></button>
                    <button type="button" class="opt1-tab"><i class="fe fe-briefcase"></i> Job Order <span class="opt1-cnt">5</span></button>
                    <button type="button" class="opt1-tab"><i class="fe fe-package"></i> ACC Bahan <span class="opt1-cnt opt1-cnt--warn">2</span></button>
                    <button type="button" class="opt1-tab"><i class="fe fe-clock"></i> Histori Produksi</button>
                </div>
            </div>
            <div class="opt1-card">
                <div class="opt1-filter-bar">
                    <div>
                        <label>Cari</label>
                        <div class="opt1-input-wrap">
                            <i class="fe fe-search"></i>
                            <input type="text" class="form-control" placeholder="Kode / produk / SKU...">
                        </div>
                    </div>
                    <div>
                        <label>Status</label>
                        <select class="form-select"><option>Semua Status</option><option>In Production</option><option>Draft</option></select>
                    </div>
                    <div>
                        <label>Tanggal</label>
                        <div class="opt1-input-wrap">
                            <i class="fe fe-calendar"></i>
                            <input type="text" class="form-control" value="01-12-2026 — 17-12-2026" readonly>
                        </div>
                    </div>
                    <div>
                        <button type="button" class="opt1-reset-btn"><i class="fe fe-rotate-ccw"></i> Reset</button>
                    </div>
                </div>
                <div class="table-responsive border-0 rounded-0">
                    <table class="table table-hover pp-prev-table mb-0">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Kode Produksi</th>
                                <th>Item</th>
                                <th class="text-center">Rekomendasi Qty</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">WO</th>
                                <th class="text-center">Sumber</th>
                                <th>Dibuat Oleh</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sampleRows as $r)
                                <tr>
                                    <td class="fw-semibold text-dark text-nowrap">{{ $r['date'] }}</td>
                                    <td><a href="javascript:void(0)" class="pp-code-link">{{ $r['code'] }}</a></td>
                                    <td>{{ $r['item'] }}</td>
                                    <td class="text-center fw-semibold text-dark">{!! $r['qty'] !!}</td>
                                    <td class="text-center"><span class="pp-status-pill pp-status-pill--inprod"><span class="dot"></span>{{ $r['status'] }}</span></td>
                                    <td class="text-center"><span class="pp-wo-pill {{ $r['wo_pct'] > 0 ? 'pp-wo-pill--partial' : 'pp-wo-pill--zero' }}">{{ $r['wo'] }}</span></td>
                                    <td class="text-center"><span class="pp-source-chip">{{ $r['source'] }}</span></td>
                                    <td><span class="pp-user-chip"><span class="pp-user-chip-av">{{ $r['init'] }}</span>{{ $r['by'] }}</span></td>
                                    <td class="text-center">
                                        <div class="pp-act-group">
                                            <a href="javascript:void(0)" class="pp-act-btn pp-act-btn--view" title="Lihat"><i class="fe fe-eye"></i></a>
                                            <a href="javascript:void(0)" class="pp-act-btn pp-act-btn--print" title="Cetak SPK"><i class="fe fe-printer"></i></a>
                                            <a href="javascript:void(0)" class="pp-act-btn pp-act-btn--delete" title="Hapus"><i class="fe fe-trash-2"></i></a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="pp-tbl-footer">
                    <div>Menampilkan <strong>1 - 4</strong> dari <strong>4</strong> data</div>
                    <div class="pp-pg-nav">
                        <span class="pp-pg-btn"><i class="fe fe-chevron-left"></i></span>
                        <span class="pp-pg-btn active">1</span>
                        <span class="pp-pg-btn"><i class="fe fe-chevron-right"></i></span>
                    </div>
                </div>
            </div>
        </div>

        {{-- ═══════════════════════════════════════════════════
             OPSI 2 — ATTACHED FOLDER TABS (SATU KESATUAN CARD)
             ═══════════════════════════════════════════════════ --}}
        <div class="pp-option-section" data-opt="opt2">
            <div class="pp-option-label"><i class="fe fe-layers"></i> Opsi 2 — Attached Card Tabs (Tab Menyatu Langsung di Atas Card Tabel)</div>
            <div class="opt2-shell">
                <div class="opt2-tabs-header">
                    <div class="opt2-tabs js-demo-tabs">
                        <button type="button" class="opt2-tab active"><i class="fe fe-list"></i> Daftar Planning <span class="opt2-cnt">4</span></button>
                        <button type="button" class="opt2-tab"><i class="fe fe-briefcase"></i> Job Order <span class="opt2-cnt">5</span></button>
                        <button type="button" class="opt2-tab"><i class="fe fe-package"></i> ACC Bahan <span class="opt2-cnt" style="background:#fef3c7;color:#b45309;">2</span></button>
                        <button type="button" class="opt2-tab"><i class="fe fe-clock"></i> Histori Produksi</button>
                    </div>
                    <span class="text-muted pb-2" style="font-size:11.5px;"><i class="fe fe-radio text-success me-1"></i>Realtime aktif</span>
                </div>
                <div class="opt2-filter-bar">
                    <div>
                        <label>Cari</label>
                        <div class="opt1-input-wrap">
                            <i class="fe fe-search"></i>
                            <input type="text" class="form-control" placeholder="Kode / produk / SKU...">
                        </div>
                    </div>
                    <div>
                        <label>Status</label>
                        <select class="form-select"><option>Semua Status</option><option>In Production</option></select>
                    </div>
                    <div>
                        <label>Tanggal</label>
                        <div class="opt1-input-wrap">
                            <i class="fe fe-calendar"></i>
                            <input type="text" class="form-control" value="01-12-2026 — 17-12-2026" readonly>
                        </div>
                    </div>
                    <div>
                        <button type="button" class="opt1-reset-btn"><i class="fe fe-rotate-ccw"></i> Reset</button>
                    </div>
                </div>
                <div class="table-responsive border-0 rounded-0">
                    <table class="table table-hover pp-prev-table mb-0">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Kode Produksi</th>
                                <th>Item</th>
                                <th class="text-center">Rekomendasi Qty</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">WO</th>
                                <th class="text-center">Sumber</th>
                                <th>Dibuat Oleh</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sampleRows as $r)
                                <tr>
                                    <td class="fw-semibold text-dark text-nowrap">{{ $r['date'] }}</td>
                                    <td><a href="javascript:void(0)" class="pp-code-link">{{ $r['code'] }}</a></td>
                                    <td>{{ $r['item'] }}</td>
                                    <td class="text-center fw-semibold text-dark">{!! $r['qty'] !!}</td>
                                    <td class="text-center"><span class="pp-status-pill pp-status-pill--inprod"><span class="dot"></span>{{ $r['status'] }}</span></td>
                                    <td class="text-center"><span class="pp-wo-pill {{ $r['wo_pct'] > 0 ? 'pp-wo-pill--partial' : 'pp-wo-pill--zero' }}">{{ $r['wo'] }}</span></td>
                                    <td class="text-center"><span class="pp-source-chip">{{ $r['source'] }}</span></td>
                                    <td><span class="pp-user-chip"><span class="pp-user-chip-av">{{ $r['init'] }}</span>{{ $r['by'] }}</span></td>
                                    <td class="text-center">
                                        <div class="pp-act-group">
                                            <a href="javascript:void(0)" class="pp-act-btn pp-act-btn--view" title="Lihat"><i class="fe fe-eye"></i></a>
                                            <a href="javascript:void(0)" class="pp-act-btn pp-act-btn--print" title="Cetak SPK"><i class="fe fe-printer"></i></a>
                                            <a href="javascript:void(0)" class="pp-act-btn pp-act-btn--delete" title="Hapus"><i class="fe fe-trash-2"></i></a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="pp-tbl-footer">
                    <div>Menampilkan <strong>1 - 4</strong> dari <strong>4</strong> data</div>
                    <div class="pp-pg-nav">
                        <span class="pp-pg-btn"><i class="fe fe-chevron-left"></i></span>
                        <span class="pp-pg-btn active">1</span>
                        <span class="pp-pg-btn"><i class="fe fe-chevron-right"></i></span>
                    </div>
                </div>
            </div>
        </div>

        {{-- ═══════════════════════════════════════════════════
             OPSI 3 — ELEVATED MODERN + NAVY ACTIVE PILLS + WO BAR
             ═══════════════════════════════════════════════════ --}}
        <div class="pp-option-section" data-opt="opt3">
            <div class="pp-option-label"><i class="fe fe-folder"></i> Opsi 3 — Archive / Folder Tabs + Modern Table</div>
            <div class="opt3-folder-wrap">
                <div class="opt3-topbar">
                    <div class="opt3-tabs js-demo-tabs">
                        <button type="button" class="opt3-tab active"><i class="fe fe-list"></i> Daftar Planning <span class="opt3-cnt">4</span></button>
                        <button type="button" class="opt3-tab"><i class="fe fe-briefcase"></i> Job Order <span class="opt3-cnt">5</span></button>
                        <button type="button" class="opt3-tab"><i class="fe fe-package"></i> ACC Bahan <span class="opt3-cnt">2</span></button>
                        <button type="button" class="opt3-tab"><i class="fe fe-clock"></i> Histori Produksi</button>
                    </div>
                    <span class="opt3-live-pill"><span class="opt3-live-dot"></span>Realtime</span>
                </div>
                <div class="opt3-card">
                <div class="opt3-inline-filters">
                    <div class="opt3-command-bar">
                        <div class="opt3-cmd-seg opt3-cmd-seg--search">
                            <i class="fe fe-search opt3-cmd-ic"></i>
                            <input type="text" class="opt3-cmd-input" placeholder="Cari kode produksi, produk, atau SKU...">
                        </div>
                        <div class="opt3-cmd-seg opt3-cmd-seg--status">
                            <div class="opt3-dd" id="opt3-status-dd">
                                <button type="button" class="opt3-dd-trigger" aria-haspopup="listbox" aria-expanded="false">
                                    <span class="opt3-dd-left">
                                        <i class="fe fe-sliders"></i>
                                        <span class="opt3-dd-dot" id="opt3-dd-active-dot" style="background:#64748b;"></span>
                                        <span class="opt3-dd-label" id="opt3-dd-active-label">Semua Status</span>
                                    </span>
                                    <i class="fe fe-chevron-down opt3-dd-chev"></i>
                                </button>
                                <div class="opt3-dd-menu" role="listbox">
                                    <button type="button" class="opt3-dd-item is-selected" data-val="" data-dot="#64748b">
                                        <span class="opt3-dd-item-left"><span class="opt3-dd-dot" style="background:#64748b;"></span>Semua Status</span>
                                        <i class="fe fe-check opt3-dd-check"></i>
                                    </button>
                                    <button type="button" class="opt3-dd-item" data-val="draft" data-dot="#f59e0b">
                                        <span class="opt3-dd-item-left"><span class="opt3-dd-dot" style="background:#f59e0b;"></span>Draft</span>
                                        <i class="fe fe-check opt3-dd-check"></i>
                                    </button>
                                    <button type="button" class="opt3-dd-item" data-val="released" data-dot="#4f46e5">
                                        <span class="opt3-dd-item-left"><span class="opt3-dd-dot" style="background:#4f46e5;"></span>Released</span>
                                        <i class="fe fe-check opt3-dd-check"></i>
                                    </button>
                                    <button type="button" class="opt3-dd-item" data-val="in_production" data-dot="#2563eb">
                                        <span class="opt3-dd-item-left"><span class="opt3-dd-dot" style="background:#2563eb;"></span>In Production</span>
                                        <i class="fe fe-check opt3-dd-check"></i>
                                    </button>
                                    <button type="button" class="opt3-dd-item" data-val="completed" data-dot="#10b981">
                                        <span class="opt3-dd-item-left"><span class="opt3-dd-dot" style="background:#10b981;"></span>Completed</span>
                                        <i class="fe fe-check opt3-dd-check"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="opt3-cmd-seg opt3-cmd-seg--date">
                            <span class="opt3-date-badge"><i class="fe fe-calendar"></i></span>
                            <input type="text" class="opt3-cmd-date-input" value="01-12-2026 — 17-12-2026" readonly>
                        </div>
                        <div class="opt3-cmd-seg opt3-cmd-seg--reset">
                            <button type="button" class="opt3-reset-btn">
                                <i class="fe fe-rotate-ccw"></i> Reset
                            </button>
                        </div>
                    </div>
                </div>
                <div class="table-responsive border-0 rounded-0">
                    <table class="table table-hover pp-prev-table mb-0">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Kode Produksi</th>
                                <th>Item</th>
                                <th class="text-center">Rekomendasi Qty</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Progres WO</th>
                                <th class="text-center">Sumber</th>
                                <th>Dibuat Oleh</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sampleRows as $r)
                                <tr>
                                    <td class="fw-semibold text-dark text-nowrap">{{ $r['date'] }}</td>
                                    <td><a href="javascript:void(0)" class="opt3-code-badge">{{ $r['code'] }}</a></td>
                                    <td>{{ $r['item'] }}</td>
                                    <td class="text-center fw-semibold text-dark">{!! $r['qty'] !!}</td>
                                    <td class="text-center"><span class="pp-status-pill pp-status-pill--inprod"><span class="dot"></span>{{ $r['status'] }}</span></td>
                                    <td class="text-center">
                                        <div class="opt3-wo-meter">
                                            <span class="opt3-wo-meter-txt">{{ $r['wo'] }}</span>
                                            <span class="opt3-wo-bar"><span style="width:{{ $r['wo_pct'] }}%"></span></span>
                                        </div>
                                    </td>
                                    <td class="text-center"><span class="pp-source-chip">{{ $r['source'] }}</span></td>
                                    <td><span class="pp-user-chip"><span class="pp-user-chip-av">{{ $r['init'] }}</span>{{ $r['by'] }}</span></td>
                                    <td class="text-center">
                                        <div class="pp-act-group">
                                            <a href="javascript:void(0)" class="pp-act-btn pp-act-btn--view" title="Lihat"><i class="fe fe-eye"></i></a>
                                            <a href="javascript:void(0)" class="pp-act-btn pp-act-btn--print" title="Cetak SPK"><i class="fe fe-printer"></i></a>
                                            <a href="javascript:void(0)" class="pp-act-btn pp-act-btn--delete" title="Hapus"><i class="fe fe-trash-2"></i></a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="pp-tbl-footer">
                    <div>Menampilkan <strong>1 - 4</strong> dari <strong>4</strong> data</div>
                    <div class="pp-pg-nav">
                        <span class="pp-pg-btn"><i class="fe fe-chevron-left"></i></span>
                        <span class="pp-pg-btn active">1</span>
                        <span class="pp-pg-btn"><i class="fe fe-chevron-right"></i></span>
                    </div>
                </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('custom_js')
<script>
    // Interaksi ringan khusus sandbox (ganti tampilan opsi & klik tab demo)
    $('#pp-prev-mode-pills').on('click', '.pp-prev-btn', function () {
        var target = $(this).data('show');
        $('#pp-prev-mode-pills .pp-prev-btn').removeClass('active');
        $(this).addClass('active');
        if (target === 'all') {
            $('.pp-option-section').removeClass('is-hidden');
        } else {
            $('.pp-option-section').addClass('is-hidden');
            $('.pp-option-section[data-opt="' + target + '"]').removeClass('is-hidden');
        }
    });

    $('.js-demo-tabs').on('click', 'button', function () {
        var $tabs = $(this).closest('.js-demo-tabs');
        $tabs.find('button').removeClass('active');
        $(this).addClass('active');
        // Untuk Opsi 3 folder tabs: sudut kiri-atas card ikut rounded kalau tab selain pertama aktif
        var $card = $tabs.closest('.opt3-folder-wrap').find('.opt3-card');
        if ($card.length) {
            $card.toggleClass('is-nonfirst-tab', $(this).index() > 0);
        }
    });

    // Interaksi custom status dropdown Opsi 3
    $('#opt3-status-dd').on('click', '.opt3-dd-trigger', function (e) {
        e.stopPropagation();
        var $dd = $('#opt3-status-dd');
        var opening = !$dd.hasClass('is-open');
        $dd.toggleClass('is-open', opening);
        $(this).attr('aria-expanded', opening ? 'true' : 'false');
    });

    $('#opt3-status-dd').on('click', '.opt3-dd-item', function (e) {
        e.stopPropagation();
        var $item = $(this);
        var label = $item.find('.opt3-dd-item-left').text().trim();
        var dot = $item.data('dot') || '#64748b';
        $('#opt3-status-dd .opt3-dd-item').removeClass('is-selected');
        $item.addClass('is-selected');
        $('#opt3-dd-active-label').text(label);
        $('#opt3-dd-active-dot').css('background', dot);
        $('#opt3-status-dd').removeClass('is-open').find('.opt3-dd-trigger').attr('aria-expanded', 'false');
    });

    $(document).on('click', function () {
        $('#opt3-status-dd').removeClass('is-open').find('.opt3-dd-trigger').attr('aria-expanded', 'false');
    });
</script>
@endsection
