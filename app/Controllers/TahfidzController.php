<?php
// app/Controllers/TahfidzController.php
namespace App\Controllers;

use Core\Controller;
use Core\Auth;
use Core\Database;
use Core\AuditLog;
use Core\ExportHelper;
use Core\SecurityHelper;

class TahfidzController extends Controller {

    /**
     * Pastikan kolom nilai Tahfidz & Tahsin tersedia di tabel tahfidz_setoran_siswa & tahfidz_exams
     */
    public static function ensureTahsinColumns(): void {
        try {
            $chk1 = Database::fetch("SHOW COLUMNS FROM tahfidz_setoran_siswa LIKE 'tahfidz_score'");
            if (!$chk1) {
                Database::execute("ALTER TABLE tahfidz_setoran_siswa ADD COLUMN tahfidz_score DECIMAL(5,2) NULL DEFAULT NULL AFTER is_completed");
            }
            $chk2 = Database::fetch("SHOW COLUMNS FROM tahfidz_setoran_siswa LIKE 'tahsin_level'");
            if (!$chk2) {
                Database::execute("ALTER TABLE tahfidz_setoran_siswa ADD COLUMN tahsin_level VARCHAR(100) NULL DEFAULT NULL AFTER tahfidz_score");
            }
            $chk3 = Database::fetch("SHOW COLUMNS FROM tahfidz_setoran_siswa LIKE 'tahsin_score'");
            if (!$chk3) {
                Database::execute("ALTER TABLE tahfidz_setoran_siswa ADD COLUMN tahsin_score DECIMAL(5,2) NULL DEFAULT NULL AFTER tahsin_level");
            }
            $chk4 = Database::fetch("SHOW COLUMNS FROM tahfidz_exams LIKE 'tahsin_score'");
            if (!$chk4) {
                Database::execute("ALTER TABLE tahfidz_exams ADD COLUMN tahsin_score DECIMAL(5,2) NULL DEFAULT NULL AFTER score");
            }
        } catch (\Throwable $e) {}
    }

    /**
     * Pastikan kolom effective_months tersedia di tabel tahfidz_targets (default 10 bulan efektif).
     */
    public static function ensureTargetEffectiveMonthsColumn(): void {
        try {
            $chk = Database::fetch("SHOW COLUMNS FROM tahfidz_targets LIKE 'effective_months'");
            if (!$chk) {
                Database::execute("ALTER TABLE tahfidz_targets ADD COLUMN effective_months INT(11) NOT NULL DEFAULT 10 AFTER target_lines");
            }
        } catch (\Throwable $e) {}
    }

    /**
     * Pastikan kolom line_start & line_end + index performa tersedia di tahfidz_setoran_siswa.
     */
    public static function ensureMushafLineColumns(): void {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        try {
            $c1 = Database::fetch("SHOW COLUMNS FROM tahfidz_setoran_siswa LIKE 'line_start'");
            if (!$c1) {
                Database::execute("ALTER TABLE tahfidz_setoran_siswa ADD COLUMN line_start TINYINT NULL AFTER page_start");
            }
            $c2 = Database::fetch("SHOW COLUMNS FROM tahfidz_setoran_siswa LIKE 'line_end'");
            if (!$c2) {
                Database::execute("ALTER TABLE tahfidz_setoran_siswa ADD COLUMN line_end TINYINT NULL AFTER page_end");
            }
        } catch (\Throwable $e) {}
    }

    /**
     * Resolusi target baris tahunan & bulanan berdasarkan nama kelas dan unit.
     */
    public static function resolveMonthlyTargetLinesForClassName(string $className, int $unitId, int $taId): array {
        self::ensureTargetEffectiveMonthsColumn();
        $targets = Database::fetchAll(
            "SELECT grade_or_employee_id, target_lines, effective_months
             FROM tahfidz_targets
             WHERE academic_year_id = ? AND target_for = 'Siswa' AND unit_id = ?",
            [$taId, $unitId]
        );
        $byCode = [];
        foreach ($targets as $t) {
            $byCode[strtoupper(trim((string)$t['grade_or_employee_id']))] = $t;
        }

        $cn = strtoupper(trim($className));
        $candidateCode = '';
        if ($cn !== '') {
            if (preg_match('/\bKB\b/i', $cn) || str_contains($cn, 'KELOMPOK BERMAIN')) {
                $candidateCode = 'KB';
            } elseif (preg_match('/\bTK\s*A\b/i', $cn)) {
                $candidateCode = 'TK A';
            } elseif (preg_match('/\bTK\s*B\b/i', $cn)) {
                $candidateCode = 'TK B';
            } elseif (preg_match('/\b(10|11|12|X|XI|XII)\b/i', $cn, $m)) {
                $rom = ['X' => 10, 'XI' => 11, 'XII' => 12];
                $num = $rom[strtoupper($m[1])] ?? (int)$m[1];
                $candidateCode = 'SMA ' . $num;
            } elseif (preg_match('/\b([7-9]|VII|VIII|IX)\b/i', $cn, $m)) {
                $rom = ['VII' => 7, 'VIII' => 8, 'IX' => 9];
                $num = $rom[strtoupper($m[1])] ?? (int)$m[1];
                $candidateCode = 'SMP ' . $num;
            } elseif (preg_match('/\b([1-6]|I|II|III|IV|V|VI)\b/i', $cn, $m)) {
                $rom = ['I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'V' => 5, 'VI' => 6];
                $num = $rom[strtoupper($m[1])] ?? (int)$m[1];
                $candidateCode = 'SD ' . $num;
            } elseif (preg_match('/(\d+)/', $cn, $m)) {
                $num = (int)$m[1];
                if ($num >= 10 && $num <= 12) {
                    $candidateCode = 'SMA ' . $num;
                } elseif ($num >= 7 && $num <= 9) {
                    $candidateCode = 'SMP ' . $num;
                } elseif ($num >= 1 && $num <= 6) {
                    $candidateCode = 'SD ' . $num;
                }
            }
        }

        $matched = ($candidateCode !== '' && isset($byCode[$candidateCode])) ? $byCode[$candidateCode] : null;
        if (!$matched && !empty($targets)) {
            $matched = $targets[0];
            $candidateCode = (string)$matched['grade_or_employee_id'];
        }

        if ($matched) {
            $annual = max(1, (int)$matched['target_lines']);
            $months = max(1, min(12, (int)($matched['effective_months'] ?? 10)));
            return [
                'annual_lines'     => $annual,
                'effective_months' => $months,
                'monthly_lines'    => round($annual / $months, 2),
                'grade_code'       => (string)($matched['grade_or_employee_id'] ?? $candidateCode)
            ];
        }

        // Fallback default jenjang apabila koordinator belum menyimpan tahfidz_targets
        $defaultAnnual = 300;
        if (str_starts_with($candidateCode, 'KB')) {
            $defaultAnnual = 50;
        } elseif (str_starts_with($candidateCode, 'TK')) {
            $defaultAnnual = 100;
        } elseif (str_starts_with($candidateCode, 'SMP')) {
            $defaultAnnual = 450;
        } elseif (str_starts_with($candidateCode, 'SMA')) {
            $defaultAnnual = 600;
        } elseif ($unitId === 1) {
            $defaultAnnual = 50;
        } elseif ($unitId === 2) {
            $defaultAnnual = 100;
        } elseif ($unitId === 4) {
            $defaultAnnual = 450;
        } elseif ($unitId === 5) {
            $defaultAnnual = 600;
        }

        return [
            'annual_lines'     => $defaultAnnual,
            'effective_months' => 10,
            'monthly_lines'    => round($defaultAnnual / 10, 2),
            'grade_code'       => $candidateCode !== '' ? $candidateCode : 'DEFAULT'
        ];
    }

    /**
     * Resolusi target baris bulanan untuk seorang santri berdasarkan kelas aktifnya.
     */
    public static function resolveMonthlyTargetLinesForStudent(int $studentId, int $unitId, int $taId): array {
        $cls = Database::fetch(
            "SELECT c.name, c.unit_id
             FROM class_students cs
             JOIN classes c ON cs.class_id = c.id
             WHERE cs.student_id = ? AND cs.status = 'Aktif'
             ORDER BY (cs.academic_year_id = ?) DESC, cs.id DESC
             LIMIT 1",
            [$studentId, $taId]
        );
        $className = (string)($cls['name'] ?? '');
        $effectiveUnitId = !empty($cls['unit_id']) ? (int)$cls['unit_id'] : $unitId;
        if ($effectiveUnitId <= 0) {
            $st = Database::fetch("SELECT unit_id FROM students WHERE id = ?", [$studentId]);
            $effectiveUnitId = (int)($st['unit_id'] ?? 3);
        }
        return self::resolveMonthlyTargetLinesForClassName($className, $effectiveUnitId, $taId);
    }

    /**
     * Rumus A (Proporsional Langsung):
     * Nilai Tahfidz = min(100, round((baris / target_bulanan) * 100, 1))
     */
    public static function calculateTahfidzScoreRumusA(float $linesCount, float $monthlyTargetLines): float {
        if ($monthlyTargetLines <= 0) {
            return 0.0;
        }
        $score = ($linesCount / $monthlyTargetLines) * 100.0;
        return round(max(0.0, min(100.0, $score)), 1);
    }

    /**
     * Hitung ulang & sinkronkan nilai Tahfidz (Rumus A terkunci) untuk seluruh setoran santri pada bulan tertentu.
     */
    public static function recalculateStudentMonthlyTahfidzScores(int $studentId, int $unitId, int $taId, int $monthNum): array {
        $target = self::resolveMonthlyTargetLinesForStudent($studentId, $unitId, $taId);
        $row = Database::fetch(
            "SELECT COALESCE(SUM(lines_count), 0) AS total_lines
             FROM tahfidz_setoran_siswa
             WHERE student_id = ? AND academic_year_id = ? AND month_num = ?",
            [$studentId, $taId, $monthNum]
        );
        $totalLines = (float)($row['total_lines'] ?? 0);
        $monthlyTarget = (float)$target['monthly_lines'];
        $score = self::calculateTahfidzScoreRumusA($totalLines, $monthlyTarget);
        $isCompleted = ($monthlyTarget > 0 && $totalLines >= $monthlyTarget) ? 1 : 0;

        Database::execute(
            "UPDATE tahfidz_setoran_siswa
             SET tahfidz_score = ?, is_completed = ?
             WHERE student_id = ? AND academic_year_id = ? AND month_num = ?",
            [$score, $isCompleted, $studentId, $taId, $monthNum]
        );

        return [
            'total_lines'    => (int)$totalLines,
            'monthly_target' => $monthlyTarget,
            'tahfidz_score'  => $score,
            'is_completed'   => $isCompleted,
            'grade_code'     => $target['grade_code']
        ];
    }

    // --- 1. SETORAN BULANAN SISWA (GURU TAHFIDZ) ---
    public function setoranSiswa(): void {
        $this->requireRole(['guru_tahfidz', 'koor_tahfidz']);
        self::ensureTahsinColumns();
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();

        // Cari halaqah yang diampu guru saat ini (ketat menggunakan employees.id agar bebas bentrok ID)
        $empId = (int)(Auth::employeeId() ?? 0);
        $activeRole = Auth::activeRoleName();

        if ($activeRole === 'guru_tahfidz') {
            $halaqahList = ($empId > 0)
                ? Database::fetchAll(
                    "SELECT * FROM tahfidz_halaqah
                     WHERE unit_id = ? AND academic_year_id = ? AND type = 'Siswa'
                       AND tutor_employee_id = ?
                     ORDER BY name ASC",
                    [$unitId, $taId, $empId]
                )
                : [];
            $currentHalaqah = $halaqahList[0] ?? null;
        } else {
            $halaqahList = Database::fetchAll("SELECT * FROM tahfidz_halaqah WHERE unit_id = ? AND academic_year_id = ? AND type = 'Siswa' ORDER BY name ASC", [$unitId, $taId]);
            $currentHalaqah = ($empId > 0)
                ? (Database::fetch(
                    "SELECT * FROM tahfidz_halaqah
                     WHERE unit_id = ? AND academic_year_id = ? AND type = 'Siswa'
                       AND tutor_employee_id = ?
                     LIMIT 1",
                    [$unitId, $taId, $empId]
                ) ?: ($halaqahList[0] ?? null))
                : ($halaqahList[0] ?? null);
        }

        $students = [];
        $setoranLogs = [];
        $studentTargets = [];
        if ($currentHalaqah) {
            $students = Database::fetchAll(
                "SELECT s.*, c.name as class_name FROM tahfidz_halaqah_members m 
                 JOIN students s ON m.student_id = s.id 
                 LEFT JOIN class_students cs ON s.id = cs.student_id AND cs.status = 'Aktif' 
                 LEFT JOIN classes c ON cs.class_id = c.id 
                 WHERE m.halaqah_id = ? ORDER BY s.nama ASC",
                [$currentHalaqah['id']]
            );

            $setoranLogs = Database::fetchAll(
                "SELECT ss.*, s.nama as student_name, s.nis, s1.name_id as surah_start_name, s2.name_id as surah_end_name,
                        s1.verses_count as surah_start_verses, s2.verses_count as surah_end_verses 
                 FROM tahfidz_setoran_siswa ss 
                 JOIN students s ON ss.student_id = s.id 
                 JOIN mushaf_surahs s1 ON ss.surah_start = s1.surah_number 
                 JOIN mushaf_surahs s2 ON ss.surah_end = s2.surah_number 
                 WHERE ss.halaqah_id = ? AND ss.academic_year_id = ? 
                 ORDER BY ss.id DESC",
                [$currentHalaqah['id'], $taId]
            );

            $monthlyRows = Database::fetchAll(
                "SELECT student_id, month_num, COALESCE(SUM(lines_count), 0) AS sum_lines
                 FROM tahfidz_setoran_siswa
                 WHERE academic_year_id = ? AND halaqah_id = ?
                 GROUP BY student_id, month_num",
                [$taId, $currentHalaqah['id']]
            );
            $linesByStudentMonth = [];
            foreach ($monthlyRows as $mr) {
                $linesByStudentMonth[(int)$mr['student_id']][(int)$mr['month_num']] = (int)$mr['sum_lines'];
            }

            foreach ($students as $st) {
                $sid = (int)$st['id'];
                $targetInfo = self::resolveMonthlyTargetLinesForClassName((string)($st['class_name'] ?? ''), (int)$unitId, (int)$taId);
                $studentTargets[$sid] = [
                    'annual_lines'             => $targetInfo['annual_lines'],
                    'effective_months'         => $targetInfo['effective_months'],
                    'monthly_lines'            => $targetInfo['monthly_lines'],
                    'grade_code'               => $targetInfo['grade_code'],
                    'existing_lines_by_month'  => $linesByStudentMonth[$sid] ?? []
                ];
            }
        }

        $surahs = Database::fetchAll("SELECT * FROM mushaf_surahs ORDER BY surah_number ASC");

        $this->view('tahfidz/setoran_siswa', [
            'pageTitle'      => 'Input Setoran Hafalan & Tahsin Santri (Kalkulator Madinah)',
            'currentHalaqah' => $currentHalaqah,
            'halaqahList'    => $halaqahList,
            'students'       => $students,
            'setoranLogs'    => $setoranLogs,
            'surahs'         => $surahs,
            'studentTargets' => $studentTargets
        ]);
    }

    public function saveSetoranSiswa(): void {
        $this->requireRole(['guru_tahfidz', 'koor_tahfidz']);
        self::ensureTahsinColumns();
        self::ensureMushafLineColumns();
        $halaqahId = (int)($_POST['halaqah_id'] ?? 0);
        $studentId = (int)($_POST['student_id'] ?? 0);
        $monthNum = (int)($_POST['month_num'] ?? date('n'));
        $studentType = $_POST['student_type'] ?? 'MHML';
        $surahStart = (int)($_POST['surah_start'] ?? 114);
        $ayahStart = (int)($_POST['ayah_start'] ?? 1);
        $surahEnd = (int)($_POST['surah_end'] ?? 114);
        $ayahEnd = (int)($_POST['ayah_end'] ?? 6);
        $tutorNotes = trim($_POST['tutor_notes'] ?? '');
        $isExamPrep = !empty($_POST['is_exam_prep']) ? 1 : 0;
        $examJuz = !empty($_POST['exam_juz']) ? (int)$_POST['exam_juz'] : null;

        $tahsinLevel = trim($_POST['tahsin_level'] ?? 'Al-Qur\'an Tartil');
        $rawTahfidzScore = $_POST['tahfidz_score'] ?? '';
        $rawTahsinScore = $_POST['tahsin_score'] ?? '';

        $taId = Auth::academicYearId();
        $userId = Auth::id();

        // Validasi dan batasi ayat maksimal sesuai surah
        $s1 = Database::fetch("SELECT start_page, end_page, verses_count FROM mushaf_surahs WHERE surah_number = ?", [$surahStart]);
        $s2 = Database::fetch("SELECT start_page, end_page, verses_count FROM mushaf_surahs WHERE surah_number = ?", [$surahEnd]);

        $maxVerses1 = (int)($s1['verses_count'] ?? 1);
        $maxVerses2 = (int)($s2['verses_count'] ?? 1);
        $ayahStart = max(1, min($ayahStart, $maxVerses1));
        $ayahEnd = max(1, min($ayahEnd, $maxVerses2));

        $reqPageStart = (int)($_POST['page_start'] ?? 0);
        $reqPageEnd = (int)($_POST['page_end'] ?? 0);
        $pageStart = ($reqPageStart >= 1 && $reqPageStart <= 604) ? $reqPageStart : (int)($s1['start_page'] ?? 604);
        $pageEnd = ($reqPageEnd >= 1 && $reqPageEnd <= 604) ? $reqPageEnd : (int)($s2['end_page'] ?? 604);
        if ($pageEnd < $pageStart) {
            $tmp = $pageStart; $pageStart = $pageEnd; $pageEnd = $tmp;
        }

        $reqLineStart = (int)($_POST['line_start'] ?? 0);
        $reqLineEnd = (int)($_POST['line_end'] ?? 0);
        $lineStart = ($reqLineStart >= 1 && $reqLineStart <= 15) ? $reqLineStart : null;
        $lineEnd = ($reqLineEnd >= 1 && $reqLineEnd <= 15) ? $reqLineEnd : null;

        $pagesCount = max(1, ($pageEnd - $pageStart + 1));
        $manualLines = (int)($_POST['lines_count'] ?? 0);
        $linesCount = $manualLines > 0 ? $manualLines : ($pagesCount * 15);
        $unitId = (int)Auth::unitId();

        // Kunci murni server-side: nilai Tahfidz dihitung dengan Rumus A setelah INSERT (akumulasi bulanan)
        $tahsinScore = ($rawTahsinScore !== '' && $rawTahsinScore !== null)
            ? max(0.0, min(100.0, (float)$rawTahsinScore))
            : null;

        Database::execute(
            "INSERT INTO tahfidz_setoran_siswa 
                (halaqah_id, student_id, academic_year_id, month_num, student_type, surah_start, ayah_start, page_start, line_start, surah_end, ayah_end, page_end, line_end, lines_count, is_completed, tahfidz_score, tahsin_level, tahsin_score, is_exam_prep, exam_juz, tutor_notes, created_by_user_id) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, ?, ?, ?)",
            [$halaqahId, $studentId, $taId, $monthNum, $studentType, $surahStart, $ayahStart, $pageStart, $lineStart, $surahEnd, $ayahEnd, $pageEnd, $lineEnd, $linesCount, $tahsinLevel, $tahsinScore, $isExamPrep, $examJuz, $tutorNotes, $userId]
        );

        $setoranId = Database::lastInsertId();
        $recalc = self::recalculateStudentMonthlyTahfidzScores($studentId, $unitId, (int)$taId, $monthNum);
        $tahfidzScore = $recalc['tahfidz_score'];
        $isCompleted = $recalc['is_completed'];

        // Jika persiapan ujian, otomatis buat antrean ujian untuk Tutor Siswa!
        if ($isExamPrep && $examJuz) {
            Database::execute(
                "INSERT INTO tahfidz_exams (student_id, unit_id, academic_year_id, proposed_by_tutor_id, juz_number, status, notes) 
                 VALUES (?, ?, ?, ?, ?, 'Menunggu', ?)",
                [$studentId, $unitId, $taId, $userId, $examJuz, $tutorNotes]
            );
        }

        AuditLog::log('SAVE_SETORAN_SISWA', 'tahfidz_setoran_siswa', $setoranId, null, [
            'lines' => $linesCount,
            'monthly_total_lines' => $recalc['total_lines'],
            'monthly_target' => $recalc['monthly_target'],
            'is_completed' => $isCompleted,
            'tahfidz_score' => $tahfidzScore,
            'tahsin_score' => $tahsinScore,
            'tahsin_level' => $tahsinLevel
        ]);
        $tahsinLabel = $tahsinScore !== null ? $tahsinScore : '-';
        $this->setFlash('success', "Setoran santri disimpan (+{$linesCount} baris | Total bulan ini: {$recalc['total_lines']}/{$recalc['monthly_target']} baris | Tahfidz Rumus A: {$tahfidzScore} | Tahsin: {$tahsinLabel}).");
        $this->redirect(Auth::baseUrl() . '/tahfidz/setoran-siswa');
    }

    public function updateSetoranSiswa(): void {
        $this->requireRole(['guru_tahfidz', 'koor_tahfidz']);
        self::ensureTahsinColumns();
        self::ensureMushafLineColumns();
        $id = (int)($_POST['id'] ?? 0);
        $studentId = (int)($_POST['student_id'] ?? 0);
        $monthNum = (int)($_POST['month_num'] ?? date('n'));
        $studentType = $_POST['student_type'] ?? 'MHML';
        $surahStart = (int)($_POST['surah_start'] ?? 114);
        $ayahStart = (int)($_POST['ayah_start'] ?? 1);
        $surahEnd = (int)($_POST['surah_end'] ?? 114);
        $ayahEnd = (int)($_POST['ayah_end'] ?? 6);
        $tutorNotes = trim($_POST['tutor_notes'] ?? '');
        $tahsinLevel = trim($_POST['tahsin_level'] ?? 'Al-Qur\'an Tartil');
        $rawTahfidzScore = $_POST['tahfidz_score'] ?? '';
        $rawTahsinScore = $_POST['tahsin_score'] ?? '';

        $old = Database::fetch("SELECT * FROM tahfidz_setoran_siswa WHERE id = ?", [$id]);
        if (!$old) {
            $this->setFlash('error', 'Catatan setoran tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/tahfidz/setoran-siswa');
            return;
        }
        $this->assertStudentAccess((int)$old['student_id']);

        // Validasi dan batasi ayat maksimal sesuai surah
        $s1 = Database::fetch("SELECT start_page, end_page, verses_count FROM mushaf_surahs WHERE surah_number = ?", [$surahStart]);
        $s2 = Database::fetch("SELECT start_page, end_page, verses_count FROM mushaf_surahs WHERE surah_number = ?", [$surahEnd]);

        $maxVerses1 = (int)($s1['verses_count'] ?? 1);
        $maxVerses2 = (int)($s2['verses_count'] ?? 1);
        $ayahStart = max(1, min($ayahStart, $maxVerses1));
        $ayahEnd = max(1, min($ayahEnd, $maxVerses2));

        $reqPageStart = (int)($_POST['page_start'] ?? 0);
        $reqPageEnd = (int)($_POST['page_end'] ?? 0);
        $pageStart = ($reqPageStart >= 1 && $reqPageStart <= 604) ? $reqPageStart : (int)($s1['start_page'] ?? 604);
        $pageEnd = ($reqPageEnd >= 1 && $reqPageEnd <= 604) ? $reqPageEnd : (int)($s2['end_page'] ?? 604);
        if ($pageEnd < $pageStart) {
            $tmp = $pageStart; $pageStart = $pageEnd; $pageEnd = $tmp;
        }

        $reqLineStart = (int)($_POST['line_start'] ?? 0);
        $reqLineEnd = (int)($_POST['line_end'] ?? 0);
        $lineStart = ($reqLineStart >= 1 && $reqLineStart <= 15) ? $reqLineStart : null;
        $lineEnd = ($reqLineEnd >= 1 && $reqLineEnd <= 15) ? $reqLineEnd : null;

        $pagesCount = max(1, ($pageEnd - $pageStart + 1));
        $manualLines = (int)($_POST['lines_count'] ?? 0);
        $linesCount = $manualLines > 0 ? $manualLines : ($pagesCount * 15);
        $unitId = (int)Auth::unitId();

        $tahsinScore = ($rawTahsinScore !== '' && $rawTahsinScore !== null)
            ? max(0.0, min(100.0, (float)$rawTahsinScore))
            : null;

        Database::execute(
            "UPDATE tahfidz_setoran_siswa SET 
                student_id = ?, month_num = ?, student_type = ?, 
                surah_start = ?, ayah_start = ?, page_start = ?, line_start = ?, 
                surah_end = ?, ayah_end = ?, page_end = ?, line_end = ?, 
                lines_count = ?, 
                tahsin_level = ?, tahsin_score = ?, 
                tutor_notes = ? 
             WHERE id = ?",
            [$studentId, $monthNum, $studentType, $surahStart, $ayahStart, $pageStart, $lineStart, $surahEnd, $ayahEnd, $pageEnd, $lineEnd, $linesCount, $tahsinLevel, $tahsinScore, $tutorNotes, $id]
        );

        // Hitung ulang kombinasi baru & kombinasi lama jika siswa/bulan berubah
        $taId = (int)$old['academic_year_id'];
        if ((int)$old['student_id'] !== $studentId || (int)$old['month_num'] !== $monthNum) {
            self::recalculateStudentMonthlyTahfidzScores((int)$old['student_id'], $unitId, $taId, (int)$old['month_num']);
        }
        $recalc = self::recalculateStudentMonthlyTahfidzScores($studentId, $unitId, $taId, $monthNum);
        $tahfidzScore = $recalc['tahfidz_score'];

        AuditLog::log('UPDATE_SETORAN_SISWA', 'tahfidz_setoran_siswa', $id, $old, [
            'lines' => $linesCount,
            'monthly_total_lines' => $recalc['total_lines'],
            'tahfidz_score' => $tahfidzScore,
            'tahsin_score' => $tahsinScore,
            'tahsin_level' => $tahsinLevel
        ]);
        $tahsinLabel = $tahsinScore !== null ? $tahsinScore : '-';
        $this->setFlash('success', "Catatan setoran diperbarui ({$linesCount} baris | Total bulan ini: {$recalc['total_lines']}/{$recalc['monthly_target']} baris | Tahfidz Rumus A: {$tahfidzScore} | Tahsin: {$tahsinLabel}).");
        $this->redirect(Auth::baseUrl() . '/tahfidz/setoran-siswa');
    }

    public function deleteSetoranSiswa(): void {
        $this->requireRole(['guru_tahfidz', 'koor_tahfidz']);
        $id = (int)($_POST['id'] ?? 0);

        $old = Database::fetch("SELECT * FROM tahfidz_setoran_siswa WHERE id = ?", [$id]);
        if (!$old) {
            $this->setFlash('error', 'Catatan setoran tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/tahfidz/setoran-siswa');
            return;
        }
        $this->assertStudentAccess((int)$old['student_id']);

        Database::execute("DELETE FROM tahfidz_setoran_siswa WHERE id = ?", [$id]);
        self::recalculateStudentMonthlyTahfidzScores((int)$old['student_id'], (int)Auth::unitId(), (int)$old['academic_year_id'], (int)$old['month_num']);
        AuditLog::log('DELETE_SETORAN_SISWA', 'tahfidz_setoran_siswa', $id, $old, null);
        $this->setFlash('success', 'Catatan riwayat setoran santri berhasil dihapus.');
        $this->redirect(Auth::baseUrl() . '/tahfidz/setoran-siswa');
    }

    // --- 2. PENGAJUAN UJIAN TAHFIDZ OLEH GURU TAHFIDZ ---
    public function ajukanUjianForm(): void {
        $this->requireRole(['guru_tahfidz', 'tutor_siswa', 'koor_tahfidz', 'walas', 'kepala_sekolah']);
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();
        $activeRole = Auth::activeRoleName();

        // Cari data pegawai guru ini (aktif, tidak terhapus)
        $empId = (int)(Auth::employeeId() ?? 0);

        // Ambil halaqah santri yang diampu guru ini pada unit & tahun ajaran aktif (type = 'Siswa', ketat via employees.id)
        $myHalaqahs = ($empId > 0)
            ? Database::fetchAll(
                "SELECT * FROM tahfidz_halaqah
                 WHERE unit_id = ? AND academic_year_id = ? AND type = 'Siswa'
                   AND tutor_employee_id = ?
                 ORDER BY name ASC",
                [$unitId, $taId, $empId]
            )
            : [];
        $myHalaqahIds = array_column($myHalaqahs, 'id');

        // Batasi hanya halaqah ustadz bersangkutan jika login sebagai guru_tahfidz atau non-koor/pimpinan
        $isGuruTahfidz = ($activeRole === 'guru_tahfidz' || !Auth::hasAnyRole(['koor_tahfidz', 'kepala_sekolah', 'operator_sekolah', 'operator_yayasan']));

        if ($isGuruTahfidz) {
            // HANYA santri yang terdaftar di kelompok halaqah ustadz ini
            if (!empty($myHalaqahIds)) {
                $inClause = implode(',', array_fill(0, count($myHalaqahIds), '?'));
                $students = Database::fetchAll(
                    "SELECT DISTINCT s.id, s.nama, s.nis, c.name as class_name, h.name as halaqah_name 
                     FROM tahfidz_halaqah_members hm 
                     JOIN tahfidz_halaqah h ON hm.halaqah_id = h.id 
                     JOIN students s ON hm.student_id = s.id 
                     LEFT JOIN class_students cs ON s.id = cs.student_id AND cs.status = 'Aktif' 
                     LEFT JOIN classes c ON cs.class_id = c.id 
                     WHERE hm.halaqah_id IN ($inClause) AND s.status = 'Aktif' 
                     ORDER BY s.nama ASC",
                    $myHalaqahIds
                );

                // Riwayat pengajuan ujian: HANYA santri dari halaqah ustadz ini
                $exams = Database::fetchAll(
                    "SELECT te.*, s.nama as student_name, s.nis, u.name as unit_name, prop.full_name as proposer_name, exm.nama as examiner_name, h.name as halaqah_name 
                     FROM tahfidz_exams te 
                     JOIN students s ON te.student_id = s.id 
                     JOIN units u ON te.unit_id = u.id 
                     JOIN users prop ON te.proposed_by_tutor_id = prop.id 
                     LEFT JOIN employees exm ON te.examiner_id = exm.id 
                     JOIN tahfidz_halaqah_members hm ON s.id = hm.student_id 
                     JOIN tahfidz_halaqah h ON hm.halaqah_id = h.id 
                     WHERE te.unit_id = ? AND te.academic_year_id = ? 
                       AND hm.halaqah_id IN ($inClause) 
                     GROUP BY te.id 
                     ORDER BY te.id DESC",
                    array_merge([$unitId, $taId], $myHalaqahIds)
                );
            } else {
                $students = [];
                $exams = [];
            }
        } else {
            // Koordinator Tahfidz / Kepala Sekolah dapat memantau seluruh santri unit
            $students = Database::fetchAll(
                "SELECT s.id, s.nama, s.nis, c.name as class_name, h.name as halaqah_name 
                 FROM students s 
                 LEFT JOIN class_students cs ON s.id = cs.student_id AND cs.status = 'Aktif' 
                 LEFT JOIN classes c ON cs.class_id = c.id 
                 LEFT JOIN tahfidz_halaqah_members hm ON s.id = hm.student_id 
                 LEFT JOIN tahfidz_halaqah h ON hm.halaqah_id = h.id AND h.academic_year_id = ? 
                 WHERE s.unit_id = ? AND s.status = 'Aktif' 
                 ORDER BY s.nama ASC",
                [$taId, $unitId]
            );

            $exams = Database::fetchAll(
                "SELECT te.*, s.nama as student_name, s.nis, u.name as unit_name, prop.full_name as proposer_name, exm.nama as examiner_name, h.name as halaqah_name 
                 FROM tahfidz_exams te 
                 JOIN students s ON te.student_id = s.id 
                 JOIN units u ON te.unit_id = u.id 
                 JOIN users prop ON te.proposed_by_tutor_id = prop.id 
                 LEFT JOIN employees exm ON te.examiner_id = exm.id 
                 LEFT JOIN tahfidz_halaqah_members hm ON s.id = hm.student_id 
                 LEFT JOIN tahfidz_halaqah h ON hm.halaqah_id = h.id AND h.academic_year_id = te.academic_year_id 
                 WHERE te.unit_id = ? AND te.academic_year_id = ? 
                 GROUP BY te.id 
                 ORDER BY te.id DESC",
                [$unitId, $taId]
            );
        }

        $this->view('tahfidz/ajukan_ujian', [
            'pageTitle'      => 'Pengajuan Ujian Tahfidz ke Tutor Siswa',
            'students'       => $students,
            'exams'          => $exams,
            'myHalaqahs'     => $myHalaqahs,
            'isGuruTahfidz'  => $isGuruTahfidz
        ]);
    }

    public function submitUjian(): void {
        $this->requireRole(['guru_tahfidz', 'tutor_siswa', 'koor_tahfidz', 'walas']);
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();
        $userId = Auth::id();
        $activeRole = Auth::activeRoleName();

        $studentId = (int)($_POST['student_id'] ?? 0);
        $juzNumber = (int)($_POST['juz_number'] ?? 30);
        $notes = trim($_POST['notes'] ?? '');

        if ($studentId <= 0 || $juzNumber <= 0) {
            $this->setFlash('danger', 'Harap pilih santri dan juz yang akan diujikan.');
            $this->redirect(Auth::baseUrl() . '/tahfidz/ajukan-ujian');
            return;
        }

        // Validasi kepemilikan halaqah untuk guru tahfidz (ketat via employees.id)
        $isGuruTahfidz = ($activeRole === 'guru_tahfidz' || !Auth::hasAnyRole(['koor_tahfidz', 'kepala_sekolah', 'operator_sekolah', 'operator_yayasan']));
        if ($isGuruTahfidz) {
            $empId = (int)(Auth::employeeId() ?? 0);

            $isMember = ($empId > 0)
                ? Database::fetch(
                    "SELECT 1 FROM tahfidz_halaqah_members hm 
                     JOIN tahfidz_halaqah h ON hm.halaqah_id = h.id 
                     WHERE hm.student_id = ? AND h.unit_id = ? AND h.academic_year_id = ? AND h.type = 'Siswa'
                       AND h.tutor_employee_id = ?",
                    [$studentId, $unitId, $taId, $empId]
                )
                : null;

            if (!$isMember) {
                $this->setFlash('danger', 'Santri yang diajukan harus berasal dari kelompok halaqah binaan Anda.');
                $this->redirect(Auth::baseUrl() . '/tahfidz/ajukan-ujian');
                return;
            }
        }

        Database::execute(
            "INSERT INTO tahfidz_exams (student_id, unit_id, academic_year_id, proposed_by_tutor_id, juz_number, status, notes) 
             VALUES (?, ?, ?, ?, ?, 'Menunggu', ?)",
            [$studentId, $unitId, $taId, $userId, $juzNumber, $notes]
        );

        $examId = Database::lastInsertId();
        AuditLog::log('PROPOSE_TAHFIDZ_EXAM', 'tahfidz_exams', $examId, null, [
            'student_id' => $studentId, 'juz' => $juzNumber
        ]);

        $this->setFlash('success', 'Pengajuan ujian tahfidz santri berhasil dikirim ke antrean penguji Tutor Siswa.');
        $this->redirect(Auth::baseUrl() . '/tahfidz/ajukan-ujian');
    }

    // --- 3. ANTREAN UJIAN TAHFIDZ & PENILAIAN TUTOR SISWA ---
    public function antreanUjian(): void {
        $this->requireRole('tutor_siswa');
        self::ensureTahsinColumns();
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();

        $exams = Database::fetchAll(
            "SELECT te.*, s.nama as student_name, s.nis, u.name as unit_name, prop.full_name as proposer_name 
             FROM tahfidz_exams te 
             JOIN students s ON te.student_id = s.id 
             JOIN units u ON te.unit_id = u.id 
             JOIN users prop ON te.proposed_by_tutor_id = prop.id 
             WHERE te.academic_year_id = ? 
             ORDER BY te.status ASC, te.created_at DESC",
            [$taId]
        );

        $this->view('tahfidz/ujian_antrean', [
            'pageTitle' => 'Antrean Pengujian Tahfidz & Tahsin Santri (Tutor Siswa)',
            'exams'     => $exams
        ]);
    }

    public function gradeUjian(): void {
        $this->requireRole('tutor_siswa');
        self::ensureTahsinColumns();
        $id = (int)($_POST['id'] ?? 0);
        $score = max(0.0, min(100.0, (float)($_POST['score'] ?? 0)));
        $rawTahsinScore = $_POST['tahsin_score'] ?? '';
        $tahsinScore = ($rawTahsinScore !== '' && $rawTahsinScore !== null)
            ? max(0.0, min(100.0, (float)$rawTahsinScore))
            : $score;
        $status = $_POST['status'] ?? 'Lulus'; // Lulus / Tidak Lulus
        $notes = trim($_POST['notes'] ?? '');
        $examDate = !empty($_POST['exam_date']) ? $_POST['exam_date'] : date('Y-m-d');
        $examinerId = Auth::id();

        // Sertifikat kelulusan nomor otomatis bila lulus
        $certNo = null;
        if ($status === 'Lulus') {
            $certNo = 'SERT-TAH/' . date('Ym') . '/' . sprintf('%04d', $id);
        }

        Database::execute(
            "UPDATE tahfidz_exams SET examiner_id = ?, exam_date = ?, score = ?, tahsin_score = ?, status = ?, notes = ?, certificate_number = ? WHERE id = ?",
            [$examinerId, $examDate, $score, $tahsinScore, $status, $notes, $certNo, $id]
        );

        AuditLog::log('GRADE_TAHFIDZ_EXAM', 'tahfidz_exams', $id, null, [
            'score' => $score,
            'tahsin_score' => $tahsinScore,
            'status' => $status,
            'cert' => $certNo
        ]);
        $this->setFlash('success', "Penilaian ujian berhasil disimpan ({$status} | Tahfidz: {$score} | Tahsin: {$tahsinScore}).");
        $this->redirect(Auth::baseUrl() . '/tahfidz/ujian-antrean');
    }

    public function printSertifikat(string $id): void {
        $this->requireRole(['tutor_siswa', 'koor_tahfidz', 'orang_tua', 'walas']);
        self::ensureTahsinColumns();
        $exam = Database::fetch(
            "SELECT te.*, s.nama as student_name, s.nis, s.gender, u.name as unit_name, u.kop_title, u.kop_subtitle, u.address, u.phone, u.email, ex.full_name as examiner_name 
             FROM tahfidz_exams te 
             JOIN students s ON te.student_id = s.id 
             JOIN units u ON te.unit_id = u.id 
             LEFT JOIN users ex ON te.examiner_id = ex.id 
             WHERE te.id = ?",
            [(int)$id]
        );

        if (!$exam || $exam['status'] !== 'Lulus') {
            die('Sertifikat hanya diterbitkan untuk santri yang telah dinyatakan Lulus Ujian.');
        }
        $this->assertStudentAccess((int)$exam['student_id']);

        $kop = ExportHelper::renderKop($exam);
        $binBinti = $exam['gender'] === 'L' ? 'Bin' : 'Binti';
        $tahsinScoreVal = $exam['tahsin_score'] !== null ? $exam['tahsin_score'] : $exam['score'];

        $html = "
        <html>
        <head>
            <style>
                body { font-family: 'Times New Roman', serif; text-align: center; color: #1e293b; padding: 20px; }
                .cert-border { border: 8px double #1e3a8a; padding: 30px; border-radius: 16px; background: #fffdf5; }
                h1 { font-size: 26px; color: #1e3a8a; letter-spacing: 2px; margin-top: 10px; text-transform: uppercase; }
                .cert-no { font-size: 13px; color: #64748b; margin-top: -6px; margin-bottom: 20px; font-family: Helvetica, Arial; }
                .cert-name { font-size: 24px; font-weight: bold; color: #0d9488; text-decoration: underline; margin: 16px 0; }
                .cert-body { font-size: 16px; line-height: 1.8; margin: 20px 40px; }
                .signatures { width: 100%; margin-top: 40px; border-collapse: collapse; }
                .sig-box { width: 50%; text-align: center; vertical-align: top; font-size: 14px; }
            </style>
        </head>
        <body>
            <div class='cert-border'>
                {$kop}
                <h1>SYAHADAH TAHFIDZUL QUR'AN</h1>
                <div class='cert-no'>Nomor: {$exam['certificate_number']}</div>
                
                <div class='cert-body'>
                    Dewan Penguji Tahfidzul Qur'an Yayasan Islam Al Kahfi Batam menerangkan bahwa:
                </div>
                
                <div class='cert-name'>{$exam['student_name']}</div>
                <div style='font-size: 14px; font-weight: bold;'>NIS: {$exam['nis']} | {$exam['unit_name']}</div>
                
                <div class='cert-body'>
                    Telah mengikuti Ujian Tasmi' & Hifdzil Qur'an dan dinyatakan <strong>LULUS (MUMTAZ)</strong> pada hafalan:
                    <br><strong style='font-size: 20px; color: #1e3a8a;'>JUZ {$exam['juz_number']}</strong>
                    <br>dengan perolehan nilai Tahfidz: <strong>{$exam['score']} / 100</strong> &amp; Nilai Tahsin/Tajwid: <strong>{$tahsinScoreVal} / 100</strong>.
                </div>
                
                <table class='signatures'>
                    <tr>
                        <td class='sig-box'>
                            Mengetahui,<br><strong>Koordinator Tahfidz</strong><br><br><br><br>
                            ( Ust. Bilal Syahid, S.Q )
                        </td>
                        <td class='sig-box'>
                            Batam, " . SecurityHelper::formatTanggalIndo($exam['exam_date']) . "<br><strong>Tutor / Penguji Siswa</strong><br><br><br><br>
                            ( " . ($exam['examiner_name'] ?: 'Ust. Hanif Al Hafidz') . " )
                        </td>
                    </tr>
                </table>
            </div>
        </body>
        </html>
        ";

        ExportHelper::pdf($html, 'Syahadah_Tahfidz_' . $exam['nis'] . '_Juz_' . $exam['juz_number'], 'A4', 'landscape', true);
    }

    // --- 3. INPUT NILAI TAHFIDZ GURU (TUTOR SEBAYA / TUTOR SISWA) ---
    public function guruNilai(): void {
        $this->requireRole(['tutor_sebaya', 'tutor_siswa']);
        $taId = Auth::academicYearId();
        $unitId = Auth::unitId();

        $teachers = Database::fetchAll(
            "SELECT * FROM employees 
             WHERE unit_id = ? AND is_deleted = 0 
               AND (position LIKE '%Guru%' OR level_posisi LIKE '%Guru%' OR position LIKE '%Waka%' OR level_posisi LIKE '%Waka%' OR position LIKE '%Tutor%' OR level_posisi LIKE '%Tutor%')
               AND level_posisi NOT IN ('Direktur Pendidikan', 'Deputi Direktur', 'Kepala Sekolah', 'Tata Usaha Keuangan', 'Cleaning Services', 'Security', 'Operator Sekolah')
               AND position NOT IN ('Direktur Pendidikan', 'Deputi Direktur', 'Kepala Sekolah', 'Tata Usaha Keuangan', 'Cleaning Services', 'Security', 'Operator Sekolah')
             ORDER BY nama ASC",
            [$unitId]
        );
        $surahs = Database::fetchAll("SELECT * FROM mushaf_surahs ORDER BY surah_number ASC");

        $logs = Database::fetchAll(
            "SELECT tg.*, e.nama as teacher_name, e.nipy, u.name as unit_name, s1.name_id as surah_start_name, s2.name_id as surah_end_name 
             FROM tahfidz_setoran_guru tg 
             JOIN employees e ON tg.employee_id = e.id 
             JOIN units u ON e.unit_id = u.id 
             LEFT JOIN mushaf_surahs s1 ON tg.surah_start = s1.surah_number 
             LEFT JOIN mushaf_surahs s2 ON tg.surah_end = s2.surah_number 
             WHERE tg.academic_year_id = ? AND e.unit_id = ? 
             ORDER BY tg.id DESC",
            [$taId, $unitId]
        );

        $this->view('tahfidz/guru_nilai', [
            'pageTitle' => 'Input Nilai Tahfidz Guru Bulanan (Kalkulator Madinah)',
            'teachers'  => $teachers,
            'surahs'    => $surahs,
            'logs'      => $logs
        ]);
    }

    public function saveGuruNilai(): void {
        $this->requireRole(['tutor_sebaya', 'tutor_siswa']);
        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $monthNum = (int)($_POST['month_num'] ?? date('n'));
        $teacherType = $_POST['teacher_type'] ?? 'MHML';
        $surahStart = (int)($_POST['surah_start'] ?? 114);
        $ayahStart = (int)($_POST['ayah_start'] ?? 1);
        $surahEnd = (int)($_POST['surah_end'] ?? 114);
        $ayahEnd = (int)($_POST['ayah_end'] ?? 6);
        $tutorNotes = trim($_POST['tutor_notes'] ?? '');

        $taId = Auth::academicYearId();
        $userId = Auth::id();

        // Validasi dan batasi ayat maksimal sesuai surah
        $s1 = Database::fetch("SELECT start_page, end_page, verses_count FROM mushaf_surahs WHERE surah_number = ?", [$surahStart]);
        $s2 = Database::fetch("SELECT start_page, end_page, verses_count FROM mushaf_surahs WHERE surah_number = ?", [$surahEnd]);

        $maxVerses1 = (int)($s1['verses_count'] ?? 1);
        $maxVerses2 = (int)($s2['verses_count'] ?? 1);
        $ayahStart = max(1, min($ayahStart, $maxVerses1));
        $ayahEnd = max(1, min($ayahEnd, $maxVerses2));

        $pageStart = (int)($s1['start_page'] ?? 604);
        $pageEnd = (int)($s2['end_page'] ?? 604);
        if ($pageEnd < $pageStart) {
            $tmp = $pageStart; $pageStart = $pageEnd; $pageEnd = $tmp;
        }

        $pagesCount = max(1, ($pageEnd - $pageStart + 1));
        $linesCount = $pagesCount * 15;

        // Ambil target guru (TK: 150 baris, SD/SMP/SMA: 300 baris)
        $emp = Database::fetch("SELECT unit_id FROM employees WHERE id = ?", [$employeeId]);
        $unit = Database::fetch("SELECT level FROM units WHERE id = ?", [$emp['unit_id'] ?? 3]);
        $targetLines = ($unit['level'] ?? '') === 'TK' ? 150 : 300;
        $isCompleted = $linesCount >= $targetLines ? 1 : 0;

        // Ambil halaqah guru jika ada
        $hq = Database::fetch("SELECT id FROM tahfidz_halaqah WHERE type = 'Guru' LIMIT 1");
        $halaqahId = $hq ? (int)$hq['id'] : 2;

        Database::execute(
            "INSERT INTO tahfidz_setoran_guru (halaqah_id, employee_id, academic_year_id, month_num, teacher_type, surah_start, ayah_start, page_start, surah_end, ayah_end, page_end, lines_count, is_completed, tutor_notes, created_by_user_id) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$halaqahId, $employeeId, $taId, $monthNum, $teacherType, $surahStart, $ayahStart, $pageStart, $surahEnd, $ayahEnd, $pageEnd, $linesCount, $isCompleted, $tutorNotes, $userId]
        );

        AuditLog::log('SAVE_GURU_TAHFIDZ', 'tahfidz_setoran_guru', Database::lastInsertId(), null, ['lines' => $linesCount, 'is_completed' => $isCompleted]);
        $this->setFlash('success', "Nilai tahfidz guru berhasil disimpan ({$linesCount} baris / target: {$targetLines} baris).");
        $this->redirect(Auth::baseUrl() . '/tahfidz/guru-nilai');
    }

    // --- 4. HALAQAH SISWA & BASELINE 3X SETAHUN ---
    private static bool $halaqahClassChecked = false;

    /**
     * Cek apakah mapel termasuk kelompok TAHTA / Tahfidz / Tahsin.
     */
    public static function isTahtaOrTahfidzSubject(array $sub): bool {
        $type = strtoupper(trim((string)($sub['type'] ?? '')));
        $text = strtoupper(trim(($sub['name'] ?? '') . ' ' . ($sub['code'] ?? '')));
        return in_array($type, ['TAHFIDZ', 'TAHSIN', 'TAHTA'], true)
            || str_contains($text, 'TAHTA')
            || str_contains($text, 'TAHFIDZ')
            || str_contains($text, 'TAHSIN');
    }

    /**
     * Ambil daftar Halaqah Santri & Guru Pengampu aktif per kelas pada unit & TA tertentu.
     */
    public static function getClassHalaqahMap(int $unitId, int $taId): array {
        self::ensureHalaqahClassColumn();
        $rows = Database::fetchAll(
            "SELECT h.id, h.name,
                    COALESCE(
                        h.class_id,
                        (SELECT cs.class_id
                         FROM tahfidz_halaqah_members hm
                         JOIN class_students cs ON hm.student_id = cs.student_id AND cs.status = 'Aktif'
                         WHERE hm.halaqah_id = h.id
                         ORDER BY (cs.academic_year_id = h.academic_year_id) DESC, cs.id DESC
                         LIMIT 1)
                    ) AS resolved_class_id,
                    h.tutor_employee_id AS teacher_id, e.nama AS teacher_name
             FROM tahfidz_halaqah h
             JOIN employees e ON h.tutor_employee_id = e.id AND e.is_deleted = 0 AND e.status = 'Aktif'
             WHERE h.unit_id = ? AND h.academic_year_id = ? AND h.type = 'Siswa'
             ORDER BY h.id ASC",
            [$unitId, $taId]
        );
        $map = [];
        foreach ($rows as $r) {
            $cid = (int)($r['resolved_class_id'] ?? 0);
            if ($cid <= 0) {
                continue;
            }
            $map[$cid][] = [
                'id'           => (int)$r['id'],
                'name'         => $r['name'],
                'teacher_id'   => (int)$r['teacher_id'],
                'teacher_name' => $r['teacher_name']
            ];
        }
        return $map;
    }

    /**
     * Sinkronkan daftar guru halaqah dari Koordinator Tahfidz ke teacher_subjects untuk mapel TAHTA/Tahfidz yang sudah terpasang di kelas.
     */
    public static function syncHalaqahTeachersToClassSubjects(int $unitId, int $taId, ?int $onlyClassId = null): void {
        $subjects = Database::fetchAll("SELECT id, name, code, type FROM subjects WHERE unit_id = ?", [$unitId]);
        $tahtaSubjectIds = [];
        foreach ($subjects as $s) {
            $txt = strtoupper(trim(($s['name'] ?? '') . ' ' . ($s['code'] ?? '')));
            if (str_contains($txt, 'TAHTA') || (str_contains($txt, 'TAHFIDZ') && str_contains($txt, 'TAHSIN'))) {
                $tahtaSubjectIds[] = (int)$s['id'];
            }
        }
        if (empty($tahtaSubjectIds)) {
            foreach ($subjects as $s) {
                if (self::isTahtaOrTahfidzSubject($s)) {
                    $tahtaSubjectIds[] = (int)$s['id'];
                }
            }
        }
        if (empty($tahtaSubjectIds)) {
            return;
        }

        $halaqahMap = self::getClassHalaqahMap($unitId, $taId);
        $targetClassIds = $onlyClassId !== null && $onlyClassId > 0
            ? [$onlyClassId]
            : array_keys($halaqahMap);

        foreach ($targetClassIds as $cid) {
            $teachersInClass = array_values(array_unique(array_column($halaqahMap[$cid] ?? [], 'teacher_id')));
            if (empty($teachersInClass)) {
                continue;
            }
            foreach ($tahtaSubjectIds as $subId) {
                MasterController::ensureTeacherSubjectKpiColumn();
                $existingRows = Database::fetchAll(
                    "SELECT id, employee_id, deputi_kpi_category, deputi_kpi_tahsin_category
                     FROM teacher_subjects
                     WHERE class_id = ? AND subject_id = ? AND academic_year_id = ?",
                    [$cid, $subId, $taId]
                );
                if (empty($existingRows)) {
                    continue;
                }
                $kpiOverride = null;
                $kpiTahsinOverride = null;
                $existingEmpIds = [];
                foreach ($existingRows as $er) {
                    $existingEmpIds[] = (int)$er['employee_id'];
                    if ($kpiOverride === null && !empty($er['deputi_kpi_category'])) {
                        $kpiOverride = $er['deputi_kpi_category'];
                    }
                    if ($kpiTahsinOverride === null && !empty($er['deputi_kpi_tahsin_category'])) {
                        $kpiTahsinOverride = $er['deputi_kpi_tahsin_category'];
                    }
                }
                foreach ($existingRows as $er) {
                    if (!in_array((int)$er['employee_id'], $teachersInClass, true)) {
                        Database::execute("DELETE FROM teacher_subjects WHERE id = ?", [(int)$er['id']]);
                    }
                }
                foreach ($teachersInClass as $tEmpId) {
                    if (!in_array($tEmpId, $existingEmpIds, true)) {
                        Database::execute(
                            "INSERT INTO teacher_subjects (employee_id, subject_id, class_id, academic_year_id, deputi_kpi_category, deputi_kpi_tahsin_category)
                             VALUES (?, ?, ?, ?, ?, ?)",
                            [$tEmpId, $subId, $cid, $taId, $kpiOverride, $kpiTahsinOverride]
                        );
                    }
                }
            }
        }
    }

    public static function ensureHalaqahClassColumn(): void {
        if (self::$halaqahClassChecked) {
            return;
        }
        self::$halaqahClassChecked = true;
        try {
            $exists = Database::fetch(
                "SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tahfidz_halaqah' AND COLUMN_NAME = 'class_id'"
            );
            if ((int)($exists['cnt'] ?? 0) === 0) {
                Database::execute("ALTER TABLE `tahfidz_halaqah` ADD COLUMN `class_id` INT(11) NULL DEFAULT NULL AFTER `tutor_employee_id`");
                Database::execute("ALTER TABLE `tahfidz_halaqah` ADD INDEX `idx_halaqah_class` (`class_id`)");
            }
        } catch (\Throwable $e) {
            // Abaikan bila tanpa hak DDL
        }
    }

    private function generateHalaqahName(string $className, string $tutorName, int $unitId, int $taId, int $excludeId = 0): string {
        $base = trim($className) . ' - ' . trim($tutorName);
        if (mb_strlen($base) > 94) {
            $base = mb_substr($base, 0, 94);
        }
        $candidate = $base;
        $seq = 2;
        while (true) {
            $dup = Database::fetch(
                "SELECT id FROM tahfidz_halaqah
                 WHERE unit_id = ? AND academic_year_id = ? AND type = 'Siswa' AND name = ? AND id != ?
                 LIMIT 1",
                [$unitId, $taId, $candidate, $excludeId]
            );
            if (!$dup) {
                break;
            }
            $suffix = ' (' . $seq . ')';
            $candidate = mb_substr($base, 0, 100 - mb_strlen($suffix)) . $suffix;
            $seq++;
        }
        return mb_substr($candidate, 0, 100);
    }

    private function sendTahfidzJson(array $payload, int $statusCode = 200): void {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function halaqahSiswa(): void {
        $this->requireRole('koor_tahfidz');
        $this->ensureHalaqahClassColumn();
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();

        $classes = Database::fetchAll(
            "SELECT id, name FROM classes WHERE unit_id = ? AND academic_year_id = ? ORDER BY name ASC",
            [$unitId, $taId]
        );

        $halaqahs = Database::fetchAll(
            "SELECT h.*, e.nama as tutor_name, c.name as class_name, COUNT(m.student_id) as member_count 
             FROM tahfidz_halaqah h 
             LEFT JOIN employees e ON h.tutor_employee_id = e.id 
             LEFT JOIN classes c ON h.class_id = c.id
             LEFT JOIN tahfidz_halaqah_members m ON h.id = m.halaqah_id 
             WHERE h.unit_id = ? AND h.academic_year_id = ? AND h.type = 'Siswa' 
             GROUP BY h.id 
             ORDER BY c.name ASC, h.name ASC",
            [$unitId, $taId]
        );

        // Ambil seluruh santri anggota kelompok halaqah siswa pada TA ini
        $membersRaw = Database::fetchAll(
            "SELECT hm.halaqah_id, s.id as student_id, s.nama, s.nis, cs.class_id, c.name as class_name 
             FROM tahfidz_halaqah_members hm 
             JOIN students s ON hm.student_id = s.id 
             LEFT JOIN class_students cs ON s.id = cs.student_id AND cs.status = 'Aktif' 
             LEFT JOIN classes c ON cs.class_id = c.id 
             WHERE hm.halaqah_id IN (
                 SELECT id FROM tahfidz_halaqah WHERE unit_id = ? AND academic_year_id = ? AND type = 'Siswa'
             )
             ORDER BY s.nama ASC",
            [$unitId, $taId]
        );

        $halaqahMembers = [];
        foreach ($membersRaw as $m) {
            $halaqahMembers[$m['halaqah_id']][] = [
                'id'         => (int)$m['student_id'],
                'nama'       => $m['nama'],
                'nis'        => $m['nis'],
                'class_id'   => !empty($m['class_id']) ? (int)$m['class_id'] : null,
                'class_name' => $m['class_name'] ?? 'Non-Kelas'
            ];
        }

        \App\Controllers\MasterController::ensureUserRolesUnitColumn();
        $tutors = Database::fetchAll(
            "SELECT e.id, e.nama 
             FROM employees e 
             WHERE e.is_deleted = 0 AND e.status = 'Aktif'
               AND (
                   e.unit_id = ? 
                   OR EXISTS (SELECT 1 FROM user_roles urx WHERE urx.user_id = e.user_id AND urx.unit_id = ?)
               )
             ORDER BY e.nama ASC", 
            [$unitId, $unitId]
        );
        $unassignedStudents = Database::fetchAll(
            "SELECT s.id, s.nama, s.nis, cs.class_id, c.name as class_name FROM students s 
             LEFT JOIN class_students cs ON s.id = cs.student_id AND cs.status = 'Aktif' 
             LEFT JOIN classes c ON cs.class_id = c.id 
             WHERE s.unit_id = ? AND s.status = 'Aktif' 
             AND s.id NOT IN (
                 SELECT hm.student_id FROM tahfidz_halaqah_members hm 
                 JOIN tahfidz_halaqah h ON hm.halaqah_id = h.id 
                 WHERE h.unit_id = ? AND h.academic_year_id = ? AND h.type = 'Siswa' AND hm.student_id IS NOT NULL
             )
             ORDER BY c.name ASC, s.nama ASC",
            [$unitId, $unitId, $taId]
        );

        $this->view('tahfidz/halaqah_siswa', [
            'pageTitle'          => 'Kelola Halaqah Santri & Pembagian Guru Tahfidz',
            'classes'            => $classes,
            'halaqahs'           => $halaqahs,
            'halaqahMembers'     => $halaqahMembers,
            'tutors'             => $tutors,
            'unassignedStudents' => $unassignedStudents
        ]);
    }

    public function saveHalaqahSiswa(): void {
        $this->requireRole('koor_tahfidz');
        $this->ensureHalaqahClassColumn();
        $classId = (int)($_POST['class_id'] ?? 0);
        $tutorId = (int)($_POST['tutor_employee_id'] ?? 0);
        $studentIds = $_POST['student_ids'] ?? [];
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();

        $cls = Database::fetch("SELECT id, name FROM classes WHERE id = ? AND unit_id = ? AND academic_year_id = ?", [$classId, $unitId, $taId]);
        $tutor = Database::fetch("SELECT id, nama FROM employees WHERE id = ? AND is_deleted = 0", [$tutorId]);

        if ($cls && $tutor) {
            $name = $this->generateHalaqahName($cls['name'], $tutor['nama'], $unitId, $taId);
            Database::execute(
                "INSERT INTO tahfidz_halaqah (unit_id, academic_year_id, tutor_employee_id, class_id, type, name) VALUES (?, ?, ?, ?, 'Siswa', ?)",
                [$unitId, $taId, $tutorId, $classId, $name]
            );
            $hqId = (int)Database::lastInsertId();

            $addedCount = 0;
            $skippedDiffClass = 0;
            if (is_array($studentIds)) {
                foreach ($studentIds as $sId) {
                    $stId = (int)$sId;
                    if ($stId <= 0) continue;
                    $inClass = Database::fetch(
                        "SELECT 1 FROM class_students WHERE student_id = ? AND class_id = ? AND status = 'Aktif'",
                        [$stId, $classId]
                    );
                    if (!$inClass) {
                        $skippedDiffClass++;
                        continue;
                    }
                    Database::execute("INSERT INTO tahfidz_halaqah_members (halaqah_id, student_id) VALUES (?, ?)", [$hqId, $stId]);
                    $addedCount++;
                }
            }
            self::syncHalaqahTeachersToClassSubjects((int)$unitId, (int)$taId, (int)$classId);
            $msg = "Halaqah '{$name}' berhasil dibuat ({$addedCount} santri ditambahkan).";
            if ($skippedDiffClass > 0) {
                $msg .= " {$skippedDiffClass} santri dilewati karena berbeda kelas.";
            }
            $this->setFlash('success', $msg);
        } else {
            $this->setFlash('danger', 'Kelas dan guru pengampu wajib dipilih.');
        }
        $this->redirect(Auth::baseUrl() . '/tahfidz/halaqah-siswa');
    }

    public function updateHalaqahSiswa(): void {
        $this->requireRole('koor_tahfidz');
        $this->ensureHalaqahClassColumn();
        $id = (int)($_POST['id'] ?? 0);
        $classId = (int)($_POST['class_id'] ?? 0);
        $tutorId = (int)($_POST['tutor_employee_id'] ?? 0);
        $removeStudentIds = $_POST['remove_student_ids'] ?? [];
        $addStudentIds = $_POST['add_student_ids'] ?? [];
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();

        $hq = Database::fetch(
            "SELECT * FROM tahfidz_halaqah WHERE id = ? AND unit_id = ? AND academic_year_id = ? AND type = 'Siswa'",
            [$id, $unitId, $taId]
        );

        if (!$hq) {
            $this->setFlash('danger', 'Halaqah tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/tahfidz/halaqah-siswa');
            return;
        }

        if ($classId <= 0 && !empty($hq['class_id'])) {
            $classId = (int)$hq['class_id'];
        }
        $cls = Database::fetch("SELECT id, name FROM classes WHERE id = ? AND unit_id = ? AND academic_year_id = ?", [$classId, $unitId, $taId]);
        $tutor = Database::fetch("SELECT id, nama FROM employees WHERE id = ? AND is_deleted = 0", [$tutorId]);

        if (!$cls || !$tutor) {
            $this->setFlash('danger', 'Kelas dan guru pengampu wajib dipilih.');
            $this->redirect(Auth::baseUrl() . '/tahfidz/halaqah-siswa');
            return;
        }

        // Auto-generate nama halaqah baru (Kelas - Guru)
        $name = $this->generateHalaqahName($cls['name'], $tutor['nama'], $unitId, $taId, $id);

        Database::execute(
            "UPDATE tahfidz_halaqah SET name = ?, tutor_employee_id = ?, class_id = ? WHERE id = ?",
            [$name, $tutorId, $classId, $id]
        );

        // 2. Kurangi siswa jika ada yang dipilih untuk dikeluarkan
        $removedCount = 0;
        if (!empty($removeStudentIds) && is_array($removeStudentIds)) {
            foreach ($removeStudentIds as $sId) {
                Database::execute(
                    "DELETE FROM tahfidz_halaqah_members WHERE halaqah_id = ? AND student_id = ?",
                    [$id, (int)$sId]
                );
                $removedCount++;
            }
        }

        // 3. Tambah siswa baru ke halaqah (ketat harus 1 kelas)
        $addedCount = 0;
        $skippedDiffClass = 0;
        if (!empty($addStudentIds) && is_array($addStudentIds)) {
            foreach ($addStudentIds as $sId) {
                $stId = (int)$sId;
                if ($stId > 0) {
                    $inClass = Database::fetch(
                        "SELECT 1 FROM class_students WHERE student_id = ? AND class_id = ? AND status = 'Aktif'",
                        [$stId, $classId]
                    );
                    if (!$inClass) {
                        $skippedDiffClass++;
                        continue;
                    }
                    $exists = Database::fetch(
                        "SELECT 1 FROM tahfidz_halaqah_members WHERE halaqah_id = ? AND student_id = ?",
                        [$id, $stId]
                    );
                    if (!$exists) {
                        Database::execute(
                            "INSERT INTO tahfidz_halaqah_members (halaqah_id, student_id) VALUES (?, ?)",
                            [$id, $stId]
                        );
                        $addedCount++;
                    }
                }
            }
        }

        AuditLog::log('UPDATE_HALAQAH_SISWA', 'tahfidz_halaqah', $id, $hq, [
            'name' => $name, 'class_id' => $classId, 'tutor_id' => $tutorId, 'removed' => $removedCount, 'added' => $addedCount
        ]);
        self::syncHalaqahTeachersToClassSubjects((int)$unitId, (int)$taId, (int)$classId);
        if (!empty($hq['class_id']) && (int)$hq['class_id'] !== (int)$classId) {
            self::syncHalaqahTeachersToClassSubjects((int)$unitId, (int)$taId, (int)$hq['class_id']);
        }

        $msg = "Halaqah '{$name}' berhasil diperbarui.";
        if ($addedCount > 0 || $removedCount > 0) {
            $msg .= " ({$addedCount} santri ditambahkan, {$removedCount} santri dikeluarkan)";
        }
        if ($skippedDiffClass > 0) {
            $msg .= " [{$skippedDiffClass} santri dilewati karena berbeda kelas]";
        }
        $this->setFlash('success', $msg);
        $this->redirect(Auth::baseUrl() . '/tahfidz/halaqah-siswa');
    }

    public function apiCreateHalaqahSiswa(): void {
        $this->requireRole('koor_tahfidz');
        $this->ensureHalaqahClassColumn();
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();
        $classId = (int)($_POST['class_id'] ?? 0);
        $tutorId = (int)($_POST['tutor_employee_id'] ?? 0);

        $cls = Database::fetch("SELECT id, name FROM classes WHERE id = ? AND unit_id = ? AND academic_year_id = ?", [$classId, $unitId, $taId]);
        $tutor = Database::fetch("SELECT id, nama FROM employees WHERE id = ? AND is_deleted = 0", [$tutorId]);
        if (!$cls || !$tutor) {
            $this->sendTahfidzJson(['ok' => false, 'message' => 'Pilih Kelas dan Guru Pengampu yang valid.'], 422);
        }

        $name = $this->generateHalaqahName($cls['name'], $tutor['nama'], $unitId, $taId);
        Database::execute(
            "INSERT INTO tahfidz_halaqah (unit_id, academic_year_id, tutor_employee_id, class_id, type, name) VALUES (?, ?, ?, ?, 'Siswa', ?)",
            [$unitId, $taId, $tutorId, $classId, $name]
        );
        $hqId = (int)Database::lastInsertId();

        AuditLog::log('CREATE_HALAQAH_SISWA', 'tahfidz_halaqah', $hqId, null, [
            'name' => $name, 'class_id' => $classId, 'tutor_id' => $tutorId
        ]);
        self::syncHalaqahTeachersToClassSubjects((int)$unitId, (int)$taId, (int)$classId);

        $this->sendTahfidzJson([
            'ok'      => true,
            'halaqah' => [
                'id'                => $hqId,
                'name'              => $name,
                'class_id'          => $classId,
                'class_name'        => $cls['name'],
                'tutor_employee_id' => $tutorId,
                'tutor_name'        => $tutor['nama'],
                'member_count'      => 0
            ]
        ]);
    }

    public function apiMoveHalaqahMember(): void {
        $this->requireRole('koor_tahfidz');
        $this->ensureHalaqahClassColumn();
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();
        $targetHalaqahId = (int)($_POST['target_halaqah_id'] ?? 0);
        $studentIds = $_POST['student_ids'] ?? [];
        if (!is_array($studentIds)) {
            $studentIds = [(int)$studentIds];
        }
        $studentIds = array_values(array_unique(array_filter(array_map('intval', $studentIds))));

        if ($targetHalaqahId <= 0 || empty($studentIds)) {
            $this->sendTahfidzJson(['ok' => false, 'message' => 'Halaqah tujuan dan santri wajib dipilih.'], 422);
        }

        $hq = Database::fetch(
            "SELECT h.*, c.name as class_name
             FROM tahfidz_halaqah h
             LEFT JOIN classes c ON h.class_id = c.id
             WHERE h.id = ? AND h.unit_id = ? AND h.academic_year_id = ? AND h.type = 'Siswa'",
            [$targetHalaqahId, $unitId, $taId]
        );
        if (!$hq) {
            $this->sendTahfidzJson(['ok' => false, 'message' => 'Halaqah tujuan tidak ditemukan.'], 404);
        }
        if (empty($hq['class_id'])) {
            $this->sendTahfidzJson(['ok' => false, 'message' => 'Halaqah lama ini belum terikat ke kelas. Klik Edit pada halaqah untuk menetapkan kelasnya terlebih dahulu.'], 422);
        }
        $targetClassId = (int)$hq['class_id'];

        $moved = [];
        foreach ($studentIds as $stId) {
            $st = Database::fetch(
                "SELECT s.id, s.nama, s.nis, cs.class_id, c.name as class_name
                 FROM students s
                 LEFT JOIN class_students cs ON s.id = cs.student_id AND cs.status = 'Aktif'
                 LEFT JOIN classes c ON cs.class_id = c.id
                 WHERE s.id = ? AND s.unit_id = ? AND s.status = 'Aktif'",
                [$stId, $unitId]
            );
            if (!$st) {
                continue;
            }
            if ((int)($st['class_id'] ?? 0) !== $targetClassId) {
                $stClass = $st['class_name'] ?: 'Tanpa Rombel';
                $this->sendTahfidzJson([
                    'ok'      => false,
                    'message' => "Ditolak: {$st['nama']} berada di kelas {$stClass}, sedangkan halaqah '{$hq['name']}' khusus kelas {$hq['class_name']}."
                ], 422);
            }

            $prevMembership = Database::fetch(
                "SELECT hm.halaqah_id
                 FROM tahfidz_halaqah_members hm
                 JOIN tahfidz_halaqah h ON hm.halaqah_id = h.id
                 WHERE hm.student_id = ? AND h.unit_id = ? AND h.academic_year_id = ? AND h.type = 'Siswa'
                 LIMIT 1",
                [$stId, $unitId, $taId]
            );
            $prevHalaqahId = $prevMembership ? (int)$prevMembership['halaqah_id'] : null;

            if ($prevHalaqahId === $targetHalaqahId) {
                continue;
            }

            Database::execute(
                "DELETE hm FROM tahfidz_halaqah_members hm
                 JOIN tahfidz_halaqah h ON hm.halaqah_id = h.id
                 WHERE hm.student_id = ? AND h.unit_id = ? AND h.academic_year_id = ? AND h.type = 'Siswa'",
                [$stId, $unitId, $taId]
            );
            Database::execute(
                "INSERT INTO tahfidz_halaqah_members (halaqah_id, student_id) VALUES (?, ?)",
                [$targetHalaqahId, $stId]
            );

            $moved[] = [
                'student'             => [
                    'id'         => (int)$st['id'],
                    'nama'       => $st['nama'],
                    'nis'        => $st['nis'],
                    'class_id'   => (int)$st['class_id'],
                    'class_name' => $st['class_name']
                ],
                'previous_halaqah_id' => $prevHalaqahId
            ];
        }

        AuditLog::log('MOVE_HALAQAH_MEMBER', 'tahfidz_halaqah', $targetHalaqahId, null, [
            'count' => count($moved)
        ]);

        $this->sendTahfidzJson([
            'ok'                => true,
            'target_halaqah_id' => $targetHalaqahId,
            'moved'             => $moved
        ]);
    }

    public function apiRemoveHalaqahMember(): void {
        $this->requireRole('koor_tahfidz');
        $this->ensureHalaqahClassColumn();
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();
        $halaqahId = (int)($_POST['halaqah_id'] ?? 0);
        $studentId = (int)($_POST['student_id'] ?? 0);

        $hq = Database::fetch(
            "SELECT id, name FROM tahfidz_halaqah WHERE id = ? AND unit_id = ? AND academic_year_id = ? AND type = 'Siswa'",
            [$halaqahId, $unitId, $taId]
        );
        if (!$hq || $studentId <= 0) {
            $this->sendTahfidzJson(['ok' => false, 'message' => 'Data halaqah atau santri tidak valid.'], 404);
        }

        $st = Database::fetch(
            "SELECT s.id, s.nama, s.nis, cs.class_id, c.name as class_name
             FROM students s
             LEFT JOIN class_students cs ON s.id = cs.student_id AND cs.status = 'Aktif'
             LEFT JOIN classes c ON cs.class_id = c.id
             WHERE s.id = ? AND s.unit_id = ?",
            [$studentId, $unitId]
        );
        Database::execute("DELETE FROM tahfidz_halaqah_members WHERE halaqah_id = ? AND student_id = ?", [$halaqahId, $studentId]);
        AuditLog::log('REMOVE_HALAQAH_MEMBER', 'tahfidz_halaqah', $halaqahId, null, ['student_id' => $studentId]);

        $this->sendTahfidzJson([
            'ok'         => true,
            'halaqah_id' => $halaqahId,
            'student'    => $st ? [
                'id'         => (int)$st['id'],
                'nama'       => $st['nama'],
                'nis'        => $st['nis'],
                'class_id'   => !empty($st['class_id']) ? (int)$st['class_id'] : null,
                'class_name' => $st['class_name'] ?? 'Non-Kelas'
            ] : null
        ]);
    }

    public function deleteHalaqahSiswa(): void {
        $this->requireRole('koor_tahfidz');
        $id = (int)($_POST['id'] ?? 0);
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();

        $hq = Database::fetch(
            "SELECT * FROM tahfidz_halaqah WHERE id = ? AND unit_id = ? AND academic_year_id = ? AND type = 'Siswa'",
            [$id, $unitId, $taId]
        );

        if (!$hq) {
            $this->setFlash('danger', 'Halaqah tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/tahfidz/halaqah-siswa');
            return;
        }

        // Cek histori setoran
        $setoranCount = Database::fetch(
            "SELECT COUNT(*) as cnt FROM tahfidz_setoran_siswa WHERE halaqah_id = ?",
            [$id]
        );

        if (($setoranCount['cnt'] ?? 0) > 0) {
            $this->setFlash('danger', "Halaqah '{$hq['name']}' tidak dapat dihapus karena sudah memiliki histori catatan setoran santri.");
            $this->redirect(Auth::baseUrl() . '/tahfidz/halaqah-siswa');
            return;
        }

        // Hapus santri dari halaqah ini (mereka kembali menjadi unassigned)
        Database::execute("DELETE FROM tahfidz_halaqah_members WHERE halaqah_id = ?", [$id]);

        // Hapus halaqah
        Database::execute("DELETE FROM tahfidz_halaqah WHERE id = ?", [$id]);
        if (!empty($hq['class_id'])) {
            self::syncHalaqahTeachersToClassSubjects((int)$unitId, (int)($hq['academic_year_id'] ?? Auth::academicYearId()), (int)$hq['class_id']);
        }

        AuditLog::log('DELETE_HALAQAH_SISWA', 'tahfidz_halaqah', $id, $hq, null);
        $this->setFlash('success', "Halaqah '{$hq['name']}' berhasil dihapus.");
        $this->redirect(Auth::baseUrl() . '/tahfidz/halaqah-siswa');
    }

    // --- 4B. HALAQAH GURU & TARGET HAFALAN GURU (TUTOR SEBAYA) ---
    public function halaqahGuru(): void {
        $this->requireRole(['tutor_sebaya', 'tutor_siswa', 'koor_tahfidz', 'kepala_sekolah']);
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();

        $halaqahs = Database::fetchAll(
            "SELECT h.*, e.nama as tutor_name, COUNT(m.employee_id) as member_count 
             FROM tahfidz_halaqah h 
             LEFT JOIN employees e ON h.tutor_employee_id = e.id 
             LEFT JOIN tahfidz_halaqah_members m ON h.id = m.halaqah_id AND m.employee_id IS NOT NULL 
             WHERE h.unit_id = ? AND h.academic_year_id = ? AND h.type = 'Guru' 
             GROUP BY h.id",
            [$unitId, $taId]
        );

        $tutors = Database::fetchAll(
            "SELECT DISTINCT e.id, e.nama, e.level_posisi 
             FROM employees e 
             LEFT JOIN users u ON e.user_id = u.id 
             LEFT JOIN user_roles ur ON u.id = ur.user_id 
             LEFT JOIN roles r ON ur.role_id = r.id 
             WHERE e.unit_id = ? AND e.is_deleted = 0 
               AND (r.name IN ('tutor_sebaya', 'tutor_siswa', 'koor_tahfidz') 
                    OR e.level_posisi LIKE '%Tutor%' OR e.position LIKE '%Tutor%')
               AND e.level_posisi NOT IN ('Direktur Pendidikan', 'Deputi Direktur', 'Kepala Sekolah')
               AND e.position NOT IN ('Direktur Pendidikan', 'Deputi Direktur', 'Kepala Sekolah')
             ORDER BY e.nama ASC", 
            [$unitId]
        );

        $teachers = Database::fetchAll(
            "SELECT id, nama, level_posisi FROM employees 
             WHERE unit_id = ? AND is_deleted = 0 
               AND (position LIKE '%Guru%' OR level_posisi LIKE '%Guru%' OR position LIKE '%Waka%' OR level_posisi LIKE '%Waka%' OR position LIKE '%Tutor%' OR level_posisi LIKE '%Tutor%')
               AND level_posisi NOT IN ('Direktur Pendidikan', 'Deputi Direktur', 'Kepala Sekolah', 'Tata Usaha Keuangan', 'Cleaning Services', 'Security', 'Operator Sekolah')
               AND position NOT IN ('Direktur Pendidikan', 'Deputi Direktur', 'Kepala Sekolah', 'Tata Usaha Keuangan', 'Cleaning Services', 'Security', 'Operator Sekolah')
             ORDER BY nama ASC", 
            [$unitId]
        );

        $this->view('tahfidz/halaqah_guru', [
            'pageTitle' => 'Kelola Halaqah Guru & Tutor Sebaya',
            'halaqahs'  => $halaqahs,
            'tutors'    => $tutors,
            'teachers'  => $teachers
        ]);
    }

    public function saveHalaqahGuru(): void {
        $this->requireRole(['tutor_sebaya', 'tutor_siswa', 'koor_tahfidz', 'kepala_sekolah']);
        $name = trim($_POST['name'] ?? '');
        $tutorId = (int)($_POST['tutor_employee_id'] ?? 0);
        $teacherIds = $_POST['teacher_ids'] ?? [];
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();

        if (!empty($name) && $tutorId > 0) {
            Database::execute(
                "INSERT INTO tahfidz_halaqah (unit_id, academic_year_id, tutor_employee_id, type, name) VALUES (?, ?, ?, 'Guru', ?)",
                [$unitId, $taId, $tutorId, $name]
            );
            $hqId = (int)Database::lastInsertId();

            if (is_array($teacherIds)) {
                foreach ($teacherIds as $tId) {
                    Database::execute("INSERT INTO tahfidz_halaqah_members (halaqah_id, employee_id) VALUES (?, ?)", [$hqId, (int)$tId]);
                }
            }
            $this->setFlash('success', 'Halaqah guru dan penempatan anggota berhasil disimpan.');
        } else {
            $this->setFlash('danger', 'Nama halaqah dan tutor wajib diisi.');
        }
        $this->redirect(Auth::baseUrl() . '/tahfidz/halaqah-guru');
    }

    public function guruTarget(): void {
        $this->requireRole(['tutor_sebaya', 'tutor_siswa', 'koor_tahfidz', 'kepala_sekolah']);
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();

        $teachers = Database::fetchAll(
            "SELECT e.*, tt.target_lines, tt.baseline_info, tt.target_info, tt.id as target_id 
             FROM employees e 
             LEFT JOIN tahfidz_targets tt ON e.id = tt.grade_or_employee_id AND tt.target_for = 'Guru' AND tt.academic_year_id = ? 
             WHERE e.unit_id = ? AND e.is_deleted = 0 
               AND (e.position LIKE '%Guru%' OR e.level_posisi LIKE '%Guru%' OR e.position LIKE '%Waka%' OR e.level_posisi LIKE '%Waka%' OR e.position LIKE '%Tutor%' OR e.level_posisi LIKE '%Tutor%')
               AND e.level_posisi NOT IN ('Direktur Pendidikan', 'Deputi Direktur', 'Kepala Sekolah', 'Tata Usaha Keuangan', 'Cleaning Services', 'Security', 'Operator Sekolah')
               AND e.position NOT IN ('Direktur Pendidikan', 'Deputi Direktur', 'Kepala Sekolah', 'Tata Usaha Keuangan', 'Cleaning Services', 'Security', 'Operator Sekolah')
             ORDER BY e.nama ASC",
            [$taId, $unitId]
        );

        $this->view('tahfidz/guru_target', [
            'pageTitle' => 'Target & Baseline Hafalan Guru (Tutor Sebaya)',
            'teachers'  => $teachers
        ]);
    }

    public function saveGuruTarget(): void {
        $this->requireRole(['tutor_sebaya', 'tutor_siswa', 'koor_tahfidz', 'kepala_sekolah']);
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();

        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $targetLines = (int)($_POST['target_lines'] ?? 300);
        $baselineInfo = trim($_POST['baseline_info'] ?? '');
        $targetInfo = trim($_POST['target_info'] ?? '');

        if ($employeeId > 0) {
            $existing = Database::fetch(
                "SELECT id FROM tahfidz_targets WHERE academic_year_id = ? AND target_for = 'Guru' AND grade_or_employee_id = ?",
                [$taId, (string)$employeeId]
            );

            if ($existing) {
                Database::execute(
                    "UPDATE tahfidz_targets SET target_lines = ?, baseline_info = ?, target_info = ? WHERE id = ?",
                    [$targetLines, $baselineInfo, $targetInfo, $existing['id']]
                );
            } else {
                Database::execute(
                    "INSERT INTO tahfidz_targets (academic_year_id, target_for, unit_id, grade_or_employee_id, target_lines, baseline_info, target_info) 
                     VALUES (?, 'Guru', ?, ?, ?, ?, ?)",
                    [$taId, $unitId, (string)$employeeId, $targetLines, $baselineInfo, $targetInfo]
                );
            }
            $this->setFlash('success', 'Target hafalan guru berhasil disimpan.');
        }
        $this->redirect(Auth::baseUrl() . '/tahfidz/guru-target');
    }

    public function baseline(): void {
        $this->requireRole('koor_tahfidz');
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();

        $students = Database::fetchAll(
            "SELECT s.id, s.nama, s.nis, c.name as class_name, 
                    MAX(CASE WHEN month_num <= 4 THEN lines_count ELSE 0 END) as p1,
                    MAX(CASE WHEN month_num > 4 AND month_num <= 8 THEN lines_count ELSE 0 END) as p2,
                    MAX(CASE WHEN month_num > 8 THEN lines_count ELSE 0 END) as p3 
             FROM students s 
             LEFT JOIN class_students cs ON s.id = cs.student_id AND cs.status = 'Aktif' 
             LEFT JOIN classes c ON cs.class_id = c.id 
             LEFT JOIN tahfidz_setoran_siswa ss ON s.id = ss.student_id AND ss.academic_year_id = ? 
             WHERE s.unit_id = ? AND s.status = 'Aktif' 
             GROUP BY s.id ORDER BY c.name ASC, s.nama ASC",
            [$taId, $unitId]
        );

        $this->view('tahfidz/baseline', [
            'pageTitle' => 'Baseline Tahfidz Siswa (3x Setahun - Dokumen Administrasi No. 11)',
            'students'  => $students
        ]);
    }

    public function rekapSiswa(): void {
        $this->requireRole(['koor_tahfidz', 'kepala_sekolah', 'deputi_pendidikan']);
        self::ensureTahsinColumns();
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();

        $rekap = Database::fetchAll(
            "SELECT s.id, s.nama, s.nis, c.name as class_name, h.name as halaqah_name, 
                    SUM(ss.lines_count) as total_lines, 
                    COUNT(ss.id) as setoran_count, 
                    MAX(ss.is_completed) as is_tuntas,
                    ROUND(AVG(ss.tahfidz_score), 1) as avg_tahfidz_score,
                    ROUND(AVG(ss.tahsin_score), 1) as avg_tahsin_score,
                    SUBSTRING_INDEX(GROUP_CONCAT(ss.tahsin_level ORDER BY ss.id DESC SEPARATOR '||'), '||', 1) as latest_tahsin_level
             FROM students s 
             LEFT JOIN class_students cs ON s.id = cs.student_id AND cs.status = 'Aktif' 
             LEFT JOIN classes c ON cs.class_id = c.id 
             LEFT JOIN tahfidz_halaqah_members hm ON s.id = hm.student_id 
             LEFT JOIN tahfidz_halaqah h ON hm.halaqah_id = h.id 
             LEFT JOIN tahfidz_setoran_siswa ss ON s.id = ss.student_id AND ss.academic_year_id = ? 
             WHERE s.unit_id = ? AND s.status = 'Aktif' 
             GROUP BY s.id ORDER BY c.name ASC, s.nama ASC",
            [$taId, $unitId]
        );

        $this->view('tahfidz/rekap_siswa', [
            'pageTitle' => 'Monitoring Capaian & Rekapitulasi Tahfidz & Tahsin Santri',
            'rekap'     => $rekap
        ]);
    }

    public function printRaporTahfidz(string $id): void {
        $this->requireRole(['guru_tahfidz', 'koordinator_tahfidz', 'tutor_siswa', 'walas', 'kepala_sekolah', 'orang_tua']);
        self::ensureTahsinColumns();
        $studentId = (int)$id;
        $taId = Auth::academicYearId();

        $student = Database::fetch(
            "SELECT s.*, c.name as class_name, u.name as unit_name, 
                    u.kop_title, u.kop_subtitle, u.address, u.phone, u.email,
                    ay.name as academic_year_name, h.name as halaqah_name, e.nama as tutor_name 
             FROM students s 
             JOIN units u ON s.unit_id = u.id 
             JOIN class_students cs ON s.id = cs.student_id AND cs.status = 'Aktif' 
             JOIN classes c ON cs.class_id = c.id 
             JOIN academic_years ay ON cs.academic_year_id = ay.id 
             LEFT JOIN tahfidz_halaqah_members hm ON s.id = hm.student_id 
             LEFT JOIN tahfidz_halaqah h ON hm.halaqah_id = h.id 
             LEFT JOIN employees e ON h.tutor_employee_id = e.id 
             WHERE s.id = ?",
            [$studentId]
        );

        if (!$student) {
            die('Data santri tidak ditemukan.');
        }
        $this->assertStudentAccess($studentId);

        $setorans = Database::fetchAll(
            "SELECT ss.*, ms1.name_id as surah_start_name, ms2.name_id as surah_end_name 
             FROM tahfidz_setoran_siswa ss 
             LEFT JOIN mushaf_surahs ms1 ON ss.surah_start = ms1.surah_number 
             LEFT JOIN mushaf_surahs ms2 ON ss.surah_end = ms2.surah_number 
             WHERE ss.student_id = ? AND ss.academic_year_id = ? 
             ORDER BY ss.month_num ASC, ss.id ASC",
            [$studentId, $taId]
        );

        $exams = Database::fetchAll(
            "SELECT te.*, exm.nama as examiner_name 
             FROM tahfidz_exams te 
             LEFT JOIN employees exm ON te.examiner_id = exm.id 
             WHERE te.student_id = ? AND te.academic_year_id = ? 
             ORDER BY te.juz_number ASC",
            [$studentId, $taId]
        );

        $kop = ExportHelper::renderKop($student);
        $totalLines = array_sum(array_column($setorans, 'lines_count'));
        $totalHalaman = round($totalLines / 15, 1);

        $tahfidzScores = array_values(array_filter(array_column($setorans, 'tahfidz_score'), fn($v) => $v !== null && $v !== ''));
        $tahsinScores = array_values(array_filter(array_column($setorans, 'tahsin_score'), fn($v) => $v !== null && $v !== ''));
        $avgTahfidz = count($tahfidzScores) > 0 ? round(array_sum($tahfidzScores) / count($tahfidzScores), 1) : '-';
        $avgTahsin = count($tahsinScores) > 0 ? round(array_sum($tahsinScores) / count($tahsinScores), 1) : '-';

        $html = "
        <html>
        <head>
            <style>
                body { font-family: Helvetica, Arial, sans-serif; font-size: 11px; color: #1e293b; line-height: 1.4; }
                .title-doc { text-align: center; font-size: 13px; font-weight: bold; margin: 10px 0; text-transform: uppercase; }
                .meta-table { width: 100%; margin-bottom: 12px; }
                .meta-table td { padding: 3px; vertical-align: top; }
                .table-data { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
                .table-data th, .table-data td { border: 1px solid #94a3b8; padding: 6px; }
                .table-data th { background: #f1f5f9; text-align: center; font-weight: bold; }
                .signatures { width: 100%; margin-top: 30px; border-collapse: collapse; page-break-inside: avoid; }
                .sig-box { width: 50%; text-align: center; vertical-align: top; }
            </style>
        </head>
        <body>
            {$kop}
            <div class='title-doc'>LAPORAN CAPAIAN MUTABA'AH TAHFIDZ &amp; TAHSIN AL-QUR'AN SANTRI<br><span style='font-size: 10px; font-weight: normal;'>Tahun Pelajaran: {$student['academic_year_name']}</span></div>

            <table class='meta-table'>
                <tr>
                    <td width='18%'><strong>Nama Santri</strong></td><td width='2%'>:</td><td width='40%'>{$student['nama']}</td>
                    <td width='18%'><strong>Kelas</strong></td><td width='2%'>:</td><td width='20%'>{$student['class_name']}</td>
                </tr>
                <tr>
                    <td><strong>NIS</strong></td><td>:</td><td>{$student['nis']}</td>
                    <td><strong>Kelompok Halaqah</strong></td><td>:</td><td>" . ($student['halaqah_name'] ?: 'Umum') . "</td>
                </tr>
                <tr>
                    <td><strong>Satuan Unit</strong></td><td>:</td><td>{$student['unit_name']}</td>
                    <td><strong>Guru Pembimbing</strong></td><td>:</td><td>" . ($student['tutor_name'] ?: '-') . "</td>
                </tr>
            </table>

            <div style='font-weight: bold; margin-bottom: 6px;'>I. Rekapitulasi Riwayat Setoran Hafalan &amp; Penilaian Tahsin:</div>
            <table class='table-data'>
                <thead>
                    <tr>
                        <th width='4%'>No</th>
                        <th>Bulan</th>
                        <th>Jangkauan Hafalan</th>
                        <th>Jumlah Baris</th>
                        <th>Materi Tahsin</th>
                        <th>Nilai Tahfidz</th>
                        <th>Nilai Tahsin</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>";

        if (empty($setorans)) {
            $html .= "<tr><td colspan='8' align='center' style='padding: 12px; color: #64748b;'>Belum ada data setoran tahfidz &amp; tahsin yang dicatat.</td></tr>";
        } else {
            foreach ($setorans as $idx => $st) {
                $monthName = SecurityHelper::getNamaBulan((int)$st['month_num']);
                $isPass = $st['is_completed'] ? '<span style="color: green; font-weight: bold;">Tuntas Target</span>' : 'Berproses';
                $tLvl = htmlspecialchars($st['tahsin_level'] ?? 'Al-Qur\'an Tartil');
                $tFidScore = $st['tahfidz_score'] !== null ? number_format((float)$st['tahfidz_score'], 1) : '-';
                $tSinScore = $st['tahsin_score'] !== null ? number_format((float)$st['tahsin_score'], 1) : '-';
                $html .= "<tr>
                    <td align='center'>" . ($idx + 1) . "</td>
                    <td align='center'>{$monthName}</td>
                    <td>{$st['surah_start_name']}:{$st['ayah_start']} s/d {$st['surah_end_name']}:{$st['ayah_end']} (Hal. {$st['page_start']}-{$st['page_end']})</td>
                    <td align='center'><strong>{$st['lines_count']}</strong></td>
                    <td align='center'>{$tLvl}</td>
                    <td align='center'><strong>{$tFidScore}</strong></td>
                    <td align='center'><strong>{$tSinScore}</strong></td>
                    <td align='center'>{$isPass}</td>
                </tr>";
            }
        }

        $html .= "
                    <tr style='background: #f8fafc; font-weight: bold;'>
                        <td colspan='3' align='right'>TOTAL &amp; RATA-RATA CAPAIAN :</td>
                        <td align='center' style='color: #0f766e;'>{$totalLines} Baris (&plusmn;{$totalHalaman} Hal)</td>
                        <td align='right'>Rata-rata Nilai:</td>
                        <td align='center' style='color: #1e3a8a;'>{$avgTahfidz}</td>
                        <td align='center' style='color: #0d9488;'>{$avgTahsin}</td>
                        <td align='center'>-</td>
                    </tr>
                </tbody>
            </table>

            <div style='font-weight: bold; margin-bottom: 6px;'>II. Hasil Ujian Tahfidz &amp; Tahsin Bersertifikasi:</div>
            <table class='table-data'>
                <thead>
                    <tr>
                        <th width='5%'>No</th>
                        <th>Juz Diujikan</th>
                        <th>Tanggal Ujian</th>
                        <th>Penguji (Tutor Siswa)</th>
                        <th>Nilai Tahfidz</th>
                        <th>Nilai Tahsin/Tajwid</th>
                        <th>Status Kelulusan</th>
                    </tr>
                </thead>
                <tbody>";

        if (empty($exams)) {
            $html .= "<tr><td colspan='7' align='center' style='padding: 12px; color: #64748b;'>Belum ada riwayat ujian tahfidz.</td></tr>";
        } else {
            foreach ($exams as $idx => $ex) {
                $tgl = $ex['exam_date'] ? SecurityHelper::formatTanggalIndo($ex['exam_date']) : '-';
                $score = $ex['score'] !== null ? $ex['score'] : '-';
                $tahsinScoreEx = $ex['tahsin_score'] !== null ? $ex['tahsin_score'] : $score;
                $statusColor = match($ex['status']) {
                    'Lulus' => 'color: green; font-weight: bold;',
                    'Tidak Lulus' => 'color: red; font-weight: bold;',
                    default => 'color: #d97706;'
                };
                $html .= "<tr>
                    <td align='center'>" . ($idx + 1) . "</td>
                    <td align='center'><strong>Juz {$ex['juz_number']}</strong></td>
                    <td align='center'>{$tgl}</td>
                    <td>" . ($ex['examiner_name'] ?: '-') . "</td>
                    <td align='center'><strong>{$score}</strong></td>
                    <td align='center'><strong>{$tahsinScoreEx}</strong></td>
                    <td align='center' style='{$statusColor}'>{$ex['status']}</td>
                </tr>";
            }
        }

        $html .= "
                </tbody>
            </table>

            <table class='signatures'>
                <tr>
                    <td class='sig-box'>
                        Mengetahui,<br><strong>Orang Tua / Wali Santri</strong><br><br><br><br>
                        ( .................................................... )
                    </td>
                    <td class='sig-box'>
                        Batam, " . SecurityHelper::formatTanggalIndo(date('Y-m-d')) . "<br>
                        <strong>Guru Pembimbing Tahfidz</strong><br><br><br><br>
                        <strong>( " . ($student['tutor_name'] ?: 'Guru Tahfidz') . " )</strong>
                    </td>
                </tr>
            </table>
        </body>
        </html>";

        ExportHelper::pdf($html, 'Rapor_Tahfidz_' . $student['nis'] . '_' . date('Ymd'), 'A4', 'portrait', true);
    }

    // --- 5. API MUSHAF LINES CALCULATION ---
    public function apiCalculateLines(): void {
        header('Content-Type: application/json');
        $s1 = (int)($_GET['surah_start'] ?? 114);
        $s2 = (int)($_GET['surah_end'] ?? 114);

        $row1 = Database::fetch("SELECT start_page, end_page FROM mushaf_surahs WHERE surah_number = ?", [$s1]);
        $row2 = Database::fetch("SELECT start_page, end_page FROM mushaf_surahs WHERE surah_number = ?", [$s2]);

        $pageStart = (int)($row1['start_page'] ?? 604);
        $pageEnd = (int)($row2['end_page'] ?? 604);
        if ($pageEnd < $pageStart) {
            $tmp = $pageStart; $pageStart = $pageEnd; $pageEnd = $tmp;
        }

        $pages = max(1, ($pageEnd - $pageStart + 1));
        $lines = $pages * 15;

        echo json_encode([
            'success'    => true,
            'page_start' => $pageStart,
            'page_end'   => $pageEnd,
            'pages'      => $pages,
            'lines'      => $lines,
            'is_juz'     => $lines >= 300,
            'is_half'    => $lines >= 150
        ]);
        exit;
    }

    /**
     * API Progres Highlight Mushaf Santri (Mushaf Madinah Interaktif)
     */
    public function apiStudentMushafProgress(): void {
        $this->requireRole(['guru_tahfidz', 'koor_tahfidz', 'kepala_sekolah', 'deputi_pendidikan', 'operator_yayasan']);
        self::ensureMushafLineColumns();
        header('Content-Type: application/json; charset=utf-8');

        $studentId = (int)($_GET['student_id'] ?? 0);
        if ($studentId <= 0) {
            echo json_encode(['ok' => false, 'message' => 'student_id tidak valid']);
            exit;
        }
        $this->assertStudentAccess($studentId);
        $taId = (int)Auth::academicYearId();

        $rows = Database::fetchAll(
            "SELECT id, month_num, page_start, line_start, page_end, line_end,
                    surah_start, ayah_start, surah_end, ayah_end, lines_count
             FROM tahfidz_setoran_siswa
             WHERE student_id = ? AND academic_year_id = ?
             ORDER BY id ASC",
            [$studentId, $taId]
        );

        $segments = [];
        $lastPage = 582; // Default awal Juz 30 bila belum ada setoran
        $lastLine = null;

        foreach ($rows as $r) {
            $ps = (int)($r['page_start'] ?? 0);
            $pe = (int)($r['page_end'] ?? 0);
            if ($ps <= 0 || $pe <= 0) continue;
            $ls = $r['line_start'] !== null ? (int)$r['line_start'] : 1;
            $le = $r['line_end'] !== null ? (int)$r['line_end'] : 15;
            $segments[] = [
                'id'          => (int)$r['id'],
                'month_num'   => (int)$r['month_num'],
                'page_start'  => $ps,
                'line_start'  => $ls,
                'page_end'    => $pe,
                'line_end'    => $le,
                'surah_start' => (int)$r['surah_start'],
                'ayah_start'  => (int)$r['ayah_start'],
                'surah_end'   => (int)$r['surah_end'],
                'ayah_end'    => (int)$r['ayah_end'],
                'lines_count' => (int)$r['lines_count'],
            ];
            $lastPage = $pe;
            $lastLine = $r['line_end'] !== null ? (int)$r['line_end'] : null;
        }

        echo json_encode([
            'ok'         => true,
            'student_id' => $studentId,
            'last_page'  => $lastPage,
            'last_line'  => $lastLine,
            'segments'   => $segments,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // --- 6. TARGET TAHUNAN CAPAIAN TAHFIDZ SISWA PER JENJANG/SATUAN ---
    public function targetSiswa(): void {
        $this->requireRole(['koor_tahfidz', 'kepala_sekolah', 'deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        self::ensureTargetEffectiveMonthsColumn();
        $taId = Auth::academicYearId();
        
        $userUnitId = (int)Auth::unitId();
        $activeRole = Auth::activeRoleName();
        $isGlobalExec = in_array($activeRole, ['direktur_pendidikan', 'operator_yayasan'], true);
        $isDeputi = ($activeRole === 'deputi_pendidikan');
        $isExecutive = $isGlobalExec || $isDeputi;

        if ($isGlobalExec) {
            $allowedUnits = Database::fetchAll("SELECT id, code, name FROM units WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id ASC");
            $allowedUnitIds = array_map('intval', array_column($allowedUnits, 'id'));
            $selectedUnitId = isset($_GET['unit_id']) ? (int)$_GET['unit_id'] : $userUnitId;
            if (!in_array($selectedUnitId, $allowedUnitIds, true) && !empty($allowedUnitIds)) {
                $selectedUnitId = $allowedUnitIds[0];
            }
            $canSwitchUnit = count($allowedUnits) > 1;
        } elseif ($isDeputi) {
            $allowedUnitIds = array_map('intval', DeputiController::getDeputiUnitIds((int)Auth::id()));
            $allowedUnits = !empty($allowedUnitIds)
                ? Database::fetchAll("SELECT id, code, name FROM units WHERE id IN (" . implode(',', array_fill(0, count($allowedUnitIds), '?')) . ") AND is_active = 1 AND deleted_at IS NULL ORDER BY id ASC", $allowedUnitIds)
                : [];
            $selectedUnitId = isset($_GET['unit_id']) ? (int)$_GET['unit_id'] : ($allowedUnitIds[0] ?? $userUnitId);
            if (!empty($allowedUnitIds) && !in_array($selectedUnitId, $allowedUnitIds, true)) {
                $selectedUnitId = $allowedUnitIds[0];
            }
            $canSwitchUnit = count($allowedUnits) > 1;
        } else {
            // koor_tahfidz & kepala_sekolah: dikunci ketat pada unit tempat bernaung (Auth::unitId())
            $selectedUnitId = $userUnitId;
            $allowedUnits = Database::fetchAll("SELECT id, code, name FROM units WHERE id = ?", [$selectedUnitId]);
            $canSwitchUnit = false;
        }

        // Definisi konfigurasi jenjang berdasarkan unit
        $unitConfigs = [
            1 => [
                'unit_id' => 1,
                'name' => 'KB Islam Al Kahfi Batam',
                'grades' => [
                    ['code' => 'KB', 'label' => 'Kelompok Bermain (KB)', 'default_lines' => 50, 'default_baseline' => 'Surah Pendek / Al-Fatihah', 'default_target' => '50 Baris (Surah Pendek)']
                ]
            ],
            2 => [
                'unit_id' => 2,
                'name' => 'TK & KB Islam Al Kahfi Batam',
                'grades' => [
                    ['code' => 'KB', 'label' => 'Kelompok Bermain (KB)', 'default_lines' => 50, 'default_baseline' => 'Surah Pendek / Al-Fatihah', 'default_target' => '50 Baris (Surah Pendek)'],
                    ['code' => 'TK A', 'label' => 'Taman Kanak-Kanak A (TK A)', 'default_lines' => 100, 'default_baseline' => 'An-Nas s.d Al-Fiil', 'default_target' => '100 Baris (An-Nas s.d Al-Fiil)'],
                    ['code' => 'TK B', 'label' => 'Taman Kanak-Kanak B (TK B)', 'default_lines' => 150, 'default_baseline' => 'An-Nas s.d At-Takatsur', 'default_target' => '150 Baris (An-Nas s.d At-Takatsur)']
                ]
            ],
            3 => [
                'unit_id' => 3,
                'name' => 'SD Islam Al Kahfi Batam',
                'grades' => [
                    ['code' => 'SD 1', 'label' => 'Kelas 1 SD', 'default_lines' => 300, 'default_baseline' => 'Surah An-Nas', 'default_target' => 'Juz 30 (300 Baris)'],
                    ['code' => 'SD 2', 'label' => 'Kelas 2 SD', 'default_lines' => 300, 'default_baseline' => 'Juz 30 Selesai', 'default_target' => 'Juz 29 (300 Baris)'],
                    ['code' => 'SD 3', 'label' => 'Kelas 3 SD', 'default_lines' => 300, 'default_baseline' => 'Juz 29 Selesai', 'default_target' => 'Juz 28 (300 Baris)'],
                    ['code' => 'SD 4', 'label' => 'Kelas 4 SD', 'default_lines' => 300, 'default_baseline' => 'Juz 28 Selesai', 'default_target' => 'Juz 1 (300 Baris)'],
                    ['code' => 'SD 5', 'label' => 'Kelas 5 SD', 'default_lines' => 300, 'default_baseline' => 'Juz 1 Selesai', 'default_target' => 'Juz 2 (300 Baris)'],
                    ['code' => 'SD 6', 'label' => 'Kelas 6 SD', 'default_lines' => 300, 'default_baseline' => 'Juz 2 Selesai', 'default_target' => 'Juz 3 (300 Baris)']
                ]
            ],
            4 => [
                'unit_id' => 4,
                'name' => 'SMP Islam Al Kahfi Batam',
                'grades' => [
                    ['code' => 'SMP 7', 'label' => 'Kelas 1 SMP (Kelas 7)', 'default_lines' => 450, 'default_baseline' => 'Juz 30 Selesai', 'default_target' => '1.5 Juz (450 Baris)'],
                    ['code' => 'SMP 8', 'label' => 'Kelas 2 SMP (Kelas 8)', 'default_lines' => 450, 'default_baseline' => 'Juz 1 - 2', 'default_target' => '1.5 Juz (450 Baris)'],
                    ['code' => 'SMP 9', 'label' => 'Kelas 3 SMP (Kelas 9)', 'default_lines' => 600, 'default_baseline' => 'Juz 3 - 4', 'default_target' => '2 Juz (600 Baris)']
                ]
            ],
            5 => [
                'unit_id' => 5,
                'name' => 'SMA Islam Al Kahfi Batam',
                'grades' => [
                    ['code' => 'SMA 10', 'label' => 'Kelas 1 SMA (Kelas 10)', 'default_lines' => 600, 'default_baseline' => 'Juz 1 - 3', 'default_target' => '2 Juz (600 Baris)'],
                    ['code' => 'SMA 11', 'label' => 'Kelas 2 SMA (Kelas 11)', 'default_lines' => 600, 'default_baseline' => 'Juz 4 - 5', 'default_target' => '2 Juz (600 Baris)'],
                    ['code' => 'SMA 12', 'label' => 'Kelas 3 SMA (Kelas 12)', 'default_lines' => 600, 'default_baseline' => 'Juz 6 - 7', 'default_target' => '2 Juz (600 Baris)']
                ]
            ]
        ];

        // Jika unit 1 (KB) pada mode eksekutif lama, atau cocokkan jenjang berdasarkan nama/kode unit
        $unitRow = Database::fetch("SELECT id, code, name FROM units WHERE id = ?", [$selectedUnitId]);
        $activeConfig = $unitConfigs[$selectedUnitId] ?? null;
        if (!$activeConfig && $unitRow) {
            $uText = strtoupper(($unitRow['code'] ?? '') . ' ' . ($unitRow['name'] ?? ''));
            if (str_contains($uText, 'SMA') || str_contains($uText, 'MA ')) {
                $activeConfig = $unitConfigs[5];
            } elseif (str_contains($uText, 'SMP') || str_contains($uText, 'MTS')) {
                $activeConfig = $unitConfigs[4];
            } elseif (str_contains($uText, 'TK') || str_contains($uText, 'KB')) {
                $activeConfig = $unitConfigs[2];
            } else {
                $activeConfig = $unitConfigs[3];
            }
        }
        if (!$activeConfig) {
            $activeConfig = $unitConfigs[3];
        }
        if ($unitRow) {
            $activeConfig['unit_id'] = (int)$unitRow['id'];
            $activeConfig['name'] = $unitRow['name'];
        }

        $savedTargets = Database::fetchAll(
            "SELECT * FROM tahfidz_targets WHERE academic_year_id = ? AND target_for = 'Siswa' AND unit_id = ?",
            [$taId, $selectedUnitId]
        );

        $targetsByGrade = [];
        foreach ($savedTargets as $st) {
            $targetsByGrade[$st['grade_or_employee_id']] = $st;
        }

        $this->view('tahfidz/target_siswa', [
            'pageTitle'      => 'Target Tahunan Capaian Tahfidz Santri',
            'activeConfig'   => $activeConfig,
            'selectedUnitId' => $selectedUnitId,
            'userUnitId'     => $userUnitId,
            'targetsByGrade' => $targetsByGrade,
            'allUnits'       => $allowedUnits,
            'canSwitchUnit'  => $canSwitchUnit,
            'isExecutive'    => $isExecutive
        ]);
    }

    public function saveTargetSiswa(): void {
        $this->requireRole(['koor_tahfidz', 'kepala_sekolah', 'deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        self::ensureTargetEffectiveMonthsColumn();
        $taId = Auth::academicYearId();
        $activeRole = Auth::activeRoleName();
        $unitId = (int)($_POST['unit_id'] ?? Auth::unitId());

        if (in_array($activeRole, ['koor_tahfidz', 'kepala_sekolah'], true)) {
            $unitId = (int)Auth::unitId();
        } elseif ($activeRole === 'deputi_pendidikan') {
            $deputiUnitIds = array_map('intval', DeputiController::getDeputiUnitIds((int)Auth::id()));
            if (!in_array($unitId, $deputiUnitIds, true)) {
                $this->setFlash('danger', 'Akses ditolak: Anda hanya dapat mengubah target tahfidz unit binaan Anda.');
                $this->redirect(Auth::baseUrl() . '/tahfidz/target-siswa');
                return;
            }
        }
        $grades = $_POST['grades'] ?? [];

        if (is_array($grades)) {
            foreach ($grades as $gradeCode => $val) {
                $targetLines = max(1, (int)($val['target_lines'] ?? 300));
                $effectiveMonths = max(1, min(12, (int)($val['effective_months'] ?? 10)));
                $baselineInfo = trim($val['baseline_info'] ?? '');
                $targetInfo = trim($val['target_info'] ?? '');

                $existing = Database::fetch(
                    "SELECT id FROM tahfidz_targets WHERE academic_year_id = ? AND target_for = 'Siswa' AND unit_id = ? AND grade_or_employee_id = ?",
                    [$taId, $unitId, (string)$gradeCode]
                );

                if ($existing) {
                    Database::execute(
                        "UPDATE tahfidz_targets SET target_lines = ?, effective_months = ?, baseline_info = ?, target_info = ? WHERE id = ?",
                        [$targetLines, $effectiveMonths, $baselineInfo, $targetInfo, $existing['id']]
                    );
                } else {
                    Database::execute(
                        "INSERT INTO tahfidz_targets (academic_year_id, target_for, unit_id, grade_or_employee_id, target_lines, effective_months, baseline_info, target_info) 
                         VALUES (?, 'Siswa', ?, ?, ?, ?, ?, ?)",
                        [$taId, $unitId, (string)$gradeCode, $targetLines, $effectiveMonths, $baselineInfo, $targetInfo]
                    );
                }
            }

            // Rekalkulasi ulang nilai Tahfidz (Rumus A) untuk seluruh setoran santri unit & TA aktif agar selalu sinkron dengan target/bulan efektif terbaru
            $existingStudentMonths = Database::fetchAll(
                "SELECT DISTINCT ss.student_id, ss.month_num
                 FROM tahfidz_setoran_siswa ss
                 JOIN students s ON ss.student_id = s.id
                 WHERE s.unit_id = ? AND ss.academic_year_id = ?",
                [$unitId, $taId]
            );
            foreach ($existingStudentMonths as $esm) {
                self::recalculateStudentMonthlyTahfidzScores((int)$esm['student_id'], $unitId, (int)$taId, (int)$esm['month_num']);
            }

            AuditLog::log('UPDATE_TAHFIDZ_TARGET_SISWA', 'tahfidz_targets', $unitId, null, [
                'unit_id' => $unitId, 'ta_id' => $taId, 'grades_count' => count($grades)
            ]);
            $this->setFlash('success', 'Target tahunan capaian tahfidz santri berhasil disimpan.');
        } else {
            $this->setFlash('danger', 'Tidak ada data target yang disimpan.');
        }

        $this->redirect(Auth::baseUrl() . '/tahfidz/target-siswa?unit_id=' . $unitId);
    }
}
