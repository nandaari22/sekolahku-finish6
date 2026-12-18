<?php
declare(strict_types=1);

$teachingModules = $state['teachingModules'] ?? [];
$subjects = $state['subjectItems'] ?? [];
if (empty($subjects) && !empty($state['subjects'])) {
    foreach ($state['subjects'] as $idx => $sName) {
        $subjects[] = [
            'id' => 'subj-' . $idx,
            'code' => 'MP-' . str_pad((string)($idx + 1), 2, '0', STR_PAD_LEFT),
            'name' => (string)$sName,
            'kkm' => 75,
            'hoursPerWeek' => 3,
            'teacherName' => 'Guru Pengampu',
        ];
    }
}

$modulesMap = [];
foreach ($teachingModules as $m) {
    if (!empty($m['subject'])) {
        $modulesMap[$m['subject']] = $m;
    }
}
?>
<div class="space-y-4">
  <!-- Top Header — Compact -->
  <div class="bg-gradient-to-r from-indigo-50/80 via-white to-purple-50/60 border border-indigo-200/60 rounded-xl p-3.5 sm:px-4 flex flex-col gap-3 shadow-2xs">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-indigo-100 pb-2.5">
      <div class="flex items-center gap-2">
        <span class="p-1.5 rounded-lg bg-indigo-100 text-indigo-700">
          <i data-lucide="sparkles" class="w-4 h-4"></i>
        </span>
        <div>
          <h2 class="text-sm font-bold text-slate-900">Perangkat Modul Ajar per Mata Pelajaran</h2>
          <p class="text-[11px] text-slate-500">
            Lampirkan tautan URL dokumen Modul Ajar / RPP Digital untuk setiap mata pelajaran.
          </p>
        </div>
      </div>
    </div>

    <!-- Filters — Compact -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
      <select id="mod-filter-subject" onchange="filterModules()" class="px-2.5 py-1 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-1 focus:ring-indigo-600">
        <option value="ALL">Semua Mata Pelajaran (<?= count($subjects) ?>)</option>
        <?php foreach ($subjects as $s): ?>
          <option value="<?= e($s['name']) ?>"><?= e($s['name']) ?></option>
        <?php endforeach; ?>
      </select>

      <div class="relative w-full sm:w-64">
        <i data-lucide="search" class="w-3.5 h-3.5 text-indigo-500 absolute left-2.5 top-1/2 -translate-y-1/2"></i>
        <input id="mod-search" type="text" oninput="filterModules()" placeholder="Cari mapel atau guru..." class="w-full pl-8 pr-2.5 py-1 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-indigo-600">
      </div>
    </div>
  </div>

  <!-- Subject Modules List — Compact Grid -->
  <div id="mod-grid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
    <?php foreach ($subjects as $subj):
      $sName = $subj['name'] ?? '';
      $mod = $modulesMap[$sName] ?? null;
      $fileUrl = $mod['fileUrl'] ?? '';
      $blob = strtolower($sName . ' ' . ($subj['code'] ?? '') . ' ' . ($subj['teacherName'] ?? ''));
    ?>
      <div class="mod-card bg-white border border-slate-200/80 hover:border-indigo-300 rounded-xl overflow-hidden shadow-2xs hover:shadow-xs transition-all flex flex-col justify-between"
           data-subject="<?= e($sName) ?>"
           data-search="<?= e($blob) ?>">
        <div>
          <div class="h-1 w-full bg-gradient-to-r from-indigo-500 to-purple-500"></div>
          <div class="p-3.5 space-y-2">
            <div class="flex items-center justify-between text-[11px] text-slate-500">
              <span class="font-semibold text-indigo-700 bg-indigo-50 px-1.5 py-0.5 rounded font-mono">
                <?= e($subj['code'] ?? 'MP') ?>
              </span>
              <span class="font-mono text-slate-500">
                KKTP: <strong class="text-slate-800"><?= (int)($subj['kkm'] ?? 75) ?></strong> • <?= (int)($subj['hoursPerWeek'] ?? 3) ?> JP
              </span>
            </div>

            <div>
              <h3 class="text-xs font-bold text-slate-900 line-clamp-1"><?= e($sName) ?></h3>
              <p class="text-[11px] text-slate-500 truncate mt-0.5">
                <strong class="text-slate-700">Guru:</strong> <?= e($subj['teacherName'] ?? '—') ?>
              </p>
            </div>

            <!-- URL Input Form — Compact -->
            <div class="pt-1 space-y-1">
              <label class="block text-[10px] font-semibold text-slate-600">
                URL Modul Ajar (Google Drive / PDF):
              </label>
              <div class="flex items-center gap-1.5">
                <input
                  type="url"
                  id="mod-url-<?= md5($sName) ?>"
                  <?= $role !== 'guru' ? 'disabled' : '' ?>
                  value="<?= e($fileUrl) ?>"
                  placeholder="https://drive.google.com/..."
                  class="w-full px-2.5 py-1 text-[11px] border border-slate-300 rounded-md bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-1 focus:ring-indigo-600 disabled:opacity-60"
                />
                <?php if ($role === 'guru'): ?>
                  <button
                    type="button"
                    onclick="saveModuleUrl('<?= e($sName) ?>', 'mod-url-<?= md5($sName) ?>')"
                    class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-md shadow-2xs whitespace-nowrap cursor-pointer"
                    title="Simpan Tautan URL"
                  >
                    <i data-lucide="save" class="w-3 h-3"></i> Simpan
                  </button>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>

        <div class="px-3.5 py-2 border-t border-slate-100 bg-slate-50/50 flex items-center justify-between gap-2 text-[11px]">
          <div>
            <?php if (!empty($fileUrl)): ?>
              <span class="inline-flex items-center gap-1 text-emerald-700 font-medium">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                Tersimpan
              </span>
            <?php else: ?>
              <span class="text-slate-400 italic">Belum ada tautan</span>
            <?php endif; ?>
          </div>

          <div class="inline-flex items-center gap-1.5">
            <?php if (!empty($fileUrl)): ?>
              <a href="<?= e($fileUrl) ?>" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 px-2 py-0.5 text-[11px] font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded transition-colors">
                Buka <i data-lucide="external-link" class="w-3 h-3"></i>
              </a>
            <?php endif; ?>
            <?php if ($role === 'guru' && !empty($fileUrl)): ?>
              <button type="button" onclick="clearModuleUrl('<?= e($sName) ?>', 'mod-url-<?= md5($sName) ?>')" class="p-1 text-rose-500 hover:text-rose-700 hover:bg-rose-50 rounded transition-colors cursor-pointer" title="Hapus Tautan">
                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
              </button>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div id="mod-empty-state" class="hidden bg-white border border-indigo-100 rounded-xl p-8 text-center shadow-2xs">
    <div class="w-10 h-10 rounded-full bg-indigo-50 text-indigo-600 mx-auto flex items-center justify-center mb-2">
      <i data-lucide="file-check-2" class="w-5 h-5"></i>
    </div>
    <h3 class="text-xs font-semibold text-slate-900">Tidak Ada Mata Pelajaran</h3>
    <p class="text-[11px] text-slate-500 max-w-sm mx-auto mt-0.5">
      Belum ada mata pelajaran yang terdaftar atau sesuai dengan filter pencarian.
    </p>
  </div>
</div>

<script>
function filterModules() {
  const subjFilter = document.getElementById('mod-filter-subject').value;
  const q = (document.getElementById('mod-search').value || '').trim().toLowerCase();
  let visible = 0;

  document.querySelectorAll('#mod-grid .mod-card').forEach((card) => {
    const subjName = card.dataset.subject || '';
    const blob = card.dataset.search || '';
    const matchSubj = subjFilter === 'ALL' || subjName === subjFilter;
    const matchQ = !q || blob.includes(q);
    const show = matchSubj && matchQ;
    card.classList.toggle('hidden', !show);
    if (show) visible++;
  });

  const emptyState = document.getElementById('mod-empty-state');
  if (emptyState) {
    emptyState.classList.toggle('hidden', visible > 0);
  }
}

async function saveModuleUrl(subjectName, inputId) {
  const inputEl = document.getElementById(inputId);
  if (!inputEl) return;
  const fileUrl = inputEl.value.trim();
  try {
    await SKSD.post('teaching_modules_save_url', { subject: subjectName, fileUrl });
    SKSD.toast(`Tautan modul ajar untuk ${subjectName} berhasil disimpan.`, 'success');
    setTimeout(() => SKSD.reloadWithMenu('modul-ajar'), 350);
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menyimpan tautan modul ajar.', 'error');
  }
}

async function clearModuleUrl(subjectName, inputId) {
  const inputEl = document.getElementById(inputId);
  if (inputEl) inputEl.value = '';
  try {
    await SKSD.post('teaching_modules_save_url', { subject: subjectName, fileUrl: '' });
    SKSD.toast(`Tautan modul ajar untuk ${subjectName} dihapus.`, 'info');
    setTimeout(() => SKSD.reloadWithMenu('modul-ajar'), 350);
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menghapus tautan.', 'error');
  }
}

document.addEventListener('DOMContentLoaded', () => {
  filterModules();
});
</script>
