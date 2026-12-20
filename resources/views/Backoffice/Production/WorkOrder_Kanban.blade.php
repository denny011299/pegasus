@extends('layout.fullscreen')

@section('custom_css')
<link rel="stylesheet" href="{{ asset('assets/plugins/daterangepicker/daterangepicker.css') }}">
<style>
    .daterangepicker { z-index: 1060 !important; }

    /* ═══════════════════════════════════════════════════════════
       Pegasus Kanban — Clean Enterprise Header
       ═══════════════════════════════════════════════════════════ */
    :root {
        --wok-ink: #0f172a;
        --wok-ink-2: #334155;
        --wok-muted: #64748b;
        --wok-soft: #94a3b8;
        --wok-line: #e5e7eb;
        --wok-blue: #2563eb;
        --wok-amber: #f59e0b;
        --wok-green: #10b981;
        --wok-ease: cubic-bezier(0.16, 1, 0.3, 1);
    }

    body.pp-fullscreen-body {
        background: #f4f7fb !important;
        font-family: "Inter", "Segoe UI Variable", "Segoe UI", -apple-system, BlinkMacSystemFont, Roboto, sans-serif;
        color: var(--wok-ink);
        -webkit-font-smoothing: antialiased;
    }

    @keyframes wokPing {
        0%   { transform: scale(0.4); opacity: 0.75; }
        100% { transform: scale(1.6); opacity: 0; }
    }

    .wok-page {
        position: relative;
        min-height: 100vh;
        padding: 0;
        background: transparent !important;
    }

    /* ═══ HEADER SHELL (Clean Light Informative Bar) ═══ */
    .wok-header-shell {
        position: sticky;
        top: 0;
        z-index: 30;
        background: #ffffff;
        border-bottom: 1px solid #e2e8f0;
        box-shadow: 0 2px 10px -6px rgba(15, 23, 42, 0.08);
    }
    .wok-header-inner {
        max-width: 1476px;
        margin: 0 auto;
        padding-left: 24px;
        padding-right: 24px;
    }

    /* Row 1: Title + Live Meta | Avatars + Back CTA */
    .wok-header-band-top {
        background: #ffffff;
        border-bottom: 1px solid #f1f5f9;
    }
    .sloth-top-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 14px;
        padding-top: 13px;
        padding-bottom: 12px;
    }
    .sloth-project-meta {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
        min-width: 0;
    }
    .wok-title-stack {
        display: flex;
        flex-direction: column;
        gap: 3px;
        min-width: 0;
    }
    .wok-title-line {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 9px;
    }
    .sloth-project-title {
        font-size: 19px;
        font-weight: 700;
        color: #0f172a;
        margin: 0;
        letter-spacing: -0.025em;
        line-height: 1.2;
    }
    .wok-live {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 2px 8px;
        border-radius: 999px;
        background: #ecfdf5;
        border: 1px solid #bbf7d0;
        color: #047857;
        font-weight: 700;
        font-size: 10px;
        letter-spacing: 0.5px;
        text-transform: uppercase;
        flex-shrink: 0;
    }
    .wok-live i {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: #10b981;
    }
    .wok-meta-line {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        font-size: 12px;
        color: #64748b;
    }
    .wok-meta-chip {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-variant-numeric: tabular-nums;
    }
    .wok-meta-chip i { font-size: 12.5px; color: #94a3b8; }
    .wok-meta-dot {
        width: 3px;
        height: 3px;
        border-radius: 50%;
        background: #cbd5e1;
    }

    .sloth-top-right {
        display: flex;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
    }
    .sloth-avatar-stack { display: flex; align-items: center; }
    .sloth-avatar-stack .stack-avatar {
        width: 30px;
        height: 30px;
        border-radius: 50%;
        border: 2px solid #ffffff;
        margin-left: -8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 10.5px;
        font-weight: 700;
        color: #ffffff;
        position: relative;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.12);
        transition: transform 0.15s ease;
    }
    .sloth-avatar-stack .stack-avatar:first-child { margin-left: 0; }
    .sloth-avatar-stack .stack-avatar:hover { transform: translateY(-2px); z-index: 3; }
    .sloth-avatar-stack .av-1 { background: #2563eb; }
    .sloth-avatar-stack .av-2 { background: #059669; }
    .sloth-avatar-stack .av-3 { background: #d97706; }
    .sloth-avatar-stack .av-more { background: #f1f5f9; color: #334155; border-color: #e2e8f0; }

    .sloth-btn-pill-primary {
        height: 35px;
        padding: 0 14px;
        background: #ffffff;
        color: #0f172a !important;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        font-size: 12.5px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 7px;
        text-decoration: none;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        transition: background 0.15s ease, border-color 0.15s ease;
    }
    .sloth-btn-pill-primary:hover {
        background: #f8fafc;
        border-color: #94a3b8;
    }

    /* Row 2: Informative Operational Metrics + Completion Bar */
    .wok-header-band-metrics {
        background: #ffffff;
        border-bottom: 1px solid #f1f5f9;
    }
    .wok-metrics-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 16px;
        padding-top: 10px;
        padding-bottom: 10px;
    }
    .wok-stats {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 20px;
    }
    .wok-stat {
        display: inline-flex;
        align-items: baseline;
        gap: 8px;
    }
    .wok-stat-head {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .wok-stat-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        flex-shrink: 0;
    }
    .wok-stat--total .wok-stat-dot    { background: #0f172a; }
    .wok-stat--inprod .wok-stat-dot   { background: #3b82f6; }
    .wok-stat--awaiting .wok-stat-dot { background: #f59e0b; }
    .wok-stat--done .wok-stat-dot     { background: #10b981; }
    .wok-stat-lbl {
        font-size: 12px;
        font-weight: 500;
        color: #64748b;
        white-space: nowrap;
    }
    .wok-stat-num {
        font-size: 16px;
        font-weight: 700;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
        line-height: 1;
    }
    .wok-stat-pct {
        font-size: 11px;
        font-weight: 600;
        color: #94a3b8;
        font-variant-numeric: tabular-nums;
    }
    .wok-stat-sep {
        width: 1px;
        height: 20px;
        background: #e2e8f0;
    }

    /* Stacked Completion Progress Bar */
    .wok-progress-summary {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 240px;
    }
    .wok-progress-meta {
        display: flex;
        align-items: baseline;
        gap: 5px;
        white-space: nowrap;
    }
    .wok-progress-pct {
        font-size: 13.5px;
        font-weight: 700;
        color: #059669;
        font-variant-numeric: tabular-nums;
    }
    .wok-progress-lbl {
        font-size: 11.5px;
        font-weight: 500;
        color: #64748b;
    }
    .wok-progress-track {
        flex: 1;
        min-width: 140px;
        height: 8px;
        border-radius: 999px;
        background: #e2e8f0;
        overflow: hidden;
        display: flex;
    }
    .wok-progress-seg {
        height: 100%;
        transition: width 0.35s var(--wok-ease);
    }
    .wok-progress-seg--done     { background: #10b981; }
    .wok-progress-seg--awaiting { background: #f59e0b; }
    .wok-progress-seg--inprod   { background: #3b82f6; }

    /* Row 3: Search & Date (Left) | Segmented Group Switcher (Right) */
    .wok-header-band-sub {
        background: #f8fafc;
    }
    .sloth-nav-tabs-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        padding-top: 9px;
        padding-bottom: 9px;
    }
    .sloth-tabs-list {
        display: inline-flex;
        align-items: center;
        gap: 2px;
        padding: 3px;
        border-radius: 9px;
        background: #e2e8f0;
    }
    .sloth-tab-link,
    button.sloth-tab-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 12.5px;
        font-weight: 600;
        color: #475569;
        padding: 5px 13px;
        margin: 0;
        border: 0;
        border-radius: 6px;
        background: transparent;
        cursor: pointer;
        transition: color 0.15s ease, background 0.15s ease, box-shadow 0.15s ease;
    }
    .sloth-tab-link i { font-size: 13px; opacity: 0.75; }
    .sloth-tab-link:hover { color: #0f172a; }
    .sloth-tab-link.active,
    .sloth-tab-link.is-active {
        color: #0f172a;
        background: #ffffff;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.1);
    }
    .sloth-tab-link.active i,
    .sloth-tab-link.is-active i { opacity: 1; color: #2563eb; }

    /* Grouped Filter Cluster (Left side: Search + Date) */
    .wok-filter-group {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .sloth-search-box {
        position: relative;
        width: 280px;
    }
    .sloth-search-box input {
        height: 36px;
        padding: 0 12px 0 35px;
        font-size: 12.5px;
        font-weight: 500;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: var(--wok-ink);
        width: 100%;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .sloth-search-box input:hover { border-color: #cbd5e1; }
    .sloth-search-box input::placeholder { color: #94a3b8; font-weight: 400; }
    .sloth-search-box input:focus {
        outline: none;
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }
    .sloth-search-box .search-icon {
        position: absolute;
        left: 11px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 14px;
        pointer-events: none;
    }

    .wok-date-wrap { position: relative; width: 244px; }
    .wok-date-wrap .fe-calendar {
        position: absolute;
        left: 11px;
        top: 50%;
        transform: translateY(-50%);
        color: #64748b;
        font-size: 14px;
        pointer-events: none;
        z-index: 1;
    }
    #wok_filter_date {
        height: 36px;
        padding: 4px 12px 4px 35px;
        font-size: 12.5px;
        font-weight: 600;
        color: #334155;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        background: #ffffff;
        width: 100%;
        cursor: pointer;
        font-variant-numeric: tabular-nums;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    #wok_filter_date:hover { border-color: #cbd5e1; }
    #wok_filter_date:focus {
        outline: none;
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }

    /* Board content wrapper */
    .wok-board-wrap {
        padding: 20px 28px 28px;
    }

    /* ═══ BOARD (Soft Pastel Lanes + Crisp White Cards) ═══ */
    .sloth-board-grid {
        display: flex;
        gap: 18px;
        align-items: flex-start;
        justify-content: safe center;
        overflow-x: auto;
        padding: 2px 2px 16px;
        min-height: 420px;
        scroll-snap-type: x proximity;
    }
    .sloth-board-grid::-webkit-scrollbar { height: 10px; }
    .sloth-board-grid::-webkit-scrollbar-thumb {
        background: rgba(100, 116, 139, 0.35);
        border-radius: 10px;
        border: 3px solid transparent;
        background-clip: padding-box;
    }
    .sloth-board-grid::-webkit-scrollbar-track { background: transparent; }

    /* Column lane — uniform soft pastel container */
    .sloth-board-col {
        --col-c: #6366f1;
        --col-bg: #f4f6fb;
        --col-border: #e2e8f0;
        --col-empty-border: #cbd5e1;
        --col-tint: rgba(99, 102, 241, 0.14);
        position: relative;
        display: flex;
        flex-direction: column;
        flex: 1 0 330px;
        min-width: 320px;
        max-width: 480px;
        max-height: calc(100vh - 232px);
        border-radius: 18px;
        padding: 14px;
        overflow: hidden;
        scroll-snap-align: start;
        background: var(--col-bg);
        border: 1px solid var(--col-border);
        box-shadow: 0 2px 8px -4px rgba(15, 23, 42, 0.06);
    }
    .sloth-board-col--inprod {
        --col-c: #3b82f6;
        --col-bg: #f0f6ff;
        --col-border: #dbeafe;
        --col-empty-border: #bfdbfe;
        --col-tint: rgba(59, 130, 246, 0.18);
    }
    .sloth-board-col--awaiting {
        --col-c: #f59e0b;
        --col-bg: #fef4ea;
        --col-border: #fce0c2;
        --col-empty-border: #fcd1a1;
        --col-tint: rgba(245, 158, 11, 0.18);
    }
    .sloth-board-col--done {
        --col-c: #10b981;
        --col-bg: #e8faef;
        --col-border: #c8f0d8;
        --col-empty-border: #a7e8c1;
        --col-tint: rgba(16, 185, 129, 0.18);
    }

    .sloth-col-header-bar {
        position: relative;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 2px 4px 12px;
    }
    .sloth-col-title-left {
        display: flex;
        align-items: center;
        gap: 8px;
        min-width: 0;
        flex: 1;
    }
    .sloth-col-dot-indicator {
        position: relative;
        width: 7px;
        height: 7px;
        border-radius: 50%;
        flex-shrink: 0;
        background: var(--col-c);
    }
    .sloth-board-col--inprod .sloth-col-dot-indicator::after,
    .sloth-board-col--awaiting .sloth-col-dot-indicator::after {
        content: "";
        position: absolute;
        inset: -3px;
        border-radius: 50%;
        border: 1.5px solid var(--col-c);
        opacity: 0;
        animation: wokPing 2.2s var(--wok-ease) infinite;
    }
    .sloth-col-title-text {
        font-size: 14.5px;
        font-weight: 700;
        color: #1e293b;
        margin: 0;
        letter-spacing: -0.2px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .sloth-col-count-num {
        margin-left: -2px;
        padding: 0;
        display: inline-flex;
        align-items: center;
        font-size: 13.5px;
        font-weight: 600;
        color: #64748b;
        font-variant-numeric: tabular-nums;
        background: transparent;
        box-shadow: none;
        flex-shrink: 0;
    }
    .sloth-col-count-num::before { content: "("; }
    .sloth-col-count-num::after  { content: ")"; }

    /* Cards scroll body */
    .sloth-cards-container {
        position: relative;
        flex: 1;
        overflow-y: auto;
        display: flex;
        flex-direction: column;
        gap: 12px;
        padding: 2px 1px 2px;
        scrollbar-width: thin;
        scrollbar-color: rgba(100, 116, 139, 0.25) transparent;
    }
    .sloth-cards-container::-webkit-scrollbar { width: 5px; }
    .sloth-cards-container::-webkit-scrollbar-thumb { background: rgba(100, 116, 139, 0.25); border-radius: 10px; }
    .sloth-cards-container::-webkit-scrollbar-track { background: transparent; }

    /* ═══ CARD (Clean White Task Card) ═══ */
    .sloth-kanban-card {
        --st-c: #2563eb;
        --st-pill-bg: #dbeafe;
        --st-pill-ink: #1d4ed8;
        position: relative;
        flex-shrink: 0;
        background: #ffffff;
        border-radius: 14px;
        padding: 14px 15px 13px;
        border: 1px solid rgba(15, 23, 42, 0.06);
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        transition: transform 0.22s var(--wok-ease), box-shadow 0.22s var(--wok-ease), border-color 0.22s var(--wok-ease);
        cursor: pointer;
    }
    .sloth-kanban-card.wok-st-awaiting_acc {
        --st-c: #d97706;
        --st-pill-bg: #fef3c7;
        --st-pill-ink: #b45309;
    }
    .sloth-kanban-card.wok-st-done {
        --st-c: #059669;
        --st-pill-bg: #d1fae5;
        --st-pill-ink: #047857;
    }
    .sloth-kanban-card:hover {
        transform: translateY(-2px);
        border-color: rgba(15, 23, 42, 0.12);
        box-shadow: 0 10px 22px -12px rgba(15, 23, 42, 0.18);
    }

    /* Pinned */
    .sloth-kanban-card.is-pinned {
        background: #fffdf7;
        border-color: rgba(245, 158, 11, 0.45);
        box-shadow: 0 4px 14px -8px rgba(245, 158, 11, 0.35);
    }
    .sloth-pinned-badge {
        display: inline-flex;
        align-items: center;
        gap: 3px;
        flex-shrink: 0;
        font-size: 10px;
        font-weight: 700;
        color: #b45309;
        background: #fef3c7;
        padding: 3px 7px;
        border-radius: 6px;
    }

    /* Top row: date pill left, status tag + menu right */
    .wok-card-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 10px;
    }
    .wok-date-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 11px;
        font-weight: 700;
        padding: 3px 9px;
        border-radius: 7px;
        background: var(--st-pill-bg);
        color: var(--st-pill-ink);
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }
    .wok-card-top-right {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        min-width: 0;
    }

    /* Status pill */
    .sloth-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 10.5px;
        font-weight: 700;
        padding: 3px 9px;
        border-radius: 7px;
        letter-spacing: 0.1px;
        white-space: nowrap;
    }
    .sloth-pill--blue   { background: #e0edff; color: #1d4ed8; }
    .sloth-pill--orange { background: #fde68a; color: #92400e; }
    .sloth-pill--green  { background: #d1fae5; color: #065f46; }

    /* Body: bold title + concise muted metadata */
    .sloth-card-code-title {
        font-size: 14.5px;
        font-weight: 700;
        color: #0f172a;
        margin: 0 0 6px;
        line-height: 1.3;
        letter-spacing: -0.2px;
        font-variant-numeric: tabular-nums;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .wok-card-desc {
        display: flex;
        flex-direction: column;
        gap: 3px;
        margin-bottom: 12px;
        font-size: 12px;
        line-height: 1.45;
        color: #64748b;
    }
    .wok-desc-row {
        display: flex;
        align-items: center;
        gap: 6px;
        min-width: 0;
    }
    .wok-desc-row i {
        font-size: 12px;
        color: #94a3b8;
        flex-shrink: 0;
    }
    .wok-desc-k {
        font-weight: 600;
        color: #94a3b8;
        flex-shrink: 0;
    }
    .wok-desc-v {
        font-weight: 600;
        color: #475569;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }

    /* Mini 3-segment progress in footer */
    .sloth-card-progress-bar {
        display: flex;
        gap: 3px;
        width: 48px;
        flex-shrink: 0;
    }
    .sloth-progress-seg {
        height: 4px;
        border-radius: 999px;
        flex: 1;
    }
    .seg-blue  { background: #3b82f6; }
    .seg-amber { background: #f59e0b; }
    .seg-green { background: #10b981; }
    .seg-gray  { background: #e2e8f0; }

    /* Footer */
    .sloth-card-footer-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding-top: 10px;
        border-top: 1px solid #f1f5f9;
        font-size: 12px;
        color: var(--wok-muted);
    }
    .sloth-footer-left {
        display: flex;
        align-items: center;
        gap: 8px;
        min-width: 0;
    }
    .sloth-user-av {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        flex-shrink: 0;
        background: linear-gradient(140deg, #60a5fa, #2563eb);
        color: #fff;
        font-size: 10px;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 0 0 2px #fff;
    }
    .sloth-footer-right .pic-name,
    .sloth-footer-left .pic-name {
        font-size: 12px;
        font-weight: 600;
        color: #334155;
        max-width: 170px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .sloth-footer-right {
        display: flex;
        align-items: center;
        gap: 6px;
        flex-shrink: 0;
    }

    .sloth-empty-box {
        text-align: center;
        color: #94a3b8;
        font-size: 12.5px;
        font-weight: 600;
        padding: 36px 16px;
        border-radius: 14px;
        background: rgba(255, 255, 255, 0.82);
        border: 1.5px dashed var(--col-empty-border, rgba(148, 163, 184, 0.4));
    }
    .sloth-board-loading { opacity: 0.65; pointer-events: none; transition: opacity 0.2s; }

    /* ═══ KANBAN SKELETON LOADER ═══ */
    @keyframes wokShimmer {
        0%   { background-position: 200% 0; }
        100% { background-position: -200% 0; }
    }
    .wok-skel {
        background: linear-gradient(90deg, #e9eef5 25%, #f5f8fc 50%, #e9eef5 75%);
        background-size: 200% 100%;
        animation: wokShimmer 1.35s ease-in-out infinite;
        border-radius: 6px;
    }
    @media (prefers-reduced-motion: reduce) {
        .wok-skel { animation: none; background: #e9eef5; }
    }
    .wok-skel-card {
        background: #ffffff;
        border: 1px solid rgba(15, 23, 42, 0.05);
        border-radius: 14px;
        padding: 14px 15px 13px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
    }
    .wok-skel-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 12px;
    }
    .wok-skel-pill { height: 20px; border-radius: 7px; }
    .wok-skel-title { height: 16px; width: 58%; margin-bottom: 8px; }
    .wok-skel-sub { height: 12px; width: 76%; margin-bottom: 14px; }
    .wok-skel-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding-top: 10px;
        border-top: 1px solid #f1f5f9;
    }
    .wok-skel-user {
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .wok-skel-av { width: 26px; height: 26px; border-radius: 50%; flex-shrink: 0; }
    .wok-skel-name { height: 12px; width: 92px; }
    .wok-skel-prog { height: 5px; width: 48px; border-radius: 999px; }

    /* ═══ DETAIL MODAL (Flat, No Card-in-Card, Actions in Footer) ═══ */
    #wok-detail .modal-content {
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        box-shadow: 0 24px 60px -15px rgba(15, 23, 42, 0.25);
        overflow: hidden;
    }
    #wok-detail .modal-header {
        background: #ffffff;
        border-bottom: 1px solid #f1f5f9;
        padding: 18px 24px 16px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .wok-dm-head-left {
        display: flex;
        flex-direction: column;
        gap: 4px;
        min-width: 0;
    }
    .wok-dm-eyebrow {
        font-size: 10.5px;
        font-weight: 700;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: #94a3b8;
    }
    .wok-dm-title-row {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
    }
    #wok-detail-title {
        font-size: 19px;
        font-weight: 700;
        color: #0f172a;
        letter-spacing: -0.02em;
        font-variant-numeric: tabular-nums;
        margin: 0;
        line-height: 1.25;
    }
    .wok-dm-badges {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .wok-dm-head-right {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        flex-shrink: 0;
        margin-left: auto;
    }
    .wok-dm-pin-toggle {
        height: 30px;
        padding: 0 10px;
        border-radius: 7px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #475569;
        font-size: 12px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .wok-dm-pin-toggle:hover {
        background: #eff6ff;
        border-color: #bfdbfe;
        color: #1d4ed8;
    }
    .wok-dm-pin-toggle.is-pinned {
        background: #fef3c7;
        border-color: #fde68a;
        color: #b45309;
    }
    .wok-dm-pin-toggle.is-pinned:hover {
        background: #fde68a;
        color: #92400e;
    }
    #wok-detail .btn-close {
        margin: 0;
        padding: 7px;
        border-radius: 7px;
        flex-shrink: 0;
        opacity: 0.55;
        transition: background 0.15s ease, opacity 0.15s ease;
    }
    #wok-detail .btn-close:hover {
        background-color: #f1f5f9;
        opacity: 1;
    }
    #wok-detail .modal-body {
        background: #ffffff;
        padding: 0;
    }
    /* Flat metadata strip (no inner card box) */
    .wok-dm-meta-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(145px, 1fr));
        gap: 14px 20px;
        padding: 16px 24px;
        border-bottom: 1px solid #f1f5f9;
        background: #ffffff;
    }
    .wok-dm-meta-item {
        display: flex;
        flex-direction: column;
        gap: 4px;
        min-width: 0;
    }
    .wok-dm-meta-k {
        font-size: 10.5px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #94a3b8;
    }
    .wok-dm-meta-v {
        display: flex;
        align-items: center;
        gap: 7px;
        font-size: 13px;
        font-weight: 600;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .wok-dm-meta-v i { color: #94a3b8; font-size: 13px; flex-shrink: 0; }
    .wok-dm-meta-av {
        width: 22px;
        height: 22px;
        border-radius: 50%;
        background: #2563eb;
        color: #ffffff;
        font-size: 9.5px;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    /* Flat product section (no inner card box) */
    .wok-dm-items-sec {
        padding: 16px 24px 20px;
    }
    .wok-dm-sec-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 10px;
    }
    .wok-dm-sec-title {
        font-size: 12.5px;
        font-weight: 700;
        color: #334155;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
    .wok-dm-sec-count {
        font-size: 11px;
        font-weight: 600;
        color: #64748b;
        background: #f1f5f9;
        padding: 1px 8px;
        border-radius: 999px;
    }
    .wok-dm-table {
        width: 100%;
        margin: 0;
        border-collapse: collapse;
    }
    .wok-dm-table thead th {
        background: transparent;
        color: #94a3b8;
        font-size: 10.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        padding: 8px 0 10px;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
    }
    .wok-dm-table thead th + th,
    .wok-dm-table tbody td + td {
        padding-left: 14px;
    }
    .wok-dm-table tbody td {
        padding: 12px 0;
        font-size: 13px;
        color: #334155;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
    }
    .wok-dm-table tbody tr:last-child td { border-bottom: 0; }
    .wok-dm-prod-name {
        font-weight: 600;
        color: #0f172a;
        line-height: 1.35;
    }
    .wok-dm-qty {
        text-align: right;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
        font-weight: 600;
    }
    .wok-dm-qty--target { color: #334155; }
    .wok-dm-qty--done   { color: #059669; }
    .wok-dm-qty--part   { color: #d97706; }
    .wok-dm-qty--zero   { color: #94a3b8; font-weight: 500; }
    .wok-dm-prog-cell {
        width: 118px;
        text-align: right;
        white-space: nowrap;
    }
    .wok-dm-prog {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        justify-content: flex-end;
    }
    .wok-dm-prog-track {
        width: 56px;
        height: 5px;
        border-radius: 999px;
        background: #e2e8f0;
        overflow: hidden;
    }
    .wok-dm-prog-fill {
        height: 100%;
        border-radius: 999px;
        background: #2563eb;
    }
    .wok-dm-prog-fill.is-done { background: #10b981; }
    .wok-dm-prog-fill.is-part { background: #f59e0b; }
    .wok-dm-prog-pct {
        font-size: 11.5px;
        font-weight: 700;
        color: #475569;
        min-width: 32px;
        text-align: right;
        font-variant-numeric: tabular-nums;
    }
    .wok-dm-state {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        padding: 28px 16px;
        color: #64748b;
        font-size: 13px;
        font-weight: 500;
    }
    #wok-detail .modal-footer {
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
        padding: 13px 24px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
    }
    .wok-dm-footer-left,
    .wok-dm-footer-right {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
    }
    .wok-dm-footer-right {
        margin-left: auto;
    }
    .wok-dm-btn {
        height: 35px;
        padding: 0 13px;
        border-radius: 8px;
        font-size: 12.5px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        text-decoration: none;
        cursor: pointer;
        transition: all 0.15s ease;
        white-space: nowrap;
    }
    .wok-dm-btn--ghost {
        background: #ffffff;
        color: #475569;
        border: 1px solid #d1d5db;
    }
    .wok-dm-btn--ghost:hover {
        background: #f1f5f9;
        color: #0f172a;
        border-color: #cbd5e1;
    }
    .wok-dm-btn--soft {
        background: #eff6ff;
        color: #1d4ed8;
        border: 1px solid #bfdbfe;
    }
    .wok-dm-btn--soft:hover {
        background: #dbeafe;
        border-color: #93c5fd;
        color: #1e40af;
    }
    .wok-dm-btn--amber {
        background: #fffbeb;
        color: #b45309;
        border: 1px solid #fde68a;
    }
    .wok-dm-btn--amber:hover {
        background: #fef3c7;
        border-color: #fcd34d;
        color: #92400e;
    }
    .wok-dm-btn--success {
        background: #059669;
        color: #ffffff !important;
        border: 1px solid #059669;
    }
    .wok-dm-btn--success:hover {
        background: #047857;
        border-color: #047857;
    }
    .wok-dm-btn--primary {
        background: #2563eb;
        color: #ffffff !important;
        border: 1px solid #2563eb;
    }
    .wok-dm-btn--primary:hover {
        background: #1d4ed8;
        border-color: #1d4ed8;
    }
    .wok-dm-wait-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 12px;
        font-weight: 600;
        color: #b45309;
        background: #fef3c7;
        padding: 5px 10px;
        border-radius: 7px;
    }

    @media (max-width: 1150px) {
        .wok-title-sep,
        .wok-stats { display: none; }
    }
    @media (max-width: 768px) {
        .wok-header-inner,
        .wok-board-wrap { padding-left: 16px; padding-right: 16px; }
        .wok-filter-group { width: 100%; }
        .sloth-search-box,
        .wok-date-wrap { flex: 1 1 200px; width: auto; }
        .sloth-board-col { flex-basis: 300px; min-width: 290px; max-height: none; }
        .sloth-board-grid { height: auto; }
    }
</style>
@endsection

@section('content')
<div class="page-wrapper wok-page">
    <div class="content container-fluid p-0">
        <!-- Clean Light Informative Header Shell -->
        <div class="wok-header-shell">
            <!-- Row 1: Title + Live Telemetry | Avatars + Back CTA -->
            <div class="wok-header-band-top">
                <div class="wok-header-inner">
                    <div class="sloth-top-bar">
                        <div class="sloth-project-meta">
                            <div class="wok-title-stack">
                                <div class="wok-title-line">
                                    <h1 class="sloth-project-title">Work Order Production</h1>
                                    <span class="wok-live"><i></i><span>Memuat</span></span>
                                </div>
                                <div class="wok-meta-line">
                                    <span class="wok-meta-chip"><i class="fe fe-users"></i><span data-wok-pic-count>0 PIC aktif</span></span>
                                    <span class="wok-meta-dot"></span>
                                    <span class="wok-meta-chip"><i class="fe fe-clock"></i><span data-wok-updated>Menyinkronkan…</span></span>
                                </div>
                            </div>
                        </div>

                        <div class="sloth-top-right">
                            <div class="sloth-avatar-stack" title="Tim Produksi"></div>
                            <a class="sloth-btn-pill-primary" href="{{ route('productionPlanning', ['tab' => 'job']) }}">
                                <i class="fe fe-arrow-left"></i> Kembali ke Planning
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Row 2: Operational Metrics + Stacked Progress Bar -->
            <div class="wok-header-band-metrics">
                <div class="wok-header-inner">
                    <div class="wok-metrics-bar">
                        <div class="wok-stats">
                            <div class="wok-stat wok-stat--total">
                                <span class="wok-stat-head"><span class="wok-stat-dot"></span><span class="wok-stat-lbl">Total WO</span></span>
                                <span class="wok-stat-num" data-wok-stat="total">0</span>
                            </div>
                            <span class="wok-stat-sep"></span>
                            <div class="wok-stat wok-stat--inprod">
                                <span class="wok-stat-head"><span class="wok-stat-dot"></span><span class="wok-stat-lbl">In Production</span></span>
                                <span class="wok-stat-num" data-wok-stat="inprod">0</span>
                                <span class="wok-stat-pct" data-wok-pct="inprod">0%</span>
                            </div>
                            <span class="wok-stat-sep"></span>
                            <div class="wok-stat wok-stat--awaiting">
                                <span class="wok-stat-head"><span class="wok-stat-dot"></span><span class="wok-stat-lbl">Need ACC</span></span>
                                <span class="wok-stat-num" data-wok-stat="awaiting_acc">0</span>
                                <span class="wok-stat-pct" data-wok-pct="awaiting_acc">0%</span>
                            </div>
                            <span class="wok-stat-sep"></span>
                            <div class="wok-stat wok-stat--done">
                                <span class="wok-stat-head"><span class="wok-stat-dot"></span><span class="wok-stat-lbl">Completed</span></span>
                                <span class="wok-stat-num" data-wok-stat="done">0</span>
                                <span class="wok-stat-pct" data-wok-pct="done">0%</span>
                            </div>
                        </div>

                        <div class="wok-progress-summary" title="Distribusi progres Work Order pada periode terpilih">
                            <div class="wok-progress-meta">
                                <span class="wok-progress-pct" data-wok-done-pct>0%</span>
                                <span class="wok-progress-lbl">Selesai</span>
                            </div>
                            <div class="wok-progress-track">
                                <div class="wok-progress-seg wok-progress-seg--done" data-wok-bar="done" style="width:0%"></div>
                                <div class="wok-progress-seg wok-progress-seg--awaiting" data-wok-bar="awaiting_acc" style="width:0%"></div>
                                <div class="wok-progress-seg wok-progress-seg--inprod" data-wok-bar="inprod" style="width:0%"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Row 3: Search & Date Filter (Left) | Segmented Group Switcher (Right) -->
            <div class="wok-header-band-sub">
                <div class="wok-header-inner">
                    <div class="sloth-nav-tabs-bar">
                        <div class="wok-filter-group">
                            <div class="sloth-search-box">
                                <i class="fe fe-search search-icon"></i>
                                <input type="text" id="wok-search" placeholder="Cari WO, SPKP, PIC...">
                            </div>
                            <div class="wok-date-wrap">
                                <i class="fe fe-calendar"></i>
                                <input type="text" id="wok_filter_date" class="form-control" placeholder="DD-MM-YYYY — DD-MM-YYYY" readonly>
                            </div>
                        </div>

                        <div class="sloth-tabs-list" role="navigation" aria-label="Grup kolom Kanban">
                            <button type="button" class="sloth-tab-link wok-group-btn is-active" data-wok-group="status">
                                <i class="fe fe-layers"></i> Per Status
                            </button>
                            <button type="button" class="sloth-tab-link wok-group-btn" data-wok-group="pic">
                                <i class="fe fe-users"></i> Per PIC
                            </button>
                            <button type="button" class="sloth-tab-link wok-group-btn" data-wok-group="line">
                                <i class="fe fe-git-commit"></i> Per Lini
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Kolom digenerate JS (status / PIC / lini); skeleton 3 kolom saat muat awal -->
        <div class="wok-board-wrap">
            <div class="sloth-board-grid" id="wok-board" aria-busy="true" aria-label="Memuat papan Work Order">
                @foreach (['sloth-board-col--inprod' => 'In Production', 'sloth-board-col--awaiting' => 'Need ACC', 'sloth-board-col--done' => 'Completed'] as $skelCls => $skelTitle)
                <div class="sloth-board-col {{ $skelCls }}">
                    <div class="sloth-col-header-bar">
                        <div class="sloth-col-title-left">
                            <span class="sloth-col-dot-indicator"></span>
                            <h6 class="sloth-col-title-text">{{ $skelTitle }}</h6>
                            <span class="wok-skel" style="width:26px;height:14px;border-radius:4px;"></span>
                        </div>
                    </div>
                    <div class="sloth-cards-container">
                        @for ($i = 0; $i < 3; $i++)
                        <div class="wok-skel-card">
                            <div class="wok-skel-top">
                                <span class="wok-skel wok-skel-pill" style="width:78px;"></span>
                                <span class="wok-skel wok-skel-pill" style="width:84px;"></span>
                            </div>
                            <div class="wok-skel wok-skel-title"></div>
                            <div class="wok-skel wok-skel-sub"></div>
                            <div class="wok-skel-foot">
                                <div class="wok-skel-user">
                                    <span class="wok-skel wok-skel-av"></span>
                                    <span class="wok-skel wok-skel-name"></span>
                                </div>
                                <span class="wok-skel wok-skel-prog"></span>
                            </div>
                        </div>
                        @endfor
                    </div>
                </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
<div class="modal fade" id="wok-detail" tabindex="-1" aria-labelledby="wok-detail-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div class="wok-dm-head-left">
                    <span class="wok-dm-eyebrow">Work Order Detail</span>
                    <div class="wok-dm-title-row">
                        <h5 class="modal-title" id="wok-detail-title">Detail Work Order</h5>
                        <div id="wok-detail-badges" class="wok-dm-badges"></div>
                    </div>
                </div>
                <div class="wok-dm-head-right">
                    <button type="button" class="wok-dm-pin-toggle" id="wok-detail-pin" title="Sematkan ke atas kolom"></button>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
            </div>
            <div class="modal-body">
                <div id="wok-detail-summary"></div>
                <div id="wok-detail-items" class="wok-dm-items-sec" aria-live="polite"></div>
            </div>
            <div class="modal-footer">
                <div class="wok-dm-footer-left">
                    <button type="button" class="wok-dm-btn wok-dm-btn--ghost" data-bs-dismiss="modal">Tutup</button>
                    <a id="wok-detail-print" class="wok-dm-btn wok-dm-btn--ghost" target="_blank" rel="noopener">
                        <i class="fe fe-printer"></i> Print WO
                    </a>
                </div>
                <div id="wok-actions" class="wok-dm-footer-right"></div>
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
<script src="{{ asset('assets/plugins/moment/moment.min.js') }}"></script>
<script src="{{ asset('assets/plugins/daterangepicker/daterangepicker.js') }}"></script>
<script src="{{ asset('Custom_js/Backoffice/Production/WorkOrders.js') }}?v={{ time() }}"></script>
<script src="{{ asset('Custom_js/Backoffice/Production/WorkOrder_Kanban.js') }}?v={{ time() }}"></script>
@endsection
