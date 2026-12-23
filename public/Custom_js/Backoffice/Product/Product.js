    var mode = 1;
    var table;
    var productPage = window.productPageConfig || {};

    $(document).ready(function () {
        inisialisasi();
    });

    function setProductTableLoading(isLoading) {
        var $wrap = $("#tableProduct-wrap");
        if (!$wrap.length) return;
        $wrap.toggleClass("is-loading", !!isLoading);
    }

    function inisialisasi() {
        var $productTable = $("#tableProduct");

        $productTable
            .on("preXhr.dt", function () {
                setProductTableLoading(true);
            })
            .on("xhr.dt", function () {
                setTimeout(function () {
                    setProductTableLoading(false);
                }, 0);
            });

        table = $productTable.DataTable({
            processing: true,
            serverSide: true,
            deferRender: true,
            responsive: false,
            autoWidth: false,
            scrollX: false,
            bFilter: true,
            sDom: "fBtlpi",
            lengthMenu: [10, 25, 50, 100],
            pageLength: 10,
            ordering: true,
            order: [[0, "asc"]],
            searchDelay: 400,
            language: {
                search: " ",
                sLengthMenu: "_MENU_",
                searchPlaceholder: productPage.search_placeholder || "Cari Produk",
                info: "_START_ - _END_ of _TOTAL_ items",
                paginate: {
                    next: ' <i class=" fa fa-angle-right"></i>',
                    previous: '<i class="fa fa-angle-left"></i> ',
                },
            },
            ajax: {
                url: productPage.get_url || "/getProduct",
                type: "GET",
            },
            columns: [
                { data: "product_name", width: "16%" },
                { data: "variant_values", width: "22%" },
                {
                    data: "sku",
                    width: "14%",
                    render: function (data) {
                        var sku = data == null || data === "" ? "-" : String(data);
                        return (
                            '<div class="font-monospace small text-dark">' +
                            $("<div>").text(sku).html() +
                            "</div>"
                        );
                    },
                },
                { data: "product_category", width: "10%" },
                { data: "unit_values", width: "10%" },
                {
                    data: "created_by_name",
                    defaultContent: "-",
                    width: "14%",
                    render: function (data, type, row) {
                        // renderCreatedBySync: menandai baris yang berasal dari
                        // Sinkronisasi PMO (ref_product_id terisi).
                        return typeof renderCreatedBySync === "function"
                            ? renderCreatedBySync(data, row)
                            : data;
                    },
                },
                {
                    data: "action",
                    className: "text-center align-middle",
                    width: "12%",
                    orderable: false,
                    searchable: false,
                },
            ],
            initComplete: function () {
                var $filter = $(".dataTables_filter");
                $filter.appendTo(".search-input");
                $filter.find("label").prepend('<i class="fa fa-search"></i> ');
                this.api().columns.adjust();
                $("#tableProduct-wrap")
                    .removeClass("dt-pending")
                    .addClass("dt-ready");
                setProductTableLoading(false);
            },
            drawCallback: function () {
                this.api().columns.adjust();
                mergeSameProductRows(this.api());
                setProductTableLoading(false);
                if (typeof feather !== "undefined") feather.replace();
            },
        });
    }

    function refreshProduct() {
        if (table) table.ajax.reload(null, false);
    }

    // Nama, kategori, satuan, pembuat, dan aksi milik produk — digabung jika product_id sama dan berurutan.
    function mergeSameProductRows(api) {
        var rows = api.rows({ page: "current" }).nodes();
        var data = api.rows({ page: "current" }).data();
        var mergeCols = [0, 3, 4, 5, 6];

        $(rows).each(function () {
            $(this)
                .removeAttr("data-product-group")
                .removeClass("is-group-hover")
                .children("td")
                .removeAttr("rowspan")
                .css("display", "");
        });

        var i = 0;
        var groupIdx = 0;
        while (i < data.length) {
            var productId = data[i] && data[i].product_id;
            var span = 1;
            while (
                productId &&
                i + span < data.length &&
                data[i + span] &&
                data[i + span].product_id == productId
            ) {
                span++;
            }
            groupIdx++;
            for (var k = 0; k < span; k++) {
                $(rows[i + k]).attr("data-product-group", groupIdx);
            }
            if (span > 1) {
                var $first = $(rows[i]);
                mergeCols.forEach(function (col) {
                    $first.children("td").eq(col).attr("rowspan", span);
                });
                for (var j = 1; j < span; j++) {
                    var $next = $(rows[i + j]);
                    mergeCols.forEach(function (col) {
                        $next.children("td").eq(col).hide();
                    });
                }
            }
            i += span;
        }
    }

    $(document)
        .on("mouseenter", "#tableProduct tbody tr[data-product-group]", function () {
            var group = $(this).attr("data-product-group");
            $("#tableProduct tbody tr.is-group-hover").removeClass("is-group-hover");
            if (group) {
                $('#tableProduct tbody tr[data-product-group="' + group + '"]').addClass("is-group-hover");
            }
        })
        .on("mouseleave", "#tableProduct tbody", function () {
            $("#tableProduct tbody tr.is-group-hover").removeClass("is-group-hover");
        });

    $(document).on("click", ".btn_delete", function () {
        var data = $("#tableProduct").DataTable().row($(this).parents("tr")).data();
        showModalDelete(
            productPage.delete_confirm || "Apakah yakin ingin menghapus produk ini?",
            "btn-delete-product"
        );
        $("#btn-delete-product").attr("product_id", data.product_id);
        $("#modalDelete").modal("show");
    });

    $(document).on("click", "#btn-delete-product", function () {
        $.ajax({
            url: productPage.delete_url || "/deleteProduct",
            data: {
                product_id: $("#btn-delete-product").attr("product_id"),
                _token: token,
            },
            method: "post",
            success: function (e) {
                $(".modal").modal("hide");
                refreshProduct();
                notifikasi(
                    "success",
                    "Berhasil Delete",
                    productPage.delete_success || "Berhasil delete produk"
                );
            },
            error: function (e) {
                if (handlePermissionError(e)) return;
                console.log(e);
            },
        });
    });
