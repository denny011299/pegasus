<div class="modal modal-lg custom-modal fade pg-modal--form" id="add_warehouse" role="dialog" data-bs-backdrop="static"
    data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
      <div class="modal-content d-flex flex-column">
        {{-- ── HEADER ── --}}
        <div class="modal-header">
          <div class="d-flex align-items-center gap-3">
            <div class="pg-modal-icon">
              <i class="fe fe-box"></i>
            </div>
            <div>
              <h5 class="mb-0 fw-bold modal-title">Tambah Gudang / Toko</h5>
              <small class="text-muted text-white-50 modal-subtitle">Input data gudang atau toko baru</small>
            </div>
          </div>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
            aria-label="Close"></button>
        </div>

        <form action="#" class="d-flex flex-column flex-grow-1">
          <div class="modal-body p-0 bg-light d-flex flex-column flex-grow-1">
            {{-- Basic Info Panel --}}
            <div class="p-4 border-bottom bg-white shadow-sm">
              <div class="row g-4">
                <div class="col-md-4">
                  <label class="text-muted mb-2"
                    style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.4px;">Nama Gudang
                    <span class="text-danger">*</span></label>
                  <input type="text" class="form-control fill" id="warehouse_name"
                    placeholder="Gudang Pusat Jakarta"
                    style="font-size:14px;border-radius:8px;height:42px;">
                </div>
                <div class="col-md-4">
                  <label class="text-muted mb-2"
                    style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.4px;">Tipe Gudang
                    <span class="text-danger">*</span></label>
                  <select class="form-select form-control fill select2" id="warehouse_type_id"
                    style="font-size:14px;height:42px;">
                    <option value="">Pilih Tipe Gudang...</option>
                  </select>
                </div>
                <div class="col-md-4" id="warehouse_kepala_wrap">
                  <label class="text-muted mb-2"
                    style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.4px;">Kepala Operasional
                    <span class="text-danger">*</span></label>
                  <select class="form-select form-control fill select2" id="warehouse_kepala_staff_id"
                    style="font-size:14px;height:42px;">
                    <option value="">Pilih Kepala Operasional...</option>
                  </select>
                </div>
                <div class="col-12">
                  <label class="text-muted mb-2"
                    style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.4px;"><i
                      class="fe fe-map-pin me-1"></i>Alamat Lengkap</label>
                  <textarea class="form-control" id="warehouse_address" rows="2"
                    placeholder="Masukkan alamat lengkap gudang..." style="font-size:14px;resize:none;border-radius:8px;"></textarea>
                </div>
              </div>
            </div>

            {{-- Permissions Panel --}}
            <div class="p-4" style="background: #f8fafc;">
              <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                  <label class="mb-0 fw-bold text-dark" style="font-size:14px;"><i
                      class="fe fe-shield me-1 text-primary"></i> Akses Menu Sidebar</label>
                  <p class="text-muted mb-0 mt-1" style="font-size: 11px;">Centang menu yang diizinkan untuk diakses
                    dari gudang ini. Kosongkan jika ingin membuka semua akses.</p>
                </div>
                <div class="d-flex gap-2">
                  <button type="button" class="btn btn-sm wh-perm-btn wh-perm-btn--all"
                    id="btn-sidebar-menus-all">
                    <i class="fe fe-check-square"></i> Pilih Semua
                  </button>
                  <button type="button" class="btn btn-sm wh-perm-btn wh-perm-btn--none"
                    id="btn-sidebar-menus-none">
                    <i class="fe fe-square"></i> Kosongkan
                  </button>
                </div>
              </div>

              @php
                $warehousePermissionMenus =
                    json_decode(file_get_contents(public_path('assets/json/permission.json')), true) ?: [];
                $warehousePermissionGrouped = collect($warehousePermissionMenus)
                    ->filter(fn($p) => ($p['SubModules'] ?? '') !== 'Safety Stock')
                    ->groupBy('Modules');
                $warehouseMainOnlyMenus = \App\Support\WarehouseMenuAccess::MAIN_ONLY_MENUS;
              @endphp
              <style>
                #add_warehouse.modal {
                  overflow: hidden !important;
                }
                html:has(#add_warehouse.show),
                body:has(#add_warehouse.show) {
                  overflow: hidden !important;
                }
                #add_warehouse .modal-dialog {
                  height: calc(100dvh - 2rem) !important;
                  max-height: calc(100dvh - 2rem) !important;
                  min-height: 0 !important;
                  margin: 1rem auto !important;
                  display: flex !important;
                  align-items: stretch !important;
                }
                #add_warehouse .modal-content {
                  height: 100% !important;
                  max-height: 100% !important;
                  min-height: 0 !important;
                  display: flex !important;
                  flex-direction: column !important;
                  overflow: hidden !important;
                  border: none;
                  border-radius: 16px;
                }
                #add_warehouse form {
                  flex: 1 1 auto !important;
                  min-height: 0 !important;
                  height: auto !important;
                  max-height: none !important;
                  display: flex !important;
                  flex-direction: column !important;
                  overflow: hidden !important;
                }
                #add_warehouse .modal-header,
                #add_warehouse .modal-footer {
                  flex: 0 0 auto !important;
                }
                #add_warehouse .modal-body {
                  flex: 1 1 auto !important;
                  min-height: 0 !important;
                  overflow-y: auto !important;
                  overflow-x: hidden !important;
                }
                .menu-masonry {
                  column-count: 1;
                  column-gap: 16px;
                }

                @media (min-width: 576px) {
                  .menu-masonry {
                    column-count: 2;
                  }
                }

                .menu-card {
                  break-inside: avoid;
                  margin-bottom: 16px;
                  background: #ffffff;
                  border: 1px solid #e2e8f0;
                  border-radius: 8px;
                  padding: 12px;
                  box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02);
                  transition: all 0.2s ease;
                }

                .menu-card:hover {
                  border-color: #cbd5e1;
                  box-shadow: 0 4px 6px rgba(0, 0, 0, 0.04);
                }

                #add_warehouse .wh-perm-btn {
                  display: inline-flex;
                  align-items: center;
                  gap: 6px;
                  font-weight: 600;
                  font-size: 12px;
                  border-radius: 7px;
                  padding: 6px 12px;
                  cursor: pointer;
                  transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease, transform 0.12s ease, box-shadow 0.15s ease;
                }
                #add_warehouse .wh-perm-btn--all {
                  background: #eff6ff;
                  color: #2563eb;
                  border: 1px solid #bfdbfe;
                }
                #add_warehouse .wh-perm-btn--all:hover {
                  background: #dbeafe;
                  color: #1d4ed8;
                  border-color: #60a5fa;
                  transform: translateY(-1px);
                  box-shadow: 0 4px 10px -4px rgba(37, 99, 235, 0.45);
                }
                #add_warehouse .wh-perm-btn--all:active {
                  background: #2563eb;
                  color: #ffffff;
                  border-color: #1d4ed8;
                  transform: translateY(0) scale(0.97);
                  box-shadow: none;
                }
                #add_warehouse .wh-perm-btn--all:focus-visible {
                  outline: none;
                  box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.25);
                }
                #add_warehouse .wh-perm-btn--none {
                  background: #fef2f2;
                  color: #dc2626;
                  border: 1px solid #fecaca;
                }
                #add_warehouse .wh-perm-btn--none:hover {
                  background: #fee2e2;
                  color: #b91c1c;
                  border-color: #f87171;
                  transform: translateY(-1px);
                  box-shadow: 0 4px 10px -4px rgba(220, 38, 38, 0.4);
                }
                #add_warehouse .wh-perm-btn--none:active {
                  background: #dc2626;
                  color: #ffffff;
                  border-color: #b91c1c;
                  transform: translateY(0) scale(0.97);
                  box-shadow: none;
                }
                #add_warehouse .wh-perm-btn--none:focus-visible {
                  outline: none;
                  box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.25);
                }
                #add_warehouse .pg-btn-cancel:active,
                #add_warehouse .pg-btn-save:active {
                  transform: scale(0.97);
                }
              </style>
              <div id="warehouse_sidebar_menus" class="border p-3 bg-white" style="border-radius: 12px;">
                <div class="menu-masonry">
                  @foreach ($warehousePermissionGrouped as $module => $items)
                    <div class="menu-card">
                      <div class="form-check m-0 mb-3 d-flex align-items-center gap-2"
                        style="border-bottom: 1px dashed #cbd5e1; padding-bottom: 8px;">
                        <input class="form-check-input module-check-all m-0" type="checkbox"
                          id="mod_menu_{{ Str::slug($module) }}"
                          style="cursor:pointer; width:16px; height:16px; margin-top:0;">
                        <label class="form-check-label fw-bold text-dark mb-0"
                          for="mod_menu_{{ Str::slug($module) }}" style="font-size:13.5px; cursor:pointer;">
                          {{ $module }}
                        </label>
                      </div>
                      <div class="d-flex flex-column gap-2 px-1">
                        @foreach ($items as $item)
                          @php
                            $isMainOnlyMenu = in_array($item['SubModules'] ?? '', $warehouseMainOnlyMenus, true);
                          @endphp
                          <div class="form-check m-0 d-flex align-items-center gap-2{{ $isMainOnlyMenu ? ' warehouse-menu-main-only d-none' : '' }}"
                            @if ($isMainOnlyMenu) data-main-only-menu="1" @endif>
                            <input class="form-check-input warehouse-sidebar-menu m-0" type="checkbox"
                              value="{{ $item['SubModules'] }}" id="wh_menu_{{ $item['Id'] }}"
                              @if ($isMainOnlyMenu) data-main-only-menu="1" @endif
                              style="cursor:pointer; width:14px; height:14px; margin-top:0;">
                            <label class="form-check-label text-secondary mb-0" for="wh_menu_{{ $item['Id'] }}"
                              style="font-size:12.5px; cursor:pointer;">
                              {{ $item['SubModules'] }}
                            </label>
                          </div>
                        @endforeach
                      </div>
                    </div>
                  @endforeach
                </div>
              </div>
            </div>
          </div>

          {{-- ── FOOTER ── --}}
          <div class="modal-footer pg-modal-footer">
            <button type="button" data-bs-dismiss="modal" class="btn pg-btn-cancel">Batal</button>
            <button type="button" class="btn pg-btn-save btn-save"><i class="fe fe-save me-1"></i>Simpan Gudang</button>
          </div>
        </form>
      </div>
    </div>
  </div>
