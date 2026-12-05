<?php
// app/Controllers/DeputiController.php
namespace App\Controllers;

use Core\Controller;
use Core\Auth;
use Core\Database;
use Core\AuditLog;
use Core\SecurityHelper;
use Core\Setting;
use Core\Uploader;
use Core\Notification;

class DeputiController extends Controller {

    /**
     * Dapatkan daftar ID unit binaan untuk seorang Deputi Pendidikan.
     * Jika belum di-assign spesifik, fallback ke semua unit.
     */
    public static function getDeputiUnitIds(int $userId): array {
        try {
        $rows = Database::fetchAll(
            "SELECT du.unit_id 
             FROM deputi_units du
             JOIN units u ON du.unit_id = u.id
             WHERE du.user_id = ?",
            [$userId]
        );
        if (!empty($rows)) {
            return array_column($rows, 'unit_id');
        }
        // Cek apakah tabel penugasan deputi_units sudah pernah dikonfigurasi
        $hasAnyConfigured = (int)(Database::fetch("SELECT COUNT(*) as c FROM deputi_units")['c'] ?? 0);
        if ($hasAnyConfigured === 0) {
    
            $allUnits = Database::fetchAll("SELECT id FROM units WHERE is_active = 1 ORDER BY id ASC");
            return array_column($allUnits, 'id');
        }
        return [];
        } catch (\Throwable $e) {
            try {
                $allUnits = Database::fetchAll("SELECT id FROM units ORDER BY id ASC");
                return array_column($allUnits, 'id');
            } catch (\Throwable $e2) {
                return [1];
            }
        }



    }

    /**
     * Dapatkan ID Deputi yang sedang login, atau ID Deputi target jika Direktur/Yayasan yang mengakses.
     */
    private function resolveDeputiUserId(): int {
        if (Auth::hasRole('deputi_pendidikan')) {
            return Auth::id();
        }
        $targetId = (int)($_GET['deputi_id'] ?? $_POST['deputi_id'] ?? 0);
        if ($targetId > 0) {
            return $targetId;
        }
        if (Auth::hasRole('kepala_sekolah')) {
            $ksUnitId = Auth::unitId();
            if ($ksUnitId) {
                $depAssigned = Database::fetch("SELECT user_id FROM deputi_units WHERE unit_id = ? LIMIT 1", [$ksUnitId]);
                if ($depAssigned && !empty($depAssigned['user_id'])) {
                    return (int)$depAssigned['user_id'];
                }
            }
        }
        // Ambil deputi pendidikan pertama yang ada di sistem
        $first = Database::fetch(
            "SELECT u.id FROM users u 
             JOIN user_roles ur ON u.id = ur.user_id 
             JOIN roles r ON ur.role_id = r.id 
             WHERE r.name = 'deputi_pendidikan' LIMIT 1"
        );
        return $first ? (int)$first['id'] : Auth::id();
    }

    // =========================================================================
    // 1. PENUGASAN UNIT BINAAN DEPUTI (ROLE: DIREKTUR PENDIDIKAN / OPERATOR YAYASAN)
    // =========================================================================
    public function units(): void {
        $this->requireRole(['operator_yayasan', 'direktur_pendidikan']);

        $deputiList = Database::fetchAll(
            "SELECT u.id, u.username, u.full_name, e.nama as emp_nama, e.contact_phone
             FROM users u
             JOIN user_roles ur ON u.id = ur.user_id
             JOIN roles r ON ur.role_id = r.id
             LEFT JOIN employees e ON e.user_id = u.id
             WHERE r.name = 'deputi_pendidikan' AND u.is_active = 1
             ORDER BY u.full_name ASC"
        );

        $allUnits = Database::fetchAll("SELECT * FROM units WHERE is_active = 1 ORDER BY id ASC");

        // Ambil mapping saat ini
        $mappingsRaw = Database::fetchAll("SELECT user_id, unit_id FROM deputi_units");
        $deputiUnitsMap = [];
        foreach ($mappingsRaw as $m) {
            $deputiUnitsMap[$m['user_id']][] = (int)$m['unit_id'];
        }

        $this->view('deputi/units', [
            'pageTitle'      => 'Penugasan Unit Binaan Deputi Pendidikan',
            'deputiList'     => $deputiList,
            'allUnits'       => $allUnits,
            'deputiUnitsMap' => $deputiUnitsMap
        ]);
    }

    public function saveUnits(): void {
        $this->requireRole(['operator_yayasan', 'direktur_pendidikan']);
        $userId = (int)($_POST['user_id'] ?? 0);
        $selectedUnits = $_POST['units'] ?? [];

        if ($userId <= 0) {
            $this->setFlash('danger', 'Deputi Pendidikan tidak valid.');
            $this->redirect(Auth::baseUrl() . '/deputi/units');
            return;
        }

        Database::execute("DELETE FROM deputi_units WHERE user_id = ?", [$userId]);
        if (!empty($selectedUnits) && is_array($selectedUnits)) {
            foreach ($selectedUnits as $uId) {
                Database::execute(
                    "INSERT IGNORE INTO deputi_units (user_id, unit_id) VALUES (?, ?)",
                    [$userId, (int)$uId]
                );
            }
        }

        AuditLog::log('ASSIGN_DEPUTI_UNITS', 'deputi_units', $userId, null, ['units' => $selectedUnits]);
        $this->setFlash('success', 'Penugasan unit binaan Deputi berhasil diperbarui.');
        $this->redirect(Auth::baseUrl() . '/deputi/units');
    }

    // =========================================================================
    // 2. PENGATURAN BOBOT RAPOR DINAMIS (WAJIB TOTAL 100%)
    // =========================================================================
    /**
     * Memastikan tabel master indikator rapor deputi sudah terisi (self-seeding)
     */
    /**
     * Memastikan kolom progress_pct dan source_action_id pada deputi_meeting_actions tersedia
     */
    public static function ensureMeetingActionColumns(): void {
        try {
            $chk = Database::fetch("SHOW COLUMNS FROM deputi_meeting_actions LIKE 'progress_pct'");
            if (!$chk) {
                Database::execute("ALTER TABLE deputi_meeting_actions ADD COLUMN progress_pct TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER due_date");
                Database::execute("UPDATE deputi_meeting_actions SET progress_pct = 100 WHERE status = 'Completed'");
            }
            $chk2 = Database::fetch("SHOW COLUMNS FROM deputi_meeting_actions LIKE 'source_action_id'");
            if (!$chk2) {
                Database::execute("ALTER TABLE deputi_meeting_actions ADD COLUMN source_action_id INT NULL DEFAULT NULL AFTER mom_id");
            }
        } catch (\Throwable $e) {}
    }

    public static function ensureRaporIndicatorsSeeded(): void {
        try {
            $chk = (int)(Database::fetch("SELECT COUNT(*) as c FROM deputi_rapor_indicators")['c'] ?? 0);
            if ($chk === 0) {
                $seedFile = dirname(__DIR__, 2) . '/database/seed_deputi_indicators.php';
                if (file_exists($seedFile)) {
                    $pdo = Database::connect();
                    require_once $seedFile;
                }
            }
        } catch (\Throwable $e) {
            try {
                $seedFile = dirname(__DIR__, 2) . '/database/seed_deputi_indicators.php';
                if (file_exists($seedFile)) {
                    $pdo = Database::connect();
                    require_once $seedFile;
                }
            } catch (\Throwable $e2) {}
        }
    }

    public function bobot(): void {
        $this->requireRole(['operator_yayasan', 'direktur_pendidikan']);
        self::ensureRaporIndicatorsSeeded();
        $taId = Auth::academicYearId();

        $indicators = Database::fetchAll("SELECT * FROM deputi_rapor_indicators ORDER BY area_no ASC, id ASC");
        
        // Ambil bobot tersimpan untuk TA aktif
        $savedWeights = Database::fetchAll("SELECT indicator_id, weight FROM deputi_rapor_weights WHERE academic_year_id = ?", [$taId]);
        $weightMap = [];
        foreach ($savedWeights as $sw) {
            $weightMap[$sw['indicator_id']] = (float)$sw['weight'];
        }

        $ta = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$taId]);

        $this->view('deputi/bobot', [
            'pageTitle'   => 'Pengaturan Bobot Rapor Deputi Pendidikan',
            'indicators'  => $indicators,
            'weightMap'   => $weightMap,
            'currentTa'   => $ta
        ]);
    }

    public function saveBobot(): void {
        $this->requireRole(['operator_yayasan', 'direktur_pendidikan']);
        $taId = Auth::academicYearId();
        $weights = $_POST['weights'] ?? [];

        if (empty($weights) || !is_array($weights)) {
            $this->setFlash('danger', 'Data bobot tidak valid.');
            $this->redirect(Auth::baseUrl() . '/deputi/bobot');
            return;
        }

        // Hitung total bobot
        $totalWeight = 0.0;
        foreach ($weights as $val) {
            $totalWeight += (float)$val;
        }

        // Toleransi floating point 0.0001 (antara 0.9999 s.d 1.0001)
        if (abs($totalWeight - 1.0) > 0.0005 && abs($totalWeight - 100.0) > 0.05) {
            $pctFormatted = number_format($totalWeight > 2 ? $totalWeight : ($totalWeight * 100), 2);
            $this->setFlash('danger', "Validasi Gagal: Total bobot harus tepat 100.00%. Total input saat ini adalah {$pctFormatted}%. Silakan sesuaikan kembali.");
            $this->redirect(Auth::baseUrl() . '/deputi/bobot');
            return;
        }

        foreach ($weights as $indId => $w) {
            $floatVal = (float)$w;
            if ($floatVal > 1.0) {
                $floatVal = $floatVal / 100.0; // Jika diinput dalam format persen (5 = 0.05)
            }
            Database::execute(
                "INSERT INTO deputi_rapor_weights (academic_year_id, indicator_id, weight, updated_by_user_id) 
                 VALUES (?, ?, ?, ?) 
                 ON DUPLICATE KEY UPDATE weight = VALUES(weight), updated_by_user_id = VALUES(updated_by_user_id)",
                [$taId, (int)$indId, $floatVal, Auth::id()]
            );
        }

        AuditLog::log('UPDATE_DEPUTI_WEIGHTS', 'deputi_rapor_weights', $taId);
        $this->setFlash('success', 'Pengaturan bobot rapor Deputi Pendidikan berhasil disimpan (Total 100%).');
        $this->redirect(Auth::baseUrl() . '/deputi/bobot');
    }

    // =========================================================================
    // 3. APLIKASI KALENDER TAHUNAN & MEETING MANAGER (MoM POP-UP, ACTIONS, UNDANGAN)
    // =========================================================================
    public function calendar(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan', 'kepala_sekolah']);
        $taId = Auth::academicYearId();
        $deputiUserId = $this->resolveDeputiUserId();
        self::ensureMeetingActionColumns();

        $deputiUser = Database::fetch("SELECT id, full_name, username FROM users WHERE id = ?", [$deputiUserId]);
        $deputiList = Database::fetchAll(
            "SELECT u.id, u.full_name FROM users u 
             JOIN user_roles ur ON u.id = ur.user_id 
             JOIN roles r ON ur.role_id = r.id 
             WHERE r.name = 'deputi_pendidikan' AND u.is_active = 1"
        );

        $deputiUnitIds = self::getDeputiUnitIds($deputiUserId);
        $inUnits = !empty($deputiUnitIds) ? implode(',', $deputiUnitIds) : '0';
        $units = Database::fetchAll("SELECT * FROM units WHERE id IN ({$inUnits}) ORDER BY id ASC");

        // Ambil semua event untuk deputi terkait (dan event lintas yayasan)
        $events = Database::fetchAll(
            "SELECT e.*, u.name as unit_name, m.id as mom_id, m.realization_pct, m.is_on_time_24h,
                    COUNT(a.id) as total_actions,
                    SUM(CASE WHEN a.status = 'Completed' THEN 1 ELSE 0 END) as completed_actions
             FROM deputi_calendar_events e
             LEFT JOIN units u ON e.unit_id = u.id
             LEFT JOIN deputi_meeting_moms m ON e.id = m.event_id
             LEFT JOIN deputi_meeting_actions a ON m.id = a.mom_id
             WHERE (e.deputi_user_id = ? OR e.deputi_user_id = 0)
             GROUP BY e.id
             ORDER BY e.start_date ASC, e.start_time ASC",
            [$deputiUserId]
        );

        $stakeholders = Database::fetchAll(
            "SELECT u.id, u.full_name, r.display_name 
             FROM users u 
             JOIN user_roles ur ON u.id = ur.user_id 
             JOIN roles r ON ur.role_id = r.id 
             WHERE r.name IN ('kepala_sekolah', 'waka_kurikulum', 'waka_kesiswaan', 'direktur_pendidikan') 
             GROUP BY u.id 
             ORDER BY u.full_name ASC"
        );

        $currentTa = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$taId]);
        $taName = $currentTa['name'] ?? (date('Y') . '/' . (date('Y') + 1));
        $nowY = (int)date('Y');
        $nowM = (int)date('n');
        $systemAcademicStartYear = ($nowM >= 7) ? $nowY : ($nowY - 1);
        $academicStartYear = $systemAcademicStartYear;

        $isKepsek = Auth::hasRole('kepala_sekolah');
        $this->view('deputi/calendar', [
            'pageTitle'          => 'Kalender Kerja Tahunan & Meeting Manager (MoM)',
            'deputiUser'         => $deputiUser,
            'deputiList'         => $deputiList,
            'deputiUserId'       => $deputiUserId,
            'units'              => $units,
            'events'             => $events,
            'stakeholders'       => $stakeholders,
            'currentTa'          => $currentTa,
            'academicStartYear'  => $academicStartYear,
            'taName'             => $taName,
            'isKepsek'           => $isKepsek
        ]);
    }

    /**
     * Cetak & Unduh Kalender Pendidikan & Agenda Kerja ke format PDF (Dompdf).
     */
    public function exportPdf(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan', 'kepala_sekolah']);
        $taId = Auth::academicYearId();
        $deputiUserId = $this->resolveDeputiUserId();

        $deputiUser = Database::fetch("SELECT u.*, e.nama, e.contact_phone FROM users u LEFT JOIN employees e ON e.user_id = u.id WHERE u.id = ?", [$deputiUserId]);
        $currentTa = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$taId]);
        $taName = $currentTa['name'] ?? (date('Y') . '/' . (date('Y') + 1));

        $nowY = (int)date('Y');
        $nowM = (int)date('n');
        $systemAcademicStartYear = ($nowM >= 7) ? $nowY : ($nowY - 1);
        $academicStartYear = $systemAcademicStartYear;

        // Ambil data unit binaan
        $deputiUnitIds = self::getDeputiUnitIds($deputiUserId);
        $inUnits = !empty($deputiUnitIds) ? implode(',', $deputiUnitIds) : '0';
        $units = Database::fetchAll("SELECT * FROM units WHERE id IN ({$inUnits}) ORDER BY id ASC");
        $unitNames = array_column($units, 'name');

        // Ambil semua agenda
        $events = Database::fetchAll(
            "SELECT e.*, u.name as unit_name, m.id as mom_id, m.realization_pct, m.is_on_time_24h,
                    COUNT(a.id) as total_actions,
                    SUM(CASE WHEN a.status = 'Completed' THEN 1 ELSE 0 END) as completed_actions
             FROM deputi_calendar_events e
             LEFT JOIN units u ON e.unit_id = u.id
             LEFT JOIN deputi_meeting_moms m ON e.id = m.event_id
             LEFT JOIN deputi_meeting_actions a ON m.id = a.mom_id
             WHERE (e.deputi_user_id = ? OR e.deputi_user_id = 0)
             GROUP BY e.id
             ORDER BY e.start_date ASC, e.start_time ASC",
            [$deputiUserId]
        );

        // Ambil data tanda tangan Direktur Pendidikan & Deputi
        $direktur = Database::fetch(
            "SELECT u.full_name, e.nama, e.signature_path, u.signature_path as user_sig
             FROM users u 
             JOIN user_roles ur ON u.id = ur.user_id 
             JOIN roles r ON ur.role_id = r.id 
             LEFT JOIN employees e ON e.user_id = u.id 
             WHERE r.name = 'direktur_pendidikan' LIMIT 1"
        );
        $deputiSig = $deputiUser['signature_path'] ?? ($deputiUser['user_sig'] ?? null);
        $direkturSig = $direktur['signature_path'] ?? ($direktur['user_sig'] ?? null);

        // Map events per date
        $dateMap = [];
        foreach ($events as $ev) {
            $dateMap[$ev['start_date']][] = $ev;
        }

        // 12 Bulan Akademik (Juli s.d Juni)
        $sem1 = [
            [7, 'Juli', $academicStartYear],
            [8, 'Agustus', $academicStartYear],
            [9, 'September', $academicStartYear],
            [10, 'Oktober', $academicStartYear],
            [11, 'November', $academicStartYear],
            [12, 'Desember', $academicStartYear],
        ];
        $sem2 = [
            [1, 'Januari', $academicStartYear + 1],
            [2, 'Februari', $academicStartYear + 1],
            [3, 'Maret', $academicStartYear + 1],
            [4, 'April', $academicStartYear + 1],
            [5, 'Mei', $academicStartYear + 1],
            [6, 'Juni', $academicStartYear + 1],
        ];

        // Helper render mini-table per bulan untuk PDF
        $renderPdfMonthTable = function($mNum, $mName, $year) use ($dateMap) {
            $firstDay = (int)date('w', strtotime(sprintf('%04d-%02d-01', $year, $mNum)));
            $daysInMonth = (int)date('t', strtotime(sprintf('%04d-%02d-01', $year, $mNum)));

            $html = '<div class="month-box">';
            $html .= '<div class="month-head">' . $mName . ' ' . $year . '</div>';
            $html .= '<table class="cal-table">';
            $html .= '<thead><tr><th class="sun">M</th><th>S</th><th>S</th><th>R</th><th>K</th><th>J</th><th>S</th></tr></thead><tbody>';

            $dateNum = 1;
            for ($row = 0; $row < 6; $row++) {
                $hasCells = false;
                $rowHtml = '<tr>';
                for ($col = 0; $col < 7; $col++) {
                    $isSun = ($col === 0);
                    $sunCls = $isSun ? ' sun' : '';

                    if ($row === 0 && $col < $firstDay) {
                        $rowHtml .= '<td' . $sunCls . '></td>';
                    } elseif ($dateNum > $daysInMonth) {
                        $rowHtml .= '<td' . $sunCls . '></td>';
                    } else {
                        $hasCells = true;
                        $dStr = sprintf('%04d-%02d-%02d', $year, $mNum, $dateNum);
                        $hasEv = !empty($dateMap[$dStr]);
                        $evCls = $hasEv ? ' has-ev' : '';
                        $rowHtml .= '<td class="' . trim($sunCls . $evCls) . '">' . $dateNum . '</td>';
                        $dateNum++;
                    }
                }
                $rowHtml .= '</tr>';
                if ($hasCells) {
                    $html .= $rowHtml;
                }
            }
            $html .= '</tbody></table></div>';
            return $html;
        };

        // Bangun HTML Lengkap Dokumen PDF
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8">';
        $html .= '<style>
            @page { margin: 12mm 15mm 12mm 15mm; }
            body { font-family: Helvetica, Arial, sans-serif; font-size: 9px; color: #1e293b; line-height: 1.3; }
            .kop { border-bottom: 2px solid #1e3a8a; padding-bottom: 6px; margin-bottom: 12px; }
            .kop-title { font-size: 14px; font-weight: bold; color: #1e3a8a; text-transform: uppercase; margin: 0; }
            .kop-sub { font-size: 10px; color: #475569; margin-top: 2px; }
            .sem-title { background: #1e3a8a; color: #ffffff; padding: 4px 8px; font-weight: bold; font-size: 10px; margin: 10px 0 6px 0; border-radius: 3px; }
            .months-row { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
            .month-cell { width: 16.66%; vertical-align: top; padding: 2px; }
            .month-box { border: 1px solid #cbd5e1; border-radius: 4px; padding: 4px; background: #ffffff; }
            .month-head { font-weight: bold; font-size: 9.5px; color: #1e3a8a; border-bottom: 1px solid #eab308; padding-bottom: 2px; margin-bottom: 3px; text-align: center; }
            .cal-table { width: 100%; border-collapse: collapse; text-align: center; font-size: 7.5px; }
            .cal-table th { padding: 1px; color: #334155; font-weight: bold; }
            .cal-table td { padding: 1.5px 1px; }
            .sun { color: #dc2626 !important; font-weight: bold; }
            .has-ev { background: #dbeafe; color: #1d4ed8 !important; font-weight: bold; border-radius: 2px; }
            .agenda-table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 8.5px; }
            .agenda-table th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 4px 6px; font-weight: bold; color: #1e293b; }
            .agenda-table td { border: 1px solid #e2e8f0; padding: 4px 6px; vertical-align: top; }
            .badge-cat { display: inline-block; padding: 1px 4px; border-radius: 2px; font-size: 7.5px; font-weight: bold; }
            .page-break { page-break-before: always; }
            .sig-table { width: 100%; margin-top: 20px; border-collapse: collapse; page-break-inside: avoid; }
            .sig-cell { width: 50%; text-align: center; vertical-align: top; font-size: 9px; overflow: visible; }
        </style></head><body>';

        // Header KOP
        $html .= '<div class="kop">';
        $html .= '<table style="width:100%;"><tr>';
        $html .= '<td style="vertical-align:middle;">';
        $html .= '<div class="kop-title">YAYASAN ISLAM AL-KAHFI KOTA BATAM</div>';
        $html .= '<div style="font-size:11px; font-weight:bold; color:#0f766e;">DIVISI PENDIDIKAN &bull; KALENDER PENDIDIKAN &amp; AGENDA KERJA TAHUNAN</div>';
        $html .= '<div class="kop-sub">Tahun Ajaran ' . htmlspecialchars($taName) . ' (Juli ' . $academicStartYear . ' &ndash; Juni ' . ($academicStartYear + 1) . ') &bull; Deputi: <strong>' . htmlspecialchars($deputiUser['full_name'] ?? 'Deputi') . '</strong> &bull; Wilayah Binaan: ' . htmlspecialchars(implode(', ', $unitNames) ?: 'Seluruh Unit') . '</div>';
        $html .= '</td>';
        $html .= '<td style="text-align:right; vertical-align:middle; width:140px; font-size:8px; color:#64748b;">';
        $html .= 'Dicetak: ' . date('d/m/Y H:i') . ' WIB<br>Status: Dokumen Resmi';
        $html .= '</td></tr></table></div>';

        // 1. SEMESTER 1 (GANJIL)
        $html .= '<div class="sem-title">SEMESTER 1 (GANJIL) &bull; TAHUN ' . $academicStartYear . ' (Juli s.d Desember)</div>';
        $html .= '<table class="months-row"><tr>';
        foreach ($sem1 as $sm) {
            $html .= '<td class="month-cell">' . $renderPdfMonthTable($sm[0], $sm[1], $sm[2]) . '</td>';
        }
        $html .= '</tr></table>';

        // 2. SEMESTER 2 (GENAP)
        $html .= '<div class="sem-title" style="background:#0f766e;">SEMESTER 2 (GENAP) &bull; TAHUN ' . ($academicStartYear + 1) . ' (Januari s.d Juni)</div>';
        $html .= '<table class="months-row"><tr>';
        foreach ($sem2 as $sm) {
            $html .= '<td class="month-cell">' . $renderPdfMonthTable($sm[0], $sm[1], $sm[2]) . '</td>';
        }
        $html .= '</tr></table>';

        // Keterangan Agenda di Halaman berikutnya atau lanjutan
        $html .= '<div style="margin-top:10px;">';
        $html .= '<div style="font-weight:bold; font-size:11px; color:#1e3a8a; border-bottom:1.5px solid #1e3a8a; padding-bottom:3px; margin-bottom:6px;">';
        $html .= 'RINCIAN LENGKAP AGENDA RAPAT &amp; KEGIATAN DIVISI PENDIDIKAN';
        $html .= '</div>';

        if (empty($events)) {
            $html .= '<div style="text-align:center; padding:15px; color:#94a3b8; font-style:italic;">Belum ada agenda rapat atau kegiatan yang dijadwalkan pada kalender akademik ini.</div>';
        } else {
            $html .= '<table class="agenda-table">';
            $html .= '<thead><tr>';
            $html .= '<th style="width:24px;">No</th>';
            $html .= '<th style="width:95px;">Tanggal &amp; Waktu</th>';
            $html .= '<th style="width:90px;">Kategori</th>';
            $html .= '<th style="width:90px;">Unit Terkait</th>';
            $html .= '<th>Judul Agenda &amp; Pokok Bahasan</th>';
            $html .= '<th style="width:110px;">Lokasi / Tautan</th>';
            $html .= '<th style="width:80px; text-align:center;">Notula (MoM)</th>';
            $html .= '</tr></thead><tbody>';

            $no = 1;
            foreach ($events as $ev) {
                $dFormatted = date('d/m/Y', strtotime($ev['start_date']));
                $tFormatted = !empty($ev['start_time']) ? date('H:i', strtotime($ev['start_time'])) . ' WIB' : 'Penuh';
                $momStatus = !empty($ev['mom_id']) ? ('Tuntas ' . round((float)$ev['realization_pct']) . '%') : 'Belum Diisi';
                $momColor = !empty($ev['mom_id']) ? '#15803d' : '#94a3b8';

                $html .= '<tr>';
                $html .= '<td style="text-align:center;">' . $no++ . '</td>';
                $html .= '<td><strong>' . $dFormatted . '</strong><br><span style="color:#64748b; font-size:7.5px;">' . $tFormatted . '</span></td>';
                $html .= '<td><span class="badge-cat" style="background:#e2e8f0; color:#1e293b;">' . htmlspecialchars($ev['category']) . '</span></td>';
                $html .= '<td>' . htmlspecialchars($ev['unit_name'] ?: 'Semua Unit') . '</td>';
                $html .= '<td><strong>' . htmlspecialchars($ev['title']) . '</strong>';
                if (!empty($ev['description'])) {
                    $html .= '<br><span style="color:#64748b; font-size:7.5px;">' . htmlspecialchars(mb_strimwidth($ev['description'], 0, 100, '...')) . '</span>';
                }
                $html .= '</td>';
                $html .= '<td>' . htmlspecialchars($ev['location'] ?: '-') . '</td>';
                $html .= '<td style="text-align:center; color:' . $momColor . '; font-weight:bold;">' . $momStatus . '</td>';
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
        }
        $html .= '</div>';

        // Tanda Tangan Pengesahan (Deputi & Direktur)
        $tglCetak = SecurityHelper::formatTanggalIndo(date('Y-m-d'));
        $html .= '<table class="sig-table"><tr>';
        $html .= '<td class="sig-cell">';
        $html .= 'Mengetahui,<br><strong>Deputi Direktur Pendidikan</strong><br>';
        $html .= \Core\ExportHelper::renderSignatureImg($deputiSig, 220, 102, 58);
        $html .= '<strong><u>' . htmlspecialchars($deputiUser['full_name'] ?? 'Deputi Pendidikan') . '</u></strong>';
        $html .= '</td>';

        $html .= '<td class="sig-cell">';
        $html .= 'Batam, ' . $tglCetak . '<br>Mengesahkan,<br><strong>Direktur Divisi Pendidikan</strong><br>';
        $html .= \Core\ExportHelper::renderSignatureImg($direkturSig, 220, 102, 58);
        $html .= '<strong><u>' . htmlspecialchars($direktur['full_name'] ?? ($direktur['nama'] ?? 'Direktur Pendidikan')) . '</u></strong>';
        $html .= '</td>';
        $html .= '</tr></table>';

        $html .= '</body></html>';

        \Core\ExportHelper::pdf($html, 'Kalender_Kerja_Deputi_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $taName), 'A4', 'landscape', true);
    }

    public function saveEvent(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        $taId = Auth::academicYearId();
        $id = (int)($_POST['id'] ?? 0);
        $deputiUserId = !empty($_POST['deputi_user_id']) ? (int)$_POST['deputi_user_id'] : Auth::id();
        $unitId = !empty($_POST['unit_id']) ? (int)$_POST['unit_id'] : null;
        $title = trim($_POST['title'] ?? '');
        $category = $_POST['category'] ?? 'Lainnya';
        $startDate = $_POST['start_date'] ?? date('Y-m-d');
        $endDate = !empty($_POST['end_date']) ? $_POST['end_date'] : null;
        $startTime = !empty($_POST['start_time']) ? $_POST['start_time'] : null;
        $endTime = !empty($_POST['end_time']) ? $_POST['end_time'] : null;
        $location = trim($_POST['location'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if (empty($title)) {
            $this->setFlash('danger', 'Judul agenda tidak boleh kosong.');
            $this->redirect(Auth::baseUrl() . '/deputi/calendar?deputi_id=' . $deputiUserId);
            return;
        }

        if ($id > 0) {
            Database::execute(
                "UPDATE deputi_calendar_events 
                 SET unit_id = ?, title = ?, category = ?, start_date = ?, end_date = ?, start_time = ?, end_time = ?, location = ?, description = ? 
                 WHERE id = ?",
                [$unitId, $title, $category, $startDate, $endDate, $startTime, $endTime, $location, $description, $id]
            );
            $this->setFlash('success', 'Agenda kegiatan berhasil diperbarui.');
        } else {
            Database::execute(
                "INSERT INTO deputi_calendar_events 
                 (academic_year_id, deputi_user_id, unit_id, title, category, start_date, end_date, start_time, end_time, location, description) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$taId, $deputiUserId, $unitId, $title, $category, $startDate, $endDate, $startTime, $endTime, $location, $description]
            );
            $this->setFlash('success', 'Agenda kegiatan baru berhasil ditambahkan.');
        }

        $this->redirect(Auth::baseUrl() . '/deputi/calendar?deputi_id=' . $deputiUserId);
    }

    public function deleteEvent(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        $id = (int)($_POST['id'] ?? 0);
        $deputiId = (int)($_POST['deputi_id'] ?? Auth::id());

        if ($id > 0) {
            $mom = Database::fetch("SELECT id FROM deputi_meeting_moms WHERE event_id = ?", [$id]);
            if ($mom) {
                Database::execute("DELETE FROM deputi_meeting_actions WHERE mom_id = ?", [$mom['id']]);
                Database::execute("DELETE FROM deputi_meeting_moms WHERE id = ?", [$mom['id']]);
            }
            Database::execute("DELETE FROM deputi_calendar_events WHERE id = ?", [$id]);
            $this->setFlash('success', 'Agenda berhasil dihapus.');
        }
        $this->redirect(Auth::baseUrl() . '/deputi/calendar?deputi_id=' . $deputiId);
    }

    /**
     * Simpan Notula Rapat (MoM) & Komitmen Tindak Lanjut (Action Items)
     */
    public function saveMom(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        self::ensureMeetingActionColumns();
        $eventId = (int)($_POST['event_id'] ?? 0);
        $meetingDate = $_POST['meeting_date'] ?? date('Y-m-d');
        $momContent = trim($_POST['mom_content'] ?? '');
        $deputiId = (int)($_POST['deputi_id'] ?? Auth::id());

        $event = Database::fetch("SELECT * FROM deputi_calendar_events WHERE id = ?", [$eventId]);
        if (!$event) {
            $this->setFlash('danger', 'Agenda rapat tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/deputi/calendar');
            return;
        }

        // Cek ketepatan waktu pengunggahan MoM (maks 1x24 jam pasca waktu rapat)
        $meetingTimestamp = strtotime($event['start_date'] . ' ' . ($event['start_time'] ?: '23:59:59'));
        $currentTimestamp = time();
        $diffHours = ($currentTimestamp - $meetingTimestamp) / 3600;
        $isOnTime = $diffHours <= 24 ? 1 : 0;

        // Upload berkas pendukung jika ada
        $filePath = null;
        if (!empty($_FILES['mom_file']['name']) && (!isset($_FILES['mom_file']['error']) || $_FILES['mom_file']['error'] === UPLOAD_ERR_OK)) {
            $uploadResult = Uploader::upload($_FILES['mom_file'], 'mom_docs');
            if ($uploadResult['success']) {
                $filePath = $uploadResult['file_path'];
            } else {
                $this->setFlash('danger', 'Gagal mengunggah berkas MoM: ' . ($uploadResult['message'] ?? 'Format berkas tidak valid.'));
                $this->redirect(Auth::baseUrl() . '/deputi/calendar?deputi_id=' . $deputiId);
                return;
            }
        }

        $existingMom = Database::fetch("SELECT * FROM deputi_meeting_moms WHERE event_id = ?", [$eventId]);
        if ($existingMom) {
            $momId = (int)$existingMom['id'];
            $updateSql = "UPDATE deputi_meeting_moms SET meeting_date = ?, mom_content = ?, updated_at = NOW()";
            $params = [$meetingDate, $momContent];
            if ($filePath) {
                $updateSql .= ", file_path = ?";
                $params[] = $filePath;
            }
            $updateSql .= " WHERE id = ?";
            $params[] = $momId;
            Database::execute($updateSql, $params);
        } else {
            Database::execute(
                "INSERT INTO deputi_meeting_moms 
                 (event_id, meeting_date, mom_content, file_path, uploaded_at, is_on_time_24h) 
                 VALUES (?, ?, ?, ?, NOW(), ?)",
                [$eventId, $meetingDate, $momContent, $filePath, $isOnTime]
            );
            $momId = (int)Database::lastInsertId();
        }

        // Simpan komitmen/action items
        $actionIds = $_POST['action_ids'] ?? [];
        $actionSourceIds = $_POST['action_source_ids'] ?? [];
        $actionTopics = $_POST['action_topics'] ?? [];
        $actionPics = $_POST['action_pics'] ?? [];
        $actionDueDates = $_POST['action_due_dates'] ?? [];
        $actionProgress = $_POST['action_progress'] ?? [];

        $keptActionIds = [];

        if (!empty($actionTopics) && is_array($actionTopics)) {
            foreach ($actionTopics as $idx => $topic) {
                $topic = trim($topic);
                if (empty($topic)) continue;

                $actId = !empty($actionIds[$idx]) ? (int)$actionIds[$idx] : 0;
                $srcId = !empty($actionSourceIds[$idx]) ? (int)$actionSourceIds[$idx] : null;
                $pic = trim($actionPics[$idx] ?? '');
                $due = !empty($actionDueDates[$idx]) ? $actionDueDates[$idx] : null;
                $prog = isset($actionProgress[$idx]) ? (int)$actionProgress[$idx] : 0;
                if ($prog < 0) $prog = 0;
                if ($prog > 100) $prog = 100;
                $status = ($prog >= 100) ? 'Completed' : (($prog > 0) ? 'In Progress' : 'Pending');

                if ($actId > 0) {
                    // Update existing action in this MoM
                    Database::execute(
                        "UPDATE deputi_meeting_actions 
                         SET action_topic = ?, pic_name = ?, due_date = ?, progress_pct = ?, status = ? 
                         WHERE id = ? AND mom_id = ?",
                        [$topic, $pic, $due, $prog, $status, $actId, $momId]
                    );
                    $keptActionIds[] = $actId;
                } else {
                    // Insert new or carried action into this MoM
                    Database::execute(
                        "INSERT INTO deputi_meeting_actions 
                         (mom_id, source_action_id, action_topic, pic_name, due_date, progress_pct, status) 
                         VALUES (?, ?, ?, ?, ?, ?, ?)",
                        [$momId, $srcId, $topic, $pic, $due, $prog, $status]
                    );
                    $newId = (int)Database::lastInsertId();
                    $keptActionIds[] = $newId;
                }
            }
        }

        // Hapus action item yang dihapus oleh user pada modal MoM ini
        if (!empty($keptActionIds)) {
            $inKept = implode(',', $keptActionIds);
            Database::execute("DELETE FROM deputi_meeting_actions WHERE mom_id = ? AND id NOT IN ({$inKept})", [$momId]);
        } elseif (isset($_POST['action_topics'])) {
            Database::execute("DELETE FROM deputi_meeting_actions WHERE mom_id = ?", [$momId]);
        }

        // Update rekap realisasi MoM
        self::recalculateMomRealization($momId);

        Database::execute("UPDATE deputi_calendar_events SET status = 'Completed' WHERE id = ?", [$eventId]);

        $this->setFlash('success', 'Notula Rapat (MoM) dan komitmen aksi berhasil disimpan.');
        $this->redirect(Auth::baseUrl() . '/deputi/calendar?deputi_id=' . $deputiId);
    }

    /**
     * Unduh / alirkan berkas lampiran MoM secara aman
     */
    public function downloadMomFile(string $id): void {
        $this->requireAuth();
        $mom = Database::fetch("SELECT * FROM deputi_meeting_moms WHERE id = ?", [(int)$id]);
        if (!$mom || empty($mom['file_path'])) {
            http_response_code(404);
            die('Lampiran berkas MoM tidak ditemukan.');
        }
        $ext = pathinfo($mom['file_path'], PATHINFO_EXTENSION);
        $fileName = 'Lampiran_MoM_' . $mom['id'] . '.' . ($ext ?: 'pdf');
        Uploader::stream($mom['file_path'], $fileName, false);
    }

    /**
     * Hapus berkas lampiran MoM (Hanya Deputi Pendidikan / Direktur / Operator Yayasan)
     */
    public function deleteMomFile(): void {
        header('Content-Type: application/json');
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);

        $momId = (int)($_POST['mom_id'] ?? 0);
        if ($momId <= 0) {
            echo json_encode(['success' => false, 'message' => 'ID MoM tidak valid.']);
            exit;
        }

        $mom = Database::fetch("SELECT * FROM deputi_meeting_moms WHERE id = ?", [$momId]);
        if (!$mom || empty($mom['file_path'])) {
            echo json_encode(['success' => false, 'message' => 'Berkas lampiran tidak ditemukan atau sudah dihapus.']);
            exit;
        }

        $filePath = $mom['file_path'];
        $fullPath = dirname(dirname(__DIR__)) . '/storage/uploads/' . ltrim($filePath, '/');
        if (file_exists($fullPath)) {
            @unlink($fullPath);
        }

        Database::execute("UPDATE deputi_meeting_moms SET file_path = NULL, updated_at = NOW() WHERE id = ?", [$momId]);

        AuditLog::log('DELETE_MOM_FILE', 'deputi_meeting_moms', $momId, ['file_path' => $filePath], ['file_path' => null]);

        echo json_encode(['success' => true, 'message' => 'Berkas lampiran MoM berhasil dihapus.']);
        exit;
    }

    public function toggleActionStatus(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        self::ensureMeetingActionColumns();
        $actionId = (int)($_POST['action_id'] ?? 0);
        $newStatus = $_POST['status'] ?? 'Pending';
        $newProgress = isset($_POST['progress_pct']) ? (int)$_POST['progress_pct'] : ($newStatus === 'Completed' ? 100 : 0);
        $deputiId = (int)($_POST['deputi_id'] ?? Auth::id());

        $action = Database::fetch("SELECT * FROM deputi_meeting_actions WHERE id = ?", [$actionId]);
        if ($action) {
            if ($newProgress >= 100) {
                $newStatus = 'Completed';
            } elseif ($newProgress > 0) {
                $newStatus = 'In Progress';
            } else {
                $newStatus = 'Pending';
            }
            Database::execute("UPDATE deputi_meeting_actions SET status = ?, progress_pct = ? WHERE id = ?", [$newStatus, $newProgress, $actionId]);
            self::recalculateMomRealization((int)$action['mom_id']);
        }

        $this->setFlash('success', 'Status komitmen rapat berhasil diperbarui.');
        $this->redirect(Auth::baseUrl() . '/deputi/calendar?deputi_id=' . $deputiId);
    }

    private static function recalculateMomRealization(int $momId): void {
        self::ensureMeetingActionColumns();
        $actions = Database::fetchAll("SELECT status, progress_pct FROM deputi_meeting_actions WHERE mom_id = ?", [$momId]);
        $total = count($actions);
        $completed = 0;
        $totalProgress = 0;
        foreach ($actions as $a) {
            $prog = (int)($a['progress_pct'] ?? ($a['status'] === 'Completed' ? 100 : 0));
            $totalProgress += $prog;
            if ($prog >= 100 || $a['status'] === 'Completed') {
                $completed++;
            }
        }
        $pct = $total > 0 ? round(($totalProgress / $total), 2) : 100.00;
        Database::execute(
            "UPDATE deputi_meeting_moms 
             SET total_commitments = ?, completed_commitments = ?, realization_pct = ? 
             WHERE id = ?",
            [$total, $completed, $pct, $momId]
        );
    }

    /**
     * Kirim Undangan Rapat via Email/SMTP & Rekap Ketepatan Waktu (H-1 / H-3)
     */
    public function sendInvitation(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        $eventId = (int)($_POST['event_id'] ?? 0);
        $recipients = $_POST['recipients'] ?? []; // array user_id atau email
        $deputiId = (int)($_POST['deputi_id'] ?? Auth::id());

        $event = Database::fetch("SELECT * FROM deputi_calendar_events WHERE id = ?", [$eventId]);
        if (!$event) {
            $this->setFlash('danger', 'Agenda rapat tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/deputi/calendar');
            return;
        }

        // Hitung selisih hari antara pengiriman undangan dengan pelaksanaan rapat
        $meetingDate = strtotime($event['start_date']);
        $now = strtotime(date('Y-m-d'));
        $daysBefore = (int)round(($meetingDate - $now) / 86400);

        // Catat di database
        Database::execute(
            "UPDATE deputi_calendar_events 
             SET invitation_sent_at = NOW(), invitation_h_days = ? 
             WHERE id = ?",
            [$daysBefore, $eventId]
        );

        // Simulasi pengiriman email / notifikasi in-app
        if (!empty($recipients) && is_array($recipients)) {
            foreach ($recipients as $rUserId) {
                Notification::send(
                    (int)$rUserId,
                    "Undangan Rapat: {$event['title']}",
                    "Anda diundang pada agenda rapat '{$event['title']}' tanggal " . date('d/m/Y', strtotime($event['start_date'])) . " pukul " . ($event['start_time'] ?: '08:30') . ". Lokasi: " . ($event['location'] ?: 'Ruang Rapat Yayasan'),
                    Auth::baseUrl() . '/deputi/calendar'
                );
            }
        }

        $hText = $daysBefore >= 1 ? "H-{$daysBefore}" : "Hari H";
        $this->setFlash('success', "Undangan rapat berhasil dikirim ({$hText} sebelum acara). Sistem telah mencatat waktu pengiriman.");
        $this->redirect(Auth::baseUrl() . '/deputi/calendar?deputi_id=' . $deputiId);
    }

    /**
     * AJAX Endpoint untuk data detail Notula MoM
     */
    public function getEventDetails(): void {
        self::ensureMeetingActionColumns();
        $id = (int)($_GET['id'] ?? 0);
        $event = Database::fetch("SELECT e.*, u.name as unit_name FROM deputi_calendar_events e LEFT JOIN units u ON e.unit_id = u.id WHERE e.id = ?", [$id]);
        if (!$event) {
            echo json_encode(['success' => false, 'message' => 'Agenda tidak ditemukan']);
            exit;
        }

        $mom = Database::fetch("SELECT * FROM deputi_meeting_moms WHERE event_id = ?", [$id]);
        $actions = [];
        if ($mom) {
            $actions = Database::fetchAll(
                "SELECT a.*, 
                        src.action_topic as src_topic, 
                        prev_e.title as src_event_title, 
                        prev_e.start_date as src_event_date
                 FROM deputi_meeting_actions a
                 LEFT JOIN deputi_meeting_actions src ON a.source_action_id = src.id
                 LEFT JOIN deputi_meeting_moms prev_m ON src.mom_id = prev_m.id
                 LEFT JOIN deputi_calendar_events prev_e ON prev_m.event_id = prev_e.id
                 WHERE a.mom_id = ? 
                 ORDER BY a.id ASC",
                [$mom['id']]
            );
        }

        // Ambil komitmen rapat sebelumnya yang belum tuntas dengan kategori SAMA & unit SAMA (atau sama-sama semua unit)
        $whereUnit = ($event['unit_id'] !== null && $event['unit_id'] !== '' && (int)$event['unit_id'] > 0)
            ? "e.unit_id = " . (int)$event['unit_id']
            : "(e.unit_id IS NULL OR e.unit_id = 0)";

        $deputiClause = "";
        $params = [$event['category']];
        if (!empty($event['deputi_user_id'])) {
            $deputiClause = "AND (e.deputi_user_id = ? OR e.deputi_user_id = 0)";
            $params[] = (int)$event['deputi_user_id'];
        }

        $params[] = $id;
        $params[] = $event['start_date'];

        $savedSourceIds = !empty($actions) ? array_filter(array_column($actions, 'source_action_id')) : [];
        $notInClause = "";
        if (!empty($savedSourceIds)) {
            $inList = implode(',', array_map('intval', $savedSourceIds));
            $notInClause = "AND a.id NOT IN ({$inList})";
        }

        $unfinishedPrevious = Database::fetchAll(
            "SELECT a.*, e.title as prev_event_title, e.start_date as prev_date, u.name as unit_name
             FROM deputi_meeting_actions a 
             JOIN deputi_meeting_moms m ON a.mom_id = m.id 
             JOIN deputi_calendar_events e ON m.event_id = e.id 
             LEFT JOIN units u ON e.unit_id = u.id
             WHERE e.category = ? 
               AND {$whereUnit} 
               {$deputiClause}
               AND e.id != ? 
               AND e.start_date <= ? 
               AND (a.progress_pct < 100 AND a.status != 'Completed')
               AND NOT EXISTS (
                   SELECT 1 FROM deputi_meeting_actions child 
                   JOIN deputi_meeting_moms cm ON child.mom_id = cm.id
                   JOIN deputi_calendar_events ce ON cm.event_id = ce.id
                   WHERE child.source_action_id = a.id AND ce.id != ?
               )
               {$notInClause}
             ORDER BY e.start_date DESC, a.id ASC LIMIT 25",
            array_merge($params, [$id])
        );

        echo json_encode([
            'success'            => true,
            'event'              => $event,
            'mom'                => $mom,
            'actions'            => $actions,
            'unfinishedPrevious' => $unfinishedPrevious
        ]);
        exit;
    }
    // =========================================================================
    // 4. STANDAR KPI KKM MAPEL DEPUTI & TAGGING MAPEL (OPERATOR SEKOLAH)
    // =========================================================================
    public function kpiMutu(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        $taId = Auth::academicYearId();
        $deputiUserId = $this->resolveDeputiUserId();

        $deputiList = Database::fetchAll(
            "SELECT u.id, u.full_name, e.nama FROM users u 
             JOIN user_roles ur ON u.id = ur.user_id 
             JOIN roles r ON ur.role_id = r.id 
             LEFT JOIN employees e ON e.user_id = u.id
             WHERE r.name = 'deputi_pendidikan' AND u.is_active = 1
             ORDER BY u.id ASC"
        );

        $deputiUnitIds = self::getDeputiUnitIds($deputiUserId);
        $inUnits = !empty($deputiUnitIds) ? implode(',', $deputiUnitIds) : '0';
        $units = Database::fetchAll("SELECT * FROM units WHERE id IN ({$inUnits}) AND is_active = 1 ORDER BY id ASC");

        $selectedUnitId = (int)($_GET['unit_id'] ?? ($units[0]['id'] ?? 0));

        $standards = Database::fetchAll(
            "SELECT * FROM deputi_kpi_standards 
             WHERE academic_year_id = ? AND unit_id = ? 
             ORDER BY id ASC",
            [$taId, $selectedUnitId]
        );

        // Hitung realisasi ketercapaian nilai KKM siswa untuk masing-masing KPI (Terintegrasi Modul Tahfidz/Tahsin & Nilai Mapel)
        \App\Controllers\TahfidzController::ensureTahsinColumns();
        $achievementMap = [];
        foreach ($standards as $std) {
            $achievementMap[$std['id']] = self::evaluateKpiStandard($std, $taId);
        }

        $this->view('deputi/kpi_mutu', [
            'pageTitle'      => 'Standar Mutu & KPI KKM Mata Pelajaran Unit',
            'units'          => $units,
            'selectedUnitId' => $selectedUnitId,
            'standards'      => $standards,
            'achievementMap' => $achievementMap,
            'deputiList'     => $deputiList,
            'deputiUserId'   => $deputiUserId
        ]);
    }

    /**
     * Evaluasi ketercapaian 1 standar KPI Mutu Deputi pada unit tertentu.
     * Untuk kategori TAHFIZH/TAHFIDZ dan TAHSIN (termasuk variasi nama seperti TAHFIDZ AL-QUR'AN / TAHTA),
     * membaca langsung dari modul Halaqah Tahfidz & Tahsin dengan fallback ke student_grades.
     * Untuk kategori mapel umum, mendukung pemetaan sinonim dwibahasa serta hitungan siswa unik (anti > 100%).
     */
    public static function evaluateKpiStandard(array $std, int $taId): array {
        \App\Controllers\TahfidzController::ensureTahsinColumns();
        $unitId = (int)($std['unit_id'] ?? 0);
        $cat = strtoupper(trim((string)($std['kpi_category'] ?? '')));
        $kkm = (float)($std['kkm_score'] ?? 75.0);
        $targetPct = (float)($std['target_achievement_pct'] ?? 80.0);

        $totRow = Database::fetch(
            "SELECT COUNT(id) as cnt FROM students WHERE unit_id = ? AND status = 'Aktif'",
            [$unitId]
        );
        $tot = (int)($totRow['cnt'] ?? 0);

        $isTahfidz = ($cat !== '') && (
            str_contains($cat, 'TAHFIZH') || str_contains($cat, 'TAHFIDZ') || str_contains($cat, 'HAFALAN') || str_contains($cat, 'TAHTA')
        );
        $isTahsin = ($cat !== '') && !$isTahfidz && (
            str_contains($cat, 'TAHSIN') || str_contains($cat, 'TAJWID') || str_contains($cat, 'TILAWAH')
        );

        if ($isTahfidz) {
            MasterController::ensureTeacherSubjectKpiColumn();
            $mappedClassRows = Database::fetchAll(
                "SELECT DISTINCT ts.class_id, c.name AS class_name
                 FROM teacher_subjects ts
                 JOIN subjects sub ON ts.subject_id = sub.id
                 JOIN classes c ON ts.class_id = c.id
                 WHERE sub.unit_id = ? AND ts.academic_year_id = ?
                   AND UPPER(TRIM(COALESCE(ts.deputi_kpi_category, ''))) = ?",
                [$unitId, $taId, $cat]
            );
            $mappedClassIds = array_values(array_unique(array_filter(array_map('intval', array_column($mappedClassRows, 'class_id')))));
            $mappedClassLabels = array_values(array_unique(array_column($mappedClassRows, 'class_name')));

            $classFilterSql = '';
            $classFilterParams = [];
            if (!empty($mappedClassIds)) {
                $inCls = implode(',', array_fill(0, count($mappedClassIds), '?'));
                $classFilterSql = " AND EXISTS (SELECT 1 FROM class_students cs WHERE cs.student_id = s.id AND cs.status = 'Aktif' AND cs.class_id IN ($inCls))";
                $classFilterParams = $mappedClassIds;

                $totFiltered = Database::fetch(
                    "SELECT COUNT(DISTINCT s.id) as cnt FROM students s WHERE s.unit_id = ? AND s.status = 'Aktif' {$classFilterSql}",
                    array_merge([$unitId], $classFilterParams)
                );
                $tot = (int)($totFiltered['cnt'] ?? 0);
            }

            $passRow = Database::fetch(
                "SELECT COUNT(DISTINCT s.id) as cnt
                 FROM students s
                 WHERE s.unit_id = ? AND s.status = 'Aktif' {$classFilterSql}
                   AND (
                       EXISTS (
                           SELECT 1 FROM tahfidz_exams te
                           WHERE te.student_id = s.id AND te.academic_year_id = ? AND (te.status = 'Lulus' OR te.score >= ?)
                       )
                       OR (
                           SELECT AVG(tss2.tahfidz_score) FROM tahfidz_setoran_siswa tss2
                           WHERE tss2.student_id = s.id AND tss2.academic_year_id = ? AND tss2.tahfidz_score IS NOT NULL
                       ) >= ?
                       OR EXISTS (
                           SELECT 1 FROM (
                               SELECT sg.student_id, AVG(sg.score) as avg_sc
                               FROM student_grades sg
                               JOIN subjects sub ON sg.subject_id = sub.id
                               WHERE sg.academic_year_id = ? AND sub.unit_id = ?
                                 AND (UPPER(TRIM(COALESCE(sub.deputi_kpi_category, ''))) IN ('TAHFIZH', 'TAHFIDZ', ?) OR sub.name LIKE '%Tahfidz%' OR sub.name LIKE '%Tahfizh%' OR sub.name LIKE '%Hafalan%' OR sub.name LIKE '%Tahta%')
                               GROUP BY sg.student_id
                           ) gtf WHERE gtf.student_id = s.id AND gtf.avg_sc >= ?
                       )
                   )",
                array_merge([$unitId], $classFilterParams, [$taId, $kkm, $taId, $kkm, $taId, $unitId, $cat, $kkm])
            );
            $pass = (int)($passRow['cnt'] ?? 0);
            $pct = $tot > 0 ? round(($pass / $tot) * 100, 2) : 0.0;
            $sourceLabel = !empty($mappedClassLabels)
                ? 'Modul Halaqah Tahfidz (' . implode(', ', $mappedClassLabels) . ')'
                : 'Modul Halaqah Tahfidz & Ujian';

            return [
                'total'            => $tot,
                'passed'           => $pass,
                'pct'              => $pct,
                'is_target'        => $pct >= $targetPct,
                'source'           => $sourceLabel,
                'matched_subjects' => $mappedClassLabels
            ];
        }

        if ($isTahsin) {
            MasterController::ensureTeacherSubjectKpiColumn();
            $mappedClassRows = Database::fetchAll(
                "SELECT DISTINCT ts.class_id, c.name AS class_name
                 FROM teacher_subjects ts
                 JOIN subjects sub ON ts.subject_id = sub.id
                 JOIN classes c ON ts.class_id = c.id
                 WHERE sub.unit_id = ? AND ts.academic_year_id = ?
                   AND (
                       UPPER(TRIM(COALESCE(ts.deputi_kpi_tahsin_category, ''))) = ?
                       OR UPPER(TRIM(COALESCE(ts.deputi_kpi_category, ''))) = ?
                   )",
                [$unitId, $taId, $cat, $cat]
            );
            $mappedClassIds = array_values(array_unique(array_filter(array_map('intval', array_column($mappedClassRows, 'class_id')))));
            $mappedClassLabels = array_values(array_unique(array_column($mappedClassRows, 'class_name')));

            $classFilterSql = '';
            $classFilterParams = [];
            if (!empty($mappedClassIds)) {
                $inCls = implode(',', array_fill(0, count($mappedClassIds), '?'));
                $classFilterSql = " AND EXISTS (SELECT 1 FROM class_students cs WHERE cs.student_id = s.id AND cs.status = 'Aktif' AND cs.class_id IN ($inCls))";
                $classFilterParams = $mappedClassIds;

                $totFiltered = Database::fetch(
                    "SELECT COUNT(DISTINCT s.id) as cnt FROM students s WHERE s.unit_id = ? AND s.status = 'Aktif' {$classFilterSql}",
                    array_merge([$unitId], $classFilterParams)
                );
                $tot = (int)($totFiltered['cnt'] ?? 0);
            }

            $passRow = Database::fetch(
                "SELECT COUNT(DISTINCT s.id) as cnt
                 FROM students s
                 WHERE s.unit_id = ? AND s.status = 'Aktif' {$classFilterSql}
                   AND (
                       (
                           SELECT AVG(tss.tahsin_score) FROM tahfidz_setoran_siswa tss
                           WHERE tss.student_id = s.id AND tss.academic_year_id = ? AND tss.tahsin_score IS NOT NULL
                       ) >= ?
                       OR EXISTS (
                           SELECT 1 FROM tahfidz_exams te
                           WHERE te.student_id = s.id AND te.academic_year_id = ? AND COALESCE(te.tahsin_score, te.score) >= ?
                       )
                       OR EXISTS (
                           SELECT 1 FROM (
                               SELECT sg.student_id, AVG(sg.score) as avg_sc
                               FROM student_grades sg
                               JOIN subjects sub ON sg.subject_id = sub.id
                               WHERE sg.academic_year_id = ? AND sub.unit_id = ?
                                 AND (UPPER(TRIM(COALESCE(sub.deputi_kpi_category, ''))) IN ('TAHSIN', ?) OR sub.name LIKE '%Tahsin%' OR sub.name LIKE '%Tajwid%' OR sub.name LIKE '%Tilawah%')
                               GROUP BY sg.student_id
                           ) gts WHERE gts.student_id = s.id AND gts.avg_sc >= ?
                       )
                   )",
                array_merge([$unitId], $classFilterParams, [$taId, $kkm, $taId, $kkm, $taId, $unitId, $cat, $kkm])
            );
            $pass = (int)($passRow['cnt'] ?? 0);
            $pct = $tot > 0 ? round(($pass / $tot) * 100, 2) : 0.0;
            $sourceLabel = !empty($mappedClassLabels)
                ? 'Modul Halaqah Tahsin (' . implode(', ', $mappedClassLabels) . ')'
                : 'Modul Halaqah Tahsin & Tajwid';

            return [
                'total'            => $tot,
                'passed'           => $pass,
                'pct'              => $pct,
                'is_target'        => $pct >= $targetPct,
                'source'           => $sourceLabel,
                'matched_subjects' => $mappedClassLabels
            ];
        }

        // Peta sinonim dwibahasa KPI Deputi <-> Nama Mapel unit sekolah
        $synonymMap = [
            'MATH'            => ['Matematika', 'MTK', 'Math'],
            'MATEMATIKA'      => ['Matematika', 'MTK', 'Math'],
            'SCIENCE'         => ['IPA', 'IPAS', 'Sains', 'Science', 'Ilmu Pengetahuan Alam'],
            'IPA'             => ['IPA', 'IPAS', 'Sains', 'Science'],
            'INDONESIAN'      => ['Bahasa Indonesia', 'B. Indonesia', 'B.Indo', 'Indonesian'],
            'BAHASA INDONESIA'=> ['Bahasa Indonesia', 'B. Indonesia', 'B.Indo', 'Indonesian'],
            'ENGLISH'         => ['Bahasa Inggris', 'B. Inggris', 'English'],
            'BAHASA INGGRIS'  => ['Bahasa Inggris', 'B. Inggris', 'English'],
            'ARABIC'          => ['Bahasa Arab', 'B. Arab', 'Arabic'],
            'BAHASA ARAB'     => ['Bahasa Arab', 'B. Arab', 'Arabic'],
            'PHYSIC'          => ['Fisika', 'Physic'],
            'FISIKA'          => ['Fisika', 'Physic'],
            'CHEMISTRY'       => ['Kimia', 'Chemistry'],
            'KIMIA'           => ['Kimia', 'Chemistry'],
            'BIOLOGY'         => ['Biologi', 'Biology'],
            'BIOLOGI'         => ['Biologi', 'Biology'],
            'DINIYAH'         => ['Diniyah', 'Fiqih', 'Fikih', 'Aqidah', 'Akidah', 'Akhlak', 'SKI', 'PAI', 'Pendidikan Agama', 'Hadits', 'Sirah'],
            'TUHFATUL'        => ['Tuhfatul', 'Tajwid'],
        ];

        $nameTokens = [];
        if ($cat !== '') {
            $nameTokens[] = $cat;
            foreach ($synonymMap as $key => $syns) {
                if ($cat === $key || str_contains($cat, $key)) {
                    foreach ($syns as $sTok) {
                        $nameTokens[] = $sTok;
                    }
                }
            }
        }
        $nameTokens = array_values(array_unique($nameTokens));

        MasterController::ensureTeacherSubjectKpiColumn();

        // Kumpulkan label mapel yang terhubung (baik default di subjects maupun override per kelas di teacher_subjects)
        $matchedLabels = [];
        $defaultMatchedSubs = Database::fetchAll(
            "SELECT id, name, deputi_kpi_category FROM subjects
             WHERE unit_id = ? AND UPPER(TRIM(COALESCE(deputi_kpi_category, ''))) = ?
             ORDER BY name ASC",
            [$unitId, $cat]
        );
        foreach ($defaultMatchedSubs as $ms) {
            $matchedLabels[] = $ms['name'];
        }
        $overrideMatched = Database::fetchAll(
            "SELECT DISTINCT sub.name as subject_name, c.name as class_name
             FROM teacher_subjects ts
             JOIN subjects sub ON ts.subject_id = sub.id
             JOIN classes c ON ts.class_id = c.id
             WHERE sub.unit_id = ? AND ts.academic_year_id = ?
               AND UPPER(TRIM(COALESCE(ts.deputi_kpi_category, ''))) = ?
             ORDER BY sub.name ASC, c.name ASC",
            [$unitId, $taId, $cat]
        );
        foreach ($overrideMatched as $om) {
            $matchedLabels[] = $om['subject_name'] . ' (' . $om['class_name'] . ')';
        }

        // Susun kondisi sinonim HANYA untuk baris yang kategori efektifnya masih kosong (anti tumpang tindih antar kelas)
        $synCond = "1=0";
        $synParams = [];
        if (!empty($nameTokens)) {
            $likes = [];
            foreach ($nameTokens as $tok) {
                $likes[] = "sub.name LIKE ?";
                $synParams[] = '%' . $tok . '%';
            }
            $synCond = "(UPPER(TRIM(COALESCE(NULLIF(ts.deputi_kpi_category, ''), sub.deputi_kpi_category, ''))) = '' AND (" . implode(' OR ', $likes) . "))";

            $synSubs = Database::fetchAll(
                "SELECT name FROM subjects sub
                 WHERE sub.unit_id = ? AND UPPER(TRIM(COALESCE(sub.deputi_kpi_category, ''))) = ''
                   AND (" . implode(' OR ', $likes) . ")
                 ORDER BY sub.name ASC",
                array_merge([$unitId], $synParams)
            );
            foreach ($synSubs as $ss) {
                $matchedLabels[] = $ss['name'];
            }
        }
        $matchedLabels = array_values(array_unique($matchedLabels));

        $pass = 0;
        if ($tot > 0) {
            $passRow = Database::fetch(
                "SELECT COUNT(*) as cnt
                 FROM (
                     SELECT sg.student_id
                     FROM student_grades sg
                     JOIN students s ON sg.student_id = s.id AND s.unit_id = ? AND s.status = 'Aktif'
                     JOIN subjects sub ON sg.subject_id = sub.id AND sub.unit_id = ?
                     LEFT JOIN teacher_subjects ts
                       ON ts.subject_id = sg.subject_id AND ts.class_id = sg.class_id AND ts.academic_year_id = sg.academic_year_id
                     WHERE sg.academic_year_id = ?
                       AND (
                           UPPER(TRIM(COALESCE(NULLIF(ts.deputi_kpi_category, ''), sub.deputi_kpi_category, ''))) = ?
                           OR {$synCond}
                       )
                     GROUP BY sg.student_id
                     HAVING AVG(sg.score) >= ?
                 ) t",
                array_merge([$unitId, $unitId, $taId, $cat], $synParams, [$kkm])
            );
            $pass = (int)($passRow['cnt'] ?? 0);
        }

        $pct = $tot > 0 ? round(($pass / $tot) * 100, 2) : 0.0;

        return [
            'total'            => $tot,
            'passed'           => $pass,
            'pct'              => $pct,
            'is_target'        => $pct >= $targetPct,
            'source'           => 'Nilai Bulanan Mapel',
            'matched_subjects' => $matchedLabels
        ];
    }

    public function saveKpiMutu(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        $taId = Auth::academicYearId();
        $id = (int)($_POST['id'] ?? 0);
        $deputiUserId = (int)($_POST['deputi_user_id'] ?? Auth::id());
        $unitId = (int)($_POST['unit_id'] ?? 0);
        $kpiCategory = strtoupper(trim($_POST['kpi_category'] ?? ''));
        $kkmScore = (float)($_POST['kkm_score'] ?? 80);
        $targetPct = (float)($_POST['target_achievement_pct'] ?? 80);
        $desc = trim($_POST['objective_description'] ?? '');

        if (empty($kpiCategory) || $unitId <= 0) {
            $this->setFlash('danger', 'Kategori mapel dan unit sekolah harus diisi.');
            $this->redirect(Auth::baseUrl() . '/deputi/kpi-mutu?unit_id=' . $unitId);
            return;
        }

        if ($id > 0) {
            $oldRow = Database::fetch("SELECT kpi_category FROM deputi_kpi_standards WHERE id = ?", [$id]);
            $oldCat = strtoupper(trim((string)($oldRow['kpi_category'] ?? '')));
            Database::execute(
                "UPDATE deputi_kpi_standards 
                 SET kpi_category = ?, kkm_score = ?, target_achievement_pct = ?, objective_description = ? 
                 WHERE id = ?",
                [$kpiCategory, $kkmScore, $targetPct, $desc, $id]
            );
            if ($oldCat !== '' && $oldCat !== $kpiCategory) {
                try {
                    MasterController::ensureTeacherSubjectKpiColumn();
                    Database::execute(
                        "UPDATE subjects SET deputi_kpi_category = ?, updated_at = NOW()
                         WHERE unit_id = ? AND UPPER(TRIM(COALESCE(deputi_kpi_category, ''))) = ?",
                        [$kpiCategory, $unitId, $oldCat]
                    );
                    Database::execute(
                        "UPDATE subjects SET deputi_kpi_tahsin_category = ?, updated_at = NOW()
                         WHERE unit_id = ? AND UPPER(TRIM(COALESCE(deputi_kpi_tahsin_category, ''))) = ?",
                        [$kpiCategory, $unitId, $oldCat]
                    );
                    Database::execute(
                        "UPDATE teacher_subjects ts
                         JOIN subjects s ON ts.subject_id = s.id
                         SET ts.deputi_kpi_category = ?
                         WHERE s.unit_id = ? AND ts.academic_year_id = ?
                           AND UPPER(TRIM(COALESCE(ts.deputi_kpi_category, ''))) = ?",
                        [$kpiCategory, $unitId, $taId, $oldCat]
                    );
                    Database::execute(
                        "UPDATE teacher_subjects ts
                         JOIN subjects s ON ts.subject_id = s.id
                         SET ts.deputi_kpi_tahsin_category = ?
                         WHERE s.unit_id = ? AND ts.academic_year_id = ?
                           AND UPPER(TRIM(COALESCE(ts.deputi_kpi_tahsin_category, ''))) = ?",
                        [$kpiCategory, $unitId, $taId, $oldCat]
                    );
                } catch (\Throwable $eRen) {
                    // Abaikan
                }
            }
        } else {
            Database::execute(
                "INSERT INTO deputi_kpi_standards 
                 (academic_year_id, deputi_user_id, unit_id, kpi_category, kkm_score, target_achievement_pct, objective_description) 
                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$taId, $deputiUserId, $unitId, $kpiCategory, $kkmScore, $targetPct, $desc]
            );
        }

        // Sinkronkan KKM pada seluruh nilai bulanan (memperhitungkan override per kelas di teacher_subjects)
        try {
            MasterController::ensureTeacherSubjectKpiColumn();
            Database::execute(
                "UPDATE student_grades sg
                 JOIN subjects s ON sg.subject_id = s.id
                 LEFT JOIN teacher_subjects ts
                   ON ts.subject_id = sg.subject_id AND ts.class_id = sg.class_id AND ts.academic_year_id = sg.academic_year_id
                 SET sg.kkm = ?
                 WHERE s.unit_id = ?
                   AND sg.academic_year_id = ?
                   AND UPPER(TRIM(COALESCE(NULLIF(ts.deputi_kpi_category, ''), s.deputi_kpi_category, ''))) = ?",
                [$kkmScore, $unitId, $taId, $kpiCategory]
            );
        } catch (\Throwable $eSync) {
            // Abaikan bila belum ada nilai
        }

        $this->setFlash('success', 'Standar KPI KKM berhasil disimpan dan KKM nilai bulanan mapel terkait otomatis diperbarui.');
        $this->redirect(Auth::baseUrl() . '/deputi/kpi-mutu?unit_id=' . $unitId);
    }

    public function deleteKpiMutu(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        $id = (int)($_POST['id'] ?? 0);
        $unitId = (int)($_POST['unit_id'] ?? 0);
        if ($id > 0) {
            Database::execute("DELETE FROM deputi_kpi_standards WHERE id = ?", [$id]);
            $this->setFlash('success', 'Standar KPI berhasil dihapus.');
        }
        $this->redirect(Auth::baseUrl() . '/deputi/kpi-mutu?unit_id=' . $unitId);
    }

    // =========================================================================
    // 5. APLIKASI PENYUSUNAN & MONITORING RAPBS (POS 501 s.d 509)
    // =========================================================================
    public function rapbs(): void {
        $this->requireRole(['kepala_sekolah', 'deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        $taId = Auth::academicYearId();
        $activeRole = Auth::activeRoleName();
        $isKepsek = ($activeRole === 'kepala_sekolah');
        $deputiUserId = $this->resolveDeputiUserId();

        $deputiList = Database::fetchAll(
            "SELECT u.id, u.full_name, e.nama FROM users u 
             JOIN user_roles ur ON u.id = ur.user_id 
             JOIN roles r ON ur.role_id = r.id 
             LEFT JOIN employees e ON e.user_id = u.id
             WHERE r.name = 'deputi_pendidikan' AND u.is_active = 1
             ORDER BY u.id ASC"
        );

        if ($isKepsek) {
            $unitId = Auth::unitId();
            $units = Database::fetchAll("SELECT * FROM units WHERE id = ? AND is_active = 1", [$unitId]);
        } elseif ($activeRole === 'deputi_pendidikan') {
            $deputiUnitIds = self::getDeputiUnitIds(Auth::id());
            $inUnits = !empty($deputiUnitIds) ? implode(',', array_map('intval', $deputiUnitIds)) : '0';
            $units = Database::fetchAll("SELECT * FROM units WHERE id IN ({$inUnits}) AND is_active = 1 ORDER BY id ASC");
            $unitId = (int)($_GET['unit_id'] ?? ($units[0]['id'] ?? 0));
        } else {
            // Direktur Pendidikan (kontrol seluruh unit se-yayasan) & Operator Yayasan (lihat & hapus)
            $units = Database::fetchAll("SELECT * FROM units WHERE is_active = 1 ORDER BY id ASC");
            $unitId = (int)($_GET['unit_id'] ?? ($units[0]['id'] ?? 0));
        }

        // Ambil header RAPBS untuk unit & TA aktif
        $header = Database::fetch(
            "SELECT r.*, u.name as unit_name, dep.full_name as deputi_name, yay.full_name as yayasan_name
             FROM rapbs_headers r
             JOIN units u ON r.unit_id = u.id
             LEFT JOIN users dep ON r.reviewed_by_deputi_id = dep.id
             LEFT JOIN users yay ON r.approved_by_yayasan_id = yay.id
             WHERE r.unit_id = ? AND r.academic_year_id = ?",
            [$unitId, $taId]
        );

        $items = [];
        $summaryPos = [];
        // Inisialisasi 9 pos standar (501 - 509)
        $posDefinitions = [
            '501' => '501. Bangunan',
            '502' => '502. Uang Ujian',
            '503' => '503. SPP',
            '504' => '504. Kegiatan',
            '505' => '505. Seragam',
            '506' => '506. Buku Paket',
            '507' => '507. Komite Sekolah',
            '508' => '508. PPDB/SPMB',
            '509' => '509. Majalah / Perpustakaan / Peningkatan Mutu'
        ];

        foreach ($posDefinitions as $pCode => $pName) {
            $summaryPos[$pCode] = [
                'pos_code'    => $pCode,
                'pos_name'    => $pName,
                'plan_total'  => 0.0,
                'real_total'  => 0.0,
                'pct'         => 0.0,
                'items'       => []
            ];
        }

        if ($header) {
            $rawItems = Database::fetchAll("SELECT * FROM rapbs_items WHERE header_id = ? ORDER BY pos_code ASC, id ASC", [$header['id']]);
            foreach ($rawItems as $it) {
                $p = $it['pos_code'];
                if (isset($summaryPos[$p])) {
                    $summaryPos[$p]['plan_total'] += (float)$it['plan_amount'];
                    $summaryPos[$p]['real_total'] += (float)$it['real_amount'];
                    $summaryPos[$p]['items'][] = $it;
                }
                $items[] = $it;
            }

            foreach ($summaryPos as $pCode => &$s) {
                $plan = $s['plan_total'];
                $real = $s['real_total'];
                $s['pct'] = $plan > 0 ? round(($real / $plan) * 100, 2) : 0.0;
            }
            unset($s);
        }

        $poTransactions = [];
        try {
            $poTransactions = Database::fetchAll(
                "SELECT t.*, po.po_number, ri.keterangan as rapbs_keterangan
                 FROM rapbs_po_transactions t
                 JOIN purchase_orders po ON t.po_id = po.id
                 LEFT JOIN rapbs_items ri ON t.rapbs_item_id = ri.id
                 WHERE t.unit_id = ?
                 ORDER BY t.created_at DESC, t.id DESC
                 LIMIT 50",
                [$unitId]
            );
        } catch (\Throwable $e) {
            $poTransactions = [];
        }

        $this->view('deputi/rapbs', [
            'pageTitle'          => 'Penyusunan & Monitoring RAPBS Sekolah (Format SOP)',
            'units'              => $units,
            'selectedUnitId'     => $unitId,
            'header'             => $header,
            'items'              => $items,
            'summaryPos'         => $summaryPos,
            'posDefinitions'     => $posDefinitions,
            'isKepsek'           => $isKepsek,
            'activeRole'         => $activeRole,
            'canAddRapbsItem'    => in_array($activeRole, ['kepala_sekolah', 'operator_yayasan'], true),
            'canDeleteRapbsItem' => ($activeRole === 'operator_yayasan'),
            'deputiList'         => $deputiList,
            'deputiUserId'       => $deputiUserId,
            'poTransactions'     => $poTransactions
        ]);
    }

    public function saveRapbsItem(): void {
        $this->requireRole(['kepala_sekolah', 'operator_yayasan']);
        if (!in_array(Auth::activeRoleName(), ['kepala_sekolah', 'operator_yayasan'], true)) {
            $this->setFlash('danger', 'Akses ditolak: Hanya Kepala Sekolah (pembuat RAPBS) atau Operator Yayasan yang dapat menambah poin anggaran.');
            $this->redirect(Auth::baseUrl() . '/deputi/rapbs');
            return;
        }
        $taId = Auth::academicYearId();
        $unitId = (Auth::activeRoleName() === 'kepala_sekolah') ? Auth::unitId() : (int)($_POST['unit_id'] ?? 0);
        $headerId = (int)($_POST['header_id'] ?? 0);
        $posCode = trim($_POST['pos_code'] ?? '501');
        $keterangan = trim($_POST['keterangan'] ?? '');
        $planAmount = (float)($_POST['plan_amount'] ?? 0);
        $realAmount = (float)($_POST['real_amount'] ?? 0);

        if (empty($keterangan)) {
            $this->setFlash('danger', 'Keterangan item anggaran tidak boleh kosong.');
            $this->redirect(Auth::baseUrl() . '/deputi/rapbs?unit_id=' . $unitId);
            return;
        }

        // Buat header jika belum ada
        if ($headerId <= 0) {
            $checkH = Database::fetch("SELECT id FROM rapbs_headers WHERE unit_id = ? AND academic_year_id = ?", [$unitId, $taId]);
            if ($checkH) {
                $headerId = (int)$checkH['id'];
            } else {
                $unit = Database::fetch("SELECT name FROM units WHERE id = ?", [$unitId]);
                $uName = $unit['name'] ?? 'Unit';
                Database::execute(
                    "INSERT INTO rapbs_headers (unit_id, academic_year_id, title, status, submitted_at) VALUES (?, ?, ?, 'Draft', NOW())",
                    [$unitId, $taId, "RAPBS {$uName} Tahun Ajaran " . Auth::academicYearName()]
                );
                $headerId = (int)Database::lastInsertId();
            }
        }

        Database::execute(
            "INSERT INTO rapbs_items (header_id, pos_code, keterangan, plan_amount, real_amount) VALUES (?, ?, ?, ?, ?)",
            [$headerId, $posCode, $keterangan, $planAmount, $realAmount]
        );

        $this->setFlash('success', 'Item anggaran berhasil ditambahkan.');
        $this->redirect(Auth::baseUrl() . '/deputi/rapbs?unit_id=' . $unitId);
    }

    public function deleteRapbsItem(): void {
        $this->requireRole('operator_yayasan');
        $unitId = (int)($_POST['unit_id'] ?? 0);
        if (Auth::activeRoleName() !== 'operator_yayasan') {
            $this->setFlash('danger', 'Akses ditolak: Fungsi hapus item RAPBS hanya tersedia untuk Operator Yayasan.');
            $this->redirect(Auth::baseUrl() . '/deputi/rapbs?unit_id=' . $unitId);
            return;
        }

        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $item = Database::fetch("SELECT * FROM rapbs_items WHERE id = ?", [$id]);
            if ($item) {
                Database::execute("DELETE FROM rapbs_items WHERE id = ?", [$id]);
                AuditLog::log('DELETE_RAPBS_ITEM', 'rapbs_items', $id, $item, null);
                $this->setFlash('success', 'Poin anggaran RAPBS berhasil dihapus oleh Operator Yayasan.');
            } else {
                $this->setFlash('danger', 'Poin anggaran tidak ditemukan.');
            }
        }
        $this->redirect(Auth::baseUrl() . '/deputi/rapbs?unit_id=' . $unitId);
    }

    public function updateRealization(): void {
        $this->requireRole(['kepala_sekolah', 'deputi_pendidikan', 'operator_yayasan']);
        $itemId = (int)($_POST['item_id'] ?? 0);
        $realAmount = (float)($_POST['real_amount'] ?? 0);
        $unitId = Auth::hasRole('kepala_sekolah') ? Auth::unitId() : (int)($_POST['unit_id'] ?? 0);

        if ($itemId > 0) {
            Database::execute("UPDATE rapbs_items SET real_amount = ? WHERE id = ?", [$realAmount, $itemId]);
            $this->setFlash('success', 'Realisasi anggaran berhasil diperbarui.');
        }
        $this->redirect(Auth::baseUrl() . '/deputi/rapbs?unit_id=' . $unitId);
    }

    public function updateRapbsStatus(): void {
        $this->requireRole(['kepala_sekolah', 'deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        $headerId = (int)($_POST['header_id'] ?? 0);
        $newStatus = $_POST['status'] ?? 'Diajukan';
        $unitId = Auth::hasRole('kepala_sekolah') ? Auth::unitId() : (int)($_POST['unit_id'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');

        if ($headerId > 0) {
            $currHeader = Database::fetch("SELECT status FROM rapbs_headers WHERE id = ?", [$headerId]);
            $currentStatus = $currHeader['status'] ?? 'Draft';
            // Validasi alur persetujuan:
            // 1. Diajukan oleh Kepala Sekolah
            // 2. Disetujui oleh Deputi Pendidikan (Review Deputi)
            // 3. Disetujui & Disahkan oleh Direktur Pendidikan (Disetujui Yayasan)
            if (Auth::hasRole('kepala_sekolah') && !in_array($newStatus, ['Diajukan'], true)) {
                $this->setFlash('danger', 'Kepala Sekolah hanya dapat mengajukan RAPBS.');
                $this->redirect(Auth::baseUrl() . '/deputi/rapbs?unit_id=' . $unitId);
                return;
            }

            if (Auth::hasRole('deputi_pendidikan') && !in_array($newStatus, ['Review Deputi', 'Revisi'], true)) {
                $this->setFlash('danger', 'Deputi Pendidikan hanya dapat menyetujui (teruskan ke Direktur) atau meminta revisi.');
                $this->redirect(Auth::baseUrl() . '/deputi/rapbs?unit_id=' . $unitId);
                return;
            }

            if ($newStatus === 'Disetujui Yayasan' && $currentStatus !== 'Review Deputi') {
                $this->setFlash('danger', 'RAPBS harus disetujui terlebih dahulu oleh Deputi Pendidikan sebelum disahkan oleh Direktur Pendidikan.');
                $this->redirect(Auth::baseUrl() . '/deputi/rapbs?unit_id=' . $unitId);
                return;
            }

            $updateSql = "UPDATE rapbs_headers SET status = ?, notes = ?";
            $params = [$newStatus, $notes];

            if ($newStatus === 'Diajukan') {
                $updateSql .= ", submitted_at = NOW()";
            } elseif ($newStatus === 'Review Deputi') {
                $updateSql .= ", reviewed_by_deputi_id = ?, reviewed_at = NOW()";
                $params[] = Auth::id();
            } elseif ($newStatus === 'Disetujui Yayasan') {
                $updateSql .= ", approved_by_yayasan_id = ?, approved_at = NOW()";
                $params[] = Auth::id();
            }

            $updateSql .= " WHERE id = ?";
            $params[] = $headerId;
            Database::execute($updateSql, $params);

            $msg = match($newStatus) {
                'Diajukan'          => 'RAPBS berhasil diajukan ke Deputi Direktur Pendidikan.',
                'Review Deputi'     => 'RAPBS telah disetujui oleh Deputi Pendidikan dan diteruskan ke Direktur Pendidikan.',
                'Disetujui Yayasan' => 'RAPBS telah disetujui dan disahkan secara resmi oleh Direktur Pendidikan.',
                'Revisi'            => 'RAPBS dikembalikan ke Kepala Sekolah untuk dilakukan perbaikan / revisi.',
                default             => "Status RAPBS berhasil diperbarui menjadi {$newStatus}."
            };
            $this->setFlash('success', $msg);
        }
        $this->redirect(Auth::baseUrl() . '/deputi/rapbs?unit_id=' . $unitId);
    }

    // =========================================================================
    // 6. PENGAWASAN SDM, SUPERVISI 8 SNP, DUE DATE & BADGE PENGHARGAAN
    // =========================================================================
    public function sdmSupervisi(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        $taId = Auth::academicYearId();
        $deputiUserId = $this->resolveDeputiUserId();

        $deputiList = Database::fetchAll(
            "SELECT u.id, u.full_name, e.nama FROM users u 
             JOIN user_roles ur ON u.id = ur.user_id 
             JOIN roles r ON ur.role_id = r.id 
             LEFT JOIN employees e ON e.user_id = u.id
             WHERE r.name = 'deputi_pendidikan' AND u.is_active = 1
             ORDER BY u.id ASC"
        );

        $deputiUnitIds = self::getDeputiUnitIds($deputiUserId);
        $inUnits = !empty($deputiUnitIds) ? implode(',', $deputiUnitIds) : '0';
        $units = Database::fetchAll("SELECT * FROM units WHERE id IN ({$inUnits}) AND is_active = 1 ORDER BY id ASC");
        $selectedUnitId = (int)($_GET['unit_id'] ?? 0);

        // 1. Rekap AKFI Kepala Sekolah di Unit Binaan
        $akfiKs = Database::fetchAll(
            "SELECT e.nama, e.level_posisi, u.name as unit_name, e.unit_id
             FROM employees e
             JOIN units u ON e.unit_id = u.id
             WHERE e.unit_id IN ({$inUnits}) AND (e.level_posisi LIKE '%Kepala Sekolah%' OR e.position LIKE '%Kepala Sekolah%') AND e.status = 'Aktif'
             ORDER BY u.id ASC"
        );

        // 2. Rekap AKFI Guru di Unit Binaan
        $akfiGuruCount = Database::fetch(
            "SELECT COUNT(e.id) as total_guru
             FROM employees e 
             WHERE e.unit_id IN ({$inUnits}) AND e.status = 'Aktif' AND e.is_deleted = 0
               AND (e.level_posisi LIKE '%Guru%' OR e.position LIKE '%Guru%' OR e.level_posisi LIKE '%Wali%')"
        );

        // 3. Supervisi 8 SNP Unit Binaan (Rata-rata & Tertinggi)
        $supervisiList = Database::fetchAll(
            "SELECT s.*, u.name as unit_name, sup.nama as supervisor_name,
                    s.final_score as avg_snp_score
             FROM supervisi_sessions s
             JOIN units u ON s.unit_id = u.id
             LEFT JOIN employees sup ON s.supervisor_id = sup.id
             WHERE s.unit_id IN ({$inUnits}) AND s.academic_year_id = ?
             ORDER BY s.final_score DESC",
            [$taId]
        );

        // 4. Daftar Karyawan Penerima Badge Penghargaan (Reward Best Performance SOP 8.2.5.5)
        $badges = Database::fetchAll(
            "SELECT b.*, e.nama as emp_nama, e.level_posisi, u.name as unit_name, aw.full_name as awarded_by_name
             FROM employee_badges b
             JOIN employees e ON b.employee_id = e.id
             JOIN units u ON e.unit_id = u.id
             LEFT JOIN users aw ON b.awarded_by_user_id = aw.id
             WHERE e.unit_id IN ({$inUnits}) AND b.academic_year_id = ?
             ORDER BY b.awarded_at DESC",
            [$taId]
        );

        // Daftar pegawai untuk pilihan pemberian badge
        $candidateEmployees = Database::fetchAll(
            "SELECT e.id, e.nama, e.level_posisi, u.name as unit_name
             FROM employees e
             JOIN units u ON e.unit_id = u.id
             WHERE e.unit_id IN ({$inUnits}) AND e.status = 'Aktif' AND e.is_deleted = 0
             ORDER BY u.id ASC, e.nama ASC"
        );

        // 5. Rekap Survei Stakeholders (Orang Tua, Guru, Siswa)
        $surveyStats = Database::fetchAll(
            "SELECT sr.unit_id, u.name as unit_name, st.target_respondent,
                    COUNT(sr.id) as total_responses,
                    AVG(sr.score_pct) as avg_satisfaction
             FROM survey_responses sr
             JOIN survey_templates st ON sr.template_id = st.id
             JOIN units u ON sr.unit_id = u.id
             WHERE sr.unit_id IN ({$inUnits}) AND sr.academic_year_id = ?
             GROUP BY sr.unit_id, st.target_respondent
             ORDER BY u.id ASC",
            [$taId]
        );

        // 6. Rekap Ketepatan Laporan Bulanan Administrasi Kepala Sekolah (tgl 28)
        $monthlyUploads = Database::fetchAll(
            "SELECT au.*, u.name as unit_name, mja.title as nama_administrasi
             FROM administrasi_uploads au
             JOIN units u ON au.unit_id = u.id
             LEFT JOIN master_jenis_administrasi mja ON au.jenis_admin_id = mja.id
             WHERE au.unit_id IN ({$inUnits}) AND au.academic_year_id = ?
             ORDER BY au.uploaded_at DESC LIMIT 20",
            [$taId]
        );

        $this->view('deputi/sdm_supervisi', [
            'pageTitle'          => 'Pengawasan Mutu SDM, Supervisi 8 SNP & Reward Guru',
            'units'              => $units,
            'selectedUnitId'     => $selectedUnitId,
            'akfiKs'             => $akfiKs,
            'totalGuru'          => (int)($akfiGuruCount['total_guru'] ?? 0),
            'supervisiList'      => $supervisiList,
            'badges'             => $badges,
            'candidateEmployees' => $candidateEmployees,
            'surveyStats'        => $surveyStats,
            'monthlyUploads'     => $monthlyUploads,
            'deputiList'         => $deputiList,
            'deputiUserId'       => $deputiUserId
        ]);
    }

    public function awardBadge(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        $taId = Auth::academicYearId();
        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $title = trim($_POST['title'] ?? 'Best Performance Guru Teladan');
        $badgeType = $_POST['badge_type'] ?? 'Best Performance';
        $notes = trim($_POST['notes'] ?? '');
        $awardedAt = !empty($_POST['awarded_at']) ? $_POST['awarded_at'] : date('Y-m-d');

        if ($employeeId <= 0 || empty($title)) {
            $this->setFlash('danger', 'Pegawai dan judul penghargaan tidak boleh kosong.');
            $this->redirect(Auth::baseUrl() . '/deputi/sdm-supervisi');
            return;
        }

        Database::execute(
            "INSERT INTO employee_badges (employee_id, academic_year_id, badge_type, title, awarded_by_user_id, awarded_at, notes) 
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$employeeId, $taId, $badgeType, $title, Auth::id(), $awardedAt, $notes]
        );

        $emp = Database::fetch("SELECT user_id, nama FROM employees WHERE id = ?", [$employeeId]);
        if ($emp && !empty($emp['user_id'])) {
            Notification::send(
                (int)$emp['user_id'],
                "Selamat! Anda Mendapatkan Penghargaan: {$title}",
                "Yayasan Islam Al-Kahfi memberikan lencana kehormatan '{$title}' kepada Anda atas kinerja dan dedikasi terbaik.",
                Auth::baseUrl() . '/profile'
            );
        }

        $this->setFlash('success', 'Penghargaan / Badge kehormatan berhasil disematkan.');
        $this->redirect(Auth::baseUrl() . '/deputi/sdm-supervisi');
    }

    public function deleteBadge(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            Database::execute("DELETE FROM employee_badges WHERE id = ?", [$id]);
            $this->setFlash('success', 'Badge penghargaan berhasil dihapus.');
        }
        $this->redirect(Auth::baseUrl() . '/deputi/sdm-supervisi');
    }

    // =========================================================================
    // 7. FORM PENILAIAN & CETAK RAPOR AKFI DEPUTI (DIREKTUR PENDIDIKAN)
    // =========================================================================
    public function rapor(): void {
        $this->requireRole(['direktur_pendidikan', 'operator_yayasan', 'deputi_pendidikan']);
        self::ensureRaporIndicatorsSeeded();
        $taId = Auth::academicYearId();
        $deputiUserId = $this->resolveDeputiUserId();

        $deputiUser = Database::fetch("SELECT u.*, e.nama as emp_nama FROM users u LEFT JOIN employees e ON e.user_id = u.id WHERE u.id = ?", [$deputiUserId]);
        $deputiList = Database::fetchAll(
            "SELECT u.id, u.full_name, e.nama FROM users u 
             JOIN user_roles ur ON u.id = ur.user_id 
             JOIN roles r ON ur.role_id = r.id 
             LEFT JOIN employees e ON e.user_id = u.id
             WHERE r.name = 'deputi_pendidikan' AND u.is_active = 1"
        );

        $semester = $_GET['semester'] ?? (Database::fetch("SELECT semester FROM academic_years WHERE id = ?", [$taId])['semester'] ?? 'Genap');

        // Ambil evaluasi tersimpan jika ada
        $evaluation = Database::fetch(
            "SELECT e.*, d.full_name as deputi_name, ev.full_name as evaluator_name, yay.full_name as yayasan_name
             FROM deputi_rapor_evaluations e
             JOIN users d ON e.deputi_user_id = d.id
             LEFT JOIN users ev ON e.evaluator_user_id = ev.id
             LEFT JOIN users yay ON e.approved_by_ketua_yayasan_id = yay.id
             WHERE e.deputi_user_id = ? AND e.academic_year_id = ? AND e.semester = ?",
            [$deputiUserId, $taId, $semester]
        );

        $evalDetails = [];
        if ($evaluation) {
            $rawD = Database::fetchAll("SELECT * FROM deputi_rapor_details WHERE evaluation_id = ?", [$evaluation['id']]);
            foreach ($rawD as $rd) {
                $evalDetails[$rd['indicator_id']] = $rd;
            }
        }

        // Ambil indikator master dan bobot
        $indicators = Database::fetchAll("SELECT * FROM deputi_rapor_indicators ORDER BY area_no ASC, id ASC");
        $savedWeights = Database::fetchAll("SELECT indicator_id, weight FROM deputi_rapor_weights WHERE academic_year_id = ?", [$taId]);
        $weightMap = [];
        foreach ($savedWeights as $sw) {
            $weightMap[$sw['indicator_id']] = (float)$sw['weight'];
        }

        // Hitung skor otomatis dari sistem untuk setiap indikator
        $autoScores = self::calculateSystemMetrics($deputiUserId, $taId, $semester);

        $assignedUnitIds = self::getDeputiUnitIds($deputiUserId);
        $inAssigned = !empty($assignedUnitIds) ? implode(',', $assignedUnitIds) : '0';
        $assignedUnits = Database::fetchAll("SELECT * FROM units WHERE id IN ({$inAssigned}) AND is_active = 1 ORDER BY id ASC");

        $this->view('deputi/rapor', [
            'pageTitle'     => 'Form & Pratinjau Rapor AKFI Deputi Divisi Pendidikan',
            'deputiUser'    => $deputiUser,
            'deputiList'    => $deputiList,
            'deputiUserId'  => $deputiUserId,
            'assignedUnits' => $assignedUnits,
            'semester'      => $semester,
            'evaluation'    => $evaluation,
            'evalDetails'   => $evalDetails,
            'indicators'   => $indicators,
            'weightMap'    => $weightMap,
            'autoScores'   => $autoScores,
            'isDirektur'   => Auth::hasAnyRole(['direktur_pendidikan', 'operator_yayasan', 'pembina_yayasan'])
        ]);
    }

    public function saveEvaluation(): void {
        $this->requireRole(['direktur_pendidikan', 'operator_yayasan']);
        self::ensureRaporIndicatorsSeeded();
        $taId = Auth::academicYearId();
        $deputiUserId = (int)($_POST['deputi_user_id'] ?? 0);
        $semester = $_POST['semester'] ?? 'Genap';
        $evalDate = !empty($_POST['evaluation_date']) ? $_POST['evaluation_date'] : date('Y-m-d');
        $evaluatorNotes = trim($_POST['evaluator_notes'] ?? '');
        $status = $_POST['status'] ?? 'Draft';

        $scales = $_POST['scale'] ?? [];
        $weights = $_POST['weight'] ?? [];
        $notes = $_POST['notes'] ?? [];

        if ($deputiUserId <= 0) {
            $this->setFlash('danger', 'Deputi Pendidikan tidak valid.');
            $this->redirect(Auth::baseUrl() . '/deputi/rapor');
            return;
        }

        $indicators = Database::fetchAll("SELECT * FROM deputi_rapor_indicators ORDER BY id ASC");
        
        $finalScore = 0.0;
        $totalWeight = 0.0;

        $processedDetails = [];
        foreach ($indicators as $ind) {
            $iId = $ind['id'];
            $w = isset($weights[$iId]) ? (float)$weights[$iId] : (float)$ind['default_weight'];
            if ($w > 1.0) $w = $w / 100.0;

            $scale = isset($scales[$iId]) ? (int)$scales[$iId] : 0;
            if ($scale < 0) $scale = 0;
            if ($scale > 5) $scale = 5;

            // Capaian % = Skala / 5 * 100
            $achPct = ($scale / 5.0) * 100.0;
            // Skor Tertimbang = Bobot * (Capaian / 100)
            $weightedScore = $w * ($achPct / 100.0);

            $finalScore += $weightedScore * 100.0;
            $totalWeight += $w;

            $processedDetails[] = [
                'indicator_id'   => $iId,
                'weight'         => $w,
                'scale'          => $scale,
                'ach_pct'        => $achPct,
                'weighted_score' => $weightedScore,
                'notes'          => trim($notes[$iId] ?? '')
            ];
        }

        // Tentukan Predikat
        $predicate = 'Belum Dinilai';
        if ($finalScore <= 0.0) {
            $predicate = 'Belum Dinilai';
        } elseif ($finalScore >= 90.0) {
            $predicate = 'Sangat Baik (A)';
        } elseif ($finalScore >= 80.0) {
            $predicate = 'Baik (B)';
        } elseif ($finalScore >= 70.0) {
            $predicate = 'Cukup (C)';
        } else {
            $predicate = 'Kurang (D)';
        }

        // Simpan / update evaluation header
        $existing = Database::fetch(
            "SELECT id FROM deputi_rapor_evaluations WHERE deputi_user_id = ? AND academic_year_id = ? AND semester = ?",
            [$deputiUserId, $taId, $semester]
        );

        if ($existing) {
            $evalId = (int)$existing['id'];
            Database::execute(
                "UPDATE deputi_rapor_evaluations 
                 SET evaluator_user_id = ?, evaluation_date = ?, final_score = ?, predicate = ?, evaluator_notes = ?, status = ?, updated_at = NOW() 
                 WHERE id = ?",
                [Auth::id(), $evalDate, $finalScore, $predicate, $evaluatorNotes, $status, $evalId]
            );
            Database::execute("DELETE FROM deputi_rapor_details WHERE evaluation_id = ?", [$evalId]);
        } else {
            Database::execute(
                "INSERT INTO deputi_rapor_evaluations 
                 (deputi_user_id, evaluator_user_id, academic_year_id, semester, evaluation_date, final_score, predicate, evaluator_notes, status) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$deputiUserId, Auth::id(), $taId, $semester, $evalDate, $finalScore, $predicate, $evaluatorNotes, $status]
            );
            $evalId = (int)Database::lastInsertId();
        }

        // Simpan details
        foreach ($processedDetails as $pd) {
            Database::execute(
                "INSERT INTO deputi_rapor_details (evaluation_id, indicator_id, weight, scale_1_to_5, achievement_pct, weighted_score, notes) 
                 VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$evalId, $pd['indicator_id'], $pd['weight'], $pd['scale'], $pd['ach_pct'], $pd['weighted_score'], $pd['notes']]
            );
        }

        AuditLog::log('EVALUATE_DEPUTI', 'deputi_rapor_evaluations', $evalId, null, ['score' => $finalScore, 'predicate' => $predicate]);
        $this->setFlash('success', "Rapor Kinerja Deputi berhasil disimpan dengan Nilai Akhir: " . number_format($finalScore, 2) . " ({$predicate}).");
        $this->redirect(Auth::baseUrl() . '/deputi/rapor?deputi_id=' . $deputiUserId . '&semester=' . $semester);
    }

    /**
     * Hitung Otomatis Seluruh Metrik Sistem untuk Deputi
     */
    public static function calculateSystemMetrics(int $deputiUserId, int $taId, string $semester): array {
        $unitIds = self::getDeputiUnitIds($deputiUserId);
        $inUnits = !empty($unitIds) ? implode(',', $unitIds) : '0';

        $metrics = [];

        // 1. Kajian Pekanan (Indikator 1.2)
        $kajianCount = Database::fetch(
            "SELECT COUNT(*) as cnt FROM deputi_calendar_events 
             WHERE category = 'Kajian Pekanan' AND academic_year_id = ? AND (deputi_user_id = ? OR deputi_user_id = 0)",
            [$taId, $deputiUserId]
        );
        $kCnt = (int)($kajianCount['cnt'] ?? 0);
        if ($kCnt > 0) {
            $kajianScale = $kCnt >= 10 ? 5 : ($kCnt >= 6 ? 4 : ($kCnt >= 3 ? 3 : 2));
            $metrics['1.2'] = [
                'has_data' => true,
                'scale'    => $kajianScale,
                'ach_pct'  => round(min(100.0, ($kCnt / 10.0) * 100.0), 1),
                'label'    => 'Kajian Pekanan',
                'group'    => 'budaya_rapat',
                'source'   => 'Kalender Kerja Deputi (Kategori: Kajian Pekanan)',
                'info'     => "Tercatat {$kCnt} sesi kajian pekanan di kalender"
            ];
        } else {
            $metrics['1.2'] = [
                'has_data' => false,
                'scale'    => 0,
                'ach_pct'  => 0.0,
                'label'    => 'Kajian Pekanan',
                'group'    => 'budaya_rapat',
                'source'   => 'Kalender Kerja Deputi (Kategori: Kajian Pekanan)',
                'info'     => 'Belum ada agenda kajian pekanan di kalender'
            ];
        }

        // 2. Sosialisasi Visi Misi (Indikator 2.1)
        $sosCount = Database::fetch(
            "SELECT COUNT(*) as cnt FROM deputi_calendar_events 
             WHERE category = 'Sosialisasi Visi Misi' AND academic_year_id = ? AND (deputi_user_id = ? OR deputi_user_id = 0)",
            [$taId, $deputiUserId]
        );
        $sCnt = (int)($sosCount['cnt'] ?? 0);
        $metrics['2.1'] = [
            'has_data' => $sCnt > 0,
            'scale'    => $sCnt > 0 ? 5 : 0,
            'ach_pct'  => $sCnt > 0 ? 100.0 : 0.0,
            'label'    => 'Sosialisasi Visi & Misi',
            'group'    => 'budaya_rapat',
            'source'   => 'Kalender Kerja Deputi (Kategori: Sosialisasi Visi Misi)',
            'info'     => $sCnt > 0 ? "Terlaksana {$sCnt}x di kalender awal tahun" : 'Belum diagendakan di kalender kerja'
        ];

        // 3. Rapat Mingguan WM (Indikator 2.2)
        $wmEvents = Database::fetchAll(
            "SELECT e.id, m.realization_pct FROM deputi_calendar_events e 
             LEFT JOIN deputi_meeting_moms m ON e.id = m.event_id 
             WHERE e.category = 'Weekly Meeting' AND e.academic_year_id = ? AND (e.deputi_user_id = ? OR e.deputi_user_id = 0)",
            [$taId, $deputiUserId]
        );
        $wmCount = count($wmEvents);
        if ($wmCount > 0) {
            $wmRealSum = 0.0;
            $wmRealCnt = 0;
            foreach ($wmEvents as $w) {
                if ($w['realization_pct'] !== null) {
                    $wmRealSum += (float)$w['realization_pct'];
                    $wmRealCnt++;
                }
            }
            $wmAvgReal = $wmRealCnt > 0 ? ($wmRealSum / $wmRealCnt) : 0.0;
            $wmScale = ($wmCount >= 8 && $wmAvgReal >= 80) ? 5 : ($wmCount >= 4 ? 4 : ($wmCount >= 2 ? 3 : 2));
            $metrics['2.2'] = [
                'has_data' => true,
                'scale'    => $wmScale,
                'ach_pct'  => $wmRealCnt > 0 ? round(min(100.0, $wmAvgReal), 1) : round(min(100.0, ($wmCount / 8.0) * 100.0), 1),
                'label'    => 'Rapat Mingguan (Weekly Meeting)',
                'group'    => 'budaya_rapat',
                'source'   => 'Kalender Kerja & MoM Rapat (Weekly Meeting)',
                'info'     => "{$wmCount} Rapat Mingguan, realisasi komitmen rata-rata " . round($wmAvgReal, 1) . "%"
            ];
        } else {
            $metrics['2.2'] = [
                'has_data' => false,
                'scale'    => 0,
                'ach_pct'  => 0.0,
                'label'    => 'Rapat Mingguan (Weekly Meeting)',
                'group'    => 'budaya_rapat',
                'source'   => 'Kalender Kerja & MoM Rapat (Weekly Meeting)',
                'info'     => 'Belum ada agenda Weekly Meeting tercatat'
            ];
        }

        // 4. Monthly Review MM (Indikator 2.3)
        $mmCount = (int)(Database::fetch(
            "SELECT COUNT(*) as cnt FROM deputi_calendar_events 
             WHERE category = 'Monthly Review' AND academic_year_id = ? AND (deputi_user_id = ? OR deputi_user_id = 0)",
            [$taId, $deputiUserId]
        )['cnt'] ?? 0);
        if ($mmCount > 0) {
            $mmScale = $mmCount >= 4 ? 5 : ($mmCount >= 2 ? 4 : 3);
            $metrics['2.3'] = [
                'has_data' => true,
                'scale'    => $mmScale,
                'ach_pct'  => round(min(100.0, ($mmCount / 4.0) * 100.0), 1),
                'label'    => 'Monthly Review (MM)',
                'group'    => 'budaya_rapat',
                'source'   => 'Kalender Kerja Deputi (Kategori: Monthly Review)',
                'info'     => "{$mmCount} kali Monthly Review terjadwal"
            ];
        } else {
            $metrics['2.3'] = [
                'has_data' => false,
                'scale'    => 0,
                'ach_pct'  => 0.0,
                'label'    => 'Monthly Review (MM)',
                'group'    => 'budaya_rapat',
                'source'   => 'Kalender Kerja Deputi (Kategori: Monthly Review)',
                'info'     => 'Belum ada Monthly Review terjadwal'
            ];
        }

        // 5. Management Review MR (Indikator 2.4)
        $mrCount = (int)(Database::fetch(
            "SELECT COUNT(*) as cnt FROM deputi_calendar_events 
             WHERE category = 'Management Review' AND academic_year_id = ? AND (deputi_user_id = ? OR deputi_user_id = 0)",
            [$taId, $deputiUserId]
        )['cnt'] ?? 0);
        if ($mrCount > 0) {
            $mrScale = $mrCount >= 2 ? 5 : 4;
            $metrics['2.4'] = [
                'has_data' => true,
                'scale'    => $mrScale,
                'ach_pct'  => round(min(100.0, ($mrCount / 2.0) * 100.0), 1),
                'label'    => 'Management Review (MR)',
                'group'    => 'budaya_rapat',
                'source'   => 'Kalender Kerja Deputi (Kategori: Management Review)',
                'info'     => "{$mrCount} Management Review terlaksana"
            ];
        } else {
            $metrics['2.4'] = [
                'has_data' => false,
                'scale'    => 0,
                'ach_pct'  => 0.0,
                'label'    => 'Management Review (MR)',
                'group'    => 'budaya_rapat',
                'source'   => 'Kalender Kerja Deputi (Kategori: Management Review)',
                'info'     => 'Belum ada Management Review terlaksana'
            ];
        }

        // 6. Ketepatan Undangan & MoM 24h (Indikator 2.5)
        $momTimeliness = Database::fetch(
            "SELECT COUNT(m.id) as total_mom,
                    SUM(CASE WHEN m.is_on_time_24h = 1 THEN 1 ELSE 0 END) as on_time_mom
             FROM deputi_meeting_moms m
             JOIN deputi_calendar_events e ON m.event_id = e.id
             WHERE e.academic_year_id = ? AND (e.deputi_user_id = ? OR e.deputi_user_id = 0)",
            [$taId, $deputiUserId]
        );
        $totMom = (int)($momTimeliness['total_mom'] ?? 0);
        $ontimeMom = (int)($momTimeliness['on_time_mom'] ?? 0);
        if ($totMom > 0) {
            $momPct = round(($ontimeMom / $totMom) * 100, 1);
            $momScale = $momPct >= 90 ? 5 : ($momPct >= 80 ? 4 : ($momPct >= 65 ? 3 : ($momPct >= 45 ? 2 : 1)));
            $metrics['2.5'] = [
                'has_data' => true,
                'scale'    => $momScale,
                'ach_pct'  => $momPct,
                'label'    => 'Ketepatan Upload MoM (<=24 Jam)',
                'group'    => 'budaya_rapat',
                'source'   => 'MoM Rapat Kalender Kerja Deputi',
                'info'     => "{$ontimeMom} dari {$totMom} MoM diunggah tepat waktu ({$momPct}%)"
            ];
        } else {
            $metrics['2.5'] = [
                'has_data' => false,
                'scale'    => 0,
                'ach_pct'  => 0.0,
                'label'    => 'Ketepatan Upload MoM (<=24 Jam)',
                'group'    => 'budaya_rapat',
                'source'   => 'MoM Rapat Kalender Kerja Deputi',
                'info'     => 'Belum ada MoM rapat yang diunggah'
            ];
        }

        // 7. Evaluasi Kinerja Kepala Sekolah (Indikator 3.1) - Berdasarkan Ketepatan Waktu Administrasi KS
        self::ensureDeadlinesKsColumns();
        $ksDeadlinesCheck = Database::fetch("
            SELECT 
                COUNT(DISTINCT CONCAT(uad.unit_id, '-', uad.jenis_admin_id, '-', uad.month_num)) as total_deadlines_passed,
                COUNT(DISTINCT CASE 
                    WHEN au.id IS NOT NULL AND au.status = 'Disetujui' AND au.is_on_time = 1 
                    THEN CONCAT(uad.unit_id, '-', uad.jenis_admin_id, '-', uad.month_num) 
                    ELSE NULL 
                END) as ontime_approved
            FROM unit_administrasi_deadlines uad
            JOIN master_jenis_administrasi mja ON uad.jenis_admin_id = mja.id
            LEFT JOIN administrasi_uploads au ON au.jenis_admin_id = uad.jenis_admin_id 
                 AND au.unit_id = uad.unit_id AND au.academic_year_id = uad.academic_year_id
                 AND (au.month_num = uad.month_num OR uad.month_num = 1)
            WHERE uad.unit_id IN ({$inUnits}) AND uad.academic_year_id = ? AND mja.target_role = 'KEPALA_SEKOLAH'
              AND (
                  (uad.deadline_datetime IS NOT NULL AND uad.deadline_datetime < NOW())
                  OR (uad.deadline_date IS NOT NULL AND uad.deadline_date < CURDATE())
              )
        ", [$taId]);

        $totPassed = (int)($ksDeadlinesCheck['total_deadlines_passed'] ?? 0);
        $ontimePassed = (int)($ksDeadlinesCheck['ontime_approved'] ?? 0);

        if ($totPassed > 0) {
            $ontimeRatio = round(($ontimePassed / $totPassed) * 100, 1);
            $ksScale = $ontimeRatio >= 90 ? 5 : ($ontimeRatio >= 80 ? 4 : ($ontimeRatio >= 65 ? 3 : ($ontimeRatio >= 50 ? 2 : 1)));
            $metrics['3.1'] = [
                'has_data' => true,
                'scale'    => $ksScale,
                'ach_pct'  => $ontimeRatio,
                'label'    => 'Ketepatan Administrasi Kepala Sekolah',
                'group'    => 'sdm_ks',
                'source'   => 'Deadline & Upload Administrasi KS Unit Binaan',
                'info'     => "Ketepatan berkas KS: {$ontimeRatio}% ({$ontimePassed}/{$totPassed} dokumen jatuh tempo on-time)"
            ];
        } else {
            $allKsUploads = Database::fetch("
                SELECT 
                    COUNT(au.id) as total_up,
                    SUM(CASE WHEN au.is_on_time = 1 THEN 1 ELSE 0 END) as ontime_up
                FROM administrasi_uploads au
                JOIN master_jenis_administrasi mja ON au.jenis_admin_id = mja.id
                WHERE au.unit_id IN ({$inUnits}) AND au.academic_year_id = ? AND mja.target_role = 'KEPALA_SEKOLAH'
            ", [$taId]);
            $totUp = (int)($allKsUploads['total_up'] ?? 0);
            $onUp = (int)($allKsUploads['ontime_up'] ?? 0);
            if ($totUp > 0) {
                $ratio = round(($onUp / $totUp) * 100, 1);
                $ksScale = $ratio >= 90 ? 5 : ($ratio >= 80 ? 4 : ($ratio >= 65 ? 3 : ($ratio >= 45 ? 2 : 1)));
                $metrics['3.1'] = [
                    'has_data' => true,
                    'scale'    => $ksScale,
                    'ach_pct'  => $ratio,
                    'label'    => 'Ketepatan Administrasi Kepala Sekolah',
                    'group'    => 'sdm_ks',
                    'source'   => 'Upload Administrasi KS Unit Binaan',
                    'info'     => "Ketepatan berkas KS: {$ratio}% ({$onUp}/{$totUp} berkas tepat waktu)"
                ];
            } else {
                $metrics['3.1'] = [
                    'has_data' => false,
                    'scale'    => 0,
                    'ach_pct'  => 0.0,
                    'label'    => 'Ketepatan Administrasi Kepala Sekolah',
                    'group'    => 'sdm_ks',
                    'source'   => 'Deadline & Upload Administrasi KS Unit Binaan',
                    'info'     => 'Belum ada berkas administrasi KS yang masuk'
                ];
            }
        }

        // 8. Pengawasan Penilaian Kinerja Guru PKG (Indikator 3.2)
        $guruStats = Database::fetch(
            "SELECT COUNT(e.id) as total_guru
             FROM employees e 
             WHERE e.unit_id IN ({$inUnits}) AND e.status = 'Aktif' AND e.is_deleted = 0
               AND (e.level_posisi LIKE '%Guru%' OR e.position LIKE '%Guru%' OR e.level_posisi LIKE '%Wali%')"
        );
        $totGuru = (int)($guruStats['total_guru'] ?? 0);
        $assessedGuruRow = Database::fetch(
            "SELECT COUNT(DISTINCT aa.employee_id) as cnt
             FROM akfi_assessments aa
             JOIN employees e ON aa.employee_id = e.id
             WHERE aa.unit_id IN ({$inUnits}) AND aa.academic_year_id = ?
               AND e.status = 'Aktif' AND e.is_deleted = 0
               AND (e.level_posisi LIKE '%Guru%' OR e.position LIKE '%Guru%' OR e.level_posisi LIKE '%Wali%')",
            [$taId]
        );
        $assessedGuru = (int)($assessedGuruRow['cnt'] ?? 0);
        if ($assessedGuru > 0 && $totGuru > 0) {
            $pkgPct = round(min(100.0, ($assessedGuru / $totGuru) * 100.0), 1);
            $pkgScale = $pkgPct >= 90 ? 5 : ($pkgPct >= 75 ? 4 : ($pkgPct >= 60 ? 3 : ($pkgPct >= 40 ? 2 : 1)));
            $metrics['3.2'] = [
                'has_data' => true,
                'scale'    => $pkgScale,
                'ach_pct'  => $pkgPct,
                'label'    => 'Pengawasan Penilaian Kinerja Guru (AKFI/PKG)',
                'group'    => 'sdm_ks',
                'source'   => 'Data Pegawai & Rapor AKFI Guru Unit Binaan',
                'info'     => "{$assessedGuru} dari {$totGuru} guru memiliki rapor AKFI aktif ({$pkgPct}%)"
            ];
        } else {
            $metrics['3.2'] = [
                'has_data' => false,
                'scale'    => 0,
                'ach_pct'  => 0.0,
                'label'    => 'Pengawasan Penilaian Kinerja Guru (AKFI/PKG)',
                'group'    => 'sdm_ks',
                'source'   => 'Data Pegawai & Rapor AKFI Guru Unit Binaan',
                'info'     => "0 / {$totGuru} guru memiliki rapor AKFI TA ini"
            ];
        }

        // 9. Pelatihan SDM (Indikator 3.3)
        $trainCount = (int)(Database::fetch(
            "SELECT COUNT(*) as cnt FROM deputi_calendar_events 
             WHERE category = 'Pelatihan SDM' AND academic_year_id = ? AND (deputi_user_id = ? OR deputi_user_id = 0)",
            [$taId, $deputiUserId]
        )['cnt'] ?? 0);
        if ($trainCount > 0) {
            $trainScale = $trainCount >= 2 ? 5 : 4;
            $metrics['3.3'] = [
                'has_data' => true,
                'scale'    => $trainScale,
                'ach_pct'  => round(min(100.0, ($trainCount / 2.0) * 100.0), 1),
                'label'    => 'Pelatihan & Pembinaan SDM',
                'group'    => 'sdm_ks',
                'source'   => 'Kalender Kerja Deputi (Kategori: Pelatihan SDM)',
                'info'     => "{$trainCount} program pelatihan SDM tercatat di kalender"
            ];
        } else {
            $metrics['3.3'] = [
                'has_data' => false,
                'scale'    => 0,
                'ach_pct'  => 0.0,
                'label'    => 'Pelatihan & Pembinaan SDM',
                'group'    => 'sdm_ks',
                'source'   => 'Kalender Kerja Deputi (Kategori: Pelatihan SDM)',
                'info'     => 'Belum ada program pelatihan SDM tercatat'
            ];
        }

        // 10. Reward / Best Performance Guru (Indikator 3.4)
        $badgeCount = (int)(Database::fetch(
            "SELECT COUNT(*) as cnt FROM employee_badges b 
             JOIN employees e ON b.employee_id = e.id 
             WHERE e.unit_id IN ({$inUnits}) AND b.academic_year_id = ?",
            [$taId]
        )['cnt'] ?? 0);
        $metrics['3.4'] = [
            'has_data' => $badgeCount > 0,
            'scale'    => $badgeCount > 0 ? 5 : 0,
            'ach_pct'  => $badgeCount > 0 ? 100.0 : 0.0,
            'label'    => 'Reward / Best Performance Guru',
            'group'    => 'sdm_ks',
            'source'   => 'Badge Penghargaan SDM Unit Binaan',
            'info'     => $badgeCount > 0 ? "{$badgeCount} lencana penghargaan telah disematkan" : 'Belum ada lencana penghargaan diberikan'
        ];

        // 11. Timeplan SPMB, PGB, RAPBS (Indikator 4.1)
        $timeplanCount = (int)(Database::fetch(
            "SELECT COUNT(*) as cnt FROM deputi_calendar_events 
             WHERE category = 'Timeplan SPMB/PGB/RAPBS' AND academic_year_id = ? AND (deputi_user_id = ? OR deputi_user_id = 0)",
            [$taId, $deputiUserId]
        )['cnt'] ?? 0);
        $metrics['4.1'] = [
            'has_data' => $timeplanCount > 0,
            'scale'    => $timeplanCount > 0 ? 5 : 0,
            'ach_pct'  => $timeplanCount > 0 ? 100.0 : 0.0,
            'label'    => 'Timeplan SPMB, PGB & RAPBS',
            'group'    => 'rapbs_laporan',
            'source'   => 'Kalender Kerja Deputi (Kategori: Timeplan SPMB/PGB/RAPBS)',
            'info'     => $timeplanCount > 0 ? "{$timeplanCount} agenda timeplan tahunan terekam" : 'Belum ada agenda timeplan di kalender'
        ];

        // 12. Review & Pengawasan RAPBS (Indikator 4.2)
        $rapbsHeaders = Database::fetchAll("SELECT status FROM rapbs_headers WHERE unit_id IN ({$inUnits}) AND academic_year_id = ?", [$taId]);
        $totUnitsCnt = max(1, count($unitIds));
        $rapbsCnt = count($rapbsHeaders);
        if ($rapbsCnt > 0) {
            $rapbsCovPct = round(min(100.0, ($rapbsCnt / $totUnitsCnt) * 100.0), 1);
            $rapbsScale = $rapbsCovPct >= 90 ? 5 : ($rapbsCovPct >= 60 ? 4 : 3);
            $metrics['4.2'] = [
                'has_data' => true,
                'scale'    => $rapbsScale,
                'ach_pct'  => $rapbsCovPct,
                'label'    => 'Review & Pengawasan RAPBS Unit',
                'group'    => 'rapbs_laporan',
                'source'   => 'Dokumen RAPBS Unit Binaan',
                'info'     => "{$rapbsCnt} dari {$totUnitsCnt} unit binaan memiliki dokumen RAPBS aktif"
            ];
        } else {
            $metrics['4.2'] = [
                'has_data' => false,
                'scale'    => 0,
                'ach_pct'  => 0.0,
                'label'    => 'Review & Pengawasan RAPBS Unit',
                'group'    => 'rapbs_laporan',
                'source'   => 'Dokumen RAPBS Unit Binaan',
                'info'     => 'Belum ada dokumen RAPBS unit binaan pada TA ini'
            ];
        }

        // 13. Analisa Actual vs Anggaran RAPBS (Indikator 4.3)
        $rapbsAgg = Database::fetch(
            "SELECT COUNT(ri.id) as item_cnt,
                    COALESCE(SUM(ri.plan_amount), 0) as tot_plan,
                    COALESCE(SUM(ri.real_amount), 0) as tot_real
             FROM rapbs_items ri
             JOIN rapbs_headers rh ON ri.header_id = rh.id
             WHERE rh.unit_id IN ({$inUnits}) AND rh.academic_year_id = ?",
            [$taId]
        );
        $rapbsItemCnt = (int)($rapbsAgg['item_cnt'] ?? 0);
        $totPlan = (float)($rapbsAgg['tot_plan'] ?? 0);
        $totReal = (float)($rapbsAgg['tot_real'] ?? 0);
        if ($rapbsItemCnt > 0 && $totReal > 0) {
            $serapanPct = $totPlan > 0 ? round(min(100.0, ($totReal / $totPlan) * 100.0), 1) : 100.0;
            $realScale = $serapanPct <= 100.0 ? ($serapanPct >= 50.0 ? 5 : 4) : 3;
            $metrics['4.3'] = [
                'has_data' => true,
                'scale'    => $realScale,
                'ach_pct'  => $serapanPct,
                'label'    => 'Realisasi vs Anggaran RAPBS (501–509)',
                'group'    => 'rapbs_laporan',
                'source'   => 'Realisasi Pos RAPBS 501–509 & PO Unit Binaan',
                'info'     => "Serapan {$serapanPct}% (Rp " . number_format($totReal, 0, ',', '.') . " / Rp " . number_format($totPlan, 0, ',', '.') . ")"
            ];
        } else {
            $metrics['4.3'] = [
                'has_data' => false,
                'scale'    => 0,
                'ach_pct'  => 0.0,
                'label'    => 'Realisasi vs Anggaran RAPBS (501–509)',
                'group'    => 'rapbs_laporan',
                'source'   => 'Realisasi Pos RAPBS 501–509 & PO Unit Binaan',
                'info'     => $rapbsItemCnt > 0 ? 'Pos RAPBS tersedia, belum ada realisasi anggaran (Rp 0)' : 'Belum ada item realisasi RAPBS unit binaan'
            ];
        }

        // 14. Pengumpulan Laporan Bulanan Unit tgl 28 (Indikator 5.1)
        $uploadStats = Database::fetch(
            "SELECT COUNT(*) as total_upl,
                    SUM(CASE WHEN is_on_time = 1 THEN 1 ELSE 0 END) as on_time_upl
             FROM administrasi_uploads 
             WHERE unit_id IN ({$inUnits}) AND academic_year_id = ?",
            [$taId]
        );
        $totU = (int)($uploadStats['total_upl'] ?? 0);
        $onU = (int)($uploadStats['on_time_upl'] ?? 0);
        if ($totU > 0) {
            $uPct = round(($onU / $totU) * 100, 1);
            $uScale = $uPct >= 90 ? 5 : ($uPct >= 80 ? 4 : ($uPct >= 65 ? 3 : ($uPct >= 45 ? 2 : 1)));
            $metrics['5.1'] = [
                'has_data' => true,
                'scale'    => $uScale,
                'ach_pct'  => $uPct,
                'label'    => 'Ketepatan Laporan Bulanan Unit (<= tgl 28)',
                'group'    => 'rapbs_laporan',
                'source'   => 'Upload Administrasi & Laporan Bulanan Unit',
                'info'     => "{$onU} dari {$totU} laporan diunggah tepat waktu ({$uPct}%)"
            ];
        } else {
            $metrics['5.1'] = [
                'has_data' => false,
                'scale'    => 0,
                'ach_pct'  => 0.0,
                'label'    => 'Ketepatan Laporan Bulanan Unit (<= tgl 28)',
                'group'    => 'rapbs_laporan',
                'source'   => 'Upload Administrasi & Laporan Bulanan Unit',
                'info'     => 'Belum ada laporan bulanan unit yang diunggah'
            ];
        }

        // 15. KKM Siswa terhadap Standar KPI Deputi (Indikator 5.2 - Terintegrasi Modul Tahfidz, Tahsin, & Mapel)
        $kpiStandards = Database::fetchAll("SELECT * FROM deputi_kpi_standards WHERE unit_id IN ({$inUnits}) AND academic_year_id = ?", [$taId]);
        if (count($kpiStandards) > 0) {
            $metStandards = 0;
            $ratioSum = 0.0;
            $activeEvalCount = 0;
            $tahfidzTahsinSummary = [];

            foreach ($kpiStandards as $std) {
                $eval = self::evaluateKpiStandard($std, $taId);
                $targetPct = max(1.0, (float)($std['target_achievement_pct'] ?? 80.0));
                if ($eval['is_target']) {
                    $metStandards++;
                }
                if ($eval['total'] > 0) {
                    $activeEvalCount++;
                    $ratioSum += min(100.0, ($eval['pct'] / $targetPct) * 100.0);
                }
                $catUpper = strtoupper(trim($std['kpi_category'] ?? ''));
                if (str_contains($eval['source'] ?? '', 'Halaqah')) {
                    $tahfidzTahsinSummary[] = "{$catUpper}: {$eval['pct']}%";
                }
            }

            if ($activeEvalCount > 0) {
                $avgKpiRatio = round($ratioSum / $activeEvalCount, 1);
                $kpiScale = $avgKpiRatio >= 90 ? 5 : ($avgKpiRatio >= 75 ? 4 : ($avgKpiRatio >= 60 ? 3 : ($avgKpiRatio >= 40 ? 2 : 1)));
                $extraInfo = !empty($tahfidzTahsinSummary) ? ' (' . implode(', ', array_slice($tahfidzTahsinSummary, 0, 4)) . ')' : '';
                $metrics['5.2'] = [
                    'has_data' => true,
                    'scale'    => $kpiScale,
                    'ach_pct'  => $avgKpiRatio,
                    'label'    => 'Ketuntasan KKM & Standar KPI Mutu Siswa',
                    'group'    => 'mutu_supervisi',
                    'source'   => 'Standar KPI Mutu, Nilai Bulanan & Halaqah Tahfidz',
                    'info'     => "{$metStandards}/" . count($kpiStandards) . " standar KPI tercapai, rata-rata realisasi {$avgKpiRatio}%{$extraInfo}"
                ];
            } else {
                $metrics['5.2'] = [
                    'has_data' => false,
                    'scale'    => 0,
                    'ach_pct'  => 0.0,
                    'label'    => 'Ketuntasan KKM & Standar KPI Mutu Siswa',
                    'group'    => 'mutu_supervisi',
                    'source'   => 'Standar KPI Mutu, Nilai Bulanan & Halaqah Tahfidz',
                    'info'     => count($kpiStandards) . " standar KPI aktif, belum ada nilai siswa masuk"
                ];
            }
        } else {
            $metrics['5.2'] = [
                'has_data' => false,
                'scale'    => 0,
                'ach_pct'  => 0.0,
                'label'    => 'Ketuntasan KKM & Standar KPI Mutu Siswa',
                'group'    => 'mutu_supervisi',
                'source'   => 'Standar KPI Mutu, Nilai Bulanan & Halaqah Tahfidz',
                'info'     => 'Belum ada standar KPI mutu mapel ditetapkan'
            ];
        }

        // 16. Supervisi 8 Standar Pendidikan (Indikator 6.1)
        $supervisi = Database::fetch(
            "SELECT COUNT(*) as cnt, AVG(final_score) as avg_score 
             FROM supervisi_sessions 
             WHERE unit_id IN ({$inUnits}) AND academic_year_id = ?",
            [$taId]
        );
        $supCnt = (int)($supervisi['cnt'] ?? 0);
        if ($supCnt > 0) {
            $avgSnp = round((float)$supervisi['avg_score'], 1);
            $snpScale = $avgSnp >= 85 ? 5 : ($avgSnp >= 75 ? 4 : ($avgSnp >= 65 ? 3 : ($avgSnp >= 50 ? 2 : 1)));
            $metrics['6.1'] = [
                'has_data' => true,
                'scale'    => $snpScale,
                'ach_pct'  => round(min(100.0, $avgSnp), 1),
                'label'    => 'Supervisi 8 Standar Pendidikan (SNP)',
                'group'    => 'mutu_supervisi',
                'source'   => 'Sesi Supervisi Kelas Unit Binaan',
                'info'     => "Rata-rata skor supervisi: {$avgSnp} dari {$supCnt} sesi"
            ];
        } else {
            $metrics['6.1'] = [
                'has_data' => false,
                'scale'    => 0,
                'ach_pct'  => 0.0,
                'label'    => 'Supervisi 8 Standar Pendidikan (SNP)',
                'group'    => 'mutu_supervisi',
                'source'   => 'Sesi Supervisi Kelas Unit Binaan',
                'info'     => 'Belum ada sesi supervisi kelas tercatat'
            ];
        }

        // 17. Rekap Kepuasan Stakeholders (Indikator 6.3)
        $survey = Database::fetch(
            "SELECT COUNT(*) as cnt, AVG(score_pct) as avg_pct FROM survey_responses WHERE unit_id IN ({$inUnits}) AND academic_year_id = ?",
            [$taId]
        );
        $survCnt = (int)($survey['cnt'] ?? 0);
        if ($survCnt > 0) {
            $avgSurv = round((float)$survey['avg_pct'], 1);
            $survScale = $avgSurv >= 85 ? 5 : ($avgSurv >= 75 ? 4 : ($avgSurv >= 65 ? 3 : ($avgSurv >= 50 ? 2 : 1)));
            $metrics['6.3'] = [
                'has_data' => true,
                'scale'    => $survScale,
                'ach_pct'  => round(min(100.0, $avgSurv), 1),
                'label'    => 'Indeks Kepuasan Stakeholders',
                'group'    => 'mutu_supervisi',
                'source'   => 'Survei Kepuasan Stakeholders Unit Binaan',
                'info'     => "Indeks kepuasan: {$avgSurv}% ({$survCnt} responden)"
            ];
        } else {
            $metrics['6.3'] = [
                'has_data' => false,
                'scale'    => 0,
                'ach_pct'  => 0.0,
                'label'    => 'Indeks Kepuasan Stakeholders',
                'group'    => 'mutu_supervisi',
                'source'   => 'Survei Kepuasan Stakeholders Unit Binaan',
                'info'     => 'Belum ada respons survei stakeholders'
            ];
        }

        return $metrics;
    }

    public function printRapor(): void {
        $this->requireRole(['direktur_pendidikan', 'operator_yayasan', 'deputi_pendidikan']);
        self::ensureRaporIndicatorsSeeded();
        $taId = Auth::academicYearId();
        $deputiUserId = $this->resolveDeputiUserId();
        $semester = $_GET['semester'] ?? 'Genap';

        $deputiUser = Database::fetch("SELECT u.*, e.nama as emp_nama, e.level_posisi, e.nipy, e.signature_path as emp_sig FROM users u LEFT JOIN employees e ON e.user_id = u.id WHERE u.id = ?", [$deputiUserId]);
        $ta = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$taId]);

        $assignedUnitIds = self::getDeputiUnitIds($deputiUserId);
        $inAssigned = !empty($assignedUnitIds) ? implode(',', $assignedUnitIds) : '0';
        $assignedUnits = Database::fetchAll("SELECT * FROM units WHERE id IN ({$inAssigned}) AND is_active = 1 ORDER BY id ASC");

        $evaluation = Database::fetch(
            "SELECT e.*, d.full_name as deputi_name, ev.full_name as evaluator_name, ev_e.nama as evaluator_emp_name,
                    yay.full_name as yayasan_name, yay_e.nama as yayasan_emp_name
             FROM deputi_rapor_evaluations e
             JOIN users d ON e.deputi_user_id = d.id
             LEFT JOIN users ev ON e.evaluator_user_id = ev.id
             LEFT JOIN employees ev_e ON ev_e.user_id = ev.id
             LEFT JOIN users yay ON e.approved_by_ketua_yayasan_id = yay.id
             LEFT JOIN employees yay_e ON yay_e.user_id = yay.id
             WHERE e.deputi_user_id = ? AND e.academic_year_id = ? AND e.semester = ?",
            [$deputiUserId, $taId, $semester]
        );

        $indicators = Database::fetchAll("SELECT * FROM deputi_rapor_indicators ORDER BY area_no ASC, id ASC");
        
        $details = [];
        if ($evaluation) {
            $rawD = Database::fetchAll("SELECT * FROM deputi_rapor_details WHERE evaluation_id = ?", [$evaluation['id']]);
            foreach ($rawD as $rd) {
                $details[$rd['indicator_id']] = $rd;
            }
        }

        // Ambil tanda tangan digital Direktur dan Ketua Yayasan jika ada
        $direktur = Database::fetch(
            "SELECT u.full_name, e.nama, e.signature_path, u.signature_path as user_sig
             FROM users u 
             JOIN user_roles ur ON u.id = ur.user_id 
             JOIN roles r ON ur.role_id = r.id 
             LEFT JOIN employees e ON e.user_id = u.id 
             WHERE r.name = 'direktur_pendidikan' LIMIT 1"
        );

        $ketuaYayasan = Database::fetch(
            "SELECT u.full_name, e.nama, e.signature_path, u.signature_path as user_sig
             FROM users u 
             JOIN user_roles ur ON u.id = ur.user_id 
             JOIN roles r ON ur.role_id = r.id 
             LEFT JOIN employees e ON e.user_id = u.id 
             WHERE r.name IN ('ketua_yayasan', 'pembina_yayasan') LIMIT 1"
        );

        $this->view('deputi/print_rapor', [
            'pageTitle'     => 'Cetak Rapor Kinerja Deputi Divisi Pendidikan',
            'deputiUser'    => $deputiUser,
            'deputiUserId'  => $deputiUserId,
            'currentTa'     => $ta,
            'semester'      => $semester,
            'assignedUnits' => $assignedUnits,
            'evaluation'    => $evaluation,
            'indicators'    => $indicators,
            'details'       => $details,
            'direktur'      => $direktur,
            'ketuaYayasan'  => $ketuaYayasan,
            'isPdfMode'     => false
        ]);
    }

    /**
     * Ekspor Dokumen Rapor Kinerja Deputi Divisi Pendidikan ke format PDF (Dompdf)
     */
    public function exportRaporPdf(): void {
        $this->requireRole(['direktur_pendidikan', 'operator_yayasan', 'deputi_pendidikan', 'pembina_yayasan']);
        self::ensureRaporIndicatorsSeeded();
        $taId = Auth::academicYearId();
        $deputiUserId = $this->resolveDeputiUserId();
        $semester = $_GET['semester'] ?? 'Genap';

        $deputiUser = Database::fetch("SELECT u.*, e.nama as emp_nama, e.level_posisi, e.nipy, e.signature_path as emp_sig FROM users u LEFT JOIN employees e ON e.user_id = u.id WHERE u.id = ?", [$deputiUserId]);
        $currentTa = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$taId]);
        $taName = $currentTa['name'] ?? (date('Y') . '/' . (date('Y') + 1));

        $assignedUnitIds = self::getDeputiUnitIds($deputiUserId);
        $inAssigned = !empty($assignedUnitIds) ? implode(',', $assignedUnitIds) : '0';
        $assignedUnits = Database::fetchAll("SELECT * FROM units WHERE id IN ({$inAssigned}) AND is_active = 1 ORDER BY id ASC");

        $evaluation = Database::fetch(
            "SELECT e.*, d.full_name as deputi_name, ev.full_name as evaluator_name, ev_e.nama as evaluator_emp_name,
                    yay.full_name as yayasan_name, yay_e.nama as yayasan_emp_name
             FROM deputi_rapor_evaluations e
             JOIN users d ON e.deputi_user_id = d.id
             LEFT JOIN users ev ON e.evaluator_user_id = ev.id
             LEFT JOIN employees ev_e ON ev_e.user_id = ev.id
             LEFT JOIN users yay ON e.approved_by_ketua_yayasan_id = yay.id
             LEFT JOIN employees yay_e ON yay_e.user_id = yay.id
             WHERE e.deputi_user_id = ? AND e.academic_year_id = ? AND e.semester = ?",
            [$deputiUserId, $taId, $semester]
        );

        $indicators = Database::fetchAll("SELECT * FROM deputi_rapor_indicators ORDER BY area_no ASC, id ASC");
        $details = [];
        if ($evaluation) {
            $rawD = Database::fetchAll("SELECT * FROM deputi_rapor_details WHERE evaluation_id = ?", [$evaluation['id']]);
            foreach ($rawD as $rd) {
                $details[$rd['indicator_id']] = $rd;
            }
        }

        $direktur = Database::fetch(
            "SELECT u.full_name, e.nama, e.signature_path, u.signature_path as user_sig
             FROM users u 
             JOIN user_roles ur ON u.id = ur.user_id 
             JOIN roles r ON ur.role_id = r.id 
             LEFT JOIN employees e ON e.user_id = u.id 
             WHERE r.name = 'direktur_pendidikan' LIMIT 1"
        );

        $ketuaYayasan = Database::fetch(
            "SELECT u.full_name, e.nama, e.signature_path, u.signature_path as user_sig
             FROM users u 
             JOIN user_roles ur ON u.id = ur.user_id 
             JOIN roles r ON ur.role_id = r.id 
             LEFT JOIN employees e ON e.user_id = u.id 
             WHERE r.name IN ('ketua_yayasan', 'pembina_yayasan') LIMIT 1"
        );

        $logoBase64 = null;
        $logoPath = dirname(__DIR__, 2) . '/public/images/logo_alkahfi.png';
        if (file_exists($logoPath)) {
            $logoBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));
        }

        $isPdfMode = true;
        ob_start();
        require dirname(__DIR__, 2) . '/views/deputi/print_rapor.php';
        $html = ob_get_clean();

        $cleanName = preg_replace('/[^A-Za-z0-9_-]/', '_', $deputiUser['full_name'] ?? 'Deputi');
        $filename = "Rapor_AKFI_Deputi_{$cleanName}_Sem_{$semester}";
        \Core\ExportHelper::pdf($html, $filename, 'A4', 'portrait', true);
    }

    /**
     * Pastikan tabel unit_administrasi_deadlines memiliki kolom month_num
     * untuk mendukung instrumen bertahap (e.g. KS-11 Baseline Tahfidz 3x setahun).
     */
    public static function ensureDeadlinesKsColumns(): void {
        try {
            $cols = array_column(Database::fetchAll("SHOW COLUMNS FROM unit_administrasi_deadlines"), 'Field');
            if (!in_array('month_num', $cols, true)) {
                Database::execute("ALTER TABLE unit_administrasi_deadlines ADD COLUMN month_num INT NOT NULL DEFAULT 1 AFTER jenis_admin_id");
            }
            $indexes = Database::fetchAll("SHOW INDEXES FROM unit_administrasi_deadlines");
            $indexNames = array_unique(array_column($indexes, 'Key_name'));
            if (!in_array('idx_unit_id', $indexNames, true)) {
                Database::execute("ALTER TABLE unit_administrasi_deadlines ADD KEY idx_unit_id (unit_id)");
            }
            if (in_array('uq_unit_ta_jenis', $indexNames, true)) {
                Database::execute("ALTER TABLE unit_administrasi_deadlines DROP INDEX uq_unit_ta_jenis");
            }
            if (!in_array('uq_unit_ta_jenis_month', $indexNames, true)) {
                Database::execute("ALTER TABLE unit_administrasi_deadlines ADD UNIQUE KEY uq_unit_ta_jenis_month (unit_id, academic_year_id, jenis_admin_id, month_num)");
            }
        } catch (\Throwable $e) {
            // Abaikan jika sudah tereksekusi
        }
    }

    /**
     * Menu Pengaturan Batas Waktu (Due Date) Pengumpulan Administrasi KS
     */
    public function deadlinesKs(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        self::ensureDeadlinesKsColumns();
        $role = Auth::activeRoleName();
        $taId = Auth::academicYearId();
        $userId = Auth::id();

        if ($role === 'deputi_pendidikan') {
            $deputiUnitIds = self::getDeputiUnitIds($userId);
            if (empty($deputiUnitIds)) {
                $deputiUnitIds = [1];
            }
            $inClause = implode(',', array_map('intval', $deputiUnitIds));
            $units = Database::fetchAll("SELECT * FROM units WHERE id IN ($inClause) ORDER BY id ASC");
        } else {
            $units = Database::fetchAll("SELECT * FROM units ORDER BY id ASC");
            $deputiUnitIds = array_column($units, 'id');
        }

        $selectedUnitId = (int)($_GET['unit_id'] ?? ($units[0]['id'] ?? 1));
        if ($role === 'deputi_pendidikan' && !in_array($selectedUnitId, $deputiUnitIds, true)) {
            $selectedUnitId = (int)$deputiUnitIds[0];
        }

        $unit = Database::fetch("SELECT * FROM units WHERE id = ?", [$selectedUnitId]);
        if (!$unit) {
            $this->setFlash('danger', 'Unit sekolah tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/dashboard');
            return;
        }

        // Ambil 18 dokumen administrasi Kepala Sekolah
        $masterItems = Database::fetchAll("
            SELECT * FROM master_jenis_administrasi 
            WHERE target_role = 'KEPALA_SEKOLAH'
            ORDER BY order_num ASC
        ");

        // Ambil data deadlines yang tersimpan di unit & tahun ajaran ini
        $savedDeadlines = Database::fetchAll("
            SELECT * FROM unit_administrasi_deadlines 
            WHERE unit_id = ? AND academic_year_id = ?
        ", [$selectedUnitId, $taId]);
        $deadlinesMap = [];
        foreach ($savedDeadlines as $dl) {
            $jId = (int)$dl['jenis_admin_id'];
            $mNum = (int)($dl['month_num'] ?? 1);
            $deadlinesMap[$jId][$mNum] = $dl;
        }

        // Ambil data pengunggahan KS terkini untuk unit & tahun ajaran ini
        $ksUploads = Database::fetchAll("
            SELECT au.*, u.full_name as uploader_name
            FROM administrasi_uploads au
            LEFT JOIN users u ON au.user_id = u.id
            JOIN master_jenis_administrasi mja ON au.jenis_admin_id = mja.id
            WHERE au.unit_id = ? AND au.academic_year_id = ? AND mja.target_role = 'KEPALA_SEKOLAH'
            ORDER BY au.id DESC
        ", [$selectedUnitId, $taId]);

        $uploadsMap = [];
        foreach ($ksUploads as $up) {
            $jId = (int)$up['jenis_admin_id'];
            $mNum = (int)($up['month_num'] ?? 1);
            if (!isset($uploadsMap[$jId][$mNum])) {
                $uploadsMap[$jId][$mNum] = $up;
            }
        }

        // Hitung statistik kepatuhan dan status batas waktu
        $totalDocs = count($masterItems);
        $totalDeadlinesSet = 0;
        $totalSubmittedOnTime = 0;
        $totalLateOrOverdue = 0;
        $nowTs = time();

        foreach ($masterItems as &$item) {
            $jId = (int)$item['id'];
            $freq = $item['frequency'] ?? '1x setahun';

            if ($freq === '3x setahun') {
                $slotsDef = [
                    1 => 'Tahap 1 (Awal Tahun)',
                    2 => 'Tahap 2 (Tengah Tahun)',
                    3 => 'Tahap 3 (Akhir Tahun)'
                ];
            } elseif ($freq === '2x setahun') {
                $slotsDef = [
                    1 => 'Semester 1 (Ganjil)',
                    2 => 'Semester 2 (Genap)'
                ];
            } else {
                $slotsDef = [
                    1 => 'Batas Waktu'
                ];
            }

            $item['slots'] = [];
            foreach ($slotsDef as $slotNum => $slotLabel) {
                $dl = $deadlinesMap[$jId][$slotNum] ?? ($slotNum === 1 ? ($deadlinesMap[$jId][0] ?? null) : null);
                $up = $uploadsMap[$jId][$slotNum] ?? ($slotNum === 1 ? ($uploadsMap[$jId][0] ?? null) : null);

                $dTs = null;
                $dtVal = '';
                if (!empty($dl['deadline_datetime'])) {
                    $dTs = strtotime($dl['deadline_datetime']);
                    $dtVal = date('Y-m-d\TH:i', $dTs);
                    $totalDeadlinesSet++;
                } elseif (!empty($dl['deadline_date'])) {
                    $dTs = strtotime($dl['deadline_date'] . ' 23:59:59');
                    $dtVal = $dl['deadline_date'] . 'T23:59';
                    $totalDeadlinesSet++;
                }

                $statusBadge = 'NO_DEADLINE';
                if ($up && $up['status'] === 'Disetujui') {
                    if ($up['is_on_time'] == 1) {
                        $statusBadge = 'ON_TIME';
                        $totalSubmittedOnTime++;
                    } else {
                        $statusBadge = 'LATE_SUBMITTED';
                        $totalLateOrOverdue++;
                    }
                } elseif ($up && in_array($up['status'], ['Diajukan', 'Perlu Revisi', 'Menunggu Review'])) {
                    $statusBadge = 'PENDING_APPROVAL';
                } elseif ($dTs !== null && $nowTs > $dTs) {
                    $statusBadge = 'OVERDUE_MISSING';
                    $totalLateOrOverdue++;
                } elseif ($dTs !== null) {
                    $statusBadge = 'AWAITING_SUBMISSION';
                }

                $item['slots'][$slotNum] = [
                    'slot_num'          => $slotNum,
                    'slot_label'        => $slotLabel,
                    'due_info'          => $dl['due_info'] ?? $item['due_info'],
                    'deadline_datetime' => $dtVal,
                    'deadline_ts'       => $dTs,
                    'upload'            => $up,
                    'status_badge'      => $statusBadge
                ];
            }
        }
        unset($item);

        $this->view('deputi/deadlines_ks', [
            'pageTitle'            => 'Batas Waktu Administrasi KS - ' . $unit['name'],
            'units'                => $units,
            'selectedUnitId'       => $selectedUnitId,
            'unit'                 => $unit,
            'masterItems'          => $masterItems,
            'totalDocs'            => $totalDocs,
            'totalDeadlinesSet'    => $totalDeadlinesSet,
            'totalSubmittedOnTime' => $totalSubmittedOnTime,
            'totalLateOrOverdue'   => $totalLateOrOverdue,
            'role'                 => $role
        ]);
    }

    /**
     * Simpan Pengaturan Batas Waktu KS
     */
    public function saveKsDeadlines(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        self::ensureDeadlinesKsColumns();
        $role = Auth::activeRoleName();
        $taId = Auth::academicYearId();
        $userId = Auth::id();

        $unitId = (int)($_POST['unit_id'] ?? 0);
        if ($role === 'deputi_pendidikan') {
            $allowedUnits = self::getDeputiUnitIds($userId);
            if (!in_array($unitId, $allowedUnits, true)) {
                $this->setFlash('danger', 'Akses Ditolak: Unit ini tidak berada di bawah binaan Anda.');
                $this->redirect(Auth::baseUrl() . '/deputi/deadlines-ks');
                return;
            }
        }

        $deadlines = $_POST['deadlines'] ?? [];
        $savedCount = 0;

        foreach ($deadlines as $jenisId => $slotData) {
            $jenisId = (int)$jenisId;
            if ($jenisId <= 0 || !is_array($slotData)) continue;

            // Dukung format slot bertahap [$monthNum => [...]] maupun flat [...]
            if (isset($slotData['deadline_datetime']) || isset($slotData['due_info'])) {
                $slots = [1 => $slotData];
            } else {
                $slots = $slotData;
            }

            foreach ($slots as $monthNum => $d) {
                $monthNum = max(1, (int)$monthNum);
                $dtLocal = trim($d['deadline_datetime'] ?? '');
                $dueInfo = trim($d['due_info'] ?? '');

                $deadlineDatetime = !empty($dtLocal) ? date('Y-m-d H:i:s', strtotime($dtLocal)) : null;
                $deadlineDate = $deadlineDatetime ? substr($deadlineDatetime, 0, 10) : (!empty($d['deadline_date']) ? $d['deadline_date'] : null);

                Database::execute("
                    INSERT INTO unit_administrasi_deadlines 
                        (unit_id, academic_year_id, jenis_admin_id, month_num, due_info, deadline_date, deadline_datetime, updated_by_user_id)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                        due_info = VALUES(due_info),
                        deadline_date = VALUES(deadline_date),
                        deadline_datetime = VALUES(deadline_datetime),
                        updated_by_user_id = VALUES(updated_by_user_id)
                ", [$unitId, $taId, $jenisId, $monthNum, $dueInfo, $deadlineDate, $deadlineDatetime, $userId]);

                $savedCount++;
            }
        }

        AuditLog::log('SAVE_KS_DEADLINES', 'unit_administrasi_deadlines', $unitId, null, [
            'total_items' => $savedCount
        ]);

        $this->setFlash('success', "Batas waktu pengumpulan {$savedCount} instrumen dokumen administrasi KS berhasil disimpan.");
        $this->redirect(Auth::baseUrl() . '/deputi/deadlines-ks?unit_id=' . $unitId);
    }

    /**
     * Menu Rekap Data Supervisi Guru untuk Deputi & Direktur Pendidikan
     */
    public function rekapSupervisi(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        $role = Auth::activeRoleName();
        $taId = Auth::academicYearId();
        $userId = Auth::id();

        $isDirektur = in_array($role, ['direktur_pendidikan', 'operator_yayasan'], true);

        if ($role === 'deputi_pendidikan') {
            $allowedUnitIds = self::getDeputiUnitIds($userId);
            if (empty($allowedUnitIds)) {
                $allowedUnitIds = [1];
            }
            $inUnits = implode(',', array_map('intval', $allowedUnitIds));
            $units = Database::fetchAll("SELECT * FROM units WHERE id IN ($inUnits) ORDER BY id ASC");
        } else {
            $units = Database::fetchAll("SELECT * FROM units ORDER BY id ASC");
            $allowedUnitIds = array_column($units, 'id');
            $inUnits = !empty($allowedUnitIds) ? implode(',', array_map('intval', $allowedUnitIds)) : '0';
        }

        // Filter Parameter
        $filterUnit = (int)($_GET['unit_id'] ?? 0);
        if ($filterUnit > 0 && in_array($filterUnit, $allowedUnitIds, true)) {
            $targetUnitIds = [$filterUnit];
        } else {
            $targetUnitIds = $allowedUnitIds;
        }
        $inTarget = implode(',', array_map('intval', $targetUnitIds));

        $filterPredicate = trim($_GET['predicate'] ?? '');
        $sortOption = trim($_GET['sort'] ?? 'highest');
        $searchQuery = trim($_GET['q'] ?? '');

        // Query Detail Supervisi
        $sql = "
            SELECT ss.*, 
                   t.nama as teacher_name, t.nipy as teacher_nipy,
                   u.name as unit_name, u.code as unit_code,
                   s.nama as supervisor_name,
                   sub.name as subject_name,
                   c.name as class_name
            FROM supervisi_sessions ss
            JOIN employees t ON ss.teacher_id = t.id AND t.is_deleted = 0
            JOIN units u ON ss.unit_id = u.id
            JOIN subjects sub ON ss.subject_id = sub.id
            LEFT JOIN employees s ON ss.supervisor_id = s.id
            LEFT JOIN classes c ON ss.class_id = c.id
            WHERE ss.unit_id IN ($inTarget) AND ss.academic_year_id = ?
        ";
        $params = [$taId];

        if (!empty($filterPredicate)) {
            $sql .= " AND ss.achievement_predicate = ? ";
            $params[] = $filterPredicate;
        }

        if (!empty($searchQuery)) {
            $sql .= " AND (t.nama LIKE ? OR sub.name LIKE ? OR u.name LIKE ?) ";
            $term = "%$searchQuery%";
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        switch ($sortOption) {
            case 'lowest':
                $sql .= " ORDER BY ss.final_score ASC, t.nama ASC ";
                break;
            case 'date_desc':
                $sql .= " ORDER BY ss.session_date DESC, ss.final_score DESC ";
                break;
            case 'date_asc':
                $sql .= " ORDER BY ss.session_date ASC, ss.final_score DESC ";
                break;
            case 'name_asc':
                $sql .= " ORDER BY t.nama ASC ";
                break;
            case 'highest':
            default:
                $sql .= " ORDER BY ss.final_score DESC, t.nama ASC ";
                break;
        }

        $sessions = Database::fetchAll($sql, $params);

        // Rekap Agregasi & Rata-rata per Unit
        $unitAverages = Database::fetchAll("
            SELECT u.id as unit_id, u.name as unit_name, u.code as unit_code,
                   COUNT(ss.id) as total_sessions,
                   AVG(ss.final_score) as avg_score,
                   MAX(ss.final_score) as max_score,
                   MIN(ss.final_score) as min_score
            FROM units u
            LEFT JOIN supervisi_sessions ss ON u.id = ss.unit_id AND ss.academic_year_id = ?
            WHERE u.id IN ($inTarget)
            GROUP BY u.id, u.name, u.code
            ORDER BY avg_score DESC
        ", [$taId]);

        // Guru dengan nilai tertinggi secara keseluruhan
        $topTeacher = null;
        if (!empty($sessions)) {
            $topTeacher = $sessions[0];
            foreach ($sessions as $s) {
                if ((float)$s['final_score'] > (float)$topTeacher['final_score']) {
                    $topTeacher = $s;
                }
            }
        }

        // Hitung total rata-rata gabungan
        $totScore = 0;
        $totCount = count($sessions);
        foreach ($sessions as $s) {
            $totScore += (float)$s['final_score'];
        }
        $overallAvg = $totCount > 0 ? round($totScore / $totCount, 2) : 0.0;

        $this->view('deputi/rekap_supervisi', [
            'pageTitle'       => $isDirektur ? 'Rekap Supervisi Guru (Seluruh Unit Yayasan)' : 'Rekap Supervisi Guru (Unit Binaan)',
            'isDirektur'      => $isDirektur,
            'units'           => $units,
            'allowedUnitIds'  => $allowedUnitIds,
            'filterUnit'      => $filterUnit,
            'filterPredicate' => $filterPredicate,
            'sortOption'      => $sortOption,
            'searchQuery'     => $searchQuery,
            'sessions'        => $sessions,
            'unitAverages'    => $unitAverages,
            'topTeacher'      => $topTeacher,
            'overallAvg'      => $overallAvg,
            'totCount'        => $totCount
        ]);
    }
}