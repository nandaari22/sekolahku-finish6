<?php
declare(strict_types=1);

$teachers = $state['homeroomTeachers'];
$classes = $state['classes'];
$students = $state['students'];
$subjects = $state['subjects'];

$activeCount = count(array_filter($teachers, static fn (array $t): bool => ($t['status'] ?? 'Aktif') === 'Aktif'));
$assignedCount = count(array_filter($teachers, static fn (array $t): bool => !empty($t['classId'])));
$assignedClassIds = [];
foreach ($teachers as $t) {
    if (!empty($t['classId'])) {
        $assignedClassIds[$t['classId']] = true;
    }
}
$isStudentActive = static fn (array $s): bool => strcasecmp(trim((string)($s['status'] ?? '')), 'Aktif') === 0;
$mentoredStudentsCount = count(array_filter(
    $students,
    static fn (array $s): bool => $isStudentActive($s) && isset($assignedClassIds[(string)($s['classId'] ?? '')])
));

$getClassSortRank = static function (array $cls): int {
    $romanMap = [
        'I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'V' => 5, 'VI' => 6,
        'VII' => 7, 'VIII' => 8, 'IX' => 9, 'X' => 10, 'XI' => 11, 'XII' => 12,
    ];
    foreach ([(string)($cls['gradeLevel'] ?? ''), (string)($cls['name'] ?? '')] as $src) {
        $upper = strtoupper($src);
        if (preg_match('/\b(XII|XI|X|IX|VIII|VII|VI|V|IV|III|II|I)\b/', $upper, $m)) {
            if (isset($romanMap[$m[1]])) {
                return $romanMap[$m[1]];
            }
        }
        if (preg_match('/\d+/', $upper, $m)) {
            return (int)$m[0];
        }
    }
    return 999;
};
$compareClassSmallest = static function (array $a, array $b) use ($getClassSortRank): int {
    $rankDiff = $getClassSortRank($a) <=> $getClassSortRank($b);
    if ($rankDiff !== 0) {
        return $rankDiff;
    }
    $nameDiff = strnatcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
    if ($nameDiff !== 0) {
        return $nameDiff;
    }
    return strnatcasecmp((string)($a['gradeLevel'] ?? ''), (string)($b['gradeLevel'] ?? ''));
};

usort($classes, $compareClassSmallest);

$classMap = [];
foreach ($classes as $c) {
    $classMap[$c['id']] = $c;
}

usort($teachers, static function (array $a, array $b) use ($classMap, $compareClassSmallest): int {
    $clsA = $classMap[$a['classId'] ?? ''] ?? null;
    $clsB = $classMap[$b['classId'] ?? ''] ?? null;
    if ($clsA !== null && $clsB !== null) {
        $clsDiff = $compareClassSmallest($clsA, $clsB);
        if ($clsDiff !== 0) {
            return $clsDiff;
        }
    } elseif ($clsA !== null && $clsB === null) {
        return -1;
    } elseif ($clsA === null && $clsB !== null) {
        return 1;
    }
    return strnatcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
});

$studentCountByClass = [];
foreach ($students as $s) {
    if ($isStudentActive($s)) {
        $cid = (string)($s['classId'] ?? '');
        $studentCountByClass[$cid] = ($studentCountByClass[$cid] ?? 0) + 1;
    }
}
?>
<div class="space-y-6">
  <!-- Top Header -->
  <div class="bg-gradient-to-r from-cyan-50/90 via-white to-sky-50/80 border border-cyan-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
    <div class="border-b border-cyan-200/60 pb-4">
      <h2 class="text-xl font-bold text-slate-900">Data Wali Kelas</h2>
      <p class="text-sm text-slate-600 mt-1">
        Kelola profil wali kelas, mata pelajaran ampu, kontak resmi, serta penugasan kelas binaan yang terhubung langsung ke Data Kelas.
      </p>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap items-center gap-2.5">
        <div class="inline-flex items-center gap-1 p-1 bg-white/85 border border-cyan-200/70 rounded-xl shadow-xs">
          <button type="button" data-status="ALL" onclick="setWkStatusFilter('ALL')" class="wk-status-btn px-3 py-1.5 text-xs font-semibold rounded-lg transition-all whitespace-nowrap cursor-pointer bg-gradient-to-r from-cyan-600 to-blue-600 text-white shadow-sm">
            Semua (<?= count($teachers) ?>)
          </button>
          <button type="button" data-status="Aktif" onclick="setWkStatusFilter('Aktif')" class="wk-status-btn px-3 py-1.5 text-xs font-semibold rounded-lg transition-all whitespace-nowrap cursor-pointer text-slate-600 hover:text-cyan-800 hover:bg-cyan-50/70">
            Aktif
          </button>
          <button type="button" data-status="Nonaktif" onclick="setWkStatusFilter('Nonaktif')" class="wk-status-btn px-3 py-1.5 text-xs font-semibold rounded-lg transition-all whitespace-nowrap cursor-pointer text-slate-600 hover:text-cyan-800 hover:bg-cyan-50/70">
            Nonaktif
          </button>
        </div>

        <div class="relative w-64">
          <i data-lucide="search" class="w-3.5 h-3.5 text-cyan-600 absolute left-3 top-1/2 -translate-y-1/2"></i>
          <input
            id="wk-search"
            type="text"
            oninput="filterWkTable()"
            placeholder="Cari nama, NIP, mapel, atau kelas..."
            class="w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-cyan-500"
          >
        </div>
      </div>

      <?php if ($role === 'guru'): ?>
        <div class="flex flex-wrap items-center gap-2">
          <button type="button" onclick="downloadWkTemplate()" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-cyan-900 bg-white hover:bg-cyan-50 border border-cyan-200 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer">
            <i data-lucide="download" class="w-3.5 h-3.5"></i>
            Template Excel
          </button>
          <label class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer">
            <i data-lucide="file-spreadsheet" class="w-4 h-4 text-emerald-700"></i>
            <span id="wk-import-label">Impor Excel</span>
            <input type="file" accept=".xlsx,.xls,.csv" onchange="importWkExcel(event)" class="hidden">
          </label>
          <button type="button" onclick="openTeacherForm()" class="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-cyan-600 to-blue-600 hover:from-cyan-700 hover:to-blue-700 rounded-xl shadow-xs transition-all whitespace-nowrap shrink-0 cursor-pointer">
            <i data-lucide="plus" class="w-4 h-4"></i>
            Tambah Wali Kelas
          </button>
          <?php if ($isAdmin): ?>
            <button type="button" onclick="toggleWkConfirmDeleteAll(true)" <?= count($teachers) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer">
              <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
              Hapus Semua
            </button>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Inline Delete All Confirmation -->
  <div id="wk-delete-all-banner" class="hidden bg-rose-50 border border-rose-200 rounded-2xl p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-xs">
    <div class="text-xs text-rose-900">
      <span class="font-bold">Konfirmasi Hapus Semua Data Wali Kelas: </span>
      Seluruh <?= count($teachers) ?> data wali kelas akan dihapus dan penugasan wali kelas pada setiap kelas akan dikosongkan.
    </div>
    <div class="flex items-center gap-2 shrink-0">
      <button type="button" onclick="toggleWkConfirmDeleteAll(false)" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer">Batal</button>
      <button type="button" onclick="confirmDeleteAllTeachers()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 rounded-lg cursor-pointer">
        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Ya, Hapus Semua
      </button>
    </div>
  </div>

  <!-- Import Notice -->
  <div id="wk-import-notice" class="hidden rounded-xl border px-4 py-3 text-xs flex items-center justify-between gap-3">
    <span id="wk-import-notice-text" class="font-medium"></span>
    <button type="button" onclick="document.getElementById('wk-import-notice').classList.add('hidden')" class="p-1 hover:bg-black/5 rounded-md cursor-pointer shrink-0">
      <i data-lucide="x" class="w-3.5 h-3.5"></i>
    </button>
  </div>

  <!-- 3-Column Summary Strip -->
  <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
    <div class="bg-gradient-to-br from-cyan-50/90 via-white to-sky-50/60 border border-cyan-200/80 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1.5 bg-gradient-to-r from-cyan-500 to-blue-500"></div>
      <div class="px-5 py-4">
        <div class="text-xs font-semibold text-cyan-800">Wali Kelas Aktif</div>
        <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $activeCount ?></div>
      </div>
    </div>
    <div class="bg-gradient-to-br from-emerald-50/90 via-white to-teal-50/60 border border-emerald-200/80 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1.5 bg-gradient-to-r from-emerald-500 to-teal-500"></div>
      <div class="px-5 py-4">
        <div class="text-xs font-semibold text-emerald-800">Memegang Kelas Binaan</div>
        <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $assignedCount ?></div>
      </div>
    </div>
    <div class="bg-gradient-to-br from-indigo-50/90 via-white to-violet-50/60 border border-indigo-200/80 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1.5 bg-gradient-to-r from-indigo-500 to-violet-500"></div>
      <div class="px-5 py-4">
        <div class="text-xs font-semibold text-indigo-800">Total Siswa Binaan</div>
        <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $mentoredStudentsCount ?></div>
      </div>
    </div>
  </div>

  <!-- Add / Edit Form -->
  <form id="teacher-form" class="hidden bg-white border border-cyan-200/80 rounded-2xl overflow-hidden shadow-xs">
    <div class="h-1.5 w-full bg-gradient-to-r from-cyan-500 to-blue-500"></div>
    <div class="p-6 space-y-4">
      <div class="flex items-center justify-between border-b border-slate-100 pb-3">
        <h3 id="teacher-modal-title" class="text-base font-semibold text-slate-900">Tambah Wali Kelas Baru</h3>
        <button type="button" onclick="closeTeacherForm()" class="text-xs font-medium text-slate-500 hover:text-slate-800 cursor-pointer">Tutup</button>
      </div>
      <input type="hidden" id="wk-id">
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">NIP / NUPTK</label>
          <input id="wk-nip" type="text" placeholder="Contoh: 198506122010011005" class="w-full px-3 py-2 text-sm font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-600">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Lengkap &amp; Gelar</label>
          <input id="wk-name" type="text" required placeholder="Contoh: Siti Aminah, S.Pd." class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-600">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Mata Pelajaran Ampu</label>
          <input id="wk-subject" type="text" list="wk-sub-list" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-600">
          <datalist id="wk-sub-list">
            <?php foreach ($subjects as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?>
          </datalist>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">No. Telepon / WhatsApp</label>
          <input id="wk-phone" type="text" placeholder="0812-xxxx-xxxx" class="w-full px-3 py-2 text-sm font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-600">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Email Sekolah</label>
          <input id="wk-email" type="email" placeholder="nama@sekolahku.sch.id" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-600">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Kelas Binaan</label>
          <select id="wk-class" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-cyan-600">
            <option value="">Belum Ditugaskan</option>
            <?php foreach ($classes as $c): ?>
              <option value="<?= e($c['id']) ?>"><?= e($c['name']) ?> (<?= e($c['gradeLevel']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Status Tugas</label>
          <select id="wk-status" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-cyan-600">
            <option value="Aktif">Aktif</option>
            <option value="Nonaktif">Nonaktif</option>
          </select>
        </div>
      </div>
      <div class="flex items-center justify-end gap-3 pt-2">
        <button type="button" onclick="closeTeacherForm()" class="px-4 py-2 text-sm font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors cursor-pointer">Batal</button>
        <button type="submit" id="wk-submit-btn" class="px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-cyan-600 to-blue-600 hover:from-cyan-700 hover:to-blue-700 disabled:opacity-50 rounded-lg transition-colors cursor-pointer">Simpan Wali Kelas</button>
      </div>
    </div>
  </form>

  <!-- Wali Kelas Data Table -->
  <div class="bg-white border border-cyan-100 rounded-2xl overflow-hidden shadow-xs">
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-cyan-100 bg-gradient-to-r from-cyan-50/90 to-sky-50/60 text-left text-xs font-semibold text-cyan-950">
            <th class="py-3.5 px-6">NIP</th>
            <th class="py-3.5 px-4">Nama Wali Kelas &amp; Mapel</th>
            <th class="py-3.5 px-4">Kelas Binaan</th>
            <th class="py-3.5 px-4">Kontak</th>
            <th class="py-3.5 px-4">Status</th>
            <th class="py-3.5 px-6 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody id="wk-tbody" class="divide-y divide-slate-100">
          <?php foreach ($teachers as $t):
            $cls = $classMap[$t['classId'] ?? ''] ?? null;
            $stuCnt = $cls ? ($studentCountByClass[$cls['id']] ?? 0) : 0;
            $searchBlob = strtolower(($t['name'] ?? '') . ' ' . ($t['nip'] ?? '') . ' ' . ($t['subjectSpecialty'] ?? '') . ' ' . ($cls['name'] ?? ''));
          ?>
            <tr class="wk-row hover:bg-cyan-50/35 transition-colors" data-status="<?= e($t['status'] ?? 'Aktif') ?>" data-search="<?= e($searchBlob) ?>">
              <td class="py-4 px-6 font-mono tabular-nums text-xs text-slate-600 whitespace-nowrap"><?= e($t['nip']) ?></td>
              <td class="py-4 px-4">
                <div class="font-semibold text-slate-900"><?= e($t['name']) ?></div>
                <div class="text-xs text-cyan-700 font-medium mt-0.5">Mapel: <?= e($t['subjectSpecialty']) ?></div>
              </td>
              <td class="py-4 px-4 whitespace-nowrap">
                <?php if ($cls): ?>
                  <div>
                    <div class="font-semibold text-indigo-900"><?= e($cls['name']) ?></div>
                    <div class="text-xs font-mono tabular-nums text-slate-500"><?= $stuCnt ?> siswa aktif</div>
                  </div>
                <?php else: ?>
                  <span class="text-xs text-slate-400">Belum ditugaskan</span>
                <?php endif; ?>
              </td>
              <td class="py-4 px-4 text-xs text-slate-600">
                <div class="flex items-center gap-1.5 font-mono">
                  <i data-lucide="phone" class="w-3.5 h-3.5 text-cyan-600 shrink-0"></i>
                  <span><?= e($t['phone']) ?></span>
                </div>
                <?php if (!empty($t['email']) && $t['email'] !== '-'): ?>
                  <div class="flex items-center gap-1.5 mt-0.5 text-slate-500">
                    <i data-lucide="mail" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                    <span><?= e($t['email']) ?></span>
                  </div>
                <?php endif; ?>
              </td>
              <td class="py-4 px-4 whitespace-nowrap">
                <span class="text-xs font-semibold <?= ($t['status'] ?? '') === 'Aktif' ? 'text-emerald-700' : 'text-slate-500' ?>">
                  <?= e($t['status']) ?>
                </span>
              </td>
              <td class="py-4 px-6 text-right whitespace-nowrap">
                <div class="inline-flex items-center justify-end gap-2">
                  <?php if ($cls): ?>
                    <a href="index.php?menu=siswa&classId=<?= e($cls['id']) ?>" title="Lihat Siswa Binaan" class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-cyan-800 bg-cyan-50 hover:bg-cyan-100 rounded-lg transition-colors">
                      <i data-lucide="users" class="w-3.5 h-3.5"></i>
                      Siswa
                    </a>
                  <?php endif; ?>
                  <?php if ($role === 'guru'): ?>
                    <button type="button" onclick='openTeacherForm(<?= json_encode($t, JSON_UNESCAPED_UNICODE) ?>)' title="Edit Wali Kelas" class="p-1.5 text-slate-600 hover:text-cyan-900 hover:bg-cyan-50 rounded-md transition-colors cursor-pointer">
                      <i data-lucide="edit-3" class="w-4 h-4"></i>
                    </button>
                  <?php endif; ?>
                  <?php if ($isAdmin): ?>
                    <button type="button" onclick="deleteTeacher('<?= e($t['id']) ?>', '<?= e($t['name']) ?>')" title="Hapus Wali Kelas" class="p-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded-md transition-colors cursor-pointer">
                      <i data-lucide="trash-2" class="w-4 h-4"></i>
                    </button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          <tr id="wk-empty-row" class="<?= count($teachers) > 0 ? 'hidden' : '' ?>">
            <td colspan="6" class="py-12 text-center text-sm text-slate-500">Belum ada data wali kelas yang sesuai dengan filter.</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
const WK_CLASSES = <?= json_encode($classes, JSON_UNESCAPED_UNICODE) ?>;
const WK_SUBJECTS = <?= json_encode($subjects, JSON_UNESCAPED_UNICODE) ?>;
let wkStatusFilter = 'ALL';

function setWkStatusFilter(status) {
  wkStatusFilter = status;
  document.querySelectorAll('.wk-status-btn').forEach((btn) => {
    const active = btn.dataset.status === status;
    btn.className = 'wk-status-btn px-3 py-1.5 text-xs font-semibold rounded-lg transition-all whitespace-nowrap cursor-pointer ' +
      (active ? 'bg-gradient-to-r from-cyan-600 to-blue-600 text-white shadow-sm' : 'text-slate-600 hover:text-cyan-800 hover:bg-cyan-50/70');
  });
  filterWkTable();
}

function filterWkTable() {
  const q = (document.getElementById('wk-search')?.value || '').trim().toLowerCase();
  let visible = 0;
  document.querySelectorAll('#wk-tbody .wk-row').forEach((tr) => {
    const stOk = wkStatusFilter === 'ALL' || tr.dataset.status === wkStatusFilter;
    const qOk = !q || (tr.dataset.search || '').includes(q);
    const show = stOk && qOk;
    tr.classList.toggle('hidden', !show);
    if (show) visible++;
  });
  const emptyRow = document.getElementById('wk-empty-row');
  if (emptyRow) emptyRow.classList.toggle('hidden', visible > 0);
}

function openTeacherForm(item = null) {
  const form = document.getElementById('teacher-form');
  document.getElementById('teacher-modal-title').textContent = item ? 'Ubah Data Wali Kelas' : 'Tambah Wali Kelas Baru';
  document.getElementById('wk-submit-btn').textContent = item ? 'Simpan Perubahan' : 'Simpan Wali Kelas';
  document.getElementById('wk-id').value = item ? item.id : '';
  document.getElementById('wk-nip').value = item ? item.nip : '';
  document.getElementById('wk-name').value = item ? item.name : '';
  document.getElementById('wk-subject').value = item ? item.subjectSpecialty : (WK_SUBJECTS[0] || 'Matematika');
  document.getElementById('wk-class').value = item ? (item.classId || '') : '';
  document.getElementById('wk-phone').value = item ? item.phone : '';
  document.getElementById('wk-email').value = item ? item.email : '';
  document.getElementById('wk-status').value = item ? item.status : 'Aktif';
  form.classList.remove('hidden');
  form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function closeTeacherForm() {
  document.getElementById('teacher-form').classList.add('hidden');
}

function showWkNotice(msg, isWarn = false) {
  const box = document.getElementById('wk-import-notice');
  const txt = document.getElementById('wk-import-notice-text');
  box.className = 'rounded-xl border px-4 py-3 text-xs flex items-center justify-between gap-3 ' +
    (isWarn ? 'bg-amber-50 border-amber-200 text-amber-900' : 'bg-emerald-50 border-emerald-200 text-emerald-900');
  txt.textContent = msg;
  box.classList.remove('hidden');
}

function toggleWkConfirmDeleteAll(show) {
  document.getElementById('wk-delete-all-banner').classList.toggle('hidden', !show);
}

document.getElementById('teacher-form').addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const id = document.getElementById('wk-id').value;
  const payload = {
    id,
    nip: document.getElementById('wk-nip').value.trim() || '-',
    name: document.getElementById('wk-name').value.trim(),
    subjectSpecialty: document.getElementById('wk-subject').value.trim() || 'Umum',
    classId: document.getElementById('wk-class').value,
    phone: document.getElementById('wk-phone').value.trim() || '-',
    email: document.getElementById('wk-email').value.trim() || '-',
    status: document.getElementById('wk-status').value,
  };
  try {
    await SKSD.post(id ? 'homeroom_update' : 'homeroom_create', payload);
    SKSD.toast(id ? 'Data wali kelas diperbarui.' : 'Wali kelas berhasil ditambahkan.', 'success');
    window.location.reload();
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menyimpan data wali kelas.', 'error');
  }
});

function deleteTeacher(id, name) {
  SKSD.confirmModal({
    title: 'Hapus Wali Kelas',
    message: `Hapus data wali kelas "${name}"?`,
    confirmText: 'Hapus',
    danger: true,
    onConfirm: async () => {
      await SKSD.post('homeroom_delete', { id });
      SKSD.toast('Data wali kelas dipindahkan ke arsip penghapusan.', 'success');
      window.location.reload();
    },
  });
}

async function confirmDeleteAllTeachers() {
  try {
    await SKSD.post('homeroom_delete_all');
    SKSD.toast('Semua data wali kelas dihapus.', 'success');
    window.location.reload();
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menghapus semua data wali kelas.', 'error');
  }
}

function downloadWkTemplate() {
  const c1 = WK_CLASSES[0]?.name || 'X-A Merdeka';
  const c2 = WK_CLASSES[1]?.name || 'X-B Merdeka';
  const rows = [
    ['NIP / NUPTK', 'Nama Lengkap & Gelar', 'Mata Pelajaran Ampu', 'No. Telepon / WhatsApp', 'Email Sekolah', 'Kelas Binaan', 'Status'],
    ['198506122010011005', 'Siti Aminah, S.Pd.', WK_SUBJECTS[0] || 'Matematika', '0812-3456-7890', 'siti.aminah@sekolahku.sch.id', c1, 'Aktif'],
    ['198809142014021003', 'Hendra Wijaya, M.Pd.', WK_SUBJECTS[1] || 'Bahasa Indonesia', '0813-9876-5432', 'hendra.wijaya@sekolahku.sch.id', c2, 'Aktif'],
  ];
  SKSD.exportExcelXlsx('template-wali-kelas.xlsx', 'Template Wali Kelas', rows[0], rows.slice(1), [22, 28, 22, 22, 28, 18, 12]);
}

async function importWkExcel(ev) {
  const file = ev.target.files?.[0];
  ev.target.value = '';
  if (!file) return;
  const lbl = document.getElementById('wk-import-label');
  if (lbl) lbl.textContent = 'Mengimpor...';
  try {
    const rows = await SKSD.readSpreadsheetRows(file);
    const norm = (v) => String(v ?? '').trim().toLowerCase().replace(/\s+/g, ' ');
    let headerIdx = -1, colNip = -1, colName = -1, colSubject = -1, colPhone = -1, colEmail = -1, colClass = -1, colStatus = -1;
    for (let i = 0; i < Math.min(rows.length, 15); i++) {
      const h = rows[i].map(norm);
      const ni = h.findIndex((x) => ['nama', 'nama lengkap', 'nama lengkap & gelar', 'nama wali kelas', 'wali kelas', 'nama guru'].includes(x));
      if (ni !== -1) {
        headerIdx = i; colName = ni;
        colNip = h.findIndex((x) => ['nip', 'nip / nuptk', 'nip/nuptk', 'nuptk'].includes(x));
        colSubject = h.findIndex((x) => ['mapel', 'mata pelajaran', 'mata pelajaran ampu', 'bidang studi'].includes(x));
        colPhone = h.findIndex((x) => ['no. telepon / whatsapp', 'no telepon', 'no. telepon', 'telepon', 'no hp', 'hp', 'whatsapp', 'kontak'].includes(x));
        colEmail = h.findIndex((x) => ['email', 'email sekolah', 'surel'].includes(x));
        colClass = h.findIndex((x) => ['kelas', 'kelas binaan', 'rombel', 'nama kelas'].includes(x));
        colStatus = h.findIndex((x) => ['status', 'status tugas'].includes(x));
        break;
      }
    }
    if (headerIdx === -1) {
      showWkNotice('Header kolom tidak dikenali. Gunakan tombol Template Excel sebagai acuan.', true);
      return;
    }
    const classByName = new Map(WK_CLASSES.map((c) => [norm(c.name), c]));
    const records = [];
    for (let i = headerIdx + 1; i < rows.length; i++) {
      const r = rows[i];
      const name = String(r[colName] ?? '').trim();
      if (!name) continue;
      const clsMatch = colClass !== -1 ? classByName.get(norm(r[colClass])) : null;
      const stRaw = colStatus !== -1 ? norm(r[colStatus]) : '';
      records.push({
        nip: (colNip !== -1 ? String(r[colNip] ?? '').trim() : '') || '-',
        name,
        subjectSpecialty: (colSubject !== -1 ? String(r[colSubject] ?? '').trim() : '') || WK_SUBJECTS[0] || 'Umum',
        phone: (colPhone !== -1 ? String(r[colPhone] ?? '').trim() : '') || '-',
        email: (colEmail !== -1 ? String(r[colEmail] ?? '').trim() : '') || '-',
        classId: clsMatch?.id || '',
        status: (stRaw === 'nonaktif' || stRaw === 'tidak aktif') ? 'Nonaktif' : 'Aktif',
      });
    }
    if (!records.length) {
      showWkNotice('Tidak ditemukan baris data wali kelas yang valid.', true);
      return;
    }
    const res = await SKSD.post('homeroom_bulk', { records });
    SKSD.toast(`Berhasil mengimpor ${res.total || records.length} data wali kelas.`, 'success');
    window.location.reload();
  } catch (err) {
    showWkNotice(err.message || 'Gagal membaca file Excel/CSV.', true);
  } finally {
    if (lbl) lbl.textContent = 'Impor Excel';
  }
}
</script>
