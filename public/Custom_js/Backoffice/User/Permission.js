
    var table = null;
    var preservedRoleAccessExtras = [];

    $(document).ready(function () {
        $(".role_name").html(data.role_name);

        if ($.fn.DataTable.isDataTable("#tablePermission")) {
            table = $("#tablePermission").DataTable();
            applyPermissionChecks();
            $("#tablePermission-wrap").removeClass("dt-pending").addClass("dt-ready");
            return;
        }

        table = $("#tablePermission").DataTable({
            processing: false,
            bFilter: true,
            sDom: "fBtlpi",
            lengthMenu: [10, 25, 50, 100],
            pageLength: 10,
            ordering: true,
            order: [[0, "asc"]],
            autoWidth: false,
            language: {
                search: " ",
                searchPlaceholder: "Cari data...",
                sLengthMenu: "_MENU_",
                info: "_START_ - _END_ of _TOTAL_ items",
                paginate: {
                    next: ' <i class="fa fa-angle-right"></i>',
                    previous: '<i class="fa fa-angle-left"></i> ',
                },
            },
            initComplete: function () {
                table = this.api();
                applyPermissionChecks();
                $("#tablePermission-wrap").removeClass("dt-pending").addClass("dt-ready");
            },
        });
    });

    function applyPermissionChecks() {
        if (!table) return;

        var moduleNames = new Set();
        table.rows({ page: "all" }).every(function () {
            moduleNames.add(String($(this.node()).attr("module") || ""));
        });

        preservedRoleAccessExtras = (perm || []).filter(function (item) {
            var name = String(item && item.name ? item.name : "");
            // Modul antrian sudah dihapus; jangan tulis balik saat Simpan Perizinan.
            if (name === "Antrian Mutasi Stok") return false;
            return !moduleNames.has(name);
        });

        if (!perm || perm.length <= 0) return;

        perm.forEach(function (item) {
            table.rows({ page: "all" }).every(function () {
                var $row = $(this.node());
                if (item.name != $row.attr("module")) return;

                var akses = Array.isArray(item.akses) ? item.akses : [];
                akses.forEach(function (element) {
                    // Class ability exact match (hindari .view ikut kena view_detail).
                    $row.find("input.checkbox." + element).prop("checked", true);
                });

                // .all = semua checkbox ability di baris ini (Pengiriman punya view_detail ekstra).
                var $abilityBoxes = $row.find("input.checkbox").not(".all");
                var allOn =
                    $abilityBoxes.length > 0 &&
                    $abilityBoxes.filter(":checked").length === $abilityBoxes.length;
                $row.find("input.checkbox.all").prop("checked", allOn);
            });
        });
    }

    $(document).on("change", ".all", function () {
        var isChecked = $(this).is(":checked");
        $(this)
            .closest(".row-module")
            .find("input.checkbox")
            .prop("checked", isChecked);
    });

    $(document).on("change", ".all_check", function () {
        var isChecked = $(this).is(":checked");
        table.rows({ page: "all" }).every(function () {
            $(this.node()).find("input.checkbox").prop("checked", isChecked);
        });
    });

    $(document).on("change", ".table input.checkbox", function () {
        if (!$(this).is(":checked")) {
            $(".all_check").prop("checked", false);
            if (!$(this).hasClass("all")) {
                $(this).closest(".row-module").find("input.checkbox.all").prop("checked", false);
            }
        } else {
            var $row = $(this).closest(".row-module");
            var $abilityBoxes = $row.find("input.checkbox").not(".all");
            if (
                $abilityBoxes.length > 0 &&
                $abilityBoxes.filter(":checked").length === $abilityBoxes.length
            ) {
                $row.find("input.checkbox.all").prop("checked", true);
            }

            var allNodes = table.rows({ page: "all" }).nodes();
            var total = $(allNodes).find("input.checkbox").not(".all_check").length;
            var checked = $(allNodes).find("input.checkbox:checked").not(".all_check").length;
            // all_check di header di luar table rows — hitung ability saja di baris.
            total = $(allNodes).find("input.checkbox").not(".all").length;
            checked = $(allNodes).find("input.checkbox:checked").not(".all").length;
            if (total > 0 && total === checked) {
                $(".all_check").prop("checked", true);
            }
        }
    });

    function collectRowAkses($row) {
        var akses = [];
        if ($row.find("input.checkbox.create").is(":checked")) akses.push("create");
        if ($row.find("input.checkbox.edit").is(":checked")) akses.push("edit");
        if ($row.find("input.checkbox.delete").is(":checked")) akses.push("delete");
        if ($row.find("input.checkbox.view").is(":checked")) akses.push("view");
        // Hanya baris Pengiriman yang punya checkbox ini.
        if ($row.find("input.checkbox.view_detail").is(":checked")) akses.push("view_detail");
        if ($row.find("input.checkbox.others").is(":checked")) akses.push("others");
        return akses;
    }

    $(document).on("click", ".btn-save", function () {
        LoadingButton(this);
        $(".is-invalid").removeClass("is-invalid");

        perm = [];
        // page:'all' + search:'none' — jangan cuma baris yang lolos filter "pengirim".
        table.rows({ page: "all", search: "none" }).every(function () {
            var $row = $(this.node());
            var akses = collectRowAkses($row);
            // Skip baris tanpa ability (abaikan .all yang kebetulan checked).
            if (akses.length <= 0) return;

            perm.push({
                name: $row.attr("module"),
                akses: akses,
            });
        });

        if (preservedRoleAccessExtras.length > 0) {
            perm = perm.concat(preservedRoleAccessExtras);
        }

        if (perm.length <= 0) {
            notifikasi(
                "error",
                "Gagal Insert",
                "Silahkan pilih minimal 1 permissions yang ingin ditambahkan",
            );
            ResetLoadingButton(".btn-save", "Perbarui");
            return false;
        }

        var param = {
            role_id: data.role_id,
            role_name: data.role_name,
            role_access: JSON.stringify(perm),
            _token: token,
        };

        $.ajax({
            url: "/updatePermission",
            data: param,
            method: "post",
            headers: {
                "X-CSRF-TOKEN": token,
            },
            success: function () {
                ResetLoadingButton(".btn-save", "Perbarui");
                afterInsert();
            },
            error: function (e) {
                ResetLoadingButton(".btn-save", "Perbarui");
                if (handlePermissionError(e)) return;
                console.log(e);
            },
        });
    });

    function afterInsert() {
        $(".modal").modal("hide");
        notifikasi("success", "Berhasil Update", "Berhasil Update Perizinan");
        window.open("/role", "_self");
    }
