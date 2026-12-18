<?php
declare(strict_types=1);

$schedules = $state['schedules'] ?? [];
$classes = $state['classes'] ?? [];
$subjects = $state['subjects'] ?? [];
$subjectItems = $state['subjectItems'] ?? [];
if (empty($subjectItems) && !empty($subjects)) {
    foreach ($subjects as $idx => $sName) {
        $subjectItems[] = [
            'id' => 'sub-' . $idx,
            'name' => (string)$sName,
            'group' => 'Umum',
            'teacherName' => '',
        ];
    }
}

$classMap = [];
foreach ($classes as $c) {
    $classMap[$c['id']] = $c['name'];
}
$gradeLevels = array_values(array_unique(array_map(
    static fn (array $c): string => trim((string)($c['gradeLevel'] ?? '')) ?: 'Lainnya',
    $classes
)));
$gradeRank = static function (string $lvl): int {
    $u = strtoupper($lvl);
    if (preg_match('/\b(XII|XI|X|IX|VIII|VII|VI|V|IV|III|II|I)\b/', $u, $m)) {
        $map = ['I'=>1,'II'=>2,'III'=>3,'IV'=>4,'V'=>5,'VI'=>6,'VII'=>7,'VIII'=>8,'IX'=>9,'X'=>10,'XI'=>11,'XII'=>12];
        return $map[$m[1]] ?? 99;
    }
    if (preg_match('/\d+/', $u, $m)) {
        return (int)$m[0];
    }
    return 999;
};
usort($gradeLevels, static fn (string $a, string $b): int => ($gradeRank($a) <=> $gradeRank($b)) ?: strcmp($a, $b));
$preferredClassId = trim((string)($user['classId'] ?? ''));
$preferredClassObj = null;
if ($preferredClassId !== '') {
    foreach ($classes as $c) {
        if (($c['id'] ?? '') === $preferredClassId) {
            $preferredClassObj = $c;
            break;
        }
    }
}
$isLockClass = !empty($isLoginSelectionLocked) && $preferredClassObj !== null;
if ($preferredClassObj !== null) {
    $firstGradeLevel = trim((string)($preferredClassObj['gradeLevel'] ?? '')) ?: 'Lainnya';
    $classesInitial = $isLockClass
        ? [$preferredClassObj]
        : array_values(array_filter($classes, static fn (array $c): bool => (trim((string)($c['gradeLevel'] ?? '')) ?: 'Lainnya') === $firstGradeLevel));
    $firstClass = $preferredClassObj;
    $firstClassId = (string)$preferredClassObj['id'];
} else {
    $firstGradeLevel = trim((string)($classes[0]['gradeLevel'] ?? '')) ?: ($gradeLevels[0] ?? 'ALL');
    $classesInitial = $firstGradeLevel === 'ALL'
        ? $classes
        : array_values(array_filter($classes, static fn (array $c): bool => (trim((string)($c['gradeLevel'] ?? '')) ?: 'Lainnya') === $firstGradeLevel));
    $firstClass = $classesInitial[0] ?? ($classes[0] ?? null);
    $firstClassId = $firstClass['id'] ?? '';
}
$days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
?>
<div class="space-y-6">
  <!-- Top Header -->
  <div class="bg-gradient-to-r from-teal-50/90 via-white to-emerald-50/80 border border-teal-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
    <div class="border-b border-teal-200/60 pb-4">
      <h2 class="text-xl font-bold text-slate-900">Jadwal Pelajaran KBM</h2>
      <p class="text-sm text-slate-600 mt-0.5">
        Kelola jadwal pelajaran mingguan per kelas, waktu KBM, guru pengampu, dan ruang belajar.
      </p>
    </div>

    <!-- Filter Bar -->
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-3">
      <div class="flex flex-wrap items-end gap-2.5">
        <div class="flex flex-col gap-1">
          <div class="flex items-center justify-between gap-2">
            <label for="sch-grade-filter" class="text-[11px] font-semibold text-slate-600">1. Pilih Kelas Tingkat</label>
            <?php if ($isLockClass): ?>
              <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
              </span>
            <?php endif; ?>
          </div>
          <select id="sch-grade-filter" onchange="onScheduleGradeChange()" <?= $isLockClass ? 'disabled' : '' ?> class="px-3 py-1.5 text-xs font-semibold border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-teal-500 min-w-[155px]">
            <?php foreach ($gradeLevels as $gl): ?>
              <option value="<?= e($gl) ?>" <?= $gl === $firstGradeLevel ? 'selected' : '' ?>><?= e($gl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="flex flex-col gap-1">
          <div class="flex items-center justify-between gap-2">
            <label for="sch-class-filter" class="text-[11px] font-semibold text-slate-600">2. Pilih Kelas</label>
            <?php if ($isLockClass): ?>
              <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
              </span>
            <?php endif; ?>
          </div>
          <select id="sch-class-filter" onchange="filterSchedules()" <?= $isLockClass ? 'disabled' : '' ?> class="px-3 py-1.5 text-xs font-semibold border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-teal-500 min-w-[170px]">
            <?php foreach ($classesInitial as $c): ?>
              <option value="<?= e($c['id']) ?>" data-name="<?= e($c['name']) ?>" <?= $c['id'] === $firstClassId ? 'selected' : '' ?>><?= e($c['name']) ?> (<?= e($c['gradeLevel'] ?? '') ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="relative w-full md:w-72">
        <i data-lucide="search" class="w-3.5 h-3.5 text-teal-600 absolute left-3 top-1/2 -translate-y-1/2"></i>
        <input id="sch-search" type="text" oninput="filterSchedules()" placeholder="Cari mapel atau guru..." class="w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-teal-500">
      </div>
    </div>

    <!-- Hari Tabs -->
    <div class="flex flex-wrap gap-1.5">
      <?php foreach ($days as $d): ?>
        <button type="button" onclick="selectScheduleDay('<?= e($d) ?>')" class="sch-day-btn px-4 py-2 text-xs font-bold rounded-xl transition-all whitespace-nowrap shrink-0 cursor-pointer <?= $d === 'Senin' ? 'bg-gradient-to-r from-teal-600 to-emerald-600 text-white shadow-sm' : 'bg-white hover:bg-teal-50 text-slate-700 border border-slate-200' ?>" data-day="<?= e($d) ?>">
          <?= e($d) ?>
        </button>
      <?php endforeach; ?>
    </div>

    <!-- Tombol Fungsi (di bawah) -->
    <div class="flex flex-wrap items-center justify-between gap-2.5 pt-3 border-t border-teal-200/60">
      <div class="flex flex-wrap items-center gap-2">
        <?php if ($role === 'guru'): ?>
          <button type="button" onclick="openScheduleForm()" class="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-teal-600 to-emerald-600 hover:from-teal-700 hover:to-emerald-700 rounded-xl shadow-xs transition-all whitespace-nowrap shrink-0 cursor-pointer">
            <i data-lucide="plus" class="w-4 h-4"></i> Tambah Jadwal Pelajaran
          </button>
        <?php endif; ?>
        <button type="button" onclick="exportScheduleExcel()" class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl transition-colors whitespace-nowrap shrink-0 cursor-pointer">
          <i data-lucide="download" class="w-4 h-4 text-emerald-600"></i> Ekspor Excel
        </button>
        <button type="button" onclick="window.print()" class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-xl transition-colors whitespace-nowrap shrink-0 cursor-pointer">
          <i data-lucide="printer" class="w-4 h-4 text-slate-600"></i> Cetak
        </button>
      </div>
      <?php if ($isAdmin): ?>
        <button type="button" onclick="toggleDeleteAllSchedulesBanner(true)" <?= count($schedules) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer">
          <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Hapus Semua
        </button>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($isAdmin): ?>
    <div id="confirm-delete-all-sch-banner" class="hidden bg-rose-50 border border-rose-200 rounded-2xl p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-xs">
      <div class="text-xs text-rose-900">
        <span class="font-bold">Konfirmasi Hapus Semua Jadwal Pelajaran KBM: </span>
        Seluruh <?= count($schedules) ?> sesi jadwal pelajaran KBM di semua kelas akan dipindahkan ke Arsip Data Terhapus dan dapat dipulihkan oleh Admin.
      </div>
      <div class="flex items-center gap-2 shrink-0">
        <button type="button" onclick="toggleDeleteAllSchedulesBanner(false)" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer">Batal</button>
        <button type="button" id="btn-confirm-delete-all-sch" onclick="executeDeleteAllSchedules()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-lg cursor-pointer">
          <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Ya, Hapus Semua
        </button>
      </div>
    </div>
  <?php endif; ?>

  <!-- Data Table Card -->
  <div class="bg-white border border-teal-100 rounded-2xl overflow-hidden shadow-xs">
    <div class="h-1.5 bg-gradient-to-r from-teal-500 to-emerald-500"></div>
    <div class="px-6 py-4 bg-gradient-to-r from-teal-50/50 via-white to-emerald-50/30 border-b border-teal-100 flex items-center justify-between gap-3">
      <div>
        <h3 class="text-base font-semibold text-slate-900">
          Jadwal Hari <span id="sch-active-day-label">Senin</span> — <span id="sch-active-class-label"><?= e($firstClass['name'] ?? 'Kelas') ?></span>
        </h3>
        <p class="text-xs text-slate-500 mt-0.5">
          Daftar jam pelajaran dan guru pengampu yang bertugas pada hari <span id="sch-active-day-desc">Senin</span>.
        </p>
      </div>
      <span id="sch-count-badge" class="text-xs font-mono font-semibold px-2.5 py-1 rounded-md bg-teal-50 text-teal-800 border border-teal-200 whitespace-nowrap">
        0 Sesi Pelajaran
      </span>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-slate-100 bg-slate-50 text-left text-xs font-semibold text-slate-700">
            <th class="py-3 px-4 text-center w-14">No</th>
            <th class="py-3 px-4 w-36 whitespace-nowrap">Waktu (Jam)</th>
            <th class="py-3 px-4 min-w-[200px]">Mata Pelajaran</th>
            <th class="py-3 px-4 min-w-[200px]">Guru Pengampu</th>
            <th class="py-3 px-4 w-36 whitespace-nowrap">Ruangan</th>
            <th class="py-3 px-4 min-w-[140px]">Catatan KBM</th>
            <?php if ($role === 'guru'): ?><th class="py-3 px-4 text-center w-28">Aksi</th><?php endif; ?>
          </tr>
        </thead>
        <tbody id="sch-tbody" class="divide-y divide-slate-100">
          <?php foreach ($schedules as $s):
            $blob = strtolower(($s['subject'] ?? '') . ' ' . ($s['teacherName'] ?? '') . ' ' . ($s['timeSlot'] ?? '') . ' ' . ($s['room'] ?? '') . ' ' . ($s['note'] ?? ''));
          ?>
            <tr class="sch-row hover:bg-teal-50/25 transition-colors" data-class-id="<?= e($s['classId'] ?? '') ?>" data-day="<?= e($s['day'] ?? 'Senin') ?>" data-search="<?= e($blob) ?>">
              <td class="sch-no py-3 px-4 text-center font-mono tabular-nums text-xs text-slate-500">1</td>
              <td class="py-3 px-4 font-mono tabular-nums text-xs font-bold text-teal-800 whitespace-nowrap"><?= e($s['timeSlot']) ?></td>
              <td class="py-3 px-4 font-semibold text-slate-900"><?= e($s['subject']) ?></td>
              <td class="py-3 px-4 text-slate-700"><?= e($s['teacherName']) ?></td>
              <td class="py-3 px-4 font-mono text-xs text-slate-600 whitespace-nowrap"><?= e($s['room']) ?></td>
              <td class="py-3 px-4 text-xs text-slate-500"><?= e(($s['note'] ?? '') !== '' ? $s['note'] : '—') ?></td>
              <?php if ($role === 'guru'): ?>
                <td class="py-3 px-4 text-center whitespace-nowrap">
                  <div class="inline-flex items-center justify-center gap-1.5">
                    <button type="button" onclick='openScheduleForm(<?= json_encode($s, JSON_UNESCAPED_UNICODE) ?>)' title="Edit Jadwal" class="p-1 text-slate-600 hover:text-teal-600 hover:bg-teal-50 rounded-lg transition-colors cursor-pointer">
                      <i data-lucide="edit-3" class="w-4 h-4"></i>
                    </button>
                    <button type="button" onclick="deleteSchedule('<?= e($s['id']) ?>')" title="Hapus Jadwal" class="p-1 text-slate-600 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer">
                      <i data-lucide="trash-2" class="w-4 h-4"></i>
                    </button>
                  </div>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
          <tr id="sch-empty-row" class="hidden">
            <td colspan="<?= $role === 'guru' ? 7 : 6 ?>" class="py-12 text-center text-sm text-slate-500">
              Belum ada jadwal pelajaran untuk hari <span id="sch-empty-day">Senin</span> di kelas <span id="sch-empty-class"><?= e($firstClass['name'] ?? '') ?></span>.
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Popup Modal Add / Edit Schedule -->
<?php if ($role === 'guru'): ?>
  <div id="schedule-form" class="hidden fixed inset-0 z-50 bg-slate-900/25 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white border border-slate-200 rounded-2xl max-w-lg w-full overflow-hidden shadow-xl">
      <div class="px-6 py-4 bg-gradient-to-r from-teal-600 to-emerald-600 text-white flex items-center justify-between">
        <h3 id="sch-modal-title" class="text-base font-bold">Tambah Jadwal Pelajaran</h3>
        <button type="button" onclick="closeScheduleForm()" class="p-1 text-white/80 hover:text-white rounded-lg transition-colors cursor-pointer">
          <i data-lucide="x" class="w-5 h-5"></i>
        </button>
      </div>

      <form onsubmit="saveSchedule(event)" class="p-6 space-y-4 max-h-[82vh] overflow-y-auto">
        <input type="hidden" id="sch-id">
        <div id="sch-error" class="hidden text-xs font-medium text-rose-800 bg-rose-50 border border-rose-200 rounded-xl px-3 py-2"></div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Hari</label>
            <select id="sch-form-day" class="w-full px-3 py-2 text-xs font-semibold border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-teal-500">
              <?php foreach ($days as $d): ?>
                <option value="<?= e($d) ?>"><?= e($d) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Waktu / Jam Pelajaran</label>
            <input id="sch-form-time" type="text" required placeholder="Contoh: 07:00 - 08:30" class="w-full px-3 py-2 text-xs font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-500">
          </div>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Mata Pelajaran</label>
          <select id="sch-form-subject" onchange="onScheduleSubjectChange()" class="w-full px-3 py-2 text-xs font-semibold border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-teal-500">
            <?php foreach ($subjectItems as $sub): ?>
              <option value="<?= e($sub['name']) ?>"><?= e($sub['name']) ?><?= !empty($sub['group']) ? ' (' . e($sub['group']) . ')' : '' ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Guru Pengampu</label>
            <input id="sch-form-teacher" type="text" required placeholder="Nama lengkap guru pengampu..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-500">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Ruangan</label>
            <input id="sch-form-room" type="text" required placeholder="Contoh: Ruang X-A / Lab Komputer" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-500">
          </div>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan KBM (Opsional)</label>
          <input id="sch-form-note" type="text" placeholder="Catatan khusus atau instruksi KBM..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-500">
        </div>

        <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-100">
          <button type="button" onclick="closeScheduleForm()" class="px-4 py-2 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl cursor-pointer">Batal</button>
          <button type="submit" id="sch-submit-btn" class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-teal-600 hover:bg-teal-700 disabled:opacity-50 rounded-xl shadow-xs cursor-pointer">
            <i data-lucide="check" class="w-4 h-4"></i>
            <span id="sch-submit-label">Simpan Jadwal</span>
          </button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<script>
const SCH_CLASSES = <?= json_encode(array_map(static fn (array $c): array => [
    'id' => (string)($c['id'] ?? ''),
    'name' => (string)($c['name'] ?? ''),
    'gradeLevel' => trim((string)($c['gradeLevel'] ?? '')) ?: 'Lainnya',
], $classes), JSON_UNESCAPED_UNICODE) ?>;
const SCH_SUBJECT_ITEMS = <?= json_encode(array_map(static fn (array $s): array => [
    'name' => (string)($s['name'] ?? ''),
    'teacherName' => (string)($s['teacherName'] ?? ''),
    'group' => (string)($s['group'] ?? ''),
], $subjectItems), JSON_UNESCAPED_UNICODE) ?>;
const SCH_LOCK_CLASS = <?= $isLockClass ? 'true' : 'false' ?>;
let currentDay = 'Senin';

function getActiveScheduleClassName() {
  const classId = document.getElementById('sch-class-filter')?.value || '';
  const found = SCH_CLASSES.find((c) => c.id === classId);
  return found ? found.name : 'Kelas';
}

function onScheduleGradeChange() {
  if (SCH_LOCK_CLASS) return;
  const grade = document.getElementById('sch-grade-filter').value;
  const classEl = document.getElementById('sch-class-filter');
  const prevClassId = classEl.value;
  const filtered = grade === 'ALL'
    ? SCH_CLASSES
    : SCH_CLASSES.filter((c) => c.gradeLevel === grade);

  classEl.innerHTML = '';
  if (filtered.length === 0) {
    const opt = document.createElement('option');
    opt.value = '';
    opt.textContent = 'Belum ada kelas';
    classEl.appendChild(opt);
    classEl.disabled = true;
  } else {
    classEl.disabled = false;
    filtered.forEach((c) => {
      const opt = document.createElement('option');
      opt.value = c.id;
      opt.textContent = `${c.name} (${c.gradeLevel})`;
      classEl.appendChild(opt);
    });
    if (filtered.some((c) => c.id === prevClassId)) {
      classEl.value = prevClassId;
    } else {
      classEl.value = filtered[0].id;
    }
  }
  filterSchedules();
}

function selectScheduleDay(day) {
  currentDay = day;
  document.querySelectorAll('.sch-day-btn').forEach((btn) => {
    const active = btn.dataset.day === day;
    btn.className = active
      ? 'sch-day-btn px-4 py-2 text-xs font-bold rounded-xl transition-all cursor-pointer bg-gradient-to-r from-teal-600 to-emerald-600 text-white shadow-sm'
      : 'sch-day-btn px-4 py-2 text-xs font-bold rounded-xl transition-all cursor-pointer bg-white hover:bg-teal-50 text-slate-700 border border-slate-200';
  });
  filterSchedules();
}

function filterSchedules() {
  const classId = document.getElementById('sch-class-filter').value;
  const className = getActiveScheduleClassName();
  const q = (document.getElementById('sch-search').value || '').trim().toLowerCase();
  let visible = 0;

  document.querySelectorAll('.sch-row').forEach((tr) => {
    const matchClass = tr.dataset.classId === classId;
    const matchDay = tr.dataset.day === currentDay;
    const matchQ = !q || (tr.dataset.search || '').includes(q);
    const show = matchClass && matchDay && matchQ;
    tr.classList.toggle('hidden', !show);
    if (show) {
      visible++;
      const noCell = tr.querySelector('.sch-no');
      if (noCell) noCell.textContent = String(visible);
    }
  });

  document.getElementById('sch-empty-row').classList.toggle('hidden', visible > 0);
  const dayLbl = document.getElementById('sch-active-day-label');
  const dayDesc = document.getElementById('sch-active-day-desc');
  const clsLbl = document.getElementById('sch-active-class-label');
  const emptyDay = document.getElementById('sch-empty-day');
  const emptyCls = document.getElementById('sch-empty-class');
  const badge = document.getElementById('sch-count-badge');
  if (dayLbl) dayLbl.textContent = currentDay;
  if (dayDesc) dayDesc.textContent = currentDay;
  if (clsLbl) clsLbl.textContent = className;
  if (emptyDay) emptyDay.textContent = currentDay;
  if (emptyCls) emptyCls.textContent = className;
  if (badge) badge.textContent = `${visible} Sesi Pelajaran`;
}

function onScheduleSubjectChange() {
  const subj = document.getElementById('sch-form-subject')?.value || '';
  const found = SCH_SUBJECT_ITEMS.find((s) => s.name === subj);
  if (found && found.teacherName) {
    document.getElementById('sch-form-teacher').value = found.teacherName;
  }
}

function openScheduleForm(item = null) {
  const modal = document.getElementById('schedule-form');
  const className = getActiveScheduleClassName();
  const activeDay = item ? item.day : currentDay;
  document.getElementById('sch-modal-title').textContent = (item ? 'Edit Jadwal Pelajaran' : 'Tambah Jadwal Pelajaran') + ` — ${activeDay} (${className})`;
  document.getElementById('sch-submit-label').textContent = item ? 'Simpan Perubahan' : 'Simpan Jadwal';
  document.getElementById('sch-id').value = item ? item.id : '';
  document.getElementById('sch-form-day').value = activeDay;
  document.getElementById('sch-form-time').value = item ? item.timeSlot : '07:00 - 08:30';

  const subjSel = document.getElementById('sch-form-subject');
  const defaultSubj = item ? item.subject : (SCH_SUBJECT_ITEMS[0]?.name || 'Matematika');
  if (!Array.from(subjSel.options).some((o) => o.value === defaultSubj) && defaultSubj) {
    const opt = document.createElement('option');
    opt.value = defaultSubj;
    opt.textContent = defaultSubj;
    subjSel.appendChild(opt);
  }
  subjSel.value = defaultSubj;

  if (item) {
    document.getElementById('sch-form-teacher').value = item.teacherName || '';
  } else {
    const matched = SCH_SUBJECT_ITEMS.find((s) => s.name === defaultSubj);
    document.getElementById('sch-form-teacher').value = matched?.teacherName || '';
  }
  document.getElementById('sch-form-room').value = item ? item.room : (className && className !== 'Kelas' ? `Ruang ${className}` : 'Ruang Kelas');
  document.getElementById('sch-form-note').value = item ? (item.note || '') : '';
  document.getElementById('sch-error').classList.add('hidden');
  modal.classList.remove('hidden');
}

function closeScheduleForm() {
  document.getElementById('schedule-form').classList.add('hidden');
}

async function saveSchedule(e) {
  if (e) e.preventDefault();
  const id = document.getElementById('sch-id').value;
  const classId = document.getElementById('sch-class-filter').value;
  const day = document.getElementById('sch-form-day').value;
  const timeSlot = document.getElementById('sch-form-time').value.trim();
  const subject = document.getElementById('sch-form-subject').value.trim();
  const teacherName = document.getElementById('sch-form-teacher').value.trim();
  const room = document.getElementById('sch-form-room').value.trim();
  const note = document.getElementById('sch-form-note').value.trim();
  const errBox = document.getElementById('sch-error');
  const btn = document.getElementById('sch-submit-btn');

  if (!classId || !timeSlot || !subject || !teacherName || !room) {
    errBox.textContent = 'Semua kolom utama wajib diisi dengan benar.';
    errBox.classList.remove('hidden');
    return;
  }

  const action = id ? 'schedules_update' : 'schedules_create';
  if (btn) btn.disabled = true;
  try {
    await SKSD.post(action, { id, classId, day, timeSlot, subject, teacherName, room, note });
    SKSD.toast(id ? 'Jadwal pelajaran berhasil diperbarui.' : 'Jadwal pelajaran berhasil ditambahkan.', 'success');
    closeScheduleForm();
    setTimeout(() => SKSD.reloadWithMenu('jadwal'), 350);
  } catch (err) {
    errBox.textContent = err.message || 'Gagal menyimpan jadwal pelajaran.';
    errBox.classList.remove('hidden');
  } finally {
    if (btn) btn.disabled = false;
  }
}

function deleteSchedule(id) {
  SKSD.confirmModal({
    title: 'Hapus Jadwal Pelajaran?',
    message: 'Data jadwal yang dihapus akan diarsipkan ke menu Backup & Restore.',
    confirmText: 'Hapus',
    danger: true,
    onConfirm: async () => {
      try {
        await SKSD.post('schedules_delete', { id });
        SKSD.toast('Jadwal pelajaran dihapus dan diarsipkan.', 'info');
        setTimeout(() => SKSD.reloadWithMenu('jadwal'), 350);
      } catch (err) {
        SKSD.toast(err.message || 'Gagal menghapus jadwal.', 'error');
      }
    }
  });
}

function toggleDeleteAllSchedulesBanner(show) {
  const b = document.getElementById('confirm-delete-all-sch-banner');
  if (b) b.classList.toggle('hidden', !show);
}

async function executeDeleteAllSchedules() {
  const btn = document.getElementById('btn-confirm-delete-all-sch');
  if (btn) btn.disabled = true;
  try {
    await SKSD.post('schedules_delete_all', {});
    SKSD.toast('Semua jadwal pelajaran KBM berhasil dihapus dan diarsipkan.', 'success');
    setTimeout(() => SKSD.reloadWithMenu('jadwal'), 350);
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menghapus semua jadwal pelajaran.', 'error');
    if (btn) btn.disabled = false;
  }
}

function exportScheduleExcel() {
  const className = getActiveScheduleClassName();
  const rows = [];
  let idx = 1;
  document.querySelectorAll('.sch-row:not(.hidden)').forEach((tr) => {
    const tds = tr.querySelectorAll('td');
    rows.push([
      idx++,
      currentDay,
      className,
      tds[1]?.textContent?.trim() || '',
      tds[2]?.textContent?.trim() || '',
      tds[3]?.textContent?.trim() || '',
      tds[4]?.textContent?.trim() || '',
      tds[5]?.textContent?.trim() || '',
    ]);
  });
  SKSD.exportExcelXlsx(
    `Jadwal_${className}_${currentDay}.xlsx`,
    'Jadwal Pelajaran',
    ['No', 'Hari', 'Kelas', 'Waktu', 'Mata Pelajaran', 'Guru Pengampu', 'Ruangan', 'Catatan KBM'],
    rows,
    [6, 12, 16, 18, 28, 28, 20, 24]
  );
}

document.addEventListener('DOMContentLoaded', () => {
  filterSchedules();
});
</script>

