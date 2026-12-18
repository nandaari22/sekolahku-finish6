<?php
declare(strict_types=1);

$classes = $state['classes'];
$students = $state['students'];
$activeAy = (string)($state['activeAcademicYear'] ?? '2026/2027');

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
usort($classes, static function (array $a, array $b) use ($getClassSortRank): int {
    $rankDiff = $getClassSortRank($a) <=> $getClassSortRank($b);
    if ($rankDiff !== 0) {
        return $rankDiff;
    }
    $nameDiff = strnatcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
    if ($nameDiff !== 0) {
        return $nameDiff;
    }
    return strnatcasecmp((string)($a['academicYear'] ?? ''), (string)($b['academicYear'] ?? ''));
});

$studentCounts = [];
foreach ($students as $s) {
    if (strcasecmp(trim((string)($s['status'] ?? '')), 'Aktif') === 0) {
        $cid = (string)($s['classId'] ?? '');
        $studentCounts[$cid] = ($studentCounts[$cid] ?? 0) + 1;
    }
}
?>
<div class="space-y-6">
  <!-- Header -->
  <div class="bg-gradient-to-r from-indigo-50/90 via-white to-violet-50/80 border border-indigo-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
    <div>
      <h2 class="text-xl font-bold text-slate-900">Data Kelas</h2>
      <p class="text-sm text-slate-600 mt-0.5">Kelola daftar rombongan belajar dan kapasitas ruang kelas.</p>
    </div>
    <?php if ($role === 'guru'): ?>
      <div class="flex flex-wrap items-center gap-2.5 pt-3.5 border-t border-indigo-200/60">
        <button type="button" onclick="downloadClassTemplate()" class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-indigo-900 bg-white hover:bg-indigo-50 border border-indigo-200 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer">
          <i data-lucide="download" class="w-4 h-4"></i>
          Template Excel
        </button>
        <label class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer">
          <i data-lucide="file-spreadsheet" class="w-4 h-4 text-emerald-700"></i>
          <span id="cls-import-label">Impor Excel</span>
          <input type="file" accept=".xlsx,.xls,.csv" onchange="importClassesExcel(event)" class="hidden">
        </label>
        <?php if (count($state['academicYears'] ?? []) > 0): ?>
          <button type="button" onclick="openPromotePullModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-amber-900 bg-amber-50 hover:bg-amber-100 border border-amber-300 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer">
            <i data-lucide="database-zap" class="w-4 h-4 text-amber-700"></i>
            Tarik Data
          </button>
        <?php endif; ?>
        <button type="button" onclick="openClassForm()" class="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 rounded-xl shadow-xs transition-all whitespace-nowrap shrink-0 cursor-pointer">
          <i data-lucide="plus" class="w-4 h-4"></i>
          Tambah Kelas
        </button>
        <?php if ($isAdmin): ?>
          <button type="button" onclick="toggleClsConfirmDeleteAll(true)" <?= count($classes) === 0 ? 'disabled' : '' ?> class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer">
            <i data-lucide="trash-2" class="w-4 h-4"></i>
            Hapus Semua
          </button>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>

  <div id="cls-import-notice" class="hidden rounded-xl border px-4 py-3 text-xs flex items-center justify-between gap-3">
    <span id="cls-import-notice-text" class="font-medium"></span>
    <button type="button" onclick="document.getElementById('cls-import-notice').classList.add('hidden')" class="p-1 hover:bg-black/5 rounded-md cursor-pointer shrink-0">
      <i data-lucide="x" class="w-3.5 h-3.5"></i>
    </button>
  </div>

  <?php if ($isAdmin): ?>
    <div id="cls-delete-all-banner" class="hidden bg-rose-50 border border-rose-200 rounded-2xl p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-xs">
      <div class="text-xs text-rose-900">
        <span class="font-bold">Konfirmasi Hapus Semua Data Kelas: </span>
        Seluruh <?= count($classes) ?> data kelas akan dihapus beserta data siswa, absensi, nilai, pelanggaran, dan rapor STS yang terhubung ke kelas tersebut.
      </div>
      <div class="flex items-center gap-2 shrink-0">
        <button type="button" onclick="toggleClsConfirmDeleteAll(false)" class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer">Batal</button>
        <button type="button" onclick="confirmDeleteAllClasses()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 rounded-lg cursor-pointer">
          <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Ya, Hapus Semua
        </button>
      </div>
    </div>
  <?php endif; ?>

  <!-- Inline Add / Edit Form -->
  <form id="class-form" class="hidden bg-white border border-indigo-200/80 rounded-2xl overflow-hidden shadow-xs">
    <div class="h-1 w-full bg-gradient-to-r from-indigo-500 to-violet-500"></div>
    <div class="p-6 space-y-4">
      <div class="flex items-center justify-between border-b border-slate-100 pb-3">
        <h3 id="class-modal-title" class="text-base font-semibold text-slate-900">Tambah Kelas Baru</h3>
        <button type="button" onclick="closeClassForm()" class="text-xs font-medium text-slate-500 hover:text-slate-800 cursor-pointer">Tutup</button>
      </div>
      <input type="hidden" id="cls-id">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Kelas</label>
          <input id="cls-name" type="text" required placeholder="Contoh: X-C Merdeka" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Tingkat</label>
          <select id="cls-grade" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-indigo-600">
            <option value="Kelas VII">Kelas VII</option>
            <option value="Kelas VIII">Kelas VIII</option>
            <option value="Kelas IX">Kelas IX</option>
            <option value="Kelas X" selected>Kelas X</option>
            <option value="Kelas XI">Kelas XI</option>
            <option value="Kelas XII">Kelas XII</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Tahun Ajaran</label>
          <input id="cls-ay" type="text" value="<?= e($activeAy) ?>" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-indigo-600">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Kapasitas Maksimal</label>
          <input id="cls-cap" type="number" min="1" max="60" value="32" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-indigo-600">
        </div>
      </div>
      <div class="flex items-center justify-end gap-3 pt-2">
        <button type="button" onclick="closeClassForm()" class="px-4 py-2 text-sm font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors cursor-pointer">Batal</button>
        <button type="submit" id="cls-submit-btn" class="px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 disabled:opacity-50 rounded-lg transition-colors cursor-pointer">Simpan Kelas</button>
      </div>
    </div>
  </form>

  <!-- Clean Data Table -->
  <div class="bg-white border border-indigo-100 rounded-2xl overflow-hidden shadow-xs">
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-indigo-100 bg-gradient-to-r from-indigo-50/90 to-violet-50/60 text-left text-xs font-semibold text-indigo-950">
            <th class="py-3.5 px-6">Nama Kelas</th>
            <th class="py-3.5 px-4">Tingkat</th>
            <th class="py-3.5 px-4">Tahun Ajaran</th>
            <th class="py-3.5 px-4 text-right">Jumlah Siswa</th>
            <th class="py-3.5 px-6 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($classes as $cls):
            $cnt = $studentCounts[$cls['id']] ?? 0;
            $cap = max(1, (int)($cls['capacity'] ?? 32));
            $fillPct = min(100, (int)round(($cnt / $cap) * 100));
            $fillWidthClass = $fillPct >= 95 ? 'w-full' : ($fillPct >= 75 ? 'w-3/4' : ($fillPct >= 50 ? 'w-1/2' : ($fillPct >= 25 ? 'w-1/4' : ($fillPct > 0 ? 'w-3' : 'w-0'))));
          ?>
            <tr class="hover:bg-indigo-50/35 transition-colors">
              <td class="py-4 px-6 font-semibold text-slate-900 whitespace-nowrap"><?= e($cls['name']) ?></td>
              <td class="py-4 px-4 text-violet-700 font-medium whitespace-nowrap"><?= e($cls['gradeLevel']) ?></td>
              <td class="py-4 px-4 font-mono tabular-nums text-slate-600"><?= e($cls['academicYear']) ?></td>
              <td class="py-4 px-4 text-right font-mono tabular-nums text-slate-900">
                <div class="inline-flex flex-col items-end gap-1">
                  <span><?= $cnt ?> / <?= $cap ?></span>
                  <span class="w-20 h-1.5 bg-slate-100 rounded-full overflow-hidden">
                    <span class="block h-full bg-gradient-to-r from-indigo-500 to-violet-500 rounded-full <?= $fillWidthClass ?>"></span>
                  </span>
                </div>
              </td>
              <td class="py-4 px-6 text-right">
                <div class="inline-flex items-center justify-end gap-2">
                  <a href="index.php?menu=siswa&classId=<?= e($cls['id']) ?>" title="Lihat Siswa" class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition-colors">
                    <i data-lucide="users" class="w-3.5 h-3.5"></i>
                    Siswa
                  </a>
                  <?php if ($role === 'guru'): ?>
                    <button type="button" onclick='openClassForm(<?= json_encode($cls, JSON_UNESCAPED_UNICODE) ?>)' title="Edit Kelas" class="p-1.5 text-slate-600 hover:text-indigo-900 hover:bg-indigo-50 rounded-md transition-colors cursor-pointer">
                      <i data-lucide="edit-3" class="w-4 h-4"></i>
                    </button>
                  <?php endif; ?>
                  <?php if ($isAdmin): ?>
                    <button type="button" onclick="deleteClass('<?= e($cls['id']) ?>', '<?= e($cls['name']) ?>')" title="Hapus Kelas" class="p-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded-md transition-colors cursor-pointer">
                      <i data-lucide="trash-2" class="w-4 h-4"></i>
                    </button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (count($classes) === 0): ?>
            <tr>
              <td colspan="5" class="py-12 text-center text-sm text-slate-500">
                Belum ada data kelas terdaftar. Klik "Tambah Kelas" untuk memulai.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
function toggleClsConfirmDeleteAll(show) {
  const b = document.getElementById('cls-delete-all-banner');
  if (b) b.classList.toggle('hidden', !show);
}

function openClassForm(item = null) {
  const form = document.getElementById('class-form');
  document.getElementById('class-modal-title').textContent = item ? 'Ubah Data Kelas' : 'Tambah Kelas Baru';
  document.getElementById('cls-submit-btn').textContent = item ? 'Simpan Perubahan' : 'Simpan Kelas';
  document.getElementById('cls-id').value = item ? item.id : '';
  document.getElementById('cls-name').value = item ? item.name : '';
  const gradeSel = document.getElementById('cls-grade');
  const nextGrade = item ? item.gradeLevel : 'Kelas X';
  if (!Array.from(gradeSel.options).some((o) => o.value === nextGrade)) {
    const opt = document.createElement('option');
    opt.value = nextGrade;
    opt.textContent = nextGrade;
    gradeSel.appendChild(opt);
  }
  gradeSel.value = nextGrade;
  document.getElementById('cls-ay').value = item ? item.academicYear : <?= json_encode($activeAy, JSON_UNESCAPED_UNICODE) ?>;
  document.getElementById('cls-cap').value = item ? item.capacity : 32;
  form.classList.remove('hidden');
  form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function closeClassForm() {
  document.getElementById('class-form').classList.add('hidden');
}

document.getElementById('class-form').addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const id = document.getElementById('cls-id').value;
  try {
    await SKSD.post(id ? 'classes_update' : 'classes_create', {
      id,
      name: document.getElementById('cls-name').value.trim(),
      gradeLevel: document.getElementById('cls-grade').value,
      academicYear: document.getElementById('cls-ay').value.trim(),
      homeroomTeacher: '',
      capacity: Number(document.getElementById('cls-cap').value) || 32,
    });
    SKSD.toast(id ? 'Data kelas diperbarui.' : 'Kelas baru berhasil disimpan.', 'success');
    window.location.reload();
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menyimpan kelas.', 'error');
  }
});

function deleteClass(id, name) {
  SKSD.confirmModal({
    title: 'Hapus Data Kelas',
    message: `Hapus kelas "${name}" beserta data siswa, absensi, dan nilainya?`,
    confirmText: 'Hapus',
    danger: true,
    onConfirm: async () => {
      await SKSD.post('classes_delete', { id });
      SKSD.toast('Kelas dipindahkan ke arsip penghapusan.', 'success');
      window.location.reload();
    },
  });
}

async function confirmDeleteAllClasses() {
  try {
    await SKSD.post('classes_delete_all');
    SKSD.toast('Semua data kelas berhasil dihapus.', 'success');
    window.location.reload();
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menghapus semua kelas.', 'error');
  }
}

function showClsNotice(msg, isWarn = false) {
  const box = document.getElementById('cls-import-notice');
  const txt = document.getElementById('cls-import-notice-text');
  if (!box || !txt) return;
  box.className = 'rounded-xl border px-4 py-3 text-xs flex items-center justify-between gap-3 ' +
    (isWarn ? 'bg-amber-50 border-amber-200 text-amber-900' : 'bg-emerald-50 border-emerald-200 text-emerald-900');
  txt.textContent = msg;
  box.classList.remove('hidden');
}

function normalizeClassGradeLevel(rawGrade, className) {
  const map = {
    '7': 'Kelas VII',
    vii: 'Kelas VII',
    '8': 'Kelas VIII',
    viii: 'Kelas VIII',
    '9': 'Kelas IX',
    ix: 'Kelas IX',
    '10': 'Kelas X',
    x: 'Kelas X',
    '11': 'Kelas XI',
    xi: 'Kelas XI',
    '12': 'Kelas XII',
    xii: 'Kelas XII',
  };
  const clean = String(rawGrade || '').trim();
  if (clean) {
    const m = clean.match(/^(?:kelas\s+)?(vii|viii|ix|x|xi|xii|7|8|9|10|11|12)$/i);
    if (m) return map[m[1].toLowerCase()] || clean;
    return clean;
  }
  const clsMatch = String(className || '').trim().match(/^(xii|xi|x|ix|viii|vii|12|11|10|9|8|7)\b/i);
  if (clsMatch) return map[clsMatch[1].toLowerCase()] || 'Kelas X';
  return 'Kelas X';
}

function downloadClassTemplate() {
  const headers = ['Nama Kelas', 'Tingkat', 'Tahun Ajaran', 'Kapasitas Maksimal'];
  const rows = [
    ['X-A Merdeka', 'Kelas X', '2026/2027', 32],
    ['X-B Merdeka', 'Kelas X', '2026/2027', 32],
    ['XI-A Merdeka', 'Kelas XI', '2026/2027', 34],
  ];
  SKSD.exportExcelXlsx('template-data-kelas.xlsx', 'Template Data Kelas', headers, rows, [20, 16, 16, 20]);
}

async function importClassesExcel(ev) {
  const file = ev.target.files?.[0];
  ev.target.value = '';
  if (!file) return;

  const ext = (file.name.split('.').pop() || '').toLowerCase();
  if (!['xlsx', 'xls', 'csv'].includes(ext)) {
    showClsNotice('Format file harus berupa Excel (.xlsx, .xls) atau CSV (.csv).', true);
    return;
  }
  if (file.size > 5 * 1024 * 1024) {
    showClsNotice('Ukuran file maksimal 5 MB.', true);
    return;
  }

  const lbl = document.getElementById('cls-import-label');
  if (lbl) lbl.textContent = 'Mengimpor...';
  try {
    const rows = await SKSD.readSpreadsheetRows(file);
    const norm = (v) => String(v ?? '').trim().toLowerCase().replace(/\s+/g, ' ');
    let headerIdx = -1, colName = -1, colGrade = -1, colYear = -1, colCap = -1, colHomeroom = -1;
    for (let i = 0; i < Math.min(rows.length, 15); i++) {
      if (!Array.isArray(rows[i])) continue;
      const h = rows[i].map(norm);
      const ni = h.findIndex((x) => [
        'nama kelas', 'kelas', 'rombongan belajar', 'rombel', 'nama rombel', 'kode kelas', 'nama',
      ].includes(x));
      if (ni !== -1) {
        headerIdx = i;
        colName = ni;
        colGrade = h.findIndex((x) => [
          'tingkat', 'jenjang', 'tingkatan', 'tingkat kelas', 'kelas tingkat', 'level', 'fase',
        ].includes(x));
        colYear = h.findIndex((x) => [
          'tahun ajaran', 'thn ajaran', 'tapel', 'ta', 'tahun', 'academic year', 'periode',
        ].includes(x));
        colCap = h.findIndex((x) => [
          'kapasitas maksimal', 'kapasitas', 'kuota', 'daya tampung', 'maksimal siswa', 'jumlah maksimal', 'max siswa', 'capacity',
        ].includes(x));
        colHomeroom = h.findIndex((x) => [
          'wali kelas', 'nama wali kelas', 'walikelas', 'homeroom teacher',
        ].includes(x));
        break;
      }
    }

    if (headerIdx === -1 || colName === -1) {
      showClsNotice('Header kolom tidak dikenali. Pastikan ada kolom "Nama Kelas". Gunakan tombol Template Excel sebagai acuan.', true);
      return;
    }

    const records = [];
    let skipped = 0;
    for (let i = headerIdx + 1; i < rows.length; i++) {
      const r = rows[i];
      if (!Array.isArray(r)) continue;
      const rawName = String(r[colName] ?? '').trim();
      if (!rawName) {
        if (r.some((c) => String(c ?? '').trim() !== '')) skipped++;
        continue;
      }
      const rawGrade = colGrade !== -1 ? String(r[colGrade] ?? '').trim() : '';
      const rawYear = colYear !== -1 ? String(r[colYear] ?? '').trim() : '';
      const rawCap = colCap !== -1 ? String(r[colCap] ?? '').trim() : '';
      const rawHomeroom = colHomeroom !== -1 ? String(r[colHomeroom] ?? '').trim() : '';
      const numCap = Number(rawCap.replace(/[^\d.-]/g, ''));
      const capacity = Number.isFinite(numCap) && numCap > 0 ? Math.min(60, Math.max(1, Math.round(numCap))) : 32;

      records.push({
        name: rawName,
        gradeLevel: normalizeClassGradeLevel(rawGrade, rawName),
        homeroomTeacher: rawHomeroom,
        academicYear: rawYear || '2026/2027',
        capacity,
      });
    }

    if (!records.length) {
      showClsNotice(`Tidak ditemukan baris data kelas yang valid pada file "${file.name}".`, true);
      return;
    }

    const res = await SKSD.post('classes_bulk', { records });
    SKSD.toast(
      `Berhasil mengimpor ${res.total || records.length} data kelas (${res.createdCount || 0} baru, ${res.updatedCount || 0} diperbarui${skipped > 0 ? `, ${skipped} baris dilewati` : ''}).`,
      'success'
    );
    window.location.reload();
  } catch (err) {
    showClsNotice(err.message || 'Gagal membaca file Excel. Pastikan format file .xlsx, .xls, atau .csv valid.', true);
  } finally {
    if (lbl) lbl.textContent = 'Impor Excel';
  }
}
</script>
<?php
if ($role === 'guru' && count($state['academicYears'] ?? []) > 0) {
    require __DIR__ . '/../includes/promote_pull_modal.php';
}
?>
