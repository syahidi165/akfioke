<?php
// views/master/subjects.php
use Core\SecurityHelper;
use Core\CSRF;
use Core\Auth;

$canEdit = Auth::hasRole('operator_sekolah') || Auth::hasRole('operator_yayasan');
$baseUrl = Auth::baseUrl();

$kpiStandards = $kpiStandards ?? [];
$kpiMap = [];
foreach ($kpiStandards as $ks) {
    $kpiMap[$ks['kpi_category']] = $ks;
}
$assignments = $assignments ?? [];
$subjects = $subjects ?? [];
$teachers = $teachers ?? [];
$classes = $classes ?? [];
$scheduleCounts = $scheduleCounts ?? [];

// Hitung metrik awal
$totalMapel = count($subjects);
$totalPenugasan = count($assignments);
$uniqueTeachersAssigned = count(array_unique(array_column($assignments, 'employee_id')));
$uniqueClassesCovered = count(array_unique(array_column($assignments, 'class_id')));

// Hitung jumlah kelas yang diampu per subject
$subjectUsageCount = [];
foreach ($assignments as $asg) {
    $sId = $asg['subject_id'];
    $subjectUsageCount[$sId] = ($subjectUsageCount[$sId] ?? 0) + 1;
}
?>

<style>
.pos-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 14px;
}
.pos-view-switch {
    display: inline-flex;
    background: var(--bg-subtle, #f1f5f9);
    padding: 3px;
    border-radius: 10px;
    border: 1px solid var(--border-color, #e2e8f0);
    gap: 3px;
}
.pos-view-switch button {
    border: none;
    background: transparent;
    padding: 6px 12px;
    border-radius: 8px;
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--text-muted, #64748b);
    cursor: pointer;
    transition: all 0.15s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.pos-view-switch button.active {
    background: #ffffff;
    color: #0f766e;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08);
}

.pos-brush-banner {
    display: none;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    background: linear-gradient(90deg, rgba(13, 148, 136, 0.12), rgba(20, 184, 166, 0.08));
    border: 1.5px solid #0d9488;
    border-radius: 10px;
    padding: 10px 14px;
    margin-bottom: 14px;
    color: #0f766e;
    font-size: 0.86rem;
}
.pos-brush-banner.active {
    display: flex;
}

.pos-workspace {
    display: grid;
    grid-template-columns: 320px 1fr;
    gap: 18px;
    align-items: start;
}
@media (max-width: 992px) {
    .pos-workspace {
        grid-template-columns: 1fr;
    }
}

.pos-bank {
    position: sticky;
    top: 14px;
    background: var(--card-bg, #ffffff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
}
@media (max-width: 992px) {
    .pos-bank {
        position: static;
    }
}
.pos-bank-tabs {
    display: grid;
    grid-template-columns: 1fr 1fr;
    background: var(--bg-subtle, #f8fafc);
    border-bottom: 1px solid var(--border-color, #e2e8f0);
}
.pos-bank-tabs button {
    border: none;
    background: transparent;
    padding: 11px 10px;
    font-size: 0.84rem;
    font-weight: 700;
    color: var(--text-muted, #64748b);
    cursor: pointer;
    border-bottom: 2px solid transparent;
}
.pos-bank-tabs button.active {
    color: #0f766e;
    background: #ffffff;
    border-bottom-color: #0d9488;
}
.pos-bank-controls {
    padding: 12px;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.pos-chip-row {
    display: flex;
    gap: 5px;
    flex-wrap: wrap;
}
.pos-chip {
    border: 1px solid var(--border-color, #cbd5e1);
    background: #ffffff;
    color: var(--text-muted, #475569);
    border-radius: 999px;
    padding: 3px 9px;
    font-size: 0.74rem;
    font-weight: 600;
    cursor: pointer;
}
.pos-chip.active {
    background: #0d9488;
    border-color: #0d9488;
    color: #ffffff;
}
.pos-bank-list {
    max-height: 62vh;
    overflow-y: auto;
    padding: 10px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.pos-drag-card {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 10px;
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 10px;
    background: #ffffff;
    cursor: grab;
    transition: transform 0.12s ease, box-shadow 0.12s ease, border-color 0.12s ease;
    user-select: none;
}
.pos-drag-card:hover {
    border-color: #0d9488;
    box-shadow: 0 3px 10px rgba(13, 148, 136, 0.12);
}
.pos-drag-card.dragging {
    opacity: 0.45;
    transform: scale(0.98);
}
.pos-drag-card.brush-selected {
    border: 2px solid #0d9488;
    background: rgba(13, 148, 136, 0.07);
    box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.14);
}
.pos-avatar {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 0.78rem;
    color: #ffffff;
    flex-shrink: 0;
}
.pos-load-pill {
    font-size: 0.72rem;
    font-weight: 700;
    padding: 2px 7px;
    border-radius: 999px;
    background: #f1f5f9;
    color: #475569;
    flex-shrink: 0;
}
.pos-load-pill.has-load {
    background: rgba(13, 148, 136, 0.12);
    color: #0f766e;
}

.pos-board-filters {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
    background: var(--card-bg, #ffffff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 12px;
    padding: 12px 14px;
    margin-bottom: 14px;
}
.pos-classes-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(330px, 1fr));
    gap: 14px;
}
.pos-class-card {
    background: var(--card-bg, #ffffff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 12px;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.03);
}
.pos-class-header {
    padding: 12px 14px;
    background: var(--bg-subtle, #f8fafc);
    border-bottom: 1px solid var(--border-color, #e2e8f0);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
}
.pos-class-body {
    padding: 12px;
    display: flex;
    flex-direction: column;
    gap: 8px;
    flex: 1;
}

.pos-slot {
    position: relative;
    border: 1px solid var(--border-color, #e2e8f0);
    border-left-width: 4px;
    border-radius: 9px;
    padding: 9px 10px;
    background: #ffffff;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    transition: all 0.15s ease;
}
.pos-slot.cat-Umum { border-left-color: #64748b; }
.pos-slot.cat-Diniyah { border-left-color: #10b981; }
.pos-slot.cat-Tahfidz { border-left-color: #8b5cf6; }
.pos-slot.cat-Tahsin { border-left-color: #0ea5e9; }
.pos-slot.cat-Baca { border-left-color: #f59e0b; }
.pos-slot.cat-National { border-left-color: #f59e0b; }

.pos-slot.pending-slot {
    border: 1.5px dashed #0d9488;
    border-left-width: 4px;
    background: rgba(13, 148, 136, 0.04);
}
.pos-slot.drop-over-replace {
    border-color: #f59e0b !important;
    background: #fffbeb !important;
    box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.22);
}
.pos-slot.drop-over-assign {
    border-color: #10b981 !important;
    background: #ecfdf5 !important;
    box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.22);
}
.pos-slot.just-saved {
    animation: posFlashGreen 0.8s ease;
}
@keyframes posFlashGreen {
    0% { background: #bbf7d0; transform: scale(1.01); }
    100% { background: #ffffff; transform: scale(1); }
}
.pos-replace-hint {
    display: none;
    font-size: 0.72rem;
    font-weight: 700;
    color: #b45309;
    margin-top: 3px;
}
.pos-slot.drop-over-replace .pos-replace-hint {
    display: block;
}
.pos-slot-actions {
    display: flex;
    align-items: center;
    gap: 4px;
    flex-shrink: 0;
}
.pos-icon-btn {
    border: 1px solid var(--border-color, #e2e8f0);
    background: #ffffff;
    color: #64748b;
    width: 26px;
    height: 26px;
    border-radius: 7px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    font-size: 0.76rem;
}
.pos-icon-btn:hover {
    background: #f1f5f9;
    color: #0f172a;
}
.pos-icon-btn.danger:hover {
    background: #fef2f2;
    border-color: #fecaca;
    color: #ef4444;
}

.pos-class-dropzone {
    border: 1.5px dashed #cbd5e1;
    border-radius: 9px;
    padding: 11px 10px;
    text-align: center;
    font-size: 0.8rem;
    color: #64748b;
    background: #f8fafc;
    cursor: pointer;
    transition: all 0.15s ease;
}
.pos-class-dropzone:hover,
.pos-class-dropzone.drop-over {
    border-color: #0d9488;
    background: rgba(13, 148, 136, 0.08);
    color: #0f766e;
}

/* Kanban KPI Board */
.kpi-board-wrap {
    display: flex;
    gap: 14px;
    overflow-x: auto;
    padding-bottom: 12px;
    align-items: flex-start;
}
.kpi-column {
    min-width: 280px;
    max-width: 310px;
    flex: 1 0 280px;
    background: var(--bg-subtle, #f8fafc);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 12px;
    display: flex;
    flex-direction: column;
    max-height: 70vh;
}
.kpi-column.drop-over {
    border: 2px dashed #7c3aed;
    background: #f5f3ff;
}
.kpi-column-header {
    padding: 12px 14px;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
    background: #ffffff;
    border-radius: 12px 12px 0 0;
}
.kpi-column-body {
    padding: 10px;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-height: 110px;
}
.kpi-subject-card {
    background: #ffffff;
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 9px;
    padding: 10px;
    cursor: grab;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    transition: all 0.12s ease;
}
.kpi-subject-card:hover {
    border-color: #7c3aed;
    box-shadow: 0 3px 8px rgba(124, 58, 237, 0.12);
}
.kpi-subject-card.dragging {
    opacity: 0.45;
}

/* Toast Undo */
.pos-toast {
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
    font-size: 0.86rem;
}
.pos-toast.show {
    display: flex;
    animation: posSlideUp 0.2s ease;
}
.pos-toast.error {
    background: #991b1b;
}
@keyframes posSlideUp {
    from { opacity: 0; transform: translateY(12px); }
    to { opacity: 1; transform: translateY(0); }
}
.pos-toast-undo {
    background: #14b8a6;
    color: #042f2e;
    border: none;
    border-radius: 7px;
    padding: 5px 10px;
    font-weight: 700;
    font-size: 0.8rem;
    cursor: pointer;
    flex-shrink: 0;
}
.pos-toast-undo:hover {
    background: #2dd4bf;
}
</style>

<div class="page-header">
    <div>
        <h1 class="page-title">Mata Pelajaran &amp; Penugasan Guru Pengampu</h1>
        <div class="page-subtitle">Kelola master kurikulum mata pelajaran, standar KPI mutu, serta plotting guru per kelas secara visual (drag &amp; drop) maupun tabel.</div>
    </div>
    <?php if ($canEdit): ?>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <button type="button" class="btn btn-outline" onclick="openAssignModal()">
                <i class="fa-solid fa-user-check"></i> Plot Manual (Modal)
            </button>
            <button type="button" class="btn btn-outline" onclick="openBulkSubjectModal()" style="border-color: #0d9488; color: #0f766e; font-weight: 600;">
                <i class="fa-solid fa-layer-group"></i> Tambah Banyak Mapel
            </button>
            <button type="button" class="btn btn-primary" onclick="openSubjectModal()">
                <i class="fa-solid fa-plus"></i> Tambah Mapel Baru
            </button>
        </div>
    <?php endif; ?>
</div>

<!-- Stats Summary Grid -->
<div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); margin-bottom: 20px;">
    <div class="stat-card">
        <div class="stat-icon" style="background: rgba(13, 148, 136, 0.12); color: #0d9488;">
            <i class="fa-solid fa-book-open"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value" id="statTotalMapel"><?= $totalMapel ?></div>
            <div class="stat-label">Total Mata Pelajaran</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background: rgba(16, 185, 129, 0.12); color: #10b981;">
            <i class="fa-solid fa-chalkboard-user"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value" id="statTotalPenugasan"><?= $totalPenugasan ?></div>
            <div class="stat-label">Plotting Kelas Aktif</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background: rgba(99, 102, 241, 0.12); color: #6366f1;">
            <i class="fa-solid fa-user-graduate"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value" id="statUniqueTeachers"><?= $uniqueTeachersAssigned ?></div>
            <div class="stat-label">Guru Terplot Mengajar</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background: rgba(245, 158, 11, 0.12); color: #f59e0b;">
            <i class="fa-solid fa-door-open"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value" id="statUniqueClasses"><?= $uniqueClassesCovered ?> / <?= count($classes) ?></div>
            <div class="stat-label">Kelas Terplot Mapel</div>
        </div>
    </div>
</div>

<!-- Navigation Tabs -->
<div style="display: flex; gap: 8px; margin-bottom: 16px; border-bottom: 2px solid var(--border-color, #e2e8f0); padding-bottom: 8px; flex-wrap: wrap;">
    <button type="button" id="tabBtnAssign" class="btn btn-primary btn-sm" onclick="switchTab('assign')" style="border-radius: 20px; font-weight: 600;">
        <i class="fa-solid fa-grip" style="margin-right: 6px;"></i> Plotting Guru &amp; Pos Kelas (<span id="badgeTabAssign"><?= $totalPenugasan ?></span>)
    </button>
    <button type="button" id="tabBtnMaster" class="btn btn-outline btn-sm" onclick="switchTab('master')" style="border-radius: 20px; font-weight: 600;">
        <i class="fa-solid fa-book" style="margin-right: 6px;"></i> Master Mapel &amp; KPI Deputi (<span id="badgeTabMaster"><?= $totalMapel ?></span>)
    </button>
</div>

<!-- SECTION 1: PENUGASAN GURU KE MAPEL & KELAS -->
<div id="sectionAssign">
    <?php if ($canEdit): ?>
    <div class="pos-toolbar" style="justify-content: space-between; flex-wrap: wrap; gap: 10px;">
        <div style="font-size: 0.84rem; color: var(--text-muted, #64748b);">
            <i class="fa-solid fa-wand-magic-sparkles" style="color: #0d9488;"></i>
            Tarik <strong>Guru</strong> atau <strong>Mapel</strong> dari panel kiri ke kartu kelas di kanan, atau klik guru untuk memakai <strong>Mode Kuas</strong>. Perubahan tersimpan otomatis.
        </div>
        <?php if (Auth::hasRole('operator_sekolah')): ?>
            <label style="display: inline-flex; align-items: center; gap: 8px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; padding: 6px 12px; cursor: pointer; font-size: 0.82rem; font-weight: 600; color: #0f172a; margin: 0;" title="Aktifkan jika Wali Kelas di unit ini menginput nilai Ujian Tertulis TAHTA secara terpisah di /nilai/bulanan">
                <input type="checkbox" id="toggleTahtaWrittenCb" <?= !empty($tahtaWrittenEnabled) ? 'checked' : '' ?> onchange="toggleTahtaWrittenExam(this.checked)" style="accent-color: #0d9488; width: 16px; height: 16px;">
                <span>Ujian Tertulis TAHTA (Walas)</span>
                <span id="toggleTahtaWrittenBadge" class="badge <?= !empty($tahtaWrittenEnabled) ? 'badge-success' : 'badge-secondary' ?>" style="font-size: 10px;"><?= !empty($tahtaWrittenEnabled) ? 'AKTIF' : 'NONAKTIF' ?></span>
            </label>
        <?php endif; ?>
    </div>

    <!-- Banner Mode Kuas / Stempel -->
    <div id="posBrushBanner" class="pos-brush-banner">
        <div>
            <i class="fa-solid fa-paintbrush"></i>
            <strong>Mode Kuas Aktif:</strong> <span id="posBrushLabel">-</span>
            <span style="opacity: 0.85;">— Klik pos mapel atau area tambah di kartu kelas untuk langsung menempelkan guru ini.</span>
        </div>
        <button type="button" class="btn btn-outline btn-sm" onclick="clearBrush()" style="background: #fff;">
            <i class="fa-solid fa-xmark"></i> Matikan Mode Kuas
        </button>
    </div>

    <!-- PAPAN VISUAL DRAG & DROP -->
    <div id="assignBoardView" class="pos-workspace">
        <!-- PANEL KIRI: BANK GURU & BANK MAPEL -->
        <aside class="pos-bank">
            <div class="pos-bank-tabs">
                <button type="button" id="bankTabTeachers" class="active" onclick="switchBankTab('teachers')">
                    <i class="fa-solid fa-chalkboard-user"></i> Guru (<?= count($teachers) ?>)
                </button>
                <button type="button" id="bankTabSubjects" onclick="switchBankTab('subjects')">
                    <i class="fa-solid fa-book"></i> Mapel (<?= count($subjects) ?>)
                </button>
            </div>

            <!-- Bank Guru -->
            <div id="bankPanelTeachers">
                <div class="pos-bank-controls">
                    <input type="text" id="searchBankTeacher" class="form-control" placeholder="Cari nama / jabatan guru..." style="padding: 7px 10px; font-size: 0.83rem;" oninput="renderBankTeachers()">
                    <div class="pos-chip-row">
                        <button type="button" class="pos-chip active" data-tfilter="all" onclick="setTeacherFilter('all', this)">Semua</button>
                        <button type="button" class="pos-chip" data-tfilter="unassigned" onclick="setTeacherFilter('unassigned', this)">Belum Terplot</button>
                        <button type="button" class="pos-chip" data-tfilter="cross" onclick="setTeacherFilter('cross', this)">Lintas Unit</button>
                    </div>
                </div>
                <div class="pos-bank-list" id="bankTeacherList"></div>
            </div>

            <!-- Bank Mapel -->
            <div id="bankPanelSubjects" style="display: none;">
                <div class="pos-bank-controls">
                    <input type="text" id="searchBankSubject" class="form-control" placeholder="Cari nama / kode mapel..." style="padding: 7px 10px; font-size: 0.83rem;" oninput="renderBankSubjects()">
                    <select id="filterBankSubjectType" class="form-control" style="padding: 6px 10px; font-size: 0.8rem;" onchange="renderBankSubjects()">
                        <option value="">Semua Jenis Mapel</option>
                        <option value="Umum">Umum</option>
                        <option value="Diniyah">Diniyah</option>
                        <option value="Tahfidz">Tahfidz / TAHTA (Tahfidz &amp; Tahsin)</option>
                        <option value="Tahsin">Tahsin</option>
                        <option value="Baca Latin">Baca Latin</option>
                        <option value="National Kurikulum">National Kurikulum</option>
                    </select>
                </div>
                <div class="pos-bank-list" id="bankSubjectList"></div>
            </div>
        </aside>

        <!-- PANEL KANAN: PAPAN POS PER KELAS (OPSI B) -->
        <div>
            <div class="pos-board-filters">
                <select id="boardFilterClass" class="form-control" style="width: 190px; padding: 6px 10px; font-size: 0.84rem;" onchange="renderClassBoard()">
                    <option value="">Semua Kelas (<?= count($classes) ?>)</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= (int)$c['id'] ?>"><?= SecurityHelper::escape($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="boardFilterType" class="form-control" style="width: 170px; padding: 6px 10px; font-size: 0.84rem;" onchange="renderClassBoard()">
                    <option value="">Semua Kategori Mapel</option>
                    <option value="Umum">Umum</option>
                    <option value="Diniyah">Diniyah</option>
                    <option value="Tahfidz">Tahfidz</option>
                    <option value="Tahsin">Tahsin</option>
                    <option value="Baca Latin">Baca Latin</option>
                    <option value="National Kurikulum">National Kurikulum</option>
                </select>
                <input type="text" id="boardSearchSlot" class="form-control" placeholder="Cari mapel atau guru di kelas..." style="flex: 1; min-width: 180px; padding: 6px 10px; font-size: 0.84rem;" oninput="renderClassBoard()">
            </div>

            <div class="pos-classes-grid" id="posClassesGrid"></div>
        </div>
    </div>
    <?php endif; ?>

    <!-- TABEL KLASIK PENUGASAN GURU (Dinonaktifkan, digantikan Papan Visual + Modal Plot Manual) -->
    <div id="assignTableView" style="display: none !important;">
        <div class="card">
            <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <h3 class="card-title" style="display: flex; align-items: center; gap: 8px; font-size: 1.05rem; margin: 0;">
                        <i class="fa-solid fa-chalkboard-teacher" style="color: #0d9488;"></i> Plotting Guru Mengajar per Mapel &amp; Kelas
                    </h3>
                    <div style="font-size: 0.8rem; color: var(--text-muted, #64748b); margin-top: 2px;">
                        Daftar lengkap guru yang ditugaskan mengajar mapel pada masing-masing kelas.
                    </div>
                </div>
                <div style="display: flex; gap: 8px; align-items: center;">
                    <input type="text" id="filterAssign" placeholder="Cari guru, mapel, kelas..." class="form-control" style="width: 240px; padding: 6px 12px; font-size: 0.85rem;" onkeyup="filterAssignments()">
                    <?php if ($canEdit): ?>
                        <button type="button" class="btn btn-primary btn-sm" onclick="openAssignModal()">
                            <i class="fa-solid fa-plus"></i> Plot Guru Baru
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-body" style="padding: 0;">
                <div style="overflow-x: auto;">
                    <table class="table" id="tableAssignments">
                        <thead>
                            <tr>
                                <th style="width: 40px; text-align: center;">No</th>
                                <th>Guru Pengampu</th>
                                <th>Mata Pelajaran</th>
                                <th>Kategori</th>
                                <th>Kelas Diajar</th>
                                <th style="min-width: 210px;">KPI Kelas</th>
                                <th style="width: 140px; text-align: center;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="tableAssignmentsBody">
                            <?php if (empty($assignments)): ?>
                                <tr>
                                    <td colspan="7" style="text-align: center; padding: 36px; color: var(--text-muted, #64748b);">
                                        Belum ada guru yang ditugaskan mengampu mata pelajaran di kelas manapun.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($assignments as $idx => $asg):
                                    $catClass = match($asg['subject_type']) {
                                        'Diniyah' => 'badge-success',
                                        'Tahfidz' => 'badge-accent',
                                        'Tahsin'  => 'badge-info',
                                        'Baca Latin', 'National Kurikulum' => 'badge-warning',
                                        default   => 'badge-secondary'
                                    };
                                ?>
                                    <tr class="asg-row">
                                        <td style="text-align: center;"><?= $idx + 1 ?></td>
                                        <td>
                                            <div style="font-weight: 600; color: var(--text-main, #0f172a);">
                                                <?= SecurityHelper::escape($asg['teacher_name']) ?>
                                                <?php if (!empty($asg['emp_unit_id']) && (int)$asg['emp_unit_id'] !== (int)$unitId): ?>
                                                    <span class="badge badge-info" style="font-size: 10px; margin-left: 4px;">Lintas Unit (<?= SecurityHelper::escape($asg['homebase_unit_code'] ?: 'Unit Lain') ?>)</span>
                                                <?php endif; ?>
                                            </div>
                                            <div style="font-size: 0.8rem; color: var(--text-muted, #64748b);">
                                                NIPY: <?= SecurityHelper::escape($asg['teacher_nipy'] ?: '-') ?> &bull; <?= SecurityHelper::escape($asg['teacher_position'] ?: 'Guru') ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div style="font-weight: 600;"><?= SecurityHelper::escape($asg['subject_name']) ?></div>
                                            <div style="font-size: 0.8rem; color: var(--text-muted, #64748b);">
                                                Kode: <code><?= SecurityHelper::escape($asg['subject_code']) ?></code>
                                            </div>
                                        </td>
                                        <td><span class="badge <?= $catClass ?>"><?= SecurityHelper::escape($asg['subject_type']) ?></span></td>
                                        <td>
                                            <span style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600; color: #0f766e; background: rgba(13, 148, 136, 0.08); padding: 4px 10px; border-radius: 6px; border: 1px solid rgba(13, 148, 136, 0.2);">
                                                <i class="fa-solid fa-door-open"></i> <?= SecurityHelper::escape($asg['class_name']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php
                                                $asgSubText = strtoupper(trim(($asg['subject_name'] ?? '') . ' ' . ($asg['subject_code'] ?? '')));
                                                $asgIsTahta = str_contains($asgSubText, 'TAHTA') || (str_contains($asgSubText, 'TAHFIDZ') && str_contains($asgSubText, 'TAHSIN'));
                                                $ovK = $asg['override_kpi_category'] ?? '';
                                                $ovKT = $asg['override_kpi_tahsin_category'] ?? '';
                                            ?>
                                            <?php if (!empty($kpiStandards)): ?>
                                                <?php if ($asgIsTahta): ?>
                                                    <div style="display:flex; flex-direction:column; gap:4px;">
                                                        <select class="form-control" style="padding:2px 6px; font-size:0.75rem; height:auto;" onchange="updateAssignmentKpi(<?= (int)$asg['id'] ?>, this.value, 'default')">
                                                            <option value="" <?= $ovK === '' ? 'selected' : '' ?>>Tahfidz: (Default)</option>
                                                            <?php foreach ($kpiStandards as $ks): ?>
                                                                <option value="<?= SecurityHelper::escape($ks['kpi_category']) ?>" <?= $ovK === $ks['kpi_category'] ? 'selected' : '' ?>>Tahfidz: <?= SecurityHelper::escape($ks['kpi_category']) ?> (KKM <?= (int)$ks['kkm_score'] ?>)</option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <select class="form-control" style="padding:2px 6px; font-size:0.75rem; height:auto;" onchange="updateAssignmentKpi(<?= (int)$asg['id'] ?>, this.value, 'tahsin')">
                                                            <option value="" <?= $ovKT === '' ? 'selected' : '' ?>>Tahsin: (Default)</option>
                                                            <?php foreach ($kpiStandards as $ks): ?>
                                                                <option value="<?= SecurityHelper::escape($ks['kpi_category']) ?>" <?= $ovKT === $ks['kpi_category'] ? 'selected' : '' ?>>Tahsin: <?= SecurityHelper::escape($ks['kpi_category']) ?> (KKM <?= (int)$ks['kkm_score'] ?>)</option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                <?php else: ?>
                                                    <select class="form-control" style="padding:2px 6px; font-size:0.75rem; height:auto;" onchange="updateAssignmentKpi(<?= (int)$asg['id'] ?>, this.value, 'default')">
                                                        <option value="" <?= $ovK === '' ? 'selected' : '' ?>>Ikut Default</option>
                                                        <?php foreach ($kpiStandards as $ks): ?>
                                                            <option value="<?= SecurityHelper::escape($ks['kpi_category']) ?>" <?= $ovK === $ks['kpi_category'] ? 'selected' : '' ?>><?= SecurityHelper::escape($ks['kpi_category']) ?> (KKM <?= (int)$ks['kkm_score'] ?>)</option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span style="font-size:0.78rem; color:#94a3b8;">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align: center;">
                                            <?php if ($canEdit): ?>
                                                <form action="<?= $baseUrl ?>/subjects/unassign-teacher" method="POST" style="display: inline;" onsubmit="return confirm('Apakah Anda yakin ingin membatalkan penugasan guru ini?');">
                                                    <?= CSRF::field() ?>
                                                    <input type="hidden" name="assignment_id" value="<?= $asg['id'] ?>">
                                                    <button type="submit" class="btn btn-outline btn-sm" style="color: #ef4444; border-color: rgba(239, 68, 68, 0.3);">
                                                        <i class="fa-solid fa-user-minus"></i> Unassign
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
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

<!-- SECTION 2: MASTER MATA PELAJARAN & PAPAN KPI DEPUTI -->
<div id="sectionMaster" style="display: none;">
    <?php if ($canEdit): ?>
    <div class="pos-toolbar">
        <div style="font-size: 0.84rem; color: var(--text-muted, #64748b);">
            <i class="fa-solid fa-bullseye" style="color: #7c3aed;"></i>
            Tarik kartu <strong>Mata Pelajaran</strong> antar kolom untuk mengatur kategori <strong>Standar KPI Mutu Deputi</strong> secara instan.
        </div>
        <div class="pos-view-switch">
            <button type="button" id="btnKpiModeBoard" class="active" onclick="setMasterViewMode('board')">
                <i class="fa-solid fa-table-columns"></i> Papan Standar KPI
            </button>
            <button type="button" id="btnKpiModeTable" onclick="setMasterViewMode('table')">
                <i class="fa-solid fa-table-list"></i> Tabel Master Mapel
            </button>
        </div>
    </div>

    <!-- PAPAN KANBAN KPI DEPUTI -->
    <div id="masterKpiBoardView">
        <?php if (empty($kpiStandards)): ?>
            <div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 10px; padding: 12px 14px; margin-bottom: 14px; font-size: 0.84rem; color: #92400e;">
                <i class="fa-solid fa-triangle-exclamation" style="color: #d97706;"></i>
                <strong>Info Standar KPI Deputi:</strong> Deputi Pendidikan belum menetapkan daftar Standar KPI Mutu untuk unit &amp; tahun ajaran ini. Kolom KPI akan otomatis muncul setelah Deputi menetapkannya.
            </div>
        <?php endif; ?>

        <div class="pos-board-filters">
            <input type="text" id="kpiSearchSubject" class="form-control" placeholder="Cari kode atau nama mapel..." style="flex: 1; min-width: 200px; padding: 6px 10px; font-size: 0.84rem;" oninput="renderKpiBoard()">
            <select id="kpiFilterType" class="form-control" style="width: 190px; padding: 6px 10px; font-size: 0.84rem;" onchange="renderKpiBoard()">
                <option value="">Semua Jenis Mapel</option>
                <option value="Umum">Umum</option>
                <option value="Diniyah">Diniyah</option>
                <option value="Tahfidz">Tahfidz</option>
                <option value="Tahsin">Tahsin</option>
                <option value="Baca Latin">Baca Latin</option>
                <option value="National Kurikulum">National Kurikulum</option>
            </select>
            <button type="button" class="btn btn-outline btn-sm" onclick="openBulkSubjectModal()" style="border-color: #0d9488; color: #0f766e;">
                <i class="fa-solid fa-layer-group"></i> Tambah Banyak Mapel
            </button>
            <button type="button" class="btn btn-primary btn-sm" onclick="openSubjectModal()">
                <i class="fa-solid fa-plus"></i> Tambah Mapel Baru
            </button>
        </div>

        <div class="kpi-board-wrap" id="kpiBoardColumns"></div>
    </div>
    <?php endif; ?>

    <!-- TABEL MASTER MAPEL -->
    <div id="masterTableView" style="<?= $canEdit ? 'display: none;' : '' ?>">
        <div class="card">
            <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <h3 class="card-title" style="display: flex; align-items: center; gap: 8px; font-size: 1.05rem; margin: 0;">
                        <i class="fa-solid fa-book-bookmark" style="color: #0d9488;"></i> Master Kurikulum Mata Pelajaran
                    </h3>
                    <div style="font-size: 0.8rem; color: var(--text-muted, #64748b); margin-top: 2px;">
                        Daftar mata pelajaran yang diajarkan pada unit sekolah ini.
                    </div>
                </div>
                <?php if ($canEdit): ?>
                    <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                        <div id="bulkDeleteSubjectsBar" style="display: none; align-items: center; gap: 8px; background: #fef2f2; border: 1px solid #fecaca; padding: 4px 10px; border-radius: 8px;">
                            <span style="font-size: 0.8rem; font-weight: 700; color: #b91c1c;"><span id="bulkDeleteSubjectsCount">0</span> dipilih</span>
                            <button type="button" class="btn btn-danger btn-sm" onclick="confirmBulkDeleteSubjects()">
                                <i class="fa-solid fa-trash-can"></i> Hapus Terpilih
                            </button>
                        </div>
                        <button type="button" class="btn btn-primary btn-sm" onclick="openSubjectModal()">
                            <i class="fa-solid fa-plus"></i> Tambah Mapel Baru
                        </button>
                    </div>
                <?php endif; ?>
            </div>
            <div class="card-body" style="padding: 0;">
                <div style="overflow-x: auto;">
                    <table class="table">
                        <thead>
                            <tr>
                                <?php if ($canEdit): ?>
                                    <th style="width: 38px; text-align: center;">
                                        <input type="checkbox" id="checkAllSubjects" onchange="toggleAllSubjectChecks(this)" title="Pilih Semua">
                                    </th>
                                <?php endif; ?>
                                <th style="width: 120px;">Kode Mapel</th>
                                <th>Nama Mata Pelajaran</th>
                                <th>Kategori / Jenis</th>
                                <th style="text-align: center;">Kelas Diampu</th>
                                <th style="width: 110px; text-align: center;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="tableMasterBody">
                            <?php if (empty($subjects)): ?>
                                <tr>
                                    <td colspan="<?= $canEdit ? 6 : 5 ?>" style="text-align: center; padding: 36px; color: var(--text-muted, #64748b);">
                                        Belum ada mata pelajaran yang didaftarkan pada unit ini.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($subjects as $sub):
                                    $badgeClass = match($sub['type']) {
                                        'Diniyah' => 'badge-success',
                                        'Tahfidz' => 'badge-accent',
                                        'Tahsin'  => 'badge-info',
                                        'Baca Latin', 'National Kurikulum' => 'badge-warning',
                                        default   => 'badge-secondary'
                                    };
                                    $usage = $subjectUsageCount[$sub['id']] ?? 0;
                                ?>
                                    <tr>
                                        <?php if ($canEdit): ?>
                                            <td style="text-align: center;">
                                                <input type="checkbox" class="subject-bulk-check" value="<?= (int)$sub['id'] ?>" onchange="updateBulkDeleteSubjectsBar()" style="accent-color: #ef4444;">
                                            </td>
                                        <?php endif; ?>
                                        <td><code><?= SecurityHelper::escape($sub['code']) ?></code></td>
                                        <td><strong style="color: var(--text-main, #0f172a);"><?= SecurityHelper::escape($sub['name']) ?></strong></td>
                                        <td>
                                            <span class="badge <?= $badgeClass ?>"><?= SecurityHelper::escape($sub['type']) ?></span>
                                            <?php if (!empty($sub['deputi_kpi_category'])): ?>
                                                <?php $std = $kpiMap[$sub['deputi_kpi_category']] ?? null; ?>
                                                <?php if ($std): ?>
                                                    <span class="badge" style="background: #f5f3ff; color: #7c3aed; font-size: 11px; margin-top: 3px; display: inline-flex; align-items: center; gap: 4px; padding: 3px 8px; border-radius: 6px;">
                                                        <i class="fa-solid fa-bullseye"></i> <?= SecurityHelper::escape($sub['deputi_kpi_category']) ?>
                                                        <span style="font-weight: 500; color: #6b21a8; font-size: 10px;">(KKM: <?= (int)$std['kkm_score'] ?>, Lulus: <?= (int)$std['target_achievement_pct'] ?>%)</span>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge" style="background: #fffbeb; color: #b45309; font-size: 10px; margin-top: 3px; display: inline-block;">
                                                        <i class="fa-solid fa-triangle-exclamation"></i> <?= SecurityHelper::escape($sub['deputi_kpi_category']) ?> (Standar Belum Diset)
                                                    </span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align: center;">
                                            <?php if ($usage > 0): ?>
                                                <span class="badge badge-info" style="font-weight: 600;"><?= $usage ?> Kelas</span>
                                            <?php else: ?>
                                                <span style="font-size: 0.8rem; color: var(--text-muted, #94a3b8);">Belum ada kelas</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align: center;">
                                            <?php if ($canEdit): ?>
                                                <div style="display: inline-flex; gap: 4px;">
                                                    <button type="button" class="btn btn-outline btn-sm" onclick='editSubject(<?= json_encode($sub) ?>)' title="Edit Mapel">
                                                        <i class="fa-solid fa-pen-to-square"></i> Edit
                                                    </button>
                                                    <button type="button" class="btn btn-outline btn-sm" style="color: #ef4444; border-color: rgba(239, 68, 68, 0.35);" onclick="confirmDeleteSubject(<?= (int)$sub['id'] ?>, <?= htmlspecialchars(json_encode($sub['name']), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($sub['code']), ENT_QUOTES) ?>)" title="Hapus Mapel">
                                                        <i class="fa-solid fa-trash-can"></i>
                                                    </button>
                                                </div>
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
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

<!-- Modal Form Tambah/Edit Mapel -->
<?php if ($canEdit): ?>
<div class="modal-overlay" id="subjectModal">
    <div class="modal-container" style="max-width: 480px;">
        <form method="POST" action="<?= $baseUrl ?>/subjects/save">
            <?= CSRF::field() ?>
            <input type="hidden" name="id" id="sub_id" value="0">

            <div class="modal-header">
                <h3 class="card-title" id="modalSubTitle">Tambah Mata Pelajaran</h3>
                <button type="button" class="btn btn-outline btn-sm" onclick="closeSubjectModal()">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group" style="margin-bottom: 14px;">
                    <label class="form-label" style="font-weight: 600;">Kode Mapel <span style="color: #ef4444;">*</span></label>
                    <input type="text" name="code" id="sub_code" class="form-control" required placeholder="Contoh: SD-MAT">
                </div>
                <div class="form-group" style="margin-bottom: 14px;">
                    <label class="form-label" style="font-weight: 600;">Nama Mata Pelajaran <span style="color: #ef4444;">*</span></label>
                    <input type="text" name="name" id="sub_name" class="form-control" required placeholder="Contoh: Matematika">
                </div>
                <div class="form-group" style="margin-bottom: 14px;">
                    <label class="form-label" style="font-weight: 600;">Kategori / Jenis Mapel <span style="color: #ef4444;">*</span></label>
                    <select name="type" id="sub_type" class="form-control" required>
                        <option value="Umum">Umum</option>
                        <option value="Diniyah">Diniyah</option>
                        <option value="Tahfidz">Tahfidz / TAHTA (Tahfidz &amp; Tahsin)</option>
                        <option value="Tahsin">Tahsin</option>
                        <option value="Baca Latin">Baca Latin (Khusus TK)</option>
                        <option value="National Kurikulum">National Kurikulum (Khusus TK)</option>
                    </select>
                </div>
                <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:10px 12px; font-size:0.78rem; color:#64748b;">
                    <i class="fa-solid fa-circle-info" style="color:#0d9488; margin-right:4px;"></i>
                    Standar KPI Deputi dapat diatur per kelas pada <strong>Papan Pos Mapel</strong> atau melalui tab <strong>Master Mapel &amp; KPI Deputi</strong>.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeSubjectModal()">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Simpan Mapel</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Penugasan Guru ke Mapel & Kelas (Fallback Manual) -->
<div class="modal-overlay" id="assignModal">
    <div class="modal-container" style="max-width: 520px;">
        <form method="POST" action="<?= $baseUrl ?>/subjects/assign-teacher">
            <?= CSRF::field() ?>
            <div class="modal-header">
                <h3 class="card-title">Tugaskan Guru ke Mapel &amp; Kelas</h3>
                <button type="button" class="btn btn-outline btn-sm" onclick="closeAssignModal()">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label" style="font-weight: 600;">Mata Pelajaran <span style="color: #ef4444;">*</span></label>
                    <select name="subject_id" id="assign_subject_id" class="form-control" required onchange="updateAssignModalTahtaState()">
                        <option value="">-- Pilih Mata Pelajaran --</option>
                        <?php foreach ($subjects as $s): ?>
                            <option value="<?= $s['id'] ?>"><?= SecurityHelper::escape($s['name']) ?> (<?= SecurityHelper::escape($s['code']) ?> - <?= SecurityHelper::escape($s['type']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 16px;">
                    <label class="form-label" style="font-weight: 600;">Kelas yang Diajar <span style="color: #ef4444;">*</span></label>
                    <select name="class_id" id="assign_class_id" class="form-control" required onchange="updateAssignModalTahtaState()">
                        <option value="">-- Pilih Kelas --</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= SecurityHelper::escape($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div id="assignHalaqahInfo" style="display:none; background:#f0fdfa; border:1px solid #99f6e4; border-radius:8px; padding:10px 12px; margin-bottom:14px; font-size:0.82rem; color:#0f766e;"></div>
                <div class="form-group" style="margin-bottom: 16px;" id="assignTeacherWrap">
                    <label class="form-label" style="font-weight: 600;">Pilih Guru Pengampu <span id="assignTeacherReq" style="color: #ef4444;">*</span></label>
                    <select name="employee_id" id="assign_employee_id" class="form-control" required>
                        <option value="">-- Pilih Guru Pengampu --</option>
                        <?php foreach ($teachers as $t): ?>
                            <?php $isCross = !empty($t['emp_unit_id']) && (int)$t['emp_unit_id'] !== (int)$unitId; ?>
                            <option value="<?= $t['id'] ?>">
                                <?= SecurityHelper::escape($t['nama']) ?> (<?= SecurityHelper::escape($t['position'] ?: 'Guru') ?>)<?= $isCross ? ' [Lintas Unit: ' . SecurityHelper::escape($t['homebase_unit_code'] ?: 'Lainnya') . ']' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if (!empty($kpiStandards)): ?>
                    <div id="assignKpiGroup" style="display:grid; grid-template-columns:1fr; gap:10px; margin-bottom:6px;">
                        <div class="form-group" style="margin:0;">
                            <label class="form-label" id="assignKpiLabel" style="font-weight: 600; font-size:0.84rem;">Standar KPI Kelas (Opsional)</label>
                            <select name="deputi_kpi_category" id="assign_kpi_default" class="form-control">
                                <option value="">-- Ikut Default Mapel --</option>
                                <?php foreach ($kpiStandards as $ks): ?>
                                    <option value="<?= SecurityHelper::escape($ks['kpi_category']) ?>">
                                        <?= SecurityHelper::escape($ks['kpi_category']) ?> (KKM <?= (int)$ks['kkm_score'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group" id="assignKpiTahsinWrap" style="margin:0; display:none;">
                            <label class="form-label" style="font-weight: 600; font-size:0.84rem; color:#0f766e;">KPI Tahsin Kelas (Opsional)</label>
                            <select name="deputi_kpi_tahsin_category" id="assign_kpi_tahsin" class="form-control">
                                <option value="">-- Ikut Default Tahsin --</option>
                                <?php foreach ($kpiStandards as $ks): ?>
                                    <option value="<?= SecurityHelper::escape($ks['kpi_category']) ?>">
                                        Tahsin: <?= SecurityHelper::escape($ks['kpi_category']) ?> (KKM <?= (int)$ks['kkm_score'] ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeAssignModal()">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Simpan Penugasan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Quick Subject Picker (saat drop Guru ke kartu kelas) -->
<div class="modal-overlay" id="quickSubjectModal">
    <div class="modal-container" style="max-width: 500px;">
        <div class="modal-header">
            <h3 class="card-title" id="quickSubTitle">Pilih Mapel untuk Guru</h3>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeQuickSubjectModal()">&times;</button>
        </div>
        <div class="modal-body">
            <div id="quickSubInfo" style="font-size: 0.84rem; color: #0f766e; background: rgba(13, 148, 136, 0.08); padding: 8px 12px; border-radius: 8px; margin-bottom: 12px;"></div>
            <input type="text" id="quickSubSearch" class="form-control" placeholder="Cari mapel..." style="margin-bottom: 10px; font-size: 0.85rem;" oninput="renderQuickSubjectList()">
            <div id="quickSubList" style="max-height: 290px; overflow-y: auto; display: flex; flex-direction: column; gap: 6px;"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeQuickSubjectModal()">Batal</button>
            <button type="button" class="btn btn-primary" onclick="submitQuickSubjects()"><i class="fa-solid fa-check"></i> Tambahkan &amp; Simpan</button>
        </div>
    </div>
</div>

<!-- Modal Terapkan Paralel ke Kelas Lain -->
<div class="modal-overlay" id="parallelModal">
    <div class="modal-container" style="max-width: 480px;">
        <div class="modal-header">
            <h3 class="card-title">Terapkan ke Kelas Paralel</h3>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeParallelModal()">&times;</button>
        </div>
        <div class="modal-body">
            <div id="parallelInfo" style="font-size: 0.84rem; color: #0f766e; background: rgba(13, 148, 136, 0.08); padding: 8px 12px; border-radius: 8px; margin-bottom: 12px;"></div>
            <div id="parallelClassList" style="max-height: 280px; overflow-y: auto; display: flex; flex-direction: column; gap: 6px;"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeParallelModal()">Batal</button>
            <button type="button" class="btn btn-primary" onclick="submitParallelClasses()"><i class="fa-solid fa-copy"></i> Terapkan Terpilih</button>
        </div>
    </div>
</div>

<!-- Modal Salin Susunan Mapel dari Kelas Lain -->
<div class="modal-overlay" id="copyClassModal">
    <div class="modal-container" style="max-width: 460px;">
        <div class="modal-header">
            <h3 class="card-title">Salin Susunan Mapel &amp; Guru</h3>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeCopyClassModal()">&times;</button>
        </div>
        <div class="modal-body">
            <div id="copyClassTargetInfo" style="font-size: 0.85rem; margin-bottom: 12px; font-weight: 600;"></div>
            <div class="form-group" style="margin-bottom: 12px;">
                <label class="form-label" style="font-weight: 600;">Salin dari Kelas Sumber:</label>
                <select id="copySourceClassId" class="form-control"></select>
            </div>
            <label style="display: flex; align-items: center; gap: 8px; font-size: 0.84rem; cursor: pointer;">
                <input type="checkbox" id="copyOverwriteCheck">
                <span>Timpa guru jika mapel yang sama sudah ada di kelas tujuan</span>
            </label>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeCopyClassModal()">Batal</button>
            <button type="button" class="btn btn-primary" onclick="submitCopyClass()"><i class="fa-solid fa-clone"></i> Salin Sekarang</button>
        </div>
    </div>
</div>

<!-- Hidden Form Hapus Mapel -->
<form id="deleteSubjectForm" method="POST" action="<?= $baseUrl ?>/subjects/delete" style="display: none;">
    <?= CSRF::field() ?>
    <input type="hidden" name="id" id="del_sub_id" value="0">
</form>
<form id="bulkDeleteSubjectsForm" method="POST" action="<?= $baseUrl ?>/subjects/delete-bulk" style="display: none;">
    <?= CSRF::field() ?>
    <div id="bulkDeleteSubjectsInputs"></div>
</form>

<!-- Modal Tambah Banyak Mapel Sekaligus -->
<div class="modal-overlay" id="bulkSubjectModal">
    <div class="modal-container" style="max-width: 880px; max-height: 90vh; display: flex; flex-direction: column;">
        <form method="POST" action="<?= $baseUrl ?>/subjects/save-bulk" style="display: flex; flex-direction: column; overflow: hidden; height: 100%;">
            <?= CSRF::field() ?>
            <div class="modal-header">
                <h3 class="card-title"><i class="fa-solid fa-layer-group" style="color: #0d9488;"></i> Tambah Banyak Mata Pelajaran Sekaligus</h3>
                <button type="button" class="btn btn-outline btn-sm" onclick="closeBulkSubjectModal()">&times;</button>
            </div>
            <div class="modal-body" style="overflow-y: auto; flex: 1;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 12px;">
                    <div style="display: inline-flex; gap: 6px;">
                        <button type="button" id="btnBulkTabGrid" class="btn btn-primary btn-sm" onclick="switchBulkTab('grid')">Grid Multi-Baris</button>
                        <button type="button" id="btnBulkTabPaste" class="btn btn-outline btn-sm" onclick="switchBulkTab('paste')">Tempel Cepat (Daftar Nama)</button>
                    </div>
                    <div id="bulkGridActions" style="display: flex; gap: 6px;">
                        <button type="button" class="btn btn-outline btn-sm" onclick="addBulkRows(1)"><i class="fa-solid fa-plus"></i> +1 Baris</button>
                        <button type="button" class="btn btn-outline btn-sm" onclick="addBulkRows(5)"><i class="fa-solid fa-plus"></i> +5 Baris</button>
                    </div>
                </div>

                <!-- Tab Paste Cepat -->
                <div id="bulkPastePane" style="display: none; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; margin-bottom: 14px;">
                    <div style="font-size: 0.84rem; font-weight: 600; color: #0f172a; margin-bottom: 6px;">Tempel Daftar Nama Mapel (1 mapel per baris):</div>
                    <textarea id="bulkPasteTextarea" class="form-control" rows="6" placeholder="Matematika&#10;Bahasa Indonesia&#10;Bahasa Inggris&#10;IPA&#10;Pendidikan Agama Islam"></textarea>
                    <div style="display: flex; gap: 10px; align-items: center; margin-top: 10px; flex-wrap: wrap;">
                        <select id="bulkPasteDefaultType" class="form-control" style="width: 210px;">
                            <option value="Umum">Jenis: Umum</option>
                            <option value="Diniyah">Jenis: Diniyah</option>
                            <option value="Tahfidz">Jenis: Tahfidz / TAHTA</option>
                            <option value="Tahsin">Jenis: Tahsin</option>
                            <option value="Baca Latin">Jenis: Baca Latin</option>
                            <option value="National Kurikulum">Jenis: National Kurikulum</option>
                        </select>
                        <button type="button" class="btn btn-primary btn-sm" onclick="generateRowsFromPaste()">
                            <i class="fa-solid fa-wand-magic-sparkles"></i> Masukkan ke Grid
                        </button>
                    </div>
                </div>

                <!-- Tab Grid Multi-Baris -->
                <div id="bulkGridPane">
                    <div style="font-size: 0.8rem; color: #64748b; margin-bottom: 8px;">
                        <i class="fa-solid fa-circle-info" style="color: #0d9488;"></i>
                        <strong>Kode Mapel</strong> boleh dikosongkan (otomatis dibuat dari kode unit + inisial nama). Pengaturan <strong>Standar KPI Deputi</strong> dilakukan melalui <strong>Papan Kanban KPI</strong> atau <strong>Papan Pos Mapel</strong>.
                    </div>
                    <div style="overflow-x: auto;">
                        <table class="table" style="margin: 0;">
                            <thead>
                                <tr>
                                    <th style="width: 36px; text-align: center;">No</th>
                                    <th style="width: 150px;">Kode (Opsional)</th>
                                    <th>Nama Mata Pelajaran <span style="color: #ef4444;">*</span></th>
                                    <th style="width: 200px;">Jenis Mapel</th>
                                    <th style="width: 46px;"></th>
                                </tr>
                            </thead>
                            <tbody id="bulkSubjectTbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeBulkSubjectModal()">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Simpan Semua Mapel</button>
            </div>
        </form>
    </div>
</div>

<!-- Toast Notification + Undo -->
<div id="posToast" class="pos-toast">
    <span id="posToastMsg" style="flex: 1;"></span>
    <button type="button" id="posToastUndoBtn" class="pos-toast-undo" style="display: none;" onclick="executeUndo()">Urungkan</button>
    <button type="button" onclick="hideToast()" style="background: transparent; border: none; color: #94a3b8; cursor: pointer; font-size: 1rem;">&times;</button>
</div>
<?php endif; ?>

<script>
const POS_DATA = {
    baseUrl: <?= json_encode($baseUrl) ?>,
    unitId: <?= (int)$unitId ?>,
    csrfToken: <?= json_encode(CSRF::token()) ?>,
    canEdit: <?= $canEdit ? 'true' : 'false' ?>,
    subjects: <?= json_encode(array_values($subjects), JSON_UNESCAPED_UNICODE) ?>,
    teachers: <?= json_encode(array_values($teachers), JSON_UNESCAPED_UNICODE) ?>,
    classes: <?= json_encode(array_values($classes), JSON_UNESCAPED_UNICODE) ?>,
    assignments: <?= json_encode(array_values($assignments), JSON_UNESCAPED_UNICODE) ?>,
    kpiStandards: <?= json_encode(array_values($kpiStandards), JSON_UNESCAPED_UNICODE) ?>,
    scheduleCounts: <?= json_encode($scheduleCounts, JSON_UNESCAPED_UNICODE) ?>,
    halaqahByClass: <?= json_encode($halaqahByClass ?? [], JSON_UNESCAPED_UNICODE) ?>
};

let teacherFilterMode = 'all';
let activeBrushTeacherId = null; // Mode Kuas / Stempel
let pendingSlotsByClass = {}; // { classId: [subjectObj, ...] }
let dragPayload = null; // { kind: 'teacher'|'subject'|'kpi_subject', id: int }
let lastUndoHandler = null;
let toastTimer = null;

// Modal state
let quickModalContext = { employeeId: 0, classId: 0 };
let parallelModalContext = { employeeId: 0, subjectId: 0, sourceClassId: 0 };
let copyModalTargetClassId = 0;

function esc(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function getInitials(name) {
    const parts = String(name || '?').trim().split(/\s+/);
    return ((parts[0]?.[0] || '') + (parts[1]?.[0] || '')).toUpperCase() || '?';
}

function avatarColor(id) {
    const colors = ['#0d9488', '#6366f1', '#0ea5e9', '#10b981', '#8b5cf6', '#f59e0b', '#ec4899', '#3b82f6'];
    return colors[Math.abs(parseInt(id, 10) || 0) % colors.length];
}

function typeBadgeClass(type) {
    if (type === 'Diniyah') return 'badge-success';
    if (type === 'Tahfidz') return 'badge-accent';
    if (type === 'Tahsin') return 'badge-info';
    if (type === 'Baca Latin' || type === 'National Kurikulum') return 'badge-warning';
    return 'badge-secondary';
}

function slotCatClass(type) {
    if (!type) return 'cat-Umum';
    return 'cat-' + String(type).split(' ')[0];
}

async function postApi(path, params) {
    const body = new URLSearchParams();
    body.append('csrf_token', POS_DATA.csrfToken);
    if (POS_DATA.unitId) body.append('unit_id', String(POS_DATA.unitId));
    Object.keys(params || {}).forEach(k => {
        const val = params[k];
        if (Array.isArray(val)) {
            val.forEach(item => body.append(k + '[]', String(item)));
        } else if (val !== undefined && val !== null) {
            body.append(k, String(val));
        }
    });

    const res = await fetch(POS_DATA.baseUrl + path, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            'X-CSRF-TOKEN': POS_DATA.csrfToken
        },
        body: body.toString()
    });
    const data = await res.json().catch(() => ({ ok: false, message: 'Respon server tidak valid.' }));
    if (!res.ok || !data.ok) {
        throw new Error(data.message || 'Gagal memproses permintaan.');
    }
    return data;
}

function showToast(msg, undoFn = null, isError = false) {
    const el = document.getElementById('posToast');
    const msgEl = document.getElementById('posToastMsg');
    const undoBtn = document.getElementById('posToastUndoBtn');
    if (!el) return;

    msgEl.textContent = msg;
    el.className = 'pos-toast show' + (isError ? ' error' : '');
    lastUndoHandler = undoFn;
    undoBtn.style.display = undoFn ? 'inline-block' : 'none';

    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        hideToast();
    }, 7000);
}

function hideToast() {
    const el = document.getElementById('posToast');
    if (el) el.classList.remove('show');
    lastUndoHandler = null;
}

async function executeUndo() {
    if (!lastUndoHandler) return;
    const fn = lastUndoHandler;
    lastUndoHandler = null;
    hideToast();
    try {
        await fn();
    } catch (err) {
        showToast(err.message || 'Gagal mengurungkan aksi.', null, true);
    }
}

function switchTab(tab) {
    const secAssign = document.getElementById('sectionAssign');
    const secMaster = document.getElementById('sectionMaster');
    const btnAssign = document.getElementById('tabBtnAssign');
    const btnMaster = document.getElementById('tabBtnMaster');

    if (tab === 'assign') {
        secAssign.style.display = 'block';
        secMaster.style.display = 'none';
        btnAssign.className = 'btn btn-primary btn-sm';
        btnMaster.className = 'btn btn-outline btn-sm';
    } else {
        secAssign.style.display = 'none';
        secMaster.style.display = 'block';
        btnAssign.className = 'btn btn-outline btn-sm';
        btnMaster.className = 'btn btn-primary btn-sm';
        if (POS_DATA.canEdit) renderKpiBoard();
        renderClassicMasterTable();
    }
}

function setAssignViewMode(mode) {
    const board = document.getElementById('assignBoardView');
    const table = document.getElementById('assignTableView');
    const btnB = document.getElementById('btnModeBoard');
    const btnT = document.getElementById('btnModeTable');
    if (!board || !table) return;
    if (mode === 'board') {
        board.style.display = '';
        table.style.display = 'none';
        btnB.classList.add('active');
        btnT.classList.remove('active');
    } else {
        board.style.display = 'none';
        table.style.display = '';
        btnB.classList.remove('active');
        btnT.classList.add('active');
    }
}

function setMasterViewMode(mode) {
    const board = document.getElementById('masterKpiBoardView');
    const table = document.getElementById('masterTableView');
    const btnB = document.getElementById('btnKpiModeBoard');
    const btnT = document.getElementById('btnKpiModeTable');
    if (!board || !table) return;
    if (mode === 'board') {
        board.style.display = '';
        table.style.display = 'none';
        btnB.classList.add('active');
        btnT.classList.remove('active');
    } else {
        board.style.display = 'none';
        table.style.display = '';
        btnB.classList.remove('active');
        btnT.classList.add('active');
        renderClassicMasterTable();
    }
}

function switchBankTab(tab) {
    const pT = document.getElementById('bankPanelTeachers');
    const pS = document.getElementById('bankPanelSubjects');
    const bT = document.getElementById('bankTabTeachers');
    const bS = document.getElementById('bankTabSubjects');
    if (tab === 'teachers') {
        pT.style.display = '';
        pS.style.display = 'none';
        bT.classList.add('active');
        bS.classList.remove('active');
    } else {
        pT.style.display = 'none';
        pS.style.display = '';
        bT.classList.remove('active');
        bS.classList.add('active');
    }
}

function setTeacherFilter(mode, btn) {
    teacherFilterMode = mode;
    document.querySelectorAll('[data-tfilter]').forEach(el => el.classList.remove('active'));
    if (btn) btn.classList.add('active');
    renderBankTeachers();
}

function toggleBrushTeacher(empId) {
    if (activeBrushTeacherId === empId) {
        clearBrush();
        return;
    }
    const t = POS_DATA.teachers.find(x => Number(x.id) === Number(empId));
    if (!t) return;
    activeBrushTeacherId = Number(empId);
    const banner = document.getElementById('posBrushBanner');
    const label = document.getElementById('posBrushLabel');
    if (banner && label) {
        label.textContent = t.nama + (t.position ? ' (' + t.position + ')' : '');
        banner.classList.add('active');
    }
    renderBankTeachers();
}

function clearBrush() {
    activeBrushTeacherId = null;
    const banner = document.getElementById('posBrushBanner');
    if (banner) banner.classList.remove('active');
    renderBankTeachers();
}

function getTeacherLoadMap() {
    const map = {};
    POS_DATA.assignments.forEach(a => {
        const eid = Number(a.employee_id);
        map[eid] = (map[eid] || 0) + 1;
    });
    return map;
}

function renderStatsAndTables() {
    const totalMapel = POS_DATA.subjects.length;
    const totalAsg = POS_DATA.assignments.length;
    const uniqueT = new Set(POS_DATA.assignments.map(a => Number(a.employee_id))).size;
    const uniqueC = new Set(POS_DATA.assignments.map(a => Number(a.class_id))).size;

    const elM = document.getElementById('statTotalMapel');
    const elA = document.getElementById('statTotalPenugasan');
    const elT = document.getElementById('statUniqueTeachers');
    const elC = document.getElementById('statUniqueClasses');
    const bA = document.getElementById('badgeTabAssign');
    const bM = document.getElementById('badgeTabMaster');

    if (elM) elM.textContent = totalMapel;
    if (elA) elA.textContent = totalAsg;
    if (elT) elT.textContent = uniqueT;
    if (elC) elC.textContent = uniqueC + ' / ' + POS_DATA.classes.length;
    if (bA) bA.textContent = totalAsg;
    if (bM) bM.textContent = totalMapel;

    renderClassicAssignmentTable();
    renderClassicMasterTable();
}

function renderClassicAssignmentTable() {
    const tbody = document.getElementById('tableAssignmentsBody');
    if (!tbody) return;
    if (!POS_DATA.assignments.length) {
        tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; padding:36px; color:#64748b;">Belum ada guru yang ditugaskan mengampu mata pelajaran di kelas manapun.</td></tr>';
        return;
    }
    tbody.innerHTML = POS_DATA.assignments.map((asg, idx) => {
        const isCross = asg.emp_unit_id && Number(asg.emp_unit_id) !== Number(POS_DATA.unitId);
        const crossBadge = isCross ? `<span class="badge badge-info" style="font-size:10px; margin-left:4px;">Lintas Unit (${esc(asg.homebase_unit_code || 'Unit Lain')})</span>` : '';
        const actionHtml = POS_DATA.canEdit
            ? `<button type="button" class="btn btn-outline btn-sm" style="color:#ef4444; border-color:rgba(239,68,68,0.3);" onclick="handleUnassign(${Number(asg.id)})"><i class="fa-solid fa-user-minus"></i> Unassign</button>`
            : '-';
        const subText = ((asg.subject_name || '') + ' ' + (asg.subject_code || '')).toUpperCase();
        const isTahta = subText.includes('TAHTA') || (subText.includes('TAHFIDZ') && subText.includes('TAHSIN'));
        const ovK = asg.override_kpi_category || '';
        const ovKT = asg.override_kpi_tahsin_category || '';
        let kpiCellHtml = '<span style="font-size:0.78rem; color:#94a3b8;">-</span>';
        if (POS_DATA.kpiStandards && POS_DATA.kpiStandards.length > 0) {
            if (isTahta) {
                const tOpts = [`<option value=""${ovK === '' ? ' selected' : ''}>Tahfidz: (Default)</option>`]
                    .concat(POS_DATA.kpiStandards.map(k => `<option value="${esc(k.kpi_category)}"${ovK === k.kpi_category ? ' selected' : ''}>Tahfidz: ${esc(k.kpi_category)} (KKM ${parseInt(k.kkm_score, 10)})</option>`)).join('');
                const thOpts = [`<option value=""${ovKT === '' ? ' selected' : ''}>Tahsin: (Default)</option>`]
                    .concat(POS_DATA.kpiStandards.map(k => `<option value="${esc(k.kpi_category)}"${ovKT === k.kpi_category ? ' selected' : ''}>Tahsin: ${esc(k.kpi_category)} (KKM ${parseInt(k.kkm_score, 10)})</option>`)).join('');
                kpiCellHtml = `<div style="display:flex; flex-direction:column; gap:4px;">
                    <select class="form-control" style="padding:2px 6px; font-size:0.75rem; height:auto;" onchange="updateAssignmentKpi(${Number(asg.id)}, this.value, 'default')">${tOpts}</select>
                    <select class="form-control" style="padding:2px 6px; font-size:0.75rem; height:auto;" onchange="updateAssignmentKpi(${Number(asg.id)}, this.value, 'tahsin')">${thOpts}</select>
                </div>`;
            } else {
                const opts = [`<option value=""${ovK === '' ? ' selected' : ''}>Ikut Default</option>`]
                    .concat(POS_DATA.kpiStandards.map(k => `<option value="${esc(k.kpi_category)}"${ovK === k.kpi_category ? ' selected' : ''}>${esc(k.kpi_category)} (KKM ${parseInt(k.kkm_score, 10)})</option>`)).join('');
                kpiCellHtml = `<select class="form-control" style="padding:2px 6px; font-size:0.75rem; height:auto;" onchange="updateAssignmentKpi(${Number(asg.id)}, this.value, 'default')">${opts}</select>`;
            }
        }
        return `<tr class="asg-row">
            <td style="text-align:center;">${idx + 1}</td>
            <td>
                <div style="font-weight:600;">${esc(asg.teacher_name)} ${crossBadge}</div>
                <div style="font-size:0.8rem; color:#64748b;">NIPY: ${esc(asg.teacher_nipy || '-')} &bull; ${esc(asg.teacher_position || 'Guru')}</div>
            </td>
            <td>
                <div style="font-weight:600;">${esc(asg.subject_name)}</div>
                <div style="font-size:0.8rem; color:#64748b;">Kode: <code>${esc(asg.subject_code)}</code></div>
            </td>
            <td><span class="badge ${typeBadgeClass(asg.subject_type)}">${esc(asg.subject_type)}</span></td>
            <td><span style="display:inline-flex; align-items:center; gap:6px; font-weight:600; color:#0f766e; background:rgba(13,148,136,0.08); padding:4px 10px; border-radius:6px; border:1px solid rgba(13,148,136,0.2);"><i class="fa-solid fa-door-open"></i> ${esc(asg.class_name)}</span></td>
            <td>${kpiCellHtml}</td>
            <td style="text-align:center;">${actionHtml}</td>
        </tr>`;
    }).join('');
    filterAssignments();
}

function isTahtaSubjectObj(s) {
    const txt = ((s?.name || '') + ' ' + (s?.code || '')).toUpperCase();
    return txt.includes('TAHTA') || (txt.includes('TAHFIDZ') && txt.includes('TAHSIN'));
}

function buildSubjectKpiIndex() {
    const map = {};
    (POS_DATA.assignments || []).forEach(a => {
        const sid = Number(a.subject_id);
        if (!sid) return;
        if (!map[sid]) {
            map[sid] = {
                uniqueClassIds: new Set(),
                classesMap: {},
                byKpi: {},
                hasAnyClassKpi: false
            };
        }
        const entry = map[sid];
        const cid = Number(a.class_id);
        const cname = a.class_name || ('Kelas #' + cid);
        entry.uniqueClassIds.add(cid);

        if (!entry.classesMap[cid]) {
            entry.classesMap[cid] = {
                name: cname,
                ovDef: a.override_kpi_category || '',
                ovTahsin: a.override_kpi_tahsin_category || ''
            };
        } else {
            if (a.override_kpi_category) entry.classesMap[cid].ovDef = a.override_kpi_category;
            if (a.override_kpi_tahsin_category) entry.classesMap[cid].ovTahsin = a.override_kpi_tahsin_category;
        }
    });

    Object.values(map).forEach(entry => {
        Object.values(entry.classesMap).forEach(cls => {
            if (cls.ovDef) {
                if (!entry.byKpi[cls.ovDef]) {
                    entry.byKpi[cls.ovDef] = { defaultClasses: new Set(), tahsinClasses: new Set() };
                }
                entry.byKpi[cls.ovDef].defaultClasses.add(cls.name);
                entry.hasAnyClassKpi = true;
            }
            if (cls.ovTahsin) {
                if (!entry.byKpi[cls.ovTahsin]) {
                    entry.byKpi[cls.ovTahsin] = { defaultClasses: new Set(), tahsinClasses: new Set() };
                }
                entry.byKpi[cls.ovTahsin].tahsinClasses.add(cls.name);
                entry.hasAnyClassKpi = true;
            }
        });
    });

    return map;
}

function renderClassicMasterTable() {
    const tbody = document.getElementById('tableMasterBody');
    if (!tbody) return;
    if (!POS_DATA.subjects.length) return;
    const kpiMap = {};
    POS_DATA.kpiStandards.forEach(k => { kpiMap[k.kpi_category] = k; });
    const kpiIndex = buildSubjectKpiIndex();

    tbody.innerHTML = POS_DATA.subjects.map(sub => {
        const info = kpiIndex[Number(sub.id)] || { uniqueClassIds: new Set(), classesMap: {}, byKpi: {}, hasAnyClassKpi: false };
        const u = info.uniqueClassIds.size;
        const isTahta = isTahtaSubjectObj(sub);
        const badges = [];

        if (sub.deputi_kpi_category) {
            const std = kpiMap[sub.deputi_kpi_category];
            const defPrefix = isTahta ? 'Default Tahfidz: ' : (info.hasAnyClassKpi ? 'Default: ' : '');
            if (std) {
                badges.push(`<span class="badge" style="background:#f5f3ff; color:#7c3aed; font-size:11px; display:inline-flex; align-items:center; gap:4px; padding:3px 8px; border-radius:6px;"><i class="fa-solid fa-bullseye"></i> ${defPrefix}${esc(sub.deputi_kpi_category)} <span style="font-weight:500; color:#6b21a8; font-size:10px;">(KKM: ${parseInt(std.kkm_score, 10)}, Lulus: ${parseInt(std.target_achievement_pct, 10)}%)</span></span>`);
            } else {
                badges.push(`<span class="badge" style="background:#fffbeb; color:#b45309; font-size:10px; display:inline-flex; align-items:center; gap:4px;"><i class="fa-solid fa-triangle-exclamation"></i> ${defPrefix}${esc(sub.deputi_kpi_category)} (Standar Belum Diset)</span>`);
            }
        }
        if (isTahta && sub.deputi_kpi_tahsin_category) {
            const stdT = kpiMap[sub.deputi_kpi_tahsin_category];
            if (stdT) {
                badges.push(`<span class="badge" style="background:#f0fdfa; color:#0f766e; font-size:11px; display:inline-flex; align-items:center; gap:4px; padding:3px 8px; border-radius:6px; border:1px solid #99f6e4;"><i class="fa-solid fa-bullseye"></i> Default Tahsin: ${esc(sub.deputi_kpi_tahsin_category)} <span style="font-weight:500; font-size:10px;">(KKM: ${parseInt(stdT.kkm_score, 10)})</span></span>`);
            } else {
                badges.push(`<span class="badge" style="background:#fffbeb; color:#b45309; font-size:10px; display:inline-flex; align-items:center; gap:4px;"><i class="fa-solid fa-triangle-exclamation"></i> Default Tahsin: ${esc(sub.deputi_kpi_tahsin_category)}</span>`);
            }
        }

        Object.entries(info.byKpi).forEach(([kpiName, kEntry]) => {
            const std = kpiMap[kpiName];
            const kkmInfo = std ? ` <span style="font-weight:500; font-size:10px;">(KKM: ${parseInt(std.kkm_score, 10)})</span>` : '';
            if (kEntry.defaultClasses.size > 0) {
                const clsList = Array.from(kEntry.defaultClasses).join(', ');
                const prefix = isTahta ? 'Tahfidz: ' : 'Per Kelas: ';
                badges.push(`<span class="badge" style="background:#eef2ff; color:#4338ca; border:1px solid #c7d2fe; font-size:11px; display:inline-flex; align-items:center; gap:4px; padding:3px 8px; border-radius:6px;"><i class="fa-solid fa-layer-group"></i> ${prefix}${esc(kpiName)}${kkmInfo} <span style="color:#475569; font-weight:600;">(${esc(clsList)})</span></span>`);
            }
            if (isTahta && kEntry.tahsinClasses.size > 0) {
                const clsListT = Array.from(kEntry.tahsinClasses).join(', ');
                badges.push(`<span class="badge" style="background:#f0fdfa; color:#0f766e; border:1px solid #99f6e4; font-size:11px; display:inline-flex; align-items:center; gap:4px; padding:3px 8px; border-radius:6px;"><i class="fa-solid fa-layer-group"></i> Tahsin: ${esc(kpiName)}${kkmInfo} <span style="color:#475569; font-weight:600;">(${esc(clsListT)})</span></span>`);
            }
        });

        const kpiBadgesHtml = badges.length > 0
            ? `<div style="display:flex; flex-wrap:wrap; gap:4px; align-items:center; margin-top:4px;">${badges.join('')}</div>`
            : '';

        const editBtn = POS_DATA.canEdit
            ? `<div style="display:inline-flex; gap:4px;">
                <button type="button" class="btn btn-outline btn-sm" onclick='editSubject(${JSON.stringify(sub)})'><i class="fa-solid fa-pen-to-square"></i> Edit</button>
                <button type="button" class="btn btn-outline btn-sm" style="color:#ef4444; border-color:rgba(239,68,68,0.35);" title="Hapus Mapel" onclick='confirmDeleteSubject(${Number(sub.id)}, ${JSON.stringify(sub.name)}, ${JSON.stringify(sub.code)})'><i class="fa-solid fa-trash-can"></i></button>
               </div>`
            : '-';
        const checkCell = POS_DATA.canEdit
            ? `<td style="text-align:center;"><input type="checkbox" class="subject-bulk-check" value="${Number(sub.id)}" onchange="updateBulkDeleteSubjectsBar()" style="accent-color:#ef4444;"></td>`
            : '';
        return `<tr>
            ${checkCell}
            <td><code>${esc(sub.code)}</code></td>
            <td><strong>${esc(sub.name)}</strong></td>
            <td><span class="badge ${typeBadgeClass(sub.type)}">${esc(sub.type)}</span>${kpiBadgesHtml}</td>
            <td style="text-align:center;">${u > 0 ? `<span class="badge badge-info" style="font-weight:600;">${u} Kelas</span>` : '<span style="font-size:0.8rem; color:#94a3b8;">Belum ada kelas</span>'}</td>
            <td style="text-align:center;">${editBtn}</td>
        </tr>`;
    }).join('');
}

function renderBankTeachers() {
    const container = document.getElementById('bankTeacherList');
    if (!container) return;
    const q = (document.getElementById('searchBankTeacher')?.value || '').toLowerCase().trim();
    const loadMap = getTeacherLoadMap();

    const filtered = POS_DATA.teachers.filter(t => {
        const load = loadMap[Number(t.id)] || 0;
        const isCross = t.emp_unit_id && Number(t.emp_unit_id) !== Number(POS_DATA.unitId);
        if (teacherFilterMode === 'unassigned' && load > 0) return false;
        if (teacherFilterMode === 'cross' && !isCross) return false;
        if (q) {
            const hay = ((t.nama || '') + ' ' + (t.position || '') + ' ' + (t.homebase_unit_code || '')).toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });

    if (!filtered.length) {
        container.innerHTML = '<div style="text-align:center; padding:24px 10px; font-size:0.82rem; color:#94a3b8;">Tidak ada guru yang cocok dengan filter.</div>';
        return;
    }

    container.innerHTML = filtered.map(t => {
        const load = loadMap[Number(t.id)] || 0;
        const isCross = t.emp_unit_id && Number(t.emp_unit_id) !== Number(POS_DATA.unitId);
        const isBrush = Number(activeBrushTeacherId) === Number(t.id);
        return `<div class="pos-drag-card ${isBrush ? 'brush-selected' : ''}"
            draggable="true"
            ondragstart="onDragStartTeacher(event, ${Number(t.id)})"
            ondragend="onDragEndAll(event)"
            onclick="toggleBrushTeacher(${Number(t.id)})"
            title="Tarik ke kelas, atau klik untuk mengaktifkan Mode Kuas">
            <div class="pos-avatar" style="background:${avatarColor(t.id)};">${esc(getInitials(t.nama))}</div>
            <div style="flex:1; min-width:0;">
                <div style="font-weight:700; font-size:0.84rem; color:#0f172a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${esc(t.nama)}</div>
                <div style="font-size:0.74rem; color:#64748b; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                    ${esc(t.position || 'Guru')}${isCross ? ` &bull; <span style="color:#0284c7; font-weight:600;">Lintas: ${esc(t.homebase_unit_code || 'Unit Lain')}</span>` : ''}
                </div>
            </div>
            <span class="pos-load-pill ${load > 0 ? 'has-load' : ''}">${load} Pos</span>
        </div>`;
    }).join('');
}

function renderBankSubjects() {
    const container = document.getElementById('bankSubjectList');
    if (!container) return;
    const q = (document.getElementById('searchBankSubject')?.value || '').toLowerCase().trim();
    const tFilter = document.getElementById('filterBankSubjectType')?.value || '';

    const filtered = POS_DATA.subjects.filter(s => {
        if (tFilter && s.type !== tFilter) return false;
        if (q) {
            const hay = ((s.name || '') + ' ' + (s.code || '')).toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });

    if (!filtered.length) {
        container.innerHTML = '<div style="text-align:center; padding:24px 10px; font-size:0.82rem; color:#94a3b8;">Tidak ada mapel yang cocok.</div>';
        return;
    }

    container.innerHTML = filtered.map(s => `
        <div class="pos-drag-card"
            draggable="true"
            ondragstart="onDragStartSubject(event, ${Number(s.id)})"
            ondragend="onDragEndAll(event)"
            title="Tarik mapel ini ke kartu kelas untuk menambah pos mapel">
            <div class="pos-avatar" style="background:#0f766e; font-size:0.68rem;">${esc((s.code || 'MP').slice(0, 4))}</div>
            <div style="flex:1; min-width:0;">
                <div style="font-weight:700; font-size:0.84rem; color:#0f172a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${esc(s.name)}</div>
                <div style="font-size:0.74rem; color:#64748b;"><code>${esc(s.code)}</code> &bull; ${esc(s.type)}</div>
            </div>
        </div>
    `).join('');
}

function renderClassBoard() {
    const grid = document.getElementById('posClassesGrid');
    if (!grid) return;

    const classFilter = document.getElementById('boardFilterClass')?.value || '';
    const typeFilter = document.getElementById('boardFilterType')?.value || '';
    const q = (document.getElementById('boardSearchSlot')?.value || '').toLowerCase().trim();

    const visibleClasses = POS_DATA.classes.filter(c => !classFilter || String(c.id) === String(classFilter));
    if (!visibleClasses.length) {
        grid.innerHTML = '<div style="grid-column:1/-1; text-align:center; padding:40px; color:#64748b;">Belum ada kelas aktif pada tahun ajaran ini.</div>';
        return;
    }

    grid.innerHTML = visibleClasses.map(cls => {
        const classId = Number(cls.id);
        let classAsgs = POS_DATA.assignments.filter(a => Number(a.class_id) === classId);
        let pendingSubs = (pendingSlotsByClass[classId] || []).filter(ps => !classAsgs.some(a => Number(a.subject_id) === Number(ps.id)));

        const totalInClass = classAsgs.length;
        if (typeFilter) {
            classAsgs = classAsgs.filter(a => a.subject_type === typeFilter);
            pendingSubs = pendingSubs.filter(ps => ps.type === typeFilter);
        }
        if (q) {
            classAsgs = classAsgs.filter(a => ((a.subject_name || '') + ' ' + (a.subject_code || '') + ' ' + (a.teacher_name || '')).toLowerCase().includes(q));
            pendingSubs = pendingSubs.filter(ps => ((ps.name || '') + ' ' + (ps.code || '')).toLowerCase().includes(q));
        }

        // Kelompokkan multi-guru Halaqah untuk mapel TAHTA/Tahfidz/Tahsin agar tampil sebagai 1 kartu rapi
        const groupedSlots = [];
        const seenMultiKey = {};
        classAsgs.forEach(asg => {
            const subText = ((asg.subject_name || '') + ' ' + (asg.subject_code || '') + ' ' + (asg.subject_type || '')).toUpperCase();
            const isTahta = subText.includes('TAHTA') || subText.includes('TAHFIDZ') || subText.includes('TAHSIN');
            const hList = (POS_DATA.halaqahByClass && POS_DATA.halaqahByClass[classId]) ? POS_DATA.halaqahByClass[classId] : [];
            const key = classId + '_' + asg.subject_id;
            if (isTahta && hList.length > 0) {
                if (!seenMultiKey[key]) {
                    seenMultiKey[key] = true;
                    groupedSlots.push({ primary: asg, halaqahs: hList, isAutoHalaqah: true });
                }
            } else {
                groupedSlots.push({ primary: asg, halaqahs: [], isAutoHalaqah: false });
            }
        });

        const slotsHtml = groupedSlots.map(item => {
            const asg = item.primary;
            const schedCount = Number(POS_DATA.scheduleCounts[classId + '_' + asg.subject_id] || 0);
            const isCross = asg.emp_unit_id && Number(asg.emp_unit_id) !== Number(POS_DATA.unitId);
            const ovKpi = asg.override_kpi_category || '';
            const ovKpiTahsin = asg.override_kpi_tahsin_category || '';
            const defKpi = asg.default_kpi_category || '';
            const subUpper = ((asg.subject_name || '') + ' ' + (asg.subject_code || '')).toUpperCase();
            const isCombinedTahta = subUpper.includes('TAHTA') || (subUpper.includes('TAHFIDZ') && subUpper.includes('TAHSIN'));
            let kpiSelectHtml = '';
            if (POS_DATA.kpiStandards && POS_DATA.kpiStandards.length > 0) {
                if (isCombinedTahta) {
                    const tahfidzOpts = [`<option value=""${ovKpi === '' ? ' selected' : ''}>KPI Tahfidz Kelas: (Ikut Default)</option>`]
                        .concat(POS_DATA.kpiStandards.map(k => `<option value="${esc(k.kpi_category)}"${ovKpi === k.kpi_category ? ' selected' : ''}>Tahfidz: ${esc(k.kpi_category)} (KKM ${parseInt(k.kkm_score, 10)})</option>`))
                        .join('');
                    const tahsinOpts = [`<option value=""${ovKpiTahsin === '' ? ' selected' : ''}>KPI Tahsin Kelas: (Ikut Default)</option>`]
                        .concat(POS_DATA.kpiStandards.map(k => `<option value="${esc(k.kpi_category)}"${ovKpiTahsin === k.kpi_category ? ' selected' : ''}>Tahsin: ${esc(k.kpi_category)} (KKM ${parseInt(k.kkm_score, 10)})</option>`))
                        .join('');
                    kpiSelectHtml = `<div style="margin-top:5px; display:flex; flex-direction:column; gap:4px;" onclick="event.stopPropagation()">
                        <select class="form-control" style="padding:2px 6px; font-size:0.71rem; height:auto; ${ovKpi ? 'border-color:#4f46e5; background:#eef2ff; color:#3730a3; font-weight:700;' : 'color:#475569;'}" onchange="updateAssignmentKpi(${Number(asg.id)}, this.value, 'default')" title="Pilih Standar KPI Tahfidz khusus kelas ini">
                            ${tahfidzOpts}
                        </select>
                        <select class="form-control" style="padding:2px 6px; font-size:0.71rem; height:auto; ${ovKpiTahsin ? 'border-color:#0d9488; background:#f0fdfa; color:#115e59; font-weight:700;' : 'color:#475569;'}" onchange="updateAssignmentKpi(${Number(asg.id)}, this.value, 'tahsin')" title="Pilih Standar KPI Tahsin khusus kelas ini">
                            ${tahsinOpts}
                        </select>
                    </div>`;
                } else {
                    const defLabel = defKpi ? `Ikut Default (${defKpi})` : 'Ikut Default (Tanpa KPI)';
                    const opts = [`<option value=""${ovKpi === '' ? ' selected' : ''}>${esc(defLabel)}</option>`]
                        .concat(POS_DATA.kpiStandards.map(k => `<option value="${esc(k.kpi_category)}"${ovKpi === k.kpi_category ? ' selected' : ''}>KPI Kelas: ${esc(k.kpi_category)} (KKM ${parseInt(k.kkm_score, 10)})</option>`))
                        .join('');
                    kpiSelectHtml = `<div style="margin-top:5px;" onclick="event.stopPropagation()">
                        <select class="form-control" style="padding:2px 6px; font-size:0.72rem; height:auto; ${ovKpi ? 'border-color:#7c3aed; background:#f5f3ff; color:#5b21b6; font-weight:700;' : 'color:#475569;'}" onchange="updateAssignmentKpi(${Number(asg.id)}, this.value, 'default')" title="Override Standar KPI khusus untuk kelas ini">
                            ${opts}
                        </select>
                    </div>`;
                }
            }
            const teacherDisplayHtml = item.isAutoHalaqah
                ? `<div style="margin-top:4px; display:flex; flex-wrap:wrap; gap:4px; align-items:center;">
                        <span class="badge" style="background:rgba(13,148,136,0.14); color:#0f766e; font-size:10px; font-weight:700;" title="Guru ditarik otomatis dari Halaqah Koordinator Tahfidz">
                            <i class="fa-solid fa-link"></i> Auto Halaqah (${item.halaqahs.length} Guru)
                        </span>
                        ${item.halaqahs.map(h => `<span style="font-size:11px; background:#f1f5f9; color:#0f172a; padding:1px 6px; border-radius:4px; border:1px solid #cbd5e1; font-weight:600;">${esc(h.teacher_name)}</span>`).join('')}
                   </div>`
                : `<div style="font-size:0.78rem; color:#0f766e; font-weight:600; margin-top:2px;">
                        <i class="fa-solid fa-user-tie"></i> ${esc(asg.teacher_name)}
                        ${isCross ? `<span style="color:#0284c7; font-size:10px;">(Lintas: ${esc(asg.homebase_unit_code || 'Unit Lain')})</span>` : ''}
                   </div>`;
            return `<div class="pos-slot ${slotCatClass(asg.subject_type)}"
                id="slot-${classId}-${asg.subject_id}"
                ondragover="onSlotDragOver(event, this, true)"
                ondragleave="onSlotDragLeave(this)"
                ondrop="onDropTeacherOnSlot(event, ${classId}, ${Number(asg.subject_id)}, this)"
                onclick="onClickSlotWithBrush(${classId}, ${Number(asg.subject_id)})">
                <div style="min-width:0; flex:1;">
                    <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                        <strong style="font-size:0.84rem; color:#0f172a;">${esc(asg.subject_name)}</strong>
                        <span class="badge ${typeBadgeClass(asg.subject_type)}" style="font-size:10px; padding:1px 6px;">${esc(asg.subject_type)}</span>
                        ${schedCount > 0 ? `<span title="Sudah dipakai di ${schedCount} jam jadwal pelajaran" style="font-size:10px; color:#0369a1; background:#e0f2fe; padding:1px 6px; border-radius:999px; font-weight:600;"><i class="fa-regular fa-calendar-check"></i> ${schedCount} jam</span>` : ''}
                    </div>
                    ${teacherDisplayHtml}
                    ${kpiSelectHtml}
                    <div class="pos-replace-hint">${item.isAutoHalaqah ? 'Sinkron otomatis dari Koordinator Tahfidz' : 'Lepas untuk mengganti ' + esc(asg.teacher_name)}</div>
                </div>
                <div class="pos-slot-actions" onclick="event.stopPropagation()">
                    <button type="button" class="pos-icon-btn" title="Terapkan ke kelas paralel lain" onclick="openParallelModal(${Number(asg.employee_id)}, ${Number(asg.subject_id)}, ${classId})">
                        <i class="fa-solid fa-copy"></i>
                    </button>
                    <button type="button" class="pos-icon-btn danger" title="Lepas guru dari pos ini" onclick="handleUnassign(${Number(asg.id)}, false, ${item.isAutoHalaqah ? 'true' : 'false'})">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>`;
        }).join('');

        const pendingHtml = pendingSubs.map(ps => `
            <div class="pos-slot pending-slot ${slotCatClass(ps.type)}"
                ondragover="onSlotDragOver(event, this, false)"
                ondragleave="onSlotDragLeave(this)"
                ondrop="onDropTeacherOnSlot(event, ${classId}, ${Number(ps.id)}, this)"
                onclick="onClickSlotWithBrush(${classId}, ${Number(ps.id)})">
                <div style="min-width:0; flex:1;">
                    <strong style="font-size:0.84rem; color:#0f172a;">${esc(ps.name)}</strong>
                    <div style="font-size:0.75rem; color:#0d9488; font-weight:600; margin-top:2px;">
                        <i class="fa-solid fa-arrow-left"></i> Tarik guru ke sini atau klik saat Mode Kuas
                    </div>
                </div>
                <button type="button" class="pos-icon-btn danger" title="Batal" onclick="event.stopPropagation(); removePendingSlot(${classId}, ${Number(ps.id)})">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
        `).join('');

        const emptyNote = (!slotsHtml && !pendingHtml)
            ? '<div style="font-size:0.78rem; color:#94a3b8; text-align:center; padding:8px 4px;">Belum ada mapel di kelas ini.</div>'
            : '';

        return `<div class="pos-class-card">
            <div class="pos-class-header">
                <div>
                    <div style="font-weight:700; font-size:0.95rem; color:#0f172a;"><i class="fa-solid fa-door-open" style="color:#0d9488;"></i> ${esc(cls.name)}</div>
                    <div style="font-size:0.75rem; color:#64748b;">${totalInClass} Pos Mapel Terplot</div>
                </div>
                <button type="button" class="btn btn-outline btn-sm" style="font-size:0.74rem; padding:4px 8px;" onclick="openCopyClassModal(${classId})" title="Salin susunan mapel dari kelas lain">
                    <i class="fa-solid fa-clone"></i> Salin Kelas
                </button>
            </div>
            <div class="pos-class-body">
                ${emptyNote}
                ${slotsHtml}
                ${pendingHtml}
                <div class="pos-class-dropzone"
                    ondragover="onClassDropzoneDragOver(event, this)"
                    ondragleave="onClassDropzoneLeave(this)"
                    ondrop="onDropOnClassDropzone(event, ${classId}, this)"
                    onclick="onClickClassDropzone(${classId})">
                    <i class="fa-solid fa-plus-circle"></i> Tarik Guru / Mapel ke sini atau Klik Tambah
                </div>
            </div>
        </div>`;
    }).join('');
}

// Drag handlers
function onDragStartTeacher(e, empId) {
    dragPayload = { kind: 'teacher', id: Number(empId) };
    e.dataTransfer.effectAllowed = 'copyMove';
    e.dataTransfer.setData('text/plain', 'teacher:' + empId);
    e.currentTarget.classList.add('dragging');
}

function onDragStartSubject(e, subjectId) {
    dragPayload = { kind: 'subject', id: Number(subjectId) };
    e.dataTransfer.effectAllowed = 'copyMove';
    e.dataTransfer.setData('text/plain', 'subject:' + subjectId);
    e.currentTarget.classList.add('dragging');
}

function onDragEndAll(e) {
    if (e.currentTarget) e.currentTarget.classList.remove('dragging');
    dragPayload = null;
    document.querySelectorAll('.drop-over, .drop-over-replace, .drop-over-assign').forEach(el => {
        el.classList.remove('drop-over', 'drop-over-replace', 'drop-over-assign');
    });
}

function onSlotDragOver(e, el, isOccupied) {
    if (!dragPayload || dragPayload.kind !== 'teacher') return;
    e.preventDefault();
    el.classList.add(isOccupied ? 'drop-over-replace' : 'drop-over-assign');
}

function onSlotDragLeave(el) {
    el.classList.remove('drop-over-replace', 'drop-over-assign');
}

function onClassDropzoneDragOver(e, el) {
    if (!dragPayload || (dragPayload.kind !== 'teacher' && dragPayload.kind !== 'subject')) return;
    e.preventDefault();
    el.classList.add('drop-over');
}

function onClassDropzoneLeave(el) {
    el.classList.remove('drop-over');
}

async function onDropTeacherOnSlot(e, classId, subjectId, el) {
    e.preventDefault();
    el.classList.remove('drop-over-replace', 'drop-over-assign');
    if (!dragPayload || dragPayload.kind !== 'teacher') return;
    await assignSingle(dragPayload.id, subjectId, classId);
}

async function onClickSlotWithBrush(classId, subjectId) {
    if (!activeBrushTeacherId) return;
    await assignSingle(activeBrushTeacherId, subjectId, classId);
}

function addPendingSlot(classId, subjectId) {
    const existsAsg = POS_DATA.assignments.some(a => Number(a.class_id) === Number(classId) && Number(a.subject_id) === Number(subjectId));
    if (existsAsg) {
        showToast('Mapel tersebut sudah ada di kelas ini.');
        return;
    }
    const sub = POS_DATA.subjects.find(s => Number(s.id) === Number(subjectId));
    if (!sub) return;
    if (!pendingSlotsByClass[classId]) pendingSlotsByClass[classId] = [];
    if (!pendingSlotsByClass[classId].some(s => Number(s.id) === Number(subjectId))) {
        pendingSlotsByClass[classId].push(sub);
    }
    renderClassBoard();
}

function removePendingSlot(classId, subjectId) {
    if (!pendingSlotsByClass[classId]) return;
    pendingSlotsByClass[classId] = pendingSlotsByClass[classId].filter(s => Number(s.id) !== Number(subjectId));
    renderClassBoard();
}

async function onDropOnClassDropzone(e, classId, el) {
    e.preventDefault();
    el.classList.remove('drop-over');
    if (!dragPayload) return;

    if (dragPayload.kind === 'teacher') {
        openQuickSubjectModal(dragPayload.id, classId);
    } else if (dragPayload.kind === 'subject') {
        if (activeBrushTeacherId) {
            await assignSingle(activeBrushTeacherId, dragPayload.id, classId);
        } else {
            addPendingSlot(classId, dragPayload.id);
            showToast('Pos mapel ditambahkan ke kelas. Tarik guru ke pos tersebut untuk menyimpan.');
        }
    }
}

function onClickClassDropzone(classId) {
    if (activeBrushTeacherId) {
        openQuickSubjectModal(activeBrushTeacherId, classId);
    } else {
        openAssignModalForClass(classId);
    }
}

function openAssignModalForClass(classId) {
    openAssignModal();
    const sel = document.querySelector('#assignModal select[name="class_id"]');
    if (sel) sel.value = String(classId);
}

function upsertAssignmentLocal(row, scheduleCount = null, allowMulti = false) {
    let idx = POS_DATA.assignments.findIndex(a => Number(a.id) === Number(row.id));
    if (idx < 0 && !allowMulti) {
        idx = POS_DATA.assignments.findIndex(a => Number(a.subject_id) === Number(row.subject_id) && Number(a.class_id) === Number(row.class_id));
    }
    if (idx >= 0) {
        POS_DATA.assignments[idx] = row;
    } else {
        POS_DATA.assignments.push(row);
    }
    if (scheduleCount !== null) {
        POS_DATA.scheduleCounts[row.class_id + '_' + row.subject_id] = Number(scheduleCount);
    }
    removePendingSlot(Number(row.class_id), Number(row.subject_id));
}

function removeAssignmentLocalById(assignmentId) {
    POS_DATA.assignments = POS_DATA.assignments.filter(a => Number(a.id) !== Number(assignmentId));
}

async function assignSingle(employeeId, subjectId, classId, isUndo = false) {
    try {
        const res = await postApi('/subjects/api/assign', {
            employee_id: employeeId,
            subject_id: subjectId,
            class_id: classId
        });
        if (Array.isArray(res.synced_halaqah_teachers) && res.synced_halaqah_teachers.length > 0) {
            POS_DATA.assignments = POS_DATA.assignments.filter(a => !(Number(a.class_id) === Number(classId) && Number(a.subject_id) === Number(subjectId)));
            res.synced_halaqah_teachers.forEach(r => upsertAssignmentLocal(r, res.schedule_count, true));
        } else {
            const row = res.assignment;
            upsertAssignmentLocal(row, res.schedule_count, false);
        }
        const row = res.assignment;
        renderBankTeachers();
        renderClassBoard();
        renderStatsAndTables();

        const slotEl = document.getElementById(`slot-${classId}-${subjectId}`);
        if (slotEl) slotEl.classList.add('just-saved');

        if (!isUndo && row) {
            if (Array.isArray(res.synced_halaqah_teachers) && res.synced_halaqah_teachers.length > 0) {
                showToast(`Tersimpan & sinkron otomatis ${res.synced_halaqah_teachers.length} guru Halaqah → ${row.subject_name} (${row.class_name})`, async () => {
                    await handleUnassign(row.id, true, true);
                    showToast('Penugasan dibatalkan.');
                });
            } else {
                const undoFn = res.replaced && res.previous && res.previous.employee_id
                    ? async () => { await assignSingle(res.previous.employee_id, subjectId, classId, true); showToast('Perubahan guru dikembalikan.'); }
                    : async () => { await handleUnassign(row.id, true, false); showToast('Penugasan dibatalkan.'); };
                showToast(`Tersimpan: ${row.teacher_name} → ${row.subject_name} (${row.class_name})`, undoFn);
            }
        }
    } catch (err) {
        showToast(err.message, null, true);
    }
}

async function handleUnassign(assignmentId, isUndo = false, unassignAllForSubject = false) {
    try {
        const res = await postApi('/subjects/api/unassign', {
            assignment_id: assignmentId,
            unassign_all_for_subject: unassignAllForSubject ? 1 : 0
        });
        const del = res.deleted;
        if (res.unassigned_all && del) {
            POS_DATA.assignments = POS_DATA.assignments.filter(a => !(Number(a.class_id) === Number(del.class_id) && Number(a.subject_id) === Number(del.subject_id)));
        } else {
            removeAssignmentLocalById(assignmentId);
        }
        renderBankTeachers();
        renderClassBoard();
        renderStatsAndTables();

        if (!isUndo && del) {
            showToast(`Dilepas: ${del.subject_name} (${del.class_name})`, async () => {
                await assignSingle(del.employee_id, del.subject_id, del.class_id, true);
                showToast('Penugasan dikembalikan.');
            });
        }
    } catch (err) {
        showToast(err.message, null, true);
    }
}

// Quick Subject Picker Modal
function openQuickSubjectModal(employeeId, classId) {
    quickModalContext = { employeeId: Number(employeeId), classId: Number(classId) };
    const t = POS_DATA.teachers.find(x => Number(x.id) === Number(employeeId));
    const c = POS_DATA.classes.find(x => Number(x.id) === Number(classId));
    document.getElementById('quickSubTitle').textContent = 'Pilih Mapel untuk ' + (t?.nama || 'Guru');
    document.getElementById('quickSubInfo').innerHTML = `Guru: <strong>${esc(t?.nama || '')}</strong> &bull; Kelas Tujuan: <strong>${esc(c?.name || '')}</strong>`;
    document.getElementById('quickSubSearch').value = '';
    renderQuickSubjectList();
    document.getElementById('quickSubjectModal').classList.add('active');
}

function closeQuickSubjectModal() {
    document.getElementById('quickSubjectModal').classList.remove('active');
}

function renderQuickSubjectList() {
    const q = (document.getElementById('quickSubSearch').value || '').toLowerCase().trim();
    const list = document.getElementById('quickSubList');
    const existingBySub = {};
    POS_DATA.assignments.filter(a => Number(a.class_id) === quickModalContext.classId).forEach(a => {
        existingBySub[Number(a.subject_id)] = a;
    });

    const filtered = POS_DATA.subjects.filter(s => !q || ((s.name || '') + ' ' + (s.code || '')).toLowerCase().includes(q));
    list.innerHTML = filtered.map(s => {
        const ex = existingBySub[Number(s.id)];
        const note = ex ? `<span style="font-size:11px; color:#b45309;">(Saat ini: ${esc(ex.teacher_name)})</span>` : '<span style="font-size:11px; color:#0d9488;">(Belum ada di kelas ini)</span>';
        return `<label style="display:flex; align-items:center; gap:10px; padding:8px 10px; border:1px solid #e2e8f0; border-radius:8px; cursor:pointer;">
            <input type="checkbox" class="quick-sub-check" value="${Number(s.id)}">
            <div style="flex:1;">
                <div style="font-weight:600; font-size:0.85rem;">${esc(s.name)} <code style="font-size:0.75rem;">${esc(s.code)}</code></div>
                <div><span class="badge ${typeBadgeClass(s.type)}" style="font-size:10px;">${esc(s.type)}</span> ${note}</div>
            </div>
        </label>`;
    }).join('');
}

async function submitQuickSubjects() {
    const ids = Array.from(document.querySelectorAll('.quick-sub-check:checked')).map(el => Number(el.value));
    if (!ids.length) {
        showToast('Pilih minimal 1 mata pelajaran.', null, true);
        return;
    }
    try {
        const res = await postApi('/subjects/api/assign-bulk', {
            mode: 'multi_subjects',
            employee_id: quickModalContext.employeeId,
            class_id: quickModalContext.classId,
            subject_ids: ids
        });
        (res.assignments || []).forEach(r => upsertAssignmentLocal(r, null, true));
        closeQuickSubjectModal();
        renderBankTeachers();
        renderClassBoard();
        renderStatsAndTables();
        showToast(`${res.affected_count} pos mapel berhasil disimpan.`, () => undoBulkOps(res.undo_ops || []));
    } catch (err) {
        showToast(err.message, null, true);
    }
}

// Parallel Classes Modal
function openParallelModal(employeeId, subjectId, sourceClassId) {
    parallelModalContext = { employeeId: Number(employeeId), subjectId: Number(subjectId), sourceClassId: Number(sourceClassId) };
    const t = POS_DATA.teachers.find(x => Number(x.id) === Number(employeeId));
    const s = POS_DATA.subjects.find(x => Number(x.id) === Number(subjectId));
    document.getElementById('parallelInfo').innerHTML = `Terapkan <strong>${esc(t?.nama || '')}</strong> pada mapel <strong>${esc(s?.name || '')}</strong> ke kelas berikut:`;

    const list = document.getElementById('parallelClassList');
    const otherClasses = POS_DATA.classes.filter(c => Number(c.id) !== Number(sourceClassId));
    if (!otherClasses.length) {
        list.innerHTML = '<div style="color:#64748b; font-size:0.84rem;">Tidak ada kelas lain di unit ini.</div>';
    } else {
        list.innerHTML = otherClasses.map(c => {
            const ex = POS_DATA.assignments.find(a => Number(a.class_id) === Number(c.id) && Number(a.subject_id) === Number(subjectId));
            const note = ex ? `<span style="font-size:11px; color:#b45309;">(Akan mengganti ${esc(ex.teacher_name)})</span>` : '<span style="font-size:11px; color:#10b981;">(Kosong)</span>';
            return `<label style="display:flex; align-items:center; gap:10px; padding:8px 10px; border:1px solid #e2e8f0; border-radius:8px; cursor:pointer;">
                <input type="checkbox" class="parallel-class-check" value="${Number(c.id)}">
                <span><strong>${esc(c.name)}</strong> ${note}</span>
            </label>`;
        }).join('');
    }
    document.getElementById('parallelModal').classList.add('active');
}

function closeParallelModal() {
    document.getElementById('parallelModal').classList.remove('active');
}

async function submitParallelClasses() {
    const classIds = Array.from(document.querySelectorAll('.parallel-class-check:checked')).map(el => Number(el.value));
    if (!classIds.length) {
        showToast('Pilih minimal 1 kelas tujuan.', null, true);
        return;
    }
    try {
        const res = await postApi('/subjects/api/assign-bulk', {
            mode: 'parallel_classes',
            employee_id: parallelModalContext.employeeId,
            subject_id: parallelModalContext.subjectId,
            class_ids: classIds
        });
        (res.assignments || []).forEach(r => upsertAssignmentLocal(r, null, true));
        closeParallelModal();
        renderBankTeachers();
        renderClassBoard();
        renderStatsAndTables();
        showToast(`Berhasil diterapkan ke ${res.affected_count} kelas paralel.`, () => undoBulkOps(res.undo_ops || []));
    } catch (err) {
        showToast(err.message, null, true);
    }
}

// Copy Class Modal
function openCopyClassModal(targetClassId) {
    copyModalTargetClassId = Number(targetClassId);
    const tgt = POS_DATA.classes.find(c => Number(c.id) === copyModalTargetClassId);
    document.getElementById('copyClassTargetInfo').textContent = 'Kelas Tujuan: ' + (tgt?.name || '');
    const sel = document.getElementById('copySourceClassId');
    const others = POS_DATA.classes.filter(c => Number(c.id) !== copyModalTargetClassId);
    sel.innerHTML = others.map(c => {
        const cnt = POS_DATA.assignments.filter(a => Number(a.class_id) === Number(c.id)).length;
        return `<option value="${Number(c.id)}">${esc(c.name)} (${cnt} Mapel)</option>`;
    }).join('');
    document.getElementById('copyOverwriteCheck').checked = false;
    document.getElementById('copyClassModal').classList.add('active');
}

function closeCopyClassModal() {
    document.getElementById('copyClassModal').classList.remove('active');
}

async function submitCopyClass() {
    const srcId = Number(document.getElementById('copySourceClassId').value || 0);
    const overwrite = document.getElementById('copyOverwriteCheck').checked ? '1' : '0';
    if (!srcId) return;
    try {
        const res = await postApi('/subjects/api/assign-bulk', {
            mode: 'copy_class',
            source_class_id: srcId,
            target_class_id: copyModalTargetClassId,
            overwrite: overwrite
        });
        (res.assignments || []).forEach(r => upsertAssignmentLocal(r, null, true));
        closeCopyClassModal();
        renderBankTeachers();
        renderClassBoard();
        renderStatsAndTables();
        showToast(`Berhasil menyalin ${res.affected_count} pos mapel.`, () => undoBulkOps(res.undo_ops || []));
    } catch (err) {
        showToast(err.message, null, true);
    }
}

async function undoBulkOps(ops) {
    if (!ops || !ops.length) return;
    for (const op of ops) {
        if (op.action === 'inserted') {
            await postApi('/subjects/api/unassign', { assignment_id: op.assignment_id });
            removeAssignmentLocalById(op.assignment_id);
        } else if (op.action === 'updated' && op.previous_employee_id) {
            const res = await postApi('/subjects/api/assign', {
                employee_id: op.previous_employee_id,
                subject_id: op.subject_id,
                class_id: op.class_id
            });
            if (res.assignment) upsertAssignmentLocal(res.assignment, res.schedule_count);
        }
    }
    renderBankTeachers();
    renderClassBoard();
    renderStatsAndTables();
    showToast('Perubahan massal berhasil dikembalikan.');
}

// ==========================================
// KANBAN KPI DEPUTI (TAB 2)
// ==========================================
function renderKpiBoard() {
    const wrap = document.getElementById('kpiBoardColumns');
    if (!wrap) return;
    const q = (document.getElementById('kpiSearchSubject')?.value || '').toLowerCase().trim();
    const typeFilter = document.getElementById('kpiFilterType')?.value || '';

    const stdNames = new Set(POS_DATA.kpiStandards.map(k => k.kpi_category));
    const kpiIndex = buildSubjectKpiIndex();

    const filteredSubjects = POS_DATA.subjects.filter(s => {
        if (typeFilter && s.type !== typeFilter) return false;
        if (q && !((s.name || '') + ' ' + (s.code || '')).toLowerCase().includes(q)) return false;
        return true;
    });

    const columns = [
        { key: '', title: 'Tanpa Standar KPI', subtitle: 'Belum dikelompokkan ke KPI Deputi', accent: '#64748b', droppable: true }
    ];
    POS_DATA.kpiStandards.forEach(k => {
        columns.push({
            key: k.kpi_category,
            title: k.kpi_category,
            subtitle: `KKM: ${parseInt(k.kkm_score, 10)} &bull; Target Lulus: ${parseInt(k.target_achievement_pct, 10)}%`,
            accent: '#7c3aed',
            droppable: true
        });
    });

    const orphanSubjects = filteredSubjects.filter(s => {
        const isTahtaSub = isTahtaSubjectObj(s);
        const info = kpiIndex[Number(s.id)] || { byKpi: {} };
        const hasMasterOrphan = (s.deputi_kpi_category && !stdNames.has(s.deputi_kpi_category))
            || (isTahtaSub && s.deputi_kpi_tahsin_category && !stdNames.has(s.deputi_kpi_tahsin_category));
        const hasClassOrphan = Object.keys(info.byKpi).some(k => !stdNames.has(k));
        return hasMasterOrphan || hasClassOrphan;
    });
    if (orphanSubjects.length > 0) {
        columns.push({
            key: '__ORPHAN__',
            title: 'Kategori Lain (Belum Diset)',
            subtitle: 'Standar KPI belum terdaftar di tahun ajaran ini',
            accent: '#d97706',
            droppable: false
        });
    }

    const kpiSelectOpts = ['<option value="">-- Tanpa KPI --</option>']
        .concat(POS_DATA.kpiStandards.map(k => `<option value="${esc(k.kpi_category)}">${esc(k.kpi_category)}</option>`))
        .join('');

    wrap.innerHTML = columns.map(col => {
        const items = filteredSubjects.filter(s => {
            const isTahtaSub = isTahtaSubjectObj(s);
            const info = kpiIndex[Number(s.id)] || { byKpi: {}, hasAnyClassKpi: false };
            if (col.key === '') {
                const hasMaster = isTahtaSub
                    ? (!!s.deputi_kpi_category || !!s.deputi_kpi_tahsin_category)
                    : !!s.deputi_kpi_category;
                return !hasMaster && !info.hasAnyClassKpi;
            }
            if (col.key === '__ORPHAN__') {
                const hasMasterOrphan = (s.deputi_kpi_category && !stdNames.has(s.deputi_kpi_category))
                    || (isTahtaSub && s.deputi_kpi_tahsin_category && !stdNames.has(s.deputi_kpi_tahsin_category));
                const hasClassOrphan = Object.keys(info.byKpi).some(k => !stdNames.has(k));
                return hasMasterOrphan || hasClassOrphan;
            }
            const isMasterMatch = s.deputi_kpi_category === col.key || (isTahtaSub && s.deputi_kpi_tahsin_category === col.key);
            const classEntry = info.byKpi[col.key];
            const isClassMatch = !!(classEntry && (classEntry.defaultClasses.size > 0 || (isTahtaSub && classEntry.tahsinClasses.size > 0)));
            return isMasterMatch || isClassMatch;
        });

        const cardsHtml = items.map(s => {
            const isTahtaSub = isTahtaSubjectObj(s);
            const info = kpiIndex[Number(s.id)] || { uniqueClassIds: new Set(), classesMap: {}, byKpi: {}, hasAnyClassKpi: false };
            const u = info.uniqueClassIds.size;

            const isMasterMatch = col.key !== '' && col.key !== '__ORPHAN__' && (s.deputi_kpi_category === col.key || (isTahtaSub && s.deputi_kpi_tahsin_category === col.key));
            const classEntry = (col.key !== '' && col.key !== '__ORPHAN__') ? info.byKpi[col.key] : null;
            const isClassMatch = !!(classEntry && (classEntry.defaultClasses.size > 0 || (isTahtaSub && classEntry.tahsinClasses.size > 0)));
            const isClassMirrorOnly = isClassMatch && !isMasterMatch;

            let unsetClasses = 0;
            Object.values(info.classesMap).forEach(cls => {
                if (isTahtaSub) {
                    const hasTahfidz = !!(cls.ovDef || s.deputi_kpi_category);
                    const hasTahsin = !!(cls.ovTahsin || s.deputi_kpi_tahsin_category);
                    if (!hasTahfidz || !hasTahsin) unsetClasses++;
                } else {
                    if (!cls.ovDef && !s.deputi_kpi_category) unsetClasses++;
                }
            });

            let classBadgesHtml = '';
            if (isClassMatch && classEntry) {
                const parts = [];
                if (classEntry.defaultClasses.size > 0) {
                    const clsTxt = Array.from(classEntry.defaultClasses).join(', ');
                    const lbl = isTahtaSub ? 'Tahfidz &bull; Per Kelas: ' : 'Per Kelas: ';
                    parts.push(`<span class="badge" style="background:#eef2ff; color:#4338ca; border:1px solid #c7d2fe; font-size:10px; font-weight:600; display:inline-block; white-space:normal; text-align:left;"><i class="fa-solid fa-layer-group"></i> ${lbl}${esc(clsTxt)}</span>`);
                }
                if (isTahtaSub && classEntry.tahsinClasses.size > 0) {
                    const clsTxtT = Array.from(classEntry.tahsinClasses).join(', ');
                    parts.push(`<span class="badge" style="background:#f0fdfa; color:#0f766e; border:1px solid #99f6e4; font-size:10px; font-weight:600; display:inline-block; white-space:normal; text-align:left;"><i class="fa-solid fa-layer-group"></i> Tahsin &bull; Per Kelas: ${esc(clsTxtT)}</span>`);
                }
                if (parts.length > 0) {
                    classBadgesHtml = `<div style="margin-top:6px; display:flex; flex-direction:column; gap:3px;">${parts.join('')}</div>`;
                }
            }

            const unsetWarnHtml = (col.key !== '' && unsetClasses > 0)
                ? `<div style="margin-top:4px; font-size:10px; color:#b45309; background:#fffbeb; border:1px solid #fde68a; border-radius:4px; padding:2px 6px; display:inline-block;"><i class="fa-solid fa-circle-exclamation"></i> ${unsetClasses} kelas belum lengkap KPI</div>`
                : '';

            const kpiControlsHtml = isClassMirrorOnly
                ? `<div style="margin-top:7px; padding-top:6px; border-top:1px dashed #cbd5e1; display:flex; justify-content:space-between; align-items:center; gap:6px;">
                        <span style="font-size:0.71rem; color:#64748b;" title="KPI ini diatur khusus per kelas di Tab 1"><i class="fa-solid fa-lock"></i> Diatur di Tab 1</span>
                        <button type="button" class="btn btn-outline btn-sm" style="padding:1px 7px; font-size:0.7rem;" onclick="switchTab('assign')">Ubah di Tab 1</button>
                   </div>`
                : (isTahtaSub
                    ? `<div style="margin-top:7px; display:flex; flex-direction:column; gap:4px;">
                            <select class="form-control" style="padding:3px 6px; font-size:0.73rem; height:auto; border-color:#4f46e5;" onchange="updateSubjectKpi(${Number(s.id)}, this.value, 'default')" title="KPI Tahfidz Default">
                                <option value="" ${!(s.deputi_kpi_category || '') ? 'selected' : ''}>Tahfidz: -- Tanpa KPI --</option>
                                ${POS_DATA.kpiStandards.map(k => `<option value="${esc(k.kpi_category)}" ${(s.deputi_kpi_category || '') === k.kpi_category ? 'selected' : ''}>Tahfidz: ${esc(k.kpi_category)}</option>`).join('')}
                            </select>
                            <select class="form-control" style="padding:3px 6px; font-size:0.73rem; height:auto; border-color:#0d9488;" onchange="updateSubjectKpi(${Number(s.id)}, this.value, 'tahsin')" title="KPI Tahsin Default">
                                <option value="" ${!(s.deputi_kpi_tahsin_category || '') ? 'selected' : ''}>Tahsin: -- Tanpa KPI --</option>
                                ${POS_DATA.kpiStandards.map(k => `<option value="${esc(k.kpi_category)}" ${(s.deputi_kpi_tahsin_category || '') === k.kpi_category ? 'selected' : ''}>Tahsin: ${esc(k.kpi_category)}</option>`).join('')}
                            </select>
                       </div>`
                    : `<div style="margin-top:7px;">
                            <select class="form-control" style="padding:3px 6px; font-size:0.75rem; height:auto;" onchange="updateSubjectKpi(${Number(s.id)}, this.value, 'default')">
                                ${kpiSelectOpts.replace(`value="${esc(s.deputi_kpi_category || '')}"`, `value="${esc(s.deputi_kpi_category || '')}" selected`)}
                            </select>
                       </div>`);

            const dragAttrs = isClassMirrorOnly
                ? `draggable="false" style="border-left:3px solid #0d9488; background:#f8fafc; cursor:default;"`
                : `draggable="true" ondragstart="onDragStartKpiSubject(event, ${Number(s.id)})" ondragend="onDragEndAll(event)"`;

            return `<div class="kpi-subject-card" ${dragAttrs}>
                <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:6px;">
                    <div style="font-weight:700; font-size:0.85rem; color:#0f172a;">${esc(s.name)}</div>
                    <div style="display:inline-flex; gap:4px; flex-shrink:0;">
                        <button type="button" class="pos-icon-btn" title="Edit Mapel" onclick='editSubject(${JSON.stringify(s)})'><i class="fa-solid fa-pen"></i></button>
                        <button type="button" class="pos-icon-btn danger" title="Hapus Mapel" onclick='confirmDeleteSubject(${Number(s.id)}, ${JSON.stringify(s.name)}, ${JSON.stringify(s.code)})'><i class="fa-solid fa-trash-can"></i></button>
                    </div>
                </div>
                <div style="font-size:0.75rem; color:#64748b; margin-top:3px; display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                    <code>${esc(s.code)}</code>
                    <span class="badge ${typeBadgeClass(s.type)}" style="font-size:10px;">${esc(s.type)}</span>
                    <span>${u} Kelas</span>
                </div>
                ${classBadgesHtml}
                ${unsetWarnHtml}
                ${kpiControlsHtml}
            </div>`;
        }).join('');

        const dropAttrs = col.droppable
            ? `ondragover="onKpiColDragOver(event, this)" ondragleave="onKpiColLeave(this)" ondrop="onDropSubjectToKpi(event, '${esc(col.key)}', this)"`
            : '';

        return `<div class="kpi-column" ${dropAttrs}>
            <div class="kpi-column-header" style="border-top:3px solid ${col.accent};">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:6px;">
                    <strong style="font-size:0.88rem; color:#0f172a;">${esc(col.title)}</strong>
                    <span class="badge badge-secondary" style="font-size:11px;">${items.length}</span>
                </div>
                <div style="font-size:0.74rem; color:#64748b; margin-top:2px;">${col.subtitle}</div>
            </div>
            <div class="kpi-column-body">
                ${cardsHtml || '<div style="text-align:center; padding:18px 8px; font-size:0.76rem; color:#94a3b8;">Tarik mapel ke sini</div>'}
            </div>
        </div>`;
    }).join('');
}

function onDragStartKpiSubject(e, subjectId) {
    dragPayload = { kind: 'kpi_subject', id: Number(subjectId) };
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', 'kpi_subject:' + subjectId);
    e.currentTarget.classList.add('dragging');
}

function onKpiColDragOver(e, el) {
    if (!dragPayload || dragPayload.kind !== 'kpi_subject') return;
    e.preventDefault();
    el.classList.add('drop-over');
}

function onKpiColLeave(el) {
    el.classList.remove('drop-over');
}

async function onDropSubjectToKpi(e, kpiCategory, el) {
    e.preventDefault();
    el.classList.remove('drop-over');
    if (!dragPayload || dragPayload.kind !== 'kpi_subject') return;
    const sub = POS_DATA.subjects.find(s => Number(s.id) === Number(dragPayload.id));
    let slot = 'default';
    if (sub) {
        const sTxt = ((sub.name || '') + ' ' + (sub.code || '')).toUpperCase();
        const isTahtaSub = sTxt.includes('TAHTA') || (sTxt.includes('TAHFIDZ') && sTxt.includes('TAHSIN'));
        const kUp = String(kpiCategory || '').toUpperCase();
        if (isTahtaSub && (kUp.includes('TAHSIN') || kUp.includes('TAJWID') || kUp.includes('TILAWAH')) && !kUp.includes('TAHFIDZ') && !kUp.includes('TAHFIZH')) {
            slot = 'tahsin';
        }
    }
    await updateSubjectKpi(dragPayload.id, kpiCategory, slot);
}

async function toggleTahtaWrittenExam(enabled) {
    try {
        const res = await postApi('/subjects/api/toggle-tahta-written', { enabled: enabled ? 1 : 0 });
        const badge = document.getElementById('toggleTahtaWrittenBadge');
        if (badge) {
            badge.textContent = res.enabled ? 'AKTIF' : 'NONAKTIF';
            badge.className = 'badge ' + (res.enabled ? 'badge-success' : 'badge-secondary');
        }
        showToast(res.enabled ? 'Ujian Tertulis TAHTA (Walas) DIAKTIFKAN.' : 'Ujian Tertulis TAHTA (Walas) DINONAKTIFKAN.');
    } catch (err) {
        const cb = document.getElementById('toggleTahtaWrittenCb');
        if (cb) cb.checked = !enabled;
        showToast(err.message, null, true);
    }
}

async function updateSubjectKpi(subjectId, newKpiCategory, kpiSlot = 'default', isUndo = false) {
    const sub = POS_DATA.subjects.find(s => Number(s.id) === Number(subjectId));
    if (!sub) return;
    const slot = kpiSlot || 'default';
    const normalizedNew = newKpiCategory || null;
    const curVal = (slot === 'tahsin') ? (sub.deputi_kpi_tahsin_category || null) : (sub.deputi_kpi_category || null);
    if (curVal === normalizedNew) return;

    try {
        const res = await postApi('/subjects/api/update-kpi', {
            subject_id: subjectId,
            deputi_kpi_category: newKpiCategory || '',
            kpi_slot: slot
        });
        sub.deputi_kpi_category = res.deputi_kpi_category;
        sub.deputi_kpi_tahsin_category = res.deputi_kpi_tahsin_category;
        if (slot !== 'tahsin') {
            POS_DATA.assignments.forEach(a => {
                if (Number(a.subject_id) === Number(subjectId)) {
                    a.default_kpi_category = res.deputi_kpi_category;
                }
            });
        }
        renderKpiBoard();
        renderClassBoard();
        renderClassicMasterTable();

        if (!isUndo) {
            const slotLabel = (slot === 'tahsin') ? 'KPI Tahsin' : 'KPI';
            const shownVal = (slot === 'tahsin') ? res.deputi_kpi_tahsin_category : res.deputi_kpi_category;
            const label = shownVal || 'Tanpa Standar KPI';
            showToast(`${slotLabel} ${sub.name} → ${label}`, async () => {
                await updateSubjectKpi(subjectId, res.previous_kpi || '', slot, true);
                showToast(`${slotLabel} ${sub.name} dikembalikan.`);
            });
        }
    } catch (err) {
        renderKpiBoard();
        showToast(err.message, null, true);
    }
}

async function updateAssignmentKpi(assignmentId, newKpiCategory, kpiSlot = 'default', isUndo = false) {
    const asg = POS_DATA.assignments.find(a => Number(a.id) === Number(assignmentId));
    if (!asg) return;
    try {
        const res = await postApi('/subjects/api/update-assignment-kpi', {
            assignment_id: assignmentId,
            deputi_kpi_category: newKpiCategory || '',
            kpi_slot: kpiSlot || 'default'
        });
        POS_DATA.assignments.forEach(item => {
            if (Number(item.class_id) === Number(asg.class_id) && Number(item.subject_id) === Number(asg.subject_id)) {
                item.override_kpi_category = res.override_kpi_category;
                item.override_kpi_tahsin_category = res.override_kpi_tahsin_category;
            }
        });
        renderClassBoard();
        if (POS_DATA.canEdit) renderKpiBoard();
        renderClassicMasterTable();

        if (!isUndo) {
            const slotLabel = (kpiSlot === 'tahsin') ? 'KPI Tahsin' : 'KPI';
            const valShown = (kpiSlot === 'tahsin') ? res.override_kpi_tahsin_category : res.override_kpi_category;
            const label = valShown || 'Ikut Default Mapel';
            showToast(`${slotLabel} ${asg.subject_name} (${asg.class_name}) → ${label}`, async () => {
                await updateAssignmentKpi(assignmentId, res.previous_kpi || '', kpiSlot, true);
                showToast(`${slotLabel} ${asg.subject_name} (${asg.class_name}) dikembalikan.`);
            });
        }
    } catch (err) {
        renderClassBoard();
        showToast(err.message, null, true);
    }
}

function filterAssignments() {
    const query = (document.getElementById('filterAssign')?.value || '').toLowerCase();
    const rows = document.querySelectorAll('#tableAssignments .asg-row');
    rows.forEach(row => {
        const text = row.innerText.toLowerCase();
        row.style.display = text.includes(query) ? '' : 'none';
    });
}

function openAssignModal() {
    document.getElementById('assignModal')?.classList.add('active');
    updateAssignModalTahtaState();
}
function closeAssignModal() {
    document.getElementById('assignModal')?.classList.remove('active');
}
function updateAssignModalTahtaState() {
    const subId = Number(document.getElementById('assign_subject_id')?.value || 0);
    const clsId = Number(document.getElementById('assign_class_id')?.value || 0);
    const sub = POS_DATA.subjects.find(s => Number(s.id) === subId);
    const subTxt = sub ? ((sub.name || '') + ' ' + (sub.code || '')).toUpperCase() : '';
    const isTahta = subTxt.includes('TAHTA') || (subTxt.includes('TAHFIDZ') && subTxt.includes('TAHSIN'));
    const hList = (clsId > 0 && POS_DATA.halaqahByClass && POS_DATA.halaqahByClass[clsId]) ? POS_DATA.halaqahByClass[clsId] : [];

    const infoEl = document.getElementById('assignHalaqahInfo');
    const empSel = document.getElementById('assign_employee_id');
    const reqStar = document.getElementById('assignTeacherReq');
    const kpiLabel = document.getElementById('assignKpiLabel');
    const tahsinWrap = document.getElementById('assignKpiTahsinWrap');

    if (kpiLabel) {
        kpiLabel.textContent = isTahta ? 'KPI Tahfidz Kelas (Opsional)' : 'Standar KPI Kelas (Opsional)';
    }
    if (tahsinWrap) {
        tahsinWrap.style.display = isTahta ? 'block' : 'none';
    }

    if (isTahta && hList.length > 0) {
        if (infoEl) {
            infoEl.style.display = 'block';
            infoEl.innerHTML = `<strong><i class="fa-solid fa-link"></i> Auto Halaqah (${hList.length} Guru)</strong> akan ditarik otomatis dari Koordinator Tahfidz:<br>` +
                hList.map(h => `<span style="display:inline-block; background:#fff; border:1px solid #99f6e4; border-radius:4px; padding:1px 6px; margin:3px 4px 0 0; font-weight:600;">${esc(h.teacher_name)}</span>`).join('');
        }
        if (empSel) empSel.removeAttribute('required');
        if (reqStar) reqStar.style.display = 'none';
    } else {
        if (infoEl) infoEl.style.display = 'none';
        if (empSel) empSel.setAttribute('required', 'required');
        if (reqStar) reqStar.style.display = 'inline';
    }
}

function openSubjectModal() {
    document.getElementById('sub_id').value = '0';
    document.getElementById('modalSubTitle').innerText = 'Tambah Mata Pelajaran';
    document.getElementById('sub_code').value = '';
    document.getElementById('sub_name').value = '';
    document.getElementById('sub_type').value = 'Umum';
    const kpiEl = document.getElementById('sub_deputi_kpi_category');
    if (kpiEl) kpiEl.value = '';
    document.getElementById('subjectModal').classList.add('active');
}
function editSubject(s) {
    document.getElementById('sub_id').value = s.id;
    document.getElementById('modalSubTitle').innerText = 'Edit Mapel: ' + s.name;
    document.getElementById('sub_code').value = s.code;
    document.getElementById('sub_name').value = s.name;
    document.getElementById('sub_type').value = s.type;
    const kpiEl = document.getElementById('sub_deputi_kpi_category');
    if (kpiEl) kpiEl.value = s.deputi_kpi_category || '';
    document.getElementById('subjectModal').classList.add('active');
}
function closeSubjectModal() {
    document.getElementById('subjectModal').classList.remove('active');
}

function openBulkSubjectModal() {
    const tbody = document.getElementById('bulkSubjectTbody');
    if (tbody && tbody.children.length === 0) {
        addBulkRows(5);
    }
    switchBulkTab('grid');
    document.getElementById('bulkSubjectModal').classList.add('active');
}
function closeBulkSubjectModal() {
    document.getElementById('bulkSubjectModal').classList.remove('active');
}
function switchBulkTab(tab) {
    const gridPane = document.getElementById('bulkGridPane');
    const pastePane = document.getElementById('bulkPastePane');
    const gridActs = document.getElementById('bulkGridActions');
    const btnG = document.getElementById('btnBulkTabGrid');
    const btnP = document.getElementById('btnBulkTabPaste');
    if (tab === 'paste') {
        gridPane.style.display = 'none';
        gridActs.style.display = 'none';
        pastePane.style.display = 'block';
        btnG.className = 'btn btn-outline btn-sm';
        btnP.className = 'btn btn-primary btn-sm';
    } else {
        gridPane.style.display = 'block';
        gridActs.style.display = 'flex';
        pastePane.style.display = 'none';
        btnG.className = 'btn btn-primary btn-sm';
        btnP.className = 'btn btn-outline btn-sm';
    }
}
function getBulkKpiOptionsHtml(selectedVal = '') {
    let html = '<option value="">-- Atur Nanti / Tanpa KPI --</option>';
    (POS_DATA.kpiStandards || []).forEach(k => {
        const sel = (k.kpi_category === selectedVal) ? ' selected' : '';
        html += `<option value="${esc(k.kpi_category)}"${sel}>${esc(k.kpi_category)} (KKM ${parseInt(k.kkm_score, 10)})</option>`;
    });
    return html;
}
function addBulkRows(count = 1, prefillList = null) {
    const tbody = document.getElementById('bulkSubjectTbody');
    if (!tbody) return;
    const total = prefillList ? prefillList.length : count;
    for (let i = 0; i < total; i++) {
        const item = prefillList ? prefillList[i] : { code: '', name: '', type: 'Umum', kpi: '' };
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td class="bulk-row-no" style="text-align:center; font-weight:600; color:#64748b;"></td>
            <td><input type="text" name="codes[]" class="form-control" value="${esc(item.code || '')}" placeholder="Auto" style="font-size:0.82rem; padding:6px 8px;"></td>
            <td><input type="text" name="names[]" class="form-control" value="${esc(item.name || '')}" placeholder="Nama Mata Pelajaran" style="font-size:0.84rem; padding:6px 8px;"></td>
            <td>
                <select name="types[]" class="form-control" style="font-size:0.82rem; padding:6px 6px;">
                    <option value="Umum" ${item.type === 'Umum' ? 'selected' : ''}>Umum</option>
                    <option value="Diniyah" ${item.type === 'Diniyah' ? 'selected' : ''}>Diniyah</option>
                    <option value="Tahfidz" ${item.type === 'Tahfidz' ? 'selected' : ''}>Tahfidz / TAHTA</option>
                    <option value="Tahsin" ${item.type === 'Tahsin' ? 'selected' : ''}>Tahsin</option>
                    <option value="Baca Latin" ${item.type === 'Baca Latin' ? 'selected' : ''}>Baca Latin</option>
                    <option value="National Kurikulum" ${item.type === 'National Kurikulum' ? 'selected' : ''}>National Kurikulum</option>
                </select>
            </td>
            <td style="text-align:center;">
                <button type="button" class="pos-icon-btn danger" onclick="this.closest('tr').remove(); renumberBulkRows();" title="Hapus baris"><i class="fa-solid fa-xmark"></i></button>
            </td>
        `;
        tbody.appendChild(tr);
    }
    renumberBulkRows();
}
function renumberBulkRows() {
    document.querySelectorAll('#bulkSubjectTbody .bulk-row-no').forEach((td, i) => {
        td.textContent = i + 1;
    });
}
function generateRowsFromPaste() {
    const raw = document.getElementById('bulkPasteTextarea').value || '';
    const defType = document.getElementById('bulkPasteDefaultType').value || 'Umum';
    const lines = raw.split(/\r?\n/).map(s => s.trim()).filter(Boolean);
    if (!lines.length) {
        alert('Tempel minimal 1 nama mata pelajaran.');
        return;
    }
    const tbody = document.getElementById('bulkSubjectTbody');
    // Hapus baris kosong yang belum diisi sebelum append
    Array.from(tbody.querySelectorAll('tr')).forEach(tr => {
        const nameInp = tr.querySelector('input[name="names[]"]');
        if (nameInp && !nameInp.value.trim()) tr.remove();
    });
    addBulkRows(0, lines.map(name => ({ code: '', name, type: defType, kpi: '' })));
    document.getElementById('bulkPasteTextarea').value = '';
    switchBulkTab('grid');
}
function confirmDeleteSubject(id, name, code) {
    if (!confirm(`Hapus mata pelajaran "${name}" (${code})?\n\nCatatan: Plotting guru/kelas pada mapel ini akan ikut dilepas. Mapel yang sudah memiliki data nilai siswa tidak dapat dihapus.`)) {
        return;
    }
    const form = document.getElementById('deleteSubjectForm');
    const idInput = document.getElementById('del_sub_id');
    if (form && idInput) {
        idInput.value = String(id);
        form.submit();
    }
}
function toggleAllSubjectChecks(masterCb) {
    document.querySelectorAll('.subject-bulk-check').forEach(cb => {
        cb.checked = !!masterCb.checked;
    });
    updateBulkDeleteSubjectsBar();
}
function updateBulkDeleteSubjectsBar() {
    const checked = document.querySelectorAll('.subject-bulk-check:checked');
    const bar = document.getElementById('bulkDeleteSubjectsBar');
    const cnt = document.getElementById('bulkDeleteSubjectsCount');
    if (cnt) cnt.textContent = checked.length;
    if (bar) bar.style.display = checked.length > 0 ? 'inline-flex' : 'none';
}
function confirmBulkDeleteSubjects() {
    const checked = Array.from(document.querySelectorAll('.subject-bulk-check:checked'));
    if (!checked.length) return;
    if (!confirm(`Hapus ${checked.length} mata pelajaran yang dipilih?\n\nCatatan: Mapel yang sudah memiliki data nilai siswa akan otomatis dilewati dan tetap aman.`)) {
        return;
    }
    const form = document.getElementById('bulkDeleteSubjectsForm');
    const box = document.getElementById('bulkDeleteSubjectsInputs');
    if (form && box) {
        box.innerHTML = checked.map(cb => `<input type="hidden" name="subject_ids[]" value="${Number(cb.value)}">`).join('');
        form.submit();
    }
}

document.addEventListener('DOMContentLoaded', () => {
    if (POS_DATA.canEdit) {
        renderBankTeachers();
        renderBankSubjects();
        renderClassBoard();
    }
    renderClassicMasterTable();
});
</script>
