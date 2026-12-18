<?php
declare(strict_types=1);

$academicYearsRaw = is_array($state['academicYears'] ?? null) ? $state['academicYears'] : [];
$activeId = (string)($state['activeAcademicYearId'] ?? '');
$activeYear = (string)($state['activeAcademicYear'] ?? '2026/2027');
$activeSemester = (($state['activeSemester'] ?? '') === 'Genap') ? 'Genap' : 'Ganjil';

$periods = array_values($academicYearsRaw);
usort($periods, static function (array $a, array $b): int {
    $actA = !empty($a['isActive']) ? 1 : 0;
    $actB = !empty($b['isActive']) ? 1 : 0;
    if ($actA !== $actB) {
        return $actB - $actA;
    }
    $yCmp = strnatcasecmp((string)($b['year'] ?? ''), (string)($a['year'] ?? ''));
    if ($yCmp !== 0) {
        return $yCmp;
    }
    if (($a['semester'] ?? 'Ganjil') === ($b['semester'] ?? 'Ganjil')) {
        return 0;
    }
    return (($a['semester'] ?? 'Ganjil') === 'Ganjil') ? -1 : 1;
});

$activePeriod = null;
foreach ($periods as $p) {
    if (($p['id'] ?? '') === $activeId || !empty($p['isActive'])) {
        $activePeriod = $p;
        break;
    }
}
if ($activePeriod === null && count($periods) > 0) {
    $activePeriod = $periods[0];
}
if ($activePeriod !== null) {
    $activeYear = (string)($activePeriod['year'] ?? $activeYear);
    $activeSemester = (($activePeriod['semester'] ?? $activeSemester) === 'Genap') ? 'Genap' : 'Ganjil';
}

$activeLiveStats = SchoolRepository::computeAcademicYearStats($state);
$activeStudentCount = count(array_filter(
    is_array($state['students'] ?? null) ? $state['students'] : [],
    static fn (array $s): bool => ($s['status'] ?? 'Aktif') === 'Aktif'
));
$suggestedYears = ['2024/2025', '2025/2026', '2026/2027', '2027/2028', '2028/2029'];

$statCards = [
    ['label' => 'Kelas', 'val' => (int)($activeLiveStats['classes'] ?? 0), 'icon' => 'graduation-cap', 'color' => 'text-indigo-600 bg-indigo-50 border-indigo-100'],
    ['label' => 'Siswa Aktif', 'val' => $activeStudentCount, 'icon' => 'users', 'color' => 'text-teal-600 bg-teal-50 border-teal-100'],
    ['label' => 'Wali Kelas', 'val' => (int)($activeLiveStats['homeroomTeachers'] ?? 0), 'icon' => 'user-check', 'color' => 'text-cyan-600 bg-cyan-50 border-cyan-100'],
    ['label' => 'Absensi', 'val' => (int)($activeLiveStats['absences'] ?? 0), 'icon' => 'clipboard-check', 'color' => 'text-amber-600 bg-amber-50 border-amber-100'],
    ['label' => 'Data Nilai', 'val' => (int)($activeLiveStats['grades'] ?? 0), 'icon' => 'file-spreadsheet', 'color' => 'text-emerald-600 bg-emerald-50 border-emerald-100'],
    ['label' => 'Kedisiplinan', 'val' => (int)($activeLiveStats['disciplineRecords'] ?? 0), 'icon' => 'shield-alert', 'color' => 'text-rose-600 bg-rose-50 border-rose-100'],
    ['label' => 'Jurnal', 'val' => (int)($activeLiveStats['journals'] ?? 0), 'icon' => 'calendar-check-2', 'color' => 'text-orange-600 bg-orange-50 border-orange-100'],
    ['label' => 'Materi', 'val' => (int)($activeLiveStats['materials'] ?? 0), 'icon' => 'book-open', 'color' => 'text-violet-600 bg-violet-50 border-violet-100'],
];
?>
<div class="space-y-6">
  <!-- Hero Banner: Status Tahun Pelajaran Aktif & Pilihan Semester Ganjil / Genap -->
  <section class="relative overflow-hidden bg-gradient-to-r from-indigo-700 via-blue-700 to-teal-600 text-white rounded-2xl p-6 lg:px-8 lg:py-7 shadow-sm">
    <div aria-hidden="true" class="pointer-events-none absolute -right-16 -top-16 w-64 h-64 rounded-full bg-white/10 blur-2xl"></div>
    <div aria-hidden="true" class="pointer-events-none absolute right-36 -bottom-20 w-56 h-56 rounded-full bg-emerald-400/20 blur-2xl"></div>

    <div class="relative z-10 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
      <div class="space-y-2.5 max-w-2xl">
        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 border border-white/25 text-xs font-semibold backdrop-blur-xs">
          <i data-lucide="check-circle-2" class="w-3.5 h-3.5 text-emerald-300"></i>
          <span>Status Periode: AKTIF</span>
        </div>
        <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight">
          Tahun Pelajaran <?= e($activeYear) ?> · Semester <?= e($activeSemester) ?>
        </h2>
        <p class="text-sm text-indigo-100 leading-relaxed">
          Menu Tahun Pelajaran mengendalikan dan membawa seluruh data aplikasi (Wali Kelas,
          Data Kelas, Data Siswa, Absensi, Nilai Guru, Materi, Kedisiplinan, Jadwal, Jurnal,
          Rapor STS, Rapor Semester, hingga Analisis TKA) sesuai periode aktif.
        </p>
      </div>

      <!-- Kontrol Cepat Semester Ganjil / Genap + Tombol Tambah -->
      <div class="flex flex-col sm:flex-row lg:flex-col items-stretch sm:items-center lg:items-end gap-3 shrink-0">
        <div class="bg-white/15 backdrop-blur-md border border-white/25 rounded-2xl p-2 space-y-1.5">
          <div class="px-2 text-[11px] font-semibold uppercase tracking-wider text-indigo-100">
            Pilihan Semester (<?= e($activeYear) ?>)
          </div>
          <div class="grid grid-cols-2 gap-1.5">
            <?php foreach (['Ganjil', 'Genap'] as $sem):
              $selected = ($activeSemester === $sem);
              $existsForSem = false;
              foreach ($periods as $pp) {
                  if (mb_strtolower(trim((string)($pp['year'] ?? ''))) === mb_strtolower(trim($activeYear))
                      && (($pp['semester'] ?? '') === $sem)) {
                      $existsForSem = true;
                      break;
                  }
              }
              $btnTitle = !$isAdmin
                  ? 'Hanya Admin yang dapat mengganti semester aktif'
                  : ($selected
                      ? "Semester {$sem} sedang aktif"
                      : ($existsForSem
                          ? "Aktifkan Semester {$sem} untuk {$activeYear}"
                          : "Buat & aktifkan Semester {$sem} untuk {$activeYear}"));
            ?>
              <button
                type="button"
                <?= !$isAdmin ? 'disabled' : '' ?>
                onclick="ayQuickSwitchSemester('<?= e($sem) ?>')"
                title="<?= e($btnTitle) ?>"
                class="px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center justify-center gap-1.5 <?= $isAdmin ? 'cursor-pointer' : 'cursor-default' ?> <?= $selected ? 'bg-white text-indigo-800 shadow-sm' : 'bg-white/10 text-white hover:bg-white/20 border border-white/15' ?>"
              >
                <span>Semester <?= e($sem) ?></span>
                <?php if ($selected): ?>
                  <i data-lucide="check-circle-2" class="w-3.5 h-3.5 text-emerald-600"></i>
                <?php endif; ?>
              </button>
            <?php endforeach; ?>
          </div>
        </div>

        <?php if ($isAdmin): ?>
          <button
            type="button"
            onclick="ayOpenCreateModal()"
            class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-white text-indigo-800 hover:bg-indigo-50 text-xs font-bold shadow-sm transition-colors cursor-pointer"
          >
            <i data-lucide="plus" class="w-4 h-4"></i>
            <span>Tambah Tahun Pelajaran</span>
          </button>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <!-- Inline Alerts -->
  <div id="ay-notice-box" class="hidden flex items-center justify-between gap-3 px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">
    <span class="flex items-center gap-2">
      <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600 shrink-0"></i>
      <span id="ay-notice-text"></span>
    </span>
    <button type="button" onclick="document.getElementById('ay-notice-box').classList.add('hidden')" class="p-1 text-emerald-600 hover:text-emerald-900 cursor-pointer">
      <i data-lucide="x" class="w-4 h-4"></i>
    </button>
  </div>

  <div id="ay-error-box" class="hidden flex items-center justify-between gap-3 px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm font-medium">
    <span id="ay-error-text"></span>
    <button type="button" onclick="document.getElementById('ay-error-box').classList.add('hidden')" class="p-1 text-rose-600 hover:text-rose-900 cursor-pointer">
      <i data-lucide="x" class="w-4 h-4"></i>
    </button>
  </div>

  <!-- Ringkasan Cakupan Data Periode Aktif -->
  <section class="bg-white/90 backdrop-blur-sm border border-indigo-100 rounded-2xl p-5 shadow-xs space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
      <div>
        <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
          <i data-lucide="database" class="w-4 h-4 text-indigo-600"></i>
          <span>Data Terbawa pada Periode Aktif (<?= e($activeYear) ?> · Semester <?= e($activeSemester) ?>)</span>
        </h3>
        <p class="text-xs text-slate-500 mt-0.5">
          Seluruh modul aplikasi di bawah ini otomatis menyimpan dan memuat data milik periode aktif saat ini.
        </p>
      </div>
      <?php if (!empty($activePeriod['description'])): ?>
        <span class="text-xs font-medium text-indigo-700 bg-indigo-50 border border-indigo-100 px-3 py-1 rounded-lg">
          <?= e((string)$activePeriod['description']) ?>
        </span>
      <?php endif; ?>
    </div>

    <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-3">
      <?php foreach ($statCards as $st): ?>
        <div class="rounded-xl border border-slate-200/80 bg-slate-50/60 p-3 flex flex-col gap-1.5">
          <div class="w-7 h-7 rounded-lg border flex items-center justify-center <?= e($st['color']) ?>">
            <i data-lucide="<?= e($st['icon']) ?>" class="w-3.5 h-3.5"></i>
          </div>
          <div class="text-lg font-extrabold text-slate-900 leading-none"><?= (int)$st['val'] ?></div>
          <div class="text-[11px] font-medium text-slate-500"><?= e($st['label']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Daftar Semua Periode Tahun Pelajaran & Semester -->
  <section class="bg-white/90 backdrop-blur-sm border border-indigo-100 rounded-2xl p-4 sm:p-5 shadow-xs space-y-3">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
      <div>
        <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
          <i data-lucide="calendar-range" class="w-4 h-4 text-indigo-600"></i>
          <span>Daftar Tahun Pelajaran &amp; Semester</span>
        </h3>
        <p class="text-[11px] text-slate-500 mt-0.5">
          Klik <strong>Aktifkan</strong> untuk mengalihkan seluruh data aplikasi ke periode tersebut.
        </p>
      </div>
      <?php if (!$isAdmin): ?>
        <span class="text-[11px] font-medium text-amber-800 bg-amber-50 border border-amber-200 px-2.5 py-1 rounded-lg">
          Mode Lihat · Khusus Administrator
        </span>
      <?php endif; ?>
    </div>

    <div class="overflow-x-auto border border-slate-200/80 rounded-xl bg-white">
      <table class="w-full text-left border-collapse">
        <thead>
          <tr class="bg-slate-50/90 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
            <th class="py-2.5 px-3.5">Tahun Pelajaran</th>
            <th class="py-2.5 px-3">Semester</th>
            <th class="py-2.5 px-3">Status</th>
            <th class="py-2.5 px-3">Ringkasan Data</th>
            <th class="py-2.5 px-3 hidden md:table-cell">Diperbarui</th>
            <?php if ($isAdmin): ?>
              <th class="py-2.5 px-3.5 text-right">Aksi</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 text-xs">
          <?php foreach ($periods as $period):
            $pid = (string)($period['id'] ?? '');
            $isAct = !empty($period['isActive']) || ($pid === $activeId);
            $pStats = $isAct ? $activeLiveStats : (is_array($period['stats'] ?? null) ? $period['stats'] : null);
            $pSem = (($period['semester'] ?? 'Ganjil') === 'Genap') ? 'Genap' : 'Ganjil';
            $updDate = !empty($period['updatedAt']) ? formatIndoDate(substr((string)$period['updatedAt'], 0, 10)) : '—';
          ?>
            <tr class="<?= $isAct ? 'bg-indigo-50/45 hover:bg-indigo-50/70 transition-colors' : 'hover:bg-slate-50/80 transition-colors' ?>">
              <td class="py-2.5 px-3.5 align-middle">
                <div class="font-bold text-slate-900 font-mono"><?= e((string)($period['year'] ?? '')) ?></div>
                <?php if (!empty($period['description'])): ?>
                  <div class="text-[11px] text-slate-500 truncate max-w-[220px]"><?= e((string)$period['description']) ?></div>
                <?php endif; ?>
              </td>
              <td class="py-2.5 px-3 align-middle whitespace-nowrap">
                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border <?= $pSem === 'Ganjil' ? 'bg-sky-50 text-sky-800 border-sky-200' : 'bg-violet-50 text-violet-800 border-violet-200' ?>">
                  <?= e($pSem) ?>
                </span>
              </td>
              <td class="py-2.5 px-3 align-middle whitespace-nowrap">
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-bold border <?= $isAct ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200' ?>">
                  <?php if ($isAct): ?>
                    <i data-lucide="check-circle-2" class="w-3 h-3 text-emerald-600"></i>
                  <?php endif; ?>
                  <?= $isAct ? 'Aktif' : 'Nonaktif' ?>
                </span>
              </td>
              <td class="py-2.5 px-3 align-middle whitespace-nowrap">
                <?php if ($pStats !== null): ?>
                  <span class="text-[11px] text-slate-600 font-mono tabular-nums">
                    <?= (int)($pStats['classes'] ?? 0) ?> Kls · <?= (int)($pStats['students'] ?? 0) ?> Sis · <?= (int)($pStats['grades'] ?? 0) ?> Nil
                  </span>
                <?php else: ?>
                  <span class="text-[11px] text-slate-400">—</span>
                <?php endif; ?>
              </td>
              <td class="py-2.5 px-3 align-middle whitespace-nowrap text-[11px] text-slate-500 hidden md:table-cell">
                <?= e($updDate) ?>
              </td>
              <?php if ($isAdmin): ?>
                <td class="py-2.5 px-3.5 align-middle whitespace-nowrap">
                  <div class="flex items-center justify-end gap-1">
                    <?php if (!$isAct): ?>
                      <button
                        type="button"
                        onclick="ayActivatePeriod('<?= e($pid) ?>', '<?= e((string)($period['year'] ?? '')) ?>', '<?= e($pSem) ?>')"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-indigo-600 hover:bg-indigo-700 text-white transition-colors cursor-pointer mr-1"
                      >
                        Aktifkan
                      </button>
                    <?php endif; ?>
                    <button
                      type="button"
                      onclick='ayOpenDuplicateModal(<?= json_encode($period, JSON_UNESCAPED_UNICODE) ?>)'
                      title="Duplikat periode ini ke periode baru"
                      class="p-1.5 rounded-lg text-slate-500 hover:text-indigo-700 hover:bg-indigo-50 transition-colors cursor-pointer"
                    >
                      <i data-lucide="copy" class="w-3.5 h-3.5"></i>
                    </button>
                    <button
                      type="button"
                      onclick='ayOpenEditModal(<?= json_encode($period, JSON_UNESCAPED_UNICODE) ?>)'
                      title="Edit tahun pelajaran / semester / status"
                      class="p-1.5 rounded-lg text-slate-500 hover:text-blue-700 hover:bg-blue-50 transition-colors cursor-pointer"
                    >
                      <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                    </button>
                    <?php if (!$isAct && count($periods) > 1): ?>
                      <span id="ay-del-confirm-<?= e($pid) ?>" class="hidden inline-flex items-center gap-1 ml-1">
                        <button
                          type="button"
                          onclick="ayDeletePeriod('<?= e($pid) ?>', '<?= e((string)($period['year'] ?? '')) ?>', '<?= e($pSem) ?>')"
                          class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-600 text-white hover:bg-rose-700 cursor-pointer"
                        >
                          Hapus
                        </button>
                        <button
                          type="button"
                          onclick="ayToggleDeleteConfirm('<?= e($pid) ?>', false)"
                          class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 cursor-pointer"
                        >
                          Batal
                        </button>
                      </span>
                      <button
                        type="button"
                        id="ay-del-btn-<?= e($pid) ?>"
                        onclick="ayToggleDeleteConfirm('<?= e($pid) ?>', true)"
                        title="Hapus periode"
                        class="p-1.5 rounded-lg text-slate-400 hover:text-rose-700 hover:bg-rose-50 transition-colors cursor-pointer"
                      >
                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                      </button>
                    <?php endif; ?>
                  </div>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- Modal Tambah / Edit Tahun Pelajaran -->
  <div id="ay-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/45 backdrop-blur-xs">
    <div class="w-full max-w-xl bg-white rounded-2xl border border-indigo-100 shadow-xl overflow-hidden max-h-[90vh] flex flex-col">
      <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-indigo-50/80 to-blue-50/70">
        <div class="flex items-center gap-2.5">
          <div class="w-9 h-9 rounded-xl bg-indigo-600 text-white flex items-center justify-center">
            <i data-lucide="calendar-range" class="w-4 h-4"></i>
          </div>
          <div>
            <h3 id="ay-modal-title" class="text-base font-bold text-slate-900">Tambah Tahun Pelajaran &amp; Semester</h3>
            <p class="text-xs text-slate-500">Atur tahun pelajaran, pilihan semester Ganjil/Genap, dan status aktif aplikasi.</p>
          </div>
        </div>
        <button type="button" onclick="ayCloseModal()" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-white cursor-pointer">
          <i data-lucide="x" class="w-5 h-5"></i>
        </button>
      </div>

      <form id="ay-modal-form" class="p-6 space-y-5 overflow-y-auto">
        <input type="hidden" id="ay-editing-id" value="">

        <!-- Tahun Pelajaran -->
        <div class="space-y-2">
          <label for="ay-form-year" class="block text-xs font-bold text-slate-700 uppercase tracking-wide">Tahun Pelajaran</label>
          <input
            id="ay-form-year"
            type="text"
            required
            placeholder="Contoh: 2026/2027"
            oninput="ayRefreshYearPills()"
            class="w-full px-3.5 py-2.5 text-sm font-semibold rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
          >
          <div class="flex flex-wrap gap-1.5">
            <?php foreach ($suggestedYears as $yr): ?>
              <button
                type="button"
                data-ay-year-pill="<?= e($yr) ?>"
                onclick="ayPickSuggestedYear('<?= e($yr) ?>')"
                class="px-2.5 py-1 rounded-lg text-xs font-semibold border transition-colors cursor-pointer bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100"
              >
                <?= e($yr) ?>
              </button>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Pilihan Semester -->
        <div class="space-y-2">
          <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide">Pilihan Semester</label>
          <div class="grid grid-cols-2 gap-3">
            <button type="button" id="ay-sem-card-Ganjil" onclick="aySelectSemester('Ganjil')" class="p-3.5 rounded-xl border text-left transition-all cursor-pointer">
              <div class="flex items-center justify-between">
                <span class="text-sm font-bold text-slate-900">Semester Ganjil</span>
                <span id="ay-sem-chk-Ganjil" class="hidden text-indigo-600"><i data-lucide="check-circle-2" class="w-4 h-4"></i></span>
              </div>
              <p class="text-[11px] text-slate-500 mt-0.5">Periode Juli – Desember (Sem. 1)</p>
            </button>
            <button type="button" id="ay-sem-card-Genap" onclick="aySelectSemester('Genap')" class="p-3.5 rounded-xl border text-left transition-all cursor-pointer">
              <div class="flex items-center justify-between">
                <span class="text-sm font-bold text-slate-900">Semester Genap</span>
                <span id="ay-sem-chk-Genap" class="hidden text-indigo-600"><i data-lucide="check-circle-2" class="w-4 h-4"></i></span>
              </div>
              <p class="text-[11px] text-slate-500 mt-0.5">Periode Januari – Juni (Sem. 2)</p>
            </button>
          </div>
        </div>

        <!-- Status Aktivasi Periode -->
        <div class="space-y-2">
          <label class="block text-xs font-bold text-slate-700 uppercase tracking-wide">Status Aktivasi Periode</label>
          <div class="grid grid-cols-2 gap-3">
            <button type="button" id="ay-active-card-yes" onclick="aySelectIsActive(true)" class="p-3.5 rounded-xl border text-left transition-all cursor-pointer">
              <div class="flex items-center justify-between">
                <span class="text-sm font-bold text-emerald-900">Aktif</span>
                <span id="ay-active-chk-yes" class="hidden text-emerald-600"><i data-lucide="check-circle-2" class="w-4 h-4"></i></span>
              </div>
              <p class="text-[11px] text-slate-600 mt-0.5">Langsung gunakan seluruh data periode ini sekarang</p>
            </button>
            <button type="button" id="ay-active-card-no" onclick="aySelectIsActive(false)" class="p-3.5 rounded-xl border text-left transition-all cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
              <div class="flex items-center justify-between">
                <span class="text-sm font-bold text-slate-900">Nonaktif</span>
                <span id="ay-active-chk-no" class="hidden text-slate-600"><i data-lucide="check-circle-2" class="w-4 h-4"></i></span>
              </div>
              <p id="ay-active-no-desc" class="text-[11px] text-slate-600 mt-0.5">Simpan sebagai arsip atau persiapan periode berikutnya</p>
            </button>
          </div>
        </div>

        <!-- Pengaturan Data yang Dibawa (Khusus Tambah Baru) -->
        <div id="ay-init-mode-box" class="space-y-3 p-4 rounded-xl bg-slate-50 border border-slate-200">
          <div class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
            <i data-lucide="layers" class="w-3.5 h-3.5 text-indigo-600"></i>
            <span>Pengaturan Data yang Dibawa</span>
          </div>
          <div class="space-y-2">
            <button type="button" data-ay-init="copy-master" onclick="aySelectInitMode('copy-master')" class="w-full p-3 rounded-xl border text-left transition-all flex items-start gap-3 cursor-pointer">
              <i data-lucide="sparkles" class="w-4 h-4 mt-0.5 shrink-0"></i>
              <div class="min-w-0 flex-1">
                <div class="text-xs font-bold text-slate-900">Salin Data Master (Rekomendasi)</div>
                <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Membawa Wali Kelas, Kelas, Siswa, Mata Pelajaran, Jadwal, Materi &amp; Aturan Kedisiplinan. Absensi, Nilai, Jurnal &amp; Rapor dimulai bersih.</div>
              </div>
            </button>
            <button type="button" data-ay-init="copy-all" onclick="aySelectInitMode('copy-all')" class="w-full p-3 rounded-xl border text-left transition-all flex items-start gap-3 cursor-pointer">
              <i data-lucide="copy" class="w-4 h-4 mt-0.5 shrink-0"></i>
              <div class="min-w-0 flex-1">
                <div class="text-xs font-bold text-slate-900">Salin Seluruh Data Aplikasi</div>
                <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Mendukung duplikasi penuh: seluruh data tanpa terkecuali disalin ke periode baru.</div>
              </div>
            </button>
            <button type="button" data-ay-init="empty" onclick="aySelectInitMode('empty')" class="w-full p-3 rounded-xl border text-left transition-all flex items-start gap-3 cursor-pointer">
              <i data-lucide="database" class="w-4 h-4 mt-0.5 shrink-0"></i>
              <div class="min-w-0 flex-1">
                <div class="text-xs font-bold text-slate-900">Mulai Kosong (Akun &amp; Pengaturan Tetap)</div>
                <div class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">Memulai data akademik dari kosong. Akun pengguna dan identitas sekolah tetap dipertahankan.</div>
              </div>
            </button>
          </div>
          <?php if (count($periods) > 0): ?>
            <div id="ay-source-period-wrap" class="pt-1">
              <label for="ay-source-period" class="block text-[11px] font-semibold text-slate-600 mb-1">Sumber Data Awal</label>
              <select id="ay-source-period" class="w-full px-3 py-2 text-xs font-medium rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                <?php foreach ($periods as $sp):
                  $spAct = !empty($sp['isActive']) || (($sp['id'] ?? '') === $activeId);
                ?>
                  <option value="<?= e((string)$sp['id']) ?>" <?= $spAct ? 'selected' : '' ?>>
                    <?= e((string)$sp['year']) ?> — Semester <?= e((string)$sp['semester']) ?><?= $spAct ? ' (Sedang Aktif)' : '' ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>
        </div>

        <!-- Keterangan -->
        <div class="space-y-1.5">
          <label for="ay-form-desc" class="block text-xs font-bold text-slate-700 uppercase tracking-wide">Keterangan (Opsional)</label>
          <input id="ay-form-desc" type="text" placeholder="Contoh: Semester Genap Kurikulum Merdeka" class="w-full px-3.5 py-2 text-sm rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500">
        </div>

        <div id="ay-modal-error" class="hidden p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700"></div>

        <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-slate-100">
          <button type="button" onclick="ayCloseModal()" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 cursor-pointer">Batal</button>
          <button type="submit" id="ay-modal-submit" class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-700 hover:to-blue-700 shadow-xs cursor-pointer disabled:opacity-60">
            Simpan &amp; Aktifkan
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
const AY_ACTIVE_ID = <?= json_encode($activeId, JSON_UNESCAPED_UNICODE) ?>;
const AY_ACTIVE_YEAR = <?= json_encode($activeYear, JSON_UNESCAPED_UNICODE) ?>;
const AY_ACTIVE_SEM = <?= json_encode($activeSemester, JSON_UNESCAPED_UNICODE) ?>;
const AY_IS_ADMIN = <?= $isAdmin ? 'true' : 'false' ?>;
const AY_PERIODS = <?= json_encode($periods, JSON_UNESCAPED_UNICODE) ?>;

let ayModalSem = 'Ganjil';
let ayModalIsActive = true;
let ayModalInitMode = 'copy-master';

function ayShowNotice(msg) {
  document.getElementById('ay-error-box').classList.add('hidden');
  document.getElementById('ay-notice-text').textContent = msg;
  document.getElementById('ay-notice-box').classList.remove('hidden');
}

function ayShowError(msg) {
  document.getElementById('ay-notice-box').classList.add('hidden');
  document.getElementById('ay-error-text').textContent = msg;
  document.getElementById('ay-error-box').classList.remove('hidden');
}

function aySuggestNextYear(baseYear) {
  const m = String(baseYear || '').match(/^(\d{4})\s*\/\s*(\d{4})$/);
  if (!m) return '2027/2028';
  return `${Number(m[1]) + 1}/${Number(m[2]) + 1}`;
}

function ayRefreshYearPills() {
  const val = (document.getElementById('ay-form-year').value || '').trim();
  document.querySelectorAll('[data-ay-year-pill]').forEach((btn) => {
    const active = btn.getAttribute('data-ay-year-pill') === val;
    btn.className = 'px-2.5 py-1 rounded-lg text-xs font-semibold border transition-colors cursor-pointer ' +
      (active ? 'bg-indigo-50 text-indigo-800 border-indigo-300' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100');
  });
}

function ayPickSuggestedYear(yr) {
  document.getElementById('ay-form-year').value = yr;
  ayRefreshYearPills();
}

function aySelectSemester(sem) {
  ayModalSem = sem === 'Genap' ? 'Genap' : 'Ganjil';
  ['Ganjil', 'Genap'].forEach((s) => {
    const card = document.getElementById('ay-sem-card-' + s);
    const chk = document.getElementById('ay-sem-chk-' + s);
    const sel = s === ayModalSem;
    card.className = 'p-3.5 rounded-xl border text-left transition-all cursor-pointer ' +
      (sel ? 'border-indigo-500 bg-indigo-50/70 ring-1 ring-indigo-300' : 'border-slate-200 bg-white hover:border-indigo-200');
    if (chk) chk.classList.toggle('hidden', !sel);
  });
}

function aySelectIsActive(flag) {
  ayModalIsActive = Boolean(flag);
  const yesCard = document.getElementById('ay-active-card-yes');
  const noCard = document.getElementById('ay-active-card-no');
  const yesChk = document.getElementById('ay-active-chk-yes');
  const noChk = document.getElementById('ay-active-chk-no');

  yesCard.className = 'p-3.5 rounded-xl border text-left transition-all cursor-pointer ' +
    (ayModalIsActive ? 'border-emerald-500 bg-emerald-50/70 ring-1 ring-emerald-300' : 'border-slate-200 bg-white hover:border-emerald-200');
  noCard.className = 'p-3.5 rounded-xl border text-left transition-all cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed ' +
    (!ayModalIsActive ? 'border-slate-500 bg-slate-100 ring-1 ring-slate-300' : 'border-slate-200 bg-white hover:border-slate-300');
  yesChk.classList.toggle('hidden', !ayModalIsActive);
  noChk.classList.toggle('hidden', ayModalIsActive);
  ayUpdateSubmitLabel();
}

function aySelectInitMode(mode) {
  ayModalInitMode = mode;
  document.querySelectorAll('[data-ay-init]').forEach((btn) => {
    const sel = btn.getAttribute('data-ay-init') === mode;
    btn.className = 'w-full p-3 rounded-xl border text-left transition-all flex items-start gap-3 cursor-pointer ' +
      (sel ? 'border-indigo-500 bg-white ring-1 ring-indigo-200' : 'border-slate-200 bg-white/70 hover:border-indigo-200');
    const ic = btn.querySelector('svg, i');
    if (ic) {
      ic.classList.toggle('text-indigo-600', sel);
      ic.classList.toggle('text-slate-400', !sel);
    }
  });
  const srcWrap = document.getElementById('ay-source-period-wrap');
  if (srcWrap) srcWrap.classList.toggle('hidden', mode === 'empty');
}

function ayUpdateSubmitLabel() {
  const editId = document.getElementById('ay-editing-id').value;
  const btn = document.getElementById('ay-modal-submit');
  if (editId) {
    btn.textContent = 'Simpan Perubahan';
  } else {
    btn.textContent = ayModalIsActive ? 'Simpan & Aktifkan' : 'Simpan Periode';
  }
}

function ayOpenCreateModal(preset = null) {
  if (!AY_IS_ADMIN) return;
  const defaultSem = AY_ACTIVE_SEM === 'Ganjil' ? 'Genap' : 'Ganjil';
  const defaultYear = AY_ACTIVE_SEM === 'Genap' ? aySuggestNextYear(AY_ACTIVE_YEAR) : AY_ACTIVE_YEAR;
  const targetYear = (preset && preset.year) ? preset.year : defaultYear;
  const targetSem = (preset && preset.semester) ? preset.semester : defaultSem;

  document.getElementById('ay-editing-id').value = '';
  document.getElementById('ay-modal-title').textContent = 'Tambah Tahun Pelajaran & Semester';
  document.getElementById('ay-form-year').value = targetYear;
  ayRefreshYearPills();
  aySelectSemester(targetSem);
  aySelectIsActive(preset && typeof preset.isActive === 'boolean' ? preset.isActive : true);

  document.getElementById('ay-active-card-no').disabled = false;
  document.getElementById('ay-active-no-desc').textContent = 'Simpan sebagai arsip atau persiapan periode berikutnya';
  document.getElementById('ay-init-mode-box').classList.remove('hidden');

  aySelectInitMode((preset && preset.initMode) ? preset.initMode : 'copy-master');
  const srcSel = document.getElementById('ay-source-period');
  if (srcSel) {
    srcSel.value = (preset && preset.sourcePeriodId) ? preset.sourcePeriodId : (AY_ACTIVE_ID || (AY_PERIODS[0]?.id || ''));
  }
  document.getElementById('ay-form-desc').value = (preset && typeof preset.description === 'string')
    ? preset.description
    : `Semester ${targetSem} Tahun Pelajaran ${targetYear}`;
  document.getElementById('ay-modal-error').classList.add('hidden');
  ayUpdateSubmitLabel();
  document.getElementById('ay-modal').classList.remove('hidden');
  if (window.lucide) window.lucide.createIcons();
}

function ayOpenDuplicateModal(period) {
  const nextYear = period.semester === 'Ganjil' ? period.year : aySuggestNextYear(period.year);
  const nextSem = period.semester === 'Ganjil' ? 'Genap' : 'Ganjil';
  ayOpenCreateModal({
    year: nextYear,
    semester: nextSem,
    isActive: false,
    initMode: 'copy-all',
    sourcePeriodId: period.id,
  });
}

function ayOpenEditModal(period) {
  if (!AY_IS_ADMIN) return;
  const isEditingActive = period.id === AY_ACTIVE_ID || Boolean(period.isActive);
  document.getElementById('ay-editing-id').value = period.id;
  document.getElementById('ay-modal-title').textContent = 'Edit Periode Tahun Pelajaran';
  document.getElementById('ay-form-year').value = period.year || '';
  ayRefreshYearPills();
  aySelectSemester(period.semester || 'Ganjil');
  aySelectIsActive(isEditingActive);

  document.getElementById('ay-active-card-no').disabled = isEditingActive;
  document.getElementById('ay-active-no-desc').textContent = isEditingActive
    ? 'Periode aktif tidak bisa dinonaktifkan langsung'
    : 'Simpan sebagai arsip atau persiapan periode berikutnya';
  document.getElementById('ay-init-mode-box').classList.add('hidden');
  document.getElementById('ay-form-desc').value = period.description || '';
  document.getElementById('ay-modal-error').classList.add('hidden');
  ayUpdateSubmitLabel();
  document.getElementById('ay-modal').classList.remove('hidden');
  if (window.lucide) window.lucide.createIcons();
}

function ayCloseModal() {
  document.getElementById('ay-modal').classList.add('hidden');
}

async function ayQuickSwitchSemester(targetSem) {
  if (!AY_IS_ADMIN || targetSem === AY_ACTIVE_SEM) return;
  const existingTarget = AY_PERIODS.find(
    (p) => String(p.year || '').trim().toLowerCase() === AY_ACTIVE_YEAR.trim().toLowerCase() && p.semester === targetSem
  );
  if (existingTarget) {
    try {
      const res = await SKSD.post('academic_years_activate', { id: existingTarget.id });
      SKSD.toast(`Seluruh data aplikasi beralih ke Tahun Pelajaran ${res.activeAcademicYear} Semester ${res.activeSemester}.`, 'success');
      SKSD.reloadWithMenu('tahun-pelajaran');
    } catch (err) {
      ayShowError(err.message || 'Gagal mengganti semester aktif.');
    }
    return;
  }
  ayOpenCreateModal({
    year: AY_ACTIVE_YEAR,
    semester: targetSem,
    isActive: true,
    initMode: 'copy-master',
    sourcePeriodId: AY_ACTIVE_ID,
    description: `Semester ${targetSem} Tahun Pelajaran ${AY_ACTIVE_YEAR}`,
  });
}

async function ayActivatePeriod(id, year, sem) {
  if (!AY_IS_ADMIN) return;
  try {
    await SKSD.post('academic_years_activate', { id });
    SKSD.toast(`Tahun Pelajaran ${year} (${sem}) kini Aktif dan membawa seluruh data periodenya.`, 'success');
    SKSD.reloadWithMenu('tahun-pelajaran');
  } catch (err) {
    ayShowError(err.message || 'Gagal mengaktifkan tahun pelajaran.');
  }
}

function ayToggleDeleteConfirm(id, show) {
  const box = document.getElementById('ay-del-confirm-' + id);
  const btn = document.getElementById('ay-del-btn-' + id);
  if (box) box.classList.toggle('hidden', !show);
  if (btn) btn.classList.toggle('hidden', show);
}

async function ayDeletePeriod(id, year, sem) {
  if (!AY_IS_ADMIN) return;
  try {
    await SKSD.post('academic_years_delete', { id });
    SKSD.toast(`Periode ${year} (${sem}) telah dihapus.`, 'success');
    SKSD.reloadWithMenu('tahun-pelajaran');
  } catch (err) {
    ayShowError(err.message || 'Gagal menghapus periode tahun pelajaran.');
  }
}

document.getElementById('ay-modal-form').addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const cleanYear = (document.getElementById('ay-form-year').value || '').trim();
  const errBox = document.getElementById('ay-modal-error');
  if (!cleanYear) {
    errBox.textContent = 'Tahun Pelajaran wajib diisi (misal 2026/2027).';
    errBox.classList.remove('hidden');
    return;
  }
  const editId = document.getElementById('ay-editing-id').value;
  const submitBtn = document.getElementById('ay-modal-submit');
  const prevLabel = submitBtn.textContent;
  submitBtn.disabled = true;
  submitBtn.textContent = 'Menyimpan...';
  errBox.classList.add('hidden');

  try {
    if (editId) {
      await SKSD.post('academic_years_update', {
        id: editId,
        year: cleanYear,
        semester: ayModalSem,
        isActive: ayModalIsActive,
        description: (document.getElementById('ay-form-desc').value || '').trim(),
      });
      SKSD.toast(`Periode Tahun Pelajaran ${cleanYear} (${ayModalSem}) berhasil diperbarui.`, 'success');
    } else {
      const srcSel = document.getElementById('ay-source-period');
      await SKSD.post('academic_years_create', {
        year: cleanYear,
        semester: ayModalSem,
        isActive: ayModalIsActive,
        description: (document.getElementById('ay-form-desc').value || '').trim(),
        initMode: ayModalInitMode,
        sourcePeriodId: (ayModalInitMode !== 'empty' && srcSel) ? srcSel.value : '',
      });
      SKSD.toast(`Tahun Pelajaran ${cleanYear} (${ayModalSem}) berhasil ditambahkan.`, 'success');
    }
    SKSD.reloadWithMenu('tahun-pelajaran');
  } catch (err) {
    errBox.textContent = err.message || 'Gagal menyimpan Tahun Pelajaran.';
    errBox.classList.remove('hidden');
    submitBtn.disabled = false;
    submitBtn.textContent = prevLabel;
  }
});
</script>
