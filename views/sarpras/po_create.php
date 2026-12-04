<?php
// views/sarpras/po_create.php
use Core\SecurityHelper;

$isYayasan = $access['isYayasan'];
$initialUnitId = (int)($unit['id'] ?? 2);
?>

<div class="page-header" style="margin-bottom: 24px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
        <div>
            <div style="display: flex; align-items: center; gap: 10px;">
                <h1 class="page-title" style="margin: 0; font-size: 24px; font-weight: 800; color: #1e293b;">
                    <i class="fa-solid fa-file-pen" style="color: #0f766e; margin-right: 8px;"></i> Formulir Permintaan Barang (Purchase Order)
                </h1>
                <span class="badge" style="background: #ccfbf1; color: #0f766e; border: 1px solid #99f6e4; font-size: 13px; font-weight: 700; padding: 4px 10px;">
                    Pengajuan Baru
                </span>
            </div>
            <div class="page-subtitle" style="color: #64748b; font-size: 13px; margin-top: 4px;">
                Isi rincian pengadaan barang atau pengerjaan sarpras. Formulir akan otomatis masuk ke antrean persetujuan Kepala Sekolah.
            </div>
        </div>
        <div>
            <a href="<?= $baseUrl ?>/sarpras/po" class="btn btn-outline" style="display: inline-flex; align-items: center; gap: 6px;">
                <i class="fa-solid fa-arrow-left"></i> Kembali ke Daftar PO
            </a>
        </div>
    </div>
</div>

<form method="POST" action="<?= $baseUrl ?>/sarpras/po/save" enctype="multipart/form-data" id="poForm">
    <?= $csrfField ?>

    <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 10px; padding: 12px 16px; margin-bottom: 18px; font-size: 13px; color: #1e40af; display: flex; align-items: center; gap: 10px;">
        <i class="fa-solid fa-circle-exclamation" style="font-size: 16px;"></i>
        <span><strong>Perhatian:</strong> Seluruh isian formulir PO (termasuk Kategori Dokumen, Tanggal Delivery, Spesifikasi Item, Tanggal Waktu Pengadaan, Kategori Aset, Foto Referensi dari upload/Galeri Unit, dan Catatan Khusus) <strong>wajib diisi lengkap oleh Sarpras</strong>.</span>
    </div>

    <!-- IMPORT EXCEL PO & VERIFIKASI OTOMATIS -->
    <div class="card" style="margin-bottom: 20px; border: 1px solid #99f6e4; background: #f0fdfa; border-radius: 12px;">
        <div class="card-body" style="padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
            <div>
                <div style="font-size: 14px; font-weight: 800; color: #0f766e;">
                    <i class="fa-solid fa-file-excel me-1"></i> Import Pengisian Form PO dari Excel (Dengan Verifikasi)
                </div>
                <div style="font-size: 12px; color: #047857; margin-top: 2px;">
                    Unduh template Excel unit Anda, isi data header &amp; daftar barang, lalu unggah untuk diverifikasi sebelum mengisi form otomatis. Foto tetap diupload manual atau dipilih dari Galeri Unit.
                </div>
            </div>
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <button type="button" class="btn btn-outline" onclick="downloadPoExcelTemplate()" style="border-color: #0f766e; color: #0f766e; font-weight: 700;">
                    <i class="fa-solid fa-download me-1"></i> Unduh Template Excel PO
                </button>
                <input type="file" id="poExcelFileInput" accept=".xlsx,.xls" class="form-control" style="width: 220px; font-size: 12px; background: #ffffff;">
                <button type="button" class="btn btn-primary" onclick="uploadAndVerifyPoExcel()" style="font-weight: 700;">
                    <i class="fa-solid fa-magnifying-glass-chart me-1"></i> Upload &amp; Verifikasi Excel
                </button>
            </div>
        </div>
    </div>

    <!-- HEADER KOP & INFORMASI DASAR PO -->
    <div class="card" style="margin-bottom: 24px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); border: 1px solid #e2e8f0; border-radius: 12px;">
        <div class="card-header" style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 16px 20px;">
            <h3 class="card-title" style="margin: 0; font-size: 16px; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-building-columns" style="color: #0f766e;"></i> Informasi Pengadaan & Satuan Unit
            </h3>
        </div>
        <div class="card-body" style="padding: 20px;">
            <div class="grid-cols-3" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 16px;">
                <div>
                    <label class="form-label" style="font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px; display: block;">
                        No. Referensi PO <span class="text-danger">*</span>
                    </label>
                    <input type="text" name="po_number" id="poNumberInput" class="form-control" value="<?= SecurityHelper::escape($suggestedRef) ?>" required>
                    <small style="color: #64748b; font-size: 11px;">Format: REQ/[UNIT]/[BULAN TAHUN]</small>
                </div>

                <div>
                    <label class="form-label" style="font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px; display: block;">
                        Tanggal Pengajuan <span class="text-danger">*</span>
                    </label>
                    <input type="date" name="request_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>

                <div>
                    <label class="form-label" style="font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px; display: block;">
                        Kategori Dokumen PO <span class="text-danger">*</span>
                    </label>
                    <select name="po_category" class="form-control" required style="font-weight: 700; color: #0f766e;">
                        <option value="">-- Pilih Kategori Dokumen --</option>
                        <option value="Perawatan">Perawatan (Pemeliharaan / Perbaikan)</option>
                        <option value="Pengadaan Baru">Pengadaan Baru</option>
                    </select>
                </div>

                <div>
                    <label class="form-label" style="font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px; display: block;">
                        Satuan Unit Pemohon <span class="text-danger">*</span>
                    </label>
                    <?php if ($isYayasan): ?>
                        <select name="unit_id" id="poUnitSelect" class="form-control" onchange="onUnitChanged(this.value)" required style="font-weight: 700; color: #0f766e; border-color: #0d9488;">
                            <?php foreach ($units as $u): ?>
                                <option value="<?= $u['id'] ?>" data-code="<?= SecurityHelper::escape($u['code']) ?>" <?= ($initialUnitId === (int)$u['id']) ? 'selected' : '' ?>>
                                    <?= SecurityHelper::escape($u['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small style="color: #0f766e; font-size: 11px;"><i class="fa-solid fa-circle-info me-1"></i>Pilihan lokasi & aset otomatis mengikuti unit terpilih.</small>
                    <?php else: ?>
                        <input type="text" class="form-control" value="<?= SecurityHelper::escape($unit['name'] ?? 'Unit Sekolah') ?>" readonly style="background: #f8fafc; font-weight: 600;">
                        <input type="hidden" name="unit_id" id="poUnitSelect" value="<?= $initialUnitId ?>" data-code="<?= SecurityHelper::escape($unit['code'] ?? 'AIS') ?>">
                    <?php endif; ?>
                </div>
            </div>

            <div class="grid-cols-2" style="display: grid; grid-template-columns: 2fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div>
                    <label class="form-label" style="font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px; display: block;">
                        Alasan Permintaan <span class="text-danger">*</span>
                    </label>
                    <input type="text" name="reason" class="form-control" placeholder="Contoh: Memenuhi kebutuhan siswa/i dan guru" required>
                </div>
                <div>
                    <label class="form-label" style="font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px; display: block;">
                        Pengadaan Melalui <span class="text-danger">*</span>
                    </label>
                    <input type="text" name="procurement_division" class="form-control" value="Divisi Pengadaan Barang" readonly required style="background: #f8fafc;">
                </div>
            </div>

            <div class="grid-cols-2" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div>
                    <label class="form-label" style="font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px; display: block;">
                        Tanggal Delivery Yang Diharapkan <span class="text-danger">*</span>
                    </label>
                    <input type="date" name="delivery_date" class="form-control" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>
                </div>
                <div>
                    <label class="form-label" style="font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px; display: block;">
                        Lokasi Delivery <span class="text-danger">*</span>
                    </label>
                    <select name="delivery_location" id="deliveryLocationSelect" class="form-control" onchange="onDeliveryLocationChange(this)" required style="font-weight: 600;">
                        <!-- Opsi terisi otomatis sesuai unit sarpras -->
                    </select>
                    <input type="text" name="custom_delivery_location" id="customDeliveryLocationInput" class="form-control" placeholder="Ketik lokasi delivery lainnya..." style="display: none; margin-top: 6px; font-size: 13px;">
                    <small style="color: #64748b; font-size: 11px;">Pilihan lokasi delivery hanya menampilkan area / ruangan pada unit sarpras terkait.</small>
                </div>
            </div>

            <!-- TOGGLE KONTRAKTOR -->
            <div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; padding: 14px; margin-top: 8px;">
                <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; font-weight: 700; color: #92400e; margin: 0;">
                    <input type="checkbox" name="needs_contractor" id="needsContractor" value="1" style="width: 18px; height: 18px;">
                    <span>Butuh Pengerjaan Lebih Lanjut yang Membutuhkan Kontraktor?</span>
                </label>
                <div style="font-size: 12px; color: #b45309; margin-top: 4px; padding-left: 28px;">
                    <i class="fa-solid fa-circle-info me-1"></i> Jika dicentang, setelah disetujui Direktur Pengadaan, PO akan otomatis diteruskan ke <strong>Direktur Sarpras (Yayasan)</strong> untuk persetujuan pengerjaan kontraktor. Jika tidak, cukup sampai Direktur Pengadaan.
                </div>
            </div>

            <!-- TOGGLE PO GEDUNG BERSAMA (MULTI-UNIT 1 DEPUTI) -->
            <div style="background: #f0fdfa; border: 1px solid #99f6e4; border-radius: 8px; padding: 14px; margin-top: 10px;">
                <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; font-weight: 700; color: #0f766e; margin: 0;">
                    <input type="checkbox" name="is_shared_building" id="isSharedBuilding" value="1" onchange="onSharedBuildingToggle()" style="width: 18px; height: 18px;">
                    <span><i class="fa-solid fa-building-user me-1"></i> PO Gedung / Fasilitas Bersama (Multi-Unit — 1 Deputi)</span>
                </label>
                <div style="font-size: 12px; color: #0f766e; margin-top: 4px; padding-left: 28px;">
                    Pengajuan diteruskan langsung ke <strong>Deputi Pendidikan</strong> (seluruh Kepala Sekolah unit terdampak otomatis menjadi <strong>CC</strong>) dan beban RAPBS dipotong seimbang per item dari seluruh unit terpilih.
                </div>
                <div id="sharedBuildingPanel" style="display: none; margin-top: 12px; padding-top: 12px; border-top: 1px dashed #5eead4; padding-left: 28px;">
                    <div id="sharedDeputiInfoLabel" style="font-size: 12px; font-weight: 700; color: #0f172a; margin-bottom: 8px;"></div>
                    <div id="sharedUnitsCheckboxWrap" style="display: flex; flex-wrap: wrap; gap: 10px;"></div>
                    <div id="sharedUnitsMinWarn" style="display: none; margin-top: 8px; font-size: 11.5px; color: #b91c1c; font-weight: 700;">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i> Pilih minimal 2 unit sekolah yang berada di bawah Deputi Pendidikan yang sama.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- DAFTAR ITEM BARANG DINAMIS -->
    <div class="card" style="margin-bottom: 24px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); border: 1px solid #e2e8f0; border-radius: 12px;">
        <div class="card-header" style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div>
                <h3 class="card-title" style="margin: 0; font-size: 16px; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-list-check" style="color: #0f766e;"></i> Rincian Barang yang Diminta
                </h3>
                <div style="font-size: 12px; color: #64748b; margin-top: 2px;">
                    Pilih barang dari daftar aset sekolah untuk pengisian posisi stok otomatis, atau input barang baru.
                </div>
            </div>
            <button type="button" class="btn btn-sm btn-primary" onclick="addItemRow()" style="display: inline-flex; align-items: center; gap: 6px;">
                <i class="fa-solid fa-plus"></i> Tambah Baris Barang
            </button>
        </div>
        <div class="card-body" style="padding: 0;">
            <div class="table-responsive">
                <table class="table" id="itemsTable" style="width: 100%; margin: 0;">
                    <thead>
                        <tr style="background: #0f766e; color: #ffffff; font-size: 12px; text-transform: uppercase;">
                            <th style="padding: 12px 10px; width: 40px; text-align: center;">No</th>
                            <th style="padding: 12px 10px; min-width: 220px;">Pilih Aset / Deskripsi Item *</th>
                            <th style="padding: 12px 10px; min-width: 120px;">Size / Spesifikasi *</th>
                            <th style="padding: 12px 10px; width: 85px;">RAPBS *</th>
                            <th style="padding: 12px 10px; min-width: 210px;">Pos / Item RAPBS Unit *</th>
                            <th style="padding: 12px 10px; width: 90px;">Satuan *</th>
                            <th style="padding: 12px 10px; width: 100px; text-align: center;">Posisi Stok *</th>
                            <th style="padding: 12px 10px; width: 80px; text-align: center;">ORDER *</th>
                            <th style="padding: 12px 10px; min-width: 145px;">Anggaran Satuan (Rp) *</th>
                            <th style="padding: 12px 10px; min-width: 145px;">Waktu Pengadaan *</th>
                            <th style="padding: 12px 10px; min-width: 150px;">Beban/Sub Unit *</th>
                            <th style="padding: 12px 10px; min-width: 150px;">Kategori / Tipe *</th>
                            <th style="padding: 12px 10px; min-width: 160px;">Foto Referensi *</th>
                            <th style="padding: 12px 10px; width: 40px; text-align: center;">Hapus</th>
                        </tr>
                    </thead>
                    <tbody id="itemsTbody">
                        <!-- Default Row 1 -->
                        <tr class="item-row" data-row-index="0" style="border-bottom: 1px solid #e2e8f0;">
                            <td class="row-number" style="text-align: center; font-weight: 700; color: #64748b; padding: 10px 4px;">1</td>
                            <td style="padding: 10px 6px;">
                                <div style="margin-bottom: 5px;">
                                    <select class="form-control asset-select" onchange="onAssetChosen(this)" style="font-size: 11px; padding: 4px 6px; background: #f0fdfa; border: 1px solid #99f6e4; color: #0f766e; font-weight: 600; border-radius: 6px;">
                                        <!-- Opsi aset unit sekolah terisi otomatis -->
                                    </select>
                                </div>
                                <input type="text" name="description[0]" class="form-control item-desc-input" placeholder="Nama item / merk *" required style="font-size: 13px;">
                            </td>
                            <td style="padding: 10px 6px;">
                                <input type="text" name="specs[0]" class="form-control" placeholder="Size / Spek *" required style="font-size: 13px;">
                            </td>
                            <td style="padding: 10px 6px;">
                                <select name="rapbs[0]" class="form-control rapbs-mode-select" onchange="onRapbsModeChange(this)" required style="font-size: 12px; padding: 6px 4px;">
                                    <option value="YA" selected>YA</option>
                                    <option value="TIDAK">TIDAK</option>
                                </select>
                            </td>
                            <td style="padding: 10px 6px;">
                                <select name="rapbs_item_id[0]" class="form-control rapbs-item-select" onchange="recalculatePoBudget()" required style="font-size: 11.5px; padding: 6px 4px;">
                                    <!-- Opsi pos RAPBS unit terisi otomatis -->
                                </select>
                                <div class="shared-rapbs-container" data-row-index="0" style="display: none;"></div>
                                <div class="non-rapbs-badge" style="display: none; font-size: 11px; color: #92400e; background: #fef3c7; border: 1px solid #fde68a; border-radius: 6px; padding: 5px 8px; font-weight: 600;">
                                    <i class="fa-solid fa-circle-info me-1"></i> Non-RAPBS: Diajukan ke Deputi &amp; Dir. Pendidikan
                                </div>
                            </td>
                            <td style="padding: 10px 6px;">
                                <input type="text" name="unit_of_measure[0]" class="form-control" value="unit" placeholder="unit/pcs *" required style="font-size: 12px;">
                            </td>
                            <td style="padding: 10px 6px;">
                                <input type="number" name="stock_position[0]" class="form-control stock-pos-input" value="0" min="0" required style="font-size: 12px; text-align: center; font-weight: 700;">
                                <div class="stock-info-label" style="font-size: 10px; color: #0d9488; text-align: center; margin-top: 3px; font-weight: 600;"></div>
                            </td>
                            <td style="padding: 10px 6px;">
                                <input type="number" name="quantity_ordered[0]" class="form-control qty-order-input" value="1" min="1" oninput="recalculatePoBudget()" required style="font-size: 13px; font-weight: 700; text-align: center;">
                            </td>
                            <td style="padding: 10px 6px;">
                                <input type="number" name="estimated_unit_price[0]" class="form-control est-price-input" min="1" step="1" placeholder="Rp..." oninput="recalculatePoBudget()" required style="font-size: 12.5px; font-weight: 700;">
                                <div class="row-subtotal-label" style="font-size: 10.5px; color: #0f766e; margin-top: 3px; font-weight: 700;">Subtotal: Rp 0</div>
                            </td>
                            <td style="padding: 10px 6px;">
                                <input type="date" name="procurement_time[0]" class="form-control" value="<?= date('Y-m-d', strtotime('+14 days')) ?>" required style="font-size: 12px;">
                            </td>
                            <td style="padding: 10px 6px;">
                                <select name="cost_burden_unit[0]" class="form-control cost-burden-select" onchange="onCostBurdenChange(this)" required style="font-size: 12px; padding: 6px 4px;">
                                    <!-- Opsi beban/sub unit terisi otomatis -->
                                </select>
                                <input type="text" name="custom_cost_burden[0]" class="form-control custom-cost-burden-input" placeholder="Ketik sub unit..." style="display: none; font-size: 12px; margin-top: 4px;">
                            </td>
                            <td style="padding: 10px 6px;">
                                <select name="item_category_id[0]" class="form-control" required style="font-size: 12px; margin-bottom: 4px;">
                                    <option value="">-- Kategori * --</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= $cat['id'] ?>"><?= SecurityHelper::escape($cat['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <label style="font-size: 11px; display: flex; align-items: center; gap: 4px; color: #475569; cursor: pointer;">
                                    <input type="checkbox" name="is_consumable[0]" value="1">
                                    ATK / Pecah Belah
                                </label>
                            </td>
                            <td style="padding: 10px 6px;">
                                <input type="file" name="item_photo[0]" class="form-control item-photo-file-input" accept="image/*" required onchange="onManualPhotoSelected(this)" style="font-size: 11px; padding: 4px 6px; margin-bottom: 4px;">
                                <input type="hidden" name="gallery_photo_path[0]" class="gallery-photo-path-input" value="">
                                <button type="button" class="btn btn-sm btn-outline" onclick="openPoGalleryModal(this)" style="font-size: 11px; padding: 3px 8px; width: 100%; border-color: #0f766e; color: #0f766e; font-weight: 600;">
                                    <i class="fa-solid fa-images me-1"></i> Pilih dari Galeri Unit
                                </button>
                                <div class="gallery-preview-box" style="display: none; margin-top: 6px; padding: 4px; background: #f0fdfa; border: 1px solid #99f6e4; border-radius: 6px; align-items: center; gap: 6px;">
                                    <img src="" class="gallery-preview-img" alt="Galeri" style="width: 34px; height: 34px; object-fit: cover; border-radius: 4px;">
                                    <div style="flex: 1; min-width: 0;">
                                        <div class="gallery-preview-label" style="font-size: 10px; font-weight: 700; color: #0f766e; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"></div>
                                        <button type="button" onclick="clearGalleryPhoto(this)" style="background: none; border: none; padding: 0; font-size: 10px; color: #dc2626; cursor: pointer; font-weight: 600;">Hapus pilihan</button>
                                    </div>
                                </div>
                            </td>
                            <td style="text-align: center; padding: 10px 4px;">
                                <button type="button" class="btn btn-sm btn-outline text-danger" onclick="removeRow(this)" title="Hapus baris">
                                    <i class="fa-solid fa-trash-can"></i>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- RINGKASAN ANGGARAN & PERINGATAN OVER-BUDGET -->
    <div id="poBudgetSummaryBar" style="background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 12px; padding: 16px 20px; margin-bottom: 24px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <div style="font-size: 14px; font-weight: 700; color: #0f172a;">
                <i class="fa-solid fa-calculator text-primary me-1"></i> Total Estimasi Anggaran PO:
                <span id="poGrandTotalText" style="color: #0f766e; font-size: 16px;">Rp 0</span>
            </div>
            <div id="poNonRapbsNotice" style="display: none; background: #fef3c7; border: 1px solid #fde68a; color: #92400e; padding: 6px 12px; border-radius: 8px; font-size: 12px; font-weight: 700;">
                <i class="fa-solid fa-route me-1"></i> Terdapat item Non-RAPBS: PO akan melewati persetujuan tambahan Deputi Pendidikan &rarr; Direktur Pendidikan.
            </div>
        </div>
        <div id="poOverBudgetAlert" style="display: none; margin-top: 12px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 12px 14px; border-radius: 8px; font-size: 13px; font-weight: 700;"></div>
    </div>

    <!-- CATATAN KHUSUS -->
    <div class="card" style="margin-bottom: 24px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); border: 1px solid #e2e8f0; border-radius: 12px;">
        <div class="card-body" style="padding: 20px;">
            <label class="form-label" style="font-weight: 700; font-size: 13px; color: #0f172a; margin-bottom: 6px; display: block;">
                Catatan khusus / keterangan tambahan <span class="text-danger">*</span>
            </label>
            <textarea name="special_notes" class="form-control" rows="3" placeholder="Tuliskan catatan urgensi, merk tertentu, kondisi barang, atau ketentuan instalasi khusus (wajib diisi)..." required></textarea>
        </div>
        <div class="card-footer" style="background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div style="font-size: 12px; color: #64748b;">
                <i class="fa-solid fa-clock-rotate-left me-1"></i> Setelah diajukan, timestamp pengajuan PO akan tercatat otomatis pada sistem.
            </div>
            <div style="display: flex; gap: 10px;">
                <a href="<?= $baseUrl ?>/sarpras/po" class="btn btn-outline">Batal</a>
                <button type="submit" id="poSubmitBtn" class="btn btn-primary" style="padding: 10px 24px; font-weight: 700; font-size: 14px;">
                    <i class="fa-solid fa-paper-plane me-1"></i> Kirim Formulir PO ke Kepala Sekolah
                </button>
            </div>
        </div>
    </div>
</form>

<!-- MODAL VERIFIKASI HASIL UPLOAD EXCEL PO -->
<div id="poExcelVerifyModal" style="display: none; position: fixed; inset: 0; background: rgba(15,23,42,0.55); z-index: 1060; align-items: center; justify-content: center; padding: 16px;">
    <div style="background: #ffffff; border-radius: 12px; width: 100%; max-width: 1040px; max-height: 90vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);">
        <div style="padding: 16px 20px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; background: #f0fdfa;">
            <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: #0f766e;">
                <i class="fa-solid fa-clipboard-check me-2"></i> Halaman Verifikasi Import Excel PO
            </h3>
            <button type="button" onclick="closePoExcelVerifyModal()" style="background: none; border: none; font-size: 22px; cursor: pointer; color: #64748b;">&times;</button>
        </div>
        <div style="padding: 18px 20px; overflow-y: auto; flex: 1;" id="poExcelVerifyBody"></div>
        <div style="padding: 14px 20px; border-top: 1px solid #e2e8f0; background: #f8fafc; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div style="font-size: 12px; color: #92400e; font-weight: 600;">
                <i class="fa-solid fa-camera me-1"></i> Setelah diterapkan ke form, silakan lengkapi Foto Referensi tiap item (upload manual atau pilih dari Galeri Unit).
            </div>
            <div style="display: flex; gap: 8px;">
                <button type="button" class="btn btn-outline" onclick="closePoExcelVerifyModal()">Batal</button>
                <button type="button" class="btn btn-primary" onclick="applyVerifiedExcelToForm()" style="font-weight: 700;">
                    <i class="fa-solid fa-check-double me-1"></i> Terapkan ke Formulir PO
                </button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL GALERI FOTO REFERENSI PO UNIT -->
<div id="poGalleryModal" style="display: none; position: fixed; inset: 0; background: rgba(15,23,42,0.55); z-index: 1065; align-items: center; justify-content: center; padding: 16px;">
    <div style="background: #ffffff; border-radius: 12px; width: 100%; max-width: 860px; max-height: 88vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);">
        <div style="padding: 16px 20px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; background: #f8fafc;">
            <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: #0f172a;">
                <i class="fa-solid fa-images text-primary me-2"></i> Galeri Foto Referensi Unit Sekolah
            </h3>
            <button type="button" onclick="closePoGalleryModal()" style="background: none; border: none; font-size: 22px; cursor: pointer; color: #64748b;">&times;</button>
        </div>
        <div style="padding: 14px 20px; border-bottom: 1px solid #f1f5f9;">
            <input type="text" id="poGallerySearchInput" class="form-control" placeholder="Cari nama barang di galeri unit..." oninput="renderPoGalleryGrid()">
        </div>
        <div style="padding: 18px 20px; overflow-y: auto; flex: 1;" id="poGalleryGridContainer"></div>
    </div>
</div>

<script>
let rowIndex = 1;
const assetsByUnit = <?= json_encode($assetsByUnit, JSON_UNESCAPED_UNICODE) ?>;
const locationsByUnit = <?= json_encode($locationsByUnit, JSON_UNESCAPED_UNICODE) ?>;
const subUnitsByUnit = <?= json_encode($subUnitsByUnit, JSON_UNESCAPED_UNICODE) ?>;
const rapbsByUnit = <?= json_encode($rapbsByUnit ?? [], JSON_UNESCAPED_UNICODE) ?>;
const galleryByUnit = <?= json_encode($galleryByUnit ?? [], JSON_UNESCAPED_UNICODE) ?>;
const sameDeputiByUnit = <?= json_encode($sameDeputiByUnit ?? [], JSON_UNESCAPED_UNICODE) ?>;
const categories = <?= json_encode($categories, JSON_UNESCAPED_UNICODE) ?>;
let verifiedExcelPayload = null;
let activeGalleryRow = null;

const categoryOptionsHtml = `
    <option value="">-- Kategori --</option>
    <?php foreach ($categories as $cat): ?>
        <option value="<?= $cat['id'] ?>"><?= SecurityHelper::escape($cat['name']) ?></option>
    <?php endforeach; ?>
`;

function escapeHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function getCurrentUnitId() {
    const el = document.getElementById('poUnitSelect');
    return parseInt(el ? el.value : <?= $initialUnitId ?>) || <?= $initialUnitId ?>;
}

function getAssetOptionsHtml(unitId) {
    const assets = assetsByUnit[unitId] || [];
    let html = `<option value="">-- Pilih dari Aset Sekolah Ini (Stok Otomatis) --</option>`;
    if (assets.length > 0) {
        assets.forEach(a => {
            const stock = parseInt(a.total_stock) || 0;
            const catId = a.category_id || '';
            const isCons = a.is_consumable ? '1' : '0';
            const loc = a.location ? ` [${a.location}]` : '';
            html += `<option value="${escapeHtml(a.name)}" data-name="${escapeHtml(a.name)}" data-stock="${stock}" data-cat="${catId}" data-consumable="${isCons}">${escapeHtml(a.name)} (Stok: ${stock})${escapeHtml(loc)}</option>`;
        });
    } else {
        html += `<option value="" disabled>(Belum ada data aset di unit ini)</option>`;
    }
    html += `<option value="__NEW__">+ Input Barang Baru (Stok 0)...</option>`;
    return html;
}

function formatRupiahJs(num) {
    return 'Rp ' + Math.round(num || 0).toLocaleString('id-ID');
}

function getRapbsOptionsHtml(unitId) {
    const items = rapbsByUnit[unitId] || [];
    let html = `<option value="">-- Pilih Pos RAPBS Unit --</option>`;
    if (items.length === 0) {
        html += `<option value="" disabled>(Belum ada item RAPBS di unit &amp; TA aktif — pilih RAPBS: TIDAK jika Non-RAPBS)</option>`;
    } else {
        items.forEach(it => {
            const rem = Math.max(0, parseFloat(it.remaining_amount) || 0);
            const st = it.header_status ? ` [${it.header_status}]` : '';
            html += `<option value="${it.id}" data-remaining="${rem}" data-pos="${escapeHtml(it.pos_code)}" data-ket="${escapeHtml(it.keterangan)}">[Pos ${escapeHtml(it.pos_code)}] ${escapeHtml(it.keterangan)}${escapeHtml(st)} — Sisa: ${formatRupiahJs(rem)}</option>`;
        });
    }
    return html;
}

function onRapbsModeChange(selectEl) {
    const row = selectEl.closest('.item-row');
    if (!row) return;
    const isShared = document.getElementById('isSharedBuilding')?.checked;
    const rapbsSelect = row.querySelector('.rapbs-item-select');
    const sharedBox = row.querySelector('.shared-rapbs-container');
    const nonRapbsBadge = row.querySelector('.non-rapbs-badge');
    if (selectEl.value === 'TIDAK') {
        if (rapbsSelect) {
            rapbsSelect.style.display = 'none';
            rapbsSelect.required = false;
            rapbsSelect.value = '';
        }
        if (sharedBox) sharedBox.style.display = 'none';
        if (nonRapbsBadge) nonRapbsBadge.style.display = 'block';
    } else {
        if (isShared) {
            if (rapbsSelect) {
                rapbsSelect.style.display = 'none';
                rapbsSelect.required = false;
            }
            if (sharedBox) sharedBox.style.display = 'block';
            renderSharedRapbsForRow(row);
        } else {
            if (rapbsSelect) {
                rapbsSelect.style.display = 'block';
                rapbsSelect.required = true;
            }
            if (sharedBox) sharedBox.style.display = 'none';
        }
        if (nonRapbsBadge) nonRapbsBadge.style.display = 'none';
    }
    recalculatePoBudget();
}

function getSelectedSharedUnitIds() {
    return Array.from(document.querySelectorAll('.shared-unit-checkbox:checked')).map(el => parseInt(el.value, 10)).filter(Boolean);
}

function calculateEqualSharesJs(totalAmount, unitIds) {
    const count = unitIds.length;
    if (!count) return {};
    const rounded = Math.round(totalAmount || 0);
    const base = Math.floor(rounded / count);
    const rem = rounded - (base * count);
    const shares = {};
    unitIds.forEach((uid, idx) => {
        shares[uid] = base + (idx === 0 ? rem : 0);
    });
    return shares;
}

function renderSharedUnitCheckboxes(primaryUnitId) {
    const info = sameDeputiByUnit[primaryUnitId] || { deputi_name: '', units: [] };
    const lbl = document.getElementById('sharedDeputiInfoLabel');
    const wrap = document.getElementById('sharedUnitsCheckboxWrap');
    if (!wrap) return;
    if (lbl) {
        lbl.innerHTML = info.deputi_name
            ? `<i class="fa-solid fa-user-tie me-1"></i> Deputi Pembina: <span style="color:#0f766e;">${escapeHtml(info.deputi_name)}</span> (Pilih unit-unit terdampak di bawah)`
            : `<span style="color:#b45309;">Unit ini belum dipetakan ke Deputi Pendidikan tertentu.</span>`;
    }
    const units = info.units || [];
    if (units.length < 2) {
        wrap.innerHTML = `<div style="font-size:12px; color:#b45309;">Hanya tersedia ${units.length} unit di bawah Deputi yang sama, sehingga PO Gedung Bersama Multi-Unit tidak tersedia.</div>`;
        return;
    }
    wrap.innerHTML = units.map(u => {
        const uid = parseInt(u.id, 10);
        const isPrimary = uid === parseInt(primaryUnitId, 10);
        return `<label style="display:inline-flex; align-items:center; gap:6px; background:#ffffff; border:1px solid #99f6e4; padding:6px 10px; border-radius:8px; cursor:pointer; font-size:12.5px; font-weight:600; color:#0f172a;">
            <input type="checkbox" name="shared_unit_ids[]" class="shared-unit-checkbox" value="${uid}" ${isPrimary ? 'checked onclick="return false;"' : ''} onchange="onSharedUnitsChanged()">
            <span>${escapeHtml(u.name)} (${escapeHtml(u.code)})</span>
            ${isPrimary ? '<span class="badge" style="background:#ccfbf1; color:#0f766e; font-size:10px;">Utama</span>' : ''}
        </label>`;
    }).join('');
}

function onSharedBuildingToggle() {
    const isShared = document.getElementById('isSharedBuilding')?.checked;
    const panel = document.getElementById('sharedBuildingPanel');
    if (panel) panel.style.display = isShared ? 'block' : 'none';
    if (isShared) {
        renderSharedUnitCheckboxes(getCurrentUnitId());
    }
    document.querySelectorAll('#itemsTbody .item-row').forEach(row => {
        const modeSel = row.querySelector('.rapbs-mode-select');
        if (modeSel) onRapbsModeChange(modeSel);
    });
    onSharedUnitsChanged();
}

function onSharedUnitsChanged() {
    const isShared = document.getElementById('isSharedBuilding')?.checked;
    const selected = getSelectedSharedUnitIds();
    const minWarn = document.getElementById('sharedUnitsMinWarn');
    if (minWarn) minWarn.style.display = (isShared && selected.length < 2) ? 'block' : 'none';
    if (isShared) {
        document.querySelectorAll('#itemsTbody .item-row').forEach(row => renderSharedRapbsForRow(row));
    }
    recalculatePoBudget();
}

function renderSharedRapbsForRow(row) {
    const box = row.querySelector('.shared-rapbs-container');
    if (!box) return;
    const rowIdx = box.dataset.rowIndex || '0';
    const isShared = document.getElementById('isSharedBuilding')?.checked;
    const mode = row.querySelector('.rapbs-mode-select')?.value || 'YA';
    if (!isShared || mode === 'TIDAK') {
        box.style.display = 'none';
        box.innerHTML = '';
        return;
    }
    const selectedUnits = getSelectedSharedUnitIds();
    const info = sameDeputiByUnit[getCurrentUnitId()] || { units: [] };
    const unitMap = {};
    (info.units || []).forEach(u => { unitMap[parseInt(u.id, 10)] = u; });

    const prevVals = {};
    box.querySelectorAll('.shared-rapbs-select').forEach(sel => {
        prevVals[sel.dataset.unitId] = sel.value;
    });

    if (selectedUnits.length < 2) {
        box.innerHTML = `<div style="font-size:11px; color:#b91c1c; background:#fef2f2; border:1px solid #fecaca; border-radius:6px; padding:6px 8px;">Pilih minimal 2 unit pada panel PO Gedung Bersama di atas.</div>`;
        return;
    }

    let html = `<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
        <span style="font-size:10.5px; font-weight:700; color:#0f766e;">Pos RAPBS per Unit (Dibagi Rata):</span>
        <button type="button" class="btn btn-outline btn-sm" onclick="autoMatchSharedPos(this)" style="font-size:10px; padding:2px 6px;" title="Cocokkan kode pos unit pertama ke unit lainnya">Auto-Cocok Pos</button>
    </div>`;
    selectedUnits.forEach(uid => {
        const uObj = unitMap[uid] || { code: 'UNIT ' + uid };
        const opts = getRapbsOptionsHtml(uid);
        html += `<div style="margin-bottom:5px; padding:4px 6px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:6px;">
            <div style="display:flex; justify-content:space-between; font-size:10.5px; font-weight:700; color:#334155; margin-bottom:2px;">
                <span>${escapeHtml(uObj.code || uObj.name)}</span>
                <span class="shared-share-label" data-unit-id="${uid}" style="color:#0f766e;">Porsi: Rp 0</span>
            </div>
            <select name="shared_rapbs_item_id[${rowIdx}][${uid}]" data-unit-id="${uid}" class="form-control shared-rapbs-select" onchange="recalculatePoBudget()" required style="font-size:11px; padding:4px;">
                ${opts}
            </select>
        </div>`;
    });
    box.innerHTML = html;
    box.querySelectorAll('.shared-rapbs-select').forEach(sel => {
        if (prevVals[sel.dataset.unitId]) sel.value = prevVals[sel.dataset.unitId];
    });
}

function autoMatchSharedPos(btn) {
    const box = btn.closest('.shared-rapbs-container');
    if (!box) return;
    const selects = Array.from(box.querySelectorAll('.shared-rapbs-select'));
    if (selects.length < 2) return;
    const firstOpt = selects[0].options[selects[0].selectedIndex];
    const targetPos = firstOpt?.dataset?.pos || '';
    if (!targetPos) {
        alert('Pilih Pos RAPBS pada unit pertama terlebih dahulu.');
        return;
    }
    for (let i = 1; i < selects.length; i++) {
        const match = Array.from(selects[i].options).find(o => o.dataset && o.dataset.pos === targetPos);
        if (match) selects[i].value = match.value;
    }
    recalculatePoBudget();
}

function recalculatePoBudget() {
    let grandTotal = 0;
    let hasNonRapbs = false;
    const requestedPerRapbs = {};
    const isShared = document.getElementById('isSharedBuilding')?.checked;
    const selectedSharedUnits = isShared ? getSelectedSharedUnitIds() : [];

    document.querySelectorAll('#itemsTbody .item-row').forEach(row => {
        const qty = parseInt(row.querySelector('.qty-order-input')?.value || 0, 10) || 0;
        const price = parseFloat(row.querySelector('.est-price-input')?.value || 0) || 0;
        const sub = qty * price;
        grandTotal += sub;

        const subLbl = row.querySelector('.row-subtotal-label');
        if (subLbl) subLbl.textContent = 'Subtotal: ' + formatRupiahJs(sub);

        const mode = row.querySelector('.rapbs-mode-select')?.value || 'YA';
        if (mode === 'TIDAK') {
            hasNonRapbs = true;
        } else if (isShared) {
            const shares = calculateEqualSharesJs(sub, selectedSharedUnits);
            row.querySelectorAll('.shared-share-label').forEach(lbl => {
                const uid = parseInt(lbl.dataset.unitId, 10);
                lbl.textContent = 'Porsi: ' + formatRupiahJs(shares[uid] || 0);
            });
            row.querySelectorAll('.shared-rapbs-select').forEach(rSel => {
                const uid = parseInt(rSel.dataset.unitId, 10);
                const opt = rSel.selectedIndex >= 0 ? rSel.options[rSel.selectedIndex] : null;
                if (rSel.value && opt) {
                    const rid = rSel.value;
                    const rem = parseFloat(opt.dataset.remaining || 0) || 0;
                    const pos = opt.dataset.pos || '';
                    const ket = opt.dataset.ket || '';
                    const uLabel = rSel.closest('div')?.querySelector('span')?.textContent || ('Unit ' + uid);
                    if (!requestedPerRapbs[rid]) {
                        requestedPerRapbs[rid] = { pos: uLabel + ' - ' + pos, ket, rem, total: 0 };
                    }
                    requestedPerRapbs[rid].total += (shares[uid] || 0);
                }
            });
        } else {
            const rSel = row.querySelector('.rapbs-item-select');
            const opt = rSel && rSel.selectedIndex >= 0 ? rSel.options[rSel.selectedIndex] : null;
            if (rSel && rSel.value && opt) {
                const rid = rSel.value;
                const rem = parseFloat(opt.dataset.remaining || 0) || 0;
                const pos = opt.dataset.pos || '';
                const ket = opt.dataset.ket || '';
                if (!requestedPerRapbs[rid]) {
                    requestedPerRapbs[rid] = { pos, ket, rem, total: 0 };
                }
                requestedPerRapbs[rid].total += sub;
            }
        }
    });

    const grandEl = document.getElementById('poGrandTotalText');
    if (grandEl) grandEl.textContent = formatRupiahJs(grandTotal);

    const nonRapbsNotice = document.getElementById('poNonRapbsNotice');
    if (nonRapbsNotice) nonRapbsNotice.style.display = hasNonRapbs ? 'inline-block' : 'none';

    const overWarnings = [];
    if (isShared && selectedSharedUnits.length < 2) {
        overWarnings.push('PO Gedung Bersama wajib memilih minimal 2 unit sekolah.');
    }
    Object.values(requestedPerRapbs).forEach(entry => {
        if (entry.total > entry.rem + 0.01) {
            overWarnings.push(`Pos ${entry.pos} (${entry.ket}): pengajuan ${formatRupiahJs(entry.total)} melebihi sisa RAPBS ${formatRupiahJs(entry.rem)}.`);
        }
    });

    const alertEl = document.getElementById('poOverBudgetAlert');
    const submitBtn = document.getElementById('poSubmitBtn');
    if (overWarnings.length > 0) {
        if (alertEl) {
            alertEl.style.display = 'block';
            alertEl.innerHTML = `<i class="fa-solid fa-triangle-exclamation me-1"></i> OVER BUDGET / BLOKIR — Tidak Dapat Diajukan:<ul style="margin:6px 0 0 18px;padding:0;">${overWarnings.map(w => `<li>${escapeHtml(w)}</li>`).join('')}</ul>`;
        }
        if (submitBtn) submitBtn.disabled = true;
    } else {
        if (alertEl) {
            alertEl.style.display = 'none';
            alertEl.innerHTML = '';
        }
        if (submitBtn) submitBtn.disabled = false;
    }
}

function getCostBurdenOptionsHtml(unitId) {
    const subUnits = subUnitsByUnit[unitId] || [];
    let html = '';
    subUnits.forEach(s => {
        html += `<option value="${escapeHtml(s)}">${escapeHtml(s)}</option>`;
    });
    html += `<option value="__CUSTOM__">+ Sub Unit Lainnya (Ketik)...</option>`;
    return html;
}

function updateDeliveryLocations(unitId) {
    const locSelect = document.getElementById('deliveryLocationSelect');
    if (!locSelect) return;
    const locs = locationsByUnit[unitId] || [];
    let html = '';
    locs.forEach(l => {
        html += `<option value="${escapeHtml(l)}">${escapeHtml(l)}</option>`;
    });
    html += `<option value="__CUSTOM__">+ Ketik Lokasi Lainnya...</option>`;
    locSelect.innerHTML = html;

    const customInp = document.getElementById('customDeliveryLocationInput');
    if (customInp) {
        customInp.style.display = 'none';
        customInp.value = '';
    }
}

function updateAllRowsForUnit(unitId) {
    const assetOptions = getAssetOptionsHtml(unitId);
    const costBurdenOptions = getCostBurdenOptionsHtml(unitId);
    const rapbsOptions = getRapbsOptionsHtml(unitId);

    document.querySelectorAll('#itemsTbody .item-row').forEach(row => {
        const assetSelect = row.querySelector('.asset-select');
        if (assetSelect) {
            assetSelect.innerHTML = assetOptions;
        }

        const rapbsSelect = row.querySelector('.rapbs-item-select');
        if (rapbsSelect) {
            rapbsSelect.innerHTML = rapbsOptions;
        }

        const costSelect = row.querySelector('.cost-burden-select');
        if (costSelect) {
            costSelect.innerHTML = costBurdenOptions;
        }

        const customCost = row.querySelector('.custom-cost-burden-input');
        if (customCost) {
            customCost.style.display = 'none';
            customCost.value = '';
        }
    });
    recalculatePoBudget();
}

function onUnitChanged(unitId) {
    const uid = parseInt(unitId);
    updateDeliveryLocations(uid);
    updateAllRowsForUnit(uid);
    if (document.getElementById('isSharedBuilding')?.checked) {
        renderSharedUnitCheckboxes(uid);
        onSharedUnitsChanged();
    }

    // Update PO reference code if prefix is REQ/
    const poNumInput = document.getElementById('poNumberInput');
    const unitSelect = document.getElementById('poUnitSelect');
    const selectedOpt = unitSelect?.options[unitSelect.selectedIndex];
    const unitCode = selectedOpt?.dataset.code || 'AIS';
    if (poNumInput && poNumInput.value.startsWith('REQ/')) {
        const parts = poNumInput.value.split('/');
        if (parts.length >= 3) {
            parts[1] = unitCode;
            poNumInput.value = parts.join('/');
        }
    }
}

function onAssetChosen(selectEl) {
    const row = selectEl.closest('.item-row');
    if (!row) return;

    const opt = selectEl.options[selectEl.selectedIndex];
    const descInput = row.querySelector('.item-desc-input');
    const stockInput = row.querySelector('.stock-pos-input');
    const stockLabel = row.querySelector('.stock-info-label');
    const catSelect = row.querySelector('select[name^="item_category_id"]');
    const consCheckbox = row.querySelector('input[type="checkbox"][name^="is_consumable"]');

    if (opt.value === '__NEW__') {
        if (stockInput) stockInput.value = 0;
        if (stockLabel) stockLabel.innerHTML = '<span class="badge" style="background: #f1f5f9; color: #475569; font-size: 10px; border: 1px solid #cbd5e1;">Item Baru (Stok 0)</span>';
        if (descInput) {
            descInput.value = '';
            descInput.focus();
        }
        if (consCheckbox) consCheckbox.checked = false;
    } else if (opt.dataset && opt.dataset.name) {
        if (descInput) descInput.value = opt.dataset.name;
        const stock = parseInt(opt.dataset.stock) || 0;
        if (stockInput) stockInput.value = stock;
        if (stockLabel) {
            stockLabel.innerHTML = `<span class="badge" style="background: #ecfdf5; color: #047857; font-size: 10px; border: 1px solid #a7f3d0;"><i class="fa-solid fa-boxes-stacked"></i> Stok: ${stock} unit</span>`;
        }
        if (catSelect && opt.dataset.cat) {
            catSelect.value = opt.dataset.cat;
        }
        if (consCheckbox) {
            consCheckbox.checked = (opt.dataset.consumable === '1');
        }
    } else {
        if (stockLabel) stockLabel.innerHTML = '';
    }
}

function onDeliveryLocationChange(selectEl) {
    const customInp = document.getElementById('customDeliveryLocationInput');
    if (!customInp) return;
    if (selectEl.value === '__CUSTOM__') {
        customInp.style.display = 'block';
        customInp.required = true;
        customInp.focus();
    } else {
        customInp.style.display = 'none';
        customInp.required = false;
        customInp.value = '';
    }
}

function onCostBurdenChange(selectEl) {
    const row = selectEl.closest('.item-row');
    if (!row) return;
    const customInp = row.querySelector('.custom-cost-burden-input');
    if (!customInp) return;
    if (selectEl.value === '__CUSTOM__') {
        customInp.style.display = 'block';
        customInp.required = true;
        customInp.focus();
    } else {
        customInp.style.display = 'none';
        customInp.required = false;
        customInp.value = '';
    }
}

function addItemRow() {
    const tbody = document.getElementById('itemsTbody');
    const tr = document.createElement('tr');
    tr.className = 'item-row';
    tr.dataset.rowIndex = rowIndex;
    tr.style.borderBottom = '1px solid #e2e8f0';

    const unitId = getCurrentUnitId();
    const assetOptions = getAssetOptionsHtml(unitId);
    const costBurdenOptions = getCostBurdenOptionsHtml(unitId);
    const rapbsOptions = getRapbsOptionsHtml(unitId);

    tr.innerHTML = `
        <td class="row-number" style="text-align: center; font-weight: 700; color: #64748b; padding: 10px 4px;">${tbody.children.length + 1}</td>
        <td style="padding: 10px 6px;">
            <div style="margin-bottom: 5px;">
                <select class="form-control asset-select" onchange="onAssetChosen(this)" style="font-size: 11px; padding: 4px 6px; background: #f0fdfa; border: 1px solid #99f6e4; color: #0f766e; font-weight: 600; border-radius: 6px;">
                    ${assetOptions}
                </select>
            </div>
            <input type="text" name="description[${rowIndex}]" class="form-control item-desc-input" placeholder="Nama item / merk *" required style="font-size: 13px;">
        </td>
        <td style="padding: 10px 6px;">
            <input type="text" name="specs[${rowIndex}]" class="form-control" placeholder="Size / Spek *" required style="font-size: 13px;">
        </td>
        <td style="padding: 10px 6px;">
            <select name="rapbs[${rowIndex}]" class="form-control rapbs-mode-select" onchange="onRapbsModeChange(this)" required style="font-size: 12px; padding: 6px 4px;">
                <option value="YA" selected>YA</option>
                <option value="TIDAK">TIDAK</option>
            </select>
        </td>
        <td style="padding: 10px 6px;">
            <select name="rapbs_item_id[${rowIndex}]" class="form-control rapbs-item-select" onchange="recalculatePoBudget()" required style="font-size: 11.5px; padding: 6px 4px;">
                ${rapbsOptions}
            </select>
            <div class="shared-rapbs-container" data-row-index="${rowIndex}" style="display: none;"></div>
            <div class="non-rapbs-badge" style="display: none; font-size: 11px; color: #92400e; background: #fef3c7; border: 1px solid #fde68a; border-radius: 6px; padding: 5px 8px; font-weight: 600;">
                <i class="fa-solid fa-circle-info me-1"></i> Non-RAPBS: Diajukan ke Deputi &amp; Dir. Pendidikan
            </div>
        </td>
        <td style="padding: 10px 6px;">
            <input type="text" name="unit_of_measure[${rowIndex}]" class="form-control" value="unit" placeholder="unit/pcs *" required style="font-size: 12px;">
        </td>
        <td style="padding: 10px 6px;">
            <input type="number" name="stock_position[${rowIndex}]" class="form-control stock-pos-input" value="0" min="0" required style="font-size: 12px; text-align: center; font-weight: 700;">
            <div class="stock-info-label" style="font-size: 10px; color: #0d9488; text-align: center; margin-top: 3px; font-weight: 600;"></div>
        </td>
        <td style="padding: 10px 6px;">
            <input type="number" name="quantity_ordered[${rowIndex}]" class="form-control qty-order-input" value="1" min="1" oninput="recalculatePoBudget()" required style="font-size: 13px; font-weight: 700; text-align: center;">
        </td>
        <td style="padding: 10px 6px;">
            <input type="number" name="estimated_unit_price[${rowIndex}]" class="form-control est-price-input" min="1" step="1" placeholder="Rp..." oninput="recalculatePoBudget()" required style="font-size: 12.5px; font-weight: 700;">
            <div class="row-subtotal-label" style="font-size: 10.5px; color: #0f766e; margin-top: 3px; font-weight: 700;">Subtotal: Rp 0</div>
        </td>
        <td style="padding: 10px 6px;">
            <input type="date" name="procurement_time[${rowIndex}]" class="form-control" value="<?= date('Y-m-d', strtotime('+14 days')) ?>" required style="font-size: 12px;">
        </td>
        <td style="padding: 10px 6px;">
            <select name="cost_burden_unit[${rowIndex}]" class="form-control cost-burden-select" onchange="onCostBurdenChange(this)" required style="font-size: 12px; padding: 6px 4px;">
                ${costBurdenOptions}
            </select>
            <input type="text" name="custom_cost_burden[${rowIndex}]" class="form-control custom-cost-burden-input" placeholder="Ketik sub unit..." style="display: none; font-size: 12px; margin-top: 4px;">
        </td>
        <td style="padding: 10px 6px;">
            <select name="item_category_id[${rowIndex}]" class="form-control" required style="font-size: 12px; margin-bottom: 4px;">
                ${categoryOptionsHtml}
            </select>
            <label style="font-size: 11px; display: flex; align-items: center; gap: 4px; color: #475569; cursor: pointer;">
                <input type="checkbox" name="is_consumable[${rowIndex}]" value="1">
                ATK / Pecah Belah
            </label>
        </td>
        <td style="padding: 10px 6px;">
            <input type="file" name="item_photo[${rowIndex}]" class="form-control item-photo-file-input" accept="image/*" required onchange="onManualPhotoSelected(this)" style="font-size: 11px; padding: 4px 6px; margin-bottom: 4px;">
            <input type="hidden" name="gallery_photo_path[${rowIndex}]" class="gallery-photo-path-input" value="">
            <button type="button" class="btn btn-sm btn-outline" onclick="openPoGalleryModal(this)" style="font-size: 11px; padding: 3px 8px; width: 100%; border-color: #0f766e; color: #0f766e; font-weight: 600;">
                <i class="fa-solid fa-images me-1"></i> Pilih dari Galeri Unit
            </button>
            <div class="gallery-preview-box" style="display: none; margin-top: 6px; padding: 4px; background: #f0fdfa; border: 1px solid #99f6e4; border-radius: 6px; align-items: center; gap: 6px;">
                <img src="" class="gallery-preview-img" alt="Galeri" style="width: 34px; height: 34px; object-fit: cover; border-radius: 4px;">
                <div style="flex: 1; min-width: 0;">
                    <div class="gallery-preview-label" style="font-size: 10px; font-weight: 700; color: #0f766e; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"></div>
                    <button type="button" onclick="clearGalleryPhoto(this)" style="background: none; border: none; padding: 0; font-size: 10px; color: #dc2626; cursor: pointer; font-weight: 600;">Hapus pilihan</button>
                </div>
            </div>
        </td>
        <td style="text-align: center; padding: 10px 4px;">
            <button type="button" class="btn btn-sm btn-outline text-danger" onclick="removeRow(this)" title="Hapus baris">
                <i class="fa-solid fa-trash-can"></i>
            </button>
        </td>
    `;

    tbody.appendChild(tr);
    if (document.getElementById('isSharedBuilding')?.checked) {
        const modeSel = tr.querySelector('.rapbs-mode-select');
        if (modeSel) onRapbsModeChange(modeSel);
    }
    rowIndex++;
    renumberRows();
}

function removeRow(btn) {
    const tbody = document.getElementById('itemsTbody');
    if (tbody.children.length <= 1) {
        alert('Minimal harus ada 1 item barang yang diminta.');
        return;
    }
    const tr = btn.closest('tr');
    tr.remove();
    renumberRows();
    recalculatePoBudget();
}

function renumberRows() {
    const rows = document.querySelectorAll('#itemsTbody .item-row');
    rows.forEach((r, idx) => {
        r.querySelector('.row-number').innerText = idx + 1;
    });
}

function downloadPoExcelTemplate() {
    const uid = getCurrentUnitId();
    window.location.href = `<?= $baseUrl ?>/sarpras/po/template-excel?unit_id=${uid}`;
}

function closePoExcelVerifyModal() {
    document.getElementById('poExcelVerifyModal').style.display = 'none';
}

async function uploadAndVerifyPoExcel() {
    const fileInp = document.getElementById('poExcelFileInput');
    if (!fileInp || !fileInp.files || !fileInp.files[0]) {
        alert('Pilih file Excel (.xlsx / .xls) terlebih dahulu.');
        return;
    }
    const csrfToken = document.querySelector('#poForm input[name="csrf_token"]')?.value
        || document.querySelector('meta[name="csrf-token"]')?.content
        || '';
    const fd = new FormData();
    fd.append('excel_file', fileInp.files[0]);
    fd.append('unit_id', getCurrentUnitId());
    fd.append('csrf_token', csrfToken);

    try {
        const res = await fetch('<?= $baseUrl ?>/sarpras/po/parse-excel', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            body: fd
        });
        const rawText = await res.text();
        let data = null;
        try {
            data = JSON.parse(rawText);
        } catch (parseErr) {
            alert('Respon server tidak valid (' + res.status + '): ' + rawText.slice(0, 200));
            return;
        }
        if (!data.success) {
            alert(data.message || 'Gagal memverifikasi file Excel.');
            return;
        }
        verifiedExcelPayload = data;
        renderExcelVerifyModal(data);
        document.getElementById('poExcelVerifyModal').style.display = 'flex';
    } catch (e) {
        alert('Terjadi kesalahan saat mengunggah/memverifikasi file Excel.');
    }
}

function renderExcelVerifyModal(data) {
    const h = data.header || {};
    const s = data.summary || {};
    const items = data.items || [];
    let warnHtml = '';
    if (s.over_budget_warnings && s.over_budget_warnings.length > 0) {
        warnHtml = `<div style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:10px 14px;border-radius:8px;margin-bottom:14px;font-size:12.5px;font-weight:700;">
            <i class="fa-solid fa-triangle-exclamation me-1"></i> Peringatan Over-Budget:<ul style="margin:4px 0 0 18px;padding:0;">${s.over_budget_warnings.map(w => `<li>${escapeHtml(w)}</li>`).join('')}</ul>
        </div>`;
    }

    const rowsHtml = items.map((it, idx) => {
        const hasIssue = it.issues && it.issues.length > 0;
        const badge = hasIssue
            ? `<span class="badge badge-warning" style="font-size:11px;">Perlu Dicek: ${escapeHtml(it.issues.join(', '))}</span>`
            : `<span class="badge badge-success" style="font-size:11px;">Valid</span>`;
        return `<tr style="border-bottom:1px solid #f1f5f9;">
            <td style="padding:8px;text-align:center;font-weight:700;">${idx + 1}</td>
            <td style="padding:8px;"><strong>${escapeHtml(it.description)}</strong><br><small style="color:#64748b;">${escapeHtml(it.specs)}</small></td>
            <td style="padding:8px;">${escapeHtml(it.rapbs)} — ${escapeHtml(it.rapbs_label)}</td>
            <td style="padding:8px;text-align:center;">${it.quantity_ordered} ${escapeHtml(it.unit_of_measure)}</td>
            <td style="padding:8px;text-align:right;font-weight:700;">${formatRupiahJs(it.subtotal)}</td>
            <td style="padding:8px;">${escapeHtml(it.procurement_time)}</td>
            <td style="padding:8px;">${badge}</td>
        </tr>`;
    }).join('');

    document.getElementById('poExcelVerifyBody').innerHTML = `
        ${warnHtml}
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px;margin-bottom:14px;font-size:12.5px;">
            <div><strong>Kategori:</strong> ${escapeHtml(h.po_category)}</div>
            <div><strong>Tgl Pengajuan:</strong> ${escapeHtml(h.request_date)}</div>
            <div><strong>Tgl Delivery:</strong> ${escapeHtml(h.delivery_date)}</div>
            <div><strong>Lokasi Delivery:</strong> ${escapeHtml(h.delivery_location)}</div>
            <div><strong>Total Item:</strong> ${s.total_items} (${s.valid_count} valid, ${s.warning_count} perlu dicek)</div>
            <div><strong>Total Estimasi:</strong> <span style="color:#0f766e;font-weight:800;">${formatRupiahJs(s.grand_total)}</span></div>
        </div>
        <div class="table-responsive" style="border:1px solid #e2e8f0;border-radius:8px;">
            <table class="table" style="width:100%;margin:0;font-size:12px;">
                <thead>
                    <tr style="background:#0f766e;color:#fff;">
                        <th style="padding:8px;text-align:center;">No</th>
                        <th style="padding:8px;">Deskripsi &amp; Spesifikasi</th>
                        <th style="padding:8px;">Pos RAPBS</th>
                        <th style="padding:8px;text-align:center;">Order</th>
                        <th style="padding:8px;text-align:right;">Subtotal</th>
                        <th style="padding:8px;">Waktu Pengadaan</th>
                        <th style="padding:8px;">Status Verifikasi</th>
                    </tr>
                </thead>
                <tbody>${rowsHtml}</tbody>
            </table>
        </div>
    `;
}

function applyVerifiedExcelToForm() {
    if (!verifiedExcelPayload) return;
    const h = verifiedExcelPayload.header || {};
    const items = verifiedExcelPayload.items || [];

    const setVal = (sel, val) => { const el = document.querySelector(sel); if (el && val !== undefined && val !== null) el.value = val; };
    setVal('select[name="po_category"]', h.po_category || 'Perawatan');
    setVal('input[name="request_date"]', h.request_date || '');
    setVal('input[name="delivery_date"]', h.delivery_date || '');
    setVal('input[name="reason"]', h.reason || '');
    setVal('textarea[name="special_notes"]', h.special_notes || '');
    const chkCon = document.getElementById('needsContractor');
    if (chkCon) chkCon.checked = (parseInt(h.needs_contractor || 0, 10) === 1);

    const locSelect = document.getElementById('deliveryLocationSelect');
    const customLoc = document.getElementById('customDeliveryLocationInput');
    if (locSelect && h.delivery_location) {
        const matchedOpt = Array.from(locSelect.options).find(o => o.value.toLowerCase() === h.delivery_location.toLowerCase());
        if (matchedOpt) {
            locSelect.value = matchedOpt.value;
            onDeliveryLocationChange(locSelect);
        } else {
            locSelect.value = '__CUSTOM__';
            onDeliveryLocationChange(locSelect);
            if (customLoc) customLoc.value = h.delivery_location;
        }
    }

    const tbody = document.getElementById('itemsTbody');
    while (tbody.children.length > 1) {
        tbody.lastElementChild.remove();
    }
    for (let i = 1; i < items.length; i++) {
        addItemRow();
    }

    const rows = document.querySelectorAll('#itemsTbody .item-row');
    items.forEach((it, idx) => {
        const row = rows[idx];
        if (!row) return;
        const setRowVal = (sel, val) => { const el = row.querySelector(sel); if (el) el.value = val; };
        setRowVal('.item-desc-input', it.description || '');
        setRowVal('input[name^="specs"]', it.specs || '');
        setRowVal('.rapbs-mode-select', it.rapbs || 'YA');
        onRapbsModeChange(row.querySelector('.rapbs-mode-select'));
        if (it.rapbs === 'YA' && it.rapbs_item_id) {
            setRowVal('.rapbs-item-select', String(it.rapbs_item_id));
        }
        setRowVal('input[name^="unit_of_measure"]', it.unit_of_measure || 'unit');
        setRowVal('.stock-pos-input', it.stock_position ?? 0);
        setRowVal('.qty-order-input', it.quantity_ordered ?? 1);
        setRowVal('.est-price-input', it.estimated_unit_price ?? '');
        setRowVal('input[name^="procurement_time"]', it.procurement_time || '');

        const cbSel = row.querySelector('.cost-burden-select');
        const cbCustom = row.querySelector('.custom-cost-burden-input');
        if (cbSel && it.cost_burden_unit) {
            const mCb = Array.from(cbSel.options).find(o => o.value.toLowerCase() === it.cost_burden_unit.toLowerCase());
            if (mCb) {
                cbSel.value = mCb.value;
                onCostBurdenChange(cbSel);
            } else {
                cbSel.value = '__CUSTOM__';
                onCostBurdenChange(cbSel);
                if (cbCustom) cbCustom.value = it.cost_burden_unit;
            }
        }
        if (it.category_id) {
            setRowVal('select[name^="item_category_id"]', String(it.category_id));
        }
        const chkCons = row.querySelector('input[type="checkbox"][name^="is_consumable"]');
        if (chkCons) chkCons.checked = (parseInt(it.is_consumable || 0, 10) === 1);
    });

    recalculatePoBudget();
    closePoExcelVerifyModal();
}

function openPoGalleryModal(btn) {
    activeGalleryRow = btn.closest('.item-row');
    document.getElementById('poGallerySearchInput').value = '';
    renderPoGalleryGrid();
    document.getElementById('poGalleryModal').style.display = 'flex';
}

function closePoGalleryModal() {
    document.getElementById('poGalleryModal').style.display = 'none';
    activeGalleryRow = null;
}

function renderPoGalleryGrid() {
    const uid = getCurrentUnitId();
    const list = galleryByUnit[uid] || [];
    const q = (document.getElementById('poGallerySearchInput')?.value || '').trim().toLowerCase();
    const filtered = q ? list.filter(g => (g.label || '').toLowerCase().includes(q)) : list;
    const container = document.getElementById('poGalleryGridContainer');

    if (filtered.length === 0) {
        container.innerHTML = `<div style="text-align:center;padding:32px;color:#64748b;">Belum ada foto tersimpan di Galeri Unit ini${q ? ' untuk kata kunci tersebut' : ''}. Upload foto saat membuat PO agar otomatis tersimpan ke galeri.</div>`;
        return;
    }

    container.innerHTML = `<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:14px;">
        ${filtered.map(g => {
            const imgUrl = `<?= $baseUrl ?>/sarpras/file/view?file=${encodeURIComponent(g.file_path)}`;
            return `<div onclick="selectGalleryPhoto('${escapeHtml(g.file_path)}', '${escapeHtml(g.label)}')" style="border:1px solid #cbd5e1;border-radius:10px;overflow:hidden;cursor:pointer;background:#fff;transition:transform 0.15s;" onmouseover="this.style.borderColor='#0f766e'" onmouseout="this.style.borderColor='#cbd5e1'">
                <img src="${imgUrl}" alt="${escapeHtml(g.label)}" style="width:100%;height:120px;object-fit:cover;background:#f8fafc;">
                <div style="padding:8px;font-size:12px;font-weight:700;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escapeHtml(g.label)}</div>
            </div>`;
        }).join('')}
    </div>`;
}

function selectGalleryPhoto(filePath, label) {
    if (!activeGalleryRow) return;
    const hiddenInp = activeGalleryRow.querySelector('.gallery-photo-path-input');
    const fileInp = activeGalleryRow.querySelector('.item-photo-file-input');
    const prevBox = activeGalleryRow.querySelector('.gallery-preview-box');
    const prevImg = activeGalleryRow.querySelector('.gallery-preview-img');
    const prevLbl = activeGalleryRow.querySelector('.gallery-preview-label');

    if (hiddenInp) hiddenInp.value = filePath;
    if (fileInp) { fileInp.value = ''; fileInp.required = false; }
    if (prevImg) prevImg.src = `<?= $baseUrl ?>/sarpras/file/view?file=${encodeURIComponent(filePath)}`;
    if (prevLbl) prevLbl.textContent = label || 'Foto Galeri Unit';
    if (prevBox) prevBox.style.display = 'flex';
    closePoGalleryModal();
}

function clearGalleryPhoto(btn) {
    const row = btn.closest('.item-row');
    if (!row) return;
    const hiddenInp = row.querySelector('.gallery-photo-path-input');
    const fileInp = row.querySelector('.item-photo-file-input');
    const prevBox = row.querySelector('.gallery-preview-box');
    if (hiddenInp) hiddenInp.value = '';
    if (fileInp) fileInp.required = true;
    if (prevBox) prevBox.style.display = 'none';
}

function onManualPhotoSelected(fileInp) {
    const row = fileInp.closest('.item-row');
    if (!row) return;
    if (fileInp.files && fileInp.files.length > 0) {
        const hiddenInp = row.querySelector('.gallery-photo-path-input');
        const prevBox = row.querySelector('.gallery-preview-box');
        if (hiddenInp) hiddenInp.value = '';
        if (prevBox) prevBox.style.display = 'none';
        fileInp.required = true;
    }
}

// Inisialisasi dropdown lokasi, beban, dan aset saat pertama kali form dimuat
document.addEventListener('DOMContentLoaded', function() {
    const uid = getCurrentUnitId();
    updateDeliveryLocations(uid);
    updateAllRowsForUnit(uid);
});
</script>
