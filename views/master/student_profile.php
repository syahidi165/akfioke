<?php
// views/master/student_profile.php
use Core\SecurityHelper;

$s = $student;
$radarLabels = $radarLabels ?? [];
$radarScores = $radarScores ?? [];
$radarKkms = $radarKkms ?? [];
$radarHasScore = $radarHasScore ?? [];
$radarCount = count($radarLabels);
$subjectStats = $subjectStats ?? [];
$subjectCount = count($subjectStats);
$monthsOrder = [7 => 'Jul', 8 => 'Ags', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des', 1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun'];

$initials = '';
foreach (preg_split('/\s+/', trim((string)$s['nama'])) as $part) {
    if ($part !== '') {
        $initials .= strtoupper(mb_substr($part, 0, 1));
        if (mb_strlen($initials) >= 2) break;
    }
}
?>

<style>
    @media print {
        .no-print { display: none !important; }
        .app-sidebar, .app-header { display: none !important; }
        .app-main { margin-left: 0 !important; padding: 0 !important; }
    }
</style>

<div class="page-header no-print" style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
    <div>
        <h1 class="page-title" style="margin: 0; font-size: 22px; font-weight: 800; color: #0f172a;">
            <i class="fa-solid fa-id-card-clip" style="color: #0f766e; margin-right: 8px;"></i> Profil Akademik &amp; Biodata Siswa
        </h1>
        <div class="page-subtitle" style="color: #64748b; font-size: 13px; margin-top: 4px;">
            Grafik performa mata pelajaran dinamis, histori nilai, kehadiran, tahfidz, dan biodata lengkap Dapodik.
        </div>
    </div>
    <div style="display: flex; gap: 8px;">
        <a href="<?= $baseUrl ?>/students" class="btn btn-outline">
            <i class="fa-solid fa-arrow-left me-1"></i> Kembali ke Data Siswa
        </a>
        <button type="button" onclick="window.print()" class="btn btn-primary">
            <i class="fa-solid fa-print me-1"></i> Cetak Profil
        </button>
    </div>
</div>

<!-- HERO PROFILE CARD -->
<div class="card" style="border: 1px solid #99f6e4; background: linear-gradient(135deg, #f0fdfa 0%, #ffffff 65%); border-radius: 14px; margin-bottom: 20px;">
    <div class="card-body" style="padding: 20px 24px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 18px;">
        <div style="display: flex; align-items: center; gap: 16px;">
            <div style="width: 64px; height: 64px; border-radius: 16px; background: #0f766e; color: #ffffff; display: flex; align-items: center; justify-content: center; font-size: 22px; font-weight: 800; flex-shrink: 0;">
                <?= SecurityHelper::escape($initials ?: 'S') ?>
            </div>
            <div>
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <h2 style="margin: 0; font-size: 20px; font-weight: 800; color: #0f172a;"><?= SecurityHelper::escape($s['nama']) ?></h2>
                    <span class="badge <?= ($s['status'] === 'Aktif') ? 'badge-success' : 'badge-secondary' ?>"><?= SecurityHelper::escape($s['status']) ?></span>
                </div>
                <div style="font-size: 13px; color: #475569; margin-top: 4px;">
                    NIS/NIPD: <strong><?= SecurityHelper::escape($s['nis']) ?></strong>
                    <?php if (!empty($s['nisn'])): ?> &bull; NISN: <strong><?= SecurityHelper::escape($s['nisn']) ?></strong><?php endif; ?>
                    &bull; Unit: <strong><?= SecurityHelper::escape($s['unit_name']) ?></strong>
                    &bull; Rombel: <strong><?= SecurityHelper::escape($s['current_class_name'] ?: 'Tanpa Rombel') ?></strong>
                </div>
            </div>
        </div>

        <form method="GET" action="<?= $baseUrl ?>/students/profile/<?= (int)$s['id'] ?>" class="no-print" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
            <select name="academic_year_id" class="form-control" onchange="this.form.submit()" style="min-width: 170px; font-weight: 600;">
                <?php foreach ($academicYears as $ay): ?>
                    <option value="<?= (int)$ay['id'] ?>" <?= ((int)$ay['id'] === (int)$selectedTaId) ? 'selected' : '' ?>>
                        TA <?= SecurityHelper::escape($ay['name'] ?? $ay['year_name'] ?? ('#' . $ay['id'])) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="semester" class="form-control" onchange="this.form.submit()" style="min-width: 165px; font-weight: 600;">
                <option value="all" <?= ($selectedSemester === 'all') ? 'selected' : '' ?>>Semua Semester</option>
                <option value="1" <?= ($selectedSemester === '1') ? 'selected' : '' ?>>Semester 1 (Jul–Des)</option>
                <option value="2" <?= ($selectedSemester === '2') ? 'selected' : '' ?>>Semester 2 (Jan–Jun)</option>
            </select>
        </form>
    </div>
</div>

<!-- 4 KPI CARDS -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 22px;">
    <div class="card" style="border: 1px solid #e2e8f0; border-radius: 12px;">
        <div class="card-body" style="padding: 16px;">
            <div style="font-size: 12px; color: #64748b; font-weight: 600;">Rata-Rata Nilai Akademik</div>
            <div style="font-size: 26px; font-weight: 800; color: #0f766e; margin-top: 4px;"><?= number_format((float)$overallAvg, 1) ?></div>
            <div style="font-size: 11px; color: #64748b;"><?= $subjectCount ?> mata pelajaran dinilai</div>
        </div>
    </div>
    <div class="card" style="border: 1px solid #e2e8f0; border-radius: 12px;">
        <div class="card-body" style="padding: 16px;">
            <div style="font-size: 12px; color: #64748b; font-weight: 600;">Ketuntasan KKM</div>
            <div style="font-size: 26px; font-weight: 800; color: #059669; margin-top: 4px;"><?= (int)$kkmPassRate ?>%</div>
            <div style="font-size: 11px; color: #64748b;">Mapel mencapai / melebihi KKM</div>
        </div>
    </div>
    <div class="card" style="border: 1px solid #e2e8f0; border-radius: 12px;">
        <div class="card-body" style="padding: 16px;">
            <div style="font-size: 12px; color: #64748b; font-weight: 600;">Kehadiran (Absensi)</div>
            <div style="font-size: 26px; font-weight: 800; color: #1d4ed8; margin-top: 4px;"><?= number_format((float)($attSummary['avg_pct'] ?? 0), 1) ?>%</div>
            <div style="font-size: 11px; color: #64748b;">H: <?= (int)($attSummary['hadir'] ?? 0) ?> | S: <?= (int)($attSummary['sakit'] ?? 0) ?> | I: <?= (int)($attSummary['izin'] ?? 0) ?> | A: <?= (int)($attSummary['alpha'] ?? 0) ?></div>
        </div>
    </div>
    <div class="card" style="border: 1px solid #e2e8f0; border-radius: 12px;">
        <div class="card-body" style="padding: 16px;">
            <div style="font-size: 12px; color: #64748b; font-weight: 600;">Capaian Tahfidz</div>
            <div style="font-size: 26px; font-weight: 800; color: #7c3aed; margin-top: 4px;"><?= (int)($tahfidzSummary['total_lines'] ?? 0) ?> <span style="font-size: 13px; font-weight: 600;">baris</span></div>
            <div style="font-size: 11px; color: #64748b;"><?= (int)($tahfidzSummary['total_setoran'] ?? 0) ?> setoran | Rata nilai: <?= number_format((float)($tahfidzSummary['avg_tahfidz'] ?? 0), 1) ?></div>
        </div>
    </div>
</div>

<!-- GRAFIK PERFORMA RADAR DINAMIS (SEGI-N SESUAI JUMLAH MAPEL) & HISTORI NILAI -->
<div style="display: grid; grid-template-columns: minmax(340px, 1.05fr) minmax(420px, 1.35fr); gap: 20px; margin-bottom: 24px;">
    <div class="card" style="border: 1px solid #e2e8f0; border-radius: 12px;">
        <div class="card-header" style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 14px 18px; display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 15px; font-weight: 800; color: #0f172a;">
                <i class="fa-solid fa-spider text-primary me-2"></i> Grafik Performa Mata Pelajaran
            </h3>
            <span class="badge" style="background: #ccfbf1; color: #0f766e; font-size: 11px;">
                <?= $radarCount >= 3 ? "Radar Polygon Segi-{$radarCount}" : ($radarCount > 0 ? 'Grafik Batang' : 'Belum Ada Nilai') ?>
            </span>
        </div>
        <div class="card-body" style="padding: 18px; display: flex; align-items: center; justify-content: center; min-height: 360px;">
            <?php if ($radarCount === 0): ?>
                <div style="text-align: center; color: #64748b; padding: 24px;">
                    <i class="fa-solid fa-chart-simple" style="font-size: 36px; color: #cbd5e1; margin-bottom: 10px;"></i>
                    <div style="font-weight: 700; color: #334155;">Belum Ada Data Nilai Mapel</div>
                    <div style="font-size: 12.5px; margin-top: 4px;">Grafik performa radar akan otomatis terbentuk sesuai jumlah mata pelajaran ketika guru menginput nilai bulanan siswa ini.</div>
                </div>
            <?php else: ?>
                <div style="width: 100%; max-width: 520px; height: 370px; position: relative;">
                    <canvas id="studentRadarChart"></canvas>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card" style="border: 1px solid #e2e8f0; border-radius: 12px;">
        <div class="card-header" style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 14px 18px;">
            <h3 style="margin: 0; font-size: 15px; font-weight: 800; color: #0f172a;">
                <i class="fa-solid fa-table-list text-primary me-2"></i> Histori Nilai Per Mata Pelajaran
            </h3>
        </div>
        <div class="card-body" style="padding: 0;">
            <div class="table-responsive" style="max-height: 410px; overflow-y: auto;">
                <table class="table" style="width: 100%; margin: 0; font-size: 12px;">
                    <thead>
                        <tr style="background: #0f766e; color: #ffffff;">
                            <th style="padding: 10px 12px;">Mata Pelajaran</th>
                            <th style="padding: 10px 8px; text-align: center;">KKM</th>
                            <th style="padding: 10px 8px; text-align: center;">Rata-Rata</th>
                            <th style="padding: 10px 8px; text-align: center;">Predikat</th>
                            <th style="padding: 10px 10px;">Rincian Nilai Bulanan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($subjectStats)): ?>
                            <tr>
                                <td colspan="5" style="text-align: center; padding: 28px; color: #64748b;">Belum ada histori nilai untuk tahun ajaran / semester yang dipilih.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($subjectStats as $ss): ?>
                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                    <td style="padding: 10px 12px;">
                                        <div style="font-weight: 700; color: #0f172a;"><?= SecurityHelper::escape($ss['subject_name']) ?></div>
                                        <div style="font-size: 10.5px; color: #64748b;"><?= SecurityHelper::escape($ss['subject_type'] ?? '') ?></div>
                                    </td>
                                    <td style="padding: 10px 8px; text-align: center; color: #475569;"><?= number_format($ss['avg_kkm'], 0) ?></td>
                                    <td style="padding: 10px 8px; text-align: center; font-weight: 800; color: <?= $ss['passed_kkm'] ? '#0f766e' : '#dc2626' ?>;">
                                        <?= number_format($ss['avg_score'], 1) ?>
                                    </td>
                                    <td style="padding: 10px 8px; text-align: center;">
                                        <span class="badge <?= $ss['passed_kkm'] ? 'badge-success' : 'badge-danger' ?>" style="font-size: 11px;">
                                            <?= $ss['predikat'] ?>
                                        </span>
                                    </td>
                                    <td style="padding: 10px 10px;">
                                        <div style="display: flex; flex-wrap: wrap; gap: 4px;">
                                            <?php foreach ($monthsOrder as $mNum => $mLabel): ?>
                                                <?php if (isset($ss['monthly_scores'][$mNum])): ?>
                                                    <span style="background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 4px; padding: 2px 5px; font-size: 10.5px;">
                                                        <?= $mLabel ?>: <strong><?= number_format($ss['monthly_scores'][$mNum], 0) ?></strong>
                                                    </span>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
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

<!-- BIODATA LENGKAP 28 KOLOM DAPODIK -->
<div class="card" style="border: 1px solid #e2e8f0; border-radius: 12px; margin-bottom: 24px;">
    <div class="card-header" style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; padding: 14px 18px;">
        <h3 style="margin: 0; font-size: 15px; font-weight: 800; color: #0f172a;">
            <i class="fa-solid fa-address-card text-primary me-2"></i> Biodata Lengkap Siswa (Format Dapodik)
        </h3>
    </div>
    <div class="card-body" style="padding: 20px;">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(290px, 1fr)); gap: 20px; font-size: 13px;">
            <div>
                <h4 style="font-size: 13px; font-weight: 800; color: #0f766e; border-bottom: 1px solid #ccfbf1; padding-bottom: 6px; margin-bottom: 10px;">Identitas &amp; Alamat</h4>
                <table style="width: 100%; border-collapse: collapse;">
                    <tr><td style="padding: 4px 0; color: #64748b; width: 130px;">NIK Siswa</td><td>: <strong><?= SecurityHelper::escape($s['nik'] ?: '-') ?></strong></td></tr>
                    <tr><td style="padding: 4px 0; color: #64748b;">No. KK</td><td>: <strong><?= SecurityHelper::escape($s['no_kk'] ?: '-') ?></strong></td></tr>
                    <tr><td style="padding: 4px 0; color: #64748b;">Jenis Kelamin</td><td>: <?= ($s['gender'] === 'P') ? 'Perempuan (P)' : 'Laki-laki (L)' ?></td></tr>
                    <tr><td style="padding: 4px 0; color: #64748b;">Tempat, Tgl Lahir</td><td>: <?= SecurityHelper::escape($s['birthplace'] ?: '-') ?>, <?= !empty($s['birthdate']) ? SecurityHelper::formatTanggalIndo($s['birthdate']) : '-' ?></td></tr>
                    <tr><td style="padding: 4px 0; color: #64748b;">No. Akta Lahir</td><td>: <?= SecurityHelper::escape($s['birth_certificate_no'] ?: '-') ?></td></tr>
                    <tr><td style="padding: 4px 0; color: #64748b;">Alamat</td><td>: <?= SecurityHelper::escape($s['address'] ?: '-') ?></td></tr>
                    <tr><td style="padding: 4px 0; color: #64748b;">RT / RW / Dusun</td><td>: RT <?= SecurityHelper::escape($s['rt'] ?: '-') ?> / RW <?= SecurityHelper::escape($s['rw'] ?: '-') ?> / <?= SecurityHelper::escape($s['dusun'] ?: '-') ?></td></tr>
                    <tr><td style="padding: 4px 0; color: #64748b;">Kel / Kec / Pos</td><td>: <?= SecurityHelper::escape($s['kelurahan'] ?: '-') ?>, <?= SecurityHelper::escape($s['kecamatan'] ?: '-') ?> (<?= SecurityHelper::escape($s['kode_pos'] ?: '-') ?>)</td></tr>
                </table>
            </div>

            <div>
                <h4 style="font-size: 13px; font-weight: 800; color: #0f766e; border-bottom: 1px solid #ccfbf1; padding-bottom: 6px; margin-bottom: 10px;">Data Ayah &amp; Kontak</h4>
                <table style="width: 100%; border-collapse: collapse;">
                    <tr><td style="padding: 4px 0; color: #64748b; width: 130px;">Nama Ayah</td><td>: <strong><?= SecurityHelper::escape($s['father_name'] ?: '-') ?></strong></td></tr>
                    <tr><td style="padding: 4px 0; color: #64748b;">Tahun Lahir Ayah</td><td>: <?= SecurityHelper::escape($s['father_birth_year'] ?: '-') ?></td></tr>
                    <tr><td style="padding: 4px 0; color: #64748b;">Pendidikan Ayah</td><td>: <?= SecurityHelper::escape($s['father_education'] ?: '-') ?></td></tr>
                    <tr><td style="padding: 4px 0; color: #64748b;">NIK Ayah</td><td>: <?= SecurityHelper::escape($s['father_nik'] ?: '-') ?></td></tr>
                    <tr><td style="padding: 4px 0; color: #64748b;">HP / WhatsApp</td><td>: <?= SecurityHelper::escape($s['parent_phone'] ?: '-') ?></td></tr>
                    <tr><td style="padding: 4px 0; color: #64748b;">E-Mail Orang Tua</td><td>: <?= SecurityHelper::escape($s['parent_email'] ?: '-') ?></td></tr>
                </table>
            </div>

            <div>
                <h4 style="font-size: 13px; font-weight: 800; color: #0f766e; border-bottom: 1px solid #ccfbf1; padding-bottom: 6px; margin-bottom: 10px;">Data Ibu &amp; Saudara Satu KK</h4>
                <table style="width: 100%; border-collapse: collapse; margin-bottom: 12px;">
                    <tr><td style="padding: 4px 0; color: #64748b; width: 130px;">Nama Ibu</td><td>: <strong><?= SecurityHelper::escape($s['mother_name'] ?: '-') ?></strong></td></tr>
                    <tr><td style="padding: 4px 0; color: #64748b;">Tahun Lahir Ibu</td><td>: <?= SecurityHelper::escape($s['mother_birth_year'] ?: '-') ?></td></tr>
                    <tr><td style="padding: 4px 0; color: #64748b;">Pendidikan Ibu</td><td>: <?= SecurityHelper::escape($s['mother_education'] ?: '-') ?></td></tr>
                    <tr><td style="padding: 4px 0; color: #64748b;">NIK Ibu</td><td>: <?= SecurityHelper::escape($s['mother_nik'] ?: '-') ?></td></tr>
                </table>
                <?php if (!empty($siblings)): ?>
                    <div style="background: #f0fdfa; border: 1px solid #99f6e4; border-radius: 8px; padding: 10px 12px;">
                        <div style="font-size: 11.5px; font-weight: 700; color: #0f766e; margin-bottom: 6px;">Saudara Kandung Satu No. KK:</div>
                        <?php foreach ($siblings as $sib): ?>
                            <div style="margin-bottom: 4px;">
                                <a href="<?= $baseUrl ?>/students/profile/<?= (int)$sib['id'] ?>" style="font-weight: 700; color: #0f172a; text-decoration: underline;">
                                    <?= SecurityHelper::escape($sib['nama']) ?>
                                </a>
                                <span style="font-size: 11px; color: #64748b;">(<?= SecurityHelper::escape($sib['nis']) ?> — <?= SecurityHelper::escape($sib['unit_name']) ?>)</span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($radarCount > 0): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('studentRadarChart');
    if (!ctx || typeof Chart === 'undefined') return;

    const rawLabels = <?= json_encode($radarLabels, JSON_UNESCAPED_UNICODE) ?>;
    const scores = <?= json_encode($radarScores) ?>;
    const kkms = <?= json_encode($radarKkms) ?>;
    const hasScore = <?= json_encode($radarHasScore) ?>;
    const useRadar = rawLabels.length >= 3;

    const labels = rawLabels.map((name, idx) => {
        const shortName = name.length > 18 ? name.slice(0, 16) + '…' : name;
        const valText = (hasScore[idx] !== false) ? scores[idx] : '-';
        return useRadar ? `${shortName} (${valText})` : shortName;
    });

    new Chart(ctx, {
        type: useRadar ? 'radar' : 'bar',
        data: {
            labels: labels,
            datasets: [
                {
                    label: 'Nilai Rata-Rata Siswa',
                    data: scores,
                    backgroundColor: useRadar ? 'rgba(13, 148, 136, 0.30)' : 'rgba(15, 118, 110, 0.8)',
                    borderColor: '#0d9488',
                    borderWidth: 2.8,
                    pointBackgroundColor: scores.map((v, i) => (hasScore[i] === false ? '#94a3b8' : '#0f766e')),
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 1.5,
                    pointRadius: 4.5,
                    pointHoverRadius: 6.5
                },
                {
                    label: 'Batas KKM',
                    data: kkms,
                    backgroundColor: useRadar ? 'rgba(245, 158, 11, 0.06)' : 'rgba(245, 158, 11, 0.6)',
                    borderColor: '#f59e0b',
                    borderWidth: 2,
                    borderDash: [5, 4],
                    pointBackgroundColor: '#f59e0b',
                    pointRadius: 2.5
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: useRadar ? {
                r: {
                    min: 0,
                    max: 100,
                    ticks: { stepSize: 20, backdropColor: 'transparent', font: { size: 10 }, color: '#64748b' },
                    pointLabels: { font: { size: 11, weight: '700' }, color: '#0f172a' },
                    grid: { circular: false, color: 'rgba(148, 163, 184, 0.38)' },
                    angleLines: { color: 'rgba(148, 163, 184, 0.42)' }
                }
            } : {
                y: { min: 0, max: 100 }
            },
            plugins: {
                legend: { position: 'bottom', labels: { font: { size: 12, weight: '600' } } },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            const idx = context.dataIndex;
                            if (context.datasetIndex === 0 && hasScore[idx] === false) {
                                return ' Nilai Siswa: Belum dinilai (0)';
                            }
                            const val = useRadar ? context.parsed.r : context.parsed.y;
                            return ' ' + context.dataset.label + ': ' + (val ?? context.raw ?? 0);
                        }
                    }
                }
            }
        }
    });
});
</script>
<?php endif; ?>
