window.opnameListFilter = { date_from: "", date_to: "" };

function opnameListFilterParams() {
    return {
        staff_id: $("#opname_filter_staff").val() || "",
        date_from: window.opnameListFilter.date_from || "",
        date_to: window.opnameListFilter.date_to || "",
        status: $("#opname_filter_status").val() || "",
    };
}

function initOpnameListFilters(onChange) {
    if (!$("#opname_filter_date").length) return;

    var clearing = false;
    var reload = function () {
        if (clearing) return;
        if (typeof onChange === "function") onChange();
    };

    var $date = $("#opname_filter_date");
    if (typeof $date.daterangepicker === "function" && typeof moment === "function") {
        $date.daterangepicker(
            {
                autoUpdateInput: false,
                alwaysShowCalendars: true,
                showDropdowns: true,
                locale: {
                    format: "DD-MM-YYYY",
                    separator: " — ",
                    applyLabel: "Terapkan",
                    cancelLabel: "Hapus",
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
                    "Hari Ini": [moment(), moment()],
                    Kemarin: [moment().subtract(1, "days"), moment().subtract(1, "days")],
                    "7 Hari Terakhir": [moment().subtract(6, "days"), moment()],
                    "30 Hari Terakhir": [moment().subtract(29, "days"), moment()],
                    "Bulan Ini": [moment().startOf("month"), moment().endOf("month")],
                    "Bulan Lalu": [
                        moment().subtract(1, "month").startOf("month"),
                        moment().subtract(1, "month").endOf("month"),
                    ],
                    "Tahun Ini": [moment().startOf("year"), moment().endOf("year")],
                },
            },
            function (startDate, endDate) {
                window.opnameListFilter.date_from = startDate.format("YYYY-MM-DD");
                window.opnameListFilter.date_to = endDate.format("YYYY-MM-DD");
            }
        );
        $date.on("apply.daterangepicker", function (ev, picker) {
            window.opnameListFilter.date_from = picker.startDate.format("YYYY-MM-DD");
            window.opnameListFilter.date_to = picker.endDate.format("YYYY-MM-DD");
            $(this).val(
                picker.startDate.format("DD-MM-YYYY") + " — " + picker.endDate.format("DD-MM-YYYY")
            );
            reload();
        });
        $date.on("cancel.daterangepicker", function () {
            window.opnameListFilter.date_from = "";
            window.opnameListFilter.date_to = "";
            $(this).val("");
            reload();
        });
        $date.val("");
    }

    if (typeof autocompleteStaff === "function") {
        autocompleteStaff("#opname_filter_staff");
    }

    $(document).on("change", "#opname_filter_status, #opname_filter_staff", reload);
    $(document).on("click", ".btn-clear-opname-filter", function (e) {
        e.preventDefault();
        clearing = true;
        window.opnameListFilter.date_from = "";
        window.opnameListFilter.date_to = "";
        $("#opname_filter_status").val("");
        $("#opname_filter_date").val("");
        $("#opname_filter_staff").val(null).trigger("change");
        clearing = false;
        if (typeof onChange === "function") onChange();
    });
}
