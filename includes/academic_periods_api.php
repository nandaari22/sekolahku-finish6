<?php
declare(strict_types=1);

/**
 * Shared PHP 8.0 handlers for Tahun Pelajaran (Academic Years),
 * Tarik Data Kenaikan Kelas (classes_promote_pull), and
 * Tarik Nilai Raport-Semester ke Analisis TKA (tka_pull_sources, tka_pull_preview, tka_pull_from_semester).
 * Works identically in both MySQL PDO mode and 6-shard JSON fallback mode.
 */

function sksdGetTkaSubjectKeys(): array
{
    return ['matematika', 'bahasa_indonesia', 'bahasa_inggris', 'ipa', 'ips', 'ppkn', 'agama', 'pak'];
}

function sksdCreateEmptyTkaSubjectScores(): array
{
    $out = [];
    foreach (sksdGetTkaSubjectKeys() as $subKey) {
        $out[$subKey] = [
            's1' => null,
            's2' => null,
            's3' => null,
            's4' => null,
            's5' => null,
        ];
    }
    return $out;
}

function sksdExtractTkaSubjectsFromSemesterRecord(?array $scores): array
{
    $aliases = [
        'matematika' => ['matematika (umum)', 'matematika', 'mtk', 'mat'],
        'bahasa_indonesia' => ['bahasa indonesia', 'b. indonesia', 'b indonesia', 'bindo', 'bin'],
        'bahasa_inggris' => ['bahasa inggris', 'b. inggris', 'b inggris', 'bing', 'big'],
        'ipa' => ['ilmu pengetahuan alam (ipa)', 'ilmu pengetahuan alam', 'ipa terpadu', 'ipa'],
        'ips' => ['ilmu pengetahuan sosial (ips)', 'ilmu pengetahuan sosial', 'ips terpadu', 'ips'],
        'ppkn' => ['pendidikan pancasila', 'ppkn', 'pkn', 'pancasila'],
        'agama' => [
            'pendidikan agama islam dan budi pekerti',
            'pendidikan agama dan budi pekerti',
            'pendidikan agama islam',
            'pendidikan agama',
            'paibp',
            'pai',
            'agama',
        ],
        'pak' => [
            'pendidikan agama kristen (pak)',
            'pendidikan agama kristen',
            'agama kristen',
            'pak',
        ],
    ];

    $result = [];
    foreach (sksdGetTkaSubjectKeys() as $subKey) {
        $result[$subKey] = null;
    }
    if (!is_array($scores) || count($scores) === 0) {
        return $result;
    }

    $lowerScoreMap = [];
    foreach ($scores as $key => $rawVal) {
        if ($rawVal === null || $rawVal === '') {
            continue;
        }
        if (is_int($rawVal) || is_float($rawVal) || is_numeric($rawVal)) {
            $num = (float)$rawVal;
            if (is_finite($num)) {
                $normKey = mb_strtolower(trim((string)$key));
                $clamped = max(0.0, min(100.0, round($num * 100.0) / 100.0));
                $lowerScoreMap[$normKey] = $clamped;
            }
        }
    }

    foreach ($aliases as $subKey => $aliasList) {
        foreach ($aliasList as $alias) {
            if (array_key_exists($alias, $lowerScoreMap)) {
                $result[$subKey] = $lowerScoreMap[$alias];
                break;
            }
        }
    }
    return $result;
}

function sksdSuggestTkaSemesterSlot(?array $classObj, string $periodSemester): string
{
    $raw = strtoupper(trim((string)($classObj['gradeLevel'] ?? '') . ' ' . (string)($classObj['name'] ?? '')));
    $token = '';
    if (preg_match('/\b(XII|XI|X|IX|VIII|VII)\b/', $raw, $mRoman) === 1) {
        $token = $mRoman[1];
    } elseif (preg_match('/\b(12|11|10|9|8|7)\b/', $raw, $mNum) === 1) {
        $token = $mNum[1];
    }
    $isGenap = ($periodSemester === 'Genap');

    if ($token === 'VII' || $token === '7' || $token === 'X' || $token === '10') {
        return $isGenap ? 's2' : 's1';
    }
    if ($token === 'VIII' || $token === '8' || $token === 'XI' || $token === '11') {
        return $isGenap ? 's4' : 's3';
    }
    if ($token === 'IX' || $token === '9' || $token === 'XII' || $token === '12') {
        return 's5';
    }
    return $isGenap ? 's2' : 's1';
}

function sksdNormalizeTkaPullGradeLevel($raw): string
{
    $s = strtoupper(trim((string)($raw ?? '')));
    if ($s === '7' || $s === 'VII' || $s === 'GRADE7') {
        return '7';
    }
    if ($s === '8' || $s === 'VIII' || $s === 'GRADE8') {
        return '8';
    }
    if ($s === '9' || $s === 'IX' || $s === 'GRADE9') {
        return '9';
    }
    return '';
}

function sksdDetectTkaClassGradeLevel(?array $classObj): ?string
{
    if (!is_array($classObj)) {
        return null;
    }
    $check = static function (string $raw): ?string {
        $s = strtoupper(trim($raw));
        if ($s === '') {
            return null;
        }
        if (preg_match('/\b(XII|XI|X|12|11|10)\b/', $s) === 1) {
            return 'OTHER';
        }
        if (preg_match('/(?:^|[\s\-_\/(])(IX|9)(?=[A-Z\s\-_\/.)]|$)/', $s) === 1 || preg_match('/\bKELAS\s*(IX|9)\b/', $s) === 1) {
            return '9';
        }
        if (preg_match('/(?:^|[\s\-_\/(])(VIII|8)(?=[A-Z\s\-_\/.)]|$)/', $s) === 1 || preg_match('/\bKELAS\s*(VIII|8)\b/', $s) === 1) {
            return '8';
        }
        if (preg_match('/(?:^|[\s\-_\/(])(VII|7)(?=[A-Z\s\-_\/.)]|$)/', $s) === 1 || preg_match('/\bKELAS\s*(VII|7)\b/', $s) === 1) {
            return '7';
        }
        if (preg_match('/\b(VI|V|IV|III|II|I|[1-6])\b/', $s) === 1) {
            return 'OTHER';
        }
        return null;
    };
    $fromGrade = $check((string)($classObj['gradeLevel'] ?? ''));
    if ($fromGrade === '7' || $fromGrade === '8' || $fromGrade === '9') {
        return $fromGrade;
    }
    if ($fromGrade === 'OTHER') {
        return null;
    }
    $fromName = $check((string)($classObj['name'] ?? ''));
    if ($fromName === '7' || $fromName === '8' || $fromName === '9') {
        return $fromName;
    }
    return null;
}

function sksdResolveSourceStudentIdsForTarget(array $targetStu, array $sourceStudents): array
{
    $ids = [(string)($targetStu['id'] ?? '')];
    $normNis = mb_strtolower(trim((string)($targetStu['nis'] ?? '')));
    $normNisn = mb_strtolower(trim((string)($targetStu['nisn'] ?? '')));
    $normName = mb_strtolower(trim((string)($targetStu['name'] ?? '')));

    foreach ($sourceStudents as $src) {
        $srcId = (string)($src['id'] ?? '');
        if ($srcId === '' || $srcId === (string)($targetStu['id'] ?? '')) {
            continue;
        }
        $srcNis = mb_strtolower(trim((string)($src['nis'] ?? '')));
        $srcNisn = mb_strtolower(trim((string)($src['nisn'] ?? '')));
        if ($normNis !== '' && $srcNis !== '' && $normNis === $srcNis) {
            $ids[] = $srcId;
            continue;
        }
        if ($normNisn !== '' && $srcNisn !== '' && $normNisn === $srcNisn) {
            $ids[] = $srcId;
            continue;
        }
        if ($normNis === '' && $normName !== '' && mb_strtolower(trim((string)($src['name'] ?? ''))) === $normName) {
            $ids[] = $srcId;
        }
    }

    return array_values(array_unique(array_filter($ids, static fn (string $v): bool => $v !== '')));
}

function sksdNormalizeTkaSemesterFilter(?string $raw): string
{
    $val = mb_strtolower(trim((string)$raw));
    if ($val === 'ganjil' || $val === 'semester 1 (ganjil)' || $val === '1') {
        return 'Ganjil';
    }
    if ($val === 'genap' || $val === 'semester 2 (genap)' || $val === '2') {
        return 'Genap';
    }
    return 'ALL';
}

function sksdStsSemToAcademicSem(?string $sem): ?string
{
    $lower = mb_strtolower(trim((string)$sem));
    if ($lower === '') {
        return null;
    }
    if (str_contains($lower, 'genap') || $lower === '2') {
        return 'Genap';
    }
    if (str_contains($lower, 'ganjil') || $lower === '1') {
        return 'Ganjil';
    }
    return null;
}

function sksdCountFilledSemesterScores(array $record): int
{
    $scores = is_array($record['scores'] ?? null) ? $record['scores'] : [];
    $count = 0;
    foreach ($scores as $v) {
        if ($v !== null && $v !== '' && (is_int($v) || is_float($v) || is_numeric($v)) && is_finite((float)$v)) {
            $count++;
        }
    }
    return $count;
}

function sksdHasAnyTkaValues(?array $tkaRec): bool
{
    if (!is_array($tkaRec)) {
        return false;
    }
    if (isset($tkaRec['tkaMat']) && $tkaRec['tkaMat'] !== null && is_numeric($tkaRec['tkaMat'])) {
        return true;
    }
    if (isset($tkaRec['tkaBin']) && $tkaRec['tkaBin'] !== null && is_numeric($tkaRec['tkaBin'])) {
        return true;
    }
    $subjects = is_array($tkaRec['subjects'] ?? null) ? $tkaRec['subjects'] : [];
    foreach (sksdGetTkaSubjectKeys() as $subKey) {
        $sub = is_array($subjects[$subKey] ?? null) ? $subjects[$subKey] : [];
        foreach (['s1', 's2', 's3', 's4', 's5'] as $slot) {
            if (isset($sub[$slot]) && $sub[$slot] !== null && is_numeric($sub[$slot])) {
                return true;
            }
        }
    }
    return false;
}

function sksdLoadTkaDatasetForPeriod(array $state, array $period): ?array
{
    $activePeriodId = (string)($state['activeAcademicYearId'] ?? '');
    if (($period['id'] ?? '') === $activePeriodId) {
        return [
            'period' => $period,
            'classes' => is_array($state['classes'] ?? null) ? $state['classes'] : [],
            'students' => is_array($state['students'] ?? null) ? $state['students'] : [],
            'semesterScores' => is_array($state['semesterScores'] ?? null) ? $state['semesterScores'] : [],
            'tkaScores' => is_array($state['tkaScores'] ?? null) ? $state['tkaScores'] : [],
            'restrictYear' => '',
            'restrictSemester' => '',
        ];
    }

    $snap = SchoolRepository::readPeriodSnapshot((string)($period['id'] ?? ''));
    if ($snap === null) {
        return null;
    }

    return [
        'period' => $period,
        'classes' => is_array($snap['classes'] ?? null) ? $snap['classes'] : [],
        'students' => is_array($snap['students'] ?? null) ? $snap['students'] : [],
        'semesterScores' => is_array($snap['semesterScores'] ?? null) ? $snap['semesterScores'] : [],
        'tkaScores' => is_array($snap['tkaScores'] ?? null) ? $snap['tkaScores'] : [],
        'restrictYear' => '',
        'restrictSemester' => '',
    ];
}

function sksdFilterDatasetSemesterRecords(array $dataset, string $semesterFilter): array
{
    $restrictYear = (string)($dataset['restrictYear'] ?? '');
    $restrictSemester = (string)($dataset['restrictSemester'] ?? '');
    $out = [];
    foreach (($dataset['semesterScores'] ?? []) as $rec) {
        if ($restrictYear !== '' && trim((string)($rec['academicYear'] ?? '')) !== $restrictYear) {
            continue;
        }
        $recSem = sksdStsSemToAcademicSem((string)($rec['semester'] ?? ''));
        if ($restrictSemester !== '' && $recSem !== $restrictSemester) {
            continue;
        }
        if ($semesterFilter !== 'ALL' && $recSem !== $semesterFilter) {
            continue;
        }
        $out[] = $rec;
    }
    return $out;
}

function sksdFindBestSemesterScoreRecord(array $records, array $candidateStudentIds, ?string $preferredSemester = null): ?array
{
    $idMap = array_flip($candidateStudentIds);
    $matching = [];
    foreach ($records as $r) {
        $sid = (string)($r['studentId'] ?? '');
        if ($sid !== '' && isset($idMap[$sid])) {
            $matching[] = $r;
        }
    }
    if (count($matching) === 0) {
        return null;
    }

    usort($matching, static function (array $a, array $b) use ($preferredSemester): int {
        $cntA = sksdCountFilledSemesterScores($a);
        $cntB = sksdCountFilledSemesterScores($b);
        $filledA = $cntA > 0 ? 1 : 0;
        $filledB = $cntB > 0 ? 1 : 0;
        if ($filledA !== $filledB) {
            return $filledB - $filledA;
        }
        if ($preferredSemester !== null) {
            $aPref = (($a['semester'] ?? '') === $preferredSemester) ? 1 : 0;
            $bPref = (($b['semester'] ?? '') === $preferredSemester) ? 1 : 0;
            if ($aPref !== $bPref) {
                return $bPref - $aPref;
            }
        }
        if ($cntB !== $cntA) {
            return $cntB - $cntA;
        }
        return strcmp((string)($b['updatedAt'] ?? ''), (string)($a['updatedAt'] ?? ''));
    });

    return $matching[0];
}

function sksdFindBestTkaScoreRecord(array $records, array $candidateStudentIds): ?array
{
    $idMap = array_flip($candidateStudentIds);
    foreach ($records as $r) {
        $sid = (string)($r['studentId'] ?? '');
        if ($sid !== '' && isset($idMap[$sid])) {
            return $r;
        }
    }
    return null;
}

function sksdResolveTkaSourceDatasets(array $state, string $rawSourceKey, string $rawPeriodId, string $semesterFilter): array
{
    $allPeriods = SchoolRepository::getAllKnownAcademicPeriods($state);
    $activePeriodId = (string)($state['activeAcademicYearId'] ?? '');
    $activeYear = (string)($state['activeAcademicYear'] ?? '');
    $activeSem = (($state['activeSemester'] ?? '') === 'Genap') ? 'Genap' : 'Ganjil';

    $periodById = [];
    foreach ($allPeriods as $p) {
        $periodById[(string)$p['id']] = $p;
    }

    $sourceKey = trim($rawSourceKey);

    if ($sourceKey === '__PREVIOUS_ALL__') {
        $datasets = [];
        foreach ($allPeriods as $p) {
            if (($p['id'] ?? '') === $activePeriodId) {
                continue;
            }
            $ds = sksdLoadTkaDatasetForPeriod($state, $p);
            if ($ds !== null) {
                $datasets[] = $ds;
            }
        }

        if ($activePeriodId !== '' && isset($periodById[$activePeriodId])) {
            $activePeriod = $periodById[$activePeriodId];
            $historicalRecs = [];
            foreach (($state['semesterScores'] ?? []) as $rec) {
                if (sksdCountFilledSemesterScores($rec) === 0) {
                    continue;
                }
                $recYear = trim((string)($rec['academicYear'] ?? ''));
                $recSem = sksdStsSemToAcademicSem((string)($rec['semester'] ?? ''));
                if (($recYear !== '' && $recYear !== $activeYear) || ($recSem !== null && $recSem !== $activeSem)) {
                    $historicalRecs[] = $rec;
                }
            }
            if (count($historicalRecs) > 0) {
                $datasets[] = [
                    'period' => $activePeriod,
                    'classes' => is_array($state['classes'] ?? null) ? $state['classes'] : [],
                    'students' => is_array($state['students'] ?? null) ? $state['students'] : [],
                    'semesterScores' => $historicalRecs,
                    'tkaScores' => [],
                    'restrictYear' => '',
                    'restrictSemester' => '',
                ];
            }
        }

        return [
            'ok' => true,
            'datasets' => $datasets,
            'resolvedPeriodId' => $datasets[0]['period']['id'] ?? $activePeriodId,
            'displayYear' => 'Semua Tahun Sebelumnya',
            'displaySemester' => $semesterFilter === 'ALL' ? 'Semua' : $semesterFilter,
            'isPreviousScope' => true,
        ];
    }

    if (str_starts_with($sourceKey, 'record:')) {
        $bodyPart = substr($sourceKey, strlen('record:'));
        $parts = explode('__', $bodyPart);
        $pid = $parts[0] ?? $activePeriodId;
        $recYear = $parts[1] ?? '';
        $recSemRaw = (($parts[2] ?? '') === 'Genap') ? 'Genap' : ((($parts[2] ?? '') === 'Ganjil') ? 'Ganjil' : '');
        if (!isset($periodById[$pid])) {
            return ['ok' => false, 'status' => 404, 'error' => 'Periode sumber arsip nilai tidak ditemukan.'];
        }
        $period = $periodById[$pid];
        $ds = sksdLoadTkaDatasetForPeriod($state, $period);
        if ($ds === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Snapshot data periode sumber tidak ditemukan.'];
        }
        $ds['restrictYear'] = $recYear;
        $ds['restrictSemester'] = $recSemRaw;

        return [
            'ok' => true,
            'datasets' => [$ds],
            'resolvedPeriodId' => (string)$period['id'],
            'displayYear' => $recYear !== '' ? $recYear : (string)$period['year'],
            'displaySemester' => $semesterFilter !== 'ALL' ? $semesterFilter : ($recSemRaw !== '' ? $recSemRaw : (string)$period['semester']),
            'isPreviousScope' => (($period['id'] !== $activePeriodId)
                || ($recYear !== '' && $recYear !== $activeYear)
                || ($recSemRaw !== '' && $recSemRaw !== $activeSem)),
        ];
    }

    $explicitPid = str_starts_with($sourceKey, 'period:')
        ? substr($sourceKey, strlen('period:'))
        : trim($rawPeriodId);
    $resolvedPid = ($explicitPid === 'active' || $explicitPid === '') ? $activePeriodId : $explicitPid;

    if (!isset($periodById[$resolvedPid])) {
        return ['ok' => false, 'status' => 404, 'error' => 'Periode tahun pelajaran sumber tidak ditemukan.'];
    }
    $period = $periodById[$resolvedPid];
    $ds = sksdLoadTkaDatasetForPeriod($state, $period);
    if ($ds === null) {
        return ['ok' => false, 'status' => 404, 'error' => 'Snapshot data periode sumber tidak ditemukan.'];
    }

    return [
        'ok' => true,
        'datasets' => [$ds],
        'resolvedPeriodId' => (string)$period['id'],
        'displayYear' => (string)$period['year'],
        'displaySemester' => $semesterFilter !== 'ALL' ? $semesterFilter : (string)$period['semester'],
        'isPreviousScope' => ($period['id'] !== $activePeriodId),
    ];
}

function sksdFindPeriodById(array $periods, string $id): ?array
{
    foreach ($periods as $p) {
        if ((string)($p['id'] ?? '') === $id) {
            return $p;
        }
    }
    return null;
}

function handleAcademicAndPullApi(
    string $action,
    string $method,
    array $me,
    array $body,
    callable $requireAdmin,
    callable $requireStaff
): bool {
    $handledActions = [
        'academic_years_list',
        'academic_years_create',
        'academic_years_update',
        'academic_years_activate',
        'academic_years_switch_semester',
        'academic_years_delete',
        'academic_years_master_preview',
        'classes_promote_pull',
        'tka_pull_sources',
        'tka_pull_preview',
        'tka_pull_from_semester',
    ];
    if (!in_array($action, $handledActions, true)) {
        return false;
    }

    $method = strtoupper($method);
    $isGetAllowed = in_array($action, [
        'academic_years_list',
        'academic_years_master_preview',
        'tka_pull_sources',
        'tka_pull_preview',
    ], true);
    if ($method !== 'POST' && !($method === 'GET' && $isGetAllowed)) {
        jsonResponse(['error' => 'Metode HTTP tidak didukung.'], 405);
    }

    // 1. academic_years_list
    if ($action === 'academic_years_list') {
        $requireStaff();
        $state = SchoolRepository::getFullState();
        $stats = SchoolRepository::computeAcademicYearStats($state);
        $activeId = (string)($state['activeAcademicYearId'] ?? '');
        $items = [];
        foreach (($state['academicYears'] ?? []) as $p) {
            if (($p['id'] ?? '') === $activeId) {
                $p['isActive'] = true;
                $p['stats'] = $stats;
            } else {
                $p['isActive'] = false;
            }
            $items[] = $p;
        }
        jsonResponse([
            'activeAcademicYearId' => $activeId !== '' ? $activeId : ($items[0]['id'] ?? ''),
            'activeAcademicYear' => (string)($state['activeAcademicYear'] ?? ($items[0]['year'] ?? '2026/2027')),
            'activeSemester' => (string)($state['activeSemester'] ?? 'Ganjil'),
            'items' => $items,
        ]);
    }

    // 2. academic_years_create
    if ($action === 'academic_years_create') {
        $requireAdmin();
        $state = SchoolRepository::getFullState();
        $year = trim((string)($body['year'] ?? ''));
        if ($year === '') {
            jsonResponse(['error' => 'Tahun Pelajaran wajib diisi (contoh: 2026/2027).'], 400);
        }
        $semester = (($body['semester'] ?? '') === 'Genap') ? 'Genap' : 'Ganjil';
        $periods = is_array($state['academicYears'] ?? null) ? $state['academicYears'] : [];
        foreach ($periods as $p) {
            if (mb_strtolower(trim((string)($p['year'] ?? ''))) === mb_strtolower($year)
                && (($p['semester'] ?? '') === $semester)) {
                jsonResponse(['error' => "Tahun Pelajaran {$year} Semester {$semester} sudah terdaftar."], 400);
            }
        }

        $rawMode = (string)($body['initMode'] ?? 'copy-master');
        $initMode = ($rawMode === 'copy-all' || $rawMode === 'empty') ? $rawMode : 'copy-master';

        $sourceState = $state;
        $sourcePeriodId = trim((string)($body['sourcePeriodId'] ?? ''));
        if ($sourcePeriodId !== '' && $sourcePeriodId !== ($state['activeAcademicYearId'] ?? '')) {
            $snap = SchoolRepository::readPeriodSnapshot($sourcePeriodId);
            if ($snap !== null) {
                $sourceState = array_merge(SchoolRepository::emptyState(), $snap);
                $sourceState['loginSettings'] = $state['loginSettings'];
                $sourceState['autoBackupSettings'] = $state['autoBackupSettings'];
            }
        }

        $snapshotState = SchoolRepository::buildInitialStateForNewPeriod($sourceState, $year, $semester, $initMode);
        $nowIso = date(DATE_ATOM);
        $newPeriod = [
            'id' => uid('tp'),
            'year' => $year,
            'semester' => $semester,
            'isActive' => false,
            'description' => trim((string)($body['description'] ?? '')),
            'createdAt' => $nowIso,
            'updatedAt' => $nowIso,
            'stats' => SchoolRepository::computeAcademicYearStats($snapshotState),
        ];

        SchoolRepository::writePeriodSnapshot($newPeriod['id'], $snapshotState);
        $periods[] = $newPeriod;
        $norm = SchoolRepository::persistAcademicSettings(
            $periods,
            (string)($state['activeAcademicYearId'] ?? ''),
            (string)($state['activeAcademicYear'] ?? '2026/2027'),
            (string)($state['activeSemester'] ?? 'Ganjil')
        );

        if (!empty($body['isActive'])) {
            $nextState = SchoolRepository::activateAcademicPeriod($newPeriod['id']);
            $savedPeriod = sksdFindPeriodById($nextState['academicYears'] ?? [], $newPeriod['id']) ?: $newPeriod;
            jsonResponse([
                'ok' => true,
                'period' => $savedPeriod,
                'activeAcademicYearId' => $nextState['activeAcademicYearId'],
                'activeAcademicYear' => $nextState['activeAcademicYear'],
                'activeSemester' => $nextState['activeSemester'],
                'items' => $nextState['academicYears'] ?? [],
            ], 201);
        }

        jsonResponse([
            'ok' => true,
            'period' => $newPeriod,
            'activeAcademicYearId' => $norm['activeAcademicYearId'],
            'activeAcademicYear' => $norm['activeAcademicYear'],
            'activeSemester' => $norm['activeSemester'],
            'items' => $norm['academicYears'],
        ], 201);
    }

    // 3. academic_years_update
    if ($action === 'academic_years_update') {
        $requireAdmin();
        $state = SchoolRepository::getFullState();
        $id = trim((string)($body['id'] ?? ''));
        $periods = is_array($state['academicYears'] ?? null) ? $state['academicYears'] : [];
        $current = sksdFindPeriodById($periods, $id);
        if ($current === null) {
            jsonResponse(['error' => 'Periode tahun pelajaran tidak ditemukan.'], 404);
        }

        $nextYear = (isset($body['year']) && is_string($body['year']) && trim($body['year']) !== '')
            ? trim($body['year'])
            : (string)$current['year'];
        $nextSemester = (($body['semester'] ?? '') === 'Genap' || ($body['semester'] ?? '') === 'Ganjil')
            ? (string)$body['semester']
            : (string)$current['semester'];

        foreach ($periods as $p) {
            if (($p['id'] ?? '') !== $id
                && mb_strtolower(trim((string)($p['year'] ?? ''))) === mb_strtolower($nextYear)
                && (($p['semester'] ?? '') === $nextSemester)) {
                jsonResponse(['error' => "Kombinasi Tahun Pelajaran {$nextYear} Semester {$nextSemester} sudah ada."], 400);
            }
        }

        $nowIso = date(DATE_ATOM);
        $updatedPeriod = $current;
        $updatedPeriod['year'] = $nextYear;
        $updatedPeriod['semester'] = $nextSemester;
        if (array_key_exists('description', $body) && is_string($body['description'])) {
            $updatedPeriod['description'] = trim($body['description']);
        }
        $updatedPeriod['updatedAt'] = $nowIso;

        $nextPeriods = array_map(
            static fn (array $p): array => (($p['id'] ?? '') === $id) ? $updatedPeriod : $p,
            $periods
        );

        $activeId = (string)($state['activeAcademicYearId'] ?? '');
        $activeYear = (string)($state['activeAcademicYear'] ?? '2026/2027');
        $activeSem = (string)($state['activeSemester'] ?? 'Ganjil');

        if ($id === $activeId) {
            $activeYear = $nextYear;
            $activeSem = $nextSemester;
            $syncedSts = SchoolRepository::syncStsSettingsWithPeriod(
                $state['stsSettings'] ?? [],
                $nextYear,
                $nextSemester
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
        } else {
            $snap = SchoolRepository::readPeriodSnapshot($id);
            if ($snap !== null) {
                $snap['stsSettings'] = SchoolRepository::syncStsSettingsWithPeriod(
                    is_array($snap['stsSettings'] ?? null) ? $snap['stsSettings'] : ($state['stsSettings'] ?? []),
                    $nextYear,
                    $nextSemester
                );
                SchoolRepository::writePeriodSnapshot($id, $snap);
            }
        }

        $norm = SchoolRepository::persistAcademicSettings($nextPeriods, $activeId, $activeYear, $activeSem);

        if (!empty($body['isActive']) && $id !== $activeId) {
            $nextState = SchoolRepository::activateAcademicPeriod($id);
            jsonResponse([
                'ok' => true,
                'period' => sksdFindPeriodById($nextState['academicYears'] ?? [], $id) ?: $updatedPeriod,
                'activeAcademicYearId' => $nextState['activeAcademicYearId'],
                'activeAcademicYear' => $nextState['activeAcademicYear'],
                'activeSemester' => $nextState['activeSemester'],
                'items' => $nextState['academicYears'] ?? [],
            ]);
        }

        jsonResponse([
            'ok' => true,
            'period' => sksdFindPeriodById($norm['academicYears'], $id) ?: $updatedPeriod,
            'activeAcademicYearId' => $norm['activeAcademicYearId'],
            'activeAcademicYear' => $norm['activeAcademicYear'],
            'activeSemester' => $norm['activeSemester'],
            'items' => $norm['academicYears'],
        ]);
    }

    // 4. academic_years_activate
    if ($action === 'academic_years_activate') {
        $requireAdmin();
        $id = trim((string)($body['id'] ?? ''));
        if ($id === '') {
            jsonResponse(['error' => 'ID periode wajib diisi.'], 400);
        }
        try {
            $nextState = SchoolRepository::activateAcademicPeriod($id);
            jsonResponse([
                'ok' => true,
                'period' => sksdFindPeriodById($nextState['academicYears'] ?? [], $id),
                'activeAcademicYearId' => $nextState['activeAcademicYearId'],
                'activeAcademicYear' => $nextState['activeAcademicYear'],
                'activeSemester' => $nextState['activeSemester'],
                'items' => $nextState['academicYears'] ?? [],
            ]);
        } catch (Throwable $e) {
            jsonResponse(['error' => $e->getMessage()], 404);
        }
    }

    // 5. academic_years_switch_semester
    if ($action === 'academic_years_switch_semester') {
        $requireAdmin();
        $state = SchoolRepository::getFullState();
        $targetSemester = (($body['semester'] ?? '') === 'Genap') ? 'Genap' : 'Ganjil';
        $currentYear = (string)($state['activeAcademicYear'] ?? '2026/2027');
        $periods = is_array($state['academicYears'] ?? null) ? $state['academicYears'] : [];

        $existing = null;
        foreach ($periods as $p) {
            if (mb_strtolower(trim((string)($p['year'] ?? ''))) === mb_strtolower(trim($currentYear))
                && (($p['semester'] ?? '') === $targetSemester)) {
                $existing = $p;
                break;
            }
        }

        if ($existing !== null) {
            if (($existing['id'] ?? '') === ($state['activeAcademicYearId'] ?? '')) {
                jsonResponse([
                    'ok' => true,
                    'created' => false,
                    'period' => $existing,
                    'activeAcademicYearId' => $state['activeAcademicYearId'],
                    'activeAcademicYear' => $state['activeAcademicYear'],
                    'activeSemester' => $state['activeSemester'],
                    'items' => $periods,
                ]);
            }
            $nextState = SchoolRepository::activateAcademicPeriod((string)$existing['id']);
            jsonResponse([
                'ok' => true,
                'created' => false,
                'period' => sksdFindPeriodById($nextState['academicYears'] ?? [], (string)$existing['id']) ?: $existing,
                'activeAcademicYearId' => $nextState['activeAcademicYearId'],
                'activeAcademicYear' => $nextState['activeAcademicYear'],
                'activeSemester' => $nextState['activeSemester'],
                'items' => $nextState['academicYears'] ?? [],
            ]);
        }

        $rawMode = (string)($body['initMode'] ?? 'copy-master');
        $initMode = ($rawMode === 'copy-all' || $rawMode === 'empty') ? $rawMode : 'copy-master';
        $snapshotState = SchoolRepository::buildInitialStateForNewPeriod($state, $currentYear, $targetSemester, $initMode);
        $nowIso = date(DATE_ATOM);
        $newPeriod = [
            'id' => uid('tp'),
            'year' => $currentYear,
            'semester' => $targetSemester,
            'isActive' => false,
            'description' => "Semester {$targetSemester} Tahun Pelajaran {$currentYear}",
            'createdAt' => $nowIso,
            'updatedAt' => $nowIso,
            'stats' => SchoolRepository::computeAcademicYearStats($snapshotState),
        ];
        SchoolRepository::writePeriodSnapshot($newPeriod['id'], $snapshotState);
        $periods[] = $newPeriod;
        SchoolRepository::persistAcademicSettings(
            $periods,
            (string)($state['activeAcademicYearId'] ?? ''),
            $currentYear,
            (string)($state['activeSemester'] ?? 'Ganjil')
        );
        $nextState = SchoolRepository::activateAcademicPeriod($newPeriod['id']);
        jsonResponse([
            'ok' => true,
            'created' => true,
            'period' => sksdFindPeriodById($nextState['academicYears'] ?? [], $newPeriod['id']) ?: $newPeriod,
            'activeAcademicYearId' => $nextState['activeAcademicYearId'],
            'activeAcademicYear' => $nextState['activeAcademicYear'],
            'activeSemester' => $nextState['activeSemester'],
            'items' => $nextState['academicYears'] ?? [],
        ]);
    }

    // 6. academic_years_delete
    if ($action === 'academic_years_delete') {
        $requireAdmin();
        $state = SchoolRepository::getFullState();
        $id = trim((string)($body['id'] ?? ''));
        $periods = is_array($state['academicYears'] ?? null) ? $state['academicYears'] : [];
        if (count($periods) <= 1) {
            jsonResponse(['error' => 'Minimal harus terdapat satu periode tahun pelajaran.'], 400);
        }
        $target = sksdFindPeriodById($periods, $id);
        if ($target === null) {
            jsonResponse(['error' => 'Periode tahun pelajaran tidak ditemukan.'], 404);
        }
        if (!empty($target['isActive']) || $id === ($state['activeAcademicYearId'] ?? '')) {
            jsonResponse(['error' => 'Periode yang sedang aktif tidak dapat dihapus. Aktifkan periode lain terlebih dahulu.'], 400);
        }
        $filtered = array_values(array_filter(
            $periods,
            static fn (array $p): bool => ($p['id'] ?? '') !== $id
        ));
        SchoolRepository::deletePeriodSnapshot($id);
        $norm = SchoolRepository::persistAcademicSettings(
            $filtered,
            (string)($state['activeAcademicYearId'] ?? ''),
            (string)($state['activeAcademicYear'] ?? '2026/2027'),
            (string)($state['activeSemester'] ?? 'Ganjil')
        );
        jsonResponse([
            'ok' => true,
            'activeAcademicYearId' => $norm['activeAcademicYearId'],
            'activeAcademicYear' => $norm['activeAcademicYear'],
            'activeSemester' => $norm['activeSemester'],
            'items' => $norm['academicYears'],
        ]);
    }

    // 7. academic_years_master_preview
    if ($action === 'academic_years_master_preview') {
        $requireStaff();
        $state = SchoolRepository::getFullState();
        $id = trim((string)($_GET['id'] ?? $body['id'] ?? ''));
        $period = sksdFindPeriodById($state['academicYears'] ?? [], $id);
        if ($period === null) {
            jsonResponse(['error' => 'Periode tahun pelajaran tidak ditemukan.'], 404);
        }
        if ($id === ($state['activeAcademicYearId'] ?? '')) {
            $classes = is_array($state['classes'] ?? null) ? $state['classes'] : [];
            $students = is_array($state['students'] ?? null) ? $state['students'] : [];
        } else {
            $snap = SchoolRepository::readPeriodSnapshot($id);
            if ($snap === null) {
                jsonResponse(['error' => 'Snapshot data periode tahun pelajaran tidak ditemukan.'], 404);
            }
            $classes = is_array($snap['classes'] ?? null) ? $snap['classes'] : [];
            $students = is_array($snap['students'] ?? null) ? $snap['students'] : [];
        }
        jsonResponse([
            'periodId' => (string)$period['id'],
            'year' => (string)$period['year'],
            'semester' => (string)$period['semester'],
            'classes' => array_values($classes),
            'students' => array_values($students),
        ]);
    }

    // 8. classes_promote_pull
    if ($action === 'classes_promote_pull') {
        $requireStaff();
        $state = SchoolRepository::getFullState();
        $sourcePeriodId = trim((string)($body['sourcePeriodId'] ?? ''));
        $mappings = is_array($body['mappings'] ?? null) ? $body['mappings'] : [];
        if ($sourcePeriodId === '') {
            jsonResponse(['error' => 'Periode sumber wajib dipilih.'], 400);
        }
        $sourcePeriod = sksdFindPeriodById($state['academicYears'] ?? [], $sourcePeriodId);
        if ($sourcePeriod === null) {
            jsonResponse(['error' => 'Periode tahun pelajaran sumber tidak ditemukan.'], 404);
        }
        if (count($mappings) === 0) {
            jsonResponse(['error' => 'Daftar pemetaan kelas tidak boleh kosong.'], 400);
        }

        $activePeriodId = (string)($state['activeAcademicYearId'] ?? '');
        if ($sourcePeriodId === $activePeriodId) {
            $sourceClasses = is_array($state['classes'] ?? null) ? $state['classes'] : [];
            $sourceStudents = is_array($state['students'] ?? null) ? $state['students'] : [];
        } else {
            $snap = SchoolRepository::readPeriodSnapshot($sourcePeriodId);
            if ($snap === null) {
                jsonResponse(['error' => 'Snapshot data periode sumber tidak ditemukan.'], 404);
            }
            $sourceClasses = is_array($snap['classes'] ?? null) ? $snap['classes'] : [];
            $sourceStudents = is_array($snap['students'] ?? null) ? $snap['students'] : [];
        }

        $effectiveMergeMode = ($sourcePeriodId === $activePeriodId)
            ? 'replace'
            : ((($body['mergeMode'] ?? '') === 'merge') ? 'merge' : 'replace');

        $nextClasses = ($effectiveMergeMode === 'merge') ? (is_array($state['classes'] ?? null) ? $state['classes'] : []) : [];
        $nextStudents = ($effectiveMergeMode === 'merge') ? (is_array($state['students'] ?? null) ? $state['students'] : []) : [];

        $usedClassIds = [];
        foreach ($nextClasses as $c) {
            if (!empty($c['id'])) {
                $usedClassIds[(string)$c['id']] = true;
            }
        }
        $usedStudentIds = [];
        foreach ($nextStudents as $s) {
            if (!empty($s['id'])) {
                $usedStudentIds[(string)$s['id']] = true;
            }
        }
        $sourceClassById = [];
        foreach ($sourceClasses as $sc) {
            if (!empty($sc['id'])) {
                $sourceClassById[(string)$sc['id']] = $sc;
            }
        }

        $classIdMap = [];
        $studentIdMap = [];
        $promotedClassCount = 0;
        $deletedClassCount = 0;
        $promotedStudentCount = 0;
        $removedStudentCount = 0;
        $targetAcademicYear = (string)($state['activeAcademicYear'] ?? '2026/2027');

        foreach ($mappings as $mapping) {
            if (!is_array($mapping) || empty($mapping['sourceClassId'])) {
                continue;
            }
            $srcClsId = (string)$mapping['sourceClassId'];
            if (!isset($sourceClassById[$srcClsId])) {
                continue;
            }
            $srcCls = $sourceClassById[$srcClsId];
            $classStudents = array_values(array_filter(
                $sourceStudents,
                static fn (array $s): bool => (string)($s['classId'] ?? '') === $srcClsId
            ));

            if (($mapping['action'] ?? '') === 'delete') {
                $deletedClassCount++;
                $removedStudentCount += count($classStudents);
                continue;
            }

            $targetClassName = trim((string)($mapping['targetClassName'] ?? '')) ?: (string)$srcCls['name'];
            $targetGradeLevel = trim((string)($mapping['targetGradeLevel'] ?? '')) ?: (string)$srcCls['gradeLevel'];

            $existingTargetClass = null;
            if ($effectiveMergeMode === 'merge') {
                foreach ($nextClasses as $nc) {
                    if (mb_strtolower(trim((string)($nc['name'] ?? ''))) === mb_strtolower($targetClassName)
                        && mb_strtolower(trim((string)($nc['gradeLevel'] ?? ''))) === mb_strtolower($targetGradeLevel)) {
                        $existingTargetClass = $nc;
                        break;
                    }
                }
            }

            if ($existingTargetClass !== null) {
                $targetClassId = (string)$existingTargetClass['id'];
            } else {
                $targetClassId = !isset($usedClassIds[$srcClsId]) ? $srcClsId : uid('cls');
                $usedClassIds[$targetClassId] = true;
                $newCls = $srcCls;
                $newCls['id'] = $targetClassId;
                $newCls['name'] = $targetClassName;
                $newCls['gradeLevel'] = $targetGradeLevel;
                $newCls['academicYear'] = $targetAcademicYear;
                $nextClasses[] = $newCls;
            }

            $promotedClassCount++;
            $classIdMap[$srcClsId] = $targetClassId;

            foreach ($classStudents as $stu) {
                if (($stu['status'] ?? '') === 'Lulus') {
                    $removedStudentCount++;
                    continue;
                }
                $srcStuId = (string)$stu['id'];
                $normalizedNis = mb_strtolower(trim((string)($stu['nis'] ?? '')));
                $matchedIdx = -1;
                if ($effectiveMergeMode === 'merge' && $normalizedNis !== '') {
                    foreach ($nextStudents as $idx => $exStu) {
                        if (mb_strtolower(trim((string)($exStu['nis'] ?? ''))) === $normalizedNis) {
                            $matchedIdx = $idx;
                            break;
                        }
                    }
                }
                if ($matchedIdx !== -1) {
                    $nextStudents[$matchedIdx]['classId'] = $targetClassId;
                    if (!empty($stu['name'])) {
                        $nextStudents[$matchedIdx]['name'] = $stu['name'];
                    }
                    if (!empty($stu['nisn'])) {
                        $nextStudents[$matchedIdx]['nisn'] = $stu['nisn'];
                    }
                    if (!empty($stu['gender'])) {
                        $nextStudents[$matchedIdx]['gender'] = $stu['gender'];
                    }
                    if (!empty($stu['parentPhone'])) {
                        $nextStudents[$matchedIdx]['parentPhone'] = $stu['parentPhone'];
                    }
                    if (!empty($stu['status'])) {
                        $nextStudents[$matchedIdx]['status'] = $stu['status'];
                    }
                    $studentIdMap[$srcStuId] = (string)$nextStudents[$matchedIdx]['id'];
                    $promotedStudentCount++;
                    continue;
                }

                $targetStuId = !isset($usedStudentIds[$srcStuId]) ? $srcStuId : uid('stu');
                $usedStudentIds[$targetStuId] = true;
                $newStu = $stu;
                $newStu['id'] = $targetStuId;
                $newStu['classId'] = $targetClassId;
                $nextStudents[] = $newStu;
                $studentIdMap[$srcStuId] = $targetStuId;
                $promotedStudentCount++;
            }
        }

        $validClassIds = [];
        foreach ($nextClasses as $c) {
            $validClassIds[(string)$c['id']] = true;
        }
        $validStudentIds = [];
        foreach ($nextStudents as $s) {
            $validStudentIds[(string)$s['id']] = true;
        }

        $state['classes'] = array_values($nextClasses);
        $state['students'] = array_values($nextStudents);
        $state['homeroomTeachers'] = array_map(static function (array $t) use ($classIdMap, $validClassIds): array {
            $cid = (string)($t['classId'] ?? '');
            if ($cid === '') {
                return $t;
            }
            if (isset($classIdMap[$cid]) && isset($validClassIds[$classIdMap[$cid]])) {
                $t['classId'] = $classIdMap[$cid];
            } elseif (!isset($validClassIds[$cid])) {
                $t['classId'] = '';
            }
            return $t;
        }, is_array($state['homeroomTeachers'] ?? null) ? $state['homeroomTeachers'] : []);

        $updatedUsers = [];
        foreach (is_array($state['users'] ?? null) ? $state['users'] : [] as $u) {
            $nextClassId = $u['classId'] ?? null;
            $nextStudentId = $u['studentId'] ?? null;
            if (!empty($nextClassId)) {
                $cidStr = (string)$nextClassId;
                if (isset($classIdMap[$cidStr]) && isset($validClassIds[$classIdMap[$cidStr]])) {
                    $nextClassId = $classIdMap[$cidStr];
                } elseif (!isset($validClassIds[$cidStr])) {
                    $nextClassId = null;
                }
            }
            if (!empty($nextStudentId)) {
                $sidStr = (string)$nextStudentId;
                if (isset($studentIdMap[$sidStr]) && isset($validStudentIds[$studentIdMap[$sidStr]])) {
                    $nextStudentId = $studentIdMap[$sidStr];
                } elseif (!isset($validStudentIds[$sidStr])) {
                    $nextStudentId = null;
                }
            }
            $u['classId'] = $nextClassId ?: null;
            $u['studentId'] = $nextStudentId ?: null;
            if ($u['classId'] === null) {
                unset($u['classId']);
            }
            if ($u['studentId'] === null) {
                unset($u['studentId']);
            }
            $updatedUsers[] = $u;
        }
        $state['users'] = $updatedUsers;

        if ($effectiveMergeMode === 'replace') {
            $state['absences'] = array_values(array_filter(
                $state['absences'] ?? [],
                static fn (array $r): bool => isset($validClassIds[$r['classId'] ?? ''], $validStudentIds[$r['studentId'] ?? ''])
            ));
            $state['fullAttendance'] = array_values(array_filter(
                $state['fullAttendance'] ?? [],
                static fn (array $r): bool => isset($validClassIds[$r['classId'] ?? ''])
            ));
            $state['truancies'] = array_values(array_filter(
                $state['truancies'] ?? [],
                static fn (array $r): bool => isset($validClassIds[$r['classId'] ?? ''], $validStudentIds[$r['studentId'] ?? ''])
            ));
            $state['grades'] = array_values(array_filter(
                $state['grades'] ?? [],
                static fn (array $r): bool => isset($validClassIds[$r['classId'] ?? ''], $validStudentIds[$r['studentId'] ?? ''])
            ));
            $state['katrolConfigs'] = array_values(array_filter(
                $state['katrolConfigs'] ?? [],
                static fn (array $r): bool => isset($validClassIds[$r['classId'] ?? ''])
            ));
            $state['disciplineRecords'] = array_values(array_filter(
                $state['disciplineRecords'] ?? [],
                static fn (array $r): bool => isset($validClassIds[$r['classId'] ?? ''], $validStudentIds[$r['studentId'] ?? ''])
            ));
            $state['stsScores'] = array_values(array_filter(
                $state['stsScores'] ?? [],
                static fn (array $r): bool => isset($validClassIds[$r['classId'] ?? ''], $validStudentIds[$r['studentId'] ?? ''])
            ));
            $state['stsAttendance'] = array_values(array_filter(
                $state['stsAttendance'] ?? [],
                static fn (array $r): bool => isset($validClassIds[$r['classId'] ?? ''], $validStudentIds[$r['studentId'] ?? ''])
            ));
            $state['semesterScores'] = array_values(array_filter(
                $state['semesterScores'] ?? [],
                static fn (array $r): bool => isset($validClassIds[$r['classId'] ?? ''], $validStudentIds[$r['studentId'] ?? ''])
            ));
            $state['tkaScores'] = array_values(array_filter(
                $state['tkaScores'] ?? [],
                static fn (array $r): bool => isset($validClassIds[$r['classId'] ?? ''], $validStudentIds[$r['studentId'] ?? ''])
            ));
        }

        SchoolRepository::applyPeriodDataToLiveStorage($state);

        if (Database::isJsonMode()) {
            $master = Database::readJsonShard('master');
            $master['users'] = $updatedUsers;
            Database::writeJsonShard('master', $master);
        } else {
            $pdo = Database::getConnection();
            $uStmt = $pdo->prepare('UPDATE `users` SET `class_id` = ?, `student_id` = ? WHERE `id` = ?');
            foreach ($updatedUsers as $u) {
                if (!empty($u['id'])) {
                    $uStmt->execute([
                        !empty($u['classId']) ? (string)$u['classId'] : null,
                        !empty($u['studentId']) ? (string)$u['studentId'] : null,
                        (string)$u['id'],
                    ]);
                }
            }
        }

        $parts = [
            "{$promotedClassCount} kelas dan {$promotedStudentCount} siswa berhasil ditarik/diproses ke Tahun Pelajaran {$targetAcademicYear}",
        ];
        if ($deletedClassCount > 0) {
            $parts[] = "{$deletedClassCount} kelas tingkat akhir ({$removedStudentCount} siswa) dihapus otomatis";
        } elseif ($removedStudentCount > 0) {
            $parts[] = "{$removedStudentCount} siswa berstatus Lulus tidak disertakan";
        }

        jsonResponse([
            'ok' => true,
            'promotedClassCount' => $promotedClassCount,
            'deletedClassCount' => $deletedClassCount,
            'promotedStudentCount' => $promotedStudentCount,
            'removedStudentCount' => $removedStudentCount,
            'message' => implode(', ', $parts) . '.',
        ]);
    }

    // 9. tka_pull_sources
    if ($action === 'tka_pull_sources') {
        $requireStaff();
        $state = SchoolRepository::getFullState();
        $allPeriods = SchoolRepository::getAllKnownAcademicPeriods($state);
        $activePeriodId = (string)($state['activeAcademicYearId'] ?? '');
        $activeYearStart = SchoolRepository::parseAcademicYearStart((string)($state['activeAcademicYear'] ?? ''));
        $activeSem = (($state['activeSemester'] ?? '') === 'Genap') ? 'Genap' : 'Ganjil';

        $periodOptions = [];
        $seenYearSemester = [];
        $discoveredArchiveOptions = [];
        $nonActiveSemTotal = 0;
        $nonActiveTkaTotal = 0;
        $firstNonActivePeriodId = '';

        foreach ($allPeriods as $p) {
            $pid = (string)($p['id'] ?? '');
            $ds = sksdLoadTkaDatasetForPeriod($state, $p);
            if ($ds === null && $pid !== $activePeriodId) {
                continue;
            }
            $isActive = ($pid === $activePeriodId);
            $pYearStart = SchoolRepository::parseAcademicYearStart((string)($p['year'] ?? ''));
            $isPreviousYear = !$isActive && (
                $pYearStart < $activeYearStart
                || ($pYearStart === $activeYearStart && $activeSem === 'Genap' && (($p['semester'] ?? '') === 'Ganjil'))
            );

            $semWithData = array_values(array_filter(
                $ds['semesterScores'] ?? [],
                static fn (array $r): bool => sksdCountFilledSemesterScores($r) > 0
            ));
            $tkaWithData = array_values(array_filter(
                $ds['tkaScores'] ?? [],
                static fn (array $r): bool => sksdHasAnyTkaValues($r)
            ));

            if (!$isActive) {
                if ($firstNonActivePeriodId === '') {
                    $firstNonActivePeriodId = $pid;
                }
                $nonActiveSemTotal += count($semWithData);
                $nonActiveTkaTotal += count($tkaWithData);
            }

            $pYear = (string)($p['year'] ?? '');
            $pSem = (($p['semester'] ?? '') === 'Genap') ? 'Genap' : 'Ganjil';
            $seenYearSemester[$pYear . '__' . $pSem] = true;

            $suffix = $isActive
                ? 'Periode Aktif'
                : ($isPreviousYear ? 'Tahun Sebelumnya' : 'Periode Lain');

            $periodOptions[] = [
                'key' => 'period:' . $pid,
                'periodId' => $pid,
                'year' => $pYear,
                'semester' => $pSem,
                'label' => "{$pYear} · Semester {$pSem} ({$suffix})",
                'isActivePeriod' => $isActive,
                'isPreviousYear' => !$isActive,
                'semesterScoreCount' => count($semWithData),
                'tkaScoreCount' => count($tkaWithData),
            ];

            if ($ds !== null) {
                $grouped = [];
                foreach ($semWithData as $rec) {
                    $recYear = trim((string)($rec['academicYear'] ?? '')) ?: $pYear;
                    $recSem = sksdStsSemToAcademicSem((string)($rec['semester'] ?? '')) ?: $pSem;
                    $pairKey = $recYear . '__' . $recSem;
                    if (!isset($grouped[$pairKey])) {
                        $grouped[$pairKey] = ['year' => $recYear, 'sem' => $recSem, 'count' => 0];
                    }
                    $grouped[$pairKey]['count']++;
                }
                foreach ($grouped as $pairKey => $info) {
                    if (isset($seenYearSemester[$pairKey])) {
                        continue;
                    }
                    $seenYearSemester[$pairKey] = true;
                    $discoveredArchiveOptions[] = [
                        'key' => "record:{$pid}__{$info['year']}__{$info['sem']}",
                        'periodId' => $pid,
                        'year' => $info['year'],
                        'semester' => $info['sem'],
                        'label' => "{$info['year']} · Semester {$info['sem']} (Arsip Nilai Tersimpan)",
                        'isActivePeriod' => false,
                        'isPreviousYear' => true,
                        'semesterScoreCount' => $info['count'],
                        'tkaScoreCount' => 0,
                    ];
                }
            }
        }

        usort($discoveredArchiveOptions, static function (array $a, array $b): int {
            $yd = SchoolRepository::parseAcademicYearStart((string)$b['year']) - SchoolRepository::parseAcademicYearStart((string)$a['year']);
            if ($yd !== 0) {
                return $yd;
            }
            return ($a['semester'] === 'Genap') ? -1 : 1;
        });

        $nonActiveOpts = array_values(array_filter($periodOptions, static fn (array $o): bool => !$o['isActivePeriod']));
        $activeOpts = array_values(array_filter($periodOptions, static fn (array $o): bool => $o['isActivePeriod']));
        $combinedEntries = array_merge($nonActiveOpts, $discoveredArchiveOptions, $activeOpts);

        $hasPreviousEntries = false;
        $archiveSemTotal = 0;
        foreach ($combinedEntries as $ce) {
            if (!$ce['isActivePeriod']) {
                $hasPreviousEntries = true;
            }
        }
        foreach ($discoveredArchiveOptions as $da) {
            $archiveSemTotal += (int)$da['semesterScoreCount'];
        }

        $sources = [];
        if ($hasPreviousEntries) {
            $sources[] = [
                'key' => '__PREVIOUS_ALL__',
                'periodId' => $firstNonActivePeriodId !== '' ? $firstNonActivePeriodId : $activePeriodId,
                'year' => 'Semua Tahun Sebelumnya',
                'semester' => 'Semua',
                'label' => 'Cari Semua Tahun Pelajaran Sebelumnya (Otomatis)',
                'isActivePeriod' => false,
                'isPreviousYear' => true,
                'semesterScoreCount' => $nonActiveSemTotal + $archiveSemTotal,
                'tkaScoreCount' => $nonActiveTkaTotal,
            ];
        }
        foreach ($combinedEntries as $ce) {
            $sources[] = $ce;
        }

        jsonResponse(['sources' => $sources]);
    }

    // 10. tka_pull_preview
    if ($action === 'tka_pull_preview') {
        $requireStaff();
        $state = SchoolRepository::getFullState();
        $paramId = trim((string)($_GET['id'] ?? $_GET['periodId'] ?? $body['id'] ?? $body['periodId'] ?? ''));
        $sourceKey = trim((string)($_GET['sourceKey'] ?? $body['sourceKey'] ?? ''));
        $semesterFilter = sksdNormalizeTkaSemesterFilter((string)($_GET['sourceSemesterFilter'] ?? $body['sourceSemesterFilter'] ?? ''));

        $resolved = sksdResolveTkaSourceDatasets($state, $sourceKey, $paramId, $semesterFilter);
        if (!$resolved['ok']) {
            jsonResponse(['error' => $resolved['error']], (int)$resolved['status']);
        }

        $classIdParam = trim((string)($_GET['classId'] ?? $body['classId'] ?? 'ALL'));
        $gradeLevelParam = sksdNormalizeTkaPullGradeLevel($_GET['gradeLevel'] ?? $body['gradeLevel'] ?? '');
        $allClasses = is_array($state['classes'] ?? null) ? $state['classes'] : [];
        $classById = [];
        $classNameById = [];
        $matchingGradeClasses = [];
        foreach ($allClasses as $c) {
            $cid = (string)($c['id'] ?? '');
            $classById[$cid] = $c;
            $classNameById[$cid] = (string)($c['name'] ?? '');
            if ($gradeLevelParam !== '' && sksdDetectTkaClassGradeLevel($c) === $gradeLevelParam) {
                $matchingGradeClasses[] = $c;
            }
        }
        $targetClassObj = $allClasses[0] ?? null;
        if ($classIdParam !== '' && $classIdParam !== 'ALL') {
            $targetClassObj = $classById[$classIdParam] ?? $targetClassObj;
        } elseif ($gradeLevelParam !== '') {
            $targetClassObj = $matchingGradeClasses[0] ?? ['gradeLevel' => 'Kelas ' . $gradeLevelParam, 'name' => ''];
        }

        $targetStudents = array_values(array_filter(
            is_array($state['students'] ?? null) ? $state['students'] : [],
            static function (array $s) use ($classIdParam, $gradeLevelParam, $classById): bool {
                if (($s['status'] ?? '') !== 'Aktif') {
                    return false;
                }
                if ($classIdParam !== '' && $classIdParam !== 'ALL') {
                    return (string)($s['classId'] ?? '') === $classIdParam;
                }
                if ($gradeLevelParam !== '') {
                    $cObj = $classById[(string)($s['classId'] ?? '')] ?? null;
                    return sksdDetectTkaClassGradeLevel($cObj) === $gradeLevelParam;
                }
                return true;
            }
        ));
        usort($targetStudents, static fn (array $a, array $b): int => strnatcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? '')));

        $detectedSourceClassObj = null;
        $detectedSourceSem = null;
        $totalFilteredSemRecords = 0;
        $totalTkaRecords = 0;
        $datasetCount = count($resolved['datasets']);

        foreach ($resolved['datasets'] as $ds) {
            $totalFilteredSemRecords += count(sksdFilterDatasetSemesterRecords($ds, $semesterFilter));
            $totalTkaRecords += count($ds['tkaScores'] ?? []);
        }

        $activePakClassIds = SchoolRepository::normalizeSemesterPakClassIds(
            is_array($state['stsSettings']['semesterPakClassIds'] ?? null)
                ? $state['stsSettings']['semesterPakClassIds']
                : []
        );
        $activePakClassSet = array_flip($activePakClassIds);

        $items = [];
        foreach ($targetStudents as $stu) {
            $bestSemRec = null;
            $bestTkaRec = null;

            foreach ($resolved['datasets'] as $ds) {
                $candidateIds = sksdResolveSourceStudentIdsForTarget($stu, $ds['students'] ?? []);
                $filteredSemList = sksdFilterDatasetSemesterRecords($ds, $semesterFilter);
                $dsStudentsById = [];
                foreach (($ds['students'] ?? []) as $dsStu) {
                    $dsStudentsById[(string)$dsStu['id']] = $dsStu;
                }
                $dsClassesById = [];
                foreach (($ds['classes'] ?? []) as $dsCls) {
                    $dsClassesById[(string)$dsCls['id']] = $dsCls;
                }

                if ($bestSemRec === null) {
                    $preferredSem = $semesterFilter === 'Genap'
                        ? 'Semester 2 (Genap)'
                        : ($semesterFilter === 'Ganjil'
                            ? 'Semester 1 (Ganjil)'
                            : ((($ds['period']['semester'] ?? '') === 'Genap') ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)'));
                    $candidateSemRec = sksdFindBestSemesterScoreRecord(
                        $filteredSemList,
                        $candidateIds,
                        ($semesterFilter === 'ALL' && $datasetCount === 1) ? $preferredSem : null
                    );
                    if ($candidateSemRec !== null && sksdCountFilledSemesterScores($candidateSemRec) > 0) {
                        $bestSemRec = $candidateSemRec;
                        if ($detectedSourceSem === null) {
                            $detectedSourceSem = sksdStsSemToAcademicSem((string)($candidateSemRec['semester'] ?? '')) ?: (string)($ds['period']['semester'] ?? 'Ganjil');
                        }
                        if ($detectedSourceClassObj === null) {
                            foreach ($candidateIds as $cidOpt) {
                                if (isset($dsStudentsById[$cidOpt])) {
                                    $srcCid = (string)($dsStudentsById[$cidOpt]['classId'] ?? '');
                                    if (isset($dsClassesById[$srcCid])) {
                                        $detectedSourceClassObj = $dsClassesById[$srcCid];
                                    }
                                    break;
                                }
                            }
                        }
                    }
                }

                if ($bestTkaRec === null) {
                    $candidateTka = sksdFindBestTkaScoreRecord($ds['tkaScores'] ?? [], $candidateIds);
                    if (sksdHasAnyTkaValues($candidateTka)) {
                        $bestTkaRec = $candidateTka;
                        if ($detectedSourceClassObj === null) {
                            foreach ($candidateIds as $cidOpt) {
                                if (isset($dsStudentsById[$cidOpt])) {
                                    $srcCid = (string)($dsStudentsById[$cidOpt]['classId'] ?? '');
                                    if (isset($dsClassesById[$srcCid])) {
                                        $detectedSourceClassObj = $dsClassesById[$srcCid];
                                    }
                                    break;
                                }
                            }
                        }
                    }
                }

                if ($bestSemRec !== null && $bestTkaRec !== null) {
                    break;
                }
            }

            $summary = sksdExtractTkaSubjectsFromSemesterRecord($bestSemRec['scores'] ?? null);
            if (!isset($activePakClassSet[(string)($stu['classId'] ?? '')])) {
                $summary['pak'] = null;
            }
            $hasSemesterScores = false;
            foreach ($summary as $v) {
                if ($v !== null) {
                    $hasSemesterScores = true;
                    break;
                }
            }
            $hasPreviousTka = sksdHasAnyTkaValues($bestTkaRec);

            $items[] = [
                'studentId' => (string)$stu['id'],
                'nis' => (string)($stu['nis'] ?? ''),
                'name' => (string)$stu['name'],
                'classId' => (string)$stu['classId'],
                'className' => $classNameById[(string)$stu['classId']] ?? '-',
                'hasSemesterScores' => $hasSemesterScores,
                'hasPreviousTka' => $hasPreviousTka,
                'semesterScoresSummary' => $summary,
            ];
        }

        $suggestSem = $semesterFilter !== 'ALL'
            ? $semesterFilter
            : ($detectedSourceSem !== null ? $detectedSourceSem : ($resolved['displaySemester'] === 'Genap' ? 'Genap' : 'Ganjil'));

        jsonResponse([
            'periodId' => $resolved['resolvedPeriodId'],
            'year' => $resolved['displayYear'],
            'semester' => $resolved['displaySemester'],
            'totalSemesterRecords' => $totalFilteredSemRecords,
            'totalTkaRecords' => $totalTkaRecords,
            'activePakClassIds' => $activePakClassIds,
            'suggestedTargetSlot' => sksdSuggestTkaSemesterSlot($detectedSourceClassObj ?: $targetClassObj, $suggestSem),
            'items' => $items,
        ]);
    }

    // 11. tka_pull_from_semester
    if ($action === 'tka_pull_from_semester') {
        $requireStaff();
        $state = SchoolRepository::getFullState();
        $sourceKey = trim((string)($body['sourceKey'] ?? ''));
        $sourcePeriodId = trim((string)($body['sourcePeriodId'] ?? ''));
        $semesterFilter = sksdNormalizeTkaSemesterFilter((string)($body['sourceSemesterFilter'] ?? ''));

        if ($sourceKey === '' && $sourcePeriodId === '') {
            jsonResponse(['error' => 'Sumber tahun pelajaran wajib dipilih.'], 400);
        }

        $resolved = sksdResolveTkaSourceDatasets($state, $sourceKey, $sourcePeriodId, $semesterFilter);
        if (!$resolved['ok']) {
            jsonResponse(['error' => $resolved['error']], (int)$resolved['status']);
        }

        $validSlots = ['s1', 's2', 's3', 's4', 's5'];
        $rawSlot = (string)($body['targetSlot'] ?? 's1');
        $targetSlot = in_array($rawSlot, $validSlots, true) ? $rawSlot : 's1';
        $rawScope = trim((string)($body['scope'] ?? 'class'));
        $gradeLevelParam = sksdNormalizeTkaPullGradeLevel($body['gradeLevel'] ?? '');
        $scope = $rawScope === 'grade' ? 'grade' : ($rawScope === 'all' ? 'all' : 'class');
        $classId = trim((string)($body['classId'] ?? ''));
        if ($scope === 'class' && $classId === '') {
            jsonResponse(['error' => 'Kelas target wajib dipilih.'], 400);
        }
        if ($scope === 'grade' && $gradeLevelParam === '') {
            jsonResponse(['error' => 'Tingkat kelas target (7, 8, atau 9) wajib dipilih.'], 400);
        }

        $pullSemesterScores = !array_key_exists('pullSemesterScores', $body) || $body['pullSemesterScores'] !== false;
        $carryOverPreviousTka = !empty($body['carryOverPreviousTka']);
        if (!$pullSemesterScores && !$carryOverPreviousTka) {
            jsonResponse(['error' => 'Pilih minimal satu sumber data yang ingin ditarik (Raport-Semester atau riwayat TKA).'], 400);
        }
        $overwrite = (($body['overwriteMode'] ?? '') === 'overwrite');

        $classById = [];
        foreach (is_array($state['classes'] ?? null) ? $state['classes'] : [] as $c) {
            $classById[(string)($c['id'] ?? '')] = $c;
        }
        $targetStudents = array_values(array_filter(
            is_array($state['students'] ?? null) ? $state['students'] : [],
            static function (array $s) use ($scope, $classId, $gradeLevelParam, $classById): bool {
                if (($s['status'] ?? '') !== 'Aktif') {
                    return false;
                }
                if ($scope === 'all') {
                    return true;
                }
                if ($scope === 'grade') {
                    $cObj = $classById[(string)($s['classId'] ?? '')] ?? null;
                    return sksdDetectTkaClassGradeLevel($cObj) === $gradeLevelParam;
                }
                return (string)($s['classId'] ?? '') === $classId;
            }
        ));
        if (count($targetStudents) === 0) {
            jsonResponse([
                'error' => $scope === 'grade'
                    ? "Tidak ada siswa aktif pada kelas tingkat {$gradeLevelParam}."
                    : 'Tidak ada siswa aktif pada kelas/cakupan yang dipilih.',
            ], 400);
        }

        $currentList = is_array($state['tkaScores'] ?? null) ? $state['tkaScores'] : [];
        $nowIso = date(DATE_ATOM);
        $updatedStudentCount = 0;
        $updatedCellCount = 0;
        $pulledSemesterStudentCount = 0;
        $carriedTkaStudentCount = 0;
        $touchedRecords = [];
        $datasetCount = count($resolved['datasets']);
        $activePeriodId = (string)($state['activeAcademicYearId'] ?? '');
        $activePakClassIds = SchoolRepository::normalizeSemesterPakClassIds(
            is_array($state['stsSettings']['semesterPakClassIds'] ?? null)
                ? $state['stsSettings']['semesterPakClassIds']
                : []
        );
        $activePakClassSet = array_flip($activePakClassIds);

        foreach ($targetStudents as $stu) {
            $stuId = (string)$stu['id'];
            $stuClsId = (string)$stu['classId'];
            $isPakActiveForStudent = isset($activePakClassSet[$stuClsId]);
            $recId = $stuClsId . '__' . $stuId;

            $existingIdx = -1;
            foreach ($currentList as $idx => $r) {
                if ((string)($r['id'] ?? '') === $recId) {
                    $existingIdx = $idx;
                    break;
                }
            }
            if ($existingIdx === -1) {
                foreach ($currentList as $idx => $r) {
                    if ((string)($r['classId'] ?? '') === $stuClsId && (string)($r['studentId'] ?? '') === $stuId) {
                        $existingIdx = $idx;
                        break;
                    }
                }
            }

            $nextSubjects = sksdCreateEmptyTkaSubjectScores();
            $nextTkaMat = null;
            $nextTkaBin = null;
            $nextCustomScores = [];

            if ($existingIdx >= 0) {
                $prev = $currentList[$existingIdx];
                foreach (sksdGetTkaSubjectKeys() as $subKey) {
                    $prevSub = is_array($prev['subjects'][$subKey] ?? null) ? $prev['subjects'][$subKey] : [];
                    foreach ($validSlots as $slot) {
                        $nextSubjects[$subKey][$slot] = isset($prevSub[$slot]) && $prevSub[$slot] !== null ? (float)$prevSub[$slot] : null;
                    }
                }
                $nextTkaMat = isset($prev['tkaMat']) && $prev['tkaMat'] !== null ? (float)$prev['tkaMat'] : null;
                $nextTkaBin = isset($prev['tkaBin']) && $prev['tkaBin'] !== null ? (float)$prev['tkaBin'] : null;
                if (is_array($prev['customScores'] ?? null)) {
                    $nextCustomScores = $prev['customScores'];
                }
            }

            $studentTouched = false;
            $carriedForStudent = false;
            $pulledSemForStudent = false;

            if ($carryOverPreviousTka) {
                foreach ($resolved['datasets'] as $ds) {
                    if (($ds['period']['id'] ?? '') === $activePeriodId && empty($resolved['isPreviousScope'])) {
                        continue;
                    }
                    $candidateIds = sksdResolveSourceStudentIdsForTarget($stu, $ds['students'] ?? []);
                    $srcTka = sksdFindBestTkaScoreRecord($ds['tkaScores'] ?? [], $candidateIds);
                    if ($srcTka === null) {
                        continue;
                    }

                    foreach (sksdGetTkaSubjectKeys() as $subKey) {
                        if ($subKey === 'pak' && !$isPakActiveForStudent) {
                            continue;
                        }
                        $srcSub = is_array($srcTka['subjects'][$subKey] ?? null) ? $srcTka['subjects'][$subKey] : [];
                        foreach ($validSlots as $slot) {
                            if (isset($srcSub[$slot]) && $srcSub[$slot] !== null && is_numeric($srcSub[$slot])) {
                                $incomingVal = (float)$srcSub[$slot];
                                if (is_finite($incomingVal) && ($overwrite || $nextSubjects[$subKey][$slot] === null)) {
                                    if ($nextSubjects[$subKey][$slot] !== $incomingVal) {
                                        $nextSubjects[$subKey][$slot] = $incomingVal;
                                        $updatedCellCount++;
                                        $studentTouched = true;
                                        $carriedForStudent = true;
                                    }
                                }
                            }
                        }
                    }

                    if (isset($srcTka['tkaMat']) && $srcTka['tkaMat'] !== null && is_numeric($srcTka['tkaMat'])) {
                        $incomingMat = (float)$srcTka['tkaMat'];
                        if (is_finite($incomingMat) && ($overwrite || $nextTkaMat === null)) {
                            if ($nextTkaMat !== $incomingMat) {
                                $nextTkaMat = $incomingMat;
                                $nextCustomScores['tka-mat'] = $incomingMat;
                                $updatedCellCount++;
                                $studentTouched = true;
                                $carriedForStudent = true;
                            }
                        }
                    }

                    if (isset($srcTka['tkaBin']) && $srcTka['tkaBin'] !== null && is_numeric($srcTka['tkaBin'])) {
                        $incomingBin = (float)$srcTka['tkaBin'];
                        if (is_finite($incomingBin) && ($overwrite || $nextTkaBin === null)) {
                            if ($nextTkaBin !== $incomingBin) {
                                $nextTkaBin = $incomingBin;
                                $nextCustomScores['tka-bin'] = $incomingBin;
                                $updatedCellCount++;
                                $studentTouched = true;
                                $carriedForStudent = true;
                            }
                        }
                    }

                    if (is_array($srcTka['customScores'] ?? null)) {
                        foreach ($srcTka['customScores'] as $ck => $cv) {
                            if ($cv !== null && $cv !== '' && is_numeric($cv) && is_finite((float)$cv)) {
                                $fcv = (float)$cv;
                                if ($overwrite || !isset($nextCustomScores[$ck]) || $nextCustomScores[$ck] === null) {
                                    if (($nextCustomScores[$ck] ?? null) !== $fcv) {
                                        $nextCustomScores[$ck] = $fcv;
                                        $studentTouched = true;
                                        $carriedForStudent = true;
                                    }
                                }
                            }
                        }
                    }
                }
            }

            if ($pullSemesterScores) {
                $bestSemRec = null;
                foreach ($resolved['datasets'] as $ds) {
                    $candidateIds = sksdResolveSourceStudentIdsForTarget($stu, $ds['students'] ?? []);
                    $filteredSemList = sksdFilterDatasetSemesterRecords($ds, $semesterFilter);
                    $preferredSem = $semesterFilter === 'Genap'
                        ? 'Semester 2 (Genap)'
                        : ($semesterFilter === 'Ganjil'
                            ? 'Semester 1 (Ganjil)'
                            : ((($ds['period']['semester'] ?? '') === 'Genap') ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)'));
                    $candidateSemRec = sksdFindBestSemesterScoreRecord(
                        $filteredSemList,
                        $candidateIds,
                        ($semesterFilter === 'ALL' && $datasetCount === 1) ? $preferredSem : null
                    );
                    if ($candidateSemRec !== null && sksdCountFilledSemesterScores($candidateSemRec) > 0) {
                        $bestSemRec = $candidateSemRec;
                        break;
                    }
                }

                if ($bestSemRec !== null) {
                    $mapped = sksdExtractTkaSubjectsFromSemesterRecord($bestSemRec['scores'] ?? null);
                    foreach (sksdGetTkaSubjectKeys() as $subKey) {
                        if ($subKey === 'pak' && !$isPakActiveForStudent) {
                            continue;
                        }
                        $incomingVal = $mapped[$subKey] ?? null;
                        if ($incomingVal !== null && is_finite((float)$incomingVal)) {
                            $fVal = (float)$incomingVal;
                            if ($overwrite || $nextSubjects[$subKey][$targetSlot] === null) {
                                if ($nextSubjects[$subKey][$targetSlot] !== $fVal) {
                                    $nextSubjects[$subKey][$targetSlot] = $fVal;
                                    $updatedCellCount++;
                                    $studentTouched = true;
                                    $pulledSemForStudent = true;
                                }
                            }
                        }
                    }
                }
            }

            if ($carriedForStudent) {
                $carriedTkaStudentCount++;
            }
            if ($pulledSemForStudent) {
                $pulledSemesterStudentCount++;
            }

            if ($studentTouched) {
                $updatedStudentCount++;
                $normalizedRec = [
                    'id' => $recId,
                    'studentId' => $stuId,
                    'classId' => $stuClsId,
                    'subjects' => $nextSubjects,
                    'tkaMat' => $nextTkaMat,
                    'tkaBin' => $nextTkaBin,
                    'customScores' => $nextCustomScores,
                    'updatedAt' => $nowIso,
                ];
                $touchedRecords[] = $normalizedRec;
                if ($existingIdx >= 0) {
                    $currentList[$existingIdx] = $normalizedRec;
                } else {
                    $currentList[] = $normalizedRec;
                }
            }
        }

        if (count($touchedRecords) > 0) {
            if (Database::isJsonMode()) {
                $stsShard = Database::readJsonShard('sts');
                $stsShard['tkaScores'] = $currentList;
                Database::writeJsonShard('sts', $stsShard);
            } else {
                if (!function_exists('sksdMysqlInsertTkaScores') && is_file(__DIR__ . '/trash_backup.php')) {
                    require_once __DIR__ . '/trash_backup.php';
                }
                $pdo = Database::getConnection();
                sksdMysqlInsertTkaScores($pdo, $touchedRecords);
            }
        }

        $slotLabel = strtoupper($targetSlot);
        $semDesc = ($resolved['displaySemester'] === 'Semua')
            ? 'Semua Semester'
            : ('Semester ' . $resolved['displaySemester']);
        $parts = [];
        if ($pulledSemesterStudentCount > 0) {
            $parts[] = "nilai Raport-Semester ({$resolved['displayYear']} · {$semDesc}) untuk {$pulledSemesterStudentCount} siswa berhasil ditarik ke {$slotLabel}";
        }
        if ($carriedTkaStudentCount > 0) {
            $parts[] = "riwayat nilai TKA (S1–S5) untuk {$carriedTkaStudentCount} siswa berhasil dilanjutkan";
        }
        $message = count($parts) > 0
            ? (implode(' dan ', $parts) . " ({$updatedCellCount} nilai diperbarui).")
            : 'Tidak ada nilai baru yang berubah (semua kolom terisi atau belum ada nilai sesuai filter sumber).';

        jsonResponse([
            'ok' => true,
            'updatedStudentCount' => $updatedStudentCount,
            'updatedCellCount' => $updatedCellCount,
            'pulledSemesterStudentCount' => $pulledSemesterStudentCount,
            'carriedTkaStudentCount' => $carriedTkaStudentCount,
            'message' => $message,
        ]);
    }

    return true;
}
