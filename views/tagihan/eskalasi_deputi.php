<?php
// views/tagihan/eskalasi_deputi.php
use Core\SecurityHelper;
use Core\CSRF;
use Core\Auth;

$baseUrl = Auth::baseUrl();
?>

<div class="page-header" style="margin-bottom: 24px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px;">
        <div>
            <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px;">
                <span class="badge" style="background: linear-gradient(135deg, #be185d, #9d174d); color: #fff; padding: 4px 10px; border-radius: 6px; font-weight: 600;">Deputi Direktur Pendidikan</span>
                <span style="font-size: 0.8125rem; color: var(--text-muted, #64748b);">Tingkat Yayasan Islam Al Kahfi Batam</span>
            </div>
            <h1 class="page-title" style="margin: 0 0 6px 0; font-size: 1.5rem; display: flex; align-items: center; gap: 10px; font-weight: 700; color: #0f172a;">
                <i class="fa-solid fa-crown" style="color: #be185d;"></i> Eskalasi Penagihan Yayasan &amp; Pemanggilan Deputi (FR 8001C Kop Yayasan)
            </h1>
            <p class="page-subtitle" style="margin: 0; color: var(--text-muted, #64748b); font-size: 0.875rem;">
                Penanganan kasus tunggakan yang dieskalasikan oleh Kepala Sekolah karena orang tua tidak kunjung hadir. Deputi menerbitkan surat pemanggilan resmi ber-Kop Yayasan (FR 8001C) dengan tanda tangan KS &amp; Deputi, serta persetujuan form kesepakatan (FR 8001D).
            </p>
        </div>
    </div>
</div>

<!-- Versi Data Impor Tagihan TU per Unit -->
<div style="background: #fdf2f8; border: 1px solid #fbcfe8; border-left: 4px solid #be185d; border-radius: 8px; padding: 10px 16px; margin-bottom: 18px; font-size: 0.8125rem;">
    <div style="display: flex; align-items: center; gap: 8px; color: #831843; flex-wrap: wrap;">
        <i class="fa-solid fa-clock-rotate-left"></i>
        <strong>Versi Data Impor TU per Unit:</strong>
        <?php if (!empty($importMetaByUnit)): ?>
            <?php foreach ($importMetaByUnit as $uId => $uMeta):
                $uTs = strtotime($uMeta['imported_at']);
            ?>
                <span class="badge" style="background: #fff; color: #831843; border: 1px solid #f9a8d4; font-size: 11px; padding: 4px 8px;">
                    <strong><?= SecurityHelper::escape($uMeta['unit_name'] ?? ('Unit #' . $uId)) ?>:</strong>
                    <?= SecurityHelper::formatTanggalIndo(date('Y-m-d', $uTs)) ?>, <?= date('H:i', $uTs) ?> WIB
                </span>
            <?php endforeach; ?>
        <?php else: ?>
            <span style="color: #64748b;">Belum ada riwayat impor berkas tagihan dari Tata Usaha unit.</span>
        <?php endif; ?>
    </div>
</div>

<!-- Stats Deputi -->
<div class="stats-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div class="card" style="padding: 16px 20px; border-left: 4px solid #be185d; background: #fff; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.06);">
        <div style="font-size: 0.75rem; text-transform: uppercase; color: #64748b; font-weight: 600;">Tagihan Eskalasi ke Yayasan</div>
        <div style="font-size: 1.75rem; font-weight: 700; color: #be185d; margin: 6px 0 2px 0;">
            <?= $pendingCount ?> <span style="font-size: 0.875rem; font-weight: 400; color: #64748b;">Kasus</span>
        </div>
        <div style="font-size: 0.8125rem; color: #be185d; font-weight: 600;">
            Total Nominal: <?= SecurityHelper::formatRupiah($totalNominal) ?>
        </div>
    </div>

    <div class="card" style="padding: 16px 20px; border-left: 4px solid #0f766e; background: #fff; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.06);">
        <div style="font-size: 0.75rem; text-transform: uppercase; color: #64748b; font-weight: 600;">Format Surat Pemanggilan</div>
        <div style="font-size: 1.35rem; font-weight: 700; color: #0f766e; margin: 6px 0 2px 0;">
            FR 8001C (Kop Yayasan)
        </div>
        <div style="font-size: 0.8125rem; color: #64748b;">
            2 Kolom (SPP vs Non-SPP) &bull; TTD KS &amp; Deputi
        </div>
    </div>

    <div class="card" style="padding: 16px 20px; border-left: 4px solid #0284c7; background: #fff; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.06);">
        <div style="font-size: 0.75rem; text-transform: uppercase; color: #64748b; font-weight: 600;">Integrasi Buku Cicilan TU</div>
        <div style="font-size: 1.35rem; font-weight: 700; color: #0284c7; margin: 6px 0 2px 0;">
            FR 8001D Disetujui
        </div>
        <div style="font-size: 0.8125rem; color: #64748b;">
            Otomatis diteruskan ke Akun TU untuk penarikan angsuran
        </div>
    </div>
</div>

<!-- Tabel Eskalasi di Deputi -->
<div class="card" style="background: #fff; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.08); overflow: hidden;">
    <div class="card-header" style="background: #fdf2f8; border-bottom: 1px solid #fce7f3; padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <i class="fa-solid fa-triangle-exclamation" style="color: #be185d;"></i>
            <h3 class="card-title" style="margin: 0; font-size: 1rem; font-weight: 700; color: #831843; margin-right: 8px;">Daftar Eskalasi Yayasan</h3>
            <button type="button" id="tabDeputiActive" class="btn btn-sm" onclick="switchDeputiTab('active')" style="padding: 5px 12px; font-size: 0.78rem; font-weight: 700; border-radius: 6px; background: #be185d; color: #fff; border: 1px solid #be185d;">
                Antrean Aktif (<?= (int)($activeCount ?? 0) ?>)
            </button>
            <button type="button" id="tabDeputiProcessed" class="btn btn-sm" onclick="switchDeputiTab('processed')" style="padding: 5px 12px; font-size: 0.78rem; font-weight: 600; border-radius: 6px; background: #fff; color: #831843; border: 1px solid #f9a8d4;">
                Sudah Pemanggilan &amp; Pertemuan (<?= (int)($processedCount ?? 0) ?>)
            </button>
            <button type="button" id="tabDeputiLunas" class="btn btn-sm" onclick="switchDeputiTab('lunas')" style="padding: 5px 12px; font-size: 0.78rem; font-weight: 600; border-radius: 6px; background: #fff; color: #15803d; border: 1px solid #86efac;">
                <i class="fa-solid fa-circle-check"></i> Arsip Lunas (<?= (int)($lunasCount ?? 0) ?>)
            </button>
        </div>
        <div>
            <input type="text" id="searchTable" class="form-control" placeholder="Cari santri / unit..." style="font-size: 0.8125rem; height: 34px; width: 220px;">
        </div>
    </div>

    <div class="card-body" style="padding: 0;">
        <div style="overflow-x: auto;">
            <table class="table" style="margin-bottom: 0; width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: #f8fafc; border-bottom: 2px solid #e2e8f0; font-size: 0.8125rem; text-transform: uppercase;">
                        <th style="width: 40px; text-align: center; padding: 10px;">No</th>
                        <th style="padding: 10px;">Santri, Unit &amp; Orang Tua</th>
                        <th style="padding: 10px; width: 160px;">Tunggakan SPP</th>
                        <th style="padding: 10px; width: 160px;">Tunggakan Non-SPP</th>
                        <th style="text-align: right; width: 130px; padding: 10px;">Total Tagihan</th>
                        <th style="padding: 10px; width: 180px; text-align: center;">Jadwal Yayasan</th>
                        <th style="text-align: center; width: 240px; padding: 10px;">Aksi Deputi Direktur</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($bills)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 40px; color: #64748b;">
                                <i class="fa-solid fa-shield-halved" style="font-size: 2.5rem; margin-bottom: 10px; display: block; color: #10b981; opacity: 0.6;"></i>
                                Tidak ada kasus tunggakan yang dieskalasi ke tingkat Yayasan saat ini.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($bills as $idx => $b): 
                            $stage = $b['pipeline_stage'];
                            $isScheduled = !empty($b['deputi_schedule_date']);
                            $isProcessed = !empty($b['is_processed']);
                            $isCalled = !empty($b['is_called']);
                            $rowTab = $b['row_tab'] ?? 'active';
                        ?>
                            <tr class="data-row"
                                data-search="<?= strtolower(SecurityHelper::escape($b['student_name'] . ' ' . $b['nis'] . ' ' . $b['unit_name'] . ' ' . ($b['parent_name'] ?? ''))) ?>"
                                data-tab="<?= SecurityHelper::escape($rowTab) ?>"
                                style="border-bottom: 1px solid #f1f5f9; <?= $rowTab !== 'active' ? 'background: #f0fdf4; display: none;' : '' ?>">
                                <td class="row-no" style="text-align: center; color: #64748b; font-size: 0.8125rem; padding: 10px;"><?= $idx + 1 ?></td>
                                
                                <td style="padding: 10px;">
                                    <div style="font-weight: 700; color: #0f172a; font-size: 0.9375rem;">
                                        <?= SecurityHelper::escape($b['student_name']) ?>
                                    </div>
                                    <div style="font-size: 0.75rem; color: #64748b; margin-top: 2px;">
                                        <span class="badge" style="background: #e0f2fe; color: #0369a1; font-size: 11px;"><?= SecurityHelper::escape($b['unit_name']) ?></span> &bull; 
                                        NIS: <?= SecurityHelper::escape($b['nis']) ?>
                                    </div>
                                    <div style="font-size: 0.75rem; color: #334155; margin-top: 2px;">
                                        Orang Tua: <strong><?= SecurityHelper::escape($b['parent_name'] ?: 'Wali') ?></strong> (<?= SecurityHelper::escape($b['parent_phone'] ?: '-') ?>)
                                    </div>
                                    <div style="font-size: 0.72rem; margin-top: 3px; color: <?= !empty($b['parent_email']) ? '#0369a1' : '#94a3b8' ?>;">
                                        <i class="fa-solid fa-envelope"></i>
                                        <?= !empty($b['parent_email']) ? SecurityHelper::escape($b['parent_email']) : 'Email ortu belum diisi' ?>
                                    </div>
                                    <?php
                                        $uMetaRow = $importMetaByUnit[(int)$b['unit_id']] ?? null;
                                        if (!empty($uMetaRow['imported_at'])):
                                            $uTsRow = strtotime($uMetaRow['imported_at']);
                                    ?>
                                        <div style="font-size: 0.7rem; margin-top: 3px; color: #831843;">
                                            <i class="fa-solid fa-clock-rotate-left"></i> Data TU: <?= SecurityHelper::formatTanggalIndo(date('Y-m-d', $uTsRow)) ?>, <?= date('H:i', $uTsRow) ?> WIB
                                        </div>
                                    <?php else: ?>
                                        <div style="font-size: 0.7rem; margin-top: 3px; color: #94a3b8;">
                                            <i class="fa-solid fa-clock-rotate-left"></i> Belum ada impor TU
                                        </div>
                                    <?php endif; ?>
                                    <div style="margin-top: 5px; display: flex; gap: 4px; flex-wrap: wrap; align-items: center;">
                                        <?php if (($b['status'] ?? '') === 'Lunas'): ?>
                                            <span class="badge" style="font-size: 10.5px; background: #dcfce7; color: #15803d; border: 1px solid #86efac;">
                                                <i class="fa-solid fa-circle-check"></i> Sudah Pemanggilan &amp; Pertemuan (Lunas TU)
                                            </span>
                                        <?php elseif ($isProcessed): ?>
                                            <span class="badge" style="font-size: 10.5px; background: #dcfce7; color: #15803d; border: 1px solid #86efac;">
                                                <i class="fa-solid fa-circle-check"></i> Sudah Pemanggilan &amp; Pertemuan
                                            </span>
                                            <?php if ((int)($b['deputi_agreement_count'] ?? 0) > 0): ?>
                                                <span class="badge" style="font-size: 10px; background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0;">
                                                    Kesepakatan FR 8001D
                                                </span>
                                            <?php elseif (!empty($b['has_deputi_signed_doc'])): ?>
                                                <span class="badge" style="font-size: 10px; background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd;">
                                                    Berkas TTD Yayasan
                                                </span>
                                            <?php endif; ?>
                                        <?php elseif ($isCalled): ?>
                                            <span class="badge" style="font-size: 10.5px; background: #fef3c7; color: #b45309; border: 1px solid #fde68a;">
                                                <i class="fa-solid fa-envelope-circle-check"></i> Sudah Dipanggil (Menunggu Pertemuan)
                                            </span>
                                        <?php else: ?>
                                            <span class="badge" style="font-size: 10.5px; background: #fdf2f8; color: #be185d; border: 1px solid #fbcfe8;">
                                                <i class="fa-solid fa-clock"></i> Belum Dipanggil
                                            </span>
                                        <?php endif; ?>

                                        <?php
                                            $emailSent = !empty($b['email_8001c_sent']);
                                            $emailSentAtFmt = !empty($b['email_8001c_sent_at']) ? date('d/m/Y H:i', strtotime($b['email_8001c_sent_at'])) . ' WIB' : '';
                                            $emailSentTo = trim((string)($b['email_8001c_sent_to'] ?? ''));
                                            $emailCount = (int)($b['email_8001c_count'] ?? 0);
                                        ?>
                                        <?php if ($emailSent): ?>
                                            <span class="badge" style="font-size: 10.5px; background: #ecfdf5; color: #047857; border: 1px solid #6ee7b7;" title="Email Yayasan FR 8001C terkirim<?= $emailSentTo !== '' ? ' ke ' . SecurityHelper::escape($emailSentTo) : '' ?><?= $emailSentAtFmt !== '' ? ' pada ' . $emailSentAtFmt : '' ?>">
                                                <i class="fa-solid fa-envelope-circle-check"></i> Email 8001C Terkirim<?= $emailCount > 1 ? ' (' . $emailCount . 'x)' : '' ?><?= $emailSentAtFmt !== '' ? ' &bull; ' . $emailSentAtFmt : '' ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="badge" style="font-size: 10.5px; background: #f8fafc; color: #64748b; border: 1px solid #cbd5e1;" title="Wali murid belum pernah dikirimi email pemanggilan Yayasan FR 8001C oleh Deputi">
                                                <i class="fa-regular fa-envelope"></i> Email 8001C Belum Dikirim
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <td style="padding: 10px; font-family: monospace; font-weight: 600; color: #0369a1; font-size: 0.875rem;">
                                    <?= SecurityHelper::formatRupiah((float)$b['amount_spp']) ?>
                                </td>

                                <td style="padding: 10px; font-family: monospace; font-weight: 600; color: #d97706; font-size: 0.875rem;">
                                    <?= SecurityHelper::formatRupiah((float)$b['amount_non_spp']) ?>
                                </td>

                                <td style="text-align: right; padding: 10px;">
                                    <div style="font-weight: 800; font-family: monospace; font-size: 1rem; color: #be185d;">
                                        <?= SecurityHelper::formatRupiah((float)$b['amount']) ?>
                                    </div>
                                </td>

                                <!-- Jadwal Panggilan Yayasan -->
                                <td style="text-align: center; padding: 10px; font-size: 0.8125rem;">
                                    <?php if ($isScheduled): ?>
                                        <div style="font-weight: 700; color: #be185d;">
                                            <i class="fa-solid fa-calendar-day"></i> <?= SecurityHelper::formatTanggalIndo(date('Y-m-d', strtotime($b['deputi_schedule_date']))) ?>
                                        </div>
                                        <div style="font-size: 0.75rem; color: #475569;">
                                            Pukul <?= date('H:i', strtotime($b['deputi_schedule_date'])) ?> WIB &bull; <?= SecurityHelper::escape($b['deputi_schedule_place'] ?: 'Kantor Yayasan') ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge" style="background: #f1f5f9; color: #64748b; font-size: 11px;">Belum Terjadwal</span>
                                    <?php endif; ?>

                                    <?php if (!empty($b['signed_fr8001c_path']) || !empty($b['signed_fr8001d_path'])): ?>
                                        <div style="margin-top: 6px; display: flex; gap: 4px; justify-content: center; flex-wrap: wrap;">
                                            <?php if (!empty($b['signed_fr8001c_path'])): ?>
                                                <a href="<?= $baseUrl ?>/tagihan/signed-doc/<?= (int)$b['id'] ?>/c" target="_blank" class="badge" style="background: #e0f2fe; color: #0369a1; text-decoration: none; font-size: 10px; border: 1px solid #bae6fd;" title="Lihat Berkas TTD FR 8001C">
                                                    <i class="fa-solid fa-file-pdf"></i> TTD 8001C
                                                </a>
                                            <?php endif; ?>
                                            <?php if (!empty($b['signed_fr8001d_path'])): ?>
                                                <a href="<?= $baseUrl ?>/tagihan/signed-doc/<?= (int)$b['id'] ?>/d" target="_blank" class="badge" style="background: #ede9fe; color: #6d28d9; text-decoration: none; font-size: 10px; border: 1px solid #ddd6fe;" title="Lihat Berkas TTD FR 8001D">
                                                    <i class="fa-solid fa-file-signature"></i> TTD 8001D
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <!-- Aksi Deputi -->
                                <td style="text-align: center; padding: 10px;">
                                    <div style="display: flex; gap: 4px; justify-content: center; flex-wrap: wrap;">
                                        <?php if ($rowTab === 'lunas'): ?>
                                            <a href="<?= $baseUrl ?>/tagihan/cetak-fr8001c-deputi/<?= $b['id'] ?>" target="_blank" class="btn btn-outline btn-sm" style="padding: 4px 8px; font-size: 0.75rem; color: #0f766e; border-color: #0f766e;" title="Lihat / Cetak Surat Pemanggilan FR 8001C (Kop Yayasan)">
                                                <i class="fa-solid fa-print"></i> FR 8001C (Yayasan)
                                            </a>
                                            <a href="<?= $baseUrl ?>/tagihan/cetak-fr8001d-deputi/<?= $b['id'] ?>" target="_blank" class="btn btn-outline btn-sm" style="padding: 4px 8px; font-size: 0.75rem; color: #7c3aed; border-color: #7c3aed;" title="Lihat / Cetak Form Kesepakatan FR 8001D Kop Yayasan">
                                                <i class="fa-solid fa-file-signature"></i> FR 8001D
                                            </a>
                                            <form method="POST" action="<?= $baseUrl ?>/tagihan/archive-escalation" style="display: inline; margin: 0;" onsubmit="return confirm('Hapus <?= SecurityHelper::escape($b['student_name']) ?> dari daftar eskalasi Deputi? Data tagihan lunas &amp; riwayat pembayaran di Tata Usaha tetap aman.');">
                                                <?= CSRF::field() ?>
                                                <input type="hidden" name="bill_id" value="<?= (int)$b['id'] ?>">
                                                <button type="submit" class="btn btn-outline btn-sm" style="padding: 4px 8px; font-size: 0.75rem; color: #dc2626; border-color: #fca5a5;" title="Bersihkan dari daftar eskalasi Deputi (data TU tetap aman)">
                                                    <i class="fa-solid fa-trash-can"></i> Hapus dari Daftar
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <!-- Atur Jadwal Panggilan Yayasan -->
                                            <button type="button" class="btn btn-outline btn-sm" style="padding: 4px 8px; font-size: 0.75rem; color: #be185d; border-color: #be185d;" onclick="openDeputiScheduleModal(<?= $b['id'] ?>, '<?= SecurityHelper::escape($b['student_name']) ?>', '<?= !empty($b['deputi_schedule_date']) ? date('Y-m-d', strtotime($b['deputi_schedule_date'])) : date('Y-m-d', strtotime('+3 days')) ?>', '<?= !empty($b['deputi_schedule_date']) ? date('H:i', strtotime($b['deputi_schedule_date'])) : '10:00' ?>', '<?= SecurityHelper::escape($b['deputi_schedule_place'] ?: 'Ruang Rapat Divisi Pendidikan Yayasan Al-Kahfi') ?>')" title="Atur Jadwal Pemanggilan Yayasan">
                                                <i class="fa-solid fa-calendar-plus"></i> Set Jadwal
                                            </button>

                                            <!-- Cetak Surat FR 8001C Kop Yayasan -->
                                            <a href="<?= $baseUrl ?>/tagihan/cetak-fr8001c-deputi/<?= $b['id'] ?>" target="_blank" class="btn btn-outline btn-sm" style="padding: 4px 8px; font-size: 0.75rem; color: #0f766e; border-color: #0f766e;" title="Cetak Surat Pemanggilan FR 8001C (Kop Yayasan & TTD KS-Deputi)">
                                                <i class="fa-solid fa-print"></i> FR 8001C (Yayasan)
                                            </a>

                                            <!-- Cetak Form FR 8001D Kop Yayasan -->
                                            <a href="<?= $baseUrl ?>/tagihan/cetak-fr8001d-deputi/<?= $b['id'] ?>" target="_blank" class="btn btn-outline btn-sm" style="padding: 4px 8px; font-size: 0.75rem; color: #7c3aed; border-color: #7c3aed;" title="Cetak Form Kesepakatan FR 8001D Kop Yayasan">
                                                <i class="fa-solid fa-file-signature"></i> FR 8001D
                                            </a>

                                            <!-- Kirim Email Resmi Yayasan (Lampiran PDF FR 8001C) -->
                                            <button type="button" class="btn btn-outline btn-sm"
                                                    style="padding: 4px 8px; font-size: 0.75rem; <?= $emailSent ? 'background: #f0fdf4; color: #15803d; border-color: #86efac; font-weight: 600;' : 'color: #0369a1; border-color: #0369a1;' ?>"
                                                    data-bill-id="<?= (int)$b['id'] ?>"
                                                    data-student-name="<?= SecurityHelper::escape($b['student_name']) ?>"
                                                    data-unit-name="<?= SecurityHelper::escape($b['unit_name']) ?>"
                                                    data-parent-email="<?= SecurityHelper::escape($b['parent_email'] ?? '') ?>"
                                                    data-email-sent="<?= $emailSent ? '1' : '0' ?>"
                                                    data-email-sent-at="<?= SecurityHelper::escape($emailSentAtFmt) ?>"
                                                    data-email-sent-to="<?= SecurityHelper::escape($emailSentTo) ?>"
                                                    data-email-count="<?= $emailCount ?>"
                                                    onclick="openEmailDeputiModal(this)"
                                                    title="<?= $emailSent ? 'PERHATIAN: Email Yayasan FR 8001C sudah dikirim (' . SecurityHelper::escape($emailSentAtFmt) . '). Klik hanya jika perlu mengirim ulang.' : 'Kirim Surat Pemanggilan Yayasan FR 8001C via Email dengan Lampiran PDF' ?>">
                                                <i class="fa-solid <?= $emailSent ? 'fa-envelope-circle-check' : 'fa-paper-plane' ?>"></i> <?= $emailSent ? 'Email Terkirim' : 'Kirim Email 8001C' ?>
                                            </button>

                                            <!-- Setujui Kesepakatan FR 8001D Saat Ortu Hadir -->
                                            <button type="button" class="btn btn-primary btn-sm" style="padding: 4px 8px; font-size: 0.75rem; background: #059669; border-color: #059669; font-weight: 600;" onclick="openDeputiKesepakatanModal(<?= $b['id'] ?>, <?= $b['student_id'] ?>, <?= $b['unit_id'] ?>, '<?= SecurityHelper::escape($b['student_name']) ?>', '<?= SecurityHelper::escape($b['unit_name']) ?>', '<?= SecurityHelper::escape($b['parent_name'] ?? '') ?>', '<?= SecurityHelper::escape($b['nik'] ?? '') ?>', '<?= SecurityHelper::escape($b['parent_phone'] ?? '') ?>', '<?= SecurityHelper::escape($b['alamat'] ?? '') ?>', <?= (float)$b['amount'] ?>)" title="Setujui Kesepakatan FR 8001D & Masukkan ke Buku Cicilan TU">
                                                <i class="fa-solid fa-handshake"></i> Kesepakatan
                                            </button>

                                            <!-- Upload Berkas TTD Orang Tua FR 8001C / FR 8001D (Penyelesaian dilakukan oleh TU) -->
                                            <button type="button" class="btn btn-outline btn-sm" style="padding: 4px 8px; font-size: 0.75rem; color: #0284c7; border-color: #0284c7;"
                                                    data-bill-id="<?= (int)$b['id'] ?>"
                                                    data-student-name="<?= SecurityHelper::escape($b['student_name']) ?>"
                                                    onclick="openUploadBerkasDeputiModal(this)"
                                                    title="Upload Berkas Scan TTD Orang Tua (FR 8001C / FR 8001D)">
                                                <i class="fa-solid fa-cloud-arrow-up"></i> Upload Berkas
                                            </button>

                                            <?php if ($rowTab === 'processed'): ?>
                                                <form method="POST" action="<?= $baseUrl ?>/tagihan/archive-escalation" style="display: inline; margin: 0;" onsubmit="return confirm('Hapus <?= SecurityHelper::escape($b['student_name']) ?> dari daftar eskalasi Deputi? Data tagihan &amp; riwayat di Tata Usaha tetap aman.');">
                                                    <?= CSRF::field() ?>
                                                    <input type="hidden" name="bill_id" value="<?= (int)$b['id'] ?>">
                                                    <button type="submit" class="btn btn-outline btn-sm" style="padding: 4px 8px; font-size: 0.75rem; color: #dc2626; border-color: #fca5a5;" title="Bersihkan dari daftar eskalasi Deputi">
                                                        <i class="fa-solid fa-trash-can"></i> Hapus dari Daftar
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="emptyFilteredRowDeputi" style="display: none;">
                            <td colspan="7" style="text-align: center; padding: 36px 20px; color: #64748b; font-size: 0.875rem;">
                                <i class="fa-solid fa-circle-check" style="font-size: 2rem; margin-bottom: 8px; display: block; color: #10b981; opacity: 0.75;"></i>
                                <span id="emptyFilteredMsgDeputi">Tidak ada data pada tab ini.</span>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Jadwal Pemanggilan Yayasan -->
<div id="modalDeputiSchedule" class="modal-backdrop" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); z-index: 9999; align-items: center; justify-content: center; backdrop-filter: blur(2px);">
    <div style="background: #fff; width: 100%; max-width: 480px; border-radius: 8px; box-shadow: 0 10px 25px rgba(0,0,0,0.15); overflow: hidden; margin: 20px;">
        <div style="background: #fdf2f8; border-bottom: 1px solid #fce7f3; padding: 16px 20px; display: flex; justify-content: space-between; align-items: center;">
            <h4 style="margin: 0; font-size: 1rem; font-weight: 700; color: #be185d; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-calendar-check"></i> Jadwal Pemanggilan Yayasan (FR 8001C)
            </h4>
            <button type="button" onclick="closeDeputiScheduleModal()" style="background: none; border: none; font-size: 1.25rem; cursor: pointer; color: #94a3b8;">&times;</button>
        </div>
        <form action="<?= $baseUrl ?>/tagihan/deputi/schedule" method="POST">
            <?= CSRF::field() ?>
            <input type="hidden" name="bill_id" id="deputiSchedBillId" value="">
            <div style="padding: 20px;">
                <div style="font-size: 0.875rem; margin-bottom: 14px; color: #334155;">
                    Santri: <strong id="deputiSchedStudentName">-</strong>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px;">
                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600; font-size: 0.8125rem;">Hari &amp; Tanggal Pertemuan <span style="color: #ef4444;">*</span></label>
                        <input type="date" name="schedule_date" id="deputiSchedDate" class="form-control" required style="font-size: 0.8125rem;">
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600; font-size: 0.8125rem;">Pukul / Waktu <span style="color: #ef4444;">*</span></label>
                        <input type="time" name="schedule_time" id="deputiSchedTime" class="form-control" required style="font-size: 0.8125rem;">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" style="font-weight: 600; font-size: 0.8125rem;">Tempat / Ruangan di Yayasan <span style="color: #ef4444;">*</span></label>
                    <input type="text" name="schedule_place" id="deputiSchedPlace" class="form-control" value="Ruang Rapat Direktorat Pendidikan Yayasan Al-Kahfi" required style="font-size: 0.8125rem;">
                </div>
            </div>
            <div style="background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 12px 20px; display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" class="btn btn-outline" onclick="closeDeputiScheduleModal()">Batal</button>
                <button type="submit" class="btn btn-primary" style="background: #be185d; border-color: #be185d; font-weight: 600;">
                    <i class="fa-solid fa-save" style="margin-right: 6px;"></i> Simpan Jadwal Yayasan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Kesepakatan Tingkat Yayasan (FR 8001D) -->
<div id="modalDeputiKesepakatan" class="modal-backdrop" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); z-index: 9999; align-items: center; justify-content: center; backdrop-filter: blur(2px);">
    <div style="background: #fff; width: 100%; max-width: 580px; border-radius: 8px; box-shadow: 0 10px 25px rgba(0,0,0,0.15); overflow: hidden; margin: 20px; max-height: 90vh; display: flex; flex-direction: column;">
        <div style="background: #ecfdf5; border-bottom: 1px solid #a7f3d0; padding: 16px 20px; display: flex; justify-content: space-between; align-items: center;">
            <h4 style="margin: 0; font-size: 1rem; font-weight: 700; color: #047857; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-file-signature"></i> Kesepakatan Pembayaran Yayasan (FR 8001D)
            </h4>
            <button type="button" onclick="closeDeputiKesepakatanModal()" style="background: none; border: none; font-size: 1.25rem; cursor: pointer; color: #94a3b8;">&times;</button>
        </div>
        <form action="<?= $baseUrl ?>/tagihan/approve-kesepakatan-fr8001d" method="POST" style="overflow-y: auto;">
            <?= CSRF::field() ?>
            <input type="hidden" name="bill_id" id="deputiKesepakatanBillId" value="">
            <input type="hidden" name="student_id" id="deputiKesepakatanStudentId" value="">
            <input type="hidden" name="unit_id" id="deputiKesepakatanUnitId" value="">

            <div style="padding: 20px;">
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 14px; margin-bottom: 14px;">
                    <div style="font-size: 0.8125rem; color: #475569;">Santri: <strong id="deputiKesepakatanStudentName" style="color: #0f172a;">-</strong> (<span id="deputiKesepakatanUnitName">-</span>)</div>
                    <div style="font-size: 0.875rem; color: #b91c1c; font-weight: 700; margin-top: 4px;">
                        Total Tunggakan: <span id="deputiKesepakatanDisplayDebt">Rp 0</span>
                    </div>
                </div>

                <div style="font-weight: 700; font-size: 0.875rem; color: #0f172a; margin-bottom: 8px;">Data Orang Tua / Wali:</div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 10px;">
                    <div class="form-group">
                        <label class="form-label" style="font-size: 0.8125rem; font-weight: 600;">Nama Orang Tua <span style="color: #ef4444;">*</span></label>
                        <input type="text" name="parent_name" id="deputiKesepakatanParentName" class="form-control" required style="font-size: 0.8125rem;">
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="font-size: 0.8125rem; font-weight: 600;">No. KTP / NIK</label>
                        <input type="text" name="parent_ktp" id="deputiKesepakatanParentKtp" class="form-control" style="font-size: 0.8125rem;">
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 14px;">
                    <div class="form-group">
                        <label class="form-label" style="font-size: 0.8125rem; font-weight: 600;">No. HP / WA</label>
                        <input type="text" name="parent_phone" id="deputiKesepakatanParentPhone" class="form-control" style="font-size: 0.8125rem;">
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="font-size: 0.8125rem; font-weight: 600;">Alamat Lengkap</label>
                        <input type="text" name="parent_address" id="deputiKesepakatanParentAddress" class="form-control" style="font-size: 0.8125rem;">
                    </div>
                </div>

                <div style="font-weight: 700; font-size: 0.875rem; color: #0f172a; margin-bottom: 8px;">Skema Kesepakatan FR 8001D:</div>
                <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; padding: 12px; margin-bottom: 14px;">
                    <div style="margin-bottom: 10px;">
                        <label style="display: flex; align-items: center; gap: 8px; font-weight: 600; font-size: 0.8125rem; cursor: pointer;">
                            <input type="radio" name="scheme_type" value="lunas_tanggal" checked onclick="toggleDeputiScheme()">
                            <strong>A. Membayar lunas pada tanggal</strong>
                        </label>
                        <div id="deputiBoxSchemeA" style="margin-top: 6px; margin-left: 24px;">
                            <input type="date" name="scheme_lunas_date" class="form-control" value="<?= date('Y-m-d', strtotime('+10 days')) ?>" style="font-size: 0.8125rem; width: 200px;">
                        </div>
                    </div>

                    <div style="margin-bottom: 10px;">
                        <label style="display: flex; align-items: center; gap: 8px; font-weight: 600; font-size: 0.8125rem; cursor: pointer;">
                            <input type="radio" name="scheme_type" value="cicil_bulan" onclick="toggleDeputiScheme()">
                            <strong>B. Dicicil selama ... bulan terhitung mulai tanggal</strong>
                        </label>
                        <div id="deputiBoxSchemeB" style="display: none; margin-top: 6px; margin-left: 24px; gap: 8px; flex-wrap: wrap;">
                            <input type="number" name="scheme_months" placeholder="Jml Bulan (misal 4)" min="1" max="36" class="form-control" style="font-size: 0.8125rem; width: 140px;">
                            <input type="date" name="scheme_start_date" class="form-control" value="<?= date('Y-m-d') ?>" style="font-size: 0.8125rem; width: 180px;">
                        </div>
                    </div>

                    <div>
                        <label style="display: flex; align-items: center; gap: 8px; font-weight: 600; font-size: 0.8125rem; cursor: pointer;">
                            <input type="radio" name="scheme_type" value="cicil_nominal" onclick="toggleDeputiScheme()">
                            <strong>C. Dicicil dengan minimal Rp ... /bulan sampai tanggal</strong>
                        </label>
                        <div id="deputiBoxSchemeC" style="display: none; margin-top: 6px; margin-left: 24px; gap: 8px; flex-wrap: wrap;">
                            <input type="text" name="scheme_min_monthly" placeholder="Minimal Rp / Bulan" class="form-control" style="font-size: 0.8125rem; width: 170px;">
                            <input type="date" name="scheme_end_date" class="form-control" value="<?= date('Y-m-d', strtotime('+4 months')) ?>" style="font-size: 0.8125rem; width: 180px;">
                        </div>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 10px;">
                    <label class="form-label" style="font-size: 0.8125rem; font-weight: 600;">Nominal Total Disepakati (Rp) <span style="color: #ef4444;">*</span></label>
                    <input type="text" name="total_debt" id="deputiKesepakatanTotalDebt" class="form-control" required style="font-size: 0.875rem; font-weight: 700;">
                </div>

                <div class="form-group">
                    <label class="form-label" style="font-size: 0.8125rem; font-weight: 600;">Catatan Kesepakatan di Yayasan</label>
                    <textarea name="agreement_notes" class="form-control" rows="2" style="font-size: 0.8125rem;">Orang tua telah hadir memenuhi panggilan di Kantor Yayasan dan menyepakati skema penyelesaian FR 8001D di hadapan Deputi Direktur Pendidikan.</textarea>
                </div>
            </div>

            <div style="background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 12px 20px; display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" class="btn btn-outline" onclick="closeDeputiKesepakatanModal()">Batal</button>
                <button type="submit" class="btn btn-primary" style="background: #059669; border-color: #059669; font-weight: 700;">
                    <i class="fa-solid fa-check-double" style="margin-right: 6px;"></i> Setujui Kesepakatan (Masuk ke TU)
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Upload Berkas TTD di Deputi (Tanpa Menandai Selesai Tagihan) -->
<div id="modalUploadBerkasDeputi" class="modal-backdrop" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); z-index: 9999; align-items: center; justify-content: center; backdrop-filter: blur(2px);">
    <div style="background: #fff; width: 100%; max-width: 500px; border-radius: 8px; box-shadow: 0 10px 25px rgba(0,0,0,0.15); overflow: hidden; margin: 20px;">
        <div style="background: #f0f9ff; border-bottom: 1px solid #bae6fd; padding: 16px 20px; display: flex; justify-content: space-between; align-items: center;">
            <h4 style="margin: 0; font-size: 1rem; font-weight: 700; color: #0369a1; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-cloud-arrow-up"></i> Upload Berkas TTD Penagihan (Tingkat Yayasan)
            </h4>
            <button type="button" onclick="closeUploadBerkasDeputiModal()" style="background: none; border: none; font-size: 1.25rem; cursor: pointer; color: #94a3b8;">&times;</button>
        </div>
        <form action="<?= $baseUrl ?>/tagihan/upload-signed-doc" method="POST" enctype="multipart/form-data">
            <?= CSRF::field() ?>
            <input type="hidden" name="bill_id" id="uploadBerkasDeputiBillId" value="">
            <div style="padding: 20px;">
                <p style="font-size: 0.875rem; color: #334155; margin-top: 0; line-height: 1.5;">
                    Unggah berkas scan dokumen pemanggilan / kesepakatan bertanda tangan orang tua untuk santri <strong id="uploadBerkasDeputiStudentName">-</strong>. Penyelesaian dan pelunasan status tagihan tetap dilakukan oleh <strong>Tata Usaha (TU)</strong>.
                </p>

                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px; margin-bottom: 14px;">
                    <div style="font-size: 0.8125rem; font-weight: 700; color: #0f172a; margin-bottom: 6px;">
                        <i class="fa-solid fa-file-signature" style="color: #0284c7;"></i> Pilih Dokumen Bertanda Tangan
                    </div>
                    <div style="font-size: 0.75rem; color: #64748b; margin-bottom: 12px;">
                        File yang diunggah dapat dilihat dan diunduh kembali sewaktu-waktu oleh pihak sekolah maupun yayasan (Format: PDF/JPG/PNG, max 5MB).
                    </div>

                    <div class="form-group" style="margin-bottom: 10px;">
                        <label class="form-label" style="font-size: 0.8125rem; font-weight: 600;">Form FR 8001C Kop Yayasan (TTD Orang Tua):</label>
                        <input type="file" name="signed_fr8001c" id="uploadBerkasDeputiFileC" class="form-control" accept=".pdf,.jpg,.jpeg,.png" style="font-size: 0.8125rem;">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label class="form-label" style="font-size: 0.8125rem; font-weight: 600;">Form FR 8001D (Kesepakatan TTD Orang Tua):</label>
                        <input type="file" name="signed_fr8001d" id="uploadBerkasDeputiFileD" class="form-control" accept=".pdf,.jpg,.jpeg,.png" style="font-size: 0.8125rem;">
                    </div>
                </div>
            </div>
            <div style="background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 12px 20px; display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" class="btn btn-outline" onclick="closeUploadBerkasDeputiModal()">Batal</button>
                <button type="submit" class="btn btn-primary" style="background: #0284c7; border-color: #0284c7; font-weight: 600;">
                    <i class="fa-solid fa-cloud-arrow-up" style="margin-right: 6px;"></i> Upload Berkas
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Kirim Email Yayasan FR 8001C (Lampiran PDF) -->
<div id="modalKirimEmailDeputi" class="modal-backdrop" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); z-index: 9999; align-items: center; justify-content: center; backdrop-filter: blur(2px);">
    <div style="background: #fff; width: 100%; max-width: 500px; border-radius: 8px; box-shadow: 0 10px 25px rgba(0,0,0,0.15); overflow: hidden; margin: 20px;">
        <div style="background: #f0f9ff; border-bottom: 1px solid #bae6fd; padding: 16px 20px; display: flex; justify-content: space-between; align-items: center;">
            <h4 style="margin: 0; font-size: 1rem; font-weight: 700; color: #0369a1; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-paper-plane"></i> Kirim Surat Pemanggilan Yayasan FR 8001C via Email
            </h4>
            <button type="button" onclick="closeEmailDeputiModal()" style="background: none; border: none; font-size: 1.25rem; cursor: pointer; color: #94a3b8;">&times;</button>
        </div>
        <form action="<?= $baseUrl ?>/tagihan/deputi/kirim-email" method="POST">
            <?= CSRF::field() ?>
            <input type="hidden" name="bill_id" id="emailDeputiBillId" value="">
            <div style="padding: 20px;">
                <div style="font-size: 0.875rem; margin-bottom: 14px; color: #334155;">
                    Santri: <strong id="emailDeputiStudentName">-</strong> (<span id="emailDeputiUnitName">-</span>)
                </div>
                <div id="emailDeputiAlreadySentWarn" style="display: none; background: #fffbeb; border: 1px solid #fcd34d; border-left: 4px solid #d97706; border-radius: 6px; padding: 10px 12px; margin-bottom: 12px; font-size: 0.8125rem; color: #92400e; line-height: 1.45;">
                    <div style="font-weight: 700; margin-bottom: 2px;">
                        <i class="fa-solid fa-triangle-exclamation"></i> Email Yayasan FR 8001C Sudah Pernah Dikirim!
                    </div>
                    <div id="emailDeputiAlreadySentDetail"></div>
                    <div style="margin-top: 4px; font-size: 0.75rem; color: #b45309;">
                        Hindari pengiriman ulang jika tidak diperlukan agar wali murid tidak menerima penagihan bertubi-tubi.
                    </div>
                </div>
                <div style="background: #fdf2f8; border: 1px solid #fbcfe8; border-radius: 6px; padding: 8px 12px; margin-bottom: 12px; font-size: 0.8125rem; color: #831843;">
                    <i class="fa-solid fa-file-pdf" style="margin-right: 6px;"></i>
                    Lampiran otomatis: <strong>Surat Pemanggilan Yayasan (FR 8001C - PDF)</strong>
                </div>
                <div class="form-group" style="margin-bottom: 12px;">
                    <label class="form-label" style="font-weight: 600; font-size: 0.8125rem;">Email Orang Tua / Wali <span style="color: #ef4444;">*</span></label>
                    <input type="email" name="target_email" id="emailDeputiTargetEmail" class="form-control" required placeholder="contoh@email.com" style="font-size: 0.8125rem;">
                </div>
                <div class="form-group">
                    <label class="form-label" style="font-weight: 600; font-size: 0.8125rem;">Catatan Tambahan (Opsional)</label>
                    <textarea name="extra_note" id="emailDeputiNote" rows="2" class="form-control" placeholder="Pesan pengantar tambahan dari Direktorat Pendidikan..." style="font-size: 0.8125rem;"></textarea>
                </div>
            </div>
            <div style="background: #f8fafc; border-top: 1px solid #e2e8f0; padding: 12px 20px; display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" class="btn btn-outline" onclick="closeEmailDeputiModal()">Batal</button>
                <button type="submit" id="btnSubmitEmailDeputi" class="btn btn-primary" style="background: #0369a1; border-color: #0369a1; font-weight: 600;">
                    <i class="fa-solid fa-paper-plane" style="margin-right: 6px;"></i> Kirim Email FR 8001C (PDF)
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openUploadBerkasDeputiModal(btn) {
    document.getElementById('uploadBerkasDeputiBillId').value = btn.getAttribute('data-bill-id') || '';
    document.getElementById('uploadBerkasDeputiStudentName').innerText = btn.getAttribute('data-student-name') || '-';
    var fileC = document.getElementById('uploadBerkasDeputiFileC');
    var fileD = document.getElementById('uploadBerkasDeputiFileD');
    if (fileC) fileC.value = '';
    if (fileD) fileD.value = '';
    document.getElementById('modalUploadBerkasDeputi').style.display = 'flex';
}
function closeUploadBerkasDeputiModal() {
    document.getElementById('modalUploadBerkasDeputi').style.display = 'none';
}
let currentDeputiTab = 'active';

function switchDeputiTab(tab) {
    currentDeputiTab = tab;
    const tabs = {
        active:    { el: document.getElementById('tabDeputiActive'),    bg: '#be185d', border: '#be185d', color: '#fff', offColor: '#be185d' },
        processed: { el: document.getElementById('tabDeputiProcessed'), bg: '#0284c7', border: '#0284c7', color: '#fff', offColor: '#831843' },
        lunas:     { el: document.getElementById('tabDeputiLunas'),     bg: '#15803d', border: '#15803d', color: '#fff', offColor: '#15803d' }
    };
    Object.keys(tabs).forEach(function(k) {
        const t = tabs[k];
        if (!t.el) return;
        if (k === tab) {
            t.el.style.background = t.bg;
            t.el.style.color = t.color;
            t.el.style.borderColor = t.border;
            t.el.style.fontWeight = '700';
        } else {
            t.el.style.background = '#fff';
            t.el.style.color = t.offColor;
            t.el.style.borderColor = (k === 'lunas') ? '#86efac' : '#f9a8d4';
            t.el.style.fontWeight = '600';
        }
    });
    applyDeputiFilters();
}

function applyDeputiFilters() {
    const searchInput = document.getElementById('searchTable');
    const emptyRow = document.getElementById('emptyFilteredRowDeputi');
    const emptyMsg = document.getElementById('emptyFilteredMsgDeputi');
    const query = searchInput ? (searchInput.value || '').toLowerCase() : '';

    let visibleNo = 1;
    document.querySelectorAll('tr.data-row').forEach(function(row) {
        const search = row.getAttribute('data-search') || '';
        const rowTab = row.getAttribute('data-tab') || 'active';
        const visible = search.includes(query) && (rowTab === currentDeputiTab);
        row.style.display = visible ? '' : 'none';
        if (visible) {
            const noCell = row.querySelector('.row-no');
            if (noCell) noCell.innerText = visibleNo++;
        }
    });

    if (emptyRow) {
        if (visibleNo === 1) {
            if (emptyMsg) {
                if (currentDeputiTab === 'active') {
                    emptyMsg.innerText = 'Tidak ada kasus eskalasi aktif yang perlu ditindaklanjuti saat ini.';
                } else if (currentDeputiTab === 'processed') {
                    emptyMsg.innerText = 'Belum ada siswa pada tab Sudah Pemanggilan & Pertemuan (Belum Lunas).';
                } else {
                    emptyMsg.innerText = 'Belum ada arsip siswa yang berstatus Lunas TU.';
                }
            }
            emptyRow.style.display = '';
        } else {
            emptyRow.style.display = 'none';
        }
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('searchTable');
    if (searchInput) {
        searchInput.addEventListener('input', applyDeputiFilters);
    }
    applyDeputiFilters();
});

function openDeputiScheduleModal(billId, studentName, defDate, defTime, defPlace) {
    document.getElementById('deputiSchedBillId').value = billId;
    document.getElementById('deputiSchedStudentName').innerText = studentName;
    document.getElementById('deputiSchedDate').value = defDate;
    document.getElementById('deputiSchedTime').value = defTime;
    document.getElementById('deputiSchedPlace').value = defPlace;
    document.getElementById('modalDeputiSchedule').style.display = 'flex';
}
function closeDeputiScheduleModal() {
    document.getElementById('modalDeputiSchedule').style.display = 'none';
}

function openDeputiKesepakatanModal(billId, studentId, unitId, studentName, unitName, parentName, parentKtp, parentPhone, parentAddress, amount) {
    document.getElementById('deputiKesepakatanBillId').value = billId;
    document.getElementById('deputiKesepakatanStudentId').value = studentId;
    document.getElementById('deputiKesepakatanUnitId').value = unitId;
    document.getElementById('deputiKesepakatanStudentName').innerText = studentName;
    document.getElementById('deputiKesepakatanUnitName').innerText = unitName;
    document.getElementById('deputiKesepakatanParentName').value = parentName || '';
    document.getElementById('deputiKesepakatanParentKtp').value = parentKtp || '';
    document.getElementById('deputiKesepakatanParentPhone').value = parentPhone || '';
    document.getElementById('deputiKesepakatanParentAddress').value = parentAddress || '';
    document.getElementById('deputiKesepakatanTotalDebt').value = amount;
    document.getElementById('deputiKesepakatanDisplayDebt').innerText = 'Rp ' + amount.toLocaleString('id-ID');
    document.getElementById('modalDeputiKesepakatan').style.display = 'flex';
}
function closeDeputiKesepakatanModal() {
    document.getElementById('modalDeputiKesepakatan').style.display = 'none';
}

function toggleDeputiScheme() {
    const type = document.querySelector('input[name="scheme_type"]:checked').value;
    document.getElementById('deputiBoxSchemeA').style.display = (type === 'lunas_tanggal') ? 'block' : 'none';
    document.getElementById('deputiBoxSchemeB').style.display = (type === 'cicil_bulan') ? 'flex' : 'none';
    document.getElementById('deputiBoxSchemeC').style.display = (type === 'cicil_nominal') ? 'flex' : 'none';
}
function openEmailDeputiModal(btn) {
    document.getElementById('emailDeputiBillId').value = btn.getAttribute('data-bill-id') || '';
    document.getElementById('emailDeputiStudentName').innerText = btn.getAttribute('data-student-name') || '-';
    document.getElementById('emailDeputiUnitName').innerText = btn.getAttribute('data-unit-name') || '-';
    document.getElementById('emailDeputiTargetEmail').value = btn.getAttribute('data-parent-email') || '';
    document.getElementById('emailDeputiNote').value = '';

    const isSent = btn.getAttribute('data-email-sent') === '1';
    const sentAt = btn.getAttribute('data-email-sent-at') || '';
    const sentTo = btn.getAttribute('data-email-sent-to') || '';
    const sentCount = parseInt(btn.getAttribute('data-email-count') || '0', 10);
    const warnBox = document.getElementById('emailDeputiAlreadySentWarn');
    const warnDetail = document.getElementById('emailDeputiAlreadySentDetail');
    const submitBtn = document.getElementById('btnSubmitEmailDeputi');

    if (warnBox && warnDetail) {
        if (isSent) {
            let parts = [];
            if (sentTo) parts.push('Tujuan: ' + sentTo);
            if (sentAt) parts.push('Waktu: ' + sentAt);
            if (sentCount > 0) parts.push('Total terkirim: ' + sentCount + 'x');
            warnDetail.innerText = parts.join(' • ');
            warnBox.style.display = 'block';
        } else {
            warnDetail.innerText = '';
            warnBox.style.display = 'none';
        }
    }
    if (submitBtn) {
        if (isSent) {
            submitBtn.style.background = '#d97706';
            submitBtn.style.borderColor = '#d97706';
            submitBtn.innerHTML = '<i class="fa-solid fa-rotate-right" style="margin-right: 6px;"></i> Kirim Ulang Email FR 8001C (PDF)';
        } else {
            submitBtn.style.background = '#0369a1';
            submitBtn.style.borderColor = '#0369a1';
            submitBtn.innerHTML = '<i class="fa-solid fa-paper-plane" style="margin-right: 6px;"></i> Kirim Email FR 8001C (PDF)';
        }
    }

    document.getElementById('modalKirimEmailDeputi').style.display = 'flex';
}
function closeEmailDeputiModal() {
    document.getElementById('modalKirimEmailDeputi').style.display = 'none';
}
</script>
