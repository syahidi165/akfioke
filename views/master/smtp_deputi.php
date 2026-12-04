<?php
// views/master/smtp_deputi.php
use Core\SecurityHelper;
?>

<div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px; margin-bottom: 24px;">
    <div>
        <h1 class="page-title" style="margin: 0; font-size: 24px; font-weight: 800; color: #1e293b;">
            <i class="fa-solid fa-envelope-circle-check" style="color: #0f766e; margin-right: 8px;"></i> Pengaturan SMTP Deputi Pendidikan (PO Gedung Bersama)
        </h1>
        <div class="page-subtitle" style="color: #64748b; font-size: 13px; margin-top: 4px;">
            Digunakan otomatis saat Deputi Pendidikan menyetujui &amp; meneruskan pengajuan PO Gedung Bersama (Multi-Unit) ke Direktur Pengadaan.
        </div>
    </div>
    <?php if (!empty($isYayasan) && count($deputis) > 1): ?>
        <form method="GET" action="<?= $baseUrl ?>/settings/smtp-deputi" style="display: flex; gap: 8px; align-items: center;">
            <label style="font-size: 12px; font-weight: 700; color: #334155;">Akun Deputi:</label>
            <select name="deputi_user_id" class="form-control" onchange="this.form.submit()">
                <?php foreach ($deputis as $d): ?>
                    <option value="<?= (int)$d['id'] ?>" <?= ((int)$selectedDeputiId === (int)$d['id']) ? 'selected' : '' ?>>
                        <?= SecurityHelper::escape($d['nama']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    <?php endif; ?>
</div>

<div style="background: #f0fdfa; border: 1px solid #99f6e4; border-radius: 10px; padding: 14px 18px; margin-bottom: 20px; font-size: 13px; color: #0f766e; display: flex; align-items: flex-start; gap: 10px;">
    <i class="fa-solid fa-shield-halved" style="font-size: 18px; margin-top: 2px;"></i>
    <div>
        <strong>Terpisah 100% dari SMTP TU &amp; SMTP Kepala Sekolah:</strong> Pengaturan ini disimpan khusus untuk akun Deputi Pendidikan (<code>scope = deputi_pendidikan</code>) atas nama <strong><?= SecurityHelper::escape($selectedDeputi['nama'] ?? 'Deputi Pendidikan') ?></strong>.
    </div>
</div>

<div class="grid-cols-2" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 24px;">
    <div class="card" style="border: 1px solid #e2e8f0; border-radius: 12px;">
        <div class="card-header" style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 16px 20px;">
            <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: #0f172a;">
                <i class="fa-solid fa-server text-primary me-2"></i> Konfigurasi Server SMTP Deputi
            </h3>
        </div>
        <div class="card-body" style="padding: 20px;">
            <form method="POST" action="<?= $baseUrl ?>/settings/smtp-deputi/save">
                <?= $csrfField ?>
                <input type="hidden" name="deputi_user_id" value="<?= (int)$selectedDeputiId ?>">

                <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 12px; margin-bottom: 14px;">
                    <div>
                        <label class="form-label" style="font-weight: 600; font-size: 12px;">SMTP Host <span class="text-danger">*</span></label>
                        <input type="text" name="host" class="form-control" value="<?= SecurityHelper::escape($smtp['host'] ?? '') ?>" placeholder="smtp.gmail.com" required>
                    </div>
                    <div>
                        <label class="form-label" style="font-weight: 600; font-size: 12px;">Port <span class="text-danger">*</span></label>
                        <input type="number" name="port" class="form-control" value="<?= (int)($smtp['port'] ?? 587) ?>" required>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px;">
                    <div>
                        <label class="form-label" style="font-weight: 600; font-size: 12px;">Enkripsi</label>
                        <?php $enc = $smtp['encryption'] ?? 'tls'; ?>
                        <select name="encryption" class="form-control">
                            <option value="tls" <?= ($enc === 'tls') ? 'selected' : '' ?>>TLS (Port 587)</option>
                            <option value="ssl" <?= ($enc === 'ssl') ? 'selected' : '' ?>>SSL (Port 465)</option>
                            <option value="none" <?= ($enc === 'none') ? 'selected' : '' ?>>Tanpa Enkripsi</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" style="font-weight: 600; font-size: 12px;">Nama Pengirim (From Name)</label>
                        <input type="text" name="from_name" class="form-control" value="<?= SecurityHelper::escape($smtp['from_name'] ?? ('Deputi Pendidikan - ' . ($selectedDeputi['nama'] ?? ''))) ?>" placeholder="Deputi Pendidikan ...">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px;">
                    <div>
                        <label class="form-label" style="font-weight: 600; font-size: 12px;">Username / Email Login SMTP <span class="text-danger">*</span></label>
                        <input type="text" name="username" class="form-control" value="<?= SecurityHelper::escape($smtp['username'] ?? '') ?>" placeholder="deputi@aisbatam.sch.id" required>
                    </div>
                    <div>
                        <label class="form-label" style="font-weight: 600; font-size: 12px;">Email Pengirim (From Email)</label>
                        <input type="email" name="from_email" class="form-control" value="<?= SecurityHelper::escape($smtp['from_email'] ?? '') ?>" placeholder="Sama dengan username jika kosong">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 14px;">
                    <label class="form-label" style="font-weight: 600; font-size: 12px;">
                        Password / App Password SMTP <?= empty($smtp) ? '<span class="text-danger">*</span>' : '<small class="text-muted">(kosongkan jika tidak diubah)</small>' ?>
                    </label>
                    <input type="password" name="password" class="form-control" placeholder="<?= empty($smtp) ? 'Masukkan App Password...' : '•••••••••••• (tersimpan terenkripsi)' ?>" <?= empty($smtp) ? 'required' : '' ?>>
                </div>

                <div class="form-group" style="margin-bottom: 18px;">
                    <label class="form-label" style="font-weight: 600; font-size: 12px;">
                        Email Tujuan Direktur Pengadaan (Tambahan / Cadangan)
                    </label>
                    <input type="text" name="po_recipient_email" class="form-control" value="<?= SecurityHelper::escape($smtp['po_recipient_email'] ?? '') ?>" placeholder="pengadaan@aisbatam.sch.id">
                    <small style="color: #64748b; font-size: 11px;">
                        Boleh diisi lebih dari satu dipisahkan koma. Sistem juga otomatis membaca email dari akun aktif <code>direktur_pengadaan</code>.
                    </small>
                </div>

                <button type="submit" class="btn btn-primary" style="font-weight: 700; width: 100%;">
                    <i class="fa-solid fa-floppy-disk me-1"></i> Simpan Konfigurasi SMTP Deputi
                </button>
            </form>
        </div>
    </div>

    <div>
        <div class="card" style="border: 1px solid #e2e8f0; border-radius: 12px; margin-bottom: 20px;">
            <div class="card-header" style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 16px 20px;">
                <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: #0f172a;">
                    <i class="fa-solid fa-paper-plane text-success me-2"></i> Uji Coba Kirim Email
                </h3>
            </div>
            <div class="card-body" style="padding: 20px;">
                <form method="POST" action="<?= $baseUrl ?>/settings/smtp-deputi/test">
                    <?= $csrfField ?>
                    <input type="hidden" name="deputi_user_id" value="<?= (int)$selectedDeputiId ?>">
                    <div class="form-group" style="margin-bottom: 14px;">
                        <label class="form-label" style="font-weight: 600; font-size: 12px;">Kirim Email Uji Coba Ke <span class="text-danger">*</span></label>
                        <input type="email" name="test_email" class="form-control" placeholder="email.tujuan@domain.com" required>
                    </div>
                    <button type="submit" class="btn btn-outline" style="font-weight: 700; width: 100%;">
                        <i class="fa-solid fa-vial me-1"></i> Tes Kirim Email SMTP Deputi
                    </button>
                </form>
            </div>
        </div>

        <div class="card" style="border: 1px solid #e2e8f0; border-radius: 12px;">
            <div class="card-header" style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 14px 20px;">
                <h3 style="margin: 0; font-size: 14px; font-weight: 700; color: #0f172a;">
                    <i class="fa-solid fa-user-tie text-primary me-2"></i> Akun Direktur Pengadaan Terdaftar
                </h3>
            </div>
            <div class="card-body" style="padding: 16px 20px; font-size: 13px;">
                <?php if (empty($dirPengadaanEmails)): ?>
                    <div style="color: #b45309; background: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; padding: 10px 12px;">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i> Belum ada akun aktif ber-role <code>direktur_pengadaan</code> atau emailnya belum terisi. Silakan isi kolom <strong>Email Tujuan Direktur Pengadaan</strong> di sebelah kiri.
                    </div>
                <?php else: ?>
                    <ul style="margin: 0; padding-left: 18px; color: #334155;">
                        <?php foreach ($dirPengadaanEmails as $dp): ?>
                            <li>
                                <strong><?= SecurityHelper::escape($dp['nama'] ?? '-') ?></strong>:
                                <?= !empty($dp['email']) ? '<code>' . SecurityHelper::escape($dp['email']) . '</code>' : '<span class="text-danger">(email belum diisi)</span>' ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
