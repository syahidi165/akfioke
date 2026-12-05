<?php
// views/deputi/rapor.php
use Core\SecurityHelper;
use Core\CSRF;
use Core\Auth;

$baseUrl = Auth::baseUrl();
?>

<div class="page-header" style="margin-bottom: 24px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px;">
        <div>
            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 6px;">
                <span class="badge badge-primary">Direktur Pendidikan</span>
                <span style="font-size: 0.8125rem; color: var(--text-muted, #64748b);">Evaluasi Kinerja Eksekutif Deputi SOP 2017 Rev A</span>
            </div>
            <h1 class="page-title" style="font-size: 1.5rem; font-weight: 700; color: var(--text-heading, #1e293b); margin: 0;">
                <i class="fa-solid fa-file-shield" style="color: #4f46e5; margin-right: 8px;"></i>
                Form &amp; Evaluasi Rapor AKFI Deputi Pendidikan
            </h1>
            <p style="margin: 4px 0 0 0; color: var(--text-muted, #64748b); font-size: 0.875rem;">
                Pegawai: <strong><?= SecurityHelper::escape($deputiUser['full_name'] ?? 'Deputi') ?></strong> &bull; Semester <?= SecurityHelper::escape($semester) ?>
            </p>
        </div>

        <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <a href="<?= $baseUrl ?>/deputi/rapor/pdf?deputi_id=<?= (int)$deputiUserId ?>&semester=<?= SecurityHelper::escape($semester) ?>" target="_blank" class="btn btn-outline" style="font-weight: 600; color: #dc2626; border-color: #fca5a5; background: #fff5f5;" title="Unduh File Rapor Resmi ke Format PDF">
                <i class="fa-solid fa-file-pdf"></i> Download PDF Rapor Resmi
            </a>
            <a href="<?= $baseUrl ?>/deputi/rapor/print?deputi_id=<?= (int)$deputiUserId ?>&semester=<?= SecurityHelper::escape($semester) ?>" target="_blank" class="btn btn-outline" style="font-weight: 600;">
                <i class="fa-solid fa-print"></i> Pratinjau &amp; Cetak
            </a>
            <?php if ($isDirektur): ?>
                <button type="button" class="btn btn-outline" onclick="applyAutoMetrics()" style="font-weight: 600; color: #0284c7; border-color: #bae6fd; background: #f0f9ff;">
                    <i class="fa-solid fa-wand-magic-sparkles"></i> Tarik Data Otomatis Sistem
                </button>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($isDirektur && !empty($deputiList) && count($deputiList) > 1): ?>
    <!-- Switcher Evaluator Direktur Pendidikan -->
    <div class="card" style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 12px; padding: 14px 18px; margin-bottom: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <div style="width: 36px; height: 36px; border-radius: 8px; background: #3b82f6; color: #ffffff; display: flex; align-items: center; justify-content: center; font-size: 16px;">
                    <i class="fa-solid fa-user-check"></i>
                </div>
                <div>
                    <strong style="color: #1e3a8a; font-size: 0.9375rem;">Penilaian Deputi Pendidikan oleh Direktur:</strong>
                    <div style="font-size: 0.8125rem; color: #3b82f6;">Pilih Deputi Pendidikan untuk melihat metrik dan mengisi penilaian kinerja.</div>
                </div>
            </div>
            <form method="GET" action="<?= $baseUrl ?>/deputi/rapor" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <select name="deputi_id" class="form-control" style="font-weight: 700; color: #1e3a8a; min-width: 280px;" onchange="this.form.submit()">
                    <?php foreach ($deputiList as $d): ?>
                        <option value="<?= $d['id'] ?>" <?= $d['id'] == $deputiUserId ? 'selected' : '' ?>>
                            <?= SecurityHelper::escape($d['full_name']) ?> (<?= SecurityHelper::escape($d['emp_nama'] ?? $d['full_name']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <select name="semester" class="form-control" style="font-weight: 700; width: 110px;" onchange="this.form.submit()">
                    <option value="Ganjil" <?= $semester === 'Ganjil' ? 'selected' : '' ?>>Ganjil</option>
                    <option value="Genap" <?= $semester === 'Genap' ? 'selected' : '' ?>>Genap</option>
                </select>
            </form>
        </div>
    </div>
<?php endif; ?>

<!-- Header Info Cards -->
<div class="card" style="background: #ffffff; border-radius: 12px; border: 1px solid #e2e8f0; padding: 20px; margin-bottom: 24px;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
        <div>
            <div style="font-size: 0.75rem; color: #64748b; font-weight: 600; text-transform: uppercase;">Nama Pegawai</div>
            <div style="font-size: 1rem; font-weight: 700; color: #1e293b;"><?= SecurityHelper::escape($deputiUser['full_name'] ?? '-') ?></div>
            <div style="font-size: 0.8125rem; color: #64748b;">NIPY: <?= SecurityHelper::escape($deputiUser['username'] ?? '-') ?></div>
        </div>
        <div>
            <div style="font-size: 0.75rem; color: #64748b; font-weight: 600; text-transform: uppercase;">Jabatan &amp; Lingkup</div>
            <div style="font-size: 1rem; font-weight: 700; color: #1e293b;">Deputi Divisi Pendidikan</div>
            <div style="font-size: 0.8125rem; color: #0284c7; font-weight: 600;">
                <?php if (empty($assignedUnits)): ?>
                    <span>Semua Unit</span>
                <?php else: ?>
                    <?= implode(', ', array_map(function($u) { return SecurityHelper::escape($u['code']); }, $assignedUnits)) ?>
                <?php endif; ?>
            </div>
        </div>
        <div>
            <div style="font-size: 0.75rem; color: #64748b; font-weight: 600; text-transform: uppercase;">Atasan Langsung / Evaluator</div>
            <div style="font-size: 1rem; font-weight: 700; color: #1e293b;"><?= SecurityHelper::escape($evaluation['evaluator_name'] ?? 'Direktur Pendidikan') ?></div>
            <div style="font-size: 0.8125rem; color: #64748b;">Direktur Pendidikan Yayasan</div>
        </div>
        <div>
            <div style="font-size: 0.75rem; color: #64748b; font-weight: 600; text-transform: uppercase;">Nilai Akhir &amp; Predikat</div>
            <div style="font-size: 1.25rem; font-weight: 800; color: #4338ca;">
                <span id="finalScoreDisplay"><?= number_format((float)($evaluation['final_score'] ?? 0), 2) ?></span>
                <span id="predicateDisplay" class="badge" style="font-size: 12px; margin-left: 6px;"><?= SecurityHelper::escape($evaluation['predicate'] ?? 'Belum Dinilai') ?></span>
            </div>
        </div>
    </div>
</div>

<!-- AUTO-DATA COLLECTOR SISTEM (OPSI 1: PANEL GRID DI ATAS TABEL) -->
<?php
$autoCollectorGroups = [
    'budaya_rapat' => [
        'title' => '1. Budaya & Tata Kelola Rapat',
        'icon'  => 'fa-calendar-check',
        'color' => '#0284c7',
        'codes' => ['1.2', '2.1', '2.2', '2.3', '2.4', '2.5']
    ],
    'sdm_ks' => [
        'title' => '2. SDM & Administrasi Kepala Sekolah',
        'icon'  => 'fa-users-gear',
        'color' => '#7c3aed',
        'codes' => ['3.1', '3.2', '3.3', '3.4']
    ],
    'rapbs_laporan' => [
        'title' => '3. Keuangan RAPBS & Laporan Unit',
        'icon'  => 'fa-file-invoice-dollar',
        'color' => '#0d9488',
        'codes' => ['4.1', '4.2', '4.3', '5.1']
    ],
    'mutu_supervisi' => [
        'title' => '4. Mutu Akademik, Supervisi & Survei',
        'icon'  => 'fa-award',
        'color' => '#16a34a',
        'codes' => ['5.2', '6.1', '6.3']
    ],
];
$totalAutoCount = count($autoScores ?? []);
$filledAutoCount = 0;
foreach ($autoScores ?? [] as $am) {
    if (!empty($am['has_data'])) $filledAutoCount++;
}
?>
<div class="card" style="background: #ffffff; border-radius: 12px; border: 1px solid #bbf7d0; overflow: hidden; margin-bottom: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
    <div class="card-header" style="background: #f0fdf4; border-bottom: 1px solid #bbf7d0; padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <h3 class="card-title" style="color: #166534; margin: 0; font-size: 1rem; font-weight: 700;">
                <i class="fa-solid fa-robot" style="color: #16a34a; margin-right: 6px;"></i>
                Auto-Data Collector Sistem (Unit Binaan Deputi)
            </h3>
            <span class="badge" style="background: #dcfce7; color: #166534; border: 1px solid #86efac; font-size: 11.5px; font-weight: 700;">
                <?= $filledAutoCount ?> / <?= $totalAutoCount ?> Metrik Terisi Data Riil
            </span>
        </div>
        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
            <?php if ($isDirektur): ?>
                <button type="button" class="btn btn-sm" onclick="applyAutoMetrics()" style="background: #0284c7; color: #ffffff; border: none; font-weight: 600; padding: 6px 12px;">
                    <i class="fa-solid fa-wand-magic-sparkles"></i> Terapkan Data Otomatis ke Form
                </button>
            <?php endif; ?>
            <button type="button" id="btnToggleAutoCollector" class="btn btn-outline btn-sm" onclick="toggleAutoCollectorCard()" style="background: #ffffff; border-color: #bbf7d0; color: #166534; font-weight: 600;">
                <i class="fa-solid fa-chevron-up"></i> Sembunyikan
            </button>
        </div>
    </div>

    <div id="autoCollectorBody" class="card-body" style="padding: 18px 20px;">
        <div style="font-size: 12px; color: #64748b; margin-bottom: 14px; line-height: 1.45;">
            Metrik riil yang ditarik otomatis dari aktivitas unit binaan &amp; kalender kerja Deputi. Indikator yang belum memiliki data riil pada sistem otomatis bernilai <strong>0</strong>.
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 16px;">
            <?php foreach ($autoCollectorGroups as $grp): ?>
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px;">
                    <div style="font-size: 0.85rem; font-weight: 700; color: #0f172a; margin-bottom: 12px; padding-bottom: 8px; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; gap: 7px;">
                        <i class="fa-solid <?= $grp['icon'] ?>" style="color: <?= $grp['color'] ?>;"></i>
                        <?= SecurityHelper::escape($grp['title']) ?>
                    </div>

                    <div style="display: flex; flex-direction: column; gap: 12px;">
                        <?php foreach ($grp['codes'] as $mCode):
                            $m = $autoScores[$mCode] ?? null;
                            if (!$m) continue;
                            $hasData = !empty($m['has_data']);
                            $achVal = (float)($m['ach_pct'] ?? 0);
                            $scaleVal = (int)($m['scale'] ?? 0);
                        ?>
                            <div style="background: #ffffff; border: 1px solid <?= $hasData ? '#cbd5e1' : '#e2e8f0' ?>; border-radius: 8px; padding: 10px 12px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; font-size: 12px; font-weight: 600;">
                                    <span style="color: #1e293b;">
                                        <code style="font-size: 11px; color: <?= $grp['color'] ?>; background: #f1f5f9; padding: 1px 5px; border-radius: 4px; margin-right: 4px;"><?= SecurityHelper::escape($mCode) ?></code>
                                        <?= SecurityHelper::escape($m['label'] ?? $mCode) ?>
                                    </span>
                                    <?php if ($hasData): ?>
                                        <span style="display: inline-flex; align-items: center; gap: 6px; flex-shrink: 0;">
                                            <strong style="color: <?= $grp['color'] ?>;"><?= number_format($achVal, 1) ?>%</strong>
                                            <span class="badge" style="background: #eef2ff; color: #3730a3; font-size: 10.5px; padding: 2px 6px;">Skala <?= $scaleVal ?>/5</span>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-secondary" style="font-size: 10px; flex-shrink: 0;">Belum Ada Data (0%)</span>
                                    <?php endif; ?>
                                </div>
                                <div style="height: 6px; background: #e2e8f0; border-radius: 9999px; overflow: hidden; margin: 6px 0;">
                                    <div style="height: 100%; width: <?= $hasData ? min(100, max(0, $achVal)) : 0 ?>%; background: <?= $hasData ? $grp['color'] : '#94a3b8' ?>; border-radius: 9999px; transition: width 0.3s ease;"></div>
                                </div>
                                <div style="font-size: 11px; color: <?= $hasData ? '#334155' : '#94a3b8' ?>; line-height: 1.35;">
                                    <?= SecurityHelper::escape($m['info'] ?? '-') ?>
                                </div>
                                <div style="font-size: 10.5px; color: #64748b; margin-top: 3px;">
                                    <i class="fa-solid fa-database" style="font-size: 9.5px; margin-right: 3px; color: #94a3b8;"></i>
                                    Sumber: <?= SecurityHelper::escape($m['source'] ?? 'Sistem') ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<form action="<?= $baseUrl ?>/deputi/rapor/save-evaluation" method="POST" id="formRaporDeputi">
    <?= CSRF::inputField() ?>
    <input type="hidden" name="deputi_user_id" value="<?= $deputiUserId ?>">
    <input type="hidden" name="semester" value="<?= $semester ?>">

    <!-- Table Rapor 23 Indikator -->
    <div class="card" style="background: var(--bg-card, #ffffff); border-radius: 12px; border: 1px solid var(--border-color, #e2e8f0); box-shadow: 0 1px 3px rgba(0,0,0,0.05); overflow: hidden; margin-bottom: 24px;">
        <div style="padding: 14px 20px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center;">
            <div style="font-weight: 700; color: #1e293b; font-size: 0.9375rem;">
                FORM PENILAIAN KINERJA DEPUTI DIVISI PENDIDIKAN (SOP 2017 REV A)
            </div>
            <div style="font-size: 0.8125rem; color: #64748b;">
                Skala Nilai: 0 (Belum Dinilai) &bull; 1 (Sangat Kurang) s.d 5 (Sangat Baik / &ge;90%)
            </div>
        </div>

        <div class="table-responsive">
            <table class="table" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: #f1f5f9; text-align: left; font-size: 0.75rem; text-transform: uppercase; color: #475569; border-bottom: 2px solid #cbd5e1;">
                        <th style="padding: 10px 14px; width: 50px;">No</th>
                        <th style="padding: 10px 14px;">Indikator Kinerja Utama (KPI SOP)</th>
                        <th style="padding: 10px 14px; width: 180px;">Target / Standar</th>
                        <th style="padding: 10px 14px; width: 90px; text-align: right;">Bobot (%)</th>
                        <th style="padding: 10px 14px; width: 100px; text-align: center;">Skala (1-5)</th>
                        <th style="padding: 10px 14px; width: 100px; text-align: right;">Capaian (%)</th>
                        <th style="padding: 10px 14px; width: 120px; text-align: right;">Skor Tertimbang</th>
                        <th style="padding: 10px 14px;">Catatan Bukti / Eviden</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $curArea = 0;
                    $rowNo = 1;

                    foreach ($indicators as $ind):
                        $iId = $ind['id'];
                        $code = $ind['indicator_code'];

                        // Nilai tersimpan atau default
                        $savedDetail = $evalDetails[$iId] ?? null;
                        $weight = isset($weightMap[$iId]) ? (float)$weightMap[$iId] : (float)$ind['default_weight'];
                        $weightPct = $weight * 100.0;
                        
                        $scale = $savedDetail ? (int)$savedDetail['scale_1_to_5'] : 0;
                        $achPct = ($scale / 5.0) * 100.0;
                        $weighted = $weight * ($achPct / 100.0);
                        $notes = $savedDetail ? $savedDetail['notes'] : '';

                        // Info auto metric jika ada
                        $auto = $autoScores[$code] ?? null;
                    ?>
                        <?php if ($ind['area_no'] !== $curArea): ?>
                            <?php $curArea = $ind['area_no']; ?>
                            <tr style="background: #e2e8f0; font-weight: 800; border-top: 2px solid #cbd5e1;">
                                <td style="padding: 8px 14px; text-align: center; color: #1e293b;"><?= $curArea ?></td>
                                <td style="padding: 8px 14px; color: #1e293b;" colspan="7">
                                    <?= SecurityHelper::escape($ind['area_name']) ?>
                                </td>
                            </tr>
                        <?php endif; ?>

                        <tr style="border-bottom: 1px solid #f1f5f9; font-size: 0.8125rem;">
                            <td style="padding: 10px 14px; text-align: center; color: #64748b;"><?= $rowNo++ ?></td>
                            <td style="padding: 10px 14px;">
                                <div style="font-weight: 600; color: #1e293b;">
                                    <?= SecurityHelper::escape($ind['indicator_name']) ?>
                                </div>
                                <?php if ($auto): ?>
                                    <?php if (!empty($auto['has_data'])): ?>
                                        <div style="font-size: 11px; color: #0284c7; margin-top: 2px;">
                                            <i class="fa-solid fa-circle-nodes"></i> Data Sistem: <?= SecurityHelper::escape($auto['info']) ?>
                                        </div>
                                        <div style="font-size: 10px; color: #64748b;">
                                            Sumber: <?= SecurityHelper::escape($auto['source'] ?? 'Sistem') ?>
                                        </div>
                                    <?php else: ?>
                                        <div style="font-size: 11px; color: #94a3b8; margin-top: 2px;">
                                            <i class="fa-regular fa-circle"></i> Belum ada data sistem (0) &bull; Sumber: <?= SecurityHelper::escape($auto['source'] ?? 'Sistem') ?>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 10px 14px; font-size: 0.75rem; color: #64748b;">
                                <?= SecurityHelper::escape($ind['target_standard']) ?>
                            </td>
                            <td style="padding: 10px 14px; text-align: right; font-weight: 700;">
                                <input type="hidden" name="weight[<?= $iId ?>]" value="<?= $weight ?>" id="weight_<?= $iId ?>">
                                <?= number_format($weightPct, 1) ?>%
                            </td>
                            <td style="padding: 10px 14px; text-align: center;">
                                <select name="scale[<?= $iId ?>]" id="scale_<?= $iId ?>" 
                                        class="form-control scale-select" 
                                        style="font-size: 0.8125rem; font-weight: 700; width: 88px; text-align: center; margin: 0 auto;" 
                                        data-id="<?= $iId ?>" 
                                        data-code="<?= $code ?>"
                                        onchange="recalcRow(<?= $iId ?>)"
                                        <?= !$isDirektur ? 'disabled' : '' ?>>
                                    <option value="0" <?= $scale === 0 ? 'selected' : '' ?>>0 (Belum)</option>
                                    <option value="5" <?= $scale === 5 ? 'selected' : '' ?>>5 (SB)</option>
                                    <option value="4" <?= $scale === 4 ? 'selected' : '' ?>>4 (B)</option>
                                    <option value="3" <?= $scale === 3 ? 'selected' : '' ?>>3 (C)</option>
                                    <option value="2" <?= $scale === 2 ? 'selected' : '' ?>>2 (K)</option>
                                    <option value="1" <?= $scale === 1 ? 'selected' : '' ?>>1 (SK)</option>
                                </select>
                            </td>
                            <td style="padding: 10px 14px; text-align: right; font-weight: 600;">
                                <span id="ach_display_<?= $iId ?>"><?= number_format($achPct, 0) ?></span>%
                            </td>
                            <td style="padding: 10px 14px; text-align: right; font-weight: 700; color: #4338ca;">
                                <span id="weighted_display_<?= $iId ?>" class="weighted-val"><?= number_format($weighted * 100, 2) ?></span>%
                            </td>
                            <td style="padding: 8px 14px;">
                                <input type="text" name="notes[<?= $iId ?>]" value="<?= SecurityHelper::escape($notes) ?>" 
                                       class="form-control" style="font-size: 0.75rem;" placeholder="Catatan bukti / eviden..."
                                       <?= !$isDirektur ? 'disabled' : '' ?>>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <!-- Total Row -->
                    <tr style="background: #0f172a; color: #ffffff; font-weight: 800; font-size: 0.9375rem;">
                        <td colspan="3" style="padding: 12px 14px; text-align: right;">TOTAL BOBOT &amp; SKOR AKHIR TERTIMBANG</td>
                        <td style="padding: 12px 14px; text-align: right; color: #4ade80;">100.0%</td>
                        <td colspan="2"></td>
                        <td style="padding: 12px 14px; text-align: right; color: #38bdf8; font-size: 1.125rem;">
                            <span id="grandScoreDisplay"><?= number_format((float)($evaluation['final_score'] ?? 0), 2) ?></span>
                        </td>
                        <td style="padding: 12px 14px; color: #f8fafc;">
                            Skor Maks: 100.00
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Recommendations & Evaluation Notes -->
    <div class="card" style="background: #ffffff; border-radius: 12px; border: 1px solid #e2e8f0; padding: 20px; margin-bottom: 24px;">
        <h3 style="margin: 0 0 12px 0; font-size: 1rem; font-weight: 700; color: #1e293b;">
            <i class="fa-solid fa-comment-dots" style="color: #4f46e5;"></i> Rekomendasi / Catatan Evaluator (Direktur Pendidikan)
        </h3>
        <textarea name="evaluator_notes" class="form-control" rows="3" placeholder="Tuliskan catatan pembinaan, apresiasi capaian, dan arahan peningkatan kinerja untuk Deputi..." <?= !$isDirektur ? 'disabled' : '' ?>><?= SecurityHelper::escape($evaluation['evaluator_notes'] ?? '') ?></textarea>
    </div>

    <?php if ($isDirektur): ?>
        <div style="display: flex; justify-content: flex-end; gap: 12px; margin-bottom: 40px;">
            <button type="submit" name="status" value="Draft" class="btn btn-outline" style="font-weight: 600;">
                <i class="fa-solid fa-floppy-disk"></i> Simpan Draf
            </button>
            <button type="submit" name="status" value="Final" class="btn btn-primary" style="font-weight: 700; padding: 10px 28px;">
                <i class="fa-solid fa-check"></i> Simpan &amp; Kunci Nilai Rapor
            </button>
        </div>
    <?php endif; ?>
</form>

<script>
// JSON Auto metrics from backend
var autoMetrics = <?= json_encode($autoScores, JSON_UNESCAPED_UNICODE) ?>;

function toggleAutoCollectorCard() {
    var body = document.getElementById('autoCollectorBody');
    var btn = document.getElementById('btnToggleAutoCollector');
    if (!body || !btn) return;
    var isHidden = body.style.display === 'none';
    body.style.display = isHidden ? '' : 'none';
    btn.innerHTML = isHidden
        ? '<i class="fa-solid fa-chevron-up"></i> Sembunyikan'
        : '<i class="fa-solid fa-chevron-down"></i> Tampilkan';
}

function recalcRow(id) {
    var scaleInp = document.getElementById('scale_' + id);
    var weightInp = document.getElementById('weight_' + id);
    var scale = parseInt(scaleInp.value, 10);
    if (isNaN(scale) || scale < 0) scale = 0;
    var weight = parseFloat(weightInp.value) || 0.04;

    var achPct = (scale / 5.0) * 100.0;
    var weightedScore = weight * (achPct / 100.0) * 100.0;

    document.getElementById('ach_display_' + id).innerText = achPct.toFixed(0);
    document.getElementById('weighted_display_' + id).innerText = weightedScore.toFixed(2);

    recalcGrandTotal();
}

function recalcGrandTotal() {
    var grandTotal = 0;
    document.querySelectorAll('.weighted-val').forEach(function(el) {
        grandTotal += parseFloat(el.innerText) || 0;
    });

    document.getElementById('grandScoreDisplay').innerText = grandTotal.toFixed(2);
    document.getElementById('finalScoreDisplay').innerText = grandTotal.toFixed(2);

    var pred = 'Belum Dinilai';
    if (grandTotal <= 0.0) {
        pred = 'Belum Dinilai';
    } else if (grandTotal >= 90.0) {
        pred = 'Sangat Baik (A)';
    } else if (grandTotal >= 80.0) {
        pred = 'Baik (B)';
    } else if (grandTotal >= 70.0) {
        pred = 'Cukup (C)';
    } else {
        pred = 'Kurang (D)';
    }
    document.getElementById('predicateDisplay').innerText = pred;
}

function applyAutoMetrics() {
    if (!confirm('Terapkan nilai otomatis hasil kalkulasi sistem untuk indikator yang memiliki data riil? (Indikator tanpa data akan diset 0)')) return;
    var appliedCount = 0;
    document.querySelectorAll('.scale-select').forEach(function(sel) {
        var code = sel.getAttribute('data-code');
        if (autoMetrics[code]) {
            if (autoMetrics[code].has_data && autoMetrics[code].scale > 0) {
                sel.value = autoMetrics[code].scale;
                appliedCount++;
            } else {
                sel.value = 0;
            }
            recalcRow(sel.getAttribute('data-id'));
        }
    });
    recalcGrandTotal();
    alert('Selesai! ' + appliedCount + ' indikator dengan data riil sistem berhasil diterapkan ke tabel.');
}

document.addEventListener('DOMContentLoaded', function() {
    recalcGrandTotal();
});
</script>

