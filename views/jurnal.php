<?php
declare(strict_types=1);

$journals = $state['journals'] ?? [];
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
$todayIso = date('Y-m-d');
?>
<div class="space-y-6">
  <!-- Top Header & Filter -->
  <div class="bg-gradient-to-r from-orange-50/90 via-white to-amber-50/80 border border-orange-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-orange-200/60 pb-4">
      <div>
        <h2 class="text-xl font-bold text-slate-900">Jurnal Mengajar Guru</h2>
        <p class="text-sm text-slate-600 mt-0.5">
          Catatan harian kegiatan belajar mengajar (KBM), pokok bahasan materi, kehadiran kelas, dan tindak lanjut pembelajaran.
        </p>
      </div>
      <?php if ($role === 'guru'): ?>
        <button type="button" onclick="openJournalForm()" class="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-orange-500 to-amber-500 hover:from-orange-600 hover:to-amber-600 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer">
          <i data-lucide="plus" class="w-4 h-4"></i> Catat Jurnal Mengajar
        </button>
      <?php endif; ?>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap items-center gap-2">
        <select id="jrn-class-filter" onchange="filterJournals()" aria-label="Pilih Kelas Jurnal" class="px-3 py-1.5 text-xs font-semibold border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-orange-500">
          <option value="ALL">Semua Kelas</option>
          <?php foreach ($classes as $c): ?>
            <option value="<?= e($c['id']) ?>" data-name="<?= e($c['name']) ?>"><?= e($c['name']) ?> (<?= e($c['gradeLevel'] ?? '') ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <div class="relative w-60">
          <i data-lucide="search" class="w-3.5 h-3.5 text-orange-500 absolute left-3 top-1/2 -translate-y-1/2"></i>
          <input id="jrn-search" type="text" oninput="filterJournals()" placeholder="Cari materi, mapel, atau guru..." class="w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-orange-500">
        </div>
        <button type="button" onclick="exportJournalExcel()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg transition-colors whitespace-nowrap cursor-pointer">
          <i data-lucide="download" class="w-3.5 h-3.5"></i> Ekspor Excel
        </button>
        <button type="button" onclick="window.print()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-lg transition-colors whitespace-nowrap cursor-pointer">
          <i data-lucide="printer" class="w-3.5 h-3.5"></i> Cetak
        </button>
      </div>
    </div>
  </div>

  <!-- Data Table Card -->
  <div class="bg-white border border-orange-100 rounded-2xl overflow-hidden shadow-xs">
    <div class="h-1.5 bg-gradient-to-r from-orange-500 to-amber-500"></div>
    <div class="px-6 py-4 bg-gradient-to-r from-orange-50/50 via-white to-amber-50/30 border-b border-orange-100 flex items-center justify-between gap-3">
      <div>
        <h3 class="text-base font-semibold text-slate-900">
          Daftar Jurnal Mengajar <span id="jrn-active-class-label">(Semua Kelas)</span>
        </h3>
        <p class="text-xs text-slate-500 mt-0.5">
          Riwayat pencatatan agenda harian mengajar guru pengampu.
        </p>
      </div>
      <span id="jrn-count-badge" class="text-xs font-mono font-semibold px-2.5 py-1 rounded-md bg-orange-50 text-orange-800 border border-orange-200 whitespace-nowrap">
        <?= count($journals) ?> Catatan Jurnal
      </span>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-slate-100 bg-slate-50 text-left text-xs font-semibold text-slate-700">
            <th class="py-3 px-4 text-center w-12">No</th>
            <th class="py-3 px-4 w-28 whitespace-nowrap">Tanggal</th>
            <th class="py-3 px-4 w-28 whitespace-nowrap">Kelas</th>
            <th class="py-3 px-4 min-w-[180px]">Mata Pelajaran &amp; Jam</th>
            <th class="py-3 px-4 min-w-[240px]">Materi / Pokok Bahasan &amp; Catatan</th>
            <th class="py-3 px-4 min-w-[180px]">Kehadiran &amp; Guru</th>
            <?php if ($role === 'guru'): ?><th class="py-3 px-4 text-center w-28">Aksi</th><?php endif; ?>
          </tr>
        </thead>
        <tbody id="jrn-tbody" class="divide-y divide-slate-100">
          <?php foreach ($journals as $j):
            $cName = $classMap[$j['classId']] ?? '—';
            $blob = strtolower(($j['subject'] ?? '') . ' ' . ($j['topic'] ?? '') . ' ' . ($j['teacherName'] ?? '') . ' ' . ($j['notes'] ?? '') . ' ' . ($j['date'] ?? '') . ' ' . $cName);
          ?>
            <tr class="jrn-row hover:bg-orange-50/25 transition-colors" data-class-id="<?= e($j['classId'] ?? '') ?>" data-search="<?= e($blob) ?>">
              <td class="jrn-no py-3 px-4 text-center font-mono tabular-nums text-xs text-slate-500">1</td>
              <td class="py-3 px-4 font-mono tabular-nums text-xs font-semibold text-slate-700 whitespace-nowrap"><?= e($j['date']) ?></td>
              <td class="py-3 px-4 font-semibold text-slate-900 whitespace-nowrap"><?= e($cName) ?></td>
              <td class="py-3 px-4">
                <div class="font-bold text-slate-900"><?= e($j['subject']) ?></div>
                <div class="text-[11px] font-mono text-orange-700 font-semibold mt-0.5"><?= e($j['hourNumber']) ?></div>
              </td>
              <td class="py-3 px-4 space-y-1">
                <div class="text-xs font-semibold text-slate-900"><?= e($j['topic']) ?></div>
                <div class="text-[11px] text-slate-600 leading-relaxed"><?= e($j['notes']) ?></div>
              </td>
              <td class="py-3 px-4 space-y-1">
                <div class="text-[11px] font-mono font-medium text-slate-700"><?= e($j['attendanceSummary']) ?></div>
                <div class="text-[11px] text-slate-500 italic">Oleh: <?= e($j['teacherName']) ?></div>
              </td>
              <?php if ($role === 'guru'): ?>
                <td class="py-3 px-4 text-center whitespace-nowrap">
                  <div class="inline-flex items-center justify-center gap-1.5">
                    <button type="button" onclick='openJournalForm(<?= json_encode($j, JSON_UNESCAPED_UNICODE) ?>)' title="Edit Jurnal" class="p-1 text-slate-600 hover:text-orange-600 hover:bg-orange-50 rounded-lg transition-colors cursor-pointer">
                      <i data-lucide="edit-3" class="w-4 h-4"></i>
                    </button>
                    <button type="button" onclick="deleteJournal('<?= e($j['id']) ?>')" title="Hapus Jurnal" class="p-1 text-slate-600 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer">
                      <i data-lucide="trash-2" class="w-4 h-4"></i>
                    </button>
                  </div>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
          <tr id="jrn-empty-row" class="hidden">
            <td colspan="<?= $role === 'guru' ? 7 : 6 ?>" class="py-12 text-center text-sm text-slate-500">
              Belum ada catatan jurnal mengajar yang tersimpan.
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Popup Modal Add / Edit Journal -->
<?php if ($role === 'guru'): ?>
  <div id="journal-form" class="hidden fixed inset-0 z-50 bg-slate-900/25 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white border border-slate-200 rounded-2xl max-w-xl w-full overflow-hidden shadow-xl">
      <div class="px-6 py-4 bg-gradient-to-r from-orange-500 to-amber-500 text-white flex items-center justify-between">
        <h3 id="jrn-modal-title" class="text-base font-bold">Catat Jurnal Mengajar Baru</h3>
        <button type="button" onclick="closeJournalForm()" class="p-1 text-white/80 hover:text-white rounded-lg transition-colors cursor-pointer">
          <i data-lucide="x" class="w-5 h-5"></i>
        </button>
      </div>

      <form onsubmit="saveJournal(event)" class="p-6 space-y-4 max-h-[82vh] overflow-y-auto">
        <input type="hidden" id="jrn-id">
        <div id="jrn-error" class="hidden text-xs font-medium text-rose-800 bg-rose-50 border border-rose-200 rounded-xl px-3 py-2"></div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal KBM</label>
            <input id="jrn-form-date" type="date" required value="<?= e($todayIso) ?>" class="w-full px-3 py-2 text-xs font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-500">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Pilih Kelas</label>
            <select id="jrn-form-class" class="w-full px-3 py-2 text-xs font-semibold border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-orange-500">
              <?php foreach ($classes as $c): ?>
                <option value="<?= e($c['id']) ?>"><?= e($c['name']) ?> (<?= e($c['gradeLevel'] ?? '') ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Mata Pelajaran</label>
            <select id="jrn-form-subject" onchange="onJournalSubjectChange()" class="w-full px-3 py-2 text-xs font-semibold border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-orange-500">
              <?php foreach ($subjectItems as $sub): ?>
                <option value="<?= e($sub['name']) ?>"><?= e($sub['name']) ?><?= !empty($sub['group']) ? ' (' . e($sub['group']) . ')' : '' ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Jam Pelajaran (Ke-)</label>
            <input id="jrn-form-hour" type="text" required value="Jam Ke 1-2" placeholder="Contoh: Jam Ke 1-2 (07:00 - 08:30)" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-500">
          </div>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Guru Pengampu</label>
          <input id="jrn-form-teacher" type="text" required placeholder="Nama guru pengampu..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-500">
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Materi / Pokok Bahasan</label>
          <input id="jrn-form-topic" type="text" required placeholder="Contoh: Persamaan Linear Satu Variabel &amp; Penerapannya..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-500">
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Ringkasan Kehadiran Siswa</label>
          <input id="jrn-form-attendance" type="text" value="Hadir: 30, Sakit: 0, Izin: 0, Alpha: 0" placeholder="Contoh: Hadir: 31, Sakit: 1, Izin: 0, Alpha: 0" class="w-full px-3 py-2 text-xs font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-500">
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan KBM / Hambatan &amp; Tindak Lanjut</label>
          <textarea id="jrn-form-notes" rows="3" placeholder="Tulis catatan jalannya KBM, keterlibatan siswa, atau PR..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-500"></textarea>
        </div>

        <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-100">
          <button type="button" onclick="closeJournalForm()" class="px-4 py-2 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl cursor-pointer">Batal</button>
          <button type="submit" id="jrn-submit-btn" class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-orange-500 hover:bg-orange-600 disabled:opacity-50 rounded-xl shadow-xs cursor-pointer">
            <i data-lucide="check" class="w-4 h-4"></i>
            <span id="jrn-submit-label">Simpan Jurnal</span>
          </button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<script>
const JRN_CLASSES = <?= json_encode(array_map(static fn (array $c): array => [
    'id' => (string)($c['id'] ?? ''),
    'name' => (string)($c['name'] ?? ''),
], $classes), JSON_UNESCAPED_UNICODE) ?>;
const JRN_SUBJECT_ITEMS = <?= json_encode(array_map(static fn (array $s): array => [
    'name' => (string)($s['name'] ?? ''),
    'teacherName' => (string)($s['teacherName'] ?? ''),
], $subjectItems), JSON_UNESCAPED_UNICODE) ?>;

function filterJournals() {
  const classId = document.getElementById('jrn-class-filter').value;
  const q = (document.getElementById('jrn-search').value || '').trim().toLowerCase();
  let visible = 0;

  document.querySelectorAll('.jrn-row').forEach((tr) => {
    const matchClass = classId === 'ALL' || tr.dataset.classId === classId;
    const matchQ = !q || (tr.dataset.search || '').includes(q);
    const show = matchClass && matchQ;
    tr.classList.toggle('hidden', !show);
    if (show) {
      visible++;
      const noCell = tr.querySelector('.jrn-no');
      if (noCell) noCell.textContent = String(visible);
    }
  });

  document.getElementById('jrn-empty-row').classList.toggle('hidden', visible > 0);
  const clsLbl = document.getElementById('jrn-active-class-label');
  const badge = document.getElementById('jrn-count-badge');
  if (clsLbl) {
    if (classId === 'ALL') {
      clsLbl.textContent = '(Semua Kelas)';
    } else {
      const found = JRN_CLASSES.find((c) => c.id === classId);
      clsLbl.textContent = `— ${found ? found.name : 'Kelas'}`;
    }
  }
  if (badge) badge.textContent = `${visible} Catatan Jurnal`;
}

function onJournalSubjectChange() {
  const subj = document.getElementById('jrn-form-subject')?.value || '';
  const found = JRN_SUBJECT_ITEMS.find((s) => s.name === subj);
  if (found && found.teacherName) {
    document.getElementById('jrn-form-teacher').value = found.teacherName;
  }
}

function openJournalForm(item = null) {
  const modal = document.getElementById('journal-form');
  const filterClassId = document.getElementById('jrn-class-filter')?.value || 'ALL';
  document.getElementById('jrn-modal-title').textContent = item ? 'Edit Jurnal Mengajar' : 'Catat Jurnal Mengajar Baru';
  document.getElementById('jrn-submit-label').textContent = item ? 'Simpan Perubahan' : 'Simpan Jurnal';
  document.getElementById('jrn-id').value = item ? item.id : '';
  document.getElementById('jrn-form-date').value = item ? item.date : '<?= e($todayIso) ?>';
  document.getElementById('jrn-form-class').value = item ? item.classId : (filterClassId !== 'ALL' ? filterClassId : (JRN_CLASSES[0]?.id || ''));

  const subjSel = document.getElementById('jrn-form-subject');
  const defaultSubj = item ? item.subject : (JRN_SUBJECT_ITEMS[0]?.name || 'Matematika');
  if (!Array.from(subjSel.options).some((o) => o.value === defaultSubj) && defaultSubj) {
    const opt = document.createElement('option');
    opt.value = defaultSubj;
    opt.textContent = defaultSubj;
    subjSel.appendChild(opt);
  }
  subjSel.value = defaultSubj;

  if (item) {
    document.getElementById('jrn-form-teacher').value = item.teacherName || '';
  } else {
    const matched = JRN_SUBJECT_ITEMS.find((s) => s.name === defaultSubj);
    document.getElementById('jrn-form-teacher').value = matched?.teacherName || '';
  }
  document.getElementById('jrn-form-hour').value = item ? item.hourNumber : 'Jam Ke 1-2';
  document.getElementById('jrn-form-topic').value = item ? item.topic : '';
  document.getElementById('jrn-form-attendance').value = item ? item.attendanceSummary : 'Hadir: 30, Sakit: 0, Izin: 0, Alpha: 0';
  document.getElementById('jrn-form-notes').value = item ? (item.notes || '') : '';
  document.getElementById('jrn-error').classList.add('hidden');
  modal.classList.remove('hidden');
}

function closeJournalForm() {
  document.getElementById('journal-form').classList.add('hidden');
}

async function saveJournal(e) {
  if (e) e.preventDefault();
  const id = document.getElementById('jrn-id').value;
  const date = document.getElementById('jrn-form-date').value;
  const classId = document.getElementById('jrn-form-class').value;
  const subject = document.getElementById('jrn-form-subject').value;
  const teacherName = document.getElementById('jrn-form-teacher').value.trim();
  const hourNumber = document.getElementById('jrn-form-hour').value.trim();
  const topic = document.getElementById('jrn-form-topic').value.trim();
  const attendanceSummary = document.getElementById('jrn-form-attendance').value.trim();
  const notes = document.getElementById('jrn-form-notes').value.trim();
  const errBox = document.getElementById('jrn-error');
  const btn = document.getElementById('jrn-submit-btn');

  if (!date || !classId || !subject || !topic) {
    errBox.textContent = 'Tanggal, kelas, mata pelajaran, dan pokok bahasan wajib diisi.';
    errBox.classList.remove('hidden');
    return;
  }

  const action = id ? 'journals_update' : 'journals_create';
  if (btn) btn.disabled = true;
  try {
    await SKSD.post(action, { id, date, classId, subject, teacherName, hourNumber, topic, attendanceSummary, notes });
    SKSD.toast(id ? 'Jurnal mengajar berhasil diperbarui.' : 'Jurnal mengajar berhasil disimpan.', 'success');
    closeJournalForm();
    setTimeout(() => SKSD.reloadWithMenu('jurnal'), 350);
  } catch (err) {
    errBox.textContent = err.message || 'Gagal menyimpan jurnal mengajar.';
    errBox.classList.remove('hidden');
  } finally {
    if (btn) btn.disabled = false;
  }
}

function deleteJournal(id) {
  SKSD.confirmModal({
    title: 'Hapus Jurnal Mengajar?',
    message: 'Catatan jurnal yang dihapus akan otomatis diarsipkan ke menu Backup & Restore.',
    confirmText: 'Hapus',
    danger: true,
    onConfirm: async () => {
      try {
        await SKSD.post('journals_delete', { id });
        SKSD.toast('Catatan jurnal berhasil dihapus.', 'info');
        setTimeout(() => SKSD.reloadWithMenu('jurnal'), 350);
      } catch (err) {
        SKSD.toast(err.message || 'Gagal menghapus jurnal.', 'error');
      }
    }
  });
}

function exportJournalExcel() {
  const rows = [];
  let idx = 1;
  document.querySelectorAll('.jrn-row:not(.hidden)').forEach((tr) => {
    const tds = tr.querySelectorAll('td');
    rows.push([
      idx++,
      tds[1]?.textContent?.trim() || '',
      tds[2]?.textContent?.trim() || '',
      tds[3]?.textContent?.trim() || '',
      tds[4]?.textContent?.trim() || '',
      tds[5]?.textContent?.trim() || '',
    ]);
  });
  SKSD.exportExcelXlsx(
    `Jurnal_Mengajar_${new Date().toISOString().slice(0, 10)}.xlsx`,
    'Jurnal Mengajar',
    ['No', 'Tanggal', 'Kelas', 'Mata Pelajaran & Jam', 'Materi & Catatan KBM', 'Kehadiran & Guru'],
    rows,
    [6, 14, 14, 28, 42, 32]
  );
}

document.addEventListener('DOMContentLoaded', () => {
  filterJournals();
});
</script>
