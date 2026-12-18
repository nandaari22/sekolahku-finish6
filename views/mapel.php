<?php
declare(strict_types=1);

$subjectItems = $state['subjectItems'];
$totalWeeklyHours = array_sum(array_map(static fn (array $s): int => (int)($s['hoursPerWeek'] ?? 0), $subjectItems));
?>
<div class="space-y-6">
  <!-- Top Header -->
  <div class="bg-gradient-to-r from-sky-50/90 via-white to-indigo-50/80 border border-sky-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
    <div class="border-b border-sky-200/60 pb-4">
      <h2 class="text-xl font-bold text-slate-900">Data Mata Pelajaran</h2>
      <p class="text-sm text-slate-600 mt-1">
        Kelola daftar mata pelajaran, standar KKTP, jam pelajaran mingguan, serta guru pengampu yang terhubung ke Penilaian Guru dan Raport-STS.
      </p>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="relative w-full sm:w-72">
        <i data-lucide="search" class="w-3.5 h-3.5 text-sky-600 absolute left-3 top-1/2 -translate-y-1/2"></i>
        <input id="mapel-search" type="text" oninput="filterMapelTable()" placeholder="Cari kode, nama mapel, atau guru..." class="w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-sky-500">
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <a href="index.php?menu=penilaian-input" class="px-3.5 py-2 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl transition-colors whitespace-nowrap">
          Ke Penilaian Guru →
        </a>
        <?php if ($role === 'guru'): ?>
          <button type="button" onclick="openSubjectForm()" class="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-sky-600 to-indigo-600 hover:from-sky-700 hover:to-indigo-700 rounded-xl shadow-xs transition-all whitespace-nowrap shrink-0 cursor-pointer">
            <i data-lucide="plus" class="w-4 h-4"></i>
            Tambah Mata Pelajaran
          </button>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- 2-Column Summary Strip -->
  <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <div class="bg-gradient-to-br from-sky-50/90 via-white to-blue-50/60 border border-sky-200/80 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1.5 bg-gradient-to-r from-sky-500 to-blue-500"></div>
      <div class="px-5 py-4">
        <div class="text-xs font-semibold text-sky-800">Total Mata Pelajaran</div>
        <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= count($subjectItems) ?></div>
      </div>
    </div>
    <div class="bg-gradient-to-br from-indigo-50/90 via-white to-violet-50/60 border border-indigo-200/80 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1.5 bg-gradient-to-r from-indigo-500 to-violet-500"></div>
      <div class="px-5 py-4">
        <div class="text-xs font-semibold text-indigo-800">Total Beban JP / Minggu</div>
        <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $totalWeeklyHours ?> JP</div>
      </div>
    </div>
  </div>

  <!-- Inline Add / Edit Form -->
  <form id="subject-form" class="hidden bg-white border border-sky-200/80 rounded-2xl overflow-hidden shadow-xs">
    <div class="h-1.5 w-full bg-gradient-to-r from-sky-500 to-indigo-500"></div>
    <div class="p-6 space-y-4">
      <div class="flex items-center justify-between border-b border-slate-100 pb-3">
        <div class="flex items-center gap-2.5">
          <span class="p-2 rounded-lg bg-sky-100 text-sky-700">
            <i data-lucide="book-marked" class="w-4 h-4"></i>
          </span>
          <h3 id="subject-modal-title" class="text-base font-semibold text-slate-900">Tambah Mata Pelajaran Baru</h3>
        </div>
        <button type="button" onclick="closeSubjectForm()" class="text-xs font-medium text-slate-500 hover:text-slate-800 cursor-pointer">Tutup</button>
      </div>
      <input type="hidden" id="sub-id">
      <input type="hidden" id="sub-group" value="Umum">
      <input type="hidden" id="sub-status" value="Aktif">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-4">
        <div class="lg:col-span-3">
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Kode Mapel</label>
          <input id="sub-code" type="text" required placeholder="Contoh: FIS-06" class="w-full px-3 py-2 text-sm font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-sky-600">
        </div>
        <div class="lg:col-span-9">
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Mata Pelajaran</label>
          <input id="sub-name" type="text" required placeholder="Contoh: Sejarah Indonesia" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-sky-600">
        </div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-4">
        <div class="lg:col-span-6">
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Guru Pengampu Utama</label>
          <input id="sub-teacher" type="text" placeholder="Nama lengkap &amp; gelar guru" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-sky-600">
        </div>
        <div class="lg:col-span-3">
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Standar KKTP / KKM</label>
          <input id="sub-kkm" type="number" min="0" max="100" required value="75" class="w-full px-3 py-2 text-sm font-mono tabular-nums border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-sky-600">
        </div>
        <div class="lg:col-span-3">
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Jam Pelajaran / Minggu</label>
          <input id="sub-jp" type="number" min="1" max="20" required value="3" class="w-full px-3 py-2 text-sm font-mono tabular-nums border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-sky-600">
        </div>
      </div>
      <div class="flex items-center justify-end gap-3 pt-2">
        <button type="button" onclick="closeSubjectForm()" class="px-4 py-2 text-sm font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors cursor-pointer">Batal</button>
        <button type="submit" id="sub-submit-btn" class="px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-sky-600 to-indigo-600 hover:from-sky-700 hover:to-indigo-700 disabled:opacity-50 rounded-lg transition-colors cursor-pointer">Simpan Mata Pelajaran</button>
      </div>
    </div>
  </form>

  <!-- Data Table -->
  <div class="bg-white border border-sky-100 rounded-2xl overflow-hidden shadow-xs">
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-sky-100 bg-gradient-to-r from-sky-50/90 to-indigo-50/60 text-left text-xs font-semibold text-sky-950">
            <th class="py-3.5 px-6 w-28">Kode</th>
            <th class="py-3.5 px-4">Mata Pelajaran</th>
            <th class="py-3.5 px-4">Guru Pengampu</th>
            <th class="py-3.5 px-4 text-right">KKTP</th>
            <th class="py-3.5 px-4 text-right">JP / Minggu</th>
            <?php if ($role === 'guru'): ?><th class="py-3.5 px-6 text-right">Aksi</th><?php endif; ?>
          </tr>
        </thead>
        <tbody id="mapel-tbody" class="divide-y divide-slate-100">
          <?php foreach ($subjectItems as $sub):
            $blob = strtolower(($sub['code'] ?? '') . ' ' . ($sub['name'] ?? '') . ' ' . ($sub['teacherName'] ?? ''));
          ?>
            <tr class="mapel-row hover:bg-sky-50/35 transition-colors" data-search="<?= e($blob) ?>">
              <td class="py-4 px-6 font-mono tabular-nums text-xs font-semibold text-sky-800 whitespace-nowrap"><?= e($sub['code']) ?></td>
              <td class="py-4 px-4 font-semibold text-slate-900 whitespace-nowrap"><?= e($sub['name']) ?></td>
              <td class="py-4 px-4 text-slate-700"><?= e($sub['teacherName']) ?></td>
              <td class="py-4 px-4 text-right font-mono tabular-nums font-semibold text-slate-900"><?= (int)$sub['kkm'] ?></td>
              <td class="py-4 px-4 text-right font-mono tabular-nums text-slate-700 whitespace-nowrap"><?= (int)$sub['hoursPerWeek'] ?> JP</td>
              <?php if ($role === 'guru'): ?>
                <td class="py-4 px-6 text-right whitespace-nowrap">
                  <div class="inline-flex items-center justify-end gap-1.5">
                    <button type="button" onclick='openSubjectForm(<?= json_encode($sub, JSON_UNESCAPED_UNICODE) ?>)' title="Edit Mata Pelajaran" class="p-1.5 text-slate-600 hover:text-sky-900 hover:bg-sky-50 rounded-md transition-colors cursor-pointer">
                      <i data-lucide="edit-3" class="w-4 h-4"></i>
                    </button>
                    <?php if ($isAdmin): ?>
                      <button type="button" onclick="deleteSubject('<?= e($sub['id']) ?>', '<?= e($sub['name']) ?>')" title="Hapus Mata Pelajaran" class="p-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded-md transition-colors cursor-pointer">
                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                      </button>
                    <?php endif; ?>
                  </div>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
          <tr id="mapel-empty-row" class="<?= count($subjectItems) > 0 ? 'hidden' : '' ?>">
            <td colspan="<?= $role === 'guru' ? 6 : 5 ?>" class="py-12 text-center text-sm text-slate-500">
              Belum ada mata pelajaran yang sesuai dengan filter.
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
const MAPEL_COUNT = <?= count($subjectItems) ?>;

function filterMapelTable() {
  const q = (document.getElementById('mapel-search').value || '').trim().toLowerCase();
  let visible = 0;
  document.querySelectorAll('#mapel-tbody .mapel-row').forEach((tr) => {
    const show = !q || (tr.dataset.search || '').includes(q);
    tr.classList.toggle('hidden', !show);
    if (show) visible++;
  });
  document.getElementById('mapel-empty-row').classList.toggle('hidden', visible > 0);
}

function openSubjectForm(item = null) {
  const form = document.getElementById('subject-form');
  document.getElementById('subject-modal-title').textContent = item ? 'Ubah Mata Pelajaran' : 'Tambah Mata Pelajaran Baru';
  document.getElementById('sub-submit-btn').textContent = item ? 'Simpan Perubahan' : 'Simpan Mata Pelajaran';
  document.getElementById('sub-id').value = item ? item.id : '';
  document.getElementById('sub-code').value = item ? item.code : ('MP-' + String(MAPEL_COUNT + 1).padStart(2, '0'));
  document.getElementById('sub-name').value = item ? item.name : '';
  document.getElementById('sub-group').value = item ? (item.group || 'Umum') : 'Umum';
  document.getElementById('sub-status').value = item ? (item.status || 'Aktif') : 'Aktif';
  document.getElementById('sub-kkm').value = item ? item.kkm : 75;
  document.getElementById('sub-jp').value = item ? item.hoursPerWeek : 3;
  document.getElementById('sub-teacher').value = item ? item.teacherName : '';
  form.classList.remove('hidden');
  form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function closeSubjectForm() {
  document.getElementById('subject-form').classList.add('hidden');
}

document.getElementById('subject-form').addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const id = document.getElementById('sub-id').value;
  try {
    await SKSD.post(id ? 'subjects_update' : 'subjects_create', {
      id,
      code: document.getElementById('sub-code').value.trim() || ('MP-' + String(MAPEL_COUNT + 1).padStart(2, '0')),
      name: document.getElementById('sub-name').value.trim(),
      group: document.getElementById('sub-group').value || 'Umum',
      kkm: Math.max(0, Math.min(100, Number(document.getElementById('sub-kkm').value) || 75)),
      hoursPerWeek: Math.max(1, Math.min(20, Number(document.getElementById('sub-jp').value) || 2)),
      teacherName: document.getElementById('sub-teacher').value.trim() || 'Guru Mata Pelajaran',
      status: document.getElementById('sub-status').value || 'Aktif',
    });
    SKSD.toast(id ? 'Mata pelajaran diperbarui.' : 'Mata pelajaran berhasil disimpan.', 'success');
    window.location.reload();
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menyimpan mata pelajaran.', 'error');
  }
});

function deleteSubject(id, name) {
  SKSD.confirmModal({
    title: 'Hapus Mata Pelajaran',
    message: `Hapus mata pelajaran "${name}"?`,
    confirmText: 'Hapus',
    danger: true,
    onConfirm: async () => {
      await SKSD.post('subjects_delete', { id });
      SKSD.toast('Mata pelajaran dipindahkan ke arsip penghapusan.', 'success');
      window.location.reload();
    },
  });
}
</script>
