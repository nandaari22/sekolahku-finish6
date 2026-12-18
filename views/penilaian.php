<?php
declare(strict_types=1);

$gradingSection = ($gradingSection ?? 'input') === 'rekap' ? 'rekap' : 'input';
$classes = $state['classes'] ?? [];
$students = $state['students'] ?? [];
$subjects = $state['subjects'] ?? [];
$subjectItems = $state['subjectItems'] ?? [];
$grades = $state['grades'] ?? [];
$katrolConfigs = $state['katrolConfigs'] ?? [];
$stsSettings = $state['stsSettings'] ?? [];

$isReadOnly = ($role ?? 'guru') === 'siswa';
$lockedClassId = (string)($user['classId'] ?? '');
$lockedStudentId = (string)($user['studentId'] ?? '');
$isLockClass = !empty($isLoginSelectionLocked) && $lockedClassId !== '';
$isLockStudent = !empty($isLoginSelectionLocked) && $lockedStudentId !== '';

$gradeLevels = getGradeLevelOptions($classes);
$reqGrade = isset($_GET['grade']) ? (string)$_GET['grade'] : '';
$reqClassId = isset($_GET['classId']) ? (string)$_GET['classId'] : '';

if ($isLockClass) {
    $matchedCls = null;
    foreach ($classes as $c) {
        if (($c['id'] ?? '') === $lockedClassId) {
            $matchedCls = $c;
            break;
        }
    }
    $selectedGrade = $matchedCls ? (trim((string)($matchedCls['gradeLevel'] ?? '')) ?: 'Lainnya') : ($gradeLevels[0] ?? '');
} elseif ($reqGrade !== '' && in_array($reqGrade, $gradeLevels, true)) {
    $selectedGrade = $reqGrade;
} elseif ($reqClassId !== '') {
    $matchedCls = null;
    foreach ($classes as $c) {
        if (($c['id'] ?? '') === $reqClassId) {
            $matchedCls = $c;
            break;
        }
    }
    $selectedGrade = $matchedCls ? (trim((string)($matchedCls['gradeLevel'] ?? '')) ?: 'Lainnya') : ($gradeLevels[0] ?? '');
} else {
    $firstGrade = trim((string)($classes[0]['gradeLevel'] ?? ''));
    $selectedGrade = $firstGrade !== '' ? $firstGrade : ($gradeLevels[0] ?? '');
}

$classesByGrade = $selectedGrade === ''
    ? $classes
    : array_values(array_filter($classes, static fn (array $c): bool => (trim((string)($c['gradeLevel'] ?? '')) ?: 'Lainnya') === $selectedGrade));

$selectedClassId = $isLockClass ? $lockedClassId : $reqClassId;
$classValid = false;
foreach ($classesByGrade as $c) {
    if (($c['id'] ?? '') === $selectedClassId) {
        $classValid = true;
        break;
    }
}
if (!$classValid) {
    if ($isLockClass) {
        foreach ($classes as $c) {
            if (($c['id'] ?? '') === $lockedClassId) {
                $classesByGrade = [$c];
                $selectedClassId = $lockedClassId;
                $classValid = true;
                break;
            }
        }
    }
    if (!$classValid) {
        $selectedClassId = $classesByGrade[0]['id'] ?? '';
    }
}

$currentClass = null;
foreach ($classes as $c) {
    if (($c['id'] ?? '') === $selectedClassId) {
        $currentClass = $c;
        break;
    }
}
$selectedClassName = (string)($currentClass['name'] ?? 'Kelas');

$classStudents = array_values(array_filter(
    $students,
    static fn (array $s): bool => ($s['classId'] ?? '') === $selectedClassId && ($s['status'] ?? 'Aktif') === 'Aktif'
));
usort($classStudents, static fn (array $a, array $b): int => strcmp((string)($a['name'] ?? ''), (string)($b['name'] ?? '')));

$reqStudentId = isset($_GET['studentId']) ? (string)$_GET['studentId'] : 'ALL';
$selectedStudentId = $isLockStudent ? $lockedStudentId : ($reqStudentId !== '' ? $reqStudentId : 'ALL');
$studentValid = ($selectedStudentId === 'ALL' && !$isLockStudent);
if (!$studentValid) {
    foreach ($classStudents as $stu) {
        if (($stu['id'] ?? '') === $selectedStudentId) {
            $studentValid = true;
            break;
        }
    }
}
if (!$studentValid) {
    $selectedStudentId = $isLockStudent && count($classStudents) > 0 ? (string)$classStudents[0]['id'] : 'ALL';
}

$displayedClassStudents = $selectedStudentId === 'ALL'
    ? $classStudents
    : array_values(array_filter($classStudents, static fn (array $s): bool => ($s['id'] ?? '') === $selectedStudentId));

$kkmBySubject = [];
foreach ($subjectItems as $item) {
    $sName = trim((string)($item['name'] ?? ''));
    if ($sName !== '') {
        $kkmBySubject[$sName] = (int)($item['kkm'] ?? 75);
    }
}

if ($gradingSection === 'rekap') {
    $reqRekapSubject = isset($_GET['subject']) ? (string)$_GET['subject'] : 'ALL';
    $selectedRekapSubject = ($reqRekapSubject === 'ALL' || in_array($reqRekapSubject, $subjects, true))
        ? $reqRekapSubject
        : 'ALL';

    $gradeMapByKey = [];
    foreach ($grades as $g) {
        if (!empty($g['id'])) {
            $gradeMapByKey[(string)$g['id']] = $g;
        }
    }

    $katrolMapBySubject = [];
    foreach ($subjects as $subj) {
        $foundK = null;
        foreach ($katrolConfigs as $k) {
            if (($k['classId'] ?? '') === $selectedClassId && ($k['subject'] ?? '') === $subj) {
                $foundK = $k;
                break;
            }
        }
        $katrolMapBySubject[$subj] = $foundK ?? [
            'classId' => $selectedClassId,
            'subject' => $subj,
            'stsMin' => 75,
            'stsMax' => 95,
            'sasMin' => 75,
            'sasMax' => 96,
            'scaleBase' => 'class',
        ];
    }

    $computedBySubjectAndStudent = [];
    foreach ($subjects as $subj) {
        $cfg = $katrolMapBySubject[$subj];
        $stsVals = [];
        $sasVals = [];
        foreach ($classStudents as $stu) {
            $gid = "{$selectedClassId}__{$subj}__{$stu['id']}";
            $rec = $gradeMapByKey[$gid] ?? null;
            if ($rec) {
                if (isset($rec['sts']) && is_numeric($rec['sts'])) {
                    $stsVals[] = (float)$rec['sts'];
                }
                if (isset($rec['sas']) && is_numeric($rec['sas'])) {
                    $sasVals[] = (float)$rec['sas'];
                }
            }
        }
        $stsObs = getMinMax($stsVals);
        $sasObs = getMinMax($sasVals);

        $stuMap = [];
        foreach ($classStudents as $stu) {
            $sid = (string)$stu['id'];
            $gid = "{$selectedClassId}__{$subj}__{$sid}";
            $rec = $gradeMapByKey[$gid] ?? null;
            if (!$rec) {
                $stuMap[$sid] = [
                    'avgTugas' => null,
                    'avgPh' => null,
                    'sts' => null,
                    'stsKatrol' => null,
                    'sas' => null,
                    'sasKatrol' => null,
                    'avgKarakter' => null,
                    'finalScore' => null,
                ];
                continue;
            }
            $avgTugas = calcAverage($rec['tugas'] ?? []);
            $avgPh = calcAverage($rec['ph'] ?? []);
            $avgKar = calcAverage($rec['karakter'] ?? []);
            $stsRaw = isset($rec['sts']) && is_numeric($rec['sts']) ? (float)$rec['sts'] : null;
            $sasRaw = isset($rec['sas']) && is_numeric($rec['sas']) ? (float)$rec['sas'] : null;
            $stsKatrol = calculateKatrolScore(
                $stsRaw,
                $stsObs['min'] !== null ? (float)$stsObs['min'] : null,
                $stsObs['max'] !== null ? (float)$stsObs['max'] : null,
                (int)($cfg['stsMin'] ?? 75),
                (int)($cfg['stsMax'] ?? 95),
                (string)($cfg['scaleBase'] ?? 'class')
            );
            $sasKatrol = calculateKatrolScore(
                $sasRaw,
                $sasObs['min'] !== null ? (float)$sasObs['min'] : null,
                $sasObs['max'] !== null ? (float)$sasObs['max'] : null,
                (int)($cfg['sasMin'] ?? 75),
                (int)($cfg['sasMax'] ?? 96),
                (string)($cfg['scaleBase'] ?? 'class')
            );
            $finalScore = calculateFinalScore($rec, $stsKatrol, $sasKatrol);
            $stuMap[$sid] = [
                'avgTugas' => $avgTugas,
                'avgPh' => $avgPh,
                'sts' => $stsRaw !== null ? (int)round($stsRaw) : null,
                'stsKatrol' => $stsKatrol,
                'sas' => $sasRaw !== null ? (int)round($sasRaw) : null,
                'sasKatrol' => $sasKatrol,
                'avgKarakter' => $avgKar,
                'finalScore' => $finalScore,
            ];
        }
        $computedBySubjectAndStudent[$subj] = $stuMap;
    }

    // Build full class matrix & ranking
    $classMatrixRows = [];
    foreach ($classStudents as $stu) {
        $sid = (string)$stu['id'];
        $subjectScores = [];
        $validScores = [];
        foreach ($subjects as $subj) {
            $val = $computedBySubjectAndStudent[$subj][$sid]['finalScore'] ?? null;
            $subjectScores[$subj] = $val;
            if ($val !== null) {
                $validScores[] = $val;
            }
        }
        $total = count($validScores) > 0 ? array_sum($validScores) : null;
        $average = count($validScores) > 0 && $total !== null ? round($total / count($validScores), 1) : null;
        $classMatrixRows[] = [
            'stu' => $stu,
            'subjectScores' => $subjectScores,
            'total' => $total,
            'average' => $average,
            'rank' => null,
        ];
    }

    $rankCandidates = array_values(array_filter($classMatrixRows, static fn (array $r): bool => $r['average'] !== null));
    usort($rankCandidates, static function (array $a, array $b): int {
        $avgDiff = ($b['average'] ?? 0) <=> ($a['average'] ?? 0);
        if ($avgDiff !== 0) {
            return $avgDiff;
        }
        $totDiff = ($b['total'] ?? 0) <=> ($a['total'] ?? 0);
        if ($totDiff !== 0) {
            return $totDiff;
        }
        return strcmp((string)($a['stu']['name'] ?? ''), (string)($b['stu']['name'] ?? ''));
    });

    $rankByStudentId = [];
    $currentRank = 0;
    $prevKey = '';
    foreach ($rankCandidates as $idx => $item) {
        $key = number_format((float)$item['average'], 2) . '__' . (int)$item['total'];
        if ($idx === 0 || $key !== $prevKey) {
            $currentRank = $idx + 1;
            $prevKey = $key;
        }
        $rankByStudentId[(string)$item['stu']['id']] = $currentRank;
    }
    foreach ($classMatrixRows as &$rowRef) {
        $rowRef['rank'] = $rankByStudentId[(string)$rowRef['stu']['id']] ?? null;
    }
    unset($rowRef);

    $displayedMatrixRows = $selectedStudentId === 'ALL'
        ? $classMatrixRows
        : array_values(array_filter($classMatrixRows, static fn (array $r): bool => (string)$r['stu']['id'] === $selectedStudentId));

    $matrixSubjectAverages = [];
    foreach ($subjects as $subj) {
        $vals = [];
        foreach ($displayedMatrixRows as $r) {
            if ($r['subjectScores'][$subj] !== null) {
                $vals[] = (float)$r['subjectScores'][$subj];
            }
        }
        $matrixSubjectAverages[$subj] = count($vals) > 0 ? round(array_sum($vals) / count($vals), 1) : null;
    }

    if ($selectedRekapSubject === 'ALL') {
        $allAverages = [];
        foreach ($displayedMatrixRows as $r) {
            if ($r['average'] !== null) {
                $allAverages[] = (float)$r['average'];
            }
        }
        $classAvg = count($allAverages) > 0 ? round(array_sum($allAverages) / count($allAverages), 1) : null;
        $topCandidates = array_values(array_filter($displayedMatrixRows, static fn (array $r): bool => $r['average'] !== null));
        usort($topCandidates, static fn (array $a, array $b): int => ($b['average'] ?? 0) <=> ($a['average'] ?? 0));
        $topRow = $topCandidates[0] ?? null;
        $filledSubjCount = count(array_filter($matrixSubjectAverages, static fn ($v): bool => $v !== null));

        $kpi = [
            'studentCount' => count($displayedMatrixRows),
            'secondaryLabel' => 'Mapel Terisi Nilai',
            'secondaryValue' => $filledSubjCount . ' / ' . count($subjects),
            'secondarySub' => 'Mata pelajaran memiliki nilai akhir',
            'avgLabel' => 'Rata-rata Nilai Akhir',
            'avgValue' => $classAvg !== null ? number_format($classAvg, 1) : '—',
            'avgSub' => count($allAverages) . ' siswa memiliki nilai',
            'topLabel' => 'Capaian Tertinggi',
            'topValue' => $topRow !== null ? number_format((float)$topRow['average'], 1) : '—',
            'topSub' => $topRow !== null ? (string)$topRow['stu']['name'] : 'Belum ada data nilai',
        ];
    } else {
        $subjKkm = $kkmBySubject[$selectedRekapSubject] ?? 75;
        $subjMap = $computedBySubjectAndStudent[$selectedRekapSubject] ?? [];
        $validFinals = [];
        $bestStu = null;
        $bestScore = -1;
        foreach ($displayedClassStudents as $stu) {
            $sid = (string)$stu['id'];
            $fs = $subjMap[$sid]['finalScore'] ?? null;
            if ($fs !== null) {
                $validFinals[] = $fs;
                if ($fs > $bestScore) {
                    $bestScore = $fs;
                    $bestStu = $stu;
                }
            }
        }
        $avgFinal = count($validFinals) > 0 ? round(array_sum($validFinals) / count($validFinals), 1) : null;
        $tuntasCount = count(array_filter($validFinals, static fn (int $v): bool => $v >= $subjKkm));
        $tuntasPct = count($validFinals) > 0 ? (int)round(($tuntasCount / count($validFinals)) * 100) : 0;

        $kpi = [
            'studentCount' => count($displayedClassStudents),
            'secondaryLabel' => 'Ketuntasan (KKM ' . $subjKkm . ')',
            'secondaryValue' => $tuntasCount . ' / ' . count($validFinals),
            'secondarySub' => $tuntasPct . '% tuntas dari siswa ternilai',
            'avgLabel' => 'Rata-rata ' . $selectedRekapSubject,
            'avgValue' => $avgFinal !== null ? number_format($avgFinal, 1) : '—',
            'avgSub' => count($validFinals) . ' siswa memiliki nilai akhir',
            'topLabel' => 'Nilai Akhir Tertinggi',
            'topValue' => $bestStu !== null ? (string)$bestScore : '—',
            'topSub' => $bestStu !== null ? (string)$bestStu['name'] : 'Belum ada data nilai',
        ];

        $footerCols = [
            'avgTugas' => [],
            'avgPh' => [],
            'sts' => [],
            'stsKatrol' => [],
            'sas' => [],
            'sasKatrol' => [],
            'avgKarakter' => [],
            'finalScore' => [],
        ];
        foreach ($displayedClassStudents as $stu) {
            $d = $subjMap[(string)$stu['id']] ?? null;
            if (!$d) {
                continue;
            }
            foreach (array_keys($footerCols) as $colKey) {
                if ($d[$colKey] !== null) {
                    $footerCols[$colKey][] = (float)$d[$colKey];
                }
            }
        }
        $singleFooterAvg = [];
        foreach ($footerCols as $colKey => $arr) {
            $singleFooterAvg[$colKey] = count($arr) > 0 ? round(array_sum($arr) / count($arr), 1) : null;
        }
    }
?>
<div class="space-y-6">
  <!-- Header & Filter Controls -->
  <div class="print:hidden bg-gradient-to-r from-teal-50/90 via-white to-sky-50/80 border border-teal-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
    <div class="border-b border-teal-200/60 pb-4 flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="text-xl font-bold text-slate-900">Penilaian Guru — Rekap Data Nilai</h2>
        <p class="text-sm text-slate-600 mt-1">
          Rekapitulasi Nilai Akhir lintas semua mata pelajaran dan rincian komponen penilaian (Tugas, PH, STS Katrol, SAS Katrol, Sikap Karakter) per kelas.
        </p>
      </div>
      <?php if ($isLockClass): ?>
        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-lg">
          <i data-lucide="lock" class="w-3.5 h-3.5"></i>
          Pilihan Terkunci
        </span>
      <?php endif; ?>
    </div>

    <div class="flex flex-wrap items-end justify-between gap-3">
      <form method="get" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5 flex-1">
        <input type="hidden" name="menu" value="penilaian-rekap">
        <?php if ($isLockClass): ?>
          <input type="hidden" name="grade" value="<?= e($selectedGrade) ?>">
          <input type="hidden" name="classId" value="<?= e($selectedClassId) ?>">
        <?php endif; ?>
        <?php if ($isLockStudent): ?>
          <input type="hidden" name="studentId" value="<?= e($selectedStudentId) ?>">
        <?php endif; ?>

        <div class="flex flex-col gap-1">
          <label for="rekap-grade-level" class="text-[11px] font-semibold text-slate-600">
            1. Pilih Kelas Tingkat <?= $isLockClass ? '(Terkunci)' : '' ?>
          </label>
          <select id="rekap-grade-level" name="grade" onchange="if(this.form.classId) this.form.classId.value=''; if(this.form.studentId) this.form.studentId.value='ALL'; this.form.submit()" <?= $isLockClass ? 'disabled' : '' ?> class="px-3 py-2 text-sm font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-500 focus:outline-none focus:ring-2 focus:ring-teal-600">
            <?php foreach ($gradeLevels as $gl): ?>
              <option value="<?= e($gl) ?>" <?= $selectedGrade === $gl ? 'selected' : '' ?>><?= e($gl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="flex flex-col gap-1">
          <label for="rekap-class-choice" class="text-[11px] font-semibold text-slate-600">
            2. Pilih Kelas <?= $isLockClass ? '(Terkunci)' : '' ?>
          </label>
          <select id="rekap-class-choice" name="classId" onchange="if(this.form.studentId) this.form.studentId.value='ALL'; this.form.submit()" <?= ($isLockClass || count($classesByGrade) === 0) ? 'disabled' : '' ?> class="px-3 py-2 text-sm font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-500 focus:outline-none focus:ring-2 focus:ring-teal-600">
            <?php if (count($classesByGrade) === 0): ?>
              <option value="">Belum ada kelas</option>
            <?php else: ?>
              <?php foreach ($classesByGrade as $c): ?>
                <option value="<?= e($c['id']) ?>" <?= $selectedClassId === $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            <?php endif; ?>
          </select>
        </div>

        <div class="flex flex-col gap-1">
          <label for="rekap-student-choice" class="text-[11px] font-semibold text-slate-600">
            3. Pilih Nama Siswa <?= $isLockStudent ? '(Terkunci)' : '' ?>
          </label>
          <select id="rekap-student-choice" name="studentId" onchange="this.form.submit()" <?= ($isLockStudent || count($classStudents) === 0) ? 'disabled' : '' ?> class="px-3 py-2 text-sm font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-500 focus:outline-none focus:ring-2 focus:ring-teal-600">
            <?php if (!$isLockStudent): ?>
              <option value="ALL" <?= $selectedStudentId === 'ALL' ? 'selected' : '' ?>>Semua Siswa (<?= count($classStudents) ?>)</option>
            <?php endif; ?>
            <?php foreach ($classStudents as $stu): ?>
              <option value="<?= e($stu['id']) ?>" <?= $selectedStudentId === $stu['id'] ? 'selected' : '' ?>><?= e($stu['name']) ?> (<?= e($stu['nis']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="flex flex-col gap-1">
          <label for="rekap-subject-choice" class="text-[11px] font-semibold text-slate-600">4. Mata Pelajaran</label>
          <select id="rekap-subject-choice" name="subject" onchange="this.form.submit()" class="px-3 py-2 text-sm font-medium border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-600">
            <option value="ALL" <?= $selectedRekapSubject === 'ALL' ? 'selected' : '' ?>>Semua Mata Pelajaran (Ringkasan)</option>
            <?php foreach ($subjects as $s): ?>
              <option value="<?= e($s) ?>" <?= $selectedRekapSubject === $s ? 'selected' : '' ?>><?= e($s) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </form>

      <div class="flex flex-wrap items-center gap-2 shrink-0">
        <button type="button" onclick="exportRekapExcel()" <?= count($displayedClassStudents) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-emerald-800 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 disabled:opacity-50 rounded-xl transition-colors whitespace-nowrap cursor-pointer">
          <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i>
          Export Excel
        </button>
        <button type="button" onclick="window.print()" <?= count($displayedClassStudents) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-white bg-gradient-to-r from-teal-600 to-sky-600 hover:from-teal-700 hover:to-sky-700 disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer">
          <i data-lucide="printer" class="w-3.5 h-3.5"></i>
          Cetak / PDF
        </button>
      </div>
    </div>
  </div>

  <!-- 4 Summary KPI Cards -->
  <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1 bg-gradient-to-r from-teal-500 to-emerald-500"></div>
      <div class="p-4">
        <div class="flex items-center justify-between text-xs font-semibold text-teal-800">
          <span>Siswa Ditampilkan</span>
          <i data-lucide="users" class="w-4 h-4 text-teal-600"></i>
        </div>
        <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-2"><?= (int)$kpi['studentCount'] ?></div>
        <div class="text-xs text-slate-500 mt-1">Kelas <?= e($selectedClassName) ?></div>
      </div>
    </div>

    <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1 bg-gradient-to-r from-indigo-500 to-blue-500"></div>
      <div class="p-4">
        <div class="flex items-center justify-between text-xs font-semibold text-indigo-800">
          <span><?= e($kpi['secondaryLabel']) ?></span>
          <i data-lucide="book-open" class="w-4 h-4 text-indigo-600"></i>
        </div>
        <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-2"><?= e($kpi['secondaryValue']) ?></div>
        <div class="text-xs text-slate-500 mt-1"><?= e($kpi['secondarySub']) ?></div>
      </div>
    </div>

    <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1 bg-gradient-to-r from-sky-500 to-cyan-500"></div>
      <div class="p-4">
        <div class="flex items-center justify-between text-xs font-semibold text-sky-800">
          <span><?= e($kpi['avgLabel']) ?></span>
          <i data-lucide="trending-up" class="w-4 h-4 text-sky-600"></i>
        </div>
        <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-2"><?= e($kpi['avgValue']) ?></div>
        <div class="text-xs text-slate-500 mt-1"><?= e($kpi['avgSub']) ?></div>
      </div>
    </div>

    <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1 bg-gradient-to-r from-amber-500 to-orange-500"></div>
      <div class="p-4">
        <div class="flex items-center justify-between text-xs font-semibold text-amber-800">
          <span><?= e($kpi['topLabel']) ?></span>
          <i data-lucide="award" class="w-4 h-4 text-amber-600"></i>
        </div>
        <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-2"><?= e($kpi['topValue']) ?></div>
        <div class="text-xs text-slate-500 mt-1 truncate"><?= e($kpi['topSub']) ?></div>
      </div>
    </div>
  </section>

  <?php if ($selectedRekapSubject === 'ALL'): ?>
    <section class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
      <div class="px-5 py-3.5 bg-gradient-to-r from-slate-50 via-teal-50/40 to-sky-50/40 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
        <div>
          <h3 class="text-sm font-bold text-slate-900">Rekapitulasi Nilai Akhir Semua Mata Pelajaran — <?= e($selectedClassName) ?></h3>
          <p class="text-xs text-slate-500 mt-0.5">
            Nilai dihitung dari data Input Data Nilai Guru beserta pedoman Katrol STS &amp; SAS masing-masing mata pelajaran.
          </p>
        </div>
        <span class="text-xs font-medium text-slate-500">Total <?= count($subjects) ?> mata pelajaran</span>
      </div>

      <div class="overflow-x-auto gradebook-scroll">
        <table id="rekap-table-all" class="w-full border-collapse text-xs">
          <thead>
            <tr class="bg-slate-100/90 border-b border-slate-200 text-slate-700 font-semibold">
              <th class="py-2.5 px-3 text-center border-r border-slate-200 w-10">No</th>
              <th class="py-2.5 px-3 text-left border-r border-slate-200 min-w-[110px]">NIS</th>
              <th class="py-2.5 px-3 text-left border-r border-slate-200 min-w-[190px]">Nama Siswa</th>
              <?php foreach ($subjects as $subj): ?>
                <th class="py-2.5 px-2.5 text-center border-r border-slate-200 bg-teal-50/60 text-teal-950 min-w-[110px]">
                  <div class="leading-snug"><?= e($subj) ?></div>
                  <div class="text-[10px] font-normal text-teal-700 mt-0.5">KKM <?= (int)($kkmBySubject[$subj] ?? 75) ?></div>
                </th>
              <?php endforeach; ?>
              <th class="py-2.5 px-3 text-center border-r border-slate-200 bg-indigo-50/80 text-indigo-950 min-w-[82px]">Total</th>
              <th class="py-2.5 px-3 text-center border-r border-slate-200 bg-sky-100/70 text-sky-950 min-w-[86px]">Rata-rata</th>
              <th class="py-2.5 px-3 text-center bg-amber-100/80 text-amber-950 min-w-[84px]">Peringkat</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-200">
            <?php foreach ($displayedMatrixRows as $idx => $row): $stu = $row['stu']; ?>
              <tr class="hover:bg-slate-50/80 transition-colors">
                <td class="py-2.5 px-3 text-center font-mono tabular-nums text-slate-500 border-r border-slate-200"><?= $idx + 1 ?></td>
                <td class="py-2.5 px-3 font-mono tabular-nums text-slate-600 border-r border-slate-200 whitespace-nowrap"><?= e((string)$stu['nis']) ?></td>
                <td class="py-2.5 px-3 font-semibold text-slate-900 border-r border-slate-200 whitespace-nowrap"><?= e((string)$stu['name']) ?></td>
                <?php foreach ($subjects as $subj):
                  $val = $row['subjectScores'][$subj];
                  $kkm = $kkmBySubject[$subj] ?? 75;
                  $cellCls = $val === null ? 'text-slate-400' : ($val < $kkm ? 'text-rose-700 bg-rose-50/50 font-bold' : 'text-slate-900 font-semibold');
                ?>
                  <td class="py-2.5 px-2.5 text-center font-mono tabular-nums border-r border-slate-200 <?= $cellCls ?>">
                    <?= $val !== null ? (int)$val : '—' ?>
                  </td>
                <?php endforeach; ?>
                <td class="py-2.5 px-3 text-center font-mono tabular-nums font-bold text-indigo-900 border-r border-slate-200 bg-indigo-50/40">
                  <?= $row['total'] !== null ? (int)$row['total'] : '—' ?>
                </td>
                <td class="py-2.5 px-3 text-center font-mono tabular-nums font-bold text-sky-900 border-r border-slate-200 bg-sky-50/50">
                  <?= $row['average'] !== null ? number_format((float)$row['average'], 1) : '—' ?>
                </td>
                <td class="py-2.5 px-3 text-center font-mono tabular-nums font-bold text-amber-900 bg-amber-50/50">
                  <?= $row['rank'] !== null ? '#' . (int)$row['rank'] : '—' ?>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (count($displayedMatrixRows) === 0): ?>
              <tr>
                <td colspan="<?= count($subjects) + 6 ?>" class="py-12 text-center text-sm text-slate-500">
                  Belum ada siswa aktif pada kelas ini.
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
          <?php if (count($displayedMatrixRows) > 0): ?>
            <tfoot>
              <tr class="bg-slate-100 border-t-2 border-slate-300 font-bold text-slate-800">
                <td colspan="3" class="py-2.5 px-3 text-right border-r border-slate-200">Rata-rata Per Mata Pelajaran</td>
                <?php foreach ($subjects as $subj): $avgV = $matrixSubjectAverages[$subj] ?? null; ?>
                  <td class="py-2.5 px-2.5 text-center font-mono tabular-nums text-teal-900 border-r border-slate-200 bg-teal-50/50">
                    <?= $avgV !== null ? number_format((float)$avgV, 1) : '—' ?>
                  </td>
                <?php endforeach; ?>
                <td class="py-2.5 px-3 text-center font-mono tabular-nums text-slate-500 border-r border-slate-200">—</td>
                <td class="py-2.5 px-3 text-center font-mono tabular-nums text-sky-900 border-r border-slate-200 bg-sky-100/60"><?= e($kpi['avgValue']) ?></td>
                <td class="py-2.5 px-3 text-center text-slate-500">—</td>
              </tr>
            </tfoot>
          <?php endif; ?>
        </table>
      </div>
    </section>
  <?php else:
    $subjKkm = $kkmBySubject[$selectedRekapSubject] ?? 75;
    $subjMap = $computedBySubjectAndStudent[$selectedRekapSubject] ?? [];
  ?>
    <section class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
      <div class="px-5 py-3.5 bg-gradient-to-r from-slate-50 via-indigo-50/40 to-emerald-50/40 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
        <div>
          <h3 class="text-sm font-bold text-slate-900">Rekap Rincian Komponen Nilai — <?= e($selectedRekapSubject) ?> (<?= e($selectedClassName) ?>)</h3>
          <p class="text-xs text-slate-500 mt-0.5">
            Menampilkan rata-rata Tugas, PH, nilai asli &amp; hasil katrol STS/SAS, rata-rata Sikap Karakter, serta status ketuntasan terhadap KKM (<?= (int)$subjKkm ?>).
          </p>
        </div>
        <span class="text-xs font-semibold px-2.5 py-1 bg-white border border-slate-200 rounded-lg text-slate-700 font-mono tabular-nums">
          KKM: <?= (int)$subjKkm ?>
        </span>
      </div>

      <div class="overflow-x-auto gradebook-scroll">
        <table id="rekap-table-single" class="w-full border-collapse text-xs">
          <thead>
            <tr class="bg-slate-100/90 border-b border-slate-200 text-slate-700 font-semibold">
              <th class="py-2.5 px-3 text-center border-r border-slate-200 w-10">No</th>
              <th class="py-2.5 px-3 text-left border-r border-slate-200 min-w-[110px]">NIS</th>
              <th class="py-2.5 px-3 text-left border-r border-slate-200 min-w-[190px]">Nama Siswa</th>
              <th class="py-2.5 px-2.5 text-center border-r border-slate-200 bg-indigo-50/80 text-indigo-900 min-w-[82px]">Rata Tugas</th>
              <th class="py-2.5 px-2.5 text-center border-r border-slate-200 bg-violet-50/80 text-violet-900 min-w-[78px]">Rata PH</th>
              <th class="py-2.5 px-2.5 text-center border-r border-slate-200 bg-sky-50/60 text-sky-900 min-w-[78px]">STS Asli</th>
              <th class="py-2.5 px-2.5 text-center border-r border-slate-200 bg-sky-100/70 text-sky-950 min-w-[86px]">STS Katrol</th>
              <th class="py-2.5 px-2.5 text-center border-r border-slate-200 bg-emerald-50/60 text-emerald-900 min-w-[78px]">SAS Asli</th>
              <th class="py-2.5 px-2.5 text-center border-r border-slate-200 bg-emerald-100/70 text-emerald-950 min-w-[86px]">SAS Katrol</th>
              <th class="py-2.5 px-2.5 text-center border-r border-slate-200 bg-amber-50/80 text-amber-900 min-w-[84px]">Rata Sikap</th>
              <th class="py-2.5 px-3 text-center border-r border-slate-200 bg-indigo-600 text-white min-w-[88px]">Nilai Akhir</th>
              <th class="py-2.5 px-3 text-center bg-slate-100 text-slate-800 min-w-[120px]">Keterangan</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-200">
            <?php foreach ($displayedClassStudents as $idx => $stu):
              $d = $subjMap[(string)$stu['id']] ?? null;
              $finalV = $d['finalScore'] ?? null;
              $isTuntas = $finalV !== null ? $finalV >= $subjKkm : null;
            ?>
              <tr class="hover:bg-slate-50/80 transition-colors">
                <td class="py-2.5 px-3 text-center font-mono tabular-nums text-slate-500 border-r border-slate-200"><?= $idx + 1 ?></td>
                <td class="py-2.5 px-3 font-mono tabular-nums text-slate-600 border-r border-slate-200 whitespace-nowrap"><?= e((string)$stu['nis']) ?></td>
                <td class="py-2.5 px-3 font-semibold text-slate-900 border-r border-slate-200 whitespace-nowrap"><?= e((string)$stu['name']) ?></td>
                <td class="py-2.5 px-2.5 text-center font-mono tabular-nums text-indigo-900 border-r border-slate-200 bg-indigo-50/30"><?= ($d && $d['avgTugas'] !== null) ? number_format((float)$d['avgTugas'], 1) : '—' ?></td>
                <td class="py-2.5 px-2.5 text-center font-mono tabular-nums text-violet-900 border-r border-slate-200 bg-violet-50/30"><?= ($d && $d['avgPh'] !== null) ? number_format((float)$d['avgPh'], 1) : '—' ?></td>
                <td class="py-2.5 px-2.5 text-center font-mono tabular-nums text-slate-700 border-r border-slate-200"><?= ($d && $d['sts'] !== null) ? (int)$d['sts'] : '—' ?></td>
                <td class="py-2.5 px-2.5 text-center font-mono tabular-nums font-bold text-sky-800 border-r border-slate-200 bg-sky-50/50"><?= ($d && $d['stsKatrol'] !== null) ? (int)$d['stsKatrol'] : '—' ?></td>
                <td class="py-2.5 px-2.5 text-center font-mono tabular-nums text-slate-700 border-r border-slate-200"><?= ($d && $d['sas'] !== null) ? (int)$d['sas'] : '—' ?></td>
                <td class="py-2.5 px-2.5 text-center font-mono tabular-nums font-bold text-emerald-800 border-r border-slate-200 bg-emerald-50/50"><?= ($d && $d['sasKatrol'] !== null) ? (int)$d['sasKatrol'] : '—' ?></td>
                <td class="py-2.5 px-2.5 text-center font-mono tabular-nums text-amber-900 border-r border-slate-200 bg-amber-50/40"><?= ($d && $d['avgKarakter'] !== null) ? number_format((float)$d['avgKarakter'], 1) : '—' ?></td>
                <td class="py-2.5 px-3 text-center font-mono tabular-nums font-bold text-indigo-950 border-r border-slate-200 bg-indigo-50/60"><?= $finalV !== null ? (int)$finalV : '—' ?></td>
                <td class="py-2.5 px-3 text-center whitespace-nowrap">
                  <?php if ($isTuntas === null): ?>
                    <span class="inline-block px-2 py-0.5 text-[11px] font-medium text-slate-500 bg-slate-100 rounded-md">Belum Dinilai</span>
                  <?php elseif ($isTuntas): ?>
                    <span class="inline-block px-2 py-0.5 text-[11px] font-semibold text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-md">Tuntas</span>
                  <?php else: ?>
                    <span class="inline-block px-2 py-0.5 text-[11px] font-semibold text-rose-800 bg-rose-50 border border-rose-200 rounded-md">Perlu Bimbingan</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (count($displayedClassStudents) === 0): ?>
              <tr>
                <td colspan="12" class="py-12 text-center text-sm text-slate-500">Belum ada siswa aktif pada kelas ini.</td>
              </tr>
            <?php endif; ?>
          </tbody>
          <?php if (count($displayedClassStudents) > 0): ?>
            <tfoot>
              <tr class="bg-slate-100 border-t-2 border-slate-300 font-bold text-slate-800">
                <td colspan="3" class="py-2.5 px-3 text-right border-r border-slate-200">Rata-rata Kelas</td>
                <td class="py-2.5 px-2.5 text-center font-mono tabular-nums text-indigo-900 border-r border-slate-200"><?= $singleFooterAvg['avgTugas'] !== null ? number_format((float)$singleFooterAvg['avgTugas'], 1) : '—' ?></td>
                <td class="py-2.5 px-2.5 text-center font-mono tabular-nums text-violet-900 border-r border-slate-200"><?= $singleFooterAvg['avgPh'] !== null ? number_format((float)$singleFooterAvg['avgPh'], 1) : '—' ?></td>
                <td class="py-2.5 px-2.5 text-center font-mono tabular-nums border-r border-slate-200"><?= $singleFooterAvg['sts'] !== null ? number_format((float)$singleFooterAvg['sts'], 1) : '—' ?></td>
                <td class="py-2.5 px-2.5 text-center font-mono tabular-nums text-sky-900 border-r border-slate-200"><?= $singleFooterAvg['stsKatrol'] !== null ? number_format((float)$singleFooterAvg['stsKatrol'], 1) : '—' ?></td>
                <td class="py-2.5 px-2.5 text-center font-mono tabular-nums border-r border-slate-200"><?= $singleFooterAvg['sas'] !== null ? number_format((float)$singleFooterAvg['sas'], 1) : '—' ?></td>
                <td class="py-2.5 px-2.5 text-center font-mono tabular-nums text-emerald-900 border-r border-slate-200"><?= $singleFooterAvg['sasKatrol'] !== null ? number_format((float)$singleFooterAvg['sasKatrol'], 1) : '—' ?></td>
                <td class="py-2.5 px-2.5 text-center font-mono tabular-nums text-amber-900 border-r border-slate-200"><?= $singleFooterAvg['avgKarakter'] !== null ? number_format((float)$singleFooterAvg['avgKarakter'], 1) : '—' ?></td>
                <td class="py-2.5 px-3 text-center font-mono tabular-nums text-indigo-950 border-r border-slate-200 bg-indigo-100/70"><?= $singleFooterAvg['finalScore'] !== null ? number_format((float)$singleFooterAvg['finalScore'], 1) : '—' ?></td>
                <td class="py-2.5 px-3 text-center text-slate-500">—</td>
              </tr>
            </tfoot>
          <?php endif; ?>
        </table>
      </div>
    </section>
  <?php endif; ?>
</div>

<script>
const REKAP_CLASS_NAME = <?= json_encode($selectedClassName, JSON_UNESCAPED_UNICODE) ?>;
const REKAP_SUBJECT = <?= json_encode($selectedRekapSubject, JSON_UNESCAPED_UNICODE) ?>;
const REKAP_SUBJECTS = <?= json_encode($subjects, JSON_UNESCAPED_UNICODE) ?>;
const REKAP_AVG_OVERALL = <?= json_encode($kpi['avgValue'], JSON_UNESCAPED_UNICODE) ?>;
const REKAP_MATRIX_ROWS = <?= json_encode(array_map(static function (array $r) use ($subjects): array {
    return [
        'nis' => (string)$r['stu']['nis'],
        'name' => (string)$r['stu']['name'],
        'scores' => array_map(static fn (string $s) => $r['subjectScores'][$s], $subjects),
        'total' => $r['total'],
        'average' => $r['average'],
        'rank' => $r['rank'],
    ];
}, $displayedMatrixRows), JSON_UNESCAPED_UNICODE) ?>;
const REKAP_SUBJECT_AVGS = <?= json_encode(array_map(static fn (string $s) => $matrixSubjectAverages[$s] ?? null, $subjects), JSON_UNESCAPED_UNICODE) ?>;
const REKAP_SINGLE_ROWS = <?= json_encode($selectedRekapSubject !== 'ALL' ? array_map(static function (array $stu) use ($computedBySubjectAndStudent, $selectedRekapSubject, $kkmBySubject): array {
    $d = $computedBySubjectAndStudent[$selectedRekapSubject][(string)$stu['id']] ?? [];
    $fs = $d['finalScore'] ?? null;
    $kkm = $kkmBySubject[$selectedRekapSubject] ?? 75;
    return [
        'nis' => (string)$stu['nis'],
        'name' => (string)$stu['name'],
        'avgTugas' => $d['avgTugas'] ?? null,
        'avgPh' => $d['avgPh'] ?? null,
        'sts' => $d['sts'] ?? null,
        'stsKatrol' => $d['stsKatrol'] ?? null,
        'sas' => $d['sas'] ?? null,
        'sasKatrol' => $d['sasKatrol'] ?? null,
        'avgKarakter' => $d['avgKarakter'] ?? null,
        'finalScore' => $fs,
        'status' => $fs === null ? 'Belum Dinilai' : ($fs >= $kkm ? 'Tuntas' : 'Perlu Bimbingan'),
    ];
}, $displayedClassStudents) : [], JSON_UNESCAPED_UNICODE) ?>;

function exportRekapExcel() {
  if (typeof XLSX === 'undefined') {
    SKSD.toast('Pustaka Excel belum termuat.', 'error');
    return;
  }
  if (REKAP_SUBJECT === 'ALL') {
    const headers = ['No', 'NIS', 'Nama Siswa', ...REKAP_SUBJECTS, 'Total Nilai', 'Rata-rata', 'Peringkat'];
    const body = REKAP_MATRIX_ROWS.map((r, i) => [
      i + 1,
      r.nis,
      r.name,
      ...r.scores.map((v) => v === null ? '' : v),
      r.total === null ? '' : r.total,
      r.average === null ? '' : Number(Number(r.average).toFixed(1)),
      r.rank === null ? '' : r.rank,
    ]);
    const avgRow = [
      '',
      '',
      'Rata-rata Kelas',
      ...REKAP_SUBJECT_AVGS.map((v) => v === null ? '' : Number(Number(v).toFixed(1))),
      '',
      REKAP_AVG_OVERALL !== '—' ? Number(REKAP_AVG_OVERALL) : '',
      '',
    ];
    const ws = XLSX.utils.aoa_to_sheet([
      [`REKAP DATA NILAI GURU — KELAS ${REKAP_CLASS_NAME.toUpperCase()}`],
      [],
      headers,
      ...body,
      avgRow,
    ]);
    ws['!cols'] = [{ wch: 5 }, { wch: 15 }, { wch: 28 }, ...REKAP_SUBJECTS.map(() => ({ wch: 15 })), { wch: 12 }, { wch: 12 }, { wch: 11 }];
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Rekap_Nilai');
    XLSX.writeFile(wb, `Rekap_Nilai_Semua_Mapel_${REKAP_CLASS_NAME}.xlsx`.replace(/\s+/g, '_'));
    return;
  }

  const headers = ['No', 'NIS', 'Nama Siswa', 'Rata Tugas', 'Rata PH', 'STS Asli', 'STS Katrol', 'SAS Asli', 'SAS Katrol', 'Rata Sikap', 'Nilai Akhir', 'Keterangan'];
  const body = REKAP_SINGLE_ROWS.map((r, i) => [
    i + 1,
    r.nis,
    r.name,
    r.avgTugas === null ? '' : Number(Number(r.avgTugas).toFixed(1)),
    r.avgPh === null ? '' : Number(Number(r.avgPh).toFixed(1)),
    r.sts === null ? '' : r.sts,
    r.stsKatrol === null ? '' : r.stsKatrol,
    r.sas === null ? '' : r.sas,
    r.sasKatrol === null ? '' : r.sasKatrol,
    r.avgKarakter === null ? '' : Number(Number(r.avgKarakter).toFixed(1)),
    r.finalScore === null ? '' : r.finalScore,
    r.status,
  ]);
  const ws = XLSX.utils.aoa_to_sheet([
    [`REKAP DATA NILAI ${REKAP_SUBJECT.toUpperCase()} — KELAS ${REKAP_CLASS_NAME.toUpperCase()}`],
    [],
    headers,
    ...body,
  ]);
  ws['!cols'] = [{ wch: 5 }, { wch: 15 }, { wch: 28 }, { wch: 12 }, { wch: 11 }, { wch: 11 }, { wch: 12 }, { wch: 11 }, { wch: 12 }, { wch: 12 }, { wch: 12 }, { wch: 16 }];
  const wb = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb, ws, 'Rekap_Mapel');
  XLSX.writeFile(wb, `Rekap_Nilai_${REKAP_SUBJECT}_${REKAP_CLASS_NAME}.xlsx`.replace(/\s+/g, '_'));
}
</script>
<?php
return;
}

// =========================================================================
// BAGIAN INPUT DATA NILAI GURU (section === 'input')
// =========================================================================
$selectedSubject = (string)($_GET['subject'] ?? ($subjects[0] ?? 'Matematika'));
$katrol = null;
foreach ($katrolConfigs as $k) {
    if (($k['classId'] ?? '') === $selectedClassId && ($k['subject'] ?? '') === $selectedSubject) {
        $katrol = $k;
        break;
    }
}
$katrol ??= ['classId' => $selectedClassId, 'subject' => $selectedSubject, 'stsMin' => 75, 'stsMax' => 95, 'sasMin' => 75, 'sasMax' => 96, 'scaleBase' => 'class'];
$scaleBase = ($katrol['scaleBase'] ?? 'class') === 'hundred' ? 'hundred' : 'class';
?>
<div class="space-y-6">
  <!-- Header & Main Actions -->
  <div class="bg-gradient-to-r from-emerald-50/90 via-white to-teal-50/80 border border-emerald-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
    <div class="border-b border-emerald-200/60 pb-4 flex flex-wrap items-start justify-between gap-3">
      <div>
        <h2 class="text-xl font-bold text-slate-900">Penilaian Guru — Input Data Nilai Guru</h2>
        <p class="text-sm text-slate-600 mt-1">
          Tabel nilai lengkap Tugas 1–7, PH 1–6, STS, SAS beserta kolom tersendiri STS Katrol, SAS Katrol, dan Sikap Karakter (K1–K3).
        </p>
      </div>
      <?php if ($isLockClass): ?>
        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-lg">
          <i data-lucide="lock" class="w-3.5 h-3.5"></i>
          Pilihan Terkunci
        </span>
      <?php endif; ?>
    </div>

    <div class="flex flex-wrap items-end justify-between gap-3">
      <form method="get" class="flex flex-wrap items-end gap-2.5">
        <input type="hidden" name="menu" value="penilaian-input">
        <?php if ($isLockClass): ?>
          <input type="hidden" name="grade" value="<?= e($selectedGrade) ?>">
          <input type="hidden" name="classId" value="<?= e($selectedClassId) ?>">
        <?php endif; ?>
        <div class="flex flex-col gap-1">
          <label for="grading-grade-level" class="text-[11px] font-semibold text-slate-600">
            1. Pilih Kelas Tingkat <?= $isLockClass ? '(Terkunci)' : '' ?>
          </label>
          <select id="grading-grade-level" name="grade" onchange="if(this.form.classId) this.form.classId.value=''; this.form.submit()" <?= $isLockClass ? 'disabled' : '' ?> class="px-3 py-2 text-sm font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-500 focus:outline-none focus:ring-2 focus:ring-emerald-600 min-w-[160px]">
            <?php foreach ($gradeLevels as $gl): ?>
              <option value="<?= e($gl) ?>" <?= $selectedGrade === $gl ? 'selected' : '' ?>><?= e($gl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="flex flex-col gap-1">
          <label for="grading-class-choice" class="text-[11px] font-semibold text-slate-600">
            2. Pilih Kelas <?= $isLockClass ? '(Terkunci)' : '' ?>
          </label>
          <select id="grading-class-choice" name="classId" onchange="this.form.submit()" <?= ($isLockClass || count($classesByGrade) === 0) ? 'disabled' : '' ?> class="px-3 py-2 text-sm font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-500 focus:outline-none focus:ring-2 focus:ring-emerald-600 min-w-[170px]">
            <?php if (count($classesByGrade) === 0): ?>
              <option value="">Belum ada kelas</option>
            <?php else: ?>
              <?php foreach ($classesByGrade as $c): ?>
                <option value="<?= e($c['id']) ?>" <?= $selectedClassId === $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            <?php endif; ?>
          </select>
        </div>

        <div class="flex flex-col gap-1">
          <label for="grading-subject-choice" class="text-[11px] font-semibold text-slate-600">Mata Pelajaran</label>
          <select id="grading-subject-choice" name="subject" onchange="this.form.submit()" class="px-3 py-2 text-sm font-medium border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-600 min-w-[170px]">
            <?php foreach ($subjects as $s): ?>
              <option value="<?= e($s) ?>" <?= $selectedSubject === $s ? 'selected' : '' ?>><?= e($s) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </form>

      <div class="flex flex-wrap items-center gap-2">
        <?php if (!$isReadOnly): ?>
          <button type="button" onclick="downloadInputTemplate()" <?= ($selectedClassId === '' || count($classStudents) === 0) ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3 py-2 text-xs sm:text-sm font-semibold text-teal-800 bg-teal-50 border border-teal-200 hover:bg-teal-100 disabled:opacity-50 rounded-xl transition-colors whitespace-nowrap shrink-0 cursor-pointer">
            <i data-lucide="download" class="w-4 h-4"></i>
            Templat Excel
          </button>

          <input type="file" id="grade-import-input" accept=".xlsx,.xls,.csv" onchange="importInputExcel(this)" class="hidden">
          <button type="button" onclick="document.getElementById('grade-import-input')?.click()" <?= ($selectedClassId === '' || count($classStudents) === 0) ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3 py-2 text-xs sm:text-sm font-semibold text-indigo-800 bg-indigo-50 border border-indigo-200 hover:bg-indigo-100 disabled:opacity-50 rounded-xl transition-colors whitespace-nowrap shrink-0 cursor-pointer">
            <i data-lucide="upload" class="w-4 h-4"></i>
            Import Excel
          </button>
        <?php endif; ?>

        <button type="button" onclick="exportInputExcel()" <?= count($classStudents) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3 py-2 text-xs sm:text-sm font-semibold text-emerald-800 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 disabled:opacity-50 rounded-xl transition-colors whitespace-nowrap shrink-0 cursor-pointer">
          <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
          Export Excel
        </button>

        <?php if (!$isReadOnly): ?>
          <button type="button" id="grade-save-btn" onclick="saveAllGrades()" <?= $selectedClassId === '' ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-4 py-2 text-xs sm:text-sm font-semibold text-white bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap shrink-0 cursor-pointer">
            <i data-lucide="save" class="w-4 h-4"></i>
            <span id="grade-save-label">Simpan Nilai</span>
          </button>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div id="grade-msg" class="hidden text-xs font-medium rounded-xl px-4 py-3"></div>

  <!-- PEDOMAN KATROL NILAI STS & SAS (MIN & MAX) -->
  <section class="bg-white border border-emerald-100 rounded-2xl p-5 space-y-4 shadow-xs">
    <div class="flex flex-col gap-3 border-b border-slate-100 pb-4">
      <div class="flex items-start gap-2.5">
        <span class="p-2 rounded-lg bg-emerald-100 text-emerald-700 shrink-0 mt-0.5">
          <i data-lucide="calculator" class="w-4 h-4"></i>
        </span>
        <div>
          <h3 class="text-sm font-bold text-slate-900">Pedoman Katrol Nilai STS &amp; SAS (Batas Min &amp; Max)</h3>
          <p class="text-xs text-slate-500 mt-0.5">
            Atur nilai Min dan Max tujuan katrol untuk STS dan SAS; kolom STS Katrol &amp; SAS Katrol terhitung otomatis.
          </p>
        </div>
      </div>

      <input type="hidden" id="k-scale-base" value="<?= e($scaleBase) ?>">
      <div class="inline-flex flex-wrap items-center gap-1 p-1 bg-slate-100 rounded-lg self-start">
        <button type="button" id="k-base-btn-class" <?= $isReadOnly ? 'disabled' : '' ?> onclick="setKatrolBase('class')" class="px-3 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer disabled:cursor-default <?= $scaleBase === 'class' ? 'bg-gradient-to-r from-emerald-600 to-teal-600 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900' ?>">
          Basis Min–Max Kelas
        </button>
        <button type="button" id="k-base-btn-hundred" <?= $isReadOnly ? 'disabled' : '' ?> onclick="setKatrolBase('hundred')" class="px-3 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer disabled:cursor-default <?= $scaleBase === 'hundred' ? 'bg-gradient-to-r from-emerald-600 to-teal-600 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900' ?>">
          Basis Skala 0–100
        </button>
      </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
      <!-- Pedoman STS -->
      <div class="bg-gradient-to-br from-sky-50/80 via-white to-blue-50/50 border border-sky-200 rounded-xl overflow-hidden">
        <div class="h-1 w-full bg-gradient-to-r from-sky-500 to-blue-500"></div>
        <div class="p-4 space-y-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-bold text-sky-950">Pedoman Katrol STS (Sumatif Tengah Semester)</span>
            <span id="sts-obs-range" class="text-xs font-mono tabular-nums text-sky-700 font-medium">Asli Kelas: Min — · Max —</span>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label for="k-sts-min" class="block text-xs font-medium text-slate-600 mb-1">Nilai Min Katrol STS</label>
              <input id="k-sts-min" type="number" min="0" max="100" <?= $isReadOnly ? 'disabled' : '' ?> value="<?= (int)$katrol['stsMin'] ?>" oninput="markGradesDirty(); recalcTable()" class="w-full px-3 py-2 text-sm font-mono tabular-nums font-semibold bg-white border border-sky-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-sky-600 disabled:bg-slate-50">
            </div>
            <div>
              <label for="k-sts-max" class="block text-xs font-medium text-slate-600 mb-1">Nilai Max Katrol STS</label>
              <input id="k-sts-max" type="number" min="0" max="100" <?= $isReadOnly ? 'disabled' : '' ?> value="<?= (int)$katrol['stsMax'] ?>" oninput="markGradesDirty(); recalcTable()" class="w-full px-3 py-2 text-sm font-mono tabular-nums font-semibold bg-white border border-sky-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-sky-600 disabled:bg-slate-50">
            </div>
          </div>
        </div>
      </div>

      <!-- Pedoman SAS -->
      <div class="bg-gradient-to-br from-emerald-50/80 via-white to-teal-50/50 border border-emerald-200 rounded-xl overflow-hidden">
        <div class="h-1 w-full bg-gradient-to-r from-emerald-500 to-teal-500"></div>
        <div class="p-4 space-y-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-bold text-emerald-950">Pedoman Katrol SAS (Sumatif Akhir Semester)</span>
            <span id="sas-obs-range" class="text-xs font-mono tabular-nums text-emerald-700 font-medium">Asli Kelas: Min — · Max —</span>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label for="k-sas-min" class="block text-xs font-medium text-slate-600 mb-1">Nilai Min Katrol SAS</label>
              <input id="k-sas-min" type="number" min="0" max="100" <?= $isReadOnly ? 'disabled' : '' ?> value="<?= (int)$katrol['sasMin'] ?>" oninput="markGradesDirty(); recalcTable()" class="w-full px-3 py-2 text-sm font-mono tabular-nums font-semibold bg-white border border-emerald-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-600 disabled:bg-slate-50">
            </div>
            <div>
              <label for="k-sas-max" class="block text-xs font-medium text-slate-600 mb-1">Nilai Max Katrol SAS</label>
              <input id="k-sas-max" type="number" min="0" max="100" <?= $isReadOnly ? 'disabled' : '' ?> value="<?= (int)$katrol['sasMax'] ?>" oninput="markGradesDirty(); recalcTable()" class="w-full px-3 py-2 text-sm font-mono tabular-nums font-semibold bg-white border border-emerald-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-600 disabled:bg-slate-50">
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- SPREADSHEET TABEL PENILAIAN GURU -->
  <section class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
    <div class="px-5 py-3.5 bg-gradient-to-r from-slate-50 via-indigo-50/40 to-emerald-50/40 border-b border-slate-200 flex flex-col gap-1.5">
      <div class="text-xs text-slate-500">
        Nilai Akhir dihitung otomatis dari kolom yang terisi nilai saja (kolom kosong tidak dihitung).
      </div>
      <div class="text-xs text-slate-600">
        Kolom: <span class="font-semibold text-indigo-700">Tugas 1–7</span> ·
        <span class="font-semibold text-violet-700">PH 1–6</span> ·
        <span class="font-semibold text-sky-700">STS &amp; STS Katrol</span> ·
        <span class="font-semibold text-emerald-700">SAS &amp; SAS Katrol</span> ·
        <span class="font-semibold text-amber-700">Sikap Karakter (K1–K3)</span> ·
        <span class="font-semibold text-slate-900">Nilai Akhir</span>
      </div>
    </div>

    <div class="overflow-x-auto gradebook-scroll">
      <table class="w-full border-collapse text-xs">
        <thead>
          <tr class="bg-slate-100/90 border-b border-slate-200 text-slate-700 font-semibold">
            <th class="py-2.5 px-3 text-center border-r border-slate-200 sticky left-0 z-20 bg-slate-100 w-10">No</th>
            <th class="py-2.5 px-3 text-left border-r border-slate-200 sticky left-10 z-20 bg-slate-100 min-w-[180px]">Nama Siswa</th>
            <th colSpan="8" class="py-2 px-2 text-center border-r border-slate-200 bg-indigo-50/90 text-indigo-950">Penugasan (Tugas 1 – 7)</th>
            <th colSpan="7" class="py-2 px-2 text-center border-r border-slate-200 bg-violet-50/90 text-violet-950">Penilaian Harian (PH 1 – 6)</th>
            <th colSpan="2" class="py-2 px-2 text-center border-r border-slate-200 bg-sky-100/80 text-sky-950">STS</th>
            <th colSpan="2" class="py-2 px-2 text-center border-r border-slate-200 bg-emerald-100/80 text-emerald-950">SAS</th>
            <th colSpan="4" class="py-2 px-2 text-center border-r border-slate-200 bg-amber-100/80 text-amber-950">Sikap Karakter (K1 – K3)</th>
            <th class="py-2 px-3 text-center bg-indigo-600 text-white min-w-[78px]">Nilai Akhir</th>
          </tr>
          <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-semibold text-slate-600">
            <th class="py-2 px-3 border-r border-slate-200 sticky left-0 z-20 bg-slate-50">#</th>
            <th class="py-2 px-3 text-left border-r border-slate-200 sticky left-10 z-20 bg-slate-50">NIS &amp; Nama</th>
            <?php for ($i = 1; $i <= 7; $i++): ?>
              <th class="py-2 px-1.5 text-center border-r border-slate-100 bg-indigo-50/40 min-w-[54px]">T<?= $i ?></th>
            <?php endfor; ?>
            <th class="py-2 px-2 text-center border-r border-slate-200 bg-indigo-100/70 text-indigo-900 min-w-[56px]">Rata</th>
            <?php for ($i = 1; $i <= 6; $i++): ?>
              <th class="py-2 px-1.5 text-center border-r border-slate-100 bg-violet-50/40 min-w-[54px]">PH<?= $i ?></th>
            <?php endfor; ?>
            <th class="py-2 px-2 text-center border-r border-slate-200 bg-violet-100/70 text-violet-900 min-w-[56px]">Rata</th>
            <th class="py-2 px-2 text-center border-r border-slate-200 bg-sky-50/60 min-w-[60px]">STS Asli</th>
            <th class="py-2 px-2 text-center border-r border-slate-200 bg-sky-100/80 text-sky-900 min-w-[74px]">STS Katrol</th>
            <th class="py-2 px-2 text-center border-r border-slate-200 bg-emerald-50/60 min-w-[60px]">SAS Asli</th>
            <th class="py-2 px-2 text-center border-r border-slate-200 bg-emerald-100/80 text-emerald-900 min-w-[74px]">SAS Katrol</th>
            <?php for ($i = 1; $i <= 3; $i++): ?>
              <th class="py-2 px-1.5 text-center border-r border-slate-100 bg-amber-50/40 min-w-[54px]">K<?= $i ?></th>
            <?php endfor; ?>
            <th class="py-2 px-2 text-center border-r border-slate-200 bg-amber-100/70 text-amber-900 min-w-[64px]">Rata Sikap</th>
            <th class="py-2 px-3 text-center bg-indigo-700 text-white">Rapor</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200">
          <?php $displayRowIdx = 0; foreach ($classStudents as $stu):
            $isHiddenStudentRow = $isLockStudent && (string)$stu['id'] !== $selectedStudentId;
            if (!$isHiddenStudentRow) {
                $displayRowIdx++;
            }
            $id = "{$selectedClassId}__{$selectedSubject}__{$stu['id']}";
            $g = null;
            foreach ($grades as $gr) { if (($gr['id'] ?? '') === $id) { $g = $gr; break; } }
            $g ??= ['studentId' => $stu['id'], 'tugas' => array_fill(0, 7, null), 'ph' => array_fill(0, 6, null), 'sts' => null, 'sas' => null, 'karakter' => [null, null, null]];
          ?>
            <tr class="grade-row hover:bg-slate-50/80 transition-colors<?= $isHiddenStudentRow ? ' hidden' : '' ?>" data-student-id="<?= e($stu['id']) ?>" data-nis="<?= e($stu['nis']) ?>" data-nisn="<?= e((string)($stu['nisn'] ?? '')) ?>" data-name="<?= e($stu['name']) ?>">
              <td class="py-2 px-3 text-center font-mono tabular-nums text-slate-500 border-r border-slate-200 sticky left-0 z-10 bg-white"><?= $displayRowIdx ?></td>
              <td class="py-2 px-3 border-r border-slate-200 sticky left-10 z-10 bg-white">
                <div class="font-semibold text-slate-900 whitespace-nowrap"><?= e($stu['name']) ?></div>
                <div class="text-[11px] font-mono text-slate-500"><?= e($stu['nis']) ?></div>
              </td>

              <!-- Tugas 1-7 -->
              <?php for ($i = 0; $i < 7; $i++): ?>
                <td class="p-1 border-r border-slate-100">
                  <input type="number" min="0" max="100" <?= $isReadOnly ? 'disabled' : '' ?> value="<?= $g['tugas'][$i] !== null ? (int)$g['tugas'][$i] : '' ?>" oninput="markGradesDirty(); recalcTable()" placeholder="—" aria-label="Tugas <?= $i + 1 ?> <?= e($stu['name']) ?>" class="g-tugas w-12 px-1 py-1.5 text-center font-mono tabular-nums text-xs border border-transparent hover:border-indigo-300 focus:border-indigo-600 focus:bg-white rounded bg-transparent focus:outline-none">
                </td>
              <?php endfor; ?>
              <td class="py-2 px-2 text-center font-mono tabular-nums font-semibold text-indigo-800 border-r border-slate-200 bg-indigo-50/40 g-avg-tugas">—</td>

              <!-- PH 1-6 -->
              <?php for ($i = 0; $i < 6; $i++): ?>
                <td class="p-1 border-r border-slate-100">
                  <input type="number" min="0" max="100" <?= $isReadOnly ? 'disabled' : '' ?> value="<?= $g['ph'][$i] !== null ? (int)$g['ph'][$i] : '' ?>" oninput="markGradesDirty(); recalcTable()" placeholder="—" aria-label="PH <?= $i + 1 ?> <?= e($stu['name']) ?>" class="g-ph w-12 px-1 py-1.5 text-center font-mono tabular-nums text-xs border border-transparent hover:border-violet-300 focus:border-violet-600 focus:bg-white rounded bg-transparent focus:outline-none">
                </td>
              <?php endfor; ?>
              <td class="py-2 px-2 text-center font-mono tabular-nums font-semibold text-violet-800 border-r border-slate-200 bg-violet-50/40 g-avg-ph">—</td>

              <!-- STS Asli & STS Katrol -->
              <td class="p-1 border-r border-slate-200 bg-sky-50/20">
                <input type="number" min="0" max="100" <?= $isReadOnly ? 'disabled' : '' ?> value="<?= $g['sts'] !== null ? (int)$g['sts'] : '' ?>" oninput="markGradesDirty(); recalcTable()" placeholder="—" aria-label="STS Asli <?= e($stu['name']) ?>" class="g-sts w-14 px-1 py-1.5 text-center font-mono tabular-nums text-xs font-medium border border-sky-200 focus:border-sky-600 rounded bg-white focus:outline-none">
              </td>
              <td class="py-2 px-2 text-center font-mono tabular-nums font-bold text-sky-800 border-r border-slate-200 bg-sky-50/70 g-sts-katrol">—</td>

              <!-- SAS Asli & SAS Katrol -->
              <td class="p-1 border-r border-slate-200 bg-emerald-50/20">
                <input type="number" min="0" max="100" <?= $isReadOnly ? 'disabled' : '' ?> value="<?= $g['sas'] !== null ? (int)$g['sas'] : '' ?>" oninput="markGradesDirty(); recalcTable()" placeholder="—" aria-label="SAS Asli <?= e($stu['name']) ?>" class="g-sas w-14 px-1 py-1.5 text-center font-mono tabular-nums text-xs font-medium border border-emerald-200 focus:border-emerald-600 rounded bg-white focus:outline-none">
              </td>
              <td class="py-2 px-2 text-center font-mono tabular-nums font-bold text-emerald-800 border-r border-slate-200 bg-emerald-50/70 g-sas-katrol">—</td>

              <!-- Sikap Karakter K1-K3 -->
              <?php for ($i = 0; $i < 3; $i++): ?>
                <td class="p-1 border-r border-slate-100 bg-amber-50/20">
                  <input type="number" min="0" max="100" <?= $isReadOnly ? 'disabled' : '' ?> value="<?= isset($g['karakter'][$i]) && $g['karakter'][$i] !== null ? (int)$g['karakter'][$i] : '' ?>" oninput="markGradesDirty(); recalcTable()" placeholder="—" aria-label="Sikap Karakter K<?= $i + 1 ?> <?= e($stu['name']) ?>" class="g-karakter w-12 px-1 py-1.5 text-center font-mono tabular-nums text-xs border border-transparent hover:border-amber-300 focus:border-amber-600 focus:bg-white rounded bg-transparent focus:outline-none">
                </td>
              <?php endfor; ?>
              <td class="py-2 px-2 text-center font-mono tabular-nums font-bold text-amber-900 border-r border-slate-200 bg-amber-50/60 g-avg-karakter">—</td>

              <!-- Nilai Akhir -->
              <td class="py-2 px-3 text-center font-mono tabular-nums font-bold text-indigo-950 bg-indigo-50/70 g-final">—</td>
            </tr>
          <?php endforeach; ?>
          <?php if (count($classStudents) === 0): ?>
            <tr>
              <td colspan="26" class="py-12 text-center text-sm text-slate-500">
                Belum ada siswa aktif pada kelas ini. Tambahkan siswa di menu Data Siswa.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<script>
const GRADE_CLASS_ID = <?= json_encode($selectedClassId) ?>;
const GRADE_CLASS_NAME = <?= json_encode($selectedClassName) ?>;
const GRADE_SUBJECT = <?= json_encode($selectedSubject) ?>;
const GRADE_SCHOOL_NAME = <?= json_encode((string)($stsSettings['schoolName'] ?? 'SEKOLAH'), JSON_UNESCAPED_UNICODE) ?>;
const GRADE_IS_READONLY = <?= $isReadOnly ? 'true' : 'false' ?>;
let gradesDirty = false;

function showGradeMsg(text, type) {
  const m = document.getElementById('grade-msg');
  if (!m) return;
  m.textContent = text;
  if (type === 'error') {
    m.className = 'text-xs font-medium text-rose-800 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3';
  } else if (type === 'info') {
    m.className = 'text-xs font-medium text-sky-800 bg-sky-50 border border-sky-200 rounded-xl px-4 py-3';
  } else {
    m.className = 'text-xs font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3';
  }
}

function markGradesDirty() {
  gradesDirty = true;
  const lbl = document.getElementById('grade-save-label');
  if (lbl) lbl.textContent = 'Simpan Perubahan*';
  const msg = document.getElementById('grade-msg');
  if (msg) msg.classList.add('hidden');
}

function setKatrolBase(base) {
  const input = document.getElementById('k-scale-base');
  if (input) input.value = base;
  const bClass = document.getElementById('k-base-btn-class');
  const bHundred = document.getElementById('k-base-btn-hundred');
  if (bClass) bClass.className = 'px-3 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer ' + (base === 'class' ? 'bg-gradient-to-r from-emerald-600 to-teal-600 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900');
  if (bHundred) bHundred.className = 'px-3 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer ' + (base === 'hundred' ? 'bg-gradient-to-r from-emerald-600 to-teal-600 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900');
  markGradesDirty();
  recalcTable();
}

function parseScoreVal(el) {
  if (!el) return null;
  const v = el.value.trim();
  if (v === '') return null;
  const n = Number(v);
  return Number.isNaN(n) ? null : Math.max(0, Math.min(100, Math.round(n)));
}

function calcAvgList(arr) {
  const valid = arr.filter((v) => v !== null && !Number.isNaN(v));
  if (!valid.length) return null;
  return valid.reduce((a, b) => a + b, 0) / valid.length;
}

function calcKatrol(raw, rMin, rMax, tMin, tMax, base) {
  if (raw === null) return null;
  const low = Math.min(tMin, tMax);
  const high = Math.max(tMin, tMax);
  if (base === 'hundred') return Math.round(low + Math.max(0, Math.min(1, raw / 100)) * (high - low));
  if (rMin === null || rMax === null) return Math.round(raw);
  if (rMax === rMin) return Math.round(Math.max(low, Math.min(high, raw)));
  return Math.round(low + Math.max(0, Math.min(1, (raw - rMin) / (rMax - rMin))) * (high - low));
}

function clampKatrolInput(id, fallback) {
  const raw = document.getElementById(id)?.value;
  const n = raw === '' || raw === undefined ? fallback : Number(raw);
  if (Number.isNaN(n)) return fallback;
  return Math.max(0, Math.min(100, n));
}

function recalcTable() {
  const rows = Array.from(document.querySelectorAll('.grade-row'));
  const stsVals = rows.map((r) => parseScoreVal(r.querySelector('.g-sts'))).filter((v) => v !== null);
  const sasVals = rows.map((r) => parseScoreVal(r.querySelector('.g-sas'))).filter((v) => v !== null);
  const stsMinObs = stsVals.length ? Math.min(...stsVals) : null;
  const stsMaxObs = stsVals.length ? Math.max(...stsVals) : null;
  const sasMinObs = sasVals.length ? Math.min(...sasVals) : null;
  const sasMaxObs = sasVals.length ? Math.max(...sasVals) : null;

  const stsRangeEl = document.getElementById('sts-obs-range');
  const sasRangeEl = document.getElementById('sas-obs-range');
  if (stsRangeEl) stsRangeEl.textContent = `Asli Kelas: Min ${stsMinObs !== null ? stsMinObs : '—'} · Max ${stsMaxObs !== null ? stsMaxObs : '—'}`;
  if (sasRangeEl) sasRangeEl.textContent = `Asli Kelas: Min ${sasMinObs !== null ? sasMinObs : '—'} · Max ${sasMaxObs !== null ? sasMaxObs : '—'}`;

  const tStsMin = clampKatrolInput('k-sts-min', 75);
  const tStsMax = clampKatrolInput('k-sts-max', 95);
  const tSasMin = clampKatrolInput('k-sas-min', 75);
  const tSasMax = clampKatrolInput('k-sas-max', 96);
  const base = document.getElementById('k-scale-base')?.value || 'class';

  rows.forEach((r) => {
    const tugas = Array.from(r.querySelectorAll('.g-tugas')).map(parseScoreVal);
    const ph = Array.from(r.querySelectorAll('.g-ph')).map(parseScoreVal);
    const sts = parseScoreVal(r.querySelector('.g-sts'));
    const sas = parseScoreVal(r.querySelector('.g-sas'));
    const karakter = Array.from(r.querySelectorAll('.g-karakter')).map(parseScoreVal);

    const avgTugas = calcAvgList(tugas);
    const avgPh = calcAvgList(ph);
    const avgKar = calcAvgList(karakter);
    const stsK = calcKatrol(sts, stsMinObs, stsMaxObs, tStsMin, tStsMax, base);
    const sasK = calcKatrol(sas, sasMinObs, sasMaxObs, tSasMin, tSasMax, base);

    r.querySelector('.g-avg-tugas').textContent = avgTugas !== null ? avgTugas.toFixed(1) : '—';
    r.querySelector('.g-avg-ph').textContent = avgPh !== null ? avgPh.toFixed(1) : '—';
    r.querySelector('.g-sts-katrol').textContent = stsK !== null ? String(stsK) : '—';
    r.querySelector('.g-sas-katrol').textContent = sasK !== null ? String(sasK) : '—';
    r.querySelector('.g-avg-karakter').textContent = avgKar !== null ? avgKar.toFixed(1) : '—';

    const filled = [...tugas, ...ph, stsK, sasK, ...karakter].filter((v) => v !== null);
    r.querySelector('.g-final').textContent = filled.length ? String(Math.round(filled.reduce((a, b) => a + b, 0) / filled.length)) : '—';
  });
}
recalcTable();

async function saveAllGrades() {
  const btn = document.getElementById('grade-save-btn');
  const lbl = document.getElementById('grade-save-label');
  const m = document.getElementById('grade-msg');
  if (btn) btn.disabled = true;
  if (lbl) lbl.textContent = 'Menyimpan...';
  try {
    const records = Array.from(document.querySelectorAll('.grade-row')).map((r) => ({
      studentId: r.dataset.studentId,
      classId: GRADE_CLASS_ID,
      subject: GRADE_SUBJECT,
      tugas: Array.from(r.querySelectorAll('.g-tugas')).map(parseScoreVal),
      ph: Array.from(r.querySelectorAll('.g-ph')).map(parseScoreVal),
      sts: parseScoreVal(r.querySelector('.g-sts')),
      sas: parseScoreVal(r.querySelector('.g-sas')),
      karakter: Array.from(r.querySelectorAll('.g-karakter')).map(parseScoreVal),
    }));
    await SKSD.post('grades_save_bulk', { records });
    await SKSD.post('katrol_save', {
      classId: GRADE_CLASS_ID,
      subject: GRADE_SUBJECT,
      stsMin: clampKatrolInput('k-sts-min', 75),
      stsMax: clampKatrolInput('k-sts-max', 95),
      sasMin: clampKatrolInput('k-sas-min', 75),
      sasMax: clampKatrolInput('k-sas-max', 96),
      scaleBase: document.getElementById('k-scale-base')?.value || 'class',
    });
    gradesDirty = false;
    if (lbl) lbl.textContent = 'Simpan Nilai';
    if (m) {
      m.textContent = 'Semua nilai & pedoman katrol berhasil disimpan.';
      m.className = 'text-xs font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3';
    }
    SKSD.toast('Semua nilai & pedoman katrol berhasil disimpan.', 'success');
  } catch (err) {
    if (m) {
      m.textContent = err.message || 'Gagal menyimpan nilai.';
      m.className = 'text-xs font-medium text-rose-800 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3';
    }
    if (lbl) lbl.textContent = gradesDirty ? 'Simpan Perubahan*' : 'Simpan Nilai';
  } finally {
    if (btn) btn.disabled = false;
  }
}

function downloadInputTemplate() {
  if (typeof XLSX === 'undefined') {
    SKSD.toast('Pustaka Excel belum termuat.', 'error');
    return;
  }
  const rows = Array.from(document.querySelectorAll('.grade-row'));
  if (rows.length === 0) {
    showGradeMsg('Belum ada siswa aktif pada kelas ini untuk dibuatkan templat Excel.', 'error');
    return;
  }
  const headers = [
    'No', 'NIS', 'NISN', 'Nama Siswa',
    'Tugas 1', 'Tugas 2', 'Tugas 3', 'Tugas 4', 'Tugas 5', 'Tugas 6', 'Tugas 7',
    'PH 1', 'PH 2', 'PH 3', 'PH 4', 'PH 5', 'PH 6',
    'STS Asli', 'SAS Asli',
    'Sikap K1', 'Sikap K2', 'Sikap K3',
  ];
  const body = rows.map((r, idx) => {
    const valOrEmpty = (el) => {
      const n = parseScoreVal(el);
      return n === null ? '' : n;
    };
    return [
      idx + 1,
      r.dataset.nis || '',
      r.dataset.nisn || '',
      r.dataset.name || '',
      ...Array.from(r.querySelectorAll('.g-tugas')).map(valOrEmpty),
      ...Array.from(r.querySelectorAll('.g-ph')).map(valOrEmpty),
      valOrEmpty(r.querySelector('.g-sts')),
      valOrEmpty(r.querySelector('.g-sas')),
      ...Array.from(r.querySelectorAll('.g-karakter')).map(valOrEmpty),
    ];
  });
  const ws = XLSX.utils.aoa_to_sheet([headers, ...body]);
  ws['!cols'] = [
    { wch: 5 }, { wch: 14 }, { wch: 15 }, { wch: 28 },
    ...Array(7).fill({ wch: 9 }),
    ...Array(6).fill({ wch: 8 }),
    { wch: 10 }, { wch: 10 },
    ...Array(3).fill({ wch: 10 }),
  ];
  const wb = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb, ws, 'Template_Nilai');
  const safeClass = (GRADE_CLASS_NAME || 'Kelas').replace(/[^A-Za-z0-9_-]/g, '_');
  const safeSubject = (GRADE_SUBJECT || 'Mapel').replace(/[^A-Za-z0-9_-]/g, '_');
  XLSX.writeFile(wb, `Template_Nilai_Guru_${safeClass}_${safeSubject}.xlsx`);
  showGradeMsg(`Templat Excel untuk ${GRADE_CLASS_NAME} — ${GRADE_SUBJECT} berhasil diunduh.`, 'info');
}

async function importInputExcel(inputEl) {
  const file = inputEl?.files?.[0];
  if (inputEl) inputEl.value = '';
  if (!file || GRADE_IS_READONLY) return;
  if (typeof XLSX === 'undefined') {
    SKSD.toast('Pustaka Excel belum termuat.', 'error');
    return;
  }

  try {
    const buffer = await file.arrayBuffer();
    const wb = XLSX.read(buffer, { type: 'array' });
    const firstSheet = wb.SheetNames[0];
    if (!firstSheet) throw new Error('File Excel tidak memiliki sheet yang valid.');
    const sheet = wb.Sheets[firstSheet];
    const matrix = XLSX.utils.sheet_to_json(sheet, { header: 1, defval: '' });
    if (matrix.length < 2) {
      throw new Error('Isi file Excel kosong atau tidak memiliki baris data.');
    }

    const norm = (val) => String(val ?? '').trim().toLowerCase().replace(/\s+/g, ' ');

    let headerRowIdx = -1;
    for (let r = 0; r < Math.min(matrix.length, 15); r++) {
      const rowCells = (matrix[r] || []).map(norm);
      if (
        rowCells.includes('nis') ||
        rowCells.includes('nisn') ||
        rowCells.includes('nama siswa') ||
        rowCells.includes('nama')
      ) {
        headerRowIdx = r;
        break;
      }
    }
    if (headerRowIdx === -1) {
      throw new Error('Header kolom tidak dikenali. Pastikan file memiliki kolom NIS / NISN / Nama Siswa.');
    }

    const headerMap = new Map();
    (matrix[headerRowIdx] || []).forEach((cell, colIdx) => {
      const key = norm(cell);
      if (key && !headerMap.has(key)) headerMap.set(key, colIdx);
    });

    const findCol = (aliases) => {
      for (const a of aliases) {
        if (headerMap.has(a)) return headerMap.get(a);
      }
      return -1;
    };

    const nisCol = findCol(['nis']);
    const nisnCol = findCol(['nisn']);
    const nameCol = findCol(['nama siswa', 'nama']);
    const tugasCols = [1, 2, 3, 4, 5, 6, 7].map((n) => findCol([`tugas ${n}`, `tugas${n}`, `t${n}`, `t ${n}`]));
    const phCols = [1, 2, 3, 4, 5, 6].map((n) => findCol([`ph ${n}`, `ph${n}`, `uh ${n}`, `uh${n}`]));
    const stsCol = findCol(['sts asli', 'sts']);
    const sasCol = findCol(['sas asli', 'sas']);
    const karakterCols = [1, 2, 3].map((n) => findCol([`sikap k${n}`, `k${n}`, `karakter ${n}`, `sikap ${n}`]));

    const domRows = Array.from(document.querySelectorAll('.grade-row'));
    const rowByNis = new Map();
    const rowByNisn = new Map();
    const rowByName = new Map();
    domRows.forEach((tr) => {
      if (tr.dataset.nis) rowByNis.set(norm(tr.dataset.nis), tr);
      if (tr.dataset.nisn) rowByNisn.set(norm(tr.dataset.nisn), tr);
      if (tr.dataset.name) rowByName.set(norm(tr.dataset.name), tr);
    });

    const parseRawScore = (raw) => {
      if (raw === undefined || raw === null) return null;
      const s = String(raw).trim();
      if (s === '') return null;
      const n = Number(s);
      if (Number.isNaN(n)) return null;
      return Math.max(0, Math.min(100, Math.round(n)));
    };

    let matchedStudents = 0;
    let updatedCells = 0;

    for (let r = headerRowIdx + 1; r < matrix.length; r++) {
      const row = matrix[r] || [];
      const nisVal = nisCol >= 0 ? norm(row[nisCol]) : '';
      const nisnVal = nisnCol >= 0 ? norm(row[nisnCol]) : '';
      const nameVal = nameCol >= 0 ? norm(row[nameCol]) : '';
      if (!nisVal && !nisnVal && !nameVal) continue;

      const tr =
        (nisVal ? rowByNis.get(nisVal) : undefined) ||
        (nisnVal ? rowByNisn.get(nisnVal) : undefined) ||
        (nameVal ? rowByName.get(nameVal) : undefined);
      if (!tr) continue;

      matchedStudents += 1;

      const tugasInputs = tr.querySelectorAll('.g-tugas');
      tugasCols.forEach((colIdx, idx) => {
        if (colIdx >= 0 && tugasInputs[idx]) {
          const parsed = parseRawScore(row[colIdx]);
          if (parsed !== null) {
            tugasInputs[idx].value = String(parsed);
            updatedCells += 1;
          }
        }
      });

      const phInputs = tr.querySelectorAll('.g-ph');
      phCols.forEach((colIdx, idx) => {
        if (colIdx >= 0 && phInputs[idx]) {
          const parsed = parseRawScore(row[colIdx]);
          if (parsed !== null) {
            phInputs[idx].value = String(parsed);
            updatedCells += 1;
          }
        }
      });

      const stsInput = tr.querySelector('.g-sts');
      if (stsCol >= 0 && stsInput) {
        const parsed = parseRawScore(row[stsCol]);
        if (parsed !== null) {
          stsInput.value = String(parsed);
          updatedCells += 1;
        }
      }

      const sasInput = tr.querySelector('.g-sas');
      if (sasCol >= 0 && sasInput) {
        const parsed = parseRawScore(row[sasCol]);
        if (parsed !== null) {
          sasInput.value = String(parsed);
          updatedCells += 1;
        }
      }

      const karInputs = tr.querySelectorAll('.g-karakter');
      karakterCols.forEach((colIdx, idx) => {
        if (colIdx >= 0 && karInputs[idx]) {
          const parsed = parseRawScore(row[colIdx]);
          if (parsed !== null) {
            karInputs[idx].value = String(parsed);
            updatedCells += 1;
          }
        }
      });
    }

    if (matchedStudents === 0) {
      throw new Error('Tidak ada siswa yang cocok dengan daftar siswa aktif kelas ini (cek kolom NIS / NISN / Nama Siswa).');
    }

    markGradesDirty();
    recalcTable();
    const infoMsg = `Berhasil mengimpor ${updatedCells} nilai untuk ${matchedStudents} siswa. Klik "Simpan Perubahan*" untuk menyimpan ke sistem.`;
    showGradeMsg(infoMsg, 'success');
    SKSD.toast(`Impor selesai (${updatedCells} nilai untuk ${matchedStudents} siswa).`, 'success');
  } catch (err) {
    const errMsg = err?.message || 'Gagal membaca file Excel.';
    showGradeMsg(errMsg, 'error');
    SKSD.toast(errMsg, 'error');
  }
}

function exportInputExcel() {
  if (typeof XLSX === 'undefined') {
    SKSD.toast('Pustaka Excel belum termuat.', 'error');
    return;
  }
  const rows = Array.from(document.querySelectorAll('.grade-row')).filter((r) => !r.classList.contains('hidden'));
  if (rows.length === 0) return;

  const base = document.getElementById('k-scale-base')?.value || 'class';
  const tStsMin = clampKatrolInput('k-sts-min', 75);
  const tStsMax = clampKatrolInput('k-sts-max', 95);
  const tSasMin = clampKatrolInput('k-sas-min', 75);
  const tSasMax = clampKatrolInput('k-sas-max', 96);

  const titleRows = [
    [`DAFTAR NILAI GURU — ${(GRADE_SCHOOL_NAME || 'SEKOLAH').toUpperCase()}`],
    [`Kelas: ${GRADE_CLASS_NAME} | Mata Pelajaran: ${GRADE_SUBJECT} | Basis Katrol: ${base === 'hundred' ? 'Skala 0–100' : 'Min–Max Kelas'} (STS ${tStsMin}–${tStsMax}, SAS ${tSasMin}–${tSasMax})`],
    [],
  ];

  const headers = [
    'No', 'NIS', 'NISN', 'Nama Siswa',
    'Tugas 1', 'Tugas 2', 'Tugas 3', 'Tugas 4', 'Tugas 5', 'Tugas 6', 'Tugas 7', 'Rata Tugas',
    'PH 1', 'PH 2', 'PH 3', 'PH 4', 'PH 5', 'PH 6', 'Rata PH',
    'STS Asli', 'STS Katrol', 'SAS Asli', 'SAS Katrol',
    'Sikap K1', 'Sikap K2', 'Sikap K3', 'Rata Sikap', 'Nilai Akhir',
  ];

  const body = rows.map((r, idx) => {
    const numOrEmpty = (el) => {
      const n = parseScoreVal(el);
      return n === null ? '' : n;
    };
    const cellNum = (sel) => {
      const t = (r.querySelector(sel)?.textContent || '').trim();
      if (!t || t === '—') return '';
      const n = Number(t);
      return Number.isNaN(n) ? t : n;
    };
    return [
      idx + 1,
      r.dataset.nis || '',
      r.dataset.nisn || '',
      r.dataset.name || '',
      ...Array.from(r.querySelectorAll('.g-tugas')).map(numOrEmpty),
      cellNum('.g-avg-tugas'),
      ...Array.from(r.querySelectorAll('.g-ph')).map(numOrEmpty),
      cellNum('.g-avg-ph'),
      numOrEmpty(r.querySelector('.g-sts')),
      cellNum('.g-sts-katrol'),
      numOrEmpty(r.querySelector('.g-sas')),
      cellNum('.g-sas-katrol'),
      ...Array.from(r.querySelectorAll('.g-karakter')).map(numOrEmpty),
      cellNum('.g-avg-karakter'),
      cellNum('.g-final'),
    ];
  });

  const ws = XLSX.utils.aoa_to_sheet([...titleRows, headers, ...body]);
  ws['!cols'] = [
    { wch: 5 }, { wch: 14 }, { wch: 15 }, { wch: 28 },
    ...Array(7).fill({ wch: 9 }), { wch: 11 },
    ...Array(6).fill({ wch: 8 }), { wch: 10 },
    { wch: 10 }, { wch: 11 }, { wch: 10 }, { wch: 11 },
    ...Array(3).fill({ wch: 9 }), { wch: 11 }, { wch: 12 },
  ];
  const wb = XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb, ws, 'Input_Nilai_Guru');
  const safeClass = (GRADE_CLASS_NAME || 'Kelas').replace(/[^A-Za-z0-9_-]/g, '_');
  const safeSubject = (GRADE_SUBJECT || 'Mapel').replace(/[^A-Za-z0-9_-]/g, '_');
  XLSX.writeFile(wb, `Nilai_Guru_${safeClass}_${safeSubject}.xlsx`);
}
</script>
