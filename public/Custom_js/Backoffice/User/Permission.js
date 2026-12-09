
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
        $(table.rows().nodes()).each(function () {
            moduleNames.add(String($(this).attr("module") || ""));
        });

        preservedRoleAccessExtras = (perm || []).filter(function (item) {
            return !moduleNames.has(String(item && item.name ? item.name : ""));
        });

        if (!perm || perm.length <= 0) return;

        perm.forEach(function (item) {
            $(table.rows().nodes()).each(function () {
                if (item.name != $(this).attr("module")) return;

                var $row = $(this);
                var akses = Array.isArray(item.akses) ? item.akses : [];
                akses.forEach(function (element) {
                    $row.find("." + element).prop("checked", true);
                });

                // .all = semua checkbox ability di baris ini (Pengiriman punya view_detail ekstra).
                var $abilityBoxes = $row.find("input.checkbox").not(".all");
                var allOn =
                    $abilityBoxes.length > 0 &&
                    $abilityBoxes.filter(":checked").length === $abilityBoxes.length;
                $row.find(".all").prop("checked", allOn);
            });
        });
    }
    $(document).on("change",".all",function(){
        var isChecked = $(this).is(':checked');
        $(this).closest('.row-module').find('input[type="checkbox"]').prop('checked', isChecked);
    });

    $(document).on("change",".all_check",function(){
        var isChecked = $(this).is(":checked");
        table.rows().every(function () {
            $(this.node()).find("input[type=checkbox]").prop("checked", isChecked);
        });
    });

    $(document).on("change", ".table input[type=checkbox]", function () {
        if (!$(this).is(":checked")) {
            $(".all_check").prop("checked", false);
        } else {
            let allNodes = table.rows().nodes();
            let total = $(allNodes).find("input[type=checkbox]").length;
            let checked = $(allNodes).find("input[type=checkbox]:checked").length;
            if (total === checked) {
                $(".all_check").prop("checked", true);
            }
        }
    });

    $(document).on("click",".btn-save",function(){
       LoadingButton(this);
        $('.is-invalid').removeClass('is-invalid');
        var valid=1;

        perm= [];
        $(table.rows().nodes()).each(function(){

            if($(this).find(".checkbox").is(":checked")){
                var param = {
                    "name":$(this).attr("module"),
                    "akses":[]
                };

                if($(this).find('.create').is(":checked")) param.akses.push("create");
                if($(this).find('.edit').is(":checked")) param.akses.push("edit");
                if($(this).find('.delete').is(":checked")) param.akses.push("delete");
                if($(this).find('.view').is(":checked")) param.akses.push("view");
                // view_detail hanya ada di baris Pengiriman (kolom Lihat Detail).
                if($(this).find('.view_detail').is(":checked")) param.akses.push("view_detail");
                if($(this).find('.others').is(":checked")) param.akses.push("others");
                valid=1;
                perm.push(param);
            }
            
        });

        if(perm.length<=0) valid=-1;

        if (preservedRoleAccessExtras.length > 0) {
            perm = perm.concat(preservedRoleAccessExtras);
        }

        if(valid==-1){
            notifikasi('error', "Gagal Insert", 'Silahkan pilih minimal 1 permissions yang ingin ditambahkan');
            ResetLoadingButton('.btn-save', 'Perbarui');
            return false;
        };
        

        param = {
            role_id:data.role_id,
            role_name:data.role_name,
            role_access:JSON.stringify(perm),
            _token:token
        };


        LoadingButton($(this));
        $.ajax({
            url:"/updatePermission",
            data: param,
            method:"post",
            headers: {
                'X-CSRF-TOKEN': token
            },
            success:function(e){      
                ResetLoadingButton(".btn-save", 'Perbarui');      
                afterInsert();
            },
            error:function(e){
                ResetLoadingButton(".btn-save", 'Perbarui');
                if (handlePermissionError(e)) return;
                console.log(e);
            }
        });
    });

    function afterInsert() {
        $(".modal").modal("hide");
        notifikasi('success', "Berhasil Update", "Berhasil Update Perizinan");
        window.open('/role', "_self");
    }
