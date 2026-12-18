<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

final class SchoolRepository
{
    public const DEFAULT_DRIVE_FOLDER_ID = '1Yf1ufo1kgsUTmIzr50zOpP_CBhDYS9gE';
    public const DEFAULT_EVIDENCE_FOLDER_ID = '1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf';

    private static function mapRows(PDO $pdo, string $sql, callable $mapper): array
    {
        $stmt = $pdo->query($sql);
        if (!$stmt) {
            return [];
        }
        $rows = [];
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $rows[] = $mapper($r);
        }
        $stmt->closeCursor();
        unset($stmt);
        return $rows;
    }

    private static function emptyState(): array
    {
        return [
            'users' => [],
            'homeroomTeachers' => [],
            'classes' => [],
            'students' => [],
            'absences' => [],
            'fullAttendance' => [],
            'truancies' => [],
            'grades' => [],
            'katrolConfigs' => [],
            'materials' => [],
            'curhat' => [],
            'violationRules' => [],
            'disciplineRecords' => [],
            'stsScores' => [],
            'stsAttendance' => [],
            'semesterScores' => [],
            'tkaScores' => [],
            'tkaCustomSubjects' => self::defaultTkaCustomSubjects(),
            'stsSettings' => self::defaultStsSettings(),
            'loginSettings' => self::defaultLoginSettings(),
            'autoBackupSettings' => self::defaultAutoBackupSettings(),
            'subjectItems' => [],
            'subjects' => [],
            'schedules' => [],
            'journals' => [],
            'teachingModules' => [],
            'academicYears' => self::defaultAcademicYears(),
            'activeAcademicYearId' => 'tp-20262027-ganjil',
            'activeAcademicYear' => '2026/2027',
            'activeSemester' => 'Ganjil',
        ];
    }

    public static function getLoginState(): array
    {
        if (Database::isJsonMode()) {
            $master = Database::readJsonShard('master');
            $settings = Database::readJsonShard('settings');
            $portalUsers = array_values(array_map(
                static function (array $u): array {
                    $u['hasPassword'] = trim((string)($u['password'] ?? '')) !== '';
                    unset($u['password']);
                    $u['lockLoginSelection'] = !empty($u['lockLoginSelection']);
                    return $u;
                },
                array_filter($master['users'] ?? [], static fn (array $u): bool => ($u['role'] ?? '') === 'siswa')
            ));
            $stsSettings = self::normalizeStsSettings(is_array($settings['stsSettings'] ?? null) ? $settings['stsSettings'] : null);
            $loginSettings = self::normalizeLoginSettings(
                is_array($settings['loginSettings'] ?? null) ? $settings['loginSettings'] : null,
                (string)($stsSettings['schoolName'] ?? 'SMP NEGERI 4 TULUNGAGUNG')
            );
            return [
                'classes' => $master['classes'] ?? [],
                'students' => $master['students'] ?? [],
                'users' => $portalUsers,
                'loginSettings' => $loginSettings,
                'schoolCity' => (string)($stsSettings['city'] ?? 'Tulungagung'),
            ];
        }

        $pdo = Database::getConnection();
        $classes = self::mapRows($pdo, 'SELECT `id`, `name`, `grade_level`, `homeroom_teacher`, `academic_year`, `capacity` FROM `classes` ORDER BY `grade_level` ASC, `name` ASC', static fn (array $r): array => [
            'id' => $r['id'],
            'name' => $r['name'],
            'gradeLevel' => $r['grade_level'],
            'homeroomTeacher' => $r['homeroom_teacher'],
            'academicYear' => $r['academic_year'],
            'capacity' => (int)$r['capacity'],
        ]);
        $students = self::mapRows($pdo, 'SELECT `id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status` FROM `students` ORDER BY `name` ASC', static fn (array $r): array => [
            'id' => $r['id'],
            'nis' => $r['nis'],
            'nisn' => $r['nisn'],
            'name' => $r['name'],
            'classId' => $r['class_id'],
            'gender' => $r['gender'],
            'parentPhone' => $r['parent_phone'],
            'status' => $r['status'],
        ]);
        $portalUsers = self::mapRows($pdo, "SELECT `id`, `username`, `password`, `name`, `role`, `student_id`, `class_id`, `lock_login_selection`, `allowed_menus` FROM `users` WHERE `role` = 'siswa' ORDER BY `created_at` ASC, `id` ASC", static function (array $r): array {
            $u = [
                'id' => $r['id'],
                'username' => $r['username'],
                'name' => $r['name'],
                'role' => $r['role'],
                'hasPassword' => trim((string)($r['password'] ?? '')) !== '',
                'lockLoginSelection' => !empty($r['lock_login_selection']),
            ];
            if (!empty($r['student_id'])) $u['studentId'] = $r['student_id'];
            if (!empty($r['class_id'])) $u['classId'] = $r['class_id'];
            if (!empty($r['allowed_menus'])) {
                $decoded = json_decode((string)$r['allowed_menus'], true);
                if (is_array($decoded)) $u['allowedMenus'] = $decoded;
            }
            return $u;
        });

        $stmt = $pdo->query("SELECT `setting_key`, `setting_value` FROM `app_settings` WHERE `setting_key` IN ('sts_settings', 'login_settings')");
        $settingsMap = [];
        if ($stmt) {
            while ($sr = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $settingsMap[$sr['setting_key']] = json_decode((string)$sr['setting_value'], true);
            }
            $stmt->closeCursor();
        }
        $stsSettings = self::normalizeStsSettings(is_array($settingsMap['sts_settings'] ?? null) ? $settingsMap['sts_settings'] : null);
        $loginSettings = self::normalizeLoginSettings(
            is_array($settingsMap['login_settings'] ?? null) ? $settingsMap['login_settings'] : null,
            (string)($stsSettings['schoolName'] ?? 'SMP NEGERI 4 TULUNGAGUNG')
        );

        return [
            'classes' => $classes,
            'students' => $students,
            'users' => $portalUsers,
            'loginSettings' => $loginSettings,
            'schoolCity' => (string)($stsSettings['city'] ?? 'Tulungagung'),
        ];
    }

    public static function getStateForMenu(string $menu): array
    {
        switch (true) {
            case $menu === 'tahun-pelajaran':
                $sections = ['classes', 'students', 'homeroomTeachers', 'absences', 'grades', 'disciplineRecords', 'journals', 'materials', 'stsSettings', 'academicYears'];
                break;
            case $menu === 'walikelas':
                $sections = ['homeroomTeachers', 'classes', 'students', 'subjects'];
                break;
            case $menu === 'kelas':
            case $menu === 'siswa':
                $sections = ['classes', 'students', 'academicYears'];
                break;
            case $menu === 'mapel':
                $sections = ['subjectItems'];
                break;
            case $menu === 'jadwal':
                $sections = ['classes', 'subjects', 'subjectItems', 'schedules'];
                break;
            case $menu === 'jurnal':
                $sections = ['classes', 'subjects', 'subjectItems', 'journals'];
                break;
            case $menu === 'modul-ajar':
                $sections = ['classes', 'subjects', 'teachingModules'];
                break;
            case $menu === 'materi':
            case str_starts_with($menu, 'materi-'):
                $sections = ['materials', 'classes', 'subjects', 'subjectItems'];
                break;
            case $menu === 'penilaian':
            case str_starts_with($menu, 'penilaian-'):
                $sections = ['classes', 'students', 'subjects', 'subjectItems', 'grades', 'katrolConfigs', 'stsSettings'];
                break;
            case $menu === 'backup-restore':
                $sections = ['classes', 'students', 'homeroomTeachers', 'absences', 'fullAttendance', 'truancies', 'grades', 'stsScores', 'semesterScores', 'tkaScores', 'tkaCustomSubjects', 'stsSettings', 'users', 'autoBackupSettings', 'academicYears'];
                break;
            case $menu === 'daftar-akun-aktif':
                $sections = ['classes', 'loginSettings'];
                break;
            case $menu === 'users-admin':
                $sections = ['users', 'classes', 'students', 'loginSettings', 'stsSettings'];
                break;
            case str_starts_with($menu, 'absensi-'):
                $sections = ['classes', 'students', 'homeroomTeachers', 'absences', 'fullAttendance', 'truancies', 'subjects', 'subjectItems'];
                break;
            case str_starts_with($menu, 'curhat-'):
                $sections = ['classes', 'curhat'];
                break;
            case str_starts_with($menu, 'kedisiplinan-'):
                $sections = ['classes', 'students', 'violationRules', 'disciplineRecords'];
                break;
            case str_starts_with($menu, 'raport-sts-'):
                $sections = ['classes', 'students', 'subjects', 'stsScores', 'stsAttendance', 'stsSettings', 'absences', 'homeroomTeachers'];
                break;
            case str_starts_with($menu, 'raport-semester-'):
                $sections = ['classes', 'students', 'subjects', 'subjectItems', 'semesterScores', 'stsSettings', 'homeroomTeachers'];
                break;
            case str_starts_with($menu, 'analisis-tka-'):
                $sections = ['classes', 'students', 'tkaScores', 'tkaCustomSubjects', 'stsSettings', 'academicYears'];
                break;
            case $menu === 'dashboard':
            default:
                $sections = ['students', 'absences', 'fullAttendance', 'truancies', 'curhat', 'classes', 'homeroomTeachers', 'disciplineRecords', 'subjects', 'grades', 'katrolConfigs', 'autoBackupSettings', 'academicYears', 'semesterScores'];
                break;
        }

        if (!in_array('loginSettings', $sections, true)) {
            $sections[] = 'loginSettings';
        }
        if (!in_array('academicYears', $sections, true)) {
            $sections[] = 'academicYears';
        }

        return self::getStateForSections($sections);
    }

    public static function getStateForSections(array $sections): array
    {
        $need = array_flip($sections);
        $state = self::emptyState();

        if (Database::isJsonMode()) {
            $masterLoaded = false;
            $master = [];
            $loadMaster = static function () use (&$masterLoaded, &$master): array {
                if (!$masterLoaded) {
                    $master = Database::readJsonShard('master');
                    $masterLoaded = true;
                }
                return $master;
            };

            if (isset($need['users'])) {
                $state['users'] = $loadMaster()['users'] ?? [];
            }
            if (isset($need['homeroomTeachers'])) {
                $state['homeroomTeachers'] = $loadMaster()['homeroomTeachers'] ?? [];
            }
            if (isset($need['classes'])) {
                $state['classes'] = $loadMaster()['classes'] ?? [];
            }
            if (isset($need['students'])) {
                $state['students'] = $loadMaster()['students'] ?? [];
            }
            if (isset($need['subjectItems']) || isset($need['subjects'])) {
                $m = $loadMaster();
                $state['subjectItems'] = $m['subjectItems'] ?? [];
                $state['subjects'] = $m['subjects'] ?? [];
            }
            if (isset($need['absences']) || isset($need['fullAttendance']) || isset($need['truancies'])) {
                $att = Database::readJsonShard('attendance');
                if (isset($need['absences'])) $state['absences'] = $att['absences'] ?? [];
                if (isset($need['fullAttendance'])) $state['fullAttendance'] = $att['fullAttendance'] ?? [];
                if (isset($need['truancies'])) $state['truancies'] = $att['truancies'] ?? [];
            }
            if (isset($need['grades']) || isset($need['katrolConfigs'])) {
                $gr = Database::readJsonShard('grades');
                if (isset($need['grades'])) $state['grades'] = $gr['grades'] ?? [];
                if (isset($need['katrolConfigs'])) $state['katrolConfigs'] = $gr['katrolConfigs'] ?? [];
            }
            if (isset($need['materials']) || isset($need['curhat']) || isset($need['violationRules']) || isset($need['disciplineRecords']) || isset($need['schedules']) || isset($need['journals']) || isset($need['teachingModules'])) {
                $lr = Database::readJsonShard('learning');
                if (isset($need['materials'])) {
                    $state['materials'] = array_map(static function ($m): array {
                        $arr = is_array($m) ? $m : [];
                        $targetIds = normalizeMaterialTargetIds($arr['classIds'] ?? null, $arr['classId'] ?? 'ALL');
                        $arr['classId'] = implode(',', $targetIds);
                        $arr['classIds'] = $targetIds;
                        return $arr;
                    }, is_array($lr['materials'] ?? null) ? $lr['materials'] : []);
                }
                if (isset($need['curhat'])) $state['curhat'] = $lr['curhat'] ?? [];
                if (isset($need['violationRules'])) $state['violationRules'] = $lr['violationRules'] ?? [];
                if (isset($need['disciplineRecords'])) $state['disciplineRecords'] = $lr['disciplineRecords'] ?? [];
                if (isset($need['schedules'])) $state['schedules'] = $lr['schedules'] ?? [];
                if (isset($need['journals'])) $state['journals'] = $lr['journals'] ?? [];
                if (isset($need['teachingModules'])) $state['teachingModules'] = $lr['teachingModules'] ?? [];
            }
            if (isset($need['stsScores']) || isset($need['stsAttendance']) || isset($need['semesterScores']) || isset($need['tkaScores']) || isset($need['tkaCustomSubjects'])) {
                $sts = Database::readJsonShard('sts');
                if (isset($need['stsScores'])) $state['stsScores'] = $sts['stsScores'] ?? [];
                if (isset($need['stsAttendance'])) $state['stsAttendance'] = $sts['stsAttendance'] ?? [];
                if (isset($need['semesterScores'])) $state['semesterScores'] = $sts['semesterScores'] ?? [];
                if (isset($need['tkaScores'])) $state['tkaScores'] = $sts['tkaScores'] ?? [];
                if (isset($need['tkaCustomSubjects'])) {
                    $state['tkaCustomSubjects'] = self::normalizeTkaCustomSubjects(
                        is_array($sts['tkaCustomSubjects'] ?? null) ? $sts['tkaCustomSubjects'] : null
                    );
                }
            }
            $set = Database::readJsonShard('settings');
            if (isset($need['stsSettings']) || isset($need['loginSettings']) || isset($need['autoBackupSettings'])) {
                $state['stsSettings'] = self::normalizeStsSettings(is_array($set['stsSettings'] ?? null) ? $set['stsSettings'] : null);
                $state['loginSettings'] = self::normalizeLoginSettings(
                    is_array($set['loginSettings'] ?? null) ? $set['loginSettings'] : null,
                    (string)($state['stsSettings']['schoolName'] ?? 'SMP NEGERI 4 TULUNGAGUNG')
                );
                $state['autoBackupSettings'] = self::normalizeAutoBackupSettings(
                    is_array($set['autoBackupSettings'] ?? null) ? $set['autoBackupSettings'] : null
                );
            }
            $normAy = self::normalizeAcademicYears(
                is_array($set['academicYears'] ?? null) ? $set['academicYears'] : null,
                (string)($set['activeAcademicYearId'] ?? ''),
                (string)($set['activeAcademicYear'] ?? '2026/2027'),
                (string)($set['activeSemester'] ?? 'Ganjil')
            );
            $state['academicYears'] = $normAy['academicYears'];
            $state['activeAcademicYearId'] = $normAy['activeAcademicYearId'];
            $state['activeAcademicYear'] = $normAy['activeAcademicYear'];
            $state['activeSemester'] = $normAy['activeSemester'];
            return $state;
        }

        $pdo = Database::getConnection();

        if (isset($need['users'])) {
            $state['users'] = self::mapRows($pdo, 'SELECT * FROM `users` ORDER BY `created_at` ASC, `id` ASC', static fn (array $r): array => self::formatUserRow($r));
        }

        if (isset($need['homeroomTeachers'])) {
            $state['homeroomTeachers'] = self::mapRows($pdo, 'SELECT * FROM `homeroom_teachers` ORDER BY `id` ASC', static fn (array $r): array => [
                'id' => $r['id'],
                'nip' => $r['nip'],
                'name' => $r['name'],
                'subjectSpecialty' => $r['subject_specialty'],
                'phone' => $r['phone'],
                'email' => $r['email'],
                'classId' => $r['class_id'],
                'status' => $r['status'],
            ]);
        }

        if (isset($need['classes'])) {
            $state['classes'] = self::mapRows($pdo, 'SELECT * FROM `classes` ORDER BY `grade_level` ASC, `name` ASC', static fn (array $r): array => [
                'id' => $r['id'],
                'name' => $r['name'],
                'gradeLevel' => $r['grade_level'],
                'homeroomTeacher' => $r['homeroom_teacher'],
                'academicYear' => $r['academic_year'],
                'capacity' => (int)$r['capacity'],
            ]);
        }

        if (isset($need['students'])) {
            $state['students'] = self::mapRows($pdo, 'SELECT * FROM `students` ORDER BY `name` ASC', static fn (array $r): array => [
                'id' => $r['id'],
                'nis' => $r['nis'],
                'nisn' => $r['nisn'],
                'name' => $r['name'],
                'classId' => $r['class_id'],
                'gender' => $r['gender'],
                'parentPhone' => $r['parent_phone'],
                'status' => $r['status'],
            ]);
        }

        if (isset($need['absences'])) {
            $state['absences'] = self::mapRows($pdo, 'SELECT * FROM `absences` ORDER BY `date` DESC, `created_at` DESC', static fn (array $r): array => [
                'id' => $r['id'],
                'date' => $r['date'],
                'classId' => $r['class_id'],
                'studentId' => $r['student_id'],
                'status' => $r['status'],
                'note' => $r['note'],
                'createdAt' => $r['created_at'],
            ]);
        }

        if (isset($need['fullAttendance'])) {
            $state['fullAttendance'] = self::mapRows($pdo, 'SELECT * FROM `full_attendance` ORDER BY `date` DESC, `created_at` DESC', static fn (array $r): array => [
                'id' => $r['id'],
                'date' => $r['date'],
                'classId' => $r['class_id'],
                'totalStudents' => (int)$r['total_students'],
                'note' => $r['note'],
                'recordedBy' => $r['recorded_by'],
                'createdAt' => $r['created_at'],
            ]);
        }

        if (isset($need['truancies'])) {
            try {
                $state['truancies'] = self::mapRows($pdo, 'SELECT * FROM `truancies` ORDER BY `date` DESC, `created_at` DESC', static fn (array $r): array => [
                    'id' => $r['id'],
                    'date' => $r['date'],
                    'classId' => $r['class_id'],
                    'studentId' => $r['student_id'],
                    'hourSlot' => (string)($r['hour_slot'] ?? ''),
                    'subject' => (string)($r['subject'] ?? ''),
                    'note' => (string)($r['note'] ?? ''),
                    'recordedBy' => (string)($r['recorded_by'] ?? ''),
                    'createdAt' => (string)($r['created_at'] ?? ''),
                ]);
            } catch (Throwable $e) {
                ensureMysqlTruanciesTable($pdo);
                $state['truancies'] = [];
            }
        }

        if (isset($need['grades'])) {
            $state['grades'] = self::mapRows($pdo, 'SELECT * FROM `grades`', static function (array $r): array {
                $tugas = json_decode((string)$r['tugas_json'], true);
                $ph = json_decode((string)$r['ph_json'], true);
                $karakter = json_decode((string)$r['karakter_json'], true);
                return [
                    'id' => $r['id'],
                    'studentId' => $r['student_id'],
                    'classId' => $r['class_id'],
                    'subject' => $r['subject'],
                    'tugas' => is_array($tugas) ? $tugas : [null, null, null, null, null, null, null],
                    'ph' => is_array($ph) ? $ph : [null, null, null, null, null, null],
                    'sts' => $r['sts'] !== null ? (int)$r['sts'] : null,
                    'sas' => $r['sas'] !== null ? (int)$r['sas'] : null,
                    'karakter' => is_array($karakter) && count($karakter) === 3 ? $karakter : [null, null, null],
                    'updatedAt' => $r['updated_at'],
                ];
            });
        }

        if (isset($need['katrolConfigs'])) {
            $state['katrolConfigs'] = self::mapRows($pdo, 'SELECT * FROM `katrol_configs`', static fn (array $r): array => [
                'id' => $r['id'],
                'classId' => $r['class_id'],
                'subject' => $r['subject'],
                'stsMin' => (int)$r['sts_min'],
                'stsMax' => (int)$r['sts_max'],
                'sasMin' => (int)$r['sas_min'],
                'sasMax' => (int)$r['sas_max'],
                'scaleBase' => $r['scale_base'],
            ]);
        }

        if (isset($need['materials'])) {
            $state['materials'] = self::mapRows($pdo, 'SELECT * FROM `materials` ORDER BY `published_at` DESC, `id` DESC', static function (array $r): array {
                $targetIds = normalizeMaterialTargetIds($r['target_class_ids'] ?? null, $r['class_id'] ?? 'ALL');
                return [
                    'id' => $r['id'],
                    'title' => $r['title'],
                    'subject' => $r['subject'],
                    'classId' => implode(',', $targetIds),
                    'classIds' => $targetIds,
                    'type' => $r['type'],
                    'summary' => $r['summary'],
                    'content' => $r['content'],
                    'resourceUrl' => $r['resource_url'],
                    'coverImage' => normalizeMediaUrl($r['cover_image'] ?: ''),
                    'authorName' => $r['author_name'],
                    'publishedAt' => $r['published_at'],
                ];
            });
        }

        if (isset($need['curhat'])) {
            $state['curhat'] = self::mapRows($pdo, 'SELECT * FROM `curhat_entries` ORDER BY `created_at` DESC, `id` DESC', static fn (array $r): array => [
                'id' => $r['id'],
                'studentName' => $r['student_name'],
                'isAnonymous' => (bool)$r['is_anonymous'],
                'classId' => $r['class_id'],
                'category' => $r['category'],
                'mood' => $r['mood'],
                'message' => $r['message'],
                'status' => $r['status'],
                'teacherReply' => $r['teacher_reply'],
                'repliedAt' => $r['replied_at'],
                'createdAt' => $r['created_at'],
            ]);
        }

        if (isset($need['violationRules'])) {
            $state['violationRules'] = self::mapRows($pdo, 'SELECT * FROM `violation_rules` ORDER BY `code` ASC', static fn (array $r): array => [
                'id' => $r['id'],
                'code' => $r['code'],
                'name' => $r['name'],
                'category' => $r['category'],
                'points' => (int)$r['points'],
                'sanctionGuide' => $r['sanction_guide'],
            ]);
        }

        if (isset($need['disciplineRecords'])) {
            $state['disciplineRecords'] = self::mapRows($pdo, 'SELECT * FROM `discipline_records` ORDER BY `date` DESC, `created_at` DESC', static function (array $r): array {
                $rawAtt = json_decode((string)($r['follow_up_attachments'] ?? '[]'), true);
                $attachments = [];
                if (is_array($rawAtt)) {
                    foreach ($rawAtt as $att) {
                        if (!is_array($att)) continue;
                        $name = trim((string)($att['name'] ?? ''));
                        $driveUrl = trim((string)($att['driveUrl'] ?? ''));
                        $driveFileId = trim((string)($att['driveFileId'] ?? ''));
                        if ($name === '' || ($driveUrl === '' && $driveFileId === '')) continue;
                        $attachments[] = [
                            'id' => (string)($att['id'] ?? $driveFileId),
                            'name' => $name,
                            'mimeType' => (string)($att['mimeType'] ?? 'application/octet-stream'),
                            'size' => max(0, (int)($att['size'] ?? 0)),
                            'driveFileId' => $driveFileId,
                            'driveUrl' => $driveUrl !== '' ? $driveUrl : ('https://drive.google.com/file/d/' . $driveFileId . '/view'),
                            'folderId' => (string)($att['folderId'] ?? self::DEFAULT_EVIDENCE_FOLDER_ID),
                            'uploadedAt' => (string)($att['uploadedAt'] ?? ''),
                        ];
                    }
                }
                return [
                    'id' => $r['id'],
                    'date' => $r['date'],
                    'classId' => $r['class_id'],
                    'studentId' => $r['student_id'],
                    'ruleId' => $r['rule_id'],
                    'violationName' => $r['violation_name'],
                    'category' => $r['category'],
                    'points' => (int)$r['points'],
                    'description' => $r['description'],
                    'reportedBy' => $r['reported_by'],
                    'followUpStatus' => $r['follow_up_status'],
                    'followUpAction' => $r['follow_up_action'],
                    'followUpDate' => $r['follow_up_date'],
                    'followUpBy' => $r['follow_up_by'],
                    'followUpAttachments' => $attachments,
                    'createdAt' => $r['created_at'],
                ];
            });
        }

        if (isset($need['stsScores'])) {
            $state['stsScores'] = self::mapRows($pdo, 'SELECT * FROM `sts_scores`', static function (array $r): array {
                $classId = (string)($r['class_id'] ?? '');
                $ay = (string)($r['academic_year'] ?? '');
                $sem = (string)($r['semester'] ?? '');
                $subj = (string)($r['subject'] ?? '');
                $stuId = (string)($r['student_id'] ?? '');
                $canonicalId = ($classId !== '' && $ay !== '' && $sem !== '' && $subj !== '' && $stuId !== '')
                    ? "{$classId}__{$ay}__{$sem}__{$subj}__{$stuId}"
                    : (string)($r['id'] ?? '');
                return [
                    'id' => $canonicalId,
                    'studentId' => $stuId,
                    'classId' => $classId,
                    'academicYear' => $ay,
                    'semester' => $sem,
                    'subject' => $subj,
                    'tp1' => $r['tp1'] !== null ? (int)$r['tp1'] : null,
                    'tp2' => $r['tp2'] !== null ? (int)$r['tp2'] : null,
                    'tp3' => $r['tp3'] !== null ? (int)$r['tp3'] : null,
                    'kkm' => (int)$r['kkm'] > 0 ? (int)$r['kkm'] : 75,
                    'score' => $r['score'] !== null ? (int)$r['score'] : null,
                    'competencyNote' => $r['competency_note'],
                    'updatedAt' => $r['updated_at'],
                ];
            });
        }

        if (isset($need['stsAttendance'])) {
            $state['stsAttendance'] = self::mapRows($pdo, 'SELECT * FROM `sts_attendance`', static function (array $r): array {
                $classId = (string)($r['class_id'] ?? '');
                $ay = (string)($r['academic_year'] ?? '');
                $sem = (string)($r['semester'] ?? '');
                $stuId = (string)($r['student_id'] ?? '');
                $canonicalId = ($classId !== '' && $ay !== '' && $sem !== '' && $stuId !== '')
                    ? "{$classId}__{$ay}__{$sem}__{$stuId}"
                    : (string)($r['id'] ?? '');
                return [
                    'id' => $canonicalId,
                    'studentId' => $stuId,
                    'classId' => $classId,
                    'academicYear' => $ay,
                    'semester' => $sem,
                    'sakit' => (int)$r['sakit'],
                    'izin' => (int)$r['izin'],
                    'alpha' => (int)$r['alpha'],
                    'homeroomNote' => $r['homeroom_note'],
                    'updatedAt' => $r['updated_at'],
                ];
            });
        }

        if (isset($need['semesterScores'])) {
            try {
                $state['semesterScores'] = self::mapRows($pdo, 'SELECT * FROM `semester_scores`', static function (array $r): array {
                    $decoded = json_decode((string)($r['scores_json'] ?? '{}'), true);
                    $scores = is_array($decoded) ? $decoded : [];
                    return [
                        'id' => (string)$r['id'],
                        'studentId' => (string)$r['student_id'],
                        'classId' => (string)$r['class_id'],
                        'academicYear' => (string)$r['academic_year'],
                        'semester' => ((string)$r['semester']) === 'Semester 2 (Genap)' ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)',
                        'scores' => $scores,
                        'updatedAt' => (string)($r['updated_at'] ?? ''),
                    ];
                });
            } catch (Throwable $e) {
                $state['semesterScores'] = [];
            }
        }

        if (isset($need['tkaScores'])) {
            try {
                $state['tkaScores'] = self::mapRows($pdo, 'SELECT * FROM `tka_scores`', static function (array $r): array {
                    $decoded = json_decode((string)($r['subjects_json'] ?? '{}'), true);
                    $subjects = is_array($decoded) ? $decoded : [];
                    $decodedCustom = json_decode((string)($r['custom_scores_json'] ?? '{}'), true);
                    $customScores = is_array($decodedCustom) ? $decodedCustom : [];
                    $tkaMat = $r['tka_mat'] !== null ? (float)$r['tka_mat'] : null;
                    $tkaBin = $r['tka_bin'] !== null ? (float)$r['tka_bin'] : null;
                    if ($tkaMat !== null && !array_key_exists('tka-mat', $customScores)) {
                        $customScores['tka-mat'] = $tkaMat;
                    }
                    if ($tkaBin !== null && !array_key_exists('tka-bin', $customScores)) {
                        $customScores['tka-bin'] = $tkaBin;
                    }
                    return [
                        'id' => (string)$r['id'],
                        'studentId' => (string)$r['student_id'],
                        'classId' => (string)$r['class_id'],
                        'subjects' => $subjects,
                        'tkaMat' => $tkaMat,
                        'tkaBin' => $tkaBin,
                        'customScores' => $customScores,
                        'updatedAt' => (string)($r['updated_at'] ?? ''),
                    ];
                });
            } catch (Throwable $e) {
                $state['tkaScores'] = [];
            }
        }

        if (isset($need['subjectItems']) || isset($need['subjects'])) {
            if (isset($need['subjectItems'])) {
                $subjectItems = self::mapRows($pdo, "SELECT * FROM `subject_items` ORDER BY CASE WHEN `code` REGEXP '-[0-9]+$' THEN CAST(SUBSTRING_INDEX(`code`, '-', -1) AS UNSIGNED) ELSE 9999 END ASC, `id` ASC", static fn (array $r): array => [
                    'id' => $r['id'],
                    'code' => $r['code'],
                    'name' => $r['name'],
                    'group' => $r['subject_group'],
                    'kkm' => (int)$r['kkm'],
                    'hoursPerWeek' => (int)$r['hours_per_week'],
                    'teacherName' => $r['teacher_name'],
                    'status' => $r['status'],
                ]);
                $state['subjectItems'] = $subjectItems;
                $activeSubjects = array_values(array_map(
                    static fn (array $s): string => $s['name'],
                    array_filter($subjectItems, static fn (array $s): bool => $s['status'] === 'Aktif')
                ));
                $state['subjects'] = count($activeSubjects) > 0
                    ? $activeSubjects
                    : array_map(static fn (array $s): string => $s['name'], $subjectItems);
            } else {
                $activeRows = self::mapRows($pdo, "SELECT `name`, `status` FROM `subject_items` ORDER BY CASE WHEN `code` REGEXP '-[0-9]+$' THEN CAST(SUBSTRING_INDEX(`code`, '-', -1) AS UNSIGNED) ELSE 9999 END ASC, `id` ASC", static fn (array $r): array => $r);
                $active = array_values(array_map(
                    static fn (array $s): string => $s['name'],
                    array_filter($activeRows, static fn (array $s): bool => $s['status'] === 'Aktif')
                ));
                $state['subjects'] = count($active) > 0
                    ? $active
                    : array_map(static fn (array $s): string => $s['name'], $activeRows);
            }
        }

        $stmtSettings = $pdo->query('SELECT `setting_key`, `setting_value` FROM `app_settings`');
        $settingsMap = [];
        if ($stmtSettings) {
            while ($sr = $stmtSettings->fetch(PDO::FETCH_ASSOC)) {
                $settingsMap[$sr['setting_key']] = json_decode((string)$sr['setting_value'], true);
            }
            $stmtSettings->closeCursor();
        }
        if (isset($need['stsSettings']) || isset($need['loginSettings']) || isset($need['autoBackupSettings'])) {
            $state['stsSettings'] = self::normalizeStsSettings(
                is_array($settingsMap['sts_settings'] ?? null) ? $settingsMap['sts_settings'] : null
            );
            $state['loginSettings'] = self::normalizeLoginSettings(
                is_array($settingsMap['login_settings'] ?? null) ? $settingsMap['login_settings'] : null,
                (string)($state['stsSettings']['schoolName'] ?? 'SMP NEGERI 4 TULUNGAGUNG')
            );
            $state['autoBackupSettings'] = self::normalizeAutoBackupSettings(
                is_array($settingsMap['auto_backup_settings'] ?? null) ? $settingsMap['auto_backup_settings'] : null
            );
        }
        if (isset($need['tkaCustomSubjects'])) {
            $state['tkaCustomSubjects'] = self::normalizeTkaCustomSubjects(
                is_array($settingsMap['tka_custom_subjects'] ?? null) ? $settingsMap['tka_custom_subjects'] : null
            );
        }
        $normAy = self::normalizeAcademicYears(
            is_array($settingsMap['academic_years'] ?? null) ? $settingsMap['academic_years'] : null,
            is_string($settingsMap['active_academic_year_id'] ?? null) ? $settingsMap['active_academic_year_id'] : '',
            is_string($settingsMap['active_academic_year'] ?? null) ? $settingsMap['active_academic_year'] : '2026/2027',
            is_string($settingsMap['active_semester'] ?? null) ? $settingsMap['active_semester'] : 'Ganjil'
        );
        $state['academicYears'] = $normAy['academicYears'];
        $state['activeAcademicYearId'] = $normAy['activeAcademicYearId'];
        $state['activeAcademicYear'] = $normAy['activeAcademicYear'];
        $state['activeSemester'] = $normAy['activeSemester'];

        if (isset($need['schedules'])) {
            $state['schedules'] = self::mapRows($pdo, 'SELECT * FROM `schedules` ORDER BY `day` ASC, `time_slot` ASC, `id` ASC', static fn (array $r): array => [
                'id' => $r['id'],
                'classId' => $r['class_id'],
                'day' => $r['day'],
                'timeSlot' => $r['time_slot'],
                'subject' => $r['subject'],
                'teacherName' => (string)($r['teacher_name'] ?? 'Guru Pengampu'),
                'room' => (string)($r['room'] ?? 'Ruang Kelas'),
                'note' => (string)($r['note'] ?? ''),
            ]);
        }

        if (isset($need['journals'])) {
            $state['journals'] = self::mapRows($pdo, 'SELECT * FROM `journals` ORDER BY `date` DESC, `created_at` DESC, `id` DESC', static fn (array $r): array => [
                'id' => $r['id'],
                'date' => $r['date'],
                'classId' => $r['class_id'],
                'subject' => $r['subject'],
                'teacherName' => (string)($r['teacher_name'] ?? 'Guru Pengampu'),
                'hourNumber' => (string)($r['hour_number'] ?? 'Jam Ke 1-2'),
                'topic' => $r['topic'],
                'attendanceSummary' => (string)($r['attendance_summary'] ?? ''),
                'notes' => (string)($r['notes'] ?? ''),
                'createdAt' => (string)($r['created_at'] ?? ''),
            ]);
        }

        if (isset($need['teachingModules'])) {
            $state['teachingModules'] = self::mapRows($pdo, 'SELECT * FROM `teaching_modules` ORDER BY `created_at` DESC, `id` DESC', static function (array $r): array {
                $dims = json_decode((string)($r['pancasila_dimensions'] ?? '[]'), true);
                return [
                    'id' => $r['id'],
                    'title' => $r['title'],
                    'subject' => $r['subject'],
                    'gradeLevel' => $r['grade_level'],
                    'semester' => $r['semester'] === 'Ganjil' ? 'Ganjil' : 'Genap',
                    'allocatedHours' => (string)($r['allocated_hours'] ?? '2 x 45 Menit'),
                    'topic' => $r['topic'],
                    'learningObjectives' => (string)($r['learning_objectives'] ?? ''),
                    'pancasilaDimensions' => is_array($dims) ? array_values(array_map('strval', $dims)) : [],
                    'learningModel' => (string)($r['learning_model'] ?? 'Problem Based Learning (PBL)'),
                    'activities' => (string)($r['activities'] ?? ''),
                    'assessment' => (string)($r['assessment'] ?? ''),
                    'fileUrl' => !empty($r['file_url']) ? (string)$r['file_url'] : '',
                    'authorName' => (string)($r['author_name'] ?? 'Guru Pengampu'),
                    'createdAt' => (string)($r['created_at'] ?? ''),
                ];
            });
        }

        return $state;
    }

    public static function getFullState(): array
    {
        return self::getStateForSections([
            'users',
            'homeroomTeachers',
            'classes',
            'students',
            'absences',
            'fullAttendance',
            'truancies',
            'grades',
            'katrolConfigs',
            'materials',
            'curhat',
            'violationRules',
            'disciplineRecords',
            'stsScores',
            'stsAttendance',
            'semesterScores',
            'tkaScores',
            'tkaCustomSubjects',
            'stsSettings',
            'loginSettings',
            'autoBackupSettings',
            'subjectItems',
            'subjects',
            'schedules',
            'journals',
            'teachingModules',
            'academicYears',
        ]);
    }

    public static function findUserById(string $id): ?array
    {
        if (trim($id) === '') {
            return null;
        }
        if (Database::isJsonMode()) {
            $master = Database::readJsonShard('master');
            foreach (($master['users'] ?? []) as $u) {
                if (($u['id'] ?? '') === $id) {
                    return $u;
                }
            }
            return null;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM `users` WHERE `id` = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        return $row ? self::formatUserRow($row) : null;
    }

    public static function defaultKopLines(): array
    {
        return [
            'line1' => ['text' => 'PEMERINTAH DAERAH KABUPATEN TULUNGAGUNG', 'fontWeight' => 'bold', 'fontStyle' => 'normal', 'fontSize' => 13, 'spacingAfter' => 0.5],
            'line2' => ['text' => 'DINAS PENDIDIKAN', 'fontWeight' => 'bold', 'fontStyle' => 'normal', 'fontSize' => 14, 'spacingAfter' => 0.5],
            'line3' => ['text' => 'SMP NEGERI 4 TULUNGAGUNG', 'fontWeight' => 'bold', 'fontStyle' => 'normal', 'fontSize' => 18, 'spacingAfter' => 0.5],
            'line4' => ['text' => 'NPSN: 205155498', 'secondaryText' => 'NSS: 201051601080', 'fontWeight' => 'normal', 'fontStyle' => 'normal', 'fontSize' => 11, 'spacingAfter' => 0.5],
            'line5' => ['text' => 'JL. KH ABDUL FATAH IV/1 TLP. (0355)322519', 'fontWeight' => 'normal', 'fontStyle' => 'normal', 'fontSize' => 11, 'spacingAfter' => 0.5],
            'line6' => ['text' => 'T U L U N G A G U N G', 'fontWeight' => 'bold', 'fontStyle' => 'normal', 'fontSize' => 12, 'spacingAfter' => 1.8],
            'line7' => ['text' => 'LAPORAN PENILAIAN TENGAH SEMESTER GANJIL', 'fontWeight' => 'bold', 'fontStyle' => 'normal', 'fontSize' => 13, 'spacingAfter' => 0.6],
            'line8' => ['text' => 'TAHUN PELAJARAN 2026 / 2027', 'fontWeight' => 'bold', 'fontStyle' => 'normal', 'fontSize' => 12, 'spacingAfter' => 2.6],
        ];
    }

    public static function normalizeKopLines(?array $partial): array
    {
        $defaults = self::defaultKopLines();
        if (!$partial) {
            return $defaults;
        }
        $out = [];
        foreach ($defaults as $key => $fallback) {
            $inc = is_array($partial[$key] ?? null) ? $partial[$key] : [];
            $rawSize = is_numeric($inc['fontSize'] ?? null) ? (int)round((float)$inc['fontSize']) : $fallback['fontSize'];
            $fontSize = $rawSize > 0 ? max(8, min(36, $rawSize)) : $fallback['fontSize'];
            $fw = ($inc['fontWeight'] ?? null) === 'normal' ? 'normal' : (($inc['fontWeight'] ?? null) === 'bold' ? 'bold' : $fallback['fontWeight']);
            $fs = ($inc['fontStyle'] ?? null) === 'italic' ? 'italic' : (($inc['fontStyle'] ?? null) === 'normal' ? 'normal' : $fallback['fontStyle']);
            $text = array_key_exists('text', $inc) ? mb_substr((string)$inc['text'], 0, 200) : $fallback['text'];
            $fallbackSpacing = (float)($fallback['spacingAfter'] ?? 0.5);
            $rawSpacingVal = $inc['spacingAfter'] ?? null;
            $hasSpacingInput = $rawSpacingVal !== null && trim((string)$rawSpacingVal) !== '' && is_numeric($rawSpacingVal);
            $spacingAfter = $hasSpacingInput
                ? round(max(0.0, min(25.0, (float)$rawSpacingVal)), 1)
                : $fallbackSpacing;
            $line = [
                'text' => $text,
                'fontWeight' => $fw,
                'fontStyle' => $fs,
                'fontSize' => $fontSize,
                'spacingAfter' => $spacingAfter,
            ];
            if ($key === 'line4') {
                $line['secondaryText'] = array_key_exists('secondaryText', $inc)
                    ? mb_substr((string)$inc['secondaryText'], 0, 200)
                    : ($fallback['secondaryText'] ?? '');
            }
            $out[$key] = $line;
        }
        return $out;
    }

    public static function defaultPrintPageSettings(): array
    {
        return [
            'marginTop' => 9.0,
            'marginBottom' => 9.0,
            'marginLeft' => 14.0,
            'marginRight' => 14.0,
            'kopToTitleGap' => 3.5,
            'identityFontSize' => 9.0,
            'tableFontSize' => 9.0,
            'identityLeftWidth' => 52.0,
            'identityRowGap' => 1.2,
            'identityToTableGap' => 4.0,
            'tableToAbsenceGap' => 4.0,
            'signatureTopGap' => 4.5,
            'signatureSpace' => 10.0,
            'principalTopGap' => 4.8,
        ];
    }

    private static function clampPrintMetric($value, float $fallback, float $min, float $max): float
    {
        if ($value === null || trim((string)$value) === '' || !is_numeric($value)) {
            return $fallback;
        }
        $num = (float)$value;
        if (!is_finite($num)) {
            return $fallback;
        }
        return round(max($min, min($max, $num)), 1);
    }

    public static function normalizePrintPageSettings(?array $raw): array
    {
        $d = self::defaultPrintPageSettings();
        if (!$raw) {
            return $d;
        }
        return [
            'marginTop' => self::clampPrintMetric($raw['marginTop'] ?? null, $d['marginTop'], 2.0, 40.0),
            'marginBottom' => self::clampPrintMetric($raw['marginBottom'] ?? null, $d['marginBottom'], 2.0, 40.0),
            'marginLeft' => self::clampPrintMetric($raw['marginLeft'] ?? null, $d['marginLeft'], 2.0, 40.0),
            'marginRight' => self::clampPrintMetric($raw['marginRight'] ?? null, $d['marginRight'], 2.0, 40.0),
            'kopToTitleGap' => self::clampPrintMetric($raw['kopToTitleGap'] ?? null, $d['kopToTitleGap'], 0.0, 30.0),
            'identityFontSize' => self::clampPrintMetric($raw['identityFontSize'] ?? null, $d['identityFontSize'], 6.0, 16.0),
            'tableFontSize' => self::clampPrintMetric($raw['tableFontSize'] ?? null, $d['tableFontSize'], 6.0, 16.0),
            'identityLeftWidth' => self::clampPrintMetric($raw['identityLeftWidth'] ?? null, $d['identityLeftWidth'], 35.0, 70.0),
            'identityRowGap' => self::clampPrintMetric($raw['identityRowGap'] ?? null, $d['identityRowGap'], 0.0, 10.0),
            'identityToTableGap' => self::clampPrintMetric($raw['identityToTableGap'] ?? null, $d['identityToTableGap'], 0.0, 25.0),
            'tableToAbsenceGap' => self::clampPrintMetric($raw['tableToAbsenceGap'] ?? null, $d['tableToAbsenceGap'], 0.0, 25.0),
            'signatureTopGap' => self::clampPrintMetric($raw['signatureTopGap'] ?? null, $d['signatureTopGap'], 0.0, 30.0),
            'signatureSpace' => self::clampPrintMetric($raw['signatureSpace'] ?? null, $d['signatureSpace'], 3.0, 35.0),
            'principalTopGap' => self::clampPrintMetric($raw['principalTopGap'] ?? null, $d['principalTopGap'], 0.0, 30.0),
        ];
    }

    public static function defaultStsKeySubjectNames(): array
    {
        return [
            'Pendidikan Agama dan Budi Pekerti',
            'Pendidikan Pancasila',
            'Bahasa Indonesia',
            'Matematika',
            'Ilmu Pengetahuan Alam',
            'Ilmu Pengetahuan Sosial',
            'Bahasa Inggris',
            'Pendidikan Jasmani, Olah Raga dan Kesehatan',
            'Informatika',
            'Seni Budaya / Prakarya',
            'Bahasa Jawa',
        ];
    }

    public static function stsKeySubjectAliases(): array
    {
        return [
            'pendidikan agama dan budi pekerti' => ['pendidikan agama dan budi pekerti', 'pendidikan agama', 'pai', 'paibp', 'agama'],
            'pendidikan pancasila' => ['pendidikan pancasila', 'ppkn', 'pkn', 'pancasila'],
            'bahasa indonesia' => ['bahasa indonesia', 'b. indonesia', 'b indonesia', 'bindo'],
            'matematika' => ['matematika', 'mtk'],
            'ilmu pengetahuan alam' => ['ilmu pengetahuan alam', 'ipa terpadu', 'ipa'],
            'ilmu pengetahuan sosial' => ['ilmu pengetahuan sosial', 'ips terpadu', 'ips'],
            'bahasa inggris' => ['bahasa inggris', 'b. inggris', 'b inggris', 'bing'],
            'pendidikan jasmani, olah raga dan kesehatan' => ['pendidikan jasmani, olah raga dan kesehatan', 'pendidikan jasmani, olahraga dan kesehatan', 'pjok', 'penjaskes', 'penjasorkes', 'olahraga'],
            'informatika' => ['informatika', 'tik'],
            'seni budaya / prakarya' => ['seni budaya / prakarya', 'seni budaya dan prakarya', 'seni budaya', 'prakarya', 'sbk', 'sbp'],
            'bahasa jawa' => ['bahasa jawa', 'b. jawa', 'b jawa', 'basa jawa', 'muatan lokal bahasa jawa'],
        ];
    }

    public static function defaultStsKeySubjects(): array
    {
        $out = [];
        foreach (self::defaultStsKeySubjectNames() as $idx => $label) {
            $out[] = [
                'order' => $idx + 1,
                'label' => $label,
                'sourceSubject' => '',
                'enabled' => true,
            ];
        }
        return $out;
    }

    public static function normalizeStsKeySubjects(?array $raw): array
    {
        $defaults = self::defaultStsKeySubjects();
        if (!is_array($raw) || count($raw) === 0) {
            return $defaults;
        }
        $cleaned = [];
        $order = 1;
        foreach ($raw as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $fallbackLabel = $defaults[$idx]['label'] ?? '';
            $label = mb_substr(trim((string)($item['label'] ?? $fallbackLabel)), 0, 120);
            if ($label === '') {
                continue;
            }
            $cleaned[] = [
                'order' => $order++,
                'label' => $label,
                'sourceSubject' => mb_substr(trim((string)($item['sourceSubject'] ?? '')), 0, 120),
                'enabled' => array_key_exists('enabled', $item) ? (bool)$item['enabled'] : true,
            ];
        }
        return count($cleaned) > 0 ? $cleaned : $defaults;
    }

    public static function getCandidateSubjectsForKey(array $item, array $availableSubjects): array
    {
        $candidates = [];
        $pushUnique = static function ($val) use (&$candidates): void {
            $t = trim((string)$val);
            if ($t !== '' && !in_array($t, $candidates, true)) {
                $candidates[] = $t;
            }
        };

        if (!empty($item['sourceSubject'])) {
            $pushUnique($item['sourceSubject']);
        }
        $pushUnique($item['label'] ?? '');

        $lowerLabel = strtolower(trim((string)($item['label'] ?? '')));
        $aliasMap = self::stsKeySubjectAliases();
        $aliases = $aliasMap[$lowerLabel] ?? [$lowerLabel];

        foreach ($availableSubjects as $subj) {
            $sl = strtolower(trim((string)$subj));
            if ($sl === $lowerLabel || in_array($sl, $aliases, true)) {
                $pushUnique($subj);
            }
        }
        foreach ($aliases as $alias) {
            foreach ($availableSubjects as $subj) {
                if (strtolower(trim((string)$subj)) === $alias) {
                    $pushUnique($subj);
                }
            }
        }
        return $candidates;
    }

    public static function resolveAutoSourceSubjectLabel(array $item, array $availableSubjects): string
    {
        $label = trim((string)($item['label'] ?? ''));
        $lowerLabel = strtolower($label);
        foreach ($availableSubjects as $subj) {
            if (strtolower(trim((string)$subj)) === $lowerLabel) {
                return (string)$subj;
            }
        }
        $aliasMap = self::stsKeySubjectAliases();
        $aliases = $aliasMap[$lowerLabel] ?? [];
        foreach ($aliases as $alias) {
            foreach ($availableSubjects as $subj) {
                if (strtolower(trim((string)$subj)) === $alias) {
                    return (string)$subj;
                }
            }
        }
        return $label;
    }

    public static function defaultSemesterSubjectOrder(): array
    {
        return ['PAIBP', 'PPKN', 'BIN', 'BIG', 'MULOK', 'MTK', 'IPA', 'IPS', 'PJOK', 'PSB', 'INF'];
    }

    public static function allSemesterSubjectCodes(): array
    {
        return array_merge(self::defaultSemesterSubjectOrder(), ['PAK']);
    }

    public static function normalizeSemesterSubjectOrder(?array $raw): array
    {
        $all = self::allSemesterSubjectCodes();
        $result = [];
        if (is_array($raw)) {
            foreach ($raw as $entry) {
                $code = strtoupper(trim((string)$entry));
                if ($code !== '' && in_array($code, $all, true) && !in_array($code, $result, true)) {
                    $result[] = $code;
                }
            }
        }
        foreach ($all as $code) {
            if (!in_array($code, $result, true)) {
                $result[] = $code;
            }
        }
        return $result;
    }

    public static function normalizeSemesterPakClassIds(?array $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $result = [];
        foreach ($raw as $entry) {
            $id = trim((string)$entry);
            if ($id !== '' && !in_array($id, $result, true)) {
                $result[] = $id;
            }
        }
        return $result;
    }

    public static function normalizeStsSettings(?array $raw): array
    {
        $kopLines = self::normalizeKopLines(is_array($raw['kopLines'] ?? null) ? $raw['kopLines'] : null);
        $schoolName = trim((string)($raw['schoolName'] ?? ''));
        if ($schoolName === '') {
            $schoolName = trim((string)($kopLines['line3']['text'] ?? '')) ?: 'SMP NEGERI 4 TULUNGAGUNG';
        }
        $schoolAddress = array_key_exists('schoolAddress', $raw ?? [])
            ? trim((string)$raw['schoolAddress'])
            : trim((string)($kopLines['line5']['text'] ?? 'JL. KH ABDUL FATAH IV/1 TLP. (0355)322519'));
        $city = trim((string)($raw['city'] ?? '')) ?: 'Tulungagung';
        $reportDate = trim((string)($raw['reportDate'] ?? '')) ?: todayIso();
        $principalName = array_key_exists('principalName', $raw ?? [])
            ? trim((string)$raw['principalName'])
            : 'Drs. Hendra Wijaya, M.Pd.';
        $principalNip = array_key_exists('principalNip', $raw ?? [])
            ? trim((string)$raw['principalNip'])
            : '197108141998021003';

        return [
            'schoolName' => $schoolName,
            'schoolAddress' => $schoolAddress,
            'city' => $city,
            'reportDate' => $reportDate,
            'principalName' => $principalName,
            'principalNip' => $principalNip,
            'logoLeft' => is_string($raw['logoLeft'] ?? null) ? normalizeMediaUrl($raw['logoLeft']) : '',
            'logoRight' => is_string($raw['logoRight'] ?? null) ? normalizeMediaUrl($raw['logoRight']) : '',
            'showKkm' => array_key_exists('showKkm', $raw ?? []) ? (bool)$raw['showKkm'] : true,
            'showDescription' => array_key_exists('showDescription', $raw ?? []) ? (bool)$raw['showDescription'] : true,
            'kopLines' => $kopLines,
            'keySubjects' => self::normalizeStsKeySubjects(is_array($raw['keySubjects'] ?? null) ? $raw['keySubjects'] : null),
            'semesterSubjectOrder' => self::normalizeSemesterSubjectOrder(is_array($raw['semesterSubjectOrder'] ?? null) ? $raw['semesterSubjectOrder'] : null),
            'semesterPakClassIds' => self::normalizeSemesterPakClassIds(is_array($raw['semesterPakClassIds'] ?? null) ? $raw['semesterPakClassIds'] : null),
            'printPage' => self::normalizePrintPageSettings(is_array($raw['printPage'] ?? null) ? $raw['printPage'] : null),
        ];
    }

    public static function normalizeLoginSettings(?array $settings, string $fallbackSchoolName = 'SMP NEGERI 4 TULUNGAGUNG'): array
    {
        $defaults = self::defaultLoginSettings($fallbackSchoolName);
        $rawOpacity = is_numeric($settings['backgroundOpacity'] ?? null)
            ? (int)round((float)$settings['backgroundOpacity'])
            : $defaults['backgroundOpacity'];
        $clampedOpacity = max(1, min(100, $rawOpacity));
        $rawAppOpacity = is_numeric($settings['appBackgroundOpacity'] ?? null)
            ? (int)round((float)$settings['appBackgroundOpacity'])
            : $defaults['appBackgroundOpacity'];
        $clampedAppOpacity = max(1, min(100, $rawAppOpacity));
        $schoolName = trim((string)($settings['schoolName'] ?? '')) ?: $defaults['schoolName'];
        $schoolTagline = trim((string)($settings['schoolTagline'] ?? '')) ?: $defaults['schoolTagline'];
        $logoUrl = array_key_exists('logoUrl', $settings ?? [])
            ? normalizeMediaUrl((string)$settings['logoUrl'])
            : $defaults['logoUrl'];
        $bgUrl = array_key_exists('backgroundUrl', $settings ?? [])
            ? normalizeMediaUrl((string)$settings['backgroundUrl'])
            : $defaults['backgroundUrl'];
        $appBgUrl = array_key_exists('appBackgroundUrl', $settings ?? [])
            ? normalizeMediaUrl((string)$settings['appBackgroundUrl'])
            : $defaults['appBackgroundUrl'];

        $websiteLogoUrl = array_key_exists('websiteLogoUrl', $settings ?? [])
            ? normalizeMediaUrl((string)$settings['websiteLogoUrl'])
            : (string)($defaults['websiteLogoUrl'] ?? '');

        $appName = trim((string)($settings['appName'] ?? '')) ?: ($defaults['appName'] ?? 'RuangKelas');

        return [
            'schoolName' => $schoolName,
            'schoolTagline' => $schoolTagline,
            'appName' => $appName,
            'logoUrl' => $logoUrl,
            'websiteLogoUrl' => $websiteLogoUrl,
            'backgroundUrl' => $bgUrl,
            'backgroundOpacity' => $clampedOpacity,
            'appBackgroundUrl' => $appBgUrl,
            'appBackgroundOpacity' => $clampedAppOpacity,
        ];
    }

    public static function defaultStsSettings(): array
    {
        $kopLines = self::defaultKopLines();
        return [
            'schoolName' => 'SMP NEGERI 4 TULUNGAGUNG',
            'schoolAddress' => 'JL. KH ABDUL FATAH IV/1 TLP. (0355)322519',
            'city' => 'Tulungagung',
            'reportDate' => todayIso(),
            'principalName' => 'Drs. Hendra Wijaya, M.Pd.',
            'principalNip' => '197108141998021003',
            'logoLeft' => '',
            'logoRight' => '',
            'showKkm' => true,
            'showDescription' => true,
            'kopLines' => $kopLines,
            'keySubjects' => self::defaultStsKeySubjects(),
            'semesterSubjectOrder' => self::allSemesterSubjectCodes(),
            'semesterPakClassIds' => [],
            'printPage' => self::defaultPrintPageSettings(),
        ];
    }

    public static function defaultLoginSettings(string $schoolName = 'SMP NEGERI 4 TULUNGAGUNG'): array
    {
        return [
            'schoolName' => $schoolName,
            'schoolTagline' => 'RuangKelas — Sistem Kelas Sekolah Digital & Manajemen Akademik',
            'appName' => 'RuangKelas',
            'logoUrl' => 'assets/images/school_logo_1796660079827.jpg',
            'websiteLogoUrl' => '',
            'backgroundUrl' => 'assets/images/login_school_bg_1796660080821.jpg',
            'backgroundOpacity' => 40,
            'appBackgroundUrl' => 'assets/images/login_school_bg_1796660080821.jpg',
            'appBackgroundOpacity' => 100,
        ];
    }

    public static function defaultAutoBackupSettings(): array
    {
        return [
            'enabled' => false,
            'scheduleDay' => 'everyday',
            'timerHours' => 0,
            'timerMinutes' => 30,
            'timerSeconds' => 0,
            'autoDownloadFile' => false,
            'driveUrl' => '',
            'driveFolderId' => self::DEFAULT_DRIVE_FOLDER_ID,
            'connectionStatus' => 'disconnected',
            'lastStatusMessage' => 'Belum terhubung ke URL Drive.',
            'lastCheckedAt' => null,
            'lastBackupAt' => null,
            'lastBackupFileName' => '',
            'evidenceDriveUrl' => '',
            'evidenceDriveFolderId' => self::DEFAULT_EVIDENCE_FOLDER_ID,
            'evidenceConnectionStatus' => 'disconnected',
            'evidenceLastStatusMessage' => 'Belum diuji koneksi ke folder Drive bukti kedisiplinan.',
            'evidenceLastCheckedAt' => null,
        ];
    }

    public static function normalizeAutoBackupSettings(?array $raw): array
    {
        $def = self::defaultAutoBackupSettings();
        if (!is_array($raw)) {
            return $def;
        }
        $validDays = ['everyday', 'senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu', 'minggu'];
        $scheduleDay = in_array((string)($raw['scheduleDay'] ?? ''), $validDays, true)
            ? (string)$raw['scheduleDay']
            : 'everyday';

        $hasTimer = array_key_exists('timerHours', $raw) || array_key_exists('timerMinutes', $raw) || array_key_exists('timerSeconds', $raw);
        if ($hasTimer) {
            $timerHours = max(0, min(99, (int)($raw['timerHours'] ?? 0)));
            $timerMinutes = max(0, min(59, (int)($raw['timerMinutes'] ?? 0)));
            $timerSeconds = max(0, min(59, (int)($raw['timerSeconds'] ?? 0)));
        } elseif (isset($raw['intervalMinutes']) && is_numeric($raw['intervalMinutes']) && (int)$raw['intervalMinutes'] > 0) {
            $legacy = (int)$raw['intervalMinutes'];
            $timerHours = min(99, intdiv($legacy, 60));
            $timerMinutes = $legacy % 60;
            $timerSeconds = 0;
        } else {
            $timerHours = (int)$def['timerHours'];
            $timerMinutes = (int)$def['timerMinutes'];
            $timerSeconds = (int)$def['timerSeconds'];
        }
        if ($timerHours === 0 && $timerMinutes === 0 && $timerSeconds < 10) {
            $timerSeconds = 10;
        }

        $driveUrl = trim((string)($raw['driveUrl'] ?? ''));
        $driveFolderId = trim((string)($raw['driveFolderId'] ?? '')) ?: self::DEFAULT_DRIVE_FOLDER_ID;
        $evidenceDriveUrl = trim((string)($raw['evidenceDriveUrl'] ?? ''));
        $evidenceDriveFolderId = trim((string)($raw['evidenceDriveFolderId'] ?? '')) ?: self::DEFAULT_EVIDENCE_FOLDER_ID;
        $effectiveEvidenceUrl = $evidenceDriveUrl !== '' ? $evidenceDriveUrl : $driveUrl;

        $status = ($driveUrl !== '' && ($raw['connectionStatus'] ?? '') === 'connected')
            ? 'connected'
            : 'disconnected';
        $msg = trim((string)($raw['lastStatusMessage'] ?? ''));
        if ($msg === '') {
            $msg = $driveUrl !== '' ? 'Status koneksi belum diuji.' : $def['lastStatusMessage'];
        }
        $evStatus = ($effectiveEvidenceUrl !== '' && ($raw['evidenceConnectionStatus'] ?? '') === 'connected')
            ? 'connected'
            : 'disconnected';
        $evMsg = trim((string)($raw['evidenceLastStatusMessage'] ?? ''));
        if ($evMsg === '') {
            $evMsg = $effectiveEvidenceUrl !== '' ? 'Status koneksi Drive bukti belum diuji.' : $def['evidenceLastStatusMessage'];
        }

        return [
            'enabled' => !empty($raw['enabled']),
            'scheduleDay' => $scheduleDay,
            'timerHours' => $timerHours,
            'timerMinutes' => $timerMinutes,
            'timerSeconds' => $timerSeconds,
            'autoDownloadFile' => array_key_exists('autoDownloadFile', $raw) ? (bool)$raw['autoDownloadFile'] : true,
            'driveUrl' => $driveUrl,
            'driveFolderId' => $driveFolderId,
            'connectionStatus' => $status,
            'lastStatusMessage' => $msg,
            'lastCheckedAt' => !empty($raw['lastCheckedAt']) ? (string)$raw['lastCheckedAt'] : null,
            'lastBackupAt' => !empty($raw['lastBackupAt']) ? (string)$raw['lastBackupAt'] : null,
            'lastBackupFileName' => (string)($raw['lastBackupFileName'] ?? ''),
            'evidenceDriveUrl' => $evidenceDriveUrl,
            'evidenceDriveFolderId' => $evidenceDriveFolderId,
            'evidenceConnectionStatus' => $evStatus,
            'evidenceLastStatusMessage' => $evMsg,
            'evidenceLastCheckedAt' => !empty($raw['evidenceLastCheckedAt']) ? (string)$raw['evidenceLastCheckedAt'] : null,
        ];
    }

    public static function formatUserRow(array $r): array
    {
        $u = [
            'id' => $r['id'],
            'username' => $r['username'],
            'password' => $r['password'],
            'name' => $r['name'],
            'role' => $r['role'],
        ];
        if (!empty($r['student_id'])) $u['studentId'] = $r['student_id'];
        if (!empty($r['class_id'])) $u['classId'] = $r['class_id'];
        if (($r['role'] ?? '') === 'siswa') {
            $u['lockLoginSelection'] = !empty($r['lock_login_selection']);
        } elseif (($r['role'] ?? '') === 'sekretaris') {
            $u['lockLoginSelection'] = !empty($r['class_id']) && !empty($r['lock_login_selection']);
        }
        if (!empty($r['allowed_menus'])) {
            $decoded = json_decode((string)$r['allowed_menus'], true);
            if (is_array($decoded)) $u['allowedMenus'] = $decoded;
        }
        return $u;
    }

    public static function findUserByUsername(string $username): ?array
    {
        if (Database::isJsonMode()) {
            $needle = strtolower(trim($username));
            $master = Database::readJsonShard('master');
            foreach (($master['users'] ?? []) as $u) {
                if (strtolower(trim((string)($u['username'] ?? ''))) === $needle) {
                    return $u;
                }
            }
            return null;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM `users` WHERE LOWER(TRIM(`username`)) = LOWER(TRIM(?)) LIMIT 1');
        $stmt->execute([$username]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        return $row ? self::formatUserRow($row) : null;
    }

    public static function defaultTkaCustomSubjects(): array
    {
        return [
            ['id' => 'tka-mat', 'code' => 'MAT', 'name' => 'Matematika'],
            ['id' => 'tka-bin', 'code' => 'BIN', 'name' => 'Bahasa Indonesia'],
        ];
    }

    public static function normalizeTkaCustomSubjects(?array $raw): array
    {
        if (!is_array($raw) || count($raw) === 0) {
            return self::defaultTkaCustomSubjects();
        }
        $out = [];
        foreach ($raw as $item) {
            if (!is_array($item)) continue;
            $id = trim((string)($item['id'] ?? ''));
            $code = strtoupper(trim((string)($item['code'] ?? '')));
            $name = trim((string)($item['name'] ?? ''));
            if ($id === '' || $code === '' || $name === '') continue;
            $out[] = ['id' => $id, 'code' => $code, 'name' => $name];
        }
        return count($out) > 0 ? $out : self::defaultTkaCustomSubjects();
    }

    public static function defaultAcademicYears(): array
    {
        $now = date(DATE_ATOM);
        return [
            [
                'id' => 'tp-20262027-ganjil',
                'year' => '2026/2027',
                'semester' => 'Ganjil',
                'isActive' => true,
                'description' => 'Tahun Pelajaran 2026/2027 Semester Ganjil',
                'createdAt' => $now,
                'updatedAt' => $now,
            ],
        ];
    }

    public static function normalizeAcademicYears(
        ?array $raw,
        string $activeId = '',
        string $activeYear = '2026/2027',
        string $activeSem = 'Ganjil'
    ): array {
        $now = date(DATE_ATOM);
        $list = [];
        if (is_array($raw)) {
            foreach ($raw as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $id = trim((string)($item['id'] ?? ''));
                $yr = trim((string)($item['year'] ?? ''));
                if ($id === '' || $yr === '') {
                    continue;
                }
                $sem = (($item['semester'] ?? '') === 'Genap') ? 'Genap' : 'Ganjil';
                $entry = [
                    'id' => $id,
                    'year' => $yr,
                    'semester' => $sem,
                    'isActive' => !empty($item['isActive']),
                    'description' => trim((string)($item['description'] ?? '')),
                    'createdAt' => trim((string)($item['createdAt'] ?? '')) ?: $now,
                    'updatedAt' => trim((string)($item['updatedAt'] ?? '')) ?: $now,
                ];
                if (is_array($item['stats'] ?? null)) {
                    $st = $item['stats'];
                    $entry['stats'] = [
                        'classes' => (int)($st['classes'] ?? 0),
                        'students' => (int)($st['students'] ?? 0),
                        'homeroomTeachers' => (int)($st['homeroomTeachers'] ?? 0),
                        'absences' => (int)($st['absences'] ?? 0),
                        'grades' => (int)($st['grades'] ?? 0),
                        'disciplineRecords' => (int)($st['disciplineRecords'] ?? 0),
                        'journals' => (int)($st['journals'] ?? 0),
                        'materials' => (int)($st['materials'] ?? 0),
                    ];
                }
                $list[] = $entry;
            }
        }

        if (count($list) === 0) {
            $cleanYear = trim($activeYear) !== '' ? trim($activeYear) : '2026/2027';
            $cleanSem = ($activeSem === 'Genap') ? 'Genap' : 'Ganjil';
            $cleanId = trim($activeId) !== ''
                ? trim($activeId)
                : ('tp-' . (preg_replace('/[^0-9A-Za-z]+/', '', $cleanYear) ?: '20262027') . '-' . strtolower($cleanSem));
            $list = [[
                'id' => $cleanId,
                'year' => $cleanYear,
                'semester' => $cleanSem,
                'isActive' => true,
                'description' => "Tahun Pelajaran {$cleanYear} Semester {$cleanSem}",
                'createdAt' => $now,
                'updatedAt' => $now,
            ]];
        }

        $chosenIdx = null;
        if ($activeId !== '') {
            foreach ($list as $idx => $p) {
                if ($p['id'] === $activeId) {
                    $chosenIdx = $idx;
                    break;
                }
            }
        }
        if ($chosenIdx === null) {
            foreach ($list as $idx => $p) {
                if (!empty($p['isActive'])) {
                    $chosenIdx = $idx;
                    break;
                }
            }
        }
        if ($chosenIdx === null) {
            $chosenIdx = 0;
        }

        foreach ($list as $idx => $p) {
            $list[$idx]['isActive'] = ($idx === $chosenIdx);
        }

        return [
            'academicYears' => $list,
            'activeAcademicYearId' => $list[$chosenIdx]['id'],
            'activeAcademicYear' => $list[$chosenIdx]['year'],
            'activeSemester' => $list[$chosenIdx]['semester'],
        ];
    }

    public static function sanitizePeriodId(string $periodId): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9._-]/', '_', trim($periodId));
        return $clean !== null && $clean !== '' ? $clean : 'default';
    }

    public static function getAcademicYearsDir(): string
    {
        $dir = rtrim(Database::getJsonDataDir(), '/\\') . '/academic-years';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir;
    }

    public static function readPeriodSnapshot(string $periodId): ?array
    {
        $safeId = self::sanitizePeriodId($periodId);
        $path = self::getAcademicYearsDir() . '/' . $safeId . '.json';
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    public static function writePeriodSnapshot(string $periodId, array $snapshotState): void
    {
        $safeId = self::sanitizePeriodId($periodId);
        $dir = self::getAcademicYearsDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $path = $dir . '/' . $safeId . '.json';
        $payload = self::buildPeriodSnapshotFromState($snapshotState);
        $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $tmpPath = $path . '.tmp.' . getmypid();
        if (@file_put_contents($tmpPath, $encoded, LOCK_EX) !== false) {
            @rename($tmpPath, $path);
        } else {
            @file_put_contents($path, $encoded, LOCK_EX);
        }
    }

    public static function deletePeriodSnapshot(string $periodId): void
    {
        $safeId = self::sanitizePeriodId($periodId);
        $path = self::getAcademicYearsDir() . '/' . $safeId . '.json';
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public static function computeAcademicYearStats(array $state): array
    {
        return [
            'classes' => is_array($state['classes'] ?? null) ? count($state['classes']) : 0,
            'students' => is_array($state['students'] ?? null) ? count($state['students']) : 0,
            'homeroomTeachers' => is_array($state['homeroomTeachers'] ?? null) ? count($state['homeroomTeachers']) : 0,
            'absences' => is_array($state['absences'] ?? null) ? count($state['absences']) : 0,
            'grades' => is_array($state['grades'] ?? null) ? count($state['grades']) : 0,
            'disciplineRecords' => is_array($state['disciplineRecords'] ?? null) ? count($state['disciplineRecords']) : 0,
            'journals' => is_array($state['journals'] ?? null) ? count($state['journals']) : 0,
            'materials' => is_array($state['materials'] ?? null) ? count($state['materials']) : 0,
        ];
    }

    public static function syncStsSettingsWithPeriod(array $stsSettings, string $year, string $semester): array
    {
        $normalized = self::normalizeStsSettings($stsSettings);
        $kopLines = $normalized['kopLines'];
        $cleanYear = trim($year);
        if ($cleanYear !== '') {
            $kopLines['line8']['text'] = 'TAHUN PELAJARAN ' . preg_replace('/\s*\/\s*/', ' / ', $cleanYear);
        }
        $line7Text = (string)($kopLines['line7']['text'] ?? '');
        if ($line7Text === '' || stripos($line7Text, 'SEMESTER') !== false) {
            if (preg_match('/\b(GANJIL|GENAP)\b/i', $line7Text) === 1) {
                $kopLines['line7']['text'] = (string)preg_replace('/\b(GANJIL|GENAP)\b/i', strtoupper($semester), $line7Text);
            } else {
                $kopLines['line7']['text'] = 'LAPORAN PENILAIAN TENGAH SEMESTER ' . strtoupper($semester);
            }
        }
        $normalized['kopLines'] = $kopLines;
        return $normalized;
    }

    public static function buildPeriodSnapshotFromState(array $state): array
    {
        $subjectItems = is_array($state['subjectItems'] ?? null) ? array_values($state['subjectItems']) : [];
        $subjects = is_array($state['subjects'] ?? null) ? array_values($state['subjects']) : [];
        if (count($subjects) === 0 && count($subjectItems) > 0) {
            foreach ($subjectItems as $si) {
                if (($si['status'] ?? 'Aktif') === 'Aktif' && !empty($si['name'])) {
                    $subjects[] = (string)$si['name'];
                }
            }
        }
        return [
            'homeroomTeachers' => array_values(is_array($state['homeroomTeachers'] ?? null) ? $state['homeroomTeachers'] : []),
            'classes' => array_values(is_array($state['classes'] ?? null) ? $state['classes'] : []),
            'students' => array_values(is_array($state['students'] ?? null) ? $state['students'] : []),
            'absences' => array_values(is_array($state['absences'] ?? null) ? $state['absences'] : []),
            'fullAttendance' => array_values(is_array($state['fullAttendance'] ?? null) ? $state['fullAttendance'] : []),
            'truancies' => array_values(is_array($state['truancies'] ?? null) ? $state['truancies'] : []),
            'grades' => array_values(is_array($state['grades'] ?? null) ? $state['grades'] : []),
            'katrolConfigs' => array_values(is_array($state['katrolConfigs'] ?? null) ? $state['katrolConfigs'] : []),
            'materials' => array_values(is_array($state['materials'] ?? null) ? $state['materials'] : []),
            'curhat' => array_values(is_array($state['curhat'] ?? null) ? $state['curhat'] : []),
            'violationRules' => array_values(is_array($state['violationRules'] ?? null) ? $state['violationRules'] : []),
            'disciplineRecords' => array_values(is_array($state['disciplineRecords'] ?? null) ? $state['disciplineRecords'] : []),
            'stsScores' => array_values(is_array($state['stsScores'] ?? null) ? $state['stsScores'] : []),
            'stsAttendance' => array_values(is_array($state['stsAttendance'] ?? null) ? $state['stsAttendance'] : []),
            'semesterScores' => array_values(is_array($state['semesterScores'] ?? null) ? $state['semesterScores'] : []),
            'tkaScores' => array_values(is_array($state['tkaScores'] ?? null) ? $state['tkaScores'] : []),
            'tkaCustomSubjects' => self::normalizeTkaCustomSubjects(
                is_array($state['tkaCustomSubjects'] ?? null) ? $state['tkaCustomSubjects'] : null
            ),
            'stsSettings' => self::normalizeStsSettings(is_array($state['stsSettings'] ?? null) ? $state['stsSettings'] : null),
            'subjectItems' => $subjectItems,
            'subjects' => $subjects,
            'schedules' => array_values(is_array($state['schedules'] ?? null) ? $state['schedules'] : []),
            'journals' => array_values(is_array($state['journals'] ?? null) ? $state['journals'] : []),
            'teachingModules' => array_values(is_array($state['teachingModules'] ?? null) ? $state['teachingModules'] : []),
        ];
    }

    public static function buildInitialStateForNewPeriod(
        array $sourceState,
        string $year,
        string $semester,
        string $initMode
    ): array {
        $base = self::buildPeriodSnapshotFromState($sourceState);
        $syncedSts = self::syncStsSettingsWithPeriod($base['stsSettings'], $year, $semester);

        if ($initMode === 'copy-all') {
            $base['classes'] = array_map(static function (array $c) use ($year): array {
                $c['academicYear'] = $year;
                return $c;
            }, $base['classes']);
            $base['stsSettings'] = $syncedSts;
            return $base;
        }

        if ($initMode === 'empty') {
            $empty = self::buildPeriodSnapshotFromState(self::emptyState());
            $empty['stsSettings'] = self::syncStsSettingsWithPeriod(
                self::normalizeStsSettings($base['stsSettings']),
                $year,
                $semester
            );
            $empty['tkaCustomSubjects'] = $base['tkaCustomSubjects'];
            return $empty;
        }

        // Default: copy-master
        $base['classes'] = array_map(static function (array $c) use ($year): array {
            $c['academicYear'] = $year;
            return $c;
        }, $base['classes']);
        $base['absences'] = [];
        $base['fullAttendance'] = [];
        $base['truancies'] = [];
        $base['grades'] = [];
        $base['katrolConfigs'] = [];
        $base['curhat'] = [];
        $base['disciplineRecords'] = [];
        $base['stsScores'] = [];
        $base['stsAttendance'] = [];
        $base['semesterScores'] = [];
        $base['tkaScores'] = [];
        $base['journals'] = [];
        $base['stsSettings'] = $syncedSts;
        return $base;
    }

    public static function persistAcademicSettings(
        array $academicYears,
        string $activeId,
        string $activeYear,
        string $activeSemester
    ): array {
        $norm = self::normalizeAcademicYears($academicYears, $activeId, $activeYear, $activeSemester);
        if (Database::isJsonMode()) {
            $set = Database::readJsonShard('settings');
            $set['academicYears'] = $norm['academicYears'];
            $set['activeAcademicYearId'] = $norm['activeAcademicYearId'];
            $set['activeAcademicYear'] = $norm['activeAcademicYear'];
            $set['activeSemester'] = $norm['activeSemester'];
            Database::writeJsonShard('settings', $set);
            return $norm;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('REPLACE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (?, ?)');
        $stmt->execute(['academic_years', json_encode($norm['academicYears'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $stmt->execute(['active_academic_year_id', json_encode($norm['activeAcademicYearId'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $stmt->execute(['active_academic_year', json_encode($norm['activeAcademicYear'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $stmt->execute(['active_semester', json_encode($norm['activeSemester'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        return $norm;
    }

    public static function applyPeriodDataToLiveStorage(array $periodState): void
    {
        $snap = self::buildPeriodSnapshotFromState($periodState);

        if (Database::isJsonMode()) {
            $master = Database::readJsonShard('master');
            $master['homeroomTeachers'] = $snap['homeroomTeachers'];
            $master['classes'] = $snap['classes'];
            $master['students'] = $snap['students'];
            $master['subjectItems'] = $snap['subjectItems'];
            $master['subjects'] = $snap['subjects'];
            Database::writeJsonShard('master', $master);

            Database::writeJsonShard('attendance', [
                'absences' => $snap['absences'],
                'fullAttendance' => $snap['fullAttendance'],
                'truancies' => $snap['truancies'] ?? [],
            ]);
            Database::writeJsonShard('grades', [
                'grades' => $snap['grades'],
                'katrolConfigs' => $snap['katrolConfigs'],
            ]);
            Database::writeJsonShard('learning', [
                'materials' => $snap['materials'],
                'curhat' => $snap['curhat'],
                'violationRules' => $snap['violationRules'],
                'disciplineRecords' => $snap['disciplineRecords'],
                'schedules' => $snap['schedules'],
                'journals' => $snap['journals'],
                'teachingModules' => $snap['teachingModules'],
            ]);
            Database::writeJsonShard('sts', [
                'stsScores' => $snap['stsScores'],
                'stsAttendance' => $snap['stsAttendance'],
                'semesterScores' => $snap['semesterScores'],
                'tkaScores' => $snap['tkaScores'],
                'tkaCustomSubjects' => $snap['tkaCustomSubjects'],
            ]);
            $settings = Database::readJsonShard('settings');
            $settings['stsSettings'] = $snap['stsSettings'];
            Database::writeJsonShard('settings', $settings);
            return;
        }

        $pdo = Database::getConnection();
        if (!function_exists('sksdMysqlInsertClasses') && is_file(__DIR__ . '/trash_backup.php')) {
            require_once __DIR__ . '/trash_backup.php';
        }
        if (function_exists('sksdEnsureAllTables')) {
            sksdEnsureAllTables($pdo);
        } else {
            ensureMysqlTruanciesTable($pdo);
            Database::ensureSchemaColumns($pdo);
        }

        $pdo->beginTransaction();
        try {
            $tables = [
                'homeroom_teachers',
                'classes',
                'students',
                'subject_items',
                'absences',
                'full_attendance',
                'truancies',
                'grades',
                'katrol_configs',
                'materials',
                'curhat_entries',
                'violation_rules',
                'discipline_records',
                'sts_scores',
                'sts_attendance',
                'semester_scores',
                'tka_scores',
                'schedules',
                'journals',
                'teaching_modules',
            ];
            foreach ($tables as $tbl) {
                $pdo->exec("DELETE FROM `{$tbl}`");
            }

            if (function_exists('sksdMysqlInsertClasses')) {
                sksdMysqlInsertClasses($pdo, $snap['classes']);
                sksdMysqlInsertHomeroomTeachers($pdo, $snap['homeroomTeachers']);
                sksdMysqlInsertStudents($pdo, $snap['students']);
                sksdMysqlInsertSubjects($pdo, $snap['subjectItems']);
                sksdMysqlInsertAbsences($pdo, $snap['absences']);
                sksdMysqlInsertFullAttendance($pdo, $snap['fullAttendance']);
                if (function_exists('sksdMysqlInsertTruancies')) {
                    sksdMysqlInsertTruancies($pdo, $snap['truancies'] ?? []);
                }
                sksdMysqlInsertGrades($pdo, $snap['grades']);
                sksdMysqlInsertKatrol($pdo, $snap['katrolConfigs']);
                sksdMysqlInsertMaterials($pdo, $snap['materials']);
                sksdMysqlInsertCurhat($pdo, $snap['curhat']);
                sksdMysqlInsertViolationRules($pdo, $snap['violationRules']);
                sksdMysqlInsertDisciplineRecords($pdo, $snap['disciplineRecords']);
                sksdMysqlInsertStsScores($pdo, $snap['stsScores']);
                sksdMysqlInsertStsAttendance($pdo, $snap['stsAttendance']);
                sksdMysqlInsertSemesterScores($pdo, $snap['semesterScores']);
                sksdMysqlInsertTkaScores($pdo, $snap['tkaScores']);
                sksdMysqlInsertSchedules($pdo, $snap['schedules']);
                sksdMysqlInsertJournals($pdo, $snap['journals']);
                sksdMysqlInsertTeachingModules($pdo, $snap['teachingModules']);
            }

            $setStmt = $pdo->prepare('REPLACE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (?, ?)');
            $setStmt->execute(['sts_settings', json_encode($snap['stsSettings'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            $setStmt->execute(['tka_custom_subjects', json_encode($snap['tkaCustomSubjects'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);

            if ($pdo->inTransaction()) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function activateAcademicPeriod(string $targetPeriodId): array
    {
        $state = self::getFullState();
        $periods = is_array($state['academicYears'] ?? null) ? $state['academicYears'] : [];
        $targetPeriod = null;
        foreach ($periods as $p) {
            if (($p['id'] ?? '') === $targetPeriodId) {
                $targetPeriod = $p;
                break;
            }
        }
        if ($targetPeriod === null) {
            throw new RuntimeException('Periode tahun pelajaran tujuan tidak ditemukan.');
        }

        $currentActiveId = (string)($state['activeAcademicYearId'] ?? '');
        $now = date(DATE_ATOM);

        if ($currentActiveId !== '' && $currentActiveId !== $targetPeriodId) {
            self::writePeriodSnapshot($currentActiveId, $state);
            $currentStats = self::computeAcademicYearStats($state);
            foreach ($periods as $idx => $p) {
                if (($p['id'] ?? '') === $currentActiveId) {
                    $periods[$idx]['isActive'] = false;
                    $periods[$idx]['stats'] = $currentStats;
                    $periods[$idx]['updatedAt'] = $now;
                }
            }
        }

        $targetSnap = ($currentActiveId === $targetPeriodId)
            ? self::buildPeriodSnapshotFromState($state)
            : self::readPeriodSnapshot($targetPeriodId);

        if ($targetSnap !== null) {
            $targetSnap['stsSettings'] = self::syncStsSettingsWithPeriod(
                is_array($targetSnap['stsSettings'] ?? null) ? $targetSnap['stsSettings'] : $state['stsSettings'],
                (string)$targetPeriod['year'],
                (string)$targetPeriod['semester']
            );
            if ($currentActiveId !== $targetPeriodId) {
                self::applyPeriodDataToLiveStorage($targetSnap);
            } else {
                // Ensure sts_settings stays synced
                if (Database::isJsonMode()) {
                    $set = Database::readJsonShard('settings');
                    $set['stsSettings'] = $targetSnap['stsSettings'];
                    Database::writeJsonShard('settings', $set);
                } else {
                    $pdo = Database::getConnection();
                    $pdo->prepare('REPLACE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (?, ?)')
                        ->execute(['sts_settings', json_encode($targetSnap['stsSettings'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
                }
            }
            $nextStats = self::computeAcademicYearStats($targetSnap);
        } else {
            $syncedSts = self::syncStsSettingsWithPeriod(
                $state['stsSettings'],
                (string)$targetPeriod['year'],
                (string)$targetPeriod['semester']
            );
            if (Database::isJsonMode()) {
                $set = Database::readJsonShard('settings');
                $set['stsSettings'] = $syncedSts;
                Database::writeJsonShard('settings', $set);
            } else {
                $pdo = Database::getConnection();
                $pdo->prepare('REPLACE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (?, ?)')
                    ->execute(['sts_settings', json_encode($syncedSts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            }
            $nextStats = self::computeAcademicYearStats($state);
        }

        foreach ($periods as $idx => $p) {
            if (($p['id'] ?? '') === $targetPeriodId) {
                $periods[$idx]['isActive'] = true;
                $periods[$idx]['stats'] = $nextStats;
                $periods[$idx]['updatedAt'] = $now;
            } else {
                $periods[$idx]['isActive'] = false;
            }
        }

        self::persistAcademicSettings(
            $periods,
            $targetPeriodId,
            (string)$targetPeriod['year'],
            (string)$targetPeriod['semester']
        );

        return self::getFullState();
    }

    public static function parseAcademicYearStart(?string $year): int
    {
        if ($year !== null && preg_match('/(\d{4})/', $year, $m) === 1) {
            return (int)$m[1];
        }
        return 0;
    }

    public static function getAllKnownAcademicPeriods(array $state): array
    {
        $known = is_array($state['academicYears'] ?? null) ? array_values($state['academicYears']) : [];
        $knownIds = [];
        foreach ($known as $p) {
            if (!empty($p['id'])) {
                $knownIds[(string)$p['id']] = true;
            }
        }
        $dir = self::getAcademicYearsDir();
        if (is_dir($dir)) {
            $files = @scandir($dir) ?: [];
            foreach ($files as $file) {
                if (!str_ends_with($file, '.json')) {
                    continue;
                }
                $pid = substr($file, 0, -5);
                if ($pid === '' || isset($knownIds[$pid])) {
                    continue;
                }
                $snap = self::readPeriodSnapshot($pid);
                if (!$snap) {
                    continue;
                }
                $known[] = [
                    'id' => $pid,
                    'year' => !empty($snap['activeAcademicYear']) ? trim((string)$snap['activeAcademicYear']) : $pid,
                    'semester' => (($snap['activeSemester'] ?? '') === 'Genap') ? 'Genap' : 'Ganjil',
                    'isActive' => ($pid === (string)($state['activeAcademicYearId'] ?? '')),
                    'createdAt' => '',
                    'updatedAt' => '',
                ];
                $knownIds[$pid] = true;
            }
        }
        usort($known, static function (array $a, array $b): int {
            $yd = self::parseAcademicYearStart((string)($b['year'] ?? '')) - self::parseAcademicYearStart((string)($a['year'] ?? ''));
            if ($yd !== 0) {
                return $yd;
            }
            if (($a['semester'] ?? 'Ganjil') !== ($b['semester'] ?? 'Ganjil')) {
                return ($a['semester'] ?? 'Ganjil') === 'Genap' ? -1 : 1;
            }
            return strcmp((string)($a['id'] ?? ''), (string)($b['id'] ?? ''));
        });
        return $known;
    }
}
