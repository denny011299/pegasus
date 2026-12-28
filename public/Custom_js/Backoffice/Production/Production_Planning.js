/**
 * Production Planning — list lokal dulu; form produk/satuan/staff dari sistem.
 * Layout: custom-premium-tabs + card-table + DT (tinggi tetap saat kosong).
 */
var ppTable = null;
var ppTableReady = false;
var ppFilterDateStart = null;
var ppFilterDateEnd = null;

/** Data planning dari API (page cache ringan untuk stage cards). */
var PP_DATA = [];
var PP_SKALA_OPTIONS = [];
var ppApprovePlanningId = null;
var ppWorkOrderPlanningId = null;
var ppViewPlanningId = null;
/** Cache detail terakhir di modal view (untuk konfirmasi WO + edit PIC/Skala/Armada). */
var ppViewDetailCache = null;
/** Snapshot item sebelum edit — untuk Batal. */
var ppViewAssignSnapshot = null;
var ppViewAssignEditMode = false;
var ppLoadXhr = null;

// Poll until Reverb acknowledges the channel. Keep a slower check for missed pushes.
var ppLiveStamp = null;
var ppLivePending = false;
var ppLiveXhr = null;
var ppLiveTimer = null;
var ppLiveRetry = null;
var PP_LIVE_INTERVAL_MS = 2000;
var PP_LIVE_WATCHDOG_MS = 30000;
/** Soft reload: jangan skeleton penuh (hindari “lompat” halaman). */
var ppReloadSoft = false;
var ppLiveUiPaused = false;
var ppLiveUiPauseTimer = null;

/** Histori produksi selesai. */
var ppHistoriTable = null;
var ppHistoriTableReady = false;
var ppHistoriFilterDateStart = null;
var ppHistoriFilterDateEnd = null;
var ppHistoriLoadXhr = null;

/** Job Order Slip — work_order / inprod. */
var ppJobTable = null;
var ppJobTableReady = false;
var ppJobFilterDateStart = null;
var ppJobFilterDateEnd = null;
var ppJobLoadXhr = null;

/** ACC Bahan — STB menunggu Ops/QC. */
var ppBahanTable = null;
var ppBahanTableReady = false;
var ppBahanLoadXhr = null;

/** State form Buat PP (multi-item, manual saja — shortage auto via API). */
var ppFormItems = [];
/** null = insert; number = update draft via modalAddPlanning. */
var ppEditPlanningId = null;
/** Setelah Edit draft: Batal/tutup form → buka lagi modal konfirmasi (Release). */
var ppEditReturnToViewId = null;

function ppRowDateIso(r) {
    if (r.date_iso) return r.date_iso;
    if (!r.date || typeof moment !== "function") return null;
    var m = moment(r.date, ["D MMM YYYY", "DD MMM YYYY", "YYYY-MM-DD", "DD/MM/YYYY"], true);
    return m.isValid() ? m.format("YYYY-MM-DD") : null;
}

/** Senin ISO → hari ini (Minggu Ini). */
function ppThisWeekRange() {
    return {
        start: moment().startOf("isoWeek"),
        end: moment().startOf("day"),
    };
}

/** Default bersama semua tab: awal bulan → hari ini. */
function ppThisMonthToTodayRange() {
    return {
        start: moment().startOf("month"),
        end: moment().startOf("day"),
    };
}

function ppDefaultSharedRange() {
    return ppThisMonthToTodayRange();
}

/** Paint satu input daterangepicker dari YYYY-MM-DD. */
function ppPaintDateInput($date, startYmd, endYmd) {
    if (!$date || !$date.length || typeof moment !== "function") return;
    if (!startYmd || !endYmd) {
        $date.val("");
        return;
    }
    var startM = moment(startYmd, "YYYY-MM-DD");
    var endM = moment(endYmd, "YYYY-MM-DD");
    if (!startM.isValid() || !endM.isValid()) {
        $date.val("");
        return;
    }
    $date.val(startM.format("DD-MM-YYYY") + " — " + endM.format("DD-MM-YYYY"));
    var drp = $date.data("daterangepicker");
    if (drp) {
        drp.setStartDate(startM.clone());
        drp.setEndDate(endM.clone());
    }
}

/**
 * Satu sumber kebenaran tanggal untuk Planning / Job / Histori.
 * Ganti di satu tab → semua input + state ikut.
 */
function ppSetSharedDateRange(startYmd, endYmd, opts) {
    opts = opts || {};
    ppFilterDateStart = startYmd || null;
    ppFilterDateEnd = endYmd || null;
    ppJobFilterDateStart = startYmd || null;
    ppJobFilterDateEnd = endYmd || null;
    ppHistoriFilterDateStart = startYmd || null;
    ppHistoriFilterDateEnd = endYmd || null;

    ppPaintDateInput($("#pp_filter_date"), startYmd, endYmd);
    ppPaintDateInput($("#pp_job_filter_date"), startYmd, endYmd);
    ppPaintDateInput($("#pp_bahan_filter_date"), startYmd, endYmd);
    ppPaintDateInput($("#pp_histori_filter_date"), startYmd, endYmd);

    if (opts.reload === false) return;

    if (typeof refreshPpTable === "function" && ppTable) refreshPpTable(!!opts.soft);
    if (typeof refreshPpJobTable === "function" && ppJobTable) refreshPpJobTable(!!opts.soft);
    if (typeof refreshPpBahanTable === "function" && ppBahanTable) refreshPpBahanTable(!!opts.soft);
    if (typeof refreshPpHistoriTable === "function" && ppHistoriTable) {
        refreshPpHistoriTable(!!opts.soft);
    }
    if (typeof refreshPpStageMiniTables === "function") {
        window._ppStageMiniLoaded = false;
        refreshPpStageMiniTables();
    }
    if (typeof ppSyncJobViewUrl === "function" && ppJobTabIsActive && ppJobTabIsActive()) {
        ppSyncJobViewUrl();
    } else if (typeof ppReplacePageUrl === "function") {
        ppReplacePageUrl();
    }
}

function ppApplyDefaultSharedDate(opts) {
    var w = ppDefaultSharedRange();
    ppSetSharedDateRange(
        w.start.format("YYYY-MM-DD"),
        w.end.format("YYYY-MM-DD"),
        opts || {}
    );
}

function ppApplyWeekToDateInput($date, onStart, onEnd) {
    if (!$date || !$date.length || typeof moment !== "function") return;
    var w = ppThisWeekRange();
    onStart(w.start.format("YYYY-MM-DD"));
    onEnd(w.end.format("YYYY-MM-DD"));
    ppPaintDateInput($date, w.start.format("YYYY-MM-DD"), w.end.format("YYYY-MM-DD"));
}

function ppApplyMonthToDateInput($date, onStart, onEnd) {
    if (!$date || !$date.length || typeof moment !== "function") return;
    var w = ppThisMonthToTodayRange();
    onStart(w.start.format("YYYY-MM-DD"));
    onEnd(w.end.format("YYYY-MM-DD"));
    ppPaintDateInput($date, w.start.format("YYYY-MM-DD"), w.end.format("YYYY-MM-DD"));
}

function clearPpDateFilter() {
    ppApplyDefaultSharedDate({ reload: false });
}

/** Ranges + locale daterangepicker — sama di semua tab. */
function ppDatePickerRanges() {
    return {
        "Hari Ini": [moment().startOf("day"), moment().startOf("day")],
        Kemarin: [
            moment().subtract(1, "days").startOf("day"),
            moment().subtract(1, "days").startOf("day"),
        ],
        "Minggu Ini": [moment().startOf("isoWeek"), moment().startOf("day")],
        "7 Hari Terakhir": [
            moment().subtract(6, "days").startOf("day"),
            moment().startOf("day"),
        ],
        "Bulan Ini": [moment().startOf("month"), moment().startOf("day")],
        "Bulan Lalu": [
            moment().subtract(1, "month").startOf("month"),
            moment().subtract(1, "month").endOf("month"),
        ],
    };
}

function ppDatePickerLocale() {
    return {
        format: "DD-MM-YYYY",
        separator: " — ",
        applyLabel: "Terapkan",
        cancelLabel: "Reset",
        fromLabel: "Dari",
        toLabel: "Sampai",
        customRangeLabel: "Kustom",
        daysOfWeek: ["Mg", "Sn", "Sl", "Rb", "Km", "Jm", "Sb"],
        monthNames: [
            "Januari", "Februari", "Maret", "April", "Mei", "Juni",
            "Juli", "Agustus", "September", "Oktober", "November", "Desember",
        ],
        firstDay: 1,
    };
}

function ppBindSharedDatePicker($date) {
    if (!$date || !$date.length) return;
    if (typeof $date.daterangepicker !== "function" || typeof moment !== "function") return;

    var hasState = !!(ppFilterDateStart && ppFilterDateEnd);
    if (!hasState) {
        var def = ppDefaultSharedRange();
        ppFilterDateStart = def.start.format("YYYY-MM-DD");
        ppFilterDateEnd = def.end.format("YYYY-MM-DD");
        ppJobFilterDateStart = ppFilterDateStart;
        ppJobFilterDateEnd = ppFilterDateEnd;
        ppHistoriFilterDateStart = ppFilterDateStart;
        ppHistoriFilterDateEnd = ppFilterDateEnd;
    }
    var startM = moment(ppFilterDateStart, "YYYY-MM-DD");
    var endM = moment(ppFilterDateEnd, "YYYY-MM-DD");
    if (!startM.isValid() || !endM.isValid()) {
        var m = ppDefaultSharedRange();
        startM = m.start;
        endM = m.end;
        ppSetSharedDateRange(
            startM.format("YYYY-MM-DD"),
            endM.format("YYYY-MM-DD"),
            { reload: false }
        );
    }

    $date.daterangepicker({
        autoUpdateInput: false,
        autoApply: false,
        alwaysShowCalendars: true,
        showDropdowns: true,
        startDate: startM,
        endDate: endM,
        locale: ppDatePickerLocale(),
        ranges: ppDatePickerRanges(),
    });

    $date.off(
        "apply.daterangepicker.ppShared cancel.daterangepicker.ppShared show.daterangepicker.ppShared hide.daterangepicker.ppShared"
    );
    // Plugin ini: klik preset (Hari Ini, dll) → clickApply → hide dulu → baru apply.
    // Jangan setStart/End di hide (itu menimpa tanggal baru sebelum apply kebaca).
    $date.on("apply.daterangepicker.ppShared", function (ev, picker) {
        ppSetSharedDateRange(
            picker.startDate.format("YYYY-MM-DD"),
            picker.endDate.format("YYYY-MM-DD"),
            { soft: true }
        );
    });
    $date.on("cancel.daterangepicker.ppShared", function () {
        ppApplyDefaultSharedDate({ soft: true });
    });
    // Sync display saat buka saja (bukan saat hide).
    $date.on("show.daterangepicker.ppShared", function () {
        ppPaintDateInput($date, ppFilterDateStart, ppFilterDateEnd);
    });

    ppPaintDateInput($date, ppFilterDateStart, ppFilterDateEnd);
}

function getPpFilterState() {
    return {
        status: $("#pp_filter_status").length
            ? $("#pp_filter_status").val() || ""
            : "",
        search: $("#pp_filter_search").length
            ? String($("#pp_filter_search").val() || "").trim()
            : "",
        dateFrom: ppFilterDateStart
            ? typeof ppFilterDateStart === "string"
                ? ppFilterDateStart
                : ppFilterDateStart.format("YYYY-MM-DD")
            : "",
        dateTo: ppFilterDateEnd
            ? typeof ppFilterDateEnd === "string"
                ? ppFilterDateEnd
                : ppFilterDateEnd.format("YYYY-MM-DD")
            : "",
    };
}

/** Kode di atas, tanggal di bawah — hemat 1 kolom. */
function ppDateCodeHtml(code, dateTxt) {
    return (
        '<div class="pp-date-code">' +
        '<span class="pp-cell-text pp-cell-code">' +
        $("<div>").text(code || "—").html() +
        "</span>" +
        '<span class="pp-cell-date">' +
        $("<div>").text(dateTxt || "—").html() +
        "</span>" +
        "</div>"
    );
}

/** Tab aktif dari nav-link — jangan andalkan .show di pane (BS fade bisa nyangkut). */
function ppActiveMainTab() {
    var $btn = $("#pp-main-tabs .nav-link.active").first();
    if (!$btn.length) return "planning";
    var t = String($btn.attr("data-bs-target") || $btn.attr("id") || "");
    if (t.indexOf("job") !== -1) return "job";
    if (t.indexOf("bahan") !== -1) return "bahan";
    if (t.indexOf("histori") !== -1) return "histori";
    return "planning";
}

function buildPpQueryString() {
    var q = new URLSearchParams();
    // Tanggal selalu shared (satu value untuk semua tab).
    if (ppFilterDateStart && ppFilterDateEnd) {
        q.set("date_from", ppFilterDateStart);
        q.set("date_to", ppFilterDateEnd);
    }
    var tab = ppActiveMainTab();
    if (tab === "job") {
        q.set("tab", "job");
        var st = $("#pp_job_filter_status").val() || "";
        q.set("status", st);
        var jq = String($("#pp_job_filter_product").val() || "").trim();
        if (jq) q.set("q", jq);
        var jsid = $("#pp_job_filter_supervisor").val();
        if (jsid) q.set("pic_staff_id", jsid);
    } else if (tab === "bahan") {
        q.set("tab", "bahan");
        var bst = $("#pp_bahan_filter_stage").val() || "";
        if (bst) q.set("status", bst);
        var bwo = $("#pp_bahan_filter_wo").val();
        if (bwo) q.set("wo_id", bwo);
        var bpic = $("#pp_bahan_filter_pic").val();
        if (bpic) q.set("pic_staff_id", bpic);
    } else if (tab === "histori") {
        q.set("tab", "histori");
        var hq = String($("#pp_histori_filter_product").val() || "").trim();
        if (hq) q.set("q", hq);
        var hsid = $("#pp_histori_filter_supervisor").val();
        if (hsid) q.set("pic_staff_id", hsid);
    } else {
        // Default: Daftar Planning
        q.set("tab", "planning");
        var f = getPpFilterState();
        q.set("status", f.status || "");
        if (f.search) q.set("q", f.search);
    }
    return q.toString();
}

/** URL halaman yang sedang dibuka (normal tetap normal; view tetap view). */
function buildPpPageUrl() {
    var base =
        typeof window.ppPageBaseUrl === "string" && window.ppPageBaseUrl
            ? window.ppPageBaseUrl
            : "/productionPlanning";
    var qs = buildPpQueryString();
    return qs ? base + "?" + qs : base;
}

/** URL mode View fullscreen — hanya untuk window.open tab baru. */
function buildPpViewUrl() {
    var base =
        typeof window.ppViewBaseUrl === "string" && window.ppViewBaseUrl
            ? window.ppViewBaseUrl
            : "/productionPlanning/view";
    var qs = buildPpQueryString();
    return qs ? base + "?" + qs : base;
}

/** Sync query ke address bar tanpa pindah mode (jangan rewrite ke /view). */
function ppReplacePageUrl() {
    try {
        if (window.history && window.history.replaceState) {
            window.history.replaceState({}, "", buildPpPageUrl());
        }
    } catch (e) { /* ignore */ }
}

/** Baca query string View ke kontrol filter (id Select2, bukan label teks). */
function applyPpFiltersFromUrl() {
    var p = new URLSearchParams(window.location.search || "");
    if (!p.toString()) return;

    var tab = p.get("tab");
    var df = p.get("date_from");
    var dt = p.get("date_to");
    var sid = p.get("pic_staff_id");
    var status = p.has("status") ? p.get("status") : "";
    var q = p.get("q");

    // Tanggal URL → shared ke semua tab.
    if (df && dt && typeof moment === "function") {
        var start = moment(df, "YYYY-MM-DD", true);
        var end = moment(dt, "YYYY-MM-DD", true);
        if (start.isValid() && end.isValid()) {
            ppSetSharedDateRange(
                start.format("YYYY-MM-DD"),
                end.format("YYYY-MM-DD"),
                { reload: false }
            );
        }
    }

    if (tab === "job") {
        if ($("#pp_job_filter_status").length) {
            $("#pp_job_filter_status").val(status);
        }
        if (q && $("#pp_job_filter_product").length) {
            $("#pp_job_filter_product").val(q);
        }
        if (sid && $("#pp_job_filter_supervisor").length) {
            ppEnsureSelect2Value("#pp_job_filter_supervisor", sid, p.get("pic_label") || sid);
        }
    } else if (tab === "bahan") {
        if ($("#pp_bahan_filter_stage").length && status) {
            $("#pp_bahan_filter_stage").val(status);
        }
        var woid = p.get("wo_id");
        if (woid && $("#pp_bahan_filter_wo").length) {
            ppEnsureSelect2Value("#pp_bahan_filter_wo", woid, p.get("wo_label") || woid);
        }
        if (sid && $("#pp_bahan_filter_pic").length) {
            ppEnsureSelect2Value("#pp_bahan_filter_pic", sid, p.get("pic_label") || sid);
        }
    } else if (tab === "histori") {
        if (q && $("#pp_histori_filter_product").length) {
            $("#pp_histori_filter_product").val(q);
        }
        if (sid && $("#pp_histori_filter_supervisor").length) {
            ppEnsureSelect2Value("#pp_histori_filter_supervisor", sid, p.get("pic_label") || sid);
        }
    } else {
        if ($("#pp_filter_status").length) {
            $("#pp_filter_status").val(status);
        }
        if (q && $("#pp_filter_search").length) {
            $("#pp_filter_search").val(q);
        }
    }
}

/** Select2: pastikan option ada sebelum set value (fullscreen URL restore). */
function ppEnsureSelect2Value(sel, id, text) {
    var $el = $(sel);
    if (!$el.length || !id) return;
    if ($el.find('option[value="' + String(id).replace(/"/g, '\\"') + '"]').length === 0) {
        var opt = new Option(text || String(id), String(id), true, true);
        $el.append(opt);
    }
    $el.val(String(id)).trigger("change");
}

function ppInitials(name) {
    if (!name) return "—";
    var parts = name.trim().split(/\s+/);
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return name.slice(0, 2).toUpperCase();
}

function ppStatusBadge(status) {
    var map = {
        draft: { cls: "draft", label: "Draft" },
        released: { cls: "released", label: "Released to Production" },
        work_order: { cls: "work_order", label: "Work Order" },
        inprod: { cls: "inprod", label: "In Production" },
        done: { cls: "done", label: "Completed" },
    };
    var s = map[status] || map.draft;
    return '<span class="pp-status ' + s.cls + '">' + s.label + "</span>";
}

/** Badge progress WO: hijau = semua selesai, kuning = masih jalan, abu = belum ada WO. */
function ppWoProgressBadge(r) {
    var total = Number((r && r.wo_total) || 0);
    if (!total) {
        return '<span class="text-muted small">—</span>';
    }
    var done = Number((r && r.wo_done) || 0);
    var allDone = done >= total;
    var bg = allDone ? "#dcfce7" : "#fef9c3";
    var fg = allDone ? "#166534" : "#854d0e";
    var bd = allDone ? "#bbf7d0" : "#fde68a";
    return (
        '<span class="badge" style="background:' +
        bg +
        ";color:" +
        fg +
        ";border:1px solid " +
        bd +
        ';padding:5px 10px;border-radius:20px;font-weight:600;font-size:11px;white-space:nowrap;" title="Work Order selesai / total">' +
        done +
        "/" +
        total +
        " WO</span>"
    );
}

/** Kolom Sumber: PMO = Form Kekurangan (API), IPM = buat manual di ERP. */
function ppSourceBadge(r) {
    var fromPmo = !!r.from_shipment || !!r.shipment_shortage_document_id;
    if (fromPmo) {
        return (
            '<span class="badge" style="background:#fef3c7;color:#b45309;border:1px solid #fde68a;padding:5px 10px;border-radius:20px;font-weight:600;font-size:11px;" title="Dari Form Kekurangan Pengiriman (API PMO)">' +
            '<i class="fe fe-alert-triangle me-1"></i>PMO</span>'
        );
    }
    return (
        '<span class="badge" style="background:#f1f5f9;color:#475569;border:1px solid #e2e8f0;padding:5px 10px;border-radius:20px;font-weight:600;font-size:11px;" title="Dibuat manual di IPM">' +
        "IPM</span>"
    );
}

function ppPlaceholderImg() {
    return (
        "data:image/svg+xml," +
        encodeURIComponent(
            '<svg xmlns="http://www.w3.org/2000/svg" width="36" height="36" viewBox="0 0 36 36"><rect fill="#f1f5f9" width="36" height="36" rx="8"/><path d="M12 25l4-5 3 3 5-7 5 9H12z" fill="#cbd5e1"/><circle cx="16" cy="14" r="2.5" fill="#94a3b8"/></svg>'
        )
    );
}

function ppFormatNumber(n) {
    return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ".");
}

/** Qty + satuan font sama; multi satuan ditumpuk (pola stok). */
function ppQtyUnitHtml(r) {
    var lines = Array.isArray(r.qty_by_unit) ? r.qty_by_unit : null;
    if (!lines || !lines.length) {
        lines = [{ qty: r.qty, unit: r.unit && r.unit !== "multi" ? r.unit : "—" }];
    }
    return lines
        .map(function (line) {
            return (
                '<div class="pp-qty-line">' +
                '<span class="pp-qty-num">' +
                ppFormatNumber(line.qty) +
                "</span>" +
                '<span class="pp-qty-unit">' +
                $("<div>").text(line.unit || "—").html() +
                "</span></div>"
            );
        })
        .join("");
}

function ppItemCountHtml(r) {
    var n = Number(r.item_count);
    if (!n || n < 1) {
        n = r.items && r.items.length ? r.items.length : 1;
    }
    return (
        '<span class="pp-item-count">' +
        ppFormatNumber(n) +
        " Item</span>"
    );
}

function showPpSkeleton() {
    var $wrap = $("#tablePpPlanning-wrap");
    if (!ppTableReady || !ppTable) {
        $wrap.removeClass("dt-ready is-loading").addClass("dt-pending");
    } else {
        $wrap.removeClass("dt-pending").addClass("dt-ready is-loading");
    }
}

function hidePpSkeleton() {
    ppTableReady = true;
    $("#tablePpPlanning-wrap")
        .removeClass("dt-pending is-loading")
        .addClass("dt-ready");
}

/** Satu tombol cetak SPK (Surat Perintah Kerja) — level planning, bukan WO. */
function ppSpkPrintIcon(r) {
    var status = r.status || r.pp_status;
    if (["released", "work_order", "inprod", "done"].indexOf(status) === -1) {
        return "";
    }
    var id = Number(r.production_planning_id || 0);
    if (!id) return "";
    return (
        '<a href="/printProductionPlanning/' +
        id +
            '" target="_blank" rel="noopener" class="btn-action-icon" title="Cetak Surat Perintah Kerja">' +
        '<i class="fe fe-printer"></i></a>'
    );
}

function ppWorkOrderPrintIcons(r) {
    // Alias lama → hanya SPK (jangan cetak WO di daftar planning)
    return ppSpkPrintIcon(r);
}

function ppSkalaOptionLabel(sk) {
    var code = String((sk && sk.code) || "").trim();
    var name = String((sk && sk.name) || "").trim();
    if (code && name) return code + " | " + name;
    if (sk && sk.label) return String(sk.label);
    return code || name || "—";
}

function mapPpRows(rows) {
    return rows.map(function (r) {
        return {
            code:
                '<span class="pp-cell-text pp-cell-code">' +
                $("<div>").text(r.code).html() +
                "</span>",
            date:
                '<span class="pp-cell-text">' +
                $("<div>").text(r.date).html() +
                "</span>",
            // date_code hanya untuk stage card mini (bukan tabel utama)
            date_code: ppDateCodeHtml(r.code, r.date),
            product_html: ppItemCountHtml(r),
            qty: ppQtyUnitHtml(r),
            status_html: ppStatusBadge(r.status),
            wo_html: ppWoProgressBadge(r),
            source_html: ppSourceBadge(r),
            created_by:
                '<span class="pp-cell-text">' +
                $("<div>").text(r.created_by).html() +
                "</span>",
            action: (function () {
                var id = r.production_planning_id || "";
                var st = r.status || r.pp_status || "";
                var prints =
                    st === "released" || st === "inprod" || st === "work_order" || st === "done"
                        ? ppWorkOrderPrintIcons(r)
                        : "";
                var canDelete = !!r.can_delete;
                var fromShip = !!r.from_shipment || !!r.shipment_shortage_document_id;
                var delTitle = canDelete
                    ? "Hapus Planning"
                    : fromShip
                      ? "Tidak dapat dihapus: dari Form Kekurangan Pengiriman"
                      : "Tidak dapat dihapus";
                var delBtn = canDelete
                    ? '<a href="javascript:void(0);" class="btn-action-icon btn_delete btn-pp-delete" data-id="' +
                      id +
                      '" data-code="' +
                      $("<div>").text(r.code || "").html() +
                      '" title="' +
                      delTitle +
                      '"><i class="fe fe-trash-2"></i></a>'
                    : '<a href="javascript:void(0);" class="btn-action-icon btn_delete btn-pp-delete is-disabled" aria-disabled="true" tabindex="-1" title="' +
                      delTitle +
                      '"><i class="fe fe-trash-2"></i></a>';
                return (
                    '<div class="d-flex align-items-center justify-content-center gap-1">' +
                    '<button type="button" class="btn-action-icon btn-pp-view" data-id="' +
                    id +
                    '" data-status="' +
                    $("<div>").text(st).html() +
                    '" data-code="' +
                    $("<div>").text(r.code || r.pp_number || "").html() +
                    '" data-date="' +
                    $("<div>").text(r.date || "").html() +
                    '" title="Lihat Detail"><i class="fe fe-eye"></i></button>' +
                    prints +
                    delBtn +
                    "</div>"
                );
            })(),
        };
    });
}

/** Update badge tab (partial OK). Badge = jumlah hasil filter tabel tab itu. */
function applyPpTabBadges(tabs) {
    if (!tabs) return;
    Object.keys(tabs).forEach(function (key) {
        if (tabs[key] == null) return;
        var n = Number(tabs[key] || 0);
        var $b = $('[data-pp-tab-badge="' + key + '"]');
        if (!$b.length) return;
        $b.removeClass("is-pending");
        $b.text(n > 99 ? "99+" : String(n));
        $b.toggleClass("is-empty", n <= 0);
    });
}

/** Pause singkat hanya saat ketik/ fokus filter atau klik aksi baris (bukan hover tabel). */
function ppBindLiveUiPause() {
    $(document)
        .off(".ppLivePause")
        .on(
            "focusin.ppLivePause input.ppLivePause",
            ".pp-filter-box input, .pp-filter-box select, .pp-filter-box textarea",
            function () {
                ppLiveUiPaused = true;
                if (ppLiveUiPauseTimer) clearTimeout(ppLiveUiPauseTimer);
            }
        )
        .on(
            "focusout.ppLivePause",
            ".pp-filter-box input, .pp-filter-box select, .pp-filter-box textarea",
            function () {
                if (ppLiveUiPauseTimer) clearTimeout(ppLiveUiPauseTimer);
                ppLiveUiPauseTimer = setTimeout(function () {
                    ppLiveUiPaused = false;
                    ppLiveUiPauseTimer = null;
                    ppFlushLiveReload();
                }, 600);
            }
        )
        .on(
            "mousedown.ppLivePause click.ppLivePause",
            ".btn-action-icon, .dataTables_paginate a, .dataTables_length select",
            function () {
                ppLiveUiPaused = true;
                if (ppLiveUiPauseTimer) clearTimeout(ppLiveUiPauseTimer);
                ppLiveUiPauseTimer = setTimeout(function () {
                    ppLiveUiPaused = false;
                    ppLiveUiPauseTimer = null;
                    ppFlushLiveReload();
                }, 1200);
            }
        );
}

/** Pause hanya gangguan nyata — jangan block karena user lagi lihat/hover tabel. */
function ppLiveBusyUi() {
    if (document.hidden) return true;
    if (ppLiveUiPaused) return true;
    if ($(".modal.show").length) return true;
    if ($(".select2-container--open").length) return true;
    if ($(".pp-filter-dd.is-open").length) return true;
    if ($(".daterangepicker:visible").length) return true;
    if (typeof woBusy !== "undefined" && woBusy) return true;
    return false;
}

function ppQueueLiveReload(delay) {
    ppLivePending = true;
    if (!ppLiveRetry) ppLiveRetry = setTimeout(ppFlushLiveReload, delay || 150);
}

function ppFlushLiveReload() {
    clearTimeout(ppLiveRetry);
    ppLiveRetry = null;
    if (!ppLivePending || document.hidden) return;
    // Wait for the current draw, rather than canceling pagination or an in-flight filter.
    var busy = [ppLoadXhr, ppJobLoadXhr, ppBahanLoadXhr, ppHistoriLoadXhr, _ppStageXhr]
        .some(function (xhr) { return xhr && xhr.readyState > 0 && xhr.readyState < 4; });
    if (busy || ppLiveBusyUi()) {
        ppQueueLiveReload(400);
        return;
    }
    ppLivePending = false;
    // The planning response owns the date-filtered KPIs. Other tabs own their
    // own filtered badges once initialized. Unopened tables stay lazy.
    refreshPpTable(true);
    if (ppJobTable) refreshPpJobTable(true);
    if (ppBahanTable) refreshPpBahanTable(true);
    if (ppHistoriTable) refreshPpHistoriTable(true);
}

function ppLiveTick() {
    if (document.hidden || (ppLiveXhr && ppLiveXhr.readyState !== 4)) return;
    ppLiveXhr = $.ajax({
        url: "/getProductionPlanningLive",
        method: "get",
        dataType: "json",
        timeout: 10000,
        cache: false,
        success: function (res) {
            if (!res || !res.stamp) return;
            if (ppLiveStamp !== res.stamp) ppQueueLiveReload();
            ppLiveStamp = res.stamp;
        },
    });
}

function ppSetLiveConnection(ready) {
    clearInterval(ppLiveTimer);
    ppLiveTimer = setInterval(ppLiveTick, ready ? PP_LIVE_WATCHDOG_MS : PP_LIVE_INTERVAL_MS);
    // Reconcile changes made during connection setup or disconnection.
    if (ready) ppQueueLiveReload();
    else ppLiveTick();
}

function startPpLive() {
    if (ppLiveTimer) return;
    ppBindLiveUiPause();
    ppSetLiveConnection(false);
    var wh = Number(window.PEGASUS_WAREHOUSE_ID) || 0;
    if (window.PpLive && wh) {
        window.PpLive.subscribe(wh, function () { ppQueueLiveReload(); }, ppSetLiveConnection);
    }
    $(document).on("hidden.bs.modal.ppLive select2:close.ppLive hide.daterangepicker.ppLive", function () {
        if (ppLivePending) ppQueueLiveReload();
    });
    document.addEventListener("visibilitychange", function () {
        if (!document.hidden) ppQueueLiveReload();
    });
    window.addEventListener("online", function () { ppQueueLiveReload(); });
}

function applyPpCounts(counts) {
    if (!counts) return;
    $("#pp-summary-cards").removeClass("is-loading");
    $('[data-pp-sum="draft"]').text(ppFormatNumber(counts.draft || 0));
    $('[data-pp-sum="released"]').text(ppFormatNumber(counts.released || 0));
    var woKpi =
        counts.wo_active != null
            ? counts.wo_active
            : (counts.work_order || 0) + (counts.inprod || 0);
    $('[data-pp-sum="work_order"]').text(ppFormatNumber(woKpi));
    $('[data-pp-sum="inprod"]').text(ppFormatNumber(counts.inprod || 0));
    $('[data-pp-sum="done"]').text(ppFormatNumber(counts.done || 0));
    $('[data-pp-sum="rekomendasi"]').text(
        ppFormatNumber(
            (counts.draft || 0) +
                (counts.released || 0) +
                (counts.work_order || 0) +
                (counts.inprod || 0) +
                (counts.done || 0)
        )
    );

}

function getPpListExtraParams(stage) {
    var param = { stage: stage || "planning" };
    if (stage === "planning") {
        var f = getPpFilterState();
        if (f.status) param.pp_status = f.status;
        if (f.dateFrom) param.date_from = f.dateFrom;
        if (f.dateTo) param.date_to = f.dateTo;
        if (f.search) param.q = f.search;
    } else if (stage === "job") {
        var st = $("#pp_job_filter_status").val() || "";
        if (st) param.pp_status = st;
        if (ppJobFilterDateStart) param.date_from = ppJobFilterDateStart;
        if (ppJobFilterDateEnd) param.date_to = ppJobFilterDateEnd;
        var jq = String($("#pp_job_filter_product").val() || "").trim();
        if (jq) param.q = jq;
        var $spv = $("#pp_job_filter_supervisor");
        if ($spv.length && $spv.val()) param.pic_staff_id = $spv.val();
    } else if (stage === "histori") {
        if (ppHistoriFilterDateStart) param.date_from = ppHistoriFilterDateStart;
        if (ppHistoriFilterDateEnd) param.date_to = ppHistoriFilterDateEnd;
        var hq = String($("#pp_histori_filter_product").val() || "").trim();
        if (hq) param.q = hq;
        var $hs = $("#pp_histori_filter_supervisor");
        if ($hs.length && $hs.val()) param.pic_staff_id = $hs.val();
    }
    return param;
}

/** Soft reload: tetap di halaman yang sama; JANGAN is-loading (itu pointer-events:none). */
function ppDtSoftReload(table) {
    if (!table) return;
    var page = 0;
    try {
        page = table.page();
    } catch (e) {
        page = 0;
    }
    ppReloadSoft = true;
    table.ajax.reload(function () {
        ppReloadSoft = false;
        try {
            var info = table.page.info();
            if (info && info.pages > 0 && page > 0) {
                var target = Math.min(page, info.pages - 1);
                if (info.page !== target) {
                    table.page(target).draw(false);
                }
            }
        } catch (e2) { /* ignore */ }
    }, false);
}

function refreshPpTable(soft) {
    if (!ppTable) return;
    // Soft/hard: stage board harus ikut mirror daftar Planning
    window._ppStageMiniLoaded = false;
    if (soft) {
        // Soft: tanpa skeleton / is-loading agar tombol aksi tetap bisa diklik
        $("#tablePpPlanning-wrap").removeClass("dt-pending is-loading").addClass("dt-ready");
        ppDtSoftReload(ppTable);
        // Soft reload tidak selalu lewat gate ajax success → sync stage langsung
        refreshPpStageMiniTables();
        return;
    }
        showPpSkeleton();
        ppTable.ajax.reload(null, false);
}

function refreshPpJobTable(soft) {
    if (!$("#tablePpJob").length || !ppJobTable) return;
    if (soft) {
        $("#tablePpJob-wrap").removeClass("dt-pending is-loading").addClass("dt-ready");
        ppDtSoftReload(ppJobTable);
        return;
    }
        showPpJobSkeleton();
        ppJobTable.ajax.reload(null, false);
}

function refreshPpHistoriTable(soft) {
    if (!$("#tablePpHistori").length || !ppHistoriTable) return;
    if (soft) {
        $("#tablePpHistori-wrap").removeClass("dt-pending is-loading").addClass("dt-ready");
        ppDtSoftReload(ppHistoriTable);
        return;
    }
        showPpHistoriSkeleton();
        ppHistoriTable.ajax.reload(null, false);
    }

/** Debounce biar soft+live+list tidak hajar API stage berkali-kali. */
var _ppStageRefreshTimer = null;
var _ppStageXhr = null;
var _ppStageFilterKey = "";

function ppStageFilterKey() {
    var f = typeof getPpFilterState === "function" ? getPpFilterState() : {};
    return [f.dateFrom || "", f.dateTo || ""].join("|");
}

function refreshPpStageMiniTables(force) {
    if (!document.getElementById("pp-stage-tables")) return;
    var key = ppStageFilterKey();
    // Skip jika filter sama + sudah loaded / masih fetch (hindari double first-load)
    if (
        !force &&
        key === _ppStageFilterKey &&
        (window._ppStageMiniLoaded || (_ppStageXhr && _ppStageXhr.readyState !== 4))
    ) {
        return;
    }
    if (_ppStageRefreshTimer) clearTimeout(_ppStageRefreshTimer);
    _ppStageRefreshTimer = setTimeout(ppFetchStageMiniTables, 80);
}

function ppFetchStageMiniTables() {
    _ppStageRefreshTimer = null;
    // Satu request untuk 4 kartu stage; filter = filter Planning (mirror daftar).
    var f = typeof getPpFilterState === "function" ? getPpFilterState() : {};
    var key = ppStageFilterKey();
    if (_ppStageXhr && _ppStageXhr.readyState !== 4) {
        try {
            _ppStageXhr.abort();
        } catch (e) { /* ignore */ }
    }
    _ppStageXhr = $.ajax({
        timeout: 30000,
        url: "/getProductionPlanningStageCards",
        method: "get",
        cache: false,
        data: {
            date_from: f.dateFrom || "",
            date_to: f.dateTo || "",
        },
        success: function (res) {
            var cards = (res && res.cards) || {};
    var specs = [
        { status: "released", table: "tablePpReleased", wrap: "tablePpReleased-wrap", count: "countPpReleased" },
        { status: "work_order", table: "tablePpWorkOrder", wrap: "tablePpWorkOrder-wrap", count: "countPpWorkOrder" },
        { status: "inprod", table: "tablePpProduksi", wrap: "tablePpProduksi-wrap", count: "countPpProduksi" },
        { status: "done", table: "tablePpSelesai", wrap: "tablePpSelesai-wrap", count: "countPpSelesai" },
    ];
    specs.forEach(function (s) {
                var card = cards[s.status] || {};
                var rows = Array.isArray(card.data) ? card.data : [];
                try {
                    initPpStageTable(s.table, s.wrap, rows);
                    $("#" + s.count).text((card.total != null ? card.total : rows.length) + " Data");
                } catch (e) {
                    console.warn("stage card", s.status, e);
                    $("#" + s.wrap)
                        .removeClass("dt-pending is-loading")
                        .addClass("dt-ready");
                    $("#" + s.count).text("0 Data");
                }
            });
            _ppStageFilterKey = key;
            window._ppStageMiniLoaded = true;
        },
        error: function (err) {
            if (err && err.statusText === "abort") return;
            if (!err.status || err.status >= 500) ppQueueLiveReload(5000);
            [
                "tablePpReleased-wrap",
                "tablePpWorkOrder-wrap",
                "tablePpProduksi-wrap",
                "tablePpSelesai-wrap",
            ].forEach(function (id) {
                $("#" + id)
                    .removeClass("dt-pending is-loading")
                    .addClass("dt-ready");
            });
        },
        complete: function () {
            _ppStageXhr = null;
        },
    });
}

function refreshPpStageTablesFromData() {
    refreshPpStageMiniTables();
}

var _ppOmniSearchTimer = null;
function inisialisasiPpFilters() {
    $(document)
        .off("change.ppFilter", "#pp_filter_status")
        .on("change.ppFilter", "#pp_filter_status", function () {
            refreshPpTable();
            ppReplacePageUrl();
        });

    $(document)
        .off("input.ppOmniSearch", "#pp_filter_search")
        .on("input.ppOmniSearch", "#pp_filter_search", function () {
            if (_ppOmniSearchTimer) clearTimeout(_ppOmniSearchTimer);
            _ppOmniSearchTimer = setTimeout(function () {
                refreshPpTable(true);
                ppReplacePageUrl();
            }, 350);
        });
}

function inisialisasiPp() {
    inisialisasiPpFilters();
    initPpDateFilter();

    // Filter URL dulu — supaya request pertama DataTables sudah benar (tanpa ajax.reload 2×).
    applyPpFiltersFromUrl();
    if (!$("#pp_filter_status").val() && $("#pp_filter_status").length) {
        $("#pp_filter_status").val("");
    }

    showPpSkeleton();
    if ($.fn.DataTable.isDataTable("#tablePpPlanning")) {
        $("#tablePpPlanning").DataTable().destroy();
    }
    ppTable = $("#tablePpPlanning").DataTable({
        serverSide: true,
        processing: true,
        deferRender: true,
        paging: true,
        pageLength: 5,
        lengthMenu: [5, 10, 25, 50, 100],
        searching: false,
        info: true,
        order: [[0, "desc"]],
        orderMulti: false,
        sDom: "fBtlpi",
        language: {
            processing:
                '<div><span class="spinner-border spinner-border-sm me-2"></span>Memuat...</div>',
            emptyTable:
                '<div class="pp-empty-state"><span class="pp-empty-icon"><i class="fe fe-inbox"></i></span><div class="pp-empty-title">Belum ada Production Planning</div><p class="pp-empty-desc">Buat planning manual, terima dari Form Kekurangan (API), atau ubah filter tanggal yang dipilih.</p></div>',
            zeroRecords:
                '<div class="pp-empty-state"><span class="pp-empty-icon pp-empty-icon--muted"><i class="fe fe-search"></i></span><div class="pp-empty-title">Tidak ada data yang cocok</div><p class="pp-empty-desc">Coba ubah kata kunci pencarian, status, atau rentang tanggal.</p></div>',
            sLengthMenu: "_MENU_",
            lengthMenu: "Tampilkan _MENU_ data",
            info: "_START_ - _END_ of _TOTAL_ items",
            infoEmpty: "Menampilkan 0 data",
            paginate: {
                next: ' <i class=" fa fa-angle-right"></i>',
                previous: '<i class="fa fa-angle-left"></i> ',
            },
        },
        ajax: function (dtData, callback) {
            if (ppLoadXhr && ppLoadXhr.readyState !== 4) ppLoadXhr.abort();
            if (!ppReloadSoft) showPpSkeleton();
            var extra = getPpListExtraParams("planning");
            var payload = $.extend({}, dtData, extra);
            // Omni search → DataTables search.value (backend DataTableParams)
            payload.search = $.extend({}, dtData.search || {}, {
                value: extra.q || "",
            });
            delete payload.q;
            ppLoadXhr = $.ajax({
                timeout: 30000,
                url: "/getProductionPlanning",
                method: "get",
                data: payload,
                success: function (json) {
                    applyPpCounts(json.counts);
                    var badges = { planning: json.recordsFiltered || 0 };
                    if (json.tabs) {
                        if (!ppJobTable) badges.job = json.tabs.job;
                        if (!ppHistoriTable) badges.histori = json.tabs.histori;
                        if (!ppBahanTable) badges.bahan = json.tabs.bahan;
                    }
                    applyPpTabBadges(badges);
                    if (ppLiveStamp === null && json.stamp) ppLiveStamp = json.stamp;
                    PP_DATA = Array.isArray(json.data) ? json.data : [];
                    $("#pp_table_count").text(
                        (json.recordsFiltered || 0) + " Planning"
                    );
                    var qtySum = 0;
                    PP_DATA.forEach(function (r) {
                        qtySum += Number(r.qty) || 0;
                    });
                    $('[data-pp-sum="qty"]').text(ppFormatNumber(qtySum));
                    // Mirror stage (skip jika sudah parallel-load filter yang sama)
                        refreshPpStageMiniTables();
                    // Skeleton hilang di drawCallback — setelah baris benar-benar ter-render
                    callback({
                        draw: json.draw,
                        recordsTotal: json.recordsTotal || 0,
                        recordsFiltered: json.recordsFiltered || 0,
                        data: mapPpRows(PP_DATA),
                    });
                },
                error: function (err) {
                    ppReloadSoft = false;
                    if (err && err.statusText === "abort") return;
                    if (!err.status || err.status >= 500) ppQueueLiveReload(5000);
                    $("#pp-summary-cards").removeClass("is-loading");
                    if (typeof handlePermissionError === "function" && handlePermissionError(err)) {
                    hidePpSkeleton();
                        return;
                    }
                    console.error("Gagal load PP:", err);
                    callback({
                        draw: dtData.draw,
                        recordsTotal: 0,
                        recordsFiltered: 0,
                        data: [],
                    });
                },
            });
        },
        columns: [
            { data: "date", width: "10%" },
            { data: "code", width: "12%" },
            { data: "product_html", width: "16%", orderable: false },
            { data: "qty", width: "12%", className: "text-center" },
            { data: "status_html", width: "13%", className: "text-center", orderable: false },
            { data: "wo_html", width: "9%", className: "text-center", orderable: false },
            { data: "source_html", width: "9%", className: "text-center", orderable: false },
            { data: "created_by", width: "10%" },
            { data: "action", width: "9%", className: "text-center", orderable: false },
        ],
        drawCallback: function () {
            // Baru lepas skeleton setelah DataTables selesai menggambar baris
            hidePpSkeleton();
            if (typeof feather !== "undefined") feather.replace();
        },
        initComplete: function () {
            // Jangan hide di sini — first draw belum tentu selesai / data belum ada
            if (typeof feather !== "undefined") feather.replace();
        },
    });

    // Stage cards paralel dengan list Planning (bukan nunggu list selesai).
    inisialisasiPpStageTables();
    refreshPpStageMiniTables(true);

    // Job / ACC / Histori: lazy — baru init saat tab dibuka (hemat 3 request first-load).
    bindPpLazyTabTables();
}

var _ppJobInited = false;
var _ppBahanInited = false;
var _ppHistoriInited = false;

function ensurePpJobInited() {
    if (_ppJobInited || !$("#tablePpJob").length) return;
    _ppJobInited = true;
    inisialisasiPpJob();
}

function ensurePpBahanInited() {
    if (_ppBahanInited || !$("#tablePpBahan").length) return;
    _ppBahanInited = true;
    inisialisasiPpBahan();
}

function ensurePpHistoriInited() {
    if (_ppHistoriInited || !$("#tablePpHistori").length) return;
    _ppHistoriInited = true;
    inisialisasiPpHistori();
}

function bindPpLazyTabTables() {
    $("#pp-main-tabs")
        .off("shown.bs.tab.ppLazy")
        .on("shown.bs.tab.ppLazy", 'button[data-bs-toggle="tab"]', function () {
            var target = $(this).attr("data-bs-target");
            if (target === "#pp-pane-job") ensurePpJobInited();
            else if (target === "#pp-pane-bahan") ensurePpBahanInited();
            else if (target === "#pp-pane-histori") ensurePpHistoriInited();
        });
}

/** Date range — shared semua tab (default Bulan Ini → hari ini). */
function initPpDateFilter() {
    if (!$("#pp_filter_date").length) return;
    var $date = $("#pp_filter_date");
    if (typeof $date.daterangepicker !== "function" || typeof moment !== "function") {
        console.warn(
            "PP date filter: daterangepicker belum ter-load. Pastikan route productionPlanning ada di footer-scripts."
        );
        return;
    }
    ppBindSharedDatePicker($date);
}

function mapPpStageRows(rows) {
    return (rows || []).map(function (r) {
        var rawDt = r.datetime || r.date || "—";
        var dtParts = String(rawDt).split(" ");
        var dateStr = rawDt;
        var timeStr = "";
        if (dtParts.length >= 4) {
            dateStr = dtParts.slice(0, 3).join(" ");
            timeStr = dtParts[3] + " WIB";
        }
        var dateLabel = timeStr ? dateStr + " · " + timeStr : dateStr;
        var id = r.production_planning_id || "";
        var st = r.status || r.pp_status || "";
        var codeTxt = r.code || r.pp_number || "—";
        var prints =
            st === "released" || st === "inprod" || st === "work_order" || st === "done"
                ? ppWorkOrderPrintIcons(r)
                : "";
        return {
            date_code: ppDateCodeHtml(codeTxt, dateLabel),
            action:
                '<div class="d-flex align-items-center justify-content-end gap-1">' +
                '<button type="button" class="btn-action-icon btn-pp-view" data-id="' +
                id +
                '" data-status="' +
                $("<div>").text(st).html() +
                '" data-code="' +
                $("<div>").text(codeTxt).html() +
                '" data-date="' +
                $("<div>").text(dateStr || r.date || "").html() +
                '" title="Lihat Detail"><i class="fe fe-eye"></i></button>' +
                prints +
                "</div>",
        };
    });
}

function initPpStageTable(tableId, wrapId, rows) {
    var $table = $("#" + tableId);
    var $wrap = $("#" + wrapId);
    if (!$table.length) return null;

    var mapped = mapPpStageRows(rows);

    // Soft update: jangan destroy tiap poll (lebih stabil + mirror cepat)
    if ($.fn.DataTable.isDataTable("#" + tableId)) {
        var existing = $table.DataTable();
        existing.clear();
        if (mapped.length) existing.rows.add(mapped);
        existing.draw(false);
        $wrap.removeClass("dt-pending is-loading").addClass("dt-ready");
        if (typeof feather !== "undefined") feather.replace();
        return existing;
    }

    // First load: skeleton sampai drawCallback
    $wrap.removeClass("dt-ready is-loading").addClass("dt-pending");

    var prevNumbersLength =
        $.fn.dataTable && $.fn.dataTable.ext && $.fn.dataTable.ext.pager
            ? $.fn.dataTable.ext.pager.numbers_length
            : null;
    if (prevNumbersLength != null) {
        $.fn.dataTable.ext.pager.numbers_length = 3;
    }

    var dt = $table.DataTable({
        processing: false,
        deferRender: true,
        paging: true,
        pagingType: "simple_numbers",
        pageLength: 4,
        lengthChange: false,
        searching: false,
        info: false,
        ordering: false,
        bSort: false,
        order: [],
        sDom: "tp",
        autoWidth: false,
        language: {
            emptyTable: '<div class="pp-stage-empty"><i class="fe fe-inbox"></i><span>Belum ada data</span></div>',
            zeroRecords: '<div class="pp-stage-empty"><i class="fe fe-search"></i><span>Tidak ada data</span></div>',
            paginate: {
                next: '<i class="fa fa-angle-right"></i>',
                previous: '<i class="fa fa-angle-left"></i>',
            },
        },
        columns: [
            { data: "date_code", width: "72%", orderable: false },
            { data: "action", width: "28%", className: "text-end", orderable: false },
        ],
        data: mapped,
        drawCallback: function () {
            $wrap
                .removeClass("dt-pending is-loading")
                .addClass("dt-ready");
            if (typeof feather !== "undefined") feather.replace();
        },
        initComplete: function () {
            if (typeof feather !== "undefined") feather.replace();
        },
    });

    if (prevNumbersLength != null) {
        $.fn.dataTable.ext.pager.numbers_length = prevNumbersLength;
    }

    return dt;
}

function inisialisasiPpStageTables() {
    // Jangan init DT kosong di sini — biarkan dt-pending sampai API stage cards selesai.
    [
        ["tablePpReleased-wrap", "countPpReleased"],
        ["tablePpWorkOrder-wrap", "countPpWorkOrder"],
        ["tablePpProduksi-wrap", "countPpProduksi"],
        ["tablePpSelesai-wrap", "countPpSelesai"],
    ].forEach(function (pair) {
        var $w = $("#" + pair[0]);
        if ($w.length) {
            $w.removeClass("dt-ready is-loading").addClass("dt-pending");
        }
        $("#" + pair[1]).text("…");
    });
}

function showPpHistoriSkeleton() {
    var $wrap = $("#tablePpHistori-wrap");
    if (!ppHistoriTableReady || !ppHistoriTable) {
        $wrap.removeClass("dt-ready is-loading").addClass("dt-pending");
    } else {
        $wrap.removeClass("dt-pending").addClass("dt-ready is-loading");
    }
}

function hidePpHistoriSkeleton() {
    ppHistoriTableReady = true;
    $("#tablePpHistori-wrap")
        .removeClass("dt-pending is-loading")
        .addClass("dt-ready");
}

function mapPpHistoriRows(rows) {
    return rows.map(function (r) {
        return {
            code:
                '<span class="pp-cell-text pp-cell-code">' +
                $("<div>").text(r.code || "—").html() +
                "</span>",
            date:
                '<span class="pp-cell-text">' +
                $("<div>").text(r.date || "—").html() +
                "</span>",
            product_html: ppItemCountHtml(r),
            qty: ppQtyUnitHtml(r),
            supervisor:
                '<span class="pp-cell-text">' +
                $("<div>").text(r.pic_name || r.supervisor || "—").html() +
                "</span>",
            status_html: ppStatusBadge(r.status || "done"),
            action:
                '<div class="d-flex align-items-center justify-content-center gap-1">' +
                '<button type="button" class="btn-action-icon btn-pp-view" data-id="' +
                (r.production_planning_id || "") +
                '" data-status="' +
                $("<div>").text(r.status || r.pp_status || "done").html() +
                '" data-code="' +
                $("<div>").text(r.code || r.pp_number || "").html() +
                '" data-date="' +
                $("<div>").text(r.date || "").html() +
                '" title="Lihat Detail"><i class="fe fe-eye"></i></button>' +
                ppWorkOrderPrintIcons(r) +
                "</div>",
        };
    });
}

function initPpHistoriDateFilter() {
    ppBindSharedDatePicker($("#pp_histori_filter_date"));
}

function showPpJobSkeleton() {
    var $wrap = $("#tablePpJob-wrap");
    if (!ppJobTableReady || !ppJobTable) {
        $wrap.removeClass("dt-ready is-loading").addClass("dt-pending");
    } else {
        $wrap.removeClass("dt-pending").addClass("dt-ready is-loading");
    }
}

function hidePpJobSkeleton() {
    ppJobTableReady = true;
    $("#tablePpJob-wrap")
        .removeClass("dt-pending is-loading")
        .addClass("dt-ready");
}

function ppWoExecBadge(state) {
    var map = {
        inprod: { cls: "inprod", label: "In Production" },
        awaiting_acc: { cls: "awaiting_ops", label: "Menunggu ACC" },
        done: { cls: "done", label: "Completed" },
    };
    var s = map[state] || map.inprod;
    // Sama komponen badge Daftar Planning: .pp-status.inprod
    return '<span class="pp-status ' + s.cls + '">' + s.label + "</span>";
}

/** Completed hanya setelah FG ACC QC→Ops (closed). Produksi selesai → Menunggu ACC. */
function ppWoJobStatusKey(r) {
    var state = String(r.state || r.execution_status || "inprod");
    if (state === "done" || r.closed_at) return "done";
    if (r.completed_at || r.production_completed_at) return "awaiting_acc";
    return "inprod";
}

function mapPpJobRows(rows) {
    return rows.map(function (r) {
        var dateTxt = r.date || "—";
        if (r.date && typeof moment === "function") {
            var m = moment(r.date, ["YYYY-MM-DD", "YYYY-MM-DD HH:mm:ss"], true);
            if (m.isValid()) dateTxt = m.format("D MMM YYYY");
        }
        var ref =
            (r.spkp_number ? r.spkp_number + " · " : "") + (r.pp_number || "—");
        var woId = r.id || r.production_work_order_id || "";
        var printUrl =
            r.print_url ||
            (woId ? "/printProductionWorkOrder/" + woId : "#");
        var pic = r.pic || r.pic_name || "—";
        var statusKey = ppWoJobStatusKey(r);
        var canAmbil = statusKey === "inprod";
        var canReturn = statusKey === "awaiting_acc" || statusKey === "done";
        var woCode = r.code || r.wo_number || "";
        var ppCode = r.pp_number || r.spkp_number || "";
        var dataHint =
            ' data-code="' +
            $("<div>").text(woCode).html() +
            '" data-pic="' +
            $("<div>").text(pic).html() +
            '" data-pp="' +
            $("<div>").text(ppCode).html() +
            '"';
        return {
            code:
                '<span class="pp-cell-text pp-cell-code">' +
                $("<div>").text(r.code || r.wo_number || "—").html() +
                "</span>",
            date:
                '<span class="pp-cell-text">' +
                $("<div>").text(dateTxt).html() +
                "</span>",
            pic_html:
                '<span class="pp-cell-text">' +
                $("<div>").text(pic).html() +
                "</span>",
            ref_html:
                '<span class="pp-cell-text">' +
                $("<div>").text(ref).html() +
                "</span>",
            status_html: ppWoExecBadge(statusKey),
            action:
                    '<div class="d-flex align-items-center justify-content-center gap-1">' +
                '<a href="javascript:void(0);" class="btn-action-icon btn-pp-wo-view" data-id="' +
                woId +
                '" data-wo-mode="' +
                (statusKey === "inprod" ? "exec" : "fg") +
                '"' +
                dataHint +
                ' title="Konfirmasi / hasil produksi"><i class="fe fe-check-circle"></i></a>' +
                (canAmbil
                    ? '<a href="javascript:void(0);" class="btn-action-icon btn-pp-wo-mat" data-id="' +
                      woId +
                      '"' +
                      dataHint +
                      ' title="Ambil Bahan"><i class="fe fe-package"></i></a>'
                    : "") +
                (canReturn
                    ? '<a href="javascript:void(0);" class="btn-action-icon btn-pp-wo-return" data-id="' +
                      woId +
                      '"' +
                      dataHint +
                      ' title="Serah terima / kembalikan bahan"><i class="fe fe-corner-up-left"></i></a>' +
                      '<a href="/printProductionMaterialHandover/' +
                      woId +
                      '" target="_blank" rel="noopener" class="btn-action-icon" title="Cetak Serah Terima Bahan"><i class="fe fe-printer"></i></a>'
                    : "") +
                '<a href="' +
                $("<div>").text(printUrl).html() +
                '" target="_blank" rel="noopener" class="btn-action-icon" title="Cetak WO A6"><i class="fe fe-printer"></i></a>' +
                "</div>",
        };
    });
}

/** Buka cetak WO — multi-WO: Swal bertema PG (sama showPgErrorModal / SO). */
function openPpWorkOrderPrints(workOrders) {
    var list = (workOrders || []).filter(function (wo) {
        return wo && wo.print_url;
    });
    if (!list.length) return;

    if (list.length === 1) {
        window.open(list[0].print_url, "_blank", "noopener");
        return;
    }

    var links = list
        .map(function (wo, i) {
            var code = woEscape(wo.wo_number || "WO #" + (i + 1));
            var pic = wo.pic_name ? woEscape(wo.pic_name) : "";
            return (
                '<a href="' +
                woEscape(wo.print_url) +
                '" target="_blank" rel="noopener" class="d-flex align-items-center gap-2 text-decoration-none mb-2 px-3 py-2" ' +
                'style="border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;transition:background .15s;">' +
                '<span class="d-inline-flex align-items-center justify-content-center flex-shrink-0" ' +
                'style="width:32px;height:32px;border-radius:8px;background:#eff6ff;color:#2563eb;">' +
                '<i class="fe fe-printer" style="font-size:14px;"></i></span>' +
                '<span class="text-start min-w-0">' +
                '<span class="d-block fw-semibold text-primary" style="font-size:13.5px;">' +
                code +
                "</span>" +
                (pic
                    ? '<span class="d-block text-muted" style="font-size:12px;">' +
                      pic +
                      "</span>"
                    : "") +
                "</span></a>"
            );
        })
        .join("");

    Swal.fire({
        icon: "info",
        iconColor: "#2563eb",
        title: "Cetak Work Order",
        html:
            '<p class="text-start mb-3" style="font-size:14px;color:#475569;">Ada <strong>' +
            list.length +
            "</strong> WO (per PIC). Klik <em>Cetak semua</em> atau buka satu per satu:</p>" +
            '<div class="text-start">' +
            links +
            "</div>",
        showCancelButton: true,
        reverseButtons: true,
        confirmButtonText:
            '<i class="fe fe-printer me-1"></i> Cetak semua (' + list.length + ")",
        cancelButtonText: "Tutup",
        customClass: {
            popup: "rounded-4",
            title: "fw-bold fs-4 text-dark",
            confirmButton: "pg-btn-save",
            cancelButton: "pg-btn-cancel",
        },
        buttonsStyling: false,
    }).then(function (r) {
        if (!r.isConfirmed) return;
        // Gesture klik Swal → buka semua tab (delay kecil biar browser tidak gabung)
        list.forEach(function (wo, idx) {
            setTimeout(function () {
                window.open(wo.print_url, "_blank", "noopener");
            }, idx * 350);
        });
    });
}

function ppPaintJobDateInput() {
    ppPaintDateInput($("#pp_job_filter_date"), ppJobFilterDateStart, ppJobFilterDateEnd);
}

function initPpJobDateFilter() {
    ppBindSharedDatePicker($("#pp_job_filter_date"));
}

function ppJobTabIsActive() {
    return ppActiveMainTab() === "job";
}

function ppSyncJobViewUrl() {
    if (!ppJobTabIsActive()) return;
    ppReplacePageUrl();
}

var _ppJobSearchTimer = null;
function inisialisasiPpJob() {
    if (!$("#tablePpJob").length) return;

    if (typeof autocompleteStaff === "function") {
        autocompleteStaff("#pp_job_filter_supervisor", "body");
    }
    initPpJobDateFilter();

    $(document)
        .off("change.ppJobFilter", "#pp_job_filter_status, #pp_job_filter_supervisor")
        .on(
            "change.ppJobFilter",
            "#pp_job_filter_status, #pp_job_filter_supervisor",
            function () {
                refreshPpJobTable();
                ppReplacePageUrl();
            }
        );
    $(document)
        .off("input.ppJobSearch", "#pp_job_filter_product")
        .on("input.ppJobSearch", "#pp_job_filter_product", function () {
            if (_ppJobSearchTimer) clearTimeout(_ppJobSearchTimer);
            _ppJobSearchTimer = setTimeout(function () {
                refreshPpJobTable(true);
                ppReplacePageUrl();
            }, 350);
        });
    $("#pp_job_filter_clear")
        .off("click.ppJob")
        .on("click.ppJob", function () {
            ppApplyDefaultSharedDate({ soft: true });
            $("#pp_job_filter_status").val("");
            $("#pp_job_filter_product").val("");
            if ($("#pp_job_filter_supervisor").hasClass("select2-hidden-accessible")) {
                $("#pp_job_filter_supervisor").val(null).trigger("change.select2");
            } else {
                $("#pp_job_filter_supervisor").val("");
            }
            refreshPpJobTable(true);
            ppReplacePageUrl();
        });

    showPpJobSkeleton();
    if ($.fn.DataTable.isDataTable("#tablePpJob")) {
        $("#tablePpJob").DataTable().destroy();
    }
    ppJobTable = $("#tablePpJob").DataTable({
        serverSide: true,
        processing: true,
        deferRender: true,
        paging: true,
        pageLength: 5,
        lengthMenu: [5, 10, 25, 50, 100],
        searching: false,
        info: true,
        order: [[0, "desc"]],
        orderMulti: false,
        sDom: "fBtlpi",
        language: {
            processing:
                '<div><span class="spinner-border spinner-border-sm me-2"></span>Memuat...</div>',
            emptyTable:
                '<div class="pp-empty-state"><span class="pp-empty-icon"><i class="fe fe-file-text"></i></span><div class="pp-empty-title">Belum ada Work Order</div><p class="pp-empty-desc">Setelah planning berstatus Released dibagikan ke PIC, Work Order akan muncul di sini.</p></div>',
            zeroRecords:
                '<div class="pp-empty-state"><span class="pp-empty-icon pp-empty-icon--muted"><i class="fe fe-search"></i></span><div class="pp-empty-title">Tidak ada Work Order yang cocok</div><p class="pp-empty-desc">Coba ubah kata kunci pencarian, status, atau rentang tanggal.</p></div>',
            sLengthMenu: "_MENU_",
            lengthMenu: "Tampilkan _MENU_ data",
            info: "_START_ - _END_ of _TOTAL_ items",
            infoEmpty: "Menampilkan 0 data",
            paginate: {
                next: ' <i class=" fa fa-angle-right"></i>',
                previous: '<i class="fa fa-angle-left"></i> ',
            },
        },
        ajax: function (dtData, callback) {
            if (ppJobLoadXhr && ppJobLoadXhr.readyState !== 4) ppJobLoadXhr.abort();
            // Pagination/filter: soft loading (bukan skeleton penuh) — terasa lebih cepat
            if (!ppJobTableReady) {
                showPpJobSkeleton();
            } else if (!ppReloadSoft) {
                $("#tablePpJob-wrap")
                    .removeClass("dt-pending")
                    .addClass("dt-ready is-loading");
            }
            var state = $("#pp_job_filter_status").val() || "";
            var productQ = String($("#pp_job_filter_product").val() || "").trim();
            var payload = $.extend({}, dtData, {
                pp_table: "job",
                active_only: state ? 0 : 1,
                state: state || undefined,
                date_from: ppJobFilterDateStart || "",
                date_to: ppJobFilterDateEnd || "",
                q: productQ,
                pic_staff_id: $("#pp_job_filter_supervisor").val() || "",
                // Hemat: jangan hitung total gudang penuh tiap ganti halaman
                light: 1,
            });
            payload.search = $.extend({}, dtData.search || {}, { value: productQ });
            ppJobLoadXhr = $.ajax({
                timeout: 30000,
                url: "/getProductionWorkOrders",
                method: "get",
                data: payload,
                success: function (json) {
                    callback({
                        draw: json.draw,
                        recordsTotal: json.recordsTotal || 0,
                        recordsFiltered: json.recordsFiltered || 0,
                        data: mapPpJobRows(json.data || []),
                    });
                    applyPpTabBadges({ job: json.recordsFiltered || 0 });
                },
                error: function (err) {
                    ppReloadSoft = false;
                    if (err && err.statusText === "abort") return;
                    if (!err.status || err.status >= 500) ppQueueLiveReload(5000);
                    if (typeof handlePermissionError === "function" && handlePermissionError(err)) {
                    hidePpJobSkeleton();
                        return;
                    }
                    callback({
                        draw: dtData.draw,
                        recordsTotal: 0,
                        recordsFiltered: 0,
                        data: [],
                    });
                },
            });
        },
        columns: [
            { data: "date", width: "12%" },
            { data: "code", width: "16%" },
            { data: "pic_html", width: "28%", orderable: false },
            { data: "ref_html", width: "20%", orderable: false },
            { data: "status_html", width: "14%", className: "text-center", orderable: false },
            { data: "action", width: "10%", className: "text-center", orderable: false },
        ],
        initComplete: function () {
            if (typeof feather !== "undefined") feather.replace();
        },
        drawCallback: function () {
            hidePpJobSkeleton();
            if (typeof feather !== "undefined") feather.replace();
        },
    });

    $('button[data-bs-toggle="tab"][data-bs-target="#pp-pane-job"]')
        .off("shown.bs.tab.ppJob")
        .on("shown.bs.tab.ppJob", function () {
            if (!ppJobFilterDateStart || !ppJobFilterDateEnd) {
                ppApplyDefaultSharedDate({ reload: false });
            } else {
                ppPaintDateInput(
                    $("#pp_job_filter_date"),
                    ppJobFilterDateStart,
                    ppJobFilterDateEnd
                );
            }
            if (ppJobTable) {
                ppJobTable.columns.adjust();
                // First init sudah fetch — jangan reload lagi di event yang sama
                if (ppJobTableReady) {
                    ppJobTable.ajax.reload(null, false);
                } else {
                    showPpJobSkeleton();
                }
            }
            ppSyncJobViewUrl();
        });
}

function showPpBahanSkeleton() {
    var $wrap = $("#tablePpBahan-wrap");
    if (!ppBahanTableReady || !ppBahanTable) {
        $wrap.removeClass("dt-ready is-loading").addClass("dt-pending");
    } else {
        $wrap.removeClass("dt-pending").addClass("dt-ready is-loading");
    }
}

function hidePpBahanSkeleton() {
    ppBahanTableReady = true;
    $("#tablePpBahan-wrap")
        .removeClass("dt-pending is-loading")
        .addClass("dt-ready");
}

function refreshPpBahanTable(soft) {
    if (!$("#tablePpBahan").length || !ppBahanTable) return;
    if (soft) {
        $("#tablePpBahan-wrap").removeClass("dt-pending is-loading").addClass("dt-ready");
        ppDtSoftReload(ppBahanTable);
        return;
    }
    showPpBahanSkeleton();
    ppBahanTable.ajax.reload(null, false);
}

function ppBahanStageBadge(stage) {
    if (stage === "awaiting_ops") {
        return '<span class="pp-status awaiting_ops">Menunggu Ops</span>';
    }
    if (stage === "awaiting_qc") {
        return '<span class="pp-status awaiting_qc">Menunggu QC</span>';
    }
    if (stage === "approved") {
        return '<span class="pp-status done">Disetujui</span>';
    }
    return '<span class="pp-status draft">' + $("<div>").text(stage || "—").html() + "</span>";
}

function mapPpBahanRows(rows) {
    return (rows || []).map(function (r) {
        var docId = r.id || "";
        var payload = encodeURIComponent(JSON.stringify({
            id: r.id,
            wo_id: r.wo_id || null,
            number: r.number,
            stage: r.stage,
            pic: r.pic,
            wo_number: r.wo_number,
            pp_number: r.pp_number,
            items: r.items || [],
            can_ops: !!r.can_ops,
            can_qc: !!r.can_qc,
            print_url: r.print_url || "",
            confirmed_at: r.confirmed_at || "",
            ops_approved_at: r.ops_approved_at || "",
            qc_approved_at: r.qc_approved_at || "",
            line: r.line || "",
        }));
        var actions =
            '<div class="d-flex align-items-center justify-content-center gap-1">' +
            '<a href="javascript:void(0);" class="btn-action-icon btn-pp-bahan-view" data-doc-json="' +
            payload +
            '" title="Lihat request & ACC"><i class="fe fe-eye"></i></a>' +
            "</div>";
        return {
            number:
                '<span class="pp-cell-text pp-cell-code">' +
                $("<div>").text(r.number || "—").html() +
                "</span>",
            wo:
                '<span class="pp-cell-text">' +
                $("<div>").text(r.wo_number || "—").html() +
                "</span>",
            pic:
                '<span class="pp-cell-text">' +
                $("<div>").text(r.pic || "—").html() +
                "</span>",
            pp:
                '<span class="pp-cell-text">' +
                $("<div>").text(r.pp_number || "—").html() +
                "</span>",
            stage_html: ppBahanStageBadge(r.stage),
            action: actions,
        };
    });
}

/** Select2 WO untuk filter ACC Bahan — pakai listing WO yang sudah ada. */
function autocompletePpWorkOrder(sel, modalParent) {
    var $el = $(sel);
    if (!$el.length) return;
    if ($el.hasClass("select2-hidden-accessible")) {
        $el.select2("destroy");
    }
    $el.select2({
        ajax: {
            url: "/getProductionWorkOrders",
            dataType: "json",
            delay: 250,
            data: function (params) {
                return {
                    draw: 1,
                    start: 0,
                    length: 20,
                    "search[value]": params.term || "",
                };
            },
            processResults: function (res) {
                var rows = (res && res.data) || [];
                return {
                    results: rows.map(function (r) {
                        var label = r.code || String(r.id);
                        if (r.pic && r.pic !== "-") label += " — " + r.pic;
                        return { id: r.id, text: label };
                    }),
                };
            },
        },
        placeholder: "Pilih Work Order",
        allowClear: true,
        width: "100%",
        dropdownParent: modalParent ? $(modalParent) : $(document.body),
    });
}

function inisialisasiPpBahan() {
    if (!$("#tablePpBahan").length) return;

    ppBindSharedDatePicker($("#pp_bahan_filter_date"));
    if (typeof autocompletePpWorkOrder === "function") {
        autocompletePpWorkOrder("#pp_bahan_filter_wo", "body");
    }
    if (typeof autocompleteStaff === "function") {
        autocompleteStaff("#pp_bahan_filter_pic", "body");
    }

    $(document)
        .off(
            "change.ppBahanFilter",
            "#pp_bahan_filter_stage, #pp_bahan_filter_wo, #pp_bahan_filter_pic"
        )
        .on(
            "change.ppBahanFilter",
            "#pp_bahan_filter_stage, #pp_bahan_filter_wo, #pp_bahan_filter_pic",
            function () {
                refreshPpBahanTable();
                ppReplacePageUrl();
            }
        );
    $("#pp_bahan_filter_clear")
        .off("click.ppBahan")
        .on("click.ppBahan", function () {
            ppApplyDefaultSharedDate({ soft: true });
            $("#pp_bahan_filter_stage").val("");
            if ($("#pp_bahan_filter_wo").hasClass("select2-hidden-accessible")) {
                $("#pp_bahan_filter_wo").val(null).trigger("change");
            }
            if ($("#pp_bahan_filter_pic").hasClass("select2-hidden-accessible")) {
                $("#pp_bahan_filter_pic").val(null).trigger("change");
            }
            refreshPpBahanTable();
            ppReplacePageUrl();
        });

    showPpBahanSkeleton();
    if ($.fn.DataTable.isDataTable("#tablePpBahan")) {
        $("#tablePpBahan").DataTable().destroy();
    }
    ppBahanTable = $("#tablePpBahan").DataTable({
        serverSide: true,
        processing: true,
        deferRender: true,
        paging: true,
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50],
        searching: false,
        info: true,
        order: [[0, "desc"]],
        orderMulti: false,
        sDom: "fBtlpi",
        language: {
            processing:
                '<div><span class="spinner-border spinner-border-sm me-2"></span>Memuat...</div>',
            emptyTable:
                '<div class="pp-empty-state"><span class="pp-empty-icon"><i class="fe fe-package"></i></span><div class="pp-empty-title">Tidak ada bahan menunggu ACC</div><p class="pp-empty-desc">Dokumen Serah Terima Bahan akan tampil di sini setelah PIC mengajukan Ambil Bahan.</p></div>',
            zeroRecords:
                '<div class="pp-empty-state"><span class="pp-empty-icon pp-empty-icon--muted"><i class="fe fe-search"></i></span><div class="pp-empty-title">Tidak ada dokumen yang cocok</div><p class="pp-empty-desc">Coba ubah kata kunci pencarian atau rentang tanggal.</p></div>',
            sLengthMenu: "_MENU_",
            lengthMenu: "Tampilkan _MENU_ data",
            info: "_START_ - _END_ of _TOTAL_ items",
            infoEmpty: "Menampilkan 0 data",
            paginate: {
                next: ' <i class=" fa fa-angle-right"></i>',
                previous: '<i class="fa fa-angle-left"></i> ',
            },
        },
        ajax: function (dtData, callback) {
            if (ppBahanLoadXhr && ppBahanLoadXhr.readyState !== 4) ppBahanLoadXhr.abort();
            if (!ppReloadSoft) showPpBahanSkeleton();
            ppBahanLoadXhr = $.ajax({
                timeout: 30000,
                url: "/getProductionPendingMaterials",
                method: "get",
                data: $.extend({}, dtData, {
                    pp_table: "bahan",
                    stage: $("#pp_bahan_filter_stage").val() || "",
                    date_from: ppFilterDateStart || "",
                    date_to: ppFilterDateEnd || "",
                    wo_id: $("#pp_bahan_filter_wo").val() || "",
                    pic_staff_id: $("#pp_bahan_filter_pic").val() || "",
                }),
                success: function (json) {
                    callback({
                        draw: json.draw,
                        recordsTotal: json.recordsTotal || 0,
                        recordsFiltered: json.recordsFiltered || 0,
                        data: mapPpBahanRows(json.data || []),
                    });
                    applyPpTabBadges({ bahan: json.recordsFiltered || 0 });
                },
                error: function (err) {
                    ppReloadSoft = false;
                    if (err && err.statusText === "abort") return;
                    if (!err.status || err.status >= 500) ppQueueLiveReload(5000);
                    if (typeof handlePermissionError === "function" && handlePermissionError(err)) {
                        hidePpBahanSkeleton();
                        return;
                    }
                    callback({
                        draw: dtData.draw,
                        recordsTotal: 0,
                        recordsFiltered: 0,
                        data: [],
                    });
                    applyPpTabBadges({ bahan: 0 });
                },
            });
        },
        columns: [
            { data: "number", width: "14%" },
            { data: "wo", width: "14%" },
            { data: "pic", width: "18%", orderable: false },
            { data: "pp", width: "14%", orderable: false },
            { data: "stage_html", width: "16%", className: "text-center", orderable: false },
            { data: "action", width: "12%", className: "text-center", orderable: false },
        ],
        initComplete: function () {
            if (typeof feather !== "undefined") feather.replace();
        },
        drawCallback: function () {
            hidePpBahanSkeleton();
            if (typeof feather !== "undefined") feather.replace();
        },
    });

    $('button[data-bs-toggle="tab"][data-bs-target="#pp-pane-bahan"]')
        .off("shown.bs.tab.ppBahan")
        .on("shown.bs.tab.ppBahan", function () {
            if (ppBahanTable) {
                ppBahanTable.columns.adjust();
                if (ppBahanTableReady) {
                    ppBahanTable.ajax.reload(null, false);
                } else {
                    showPpBahanSkeleton();
                }
            }
        });
}

var _ppHistoriSearchTimer = null;
function inisialisasiPpHistori() {
    if (!$("#tablePpHistori").length) return;

    if (typeof autocompleteStaff === "function") {
        autocompleteStaff("#pp_histori_filter_supervisor", "body");
    }
    initPpHistoriDateFilter();

    $(document)
        .off("change.ppHistoriFilter", "#pp_histori_filter_supervisor")
        .on("change.ppHistoriFilter", "#pp_histori_filter_supervisor", function () {
            refreshPpHistoriTable();
            ppReplacePageUrl();
        });
    $(document)
        .off("input.ppHistoriSearch", "#pp_histori_filter_product")
        .on("input.ppHistoriSearch", "#pp_histori_filter_product", function () {
            if (_ppHistoriSearchTimer) clearTimeout(_ppHistoriSearchTimer);
            _ppHistoriSearchTimer = setTimeout(function () {
                refreshPpHistoriTable(true);
                ppReplacePageUrl();
            }, 350);
        });
    $("#pp_histori_filter_clear")
        .off("click.ppHistori")
        .on("click.ppHistori", function () {
            ppApplyDefaultSharedDate({ soft: true });
            $("#pp_histori_filter_product").val("");
            if ($("#pp_histori_filter_supervisor").hasClass("select2-hidden-accessible")) {
                $("#pp_histori_filter_supervisor").val(null).trigger("change.select2");
            } else {
                $("#pp_histori_filter_supervisor").val("");
            }
            refreshPpHistoriTable(true);
            ppReplacePageUrl();
        });

    showPpHistoriSkeleton();
    if ($.fn.DataTable.isDataTable("#tablePpHistori")) {
        $("#tablePpHistori").DataTable().destroy();
    }
    ppHistoriTable = $("#tablePpHistori").DataTable({
        serverSide: true,
        processing: true,
        deferRender: true,
        paging: true,
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        searching: false,
        info: true,
        order: [[0, "desc"]],
        orderMulti: false,
        sDom: "fBtlpi",
        language: {
            processing:
                '<div><span class="spinner-border spinner-border-sm me-2"></span>Memuat...</div>',
            emptyTable:
                '<div class="pp-empty-state"><span class="pp-empty-icon"><i class="fe fe-clock"></i></span><div class="pp-empty-title">Belum ada histori produksi</div><p class="pp-empty-desc">Batch produksi yang sudah selesai akan tercatat otomatis di sini.</p></div>',
            zeroRecords:
                '<div class="pp-empty-state"><span class="pp-empty-icon pp-empty-icon--muted"><i class="fe fe-search"></i></span><div class="pp-empty-title">Tidak ada histori yang cocok</div><p class="pp-empty-desc">Coba ubah kata kunci pencarian atau rentang tanggal.</p></div>',
            sLengthMenu: "_MENU_",
            lengthMenu: "Tampilkan _MENU_ data",
            info: "_START_ - _END_ of _TOTAL_ items",
            infoEmpty: "Menampilkan 0 data",
            paginate: {
                next: ' <i class=" fa fa-angle-right"></i>',
                previous: '<i class="fa fa-angle-left"></i> ',
            },
        },
        ajax: function (dtData, callback) {
            if (ppHistoriLoadXhr && ppHistoriLoadXhr.readyState !== 4) ppHistoriLoadXhr.abort();
            if (!ppReloadSoft) showPpHistoriSkeleton();
            var extraH = getPpListExtraParams("histori");
            var payloadH = $.extend({}, dtData, extraH);
            payloadH.search = $.extend({}, dtData.search || {}, {
                value: extraH.q || "",
            });
            delete payloadH.q;
            payloadH.pp_table = "histori";
            payloadH.skip_metrics = 1;
            ppHistoriLoadXhr = $.ajax({
                timeout: 30000,
                url: "/getProductionPlanning",
                method: "get",
                data: payloadH,
                success: function (json) {
                    applyPpTabBadges({ histori: json.recordsFiltered || 0 });
                    callback({
                        draw: json.draw,
                        recordsTotal: json.recordsTotal || 0,
                        recordsFiltered: json.recordsFiltered || 0,
                        data: mapPpHistoriRows(json.data || []),
                    });
                },
                error: function (err) {
                    ppReloadSoft = false;
                    if (err && err.statusText === "abort") return;
                    if (!err.status || err.status >= 500) ppQueueLiveReload(5000);
                    if (typeof handlePermissionError === "function" && handlePermissionError(err)) {
                    hidePpHistoriSkeleton();
                        return;
                    }
                    callback({
                        draw: dtData.draw,
                        recordsTotal: 0,
                        recordsFiltered: 0,
                        data: [],
                    });
                },
            });
        },
        columns: [
            { data: "date", width: "12%" },
            { data: "code", width: "14%" },
            { data: "product_html", width: "24%", orderable: false },
            { data: "qty", width: "14%", className: "text-center" },
            { data: "supervisor", width: "16%" },
            { data: "status_html", width: "12%", className: "text-center", orderable: false },
            { data: "action", width: "8%", className: "text-center", orderable: false },
        ],
        initComplete: function () {
            if (typeof feather !== "undefined") feather.replace();
        },
        drawCallback: function () {
            hidePpHistoriSkeleton();
            if (typeof feather !== "undefined") feather.replace();
        },
    });

    $('button[data-bs-toggle="tab"][data-bs-target="#pp-pane-histori"]')
        .off("shown.bs.tab.ppHistori")
        .on("shown.bs.tab.ppHistori", function () {
            if (ppHistoriTable) {
                ppHistoriTable.columns.adjust().draw(false);
            }
        });
}

function ppEsc(s) {
    return $("<div>").text(s == null ? "" : String(s)).html();
}

function renderPpFormItems() {
    var $body = $("#pp-form-items-body");
    $("#pp-form-item-count").text(ppFormItems.length + " item");

    if (!ppFormItems.length) {
        $body.html(
            '<tr class="pg-popup-table-empty"><td colspan="5">' +
                '<div class="pp-items-empty-state">' +
                    '<div class="pp-items-empty-ic"><i class="fe fe-package"></i></div>' +
                    '<div class="pp-items-empty-title">Belum ada produk ditambahkan</div>' +
                    '<div class="pp-items-empty-sub">Pilih produk jadi, isi qty &amp; satuan di atas, lalu klik <strong>+ Tambah</strong>.</div>' +
                '</div>' +
            '</td></tr>'
        );
        return;
    }

    var rows = ppFormItems
        .map(function (it, i) {
            var qtyInput =
                '<input type="number" class="form-control form-control-sm text-center pp-form-qty" data-idx="' +
                i +
                '" min="1" value="' +
                (it.qty || 1) +
                '" style="height:32px;border-radius:6px;width:90px;display:inline-block;">';
            var unitOpts = "";
            var units = Array.isArray(it.units) ? it.units : [];
            if (!units.length && it.unit_id) {
                units = [
                    {
                        unit_id: it.unit_id,
                        unit_short_name: it.unit,
                        unit_name: it.unit,
                    },
                ];
            }
            units.forEach(function (u) {
                var id = String(u.unit_id || u.id || "");
                var label = u.unit_short_name || u.unit_name || u.text || id;
                var sel =
                    String(it.unit_id || "") === id ||
                    String(it.unit || "") === String(label)
                        ? " selected"
                        : "";
                unitOpts +=
                    '<option value="' +
                    ppEsc(label) +
                    '" data-unit-id="' +
                    ppEsc(id) +
                    '"' +
                    sel +
                    ">" +
                    ppEsc(label) +
                    "</option>";
            });
            var unitSelect =
                '<select class="form-select form-select-sm pp-form-unit" data-idx="' +
                i +
                '" style="height:32px;border-radius:6px;font-size:12.5px;">' +
                (unitOpts ||
                    '<option value="' +
                        ppEsc(it.unit || "") +
                        '" data-unit-id="' +
                        ppEsc(it.unit_id || "") +
                        '" selected>' +
                        ppEsc(it.unit || "—") +
                        "</option>") +
                "</select>";
            return (
                "<tr>" +
                '<td class="text-center">' +
                (i + 1) +
                "</td>" +
                "<td>" +
                '<div class="fw-semibold text-dark" style="font-size:13px;">' +
                ppEsc(it.product) +
                "</div>" +
                '<div class="pp-item-sku">' +
                ppEsc(it.sku) +
                "</div>" +
                "</td>" +
                '<td class="text-center">' +
                qtyInput +
                "</td>" +
                "<td>" +
                unitSelect +
                "</td>" +
                '<td class="text-center">' +
                '<a href="javascript:void(0);" class="btn-action-icon btn-pp-remove-item text-danger" data-idx="' +
                i +
                '" title="Hapus"><i class="fe fe-trash-2"></i></a>' +
                "</td>" +
                "</tr>"
            );
        })
        .join("");
    $body.html(rows);
    var $addModal = $("#modalAddPlanning");
    $body.find("select.pp-form-unit").each(function () {
        var $sel = $(this);
        if (typeof $sel.select2 === "function") {
            $sel.select2({
                width: "100%",
                minimumResultsForSearch: 6,
                dropdownParent: $addModal,
            });
        }
    });
    if (typeof feather !== "undefined") feather.replace();
}

function resetAddPlanningForm() {
    ppEditPlanningId = null;
    ppEditReturnToViewId = null;
    ppFormItems = [];
    $("#add_pp_notes").val("");
    $("#add_pp_qty").val(1);
    fillPpUnitOptions([]);
    if (typeof moment === "function") {
        $("#add_pp_date").val(moment().format("DD/MM/YYYY"));
    }
    if ($("#add_pp_product").hasClass("select2-hidden-accessible")) {
        $("#add_pp_product").val(null).trigger("change");
    }
    $("#modalAddPlanningLabel").text("Buat Production Planning");
    $("#modalAddPlanning .modal-header small").text("Rencana produksi manual");
    $("#btn-save-planning").html('<i class="fe fe-check me-1"></i> Simpan Planning');
    renderPpFormItems();
}

/** Sort baris konfirmasi WO agar PIC berjejer (nama kosong di akhir). */
function ppSortItemsByPic(items) {
    return (items || []).slice().sort(function (a, b) {
        var na = String(a.pic_name || "").trim().toLowerCase();
        var nb = String(b.pic_name || "").trim().toLowerCase();
        if (!na && nb) return 1;
        if (na && !nb) return -1;
        if (na !== nb) return na.localeCompare(nb, "id");
        var pa = String(a.product_name || a.product || "");
        var pb = String(b.product_name || b.product || "");
        return pa.localeCompare(pb, "id");
    });
}

/** Draft → buka form insert/edit planning (produk/qty), bukan PIC/Skala. */
function openPpEditPlanningForm(d) {
    if (!d || !d.production_planning_id) return;
    resetAddPlanningForm();
    ppEditPlanningId = Number(d.production_planning_id);
    // Batal/X harus kembali ke modal konfirmasi draft (Release), bukan tutup total.
    ppEditReturnToViewId = ppEditPlanningId;
    $("#modalAddPlanningLabel").text("Edit Production Planning");
    $("#modalAddPlanning .modal-header small").text(
        (d.pp_number || d.code || "") + " — ubah produk / qty"
    );
    $("#btn-save-planning").html('<i class="fe fe-check me-1"></i> Simpan Perubahan');

    if (typeof moment === "function" && d.date_iso) {
        $("#add_pp_date").val(moment(d.date_iso, "YYYY-MM-DD").format("DD/MM/YYYY"));
    } else if (d.date && typeof moment === "function") {
        var dm = moment(d.date, ["D MMM YYYY", "DD MMM YYYY", "YYYY-MM-DD", "DD/MM/YYYY"], true);
        if (dm.isValid()) $("#add_pp_date").val(dm.format("DD/MM/YYYY"));
    }
    $("#add_pp_notes").val(d.notes || "");

    ppFormItems = (d.items || []).map(function (it) {
        var unitLabel = it.unit_label || it.unit || "—";
        var unitId = it.unit_id || null;
        return {
            sku: it.sku || "",
            product: it.product_name || it.product || "—",
            product_variant_id: it.product_variant_id || null,
            qty: Number(it.qty) || 1,
            unit: unitLabel,
            unit_id: unitId,
            units: unitId
                ? [
                      {
                          unit_id: unitId,
                          unit_short_name: unitLabel,
                          unit_name: unitLabel,
                      },
                  ]
                : [],
        };
    });
    renderPpFormItems();
    $("#modalViewPlanning").modal("hide");
    ppShowModal("#modalAddPlanning");
}

function ppCollectUnitsFromProductData(data) {
    var units = [];
    var seen = {};
    function pushUnit(id, name, shortName) {
        id = id != null && id !== "" ? String(id) : "";
        if (!id || seen[id]) return;
        seen[id] = true;
        units.push({
            unit_id: id,
            unit_name: name || shortName || id,
            unit_short_name: shortName || name || id,
        });
    }
    if (!data) return units;
    (data.pr_unit || []).forEach(function (u) {
        pushUnit(u.unit_id, u.unit_name, u.unit_short_name);
    });
    if (data.default_unit || data.default_unit_id) {
        pushUnit(
            data.default_unit || data.default_unit_id,
            data.default_unit_name,
            data.default_unit_short_name
        );
    }
    if (data.unit_id) {
        pushUnit(data.unit_id, data.unit_name, data.unit_short_name);
    }
    if (data.retail_unit) {
        pushUnit(data.retail_unit, data.retail_unit_name, data.retail_unit_name);
    }
    return units;
}

function fillPpUnitOptions(units, preferredId) {
    var $unit = $("#add_pp_unit");
    $unit.empty();
    var list = Array.isArray(units) ? units : [];
    if (!list.length) {
        $unit.append('<option value="">Pilih satuan...</option>');
        $unit.val("").trigger("change.select2");
        return;
    }
    list.forEach(function (u) {
        var id = u.unit_id || u.id || "";
        var label =
            u.unit_short_name || u.unit_name || u.text || String(id);
        $unit.append(
            $("<option>", {
                value: label,
                text: label,
                "data-unit-id": id,
            })
        );
    });
    if (preferredId) {
        var match = list.find(function (u) {
            return String(u.unit_id || u.id) === String(preferredId);
        });
        if (match) {
            $unit.val(match.unit_short_name || match.unit_name).trigger("change.select2");
            return;
        }
    }
    $unit.prop("selectedIndex", 0).trigger("change.select2");
}

function fillPpUnitsFromProductData(data) {
    if (!data) {
        fillPpUnitOptions([]);
        return;
    }
    fillPpUnitOptions(
        ppCollectUnitsFromProductData(data),
        data.default_unit || data.default_unit_id || data.unit_id
    );
}

function initPpFormAutocompletes() {
    var $modal = $("#modalAddPlanning");
    var $unit = $("#add_pp_unit");
    if ($unit.length && typeof $unit.select2 === "function") {
        if ($unit.hasClass("select2-hidden-accessible")) {
            $unit.select2("destroy");
        }
        $unit.select2({
            width: "100%",
            minimumResultsForSearch: 6,
            dropdownParent: $modal,
            placeholder: "Pilih satuan...",
        });
    }
    if (typeof autocompleteProductVariantOnly === "function") {
        autocompleteProductVariantOnly("#add_pp_product", $modal);
        $("#add_pp_product")
            .off("change.ppUnit")
            .on("change.ppUnit", function () {
                var data = $(this).select2("data")[0] || null;
                fillPpUnitsFromProductData(data);
            });
    }
}

function ppHandleStockCheckError(res, bomIdFallback) {
    if (!res) {
        if (typeof showPgErrorModal === "function") {
            showPgErrorModal("Gagal", "Terjadi kesalahan yang tidak diketahui.");
        }
        return;
    }
    if (res.status == -1) {
        if (typeof showPgStockShortageModal === "function") {
            showPgStockShortageModal(
                res.header || "Stock Tidak Mencukupi",
                res.shortages || [],
                res.message
            );
        } else if (typeof showPgErrorModal === "function") {
            showPgErrorModal("Stock Tidak Mencukupi", res.message);
        }
        return;
    }
    if (res.status == 0 && res.code === "recipe_needs_update") {
        var msg =
            (res.message || "Satuan / resep bahan mentah perlu diperbarui.") +
            "\n\nBuka halaman Produksi → Update Resep untuk memperbaiki bahan mentah secara realtime, lalu coba lagi.";
        if (typeof Swal !== "undefined") {
            Swal.fire({
                icon: "error",
                iconColor: "#ef4444",
                title: res.header || "Resep Perlu Diperbarui",
                html:
                    '<p class="text-start mb-0" style="font-size:14px;white-space:pre-wrap;">' +
                    $("<div>").text(msg).html() +
                    "</p>",
                confirmButtonText: "Tutup",
                customClass: {
                    confirmButton: "pg-btn-confirm pg-btn-confirm--danger",
                    title: "fw-bold fs-4 text-dark",
                    popup: "rounded-4",
                },
                buttonsStyling: false,
            });
        }
        return;
    }
    if (typeof showPgErrorModal === "function") {
        showPgErrorModal(res.header || "Gagal", res.message || "Validasi gagal.");
    }
}

function addManualPpItem(silent) {
    var $prod = $("#add_pp_product");
    var data = $prod.hasClass("select2-hidden-accessible")
        ? $prod.select2("data")[0]
        : null;
    if (!data || !data.id) {
        if (!silent && typeof notifikasi === "function") {
            notifikasi("error", "Validasi", "Pilih produk jadi terlebih dahulu.");
        }
        return false;
    }
    var qty = parseInt($("#add_pp_qty").val(), 10);
    if (!qty || qty < 1) {
        if (!silent && typeof notifikasi === "function") {
            notifikasi("error", "Validasi", "Qty rencana minimal 1.");
        }
        return false;
    }
    var unit = $("#add_pp_unit").val();
    if (!unit) {
        if (!silent && typeof notifikasi === "function") {
            notifikasi("error", "Validasi", "Pilih satuan produk.");
        }
        return false;
    }
    var unitId = $("#add_pp_unit option:selected").data("unit-id") || null;
    var sku = data.product_variant_sku || data.sku || String(data.id);
    var productName = [data.pr_name, data.product_variant_name]
        .filter(Boolean)
        .join(" ")
        .replace(/\s+/g, " ")
        .trim();
    if (!productName) {
        var text = String(data.text || "");
        var parts = text.split("|");
        productName = (parts.length > 1 ? parts.slice(1).join("|") : text).trim();
    }
    var variantId = data.product_variant_id || data.id;
    var units = ppCollectUnitsFromProductData(data);

    // Draft PP = rencana saja; cek resep/stok nanti saat Release to Production.
    var candidate = ppFormItems.map(function (it) {
        return $.extend({}, it);
    });
    var existIdx = candidate.findIndex(function (it) {
        return (
            String(it.product_variant_id) === String(variantId) &&
            String(it.unit_id || "") === String(unitId || "")
        );
    });
    if (existIdx >= 0) {
        candidate[existIdx].qty =
            (parseInt(candidate[existIdx].qty, 10) || 0) + qty;
    } else {
        var item = {
            sku: sku,
            product: productName || sku,
            product_variant_id: variantId,
            qty: qty,
            unit: unit,
            unit_id: unitId,
            units: units,
            retail_unit: data.retail_unit || null,
            default_unit: data.default_unit || data.default_unit_id || null,
        };
        if (typeof pgPopupTableInsert === "function") {
            pgPopupTableInsert(candidate, item);
        } else {
            candidate.push(item);
        }
    }

    ppFormItems = candidate;
    $prod.val(null).trigger("change");
    $("#add_pp_qty").val(1);
    renderPpFormItems();
    if (typeof pgPopupTableScrollToEdge === "function") {
        pgPopupTableScrollToEdge($("#pp-table-items-scroll"));
    }
    return true;
}

/** Bootstrap 5: jangan andalkan $.fn.tab (bisa undefined → crash init → semua klik mati). */
function ppShowTab(selector) {
    var el = document.querySelector(selector);
    if (!el) return;
    try {
        if (typeof bootstrap !== "undefined" && bootstrap.Tab) {
            bootstrap.Tab.getOrCreateInstance(el).show();
            return;
        }
        if (typeof $ !== "undefined" && $.fn && typeof $.fn.tab === "function") {
            $(el).tab("show");
            return;
        }
        // Fallback kasar (pane di .tab-content, bukan #pp-tab-content)
        var target = el.getAttribute("data-bs-target") || el.getAttribute("href");
        if (!target || target.charAt(0) !== "#") return;
        document.querySelectorAll("#pp-main-tabs .nav-link").forEach(function (n) {
            n.classList.remove("active");
            n.setAttribute("aria-selected", "false");
        });
        el.classList.add("active");
        el.setAttribute("aria-selected", "true");
        document.querySelectorAll(".tab-content > .tab-pane").forEach(function (p) {
            p.classList.remove("show", "active");
        });
        var pane = document.querySelector(target);
        if (pane) pane.classList.add("show", "active");
    } catch (err) {
        console.warn("ppShowTab failed:", err);
    }
}

/** Paksa query tab=planning di address bar (hindari refresh nempel Job Order). */
function ppForcePlanningTabUrl() {
    try {
        var url = new URL(window.location.href);
        url.searchParams.set("tab", "planning");
        if (window.history && window.history.replaceState) {
            window.history.replaceState({}, "", url.pathname + "?" + url.searchParams.toString());
        }
    } catch (e) { /* ignore */ }
}

/** Bootstrap 5 + jQuery bridge — aman kalau salah satu hilang. */
function ppShowModal(sel) {
    var el =
        typeof sel === "string"
            ? document.querySelector(sel)
            : sel && sel.jquery
              ? sel[0]
              : sel;
    if (!el) throw new Error("Modal tidak ditemukan: " + sel);
    if (typeof bootstrap !== "undefined" && bootstrap.Modal) {
        bootstrap.Modal.getOrCreateInstance(el).show();
        return;
    }
    if (typeof $ !== "undefined" && $.fn && typeof $.fn.modal === "function") {
        $(el).modal("show");
        return;
    }
    throw new Error("API modal tidak tersedia");
}

function ppHideModal(sel) {
    var el =
        typeof sel === "string"
            ? document.querySelector(sel)
            : sel && sel.jquery
              ? sel[0]
              : sel;
    if (!el) return;
    try {
        if (typeof bootstrap !== "undefined" && bootstrap.Modal) {
            var inst = bootstrap.Modal.getInstance(el);
            if (inst) inst.hide();
            return;
        }
        if (typeof $ !== "undefined" && $.fn && typeof $.fn.modal === "function") {
            $(el).modal("hide");
        }
    } catch (err) {
        console.warn("ppHideModal:", err);
    }
}

/** Bersihkan backdrop yatim / is-loading — JANGAN hapus backdrop modal yang sedang .show. */
function ppClearStuckModalUi() {
    try {
        $(
            "#tablePpPlanning-wrap, #tablePpJob-wrap, #tablePpBahan-wrap, #tablePpHistori-wrap"
        ).removeClass("is-loading");

        var hasOpenModal = $(".modal.show").length > 0;
        if (!hasOpenModal) {
            $(".modal-backdrop").remove();
            $("body").removeClass("modal-open").css({ overflow: "", paddingRight: "" });
            return;
        }
        // Modal terbuka: buang backdrop ekstra saja (sisakan 1)
        var $backs = $(".modal-backdrop");
        if ($backs.length > 1) {
            $backs.slice(0, $backs.length - 1).remove();
        }
    } catch (err) {
        /* diam */
    }
}

$(document).ready(function () {
    // Lepas sisa backdrop yatim di first load (bukan saat modal aktif).
    ppClearStuckModalUi();

    // Sebelum init: hapus tab=job dari URL supaya refresh tidak "nempel" Job Order.
    ppForcePlanningTabUrl();

    // WAJIB: bind klik DULU — kalau init di bawah error, tombol tetap hidup.
    $(document).on("click", ".btn-pp-create", function (e) {
        e.preventDefault();
        e.stopPropagation();
        try {
            // Jangan clear backdrop di sini — race dengan Bootstrap → modal tanpa gelap
            $(
                "#tablePpPlanning-wrap, #tablePpJob-wrap, #tablePpBahan-wrap, #tablePpHistori-wrap"
            ).removeClass("is-loading");
            if (typeof resetAddPlanningForm === "function") resetAddPlanningForm();
            ppShowModal("#modalAddPlanning");
        } catch (err) {
            console.error("btn-pp-create:", err);
            if (typeof notifikasi === "function") {
                notifikasi("error", "Gagal", "Tidak bisa buka form Buat Planning");
            }
        }
    });

    $(document).on("click", ".btn-pp-view", function (e) {
        e.preventDefault();
        e.stopPropagation();
        try {
            var $btn = $(this);
            var id = $btn.attr("data-id") || $btn.data("id");
            if (!id) {
                if (typeof notifikasi === "function") {
                    notifikasi("error", "Gagal", "ID planning tidak ditemukan");
                }
                return;
            }
            openPpViewModal(id, {
                status: $btn.attr("data-status") || $btn.data("status") || "",
                code: $btn.attr("data-code") || $btn.data("code") || "",
                date: $btn.attr("data-date") || $btn.data("date") || "",
            });
        } catch (err) {
            console.error("btn-pp-view:", err);
            if (typeof notifikasi === "function") {
                notifikasi("error", "Gagal", "Tidak bisa buka detail planning");
            }
        }
    });

    $(document).on("click", ".btn-pp-delete:not(.is-disabled)", function (e) {
        e.preventDefault();
        e.stopPropagation();
        try {
            var id = $(this).attr("data-id") || $(this).data("id");
            var code = $(this).attr("data-code") || $(this).data("code") || "Planning";
            if (!id) return;
            $("#modalDelete .modal-body #delete_reason").remove();
            showModalDelete(
                "Hapus " + code + "? Planning akan diarsipkan. Isi alasan di bawah.",
                "btn-delete-pp"
            );
            $("#modalDelete .modal-body").append(
                '<textarea class="form-control mt-2" id="delete_reason" placeholder="Alasan penghapusan planning..." rows="3"></textarea>'
            );
            $("#btn-delete-pp").html("Hapus Planning").attr("data-id", id);
        } catch (err) {
            console.error("btn-pp-delete:", err);
            if (typeof notifikasi === "function") {
                notifikasi("error", "Gagal", "Tidak bisa buka konfirmasi hapus");
            }
        }
    });

    $(document).on("click", "#btn-pp-fullscreen-view", function (e) {
        e.preventDefault();
        window.open(buildPpViewUrl(), "_blank", "noopener");
    });

    $(document).on("click", "a[href*='productionPlanning']:not(#btn-pp-fullscreen-view):not(.btn-pp-create)", function (e) {
        var href = $(this).attr("href") || "";
        if (!window.ppFullscreen) return;
        if (href.indexOf("/productionPlanning/view") !== -1) return;
        if (href.indexOf("productionPlanning") === -1) return;
        if (!$(this).closest(".page-header, .page-header-right, .list-inline").length) return;
        e.preventDefault();
        var base =
            typeof window.ppMainBaseUrl === "string" && window.ppMainBaseUrl
                ? window.ppMainBaseUrl
                : "/productionPlanning";
        var qs = buildPpQueryString();
        window.location.href = qs ? base + "?" + qs : base;
    });

    $("#pp_filter_clear").on("click", function () {
        ppApplyDefaultSharedDate({ soft: true });
        $("#pp_filter_status").val("");
        $("#pp_filter_search").val("");
        refreshPpTable(true);
        ppReplacePageUrl();
    });

    try {
        inisialisasiPp();
    } catch (err) {
        console.error("inisialisasiPp failed:", err);
    }
    try {
        initPpFormAutocompletes();
    } catch (err) {
        console.error("initPpFormAutocompletes failed:", err);
    }

    // Full page load / refresh: SELALU Daftar Planning + bersihkan tab=job di URL.
    ppShowTab('button[data-bs-target="#pp-pane-planning"]');
    ppForcePlanningTabUrl();
    $("#pp-main-tabs")
        .off("shown.bs.tab.ppUrl")
        .on("shown.bs.tab.ppUrl", 'button[data-bs-toggle="tab"]', function () {
            if (typeof ppReplacePageUrl === "function") ppReplacePageUrl();
        });

    try {
        startPpLive();
    } catch (err) {
        console.error("startPpLive failed:", err);
    }

    $("#modalAddPlanning").on("shown.bs.modal", function () {
        if (typeof feather !== "undefined") feather.replace();
    });

    // Edit draft → Batal / X: kembali ke modal konfirmasi (Release to Production).
    $("#modalAddPlanning")
        .off("hidden.bs.modal.ppEditReturn")
        .on("hidden.bs.modal.ppEditReturn", function () {
            var id = ppEditReturnToViewId;
            if (!id) return;
            ppEditReturnToViewId = null;
            ppEditPlanningId = null;
            resetAddPlanningForm();
            openPpViewModal(id);
        });

    $(document).on("click", "#btn-pp-add-item", function () {
        addManualPpItem();
    });

    $(document).on("click", ".btn-pp-remove-item", function () {
        var idx = parseInt($(this).data("idx"), 10);
        if (isNaN(idx)) return;
        ppFormItems.splice(idx, 1);
        renderPpFormItems();
    });

    $(document).on("change", ".pp-form-qty", function () {
        var idx = parseInt($(this).data("idx"), 10);
        var val = parseInt($(this).val(), 10);
        if (isNaN(idx) || !ppFormItems[idx]) return;
        if (!val || val < 1) {
            $(this).val(ppFormItems[idx].qty || 1);
            return;
        }
        ppFormItems[idx].qty = val;
    });

    $(document).on("change", ".pp-form-unit", function () {
        var idx = parseInt($(this).data("idx"), 10);
        if (isNaN(idx) || !ppFormItems[idx]) return;
        var $opt = $(this).find("option:selected");
        ppFormItems[idx].unit = $(this).val() || "";
        ppFormItems[idx].unit_id = $opt.data("unit-id") || null;
    });

    $(document).on("click", "#btn-delete-pp", function () {
        var $btn = $(this);
        var id = $btn.attr("data-id");
        var reason = ($("#delete_reason").val() || "").trim();
        if (!id) return;
        if (!reason) {
            $("#delete_reason").addClass("is-invalid").focus();
            notifikasi("error", "Catatan wajib", "Isi alasan penghapusan.");
            return;
        }
        if (typeof LoadingButton === "function") LoadingButton($btn);
        $.ajax({
            url: "/deleteProductionPlanning",
            method: "post",
            data: {
                production_planning_id: id,
                delete_reason: reason,
                _token: token,
            },
            success: function (res) {
                // Jangan $(".modal").hide() global — bisa sisakan backdrop / state aneh
                ppHideModal("#modalDelete");
                ppClearStuckModalUi();
                $("#modalDelete .modal-body").html(
                    '<p id="text-delete" style="font-size:10pt"></p>'
                );
                if (typeof ResetLoadingButton === "function") {
                    ResetLoadingButton($btn, "Hapus Planning");
                }
                if (res && res.status === -1) {
                    notifikasi("error", "Gagal Hapus", res.message || "Tidak bisa hapus planning");
                    return;
                }
                refreshPpTable();
                if (typeof refreshPpJobTable === "function") refreshPpJobTable();
                if (typeof refreshPpStageMiniTables === "function") refreshPpStageMiniTables();
                notifikasi(
                    "success",
                    "Terhapus",
                    (res.pp_number || "Planning") + " berhasil dihapus."
                );
            },
            error: function (err) {
                ppHideModal("#modalDelete");
                ppClearStuckModalUi();
                $("#modalDelete .modal-body").html(
                    '<p id="text-delete" style="font-size:10pt"></p>'
                );
                if (typeof ResetLoadingButton === "function") {
                    ResetLoadingButton($btn, "Hapus Planning");
                }
                if (typeof handlePermissionError === "function" && handlePermissionError(err)) return;
                notifikasi("error", "Gagal Hapus", "Tidak bisa hapus planning");
            },
        });
    });

    // Draft: Edit → form Buat/Edit Production Planning (produk/qty).
    $(document).on("click", "#btn-pp-view-edit-planning", function () {
        if (!ppViewDetailCache) return;
        openPpEditPlanningForm(ppViewDetailCache);
    });

    // Released = konfirmasi WO; Edit → PIC/Skala/Armada + Simpan Perubahan.
    $(document).on("click", "#btn-pp-view-edit-assign", function () {
        if (!ppViewDetailCache) return;
        if (ppViewAssignEditMode) {
            // Batal edit → kembalikan snapshot
            if (ppViewAssignSnapshot) {
                ppViewDetailCache.items = ppSortItemsByPic(
                    JSON.parse(JSON.stringify(ppViewAssignSnapshot))
                );
            }
            ppSetViewAssignUiMode(false);
            return;
        }
        ppViewAssignSnapshot = JSON.parse(JSON.stringify(ppViewDetailCache.items || []));
        ppSetViewAssignUiMode(true);
    });

    $(document).on("click", "#btn-pp-view-save-assign", function () {
        if (!ppViewDetailCache || !ppViewAssignEditMode) return;
        var items = collectPpViewAssignItems();
        if (!items) return;
        syncPpViewAssignCacheFromForm();
        ppViewDetailCache.items = ppSortItemsByPic(ppViewDetailCache.items || []);
        ppViewAssignSnapshot = JSON.parse(JSON.stringify(ppViewDetailCache.items || []));
        ppSetViewAssignUiMode(false);
        if (typeof notifikasi === "function") {
            notifikasi("success", "Tersimpan", "Perubahan PIC / Skala / Armada siap dikonfirmasi");
        }
    });

    $(document).on("click", "#btn-pp-view-work-order", function () {
        if (!ppViewPlanningId || ppViewAssignEditMode) return;
        var items = collectPpViewAssignItems();
        if (!items) return;
        submitPpWorkOrder($(this), ppViewPlanningId, items);
    });

    $(document).on("click", "#btn-pp-view-release", function () {
        if ($(this).prop("disabled") || $(this).hasClass("disabled")) return;
        $("#modalViewPlanning").modal("hide");
        openPpApproveModal(ppViewPlanningId);
    });

    $(document).on("click", "#btn-confirm-approve-planning", function () {
        submitPpApprove($(this));
    });

    $("#btn-save-planning").on("click", function () {
        var $btn = $(this);

        var $prodCheck = $("#add_pp_product");
        var pdataCheck = $prodCheck.hasClass("select2-hidden-accessible")
            ? $prodCheck.select2("data")[0]
            : null;
        if (pdataCheck && pdataCheck.id) {
            if (typeof notifikasi === "function") {
                notifikasi(
                    "error",
                    "Belum Ditambahkan",
                    "Klik Tambah dulu untuk produk yang dipilih, baru Simpan."
                );
            }
            return;
        }

        var date = $("#add_pp_date").val() || "";
        var notes = $("#add_pp_notes").val() || "";

        $("#pp-form-items-body .pp-form-qty").each(function () {
            var idx = parseInt($(this).data("idx"), 10);
            var val = parseInt($(this).val(), 10);
            if (!isNaN(idx) && ppFormItems[idx] && val > 0) {
                ppFormItems[idx].qty = val;
            }
        });
        $("#pp-form-items-body .pp-form-unit").each(function () {
            var idx = parseInt($(this).data("idx"), 10);
            if (isNaN(idx) || !ppFormItems[idx]) return;
            var $opt = $(this).find("option:selected");
            ppFormItems[idx].unit = $(this).val() || ppFormItems[idx].unit;
            ppFormItems[idx].unit_id =
                $opt.data("unit-id") || ppFormItems[idx].unit_id;
        });

        if (!ppFormItems.length) {
            if (typeof notifikasi === "function") {
                notifikasi(
                    "error",
                    "Validasi Gagal",
                    "Tambahkan minimal 1 produk ke daftar rencana."
                );
            }
            return;
        }

        var dateIso = null;
        if (typeof moment === "function") {
            var dm = moment(
                date,
                ["D MMM YYYY", "DD MMM YYYY", "YYYY-MM-DD", "DD/MM/YYYY"],
                true
            );
            if (dm.isValid()) dateIso = dm.format("YYYY-MM-DD");
        }

        var items = ppFormItems.map(function (it) {
            return {
                sku: it.sku,
                product_name: it.product,
                product: it.product,
                product_variant_id: it.product_variant_id || null,
                qty: Number(it.qty) || 0,
                unit_id: it.unit_id || null,
                unit: it.unit || "—",
                unit_label: it.unit || "—",
            };
        });

        var isEdit = !!ppEditPlanningId;
        var payload = {
            pp_date: dateIso || date,
            notes: notes,
            items: items,
            _token: token,
        };
        if (isEdit) {
            payload.production_planning_id = ppEditPlanningId;
        }

        var saveHtml = $btn.html();
        $btn.data("pp-btn-html", saveHtml);
        if (typeof LoadingButton === "function") LoadingButton($btn);
        $.ajax({
            url: isEdit ? "/updateProductionPlanning" : "/insertProductionPlanning",
            method: "post",
            data: payload,
            headers: {
                "X-CSRF-TOKEN": token,
            },
            success: function (res) {
                if (typeof ResetLoadingButton === "function") {
                    ResetLoadingButton($btn, saveHtml);
                } else {
                    $btn.prop("disabled", false).html(saveHtml);
                }
                if (typeof feather !== "undefined") feather.replace();
                if (res && (res.status === 1 || res.status === true || res.production_planning_id)) {
                    var reopenId = isEdit ? ppEditPlanningId : null;
                    // Simpan sendiri yang reopen — jangan biarkan hidden.bs.modal dobel-buka.
                    ppEditReturnToViewId = null;
                    $("#modalAddPlanning").modal("hide");
                    resetAddPlanningForm();
                    if (typeof notifikasi === "function") {
                        notifikasi(
                            "success",
                            "Berhasil",
                            isEdit
                                ? "Planning " +
                                      (res.pp_number || "") +
                                      " diperbarui (" +
                                      items.length +
                                      " produk)."
                                : "Planning " +
                                      (res.pp_number || "") +
                                      " dibuat (" +
                                      items.length +
                                      " produk)."
                        );
                    }
                    refreshPpTable();
                    if (typeof refreshPpStageMiniTables === "function") {
                        refreshPpStageMiniTables();
                    }
                    if (reopenId) {
                        openPpViewModal(reopenId);
                    }
                    return;
                }
                if (typeof showPgErrorModal === "function") {
                    showPgErrorModal(
                        "Gagal Simpan",
                        (res && res.message) || "Gagal menyimpan planning."
                    );
                }
            },
            error: function (xhr) {
                if (typeof ResetLoadingButton === "function") {
                    ResetLoadingButton($btn, saveHtml);
                } else {
                    $btn.prop("disabled", false).html(saveHtml);
                }
                if (typeof feather !== "undefined") feather.replace();
                if (
                    typeof handlePermissionError === "function" &&
                    handlePermissionError(xhr)
                ) {
                    return;
                }
                if (typeof notifikasi === "function") {
                    notifikasi(
                        "error",
                        "Gagal",
                        "Tidak bisa simpan Production Planning."
                    );
                }
            },
        });
    });
});

var ppSkalaPending = null;
function ensurePpSkalaOptions(done) {
    if (PP_SKALA_OPTIONS.length) {
        if (typeof done === "function") done(PP_SKALA_OPTIONS);
        return;
    }
    if (!ppSkalaPending) {
        ppSkalaPending = $.get("/getProductionSkala")
            .done(function (e) {
                PP_SKALA_OPTIONS = Array.isArray(e) ? e : (e && e.original) || [];
            })
            .always(function () {
                ppSkalaPending = null;
            });
    }
    if (typeof done === "function") {
        ppSkalaPending.always(function () { done(PP_SKALA_OPTIONS); });
    }
}

var _ppViewDetailXhr = null;

/** Tampilkan / sembunyikan tombol footer modal view (pakai .is-visible untuk Edit). */
function ppSetViewFooterBtn(sel, show) {
    var $el = $(sel);
    if (!$el.length) return;
    if (show) {
        $el.addClass("is-visible").css("display", "inline-flex");
    } else {
        $el.removeClass("is-visible").hide();
    }
}

function ppResetViewFooterButtons() {
    ppSetViewFooterBtn("#btn-pp-view-edit-planning", false);
    ppSetViewFooterBtn("#btn-pp-view-edit-assign", false);
    $("#btn-pp-view-edit-assign").html('<i class="fe fe-edit me-1"></i> Edit');
    $("#btn-pp-view-edit-planning")
        .prop("disabled", false)
        .removeClass("disabled");
    ppSetViewFooterBtn("#btn-pp-view-save-assign", false);
    ppSetViewFooterBtn("#btn-pp-view-release", false);
    ppSetViewFooterBtn("#btn-pp-view-work-order", false);
    ppSetViewFooterBtn("#btn-pp-view-print-spk", false);
}

function ppSetViewTableLoading(on) {
    var $zone = $("#pp-view-table-zone");
    $zone.toggleClass("is-loading", !!on);
    $zone.find(".pp-view-table-loading").attr("aria-busy", on ? "true" : "false");
}

/** Prefill meta dari baris tabel / cache list (tanpa tunggu AJAX). */
function ppLookupPlanningHint(id, hint) {
    hint = hint && typeof hint === "object" ? hint : { status: hint || "" };
    var fromList = null;
    if (Array.isArray(PP_DATA)) {
        fromList = PP_DATA.find(function (r) {
            return Number(r.production_planning_id) === Number(id);
        });
    }
    return {
        status: String(
            hint.status ||
                (fromList && (fromList.status || fromList.pp_status)) ||
                ""
        ).toLowerCase(),
        code:
            hint.code ||
            (fromList && (fromList.code || fromList.pp_number)) ||
            "",
        date: hint.date || (fromList && fromList.date) || "",
    };
}

/** Buka modal segera: meta No/Tanggal dari baris; spinner hanya di zona tabel. */
function openPpViewModal(id, hintOrStatus) {
    id = Number(id || 0);
    if (!id) {
        notifikasi("error", "Gagal", "ID planning tidak valid");
        return;
    }
    var $modal = $("#modalViewPlanning");
    if (!$modal.length) {
        notifikasi("error", "Gagal", "Modal view tidak ditemukan di halaman");
        return;
    }

    if (_ppViewDetailXhr && typeof _ppViewDetailXhr.abort === "function") {
        try {
            _ppViewDetailXhr.abort();
        } catch (e) {}
    }

    ppClearStuckModalUi();

    ppViewPlanningId = id;
    ppApprovePlanningId = id;
    ppViewDetailCache = null;
    ppViewAssignSnapshot = null;
    ppViewAssignEditMode = false;

    var hint = ppLookupPlanningHint(id, hintOrStatus);
    $("#pp-view-code").text(hint.code || "…");
    $("#pp-view-date").text(hint.date || "…");
    $("#pp-view-status").html(
        hint.status
            ? ppStatusBadge(hint.status)
            : '<span class="text-muted small">Memuat…</span>'
    );
    $("#pp-view-notes").text("");
    $("#pp-view-stock-alert").hide().empty();
    $("#pp-view-items-body").empty();
    $("#pp-view-release-accordion").empty();
    $("#pp-view-release-accordion-wrap").hide();
    $("#pp-view-materials-wrap").hide();
    $("#pp-view-items-table-wrap").show();
    $("#btn-pp-view-release").prop("disabled", true).addClass("disabled");
    ppResetViewFooterButtons();
    $modal.removeClass("is-loading");
    ppSetViewTableLoading(true);

    var stHint = hint.status;
    $modal.removeClass("pg-modal--form pg-modal--confirm");
    if (stHint === "draft") {
        $modal.addClass("pg-modal--confirm");
        $("#pp-view-modal-title").text("Release to Production");
        $("#pp-view-subtitle").text("Cek stok bahan lalu release");
        if ($("#pp-view-icon-wrap").length) {
            $("#pp-view-icon-wrap").html(
                '<i class="fe fe-check-circle" id="pp-view-modal-icon"></i>'
            );
        }
    } else if (stHint === "released") {
        $modal.addClass("pg-modal--confirm");
        $("#pp-view-modal-title").text("Konfirmasi Work Order");
        $("#pp-view-subtitle").text(
            "Cek PIC / Skala / Armada — konfirmasi = In Production + cetak WO per PIC"
        );
        if ($("#pp-view-icon-wrap").length) {
            $("#pp-view-icon-wrap").html(
                '<i class="fe fe-check-circle" id="pp-view-modal-icon"></i>'
            );
        }
    } else {
        $modal.addClass("pg-modal--form");
        $("#pp-view-modal-title").text("Detail Production Planning");
        $("#pp-view-subtitle").text("Detail rencana produksi");
        if ($("#pp-view-icon-wrap").length) {
            $("#pp-view-icon-wrap").html(
                '<i class="fe fe-calendar" id="pp-view-modal-icon"></i>'
            );
        }
    }
    ppShowModal($modal);

    _ppViewDetailXhr = $.ajax({
        url: "/getProductionPlanningDetail",
        method: "get",
        data: { production_planning_id: id },
        success: function (d) {
            if (Number(ppViewPlanningId) !== id) return;
            try {
                if (!d || (!d.production_planning_id && !d.pp_number && !d.code)) {
                    ppSetViewTableLoading(false);
                    notifikasi(
                        "error",
                        "Gagal",
                        "Detail planning kosong / tidak ditemukan"
                    );
                    return;
                }
                ppViewDetailCache = d;
                $("#pp-view-code").text(d.pp_number || d.code || hint.code || "—");
                $("#pp-view-date").text(d.date || hint.date || "—");
            $("#pp-view-status").html(ppStatusBadge(d.status || d.pp_status));
                if (Number(d.wo_total || 0) > 0) {
                    $("#pp-view-status").append(
                        '<div class="mt-1">' + ppWoProgressBadge(d) + "</div>"
                    );
                }
            $("#pp-view-notes").text(d.notes ? "Catatan: " + d.notes : "");

                var st = d.status || d.pp_status;
                var isDraft = st === "draft";
                var canRelease = !!d.can_release;
                var canAssignWo = !!d.can_assign_wo;
                var isWoConfirm = st === "released" && canAssignWo;

                $("#pp-view-work-orders-list").empty();
                $("#pp-view-work-orders").hide();

                var showPrint =
                    ["released", "work_order", "inprod", "done"].indexOf(st) !==
                    -1;
                $("#btn-pp-view-print-spk").attr(
                    "href",
                    "/printProductionPlanning/" +
                        Number(d.production_planning_id || id)
                );

                $modal.removeClass("pg-modal--form pg-modal--confirm");
                ppResetViewFooterButtons();
                ppSetViewFooterBtn("#btn-pp-view-print-spk", showPrint);

                if (isDraft) {
                    renderPpViewDraftItems(d.items || []);
                    $modal.addClass("pg-modal--confirm");
                    $("#pp-view-modal-title").text("Release to Production");
                    $("#pp-view-subtitle").text(
                        d.notes || "Cek stok bahan lalu release"
                    );
                    if ($("#pp-view-icon-wrap").length) {
                        $("#pp-view-icon-wrap").html(
                            '<i class="fe fe-check-circle" id="pp-view-modal-icon"></i>'
                        );
                    } else {
                        $("#pp-view-modal-icon").attr(
                            "class",
                            "fe fe-check-circle"
                        );
                    }
                    // Draft: Edit = form insert PP (produk/qty), bukan PIC/Skala
                    ppSetViewFooterBtn("#btn-pp-view-edit-planning", true);
                    $("#btn-pp-view-edit-planning")
                        .prop("disabled", true)
                        .addClass("disabled");
                    if (canRelease) {
                        ppSetViewFooterBtn("#btn-pp-view-release", true);
                        $("#btn-pp-view-release")
                            .prop("disabled", true)
                            .addClass("disabled");
                    }
                    ppLoadDraftReleaseStockCheck(
                        d.production_planning_id || id
                    );
                } else if (isWoConfirm) {
                    d.items = ppSortItemsByPic(d.items || []);
                    ppViewDetailCache.items = d.items;
                    renderPpViewConfirmWoItems(d, false);
                    $modal.addClass("pg-modal--confirm");
                    $("#pp-view-modal-title").text("Konfirmasi Work Order");
                    $("#pp-view-subtitle").text(
                        "Cek PIC / Skala / Armada — konfirmasi = In Production + cetak WO per PIC"
                    );
                    if ($("#pp-view-icon-wrap").length) {
                        $("#pp-view-icon-wrap").html(
                            '<i class="fe fe-check-circle" id="pp-view-modal-icon"></i>'
                        );
                    } else {
                        $("#pp-view-modal-icon").attr(
                            "class",
                            "fe fe-check-circle"
                        );
                    }
                    ppSetViewFooterBtn("#btn-pp-view-edit-assign", true);
                    ppSetViewFooterBtn("#btn-pp-view-work-order", true);
                } else {
                    renderPpViewGroupedItems(d);
                    $modal.addClass("pg-modal--form");
                    $("#pp-view-modal-title").text("Detail Production Planning");
                    $("#pp-view-subtitle").text(
                        d.notes || "Detail rencana produksi"
                    );
                    if ($("#pp-view-icon-wrap").length) {
                        $("#pp-view-icon-wrap").html(
                            '<i class="fe fe-calendar" id="pp-view-modal-icon"></i>'
                        );
                    } else {
                        $("#pp-view-modal-icon").attr(
                            "class",
                            "fe fe-calendar"
                        );
                    }
                }

                ppSetViewTableLoading(false);
                if (typeof feather !== "undefined") feather.replace();
            } catch (err) {
                console.error("openPpViewModal render error:", err);
                ppSetViewTableLoading(false);
                notifikasi(
                    "error",
                    "Gagal",
                    "Gagal menampilkan detail: " +
                        (err && err.message ? err.message : "error")
                );
            }
        },
        error: function (err) {
            if (err && err.statusText === "abort") return;
            ppSetViewTableLoading(false);
            if (
                typeof handlePermissionError === "function" &&
                handlePermissionError(err)
            ) {
                return;
            }
            notifikasi("error", "Gagal", "Tidak bisa load detail planning");
        },
        complete: function () {
            _ppViewDetailXhr = null;
        },
    });
}

/** Toggle UI konfirmasi (hijau) ↔ edit assignment (biru + Simpan Perubahan). */
function ppSetViewAssignUiMode(editMode) {
    ppViewAssignEditMode = !!editMode;
    var $modal = $("#modalViewPlanning");
    $modal.removeClass("pg-modal--form pg-modal--confirm");

    if (ppViewDetailCache && ppViewDetailCache.items) {
        ppViewDetailCache.items = ppSortItemsByPic(ppViewDetailCache.items);
    }

    if (ppViewAssignEditMode) {
        $modal.addClass("pg-modal--form");
        $("#pp-view-modal-title").text("Edit Assignment");
        $("#pp-view-subtitle").text("Ubah PIC / Skala / Armada, lalu simpan perubahan");
        if ($("#pp-view-icon-wrap").length) {
            $("#pp-view-icon-wrap").html('<i class="fe fe-edit" id="pp-view-modal-icon"></i>');
        } else {
            $("#pp-view-modal-icon").attr("class", "fe fe-edit");
        }
        ppSetViewFooterBtn("#btn-pp-view-edit-assign", true);
        $("#btn-pp-view-edit-assign").html('<i class="fe fe-x me-1"></i> Batal');
        ppSetViewFooterBtn("#btn-pp-view-save-assign", true);
        ppSetViewFooterBtn("#btn-pp-view-work-order", false);
    } else {
        $modal.addClass("pg-modal--confirm");
        $("#pp-view-modal-title").text("Konfirmasi Work Order");
        $("#pp-view-subtitle").text(
            "Cek PIC / Skala / Armada — konfirmasi = In Production + cetak WO per PIC"
        );
        if ($("#pp-view-icon-wrap").length) {
            $("#pp-view-icon-wrap").html('<i class="fe fe-check-circle" id="pp-view-modal-icon"></i>');
        } else {
            $("#pp-view-modal-icon").attr("class", "fe fe-check-circle");
        }
        ppSetViewFooterBtn("#btn-pp-view-edit-assign", true);
        $("#btn-pp-view-edit-assign").html('<i class="fe fe-edit me-1"></i> Edit');
        ppSetViewFooterBtn("#btn-pp-view-save-assign", false);
        ppSetViewFooterBtn("#btn-pp-view-work-order", true);
    }

    renderPpViewConfirmWoItems(ppViewDetailCache, ppViewAssignEditMode);
    if (typeof feather !== "undefined") feather.replace();
}

/**
 * Modal konfirmasi WO (status Released): tampilkan PIC/Skala/Armada;
 * mode edit = select2 di tempat (tanpa modal Work Order terpisah).
 */
function renderPpViewConfirmWoItems(d, editMode) {
    $("#pp-view-materials-wrap").hide();
    $("#pp-view-materials-body").empty();
    $("#pp-view-release-accordion").empty();
    $("#pp-view-release-accordion-wrap").hide();
    $("#pp-view-items-table-wrap").show();
    $("#pp-view-items-head").html(
        '<th style="min-width:150px;">PIC</th>' +
            '<th style="min-width:180px;">Produk</th>' +
            '<th class="text-center" style="width:70px;">Qty</th>' +
            '<th style="width:70px;">Satuan</th>' +
            '<th style="min-width:140px;">Skala</th>' +
            '<th style="min-width:140px;">Armada</th>'
    );

    var items = ppSortItemsByPic((d && d.items) || []);
    if (d) d.items = items;
            var body = "";
    items.forEach(function (it, idx) {
        var ppiId = it.ppi_id || "";
        var picName = it.pic_name || (it.pic_staff_id ? "PIC #" + it.pic_staff_id : "—");
        var skalaLabel = it.skala_label || it.skala_code || "—";
        var armadaLabel = it.armada_name || it.armada_label || "—";
        body +=
            '<tr class="pp-view-assign-row" data-ppi-id="' +
            ppiId +
            '" data-skala-id="' +
            (it.production_skala_id || "") +
            '" data-pic-id="' +
            (it.pic_staff_id || "") +
            '" data-armada-id="' +
            (it.armada_customer_id || "") +
            '">';
        if (editMode) {
            body +=
                '<td><select class="form-select form-select-sm pp-view-pic" id="pp_view_pic_' +
                idx +
                '" style="width:100%;"><option value=""></option></select></td>';
        } else {
            body +=
                '<td><div class="fw-bold text-dark d-flex align-items-center gap-1" style="font-size:13px;">' +
                '<i class="fe fe-user"></i> ' +
                $("<div>").text(picName).html() +
                "</div></td>";
        }
        body +=
            "<td>" +
            '<div class="fw-semibold text-dark">' +
            $("<div>").text(it.product || it.product_name || "—").html() +
            "</div>" +
            '<div class="pp-wo-sku font-monospace">' +
            $("<div>").text(it.sku || "").html() +
            "</div></td>" +
            '<td class="text-center fw-semibold">' +
            ppFormatNumber(it.qty) +
            "</td>" +
            "<td>" +
            $("<div>").text(it.unit || it.unit_label || "—").html() +
            "</td>";
        if (editMode) {
            body +=
                '<td><select class="form-select form-select-sm pp-view-skala" id="pp_view_skala_' +
                idx +
                '" style="width:100%;"></select></td>' +
                '<td><select class="form-select form-select-sm pp-view-armada" id="pp_view_armada_' +
                idx +
                '" style="width:100%;"><option value=""></option></select></td>';
        } else {
            body +=
                "<td>" +
                $("<div>").text(skalaLabel).html() +
                "</td>" +
                "<td>" +
                $("<div>").text(armadaLabel).html() +
                "</td>";
        }
        body += "</tr>";
    });
    $("#pp-view-items-body").html(
        body || '<tr><td colspan="6" class="text-center text-muted">Tidak ada item</td></tr>'
    );

    if (!editMode) return;

    ensurePpSkalaOptions(function (skalas) {
        var $parent = $("#modalViewPlanning");
        var skalaOpts = '<option value="">Pilih skala...</option>';
        skalas.forEach(function (m) {
            skalaOpts +=
                '<option value="' +
                m.production_skala_id +
                '">' +
                $("<div>").text(ppSkalaOptionLabel(m)).html() +
                "</option>";
        });
        items.forEach(function (it, idx) {
            var $skala = $("#pp_view_skala_" + idx);
            if ($skala.length) {
                $skala.html(skalaOpts);
                if (typeof $skala.select2 === "function") {
                    if ($skala.hasClass("select2-hidden-accessible")) $skala.select2("destroy");
                    $skala.select2({
                        width: "100%",
                        dropdownParent: $parent,
                        placeholder: "Pilih skala...",
                        allowClear: true,
                    });
                }
                if (it.production_skala_id) $skala.val(String(it.production_skala_id)).trigger("change");
            }
            if (typeof autocompleteStaff === "function") {
                autocompleteStaff("#pp_view_pic_" + idx, $parent);
                if (it.pic_staff_id) {
                    $("#pp_view_pic_" + idx)
                        .append(
                            new Option(
                                it.pic_name || "PIC #" + it.pic_staff_id,
                                it.pic_staff_id,
                                true,
                                true
                            )
                        )
                        .trigger("change");
                }
            }
            if (typeof autocompleteCustomer === "function") {
                autocompleteCustomer("#pp_view_armada_" + idx, $parent);
                if (it.armada_customer_id) {
                    $("#pp_view_armada_" + idx)
                        .append(
                            new Option(
                                it.armada_name || it.armada_label || "Armada #" + it.armada_customer_id,
                                it.armada_customer_id,
                                true,
                                true
                            )
                        )
                        .trigger("change");
                }
            }
        });
    });
}

/** Sinkron pilihan form edit → cache detail (label + id). */
function syncPpViewAssignCacheFromForm() {
    if (!ppViewDetailCache || !ppViewAssignEditMode) return;
    $("#pp-view-items-body tr.pp-view-assign-row").each(function () {
        var $tr = $(this);
        var ppiId = Number($tr.attr("data-ppi-id"));
        var skalaId = $tr.find(".pp-view-skala").val();
        var picId = $tr.find(".pp-view-pic").val();
        var armadaId = $tr.find(".pp-view-armada").val();
        (ppViewDetailCache.items || []).forEach(function (it) {
            if (Number(it.ppi_id) !== ppiId) return;
            if (skalaId) {
                it.production_skala_id = parseInt(skalaId, 10);
                it.skala_label = $tr.find(".pp-view-skala option:selected").text() || it.skala_label;
            }
            if (picId) {
                it.pic_staff_id = parseInt(picId, 10);
                it.pic_name = $tr.find(".pp-view-pic option:selected").text() || it.pic_name;
            }
            it.armada_customer_id = armadaId ? parseInt(armadaId, 10) : null;
            it.armada_name = armadaId
                ? $tr.find(".pp-view-armada option:selected").text() || it.armada_name
                : "—";
        });
    });
    ppViewDetailCache.items = ppSortItemsByPic(ppViewDetailCache.items || []);
}

/** Ambil PIC/Skala/Armada dari baris konfirmasi (edit select atau data-* read-only). */
function collectPpViewAssignItems() {
    if (ppViewAssignEditMode) syncPpViewAssignCacheFromForm();
    var items = [];
    var valid = true;
    $("#pp-view-items-body tr.pp-view-assign-row").each(function () {
        var $tr = $(this);
        var ppiId = parseInt($tr.attr("data-ppi-id"), 10);
        var skalaId;
        var picId;
        var armadaId;
        if (ppViewAssignEditMode) {
            skalaId = $tr.find(".pp-view-skala").val();
            picId = $tr.find(".pp-view-pic").val();
            armadaId = $tr.find(".pp-view-armada").val();
            $tr.find("select").removeClass("is-invalid");
            if (!skalaId || !picId) {
                valid = false;
                if (!skalaId) $tr.find(".pp-view-skala").addClass("is-invalid");
                if (!picId) $tr.find(".pp-view-pic").addClass("is-invalid");
                return;
            }
        } else {
            skalaId = $tr.attr("data-skala-id");
            picId = $tr.attr("data-pic-id");
            armadaId = $tr.attr("data-armada-id");
            if (!skalaId || !picId) {
                valid = false;
                return;
            }
        }
        items.push({
            ppi_id: ppiId,
            production_skala_id: parseInt(skalaId, 10),
            pic_staff_id: parseInt(picId, 10),
            armada_customer_id: parseInt(armadaId, 10) || null,
        });
    });
    if (!valid || !items.length) {
        notifikasi(
            "error",
            "Validasi Gagal",
            ppViewAssignEditMode
                ? "Isi PIC dan Skala untuk semua item"
                : "PIC/Skala belum lengkap — klik Edit untuk melengkapi"
        );
        return null;
    }
    return items;
}

/** Draft: placeholder sampai cek stok → accordion per produk. */
function renderPpViewDraftItems(items) {
    $("#pp-view-materials-wrap").hide();
    $("#pp-view-materials-body").empty();
    $("#pp-view-items-table-wrap").hide();
    $("#pp-view-items-body").empty();
    var n = (items || []).length;
    $("#pp-view-release-accordion").html(
        '<div class="py-4 text-center text-muted small">' +
            '<span class="spinner-border spinner-border-sm me-2 text-primary"></span>Memuat ' +
            n +
            " produk &amp; cek stok bahan mentah…" +
            "</div>"
    );
    $("#pp-view-release-accordion-wrap").show();
}

/** Released+: grouping PIC / Work Order. */
function renderPpViewGroupedItems(d) {
    $("#pp-view-materials-wrap").hide();
    $("#pp-view-materials-body").empty();
    $("#pp-view-release-accordion").empty();
    $("#pp-view-release-accordion-wrap").hide();
    $("#pp-view-items-table-wrap").show();
    $("#pp-view-items-head").html(
        '<th style="min-width:170px;">PIC / Work Order</th>' +
            '<th style="min-width:180px;">Produk</th>' +
            '<th class="text-center" style="width:70px;">Qty</th>' +
            '<th style="width:70px;">Satuan</th>' +
            '<th style="min-width:110px;">Skala</th>' +
            '<th style="min-width:130px;">Armada</th>' +
            '<th class="text-center" style="width:110px;">Status</th>' +
            '<th class="text-center no-sort" style="width:105px;">Aksi</th>'
    );

    var wos = d.work_orders || [];
    var woByPic = {};
    wos.forEach(function (wo) {
        if (wo.pic_staff_id) woByPic[Number(wo.pic_staff_id)] = wo;
    });

    var picGroups = [];
    var picMap = {};
            (d.items || []).forEach(function (it) {
        var key = it.pic_staff_id
            ? "pic_" + it.pic_staff_id
            : it.pic_name
              ? "name_" + it.pic_name
              : "unassigned";
        if (!picMap[key]) {
            picMap[key] = {
                pic_staff_id: it.pic_staff_id,
                pic_name:
                    it.pic_name ||
                    (it.pic_staff_id ? "PIC #" + it.pic_staff_id : "Belum ditentukan"),
                wo: it.pic_staff_id ? woByPic[Number(it.pic_staff_id)] : null,
                items: [],
            };
            picGroups.push(picMap[key]);
        }
        picMap[key].items.push(it);
    });

    var body = "";
    picGroups.forEach(function (group, groupIdx) {
        var groupRows = group.items.length;
        var wo = group.wo;
        var hasWo = !!(wo && (wo.print_url || wo.wo_number));
        var printUrl = $("<div>").text((wo && wo.print_url) || "#").html();
        var woNum = $("<div>").text((wo && wo.wo_number) || "").html();
        var closed = !!(wo && wo.is_closed);
        var statusBadge = wo
            ? ppWoExecBadge(closed ? "done" : wo.execution_status || "inprod")
            : '<span class="text-muted">—</span>';
        var picIcon = group.pic_staff_id ? "fe fe-user" : "fe fe-user-x text-muted";

        group.items.forEach(function (it, idx) {
            body += '<tr data-pp-pic-group="' + groupIdx + '">';
            if (idx === 0) {
                body +=
                    '<td rowspan="' +
                    groupRows +
                    '" class="align-middle pp-pic-cell">' +
                    '<div class="fw-bold text-dark d-flex align-items-center gap-1" style="font-size:13px;">' +
                    '<i class="' +
                    picIcon +
                    '"></i> ' +
                    $("<div>").text(group.pic_name).html() +
                    "</div>" +
                    (woNum
                        ? '<div class="small font-monospace text-muted mt-0.5" style="font-size:11px;">' +
                          woNum +
                          "</div>"
                        : "") +
                    "</td>";
            }
            body +=
                    "<td>" +
                '<div class="fw-semibold text-dark">' +
                    $("<div>").text(it.product || it.product_name || "—").html() +
                "</div>" +
                    '<div class="small text-muted font-monospace">' +
                    $("<div>").text(it.sku || "").html() +
                    "</div></td>" +
                '<td class="text-center fw-semibold">' +
                    ppFormatNumber(it.qty) +
                    "</td>" +
                    "<td>" +
                    $("<div>").text(it.unit || it.unit_label || "—").html() +
                    "</td>" +
                    "<td>" +
                    $("<div>").text(it.skala_label || it.skala_code || "—").html() +
                    "</td>" +
                    "<td>" +
                    $("<div>").text(it.armada_name || "—").html() +
                "</td>";
            if (idx === 0) {
                body +=
                    '<td rowspan="' +
                    groupRows +
                    '" class="text-center align-middle border-start">' +
                    statusBadge +
                    "</td>" +
                    '<td rowspan="' +
                    groupRows +
                    '" class="text-center align-middle border-start">' +
                    (hasWo
                        ? '<a href="' +
                          printUrl +
                          '" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary pp-btn-print-wo d-inline-flex align-items-center gap-1 px-2.5 py-1" style="font-size:11.5px;border-radius:6px;font-weight:600;white-space:nowrap;" title="Cetak Work Order ' +
                          woNum +
                          '">' +
                          '<i class="fe fe-printer"></i> <span>Cetak WO</span>' +
                          "</a>"
                        : '<span class="text-muted small">—</span>') +
                    "</td>";
            }
            body += "</tr>";
        });
    });

            $("#pp-view-items-body").html(
        body || '<tr><td colspan="8" class="text-center text-muted">Tidak ada item</td></tr>'
    );
}

$(document)
    .off("mouseenter.ppViewGroupHover mouseleave.ppViewGroupHover")
    .on("mouseenter.ppViewGroupHover", "#pp-view-items-body tr[data-pp-pic-group]", function () {
        var grp = $(this).attr("data-pp-pic-group");
        $("#pp-view-items-body tr.is-pic-group-hover").removeClass("is-pic-group-hover");
        if (grp !== undefined && grp !== "") {
            $('#pp-view-items-body tr[data-pp-pic-group="' + grp + '"]').addClass("is-pic-group-hover");
        }
    })
    .on("mouseleave.ppViewGroupHover", "#pp-view-items-body", function () {
        $("#pp-view-items-body tr.is-pic-group-hover").removeClass("is-pic-group-hover");
    });

/** Qty desimal ringan (match formatShortageQty backend). */
function ppFmtShortageQty(n) {
    var x = Number(n);
    if (!isFinite(x)) return "0";
    var rounded = Math.round(x * 100) / 100;
    if (Math.abs(rounded - Math.round(rounded)) < 0.001) {
        return ppFormatNumber(Math.round(rounded));
    }
    return String(rounded);
}

/** Unified Tree Table: Baris produk dengan sub-row bahan mentah tanpa card box / card dalam card */
function ppRenderReleaseAccordion(itemGroups) {
    var $acc = $("#pp-view-release-accordion");
    var groups = itemGroups || [];
    if (!groups.length) {
        $acc.html(
            '<div class="py-4 text-center text-muted small border-top border-bottom">Tidak ada produk / resep terdaftar.</div>'
        );
        $("#pp-view-release-accordion-wrap").show();
        return;
    }

    var body = "";
    groups.forEach(function (g, idx) {
        var ok = !!g.ok;
        var open = !ok; // kurang → open; cukup → closed
        var badge = ok
            ? '<span class="pp-stock-pill pp-stock-pill--ok">Cukup</span>'
            : '<span class="pp-stock-pill pp-stock-pill--short">Kurang</span>';
        var matCount = (g.materials || []).length;
        var matBadge = matCount > 0
            ? '<span class="badge bg-white text-dark border ms-2 fw-semibold px-2 py-1 rounded-pill" style="font-size:10.5px;box-shadow:0 1px 2px rgba(0,0,0,0.03);"><i class="fe fe-layers me-1 text-primary"></i>' + matCount + ' Bahan</span>'
            : '<span class="badge bg-light text-muted border ms-2 fw-normal px-2 py-1 rounded-pill" style="font-size:10.5px;">Tanpa Resep</span>';
        var unitProd = $("<div>").text(g.unit_name || "—").html();

        // Baris Produk Utama (Header Accordion)
        body +=
            '<tr class="pp-rel-prod-row' +
            (ok ? "" : " is-short") +
            (open ? " is-expanded" : "") +
            '" data-prod-idx="' + idx + '" role="button" title="Klik untuk buka / tutup rincian bahan">' +
            '<td>' +
                '<div class="d-flex align-items-center flex-wrap gap-1">' +
                    '<span class="pp-rel-prod-name">' + $("<div>").text(g.product_name || "Produk").html() + '</span>' +
                    matBadge +
                '</div>' +
            '</td>' +
            '<td class="text-start"><span class="pp-rel-sku">' + $("<div>").text(g.sku || "—").html() + '</span></td>' +
            '<td class="text-center"><span class="fw-semibold text-dark">' + ppFormatNumber(g.qty) + '</span></td>' +
            '<td class="text-center text-muted">—</td>' +
            '<td class="text-center"><span class="text-dark">' + unitProd + '</span></td>' +
            '<td class="text-center">' + badge + '</td>' +
            '<td class="text-center">' +
                '<span class="pp-rel-chevron-wrap"><i class="fe fe-chevron-down pp-rel-chevron"></i></span>' +
            '</td>' +
            '</tr>';

        // Sub-rows Bahan Mentah (Body Accordion)
        if (matCount > 0) {
            (g.materials || []).forEach(function (m, mIdx) {
                var mok = !!m.ok;
                var isLast = mIdx === (g.materials.length - 1);
                var unitMat = $("<div>").text(m.unit_name || "—").html();
                body +=
                    '<tr class="pp-rel-mat-row pp-rel-mat-for-' + idx + (isLast ? " pp-rel-mat-last" : "") + (mok ? "" : " table-danger") + (ok ? " parent-ok" : " parent-short") + '"' +
                    (open ? "" : ' style="display:none;"') +
                    '>' +
                    '<td class="ps-4">' +
                        '<div class="d-flex align-items-center gap-2">' +
                            '<span class="text-muted d-inline-flex align-items-center justify-content-center" style="width:16px;height:16px;"><i class="fe fe-corner-down-right" style="font-size:13px;color:#94a3b8;"></i></span>' +
                            '<span class="pp-rel-mat-name">' + $("<div>").text(m.supplies_name || "Bahan").html() + '</span>' +
                        '</div>' +
                    '</td>' +
                    '<td class="text-start text-muted">—</td>' +
                    '<td class="text-center fw-semibold text-dark">' +
                        $("<div>").text(ppFmtShortageQty(m.needed)).html() +
                    '</td>' +
                    '<td class="text-center text-dark fw-medium">' +
                        $("<div>").text(ppFmtShortageQty(m.available)).html() +
                    '</td>' +
                    '<td class="text-center text-dark">' + unitMat + '</td>' +
                    '<td class="text-center">' +
                        (mok
                            ? '<span class="pp-stock-pill pp-stock-pill--ok">Cukup</span>'
                            : '<span class="pp-stock-pill pp-stock-pill--short">Kurang</span>') +
                    '</td>' +
                    '<td></td>' +
                    '</tr>';
            });
            } else {
            body +=
                '<tr class="pp-rel-mat-row pp-rel-mat-for-' + idx + ' pp-rel-mat-last' + (ok ? " parent-ok" : " parent-short") + '"' +
                (open ? "" : ' style="display:none;"') +
                '>' +
                '<td colspan="7" class="text-center text-muted small py-2 fst-italic ps-4">' +
                    'Tidak ada bahan mentah dalam resep produk ini' +
                '</td>' +
                '</tr>';
        }
    });

    $acc.html(
        '<div class="table-responsive mb-0">' +
            '<table class="table table-hover mb-0 align-middle pp-rel-table">' +
            "<thead><tr>" +
            '<th style="width:32%;min-width:180px;">Produk / Bahan Mentah</th>' +
            '<th class="text-start" style="width:14%;min-width:90px;">SKU</th>' +
            '<th class="text-center" style="width:12%;min-width:100px;">Dibuat / Dibutuhkan</th>' +
            '<th class="text-center" style="width:12%;min-width:80px;">Stok Gudang</th>' +
            '<th class="text-center" style="width:10%;min-width:70px;">Satuan</th>' +
            '<th class="text-center" style="width:12%;min-width:85px;">Status</th>' +
            '<th class="text-center no-sort" style="width:8%;min-width:40px;"></th>' +
            "</tr></thead><tbody>" +
            body +
            "</tbody></table></div>"
    );

    // Toggle expand/collapse baris sub-item saat baris produk diklik
    $acc
        .off("click.ppRel", ".pp-rel-prod-row")
        .on("click.ppRel", ".pp-rel-prod-row", function () {
            var $row = $(this);
            var idx = $row.data("prod-idx");
            var $matRows = $acc.find(".pp-rel-mat-for-" + idx);
            var isExpanded = $row.hasClass("is-expanded");

            if (isExpanded) {
                $row.removeClass("is-expanded");
                $matRows.hide();
            } else {
                $row.addClass("is-expanded");
                $matRows.show();
            }
        });

    if (typeof feather !== "undefined") feather.replace();

    $("#pp-view-release-accordion-wrap").show();
    $("#pp-view-items-table-wrap").hide();
    $("#pp-view-materials-wrap").hide();
}

/** Async: accordion bahan per produk → disable Release jika agregat kurang. */
var _ppReleaseStockXhr = null;
function ppLoadDraftReleaseStockCheck(ppId) {
    var $btn = $("#btn-pp-view-release");
    var $edit = $("#btn-pp-view-edit-planning");
    var $alert = $("#pp-view-stock-alert");
    $("#pp-view-materials-wrap").hide();
    $("#pp-view-materials-body").empty();
    // Saat cek stok: Edit + Release disabled (tunggu hasil).
    $btn.prop("disabled", true).addClass("disabled");
    $edit.prop("disabled", true).addClass("disabled");
    $alert
        .html(
            '<div class="alert alert-light border text-muted py-2 px-3 mb-0">' +
                '<span class="spinner-border spinner-border-sm me-2"></span>Memeriksa stok bahan mentah sesuai resep…' +
                "</div>"
        )
        .show();

    if (_ppReleaseStockXhr && typeof _ppReleaseStockXhr.abort === "function") {
        try {
            _ppReleaseStockXhr.abort();
        } catch (e) {}
    }

    _ppReleaseStockXhr = $.ajax({
        url: "/checkProductionPlanningRelease",
        method: "get",
        data: { production_planning_id: ppId },
        success: function (res) {
            ppRenderReleaseAccordion(res.items || []);

            // can_release = agregat seluruh PP (bahan dipakai bersama antar produk)
            var can = !!res.can_release;
            $btn.prop("disabled", !can).toggleClass("disabled", !can);
            $edit.prop("disabled", false).removeClass("disabled");

            if (can) {
                $alert
                    .html(
                        '<div class="alert alert-success d-flex align-items-center gap-2 py-2 px-3 mb-0" style="border-radius:8px;font-size:13px;">' +
                            '<i class="fe fe-check-circle fs-6"></i>' +
                            '<div>Stok <strong>bahan mentah</strong> mencukupi (sesuai resep) — siap <strong>Release to Production</strong>.</div>' +
                        '</div>'
                    )
                    .show();
            } else {
                var msg = res.message || "Stok bahan mentah / resep tidak memenuhi syarat Release.";
                if (res.shortages && res.shortages.length) {
                    msg +=
                        "\n" +
                        res.shortages
                            .map(function (s) {
                                var butuh =
                                    s.needed_text ||
                                    (s.needed != null ? String(s.needed) : "?");
                                var stok =
                                    s.available_text ||
                                    (s.available != null ? String(s.available) : "?");
                                return (
                                    "• " +
                                    (s.supplies_name || s.label || "Bahan") +
                                    " — butuh " +
                                    butuh +
                                    ", stok " +
                                    stok
                                );
                            })
                            .join("\n");
                }
                $alert
                    .html(
                        '<div class="alert alert-danger d-flex align-items-start gap-2 py-2.5 px-3 mb-0" style="border-radius:8px;font-size:13px;">' +
                            '<i class="fe fe-alert-triangle fs-6 mt-0.5"></i>' +
                            '<div>' +
                                '<div class="fw-bold mb-0.5">' + $("<div>").text(res.header || "Tidak bisa Release").html() + '</div>' +
                                '<div style="white-space:pre-wrap;">' + $("<div>").text(msg).html() + '</div>' +
                            '</div>' +
                        '</div>'
                    )
                    .show();
            }
            if (typeof feather !== "undefined") feather.replace();
        },
        error: function (xhr) {
            if (xhr && xhr.statusText === "abort") return;
            if (typeof handlePermissionError === "function" && handlePermissionError(xhr)) {
                return;
            }
            $btn.prop("disabled", true).addClass("disabled");
            $edit.prop("disabled", false).removeClass("disabled");
            $alert
                .html(
                    '<div class="alert alert-warning border py-2 px-3 mb-0">Gagal cek stok. Tutup &amp; buka ulang modal, atau coba lagi.</div>'
                )
                .show();
        },
        complete: function () {
            _ppReleaseStockXhr = null;
        },
    });
}

function openPpApproveModal(id) {
    if (!id) return;
    ppApprovePlanningId = id;
    ensurePpSkalaOptions();
    $.ajax({
        url: "/getProductionPlanningDetail",
        method: "get",
        data: { production_planning_id: id },
        success: function (d) {
            if ((d.status || d.pp_status) !== "draft") {
                notifikasi("error", "Tidak bisa Release", "Hanya draft yang bisa di-release");
                return;
            }
            $("#pp-approve-code").text(d.pp_number || d.code || "—");
            ensurePpSkalaOptions(function(skalas) {
                $('#pp-release-items').html((d.items||[]).map(function(it,i){
                    var options = '<option value="">Pilih skala</option>';
                    skalas.forEach(function(sk){
                        var isSel = (it.production_skala_id && Number(it.production_skala_id) === Number(sk.production_skala_id)) ? ' selected' : '';
                        options += '<option value="'+Number(sk.production_skala_id)+'"'+isSel+'>'+$("<div>").text(ppSkalaOptionLabel(sk)).html()+'</option>';
                    });
                    var qtyText = (it.qty != null ? '<div class="small text-muted mt-0.5" style="font-size:11.5px;">Target: <strong class="text-dark">' + it.qty + ' ' + $("<div>").text(it.unit||it.unit_label||'').html() + '</strong></div>' : '');
                    return '<tr data-ppi="'+it.ppi_id+'">' +
                        '<td><div class="fw-bold text-dark" style="font-size:13.5px;">'+$("<div>").text(it.product||it.product_name).html()+'</div>' + qtyText + '</td>' +
                        '<td><select class="form-select pp-release-skala" id="pp-release-skala-'+i+'" style="width:100%;">'+options+'</select></td>' +
                        '<td><select class="form-select pp-release-pic" id="pp-release-pic-'+i+'" style="width:100%;"><option value=""></option></select></td>' +
                        '<td><select class="form-select pp-release-armada" id="pp-release-armada-'+i+'" style="width:100%;"></select></td>' +
                        '</tr>';
                }).join(''));
                var $modal = $("#modalApprovePlanning");
                $modal.modal("show");
                setTimeout(function () {
                    (d.items||[]).forEach(function(it,i){
                        var $skala = $("#pp-release-skala-" + i);
                        if ($skala.length && typeof $skala.select2 === "function") {
                            if ($skala.hasClass("select2-hidden-accessible")) {
                                $skala.select2("destroy");
                            }
                            $skala.select2({
                                width: "100%",
                                dropdownParent: $modal,
                                placeholder: "Pilih skala",
                                allowClear: true,
                            });
                            if (it.production_skala_id) {
                                $skala.val(String(it.production_skala_id)).trigger("change");
                            }
                        }
                        if (typeof autocompleteStaff === "function") {
                            autocompleteStaff("#pp-release-pic-" + i, $modal);
                            if (it.pic_staff_id) {
                                $("#pp-release-pic-" + i)
                                    .append(
                                        new Option(
                                            it.pic_name || "PIC #" + it.pic_staff_id,
                                            it.pic_staff_id,
                                            true,
                                            true
                                        )
                                    )
                                    .trigger("change");
                            }
                        }
                        autocompleteCustomer('#pp-release-armada-'+i, $modal);
                        if (it.armada_customer_id) {
                            $('#pp-release-armada-'+i).append(new Option(it.armada_name || ('Armada #' + it.armada_customer_id), it.armada_customer_id, true, true)).trigger('change');
                        }
                    });
                }, 150);
            });
        },
        error: function (err) {
            if (typeof handlePermissionError === "function" && handlePermissionError(err)) return;
            notifikasi("error", "Gagal", "Tidak bisa load detail untuk release");
        },
    });
}

function submitPpApprove($btn) {
    if (!ppApprovePlanningId) return;
    if (typeof LoadingButton === "function") LoadingButton($btn);
    var btnHtml = '<i class="fe fe-check me-1"></i> Release to Production';
    $.ajax({
        url: "/approveProductionPlanning",
        method: "post",
        data: {
            production_planning_id: ppApprovePlanningId,
            items: $('#pp-release-items tr').map(function(){
                return {
                    ppi_id: $(this).data('ppi'),
                    production_skala_id: $(this).find('.pp-release-skala').val(),
                    pic_staff_id: $(this).find('.pp-release-pic').val(),
                    armada_customer_id: $(this).find('.pp-release-armada').val()
                };
            }).get(),
            _token: token,
        },
        success: function (res) {
            if (typeof ResetLoadingButton === "function") {
                ResetLoadingButton($btn, btnHtml);
            }
            if (res && res.status == 1) {
            $("#modalViewPlanning").modal("hide");
            $("#modalApprovePlanning").modal("hide");
            refreshPpTable();
            if (typeof refreshPpJobTable === "function") refreshPpJobTable();
                if (typeof refreshPpStageMiniTables === "function") refreshPpStageMiniTables();
            notifikasi(
                "success",
                "Berhasil Release",
                    (res.pp_number || "Planning") +
                        " Released to Production. Surat Perintah Kerja dapat dicetak melalui ikon printer atau Detail Planning."
                );
                return;
            }
            // Stock / resep / satuan — modal sama produksi lama
            if (
                res &&
                (res.shortages ||
                    res.code === "recipe_needs_update" ||
                    res.header === "Stock Tidak Mencukupi" ||
                    res.header === "Satuan Resep Tidak Aktif" ||
                    res.header === "Resep Tidak Ditemukan" ||
                    res.header === "Gagal Insert" ||
                    res.header === "Item Planning Tidak Valid" ||
                    res.header === "Gudang Tidak Valid" ||
                    res.header === "Tujuan Hasil Produksi Tidak Valid")
            ) {
                ppHandleStockCheckError(res, res.bom_id || null);
                return;
            }
            notifikasi(
                "error",
                "Gagal Release",
                (res && res.message) || "Gagal release"
            );
        },
        error: function (err) {
            if (typeof ResetLoadingButton === "function") {
                ResetLoadingButton($btn, btnHtml);
            }
            if (typeof handlePermissionError === "function" && handlePermissionError(err)) return;
            notifikasi("error", "Gagal Release", "Tidak bisa release planning");
        },
    });
}

function openPpWorkOrderModal(id) {
    if (!id) return;
    ppWorkOrderPlanningId = id;
    var skalaReady = $.Deferred();
    ensurePpSkalaOptions(function (options) { skalaReady.resolve(options); });
    var detail = $.get("/getProductionPlanningDetail", { production_planning_id: id });
    $.when(skalaReady, detail)
        .done(function (skalas, response) {
            if (id !== ppWorkOrderPlanningId) return;
            var d = response[0];
            if ((d.status || d.pp_status) !== "released") {
                notifikasi("error", "Tidak bisa Work Order", "Hanya status Released yang bisa masuk Work Order");
                return;
            }
            $("#pp-wo-code").text(
                d.spkp_number
                    ? d.spkp_number + " · " + (d.pp_number || d.code || "")
                    : d.pp_number || d.code || "—"
            );
            var skalaOpts = '<option value="">Pilih skala...</option>';
            skalas.forEach(function (m) {
                skalaOpts +=
                    '<option value="' +
                    m.production_skala_id +
                    '">' +
                    $("<div>").text(ppSkalaOptionLabel(m)).html() +
                    "</option>";
            });
            var body = "";
            (d.items || []).forEach(function (it, idx) {
                body +=
                    '<tr data-ppi-id="' +
                    it.ppi_id +
                    '">' +
                    "<td>" +
                    $("<div>").text(it.product || it.product_name || "—").html() +
                    '<div class="small text-muted font-monospace">' +
                    $("<div>").text(it.sku || "").html() +
                    "</div></td>" +
                    '<td class="text-end">' +
                    ppFormatNumber(it.qty) +
                    "</td>" +
                    "<td>" +
                    $("<div>").text(it.unit || "—").html() +
                    "</td>" +
                    '<td><select class="form-select form-select-sm pp-wo-skala" id="pp_wo_skala_' +
                    idx +
                    '" style="width:100%;">' +
                    skalaOpts +
                    "</select></td>" +
                    '<td><select class="form-select form-select-sm pp-wo-pic" id="pp_wo_pic_' +
                    idx +
                    '" style="width:100%;"><option value=""></option></select></td>' +
                    '<td><select class="form-select form-select-sm pp-wo-armada" id="pp_wo_armada_' +
                    idx +
                    '" style="width:100%;"><option value=""></option></select></td>' +
                    "</tr>";
            });
            $("#pp-wo-items-body").html(
                body || '<tr><td colspan="6" class="text-center text-muted">Tidak ada item</td></tr>'
            );
            $("#modalWorkOrderPlanning").modal("show");
            setTimeout(function () {
                if (id !== ppWorkOrderPlanningId) return;
                var $parent = $("#modalWorkOrderPlanning");
                (d.items || []).forEach(function (it, idx) {
                    var $skala = $("#pp_wo_skala_" + idx);
                    if ($skala.length && typeof $skala.select2 === "function") {
                        if ($skala.hasClass("select2-hidden-accessible")) {
                            $skala.select2("destroy");
                        }
                        $skala.select2({
                            width: "100%",
                            dropdownParent: $parent,
                            placeholder: "Pilih skala...",
                            allowClear: true,
                        });
                    }
                    $skala.val(it.production_skala_id).trigger("change");
                    if (typeof autocompleteStaff === "function") {
                        autocompleteStaff("#pp_wo_pic_" + idx, $parent);
                        if (it.pic_staff_id) {
                            $("#pp_wo_pic_" + idx)
                                .append(
                                    new Option(
                                        it.pic_name || "PIC #" + it.pic_staff_id,
                                        it.pic_staff_id,
                                        true,
                                        true
                                    )
                                )
                                .trigger("change");
                        }
                    }
                    if (typeof autocompleteCustomer === "function") {
                        autocompleteCustomer("#pp_wo_armada_" + idx, $parent);
                        if(it.armada_customer_id) $("#pp_wo_armada_"+idx).append(new Option(it.armada_label||it.armada_name||("Armada #"+it.armada_customer_id),it.armada_customer_id,true,true)).trigger("change");
                    }
                });
            }, 200);
        })
        .fail(function (err) {
            if (id !== ppWorkOrderPlanningId) return;
            if (typeof handlePermissionError === "function" && handlePermissionError(err)) return;
            notifikasi("error", "Gagal", "Tidak bisa load detail untuk Work Order");
        });
}

/** Terbitkan WO. items diisi dari modal konfirmasi; kosong = BE pakai data Release. */
function submitPpWorkOrder($btn, planningId, items) {
    var id = planningId || ppWorkOrderPlanningId || ppViewPlanningId;
    if (!id) return;
    var btnHtml =
        ($btn && $btn.length && $btn.html()) ||
        '<i class="fe fe-check-circle me-1"></i> Buat Work Order';
    if (typeof LoadingButton === "function") LoadingButton($btn);
    var payload = {
        production_planning_id: id,
        _token: token,
    };
    if (items && items.length) payload.items = items;
    $.ajax({
        url: "/assignProductionPlanningWorkOrder",
        method: "post",
        data: payload,
        success: function (res) {
            if (typeof ResetLoadingButton === "function") {
                ResetLoadingButton($btn, btnHtml);
            }
            if (res && res.status === -1) {
                notifikasi("error", "Gagal Work Order", res.message || "Gagal simpan Work Order");
                return;
            }
            $("#modalViewPlanning").modal("hide");
            $("#modalWorkOrderPlanning").modal("hide");
            ppViewAssignEditMode = false;
            ppViewDetailCache = null;
            refreshPpTable();
            if (typeof refreshPpJobTable === "function") refreshPpJobTable();
            if (typeof refreshPpStageMiniTables === "function") refreshPpStageMiniTables();
            var woCount = (res.work_orders || []).length;
            notifikasi(
                "success",
                "In Production",
                (res.pp_number || "Planning") +
                    " masuk In Production" +
                    (woCount ? " · " + woCount + " Work Order (per PIC)" : "")
            );
            openPpWorkOrderPrints(res.work_orders || []);
        },
        error: function (err) {
            if (typeof ResetLoadingButton === "function") {
                ResetLoadingButton($btn, btnHtml);
            }
            if (typeof handlePermissionError === "function" && handlePermissionError(err)) return;
            var msg =
                (err && err.responseJSON && err.responseJSON.message) ||
                "Tidak bisa simpan Work Order";
            notifikasi("error", "Gagal Work Order", msg);
        },
    });
}
