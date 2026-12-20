/**
 * Kanban WO fullscreen — board grup: status | pic | line.
 * Status: In Production → Need ACC → Completed.
 * Pin localStorage; Pin dan Print dari detail WO.
 */
var wokXhr = null;
var wokTimer = null;
var wokRawRows = [];
var wokGroupMode = "status";
var wokDateFrom = null;
var wokDateTo = null;

function wokEsc(v) {
    return $("<div>")
        .text(v == null ? "" : String(v))
        .html().replace(/"/g, "&quot;");
}

function wokWh() {
    return typeof window.activeWarehouseId !== "undefined"
        ? String(window.activeWarehouseId)
        : "0";
}

function wokLoadGroupMode() {
    try {
        var m = localStorage.getItem("wok.group.v1." + wokWh());
        if (m === "pic" || m === "line" || m === "status") return m;
    } catch (e) { /* ignore */ }
    return "status";
}

function wokSaveGroupMode(mode) {
    wokGroupMode =
        mode === "pic" || mode === "line" || mode === "status" ? mode : "status";
    try {
        localStorage.setItem("wok.group.v1." + wokWh(), wokGroupMode);
    } catch (e) { /* ignore */ }
    $(".wok-group-btn")
        .removeClass("is-active active")
        .filter('[data-wok-group="' + wokGroupMode + '"]')
        .addClass("is-active active");
}

function wokDefaultDateRange() {
    return {
        start: moment().startOf("month"),
        end: moment().startOf("day"),
    };
}

function wokPaintDateInput() {
    var $date = $("#wok_filter_date");
    if (!$date.length || typeof moment !== "function") return;
    if (!wokDateFrom || !wokDateTo) {
        $date.val("");
        return;
    }
    var startM = moment(wokDateFrom, "YYYY-MM-DD");
    var endM = moment(wokDateTo, "YYYY-MM-DD");
    if (!startM.isValid() || !endM.isValid()) {
        $date.val("");
        return;
    }
    $date.val(
        startM.format("DD-MM-YYYY") + " — " + endM.format("DD-MM-YYYY")
    );
    var drp = $date.data("daterangepicker");
    if (drp) {
        drp.setStartDate(startM.clone());
        drp.setEndDate(endM.clone());
    }
}

function wokSyncUrl() {
    try {
        var u = new URL(window.location.href);
        if (wokDateFrom) u.searchParams.set("date_from", wokDateFrom);
        else u.searchParams.delete("date_from");
        if (wokDateTo) u.searchParams.set("date_to", wokDateTo);
        else u.searchParams.delete("date_to");
        u.searchParams.delete("tab");
        u.searchParams.delete("status");
        if (window.history && window.history.replaceState) {
            window.history.replaceState({}, "", u.pathname + u.search);
        }
    } catch (e) { /* ignore */ }
}

function wokSetDateRange(startYmd, endYmd, opts) {
    opts = opts || {};
    wokDateFrom = startYmd || null;
    wokDateTo = endYmd || null;
    wokPaintDateInput();
    wokSyncUrl();
    if (opts.reload !== false) {
        wokLoad(!!opts.soft);
    }
}

function wokInitDatePicker() {
    var $date = $("#wok_filter_date");
    if (!$date.length) return;
    if (typeof $date.daterangepicker !== "function" || typeof moment !== "function") {
        return;
    }

    var p = new URLSearchParams(window.location.search || "");
    var df = p.get("date_from");
    var dt = p.get("date_to");
    if (df && dt && moment(df, "YYYY-MM-DD", true).isValid() && moment(dt, "YYYY-MM-DD", true).isValid()) {
        wokDateFrom = df;
        wokDateTo = dt;
    } else {
        var def = wokDefaultDateRange();
        wokDateFrom = def.start.format("YYYY-MM-DD");
        wokDateTo = def.end.format("YYYY-MM-DD");
    }

    $date.daterangepicker({
        autoUpdateInput: false,
        autoApply: false,
        alwaysShowCalendars: true,
        showDropdowns: true,
        startDate: moment(wokDateFrom, "YYYY-MM-DD"),
        endDate: moment(wokDateTo, "YYYY-MM-DD"),
        locale: {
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
        },
        ranges: {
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
        },
    });

    $date.off(
        "apply.daterangepicker.wok cancel.daterangepicker.wok show.daterangepicker.wok"
    );
    $date.on("apply.daterangepicker.wok", function (ev, picker) {
        wokSetDateRange(
            picker.startDate.format("YYYY-MM-DD"),
            picker.endDate.format("YYYY-MM-DD"),
            { soft: true }
        );
    });
    $date.on("cancel.daterangepicker.wok", function () {
        var def = wokDefaultDateRange();
        wokSetDateRange(
            def.start.format("YYYY-MM-DD"),
            def.end.format("YYYY-MM-DD"),
            { soft: true }
        );
    });
    $date.on("show.daterangepicker.wok", function () {
        wokPaintDateInput();
    });

    wokPaintDateInput();
    wokSyncUrl();
}

function wokLoadPins() {
    try {
        var arr = JSON.parse(
            localStorage.getItem("wok.pins.v1." + wokWh()) || "[]"
        );
        return Array.isArray(arr)
            ? arr.map(String).filter(Boolean)
            : [];
    } catch (e) {
        return [];
    }
}

function wokSavePins(ids) {
    try {
        localStorage.setItem(
            "wok.pins.v1." + wokWh(),
            JSON.stringify(ids || [])
        );
    } catch (e) { /* ignore */ }
}

function wokIsPinned(id) {
    return wokLoadPins().indexOf(String(id)) !== -1;
}

function wokTogglePin(id) {
    id = String(id);
    var pins = wokLoadPins();
    var i = pins.indexOf(id);
    if (i === -1) pins.unshift(id);
    else pins.splice(i, 1);
    wokSavePins(pins);
}

function wokSortByPin(list) {
    var pins = wokLoadPins();
    var rank = {};
    pins.forEach(function (id, i) {
        rank[id] = i;
    });
    var pinned = [];
    var rest = [];
    (list || []).forEach(function (r) {
        if (Object.prototype.hasOwnProperty.call(rank, String(r.id))) {
            pinned.push(r);
        } else {
            rest.push(r);
        }
    });
    pinned.sort(function (a, b) {
        return rank[String(a.id)] - rank[String(b.id)];
    });
    return pinned.concat(rest);
}

function wokFormatDate(dStr) {
    if (!dStr || dStr === "—" || dStr === "-") return "—";
    var p = String(dStr).split("-");
    if (p.length === 3) {
        var months = [
            "Jan", "Feb", "Mar", "Apr", "Mei", "Jun",
            "Jul", "Agu", "Sep", "Okt", "Nov", "Des",
        ];
        var mIdx = parseInt(p[1], 10) - 1;
        if (mIdx >= 0 && mIdx < 12) {
            return parseInt(p[2], 10) + " " + months[mIdx] + " " + p[0];
        }
    }
    return dStr;
}

function wokGetInitials(name) {
    if (!name || name === "—" || name === "-") return "?";
    var parts = String(name).trim().split(/\s+/);
    if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }
    return String(name).substring(0, 2).toUpperCase();
}

/** Mirror Job Order: done | awaiting_acc | inprod */
function wokStatusKey(row) {
    var state = String(row.state || row.execution_status || "");
    if (state === "done" || state === "completed" || row.closed_at) {
        return "done";
    }
    if (row.completed_at || row.production_completed_at) {
        return "awaiting_acc";
    }
    return "inprod";
}

function wokPicLabel(row) {
    var pic = String(row.pic || "").trim();
    if (!pic || pic === "-" || pic === "—") return "Tanpa PIC";
    return pic;
}

function wokLineLabel(row) {
    var line = String(row.line || "").trim();
    if (!line || line === "-" || line === "—") return "Tanpa Lini";
    return line;
}

function wokSlug(prefix, label) {
    return (
        prefix +
        ":" +
        String(label || "")
            .toLowerCase()
            .replace(/\s+/g, "_")
            .replace(/[^\w:-]/g, "")
    );
}

function wokBucketKey(row) {
    if (wokGroupMode === "pic") return wokSlug("pic", wokPicLabel(row));
    if (wokGroupMode === "line") return wokSlug("line", wokLineLabel(row));
    return wokStatusKey(row);
}

function wokStatusColumns() {
    return [
        {
            key: "inprod",
            title: "In Production",
            cls: "sloth-board-col--inprod",
        },
        {
            key: "awaiting_acc",
            title: "Need ACC",
            cls: "sloth-board-col--awaiting",
        },
        {
            key: "done",
            title: "Completed",
            cls: "sloth-board-col--done",
        },
    ];
}

function wokDynamicColumns(rows, mode) {
    var seen = {};
    var cols = [];
    (rows || []).forEach(function (r) {
        var label = mode === "pic" ? wokPicLabel(r) : wokLineLabel(r);
        var key = wokSlug(mode, label);
        if (seen[key]) return;
        seen[key] = true;
        cols.push({ key: key, title: label, cls: "" });
    });
    cols.sort(function (a, b) {
        var tail = mode === "pic" ? "Tanpa PIC" : "Tanpa Lini";
        if (a.title === tail) return 1;
        if (b.title === tail) return -1;
        return a.title.localeCompare(b.title, "id");
    });
    return cols;
}

function wokCardHtml(row) {
    var pp = row.spkp_number || row.pp_number || "—";
    var date = row.date ? wokFormatDate(row.date) : "—";
    var pic = wokPicLabel(row);
    var line = wokLineLabel(row);
    var sk = wokStatusKey(row);
    var pinned = wokIsPinned(row.id);
    var initials = wokGetInitials(pic);

    // 3 segmen: In Production = biru+abu+abu | Need ACC = biru+kuning+abu | Completed = hijau×3
    var progressBar =
        sk === "done"
            ? '<div class="sloth-card-progress-bar" title="Completed">' +
              '<span class="sloth-progress-seg seg-green"></span>' +
              '<span class="sloth-progress-seg seg-green"></span>' +
              '<span class="sloth-progress-seg seg-green"></span></div>'
            : sk === "awaiting_acc"
              ? '<div class="sloth-card-progress-bar" title="Need ACC">' +
                '<span class="sloth-progress-seg seg-blue"></span>' +
                '<span class="sloth-progress-seg seg-amber"></span>' +
                '<span class="sloth-progress-seg seg-gray"></span></div>'
              : '<div class="sloth-card-progress-bar" title="In Production">' +
                '<span class="sloth-progress-seg seg-blue"></span>' +
                '<span class="sloth-progress-seg seg-gray"></span>' +
                '<span class="sloth-progress-seg seg-gray"></span></div>';

    var statusPill =
        sk === "done"
            ? '<span class="sloth-pill sloth-pill--green">Completed</span>'
            : sk === "awaiting_acc"
              ? '<span class="sloth-pill sloth-pill--orange">Need ACC</span>'
              : '<span class="sloth-pill sloth-pill--blue">In Production</span>';

    var showLine = wokGroupMode !== "line" && line !== "Tanpa Lini";

    return (
        '<div class="sloth-kanban-card wok-st-' +
        sk +
        (pinned ? " is-pinned" : "") +
        '" role="button" tabindex="0" aria-haspopup="dialog" data-id="' +
        wokEsc(row.id) +
        '">' +
        '<div class="wok-card-top">' +
        '<span class="wok-date-pill">' +
        wokEsc(date) +
        "</span>" +
        '<div class="wok-card-top-right">' +
        (pinned
            ? '<span class="sloth-pinned-badge" title="Disematkan"><i class="fe fe-bookmark"></i> Pin</span>'
            : "") +
        statusPill +
        "</div></div>" +
        '<h5 class="sloth-card-code-title" title="' +
        wokEsc(row.code || "—") +
        '">' +
        wokEsc(row.code || "—") +
        "</h5>" +
        '<div class="wok-card-desc">' +
        '<div class="wok-desc-row"><i class="fe fe-file-text"></i><span class="wok-desc-k">SPKP</span><span class="wok-desc-v" title="' +
        wokEsc(pp) +
        '">' +
        wokEsc(pp) +
        "</span></div>" +
        (showLine && line !== pp
            ? '<div class="wok-desc-row"><i class="fe fe-git-commit"></i><span class="wok-desc-k">Lini</span><span class="wok-desc-v" title="' +
              wokEsc(line) +
              '">' +
              wokEsc(line) +
              "</span></div>"
            : "") +
        "</div>" +
        '<div class="sloth-card-footer-row">' +
        '<div class="sloth-footer-left">' +
        '<span class="sloth-user-av" title="' +
        wokEsc(pic) +
        '">' +
        wokEsc(initials) +
        "</span>" +
        '<span class="pic-name" title="' + wokEsc(pic) + '">' + wokEsc(pic) + "</span>" +
        "</div>" +
        '<div class="sloth-footer-right">' +
        progressBar +
        "</div></div></div>"
    );
}

function wokApplySearch() {
    var q = ($("#wok-search").val() || "").toLowerCase().trim();
    if (!q) {
        $(".sloth-kanban-card").show();
        return;
    }
    $(".sloth-kanban-card").each(function () {
        $(this).toggle($(this).text().toLowerCase().indexOf(q) !== -1);
    });
}

function wokPaintAvatars(rows) {
    var seen = {};
    var pics = [];
    (rows || []).forEach(function (r) {
        var p = wokPicLabel(r);
        if (p === "Tanpa PIC" || seen[p]) return;
        seen[p] = true;
        pics.push(p);
    });
    var html = "";
    var colors = ["av-1", "av-2", "av-3"];
    pics.slice(0, 3).forEach(function (p, i) {
        html +=
            '<span class="stack-avatar ' +
            colors[i] +
            '" title="' +
            wokEsc(p) +
            '">' +
            wokEsc(wokGetInitials(p)) +
            "</span>";
    });
    if (pics.length > 3) {
        html +=
            '<span class="stack-avatar av-more">+' +
            (pics.length - 3) +
            "</span>";
    }
    $(".sloth-avatar-stack").html(html || "");
}

function wokColShell(col) {
    return (
        '<div class="sloth-board-col ' +
        wokEsc(col.cls || "") +
        '" data-col="' +
        wokEsc(col.key) +
        '">' +
        '<div class="sloth-col-header-bar">' +
        '<div class="sloth-col-title-left">' +
        '<span class="sloth-col-dot-indicator"></span>' +
        '<h6 class="sloth-col-title-text">' +
        wokEsc(col.title) +
        "</h6>" +
        '<span class="sloth-col-count-num" data-wok-count="' +
        wokEsc(col.key) +
        '">0</span></div></div>' +
        '<div class="sloth-cards-container" data-wok-list="' +
        wokEsc(col.key) +
        '"></div></div>'
    );
}

function wokPaint(rows) {
    wokRawRows = rows || [];
    wokPaintAvatars(wokRawRows);

    // Ringkasan status & progres penyelesaian di header
    var stat = { inprod: 0, awaiting_acc: 0, done: 0 };
    var picSet = {};
    wokRawRows.forEach(function (r) {
        stat[wokStatusKey(r)]++;
        var p = wokPicLabel(r);
        if (p && p !== "Tanpa PIC") picSet[p] = true;
    });
    var total = stat.inprod + stat.awaiting_acc + stat.done;
    $('[data-wok-stat="total"]').text(total);
    Object.keys(stat).forEach(function (k) {
        var pct = total > 0 ? Math.round((stat[k] / total) * 100) : 0;
        $('[data-wok-stat="' + k + '"]').text(stat[k]);
        $('[data-wok-pct="' + k + '"]').text(pct + "%");
        $('[data-wok-bar="' + k + '"]').css("width", (total > 0 ? (stat[k] / total) * 100 : 0) + "%");
    });
    var donePct = total > 0 ? Math.round((stat.done / total) * 100) : 0;
    $("[data-wok-done-pct]").text(donePct + "%");
    var picCount = Object.keys(picSet).length;
    $("[data-wok-pic-count]").text(picCount + " PIC aktif");
    var nowStr = typeof moment === "function"
        ? moment().format("HH:mm:ss")
        : new Date().toLocaleTimeString("id-ID", { hour12: false });
    $("[data-wok-updated]").text("Update " + nowStr);

    var cols =
        wokGroupMode === "status"
            ? wokStatusColumns()
            : wokDynamicColumns(wokRawRows, wokGroupMode);

    if (!cols.length) {
        $("#wok-board").html(
            '<div class="sloth-empty-box w-100"><i class="fe fe-inbox fs-3 d-block mb-2 text-muted"></i>Tidak ada Work Order</div>'
        );
        return;
    }

    var buckets = {};
    cols.forEach(function (c) {
        buckets[c.key] = [];
    });
    wokRawRows.forEach(function (r) {
        var key = wokBucketKey(r);
        if (!buckets[key]) {
            buckets[key] = [];
            cols.push({
                key: key,
                title:
                    wokGroupMode === "pic"
                        ? wokPicLabel(r)
                        : wokGroupMode === "line"
                          ? wokLineLabel(r)
                          : key,
                cls: "",
            });
        }
        buckets[key].push(r);
    });

    if (wokGroupMode !== "status") {
        cols = wokDynamicColumns(wokRawRows, wokGroupMode);
    }

    $("#wok-board").removeAttr("aria-busy").html(cols.map(wokColShell).join(""));

    cols.forEach(function (col) {
        var list = wokSortByPin(buckets[col.key] || []);
        $('[data-wok-count="' + col.key + '"]').text(list.length);
        var $body = $('[data-wok-list="' + col.key + '"]');
        if (!list.length) {
            $body.html(
                '<div class="sloth-empty-box"><i class="fe fe-inbox fs-3 d-block mb-2 text-muted"></i>Kosong</div>'
            );
            return;
        }
        $body.html(list.map(wokCardHtml).join(""));
    });

    wokApplySearch();
    if (typeof feather !== "undefined") feather.replace();
}

var wokPending = false;
var wokReloadTimer = null;
var wokStamp = null;
var wokPolling = false;
var wokConnected = false;
var wokLoadFailed = false;
var wokDetailId = null;
var wokDetailXhr = null;

function wokQueueReload() {
    wokPending = true;
    if (document.hidden || wokDetailId || wokXhr || wokReloadTimer) return;
    wokReloadTimer = setTimeout(function () {
        wokReloadTimer = null;
        if (wokPending && !document.hidden && !wokDetailId && !wokXhr) wokLoad(true);
    }, 150);
}

function wokLoad(soft) {
    wokPending = false;
    if (wokXhr) wokXhr.abort();
    if (!soft) $("#wok-board").addClass("sloth-board-loading");
    var rows = [];
    function fetchPage() {
        var request = $.ajax({
            url: "/getProductionWorkOrders",
            dataType: "json",
            cache: false,
            timeout: 15000,
            data: {
                start: rows.length, length: 100, light: 1,
                date_from: wokDateFrom || "", date_to: wokDateTo || "",
            },
        });
        wokXhr = request;
        request.done(function (res) {
            if (wokXhr !== request) return;
            rows = rows.concat(res.data);
            if (res.data.length && rows.length < res.recordsFiltered) {
                fetchPage();
                return;
            }
            if (!soft || wokLoadFailed || JSON.stringify(rows) !== JSON.stringify(wokRawRows)) wokPaint(rows);
            wokLoadFailed = false;
            wokShowConnection();
        }).fail(function (xhr, status) {
            if (status === "abort") return;
            wokLoadFailed = true;
            wokShowConnection();
            if (!soft || !wokRawRows.length) {
                wokRawRows = [];
                $("#wok-board").html('<div class="sloth-empty-box text-danger w-100">Gagal memuat data</div>');
            }
        }).always(function () {
            if (wokXhr !== request) return;
            wokXhr = null;
            $("#wok-board").removeClass("sloth-board-loading");
            if (wokPending) wokQueueReload();
        });
    }
    fetchPage();
}

function wokShowConnection() {
    $(".wok-live span").text(wokLoadFailed ? "Gagal memuat" : wokConnected ? "Live" : "Polling");
}

function wokLiveTick() {
    if (document.hidden || wokPolling) return;
    wokPolling = true;
    $.ajax({
        url: "/getProductionPlanningLive",
        cache: false, dataType: "json", timeout: 10000,
    }).done(function (res) {
        if (wokLoadFailed || (wokStamp !== null && res.stamp !== wokStamp)) wokQueueReload();
        wokStamp = res.stamp;
        wokShowConnection();
    }).fail(function () {
        if (!wokConnected) {
            $(".wok-live span").text("Terputus");
            wokStamp = "";
        }
    }).always(function () {
        wokPolling = false;
    });
}

function wokSetConnection(ready) {
    wokConnected = ready;
    wokShowConnection();
    clearInterval(wokTimer);
    wokTimer = setInterval(wokLiveTick, ready ? 30000 : 2000);
    if (ready) wokQueueReload();
    else wokLiveTick();
}

function wokStartLive() {
    var wh = Number(window.PEGASUS_WAREHOUSE_ID);
    wokSetConnection(false);
    if (window.PpLive && wh) window.PpLive.subscribe(wh, wokQueueReload, wokSetConnection);
    document.addEventListener("visibilitychange", function () {
        if (!document.hidden) wokQueueReload();
    });
    window.addEventListener("online", wokQueueReload);
}

function wokRenderActions(detail) {
    var wo = detail.wo;
    var id = wo.production_work_order_id;
    var editable = hasAccessAction("Production Planning", "edit");
    var canEdit = editable && hasAccessAction("Produksi", "edit");
    var canApprove = editable && hasAccessAction("Produksi", "others");
    var $actions = $("#wok-actions").empty();
    var hint = { wo_number: wo.wo_number, pic: detail.pic, pp: detail.pp };

    function openWarehouseForm() {
        woShowFgAcc(detail, false);
        $("#modalWoFgAcc").modal("show");
    }

    function action(label, open, variant, icon) {
        var cls = "wok-dm-btn " + (variant || "wok-dm-btn--soft");
        var html = (icon ? '<i class="fe ' + icon + '"></i>' : "") + "<span>" + wokEsc(label) + "</span>";
        $("<button>", { type: "button", class: cls })
            .html(html)
            .on("click", function () {
                $actions.find("button").prop("disabled", true);
                $("#wok-detail").one("hidden.bs.modal", open).modal("hide");
            }).appendTo($actions);
    }

    var status = wokStatusKey(wo);
    if (status === "inprod" && canEdit) {
        if (detail.can_materials) {
            action("Ambil Bahan", function () { woOpenMatTake(id, true, hint); }, "wok-dm-btn--soft", "fe-package");
        }
        if (detail.can_report) {
            action("Hasil Produksi", function () {
                woShowExecution(detail, false);
                $("#modalWoExecution").modal("show");
            }, "wok-dm-btn--primary", "fe-check-square");
        }
    }
    if (status === "awaiting_acc" && canEdit && detail.can_return_materials) {
        action("Kembalikan Bahan", function () { woOpenMatReturn(id, true, hint); }, "wok-dm-btn--amber", "fe-rotate-ccw");
    }

    (detail.documents || []).forEach(function (doc) {
        var qc = doc.document_status === "awaiting_qc";
        if (!qc && doc.document_status !== "awaiting_ops") return;
        var stage = qc ? "QC" : "Kepala Ops";
        var allowed = canApprove && (qc ? detail.can_qc : detail.can_ops);
        var name = doc.type === "warehouse" ? "Hasil Produksi" : "Bahan";
        var label = name + " · " + doc.number + " · " + stage;
        if (!allowed) {
            $("<span>", { class: "wok-dm-wait-badge" })
                .html('<i class="fe fe-clock"></i><span>Menunggu ACC ' + wokEsc(label) + "</span>")
                .appendTo($actions);
            return;
        }
        action("ACC " + label, function () {
            if (doc.type === "warehouse") openWarehouseForm();
            else woShowMaterialApproval(detail, doc);
        }, "wok-dm-btn--success", "fe-check-circle");
    });
    if (status === "done" && woFgDoc(detail)) {
        action("Lihat Form Gudang", openWarehouseForm, "wok-dm-btn--soft", "fe-file-text");
    }
}

function wokOpenDetail(id) {
    var row = wokRawRows.find(function (item) { return String(item.id) === id; });
    if (!row || wokDetailId) return;
    wokDetailId = id;
    $("#wok-actions").empty();
    var sk = wokStatusKey(row);
    var pinned = wokIsPinned(id);
    var pic = wokPicLabel(row);

    $("#wok-detail-title").text(row.code || "Detail Work Order");
    var statusPill =
        sk === "done"
            ? '<span class="sloth-pill sloth-pill--green">Completed</span>'
            : sk === "awaiting_acc"
              ? '<span class="sloth-pill sloth-pill--orange">Need ACC</span>'
              : '<span class="sloth-pill sloth-pill--blue">In Production</span>';
    $("#wok-detail-badges").html(statusPill);
    $("#wok-detail-pin")
        .toggleClass("is-pinned", pinned)
        .html('<i class="fe fe-bookmark"></i><span>' + (pinned ? "Disematkan" : "Pin ke atas") + "</span>");
    $("#wok-detail-print").attr("href", row.print_url || "").toggle(!!row.print_url);

    var metaItems = [
        { k: "Tanggal", html: '<i class="fe fe-calendar"></i><span>' + wokEsc(wokFormatDate(row.date)) + "</span>" },
        { k: "PIC", html: '<span class="wok-dm-meta-av">' + wokEsc(wokGetInitials(pic)) + "</span><span>" + wokEsc(pic) + "</span>" },
    ];
    if (row.pp_number) {
        metaItems.push({ k: "No. PP", html: '<i class="fe fe-hash"></i><span>' + wokEsc(row.pp_number) + "</span>" });
    }
    if (row.spkp_number) {
        metaItems.push({ k: "No. SPKP", html: '<i class="fe fe-file-text"></i><span>' + wokEsc(row.spkp_number) + "</span>" });
    }
    if (row.line && row.line !== "-" && row.line !== "—" && row.line !== row.spkp_number) {
        metaItems.push({ k: "Lini", html: '<i class="fe fe-git-commit"></i><span>' + wokEsc(row.line) + "</span>" });
    }
    $("#wok-detail-summary").html(
        '<div class="wok-dm-meta-grid">' +
        metaItems.map(function (m) {
            return (
                '<div class="wok-dm-meta-item">' +
                '<span class="wok-dm-meta-k">' + wokEsc(m.k) + "</span>" +
                '<span class="wok-dm-meta-v">' + m.html + "</span></div>"
            );
        }).join("") +
        "</div>"
    );

    var $items = $("#wok-detail-items").html(
        '<div class="wok-dm-state"><span class="spinner-border spinner-border-sm text-primary" role="status"></span><span>Memuat daftar produk…</span></div>'
    );
    bootstrap.Modal.getOrCreateInstance(document.getElementById("wok-detail")).show();
    wokDetailXhr = $.ajax({
        url: "/productionWorkOrders/" + encodeURIComponent(id),
        dataType: "json", timeout: 15000,
    }).done(function (detail) {
        if (wokDetailId !== id) return;
        wokRenderActions(detail);
        if (!detail.items || !detail.items.length) {
            $items.html('<div class="wok-dm-state"><i class="fe fe-inbox"></i><span>Belum ada produk pada Work Order ini.</span></div>');
            return;
        }
        var rowsHtml = detail.items.map(function (item) {
            var target = Number(item.target) || 0;
            var actual = Number(item.actual) || 0;
            var unit = item.unit ? " " + item.unit : "";
            var pct = target > 0 ? Math.min(100, Math.round((actual / target) * 100)) : 0;
            var qtyCls = actual >= target && target > 0 ? "wok-dm-qty--done" : actual > 0 ? "wok-dm-qty--part" : "wok-dm-qty--zero";
            var barCls = actual >= target && target > 0 ? "is-done" : actual > 0 ? "is-part" : "";
            return (
                "<tr>" +
                '<td><div class="wok-dm-prod-name">' + wokEsc(item.name || "—") + "</div></td>" +
                '<td class="wok-dm-qty wok-dm-qty--target">' + wokEsc(target.toLocaleString("id-ID", { maximumFractionDigits: 4 }) + unit) + "</td>" +
                '<td class="wok-dm-qty ' + qtyCls + '">' + wokEsc(actual.toLocaleString("id-ID", { maximumFractionDigits: 4 }) + unit) + "</td>" +
                '<td class="wok-dm-prog-cell"><div class="wok-dm-prog">' +
                '<div class="wok-dm-prog-track"><div class="wok-dm-prog-fill ' + barCls + '" style="width:' + pct + '%"></div></div>' +
                '<span class="wok-dm-prog-pct">' + pct + "%</span></div></td>" +
                "</tr>"
            );
        }).join("");

        $items.html(
            '<div class="wok-dm-sec-head">' +
            '<div class="wok-dm-sec-title">Daftar Produk <span class="wok-dm-sec-count">' + detail.items.length + " item</span></div>" +
            "</div>" +
            '<table class="wok-dm-table"><thead><tr>' +
            '<th>Produk</th><th class="text-end">Target</th><th class="text-end">Realisasi</th><th class="text-end">Progres</th>' +
            "</tr></thead><tbody>" + rowsHtml + "</tbody></table>"
        );
    }).fail(function (xhr, status) {
        if (status !== "abort" && wokDetailId === id) {
            $items.html('<div class="wok-dm-state text-danger"><i class="fe fe-alert-circle"></i><span>Gagal memuat detail produk. Buka kembali untuk mencoba lagi.</span></div>');
        }
    });
}

$(function () {
    wokSaveGroupMode(wokLoadGroupMode());
    wokInitDatePicker();
    wokStartLive();
    wokLoad(false);
    $(document).on("wo:changed", wokQueueReload);

    $(document).on("input", "#wok-search", function () {
        wokApplySearch();
    });

    $(document).on("click", ".wok-group-btn", function (e) {
        e.preventDefault();
        var mode = $(this).attr("data-wok-group");
        if (!mode || mode === wokGroupMode) return;
        wokSaveGroupMode(mode);
        wokPaint(wokRawRows);
    });

    $("#wok-board").on("click keydown", ".sloth-kanban-card", function (e) {
        if (e.type === "keydown" && e.key !== "Enter" && e.key !== " ") return;
        e.preventDefault();
        wokOpenDetail($(this).attr("data-id"));
    });

    $("#wok-detail-pin").on("click", function () {
        if (!wokDetailId) return;
        wokTogglePin(wokDetailId);
        wokPaint(wokRawRows);
        bootstrap.Modal.getInstance(document.getElementById("wok-detail")).hide();
    });

    $("#wok-detail").on("hidden.bs.modal", function () {
        if (wokDetailXhr) wokDetailXhr.abort();
        wokDetailXhr = null;
        $('#wok-board .sloth-kanban-card[data-id="' + wokDetailId + '"]').trigger("focus");
        wokDetailId = null;
        if (wokPending) wokQueueReload();
    });
});
