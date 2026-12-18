<?php
declare(strict_types=1);

$classes = $state['classes'];
$students = $state['students'];
$initialClassFilter = (string)($_GET['classId'] ?? 'ALL');

$gradeLevels = [];
foreach ($classes as $c) {
    $gl = trim((string)($c['gradeLevel'] ?? '')) ?: 'Lainnya';
    if (!in_array($gl, $gradeLevels, true)) {
        $gradeLevels[] = $gl;
    }
}
$rankGrade = static function (string $lvl): int {
    $map = ['I'=>1,'II'=>2,'III'=>3,'IV'=>4,'V'=>5,'VI'=>6,'VII'=>7,'VIII'=>8,'IX'=>9,'X'=>10,'XI'=>11,'XII'=>12];
    if (preg_match('/\b(XII|XI|X|IX|VIII|VII|VI|V|IV|III|II|I)\b/i', $lvl, $m)) {
        return $map[strtoupper($m[1])] ?? 99;
    }
    if (preg_match('/\d+/', $lvl, $m)) {
        return (int)$m[0];
    }
    return 999;
};
usort($gradeLevels, static fn (string $a, string $b): int => ($rankGrade($a) <=> $rankGrade($b)) ?: strcmp($a, $b));

$classMap = [];
foreach ($classes as $c) {
    $classMap[$c['id']] = $c;
}
$preferredClassId = trim((string)($user['classId'] ?? ''));
$isLockClass = !empty($isLoginSelectionLocked) && $preferredClassId !== '' && isset($classMap[$preferredClassId]);
if ($isLockClass) {
    $initialClassFilter = $preferredClassId;
} elseif (($_GET['classId'] ?? '') === '' && $preferredClassId !== '' && isset($classMap[$preferredClassId])) {
    $initialClassFilter = $preferredClassId;
}

$initialGrade = $gradeLevels[0] ?? '';
if ($initialClassFilter !== 'ALL' && isset($classMap[$initialClassFilter])) {
    $initialGrade = trim((string)($classMap[$initialClassFilter]['gradeLevel'] ?? '')) ?: 'Lainnya';
}
?>
<div class="space-y-6">
  <!-- Top Header -->
  <div class="bg-gradient-to-r from-teal-50/90 via-white to-cyan-50/80 border border-teal-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
    <div class="border-b border-teal-200/60 pb-4">
      <h2 class="text-xl font-bold text-slate-900">Data Siswa</h2>
      <p class="text-sm text-slate-600 mt-1">Direktori induk peserta didik per kelas beserta kontak wali murid.</p>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="text-xs font-mono tabular-nums font-medium text-teal-800">
        Total <?= count($students) ?> siswa terdaftar di <?= count($classes) ?> kelas
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button type="button" onclick="downloadStuTemplate()" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-teal-900 bg-white hover:bg-teal-50 border border-teal-200 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer">
          <i data-lucide="download" class="w-3.5 h-3.5"></i>
          Template Excel
        </button>
        <?php if ($role === 'guru'): ?>
          <label class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 <?= count($classes) === 0 ? 'opacity-50 pointer-events-none' : 'cursor-pointer' ?>">
            <i data-lucide="file-spreadsheet" class="w-4 h-4 text-emerald-700"></i>
            <span id="stu-import-label">Impor Excel</span>
            <input type="file" accept=".xlsx,.xls,.csv" <?= count($classes) === 0 ? 'disabled' : '' ?> onchange="importStuExcel(event)" class="hidden">
          </label>
          <button type="button" onclick="openStudentForm()" <?= count($classes) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-teal-600 to-cyan-600 hover:from-teal-700 hover:to-cyan-700 disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap shrink-0 cursor-pointer">
            <i data-lucide="plus" class="w-4 h-4"></i>
            Tambah Siswa
          </button>
          <?php if (!$isLockClass && count($state['academicYears'] ?? []) > 0): ?>
            <button type="button" onclick="openPromotePullModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-amber-900 bg-amber-50 hover:bg-amber-100 border border-amber-300 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer">
              <i data-lucide="database-zap" class="w-4 h-4 text-amber-700"></i>
              Tarik Data
            </button>
          <?php endif; ?>
          <?php if ($isAdmin): ?>
            <button type="button" onclick="toggleStuConfirmDeleteAll(true)" <?= count($students) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer">
              <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
              Hapus Semua
            </button>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <?php if ($isAdmin): ?>
    <div id="stu-delete-all-banner" class="hidden bg-rose-50 border border-rose-200 rounded-2xl p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-xs">
      <div class="text-xs text-rose-900">
        <span class="font-bold">Konfirmasi Hapus Semua Data Siswa: </span>
        Seluruh <?= count($students) ?> data siswa akan dihapus beserta catatan absensi, nilai, pelanggaran, dan rapor STS siswa terkait.
      </div>
      <div class="flex items-center gap-2 shrink-0">
        <button type="button" onclick="toggleStuConfirmDeleteAll(false)" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer">Batal</button>
        <button type="button" onclick="confirmDeleteAllStudents()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 rounded-lg cursor-pointer">
          <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Ya, Hapus Semua
        </button>
      </div>
    </div>
  <?php endif; ?>

  <div id="stu-import-notice" class="hidden rounded-xl border px-4 py-3 text-xs flex items-center justify-between gap-3">
    <span id="stu-import-notice-text" class="font-medium"></span>
    <button type="button" onclick="document.getElementById('stu-import-notice').classList.add('hidden')" class="p-1 hover:bg-black/5 rounded-md cursor-pointer shrink-0">
      <i data-lucide="x" class="w-3.5 h-3.5"></i>
    </button>
  </div>

  <!-- Filters Toolbar: 1. Pilih Tingkat -> 2. Pilih Kelas + Cari -->
  <div class="bg-white border border-teal-100 rounded-2xl p-4 shadow-xs">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
      <div class="lg:col-span-4">
        <div class="flex items-center justify-between gap-2 mb-1.5">
          <label for="students-grade-filter" class="block text-xs font-semibold text-slate-700">1. Pilih Tingkat Kelas</label>
          <?php if ($isLockClass): ?>
            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
              <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
            </span>
          <?php endif; ?>
        </div>
        <select id="students-grade-filter" onchange="onStuGradeChange()" <?= $isLockClass ? 'disabled' : '' ?> class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-teal-600">
          <?php foreach ($gradeLevels as $lvl):
            $cntLvl = count(array_filter($students, static fn (array $s) => ($classMap[$s['classId']]['gradeLevel'] ?? 'Lainnya') === $lvl));
          ?>
            <option value="<?= e($lvl) ?>" <?= $initialGrade === $lvl ? 'selected' : '' ?>><?= e($lvl) ?> (<?= $cntLvl ?> siswa)</option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="lg:col-span-4">
        <div class="flex items-center justify-between gap-2 mb-1.5">
          <label for="students-class-filter" class="block text-xs font-semibold text-slate-700">2. Pilih Kelas</label>
          <?php if ($isLockClass): ?>
            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
              <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
            </span>
          <?php endif; ?>
        </div>
        <select id="students-class-filter" onchange="filterStuTable()" <?= $isLockClass ? 'disabled' : '' ?> class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-teal-600"></select>
      </div>

      <div class="sm:col-span-2 lg:col-span-4">
        <label for="students-search-input" class="block text-xs font-semibold text-slate-700 mb-1.5">
          Cari Siswa (<span id="stu-shown-count"><?= count($students) ?></span> ditampilkan)
        </label>
        <div class="relative">
          <i data-lucide="search" class="w-4 h-4 text-teal-600 absolute left-3 top-1/2 -translate-y-1/2"></i>
          <input id="students-search-input" type="text" oninput="filterStuTable()" placeholder="Cari nama, NIS, atau NISN siswa..." class="w-full pl-9 pr-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-600">
        </div>
      </div>
    </div>
  </div>

  <!-- Inline Add / Edit Form -->
  <form id="student-form" class="hidden bg-white border border-teal-200/80 rounded-2xl overflow-hidden shadow-xs">
    <div class="h-1 w-full bg-gradient-to-r from-teal-500 to-cyan-500"></div>
    <div class="p-6 space-y-4">
      <div class="flex items-center justify-between border-b border-slate-100 pb-3">
        <h3 id="student-modal-title" class="text-base font-semibold text-slate-900">Tambah Siswa Baru</h3>
        <button type="button" onclick="closeStudentForm()" class="text-xs font-medium text-slate-500 hover:text-slate-800 cursor-pointer">Tutup</button>
      </div>
      <input type="hidden" id="stu-id">
      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-4">
        <div class="lg:col-span-3">
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">NIS</label>
          <input id="stu-nis" type="text" required placeholder="20261099" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-teal-600">
        </div>
        <div class="lg:col-span-3">
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">NISN</label>
          <input id="stu-nisn" type="text" placeholder="0081234567" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-teal-600">
        </div>
        <div class="md:col-span-2 lg:col-span-6">
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Lengkap Siswa</label>
          <input id="stu-name" type="text" required placeholder="Nama lengkap sesuai absen" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-600">
        </div>
        <div class="lg:col-span-3">
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">
            <span class="inline-flex items-center gap-1.5">
              <span>Kelas</span>
              <?php if ($isLockClass): ?>
                <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                  <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                </span>
              <?php endif; ?>
            </span>
          </label>
          <select id="stu-class" required <?= $isLockClass ? 'disabled' : '' ?> class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-teal-600">
            <?php if ($isLockClass): ?>
              <option value="<?= e($preferredClassId) ?>" selected><?= e($preferredClassName) ?></option>
            <?php else: ?>
              <?php foreach ($classes as $c): ?><option value="<?= e($c['id']) ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
            <?php endif; ?>
          </select>
        </div>
        <div class="lg:col-span-3">
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Jenis Kelamin</label>
          <select id="stu-gender" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-teal-600">
            <option value="L">Laki-laki (L)</option>
            <option value="P">Perempuan (P)</option>
          </select>
        </div>
        <div class="lg:col-span-3">
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">No. Telepon Orang Tua / Wali</label>
          <input id="stu-phone" type="text" placeholder="0812-xxxx-xxxx" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-teal-600">
        </div>
        <div class="lg:col-span-3">
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Status</label>
          <select id="stu-status" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-teal-600">
            <option value="Aktif">Aktif</option>
            <option value="Pindah">Pindah</option>
            <option value="Lulus">Lulus</option>
          </select>
        </div>
      </div>
      <div class="flex items-center justify-end gap-3 pt-2">
        <button type="button" onclick="closeStudentForm()" class="px-4 py-2 text-sm font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors cursor-pointer">Batal</button>
        <button type="submit" id="stu-submit-btn" class="px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-teal-600 to-cyan-600 hover:from-teal-700 hover:to-cyan-700 disabled:opacity-50 rounded-lg transition-colors cursor-pointer">Simpan Siswa</button>
      </div>
    </div>
  </form>

  <!-- Students Table -->
  <div class="bg-white border border-teal-100 rounded-2xl overflow-hidden shadow-xs">
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-teal-100 bg-gradient-to-r from-teal-50/90 to-cyan-50/60 text-left text-xs font-semibold text-teal-950">
            <th class="py-3.5 px-6 w-14">No</th>
            <th class="py-3.5 px-4">NIS</th>
            <th class="py-3.5 px-4">NISN</th>
            <th class="py-3.5 px-4">Nama Siswa</th>
            <th class="py-3.5 px-4">Kelas</th>
            <th class="py-3.5 px-4">L/P</th>
            <th class="py-3.5 px-4">Kontak Wali</th>
            <th class="py-3.5 px-4">Status</th>
            <th class="py-3.5 px-6 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody id="stu-tbody" class="divide-y divide-slate-100">
          <?php foreach ($students as $idx => $s):
            $cls = $classMap[$s['classId'] ?? ''] ?? null;
            $clsName = $cls['name'] ?? '—';
            $gradeLbl = trim((string)($cls['gradeLevel'] ?? '')) ?: 'Lainnya';
            $st = $s['status'] ?? 'Aktif';
            $stColor = $st === 'Aktif' ? 'text-emerald-700' : ($st === 'Pindah' ? 'text-amber-700' : 'text-slate-600');
            $searchBlob = strtolower(($s['name'] ?? '') . ' ' . ($s['nis'] ?? '') . ' ' . ($s['nisn'] ?? ''));
          ?>
            <tr class="stu-row hover:bg-teal-50/35 transition-colors" data-class-id="<?= e($s['classId'] ?? '') ?>" data-grade="<?= e($gradeLbl) ?>" data-search="<?= e($searchBlob) ?>">
              <td class="stu-no py-3.5 px-6 font-mono tabular-nums text-slate-500"><?= $idx + 1 ?></td>
              <td class="py-3.5 px-4 font-mono tabular-nums text-teal-800 font-medium"><?= e($s['nis']) ?></td>
              <td class="py-3.5 px-4 font-mono tabular-nums text-slate-700"><?= !empty($s['nisn']) ? e($s['nisn']) : '—' ?></td>
              <td class="py-3.5 px-4 font-semibold text-slate-900"><?= e($s['name']) ?></td>
              <td class="py-3.5 px-4 text-slate-600"><?= e($clsName) ?></td>
              <td class="py-3.5 px-4 font-mono text-slate-600"><?= e($s['gender']) ?></td>
              <td class="py-3.5 px-4 font-mono tabular-nums text-slate-600"><?= e($s['parentPhone']) ?></td>
              <td class="py-3.5 px-4"><span class="text-xs font-semibold <?= $stColor ?>"><?= e($st) ?></span></td>
              <td class="py-3.5 px-6 text-right">
                <div class="inline-flex items-center gap-1">
                  <?php if ($role === 'guru'): ?>
                    <button type="button" onclick='openStudentForm(<?= json_encode($s, JSON_UNESCAPED_UNICODE) ?>)' title="Edit Siswa" class="p-1.5 text-slate-600 hover:text-teal-900 hover:bg-teal-50 rounded-md transition-colors cursor-pointer">
                      <i data-lucide="edit-3" class="w-4 h-4"></i>
                    </button>
                  <?php endif; ?>
                  <?php if ($isAdmin): ?>
                    <button type="button" onclick="deleteStudent('<?= e($s['id']) ?>', '<?= e($s['name']) ?>')" title="Hapus Siswa" class="p-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded-md transition-colors cursor-pointer">
                      <i data-lucide="trash-2" class="w-4 h-4"></i>
                    </button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          <tr id="stu-empty-row" class="<?= count($students) > 0 ? 'hidden' : '' ?>">
            <td colspan="9" class="py-12 text-center text-sm text-slate-500">Tidak ada siswa yang sesuai dengan filter pencarian.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
const STU_CLASSES = <?= json_encode($classes, JSON_UNESCAPED_UNICODE) ?>;
const STU_ALL = <?= json_encode($students, JSON_UNESCAPED_UNICODE) ?>;
const INITIAL_CLASS_FILTER = <?= json_encode($initialClassFilter, JSON_UNESCAPED_UNICODE) ?>;
const STU_LOCK_CLASS = <?= $isLockClass ? 'true' : 'false' ?>;
const STU_LOCKED_CLASS_ID = <?= json_encode($isLockClass ? $initialClassFilter : '', JSON_UNESCAPED_UNICODE) ?>;

function escOpt(s) {
  return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function populateStuClasses(preferredClassId = 'ALL') {
  const grade = document.getElementById('students-grade-filter').value;
  const clsSel = document.getElementById('students-class-filter');
  let classesInGrade = grade === 'ALL'
    ? STU_CLASSES
    : STU_CLASSES.filter((c) => (c.gradeLevel?.trim() || 'Lainnya') === grade);
  if (STU_LOCK_CLASS && STU_LOCKED_CLASS_ID) {
    classesInGrade = STU_CLASSES.filter((c) => c.id === STU_LOCKED_CLASS_ID);
  }
  const gradeIds = new Set(classesInGrade.map((c) => c.id));
  const gradeStuCnt = STU_ALL.filter((s) => gradeIds.has(s.classId)).length;
  const allLabel = grade === 'ALL'
    ? `Semua Kelas (${STU_ALL.length} siswa)`
    : `Semua Kelas ${grade} (${gradeStuCnt} siswa)`;

  let opts = (STU_LOCK_CLASS && STU_LOCKED_CLASS_ID) ? '' : `<option value="ALL">${escOpt(allLabel)}</option>`;
  classesInGrade.forEach((c) => {
    const cnt = STU_ALL.filter((s) => s.classId === c.id).length;
    opts += `<option value="${escOpt(c.id)}">${escOpt(c.name)} (${cnt} siswa)</option>`;
  });
  clsSel.innerHTML = opts;
  if (STU_LOCK_CLASS && STU_LOCKED_CLASS_ID) {
    clsSel.value = STU_LOCKED_CLASS_ID;
    clsSel.disabled = true;
  } else if (preferredClassId !== 'ALL' && classesInGrade.some((c) => c.id === preferredClassId)) {
    clsSel.value = preferredClassId;
    clsSel.disabled = false;
  } else {
    clsSel.value = 'ALL';
    clsSel.disabled = false;
  }
  filterStuTable();
}

function onStuGradeChange() {
  if (STU_LOCK_CLASS) return;
  populateStuClasses('ALL');
}

function filterStuTable() {
  const grade = document.getElementById('students-grade-filter').value;
  const clsId = document.getElementById('students-class-filter').value;
  const q = (document.getElementById('students-search-input').value || '').trim().toLowerCase();
  let visible = 0;
  document.querySelectorAll('#stu-tbody .stu-row').forEach((tr) => {
    const matchCls = clsId !== 'ALL' ? tr.dataset.classId === clsId : (grade === 'ALL' || tr.dataset.grade === grade);
    const matchQ = !q || (tr.dataset.search || '').includes(q);
    const show = matchCls && matchQ;
    tr.classList.toggle('hidden', !show);
    if (show) {
      visible++;
      const noEl = tr.querySelector('.stu-no');
      if (noEl) noEl.textContent = String(visible);
    }
  });
  document.getElementById('stu-shown-count').textContent = String(visible);
  document.getElementById('stu-empty-row').classList.toggle('hidden', visible > 0);
}

populateStuClasses(INITIAL_CLASS_FILTER);

function toggleStuConfirmDeleteAll(show) {
  const b = document.getElementById('stu-delete-all-banner');
  if (b) b.classList.toggle('hidden', !show);
}

function openStudentForm(item = null) {
  const form = document.getElementById('student-form');
  const activeFilterCls = document.getElementById('students-class-filter').value;
  document.getElementById('student-modal-title').textContent = item ? 'Ubah Data Siswa' : 'Tambah Siswa Baru';
  document.getElementById('stu-submit-btn').textContent = item ? 'Simpan Perubahan' : 'Simpan Siswa';
  document.getElementById('stu-id').value = item ? item.id : '';
  document.getElementById('stu-nis').value = item ? item.nis : '';
  document.getElementById('stu-nisn').value = item ? (item.nisn || '') : '';
  document.getElementById('stu-name').value = item ? item.name : '';
  document.getElementById('stu-class').value = (STU_LOCK_CLASS && STU_LOCKED_CLASS_ID)
    ? STU_LOCKED_CLASS_ID
    : (item ? item.classId : (activeFilterCls !== 'ALL' ? activeFilterCls : (STU_CLASSES[0]?.id || '')));
  document.getElementById('stu-gender').value = item ? item.gender : 'L';
  document.getElementById('stu-phone').value = item ? item.parentPhone : '';
  document.getElementById('stu-status').value = item ? item.status : 'Aktif';
  form.classList.remove('hidden');
  form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function closeStudentForm() {
  document.getElementById('student-form').classList.add('hidden');
}

function showStuNotice(msg, isWarn = false) {
  const box = document.getElementById('stu-import-notice');
  const txt = document.getElementById('stu-import-notice-text');
  box.className = 'rounded-xl border px-4 py-3 text-xs flex items-center justify-between gap-3 ' +
    (isWarn ? 'bg-amber-50 border-amber-200 text-amber-900' : 'bg-emerald-50 border-emerald-200 text-emerald-900');
  txt.textContent = msg;
  box.classList.remove('hidden');
}

document.getElementById('student-form').addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const id = document.getElementById('stu-id').value;
  try {
    await SKSD.post(id ? 'students_update' : 'students_create', {
      id,
      nis: document.getElementById('stu-nis').value.trim(),
      nisn: document.getElementById('stu-nisn').value.trim(),
      name: document.getElementById('stu-name').value.trim(),
      classId: document.getElementById('stu-class').value,
      gender: document.getElementById('stu-gender').value,
      parentPhone: document.getElementById('stu-phone').value.trim() || '-',
      status: document.getElementById('stu-status').value,
    });
    SKSD.toast(id ? 'Data siswa diperbarui.' : 'Siswa berhasil ditambahkan.', 'success');
    window.location.reload();
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menyimpan data siswa.', 'error');
  }
});

function deleteStudent(id, name) {
  SKSD.confirmModal({
    title: 'Hapus Data Siswa',
    message: `Hapus data siswa "${name}" beserta catatan absensi dan nilainya?`,
    confirmText: 'Hapus',
    danger: true,
    onConfirm: async () => {
      await SKSD.post('students_delete', { id });
      SKSD.toast('Data siswa dipindahkan ke arsip penghapusan.', 'success');
      window.location.reload();
    },
  });
}

async function confirmDeleteAllStudents() {
  try {
    await SKSD.post('students_delete_all');
    SKSD.toast('Semua data siswa berhasil dihapus.', 'success');
    window.location.reload();
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menghapus semua data siswa.', 'error');
  }
}

function downloadStuTemplate() {
  const clsSelVal = document.getElementById('students-class-filter').value;
  const defCls = (clsSelVal !== 'ALL' ? STU_CLASSES.find((c) => c.id === clsSelVal)?.name : STU_CLASSES[0]?.name) || 'X-A Merdeka';
  const rows = [
    ['NIS', 'NISN', 'Nama Lengkap Siswa', 'Kelas', 'L/P', 'No. Telepon Orang Tua / Wali', 'Status'],
    ['20261051', '0081234561', 'Ahmad Pratama', defCls, 'L', '0812-3344-5566', 'Aktif'],
    ['20261052', '0081234562', 'Nadia Putri Lestari', defCls, 'P', '0813-7788-9900', 'Aktif'],
  ];
  SKSD.exportExcelXlsx('template-data-siswa.xlsx', 'Template Data Siswa', rows[0], rows.slice(1), [14, 16, 28, 18, 8, 28, 12]);
}

async function importStuExcel(ev) {
  const file = ev.target.files?.[0];
  ev.target.value = '';
  if (!file) return;
  const lbl = document.getElementById('stu-import-label');
  if (lbl) lbl.textContent = 'Mengimpor...';
  try {
    const rows = await SKSD.readSpreadsheetRows(file);
    const norm = (v) => String(v ?? '').trim().toLowerCase().replace(/\s+/g, ' ');
    let headerIdx = -1, colNis = -1, colNisn = -1, colName = -1, colClass = -1, colGender = -1, colPhone = -1, colStatus = -1;
    for (let i = 0; i < Math.min(rows.length, 15); i++) {
      const h = rows[i].map(norm);
      const nisIdx = h.findIndex((x) => ['nis', 'no induk', 'no. induk', 'nis / nisn', 'nis/nisn'].includes(x));
      const nisnIdx = h.findIndex((x) => x === 'nisn');
      const rNis = nisIdx !== -1 ? nisIdx : nisnIdx;
      const nameIdx = h.findIndex((x) => ['nama', 'nama siswa', 'nama lengkap', 'nama lengkap siswa', 'nama peserta didik'].includes(x));
      if (rNis !== -1 && nameIdx !== -1) {
        headerIdx = i; colNis = rNis; colNisn = nisnIdx !== rNis ? nisnIdx : -1; colName = nameIdx;
        colClass = h.findIndex((x) => ['kelas', 'nama kelas', 'rombel'].includes(x));
        colGender = h.findIndex((x) => ['l/p', 'jk', 'jenis kelamin', 'gender', 'kelamin'].includes(x));
        colPhone = h.findIndex((x) => ['no. telepon orang tua / wali', 'kontak wali', 'kontak', 'no. telepon', 'no telepon', 'telepon', 'no hp', 'hp', 'wa'].includes(x));
        colStatus = h.findIndex((x) => x === 'status');
        break;
      }
    }
    if (headerIdx === -1) {
      showStuNotice('Header kolom tidak dikenali. Gunakan tombol Template Excel sebagai acuan.', true);
      return;
    }
    const classByName = new Map(STU_CLASSES.map((c) => [norm(c.name), c]));
    const activeFilter = document.getElementById('students-class-filter').value;
    const fallbackClsId = activeFilter !== 'ALL' ? activeFilter : (STU_CLASSES[0]?.id || '');
    const records = [];
    for (let i = headerIdx + 1; i < rows.length; i++) {
      const r = rows[i];
      const nis = String(r[colNis] ?? '').trim();
      const name = String(r[colName] ?? '').trim();
      if (!nis || !name) continue;
      const rawCls = colClass !== -1 ? norm(r[colClass]) : '';
      const clsId = rawCls ? (classByName.get(rawCls)?.id || '') : fallbackClsId;
      if (!clsId) continue;
      const gRaw = colGender !== -1 ? norm(r[colGender]) : '';
      const stRaw = colStatus !== -1 ? norm(r[colStatus]) : '';
      records.push({
        nis,
        nisn: colNisn !== -1 ? String(r[colNisn] ?? '').trim() : '',
        name,
        classId: clsId,
        gender: (gRaw === 'p' || gRaw.startsWith('perempuan') || gRaw === 'wanita') ? 'P' : 'L',
        parentPhone: (colPhone !== -1 ? String(r[colPhone] ?? '').trim() : '') || '-',
        status: stRaw === 'pindah' ? 'Pindah' : (stRaw === 'lulus' ? 'Lulus' : 'Aktif'),
      });
    }
    if (!records.length) {
      showStuNotice('Tidak ditemukan baris data siswa yang valid.', true);
      return;
    }
    const res = await SKSD.post('students_bulk', { records });
    SKSD.toast(`Berhasil mengimpor ${res.total || records.length} data siswa.`, 'success');
    window.location.reload();
  } catch (err) {
    showStuNotice(err.message || 'Gagal membaca file Excel/CSV.', true);
  } finally {
    if (lbl) lbl.textContent = 'Impor Excel';
  }
}
</script>
<?php
if ($role === 'guru' && !$isLockClass && count($state['academicYears'] ?? []) > 0) {
    require __DIR__ . '/../includes/promote_pull_modal.php';
}
?>
