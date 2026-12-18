<?php
declare(strict_types=1);

$today = todayIso();
$activeStudents = array_values(array_filter($state['students'], static fn (array $s): bool => strcasecmp(trim((string)($s['status'] ?? '')), 'Aktif') === 0));
$todayAbsences = array_values(array_filter($state['absences'], static fn (array $a): bool => ($a['date'] ?? '') === $today));
$todayFull = array_values(array_filter($state['fullAttendance'], static fn (array $f): bool => ($f['date'] ?? '') === $today));
$pendingCurhat = array_values(array_filter($state['curhat'], static fn (array $c): bool => ($c['status'] ?? '') === 'Menunggu'));

$sakitCount = count(array_filter($todayAbsences, static fn (array $a): bool => ($a['status'] ?? '') === 'Sakit'));
$izinCount = count(array_filter($todayAbsences, static fn (array $a): bool => ($a['status'] ?? '') === 'Izin'));
$alphaCount = count(array_filter($todayAbsences, static fn (array $a): bool => ($a['status'] ?? '') === 'Alpha'));

$classMap = [];
foreach ($state['classes'] as $c) {
    $classMap[$c['id']] = $c;
}

$teacherByClassMap = [];
foreach (($state['homeroomTeachers'] ?? []) as $ht) {
    if (!empty($ht['classId'])) {
        $teacherByClassMap[(string)$ht['classId']] = (string)($ht['name'] ?? '');
    }
}

$classStats = [];
foreach ($state['classes'] as $cls) {
    $cid = (string)$cls['id'];
    $clsStudents = array_filter($activeStudents, static fn (array $s): bool => (string)($s['classId'] ?? '') === $cid);
    $absToday = array_filter($todayAbsences, static fn (array $a): bool => (string)($a['classId'] ?? '') === $cid);
    $sCnt = count(array_filter($absToday, static fn (array $a): bool => ($a['status'] ?? '') === 'Sakit'));
    $iCnt = count(array_filter($absToday, static fn (array $a): bool => ($a['status'] ?? '') === 'Izin'));
    $aCnt = count(array_filter($absToday, static fn (array $a): bool => ($a['status'] ?? '') === 'Alpha'));
    $isFullToday = count(array_filter($todayFull, static fn (array $f): bool => (string)($f['classId'] ?? '') === $cid)) > 0;
    $studentCnt = count($clsStudents);
    $absCnt = count($absToday);
    $absentPct = $studentCnt > 0 ? round(($absCnt / $studentCnt) * 100, 1) : 0;
    $waliName = ($teacherByClassMap[$cid] ?? '') !== '' ? $teacherByClassMap[$cid] : (trim((string)($cls['homeroomTeacher'] ?? '')) ?: '—');

    $classStats[] = [
        'cls' => $cls,
        'waliName' => $waliName,
        'studentCount' => $studentCnt,
        'absTodayCount' => $absCnt,
        'sCount' => $sCnt,
        'iCount' => $iCnt,
        'aCount' => $aCnt,
        'isFullToday' => $isFullToday,
        'absentPct' => $absentPct,
    ];
}

$classesWithAbsences = array_values(array_filter($classStats, static fn (array $item): bool => $item['absTodayCount'] > 0));
usort($classesWithAbsences, static function (array $a, array $b): int {
    if ($b['absTodayCount'] !== $a['absTodayCount']) {
        return $b['absTodayCount'] <=> $a['absTodayCount'];
    }
    if ($b['aCount'] !== $a['aCount']) {
        return $b['aCount'] <=> $a['aCount'];
    }
    return strnatcasecmp((string)($a['cls']['name'] ?? ''), (string)($b['cls']['name'] ?? ''));
});

$top6AbsenceClasses = array_slice($classesWithAbsences, 0, 6);
$maxTopAbsence = count($top6AbsenceClasses) > 0 ? max(1, (int)$top6AbsenceClasses[0]['absTodayCount']) : 1;
$recordedClassesCount = count(array_filter($classStats, static fn (array $item): bool => $item['absTodayCount'] > 0 || $item['isFullToday']));
$unrecordedClassesCount = max(0, count($state['classes']) - $recordedClassesCount);
$totalClassesCount = count($state['classes']);
$totalTodayAbs = count($todayAbsences);

$studentSemAvg = [];
foreach (($state['semesterScores'] ?? []) as $sc) {
    $scores = array_values(array_filter($sc['scores'] ?? [], static fn($v) => is_numeric($v)));
    if (count($scores) > 0) {
        $studentSemAvg[$sc['studentId']] = array_sum($scores) / count($scores);
    }
}

$gradeLevelList = [];
foreach ($state['classes'] as $cls) {
    $gl = trim((string)($cls['gradeLevel'] ?? '')) ?: 'Lainnya';
    if (!in_array($gl, $gradeLevelList, true)) $gradeLevelList[] = $gl;
}

$gradeLevelRankingsPHP = [];
foreach ($gradeLevelList as $lvl) {
    $lvlClassIds = [];
    foreach ($state['classes'] as $cls) {
        if ((trim((string)($cls['gradeLevel'] ?? '')) ?: 'Lainnya') === $lvl) {
            $lvlClassIds[] = $cls['id'];
        }
    }
    $lvlStudents = array_values(array_filter($activeStudents, static fn($s) => in_array($s['classId'], $lvlClassIds, true)));
    $stuRankList = [];
    foreach ($lvlStudents as $stu) {
        $avg = $studentSemAvg[$stu['id']] ?? 0;
        if ($avg > 0) {
            $stuRankList[] = [
                'stu' => $stu,
                'clsName' => $classMap[$stu['classId']]['name'] ?? 'Kelas',
                'avg' => $avg,
            ];
        }
    }
    usort($stuRankList, static fn($a, $b) => $b['avg'] <=> $a['avg']);
    $top5 = array_slice($stuRankList, 0, 5);
    if (count($top5) > 0) {
        $gradeLevelRankingsPHP[] = ['level' => $lvl, 'topStudents' => $top5];
    }
}

$studentPoints = [];
foreach (($state['disciplineRecords'] ?? []) as $dr) {
    $sid = (string)($dr['studentId'] ?? '');
    if ($sid !== '') {
        $studentPoints[$sid] = ($studentPoints[$sid] ?? 0) + (int)($dr['points'] ?? 0);
    }
}
$topViolationByGradeLevel = [];
$hasAnyViolations = false;
foreach ($gradeLevelList as $lvl) {
    $clsIdsInLevel = [];
    foreach ($state['classes'] as $c) {
        if ((trim((string)($c['gradeLevel'] ?? '')) ?: 'Lainnya') === $lvl) {
            $clsIdsInLevel[(string)$c['id']] = true;
        }
    }
    $violators = [];
    $totalPtsLevel = 0;
    foreach ($activeStudents as $stu) {
        if (!isset($clsIdsInLevel[(string)$stu['classId']])) {
            continue;
        }
        $pts = $studentPoints[(string)$stu['id']] ?? 0;
        if ($pts > 0) {
            $totalPtsLevel += $pts;
            $violators[] = [
                'stu' => $stu,
                'clsName' => $classMap[$stu['classId']]['name'] ?? 'Kelas',
                'points' => $pts,
            ];
        }
    }
    usort($violators, static function (array $a, array $b): int {
        if ($b['points'] !== $a['points']) {
            return $b['points'] <=> $a['points'];
        }
        return strnatcasecmp((string)($a['stu']['name'] ?? ''), (string)($b['stu']['name'] ?? ''));
    });
    if (count($violators) > 0) {
        $hasAnyViolations = true;
    }
    $top5 = [];
    foreach (array_slice($violators, 0, 5) as $idx => $item) {
        $item['rank'] = $idx + 1;
        $top5[] = $item;
    }
    $topViolationByGradeLevel[] = [
        'level' => $lvl,
        'topStudents' => $top5,
        'violatorCount' => count($violators),
        'totalPoints' => $totalPtsLevel,
    ];
}
?>
<div class="space-y-6">
  <!-- Top Hero Summary Band -->
  <section class="relative overflow-hidden bg-gradient-to-r from-indigo-700 via-blue-700 to-teal-600 text-white rounded-2xl p-6 lg:px-8 lg:py-7 flex flex-col gap-5 shadow-sm">
    <div aria-hidden="true" class="pointer-events-none absolute -right-16 -top-16 w-64 h-64 rounded-full bg-white/10 blur-2xl"></div>
    <div aria-hidden="true" class="pointer-events-none absolute right-40 -bottom-20 w-56 h-56 rounded-full bg-rose-400/20 blur-2xl"></div>

    <div class="relative space-y-2">
      <div class="flex flex-wrap items-center gap-2.5">
        <p class="text-xs font-medium text-sky-100">
          <?= $role === 'guru' ? 'Workspace Administrasi Guru' : 'Portal Belajar Siswa' ?> · <?= e(formatIndoDate($today)) ?>
        </p>
        <?php
          $dashAutoBackup = is_array($state['autoBackupSettings'] ?? null) ? $state['autoBackupSettings'] : [];
          $showDashBackupBadge = ($user['role'] ?? '') === 'admin' && !empty($dashAutoBackup['enabled']);
          $isDashBackupConnected = ($dashAutoBackup['connectionStatus'] ?? 'disconnected') === 'connected';
        ?>
        <?php if ($showDashBackupBadge): ?>
          <?php if ($isDashBackupConnected): ?>
            <span
              role="status"
              title="<?= e((string)($dashAutoBackup['lastStatusMessage'] ?? 'Backup Otomatis Terhubung')) ?>"
              class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-emerald-500 text-white text-[11px] font-bold shadow-xs"
            >
              <i data-lucide="wifi" class="w-3.5 h-3.5 shrink-0"></i>
              <span>Terhubung</span>
            </span>
          <?php else: ?>
            <span
              role="status"
              title="<?= e((string)($dashAutoBackup['lastStatusMessage'] ?? 'Backup Otomatis Terputus Hubungan')) ?>"
              class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-yellow-400 text-yellow-950 text-[11px] font-bold shadow-xs"
            >
              <i data-lucide="wifi-off" class="w-3.5 h-3.5 shrink-0"></i>
              <span>Terputus Hubungan</span>
            </span>
          <?php endif; ?>
        <?php endif; ?>
      </div>
      <h2 class="text-2xl font-bold text-white tracking-tight text-balance">
        <?= $role === 'guru'
          ? 'Ringkasan Operasional Kelas, Absensi & Penilaian'
          : 'Selamat Datang di Portal Belajar & Ruang Aman Siswa' ?>
      </h2>
      <p class="text-sm text-indigo-100 leading-relaxed">
        <?= $role === 'guru'
          ? 'Pantau ketidakhadiran harian, arsip kelas masuk penuh, rekap nilai Tugas 1–7, PH 1–6, katrol STS/SAS, sikap karakter, kedisiplinan siswa, serta aspirasi siswa dalam satu tampilan.'
          : 'Akses modul pembelajaran terbaru dari guru mata pelajaran dan sampaikan cerita atau kendala belajarmu secara aman melalui Ruang Curhat Siswa.' ?>
      </p>
    </div>
  </section>

  <!-- 4-Column Colorful KPI Row -->
  <section class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
    <a href="index.php?menu=kelas" class="text-left bg-gradient-to-br from-indigo-50/90 via-white to-blue-50/60 border border-indigo-200/80 hover:border-indigo-300 rounded-xl overflow-hidden flex flex-col justify-between transition-all duration-150 hover:-translate-y-0.5">
      <div class="h-1 w-full bg-gradient-to-r from-indigo-500 to-blue-500"></div>
      <div class="px-3.5 py-3 flex-1 flex flex-col justify-between">
        <div class="flex items-center justify-between gap-2 text-indigo-900 text-[11px] font-semibold leading-tight">
          <span>Total Rombongan Belajar</span>
          <span class="p-1.5 rounded-lg bg-indigo-100 text-indigo-700 shrink-0">
            <i data-lucide="graduation-cap" class="w-3.5 h-3.5"></i>
          </span>
        </div>
        <div class="mt-1.5">
          <div id="dash-kpi-classes-val" class="text-xl sm:text-2xl font-bold text-slate-900 font-mono tabular-nums leading-tight"><?= count($state['classes']) ?></div>
          <p id="dash-kpi-classes-sub" class="text-[11px] text-slate-600 mt-0.5 leading-snug"><?= count($activeStudents) ?> siswa aktif terdaftar</p>
        </div>
      </div>
    </a>

    <a href="index.php?menu=absensi-ketidakhadiran" class="text-left bg-gradient-to-br from-amber-50/90 via-white to-orange-50/60 border border-amber-200/80 hover:border-amber-300 rounded-xl overflow-hidden flex flex-col justify-between transition-all duration-150 hover:-translate-y-0.5">
      <div class="h-1 w-full bg-gradient-to-r from-amber-500 to-orange-500"></div>
      <div class="px-3.5 py-3 flex-1 flex flex-col justify-between">
        <div class="flex items-center justify-between gap-2 text-amber-900 text-[11px] font-semibold leading-tight">
          <span>Ketidakhadiran Hari Ini</span>
          <span class="p-1.5 rounded-lg bg-amber-100 text-amber-700 shrink-0">
            <i data-lucide="users" class="w-3.5 h-3.5"></i>
          </span>
        </div>
        <div class="mt-1.5">
          <div id="dash-kpi-abs-val" class="text-xl sm:text-2xl font-bold text-slate-900 font-mono tabular-nums leading-tight"><?= count($todayAbsences) ?></div>
          <p id="dash-kpi-abs-sub" class="text-[11px] text-slate-600 mt-0.5 leading-snug">Sakit <?= $sakitCount ?> · Izin <?= $izinCount ?> · Alpha <?= $alphaCount ?></p>
        </div>
      </div>
    </a>

    <a href="index.php?menu=absensi-masuk-semua" class="text-left bg-gradient-to-br from-emerald-50/90 via-white to-teal-50/60 border border-emerald-200/80 hover:border-emerald-300 rounded-xl overflow-hidden flex flex-col justify-between transition-all duration-150 hover:-translate-y-0.5">
      <div class="h-1 w-full bg-gradient-to-r from-emerald-500 to-teal-500"></div>
      <div class="px-3.5 py-3 flex-1 flex flex-col justify-between">
        <div class="flex items-center justify-between gap-2 text-emerald-900 text-[11px] font-semibold leading-tight">
          <span>Kelas Masuk Semua</span>
          <span class="p-1.5 rounded-lg bg-emerald-100 text-emerald-700 shrink-0">
            <i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i>
          </span>
        </div>
        <div class="mt-1.5">
          <div id="dash-kpi-full-val" class="text-xl sm:text-2xl font-bold text-slate-900 font-mono tabular-nums leading-tight"><?= count($state['fullAttendance']) ?></div>
          <p id="dash-kpi-full-sub" class="text-[11px] text-slate-600 mt-0.5 leading-snug"><?= count($todayFull) ?> kelas hadir 100% hari ini</p>
        </div>
      </div>
    </a>

    <a href="index.php?menu=curhat-daftar" class="text-left bg-gradient-to-br from-rose-50/90 via-white to-pink-50/60 border border-rose-200/80 hover:border-rose-300 rounded-xl overflow-hidden flex flex-col justify-between transition-all duration-150 hover:-translate-y-0.5">
      <div class="h-1 w-full bg-gradient-to-r from-rose-500 to-pink-500"></div>
      <div class="px-3.5 py-3 flex-1 flex flex-col justify-between">
        <div class="flex items-center justify-between gap-2 text-rose-900 text-[11px] font-semibold leading-tight">
          <span>Antrean Ruang Curhat</span>
          <span class="p-1.5 rounded-lg bg-rose-100 text-rose-700 shrink-0">
            <i data-lucide="message-square-heart" class="w-3.5 h-3.5"></i>
          </span>
        </div>
        <div class="mt-1.5">
          <div id="dash-kpi-curhat-val" class="text-xl sm:text-2xl font-bold text-slate-900 font-mono tabular-nums leading-tight"><?= count($pendingCurhat) ?></div>
          <p id="dash-kpi-curhat-sub" class="text-[11px] text-slate-600 mt-0.5 leading-snug">Menunggu balasan · <?= count($state['curhat']) ?> total pesan</p>
        </div>
      </div>
    </a>
  </section>

  <!-- 1. Status Kelas Hari Ini — Statistik 6 Besar Ketidakhadiran Terbanyak -->
  <section class="bg-white border border-indigo-100 rounded-2xl overflow-hidden shadow-xs">
    <div class="px-6 py-4 bg-gradient-to-r from-indigo-50/80 via-blue-50/50 to-white border-b border-indigo-100 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-start gap-3">
        <span class="p-2 rounded-lg bg-indigo-100 text-indigo-700 shrink-0 mt-0.5">
          <i data-lucide="bar-chart-3" class="w-4 h-4"></i>
        </span>
        <div>
          <h3 class="text-base font-semibold text-slate-900">Status Kelas Hari Ini</h3>
          <p class="text-xs text-slate-500 mt-0.5">
            Statistik 6 besar kelas dengan jumlah ketidakhadiran terbanyak · <?= e($today) ?>
          </p>
        </div>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <a href="index.php?menu=absensi-status-hari-ini" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-indigo-800 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200/80 rounded-lg transition-colors whitespace-nowrap">
          Detail Status Kelas →
        </a>
        <a href="index.php?menu=absensi-ketidakhadiran" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200/80 rounded-lg transition-colors whitespace-nowrap">
          Catat Absensi →
        </a>
      </div>
    </div>

    <div class="p-6 space-y-5">
      <!-- Ringkasan Statistik Harian -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="rounded-xl border border-amber-200/80 bg-amber-50/50 px-4 py-3">
          <div class="text-[11px] font-semibold text-amber-800">Total Tidak Hadir</div>
          <div class="mt-1 text-2xl font-bold text-slate-900 font-mono tabular-nums">
            <?= $totalTodayAbs ?>
            <span class="ml-1 text-xs font-normal text-slate-500">siswa</span>
          </div>
          <div class="mt-1 text-[11px] text-slate-600">
            S:<?= $sakitCount ?> · I:<?= $izinCount ?> · A:<?= $alphaCount ?>
          </div>
        </div>

        <div class="rounded-xl border border-rose-200/80 bg-rose-50/50 px-4 py-3">
          <div class="text-[11px] font-semibold text-rose-800">Kelas Ada Absen</div>
          <div class="mt-1 text-2xl font-bold text-slate-900 font-mono tabular-nums">
            <?= count($classesWithAbsences) ?>
            <span class="ml-1 text-xs font-normal text-slate-500">/ <?= $totalClassesCount ?> kelas</span>
          </div>
          <div class="mt-1 text-[11px] text-slate-600">
            <?= $totalClassesCount > 0 ? round((count($classesWithAbsences) / $totalClassesCount) * 100) . '% dari rombel' : 'Belum ada rombel' ?>
          </div>
        </div>

        <div class="rounded-xl border border-emerald-200/80 bg-emerald-50/50 px-4 py-3">
          <div class="text-[11px] font-semibold text-emerald-800">Masuk Semua (100%)</div>
          <div class="mt-1 text-2xl font-bold text-slate-900 font-mono tabular-nums">
            <?= count($todayFull) ?>
            <span class="ml-1 text-xs font-normal text-slate-500">kelas</span>
          </div>
          <div class="mt-1 text-[11px] text-slate-600">
            <?= $totalClassesCount > 0 ? round((count($todayFull) / $totalClassesCount) * 100) . '% hadir penuh' : 'Belum ada data' ?>
          </div>
        </div>

        <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3">
          <div class="text-[11px] font-semibold text-slate-700">Belum Dicatat</div>
          <div class="mt-1 text-2xl font-bold text-slate-900 font-mono tabular-nums">
            <?= $unrecordedClassesCount ?>
            <span class="ml-1 text-xs font-normal text-slate-500">kelas</span>
          </div>
          <div class="mt-1 text-[11px] text-slate-500">Menunggu input hari ini</div>
        </div>
      </div>

      <!-- Grafik Batang Statistik 6 Besar -->
      <div class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-600">
            6 Besar Kelas Tidak Hadir Terbanyak
          </h4>
          <div class="flex items-center gap-4 text-[11px] font-medium text-slate-600">
            <span class="inline-flex items-center gap-1.5">
              <span class="w-2.5 h-2.5 rounded-xs bg-amber-400"></span>
              Sakit
            </span>
            <span class="inline-flex items-center gap-1.5">
              <span class="w-2.5 h-2.5 rounded-xs bg-sky-500"></span>
              Izin
            </span>
            <span class="inline-flex items-center gap-1.5">
              <span class="w-2.5 h-2.5 rounded-xs bg-rose-500"></span>
              Alpha
            </span>
          </div>
        </div>

        <?php if (count($top6AbsenceClasses) > 0): ?>
          <div class="space-y-3">
            <?php foreach ($top6AbsenceClasses as $idx => $item):
                $cls = $item['cls'];
                $totalBarPct = max(4, round(($item['absTodayCount'] / $maxTopAbsence) * 100, 1));
                $sBar = ($item['sCount'] / $item['absTodayCount']) * $totalBarPct;
                $iBar = ($item['iCount'] / $item['absTodayCount']) * $totalBarPct;
                $aBar = ($item['aCount'] / $item['absTodayCount']) * $totalBarPct;
                $rankStyle = $idx === 0
                    ? 'bg-rose-100 text-rose-800 border border-rose-200'
                    : ($idx === 1
                        ? 'bg-amber-100 text-amber-800 border border-amber-200'
                        : ($idx === 2
                            ? 'bg-orange-100 text-orange-800 border border-orange-200'
                            : 'bg-indigo-50 text-indigo-700 border border-indigo-200'));
            ?>
              <div class="rounded-xl border border-slate-200/80 bg-slate-50/40 px-4 py-3 hover:border-indigo-200 transition-colors">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                  <div class="flex items-center gap-2.5 min-w-0">
                    <span class="w-6 h-6 rounded-lg text-xs font-bold font-mono tabular-nums inline-flex items-center justify-center shrink-0 <?= $rankStyle ?>">
                      <?= $idx + 1 ?>
                    </span>
                    <div class="min-w-0">
                      <div class="text-sm font-semibold text-slate-900 truncate">
                        <?= e($cls['name']) ?>
                        <span class="ml-2 text-xs font-medium text-slate-500"><?= e($cls['gradeLevel'] ?? '') ?></span>
                      </div>
                      <div class="text-[11px] text-slate-500 truncate">
                        Wali: <?= e($item['waliName']) ?> · <?= (int)$item['studentCount'] ?> siswa aktif
                      </div>
                    </div>
                  </div>

                  <div class="text-right shrink-0">
                    <div class="text-sm font-bold text-slate-900 font-mono tabular-nums">
                      <?= (int)$item['absTodayCount'] ?> tidak hadir
                      <span class="ml-1.5 text-xs font-medium text-amber-700">(<?= $item['absentPct'] ?>%)</span>
                    </div>
                    <div class="text-[11px] font-mono tabular-nums text-slate-600">
                      S:<?= (int)$item['sCount'] ?> · I:<?= (int)$item['iCount'] ?> · A:<?= (int)$item['aCount'] ?>
                    </div>
                  </div>
                </div>

                <div
                  class="w-full h-3 bg-slate-200/75 rounded-full overflow-hidden flex"
                  title="<?= e($cls['name']) ?>: Sakit <?= (int)$item['sCount'] ?>, Izin <?= (int)$item['iCount'] ?>, Alpha <?= (int)$item['aCount'] ?>"
                >
                  <?php if ($sBar > 0): ?>
                    <div class="h-full bg-amber-400 transition-all duration-300" style="width: <?= round($sBar, 2) ?>%"></div>
                  <?php endif; ?>
                  <?php if ($iBar > 0): ?>
                    <div class="h-full bg-sky-500 transition-all duration-300" style="width: <?= round($iBar, 2) ?>%"></div>
                  <?php endif; ?>
                  <?php if ($aBar > 0): ?>
                    <div class="h-full bg-rose-500 transition-all duration-300" style="width: <?= round($aBar, 2) ?>%"></div>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="rounded-xl border border-emerald-200/80 bg-emerald-50/40 py-8 px-4 text-center">
            <i data-lucide="check-circle-2" class="w-8 h-8 text-emerald-600 mx-auto mb-2"></i>
            <div class="text-sm font-semibold text-slate-900">
              Belum ada siswa tidak hadir yang tercatat hari ini
            </div>
            <p class="text-xs text-slate-500 mt-1">
              <?= $totalClassesCount > 0
                ? count($todayFull) . ' dari ' . $totalClassesCount . ' kelas telah ditandai masuk semua (100%).'
                : 'Belum ada data kelas terdaftar.' ?>
            </p>
          </div>
        <?php endif; ?>
      </div>

      <!-- Proporsi Komposisi Ketidakhadiran Hari Ini -->
      <?php if ($totalTodayAbs > 0): ?>
        <div class="pt-3 border-t border-slate-100 space-y-2">
          <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
            <span class="font-semibold text-slate-700">Proporsi Ketidakhadiran Sekolah Hari Ini</span>
            <span class="font-mono tabular-nums">
              Sakit <?= round(($sakitCount / $totalTodayAbs) * 100) ?>% · Izin <?= round(($izinCount / $totalTodayAbs) * 100) ?>% · Alpha <?= round(($alphaCount / $totalTodayAbs) * 100) ?>%
            </span>
          </div>
          <div class="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden flex">
            <?php if ($sakitCount > 0): ?>
              <div class="h-full bg-amber-400" style="width: <?= round(($sakitCount / $totalTodayAbs) * 100, 2) ?>%"></div>
            <?php endif; ?>
            <?php if ($izinCount > 0): ?>
              <div class="h-full bg-sky-500" style="width: <?= round(($izinCount / $totalTodayAbs) * 100, 2) ?>%"></div>
            <?php endif; ?>
            <?php if ($alphaCount > 0): ?>
              <div class="h-full bg-rose-500" style="width: <?= round(($alphaCount / $totalTodayAbs) * 100, 2) ?>%"></div>
            <?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <!-- 2. Statistik Peringkat 1-5 Setiap Semester per Jenjang Tingkat Kelas -->
  <section class="bg-white border border-amber-200/80 rounded-2xl overflow-hidden shadow-xs">
    <div class="px-5 py-3.5 bg-gradient-to-r from-amber-50/80 via-yellow-50/40 to-white border-b border-amber-200/80 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-start gap-2.5">
        <span class="p-1.5 rounded-lg bg-amber-100 text-amber-800 shrink-0 mt-0.5">
          <i data-lucide="award" class="w-4 h-4"></i>
        </span>
        <div>
          <h3 class="text-sm font-bold text-slate-900">
            Statistik Peringkat 1–5 Setiap Semester (Per Jenjang Tingkat Kelas)
          </h3>
          <p class="text-xs text-slate-500 mt-0.5">
            Daftar 5 besar peringkat siswa berdasarkan rerata nilai raport semester tiap jenjang tingkat kelas.
          </p>
        </div>
      </div>
      <div>
        <a href="index.php?menu=raport-semester-peringkat" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-amber-900 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg transition-colors whitespace-nowrap">
          Lihat Data Peringkat →
        </a>
      </div>
    </div>

    <div class="p-3 space-y-3">
      <?php if (count($gradeLevelRankingsPHP) > 0): ?>
        <?php foreach ($gradeLevelRankingsPHP as $group): ?>
          <div class="space-y-1.5">
            <div class="flex items-center justify-between pb-1 border-b border-slate-100">
              <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 text-[11px] font-bold text-indigo-900 bg-indigo-50 border border-indigo-200 rounded-md">
                  Jenjang <?= e($group['level']) ?>
                </span>
                <span class="text-[11px] text-slate-500">· Top 5 Peringkat Semester</span>
              </div>
            </div>
            <div class="grid grid-cols-5 gap-2 overflow-x-auto pb-0.5">
              <?php foreach ($group['topStudents'] as $idx => $item): ?>
                <div class="rounded-xl border border-slate-200/80 bg-gradient-to-br from-slate-50/60 to-white p-2 flex flex-col justify-between gap-1 shadow-2xs min-w-0">
                  <div class="flex items-start justify-between gap-1">
                    <span class="inline-flex items-center justify-center w-5 h-5 rounded-md bg-amber-100 text-amber-900 font-bold font-mono text-[11px] border border-amber-200 shrink-0">
                      #<?= $idx + 1 ?>
                    </span>
                    <span class="text-[9px] font-medium text-slate-500 bg-slate-100 px-1 py-0.2 rounded truncate max-w-[60px]" title="<?= e($item['clsName']) ?>">
                      <?= e($item['clsName']) ?>
                    </span>
                  </div>
                  <div class="min-w-0">
                    <div class="text-[11px] font-bold text-slate-900 truncate" title="<?= e($item['stu']['name']) ?>">
                      <?= e($item['stu']['name']) ?>
                    </div>
                    <div class="text-[9px] font-mono text-slate-500 truncate">
                      NIS: <?= e($item['stu']['nis']) ?>
                    </div>
                  </div>
                  <div class="pt-1 border-t border-slate-100 flex items-center justify-between text-[10px] font-mono font-bold text-amber-900">
                    <span>Rerata:</span>
                    <span><?= number_format((float)$item['avg'], 1) ?></span>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="p-6 text-center text-xs text-slate-500">
          Belum ada data nilai raport semester atau peringkat yang tercatat.
        </div>
      <?php endif; ?>
    </div>
  </section>

  <!-- 3. Statistik Poin Pelanggaran Terbanyak (Top 1-5) per Tingkat Kelas -->
  <section class="bg-white border border-rose-200/80 rounded-2xl overflow-hidden shadow-xs">
    <div class="px-4 py-3 bg-gradient-to-r from-rose-50/80 via-orange-50/40 to-white border-b border-rose-200/80 flex flex-wrap items-center justify-between gap-2">
      <div class="flex items-center gap-2.5">
        <span class="p-1.5 rounded-lg bg-rose-100 text-rose-800 shrink-0">
          <i data-lucide="shield-alert" class="w-4 h-4"></i>
        </span>
        <div>
          <h3 class="text-sm font-semibold text-slate-900">
            Statistik Poin Pelanggaran Terbanyak (Top 1–5) · Per Tingkat Kelas
          </h3>
          <p class="text-[11px] text-slate-500">
            Daftar 5 besar akumulasi poin pelanggaran tertinggi di tiap tingkat kelas.
          </p>
        </div>
      </div>
      <div>
        <a href="index.php?menu=kedisiplinan-point" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-rose-900 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg transition-colors whitespace-nowrap">
          Lihat Rekap Poin →
        </a>
      </div>
    </div>

    <div class="p-3.5 sm:p-4">
      <?php if (count($topViolationByGradeLevel) > 0 && $hasAnyViolations):
        $vioGridCols = count($topViolationByGradeLevel) === 2
            ? 'md:grid-cols-2'
            : (count($topViolationByGradeLevel) >= 3 ? 'md:grid-cols-2 xl:grid-cols-3' : '');
      ?>
        <div class="grid grid-cols-1 gap-2.5 <?= $vioGridCols ?>">
          <?php foreach ($topViolationByGradeLevel as $group): ?>
            <div class="rounded-xl border border-rose-200/80 bg-white overflow-hidden flex flex-col">
              <div class="px-3 py-2 bg-rose-50/70 border-b border-rose-200/60 flex items-center justify-between gap-2">
                <span class="px-2 py-0.5 text-[11px] font-bold text-rose-900 bg-white border border-rose-200 rounded-md">
                  <?= e($group['level']) ?>
                </span>
                <span class="text-[11px] font-medium text-slate-600 font-mono tabular-nums">
                  <?php if (count($group['topStudents']) > 0): ?>
                    <?= (int)$group['violatorCount'] ?> siswa · <?= (int)$group['totalPoints'] ?> pt
                  <?php else: ?>
                    0 pelanggaran
                  <?php endif; ?>
                </span>
              </div>

              <?php if (count($group['topStudents']) > 0): ?>
                <div class="divide-y divide-rose-100/70">
                  <?php foreach ($group['topStudents'] as $item):
                    $rank = (int)$item['rank'];
                    $rankCls = $rank === 1
                        ? 'bg-rose-600 text-white'
                        : ($rank === 2
                            ? 'bg-rose-100 text-rose-900 border border-rose-200'
                            : ($rank === 3
                                ? 'bg-amber-100 text-amber-900 border border-amber-200'
                                : 'bg-slate-100 text-slate-700 border border-slate-200'));
                  ?>
                    <div class="px-3 py-1.5 flex items-center justify-between gap-2 hover:bg-rose-50/40 transition-colors">
                      <div class="flex items-center gap-2 min-w-0">
                        <span class="w-5 h-5 rounded-md text-[10px] font-bold font-mono tabular-nums inline-flex items-center justify-center shrink-0 <?= $rankCls ?>">
                          <?= $rank ?>
                        </span>
                        <div class="min-w-0 leading-tight">
                          <div class="text-xs font-semibold text-slate-900 truncate">
                            <?= e($item['stu']['name']) ?>
                          </div>
                          <div class="text-[10px] font-mono text-slate-500 truncate">
                            <?= e($item['clsName']) ?> · NIS <?= e($item['stu']['nis']) ?>
                          </div>
                        </div>
                      </div>
                      <span class="shrink-0 px-1.5 py-0.5 bg-rose-100 text-rose-800 rounded text-[11px] font-bold font-mono tabular-nums">
                        +<?= (int)$item['points'] ?> pt
                      </span>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php else: ?>
                <div class="px-3 py-4 text-center text-[11px] text-emerald-700 bg-emerald-50/30 flex-1 flex items-center justify-center">
                  Bersih · Belum ada poin pelanggaran pada <?= e($group['level']) ?>.
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="p-4 text-center text-xs text-emerald-700 bg-emerald-50/40 rounded-xl border border-emerald-200">
          Bersih! Belum ada siswa yang tercatat memiliki poin pelanggaran tata tertib.
        </div>
      <?php endif; ?>
    </div>
  </section>
</div>

<script>
(function () {
  var todayIsoDash = <?= json_encode($today) ?>;
  function syncDashStats() {
    if (!window.SKSD || typeof window.SKSD.get !== 'function') return;
    window.SKSD.get('state', {
      sections: 'classes,students,absences,fullAttendance,curhat',
      _t: String(Date.now())
    }).then(function (st) {
      if (!st || typeof st !== 'object') return;
      var classes = Array.isArray(st.classes) ? st.classes : [];
      var students = Array.isArray(st.students) ? st.students : [];
      var activeStudents = students.filter(function (s) {
        return String((s && s.status) || '').trim().toLowerCase() === 'aktif';
      });
      var absences = Array.isArray(st.absences) ? st.absences : [];
      var todayAbs = absences.filter(function (a) { return a && a.date === todayIsoDash; });
      var sakit = todayAbs.filter(function (a) { return a.status === 'Sakit'; }).length;
      var izin = todayAbs.filter(function (a) { return a.status === 'Izin'; }).length;
      var alpha = todayAbs.filter(function (a) { return a.status === 'Alpha'; }).length;
      var fullAtt = Array.isArray(st.fullAttendance) ? st.fullAttendance : [];
      var todayFull = fullAtt.filter(function (f) { return f && f.date === todayIsoDash; });
      var curhat = Array.isArray(st.curhat) ? st.curhat : [];
      var pendingCurhat = curhat.filter(function (c) { return c && c.status === 'Menunggu'; });

      var setTxt = function (id, txt) {
        var el = document.getElementById(id);
        if (el && el.textContent !== txt) el.textContent = txt;
      };
      setTxt('dash-kpi-classes-val', String(classes.length));
      setTxt('dash-kpi-classes-sub', activeStudents.length + ' siswa aktif terdaftar');
      setTxt('dash-kpi-abs-val', String(todayAbs.length));
      setTxt('dash-kpi-abs-sub', 'Sakit ' + sakit + ' · Izin ' + izin + ' · Alpha ' + alpha);
      setTxt('dash-kpi-full-val', String(fullAtt.length));
      setTxt('dash-kpi-full-sub', todayFull.length + ' kelas hadir 100% hari ini');
      setTxt('dash-kpi-curhat-val', String(pendingCurhat.length));
      setTxt('dash-kpi-curhat-sub', 'Menunggu balasan · ' + curhat.length + ' total pesan');
    }).catch(function () {});
  }

  if (window.__SKSD_DASH_STATS_TIMER) {
    window.clearInterval(window.__SKSD_DASH_STATS_TIMER);
  }
  window.__SKSD_DASH_STATS_TIMER = window.setInterval(syncDashStats, 15000);
  if (!window.__SKSD_DASH_STATS_VIS_BOUND) {
    window.__SKSD_DASH_STATS_VIS_BOUND = true;
    document.addEventListener('visibilitychange', function () {
      if (document.visibilityState === 'visible') syncDashStats();
    });
    window.addEventListener('focus', syncDashStats);
  }
})();
</script>
