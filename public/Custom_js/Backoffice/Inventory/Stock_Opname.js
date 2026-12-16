var mode = 1;
var table;
var stockOpnameXhr = null;

$(document).ready(function () {
    inisialisasi();
    initOpnameListFilters(refreshStockOpname);
});

function setStockOpnameTableLoading(isLoading) {
    var $wrap = $("#tableStockOpname-wrap");
    if (!$wrap.length) return;
    $wrap.toggleClass("is-loading", !!isLoading);
}

function inisialisasi() {
    if ($.fn.DataTable.isDataTable("#tableStockOpname")) {
        table = $("#tableStockOpname").DataTable();
        return;
    }

    table = $("#tableStockOpname").DataTable({
        processing: true,
        serverSide: true,
        bFilter: true,
        sDom: "fBtlpi",
        lengthMenu: [10, 25, 50, 100],
        pageLength: 10,
        ordering: false,
        deferRender: true,
        searchDelay: 400,
        autoWidth: false,
        scrollX: false,
        ajax: {
            url: "/getStockOpname",
            type: "GET",
            data: function (d) {
                var f = typeof opnameListFilterParams === "function" ? opnameListFilterParams() : {};
                d.staff_id = f.staff_id || "";
                d.date_from = f.date_from || "";
                d.date_to = f.date_to || "";
                d.status = f.status || "";
            },
            dataSrc: function (json) {
                return (json.data || []).map(mapStockOpnameRow);
            },
            error: function (err) {
                if (err && err.statusText === "abort") return;
                if (typeof handlePermissionError === "function" && handlePermissionError(err)) return;
                console.error("Gagal load:", err);
            },
        },
        language: {
            search: " ",
            sLengthMenu: "_MENU_",
            searchPlaceholder: "Cari",
            info: "_START_ - _END_ of _TOTAL_ items",
            emptyTable: "Tidak ada data stok opname",
            zeroRecords: "Stok opname tidak ditemukan",
            processing:
                '<div><span class="spinner-border spinner-border-sm text-primary" role="status"></span><span>Memuat data...</span></div>',
            paginate: {
                next: ' <i class=" fa fa-angle-right"></i>',
                previous: '<i class="fa fa-angle-left"></i> ',
            },
        },
        columns: [
            { data: "sto_date" },
            { data: "warehouse_name", defaultContent: "-" },
            { data: "staff_name", defaultContent: "-" },
            { data: "sto_code" },
            {
                data: "created_by_name",
                defaultContent: "-",
                render: function (data) {
                    return typeof renderCreatedByName === "function"
                        ? renderCreatedByName(data)
                        : data;
                },
            },
            { data: "acc_by_name", defaultContent: "-" },
            {
                data: "status_text",
                defaultContent: "-",
                className: "text-center align-middle",
            },
            {
                data: "action",
                defaultContent: "-",
                class: "text-center align-middle",
            },
        ],
        initComplete: function () {
            var $filter = $(".dataTables_filter").last();
            $filter.appendTo("#tableSearch");
            $filter.appendTo(".search-input");
            if (!$filter.find("label .fa-search").length) {
                $filter.find("label").prepend('<i class="fa fa-search"></i> ');
            }
            if (table) table.columns.adjust();
            setStockOpnameTableLoading(false);
            $("#tableStockOpname-wrap").removeClass("dt-pending").addClass("dt-ready");
        },
        drawCallback: function () {
            if (typeof feather !== "undefined") feather.replace();
            if (table) table.columns.adjust();
        },
    });

    $("#tableStockOpname")
        .off("preXhr.dt.opnameLoad xhr.dt.opnameLoad")
        .on("preXhr.dt.opnameLoad", function () {
            setStockOpnameTableLoading(true);
        })
        .on("xhr.dt.opnameLoad", function () {
            setStockOpnameTableLoading(false);
            $("#tableStockOpname-wrap").removeClass("dt-pending").addClass("dt-ready");
        });
}

function mapStockOpnameRow(item) {
    const statusTextMap = {
        1: `<span class="opname-status-pill opname-status-pill--pending"><i class="fe fe-clock"></i>Menunggu</span>`,
        2: `<span class="opname-status-pill opname-status-pill--approved"><i class="fe fe-check-circle"></i>Disetujui</span>`,
        3: `<span class="opname-status-pill opname-status-pill--rejected"><i class="fe fe-x-circle"></i>Ditolak</span>`,
    };
    const downloadIcon = item.is_draft
        ? ""
        : `
            <a href="/generateStockOpname/${item.sto_id}" class="me-2 btn-action-icon p-2 btn_download" data-bs-toggle="tooltip"
                data-bs-placement="bottom" title="Download Stock Opname">
                <i class="fe fe-file-text"></i>
            </a>`;

    return {
        ...item,
        sto_date: item.sto_date ? moment(item.sto_date).format("D MMM YYYY") : "-",
        warehouse_name: item.warehouse_name || "-",
        staff_name: item.staff_name || "-",
        sto_code: item.sto_code || "-",
        created_by_name: item.created_by_name || "-",
        acc_by_name: item.acc_by_name || "-",
        status_text: item.is_draft
            ? `<span class="opname-status-pill opname-status-pill--draft"><i class="fe fe-edit-3"></i>Draft</span>`
            : statusTextMap[item.status] || "-",
        action: `
            ${downloadIcon}
            <a href="/detailStockOpname/${item.sto_id}" class="me-2 btn-action-icon p-2 btn_view" data-id="${item.sto_id}"
                data-bs-target="#view-opname" title="${item.is_draft ? "Lanjutkan Draft" : "Detail Stock Opname"}">
                <i class="fe fe-eye"></i>
            </a>
        `,
    };
}

function refreshStockOpname() {
    if (table) table.ajax.reload();
}

function loadCategory() {
    $.ajax({
        url: "/admin/getCategory",
        method: "GET",
        success: function (data) {
            data = JSON.parse(data);
            if (data) {
                $("#kategori").empty();
                $("#kategori").append(
                    $("<option>", {
                        value: -1,
                        text: "Semua Kategori",
                    }),
                );
                data.forEach((element) => {
                    $("#kategori").append(
                        $("<option>", {
                            value: element.category_id,
                            text: element.category_name,
                        }),
                    );
                });
            }
        },
        error: function (e) {
            if (handlePermissionError(e)) return;
            console.log(e);
        },
    });
}
