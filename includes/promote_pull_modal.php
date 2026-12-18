<?php
declare(strict_types=1);

$ppmAcademicYears = is_array($state['academicYears'] ?? null) ? $state['academicYears'] : [];
$ppmActiveYearId = (string)($state['activeAcademicYearId'] ?? '');
$ppmActiveYear = (string)($state['activeAcademicYear'] ?? '2026/2027');
$ppmClassCount = count(is_array($state['classes'] ?? null) ? $state['classes'] : []);
$ppmStudentCount = count(is_array($state['students'] ?? null) ? $state['students'] : []);
?>
<!-- Modal Tarik Data Kelas & Siswa (Naik Kelas Otomatis) -->
<div id="promote-pull-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
  <div class="w-full max-w-4xl bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">
    <div class="px-6 py-4 bg-gradient-to-r from-indigo-50 via-white to-teal-50 border-b border-slate-200 flex items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center shrink-0">
          <i data-lucide="database-zap" class="w-5 h-5"></i>
        </div>
        <div>
          <h3 class="text-base font-bold text-slate-900">Tarik Data Kelas &amp; Siswa (Naik Kelas Otomatis)</h3>
          <p class="text-xs text-slate-600 mt-0.5">
            Tarik data dari periode sebelumnya ke tahun pelajaran aktif
            <span class="font-semibold text-indigo-700"><?= e($ppmActiveYear) ?></span>.
            Kelas VII → VIII, VIII → IX, dan kelas IX terhapus otomatis.
          </p>
        </div>
      </div>
      <button type="button" onclick="ppmCloseModal()" aria-label="Tutup" class="p-1.5 text-slate-400 hover:text-slate-600 hover:bg-slate-100 rounded-lg cursor-pointer">
        <i data-lucide="x" class="w-5 h-5"></i>
      </button>
    </div>

    <div class="p-5 sm:p-6 overflow-y-auto space-y-4">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="bg-slate-50 border border-slate-200 rounded-xl p-3.5">
          <label for="ppm-source-period" class="block text-xs font-semibold text-slate-700 mb-1.5">
            Ambil Data Dari Periode Tahun Pelajaran
          </label>
          <select id="ppm-source-period" onchange="ppmOnSourceChange()" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500">
            <?php foreach ($ppmAcademicYears as $p):
              $pid = (string)($p['id'] ?? '');
              $st = is_array($p['stats'] ?? null) ? $p['stats'] : null;
              $stTxt = $st ? (" — " . (int)($st['classes'] ?? 0) . " kelas, " . (int)($st['students'] ?? 0) . " siswa") : '';
            ?>
              <option value="<?= e($pid) ?>">
                <?= e((string)($p['year'] ?? '')) ?> · Semester <?= e((string)($p['semester'] ?? 'Ganjil')) ?><?= $pid === $ppmActiveYearId ? ' (Periode Aktif Saat Ini)' : '' ?><?= e($stTxt) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <p id="ppm-source-hint" class="text-[11px] text-slate-500 mt-1.5"></p>
        </div>

        <div class="bg-slate-50 border border-slate-200 rounded-xl p-3.5 space-y-2.5">
          <label class="flex items-start gap-2.5 cursor-pointer select-none">
            <input id="ppm-auto-delete" type="checkbox" checked onchange="ppmToggleAutoDelete(this.checked)" class="mt-0.5 rounded border-slate-300 text-rose-600 focus:ring-rose-500">
            <span class="text-xs text-slate-800">
              <span class="font-semibold block">Hapus otomatis kelas tingkat akhir (Kelas IX / XII / VI)</span>
              <span class="text-[11px] text-slate-500">Kelas tingkat akhir beserta siswa di dalamnya otomatis tidak dibawa ke tahun baru.</span>
            </span>
          </label>

          <div id="ppm-merge-mode-box" class="hidden pt-2 border-t border-slate-200">
            <div class="text-[11px] font-semibold text-slate-700 mb-1">
              Mode Penarikan ke Periode Aktif (<?= $ppmClassCount ?> kelas, <?= $ppmStudentCount ?> siswa saat ini):
            </div>
            <div class="flex flex-wrap gap-3 text-xs">
              <label class="inline-flex items-center gap-1.5 cursor-pointer">
                <input type="radio" name="ppmMergeMode" value="replace" checked class="text-indigo-600">
                <span class="text-slate-700 font-medium">Ganti Data Aktif</span>
              </label>
              <label class="inline-flex items-center gap-1.5 cursor-pointer">
                <input type="radio" name="ppmMergeMode" value="merge" class="text-indigo-600">
                <span class="text-slate-700 font-medium">Gabungkan</span>
              </label>
            </div>
          </div>
        </div>
      </div>

      <div id="ppm-error" class="hidden rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs text-rose-800 flex items-center gap-2">
        <i data-lucide="alert-triangle" class="w-4 h-4 shrink-0"></i>
        <span id="ppm-error-text"></span>
      </div>

      <div class="border border-slate-200 rounded-xl overflow-hidden">
        <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2">
          <span id="ppm-preview-title" class="text-xs font-bold text-slate-800">Pratinjau Pemetaan Kenaikan Kelas</span>
          <span class="text-[11px] text-slate-500">Nama kelas dan tingkat tujuan dapat disesuaikan langsung di tabel</span>
        </div>

        <div id="ppm-loading" class="hidden py-10 flex items-center justify-center gap-2 text-xs text-slate-500">
          Memuat daftar kelas dan siswa...
        </div>
        <div id="ppm-empty" class="hidden py-10 text-center text-xs text-slate-500">
          Tidak ada data kelas pada periode sumber yang dipilih.
        </div>
        <div id="ppm-table-wrap" class="hidden overflow-x-auto max-h-[340px]">
          <table class="w-full text-left text-xs">
            <thead class="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200 sticky top-0 z-10">
              <tr>
                <th class="py-2.5 px-3">Kelas Sumber</th>
                <th class="py-2.5 px-3 text-center">Siswa</th>
                <th class="py-2.5 px-3">Aksi</th>
                <th class="py-2.5 px-3">Tingkat Tujuan</th>
                <th class="py-2.5 px-3">Nama Kelas Tujuan</th>
              </tr>
            </thead>
            <tbody id="ppm-tbody" class="divide-y divide-slate-100"></tbody>
          </table>
        </div>
      </div>

      <div id="ppm-summary-bar" class="hidden rounded-xl bg-indigo-50/70 border border-indigo-200 px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-xs"></div>
    </div>

    <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2.5">
      <button type="button" onclick="ppmCloseModal()" class="px-4 py-2 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-xl cursor-pointer">Batal</button>
      <button type="button" id="ppm-submit-btn" onclick="ppmSubmit()" class="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 to-teal-600 hover:from-indigo-700 hover:to-teal-700 disabled:opacity-50 rounded-xl shadow-xs cursor-pointer">
        <i data-lucide="database-zap" class="w-4 h-4"></i>
        <span id="ppm-submit-label">Tarik &amp; Proses Naik Kelas</span>
      </button>
    </div>
  </div>
</div>

<script>
const PPM_YEARS = <?= json_encode($ppmAcademicYears, JSON_UNESCAPED_UNICODE) ?>;
const PPM_ACTIVE_ID = <?= json_encode($ppmActiveYearId, JSON_UNESCAPED_UNICODE) ?>;
const PPM_CURR_CLS = <?= (int)$ppmClassCount ?>;
const PPM_CURR_STU = <?= (int)$ppmStudentCount ?>;

const PPM_RANK_LABELS = {
  1:'Kelas I',2:'Kelas II',3:'Kelas III',4:'Kelas IV',5:'Kelas V',6:'Kelas VI',
  7:'Kelas VII',8:'Kelas VIII',9:'Kelas IX',10:'Kelas X',11:'Kelas XI',12:'Kelas XII'
};
const PPM_RANK_ROMAN = {
  1:'I',2:'II',3:'III',4:'IV',5:'V',6:'VI',
  7:'VII',8:'VIII',9:'IX',10:'X',11:'XI',12:'XII'
};
const PPM_TOKENS = {
  '1':1,i:1,'2':2,ii:2,'3':3,iii:3,'4':4,iv:4,'5':5,v:5,'6':6,vi:6,
  '7':7,vii:7,'8':8,viii:8,'9':9,ix:9,'10':10,x:10,'11':11,xi:11,'12':12,xii:12
};

let ppmRows = [];
let ppmAutoDelete = true;

function ppmEsc(v) {
  return String(v ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function ppmDetectRank(gradeLevel, className) {
  const m1 = String(gradeLevel || '').trim().match(/^(?:kelas\s+)?(xii|xi|ix|viii|vii|iii|iv|vi|ii|x|v|i|12|11|10|9|8|7|6|5|4|3|2|1)\b/i);
  if (m1) return PPM_TOKENS[m1[1].toLowerCase()] ?? null;
  const m2 = String(className || '').trim().match(/^(?:kelas\s+)?(xii|xi|ix|viii|vii|iii|iv|vi|ii|x|v|i|12|11|10|9|8|7|6|5|4|3|2|1)(?=[\s\-._/A-Za-z]|$)/i);
  if (m2) return PPM_TOKENS[m2[1].toLowerCase()] ?? null;
  return null;
}

function ppmIsTerminal(rank, allRanks) {
  if (rank === null) return false;
  if (rank === 9 || rank === 12) return true;
  if (rank === 6 && !allRanks.some((r) => r >= 7)) return true;
  return false;
}

function ppmPromoteClassName(className, curRank, nextRank) {
  const curRom = PPM_RANK_ROMAN[curRank];
  const nxtRom = PPM_RANK_ROMAN[nextRank];
  if (curRom && nxtRom) {
    const re = new RegExp(`(^|[\\s\\-._/])${curRom}(?=[\\s\\-._/A-Za-z]|$)`, 'i');
    if (re.test(className)) return className.replace(re, (_, pre) => `${pre}${nxtRom}`);
  }
  const numRe = new RegExp(`(^|[\\s\\-._/])${curRank}(?=[\\s\\-._/A-Za-z]|$)`);
  if (numRe.test(className)) return className.replace(numRe, (_, pre) => `${pre}${nextRank}`);
  return className;
}

function ppmPickDefaultSourceId() {
  if (!PPM_YEARS.length) return PPM_ACTIVE_ID || '';
  const nonAct = PPM_YEARS.filter((p) => p.id !== PPM_ACTIVE_ID);
  const withData = nonAct.find((p) => ((p.stats?.classes || 0) > 0 || (p.stats?.students || 0) > 0));
  return withData?.id || nonAct[0]?.id || PPM_ACTIVE_ID || PPM_YEARS[0].id;
}

function openPromotePullModal() {
  const sel = document.getElementById('ppm-source-period');
  if (sel) sel.value = ppmPickDefaultSourceId();
  ppmAutoDelete = true;
  const chk = document.getElementById('ppm-auto-delete');
  if (chk) chk.checked = true;
  document.querySelectorAll('input[name="ppmMergeMode"]').forEach((r) => { r.checked = r.value === 'replace'; });
  document.getElementById('ppm-error').classList.add('hidden');
  document.getElementById('promote-pull-modal').classList.remove('hidden');
  ppmOnSourceChange();
}

function ppmCloseModal() {
  document.getElementById('promote-pull-modal').classList.add('hidden');
}

async function ppmOnSourceChange() {
  const srcId = document.getElementById('ppm-source-period').value;
  const isSame = srcId === PPM_ACTIVE_ID;
  document.getElementById('ppm-source-hint').textContent = isSame
    ? 'Memproses kenaikan tingkat langsung pada data periode aktif.'
    : 'Menarik kelas & siswa dari snapshot periode terpilih ke periode aktif.';
  const mergeBox = document.getElementById('ppm-merge-mode-box');
  if (mergeBox) mergeBox.classList.toggle('hidden', isSame || (PPM_CURR_CLS === 0 && PPM_CURR_STU === 0));

  document.getElementById('ppm-loading').classList.remove('hidden');
  document.getElementById('ppm-empty').classList.add('hidden');
  document.getElementById('ppm-table-wrap').classList.add('hidden');
  document.getElementById('ppm-summary-bar').classList.add('hidden');
  document.getElementById('ppm-error').classList.add('hidden');
  document.getElementById('ppm-submit-btn').disabled = true;

  try {
    const res = await SKSD.get('academic_years_master_preview', { id: srcId });
    document.getElementById('ppm-preview-title').textContent = `Pratinjau Pemetaan Kenaikan Kelas (${res.year} · ${res.semester})`;
    const classes = Array.isArray(res.classes) ? res.classes : [];
    const students = Array.isArray(res.students) ? res.students : [];
    const ranks = classes.map((c) => ppmDetectRank(c.gradeLevel, c.name)).filter((r) => r !== null);
    const cntMap = {};
    students.forEach((s) => {
      if (s.status === 'Lulus') return;
      cntMap[s.classId] = (cntMap[s.classId] || 0) + 1;
    });

    ppmRows = classes.map((cls) => {
      const rank = ppmDetectRank(cls.gradeLevel, cls.name);
      const terminal = ppmIsTerminal(rank, ranks);
      let action = 'keep';
      let targetGradeLevel = cls.gradeLevel || '';
      let targetClassName = cls.name || '';
      if (terminal) {
        action = ppmAutoDelete ? 'delete' : 'keep';
      } else if (rank !== null && PPM_RANK_LABELS[rank + 1]) {
        const nxt = rank + 1;
        action = 'promote';
        targetGradeLevel = PPM_RANK_LABELS[nxt];
        targetClassName = ppmPromoteClassName(cls.name || '', rank, nxt);
      }
      return {
        sourceClassId: cls.id,
        sourceClassName: cls.name || '',
        sourceGradeLevel: cls.gradeLevel || '',
        studentCount: cntMap[cls.id] || 0,
        detectedRank: rank,
        isTerminal: terminal,
        action,
        targetGradeLevel,
        targetClassName,
      };
    });
    ppmRenderRows();
  } catch (err) {
    ppmRows = [];
    document.getElementById('ppm-error-text').textContent = err.message || 'Gagal memuat data periode sumber.';
    document.getElementById('ppm-error').classList.remove('hidden');
    ppmRenderRows();
  } finally {
    document.getElementById('ppm-loading').classList.add('hidden');
  }
}

function ppmToggleAutoDelete(checked) {
  ppmAutoDelete = Boolean(checked);
  ppmRows.forEach((r) => {
    if (r.isTerminal) r.action = ppmAutoDelete ? 'delete' : 'keep';
  });
  ppmRenderRows();
}

function ppmUpdateRowAction(idx, action) {
  const row = ppmRows[idx];
  if (!row) return;
  row.action = action;
  if (action === 'promote' && row.detectedRank !== null && !row.isTerminal) {
    const nxt = row.detectedRank + 1;
    if (PPM_RANK_LABELS[nxt]) {
      row.targetGradeLevel = PPM_RANK_LABELS[nxt];
      row.targetClassName = ppmPromoteClassName(row.sourceClassName, row.detectedRank, nxt);
    }
  } else if (action === 'keep') {
    row.targetGradeLevel = row.sourceGradeLevel;
    row.targetClassName = row.sourceClassName;
  }
  ppmRenderRows();
}

function ppmRenderRows() {
  const emptyBox = document.getElementById('ppm-empty');
  const tblWrap = document.getElementById('ppm-table-wrap');
  const tbody = document.getElementById('ppm-tbody');
  const sumBar = document.getElementById('ppm-summary-bar');
  const submitBtn = document.getElementById('ppm-submit-btn');

  if (!ppmRows.length) {
    emptyBox.classList.remove('hidden');
    tblWrap.classList.add('hidden');
    sumBar.classList.add('hidden');
    submitBtn.disabled = true;
    return;
  }

  emptyBox.classList.add('hidden');
  tblWrap.classList.remove('hidden');
  submitBtn.disabled = false;

  let promotedClasses = 0, keptOrPromotedClasses = 0, deletedClasses = 0, movedStudents = 0, deletedStudents = 0;

  tbody.innerHTML = ppmRows.map((row, idx) => {
    const isDel = row.action === 'delete';
    if (isDel) {
      deletedClasses++;
      deletedStudents += row.studentCount;
    } else {
      keptOrPromotedClasses++;
      if (row.action === 'promote') promotedClasses++;
      movedStudents += row.studentCount;
    }
    const rowBg = isDel ? 'bg-rose-50/60' : (row.action === 'promote' ? 'bg-emerald-50/30' : 'bg-white');
    const selCls = isDel
      ? 'border-rose-300 bg-rose-50 text-rose-800'
      : (row.action === 'promote' ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-slate-300 bg-white text-slate-700');

    return `<tr class="${rowBg}">
      <td class="py-2.5 px-3">
        <div class="font-semibold text-slate-900">${ppmEsc(row.sourceClassName)}</div>
        <div class="text-[11px] text-slate-500">${ppmEsc(row.sourceGradeLevel)}</div>
      </td>
      <td class="py-2.5 px-3 text-center">
        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-mono font-medium">${row.studentCount}</span>
      </td>
      <td class="py-2.5 px-3">
        <select onchange="ppmUpdateRowAction(${idx}, this.value)" class="rounded-lg border px-2.5 py-1.5 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500 ${selCls}">
          ${(!row.isTerminal && row.detectedRank !== null) ? `<option value="promote" ${row.action==='promote'?'selected':''}>Naik Tingkat</option>` : ''}
          <option value="keep" ${row.action==='keep'?'selected':''}>Tetap / Pertahankan</option>
          <option value="delete" ${row.action==='delete'?'selected':''}>Hapus Otomatis</option>
        </select>
      </td>
      <td class="py-2.5 px-3">
        ${isDel
          ? `<span class="inline-flex items-center gap-1 text-[11px] font-semibold text-rose-700">Dihapus otomatis (Tingkat Akhir)</span>`
          : `<input type="text" value="${ppmEsc(row.targetGradeLevel)}" oninput="ppmRows[${idx}].targetGradeLevel = this.value" class="w-32 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500">`
        }
      </td>
      <td class="py-2.5 px-3">
        ${isDel
          ? `<span class="text-[11px] text-rose-600 line-through">${ppmEsc(row.sourceClassName)}</span>`
          : `<input type="text" value="${ppmEsc(row.targetClassName)}" oninput="ppmRows[${idx}].targetClassName = this.value" class="w-36 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-indigo-500">`
        }
      </td>
    </tr>`;
  }).join('');

  sumBar.innerHTML = `<div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-indigo-950 font-medium">
    <span class="text-emerald-800">${promotedClasses} kelas naik tingkat</span>
    <span class="text-indigo-800">${keptOrPromotedClasses} kelas aktif &amp; ${movedStudents} siswa ditarik</span>
    ${deletedClasses > 0 ? `<span class="text-rose-700">${deletedClasses} kelas akhir (${deletedStudents} siswa) terhapus otomatis</span>` : ''}
  </div>`;
  sumBar.classList.remove('hidden');
}

async function ppmSubmit() {
  if (!ppmRows.length) return;
  const srcId = document.getElementById('ppm-source-period').value;
  const isSame = srcId === PPM_ACTIVE_ID;
  const checkedMode = document.querySelector('input[name="ppmMergeMode"]:checked');
  const mergeMode = isSame ? 'replace' : (checkedMode ? checkedMode.value : 'replace');

  const btn = document.getElementById('ppm-submit-btn');
  const lbl = document.getElementById('ppm-submit-label');
  btn.disabled = true;
  lbl.textContent = 'Memproses...';
  document.getElementById('ppm-error').classList.add('hidden');

  try {
    const res = await SKSD.post('classes_promote_pull', {
      sourcePeriodId: srcId,
      mergeMode,
      mappings: ppmRows.map((r) => ({
        sourceClassId: r.sourceClassId,
        action: r.action,
        targetGradeLevel: (r.targetGradeLevel || '').trim() || r.sourceGradeLevel,
        targetClassName: (r.targetClassName || '').trim() || r.sourceClassName,
      })),
    });
    SKSD.toast(res.message || 'Data kelas & siswa berhasil ditarik.', 'success');
    window.location.reload();
  } catch (err) {
    document.getElementById('ppm-error-text').textContent = err.message || 'Gagal memproses tarik data naik kelas.';
    document.getElementById('ppm-error').classList.remove('hidden');
    btn.disabled = false;
    lbl.textContent = 'Tarik & Proses Naik Kelas';
  }
}
</script>
