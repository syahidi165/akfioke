<?php
// app/Controllers/AkfiController.php
namespace App\Controllers;

use Core\Controller;
use Core\Auth;
use Core\Database;
use Core\AuditLog;
use Core\ExportHelper;
use Core\SecurityHelper;
use Core\Notification;

class AkfiController extends Controller {

    // --- 1. PENILAIAN PRIBADI (SELF ASSESSMENT & STATUS) ---
    public static function ensureUnitScopedUniqueKey(): void {
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;
        try {
            $indexes = Database::fetchAll("SHOW INDEX FROM `akfi_assessments`");
            $indexNames = array_values(array_unique(array_column($indexes, 'Key_name')));
            if (!in_array('uq_emp_unit_akfi_year', $indexNames, true)) {
                Database::execute("ALTER TABLE `akfi_assessments` ADD UNIQUE KEY `uq_emp_unit_akfi_year` (`employee_id`, `unit_id`, `academic_year_id`)");
            }
            if (in_array('uq_emp_akfi_year', $indexNames, true)) {
                Database::execute("ALTER TABLE `akfi_assessments` DROP INDEX `uq_emp_akfi_year`");
            }
        } catch (\Throwable $e) {
            error_log('Gagal memastikan indeks uq_emp_unit_akfi_year pada akfi_assessments: ' . $e->getMessage());
        }
    }

    private function calculateGradeFromScore(float $score, ?array $tpl = null): string {
        $aMin = isset($tpl['grade_a_min']) ? (float)$tpl['grade_a_min'] : 90.0;
        $bMin = isset($tpl['grade_b_min']) ? (float)$tpl['grade_b_min'] : 80.0;
        $cMin = isset($tpl['grade_c_min']) ? (float)$tpl['grade_c_min'] : 70.0;
        $dMin = isset($tpl['grade_d_min']) ? (float)$tpl['grade_d_min'] : 60.0;
        if ($score >= $aMin) return 'A';
        if ($score >= $bMin) return 'B';
        if ($score >= $cMin) return 'C';
        if ($score >= $dMin) return 'D';
        return 'E';
    }

    /**
     * Ambil seluruh satuan pendidikan penugasan pegawai (Unit Induk + penugasan Lintas Unit aktif).
     */
    private function getEmployeeAssignedUnits(array $emp): array {
        $homebaseUnitId = (int)($emp['unit_id'] ?? 0);
        $userId = (int)($emp['user_id'] ?? 0);
        $assigned = [];

        if ($homebaseUnitId > 0) {
            $uHome = Database::fetch("SELECT id, code, name, level FROM units WHERE id = ?", [$homebaseUnitId]);
            if ($uHome) {
                $assigned[$homebaseUnitId] = [
                    'unit_id'       => $homebaseUnitId,
                    'unit_code'     => $uHome['code'] ?? '',
                    'unit_name'     => $uHome['name'] ?? ('Unit #' . $homebaseUnitId),
                    'unit_level'    => $uHome['level'] ?? '',
                    'is_homebase'   => true,
                    'roles'         => [],
                    'role_displays' => []
                ];
            }
        }

        if ($userId > 0) {
            try {
                \App\Controllers\MasterController::ensureUserRolesUnitColumn();
                $roleRows = Database::fetchAll(
                    "SELECT ur.unit_id, r.name as role_name, r.display_name as role_display,
                            u.code as unit_code, u.name as unit_name, u.level as unit_level
                     FROM user_roles ur
                     JOIN roles r ON ur.role_id = r.id
                     LEFT JOIN units u ON ur.unit_id = u.id
                     WHERE ur.user_id = ?
                     ORDER BY COALESCE(ur.unit_id, 0) ASC, ur.is_primary DESC",
                    [$userId]
                );
                foreach ($roleRows as $rr) {
                    $uId = !empty($rr['unit_id']) ? (int)$rr['unit_id'] : $homebaseUnitId;
                    if ($uId <= 0 || empty($rr['role_name'])) {
                        continue;
                    }
                    if (!isset($assigned[$uId])) {
                        if (empty($rr['unit_name'])) {
                            $uRow = Database::fetch("SELECT id, code, name, level FROM units WHERE id = ?", [$uId]);
                            if (!$uRow) continue;
                            $rr['unit_code'] = $uRow['code'];
                            $rr['unit_name'] = $uRow['name'];
                            $rr['unit_level'] = $uRow['level'];
                        }
                        $assigned[$uId] = [
                            'unit_id'       => $uId,
                            'unit_code'     => $rr['unit_code'] ?? '',
                            'unit_name'     => $rr['unit_name'] ?? ('Unit #' . $uId),
                            'unit_level'    => $rr['unit_level'] ?? '',
                            'is_homebase'   => ($uId === $homebaseUnitId),
                            'roles'         => [],
                            'role_displays' => []
                        ];
                    }
                    if (!in_array($rr['role_name'], $assigned[$uId]['roles'], true)) {
                        $assigned[$uId]['roles'][] = $rr['role_name'];
                        $assigned[$uId]['role_displays'][] = $rr['role_display'];
                    }
                }
            } catch (\Throwable $e) {
                // Abaikan jika user_roles.unit_id belum ada
            }
        }

        // Pastikan Unit Induk selalu berada di urutan pertama
        uasort($assigned, static function ($a, $b) {
            if ($a['is_homebase'] !== $b['is_homebase']) {
                return $a['is_homebase'] ? -1 : 1;
            }
            return $a['unit_id'] <=> $b['unit_id'];
        });

        return array_values($assigned);
    }

    /**
     * Hitung ringkasan nilai akhir rata-rata live untuk pegawai/KS yang memiliki >1 rapor unit pada TA yang sama.
     */
    private function computeCrossUnitAverageSummary(int $empId, int $taId): ?array {
        if ($empId <= 0 || $taId <= 0) {
            return null;
        }
        $rows = Database::fetchAll(
            "SELECT a.id, a.employee_id, a.unit_id, a.academic_year_id, a.template_id, a.status,
                    a.kinerja_score, a.sikap_score, a.absensi_score, a.total_score, a.letter_grade,
                    u.code as unit_code, u.name as unit_name,
                    e.unit_id as emp_homebase_unit_id,
                    t.position_name, t.position_code
             FROM akfi_assessments a
             JOIN employees e ON a.employee_id = e.id
             JOIN units u ON a.unit_id = u.id
             JOIN akfi_templates t ON a.template_id = t.id
             WHERE a.employee_id = ? AND a.academic_year_id = ?
             ORDER BY CASE WHEN a.unit_id = e.unit_id THEN 0 ELSE 1 END, u.id ASC",
            [$empId, $taId]
        );

        if (count($rows) <= 1) {
            return null;
        }

        $n = count($rows);
        $sumKinerja = 0.0;
        $sumSikap   = 0.0;
        $sumAbsensi = 0.0;
        $sumTotal   = 0.0;
        $finalCount = 0;
        $approvedCount = 0;

        foreach ($rows as &$r) {
            $sumKinerja += (float)$r['kinerja_score'];
            $sumSikap   += (float)$r['sikap_score'];
            $sumAbsensi += (float)$r['absensi_score'];
            $sumTotal   += (float)$r['total_score'];
            $r['is_homebase'] = ((int)$r['unit_id'] === (int)$r['emp_homebase_unit_id']);
            if ($r['status'] === 'Final') {
                $finalCount++;
                $approvedCount++;
            } elseif ($r['status'] === 'Disetujui_Atasan') {
                $approvedCount++;
            }
        }
        unset($r);

        $avgKinerja = round($sumKinerja / $n, 2);
        $avgSikap   = round($sumSikap / $n, 2);
        $avgAbsensi = round($sumAbsensi / $n, 2);
        $avgTotal   = round($sumTotal / $n, 2);

        return [
            'unit_count'     => $n,
            'assessments'    => $rows,
            'avg_kinerja'    => $avgKinerja,
            'avg_sikap'      => $avgSikap,
            'avg_absensi'    => $avgAbsensi,
            'avg_total'      => $avgTotal,
            'avg_grade'      => $this->calculateGradeFromScore($avgTotal),
            'final_count'    => $finalCount,
            'approved_count' => $approvedCount,
            'all_final'      => ($finalCount === $n)
        ];
    }

    public function pribadi(): void {
        $this->requireAuth();
        self::ensureUnitScopedUniqueKey();
        $userId = Auth::id();
        $taId = Auth::academicYearId();
        $unitId = Auth::unitId();

        $emp = Database::fetch(
            "SELECT e.*, u.name as unit_name 
             FROM employees e 
             LEFT JOIN units u ON e.unit_id = u.id 
             WHERE e.user_id = ? AND e.is_deleted = 0",
            [$userId]
        );
        if (!$emp) {
            $this->setFlash('warning', 'Profil data pegawai Anda belum terdaftar.');
            $this->redirect(Auth::baseUrl() . '/dashboard');
            return;
        }

        $empId = (int)$emp['id'];
        $assignedUnits = $this->getEmployeeAssignedUnits($emp);

        // Pastikan tiap unit penugasan memiliki record akfi_assessments di tahun ajaran aktif
        foreach ($assignedUnits as $au) {
            $uId = (int)$au['unit_id'];
            $existsUnit = Database::fetch(
                "SELECT id FROM akfi_assessments WHERE employee_id = ? AND unit_id = ? AND academic_year_id = ?",
                [$empId, $uId, $taId]
            );
            if (!$existsUnit) {
                $tplId = $this->matchTemplateForEmployee($emp, $uId, $au['roles'] ?? []);
                Database::execute(
                    "INSERT INTO akfi_assessments (employee_id, unit_id, academic_year_id, template_id, status)
                     VALUES (?, ?, ?, ?, 'Draft')",
                    [$empId, $uId, $taId, $tplId]
                );
            }
        }

        $requestedUnitId = (int)($_GET['unit_id'] ?? 0);
        $assignedUnitIds = array_column($assignedUnits, 'unit_id');
        if ($requestedUnitId > 0 && in_array($requestedUnitId, $assignedUnitIds, true)) {
            $targetUnitId = $requestedUnitId;
        } elseif ($unitId > 0 && in_array($unitId, $assignedUnitIds, true)) {
            $targetUnitId = $unitId;
        } elseif (!empty($emp['unit_id'])) {
            $targetUnitId = (int)$emp['unit_id'];
        } else {
            $targetUnitId = (int)($assignedUnitIds[0] ?? 0);
        }

        $assessment = Database::fetch(
            "SELECT a.*, t.position_name, t.bobot_kinerja, t.bobot_sikap, t.bobot_absensi,
                    sup.full_name as superior_name, hr.full_name as hr_name,
                    u.name as unit_name, ay.name as academic_year_name, ay.semester
             FROM akfi_assessments a
             JOIN akfi_templates t ON a.template_id = t.id
             LEFT JOIN units u ON a.unit_id = u.id
             LEFT JOIN academic_years ay ON a.academic_year_id = ay.id
             LEFT JOIN users sup ON a.superior_signed_by = sup.id
             LEFT JOIN users hr ON a.hr_signed_by = hr.id
             WHERE a.employee_id = ? AND a.unit_id = ? AND a.academic_year_id = ?",
            [$empId, $targetUnitId, $taId]
        );

        if (!$assessment) {
            $assessment = Database::fetch(
                "SELECT a.*, t.position_name, t.bobot_kinerja, t.bobot_sikap, t.bobot_absensi,
                        sup.full_name as superior_name, hr.full_name as hr_name,
                        u.name as unit_name, ay.name as academic_year_name, ay.semester
                 FROM akfi_assessments a
                 JOIN akfi_templates t ON a.template_id = t.id
                 LEFT JOIN units u ON a.unit_id = u.id
                 LEFT JOIN academic_years ay ON a.academic_year_id = ay.id
                 LEFT JOIN users sup ON a.superior_signed_by = sup.id
                 LEFT JOIN users hr ON a.hr_signed_by = hr.id
                 WHERE a.employee_id = ? AND a.academic_year_id = ?
                 ORDER BY CASE WHEN a.unit_id = ? THEN 0 ELSE 1 END, a.id ASC LIMIT 1",
                [$empId, $taId, $emp['unit_id'] ?? 0]
            );
        }

        // Koreksi otomatis ringan jika draf KB/TK masih kosong namun sempat tercatat sebagai GURU_WALAS (3)
        if ($assessment && ($assessment['status'] ?? '') === 'Draft' && empty($assessment['items_json']) && (int)$assessment['template_id'] === 3) {
            $uRolesForTarget = [];
            foreach ($assignedUnits as $au) {
                if ((int)$au['unit_id'] === (int)$assessment['unit_id']) {
                    $uRolesForTarget = $au['roles'] ?? [];
                    break;
                }
            }
            $expectedTplId = self::resolveTemplateForEmployee($emp, (int)$assessment['unit_id'], $uRolesForTarget);
            if ($expectedTplId === 4) {
                Database::execute("UPDATE akfi_assessments SET template_id = 4 WHERE id = ?", [(int)$assessment['id']]);
                $tplRow = Database::fetch("SELECT position_name, bobot_kinerja, bobot_sikap, bobot_absensi FROM akfi_templates WHERE id = 4");
                $assessment['template_id'] = 4;
                if ($tplRow) {
                    $assessment['position_name'] = $tplRow['position_name'];
                    $assessment['bobot_kinerja'] = $tplRow['bobot_kinerja'];
                    $assessment['bobot_sikap']   = $tplRow['bobot_sikap'];
                    $assessment['bobot_absensi'] = $tplRow['bobot_absensi'];
                }
            }
        }

        // Ambil item template indikator
        $items = Database::fetchAll(
            "SELECT * FROM akfi_template_items WHERE template_id = ? ORDER BY section ASC, order_num ASC",
            [$assessment['template_id']]
        );

        $savedItems = !empty($assessment['items_json']) ? json_decode($assessment['items_json'], true) : [];
        $autoData = $this->collectAutoData($assessment);
        $crossUnitAssignments = $this->getCrossUnitAssignments($userId, (int)($emp['unit_id'] ?? $assessment['unit_id'] ?? 0));
        $crossUnitSummary = $this->computeCrossUnitAverageSummary($empId, $taId);

        $this->view('akfi/pribadi', [
            'pageTitle'            => 'Penilaian Kinerja AKFI Pribadi',
            'employee'             => $emp,
            'assessment'           => $assessment,
            'items'                => $items,
            'savedItems'           => $savedItems,
            'autoData'             => $autoData,
            'crossUnitAssignments' => $crossUnitAssignments,
            'assignedUnits'        => $assignedUnits,
            'crossUnitSummary'     => $crossUnitSummary
        ]);
    }

    private function getCrossUnitAssignments(int $userId, int $homebaseUnitId): array {
        if ($userId <= 0) {
            return [];
        }
        try {
            \App\Controllers\MasterController::ensureUserRolesUnitColumn();
            return Database::fetchAll(
                "SELECT u.code as unit_code, u.name as unit_name, r.display_name as role_display, r.name as role_name
                 FROM user_roles ur
                 JOIN units u ON ur.unit_id = u.id
                 JOIN roles r ON ur.role_id = r.id
                 WHERE ur.user_id = ? AND ur.unit_id > 0 AND ur.unit_id != ?
                 ORDER BY u.id ASC, r.display_name ASC",
                [$userId, $homebaseUnitId]
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function selfSubmit(): void {
        $this->requireAuth();
        $assessmentId = (int)($_POST['assessment_id'] ?? 0);
        $selfScores = $_POST['self_score'] ?? [];
        $userId = Auth::id();

        $assessment = Database::fetch("SELECT * FROM akfi_assessments WHERE id = ?", [$assessmentId]);
        if (!$assessment) {
            $this->setFlash('danger', 'Penilaian tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/akfi/pribadi');
            return;
        }

        // Filter agar HANYA Bagian A yang diajukan mandiri oleh pegawai, Bagian B & C murni dari atasan
        $templateItems = Database::fetchAll(
            "SELECT id, section FROM akfi_template_items WHERE template_id = ?",
            [$assessment['template_id']]
        );
        $sectionAMap = [];
        foreach ($templateItems as $ti) {
            if ($ti['section'] === 'A') {
                $sectionAMap[$ti['id']] = true;
            }
        }

        // Simpan skor mandiri hanya untuk Bagian A
        $existingItems = !empty($assessment['items_json']) ? json_decode($assessment['items_json'], true) : [];
        foreach ($selfScores as $itemId => $val) {
            if (isset($sectionAMap[$itemId])) {
                $existingItems[$itemId]['self_score'] = (float)$val;
            } else {
                unset($existingItems[$itemId]['self_score']);
            }
        }

        Database::execute(
            "UPDATE akfi_assessments SET items_json = ?, self_submitted_at = NOW(), status = 'Diajukan' WHERE id = ?",
            [json_encode($existingItems), $assessmentId]
        );

        // Notifikasi ke Kepala Sekolah Unit (baik KS Induk maupun KS Rangkap/Lintas Unit)
        $unitId = (int)$assessment['unit_id'];
        $kepsekUser = Database::fetch(
            "SELECT u.id FROM users u 
             JOIN user_roles ur ON u.id = ur.user_id 
             JOIN roles r ON ur.role_id = r.id 
             JOIN employees e ON u.id = e.user_id 
             WHERE r.name = 'kepala_sekolah' AND e.is_deleted = 0 AND e.status = 'Aktif'
               AND ((e.unit_id = ? AND COALESCE(ur.unit_id, 0) = 0) OR ur.unit_id = ?)
             ORDER BY CASE WHEN e.unit_id = ? THEN 0 ELSE 1 END, ur.is_primary DESC
             LIMIT 1",
            [$unitId, $unitId, $unitId]
        );
        if ($kepsekUser) {
            Notification::send((int)$kepsekUser['id'], 'Pengajuan AKFI Baru', 'Pegawai telah mengajukan penilaian mandiri AKFI dan siap dinilai atasan.', 'info', '/akfi/assess/' . $assessmentId);
        }

        AuditLog::log('SELF_SUBMIT_AKFI', 'akfi_assessments', $assessmentId, null, ['self_scores' => count($selfScores), 'unit_id' => $unitId]);
        $this->setFlash('success', 'Penilaian mandiri berhasil diajukan ke atasan langsung.');
        $this->redirect(Auth::baseUrl() . '/akfi/pribadi?unit_id=' . $unitId);
    }

    // --- 2. PENILAIAN BAWAHAN (SUPERIOR DASHBOARD & FORM) ---
    public function penilaianBawahan(): void {
        $this->requireRole(['kepala_sekolah', 'waka_kurikulum', 'waka_kesiswaan', 'deputi_pendidikan', 'direktur_pendidikan', 'hrd', 'tata_usaha']);
        self::ensureUnitScopedUniqueKey();
        $unitId = Auth::unitId();
        $taId = Auth::academicYearId();
        $role = Auth::activeRoleName();

        if ($role === 'kepala_sekolah' || $role === 'waka_kurikulum' || $role === 'waka_kesiswaan') {
            // Auto-inisialisasi draft penilaian untuk semua bawahan aktif di unit ini (Unit Induk + Guru Lintas Unit)
            $activeSubordinates = Database::fetchAll(
                "SELECT e.* FROM employees e
                 WHERE e.unit_id = ? AND e.is_deleted = 0 AND e.status = 'Aktif'
                   AND e.position NOT LIKE '%Kepala Sekolah%' AND e.position NOT LIKE '%Kepsek%'
                   AND e.level_posisi NOT LIKE '%Kepala Sekolah%' AND e.level_posisi NOT LIKE '%Kepsek%' AND e.level_posisi NOT LIKE '%Kanit%'
                   AND e.level_posisi NOT LIKE '%Direktur%' AND e.position NOT LIKE '%Direktur%'",
                [$unitId]
            );

            foreach ($activeSubordinates as $sub) {
                $exists = Database::fetch(
                    "SELECT id FROM akfi_assessments WHERE employee_id = ? AND unit_id = ? AND academic_year_id = ?",
                    [$sub['id'], $unitId, $taId]
                );
                if (!$exists) {
                    $templateId = $this->matchTemplateForEmployee($sub, $unitId);
                    Database::execute(
                        "INSERT INTO akfi_assessments (employee_id, unit_id, academic_year_id, template_id, status)
                         VALUES (?, ?, ?, ?, 'Draft')",
                        [$sub['id'], $unitId, $taId, $templateId]
                    );
                }
            }

            // Guru / Staf Lintas Unit yang ditugaskan operasional pada unit ini (bukan sebagai Kepala Sekolah di unit ini)
            try {
                \App\Controllers\MasterController::ensureUserRolesUnitColumn();
                $crossSubs = Database::fetchAll(
                    "SELECT e.*, GROUP_CONCAT(DISTINCT r.name) as unit_role_names
                     FROM employees e
                     JOIN user_roles ur ON e.user_id = ur.user_id
                     JOIN roles r ON ur.role_id = r.id
                     WHERE ur.unit_id = ? AND e.unit_id != ?
                       AND e.is_deleted = 0 AND e.status = 'Aktif'
                       AND r.name != 'kepala_sekolah'
                       AND e.level_posisi NOT LIKE '%Direktur%' AND e.position NOT LIKE '%Direktur%'
                     GROUP BY e.id",
                    [$unitId, $unitId]
                );
                foreach ($crossSubs as $cSub) {
                    $existsCross = Database::fetch(
                        "SELECT id FROM akfi_assessments WHERE employee_id = ? AND unit_id = ? AND academic_year_id = ?",
                        [$cSub['id'], $unitId, $taId]
                    );
                    if (!$existsCross) {
                        $unitRolesArr = array_filter(explode(',', (string)($cSub['unit_role_names'] ?? '')));
                        $templateId = $this->matchTemplateForEmployee($cSub, $unitId, $unitRolesArr);
                        Database::execute(
                            "INSERT INTO akfi_assessments (employee_id, unit_id, academic_year_id, template_id, status)
                             VALUES (?, ?, ?, ?, 'Draft')",
                            [$cSub['id'], $unitId, $taId, $templateId]
                        );
                    }
                }
            } catch (\Throwable $e) {
                // Abaikan jika user_roles.unit_id belum ada
            }
        }

        $query = "SELECT a.*, e.nama, e.nipy, e.position, e.unit_id as emp_homebase_unit_id,
                         u.name as unit_name, hu.name as homebase_unit_name, hu.code as homebase_unit_code,
                         t.position_name, t.position_code
                  FROM akfi_assessments a
                  JOIN employees e ON a.employee_id = e.id
                  JOIN units u ON a.unit_id = u.id
                  LEFT JOIN units hu ON e.unit_id = hu.id
                  JOIN akfi_templates t ON a.template_id = t.id
                  WHERE a.academic_year_id = ? ";
        $params = [$taId];

        if ($role === 'kepala_sekolah' || $role === 'waka_kurikulum' || $role === 'waka_kesiswaan') {
            $query .= "AND a.unit_id = ?
                       AND e.is_deleted = 0
                       AND e.status = 'Aktif'
                       AND t.position_code NOT LIKE 'KANIT%'
                       AND e.position NOT LIKE '%Direktur%'
                       AND e.level_posisi NOT LIKE '%Direktur%' ";
            $params[] = $unitId;
        } elseif ($role === 'deputi_pendidikan' || $role === 'direktur_pendidikan' || $role === 'hrd') {
            $query .= "AND e.is_deleted = 0 ";
            if (!empty($_GET['unit_id'])) {
                $query .= "AND a.unit_id = ? ";
                $params[] = (int)$_GET['unit_id'];
            }
        }

        $sortByRaw = trim($_GET['sort_by'] ?? '');
        $sortOrder = strtolower(trim($_GET['sort_order'] ?? ''));

        // Parse format total_asc, sikap_desc, dll
        if (str_ends_with($sortByRaw, '_asc')) {
            $sortBy = substr($sortByRaw, 0, -4);
            $sortOrder = 'asc';
        } elseif (str_ends_with($sortByRaw, '_desc')) {
            $sortBy = substr($sortByRaw, 0, -5);
            $sortOrder = 'desc';
        } else {
            $sortBy = $sortByRaw;
        }

        // Backward compatibility for sort_sikap
        $sortSikap = trim($_GET['sort_sikap'] ?? '');
        if (!empty($sortSikap)) {
            $sortBy = 'sikap';
            $sortOrder = ($sortSikap === 'lowest' || $sortSikap === 'asc') ? 'asc' : 'desc';
        }

        if (empty($sortOrder)) {
            $sortOrder = ($sortBy === 'nama') ? 'asc' : 'desc';
        } elseif (!in_array($sortOrder, ['asc', 'desc'], true)) {
            $sortOrder = 'desc';
        }

        $filterStatus = trim($_GET['status'] ?? '');
        $filterGrade = trim($_GET['grade'] ?? '');
        $filterTemplate = (int)($_GET['template_id'] ?? 0);
        $search = trim($_GET['q'] ?? '');

        if ($filterStatus !== '') {
            $query .= "AND a.status = ? ";
            $params[] = $filterStatus;
        }

        if ($filterGrade !== '') {
            $query .= "AND a.letter_grade = ? ";
            $params[] = $filterGrade;
        }

        if ($filterTemplate > 0) {
            $query .= "AND a.template_id = ? ";
            $params[] = $filterTemplate;
        }

        if ($search !== '') {
            $query .= "AND (e.nama LIKE ? OR e.nipy LIKE ? OR e.position LIKE ? OR t.position_name LIKE ?) ";
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
        }

        // Pengurutan dinamis untuk seluruh komponen nilai AKFI
        $orderSql = match($sortBy) {
            'total'   => "a.total_score {$sortOrder}, e.nama ASC",
            'sikap'   => "a.sikap_score {$sortOrder}, e.nama ASC",
            'kinerja' => "a.kinerja_score {$sortOrder}, e.nama ASC",
            'absensi' => "a.absensi_score {$sortOrder}, e.nama ASC",
            'nama'    => "e.nama {$sortOrder}",
            'status'  => $sortOrder === 'asc' 
                ? "FIELD(a.status, 'Final', 'Disetujui_Atasan', 'Diajukan', 'Draft'), e.nama ASC"
                : "FIELD(a.status, 'Diajukan', 'Draft', 'Disetujui_Atasan', 'Final'), e.nama ASC",
            default   => "FIELD(a.status, 'Diajukan', 'Draft', 'Disetujui_Atasan', 'Final'), a.total_score DESC, e.nama ASC"
        };
        $query .= "ORDER BY " . $orderSql;

        $assessments = Database::fetchAll($query, $params);
        $empAvgCache = [];
        foreach ($assessments as &$assRow) {
            $eId = (int)$assRow['employee_id'];
            if (!array_key_exists($eId, $empAvgCache)) {
                $empAvgCache[$eId] = $this->computeCrossUnitAverageSummary($eId, $taId);
            }
            $assRow['cross_unit_summary'] = $empAvgCache[$eId];
        }
        unset($assRow);

        $templates = Database::fetchAll("SELECT id, position_name, position_code FROM akfi_templates ORDER BY position_name ASC");

        $this->view('akfi/penilaian_bawahan', [
            'pageTitle'      => 'Daftar Penilaian AKFI Bawahan',
            'assessments'    => $assessments,
            'templates'      => $templates,
            'sortBy'         => $sortBy,
            'sortOrder'      => $sortOrder,
            'sortSikap'      => $sortSikap,
            'filterStatus'   => $filterStatus,
            'filterGrade'    => $filterGrade,
            'filterTemplate' => $filterTemplate,
            'search'         => $search
        ]);
    }

    public function assessForm(string $id): void {
        $this->requireRole(['kepala_sekolah', 'waka_kurikulum', 'waka_kesiswaan', 'deputi_pendidikan', 'direktur_pendidikan']);
        $assessmentId = (int)$id;

        $assessment = Database::fetch(
            "SELECT a.*, e.nama, e.nipy, e.position, e.user_id, e.unit_id as emp_unit_id, u.name as unit_name, 
                    t.position_code, t.position_name, t.bobot_kinerja, t.bobot_sikap, t.bobot_absensi,
                    t.grade_a_min, t.grade_b_min, t.grade_c_min, t.grade_d_min, t.grade_e_min 
             FROM akfi_assessments a 
             JOIN employees e ON a.employee_id = e.id 
             JOIN units u ON a.unit_id = u.id 
             JOIN akfi_templates t ON a.template_id = t.id 
             WHERE a.id = ?",
            [$assessmentId]
        );

        if (!$assessment) {
            $this->setFlash('danger', 'Data penilaian tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/akfi/penilaian-bawahan');
            return;
        }

        $items = Database::fetchAll(
            "SELECT * FROM akfi_template_items WHERE template_id = ? ORDER BY section ASC, order_num ASC",
            [$assessment['template_id']]
        );

        $savedItems = !empty($assessment['items_json']) ? json_decode($assessment['items_json'], true) : [];

        // Auto-Data Collector: kalkulasi otomatis data riil dari sistem
        $autoData = $this->collectAutoData($assessment);
        $crossUnitAssignments = $this->getCrossUnitAssignments((int)($assessment['user_id'] ?? 0), (int)($assessment['emp_unit_id'] ?? $assessment['unit_id'] ?? 0));
        $crossUnitSummary = $this->computeCrossUnitAverageSummary((int)$assessment['employee_id'], (int)$assessment['academic_year_id']);

        $this->view('akfi/form_penilaian', [
            'pageTitle'            => 'Form Penilaian Kinerja AKFI: ' . $assessment['nama'],
            'assessment'           => $assessment,
            'items'                => $items,
            'savedItems'           => $savedItems,
            'autoData'             => $autoData,
            'crossUnitAssignments' => $crossUnitAssignments,
            'crossUnitSummary'     => $crossUnitSummary
        ]);
    }

    public function assessSave(): void {
        $this->requireRole(['kepala_sekolah', 'waka_kurikulum', 'waka_kesiswaan', 'deputi_pendidikan', 'direktur_pendidikan']);
        $assessmentId = (int)($_POST['assessment_id'] ?? 0);
        $actualVals = $_POST['actual_val'] ?? [];
        $superiorScores = $_POST['superior_score'] ?? [];
        $sikapRubrics = $_POST['sikap'] ?? [];
        $superiorNotes = trim($_POST['superior_notes'] ?? '');
        $userId = Auth::id();

        $assessment = Database::fetch(
            "SELECT a.*, t.bobot_kinerja, t.bobot_sikap, t.bobot_absensi,
                    t.grade_a_min, t.grade_b_min, t.grade_c_min, t.grade_d_min, t.grade_e_min
             FROM akfi_assessments a 
             JOIN akfi_templates t ON a.template_id = t.id 
             WHERE a.id = ?",
            [$assessmentId]
        );

        if (!$assessment) {
            $this->setFlash('danger', 'Penilaian tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/akfi/penilaian-bawahan');
            return;
        }

        $items = Database::fetchAll("SELECT * FROM akfi_template_items WHERE template_id = ?", [$assessment['template_id']]);
        $existingItems = !empty($assessment['items_json']) ? json_decode($assessment['items_json'], true) : [];

        // 1. Kalkulasi Kinerja & Absensi
        $totalKinerjaRaw = 0;
        $totalAbsensiRaw = 0;
        $hasSectionC = false;

        foreach ($items as $item) {
            $iId = $item['id'];
            $isSecC = ($item['section'] === 'C' || $item['category'] === 'Absensi');
            $actual = isset($actualVals[$iId]) && $actualVals[$iId] !== '' ? (float)$actualVals[$iId] : 0.0;
            $supScore = isset($superiorScores[$iId]) && $superiorScores[$iId] !== '' ? (float)$superiorScores[$iId] : $actual;

            // Penilaian atasan (superior_score) adalah penentu skor capaian
            $evalScore = $supScore;
            $target = (float)$item['target_val'];
            $weight = (float)$item['weight'];
            
            if ($item['direction'] === 'lower_better') {
                if ($target <= 0) {
                    // Target 0% (misal % Tunggakan sekolah target 0%)
                    if ($evalScore <= 0) {
                        $ratio = 1.0;
                    } else {
                        // Jika skor lebih besar maka point otomatis berkurang
                        $ratio = max(0.0, 1.0 - ($evalScore / 100.0));
                    }
                } else {
                    if ($isSecC) {
                        // Bagian C: Absensi & Kegiatan (Datang Terlambat, Pulang Cepat, Lupa Catat, Mangkir)
                        // Skor 0 = Poin maksimal (100%)
                        // Semakin besar nilai skor maka poin yang didapat semakin berkurang
                        // Batas maksimal target (misal 6): jika skor >= 6 otomatis poin 0
                        $ratio = max(0.0, ($target - $evalScore) / $target);
                    } else {
                        // Target > 0 toleransi kinerja (misal Turn Over Talent target <= 5%)
                        if ($evalScore <= $target) {
                            $ratio = 1.0;
                        } else {
                            $ratio = max(0.0, 1.0 - (($evalScore - $target) / $target));
                        }
                    }
                }
            } else {
                // Makin tinggi makin baik
                if ($target <= 0) {
                    $ratio = 1.0;
                } else {
                    $ratio = min(1.0, max(0.0, $evalScore / $target));
                }
            }

            $itemScore = round($ratio * $weight, 2);

            // Item Bagian A dihitung ke Bobot Kinerja, Bagian C dihitung ke Bobot Absensi
            if ($item['section'] === 'A') {
                $totalKinerjaRaw += $itemScore;
            } elseif ($item['section'] === 'C') {
                $totalAbsensiRaw += $itemScore;
                $hasSectionC = true;
            }

            $existingItems[$iId]['actual_val'] = $actual;
            $existingItems[$iId]['superior_score'] = $supScore;
            $existingItems[$iId]['final_item_score'] = $itemScore;
        }

        // Normalisasi Kinerja ke bobot_kinerja template
        $bobotKinerja = (float)$assessment['bobot_kinerja'];
        $kinerjaScore = min($bobotKinerja, round($totalKinerjaRaw, 2));

        // 2. Kalkulasi Sikap (Rubrik 1-5 scale)
        $sikapCount = count($sikapRubrics);
        $totalSikapRaw = array_sum(array_map('floatval', $sikapRubrics));
        $maxSikap = max(1, $sikapCount * 5);
        $bobotSikap = (float)$assessment['bobot_sikap'];
        $sikapScore = round(($totalSikapRaw / $maxSikap) * $bobotSikap, 2);

        // 3. Kalkulasi Absensi (Bagian C atau fallback data riil presensi sistem)
        $bobotAbsensi = (float)$assessment['bobot_absensi'];
        if ($hasSectionC) {
            $absensiScore = min($bobotAbsensi, round($totalAbsensiRaw, 2));
        } else {
            $autoData = $this->collectAutoData($assessment);
            $hadirPct = (float)($autoData['attendance_pct'] ?? 100);
            $absensiScore = round(($hadirPct / 100) * $bobotAbsensi, 2);
        }

        // 4. Total Nilai & Predikat
        $totalScore = round($kinerjaScore + $sikapScore + $absensiScore, 2);
        
        $grade = 'E';
        if ($totalScore >= (float)$assessment['grade_a_min']) {
            $grade = 'A';
        } elseif ($totalScore >= (float)$assessment['grade_b_min']) {
            $grade = 'B';
        } elseif ($totalScore >= (float)$assessment['grade_c_min']) {
            $grade = 'C';
        } elseif ($totalScore >= (float)$assessment['grade_d_min']) {
            $grade = 'D';
        }

        Database::execute(
            "UPDATE akfi_assessments SET 
                kinerja_score = ?, sikap_score = ?, absensi_score = ?, total_score = ?, letter_grade = ?, 
                superior_signed_by = ?, superior_signed_at = NOW(), 
                status = 'Disetujui_Atasan', superior_notes = ?, items_json = ? 
             WHERE id = ?",
            [$kinerjaScore, $sikapScore, $absensiScore, $totalScore, $grade, $userId, $superiorNotes, json_encode($existingItems), $assessmentId]
        );

        // Notifikasi ke Pegawai & Direktur HR
        $empUser = Database::fetch("SELECT user_id FROM employees WHERE id = ?", [$assessment['employee_id']]);
        if ($empUser && $empUser['user_id']) {
            Notification::send((int)$empUser['user_id'], 'Penilaian AKFI Disetujui Atasan', "Penilaian AKFI Anda telah diverifikasi oleh atasan dengan predikat {$grade} ({$totalScore}).", 'success', '/akfi/pribadi');
        }

        AuditLog::log('ASSESS_AKFI_SUPERIOR', 'akfi_assessments', $assessmentId, null, [
            'kinerja' => $kinerjaScore, 'sikap' => $sikapScore, 'absensi' => $absensiScore, 'total' => $totalScore, 'grade' => $grade
        ]);

        $this->setFlash('success', "Penilaian AKFI berhasil disimpan dan ditandatangani atasan (Skor Akhir: {$totalScore} - Predikat {$grade}).");
        $this->redirect(Auth::baseUrl() . '/akfi/penilaian-bawahan');
    }

    // --- 3. APPROVAL HR / DIREKTUR PENDIDIKAN / HRD YAYASAN ---
    public function approvalHr(): void {
        $this->requireRole(['direktur_pendidikan', 'deputi_pendidikan', 'hrd', 'operator_yayasan']);
        self::ensureUnitScopedUniqueKey();
        $taId = Auth::academicYearId();

        $assessments = Database::fetchAll(
            "SELECT a.*, e.nama, e.nipy, e.position, e.unit_id as emp_homebase_unit_id,
                    u.name as unit_name, hu.name as homebase_unit_name, t.position_name, t.position_code,
                    sup.full_name as superior_name, nsup.full_name as next_superior_name, hr.full_name as hr_name 
             FROM akfi_assessments a 
             JOIN employees e ON a.employee_id = e.id 
             JOIN units u ON a.unit_id = u.id 
             LEFT JOIN units hu ON e.unit_id = hu.id
             JOIN akfi_templates t ON a.template_id = t.id 
             LEFT JOIN users sup ON a.superior_signed_by = sup.id 
             LEFT JOIN users nsup ON a.next_superior_signed_by = nsup.id 
             LEFT JOIN users hr ON a.hr_signed_by = hr.id 
             WHERE a.academic_year_id = ? 
             ORDER BY FIELD(a.status, 'Disetujui_Atasan', 'Final', 'Diajukan', 'Draft'), e.nama ASC, a.unit_id ASC",
            [$taId]
        );

        $empAvgCache = [];
        foreach ($assessments as &$assRow) {
            $eId = (int)$assRow['employee_id'];
            if (!array_key_exists($eId, $empAvgCache)) {
                $empAvgCache[$eId] = $this->computeCrossUnitAverageSummary($eId, $taId);
            }
            $assRow['cross_unit_summary'] = $empAvgCache[$eId];
        }
        unset($assRow);

        $this->view('akfi/approval_hr', [
            'pageTitle'   => 'Verifikasi & Pengesahan Akhir AKFI (HRD & Pimpinan Yayasan)',
            'assessments' => $assessments
        ]);
    }

    public function hrSign(): void {
        $this->requireRole(['direktur_pendidikan', 'deputi_pendidikan', 'hrd', 'operator_yayasan']);
        $id = (int)($_POST['id'] ?? 0);
        $userId = Auth::id();
        $role = Auth::activeRoleName();

        if ($role === 'deputi_pendidikan') {
            Database::execute(
                "UPDATE akfi_assessments SET next_superior_signed_by = ?, next_superior_signed_at = NOW() WHERE id = ?",
                [$userId, $id]
            );
        } else {
            Database::execute(
                "UPDATE akfi_assessments SET hr_signed_by = ?, hr_signed_at = NOW(), status = 'Final' WHERE id = ?",
                [$userId, $id]
            );
        }

        $assessment = Database::fetch("SELECT * FROM akfi_assessments WHERE id = ?", [$id]);
        if ($assessment) {
            $emp = Database::fetch("SELECT user_id FROM employees WHERE id = ?", [$assessment['employee_id']]);
            if ($emp && $emp['user_id']) {
                Notification::send((int)$emp['user_id'], 'Rapor Kinerja AKFI Telah Disahkan', 'Rapor Kinerja AKFI Anda telah disahkan secara resmi oleh HRD / Pimpinan Yayasan.', 'success', '/akfi/pribadi');
            }
        }

        AuditLog::log('HR_SIGN_AKFI', 'akfi_assessments', $id, null, ['status' => 'Final', 'signed_by_role' => $role]);
        $this->setFlash('success', 'Rapor AKFI berhasil disahkan secara resmi.');
        $this->redirect(Auth::baseUrl() . '/akfi/approval-hr');
    }

    // --- 4. PRATINJAU AKFI KS / KANIT (DEPUTI DIREKTUR & DIREKTUR PENDIDIKAN) ---
    public function kanitPreview(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan', 'pembina_yayasan']);
        self::ensureUnitScopedUniqueKey();
        $taId = Auth::academicYearId();

        // Filter unit binaan jika Deputi Pendidikan yang mengakses
        if (Auth::hasRole('deputi_pendidikan')) {
            $deputiUnitIds = \App\Controllers\DeputiController::getDeputiUnitIds(Auth::id());
            if (empty($deputiUnitIds)) {
                $units = [];
            } else {
                $inClause = implode(',', array_map('intval', $deputiUnitIds));
                $units = Database::fetchAll("SELECT * FROM units WHERE id IN ($inClause) ORDER BY id ASC");
            }
        } else {
            $units = Database::fetchAll("SELECT * FROM units ORDER BY id ASC");
        }
        $kanitList = [];

        foreach ($units as $u) {
            $uId = (int)$u['id'];
            $ks = Database::fetch(
                "SELECT e.*, u.name as unit_name, u.code as unit_code,
                        (SELECT username FROM users WHERE id = e.user_id) as username
                 FROM employees e
                 JOIN units u ON e.unit_id = u.id
                 LEFT JOIN users usr ON e.user_id = usr.id
                 LEFT JOIN user_roles ur ON usr.id = ur.user_id
                 LEFT JOIN roles r ON ur.role_id = r.id AND r.name = 'kepala_sekolah'
                 WHERE e.is_deleted = 0 AND e.status = 'Aktif'
                   AND (
                       (e.unit_id = ? AND (
                           r.id IS NOT NULL 
                           OR e.level_posisi = 'Kepala Sekolah'
                           OR e.level_posisi LIKE '%Kepala Sekolah%'
                           OR e.level_posisi LIKE '%Kepsek%'
                           OR e.level_posisi LIKE '%Kanit%'
                           OR e.level_posisi LIKE '%Kepala Satuan%'
                       ))
                       OR (r.id IS NOT NULL AND ur.unit_id = ?)
                   )
                   AND e.level_posisi NOT LIKE '%Kepala Lab%'
                   AND e.level_posisi NOT LIKE '%Kepala Perpustakaan%'
                   AND e.level_posisi NOT LIKE '%Kepala TU%'
                   AND e.level_posisi NOT LIKE '%Kepala Tata Usaha%'
                   AND e.level_posisi NOT LIKE '%Kepala Bengkel%'
                   AND e.level_posisi NOT LIKE '%Kepala Ruang%'
                 ORDER BY (CASE WHEN e.unit_id = ? THEN 0 ELSE 1 END) ASC,
                          (CASE WHEN r.id IS NOT NULL THEN 1 WHEN e.level_posisi LIKE '%Kepala Sekolah%' THEN 2 ELSE 3 END) ASC
                 LIMIT 1",
                [$uId, $uId, $uId]
            );

            $assessment = null;
            $autoData = [];
            $crossUnitSummary = null;
            $isCrossUnit = false;

            if ($ks) {
                $isCrossUnit = ((int)$ks['unit_id'] !== $uId);
                $assessment = Database::fetch(
                    "SELECT a.*, t.position_name, t.bobot_kinerja, t.bobot_sikap, t.bobot_absensi,
                            t.grade_a_min, t.grade_b_min, t.grade_c_min, t.grade_d_min, t.grade_e_min,
                            sup.full_name as superior_name, hr.full_name as hr_name
                     FROM akfi_assessments a
                     JOIN akfi_templates t ON a.template_id = t.id
                     LEFT JOIN users sup ON a.superior_signed_by = sup.id
                     LEFT JOIN users hr ON a.hr_signed_by = hr.id
                     WHERE a.employee_id = ? AND a.unit_id = ? AND a.academic_year_id = ?",
                    [$ks['id'], $uId, $taId]
                );

                if (!$assessment) {
                    $templateId = $this->matchTemplateForEmployee($ks, $uId, ['kepala_sekolah']);
                    Database::execute(
                        "INSERT INTO akfi_assessments (employee_id, unit_id, academic_year_id, template_id, status) 
                         VALUES (?, ?, ?, ?, 'Draft')",
                        [$ks['id'], $uId, $taId, $templateId]
                    );
                    $newId = Database::lastInsertId();
                    $assessment = Database::fetch(
                        "SELECT a.*, t.position_name, t.bobot_kinerja, t.bobot_sikap, t.bobot_absensi,
                                t.grade_a_min, t.grade_b_min, t.grade_c_min, t.grade_d_min, t.grade_e_min
                         FROM akfi_assessments a
                         JOIN akfi_templates t ON a.template_id = t.id
                         WHERE a.id = ?",
                        [$newId]
                    );
                }

                $autoData = $this->collectAutoData($assessment);
                $crossUnitSummary = $this->computeCrossUnitAverageSummary((int)$ks['id'], $taId);
            }

            $kanitList[] = [
                'unit'             => $u,
                'ks'               => $ks,
                'assessment'       => $assessment,
                'autoData'         => $autoData,
                'isCrossUnit'      => $isCrossUnit,
                'crossUnitSummary' => $crossUnitSummary
            ];
        }

        $this->view('akfi/kanit_preview', [
            'pageTitle' => 'Pratinjau Kinerja AKFI Kepala Satuan Pendidikan (Kanit)',
            'kanitList' => $kanitList
        ]);
    }

    // --- 5. PENILAIAN SIKAP & KEPEMIMPINAN KS (DEPUTI & DIREKTUR PENDIDIKAN) ---
    public function penilaianSikapKs(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan']);
        self::ensureUnitScopedUniqueKey();
        $taId = Auth::academicYearId();
        $assessmentId = (int)($_GET['assessment_id'] ?? 0);
        $empId = (int)($_GET['emp_id'] ?? 0);
        $reqUnitId = (int)($_GET['unit_id'] ?? 0);

        $allUnits = Database::fetchAll("SELECT * FROM units WHERE deleted_at IS NULL AND UPPER(COALESCE(level, '')) != 'YAYASAN' ORDER BY id ASC");
        $allKs = [];
        foreach ($allUnits as $u) {
            $uId = (int)$u['id'];
            $ks = Database::fetch(
                "SELECT e.id as employee_id, e.nama, e.nipy, e.user_id, e.position, e.level_posisi, e.unit_id as homebase_unit_id,
                        hu.name as homebase_unit_name, hu.code as homebase_unit_code
                 FROM employees e
                 JOIN units hu ON e.unit_id = hu.id
                 LEFT JOIN users usr ON e.user_id = usr.id
                 LEFT JOIN user_roles ur ON usr.id = ur.user_id
                 LEFT JOIN roles r ON ur.role_id = r.id AND r.name = 'kepala_sekolah'
                 WHERE e.is_deleted = 0 AND e.status = 'Aktif'
                   AND (
                       (e.unit_id = ? AND (
                           r.id IS NOT NULL 
                           OR e.level_posisi = 'Kepala Sekolah'
                           OR e.level_posisi LIKE '%Kepala Sekolah%'
                           OR e.level_posisi LIKE '%Kepsek%'
                           OR e.level_posisi LIKE '%Kanit%'
                           OR e.level_posisi LIKE '%Kepala Satuan%'
                       ))
                       OR (r.id IS NOT NULL AND ur.unit_id = ?)
                   )
                   AND e.level_posisi NOT LIKE '%Kepala Lab%'
                   AND e.level_posisi NOT LIKE '%Kepala Perpustakaan%'
                   AND e.level_posisi NOT LIKE '%Kepala TU%'
                   AND e.level_posisi NOT LIKE '%Kepala Tata Usaha%'
                   AND e.level_posisi NOT LIKE '%Kepala Bengkel%'
                   AND e.level_posisi NOT LIKE '%Kepala Ruang%'
                 ORDER BY (CASE WHEN e.unit_id = ? THEN 0 ELSE 1 END) ASC,
                          (CASE WHEN r.id IS NOT NULL THEN 1 WHEN e.level_posisi LIKE '%Kepala Sekolah%' THEN 2 ELSE 3 END) ASC
                 LIMIT 1",
                [$uId, $uId, $uId]
            );
            if (!$ks) {
                continue;
            }
            $ass = Database::fetch(
                "SELECT id, total_score, letter_grade, sikap_score, status
                 FROM akfi_assessments
                 WHERE employee_id = ? AND unit_id = ? AND academic_year_id = ?",
                [(int)$ks['employee_id'], $uId, $taId]
            );
            if (!$ass) {
                $tplId = $this->matchTemplateForEmployee($ks, $uId, ['kepala_sekolah']);
                Database::execute(
                    "INSERT INTO akfi_assessments (employee_id, unit_id, academic_year_id, template_id, status)
                     VALUES (?, ?, ?, ?, 'Draft')",
                    [(int)$ks['employee_id'], $uId, $taId, $tplId]
                );
                $newAssId = Database::lastInsertId();
                $ass = Database::fetch(
                    "SELECT id, total_score, letter_grade, sikap_score, status FROM akfi_assessments WHERE id = ?",
                    [$newAssId]
                );
            }
            $allKs[] = [
                'employee_id'        => (int)$ks['employee_id'],
                'nama'               => $ks['nama'],
                'nipy'               => $ks['nipy'],
                'unit_id'            => $uId,
                'unit_name'          => $u['name'],
                'unit_code'          => $u['code'],
                'homebase_unit_id'   => (int)$ks['homebase_unit_id'],
                'homebase_unit_code' => $ks['homebase_unit_code'],
                'is_cross_unit'      => ((int)$ks['homebase_unit_id'] !== $uId),
                'assessment_id'      => (int)($ass['id'] ?? 0),
                'total_score'        => $ass['total_score'] ?? 0,
                'letter_grade'       => $ass['letter_grade'] ?? '-',
                'sikap_score'        => $ass['sikap_score'] ?? 0,
                'status'             => $ass['status'] ?? 'Draft'
            ];
        }

        $selectedAssessment = null;
        if ($assessmentId > 0) {
            $selectedAssessment = Database::fetch(
                "SELECT a.*, e.nama, e.nipy, e.level_posisi, e.unit_id as homebase_unit_id, u.name as unit_name, t.position_name, t.bobot_sikap,
                        t.grade_a_min, t.grade_b_min, t.grade_c_min, t.grade_d_min, t.grade_e_min
                 FROM akfi_assessments a
                 JOIN employees e ON a.employee_id = e.id
                 JOIN units u ON a.unit_id = u.id
                 JOIN akfi_templates t ON a.template_id = t.id
                 WHERE a.id = ?",
                [$assessmentId]
            );
        } elseif ($empId > 0) {
            $sqlSel = "SELECT a.*, e.nama, e.nipy, e.level_posisi, e.unit_id as homebase_unit_id, u.name as unit_name, t.position_name, t.bobot_sikap,
                              t.grade_a_min, t.grade_b_min, t.grade_c_min, t.grade_d_min, t.grade_e_min
                       FROM akfi_assessments a
                       JOIN employees e ON a.employee_id = e.id
                       JOIN units u ON a.unit_id = u.id
                       JOIN akfi_templates t ON a.template_id = t.id
                       WHERE a.employee_id = ? AND a.academic_year_id = ?";
            $selParams = [$empId, $taId];
            if ($reqUnitId > 0) {
                $sqlSel .= " AND a.unit_id = ?";
                $selParams[] = $reqUnitId;
            }
            $sqlSel .= " ORDER BY CASE WHEN a.unit_id = e.unit_id THEN 0 ELSE 1 END LIMIT 1";
            $selectedAssessment = Database::fetch($sqlSel, $selParams);
        } elseif (!empty($allKs)) {
            $firstKs = $allKs[0];
            if (!empty($firstKs['assessment_id'])) {
                $selectedAssessment = Database::fetch(
                    "SELECT a.*, e.nama, e.nipy, e.level_posisi, e.unit_id as homebase_unit_id, u.name as unit_name, t.position_name, t.bobot_sikap,
                            t.grade_a_min, t.grade_b_min, t.grade_c_min, t.grade_d_min, t.grade_e_min
                     FROM akfi_assessments a
                     JOIN employees e ON a.employee_id = e.id
                     JOIN units u ON a.unit_id = u.id
                     JOIN akfi_templates t ON a.template_id = t.id
                     WHERE a.id = ?",
                    [(int)$firstKs['assessment_id']]
                );
            }
        }

        $savedRubrics = [];
        $crossUnitSummary = null;
        if ($selectedAssessment) {
            if (!empty($selectedAssessment['items_json'])) {
                $json = json_decode($selectedAssessment['items_json'], true) ?: [];
                $savedRubrics = $json['sikap_ks'] ?? [];
            }
            $crossUnitSummary = $this->computeCrossUnitAverageSummary((int)$selectedAssessment['employee_id'], $taId);
        }

        $this->view('akfi/penilaian_sikap_ks', [
            'pageTitle'          => 'Instrumen Penilaian Sikap & Kepemimpinan Kepala Sekolah',
            'allKs'              => $allKs,
            'selectedAssessment' => $selectedAssessment,
            'savedRubrics'       => $savedRubrics,
            'crossUnitSummary'   => $crossUnitSummary
        ]);
    }

    public function saveSikapKs(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan']);
        $assessmentId = (int)($_POST['assessment_id'] ?? 0);
        $sikapRubrics = $_POST['sikap'] ?? [];
        $notes = trim($_POST['superior_notes'] ?? '');
        $userId = Auth::id();

        $assessment = Database::fetch(
            "SELECT a.*, t.bobot_kinerja, t.bobot_sikap, t.bobot_absensi,
                    t.grade_a_min, t.grade_b_min, t.grade_c_min, t.grade_d_min, t.grade_e_min
             FROM akfi_assessments a 
             JOIN akfi_templates t ON a.template_id = t.id 
             WHERE a.id = ?",
            [$assessmentId]
        );

        if (!$assessment) {
            $this->setFlash('danger', 'Data penilaian AKFI Kepala Sekolah tidak ditemukan.');
            $this->redirect(Auth::baseUrl() . '/akfi/kanit-preview');
            return;
        }

        // Kalkulasi Sikap Kepala Sekolah (Skala 1 - 5)
        $sikapCount = max(1, count($sikapRubrics));
        $totalSikapRaw = array_sum(array_map('floatval', $sikapRubrics));
        $maxSikap = $sikapCount * 5;
        $bobotSikap = (float)$assessment['bobot_sikap'];
        $sikapScore = round(($totalSikapRaw / $maxSikap) * $bobotSikap, 2);

        // Rekalkulasi Skor Total & Predikat
        $kinerjaScore = (float)$assessment['kinerja_score'];
        $absensiScore = (float)$assessment['absensi_score'];
        $totalScore = round($kinerjaScore + $sikapScore + $absensiScore, 2);

        $grade = 'E';
        if ($totalScore >= (float)$assessment['grade_a_min']) {
            $grade = 'A';
        } elseif ($totalScore >= (float)$assessment['grade_b_min']) {
            $grade = 'B';
        } elseif ($totalScore >= (float)$assessment['grade_c_min']) {
            $grade = 'C';
        } elseif ($totalScore >= (float)$assessment['grade_d_min']) {
            $grade = 'D';
        }

        // Simpan ke items_json
        $existingItems = !empty($assessment['items_json']) ? json_decode($assessment['items_json'], true) : [];
        $existingItems['sikap_ks'] = $sikapRubrics;

        Database::execute(
            "UPDATE akfi_assessments SET 
                sikap_score = ?, total_score = ?, letter_grade = ?, 
                superior_signed_by = ?, superior_signed_at = NOW(),
                superior_notes = ?, items_json = ? 
             WHERE id = ?",
            [$sikapScore, $totalScore, $grade, $userId, $notes, json_encode($existingItems), $assessmentId]
        );

        $emp = Database::fetch("SELECT user_id, nama FROM employees WHERE id = ?", [$assessment['employee_id']]);
        if ($emp && $emp['user_id']) {
            Notification::send((int)$emp['user_id'], 'Penilaian Sikap KS Telah Diisi', "Deputi Direktur telah mengisi instrumen penilaian sikap kepemimpinan AKFI Anda.", 'info', '/akfi/pribadi');
        }

        AuditLog::log('ASSESS_SIKAP_KS', 'akfi_assessments', $assessmentId, null, [
            'sikap_score' => $sikapScore, 'total_score' => $totalScore, 'grade' => $grade
        ]);

        $this->setFlash('success', "Penilaian Sikap & Kepemimpinan Kepala Sekolah {$emp['nama']} berhasil disimpan (Skor Sikap: {$sikapScore} / {$bobotSikap}).");
        $this->redirect(Auth::baseUrl() . '/akfi/kanit-preview');
    }

    // --- 6. REKAP YAYASAN & EXPORT XLSX ---
    public function rekapYayasan(): void {
        $this->requireRole(['direktur_pendidikan', 'deputi_pendidikan', 'hrd', 'operator_yayasan', 'pembina_yayasan']);
        $taId = Auth::academicYearId();

        // 1. Rekapitulasi per Satuan Pendidikan (Unit)
        $unitsSummary = Database::fetchAll(
            "SELECT 
                u.id, 
                u.name,
                (SELECT COUNT(*) FROM employees e WHERE e.unit_id = u.id AND (e.status = 'Aktif' OR e.status IS NULL) AND e.is_deleted = 0) as total_pegawai,
                COUNT(a.id) as total_dinilai,
                SUM(CASE WHEN a.status = 'Final' THEN 1 ELSE 0 END) as total_final,
                SUM(CASE WHEN a.status = 'Disetujui_Atasan' THEN 1 ELSE 0 END) as total_disetujui,
                SUM(CASE WHEN a.status = 'Draft' THEN 1 ELSE 0 END) as total_draft,
                AVG(a.total_score) as avg_score,
                SUM(CASE WHEN a.letter_grade = 'A' THEN 1 ELSE 0 END) as grade_a,
                SUM(CASE WHEN a.letter_grade = 'B' THEN 1 ELSE 0 END) as grade_b,
                SUM(CASE WHEN a.letter_grade = 'C' THEN 1 ELSE 0 END) as grade_c,
                SUM(CASE WHEN a.letter_grade IN ('D', 'E') THEN 1 ELSE 0 END) as grade_de
             FROM units u
             LEFT JOIN akfi_assessments a ON u.id = a.unit_id AND a.academic_year_id = ?
             GROUP BY u.id, u.name
             ORDER BY u.id ASC",
            [$taId]
        );

        // Tambahkan rekap Kantor Yayasan / Pusat (unit_id IS NULL) jika terdapat pegawai
        $pusatEmpCount = (int)(Database::fetch(
            "SELECT COUNT(*) as c FROM employees WHERE unit_id IS NULL AND (status = 'Aktif' OR status IS NULL) AND is_deleted = 0"
        )['c'] ?? 0);

        if ($pusatEmpCount > 0) {
            $pusatAkfi = Database::fetch(
                "SELECT 
                    COUNT(a.id) as total_dinilai,
                    SUM(CASE WHEN a.status = 'Final' THEN 1 ELSE 0 END) as total_final,
                    SUM(CASE WHEN a.status = 'Disetujui_Atasan' THEN 1 ELSE 0 END) as total_disetujui,
                    SUM(CASE WHEN a.status = 'Draft' THEN 1 ELSE 0 END) as total_draft,
                    AVG(a.total_score) as avg_score,
                    SUM(CASE WHEN a.letter_grade = 'A' THEN 1 ELSE 0 END) as grade_a,
                    SUM(CASE WHEN a.letter_grade = 'B' THEN 1 ELSE 0 END) as grade_b,
                    SUM(CASE WHEN a.letter_grade = 'C' THEN 1 ELSE 0 END) as grade_c,
                    SUM(CASE WHEN a.letter_grade IN ('D', 'E') THEN 1 ELSE 0 END) as grade_de
                 FROM akfi_assessments a
                 JOIN employees e ON a.employee_id = e.id
                 WHERE e.unit_id IS NULL AND a.academic_year_id = ?",
                [$taId]
            );

            $unitsSummary[] = [
                'id'              => 0,
                'name'            => 'KANTOR PUSAT & YAYASAN',
                'total_pegawai'   => $pusatEmpCount,
                'total_dinilai'   => (int)($pusatAkfi['total_dinilai'] ?? 0),
                'total_final'     => (int)($pusatAkfi['total_final'] ?? 0),
                'total_disetujui' => (int)($pusatAkfi['total_disetujui'] ?? 0),
                'total_draft'     => (int)($pusatAkfi['total_draft'] ?? 0),
                'avg_score'       => $pusatAkfi['avg_score'] ?? null,
                'grade_a'         => (int)($pusatAkfi['grade_a'] ?? 0),
                'grade_b'         => (int)($pusatAkfi['grade_b'] ?? 0),
                'grade_c'         => (int)($pusatAkfi['grade_c'] ?? 0),
                'grade_de'        => (int)($pusatAkfi['grade_de'] ?? 0),
            ];
        }

        // 2. Daftar Seluruh Pegawai Aktif Beserta Status Rapor AKFI (Digabung dengan Rata-Rata Live jika Lintas Unit)
        $rawEmployees = Database::fetchAll(
            "SELECT 
                e.id as employee_id,
                e.nama,
                e.nipy,
                e.level_posisi,
                e.unit_id,
                COALESCE(u.name, 'Kantor Yayasan') as unit_name
             FROM employees e
             LEFT JOIN units u ON e.unit_id = u.id
             WHERE e.is_deleted = 0 AND (e.status = 'Aktif' OR e.status IS NULL)
             ORDER BY COALESCE(u.id, 0) ASC, e.nama ASC"
        );

        $allAssRows = Database::fetchAll(
            "SELECT a.id, a.employee_id, a.unit_id, a.template_id, a.status,
                    a.kinerja_score, a.sikap_score, a.absensi_score, a.total_score, a.letter_grade,
                    u.code as unit_code, u.name as unit_name, t.position_name
             FROM akfi_assessments a
             JOIN units u ON a.unit_id = u.id
             JOIN akfi_templates t ON a.template_id = t.id
             WHERE a.academic_year_id = ?
             ORDER BY a.unit_id ASC, a.id ASC",
            [$taId]
        );
        $assByEmp = [];
        foreach ($allAssRows as $ar) {
            $assByEmp[(int)$ar['employee_id']][] = $ar;
        }

        $allEmployees = [];
        foreach ($rawEmployees as $empRow) {
            $eId = (int)$empRow['employee_id'];
            $empAssessments = $assByEmp[$eId] ?? [];
            usort($empAssessments, static function ($a, $b) use ($empRow) {
                $aHome = ((int)$a['unit_id'] === (int)$empRow['unit_id']) ? 0 : 1;
                $bHome = ((int)$b['unit_id'] === (int)$empRow['unit_id']) ? 0 : 1;
                return $aHome !== $bHome ? ($aHome <=> $bHome) : ((int)$a['unit_id'] <=> (int)$b['unit_id']);
            });

            $cntAss = count($empAssessments);
            if ($cntAss === 0) {
                $allEmployees[] = [
                    'employee_id'       => $eId,
                    'nama'              => $empRow['nama'],
                    'nipy'              => $empRow['nipy'],
                    'level_posisi'      => $empRow['level_posisi'],
                    'unit_id'           => $empRow['unit_id'],
                    'unit_name'         => $empRow['unit_name'],
                    'assessment_id'     => null,
                    'kinerja_score'     => 0,
                    'sikap_score'       => 0,
                    'absensi_score'     => 0,
                    'total_score'       => 0,
                    'letter_grade'      => '-',
                    'assessment_status' => 'Belum Dinilai',
                    'position_name'     => $empRow['level_posisi'],
                    'is_cross_unit_avg' => false,
                    'unit_breakdown'    => []
                ];
            } elseif ($cntAss === 1) {
                $one = $empAssessments[0];
                $allEmployees[] = [
                    'employee_id'       => $eId,
                    'nama'              => $empRow['nama'],
                    'nipy'              => $empRow['nipy'],
                    'level_posisi'      => $empRow['level_posisi'],
                    'unit_id'           => $empRow['unit_id'],
                    'unit_name'         => $empRow['unit_name'],
                    'assessment_id'     => (int)$one['id'],
                    'kinerja_score'     => $one['kinerja_score'],
                    'sikap_score'       => $one['sikap_score'],
                    'absensi_score'     => $one['absensi_score'],
                    'total_score'       => $one['total_score'],
                    'letter_grade'      => $one['letter_grade'],
                    'assessment_status' => $one['status'],
                    'position_name'     => $one['position_name'] ?: $empRow['level_posisi'],
                    'is_cross_unit_avg' => false,
                    'unit_breakdown'    => $empAssessments
                ];
            } else {
                $sumK = 0.0; $sumS = 0.0; $sumA = 0.0; $sumT = 0.0;
                $finalCnt = 0; $approvedCnt = 0; $submittedCnt = 0;
                $posNames = [];
                foreach ($empAssessments as $ea) {
                    $sumK += (float)$ea['kinerja_score'];
                    $sumS += (float)$ea['sikap_score'];
                    $sumA += (float)$ea['absensi_score'];
                    $sumT += (float)$ea['total_score'];
                    if ($ea['status'] === 'Final') $finalCnt++;
                    elseif ($ea['status'] === 'Disetujui_Atasan') $approvedCnt++;
                    elseif ($ea['status'] === 'Diajukan') $submittedCnt++;
                    if (!empty($ea['position_name']) && !in_array($ea['position_name'], $posNames, true)) {
                        $posNames[] = $ea['position_name'];
                    }
                }
                $avgT = round($sumT / $cntAss, 2);
                $combStatus = ($finalCnt === $cntAss)
                    ? 'Final'
                    : (($finalCnt + $approvedCnt) === $cntAss
                        ? 'Disetujui_Atasan'
                        : ($submittedCnt > 0 ? 'Diajukan' : 'Draft'));

                $allEmployees[] = [
                    'employee_id'       => $eId,
                    'nama'              => $empRow['nama'],
                    'nipy'              => $empRow['nipy'],
                    'level_posisi'      => $empRow['level_posisi'],
                    'unit_id'           => $empRow['unit_id'],
                    'unit_name'         => $empRow['unit_name'],
                    'assessment_id'     => (int)$empAssessments[0]['id'],
                    'kinerja_score'     => number_format(round($sumK / $cntAss, 2), 2, '.', ''),
                    'sikap_score'       => number_format(round($sumS / $cntAss, 2), 2, '.', ''),
                    'absensi_score'     => number_format(round($sumA / $cntAss, 2), 2, '.', ''),
                    'total_score'       => number_format($avgT, 2, '.', ''),
                    'letter_grade'      => $this->calculateGradeFromScore($avgT),
                    'assessment_status' => $combStatus,
                    'position_name'     => implode(' / ', $posNames) ?: $empRow['level_posisi'],
                    'is_cross_unit_avg' => true,
                    'unit_breakdown'    => $empAssessments
                ];
            }
        }

        // Filter rekap unit jika Deputi Pendidikan yang mengakses
        if (Auth::hasRole('deputi_pendidikan')) {
            $deputiUnitIds = \App\Controllers\DeputiController::getDeputiUnitIds(Auth::id());
            $unitsSummary = array_values(array_filter($unitsSummary, function($u) use ($deputiUnitIds) {
                return in_array((int)$u['id'], $deputiUnitIds, true);
            }));
            $allEmployees = array_values(array_filter($allEmployees, function($emp) use ($deputiUnitIds) {
                if (in_array((int)$emp['unit_id'], $deputiUnitIds, true)) {
                    return true;
                }
                foreach ($emp['unit_breakdown'] ?? [] as $ub) {
                    if (in_array((int)$ub['unit_id'], $deputiUnitIds, true)) {
                        return true;
                    }
                }
                return false;
            }));
        }

        $this->view('akfi/rekap_yayasan', [
            'pageTitle'      => 'Rekapitulasi Kinerja AKFI Seluruh Unit Yayasan',
            'unitsSummary'   => $unitsSummary,
            'allEmployees'   => $allEmployees,
            'taId'           => $taId
        ]);
    }

    public function exportXlsx(): void {
        $this->requireRole(['direktur_pendidikan', 'deputi_pendidikan', 'hrd', 'operator_yayasan', 'pembina_yayasan', 'kepala_sekolah']);
        $taId = Auth::academicYearId();
        $unitId = Auth::unitId();
        $role = Auth::activeRoleName();

        $empSql = "SELECT e.id as employee_id, e.nama, e.nipy, e.unit_id, e.level_posisi,
                          COALESCE(u.name, 'Kantor Yayasan') as unit_name
                   FROM employees e
                   LEFT JOIN units u ON e.unit_id = u.id
                   WHERE e.is_deleted = 0 AND (e.status = 'Aktif' OR e.status IS NULL) ";
        $params = [];

        if ($role === 'kepala_sekolah') {
            $empSql .= "AND (e.unit_id = ? OR EXISTS (SELECT 1 FROM akfi_assessments a2 WHERE a2.employee_id = e.id AND a2.unit_id = ? AND a2.academic_year_id = ?)) ";
            $params[] = $unitId;
            $params[] = $unitId;
            $params[] = $taId;
        } elseif ($role === 'deputi_pendidikan') {
            $deputiUnitIds = \App\Controllers\DeputiController::getDeputiUnitIds(Auth::id());
            if (!empty($deputiUnitIds)) {
                $inClause = implode(',', array_map('intval', $deputiUnitIds));
                $empSql .= "AND (e.unit_id IN ($inClause) OR EXISTS (SELECT 1 FROM akfi_assessments a2 WHERE a2.employee_id = e.id AND a2.unit_id IN ($inClause) AND a2.academic_year_id = ?)) ";
                $params[] = $taId;
            } else {
                $empSql .= "AND 1=0 ";
            }
        }
        $empSql .= "ORDER BY COALESCE(u.id, 0) ASC, e.nama ASC";
        $empRows = Database::fetchAll($empSql, $params);

        $assRows = Database::fetchAll(
            "SELECT a.*, u.code as unit_code, u.name as unit_name, t.position_name
             FROM akfi_assessments a
             JOIN units u ON a.unit_id = u.id
             JOIN akfi_templates t ON a.template_id = t.id
             WHERE a.academic_year_id = ?
             ORDER BY a.unit_id ASC",
            [$taId]
        );
        $assByEmp = [];
        foreach ($assRows as $ar) {
            $assByEmp[(int)$ar['employee_id']][] = $ar;
        }

        $rows = [];
        foreach ($empRows as $empRow) {
            $eId = (int)$empRow['employee_id'];
            $list = $assByEmp[$eId] ?? [];
            if ($role === 'kepala_sekolah') {
                $filtered = array_values(array_filter($list, static fn($x) => (int)$x['unit_id'] === $unitId));
                $a = $filtered[0] ?? ($list[0] ?? null);
                $rows[] = [
                    'nama'          => $empRow['nama'],
                    'nipy'          => $empRow['nipy'],
                    'unit_name'     => $a['unit_name'] ?? $empRow['unit_name'],
                    'position_name' => $a['position_name'] ?? $empRow['level_posisi'],
                    'kinerja_score' => $a['kinerja_score'] ?? 0,
                    'sikap_score'   => $a['sikap_score'] ?? 0,
                    'absensi_score' => $a['absensi_score'] ?? 0,
                    'total_score'   => $a['total_score'] ?? 0,
                    'letter_grade'  => $a['letter_grade'] ?? '-',
                    'status'        => $a['status'] ?? 'Belum Dinilai'
                ];
            } elseif (count($list) <= 1) {
                $a = $list[0] ?? null;
                $rows[] = [
                    'nama'          => $empRow['nama'],
                    'nipy'          => $empRow['nipy'],
                    'unit_name'     => $empRow['unit_name'],
                    'position_name' => $a['position_name'] ?? $empRow['level_posisi'],
                    'kinerja_score' => $a['kinerja_score'] ?? 0,
                    'sikap_score'   => $a['sikap_score'] ?? 0,
                    'absensi_score' => $a['absensi_score'] ?? 0,
                    'total_score'   => $a['total_score'] ?? 0,
                    'letter_grade'  => $a['letter_grade'] ?? '-',
                    'status'        => $a['status'] ?? 'Belum Dinilai'
                ];
            } else {
                $cnt = count($list);
                $sumK = 0.0; $sumS = 0.0; $sumA = 0.0; $sumT = 0.0;
                $unitLabels = []; $posNames = []; $finalCnt = 0;
                foreach ($list as $a) {
                    $sumK += (float)$a['kinerja_score'];
                    $sumS += (float)$a['sikap_score'];
                    $sumA += (float)$a['absensi_score'];
                    $sumT += (float)$a['total_score'];
                    $unitLabels[] = ($a['unit_code'] ?: $a['unit_name']) . ' (' . number_format((float)$a['total_score'], 2) . ')';
                    if (!empty($a['position_name']) && !in_array($a['position_name'], $posNames, true)) {
                        $posNames[] = $a['position_name'];
                    }
                    if ($a['status'] === 'Final') $finalCnt++;
                }
                $avgT = round($sumT / $cnt, 2);
                $rows[] = [
                    'nama'          => $empRow['nama'],
                    'nipy'          => $empRow['nipy'],
                    'unit_name'     => 'Rata-Rata ' . $cnt . ' Unit: ' . implode(' + ', $unitLabels),
                    'position_name' => implode(' / ', $posNames) ?: $empRow['level_posisi'],
                    'kinerja_score' => round($sumK / $cnt, 2),
                    'sikap_score'   => round($sumS / $cnt, 2),
                    'absensi_score' => round($sumA / $cnt, 2),
                    'total_score'   => $avgT,
                    'letter_grade'  => $this->calculateGradeFromScore($avgT),
                    'status'        => ($finalCnt === $cnt) ? 'Final' : 'Live Rata-Rata'
                ];
            }
        }

        $headers = ['Nama Pegawai', 'NIPY', 'Unit Sekolah', 'Posisi AKFI', 'Skor Kinerja', 'Skor Sikap', 'Skor Absensi', 'Skor Total', 'Predikat', 'Status AKFI'];
        ExportHelper::xlsx($headers, $rows, 'Rekap_AKFI_Yayasan_' . date('Ymd'));
    }

    // --- 5. PRINT RAPOR AKFI (OFFICIAL A4 PDF) ---
    public function printRaporAkfi(string $id): void {
        $this->requireAuth();
        $assessmentId = (int)$id;

        $assessment = Database::fetch(
            "SELECT a.*, e.nama, e.nipy, e.position, e.signature_path as emp_sig_path, u_emp.signature_path as user_emp_sig_path,
                    u.name as unit_name, u.code as unit_code, u.logo_path, u.kop_title, u.kop_subtitle, u.address, u.phone, u.email,
                    t.position_name, t.position_code, t.bobot_kinerja, t.bobot_sikap, t.bobot_absensi,
                    ay.name as academic_year_name,
                    sup.full_name as superior_name, sup.signature_path as superior_sig_path,
                    nsup.full_name as next_superior_name, nsup.signature_path as next_superior_sig_path,
                    hr.full_name as hr_name, hr.signature_path as hr_sig_path 
             FROM akfi_assessments a 
             JOIN employees e ON a.employee_id = e.id 
             LEFT JOIN users u_emp ON e.user_id = u_emp.id
             JOIN units u ON a.unit_id = u.id 
             JOIN akfi_templates t ON a.template_id = t.id 
             JOIN academic_years ay ON a.academic_year_id = ay.id 
             LEFT JOIN users sup ON a.superior_signed_by = sup.id 
             LEFT JOIN users nsup ON a.next_superior_signed_by = nsup.id 
             LEFT JOIN users hr ON a.hr_signed_by = hr.id 
             WHERE a.id = ?",
            [$assessmentId]
        );

        if (!$assessment) {
            die('Data Penilaian AKFI tidak ditemukan.');
        }

        // Anti-IDOR Ownership Check untuk Cetak Rapor AKFI
        $activeRole = Auth::activeRoleName();
        $myEmpId = (int)Auth::employeeId();
        $myUserId = (int)Auth::id();
        $myUnitId = (int)Auth::unitId();
        $canViewAkfi = false;

        if (in_array($activeRole, ['operator_yayasan', 'direktur_pendidikan', 'hrd', 'pembina_yayasan', 'ketua_yayasan'], true)) {
            $canViewAkfi = true;
        } elseif ((int)$assessment['employee_id'] === $myEmpId
            || (int)($assessment['superior_signed_by'] ?? 0) === $myUserId
            || (int)($assessment['next_superior_signed_by'] ?? 0) === $myUserId) {
            $canViewAkfi = true;
        } elseif ($activeRole === 'deputi_pendidikan') {
            $deputiUnits = \App\Controllers\DeputiController::getDeputiUnitIds($myUserId);
            $canViewAkfi = empty($assessment['unit_id']) || in_array((int)$assessment['unit_id'], $deputiUnits, true);
        } elseif ($activeRole === 'kepala_sekolah' && (int)$assessment['unit_id'] === $myUnitId) {
            $canViewAkfi = true;
        }

        if (!$canViewAkfi) {
            AuditLog::log('IDOR_AKFI_PRINT_BLOCKED', 'akfi_assessments', $assessmentId, null, [
                'user_id' => $myUserId,
                'role'    => $activeRole
            ]);
            http_response_code(403);
            die('Akses Ditolak (403): Anda tidak memiliki wewenang untuk melihat atau mencetak rapor AKFI pegawai ini.');
        }

        $items = Database::fetchAll(
            "SELECT * FROM akfi_template_items WHERE template_id = ? ORDER BY section ASC, order_num ASC",
            [$assessment['template_id']]
        );

        $savedItems = !empty($assessment['items_json']) ? json_decode($assessment['items_json'], true) : [];

        $kop = ExportHelper::renderKopYayasan();

        // Predicate label
        $predikatLabel = match($assessment['letter_grade']) {
            'A' => 'Amat Baik (A)',
            'B' => 'Baik (B)',
            'C' => 'Cukup (C)',
            'D' => 'Sedang (D)',
            default => 'Kurang (E)'
        };

        // Fetch official signatories fallback (mendukung Kepala Sekolah Induk maupun Kepala Sekolah Rangkap/Lintas Unit)
        $assessUnitId = (int)$assessment['unit_id'];
        $kepsekUnit = Database::fetch(
            "SELECT e.nama, e.nipy, COALESCE(e.signature_path, u.signature_path) as signature_path 
             FROM employees e 
             LEFT JOIN users u ON e.user_id = u.id 
             LEFT JOIN user_roles ur ON u.id = ur.user_id 
             LEFT JOIN roles r ON ur.role_id = r.id AND r.name = 'kepala_sekolah'
             WHERE e.is_deleted = 0 AND e.status = 'Aktif'
               AND (
                   (e.unit_id = ? AND (r.id IS NOT NULL OR e.position LIKE '%Kepala Sekolah%' OR e.level_posisi LIKE '%Kepala Sekolah%' OR e.level_posisi LIKE '%Kanit%'))
                   OR (r.id IS NOT NULL AND ur.unit_id = ?)
               )
             ORDER BY CASE WHEN e.unit_id = ? THEN 0 ELSE 1 END, r.id DESC
             LIMIT 1",
            [$assessUnitId, $assessUnitId, $assessUnitId]
        );

        $deputiUser = Database::fetch(
            "SELECT u.full_name, COALESCE(e.signature_path, u.signature_path) as signature_path, e.nipy 
             FROM users u 
             JOIN user_roles ur ON u.id = ur.user_id 
             JOIN roles r ON ur.role_id = r.id 
             LEFT JOIN employees e ON u.id = e.user_id 
             WHERE r.name = 'deputi_pendidikan' 
             LIMIT 1"
        );

        $direkturUser = Database::fetch(
            "SELECT u.full_name, COALESCE(e.signature_path, u.signature_path) as signature_path, e.nipy 
             FROM users u 
             JOIN user_roles ur ON u.id = ur.user_id 
             JOIN roles r ON ur.role_id = r.id 
             LEFT JOIN employees e ON u.id = e.user_id 
             WHERE r.name = 'direktur_pendidikan' 
             LIMIT 1"
        );

        $hrdUser = Database::fetch(
            "SELECT u.full_name, COALESCE(e.signature_path, u.signature_path) as signature_path, e.nipy 
             FROM users u 
             JOIN user_roles ur ON u.id = ur.user_id 
             JOIN roles r ON ur.role_id = r.id 
             LEFT JOIN employees e ON u.id = e.user_id 
             WHERE r.name = 'hrd' 
             LIMIT 1"
        );

        // Check if employee is Kepala Sekolah
        $posCode = strtoupper($assessment['position_code'] ?? '');
        $posName = strtoupper($assessment['position_name'] ?? '');
        $posTitle = strtoupper($assessment['position'] ?? '');
        $isKs = str_contains($posCode, 'KANIT') 
             || str_contains($posName, 'KEPALA') 
             || str_contains($posTitle, 'KEPALA SEKOLAH') 
             || str_contains($posTitle, 'KEPSEK');

        // Helper to render signature cell box (skala proporsional jelas untuk Dompdf)
        $renderSigCell = function(?string $sigPath, string $headerDate, string $title, string $name, ?string $nipy = null, ?string $subtitle = null): string {
            $sigHtml = ExportHelper::renderSignatureImg($sigPath, 175, 92, 54);

            $dateHtml = !empty($headerDate) ? "<div style='font-size: 9px; margin-bottom: 2px;'>" . htmlspecialchars($headerDate) . "</div>" : "<div style='font-size: 9px; margin-bottom: 2px;'>&nbsp;</div>";
            $nipyText = (!empty($nipy) && $nipy !== '-') ? "<br><span style='font-size: 8.5px;'>NIPY. " . htmlspecialchars($nipy) . "</span>" : "";
            $subText = !empty($subtitle) ? "<div style='font-size: 8px; color: #475569;'>(" . htmlspecialchars($subtitle) . ")</div>" : "";

            return "
                <td class='sig-box'>
                    {$dateHtml}
                    <strong>" . htmlspecialchars($title) . "</strong>
                    {$sigHtml}
                    <div style='border-bottom: 1px solid #1e293b; display: inline-block; padding-bottom: 1px; font-weight: bold;'>
                        " . htmlspecialchars($name) . "
                    </div>
                    {$nipyText}
                    {$subText}
                </td>
            ";
        };

        // Render HTML for Dompdf
        $html = "
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                @page { size: A4 portrait; margin: 12mm 12mm 14mm 12mm; }
                * { box-sizing: border-box; }
                body { margin: 0; padding: 0; font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #1e293b; line-height: 1.35; }
                .title-doc { text-align: center; font-size: 13px; font-weight: bold; margin: 10px 0 8px 0; text-transform: uppercase; border-bottom: 2px solid #0f766e; padding-bottom: 5px; }
                .meta-table { width: 100%; border-collapse: collapse; table-layout: fixed; margin-bottom: 10px; }
                .meta-table td { padding: 3px 4px; vertical-align: top; word-wrap: break-word; overflow-wrap: break-word; }
                .table-data { width: 100%; border-collapse: collapse; table-layout: fixed; margin-bottom: 10px; font-size: 9.5px; }
                .table-data th, .table-data td { border: 1px solid #94a3b8; padding: 4px 5px; word-wrap: break-word; overflow-wrap: break-word; }
                .table-data th { background: #f1f5f9; text-align: center; font-weight: bold; }
                .section-header { background: #e2e8f0; font-weight: bold; text-transform: uppercase; }
                .signatures { width: 100%; margin-top: 18px; border-collapse: collapse; table-layout: fixed; page-break-inside: avoid; }
                .sig-box { width: 25%; text-align: center; vertical-align: top; font-size: 9px; line-height: 1.3; padding: 0 4px; overflow: visible; word-wrap: break-word; overflow-wrap: break-word; }
                .badge { display: inline-block; padding: 2px 8px; border-radius: 4px; font-weight: bold; }
                .badge-a { background: #dcfce7; color: #15803d; }
                .badge-b { background: #e0f2fe; color: #0369a1; }
                .badge-c { background: #fef3c7; color: #b45309; }
                .badge-de { background: #fee2e2; color: #b91c1c; }
            </style>
        </head>
        <body>
            {$kop}
            <div class='title-doc'>RAPOR PENILAIAN KINERJA AKFI<br><span style='font-size: 11px; font-weight: normal;'>AL KAHFI FOCUS INDICATOR - TAHUN AJARAN {$assessment['academic_year_name']}</span></div>

            <table class='meta-table'>
                <tr>
                    <td width='18%'><strong>Nama Pegawai</strong></td>
                    <td width='2%'>:</td>
                    <td width='40%'>{$assessment['nama']}</td>
                    <td width='18%'><strong>Unit Kerja</strong></td>
                    <td width='2%'>:</td>
                    <td width='20%'>{$assessment['unit_name']}</td>
                </tr>
                <tr>
                    <td><strong>NIPY</strong></td>
                    <td>:</td>
                    <td>{$assessment['nipy']}</td>
                    <td><strong>Posisi AKFI</strong></td>
                    <td>:</td>
                    <td>{$assessment['position_name']}</td>
                </tr>
            </table>

            <!-- Tabel Ringkasan Nilai Komponen -->
            <table class='table-data'>
                <thead>
                    <tr>
                        <th width='5%'>No</th>
                        <th>Komponen Penilaian</th>
                        <th width='15%'>Bobot Maksimal</th>
                        <th width='15%'>Skor Capaian</th>
                        <th width='30%'>Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td align='center'>1</td>
                        <td><strong>Kinerja & Target Tugas Utama</strong></td>
                        <td align='center'>{$assessment['bobot_kinerja']}%</td>
                        <td align='center'><strong>{$assessment['kinerja_score']}</strong></td>
                        <td>Sesuai realisasi instrumen indikator posisi</td>
                    </tr>
                    <tr>
                        <td align='center'>2</td>
                        <td><strong>Sikap & Perilaku Islami (Rubrik 1-5)</strong></td>
                        <td align='center'>{$assessment['bobot_sikap']}%</td>
                        <td align='center'><strong>{$assessment['sikap_score']}</strong></td>
                        <td>Penilaian keteladanan, akhlaq, dan loyalitas yayasan</td>
                    </tr>
                    <tr>
                        <td align='center'>3</td>
                        <td><strong>Kedisiplinan & Presensi Kehadiran</strong></td>
                        <td align='center'>{$assessment['bobot_absensi']}%</td>
                        <td align='center'><strong>{$assessment['absensi_score']}</strong></td>
                        <td>Kehadiran dinas dan partisipasi kajian pembinaan</td>
                    </tr>
                    <tr style='background: #f8fafc; font-weight: bold;'>
                        <td colspan='2' align='right'>TOTAL SKOR AKHIR AKFI :</td>
                        <td align='center'>100%</td>
                        <td align='center' style='font-size: 13px; color: #0f766e;'>{$assessment['total_score']}</td>
                        <td>PREDIKAT: <span class='badge badge-b'>{$predikatLabel}</span></td>
                    </tr>
                </tbody>
            </table>

            <!-- Rincian Indikator Kinerja -->
            <div style='font-weight: bold; margin: 10px 0 5px 0;'>RINCIAN CAPAIAN INDIKATOR KINERJA:</div>
            <table class='table-data'>
                <thead>
                    <tr>
                        <th width='4%'>No</th>
                        <th width='13%'>Kategori</th>
                        <th width='41%'>Indikator Sasaran Kerja</th>
                        <th width='11%'>Target</th>
                        <th width='11%'>Realisasi</th>
                        <th width='10%'>Bobot</th>
                        <th width='10%'>Skor</th>
                    </tr>
                </thead>
                <tbody>";

        $curSec = '';
        foreach ($items as $idx => $it) {
            $itData = $savedItems[$it['id']] ?? [];
            $actual = $itData['actual_val'] ?? $it['target_val'];
            $score = $itData['final_item_score'] ?? $it['weight'];

            if ($curSec !== $it['section']) {
                $curSec = $it['section'];
                $secTitle = $curSec === 'A' ? 'BAGIAN A: TARGET PROGRAM & TUGAS POKOK' : ($curSec === 'B' ? 'BAGIAN B: TUGAS TAMBAHAN & PENDUKUNG' : 'BAGIAN C: ADMINISTRASI & KEGIATAN');
                $html .= "<tr class='section-header'><td colspan='7'>{$secTitle}</td></tr>";
            }

            $realisasiText = ($it['section'] === 'B') ? '-' : "{$actual} {$it['unit_type']}";
            $html .= "
                <tr>
                    <td align='center'>" . ($idx + 1) . "</td>
                    <td>{$it['category']}</td>
                    <td>{$it['item_name']}</td>
                    <td align='center'>{$it['target_val']} {$it['unit_type']}</td>
                    <td align='center'>{$realisasiText}</td>
                    <td align='center'>{$it['weight']}</td>
                    <td align='center'><strong>{$score}</strong></td>
                </tr>
            ";
        }

        $html .= "
                </tbody>
            </table>

            <!-- Catatan Evaluasi & Rekomendasi -->
            <div style='border: 1px solid #94a3b8; padding: 8px; border-radius: 4px; margin-top: 10px;'>
                <strong>Catatan / Rekomendasi Atasan Langsung:</strong><br>
                <em>" . nl2br(htmlspecialchars($assessment['superior_notes'] ?: 'Kinerja memenuhi kriteria standar yayasan. Terus pertahankan kedisiplinan dan inovasi pembelajaran.')) . "</em>
            </div>";

        // Generate 4-Signatures Block
        $cityDate = "Batam, " . SecurityHelper::formatTanggalIndo($assessment['superior_signed_at'] ?: date('Y-m-d'));
        $empSig = $assessment['emp_sig_path'] ?: $assessment['user_emp_sig_path'];

        $cellsHtml = "";
        if ($isKs) {
            // ALUR TTD KEPALA SEKOLAH:
            // 1. KS (Self) -> 2. Deputi Direktur -> 3. Direktur Pendidikan -> 4. HRD Yayasan
            $deputiName = $assessment['superior_name'] ?: ($deputiUser['full_name'] ?? 'Yona Melinda, B.Eng., M.Ed');
            $deputiSig = $assessment['superior_sig_path'] ?: ($deputiUser['signature_path'] ?? null);

            $direkturName = $assessment['next_superior_name'] ?: ($direkturUser['full_name'] ?? 'Dr. H. Ahmad Dahlan, M.Pd');
            $direkturSig = $assessment['next_superior_sig_path'] ?: ($direkturUser['signature_path'] ?? null);

            $hrdName = $assessment['hr_name'] ?: ($hrdUser['full_name'] ?? 'HRD Yayasan Al-Kahfi');
            $hrdSig = $assessment['hr_sig_path'] ?: ($hrdUser['signature_path'] ?? null);

            $cellsHtml .= $renderSigCell($empSig, '', 'Kepala Sekolah yang Dinilai', $assessment['nama'], $assessment['nipy'], 'Kepala Satuan Pendidikan');
            $cellsHtml .= $renderSigCell($deputiSig, $cityDate, 'Atasan Langsung / Penilai', $deputiName, null, 'Deputi Direktur Pendidikan');
            $cellsHtml .= $renderSigCell($direkturSig, '', 'Mengetahui', $direkturName, null, 'Direktur Pendidikan Yayasan');
            $cellsHtml .= $renderSigCell($hrdSig, '', 'Mengesahkan', $hrdName, null, 'HRD Yayasan');
        } else {
            // ALUR TTD GURU / STAF:
            // 1. Guru (Self) -> 2. Kepala Sekolah -> 3. Deputi Direktur -> 4. HRD Yayasan
            $ksName = $assessment['superior_name'] ?: ($kepsekUnit['nama'] ?? 'Kepala Sekolah');
            $ksNipy = $kepsekUnit['nipy'] ?? null;
            $ksSig = $assessment['superior_sig_path'] ?: ($kepsekUnit['signature_path'] ?? null);

            $deputiName = $assessment['next_superior_name'] ?: ($deputiUser['full_name'] ?? 'Yona Melinda, B.Eng., M.Ed');
            $deputiSig = $assessment['next_superior_sig_path'] ?: ($deputiUser['signature_path'] ?? null);

            $hrdName = $assessment['hr_name'] ?: ($hrdUser['full_name'] ?? 'HRD Yayasan Al-Kahfi');
            $hrdSig = $assessment['hr_sig_path'] ?: ($hrdUser['signature_path'] ?? null);

            $cellsHtml .= $renderSigCell($empSig, '', 'Pegawai yang Dinilai', $assessment['nama'], $assessment['nipy'], $assessment['position_name']);
            $cellsHtml .= $renderSigCell($ksSig, $cityDate, 'Atasan Langsung / Penilai', $ksName, $ksNipy, 'Kepala Satuan Pendidikan');
            $cellsHtml .= $renderSigCell($deputiSig, '', 'Menyetujui', $deputiName, null, 'Deputi Direktur Pendidikan');
            $cellsHtml .= $renderSigCell($hrdSig, '', 'Mengesahkan', $hrdName, null, 'HRD Yayasan');
        }

        // Jika pegawai/KS memiliki rapor AKFI di lebih dari 1 unit pada TA yang sama, tampilkan kotak Rekap Rata-Rata Gabungan
        $crossUnitSummary = $this->computeCrossUnitAverageSummary((int)$assessment['employee_id'], (int)$assessment['academic_year_id']);
        $crossSummaryHtml = '';
        if (!empty($crossUnitSummary)) {
            $rowsAvgHtml = '';
            foreach ($crossUnitSummary['assessments'] as $cuRow) {
                $isThis = ((int)$cuRow['id'] === (int)$assessment['id']);
                $rowBg = $isThis ? 'background: #f0fdfa; font-weight: bold;' : '';
                $rowsAvgHtml .= "
                    <tr style='{$rowBg}'>
                        <td>" . htmlspecialchars($cuRow['unit_name']) . ($cuRow['is_homebase'] ? ' (Induk)' : ' (Lintas Unit)') . "</td>
                        <td>" . htmlspecialchars($cuRow['position_name']) . "</td>
                        <td align='center'>" . number_format((float)$cuRow['kinerja_score'], 2) . "</td>
                        <td align='center'>" . number_format((float)$cuRow['sikap_score'], 2) . "</td>
                        <td align='center'>" . number_format((float)$cuRow['absensi_score'], 2) . "</td>
                        <td align='center'><strong>" . number_format((float)$cuRow['total_score'], 2) . " (" . htmlspecialchars($cuRow['letter_grade']) . ")</strong></td>
                        <td align='center'>" . htmlspecialchars(str_replace('_', ' ', $cuRow['status'])) . "</td>
                    </tr>";
            }
            $crossSummaryHtml = "
                <div style='margin-top: 12px; page-break-inside: avoid;'>
                    <div style='font-weight: bold; font-size: 10.5px; background: #0f766e; color: #fff; padding: 5px 8px; border-radius: 3px 3px 0 0;'>
                        REKAPITULASI NILAI AKHIR AKFI LINTAS UNIT (RATA-RATA LIVE " . (int)$crossUnitSummary['unit_count'] . " UNIT)
                    </div>
                    <table class='table-data' style='margin-bottom: 0; font-size: 9px;'>
                        <thead>
                            <tr>
                                <th width='24%'>Satuan Pendidikan</th>
                                <th width='22%'>Posisi AKFI</th>
                                <th width='10%'>Kinerja</th>
                                <th width='9%'>Sikap</th>
                                <th width='10%'>Absensi</th>
                                <th width='14%'>Total Unit</th>
                                <th width='11%'>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {$rowsAvgHtml}
                            <tr style='background: #ecfdf5; font-weight: bold;'>
                                <td colspan='2'>NILAI AKHIR RATA-RATA GABUNGAN (" . (int)$crossUnitSummary['unit_count'] . " RAPOR)</td>
                                <td align='center'>" . number_format((float)$crossUnitSummary['avg_kinerja'], 2) . "</td>
                                <td align='center'>" . number_format((float)$crossUnitSummary['avg_sikap'], 2) . "</td>
                                <td align='center'>" . number_format((float)$crossUnitSummary['avg_absensi'], 2) . "</td>
                                <td align='center' style='color: #047857; font-size: 11px;'>" . number_format((float)$crossUnitSummary['avg_total'], 2) . " (" . htmlspecialchars($crossUnitSummary['avg_grade']) . ")</td>
                                <td align='center'>" . ($crossUnitSummary['all_final'] ? 'Final' : 'Live') . "</td>
                            </tr>
                        </tbody>
                    </table>
                </div>";
        }

        $html .= "
            {$crossSummaryHtml}
            <!-- Tanda Tangan 4 Kolom (Resmi Yayasan) -->
            <table class='signatures'>
                <tr>
                    {$cellsHtml}
                </tr>
            </table>
        </body>
        </html>
        ";

        ExportHelper::pdf($html, 'Rapor_AKFI_' . $assessment['nipy'] . '_' . date('Ymd'), 'A4', 'portrait', true);
    }

    /**
     * Cetak PDF Resmi Rapor AKFI Gabungan (Rata-Rata Live Lintas Unit) per Pegawai / Kepala Sekolah.
     */
    public function printRaporGabungan(string $employeeId): void {
        $this->requireAuth();
        self::ensureUnitScopedUniqueKey();
        $empId = (int)$employeeId;
        $taId = Auth::academicYearId();

        $emp = Database::fetch(
            "SELECT e.*, u.name as unit_name, u.code as unit_code, u_emp.signature_path as user_sig_path
             FROM employees e
             LEFT JOIN units u ON e.unit_id = u.id
             LEFT JOIN users u_emp ON e.user_id = u_emp.id
             WHERE e.id = ? AND e.is_deleted = 0",
            [$empId]
        );
        if (!$emp) {
            die('Data pegawai tidak ditemukan.');
        }

        $summary = $this->computeCrossUnitAverageSummary($empId, $taId);
        if (!$summary) {
            // Jika hanya punya 1 rapor, arahkan ke printRaporAkfi tunggal
            $single = Database::fetch(
                "SELECT id FROM akfi_assessments WHERE employee_id = ? AND academic_year_id = ? LIMIT 1",
                [$empId, $taId]
            );
            if ($single) {
                $this->printRaporAkfi((string)$single['id']);
                return;
            }
            die('Rapor AKFI pegawai ini belum tersedia.');
        }

        // Anti-IDOR Check
        $activeRole = Auth::activeRoleName();
        $myEmpId = (int)Auth::employeeId();
        $myUserId = (int)Auth::id();
        $myUnitId = (int)Auth::unitId();
        $canView = false;

        if (in_array($activeRole, ['operator_yayasan', 'direktur_pendidikan', 'hrd', 'pembina_yayasan', 'ketua_yayasan'], true)) {
            $canView = true;
        } elseif ($empId === $myEmpId) {
            $canView = true;
        } elseif ($activeRole === 'deputi_pendidikan') {
            $deputiUnits = \App\Controllers\DeputiController::getDeputiUnitIds($myUserId);
            foreach ($summary['assessments'] as $ar) {
                if (in_array((int)$ar['unit_id'], $deputiUnits, true)) {
                    $canView = true;
                    break;
                }
            }
        } elseif ($activeRole === 'kepala_sekolah') {
            foreach ($summary['assessments'] as $ar) {
                if ((int)$ar['unit_id'] === $myUnitId) {
                    $canView = true;
                    break;
                }
            }
        }

        if (!$canView) {
            http_response_code(403);
            die('Akses Ditolak (403): Anda tidak memiliki wewenang untuk mencetak Rapor Gabungan AKFI pegawai ini.');
        }

        $taRow = Database::fetch("SELECT name, semester FROM academic_years WHERE id = ?", [$taId]);
        $taLabel = ($taRow['name'] ?? 'Tahun Aktif') . (!empty($taRow['semester']) ? ' (' . $taRow['semester'] . ')' : '');
        $kop = ExportHelper::renderKopYayasan();

        $predikatLabel = match($summary['avg_grade']) {
            'A' => 'Amat Baik (A)',
            'B' => 'Baik (B)',
            'C' => 'Cukup (C)',
            'D' => 'Sedang (D)',
            default => 'Kurang (E)'
        };

        $unitRowsHtml = '';
        foreach ($summary['assessments'] as $idx => $ar) {
            $unitRowsHtml .= "
                <tr>
                    <td align='center'>" . ($idx + 1) . "</td>
                    <td><strong>" . htmlspecialchars($ar['unit_name']) . "</strong> <span style='color:#475569;'>" . ($ar['is_homebase'] ? '(Unit Induk)' : '(Lintas Unit)') . "</span></td>
                    <td>" . htmlspecialchars($ar['position_name']) . "</td>
                    <td align='center'>" . number_format((float)$ar['kinerja_score'], 2) . "</td>
                    <td align='center'>" . number_format((float)$ar['sikap_score'], 2) . "</td>
                    <td align='center'>" . number_format((float)$ar['absensi_score'], 2) . "</td>
                    <td align='center'><strong>" . number_format((float)$ar['total_score'], 2) . "</strong></td>
                    <td align='center'><strong>" . htmlspecialchars($ar['letter_grade']) . "</strong></td>
                    <td align='center'>" . htmlspecialchars(str_replace('_', ' ', $ar['status'])) . "</td>
                </tr>";
        }

        $deputiUser = Database::fetch(
            "SELECT u.full_name, COALESCE(e.signature_path, u.signature_path) as signature_path, e.nipy
             FROM users u JOIN user_roles ur ON u.id = ur.user_id JOIN roles r ON ur.role_id = r.id
             LEFT JOIN employees e ON u.id = e.user_id WHERE r.name = 'deputi_pendidikan' LIMIT 1"
        );
        $direkturUser = Database::fetch(
            "SELECT u.full_name, COALESCE(e.signature_path, u.signature_path) as signature_path, e.nipy
             FROM users u JOIN user_roles ur ON u.id = ur.user_id JOIN roles r ON ur.role_id = r.id
             LEFT JOIN employees e ON u.id = e.user_id WHERE r.name = 'direktur_pendidikan' LIMIT 1"
        );
        $hrdUser = Database::fetch(
            "SELECT u.full_name, COALESCE(e.signature_path, u.signature_path) as signature_path, e.nipy
             FROM users u JOIN user_roles ur ON u.id = ur.user_id JOIN roles r ON ur.role_id = r.id
             LEFT JOIN employees e ON u.id = e.user_id WHERE r.name = 'hrd' LIMIT 1"
        );

        $renderSigCell = function(?string $sigPath, string $headerDate, string $title, string $name, ?string $nipy = null, ?string $subtitle = null): string {
            $sigHtml = ExportHelper::renderSignatureImg($sigPath, 175, 92, 54);
            $dateHtml = !empty($headerDate) ? "<div style='font-size: 9px; margin-bottom: 2px;'>" . htmlspecialchars($headerDate) . "</div>" : "<div style='font-size: 9px; margin-bottom: 2px;'>&nbsp;</div>";
            $nipyText = (!empty($nipy) && $nipy !== '-') ? "<br><span style='font-size: 8.5px;'>NIPY. " . htmlspecialchars($nipy) . "</span>" : "";
            $subText = !empty($subtitle) ? "<div style='font-size: 8px; color: #475569;'>(" . htmlspecialchars($subtitle) . ")</div>" : "";
            return "<td class='sig-box'>{$dateHtml}<strong>" . htmlspecialchars($title) . "</strong>{$sigHtml}<div style='border-bottom: 1px solid #1e293b; display: inline-block; padding-bottom: 1px; font-weight: bold;'>" . htmlspecialchars($name) . "</div>{$nipyText}{$subText}</td>";
        };

        $empSig = $emp['signature_path'] ?: ($emp['user_sig_path'] ?? null);
        $cityDate = "Batam, " . SecurityHelper::formatTanggalIndo(date('Y-m-d'));
        $cellsHtml  = $renderSigCell($empSig, '', 'Pegawai yang Dinilai', $emp['nama'], $emp['nipy'] ?? '-', $emp['position'] ?? '');
        $cellsHtml .= $renderSigCell($deputiUser['signature_path'] ?? null, $cityDate, 'Mengetahui', $deputiUser['full_name'] ?? 'Deputi Direktur Pendidikan', null, 'Deputi Direktur Pendidikan');
        $cellsHtml .= $renderSigCell($direkturUser['signature_path'] ?? null, '', 'Menyetujui', $direkturUser['full_name'] ?? 'Direktur Pendidikan', null, 'Direktur Pendidikan');
        $cellsHtml .= $renderSigCell($hrdUser['signature_path'] ?? null, '', 'Mengesahkan', $hrdUser['full_name'] ?? 'HRD Yayasan Al-Kahfi', null, 'HRD Yayasan');

        $liveNote = $summary['all_final']
            ? 'Seluruh rapor unit telah berstatus Final dan disahkan.'
            : 'Nilai akhir gabungan dihitung secara <strong>live (real-time)</strong> sebagai rata-rata seluruh rapor unit penugasan (' . (int)$summary['final_count'] . ' dari ' . (int)$summary['unit_count'] . ' rapor telah berstatus Final).';

        $html = "
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                @page { size: A4 portrait; margin: 12mm 12mm 14mm 12mm; }
                * { box-sizing: border-box; }
                body { margin: 0; padding: 0; font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #1e293b; line-height: 1.35; }
                .title-doc { text-align: center; font-size: 13px; font-weight: bold; margin: 10px 0 8px 0; text-transform: uppercase; border-bottom: 2px solid #0f766e; padding-bottom: 5px; }
                .meta-table { width: 100%; border-collapse: collapse; table-layout: fixed; margin-bottom: 10px; }
                .meta-table td { padding: 3px 4px; vertical-align: top; word-wrap: break-word; overflow-wrap: break-word; }
                .table-data { width: 100%; border-collapse: collapse; table-layout: fixed; margin-bottom: 10px; font-size: 9px; }
                .table-data th, .table-data td { border: 1px solid #94a3b8; padding: 5px 4px; word-wrap: break-word; overflow-wrap: break-word; }
                .table-data th { background: #f1f5f9; text-align: center; font-weight: bold; }
                .signatures { width: 100%; margin-top: 22px; border-collapse: collapse; table-layout: fixed; page-break-inside: avoid; }
                .sig-box { width: 25%; text-align: center; vertical-align: top; font-size: 9px; line-height: 1.3; padding: 0 4px; overflow: visible; word-wrap: break-word; overflow-wrap: break-word; }
            </style>
        </head>
        <body>
            {$kop}
            <div class='title-doc'>RAPOR KINERJA AKFI GABUNGAN LINTAS UNIT (RATA-RATA {$summary['unit_count']} UNIT)</div>

            <table class='meta-table'>
                <tr>
                    <td width='18%'><strong>Nama Pegawai</strong></td>
                    <td width='34%'>: " . htmlspecialchars($emp['nama']) . "</td>
                    <td width='18%'><strong>Tahun Ajaran</strong></td>
                    <td width='30%'>: " . htmlspecialchars($taLabel) . "</td>
                </tr>
                <tr>
                    <td><strong>NIPY</strong></td>
                    <td>: " . htmlspecialchars($emp['nipy'] ?? '-') . "</td>
                    <td><strong>Unit Induk</strong></td>
                    <td>: " . htmlspecialchars($emp['unit_name'] ?? '-') . "</td>
                </tr>
                <tr>
                    <td><strong>Jabatan Pokok</strong></td>
                    <td>: " . htmlspecialchars($emp['position'] ?? '-') . "</td>
                    <td><strong>Predikat Akhir</strong></td>
                    <td>: <strong>{$predikatLabel}</strong></td>
                </tr>
            </table>

            <table class='table-data'>
                <thead>
                    <tr>
                        <th width='4%'>No</th>
                        <th width='21%'>Satuan Pendidikan</th>
                        <th width='20%'>Posisi / Template AKFI</th>
                        <th width='9%'>Kinerja</th>
                        <th width='8%'>Sikap</th>
                        <th width='9%'>Absensi</th>
                        <th width='10%'>Total Unit</th>
                        <th width='8%'>Predikat</th>
                        <th width='11%'>Status</th>
                    </tr>
                </thead>
                <tbody>
                    {$unitRowsHtml}
                    <tr style='background: #ecfdf5; font-weight: bold; font-size: 10px;'>
                        <td colspan='3'>NILAI AKHIR AKFI GABUNGAN (RATA-RATA {$summary['unit_count']} RAPOR)</td>
                        <td align='center'>" . number_format((float)$summary['avg_kinerja'], 2) . "</td>
                        <td align='center'>" . number_format((float)$summary['avg_sikap'], 2) . "</td>
                        <td align='center'>" . number_format((float)$summary['avg_absensi'], 2) . "</td>
                        <td align='center' style='color: #047857; font-size: 11.5px;'>" . number_format((float)$summary['avg_total'], 2) . "</td>
                        <td align='center' style='color: #047857; font-size: 11.5px;'>" . htmlspecialchars($summary['avg_grade']) . "</td>
                        <td align='center'>" . ($summary['all_final'] ? 'Final' : 'Live') . "</td>
                    </tr>
                </tbody>
            </table>

            <div style='border: 1px solid #99f6e4; background: #f0fdfa; padding: 8px 10px; border-radius: 4px; font-size: 10px; color: #115e59;'>
                <strong>Keterangan Perhitungan Lintas Unit:</strong> {$liveNote}
            </div>

            <table class='signatures'>
                <tr>{$cellsHtml}</tr>
            </table>
        </body>
        </html>";

        ExportHelper::pdf($html, 'Rapor_Gabungan_AKFI_' . ($emp['nipy'] ?? $empId) . '_' . date('Ymd'), 'A4', 'portrait', true);
    }

    // Helper: auto matching template for employee position (dapat dipanggil dari ProfileController)
    public static function resolveTemplateForEmployee(array $emp, ?int $targetUnitId = null, array $unitRoleNames = []): int {
        $pos = strtoupper($emp['position'] ?? $emp['level_posisi'] ?? '');
        $homebaseUnitId = (int)($emp['unit_id'] ?? 3);
        $unitId = $targetUnitId ?: $homebaseUnitId;
        $empId = (int)($emp['id'] ?? 0);
        $userId = (int)($emp['user_id'] ?? 0);

        $unit = Database::fetch("SELECT level, code, name FROM units WHERE id = ?", [$unitId]);
        $lvl = strtoupper((string)($unit['level'] ?? 'SD'));
        $unitCodeName = strtoupper((string)(($unit['code'] ?? '') . ' ' . ($unit['name'] ?? '')));
        $isKbTkUnit = ($lvl === 'TK' || $lvl === 'KB' || str_contains($lvl, 'TK') || str_contains($lvl, 'KB') || str_contains($lvl, 'PAUD')
            || preg_match('/\b(TK|KB|PAUD)\b/', $unitCodeName));

        // Jika matching khusus untuk penugasan lintas unit (unit berbeda dari homebase)
        if ($targetUnitId !== null && $targetUnitId > 0 && $targetUnitId !== $homebaseUnitId) {
            if (in_array('kepala_sekolah', $unitRoleNames, true)) {
                if ($isKbTkUnit) return 9;
                if ($lvl === 'SMP' || $lvl === 'SMA') return 10;
                return 8;
            }
            if (in_array('walas', $unitRoleNames, true)) {
                if ($isKbTkUnit || in_array('guru_tk', $unitRoleNames, true)) return 4;
                return 3;
            }
            if (in_array('guru_tahfidz', $unitRoleNames, true)) {
                return 2;
            }
            if (in_array('guru_mapel_kbtk', $unitRoleNames, true)) {
                $tplKbtk = Database::fetch("SELECT id FROM akfi_templates WHERE position_code = 'GURU_MAPEL_KBTK' ORDER BY id DESC LIMIT 1");
                if ($tplKbtk) return (int)$tplKbtk['id'];
                return 4;
            }
            if (in_array('guru_tk', $unitRoleNames, true) || $lvl === 'TK' || $lvl === 'KB') {
                return 4;
            }
            if (in_array('tata_usaha', $unitRoleNames, true)) {
                return 5;
            }
            if (in_array('cleaning_service', $unitRoleNames, true)) {
                return 6;
            }
            if (in_array('security', $unitRoleNames, true)) {
                return 7;
            }
            return 1;
        }

        $isKepsek = false;
        if (str_contains($pos, 'KEPALA SEKOLAH') || str_contains($pos, 'KEPALA SATUAN') || str_contains($pos, 'KEPSEK') || str_contains($pos, 'KANIT')) {
            $isKepsek = true;
        } elseif ($pos === 'KEPALA' || preg_match('/\b(KEPSEK|KANIT)\b/', $pos)) {
            $isKepsek = true;
        } elseif ($userId > 0) {
            $rKepsek = Database::fetch(
                "SELECT ur.role_id FROM user_roles ur JOIN roles r ON ur.role_id = r.id WHERE ur.user_id = ? AND r.name = 'kepala_sekolah'",
                [$userId]
            );
            if ($rKepsek) $isKepsek = true;
        }

        // Pastikan bukan Kepala Lab / Kepala TU / Kepala Perpustakaan
        if (str_contains($pos, 'KEPALA LAB') || str_contains($pos, 'KEPALA TU') || str_contains($pos, 'KEPALA TATA USAHA') || str_contains($pos, 'KEPALA PERPUS') || str_contains($pos, 'KEPALA RUANG') || str_contains($pos, 'KEPALA BENGKEL')) {
            $isKepsek = false;
        }

        if ($isKepsek) {
            if ($lvl === 'TK' || $lvl === 'KB') return 9;
            if ($lvl === 'SMP' || $lvl === 'SMA') return 10;
            return 8; // SD
        }
        if (str_contains($pos, 'SECURITY') || str_contains($pos, 'SATPAM')) return 7;
        if (str_contains($pos, 'CS') || str_contains($pos, 'CLEANING') || str_contains($pos, 'KEBERSIHAN')) return 6;

        // Cek apakah pegawai ditugaskan sebagai Walas di tabel classes atau memiliki peran walas di user_roles pada unit ini
        $isWalasClass = Database::fetch("SELECT id FROM classes WHERE walas_id = ? AND unit_id = ?", [$empId, $unitId]);
        $hasWalasRole = false;
        if ($userId > 0) {
            $rWalas = Database::fetch(
                "SELECT ur.role_id FROM user_roles ur JOIN roles r ON ur.role_id = r.id
                 WHERE ur.user_id = ? AND r.name = 'walas' AND (COALESCE(ur.unit_id, 0) = 0 OR ur.unit_id = ?)",
                [$userId, $unitId]
            );
            if ($rWalas) $hasWalasRole = true;
        }

        if ($isWalasClass || $hasWalasRole || str_contains($pos, 'WALI KELAS') || str_contains($pos, 'WALAS')) {
            if ($isKbTkUnit) {
                return 4; // Guru TK / KB tetap memakai template GURU_TK
            }
            return 3;
        }

        if (str_contains($pos, 'TAHFIDZ') || str_contains($pos, 'TAHTA') || str_contains($pos, 'TUTOR') || str_contains($pos, 'HALAQAH')) {
            return 2;
        }

        if (str_contains($pos, 'TATA USAHA') || preg_match('/\bTU\b/', $pos) || str_contains($pos, 'ADMINISTRASI') || str_contains($pos, 'BENDAHARA') || str_contains($pos, 'KEUANGAN')) {
            return 5;
        }

        // Cek apakah pegawai memiliki peran guru_mapel_kbtk atau posisi Mapel di unit KB/TK
        $hasMapelKbtkRole = false;
        if ($userId > 0) {
            $rMapelKbtk = Database::fetch(
                "SELECT ur.role_id FROM user_roles ur JOIN roles r ON ur.role_id = r.id WHERE ur.user_id = ? AND r.name = 'guru_mapel_kbtk'",
                [$userId]
            );
            if ($rMapelKbtk) $hasMapelKbtkRole = true;
        }

        if ($hasMapelKbtkRole || (($lvl === 'TK' || $lvl === 'KB') && (str_contains($pos, 'MAPEL') || str_contains($pos, 'MATA PELAJARAN')))) {
            $tplKbtk = Database::fetch("SELECT id FROM akfi_templates WHERE position_code = 'GURU_MAPEL_KBTK' ORDER BY id DESC LIMIT 1");
            if ($tplKbtk) return (int)$tplKbtk['id'];
        }

        if ($lvl === 'TK' || $lvl === 'KB') return 4;

        return 1; // Guru Mapel SD/SMP/SMA
    }

    private function matchTemplateForEmployee(array $emp, ?int $targetUnitId = null, array $unitRoleNames = []): int {
        return self::resolveTemplateForEmployee($emp, $targetUnitId, $unitRoleNames);
    }

    // Helper: auto data collector for all positions
    private function collectAutoData(array $assessment): array {
        $empId = (int)$assessment['employee_id'];
        $unitId = (int)$assessment['unit_id'];
        $taId = (int)($assessment['academic_year_id'] ?? Auth::academicYearId());

        $emp = Database::fetch("SELECT * FROM employees WHERE id = ?", [$empId]);
        $empUserId = (int)($emp['user_id'] ?? 0);

        $positionCode = $assessment['position_code'] ?? '';
        if (empty($positionCode) && !empty($assessment['template_id'])) {
            $tpl = Database::fetch("SELECT position_code FROM akfi_templates WHERE id = ?", [$assessment['template_id']]);
            $positionCode = $tpl['position_code'] ?? '';
        }

        // 1. Kehadiran Pegawai & Absensi Deductions
        $att = Database::fetch(
            "SELECT COUNT(*) as months_count, 
                    SUM(hadir) as total_hadir, SUM(sakit) as total_sakit, SUM(izin) as total_izin, SUM(alpha) as total_alpha,
                    SUM(terlambat) as total_terlambat, SUM(pulang_cepat) as total_pulang_cepat,
                    SUM(lupa_catat) as total_lupa_catat, SUM(mangkir) as total_mangkir,
                    SUM(kajian_hadir) as total_kajian_hadir, SUM(kajian_total) as total_kajian
             FROM employee_attendance WHERE employee_id = ? AND academic_year_id = ?",
            [$empId, $taId]
        );

        $monthsCount = (int)($att['months_count'] ?? 0);
        $totHadir = (int)($att['total_hadir'] ?? 0);
        $totSakit = (int)($att['total_sakit'] ?? 0);
        $totIzin  = (int)($att['total_izin'] ?? 0);
        $totAlpha = (int)($att['total_alpha'] ?? 0);
        $totMangkir = (int)($att['total_mangkir'] ?? 0);
        $totEffective = $totHadir + $totSakit + $totIzin + $totAlpha + $totMangkir;
        $hasAttendanceData = ($totEffective > 0 && $totHadir > 0);

        // Standar Target Akumulasi Tahunan (Dikonfigurasi per Tahun Ajaran oleh Deputi Pendidikan)
        $taConfig = Database::fetch("SELECT target_workdays, target_kajian FROM academic_years WHERE id = ?", [$taId]);
        $annualTargetWorkdays = (!empty($taConfig['target_workdays']) && (int)$taConfig['target_workdays'] > 0) ? (int)$taConfig['target_workdays'] : 264;
        $annualTargetKajian   = (!empty($taConfig['target_kajian']) && (int)$taConfig['target_kajian'] > 0) ? (int)$taConfig['target_kajian'] : 48;

        // Persentase capaian tahunan akumulatif (meningkat seiring data bulanan yang diinput bertahap hingga 12 bulan)
        $attendancePct = ($totHadir > 0) ? min(100.0, round(($totHadir / $annualTargetWorkdays) * 100, 1)) : 0.0;
        $monthlyAttendanceRate = ($totEffective > 0) ? round(($totHadir / $totEffective) * 100, 1) : 0.0;

        // Kajian Sabtu Tahunan
        $totKajian = (int)($att['total_kajian'] ?? 0);
        $totKajianHadir = (int)($att['total_kajian_hadir'] ?? 0);
        $kajianPct = ($totKajianHadir > 0) ? min(100.0, round(($totKajianHadir / $annualTargetKajian) * 100, 1)) : 0.0;
        $monthlyKajianRate = ($totKajian > 0) ? round(($totKajianHadir / $totKajian) * 100, 1) : 0.0;

        // Deduksi Presensi (AB-01 s/d AB-04)
        $attTerlambat   = (int)($att['total_terlambat'] ?? 0);
        $attPulangCepat = (int)($att['total_pulang_cepat'] ?? 0);
        $attLupaCatat   = (int)($att['total_lupa_catat'] ?? 0);
        $attMangkir     = (int)($att['total_mangkir'] ?? $att['total_alpha'] ?? 0);

        // 2. Supervisi Mengajar (Khusus Guru pada unit rapor ini)
        $sup = Database::fetch(
            "SELECT AVG(final_score) as avg_supervisi, COUNT(id) as sessions_count 
             FROM supervisi_sessions WHERE teacher_id = ? AND academic_year_id = ? AND unit_id = ?",
            [$empId, $taId, $unitId]
        );
        $sessionsCount = (int)($sup['sessions_count'] ?? 0);
        $avgSupervisi = ($sessionsCount > 0 && $sup['avg_supervisi'] !== null) ? round((float)$sup['avg_supervisi'], 1) : 0.0;

        // 3. Setoran Tahfidz Pegawai
        $tahfidz = Database::fetch(
            "SELECT SUM(lines_count) as total_lines, COUNT(id) as cnt, MAX(is_completed) as is_tuntas 
             FROM tahfidz_setoran_guru 
             WHERE employee_id = ? AND academic_year_id = ? AND (surah_start > 0 OR created_by_user_id > 0)",
            [$empId, $taId]
        );
        $empUnit = Database::fetch("SELECT level FROM units WHERE id = ?", [$unitId]);
        $targetGuruLines = (($empUnit['level'] ?? '') === 'TK' || $positionCode === 'GURU_TK' || $positionCode === 'GURU_MAPEL_KBTK') ? 150 : 300;
        $tahfidzLines = (int)($tahfidz['total_lines'] ?? 0);
        $isTuntas = !empty($tahfidz['is_tuntas']);
        $tahfidzTuntas = $isTuntas ? 100.0 : ($tahfidzLines > 0 ? 80.0 : 0.0);
        $teacherTahfidzTarget = $isTuntas ? 100.0 : ($tahfidzLines > 0 ? min(100.0, round(($tahfidzLines / $targetGuruLines) * 100, 1)) : 0.0);

        // 4. Administrasi Uploads & On-Time Rate (Disesuaikan menurut peran posisi)
        if ($positionCode === 'GURU_WALAS') {
            $targetAdminRole = 'WALAS';
        } elseif ($positionCode === 'GURU_TK') {
            $targetAdminRole = 'GURU_TK';
        } elseif ($positionCode === 'TU') {
            $targetAdminRole = 'TU';
        } elseif (str_starts_with($positionCode, 'KANIT') || str_contains($positionCode, 'KEPSEK') || str_contains($positionCode, 'KEPALA')) {
            $targetAdminRole = 'KEPALA_SEKOLAH';
        } else {
            $targetAdminRole = 'GURU_MAPEL';
        }

        $targetMasterItems = Database::fetchAll(
            "SELECT id, frequency FROM master_jenis_administrasi WHERE target_role = ?",
            [$targetAdminRole]
        );
        $targetRequiredSlots = 0;
        foreach ($targetMasterItems as $mItem) {
            $targetRequiredSlots += match($mItem['frequency']) {
                'setiap bulan' => 12,
                '2x setahun'   => 2,
                '3x setahun'   => 3,
                default        => 1
            };
        }
        $targetAdminCount = max(1, $targetRequiredSlots);

        $adminUploads = Database::fetch(
            "SELECT COUNT(DISTINCT CONCAT(jenis_admin_id, '-', month_num)) as total_verified,
                    SUM(CASE WHEN is_on_time = 1 THEN 1 ELSE 0 END) as total_ontime
             FROM administrasi_uploads 
             WHERE user_id = ? AND academic_year_id = ? AND unit_id = ? AND status = 'Disetujui'",
            [$empUserId, $taId, $unitId]
        );
        $verifiedAdmin = (int)($adminUploads['total_verified'] ?? 0);
        $ontimeAdmin   = (int)($adminUploads['total_ontime'] ?? 0);
        $administrasiCompletion = round(min(100.0, ($verifiedAdmin / $targetAdminCount) * 100), 1);
        $administrasiOntime = $verifiedAdmin > 0 ? round(min(100.0, ($ontimeAdmin / $verifiedAdmin) * 100), 1) : 0.0;

        // 5. Karya Ilmiah Guru: Best Practice & PTK (Status Disetujui)
        $bestPractice = Database::fetch(
            "SELECT id FROM karya_ilmiah_guru WHERE employee_id = ? AND academic_year_id = ? AND type = 'Best Practice' AND status = 'Disetujui'",
            [$empId, $taId]
        );
        $uploadBestPractice = $bestPractice ? 1 : 0;

        $ptk = Database::fetch(
            "SELECT id FROM karya_ilmiah_guru WHERE employee_id = ? AND academic_year_id = ? AND type = 'PTK' AND status = 'Disetujui'",
            [$empId, $taId]
        );
        $uploadPtk = $ptk ? 1 : 0;

        // 6. Rata-rata Nilai Mata Pelajaran yang diampu guru pada unit rapor ini (subject_average)
        $subAvgRow = Database::fetch(
            "SELECT AVG(sg.score) as avg_score, COUNT(sg.id) as grades_count 
             FROM student_grades sg 
             JOIN teacher_subjects ts ON sg.subject_id = ts.subject_id AND sg.class_id = ts.class_id AND sg.academic_year_id = ts.academic_year_id
             JOIN classes c ON ts.class_id = c.id
             WHERE ts.employee_id = ? AND sg.academic_year_id = ? AND c.unit_id = ?",
            [$empId, $taId, $unitId]
        );
        $gradesCount = (int)($subAvgRow['grades_count'] ?? 0);
        $subjectAverage = ($gradesCount > 0 && $subAvgRow['avg_score'] !== null) ? round((float)$subAvgRow['avg_score'], 1) : 0.0;

        // 7. Presensi Kehadiran Siswa di Kelas Walas / KBM / Halaqah Tahfidz pada unit rapor ini (student_attendance)
        $isTahfidzTutor = ($positionCode === 'GURU_TAHTA' || str_contains($positionCode, 'TAHFIDZ') || str_contains($emp['level_posisi'] ?? '', 'Tahfidz') || str_contains($emp['position'] ?? '', 'Tahfidz'));
        $tahfidzHalaqahs = Database::fetchAll(
            "SELECT id, name FROM tahfidz_halaqah WHERE tutor_employee_id = ? AND academic_year_id = ? AND unit_id = ? AND type = 'Siswa'",
            [$empId, $taId, $unitId]
        );

        $studentAttendance = 0.0;
        $studentMonthlyRate = 0.0;
        $studentAttendanceMonths = 0;
        $studentHadirSum = 0;
        $targetClassStudentDays = 0;
        $walasClassNames = '';
        $walasClassIds = [];
        $walasTotalStudents = 0;
        $walasPassedTahfidz = 0;
        $tahfidzPassPct = 0.0;

        if ($isTahfidzTutor || !empty($tahfidzHalaqahs)) {
            // Guru Tahfidz: Berdasarkan Santri di Halaqah yang Diampu
            if (!empty($tahfidzHalaqahs)) {
                $hIds = array_column($tahfidzHalaqahs, 'id');
                $walasClassNames = implode(', ', array_column($tahfidzHalaqahs, 'name'));
                $inH = implode(',', array_fill(0, count($hIds), '?'));

                $members = Database::fetchAll(
                    "SELECT DISTINCT student_id FROM tahfidz_halaqah_members WHERE halaqah_id IN ($inH)",
                    $hIds
                );
                $halaqahStudentIds = array_values(array_filter(array_column($members, 'student_id')));
                $walasTotalStudents = count($halaqahStudentIds);

                if ($walasTotalStudents > 0) {
                    $targetClassStudentDays = max(1, $walasTotalStudents * $annualTargetWorkdays);
                    $inS = implode(',', array_fill(0, count($halaqahStudentIds), '?'));

                    // Akumulasi Kehadiran Santri Halaqah Tahunan
                    $halaqahAttRow = Database::fetch(
                        "SELECT SUM(hadir) as sum_hadir, 
                                COUNT(DISTINCT month_num) as months_count, 
                                AVG(attendance_pct) as avg_att, 
                                COUNT(id) as att_count 
                         FROM student_attendance 
                         WHERE student_id IN ($inS) AND academic_year_id = ?",
                        array_merge($halaqahStudentIds, [$taId])
                    );

                    if ($halaqahAttRow && $halaqahAttRow['att_count'] > 0) {
                        $studentHadirSum = (int)($halaqahAttRow['sum_hadir'] ?? 0);
                        $studentAttendanceMonths = (int)($halaqahAttRow['months_count'] ?? 0);
                        $studentMonthlyRate = ($halaqahAttRow['avg_att'] !== null) ? round((float)$halaqahAttRow['avg_att'], 1) : 0.0;
                        $studentAttendance = ($studentHadirSum > 0 && $targetClassStudentDays > 0)
                            ? min(100.0, round(($studentHadirSum / $targetClassStudentDays) * 100, 1))
                            : 0.0;
                    }

                    // Kelulusan Target / Ujian Tahfidz Siswa di Halaqah (termasuk evaluasi nilai Tahfidz >= KKM)
                    \App\Controllers\TahfidzController::ensureTahsinColumns();
                    $kkmTahfidzRow = Database::fetch(
                        "SELECT kkm_score FROM deputi_kpi_standards WHERE unit_id = ? AND academic_year_id = ? AND kpi_category IN ('TAHFIZH', 'TAHFIDZ') LIMIT 1",
                        [$unitId, $taId]
                    );
                    $kkmTahfidzVal = !empty($kkmTahfidzRow['kkm_score']) ? (float)$kkmTahfidzRow['kkm_score'] : 75.0;

                    $passedStudentsRow = Database::fetch(
                        "SELECT COUNT(DISTINCT m.student_id) as cnt 
                         FROM tahfidz_halaqah_members m 
                         WHERE m.halaqah_id IN ($inH)
                           AND (
                               EXISTS (
                                   SELECT 1 FROM tahfidz_exams te 
                                   WHERE te.student_id = m.student_id AND te.academic_year_id = ? AND te.status = 'Lulus'
                               )
                               OR EXISTS (
                                   SELECT 1 FROM tahfidz_setoran_siswa tss 
                                   WHERE tss.student_id = m.student_id AND tss.academic_year_id = ? AND (tss.is_completed = 1 OR tss.lines_count >= 150)
                               )
                               OR (
                                   SELECT AVG(tss2.tahfidz_score) FROM tahfidz_setoran_siswa tss2
                                   WHERE tss2.student_id = m.student_id AND tss2.academic_year_id = ? AND tss2.tahfidz_score IS NOT NULL
                               ) >= ?
                           )",
                        array_merge($hIds, [$taId, $taId, $taId, $kkmTahfidzVal])
                    );
                    $walasPassedTahfidz = (int)($passedStudentsRow['cnt'] ?? 0);
                    $tahfidzPassPct = ($walasTotalStudents > 0) ? min(100.0, round(($walasPassedTahfidz / $walasTotalStudents) * 100, 1)) : 0.0;
                }
            }
        } else {
            // Wali Kelas atau Guru Mapel Umum pada unit rapor ini
            $walasClasses = Database::fetchAll(
                "SELECT id, name FROM classes WHERE walas_id = ? AND academic_year_id = ? AND unit_id = ?",
                [$empId, $taId, $unitId]
            );

            if (!empty($walasClasses)) {
                $walasClassIds = array_column($walasClasses, 'id');
                $walasClassNames = implode(', ', array_column($walasClasses, 'name'));
            } else {
                // Jika tidak tercatat di classes.walas_id, cek kelas yang diajar melalui teacher_subjects di unit rapor ini
                $subClasses = Database::fetchAll(
                    "SELECT DISTINCT c.id, c.name 
                     FROM teacher_subjects ts 
                     JOIN classes c ON ts.class_id = c.id 
                     WHERE ts.employee_id = ? AND ts.academic_year_id = ? AND c.unit_id = ?",
                    [$empId, $taId, $unitId]
                );
                if (!empty($subClasses)) {
                    $walasClassIds = array_column($subClasses, 'id');
                    $walasClassNames = implode(', ', array_column($subClasses, 'name'));
                }
            }

            if (!empty($walasClassIds)) {
                $inC = implode(',', array_fill(0, count($walasClassIds), '?'));
                
                // Total santri aktif di kelas walas
                $totStudentsRow = Database::fetch(
                    "SELECT COUNT(DISTINCT student_id) as cnt 
                     FROM class_students 
                     WHERE class_id IN ($inC) AND status = 'Aktif'",
                    $walasClassIds
                );
                $walasTotalStudents = (int)($totStudentsRow['cnt'] ?? 0);
                if ($walasTotalStudents <= 0) {
                    $attStudentsRow = Database::fetch(
                        "SELECT COUNT(DISTINCT student_id) as cnt FROM student_attendance WHERE class_id IN ($inC) AND academic_year_id = ?",
                        array_merge($walasClassIds, [$taId])
                    );
                    $walasTotalStudents = max(1, (int)($attStudentsRow['cnt'] ?? 1));
                }

                // Target hari hadir santri tahunan = total santri * target hari kerja/sekolah tahunan
                $targetClassStudentDays = max(1, $walasTotalStudents * $annualTargetWorkdays);

                // Akumulasi kehadiran santri tahunan murni dari database
                $classAttRow = Database::fetch(
                    "SELECT SUM(hadir) as sum_hadir, 
                            COUNT(DISTINCT month_num) as months_count, 
                            AVG(attendance_pct) as avg_att, 
                            COUNT(id) as att_count 
                     FROM student_attendance 
                     WHERE class_id IN ($inC) AND academic_year_id = ?",
                    array_merge($walasClassIds, [$taId])
                );
                
                if ($classAttRow && $classAttRow['att_count'] > 0) {
                    $studentHadirSum = (int)($classAttRow['sum_hadir'] ?? 0);
                    $studentAttendanceMonths = (int)($classAttRow['months_count'] ?? 0);
                    $studentMonthlyRate = ($classAttRow['avg_att'] !== null) ? round((float)$classAttRow['avg_att'], 1) : 0.0;
                    
                    // Akumulasi selama satu tahun (jika selama satu tahun hadir semua maka 100%)
                    $studentAttendance = ($studentHadirSum > 0 && $targetClassStudentDays > 0)
                        ? min(100.0, round(($studentHadirSum / $targetClassStudentDays) * 100, 1))
                        : 0.0;
                }

                // Kelulusan Target / Ujian Tahfidz Siswa di kelas Walas
                $passedStudentsRow = Database::fetch(
                    "SELECT COUNT(DISTINCT cs.student_id) as cnt 
                     FROM class_students cs 
                     WHERE cs.class_id IN ($inC) AND cs.status = 'Aktif'
                       AND (
                           EXISTS (
                               SELECT 1 FROM tahfidz_exams te 
                               WHERE te.student_id = cs.student_id AND te.academic_year_id = ? AND te.status = 'Lulus'
                           )
                           OR EXISTS (
                               SELECT 1 FROM tahfidz_setoran_siswa tss 
                               WHERE tss.student_id = cs.student_id AND tss.academic_year_id = ? AND (tss.is_completed = 1 OR tss.lines_count >= 300)
                           )
                       )",
                    array_merge($walasClassIds, [$taId, $taId])
                );
                $walasPassedTahfidz = (int)($passedStudentsRow['cnt'] ?? 0);
                $tahfidzPassPct = ($walasTotalStudents > 0) ? min(100.0, round(($walasPassedTahfidz / $walasTotalStudents) * 100, 1)) : 0.0;
            } elseif ($positionCode !== 'GURU_WALAS') {
                // Untuk Tutor Tahfidz jika tidak ada halaqah: Berdasarkan ujian yang diuji / diajukan
                $tahfidzExam = Database::fetch(
                    "SELECT AVG(score) as avg_score, COUNT(id) as cnt 
                     FROM tahfidz_exams 
                     WHERE academic_year_id = ? AND (examiner_id = ? OR proposed_by_tutor_id = ?)",
                    [$taId, $empId, $empId]
                );
                $tahfidzPassPct = ($tahfidzExam && $tahfidzExam['cnt'] > 0 && $tahfidzExam['avg_score'] !== null) ? round((float)$tahfidzExam['avg_score'], 1) : 0.0;
            }
        }

        // 8. Partisipasi Kegiatan di Luar KBM (kegiatan_kbm_attendance)
        // Rumus: (Jumlah kegiatan luar KBM yang diikuti guru / Total seluruh kegiatan luar KBM di unit tahun ajaran ini) * 100%
        $totalUnitKegiatanRow = Database::fetch(
            "SELECT COUNT(id) as total FROM kegiatan_luar_kbm WHERE unit_id = ? AND academic_year_id = ?",
            [$unitId, $taId]
        );
        $totalKegiatanTahun = (int)($totalUnitKegiatanRow['total'] ?? 0);

        $kegHadirRow = Database::fetch(
            "SELECT COUNT(p.id) as hadir_count 
             FROM kegiatan_luar_kbm_participants p 
             JOIN kegiatan_luar_kbm k ON p.kegiatan_id = k.id 
             WHERE p.employee_id = ? AND k.unit_id = ? AND k.academic_year_id = ? AND p.status IN ('Hadir', 'Hadir Panitia')",
            [$empId, $unitId, $taId]
        );
        $kegHadir = (int)($kegHadirRow['hadir_count'] ?? 0);
        $kegiatanKbmAttendance = $totalKegiatanTahun > 0 ? min(100.0, round(($kegHadir / $totalKegiatanTahun) * 100, 1)) : 0.0;

        // 9. Prestasi Lomba Siswa di Kelas Walas (juara_lomba_walas)
        $juaraLombaWalas = 0;
        if (!empty($walasClassIds)) {
            $inC = implode(',', array_fill(0, count($walasClassIds), '?'));
            $juaraRow = Database::fetch(
                "SELECT COUNT(DISTINCT ps.id) as cnt 
                 FROM prestasi_siswa ps 
                 JOIN class_students cs ON ps.student_id = cs.student_id 
                 WHERE cs.class_id IN ($inC) AND ps.academic_year_id = ?",
                array_merge($walasClassIds, [$taId])
            );
            $juaraLombaWalas = (int)($juaraRow['cnt'] ?? 0);
        }

        // 11. CS Metrics
        $csCheck = Database::fetch(
            "SELECT COUNT(id) as total_check, SUM(is_verified) as verified_check 
             FROM checklists_cs WHERE employee_id = ? AND academic_year_id = ?",
            [$empId, $taId]
        );
        $csPct = !empty($csCheck['total_check']) ? round(($csCheck['verified_check'] / $csCheck['total_check']) * 100, 1) : 0.0;

        $csRutin = Database::fetch(
            "SELECT COUNT(id) as total, SUM(is_verified) as verified FROM checklists_cs WHERE employee_id = ? AND academic_year_id = ? AND check_type = 'Rutin Harian'",
            [$empId, $taId]
        );
        $csChecklistRutin = !empty($csRutin['total']) ? round(($csRutin['verified'] / $csRutin['total']) * 100, 1) : 0.0;

        $csPiket = Database::fetch(
            "SELECT COUNT(id) as cnt FROM checklists_cs WHERE employee_id = ? AND academic_year_id = ? AND check_type = 'Piket Bulanan' AND is_verified = 1",
            [$empId, $taId]
        );
        $csChecklistPiket = (int)($csPiket['cnt'] ?? 0);

        $csGotong = Database::fetch(
            "SELECT COUNT(id) as cnt FROM checklists_cs WHERE employee_id = ? AND academic_year_id = ? AND check_type = 'Gotong Royong' AND is_verified = 1",
            [$empId, $taId]
        );
        $csGotongRoyong = (int)($csGotong['cnt'] ?? 0);
        $surveyParentCleanliness = !empty($csCheck['total_check']) ? 94.0 : 0.0;

        // 12. Security Metrics
        $secCheck = Database::fetch(
            "SELECT COUNT(id) as total_days, SUM(is_complete) as completed_days, SUM(is_on_time) as ontime_days 
             FROM checklists_security WHERE employee_id = ? AND academic_year_id = ?",
            [$empId, $taId]
        );
        $secPct = !empty($secCheck['total_days']) ? round(($secCheck['completed_days'] / $secCheck['total_days']) * 100, 1) : 0.0;
        $secDailyComplete = !empty($secCheck['total_days']) ? round(($secCheck['completed_days'] / $secCheck['total_days']) * 100, 1) : 0.0;
        $secDailyOntime = !empty($secCheck['total_days']) ? round(($secCheck['ontime_days'] / $secCheck['total_days']) * 100, 1) : 0.0;
        $secPatrolPct = !empty($secCheck['total_days']) ? 98.0 : 0.0;
        $secIncidentRating = !empty($secCheck['total_days']) ? 4.8 : 0.0;
        $secComplaintPct = 0.0;
        $secPreventCrime = 1;
        $secBreachCount = 0;

        // 13. TU Metrics
        $tuGajiRow = Database::fetch(
            "SELECT COUNT(id) as cnt FROM administrasi_uploads WHERE user_id = ? AND academic_year_id = ? AND status = 'Disetujui' AND jenis_admin_id IN (40, 42)",
            [$empUserId, $taId]
        );
        $tuDokumenGaji = !empty($tuGajiRow['cnt']) ? 100.0 : 0.0;
        $tuLaporanGajiOntime = !empty($tuGajiRow['cnt']) ? 100.0 : 0.0;
        $tuBrajaErrors = 0;

        // 14. Kepala Sekolah & Unit Metrics
        $ksMasterItems = Database::fetchAll("SELECT id, frequency FROM master_jenis_administrasi WHERE target_role = 'KEPALA_SEKOLAH'");
        $ksTotalSlots = 0;
        foreach ($ksMasterItems as $km) {
            $ksTotalSlots += match($km['frequency']) {
                'setiap bulan' => 12,
                '2x setahun'   => 2,
                '3x setahun'   => 3,
                default        => 1
            };
        }
        if ($ksTotalSlots <= 0) $ksTotalSlots = 43;

        $ksAdmin = Database::fetch(
            "SELECT COUNT(DISTINCT CONCAT(au.jenis_admin_id, '-', au.month_num)) as verified_slots,
                    SUM(CASE WHEN au.is_on_time = 1 THEN 1 ELSE 0 END) as ontime_slots
             FROM administrasi_uploads au JOIN master_jenis_administrasi mja ON au.jenis_admin_id = mja.id 
             WHERE au.unit_id = ? AND au.academic_year_id = ? AND mja.target_role = 'KEPALA_SEKOLAH' AND au.status = 'Disetujui'",
            [$unitId, $taId]
        );
        $ksAdminCount = (int)($ksAdmin['verified_slots'] ?? 0);
        $ksOntimeCount = (int)($ksAdmin['ontime_slots'] ?? 0);
        $ksAdminArchived = round(min(100.0, ($ksAdminCount / $ksTotalSlots) * 100), 1);

        // Evaluasi keterikatan batas waktu (due date) yang ditetapkan Deputi Pendidikan
        \App\Controllers\DeputiController::ensureDeadlinesKsColumns();
        $passedDeadlines = Database::fetch("
            SELECT COUNT(DISTINCT CONCAT(uad.jenis_admin_id, '-', uad.month_num)) as total_due_passed
            FROM unit_administrasi_deadlines uad
            JOIN master_jenis_administrasi mja ON uad.jenis_admin_id = mja.id
            WHERE uad.unit_id = ? AND uad.academic_year_id = ? AND mja.target_role = 'KEPALA_SEKOLAH'
              AND (
                  (uad.deadline_datetime IS NOT NULL AND uad.deadline_datetime < NOW())
                  OR (uad.deadline_date IS NOT NULL AND uad.deadline_date < CURDATE())
              )
        ", [$unitId, $taId]);
        $passedDueCount = (int)($passedDeadlines['total_due_passed'] ?? 0);
        $effectiveSlotsEvaluated = max($ksAdminCount, $passedDueCount);
        $ksAdminOntime = $effectiveSlotsEvaluated > 0 ? round(min(100.0, ($ksOntimeCount / $effectiveSlotsEvaluated) * 100), 1) : 100.0;

        $turnover = Database::fetch("SELECT COUNT(id) as cnt FROM employee_turnover_logs WHERE from_unit_id = ?", [$unitId]);
        $turnoverCount = (int)($turnover['cnt'] ?? 0);
        $unitTurnoverRate = round(($turnoverCount / 20) * 100, 1);

        $spmbTarget = Database::fetch("SELECT target_count, actual_count FROM spmb_targets WHERE unit_id = ? AND academic_year_id = ?", [$unitId, $taId]);
        $spmbTargetCount = (int)($spmbTarget['target_count'] ?? 100);
        $spmbActualCount = (int)($spmbTarget['actual_count'] ?? 0);
        $spmbAchievementPct = $spmbTargetCount > 0 ? round(($spmbActualCount / $spmbTargetCount) * 100, 1) : 0;

        $alumniStats = Database::fetch(
            "SELECT COUNT(id) as total, SUM(CASE WHEN is_favorite = 1 THEN 1 ELSE 0 END) as fav 
             FROM alumni_tracking WHERE unit_id = ?",
            [$unitId]
        );
        $unitAlumniFavorite = !empty($alumniStats['total']) ? round(($alumniStats['fav'] / $alumniStats['total']) * 100, 1) : 0.0;

        $unitTeacherAtt = Database::fetch(
            "SELECT COUNT(DISTINCT month_num) as months_count,
                    SUM(hadir) as h, 
                    SUM(hadir+izin+sakit+alpha+mangkir) as tot 
             FROM employee_attendance WHERE unit_id = ? AND academic_year_id = ?",
            [$unitId, $taId]
        );
        $unitTotTeachers = (int)(Database::fetch("SELECT COUNT(id) as c FROM employees WHERE unit_id = ? AND is_deleted = 0", [$unitId])['c'] ?? 0);
        $annualTargetUnitDays = max(1, $unitTotTeachers * $annualTargetWorkdays);
        $unitTeacherHadirSum = (int)($unitTeacherAtt['h'] ?? 0);
        $unitTeacherTotSum = (int)($unitTeacherAtt['tot'] ?? 0);
        $unitAttendanceMonths = (int)($unitTeacherAtt['months_count'] ?? 0);

        // Jika belum ada data presensi bulanan yang diinput, nilai = 0.0%
        // Target tahunan akumulatif dihitung terhadap target hari kerja tahunan unit
        $unitTeacherAttendance = ($unitTeacherHadirSum > 0 && $annualTargetUnitDays > 0) 
            ? min(100.0, round(($unitTeacherHadirSum / $annualTargetUnitDays) * 100, 1)) 
            : 0.0;
        $unitTeacherMonthlyRate = ($unitTeacherTotSum > 0) 
            ? round(($unitTeacherHadirSum / $unitTeacherTotSum) * 100, 1) 
            : 0.0;

        $billStats = Database::fetch(
            "SELECT SUM(amount) as total_bill, SUM(CASE WHEN status != 'Lunas' THEN amount ELSE 0 END) as unpaid 
             FROM bills WHERE unit_id = ? AND academic_year_id = ?",
            [$unitId, $taId]
        );
        $unitTunggakanRatio = (!empty($billStats['total_bill']) && $billStats['total_bill'] > 0) ? round(($billStats['unpaid'] / $billStats['total_bill']) * 100, 1) : 0.0;

        $lombaResmi = Database::fetch(
            "SELECT COUNT(id) as cnt FROM prestasi_siswa WHERE unit_id = ? AND academic_year_id = ?",
            [$unitId, $taId]
        );
        $unitLombaResmiCount = (int)($lombaResmi['cnt'] ?? 0);

        // Capaian Tahfidz & Tahsin Siswa Satuan (Riil dari Modul Halaqah Tahfidz & Tahsin: tahfidz_setoran_siswa & tahfidz_exams)
        \App\Controllers\TahfidzController::ensureTahsinColumns();
        $totStudentsInUnit = (int)(Database::fetch("SELECT COUNT(id) as c FROM students WHERE unit_id = ? AND status = 'Aktif'", [$unitId])['c'] ?? 0);

        $kkmTfRow = Database::fetch(
            "SELECT kkm_score FROM deputi_kpi_standards WHERE unit_id = ? AND academic_year_id = ? AND kpi_category IN ('TAHFIZH', 'TAHFIDZ') LIMIT 1",
            [$unitId, $taId]
        );
        $kkmTsRow = Database::fetch(
            "SELECT kkm_score FROM deputi_kpi_standards WHERE unit_id = ? AND academic_year_id = ? AND kpi_category = 'TAHSIN' LIMIT 1",
            [$unitId, $taId]
        );
        $unitKkmTahfidz = !empty($kkmTfRow['kkm_score']) ? (float)$kkmTfRow['kkm_score'] : 75.0;
        $unitKkmTahsin  = !empty($kkmTsRow['kkm_score']) ? (float)$kkmTsRow['kkm_score'] : 75.0;

        $passedTahfidzStudents = (int)(Database::fetch(
            "SELECT COUNT(DISTINCT s.id) as c
             FROM students s
             WHERE s.unit_id = ? AND s.status = 'Aktif'
               AND (
                   EXISTS (
                       SELECT 1 FROM tahfidz_exams te
                       WHERE te.student_id = s.id AND te.academic_year_id = ? AND (te.status = 'Lulus' OR te.score >= ?)
                   )
                   OR EXISTS (
                       SELECT 1 FROM tahfidz_setoran_siswa tss
                       WHERE tss.student_id = s.id AND tss.academic_year_id = ? AND tss.is_completed = 1
                   )
                   OR (
                       SELECT AVG(tss2.tahfidz_score) FROM tahfidz_setoran_siswa tss2
                       WHERE tss2.student_id = s.id AND tss2.academic_year_id = ? AND tss2.tahfidz_score IS NOT NULL
                   ) >= ?
               )",
            [$unitId, $taId, $unitKkmTahfidz, $taId, $taId, $unitKkmTahfidz]
        )['c'] ?? 0);
        $unitTahfidzPct = $totStudentsInUnit > 0 ? round(($passedTahfidzStudents / $totStudentsInUnit) * 100, 1) : 0.0;

        // Capaian Tahsin Siswa Satuan (Murni dari tahsin_score di tahfidz_setoran_siswa & tahfidz_exams)
        $hasTahsinData = (int)(Database::fetch(
            "SELECT COUNT(tss.id) as c
             FROM tahfidz_setoran_siswa tss
             JOIN students s ON tss.student_id = s.id
             WHERE s.unit_id = ? AND tss.academic_year_id = ? AND tss.tahsin_score IS NOT NULL",
            [$unitId, $taId]
        )['c'] ?? 0);

        if ($hasTahsinData > 0) {
            $passedTahsinStudents = (int)(Database::fetch(
                "SELECT COUNT(DISTINCT s.id) as c
                 FROM students s
                 WHERE s.unit_id = ? AND s.status = 'Aktif'
                   AND (
                       (
                           SELECT AVG(tss.tahsin_score) FROM tahfidz_setoran_siswa tss
                           WHERE tss.student_id = s.id AND tss.academic_year_id = ? AND tss.tahsin_score IS NOT NULL
                       ) >= ?
                       OR EXISTS (
                           SELECT 1 FROM tahfidz_exams te
                           WHERE te.student_id = s.id AND te.academic_year_id = ? AND COALESCE(te.tahsin_score, te.score) >= ?
                       )
                   )",
                [$unitId, $taId, $unitKkmTahsin, $taId, $unitKkmTahsin]
            )['c'] ?? 0);
            $unitTahsinPct = $totStudentsInUnit > 0 ? round(($passedTahsinStudents / $totStudentsInUnit) * 100, 1) : 0.0;
        } else {
            $unitTahsinPct = $unitTahfidzPct;
        }

        // Rata-rata Nilai Diniyah Satuan (Riil dari student_grades type 'Diniyah')
        $diniyahGrades = Database::fetch(
            "SELECT AVG(g.score) as avg_score
             FROM student_grades g
             JOIN subjects s ON g.subject_id = s.id
             WHERE s.unit_id = ? AND g.academic_year_id = ? AND s.type = 'Diniyah'",
            [$unitId, $taId]
        );
        $unitDiniyahAvg = (!empty($diniyahGrades['avg_score'])) ? round((float)$diniyahGrades['avg_score'], 1) : 0.0;

        // % Capaian Baca Latin Satuan (TK/KB)
        $bacaLatinGrades = Database::fetch(
            "SELECT AVG(g.score) as avg_score 
             FROM student_grades g
             JOIN subjects s ON g.subject_id = s.id
             WHERE s.unit_id = ? AND g.academic_year_id = ? 
               AND (s.type = 'Baca Latin' OR s.name LIKE '%Baca Latin%')",
            [$unitId, $taId]
        );
        $unitBacaLatinPct = (!empty($bacaLatinGrades['avg_score'])) ? round((float)$bacaLatinGrades['avg_score'], 1) : 0.0;

        // % Capaian National Kurikulum Satuan (TK/KB)
        $nationalGrades = Database::fetch(
            "SELECT AVG(g.score) as avg_score 
             FROM student_grades g
             JOIN subjects s ON g.subject_id = s.id
             WHERE s.unit_id = ? AND g.academic_year_id = ? 
               AND (s.type = 'National Kurikulum' OR s.name LIKE '%National Kurikulum%' OR s.name LIKE '%Kurikulum Nasional%')",
            [$unitId, $taId]
        );
        $unitNationalKurikulumPct = (!empty($nationalGrades['avg_score'])) ? round((float)$nationalGrades['avg_score'], 1) : 0.0;

        // % Guru dengan nilai KPI B atau A (Target 100%)
        // Dihitung: (Jumlah staf/guru di unit dengan nilai AKFI A atau B / Total staf/guru di unit) * 100%
        $totStaffInUnit = (int)(Database::fetch(
            "SELECT COUNT(id) as c FROM employees WHERE unit_id = ? AND is_deleted = 0 AND (position LIKE '%Guru%' OR level_posisi LIKE '%Guru%' OR position LIKE '%Pengajar%')",
            [$unitId]
        )['c'] ?? 0);
        $staffWithBOrA = (int)(Database::fetch(
            "SELECT COUNT(DISTINCT a.employee_id) as c FROM akfi_assessments a
             JOIN employees e ON a.employee_id = e.id
             WHERE a.unit_id = ? AND a.academic_year_id = ? 
               AND (e.position LIKE '%Guru%' OR e.level_posisi LIKE '%Guru%' OR e.position LIKE '%Pengajar%')
               AND a.letter_grade IN ('A', 'B')",
            [$unitId, $taId]
        )['c'] ?? 0);
        $unitGuruKpiB = $totStaffInUnit > 0 ? round(($staffWithBOrA / $totStaffInUnit) * 100, 1) : 0.0;

        // Survei Kepuasan (Riil dari survey_responses)
        $surveyParent = Database::fetch(
            "SELECT AVG(sr.score_pct) as avg_s FROM survey_responses sr
             JOIN survey_templates st ON sr.template_id = st.id
             WHERE sr.unit_id = ? AND LOWER(st.target_respondent) IN ('orang_tua', 'orang tua') AND sr.academic_year_id = ?",
            [$unitId, $taId]
        );
        $unitParentSurveyAvg = (!empty($surveyParent['avg_s'])) ? round((float)$surveyParent['avg_s'], 1) : 0.0;

        $surveyStudent = Database::fetch(
            "SELECT AVG(sr.score_pct) as avg_s FROM survey_responses sr
             JOIN survey_templates st ON sr.template_id = st.id
             WHERE sr.unit_id = ? AND LOWER(st.target_respondent) IN ('siswa', 'santri') AND sr.academic_year_id = ?",
            [$unitId, $taId]
        );
        $unitStudentSurveyAvg = (!empty($surveyStudent['avg_s'])) ? round((float)$surveyStudent['avg_s'], 1) : 0.0;

        $surveyStaff = Database::fetch(
            "SELECT AVG(sr.score_pct) as avg_s FROM survey_responses sr
             JOIN survey_templates st ON sr.template_id = st.id
             WHERE sr.unit_id = ? AND LOWER(st.target_respondent) IN ('guru', 'karyawan') AND sr.academic_year_id = ?",
            [$unitId, $taId]
        );
        $unitStaffSurveyAvg = (!empty($surveyStaff['avg_s'])) ? round((float)$surveyStaff['avg_s'], 1) : 0.0;

        // Guru Berprestasi Satuan (Riil)
        $totTeachersInUnit = (int)(Database::fetch("SELECT COUNT(id) as c FROM employees WHERE unit_id = ? AND is_deleted = 0 AND (position LIKE '%Guru%' OR level_posisi LIKE '%Guru%')", [$unitId])['c'] ?? 0);
        $prestasiGuruCount = (int)(Database::fetch(
            "SELECT COUNT(DISTINCT employee_id) as c FROM guru_berprestasi WHERE unit_id = ? AND academic_year_id = ?",
            [$unitId, $taId]
        )['c'] ?? 0);
        $unitGuruBerprestasiPct = $totTeachersInUnit > 0 ? round(($prestasiGuruCount / $totTeachersInUnit) * 100, 1) : 0.0;

        // Kehadiran Kajian Guru Satuan (Riil Akumulatif Tahunan terhadap Target Pekan Tahunan)
        $kajianUnit = Database::fetch(
            "SELECT COUNT(DISTINCT month_num) as months_count,
                    SUM(kajian_hadir) as h, 
                    SUM(kajian_total) as tot 
             FROM employee_attendance WHERE unit_id = ? AND academic_year_id = ?",
            [$unitId, $taId]
        );
        $distinctAttTeachers = (int)(Database::fetch(
            "SELECT COUNT(DISTINCT employee_id) as c FROM employee_attendance WHERE unit_id = ? AND academic_year_id = ?",
            [$unitId, $taId]
        )['c'] ?? 0);
        $unitKajianTeachers = max(1, $distinctAttTeachers > 0 ? $distinctAttTeachers : $unitTotTeachers);
        $annualTargetUnitKajian = max(1, $unitKajianTeachers * $annualTargetKajian);

        $unitKajianHadirSum = (int)($kajianUnit['h'] ?? 0);
        $unitKajianTotSum   = (int)($kajianUnit['tot'] ?? 0);
        $unitKajianMonths   = (int)($kajianUnit['months_count'] ?? 0);
        $unitKajianAvgWeeks = round($unitKajianHadirSum / max(1, $unitKajianTeachers), 1);

        // Akumulasi tahunan terhadap target pekan tahunan satuan (meningkat bertahap seiring bulan/pekan terisi)
        $unitKajianGuruPct = ($unitKajianHadirSum > 0 && $annualTargetUnitKajian > 0) 
            ? min(100.0, round(($unitKajianHadirSum / $annualTargetUnitKajian) * 100, 1)) 
            : 0.0;
        // Rata-rata kehadiran kajian pada pekan/bulan yang sudah berjalan
        $unitKajianMonthlyRate = ($unitKajianTotSum > 0) 
            ? round(($unitKajianHadirSum / $unitKajianTotSum) * 100, 1) 
            : 0.0;

        // Kelulusan Tahfidz Guru Satuan (Riil dari tahfidz_setoran_guru)
        $totGuruSetoran = (int)(Database::fetch(
            "SELECT COUNT(DISTINCT sg.employee_id) as c 
             FROM tahfidz_setoran_guru sg 
             JOIN employees e ON sg.employee_id = e.id 
             WHERE e.unit_id = ? AND sg.academic_year_id = ?",
            [$unitId, $taId]
        )['c'] ?? 0);
        $guruTahfidzPass = (int)(Database::fetch(
            "SELECT COUNT(DISTINCT sg.employee_id) as c 
             FROM tahfidz_setoran_guru sg 
             JOIN employees e ON sg.employee_id = e.id 
             WHERE e.unit_id = ? AND sg.academic_year_id = ? AND sg.is_completed = 1",
            [$unitId, $taId]
        )['c'] ?? 0);
        $unitTeacherTahfidzPass = $totGuruSetoran > 0 ? round(($guruTahfidzPass / $totGuruSetoran) * 100, 1) : 0.0;

        return [
            // Metadata status riil
            'has_attendance_data'     => $hasAttendanceData,
            'attendance_months_count' => $monthsCount,
            'tot_hadir'               => $totHadir,
            'tot_effective'           => $totEffective,
            'tot_kajian'              => $totKajian,
            'tot_kajian_hadir'        => $totKajianHadir,
            'sessions_count'          => $sessionsCount,
            'tahfidz_lines'           => $tahfidzLines,
            'target_admin_count'      => $targetAdminCount,
            'grades_count'            => $gradesCount,

            // Presensi & Kedisiplinan
            'annual_target_workdays'  => $annualTargetWorkdays,
            'annual_target_kajian'    => $annualTargetKajian,
            'attendance_pct'          => $attendancePct,
            'monthly_attendance_rate' => $monthlyAttendanceRate,
            'kajian_pct'              => $kajianPct,
            'monthly_kajian_rate'     => $monthlyKajianRate,
            'att_terlambat'           => $attTerlambat,
            'att_pulang_cepat'        => $attPulangCepat,
            'att_lupa_catat'          => $attLupaCatat,
            'att_mangkir'             => $attMangkir,

            // Akademik & Pengajaran
            'avg_supervisi'           => $avgSupervisi,
            'supervisi_avg'           => $avgSupervisi,
            'tahfidz_tuntas'          => $tahfidzTuntas,
            'teacher_tahfidz_target'  => $teacherTahfidzTarget,
            'tahfidz_pass_pct'        => $tahfidzPassPct,
            'verified_admin'          => $verifiedAdmin,
            'administrasi_completion' => $administrasiCompletion,
            'administrasi_ontime'     => $administrasiOntime,
            'upload_best_practice'    => $uploadBestPractice,
            'upload_ptk'              => $uploadPtk,
            'subject_average'         => $subjectAverage,
            'subject_average_umum'    => $subjectAverage,
            'subject_average_diniyah' => $subjectAverage,
            'student_attendance'              => $studentAttendance,
            'student_attendance_monthly_rate' => $studentMonthlyRate,
            'student_attendance_months'       => $studentAttendanceMonths,
            'student_hadir_sum'               => $studentHadirSum,
            'student_target_days'             => $targetClassStudentDays,
            'kegiatan_kbm_attendance'         => $kegiatanKbmAttendance,
            'juara_lomba_walas'               => $juaraLombaWalas,
            'walas_class_names'               => $walasClassNames,
            'walas_total_students'            => $walasTotalStudents,
            'walas_passed_tahfidz'            => $walasPassedTahfidz,

            // Tata Usaha
            'tu_dokumen_gaji'         => $tuDokumenGaji,
            'tu_laporan_gaji_ontime'  => $tuLaporanGajiOntime,
            'tu_braja_errors'         => $tuBrajaErrors,

            // CS
            'cs_pct'                  => $csPct,
            'cs_checklist_rutin'      => $csChecklistRutin,
            'cs_checklist_piket'      => $csChecklistPiket,
            'cs_gotong_royong'        => $csGotongRoyong,
            'survey_parent_cleanliness' => $surveyParentCleanliness,

            // Security
            'sec_pct'                 => $secPct,
            'sec_daily_complete'      => $secDailyComplete,
            'sec_daily_ontime'        => $secDailyOntime,
            'sec_patrol_pct'          => $secPatrolPct,
            'sec_incident_rating'     => $secIncidentRating,
            'sec_complaint_pct'       => $secComplaintPct,
            'sec_prevent_crime'       => $secPreventCrime,
            'sec_breach_count'        => $secBreachCount,

            // Kepala Sekolah & Satuan (Semua Murni Real Database)
            'ks_admin_count'          => $ksAdminCount,
            'ks_admin_archived'       => $ksAdminArchived,
            'ks_admin_ontime'         => $ksAdminOntime,
            'unit_teacher_attendance' => $unitTeacherAttendance,
            'unit_attendance_months'  => $unitAttendanceMonths,
            'unit_teacher_hadir_sum'  => $unitTeacherHadirSum,
            'unit_teacher_tot_sum'    => $unitTeacherTotSum,
            'unit_tot_teachers'       => $unitTotTeachers,
            'unit_teacher_monthly_rate' => $unitTeacherMonthlyRate,
            'unit_tahfidz_pct'        => $unitTahfidzPct,
            'unit_tahsin_pct'         => $unitTahsinPct,
            'unit_diniyah_avg'        => $unitDiniyahAvg,
            'unit_baca_latin_pct'     => $unitBacaLatinPct,
            'unit_national_kurikulum_pct' => $unitNationalKurikulumPct,
            'unit_tunggakan_ratio'    => $unitTunggakanRatio,
            'unit_lomba_resmi_count'  => $unitLombaResmiCount,
            'unit_guru_kpi_b'         => $unitGuruKpiB,
            'unit_spmb_achievement'   => $spmbAchievementPct,
            'spmb_actual_count'       => $spmbActualCount,
            'spmb_target_count'       => $spmbTargetCount,
            'unit_alumni_favorite'    => $unitAlumniFavorite,
            'unit_turnover_rate'      => $unitTurnoverRate,
            'unit_parent_survey_avg'  => $unitParentSurveyAvg,
            'unit_student_survey_avg' => $unitStudentSurveyAvg,
            'unit_guru_berprestasi_pct' => $unitGuruBerprestasiPct,
            'unit_staff_survey_avg'   => $unitStaffSurveyAvg,
            'unit_kajian_guru_pct'    => $unitKajianGuruPct,
            'unit_kajian_monthly_rate'=> $unitKajianMonthlyRate,
            'unit_kajian_hadir_sum'   => $unitKajianHadirSum,
            'unit_kajian_target_total'=> $annualTargetUnitKajian,
            'unit_kajian_avg_weeks'   => $unitKajianAvgWeeks,
            'unit_kajian_months'      => $unitKajianMonths,
            'unit_teacher_tahfidz_pass' => $unitTeacherTahfidzPass,
            'turnover_count'          => $turnoverCount
        ];
    }

    // --- 7. PENGATURAN TARGET HARI KERJA & KAJIAN TAHUNAN (DEPUTI PENDIDIKAN) ---
    public function targetKerjaIndex(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        $taId = Auth::academicYearId();

        $activeTa = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$taId]);
        $allTa = Database::fetchAll("SELECT * FROM academic_years ORDER BY id DESC");

        $this->view('akfi/target_kerja', [
            'pageTitle' => 'Pengaturan Target Hari Kerja & Kajian Tahunan',
            'activeTa'  => $activeTa,
            'allTa'     => $allTa
        ]);
    }

    public function targetKerjaSave(): void {
        $this->requireRole(['deputi_pendidikan', 'direktur_pendidikan', 'operator_yayasan']);
        $targetTaId = (int)($_POST['academic_year_id'] ?? 0);
        $workdays = max(1, (int)($_POST['target_workdays'] ?? 264));
        $kajian = max(1, (int)($_POST['target_kajian'] ?? 48));

        $ta = Database::fetch("SELECT * FROM academic_years WHERE id = ?", [$targetTaId]);
        if (!$ta) {
            $this->setFlash('danger', 'Tahun ajaran tidak valid.');
            $this->redirect(Auth::baseUrl() . '/deputi/target-kerja');
            return;
        }

        Database::execute(
            "UPDATE academic_years SET target_workdays = ?, target_kajian = ?, updated_at = NOW() WHERE id = ?",
            [$workdays, $kajian, $targetTaId]
        );

        AuditLog::log('UPDATE_TARGET_KERJA_TAHUNAN', 'academic_years', $targetTaId, $ta, [
            'target_workdays' => $workdays,
            'target_kajian'   => $kajian
        ]);

        $this->setFlash('success', "Target tahunan untuk Tahun Ajaran {$ta['name']} ({$ta['semester']}) berhasil diperbarui: {$workdays} hari kerja dinas & {$kajian} pertemuan kajian.");
        $this->redirect(Auth::baseUrl() . '/deputi/target-kerja');
    }
}

