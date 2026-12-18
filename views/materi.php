<?php
declare(strict_types=1);

$matSection = in_array((string)($matSection ?? 'materi'), ['materi', 'tugas', 'video', 'latihan'], true)
    ? (string)$matSection
    : 'materi';

$allMaterials = $state['materials'] ?? [];
$classes = $state['classes'] ?? [];
$subjectItems = $state['subjectItems'] ?? [];
$rawSubjects = $state['subjects'] ?? [];

$availableSubjects = [];
$seenSubj = [];
foreach ($subjectItems as $si) {
    if (($si['status'] ?? 'Aktif') !== 'Aktif') {
        continue;
    }
    $n = trim((string)($si['name'] ?? ''));
    if ($n !== '' && !isset($seenSubj[$n])) {
        $seenSubj[$n] = true;
        $availableSubjects[] = $n;
    }
}
if (count($availableSubjects) === 0) {
    foreach ($rawSubjects as $rs) {
        $n = trim((string)$rs);
        if ($n !== '' && !isset($seenSubj[$n])) {
            $seenSubj[$n] = true;
            $availableSubjects[] = $n;
        }
    }
}
if (count($availableSubjects) === 0) {
    $availableSubjects = ['Matematika'];
}

$matchesMatSection = static function (array $m, string $sec): bool {
    $t = (string)($m['type'] ?? 'Modul');
    if ($sec === 'tugas') {
        return $t === 'Tugas / LKPD';
    }
    if ($sec === 'video') {
        return $t === 'Video Penjelasan';
    }
    if ($sec === 'latihan') {
        return $t === 'Latihan Soal';
    }
    return !in_array($t, ['Tugas / LKPD', 'Video Penjelasan', 'Latihan Soal'], true);
};

$materials = array_values(array_filter(
    $allMaterials,
    static fn (array $m): bool => $matchesMatSection($m, $matSection)
));

$filterSubjects = $availableSubjects;
$seenFilterSubj = $seenSubj;
foreach ($materials as $m) {
    $ms = trim((string)($m['subject'] ?? ''));
    if ($ms !== '' && !isset($seenFilterSubj[$ms])) {
        $seenFilterSubj[$ms] = true;
        $filterSubjects[] = $ms;
    }
}

$classMap = [];
$classGradeMap = [];
foreach ($classes as $c) {
    $cid = (string)($c['id'] ?? '');
    if ($cid === '') continue;
    $classMap[$cid] = (string)($c['name'] ?? $cid);
    $classGradeMap[$cid] = trim((string)($c['gradeLevel'] ?? '')) ?: 'Lainnya';
}
$gradeLevels = getGradeLevelOptions($classes);
$preferredClassId = trim((string)($user['classId'] ?? ''));
$hasPreferredClass = $preferredClassId !== '' && isset($classMap[$preferredClassId]);
$isLockClass = !empty($isLoginSelectionLocked) && $hasPreferredClass;
$initialClassFilter = $hasPreferredClass ? $preferredClassId : 'ALL';
$initialGradeFilter = $isLockClass ? ($classGradeMap[$preferredClassId] ?? 'ALL') : 'ALL';

$formatTargetClassNames = static function (array $targetIds) use ($classMap): string {
    if (count($targetIds) === 0 || in_array('ALL', $targetIds, true)) {
        return 'Semua Kelas';
    }
    $names = [];
    foreach ($targetIds as $tid) {
        if (isset($classMap[$tid]) && $classMap[$tid] !== '') {
            $names[] = $classMap[$tid];
        }
    }
    return count($names) > 0 ? implode(', ', array_unique($names)) : 'Kelas';
};

$sectionCfgMap = [
    'materi' => [
        'title' => 'Materi Pembelajaran',
        'subtitle' => 'Kumpulan modul, ringkasan pelajaran, dan tautan belajar yang dapat dibaca siswa kapan saja.',
        'addBtn' => 'Unggah Materi Baru',
        'formTitleNew' => 'Publikasikan Materi Pembelajaran',
        'formTitleEdit' => 'Edit Materi Pembelajaran',
        'submitNew' => 'Publikasikan Materi',
        'submitEdit' => 'Simpan Perubahan',
        'titleLabel' => 'Judul Materi',
        'titlePlaceholder' => 'Misal: Bab 3 Fungsi Kuadrat dan Grafik Parabola',
        'urlLabel' => 'Tautan Eksternal / PDF (Opsional)',
        'urlPlaceholder' => 'https://...',
        'urlRequired' => false,
        'summaryLabel' => 'Ringkasan Singkat',
        'summaryPlaceholder' => 'Deskripsi singkat 1–2 kalimat agar siswa cepat memahami isi materi.',
        'contentLabel' => 'Isi / Catatan Materi Lengkap',
        'contentPlaceholder' => 'Tulis poin-poin inti materi, langkah pengerjaan, atau instruksi belajar siswa...',
        'contentRequired' => true,
        'cardActionLabel' => 'Baca Materi',
        'externalActionLabel' => 'Buka Tautan Pendukung',
        'doneLabelOn' => 'Ditandai Sudah Dipelajari',
        'doneLabelOff' => 'Tandai Sudah Dipelajari',
        'emptyText' => 'Belum ada materi yang cocok dengan filter kelas atau pencarian Anda.',
        'headerClass' => 'from-violet-50/90 via-white to-fuchsia-50/80 border-violet-200/70',
        'filterBorderClass' => 'border-violet-100',
        'btnGradient' => 'from-violet-600 to-fuchsia-600 hover:from-violet-700 hover:to-fuchsia-700',
        'topBarGradient' => 'from-violet-500 to-fuchsia-500',
        'ringClass' => 'focus:ring-violet-600',
        'badgeLabel' => 'Materi',
        'defaultType' => 'Modul',
        'emptyIcon' => 'file-text',
    ],
    'tugas' => [
        'title' => 'Tugas / LKPD',
        'subtitle' => 'Lembar Kerja Peserta Didik (LKPD) dan daftar tugas belajar lengkap dengan instruksi pengerjaan dan tautan lampiran.',
        'addBtn' => 'Tambah Tugas / LKPD',
        'formTitleNew' => 'Buat Tugas / LKPD Baru',
        'formTitleEdit' => 'Edit Tugas / LKPD',
        'submitNew' => 'Simpan Tugas / LKPD',
        'submitEdit' => 'Simpan Perubahan',
        'titleLabel' => 'Judul Tugas / LKPD',
        'titlePlaceholder' => 'Misal: LKPD 2 Eksplorasi Grafik Fungsi Kuadrat',
        'urlLabel' => 'URL Dokumen / Lampiran LKPD (Opsional)',
        'urlPlaceholder' => 'https://drive.google.com/... atau tautan berkas LKPD',
        'urlRequired' => false,
        'summaryLabel' => 'Deskripsi Singkat Tugas',
        'summaryPlaceholder' => 'Ringkasan tujuan LKPD, target capaian, atau batas pengumpulan.',
        'contentLabel' => 'Instruksi & Langkah Pengerjaan Tugas / LKPD',
        'contentPlaceholder' => 'Tuliskan langkah pengerjaan, ketentuan pengumpulan, atau daftar soal LKPD...',
        'contentRequired' => true,
        'cardActionLabel' => 'Lihat Tugas',
        'externalActionLabel' => 'Buka Tautan LKPD',
        'doneLabelOn' => 'Ditandai Sudah Dikerjakan',
        'doneLabelOff' => 'Tandai Sudah Dikerjakan',
        'emptyText' => 'Belum ada Tugas / LKPD yang cocok dengan filter kelas atau pencarian Anda.',
        'headerClass' => 'from-emerald-50/90 via-white to-teal-50/80 border-emerald-200/70',
        'filterBorderClass' => 'border-emerald-100',
        'btnGradient' => 'from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700',
        'topBarGradient' => 'from-emerald-500 to-teal-500',
        'ringClass' => 'focus:ring-emerald-600',
        'badgeLabel' => 'Tugas / LKPD',
        'defaultType' => 'Tugas / LKPD',
        'emptyIcon' => 'clipboard-list',
    ],
    'video' => [
        'title' => 'Video Penjelasan',
        'subtitle' => 'Kumpulan tautan video pembelajaran dan pembahasan materi dari guru melalui YouTube, Google Drive, atau platform video lainnya.',
        'addBtn' => 'Tambah Video Penjelasan',
        'formTitleNew' => 'Publikasikan Video Penjelasan',
        'formTitleEdit' => 'Edit Video Penjelasan',
        'submitNew' => 'Simpan Video Penjelasan',
        'submitEdit' => 'Simpan Perubahan',
        'titleLabel' => 'Judul Video Penjelasan',
        'titlePlaceholder' => 'Misal: Video Pembahasan Soal Persamaan Linear Dua Variabel',
        'urlLabel' => 'URL Video Penjelasan (Wajib)',
        'urlPlaceholder' => 'https://www.youtube.com/watch?v=... atau https://drive.google.com/...',
        'urlRequired' => true,
        'summaryLabel' => 'Ringkasan Topik Video',
        'summaryPlaceholder' => 'Jelaskan singkat konsep atau contoh soal yang dibahas dalam video.',
        'contentLabel' => 'Catatan Tambahan / Poin Penting Video (Opsional)',
        'contentPlaceholder' => 'Tulis rangkuman menit penting, catatan pendamping, atau arahan menonton video...',
        'contentRequired' => false,
        'cardActionLabel' => 'Detail Video',
        'externalActionLabel' => 'Tonton Video',
        'doneLabelOn' => 'Ditandai Sudah Ditonton',
        'doneLabelOff' => 'Tandai Sudah Ditonton',
        'emptyText' => 'Belum ada Video Penjelasan yang cocok dengan filter kelas atau pencarian Anda.',
        'headerClass' => 'from-rose-50/90 via-white to-pink-50/80 border-rose-200/70',
        'filterBorderClass' => 'border-rose-100',
        'btnGradient' => 'from-rose-600 to-pink-600 hover:from-rose-700 hover:to-pink-700',
        'topBarGradient' => 'from-rose-500 to-pink-500',
        'ringClass' => 'focus:ring-rose-600',
        'badgeLabel' => 'Video Penjelasan',
        'defaultType' => 'Video Penjelasan',
        'emptyIcon' => 'video',
    ],
    'latihan' => [
        'title' => 'Latihan Soal',
        'subtitle' => 'Daftar tautan kuis interaktif, Google Form, Quizizz, Wordwall, atau bank soal latihan mandiri untuk siswa.',
        'addBtn' => 'Tambah Latihan Soal',
        'formTitleNew' => 'Publikasikan Latihan Soal',
        'formTitleEdit' => 'Edit Latihan Soal',
        'submitNew' => 'Simpan Latihan Soal',
        'submitEdit' => 'Simpan Perubahan',
        'titleLabel' => 'Judul Latihan Soal',
        'titlePlaceholder' => 'Misal: Latihan Soal Persiapan Penilaian Harian Bab 2',
        'urlLabel' => 'URL Latihan Soal (Wajib)',
        'urlPlaceholder' => 'https://forms.gle/... atau tautan Quizizz / Wordwall',
        'urlRequired' => true,
        'summaryLabel' => 'Ringkasan Cakupan Latihan',
        'summaryPlaceholder' => 'Misal: 20 soal pilihan ganda & uraian tentang materi semester genap.',
        'contentLabel' => 'Petunjuk Pengerjaan Latihan Soal (Opsional)',
        'contentPlaceholder' => 'Tulis aturan pengerjaan, target nilai minimum, atau catatan sebelum mengerjakan soal...',
        'contentRequired' => false,
        'cardActionLabel' => 'Detail Latihan',
        'externalActionLabel' => 'Kerjakan Latihan',
        'doneLabelOn' => 'Ditandai Sudah Dikerjakan',
        'doneLabelOff' => 'Tandai Sudah Dikerjakan',
        'emptyText' => 'Belum ada Latihan Soal yang cocok dengan filter kelas atau pencarian Anda.',
        'headerClass' => 'from-amber-50/90 via-white to-orange-50/80 border-amber-200/70',
        'filterBorderClass' => 'border-amber-100',
        'btnGradient' => 'from-amber-600 to-orange-600 hover:from-amber-700 hover:to-orange-700',
        'topBarGradient' => 'from-amber-500 to-orange-500',
        'ringClass' => 'focus:ring-amber-600',
        'badgeLabel' => 'Latihan Soal',
        'defaultType' => 'Latihan Soal',
        'emptyIcon' => 'list-checks',
    ],
];
$cfg = $sectionCfgMap[$matSection];

$extractYoutubeIdPhp = static function (string $rawUrl): ?string {
    $safe = normalizeSafeHttpUrl($rawUrl);
    if ($safe === '') {
        return null;
    }
    $parts = @parse_url($safe);
    if (!is_array($parts)) {
        return null;
    }
    $host = strtolower(preg_replace('/^www\./i', '', (string)($parts['host'] ?? '')) ?? '');
    $path = (string)($parts['path'] ?? '');
    $candidate = '';
    if ($host === 'youtu.be') {
        $segs = array_values(array_filter(explode('/', $path)));
        $candidate = $segs[0] ?? '';
    } elseif (in_array($host, ['youtube.com', 'm.youtube.com', 'youtube-nocookie.com'], true)) {
        if ($path === '/watch') {
            parse_str((string)($parts['query'] ?? ''), $q);
            $candidate = (string)($q['v'] ?? '');
        } elseif (str_starts_with($path, '/embed/') || str_starts_with($path, '/shorts/') || str_starts_with($path, '/live/')) {
            $segs = array_values(array_filter(explode('/', $path)));
            $candidate = $segs[1] ?? '';
        }
    }
    return preg_match('/^[A-Za-z0-9_-]{11}$/', $candidate) === 1 ? $candidate : null;
};

$formatUrlHostPhp = static function (string $safeUrl): string {
    $parts = @parse_url($safeUrl);
    if (!is_array($parts)) {
        return $safeUrl;
    }
    $host = preg_replace('/^www\./i', '', (string)($parts['host'] ?? '')) ?? '';
    $path = (string)($parts['path'] ?? '');
    $shortPath = ($path !== '' && $path !== '/')
        ? (substr($path, 0, 26) . (strlen($path) > 26 ? '...' : ''))
        : '';
    return $host . $shortPath;
};

$getAccent = static function (string $subj) use ($matSection): array {
    if ($matSection === 'tugas') {
        return ['bar' => 'from-emerald-500 to-teal-500', 'text' => 'text-emerald-700', 'fallback' => 'from-emerald-50 via-teal-50 to-cyan-100', 'btn' => 'text-emerald-700 bg-emerald-50 hover:bg-emerald-100'];
    }
    if ($matSection === 'video') {
        return ['bar' => 'from-rose-500 to-pink-500', 'text' => 'text-rose-700', 'fallback' => 'from-rose-50 via-pink-50 to-orange-100', 'btn' => 'text-rose-700 bg-rose-50 hover:bg-rose-100'];
    }
    if ($matSection === 'latihan') {
        return ['bar' => 'from-amber-500 to-orange-500', 'text' => 'text-amber-700', 'fallback' => 'from-amber-50 via-orange-50 to-yellow-100', 'btn' => 'text-amber-700 bg-amber-50 hover:bg-amber-100'];
    }
    if (str_contains($subj, 'Matematika')) {
        return ['bar' => 'from-blue-500 to-indigo-500', 'text' => 'text-indigo-700', 'fallback' => 'from-blue-50 via-indigo-50 to-sky-100', 'btn' => 'text-indigo-700 bg-indigo-50 hover:bg-indigo-100'];
    }
    if (str_contains($subj, 'IPA')) {
        return ['bar' => 'from-emerald-500 to-teal-500', 'text' => 'text-teal-700', 'fallback' => 'from-emerald-50 via-teal-50 to-cyan-100', 'btn' => 'text-teal-700 bg-teal-50 hover:bg-teal-100'];
    }
    if (str_contains($subj, 'Bahasa')) {
        return ['bar' => 'from-amber-500 to-rose-500', 'text' => 'text-rose-700', 'fallback' => 'from-amber-50 via-rose-50 to-orange-100', 'btn' => 'text-rose-700 bg-rose-50 hover:bg-rose-100'];
    }
    return ['bar' => 'from-violet-500 to-fuchsia-500', 'text' => 'text-violet-700', 'fallback' => 'from-violet-50 via-fuchsia-50 to-purple-100', 'btn' => 'text-violet-700 bg-violet-50 hover:bg-violet-100'];
};
?>
<div class="space-y-4">
  <!-- Header -->
  <div class="bg-gradient-to-r <?= $cfg['headerClass'] ?> border rounded-xl p-3.5 sm:px-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
    <div class="min-w-0">
      <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Akses Materi</div>
      <h2 class="text-base sm:text-lg font-bold text-slate-900 leading-tight"><?= e($cfg['title']) ?></h2>
      <p class="text-xs text-slate-600 mt-0.5 line-clamp-2"><?= e($cfg['subtitle']) ?></p>
    </div>
    <?php if ($role === 'guru'): ?>
      <button type="button" onclick="openNewMatForm()" class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-white bg-gradient-to-r <?= $cfg['btnGradient'] ?> rounded-lg shadow-xs transition-all whitespace-nowrap shrink-0 cursor-pointer">
        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
        <?= e($cfg['addBtn']) ?>
      </button>
    <?php endif; ?>
  </div>

  <!-- Filters -->
  <div class="bg-white border <?= $cfg['filterBorderClass'] ?> rounded-xl p-2.5 sm:px-3.5 flex flex-col md:flex-row md:items-center justify-between gap-2.5 shadow-xs">
    <div class="flex flex-wrap items-center gap-2">
      <select id="mat-filter-grade" onchange="handleMatGradeFilterChange()" <?= $isLockClass ? 'disabled' : '' ?> aria-label="Filter Tingkat Kelas Materi" class="px-2.5 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 <?= $cfg['ringClass'] ?>">
        <?php if ($isLockClass): ?>
          <option value="<?= e($initialGradeFilter) ?>" selected>Tingkat <?= e($initialGradeFilter) ?></option>
        <?php else: ?>
          <option value="ALL" selected>Semua Tingkat</option>
          <?php foreach ($gradeLevels as $lvl): ?><option value="<?= e($lvl) ?>">Tingkat <?= e($lvl) ?></option><?php endforeach; ?>
        <?php endif; ?>
      </select>
      <div class="inline-flex items-center gap-1.5">
        <select id="mat-filter-cls" onchange="filterMaterials()" <?= $isLockClass ? 'disabled' : '' ?> aria-label="Filter Kelas Materi" class="px-2.5 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed focus:outline-none focus:ring-2 <?= $cfg['ringClass'] ?>">
          <?php if ($isLockClass): ?>
            <option value="<?= e($preferredClassId) ?>" selected><?= e($classMap[$preferredClassId]) ?></option>
          <?php else: ?>
            <option value="ALL" <?= $initialClassFilter === 'ALL' ? 'selected' : '' ?>>Semua Kelas</option>
            <?php foreach ($classes as $c): ?><option value="<?= e($c['id']) ?>" data-grade="<?= e($classGradeMap[$c['id']] ?? 'Lainnya') ?>" <?= $initialClassFilter === $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
          <?php endif; ?>
        </select>
        <?php if ($isLockClass): ?>
          <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
            <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci
          </span>
        <?php endif; ?>
      </div>
      <select id="mat-filter-sub" onchange="filterMaterials()" class="px-2.5 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 <?= $cfg['ringClass'] ?>">
        <option value="ALL">Semua Mata Pelajaran</option>
        <?php foreach ($filterSubjects as $s): ?><option value="<?= e($s) ?>"><?= e($s) ?></option><?php endforeach; ?>
      </select>
    </div>

    <div class="relative w-full md:w-64">
      <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2"></i>
      <input id="mat-filter-search" type="text" oninput="filterMaterials()" placeholder="Cari <?= e(strtolower($cfg['title'])) ?>..." class="w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 <?= $cfg['ringClass'] ?>">
    </div>
  </div>

  <!-- Add / Edit Form (Guru / Admin / Sekretaris) -->
  <?php if ($role === 'guru'): ?>
    <form id="mat-form" class="hidden bg-white border border-slate-200 rounded-xl overflow-hidden shadow-xs">
      <div class="h-1 w-full bg-gradient-to-r <?= $cfg['topBarGradient'] ?>"></div>
      <div class="p-4 space-y-3">
        <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
          <h3 id="mat-form-title" class="text-sm font-semibold text-slate-900"><?= e($cfg['formTitleNew']) ?></h3>
          <button type="button" onclick="toggleMatForm(false)" class="text-xs font-medium text-slate-500 hover:text-slate-800 cursor-pointer">Tutup</button>
        </div>
        <input type="hidden" id="mat-id">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
          <div class="md:col-span-2">
            <label class="block text-[11px] font-semibold text-slate-700 mb-1"><?= e($cfg['titleLabel']) ?></label>
            <input id="mat-title" type="text" required placeholder="<?= e($cfg['titlePlaceholder']) ?>" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 <?= $cfg['ringClass'] ?>">
          </div>
          <div>
            <label class="block text-[11px] font-semibold text-slate-700 mb-1">Mata Pelajaran</label>
            <select id="mat-sub" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 <?= $cfg['ringClass'] ?>">
              <?php foreach ($availableSubjects as $s): ?><option value="<?= e($s) ?>"><?= e($s) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div>
            <?php if ($matSection === 'materi'): ?>
              <label class="block text-[11px] font-semibold text-slate-700 mb-1">Jenis Materi</label>
              <select id="mat-type" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 <?= $cfg['ringClass'] ?>">
                <option value="Modul">Modul</option>
                <option value="Ringkasan">Ringkasan</option>
                <option value="Video">Video</option>
                <option value="Tautan">Tautan</option>
              </select>
            <?php else: ?>
              <label class="block text-[11px] font-semibold text-slate-700 mb-1">Kategori</label>
              <input type="hidden" id="mat-type" value="<?= e($cfg['defaultType']) ?>">
              <div class="px-2.5 py-1.5 text-xs font-semibold text-slate-700 bg-slate-50 border border-slate-200 rounded-lg"><?= e($cfg['badgeLabel']) ?></div>
            <?php endif; ?>
          </div>
          <div>
            <label class="block text-[11px] font-semibold text-slate-700 mb-1">Nama Guru Penyusun</label>
            <input id="mat-author" type="text" value="Guru Mata Pelajaran" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 <?= $cfg['ringClass'] ?>">
          </div>
          <div class="md:col-span-2 lg:col-span-3">
            <label class="block text-[11px] font-semibold text-slate-700 mb-1"><?= e($cfg['urlLabel']) ?></label>
            <input id="mat-url" type="url" <?= $cfg['urlRequired'] ? 'required' : '' ?> placeholder="<?= e($cfg['urlPlaceholder']) ?>" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 <?= $cfg['ringClass'] ?>">
          </div>

          <div class="md:col-span-2 lg:col-span-4 p-3 rounded-lg border border-slate-200 bg-slate-50/70 space-y-2.5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
              <div class="flex flex-wrap items-center gap-2">
                <span class="text-[11px] font-semibold text-slate-800">Target Kelas (Bisa Pilih Lebih dari Satu)</span>
                <?php if ($isLockClass): ?>
                  <span class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                    <i data-lucide="lock" class="w-2.5 h-2.5"></i> Terkunci: <?= e($classMap[$preferredClassId]) ?>
                  </span>
                <?php else: ?>
                  <span id="mat-target-count" class="text-[11px] font-semibold text-indigo-700 bg-indigo-50 border border-indigo-200 px-2 py-0.5 rounded-md">Semua Kelas</span>
                <?php endif; ?>
              </div>

              <?php if (!$isLockClass): ?>
                <div class="flex flex-wrap items-center gap-2">
                  <select id="mat-form-grade" onchange="filterMatFormTargetClasses()" aria-label="Filter Tingkat Target Kelas" class="px-2.5 py-1 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 <?= $cfg['ringClass'] ?>">
                    <option value="ALL">Semua Tingkat</option>
                    <?php foreach ($gradeLevels as $lvl): ?><option value="<?= e($lvl) ?>">Tingkat <?= e($lvl) ?></option><?php endforeach; ?>
                  </select>
                  <button type="button" id="mat-form-select-grade-btn" onclick="toggleVisibleGradeTargetClasses()" class="px-2.5 py-1 text-[11px] font-semibold text-indigo-700 bg-white hover:bg-indigo-50 border border-indigo-200 rounded-lg transition-colors cursor-pointer">Pilih Semua Kelas</button>
                  <button type="button" id="mat-form-reset-btn" onclick="resetMatTargetClasses()" class="hidden px-2 py-1 text-[11px] font-medium text-slate-600 hover:text-rose-700 bg-white border border-slate-200 rounded-lg cursor-pointer">Reset</button>
                </div>
              <?php endif; ?>
            </div>

            <?php if (!$isLockClass): ?>
              <div id="mat-target-boxes" class="flex flex-wrap gap-1.5">
                <label id="mat-target-all-label" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs font-semibold cursor-pointer transition-colors bg-indigo-600 text-white border-indigo-600 shadow-xs">
                  <input type="checkbox" id="mat-target-all" checked onchange="toggleMatAllTargets()" class="sr-only">
                  <span>Semua Kelas</span>
                </label>
                <?php foreach ($classes as $c):
                  $cGrade = $classGradeMap[$c['id']] ?? 'Lainnya';
                ?>
                  <label class="mat-target-cls-label inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs font-medium cursor-pointer transition-colors bg-white text-slate-700 border-slate-300 hover:border-slate-400" data-class-id="<?= e($c['id']) ?>" data-grade="<?= e($cGrade) ?>">
                    <input type="checkbox" class="mat-target-cls-chk w-3.5 h-3.5 accent-indigo-600 rounded cursor-pointer" value="<?= e($c['id']) ?>" onchange="toggleMatTargetClass(this.value, this.checked)">
                    <span><?= e($c['name']) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
              <div id="mat-target-summary" class="hidden text-[11px] text-slate-600">
                Dipilih: <span id="mat-target-summary-text" class="font-semibold text-slate-800"></span>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <div>
          <label class="block text-[11px] font-semibold text-slate-700 mb-1"><?= e($cfg['summaryLabel']) ?></label>
          <input id="mat-summary" type="text" required placeholder="<?= e($cfg['summaryPlaceholder']) ?>" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 <?= $cfg['ringClass'] ?>">
        </div>

        <div>
          <label class="block text-[11px] font-semibold text-slate-700 mb-1"><?= e($cfg['contentLabel']) ?></label>
          <textarea id="mat-content" rows="<?= ($matSection === 'video' || $matSection === 'latihan') ? '2' : '3' ?>" <?= $cfg['contentRequired'] ? 'required' : '' ?> placeholder="<?= e($cfg['contentPlaceholder']) ?>" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 <?= $cfg['ringClass'] ?>"></textarea>
        </div>

        <input type="hidden" id="mat-cover" value="">
        <div class="p-3 rounded-lg border border-slate-200 bg-slate-50/70 space-y-2.5">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
              <div class="text-xs font-bold text-slate-800">Gambar Sampul / Ilustrasi (Opsional)</div>
              <div class="text-[11px] text-slate-500">
                Pilih dari <span class="font-semibold">Galeri Folder Tersimpan (Google Drive)</span> atau unggah gambar baru.
              </div>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 shrink-0">
              <button type="button" onclick="openMatMediaModal()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg transition-colors cursor-pointer">
                <i data-lucide="folder-open" class="w-3.5 h-3.5"></i>
                Pilih dari Galeri Drive
              </button>
              <button type="button" id="mat-cover-clear-btn" onclick="setMatCoverImage('')" class="hidden inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg transition-colors cursor-pointer">
                <i data-lucide="x" class="w-3 h-3"></i>
                Hapus Gambar
              </button>
            </div>
          </div>
          <div class="flex items-center gap-3">
            <div class="w-20 h-12 rounded-md border border-slate-200 bg-white overflow-hidden flex items-center justify-center shrink-0">
              <img id="mat-cover-img" src="" alt="Preview Gambar" class="hidden w-full h-full object-cover">
              <i id="mat-cover-placeholder" data-lucide="image-plus" class="w-4 h-4 text-slate-400"></i>
            </div>
            <div class="min-w-0 flex-1">
              <div id="mat-cover-name" class="text-xs font-semibold text-slate-700 truncate">Belum ada gambar dipilih</div>
              <div id="mat-cover-path" class="text-[11px] text-slate-500 truncate font-mono">Google Drive: 1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf</div>
            </div>
          </div>
        </div>

        <div class="flex items-center justify-end gap-2">
          <button type="button" onclick="toggleMatForm(false)" class="px-3.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer">Batal</button>
          <button type="submit" id="mat-submit-btn" class="px-3.5 py-1.5 text-xs font-semibold text-white bg-gradient-to-r <?= $cfg['btnGradient'] ?> disabled:opacity-50 rounded-lg cursor-pointer"><?= e($cfg['submitNew']) ?></button>
        </div>
      </div>
    </form>
  <?php endif; ?>

  <!-- Compact Grid -->
  <div id="mat-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3.5">
    <?php foreach ($materials as $m):
      $targetIds = normalizeMaterialTargetIds($m['classIds'] ?? null, $m['classId'] ?? 'ALL');
      $m['classIds'] = $targetIds;
      $m['classId'] = implode(',', $targetIds);
      $clsLabel = $formatTargetClassNames($targetIds);
      $accent = $getAccent((string)($m['subject'] ?? ''));
      $safeUrl = normalizeSafeHttpUrl((string)($m['resourceUrl'] ?? ''));
      $ytId = $matSection === 'video' ? $extractYoutubeIdPhp($safeUrl) : null;
      $customCover = normalizeMediaUrl((string)($m['coverImage'] ?? ''));
      $coverUrl = $customCover !== ''
          ? $customCover
          : ($ytId !== null ? 'https://i.ytimg.com/vi/' . $ytId . '/hqdefault.jpg' : '');
      $searchBlob = strtolower(($m['title'] ?? '') . ' ' . ($m['summary'] ?? '') . ' ' . ($m['subject'] ?? '') . ' ' . $safeUrl);
    ?>
      <article class="mat-card bg-white border border-slate-200/90 hover:border-slate-300 rounded-xl overflow-hidden flex flex-col justify-between shadow-xs hover:shadow-md hover:-translate-y-0.5 transition-all duration-150" data-class-ids="<?= e(implode(',', $targetIds)) ?>" data-subject="<?= e($m['subject'] ?? '') ?>" data-search="<?= e($searchBlob) ?>" data-mat-id="<?= e($m['id']) ?>">
        <div>
          <div class="h-1 w-full bg-gradient-to-r <?= $accent['bar'] ?>"></div>
          <div class="h-28 bg-slate-100 border-b border-slate-100 overflow-hidden relative">
            <?php if ($coverUrl !== ''): ?>
              <img src="<?= e($coverUrl) ?>" alt="Ilustrasi <?= e($m['title']) ?>" class="w-full h-full object-cover" onerror="this.classList.add('hidden');this.parentElement.querySelectorAll('.mat-yt-overlay').forEach(function(el){el.classList.add('hidden');});this.parentElement.querySelector('.mat-cover-fallback')?.classList.remove('hidden');">
              <?php if ($ytId !== null): ?>
                <div class="mat-yt-overlay absolute inset-0 bg-slate-900/20 flex items-center justify-center pointer-events-none">
                  <div class="w-9 h-9 rounded-full bg-rose-600/90 text-white flex items-center justify-center shadow-md">
                    <i data-lucide="play-circle" class="w-4 h-4"></i>
                  </div>
                </div>
              <?php endif; ?>
            <?php endif; ?>
            <div class="mat-cover-fallback <?= $coverUrl !== '' ? 'hidden ' : '' ?>w-full h-full bg-gradient-to-br <?= $accent['fallback'] ?> flex flex-col items-center justify-center p-3 text-center">
              <i data-lucide="<?= e($cfg['emptyIcon']) ?>" class="w-6 h-6 <?= $accent['text'] ?> mb-1"></i>
              <span class="text-[11px] font-semibold text-slate-700 line-clamp-1"><?= e($m['subject']) ?> · <?= e($m['type']) ?></span>
            </div>
          </div>

          <div class="p-3.5 space-y-1.5">
            <div class="text-[11px] text-slate-500 truncate" title="<?= e($clsLabel) ?>">
              <span class="font-semibold <?= $accent['text'] ?>"><?= e($m['subject']) ?></span> · <?= e($clsLabel) ?> · <?= e($m['type']) ?>
            </div>
            <h3 class="text-sm font-bold text-slate-900 leading-snug line-clamp-2"><?= e($m['title']) ?></h3>
            <p class="text-xs text-slate-600 line-clamp-2 leading-relaxed"><?= e($m['summary']) ?></p>
            <?php if ($safeUrl !== '' && in_array($matSection, ['video', 'latihan', 'tugas'], true)): ?>
              <a href="<?= e($safeUrl) ?>" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 max-w-full px-2 py-0.5 rounded-md bg-slate-50 hover:bg-slate-100 border border-slate-200 text-[10px] font-medium text-slate-700 transition-colors">
                <i data-lucide="link-2" class="w-2.5 h-2.5 shrink-0 text-slate-500"></i>
                <span class="truncate"><?= e($formatUrlHostPhp($safeUrl)) ?></span>
                <i data-lucide="external-link" class="w-2.5 h-2.5 shrink-0 text-slate-400"></i>
              </a>
            <?php endif; ?>
          </div>
        </div>

        <div class="px-3.5 py-2.5 border-t border-slate-100 bg-slate-50/40 space-y-2">
          <div class="flex items-center justify-between gap-2 text-[11px]">
            <span class="text-slate-500 truncate"><?= e($m['authorName']) ?></span>
            <span class="mat-done-badge hidden inline-flex items-center gap-0.5 font-semibold text-emerald-700 shrink-0" data-done-for="<?= e($m['id']) ?>">
              <i data-lucide="check" class="w-3 h-3"></i> Selesai
            </span>
          </div>
          <div class="flex items-center justify-between gap-1.5">
            <div class="flex items-center gap-1.5 min-w-0">
              <?php if ($safeUrl !== '' && in_array($matSection, ['video', 'latihan'], true)): ?>
                <a href="<?= e($safeUrl) ?>" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold text-white bg-gradient-to-r <?= $cfg['btnGradient'] ?> rounded-md transition-colors whitespace-nowrap">
                  <i data-lucide="external-link" class="w-3 h-3"></i>
                  <?= e($cfg['externalActionLabel']) ?>
                </a>
              <?php endif; ?>
              <button type="button" onclick='openMaterialReader(<?= json_encode($m, JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($clsLabel, JSON_UNESCAPED_UNICODE) ?>)' class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer <?= $accent['btn'] ?>">
                <i data-lucide="book-open" class="w-3 h-3"></i>
                <?= e($cfg['cardActionLabel']) ?>
              </button>
            </div>
            <?php if ($role === 'guru' || $isAdmin): ?>
              <div class="flex items-center gap-0.5 shrink-0">
                <?php if ($role === 'guru'): ?>
                  <button type="button" onclick='editMaterial(<?= json_encode($m, JSON_UNESCAPED_UNICODE) ?>)' title="Edit" class="p-1 text-indigo-600 hover:bg-indigo-50 rounded-md transition-colors cursor-pointer">
                    <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                  </button>
                <?php endif; ?>
                <?php if ($isAdmin): ?>
                  <button type="button" onclick="deleteMaterial('<?= e($m['id']) ?>', '<?= e($m['title']) ?>')" title="Hapus" class="p-1 text-rose-600 hover:bg-rose-50 rounded-md transition-colors cursor-pointer">
                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                  </button>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </article>
    <?php endforeach; ?>

    <div id="mat-empty-box" class="<?= count($materials) > 0 ? 'hidden ' : '' ?>sm:col-span-2 lg:col-span-3 xl:col-span-4 bg-white border border-slate-200 rounded-xl p-8 text-center text-xs text-slate-500">
      <?= e($cfg['emptyText']) ?>
    </div>
  </div>
</div>

<!-- Modal Reader -->
<div id="mat-reader-modal" class="hidden fixed inset-0 z-50 bg-slate-900/25 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white border border-slate-200 rounded-xl max-w-xl w-full max-h-[86vh] flex flex-col overflow-hidden shadow-xl">
    <div class="h-1 w-full bg-gradient-to-r <?= $cfg['topBarGradient'] ?>"></div>
    <div class="px-5 py-3.5 border-b border-slate-200 flex items-start justify-between gap-3">
      <div class="min-w-0">
        <div class="text-[11px] text-slate-500 mb-0.5">
          <span id="reader-sub" class="font-semibold text-indigo-700"></span> ·
          <span id="reader-cls"></span> ·
          <span id="reader-type"></span> ·
          <span id="reader-date"></span>
        </div>
        <h3 id="reader-title" class="text-base font-bold text-slate-900 leading-snug"></h3>
      </div>
      <button type="button" onclick="closeMaterialReader()" aria-label="Tutup" class="p-1 text-slate-500 hover:text-slate-900 hover:bg-slate-100 rounded-lg cursor-pointer shrink-0">
        <i data-lucide="x" class="w-4 h-4"></i>
      </button>
    </div>

    <div class="p-5 overflow-y-auto space-y-3 text-xs sm:text-sm text-slate-700 leading-relaxed">
      <div id="reader-yt-wrap" class="hidden aspect-video w-full rounded-lg overflow-hidden border border-slate-200 bg-slate-900">
        <iframe id="reader-yt-frame" src="" title="Video Penjelasan" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen class="w-full h-full"></iframe>
      </div>
      <div id="reader-cover-wrap" class="hidden rounded-lg overflow-hidden border border-slate-200 bg-slate-100">
        <img id="reader-cover-img" src="" alt="Ilustrasi Materi" class="w-full max-h-56 object-cover" onerror="document.getElementById('reader-cover-wrap').classList.add('hidden');">
      </div>
      <p id="reader-summary" class="font-medium text-slate-900"></p>
      <div id="reader-url-box" class="hidden flex items-center justify-between gap-2.5 p-2.5 rounded-lg bg-slate-50 border border-slate-200">
        <div class="min-w-0 flex items-center gap-2 text-xs text-slate-700">
          <i data-lucide="link-2" class="w-3.5 h-3.5 text-indigo-600 shrink-0"></i>
          <span id="reader-url-text" class="truncate font-mono text-[11px]"></span>
        </div>
        <a id="reader-url-btn" href="#" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 px-2.5 py-1.5 text-[11px] font-semibold text-white bg-gradient-to-r <?= $cfg['btnGradient'] ?> rounded-md shrink-0">
          <?= e($cfg['externalActionLabel']) ?>
          <i data-lucide="external-link" class="w-3 h-3"></i>
        </a>
      </div>
      <div id="reader-content" class="whitespace-pre-line bg-gradient-to-br from-slate-50 to-indigo-50/30 border border-slate-200 rounded-lg p-3.5 text-xs sm:text-sm text-slate-800"></div>
      <div class="text-[11px] text-slate-500">Disusun oleh: <span id="reader-author"></span></div>
    </div>

    <div class="px-5 py-3 border-t border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2.5">
      <button type="button" id="reader-done-btn" onclick="toggleReaderDone()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg border transition-colors cursor-pointer bg-white border-slate-300 text-slate-700 hover:bg-slate-100">
        <i data-lucide="check" class="w-3.5 h-3.5"></i>
        <span id="reader-done-label"><?= e($cfg['doneLabelOff']) ?></span>
      </button>

      <div class="flex items-center gap-2">
        <a id="reader-ext-link" href="#" target="_blank" rel="noopener noreferrer" class="hidden inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-gradient-to-r <?= $cfg['btnGradient'] ?> rounded-lg transition-colors">
          <?= e($cfg['externalActionLabel']) ?>
          <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
        </a>
        <button type="button" onclick="closeMaterialReader()" class="px-3.5 py-1.5 text-xs font-semibold text-slate-700 bg-slate-200/70 hover:bg-slate-200 rounded-lg cursor-pointer">Tutup</button>
      </div>
    </div>
  </div>
</div>

<?php if ($role === 'guru'): ?>
<!-- Modal Galeri Folder Tersimpan (Google Drive) -->
<div id="mat-media-modal" class="hidden fixed inset-0 z-[60] bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4" onclick="if (event.target === this) closeMatMediaModal();">
  <div class="bg-white rounded-2xl shadow-2xl border border-indigo-100 max-w-3xl w-full overflow-hidden flex flex-col max-h-[85vh]">
    <div class="px-6 py-4 bg-gradient-to-r from-indigo-600 to-violet-600 text-white flex flex-wrap items-center justify-between gap-3">
      <div>
        <h3 class="text-base font-bold flex items-center gap-2">
          <i data-lucide="folder-open" class="w-5 h-5"></i>
          <span>Galeri Folder Tersimpan (Google Drive)</span>
        </h3>
        <p class="text-xs text-indigo-100 mt-0.5">
          Folder ID: <span id="mat-media-drive-folder-label" class="font-mono font-semibold">1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf</span> — pilih atau unggah gambar ke Drive.
        </p>
      </div>
      <div class="flex items-center gap-2 shrink-0">
        <a id="mat-media-drive-open-link" href="https://drive.google.com/drive/folders/1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-xs font-semibold px-2.5 py-1.5 rounded-lg bg-white/15 hover:bg-white/25 text-white">
          <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
          Buka Drive
        </a>
        <button type="button" onclick="loadMatMediaItems()" class="inline-flex items-center gap-1 text-xs font-semibold px-2.5 py-1.5 rounded-lg bg-white/15 hover:bg-white/25 text-white cursor-pointer">
          <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
          Muat Ulang
        </button>
        <button type="button" onclick="closeMatMediaModal()" class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white cursor-pointer">
          Tutup
        </button>
      </div>
    </div>

    <div class="p-6 overflow-y-auto space-y-4 flex-1">
      <div id="mat-media-notice" class="hidden text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 leading-relaxed"></div>
      <div id="mat-media-error" class="hidden text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3"></div>

      <div class="flex flex-wrap items-center justify-between gap-3 p-4 rounded-xl bg-indigo-50/70 border border-indigo-200/80">
        <div>
          <span class="text-xs font-bold text-indigo-950 block">Unggah Gambar Baru ke Google Drive</span>
          <span class="text-[11px] text-slate-600">File akan otomatis disimpan ke folder Drive ID <span id="mat-media-upload-folder-label" class="font-mono">1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf</span></span>
        </div>
        <div>
          <input type="file" id="mat-media-upload-input" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" onchange="handleMatMediaUpload(event)">
          <label for="mat-media-upload-input" class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 rounded-xl shadow-xs cursor-pointer whitespace-nowrap">
            <i data-lucide="image-plus" class="w-4 h-4"></i>
            Pilih File &amp; Unggah
          </label>
        </div>
      </div>

      <div id="mat-media-status" class="hidden py-16 text-center text-sm text-slate-500">Memuat galeri dari Google Drive...</div>
      <div id="mat-media-grid" class="grid grid-cols-2 sm:grid-cols-3 gap-3.5"></div>
    </div>

    <div class="px-6 py-3 bg-slate-50 border-t border-slate-200 flex items-center justify-end">
      <button type="button" onclick="closeMatMediaModal()" class="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-100 rounded-xl cursor-pointer">
        Batal
      </button>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
const MAT_SECTION = <?= json_encode($matSection, JSON_UNESCAPED_UNICODE) ?>;
const MAT_IS_ADMIN = <?= json_encode((bool)$isAdmin) ?>;
const MAT_CFG = <?= json_encode([
    'formTitleNew' => $cfg['formTitleNew'],
    'formTitleEdit' => $cfg['formTitleEdit'],
    'submitNew' => $cfg['submitNew'],
    'submitEdit' => $cfg['submitEdit'],
    'doneLabelOn' => $cfg['doneLabelOn'],
    'doneLabelOff' => $cfg['doneLabelOff'],
    'defaultType' => $cfg['defaultType'],
    'defaultClassId' => $initialClassFilter,
    'isLockClass' => $isLockClass,
    'lockedClassId' => $preferredClassId,
], JSON_UNESCAPED_UNICODE) ?>;
const MAT_CLASS_NAME_MAP = <?= json_encode($classMap, JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT) ?>;
const MAT_CLASS_GRADE_MAP = <?= json_encode($classGradeMap, JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT) ?>;
let matSelectedClassIds = MAT_CFG.isLockClass && MAT_CFG.lockedClassId
  ? [MAT_CFG.lockedClassId]
  : ['ALL'];
let activeReaderMatId = '';
let matMediaItems = [];

function escMatHtml(str) {
  return String(str || '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function normalizeMatMediaUrl(url) {
  const u = String(url || '').trim();
  if (!u) return '';
  const mExpressDrive = u.match(/^(?:\.?\/)?(?:sekolahku\/)?api\/media-library\/drive\/([A-Za-z0-9_-]{10,120})$/i);
  if (mExpressDrive && mExpressDrive[1]) return 'api.php?action=media_drive_file&id=' + mExpressDrive[1];
  const mPhpDrive = u.match(/^(?:\.?\/)?(?:sekolahku\/)?api\.php\?[^#]*action=media_drive_file&id=([A-Za-z0-9_-]{10,120})$/i);
  if (mPhpDrive && mPhpDrive[1]) return 'api.php?action=media_drive_file&id=' + mPhpDrive[1];
  if (u.startsWith('/sekolahku/assets/images/')) return 'assets/images/' + u.slice('/sekolahku/assets/images/'.length);
  if (u.startsWith('sekolahku/assets/images/')) return 'assets/images/' + u.slice('sekolahku/assets/images/'.length);
  if (u.startsWith('/assets/images/')) return u.slice(1);
  if (u.startsWith('/src/assets/images/')) return 'assets/images/' + u.slice('/src/assets/images/'.length);
  if (u.startsWith('src/assets/images/')) return 'assets/images/' + u.slice('src/assets/images/'.length);
  if (u.startsWith('/data gambar/') || u.startsWith('data gambar/')) {
    return 'assets/images/' + u.replace(/^\/?data gambar\//, '');
  }
  return u;
}

function setMatCoverImage(url) {
  const clean = normalizeMatMediaUrl(url);
  const hiddenEl = document.getElementById('mat-cover');
  const imgEl = document.getElementById('mat-cover-img');
  const placeholderEl = document.getElementById('mat-cover-placeholder');
  const nameEl = document.getElementById('mat-cover-name');
  const pathEl = document.getElementById('mat-cover-path');
  const clearBtn = document.getElementById('mat-cover-clear-btn');
  if (hiddenEl) hiddenEl.value = clean;
  if (imgEl && placeholderEl) {
    if (clean) {
      imgEl.src = clean;
      imgEl.classList.remove('hidden');
      placeholderEl.classList.add('hidden');
    } else {
      imgEl.src = '';
      imgEl.classList.add('hidden');
      placeholderEl.classList.remove('hidden');
    }
  }
  if (nameEl) nameEl.textContent = clean ? (clean.split('/').pop() || clean) : 'Belum ada gambar dipilih';
  if (pathEl) pathEl.textContent = clean || 'Google Drive: 1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf';
  if (clearBtn) clearBtn.classList.toggle('hidden', !clean);
}

function getSafeHttpUrl(raw) {
  const s = String(raw || '').trim();
  if (!s) return '';
  try {
    const parsed = new URL(s);
    if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') return '';
    return parsed.toString();
  } catch (e) {
    return '';
  }
}

function extractYoutubeId(raw) {
  const safe = getSafeHttpUrl(raw);
  if (!safe) return null;
  try {
    const parsed = new URL(safe);
    const host = parsed.hostname.replace(/^www\./i, '').toLowerCase();
    let candidate = '';
    if (host === 'youtu.be') {
      candidate = parsed.pathname.split('/').filter(Boolean)[0] || '';
    } else if (host === 'youtube.com' || host === 'm.youtube.com' || host === 'youtube-nocookie.com') {
      if (parsed.pathname === '/watch') {
        candidate = parsed.searchParams.get('v') || '';
      } else if (
        parsed.pathname.startsWith('/embed/') ||
        parsed.pathname.startsWith('/shorts/') ||
        parsed.pathname.startsWith('/live/')
      ) {
        candidate = parsed.pathname.split('/')[2] || '';
      }
    }
    return /^[A-Za-z0-9_-]{11}$/.test(candidate) ? candidate : null;
  } catch (e) {
    return null;
  }
}

function getDoneMap() {
  try { return JSON.parse(localStorage.getItem('sksd_mat_done') || '{}') || {}; }
  catch (e) { return {}; }
}

function renderDoneBadges() {
  const map = getDoneMap();
  document.querySelectorAll('.mat-done-badge').forEach((el) => {
    el.classList.toggle('hidden', !map[el.dataset.doneFor]);
  });
}
renderDoneBadges();

function normalizeMatTargetIds(rawIds, rawId) {
  const list = [];
  if (Array.isArray(rawIds)) {
    rawIds.forEach((v) => {
      const t = String(v || '').trim();
      if (t) list.push(t);
    });
  }
  if (list.length === 0 && rawId) {
    String(rawId).split(',').forEach((v) => {
      const t = v.trim();
      if (t) list.push(t);
    });
  }
  const unique = Array.from(new Set(list));
  if (unique.length === 0 || unique.includes('ALL')) {
    return ['ALL'];
  }
  return unique;
}

function formatMatClassNames(targetIds) {
  if (!Array.isArray(targetIds) || targetIds.length === 0 || targetIds.includes('ALL')) {
    return 'Semua Kelas';
  }
  const names = targetIds.map((id) => MAT_CLASS_NAME_MAP[id] || '').filter(Boolean);
  return names.length > 0 ? names.join(', ') : 'Kelas';
}

function handleMatGradeFilterChange() {
  const gradeEl = document.getElementById('mat-filter-grade');
  const clsEl = document.getElementById('mat-filter-cls');
  if (!gradeEl || !clsEl || clsEl.disabled) {
    filterMaterials();
    return;
  }
  const grade = gradeEl.value;
  let selectedValid = clsEl.value === 'ALL';
  Array.from(clsEl.options).forEach((opt) => {
    if (opt.value === 'ALL') {
      opt.hidden = false;
      return;
    }
    const optGrade = opt.dataset.grade || MAT_CLASS_GRADE_MAP[opt.value] || 'Lainnya';
    const show = grade === 'ALL' || optGrade === grade;
    opt.hidden = !show;
    opt.disabled = !show;
    if (show && opt.value === clsEl.value) {
      selectedValid = true;
    }
  });
  if (!selectedValid) {
    clsEl.value = 'ALL';
  }
  filterMaterials();
}

function filterMaterials() {
  const grade = document.getElementById('mat-filter-grade')?.value || 'ALL';
  const cls = document.getElementById('mat-filter-cls')?.value || 'ALL';
  const sub = document.getElementById('mat-filter-sub')?.value || 'ALL';
  const q = (document.getElementById('mat-filter-search')?.value || '').trim().toLowerCase();
  let visible = 0;
  document.querySelectorAll('#mat-grid .mat-card').forEach((el) => {
    const rawTargets = el.dataset.classIds || el.dataset.classId || 'ALL';
    const targets = rawTargets.split(',').map((t) => t.trim()).filter(Boolean);
    const isAll = targets.length === 0 || targets.includes('ALL');
    const okGrade = grade === 'ALL' || isAll || targets.some((tid) => (MAT_CLASS_GRADE_MAP[tid] || 'Lainnya') === grade);
    const okCls = cls === 'ALL' || isAll || targets.includes(cls);
    const okSub = sub === 'ALL' || el.dataset.subject === sub;
    const okQ = !q || (el.dataset.search || '').includes(q);
    const show = okGrade && okCls && okSub && okQ;
    el.classList.toggle('hidden', !show);
    if (show) visible++;
  });
  document.getElementById('mat-empty-box').classList.toggle('hidden', visible > 0);
}

function syncMatTargetUI() {
  if (MAT_CFG.isLockClass) return;
  const isAll = matSelectedClassIds.includes('ALL');
  const allChk = document.getElementById('mat-target-all');
  const allLbl = document.getElementById('mat-target-all-label');
  const countEl = document.getElementById('mat-target-count');
  const resetBtn = document.getElementById('mat-form-reset-btn');
  const summaryWrap = document.getElementById('mat-target-summary');
  const summaryText = document.getElementById('mat-target-summary-text');

  if (allChk) allChk.checked = isAll;
  if (allLbl) {
    allLbl.className = 'inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs font-semibold cursor-pointer transition-colors ' +
      (isAll ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs' : 'bg-white text-slate-700 border-slate-300 hover:border-indigo-300');
  }

  document.querySelectorAll('#mat-target-boxes .mat-target-cls-label').forEach((lbl) => {
    const chk = lbl.querySelector('.mat-target-cls-chk');
    if (!chk) return;
    const checked = !isAll && matSelectedClassIds.includes(chk.value);
    chk.checked = checked;
    lbl.classList.toggle('bg-indigo-50', checked);
    lbl.classList.toggle('text-indigo-800', checked);
    lbl.classList.toggle('border-indigo-400', checked);
    lbl.classList.toggle('font-semibold', checked);
    lbl.classList.toggle('bg-white', !checked);
    lbl.classList.toggle('text-slate-700', !checked);
    lbl.classList.toggle('border-slate-300', !checked);
    lbl.classList.toggle('font-medium', !checked);
  });

  if (countEl) {
    countEl.textContent = isAll
      ? 'Semua Kelas'
      : matSelectedClassIds.length === 0
        ? 'Belum ada kelas dipilih'
        : `${matSelectedClassIds.length} Kelas dipilih`;
  }
  if (resetBtn) {
    resetBtn.classList.toggle('hidden', isAll || matSelectedClassIds.length === 0);
  }
  if (summaryWrap && summaryText) {
    if (!isAll && matSelectedClassIds.length > 0) {
      summaryText.textContent = formatMatClassNames(matSelectedClassIds);
      summaryWrap.classList.remove('hidden');
    } else {
      summaryText.textContent = '';
      summaryWrap.classList.add('hidden');
    }
  }
}

function filterMatFormTargetClasses() {
  const gradeEl = document.getElementById('mat-form-grade');
  const grade = gradeEl ? gradeEl.value : 'ALL';
  const btn = document.getElementById('mat-form-select-grade-btn');
  if (btn) {
    btn.textContent = grade === 'ALL' ? 'Pilih Semua Kelas' : 'Pilih Semua Tingkat ' + grade;
  }
  document.querySelectorAll('#mat-target-boxes .mat-target-cls-label').forEach((lbl) => {
    const lblGrade = lbl.dataset.grade || 'Lainnya';
    lbl.classList.toggle('hidden', grade !== 'ALL' && lblGrade !== grade);
  });
}

function toggleMatAllTargets() {
  if (MAT_CFG.isLockClass) return;
  matSelectedClassIds = matSelectedClassIds.includes('ALL') ? [] : ['ALL'];
  syncMatTargetUI();
}

function toggleMatTargetClass(clsId, isChecked) {
  if (MAT_CFG.isLockClass) return;
  const withoutAll = matSelectedClassIds.filter((id) => id !== 'ALL');
  if (isChecked) {
    if (!withoutAll.includes(clsId)) withoutAll.push(clsId);
    matSelectedClassIds = withoutAll;
  } else {
    matSelectedClassIds = withoutAll.filter((id) => id !== clsId);
  }
  syncMatTargetUI();
}

function toggleVisibleGradeTargetClasses() {
  if (MAT_CFG.isLockClass) return;
  const grade = document.getElementById('mat-form-grade')?.value || 'ALL';
  const visibleIds = [];
  document.querySelectorAll('#mat-target-boxes .mat-target-cls-label').forEach((lbl) => {
    const lblGrade = lbl.dataset.grade || 'Lainnya';
    if (grade === 'ALL' || lblGrade === grade) {
      const cid = lbl.dataset.classId;
      if (cid) visibleIds.push(cid);
    }
  });
  if (visibleIds.length === 0) return;
  const currentSpecific = matSelectedClassIds.filter((id) => id !== 'ALL');
  const allChecked = visibleIds.every((id) => currentSpecific.includes(id));
  if (allChecked) {
    matSelectedClassIds = currentSpecific.filter((id) => !visibleIds.includes(id));
  } else {
    matSelectedClassIds = Array.from(new Set([...currentSpecific, ...visibleIds]));
  }
  syncMatTargetUI();
}

function resetMatTargetClasses() {
  if (MAT_CFG.isLockClass) return;
  matSelectedClassIds = [];
  syncMatTargetUI();
}

function toggleMatForm(forceShow = null) {
  const f = document.getElementById('mat-form');
  if (!f) return;
  const show = forceShow !== null ? forceShow : f.classList.contains('hidden');
  f.classList.toggle('hidden', !show);
  if (show) f.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function openNewMatForm() {
  const f = document.getElementById('mat-form');
  if (!f) return;
  const idEl = document.getElementById('mat-id');
  if (idEl.value === '' && !f.classList.contains('hidden')) {
    toggleMatForm(false);
    return;
  }
  idEl.value = '';
  document.getElementById('mat-form-title').textContent = MAT_CFG.formTitleNew;
  document.getElementById('mat-submit-btn').textContent = MAT_CFG.submitNew;
  document.getElementById('mat-title').value = '';
  document.getElementById('mat-summary').value = '';
  document.getElementById('mat-content').value = '';
  document.getElementById('mat-url').value = '';
  document.getElementById('mat-author').value = 'Guru Mata Pelajaran';
  document.getElementById('mat-type').value = MAT_CFG.defaultType;
  setMatCoverImage('');
  const formGradeEl = document.getElementById('mat-form-grade');
  if (formGradeEl) formGradeEl.value = 'ALL';
  filterMatFormTargetClasses();
  matSelectedClassIds = MAT_CFG.isLockClass && MAT_CFG.lockedClassId
    ? [MAT_CFG.lockedClassId]
    : ['ALL'];
  syncMatTargetUI();
  toggleMatForm(true);
}

function editMaterial(item) {
  const f = document.getElementById('mat-form');
  if (!f) return;
  document.getElementById('mat-id').value = item.id || '';
  document.getElementById('mat-form-title').textContent = MAT_CFG.formTitleEdit;
  document.getElementById('mat-submit-btn').textContent = MAT_CFG.submitEdit;
  document.getElementById('mat-title').value = item.title || '';
  const subEl = document.getElementById('mat-sub');
  if (item.subject && Array.from(subEl.options).some((o) => o.value === item.subject)) {
    subEl.value = item.subject;
  }
  const formGradeEl = document.getElementById('mat-form-grade');
  if (formGradeEl) formGradeEl.value = 'ALL';
  filterMatFormTargetClasses();
  matSelectedClassIds = MAT_CFG.isLockClass && MAT_CFG.lockedClassId
    ? [MAT_CFG.lockedClassId]
    : normalizeMatTargetIds(item.classIds, item.classId);
  syncMatTargetUI();
  document.getElementById('mat-type').value = item.type || MAT_CFG.defaultType;
  document.getElementById('mat-author').value = item.authorName || 'Guru Mata Pelajaran';
  document.getElementById('mat-url').value = item.resourceUrl || '';
  document.getElementById('mat-summary').value = item.summary || '';
  document.getElementById('mat-content').value = item.content || '';
  setMatCoverImage(item.coverImage || '');
  toggleMatForm(true);
}

function openMaterialReader(item, clsLabel) {
  activeReaderMatId = item.id;
  document.getElementById('reader-sub').textContent = item.subject;
  document.getElementById('reader-cls').textContent = clsLabel;
  document.getElementById('reader-type').textContent = item.type || MAT_CFG.defaultType;
  document.getElementById('reader-date').textContent = item.publishedAt || '';
  document.getElementById('reader-title').textContent = item.title;
  document.getElementById('reader-summary').textContent = item.summary || '';
  const contentEl = document.getElementById('reader-content');
  const contentText = (item.content || '').trim();
  contentEl.textContent = contentText;
  contentEl.classList.toggle('hidden', !contentText);
  document.getElementById('reader-author').textContent = item.authorName || 'Guru Mata Pelajaran';

  const safeUrl = getSafeHttpUrl(item.resourceUrl);
  const ytWrap = document.getElementById('reader-yt-wrap');
  const ytFrame = document.getElementById('reader-yt-frame');
  const ytId = MAT_SECTION === 'video' ? extractYoutubeId(safeUrl) : null;
  if (ytId) {
    ytFrame.src = 'https://www.youtube-nocookie.com/embed/' + ytId;
    ytWrap.classList.remove('hidden');
  } else {
    ytFrame.src = '';
    ytWrap.classList.add('hidden');
  }

  const coverWrap = document.getElementById('reader-cover-wrap');
  const coverImg = document.getElementById('reader-cover-img');
  const coverSrc = normalizeMatMediaUrl(item.coverImage || '');
  if (!ytId && coverSrc && coverWrap && coverImg) {
    coverImg.src = coverSrc;
    coverWrap.classList.remove('hidden');
  } else if (coverWrap && coverImg) {
    coverImg.src = '';
    coverWrap.classList.add('hidden');
  }

  const urlBox = document.getElementById('reader-url-box');
  const urlText = document.getElementById('reader-url-text');
  const urlBtn = document.getElementById('reader-url-btn');
  const ext = document.getElementById('reader-ext-link');
  if (safeUrl) {
    urlText.textContent = safeUrl;
    urlBtn.href = safeUrl;
    urlBox.classList.remove('hidden');
    ext.href = safeUrl;
    ext.classList.remove('hidden');
  } else {
    urlBox.classList.add('hidden');
    ext.classList.add('hidden');
  }
  syncReaderDoneBtn();
  document.getElementById('mat-reader-modal').classList.remove('hidden');
}

function closeMaterialReader() {
  const ytFrame = document.getElementById('reader-yt-frame');
  if (ytFrame) ytFrame.src = '';
  document.getElementById('mat-reader-modal').classList.add('hidden');
}

function syncReaderDoneBtn() {
  const isDone = Boolean(getDoneMap()[activeReaderMatId]);
  const btn = document.getElementById('reader-done-btn');
  const lbl = document.getElementById('reader-done-label');
  btn.className = 'inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-lg border transition-colors cursor-pointer ' +
    (isDone ? 'bg-emerald-50 border-emerald-600 text-emerald-800' : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-100');
  lbl.textContent = isDone ? MAT_CFG.doneLabelOn : MAT_CFG.doneLabelOff;
}

function toggleReaderDone() {
  if (!activeReaderMatId) return;
  const map = getDoneMap();
  map[activeReaderMatId] = !map[activeReaderMatId];
  localStorage.setItem('sksd_mat_done', JSON.stringify(map));
  syncReaderDoneBtn();
  renderDoneBadges();
}

document.getElementById('mat-form')?.addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const id = (document.getElementById('mat-id').value || '').trim();
  const sub = document.getElementById('mat-sub').value;
  const rawUrl = (document.getElementById('mat-url').value || '').trim();
  const safeUrl = getSafeHttpUrl(rawUrl);
  if (rawUrl && !safeUrl) {
    SKSD.toast('URL harus diawali http:// atau https:// dan berformat valid.', 'error');
    return;
  }
  const typeVal = MAT_SECTION === 'materi'
    ? document.getElementById('mat-type').value
    : MAT_CFG.defaultType;
  if (!MAT_CFG.isLockClass && matSelectedClassIds.length === 0) {
    SKSD.toast('Pilih minimal satu kelas tujuan atau pilih Semua Kelas.', 'error');
    return;
  }
  const targetIds = MAT_CFG.isLockClass && MAT_CFG.lockedClassId
    ? [MAT_CFG.lockedClassId]
    : normalizeMatTargetIds(matSelectedClassIds);
  try {
    const payload = {
      title: document.getElementById('mat-title').value.trim(),
      subject: sub,
      classId: targetIds.join(','),
      classIds: targetIds,
      type: typeVal,
      summary: document.getElementById('mat-summary').value.trim(),
      content: document.getElementById('mat-content').value.trim(),
      resourceUrl: safeUrl,
      authorName: document.getElementById('mat-author').value.trim() || 'Guru Mata Pelajaran',
      coverImage: (document.getElementById('mat-cover').value || '').trim(),
    };
    if (id) {
      await SKSD.post('materials_update', Object.assign({ id }, payload));
      SKSD.toast('Perubahan berhasil disimpan.', 'success');
    } else {
      await SKSD.post('materials_create', payload);
      SKSD.toast('Data berhasil dipublikasikan.', 'success');
    }
    window.location.reload();
  } catch (err) {
    SKSD.toast(err.message || 'Gagal menyimpan data.', 'error');
  }
});

function showMatMediaError(msg) {
  const errEl = document.getElementById('mat-media-error');
  if (!errEl) return;
  errEl.textContent = msg || '';
  errEl.classList.toggle('hidden', !msg);
}

function showMatMediaNotice(msg) {
  const noticeEl = document.getElementById('mat-media-notice');
  if (!noticeEl) return;
  noticeEl.textContent = msg || '';
  noticeEl.classList.toggle('hidden', !msg);
}

function renderMatMediaGrid() {
  const statusEl = document.getElementById('mat-media-status');
  const gridEl = document.getElementById('mat-media-grid');
  if (!gridEl) return;
  if (!matMediaItems.length) {
    if (statusEl) {
      statusEl.textContent = 'Belum ada file gambar terbaca di folder Google Drive ini.';
      statusEl.classList.remove('hidden');
    }
    gridEl.innerHTML = '';
    gridEl.classList.add('hidden');
    return;
  }
  if (statusEl) statusEl.classList.add('hidden');
  gridEl.classList.remove('hidden');

  const currentCover = normalizeMatMediaUrl(document.getElementById('mat-cover')?.value || '');
  gridEl.innerHTML = matMediaItems.map((item, idx) => {
    const fname = escMatHtml(item.filename || '');
    const normItemUrl = normalizeMatMediaUrl(item.url || '');
    const furl = escMatHtml(normItemUrl);
    const kb = ((Number(item.sizeBytes) || 0) / 1024).toFixed(1);
    const isSelected = currentCover !== '' && currentCover === normItemUrl;
    const usedBy = Array.isArray(item.usedBy) ? item.usedBy.join(', ') : '';
    const statusBadge = item.isInUse
      ? `<span class="text-indigo-600 font-semibold" title="${escMatHtml(usedBy)}">Digunakan</span>`
      : '<span class="text-emerald-600 font-semibold">Tersedia</span>';
    const delBtn = (MAT_IS_ADMIN && !item.isInUse)
      ? `<button type="button" onclick="event.stopPropagation(); deleteMatMediaItem(${idx});" title="Hapus file" class="p-1 text-rose-600 hover:bg-rose-50 rounded-lg cursor-pointer"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>`
      : '';
    return `
      <div onclick="selectMatMediaItem(${idx})" class="group relative rounded-xl border p-3 flex flex-col gap-2 hover:shadow-md transition-all cursor-pointer ${isSelected ? 'border-indigo-500 bg-indigo-50/50 ring-2 ring-indigo-200' : 'border-slate-200 bg-slate-50/70 hover:border-indigo-400'}">
        <div class="h-28 rounded-lg bg-white border border-slate-200 overflow-hidden flex items-center justify-center p-1">
          <img src="${furl}" alt="${fname}" class="max-h-full max-w-full object-contain group-hover:scale-105 transition-transform">
        </div>
        <div class="min-w-0 space-y-0.5">
          <span class="text-xs font-bold text-slate-900 truncate block" title="${fname}">${fname}</span>
          <div class="flex items-center justify-between text-[10px] text-slate-500">
            <span>${kb} KB</span>
            ${statusBadge}
          </div>
        </div>
        <div class="flex items-center gap-1.5 pt-1 border-t border-slate-200/80">
          <button type="button" onclick="event.stopPropagation(); selectMatMediaItem(${idx});" class="flex-1 px-2.5 py-1 text-[11px] font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg text-center cursor-pointer">${isSelected ? 'Terpilih' : 'Pilih'}</button>
          ${delBtn}
        </div>
      </div>
    `;
  }).join('');

  if (window.lucide && typeof window.lucide.createIcons === 'function') {
    window.lucide.createIcons();
  }
}

async function loadMatMediaItems() {
  const statusEl = document.getElementById('mat-media-status');
  const gridEl = document.getElementById('mat-media-grid');
  if (statusEl) {
    statusEl.textContent = 'Memuat galeri dari Google Drive...';
    statusEl.classList.remove('hidden');
  }
  if (gridEl) gridEl.classList.add('hidden');
  showMatMediaError('');
  showMatMediaNotice('');

  try {
    let res;
    try {
      res = await SKSD.get('media_list', { _t: String(Date.now()) });
    } catch (getErr) {
      const msg = String((getErr && getErr.message) || '');
      if (/metode http|405|method not allowed/i.test(msg)) {
        res = await SKSD.post('media_list', {});
      } else {
        throw getErr;
      }
    }
    if (res && res.driveFolderId) {
      const f1 = document.getElementById('mat-media-drive-folder-label');
      const f2 = document.getElementById('mat-media-upload-folder-label');
      const lnk = document.getElementById('mat-media-drive-open-link');
      if (f1) f1.textContent = res.driveFolderId;
      if (f2) f2.textContent = res.driveFolderId;
      if (lnk) lnk.href = 'https://drive.google.com/drive/folders/' + encodeURIComponent(res.driveFolderId);
    }
    if (res && res.message) {
      showMatMediaNotice(res.message);
    }
    matMediaItems = Array.isArray(res.items) ? res.items : [];
    renderMatMediaGrid();
  } catch (err) {
    if (statusEl) statusEl.classList.add('hidden');
    showMatMediaError(err.message || 'Gagal memuat folder Google Drive tersimpan.');
  }
}

function openMatMediaModal() {
  const modal = document.getElementById('mat-media-modal');
  if (modal) modal.classList.remove('hidden');
  if (window.lucide && typeof window.lucide.createIcons === 'function') {
    window.lucide.createIcons();
  }
  loadMatMediaItems();
}

function closeMatMediaModal() {
  const modal = document.getElementById('mat-media-modal');
  if (modal) modal.classList.add('hidden');
}

function selectMatMediaItem(idx) {
  const item = matMediaItems[idx];
  if (!item) return;
  setMatCoverImage(item.url || '');
  closeMatMediaModal();
}

async function deleteMatMediaItem(idx) {
  const item = matMediaItems[idx];
  if (!item || (!item.fileId && !item.filename)) return;
  showMatMediaError('');
  try {
    const targetKey = item.fileId || item.filename || '';
    await SKSD.post('media_delete', { fileId: item.fileId || '', filename: item.filename || '' });
    const currentCover = (document.getElementById('mat-cover')?.value || '').trim();
    if (currentCover && targetKey && (currentCover.endsWith('/' + targetKey) || currentCover.includes(targetKey))) {
      setMatCoverImage('');
    }
    await loadMatMediaItems();
    SKSD.toast('File gambar berhasil dihapus dari Google Drive.', 'success');
  } catch (err) {
    showMatMediaError(err.message || 'Gagal menghapus file gambar dari Google Drive.');
  }
}

async function handleMatMediaUpload(ev) {
  const file = ev.target.files && ev.target.files[0];
  ev.target.value = '';
  if (!file) return;
  showMatMediaError('');
  try {
    const resized = await SKSD.readAndResizeImage(file, {
      maxWidth: 1280,
      maxHeight: 960,
      preserveAlpha: false,
    });
    const uploaded = await SKSD.post('media_upload', {
      filename: file.name,
      dataUrl: resized,
      category: 'umum',
    });
    if (uploaded && uploaded.item && uploaded.item.url) {
      setMatCoverImage(uploaded.item.url);
    }
    closeMatMediaModal();
    SKSD.toast('Gambar baru berhasil diunggah ke folder Google Drive.', 'success');
  } catch (err) {
    showMatMediaError(err.message || 'Gagal mengunggah file gambar ke Google Drive.');
  }
}

function deleteMaterial(id, title) {
  SKSD.confirmModal({
    title: 'Hapus Item',
    message: `Hapus "${title}"?`,
    confirmText: 'Hapus',
    danger: true,
    onConfirm: async () => {
      await SKSD.post('materials_delete', { id });
      SKSD.toast('Item dipindahkan ke arsip penghapusan.', 'success');
      window.location.reload();
    },
  });
}

if ((document.getElementById('mat-filter-grade')?.value || 'ALL') !== 'ALL' || (document.getElementById('mat-filter-cls')?.value || 'ALL') !== 'ALL') {
  handleMatGradeFilterChange();
}
</script>
