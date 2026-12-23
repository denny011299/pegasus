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
