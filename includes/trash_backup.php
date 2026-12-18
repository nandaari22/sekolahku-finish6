<?php
declare(strict_types=1);

/**
 * Manajemen Arsip Data Terhapus (Recycle Bin) & Backup/Restore Penuh
 * Mendukung mode JSON Shards (data/trash.json) maupun MySQL PDO (tabel deleted_archive).
 */

function sksdToMysqlDatetime(?string $iso): string
{
    $tsVal = $iso ? strtotime($iso) : false;
    return $tsVal !== false ? date('Y-m-d H:i:s', $tsVal) : nowIso();
}

function sksdEnsureTrashTable(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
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
    $ensured = true;
}

function sksdReadTrashJsonFile(): array
{
    $dir = Database::getJsonDataDir();
    $path = $dir . '/trash.json';
    if (!is_file($path)) {
        return [];
    }
    $raw = @file_get_contents($path);
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($decoded)) {
        return [];
    }
    $items = $decoded['items'] ?? [];
    return is_array($items) ? array_values($items) : [];
}

function sksdWriteTrashJsonFile(array $items): void
{
    $capped = array_slice(array_values($items), 0, 500);
    Database::writeJsonShard('trash', ['items' => $capped]);
}

function sksdListTrash(bool $includePayload = false): array
{
    if (Database::isJsonMode()) {
        $items = sksdReadTrashJsonFile();
        if ($includePayload) {
            return $items;
        }
        return array_map(static function (array $item): array {
            return [
                'id' => (string)($item['id'] ?? ''),
                'entityType' => (string)($item['entityType'] ?? ''),
                'categoryLabel' => (string)($item['categoryLabel'] ?? ''),
                'title' => (string)($item['title'] ?? ''),
                'detail' => (string)($item['detail'] ?? ''),
                'itemCount' => (int)($item['itemCount'] ?? 1),
                'deletedAt' => (string)($item['deletedAt'] ?? ''),
                'deletedBy' => (string)($item['deletedBy'] ?? 'Administrator'),
            ];
        }, $items);
    }

    $pdo = Database::getConnection();
    sksdEnsureTrashTable($pdo);
    $cols = $includePayload
        ? '`id`, `entity_type`, `category_label`, `title`, `detail`, `item_count`, `payload_json`, `deleted_by`, `deleted_at`'
        : '`id`, `entity_type`, `category_label`, `title`, `detail`, `item_count`, `deleted_by`, `deleted_at`';
    $stmt = $pdo->query("SELECT {$cols} FROM `deleted_archive` ORDER BY `deleted_at` DESC LIMIT 500");
    if (!$stmt) {
        return [];
    }
    $rows = [];
    while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $entry = [
            'id' => (string)$r['id'],
            'entityType' => (string)$r['entity_type'],
            'categoryLabel' => (string)$r['category_label'],
            'title' => (string)$r['title'],
            'detail' => (string)($r['detail'] ?? ''),
            'itemCount' => (int)($r['item_count'] ?? 1),
            'deletedAt' => (string)$r['deleted_at'],
            'deletedBy' => (string)($r['deleted_by'] ?? 'Administrator'),
        ];
        if ($includePayload) {
            $decoded = json_decode((string)($r['payload_json'] ?? '{}'), true);
            $entry['payload'] = is_array($decoded) ? $decoded : [];
        }
        $rows[] = $entry;
    }
    $stmt->closeCursor();
    return $rows;
}

function sksdArchiveDeletedItem(
    string $entityType,
    string $categoryLabel,
    string $title,
    string $detail,
    int $itemCount,
    string $deletedBy,
    array $payload
): void {
    $id = uid('del');
    $deletedAt = date(DATE_ATOM);
    $actor = trim($deletedBy) !== '' ? trim($deletedBy) : 'Administrator';

    if (Database::isJsonMode()) {
        $items = sksdReadTrashJsonFile();
        array_unshift($items, [
            'id' => $id,
            'entityType' => $entityType,
            'categoryLabel' => $categoryLabel,
            'title' => $title,
            'detail' => $detail,
            'itemCount' => max(1, $itemCount),
            'deletedAt' => $deletedAt,
            'deletedBy' => $actor,
            'payload' => $payload,
        ]);
        sksdWriteTrashJsonFile($items);
        return;
    }

    $pdo = Database::getConnection();
    sksdEnsureTrashTable($pdo);
    $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($jsonPayload === false) {
        $jsonPayload = '{}';
    }
    $stmt = $pdo->prepare(
        'INSERT INTO `deleted_archive` (`id`, `entity_type`, `category_label`, `title`, `detail`, `item_count`, `payload_json`, `deleted_by`, `deleted_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $id,
        $entityType,
        $categoryLabel,
        mb_substr($title, 0, 250),
        $detail,
        max(1, $itemCount),
        $jsonPayload,
        mb_substr($actor, 0, 120),
        $deletedAt,
    ]);

    // Batasi maksimal 500 entri arsip agar ukuran DB tetap ringan
    $count = (int)$pdo->query('SELECT COUNT(*) FROM `deleted_archive`')->fetchColumn();
    if ($count > 500) {
        $excess = $count - 500;
        $oldIds = $pdo->query("SELECT `id` FROM `deleted_archive` ORDER BY `deleted_at` ASC LIMIT {$excess}")->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($oldIds)) {
            $placeholders = implode(',', array_fill(0, count($oldIds), '?'));
            $pdo->prepare("DELETE FROM `deleted_archive` WHERE `id` IN ({$placeholders})")->execute($oldIds);
        }
    }
}

function sksdDeleteTrashItem(string $id): bool
{
    if ($id === '') {
        return false;
    }
    if (Database::isJsonMode()) {
        $items = sksdReadTrashJsonFile();
        $next = array_values(array_filter($items, static fn (array $item): bool => (string)($item['id'] ?? '') !== $id));
        if (count($next) === count($items)) {
            return false;
        }
        sksdWriteTrashJsonFile($next);
        return true;
    }
    $pdo = Database::getConnection();
    sksdEnsureTrashTable($pdo);
    $stmt = $pdo->prepare('DELETE FROM `deleted_archive` WHERE `id` = ?');
    $stmt->execute([$id]);
    return $stmt->rowCount() > 0;
}

function sksdClearTrash(): int
{
    if (Database::isJsonMode()) {
        $items = sksdReadTrashJsonFile();
        $count = count($items);
        sksdWriteTrashJsonFile([]);
        return $count;
    }
    $pdo = Database::getConnection();
    sksdEnsureTrashTable($pdo);
    $count = (int)$pdo->query('SELECT COUNT(*) FROM `deleted_archive`')->fetchColumn();
    $pdo->exec('DELETE FROM `deleted_archive`');
    return $count;
}

function sksdUpsertJsonList(array $list, array $incoming): array
{
    $byId = [];
    foreach ($list as $idx => $row) {
        if (!empty($row['id'])) {
            $byId[(string)$row['id']] = $idx;
        }
    }
    foreach ($incoming as $row) {
        if (!is_array($row) || empty($row['id'])) {
            continue;
        }
        $rowId = (string)$row['id'];
        if (isset($byId[$rowId])) {
            $list[$byId[$rowId]] = $row;
        } else {
            $byId[$rowId] = count($list);
            $list[] = $row;
        }
    }
    return array_values($list);
}

function sksdRestoreTrashItem(string $id): string
{
    if ($id === '') {
        throw new RuntimeException('ID arsip terhapus tidak valid.');
    }

    if (Database::isJsonMode()) {
        $items = sksdReadTrashJsonFile();
        $entry = null;
        foreach ($items as $item) {
            if ((string)($item['id'] ?? '') === $id) {
                $entry = $item;
                break;
            }
        }
        if (!$entry) {
            throw new RuntimeException('Data arsip terhapus tidak ditemukan.');
        }

        $entityType = (string)($entry['entityType'] ?? '');
        $payload = is_array($entry['payload'] ?? null) ? $entry['payload'] : [];

        if ($entityType === 'homeroom-teacher') {
            $master = Database::readJsonShard('master');
            $teacher = $payload['teacher'] ?? null;
            if (is_array($teacher)) {
                $master['homeroomTeachers'] = sksdUpsertJsonList($master['homeroomTeachers'] ?? [], [$teacher]);
                if (!empty($teacher['classId'])) {
                    $master['classes'] = array_map(
                        static fn (array $c): array => ($c['id'] ?? '') === $teacher['classId']
                            ? array_merge($c, ['homeroomTeacher' => (string)($teacher['name'] ?? '')])
                            : $c,
                        $master['classes'] ?? []
                    );
                }
                Database::writeJsonShard('master', $master);
            }
        } elseif ($entityType === 'homeroom-teacher-bulk') {
            $master = Database::readJsonShard('master');
            $teachers = is_array($payload['teachers'] ?? null) ? $payload['teachers'] : [];
            $master['homeroomTeachers'] = sksdUpsertJsonList($master['homeroomTeachers'] ?? [], $teachers);
            $classMap = [];
            foreach (($payload['previousClassLinks'] ?? []) as $lk) {
                if (!empty($lk['classId'])) {
                    $classMap[(string)$lk['classId']] = (string)($lk['homeroomTeacher'] ?? '');
                }
            }
            foreach ($teachers as $t) {
                if (!empty($t['classId']) && empty($classMap[(string)$t['classId']])) {
                    $classMap[(string)$t['classId']] = (string)($t['name'] ?? '');
                }
            }
            $master['classes'] = array_map(
                static fn (array $c): array => isset($classMap[(string)($c['id'] ?? '')]) && empty($c['homeroomTeacher'])
                    ? array_merge($c, ['homeroomTeacher' => $classMap[(string)$c['id']]])
                    : $c,
                $master['classes'] ?? []
            );
            Database::writeJsonShard('master', $master);
        } elseif ($entityType === 'class' || $entityType === 'class-bulk') {
            $master = Database::readJsonShard('master');
            $att = Database::readJsonShard('attendance');
            $gr = Database::readJsonShard('grades');
            $lr = Database::readJsonShard('learning');
            $sts = Database::readJsonShard('sts');

            $classesToRestore = $entityType === 'class'
                ? (!empty($payload['cls']) && is_array($payload['cls']) ? [$payload['cls']] : [])
                : (is_array($payload['classes'] ?? null) ? $payload['classes'] : []);
            $master['classes'] = sksdUpsertJsonList($master['classes'] ?? [], $classesToRestore);
            $master['students'] = sksdUpsertJsonList($master['students'] ?? [], is_array($payload['students'] ?? null) ? $payload['students'] : []);

            if ($entityType === 'class' && !empty($payload['cls']['id'])) {
                $clsId = (string)$payload['cls']['id'];
                $wkIds = is_array($payload['homeroomTeacherIds'] ?? null) ? $payload['homeroomTeacherIds'] : [];
                $master['homeroomTeachers'] = array_map(
                    static fn (array $t): array => in_array((string)($t['id'] ?? ''), $wkIds, true)
                        ? array_merge($t, ['classId' => $clsId])
                        : $t,
                    $master['homeroomTeachers'] ?? []
                );
                $userLinks = [];
                foreach (($payload['userLinks'] ?? []) as $ul) {
                    if (!empty($ul['userId'])) {
                        $userLinks[(string)$ul['userId']] = $ul;
                    }
                }
                $master['users'] = array_map(static function (array $u) use ($userLinks): array {
                    $uidKey = (string)($u['id'] ?? '');
                    if (isset($userLinks[$uidKey])) {
                        $lk = $userLinks[$uidKey];
                        if (!empty($lk['classId'])) $u['classId'] = (string)$lk['classId'];
                        if (!empty($lk['studentId'])) $u['studentId'] = (string)$lk['studentId'];
                    }
                    return $u;
                }, $master['users'] ?? []);
            } else {
                $wkMap = [];
                foreach (($payload['homeroomTeacherLinks'] ?? []) as $lk) {
                    if (!empty($lk['teacherId']) && !empty($lk['classId'])) {
                        $wkMap[(string)$lk['teacherId']] = (string)$lk['classId'];
                    }
                }
                $master['homeroomTeachers'] = array_map(
                    static fn (array $t): array => isset($wkMap[(string)($t['id'] ?? '')])
                        ? array_merge($t, ['classId' => $wkMap[(string)$t['id']]])
                        : $t,
                    $master['homeroomTeachers'] ?? []
                );
                $userLinks = [];
                foreach (($payload['userLinks'] ?? []) as $ul) {
                    if (!empty($ul['userId'])) {
                        $userLinks[(string)$ul['userId']] = $ul;
                    }
                }
                $master['users'] = array_map(static function (array $u) use ($userLinks): array {
                    $uidKey = (string)($u['id'] ?? '');
                    if (isset($userLinks[$uidKey])) {
                        $lk = $userLinks[$uidKey];
                        if (!empty($lk['classId'])) $u['classId'] = (string)$lk['classId'];
                        if (!empty($lk['studentId'])) $u['studentId'] = (string)$lk['studentId'];
                    }
                    return $u;
                }, $master['users'] ?? []);
            }

            $att['absences'] = sksdUpsertJsonList($att['absences'] ?? [], is_array($payload['absences'] ?? null) ? $payload['absences'] : []);
            $att['fullAttendance'] = sksdUpsertJsonList($att['fullAttendance'] ?? [], is_array($payload['fullAttendance'] ?? null) ? $payload['fullAttendance'] : []);
            $att['truancies'] = sksdUpsertJsonList($att['truancies'] ?? [], is_array($payload['truancies'] ?? null) ? $payload['truancies'] : []);
            $gr['grades'] = sksdUpsertJsonList($gr['grades'] ?? [], is_array($payload['grades'] ?? null) ? $payload['grades'] : []);
            $gr['katrolConfigs'] = sksdUpsertJsonList($gr['katrolConfigs'] ?? [], is_array($payload['katrolConfigs'] ?? null) ? $payload['katrolConfigs'] : []);
            $lr['disciplineRecords'] = sksdUpsertJsonList($lr['disciplineRecords'] ?? [], is_array($payload['disciplineRecords'] ?? null) ? $payload['disciplineRecords'] : []);
            $sts['stsScores'] = sksdUpsertJsonList($sts['stsScores'] ?? [], is_array($payload['stsScores'] ?? null) ? $payload['stsScores'] : []);
            $sts['stsAttendance'] = sksdUpsertJsonList($sts['stsAttendance'] ?? [], is_array($payload['stsAttendance'] ?? null) ? $payload['stsAttendance'] : []);
            $sts['semesterScores'] = sksdUpsertJsonList($sts['semesterScores'] ?? [], is_array($payload['semesterScores'] ?? null) ? $payload['semesterScores'] : []);
            $sts['tkaScores'] = sksdUpsertJsonList($sts['tkaScores'] ?? [], is_array($payload['tkaScores'] ?? null) ? $payload['tkaScores'] : []);

            Database::writeJsonShard('master', $master);
            Database::writeJsonShard('attendance', $att);
            Database::writeJsonShard('grades', $gr);
            Database::writeJsonShard('learning', $lr);
            Database::writeJsonShard('sts', $sts);
        } elseif ($entityType === 'student' || $entityType === 'student-bulk') {
            $master = Database::readJsonShard('master');
            $att = Database::readJsonShard('attendance');
            $gr = Database::readJsonShard('grades');
            $lr = Database::readJsonShard('learning');
            $sts = Database::readJsonShard('sts');

            $studentsToRestore = $entityType === 'student'
                ? (!empty($payload['student']) && is_array($payload['student']) ? [$payload['student']] : [])
                : (is_array($payload['students'] ?? null) ? $payload['students'] : []);
            $master['students'] = sksdUpsertJsonList($master['students'] ?? [], $studentsToRestore);

            if ($entityType === 'student' && !empty($payload['student']['id'])) {
                $stuId = (string)$payload['student']['id'];
                $userIds = is_array($payload['userIds'] ?? null) ? $payload['userIds'] : [];
                $master['users'] = array_map(
                    static fn (array $u): array => in_array((string)($u['id'] ?? ''), $userIds, true)
                        ? array_merge($u, ['studentId' => $stuId])
                        : $u,
                    $master['users'] ?? []
                );
            } else {
                $uMap = [];
                foreach (($payload['userLinks'] ?? []) as $ul) {
                    if (!empty($ul['userId']) && !empty($ul['studentId'])) {
                        $uMap[(string)$ul['userId']] = (string)$ul['studentId'];
                    }
                }
                $master['users'] = array_map(
                    static fn (array $u): array => isset($uMap[(string)($u['id'] ?? '')])
                        ? array_merge($u, ['studentId' => $uMap[(string)$u['id']]])
                        : $u,
                    $master['users'] ?? []
                );
            }

            $att['absences'] = sksdUpsertJsonList($att['absences'] ?? [], is_array($payload['absences'] ?? null) ? $payload['absences'] : []);
            $att['truancies'] = sksdUpsertJsonList($att['truancies'] ?? [], is_array($payload['truancies'] ?? null) ? $payload['truancies'] : []);
            $gr['grades'] = sksdUpsertJsonList($gr['grades'] ?? [], is_array($payload['grades'] ?? null) ? $payload['grades'] : []);
            $lr['disciplineRecords'] = sksdUpsertJsonList($lr['disciplineRecords'] ?? [], is_array($payload['disciplineRecords'] ?? null) ? $payload['disciplineRecords'] : []);
            $sts['stsScores'] = sksdUpsertJsonList($sts['stsScores'] ?? [], is_array($payload['stsScores'] ?? null) ? $payload['stsScores'] : []);
            $sts['stsAttendance'] = sksdUpsertJsonList($sts['stsAttendance'] ?? [], is_array($payload['stsAttendance'] ?? null) ? $payload['stsAttendance'] : []);
            $sts['semesterScores'] = sksdUpsertJsonList($sts['semesterScores'] ?? [], is_array($payload['semesterScores'] ?? null) ? $payload['semesterScores'] : []);
            $sts['tkaScores'] = sksdUpsertJsonList($sts['tkaScores'] ?? [], is_array($payload['tkaScores'] ?? null) ? $payload['tkaScores'] : []);

            Database::writeJsonShard('master', $master);
            Database::writeJsonShard('attendance', $att);
            Database::writeJsonShard('grades', $gr);
            Database::writeJsonShard('learning', $lr);
            Database::writeJsonShard('sts', $sts);
        } elseif ($entityType === 'user') {
            $user = $payload['user'] ?? null;
            if (is_array($user)) {
                $master = Database::readJsonShard('master');
                $users = $master['users'] ?? [];
                foreach ($users as $existing) {
                    if (
                        (string)($existing['id'] ?? '') !== (string)($user['id'] ?? '')
                        && strtolower(trim((string)($existing['username'] ?? ''))) === strtolower(trim((string)($user['username'] ?? '')))
                    ) {
                        throw new RuntimeException('Username "' . ($user['username'] ?? '') . '" sudah digunakan oleh akun lain.');
                    }
                }
                $master['users'] = sksdUpsertJsonList($users, [$user]);
                Database::writeJsonShard('master', $master);
            }
        } elseif ($entityType === 'absence' || $entityType === 'absence-bulk') {
            $att = Database::readJsonShard('attendance');
            $incoming = $entityType === 'absence'
                ? (!empty($payload['absence']) && is_array($payload['absence']) ? [$payload['absence']] : [])
                : (is_array($payload['absences'] ?? null) ? $payload['absences'] : []);
            $att['absences'] = sksdUpsertJsonList($att['absences'] ?? [], $incoming);
            Database::writeJsonShard('attendance', $att);
        } elseif ($entityType === 'full-attendance' || $entityType === 'full-attendance-bulk') {
            $att = Database::readJsonShard('attendance');
            $incoming = $entityType === 'full-attendance'
                ? (!empty($payload['record']) && is_array($payload['record']) ? [$payload['record']] : [])
                : (is_array($payload['records'] ?? null) ? $payload['records'] : []);
            $att['fullAttendance'] = sksdUpsertJsonList($att['fullAttendance'] ?? [], $incoming);
            Database::writeJsonShard('attendance', $att);
        } elseif ($entityType === 'truancy' || $entityType === 'truancies_bulk' || $entityType === 'truancy-bulk') {
            $att = Database::readJsonShard('attendance');
            $incoming = $entityType === 'truancy'
                ? (!empty($payload['truancy']) && is_array($payload['truancy']) ? [$payload['truancy']] : (!empty($payload['record']) && is_array($payload['record']) ? [$payload['record']] : []))
                : (is_array($payload['truancies'] ?? null) ? $payload['truancies'] : []);
            $att['truancies'] = sksdUpsertJsonList($att['truancies'] ?? [], $incoming);
            Database::writeJsonShard('attendance', $att);
        } elseif ($entityType === 'material') {
            if (!empty($payload['material']) && is_array($payload['material'])) {
                $lr = Database::readJsonShard('learning');
                $lr['materials'] = sksdUpsertJsonList($lr['materials'] ?? [], [$payload['material']]);
                Database::writeJsonShard('learning', $lr);
            }
        } elseif ($entityType === 'schedule' || $entityType === 'schedule-bulk' || $entityType === 'schedules_bulk') {
            $lr = Database::readJsonShard('learning');
            $incoming = $entityType === 'schedule'
                ? (!empty($payload['schedule']) && is_array($payload['schedule']) ? [$payload['schedule']] : [])
                : (is_array($payload['schedules'] ?? null) ? $payload['schedules'] : []);
            $lr['schedules'] = sksdUpsertJsonList($lr['schedules'] ?? [], $incoming);
            Database::writeJsonShard('learning', $lr);
        } elseif ($entityType === 'journal') {
            if (!empty($payload['journal']) && is_array($payload['journal'])) {
                $lr = Database::readJsonShard('learning');
                $lr['journals'] = sksdUpsertJsonList($lr['journals'] ?? [], [$payload['journal']]);
                Database::writeJsonShard('learning', $lr);
            }
        } elseif ($entityType === 'teaching_module') {
            if (!empty($payload['teachingModule']) && is_array($payload['teachingModule'])) {
                $lr = Database::readJsonShard('learning');
                $lr['teachingModules'] = sksdUpsertJsonList($lr['teachingModules'] ?? [], [$payload['teachingModule']]);
                Database::writeJsonShard('learning', $lr);
            }
        } elseif ($entityType === 'curhat') {
            if (!empty($payload['entry']) && is_array($payload['entry'])) {
                $lr = Database::readJsonShard('learning');
                $lr['curhat'] = sksdUpsertJsonList($lr['curhat'] ?? [], [$payload['entry']]);
                Database::writeJsonShard('learning', $lr);
            }
        } elseif ($entityType === 'violation-rule' || $entityType === 'violation_rule' || $entityType === 'violation-rule-bulk' || $entityType === 'violation_rules_bulk') {
            $lr = Database::readJsonShard('learning');
            $incoming = ($entityType === 'violation-rule' || $entityType === 'violation_rule')
                ? (!empty($payload['rule']) && is_array($payload['rule']) ? [$payload['rule']] : [])
                : (is_array($payload['rules'] ?? null) ? $payload['rules'] : []);
            $lr['violationRules'] = sksdUpsertJsonList($lr['violationRules'] ?? [], $incoming);
            Database::writeJsonShard('learning', $lr);
        } elseif ($entityType === 'discipline-record' || $entityType === 'discipline_record' || $entityType === 'discipline-record-bulk' || $entityType === 'discipline_records_bulk') {
            $lr = Database::readJsonShard('learning');
            $incoming = ($entityType === 'discipline-record' || $entityType === 'discipline_record')
                ? (!empty($payload['record']) && is_array($payload['record']) ? [$payload['record']] : [])
                : (is_array($payload['records'] ?? null) ? $payload['records'] : []);
            $lr['disciplineRecords'] = sksdUpsertJsonList($lr['disciplineRecords'] ?? [], $incoming);
            Database::writeJsonShard('learning', $lr);
        } elseif ($entityType === 'subject') {
            if (!empty($payload['subject']) && is_array($payload['subject'])) {
                $master = Database::readJsonShard('master');
                $master['subjectItems'] = sksdUpsertJsonList($master['subjectItems'] ?? [], [$payload['subject']]);
                $master['subjects'] = function_exists('jsonApiSyncSubjects') ? jsonApiSyncSubjects($master['subjectItems']) : array_values(array_filter(array_map(static fn (array $s): string => (string)($s['name'] ?? ''), array_filter($master['subjectItems'], static fn (array $s): bool => ($s['status'] ?? 'Aktif') === 'Aktif'))));
                Database::writeJsonShard('master', $master);
            }
        } elseif ($entityType === 'tka-scores-bulk' || $entityType === 'tka_scores_bulk') {
            $sts = Database::readJsonShard('sts');
            $incoming = is_array($payload['tkaScores'] ?? null) ? $payload['tkaScores'] : [];
            $sts['tkaScores'] = sksdUpsertJsonList($sts['tkaScores'] ?? [], $incoming);
            Database::writeJsonShard('sts', $sts);
        } elseif ($entityType === 'semester-scores-bulk' || $entityType === 'semester_scores_bulk') {
            $sts = Database::readJsonShard('sts');
            $incoming = is_array($payload['semesterScores'] ?? null) ? $payload['semesterScores'] : [];
            $sts['semesterScores'] = sksdUpsertJsonList($sts['semesterScores'] ?? [], $incoming);
            Database::writeJsonShard('sts', $sts);
        } elseif ($entityType === 'sts-scores-bulk' || $entityType === 'sts_scores_bulk') {
            $sts = Database::readJsonShard('sts');
            $incoming = is_array($payload['stsScores'] ?? null) ? $payload['stsScores'] : [];
            $sts['stsScores'] = sksdUpsertJsonList($sts['stsScores'] ?? [], $incoming);
            Database::writeJsonShard('sts', $sts);
        } else {
            throw new RuntimeException('Tipe arsip tidak dikenali.');
        }

        $remaining = array_values(array_filter($items, static fn (array $it): bool => (string)($it['id'] ?? '') !== $id));
        sksdWriteTrashJsonFile($remaining);
        return (string)($entry['title'] ?? 'Data Arsip');
    }

    // --- MODE MYSQL PDO ---
    $pdo = Database::getConnection();
    sksdEnsureAllTables($pdo);
    $stmt = $pdo->prepare('SELECT * FROM `deleted_archive` WHERE `id` = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    if (!$row) {
        throw new RuntimeException('Data arsip terhapus tidak ditemukan.');
    }

    $entityType = (string)$row['entity_type'];
    $payload = json_decode((string)$row['payload_json'], true);
    if (!is_array($payload)) {
        $payload = [];
    }

    $pdo->beginTransaction();
    try {
        if ($entityType === 'homeroom-teacher') {
            $t = $payload['teacher'] ?? null;
            if (is_array($t)) {
                sksdMysqlInsertHomeroomTeachers($pdo, [$t]);
                if (!empty($t['classId'])) {
                    $pdo->prepare('UPDATE `classes` SET `homeroom_teacher` = ? WHERE `id` = ?')
                        ->execute([(string)($t['name'] ?? ''), (string)$t['classId']]);
                }
            }
        } elseif ($entityType === 'homeroom-teacher-bulk') {
            $teachers = is_array($payload['teachers'] ?? null) ? $payload['teachers'] : [];
            sksdMysqlInsertHomeroomTeachers($pdo, $teachers);
            foreach (($payload['previousClassLinks'] ?? []) as $lk) {
                if (!empty($lk['classId'])) {
                    $pdo->prepare("UPDATE `classes` SET `homeroom_teacher` = ? WHERE `id` = ? AND (`homeroom_teacher` IS NULL OR `homeroom_teacher` = '')")
                        ->execute([(string)($lk['homeroomTeacher'] ?? ''), (string)$lk['classId']]);
                }
            }
        } elseif ($entityType === 'class' || $entityType === 'class-bulk') {
            $classesToRestore = $entityType === 'class'
                ? (!empty($payload['cls']) && is_array($payload['cls']) ? [$payload['cls']] : [])
                : (is_array($payload['classes'] ?? null) ? $payload['classes'] : []);
            sksdMysqlInsertClasses($pdo, $classesToRestore);
            sksdMysqlInsertStudents($pdo, is_array($payload['students'] ?? null) ? $payload['students'] : []);
            sksdMysqlInsertAbsences($pdo, is_array($payload['absences'] ?? null) ? $payload['absences'] : []);
            sksdMysqlInsertFullAttendance($pdo, is_array($payload['fullAttendance'] ?? null) ? $payload['fullAttendance'] : []);
            sksdMysqlInsertTruancies($pdo, is_array($payload['truancies'] ?? null) ? $payload['truancies'] : []);
            sksdMysqlInsertGrades($pdo, is_array($payload['grades'] ?? null) ? $payload['grades'] : []);
            sksdMysqlInsertKatrol($pdo, is_array($payload['katrolConfigs'] ?? null) ? $payload['katrolConfigs'] : []);
            sksdMysqlInsertDisciplineRecords($pdo, is_array($payload['disciplineRecords'] ?? null) ? $payload['disciplineRecords'] : []);
            sksdMysqlInsertStsScores($pdo, is_array($payload['stsScores'] ?? null) ? $payload['stsScores'] : []);
            sksdMysqlInsertStsAttendance($pdo, is_array($payload['stsAttendance'] ?? null) ? $payload['stsAttendance'] : []);
            sksdMysqlInsertSemesterScores($pdo, is_array($payload['semesterScores'] ?? null) ? $payload['semesterScores'] : []);
            sksdMysqlInsertTkaScores($pdo, is_array($payload['tkaScores'] ?? null) ? $payload['tkaScores'] : []);

            if ($entityType === 'class' && !empty($payload['cls']['id'])) {
                $clsId = (string)$payload['cls']['id'];
                foreach (($payload['homeroomTeacherIds'] ?? []) as $wkId) {
                    $pdo->prepare('UPDATE `homeroom_teachers` SET `class_id` = ? WHERE `id` = ?')->execute([$clsId, (string)$wkId]);
                }
            } else {
                foreach (($payload['homeroomTeacherLinks'] ?? []) as $lk) {
                    if (!empty($lk['teacherId']) && !empty($lk['classId'])) {
                        $pdo->prepare('UPDATE `homeroom_teachers` SET `class_id` = ? WHERE `id` = ?')->execute([(string)$lk['classId'], (string)$lk['teacherId']]);
                    }
                }
            }
            foreach (($payload['userLinks'] ?? []) as $ul) {
                if (!empty($ul['userId'])) {
                    $pdo->prepare('UPDATE `users` SET `class_id` = ?, `student_id` = ? WHERE `id` = ?')->execute([
                        !empty($ul['classId']) ? (string)$ul['classId'] : null,
                        !empty($ul['studentId']) ? (string)$ul['studentId'] : null,
                        (string)$ul['userId'],
                    ]);
                }
            }
        } elseif ($entityType === 'student' || $entityType === 'student-bulk') {
            $studentsToRestore = $entityType === 'student'
                ? (!empty($payload['student']) && is_array($payload['student']) ? [$payload['student']] : [])
                : (is_array($payload['students'] ?? null) ? $payload['students'] : []);
            sksdMysqlInsertStudents($pdo, $studentsToRestore);
            sksdMysqlInsertAbsences($pdo, is_array($payload['absences'] ?? null) ? $payload['absences'] : []);
            sksdMysqlInsertTruancies($pdo, is_array($payload['truancies'] ?? null) ? $payload['truancies'] : []);
            sksdMysqlInsertGrades($pdo, is_array($payload['grades'] ?? null) ? $payload['grades'] : []);
            sksdMysqlInsertDisciplineRecords($pdo, is_array($payload['disciplineRecords'] ?? null) ? $payload['disciplineRecords'] : []);
            sksdMysqlInsertStsScores($pdo, is_array($payload['stsScores'] ?? null) ? $payload['stsScores'] : []);
            sksdMysqlInsertStsAttendance($pdo, is_array($payload['stsAttendance'] ?? null) ? $payload['stsAttendance'] : []);
            sksdMysqlInsertSemesterScores($pdo, is_array($payload['semesterScores'] ?? null) ? $payload['semesterScores'] : []);
            sksdMysqlInsertTkaScores($pdo, is_array($payload['tkaScores'] ?? null) ? $payload['tkaScores'] : []);

            if ($entityType === 'student' && !empty($payload['student']['id'])) {
                $stuId = (string)$payload['student']['id'];
                foreach (($payload['userIds'] ?? []) as $uId) {
                    $pdo->prepare('UPDATE `users` SET `student_id` = ? WHERE `id` = ?')->execute([$stuId, (string)$uId]);
                }
            } else {
                foreach (($payload['userLinks'] ?? []) as $ul) {
                    if (!empty($ul['userId']) && !empty($ul['studentId'])) {
                        $pdo->prepare('UPDATE `users` SET `student_id` = ? WHERE `id` = ?')->execute([(string)$ul['studentId'], (string)$ul['userId']]);
                    }
                }
            }
        } elseif ($entityType === 'user') {
            $u = $payload['user'] ?? null;
            if (is_array($u)) {
                $dup = $pdo->prepare('SELECT `id` FROM `users` WHERE `id` != ? AND LOWER(TRIM(`username`)) = LOWER(?) LIMIT 1');
                $dup->execute([(string)($u['id'] ?? ''), trim((string)($u['username'] ?? ''))]);
                if ($dup->fetch()) {
                    throw new RuntimeException('Username "' . ($u['username'] ?? '') . '" sudah digunakan oleh akun lain.');
                }
                sksdMysqlInsertUsers($pdo, [$u]);
            }
        } elseif ($entityType === 'absence' || $entityType === 'absence-bulk') {
            $list = $entityType === 'absence'
                ? (!empty($payload['absence']) && is_array($payload['absence']) ? [$payload['absence']] : [])
                : (is_array($payload['absences'] ?? null) ? $payload['absences'] : []);
            sksdMysqlInsertAbsences($pdo, $list);
        } elseif ($entityType === 'full-attendance' || $entityType === 'full-attendance-bulk') {
            $list = $entityType === 'full-attendance'
                ? (!empty($payload['record']) && is_array($payload['record']) ? [$payload['record']] : [])
                : (is_array($payload['records'] ?? null) ? $payload['records'] : []);
            sksdMysqlInsertFullAttendance($pdo, $list);
        } elseif ($entityType === 'truancy' || $entityType === 'truancies_bulk' || $entityType === 'truancy-bulk') {
            $list = $entityType === 'truancy'
                ? (!empty($payload['truancy']) && is_array($payload['truancy']) ? [$payload['truancy']] : (!empty($payload['record']) && is_array($payload['record']) ? [$payload['record']] : []))
                : (is_array($payload['truancies'] ?? null) ? $payload['truancies'] : []);
            sksdMysqlInsertTruancies($pdo, $list);
        } elseif ($entityType === 'material') {
            if (!empty($payload['material']) && is_array($payload['material'])) {
                sksdMysqlInsertMaterials($pdo, [$payload['material']]);
            }
        } elseif ($entityType === 'schedule' || $entityType === 'schedule-bulk' || $entityType === 'schedules_bulk') {
            $list = $entityType === 'schedule'
                ? (!empty($payload['schedule']) && is_array($payload['schedule']) ? [$payload['schedule']] : [])
                : (is_array($payload['schedules'] ?? null) ? $payload['schedules'] : []);
            sksdMysqlInsertSchedules($pdo, $list);
        } elseif ($entityType === 'journal') {
            if (!empty($payload['journal']) && is_array($payload['journal'])) {
                sksdMysqlInsertJournals($pdo, [$payload['journal']]);
            }
        } elseif ($entityType === 'teaching_module') {
            if (!empty($payload['teachingModule']) && is_array($payload['teachingModule'])) {
                sksdMysqlInsertTeachingModules($pdo, [$payload['teachingModule']]);
            }
        } elseif ($entityType === 'curhat') {
            if (!empty($payload['entry']) && is_array($payload['entry'])) {
                sksdMysqlInsertCurhat($pdo, [$payload['entry']]);
            }
        } elseif ($entityType === 'violation-rule' || $entityType === 'violation_rule' || $entityType === 'violation-rule-bulk' || $entityType === 'violation_rules_bulk') {
            $list = ($entityType === 'violation-rule' || $entityType === 'violation_rule')
                ? (!empty($payload['rule']) && is_array($payload['rule']) ? [$payload['rule']] : [])
                : (is_array($payload['rules'] ?? null) ? $payload['rules'] : []);
            sksdMysqlInsertViolationRules($pdo, $list);
        } elseif ($entityType === 'discipline-record' || $entityType === 'discipline_record' || $entityType === 'discipline-record-bulk' || $entityType === 'discipline_records_bulk') {
            $list = ($entityType === 'discipline-record' || $entityType === 'discipline_record')
                ? (!empty($payload['record']) && is_array($payload['record']) ? [$payload['record']] : [])
                : (is_array($payload['records'] ?? null) ? $payload['records'] : []);
            sksdMysqlInsertDisciplineRecords($pdo, $list);
        } elseif ($entityType === 'subject') {
            if (!empty($payload['subject']) && is_array($payload['subject'])) {
                sksdMysqlInsertSubjects($pdo, [$payload['subject']]);
            }
        } elseif ($entityType === 'tka-scores-bulk' || $entityType === 'tka_scores_bulk') {
            $list = is_array($payload['tkaScores'] ?? null) ? $payload['tkaScores'] : [];
            sksdMysqlInsertTkaScores($pdo, $list);
        } elseif ($entityType === 'semester-scores-bulk' || $entityType === 'semester_scores_bulk') {
            $list = is_array($payload['semesterScores'] ?? null) ? $payload['semesterScores'] : [];
            sksdMysqlInsertSemesterScores($pdo, $list);
        } elseif ($entityType === 'sts-scores-bulk' || $entityType === 'sts_scores_bulk') {
            $list = is_array($payload['stsScores'] ?? null) ? $payload['stsScores'] : [];
            sksdMysqlInsertStsScores($pdo, $list);
        } else {
            throw new RuntimeException('Tipe arsip tidak dikenali.');
        }

        $pdo->prepare('DELETE FROM `deleted_archive` WHERE `id` = ?')->execute([$id]);
        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
        return (string)$row['title'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function sksdListPresenceDailyHistoryRaw(): array
{
    $now = time();
    $byId = [];

    if (!Database::isJsonMode()) {
        try {
            $pdo = Database::getConnection();
            ensureMysqlPresenceTable($pdo);
            $stmt = $pdo->query('SELECT * FROM `presence_daily_history` ORDER BY `history_date` DESC, `last_seen_at` DESC');
            $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            foreach ($rows as $r) {
                $d = trim((string)($r['history_date'] ?? ''));
                $ak = trim((string)($r['account_key'] ?? ''));
                if ($d === '' || $ak === '') continue;
                $id = trim((string)($r['id'] ?? '')) ?: sha1($d . '|' . $ak);
                $firstSec = (int)($r['first_login_at'] ?? $now);
                $lastSec = (int)($r['last_seen_at'] ?? $firstSec);
                $lastAccSec = (int)($r['last_accounted_at'] ?? $lastSec);
                $byId[$id] = [
                    'id' => $id,
                    'date' => $d,
                    'accountKey' => $ak,
                    'portal' => (string)($r['portal'] ?? 'staff') === 'student' ? 'student' : 'staff',
                    'userId' => (string)($r['user_id'] ?? ''),
                    'username' => (string)($r['username'] ?? ''),
                    'name' => (string)($r['name'] ?? ''),
                    'role' => (string)($r['role'] ?? 'guru'),
                    'className' => (string)($r['class_name'] ?? ''),
                    'lastMenuLabel' => (string)($r['last_menu_label'] ?? ''),
                    'firstLoginAt' => $firstSec,
                    'firstLoginAtMs' => $firstSec * 1000,
                    'lastSeenAt' => $lastSec,
                    'lastSeenAtMs' => $lastSec * 1000,
                    'lastAccountedAt' => $lastAccSec,
                    'lastAccountedAtMs' => $lastAccSec * 1000,
                    'activeSeconds' => max(0, (int)($r['active_seconds'] ?? 0)),
                    'loginCount' => max(1, (int)($r['login_count'] ?? 1)),
                    'lastSessionId' => (string)($r['last_session_id'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
            // fallback to JSON below
        }
    }

    $jsonItems = presenceMutateHistoryFile(static fn (array $entries): array => $entries);
    foreach ($jsonItems as $item) {
        if (!is_array($item)) continue;
        $d = trim((string)($item['date'] ?? ''));
        $ak = trim((string)($item['accountKey'] ?? ''));
        if ($d === '' || $ak === '') continue;
        $id = trim((string)($item['id'] ?? '')) ?: sha1($d . '|' . $ak);
        $firstSec = presenceNormalizeUnixSec($item, 'firstLoginAt', 'firstLoginAtMs', $now);
        $lastSec = presenceNormalizeUnixSec($item, 'lastSeenAt', 'lastSeenAtMs', $firstSec);
        $lastAccSec = presenceNormalizeUnixSec($item, 'lastAccountedAt', 'lastAccountedAtMs', $lastSec);
        $prev = $byId[$id] ?? null;
        if ($prev === null || $lastSec >= (int)$prev['lastSeenAt']) {
            $byId[$id] = [
                'id' => $id,
                'date' => $d,
                'accountKey' => $ak,
                'portal' => (string)($item['portal'] ?? 'staff') === 'student' ? 'student' : 'staff',
                'userId' => (string)($item['userId'] ?? ($prev['userId'] ?? '')),
                'username' => (string)($item['username'] ?? ($prev['username'] ?? '')),
                'name' => (string)($item['name'] ?? ($prev['name'] ?? '')),
                'role' => (string)($item['role'] ?? ($prev['role'] ?? 'guru')),
                'className' => (string)($item['className'] ?? ($prev['className'] ?? '')),
                'lastMenuLabel' => (string)($item['lastMenuLabel'] ?? ($prev['lastMenuLabel'] ?? '')),
                'firstLoginAt' => $prev ? min((int)$prev['firstLoginAt'], $firstSec) : $firstSec,
                'firstLoginAtMs' => ($prev ? min((int)$prev['firstLoginAt'], $firstSec) : $firstSec) * 1000,
                'lastSeenAt' => $lastSec,
                'lastSeenAtMs' => $lastSec * 1000,
                'lastAccountedAt' => $lastAccSec,
                'lastAccountedAtMs' => $lastAccSec * 1000,
                'activeSeconds' => max($prev ? (int)$prev['activeSeconds'] : 0, (int)($item['activeSeconds'] ?? 0)),
                'loginCount' => max($prev ? (int)$prev['loginCount'] : 1, (int)($item['loginCount'] ?? 1)),
                'lastSessionId' => (string)($item['lastSessionId'] ?? ($prev['lastSessionId'] ?? '')),
            ];
        }
    }

    return array_values($byId);
}

function sksdExportBackupPayload(): array
{
    $fullState = SchoolRepository::getFullState();
    $snapshots = [];
    $activeId = (string)($fullState['activeAcademicYearId'] ?? '');
    foreach (SchoolRepository::getAllKnownAcademicPeriods($fullState) as $p) {
        $pid = (string)($p['id'] ?? '');
        if ($pid === '') {
            continue;
        }
        if ($pid === $activeId) {
            $snapshots[$pid] = SchoolRepository::buildPeriodSnapshotFromState($fullState);
            continue;
        }
        $snap = SchoolRepository::readPeriodSnapshot($pid);
        if ($snap !== null) {
            $snapshots[$pid] = $snap;
        }
    }
    if ($activeId !== '' && !isset($snapshots[$activeId])) {
        $snapshots[$activeId] = SchoolRepository::buildPeriodSnapshotFromState($fullState);
    }
    $appName = trim((string)($fullState['loginSettings']['appName'] ?? ''));
    return [
        'format' => 'sksd-backup-v1',
        'appName' => $appName !== '' ? $appName : 'RuangKelas Digital',
        'exportedAt' => date(DATE_ATOM),
        'state' => $fullState,
        'academicYearSnapshots' => count($snapshots) > 0 ? $snapshots : new stdClass(),
        'trash' => sksdListTrash(true),
        'presenceHistory' => sksdListPresenceDailyHistoryRaw(),
    ];
}

function sksdEnsureAllTables(PDO $pdo): void
{
    sksdEnsureTrashTable($pdo);
    ensureMysqlPresenceTable($pdo);
    $pdo->exec('CREATE TABLE IF NOT EXISTS `users` (`id` varchar(64) NOT NULL, `username` varchar(64) NOT NULL, `password` varchar(255) NOT NULL, `name` varchar(128) NOT NULL, `role` varchar(32) NOT NULL, `student_id` varchar(64) DEFAULT NULL, `class_id` varchar(64) DEFAULT NULL, `lock_login_selection` tinyint(1) NOT NULL DEFAULT 0, `allowed_menus` text DEFAULT NULL, `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `classes` (`id` varchar(64) NOT NULL, `name` varchar(64) NOT NULL, `grade_level` varchar(32) NOT NULL, `homeroom_teacher` varchar(128) DEFAULT NULL, `academic_year` varchar(32) NOT NULL, `capacity` int(11) NOT NULL DEFAULT 32, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `homeroom_teachers` (`id` varchar(64) NOT NULL, `nip` varchar(64) DEFAULT NULL, `name` varchar(128) NOT NULL, `subject_specialty` varchar(128) DEFAULT NULL, `phone` varchar(32) DEFAULT NULL, `email` varchar(128) DEFAULT NULL, `class_id` varchar(64) NOT NULL, `status` varchar(32) NOT NULL DEFAULT \'Aktif\', PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `students` (`id` varchar(64) NOT NULL, `nis` varchar(32) NOT NULL, `nisn` varchar(32) DEFAULT NULL, `name` varchar(128) NOT NULL, `class_id` varchar(64) NOT NULL, `gender` enum(\'L\',\'P\') NOT NULL, `parent_phone` varchar(64) DEFAULT \'-\', `status` varchar(32) NOT NULL DEFAULT \'Aktif\', PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `subject_items` (`id` varchar(64) NOT NULL, `code` varchar(32) NOT NULL, `name` varchar(128) NOT NULL, `subject_group` varchar(64) NOT NULL DEFAULT \'Umum\', `kkm` int(11) NOT NULL DEFAULT 75, `hours_per_week` int(11) NOT NULL DEFAULT 2, `teacher_name` varchar(128) DEFAULT NULL, `status` varchar(32) NOT NULL DEFAULT \'Aktif\', PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `absences` (`id` varchar(64) NOT NULL, `date` varchar(32) NOT NULL, `class_id` varchar(64) NOT NULL, `student_id` varchar(64) NOT NULL, `status` varchar(32) NOT NULL, `note` text DEFAULT NULL, `created_at` datetime DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `full_attendance` (`id` varchar(64) NOT NULL, `date` varchar(32) NOT NULL, `class_id` varchar(64) NOT NULL, `total_students` int(11) NOT NULL DEFAULT 0, `note` text DEFAULT NULL, `recorded_by` varchar(128) DEFAULT NULL, `created_at` datetime DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    ensureMysqlTruanciesTable($pdo);
    $pdo->exec('CREATE TABLE IF NOT EXISTS `grades` (`id` varchar(64) NOT NULL, `student_id` varchar(64) NOT NULL, `class_id` varchar(64) NOT NULL, `subject` varchar(128) NOT NULL, `tugas_json` text DEFAULT NULL, `ph_json` text DEFAULT NULL, `sts` int(11) DEFAULT NULL, `sas` int(11) DEFAULT NULL, `karakter_json` text DEFAULT NULL, `updated_at` datetime DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `katrol_configs` (`id` varchar(64) NOT NULL, `class_id` varchar(64) NOT NULL, `subject` varchar(128) NOT NULL, `sts_min` int(11) NOT NULL DEFAULT 75, `sts_max` int(11) NOT NULL DEFAULT 95, `sas_min` int(11) NOT NULL DEFAULT 75, `sas_max` int(11) NOT NULL DEFAULT 96, `scale_base` varchar(32) NOT NULL DEFAULT \'class\', PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `materials` (`id` varchar(64) NOT NULL, `title` varchar(255) NOT NULL, `subject` varchar(128) NOT NULL, `class_id` varchar(255) NOT NULL, `target_class_ids` text DEFAULT NULL, `type` varchar(64) NOT NULL, `summary` text DEFAULT NULL, `content` longtext DEFAULT NULL, `resource_url` text DEFAULT NULL, `cover_image` text DEFAULT NULL, `author_name` varchar(128) DEFAULT NULL, `published_at` varchar(32) DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `curhat_entries` (`id` varchar(64) NOT NULL, `student_name` varchar(128) NOT NULL, `is_anonymous` tinyint(1) NOT NULL DEFAULT 0, `class_id` varchar(64) NOT NULL, `category` varchar(64) NOT NULL, `mood` varchar(64) NOT NULL, `message` text NOT NULL, `status` varchar(32) NOT NULL DEFAULT \'Menunggu\', `teacher_reply` text DEFAULT NULL, `replied_at` varchar(32) DEFAULT NULL, `created_at` varchar(32) DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `violation_rules` (`id` varchar(64) NOT NULL, `code` varchar(32) NOT NULL, `name` varchar(128) NOT NULL, `category` varchar(64) NOT NULL, `points` int(11) NOT NULL DEFAULT 5, `sanction_guide` text DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `discipline_records` (`id` varchar(64) NOT NULL, `date` varchar(32) NOT NULL, `class_id` varchar(64) NOT NULL, `student_id` varchar(64) NOT NULL, `rule_id` varchar(64) NOT NULL, `violation_name` varchar(128) NOT NULL, `category` varchar(64) NOT NULL, `points` int(11) NOT NULL DEFAULT 0, `description` text DEFAULT NULL, `reported_by` varchar(128) DEFAULT NULL, `follow_up_status` varchar(64) NOT NULL DEFAULT \'Belum Ditindak\', `follow_up_action` text DEFAULT NULL, `follow_up_date` varchar(32) DEFAULT NULL, `follow_up_by` varchar(128) DEFAULT NULL, `follow_up_attachments` longtext DEFAULT NULL, `created_at` datetime DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `sts_scores` (`id` varchar(191) NOT NULL, `student_id` varchar(64) NOT NULL, `class_id` varchar(64) NOT NULL, `academic_year` varchar(32) NOT NULL, `semester` varchar(64) NOT NULL, `subject` varchar(191) NOT NULL, `tp1` int(11) DEFAULT NULL, `tp2` int(11) DEFAULT NULL, `tp3` int(11) DEFAULT NULL, `kkm` int(11) NOT NULL DEFAULT 75, `score` int(11) DEFAULT NULL, `competency_note` text DEFAULT NULL, `updated_at` datetime DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `sts_attendance` (`id` varchar(191) NOT NULL, `student_id` varchar(64) NOT NULL, `class_id` varchar(64) NOT NULL, `academic_year` varchar(32) NOT NULL, `semester` varchar(64) NOT NULL, `sakit` int(11) NOT NULL DEFAULT 0, `izin` int(11) NOT NULL DEFAULT 0, `alpha` int(11) NOT NULL DEFAULT 0, `homeroom_note` text DEFAULT NULL, `updated_at` datetime DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `schedules` (`id` varchar(64) NOT NULL, `class_id` varchar(64) NOT NULL, `day` varchar(32) NOT NULL, `time_slot` varchar(64) NOT NULL, `subject` varchar(160) NOT NULL, `teacher_name` varchar(160) DEFAULT NULL, `room` varchar(100) DEFAULT NULL, `note` text DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `journals` (`id` varchar(64) NOT NULL, `date` varchar(32) NOT NULL, `class_id` varchar(64) NOT NULL, `subject` varchar(160) NOT NULL, `teacher_name` varchar(160) DEFAULT NULL, `hour_number` varchar(64) DEFAULT NULL, `topic` text NOT NULL, `attendance_summary` text DEFAULT NULL, `notes` text DEFAULT NULL, `created_at` datetime DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `teaching_modules` (`id` varchar(64) NOT NULL, `title` varchar(255) NOT NULL, `subject` varchar(160) NOT NULL, `grade_level` varchar(100) NOT NULL, `semester` varchar(32) NOT NULL DEFAULT \'Genap\', `allocated_hours` varchar(64) DEFAULT NULL, `topic` text NOT NULL, `learning_objectives` text DEFAULT NULL, `pancasila_dimensions` text DEFAULT NULL, `learning_model` varchar(160) DEFAULT NULL, `activities` text DEFAULT NULL, `assessment` text DEFAULT NULL, `file_url` text DEFAULT NULL, `author_name` varchar(160) DEFAULT NULL, `created_at` varchar(32) DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `semester_scores` (`id` varchar(191) NOT NULL, `student_id` varchar(64) NOT NULL, `class_id` varchar(64) NOT NULL, `academic_year` varchar(32) NOT NULL, `semester` varchar(64) NOT NULL, `scores_json` longtext NOT NULL, `updated_at` varchar(64) DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `tka_scores` (`id` varchar(128) NOT NULL, `student_id` varchar(64) NOT NULL, `class_id` varchar(64) NOT NULL, `subjects_json` longtext NOT NULL, `tka_mat` decimal(6,2) DEFAULT NULL, `tka_bin` decimal(6,2) DEFAULT NULL, `custom_scores_json` longtext DEFAULT NULL, `updated_at` varchar(64) DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $pdo->exec('CREATE TABLE IF NOT EXISTS `app_settings` (`setting_key` varchar(128) NOT NULL, `setting_value` longtext DEFAULT NULL, PRIMARY KEY (`setting_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    Database::ensureSchemaColumns($pdo);
}

function sksdSyncSubjectsList(array $subjectItems): array
{
    $active = [];
    $all = [];
    foreach ($subjectItems as $s) {
        if (!is_array($s)) continue;
        $name = trim((string)($s['name'] ?? ''));
        if ($name === '') continue;
        $all[] = $name;
        if (($s['status'] ?? 'Aktif') === 'Aktif') {
            $active[] = $name;
        }
    }
    return count($active) > 0 ? $active : $all;
}

function sksdNormalizeUsersList(array $rawUsers): array
{
    $adminOnlyMenus = ['users-admin', 'backup-restore', 'daftar-akun-aktif'];
    $validRoles = ['admin', 'guru', 'sekretaris', 'siswa'];
    $result = [];
    foreach ($rawUsers as $u) {
        if (!is_array($u) || empty($u['id']) || trim((string)($u['username'] ?? '')) === '') {
            continue;
        }
        $role = in_array($u['role'] ?? 'guru', $validRoles, true) ? (string)$u['role'] : 'guru';
        $allowedMenus = null;
        if ($role !== 'admin' && is_array($u['allowedMenus'] ?? null)) {
            $cleaned = [];
            foreach ($u['allowedMenus'] as $m) {
                if (is_string($m)) {
                    $tm = trim($m);
                    if ($tm !== '' && !in_array($tm, $adminOnlyMenus, true) && !in_array($tm, $cleaned, true)) {
                        $cleaned[] = $tm;
                    }
                }
            }
            if (!in_array('dashboard', $cleaned, true)) {
                array_unshift($cleaned, 'dashboard');
            }
            $allowedMenus = $cleaned;
        }
        $classId = !empty($u['classId']) ? (string)$u['classId'] : null;
        $studentId = !empty($u['studentId']) ? (string)$u['studentId'] : null;
        $locked = (($role === 'siswa' || ($role === 'sekretaris' && $classId !== null)) && !empty($u['lockLoginSelection']));
        $entry = [
            'id' => (string)$u['id'],
            'username' => trim((string)$u['username']),
            'password' => (string)($u['password'] ?? ''),
            'name' => trim((string)($u['name'] ?? $u['username'])),
            'role' => $role,
            'studentId' => $studentId,
            'classId' => $classId,
            'lockLoginSelection' => $locked,
        ];
        if ($allowedMenus !== null) {
            $entry['allowedMenus'] = $allowedMenus;
        }
        $result[] = $entry;
    }
    return $result;
}

function sksdNormalizeScoreSlot($val): ?int
{
    if ($val === null || $val === '' || !is_numeric($val)) {
        return null;
    }
    return (int)round((float)$val);
}

function sksdNormalizeFloatSlot($val): ?float
{
    if ($val === null || $val === '' || !is_numeric($val)) {
        return null;
    }
    $num = (float)$val;
    return fmod($num, 1.0) === 0.0 ? (float)(int)$num : round($num, 2);
}

function sksdNormalizeGradesList(array $rows): array
{
    $out = [];
    foreach ($rows as $g) {
        if (!is_array($g)) continue;
        $classId = (string)($g['classId'] ?? '');
        $studentId = (string)($g['studentId'] ?? '');
        $subject = (string)($g['subject'] ?? '');
        $gid = trim((string)($g['id'] ?? ''));
        if ($gid === '' && ($classId !== '' || $studentId !== '')) {
            $gid = $classId . '__' . $subject . '__' . $studentId;
        }
        if ($gid === '') continue;

        $rawTugas = is_array($g['tugas'] ?? null) ? array_values($g['tugas']) : [];
        $tugas = [];
        for ($i = 0; $i < 7; $i++) {
            $tugas[] = array_key_exists($i, $rawTugas) ? sksdNormalizeScoreSlot($rawTugas[$i]) : null;
        }
        $rawPh = is_array($g['ph'] ?? null) ? array_values($g['ph']) : [];
        $ph = [];
        for ($i = 0; $i < 6; $i++) {
            $ph[] = array_key_exists($i, $rawPh) ? sksdNormalizeScoreSlot($rawPh[$i]) : null;
        }
        $rawKar = is_array($g['karakter'] ?? null) ? array_values($g['karakter']) : [];
        $karakter = [];
        for ($i = 0; $i < 3; $i++) {
            $karakter[] = array_key_exists($i, $rawKar) ? sksdNormalizeScoreSlot($rawKar[$i]) : null;
        }
        $out[] = [
            'id' => $gid,
            'studentId' => $studentId,
            'classId' => $classId,
            'subject' => $subject,
            'tugas' => $tugas,
            'ph' => $ph,
            'sts' => sksdNormalizeScoreSlot($g['sts'] ?? null),
            'sas' => sksdNormalizeScoreSlot($g['sas'] ?? null),
            'karakter' => $karakter,
            'updatedAt' => (string)($g['updatedAt'] ?? date(DATE_ATOM)),
        ];
    }
    return $out;
}

function sksdNormalizeKatrolList(array $rows): array
{
    $out = [];
    foreach ($rows as $k) {
        if (!is_array($k)) continue;
        $classId = (string)($k['classId'] ?? '');
        $subject = (string)($k['subject'] ?? '');
        $kid = trim((string)($k['id'] ?? ''));
        if ($kid === '' && ($classId !== '' || $subject !== '')) {
            $kid = $classId . '__' . $subject;
        }
        if ($kid === '') continue;
        $scaleRaw = (string)($k['scaleBase'] ?? 'class');
        $scaleBase = $scaleRaw === 'global' ? 'global' : ($scaleRaw === 'hundred' ? 'hundred' : 'class');
        $out[] = [
            'id' => $kid,
            'classId' => $classId,
            'subject' => $subject,
            'stsMin' => (int)($k['stsMin'] ?? 75),
            'stsMax' => (int)($k['stsMax'] ?? 95),
            'sasMin' => (int)($k['sasMin'] ?? 75),
            'sasMax' => (int)($k['sasMax'] ?? 96),
            'scaleBase' => $scaleBase,
        ];
    }
    return $out;
}

function sksdNormalizeStsScoresList(array $rows): array
{
    $out = [];
    foreach ($rows as $ss) {
        if (!is_array($ss)) continue;
        $classId = (string)($ss['classId'] ?? '');
        $studentId = (string)($ss['studentId'] ?? '');
        $year = (string)($ss['academicYear'] ?? '2026/2027');
        $semester = (string)($ss['semester'] ?? 'Semester 1 (Ganjil)');
        $subject = (string)($ss['subject'] ?? '');
        $ssid = trim((string)($ss['id'] ?? ''));
        if ($ssid === '' && $classId !== '' && $studentId !== '') {
            $ssid = $classId . '__' . $year . '__' . $semester . '__' . $subject . '__' . $studentId;
        }
        if ($ssid === '') continue;
        $score = sksdNormalizeScoreSlot($ss['score'] ?? null);
        $tp1 = array_key_exists('tp1', $ss) ? sksdNormalizeScoreSlot($ss['tp1']) : ($score !== null ? min(100, $score + 1) : null);
        $tp2 = array_key_exists('tp2', $ss) ? sksdNormalizeScoreSlot($ss['tp2']) : $score;
        $tp3 = array_key_exists('tp3', $ss) ? sksdNormalizeScoreSlot($ss['tp3']) : ($score !== null ? max(0, $score - 1) : null);
        $out[] = [
            'id' => $ssid,
            'studentId' => $studentId,
            'classId' => $classId,
            'academicYear' => $year,
            'semester' => $semester,
            'subject' => $subject,
            'tp1' => $tp1,
            'tp2' => $tp2,
            'tp3' => $tp3,
            'kkm' => (int)($ss['kkm'] ?? 75),
            'score' => $score,
            'competencyNote' => (string)($ss['competencyNote'] ?? ''),
            'updatedAt' => (string)($ss['updatedAt'] ?? date(DATE_ATOM)),
        ];
    }
    return $out;
}

function sksdNormalizeStsAttendanceList(array $rows): array
{
    $out = [];
    foreach ($rows as $sa) {
        if (!is_array($sa)) continue;
        $classId = (string)($sa['classId'] ?? '');
        $studentId = (string)($sa['studentId'] ?? '');
        $year = (string)($sa['academicYear'] ?? '2026/2027');
        $semester = (string)($sa['semester'] ?? 'Semester 1 (Ganjil)');
        $said = trim((string)($sa['id'] ?? ''));
        if ($said === '' && $classId !== '' && $studentId !== '') {
            $said = $classId . '__' . $year . '__' . $semester . '__' . $studentId;
        }
        if ($said === '') continue;
        $out[] = [
            'id' => $said,
            'studentId' => $studentId,
            'classId' => $classId,
            'academicYear' => $year,
            'semester' => $semester,
            'sakit' => max(0, (int)($sa['sakit'] ?? 0)),
            'izin' => max(0, (int)($sa['izin'] ?? 0)),
            'alpha' => max(0, (int)($sa['alpha'] ?? 0)),
            'homeroomNote' => (string)($sa['homeroomNote'] ?? ''),
            'updatedAt' => (string)($sa['updatedAt'] ?? date(DATE_ATOM)),
        ];
    }
    return $out;
}

function sksdNormalizeSemesterScoresList(array $rows): array
{
    $out = [];
    foreach ($rows as $sm) {
        if (!is_array($sm)) continue;
        $classId = (string)($sm['classId'] ?? '');
        $studentId = (string)($sm['studentId'] ?? '');
        $year = (string)($sm['academicYear'] ?? '2026/2027');
        $semester = (($sm['semester'] ?? '') === 'Semester 2 (Genap)') ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)';
        $smId = trim((string)($sm['id'] ?? ''));
        if ($smId === '' && $classId !== '' && $studentId !== '') {
            $smId = $classId . '__' . $year . '__' . $semester . '__' . $studentId;
        }
        if ($smId === '') continue;
        $rawScores = is_array($sm['scores'] ?? null) ? $sm['scores'] : [];
        $cleanScores = [];
        foreach ($rawScores as $code => $val) {
            if (!is_string($code) || trim($code) === '') continue;
            $cleanScores[trim($code)] = sksdNormalizeFloatSlot($val);
        }
        $out[] = [
            'id' => $smId,
            'studentId' => $studentId,
            'classId' => $classId,
            'academicYear' => $year,
            'semester' => $semester,
            'scores' => count($cleanScores) > 0 ? $cleanScores : new stdClass(),
            'updatedAt' => (string)($sm['updatedAt'] ?? date(DATE_ATOM)),
        ];
    }
    return $out;
}

function sksdNormalizeTkaScoresList(array $rows): array
{
    $subjectKeys = ['matematika', 'bahasa_indonesia', 'bahasa_inggris', 'ipa', 'ips', 'ppkn', 'agama', 'pak'];
    $out = [];
    foreach ($rows as $ts) {
        if (!is_array($ts)) continue;
        $classId = (string)($ts['classId'] ?? '');
        $studentId = (string)($ts['studentId'] ?? '');
        $tsId = trim((string)($ts['id'] ?? ''));
        if ($tsId === '' && $classId !== '' && $studentId !== '') {
            $tsId = $classId . '__' . $studentId;
        }
        if ($tsId === '') continue;

        $rawSubjs = is_array($ts['subjects'] ?? null) ? $ts['subjects'] : [];
        $cleanSubjs = [];
        foreach ($subjectKeys as $key) {
            $row = is_array($rawSubjs[$key] ?? null) ? $rawSubjs[$key] : [];
            $cleanSubjs[$key] = [
                's1' => sksdNormalizeFloatSlot($row['s1'] ?? null),
                's2' => sksdNormalizeFloatSlot($row['s2'] ?? null),
                's3' => sksdNormalizeFloatSlot($row['s3'] ?? null),
                's4' => sksdNormalizeFloatSlot($row['s4'] ?? null),
                's5' => sksdNormalizeFloatSlot($row['s5'] ?? null),
            ];
        }

        $rawCustom = is_array($ts['customScores'] ?? null) ? $ts['customScores'] : [];
        $cleanCustom = [];
        foreach ($rawCustom as $cid => $cval) {
            if (!is_string($cid) || trim($cid) === '') continue;
            $cleanCustom[trim($cid)] = sksdNormalizeFloatSlot($cval);
        }
        $tkaMat = sksdNormalizeFloatSlot($ts['tkaMat'] ?? null);
        $tkaBin = sksdNormalizeFloatSlot($ts['tkaBin'] ?? null);
        if ($tkaMat !== null && !array_key_exists('tka-mat', $cleanCustom)) {
            $cleanCustom['tka-mat'] = $tkaMat;
        } elseif ($tkaMat === null && array_key_exists('tka-mat', $cleanCustom) && $cleanCustom['tka-mat'] !== null) {
            $tkaMat = $cleanCustom['tka-mat'];
        }
        if ($tkaBin !== null && !array_key_exists('tka-bin', $cleanCustom)) {
            $cleanCustom['tka-bin'] = $tkaBin;
        } elseif ($tkaBin === null && array_key_exists('tka-bin', $cleanCustom) && $cleanCustom['tka-bin'] !== null) {
            $tkaBin = $cleanCustom['tka-bin'];
        }

        $out[] = [
            'id' => $tsId,
            'studentId' => $studentId,
            'classId' => $classId,
            'subjects' => $cleanSubjs,
            'tkaMat' => $tkaMat,
            'tkaBin' => $tkaBin,
            'customScores' => $cleanCustom,
            'updatedAt' => (string)($ts['updatedAt'] ?? date(DATE_ATOM)),
        ];
    }
    return $out;
}

function sksdNormalizeMaterialsList(array $rows): array
{
    $out = [];
    foreach ($rows as $m) {
        if (!is_array($m) || empty($m['id'])) continue;
        $cover = normalizeMediaUrl((string)($m['coverImage'] ?? ''));
        $targetIds = normalizeMaterialTargetIds($m['classIds'] ?? null, $m['classId'] ?? 'ALL');
        $m['coverImage'] = $cover;
        $m['classId'] = implode(',', $targetIds);
        $m['classIds'] = $targetIds;
        $out[] = $m;
    }
    return $out;
}

function sksdNormalizeTeachingModulesList(array $rows): array
{
    $out = [];
    foreach ($rows as $m) {
        if (!is_array($m) || empty($m['id'])) continue;
        $m['title'] = trim((string)($m['title'] ?? '')) ?: (string)($m['subject'] ?? '');
        $m['createdAt'] = (string)($m['createdAt'] ?? $m['updatedAt'] ?? todayIso());
        $out[] = $m;
    }
    return $out;
}

function sksdRestoreBackupPayload(array $raw): array
{
    $root = $raw;
    if (!isset($root['state']) && !is_array($root['users'] ?? null)) {
        if (is_array($root['payload'] ?? null)) {
            $root = $root['payload'];
        } elseif (is_array($root['data'] ?? null)) {
            $root = $root['data'];
        }
    }
    $candidate = $root['state'] ?? $root;
    if (is_string($candidate)) {
        $decodedState = json_decode($candidate, true);
        $candidate = is_array($decodedState) ? $decodedState : null;
    }
    if (!is_array($candidate)) {
        throw new RuntimeException('Format berkas backup tidak valid. Pastikan file JSON berisi cadangan data sekolah yang sah.');
    }

    $rawUsers = $candidate['users'] ?? null;
    $hasClasses = is_array($candidate['classes'] ?? null);
    $hasStudents = is_array($candidate['students'] ?? null);
    $classes = $hasClasses ? array_values(array_filter($candidate['classes'], 'is_array')) : [];
    $students = $hasStudents ? array_values(array_filter($candidate['students'], 'is_array')) : [];

    if (!is_array($rawUsers) || (!$hasClasses && !$hasStudents)) {
        throw new RuntimeException('Format berkas backup tidak valid. Pastikan file JSON berisi cadangan data sekolah yang sah.');
    }
    $users = sksdNormalizeUsersList($rawUsers);
    $hasAdmin = false;
    foreach ($users as $u) {
        if (($u['role'] ?? '') === 'admin' && trim((string)($u['username'] ?? '')) !== '') {
            $hasAdmin = true;
            break;
        }
    }
    if (!$hasAdmin) {
        throw new RuntimeException('Berkas backup ditolak karena tidak memuat minimal satu akun Administrator.');
    }
    $raw = $root;

    $homeroomTeachers = array_values(array_filter(is_array($candidate['homeroomTeachers'] ?? null) ? $candidate['homeroomTeachers'] : [], 'is_array'));
    $subjectItems = array_values(array_filter(is_array($candidate['subjectItems'] ?? null) ? $candidate['subjectItems'] : [], 'is_array'));
    $subjects = is_array($candidate['subjects'] ?? null) ? array_values(array_filter($candidate['subjects'], 'is_string')) : [];
    if (count($subjects) === 0 && count($subjectItems) > 0) {
        $subjects = sksdSyncSubjectsList($subjectItems);
    }

    $absences = array_values(array_filter(is_array($candidate['absences'] ?? null) ? $candidate['absences'] : [], 'is_array'));
    $fullAttendance = array_values(array_filter(is_array($candidate['fullAttendance'] ?? null) ? $candidate['fullAttendance'] : [], 'is_array'));
    $truancies = array_values(array_filter(is_array($candidate['truancies'] ?? null) ? $candidate['truancies'] : [], 'is_array'));
    $grades = sksdNormalizeGradesList(is_array($candidate['grades'] ?? null) ? $candidate['grades'] : []);
    $katrolConfigs = sksdNormalizeKatrolList(is_array($candidate['katrolConfigs'] ?? null) ? $candidate['katrolConfigs'] : []);
    $materials = sksdNormalizeMaterialsList(is_array($candidate['materials'] ?? null) ? $candidate['materials'] : []);
    $curhat = array_values(array_filter(is_array($candidate['curhat'] ?? null) ? $candidate['curhat'] : [], 'is_array'));
    $violationRules = array_values(array_filter(is_array($candidate['violationRules'] ?? null) ? $candidate['violationRules'] : [], 'is_array'));
    $disciplineRecords = array_values(array_map(static function (array $d): array {
        if (isset($d['followUpAttachments'])) {
            $d['followUpAttachments'] = sksdSanitizeDisciplineAttachments($d['followUpAttachments']);
        } else {
            $d['followUpAttachments'] = [];
        }
        return $d;
    }, array_filter(is_array($candidate['disciplineRecords'] ?? null) ? $candidate['disciplineRecords'] : [], 'is_array')));
    $stsScores = sksdNormalizeStsScoresList(is_array($candidate['stsScores'] ?? null) ? $candidate['stsScores'] : []);
    $stsAttendance = sksdNormalizeStsAttendanceList(is_array($candidate['stsAttendance'] ?? null) ? $candidate['stsAttendance'] : []);
    $semesterScores = sksdNormalizeSemesterScoresList(is_array($candidate['semesterScores'] ?? null) ? $candidate['semesterScores'] : []);
    $tkaScores = sksdNormalizeTkaScoresList(is_array($candidate['tkaScores'] ?? null) ? $candidate['tkaScores'] : []);
    $tkaCustomSubjects = SchoolRepository::normalizeTkaCustomSubjects(
        is_array($candidate['tkaCustomSubjects'] ?? null) ? $candidate['tkaCustomSubjects'] : null
    );
    $schedules = array_values(array_filter(is_array($candidate['schedules'] ?? null) ? $candidate['schedules'] : [], 'is_array'));
    $journals = array_values(array_filter(is_array($candidate['journals'] ?? null) ? $candidate['journals'] : [], 'is_array'));
    $teachingModules = sksdNormalizeTeachingModulesList(is_array($candidate['teachingModules'] ?? null) ? $candidate['teachingModules'] : []);

    $stsSettings = SchoolRepository::normalizeStsSettings(is_array($candidate['stsSettings'] ?? null) ? $candidate['stsSettings'] : null);
    $loginSettings = SchoolRepository::normalizeLoginSettings(
        is_array($candidate['loginSettings'] ?? null) ? $candidate['loginSettings'] : null,
        (string)($stsSettings['schoolName'] ?? 'SMP NEGERI 4 TULUNGAGUNG')
    );
    $autoBackupSettings = SchoolRepository::normalizeAutoBackupSettings(
        is_array($candidate['autoBackupSettings'] ?? null) ? $candidate['autoBackupSettings'] : null
    );

    $trashItems = is_array($raw['trash'] ?? null) ? array_values(array_filter($raw['trash'], 'is_array')) : null;
    $presenceHistoryItems = is_array($raw['presenceHistory'] ?? null) ? array_values(array_filter($raw['presenceHistory'], 'is_array')) : null;

    $normAy = SchoolRepository::normalizeAcademicYears(
        is_array($candidate['academicYears'] ?? null) ? $candidate['academicYears'] : null,
        is_string($candidate['activeAcademicYearId'] ?? null) ? $candidate['activeAcademicYearId'] : '',
        is_string($candidate['activeAcademicYear'] ?? null) ? $candidate['activeAcademicYear'] : '2026/2027',
        is_string($candidate['activeSemester'] ?? null) ? $candidate['activeSemester'] : 'Ganjil'
    );
    $activeStats = SchoolRepository::computeAcademicYearStats([
        'classes' => $classes,
        'students' => $students,
        'homeroomTeachers' => $homeroomTeachers,
        'absences' => $absences,
        'grades' => $grades,
        'disciplineRecords' => $disciplineRecords,
        'journals' => $journals,
        'materials' => $materials,
    ]);
    foreach ($normAy['academicYears'] as $ayIdx => $ayItem) {
        if (($ayItem['id'] ?? '') === $normAy['activeAcademicYearId']) {
            $normAy['academicYears'][$ayIdx]['stats'] = $activeStats;
        }
    }

    if (is_array($raw['academicYearSnapshots'] ?? null)) {
        foreach ($raw['academicYearSnapshots'] as $pid => $snap) {
            if (is_array($snap) && (string)$pid !== '' && (string)$pid !== $normAy['activeAcademicYearId']) {
                SchoolRepository::writePeriodSnapshot((string)$pid, $snap);
            }
        }
    }

    if (Database::isJsonMode()) {
        Database::writeJsonShard('master', [
            'users' => $users,
            'homeroomTeachers' => $homeroomTeachers,
            'classes' => $classes,
            'students' => $students,
            'subjectItems' => $subjectItems,
            'subjects' => $subjects,
        ]);
        Database::writeJsonShard('attendance', [
            'absences' => $absences,
            'fullAttendance' => $fullAttendance,
            'truancies' => $truancies,
        ]);
        Database::writeJsonShard('grades', [
            'grades' => $grades,
            'katrolConfigs' => $katrolConfigs,
        ]);
        Database::writeJsonShard('learning', [
            'materials' => $materials,
            'curhat' => $curhat,
            'violationRules' => $violationRules,
            'disciplineRecords' => $disciplineRecords,
            'schedules' => $schedules,
            'journals' => $journals,
            'teachingModules' => $teachingModules,
        ]);
        Database::writeJsonShard('sts', [
            'stsScores' => $stsScores,
            'stsAttendance' => $stsAttendance,
            'semesterScores' => $semesterScores,
            'tkaScores' => $tkaScores,
            'tkaCustomSubjects' => $tkaCustomSubjects,
        ]);
        Database::writeJsonShard('settings', [
            'stsSettings' => $stsSettings,
            'loginSettings' => $loginSettings,
            'autoBackupSettings' => $autoBackupSettings,
            'academicYears' => $normAy['academicYears'],
            'activeAcademicYearId' => $normAy['activeAcademicYearId'],
            'activeAcademicYear' => $normAy['activeAcademicYear'],
            'activeSemester' => $normAy['activeSemester'],
        ]);
        if ($trashItems !== null) {
            sksdWriteTrashJsonFile($trashItems);
        }
        if ($presenceHistoryItems !== null) {
            presenceMutateHistoryFile(static function () use ($presenceHistoryItems): array {
                $now = time();
                $out = [];
                foreach ($presenceHistoryItems as $item) {
                    if (!is_array($item)) continue;
                    $d = trim((string)($item['date'] ?? ''));
                    if ($d === '') continue;
                    $portal = (string)($item['portal'] ?? 'staff') === 'student' ? 'student' : 'staff';
                    $accKey = trim((string)($item['accountKey'] ?? ''));
                    if ($accKey === '') {
                        $accKey = presenceDailyAccountKey(
                            $portal,
                            (string)($item['userId'] ?? ''),
                            (string)($item['username'] ?? ''),
                            (string)($item['name'] ?? ''),
                            (string)($item['role'] ?? 'guru'),
                            (string)($item['className'] ?? '')
                        );
                    }
                    $id = trim((string)($item['id'] ?? '')) ?: sha1($d . '|' . $accKey);
                    $firstSec = presenceNormalizeUnixSec($item, 'firstLoginAt', 'firstLoginAtMs', $now);
                    $lastSec = presenceNormalizeUnixSec($item, 'lastSeenAt', 'lastSeenAtMs', $firstSec);
                    $lastAccSec = presenceNormalizeUnixSec($item, 'lastAccountedAt', 'lastAccountedAtMs', $lastSec);
                    $out[$id] = [
                        'id' => $id,
                        'date' => $d,
                        'accountKey' => $accKey,
                        'portal' => $portal,
                        'userId' => (string)($item['userId'] ?? ''),
                        'username' => (string)($item['username'] ?? ''),
                        'name' => (string)($item['name'] ?? ''),
                        'role' => (string)($item['role'] ?? 'guru'),
                        'className' => (string)($item['className'] ?? ''),
                        'lastMenuLabel' => (string)($item['lastMenuLabel'] ?? ''),
                        'firstLoginAt' => $firstSec,
                        'firstLoginAtMs' => $firstSec * 1000,
                        'lastSeenAt' => $lastSec,
                        'lastSeenAtMs' => $lastSec * 1000,
                        'lastAccountedAt' => $lastAccSec,
                        'lastAccountedAtMs' => $lastAccSec * 1000,
                        'activeSeconds' => max(0, (int)($item['activeSeconds'] ?? 0)),
                        'loginCount' => max(1, (int)($item['loginCount'] ?? 1)),
                        'lastSessionId' => (string)($item['lastSessionId'] ?? ''),
                    ];
                }
                return $out;
            });
        }

        return [
            'users' => count($users),
            'classes' => count($classes),
            'students' => count($students),
        ];
    }

    $pdo = Database::getConnection();
    sksdEnsureAllTables($pdo);

    $pdo->beginTransaction();
    try {
        $tables = [
            'users',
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
            'schedules',
            'journals',
            'teaching_modules',
            'semester_scores',
            'tka_scores',
            'app_settings',
        ];
        foreach ($tables as $tbl) {
            $pdo->exec("DELETE FROM `{$tbl}`");
        }

        sksdMysqlInsertUsers($pdo, $users);
        sksdMysqlInsertClasses($pdo, $classes);
        sksdMysqlInsertHomeroomTeachers($pdo, $homeroomTeachers);
        sksdMysqlInsertStudents($pdo, $students);
        sksdMysqlInsertSubjects($pdo, $subjectItems);
        sksdMysqlInsertAbsences($pdo, $absences);
        sksdMysqlInsertFullAttendance($pdo, $fullAttendance);
        sksdMysqlInsertTruancies($pdo, $truancies);
        sksdMysqlInsertGrades($pdo, $grades);
        sksdMysqlInsertKatrol($pdo, $katrolConfigs);
        sksdMysqlInsertMaterials($pdo, $materials);
        sksdMysqlInsertCurhat($pdo, $curhat);
        sksdMysqlInsertViolationRules($pdo, $violationRules);
        sksdMysqlInsertDisciplineRecords($pdo, $disciplineRecords);
        sksdMysqlInsertStsScores($pdo, $stsScores);
        sksdMysqlInsertStsAttendance($pdo, $stsAttendance);
        sksdMysqlInsertSemesterScores($pdo, $semesterScores);
        sksdMysqlInsertTkaScores($pdo, $tkaScores);
        sksdMysqlInsertSchedules($pdo, $schedules);
        sksdMysqlInsertJournals($pdo, $journals);
        sksdMysqlInsertTeachingModules($pdo, $teachingModules);

        $setStmt = $pdo->prepare('REPLACE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (?, ?)');
        $setStmt->execute(['sts_settings', json_encode($stsSettings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $setStmt->execute(['login_settings', json_encode($loginSettings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $setStmt->execute(['auto_backup_settings', json_encode($autoBackupSettings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $setStmt->execute(['tka_custom_subjects', json_encode($tkaCustomSubjects, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $setStmt->execute(['academic_years', json_encode($normAy['academicYears'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $setStmt->execute(['active_academic_year_id', json_encode($normAy['activeAcademicYearId'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $setStmt->execute(['active_academic_year', json_encode($normAy['activeAcademicYear'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $setStmt->execute(['active_semester', json_encode($normAy['activeSemester'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);

        if ($trashItems !== null) {
            $pdo->exec('DELETE FROM `deleted_archive`');
            $trashStmt = $pdo->prepare(
                'REPLACE INTO `deleted_archive` (`id`, `entity_type`, `category_label`, `title`, `detail`, `item_count`, `payload_json`, `deleted_by`, `deleted_at`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            foreach (array_slice($trashItems, 0, 500) as $ti) {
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

        if ($presenceHistoryItems !== null) {
            $pdo->exec('DELETE FROM `presence_daily_history`');
            $histStmt = $pdo->prepare(
                'REPLACE INTO `presence_daily_history` (`id`, `history_date`, `account_key`, `portal`, `user_id`, `username`, `name`, `role`, `class_name`, `last_menu_label`, `first_login_at`, `last_seen_at`, `last_accounted_at`, `active_seconds`, `login_count`, `last_session_id`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $now = time();
            foreach ($presenceHistoryItems as $item) {
                if (!is_array($item)) continue;
                $d = trim((string)($item['date'] ?? ''));
                if ($d === '') continue;
                $portal = (string)($item['portal'] ?? 'staff') === 'student' ? 'student' : 'staff';
                $accKey = trim((string)($item['accountKey'] ?? ''));
                if ($accKey === '') {
                    $accKey = presenceDailyAccountKey(
                        $portal,
                        (string)($item['userId'] ?? ''),
                        (string)($item['username'] ?? ''),
                        (string)($item['name'] ?? ''),
                        (string)($item['role'] ?? 'guru'),
                        (string)($item['className'] ?? '')
                    );
                }
                $id = trim((string)($item['id'] ?? '')) ?: sha1($d . '|' . $accKey);
                $firstSec = presenceNormalizeUnixSec($item, 'firstLoginAt', 'firstLoginAtMs', $now);
                $lastSec = presenceNormalizeUnixSec($item, 'lastSeenAt', 'lastSeenAtMs', $firstSec);
                $lastAccSec = presenceNormalizeUnixSec($item, 'lastAccountedAt', 'lastAccountedAtMs', $lastSec);
                $histStmt->execute([
                    $id,
                    $d,
                    mb_substr($accKey, 0, 180),
                    $portal,
                    mb_substr((string)($item['userId'] ?? ''), 0, 64),
                    mb_substr((string)($item['username'] ?? ''), 0, 64),
                    mb_substr((string)($item['name'] ?? ''), 0, 160),
                    mb_substr((string)($item['role'] ?? 'guru'), 0, 32),
                    mb_substr((string)($item['className'] ?? ''), 0, 120),
                    mb_substr((string)($item['lastMenuLabel'] ?? ''), 0, 120),
                    $firstSec,
                    $lastSec,
                    $lastAccSec,
                    max(0, (int)($item['activeSeconds'] ?? 0)),
                    max(1, (int)($item['loginCount'] ?? 1)),
                    mb_substr((string)($item['lastSessionId'] ?? ''), 0, 64),
                ]);
            }
        }

        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
        return [
            'users' => count($users),
            'classes' => count($classes),
            'students' => count($students),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function sksdMysqlInsertUsers(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `users` (`id`, `username`, `password`, `name`, `role`, `student_id`, `class_id`, `lock_login_selection`, `allowed_menus`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $u) {
        if (!is_array($u) || empty($u['id']) || empty($u['username'])) continue;
        $role = in_array($u['role'] ?? 'guru', ['admin', 'guru', 'sekretaris', 'siswa'], true) ? (string)$u['role'] : 'guru';
        $allowed = ($role !== 'admin' && is_array($u['allowedMenus'] ?? null))
            ? json_encode(array_values($u['allowedMenus']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;
        $lockedFlag = (($role === 'siswa' || ($role === 'sekretaris' && !empty($u['classId']))) && !empty($u['lockLoginSelection'])) ? 1 : 0;
        $stmt->execute([
            (string)$u['id'],
            trim((string)$u['username']),
            (string)($u['password'] ?? ''),
            trim((string)($u['name'] ?? $u['username'])),
            $role,
            !empty($u['studentId']) ? (string)$u['studentId'] : null,
            !empty($u['classId']) ? (string)$u['classId'] : null,
            $lockedFlag,
            $allowed,
        ]);
    }
}

function sksdMysqlInsertClasses(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `classes` (`id`, `name`, `grade_level`, `homeroom_teacher`, `academic_year`, `capacity`)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $c) {
        if (!is_array($c) || empty($c['id']) || empty($c['name'])) continue;
        $stmt->execute([
            (string)$c['id'],
            (string)$c['name'],
            (string)($c['gradeLevel'] ?? 'Kelas X'),
            (string)($c['homeroomTeacher'] ?? ''),
            (string)($c['academicYear'] ?? '2026/2027'),
            max(1, (int)($c['capacity'] ?? 32)),
        ]);
    }
}

function sksdMysqlInsertHomeroomTeachers(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `homeroom_teachers` (`id`, `nip`, `name`, `subject_specialty`, `phone`, `email`, `class_id`, `status`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $wk) {
        if (!is_array($wk) || empty($wk['id']) || empty($wk['name'])) continue;
        $stmt->execute([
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
}

function sksdMysqlInsertStudents(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $s) {
        if (!is_array($s) || empty($s['id']) || empty($s['name'])) continue;
        $stmt->execute([
            (string)$s['id'],
            (string)($s['nis'] ?? ''),
            (string)($s['nisn'] ?? ''),
            (string)$s['name'],
            (string)($s['classId'] ?? ''),
            ($s['gender'] ?? 'L') === 'P' ? 'P' : 'L',
            (string)($s['parentPhone'] ?? '-'),
            in_array($s['status'] ?? 'Aktif', ['Aktif', 'Pindah', 'Lulus'], true) ? (string)$s['status'] : 'Aktif',
        ]);
    }
}

function sksdMysqlInsertSubjects(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `subject_items` (`id`, `code`, `name`, `subject_group`, `kkm`, `hours_per_week`, `teacher_name`, `status`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $sub) {
        if (!is_array($sub) || empty($sub['id']) || empty($sub['name'])) continue;
        $stmt->execute([
            (string)$sub['id'],
            (string)($sub['code'] ?? 'MP-01'),
            (string)$sub['name'],
            (string)($sub['group'] ?? 'Umum'),
            max(0, min(100, (int)($sub['kkm'] ?? 75))),
            max(1, min(20, (int)($sub['hoursPerWeek'] ?? 2))),
            (string)($sub['teacherName'] ?? 'Guru Mata Pelajaran'),
            ($sub['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif',
        ]);
    }
}

function sksdMysqlInsertAbsences(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `absences` (`id`, `date`, `class_id`, `student_id`, `status`, `note`, `created_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $a) {
        if (!is_array($a) || empty($a['id'])) continue;
        $stmt->execute([
            (string)$a['id'],
            (string)($a['date'] ?? todayIso()),
            (string)($a['classId'] ?? ''),
            (string)($a['studentId'] ?? ''),
            (string)($a['status'] ?? 'Sakit'),
            (string)($a['note'] ?? ''),
            sksdToMysqlDatetime($a['createdAt'] ?? null),
        ]);
    }
}

function sksdMysqlInsertFullAttendance(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `full_attendance` (`id`, `date`, `class_id`, `total_students`, `note`, `recorded_by`, `created_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $f) {
        if (!is_array($f) || empty($f['id'])) continue;
        $stmt->execute([
            (string)$f['id'],
            (string)($f['date'] ?? todayIso()),
            (string)($f['classId'] ?? ''),
            (int)($f['totalStudents'] ?? 0),
            (string)($f['note'] ?? ''),
            (string)($f['recordedBy'] ?? 'Guru Piket'),
            sksdToMysqlDatetime($f['createdAt'] ?? null),
        ]);
    }
}

function sksdMysqlInsertTruancies(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    if (!$pdo->inTransaction()) {
        ensureMysqlTruanciesTable($pdo);
    }
    $stmt = $pdo->prepare(
        'REPLACE INTO `truancies` (`id`, `date`, `class_id`, `student_id`, `hour_slot`, `subject`, `note`, `recorded_by`, `created_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $t) {
        if (!is_array($t) || empty($t['id'])) continue;
        $stmt->execute([
            (string)$t['id'],
            (string)($t['date'] ?? todayIso()),
            (string)($t['classId'] ?? ''),
            (string)($t['studentId'] ?? ''),
            (string)($t['hourSlot'] ?? ''),
            (string)($t['subject'] ?? ''),
            (string)($t['note'] ?? ''),
            (string)($t['recordedBy'] ?? 'Guru Piket'),
            sksdToMysqlDatetime($t['createdAt'] ?? null),
        ]);
    }
}

function sksdMysqlInsertGrades(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `grades` (`id`, `student_id`, `class_id`, `subject`, `tugas_json`, `ph_json`, `sts`, `sas`, `karakter_json`, `updated_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $g) {
        if (!is_array($g)) continue;
        $gid = trim((string)($g['id'] ?? ''));
        if ($gid === '' && (!empty($g['classId']) || !empty($g['studentId']))) {
            $gid = (string)($g['classId'] ?? '') . '__' . (string)($g['subject'] ?? '') . '__' . (string)($g['studentId'] ?? '');
        }
        if ($gid === '') continue;
        $stmt->execute([
            $gid,
            (string)($g['studentId'] ?? ''),
            (string)($g['classId'] ?? ''),
            (string)($g['subject'] ?? ''),
            json_encode(is_array($g['tugas'] ?? null) ? $g['tugas'] : array_fill(0, 7, null)),
            json_encode(is_array($g['ph'] ?? null) ? $g['ph'] : array_fill(0, 6, null)),
            isset($g['sts']) && $g['sts'] !== null ? (int)$g['sts'] : null,
            isset($g['sas']) && $g['sas'] !== null ? (int)$g['sas'] : null,
            json_encode(is_array($g['karakter'] ?? null) ? $g['karakter'] : [null, null, null]),
            sksdToMysqlDatetime($g['updatedAt'] ?? null),
        ]);
    }
}

function sksdMysqlInsertKatrol(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `katrol_configs` (`id`, `class_id`, `subject`, `sts_min`, `sts_max`, `sas_min`, `sas_max`, `scale_base`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $k) {
        if (!is_array($k)) continue;
        $kid = trim((string)($k['id'] ?? ''));
        if ($kid === '' && (!empty($k['classId']) || !empty($k['subject']))) {
            $kid = (string)($k['classId'] ?? '') . '__' . (string)($k['subject'] ?? '');
        }
        if ($kid === '') continue;
        $scaleRaw = (string)($k['scaleBase'] ?? 'class');
        $scaleBase = $scaleRaw === 'global' ? 'global' : ($scaleRaw === 'hundred' ? 'hundred' : 'class');
        $stmt->execute([
            $kid,
            (string)($k['classId'] ?? ''),
            (string)($k['subject'] ?? ''),
            (int)($k['stsMin'] ?? 75),
            (int)($k['stsMax'] ?? 95),
            (int)($k['sasMin'] ?? 75),
            (int)($k['sasMax'] ?? 96),
            $scaleBase,
        ]);
    }
}

function sksdMysqlInsertMaterials(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $hasTargetCol = false;
    $maxClassIdLen = 64;
    try {
        $cStmt = $pdo->query("SHOW COLUMNS FROM `materials`");
        if ($cStmt) {
            while ($col = $cStmt->fetch(PDO::FETCH_ASSOC)) {
                $f = (string)($col['Field'] ?? '');
                if ($f === 'target_class_ids') {
                    $hasTargetCol = true;
                } elseif ($f === 'class_id') {
                    $t = (string)($col['Type'] ?? '');
                    if (preg_match('/varchar\((\d+)\)/i', $t, $match)) {
                        $maxClassIdLen = max(32, (int)$match[1]);
                    }
                }
            }
            $cStmt->closeCursor();
        }
    } catch (Throwable $e) {
        // Fallback aman
    }
    $stmt = $hasTargetCol
        ? $pdo->prepare(
            'REPLACE INTO `materials` (`id`, `title`, `subject`, `class_id`, `target_class_ids`, `type`, `summary`, `content`, `resource_url`, `cover_image`, `author_name`, `published_at`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )
        : $pdo->prepare(
            'REPLACE INTO `materials` (`id`, `title`, `subject`, `class_id`, `type`, `summary`, `content`, `resource_url`, `cover_image`, `author_name`, `published_at`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
    foreach ($rows as $m) {
        if (!is_array($m) || empty($m['id'])) continue;
        $cover = normalizeMediaUrl((string)($m['coverImage'] ?? ''));
        $targetIds = normalizeMaterialTargetIds($m['classIds'] ?? null, $m['classId'] ?? 'ALL');
        $joined = implode(',', $targetIds);
        $dbClassId = strlen($joined) <= $maxClassIdLen ? $joined : $targetIds[0];
        $targetJson = json_encode($targetIds, JSON_UNESCAPED_UNICODE);
        if ($hasTargetCol) {
            $stmt->execute([
                (string)$m['id'],
                (string)($m['title'] ?? ''),
                (string)($m['subject'] ?? ''),
                $dbClassId,
                $targetJson,
                (string)($m['type'] ?? 'Modul'),
                (string)($m['summary'] ?? ''),
                (string)($m['content'] ?? ''),
                (string)($m['resourceUrl'] ?? ''),
                $cover !== '' ? $cover : null,
                (string)($m['authorName'] ?? 'Guru Mata Pelajaran'),
                (string)($m['publishedAt'] ?? todayIso()),
            ]);
        } else {
            $stmt->execute([
                (string)$m['id'],
                (string)($m['title'] ?? ''),
                (string)($m['subject'] ?? ''),
                $dbClassId,
                (string)($m['type'] ?? 'Modul'),
                (string)($m['summary'] ?? ''),
                (string)($m['content'] ?? ''),
                (string)($m['resourceUrl'] ?? ''),
                $cover !== '' ? $cover : null,
                (string)($m['authorName'] ?? 'Guru Mata Pelajaran'),
                (string)($m['publishedAt'] ?? todayIso()),
            ]);
        }
    }
}

function sksdMysqlInsertCurhat(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `curhat_entries` (`id`, `student_name`, `is_anonymous`, `class_id`, `category`, `mood`, `message`, `status`, `teacher_reply`, `replied_at`, `created_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $c) {
        if (!is_array($c) || empty($c['id'])) continue;
        $stmt->execute([
            (string)$c['id'],
            (string)($c['studentName'] ?? 'Siswa'),
            !empty($c['isAnonymous']) ? 1 : 0,
            (string)($c['classId'] ?? ''),
            (string)($c['category'] ?? 'Lainnya'),
            (string)($c['mood'] ?? 'Berharap'),
            (string)($c['message'] ?? ''),
            (string)($c['status'] ?? 'Menunggu'),
            (string)($c['teacherReply'] ?? ''),
            (string)($c['repliedAt'] ?? ''),
            (string)($c['createdAt'] ?? todayIso()),
        ]);
    }
}

function sksdMysqlInsertViolationRules(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `violation_rules` (`id`, `code`, `name`, `category`, `points`, `sanction_guide`)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $r) {
        if (!is_array($r) || empty($r['id'])) continue;
        $stmt->execute([
            (string)$r['id'],
            (string)($r['code'] ?? 'P-01'),
            (string)($r['name'] ?? ''),
            (string)($r['category'] ?? 'Ringan'),
            (int)($r['points'] ?? 5),
            (string)($r['sanctionGuide'] ?? ''),
        ]);
    }
}

function sksdSanitizeDisciplineAttachments($raw): array
{
    if (!is_array($raw)) {
        return [];
    }
    $seen = [];
    $out = [];
    foreach ($raw as $item) {
        if (!is_array($item)) continue;
        $name = trim((string)($item['name'] ?? ''));
        $driveFileId = trim((string)($item['driveFileId'] ?? ''));
        $driveUrl = trim((string)($item['driveUrl'] ?? ''));
        if ($name === '' || ($driveUrl === '' && $driveFileId === '')) continue;
        $id = trim((string)($item['id'] ?? $driveFileId));
        $dedupeKey = $driveFileId !== '' ? $driveFileId : ($id !== '' ? $id : $driveUrl);
        if (isset($seen[$dedupeKey])) continue;
        $seen[$dedupeKey] = true;
        $out[] = [
            'id' => $id !== '' ? $id : ('att-' . time() . '-' . (count($out) + 1)),
            'name' => mb_substr($name, 0, 200),
            'mimeType' => mb_substr(trim((string)($item['mimeType'] ?? 'application/octet-stream')), 0, 120),
            'size' => max(0, (int)($item['size'] ?? 0)),
            'driveFileId' => $driveFileId,
            'driveUrl' => $driveUrl !== '' ? $driveUrl : ('https://drive.google.com/file/d/' . $driveFileId . '/view'),
            'folderId' => trim((string)($item['folderId'] ?? SchoolRepository::DEFAULT_EVIDENCE_FOLDER_ID)),
            'uploadedAt' => trim((string)($item['uploadedAt'] ?? date(DATE_ATOM))),
        ];
    }
    return $out;
}

function sksdMysqlInsertDisciplineRecords(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `discipline_records` (`id`, `date`, `class_id`, `student_id`, `rule_id`, `violation_name`, `category`, `points`, `description`, `reported_by`, `follow_up_status`, `follow_up_action`, `follow_up_date`, `follow_up_by`, `follow_up_attachments`, `created_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $d) {
        if (!is_array($d) || empty($d['id'])) continue;
        $atts = sksdSanitizeDisciplineAttachments($d['followUpAttachments'] ?? []);
        $stmt->execute([
            (string)$d['id'],
            (string)($d['date'] ?? todayIso()),
            (string)($d['classId'] ?? ''),
            (string)($d['studentId'] ?? ''),
            (string)($d['ruleId'] ?? ''),
            (string)($d['violationName'] ?? ''),
            (string)($d['category'] ?? 'Ringan'),
            (int)($d['points'] ?? 0),
            (string)($d['description'] ?? ''),
            (string)($d['reportedBy'] ?? 'Guru Piket'),
            (string)($d['followUpStatus'] ?? 'Belum Ditindak'),
            (string)($d['followUpAction'] ?? ''),
            (string)($d['followUpDate'] ?? ''),
            (string)($d['followUpBy'] ?? ''),
            json_encode($atts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            sksdToMysqlDatetime($d['createdAt'] ?? null),
        ]);
    }
}

function sksdMysqlInsertStsScores(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $ss) {
        if (!is_array($ss)) continue;
        $year = (string)($ss['academicYear'] ?? '2026/2027');
        $semester = (string)($ss['semester'] ?? 'Semester 1 (Ganjil)');
        $ssid = trim((string)($ss['id'] ?? ''));
        if ($ssid === '' && !empty($ss['classId']) && !empty($ss['studentId'])) {
            $ssid = (string)$ss['classId'] . '__' . $year . '__' . $semester . '__' . (string)($ss['subject'] ?? '') . '__' . (string)$ss['studentId'];
        }
        if ($ssid === '') continue;
        $stmt->execute([
            $ssid,
            (string)($ss['studentId'] ?? ''),
            (string)($ss['classId'] ?? ''),
            $year,
            $semester,
            (string)($ss['subject'] ?? ''),
            isset($ss['tp1']) && $ss['tp1'] !== null ? (int)$ss['tp1'] : null,
            isset($ss['tp2']) && $ss['tp2'] !== null ? (int)$ss['tp2'] : null,
            isset($ss['tp3']) && $ss['tp3'] !== null ? (int)$ss['tp3'] : null,
            (int)($ss['kkm'] ?? 75),
            isset($ss['score']) && $ss['score'] !== null ? (int)$ss['score'] : null,
            (string)($ss['competencyNote'] ?? ''),
            sksdToMysqlDatetime($ss['updatedAt'] ?? null),
        ]);
    }
}

function sksdMysqlInsertStsAttendance(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `sts_attendance` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `sakit`, `izin`, `alpha`, `homeroom_note`, `updated_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $sa) {
        if (!is_array($sa)) continue;
        $year = (string)($sa['academicYear'] ?? '2026/2027');
        $semester = (string)($sa['semester'] ?? 'Semester 1 (Ganjil)');
        $said = trim((string)($sa['id'] ?? ''));
        if ($said === '' && !empty($sa['classId']) && !empty($sa['studentId'])) {
            $said = (string)$sa['classId'] . '__' . $year . '__' . $semester . '__' . (string)$sa['studentId'];
        }
        if ($said === '') continue;
        $stmt->execute([
            $said,
            (string)($sa['studentId'] ?? ''),
            (string)($sa['classId'] ?? ''),
            $year,
            $semester,
            (int)($sa['sakit'] ?? 0),
            (int)($sa['izin'] ?? 0),
            (int)($sa['alpha'] ?? 0),
            (string)($sa['homeroomNote'] ?? ''),
            sksdToMysqlDatetime($sa['updatedAt'] ?? null),
        ]);
    }
}

function sksdMysqlInsertTkaScores(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    if (!$pdo->inTransaction()) {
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
    }
    $stmt = $pdo->prepare(
        'REPLACE INTO `tka_scores` (`id`, `student_id`, `class_id`, `subjects_json`, `tka_mat`, `tka_bin`, `custom_scores_json`, `updated_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $ts) {
        if (!is_array($ts)) continue;
        $tsid = trim((string)($ts['id'] ?? ''));
        if ($tsid === '' && !empty($ts['classId']) && !empty($ts['studentId'])) {
            $tsid = (string)$ts['classId'] . '__' . (string)$ts['studentId'];
        }
        if ($tsid === '') continue;
        $subjVal = $ts['subjects'] ?? [];
        $customVal = $ts['customScores'] ?? [];
        $stmt->execute([
            $tsid,
            (string)($ts['studentId'] ?? ''),
            (string)($ts['classId'] ?? ''),
            json_encode((is_array($subjVal) && count($subjVal) > 0) || is_object($subjVal) ? $subjVal : new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            isset($ts['tkaMat']) && $ts['tkaMat'] !== null ? (float)$ts['tkaMat'] : null,
            isset($ts['tkaBin']) && $ts['tkaBin'] !== null ? (float)$ts['tkaBin'] : null,
            json_encode((is_array($customVal) && count($customVal) > 0) || is_object($customVal) ? $customVal : new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            (string)($ts['updatedAt'] ?? date(DATE_ATOM)),
        ]);
    }
}

function sksdMysqlInsertSemesterScores(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    if (!$pdo->inTransaction()) {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `semester_scores` (
                `id` varchar(191) NOT NULL,
                `student_id` varchar(64) NOT NULL,
                `class_id` varchar(64) NOT NULL,
                `academic_year` varchar(32) NOT NULL,
                `semester` varchar(64) NOT NULL,
                `scores_json` longtext NOT NULL,
                `updated_at` varchar(64) DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }
    $stmt = $pdo->prepare(
        'REPLACE INTO `semester_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `scores_json`, `updated_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $sm) {
        if (!is_array($sm)) continue;
        $year = (string)($sm['academicYear'] ?? '2026/2027');
        $semester = (($sm['semester'] ?? '') === 'Semester 2 (Genap)') ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)';
        $smId = trim((string)($sm['id'] ?? ''));
        if ($smId === '' && !empty($sm['classId']) && !empty($sm['studentId'])) {
            $smId = (string)$sm['classId'] . '__' . $year . '__' . $semester . '__' . (string)$sm['studentId'];
        }
        if ($smId === '') continue;
        $scoresVal = $sm['scores'] ?? [];
        $scoresJson = ((is_array($scoresVal) && count($scoresVal) > 0) || is_object($scoresVal))
            ? (json_encode($scoresVal, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}')
            : '{}';
        $stmt->execute([
            $smId,
            (string)($sm['studentId'] ?? ''),
            (string)($sm['classId'] ?? ''),
            $year,
            $semester,
            $scoresJson,
            (string)($sm['updatedAt'] ?? date(DATE_ATOM)),
        ]);
    }
}

function sksdMysqlInsertSchedules(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `schedules` (`id`, `class_id`, `day`, `time_slot`, `subject`, `teacher_name`, `room`, `note`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $s) {
        if (!is_array($s) || empty($s['id'])) continue;
        $stmt->execute([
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
}

function sksdMysqlInsertJournals(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `journals` (`id`, `date`, `class_id`, `subject`, `teacher_name`, `hour_number`, `topic`, `attendance_summary`, `notes`, `created_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $j) {
        if (!is_array($j) || empty($j['id'])) continue;
        $stmt->execute([
            (string)$j['id'],
            (string)($j['date'] ?? todayIso()),
            (string)($j['classId'] ?? ''),
            (string)($j['subject'] ?? ''),
            (string)($j['teacherName'] ?? 'Guru Pengampu'),
            (string)($j['hourNumber'] ?? 'Jam Ke 1-2'),
            (string)($j['topic'] ?? ''),
            (string)($j['attendanceSummary'] ?? 'Hadir: 30, Sakit: 0, Izin: 0, Alpha: 0'),
            (string)($j['notes'] ?? ''),
            sksdToMysqlDatetime($j['createdAt'] ?? null),
        ]);
    }
}

function sksdMysqlInsertTeachingModules(PDO $pdo, array $rows): void
{
    if (empty($rows)) return;
    $stmt = $pdo->prepare(
        'REPLACE INTO `teaching_modules` (`id`, `title`, `subject`, `grade_level`, `semester`, `allocated_hours`, `topic`, `learning_objectives`, `pancasila_dimensions`, `learning_model`, `activities`, `assessment`, `file_url`, `author_name`, `created_at`)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($rows as $m) {
        if (!is_array($m) || empty($m['id'])) continue;
        $dims = is_array($m['pancasilaDimensions'] ?? null) ? array_values(array_map('strval', $m['pancasilaDimensions'])) : [];
        $titleVal = trim((string)($m['title'] ?? '')) ?: (string)($m['subject'] ?? '');
        $stmt->execute([
            (string)$m['id'],
            $titleVal,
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
            (string)($m['createdAt'] ?? $m['updatedAt'] ?? todayIso()),
        ]);
    }
}

function sksdSqlQuote($val): string
{
    if ($val === null) {
        return 'NULL';
    }
    if (is_bool($val)) {
        return $val ? '1' : '0';
    }
    if (is_int($val) || is_float($val)) {
        return (string)$val;
    }
    $str = (string)$val;
    $escaped = str_replace(
        ['\\', "\0", "\n", "\r", "\x1a", "'"],
        ['\\\\', '\\0', '\\n', '\\r', '\\Z', "\\'"],
        $str
    );
    return "'" . $escaped . "'";
}

function sksdGenerateSqlDump(): string
{
    $state = SchoolRepository::getFullState();
    $trash = sksdListTrash(true);

    $lines = [];
    $lines[] = '-- ==========================================================================';
    $lines[] = '-- Sistem Kelas Sekolah Digital (RuangKelas) - Complete Live SQL Dump';
    $lines[] = '-- Generated dynamically on ' . date(DATE_ATOM);
    $lines[] = '-- Target: MySQL / MariaDB / phpMyAdmin (PHP 8.0+)';
    $lines[] = '-- Target Database Name: ' . (defined('DB_NAME') ? DB_NAME : 'sekolahku');
    $lines[] = '-- ==========================================================================';
    $lines[] = '';
    $lines[] = 'SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";';
    $lines[] = 'SET AUTOCOMMIT = 0;';
    $lines[] = 'START TRANSACTION;';
    $lines[] = 'SET time_zone = "+00:00";';
    $lines[] = '';
    $lines[] = '/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;';
    $lines[] = '/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;';
    $lines[] = '/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;';
    $lines[] = '/*!40101 SET NAMES utf8mb4 */;';
    $lines[] = '';
    $lines[] = 'SET FOREIGN_KEY_CHECKS = 0;';
    $lines[] = '';

    // 1. users
    $lines[] = 'DROP TABLE IF EXISTS `users`;';
    $lines[] = 'CREATE TABLE `users` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `username` varchar(64) NOT NULL,';
    $lines[] = '  `password` varchar(255) NOT NULL,';
    $lines[] = '  `name` varchar(128) NOT NULL,';
    $lines[] = '  `role` varchar(32) NOT NULL,';
    $lines[] = '  `student_id` varchar(64) DEFAULT NULL,';
    $lines[] = '  `class_id` varchar(64) DEFAULT NULL,';
    $lines[] = '  `lock_login_selection` tinyint(1) NOT NULL DEFAULT 0,';
    $lines[] = '  `allowed_menus` text DEFAULT NULL,';
    $lines[] = '  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['users'] ?? []) as $u) {
        if (!is_array($u) || empty($u['id'])) continue;
        $menus = is_array($u['allowedMenus'] ?? null)
            ? json_encode(array_values($u['allowedMenus']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;
        $lockedFlag = ((($u['role'] ?? '') === 'siswa' || (($u['role'] ?? '') === 'sekretaris' && !empty($u['classId']))) && !empty($u['lockLoginSelection'])) ? 1 : 0;
        $lines[] = 'INSERT INTO `users` (`id`, `username`, `password`, `name`, `role`, `student_id`, `class_id`, `lock_login_selection`, `allowed_menus`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$u['id']),
                sksdSqlQuote((string)($u['username'] ?? '')),
                sksdSqlQuote((string)(($u['password'] ?? '') !== '' ? $u['password'] : 'admin')),
                sksdSqlQuote((string)($u['name'] ?? '')),
                sksdSqlQuote((string)($u['role'] ?? 'guru')),
                sksdSqlQuote(!empty($u['studentId']) ? (string)$u['studentId'] : null),
                sksdSqlQuote(!empty($u['classId']) ? (string)$u['classId'] : null),
                (string)$lockedFlag,
                sksdSqlQuote($menus),
            ]) . ');';
    }
    $lines[] = '';

    // 2. classes
    $lines[] = 'DROP TABLE IF EXISTS `classes`;';
    $lines[] = 'CREATE TABLE `classes` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `name` varchar(64) NOT NULL,';
    $lines[] = '  `grade_level` varchar(32) NOT NULL,';
    $lines[] = '  `homeroom_teacher` varchar(128) DEFAULT NULL,';
    $lines[] = '  `academic_year` varchar(32) NOT NULL,';
    $lines[] = '  `capacity` int(11) NOT NULL DEFAULT 32,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['classes'] ?? []) as $c) {
        if (!is_array($c) || empty($c['id'])) continue;
        $lines[] = 'INSERT INTO `classes` (`id`, `name`, `grade_level`, `homeroom_teacher`, `academic_year`, `capacity`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$c['id']),
                sksdSqlQuote((string)($c['name'] ?? '')),
                sksdSqlQuote((string)($c['gradeLevel'] ?? 'Kelas X')),
                sksdSqlQuote((string)($c['homeroomTeacher'] ?? '')),
                sksdSqlQuote((string)($c['academicYear'] ?? '2026/2027')),
                (int)($c['capacity'] ?? 32),
            ]) . ');';
    }
    $lines[] = '';

    // 3. homeroom_teachers
    $lines[] = 'DROP TABLE IF EXISTS `homeroom_teachers`;';
    $lines[] = 'CREATE TABLE `homeroom_teachers` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `nip` varchar(64) DEFAULT NULL,';
    $lines[] = '  `name` varchar(128) NOT NULL,';
    $lines[] = '  `subject_specialty` varchar(128) DEFAULT NULL,';
    $lines[] = '  `phone` varchar(32) DEFAULT NULL,';
    $lines[] = '  `email` varchar(128) DEFAULT NULL,';
    $lines[] = '  `class_id` varchar(64) NOT NULL,';
    $lines[] = '  `status` varchar(32) NOT NULL DEFAULT \'Aktif\',';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['homeroomTeachers'] ?? []) as $t) {
        if (!is_array($t) || empty($t['id'])) continue;
        $lines[] = 'INSERT INTO `homeroom_teachers` (`id`, `nip`, `name`, `subject_specialty`, `phone`, `email`, `class_id`, `status`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$t['id']),
                sksdSqlQuote((string)($t['nip'] ?? '')),
                sksdSqlQuote((string)($t['name'] ?? '')),
                sksdSqlQuote((string)($t['subjectSpecialty'] ?? '')),
                sksdSqlQuote((string)($t['phone'] ?? '')),
                sksdSqlQuote((string)($t['email'] ?? '')),
                sksdSqlQuote((string)($t['classId'] ?? '')),
                sksdSqlQuote(($t['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif'),
            ]) . ');';
    }
    $lines[] = '';

    // 4. students
    $lines[] = 'DROP TABLE IF EXISTS `students`;';
    $lines[] = 'CREATE TABLE `students` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `nis` varchar(32) NOT NULL,';
    $lines[] = '  `nisn` varchar(32) DEFAULT NULL,';
    $lines[] = '  `name` varchar(128) NOT NULL,';
    $lines[] = '  `class_id` varchar(64) NOT NULL,';
    $lines[] = '  `gender` enum(\'L\',\'P\') NOT NULL,';
    $lines[] = '  `parent_phone` varchar(64) DEFAULT \'-\',';
    $lines[] = '  `status` varchar(32) NOT NULL DEFAULT \'Aktif\',';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['students'] ?? []) as $s) {
        if (!is_array($s) || empty($s['id'])) continue;
        $lines[] = 'INSERT INTO `students` (`id`, `nis`, `nisn`, `name`, `class_id`, `gender`, `parent_phone`, `status`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$s['id']),
                sksdSqlQuote((string)($s['nis'] ?? '')),
                sksdSqlQuote((string)($s['nisn'] ?? '')),
                sksdSqlQuote((string)($s['name'] ?? '')),
                sksdSqlQuote((string)($s['classId'] ?? '')),
                sksdSqlQuote(($s['gender'] ?? 'L') === 'P' ? 'P' : 'L'),
                sksdSqlQuote((string)($s['parentPhone'] ?? '-')),
                sksdSqlQuote((string)($s['status'] ?? 'Aktif')),
            ]) . ');';
    }
    $lines[] = '';

    // 5. subject_items
    $lines[] = 'DROP TABLE IF EXISTS `subject_items`;';
    $lines[] = 'CREATE TABLE `subject_items` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `code` varchar(32) NOT NULL,';
    $lines[] = '  `name` varchar(128) NOT NULL,';
    $lines[] = '  `subject_group` varchar(64) NOT NULL DEFAULT \'Umum\',';
    $lines[] = '  `kkm` int(11) NOT NULL DEFAULT 75,';
    $lines[] = '  `hours_per_week` int(11) NOT NULL DEFAULT 2,';
    $lines[] = '  `teacher_name` varchar(128) DEFAULT NULL,';
    $lines[] = '  `status` varchar(32) NOT NULL DEFAULT \'Aktif\',';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['subjectItems'] ?? []) as $sub) {
        if (!is_array($sub) || empty($sub['id'])) continue;
        $lines[] = 'INSERT INTO `subject_items` (`id`, `code`, `name`, `subject_group`, `kkm`, `hours_per_week`, `teacher_name`, `status`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$sub['id']),
                sksdSqlQuote((string)($sub['code'] ?? '')),
                sksdSqlQuote((string)($sub['name'] ?? '')),
                sksdSqlQuote((string)($sub['group'] ?? 'Umum')),
                (int)($sub['kkm'] ?? 75),
                (int)($sub['hoursPerWeek'] ?? 2),
                sksdSqlQuote((string)($sub['teacherName'] ?? '')),
                sksdSqlQuote(($sub['status'] ?? 'Aktif') === 'Nonaktif' ? 'Nonaktif' : 'Aktif'),
            ]) . ');';
    }
    $lines[] = '';

    // 6. grades
    $lines[] = 'DROP TABLE IF EXISTS `grades`;';
    $lines[] = 'CREATE TABLE `grades` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `student_id` varchar(64) NOT NULL,';
    $lines[] = '  `class_id` varchar(64) NOT NULL,';
    $lines[] = '  `subject` varchar(128) NOT NULL,';
    $lines[] = '  `tugas_json` text DEFAULT NULL,';
    $lines[] = '  `ph_json` text DEFAULT NULL,';
    $lines[] = '  `sts` int(11) DEFAULT NULL,';
    $lines[] = '  `sas` int(11) DEFAULT NULL,';
    $lines[] = '  `karakter_json` text DEFAULT NULL,';
    $lines[] = '  `updated_at` datetime DEFAULT NULL,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['grades'] ?? []) as $g) {
        if (!is_array($g)) continue;
        $gid = (string)($g['id'] ?? ($g['classId'] . '__' . $g['subject'] . '__' . $g['studentId']));
        $lines[] = 'INSERT INTO `grades` (`id`, `student_id`, `class_id`, `subject`, `tugas_json`, `ph_json`, `sts`, `sas`, `karakter_json`, `updated_at`) VALUES (' .
            implode(', ', [
                sksdSqlQuote($gid),
                sksdSqlQuote((string)($g['studentId'] ?? '')),
                sksdSqlQuote((string)($g['classId'] ?? '')),
                sksdSqlQuote((string)($g['subject'] ?? '')),
                sksdSqlQuote(json_encode($g['tugas'] ?? [null, null, null, null, null, null, null])),
                sksdSqlQuote(json_encode($g['ph'] ?? [null, null, null, null, null, null])),
                isset($g['sts']) && $g['sts'] !== null ? (int)$g['sts'] : 'NULL',
                isset($g['sas']) && $g['sas'] !== null ? (int)$g['sas'] : 'NULL',
                sksdSqlQuote(json_encode($g['karakter'] ?? [null, null, null])),
                sksdSqlQuote(sksdToMysqlDatetime($g['updatedAt'] ?? null)),
            ]) . ');';
    }
    $lines[] = '';

    // 7. katrol_configs
    $lines[] = 'DROP TABLE IF EXISTS `katrol_configs`;';
    $lines[] = 'CREATE TABLE `katrol_configs` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `class_id` varchar(64) NOT NULL,';
    $lines[] = '  `subject` varchar(128) NOT NULL,';
    $lines[] = '  `sts_min` int(11) NOT NULL DEFAULT 75,';
    $lines[] = '  `sts_max` int(11) NOT NULL DEFAULT 95,';
    $lines[] = '  `sas_min` int(11) NOT NULL DEFAULT 75,';
    $lines[] = '  `sas_max` int(11) NOT NULL DEFAULT 96,';
    $lines[] = '  `scale_base` varchar(32) NOT NULL DEFAULT \'class\',';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['katrolConfigs'] ?? []) as $k) {
        if (!is_array($k)) continue;
        $kid = (string)($k['id'] ?? ($k['classId'] . '__' . $k['subject']));
        $lines[] = 'INSERT INTO `katrol_configs` (`id`, `class_id`, `subject`, `sts_min`, `sts_max`, `sas_min`, `sas_max`, `scale_base`) VALUES (' .
            implode(', ', [
                sksdSqlQuote($kid),
                sksdSqlQuote((string)($k['classId'] ?? '')),
                sksdSqlQuote((string)($k['subject'] ?? '')),
                (int)($k['stsMin'] ?? 75),
                (int)($k['stsMax'] ?? 95),
                (int)($k['sasMin'] ?? 75),
                (int)($k['sasMax'] ?? 96),
                sksdSqlQuote(($k['scaleBase'] ?? 'class') === 'global' ? 'global' : (($k['scaleBase'] ?? 'class') === 'hundred' ? 'hundred' : 'class')),
            ]) . ');';
    }
    $lines[] = '';

    // 8. materials
    $lines[] = 'DROP TABLE IF EXISTS `materials`;';
    $lines[] = 'CREATE TABLE `materials` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `title` varchar(255) NOT NULL,';
    $lines[] = '  `subject` varchar(128) NOT NULL,';
    $lines[] = '  `class_id` varchar(255) NOT NULL,';
    $lines[] = '  `target_class_ids` text DEFAULT NULL,';
    $lines[] = '  `type` varchar(64) NOT NULL,';
    $lines[] = '  `summary` text DEFAULT NULL,';
    $lines[] = '  `content` longtext DEFAULT NULL,';
    $lines[] = '  `resource_url` text DEFAULT NULL,';
    $lines[] = '  `cover_image` text DEFAULT NULL,';
    $lines[] = '  `author_name` varchar(128) DEFAULT NULL,';
    $lines[] = '  `published_at` varchar(32) DEFAULT NULL,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['materials'] ?? []) as $m) {
        if (!is_array($m) || empty($m['id'])) continue;
        $cover = normalizeMediaUrl((string)($m['coverImage'] ?? ''));
        $targetIds = normalizeMaterialTargetIds($m['classIds'] ?? null, $m['classId'] ?? 'ALL');
        $joined = implode(',', $targetIds);
        $targetJson = json_encode($targetIds, JSON_UNESCAPED_UNICODE);
        $lines[] = 'INSERT INTO `materials` (`id`, `title`, `subject`, `class_id`, `target_class_ids`, `type`, `summary`, `content`, `resource_url`, `cover_image`, `author_name`, `published_at`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$m['id']),
                sksdSqlQuote((string)($m['title'] ?? '')),
                sksdSqlQuote((string)($m['subject'] ?? '')),
                sksdSqlQuote($joined),
                sksdSqlQuote($targetJson),
                sksdSqlQuote((string)($m['type'] ?? 'Modul')),
                sksdSqlQuote((string)($m['summary'] ?? '')),
                sksdSqlQuote((string)($m['content'] ?? '')),
                sksdSqlQuote((string)($m['resourceUrl'] ?? '')),
                sksdSqlQuote($cover !== '' ? $cover : null),
                sksdSqlQuote((string)($m['authorName'] ?? '')),
                sksdSqlQuote((string)($m['publishedAt'] ?? todayIso())),
            ]) . ');';
    }
    $lines[] = '';

    // 9. curhat_entries
    $lines[] = 'DROP TABLE IF EXISTS `curhat_entries`;';
    $lines[] = 'CREATE TABLE `curhat_entries` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `student_name` varchar(128) NOT NULL,';
    $lines[] = '  `is_anonymous` tinyint(1) NOT NULL DEFAULT 0,';
    $lines[] = '  `class_id` varchar(64) NOT NULL,';
    $lines[] = '  `category` varchar(64) NOT NULL,';
    $lines[] = '  `mood` varchar(64) NOT NULL,';
    $lines[] = '  `message` text NOT NULL,';
    $lines[] = '  `status` varchar(32) NOT NULL DEFAULT \'Menunggu\',';
    $lines[] = '  `teacher_reply` text DEFAULT NULL,';
    $lines[] = '  `replied_at` varchar(32) DEFAULT NULL,';
    $lines[] = '  `created_at` varchar(32) DEFAULT NULL,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['curhat'] ?? []) as $c) {
        if (!is_array($c) || empty($c['id'])) continue;
        $lines[] = 'INSERT INTO `curhat_entries` (`id`, `student_name`, `is_anonymous`, `class_id`, `category`, `mood`, `message`, `status`, `teacher_reply`, `replied_at`, `created_at`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$c['id']),
                sksdSqlQuote((string)($c['studentName'] ?? 'Siswa Anonim')),
                !empty($c['isAnonymous']) ? 1 : 0,
                sksdSqlQuote((string)($c['classId'] ?? '')),
                sksdSqlQuote((string)($c['category'] ?? 'Lainnya')),
                sksdSqlQuote((string)($c['mood'] ?? 'Netral')),
                sksdSqlQuote((string)($c['message'] ?? '')),
                sksdSqlQuote((string)($c['status'] ?? 'Menunggu')),
                sksdSqlQuote((string)($c['teacherReply'] ?? '')),
                sksdSqlQuote((string)($c['repliedAt'] ?? '')),
                sksdSqlQuote((string)($c['createdAt'] ?? todayIso())),
            ]) . ');';
    }
    $lines[] = '';

    // 10. violation_rules
    $lines[] = 'DROP TABLE IF EXISTS `violation_rules`;';
    $lines[] = 'CREATE TABLE `violation_rules` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `code` varchar(32) NOT NULL,';
    $lines[] = '  `name` varchar(255) NOT NULL,';
    $lines[] = '  `category` varchar(32) NOT NULL,';
    $lines[] = '  `points` int(11) NOT NULL,';
    $lines[] = '  `sanction_guide` text DEFAULT NULL,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['violationRules'] ?? []) as $r) {
        if (!is_array($r) || empty($r['id'])) continue;
        $lines[] = 'INSERT INTO `violation_rules` (`id`, `code`, `name`, `category`, `points`, `sanction_guide`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$r['id']),
                sksdSqlQuote((string)($r['code'] ?? '')),
                sksdSqlQuote((string)($r['name'] ?? '')),
                sksdSqlQuote((string)($r['category'] ?? 'Ringan')),
                (int)($r['points'] ?? 5),
                sksdSqlQuote((string)($r['sanctionGuide'] ?? '')),
            ]) . ');';
    }
    $lines[] = '';

    // 11. discipline_records
    $lines[] = 'DROP TABLE IF EXISTS `discipline_records`;';
    $lines[] = 'CREATE TABLE `discipline_records` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `date` varchar(32) NOT NULL,';
    $lines[] = '  `class_id` varchar(64) NOT NULL,';
    $lines[] = '  `student_id` varchar(64) NOT NULL,';
    $lines[] = '  `rule_id` varchar(64) DEFAULT NULL,';
    $lines[] = '  `violation_name` varchar(255) NOT NULL,';
    $lines[] = '  `category` varchar(32) NOT NULL,';
    $lines[] = '  `points` int(11) NOT NULL,';
    $lines[] = '  `description` text DEFAULT NULL,';
    $lines[] = '  `reported_by` varchar(128) DEFAULT NULL,';
    $lines[] = '  `follow_up_status` varchar(64) NOT NULL DEFAULT \'Belum Ditindak\',';
    $lines[] = '  `follow_up_action` text DEFAULT NULL,';
    $lines[] = '  `follow_up_date` varchar(32) DEFAULT NULL,';
    $lines[] = '  `follow_up_by` varchar(128) DEFAULT NULL,';
    $lines[] = '  `follow_up_attachments` longtext DEFAULT NULL,';
    $lines[] = '  `created_at` datetime DEFAULT NULL,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['disciplineRecords'] ?? []) as $d) {
        if (!is_array($d) || empty($d['id'])) continue;
        $attJson = json_encode(sksdSanitizeDisciplineAttachments($d['followUpAttachments'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $lines[] = 'INSERT INTO `discipline_records` (`id`, `date`, `class_id`, `student_id`, `rule_id`, `violation_name`, `category`, `points`, `description`, `reported_by`, `follow_up_status`, `follow_up_action`, `follow_up_date`, `follow_up_by`, `follow_up_attachments`, `created_at`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$d['id']),
                sksdSqlQuote((string)($d['date'] ?? todayIso())),
                sksdSqlQuote((string)($d['classId'] ?? '')),
                sksdSqlQuote((string)($d['studentId'] ?? '')),
                sksdSqlQuote((string)($d['ruleId'] ?? '')),
                sksdSqlQuote((string)($d['violationName'] ?? '')),
                sksdSqlQuote((string)($d['category'] ?? 'Ringan')),
                (int)($d['points'] ?? 5),
                sksdSqlQuote((string)($d['description'] ?? '')),
                sksdSqlQuote((string)($d['reportedBy'] ?? '')),
                sksdSqlQuote((string)($d['followUpStatus'] ?? 'Belum Ditindak')),
                sksdSqlQuote((string)($d['followUpAction'] ?? '')),
                sksdSqlQuote((string)($d['followUpDate'] ?? '')),
                sksdSqlQuote((string)($d['followUpBy'] ?? '')),
                sksdSqlQuote($attJson !== false ? $attJson : '[]'),
                sksdSqlQuote(sksdToMysqlDatetime($d['createdAt'] ?? null)),
            ]) . ');';
    }
    $lines[] = '';

    // 12. absences
    $lines[] = 'DROP TABLE IF EXISTS `absences`;';
    $lines[] = 'CREATE TABLE `absences` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `date` varchar(32) NOT NULL,';
    $lines[] = '  `class_id` varchar(64) NOT NULL,';
    $lines[] = '  `student_id` varchar(64) NOT NULL,';
    $lines[] = '  `status` varchar(32) NOT NULL,';
    $lines[] = '  `note` text DEFAULT NULL,';
    $lines[] = '  `created_at` datetime DEFAULT NULL,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['absences'] ?? []) as $a) {
        if (!is_array($a) || empty($a['id'])) continue;
        $lines[] = 'INSERT INTO `absences` (`id`, `date`, `class_id`, `student_id`, `status`, `note`, `created_at`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$a['id']),
                sksdSqlQuote((string)($a['date'] ?? todayIso())),
                sksdSqlQuote((string)($a['classId'] ?? '')),
                sksdSqlQuote((string)($a['studentId'] ?? '')),
                sksdSqlQuote((string)($a['status'] ?? 'Sakit')),
                sksdSqlQuote((string)($a['note'] ?? '')),
                sksdSqlQuote(sksdToMysqlDatetime($a['createdAt'] ?? null)),
            ]) . ');';
    }
    $lines[] = '';

    // 13. full_attendance
    $lines[] = 'DROP TABLE IF EXISTS `full_attendance`;';
    $lines[] = 'CREATE TABLE `full_attendance` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `date` varchar(32) NOT NULL,';
    $lines[] = '  `class_id` varchar(64) NOT NULL,';
    $lines[] = '  `total_students` int(11) NOT NULL,';
    $lines[] = '  `note` text DEFAULT NULL,';
    $lines[] = '  `recorded_by` varchar(128) DEFAULT NULL,';
    $lines[] = '  `created_at` datetime DEFAULT NULL,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['fullAttendance'] ?? []) as $fa) {
        if (!is_array($fa) || empty($fa['id'])) continue;
        $lines[] = 'INSERT INTO `full_attendance` (`id`, `date`, `class_id`, `total_students`, `note`, `recorded_by`, `created_at`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$fa['id']),
                sksdSqlQuote((string)($fa['date'] ?? todayIso())),
                sksdSqlQuote((string)($fa['classId'] ?? '')),
                (int)($fa['totalStudents'] ?? 0),
                sksdSqlQuote((string)($fa['note'] ?? '')),
                sksdSqlQuote((string)($fa['recordedBy'] ?? '')),
                sksdSqlQuote(sksdToMysqlDatetime($fa['createdAt'] ?? null)),
            ]) . ');';
    }
    $lines[] = '';

    // 13b. truancies
    $lines[] = 'DROP TABLE IF EXISTS `truancies`;';
    $lines[] = 'CREATE TABLE `truancies` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `date` varchar(32) NOT NULL,';
    $lines[] = '  `class_id` varchar(64) NOT NULL,';
    $lines[] = '  `student_id` varchar(64) NOT NULL,';
    $lines[] = '  `hour_slot` varchar(64) NOT NULL,';
    $lines[] = '  `subject` varchar(128) DEFAULT NULL,';
    $lines[] = '  `note` text DEFAULT NULL,';
    $lines[] = '  `recorded_by` varchar(128) DEFAULT NULL,';
    $lines[] = '  `created_at` datetime DEFAULT NULL,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['truancies'] ?? []) as $t) {
        if (!is_array($t) || empty($t['id'])) continue;
        $lines[] = 'INSERT INTO `truancies` (`id`, `date`, `class_id`, `student_id`, `hour_slot`, `subject`, `note`, `recorded_by`, `created_at`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$t['id']),
                sksdSqlQuote((string)($t['date'] ?? todayIso())),
                sksdSqlQuote((string)($t['classId'] ?? '')),
                sksdSqlQuote((string)($t['studentId'] ?? '')),
                sksdSqlQuote((string)($t['hourSlot'] ?? '')),
                sksdSqlQuote((string)($t['subject'] ?? '')),
                sksdSqlQuote((string)($t['note'] ?? '')),
                sksdSqlQuote((string)($t['recordedBy'] ?? '')),
                sksdSqlQuote(sksdToMysqlDatetime($t['createdAt'] ?? null)),
            ]) . ');';
    }
    $lines[] = '';

    // 14. sts_scores
    $lines[] = 'DROP TABLE IF EXISTS `sts_scores`;';
    $lines[] = 'CREATE TABLE `sts_scores` (';
    $lines[] = '  `id` varchar(191) NOT NULL,';
    $lines[] = '  `student_id` varchar(64) NOT NULL,';
    $lines[] = '  `class_id` varchar(64) NOT NULL,';
    $lines[] = '  `academic_year` varchar(32) NOT NULL,';
    $lines[] = '  `semester` varchar(64) NOT NULL,';
    $lines[] = '  `subject` varchar(191) NOT NULL,';
    $lines[] = '  `tp1` int(11) DEFAULT NULL,';
    $lines[] = '  `tp2` int(11) DEFAULT NULL,';
    $lines[] = '  `tp3` int(11) DEFAULT NULL,';
    $lines[] = '  `kkm` int(11) NOT NULL DEFAULT 75,';
    $lines[] = '  `score` int(11) DEFAULT NULL,';
    $lines[] = '  `competency_note` text DEFAULT NULL,';
    $lines[] = '  `updated_at` datetime DEFAULT NULL,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['stsScores'] ?? []) as $ss) {
        if (!is_array($ss)) continue;
        $ssid = (string)($ss['id'] ?? (($ss['classId'] ?? '') . '__' . ($ss['academicYear'] ?? '2026/2027') . '__' . ($ss['semester'] ?? 'Semester 1 (Ganjil)') . '__' . ($ss['subject'] ?? '') . '__' . ($ss['studentId'] ?? '')));
        $lines[] = 'INSERT INTO `sts_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `subject`, `tp1`, `tp2`, `tp3`, `kkm`, `score`, `competency_note`, `updated_at`) VALUES (' .
            implode(', ', [
                sksdSqlQuote($ssid),
                sksdSqlQuote((string)($ss['studentId'] ?? '')),
                sksdSqlQuote((string)($ss['classId'] ?? '')),
                sksdSqlQuote((string)($ss['academicYear'] ?? '2026/2027')),
                sksdSqlQuote((string)($ss['semester'] ?? 'Semester 1 (Ganjil)')),
                sksdSqlQuote((string)($ss['subject'] ?? '')),
                isset($ss['tp1']) && $ss['tp1'] !== null ? (int)$ss['tp1'] : 'NULL',
                isset($ss['tp2']) && $ss['tp2'] !== null ? (int)$ss['tp2'] : 'NULL',
                isset($ss['tp3']) && $ss['tp3'] !== null ? (int)$ss['tp3'] : 'NULL',
                (int)($ss['kkm'] ?? 75),
                isset($ss['score']) && $ss['score'] !== null ? (int)$ss['score'] : 'NULL',
                sksdSqlQuote((string)($ss['competencyNote'] ?? '')),
                sksdSqlQuote(sksdToMysqlDatetime($ss['updatedAt'] ?? null)),
            ]) . ');';
    }
    $lines[] = '';

    // 15. sts_attendance
    $lines[] = 'DROP TABLE IF EXISTS `sts_attendance`;';
    $lines[] = 'CREATE TABLE `sts_attendance` (';
    $lines[] = '  `id` varchar(191) NOT NULL,';
    $lines[] = '  `student_id` varchar(64) NOT NULL,';
    $lines[] = '  `class_id` varchar(64) NOT NULL,';
    $lines[] = '  `academic_year` varchar(32) NOT NULL,';
    $lines[] = '  `semester` varchar(64) NOT NULL,';
    $lines[] = '  `sakit` int(11) NOT NULL DEFAULT 0,';
    $lines[] = '  `izin` int(11) NOT NULL DEFAULT 0,';
    $lines[] = '  `alpha` int(11) NOT NULL DEFAULT 0,';
    $lines[] = '  `homeroom_note` text DEFAULT NULL,';
    $lines[] = '  `updated_at` datetime DEFAULT NULL,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['stsAttendance'] ?? []) as $sa) {
        if (!is_array($sa)) continue;
        $said = (string)($sa['id'] ?? (($sa['classId'] ?? '') . '__' . ($sa['academicYear'] ?? '2026/2027') . '__' . ($sa['semester'] ?? 'Semester 1 (Ganjil)') . '__' . ($sa['studentId'] ?? '')));
        $lines[] = 'INSERT INTO `sts_attendance` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `sakit`, `izin`, `alpha`, `homeroom_note`, `updated_at`) VALUES (' .
            implode(', ', [
                sksdSqlQuote($said),
                sksdSqlQuote((string)($sa['studentId'] ?? '')),
                sksdSqlQuote((string)($sa['classId'] ?? '')),
                sksdSqlQuote((string)($sa['academicYear'] ?? '2026/2027')),
                sksdSqlQuote((string)($sa['semester'] ?? 'Semester 1 (Ganjil)')),
                (int)($sa['sakit'] ?? 0),
                (int)($sa['izin'] ?? 0),
                (int)($sa['alpha'] ?? 0),
                sksdSqlQuote((string)($sa['homeroomNote'] ?? '')),
                sksdSqlQuote(sksdToMysqlDatetime($sa['updatedAt'] ?? null)),
            ]) . ');';
    }
    $lines[] = '';

    // 15b. tka_scores
    $lines[] = 'DROP TABLE IF EXISTS `tka_scores`;';
    $lines[] = 'CREATE TABLE `tka_scores` (';
    $lines[] = '  `id` varchar(128) NOT NULL,';
    $lines[] = '  `student_id` varchar(64) NOT NULL,';
    $lines[] = '  `class_id` varchar(64) NOT NULL,';
    $lines[] = '  `subjects_json` longtext NOT NULL,';
    $lines[] = '  `tka_mat` decimal(6,2) DEFAULT NULL,';
    $lines[] = '  `tka_bin` decimal(6,2) DEFAULT NULL,';
    $lines[] = '  `custom_scores_json` longtext DEFAULT NULL,';
    $lines[] = '  `updated_at` varchar(64) DEFAULT NULL,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['tkaScores'] ?? []) as $ts) {
        if (!is_array($ts)) continue;
        $tsid = (string)($ts['id'] ?? (($ts['classId'] ?? '') . '__' . ($ts['studentId'] ?? '')));
        if ($tsid === '__' || $tsid === '') continue;
        $subjVal = $ts['subjects'] ?? [];
        $customVal = $ts['customScores'] ?? [];
        $lines[] = 'INSERT INTO `tka_scores` (`id`, `student_id`, `class_id`, `subjects_json`, `tka_mat`, `tka_bin`, `custom_scores_json`, `updated_at`) VALUES (' .
            implode(', ', [
                sksdSqlQuote($tsid),
                sksdSqlQuote((string)($ts['studentId'] ?? '')),
                sksdSqlQuote((string)($ts['classId'] ?? '')),
                sksdSqlQuote(json_encode((is_array($subjVal) && count($subjVal) > 0) || is_object($subjVal) ? $subjVal : new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}'),
                isset($ts['tkaMat']) && $ts['tkaMat'] !== null ? (float)$ts['tkaMat'] : 'NULL',
                isset($ts['tkaBin']) && $ts['tkaBin'] !== null ? (float)$ts['tkaBin'] : 'NULL',
                sksdSqlQuote(json_encode((is_array($customVal) && count($customVal) > 0) || is_object($customVal) ? $customVal : new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}'),
                sksdSqlQuote((string)($ts['updatedAt'] ?? date(DATE_ATOM))),
            ]) . ');';
    }
    $lines[] = '';

    // 15c. semester_scores
    $lines[] = 'DROP TABLE IF EXISTS `semester_scores`;';
    $lines[] = 'CREATE TABLE `semester_scores` (';
    $lines[] = '  `id` varchar(191) NOT NULL,';
    $lines[] = '  `student_id` varchar(64) NOT NULL,';
    $lines[] = '  `class_id` varchar(64) NOT NULL,';
    $lines[] = '  `academic_year` varchar(32) NOT NULL,';
    $lines[] = '  `semester` varchar(64) NOT NULL,';
    $lines[] = '  `scores_json` longtext NOT NULL,';
    $lines[] = '  `updated_at` varchar(64) DEFAULT NULL,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['semesterScores'] ?? []) as $sm) {
        if (!is_array($sm) || empty($sm['id'])) continue;
        $scoresVal = $sm['scores'] ?? [];
        $scoresJson = ((is_array($scoresVal) && count($scoresVal) > 0) || is_object($scoresVal))
            ? (json_encode($scoresVal, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}')
            : '{}';
        $lines[] = 'INSERT INTO `semester_scores` (`id`, `student_id`, `class_id`, `academic_year`, `semester`, `scores_json`, `updated_at`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$sm['id']),
                sksdSqlQuote((string)($sm['studentId'] ?? '')),
                sksdSqlQuote((string)($sm['classId'] ?? '')),
                sksdSqlQuote((string)($sm['academicYear'] ?? '2026/2027')),
                sksdSqlQuote((($sm['semester'] ?? '') === 'Semester 2 (Genap)') ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)'),
                sksdSqlQuote($scoresJson),
                sksdSqlQuote((string)($sm['updatedAt'] ?? date(DATE_ATOM))),
            ]) . ');';
    }
    $lines[] = '';

    // 16. app_settings
    $lines[] = 'DROP TABLE IF EXISTS `app_settings`;';
    $lines[] = 'CREATE TABLE `app_settings` (';
    $lines[] = '  `setting_key` varchar(128) NOT NULL,';
    $lines[] = '  `setting_value` longtext DEFAULT NULL,';
    $lines[] = '  PRIMARY KEY (`setting_key`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    if (!empty($state['stsSettings'])) {
        $normalizedStsDump = SchoolRepository::normalizeStsSettings(
            is_array($state['stsSettings']) ? $state['stsSettings'] : null
        );
        $lines[] = 'INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES (' .
            sksdSqlQuote('sts_settings') . ', ' .
            sksdSqlQuote(json_encode($normalizedStsDump, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . ');';
    }
    if (!empty($state['loginSettings'])) {
        $normalizedLoginDump = SchoolRepository::normalizeLoginSettings(
            is_array($state['loginSettings']) ? $state['loginSettings'] : null,
            (string)($state['stsSettings']['schoolName'] ?? 'SMP NEGERI 4 TULUNGAGUNG')
        );
        $lines[] = 'INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES (' .
            sksdSqlQuote('login_settings') . ', ' .
            sksdSqlQuote(json_encode($normalizedLoginDump, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . ');';
    }
    if (!empty($state['autoBackupSettings'])) {
        $lines[] = 'INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES (' .
            sksdSqlQuote('auto_backup_settings') . ', ' .
            sksdSqlQuote(json_encode($state['autoBackupSettings'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . ');';
    }
    $tkaSubjList = SchoolRepository::normalizeTkaCustomSubjects(
        is_array($state['tkaCustomSubjects'] ?? null) ? $state['tkaCustomSubjects'] : null
    );
    $lines[] = 'INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES (' .
        sksdSqlQuote('tka_custom_subjects') . ', ' .
        sksdSqlQuote(json_encode($tkaSubjList, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . ');';
    $normAyDump = SchoolRepository::normalizeAcademicYears(
        is_array($state['academicYears'] ?? null) ? $state['academicYears'] : null,
        (string)($state['activeAcademicYearId'] ?? ''),
        (string)($state['activeAcademicYear'] ?? '2026/2027'),
        (string)($state['activeSemester'] ?? 'Ganjil')
    );
    $lines[] = 'INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES (' .
        sksdSqlQuote('academic_years') . ', ' .
        sksdSqlQuote(json_encode($normAyDump['academicYears'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . ');';
    $lines[] = 'INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES (' .
        sksdSqlQuote('active_academic_year_id') . ', ' .
        sksdSqlQuote(json_encode($normAyDump['activeAcademicYearId'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . ');';
    $lines[] = 'INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES (' .
        sksdSqlQuote('active_academic_year') . ', ' .
        sksdSqlQuote(json_encode($normAyDump['activeAcademicYear'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . ');';
    $lines[] = 'INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES (' .
        sksdSqlQuote('active_semester') . ', ' .
        sksdSqlQuote(json_encode($normAyDump['activeSemester'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . ');';
    $lines[] = '';

    // 17. schedules
    $lines[] = 'DROP TABLE IF EXISTS `schedules`;';
    $lines[] = 'CREATE TABLE `schedules` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `class_id` varchar(64) NOT NULL,';
    $lines[] = '  `day` varchar(32) NOT NULL,';
    $lines[] = '  `time_slot` varchar(64) NOT NULL,';
    $lines[] = '  `subject` varchar(160) NOT NULL,';
    $lines[] = '  `teacher_name` varchar(160) DEFAULT NULL,';
    $lines[] = '  `room` varchar(100) DEFAULT NULL,';
    $lines[] = '  `note` text DEFAULT NULL,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['schedules'] ?? []) as $sch) {
        if (!is_array($sch) || empty($sch['id'])) continue;
        $lines[] = 'INSERT INTO `schedules` (`id`, `class_id`, `day`, `time_slot`, `subject`, `teacher_name`, `room`, `note`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$sch['id']),
                sksdSqlQuote((string)($sch['classId'] ?? '')),
                sksdSqlQuote((string)($sch['day'] ?? 'Senin')),
                sksdSqlQuote((string)($sch['timeSlot'] ?? '')),
                sksdSqlQuote((string)($sch['subject'] ?? '')),
                sksdSqlQuote((string)($sch['teacherName'] ?? '')),
                sksdSqlQuote((string)($sch['room'] ?? '')),
                sksdSqlQuote((string)($sch['note'] ?? '')),
            ]) . ');';
    }
    $lines[] = '';

    // 18. journals
    $lines[] = 'DROP TABLE IF EXISTS `journals`;';
    $lines[] = 'CREATE TABLE `journals` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `date` varchar(32) NOT NULL,';
    $lines[] = '  `class_id` varchar(64) NOT NULL,';
    $lines[] = '  `subject` varchar(160) NOT NULL,';
    $lines[] = '  `teacher_name` varchar(160) DEFAULT NULL,';
    $lines[] = '  `hour_number` varchar(64) DEFAULT NULL,';
    $lines[] = '  `topic` text NOT NULL,';
    $lines[] = '  `attendance_summary` text DEFAULT NULL,';
    $lines[] = '  `notes` text DEFAULT NULL,';
    $lines[] = '  `created_at` datetime DEFAULT NULL,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['journals'] ?? []) as $j) {
        if (!is_array($j) || empty($j['id'])) continue;
        $lines[] = 'INSERT INTO `journals` (`id`, `date`, `class_id`, `subject`, `teacher_name`, `hour_number`, `topic`, `attendance_summary`, `notes`, `created_at`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$j['id']),
                sksdSqlQuote((string)($j['date'] ?? todayIso())),
                sksdSqlQuote((string)($j['classId'] ?? '')),
                sksdSqlQuote((string)($j['subject'] ?? '')),
                sksdSqlQuote((string)($j['teacherName'] ?? 'Guru Pengampu')),
                sksdSqlQuote((string)($j['hourNumber'] ?? 'Jam Ke 1-2')),
                sksdSqlQuote((string)($j['topic'] ?? '')),
                sksdSqlQuote((string)($j['attendanceSummary'] ?? 'Hadir: 30, Sakit: 0, Izin: 0, Alpha: 0')),
                sksdSqlQuote((string)($j['notes'] ?? '')),
                sksdSqlQuote(sksdToMysqlDatetime($j['createdAt'] ?? null)),
            ]) . ');';
    }
    $lines[] = '';

    // 19. teaching_modules
    $lines[] = 'DROP TABLE IF EXISTS `teaching_modules`;';
    $lines[] = 'CREATE TABLE `teaching_modules` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `title` varchar(255) NOT NULL,';
    $lines[] = '  `subject` varchar(160) NOT NULL,';
    $lines[] = '  `grade_level` varchar(100) NOT NULL,';
    $lines[] = '  `semester` varchar(32) NOT NULL DEFAULT \'Genap\',';
    $lines[] = '  `allocated_hours` varchar(64) DEFAULT NULL,';
    $lines[] = '  `topic` text NOT NULL,';
    $lines[] = '  `learning_objectives` text DEFAULT NULL,';
    $lines[] = '  `pancasila_dimensions` text DEFAULT NULL,';
    $lines[] = '  `learning_model` varchar(160) DEFAULT NULL,';
    $lines[] = '  `activities` text DEFAULT NULL,';
    $lines[] = '  `assessment` text DEFAULT NULL,';
    $lines[] = '  `file_url` text DEFAULT NULL,';
    $lines[] = '  `author_name` varchar(160) DEFAULT NULL,';
    $lines[] = '  `created_at` varchar(32) DEFAULT NULL,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (($state['teachingModules'] ?? []) as $tm) {
        if (!is_array($tm) || empty($tm['id'])) continue;
        $dims = is_array($tm['pancasilaDimensions'] ?? null)
            ? json_encode(array_values(array_map('strval', $tm['pancasilaDimensions'])), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : '[]';
        $titleVal = trim((string)($tm['title'] ?? '')) ?: (string)($tm['subject'] ?? '');
        $lines[] = 'INSERT INTO `teaching_modules` (`id`, `title`, `subject`, `grade_level`, `semester`, `allocated_hours`, `topic`, `learning_objectives`, `pancasila_dimensions`, `learning_model`, `activities`, `assessment`, `file_url`, `author_name`, `created_at`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$tm['id']),
                sksdSqlQuote($titleVal),
                sksdSqlQuote((string)($tm['subject'] ?? '')),
                sksdSqlQuote((string)($tm['gradeLevel'] ?? 'Kelas X (Fase E)')),
                sksdSqlQuote(($tm['semester'] ?? 'Genap') === 'Ganjil' ? 'Ganjil' : 'Genap'),
                sksdSqlQuote((string)($tm['allocatedHours'] ?? '2 x 45 Menit')),
                sksdSqlQuote((string)($tm['topic'] ?? '')),
                sksdSqlQuote((string)($tm['learningObjectives'] ?? '')),
                sksdSqlQuote($dims),
                sksdSqlQuote((string)($tm['learningModel'] ?? 'Problem Based Learning (PBL)')),
                sksdSqlQuote((string)($tm['activities'] ?? '')),
                sksdSqlQuote((string)($tm['assessment'] ?? '')),
                sksdSqlQuote(!empty($tm['fileUrl']) ? (string)$tm['fileUrl'] : null),
                sksdSqlQuote((string)($tm['authorName'] ?? 'Guru Pengampu')),
                sksdSqlQuote((string)($tm['createdAt'] ?? $tm['updatedAt'] ?? todayIso())),
            ]) . ');';
    }
    $lines[] = '';

    // 20. deleted_archive
    $lines[] = 'DROP TABLE IF EXISTS `deleted_archive`;';
    $lines[] = 'CREATE TABLE `deleted_archive` (';
    $lines[] = '  `id` varchar(64) NOT NULL,';
    $lines[] = '  `entity_type` varchar(64) NOT NULL,';
    $lines[] = '  `category_label` varchar(64) NOT NULL,';
    $lines[] = '  `title` varchar(255) NOT NULL,';
    $lines[] = '  `detail` text DEFAULT NULL,';
    $lines[] = '  `item_count` int(11) NOT NULL DEFAULT 1,';
    $lines[] = '  `payload_json` longtext NOT NULL,';
    $lines[] = '  `deleted_by` varchar(128) DEFAULT NULL,';
    $lines[] = '  `deleted_at` varchar(64) NOT NULL,';
    $lines[] = '  PRIMARY KEY (`id`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach ($trash as $ti) {
        if (!is_array($ti) || empty($ti['id'])) continue;
        $lines[] = 'INSERT INTO `deleted_archive` (`id`, `entity_type`, `category_label`, `title`, `detail`, `item_count`, `payload_json`, `deleted_by`, `deleted_at`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)$ti['id']),
                sksdSqlQuote((string)($ti['entityType'] ?? '')),
                sksdSqlQuote((string)($ti['categoryLabel'] ?? '')),
                sksdSqlQuote((string)($ti['title'] ?? '')),
                sksdSqlQuote((string)($ti['detail'] ?? '')),
                (int)($ti['itemCount'] ?? 1),
                sksdSqlQuote(json_encode($ti['payload'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
                sksdSqlQuote((string)($ti['deletedBy'] ?? 'Admin')),
                sksdSqlQuote((string)($ti['deletedAt'] ?? date(DATE_ATOM))),
            ]) . ');';
    }
    $lines[] = '';
    // 21. online_presence
    $lines[] = 'DROP TABLE IF EXISTS `online_presence`;';
    $lines[] = 'CREATE TABLE `online_presence` (';
    $lines[] = '  `session_id` varchar(64) NOT NULL,';
    $lines[] = '  `portal` varchar(16) NOT NULL,';
    $lines[] = '  `user_id` varchar(64) NOT NULL,';
    $lines[] = '  `username` varchar(64) DEFAULT \'\',';
    $lines[] = '  `name` varchar(160) NOT NULL,';
    $lines[] = '  `role` varchar(32) NOT NULL,';
    $lines[] = '  `class_name` varchar(120) DEFAULT \'\',';
    $lines[] = '  `active_menu_label` varchar(120) DEFAULT \'\',';
    $lines[] = '  `ip_address` varchar(64) DEFAULT \'\',';
    $lines[] = '  `logged_in_at` int(11) DEFAULT NULL,';
    $lines[] = '  `last_seen` int(11) NOT NULL,';
    $lines[] = '  PRIMARY KEY (`session_id`),';
    $lines[] = '  KEY `idx_last_seen` (`last_seen`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    // 22. presence_daily_history
    $lines[] = 'DROP TABLE IF EXISTS `presence_daily_history`;';
    $lines[] = 'CREATE TABLE `presence_daily_history` (';
    $lines[] = '  `id` varchar(191) NOT NULL,';
    $lines[] = '  `history_date` varchar(16) NOT NULL,';
    $lines[] = '  `account_key` varchar(180) NOT NULL,';
    $lines[] = '  `portal` varchar(16) NOT NULL,';
    $lines[] = '  `user_id` varchar(64) DEFAULT \'\',';
    $lines[] = '  `username` varchar(64) DEFAULT \'\',';
    $lines[] = '  `name` varchar(160) NOT NULL,';
    $lines[] = '  `role` varchar(32) NOT NULL,';
    $lines[] = '  `class_name` varchar(120) DEFAULT \'\',';
    $lines[] = '  `last_menu_label` varchar(120) DEFAULT \'\',';
    $lines[] = '  `first_login_at` int(11) NOT NULL,';
    $lines[] = '  `last_seen_at` int(11) NOT NULL,';
    $lines[] = '  `last_accounted_at` int(11) NOT NULL,';
    $lines[] = '  `active_seconds` int(11) NOT NULL DEFAULT 0,';
    $lines[] = '  `login_count` int(11) NOT NULL DEFAULT 1,';
    $lines[] = '  `last_session_id` varchar(64) DEFAULT \'\',';
    $lines[] = '  PRIMARY KEY (`id`),';
    $lines[] = '  KEY `idx_history_date` (`history_date`),';
    $lines[] = '  KEY `idx_last_seen_at` (`last_seen_at`)';
    $lines[] = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';
    $lines[] = '';
    foreach (sksdListPresenceDailyHistoryRaw() as $ph) {
        $lines[] = 'INSERT INTO `presence_daily_history` (`id`, `history_date`, `account_key`, `portal`, `user_id`, `username`, `name`, `role`, `class_name`, `last_menu_label`, `first_login_at`, `last_seen_at`, `last_accounted_at`, `active_seconds`, `login_count`, `last_session_id`) VALUES (' .
            implode(', ', [
                sksdSqlQuote((string)($ph['id'] ?? '')),
                sksdSqlQuote((string)($ph['date'] ?? '')),
                sksdSqlQuote((string)($ph['accountKey'] ?? '')),
                sksdSqlQuote((string)($ph['portal'] ?? 'staff')),
                sksdSqlQuote((string)($ph['userId'] ?? '')),
                sksdSqlQuote((string)($ph['username'] ?? '')),
                sksdSqlQuote((string)($ph['name'] ?? '')),
                sksdSqlQuote((string)($ph['role'] ?? 'guru')),
                sksdSqlQuote((string)($ph['className'] ?? '')),
                sksdSqlQuote((string)($ph['lastMenuLabel'] ?? '')),
                (int)($ph['firstLoginAt'] ?? time()),
                (int)($ph['lastSeenAt'] ?? time()),
                (int)($ph['lastAccountedAt'] ?? time()),
                max(0, (int)($ph['activeSeconds'] ?? 0)),
                max(1, (int)($ph['loginCount'] ?? 1)),
                sksdSqlQuote((string)($ph['lastSessionId'] ?? '')),
            ]) . ');';
    }
    $lines[] = '';
    $lines[] = 'SET FOREIGN_KEY_CHECKS = 1;';
    $lines[] = 'COMMIT;';
    $lines[] = '';

    return implode("\n", $lines);
}

function sksdGetAutoBackupSettings(): array
{
    $st = SchoolRepository::getStateForSections(['autoBackupSettings']);
    return SchoolRepository::normalizeAutoBackupSettings(
        is_array($st['autoBackupSettings'] ?? null) ? $st['autoBackupSettings'] : null
    );
}

function sksdPersistAutoBackupSettings(array $settings): array
{
    $normalized = SchoolRepository::normalizeAutoBackupSettings($settings);
    if (Database::isJsonMode()) {
        $set = Database::readJsonShard('settings');
        $set['autoBackupSettings'] = $normalized;
        Database::writeJsonShard('settings', $set);
        return $normalized;
    }
    $pdo = Database::getConnection();
    $stmt = $pdo->prepare('REPLACE INTO `app_settings` (`setting_key`, `setting_value`) VALUES (?, ?)');
    $stmt->execute([
        'auto_backup_settings',
        json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
    return $normalized;
}

function sksdExtractDriveFolderId(string $raw): string
{
    $trimmed = trim($raw);
    if ($trimmed === '') {
        return '';
    }
    if (preg_match('#/folders/([a-zA-Z0-9_-]+)#', $trimmed, $m)) {
        return $m[1];
    }
    if (preg_match('#[?&]id=([a-zA-Z0-9_-]+)#', $trimmed, $m)) {
        return $m[1];
    }
    return $trimmed;
}

function sksdIsAppsScriptHost(string $url): bool
{
    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
    return $host === 'script.google.com'
        || substr($host, -18) === '.script.google.com'
        || substr($host, -17) === 'googleusercontent.com';
}

function sksdLooksLikeHtmlResponse(string $text): bool
{
    $t = ltrim($text);
    return (bool)preg_match('#^(<!doctype|<html)#i', $t)
        || (bool)preg_match('#<html[\s>]#i', $t)
        || (bool)preg_match('#<title>.*error#i', $t);
}

function sksdSaveAutoBackupConfig(array $body): array
{
    $current = sksdGetAutoBackupSettings();
    $defaultFolderId = SchoolRepository::DEFAULT_DRIVE_FOLDER_ID;
    $defaultEvFolderId = SchoolRepository::DEFAULT_EVIDENCE_FOLDER_ID;
    $nextUrl = array_key_exists('driveUrl', $body)
        ? trim((string)$body['driveUrl'])
        : (string)($current['driveUrl'] ?? '');
    $rawBodyFolder = array_key_exists('driveFolderId', $body)
        ? trim((string)$body['driveFolderId'])
        : '';
    $nextFolderId = $rawBodyFolder !== ''
        ? $rawBodyFolder
        : ((string)($current['driveFolderId'] ?? '') ?: $defaultFolderId);
    $urlChanged = $nextUrl !== (string)($current['driveUrl'] ?? '');
    $folderChanged = $nextFolderId !== (string)($current['driveFolderId'] ?? '');

    $nextEvUrl = array_key_exists('evidenceDriveUrl', $body)
        ? trim((string)$body['evidenceDriveUrl'])
        : (string)($current['evidenceDriveUrl'] ?? '');
    $rawEvFolder = array_key_exists('evidenceDriveFolderId', $body)
        ? trim((string)$body['evidenceDriveFolderId'])
        : '';
    $nextEvFolderId = $rawEvFolder !== ''
        ? $rawEvFolder
        : ((string)($current['evidenceDriveFolderId'] ?? '') ?: $defaultEvFolderId);

    $effectiveEvUrl = $nextEvUrl !== '' ? $nextEvUrl : $nextUrl;
    $prevEffectiveEvUrl = ((string)($current['evidenceDriveUrl'] ?? '') !== '')
        ? (string)$current['evidenceDriveUrl']
        : (string)($current['driveUrl'] ?? '');
    $evUrlChanged = $effectiveEvUrl !== $prevEffectiveEvUrl;
    $evFolderChanged = $nextEvFolderId !== ((string)($current['evidenceDriveFolderId'] ?? '') ?: $defaultEvFolderId);

    $status = ($nextUrl === '' || $urlChanged || $folderChanged)
        ? 'disconnected'
        : (string)($current['connectionStatus'] ?? 'disconnected');
    $msg = $nextUrl === ''
        ? 'Terputus Hubungan — URL Drive belum diisi.'
        : (($urlChanged || $folderChanged)
            ? 'Terputus Hubungan — Pengaturan URL/Folder Drive diperbarui, klik Uji Koneksi untuk menghubungkan.'
            : (string)($current['lastStatusMessage'] ?? ''));

    $evStatus = ($effectiveEvUrl === '' || $evUrlChanged || $evFolderChanged)
        ? 'disconnected'
        : (string)($current['evidenceConnectionStatus'] ?? 'disconnected');
    $evMsg = $effectiveEvUrl === ''
        ? 'Terputus Hubungan — URL Web App Drive belum diisi.'
        : (($evUrlChanged || $evFolderChanged)
            ? 'Pengaturan Drive bukti diperbarui, klik Uji Koneksi Drive Bukti untuk memverifikasi.'
            : (string)($current['evidenceLastStatusMessage'] ?? 'Belum diuji.'));

    return sksdPersistAutoBackupSettings([
        'enabled' => array_key_exists('enabled', $body) ? !empty($body['enabled']) : !empty($current['enabled']),
        'scheduleDay' => array_key_exists('scheduleDay', $body)
            ? (string)$body['scheduleDay']
            : (string)($current['scheduleDay'] ?? 'everyday'),
        'timerHours' => array_key_exists('timerHours', $body)
            ? (int)$body['timerHours']
            : (int)($current['timerHours'] ?? 0),
        'timerMinutes' => array_key_exists('timerMinutes', $body)
            ? (int)$body['timerMinutes']
            : (int)($current['timerMinutes'] ?? 30),
        'timerSeconds' => array_key_exists('timerSeconds', $body)
            ? (int)$body['timerSeconds']
            : (int)($current['timerSeconds'] ?? 0),
        'autoDownloadFile' => array_key_exists('autoDownloadFile', $body)
            ? !empty($body['autoDownloadFile'])
            : (bool)($current['autoDownloadFile'] ?? true),
        'driveUrl' => $nextUrl,
        'driveFolderId' => $nextFolderId,
        'connectionStatus' => $status,
        'lastStatusMessage' => $msg,
        'lastCheckedAt' => $current['lastCheckedAt'] ?? null,
        'lastBackupAt' => $current['lastBackupAt'] ?? null,
        'lastBackupFileName' => $current['lastBackupFileName'] ?? '',
        'evidenceDriveUrl' => $nextEvUrl,
        'evidenceDriveFolderId' => $nextEvFolderId,
        'evidenceConnectionStatus' => $evStatus,
        'evidenceLastStatusMessage' => $evMsg,
        'evidenceLastCheckedAt' => $current['evidenceLastCheckedAt'] ?? null,
    ]);
}

function sksdValidateDriveEndpointUrl(string $rawUrl): array
{
    $trimmed = trim($rawUrl);
    if ($trimmed === '') {
        return ['valid' => false, 'url' => '', 'reason' => 'URL Drive masih kosong. Silakan masukkan URL Drive tujuan.'];
    }
    $parts = @parse_url($trimmed);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return ['valid' => false, 'url' => $trimmed, 'reason' => 'Format URL Drive tidak valid. Awali dengan https://.'];
    }
    $scheme = strtolower((string)$parts['scheme']);
    if ($scheme !== 'https' && $scheme !== 'http') {
        return ['valid' => false, 'url' => $trimmed, 'reason' => 'URL Drive harus menggunakan protokol https:// atau http://.'];
    }
    $host = strtolower((string)$parts['host']);
    if ($host === '169.254.169.254' || $host === 'metadata.google.internal') {
        return ['valid' => false, 'url' => $trimmed, 'reason' => 'Host URL tidak diizinkan.'];
    }
    if ($host === 'drive.google.com' || $host === 'docs.google.com') {
        return [
            'valid' => false,
            'url' => $trimmed,
            'reason' => 'Tautan folder Google Drive langsung tidak menerima unggahan otomatis tanpa OAuth. Tempel link folder di kolom ID/URL Folder Drive (opsional) dan gunakan URL Web App Google Apps Script (.../exec) di kolom URL Drive Tujuan.',
        ];
    }
    if (strpos($host, 'script.google.com') !== false && preg_match('#/dev(\?|$)#i', (string)($parts['path'] ?? ''))) {
        return [
            'valid' => false,
            'url' => $trimmed,
            'reason' => 'URL berakhiran /dev hanya aktif untuk pemilik skrip saat login. Gunakan URL Web App publik berakhiran /exec dari menu Deploy -> New deployment.',
        ];
    }
    return ['valid' => true, 'url' => $trimmed];
}

function sksdHttpRequestDrive(string $url, string $method = 'GET', ?string $jsonBody = null, int $timeout = 12): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody ?? '{}');
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        }
        $body = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $effectiveUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);
        if ($body === false) {
            return ['ok' => false, 'status' => 0, 'finalUrl' => $effectiveUrl, 'error' => $err ?: 'Gagal terhubung ke URL'];
        }
        return ['ok' => ($status >= 200 && $status < 300), 'status' => $status, 'finalUrl' => $effectiveUrl, 'body' => $body];
    }

    $opts = [
        'http' => [
            'method' => $method,
            'timeout' => $timeout,
            'ignore_errors' => true,
            'follow_location' => 1,
        ],
    ];
    if ($method === 'POST') {
        $opts['http']['header'] = "Content-Type: application/json\r\n";
        $opts['http']['content'] = $jsonBody ?? '{}';
    }
    $ctx = stream_context_create($opts);
    $body = @file_get_contents($url, false, $ctx);
    $status = 0;
    $finalUrl = $url;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $hdr) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#i', $hdr, $m)) {
                $status = (int)$m[1];
            }
            if (stripos($hdr, 'Location:') === 0) {
                $finalUrl = trim(substr($hdr, 9));
            }
        }
    }
    if ($body === false && $status === 0) {
        return ['ok' => false, 'status' => 0, 'finalUrl' => $finalUrl, 'error' => 'Koneksi gagal dijangkau'];
    }
    return ['ok' => ($status >= 200 && $status < 300), 'status' => $status, 'finalUrl' => $finalUrl, 'body' => (string)$body];
}

function sksdTestDriveUrlConnection(string $rawUrl, ?string $rawFolderId = null): array
{
    $current = sksdGetAutoBackupSettings();
    $now = date(DATE_ATOM);
    $targetFolderRaw = $rawFolderId !== null ? trim($rawFolderId) : (string)($current['driveFolderId'] ?? '');
    $folderId = sksdExtractDriveFolderId($targetFolderRaw);
    $check = sksdValidateDriveEndpointUrl($rawUrl);
    if (!$check['valid']) {
        $msg = 'Terputus Hubungan — ' . $check['reason'];
        $current['driveUrl'] = trim($rawUrl);
        $current['driveFolderId'] = $targetFolderRaw;
        $current['connectionStatus'] = 'disconnected';
        $current['lastStatusMessage'] = $msg;
        $current['lastCheckedAt'] = $now;
        $saved = sksdPersistAutoBackupSettings($current);
        return ['ok' => false, 'connected' => false, 'message' => $msg, 'settings' => $saved];
    }

    $testUrl = $check['url'];
    if ($folderId !== '') {
        $sep = strpos($testUrl, '?') === false ? '?' : '&';
        $testUrl .= $sep . 'folderId=' . rawurlencode($folderId);
    }

    $res = sksdHttpRequestDrive($testUrl, 'GET', null, 12);
    $finalUrl = (string)($res['finalUrl'] ?? '');
    if (strpos($finalUrl, 'accounts.google.com') !== false) {
        $msg = 'Terputus Hubungan — Web App Apps Script masih meminta login Google. Ubah akses deployment ke "Anyone" (Siapa saja).';
        $current['driveUrl'] = $check['url'];
        $current['driveFolderId'] = $targetFolderRaw;
        $current['connectionStatus'] = 'disconnected';
        $current['lastStatusMessage'] = $msg;
        $current['lastCheckedAt'] = $now;
        $saved = sksdPersistAutoBackupSettings($current);
        return ['ok' => false, 'connected' => false, 'message' => $msg, 'settings' => $saved];
    }
    if (!$res['ok']) {
        $errInfo = !empty($res['error']) ? $res['error'] : ('HTTP ' . (int)$res['status']);
        $msg = "Terputus Hubungan — Endpoint URL Drive gagal dijangkau ({$errInfo}).";
        $current['driveUrl'] = $check['url'];
        $current['driveFolderId'] = $targetFolderRaw;
        $current['connectionStatus'] = 'disconnected';
        $current['lastStatusMessage'] = $msg;
        $current['lastCheckedAt'] = $now;
        $saved = sksdPersistAutoBackupSettings($current);
        return ['ok' => false, 'connected' => false, 'message' => $msg, 'settings' => $saved];
    }

    $respBody = (string)($res['body'] ?? '');
    if (sksdLooksLikeHtmlResponse($respBody)) {
        $msg = 'Terputus Hubungan — URL mengembalikan halaman HTML error/login, bukan respons Google Apps Script yang valid. Pastikan skrip sudah di-deploy (New deployment) dengan akses "Anyone".';
        $current['driveUrl'] = $check['url'];
        $current['driveFolderId'] = $targetFolderRaw;
        $current['connectionStatus'] = 'disconnected';
        $current['lastStatusMessage'] = $msg;
        $current['lastCheckedAt'] = $now;
        $saved = sksdPersistAutoBackupSettings($current);
        return ['ok' => false, 'connected' => false, 'message' => $msg, 'settings' => $saved];
    }

    $parsedJson = json_decode($respBody, true);
    if (is_array($parsedJson) && array_key_exists('ok', $parsedJson) && $parsedJson['ok'] === false) {
        $errDetail = (string)($parsedJson['error'] ?? 'Akses folder Drive gagal.');
        $msg = "Terputus Hubungan — Skrip Apps Script melaporkan error: {$errDetail}";
        $current['driveUrl'] = $check['url'];
        $current['driveFolderId'] = $targetFolderRaw;
        $current['connectionStatus'] = 'disconnected';
        $current['lastStatusMessage'] = $msg;
        $current['lastCheckedAt'] = $now;
        $saved = sksdPersistAutoBackupSettings($current);
        return ['ok' => false, 'connected' => false, 'message' => $msg, 'settings' => $saved];
    }

    if (sksdIsAppsScriptHost($check['url'])) {
        if (!is_array($parsedJson) || empty($parsedJson['ok'])) {
            $msg = 'Terputus Hubungan — Respons Web App Apps Script tidak valid. Perbarui skrip Apps Script Anda menggunakan template terbaru lalu buat New deployment.';
            $current['driveUrl'] = $check['url'];
            $current['driveFolderId'] = $targetFolderRaw;
            $current['connectionStatus'] = 'disconnected';
            $current['lastStatusMessage'] = $msg;
            $current['lastCheckedAt'] = $now;
            $saved = sksdPersistAutoBackupSettings($current);
            return ['ok' => false, 'connected' => false, 'message' => $msg, 'settings' => $saved];
        }
        $returnedFolderId = isset($parsedJson['folderId']) ? trim((string)$parsedJson['folderId']) : '';
        if ($returnedFolderId === '') {
            $expectedFolder = $folderId !== '' ? $folderId : SchoolRepository::DEFAULT_DRIVE_FOLDER_ID;
            $msg = "Terputus Hubungan — Skrip Apps Script Anda masih versi lama dan belum terhubung ke folder Drive ID \"{$expectedFolder}\". Salin skrip terbaru pada Panduan di bawah ke script.google.com, lalu klik Deploy -> Manage deployments -> Edit -> pilih \"New version\" -> Deploy.";
            $current['driveUrl'] = $check['url'];
            $current['driveFolderId'] = $targetFolderRaw;
            $current['connectionStatus'] = 'disconnected';
            $current['lastStatusMessage'] = $msg;
            $current['lastCheckedAt'] = $now;
            $saved = sksdPersistAutoBackupSettings($current);
            return ['ok' => false, 'connected' => false, 'message' => $msg, 'settings' => $saved];
        }
        if ($folderId !== '' && $returnedFolderId !== $folderId) {
            $msg = "Terputus Hubungan — Folder ID yang diakses Apps Script ({$returnedFolderId}) berbeda dengan ID tujuan ({$folderId}).";
            $current['driveUrl'] = $check['url'];
            $current['driveFolderId'] = $targetFolderRaw;
            $current['connectionStatus'] = 'disconnected';
            $current['lastStatusMessage'] = $msg;
            $current['lastCheckedAt'] = $now;
            $saved = sksdPersistAutoBackupSettings($current);
            return ['ok' => false, 'connected' => false, 'message' => $msg, 'settings' => $saved];
        }
    }

    $folderName = is_array($parsedJson) && !empty($parsedJson['folderName']) ? trim((string)$parsedJson['folderName']) : '';
    $folderSuffix = $folderName !== '' ? " (Folder Drive: \"{$folderName}\")" : '';
    $msg = "Terhubung — URL Drive aktif dan siap menerima file backup otomatis{$folderSuffix}.";
    $current['driveUrl'] = $check['url'];
    $current['driveFolderId'] = $targetFolderRaw;
    $current['connectionStatus'] = 'connected';
    $current['lastStatusMessage'] = $msg;
    $current['lastCheckedAt'] = $now;
    $current['lastBackupFileName'] = $current['lastBackupFileName'] ?? '';
    $saved = sksdPersistAutoBackupSettings($current);
    return ['ok' => true, 'connected' => true, 'message' => $msg, 'settings' => $saved];
}

function sksdTestEvidenceDriveConnection(string $rawUrl, ?string $rawFolderId = null): array
{
    $current = sksdGetAutoBackupSettings();
    $now = date(DATE_ATOM);
    $enteredUrl = trim($rawUrl);
    $effectiveUrl = $enteredUrl !== '' ? $enteredUrl : trim((string)($current['driveUrl'] ?? ''));
    $targetFolderRaw = ($rawFolderId !== null && trim($rawFolderId) !== '')
        ? trim($rawFolderId)
        : ((string)($current['evidenceDriveFolderId'] ?? '') ?: SchoolRepository::DEFAULT_EVIDENCE_FOLDER_ID);
    $folderId = sksdExtractDriveFolderId($targetFolderRaw) ?: SchoolRepository::DEFAULT_EVIDENCE_FOLDER_ID;

    $check = sksdValidateDriveEndpointUrl($effectiveUrl);
    if (!$check['valid']) {
        $msg = 'Terputus Hubungan — ' . $check['reason'];
        $current['evidenceDriveUrl'] = $enteredUrl;
        $current['evidenceDriveFolderId'] = $targetFolderRaw;
        $current['evidenceConnectionStatus'] = 'disconnected';
        $current['evidenceLastStatusMessage'] = $msg;
        $current['evidenceLastCheckedAt'] = $now;
        $saved = sksdPersistAutoBackupSettings($current);
        return ['ok' => false, 'connected' => false, 'message' => $msg, 'settings' => $saved];
    }

    $testUrl = $check['url'];
    $sep = strpos($testUrl, '?') === false ? '?' : '&';
    $testUrl .= $sep . 'folderId=' . rawurlencode($folderId);

    $res = sksdHttpRequestDrive($testUrl, 'GET', null, 12);
    $finalUrl = (string)($res['finalUrl'] ?? '');
    if (strpos($finalUrl, 'accounts.google.com') !== false) {
        $msg = 'Terputus Hubungan — Web App Apps Script masih meminta login Google. Ubah "Who has access" menjadi "Anyone".';
        $current['evidenceDriveUrl'] = $enteredUrl;
        $current['evidenceDriveFolderId'] = $targetFolderRaw;
        $current['evidenceConnectionStatus'] = 'disconnected';
        $current['evidenceLastStatusMessage'] = $msg;
        $current['evidenceLastCheckedAt'] = $now;
        $saved = sksdPersistAutoBackupSettings($current);
        return ['ok' => false, 'connected' => false, 'message' => $msg, 'settings' => $saved];
    }

    $respBody = (string)($res['body'] ?? '');
    if (!$res['ok'] || sksdLooksLikeHtmlResponse($respBody)) {
        $msg = 'Terputus Hubungan — URL Apps Script tidak merespons JSON yang valid. Pastikan deployment aktif dengan akses "Anyone".';
        $current['evidenceDriveUrl'] = $enteredUrl;
        $current['evidenceDriveFolderId'] = $targetFolderRaw;
        $current['evidenceConnectionStatus'] = 'disconnected';
        $current['evidenceLastStatusMessage'] = $msg;
        $current['evidenceLastCheckedAt'] = $now;
        $saved = sksdPersistAutoBackupSettings($current);
        return ['ok' => false, 'connected' => false, 'message' => $msg, 'settings' => $saved];
    }

    $parsedJson = json_decode($respBody, true);
    if (is_array($parsedJson) && array_key_exists('ok', $parsedJson) && $parsedJson['ok'] === false) {
        $errDetail = (string)($parsedJson['error'] ?? 'Akses folder Drive gagal.');
        $msg = "Terputus Hubungan — Skrip Apps Script melaporkan error: {$errDetail}";
        $current['evidenceDriveUrl'] = $enteredUrl;
        $current['evidenceDriveFolderId'] = $targetFolderRaw;
        $current['evidenceConnectionStatus'] = 'disconnected';
        $current['evidenceLastStatusMessage'] = $msg;
        $current['evidenceLastCheckedAt'] = $now;
        $saved = sksdPersistAutoBackupSettings($current);
        return ['ok' => false, 'connected' => false, 'message' => $msg, 'settings' => $saved];
    }

    if (sksdIsAppsScriptHost($check['url'])) {
        if (!is_array($parsedJson) || empty($parsedJson['ok'])) {
            $msg = 'Terputus Hubungan — Respons Apps Script tidak valid. Salin skrip terbaru di Panduan lalu Deploy -> Manage deployments -> Edit -> New version.';
            $current['evidenceDriveUrl'] = $enteredUrl;
            $current['evidenceDriveFolderId'] = $targetFolderRaw;
            $current['evidenceConnectionStatus'] = 'disconnected';
            $current['evidenceLastStatusMessage'] = $msg;
            $current['evidenceLastCheckedAt'] = $now;
            $saved = sksdPersistAutoBackupSettings($current);
            return ['ok' => false, 'connected' => false, 'message' => $msg, 'settings' => $saved];
        }
        $returnedFolderId = isset($parsedJson['folderId']) ? trim((string)$parsedJson['folderId']) : '';
        if ($returnedFolderId === '' || $returnedFolderId !== $folderId) {
            $msg = $returnedFolderId === ''
                ? "Terputus Hubungan — Skrip Apps Script masih versi lama dan belum terhubung ke folder Drive ID \"{$folderId}\"."
                : "Terputus Hubungan — Folder ID yang diakses Apps Script ({$returnedFolderId}) berbeda dengan ID tujuan ({$folderId}).";
            $current['evidenceDriveUrl'] = $enteredUrl;
            $current['evidenceDriveFolderId'] = $targetFolderRaw;
            $current['evidenceConnectionStatus'] = 'disconnected';
            $current['evidenceLastStatusMessage'] = $msg;
            $current['evidenceLastCheckedAt'] = $now;
            $saved = sksdPersistAutoBackupSettings($current);
            return ['ok' => false, 'connected' => false, 'message' => $msg, 'settings' => $saved];
        }
        if (($parsedJson['supportsBase64'] ?? false) !== true) {
            $msg = 'Terputus Hubungan — Skrip Apps Script Anda masih versi lama dan belum mendukung unggah foto/dokumen. Salin ulang skrip terbaru pada Panduan di Backup & Restore lalu Deploy -> Manage deployments -> Edit -> New version.';
            $current['evidenceDriveUrl'] = $enteredUrl;
            $current['evidenceDriveFolderId'] = $targetFolderRaw;
            $current['evidenceConnectionStatus'] = 'disconnected';
            $current['evidenceLastStatusMessage'] = $msg;
            $current['evidenceLastCheckedAt'] = $now;
            $saved = sksdPersistAutoBackupSettings($current);
            return ['ok' => false, 'connected' => false, 'message' => $msg, 'settings' => $saved];
        }
    }

    $folderName = is_array($parsedJson) && !empty($parsedJson['folderName']) ? trim((string)$parsedJson['folderName']) : '';
    $folderSuffix = $folderName !== '' ? " (Folder: \"{$folderName}\")" : '';
    $msg = "Terhubung — Folder Drive bukti kedisiplinan siap menerima unggahan foto/dokumen{$folderSuffix}.";
    $current['evidenceDriveUrl'] = $enteredUrl;
    $current['evidenceDriveFolderId'] = $targetFolderRaw;
    $current['evidenceConnectionStatus'] = 'connected';
    $current['evidenceLastStatusMessage'] = $msg;
    $current['evidenceLastCheckedAt'] = $now;
    $saved = sksdPersistAutoBackupSettings($current);
    return ['ok' => true, 'connected' => true, 'message' => $msg, 'settings' => $saved];
}

function sksdUploadDisciplineEvidenceToDrive(array $body): array
{
    $rawFilename = trim((string)($body['filename'] ?? ''));
    $rawMime = trim((string)($body['mimeType'] ?? 'application/octet-stream'));
    $base64Data = trim((string)($body['base64Data'] ?? ''));
    if (strpos($base64Data, ',') !== false) {
        $parts = explode(',', $base64Data);
        $base64Data = trim((string)end($parts));
    }
    $base64Data = preg_replace('/\s+/', '', $base64Data) ?? '';

    if ($rawFilename === '' || $base64Data === '') {
        throw new RuntimeException('File dokumen/foto wajib diisi sebelum diunggah.');
    }

    $decoded = base64_decode($base64Data, true);
    $decodedSize = $decoded !== false ? strlen($decoded) : 0;
    if ($decodedSize <= 0 || $decodedSize > 10 * 1024 * 1024) {
        throw new RuntimeException('Ukuran file maksimal 10 MB per unggahan.');
    }

    $current = sksdGetAutoBackupSettings();
    $evUrl = trim((string)($current['evidenceDriveUrl'] ?? ''));
    $targetUrl = $evUrl !== '' ? $evUrl : trim((string)($current['driveUrl'] ?? ''));
    $folderId = sksdExtractDriveFolderId((string)($current['evidenceDriveFolderId'] ?? SchoolRepository::DEFAULT_EVIDENCE_FOLDER_ID))
        ?: SchoolRepository::DEFAULT_EVIDENCE_FOLDER_ID;

    $check = sksdValidateDriveEndpointUrl($targetUrl);
    if (!$check['valid']) {
        throw new RuntimeException('Konfigurasi Google Drive di menu Backup & Restore belum lengkap (' . $check['reason'] . ')');
    }

    $prefixParts = [];
    if (!empty($body['date'])) {
        $d = preg_replace('/[^0-9-]/', '', (string)$body['date']);
        if ($d !== '') $prefixParts[] = $d;
    }
    if (!empty($body['className'])) {
        $c = preg_replace('/[^a-zA-Z0-9_-]/', '_', (string)$body['className']);
        if ($c !== '') $prefixParts[] = $c;
    }
    if (!empty($body['studentName'])) {
        $s = substr((string)preg_replace('/[^a-zA-Z0-9_-]/', '_', (string)$body['studentName']), 0, 24);
        if ($s !== '') $prefixParts[] = $s;
    }
    $cleanOrig = preg_replace('/[\/\\\\:*?"<>|]/', '_', $rawFilename) ?: 'bukti_file';
    $uploadFileName = count($prefixParts) > 0 ? (implode('_', $prefixParts) . '_' . $cleanOrig) : $cleanOrig;

    $payloadJson = json_encode([
        'filename' => $uploadFileName,
        'mimeType' => $rawMime,
        'encoding' => 'base64',
        'base64Data' => $base64Data,
        'folderId' => $folderId,
        'appName' => 'RuangKelas-Kedisiplinan',
        'triggerSource' => 'discipline-evidence',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $res = sksdHttpRequestDrive($check['url'], 'POST', $payloadJson ?: '{}', 45);
    $finalUrl = (string)($res['finalUrl'] ?? '');
    if (strpos($finalUrl, 'accounts.google.com') !== false) {
        throw new RuntimeException('Web App Apps Script meminta login Google. Ubah "Who has access" menjadi "Anyone" pada menu Backup & Restore.');
    }

    $respBody = (string)($res['body'] ?? '');
    if (!$res['ok'] || sksdLooksLikeHtmlResponse($respBody)) {
        throw new RuntimeException('Gagal mengunggah ke Google Apps Script. Pastikan URL Web App & izin Drive di menu Backup & Restore sudah benar.');
    }

    $parsedJson = json_decode($respBody, true);
    if (!is_array($parsedJson) || empty($parsedJson['ok'])) {
        $detail = is_array($parsedJson) && !empty($parsedJson['error']) ? (string)$parsedJson['error'] : 'Respons Apps Script tidak valid.';
        throw new RuntimeException("Gagal menyimpan ke Google Drive: {$detail}");
    }

    $confirmedFileId = trim((string)($parsedJson['fileId'] ?? $parsedJson['id'] ?? ''));
    if ($confirmedFileId === '') {
        throw new RuntimeException('Server Apps Script tidak mengembalikan ID file Google Drive. Perbarui skrip Apps Script di menu Backup & Restore.');
    }
    if (sksdIsAppsScriptHost($check['url']) && ($parsedJson['encoding'] ?? '') !== 'base64') {
        throw new RuntimeException('Skrip Google Apps Script Anda masih versi lama dan belum mendukung unggah foto/dokumen. Salin ulang skrip terbaru di menu Backup & Restore -> Deploy -> Manage deployments -> Edit -> New version.');
    }

    $returnedFolderId = trim((string)($parsedJson['folderId'] ?? ''));
    if ($folderId !== '' && $returnedFolderId !== '' && $returnedFolderId !== $folderId) {
        throw new RuntimeException("File tersimpan ke folder lain ({$returnedFolderId}), bukan ke folder bukti ({$folderId}).");
    }

    $nowIso = date(DATE_ATOM);
    $fileUrl = !empty($parsedJson['fileUrl']) ? trim((string)$parsedJson['fileUrl']) : ('https://drive.google.com/file/d/' . $confirmedFileId . '/view');
    $attachment = [
        'id' => 'att-' . time() . '-' . substr(bin2hex(random_bytes(3)), 0, 5),
        'name' => $rawFilename,
        'mimeType' => !empty($parsedJson['mimeType']) ? (string)$parsedJson['mimeType'] : $rawMime,
        'size' => max(0, (int)($body['size'] ?? $decodedSize)),
        'driveFileId' => $confirmedFileId,
        'driveUrl' => $fileUrl,
        'folderId' => $returnedFolderId !== '' ? $returnedFolderId : $folderId,
        'uploadedAt' => $nowIso,
    ];

    $current['evidenceConnectionStatus'] = 'connected';
    $current['evidenceLastStatusMessage'] = "Terhubung — Bukti \"{$rawFilename}\" berhasil tersimpan ke Drive.";
    $current['evidenceLastCheckedAt'] = $nowIso;
    sksdPersistAutoBackupSettings($current);

    return ['ok' => true, 'attachment' => $attachment];
}

function sksdSendBackupToDrive(?string $overrideUrl = null, string $triggerSource = 'manual', ?string $overrideFolderId = null): array
{
    $current = sksdGetAutoBackupSettings();
    $now = date(DATE_ATOM);
    $targetUrl = trim($overrideUrl !== null ? $overrideUrl : (string)($current['driveUrl'] ?? ''));
    $targetFolderRaw = trim($overrideFolderId !== null ? $overrideFolderId : (string)($current['driveFolderId'] ?? ''));
    $folderId = sksdExtractDriveFolderId($targetFolderRaw);
    $backupPayload = sksdExportBackupPayload();
    $fileName = 'backup-ruangkelas-' . date('Y-m-d_H-i-s') . '.json';

    $check = sksdValidateDriveEndpointUrl($targetUrl);
    if (!$check['valid']) {
        $msg = 'Terputus Hubungan — ' . $check['reason'];
        $current['driveUrl'] = $targetUrl;
        $current['driveFolderId'] = $targetFolderRaw;
        $current['connectionStatus'] = 'disconnected';
        $current['lastStatusMessage'] = $msg;
        $current['lastCheckedAt'] = $now;
        $saved = sksdPersistAutoBackupSettings($current);
        return [
            'ok' => false,
            'connected' => false,
            'message' => $msg,
            'fileName' => $fileName,
            'backupPayload' => $backupPayload,
            'settings' => $saved,
        ];
    }

    $bodyJson = json_encode([
        'filename' => $fileName,
        'mimeType' => 'application/json',
        'folderId' => $folderId,
        'exportedAt' => $backupPayload['exportedAt'],
        'appName' => $backupPayload['appName'],
        'triggerSource' => $triggerSource,
        'payload' => $backupPayload,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $res = sksdHttpRequestDrive($check['url'], 'POST', $bodyJson ?: '{}', 25);
    $finalUrl = (string)($res['finalUrl'] ?? '');
    if (strpos($finalUrl, 'accounts.google.com') !== false) {
        $msg = 'Terputus Hubungan — Web App Google Apps Script memerlukan izin akses publik "Anyone" agar backup dapat disimpan ke Drive.';
        $current['driveUrl'] = $check['url'];
        $current['driveFolderId'] = $targetFolderRaw;
        $current['connectionStatus'] = 'disconnected';
        $current['lastStatusMessage'] = $msg;
        $current['lastCheckedAt'] = $now;
        $saved = sksdPersistAutoBackupSettings($current);
        return [
            'ok' => false,
            'connected' => false,
            'message' => $msg,
            'fileName' => $fileName,
            'backupPayload' => $backupPayload,
            'settings' => $saved,
        ];
    }
    if (!$res['ok']) {
        $errInfo = !empty($res['error']) ? $res['error'] : ('HTTP ' . (int)$res['status']);
        $msg = "Terputus Hubungan — Gagal mengirim backup ke URL Drive ({$errInfo}).";
        $current['driveUrl'] = $check['url'];
        $current['driveFolderId'] = $targetFolderRaw;
        $current['connectionStatus'] = 'disconnected';
        $current['lastStatusMessage'] = $msg;
        $current['lastCheckedAt'] = $now;
        $saved = sksdPersistAutoBackupSettings($current);
        return [
            'ok' => false,
            'connected' => false,
            'message' => $msg,
            'fileName' => $fileName,
            'backupPayload' => $backupPayload,
            'settings' => $saved,
        ];
    }

    $respBody = (string)($res['body'] ?? '');
    if (sksdLooksLikeHtmlResponse($respBody)) {
        $msg = 'Terputus Hubungan — Google Apps Script mengembalikan halaman error HTML dan file TIDAK tersimpan ke Drive. Perbarui skrip dengan template terbaru, klik Deploy -> New deployment (Execute as: Me, Who has access: Anyone), dan berikan izin Drive saat diminta.';
        $current['driveUrl'] = $check['url'];
        $current['driveFolderId'] = $targetFolderRaw;
        $current['connectionStatus'] = 'disconnected';
        $current['lastStatusMessage'] = $msg;
        $current['lastCheckedAt'] = $now;
        $saved = sksdPersistAutoBackupSettings($current);
        return [
            'ok' => false,
            'connected' => false,
            'message' => $msg,
            'fileName' => $fileName,
            'backupPayload' => $backupPayload,
            'settings' => $saved,
        ];
    }

    $parsedJson = json_decode($respBody, true);
    if (is_array($parsedJson) && array_key_exists('ok', $parsedJson) && $parsedJson['ok'] === false) {
        $errDetail = (string)($parsedJson['error'] ?? 'Gagal menulis file ke Google Drive.');
        $msg = "Terputus Hubungan — Data gagal disimpan di Drive ({$errDetail}).";
        $current['driveUrl'] = $check['url'];
        $current['driveFolderId'] = $targetFolderRaw;
        $current['connectionStatus'] = 'disconnected';
        $current['lastStatusMessage'] = $msg;
        $current['lastCheckedAt'] = $now;
        $saved = sksdPersistAutoBackupSettings($current);
        return [
            'ok' => false,
            'connected' => false,
            'message' => $msg,
            'fileName' => $fileName,
            'backupPayload' => $backupPayload,
            'settings' => $saved,
        ];
    }

    if (sksdIsAppsScriptHost($check['url'])) {
        $confirmedFileId = is_array($parsedJson)
            ? (string)($parsedJson['fileId'] ?? ($parsedJson['id'] ?? ''))
            : '';
        if (!is_array($parsedJson) || empty($parsedJson['ok']) || $confirmedFileId === '') {
            $msg = 'Terputus Hubungan — Server Apps Script tidak mengonfirmasi ID file tersimpan di Google Drive. Salin skrip terbaru di Panduan, lalu klik Deploy -> Manage deployments -> Edit -> pilih "New version" -> Deploy.';
            $current['driveUrl'] = $check['url'];
            $current['driveFolderId'] = $targetFolderRaw;
            $current['connectionStatus'] = 'disconnected';
            $current['lastStatusMessage'] = $msg;
            $current['lastCheckedAt'] = $now;
            $saved = sksdPersistAutoBackupSettings($current);
            return [
                'ok' => false,
                'connected' => false,
                'message' => $msg,
                'fileName' => $fileName,
                'backupPayload' => $backupPayload,
                'settings' => $saved,
            ];
        }
        $savedFolderId = isset($parsedJson['folderId']) ? trim((string)$parsedJson['folderId']) : '';
        if ($folderId !== '' && ($savedFolderId === '' || $savedFolderId !== $folderId)) {
            $msg = $savedFolderId !== ''
                ? "Terputus Hubungan — File tersimpan ke folder lain ({$savedFolderId}), bukan folder tujuan ({$folderId}). Perbarui skrip Apps Script dan Deploy \"New version\"."
                : "Terputus Hubungan — Skrip Apps Script masih versi lama sehingga belum memastikan file masuk ke folder Drive ID \"{$folderId}\". Salin skrip terbaru di Panduan lalu klik Deploy -> Manage deployments -> Edit -> New version -> Deploy.";
            $current['driveUrl'] = $check['url'];
            $current['driveFolderId'] = $targetFolderRaw;
            $current['connectionStatus'] = 'disconnected';
            $current['lastStatusMessage'] = $msg;
            $current['lastCheckedAt'] = $now;
            $saved = sksdPersistAutoBackupSettings($current);
            return [
                'ok' => false,
                'connected' => false,
                'message' => $msg,
                'fileName' => $fileName,
                'backupPayload' => $backupPayload,
                'settings' => $saved,
            ];
        }
    }

    $savedFileName = is_array($parsedJson) && !empty($parsedJson['fileName']) ? trim((string)$parsedJson['fileName']) : $fileName;
    $folderName = is_array($parsedJson) && !empty($parsedJson['folderName']) ? trim((string)$parsedJson['folderName']) : '';
    $folderSuffix = $folderName !== '' ? " (Folder: {$folderName})" : '';
    $msg = "Terhubung — File backup \"{$savedFileName}\" berhasil disimpan di Google Drive{$folderSuffix}.";
    $current['driveUrl'] = $check['url'];
    $current['driveFolderId'] = $targetFolderRaw;
    $current['connectionStatus'] = 'connected';
    $current['lastStatusMessage'] = $msg;
    $current['lastCheckedAt'] = $now;
    $current['lastBackupAt'] = $now;
    $current['lastBackupFileName'] = $savedFileName;
    $saved = sksdPersistAutoBackupSettings($current);
    return [
        'ok' => true,
        'connected' => true,
        'message' => $msg,
        'fileName' => $savedFileName,
        'folderName' => $folderName,
        'backupPayload' => $backupPayload,
        'settings' => $saved,
    ];
}

function sksdIsValidDriveFileId(string $raw): bool
{
    return (bool)preg_match('/^[A-Za-z0-9_-]{10,120}$/', trim($raw));
}

function sksdDriveCacheDir(): string
{
    $baseDir = class_exists('Database') ? Database::getJsonDataDir() : (BASEPATH . 'data');
    $dir = rtrim((string)$baseDir, '/\\') . DIRECTORY_SEPARATOR . 'drive-cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function sksdResolveGalleryDriveConfig(): array
{
    $current = sksdGetAutoBackupSettings();
    $evUrl = trim((string)($current['evidenceDriveUrl'] ?? ''));
    $targetUrl = $evUrl !== '' ? $evUrl : trim((string)($current['driveUrl'] ?? ''));
    $folderId = sksdExtractDriveFolderId((string)($current['evidenceDriveFolderId'] ?? SchoolRepository::DEFAULT_EVIDENCE_FOLDER_ID))
        ?: SchoolRepository::DEFAULT_EVIDENCE_FOLDER_ID;
    $check = sksdValidateDriveEndpointUrl($targetUrl);
    return [
        'valid' => (bool)$check['valid'],
        'url' => (string)($check['url'] ?? ''),
        'reason' => (string)($check['reason'] ?? ''),
        'folderId' => $folderId,
    ];
}

function sksdWriteDriveCache(string $fileId, string $mimeType, string $binary): void
{
    if (!sksdIsValidDriveFileId($fileId) || $binary === '') {
        return;
    }
    $dir = sksdDriveCacheDir();
    $safeMime = preg_match('#^image/(png|jpeg|jpg|webp|gif|svg\+xml)$#i', $mimeType)
        ? $mimeType
        : 'image/jpeg';
    @file_put_contents($dir . DIRECTORY_SEPARATOR . $fileId . '.bin', $binary);
    @file_put_contents($dir . DIRECTORY_SEPARATOR . $fileId . '.json', json_encode(['mimeType' => $safeMime]));
}

function sksdRemoveDriveCache(string $fileId): void
{
    if (!sksdIsValidDriveFileId($fileId)) {
        return;
    }
    $dir = sksdDriveCacheDir();
    @unlink($dir . DIRECTORY_SEPARATOR . $fileId . '.bin');
    @unlink($dir . DIRECTORY_SEPARATOR . $fileId . '.json');
}

function sksdListDriveMediaLibrary(array $loginSettings, array $stsSettings, array $materials = []): array
{
    $cfg = sksdResolveGalleryDriveConfig();
    $folderId = $cfg['folderId'];
    if (!$cfg['valid']) {
        return [
            'folder' => "Google Drive ({$folderId})",
            'driveFolderId' => $folderId,
            'driveConfigured' => false,
            'needsScriptUpdate' => false,
            'message' => 'URL Web App Google Apps Script Drive belum diatur di menu Backup & Restore.',
            'items' => [],
        ];
    }

    $sep = strpos($cfg['url'], '?') === false ? '?' : '&';
    $listUrl = $cfg['url'] . $sep . 'action=listFiles&folderId=' . rawurlencode($folderId);
    $res = sksdHttpRequestDrive($listUrl, 'GET', null, 18);
    $finalUrl = (string)($res['finalUrl'] ?? '');
    if (strpos($finalUrl, 'accounts.google.com') !== false) {
        return [
            'folder' => "Google Drive ({$folderId})",
            'driveFolderId' => $folderId,
            'driveConfigured' => true,
            'needsScriptUpdate' => false,
            'message' => 'Web App Apps Script meminta login Google. Ubah "Who has access" menjadi "Anyone" pada menu Backup & Restore.',
            'items' => [],
        ];
    }

    $respBody = (string)($res['body'] ?? '');
    if (!$res['ok'] || sksdLooksLikeHtmlResponse($respBody)) {
        return [
            'folder' => "Google Drive ({$folderId})",
            'driveFolderId' => $folderId,
            'driveConfigured' => true,
            'needsScriptUpdate' => false,
            'message' => 'URL Apps Script tidak merespons JSON yang valid. Pastikan deployment aktif dengan akses "Anyone".',
            'items' => [],
        ];
    }

    $parsed = json_decode($respBody, true);
    if (!is_array($parsed) || empty($parsed['ok'])) {
        $detail = is_array($parsed) && !empty($parsed['error']) ? (string)$parsed['error'] : 'Respons Apps Script tidak valid.';
        return [
            'folder' => "Google Drive ({$folderId})",
            'driveFolderId' => $folderId,
            'driveConfigured' => true,
            'needsScriptUpdate' => false,
            'message' => "Gagal membaca isi folder Google Drive: {$detail}",
            'items' => [],
        ];
    }

    $supportsGallery = (($parsed['action'] ?? '') === 'listFiles')
        || (($parsed['supportsGallery'] ?? false) === true)
        || (isset($parsed['items']) && is_array($parsed['items']));
    if (!$supportsGallery) {
        return [
            'folder' => "Google Drive ({$folderId})",
            'driveFolderId' => $folderId,
            'driveConfigured' => true,
            'needsScriptUpdate' => true,
            'message' => 'Skrip Google Apps Script perlu diperbarui agar isi folder Drive dapat dibaca. Buka menu Backup & Restore -> salin skrip terbaru -> Deploy -> Manage deployments -> Edit -> New version.',
            'items' => [],
        ];
    }

    $usageMap = buildMediaUsageMap($loginSettings, $stsSettings, $materials);
    $rawItems = is_array($parsed['items'] ?? null) ? $parsed['items'] : [];
    $items = [];
    foreach ($rawItems as $entry) {
        if (!is_array($entry)) continue;
        $fid = trim((string)($entry['fileId'] ?? ''));
        if (!sksdIsValidDriveFileId($fid)) continue;
        $fname = trim((string)($entry['filename'] ?? ($fid . '.jpg')));
        $usedBy = $usageMap['drive:' . $fid] ?? ($usageMap[$fname] ?? []);
        $items[] = [
            'filename' => $fname,
            'fileId' => $fid,
            'url' => 'api.php?action=media_drive_file&id=' . rawurlencode($fid),
            'driveUrl' => !empty($entry['fileUrl']) ? trim((string)$entry['fileUrl']) : ('https://drive.google.com/file/d/' . $fid . '/view'),
            'sizeBytes' => max(0, (int)($entry['sizeBytes'] ?? 0)),
            'updatedAt' => (string)($entry['updatedAt'] ?? date(DATE_ATOM)),
            'usedBy' => $usedBy,
            'isInUse' => count($usedBy) > 0,
            'source' => 'drive',
        ];
    }

    $folderName = !empty($parsed['folderName']) ? trim((string)$parsed['folderName']) : '';
    return [
        'folder' => $folderName !== '' ? "{$folderName} ({$folderId})" : "Google Drive ({$folderId})",
        'driveFolderId' => $folderId,
        'driveConfigured' => true,
        'needsScriptUpdate' => false,
        'items' => $items,
    ];
}

function sksdUploadDriveMediaFile(array $body): array
{
    $rawData = trim((string)($body['dataUrl'] ?? ''));
    if (!preg_match('#^data:image/(png|jpeg|jpg|webp|gif);base64,([A-Za-z0-9+/=]+)$#i', $rawData, $m)) {
        return ['error' => 'Berkas harus berupa gambar PNG, JPG, WEBP, atau GIF yang valid.', 'status' => 400];
    }
    if (strlen($rawData) > (int)(4.8 * 1024 * 1024)) {
        return ['error' => 'Ukuran file gambar maksimal 4,5 MB.', 'status' => 400];
    }
    $rawExt = strtolower($m[1]);
    $ext = $rawExt === 'jpeg' ? 'jpg' : $rawExt;
    $mimeType = 'image/' . ($rawExt === 'jpg' ? 'jpeg' : $rawExt);
    $category = trim((string)($body['category'] ?? 'umum'));
    $prefix = $category === 'logo' ? 'logo_' : ($category === 'background' ? 'bg_' : 'gambar_');
    $baseInput = pathinfo(basename((string)($body['filename'] ?? '')), PATHINFO_FILENAME);
    $cleanSlug = preg_replace('/[^a-z0-9_-]+/', '_', strtolower($baseInput));
    $cleanSlug = substr(trim((string)$cleanSlug, '_'), 0, 40);
    $stem = $cleanSlug !== '' ? $cleanSlug : ($prefix . 'upload');
    $stamped = $stem . '_' . base_convert((string)time(), 10, 36) . '.' . $ext;
    $bin = base64_decode($m[2], true);
    if ($bin === false || strlen($bin) === 0 || strlen($bin) > (int)(4.5 * 1024 * 1024)) {
        return ['error' => 'Data gambar kosong atau melebihi batas 4,5 MB.', 'status' => 400];
    }

    $cfg = sksdResolveGalleryDriveConfig();
    if (!$cfg['valid']) {
        return ['error' => 'Konfigurasi Google Drive di menu Backup & Restore belum lengkap (' . $cfg['reason'] . ').', 'status' => 400];
    }
    $folderId = $cfg['folderId'];
    $payloadJson = json_encode([
        'filename' => $stamped,
        'mimeType' => $mimeType,
        'encoding' => 'base64',
        'base64Data' => $m[2],
        'folderId' => $folderId,
        'makePublic' => true,
        'appName' => 'RuangKelas-Galeri',
        'triggerSource' => 'media-library',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $res = sksdHttpRequestDrive($cfg['url'], 'POST', $payloadJson ?: '{}', 45);
    $finalUrl = (string)($res['finalUrl'] ?? '');
    if (strpos($finalUrl, 'accounts.google.com') !== false) {
        return ['error' => 'Web App Apps Script meminta login Google. Ubah "Who has access" menjadi "Anyone" pada menu Backup & Restore.', 'status' => 502];
    }
    $respBody = (string)($res['body'] ?? '');
    if (!$res['ok'] || sksdLooksLikeHtmlResponse($respBody)) {
        return ['error' => 'Gagal mengunggah gambar ke Google Drive. Pastikan URL Web App Apps Script sudah benar.', 'status' => 502];
    }
    $parsed = json_decode($respBody, true);
    if (!is_array($parsed) || empty($parsed['ok'])) {
        $detail = is_array($parsed) && !empty($parsed['error']) ? (string)$parsed['error'] : 'Respons Apps Script tidak valid.';
        return ['error' => "Gagal menyimpan ke Google Drive: {$detail}", 'status' => 502];
    }
    $confirmedFileId = trim((string)($parsed['fileId'] ?? ($parsed['id'] ?? '')));
    if (!sksdIsValidDriveFileId($confirmedFileId)) {
        return ['error' => 'Apps Script tidak mengembalikan ID file Google Drive yang valid.', 'status' => 502];
    }
    if (sksdIsAppsScriptHost($cfg['url']) && ($parsed['encoding'] ?? '') !== 'base64') {
        return ['error' => 'Skrip Google Apps Script masih versi lama. Salin skrip terbaru di Backup & Restore lalu Deploy -> Manage deployments -> Edit -> New version.', 'status' => 502];
    }
    $returnedFolderId = trim((string)($parsed['folderId'] ?? ''));
    if ($folderId !== '' && $returnedFolderId !== '' && $returnedFolderId !== $folderId) {
        return ['error' => "File tersimpan ke folder lain ({$returnedFolderId}), bukan folder target ({$folderId}).", 'status' => 502];
    }

    sksdWriteDriveCache($confirmedFileId, $mimeType, $bin);
    $confirmedName = !empty($parsed['fileName']) ? trim((string)$parsed['fileName']) : $stamped;
    return [
        'ok' => true,
        'item' => [
            'filename' => $confirmedName,
            'fileId' => $confirmedFileId,
            'url' => 'api.php?action=media_drive_file&id=' . rawurlencode($confirmedFileId),
            'driveUrl' => !empty($parsed['fileUrl']) ? trim((string)$parsed['fileUrl']) : ('https://drive.google.com/file/d/' . $confirmedFileId . '/view'),
            'sizeBytes' => strlen($bin),
            'updatedAt' => date(DATE_ATOM),
            'usedBy' => [],
            'isInUse' => false,
            'source' => 'drive',
        ],
    ];
}

function sksdDeleteDriveMediaFile(string $rawParam, array $loginSettings, array $stsSettings, array $materials = []): array
{
    $raw = trim($rawParam);
    if ($raw === '') {
        return ['error' => 'ID atau nama berkas gambar tidak valid.', 'status' => 400];
    }
    $hasImgExt = (bool)preg_match('/\.(png|jpe?g|webp|gif|svg)$/i', $raw);
    if (!$hasImgExt && sksdIsValidDriveFileId($raw)) {
        $usageMap = buildMediaUsageMap($loginSettings, $stsSettings, $materials);
        $usedBy = $usageMap['drive:' . $raw] ?? [];
        if (count($usedBy) > 0) {
            return [
                'error' => 'Gambar ini masih sedang dipakai (' . implode(', ', $usedBy) . '). Ganti atau kosongkan penggunaannya terlebih dahulu sebelum menghapus.',
                'status' => 409,
            ];
        }
        $cfg = sksdResolveGalleryDriveConfig();
        if (!$cfg['valid']) {
            return ['error' => 'Konfigurasi Google Drive di menu Backup & Restore belum lengkap (' . $cfg['reason'] . ').', 'status' => 400];
        }
        $payloadJson = json_encode([
            'action' => 'deleteFile',
            'fileId' => $raw,
            'folderId' => $cfg['folderId'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $res = sksdHttpRequestDrive($cfg['url'], 'POST', $payloadJson ?: '{}', 20);
        $respBody = (string)($res['body'] ?? '');
        if (!$res['ok'] || sksdLooksLikeHtmlResponse($respBody)) {
            return ['error' => 'Gagal menghapus file di Google Drive. Pastikan skrip Apps Script sudah versi terbaru.', 'status' => 502];
        }
        $parsed = json_decode($respBody, true);
        if (!is_array($parsed) || empty($parsed['ok'])) {
            $detail = is_array($parsed) && !empty($parsed['error']) ? (string)$parsed['error'] : 'Respons Apps Script tidak valid.';
            return ['error' => "Gagal menghapus file di Google Drive: {$detail}", 'status' => 502];
        }
        sksdRemoveDriveCache($raw);
        return ['ok' => true, 'deletedFilename' => $raw];
    }

    return deleteMediaLibraryFile($raw, $loginSettings, $stsSettings, $materials);
}

function sksdServeDriveMediaFile(string $rawId): void
{
    $fileId = trim($rawId);
    if (!sksdIsValidDriveFileId($fileId)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'ID file Google Drive tidak valid.']);
        exit;
    }

    $sendBytes = static function (string $mime, string $bytes): void {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: ' . $mime);
        header('Cache-Control: public, max-age=3600');
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
        exit;
    };

    $dir = sksdDriveCacheDir();
    $binPath = $dir . DIRECTORY_SEPARATOR . $fileId . '.bin';
    $metaPath = $dir . DIRECTORY_SEPARATOR . $fileId . '.json';
    if (is_file($binPath) && filesize($binPath) > 0) {
        $mime = 'image/jpeg';
        if (is_file($metaPath)) {
            $meta = json_decode((string)@file_get_contents($metaPath), true);
            if (is_array($meta) && !empty($meta['mimeType']) && preg_match('#^image/[a-z0-9.+-]+$#i', (string)$meta['mimeType'])) {
                $mime = (string)$meta['mimeType'];
            }
        }
        $cachedBytes = @file_get_contents($binPath);
        if (is_string($cachedBytes) && $cachedBytes !== '') {
            $sendBytes($mime, $cachedBytes);
        }
    }

    $cfg = sksdResolveGalleryDriveConfig();
    if ($cfg['valid']) {
        $sep = strpos($cfg['url'], '?') === false ? '?' : '&';
        $getUrl = $cfg['url'] . $sep . 'action=getFile&folderId=' . rawurlencode($cfg['folderId']) . '&fileId=' . rawurlencode($fileId);
        $res = sksdHttpRequestDrive($getUrl, 'GET', null, 22);
        $respBody = (string)($res['body'] ?? '');
        if ($res['ok'] && !sksdLooksLikeHtmlResponse($respBody)) {
            $parsed = json_decode($respBody, true);
            if (is_array($parsed) && !empty($parsed['ok']) && !empty($parsed['base64Data'])) {
                $rawB64 = preg_replace('/\s+/', '', (string)$parsed['base64Data']) ?? '';
                $bin = base64_decode($rawB64, true);
                $mime = preg_match('#^image/(png|jpeg|jpg|webp|gif|svg\+xml)$#i', (string)($parsed['mimeType'] ?? ''))
                    ? (string)$parsed['mimeType']
                    : 'image/jpeg';
                if (is_string($bin) && $bin !== '') {
                    sksdWriteDriveCache($fileId, $mime, $bin);
                    $sendBytes($mime, $bin);
                }
            }
        }
    }

    $pubUrl = 'https://lh3.googleusercontent.com/d/' . rawurlencode($fileId) . '=w1600';
    $pubRes = sksdHttpRequestDrive($pubUrl, 'GET', null, 15);
    $pubBody = (string)($pubRes['body'] ?? '');
    if ($pubRes['ok'] && $pubBody !== '') {
        $info = @getimagesizefromstring($pubBody);
        if (is_array($info) && !empty($info['mime']) && str_starts_with((string)$info['mime'], 'image/')) {
            sksdWriteDriveCache($fileId, (string)$info['mime'], $pubBody);
            $sendBytes((string)$info['mime'], $pubBody);
        }
    }

    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Gambar tidak dapat dimuat dari Google Drive.']);
    exit;
}
