  <div class="modal modal-lg custom-modal fade" id="add_cash_sales" role="dialog" data-bs-backdrop="static"
    data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content armada-modal-content">
        <div class="modal-header armada-modal-header">
          <div class="armada-modal-head-left">
            <span class="armada-modal-ic"><i class="fe fe-user-check" aria-hidden="true"></i></span>
            <div class="form-header modal-header-title text-start mb-0">
              <h4 class="mb-0 modal-title">Tambah Aktivitas Sales</h4>
              {{-- GitHub #216: ref dokumen pembayaran API (PB/…), hanya terisi dari PMO --}}
              <small class="cash-ref-payment-number text-muted d-none">
                  Ref. Pembayaran
                  <i class="fe fe-info ms-1" style="font-size:11px;cursor:help" data-bs-toggle="tooltip" data-bs-placement="top" title="Referensi dari dokumen pembayaran Pegasus Management Order (PMO)."></i>:
                  <span class="fw-semibold text-dark"></span>
              </small>
            </div>
          </div>
          <button type="button" class="btn-close armada-modal-close" data-bs-dismiss="modal" aria-label="Tutup">
          </button>
        </div>
        <form action="#">
          <div class="modal-body armada-modal-body">
            <div class="form-groups-item border-0 pb-0">
              <div class="row g-3">
                <div class="col-12 col-lg-6">
                  <div class="input-block mb-0">
                    <label>Jenis Aktivitas</label>
                    <select class="form-select" id="jenis_input_sales">
                      <option value="saldo">Manajemen Saldo Kas</option>
                      <option value="operasional" selected>Aktivitas Operasional</option>
                    </select>
                  </div>
                </div>
                <div class="col-12 col-lg-6 saldo_kas">
                  <div class="input-block mb-0">
                    <label>Aksi Dana<span class="text-danger">*</span></label>
                    <select class="form-select fill" id="aksi_sales">
                      <option value=1>Pemasukan</option>
                      <option value=2>Setor ke Bank</option>
                      <option value=3>Pengembalian</option>
                    </select>
                  </div>
                </div>
                <div class="col-12">
                <div class="row g-3" id="inputModal">
                  <div class="col-12 col-lg-6">
                    <div class="input-block mb-0">
                      <label>Tanggal<span class="text-danger">*</span></label>
                      <input type="date" class="form-control fill" id="date_sales">
                    </div>
                  </div>
                  <div class="col-12 col-lg-6">
                    <div class="input-block mb-0" id="row-cash">
                      <label>Nama Sales<span class="text-danger">*</span></label>
                      <select class="form-select fill" id="staff_id_sales"></select>
                    </div>
                  </div>
                  <div class="col-12 pengembalian_docs" style="display:none">
                    <div class="input-block mb-0" id="row-penagihan-pengembalian">
                      <label>No. Penagihan</label>
                      <select class="form-select" id="return_docs_sales" multiple></select>
                    </div>
                  </div>
                  <div class="col-12 col-lg-6 foto operasional">
                    <label class="form-label d-flex">
                      Bukti Foto<span class="text-danger">*</span>
                      <span id="check_foto_sales" style="display: none" class="ms-2">
                        <div class="d-flex g-3">
                          <i class="fa fa-check-circle text-success mt-1"></i>
                          <p class="text-muted ms-1"><span id="jumlahFotoSales">1</span> gambar terunggah</p>
                        </div>
                      </span>
                    </label>
                    <div class="d-grid d-md-block gap-2">
                      <button type="button" class="btn cash-photo-btn cash-photo-btn--upload" id="btn-foto-bukti-sales">
                        <span class="cash-photo-btn-inner"><i class="fe fe-camera"></i><span>Foto Bukti</span></span>
                      </button>
                      <button type="button" class="btn cash-photo-btn cash-photo-btn--view" id="btn-lihat-bukti-sales"
                        style="display: none">
                        <span class="cash-photo-btn-inner"><i class="fe fe-image"></i><span>Lihat Bukti</span></span>
                      </button>
                    </div>
                    <input type="hidden" name="" id="bukti_sales">
                  </div>
                  <div class="col-12 col-lg-6 saldo_kas banks">
                    <div class="input-block mb-0" id="row-bank">
                      <label>Bank Account<span class="text-danger">*</span></label>
                      <select class="form-select fill" id="bank_account"></select>
                    </div>
                  </div>
                  <div class="col-12 col-lg-6 saldo_kas">
                    <div class="input-block mb-0">
                      <label>Nominal<span class="text-danger">*</span></label>
                      <div class="input-group fix-nominal">
                        <span class="input-group-text">Rp</span>
                        <input class="form-control fill number-minus nominal_minus saldos" id="oc_nominal_sales"
                          placeholder="Contoh: 10.000">
                      </div>
                    </div>
                  </div>
                  <div class="col-12 col-lg-6 saldo_kas">
                    <div class="input-block mb-0">
                      <label>Keterangan<span class="text-danger">*</span></label>
                      <input type="text" class="form-control fill saldos" id="oc_notes_sales"
                        placeholder="Contoh: Pengembalian kas harian">
                    </div>
                  </div>
                  <div class="col-12 mt-3 mb-3 operasional pg-popup-table-input">
                    <div class="row input_table g-3 align-items-end">
                      <div class="col-lg-6 col-12">
                        <div class="input-block mb-3" id="row-product">
                          <label>Nama Pencatatan<span class="text-danger">*</span></label>
                          <select class="form-select fill_catatan" id="cc_id_sales"></select>
                        </div>
                      </div>
                      <div class="col-12 col-lg-5 add">
                        <div class="input-block mb-3">
                          <label>Nominal<span class="text-danger">*</span></label>
                          <div class="input-group fix-nominal">
                            <span class="input-group-text">Rp </span>
                            <input class="form-control fill_catatan number-minus nominal_minus" id="csd_nominal"
                              placeholder="Contoh: 10.000"></input>
                          </div>
                        </div>
                      </div>
                      <div class="col-12 col-md-12 col-lg-1 add">
                        <label class="mb-2 d-none d-lg-block">&nbsp;</label>
                        <button type="button" class="btn btn-primary w-100 btn-add-sales mb-3">
                          +
                        </button>
                      </div>
                    </div>
                  </div>
                  <div class="col-12 py-3 mb-3 operasional">
                    <div class="table-responsive pg-popup-table-scroll">
                      <table class="table table-center" id="tableDetailSales" style="min-height: 15vh">
                        <thead>
                          <tr>
                            <th>No</th>
                            <th>Tipe</th>
                            <th>Keterangan</th>
                            <th class="text-end">Nominal</th>
                            <th class="no-sort text-center col-aksi">Aksi</th>
                          </tr>
                        </thead>
                        <tbody>
                          <tr class="pg-popup-table-empty">
                            <td colspan="5">Belum ada aktivitas. Tambahkan lewat form di atas.</td>
                          </tr>
                        </tbody>
                        <tfoot>
                          <tr>
                            <td colspan="3" class="text-end fw-bold">Total : </td>
                            <td class="total_sales text-end fw-bold">Rp 0</td>
                            <td class="col-aksi"></td>
                          </tr>
                        </tfoot>
                      </table>
                    </div>
                  </div>
                </div>
                </div>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" data-bs-dismiss="modal" class="btn btn-back cancel-btn me-2">Batal</button>
            <button type="button" class="btn btn-primary paid-continue-btn btn-save-sales">Tambah
              Aktivitas</button>
          </div>
        </form>
      </div>
    </div>
  </div>
