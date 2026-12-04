<?php
// views/sarpras/po_detail.php
use Core\SecurityHelper;
use App\Controllers\SarprasController;

$role = $access['activeRole'];
$status = $po['status'];
$needsContractor = (int)$po['needs_contractor'];
$hasNonRapbs = (int)($po['has_non_rapbs'] ?? 0);
$poCategory = $po['po_category'] ?? 'Perawatan';
if ($poCategory === 'Peremajaan') {
    $poCategory = 'Pengadaan Baru';
}
$revisions = $revisions ?? [];
$deputiCcList = $deputiCcList ?? [];
$categories = $categories ?? [];
$canRevise = in_array($role, ['direktur_pengadaan', 'operator_yayasan'], true) && !in_array($status, ['Selesai', 'Ditolak'], true);
?>

<div class="page-header" style="margin-bottom: 24px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
        <div>
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <h1 class="page-title" style="margin: 0; font-size: 24px; font-weight: 800; color: #1e293b;">
                    <i class="fa-solid fa-file-invoice" style="color: #0f766e; margin-right: 8px;"></i>
                    PO: <?= SecurityHelper::escape($po['po_number']) ?>
                </h1>
                <span class="badge" style="background: <?= ($poCategory === 'Pengadaan Baru') ? '#ede9fe' : '#e0f2fe' ?>; color: <?= ($poCategory === 'Pengadaan Baru') ? '#5b21b6' : '#0369a1' ?>; border: 1px solid <?= ($poCategory === 'Pengadaan Baru') ? '#ddd6fe' : '#bae6fd' ?>; font-size: 13px; font-weight: 700; padding: 4px 10px;">
                    <i class="fa-solid fa-tag me-1"></i> <?= SecurityHelper::escape($poCategory) ?>
                </span>
                <?php if ($hasNonRapbs): ?>
                    <span class="badge" style="background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; font-size: 12px; font-weight: 700; padding: 4px 10px;">
                        <i class="fa-solid fa-route me-1"></i> Non-RAPBS (Deputi &rarr; Dir. Pendidikan)
                    </span>
                <?php endif; ?>
                <?php if (!empty($po['kepsek_email_sent_at'])): ?>
                    <span class="badge" style="background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; font-size: 12px; font-weight: 700; padding: 4px 10px;" title="Terkirim ke <?= SecurityHelper::escape($po['kepsek_email_sent_to'] ?? '') ?> pada <?= date('d/m/Y H:i', strtotime($po['kepsek_email_sent_at'])) ?> WIB">
                        <i class="fa-solid fa-envelope-circle-check me-1"></i> Email Terkirim ke Dir. Pengadaan
                    </span>
                <?php endif; ?>
                <?php if (!empty($po['rapbs_deducted_at'])): ?>
                    <span class="badge" style="background: #dcfce7; color: #166534; border: 1px solid #86efac; font-size: 12px; font-weight: 700; padding: 4px 10px;">
                        <i class="fa-solid fa-wallet me-1"></i> RAPBS Terpotong Otomatis
                    </span>
                <?php endif; ?>
                <?php if (!empty($revisions)): ?>
                    <span class="badge" style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a; font-size: 12px; font-weight: 700; padding: 4px 10px;">
                        <i class="fa-solid fa-pen-to-square me-1"></i> Dikoreksi Pengadaan (<?= count($revisions) ?>x)
                    </span>
                <?php endif; ?>
                <?php if ($status === 'Menunggu_Kepsek'): ?>
                    <span class="badge badge-warning" style="font-size: 13px; font-weight: 700; padding: 4px 10px;">
                        <i class="fa-solid fa-hourglass-start me-1"></i> Menunggu Kepala Sekolah
                    </span>
                <?php elseif ($status === 'Menunggu_Deputi_Pendidikan'): ?>
                    <span class="badge" style="background: #ffedd5; color: #9a3412; border: 1px solid #fed7aa; font-size: 13px; font-weight: 700; padding: 4px 10px;">
                        <i class="fa-solid fa-user-check me-1"></i> Menunggu Deputi Pendidikan (Non-RAPBS)
                    </span>
                <?php elseif ($status === 'Menunggu_Direktur_Pendidikan'): ?>
                    <span class="badge" style="background: #fce7f3; color: #9d174d; border: 1px solid #fbcfe8; font-size: 13px; font-weight: 700; padding: 4px 10px;">
                        <i class="fa-solid fa-user-tie me-1"></i> Menunggu Direktur Pendidikan (Non-RAPBS)
                    </span>
                <?php elseif ($status === 'Menunggu_Direktur_Pengadaan'): ?>
                    <span class="badge" style="background: #e0e7ff; color: #3730a3; border: 1px solid #c7d2fe; font-size: 13px; font-weight: 700; padding: 4px 10px;">
                        <i class="fa-solid fa-user-clock me-1"></i> Menunggu Direktur Pengadaan
                    </span>
                <?php elseif ($status === 'Menunggu_Direktur_Sarpras'): ?>
                    <span class="badge" style="background: #fef08a; color: #854d0e; border: 1px solid #fde047; font-size: 13px; font-weight: 700; padding: 4px 10px;">
                        <i class="fa-solid fa-helmet-safety me-1"></i> Menunggu Direktur Sarpras (Kontraktor)
                    </span>
                <?php elseif ($status === 'Disetujui'): ?>
                    <span class="badge badge-success" style="font-size: 13px; font-weight: 700; padding: 4px 10px;">
                        <i class="fa-solid fa-circle-check me-1"></i> Disetujui (Siap Realisasi)
                    </span>
                <?php elseif ($status === 'Selesai'): ?>
                    <span class="badge" style="background: #dcfce7; color: #15803d; border: 1px solid #86efac; font-size: 13px; font-weight: 700; padding: 4px 10px;">
                        <i class="fa-solid fa-boxes-packing me-1"></i> Selesai & Auto-Stocked
                    </span>
                <?php elseif ($status === 'Ditolak'): ?>
                    <span class="badge badge-danger" style="font-size: 13px; font-weight: 700; padding: 4px 10px;">
                        <i class="fa-solid fa-ban me-1"></i> Ditolak
                    </span>
                <?php endif; ?>
            </div>
            <div class="page-subtitle" style="color: #64748b; font-size: 13px; margin-top: 4px;">
                Unit: <strong><?= SecurityHelper::escape($po['unit_name']) ?></strong>
                <?php if (!empty($po['is_shared_building']) && !empty($sharedUnits)): ?>
                    <span class="badge" style="background: #f0fdfa; color: #0f766e; border: 1px solid #99f6e4; font-size: 11px; margin-left: 6px;">
                        <i class="fa-solid fa-building-user"></i> PO Gedung Bersama (<?= SecurityHelper::escape(implode(', ', array_column($sharedUnits, 'code'))) ?>)
                    </span>
                <?php endif; ?>
                | Tanggal Pengajuan: <strong><?= SecurityHelper::formatTanggalIndo($po['request_date']) ?></strong> | Oleh: <strong><?= SecurityHelper::escape($po['requested_by_name']) ?></strong>
                <?php if (!empty($po['is_shared_building']) && !empty($kepsekCcList)): ?>
                    <br><span style="color: #0369a1;"><i class="fa-solid fa-share-nodes me-1"></i> Tembusan (CC): <strong>Kepala Sekolah (<?= SecurityHelper::escape(implode(', ', array_map(fn($k) => $k['nama'] . ' [' . $k['unit_code'] . ']', $kepsekCcList))) ?>)</strong></span>
                <?php elseif (!empty($deputiCcList)): ?>
                    <br><span style="color: #0f766e;"><i class="fa-solid fa-share-nodes me-1"></i> Tembusan (CC): <strong>Deputi Pendidikan (<?= SecurityHelper::escape(implode(', ', array_column($deputiCcList, 'nama'))) ?>)</strong></span>
                <?php endif; ?>
                <?php if (!empty($po['deputi_email_sent_at'])): ?>
                    <br><span style="color: #15803d; font-size: 12px;"><i class="fa-solid fa-envelope-circle-check me-1"></i> Email PO Gedung Bersama terkirim via SMTP Deputi ke <strong><?= SecurityHelper::escape($po['deputi_email_sent_to'] ?? '-') ?></strong> (<?= date('d/m/Y H:i', strtotime($po['deputi_email_sent_at'])) ?>)</span>
                <?php endif; ?>
            </div>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <?php if ($canRevise): ?>
                <button type="button" class="btn btn-warning" onclick="var el = document.getElementById('poReviseCard'); el.style.display = (el.style.display === 'none' ? 'block' : 'none'); el.scrollIntoView({behavior: 'smooth'});" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 700;">
                    <i class="fa-solid fa-pen-to-square"></i> Koreksi PO
                </button>
            <?php endif; ?>
            <a href="<?= $baseUrl ?>/sarpras/po" class="btn btn-outline" style="display: inline-flex; align-items: center; gap: 6px;">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
            <a href="<?= $baseUrl ?>/sarpras/po/print/<?= $po['id'] ?>" target="_blank" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 6px;">
                <i class="fa-solid fa-print"></i> Cetak Formulir Resmi PO
            </a>
            <?php if ($role === 'operator_yayasan'): ?>
                <form method="POST" action="<?= $baseUrl ?>/sarpras/po/delete" style="display:inline;" onsubmit="return confirm('HAPUS PERMANEN pengajuan PO <?= SecurityHelper::escape($po['po_number']) ?>? Jika sudah terealisasi, anggaran RAPBS &amp; aset test akan di-rollback.')">
                    <?= $csrfField ?>
                    <input type="hidden" name="po_id" value="<?= (int)$po['id'] ?>">
                    <button type="submit" class="btn btn-danger" style="display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-trash"></i> Hapus PO
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- TIMELINE TRACKER TIMESTAMP ALUR -->
<div class="card" style="margin-bottom: 24px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); border: 1px solid #e2e8f0; border-radius: 12px;">
    <div class="card-header" style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 14px 20px;">
        <h3 class="card-title" style="margin: 0; font-size: 15px; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-timeline" style="color: #0f766e;"></i> Timeline & Timestamp Alur Pengadaan
        </h3>
    </div>
    <div class="card-body" style="padding: 24px 20px;">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
            <!-- Step 1: Terbit PO -->
            <div style="padding: 14px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px;">
                <div style="font-size: 11px; text-transform: uppercase; font-weight: 700; color: #166534; display: flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-circle-check"></i> 1. Terbit PO (Sarpras)
                </div>
                <div style="font-size: 13px; font-weight: 700; color: #0f172a; margin-top: 6px;">
                    <?= SecurityHelper::escape($po['requested_by_name']) ?>
                </div>
                <div style="font-size: 11px; color: #64748b; margin-top: 4px;">
                    <i class="fa-solid fa-clock me-1"></i> <?= date('d/m/Y H:i', strtotime($po['requested_at'])) ?> WIB
                </div>
            </div>

            <!-- Step 2: Kepala Sekolah -->
            <?php $isKsApproved = !empty($po['approved_kepsek_at']); ?>
            <div style="padding: 14px; background: <?= $isKsApproved ? '#f0fdf4' : '#f8fafc' ?>; border: 1px solid <?= $isKsApproved ? '#bbf7d0' : '#e2e8f0' ?>; border-radius: 10px;">
                <div style="font-size: 11px; text-transform: uppercase; font-weight: 700; color: <?= $isKsApproved ? '#166534' : '#64748b' ?>; display: flex; align-items: center; gap: 6px;">
                    <i class="fa-solid <?= $isKsApproved ? 'fa-circle-check' : 'fa-hourglass-half' ?>"></i> 2. Kepala Sekolah
                </div>
                <div style="font-size: 13px; font-weight: 700; color: #0f172a; margin-top: 6px;">
                    <?= $isKsApproved ? SecurityHelper::escape($po['approved_kepsek_name']) : 'Menunggu Persetujuan' ?>
                </div>
                <div style="font-size: 11px; color: #64748b; margin-top: 4px;">
                    <?php if ($isKsApproved): ?>
                        <i class="fa-solid fa-clock me-1"></i> <?= date('d/m/Y H:i', strtotime($po['approved_kepsek_at'])) ?> WIB
                    <?php else: ?>
                        Belum disetujui
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($hasNonRapbs): ?>
                <?php $isDepApproved = !empty($po['approved_deputi_at']); ?>
                <div style="padding: 14px; background: <?= $isDepApproved ? '#f0fdf4' : '#fff7ed' ?>; border: 1px solid <?= $isDepApproved ? '#bbf7d0' : '#fed7aa' ?>; border-radius: 10px;">
                    <div style="font-size: 11px; text-transform: uppercase; font-weight: 700; color: <?= $isDepApproved ? '#166534' : '#9a3412' ?>; display: flex; align-items: center; gap: 6px;">
                        <i class="fa-solid <?= $isDepApproved ? 'fa-circle-check' : 'fa-user-check' ?>"></i> Non-RAPBS: Deputi Pendidikan
                    </div>
                    <div style="font-size: 13px; font-weight: 700; color: #0f172a; margin-top: 6px;">
                        <?= $isDepApproved ? SecurityHelper::escape($po['approved_deputi_name']) : 'Menunggu Persetujuan' ?>
                    </div>
                    <div style="font-size: 11px; color: #64748b; margin-top: 4px;">
                        <?= $isDepApproved ? '<i class="fa-solid fa-clock me-1"></i> ' . date('d/m/Y H:i', strtotime($po['approved_deputi_at'])) . ' WIB' : 'Persetujuan tambahan' ?>
                    </div>
                </div>

                <?php $isDirPendApproved = !empty($po['approved_dir_pendidikan_at']); ?>
                <div style="padding: 14px; background: <?= $isDirPendApproved ? '#f0fdf4' : '#fdf2f8' ?>; border: 1px solid <?= $isDirPendApproved ? '#bbf7d0' : '#fbcfe8' ?>; border-radius: 10px;">
                    <div style="font-size: 11px; text-transform: uppercase; font-weight: 700; color: <?= $isDirPendApproved ? '#166534' : '#9d174d' ?>; display: flex; align-items: center; gap: 6px;">
                        <i class="fa-solid <?= $isDirPendApproved ? 'fa-circle-check' : 'fa-user-tie' ?>"></i> Non-RAPBS: Dir. Pendidikan
                    </div>
                    <div style="font-size: 13px; font-weight: 700; color: #0f172a; margin-top: 6px;">
                        <?= $isDirPendApproved ? SecurityHelper::escape($po['approved_dir_pendidikan_name']) : 'Menunggu Persetujuan' ?>
                    </div>
                    <div style="font-size: 11px; color: #64748b; margin-top: 4px;">
                        <?= $isDirPendApproved ? '<i class="fa-solid fa-clock me-1"></i> ' . date('d/m/Y H:i', strtotime($po['approved_dir_pendidikan_at'])) . ' WIB' : 'Persetujuan tambahan' ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Step 3: Direktur Pengadaan -->
            <?php $isPengadaanApproved = !empty($po['approved_pengadaan_at']); ?>
            <div style="padding: 14px; background: <?= $isPengadaanApproved ? '#f0fdf4' : '#f8fafc' ?>; border: 1px solid <?= $isPengadaanApproved ? '#bbf7d0' : '#e2e8f0' ?>; border-radius: 10px;">
                <div style="font-size: 11px; text-transform: uppercase; font-weight: 700; color: <?= $isPengadaanApproved ? '#166534' : '#64748b' ?>; display: flex; align-items: center; gap: 6px;">
                    <i class="fa-solid <?= $isPengadaanApproved ? 'fa-circle-check' : 'fa-hourglass-half' ?>"></i> 3. Direktur Pengadaan
                </div>
                <div style="font-size: 13px; font-weight: 700; color: #0f172a; margin-top: 6px;">
                    <?= $isPengadaanApproved ? SecurityHelper::escape($po['approved_pengadaan_name']) : 'Menunggu Pengadaan' ?>
                </div>
                <div style="font-size: 11px; color: #64748b; margin-top: 4px;">
                    <?php if ($isPengadaanApproved): ?>
                        <i class="fa-solid fa-clock me-1"></i> <?= date('d/m/Y H:i', strtotime($po['approved_pengadaan_at'])) ?> WIB
                    <?php else: ?>
                        Menunggu tahap 2
                    <?php endif; ?>
                </div>
            </div>

            <!-- Step 4: Direktur Sarpras (Jika Kontraktor) -->
            <?php if ($needsContractor): ?>
                <?php $isSarprasDirApproved = !empty($po['approved_sarpras_dir_at']); ?>
                <div style="padding: 14px; background: <?= $isSarprasDirApproved ? '#f0fdf4' : '#fffbeb' ?>; border: 1px solid <?= $isSarprasDirApproved ? '#bbf7d0' : '#fde68a' ?>; border-radius: 10px;">
                    <div style="font-size: 11px; text-transform: uppercase; font-weight: 700; color: <?= $isSarprasDirApproved ? '#166534' : '#92400e' ?>; display: flex; align-items: center; gap: 6px;">
                        <i class="fa-solid <?= $isSarprasDirApproved ? 'fa-circle-check' : 'fa-helmet-safety' ?>"></i> 4. Direktur Sarpras (Kontraktor)
                    </div>
                    <div style="font-size: 13px; font-weight: 700; color: #0f172a; margin-top: 6px;">
                        <?= $isSarprasDirApproved ? SecurityHelper::escape($po['approved_sarpras_dir_name']) : 'Menunggu Approval' ?>
                    </div>
                    <div style="font-size: 11px; color: #64748b; margin-top: 4px;">
                        <?php if ($isSarprasDirApproved): ?>
                            <i class="fa-solid fa-clock me-1"></i> <?= date('d/m/Y H:i', strtotime($po['approved_sarpras_dir_at'])) ?> WIB
                        <?php else: ?>
                            Pengerjaan Khusus
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Step 5: Realisasi & Auto-Stock -->
            <?php $isCompleted = ($status === 'Selesai'); ?>
            <div style="padding: 14px; background: <?= $isCompleted ? '#dcfce7' : '#f8fafc' ?>; border: 1px solid <?= $isCompleted ? '#86efac' : '#e2e8f0' ?>; border-radius: 10px;">
                <div style="font-size: 11px; text-transform: uppercase; font-weight: 700; color: <?= $isCompleted ? '#15803d' : '#64748b' ?>; display: flex; align-items: center; gap: 6px;">
                    <i class="fa-solid <?= $isCompleted ? 'fa-boxes-packing' : 'fa-truck-ramp-box' ?>"></i> <?= $needsContractor ? '5' : '4' ?>. Realisasi & Auto-Stock
                </div>
                <div style="font-size: 13px; font-weight: 700; color: #0f172a; margin-top: 6px;">
                    <?= $isCompleted ? 'Barang Diterima & Masuk Stok' : 'Menunggu Realisasi' ?>
                </div>
                <div style="font-size: 11px; color: #64748b; margin-top: 4px;">
                    <?php if (!empty($po['completed_at'])): ?>
                        <i class="fa-solid fa-clock me-1"></i> Selesai: <?= date('d/m/Y H:i', strtotime($po['completed_at'])) ?>
                    <?php else: ?>
                        Surat jalan / pengerjaan
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- APPROVAL ACTION BOXES (BERDASARKAN ROLE & STATUS) -->
<?php if ($canRevise): ?>
    <div id="poReviseCard" class="card" style="display: none; border: 2px solid #d97706; border-radius: 12px; margin-bottom: 24px; box-shadow: 0 4px 12px rgba(217, 119, 6, 0.15);">
        <div class="card-header" style="background: #fffbeb; padding: 16px 20px; border-bottom: 1px solid #fde68a; display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: #92400e; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-pen-to-square"></i> Koreksi PO oleh Direktur Pengadaan
            </h3>
            <button type="button" onclick="document.getElementById('poReviseCard').style.display='none'" style="background: none; border: none; font-size: 20px; cursor: pointer; color: #92400e;">&times;</button>
        </div>
        <div class="card-body" style="padding: 20px;">
            <div style="background: #fef3c7; border: 1px solid #fde68a; border-radius: 8px; padding: 12px 14px; margin-bottom: 16px; font-size: 12.5px; color: #78350f;">
                <i class="fa-solid fa-circle-info me-1"></i> Setiap perubahan yang Anda simpan akan otomatis dicatat (nilai sebelum &rarr; sesudah) beserta catatan koreksi Anda, dan dikirimkan sebagai notifikasi ke <strong>Sarpras Unit</strong>, <strong>Kepala Sekolah</strong>, serta <strong>CC Deputi Pendidikan</strong>.
            </div>
            <form method="POST" action="<?= $baseUrl ?>/sarpras/po/revise">
                <?= $csrfField ?>
                <input type="hidden" name="po_id" value="<?= $po['id'] ?>">

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin-bottom: 14px;">
                    <div>
                        <label class="form-label" style="font-weight: 600; font-size: 12px;">Kategori Dokumen PO</label>
                        <select name="po_category" class="form-control" required>
                            <option value="Perawatan" <?= ($poCategory === 'Perawatan') ? 'selected' : '' ?>>Perawatan</option>
                            <option value="Pengadaan Baru" <?= ($poCategory === 'Pengadaan Baru') ? 'selected' : '' ?>>Pengadaan Baru</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" style="font-weight: 600; font-size: 12px;">Tanggal Delivery</label>
                        <input type="date" name="delivery_date" class="form-control" value="<?= SecurityHelper::escape($po['delivery_date'] ?? '') ?>">
                    </div>
                    <div>
                        <label class="form-label" style="font-weight: 600; font-size: 12px;">Lokasi Delivery</label>
                        <input type="text" name="delivery_location" class="form-control" value="<?= SecurityHelper::escape($po['delivery_location']) ?>" required>
                    </div>
                    <div style="display: flex; align-items: flex-end; padding-bottom: 6px;">
                        <label style="display: flex; align-items: center; gap: 8px; font-size: 12.5px; font-weight: 700; color: #92400e; cursor: pointer;">
                            <input type="checkbox" name="needs_contractor" value="1" <?= $needsContractor ? 'checked' : '' ?>>
                            Butuh Kontraktor / Pengerjaan Lanjutan
                        </label>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px;">
                    <div>
                        <label class="form-label" style="font-weight: 600; font-size: 12px;">Alasan Permintaan</label>
                        <input type="text" name="reason" class="form-control" value="<?= SecurityHelper::escape($po['reason']) ?>" required>
                    </div>
                    <div>
                        <label class="form-label" style="font-weight: 600; font-size: 12px;">Catatan Khusus PO</label>
                        <input type="text" name="special_notes" class="form-control" value="<?= SecurityHelper::escape($po['special_notes'] ?? '') ?>">
                    </div>
                </div>

                <div class="table-responsive" style="margin-bottom: 14px; border: 1px solid #e2e8f0; border-radius: 8px;">
                    <table class="table" style="width: 100%; margin: 0; font-size: 12px;">
                        <thead>
                            <tr style="background: #f8fafc; color: #334155;">
                                <th style="padding: 8px;">#</th>
                                <th style="padding: 8px; min-width: 160px;">Deskripsi Item</th>
                                <th style="padding: 8px; min-width: 130px;">Spesifikasi</th>
                                <th style="padding: 8px; width: 75px;">RAPBS</th>
                                <th style="padding: 8px; width: 75px;">Satuan</th>
                                <th style="padding: 8px; width: 75px;">Order</th>
                                <th style="padding: 8px; min-width: 135px;">Waktu Pengadaan</th>
                                <th style="padding: 8px; min-width: 130px;">Beban/Sub Unit</th>
                                <th style="padding: 8px; min-width: 120px;">Kategori & Tipe</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $it): ?>
                                <?php
                                    $pTimeVal = trim((string)($it['procurement_time'] ?? ''));
                                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $pTimeVal)) {
                                        $ts = strtotime($pTimeVal);
                                        $pTimeVal = $ts ? date('Y-m-d', $ts) : '';
                                    }
                                ?>
                                <tr>
                                    <td style="padding: 6px 8px; font-weight: 700;">
                                        <?= (int)$it['item_no'] ?>
                                        <input type="hidden" name="item_id[]" value="<?= (int)$it['id'] ?>">
                                    </td>
                                    <td style="padding: 6px;">
                                        <input type="text" name="item_description[]" class="form-control" value="<?= SecurityHelper::escape($it['description']) ?>" required style="font-size: 12px;">
                                    </td>
                                    <td style="padding: 6px;">
                                        <input type="text" name="item_specs[]" class="form-control" value="<?= SecurityHelper::escape($it['specs'] ?? '') ?>" style="font-size: 12px;">
                                    </td>
                                    <td style="padding: 6px;">
                                        <select name="item_rapbs[]" class="form-control" style="font-size: 12px;">
                                            <option value="YA" <?= ($it['rapbs'] === 'YA') ? 'selected' : '' ?>>YA</option>
                                            <option value="TIDAK" <?= ($it['rapbs'] === 'TIDAK') ? 'selected' : '' ?>>TIDAK</option>
                                        </select>
                                    </td>
                                    <td style="padding: 6px;">
                                        <input type="text" name="item_uom[]" class="form-control" value="<?= SecurityHelper::escape($it['unit_of_measure']) ?>" style="font-size: 12px;">
                                    </td>
                                    <td style="padding: 6px;">
                                        <input type="number" name="item_qty[]" class="form-control" value="<?= (int)$it['quantity_ordered'] ?>" min="1" required style="font-size: 12px; text-align: center; font-weight: 700;">
                                    </td>
                                    <td style="padding: 6px;">
                                        <input type="date" name="item_procurement_time[]" class="form-control" value="<?= SecurityHelper::escape($pTimeVal) ?>" style="font-size: 12px;">
                                    </td>
                                    <td style="padding: 6px;">
                                        <input type="text" name="item_cost_burden[]" class="form-control" value="<?= SecurityHelper::escape($it['cost_burden_unit'] ?? '') ?>" style="font-size: 12px;">
                                    </td>
                                    <td style="padding: 6px;">
                                        <select name="item_category_id[]" class="form-control" style="font-size: 11px; margin-bottom: 4px;">
                                            <option value="">-- Kategori --</option>
                                            <?php foreach ($categories as $cat): ?>
                                                <option value="<?= $cat['id'] ?>" <?= ((int)$it['category_id'] === (int)$cat['id']) ? 'selected' : '' ?>><?= SecurityHelper::escape($cat['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <label style="font-size: 11px; display: flex; align-items: center; gap: 4px; color: #475569;">
                                            <input type="checkbox" name="item_is_consumable[<?= (int)$it['id'] ?>]" value="1" <?= !empty($it['is_consumable']) ? 'checked' : '' ?>>
                                            ATK
                                        </label>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="form-group" style="margin-bottom: 14px;">
                    <label class="form-label" style="font-weight: 700; font-size: 13px; color: #92400e;">
                        Catatan Koreksi Direktur Pengadaan <span class="text-danger">*</span>
                    </label>
                    <textarea name="revision_notes" class="form-control" rows="2" placeholder="Jelaskan item/spesifikasi/jumlah/tanggal apa yang dikoreksi dan alasannya..." required></textarea>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 8px;">
                    <button type="button" class="btn btn-outline" onclick="document.getElementById('poReviseCard').style.display='none'">Batal</button>
                    <button type="submit" class="btn btn-warning" style="font-weight: 700;">
                        <i class="fa-solid fa-floppy-disk me-1"></i> Simpan Koreksi &amp; Kirim Catatan ke Sarpras/KS
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($revisions)): ?>
    <div class="card" style="border: 1px solid #fcd34d; background: #fffbeb; border-radius: 12px; margin-bottom: 24px;">
        <div class="card-header" style="background: #fef3c7; border-bottom: 1px solid #fde68a; padding: 14px 20px;">
            <h3 style="margin: 0; font-size: 15px; font-weight: 800; color: #92400e; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-clock-rotate-left"></i> Riwayat &amp; Catatan Koreksi Direktur Pengadaan (<?= count($revisions) ?> Kali Koreksi)
            </h3>
        </div>
        <div class="card-body" style="padding: 16px 20px;">
            <?php foreach ($revisions as $rev): ?>
                <div style="background: #ffffff; border: 1px solid #fde68a; border-radius: 8px; padding: 14px; margin-bottom: 12px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 8px;">
                        <div style="font-weight: 700; color: #0f172a; font-size: 13px;">
                            <i class="fa-solid fa-user-pen text-warning me-1"></i> <?= SecurityHelper::escape($rev['revised_by_name']) ?>
                        </div>
                        <div style="font-size: 12px; color: #64748b;">
                            <i class="fa-solid fa-clock me-1"></i> <?= date('d/m/Y H:i', strtotime($rev['created_at'])) ?> WIB
                        </div>
                    </div>
                    <div style="background: #fffbeb; border-left: 3px solid #f59e0b; padding: 8px 12px; font-size: 13px; color: #78350f; margin-bottom: 10px;">
                        <strong>Catatan Koreksi:</strong> <?= nl2br(SecurityHelper::escape($rev['revision_notes'])) ?>
                    </div>
                    <?php if (!empty($rev['changes'])): ?>
                        <div class="table-responsive">
                            <table class="table" style="width: 100%; margin: 0; font-size: 12px;">
                                <thead>
                                    <tr style="background: #f8fafc; color: #475569;">
                                        <th style="padding: 6px 10px;">Kolom / Item Dikoreksi</th>
                                        <th style="padding: 6px 10px;">Nilai Sebelumnya</th>
                                        <th style="padding: 6px 10px;">Nilai Setelah Koreksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($rev['changes'] as $chg): ?>
                                        <tr>
                                            <td style="padding: 6px 10px; font-weight: 600; color: #334155;"><?= SecurityHelper::escape($chg['label'] ?? $chg['field'] ?? '-') ?></td>
                                            <td style="padding: 6px 10px; color: #991b1b; text-decoration: line-through;"><?= SecurityHelper::escape($chg['old'] ?? '-') ?></td>
                                            <td style="padding: 6px 10px; color: #166534; font-weight: 700;"><?= SecurityHelper::escape($chg['new'] ?? '-') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div style="font-size: 12px; color: #64748b; font-style: italic;">Tidak ada perubahan kolom data (hanya catatan koreksi).</div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>
<?php if ($status === 'Menunggu_Kepsek' && in_array($role, ['kepala_sekolah', 'operator_yayasan'], true)): ?>
    <div class="card" style="border: 2px solid #f59e0b; border-radius: 12px; margin-bottom: 24px; box-shadow: 0 4px 12px rgba(245, 158, 11, 0.15);">
        <div class="card-header" style="background: #fef3c7; padding: 16px 20px; border-bottom: 1px solid #fde68a;">
            <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: #92400e; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-user-check"></i> Tindakan Persetujuan: Kepala Sekolah
            </h3>
        </div>
        <div class="card-body" style="padding: 20px;">
            <p style="margin: 0 0 16px 0; font-size: 13px; color: #78350f;">
                Sebagai Kepala Sekolah, periksa apakah permohonan sarpras ini telah sesuai dengan RAPBS dan kebutuhan riil unit sekolah Anda.
            </p>
            <form method="POST" action="<?= $baseUrl ?>/sarpras/po/approve-kepsek">
                <?= $csrfField ?>
                <input type="hidden" name="po_id" value="<?= $po['id'] ?>">
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label" style="font-weight: 600; font-size: 13px; color: #334155;">Catatan / Rekomendasi Kepala Sekolah (Opsional):</label>
                    <textarea name="kepsek_notes" class="form-control" rows="2" placeholder="Catatan persetujuan..."></textarea>
                </div>
                <div style="display: flex; gap: 10px;">
                    <button type="submit" class="btn btn-success" style="font-weight: 700; padding: 8px 20px;">
                        <i class="fa-solid fa-check me-1"></i> <?= $hasNonRapbs ? 'Setujui & Teruskan ke Deputi Pendidikan (Non-RAPBS)' : 'Setujui, Teruskan & Kirim Email ke Direktur Pengadaan' ?>
                    </button>
                    <button type="button" class="btn btn-danger" onclick="document.getElementById('rejectModal').style.display='flex'">
                        <i class="fa-solid fa-ban me-1"></i> Tolak Permohonan
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($status === 'Menunggu_Deputi_Pendidikan' && in_array($role, ['deputi_pendidikan', 'operator_yayasan'], true)): ?>
    <?php $isSharedPo = !empty($po['is_shared_building']); ?>
    <div class="card" style="border: 2px solid #ea580c; border-radius: 12px; margin-bottom: 24px; box-shadow: 0 4px 12px rgba(234, 88, 12, 0.15);">
        <div class="card-header" style="background: #ffedd5; padding: 16px 20px; border-bottom: 1px solid #fed7aa;">
            <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: #9a3412; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-user-check"></i> <?= $isSharedPo ? 'Persetujuan PO Gedung Bersama (Multi-Unit): Deputi Pendidikan' : 'Persetujuan Tambahan Non-RAPBS: Deputi Pendidikan' ?>
            </h3>
        </div>
        <div class="card-body" style="padding: 20px;">
            <p style="margin: 0 0 16px 0; font-size: 13px; color: #7c2d12;">
                <?php if ($isSharedPo): ?>
                    PO ini merupakan pengajuan <strong>Gedung / Fasilitas Bersama (Multi-Unit)</strong> dengan beban RAPBS dibagi seimbang. Kepala Sekolah unit terdampak berstatus sebagai <strong>CC (Tembusan)</strong>.
                <?php else: ?>
                    PO ini memuat item <strong>Non-RAPBS</strong> (di luar pos anggaran RAPBS unit). Mohon persetujuan Deputi Pendidikan sebelum diteruskan ke Direktur Pendidikan.
                <?php endif; ?>
            </p>
            <form method="POST" action="<?= $baseUrl ?>/sarpras/po/approve-deputi">
                <?= $csrfField ?>
                <input type="hidden" name="po_id" value="<?= $po['id'] ?>">
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label" style="font-weight: 600; font-size: 13px; color: #334155;">Catatan Deputi Pendidikan (Opsional):</label>
                    <textarea name="deputi_notes" class="form-control" rows="2" placeholder="Catatan kajian kebutuhan..."></textarea>
                </div>
                <div style="display: flex; gap: 10px;">
                    <button type="submit" class="btn btn-success" style="font-weight: 700; padding: 8px 20px;">
                        <i class="fa-solid fa-check me-1"></i>
                        <?php if ($isSharedPo && !$hasNonRapbs): ?>
                            Setujui PO Gedung Bersama &amp; Kirim Email via SMTP Deputi ke Direktur Pengadaan
                        <?php else: ?>
                            Setujui &amp; Teruskan ke Direktur Pendidikan
                        <?php endif; ?>
                    </button>
                    <button type="button" class="btn btn-danger" onclick="document.getElementById('rejectModal').style.display='flex'">
                        <i class="fa-solid fa-ban me-1"></i> Tolak Permohonan
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($status === 'Menunggu_Direktur_Pendidikan' && in_array($role, ['direktur_pendidikan', 'operator_yayasan'], true)): ?>
    <div class="card" style="border: 2px solid #be185d; border-radius: 12px; margin-bottom: 24px; box-shadow: 0 4px 12px rgba(190, 24, 93, 0.15);">
        <div class="card-header" style="background: #fce7f3; padding: 16px 20px; border-bottom: 1px solid #fbcfe8;">
            <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: #9d174d; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-user-tie"></i> Persetujuan Tambahan Non-RAPBS: Direktur Pendidikan
            </h3>
        </div>
        <div class="card-body" style="padding: 20px;">
            <p style="margin: 0 0 16px 0; font-size: 13px; color: #831843;">
                Deputi Pendidikan telah menyetujui pengajuan Non-RAPBS ini. Setelah Anda setujui, PO akan otomatis diteruskan ke <strong>Direktur Pengadaan</strong> beserta pengiriman email resmi via SMTP Kepala Sekolah.
            </p>
            <form method="POST" action="<?= $baseUrl ?>/sarpras/po/approve-dir-pendidikan">
                <?= $csrfField ?>
                <input type="hidden" name="po_id" value="<?= $po['id'] ?>">
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label" style="font-weight: 600; font-size: 13px; color: #334155;">Catatan Direktur Pendidikan (Opsional):</label>
                    <textarea name="dir_pendidikan_notes" class="form-control" rows="2" placeholder="Catatan persetujuan anggaran tambahan Non-RAPBS..."></textarea>
                </div>
                <div style="display: flex; gap: 10px;">
                    <button type="submit" class="btn btn-success" style="font-weight: 700; padding: 8px 20px;">
                        <i class="fa-solid fa-check me-1"></i> Setujui Non-RAPBS &amp; Teruskan ke Direktur Pengadaan
                    </button>
                    <button type="button" class="btn btn-danger" onclick="document.getElementById('rejectModal').style.display='flex'">
                        <i class="fa-solid fa-ban me-1"></i> Tolak Permohonan
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($status === 'Menunggu_Direktur_Pengadaan' && in_array($role, ['direktur_pengadaan', 'operator_yayasan'], true)): ?>
    <div class="card" style="border: 2px solid #4338ca; border-radius: 12px; margin-bottom: 24px; box-shadow: 0 4px 12px rgba(67, 56, 202, 0.15);">
        <div class="card-header" style="background: #e0e7ff; padding: 16px 20px; border-bottom: 1px solid #c7d2fe;">
            <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: #3730a3; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-cart-flatbed"></i> Tindakan Persetujuan &amp; Penetapan Harga Realistis: Direktur Pengadaan
            </h3>
        </div>
        <div class="card-body" style="padding: 20px;">
            <p style="margin: 0 0 16px 0; font-size: 13px; color: #312e81;">
                Tetapkan <strong>Harga Realistis Satuan (Rp)</strong> untuk setiap item sebelum menyetujui PO. Jika total harga realistis melebihi sisa anggaran pos RAPBS unit, pengesahan akan ditahan.
                <?php if ($needsContractor): ?>
                    <br><strong class="text-warning"><i class="fa-solid fa-triangle-exclamation"></i> PO ini memerlukan kontraktor/pengerjaan lanjutan, sehingga setelah disetujui akan diteruskan ke Direktur Sarpras.</strong>
                <?php endif; ?>
            </p>
            <form method="POST" action="<?= $baseUrl ?>/sarpras/po/approve-pengadaan" id="approvePengadaanForm">
                <?= $csrfField ?>
                <input type="hidden" name="po_id" value="<?= $po['id'] ?>">

                <div class="table-responsive" style="margin-bottom: 16px; border: 1px solid #c7d2fe; border-radius: 8px;">
                    <table class="table" style="width: 100%; margin: 0; font-size: 12.5px;">
                        <thead>
                            <tr style="background: #eef2ff; color: #312e81;">
                                <th style="padding: 8px 10px;">Item</th>
                                <th style="padding: 8px 10px;">Pos RAPBS &amp; Sisa</th>
                                <th style="padding: 8px 10px; text-align: center;">Qty</th>
                                <th style="padding: 8px 10px; text-align: right;">Estimasi Sarpras</th>
                                <th style="padding: 8px 10px; min-width: 170px;">Harga Realistis Satuan (Rp) <span class="text-danger">*</span></th>
                                <th style="padding: 8px 10px; text-align: right;">Subtotal Realistis</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $it): ?>
                                <?php
                                    $itId = (int)$it['id'];
                                    $qty = max(1, (int)$it['quantity_ordered']);
                                    $estUnit = (float)($it['estimated_unit_price'] ?? 0);
                                    $initReal = ((float)($it['actual_unit_price'] ?? 0) > 0) ? (float)$it['actual_unit_price'] : $estUnit;
                                    $remRapbs = ((float)($it['rapbs_plan_amount'] ?? 0) - (float)($it['rapbs_real_amount'] ?? 0));
                                ?>
                                <tr class="pengadaan-price-row"
                                    data-qty="<?= $qty ?>"
                                    data-rapbs="<?= SecurityHelper::escape($it['rapbs']) ?>"
                                    data-rapbs-id="<?= (int)($it['rapbs_item_id'] ?? 0) ?>"
                                    data-pos="<?= SecurityHelper::escape($it['rapbs_item_pos_code'] ?? $it['rapbs_pos_code'] ?? '-') ?>"
                                    data-ket="<?= SecurityHelper::escape($it['rapbs_keterangan'] ?? '-') ?>"
                                    data-rem="<?= max(0, $remRapbs) ?>">
                                    <td style="padding: 8px 10px; font-weight: 700;"><?= (int)$it['item_no'] ?>. <?= SecurityHelper::escape($it['description']) ?></td>
                                    <td style="padding: 8px 10px;">
                                        <?php if ($it['rapbs'] === 'YA' && !empty($it['rapbs_item_id'])): ?>
                                            <div><strong>Pos <?= SecurityHelper::escape($it['rapbs_item_pos_code'] ?? $it['rapbs_pos_code'] ?? '-') ?></strong> — <?= SecurityHelper::escape($it['rapbs_keterangan'] ?? '-') ?></div>
                                            <div style="font-size: 11px; color: #0f766e;">Sisa Anggaran: <strong><?= SecurityHelper::formatRupiah(max(0, $remRapbs)) ?></strong></div>
                                        <?php else: ?>
                                            <span class="badge" style="background: #ffedd5; color: #9a3412; font-size: 11px;">Non-RAPBS</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 8px 10px; text-align: center; font-weight: 700;"><?= $qty ?> <?= SecurityHelper::escape($it['unit_of_measure']) ?></td>
                                    <td style="padding: 8px 10px; text-align: right; color: #475569;"><?= SecurityHelper::formatRupiah($estUnit) ?></td>
                                    <td style="padding: 8px 10px;">
                                        <input type="number" name="actual_unit_price[<?= $itId ?>]" class="form-control actual-unit-price-input" value="<?= (int)round($initReal) ?>" min="1" step="1" oninput="recalcPengadaanApproval()" required style="font-weight: 700;">
                                    </td>
                                    <td class="pengadaan-row-sub" style="padding: 8px 10px; text-align: right; font-weight: 800; color: #3730a3;">
                                        <?= SecurityHelper::formatRupiah($qty * $initReal) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr style="background: #eef2ff; font-weight: 800;">
                                <td colspan="5" style="padding: 10px; text-align: right;">TOTAL HARGA REALISTIS PO:</td>
                                <td id="pengadaanGrandTotal" style="padding: 10px; text-align: right; color: #3730a3; font-size: 14px;">Rp 0</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div id="pengadaanOverBudgetAlert" style="display: none; margin-bottom: 14px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 10px 14px; border-radius: 8px; font-size: 12.5px; font-weight: 700;"></div>

                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label" style="font-weight: 600; font-size: 13px; color: #334155;">Catatan Direktur Pengadaan (Opsional):</label>
                    <textarea name="pengadaan_notes" class="form-control" rows="2" placeholder="Catatan supplier, vendor, keterangan harga realistis..."></textarea>
                </div>
                <div style="display: flex; gap: 10px;">
                    <button type="submit" id="approvePengadaanBtn" class="btn btn-success" style="font-weight: 700; padding: 8px 20px;">
                        <i class="fa-solid fa-check me-1"></i> <?= $needsContractor ? 'Setujui Harga Realistis & Teruskan ke Direktur Sarpras' : 'Setujui Harga Realistis (Siap Realisasi)' ?>
                    </button>
                    <button type="button" class="btn btn-danger" onclick="document.getElementById('rejectModal').style.display='flex'">
                        <i class="fa-solid fa-ban me-1"></i> Tolak Permohonan
                    </button>
                </div>
            </form>
        </div>
    </div>
    <script>
    function recalcPengadaanApproval() {
        let grand = 0;
        const perRapbs = {};
        document.querySelectorAll('.pengadaan-price-row').forEach(row => {
            const qty = parseInt(row.dataset.qty || '1', 10) || 1;
            const inp = row.querySelector('.actual-unit-price-input');
            const price = parseFloat(inp ? inp.value : '0') || 0;
            const sub = qty * price;
            grand += sub;
            const subCell = row.querySelector('.pengadaan-row-sub');
            if (subCell) subCell.textContent = 'Rp ' + Math.round(sub).toLocaleString('id-ID');

            if (row.dataset.rapbs === 'YA' && parseInt(row.dataset.rapbsId || '0', 10) > 0) {
                const rid = row.dataset.rapbsId;
                const rem = parseFloat(row.dataset.rem || '0') || 0;
                if (!perRapbs[rid]) perRapbs[rid] = { pos: row.dataset.pos, ket: row.dataset.ket, rem, total: 0 };
                perRapbs[rid].total += sub;
            }
        });
        const gtEl = document.getElementById('pengadaanGrandTotal');
        if (gtEl) gtEl.textContent = 'Rp ' + Math.round(grand).toLocaleString('id-ID');

        const errs = [];
        Object.values(perRapbs).forEach(r => {
            if (r.total > r.rem + 0.01) {
                errs.push(`Pos ${r.pos} (${r.ket}): total realistis Rp ${Math.round(r.total).toLocaleString('id-ID')} melebihi sisa RAPBS Rp ${Math.round(r.rem).toLocaleString('id-ID')}.`);
            }
        });
        const alertEl = document.getElementById('pengadaanOverBudgetAlert');
        const btnEl = document.getElementById('approvePengadaanBtn');
        if (errs.length > 0) {
            if (alertEl) {
                alertEl.style.display = 'block';
                alertEl.innerHTML = '<i class="fa-solid fa-triangle-exclamation me-1"></i> OVER BUDGET — Tidak Dapat Disetujui:<ul style="margin:4px 0 0 18px;padding:0;">' + errs.map(e => `<li>${e}</li>`).join('') + '</ul>';
            }
            if (btnEl) btnEl.disabled = true;
        } else {
            if (alertEl) { alertEl.style.display = 'none'; alertEl.innerHTML = ''; }
            if (btnEl) btnEl.disabled = false;
        }
    }
    document.addEventListener('DOMContentLoaded', recalcPengadaanApproval);
    </script>
<?php endif; ?>

<?php if ($status === 'Menunggu_Direktur_Sarpras' && in_array($role, ['direktur_sarpras', 'operator_yayasan'], true)): ?>
    <div class="card" style="border: 2px solid #d97706; border-radius: 12px; margin-bottom: 24px; box-shadow: 0 4px 12px rgba(217, 119, 6, 0.15);">
        <div class="card-header" style="background: #fef3c7; padding: 16px 20px; border-bottom: 1px solid #fde68a;">
            <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: #92400e; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-helmet-safety"></i> Tindakan Persetujuan: Direktur Sarpras (Yayasan)
            </h3>
        </div>
        <div class="card-body" style="padding: 20px;">
            <p style="margin: 0 0 16px 0; font-size: 13px; color: #78350f;">
                Pengadaan ini membutuhkan pengerjaan fisik atau kontraktor. Mohon verifikasi kelayakan teknis dan spesifikasi konstruksi/pekerjaan.
            </p>
            <form method="POST" action="<?= $baseUrl ?>/sarpras/po/approve-sarpras-dir">
                <?= $csrfField ?>
                <input type="hidden" name="po_id" value="<?= $po['id'] ?>">
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label" style="font-weight: 600; font-size: 13px; color: #334155;">Catatan Direktur Sarpras (Vendor / Kontraktor):</label>
                    <textarea name="sarpras_dir_notes" class="form-control" rows="2" placeholder="Instruksi pengerjaan kontraktor, jadwal instalasi..."></textarea>
                </div>
                <div style="display: flex; gap: 10px;">
                    <button type="submit" class="btn btn-success" style="font-weight: 700; padding: 8px 20px;">
                        <i class="fa-solid fa-check me-1"></i> Setujui Pengerjaan Kontraktor (Siap Realisasi)
                    </button>
                    <button type="button" class="btn btn-danger" onclick="document.getElementById('rejectModal').style.display='flex'">
                        <i class="fa-solid fa-ban me-1"></i> Tolak Permohonan
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<!-- TAHAP REALISASI & SURAT JALAN & AUTO-STOCK -->
<?php 
$canRealize = ($status === 'Disetujui') && (
    ($role === 'sarpras' && (int)($access['unitId'] ?? 0) === (int)$po['unit_id']) ||
    ($role === 'operator_yayasan')
);
?>
<?php if ($canRealize): ?>
    <div class="card" style="border: 2px solid #059669; border-radius: 12px; margin-bottom: 24px; box-shadow: 0 4px 12px rgba(5, 150, 105, 0.15);">
        <div class="card-header" style="background: #ecfdf5; padding: 16px 20px; border-bottom: 1px solid #a7f3d0;">
            <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: #047857; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-truck-ramp-box"></i> Serah Terima Fisik Barang & Unggah Surat Jalan (Sarpras <?= SecurityHelper::escape($po['unit_name']) ?>)
            </h3>
        </div>
        <div class="card-body" style="padding: 20px;">
            <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 14px; margin-bottom: 16px; font-size: 13px; color: #1e40af;">
                <i class="fa-solid fa-circle-info me-1"></i> 
                <strong>PENTING:</strong> Pengadaan ini telah disetujui oleh Direktur. Petugas <strong>Sarpras Sekolah</strong> wajib memeriksa kesesuaian fisik barang yang diterima, mengunggah Surat Jalan/Bukti Terima dan foto serah terima. Ketika diselesaikan, barang akan <strong>otomatis masuk ke sistem stok/aset <?= SecurityHelper::escape($po['unit_name']) ?></strong>.
            </div>

            <form method="POST" action="<?= $baseUrl ?>/sarpras/po/realize" enctype="multipart/form-data">
                <?= $csrfField ?>
                <input type="hidden" name="po_id" value="<?= $po['id'] ?>">

                <div class="grid-cols-2" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                    <div>
                        <label class="form-label" style="font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px; display: block;">
                            Waktu Mulai Pengerjaan / Pengiriman <span class="text-danger">*</span>
                        </label>
                        <input type="datetime-local" name="work_started_at" class="form-control" value="<?= date('Y-m-d\TH:i') ?>" required>
                    </div>
                    <div>
                        <label class="form-label" style="font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px; display: block;">
                            Waktu Selesai / Barang Diterima Lengkap <span class="text-danger">*</span>
                        </label>
                        <input type="datetime-local" name="completed_at" class="form-control" value="<?= date('Y-m-d\TH:i') ?>" required>
                    </div>
                </div>

                <div class="grid-cols-2" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                    <div>
                        <label class="form-label" style="font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px; display: block;">
                            Unggah Surat Jalan / Bukti Terima (PDF / Foto) <span class="text-danger">*</span>
                        </label>
                        <input type="file" name="delivery_letter_file" class="form-control" accept="image/*,.pdf" required>
                    </div>
                    <div>
                        <label class="form-label" style="font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px; display: block;">
                            Dokumentasi / Foto Serah Terima Fisik (Foto Pengerjaan)
                        </label>
                        <input type="file" name="work_documentation_file" class="form-control" accept="image/*">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label" style="font-weight: 600; font-size: 12px; color: #334155; margin-bottom: 4px; display: block;">
                        Catatan Realisasi & Hasil Penerimaan / Pengerjaan Fisik:
                    </label>
                    <textarea name="realization_notes" class="form-control" rows="2" placeholder="Barang diterima lengkap dan berfungsi normal sesuai spesifikasi..."></textarea>
                </div>

                <div>
                    <button type="submit" class="btn btn-primary" style="padding: 10px 24px; font-weight: 700;">
                        <i class="fa-solid fa-box-archive me-1"></i> Selesaikan PO & Otomatis Masukkan ke Stok Aset Sekolah
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php elseif ($status === 'Disetujui'): ?>
    <div class="card" style="border: 1px solid #10b981; border-radius: 12px; margin-bottom: 24px; background: #f0fdf4;">
        <div class="card-body" style="padding: 20px; display: flex; align-items: flex-start; gap: 16px;">
            <div style="width: 44px; height: 44px; border-radius: 50%; background: #d1fae5; color: #059669; display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0;">
                <i class="fa-solid fa-truck-ramp-box"></i>
            </div>
            <div>
                <h4 style="margin: 0 0 6px 0; font-size: 15px; font-weight: 700; color: #065f46;">
                    Status: PO Disetujui — Menunggu Serah Terima Fisik & Surat Jalan oleh Sarpras Sekolah
                </h4>
                <p style="margin: 0; font-size: 13px; color: #047857; line-height: 1.5;">
                    Pengadaan ini telah selesai disetujui. Penerimaan fisik barang, pemeriksaan pengerjaan, dan pengunggahan Surat Jalan serta Dokumentasi Serah Terima dilakukan oleh <strong>Sarpras <?= SecurityHelper::escape($po['unit_name']) ?></strong> saat barang tiba di sekolah.
                </p>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- INFORMASI DOKUMEN REALISASI JIKA SELESAI -->
<?php if ($status === 'Selesai'): ?>
    <div class="card" style="border: 1px solid #86efac; background: #f0fdf4; border-radius: 12px; margin-bottom: 24px;">
        <div class="card-body" style="padding: 20px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <div style="font-size: 16px; font-weight: 800; color: #166534; display: flex; align-items: center; gap: 8px;">
                        <i class="fa-solid fa-circle-check"></i> Pengadaan Telah Terealisasi & Selesai
                    </div>
                    <div style="font-size: 13px; color: #15803d; margin-top: 4px;">
                        Timestamp Selesai: <strong><?= date('d/m/Y H:i', strtotime($po['completed_at'])) ?> WIB</strong> | 
                        Otomatis masuk stok: <strong><?= date('d/m/Y H:i', strtotime($po['auto_stocked_at'])) ?> WIB</strong>
                    </div>
                    <?php if (!empty($po['realization_notes'])): ?>
                        <div style="font-size: 13px; color: #334155; margin-top: 6px; font-style: italic;">
                            "<?= SecurityHelper::escape($po['realization_notes']) ?>"
                        </div>
                    <?php endif; ?>
                </div>
                <div style="display: flex; gap: 8px;">
                    <?php if (!empty($po['delivery_letter_file'])): ?>
                        <a href="<?= $baseUrl ?>/sarpras/file/view?file=<?= urlencode($po['delivery_letter_file']) ?>" target="_blank" class="btn btn-sm btn-outline" style="border-color: #166534; color: #166534; font-weight: 700;">
                            <i class="fa-solid fa-file-lines me-1"></i> Lihat Surat Jalan
                        </a>
                    <?php endif; ?>
                    <?php if (!empty($po['work_documentation_file'])): ?>
                        <a href="<?= $baseUrl ?>/sarpras/file/view?file=<?= urlencode($po['work_documentation_file']) ?>" target="_blank" class="btn btn-sm btn-outline" style="border-color: #166534; color: #166534; font-weight: 700;">
                            <i class="fa-solid fa-image me-1"></i> Foto Dokumentasi Pengerjaan
                        </a>
                    <?php endif; ?>
                    <a href="<?= $baseUrl ?>/sarpras/assets" class="btn btn-sm btn-primary" style="background: #0f766e; border: none;">
                        <i class="fa-solid fa-boxes-stacked me-1"></i> Cek Stok Masuk
                    </a>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- TABEL RINCIAN ITEM BARANG DENGAN FOTO -->
<div class="card" style="box-shadow: 0 2px 8px rgba(0,0,0,0.05); border: 1px solid #e2e8f0; border-radius: 12px; margin-bottom: 24px;">
    <div class="card-header" style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 16px 20px; display: flex; justify-content: space-between; align-items: center;">
        <h3 class="card-title" style="margin: 0; font-size: 16px; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 8px;">
            <i class="fa-solid fa-list-ol" style="color: #0f766e;"></i> Rincian Barang Diminta (<?= count($items) ?> Item)
        </h3>
        <span class="badge" style="background: #ccfbf1; color: #0f766e; border: 1px solid #99f6e4; font-weight: 700;">
            Unit: <?= SecurityHelper::escape($po['delivery_location']) ?>
        </span>
    </div>
    <div class="card-body" style="padding: 0;">
        <div class="table-responsive">
            <table class="table" style="width: 100%; margin: 0;">
                <thead>
                    <tr style="background: #0f766e; color: #ffffff; font-size: 12px; text-transform: uppercase;">
                        <th style="padding: 12px 14px; text-align: center; width: 40px;">Item</th>
                        <th style="padding: 12px 14px;">Deskripsi / Merk / Etc</th>
                        <th style="padding: 12px 14px;">Size / Spesifikasi</th>
                        <th style="padding: 12px 14px; text-align: center; width: 70px;">RAPBS</th>
                        <th style="padding: 12px 14px;">Pos RAPBS Unit</th>
                        <th style="padding: 12px 14px; text-align: center; width: 80px;">Satuan</th>
                        <th style="padding: 12px 14px; text-align: center; width: 85px;">Posisi Stok</th>
                        <th style="padding: 12px 14px; text-align: center; width: 85px;">ORDER</th>
                        <th style="padding: 12px 14px; text-align: right;">Estimasi Sarpras</th>
                        <th style="padding: 12px 14px; text-align: right;">Harga Realistis</th>
                        <th style="padding: 12px 14px;">Waktu Pengadaan</th>
                        <th style="padding: 12px 14px;">Beban / Sub Unit</th>
                        <th style="padding: 12px 14px;">Foto Referensi Barang</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                        <tr>
                            <td colspan="13" style="text-align: center; padding: 24px; color: #64748b;">Tidak ada rincian item.</td>
                        </tr>
                    <?php else: ?>
                        <?php $sumEst = 0.0; $sumReal = 0.0; ?>
                        <?php foreach ($items as $item): ?>
                            <?php
                                $estUnit = (float)($item['estimated_unit_price'] ?? 0);
                                $estTot = (float)($item['estimated_total_price'] ?? ($estUnit * (int)$item['quantity_ordered']));
                                $realUnit = $item['actual_unit_price'] !== null ? (float)$item['actual_unit_price'] : null;
                                $realTot = $item['actual_total_price'] !== null ? (float)$item['actual_total_price'] : null;
                                $sumEst += $estTot;
                                if ($realTot !== null) $sumReal += $realTot;
                            ?>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 12px 14px; text-align: center; font-weight: 700; color: #64748b;">
                                    <?= (int)$item['item_no'] ?>
                                </td>
                                <td style="padding: 12px 14px;">
                                    <div style="font-weight: 800; color: #0f172a; font-size: 13px;">
                                        <?= SecurityHelper::escape($item['description']) ?>
                                    </div>
                                    <?php if ($item['is_consumable']): ?>
                                        <span class="badge" style="background: #e0e7ff; color: #3730a3; font-size: 10px;">ATK (Habis Pakai)</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 12px 14px; color: #334155; font-size: 13px;">
                                    <?= SecurityHelper::escape($item['specs'] ?: '-') ?>
                                </td>
                                <td style="padding: 12px 14px; text-align: center;">
                                    <span class="badge <?= ($item['rapbs'] === 'YA') ? 'badge-success' : 'badge-secondary' ?>" style="font-size: 11px;">
                                        <?= SecurityHelper::escape($item['rapbs']) ?>
                                    </span>
                                </td>
                                <td style="padding: 12px 14px; font-size: 12px; color: #334155;">
                                    <?php if (!empty($po['is_shared_building']) && $item['rapbs'] === 'YA' && !empty($itemRapbsSplits[$item['id']])): ?>
                                        <div style="display: flex; flex-direction: column; gap: 3px;">
                                            <?php foreach ($itemRapbsSplits[$item['id']] as $sp):
                                                $spAmt = ((float)($sp['actual_share'] ?? 0) > 0) ? (float)$sp['actual_share'] : (float)($sp['estimated_share'] ?? 0);
                                            ?>
                                                <div style="font-size: 11px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 2px 6px;">
                                                    <strong><?= SecurityHelper::escape($sp['unit_code']) ?></strong> (Pos <?= SecurityHelper::escape($sp['rapbs_item_pos_code'] ?? $sp['rapbs_pos_code'] ?? '-') ?>):
                                                    <span style="color: #0f766e; font-weight: 700;"><?= SecurityHelper::formatRupiah($spAmt) ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php elseif ($item['rapbs'] === 'YA' && !empty($item['rapbs_item_id'])): ?>
                                        <strong>Pos <?= SecurityHelper::escape($item['rapbs_item_pos_code'] ?? $item['rapbs_pos_code'] ?? '-') ?></strong>
                                        <div style="font-size: 11px; color: #64748b;"><?= SecurityHelper::escape($item['rapbs_keterangan'] ?? '-') ?></div>
                                    <?php elseif ($item['rapbs'] === 'TIDAK'): ?>
                                        <span style="color: #c2410c; font-weight: 600;">Non-RAPBS</span>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 12px 14px; text-align: center; color: #64748b; font-size: 12px;">
                                    <?= SecurityHelper::escape($item['unit_of_measure']) ?>
                                </td>
                                <td style="padding: 12px 14px; text-align: center; font-weight: 600; color: #64748b;">
                                    <?= (int)$item['stock_position'] ?>
                                </td>
                                <td style="padding: 12px 14px; text-align: center; font-weight: 800; color: #0f766e; font-size: 14px;">
                                    <?= (int)$item['quantity_ordered'] ?>
                                </td>
                                <td style="padding: 12px 14px; text-align: right; font-size: 12px; color: #334155;">
                                    <?php if ($estUnit > 0): ?>
                                        <div>@ <?= SecurityHelper::formatRupiah($estUnit) ?></div>
                                        <strong style="color: #0f172a;"><?= SecurityHelper::formatRupiah($estTot) ?></strong>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 12px 14px; text-align: right; font-size: 12px;">
                                    <?php if ($realUnit !== null): ?>
                                        <div style="color: #475569;">@ <?= SecurityHelper::formatRupiah($realUnit) ?></div>
                                        <strong style="color: #0f766e;"><?= SecurityHelper::formatRupiah($realTot) ?></strong>
                                    <?php else: ?>
                                        <span style="color: #94a3b8; font-style: italic;">Belum ditetapkan</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 12px 14px; color: #475569; font-size: 12px;">
                                    <?= SecurityHelper::escape(SarprasController::formatProcurementDate($item['procurement_time'] ?? '')) ?>
                                </td>
                                <td style="padding: 12px 14px; color: #475569; font-size: 12px;">
                                    <?= SecurityHelper::escape($item['cost_burden_unit'] ?: '-') ?>
                                </td>
                                <td style="padding: 12px 14px;">
                                    <?php if (!empty($item['photo'])): ?>
                                        <a href="<?= $baseUrl ?>/sarpras/file/view?file=<?= urlencode($item['photo']) ?>" target="_blank" style="display: inline-flex; align-items: center; gap: 6px; text-decoration: none; color: #0f766e; font-size: 12px; font-weight: 600;">
                                            <img src="<?= $baseUrl ?>/sarpras/file/view?file=<?= urlencode($item['photo']) ?>" alt="Foto" style="width: 38px; height: 38px; object-fit: cover; border-radius: 6px; border: 1px solid #cbd5e1;">
                                            <span>Lihat Foto</span>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted" style="font-size: 12px;">Tanpa Foto</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr style="background: #f8fafc; font-weight: 800; border-top: 2px solid #cbd5e1;">
                            <td colspan="8" style="padding: 12px 14px; text-align: right; color: #0f172a;">GRAND TOTAL ANGGARAN PO :</td>
                            <td style="padding: 12px 14px; text-align: right; color: #334155;"><?= SecurityHelper::formatRupiah($sumEst) ?></td>
                            <td style="padding: 12px 14px; text-align: right; color: #0f766e;"><?= $sumReal > 0 ? SecurityHelper::formatRupiah($sumReal) : '-' ?></td>
                            <td colspan="3" style="padding: 12px 14px;"></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL TOLAK PO -->
<div id="rejectModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1050; align-items: center; justify-content: center; backdrop-filter: blur(2px);">
    <div style="background: #ffffff; border-radius: 12px; width: 100%; max-width: 480px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.2); overflow: hidden; margin: 16px;">
        <div style="padding: 16px 20px; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; background: #fef2f2;">
            <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: #991b1b;">
                <i class="fa-solid fa-triangle-exclamation me-1"></i> Tolak Permohonan PO
            </h3>
            <button type="button" onclick="document.getElementById('rejectModal').style.display='none'" style="background: none; border: none; font-size: 20px; cursor: pointer; color: #94a3b8;">&times;</button>
        </div>
        <form method="POST" action="<?= $baseUrl ?>/sarpras/po/reject">
            <?= $csrfField ?>
            <input type="hidden" name="po_id" value="<?= $po['id'] ?>">
            <div style="padding: 20px;">
                <div class="form-group" style="margin-bottom: 12px;">
                    <label class="form-label" style="font-weight: 600; font-size: 13px; color: #334155; margin-bottom: 6px; display: block;">
                        Alasan Penolakan <span class="text-danger">*</span>
                    </label>
                    <textarea name="rejection_reason" class="form-control" rows="3" placeholder="Tuliskan alasan penolakan secara jelas agar dapat diperbaiki pemohon..." required></textarea>
                </div>
            </div>
            <div style="padding: 14px 20px; background: #f8fafc; border-top: 1px solid #e2e8f0; display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('rejectModal').style.display='none'">Batal</button>
                <button type="submit" class="btn btn-danger">Tolak PO Sekarang</button>
            </div>
        </form>
    </div>
</div>
