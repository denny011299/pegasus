<?php $page = 'manual-sync-product'; ?>
@extends('layout.mainlayout')

@section('custom_css')
    <style>
        /* ═══ Manual Sync Produk — Clean Enterprise UX ═══ */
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

        /* 6-Column Equal-Width KPI Strip */
        #dms-snapshot {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 12px;
            margin: 0 0 16px !important;
        }
        @media (max-width: 1280px) {
            #dms-snapshot { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        }
        @media (max-width: 640px) {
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
            padding: 13px 14px;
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
        .dms-kpi--blue    { --kpi-accent: #2563eb; --kpi-bg: #eff6ff; --kpi-ink: #2563eb; }
        .dms-kpi--amber   { --kpi-accent: #f59e0b; --kpi-bg: #fffbeb; --kpi-ink: #d97706; }
        .dms-kpi--green   { --kpi-accent: #10b981; --kpi-bg: #ecfdf5; --kpi-ink: #059669; }
        .dms-kpi--emerald { --kpi-accent: #059669; --kpi-bg: #d1fae5; --kpi-ink: #047857; }
        .dms-kpi--orange  { --kpi-accent: #f97316; --kpi-bg: #fff7ed; --kpi-ink: #ea580c; }
        .dms-kpi--indigo  { --kpi-accent: #6366f1; --kpi-bg: #eef2ff; --kpi-ink: #4f46e5; }
        .dms-kpi-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            margin-bottom: 8px;
        }
        .dms-kpi-lbl {
            font-size: 11.5px;
            font-weight: 600;
            color: #64748b;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .dms-kpi-ic {
            width: 28px;
            height: 28px;
            border-radius: 7px;
            background: var(--kpi-bg);
            color: var(--kpi-ink);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 13.5px;
            flex-shrink: 0;
        }
        .dms-kpi-val {
            font-size: 22px;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.1;
            font-variant-numeric: tabular-nums;
        }

        /* 3-Stage Stepper Bar */
        .dms-stepper {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 16px;
        }
        @media (max-width: 768px) {
            .dms-stepper { grid-template-columns: 1fr; }
        }
        .dms-step-pill {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 11px 14px;
            border-radius: 11px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            color: #334155;
            transition: all 0.15s ease;
        }
        .dms-step-pill-left {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }
        .dms-step-badge {
            width: 26px;
            height: 26px;
            border-radius: 8px;
            background: #f1f5f9;
            color: #64748b;
            font-size: 12px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .dms-step-meta {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }
        .dms-step-name {
            font-size: 13px;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.25;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .dms-step-state {
            font-size: 11px;
            font-weight: 600;
            color: #94a3b8;
            line-height: 1.25;
            margin-top: 1px;
        }
        .dms-jump-count {
            font-size: 11.5px;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 999px;
            background: #f1f5f9;
            color: #475569;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            flex-shrink: 0;
        }
        /* Active stage */
        .dms-step-pill.is-active {
            border-color: #2563eb;
            background: #f8fbff;
            box-shadow: 0 2px 10px -4px rgba(37, 99, 235, 0.25);
        }
        .dms-step-pill.is-active .dms-step-badge {
            background: #2563eb;
            color: #ffffff;
        }
        .dms-step-pill.is-active .dms-step-state { color: #2563eb; }
        .dms-step-pill.is-active .dms-jump-count {
            background: #dbeafe;
            color: #1d4ed8;
        }
        /* Completed stage */
        .dms-step-pill.is-done {
            border-color: #bbf7d0;
            background: #f0fdf4;
        }
        .dms-step-pill.is-done .dms-step-badge {
            background: #10b981;
            color: #ffffff;
        }
        .dms-step-pill.is-done .dms-step-state { color: #059669; }
        .dms-step-pill.is-done .dms-jump-count {
            background: #dcfce7;
            color: #047857;
        }
        /* Waiting stage */
        .dms-step-pill.is-wait {
            background: #f8fafc;
            border-color: #e2e8f0;
            opacity: 0.72;
        }
        .dms-step-pill.is-wait .dms-step-name { color: #64748b; }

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
            padding: 15px 20px;
            border-bottom: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        .dms-card-title {
            font-size: 15px;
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
            flex-shrink: 0;
        }
        .dms-step-num--muted { background: #f1f5f9; color: #64748b; }
        .dms-note { font-size: 12.5px; color: #64748b; line-height: 1.4; margin-top: 2px; }

        /* Section Toolbar */
        .dms-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            padding: 10px 20px;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
        }
        .dms-toolbar-group {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }
        .dms-search-wrap {
            position: relative;
            width: 235px;
            max-width: 100%;
            flex: 0 0 auto;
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
            height: 34px;
            padding: 0 12px 0 32px;
            font-size: 12.5px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            width: 100%;
        }
        .dms-search-wrap input:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .dms-filter-select {
            height: 34px;
            padding: 0 30px 0 11px;
            font-size: 12.5px;
            font-weight: 600;
            color: #334155;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            background-color: #ffffff;
            width: auto !important;
            min-width: 138px;
            flex: 0 0 auto;
        }
        .dms-count-chip {
            height: 34px;
            display: inline-flex;
            align-items: center;
            font-size: 12px;
            font-weight: 600;
            color: #475569;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            padding: 0 11px;
            border-radius: 8px;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            flex: 0 0 auto;
        }

        /* Clean Custom Buttons */
        .dms-btn {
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
            background: #f1f5f9;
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
        .dms-btn-sm { height: 30px; padding: 0 10px; font-size: 12px; }

        /* Clean Tables */
        .dms-table-scroll {
            max-height: 460px;
            overflow: auto;
        }
        .dms-map-table {
            max-height: min(65vh, 660px);
            overflow: auto;
        }
        .dms-table {
            font-size: 13px;
            margin: 0;
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        .dms-table thead th {
            position: sticky;
            top: 0;
            z-index: 5;
            background: #f1f5f9 !important;
            color: #475569 !important;
            font-size: 11px !important;
            font-weight: 700 !important;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 10px 14px !important;
            border-top: 1px solid #e2e8f0 !important;
            border-bottom: 1px solid #e2e8f0 !important;
            white-space: nowrap;
        }
        .dms-table tbody td {
            padding: 9px 14px !important;
            vertical-align: middle !important;
            border-bottom: 1px solid #f1f5f9 !important;
            color: #334155;
            white-space: normal;
        }
        .dms-table tbody tr:nth-child(even) td { background: #fcfdff; }
        .dms-table tbody tr:last-child td { border-bottom: 0 !important; }
        .dms-table tbody tr:hover td { background: #f1f7ff !important; }
        .dms-table tbody tr.dms-map-filled td { background: #eff6ff !important; }
        .dms-table tbody tr.dms-row-error td { background: #fef2f2 !important; }
        .dms-table tbody tr.dms-row-error:hover td { background: #fee2e2 !important; }
        .dms-table tbody tr.dms-row-error td:first-child { box-shadow: inset 3px 0 0 #dc2626; }
        .dms-error-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 18px;
            height: 18px;
            margin-left: 6px;
            border-radius: 50%;
            background: #dc2626;
            color: #fff;
            font-size: 12px;
            font-weight: 800;
            line-height: 1;
            vertical-align: middle;
        }
        .dms-table select { min-width: 0; width: 100%; }
        .dms-table-scroll .select2-container,
        .dms-map-table .select2-container { z-index: 1 !important; }
        .select2-container { width: 100% !important; }

        /* Badges & Inline Meta (tanpa .badge Bootstrap agar warna teks tidak ketimpa putih) */
        .dms-match-tags {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-wrap: nowrap;
            gap: 5px;
        }
        .dms-tag {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 11px;
            font-weight: 700;
            line-height: 1.2;
            padding: 3px 8px;
            border-radius: 6px;
            white-space: nowrap;
        }
        .dms-tag--exact   { background: #ecfdf5; color: #047857 !important; border: 1px solid #a7f3d0; }
        .dms-tag--similar { background: #fffbeb; color: #b45309 !important; border: 1px solid #fde68a; }
        .dms-tag--unique  { background: #eff6ff; color: #1d4ed8 !important; border: 1px solid #bfdbfe; }
        .dms-tag--off     { background: #fef2f2; color: #b91c1c !important; border: 1px solid #fecaca; }
        .dms-badge-off     { background: #fef2f2; color: #b91c1c !important; border: 1px solid #fecaca; font-size: 10.5px; font-weight: 700; padding: 2px 7px; border-radius: 6px; }
        .dms-badge-exact   { background: #ecfdf5; color: #047857 !important; border: 1px solid #a7f3d0; font-size: 10.5px; font-weight: 700; padding: 2px 7px; border-radius: 6px; }
        .dms-badge-similar { background: #fffbeb; color: #b45309 !important; border: 1px solid #fde68a; font-size: 10.5px; font-weight: 700; padding: 2px 7px; border-radius: 6px; }
        .dms-map-table table { width: 100%; table-layout: fixed; }
        .dms-map-table .dms-map-aksi { width: 42%; }
        .dms-map-name { font-weight: 600; color: #0f172a; line-height: 1.3; }
        .dms-map-meta { font-size: 12px; color: #64748b; margin-top: 2px; }
        .dms-map-sku {
            display: inline-block;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 11.5px;
            font-weight: 600;
            color: #334155;
            background: #f1f5f9;
            padding: 1px 7px;
            border-radius: 5px;
            margin-top: 3px;
        }
        .dms-map-pick { display: flex; flex-direction: column; gap: 6px; }
        .dms-map-pick .btn { align-self: flex-start; }

        /* Flat Match Summary Bar (no card-in-card) */
        .dms-inline-summary {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 18px;
            padding: 10px 20px;
            background: #ffffff;
            border-bottom: 1px solid #f1f5f9;
            font-size: 12.5px;
            color: #64748b;
        }
        .dms-inline-summary strong { color: #0f172a; font-variant-numeric: tabular-nums; margin-left: 4px; }

        /* Gap Groups */
        .dms-groups-wrap { padding: 14px 20px 4px; border-bottom: 1px solid #f1f5f9; background: #fcfcfd; }
        .dms-group {
            border: 1px solid #e2e8f0;
            background: #ffffff;
            border-radius: 10px;
            padding: 10px 14px;
            margin-bottom: 10px;
            transition: background 0.15s ease, border-color 0.15s ease;
        }
        .dms-group-on { background: #f0fdf4; border-color: #86efac; }

        /* SKU & Comparison Cells */
        .dms-prod-title {
            font-weight: 600;
            color: #0f172a;
            line-height: 1.35;
            word-break: break-word;
        }
        .dms-prod-sub {
            font-size: 11.5px;
            color: #64748b;
            margin-top: 2px;
            line-height: 1.3;
        }
        .dms-sku-chip {
            display: inline-block;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 11.5px;
            font-weight: 600;
            color: #1e293b;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            padding: 2px 8px;
            border-radius: 6px;
            white-space: nowrap;
        }
        .dms-sku-chip--pmo {
            background: #eff6ff;
            border-color: #bfdbfe;
            color: #1d4ed8;
        }
        .dms-sku-chip--empty {
            background: #f8fafc;
            border-style: dashed;
            color: #94a3b8;
            font-weight: 500;
        }
        /* Modern Larger Checkboxes */
        .dms-card .form-check-input[type="checkbox"] {
            width: 20px;
            height: 20px;
            margin: 0;
            border-radius: 6px;
            border: 1.5px solid #cbd5e1;
            background-color: #ffffff;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .dms-card .form-check-input[type="checkbox"]:hover {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .dms-card .form-check-input[type="checkbox"]:checked {
            background-color: #2563eb;
            border-color: #2563eb;
            background-size: 13px 13px;
            box-shadow: 0 1px 3px rgba(37, 99, 235, 0.35);
        }
        .dms-card .form-check-input[type="checkbox"]:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.2);
        }

        .dms-check-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 12.5px;
            font-weight: 600;
            color: #334155;
            cursor: pointer;
            margin: 0;
            user-select: none;
        }
        .dms-check-pill input { margin: 0; cursor: pointer; }

        /* Custom 2-Line Variant Picker (Perlu Dicek) */
        .dms-vpick-trigger {
            width: 100%;
            min-height: 40px;
            padding: 7px 10px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #0f172a;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            text-align: left;
            cursor: pointer;
            transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
        }
        .dms-vpick-trigger:hover { border-color: #94a3b8; }
        .dms-vpick-trigger.is-open,
        .dms-vpick-trigger:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .dms-vpick-trigger.is-picked {
            border-color: #93c5fd;
            background: #ffffff;
        }
        .dms-vpick-trigger.is-off {
            background: #fef2f2;
            border-color: #fca5a5;
        }
        .dms-vpick-trigger.is-off:hover,
        .dms-vpick-trigger.is-off.is-open {
            border-color: #ef4444;
            box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.14);
        }
        .dms-vpick-body {
            flex: 1 1 auto;
            min-width: 0;
        }
        .dms-vpick-placeholder {
            font-size: 12.5px;
            font-weight: 500;
            color: #94a3b8;
        }
        .dms-vpick-chev {
            color: #64748b;
            font-size: 14px;
            flex-shrink: 0;
            transition: transform 0.15s ease;
        }
        .dms-vpick-trigger.is-open .dms-vpick-chev { transform: rotate(180deg); color: #2563eb; }
        .dms-vpick-trigger.is-off .dms-vpick-chev { color: #dc2626; }
        .dms-vpick-prod {
            font-size: 12.5px;
            font-weight: 600;
            color: #0f172a;
            line-height: 1.3;
            word-break: break-word;
        }
        .dms-vpick-var-row {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 5px;
            margin-top: 2px;
        }
        .dms-vpick-var {
            font-size: 11.5px;
            font-weight: 500;
            color: #64748b;
            line-height: 1.25;
            word-break: break-word;
        }
        .dms-vpick-sku {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 10.5px;
            font-weight: 600;
            color: #475569;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            padding: 0 5px;
            border-radius: 4px;
            white-space: nowrap;
        }
        .is-off .dms-vpick-prod { color: #991b1b; }
        .is-off .dms-vpick-var  { color: #b91c1c; }
        .is-off .dms-vpick-sku  { background: #fee2e2; border-color: #fecaca; color: #991b1b; }

        /* Floating Portal Menu (never clipped by table scroll) */
        #dms-vpick-menu {
            position: fixed;
            z-index: 1080;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            box-shadow: 0 16px 36px -10px rgba(15, 23, 42, 0.24);
            max-height: 300px;
            overflow-y: auto;
            padding: 5px;
        }
        .dms-vpick-opt {
            width: 100%;
            border: 0;
            background: transparent;
            text-align: left;
            padding: 8px 10px;
            border-radius: 7px;
            display: block;
            cursor: pointer;
            transition: background-color 0.12s ease;
        }
        .dms-vpick-opt + .dms-vpick-opt { margin-top: 2px; }
        .dms-vpick-opt:hover { background: #f1f5f9; }
        .dms-vpick-opt.is-selected { background: #eff6ff; box-shadow: inset 0 0 0 1px #bfdbfe; }
        .dms-vpick-opt.is-off {
            background: #fef2f2;
            box-shadow: inset 3px 0 0 #ef4444;
        }
        .dms-vpick-opt.is-off:hover { background: #fee2e2; }
        .dms-vpick-opt.is-off.is-selected { background: #fee2e2; box-shadow: inset 3px 0 0 #dc2626, inset 0 0 0 1px #fca5a5; }
        .dms-vpick-opt--clear {
            font-size: 12px;
            font-weight: 600;
            color: #64748b;
            border-bottom: 1px solid #f1f5f9;
            border-radius: 7px 7px 0 0;
            margin-bottom: 4px;
            padding-bottom: 8px;
        }
        .dms-vpick-opt--clear:hover { color: #0f172a; background: #f8fafc; }

        .dms-card-foot {
            padding: 12px 76px 12px 20px;
            background: #f8fafc;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .dms-foot-hint {
            font-size: 12.5px;
            font-weight: 600;
            color: #475569;
            font-variant-numeric: tabular-nums;
        }
        .dms-empty-pad { padding: 22px 20px; color: #64748b; font-size: 13px; }
        .dms-done-box {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 24px 22px;
        }
        .dms-done-ic {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #059669;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            flex-shrink: 0;
        }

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
        #dms-pmo-card, #dms-match-card, #dms-review-card, #dms-gap-card, #dms-done-card { scroll-margin-top: 76px; }

        /* ═══ Self-Contained Shimmer Loading Skeleton ═══ */
        @keyframes dmsShimmer {
            0%   { background-position: 200% 0; }
            100% { background-position: -200% 0; }
        }
        .dms-shimmer {
            display: block;
            border-radius: 6px;
            background: linear-gradient(90deg, #e2e8f0 25%, #f1f5f9 50%, #e2e8f0 75%);
            background-size: 200% 100%;
            animation: dmsShimmer 1.3s ease-in-out infinite;
        }
        @media (prefers-reduced-motion: reduce) {
            .dms-shimmer { animation: none; background: #e2e8f0; }
        }
        .dms-skel-kpis {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 16px;
        }
        @media (max-width: 1280px) {
            .dms-skel-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        }
        @media (max-width: 640px) {
            .dms-skel-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        .dms-skel-kpi {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 13px 14px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
        }
        .dms-skel-kpi-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 10px;
        }
        .dms-skel-steps {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 16px;
        }
        @media (max-width: 768px) {
            .dms-skel-steps { grid-template-columns: 1fr; }
        }
        .dms-skel-step {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 11px 14px;
            border-radius: 11px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
        }
        .dms-skel-step-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex: 1;
            min-width: 0;
        }
        .dms-skel-table-head,
        .dms-skel-table-row {
            display: grid;
            grid-template-columns: 54px 1.25fr 130px 1.25fr 130px 142px;
            align-items: center;
            gap: 14px;
            padding: 11px 16px;
        }
        .dms-skel-table-head {
            background: #f1f5f9;
            border-top: 1px solid #e2e8f0;
            border-bottom: 1px solid #e2e8f0;
        }
        .dms-skel-table-row {
            border-bottom: 1px solid #f1f5f9;
            background: #ffffff;
        }
        .dms-skel-table-row:nth-child(even) { background: #fcfdff; }
        .dms-skel-table-row:last-child { border-bottom: 0; }
        .dms-skel-stack {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        @media (max-width: 1366px) {
            .dms-table thead th,
            .dms-table tbody td { padding: 9px 10px !important; font-size: 12.5px; }
            .dms-card-head,
            .dms-toolbar,
            .dms-card-foot { padding-left: 16px; padding-right: 16px; }
        }
        @media (max-width: 900px) {
            .dms-skel-table-head,
            .dms-skel-table-row {
                grid-template-columns: 40px 1fr 100px 1fr;
            }
            .dms-skel-table-head > :nth-child(n+5),
            .dms-skel-table-row > :nth-child(n+5) { display: none; }
        }
    </style>
@endsection

@section('content')
    <div class="page-wrapper">
        <div class="content container-fluid pb-4">
            @component('components.page-header')
                @slot('title')
                    Sinkronisasi Manual Produk
                @endslot
            @endcomponent

            <div class="dms-callout">
                <span class="dms-callout-ic"><i class="fe fe-info"></i></span>
                <div>
                    <strong>Alur 3 tahap:</strong> Nama sama → Perlu dicek → Belum ada di IPM. Tautan memperbarui ref PMO &amp; SKU IPM (nama, harga, stok tetap); produk baru stok awal 0.
                </div>
            </div>

            <div id="dms-load-skel" aria-busy="true" aria-label="Memuat data sinkronisasi produk">
                <div class="dms-skel-kpis">
                    @for ($k = 0; $k < 6; $k++)
                    <div class="dms-skel-kpi">
                        <div class="dms-skel-kpi-top">
                            <span class="dms-shimmer" style="height:12px;width:62%;"></span>
                            <span class="dms-shimmer" style="height:28px;width:28px;border-radius:7px;flex-shrink:0;"></span>
                        </div>
                        <span class="dms-shimmer" style="height:24px;width:44%;"></span>
                    </div>
                    @endfor
                </div>

                <div class="dms-skel-steps">
                    @for ($s = 0; $s < 3; $s++)
                    <div class="dms-skel-step">
                        <div class="dms-skel-step-left">
                            <span class="dms-shimmer" style="height:26px;width:26px;border-radius:8px;flex-shrink:0;"></span>
                            <div class="dms-skel-stack" style="flex:1;">
                                <span class="dms-shimmer" style="height:13px;width:54%;"></span>
                                <span class="dms-shimmer" style="height:10px;width:38%;"></span>
                            </div>
                        </div>
                        <span class="dms-shimmer" style="height:22px;width:56px;border-radius:999px;flex-shrink:0;"></span>
                    </div>
                    @endfor
                </div>

                <div class="dms-card">
                    <div class="dms-card-head border-bottom-0">
                        <div class="dms-skel-stack" style="width:280px;max-width:100%;">
                            <span class="dms-shimmer" style="height:18px;width:52%;"></span>
                            <span class="dms-shimmer" style="height:12px;width:92%;"></span>
                        </div>
                        <div class="dms-toolbar-group">
                            <span class="dms-shimmer" style="height:34px;width:124px;border-radius:8px;"></span>
                            <span class="dms-shimmer" style="height:34px;width:220px;border-radius:8px;"></span>
                        </div>
                    </div>
                    <div class="dms-skel-table-head">
                        <span class="dms-shimmer" style="height:11px;width:34px;margin:0 auto;"></span>
                        <span class="dms-shimmer" style="height:11px;width:96px;"></span>
                        <span class="dms-shimmer" style="height:11px;width:64px;"></span>
                        <span class="dms-shimmer" style="height:11px;width:136px;"></span>
                        <span class="dms-shimmer" style="height:11px;width:60px;"></span>
                        <span class="dms-shimmer" style="height:11px;width:54px;margin:0 auto;"></span>
                    </div>
                    <div>
                        @for ($r = 0; $r < 6; $r++)
                        <div class="dms-skel-table-row">
                            <span class="dms-shimmer" style="height:20px;width:20px;border-radius:6px;margin:0 auto;"></span>
                            <div class="dms-skel-stack">
                                <span class="dms-shimmer" style="height:13px;width:78%;"></span>
                                <span class="dms-shimmer" style="height:10px;width:48%;"></span>
                            </div>
                            <span class="dms-shimmer" style="height:24px;width:84px;border-radius:6px;"></span>
                            <div class="dms-skel-stack">
                                <span class="dms-shimmer" style="height:13px;width:74%;"></span>
                                <span class="dms-shimmer" style="height:10px;width:44%;"></span>
                            </div>
                            <span class="dms-shimmer" style="height:24px;width:84px;border-radius:6px;"></span>
                            <div class="d-flex justify-content-center gap-1">
                                <span class="dms-shimmer" style="height:22px;width:54px;border-radius:6px;"></span>
                                <span class="dms-shimmer" style="height:22px;width:44px;border-radius:6px;"></span>
                            </div>
                        </div>
                        @endfor
                    </div>
                    <div class="dms-card-foot">
                        <span class="dms-shimmer" style="height:14px;width:130px;"></span>
                        <span class="dms-shimmer" style="height:36px;width:160px;border-radius:8px;"></span>
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <span id="dms-fetch-summary" class="dms-note" role="status"></span>
                <button type="button" id="dms-refresh" class="dms-btn dms-btn-soft">Ambil ulang dari PMO</button>
            </div>
            <div id="dms-load-error" class="alert alert-warning d-none"></div>
            <details id="dms-new-products" class="mb-3 d-none">
                <summary>Produk baru dari PMO</summary>
                <ul class="mt-2"></ul>
            </details>

            <div id="dms-snapshot" class="d-none"></div>

            <div class="dms-stepper d-none" id="dms-jump-bar" aria-label="Tahap sinkronisasi">
                <div class="dms-step-pill" data-step-pill="1">
                    <div class="dms-step-pill-left">
                        <span class="dms-step-badge" data-step-badge="1">1</span>
                        <div class="dms-step-meta">
                            <span class="dms-step-name">Nama Sama</span>
                            <span class="dms-step-state" data-step-state="1">Menunggu</span>
                        </div>
                    </div>
                    <span class="dms-jump-count" data-jump-count="match">0</span>
                </div>
                <div class="dms-step-pill" data-step-pill="2">
                    <div class="dms-step-pill-left">
                        <span class="dms-step-badge" data-step-badge="2">2</span>
                        <div class="dms-step-meta">
                            <span class="dms-step-name">Perlu Dicek</span>
                            <span class="dms-step-state" data-step-state="2">Menunggu</span>
                        </div>
                    </div>
                    <span class="dms-jump-count" data-jump-count="review">0</span>
                </div>
                <div class="dms-step-pill" data-step-pill="3">
                    <div class="dms-step-pill-left">
                        <span class="dms-step-badge" data-step-badge="3">3</span>
                        <div class="dms-step-meta">
                            <span class="dms-step-name">Belum Ada di IPM</span>
                            <span class="dms-step-state" data-step-state="3">Menunggu</span>
                        </div>
                    </div>
                    <span class="dms-jump-count" data-jump-count="gap">0</span>
                </div>
            </div>

            <!-- Referensi: Produk dari PMO (collapsible) -->
            <div class="dms-card d-none" id="dms-pmo-card">
                <div class="dms-card-head">
                    <div>
                        <h5 class="dms-card-title">
                            <span class="dms-step-num dms-step-num--muted"><i class="fe fe-database" style="font-size:12px;"></i></span>
                            Produk dari PMO
                        </h5>
                        <div class="dms-note" id="dms-pmo-note">Diambil langsung dari PMO.</div>
                    </div>
                    <div class="dms-toolbar-group">
                        <button type="button" class="dms-btn dms-btn-soft d-none" id="dms-check-missing">
                            <i class="fe fe-check-square"></i> Centang belum ada
                        </button>
                        <div class="dms-search-wrap d-none" id="dms-search-pmo-wrap">
                            <i class="fe fe-search"></i>
                            <input type="search" id="dms-search-pmo" placeholder="Cari produk / SKU PMO...">
                        </div>
                        <button type="button" class="dms-btn dms-btn-ghost" id="dms-pmo-toggle">
                            <i class="fe fe-chevron-down"></i> Tampilkan
                        </button>
                    </div>
                </div>
                <div id="dms-pmo-panel" class="d-none">
                    <div id="dms-pmo-error" class="alert alert-warning mx-3 mt-3 mb-0 d-none"></div>
                    <div class="table-responsive dms-table-scroll">
                        <table class="table dms-table">
                            <thead>
                                <tr>
                                    <th>Produk PMO</th>
                                    <th>SKU</th>
                                    <th>Kategori</th>
                                    <th>Satuan</th>
                                    <th>Terhubung di IPM</th>
                                    <th>Buat di IPM</th>
                                </tr>
                            </thead>
                            <tbody id="dms-pmo-body">
                                <tr><td colspan="6" class="text-center text-muted py-4">Memuat dari PMO...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Step 1: Nama Sama -->
            <div class="dms-card d-none" id="dms-match-card">
                <div class="dms-card-head border-bottom-0">
                    <div>
                        <h5 class="dms-card-title">
                            <span class="dms-step-num">1</span> Nama Sama
                        </h5>
                        <div class="dms-note">Nama dicek ulang. Kalau ref PMO yang sudah ada beda dari hasil cocok nama, baris tetap muncul. Centang hanya yang sudah dipastikan, lalu simpan.</div>
                    </div>
                    <div class="dms-toolbar-group">
                        <button type="button" class="dms-btn dms-btn-soft d-none" id="dms-match-unique">
                            <i class="fe fe-check-square"></i> Centang unik
                        </button>
                        <div class="dms-search-wrap d-none" id="dms-search-match-wrap">
                            <i class="fe fe-search"></i>
                            <input type="search" id="dms-search-match" placeholder="Cari produk / SKU...">
                        </div>
                    </div>
                </div>
                <div id="dms-match-empty" class="dms-empty-pad d-none"></div>
                <div class="table-responsive dms-table-scroll d-none" id="dms-match-wrap">
                    <table class="table dms-table">
                        <thead>
                            <tr>
                                <th style="width:54px;" class="text-center">Pakai</th>
                                <th style="width:28%;">Produk PMO</th>
                                <th style="width:130px;">SKU PMO</th>
                                <th style="width:28%;">Produk &amp; Varian IPM</th>
                                <th style="width:130px;">SKU IPM</th>
                                <th style="width:142px;" class="text-center">Jenis</th>
                            </tr>
                        </thead>
                        <tbody id="dms-match-body"></tbody>
                    </table>
                </div>
                @roleCan('Sinkronisasi', 'others')
                    <div class="dms-card-foot d-none" id="dms-match-save-foot">
                        <span class="dms-foot-hint" id="dms-match-picked">0 pasangan dipilih</span>
                        <button type="button" class="dms-btn dms-btn-primary" id="dms-match-save-bottom">
                            <i class="fe fe-save"></i> Simpan Nama Sama
                        </button>
                    </div>
                @endroleCan
            </div>

            <!-- Step 2: Perlu Dicek -->
            <div class="dms-card d-none" id="dms-review-card">
                <div class="dms-card-head border-bottom-0">
                    <div>
                        <h5 class="dms-card-title">
                            <span class="dms-step-num">2</span> Perlu Dicek
                        </h5>
                        <div class="dms-note">Kandidat mencakup nama sama, nama mirip, SKU sama, dan SKU mirip. Kalau ref sudah ada, centang Pertahankan atau pilih varian lain. Baris yang belum diisi tetap di daftar, dan yang sudah diisi bisa disimpan dulu.</div>
                    </div>
                    <div class="dms-toolbar-group">
                        <button type="button" class="dms-btn dms-btn-soft" id="dms-review-pick-ref">
                            <i class="fe fe-check-square"></i> Pilih semua ref sekarang
                        </button>
                        <button type="button" class="dms-btn dms-btn-soft" id="dms-review-sort-filled">
                            <i class="fe fe-list"></i> Urutkan yang sudah diisi
                        </button>
                        <span class="dms-count-chip" id="dms-review-progress">0 / 0 selesai</span>
                        <div class="dms-search-wrap">
                            <i class="fe fe-search"></i>
                            <input type="search" id="dms-search-review" placeholder="Cari produk / SKU PMO / IPM...">
                        </div>
                    </div>
                </div>
                <div class="table-responsive dms-table-scroll">
                    <table class="table dms-table">
                        <thead>
                            <tr>
                                <th style="width:25%;">Produk PMO</th>
                                <th style="width:128px;">SKU PMO</th>
                                <th style="width:17%;">Catatan</th>
                                <th>Kandidat IPM (Nama · SKU)</th>
                                <th style="width:150px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="dms-review-body"></tbody>
                    </table>
                </div>
                @roleCan('Sinkronisasi', 'others')
                    <div class="dms-card-foot">
                        <span class="dms-foot-hint" id="dms-review-foot-hint">Isi baris yang sudah diputuskan, lalu simpan. Sisanya tetap di daftar.</span>
                        <button type="button" class="dms-btn dms-btn-primary" id="dms-review-save">
                            <i class="fe fe-save"></i> Simpan Perlu Dicek
                        </button>
                    </div>
                @endroleCan
            </div>

            <!-- Step 3: Belum Ada di IPM -->
            <div class="dms-card d-none" id="dms-gap-card">
                <div class="dms-card-head border-bottom-0">
                    <div>
                        <h5 class="dms-card-title">
                            <span class="dms-step-num">3</span> Belum Ada di IPM
                        </h5>
                        <div class="dms-note">Centang produk yang ingin dibuat dan pilih kategori IPM. Setiap produk dibuat dengan varian sendiri dan stok awal 0.</div>
                    </div>
                    <div class="dms-toolbar-group">
                        <select id="dms-gap-filter" class="form-select dms-filter-select">
                            <option value="all">Semua Status</option>
                            <option value="active">Aktif</option>
                            <option value="off">Nonaktif</option>
                        </select>
                        <span class="dms-count-chip" id="dms-gap-count">0 / 0</span>
                        <div class="dms-search-wrap">
                            <i class="fe fe-search"></i>
                            <input type="search" id="dms-search-gap" placeholder="Cari produk / SKU / kategori...">
                        </div>
                    </div>
                </div>
                <div class="table-responsive dms-table-scroll">
                    <table class="table dms-table">
                        <thead>
                            <tr>
                                <th style="width:24%;">Produk PMO</th>
                                <th style="width:128px;">SKU PMO</th>
                                <th style="width:15%;">Kategori &amp; Satuan</th>
                                <th style="width:86px;" class="text-center">Status</th>
                                <th>Usulan</th>
                                <th style="width:170px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="dms-gap-body"></tbody>
                    </table>
                </div>
                @roleCan('Sinkronisasi', 'others')
                    <div class="dms-card-foot">
                        <span class="dms-foot-hint" id="dms-gap-foot-hint">0 produk dipilih</span>
                        <button type="button" class="dms-btn dms-btn-primary" id="dms-gap-save">
                            <i class="fe fe-save"></i> Simpan Belum Ada
                        </button>
                    </div>
                @endroleCan
            </div>

            <div class="dms-card d-none" id="dms-done-card">
                <div class="dms-done-box">
                    <span class="dms-done-ic"><i class="fe fe-check-circle"></i></span>
                    <div>
                        <h5 class="dms-card-title mb-1">Semua Tahap Selesai</h5>
                        <div class="dms-note m-0">Tidak ada lagi produk PMO yang menunggu sinkronisasi di ketiga tahap ini.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('custom_js')
    <script>
        window.MANUAL_SYNC = {
            data: @json(url('/manualSyncProduct/data')),
            refresh: @json(url('/manualSyncProduct/refresh')),
            preview: @json(url('/manualSyncProduct/preview')),
            apply: @json(url('/manualSyncProduct/apply')),
            staged: true,
        };
    </script>
    <script src="{{ asset('Custom_js/Dev/ManualSyncProduct.js') }}?v={{ filemtime(public_path('Custom_js/Dev/ManualSyncProduct.js')) }}"></script>
@endsection
