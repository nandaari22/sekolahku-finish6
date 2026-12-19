<?php
declare(strict_types=1);

$tpmAcademicYears = is_array($state['academicYears'] ?? null) ? $state['academicYears'] : [];
$tpmActiveYearId = (string)($state['activeAcademicYearId'] ?? '');
$tpmActiveYear = (string)($state['activeAcademicYear'] ?? '2026/2027');
$tpmClassId = (string)($currentClass['id'] ?? '');
$tpmClassName = (string)($currentClass['name'] ?? '');
$tpmPakClassIds = SchoolRepository::normalizeSemesterPakClassIds(
    is_array($state['stsSettings']['semesterPakClassIds'] ?? null)
        ? $state['stsSettings']['semesterPakClassIds']
        : []
);
$tpmHasClassPak = ($tpmClassId !== '' && in_array($tpmClassId, $tpmPakClassIds, true));
?>
<!-- Modal Tarik Data dari Raport-Semester ke Analisis TKA -->
<div id="tka-pull-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
  <div class="w-full max-w-4xl bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">
    <div class="px-6 py-4 bg-gradient-to-r from-blue-50 via-white to-indigo-50 border-b border-slate-200 flex items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-blue-600 text-white flex items-center justify-center shrink-0">
          <i data-lucide="database-zap" class="w-5 h-5"></i>
        </div>
        <div>
          <h3 class="text-base font-bold text-slate-900">Tarik Data dari Raport-Semester — Rekap Nilai</h3>
          <p class="text-xs text-slate-600 mt-0.5">
            Tarik nilai <span id="tpm-subtitle-mapel"><?= $tpmHasClassPak ? '8 mapel utama (termasuk PAK)' : '7 mapel utama' ?></span> dari tahun pelajaran sebelumnya maupun semester non-aktif ke analisis TKA aktif
            <span class="font-semibold text-blue-700"><?= e($tpmActiveYear) ?></span>.
          </p>
        </div>
      </div>
      <button type="button" onclick="tpmCloseModal()" aria-label="Tutup" class="p-1.5 text-slate-400 hover:text-slate-600 hover:bg-slate-100 rounded-lg cursor-pointer">
        <i data-lucide="x" class="w-5 h-5"></i>
      </button>
    </div>

    <div class="p-5 sm:p-6 overflow-y-auto space-y-4">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="bg-slate-50 border border-slate-200 rounded-xl p-3.5 space-y-3">
          <div class="space-y-2">
            <div class="flex items-center justify-between gap-2">
              <label for="tpm-source-select" class="block text-xs font-semibold text-slate-700">1. Sumber Tahun Pelajaran &amp; Semester</label>
              <span id="tpm-loading-sources" class="hidden inline-flex items-center gap-1 text-[10px] text-slate-500">Memindai arsip...</span>
            </div>

            <div class="relative">
              <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
              <input id="tpm-source-search" type="text" oninput="tpmFilterSources(this.value)" placeholder="Cari tahun pelajaran sebelumnya (mis. 2025/2026, Genap)..." class="w-full rounded-lg border border-slate-300 bg-white pl-8 pr-3 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>

            <select id="tpm-source-select" onchange="tpmOnSourceChange()" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500"></select>

            <div>
              <span class="block text-[11px] font-semibold text-slate-600 mb-1">Filter Semester Sumber (tidak harus semester aktif):</span>
              <div class="grid grid-cols-3 gap-1.5">
                <button type="button" data-tpm-sem="ALL" onclick="tpmSetSemFilter('ALL')" class="px-2 py-1.5 rounded-lg border text-[11px] font-semibold transition cursor-pointer bg-blue-600 text-white border-blue-600 shadow-xs">Semua Semester</button>
                <button type="button" data-tpm-sem="Ganjil" onclick="tpmSetSemFilter('Ganjil')" class="px-2 py-1.5 rounded-lg border text-[11px] font-semibold transition cursor-pointer bg-white text-slate-700 border-slate-300 hover:bg-slate-100">Semester 1 (Ganjil)</button>
                <button type="button" data-tpm-sem="Genap" onclick="tpmSetSemFilter('Genap')" class="px-2 py-1.5 rounded-lg border text-[11px] font-semibold transition cursor-pointer bg-white text-slate-700 border-slate-300 hover:bg-slate-100">Semester 2 (Genap)</button>
              </div>
            </div>

            <p id="tpm-tips-box" class="hidden text-[11px] text-slate-500 leading-relaxed">
              Tips: Anda bebas memilih <span class="font-semibold">Semester 1 (Ganjil)</span>, <span class="font-semibold">Semester 2 (Genap)</span>, atau <span class="font-semibold">Semua Semester</span> tanpa terikat semester aktif, serta mencari periode tahun pelajaran sebelumnya bila tersedia.
            </p>
          </div>

          <div class="pt-2 border-t border-slate-200">
            <label class="block text-xs font-semibold text-slate-700 mb-1">2. Cakupan Siswa Target</label>
            <div class="flex flex-wrap gap-3 text-xs">
              <?php if ($tpmClassId !== ''): ?>
                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                  <input type="radio" name="tpmScope" value="class" checked onchange="tpmSlotEdited=false; tpmLoadPreview()" class="text-blue-600">
                  <span class="font-medium text-slate-800">Kelas <?= e($tpmClassName) ?></span>
                </label>
              <?php endif; ?>
              <label class="inline-flex items-center gap-1.5 cursor-pointer">
                <input type="radio" name="tpmScope" value="grade7" <?= $tpmClassId === '' ? 'checked' : '' ?> onchange="tpmSlotEdited=false; tpmLoadPreview()" class="text-blue-600">
                <span class="font-medium text-slate-800">Kelas Tingkat 7</span>
              </label>
              <label class="inline-flex items-center gap-1.5 cursor-pointer">
                <input type="radio" name="tpmScope" value="grade8" onchange="tpmSlotEdited=false; tpmLoadPreview()" class="text-blue-600">
                <span class="font-medium text-slate-800">Kelas Tingkat 8</span>
              </label>
              <label class="inline-flex items-center gap-1.5 cursor-pointer">
                <input type="radio" name="tpmScope" value="grade9" onchange="tpmSlotEdited=false; tpmLoadPreview()" class="text-blue-600">
                <span class="font-medium text-slate-800">Kelas Tingkat 9</span>
              </label>
            </div>
          </div>
        </div>

        <div class="bg-slate-50 border border-slate-200 rounded-xl p-3.5 space-y-2.5">
          <label class="flex items-start gap-2.5 cursor-pointer select-none">
            <input id="tpm-pull-sem" type="checkbox" checked onchange="document.getElementById('tpm-slot-wrap').classList.toggle('hidden', !this.checked)" class="mt-0.5 rounded border-slate-300 text-blue-600 focus:ring-blue-500">
            <span class="text-xs text-slate-800 flex-1">
              <span class="font-semibold block">Tarik Nilai dari Raport-Semester — Rekap Nilai</span>
              <span id="tpm-pull-sem-desc" class="text-[11px] text-slate-500 block">Mengisi kolom S1–S5 pada <?= $tpmHasClassPak ? '8 mapel TKA (MTK, BIN, BIG, IPA, IPS, PPKN, PAIBP, PAK)' : '7 mapel TKA (MTK, BIN, BIG, IPA, IPS, PPKN, PAIBP)' ?>.</span>
            </span>
          </label>

          <div id="tpm-slot-wrap" class="pl-6">
            <label for="tpm-target-slot" class="block text-[11px] font-semibold text-slate-600 mb-1">Simpan ke Kolom Semester TKA:</label>
            <select id="tpm-target-slot" onchange="tpmSlotEdited=true; tpmUpdateSubmitLabel()" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-500">
              <option value="s1">Semester 1 (S1 — Kelas VII Ganjil)</option>
              <option value="s2">Semester 2 (S2 — Kelas VII Genap)</option>
              <option value="s3">Semester 3 (S3 — Kelas VIII Ganjil)</option>
              <option value="s4">Semester 4 (S4 — Kelas VIII Genap)</option>
              <option value="s5">Semester 5 (S5 — Kelas IX Ganjil)</option>
            </select>
          </div>

          <label id="tpm-carry-wrap" class="hidden flex items-start gap-2.5 cursor-pointer select-none pt-1.5 border-t border-slate-200">
            <input id="tpm-carry-tka" type="checkbox" checked class="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
            <span class="text-xs text-slate-800">
              <span class="font-semibold inline-flex items-center gap-1">
                <i data-lucide="history" class="w-3.5 h-3.5 text-indigo-600"></i>
                Lanjutkan riwayat nilai TKA (S1–S5) dari tahun/periode sebelumnya
              </span>
              <span class="text-[11px] text-slate-500 block">Menjaga keberlanjutan nilai S1–S5 siswa yang sudah terisi sebelumnya.</span>
            </span>
          </label>

          <div class="pt-1.5 border-t border-slate-200 flex flex-wrap items-center gap-3 text-[11px]">
            <span class="font-semibold text-slate-600">Aturan Isi:</span>
            <label class="inline-flex items-center gap-1 cursor-pointer">
              <input type="radio" name="tpmOverwrite" value="overwrite" checked class="text-blue-600">
              <span class="text-slate-700 font-medium">Timpa data lama menjadi baru</span>
            </label>
            <label class="inline-flex items-center gap-1 cursor-pointer">
              <input type="radio" name="tpmOverwrite" value="fill-empty" class="text-blue-600">
              <span class="text-slate-700 font-medium">Isi yang kosong saja</span>
            </label>
          </div>
        </div>
      </div>

      <div id="tpm-error" class="hidden rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs text-rose-800 flex items-center gap-2">
        <i data-lucide="alert-circle" class="w-4 h-4 shrink-0"></i>
        <span id="tpm-error-text"></span>
      </div>

      <div class="border border-slate-200 rounded-xl overflow-hidden">
        <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
          <span id="tpm-preview-title" class="text-xs font-bold text-slate-800">Pratinjau Data Sumber (...)</span>
          <div id="tpm-preview-badges" class="flex flex-wrap items-center gap-2 text-[11px]"></div>
        </div>

        <div id="tpm-loading-preview" class="hidden py-10 flex items-center justify-center gap-2 text-xs text-slate-500">
          Memuat nilai Raport-Semester &amp; riwayat TKA...
        </div>
        <div id="tpm-empty-preview" class="hidden py-10 text-center text-xs text-slate-500">
          Tidak ada siswa aktif pada cakupan yang dipilih.
        </div>
        <div id="tpm-table-wrap" class="hidden overflow-x-auto max-h-[300px]">
          <table class="w-full text-left text-xs border-collapse">
            <thead class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-200 sticky top-0 z-10">
              <tr>
                <th class="py-2 px-3 w-10 text-center">No</th>
                <th class="py-2 px-3 min-w-[165px]">Nama Siswa</th>
                <th class="py-2 px-2.5">Kelas</th>
                <th class="py-2 px-2 text-center font-mono" title="Matematika">MTK</th>
                <th class="py-2 px-2 text-center font-mono" title="B. Indonesia">BIN</th>
                <th class="py-2 px-2 text-center font-mono" title="B. Inggris">BIG</th>
                <th class="py-2 px-2 text-center font-mono" title="IPA">IPA</th>
                <th class="py-2 px-2 text-center font-mono" title="IPS">IPS</th>
                <th class="py-2 px-2 text-center font-mono" title="PPKn">PPKN</th>
                <th class="py-2 px-2 text-center font-mono" title="Pend. Agama">PAIBP</th>
                <th id="tpm-th-pak" class="<?= $tpmHasClassPak ? '' : 'hidden ' ?>py-2 px-2 text-center font-mono text-cyan-800 bg-cyan-50/70" title="Pendidikan Agama Kristen (PAK)">PAK</th>
                <th class="py-2 px-3 text-center">Status</th>
              </tr>
            </thead>
            <tbody id="tpm-tbody" class="divide-y divide-slate-100"></tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2.5">
      <button type="button" onclick="tpmCloseModal()" class="px-4 py-2 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-xl cursor-pointer">Batal</button>
      <button type="button" id="tpm-submit-btn" onclick="tpmSubmit()" class="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 disabled:opacity-50 rounded-xl shadow-xs cursor-pointer">
        <i data-lucide="database-zap" class="w-4 h-4"></i>
        <span id="tpm-submit-label">Tarik Data ke S1</span>
      </button>
    </div>
  </div>
</div>

<script>
const TPM_YEARS = <?= json_encode($tpmAcademicYears, JSON_UNESCAPED_UNICODE) ?>;
const TPM_ACTIVE_ID = <?= json_encode($tpmActiveYearId, JSON_UNESCAPED_UNICODE) ?>;
const TPM_CLASS_ID = <?= json_encode($tpmClassId, JSON_UNESCAPED_UNICODE) ?>;
let TPM_PAK_CLASS_IDS = <?= json_encode($tpmPakClassIds, JSON_UNESCAPED_UNICODE) ?>;
const TPM_BASE_PREVIEW_KEYS = ['matematika', 'bahasa_indonesia', 'bahasa_inggris', 'ipa', 'ips', 'ppkn', 'agama'];

let tpmSources = [];
let tpmSourceKey = '';
let tpmSemFilter = 'ALL';
let tpmSlotEdited = false;
let tpmPreviewItems = [];

function tpmGetSelectedScopeMeta() {
  const checkedScope = document.querySelector('input[name="tpmScope"]:checked');
  const raw = checkedScope ? checkedScope.value : (TPM_CLASS_ID ? 'class' : 'grade7');
  if (raw === 'grade7') return { raw, scope: 'grade', gradeLevel: '7' };
  if (raw === 'grade8') return { raw, scope: 'grade', gradeLevel: '8' };
  if (raw === 'grade9') return { raw, scope: 'grade', gradeLevel: '9' };
  return { raw: 'class', scope: 'class', gradeLevel: '' };
}

function tpmHasPakInScope() {
  const meta = tpmGetSelectedScopeMeta();
  if (meta.scope === 'class' && TPM_CLASS_ID) {
    return TPM_PAK_CLASS_IDS.includes(TPM_CLASS_ID);
  }
  if (tpmPreviewItems.length > 0) {
    return tpmPreviewItems.some((item) => TPM_PAK_CLASS_IDS.includes(item.classId));
  }
  return TPM_PAK_CLASS_IDS.length > 0;
}

function tpmEsc(v) {
  return String(v ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function tpmFallbackSources() {
  const nonAct = TPM_YEARS.filter((p) => p.id !== TPM_ACTIVE_ID);
  const opts = [];
  if (nonAct.length > 0) {
    opts.push({
      key: '__PREVIOUS_ALL__',
      periodId: nonAct[0].id,
      year: 'Semua Tahun Sebelumnya',
      semester: 'Semua',
      label: 'Cari Semua Tahun Pelajaran Sebelumnya (Otomatis)',
      isActivePeriod: false,
      isPreviousYear: true,
      semesterScoreCount: 0,
      tkaScoreCount: 0,
    });
  }
  TPM_YEARS.forEach((p) => {
    const isAct = p.id === TPM_ACTIVE_ID;
    opts.push({
      key: 'period:' + p.id,
      periodId: p.id,
      year: p.year,
      semester: p.semester,
      label: `${p.year} · Semester ${p.semester}${isAct ? ' (Periode Aktif)' : ' (Tahun Sebelumnya)'}`,
      isActivePeriod: isAct,
      isPreviousYear: !isAct,
      semesterScoreCount: 0,
      tkaScoreCount: 0,
    });
  });
  return opts;
}

function tpmPickDefault(list) {
  return list.find((s) => s.key !== '__PREVIOUS_ALL__' && !s.isActivePeriod && s.semesterScoreCount > 0)
    || list.find((s) => s.key === '__PREVIOUS_ALL__')
    || list.find((s) => !s.isActivePeriod)
    || list[0];
}

function tpmRenderSourceSelect(searchQuery = '') {
  const q = String(searchQuery || '').trim().toLowerCase();
  const filtered = q
    ? tpmSources.filter((opt) => `${opt.label} ${opt.year} ${opt.semester}`.toLowerCase().includes(q))
    : tpmSources;
  const sel = document.getElementById('tpm-source-select');
  if (!filtered.length) {
    sel.innerHTML = '<option value="">Tidak ada tahun pelajaran yang cocok</option>';
    sel.disabled = true;
    return;
  }
  sel.disabled = false;
  sel.innerHTML = filtered.map((opt) => {
    const cntTxt = opt.semesterScoreCount > 0 ? ` — ${opt.semesterScoreCount} nilai` : '';
    return `<option value="${tpmEsc(opt.key)}" ${opt.key === tpmSourceKey ? 'selected' : ''}>${tpmEsc(opt.label + cntTxt)}</option>`;
  }).join('');
  if (filtered.some((f) => f.key === tpmSourceKey)) {
    sel.value = tpmSourceKey;
  }
}

function tpmFilterSources(q) {
  const lower = String(q || '').trim().toLowerCase();
  if (lower) {
    const firstMatch = tpmSources.find((opt) => `${opt.label} ${opt.year} ${opt.semester}`.toLowerCase().includes(lower));
    if (firstMatch && firstMatch.key !== tpmSourceKey) {
      tpmSourceKey = firstMatch.key;
      tpmSlotEdited = false;
      tpmSyncSourceFlags();
      tpmRenderSourceSelect(q);
      tpmLoadPreview();
      return;
    }
  }
  tpmRenderSourceSelect(q);
}

function tpmGetSelectedSource() {
  return tpmSources.find((s) => s.key === tpmSourceKey) || tpmSources[0] || null;
}

function tpmSyncSourceFlags() {
  const src = tpmGetSelectedSource();
  const isSame = Boolean(src && src.isActivePeriod);
  const carryWrap = document.getElementById('tpm-carry-wrap');
  const carryChk = document.getElementById('tpm-carry-tka');
  if (carryWrap) carryWrap.classList.toggle('hidden', isSame);
  if (carryChk) carryChk.checked = !isSame;
  const hasPrev = tpmSources.some((s) => !s.isActivePeriod);
  const tips = document.getElementById('tpm-tips-box');
  if (tips) tips.classList.toggle('hidden', hasPrev);
}

function tpmOnSourceChange() {
  tpmSourceKey = document.getElementById('tpm-source-select').value;
  tpmSlotEdited = false;
  tpmSyncSourceFlags();
  tpmLoadPreview();
}

function tpmSetSemFilter(val) {
  tpmSemFilter = val;
  tpmSlotEdited = false;
  document.querySelectorAll('[data-tpm-sem]').forEach((btn) => {
    const act = btn.getAttribute('data-tpm-sem') === val;
    btn.className = 'px-2 py-1.5 rounded-lg border text-[11px] font-semibold transition cursor-pointer ' +
      (act ? 'bg-blue-600 text-white border-blue-600 shadow-xs' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-100');
  });
  tpmLoadPreview();
}

function tpmUpdateSubmitLabel() {
  const slot = (document.getElementById('tpm-target-slot').value || 's1').toUpperCase();
  document.getElementById('tpm-submit-label').textContent = 'Tarik Data ke ' + slot;
}

async function openTkaPullModal() {
  document.getElementById('tpm-source-search').value = '';
  tpmSemFilter = 'ALL';
  tpmSlotEdited = false;
  document.getElementById('tpm-pull-sem').checked = true;
  document.getElementById('tpm-slot-wrap').classList.remove('hidden');
  document.querySelectorAll('input[name="tpmOverwrite"]').forEach((r) => { r.checked = r.value === 'overwrite'; });
  document.querySelectorAll('input[name="tpmScope"]').forEach((r) => {
    r.checked = TPM_CLASS_ID ? (r.value === 'class') : (r.value === 'grade7');
  });
  document.getElementById('tpm-error').classList.add('hidden');
  document.getElementById('tka-pull-modal').classList.remove('hidden');

  tpmSources = tpmFallbackSources();
  const def = tpmPickDefault(tpmSources);
  tpmSourceKey = def ? def.key : '';
  tpmRenderSourceSelect();
  tpmSyncSourceFlags();

  document.getElementById('tpm-loading-sources').classList.remove('hidden');
  try {
    const res = await SKSD.get('tka_pull_sources');
    if (Array.isArray(res.sources) && res.sources.length > 0) {
      tpmSources = res.sources;
      const chosen = tpmPickDefault(tpmSources);
      if (chosen) tpmSourceKey = chosen.key;
      tpmRenderSourceSelect();
      tpmSyncSourceFlags();
    }
  } catch {
    // keep fallback sources
  } finally {
    document.getElementById('tpm-loading-sources').classList.add('hidden');
  }
  tpmSetSemFilter('ALL');
}

function tpmCloseModal() {
  document.getElementById('tka-pull-modal').classList.add('hidden');
}

async function tpmLoadPreview() {
  if (!tpmSourceKey) return;
  const src = tpmGetSelectedSource();
  const meta = tpmGetSelectedScopeMeta();
  const classQuery = (meta.scope === 'class' && TPM_CLASS_ID) ? TPM_CLASS_ID : 'ALL';
  const targetPeriodId = (src && src.periodId) ? src.periodId : (TPM_ACTIVE_ID || 'active');

  document.getElementById('tpm-loading-preview').classList.remove('hidden');
  document.getElementById('tpm-empty-preview').classList.add('hidden');
  document.getElementById('tpm-table-wrap').classList.add('hidden');
  document.getElementById('tpm-preview-badges').innerHTML = '';
  document.getElementById('tpm-error').classList.add('hidden');
  document.getElementById('tpm-submit-btn').disabled = true;

  try {
    const previewParams = {
      id: targetPeriodId,
      classId: classQuery,
      sourceKey: tpmSourceKey,
      sourceSemesterFilter: tpmSemFilter,
    };
    if (meta.gradeLevel) {
      previewParams.gradeLevel = meta.gradeLevel;
    }
    const res = await SKSD.get('tka_pull_preview', previewParams);
    if (!tpmSlotEdited && res.suggestedTargetSlot) {
      document.getElementById('tpm-target-slot').value = res.suggestedTargetSlot;
      tpmUpdateSubmitLabel();
    }
    document.getElementById('tpm-preview-title').textContent = `Pratinjau Data Sumber (${res.year} · ${res.semester})`;
    if (Array.isArray(res.activePakClassIds)) {
      TPM_PAK_CLASS_IDS = res.activePakClassIds;
    }
    tpmPreviewItems = Array.isArray(res.items) ? res.items : [];
    const showPakCol = tpmHasPakInScope();
    const pakTh = document.getElementById('tpm-th-pak');
    if (pakTh) pakTh.classList.toggle('hidden', !showPakCol);
    const subMapelEl = document.getElementById('tpm-subtitle-mapel');
    if (subMapelEl) subMapelEl.textContent = showPakCol ? '8 mapel utama (termasuk PAK)' : '7 mapel utama';
    const pullSemDescEl = document.getElementById('tpm-pull-sem-desc');
    if (pullSemDescEl) {
      pullSemDescEl.textContent = showPakCol
        ? 'Mengisi kolom S1–S5 pada 8 mapel TKA (MTK, BIN, BIG, IPA, IPS, PPKN, PAIBP, PAK).'
        : 'Mengisi kolom S1–S5 pada 7 mapel TKA (MTK, BIN, BIG, IPA, IPS, PPKN, PAIBP).';
    }
    const activePreviewKeys = showPakCol ? TPM_BASE_PREVIEW_KEYS.concat(['pak']) : TPM_BASE_PREVIEW_KEYS;

    const isSame = Boolean(src && src.isActivePeriod);
    const semCnt = tpmPreviewItems.filter((i) => i.hasSemesterScores).length;
    const tkaCnt = tpmPreviewItems.filter((i) => i.hasPreviousTka).length;
    document.getElementById('tpm-preview-badges').innerHTML =
      `<span class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-800 border border-emerald-200 font-medium">${semCnt} siswa punya Rekap Nilai Semester</span>` +
      (!isSame ? `<span class="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-800 border border-indigo-200 font-medium">${tkaCnt} siswa punya riwayat TKA</span>` : '');

    if (!tpmPreviewItems.length) {
      const emptyEl = document.getElementById('tpm-empty-preview');
      if (emptyEl) {
        emptyEl.textContent = meta.scope === 'class'
          ? 'Tidak ada siswa aktif pada kelas yang dipilih.'
          : `Tidak ada siswa aktif pada kelas tingkat ${meta.gradeLevel}.`;
        emptyEl.classList.remove('hidden');
      }
      document.getElementById('tpm-submit-btn').disabled = true;
    } else {
      const tbody = document.getElementById('tpm-tbody');
      tbody.innerHTML = tpmPreviewItems.map((item, idx) => {
        const subCells = activePreviewKeys.map((k) => {
          if (k === 'pak' && !TPM_PAK_CLASS_IDS.includes(item.classId)) {
            return '<td class="py-2 px-2 text-center font-mono tabular-nums text-slate-300 bg-slate-50/40" title="Kolom 12 (PAK) tidak aktif untuk kelas ini">—</td>';
          }
          const val = item.semesterScoresSummary ? item.semesterScoresSummary[k] : null;
          const has = val !== null && val !== undefined;
          return `<td class="py-2 px-2 text-center font-mono tabular-nums ${k === 'pak' ? 'bg-cyan-50/30 ' : ''}${has ? 'font-semibold text-slate-800' : 'text-slate-300'}">${has ? val : '—'}</td>`;
        }).join('');
        const statusBadge = (item.hasSemesterScores || item.hasPreviousTka)
          ? '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-semibold">Siap Tarik</span>'
          : '<span class="text-[10px] text-slate-400">Belum ada nilai</span>';
        return `<tr class="hover:bg-slate-50/70">
          <td class="py-2 px-3 text-center font-mono text-slate-500">${idx + 1}</td>
          <td class="py-2 px-3"><div class="font-semibold text-slate-900">${tpmEsc(item.name)}</div><div class="text-[10px] font-mono text-slate-500">NIS ${tpmEsc(item.nis)}</div></td>
          <td class="py-2 px-2.5 text-slate-600 whitespace-nowrap">${tpmEsc(item.className)}</td>
          ${subCells}
          <td class="py-2 px-3 text-center whitespace-nowrap">${statusBadge}</td>
        </tr>`;
      }).join('');
      document.getElementById('tpm-table-wrap').classList.remove('hidden');
      document.getElementById('tpm-submit-btn').disabled = false;
    }
  } catch (err) {
    tpmPreviewItems = [];
    document.getElementById('tpm-error-text').textContent = err.message || 'Gagal memuat pratinjau data periode sumber.';
    document.getElementById('tpm-error').classList.remove('hidden');
  } finally {
    document.getElementById('tpm-loading-preview').classList.add('hidden');
  }
}

async function tpmSubmit() {
  if (!tpmSourceKey) return;
  const src = tpmGetSelectedSource();
  const isSame = Boolean(src && src.isActivePeriod);
  const pullSem = document.getElementById('tpm-pull-sem').checked;
  const carryTka = !isSame && document.getElementById('tpm-carry-tka').checked;
  if (!pullSem && !carryTka) {
    document.getElementById('tpm-error-text').textContent = 'Pilih minimal satu sumber data yang akan ditarik.';
    document.getElementById('tpm-error').classList.remove('hidden');
    return;
  }

  const meta = tpmGetSelectedScopeMeta();
  const checkedOw = document.querySelector('input[name="tpmOverwrite"]:checked');
  const overwriteMode = checkedOw ? checkedOw.value : 'overwrite';
  const targetSlot = document.getElementById('tpm-target-slot').value || 's1';

  const btn = document.getElementById('tpm-submit-btn');
  const lbl = document.getElementById('tpm-submit-label');
  btn.disabled = true;
  lbl.textContent = 'Menarik Data...';
  document.getElementById('tpm-error').classList.add('hidden');

  try {
    const res = await SKSD.post('tka_pull_from_semester', {
      sourcePeriodId: (src && src.periodId) ? src.periodId : (TPM_ACTIVE_ID || 'active'),
      sourceKey: tpmSourceKey,
      sourceSemesterFilter: tpmSemFilter,
      targetSlot,
      scope: meta.scope,
      classId: meta.scope === 'class' ? TPM_CLASS_ID : '',
      gradeLevel: meta.gradeLevel,
      pullSemesterScores: pullSem,
      carryOverPreviousTka: carryTka,
      overwriteMode,
    });
    SKSD.toast(res.message || 'Nilai berhasil ditarik.', 'success');
    window.location.reload();
  } catch (err) {
    document.getElementById('tpm-error-text').textContent = err.message || 'Gagal menarik data nilai dari Raport-Semester.';
    document.getElementById('tpm-error').classList.remove('hidden');
    btn.disabled = false;
    tpmUpdateSubmitLabel();
  }
}
</script>
