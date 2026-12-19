<?php
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/repository.php';

registerSksdErrorGuards();

if (isset($_GET['logged_out']) || isset($_GET['session_expired'])) {
    setCurrentUser(null);
} elseif (currentUser() !== null) {
    safeRedirect('index.php');
}

$dbError = '';
$state = null;
try {
    $state = SchoolRepository::getLoginState();
} catch (Throwable $e) {
    $dbError = $e->getMessage();
}

$classes = $state['classes'] ?? [];
$students = $state['students'] ?? [];
$users = $state['users'] ?? [];
$studentPortalUsers = array_values(array_filter($users, static fn (array $u): bool => ($u['role'] ?? '') === 'siswa'));
$loginSettings = $state['loginSettings'] ?? SchoolRepository::defaultLoginSettings();

$normalizeMediaUrl = static function (string $url): string {
    $u = trim($url);
    if ($u === '') {
        return '';
    }
    if (preg_match('#^(?:\.?/)?(?:sekolahku/)?api/media-library/drive/([A-Za-z0-9_-]{10,120})$#i', $u, $m)) {
        return 'api.php?action=media_drive_file&id=' . $m[1];
    }
    if (preg_match('#^(?:\.?/)?(?:sekolahku/)?api\.php\?[^\#]*action=media_drive_file&id=([A-Za-z0-9_-]{10,120})$#i', $u, $m)) {
        return 'api.php?action=media_drive_file&id=' . $m[1];
    }
    if (str_starts_with($u, '/sekolahku/assets/images/')) {
        return 'assets/images/' . substr($u, strlen('/sekolahku/assets/images/'));
    }
    if (str_starts_with($u, 'sekolahku/assets/images/')) {
        return 'assets/images/' . substr($u, strlen('sekolahku/assets/images/'));
    }
    if (str_starts_with($u, '/assets/images/')) {
        return substr($u, 1);
    }
    if (str_starts_with($u, '/src/assets/images/')) {
        return 'assets/images/' . substr($u, strlen('/src/assets/images/'));
    }
    if (str_starts_with($u, 'src/assets/images/')) {
        return 'assets/images/' . substr($u, strlen('src/assets/images/'));
    }
    if (str_starts_with($u, '/src/assets/')) {
        return substr($u, 5);
    }
    if (str_starts_with($u, 'src/assets/')) {
        return substr($u, 4);
    }
    if (str_starts_with($u, '/data gambar/') || str_starts_with($u, 'data gambar/')) {
        return 'assets/images/' . basename($u);
    }
    return $u;
};

$schoolName = trim((string)($loginSettings['schoolName'] ?? '')) ?: 'SMP NEGERI 4 TULUNGAGUNG';
$schoolTagline = trim((string)($loginSettings['schoolTagline'] ?? '')) ?: 'RuangKelas — Sistem Kelas Sekolah Digital & Manajemen Akademik';
$schoolCity = trim((string)($state['schoolCity'] ?? '')) ?: 'Tulungagung';
$logoUrl = $normalizeMediaUrl((string)($loginSettings['logoUrl'] ?? 'assets/images/school_logo_1796660079827.jpg'));
$bgUrl = $normalizeMediaUrl((string)($loginSettings['backgroundUrl'] ?? 'assets/images/login_school_bg_1796660080821.jpg'));
$bgOpacityPct = max(1, min(100, (int)($loginSettings['backgroundOpacity'] ?? 40)));
$imageVisibleAlpha = round((100 - $bgOpacityPct) / 100, 2);

$gradeLevels = getGradeLevelOptions($classes);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk — <?= e($schoolName) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    html, body {
      margin: 0;
      padding: 0;
      min-height: 100vh;
      background-color: #eef2ff;
      color: #0f172a;
      font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
    }
    .hidden { display: none !important; }
    svg { max-width: 100%; }
    svg.w-2\.5 { width: 0.625rem; height: 0.625rem; flex-shrink: 0; }
    svg.w-3\.5, svg.w-3 { width: 0.875rem; height: 0.875rem; flex-shrink: 0; }
    svg.w-4 { width: 1rem; height: 1rem; flex-shrink: 0; }
    svg.w-5 { width: 1.25rem; height: 1.25rem; flex-shrink: 0; }
    svg.w-7 { width: 1.75rem; height: 1.75rem; flex-shrink: 0; }
    svg.w-9 { width: 2.25rem; height: 2.25rem; flex-shrink: 0; }
    code, .font-mono {
      font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, monospace;
    }
    .tabular-nums { font-variant-numeric: tabular-nums; }
    .shadow-2xs { box-shadow: 0 1px rgba(0, 0, 0, 0.05); }
    .shadow-xs { box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); }
    .backdrop-blur-xs { -webkit-backdrop-filter: blur(4px); backdrop-filter: blur(4px); }
    .backdrop-blur-sm { -webkit-backdrop-filter: blur(8px); backdrop-filter: blur(8px); }
    .backdrop-blur-md { -webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px); }
    .backdrop-blur-xl { -webkit-backdrop-filter: blur(24px); backdrop-filter: blur(24px); }
    .portal-online-scroll {
      scrollbar-width: thin;
      scrollbar-color: #cbd5e1 transparent;
    }
    .portal-online-scroll::-webkit-scrollbar {
      width: 5px;
      height: 5px;
    }
    .portal-online-scroll::-webkit-scrollbar-track {
      background: transparent;
    }
    .portal-online-scroll::-webkit-scrollbar-thumb {
      background: #cbd5e1;
      border-radius: 9999px;
    }
    .portal-online-scroll::-webkit-scrollbar-thumb:hover {
      background: #94a3b8;
    }
  </style>
</head>
<body class="relative min-h-screen bg-gradient-to-br from-blue-600 via-indigo-600 to-teal-500 text-slate-900 antialiased flex flex-col items-center justify-center p-3 sm:p-5 overflow-x-hidden">
  <?php if ($bgUrl !== ''): ?>
    <div aria-hidden="true" class="fixed inset-0 bg-cover bg-center bg-no-repeat transition-opacity duration-200 pointer-events-none"
         style="background-image: url('<?= e($bgUrl) ?>'); opacity: <?= e((string)$imageVisibleAlpha) ?>;"></div>
  <?php endif; ?>
  <div aria-hidden="true" class="fixed inset-0 pointer-events-none bg-[radial-gradient(circle_at_12%_18%,rgba(251,191,36,0.34),transparent_42%),radial-gradient(circle_at_88%_14%,rgba(56,189,248,0.38),transparent_44%),radial-gradient(circle_at_82%_85%,rgba(16,185,129,0.36),transparent_46%),radial-gradient(circle_at_18%_82%,rgba(244,63,94,0.28),transparent_44%)]"></div>
  <div aria-hidden="true" class="fixed inset-0 pointer-events-none opacity-25 [background-image:radial-gradient(rgba(255,255,255,0.65)_1px,transparent_1px)] [background-size:26px_26px]"></div>
  <div aria-hidden="true" class="fixed -top-24 -left-24 w-80 h-80 rounded-full bg-amber-300/25 blur-3xl pointer-events-none"></div>
  <div aria-hidden="true" class="fixed -bottom-28 -right-20 w-96 h-96 rounded-full bg-cyan-300/30 blur-3xl pointer-events-none"></div>
  <div aria-hidden="true" class="fixed top-1/3 right-1/4 w-64 h-64 rounded-full bg-rose-400/20 blur-3xl pointer-events-none"></div>
  <svg aria-hidden="true" class="fixed bottom-0 left-0 right-0 w-full h-24 sm:h-32 pointer-events-none opacity-20" viewBox="0 0 1440 160" preserveAspectRatio="none">
    <path fill="#ffffff" d="M0,96L60,101.3C120,107,240,117,360,112C480,107,600,85,720,80C840,75,960,85,1080,101.3C1200,117,1320,139,1380,149.3L1440,160L1440,160L0,160Z"></path>
  </svg>

  <!-- Wrapper Widget Pojok Atas: Kiri (Waktu & Cuaca) + Kanan (Status Online Portal) -->
  <div class="relative z-20 w-full flex flex-col sm:flex-row items-stretch sm:items-start justify-between gap-2.5 mb-3 xl:mb-0 xl:contents">
    <!-- Widget Pojok Kiri Atas: Timer Waktu, Lokasi & Cuaca -->
    <aside
      aria-label="Informasi Waktu, Lokasi, dan Cuaca"
      class="bg-white/90 backdrop-blur-xl border border-white/80 rounded-2xl shadow-xl shadow-slate-950/15 px-3 py-2 max-w-[300px] xl:fixed xl:top-4 xl:left-4 xl:z-20"
    >
    <div class="flex items-center gap-3">
      <!-- Timer Waktu & Tanggal -->
      <div class="min-w-0">
        <div class="flex items-baseline gap-1.5">
          <i data-lucide="clock" class="w-3.5 h-3.5 text-indigo-600 self-center shrink-0"></i>
          <span id="login-clock-time" class="font-mono tabular-nums text-sm sm:text-base font-bold text-slate-900 tracking-tight leading-none">--:--:--</span>
          <span id="login-clock-tz" class="text-[10px] font-semibold text-indigo-700 font-mono">WIB</span>
        </div>
        <div id="login-clock-date" class="text-[10px] font-medium text-slate-500 mt-0.5 truncate">Memuat tanggal...</div>
      </div>

      <div class="w-px self-stretch bg-slate-200/80 shrink-0"></div>

      <!-- Cuaca Saat Ini -->
      <div id="weather-summary-box" class="flex items-center gap-1.5 shrink-0">
        <div class="text-[10px] text-slate-400 font-medium">Memuat...</div>
      </div>
    </div>

    <!-- Baris Lokasi & Kontrol GPS -->
    <div class="mt-1.5 pt-1.5 border-t border-slate-200/70 flex items-center justify-between gap-2 text-[10px]">
      <div class="flex items-center gap-1 min-w-0 text-slate-700">
        <i data-lucide="map-pin" class="w-3 h-3 text-rose-500 shrink-0"></i>
        <span id="weather-location" class="font-semibold truncate"><?= e($schoolCity) ?></span>
        <span id="weather-region" class="text-slate-400 truncate hidden sm:inline"></span>
      </div>

      <div class="flex items-center gap-1 shrink-0 text-slate-500">
        <span id="weather-meta" class="hidden text-[10px] font-mono tabular-nums text-slate-500"></span>
        <button
          id="btn-weather-gps"
          type="button"
          title="Deteksi lokasi GPS perangkat saat ini"
          aria-label="Deteksi lokasi GPS perangkat saat ini"
          class="p-0.5 rounded text-slate-500 hover:text-indigo-700 hover:bg-indigo-50 transition-colors cursor-pointer disabled:opacity-50"
        >
          <i id="icon-weather-gps" data-lucide="locate-fixed" class="w-3 h-3"></i>
        </button>
        <button
          id="btn-weather-refresh"
          type="button"
          title="Perbarui data cuaca"
          aria-label="Perbarui data cuaca"
          class="p-0.5 rounded text-slate-500 hover:text-sky-700 hover:bg-sky-50 transition-colors cursor-pointer disabled:opacity-50"
        >
          <i id="icon-weather-refresh" data-lucide="refresh-cw" class="w-2.5 h-2.5"></i>
        </button>
      </div>
    </div>

    <div id="weather-error" class="hidden mt-1 text-[10px] text-amber-700 font-medium"></div>
  </aside>

  <!-- Widget Pojok Kanan Atas: Status Online Pengguna Masing-masing Portal (Auto Reload 5 Detik) -->
  <aside
    aria-label="Status Online Pengguna Portal"
    class="bg-white/90 backdrop-blur-xl border border-white/80 rounded-2xl shadow-xl shadow-slate-950/15 px-3 py-2.5 w-full sm:w-[300px] xl:w-[264px] 2xl:w-[300px] xl:fixed xl:top-4 xl:right-4 xl:z-20 flex flex-col max-h-[380px] xl:max-h-[calc(100vh-2rem)]"
  >
    <div id="presence-widget-header" class="flex items-center justify-between gap-2 pb-1.5 border-b border-slate-200/70 shrink-0">
      <div class="flex items-center gap-1.5 min-w-0">
        <span class="relative flex h-2 w-2 shrink-0">
          <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
          <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
        </span>
        <span class="text-[11px] font-bold text-slate-900 truncate">Status Online Portal</span>
        <span id="presence-total-badge" class="px-1.5 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-[10px] font-bold font-mono tabular-nums text-emerald-700 shrink-0">0</span>
      </div>

      <div class="flex items-center gap-0.5 shrink-0">
        <span id="presence-countdown" class="text-[9px] font-mono tabular-nums font-semibold text-slate-400 mr-0.5" title="Memuat ulang otomatis setiap 5 detik">5d</span>
        <button
          id="btn-presence-refresh"
          type="button"
          title="Muat ulang status online sekarang"
          aria-label="Muat ulang status online sekarang"
          class="p-1 rounded text-slate-500 hover:text-indigo-700 hover:bg-indigo-50 transition-colors cursor-pointer disabled:opacity-50"
        >
          <i id="icon-presence-refresh" data-lucide="refresh-cw" class="w-2.5 h-2.5"></i>
        </button>
        <button
          id="btn-presence-expand"
          type="button"
          title="Buka daftar lengkap pengguna online"
          aria-label="Buka daftar lengkap pengguna online"
          class="p-1 rounded text-slate-500 hover:text-indigo-700 hover:bg-indigo-50 transition-colors cursor-pointer"
        >
          <i data-lucide="maximize-2" class="w-2.5 h-2.5"></i>
        </button>
        <button
          id="btn-presence-collapse"
          type="button"
          title="Sembunyikan daftar online"
          aria-label="Sembunyikan daftar online"
          class="p-1 rounded text-slate-500 hover:text-indigo-700 hover:bg-indigo-50 transition-colors cursor-pointer"
        >
          <i id="icon-presence-collapse-up" data-lucide="chevron-up" class="w-3 h-3"></i>
          <i id="icon-presence-collapse-down" data-lucide="chevron-down" class="w-3 h-3 hidden"></i>
        </button>
      </div>
    </div>

    <div id="presence-widget-body" class="flex flex-col min-h-0 flex-1">
      <div class="mt-1.5 flex items-center justify-between gap-1.5 text-[9px] text-slate-500 bg-slate-50/90 border border-slate-200/70 rounded-md px-2 py-1 shrink-0">
        <span class="inline-flex items-center gap-1 min-w-0 font-medium text-slate-600" title="<?= e('Terkunci ke ' . APP_CANONICAL_URL) ?>">
          <i data-lucide="globe" class="w-2.5 h-2.5 text-emerald-600 shrink-0"></i>
          <span class="truncate font-mono"><?= e(APP_CANONICAL_HOST) ?></span>
        </span>
        <span id="presence-sync-state" class="text-[9px] font-semibold text-emerald-700 shrink-0">Live</span>
      </div>

      <!-- Filter Tab Portal -->
      <div class="mt-1.5 grid grid-cols-3 gap-1 bg-slate-100/80 p-0.5 rounded-lg shrink-0">
        <button type="button" data-presence-tab="all" class="presence-tab-btn px-1.5 py-1 rounded-md text-[10px] font-semibold transition-colors cursor-pointer truncate bg-white text-slate-900 shadow-2xs">
          Semua (<span data-presence-count="all">0</span>)
        </button>
        <button type="button" data-presence-tab="staff" class="presence-tab-btn px-1.5 py-1 rounded-md text-[10px] font-semibold transition-colors cursor-pointer truncate text-slate-600 hover:text-indigo-700">
          Guru (<span data-presence-count="staff">0</span>)
        </button>
        <button type="button" data-presence-tab="student" class="presence-tab-btn px-1.5 py-1 rounded-md text-[10px] font-semibold transition-colors cursor-pointer truncate text-slate-600 hover:text-teal-700">
          Siswa (<span data-presence-count="student">0</span>)
        </button>
      </div>

      <!-- Pencarian cepat saat akun online banyak -->
      <div id="presence-search-wrap" class="hidden mt-1.5 relative shrink-0">
        <i data-lucide="search" class="w-3 h-3 text-slate-400 absolute left-2 top-1/2 -translate-y-1/2 pointer-events-none"></i>
        <input
          id="presence-search-input"
          type="text"
          placeholder="Cari akun online..."
          aria-label="Cari akun online"
          class="w-full pl-6 pr-6 py-1 text-[10px] bg-slate-50/90 border border-slate-200 rounded-md focus:outline-none focus:ring-1 focus:ring-indigo-500 text-slate-700 placeholder:text-slate-400"
        >
        <button
          id="presence-search-clear"
          type="button"
          aria-label="Bersihkan pencarian"
          class="hidden absolute right-1.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 cursor-pointer"
        >
          <i data-lucide="x" class="w-2.5 h-2.5"></i>
        </button>
      </div>

      <div class="mt-2 space-y-2 flex-1 min-h-0 overflow-y-auto overscroll-contain portal-online-scroll pr-0.5">
        <!-- Portal 1: Pengajar & Admin -->
        <div id="presence-staff-box" class="rounded-lg bg-indigo-50/60 border border-indigo-100/90 p-2">
          <div class="flex items-center justify-between gap-1.5 mb-1">
            <span class="inline-flex items-center gap-1 text-[10px] font-bold uppercase tracking-wider text-indigo-800">
              <i data-lucide="shield-check" class="w-3 h-3 text-indigo-600 shrink-0"></i>
              Pengajar &amp; Admin
            </span>
            <span id="presence-staff-count" class="text-[10px] font-mono tabular-nums font-bold text-indigo-700">0 aktif</span>
          </div>
          <div id="presence-staff-list" class="text-[10px] text-slate-500 italic py-0.5">Belum ada yang aktif</div>
        </div>

        <!-- Portal 2: Peserta Didik -->
        <div id="presence-student-box" class="rounded-lg bg-teal-50/60 border border-teal-100/90 p-2">
          <div class="flex items-center justify-between gap-1.5 mb-1">
            <span class="inline-flex items-center gap-1 text-[10px] font-bold uppercase tracking-wider text-teal-800">
              <i data-lucide="graduation-cap" class="w-3 h-3 text-teal-600 shrink-0"></i>
              Peserta Didik
            </span>
            <span id="presence-student-count" class="text-[10px] font-mono tabular-nums font-bold text-teal-700">0 aktif</span>
          </div>
          <div id="presence-student-list" class="text-[10px] text-slate-500 italic py-0.5">Belum ada yang aktif</div>
        </div>
      </div>

      <div id="presence-widget-footer" class="hidden mt-1.5 pt-1.5 border-t border-slate-200/70 flex items-center justify-between gap-2 shrink-0">
        <span class="text-[9px] text-slate-500 truncate">Gulir daftar untuk melihat semua</span>
        <button
          id="btn-presence-see-all"
          type="button"
          class="text-[10px] font-semibold text-indigo-700 hover:text-indigo-900 hover:underline cursor-pointer shrink-0"
        >
          Lihat Semua (0)
        </button>
      </div>
    </div>
  </aside>
  </div>

  <main class="relative z-10 w-full max-w-[468px] space-y-4 py-1 sm:py-3">
    <!-- School Logo & Brand Header -->
    <header class="text-center space-y-2.5">
      <div class="inline-flex items-center justify-center p-1 rounded-[20px] bg-gradient-to-br from-amber-300 via-rose-400 to-sky-400 shadow-xl shadow-indigo-950/25 mx-auto">
        <div id="school-logo-wrap" class="w-14 h-14 sm:w-16 sm:h-16 rounded-2xl bg-white p-1.5 overflow-hidden flex items-center justify-center">
          <?php if ($logoUrl !== ''): ?>
            <img
              src="<?= e($logoUrl) ?>"
              alt="<?= e('Logo ' . $schoolName) ?>"
              referrerpolicy="no-referrer"
              class="w-full h-full object-contain rounded-xl"
              onerror="this.style.display='none'; document.getElementById('school-logo-fallback').classList.remove('hidden');"
            >
          <?php endif; ?>
          <div id="school-logo-fallback" class="<?= $logoUrl !== '' ? 'hidden' : '' ?> w-full h-full rounded-xl bg-gradient-to-br from-indigo-500 via-violet-500 to-teal-500 text-white flex items-center justify-center">
            <i data-lucide="graduation-cap" class="w-7 h-7"></i>
          </div>
        </div>
      </div>

      <div>
        <div class="inline-block px-5 py-2 rounded-2xl bg-white/20 backdrop-blur-md border border-white/35 shadow-lg shadow-slate-950/15">
          <h1 class="text-lg sm:text-xl font-extrabold text-white tracking-tight drop-shadow-sm">
            <?= e($schoolName) ?>
          </h1>
          <p class="text-[11px] sm:text-xs text-white/90 font-medium max-w-md mx-auto">
            <?= e($schoolTagline) ?>
          </p>
        </div>
      </div>
    </header>

    <?php if ($dbError !== ''): ?>
      <div class="bg-rose-50 border border-rose-200 rounded-2xl p-5 text-sm text-rose-900 space-y-2 shadow-lg">
        <div class="font-bold">Koneksi Database Belum Siap</div>
        <p class="text-xs text-rose-800"><?= e($dbError) ?></p>
        <a href="install.php" class="inline-flex items-center px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold transition-colors whitespace-nowrap">
          Jalankan Setup Database →
        </a>
      </div>
    <?php endif; ?>

    <!-- Unified Single Login Card with Colorful Dynamic Banner & Portal Selector -->
    <section id="portal-login-card" class="bg-white/95 backdrop-blur-xl rounded-3xl overflow-hidden flex flex-col border border-white/80 shadow-2xl shadow-indigo-950/30 transition-shadow duration-200">
      <!-- Dynamic Colorful Banner Header -->
      <div id="portal-top-banner" class="relative px-5 py-4 text-white overflow-hidden bg-gradient-to-r from-indigo-600 via-violet-600 to-sky-500 transition-colors duration-200">
        <div aria-hidden="true" class="absolute -right-6 -top-8 w-28 h-28 rounded-full bg-white/15 pointer-events-none"></div>
        <div aria-hidden="true" class="absolute right-10 -bottom-10 w-24 h-24 rounded-full bg-amber-300/20 pointer-events-none"></div>
        <div class="relative z-10 flex items-center gap-3">
          <div class="w-11 h-11 rounded-2xl bg-white/20 border border-white/35 backdrop-blur-xs text-white flex items-center justify-center shrink-0 shadow-sm">
            <i id="portal-banner-icon-staff" data-lucide="shield-check" class="w-5 h-5"></i>
            <i id="portal-banner-icon-student" data-lucide="book-open-check" class="w-5 h-5 hidden"></i>
          </div>
          <div class="min-w-0">
            <span id="portal-header-badge" class="block text-[10px] font-bold uppercase tracking-wider text-white/85">Akses Terproteksi · Staf &amp; Admin</span>
            <h2 id="portal-header-title" class="text-base sm:text-lg font-extrabold text-white leading-tight truncate">Portal Pengajar &amp; Admin</h2>
          </div>
        </div>
      </div>

      <div class="p-4 sm:p-5 flex-1 flex flex-col">
        <!-- Vibrant Segmented Portal Switcher -->
        <div
          role="tablist"
          aria-label="Pilih Portal Login"
          class="grid grid-cols-2 gap-1.5 p-1.5 rounded-2xl bg-slate-100/95 border border-slate-200/80 mb-4"
        >
          <button
            type="button"
            id="portal-tab-staff"
            role="tab"
            aria-selected="true"
            aria-controls="portal-panel-staff"
            onclick="switchLoginPortal('staff')"
            class="flex items-center justify-center gap-2 px-2.5 py-2.5 rounded-xl text-left transition-all duration-150 cursor-pointer bg-gradient-to-r from-indigo-600 via-violet-600 to-blue-600 text-white shadow-md shadow-indigo-500/30"
          >
            <i data-lucide="shield-check" class="w-4 h-4 shrink-0"></i>
            <span class="min-w-0 leading-tight">
              <span class="block text-[11px] font-bold truncate">Pengajar &amp; Admin</span>
              <span id="portal-tab-staff-sub" class="block text-[9px] truncate text-indigo-100">Admin · Guru · Sekretaris</span>
            </span>
          </button>

          <button
            type="button"
            id="portal-tab-student"
            role="tab"
            aria-selected="false"
            aria-controls="portal-panel-student"
            onclick="switchLoginPortal('student')"
            class="flex items-center justify-center gap-2 px-2.5 py-2.5 rounded-xl text-left transition-all duration-150 cursor-pointer text-slate-600 hover:text-teal-700 hover:bg-teal-50/80"
          >
            <i data-lucide="book-open-check" class="w-4 h-4 shrink-0"></i>
            <span class="min-w-0 leading-tight">
              <span class="block text-[11px] font-bold truncate">Peserta Didik</span>
              <span id="portal-tab-student-sub" class="block text-[9px] truncate text-slate-400">Akun Siswa</span>
            </span>
          </button>
        </div>

        <!-- PANEL 1: PENGAJAR, STAF & ADMIN -->
        <div
          id="portal-panel-staff"
          role="tabpanel"
          aria-labelledby="portal-tab-staff"
          class="flex-1 flex flex-col"
        >
          <p class="text-[11px] text-slate-600 leading-snug mb-3.5">
            Masuk menggunakan akun administrator, guru, atau sekretaris kelas untuk mengelola sistem sekolah.
          </p>

          <div id="staff-error" role="alert" class="hidden mb-3 p-2.5 bg-rose-50 border border-rose-200 rounded-xl text-[11px] font-medium text-rose-700"></div>

          <form id="staff-login-form" class="flex-1 flex flex-col justify-between space-y-3.5">
            <div class="space-y-2.5">
              <div>
                <label for="staff-username" class="block text-[11px] font-semibold text-slate-700 mb-1">Username / ID Pengguna</label>
                <div class="relative">
                  <i data-lucide="user" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                  <input
                    id="staff-username"
                    type="text"
                    required
                    autocomplete="username"
                    placeholder="admin, guru, atau sekretaris"
                    class="w-full pl-9 pr-3 py-2 text-xs sm:text-[13px] border border-slate-300 rounded-lg bg-slate-50/70 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-600 transition-colors"
                  >
                </div>
              </div>

              <div>
                <label for="staff-password" class="block text-[11px] font-semibold text-slate-700 mb-1">Kata Sandi</label>
                <div class="relative">
                  <i data-lucide="lock" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                  <input
                    id="staff-password"
                    type="password"
                    required
                    autocomplete="current-password"
                    placeholder="Masukkan kata sandi"
                    class="w-full pl-9 pr-9 py-2 text-xs sm:text-[13px] border border-slate-300 rounded-lg bg-slate-50/70 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-600 transition-colors"
                  >
                  <button
                    id="toggle-password-btn"
                    type="button"
                    aria-label="Tampilkan kata sandi"
                    class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 cursor-pointer"
                  >
                    <i id="eye-open-icon" data-lucide="eye" class="w-3.5 h-3.5"></i>
                    <i id="eye-closed-icon" data-lucide="eye-off" class="w-3.5 h-3.5 hidden"></i>
                  </button>
                </div>
              </div>

              <div class="bg-gradient-to-br from-indigo-50 via-sky-50/80 to-violet-50 border border-indigo-100 rounded-2xl p-3 space-y-2">
                <div class="text-[10px] font-bold uppercase tracking-wider text-indigo-800">Akun Standar Default</div>
                <div class="flex items-center justify-between gap-2 text-[11px] text-slate-700">
                  <span class="truncate">
                    Admin: <code class="font-mono font-semibold text-indigo-700">admin</code> / <code class="font-mono font-semibold text-indigo-700">admin</code>
                  </span>
                  <button
                    type="button"
                    onclick="fillStaff('admin','admin')"
                    class="px-2.5 py-1 text-[10px] font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg transition-colors cursor-pointer whitespace-nowrap shrink-0 shadow-xs"
                  >
                    Isi Admin
                  </button>
                </div>
                <div class="flex items-center justify-between gap-2 text-[11px] text-slate-700">
                  <span class="truncate">
                    Pengajar: <code class="font-mono font-semibold text-sky-700">guru</code> / <code class="font-mono font-semibold text-sky-700">guru123</code>
                  </span>
                  <button
                    type="button"
                    onclick="fillStaff('guru','guru123')"
                    class="px-2.5 py-1 text-[10px] font-bold text-white bg-sky-600 hover:bg-sky-700 rounded-lg transition-colors cursor-pointer whitespace-nowrap shrink-0 shadow-xs"
                  >
                    Isi Guru
                  </button>
                </div>
                <div class="flex items-center justify-between gap-2 text-[11px] text-slate-700">
                  <span class="truncate">
                    Sekretaris: <code class="font-mono font-semibold text-teal-700">sekretaris</code> / <code class="font-mono font-semibold text-teal-700">sekretaris123</code>
                  </span>
                  <button
                    type="button"
                    onclick="fillStaff('sekretaris','sekretaris123')"
                    class="px-2.5 py-1 text-[10px] font-bold text-white bg-teal-600 hover:bg-teal-700 rounded-lg transition-colors cursor-pointer whitespace-nowrap shrink-0 shadow-xs"
                  >
                    Isi Sekretaris
                  </button>
                </div>
              </div>
            </div>

            <button
              id="staff-submit-btn"
              type="submit"
              class="w-full py-3 px-5 bg-gradient-to-r from-indigo-600 via-violet-600 to-blue-600 hover:from-indigo-700 hover:via-violet-700 hover:to-blue-700 hover:-translate-y-0.5 active:translate-y-0 disabled:opacity-50 text-white font-bold text-xs sm:text-[13px] rounded-xl shadow-lg shadow-indigo-500/30 transition-all duration-150 flex items-center justify-center gap-2 cursor-pointer whitespace-nowrap"
            >
              <i data-lucide="key-round" class="w-4 h-4 shrink-0"></i>
              <span id="staff-submit-label">Masuk Pengajar &amp; Admin</span>
            </button>
          </form>
        </div>

        <!-- PANEL 2: PESERTA DIDIK -->
        <div
          id="portal-panel-student"
          role="tabpanel"
          aria-labelledby="portal-tab-student"
          class="hidden flex-1 flex flex-col"
        >
          <p id="portal-header-desc" class="text-[11px] text-slate-600 leading-snug mb-3.5">
            Masuk menggunakan akun siswa tanpa kata sandi untuk membuka layanan kelas, rapor, dan ruang aspirasi.
          </p>

          <div id="student-error" role="alert" class="hidden mb-3 p-2.5 bg-rose-50 border border-rose-200 rounded-xl text-[11px] font-medium text-rose-800"></div>

          <form id="student-portal-form" class="flex-1 flex flex-col justify-between space-y-3.5">
            <div class="space-y-2.5">
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                  <label for="stu-grade-level" class="block text-[11px] font-semibold text-slate-700 mb-1">1. Kelas Tingkat</label>
                  <select
                    id="stu-grade-level"
                    class="w-full px-2.5 py-2 text-xs sm:text-[13px] border border-slate-300 rounded-lg bg-slate-50/70 focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-600"
                  >
                    <?php foreach ($gradeLevels as $gl): ?>
                      <option value="<?= e($gl) ?>"><?= e($gl) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div>
                  <label for="stu-class-id" class="block text-[11px] font-semibold text-slate-700 mb-1">2. Pilih Kelas</label>
                  <select
                    id="stu-class-id"
                    class="w-full px-2.5 py-2 text-xs sm:text-[13px] border border-slate-300 rounded-lg bg-slate-50/70 focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-600"
                  ></select>
                </div>
              </div>

              <div>
                <label for="stu-student-id" class="block text-[11px] font-semibold text-slate-700 mb-1">
                  3. Nama Peserta Didik <span class="font-normal text-slate-400">(opsional)</span>
                </label>
                <select
                  id="stu-student-id"
                  class="w-full px-2.5 py-2 text-xs sm:text-[13px] border border-slate-300 rounded-lg bg-slate-50/70 focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-600"
                ></select>
              </div>

              <?php if (count($studentPortalUsers) > 0): ?>
                <div class="bg-gradient-to-br from-emerald-50 via-teal-50/80 to-cyan-50 border border-emerald-200/80 rounded-2xl p-3 space-y-1.5">
                  <div class="flex items-center justify-between gap-2">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-800">Akun Portal Terdaftar</span>
                    <span id="portal-active-username" class="text-[10px] font-semibold text-emerald-700"></span>
                  </div>
                  <div id="portal-accounts-list" class="flex flex-wrap gap-1.5 max-h-24 overflow-y-auto overscroll-contain portal-online-scroll pr-0.5">
                    <?php foreach ($studentPortalUsers as $spu):
                      $spuClsName = '';
                      if (!empty($spu['classId'])) {
                          foreach ($classes as $cObj) {
                              if (($cObj['id'] ?? '') === $spu['classId']) {
                                  $spuClsName = (string)($cObj['name'] ?? '');
                                  break;
                              }
                          }
                      }
                    ?>
                      <button
                        type="button"
                        data-portal-id="<?= e($spu['id']) ?>"
                        class="portal-acc-btn px-2.5 py-1 text-[10px] font-bold rounded-lg border transition-all cursor-pointer whitespace-nowrap bg-white text-emerald-800 border-emerald-200 hover:bg-emerald-50 hover:border-emerald-300"
                      >
                        <?= e($spu['name']) ?><?= $spuClsName !== '' ? ' · ' . e($spuClsName) : '' ?>
                      </button>
                    <?php endforeach; ?>
                  </div>
                </div>
              <?php endif; ?>

              <div id="portal-password-wrap" class="hidden">
                <div class="flex items-center justify-between gap-2 mb-1">
                  <label for="stu-password" class="block text-[11px] font-semibold text-slate-700">4. Kata Sandi Portal</label>
                  <span id="portal-password-username" class="text-[10px] font-mono font-semibold text-teal-700"></span>
                </div>
                <div class="relative">
                  <i data-lucide="lock" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                  <input
                    id="stu-password"
                    type="password"
                    autocomplete="current-password"
                    placeholder="Masukkan kata sandi portal"
                    class="w-full pl-9 pr-9 py-2 text-xs sm:text-[13px] border border-slate-300 rounded-lg bg-slate-50/70 focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-600 transition-colors"
                  >
                  <button
                    id="toggle-stu-password-btn"
                    type="button"
                    aria-label="Lihat kata sandi"
                    class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 cursor-pointer"
                  >
                    <i id="stu-eye-open-icon" data-lucide="eye" class="w-3.5 h-3.5"></i>
                    <i id="stu-eye-closed-icon" data-lucide="eye-off" class="w-3.5 h-3.5 hidden"></i>
                  </button>
                </div>
              </div>

              <div id="portal-lock-notice" class="hidden flex items-start gap-2 bg-amber-50/90 border border-amber-200 rounded-xl px-2.5 py-2 text-[10px] text-amber-900">
                <i data-lucide="lock" class="w-3.5 h-3.5 text-amber-600 shrink-0 mt-0.5"></i>
                <span id="portal-lock-notice-text"></span>
              </div>
            </div>

            <button
              id="student-login-btn"
              type="submit"
              class="w-full py-3 px-5 bg-gradient-to-r from-emerald-500 via-teal-500 to-cyan-500 hover:from-emerald-600 hover:via-teal-600 hover:to-cyan-600 hover:-translate-y-0.5 active:translate-y-0 disabled:opacity-50 text-white font-bold text-xs sm:text-[13px] rounded-xl shadow-lg shadow-teal-500/30 transition-all duration-150 flex items-center justify-center gap-2 cursor-pointer whitespace-nowrap"
            >
              <i data-lucide="graduation-cap" class="w-4 h-4 shrink-0"></i>
              <span id="student-login-label" class="truncate">Masuk Portal Peserta Didik</span>
            </button>
          </form>
        </div>
      </div>
    </section>
  </main>

  <!-- Modal Daftar Lengkap Status Online Portal (Scrollable untuk banyak akun) -->
  <div
    id="presence-modal-overlay"
    class="hidden fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-xs flex items-center justify-center p-3 sm:p-5"
    role="dialog"
    aria-modal="true"
    aria-labelledby="presence-modal-title"
  >
    <div class="w-full max-w-2xl bg-white rounded-2xl border border-indigo-100 shadow-2xl overflow-hidden flex flex-col max-h-[85vh]">
      <div class="px-4 py-3 border-b border-slate-200/80 flex items-center justify-between gap-3 bg-gradient-to-r from-indigo-50/70 via-white to-teal-50/70 shrink-0">
        <div class="flex items-center gap-2 min-w-0">
          <div class="w-8 h-8 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-600 flex items-center justify-center shrink-0">
            <i data-lucide="users" class="w-4 h-4"></i>
          </div>
          <div class="min-w-0">
            <div class="flex items-center gap-2">
              <h2 id="presence-modal-title" class="text-sm font-bold text-slate-900 truncate">Status Online Portal</h2>
              <span id="presence-modal-total" class="px-2 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-[11px] font-bold font-mono tabular-nums text-emerald-700 shrink-0">0 aktif</span>
            </div>
            <p class="text-[11px] text-slate-500 truncate">Pembaruan otomatis setiap 5 detik · Daftar dapat digulir</p>
          </div>
        </div>

        <div class="flex items-center gap-1.5 shrink-0">
          <span id="presence-modal-countdown" class="text-[10px] font-mono tabular-nums font-semibold text-slate-400">5d</span>
          <button
            id="btn-presence-modal-refresh"
            type="button"
            title="Muat ulang status online"
            aria-label="Muat ulang status online"
            class="p-1.5 rounded-lg text-slate-500 hover:text-indigo-700 hover:bg-indigo-50 transition-colors cursor-pointer disabled:opacity-50"
          >
            <i id="icon-presence-modal-refresh" data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
          </button>
          <button
            id="btn-presence-modal-close"
            type="button"
            title="Tutup daftar"
            aria-label="Tutup daftar"
            class="p-1.5 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition-colors cursor-pointer"
          >
            <i data-lucide="x" class="w-4 h-4"></i>
          </button>
        </div>
      </div>

      <div class="px-4 py-2.5 border-b border-slate-100 bg-slate-50/60 flex flex-col sm:flex-row sm:items-center justify-between gap-2 shrink-0">
        <div class="grid grid-cols-3 gap-1 bg-slate-200/60 p-0.5 rounded-lg">
          <button type="button" data-presence-tab="all" class="presence-modal-tab-btn px-2.5 py-1 rounded-md text-[11px] font-semibold transition-colors cursor-pointer whitespace-nowrap bg-white text-slate-900 shadow-2xs">
            Semua (<span data-presence-count="all">0</span>)
          </button>
          <button type="button" data-presence-tab="staff" class="presence-modal-tab-btn px-2.5 py-1 rounded-md text-[11px] font-semibold transition-colors cursor-pointer whitespace-nowrap text-slate-600 hover:text-indigo-700">
            Pengajar (<span data-presence-count="staff">0</span>)
          </button>
          <button type="button" data-presence-tab="student" class="presence-modal-tab-btn px-2.5 py-1 rounded-md text-[11px] font-semibold transition-colors cursor-pointer whitespace-nowrap text-slate-600 hover:text-teal-700">
            Siswa (<span data-presence-count="student">0</span>)
          </button>
        </div>

        <div class="relative sm:w-64">
          <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
          <input
            id="presence-modal-search"
            type="text"
            placeholder="Cari nama, peran, kelas..."
            aria-label="Cari nama, peran, atau kelas"
            class="w-full pl-8 pr-7 py-1.5 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-800"
          >
          <button
            id="presence-modal-search-clear"
            type="button"
            aria-label="Bersihkan pencarian"
            class="hidden absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 cursor-pointer"
          >
            <i data-lucide="x" class="w-3.5 h-3.5"></i>
          </button>
        </div>
      </div>

      <div id="presence-modal-body" class="p-4 flex-1 min-h-0 overflow-y-auto overscroll-contain portal-online-scroll space-y-4">
        <div id="presence-modal-staff-box" class="rounded-xl bg-indigo-50/50 border border-indigo-100 p-3">
          <div class="flex items-center justify-between gap-2 mb-2">
            <span class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-indigo-800">
              <i data-lucide="shield-check" class="w-3.5 h-3.5 text-indigo-600 shrink-0"></i>
              Portal Pengajar &amp; Admin
            </span>
            <span id="presence-modal-staff-count" class="text-xs font-mono tabular-nums font-bold text-indigo-700">0 aktif</span>
          </div>
          <div id="presence-modal-staff-list" class="text-xs text-slate-500 italic py-1">Belum ada pengguna yang aktif di portal ini.</div>
        </div>

        <div id="presence-modal-student-box" class="rounded-xl bg-teal-50/50 border border-teal-100 p-3">
          <div class="flex items-center justify-between gap-2 mb-2">
            <span class="inline-flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-teal-800">
              <i data-lucide="graduation-cap" class="w-3.5 h-3.5 text-teal-600 shrink-0"></i>
              Portal Peserta Didik
            </span>
            <span id="presence-modal-student-count" class="text-xs font-mono tabular-nums font-bold text-teal-700">0 aktif</span>
          </div>
          <div id="presence-modal-student-list" class="text-xs text-slate-500 italic py-1">Belum ada peserta didik yang aktif di portal ini.</div>
        </div>
      </div>
    </div>
  </div>

  <script src="assets/js/app.js"></script>
  <script>
    if (window.lucide && typeof window.lucide.createIcons === 'function') {
      window.lucide.createIcons();
    }

    const SKSD_HELPER = window.SKSD || {
      getToken: () => '',
      setToken: () => {},
      clearToken: () => {},
      async post(action, payload) {
        const res = await fetch('api.php?action=' + encodeURIComponent(action), {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload || {}),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.error || 'Permintaan gagal (' + res.status + ')');
        return data;
      },
    };

    const CLASSES = <?= json_encode($classes, JSON_UNESCAPED_UNICODE) ?>;
    const STUDENTS = <?= json_encode($students, JSON_UNESCAPED_UNICODE) ?>;
    const PORTAL_USERS = <?= json_encode($studentPortalUsers, JSON_UNESCAPED_UNICODE) ?>;
    const SCHOOL_CITY = <?= json_encode($schoolCity, JSON_UNESCAPED_UNICODE) ?>;

    let selectedPortalAccountId = '';

    // Timer Waktu Realtime (1 detik)
    (function initLoginClock() {
      const timeEl = document.getElementById('login-clock-time');
      const tzEl = document.getElementById('login-clock-tz');
      const dateEl = document.getElementById('login-clock-date');
      function updateClock() {
        const now = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        if (timeEl) {
          timeEl.textContent = `${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}`;
        }
        if (dateEl) {
          try {
            dateEl.textContent = new Intl.DateTimeFormat('id-ID', {
              weekday: 'long',
              day: 'numeric',
              month: 'short',
              year: 'numeric',
            }).format(now);
          } catch {
            dateEl.textContent = now.toDateString();
          }
        }
        if (tzEl) {
          const offsetMin = -now.getTimezoneOffset();
          tzEl.textContent = offsetMin === 420 ? 'WIB' : offsetMin === 480 ? 'WITA' : offsetMin === 540 ? 'WIT' : '';
        }
      }
      updateClock();
      setInterval(updateClock, 1000);
    })();

    // Cuaca & Lokasi Pojok Kiri Atas
    (function initLoginWeather() {
      const summaryBox = document.getElementById('weather-summary-box');
      const locEl = document.getElementById('weather-location');
      const regionEl = document.getElementById('weather-region');
      const metaEl = document.getElementById('weather-meta');
      const errEl = document.getElementById('weather-error');
      const gpsBtn = document.getElementById('btn-weather-gps');
      const gpsIcon = document.getElementById('icon-weather-gps');
      const refBtn = document.getElementById('btn-weather-refresh');
      const refIcon = document.getElementById('icon-weather-refresh');
      let currentCoords = null;

      function weatherIconSvg(code, isDay) {
        if (code === 0) {
          return isDay
            ? '<svg class="w-4 h-4 text-amber-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg>'
            : '<svg class="w-4 h-4 text-indigo-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>';
        }
        if (code === 1 || code === 2) {
          return '<svg class="w-4 h-4 text-amber-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="M20 12h2"/><path d="m19.07 4.93-1.41 1.41"/><path d="M15.947 12.65a4 4 0 0 0-5.925-4.128"/><path d="M13 22H7a5 5 0 1 1 4.9-6H13a3 3 0 0 1 0 6Z"/></svg>';
        }
        if (code >= 51 && code <= 82) {
          return '<svg class="w-4 h-4 text-sky-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14.899A7 7 0 1 1 15.71 8h1.79a4.5 4.5 0 0 1 2.5 8.242"/><path d="M16 14v6"/><path d="M8 14v6"/><path d="M12 16v6"/></svg>';
        }
        if (code >= 95) {
          return '<svg class="w-4 h-4 text-violet-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 16.326A7 7 0 1 1 15.71 8h1.79a4.5 4.5 0 0 1 .5 8.973"/><path d="m13 12-3 5h4l-3 5"/></svg>';
        }
        return '<svg class="w-4 h-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z"/></svg>';
      }

      async function fetchWeather(coords) {
        if (refBtn) refBtn.disabled = true;
        if (refIcon) refIcon.classList.add('animate-spin');
        if (errEl) errEl.classList.add('hidden');
        try {
          const params = new URLSearchParams({ action: 'weather' });
          if (coords && typeof coords.lat === 'number' && typeof coords.lon === 'number') {
            params.set('lat', String(coords.lat));
            params.set('lon', String(coords.lon));
          } else if (SCHOOL_CITY) {
            params.set('city', SCHOOL_CITY);
          }
          const res = await fetch('api.php?' + params.toString(), { credentials: 'same-origin' });
          const data = await res.json();
          if (!res.ok) throw new Error(data.error || 'Gagal memuat cuaca');
          if (summaryBox) {
            summaryBox.innerHTML = `
              <div class="w-7 h-7 rounded-lg bg-sky-50/90 border border-sky-100 flex items-center justify-center shrink-0">
                ${weatherIconSvg(Number(data.weatherCode || 0), Boolean(data.isDay))}
              </div>
              <div>
                <div class="font-mono tabular-nums text-sm font-bold text-slate-900 leading-none">${escapeHtml(data.temperature)}°C</div>
                <div class="text-[10px] font-medium text-slate-600 mt-0.5 whitespace-nowrap">${escapeHtml(data.conditionLabel || '')}</div>
              </div>
            `;
          }
          if (locEl) locEl.textContent = data.locationName || SCHOOL_CITY || 'Tulungagung';
          if (regionEl) regionEl.textContent = data.region ? '· ' + data.region : '';
          if (metaEl) {
            metaEl.className = 'hidden sm:inline-flex items-center gap-1 text-[10px] font-mono tabular-nums text-slate-500';
            metaEl.textContent = `${data.humidity}% · ${data.windSpeed}km/j`;
          }
        } catch (err) {
          if (summaryBox && summaryBox.textContent.includes('Memuat')) {
            summaryBox.innerHTML = '<div class="text-[10px] text-slate-400">Cuaca offline</div>';
          }
          if (errEl) {
            errEl.textContent = err.message || 'Cuaca tidak tersedia';
            errEl.classList.remove('hidden');
          }
        } finally {
          if (refBtn) refBtn.disabled = false;
          if (refIcon) refIcon.classList.remove('animate-spin');
        }
      }

      if (gpsBtn) {
        gpsBtn.addEventListener('click', () => {
          if (!navigator.geolocation) {
            if (errEl) {
              errEl.textContent = 'Browser tidak mendukung deteksi GPS.';
              errEl.classList.remove('hidden');
            }
            return;
          }
          gpsBtn.disabled = true;
          if (gpsIcon) gpsIcon.classList.add('animate-pulse', 'text-indigo-600');
          navigator.geolocation.getCurrentPosition(
            (pos) => {
              currentCoords = { lat: pos.coords.latitude, lon: pos.coords.longitude };
              gpsBtn.disabled = false;
              if (gpsIcon) gpsIcon.classList.remove('animate-pulse', 'text-indigo-600');
              fetchWeather(currentCoords);
            },
            () => {
              gpsBtn.disabled = false;
              if (gpsIcon) gpsIcon.classList.remove('animate-pulse', 'text-indigo-600');
              if (errEl) {
                errEl.textContent = 'Izin lokasi ditolak. Menampilkan cuaca wilayah sekolah.';
                errEl.classList.remove('hidden');
              }
            },
            { enableHighAccuracy: false, timeout: 7000, maximumAge: 300000 }
          );
        });
      }

      if (refBtn) {
        refBtn.addEventListener('click', () => fetchWeather(currentCoords));
      }

      fetchWeather(null);
      if (navigator.permissions && typeof navigator.permissions.query === 'function' && navigator.geolocation) {
        navigator.permissions.query({ name: 'geolocation' }).then((status) => {
          if (status.state === 'granted') {
            navigator.geolocation.getCurrentPosition(
              (pos) => {
                currentCoords = { lat: pos.coords.latitude, lon: pos.coords.longitude };
                fetchWeather(currentCoords);
              },
              () => {},
              { maximumAge: 300000, timeout: 5000 }
            );
          }
        }).catch(() => {});
      }
    })();

    const CANONICAL_APP_URL = <?= json_encode(APP_CANONICAL_URL, JSON_UNESCAPED_SLASHES) ?>;
    const CANONICAL_HOST = <?= json_encode(APP_CANONICAL_HOST, JSON_UNESCAPED_UNICODE) ?>;

    // Status Online Pengguna Per Portal (Pojok Kanan Atas — Terkunci ke URL Kanonik & Reload Otomatis 5 Detik)
    (function initLoginOnlinePresence() {
      const widgetHeader = document.getElementById('presence-widget-header');
      const widgetBody = document.getElementById('presence-widget-body');
      const collapseBtn = document.getElementById('btn-presence-collapse');
      const collapseIconUp = document.getElementById('icon-presence-collapse-up');
      const collapseIconDown = document.getElementById('icon-presence-collapse-down');
      const expandBtn = document.getElementById('btn-presence-expand');
      const seeAllBtn = document.getElementById('btn-presence-see-all');
      const widgetFooter = document.getElementById('presence-widget-footer');
      const totalBadge = document.getElementById('presence-total-badge');
      const countdownEl = document.getElementById('presence-countdown');
      const syncStateEl = document.getElementById('presence-sync-state');
      const refreshBtn = document.getElementById('btn-presence-refresh');
      const refreshIcon = document.getElementById('icon-presence-refresh');
      const searchWrap = document.getElementById('presence-search-wrap');
      const searchInput = document.getElementById('presence-search-input');
      const searchClear = document.getElementById('presence-search-clear');
      const staffBox = document.getElementById('presence-staff-box');
      const staffCountEl = document.getElementById('presence-staff-count');
      const staffListEl = document.getElementById('presence-staff-list');
      const studentBox = document.getElementById('presence-student-box');
      const studentCountEl = document.getElementById('presence-student-count');
      const studentListEl = document.getElementById('presence-student-list');

      // Elemen Modal Daftar Lengkap
      const modalOverlay = document.getElementById('presence-modal-overlay');
      const modalTotalEl = document.getElementById('presence-modal-total');
      const modalCountdownEl = document.getElementById('presence-modal-countdown');
      const modalRefreshBtn = document.getElementById('btn-presence-modal-refresh');
      const modalRefreshIcon = document.getElementById('icon-presence-modal-refresh');
      const modalCloseBtn = document.getElementById('btn-presence-modal-close');
      const modalSearchInput = document.getElementById('presence-modal-search');
      const modalSearchClear = document.getElementById('presence-modal-search-clear');
      const modalStaffBox = document.getElementById('presence-modal-staff-box');
      const modalStaffCountEl = document.getElementById('presence-modal-staff-count');
      const modalStaffListEl = document.getElementById('presence-modal-staff-list');
      const modalStudentBox = document.getElementById('presence-modal-student-box');
      const modalStudentCountEl = document.getElementById('presence-modal-student-count');
      const modalStudentListEl = document.getElementById('presence-modal-student-list');

      let secLeft = 5;
      let activeTab = 'all';
      let query = '';
      let isCollapsed = false;
      let lastPresenceData = { staff: [], student: [], totalOnline: 0 };

      function getPresenceEndpoints(bust) {
        const currentHost = (window.location.hostname || '').toLowerCase();
        const isOnCanonicalHost = currentHost === CANONICAL_HOST;
        const isLocalDev = currentHost === 'localhost' || currentHost === '127.0.0.1';
        const canonicalSekolahku = CANONICAL_APP_URL + 'sekolahku/api.php?action=presence_list&_t=' + bust;
        const canonicalRoot = CANONICAL_APP_URL + 'api.php?action=presence_list&_t=' + bust;
        const relativeLocal = 'api.php?action=presence_list&_t=' + bust;

        if (isOnCanonicalHost || isLocalDev) {
          return [relativeLocal, canonicalRoot, canonicalSekolahku];
        }
        return [canonicalRoot, canonicalSekolahku, relativeLocal];
      }

      function syncTabButtons() {
        document.querySelectorAll('.presence-tab-btn').forEach((btn) => {
          const t = btn.getAttribute('data-presence-tab');
          const isActive = t === activeTab;
          const activeColor = t === 'staff' ? 'text-indigo-700' : (t === 'student' ? 'text-teal-700' : 'text-slate-900');
          const inactiveColor = t === 'staff' ? 'text-slate-600 hover:text-indigo-700' : (t === 'student' ? 'text-slate-600 hover:text-teal-700' : 'text-slate-600 hover:text-slate-900');
          btn.className = `presence-tab-btn px-1.5 py-1 rounded-md text-[10px] font-semibold transition-colors cursor-pointer truncate ${isActive ? `bg-white ${activeColor} shadow-2xs` : inactiveColor}`;
        });
        document.querySelectorAll('.presence-modal-tab-btn').forEach((btn) => {
          const t = btn.getAttribute('data-presence-tab');
          const isActive = t === activeTab;
          const activeColor = t === 'staff' ? 'text-indigo-700' : (t === 'student' ? 'text-teal-700' : 'text-slate-900');
          const inactiveColor = t === 'staff' ? 'text-slate-600 hover:text-indigo-700' : (t === 'student' ? 'text-slate-600 hover:text-teal-700' : 'text-slate-600 hover:text-slate-900');
          btn.className = `presence-modal-tab-btn px-2.5 py-1 rounded-md text-[11px] font-semibold transition-colors cursor-pointer whitespace-nowrap ${isActive ? `bg-white ${activeColor} shadow-2xs` : inactiveColor}`;
        });
      }

      function setQueryValue(nextVal) {
        query = nextVal || '';
        if (searchInput && searchInput.value !== query) searchInput.value = query;
        if (modalSearchInput && modalSearchInput.value !== query) modalSearchInput.value = query;
        if (searchClear) searchClear.classList.toggle('hidden', query.trim() === '');
        if (modalSearchClear) modalSearchClear.classList.toggle('hidden', query.trim() === '');
        renderPresence(lastPresenceData);
      }

      function renderPresence(data) {
        lastPresenceData = data || { staff: [], student: [], totalOnline: 0 };
        const staff = Array.isArray(lastPresenceData.staff) ? lastPresenceData.staff : [];
        const student = Array.isArray(lastPresenceData.student) ? lastPresenceData.student : [];
        const total = Number(lastPresenceData.totalOnline) || (staff.length + student.length);
        const normQ = query.trim().toLowerCase();

        const filteredStaff = !normQ
          ? staff
          : staff.filter((u) => {
              const roleTag = u.role === 'admin' ? 'admin' : (u.role === 'sekretaris' ? 'sekretaris' : 'guru');
              return String(u.name || '').toLowerCase().includes(normQ)
                || roleTag.includes(normQ)
                || String(u.activeMenuLabel || '').toLowerCase().includes(normQ);
            });

        const filteredStudent = !normQ
          ? student
          : student.filter((u) =>
              String(u.name || '').toLowerCase().includes(normQ)
              || String(u.className || '').toLowerCase().includes(normQ)
              || String(u.activeMenuLabel || '').toLowerCase().includes(normQ)
            );

        if (totalBadge) totalBadge.textContent = String(total);
        if (modalTotalEl) modalTotalEl.textContent = `${total} aktif`;
        document.querySelectorAll('[data-presence-count="all"]').forEach((el) => { el.textContent = String(total); });
        document.querySelectorAll('[data-presence-count="staff"]').forEach((el) => { el.textContent = String(staff.length); });
        document.querySelectorAll('[data-presence-count="student"]').forEach((el) => { el.textContent = String(student.length); });

        if (searchWrap) searchWrap.classList.toggle('hidden', total < 4 && normQ === '');
        if (widgetFooter) widgetFooter.classList.toggle('hidden', total <= 3);
        if (seeAllBtn) seeAllBtn.textContent = `Lihat Semua (${total})`;

        if (staffBox) staffBox.classList.toggle('hidden', activeTab === 'student');
        if (studentBox) studentBox.classList.toggle('hidden', activeTab === 'staff');
        if (modalStaffBox) modalStaffBox.classList.toggle('hidden', activeTab === 'student');
        if (modalStudentBox) modalStudentBox.classList.toggle('hidden', activeTab === 'staff');

        if (staffCountEl) staffCountEl.textContent = normQ ? `${filteredStaff.length}/${staff.length} aktif` : `${staff.length} aktif`;
        if (studentCountEl) studentCountEl.textContent = normQ ? `${filteredStudent.length}/${student.length} aktif` : `${student.length} aktif`;
        if (modalStaffCountEl) modalStaffCountEl.textContent = `${filteredStaff.length} aktif`;
        if (modalStudentCountEl) modalStudentCountEl.textContent = `${filteredStudent.length} aktif`;

        if (syncStateEl) {
          syncStateEl.textContent = 'Live';
          syncStateEl.className = 'text-[9px] font-semibold text-emerald-700 shrink-0';
        }

        const staffListMaxH = activeTab === 'staff' ? 'max-h-48' : 'max-h-28';
        if (staffListEl) {
          if (filteredStaff.length > 0) {
            staffListEl.className = '';
            staffListEl.innerHTML = `<ul class="space-y-1 ${staffListMaxH} overflow-y-auto overscroll-contain portal-online-scroll pr-1">` + filteredStaff.map((u) => {
              const roleTag = u.role === 'admin' ? 'Admin' : (u.role === 'sekretaris' ? 'Sekretaris' : 'Guru');
              const menuHint = u.activeMenuLabel ? `Sedang membuka: ${u.activeMenuLabel}` : '';
              return `<li class="flex items-center justify-between gap-1.5 text-[11px] bg-white/90 rounded-md px-2 py-1 border border-indigo-100/70" title="${escapeHtml(menuHint)}">
                <div class="flex items-center gap-1.5 min-w-0">
                  <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                  <span class="font-semibold text-slate-800 truncate">${escapeHtml(u.name || '')}</span>
                </div>
                <span class="text-[9px] font-semibold text-indigo-700 bg-indigo-50 px-1.5 py-0.5 rounded shrink-0">${escapeHtml(roleTag)}</span>
              </li>`;
            }).join('') + `</ul>`;
          } else {
            staffListEl.className = 'text-[10px] text-slate-500 italic py-0.5';
            staffListEl.textContent = normQ ? 'Tidak ada hasil cocok' : 'Belum ada yang aktif';
          }
        }

        const studentListMaxH = activeTab === 'student' ? 'max-h-48' : 'max-h-28';
        if (studentListEl) {
          if (filteredStudent.length > 0) {
            studentListEl.className = '';
            studentListEl.innerHTML = `<ul class="space-y-1 ${studentListMaxH} overflow-y-auto overscroll-contain portal-online-scroll pr-1">` + filteredStudent.map((u) => {
              const menuHint = u.activeMenuLabel ? `Sedang membuka: ${u.activeMenuLabel}` : '';
              return `<li class="flex items-center justify-between gap-1.5 text-[11px] bg-white/90 rounded-md px-2 py-1 border border-teal-100/70" title="${escapeHtml(menuHint)}">
                <div class="flex items-center gap-1.5 min-w-0">
                  <span class="w-1.5 h-1.5 rounded-full bg-teal-500 shrink-0"></span>
                  <span class="font-semibold text-slate-800 truncate">${escapeHtml(u.name || '')}</span>
                </div>
                ${u.className ? `<span class="text-[9px] font-semibold text-teal-700 bg-teal-50 px-1.5 py-0.5 rounded shrink-0">${escapeHtml(u.className)}</span>` : ''}
              </li>`;
            }).join('') + `</ul>`;
          } else {
            studentListEl.className = 'text-[10px] text-slate-500 italic py-0.5';
            studentListEl.textContent = normQ ? 'Tidak ada hasil cocok' : 'Belum ada yang aktif';
          }
        }

        // Render ke Modal Daftar Lengkap
        if (modalStaffListEl) {
          if (filteredStaff.length > 0) {
            modalStaffListEl.className = '';
            modalStaffListEl.innerHTML = `<ul class="grid grid-cols-1 sm:grid-cols-2 gap-2">` + filteredStaff.map((u) => {
              const roleTag = u.role === 'admin' ? 'Admin' : (u.role === 'sekretaris' ? 'Sekretaris' : 'Guru');
              const menuText = u.activeMenuLabel ? `<div class="text-[10px] text-slate-500 truncate pl-3.5 mt-0.5">${escapeHtml(u.activeMenuLabel)}</div>` : '';
              return `<li class="flex items-center justify-between gap-2 bg-white rounded-lg px-2.5 py-2 border border-indigo-100/80 shadow-2xs">
                <div class="min-w-0">
                  <div class="flex items-center gap-1.5 min-w-0">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                    <span class="text-xs font-semibold text-slate-800 truncate">${escapeHtml(u.name || '')}</span>
                  </div>
                  ${menuText}
                </div>
                <span class="text-[10px] font-semibold text-indigo-700 bg-indigo-50 px-2 py-0.5 rounded shrink-0">${escapeHtml(roleTag)}</span>
              </li>`;
            }).join('') + `</ul>`;
          } else {
            modalStaffListEl.className = 'text-xs text-slate-500 italic py-1';
            modalStaffListEl.textContent = normQ ? 'Tidak ada akun pengajar/admin yang cocok.' : 'Belum ada pengguna yang aktif di portal ini.';
          }
        }

        if (modalStudentListEl) {
          if (filteredStudent.length > 0) {
            modalStudentListEl.className = '';
            modalStudentListEl.innerHTML = `<ul class="grid grid-cols-1 sm:grid-cols-2 gap-2">` + filteredStudent.map((u) => {
              const menuText = u.activeMenuLabel ? `<div class="text-[10px] text-slate-500 truncate pl-3.5 mt-0.5">${escapeHtml(u.activeMenuLabel)}</div>` : '';
              return `<li class="flex items-center justify-between gap-2 bg-white rounded-lg px-2.5 py-2 border border-teal-100/80 shadow-2xs">
                <div class="min-w-0">
                  <div class="flex items-center gap-1.5 min-w-0">
                    <span class="w-2 h-2 rounded-full bg-teal-500 shrink-0"></span>
                    <span class="text-xs font-semibold text-slate-800 truncate">${escapeHtml(u.name || '')}</span>
                  </div>
                  ${menuText}
                </div>
                ${u.className ? `<span class="text-[10px] font-semibold text-teal-700 bg-teal-50 px-2 py-0.5 rounded shrink-0">${escapeHtml(u.className)}</span>` : ''}
              </li>`;
            }).join('') + `</ul>`;
          } else {
            modalStudentListEl.className = 'text-xs text-slate-500 italic py-1';
            modalStudentListEl.textContent = normQ ? 'Tidak ada akun peserta didik yang cocok.' : 'Belum ada peserta didik yang aktif di portal ini.';
          }
        }
      }

      async function fetchPresence() {
        if (refreshBtn) refreshBtn.disabled = true;
        if (modalRefreshBtn) modalRefreshBtn.disabled = true;
        if (refreshIcon) refreshIcon.classList.add('animate-spin');
        if (modalRefreshIcon) modalRefreshIcon.classList.add('animate-spin');
        const bust = Date.now();
        const endpoints = getPresenceEndpoints(bust);
        let synced = false;
        for (const url of endpoints) {
          try {
            const isSameOrigin = !url.startsWith('http');
            const res = await fetch(url, {
              credentials: isSameOrigin ? 'same-origin' : 'omit',
              cache: 'no-store',
            });
            if (!res.ok) continue;
            const data = await res.json();
            if (data && (Array.isArray(data.staff) || Array.isArray(data.student))) {
              renderPresence(data);
              synced = true;
              break;
            }
          } catch {
            // Coba endpoint berikutnya
          }
        }
        if (!synced && syncStateEl) {
          syncStateEl.textContent = 'Offline';
          syncStateEl.className = 'text-[9px] font-semibold text-amber-700 shrink-0';
        }
        if (refreshBtn) refreshBtn.disabled = false;
        if (modalRefreshBtn) modalRefreshBtn.disabled = false;
        if (refreshIcon) refreshIcon.classList.remove('animate-spin');
        if (modalRefreshIcon) modalRefreshIcon.classList.remove('animate-spin');
        secLeft = 5;
        if (countdownEl) countdownEl.textContent = '5d';
        if (modalCountdownEl) modalCountdownEl.textContent = '5d';
      }

      function openPresenceModal() {
        if (!modalOverlay) return;
        modalOverlay.classList.remove('hidden');
        renderPresence(lastPresenceData);
      }

      function closePresenceModal() {
        if (!modalOverlay) return;
        modalOverlay.classList.add('hidden');
      }

      document.querySelectorAll('.presence-tab-btn, .presence-modal-tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          activeTab = btn.getAttribute('data-presence-tab') || 'all';
          syncTabButtons();
          renderPresence(lastPresenceData);
        });
      });

      if (searchInput) searchInput.addEventListener('input', (e) => setQueryValue(e.target.value));
      if (modalSearchInput) modalSearchInput.addEventListener('input', (e) => setQueryValue(e.target.value));
      if (searchClear) searchClear.addEventListener('click', () => setQueryValue(''));
      if (modalSearchClear) modalSearchClear.addEventListener('click', () => setQueryValue(''));

      if (collapseBtn) {
        collapseBtn.addEventListener('click', () => {
          isCollapsed = !isCollapsed;
          if (widgetBody) widgetBody.classList.toggle('hidden', isCollapsed);
          if (widgetHeader) {
            widgetHeader.className = isCollapsed
              ? 'flex items-center justify-between gap-2 shrink-0'
              : 'flex items-center justify-between gap-2 pb-1.5 border-b border-slate-200/70 shrink-0';
          }
          collapseBtn.setAttribute('title', isCollapsed ? 'Tampilkan daftar online' : 'Sembunyikan daftar online');
          collapseBtn.setAttribute('aria-label', isCollapsed ? 'Tampilkan daftar online' : 'Sembunyikan daftar online');
          if (collapseIconUp) collapseIconUp.classList.toggle('hidden', isCollapsed);
          if (collapseIconDown) collapseIconDown.classList.toggle('hidden', !isCollapsed);
        });
      }

      if (expandBtn) expandBtn.addEventListener('click', openPresenceModal);
      if (seeAllBtn) seeAllBtn.addEventListener('click', openPresenceModal);
      if (modalCloseBtn) modalCloseBtn.addEventListener('click', closePresenceModal);
      if (modalOverlay) {
        modalOverlay.addEventListener('click', (e) => {
          if (e.target === modalOverlay) closePresenceModal();
        });
      }
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && modalOverlay && !modalOverlay.classList.contains('hidden')) {
          closePresenceModal();
        }
      });

      if (refreshBtn) refreshBtn.addEventListener('click', fetchPresence);
      if (modalRefreshBtn) modalRefreshBtn.addEventListener('click', fetchPresence);

      syncTabButtons();
      fetchPresence();
      setInterval(fetchPresence, 5000);
      setInterval(() => {
        secLeft = secLeft <= 1 ? 5 : secLeft - 1;
        if (countdownEl) countdownEl.textContent = secLeft + 'd';
        if (modalCountdownEl) modalCountdownEl.textContent = secLeft + 'd';
      }, 1000);
    })();

    let currentLoginPortal = 'staff';

    function syncPortalBannerText() {
      const badgeEl = document.getElementById('portal-header-badge');
      const titleEl = document.getElementById('portal-header-title');
      if (currentLoginPortal === 'staff') {
        if (badgeEl) badgeEl.textContent = 'Akses Terproteksi · Staf & Admin';
        if (titleEl) titleEl.textContent = 'Portal Pengajar & Admin';
      } else {
        const matched = typeof resolveMatchedPortalAccount === 'function' ? resolveMatchedPortalAccount() : null;
        const requiresStuPw = Boolean(matched && matched.hasPassword);
        if (badgeEl) badgeEl.textContent = requiresStuPw ? 'Akses Terproteksi · Kata Sandi' : 'Masuk Langsung · Tanpa Sandi';
        if (titleEl) titleEl.textContent = 'Portal Peserta Didik';
      }
    }

    function switchLoginPortal(mode) {
      const isStaff = mode !== 'student';
      currentLoginPortal = isStaff ? 'staff' : 'student';
      const card = document.getElementById('portal-login-card');
      const topBanner = document.getElementById('portal-top-banner');
      const iconStaff = document.getElementById('portal-banner-icon-staff');
      const iconStudent = document.getElementById('portal-banner-icon-student');
      const tabStaff = document.getElementById('portal-tab-staff');
      const tabStaffSub = document.getElementById('portal-tab-staff-sub');
      const tabStudent = document.getElementById('portal-tab-student');
      const tabStudentSub = document.getElementById('portal-tab-student-sub');
      const panelStaff = document.getElementById('portal-panel-staff');
      const panelStudent = document.getElementById('portal-panel-student');

      if (card) {
        card.className = isStaff
          ? 'bg-white/95 backdrop-blur-xl rounded-3xl overflow-hidden flex flex-col border border-white/80 shadow-2xl shadow-indigo-950/30 transition-shadow duration-200'
          : 'bg-white/95 backdrop-blur-xl rounded-3xl overflow-hidden flex flex-col border border-white/80 shadow-2xl shadow-teal-950/30 transition-shadow duration-200';
      }
      if (topBanner) {
        topBanner.className = isStaff
          ? 'relative px-5 py-4 text-white overflow-hidden bg-gradient-to-r from-indigo-600 via-violet-600 to-sky-500 transition-colors duration-200'
          : 'relative px-5 py-4 text-white overflow-hidden bg-gradient-to-r from-emerald-500 via-teal-500 to-cyan-500 transition-colors duration-200';
      }
      if (iconStaff) iconStaff.classList.toggle('hidden', !isStaff);
      if (iconStudent) iconStudent.classList.toggle('hidden', isStaff);
      if (tabStaff) {
        tabStaff.setAttribute('aria-selected', isStaff ? 'true' : 'false');
        tabStaff.className = isStaff
          ? 'flex items-center justify-center gap-2 px-2.5 py-2.5 rounded-xl text-left transition-all duration-150 cursor-pointer bg-gradient-to-r from-indigo-600 via-violet-600 to-blue-600 text-white shadow-md shadow-indigo-500/30'
          : 'flex items-center justify-center gap-2 px-2.5 py-2.5 rounded-xl text-left transition-all duration-150 cursor-pointer text-slate-600 hover:text-indigo-700 hover:bg-indigo-50/80';
      }
      if (tabStaffSub) {
        tabStaffSub.className = isStaff
          ? 'block text-[9px] truncate text-indigo-100'
          : 'block text-[9px] truncate text-slate-400';
      }
      if (tabStudent) {
        tabStudent.setAttribute('aria-selected', isStaff ? 'false' : 'true');
        tabStudent.className = isStaff
          ? 'flex items-center justify-center gap-2 px-2.5 py-2.5 rounded-xl text-left transition-all duration-150 cursor-pointer text-slate-600 hover:text-teal-700 hover:bg-teal-50/80'
          : 'flex items-center justify-center gap-2 px-2.5 py-2.5 rounded-xl text-left transition-all duration-150 cursor-pointer bg-gradient-to-r from-emerald-500 via-teal-500 to-cyan-500 text-white shadow-md shadow-teal-500/30';
      }
      if (tabStudentSub) {
        tabStudentSub.className = isStaff
          ? 'block text-[9px] truncate text-slate-400'
          : 'block text-[9px] truncate text-emerald-100';
      }
      if (panelStaff) {
        panelStaff.classList.toggle('hidden', !isStaff);
      }
      if (panelStudent) {
        panelStudent.classList.toggle('hidden', isStaff);
      }
      syncPortalBannerText();
    }

    function fillStaff(u, p) {
      switchLoginPortal('staff');
      document.getElementById('staff-username').value = u;
      document.getElementById('staff-password').value = p;
      document.getElementById('staff-error').classList.add('hidden');
    }

    // Toggle Password Visibility
    const pwInput = document.getElementById('staff-password');
    const togglePwBtn = document.getElementById('toggle-password-btn');
    const eyeOpen = document.getElementById('eye-open-icon');
    const eyeClosed = document.getElementById('eye-closed-icon');
    togglePwBtn.addEventListener('click', () => {
      const showing = pwInput.type === 'text';
      pwInput.type = showing ? 'password' : 'text';
      togglePwBtn.setAttribute('aria-label', showing ? 'Tampilkan kata sandi' : 'Sembunyikan kata sandi');
      eyeOpen.classList.toggle('hidden', !showing);
      eyeClosed.classList.toggle('hidden', showing);
    });

    const loginUrlParams = new URLSearchParams(window.location.search);
    if (loginUrlParams.get('logged_out') === '1' || loginUrlParams.get('session_expired') === '1') {
      SKSD_HELPER.clearToken();
      window.history.replaceState({}, '', 'login.php');
    } else if (SKSD_HELPER.getToken()) {
      window.location.href = 'index.php?sksd_token=' + encodeURIComponent(SKSD_HELPER.getToken());
    }

    // Staff Login Submit
    document.getElementById('staff-login-form').addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const errEl = document.getElementById('staff-error');
      const btn = document.getElementById('staff-submit-btn');
      const label = document.getElementById('staff-submit-label');
      errEl.classList.add('hidden');
      btn.disabled = true;
      label.textContent = 'Memeriksa Akun...';
      try {
        const presenceSid = typeof SKSD_HELPER.getPresenceSessionId === 'function' ? SKSD_HELPER.getPresenceSessionId() : '';
        const res = await SKSD_HELPER.post('auth_login', {
          mode: 'staff',
          username: document.getElementById('staff-username').value.trim(),
          password: pwInput.value,
          sessionId: presenceSid,
        });
        if (res.token) {
          SKSD_HELPER.setToken(res.token);
          window.location.href = 'index.php?sksd_token=' + encodeURIComponent(res.token);
        } else {
          window.location.href = 'index.php';
        }
      } catch (err) {
        errEl.textContent = err.message || 'Username atau kata sandi salah.';
        errEl.classList.remove('hidden');
        btn.disabled = false;
        label.textContent = 'Masuk Pengajar & Admin';
      }
    });

    // Portal Peserta Didik
    const gradeSel = document.getElementById('stu-grade-level');
    const classSel = document.getElementById('stu-class-id');
    const stuSel = document.getElementById('stu-student-id');
    const activeUserBadge = document.getElementById('portal-active-username');
    const studentBtnLabel = document.getElementById('student-login-label');

    function resolveMatchedPortalAccount() {
      if (selectedPortalAccountId) {
        const explicit = PORTAL_USERS.find((u) => u.id === selectedPortalAccountId);
        if (explicit) return explicit;
      }
      const sid = stuSel.value;
      if (sid) {
        const byStu = PORTAL_USERS.find((u) => u.studentId === sid);
        if (byStu) return byStu;
      }
      const cid = classSel.value;
      if (cid) {
        const byCls = PORTAL_USERS.find((u) => !u.studentId && u.classId === cid);
        if (byCls) return byCls;
      }
      return PORTAL_USERS.find((u) => !u.studentId && !u.classId) || null;
    }

    // Toggle Student Portal Password Visibility
    const stuPwInput = document.getElementById('stu-password');
    const toggleStuPwBtn = document.getElementById('toggle-stu-password-btn');
    const stuEyeOpen = document.getElementById('stu-eye-open-icon');
    const stuEyeClosed = document.getElementById('stu-eye-closed-icon');
    if (toggleStuPwBtn && stuPwInput) {
      toggleStuPwBtn.addEventListener('click', () => {
        const showing = stuPwInput.type === 'text';
        stuPwInput.type = showing ? 'password' : 'text';
        toggleStuPwBtn.setAttribute('aria-label', showing ? 'Lihat kata sandi' : 'Sembunyikan kata sandi');
        if (stuEyeOpen) stuEyeOpen.classList.toggle('hidden', !showing);
        if (stuEyeClosed) stuEyeClosed.classList.toggle('hidden', showing);
      });
    }
    if (stuPwInput) {
      stuPwInput.addEventListener('input', () => {
        document.getElementById('student-error')?.classList.add('hidden');
      });
    }

    function updatePortalSummary() {
      const matched = resolveMatchedPortalAccount();

      if (activeUserBadge) {
        activeUserBadge.innerHTML = matched
          ? `<span class="inline-flex items-center gap-1"><svg class="w-3 h-3 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>${escapeHtml(matched.username)}</span>`
          : '';
      }

      const requiresStuPw = Boolean(matched && matched.hasPassword);
      const portalBadgeEl = document.getElementById('portal-header-badge');
      const portalDescEl = document.getElementById('portal-header-desc');
      const portalPwWrap = document.getElementById('portal-password-wrap');
      const portalPwUserEl = document.getElementById('portal-password-username');
      if (currentLoginPortal === 'student' && portalBadgeEl) {
        portalBadgeEl.textContent = requiresStuPw
          ? 'Akses Terproteksi · Kata Sandi'
          : 'Masuk Langsung · Tanpa Sandi';
      }
      if (portalDescEl) {
        portalDescEl.textContent = requiresStuPw
          ? 'Pilih kelas atau nama peserta didik dan masukkan kata sandi akun siswa untuk membuka layanan kelas, rapor, dan ruang aspirasi.'
          : 'Masuk menggunakan akun siswa tanpa kata sandi untuk membuka layanan kelas, rapor, dan ruang aspirasi.';
      }
      if (portalPwWrap) {
        portalPwWrap.classList.toggle('hidden', !requiresStuPw);
      }
      if (stuPwInput) {
        stuPwInput.required = requiresStuPw;
        if (!requiresStuPw) stuPwInput.value = '';
      }
      if (portalPwUserEl) {
        portalPwUserEl.textContent = matched ? `Akun: ${matched.username}` : '';
      }

      document.querySelectorAll('.portal-acc-btn').forEach((btn) => {
        const isActive = !!(matched && btn.dataset.portalId === matched.id);
        btn.className = isActive
          ? 'portal-acc-btn px-2.5 py-1 text-[10px] font-bold rounded-lg border transition-all cursor-pointer whitespace-nowrap bg-gradient-to-r from-emerald-500 to-teal-500 text-white border-transparent shadow-sm shadow-emerald-500/30'
          : 'portal-acc-btn px-2.5 py-1 text-[10px] font-bold rounded-lg border transition-all cursor-pointer whitespace-nowrap bg-white text-emerald-800 border-emerald-200 hover:bg-emerald-50 hover:border-emerald-300';
      });

      const stu = STUDENTS.find((s) => s.id === stuSel.value);
      const cls = CLASSES.find((c) => c.id === classSel.value);
      const lockBox = document.getElementById('portal-lock-notice');
      const lockText = document.getElementById('portal-lock-notice-text');
      if (lockBox && lockText) {
        if (matched && matched.lockLoginSelection) {
          lockBox.classList.remove('hidden');
          if (stu) {
            lockText.innerHTML = `<strong>Mode Terkunci:</strong> Tingkat, Kelas (${escapeHtml(cls ? cls.name : 'terpilih')}), dan identitas ${escapeHtml(stu.name)} akan dikunci setelah masuk.`;
          } else if (cls) {
            lockText.innerHTML = `<strong>Mode Terkunci:</strong> Pilihan Tingkat dan Kelas ${escapeHtml(cls.name)} akan dikunci setelah masuk.`;
          } else {
            lockText.innerHTML = `<strong>Mode Terkunci:</strong> Pilihan kelas/siswa dari menu login akan dikunci setelah masuk.`;
          }
        } else {
          lockBox.classList.add('hidden');
        }
      }
      if (stu) {
        const firstName = stu.name.trim().split(/\s+/)[0];
        studentBtnLabel.textContent = `Masuk sebagai ${firstName}`;
      } else if (cls) {
        studentBtnLabel.textContent = `Masuk Portal ${cls.name}`;
      } else {
        studentBtnLabel.textContent = 'Masuk Portal Peserta Didik';
      }
    }

    function escapeHtml(str) {
      return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }

    function populateClasses(preferredClassId = '', preferredStudentId = '') {
      const gl = gradeSel.value;
      const filtered = (!gl || gl === 'ALL')
        ? CLASSES
        : CLASSES.filter((c) => (c.gradeLevel || 'Lainnya') === gl);

      classSel.innerHTML = filtered.length
        ? filtered.map((c) => `<option value="${escapeHtml(c.id)}">${escapeHtml(c.name)} (${escapeHtml(c.gradeLevel)})</option>`).join('')
        : '<option value="">Belum ada kelas</option>';

      if (preferredClassId && filtered.some((c) => c.id === preferredClassId)) {
        classSel.value = preferredClassId;
      }
      populateStudents(preferredStudentId);
    }

    function populateStudents(preferredStudentId = '') {
      const cid = classSel.value;
      const list = STUDENTS
        .filter((s) => s.classId === cid && s.status === 'Aktif')
        .sort((a, b) => a.name.localeCompare(b.name));

      stuSel.innerHTML = list.length
        ? '<option value="">Masuk sebagai Kelas (atau pilih nama siswa)</option>' +
          list.map((s) => `<option value="${escapeHtml(s.id)}">${escapeHtml(s.name)} — NIS ${escapeHtml(s.nis)}</option>`).join('')
        : '<option value="">Belum ada siswa aktif di kelas ini</option>';

      if (preferredStudentId && list.some((s) => s.id === preferredStudentId)) {
        stuSel.value = preferredStudentId;
      }
      updatePortalSummary();
    }

    gradeSel.addEventListener('change', () => {
      selectedPortalAccountId = '';
      populateClasses();
    });

    classSel.addEventListener('change', () => {
      selectedPortalAccountId = '';
      populateStudents();
    });

    stuSel.addEventListener('change', () => {
      selectedPortalAccountId = '';
      updatePortalSummary();
    });

    document.querySelectorAll('.portal-acc-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        const acc = PORTAL_USERS.find((u) => u.id === btn.dataset.portalId);
        if (!acc) return;
        selectedPortalAccountId = acc.id;
        if (acc.classId) {
          const cls = CLASSES.find((c) => c.id === acc.classId);
          if (cls) {
            gradeSel.value = cls.gradeLevel || (gradeSel.options[0]?.value ?? '');
            populateClasses(acc.classId, acc.studentId || '');
            return;
          }
        }
        updatePortalSummary();
      });
    });

    populateClasses();

    document.getElementById('student-portal-form').addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const errEl = document.getElementById('student-error');
      const btn = document.getElementById('student-login-btn');
      errEl.classList.add('hidden');

      const matched = resolveMatchedPortalAccount();
      const selectedStuId = stuSel.value;
      const selectedClassId = classSel.value;
      const requiresStuPw = Boolean(matched && matched.hasPassword);
      const stuPwVal = stuPwInput ? stuPwInput.value : '';

      if (requiresStuPw && !stuPwVal) {
        errEl.textContent = 'Masukkan kata sandi Portal Peserta Didik.';
        errEl.classList.remove('hidden');
        if (stuPwInput) stuPwInput.focus();
        return;
      }

      if (!selectedClassId && !selectedStuId && !matched) {
        errEl.textContent = 'Belum ada kelas atau akun portal tersedia.';
        errEl.classList.remove('hidden');
        return;
      }

      const prevText = studentBtnLabel.textContent;
      btn.disabled = true;
      studentBtnLabel.textContent = 'Memasuki Portal...';
      try {
        const presenceSid = typeof SKSD_HELPER.getPresenceSessionId === 'function' ? SKSD_HELPER.getPresenceSessionId() : '';
        const res = await SKSD_HELPER.post('auth_login', {
          mode: 'student_portal',
          portalUserId: matched ? matched.id : '',
          password: stuPwVal,
          overrideClassId: selectedClassId,
          overrideStudentId: selectedStuId,
          sessionId: presenceSid,
        });
        if (res.token) {
          SKSD_HELPER.setToken(res.token);
          window.location.href = 'index.php?sksd_token=' + encodeURIComponent(res.token);
        } else {
          window.location.href = 'index.php';
        }
      } catch (err) {
        errEl.textContent = err.message || 'Gagal masuk ke Portal Peserta Didik.';
        errEl.classList.remove('hidden');
        btn.disabled = false;
        studentBtnLabel.textContent = prevText;
      }
    });
  </script>
</body>
</html>
