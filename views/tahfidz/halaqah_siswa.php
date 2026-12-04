<?php
// views/tahfidz/halaqah_siswa.php
use Core\SecurityHelper;
use Core\CSRF;
use Core\Auth;

$baseUrl = Auth::baseUrl();
$classes = $classes ?? [];
$totalHalaqah = count($halaqahs);
$totalSantriHalaqah = array_sum(array_column($halaqahs, 'member_count'));
$totalBelumHalaqah = count($unassignedStudents);
$totalTutor = count($tutors);
?>

<style>
.hq-view-switch {
    display: inline-flex;
    background: var(--bg-subtle, #f1f5f9);
    padding: 3px;
    border-radius: 10px;
    border: 1px solid var(--border-color, #e2e8f0);
    gap: 3px;
}
.hq-view-switch button {
    border: none;
    background: transparent;
    padding: 6px 12px;
    border-radius: 8px;
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--text-muted, #64748b);
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.hq-view-switch button.active {
    background: #ffffff;
    color: #0f766e;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08);
}
.hq-workspace {
    display: grid;
    grid-template-columns: 330px 1fr;
    gap: 18px;
    align-items: start;
}
@media (max-width: 992px) {
    .hq-workspace {
        grid-template-columns: 1fr;
    }
}
.hq-bank {
    position: sticky;
    top: 14px;
    background: #ffffff;
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
}
@media (max-width: 992px) {
    .hq-bank { position: static; }
}
.hq-bank-list {
    max-height: 58vh;
    overflow-y: auto;
    padding: 10px;
    display: flex;
    flex-direction: column;
    gap: 7px;
}
.hq-student-card {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 10px;
    border: 1px solid #e2e8f0;
    border-radius: 9px;
    background: #ffffff;
    cursor: grab;
    user-select: none;
    transition: all 0.12s ease;
}
.hq-student-card:hover {
    border-color: #0d9488;
    box-shadow: 0 2px 8px rgba(13, 148, 136, 0.12);
}
.hq-student-card.dragging { opacity: 0.45; }
.hq-student-card.no-class {
    background: #f8fafc;
    cursor: not-allowed;
    opacity: 0.72;
}
.hq-cards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
    gap: 14px;
}
.hq-board-card {
    background: #ffffff;
    border: 1.5px solid #e2e8f0;
    border-radius: 12px;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    transition: all 0.15s ease;
}
.hq-board-card.drop-valid-glow {
    border-color: #10b981;
    box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.14);
}
.hq-board-card.drop-over {
    border-color: #0d9488;
    background: #f0fdfa;
    box-shadow: 0 0 0 4px rgba(13, 148, 136, 0.22);
}
.hq-board-card.drop-invalid-dim {
    opacity: 0.45;
}
.hq-member-chip {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 7px 10px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #ffffff;
    cursor: grab;
    font-size: 0.82rem;
}
.hq-member-chip:hover {
    border-color: #0d9488;
}
.hq-toast {
    position: fixed;
    right: 22px;
    bottom: 22px;
    z-index: 9999;
    background: #0f172a;
    color: #ffffff;
    padding: 12px 16px;
    border-radius: 12px;
    box-shadow: 0 10px 25px rgba(15, 23, 42, 0.25);
    display: none;
    align-items: center;
    gap: 12px;
    max-width: 440px;
    font-size: 0.85rem;
}
.hq-toast.show { display: flex; }
.hq-toast.error { background: #991b1b; }
</style>

<div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
    <div>
        <h1 class="page-title">Kelola Halaqah Tahfidz Santri</h1>
        <div class="page-subtitle">1 Halaqah terikat ketat pada 1 Kelas dengan nama otomatis <strong>Kelas - Guru Pengampu</strong>.</div>
    </div>
    <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
        <div class="hq-view-switch">
            <button type="button" id="btnHqBoard" class="active" onclick="setHqViewMode('board')">
                <i class="fa-solid fa-table-columns"></i> Papan Drag &amp; Drop
            </button>
            <button type="button" id="btnHqClassic" onclick="setHqViewMode('classic')">
                <i class="fa-solid fa-table-list"></i> Tampilan Klasik
            </button>
        </div>
        <a href="<?= $baseUrl ?>/tahfidz/halaqah-guru" class="btn btn-outline">
            <i class="fa-solid fa-chalkboard-user"></i> Halaqah Guru
        </a>
        <a href="<?= $baseUrl ?>/tahfidz/rekap-siswa" class="btn btn-outline">
            <i class="fa-solid fa-chart-pie"></i> Rekap Capaian
        </a>
    </div>
</div>

<!-- Stats Grid -->
<div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); margin-bottom: 20px;">
    <div class="stat-card">
        <div class="stat-icon" style="background: rgba(13, 148, 136, 0.12); color: #0d9488;">
            <i class="fa-solid fa-users-rectangle"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value" id="statTotalHalaqah"><?= $totalHalaqah ?></div>
            <div class="stat-label">Kelompok Halaqah</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background: rgba(16, 185, 129, 0.12); color: #10b981;">
            <i class="fa-solid fa-user-check"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value" id="statSantriHalaqah"><?= $totalSantriHalaqah ?></div>
            <div class="stat-label">Santri Berkelompok</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background: rgba(245, 158, 11, 0.12); color: #f59e0b;">
            <i class="fa-solid fa-user-clock"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value" id="statBelumHalaqah"><?= $totalBelumHalaqah ?></div>
            <div class="stat-label">Belum Berkelompok</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background: rgba(99, 102, 241, 0.12); color: #6366f1;">
            <i class="fa-solid fa-chalkboard-teacher"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= $totalTutor ?></div>
            <div class="stat-label">Guru Tutor Tersedia</div>
        </div>
    </div>
</div>

<!-- ========================================================= -->
<!-- MODE 1: PAPAN DRAG & DROP HALAQAH SANTRI                  -->
<!-- ========================================================= -->
<div id="hqBoardView" class="hq-workspace">
    <!-- PANEL KIRI: BANK SANTRI BELUM BERKELOMPOK -->
    <aside class="hq-bank">
        <div style="padding: 12px 14px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center;">
            <strong style="font-size: 0.9rem; color: #0f172a;"><i class="fa-solid fa-user-clock" style="color: #f59e0b;"></i> Santri Belum Berkelompok</strong>
            <span class="badge badge-warning" id="boardUnassignedCount"><?= $totalBelumHalaqah ?></span>
        </div>
        <div style="padding: 10px 12px; border-bottom: 1px solid #e2e8f0; display: flex; flex-direction: column; gap: 8px;">
            <select id="boardFilterBankClass" class="form-control" style="font-size: 0.82rem; padding: 6px 8px;" onchange="renderHqBank()">
                <option value="">Semua Kelas</option>
                <?php foreach ($classes as $cl): ?>
                    <option value="<?= (int)$cl['id'] ?>"><?= SecurityHelper::escape($cl['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" id="boardSearchBank" class="form-control" placeholder="Cari nama / NIS santri..." style="font-size: 0.82rem; padding: 6px 10px;" oninput="renderHqBank()">
            <div id="bulkMoveBar" style="display: none; background: #f0fdfa; border: 1px solid #99f6e4; border-radius: 8px; padding: 8px; font-size: 0.78rem;">
                <div style="font-weight: 700; color: #0f766e; margin-bottom: 5px;"><span id="bulkMoveCount">0</span> santri dipilih</div>
                <div style="display: flex; gap: 5px;">
                    <select id="bulkTargetHalaqah" class="form-control" style="font-size: 0.76rem; padding: 4px;"></select>
                    <button type="button" class="btn btn-primary btn-sm" onclick="submitBulkMove()" style="white-space: nowrap;">Pindah</button>
                </div>
            </div>
        </div>
        <div class="hq-bank-list" id="hqBankList"></div>
    </aside>

    <!-- PANEL KANAN: KARTU HALAQAH PER KELAS -->
    <div>
        <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px 14px; margin-bottom: 14px; display: flex; gap: 10px; flex-wrap: wrap; align-items: center; justify-content: space-between;">
            <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center; flex: 1;">
                <select id="boardFilterHqClass" class="form-control" style="width: 190px; font-size: 0.83rem; padding: 6px 10px;" onchange="renderHqBoard()">
                    <option value="">Tampilkan Semua Kelas</option>
                    <?php foreach ($classes as $cl): ?>
                        <option value="<?= (int)$cl['id'] ?>"><?= SecurityHelper::escape($cl['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" id="boardSearchHq" class="form-control" placeholder="Cari halaqah, guru, atau santri..." style="flex: 1; min-width: 180px; font-size: 0.83rem; padding: 6px 10px;" oninput="renderHqBoard()">
            </div>
            <button type="button" class="btn btn-primary btn-sm" onclick="openQuickCreateHqModal()">
                <i class="fa-solid fa-plus"></i> Buat Halaqah Baru
            </button>
        </div>

        <div class="hq-cards-grid" id="hqCardsGrid"></div>
    </div>
</div>

<!-- ========================================================= -->
<!-- MODE 2: TAMPILAN KLASIK (FORM & TABEL LAMA TETAP UTUH)    -->
<!-- ========================================================= -->
<div id="hqClassicView" style="display: none;">
    <div style="display: grid; grid-template-columns: minmax(320px, 380px) 1fr; gap: 24px; align-items: start;">
        <!-- Kolom Form Buat Halaqah Baru -->
        <div class="card">
            <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding: 16px 20px;">
                <h3 class="card-title" style="display: flex; align-items: center; gap: 8px; font-size: 1rem; margin: 0;">
                    <i class="fa-solid fa-circle-plus" style="color: #0d9488;"></i> Tambah Halaqah Santri Baru
                </h3>
            </div>
            <div class="card-body" style="padding: 20px;">
                <form action="<?= $baseUrl ?>/tahfidz/halaqah-siswa/save" method="POST">
                    <?= CSRF::field() ?>

                    <div class="form-group" style="margin-bottom: 14px;">
                        <label class="form-label" style="font-weight: 600; font-size: 0.875rem;">Kelas Santri <span style="color: #ef4444;">*</span></label>
                        <select name="class_id" id="classicClassSelect" class="form-control" required onchange="onClassicClassOrTutorChange()">
                            <option value="">-- Pilih Kelas --</option>
                            <?php foreach ($classes as $cl): ?>
                                <option value="<?= (int)$cl['id'] ?>" data-name="<?= SecurityHelper::escape($cl['name']) ?>"><?= SecurityHelper::escape($cl['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 14px;">
                        <label class="form-label" style="font-weight: 600; font-size: 0.875rem;">Guru Pengampu / Tutor <span style="color: #ef4444;">*</span></label>
                        <select name="tutor_employee_id" id="classicTutorSelect" class="form-control" required onchange="onClassicClassOrTutorChange()">
                            <option value="">-- Pilih Guru Tahfidz --</option>
                            <?php foreach ($tutors as $tutor): ?>
                                <option value="<?= $tutor['id'] ?>" data-name="<?= SecurityHelper::escape($tutor['nama']) ?>"><?= SecurityHelper::escape($tutor['nama']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 16px;">
                        <label class="form-label" style="font-weight: 600; font-size: 0.875rem;">Nama Halaqah (Otomatis)</label>
                        <input type="text" id="classicNamePreview" class="form-control" readonly style="background: #f1f5f9; font-weight: 700; color: #0f766e;" placeholder="Otomatis: Kelas - Nama Guru">
                    </div>

                    <div class="form-group" style="margin-bottom: 20px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                            <label class="form-label" style="font-weight: 600; font-size: 0.875rem; margin: 0;">Pilih Santri (Sesuai Kelas Terpilih)</label>
                            <span style="font-size: 0.75rem; color: var(--text-muted, #64748b);" id="unassignedCountBadge"><?= $totalBelumHalaqah ?> Santri</span>
                        </div>

                        <?php if (!empty($unassignedStudents)): ?>
                            <div style="display: flex; gap: 8px; margin-bottom: 8px; align-items: center;">
                                <div style="position: relative; flex: 1;">
                                    <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 10px; top: 50%; transform: translateY(-50%); font-size: 0.75rem; color: #94a3b8;"></i>
                                    <input type="text" id="searchUnassigned" class="form-control" placeholder="Cari nama santri..." style="padding-left: 28px; font-size: 0.8125rem; height: 34px;">
                                </div>
                                <div style="display: flex; gap: 4px; white-space: nowrap; font-size: 0.75rem;">
                                    <button type="button" id="btnSelectAll" class="btn btn-secondary" style="padding: 4px 8px; font-size: 0.75rem; height: 34px;">Semua</button>
                                    <button type="button" id="btnUnselectAll" class="btn btn-secondary" style="padding: 4px 8px; font-size: 0.75rem; height: 34px;">Batal</button>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div id="unassignedListContainer" style="border: 1px solid var(--border-color, #e2e8f0); border-radius: 6px; padding: 10px 12px; max-height: 220px; overflow-y: auto; background: #fafafa;">
                            <?php if (empty($unassignedStudents)): ?>
                                <div style="text-align: center; padding: 14px; font-size: 0.85rem; color: var(--text-muted, #64748b);">
                                    <i class="fa-solid fa-circle-check" style="color: #10b981; margin-right: 4px;"></i> Semua santri telah terbagi ke dalam kelompok halaqah.
                                </div>
                            <?php else: ?>
                                <?php foreach ($unassignedStudents as $st): ?>
                                    <label class="unassigned-item" data-class-id="<?= (int)($st['class_id'] ?? 0) ?>" data-search="<?= strtolower(SecurityHelper::escape($st['nama'] . ' ' . ($st['class_name'] ?? ''))) ?>" style="display: flex; align-items: center; gap: 8px; font-size: 0.85rem; margin-bottom: 8px; cursor: pointer; padding: 4px 6px; border-radius: 4px;">
                                        <input type="checkbox" name="student_ids[]" value="<?= $st['id'] ?>" class="student-checkbox" style="accent-color: #0d9488;">
                                        <span>
                                            <strong><?= SecurityHelper::escape($st['nama']) ?></strong>
                                            <small style="color: var(--text-muted, #64748b);">(<?= SecurityHelper::escape($st['class_name'] ?? 'Non-Kelas') ?>)</small>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                                <div id="noMatchMessage" style="display: none; text-align: center; padding: 12px; font-size: 0.825rem; color: var(--text-muted, #64748b);">
                                    <i class="fa-solid fa-circle-exclamation" style="margin-right: 4px;"></i> Santri tidak ditemukan pada kelas terpilih
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary" style="width: 100%; justify-content: center; padding: 10px 16px;">
                        <i class="fa-solid fa-floppy-disk" style="margin-right: 6px;"></i> Simpan Kelompok Halaqah
                    </button>
                </form>
            </div>
        </div>

        <!-- Kolom Tabel Daftar Halaqah Aktif -->
        <div class="card">
            <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding: 16px 20px; display: flex; justify-content: space-between; align-items: center;">
                <h3 class="card-title" style="display: flex; align-items: center; gap: 8px; font-size: 1rem; margin: 0;">
                    <i class="fa-solid fa-users" style="color: #0d9488;"></i> Daftar Halaqah Santri Aktif
                </h3>
                <span class="badge badge-secondary"><?= $totalHalaqah ?> Halaqah</span>
            </div>
            <div class="card-body" style="padding: 0;">
                <div style="overflow-x: auto;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th style="width: 40px; text-align: center;">No</th>
                                <th>Nama Halaqah</th>
                                <th>Kelas</th>
                                <th>Guru Tutor Pengampu</th>
                                <th style="width: 120px; text-align: center;">Jumlah Santri</th>
                                <th style="width: 130px; text-align: center;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($halaqahs)): ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; padding: 36px; color: var(--text-muted, #64748b);">
                                        Belum ada kelompok halaqah santri yang dibuat.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($halaqahs as $idx => $hq): ?>
                                    <tr>
                                        <td style="text-align: center;"><?= $idx + 1 ?></td>
                                        <td><strong style="color: var(--text-main, #0f172a); font-size: 0.95rem;"><?= SecurityHelper::escape($hq['name']) ?></strong></td>
                                        <td>
                                            <?php if (!empty($hq['class_name'])): ?>
                                                <span class="badge badge-info"><?= SecurityHelper::escape($hq['class_name']) ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-warning">Belum Terikat Kelas</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= SecurityHelper::escape($hq['tutor_name'] ?? 'Belum ditentukan') ?></td>
                                        <td style="text-align: center;"><span class="badge badge-info" style="font-weight: 600;"><?= (int)$hq['member_count'] ?> Santri</span></td>
                                        <td style="text-align: center;">
                                            <div style="display: flex; gap: 4px; justify-content: center; align-items: center;">
                                                <button type="button" class="btn btn-outline btn-sm" onclick="openEditHalaqahModal(<?= $hq['id'] ?>)" style="color: #0d9488; border-color: rgba(13,148,136,0.3);">
                                                    <i class="fa-solid fa-pen-to-square"></i> Edit
                                                </button>
                                                <form action="<?= $baseUrl ?>/tahfidz/halaqah-siswa/delete" method="POST" style="display: inline;" onsubmit="return confirm('Hapus halaqah ini? Seluruh santri anggota akan kembali ke daftar belum berkelompok.')">
                                                    <?= CSRF::field() ?>
                                                    <input type="hidden" name="id" value="<?= $hq['id'] ?>">
                                                    <button type="submit" class="btn btn-outline btn-sm" style="color: #ef4444; border-color: rgba(239,68,68,0.3);"><i class="fa-solid fa-trash"></i></button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Quick Create Halaqah (dari Papan Drag & Drop) -->
<div class="modal-overlay" id="modalQuickCreateHq">
    <div class="modal-container" style="max-width: 460px;">
        <div class="modal-header">
            <h3 class="card-title"><i class="fa-solid fa-circle-plus" style="color: #0d9488;"></i> Buat Halaqah Baru</h3>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeQuickCreateHqModal()">&times;</button>
        </div>
        <div class="modal-body">
            <div class="form-group" style="margin-bottom: 14px;">
                <label class="form-label" style="font-weight: 600;">Kelas Santri <span style="color: #ef4444;">*</span></label>
                <select id="qc_class_id" class="form-control" onchange="updateQuickCreatePreview()">
                    <option value="">-- Pilih Kelas --</option>
                    <?php foreach ($classes as $cl): ?>
                        <option value="<?= (int)$cl['id'] ?>" data-name="<?= SecurityHelper::escape($cl['name']) ?>"><?= SecurityHelper::escape($cl['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom: 14px;">
                <label class="form-label" style="font-weight: 600;">Guru Pengampu / Tutor <span style="color: #ef4444;">*</span></label>
                <select id="qc_tutor_id" class="form-control" onchange="updateQuickCreatePreview()">
                    <option value="">-- Pilih Guru Tahfidz --</option>
                    <?php foreach ($tutors as $tutor): ?>
                        <option value="<?= (int)$tutor['id'] ?>" data-name="<?= SecurityHelper::escape($tutor['nama']) ?>"><?= SecurityHelper::escape($tutor['nama']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" style="font-weight: 600;">Preview Nama Halaqah (Otomatis)</label>
                <input type="text" id="qc_name_preview" class="form-control" readonly style="background: #f1f5f9; font-weight: 700; color: #0f766e;" placeholder="Kelas - Nama Guru">
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeQuickCreateHqModal()">Batal</button>
            <button type="button" class="btn btn-primary" onclick="submitQuickCreateHq()"><i class="fa-solid fa-check"></i> Buat Halaqah</button>
        </div>
    </div>
</div>

<!-- Modal Edit Halaqah Santri (Klasik + Terikat Kelas) -->
<div class="modal-overlay" id="modalEditHalaqah">
    <div class="modal-container" style="max-width: 680px; max-height: 90vh; display: flex; flex-direction: column;">
        <form action="<?= $baseUrl ?>/tahfidz/halaqah-siswa/update" method="POST" style="display: flex; flex-direction: column; overflow: hidden; height: 100%;">
            <?= CSRF::field() ?>
            <input type="hidden" name="id" id="edit_hq_id" value="">

            <div class="modal-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding: 16px 20px;">
                <h3 class="card-title" id="editHqModalTitle" style="font-size: 1.05rem; display: flex; align-items: center; gap: 8px; margin: 0;">
                    <i class="fa-solid fa-pen-to-square" style="color: #0d9488;"></i> Edit Kelompok Halaqah
                </h3>
                <button type="button" class="btn btn-outline btn-sm" onclick="closeEditHalaqahModal()">&times;</button>
            </div>

            <div class="modal-body" style="padding: 20px; overflow-y: auto; flex: 1;">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 12px;">
                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600; font-size: 0.875rem;">Kelas Santri <span style="color: #ef4444;">*</span></label>
                        <select name="class_id" id="edit_hq_class_id" class="form-control" required onchange="onEditHqClassOrTutorChange()">
                            <option value="">-- Pilih Kelas --</option>
                            <?php foreach ($classes as $cl): ?>
                                <option value="<?= (int)$cl['id'] ?>" data-name="<?= SecurityHelper::escape($cl['name']) ?>"><?= SecurityHelper::escape($cl['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="font-weight: 600; font-size: 0.875rem;">Guru Pengampu / Tutor <span style="color: #ef4444;">*</span></label>
                        <select name="tutor_employee_id" id="edit_hq_tutor_id" class="form-control" required onchange="onEditHqClassOrTutorChange()">
                            <option value="">-- Pilih Guru Tahfidz --</option>
                            <?php foreach ($tutors as $tutor): ?>
                                <option value="<?= $tutor['id'] ?>" data-name="<?= SecurityHelper::escape($tutor['nama']) ?>"><?= SecurityHelper::escape($tutor['nama']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label" style="font-weight: 600; font-size: 0.85rem;">Nama Halaqah (Otomatis Mengikuti Kelas + Guru)</label>
                    <input type="text" id="edit_hq_name" class="form-control" readonly style="background: #f1f5f9; font-weight: 700; color: #0f766e;">
                </div>

                <div style="margin-bottom: 18px; border-top: 1px dashed #e2e8f0; padding-top: 14px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <label class="form-label" style="font-weight: 700; font-size: 0.875rem; margin: 0;">
                            <i class="fa-solid fa-users" style="color: #0d9488;"></i> Santri dalam Halaqah ini (<span id="editCurrentMemberCount">0</span> santri)
                        </label>
                        <small style="color: #64748b; font-size: 0.75rem;">Centang untuk mengeluarkan santri</small>
                    </div>
                    <div id="editCurrentMembersContainer" style="border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px 10px; max-height: 160px; overflow-y: auto; background: #f8fafc;"></div>
                </div>

                <div style="border-top: 1px dashed #e2e8f0; padding-top: 14px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <label class="form-label" style="font-weight: 700; font-size: 0.875rem; margin: 0;">
                            <i class="fa-solid fa-user-plus" style="color: #10b981;"></i> Tambah Santri (Khusus Kelas Terpilih)
                        </label>
                    </div>
                    <div style="margin-bottom: 8px;">
                        <input type="text" id="searchUnassignedEdit" class="form-control" placeholder="Cari nama / NIS santri..." style="font-size: 0.8125rem; height: 34px;">
                    </div>
                    <div id="editUnassignedListContainer" style="border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px 10px; max-height: 160px; overflow-y: auto; background: #fafafa;"></div>
                </div>
            </div>

            <div class="modal-footer" style="padding: 12px 20px; border-top: 1px solid var(--border-color, #e2e8f0); display: flex; justify-content: flex-end; gap: 8px; background: #f8fafc;">
                <button type="button" class="btn btn-outline" onclick="closeEditHalaqahModal()">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Simpan Perubahan Halaqah</button>
            </div>
        </form>
    </div>
</div>

<!-- Toast + Undo -->
<div id="hqToast" class="hq-toast">
    <span id="hqToastMsg" style="flex: 1;"></span>
    <button type="button" id="hqToastUndoBtn" style="display: none; background: #14b8a6; color: #042f2e; border: none; border-radius: 7px; padding: 5px 10px; font-weight: 700; font-size: 0.8rem; cursor: pointer;" onclick="executeHqUndo()">Urungkan</button>
    <button type="button" onclick="hideHqToast()" style="background: transparent; border: none; color: #94a3b8; cursor: pointer; font-size: 1rem;">&times;</button>
</div>

<script>
const HQ_BASE_URL = <?= json_encode($baseUrl) ?>;
const HQ_CSRF_TOKEN = <?= json_encode(CSRF::token()) ?>;
const classesData = <?= json_encode($classes, JSON_UNESCAPED_UNICODE) ?>;
let halaqahsData = <?= json_encode($halaqahs, JSON_UNESCAPED_UNICODE) ?>;
let halaqahMembersData = <?= json_encode($halaqahMembers ?? [], JSON_UNESCAPED_UNICODE) ?>;
let unassignedStudentsData = <?= json_encode($unassignedStudents ?? [], JSON_UNESCAPED_UNICODE) ?>;

let hqDragPayload = null; // { studentId, classId, fromHalaqahId }
let hqUndoFn = null;
let hqToastTimer = null;

function escHq(s) {
    return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function setHqViewMode(mode) {
    document.getElementById('hqBoardView').style.display = (mode === 'board') ? '' : 'none';
    document.getElementById('hqClassicView').style.display = (mode === 'classic') ? '' : 'none';
    document.getElementById('btnHqBoard').classList.toggle('active', mode === 'board');
    document.getElementById('btnHqClassic').classList.toggle('active', mode === 'classic');
}

async function postHqApi(path, params) {
    const body = new URLSearchParams();
    body.append('csrf_token', HQ_CSRF_TOKEN);
    Object.keys(params || {}).forEach(k => {
        const v = params[k];
        if (Array.isArray(v)) v.forEach(i => body.append(k + '[]', String(i)));
        else if (v !== undefined && v !== null) body.append(k, String(v));
    });
    const res = await fetch(HQ_BASE_URL + path, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-CSRF-TOKEN': HQ_CSRF_TOKEN },
        body: body.toString()
    });
    const data = await res.json().catch(() => ({ ok: false, message: 'Respon server tidak valid.' }));
    if (!res.ok || !data.ok) throw new Error(data.message || 'Gagal memproses.');
    return data;
}

function showHqToast(msg, undoFn = null, isErr = false) {
    const el = document.getElementById('hqToast');
    document.getElementById('hqToastMsg').textContent = msg;
    el.className = 'hq-toast show' + (isErr ? ' error' : '');
    hqUndoFn = undoFn;
    document.getElementById('hqToastUndoBtn').style.display = undoFn ? 'inline-block' : 'none';
    if (hqToastTimer) clearTimeout(hqToastTimer);
    hqToastTimer = setTimeout(hideHqToast, 7000);
}
function hideHqToast() {
    document.getElementById('hqToast').classList.remove('show');
    hqUndoFn = null;
}
async function executeHqUndo() {
    if (!hqUndoFn) return;
    const fn = hqUndoFn;
    hqUndoFn = null;
    hideHqToast();
    try { await fn(); } catch (e) { showHqToast(e.message, null, true); }
}

function refreshHqStats() {
    const totalHq = halaqahsData.length;
    let totalMem = 0;
    halaqahsData.forEach(h => {
        const cnt = (halaqahMembersData[h.id] || []).length;
        h.member_count = cnt;
        totalMem += cnt;
    });
    document.getElementById('statTotalHalaqah').textContent = totalHq;
    document.getElementById('statSantriHalaqah').textContent = totalMem;
    document.getElementById('statBelumHalaqah').textContent = unassignedStudentsData.length;
    document.getElementById('boardUnassignedCount').textContent = unassignedStudentsData.length;
}

function renderHqBank() {
    const list = document.getElementById('hqBankList');
    if (!list) return;
    const cFilter = document.getElementById('boardFilterBankClass')?.value || '';
    const q = (document.getElementById('boardSearchBank')?.value || '').toLowerCase().trim();

    const filtered = unassignedStudentsData.filter(st => {
        if (cFilter && String(st.class_id || '') !== String(cFilter)) return false;
        if (q && !((st.nama || '') + ' ' + (st.nis || '') + ' ' + (st.class_name || '')).toLowerCase().includes(q)) return false;
        return true;
    });

    if (!filtered.length) {
        list.innerHTML = '<div style="text-align:center; padding:24px 10px; font-size:0.82rem; color:#94a3b8;">Tidak ada santri belum berkelompok yang cocok.</div>';
        updateBulkMoveBar();
        return;
    }

    list.innerHTML = filtered.map(st => {
        const cid = Number(st.class_id || 0);
        const hasClass = cid > 0;
        return `<div class="hq-student-card ${hasClass ? '' : 'no-class'}"
            draggable="${hasClass ? 'true' : 'false'}"
            ondragstart="onHqDragStart(event, ${Number(st.id)}, ${cid}, 0)"
            ondragend="onHqDragEnd()">
            ${hasClass ? `<input type="checkbox" class="hq-bank-check" value="${Number(st.id)}" data-class-id="${cid}" onchange="updateBulkMoveBar()" onclick="event.stopPropagation()" style="accent-color:#0d9488;">` : ''}
            <div style="flex:1; min-width:0;">
                <div style="font-weight:700; font-size:0.83rem; color:#0f172a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${escHq(st.nama)}</div>
                <div style="font-size:0.73rem; color:#64748b;">
                    ${escHq(st.nis || '-')} &bull;
                    ${hasClass ? `<span style="color:#0f766e; font-weight:600;">${escHq(st.class_name)}</span>` : '<span style="color:#b45309; font-weight:600;">Tanpa Rombel (Isi kelas di Operator dulu)</span>'}
                </div>
            </div>
        </div>`;
    }).join('');
    updateBulkMoveBar();
}

function updateBulkMoveBar() {
    const checked = Array.from(document.querySelectorAll('.hq-bank-check:checked'));
    const bar = document.getElementById('bulkMoveBar');
    if (!bar) return;
    if (!checked.length) {
        bar.style.display = 'none';
        return;
    }
    const classIds = Array.from(new Set(checked.map(el => Number(el.dataset.classId))));
    bar.style.display = 'block';
    document.getElementById('bulkMoveCount').textContent = checked.length;
    const sel = document.getElementById('bulkTargetHalaqah');
    if (classIds.length > 1) {
        sel.innerHTML = '<option value="">Pilih santri dari 1 kelas yang sama!</option>';
        return;
    }
    const targetClsId = classIds[0];
    const matchingHqs = halaqahsData.filter(h => Number(h.class_id || 0) === targetClsId);
    if (!matchingHqs.length) {
        sel.innerHTML = '<option value="">Belum ada halaqah untuk kelas ini</option>';
        return;
    }
    sel.innerHTML = matchingHqs.map(h => `<option value="${Number(h.id)}">${escHq(h.name)}</option>`).join('');
}

async function submitBulkMove() {
    const checked = Array.from(document.querySelectorAll('.hq-bank-check:checked'));
    const targetHqId = Number(document.getElementById('bulkTargetHalaqah')?.value || 0);
    if (!checked.length || !targetHqId) {
        showHqToast('Pilih santri dari 1 kelas yang sama dan halaqah tujuan yang valid.', null, true);
        return;
    }
    const ids = checked.map(c => Number(c.value));
    await moveStudentsToHalaqah(ids, targetHqId);
}

function renderHqBoard() {
    const grid = document.getElementById('hqCardsGrid');
    if (!grid) return;
    const cFilter = document.getElementById('boardFilterHqClass')?.value || '';
    const q = (document.getElementById('boardSearchHq')?.value || '').toLowerCase().trim();

    const visibleHqs = halaqahsData.filter(h => {
        if (cFilter && String(h.class_id || '') !== String(cFilter)) return false;
        if (q) {
            const members = halaqahMembersData[h.id] || [];
            const memTxt = members.map(m => (m.nama || '') + ' ' + (m.nis || '')).join(' ');
            const hay = ((h.name || '') + ' ' + (h.tutor_name || '') + ' ' + (h.class_name || '') + ' ' + memTxt).toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });

    if (!visibleHqs.length) {
        grid.innerHTML = '<div style="grid-column:1/-1; text-align:center; padding:40px; color:#64748b; background:#fff; border:1px solid #e2e8f0; border-radius:12px;">Belum ada halaqah yang cocok. Klik <strong>Buat Halaqah Baru</strong> untuk memulai.</div>';
        return;
    }

    grid.innerHTML = visibleHqs.map(hq => {
        const hqId = Number(hq.id);
        const hqClassId = Number(hq.class_id || 0);
        const members = halaqahMembersData[hqId] || [];

        const membersHtml = members.map(m => {
            const isDiffClass = hqClassId > 0 && Number(m.class_id || 0) !== hqClassId;
            return `<div class="hq-member-chip"
                draggable="${Number(m.class_id || 0) > 0 ? 'true' : 'false'}"
                ondragstart="onHqDragStart(event, ${Number(m.id)}, ${Number(m.class_id || 0)}, ${hqId})"
                ondragend="onHqDragEnd()">
                <div style="min-width:0; flex:1;">
                    <div style="font-weight:600; color:#0f172a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                        ${escHq(m.nama)}
                        ${isDiffClass ? `<span class="badge badge-warning" style="font-size:10px; margin-left:4px;">Beda Kelas (${escHq(m.class_name)})</span>` : ''}
                    </div>
                    <div style="font-size:0.72rem; color:#64748b;">NIS: ${escHq(m.nis || '-')} &bull; ${escHq(m.class_name)}</div>
                </div>
                <button type="button" onclick="removeHqMember(${hqId}, ${Number(m.id)})" title="Keluarkan dari halaqah" style="border:1px solid #fecaca; background:#fef2f2; color:#ef4444; width:24px; height:24px; border-radius:6px; cursor:pointer; font-size:0.75rem;">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>`;
        }).join('');

        return `<div class="hq-board-card"
            data-hq-id="${hqId}"
            data-class-id="${hqClassId}"
            ondragover="onHqCardDragOver(event, this, ${hqClassId})"
            ondragleave="onHqCardDragLeave(this)"
            ondrop="onHqCardDrop(event, this, ${hqId}, ${hqClassId})">
            <div style="padding:12px 14px; background:#f8fafc; border-bottom:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
                <div style="min-width:0;">
                    <div style="font-weight:800; font-size:0.93rem; color:#0f172a;">${escHq(hq.name)}</div>
                    <div style="font-size:0.76rem; color:#64748b; margin-top:2px;">
                        <i class="fa-solid fa-chalkboard-user" style="color:#0d9488;"></i> ${escHq(hq.tutor_name || '-')}
                    </div>
                    <div style="margin-top:4px; display:flex; gap:5px; flex-wrap:wrap;">
                        ${hqClassId > 0 ? `<span class="badge badge-info" style="font-size:10px;">Kelas ${escHq(hq.class_name)}</span>` : `<span class="badge badge-warning" style="font-size:10px;">Belum Terikat Kelas (Edit dulu)</span>`}
                        <span class="badge badge-secondary" style="font-size:10px;">${members.length} Santri</span>
                    </div>
                </div>
                <button type="button" class="btn btn-outline btn-sm" onclick="openEditHalaqahModal(${hqId})" style="font-size:0.74rem; padding:4px 8px;" title="Edit Halaqah">
                    <i class="fa-solid fa-pen"></i>
                </button>
            </div>
            <div style="padding:10px; display:flex; flex-direction:column; gap:6px; flex:1; min-height:70px;">
                ${membersHtml || '<div style="text-align:center; padding:14px 8px; font-size:0.78rem; color:#94a3b8; border:1px dashed #cbd5e1; border-radius:8px;">Tarik santri kelas ini ke sini</div>'}
            </div>
        </div>`;
    }).join('');
}

function onHqDragStart(e, studentId, classId, fromHqId) {
    if (!classId) { e.preventDefault(); return; }
    hqDragPayload = { studentId: Number(studentId), classId: Number(classId), fromHalaqahId: Number(fromHqId || 0) };
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', String(studentId));
    e.currentTarget.classList.add('dragging');

    document.querySelectorAll('.hq-board-card').forEach(card => {
        const cardCls = Number(card.dataset.classId || 0);
        const cardHqId = Number(card.dataset.hqId || 0);
        if (cardCls === hqDragPayload.classId && cardHqId !== hqDragPayload.fromHalaqahId) {
            card.classList.add('drop-valid-glow');
        } else if (cardHqId !== hqDragPayload.fromHalaqahId) {
            card.classList.add('drop-invalid-dim');
        }
    });
}

function onHqDragEnd() {
    hqDragPayload = null;
    document.querySelectorAll('.dragging').forEach(el => el.classList.remove('dragging'));
    document.querySelectorAll('.hq-board-card').forEach(card => {
        card.classList.remove('drop-valid-glow', 'drop-over', 'drop-invalid-dim');
    });
}

function onHqCardDragOver(e, el, hqClassId) {
    if (!hqDragPayload) return;
    if (Number(hqClassId) !== hqDragPayload.classId) return;
    if (Number(el.dataset.hqId) === hqDragPayload.fromHalaqahId) return;
    e.preventDefault();
    el.classList.add('drop-over');
}

function onHqCardDragLeave(el) {
    el.classList.remove('drop-over');
}

async function onHqCardDrop(e, el, targetHqId, hqClassId) {
    e.preventDefault();
    el.classList.remove('drop-over');
    if (!hqDragPayload) return;
    if (Number(hqClassId) !== hqDragPayload.classId) {
        showHqToast('Ditolak: Santri hanya boleh masuk ke halaqah dengan kelas yang sama.', null, true);
        return;
    }
    const sid = hqDragPayload.studentId;
    onHqDragEnd();
    await moveStudentsToHalaqah([sid], targetHqId);
}

async function moveStudentsToHalaqah(studentIds, targetHqId, isUndo = false) {
    try {
        const res = await postHqApi('/tahfidz/halaqah-siswa/api/move-member', {
            target_halaqah_id: targetHqId,
            student_ids: studentIds
        });
        const moved = res.moved || [];
        moved.forEach(item => {
            const st = item.student;
            unassignedStudentsData = unassignedStudentsData.filter(u => Number(u.id) !== Number(st.id));
            Object.keys(halaqahMembersData).forEach(hid => {
                halaqahMembersData[hid] = (halaqahMembersData[hid] || []).filter(m => Number(m.id) !== Number(st.id));
            });
            if (!halaqahMembersData[targetHqId]) halaqahMembersData[targetHqId] = [];
            halaqahMembersData[targetHqId].push(st);
        });
        refreshHqStats();
        renderHqBank();
        renderHqBoard();

        if (!isUndo && moved.length > 0) {
            const targetHq = halaqahsData.find(h => Number(h.id) === Number(targetHqId));
            showHqToast(`${moved.length} santri dipindahkan ke ${targetHq?.name || 'halaqah'}.`, async () => {
                for (const m of moved) {
                    if (m.previous_halaqah_id) {
                        await moveStudentsToHalaqah([m.student.id], m.previous_halaqah_id, true);
                    } else {
                        await removeHqMember(targetHqId, m.student.id, true);
                    }
                }
                showHqToast('Pemindahan santri dibatalkan.');
            });
        }
    } catch (err) {
        showHqToast(err.message, null, true);
    }
}

async function removeHqMember(hqId, studentId, isUndo = false) {
    try {
        const res = await postHqApi('/tahfidz/halaqah-siswa/api/remove-member', {
            halaqah_id: hqId,
            student_id: studentId
        });
        halaqahMembersData[hqId] = (halaqahMembersData[hqId] || []).filter(m => Number(m.id) !== Number(studentId));
        if (res.student && !unassignedStudentsData.some(u => Number(u.id) === Number(res.student.id))) {
            unassignedStudentsData.push(res.student);
        }
        refreshHqStats();
        renderHqBank();
        renderHqBoard();

        if (!isUndo && res.student) {
            showHqToast(`${res.student.nama} dikeluarkan ke daftar belum berkelompok.`, async () => {
                await moveStudentsToHalaqah([studentId], hqId, true);
                showHqToast('Santri dikembalikan ke halaqah.');
            });
        }
    } catch (err) {
        showHqToast(err.message, null, true);
    }
}

// Quick Create Modal
function openQuickCreateHqModal() {
    document.getElementById('qc_class_id').value = document.getElementById('boardFilterHqClass')?.value || '';
    document.getElementById('qc_tutor_id').value = '';
    updateQuickCreatePreview();
    document.getElementById('modalQuickCreateHq').classList.add('active');
}
function closeQuickCreateHqModal() {
    document.getElementById('modalQuickCreateHq').classList.remove('active');
}
function updateQuickCreatePreview() {
    const cSel = document.getElementById('qc_class_id');
    const tSel = document.getElementById('qc_tutor_id');
    const cName = cSel.options[cSel.selectedIndex]?.dataset?.name || '';
    const tName = tSel.options[tSel.selectedIndex]?.dataset?.name || '';
    document.getElementById('qc_name_preview').value = (cName && tName) ? `${cName} - ${tName}` : '';
}
async function submitQuickCreateHq() {
    const classId = Number(document.getElementById('qc_class_id').value || 0);
    const tutorId = Number(document.getElementById('qc_tutor_id').value || 0);
    if (!classId || !tutorId) {
        showHqToast('Pilih Kelas dan Guru Pengampu.', null, true);
        return;
    }
    try {
        const res = await postHqApi('/tahfidz/halaqah-siswa/api/create', {
            class_id: classId,
            tutor_employee_id: tutorId
        });
        halaqahsData.push(res.halaqah);
        halaqahMembersData[res.halaqah.id] = [];
        closeQuickCreateHqModal();
        refreshHqStats();
        renderHqBoard();
        showHqToast(`Halaqah "${res.halaqah.name}" berhasil dibuat.`);
    } catch (err) {
        showHqToast(err.message, null, true);
    }
}

// Classic form helpers
function onClassicClassOrTutorChange() {
    const cSel = document.getElementById('classicClassSelect');
    const tSel = document.getElementById('classicTutorSelect');
    const cName = cSel?.options[cSel.selectedIndex]?.dataset?.name || '';
    const tName = tSel?.options[tSel.selectedIndex]?.dataset?.name || '';
    const prev = document.getElementById('classicNamePreview');
    if (prev) prev.value = (cName && tName) ? `${cName} - ${tName}` : '';
    filterClassicUnassigned();
}

function filterClassicUnassigned() {
    const cId = Number(document.getElementById('classicClassSelect')?.value || 0);
    const q = (document.getElementById('searchUnassigned')?.value || '').toLowerCase().trim();
    const items = document.querySelectorAll('.unassigned-item');
    let visible = 0;
    items.forEach(item => {
        const itemCid = Number(item.dataset.classId || 0);
        const text = item.dataset.search || '';
        const matchClass = (cId === 0) || (itemCid === cId);
        const matchQuery = !q || text.includes(q);
        if (matchClass && matchQuery) {
            item.style.display = 'flex';
            visible++;
        } else {
            item.style.display = 'none';
            const cb = item.querySelector('.student-checkbox');
            if (cb && cId > 0 && itemCid !== cId) cb.checked = false;
        }
    });
    const noMatch = document.getElementById('noMatchMessage');
    if (noMatch) noMatch.style.display = (visible === 0 && items.length > 0) ? 'block' : 'none';
}

// Edit Modal helpers
function onEditHqClassOrTutorChange() {
    const cSel = document.getElementById('edit_hq_class_id');
    const tSel = document.getElementById('edit_hq_tutor_id');
    const cName = cSel.options[cSel.selectedIndex]?.dataset?.name || '';
    const tName = tSel.options[tSel.selectedIndex]?.dataset?.name || '';
    if (cName && tName) {
        document.getElementById('edit_hq_name').value = `${cName} - ${tName}`;
    }
    renderUnassignedForEdit(document.getElementById('searchUnassignedEdit')?.value || '');
}

function openEditHalaqahModal(hqId) {
    const hq = halaqahsData.find(h => parseInt(h.id, 10) === parseInt(hqId, 10));
    if (!hq) return;

    document.getElementById('edit_hq_id').value = hq.id;
    document.getElementById('edit_hq_class_id').value = hq.class_id || '';
    document.getElementById('edit_hq_tutor_id').value = hq.tutor_employee_id || '';
    document.getElementById('edit_hq_name').value = hq.name;
    document.getElementById('editHqModalTitle').innerHTML = '<i class="fa-solid fa-pen-to-square" style="color: #0d9488;"></i> Edit: ' + escHq(hq.name);

    const members = halaqahMembersData[hqId] || [];
    document.getElementById('editCurrentMemberCount').innerText = members.length;
    const currentContainer = document.getElementById('editCurrentMembersContainer');

    if (members.length === 0) {
        currentContainer.innerHTML = '<div style="text-align: center; padding: 12px; color: #94a3b8; font-size: 0.85rem;">Belum ada santri di halaqah ini.</div>';
    } else {
        currentContainer.innerHTML = members.map(st => `
            <div class="current-member-row" id="curr_row_${st.id}" style="display: flex; align-items: center; justify-content: space-between; padding: 6px 10px; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 6px;">
                <div>
                    <strong style="font-size: 0.875rem; color: #1e293b;">${escHq(st.nama)}</strong>
                    <span style="font-size: 0.75rem; color: #64748b; margin-left: 4px;">(NIS: ${escHq(st.nis)} - ${escHq(st.class_name)})</span>
                </div>
                <label style="display: flex; align-items: center; gap: 4px; font-size: 0.8rem; color: #ef4444; font-weight: 600; cursor: pointer; margin: 0; padding: 2px 8px; border-radius: 4px; background: #fef2f2; border: 1px solid #fecaca;">
                    <input type="checkbox" name="remove_student_ids[]" value="${st.id}" onchange="toggleRemoveRow(this, 'curr_row_${st.id}')" style="accent-color: #ef4444;">
                    Keluarkan
                </label>
            </div>
        `).join('');
    }

    renderUnassignedForEdit('');
    const editSearchInput = document.getElementById('searchUnassignedEdit');
    if (editSearchInput) editSearchInput.value = '';
    document.getElementById('modalEditHalaqah').classList.add('active');
}

function toggleRemoveRow(cb, rowId) {
    const row = document.getElementById(rowId);
    if (!row) return;
    row.style.background = cb.checked ? '#fee2e2' : '#fff';
    row.style.borderColor = cb.checked ? '#fca5a5' : '#e2e8f0';
    row.style.opacity = cb.checked ? '0.7' : '1';
}

function renderUnassignedForEdit(filterText) {
    const container = document.getElementById('editUnassignedListContainer');
    const selectedClassId = Number(document.getElementById('edit_hq_class_id')?.value || 0);
    const query = (filterText || '').toLowerCase().trim();

    if (!selectedClassId) {
        container.innerHTML = '<div style="text-align: center; padding: 12px; color: #b45309; font-size: 0.84rem;">Pilih Kelas terlebih dahulu agar santri yang sesuai kelas dapat ditampilkan.</div>';
        return;
    }

    const filtered = unassignedStudentsData.filter(st => {
        if (Number(st.class_id || 0) !== selectedClassId) return false;
        if (query && !((st.nama || '') + ' ' + (st.class_name || '') + ' ' + (st.nis || '')).toLowerCase().includes(query)) return false;
        return true;
    });

    if (filtered.length === 0) {
        container.innerHTML = '<div style="text-align: center; padding: 12px; color: #94a3b8; font-size: 0.85rem;">Tidak ada santri belum berkelompok pada kelas ini.</div>';
        return;
    }

    container.innerHTML = filtered.map(st => `
        <label style="display: flex; align-items: center; gap: 8px; font-size: 0.85rem; padding: 5px 8px; border-radius: 4px; cursor: pointer; margin-bottom: 4px; background: #fff; border: 1px solid #e2e8f0;">
            <input type="checkbox" name="add_student_ids[]" value="${st.id}" style="accent-color: #10b981;">
            <span>
                <strong style="color: #1e293b;">${escHq(st.nama)}</strong>
                <small style="color: #64748b;">(NIS: ${escHq(st.nis || '-')} - ${escHq(st.class_name || 'Non-Kelas')})</small>
            </span>
        </label>
    `).join('');
}

function closeEditHalaqahModal() {
    document.getElementById('modalEditHalaqah').classList.remove('active');
}

document.addEventListener('DOMContentLoaded', function() {
    renderHqBank();
    renderHqBoard();

    document.getElementById('searchUnassignedEdit')?.addEventListener('input', function() {
        renderUnassignedForEdit(this.value);
    });
    document.getElementById('searchUnassigned')?.addEventListener('input', filterClassicUnassigned);

    document.getElementById('btnSelectAll')?.addEventListener('click', function() {
        document.querySelectorAll('.unassigned-item').forEach(item => {
            if (item.style.display !== 'none') {
                const cb = item.querySelector('.student-checkbox');
                if (cb) cb.checked = true;
            }
        });
    });
    document.getElementById('btnUnselectAll')?.addEventListener('click', function() {
        document.querySelectorAll('.unassigned-item').forEach(item => {
            const cb = item.querySelector('.student-checkbox');
            if (cb) cb.checked = false;
        });
    });
});
</script>
