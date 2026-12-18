<?php
declare(strict_types=1);

$classes = $state['classes'];
$students = $state['students'];
$curhatList = $state['curhat'];
$categories = ['Akademik', 'Pertemanan', 'Keluarga', 'Motivasi', 'Lainnya'];
$moods = ['Cemas', 'Sedih', 'Lelah', 'Bingung', 'Berharap'];

$waitingCount = count(array_filter($curhatList, static fn (array $c): bool => ($c['status'] ?? '') === 'Menunggu'));
$repliedCount = count(array_filter($curhatList, static fn (array $c): bool => ($c['status'] ?? '') === 'Ditanggapi'));
$doneCount = count(array_filter($curhatList, static fn (array $c): bool => ($c['status'] ?? '') === 'Selesai'));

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

$defaultClassId = (string)($user['classId'] ?? '');
$defaultGradeLevel = '';
if ($defaultClassId !== '') {
    foreach ($classes as $c) {
        if (($c['id'] ?? '') === $defaultClassId) {
            $defaultGradeLevel = trim((string)($c['gradeLevel'] ?? '')) ?: 'Lainnya';
            break;
        }
    }
    if ($defaultGradeLevel === '') {
        $defaultClassId = '';
    }
}
$initialClassesForGrade = $defaultGradeLevel === ''
    ? []
    : array_values(array_filter($classes, static fn (array $c): bool => (trim((string)($c['gradeLevel'] ?? '')) ?: 'Lainnya') === $defaultGradeLevel));
$defaultStudentName = !empty($user['studentId']) ? ($user['name'] ?? '') : '';
$isLockClass = !empty($isLoginSelectionLocked) && $defaultClassId !== '';
$isLockStudentIdentity = !empty($isLoginSelectionLocked) && trim((string)$defaultStudentName) !== '';
?>
<div class="space-y-6">
  <!-- Header Top -->
  <div class="bg-gradient-to-r from-rose-50/90 via-white to-pink-50/80 border border-rose-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
    <div class="flex flex-wrap items-start justify-between gap-3 <?= $curhatSection === 'daftar' ? 'border-b border-rose-200/60 pb-4' : '' ?>">
      <div>
        <h2 class="text-xl font-bold text-slate-900">
          <?= $curhatSection === 'tulis' ? 'Ruang Curhat — Tulis Curhat Baru' : 'Ruang Curhat — Daftar Ruang Curhat' ?>
        </h2>
        <p class="text-sm text-slate-600 mt-1">
          <?= $curhatSection === 'tulis'
            ? 'Saluran komunikasi aman bagi siswa untuk menyampaikan kendala belajar, pertemanan, maupun perasaan secara terbuka atau anonim.'
            : 'Daftar pesan curhat siswa beserta status pemantauan, pencarian kelas, dan tanggapan dari wali kelas atau konselor BK.' ?>
        </p>
      </div>

      <a href="index.php?menu=<?= $curhatSection === 'tulis' ? 'curhat-daftar' : 'curhat-tulis' ?>" class="text-xs font-semibold text-rose-700 hover:text-rose-800 hover:underline whitespace-nowrap shrink-0 pt-1">
        <?= $curhatSection === 'tulis' ? 'Buka Daftar Ruang Curhat →' : '+ Tulis Curhat Baru' ?>
      </a>
    </div>

    <?php if ($curhatSection === 'daftar'): ?>
      <div class="inline-flex flex-wrap items-center gap-1 p-1 bg-rose-100/70 rounded-xl self-start">
        <button type="button" data-status="ALL" onclick="setCurhatStatus('ALL')" class="cur-st-btn px-3 py-1.5 text-xs font-semibold rounded-lg transition-colors whitespace-nowrap shrink-0 cursor-pointer bg-gradient-to-r from-rose-600 to-pink-600 text-white shadow-xs">
          Semua (<?= count($curhatList) ?>)
        </button>
        <button type="button" data-status="Menunggu" onclick="setCurhatStatus('Menunggu')" class="cur-st-btn px-3 py-1.5 text-xs font-semibold rounded-lg transition-colors whitespace-nowrap shrink-0 cursor-pointer text-rose-900 hover:bg-white/70">
          Menunggu
        </button>
        <button type="button" data-status="Ditanggapi" onclick="setCurhatStatus('Ditanggapi')" class="cur-st-btn px-3 py-1.5 text-xs font-semibold rounded-lg transition-colors whitespace-nowrap shrink-0 cursor-pointer text-rose-900 hover:bg-white/70">
          Ditanggapi
        </button>
        <button type="button" data-status="Selesai" onclick="setCurhatStatus('Selesai')" class="cur-st-btn px-3 py-1.5 text-xs font-semibold rounded-lg transition-colors whitespace-nowrap shrink-0 cursor-pointer text-rose-900 hover:bg-white/70">
          Selesai
        </button>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($curhatSection === 'tulis'): ?>
    <!-- SECTION 1: TULIS CURHAT BARU -->
    <form id="curhat-form" class="bg-white border border-rose-200/80 rounded-2xl overflow-hidden shadow-xs">
      <div class="h-1.5 w-full bg-gradient-to-r from-rose-500 via-pink-500 to-indigo-500"></div>
      <div class="p-6 space-y-4">
        <div class="flex flex-col gap-1.5 border-b border-slate-100 pb-3">
          <div class="flex items-center gap-2.5">
            <span class="p-2 rounded-lg bg-rose-100 text-rose-700 shrink-0">
              <i data-lucide="message-square-heart" class="w-4 h-4"></i>
            </span>
            <h3 class="text-base font-semibold text-slate-900">Tulis Curhat Baru</h3>
          </div>
          <div class="flex items-center gap-1.5 text-xs text-slate-500">
            <i data-lucide="lock" class="w-3.5 h-3.5 text-rose-500 shrink-0"></i>
            <span>Identitas dapat dirahasiakan (Anonim) &amp; dijaga wali kelas/BK</span>
          </div>
        </div>

        <div id="curhat-success" class="hidden text-xs text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl p-3 leading-relaxed"></div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <div class="flex items-center justify-between gap-2 mb-1.5">
              <label for="cur-grade-level" class="block text-xs font-semibold text-slate-700">1. Pilih Kelas Tingkat</label>
              <?php if ($isLockClass): ?>
                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                  <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                </span>
              <?php endif; ?>
            </div>
            <select id="cur-grade-level" onchange="onCurhatGradeChange()" <?= $isLockClass ? 'disabled' : '' ?> class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-rose-500">
              <?php if (!$isLockClass): ?>
                <option value="">-- Pilih Kelas Tingkat --</option>
              <?php endif; ?>
              <?php foreach ($gradeLevels as $gl): ?>
                <option value="<?= e($gl) ?>" <?= $defaultGradeLevel === $gl ? 'selected' : '' ?>><?= e($gl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div>
            <div class="flex items-center justify-between gap-2 mb-1.5">
              <label for="cur-class" class="block text-xs font-semibold text-slate-700">2. Pilih Kelas</label>
              <?php if ($isLockClass): ?>
                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                  <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                </span>
              <?php endif; ?>
            </div>
            <select id="cur-class" onchange="refreshCurhatStudentDatalist()" <?= ($defaultGradeLevel === '' || $isLockClass) ? 'disabled' : '' ?> class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-rose-500">
              <?php if ($defaultGradeLevel === ''): ?>
                <option value="">-- Pilih Kelas Tingkat Dulu --</option>
              <?php else: ?>
                <?php if (!$isLockClass): ?>
                  <option value="">-- Pilih Kelas --</option>
                <?php endif; ?>
                <?php foreach ($initialClassesForGrade as $c): ?>
                  <option value="<?= e($c['id']) ?>" <?= $defaultClassId === $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
              <?php endif; ?>
            </select>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Privasi Pengirim</label>
            <input type="hidden" id="cur-anon" value="1">
            <div class="grid grid-cols-2 gap-1.5 p-1 bg-rose-50 rounded-lg">
              <button type="button" id="cur-anon-yes" onclick="setCurhatAnon(true)" class="py-1.5 px-2 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer bg-gradient-to-r from-rose-600 to-pink-600 text-white shadow-xs">
                Kirim Anonim
              </button>
              <button type="button" id="cur-anon-no" onclick="setCurhatAnon(false)" class="py-1.5 px-2 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer text-rose-900 hover:bg-white/70">
                Tampilkan Nama
              </button>
            </div>
          </div>

          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Topik</label>
            <select id="cur-cat" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-rose-500">
              <?php foreach ($categories as $cat): ?><option value="<?= e($cat) ?>"><?= e($cat) ?></option><?php endforeach; ?>
            </select>
          </div>

          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Perasaan</label>
            <select id="cur-mood" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-rose-500">
              <?php foreach ($moods as $m): ?><option value="<?= e($m) ?>" <?= $m === 'Berharap' ? 'selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>

        <div id="cur-name-wrap" class="hidden">
          <div class="flex items-center justify-between gap-2 sm:max-w-md mb-1.5">
            <label for="cur-name" class="block text-xs font-semibold text-slate-700">Nama Siswa</label>
            <?php if ($isLockStudentIdentity): ?>
              <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
              </span>
            <?php endif; ?>
          </div>
          <input id="cur-name" type="text" list="curhat-student-options" value="<?= e($defaultStudentName) ?>" <?= $isLockStudentIdentity ? 'readonly disabled' : '' ?> placeholder="Ketik atau pilih nama kamu..." class="w-full sm:max-w-md px-3 py-2 text-sm border border-slate-300 rounded-lg disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-rose-500">
          <datalist id="curhat-student-options"></datalist>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Cerita atau Keluh Kesah</label>
          <textarea id="cur-msg" rows="3" required placeholder="Ceritakan apa yang sedang kamu alami atau rasakan di kelas maupun di rumah..." class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-rose-500"></textarea>
        </div>

        <div class="flex justify-end">
          <button type="submit" id="cur-submit-btn" class="inline-flex items-center justify-center gap-2 px-5 py-2.5 text-sm font-semibold text-white bg-gradient-to-r from-rose-600 to-pink-600 hover:from-rose-700 hover:to-pink-700 disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer">
            <i data-lucide="send" class="w-4 h-4"></i>
            Kirim ke Ruang Curhat
          </button>
        </div>
      </div>
    </form>
  <?php else: ?>
    <!-- SECTION 2: DAFTAR RUANG CURHAT -->
    <div class="space-y-6">
      <!-- 3-Column Summary Strip -->
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-gradient-to-br from-amber-50/90 via-white to-orange-50/50 border border-amber-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 w-full bg-gradient-to-r from-amber-500 to-orange-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-amber-800">Menunggu Tanggapan</div>
            <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $waitingCount ?></div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-sky-50/90 via-white to-blue-50/50 border border-sky-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 w-full bg-gradient-to-r from-sky-500 to-blue-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-sky-800">Sudah Ditanggapi</div>
            <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $repliedCount ?></div>
          </div>
        </div>
        <div class="bg-gradient-to-br from-emerald-50/90 via-white to-teal-50/50 border border-emerald-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div class="h-1.5 w-full bg-gradient-to-r from-emerald-500 to-teal-500"></div>
          <div class="px-5 py-4">
            <div class="text-xs font-semibold text-emerald-800">Selesai</div>
            <div class="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1"><?= $doneCount ?></div>
          </div>
        </div>
      </div>

      <div class="space-y-4">
        <!-- Filter & Pencarian -->
        <div class="bg-white border border-rose-100 rounded-2xl p-4 sm:px-5 flex flex-col gap-3 shadow-xs">
          <div class="border-b border-rose-100 pb-3">
            <h3 class="text-base font-semibold text-slate-900">Daftar Ruang Curhat</h3>
            <p class="text-xs text-slate-500 mt-0.5">Menampilkan <span id="cur-shown-count"><?= count($curhatList) ?></span> pesan curhat siswa</p>
          </div>
          <div class="flex flex-wrap items-center gap-3">
            <div class="inline-flex items-center gap-1.5">
              <select id="cur-filter-cls" onchange="filterCurhatList()" <?= $isLockClass ? 'disabled' : '' ?> class="px-3 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-rose-500">
                <?php if ($isLockClass): ?>
                  <option value="<?= e($defaultClassId) ?>" selected><?= e($classMap[$defaultClassId] ?? 'Kelas') ?></option>
                <?php else: ?>
                  <option value="ALL" <?= $defaultClassId === '' ? 'selected' : '' ?>>Semua Kelas</option>
                  <?php foreach ($classes as $c): ?><option value="<?= e($c['id']) ?>" <?= $defaultClassId === $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
                <?php endif; ?>
              </select>
              <?php if ($isLockClass): ?>
                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                  <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
                </span>
              <?php endif; ?>
            </div>
            <div class="relative w-full sm:w-64">
              <i data-lucide="search" class="w-3.5 h-3.5 text-rose-500 absolute left-3 top-1/2 -translate-y-1/2"></i>
              <input id="cur-filter-search" type="text" oninput="filterCurhatList()" placeholder="Cari topik atau isi curhat..." class="w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-rose-500">
            </div>
          </div>
        </div>

        <!-- Cards -->
        <div id="cur-list" class="space-y-4">
          <?php foreach ($curhatList as $c):
            $clsName = $classMap[$c['classId'] ?? ''] ?? 'Kelas';
            $st = $c['status'] ?? 'Menunggu';
            $topBar = $st === 'Menunggu' ? 'from-amber-400 to-orange-500' : ($st === 'Ditanggapi' ? 'from-sky-500 to-blue-600' : 'from-emerald-500 to-teal-500');
            $stColor = $st === 'Menunggu' ? 'text-amber-700' : ($st === 'Ditanggapi' ? 'text-blue-700' : 'text-emerald-700');
            $stLabel = $st === 'Menunggu' ? 'Menunggu Tanggapan' : ($st === 'Ditanggapi' ? 'Sudah Ditanggapi' : 'Selesai');
            $searchBlob = strtolower(($c['message'] ?? '') . ' ' . ($c['studentName'] ?? '') . ' ' . ($c['category'] ?? ''));
          ?>
            <article class="cur-card bg-white border border-slate-200/90 rounded-2xl overflow-hidden shadow-xs" data-status="<?= e($st) ?>" data-class-id="<?= e($c['classId'] ?? '') ?>" data-search="<?= e($searchBlob) ?>">
              <div class="h-1 w-full bg-gradient-to-r <?= $topBar ?>"></div>
              <div class="p-6 space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-2">
                  <div>
                    <div class="text-xs text-slate-500">
                      <span class="font-semibold text-rose-700"><?= e($c['category']) ?></span> ·
                      Perasaan: <?= e($c['mood']) ?> · <?= e($clsName) ?> · <?= e($c['createdAt']) ?>
                    </div>
                    <h4 class="text-base font-bold text-slate-900 mt-1">
                      <?= !empty($c['isAnonymous']) ? 'Siswa Anonim' : e($c['studentName']) ?>
                    </h4>
                  </div>

                  <div class="flex items-center gap-2 shrink-0">
                    <span class="text-xs font-semibold <?= $stColor ?>"><?= $stLabel ?></span>
                    <?php if ($isAdmin): ?>
                      <button type="button" onclick="deleteCurhat('<?= e($c['id']) ?>')" title="Hapus curhat" class="p-1.5 text-rose-600 hover:bg-rose-50 rounded-md transition-colors cursor-pointer">
                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                      </button>
                    <?php endif; ?>
                  </div>
                </div>

                <p class="text-sm text-slate-800 leading-relaxed whitespace-pre-line"><?= e($c['message']) ?></p>

                <?php if (!empty($c['teacherReply'])): ?>
                  <div id="cur-reply-display-<?= e($c['id']) ?>" class="bg-gradient-to-br from-indigo-50/70 to-sky-50/50 border border-indigo-100 rounded-xl p-4 space-y-1">
                    <div class="text-xs font-semibold text-indigo-800">
                      Tanggapan Wali Kelas / Konselor<?= !empty($c['repliedAt']) ? ' · ' . e($c['repliedAt']) : '' ?>
                    </div>
                    <p class="text-sm text-slate-700 leading-relaxed whitespace-pre-line"><?= e($c['teacherReply']) ?></p>
                  </div>
                <?php endif; ?>

                <?php if ($role === 'guru'): ?>
                  <div class="border-t border-slate-100 pt-3">
                    <div id="cur-reply-bar-<?= e($c['id']) ?>" class="flex flex-wrap items-center justify-end gap-2">
                      <button type="button" onclick="toggleCurhatReply('<?= e($c['id']) ?>', true)" class="px-3.5 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition-colors cursor-pointer">
                        <?= !empty($c['teacherReply']) ? 'Ubah Tanggapan' : 'Tulis Tanggapan' ?>
                      </button>
                      <?php if ($st !== 'Selesai'): ?>
                        <button type="button" onclick="sendCurhatReply('<?= e($c['id']) ?>', 'Selesai', <?= json_encode($c['teacherReply'] ?? '') ?>)" class="px-3.5 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg transition-colors cursor-pointer">
                          Tandai Selesai
                        </button>
                      <?php endif; ?>
                    </div>

                    <div id="cur-reply-editor-<?= e($c['id']) ?>" class="hidden space-y-3 pt-1">
                      <label class="block text-xs font-semibold text-slate-700">Tanggapan Guru / Konselor BK</label>
                      <textarea id="cur-reply-text-<?= e($c['id']) ?>" rows="3" placeholder="Tulis respons yang suportif, solutif, dan menjaga kerahasiaan siswa..." class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600"><?= e($c['teacherReply'] ?? '') ?></textarea>
                      <div class="flex flex-wrap items-center justify-end gap-2">
                        <button type="button" onclick="toggleCurhatReply('<?= e($c['id']) ?>', false)" class="px-3.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer">Batal</button>
                        <button type="button" onclick="sendCurhatReply('<?= e($c['id']) ?>', 'Ditanggapi')" class="px-3.5 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-700 hover:to-blue-700 rounded-lg transition-colors cursor-pointer">Kirim Tanggapan</button>
                        <button type="button" onclick="sendCurhatReply('<?= e($c['id']) ?>', 'Selesai')" class="px-3.5 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg transition-colors cursor-pointer">Kirim &amp; Selesai</button>
                      </div>
                    </div>
                  </div>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>

          <div id="cur-empty-box" class="<?= count($curhatList) > 0 ? 'hidden ' : '' ?>bg-white border border-slate-200 rounded-2xl p-12 text-center text-sm text-slate-500">
            Belum ada pesan curhat yang sesuai dengan filter.
          </div>
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>

<script>
const CUR_CLASSES = <?= json_encode(array_map(static fn (array $c): array => [
    'id' => (string)($c['id'] ?? ''),
    'name' => (string)($c['name'] ?? ''),
    'gradeLevel' => trim((string)($c['gradeLevel'] ?? '')) ?: 'Lainnya',
], $classes), JSON_UNESCAPED_UNICODE) ?>;
const CUR_STUDENTS = <?= json_encode($students, JSON_UNESCAPED_UNICODE) ?>;
const CUR_LOCK_CLASS = <?= $isLockClass ? 'true' : 'false' ?>;
let curStatusFilter = 'ALL';

function onCurhatGradeChange() {
  if (CUR_LOCK_CLASS) return;
  const gradeEl = document.getElementById('cur-grade-level');
  const clsEl = document.getElementById('cur-class');
  if (!gradeEl || !clsEl) return;
  const grade = gradeEl.value;
  clsEl.innerHTML = '';

  if (!grade) {
    clsEl.disabled = true;
    const opt = document.createElement('option');
    opt.value = '';
    opt.textContent = '-- Pilih Kelas Tingkat Dulu --';
    clsEl.appendChild(opt);
    refreshCurhatStudentDatalist();
    return;
  }

  const list = grade === 'ALL' ? CUR_CLASSES : CUR_CLASSES.filter((c) => c.gradeLevel === grade);
  if (list.length === 0) {
    clsEl.disabled = true;
    const opt = document.createElement('option');
    opt.value = '';
    opt.textContent = 'Belum ada kelas';
    clsEl.appendChild(opt);
  } else {
    clsEl.disabled = false;
    const defOpt = document.createElement('option');
    defOpt.value = '';
    defOpt.textContent = '-- Pilih Kelas --';
    clsEl.appendChild(defOpt);
    list.forEach((c) => {
      const opt = document.createElement('option');
      opt.value = c.id;
      opt.textContent = c.name;
      clsEl.appendChild(opt);
    });
  }
  refreshCurhatStudentDatalist();
}

function refreshCurhatStudentDatalist() {
  const dl = document.getElementById('curhat-student-options');
  const clsSel = document.getElementById('cur-class');
  if (!dl || !clsSel) return;
  const cid = clsSel.value;
  dl.innerHTML = cid
    ? CUR_STUDENTS
        .filter((s) => s.classId === cid && s.status === 'Aktif')
        .map((s) => `<option value="${String(s.name).replace(/"/g, '&quot;')}"></option>`)
        .join('')
    : '';
}
refreshCurhatStudentDatalist();

function setCurhatAnon(anon) {
  document.getElementById('cur-anon').value = anon ? '1' : '0';
  document.getElementById('cur-name-wrap').classList.toggle('hidden', anon);
  const yesBtn = document.getElementById('cur-anon-yes');
  const noBtn = document.getElementById('cur-anon-no');
  const act = 'py-1.5 px-2 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer bg-gradient-to-r from-rose-600 to-pink-600 text-white shadow-xs';
  const idle = 'py-1.5 px-2 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer text-rose-900 hover:bg-white/70';
  yesBtn.className = anon ? act : idle;
  noBtn.className = !anon ? act : idle;
}

document.getElementById('curhat-form')?.addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const isAnon = document.getElementById('cur-anon').value === '1';
  const nameVal = document.getElementById('cur-name')?.value.trim() || '';
  const classVal = document.getElementById('cur-class')?.value || '';
  const msgVal = document.getElementById('cur-msg').value.trim();
  if (!classVal) {
    SKSD.toast('Silakan pilih kelas tingkat dan kelas terlebih dahulu.', 'warning');
    return;
  }
  if (!msgVal) return;
  const btn = document.getElementById('cur-submit-btn');
  btn.disabled = true;
  try {
    await SKSD.post('curhat_create', {
      studentName: isAnon ? 'Siswa Anonim' : (nameVal || 'Siswa'),
      isAnonymous: isAnon,
      classId: classVal,
      category: document.getElementById('cur-cat').value,
      mood: document.getElementById('cur-mood').value,
      message: msgVal,
    });
    document.getElementById('cur-msg').value = '';
    const suc = document.getElementById('curhat-success');
    suc.textContent = 'Ceritamu berhasil dikirim ke ruang aman wali kelas & konselor. Terima kasih sudah berani bercerita.';
    suc.classList.remove('hidden');
    SKSD.toast('Curhat berhasil dikirim.', 'success');
  } catch (err) {
    SKSD.toast(err.message || 'Gagal mengirim curhat.', 'error');
  } finally {
    btn.disabled = false;
  }
});

function setCurhatStatus(st) {
  curStatusFilter = st;
  document.querySelectorAll('.cur-st-btn').forEach((btn) => {
    const active = btn.dataset.status === st;
    btn.className = 'cur-st-btn px-3 py-1.5 text-xs font-semibold rounded-lg transition-colors whitespace-nowrap shrink-0 cursor-pointer ' +
      (active ? 'bg-gradient-to-r from-rose-600 to-pink-600 text-white shadow-xs' : 'text-rose-900 hover:bg-white/70');
  });
  filterCurhatList();
}

function filterCurhatList() {
  const cls = document.getElementById('cur-filter-cls')?.value || 'ALL';
  const q = (document.getElementById('cur-filter-search')?.value || '').trim().toLowerCase();
  let visible = 0;
  document.querySelectorAll('#cur-list .cur-card').forEach((el) => {
    const okSt = curStatusFilter === 'ALL' || el.dataset.status === curStatusFilter;
    const okCls = cls === 'ALL' || el.dataset.classId === cls;
    const okQ = !q || (el.dataset.search || '').includes(q);
    const show = okSt && okCls && okQ;
    el.classList.toggle('hidden', !show);
    if (show) visible++;
  });
  const cntEl = document.getElementById('cur-shown-count');
  if (cntEl) cntEl.textContent = String(visible);
  const emptyEl = document.getElementById('cur-empty-box');
  if (emptyEl) emptyEl.classList.toggle('hidden', visible > 0);
}

function toggleCurhatReply(id, open) {
  document.getElementById('cur-reply-bar-' + id)?.classList.toggle('hidden', open);
  document.getElementById('cur-reply-display-' + id)?.classList.toggle('hidden', open);
  document.getElementById('cur-reply-editor-' + id)?.classList.toggle('hidden', !open);
}

async function sendCurhatReply(id, status, fallbackReply = null) {
  const ta = document.getElementById('cur-reply-text-' + id);
  const text = fallbackReply !== null ? fallbackReply : (ta ? ta.value : '');
  try {
    await SKSD.post('curhat_reply', { id, teacherReply: text, status });
    SKSD.toast('Tanggapan berhasil disimpan.', 'success');
    window.location.reload();
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menyimpan tanggapan.', 'error');
  }
}

function deleteCurhat(id) {
  SKSD.confirmModal({
    title: 'Hapus Pesan Curhat',
    message: 'Hapus pesan curhat ini? Data yang dihapus dapat dipulihkan dari menu Backup & Restore.',
    confirmText: 'Hapus',
    danger: true,
    onConfirm: async () => {
      await SKSD.post('curhat_delete', { id });
      SKSD.toast('Pesan curhat dipindahkan ke arsip penghapusan.', 'success');
      window.location.reload();
    },
  });
}

if (document.getElementById('cur-filter-cls')) {
  filterCurhatList();
}
</script>
