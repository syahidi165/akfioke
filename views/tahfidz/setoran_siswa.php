<?php
// views/tahfidz/setoran_siswa.php
use Core\SecurityHelper;
use Core\CSRF;
use Core\Auth;

$baseUrl = Auth::baseUrl();
$totalSetoran = count($setoranLogs);
$totalLines = array_sum(array_column($setoranLogs, 'lines_count'));
$totalHalaman = round($totalLines / 15, 1);
$tuntasCount = count(array_filter($setoranLogs, fn($l) => !empty($l['is_completed'])));
$indoMonths = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];
$curMonth = (int)date('n');
?>

<style>
@font-face {
    font-family: 'KFGQPCUthmanic';
    src: url('<?= $baseUrl ?>/public/assets/webfonts/kfgqpc_hafs.woff2?v=2') format('woff2');
    font-weight: normal;
    font-style: normal;
    font-display: swap;
}
@font-face {
    font-family: 'MushafUthmani';
    src: url('<?= $baseUrl ?>/public/assets/webfonts/uthmani_mushaf.woff2') format('woff2');
    font-weight: normal;
    font-style: normal;
    font-display: swap;
}
.mushaf-modal-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.74);
    z-index: 9999;
    align-items: center;
    justify-content: center;
    padding: 10px;
}
.mushaf-modal-overlay.active {
    display: flex;
}
.mushaf-modal-box {
    background: #ffffff;
    border-radius: 14px;
    width: 100%;
    max-width: 760px;
    max-height: 95vh;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.38);
    transition: max-width 0.2s ease;
}
.mushaf-modal-box.is-spread-mode {
    max-width: 1260px;
}
.mushaf-spread {
    display: grid;
    grid-template-columns: 1fr 1fr;
    direction: rtl;
    gap: 0;
    max-width: 1200px;
    margin: 0 auto;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 12px 32px rgba(15, 23, 42, 0.16);
    background: #ffffff;
}
.mushaf-spread.single-page {
    grid-template-columns: 1fr;
    max-width: 660px;
}
.mushaf-sheet {
    background: #ffffff;
    padding: 12px 14px 10px 14px;
    position: relative;
}
.mushaf-spread:not(.single-page) .mushaf-sheet:first-child {
    border-left: 1px solid #cbd5e1;
    box-shadow: inset 12px 0 18px -14px rgba(15, 23, 42, 0.18);
}
.mushaf-spread:not(.single-page) .mushaf-sheet:last-child {
    box-shadow: inset -12px 0 18px -14px rgba(15, 23, 42, 0.18);
}
.mushaf-top-meta {
    direction: rtl;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    font-family: 'KFGQPCUthmanic', 'MushafUthmani', 'Amiri', serif;
    font-size: 0.92rem;
    color: #1e293b;
    padding: 0 6px 5px 6px;
}
.mushaf-ornate-frame {
    padding: 9px;
    border-radius: 8px;
    background-color: #e8f5e9;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='24' height='24' viewBox='0 0 24 24'%3E%3Crect width='24' height='24' fill='%23ffffff'/%3E%3Cpath d='M12 2L14.5 9.5L22 12L14.5 14.5L12 22L9.5 14.5L2 12L9.5 9.5Z' fill='%2343a047' opacity='0.85'/%3E%3Ccircle cx='12' cy='12' r='2.6' fill='%23f48fb1'/%3E%3Ccircle cx='0' cy='0' r='2' fill='%232e7d32'/%3E%3Ccircle cx='24' cy='0' r='2' fill='%232e7d32'/%3E%3Ccircle cx='0' cy='24' r='2' fill='%232e7d32'/%3E%3Ccircle cx='24' cy='24' r='2' fill='%232e7d32'/%3E%3C/svg%3E");
    border: 1.5px solid #2e7d32;
}
.mushaf-inner-page {
    background: #ffffff;
    border: 1.5px solid #2e7d32;
    outline: 1px solid #81c784;
    outline-offset: -4px;
    padding: 10px 12px;
    min-height: 430px;
}
.mushaf-surah-banner {
    background: linear-gradient(90deg, #43a047 0%, #81c784 16%, #e8f5e9 30%, #f1f8e9 50%, #e8f5e9 70%, #81c784 84%, #43a047 100%);
    border: 1.5px solid #2e7d32;
    border-radius: 8px;
    text-align: center;
    padding: 4px 12px;
    margin: 7px 0 4px 0;
    box-shadow: inset 0 0 0 2px rgba(255, 255, 255, 0.7);
}
.mushaf-surah-pill {
    display: inline-block;
    background: #fffdf7;
    border: 1px solid #2e7d32;
    border-radius: 999px;
    padding: 1px 16px;
    font-family: 'KFGQPCUthmanic', 'MushafUthmani', 'Amiri', serif;
    font-size: 1.05rem;
    font-weight: 700;
    color: #1b4332;
}
.mushaf-basmalah {
    font-family: 'KFGQPCUthmanic', 'MushafUthmani', 'Amiri', serif;
    text-align: center;
    font-size: 1.28rem;
    color: #0f172a;
    padding: 2px 0 4px 0;
    direction: rtl;
}
.mushaf-line {
    display: flex;
    align-items: center;
    gap: 6px;
    direction: rtl;
    padding: 2px 4px;
    border-radius: 5px;
    user-select: none;
    position: relative;
}
.mushaf-seg {
    display: inline;
    padding: 1px 2px;
    border-radius: 5px;
    cursor: pointer;
    transition: background 0.12s ease, box-shadow 0.12s ease;
}
.mushaf-seg:hover {
    background: rgba(13, 148, 136, 0.13);
}
.mushaf-seg.is-history {
    background: rgba(220, 252, 231, 0.92);
    border-bottom: 2px solid #16a34a;
}
.mushaf-seg.is-selected {
    background: rgba(186, 230, 253, 0.96) !important;
    border-bottom: 2px solid #0284c7 !important;
    box-shadow: inset 0 0 0 1px rgba(2, 132, 199, 0.25);
}
.mushaf-seg.is-start-anchor {
    background: rgba(254, 243, 199, 0.98) !important;
    border-bottom: 2px solid #d97706 !important;
}
.mushaf-ayah-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 22px;
    height: 22px;
    padding: 0 4px;
    margin: 0 2px 0 4px;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Ccircle cx='16' cy='16' r='13' fill='%23e8f5e9' stroke='%232e7d32' stroke-width='2'/%3E%3Ccircle cx='16' cy='16' r='9.5' fill='%23ffffff' stroke='%2381c784' stroke-width='1.2'/%3E%3Ccircle cx='16' cy='3' r='1.6' fill='%23f48fb1'/%3E%3Ccircle cx='16' cy='29' r='1.6' fill='%23f48fb1'/%3E%3Ccircle cx='3' cy='16' r='1.6' fill='%23f48fb1'/%3E%3Ccircle cx='29' cy='16' r='1.6' fill='%23f48fb1'/%3E%3C/svg%3E");
    background-size: contain;
    background-repeat: no-repeat;
    background-position: center;
    color: #1b4332;
    font-family: 'Segoe UI', Tahoma, 'Traditional Arabic', sans-serif;
    font-size: 0.74rem;
    font-weight: 700;
    line-height: 22px;
    vertical-align: middle;
    white-space: nowrap;
}
.mushaf-line-num {
    direction: ltr;
    flex-shrink: 0;
    width: 17px;
    height: 17px;
    border-radius: 50%;
    color: #94a3b8;
    font-size: 9.5px;
    font-weight: 600;
    opacity: 0.6;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.mushaf-line-text {
    flex: 1;
    min-width: 0;
    display: block;
    width: 100%;
    white-space: nowrap;
    overflow: hidden;
    font-family: 'KFGQPCUthmanic', 'MushafUthmani', 'Amiri', serif;
    font-size: 1.24rem;
    line-height: 2.0;
    color: #0f172a;
    text-align: center;
}
.mushaf-spread.single-page .mushaf-line-text {
    font-size: 1.36rem;
}
.mushaf-bottom-page-num {
    text-align: center;
    font-family: 'KFGQPCUthmanic', 'MushafUthmani', 'Amiri', serif;
    font-size: 1rem;
    font-weight: 700;
    color: #1e293b;
    padding-top: 5px;
}
@media (max-width: 1023px) {
    .mushaf-spread {
        grid-template-columns: 1fr;
        max-width: 660px;
    }
    .mushaf-modal-box.is-spread-mode {
        max-width: 720px;
    }
    .mushaf-spread:not(.single-page) .mushaf-sheet:first-child {
        border-left: none;
        box-shadow: none;
    }
    #mushafSpreadToggleGroup {
        display: none !important;
    }
}
@media (max-width: 640px) {
    .mushaf-sheet {
        padding: 8px 6px;
    }
    .mushaf-inner-page {
        padding: 8px 7px;
    }
    .mushaf-line {
        padding: 2px 2px;
        gap: 4px;
    }
}
</style>

<div class="page-header">
    <div>
        <h1 class="page-title">Setoran Hafalan &amp; Tahsin Santri</h1>
        <div class="page-subtitle">Kalkulator Mushaf Madinah 15 Baris, Evaluasi Tahsin/Tilawah, &amp; Mutaba'ah Capaian Tahfidz Santri (Terintegrasi KPI Unit &amp; Deputi).</div>
    </div>
    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        <a href="<?= $baseUrl ?>/tahfidz/ajukan-ujian" class="btn btn-outline">
            <i class="fa-solid fa-graduation-cap"></i> Ajukan Ujian ke Tutor
        </a>
        <a href="<?= $baseUrl ?>/tahfidz/rekap-siswa" class="btn btn-outline">
            <i class="fa-solid fa-chart-pie"></i> Rekapitulasi Capaian
        </a>
    </div>
</div>

<!-- Stats Grid -->
<div class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); margin-bottom: 24px;">
    <div class="stat-card">
        <div class="stat-icon" style="background: rgba(13, 148, 136, 0.12); color: #0d9488;">
            <i class="fa-solid fa-quran"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= $totalSetoran ?></div>
            <div class="stat-label">Total Setoran Dicatat</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background: rgba(99, 102, 241, 0.12); color: #6366f1;">
            <i class="fa-solid fa-lines-leaning"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= $totalLines ?></div>
            <div class="stat-label">Akumulasi Baris</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background: rgba(245, 158, 11, 0.12); color: #f59e0b;">
            <i class="fa-solid fa-book-open"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value">&plusmn; <?= $totalHalaman ?></div>
            <div class="stat-label">Halaman Mushaf</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background: rgba(16, 185, 129, 0.12); color: #10b981;">
            <i class="fa-solid fa-circle-check"></i>
        </div>
        <div class="stat-content">
            <div class="stat-value"><?= $tuntasCount ?></div>
            <div class="stat-label">Setoran Tuntas Target</div>
        </div>
    </div>
</div>

<!-- Form Card Input Setoran -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <h3 class="card-title" style="display: flex; align-items: center; gap: 8px; font-size: 1rem; margin: 0;">
            <i class="fa-solid fa-book-quran" style="color: #0d9488;"></i> Input Mutaba'ah Setoran Santri
        </h3>
        <?php if ($currentHalaqah): ?>
            <span class="badge badge-info" style="font-weight: 600;">
                <i class="fa-solid fa-users" style="margin-right: 4px;"></i> Halaqah: <?= SecurityHelper::escape($currentHalaqah['name']) ?>
            </span>
        <?php endif; ?>
    </div>
    <div class="card-body" style="padding: 20px;">
        <?php if (!$currentHalaqah): ?>
            <div style="background: rgba(245, 158, 11, 0.1); border-left: 4px solid #f59e0b; padding: 14px 18px; border-radius: 4px; color: #b45309; font-size: 0.9rem;">
                <i class="fa-solid fa-triangle-exclamation" style="margin-right: 6px;"></i>
                Anda belum memiliki kelompok halaqah yang diampu pada Tahun Ajaran aktif. Silakan hubungi <strong>Koordinator Tahfidz</strong> untuk plotting kelompok halaqah.
            </div>
        <?php else: ?>
            <form action="<?= $baseUrl ?>/tahfidz/setoran-siswa/save" method="POST" id="setoranForm">
                <?= CSRF::field() ?>
                <input type="hidden" name="halaqah_id" value="<?= $currentHalaqah['id'] ?>">
                <input type="hidden" name="page_start" id="pageStart" value="">
                <input type="hidden" name="page_end" id="pageEnd" value="">
                <input type="hidden" name="line_start" id="lineStart" value="">
                <input type="hidden" name="line_end" id="lineEnd" value="">

                <!-- Banner & Tombol Mushaf Madinah Interaktif -->
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; background: linear-gradient(135deg, #f0fdfa 0%, #eff6ff 100%); border: 1px solid #99f6e4; border-radius: 10px; padding: 12px 16px; margin-bottom: 16px;">
                    <div style="font-size: 0.84rem; color: #0f766e;">
                        <strong><i class="fa-solid fa-book-quran"></i> Mushaf Madinah Interaktif (15 Baris):</strong>
                        Cukup ketuk <strong>Baris Awal &rarr; Baris Akhir</strong> pada mushaf untuk mendeteksi surat, ayat, dan jumlah baris secara otomatis.
                        <div id="mushafPickSummary" style="font-size: 0.76rem; color: #0369a1; font-weight: 600; margin-top: 2px; display: none;"></div>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm" onclick="openMushafModal('')" style="background: #0d9488; border-color: #0d9488; font-weight: 700; padding: 8px 14px;">
                        <i class="fa-solid fa-highlighter"></i> Buka Mushaf Interaktif
                    </button>
                </div>

                <!-- Grid Baris 1: Santri, Bulan, Kategori, Kalkulasi -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 18px;">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-weight: 600; font-size: 0.85rem;">Pilih Santri <span style="color: #ef4444;">*</span></label>
                        <select name="student_id" id="studentSelect" class="form-control" required onchange="updateTahfidzRumusAPreview('')">
                            <option value="">-- Pilih Santri di Halaqah --</option>
                            <?php foreach ($students as $st): ?>
                                <option value="<?= $st['id'] ?>">
                                    <?= SecurityHelper::escape($st['nama']) ?> (NIS: <?= SecurityHelper::escape($st['nis']) ?> - <?= SecurityHelper::escape($st['class_name'] ?? 'Non-Kelas') ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-weight: 600; font-size: 0.85rem;">Bulan Setoran</label>
                        <select name="month_num" id="monthSelect" class="form-control" required onchange="updateTahfidzRumusAPreview('')">
                            <?php foreach ($indoMonths as $mNum => $mName): ?>
                                <option value="<?= $mNum ?>" <?= $mNum === $curMonth ? 'selected' : '' ?>><?= $mName ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-weight: 600; font-size: 0.85rem;">Kategori Santri <span style="color: #ef4444;">*</span></label>
                        <select name="student_type" id="studentType" class="form-control" required>
                            <option value="MHML">MHML (Mudah Hafal Mudah Lupa)</option>
                            <option value="MHSL">MHSL (Mudah Hafal Susah Lupa)</option>
                            <option value="SHSL">SHSL (Susah Hafal Susah Lupa)</option>
                            <option value="SHML">SHML (Susah Hafal Mudah Lupa)</option>
                        </select>
                    </div>

                    <div class="form-group" style="margin: 0;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                            <label class="form-label" style="font-weight: 600; font-size: 0.85rem; margin: 0;">Jumlah Baris Setoran <span style="color: #ef4444;">*</span></label>
                            <span id="lineCalcBadge" style="font-weight: 700; color: #0f766e; font-size: 0.78rem;">15 Baris (1 Hal)</span>
                        </div>
                        <input type="number" name="lines_count" id="linesCount" class="form-control" value="15" min="1" max="6000" required oninput="updateTahfidzRumusAPreview('')">
                        <div id="targetStatus" style="font-size: 0.74rem; color: var(--text-muted, #64748b); margin-top: 3px;">Otomatis dari Mushaf, atau ketik jumlah baris langsung</div>
                    </div>
                </div>

                <!-- Grid Baris 2: Surah Mulai, Ayat Mulai, Surah Selesai, Ayat Selesai (Dibatasi Sesuai Jumlah Ayat Surah) -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 18px; background: #f8fafc; padding: 16px; border-radius: 8px; border: 1px solid var(--border-color, #e2e8f0);">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-weight: 600; font-size: 0.85rem;">Surah Mulai</label>
                        <select name="surah_start" id="surahStart" class="form-control" required onchange="handleSurahChange('start', '')">
                            <?php foreach ($surahs as $surah): ?>
                                <option value="<?= $surah['surah_number'] ?>" 
                                        data-verses="<?= (int)$surah['verses_count'] ?>" 
                                        <?= $surah['surah_number'] == 114 ? 'selected' : '' ?>>
                                    <?= $surah['surah_number'] ?>. <?= SecurityHelper::escape($surah['name_id']) ?> (Hal <?= $surah['start_page'] ?> - <?= $surah['verses_count'] ?> Ayat)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="margin: 0;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                            <label class="form-label" style="font-weight: 600; font-size: 0.85rem; margin: 0;">Ayat Mulai <span style="color: #ef4444;">*</span></label>
                            <span id="ayahStartHint" style="font-size: 0.72rem; color: #0d9488; font-weight: 600;">(1 - 6)</span>
                        </div>
                        <input type="number" name="ayah_start" id="ayahStart" class="form-control" value="1" min="1" max="6" required oninput="validateAyahInput(this)" onchange="validateAyahInput(this)">
                    </div>

                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-weight: 600; font-size: 0.85rem;">Surah Selesai</label>
                        <select name="surah_end" id="surahEnd" class="form-control" required onchange="handleSurahChange('end', '')">
                            <?php foreach ($surahs as $surah): ?>
                                <option value="<?= $surah['surah_number'] ?>" 
                                        data-verses="<?= (int)$surah['verses_count'] ?>" 
                                        <?= $surah['surah_number'] == 114 ? 'selected' : '' ?>>
                                    <?= $surah['surah_number'] ?>. <?= SecurityHelper::escape($surah['name_id']) ?> (Hal <?= $surah['end_page'] ?> - <?= $surah['verses_count'] ?> Ayat)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="margin: 0;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                            <label class="form-label" style="font-weight: 600; font-size: 0.85rem; margin: 0;">Ayat Selesai <span style="color: #ef4444;">*</span></label>
                            <span id="ayahEndHint" style="font-size: 0.72rem; color: #0d9488; font-weight: 600;">(1 - 6)</span>
                        </div>
                        <input type="number" name="ayah_end" id="ayahEnd" class="form-control" value="6" min="1" max="6" required oninput="validateAyahInput(this)" onchange="validateAyahInput(this)">
                    </div>
                </div>

                <!-- Grid Baris 2.5: 2 Kolom Penilaian Berdampingan (Tahfidz Terkunci Rumus A & Tahsin) -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-bottom: 18px;">
                    <!-- Kolom 1: Penilaian Tahfidz (Auto Rumus A Terkunci) -->
                    <div style="background: rgba(79, 70, 229, 0.04); padding: 14px 16px; border-radius: 8px; border: 1px solid rgba(79, 70, 229, 0.25);">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <label class="form-label" style="font-weight: 700; font-size: 0.85rem; margin: 0; color: #4f46e5;">
                                <i class="fa-solid fa-lock" style="margin-right: 4px;"></i> Kolom 1: Nilai Tahfidz (Rumus A Terkunci)
                            </label>
                            <span class="badge" style="background: #eef2ff; color: #4338ca; font-size: 0.7rem;">Otomatis Sistem</span>
                        </div>
                        <input type="number" step="0.1" min="0" max="100" name="tahfidz_score" id="tahfidzScore" class="form-control" value="0" readonly style="background: #f1f5f9; font-weight: 700; color: #312e81; cursor: not-allowed;">
                        <div id="tahfidzFormulaHint" style="font-size: 0.75rem; color: #475569; margin-top: 6px;">
                            Pilih santri untuk melihat target bulanan &amp; konversi otomatis Rumus A.
                        </div>
                    </div>

                    <!-- Kolom 2: Penilaian Tahsin (Input Guru Halaqah) -->
                    <div style="background: rgba(13, 148, 136, 0.04); padding: 14px 16px; border-radius: 8px; border: 1px dashed rgba(13, 148, 136, 0.35);">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <label class="form-label" style="font-weight: 700; font-size: 0.85rem; margin: 0; color: #0f766e;">
                                <i class="fa-solid fa-spell-check" style="margin-right: 4px;"></i> Kolom 2: Penilaian Tahsin
                            </label>
                            <span style="font-size: 0.72rem; color: #64748b;">Makhraj, Mad, Tajwid</span>
                        </div>
                        <div style="display: grid; grid-template-columns: 1.3fr 1fr; gap: 10px;">
                            <select name="tahsin_level" id="tahsinLevel" class="form-control" required>
                                <option value="Al-Qur'an Tartil">Al-Qur'an Tartil (Mushaf)</option>
                                <option value="Tajwid & Gharib">Tajwid &amp; Gharib Al-Qur'an</option>
                                <option value="Tahsin Jilid 6">Tahsin / Tilawati / Ummi Jilid 6</option>
                                <option value="Tahsin Jilid 5">Tahsin / Tilawati / Ummi Jilid 5</option>
                                <option value="Tahsin Jilid 4">Tahsin / Tilawati / Ummi Jilid 4</option>
                                <option value="Tahsin Jilid 3">Tahsin / Tilawati / Ummi Jilid 3</option>
                                <option value="Tahsin Jilid 2">Tahsin / Tilawati / Ummi Jilid 2</option>
                                <option value="Tahsin Jilid 1">Tahsin / Tilawati / Ummi Jilid 1</option>
                                <option value="Pra-Tahsin / Makharijul Huruf">Pra-Tahsin / Makharijul Huruf</option>
                            </select>
                            <input type="number" step="0.1" min="0" max="100" name="tahsin_score" id="tahsinScore" class="form-control" value="85" placeholder="Nilai 0-100">
                        </div>
                    </div>
                </div>

                <!-- Grid Baris 3: Ujian Tahfidz Checkbox & Catatan Mutaba'ah -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; align-items: start; margin-bottom: 20px;">
                    <div>
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 600; font-size: 0.875rem; color: #0d9488;">
                            <input type="checkbox" name="is_exam_prep" id="isExamPrep" value="1" onchange="toggleExamJuz(this)">
                            <span>Daftarkan Langsung ke Antrean Ujian Tahfidz</span>
                        </label>
                        <div id="examJuzGroup" style="display: none; margin-top: 10px;">
                            <label class="form-label" style="font-weight: 600; font-size: 0.85rem;">Pilih Juz yang Diujikan</label>
                            <select name="exam_juz" class="form-control" style="border-color: #0d9488;">
                                <?php for ($j = 30; $j >= 1; $j--): ?>
                                    <option value="<?= $j ?>">Juz <?= $j ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-weight: 600; font-size: 0.85rem;">Catatan Mutaba'ah Guru</label>
                        <input type="text" name="tutor_notes" class="form-control" placeholder="Contoh: Kelancaran baik, perbaiki makhraj huruf 'Ain">
                    </div>
                </div>

                <div style="display: flex; justify-content: flex-end;">
                    <button type="submit" class="btn btn-primary" style="padding: 10px 24px; font-weight: 600;">
                        <i class="fa-solid fa-floppy-disk" style="margin-right: 6px;"></i> Simpan Setoran Hafalan
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- Card Riwayat Setoran -->
<div class="card">
    <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding: 16px 20px; display: flex; justify-content: space-between; align-items: center;">
        <h3 class="card-title" style="display: flex; align-items: center; gap: 8px; font-size: 1rem; margin: 0;">
            <i class="fa-solid fa-clock-rotate-left" style="color: #0d9488;"></i> Riwayat Setoran Santri di Halaqah Ini
        </h3>
        <span class="badge badge-secondary"><?= $totalSetoran ?> Catatan</span>
    </div>
    <div class="card-body" style="padding: 0;">
        <div style="overflow-x: auto;">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 40px; text-align: center;">No</th>
                        <th>Nama Santri</th>
                        <th>Bulan &amp; Kategori</th>
                        <th>Jangkauan Hafalan</th>
                        <th style="text-align: center;">Baris &amp; Hal</th>
                        <th>Materi &amp; Nilai Tahsin</th>
                        <th style="text-align: center;">Nilai Tahfidz</th>
                        <th style="text-align: center;">Status</th>
                        <th>Catatan Mutaba'ah</th>
                        <th style="width: 100px; text-align: center;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($setoranLogs)): ?>
                        <tr>
                            <td colspan="10" style="text-align: center; padding: 36px; color: var(--text-muted, #64748b);">
                                <i class="fa-solid fa-book-open" style="font-size: 2rem; margin-bottom: 8px; display: block; opacity: 0.5;"></i>
                                Belum ada catatan setoran santri di halaqah ini.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($setoranLogs as $idx => $log): ?>
                            <tr>
                                <td style="text-align: center;"><?= $idx + 1 ?></td>
                                <td>
                                    <div style="font-weight: 600; color: var(--text-main, #0f172a);"><?= SecurityHelper::escape($log['student_name']) ?></div>
                                    <div style="font-size: 0.8rem; color: var(--text-muted, #64748b);">NIS: <?= SecurityHelper::escape($log['nis']) ?></div>
                                </td>
                                <td>
                                    <div style="font-weight: 500;"><?= SecurityHelper::getNamaBulan((int)$log['month_num']) ?></div>
                                    <span class="badge" style="background: #f1f5f9; color: #334155; font-size: 0.6875rem; border: 1px solid #cbd5e1; margin-top: 3px;" title="<?= match($log['student_type'] ?? '') {
                                        'MHML' => 'Mudah Hafal Mudah Lupa',
                                        'MHSL' => 'Mudah Hafal Susah Lupa',
                                        'SHSL' => 'Susah Hafal Susah Lupa',
                                        'SHML' => 'Susah Hafal Mudah Lupa',
                                        default => $log['student_type'] ?? '-'
                                    } ?>">
                                        <?= SecurityHelper::escape($log['student_type'] ?? 'MHML') ?>
                                    </span>
                                </td>
                                <td>
                                    <span style="font-weight: 500;">
                                        <?= SecurityHelper::escape($log['surah_start_name']) ?>:<?= $log['ayah_start'] ?>
                                        s/d <?= SecurityHelper::escape($log['surah_end_name']) ?>:<?= $log['ayah_end'] ?>
                                    </span>
                                </td>
                                <td style="text-align: center;">
                                    <div><strong style="color: #0f766e;"><?= $log['lines_count'] ?></strong> baris</div>
                                    <div style="font-size: 0.75rem; color: var(--text-muted, #64748b);">Hal. <?= $log['page_start'] ?>-<?= $log['page_end'] ?></div>
                                </td>
                                <td>
                                    <div style="font-size: 0.8rem; font-weight: 600; color: #0f766e;">
                                        <?= SecurityHelper::escape($log['tahsin_level'] ?? "Al-Qur'an Tartil") ?>
                                    </div>
                                    <span class="badge" style="background: rgba(13, 148, 136, 0.12); color: #0d9488; font-weight: 700; margin-top: 2px;">
                                        Nilai: <?= isset($log['tahsin_score']) && $log['tahsin_score'] !== null ? number_format((float)$log['tahsin_score'], 1) : '-' ?>
                                    </span>
                                </td>
                                <td style="text-align: center;">
                                    <span class="badge" style="background: rgba(79, 70, 229, 0.12); color: #4f46e5; font-weight: 700; font-size: 0.85rem;">
                                        <?= isset($log['tahfidz_score']) && $log['tahfidz_score'] !== null ? number_format((float)$log['tahfidz_score'], 1) : '-' ?>
                                    </span>
                                </td>
                                <td style="text-align: center;">
                                    <?php if ($log['is_completed']): ?>
                                        <span class="badge badge-success"><i class="fa-solid fa-check" style="margin-right: 4px;"></i> Tuntas</span>
                                    <?php else: ?>
                                        <span class="badge badge-warning" style="background: rgba(245, 158, 11, 0.15); color: #d97706;">
                                            <i class="fa-solid fa-hourglass-half" style="margin-right: 4px;"></i> Berproses
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td style="font-size: 0.85rem; color: var(--text-muted, #64748b);">
                                    <?= SecurityHelper::escape($log['tutor_notes'] ?: '-') ?>
                                </td>
                                <td style="text-align: center;">
                                    <div style="display: flex; gap: 6px; justify-content: center; align-items: center;">
                                        <!-- Tombol Edit Riwayat Setoran -->
                                        <button type="button" class="btn btn-outline btn-sm" onclick='openEditSetoranModal(<?= htmlspecialchars(json_encode($log), ENT_QUOTES, "UTF-8") ?>)' style="padding: 4px 8px; font-size: 0.75rem; color: #0284c7; border-color: #0284c7;" title="Edit Riwayat Setoran">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                        </button>
                                        <!-- Form Hapus Riwayat Setoran -->
                                        <form method="POST" action="<?= $baseUrl ?>/tahfidz/setoran-siswa/delete" onsubmit="return confirm('Apakah Anda yakin ingin menghapus catatan riwayat setoran santri <?= SecurityHelper::escape($log['student_name']) ?> ini? Data yang dihapus tidak dapat dikembalikan.')" style="margin: 0; display: inline;">
                                            <?= CSRF::field() ?>
                                            <input type="hidden" name="id" value="<?= (int)$log['id'] ?>">
                                            <button type="submit" class="btn btn-outline btn-sm" style="padding: 4px 8px; font-size: 0.75rem; color: #ef4444; border-color: #ef4444;" title="Hapus Riwayat Setoran">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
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

<!-- Modal Edit Riwayat Setoran Santri -->
<div class="modal-overlay" id="editSetoranModal">
    <div class="modal-container" style="max-width: 680px; width: 95%;">
        <form action="<?= $baseUrl ?>/tahfidz/setoran-siswa/update" method="POST" id="editSetoranForm">
            <?= CSRF::field() ?>
            <input type="hidden" name="id" id="edit_id">

            <div class="modal-header" style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 16px 20px;">
                <h3 class="card-title" style="margin: 0; font-size: 1.05rem; display: flex; align-items: center; gap: 8px; color: #0f172a;">
                    <i class="fa-solid fa-pen-to-square" style="color: #0d9488;"></i> Edit Riwayat Setoran Santri
                </h3>
                <button type="button" class="btn btn-outline btn-sm" onclick="closeEditSetoranModal()">&times;</button>
            </div>

            <div class="modal-body" style="padding: 20px;">
                <!-- Row 1: Santri, Bulan, Kategori, Jumlah Baris -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin-bottom: 16px;">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-weight: 600; font-size: 0.85rem;">Santri <span style="color: #ef4444;">*</span></label>
                        <select name="student_id" id="edit_student_id" class="form-control" required onchange="updateTahfidzRumusAPreview('edit_')">
                            <?php foreach ($students as $st): ?>
                                <option value="<?= $st['id'] ?>">
                                    <?= SecurityHelper::escape($st['nama']) ?> (NIS: <?= SecurityHelper::escape($st['nis']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-weight: 600; font-size: 0.85rem;">Bulan Setoran <span style="color: #ef4444;">*</span></label>
                        <select name="month_num" id="edit_month_num" class="form-control" required onchange="updateTahfidzRumusAPreview('edit_')">
                            <?php foreach ($indoMonths as $mNum => $mName): ?>
                                <option value="<?= $mNum ?>"><?= $mName ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-weight: 600; font-size: 0.85rem;">Kategori Santri <span style="color: #ef4444;">*</span></label>
                        <select name="student_type" id="edit_student_type" class="form-control" required>
                            <option value="MHML">MHML (Mudah Hafal Mudah Lupa)</option>
                            <option value="MHSL">MHSL (Mudah Hafal Susah Lupa)</option>
                            <option value="SHSL">SHSL (Susah Hafal Susah Lupa)</option>
                            <option value="SHML">SHML (Susah Hafal Mudah Lupa)</option>
                        </select>
                    </div>

                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-weight: 600; font-size: 0.85rem;">Jumlah Baris <span style="color: #ef4444;">*</span></label>
                        <input type="number" name="lines_count" id="edit_lines_count" class="form-control" value="15" min="1" max="6000" required oninput="updateTahfidzRumusAPreview('edit_')">
                    </div>
                </div>

                <!-- Row 2: Surah & Ayat -->
                <input type="hidden" name="page_start" id="edit_page_start" value="">
                <input type="hidden" name="page_end" id="edit_page_end" value="">
                <input type="hidden" name="line_start" id="edit_line_start" value="">
                <input type="hidden" name="line_end" id="edit_line_end" value="">
                <div style="background: #f8fafc; border: 1px solid var(--border-color, #e2e8f0); border-radius: 8px; padding: 14px; margin-bottom: 16px;">
                    <div style="font-size: 0.8125rem; font-weight: 600; color: #475569; margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                        <span><i class="fa-solid fa-book-quran" style="color: #0d9488;"></i> Rentang Surah &amp; Batasan Ayat</span>
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <button type="button" class="btn btn-outline btn-sm" onclick="openMushafModal('edit_')" style="border-color: #0d9488; color: #0f766e; font-size: 0.76rem; padding: 3px 10px;">
                                <i class="fa-solid fa-highlighter"></i> Pilih via Mushaf
                            </button>
                            <span id="edit_lineCalcBadge" style="font-weight: 700; color: #0d9488;">0 Baris</span>
                        </div>
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 12px;">
                        <div class="form-group" style="margin: 0;">
                            <label class="form-label" style="font-weight: 600; font-size: 0.8125rem;">Surah Mulai</label>
                            <select name="surah_start" id="edit_surah_start" class="form-control" required onchange="handleSurahChange('start', 'edit_')">
                                <?php foreach ($surahs as $surah): ?>
                                    <option value="<?= $surah['surah_number'] ?>" data-verses="<?= (int)$surah['verses_count'] ?>">
                                        <?= $surah['surah_number'] ?>. <?= SecurityHelper::escape($surah['name_id']) ?> (<?= $surah['verses_count'] ?> Ayat)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group" style="margin: 0;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                                <label class="form-label" style="font-weight: 600; font-size: 0.8125rem; margin: 0;">Ayat Mulai</label>
                                <span id="edit_ayahStartHint" style="font-size: 0.7rem; color: #0d9488; font-weight: 600;">(1 - 6)</span>
                            </div>
                            <input type="number" name="ayah_start" id="edit_ayah_start" class="form-control" value="1" min="1" max="6" required oninput="validateAyahInput(this)" onchange="validateAyahInput(this)">
                        </div>

                        <div class="form-group" style="margin: 0;">
                            <label class="form-label" style="font-weight: 600; font-size: 0.8125rem;">Surah Selesai</label>
                            <select name="surah_end" id="edit_surah_end" class="form-control" required onchange="handleSurahChange('end', 'edit_')">
                                <?php foreach ($surahs as $surah): ?>
                                    <option value="<?= $surah['surah_number'] ?>" data-verses="<?= (int)$surah['verses_count'] ?>">
                                        <?= $surah['surah_number'] ?>. <?= SecurityHelper::escape($surah['name_id']) ?> (<?= $surah['verses_count'] ?> Ayat)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group" style="margin: 0;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                                <label class="form-label" style="font-weight: 600; font-size: 0.8125rem; margin: 0;">Ayat Selesai</label>
                                <span id="edit_ayahEndHint" style="font-size: 0.7rem; color: #0d9488; font-weight: 600;">(1 - 6)</span>
                            </div>
                            <input type="number" name="ayah_end" id="edit_ayah_end" class="form-control" value="6" min="1" max="6" required oninput="validateAyahInput(this)" onchange="validateAyahInput(this)">
                        </div>
                    </div>
                </div>

                <!-- Row 2.5: Evaluasi Tahsin & Nilai Tahfidz (Rumus A Terkunci) -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 16px;">
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-weight: 600; font-size: 0.8125rem; color: #0f766e;">Materi / Jilid Tahsin</label>
                        <select name="tahsin_level" id="edit_tahsin_level" class="form-control" required>
                            <option value="Al-Qur'an Tartil">Al-Qur'an Tartil (Mushaf)</option>
                            <option value="Tajwid & Gharib">Tajwid &amp; Gharib Al-Qur'an</option>
                            <option value="Tahsin Jilid 6">Tahsin / Tilawati / Ummi Jilid 6</option>
                            <option value="Tahsin Jilid 5">Tahsin / Tilawati / Ummi Jilid 5</option>
                            <option value="Tahsin Jilid 4">Tahsin / Tilawati / Ummi Jilid 4</option>
                            <option value="Tahsin Jilid 3">Tahsin / Tilawati / Ummi Jilid 3</option>
                            <option value="Tahsin Jilid 2">Tahsin / Tilawati / Ummi Jilid 2</option>
                            <option value="Tahsin Jilid 1">Tahsin / Tilawati / Ummi Jilid 1</option>
                            <option value="Pra-Tahsin / Makharijul Huruf">Pra-Tahsin / Makharijul Huruf</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-weight: 600; font-size: 0.8125rem; color: #0f766e;">Nilai Tahsin (0-100)</label>
                        <input type="number" step="0.1" min="0" max="100" name="tahsin_score" id="edit_tahsin_score" class="form-control" value="85" placeholder="Nilai 0-100">
                    </div>
                    <div class="form-group" style="margin: 0;">
                        <label class="form-label" style="font-weight: 600; font-size: 0.8125rem; color: #4f46e5;">
                            <i class="fa-solid fa-lock"></i> Nilai Tahfidz (Rumus A)
                        </label>
                        <input type="number" step="0.1" min="0" max="100" name="tahfidz_score" id="edit_tahfidz_score" class="form-control" value="0" readonly style="background: #f1f5f9; font-weight: 700; color: #312e81; cursor: not-allowed;">
                        <div id="edit_tahfidzFormulaHint" style="font-size: 0.72rem; color: #475569; margin-top: 4px;"></div>
                    </div>
                </div>

                <div class="form-group" style="margin: 0;">
                    <label class="form-label" style="font-weight: 600; font-size: 0.85rem;">Catatan Mutaba'ah Guru</label>
                    <input type="text" name="tutor_notes" id="edit_tutor_notes" class="form-control" placeholder="Contoh: Kelancaran baik, perbaiki makhraj huruf...">
                </div>
            </div>

            <div class="modal-footer" style="padding: 14px 20px; background: #f8fafc; display: flex; justify-content: flex-end; gap: 10px; border-top: 1px solid #e2e8f0;">
                <button type="button" class="btn btn-outline" onclick="closeEditSetoranModal()">Batal</button>
                <button type="submit" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-floppy-disk"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL MUSHAF MADINAH INTERAKTIF -->
<div id="mushafModal" class="mushaf-modal-overlay">
    <div id="mushafModalBox" class="mushaf-modal-box is-spread-mode">
        <div style="padding: 11px 18px; background: #1b4332; color: #ffffff; display: flex; justify-content: space-between; align-items: center; gap: 10px;">
            <div>
                <h3 style="margin: 0; font-size: 1rem; font-weight: 700; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-book-quran"></i> Mushaf Madinah Interaktif (KFGQPC V1 &bull; 15 Baris)
                </h3>
                <div id="mushafStudentSubtitle" style="font-size: 0.76rem; color: #d8f3dc; margin-top: 2px;">
                    Ketuk ayat awal lalu ketuk ayat akhir untuk menyorot hafalan santri
                </div>
            </div>
            <button type="button" class="btn btn-sm" onclick="closeMushafModal()" style="background: rgba(255,255,255,0.18); color: #ffffff; border: none; font-size: 1.1rem; padding: 4px 10px;">&times;</button>
        </div>

        <!-- Toolbar Navigasi & Legenda -->
        <div style="padding: 9px 16px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between;">
            <div style="display: flex; flex-wrap: wrap; gap: 6px; align-items: center;">
                <select id="mushafJuzSelect" class="form-control" style="width: 92px; padding: 5px 8px; font-size: 0.8rem;" onchange="jumpMushafJuz(this.value)">
                    <?php for ($j = 1; $j <= 30; $j++): ?>
                        <option value="<?= $j ?>">Juz <?= $j ?></option>
                    <?php endfor; ?>
                </select>
                <select id="mushafSurahSelect" class="form-control" style="width: 170px; padding: 5px 8px; font-size: 0.8rem;" onchange="jumpMushafSurah(this.value)">
                    <?php foreach ($surahs as $surah): ?>
                        <option value="<?= $surah['surah_number'] ?>"><?= $surah['surah_number'] ?>. <?= SecurityHelper::escape($surah['name_id']) ?></option>
                    <?php endforeach; ?>
                </select>
                <div style="display: inline-flex; align-items: center; gap: 4px;">
                    <button type="button" class="btn btn-outline btn-sm" onclick="stepMushafPage(-1)" title="Halaman Sebelumnya" style="padding: 5px 9px;"><i class="fa-solid fa-chevron-left"></i></button>
                    <span style="font-size: 0.78rem; font-weight: 600; color: #475569;">Hal</span>
                    <input type="number" id="mushafPageInput" min="1" max="604" value="582" class="form-control" style="width: 66px; padding: 4px 6px; font-size: 0.82rem; text-align: center; font-weight: 700;" onchange="goToMushafPage(this.value)">
                    <button type="button" class="btn btn-outline btn-sm" onclick="stepMushafPage(1)" title="Halaman Berikutnya" style="padding: 5px 9px;"><i class="fa-solid fa-chevron-right"></i></button>
                </div>
                <div id="mushafSpreadToggleGroup" style="display: inline-flex; border: 1px solid #cbd5e1; border-radius: 6px; overflow: hidden;">
                    <button type="button" id="btnMushafMode1" class="btn btn-sm" onclick="setMushafSpreadMode(1)" style="border: none; border-radius: 0; font-size: 0.75rem; padding: 5px 9px; background: #ffffff; color: #475569;">1 Hal</button>
                    <button type="button" id="btnMushafMode2" class="btn btn-sm" onclick="setMushafSpreadMode(2)" style="border: none; border-radius: 0; font-size: 0.75rem; padding: 5px 9px; background: #1b4332; color: #ffffff; font-weight: 700;">2 Hal</button>
                </div>
                <button type="button" id="btnMushafLastProgress" class="btn btn-outline btn-sm" onclick="jumpToStudentLastPage()" style="border-color: #16a34a; color: #15803d; font-size: 0.76rem; padding: 5px 9px; display: none;">
                    <i class="fa-solid fa-bookmark"></i> Setoran Terakhir
                </button>
            </div>
            <div style="display: flex; gap: 10px; align-items: center; font-size: 0.72rem; color: #475569;">
                <span style="display: inline-flex; align-items: center; gap: 4px;"><span style="width: 12px; height: 12px; background: #dcfce7; border: 1px solid #16a34a; border-radius: 3px; display: inline-block;"></span> Sudah Disetor</span>
                <span style="display: inline-flex; align-items: center; gap: 4px;"><span style="width: 12px; height: 12px; background: #bae6fd; border: 1px solid #0284c7; border-radius: 3px; display: inline-block;"></span> Pilihan Baru</span>
            </div>
        </div>

        <!-- Area Kertas Mushaf (1 Lembar / 2 Lembar Buku Terbuka) -->
        <div id="mushafScrollArea" style="flex: 1; overflow-y: auto; padding: 14px; background: #e2e8f0;">
            <div id="mushafSpreadContainer" class="mushaf-spread">
                <div style="grid-column: 1 / -1; text-align: center; padding: 48px 16px; color: #64748b;">
                    <i class="fa-solid fa-spinner fa-spin" style="font-size: 1.5rem; margin-bottom: 8px;"></i>
                    <div>Memuat halaman mushaf...</div>
                </div>
            </div>
        </div>

        <!-- Footer Ringkasan & Terapkan -->
        <div style="padding: 12px 18px; background: #ffffff; border-top: 1px solid #e2e8f0; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px;">
            <div id="mushafSelectionStatus" style="font-size: 0.82rem; color: #334155;">
                Belum ada baris dipilih. Ketuk baris awal &rarr; ketuk baris akhir.
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <button type="button" class="btn btn-outline btn-sm" onclick="resetMushafSelection()">
                    <i class="fa-solid fa-rotate-left"></i> Reset
                </button>
                <button type="button" class="btn btn-outline btn-sm" onclick="closeMushafModal()">Batal</button>
                <button type="button" id="btnApplyMushafSelection" class="btn btn-primary btn-sm" onclick="applyMushafSelection()" disabled style="background: #0d9488; border-color: #0d9488; font-weight: 700; padding: 6px 14px;">
                    <i class="fa-solid fa-check"></i> Terapkan ke Form
                </button>
            </div>
        </div>
    </div>
</div>

<script>
const STUDENT_TARGETS = <?= json_encode($studentTargets ?? [], JSON_UNESCAPED_UNICODE) ?>;
let editingOriginalLines = 0;

function toggleExamJuz(cb) {
    const group = document.getElementById('examJuzGroup');
    if (group) group.style.display = cb.checked ? 'block' : 'none';
}

function handleSurahChange(type, prefix) {
    prefix = prefix || '';
    const isStart = (type === 'start');
    const selectId = prefix + (isStart ? 'surahStart' : 'surahEnd');
    const selectElem = document.getElementById(selectId) || document.getElementById(prefix + (isStart ? 'surah_start' : 'surah_end'));
    const inputId = prefix + (isStart ? 'ayahStart' : 'ayahEnd');
    const inputElem = document.getElementById(inputId) || document.getElementById(prefix + (isStart ? 'ayah_start' : 'ayah_end'));
    const hintElem = document.getElementById(prefix + (isStart ? 'ayahStartHint' : 'ayahEndHint'));

    if (!selectElem || !inputElem) return;

    const opt = selectElem.options[selectElem.selectedIndex];
    const verses = parseInt(opt ? opt.getAttribute('data-verses') : 1, 10) || 1;

    inputElem.max = verses;
    if (hintElem) {
        hintElem.innerText = '(1 - ' + verses + ')';
    }

    let val = parseInt(inputElem.value, 10);
    if (isNaN(val) || val < 1) {
        inputElem.value = 1;
    } else if (val > verses) {
        inputElem.value = verses;
    }

    clearMushafLineHidden(prefix);
    calculateLines(prefix, true);
}

function clearMushafLineHidden(prefix) {
    prefix = prefix || '';
    ['pageStart', 'pageEnd', 'lineStart', 'lineEnd'].forEach(k => {
        const alt = k.replace(/[A-Z]/g, m => '_' + m.toLowerCase());
        const el = document.getElementById(prefix + k) || document.getElementById(prefix + alt);
        if (el) el.value = '';
    });
    if (!prefix) {
        const sum = document.getElementById('mushafPickSummary');
        if (sum) sum.style.display = 'none';
    }
}

function validateAyahInput(input) {
    const max = parseInt(input.max, 10) || 1;
    const min = parseInt(input.min, 10) || 1;
    let val = parseInt(input.value, 10);
    if (isNaN(val)) return;
    if (val > max) {
        input.value = max;
    } else if (val < min) {
        input.value = min;
    }
}

function updateTahfidzRumusAPreview(prefix) {
    prefix = prefix || '';
    const studentEl = document.getElementById(prefix === 'edit_' ? 'edit_student_id' : 'studentSelect');
    const monthEl = document.getElementById(prefix === 'edit_' ? 'edit_month_num' : 'monthSelect');
    const linesEl = document.getElementById(prefix === 'edit_' ? 'edit_lines_count' : 'linesCount');
    const scoreEl = document.getElementById(prefix === 'edit_' ? 'edit_tahfidz_score' : 'tahfidzScore');
    const hintEl = document.getElementById(prefix === 'edit_' ? 'edit_tahfidzFormulaHint' : 'tahfidzFormulaHint');
    const statusEl = document.getElementById(prefix + 'targetStatus');

    const sid = studentEl ? parseInt(studentEl.value, 10) : 0;
    const mNum = monthEl ? parseInt(monthEl.value, 10) : 0;
    const inputLines = linesEl ? (parseFloat(linesEl.value) || 0) : 0;

    if (!sid || !STUDENT_TARGETS[sid]) {
        if (scoreEl) scoreEl.value = 0;
        if (hintEl) hintEl.innerHTML = 'Pilih santri untuk melihat target bulanan &amp; konversi otomatis Rumus A.';
        return;
    }

    const t = STUDENT_TARGETS[sid];
    const monthlyTarget = parseFloat(t.monthly_lines) || 30;
    let existingLines = (t.existing_lines_by_month && t.existing_lines_by_month[mNum]) ? parseFloat(t.existing_lines_by_month[mNum]) : 0;
    if (prefix === 'edit_') {
        existingLines = Math.max(0, existingLines - editingOriginalLines);
    }
    const totalMonthLines = existingLines + inputLines;
    const rawScore = monthlyTarget > 0 ? Math.min(100, (totalMonthLines / monthlyTarget) * 100) : 0;
    const finalScore = Math.round(rawScore * 10) / 10;

    if (scoreEl) scoreEl.value = finalScore;
    if (hintEl) {
        hintEl.innerHTML = 'Target ' + (t.grade_code || '') + ': <strong>' + monthlyTarget + ' baris/bln</strong> (' + t.annual_lines + ' ÷ ' + t.effective_months + ' bln)<br>' +
            'Akumulasi bulan ini: <strong>' + totalMonthLines + '</strong> baris &rarr; <strong>(' + totalMonthLines + ' ÷ ' + monthlyTarget + ') × 100 = ' + finalScore + '</strong>';
    }
    if (statusEl) {
        if (totalMonthLines >= monthlyTarget) {
            statusEl.innerHTML = '<strong style="color:#10b981;">&#10003; Target bulanan tercapai (' + totalMonthLines + '/' + monthlyTarget + ' baris)</strong>';
        } else {
            statusEl.innerHTML = 'Target bulanan: ' + totalMonthLines + '/' + monthlyTarget + ' baris';
        }
    }
}

function calculateLines(prefix, syncInput) {
    prefix = prefix || '';
    if (typeof syncInput === 'undefined') syncInput = true;
    const s1Elem = document.getElementById(prefix + 'surahStart') || document.getElementById(prefix + 'surah_start');
    const s2Elem = document.getElementById(prefix + 'surahEnd') || document.getElementById(prefix + 'surah_end');
    const badge = document.getElementById(prefix + 'lineCalcBadge');
    const linesEl = document.getElementById(prefix === 'edit_' ? 'edit_lines_count' : 'linesCount');

    if (!s1Elem || !s2Elem || !badge) return;
    const s1 = s1Elem.value;
    const s2 = s2Elem.value;

    fetch('<?= $baseUrl ?>/api/mushaf-calc?surah_start=' + s1 + '&surah_end=' + s2)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                badge.innerText = data.lines + ' Baris (' + data.pages + ' Hal)';
                if (syncInput && linesEl) {
                    linesEl.value = data.lines;
                }
                updateTahfidzRumusAPreview(prefix);
            }
        })
        .catch(err => console.error(err));
}

function openEditSetoranModal(log) {
    editingOriginalLines = parseFloat(log.lines_count) || 0;
    document.getElementById('edit_id').value = log.id;
    document.getElementById('edit_student_id').value = log.student_id;
    document.getElementById('edit_month_num').value = log.month_num;
    document.getElementById('edit_student_type').value = log.student_type || 'MHML';
    document.getElementById('edit_tutor_notes').value = log.tutor_notes || '';

    const editLinesEl = document.getElementById('edit_lines_count');
    if (editLinesEl) editLinesEl.value = log.lines_count || 15;

    const ePs = document.getElementById('edit_page_start');
    const ePe = document.getElementById('edit_page_end');
    const eLs = document.getElementById('edit_line_start');
    const eLe = document.getElementById('edit_line_end');
    if (ePs) ePs.value = log.page_start || '';
    if (ePe) ePe.value = log.page_end || '';
    if (eLs) eLs.value = log.line_start || '';
    if (eLe) eLe.value = log.line_end || '';

    const tLevel = document.getElementById('edit_tahsin_level');
    const tScore = document.getElementById('edit_tahsin_score');
    const tfScore = document.getElementById('edit_tahfidz_score');
    if (tLevel) tLevel.value = log.tahsin_level || "Al-Qur'an Tartil";
    if (tScore) tScore.value = log.tahsin_score !== null && log.tahsin_score !== undefined ? log.tahsin_score : '';
    if (tfScore) tfScore.value = log.tahfidz_score !== null && log.tahfidz_score !== undefined ? log.tahfidz_score : 0;

    const sStart = document.getElementById('edit_surah_start');
    const sEnd = document.getElementById('edit_surah_end');
    if (sStart) sStart.value = log.surah_start;
    if (sEnd) sEnd.value = log.surah_end;

    const aStart = document.getElementById('edit_ayah_start');
    const aEnd = document.getElementById('edit_ayah_end');
    if (aStart) aStart.value = log.ayah_start;
    if (aEnd) aEnd.value = log.ayah_end;

    validateAyahInput(aStart);
    validateAyahInput(aEnd);

    calculateLines('edit_', false);
    updateTahfidzRumusAPreview('edit_');
    document.getElementById('editSetoranModal').classList.add('active');
}

function closeEditSetoranModal() {
    document.getElementById('editSetoranModal').classList.remove('active');
}

document.addEventListener('DOMContentLoaded', function() {
    handleSurahChange('start', '');
    handleSurahChange('end', '');
    calculateLines('', true);
    updateTahfidzRumusAPreview('');
});

// =======================================================
// MUSHAF MADINAH INTERAKTIF (FULL LOKAL 604 HAL x 15 BARIS)
// =======================================================
const MUSHAF_BASE = '<?= $baseUrl ?>/public/assets/mushaf';
const MUSHAF_VER = '2';
const ARABIC_JUZ_NAMES = {
    1: 'الجُزْءُ الأَوَّلُ', 2: 'الجُزْءُ الثَّانِي', 3: 'الجُزْءُ الثَّالِثُ', 4: 'الجُزْءُ الرَّابِعُ', 5: 'الجُزْءُ الخَامِسُ',
    6: 'الجُزْءُ السَّادِسُ', 7: 'الجُزْءُ السَّابِعُ', 8: 'الجُزْءُ الثَّامِنُ', 9: 'الجُزْءُ التَّاسِعُ', 10: 'الجُزْءُ العَاشِرُ',
    11: 'الجُزْءُ الحَادِي عَشَرَ', 12: 'الجُزْءُ الثَّانِي عَشَرَ', 13: 'الجُزْءُ الثَّالِثَ عَشَرَ', 14: 'الجُزْءُ الرَّابِعَ عَشَرَ', 15: 'الجُزْءُ الخَامِسَ عَشَرَ',
    16: 'الجُزْءُ السَّادِسَ عَشَرَ', 17: 'الجُزْءُ السَّابِعَ عَشَرَ', 18: 'الجُزْءُ الثَّامِنَ عَشَرَ', 19: 'الجُزْءُ التَّاسِعَ عَشَرَ', 20: 'الجُزْءُ العِشْرُونَ',
    21: 'الجُزْءُ الحَادِي وَالعِشْرُونَ', 22: 'الجُزْءُ الثَّانِي وَالعِشْرُونَ', 23: 'الجُزْءُ الثَّالِثُ وَالعِشْرُونَ', 24: 'الجُزْءُ الرَّابِعُ وَالعِشْرُونَ', 25: 'الجُزْءُ الخَامِسُ وَالعِشْرُونَ',
    26: 'الجُزْءُ السَّادِسُ وَالعِشْرُونَ', 27: 'الجُزْءُ السَّابِعُ وَالعِشْرُونَ', 28: 'الجُزْءُ الثَّامِنُ وَالعِشْرُونَ', 29: 'الجُزْءُ التَّاسِعُ وَالعِشْرُونَ', 30: 'الجُزْءُ الثَّلَاثُونَ'
};
let MUSHAF_INDEX = null;
const MUSHAF_JUZ_CACHE = {};
let mushafTargetPrefix = '';
let mushafCurrentPage = 582;
let mushafSpreadMode = (window.innerWidth >= 1024 ? 2 : 1);
let mushafSelStart = null; // { p, ln, s, a }
let mushafSelEnd = null;   // { p, ln, s, a }
let mushafStudentProgress = { student_id: 0, last_page: 582, last_line: null, segments: [] };
let mushafComputedResult = null;

function getEffectiveSpread() {
    return (window.innerWidth >= 1024 && mushafSpreadMode === 2) ? 2 : 1;
}

function setMushafSpreadMode(mode) {
    mushafSpreadMode = (mode === 2) ? 2 : 1;
    const modalBox = document.getElementById('mushafModalBox');
    const b1 = document.getElementById('btnMushafMode1');
    const b2 = document.getElementById('btnMushafMode2');
    if (modalBox) {
        modalBox.classList.toggle('is-spread-mode', mushafSpreadMode === 2);
    }
    if (b1 && b2) {
        b1.style.background = mushafSpreadMode === 1 ? '#1b4332' : '#ffffff';
        b1.style.color = mushafSpreadMode === 1 ? '#ffffff' : '#475569';
        b1.style.fontWeight = mushafSpreadMode === 1 ? '700' : '500';
        b2.style.background = mushafSpreadMode === 2 ? '#1b4332' : '#ffffff';
        b2.style.color = mushafSpreadMode === 2 ? '#ffffff' : '#475569';
        b2.style.fontWeight = mushafSpreadMode === 2 ? '700' : '500';
    }
    if (document.getElementById('mushafModal')?.classList.contains('active')) {
        goToMushafPage(mushafCurrentPage);
    }
}

async function ensureMushafIndex() {
    if (MUSHAF_INDEX) return MUSHAF_INDEX;
    const res = await fetch(MUSHAF_BASE + '/index.json?v=' + MUSHAF_VER);
    if (!res.ok) throw new Error('Gagal memuat index.json Mushaf');
    MUSHAF_INDEX = await res.json();
    return MUSHAF_INDEX;
}

async function loadMushafJuz(juzNum) {
    const j = Math.max(1, Math.min(30, parseInt(juzNum, 10) || 30));
    if (MUSHAF_JUZ_CACHE[j]) return MUSHAF_JUZ_CACHE[j];
    const pad = String(j).padStart(2, '0');
    const url = MUSHAF_BASE + '/juz_' + pad + '.json?v=' + MUSHAF_VER;
    let res = await fetch(url);
    if (!res.ok) throw new Error('Gagal memuat data Juz ' + j);
    let data = await res.json();

    // Guard defensif: jika browser sempat menyimpan JSON format lama (tanpa segs), paksa muat ulang
    const firstKey = data && data.pages ? Object.keys(data.pages)[0] : null;
    const firstPage = firstKey ? data.pages[firstKey] : null;
    if (firstPage && firstPage.lines && firstPage.lines[0] && !firstPage.lines[0].segs) {
        res = await fetch(url + '&r=' + Date.now(), { cache: 'reload' });
        if (res.ok) data = await res.json();
    }

    MUSHAF_JUZ_CACHE[j] = data;
    return data;
}

async function getMushafPageData(pageNum) {
    const idx = await ensureMushafIndex();
    const p = Math.max(1, Math.min(604, parseInt(pageNum, 10) || 582));
    const juz = (idx.pageToJuz && idx.pageToJuz[String(p)]) ? idx.pageToJuz[String(p)] : 30;
    const juzData = await loadMushafJuz(juz);
    return juzData.pages[String(p)] || null;
}

async function openMushafModal(prefix) {
    mushafTargetPrefix = prefix || '';
    mushafSelStart = null;
    mushafSelEnd = null;
    mushafComputedResult = null;

    const studentEl = document.getElementById(mushafTargetPrefix === 'edit_' ? 'edit_student_id' : 'studentSelect');
    const studentId = studentEl ? (parseInt(studentEl.value, 10) || 0) : 0;
    const studentName = (studentEl && studentEl.selectedIndex >= 0 && studentId > 0)
        ? studentEl.options[studentEl.selectedIndex].text
        : 'Belum memilih santri (mode lihat mushaf)';

    const subEl = document.getElementById('mushafStudentSubtitle');
    if (subEl) subEl.textContent = 'Santri: ' + studentName;

    document.getElementById('mushafModal').classList.add('active');
    updateMushafFooterStatus();

    let initialPage = 582;
    const btnLast = document.getElementById('btnMushafLastProgress');
    mushafStudentProgress = { student_id: studentId, last_page: 582, last_line: null, segments: [] };

    if (studentId > 0) {
        try {
            const pRes = await fetch('<?= $baseUrl ?>/tahfidz/api/student-mushaf-progress?student_id=' + studentId);
            const pJson = await pRes.json();
            if (pJson && pJson.ok) {
                mushafStudentProgress = pJson;
                if (pJson.last_page >= 1 && pJson.last_page <= 604) {
                    initialPage = pJson.last_page;
                }
                if (btnLast) btnLast.style.display = pJson.segments.length > 0 ? 'inline-flex' : 'none';
            }
        } catch (e) {
            console.warn('Gagal memuat progres santri:', e);
        }
    } else if (btnLast) {
        btnLast.style.display = 'none';
    }

    // Jika sedang Edit dan punya rentang surah/ayat atau halaman, tampilkan langsung
    if (mushafTargetPrefix === 'edit_') {
        const eps = parseInt(document.getElementById('edit_page_start')?.value || '0', 10);
        const epe = parseInt(document.getElementById('edit_page_end')?.value || '0', 10);
        const els = parseInt(document.getElementById('edit_line_start')?.value || '1', 10) || 1;
        const ele = parseInt(document.getElementById('edit_line_end')?.value || '15', 10) || 15;
        const ess = parseInt(document.getElementById('edit_surah_start')?.value || '0', 10);
        const eas = parseInt(document.getElementById('edit_ayah_start')?.value || '0', 10);
        const ese = parseInt(document.getElementById('edit_surah_end')?.value || '0', 10);
        const eae = parseInt(document.getElementById('edit_ayah_end')?.value || '0', 10);
        if (eps >= 1 && eps <= 604) {
            initialPage = eps;
            if (ess >= 1 && eas >= 1 && ese >= 1 && eae >= 1 && epe >= 1) {
                mushafSelStart = { p: eps, ln: els, s: ess, a: eas };
                mushafSelEnd = { p: epe, ln: ele, s: ese, a: eae };
            }
        }
    }

    await goToMushafPage(initialPage);
    if (mushafSelStart && mushafSelEnd) {
        await recomputeMushafSelection();
    }
}

function closeMushafModal() {
    document.getElementById('mushafModal').classList.remove('active');
}

function jumpToStudentLastPage() {
    if (mushafStudentProgress && mushafStudentProgress.last_page) {
        goToMushafPage(mushafStudentProgress.last_page);
    }
}

async function jumpMushafJuz(juzNum) {
    const idx = await ensureMushafIndex();
    const p = (idx.juzStartPage && idx.juzStartPage[String(juzNum)]) ? idx.juzStartPage[String(juzNum)] : 1;
    await goToMushafPage(p);
}

async function jumpMushafSurah(surahNum) {
    const idx = await ensureMushafIndex();
    const s = (idx.surahs || []).find(x => Number(x.num) === Number(surahNum));
    if (s && s.start_page) {
        await goToMushafPage(s.start_page);
    }
}

function stepMushafPage(delta) {
    const step = delta * getEffectiveSpread();
    goToMushafPage(mushafCurrentPage + step);
}

function toArabicDigits(num) {
    const digits = ['\u0660', '\u0661', '\u0662', '\u0663', '\u0664', '\u0665', '\u0666', '\u0667', '\u0668', '\u0669'];
    return String(num).replace(/\d/g, d => digits[Number(d)]);
}

function ayahKey(s, a) {
    return (Number(s) * 1000) + Number(a);
}

function compareAyahPos(a, b) {
    const ka = ayahKey(a.s, a.a);
    const kb = ayahKey(b.s, b.a);
    if (ka !== kb) return ka - kb;
    if (a.p !== b.p) return a.p - b.p;
    return a.ln - b.ln;
}

function isAyahInRange(s, a, startPos, endPos) {
    const cur = ayahKey(s, a);
    return cur >= ayahKey(startPos.s, startPos.a) && cur <= ayahKey(endPos.s, endPos.a);
}

function isAyahInStudentHistory(s, a) {
    const segs = mushafStudentProgress.segments || [];
    const cur = ayahKey(s, a);
    for (let i = 0; i < segs.length; i++) {
        const seg = segs[i];
        if (cur >= ayahKey(seg.surah_start, seg.ayah_start) && cur <= ayahKey(seg.surah_end, seg.ayah_end)) {
            return seg;
        }
    }
    return null;
}

async function goToMushafPage(pageNum) {
    const p = Math.max(1, Math.min(604, parseInt(pageNum, 10) || 582));
    mushafCurrentPage = p;
    const pInp = document.getElementById('mushafPageInput');
    if (pInp) pInp.value = p;

    const container = document.getElementById('mushafSpreadContainer');
    if (container) {
        container.innerHTML = '<div style="grid-column:1/-1; text-align:center; padding:48px; color:#64748b;"><i class="fa-solid fa-spinner fa-spin"></i> Memuat halaman ' + p + '...</div>';
    }

    try {
        const idx = await ensureMushafIndex();
        const spread = getEffectiveSpread();

        if (spread === 2) {
            const oddPage = (p % 2 === 1) ? p : Math.max(1, p - 1);
            const evenPage = (oddPage + 1 <= 604) ? (oddPage + 1) : null;
            const pageRight = await getMushafPageData(oddPage);
            const pageLeft = evenPage ? await getMushafPageData(evenPage) : null;
            if (!pageRight) throw new Error('Halaman ' + oddPage + ' tidak ditemukan');

            const refPage = (p === evenPage && pageLeft) ? pageLeft : pageRight;
            syncMushafToolbarMeta(refPage);
            if (container) {
                container.classList.remove('single-page');
                container.innerHTML = buildMushafSheetHtml(pageRight, idx) + (pageLeft ? buildMushafSheetHtml(pageLeft, idx) : '');
            }
        } else {
            const pageObj = await getMushafPageData(p);
            if (!pageObj) throw new Error('Halaman ' + p + ' tidak ditemukan');
            syncMushafToolbarMeta(pageObj);
            if (container) {
                container.classList.add('single-page');
                container.innerHTML = buildMushafSheetHtml(pageObj, idx);
            }
        }
        requestAnimationFrame(() => fitMushafLines());
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(() => fitMushafLines());
        }
    } catch (err) {
        if (container) {
            container.innerHTML = '<div style="grid-column:1/-1; text-align:center; padding:32px; color:#dc2626;">' + err.message + '</div>';
        }
    }
}

function fitMushafLines() {
    const els = document.querySelectorAll('#mushafSpreadContainer .mushaf-line-text');
    els.forEach(el => {
        el.style.fontSize = '';
        const avail = el.clientWidth;
        if (!avail || avail <= 0) return;
        const curPx = parseFloat(window.getComputedStyle(el).fontSize) || 20;
        if (el.scrollWidth > avail) {
            const ratio = (avail - 4) / el.scrollWidth;
            const newPx = Math.max(10.5, curPx * ratio);
            el.style.fontSize = newPx.toFixed(2) + 'px';
            if (el.scrollWidth > avail) {
                const ratio2 = (avail - 2) / el.scrollWidth;
                el.style.fontSize = Math.max(9.5, newPx * ratio2).toFixed(2) + 'px';
            }
        }
    });
}

window.addEventListener('resize', () => {
    if (document.getElementById('mushafModal')?.classList.contains('active')) {
        fitMushafLines();
    }
});

function syncMushafToolbarMeta(pageObj) {
    if (!pageObj) return;
    const juzSel = document.getElementById('mushafJuzSelect');
    if (juzSel) juzSel.value = pageObj.j;
    if (pageObj.lines && pageObj.lines.length > 0 && pageObj.lines[0].segs && pageObj.lines[0].segs.length > 0) {
        const firstSurah = pageObj.lines[0].segs[0].s;
        const surahSel = document.getElementById('mushafSurahSelect');
        if (surahSel) surahSel.value = firstSurah;
    }
}

function buildMushafSheetHtml(pageObj, idx) {
    let normStart = null;
    let normEnd = null;
    if (mushafSelStart && mushafSelEnd) {
        if (compareAyahPos(mushafSelStart, mushafSelEnd) <= 0) {
            normStart = mushafSelStart;
            normEnd = mushafSelEnd;
        } else {
            normStart = mushafSelEnd;
            normEnd = mushafSelStart;
        }
    }

    const surahNumsOnPage = [];
    (pageObj.lines || []).forEach(l => {
        (l.segs || []).forEach(seg => {
            if (!surahNumsOnPage.includes(seg.s)) surahNumsOnPage.push(seg.s);
        });
    });
    const surahNamesAr = surahNumsOnPage.map(sNum => {
        const sMeta = (idx.surahs || []).find(x => Number(x.num) === Number(sNum));
        return sMeta ? ('سُورَةُ ' + sMeta.name_ar) : ('سورة ' + sNum);
    }).join(' &nbsp;&bull;&nbsp; ');
    const juzAr = ARABIC_JUZ_NAMES[pageObj.j] || ('الجزء ' + toArabicDigits(pageObj.j));

    let linesHtml = '';
    (pageObj.lines || []).forEach(line => {
        if (line.ns && line.ns.length > 0) {
            line.ns.forEach(sNum => {
                const sMeta = (idx.surahs || []).find(x => Number(x.num) === Number(sNum));
                const sTitle = sMeta ? (`سُورَةُ ${sMeta.name_ar} <span style="font-family:sans-serif; font-size:0.72rem; font-weight:600; color:#475569;">(${sMeta.name_id})</span>`) : ('Surah ' + sNum);
                linesHtml += `<div class="mushaf-surah-banner"><span class="mushaf-surah-pill">${sTitle}</span></div>`;
                if (Number(sNum) !== 1 && Number(sNum) !== 9) {
                    linesHtml += `<div class="mushaf-basmalah">&#1576;&#1616;&#1587;&#1618;&#1605;&#1616; &#1575;&#1604;&#1604;&#1617;&#1614;&#1607;&#1616; &#1575;&#1604;&#1585;&#1617;&#1614;&#1581;&#1618;&#1605;&#1614;&#1648;&#1606;&#1616; &#1575;&#1604;&#1585;&#1617;&#1614;&#1581;&#1616;&#1610;&#1605;&#1616;</div>`;
                }
            });
        }

        const segsHtml = (line.segs || []).map(seg => {
            const hist = isAyahInStudentHistory(seg.s, seg.a);
            let segCls = 'mushaf-seg';
            if (hist) segCls += ' is-history';

            if (normStart && normEnd) {
                if (isAyahInRange(seg.s, seg.a, normStart, normEnd)) {
                    segCls += ' is-selected';
                }
            } else if (mushafSelStart && mushafSelStart.s === seg.s && mushafSelStart.a === seg.a) {
                segCls += ' is-start-anchor';
            }

            const sMeta = (idx.surahs || []).find(x => Number(x.num) === Number(seg.s));
            const sLabel = sMeta ? sMeta.name_id : ('QS ' + seg.s);
            const titleTip = hist
                ? `Sudah disetor (Bulan ${hist.month_num}: QS ${hist.surah_start}:${hist.ayah_start} - ${hist.surah_end}:${hist.ayah_end})`
                : `${sLabel} Ayat ${seg.a} (Baris ${line.ln})`;
            const badgeHtml = seg.end
                ? `<span class="mushaf-ayah-badge">${toArabicDigits(seg.a)}</span>`
                : '';

            return `<span class="${segCls}" onclick="onTapMushafAyah(${pageObj.p}, ${line.ln}, ${seg.s}, ${seg.a})" title="${titleTip}">${seg.t}${badgeHtml}</span>`;
        }).join(' ');

        linesHtml += `<div class="mushaf-line">
            <span class="mushaf-line-num">${line.ln}</span>
            <div class="mushaf-line-text">${segsHtml}</div>
        </div>`;
    });

    return `<div class="mushaf-sheet">
        <div class="mushaf-top-meta">
            <span style="font-weight:700;">${juzAr}</span>
            <span style="font-size:0.84rem; color:#475569;">${surahNamesAr}</span>
        </div>
        <div class="mushaf-ornate-frame">
            <div class="mushaf-inner-page">
                ${linesHtml}
            </div>
        </div>
        <div class="mushaf-bottom-page-num">${toArabicDigits(pageObj.p)} <span style="font-family:sans-serif; font-size:0.7rem; color:#94a3b8; font-weight:500;">(${pageObj.p})</span></div>
    </div>`;
}

async function onTapMushafAyah(p, ln, s, a) {
    if (!mushafSelStart || (mushafSelStart && mushafSelEnd)) {
        mushafSelStart = { p, ln, s, a };
        mushafSelEnd = null;
    } else {
        mushafSelEnd = { p, ln, s, a };
    }

    await goToMushafPage(mushafCurrentPage);
    await recomputeMushafSelection();
}

async function recomputeMushafSelection() {
    if (!mushafSelStart) {
        mushafComputedResult = null;
        updateMushafFooterStatus();
        return;
    }

    const rawEnd = mushafSelEnd || mushafSelStart;
    const start = compareAyahPos(mushafSelStart, rawEnd) <= 0 ? mushafSelStart : rawEnd;
    const end = compareAyahPos(mushafSelStart, rawEnd) <= 0 ? rawEnd : mushafSelStart;
    const startKey = ayahKey(start.s, start.a);
    const endKey = ayahKey(end.s, end.a);

    let totalLinesFloat = 0.0;
    let firstPage = 0;
    let firstLine = 0;
    let lastPage = 0;
    let lastLine = 0;

    for (let p = start.p; p <= end.p; p++) {
        const pageObj = await getMushafPageData(p);
        if (!pageObj || !pageObj.lines) continue;
        pageObj.lines.forEach(l => {
            const segs = l.segs || [];
            let totalChars = 0;
            let selChars = 0;
            segs.forEach(seg => {
                const len = Math.max(2, String(seg.t || '').replace(/\s+/g, '').length + (seg.end ? 2 : 0));
                totalChars += len;
                const k = ayahKey(seg.s, seg.a);
                if (k >= startKey && k <= endKey) {
                    selChars += len;
                }
            });
            if (selChars > 0 && totalChars > 0) {
                const ratio = selChars >= totalChars ? 1.0 : (selChars / totalChars);
                totalLinesFloat += ratio;
                if (!firstPage) {
                    firstPage = p;
                    firstLine = l.ln;
                }
                lastPage = p;
                lastLine = l.ln;
            }
        });
    }

    if (!firstPage || totalLinesFloat <= 0) {
        mushafComputedResult = null;
        updateMushafFooterStatus();
        return;
    }

    const linesRounded = Math.max(1, Math.round(totalLinesFloat));
    const linesDecimal = Math.round(totalLinesFloat * 10) / 10;

    mushafComputedResult = {
        page_start: firstPage,
        line_start: firstLine,
        page_end: lastPage,
        line_end: lastLine,
        lines_count: linesRounded,
        lines_decimal: linesDecimal,
        surah_start: start.s,
        ayah_start: start.a,
        surah_end: end.s,
        ayah_end: end.a,
        surah_span: Math.max(1, end.s - start.s + 1),
        is_single_anchor: !mushafSelEnd
    };
    updateMushafFooterStatus();
}

function updateMushafFooterStatus() {
    const statusEl = document.getElementById('mushafSelectionStatus');
    const applyBtn = document.getElementById('btnApplyMushafSelection');
    if (!statusEl || !applyBtn) return;

    if (!mushafComputedResult) {
        statusEl.innerHTML = 'Belum ada ayat dipilih. Ketuk <strong>ayat awal</strong> &rarr; ketuk <strong>ayat akhir</strong> (bisa tengah baris, lintas surat, &amp; lintas halaman).';
        applyBtn.disabled = true;
        return;
    }

    const r = mushafComputedResult;
    const s1Opt = document.querySelector(`#surahStart option[value="${r.surah_start}"]`);
    const s2Opt = document.querySelector(`#surahEnd option[value="${r.surah_end}"]`);
    const s1Name = s1Opt ? s1Opt.text.split('(')[0].trim() : ('QS ' + r.surah_start);
    const s2Name = s2Opt ? s2Opt.text.split('(')[0].trim() : ('QS ' + r.surah_end);

    const decNote = (r.lines_decimal !== r.lines_count)
        ? ` <span style="font-size:0.75rem; color:#64748b; font-weight:500;">(riil ${r.lines_decimal} baris)</span>`
        : '';
    const surahBadge = r.surah_span > 1
        ? ` <span class="badge badge-info" style="font-size:10.5px;">Lintas ${r.surah_span} Surah</span>`
        : '';
    const anchorNote = r.is_single_anchor
        ? '<span style="color:#d97706; font-weight:600;"> (Ketuk ayat akhir untuk rentang, atau langsung Terapkan)</span>'
        : '';

    statusEl.innerHTML = `<strong style="color:#0f766e;">${r.lines_count} Baris Terpilih</strong>${decNote}${surahBadge}${anchorNote}<br>` +
        `<span style="font-size:0.78rem; color:#475569;">${s1Name} Ayat ${r.ayah_start} &rarr; ${s2Name} Ayat ${r.ayah_end} (Hal ${r.page_start} Brs ${r.line_start} &ndash; Hal ${r.page_end} Brs ${r.line_end})</span>`;
    applyBtn.disabled = false;
}

async function resetMushafSelection() {
    mushafSelStart = null;
    mushafSelEnd = null;
    mushafComputedResult = null;
    await goToMushafPage(mushafCurrentPage);
    updateMushafFooterStatus();
}

function applyMushafSelection() {
    if (!mushafComputedResult) return;
    const r = mushafComputedResult;
    const pfx = mushafTargetPrefix || '';

    const sStartEl = document.getElementById(pfx === 'edit_' ? 'edit_surah_start' : 'surahStart');
    const aStartEl = document.getElementById(pfx === 'edit_' ? 'edit_ayah_start' : 'ayahStart');
    const sEndEl = document.getElementById(pfx === 'edit_' ? 'edit_surah_end' : 'surahEnd');
    const aEndEl = document.getElementById(pfx === 'edit_' ? 'edit_ayah_end' : 'ayahEnd');
    const linesEl = document.getElementById(pfx === 'edit_' ? 'edit_lines_count' : 'linesCount');
    const badgeEl = document.getElementById(pfx + 'lineCalcBadge');

    const pStartEl = document.getElementById(pfx === 'edit_' ? 'edit_page_start' : 'pageStart');
    const pEndEl = document.getElementById(pfx === 'edit_' ? 'edit_page_end' : 'pageEnd');
    const lStartEl = document.getElementById(pfx === 'edit_' ? 'edit_line_start' : 'lineStart');
    const lEndEl = document.getElementById(pfx === 'edit_' ? 'edit_line_end' : 'lineEnd');

    if (sStartEl) {
        sStartEl.value = r.surah_start;
        const v1 = parseInt(sStartEl.options[sStartEl.selectedIndex]?.getAttribute('data-verses') || '286', 10);
        if (aStartEl) { aStartEl.max = v1; aStartEl.value = r.ayah_start; }
        const h1 = document.getElementById(pfx + 'ayahStartHint');
        if (h1) h1.innerText = '(1 - ' + v1 + ')';
    }
    if (sEndEl) {
        sEndEl.value = r.surah_end;
        const v2 = parseInt(sEndEl.options[sEndEl.selectedIndex]?.getAttribute('data-verses') || '286', 10);
        if (aEndEl) { aEndEl.max = v2; aEndEl.value = r.ayah_end; }
        const h2 = document.getElementById(pfx + 'ayahEndHint');
        if (h2) h2.innerText = '(1 - ' + v2 + ')';
    }

    if (linesEl) linesEl.value = r.lines_count;
    if (badgeEl) {
        const halSpan = (r.page_end - r.page_start + 1);
        badgeEl.innerText = r.lines_count + ' Baris (Hal ' + r.page_start + (halSpan > 1 ? '-' + r.page_end : '') + ')';
    }

    if (pStartEl) pStartEl.value = r.page_start;
    if (pEndEl) pEndEl.value = r.page_end;
    if (lStartEl) lStartEl.value = r.line_start;
    if (lEndEl) lEndEl.value = r.line_end;

    if (!pfx) {
        const sumEl = document.getElementById('mushafPickSummary');
        if (sumEl) {
            sumEl.style.display = 'block';
            sumEl.innerHTML = `<i class="fa-solid fa-circle-check"></i> Terpilih dari Mushaf: Hal ${r.page_start} Brs ${r.line_start} &rarr; Hal ${r.page_end} Brs ${r.line_end} (${r.lines_count} baris riil)`;
        }
    }

    updateTahfidzRumusAPreview(pfx);
    closeMushafModal();
}
</script>
