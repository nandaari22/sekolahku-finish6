<?php
declare(strict_types=1);

/**
 * Migrasi & sinkronisasi seluruh setingan dan data dari server TypeScript
 * (../data/school-db.json) ke database MySQL PHP (sekolahku).
 */
require_once __DIR__ . '/includes/repository.php';

if (PHP_SAPI !== 'cli') {
    $me = currentUser();
    if (!$me || ($me['role'] ?? '') !== 'admin') {
        http_response_code(403);
        echo '403 Forbidden — Hanya Administrator atau CLI yang dapat menjalankan migrasi.';
        exit(1);
    }
}

$dataDir = is_dir(__DIR__ . '/data') ? (__DIR__ . '/data') : (dirname(__DIR__) . '/data');
$shards = ['master', 'attendance', 'grades', 'learning', 'sts', 'settings'];
$ts = [];
$loadedFromShards = false;
foreach ($shards as $shard) {
    $shardFile = $dataDir . '/' . $shard . '.json';
    if (is_file($shardFile)) {
        $raw = file_get_contents($shardFile);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($decoded)) {
            $ts = array_merge($ts, $decoded);
            $loadedFromShards = true;
        }
    }
}

if (!$loadedFromShards) {
    $jsonPath = $dataDir . '/school-db.json';
    if (!is_file($jsonPath)) {
        $msg = "File data TypeScript tidak ditemukan di: {$dataDir}";
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "[ERROR] {$msg}\n");
            exit(1);
        }
        jsonResponse(['error' => $msg], 404);
    }

    $raw = file_get_contents($jsonPath);
    $ts = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($ts)) {
        $msg = 'Format JSON school-db.json tidak valid.';
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "[ERROR] {$msg}\n");
            exit(1);
        }
        jsonResponse(['error' => $msg], 400);
    }
}

$toMysqlDatetime = static function (?string $iso): string {
    $tsVal = $iso ? strtotime($iso) : false;
    return $tsVal !== false ? date('Y-m-d H:i:s', $tsVal) : nowIso();
};

$pdo = Database::getConnection();
Database::ensureSchemaColumns($pdo);
$pdo->beginTransaction();

try {
    // 1. Users (termasuk allowed_menus, class_id, student_id, lock_login_selection dari TS)
    $userStmt = $pdo->prepare(
        'REPLACE INTO `users` (`id`, `username`, `password`, `name`, `role`, `student_id`, `class_id`, `lock_login_selection`, `allowed_menus`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $tsUserIds = [];
    foreach (($ts['users'] ?? []) as $u) {
        if (empty($u['id']) || empty($u['username'])) continue;
        $tsUserIds[] = (string)$u['id'];
        $allowed = ($u['role'] ?? '') !== 'admin' && is_array($u['allowedMenus'] ?? null)
            ? json_encode(array_values($u['allowedMenus']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;
        $lockedFlag = (
            (($u['role'] ?? '') === 'siswa' || (($u['role'] ?? '') === 'sekretaris' && !empty($u['classId'])))
            && !empty($u['lockLoginSelection'])
        ) ? 1 : 0;
        $userStmt->execute([
            (string)$u['id'],
            (string)$u['username'],
            (string)($u['password'] ?? ''),
            (string)($u['name'] ?? $u['username']),
            (string)($u['role'] ?? 'guru'),
            !empty($u['studentId']) ? (string)$u['studentId'] : null,
            !empty($u['classId']) ? (string)$u['classId'] : null,
            $lockedFlag,
            $allowed,
        ]);
    }

    // 2. Classes
    $clsStmt = $pdo->prepare(
        'REPLACE INTO `classes` (`id`, `name`, `grade_level`, `homeroom_teacher`, `academic_year`, `capacity`)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['classes'] ?? []) as $c) {
        $clsStmt->execute([
            (string)$c['id'],
            (string)$c['name'],
            (string)($c['gradeLevel'] ?? 'Kelas X'),
            (string)($c['homeroomTeacher'] ?? ''),
            (string)($c['academicYear'] ?? '2026/2027'),
            max(1, (int)($c['capacity'] ?? 32)),
        ]);
    }

    // 3. Homeroom Teachers
    $wkStmt = $pdo->prepare(
        'REPLACE INTO `homeroom_teachers` (`id`, `nip`, `name`, `subject_specialty`, `phone`, `email`, `class_id`, `status`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['homeroomTeachers'] ?? []) as $wk) {
        $wkStmt->execute([
            (string)$wk['id'],
            (string)($wk['nip'] ?? '-'),
            (string)$wk['name'],
            (string)($wk['subjectSpecialty'] ?? 'Umum'),
            (string)($wk['phone'] ?? '-'),
            (string)($wk['email'] ?? '-'),
            (string)($wk['classId'] ?? ''),
            ($wk['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif',
        ]);
    }

    // 4. Students
    $stuStmt = $pdo->prepare(
        'REPLACE INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['students'] ?? []) as $s) {
        $stuStmt->execute([
            (string)$s['id'],
            (string)$s['nis'],
            (string)($s['nisn'] ?? ''),
            (string)$s['name'],
            (string)$s['classId'],
            ($s['gender'] ?? 'L') === 'P' ? 'P' : 'L',
            (string)($s['parentPhone'] ?? '-'),
            in_array($s['status'] ?? 'Aktif', ['Aktif', 'Pindah', 'Lulus'], true) ? $s['status'] : 'Aktif',
        ]);
    }

    // 5. Subject Items
    $subStmt = $pdo->prepare(
        'REPLACE INTO `subject_items` (`id`, `code`, `name`, `subject_group`, `kkm`, `hours_per_week`, `teacher_name`, `status`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['subjectItems'] ?? []) as $sub) {
        $subStmt->execute([
            (string)$sub['id'],
            (string)$sub['code'],
            (string)$sub['name'],
            (string)($sub['group'] ?? 'Umum'),
            (int)($sub['kkm'] ?? 75),
            (int)($sub['hoursPerWeek'] ?? 2),
            (string)($sub['teacherName'] ?? 'Guru Mata Pelajaran'),
            ($sub['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif',
        ]);
    }

    // 6. Absences & Full Attendance
    $absStmt = $pdo->prepare(
        'REPLACE INTO `absences` (`id`, `date`, `class_id`, `student_id`, `status`, `note`, `created_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['absences'] ?? []) as $a) {
        $absStmt->execute([
            (string)$a['id'],
            (string)$a['date'],
            (string)$a['classId'],
            (string)$a['studentId'],
            (string)$a['status'],
            (string)($a['note'] ?? ''),
            $toMysqlDatetime($a['createdAt'] ?? null),
        ]);
    }

    $fullStmt = $pdo->prepare(
        'REPLACE INTO `full_attendance` (`id`, `date`, `class_id`, `total_students`, `note`, `recorded_by`, `created_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['fullAttendance'] ?? []) as $f) {
        $fullStmt->execute([
            (string)$f['id'],
            (string)$f['date'],
            (string)$f['classId'],
            (int)($f['totalStudents'] ?? 0),
            (string)($f['note'] ?? ''),
            (string)($f['recordedBy'] ?? 'Guru Piket'),
            $toMysqlDatetime($f['createdAt'] ?? null),
        ]);
    }

    if (!empty($ts['truancies']) && is_array($ts['truancies'])) {
        if (function_exists('ensureMysqlTruanciesTable')) {
            ensureMysqlTruanciesTable($pdo);
        }
        $trnStmt = $pdo->prepare(
            'REPLACE INTO `truancies` (`id`, `date`, `class_id`, `student_id`, `hour_slot`, `subject`, `note`, `recorded_by`, `created_at`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($ts['truancies'] as $t) {
            $trnStmt->execute([
                (string)$t['id'],
                (string)$t['date'],
                (string)$t['classId'],
                (string)$t['studentId'],
                (string)$t['hourSlot'],
                (string)($t['subject'] ?? ''),
                (string)($t['note'] ?? ''),
                (string)($t['recordedBy'] ?? 'Guru Piket'),
                $toMysqlDatetime($t['createdAt'] ?? null),
            ]);
        }
    }

    // 7. Grades & Katrol Configs
    $grStmt = $pdo->prepare(
        'REPLACE INTO `grades` (`id`, `student_id`, `class_id`, `subject`, `tugas_json`, `ph_json`, `sts`, `sas`, `karakter_json`, `updated_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['grades'] ?? []) as $g) {
        $grStmt->execute([
            (string)$g['id'],
            (string)$g['studentId'],
            (string)$g['classId'],
            (string)$g['subject'],
            json_encode($g['tugas'] ?? array_fill(0, 7, null)),
            json_encode($g['ph'] ?? array_fill(0, 6, null)),
            isset($g['sts']) && $g['sts'] !== null ? (int)$g['sts'] : null,
            isset($g['sas']) && $g['sas'] !== null ? (int)$g['sas'] : null,
            json_encode($g['karakter'] ?? [null, null, null]),
            $toMysqlDatetime($g['updatedAt'] ?? null),
        ]);
    }

    $katStmt = $pdo->prepare(
        'REPLACE INTO `katrol_configs` (`id`, `class_id`, `subject`, `sts_min`, `sts_max`, `sas_min`, `sas_max`, `scale_base`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['katrolConfigs'] ?? []) as $k) {
        $katStmt->execute([
            (string)$k['id'],
            (string)$k['classId'],
            (string)$k['subject'],
            (int)($k['stsMin'] ?? 75),
            (int)($k['stsMax'] ?? 95),
            (int)($k['sasMin'] ?? 75),
            (int)($k['sasMax'] ?? 96),
            ($k['scaleBase'] ?? 'class') === 'global'
                ? 'global'
                : (($k['scaleBase'] ?? 'class') === 'hundred' ? 'hundred' : 'class'),
        ]);
    }

    // 8. Materials (normalisasi path gambar /src/assets/... -> assets/...)
    $matStmt = $pdo->prepare(
        'REPLACE INTO `materials` (`id`, `title`, `subject`, `class_id`, `type`, `summary`, `content`, `resource_url`, `cover_image`, `author_name`, `published_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['materials'] ?? []) as $m) {
        $cover = normalizeMediaUrl($m['coverImage'] ?? '');
        $matStmt->execute([
            (string)$m['id'],
            (string)$m['title'],
            (string)$m['subject'],
            (string)($m['classId'] ?? 'ALL'),
            (string)($m['type'] ?? 'Modul'),
            (string)($m['summary'] ?? ''),
            (string)($m['content'] ?? ''),
            (string)($m['resourceUrl'] ?? ''),
            $cover !== '' ? $cover : null,
            (string)($m['authorName'] ?? 'Guru Mata Pelajaran'),
            (string)($m['publishedAt'] ?? todayIso()),
        ]);
    }

    // 9. Curhat
    $curStmt = $pdo->prepare(
        'REPLACE INTO `curhat_entries` (`id`, `student_name`, `is_anonymous`, `class_id`, `category`, `mood`, `message`, `status`, `teacher_reply`, `replied_at`, `created_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['curhat'] ?? []) as $c) {
        $curStmt->execute([
            (string)$c['id'],
            (string)$c['studentName'],
            !empty($c['isAnonymous']) ? 1 : 0,
            (string)$c['classId'],
            (string)($c['category'] ?? 'Lainnya'),
            (string)($c['mood'] ?? 'Berharap'),
            (string)$c['message'],
            (string)($c['status'] ?? 'Menunggu'),
            (string)($c['teacherReply'] ?? ''),
            (string)($c['repliedAt'] ?? ''),
            (string)($c['createdAt'] ?? todayIso()),
        ]);
    }

    // 10. Violation Rules & Discipline Records
    $vrStmt = $pdo->prepare(
        'REPLACE INTO `violation_rules` (`id`, `code`, `name`, `category`, `points`, `sanction_guide`)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['violationRules'] ?? []) as $r) {
        $vrStmt->execute([
            (string)$r['id'],
            (string)$r['code'],
            (string)$r['name'],
            (string)($r['category'] ?? 'Ringan'),
            (int)($r['points'] ?? 5),
            (string)($r['sanctionGuide'] ?? ''),
        ]);
    }

    $drStmt = $pdo->prepare(
        'REPLACE INTO `discipline_records` (`id`, `date`, `class_id`, `student_id`, `rule_id`, `violation_name`, `category`, `points`, `description`, `reported_by`, `follow_up_status`, `follow_up_action`, `follow_up_date`, `follow_up_by`, `created_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['disciplineRecords'] ?? []) as $d) {
        $drStmt->execute([
            (string)$d['id'],
            (string)$d['date'],
            (string)$d['classId'],
            (string)$d['studentId'],
            (string)($d['ruleId'] ?? ''),
            (string)$d['violationName'],
            (string)($d['category'] ?? 'Ringan'),
            (int)($d['points'] ?? 0),
            (string)($d['description'] ?? ''),
            (string)($d['reportedBy'] ?? 'Guru Piket'),
            (string)($d['followUpStatus'] ?? 'Belum Ditindak'),
            (string)($d['followUpAction'] ?? ''),
            (string)($d['followUpDate'] ?? ''),
            (string)($d['followUpBy'] ?? ''),
            $toMysqlDatetime($d['createdAt'] ?? null),
        ]);
    }

    // 11. STS Scores & STS Attendance
    $ssStmt = $pdo->prepare(
        'REPLACE INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['stsScores'] ?? []) as $ss) {
        $ssStmt->execute([
            (string)$ss['id'],
            (string)$ss['studentId'],
            (string)$ss['classId'],
            (string)$ss['academicYear'],
            (string)$ss['semester'],
            (string)$ss['subject'],
            isset($ss['tp1']) && $ss['tp1'] !== null ? (int)$ss['tp1'] : null,
            isset($ss['tp2']) && $ss['tp2'] !== null ? (int)$ss['tp2'] : null,
            isset($ss['tp3']) && $ss['tp3'] !== null ? (int)$ss['tp3'] : null,
            (int)($ss['kkm'] ?? 75),
            isset($ss['score']) && $ss['score'] !== null ? (int)$ss['score'] : null,
            (string)($ss['competencyNote'] ?? ''),
            $toMysqlDatetime($ss['updatedAt'] ?? null),
        ]);
    }

    $saStmt = $pdo->prepare(
        'REPLACE INTO `sts_attendance` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `sakit`, `izin`, `alpha`, `homeroom_note`, `updated_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['stsAttendance'] ?? []) as $sa) {
        $saStmt->execute([
            (string)$sa['id'],
            (string)$sa['studentId'],
            (string)$sa['classId'],
            (string)$sa['academicYear'],
            (string)$sa['semester'],
            (int)($sa['sakit'] ?? 0),
            (int)($sa['izin'] ?? 0),
            (int)($sa['alpha'] ?? 0),
            (string)($sa['homeroomNote'] ?? ''),
            $toMysqlDatetime($sa['updatedAt'] ?? null),
        ]);
    }

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `semester_scores` (
            `id` varchar(191) NOT NULL,
            `student_id` varchar(64) NOT NULL,
            `class_id` varchar(64) NOT NULL,
            `academic_year` varchar(32) NOT NULL,
            `semester` varchar(32) NOT NULL,
            `scores_json` longtext NOT NULL,
            `updated_at` varchar(64) DEFAULT NULL,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $semStmt = $pdo->prepare(
        'REPLACE INTO `semester_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `scores_json`, `updated_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['semesterScores'] ?? []) as $sm) {
        if (empty($sm['id'])) continue;
        $semStmt->execute([
            (string)$sm['id'],
            (string)($sm['studentId'] ?? ''),
            (string)($sm['classId'] ?? ''),
            (string)($sm['academicYear'] ?? '2026/2027'),
            (($sm['semester'] ?? '') === 'Semester 2 (Genap)') ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)',
            json_encode(is_array($sm['scores'] ?? null) ? $sm['scores'] : [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            (string)($sm['updatedAt'] ?? date(DATE_ATOM)),
        ]);
    }

    // 12. Schedules, Journals & Teaching Modules
    $schStmt = $pdo->prepare(
        'REPLACE INTO `schedules` (`id`, `class_id`, `day`, `time_slot`, `subject`, `teacher_name`, `room`, `note`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['schedules'] ?? []) as $s) {
        if (empty($s['id'])) continue;
        $schStmt->execute([
            (string)$s['id'],
            (string)($s['classId'] ?? ''),
            (string)($s['day'] ?? 'Senin'),
            (string)($s['timeSlot'] ?? '07:00 - 08:30'),
            (string)($s['subject'] ?? ''),
            (string)($s['teacherName'] ?? 'Guru Pengampu'),
            (string)($s['room'] ?? 'Ruang Kelas'),
            (string)($s['note'] ?? ''),
        ]);
    }

    $jrnStmt = $pdo->prepare(
        'REPLACE INTO `journals` (`id`, `date`, `class_id`, `subject`, `teacher_name`, `hour_number`, `topic`, `attendance_summary`, `notes`, `created_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['journals'] ?? []) as $j) {
        if (empty($j['id'])) continue;
        $jrnStmt->execute([
            (string)$j['id'],
            (string)($j['date'] ?? todayIso()),
            (string)($j['classId'] ?? ''),
            (string)($j['subject'] ?? ''),
            (string)($j['teacherName'] ?? 'Guru Pengampu'),
            (string)($j['hourNumber'] ?? 'Jam Ke 1-2'),
            (string)($j['topic'] ?? ''),
            (string)($j['attendanceSummary'] ?? ''),
            (string)($j['notes'] ?? ''),
            $toMysqlDatetime($j['createdAt'] ?? null),
        ]);
    }

    $modStmt = $pdo->prepare(
        'REPLACE INTO `teaching_modules` (`id`, `title`, `subject`, `grade_level`, `semester`, `allocated_hours`, `topic`, `learning_objectives`, `pancasila_dimensions`, `learning_model`, `activities`, `assessment`, `file_url`, `author_name`, `created_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['teachingModules'] ?? []) as $m) {
        if (empty($m['id'])) continue;
        $dims = is_array($m['pancasilaDimensions'] ?? null) ? array_values(array_map('strval', $m['pancasilaDimensions'])) : [];
        $modStmt->execute([
            (string)$m['id'],
            (string)($m['title'] ?? ''),
            (string)($m['subject'] ?? ''),
            (string)($m['gradeLevel'] ?? 'Kelas X (Fase E)'),
            ($m['semester'] ?? 'Genap') === 'Ganjil' ? 'Ganjil' : 'Genap',
            (string)($m['allocatedHours'] ?? '2 x 45 Menit'),
            (string)($m['topic'] ?? ''),
            (string)($m['learningObjectives'] ?? ''),
            json_encode($dims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            (string)($m['learningModel'] ?? 'Problem Based Learning (PBL)'),
            (string)($m['activities'] ?? ''),
            (string)($m['assessment'] ?? ''),
            !empty($m['fileUrl']) ? (string)$m['fileUrl'] : null,
            (string)($m['authorName'] ?? 'Guru Pengampu'),
            (string)($m['createdAt'] ?? todayIso()),
        ]);
    }

    // 13. TKA Scores & Custom Subjects + App Settings (sts_settings & login_settings)
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `tka_scores` (
            `id` varchar(128) NOT NULL,
            `student_id` varchar(64) NOT NULL,
            `class_id` varchar(64) NOT NULL,
            `subjects_json` longtext NOT NULL,
            `tka_mat` decimal(6,2) DEFAULT NULL,
            `tka_bin` decimal(6,2) DEFAULT NULL,
            `custom_scores_json` longtext DEFAULT NULL,
            `updated_at` varchar(64) DEFAULT NULL,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    try {
        $pdo->exec('ALTER TABLE `tka_scores` ADD COLUMN `custom_scores_json` longtext DEFAULT NULL AFTER `tka_bin`');
    } catch (Throwable $e) {
        // column already exists
    }
    $tkaStmt = $pdo->prepare(
        'REPLACE INTO `tka_scores` (`id`, `student_id`, `class_id`, `subjects_json`, `tka_mat`, `tka_bin`, `custom_scores_json`, `updated_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (($ts['tkaScores'] ?? []) as $tr) {
        if (empty($tr['id'])) continue;
        $tkaStmt->execute([
            (string)$tr['id'],
            (string)($tr['studentId'] ?? ''),
            (string)($tr['classId'] ?? ''),
            json_encode(is_array($tr['subjects'] ?? null) ? $tr['subjects'] : [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            isset($tr['tkaMat']) && $tr['tkaMat'] !== null ? (float)$tr['tkaMat'] : null,
            isset($tr['tkaBin']) && $tr['tkaBin'] !== null ? (float)$tr['tkaBin'] : null,
            json_encode(is_array($tr['customScores'] ?? null) ? $tr['customScores'] : [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            (string)($tr['updatedAt'] ?? date(DATE_ATOM)),
        ]);
    }

    $setStmt = $pdo->prepare('REPLACE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (?, ?)');
    $stsSettings = SchoolRepository::normalizeStsSettings(is_array($ts['stsSettings'] ?? null) ? $ts['stsSettings'] : null);
    $loginSettings = SchoolRepository::normalizeLoginSettings(
        is_array($ts['loginSettings'] ?? null) ? $ts['loginSettings'] : null,
        (string)$stsSettings['schoolName']
    );
    $tkaCustomSubjects = SchoolRepository::normalizeTkaCustomSubjects(
        is_array($ts['tkaCustomSubjects'] ?? null) ? $ts['tkaCustomSubjects'] : null
    );
    $rawAy = is_array($ts['academicYears'] ?? null) ? $ts['academicYears'] : null;
    $activeAyId = trim((string)($ts['activeAcademicYearId'] ?? ''));
    $activeAy = trim((string)($ts['activeAcademicYear'] ?? '2026/2027')) ?: '2026/2027';
    $activeSem = (($ts['activeSemester'] ?? '') === 'Genap') ? 'Genap' : 'Ganjil';
    $normAy = SchoolRepository::normalizeAcademicYears($rawAy, $activeAyId, $activeAy, $activeSem);
    $autoBackupSettings = SchoolRepository::normalizeAutoBackupSettings(
        is_array($ts['autoBackupSettings'] ?? null) ? $ts['autoBackupSettings'] : null
    );
    $setStmt->execute(['sts_settings', json_encode($stsSettings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    $setStmt->execute(['login_settings', json_encode($loginSettings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    $setStmt->execute(['auto_backup_settings', json_encode($autoBackupSettings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    $setStmt->execute(['tka_custom_subjects', json_encode($tkaCustomSubjects, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    $setStmt->execute(['academic_years', json_encode($normAy['academicYears'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    $setStmt->execute(['active_academic_year_id', json_encode($normAy['activeAcademicYearId'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    $setStmt->execute(['active_academic_year', json_encode($normAy['activeAcademicYear'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    $setStmt->execute(['active_semester', json_encode($normAy['activeSemester'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);

    // 14. Deleted Archive (trash.json) & Online Presence schema sync
    if (function_exists('ensureMysqlPresenceTable')) {
        ensureMysqlPresenceTable($pdo);
    }
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `deleted_archive` (
            `id` varchar(64) NOT NULL,
            `entity_type` varchar(64) NOT NULL,
            `category_label` varchar(64) NOT NULL,
            `title` varchar(255) NOT NULL,
            `detail` text DEFAULT NULL,
            `item_count` int(11) NOT NULL DEFAULT 1,
            `payload_json` longtext NOT NULL,
            `deleted_by` varchar(128) DEFAULT NULL,
            `deleted_at` varchar(64) NOT NULL,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $trashFile = $dataDir . '/trash.json';
    if (is_file($trashFile)) {
        $trashRaw = file_get_contents($trashFile);
        $trashDecoded = is_string($trashRaw) ? json_decode($trashRaw, true) : null;
        if (is_array($trashDecoded)) {
            $trashList = (isset($trashDecoded['items']) && is_array($trashDecoded['items']))
                ? $trashDecoded['items']
                : (isset($trashDecoded[0]) ? $trashDecoded : []);
            $trashStmt = $pdo->prepare(
                'REPLACE INTO `deleted_archive` (`id`, `entity_type`, `category_label`, `title`, `detail`, `item_count`, `payload_json`, `deleted_by`, `deleted_at`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($trashList as $ti) {
                if (!is_array($ti) || empty($ti['id'])) continue;
                $trashStmt->execute([
                    (string)$ti['id'],
                    (string)($ti['entityType'] ?? 'unknown'),
                    (string)($ti['categoryLabel'] ?? 'Arsip'),
                    mb_substr((string)($ti['title'] ?? 'Data'), 0, 250),
                    (string)($ti['detail'] ?? ''),
                    max(1, (int)($ti['itemCount'] ?? 1)),
                    json_encode($ti['payload'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                    mb_substr((string)($ti['deletedBy'] ?? 'Administrator'), 0, 120),
                    (string)($ti['deletedAt'] ?? date(DATE_ATOM)),
                ]);
            }
        }
    }

    $pdo->commit();

    $summary = [
        'ok' => true,
        'users' => count($ts['users'] ?? []),
        'classes' => count($ts['classes'] ?? []),
        'homeroomTeachers' => count($ts['homeroomTeachers'] ?? []),
        'students' => count($ts['students'] ?? []),
        'subjectItems' => count($ts['subjectItems'] ?? []),
        'grades' => count($ts['grades'] ?? []),
        'katrolConfigs' => count($ts['katrolConfigs'] ?? []),
        'stsScores' => count($ts['stsScores'] ?? []),
        'semesterScores' => count($ts['semesterScores'] ?? []),
        'tkaScores' => count($ts['tkaScores'] ?? []),
        'tkaCustomSubjects' => count($tkaCustomSubjects),
        'schedules' => count($ts['schedules'] ?? []),
        'journals' => count($ts['journals'] ?? []),
        'teachingModules' => count($ts['teachingModules'] ?? []),
        'academicYears' => count($normAy['academicYears']),
        'activeAcademicYear' => $normAy['activeAcademicYear'],
        'activeSemester' => $normAy['activeSemester'],
        'stsSettings' => $stsSettings['schoolName'],
        'loginSettings' => $loginSettings['schoolName'],
    ];

    if (PHP_SAPI === 'cli') {
        echo "[OK] Migrasi setingan & data TypeScript -> MySQL selesai:\n";
        echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
        exit(0);
    }
    jsonResponse($summary);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "[ERROR] {$e->getMessage()}\n");
        exit(1);
    }
    jsonResponse(['error' => $e->getMessage()], 500);
}
