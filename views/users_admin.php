<?php
declare(strict_types=1);

$users = $state['users'] ?? [];
$classes = $state['classes'] ?? [];
$students = $state['students'] ?? [];
$loginSettings = $state['loginSettings'] ?? SchoolRepository::defaultLoginSettings();
$defaultLoginSettings = SchoolRepository::defaultLoginSettings((string)($state['stsSettings']['schoolName'] ?? 'SMP NEGERI 4 TULUNGAGUNG'));
$modules = availableModules();
$moduleLabelMap = moduleLabelMap();
$moduleGroups = [];
foreach ($modules as $mod) {
    $grpName = (string)($mod['group'] ?? 'Lainnya');
    if (!isset($moduleGroups[$grpName])) {
        $moduleGroups[$grpName] = [];
    }
    $moduleGroups[$grpName][] = $mod;
}
$allModuleKeys = array_map(static fn (array $m): string => (string)$m['key'], $modules);

$normalizeMenus = static function (?array $menus) use ($allModuleKeys): array {
    if (!is_array($menus) || count($menus) === 0) {
        return [];
    }
    $set = ['dashboard' => true];
    foreach ($menus as $k) {
        $key = (string)$k;
        if ($key === 'curhat') {
            $set['curhat-tulis'] = true;
            $set['curhat-daftar'] = true;
        } elseif ($key === 'penilaian') {
            $set['penilaian-input'] = true;
            $set['penilaian-rekap'] = true;
        } elseif ($key === 'kedisiplinan-pelanggaran') {
            $set['kedisiplinan-catat'] = true;
            $set['kedisiplinan-harian'] = true;
            $set['kedisiplinan-bulanan'] = true;
            $set['kedisiplinan-tahunan'] = true;
        } elseif (in_array($key, $allModuleKeys, true)) {
            $set[$key] = true;
        }
    }
    return array_values(array_filter($allModuleKeys, static fn (string $k): bool => isset($set[$k])));
};

$staffUsers = array_values(array_filter($users, static fn (array $u): bool => ($u['role'] ?? '') !== 'siswa'));
$studentPortalUsers = array_values(array_filter($users, static fn (array $u): bool => ($u['role'] ?? '') === 'siswa'));

$activeStudents = array_values(array_filter($students, static fn (array $s): bool => ($s['status'] ?? 'Aktif') === 'Aktif'));
usort($activeStudents, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

$loginOpacity = max(1, min(100, (int)($loginSettings['backgroundOpacity'] ?? 40)));
$previewImageAlpha = round((100 - $loginOpacity) / 100, 2);
$previewLogo = normalizeMediaUrl((string)($loginSettings['logoUrl'] ?? ''));
$previewWebsiteLogo = normalizeMediaUrl((string)($loginSettings['websiteLogoUrl'] ?? ''));
$previewBg = normalizeMediaUrl((string)($loginSettings['backgroundUrl'] ?? ''));
$appBgOpacity = max(1, min(100, (int)($loginSettings['appBackgroundOpacity'] ?? 80)));
$appPreviewImageAlpha = round((100 - $appBgOpacity) / 100, 2);
$appPreviewBg = normalizeMediaUrl((string)($loginSettings['appBackgroundUrl'] ?? ''));

$sekDefaultMenus = ['dashboard', 'siswa', 'absensi-ketidakhadiran', 'absensi-masuk-semua', 'kedisiplinan-point', 'materi'];
$sisDefaultMenus = ['dashboard', 'raport-sts-cetak', 'analisis-tka-tka', 'curhat-tulis', 'curhat-daftar'];
$currentUserId = (string)($user['id'] ?? '');

$staffClassMap = [];
$staffGradeLevelSet = [];
foreach ($classes as $c) {
    $cid = (string)($c['id'] ?? '');
    if ($cid !== '') {
        $staffClassMap[$cid] = $c;
    }
    $gl = trim((string)($c['gradeLevel'] ?? '')) ?: 'Lainnya';
    $staffGradeLevelSet[$gl] = true;
}
$staffGradeLevels = array_keys($staffGradeLevelSet);
$gradeRankFn = static function (string $lvl): int {
    $upper = strtoupper($lvl);
    if (preg_match('/\b(XII|XI|X|IX|VIII|VII|VI|V|IV|III|II|I)\b/', $upper, $m)) {
        $map = ['I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'V' => 5, 'VI' => 6, 'VII' => 7, 'VIII' => 8, 'IX' => 9, 'X' => 10, 'XI' => 11, 'XII' => 12];
        return $map[$m[1]] ?? 99;
    }
    if (preg_match('/\d+/', $upper, $m)) {
        return (int)$m[0];
    }
    return 999;
};
usort($staffGradeLevels, static function (string $a, string $b) use ($gradeRankFn): int {
    $diff = $gradeRankFn($a) <=> $gradeRankFn($b);
    return $diff !== 0 ? $diff : strcmp($a, $b);
});
?>
<div class="space-y-6">
  <!-- BAGIAN 1: AKUN PENGELOLA & PENGAJAR -->
  <?php
    $resolvedWebsiteLogo = $previewWebsiteLogo !== '' ? $previewWebsiteLogo : $previewLogo;
  ?>
  <div class="bg-gradient-to-r from-indigo-50/90 via-white to-violet-50/80 border border-indigo-200/70 rounded-2xl p-5 sm:px-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 shadow-xs">
    <div class="flex items-center gap-3.5 min-w-0">
      <?php if ($resolvedWebsiteLogo !== ''): ?>
        <img id="sksd-admin-header-logo-img" src="<?= e($resolvedWebsiteLogo) ?>" alt="Logo Website" class="w-12 h-12 rounded-xl object-cover border border-indigo-200 shadow-xs shrink-0">
      <?php else: ?>
        <div id="sksd-admin-header-logo-fallback" class="w-12 h-12 rounded-xl bg-indigo-100 text-indigo-700 flex items-center justify-center shrink-0 border border-indigo-200">
          <i data-lucide="shield" class="w-6 h-6"></i>
        </div>
      <?php endif; ?>
      <div>
        <h2 class="text-xl font-bold text-slate-900">Administrator Sistem &amp; Hak Akses Menu</h2>
        <p class="text-sm text-slate-600 mt-0.5">
          Kelola akun admin, pengajar, dan sekretaris kelas sesuai kebutuhan.
        </p>
      </div>
    </div>
    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
      <button
        type="button"
        onclick="openStaffForm()"
        class="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold text-white bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer"
      >
        <i data-lucide="plus" class="w-4 h-4"></i>
        Tambah Akun Baru
      </button>
    </div>
  </div>

  <!-- Feedback Banners Bagian 1 -->
  <div id="staff-notice" class="hidden flex items-center gap-2 text-sm font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3">
    <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600 shrink-0"></i>
    <span id="staff-notice-text"></span>
  </div>
  <div id="staff-list-error" class="hidden text-sm font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3"></div>

  <!-- Form Inline Tambah/Edit Akun Pengelola & Pengajar -->
  <form id="staff-user-form" class="hidden bg-white border border-indigo-200/80 rounded-2xl overflow-hidden shadow-xs">
    <div class="h-1 w-full bg-gradient-to-r from-indigo-500 to-violet-500"></div>
    <div class="p-6 space-y-5">
      <div class="flex items-center justify-between border-b border-slate-100 pb-3">
        <h3 id="staff-form-title" class="text-base font-semibold text-slate-900">Tambah Akun &amp; Atur Akses Menu</h3>
        <button type="button" onclick="closeStaffForm()" class="text-xs font-medium text-slate-500 hover:text-slate-800 cursor-pointer">
          Tutup
        </button>
      </div>

      <div id="staff-form-error" class="hidden text-sm text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-4 py-2.5"></div>
      <input type="hidden" id="sf-id">

      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Username Login</label>
          <input id="sf-username" type="text" required placeholder="Contoh: guru_matematika" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-indigo-600">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Sandi / Password</label>
          <input id="sf-password" type="text" placeholder="Sandi login" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-indigo-600">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Lengkap</label>
          <input id="sf-name" type="text" required placeholder="Nama lengkap pengguna" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Peran (Role)</label>
          <select id="sf-role" onchange="handleStaffRoleChange()" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-indigo-600 font-semibold">
            <option value="admin">Admin (Hak Total Akses)</option>
            <option value="guru">Guru (Pengajaran)</option>
            <option value="sekretaris" id="sf-role-sekretaris">Sekretaris Kelas</option>
          </select>
        </div>
      </div>

      <div id="sf-sekretaris-info" class="hidden rounded-2xl border border-teal-200 bg-teal-50/70 p-4 space-y-3">
        <div>
          <h4 class="text-xs font-bold text-teal-950 uppercase tracking-wider">Pengaturan Khusus Akun Sekretaris Kelas</h4>
          <p class="text-xs text-teal-800 mt-0.5">
            Pilih kelas yang diampu dan aktifkan penguncian jika pilihan Tingkat &amp; Kelas harus dikunci setelah login.
          </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label for="sf-sek-grade" class="block text-xs font-semibold text-teal-950 mb-1.5">1. Tingkat Kelas</label>
            <select id="sf-sek-grade" onchange="handleSekGradeChange()" class="w-full px-3 py-2 text-sm border border-teal-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-600">
              <option value="">-- Pilih Tingkat Kelas --</option>
              <?php foreach ($staffGradeLevels as $gl): ?>
                <option value="<?= e($gl) ?>"><?= e($gl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="sf-sek-class" class="block text-xs font-semibold text-teal-950 mb-1.5">2. Kelas Akun Sekretaris</label>
            <select id="sf-sek-class" onchange="handleSekClassChange()" class="w-full px-3 py-2 text-sm border border-teal-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-600">
              <option value="">Semua Kelas (Bebas Pilih)</option>
              <?php foreach ($classes as $c): ?>
                <option value="<?= e($c['id']) ?>"><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <label id="sf-sek-lock-wrap" class="flex items-start gap-3 p-3 rounded-xl border transition-colors bg-slate-50/80 border-slate-200 opacity-75 cursor-not-allowed">
          <input id="sf-sek-lock" type="checkbox" disabled onchange="syncSekLockState()" class="mt-0.5 w-4 h-4 rounded text-teal-600 focus:ring-teal-500 border-slate-300 cursor-pointer disabled:cursor-not-allowed">
          <div>
            <div class="text-xs font-bold text-slate-900 flex items-center gap-1.5">
              <i data-lucide="lock" class="w-3.5 h-3.5 text-amber-600"></i>
              <span>Kunci pilihan Tingkat &amp; Kelas saat login</span>
            </div>
            <p id="sf-sek-lock-hint" class="text-[11px] text-slate-600 mt-0.5">
              Pilih kelas spesifik di atas terlebih dahulu untuk mengaktifkan penguncian Tingkat &amp; Kelas.
            </p>
          </div>
        </label>
      </div>

      <div id="sf-modules-wrap" class="space-y-3.5 pt-3 border-t border-slate-100">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2.5">
            <span class="text-xs font-bold text-slate-800 uppercase tracking-wider">Pilih Menu / Modul Yang Boleh Diakses</span>
            <span id="sf-mod-counter" class="px-2 py-0.5 text-[11px] font-bold font-mono rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200">0 / <?= count($modules) ?> modul</span>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <button type="button" id="sf-preset-btn" onclick="applyStaffDefaultPreset()" class="text-xs font-semibold text-teal-700 hover:text-teal-900 cursor-pointer">Default Guru</button>
            <span class="text-slate-300">|</span>
            <button type="button" onclick="toggleStaffModules(true)" class="text-xs font-semibold text-indigo-600 hover:text-indigo-800 cursor-pointer">Pilih Semua</button>
            <span class="text-slate-300">|</span>
            <button type="button" onclick="toggleStaffModules(false)" class="text-xs font-semibold text-slate-500 hover:text-slate-700 cursor-pointer">Hapus Semua</button>
          </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
          <?php $grpIndex = 0; foreach ($moduleGroups as $grpTitle => $grpItems): $grpSlug = 'sf-grp-' . $grpIndex++; ?>
            <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3 flex flex-col gap-2" data-mod-group="<?= e($grpSlug) ?>">
              <div class="flex items-center justify-between gap-2 pb-1.5 border-b border-slate-200/80">
                <div class="flex items-center gap-1.5 min-w-0">
                  <span class="text-xs font-bold text-slate-800 truncate"><?= e($grpTitle) ?></span>
                  <span class="sf-grp-count text-[10px] font-mono font-semibold px-1.5 py-0.5 rounded bg-white border border-slate-200 text-slate-600 shrink-0">0/<?= count($grpItems) ?></span>
                </div>
                <button type="button" onclick="toggleModuleGroup('sf', '<?= e($grpSlug) ?>')" class="sf-grp-toggle text-[11px] font-semibold text-indigo-600 hover:text-indigo-800 shrink-0 cursor-pointer">Pilih Grup</button>
              </div>
              <div class="space-y-1.5">
                <?php foreach ($grpItems as $mod): $isLockedDashboard = ($mod['key'] === 'dashboard'); ?>
                  <label class="sf-mod-label flex items-center justify-between gap-2 px-2.5 py-2 rounded-lg border transition-colors <?= $isLockedDashboard ? 'bg-indigo-100/80 border-indigo-300 text-indigo-950 font-semibold cursor-not-allowed' : 'cursor-pointer bg-white border-slate-200/90 text-slate-600 hover:bg-slate-50' ?>">
                    <span class="flex items-center gap-2.5 min-w-0">
                      <input type="checkbox" class="sf-mod-cb w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 border-slate-300 shrink-0 cursor-pointer disabled:opacity-80 disabled:cursor-not-allowed" data-group="<?= e($grpSlug) ?>" value="<?= e($mod['key']) ?>" <?= $isLockedDashboard ? 'checked disabled data-locked="1"' : '' ?> onchange="syncCheckboxLabelHighlight(this, 'indigo'); refreshModuleCounters('sf');">
                      <span class="text-xs leading-tight"><?= e($mod['label']) ?></span>
                    </span>
                    <?php if ($isLockedDashboard): ?>
                      <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-white/90 border border-indigo-200 text-[10px] font-bold text-indigo-700 shrink-0">
                        <i data-lucide="lock" class="w-2.5 h-2.5"></i>
                        Terkunci
                      </span>
                    <?php endif; ?>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="flex items-center justify-end gap-3 pt-2">
        <button type="button" onclick="closeStaffForm()" class="px-4 py-2 text-sm font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors cursor-pointer">
          Batal
        </button>
        <button type="submit" id="sf-submit-btn" class="px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 disabled:opacity-50 rounded-lg transition-colors cursor-pointer">
          Simpan Akun
        </button>
      </div>
    </div>
  </form>

  <!-- Tabel Akun Pengelola & Pengajar -->
  <div class="bg-white border border-indigo-100 rounded-2xl overflow-hidden shadow-xs">
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-indigo-100 bg-gradient-to-r from-indigo-50/90 to-violet-50/60 text-left text-xs font-semibold text-indigo-950">
            <th class="py-3.5 px-6 w-14">No</th>
            <th class="py-3.5 px-4">Username</th>
            <th class="py-3.5 px-4">Nama Lengkap</th>
            <th class="py-3.5 px-4">Peran &amp; Akses</th>
            <th class="py-3.5 px-4 font-mono">Sandi / Password</th>
            <th class="py-3.5 px-6 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php foreach ($staffUsers as $idx => $u):
            $isSelf = $u['id'] === $currentUserId;
            $assignedSekClass = ($u['role'] === 'sekretaris' && !empty($u['classId']))
                ? ($staffClassMap[(string)$u['classId']] ?? null)
                : null;
            switch ($u['role']) {
                case 'admin':
                    $roleBadgeClass = 'bg-rose-50 text-rose-700 border border-rose-200';
                    $roleLabelText = 'Admin (Akses Penuh)';
                    break;
                case 'guru':
                    $roleBadgeClass = 'bg-sky-50 text-sky-700 border border-sky-200';
                    $roleLabelText = 'Guru';
                    break;
                default:
                    $roleBadgeClass = 'bg-teal-50 text-teal-700 border border-teal-200';
                    $roleLabelText = $assignedSekClass
                        ? ('Sekretaris Kelas · ' . $assignedSekClass['name'])
                        : 'Sekretaris Kelas (Semua Kelas)';
                    break;
            }
          ?>
            <tr class="staff-user-row hover:bg-indigo-50/35 transition-colors" data-staff-row="<?= e($u['id']) ?>">
              <td class="py-4 px-6 font-mono tabular-nums text-slate-500"><?= $idx + 1 ?></td>
              <td class="py-4 px-4 font-mono font-medium text-indigo-900">
                <?= e($u['username']) ?>
                <?php if ($isSelf): ?>
                  <span class="ml-2 text-[10px] font-sans font-semibold text-indigo-700 bg-indigo-100 px-1.5 py-0.5 rounded">Aktif</span>
                <?php endif; ?>
              </td>
              <td class="py-4 px-4 font-semibold text-slate-900"><?= e($u['name']) ?></td>
              <td class="py-4 px-4">
                <div class="space-y-1.5">
                  <div class="flex flex-wrap items-center gap-1.5">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold <?= $roleBadgeClass ?>">
                      <i data-lucide="shield" class="w-3.5 h-3.5"></i>
                      <?= e($roleLabelText) ?>
                    </span>
                    <?php if ($u['role'] === 'sekretaris' && $assignedSekClass): ?>
                      <?php if (!empty($u['lockLoginSelection'])): ?>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                          <i data-lucide="lock" class="w-2.5 h-2.5"></i>
                          Tingkat &amp; Kelas Terkunci
                        </span>
                      <?php else: ?>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-medium bg-slate-100 text-slate-600 border border-slate-200">
                          Pilihan Fleksibel
                        </span>
                      <?php endif; ?>
                    <?php endif; ?>
                  </div>
                  <?php if ($u['role'] !== 'admin'):
                    $normalizedStaffMenus = $normalizeMenus($u['allowedMenus'] ?? null);
                  ?>
                    <div class="text-[11px] text-slate-500 font-medium">
                      <?= count($normalizedStaffMenus) === 0 ? 'Semua modul diizinkan' : count($normalizedStaffMenus) . ' dari ' . count($modules) . ' modul diizinkan' ?>
                    </div>
                  <?php endif; ?>
                </div>
              </td>
              <td class="py-4 px-4 font-mono text-xs font-semibold text-slate-700"><?= e($u['password'] ?: 'admin') ?></td>
              <td class="py-4 px-6 text-right whitespace-nowrap">
                <div id="staff-actions-<?= e($u['id']) ?>" class="inline-flex items-center justify-end gap-1.5">
                  <button type="button" onclick='openStaffForm(<?= json_encode($u, JSON_UNESCAPED_UNICODE) ?>)' title="Edit Akun &amp; Akses" class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-md transition-colors cursor-pointer">
                    <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                    Edit
                  </button>
                  <?php if (!$isSelf): ?>
                    <button type="button" onclick="toggleDeleteUserConfirm('staff', '<?= e($u['id']) ?>', true)" title="Hapus Akun" class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 rounded-md transition-colors cursor-pointer">
                      <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                      Hapus
                    </button>
                  <?php endif; ?>
                </div>
                <?php if (!$isSelf): ?>
                  <div id="staff-confirm-<?= e($u['id']) ?>" class="hidden inline-flex items-center justify-end gap-1.5">
                    <button type="button" onclick="confirmDeleteUser('staff', '<?= e($u['id']) ?>', this)" class="px-2.5 py-1 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-md transition-colors cursor-pointer">Ya, Hapus</button>
                    <button type="button" onclick="toggleDeleteUserConfirm('staff', '<?= e($u['id']) ?>', false)" class="px-2.5 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-md transition-colors cursor-pointer">Batal</button>
                  </div>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (count($staffUsers) === 0): ?>
            <tr>
              <td colspan="6" class="py-12 text-center text-sm text-slate-500">
                Belum ada akun pengelola atau pengajar terdaftar.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- BAGIAN 2: PENGATURAN TAMPILAN LOGIN PAGE -->
  <form id="login-settings-form" class="bg-white border border-indigo-100 rounded-2xl overflow-hidden shadow-xs">
    <div class="h-1.5 w-full bg-gradient-to-r from-indigo-500 via-teal-500 to-emerald-500"></div>
    <div class="p-6 space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
        <div class="flex items-center gap-3">
          <div class="w-10 h-10 rounded-xl bg-indigo-50 border border-indigo-100 text-indigo-600 flex items-center justify-center shrink-0">
            <i data-lucide="sliders-horizontal" class="w-5 h-5"></i>
          </div>
          <div>
            <h3 class="text-base font-bold text-slate-900">Pengaturan Nama Header, Tampilan Login &amp; Logo</h3>
            <p class="text-xs text-slate-500">Atur nama di atas menu Dashboard (header sidebar), logo sekolah, background login, dan transparansi.</p>
          </div>
        </div>
        <button type="button" onclick="resetLoginSettings()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer">
          <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
          Reset Default
        </button>
      </div>

      <div id="ls-notice" class="hidden flex items-center gap-2 text-xs font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-2.5">
        <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600 shrink-0"></i>
        <span id="ls-notice-text"></span>
      </div>
      <div id="ls-error" class="hidden text-xs font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-4 py-2.5"></div>

      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nama di Atas Menu Dashboard</label>
          <input id="ls-app-name" type="text" required value="<?= e($loginSettings['appName'] ?? 'RuangKelas') ?>" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-600 font-bold text-indigo-900">
          <p class="text-[11px] text-slate-500 mt-1">Mengubah nama &quot;RuangKelas&quot; di pojok kiri atas (tepat di atas menu Dashboard).</p>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Nama Sekolah di Halaman Login</label>
          <input id="ls-name" type="text" required value="<?= e($loginSettings['schoolName'] ?? '') ?>" oninput="updateLoginPreview()" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-600">
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1.5">Subjudul / Tagline Login</label>
          <input id="ls-tagline" type="text" value="<?= e($loginSettings['schoolTagline'] ?? '') ?>" oninput="updateLoginPreview()" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-600">
        </div>
      </div>

      <!-- Slider Transparansi Background 1-100% -->
      <div class="p-4 rounded-2xl bg-indigo-50/70 border border-indigo-200/70 space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <label class="block text-xs font-bold text-indigo-950">Transparansi Background Login (1% – 100%)</label>
            <p class="text-[11px] text-slate-600">
              Geser dari 1% (hampir solid) hingga 100% (transparan penuh). Kejelasan gambar saat ini:
              <strong id="ls-clarity-val" class="font-mono"><?= 100 - $loginOpacity ?>%</strong>
            </p>
          </div>
          <div class="flex items-center gap-1.5">
            <input id="ls-opacity-num" type="number" min="1" max="100" value="<?= $loginOpacity ?>" oninput="syncLoginOpacity(this.value)" class="w-16 px-2.5 py-1.5 text-xs font-mono font-bold text-center border border-indigo-300 rounded-lg bg-white">
            <span class="text-xs font-bold text-indigo-900">%</span>
          </div>
        </div>
        <input id="ls-opacity" type="range" min="1" max="100" value="<?= $loginOpacity ?>" oninput="syncLoginOpacity(this.value)" class="w-full accent-indigo-600 cursor-pointer">
      </div>

      <!-- Logo Website, Logo Sekolah, Background & Live Preview Login Page -->
      <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="p-4 rounded-2xl border border-indigo-200/80 bg-indigo-50/40 space-y-3">
          <div class="flex items-center justify-between">
            <div>
              <span class="text-xs font-bold text-slate-800 block">Logo Website</span>
              <span class="text-[10px] text-slate-500">Header Sidebar &amp; Ikon Tab Browser</span>
            </div>
            <button type="button" id="ls-clear-website-logo" onclick="clearLoginImage('websiteLogo')" class="<?= $previewWebsiteLogo === '' ? 'hidden ' : '' ?>inline-flex items-center gap-1 text-[11px] font-semibold text-rose-600 hover:text-rose-700 cursor-pointer">
              <i data-lucide="trash-2" class="w-3 h-3"></i>
              Hapus
            </button>
          </div>
          <div class="h-28 rounded-xl bg-white border border-slate-200 flex items-center justify-center p-2 overflow-hidden">
            <img id="ls-website-logo-img" src="<?= e($previewWebsiteLogo) ?>" alt="Logo website" class="<?= $previewWebsiteLogo === '' ? 'hidden ' : '' ?>max-h-full max-w-full object-contain">
            <span id="ls-website-logo-empty" class="<?= $previewWebsiteLogo !== '' ? 'hidden ' : '' ?>text-xs text-slate-400 text-center px-2">Belum ada logo website</span>
          </div>
          <input id="ls-website-logo" type="text" value="<?= e($loginSettings['websiteLogoUrl'] ?? '') ?>" oninput="updateLoginPreview()" placeholder="URL / path logo website (opsional)" aria-label="Input URL Logo Website" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-indigo-600 font-mono">
          <input id="ls-website-logo-file" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" onchange="uploadImgToInput(event, 'ls-website-logo', 256, 256, true)">
          <div class="space-y-2">
            <button type="button" onclick="openMediaModal('websiteLogo')" class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-indigo-900 bg-white hover:bg-indigo-50 border border-indigo-200 rounded-xl cursor-pointer shadow-2xs">
              <i data-lucide="folder-open" class="w-3.5 h-3.5 text-indigo-600"></i>
              Pilih dari Folder Tersimpan
            </button>
            <button type="button" onclick="document.getElementById('ls-website-logo-file').click()" class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-xl cursor-pointer">
              <i data-lucide="image-plus" class="w-3.5 h-3.5"></i>
              Unggah Logo Website
            </button>
          </div>
        </div>

        <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-3">
          <div class="flex items-center justify-between">
            <div>
              <span class="text-xs font-bold text-slate-800 block">Logo Sekolah</span>
              <span class="text-[10px] text-slate-500">Tampil pada Kartu Halaman Login</span>
            </div>
            <button type="button" id="ls-clear-logo" onclick="clearLoginImage('logo')" class="<?= $previewLogo === '' ? 'hidden ' : '' ?>inline-flex items-center gap-1 text-[11px] font-semibold text-rose-600 hover:text-rose-700 cursor-pointer">
              <i data-lucide="trash-2" class="w-3 h-3"></i>
              Hapus
            </button>
          </div>
          <div class="h-28 rounded-xl bg-white border border-slate-200 flex items-center justify-center p-2 overflow-hidden">
            <img id="ls-logo-img" src="<?= e($previewLogo) ?>" alt="Logo sekolah" class="<?= $previewLogo === '' ? 'hidden ' : '' ?>max-h-full max-w-full object-contain">
            <span id="ls-logo-empty" class="<?= $previewLogo !== '' ? 'hidden ' : '' ?>text-xs text-slate-400">Menggunakan ikon default</span>
          </div>
          <input id="ls-logo" type="hidden" value="<?= e($loginSettings['logoUrl'] ?? '') ?>">
          <input id="ls-logo-file" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" onchange="uploadImgToInput(event, 'ls-logo', 420, 420, true)">
          <div class="space-y-2">
            <button type="button" onclick="openMediaModal('logo')" class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-indigo-900 bg-white hover:bg-indigo-50 border border-indigo-200 rounded-xl cursor-pointer shadow-2xs">
              <i data-lucide="folder-open" class="w-3.5 h-3.5 text-indigo-600"></i>
              Lihat &amp; Pilih dari Folder Tersimpan
            </button>
            <button type="button" onclick="document.getElementById('ls-logo-file').click()" class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-xl cursor-pointer">
              <i data-lucide="image-plus" class="w-3.5 h-3.5"></i>
              Unggah Logo Baru
            </button>
          </div>
        </div>

        <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-3">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold text-slate-800">Background Login</span>
            <button type="button" id="ls-clear-bg" onclick="clearLoginImage('bg')" class="<?= $previewBg === '' ? 'hidden ' : '' ?>inline-flex items-center gap-1 text-[11px] font-semibold text-rose-600 hover:text-rose-700 cursor-pointer">
              <i data-lucide="trash-2" class="w-3 h-3"></i>
              Hapus
            </button>
          </div>
          <div class="h-28 rounded-xl bg-gradient-to-br from-sky-50 via-indigo-50 to-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center">
            <img id="ls-bg-img" src="<?= e($previewBg) ?>" alt="Background login" class="<?= $previewBg === '' ? 'hidden ' : '' ?>w-full h-full object-cover">
            <span id="ls-bg-empty" class="<?= $previewBg !== '' ? 'hidden ' : '' ?>text-xs text-slate-500">Tanpa gambar latar</span>
          </div>
          <input id="ls-bg" type="hidden" value="<?= e($loginSettings['backgroundUrl'] ?? '') ?>">
          <input id="ls-bg-file" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" onchange="uploadImgToInput(event, 'ls-bg', 1600, 1000, false)">
          <div class="space-y-2">
            <button type="button" onclick="openMediaModal('background')" class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-teal-900 bg-white hover:bg-teal-50 border border-teal-200 rounded-xl cursor-pointer shadow-2xs">
              <i data-lucide="folder-open" class="w-3.5 h-3.5 text-teal-600"></i>
              Lihat &amp; Pilih dari Folder Tersimpan
            </button>
            <button type="button" onclick="document.getElementById('ls-bg-file').click()" class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-teal-700 bg-teal-50 hover:bg-teal-100 border border-teal-200 rounded-xl cursor-pointer">
              <i data-lucide="image-plus" class="w-3.5 h-3.5"></i>
              Unggah Background Baru
            </button>
          </div>
        </div>

        <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-3">
          <span class="block text-xs font-bold text-slate-800">
            Pratinjau Langsung (<span id="ls-preview-pct"><?= $loginOpacity ?></span>% Transparan)
          </span>
          <div class="relative h-28 rounded-xl bg-gradient-to-br from-sky-50 via-indigo-50 to-teal-50 overflow-hidden border border-indigo-200 flex flex-col items-center justify-center p-3 text-center">
            <img id="ls-live-bg" src="<?= e($previewBg) ?>" alt="Pratinjau background" class="<?= $previewBg === '' ? 'hidden ' : '' ?>absolute inset-0 w-full h-full object-cover pointer-events-none" style="opacity: <?= e((string)$previewImageAlpha) ?>;">
            <div class="relative z-10 flex flex-col items-center gap-1">
              <div class="w-9 h-9 rounded-lg bg-white/95 p-1 shadow flex items-center justify-center overflow-hidden">
                <img id="ls-live-logo" src="<?= e($previewLogo) ?>" alt="Pratinjau logo" class="<?= $previewLogo === '' ? 'hidden ' : '' ?>w-full h-full object-contain">
                <i id="ls-live-logo-fallback" data-lucide="shield" class="<?= $previewLogo !== '' ? 'hidden ' : '' ?>w-4 h-4 text-indigo-600"></i>
              </div>
              <div id="ls-live-school" class="px-2 py-0.5 rounded bg-white/90 border border-indigo-100 text-[10px] font-bold text-slate-900 truncate max-w-[180px]">
                <?= e($loginSettings['schoolName'] ?? '') ?>
              </div>
            </div>
          </div>
          <button type="submit" id="ls-submit-btn" class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 disabled:opacity-50 rounded-xl cursor-pointer">
            <i data-lucide="save" class="w-3.5 h-3.5"></i>
            <span id="ls-submit-label">Simpan Tampilan Login</span>
          </button>
        </div>
      </div>
    </div>
  </form>

  <!-- BAGIAN 3: AKUN PORTAL PESERTA DIDIK -->
  <div class="bg-white border border-teal-200/80 rounded-2xl overflow-hidden shadow-xs">
    <div class="h-1.5 w-full bg-gradient-to-r from-emerald-500 via-teal-500 to-cyan-500"></div>
    <div class="p-6 space-y-5">
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-100 pb-4">
        <div class="flex items-center gap-3">
          <div class="w-10 h-10 rounded-xl bg-teal-50 border border-teal-200 text-teal-600 flex items-center justify-center shrink-0">
            <i data-lucide="graduation-cap" class="w-5 h-5"></i>
          </div>
          <div>
            <h3 class="text-base font-bold text-slate-900">Akun Portal Peserta Didik</h3>
            <p class="text-xs text-slate-500">
              Pengaturan akun, kata sandi, dan hak akses modul khusus untuk Portal Peserta Didik di halaman login.
            </p>
          </div>
        </div>
        <button type="button" onclick="openPortalForm()" class="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer shrink-0">
          <i data-lucide="plus" class="w-4 h-4"></i>
          Tambah Akun Portal Siswa
        </button>
      </div>

      <div id="portal-notice" class="hidden flex items-center gap-2 text-xs font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-2.5">
        <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600 shrink-0"></i>
        <span id="portal-notice-text"></span>
      </div>
      <div id="portal-list-error" class="hidden text-xs font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-4 py-2.5"></div>

      <!-- Form Inline Tambah/Edit Akun Portal Peserta Didik -->
      <form id="portal-user-form" class="hidden bg-teal-50/40 border border-teal-200 rounded-2xl p-5 space-y-4">
        <div class="flex items-center justify-between border-b border-teal-200/70 pb-3">
          <h4 id="portal-form-title" class="text-sm font-bold text-teal-950">Tambah Akun Portal Peserta Didik</h4>
          <button type="button" onclick="closePortalForm()" class="text-xs font-medium text-slate-500 hover:text-slate-800 cursor-pointer">Tutup</button>
        </div>

        <div id="portal-form-error" class="hidden text-xs font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-4 py-2.5"></div>
        <input type="hidden" id="pf-id">

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Username / Kode Portal</label>
            <input id="pf-username" type="text" required placeholder="Contoh: siswa atau siswa_xa" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white font-mono focus:outline-none focus:ring-2 focus:ring-teal-600">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Sandi / Password</label>
            <input id="pf-password" type="text" required placeholder="Sandi login portal siswa" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white font-mono focus:outline-none focus:ring-2 focus:ring-teal-600">
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Label / Nama Akun Portal</label>
            <input id="pf-name" type="text" required placeholder="Contoh: Portal Peserta Didik" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-teal-600">
          </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">Cakupan Kelas</label>
            <select id="pf-class" onchange="handlePortalClassChange()" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-teal-600">
              <option value="">Semua Kelas</option>
              <?php foreach ($classes as $cls): ?>
                <option value="<?= e($cls['id']) ?>"><?= e($cls['name']) ?> (<?= e($cls['gradeLevel']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1.5">
              Peserta Didik Tertentu <span class="font-normal text-slate-400">(opsional)</span>
            </label>
            <select id="pf-student" onchange="handlePortalStudentChange()" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-teal-600">
              <option value="">Semua Siswa (Akun Bersama)</option>
              <?php foreach ($activeStudents as $stu): ?>
                <option value="<?= e($stu['id']) ?>"><?= e($stu['name']) ?> (<?= e($stu['nis']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <label class="flex items-start gap-3 p-3.5 rounded-xl border border-amber-200 bg-amber-50/70 text-amber-950 cursor-pointer">
          <input id="pf-lock-login" type="checkbox" checked class="mt-0.5 w-4 h-4 rounded text-amber-600 focus:ring-amber-500 border-slate-300 shrink-0 cursor-pointer">
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
              <span class="inline-flex items-center gap-1.5 text-xs font-bold">
                <i data-lucide="lock" class="w-3.5 h-3.5 text-amber-600 shrink-0"></i>
                Kunci Pilihan Menu Login (Tingkat, Kelas &amp; Nama Siswa)
              </span>
              <span class="px-2 py-0.5 text-[10px] font-bold rounded-md bg-amber-100 text-amber-800 border border-amber-300">Kunci Otomatis</span>
            </div>
            <p class="text-[11px] text-slate-600 mt-1 leading-relaxed">
              Jika dicentang, pilihan <strong>Kelas Tingkat</strong>, <strong>Kelas</strong>, dan <strong>Nama Peserta Didik</strong> (bila dipilih) pada menu login akan dikunci saat masuk sebagai user sehingga tidak dapat diganti ke kelas atau siswa lain.
            </p>
          </div>
        </label>

        <div class="space-y-3.5 pt-3 border-t border-teal-200/70">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2.5">
              <span class="text-xs font-bold text-teal-950 uppercase tracking-wider">Modul Portal Peserta Didik Yang Diizinkan</span>
              <span id="pf-mod-counter" class="px-2 py-0.5 text-[11px] font-bold font-mono rounded-md bg-white text-teal-800 border border-teal-200">0 / <?= count($modules) ?> modul</span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <button type="button" onclick="applyPortalDefaultPreset()" class="text-xs font-semibold text-emerald-700 hover:text-emerald-900 cursor-pointer">Default Siswa</button>
              <span class="text-slate-300">|</span>
              <button type="button" onclick="togglePortalModules(true)" class="text-xs font-semibold text-teal-700 hover:text-teal-900 cursor-pointer">Pilih Semua</button>
              <span class="text-slate-300">|</span>
              <button type="button" onclick="togglePortalModules(false)" class="text-xs font-semibold text-slate-500 hover:text-slate-700 cursor-pointer">Hapus Semua</button>
            </div>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
            <?php $pGrpIndex = 0; foreach ($moduleGroups as $grpTitle => $grpItems): $pGrpSlug = 'pf-grp-' . $pGrpIndex++; ?>
              <div class="rounded-xl border border-teal-200/80 bg-white/90 p-3 flex flex-col gap-2" data-mod-group="<?= e($pGrpSlug) ?>">
                <div class="flex items-center justify-between gap-2 pb-1.5 border-b border-teal-100">
                  <div class="flex items-center gap-1.5 min-w-0">
                    <span class="text-xs font-bold text-teal-950 truncate"><?= e($grpTitle) ?></span>
                    <span class="pf-grp-count text-[10px] font-mono font-semibold px-1.5 py-0.5 rounded bg-teal-50 border border-teal-200 text-teal-700 shrink-0">0/<?= count($grpItems) ?></span>
                  </div>
                  <button type="button" onclick="toggleModuleGroup('pf', '<?= e($pGrpSlug) ?>')" class="pf-grp-toggle text-[11px] font-semibold text-teal-700 hover:text-teal-900 shrink-0 cursor-pointer">Pilih Grup</button>
                </div>
                <div class="space-y-1.5">
                  <?php foreach ($grpItems as $mod): $isLockedDashboard = ($mod['key'] === 'dashboard'); ?>
                    <label class="pf-mod-label flex items-center justify-between gap-2 px-2.5 py-2 rounded-lg border transition-colors <?= $isLockedDashboard ? 'bg-teal-100/80 border-teal-300 text-teal-950 font-semibold cursor-not-allowed' : 'cursor-pointer bg-white border-slate-200/90 text-slate-600 hover:bg-slate-50' ?>">
                      <span class="flex items-center gap-2.5 min-w-0">
                        <input type="checkbox" class="pf-mod-cb w-4 h-4 rounded text-teal-600 focus:ring-teal-500 border-slate-300 shrink-0 cursor-pointer disabled:opacity-80 disabled:cursor-not-allowed" data-group="<?= e($pGrpSlug) ?>" value="<?= e($mod['key']) ?>" <?= $isLockedDashboard ? 'checked disabled data-locked="1"' : '' ?> onchange="syncCheckboxLabelHighlight(this, 'teal'); refreshModuleCounters('pf');">
                        <span class="text-xs leading-tight"><?= e($mod['label']) ?></span>
                      </span>
                      <?php if ($isLockedDashboard): ?>
                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-white/90 border border-teal-200 text-[10px] font-bold text-teal-700 shrink-0">
                          <i data-lucide="lock" class="w-2.5 h-2.5"></i>
                          Terkunci
                        </span>
                      <?php endif; ?>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
          <span class="text-[11px] text-teal-800 font-medium">
            Menu Dashboard terkunci aktif sebagai halaman awal login; kata sandi diperlukan saat masuk ke Portal Peserta Didik.
          </span>
          <div class="flex items-center gap-2 shrink-0">
            <button type="button" onclick="closePortalForm()" class="px-4 py-2 text-xs font-medium text-slate-700 bg-white border border-slate-200 hover:bg-slate-100 rounded-lg transition-colors cursor-pointer">Batal</button>
            <button type="submit" id="pf-submit-btn" class="px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 disabled:opacity-50 rounded-lg transition-colors cursor-pointer">Simpan Akun Portal</button>
          </div>
        </div>
      </form>

      <!-- Tabel Akun Portal Peserta Didik -->
      <div class="border border-teal-100 rounded-xl overflow-hidden">
        <div class="overflow-x-auto overflow-y-auto overscroll-contain portal-online-scroll max-h-[620px]">
          <table class="w-full text-sm">
            <thead class="sticky top-0 z-10 bg-emerald-50 shadow-[inset_0_-1px_0_0_#99f6e4]">
              <tr class="text-left text-xs font-semibold text-teal-950">
                <th class="py-3 px-5 w-14">No</th>
                <th class="py-3 px-4">Username Portal</th>
                <th class="py-3 px-4">Label / Nama Akun</th>
                <th class="py-3 px-4">Cakupan Kelas &amp; Siswa</th>
                <th class="py-3 px-4">Modul Diizinkan</th>
                <th class="py-3 px-4 font-mono">Sandi / Password</th>
                <th class="py-3 px-5 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php foreach ($studentPortalUsers as $idx => $u):
                $clsName = '';
                foreach ($classes as $c) {
                    if ($c['id'] === ($u['classId'] ?? '')) { $clsName = $c['name']; break; }
                }
                $stuName = '';
                if (!empty($u['studentId'])) {
                    foreach ($students as $st) {
                        if ($st['id'] === $u['studentId']) { $stuName = $st['name']; break; }
                    }
                }
                $scopeText = $stuName !== ''
                    ? "{$stuName} (" . ($clsName !== '' ? $clsName : 'Kelas') . ")"
                    : (!empty($u['classId']) ? "Kelas " . ($clsName !== '' ? $clsName : '—') : 'Semua Kelas');
                $normalizedPortalMenus = $normalizeMenus($u['allowedMenus'] ?? null);
                $allowedList = count($normalizedPortalMenus) > 0
                    ? $normalizedPortalMenus
                    : $sisDefaultMenus;
              ?>
                <tr class="portal-user-row hover:bg-teal-50/35 transition-colors" data-portal-row="<?= e($u['id']) ?>">
                  <td class="py-3 px-5 font-mono tabular-nums text-slate-500"><?= $idx + 1 ?></td>
                  <td class="py-3 px-4 font-mono font-medium text-teal-900"><?= e($u['username']) ?></td>
                  <td class="py-3 px-4 font-semibold text-slate-900"><?= e($u['name']) ?></td>
                  <td class="py-3 px-4">
                    <div class="flex flex-col items-start gap-1.5">
                      <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
                        <i data-lucide="graduation-cap" class="w-3.5 h-3.5"></i>
                        <?= e($scopeText) ?>
                      </span>
                      <?php if (!empty($u['lockLoginSelection'])): ?>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                          <i data-lucide="lock" class="w-2.5 h-2.5"></i>
                          Pilihan Login Terkunci
                        </span>
                      <?php else: ?>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-medium bg-slate-100 text-slate-600 border border-slate-200">
                          Pilihan Fleksibel
                        </span>
                      <?php endif; ?>
                    </div>
                  </td>
                  <td class="py-3 px-4">
                    <div class="space-y-1">
                      <div class="text-xs font-semibold text-teal-900"><?= count($allowedList) ?> dari <?= count($modules) ?> modul diizinkan</div>
                      <div class="flex flex-wrap gap-1">
                        <?php foreach (array_slice($allowedList, 0, 3) as $mk): ?>
                          <span class="inline-block px-2 py-0.5 text-[11px] font-medium bg-slate-100 text-slate-700 rounded-md"><?= e($moduleLabelMap[$mk] ?? $mk) ?></span>
                        <?php endforeach; ?>
                        <?php if (count($allowedList) > 3): ?>
                          <span class="inline-block px-2 py-0.5 text-[11px] font-medium bg-teal-50 text-teal-700 rounded-md">+<?= count($allowedList) - 3 ?> lainnya</span>
                        <?php endif; ?>
                      </div>
                    </div>
                  </td>
                  <td class="py-3 px-4 font-mono text-xs font-semibold text-slate-700">
                    <?php if (trim((string)($u['password'] ?? '')) !== ''): ?>
                      <?= e((string)$u['password']) ?>
                    <?php else: ?>
                      <span class="text-slate-400 italic font-sans font-normal">Tanpa sandi</span>
                    <?php endif; ?>
                  </td>
                  <td class="py-3 px-5 text-right whitespace-nowrap">
                    <div id="portal-actions-<?= e($u['id']) ?>" class="inline-flex items-center justify-end gap-1.5">
                      <button type="button" onclick='openPortalForm(<?= json_encode($u, JSON_UNESCAPED_UNICODE) ?>)' title="Edit Akun Portal Siswa" class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-teal-700 bg-teal-50 hover:bg-teal-100 rounded-md transition-colors cursor-pointer">
                        <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                        Edit
                      </button>
                      <button type="button" onclick="toggleDeleteUserConfirm('portal', '<?= e($u['id']) ?>', true)" title="Hapus Akun Portal Siswa" class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 rounded-md transition-colors cursor-pointer">
                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                        Hapus
                      </button>
                    </div>
                    <div id="portal-confirm-<?= e($u['id']) ?>" class="hidden inline-flex items-center justify-end gap-1.5">
                      <button type="button" onclick="confirmDeleteUser('portal', '<?= e($u['id']) ?>', this)" class="px-2.5 py-1 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-md transition-colors cursor-pointer">Ya, Hapus</button>
                      <button type="button" onclick="toggleDeleteUserConfirm('portal', '<?= e($u['id']) ?>', false)" class="px-2.5 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-md transition-colors cursor-pointer">Batal</button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (count($studentPortalUsers) === 0): ?>
                <tr>
                  <td colspan="7" class="py-8 px-4 text-center text-xs text-slate-500">
                    Belum ada akun Portal Peserta Didik khusus yang dibuat. Secara default sebelum akun dibuat, Portal Peserta Didik di halaman login dapat diakses dengan menu awal <strong>Dashboard</strong>, <strong>Cetak Rapor STS</strong>, <strong>Input Nilai TKA</strong>, dan <strong>Ruang Curhat</strong>. Klik <strong>Tambah Akun Portal Siswa</strong> untuk membuat akun portal dengan kata sandi serta mengatur hak akses per kelas atau umum.
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
        <?php if (count($studentPortalUsers) > 8): ?>
          <div class="px-5 py-2.5 bg-emerald-50/70 border-t border-teal-100 flex flex-wrap items-center justify-between gap-2 text-xs text-teal-900">
            <span>Menampilkan maksimal 1–8 akun per tampilan tabel</span>
            <span class="font-medium text-teal-700">Gulir tabel ke bawah untuk melihat total <?= count($studentPortalUsers) ?> akun</span>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- BAGIAN 4: PENGATURAN BACKGROUND & TRANSPARANSI SEMUA TAMPILAN (DI BAWAH AKUN PORTAL PESERTA DIDIK) -->
  <form id="app-bg-settings-form" class="bg-white border border-sky-200/80 rounded-2xl overflow-hidden shadow-xs">
    <div class="h-1.5 w-full bg-gradient-to-r from-sky-500 via-indigo-500 to-violet-500"></div>
    <div class="p-6 space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
        <div class="flex items-center gap-3">
          <div class="w-10 h-10 rounded-xl bg-sky-50 border border-sky-200 text-sky-600 flex items-center justify-center shrink-0">
            <i data-lucide="palette" class="w-5 h-5"></i>
          </div>
          <div>
            <h3 class="text-base font-bold text-slate-900">Pengaturan Background &amp; Transparansi Semua Tampilan</h3>
            <p class="text-xs text-slate-500">Atur gambar background untuk seluruh tampilan menu aplikasi beserta tingkat transparansi (1%–100%).</p>
          </div>
        </div>
        <button type="button" onclick="resetAppBgSettings()" class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer">
          <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
          Reset Default
        </button>
      </div>

      <div id="abg-notice" class="hidden flex items-center gap-2 text-xs font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-2.5">
        <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600 shrink-0"></i>
        <span id="abg-notice-text"></span>
      </div>
      <div id="abg-error" class="hidden text-xs font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-4 py-2.5"></div>

      <!-- Slider Transparansi Background Semua Tampilan 1-100% -->
      <div class="p-4 rounded-2xl bg-sky-50/70 border border-sky-200/80 space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <label class="block text-xs font-bold text-sky-950">Transparansi Background Semua Tampilan (1% – 100%)</label>
            <p class="text-[11px] text-slate-600">
              Geser dari 1% (latar paling jelas) hingga 100% (transparan penuh / putih bersih). Kejelasan latar saat ini:
              <strong id="abg-clarity-val" class="font-mono tabular-nums"><?= 100 - $appBgOpacity ?>%</strong>
            </p>
          </div>
          <div class="flex items-center gap-1.5">
            <input id="abg-opacity-num" type="number" min="1" max="100" value="<?= $appBgOpacity ?>" oninput="syncAppBgOpacity(this.value)" class="w-16 px-2.5 py-1.5 text-xs font-mono tabular-nums font-bold text-center border border-sky-300 rounded-lg bg-white">
            <span class="text-xs font-bold text-sky-900">%</span>
          </div>
        </div>
        <input id="abg-opacity" type="range" min="1" max="100" value="<?= $appBgOpacity ?>" oninput="syncAppBgOpacity(this.value)" class="w-full accent-sky-600 cursor-pointer">
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-3">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold text-slate-800">Gambar Background Semua Tampilan</span>
            <div class="flex items-center gap-2">
              <button type="button" onclick="useSchoolPhotoForAppBg()" class="text-[11px] font-semibold text-indigo-600 hover:text-indigo-700 cursor-pointer">
                Foto Sekolah
              </button>
              <button type="button" id="abg-clear-btn" onclick="clearAppBgImage()" class="<?= $appPreviewBg === '' ? 'hidden ' : '' ?>inline-flex items-center gap-1 text-[11px] font-semibold text-rose-600 hover:text-rose-700 cursor-pointer">
                <i data-lucide="trash-2" class="w-3 h-3"></i>
                Hapus
              </button>
            </div>
          </div>
          <div class="h-32 rounded-xl bg-gradient-to-br from-indigo-50 via-sky-50 to-emerald-50 border border-slate-200 overflow-hidden flex items-center justify-center">
            <img id="abg-thumb-img" src="<?= e($appPreviewBg) ?>" alt="Background semua tampilan" class="<?= $appPreviewBg === '' ? 'hidden ' : '' ?>w-full h-full object-cover">
            <span id="abg-thumb-empty" class="<?= $appPreviewBg !== '' ? 'hidden ' : '' ?>text-xs text-slate-500 px-3 text-center">Latar gradasi pastel cerah default (opsional: unggah foto sendiri)</span>
          </div>
          <input id="abg-url" type="hidden" value="<?= e($loginSettings['appBackgroundUrl'] ?? '') ?>">
          <input id="abg-file" type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" onchange="uploadAppBgImg(event)">
          <div class="space-y-2">
            <button type="button" onclick="openMediaModal('appBackground')" class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-sky-900 bg-white hover:bg-sky-50 border border-sky-200 rounded-xl cursor-pointer shadow-2xs">
              <i data-lucide="folder-open" class="w-3.5 h-3.5 text-sky-600"></i>
              Lihat &amp; Pilih dari Folder Tersimpan
            </button>
            <button type="button" onclick="document.getElementById('abg-file').click()" class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200 rounded-xl cursor-pointer">
              <i data-lucide="image-plus" class="w-3.5 h-3.5"></i>
              Unggah Background Baru
            </button>
          </div>
        </div>

        <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-3 flex flex-col justify-between">
          <div class="space-y-2.5">
            <span class="block text-xs font-bold text-slate-800">
              Pratinjau Langsung (<span id="abg-preview-pct"><?= $appBgOpacity ?></span>% Transparan)
            </span>
            <div class="relative h-32 rounded-xl bg-[#f8fafc] overflow-hidden border border-sky-200 p-2.5 flex gap-2">
              <img id="abg-live-img" src="<?= e($appPreviewBg) ?>" alt="Pratinjau background semua tampilan" class="<?= $appPreviewBg === '' ? 'hidden ' : '' ?>absolute inset-0 w-full h-full object-cover pointer-events-none" style="opacity: <?= e((string)$appPreviewImageAlpha) ?>;">
              <div id="abg-live-gradient" class="<?= $appPreviewBg !== '' ? 'hidden ' : '' ?>absolute inset-0 w-full h-full pointer-events-none" style="opacity: <?= e((string)$appPreviewImageAlpha) ?>; background-image: radial-gradient(at 0% 0%, rgba(99, 102, 241, 0.34) 0px, transparent 52%), radial-gradient(at 100% 0%, rgba(14, 165, 233, 0.32) 0px, transparent 50%), radial-gradient(at 100% 100%, rgba(244, 63, 94, 0.24) 0px, transparent 50%), radial-gradient(at 0% 100%, rgba(16, 185, 129, 0.26) 0px, transparent 50%);"></div>
              <div class="relative z-10 w-16 rounded-lg bg-white/90 border border-indigo-100 p-1.5 space-y-1 shrink-0">
                <div class="h-2 w-10 rounded bg-indigo-500/80"></div>
                <div class="h-1.5 w-full rounded bg-slate-200"></div>
                <div class="h-1.5 w-11 rounded bg-sky-200"></div>
                <div class="h-1.5 w-9 rounded bg-slate-200"></div>
              </div>
              <div class="relative z-10 flex-1 flex flex-col gap-1.5 min-w-0">
                <div class="h-5 rounded-md bg-white/90 border border-indigo-100 px-2 flex items-center justify-between">
                  <div class="h-1.5 w-16 rounded bg-slate-700/70"></div>
                  <div class="h-2.5 w-8 rounded bg-indigo-500/80"></div>
                </div>
                <div class="flex-1 grid grid-cols-2 gap-1.5">
                  <div class="rounded-lg bg-white/95 border border-slate-200/90 p-2 space-y-1 shadow-2xs">
                    <div class="h-1.5 w-10 rounded bg-sky-500/70"></div>
                    <div class="h-3 w-8 rounded bg-slate-800/80"></div>
                  </div>
                  <div class="rounded-lg bg-white/95 border border-slate-200/90 p-2 space-y-1 shadow-2xs">
                    <div class="h-1.5 w-10 rounded bg-emerald-500/70"></div>
                    <div class="h-3 w-8 rounded bg-slate-800/80"></div>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <button type="submit" id="abg-submit-btn" class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-sky-600 to-indigo-600 hover:from-sky-700 hover:to-indigo-700 disabled:opacity-50 rounded-xl cursor-pointer">
            <i data-lucide="save" class="w-3.5 h-3.5"></i>
            <span id="abg-submit-label">Simpan Tampilan Semua Halaman</span>
          </button>
        </div>
      </div>
    </div>
  </form>

  <!-- Modal Galeri Folder Tersimpan (Google Drive) -->
  <div id="media-library-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4" onclick="if (event.target === this) closeMediaModal();">
    <div class="bg-white rounded-2xl shadow-2xl border border-indigo-100 max-w-3xl w-full overflow-hidden flex flex-col max-h-[85vh]">
      <div class="px-6 py-4 bg-gradient-to-r from-indigo-600 to-violet-600 text-white flex flex-wrap items-center justify-between gap-3">
        <div>
          <h3 class="text-base font-bold flex items-center gap-2">
            <i data-lucide="folder-open" class="w-5 h-5"></i>
            <span>Galeri Folder Tersimpan (Google Drive)</span>
          </h3>
          <p class="text-xs text-indigo-100 mt-0.5">
            Folder ID: <span id="media-drive-folder-label" class="font-mono font-semibold">1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf</span> — pilih atau unggah gambar ke Drive.
          </p>
        </div>
        <div class="flex items-center gap-2 shrink-0">
          <a id="media-drive-open-link" href="https://drive.google.com/drive/folders/1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-xs font-semibold px-2.5 py-1.5 rounded-lg bg-white/15 hover:bg-white/25 text-white">
            <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
            Buka Drive
          </a>
          <button type="button" onclick="loadMediaLibraryItems()" class="inline-flex items-center gap-1 text-xs font-semibold px-2.5 py-1.5 rounded-lg bg-white/15 hover:bg-white/25 text-white cursor-pointer">
            <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
            Muat Ulang
          </button>
          <button type="button" onclick="closeMediaModal()" class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white cursor-pointer">
            Tutup
          </button>
        </div>
      </div>

      <div class="p-6 overflow-y-auto space-y-4 flex-1">
        <div id="media-modal-notice" class="hidden text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 leading-relaxed"></div>
        <div id="media-modal-error" class="hidden text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3"></div>

        <div class="flex flex-wrap items-center justify-between gap-3 p-4 rounded-xl bg-indigo-50/70 border border-indigo-200/80">
          <div>
            <span class="text-xs font-bold text-indigo-950 block">Unggah Gambar Baru ke Google Drive</span>
            <span class="text-[11px] text-slate-600">File akan otomatis disimpan ke folder Drive ID <span id="media-drive-upload-folder-label" class="font-mono">1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf</span></span>
          </div>
          <div>
            <input type="file" id="media-modal-upload-input" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" onchange="handleMediaModalUpload(event)">
            <label for="media-modal-upload-input" class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 rounded-xl shadow-xs cursor-pointer whitespace-nowrap">
              <i data-lucide="image-plus" class="w-4 h-4"></i>
              Pilih File &amp; Unggah
            </label>
          </div>
        </div>

        <div id="media-modal-status" class="hidden py-16 text-center text-sm text-slate-500">Memuat galeri dari Google Drive...</div>
        <div id="media-modal-grid" class="grid grid-cols-2 sm:grid-cols-3 gap-3.5"></div>
      </div>

      <div class="px-6 py-3 bg-slate-50 border-t border-slate-200 flex items-center justify-end">
        <button type="button" onclick="closeMediaModal()" class="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-100 rounded-xl cursor-pointer">
          Batal
        </button>
      </div>
    </div>
  </div>
</div>

<script>
const DEFAULT_LOGIN_SETTINGS = <?= json_encode($defaultLoginSettings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const ADMIN_STAFF_USERS = <?= json_encode($staffUsers, JSON_UNESCAPED_UNICODE) ?>;
const PORTAL_CLASSES = <?= json_encode($classes, JSON_UNESCAPED_UNICODE) ?>;
const PORTAL_STUDENTS = <?= json_encode($activeStudents, JSON_UNESCAPED_UNICODE) ?>;
const SEK_DEFAULT_MENUS = <?= json_encode($sekDefaultMenus) ?>;
const SIS_DEFAULT_MENUS = <?= json_encode($sisDefaultMenus) ?>;

function escAdminHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function normalizeClientMediaUrl(url) {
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
  if (u.startsWith('/src/assets/')) return u.slice(5);
  if (u.startsWith('src/assets/')) return u.slice(4);
  if (u.startsWith('/data gambar/') || u.startsWith('data gambar/')) {
    const clean = u.replace(/^\/?data gambar\//, '');
    return 'assets/images/' + clean;
  }
  return u;
}

function syncCheckboxLabelHighlight(cb, theme) {
  if (cb.value === 'dashboard') {
    cb.checked = true;
    return;
  }
  const lbl = cb.closest('label');
  if (!lbl) return;
  if (theme === 'indigo') {
    lbl.classList.toggle('bg-indigo-50/90', cb.checked);
    lbl.classList.toggle('border-indigo-200', cb.checked);
    lbl.classList.toggle('text-indigo-950', cb.checked);
    lbl.classList.toggle('font-medium', cb.checked);
    lbl.classList.toggle('bg-white', !cb.checked);
    lbl.classList.toggle('border-slate-200/90', !cb.checked);
    lbl.classList.toggle('text-slate-600', !cb.checked);
  } else {
    lbl.classList.toggle('bg-teal-50/90', cb.checked);
    lbl.classList.toggle('border-teal-300', cb.checked);
    lbl.classList.toggle('text-teal-950', cb.checked);
    lbl.classList.toggle('font-medium', cb.checked);
    lbl.classList.toggle('bg-white', !cb.checked);
    lbl.classList.toggle('border-slate-200/90', !cb.checked);
    lbl.classList.toggle('text-slate-600', !cb.checked);
  }
}

const ALL_MODULE_KEYS = <?= json_encode($allModuleKeys) ?>;

function normalizeModuleSelection(menus) {
  if (!Array.isArray(menus) || menus.length === 0) return [];
  const expanded = new Set(['dashboard']);
  menus.forEach((k) => {
    if (k === 'curhat') {
      expanded.add('curhat-tulis');
      expanded.add('curhat-daftar');
    } else if (k === 'kedisiplinan-pelanggaran') {
      expanded.add('kedisiplinan-catat');
      expanded.add('kedisiplinan-harian');
      expanded.add('kedisiplinan-bulanan');
      expanded.add('kedisiplinan-tahunan');
    } else if (ALL_MODULE_KEYS.includes(k)) {
      expanded.add(k);
    }
  });
  return ALL_MODULE_KEYS.filter((k) => expanded.has(k));
}

function refreshModuleCounters(prefix) {
  const cbs = Array.from(document.querySelectorAll(`.${prefix}-mod-cb`));
  const checkedCount = cbs.filter((cb) => cb.value === 'dashboard' || cb.checked).length;
  const counterEl = document.getElementById(`${prefix}-mod-counter`);
  if (counterEl) {
    counterEl.textContent = `${checkedCount} / ${cbs.length} modul`;
  }
  document.querySelectorAll(`[data-mod-group^="${prefix}-grp-"]`).forEach((box) => {
    const grpId = box.getAttribute('data-mod-group');
    const grpCbs = Array.from(box.querySelectorAll(`.${prefix}-mod-cb[data-group="${grpId}"]`));
    const grpChecked = grpCbs.filter((cb) => cb.value === 'dashboard' || cb.checked).length;
    const countBadge = box.querySelector(`.${prefix}-grp-count`);
    if (countBadge) countBadge.textContent = `${grpChecked}/${grpCbs.length}`;
    const toggleBtn = box.querySelector(`.${prefix}-grp-toggle`);
    if (toggleBtn) toggleBtn.textContent = grpChecked === grpCbs.length ? 'Kosongkan' : 'Pilih Grup';
  });
}

function toggleModuleGroup(prefix, grpSlug) {
  const theme = prefix === 'sf' ? 'indigo' : 'teal';
  const grpCbs = Array.from(document.querySelectorAll(`.${prefix}-mod-cb[data-group="${grpSlug}"]`));
  const allChecked = grpCbs.length > 0 && grpCbs.every((cb) => cb.value === 'dashboard' || cb.checked);
  grpCbs.forEach((cb) => {
    if (cb.value === 'dashboard') {
      cb.checked = true;
    } else {
      cb.checked = !allChecked;
      syncCheckboxLabelHighlight(cb, theme);
    }
  });
  refreshModuleCounters(prefix);
}

/* === BAGIAN 1: AKUN PENGELOLA & PENGAJAR === */
function toggleStaffModules(checked) {
  document.querySelectorAll('.sf-mod-cb').forEach((cb) => {
    if (cb.value === 'dashboard') {
      cb.checked = true;
    } else {
      cb.checked = checked;
      syncCheckboxLabelHighlight(cb, 'indigo');
    }
  });
  refreshModuleCounters('sf');
}

function applyStaffDefaultPreset() {
  const role = document.getElementById('sf-role').value;
  const defaults = role === 'sekretaris' ? SEK_DEFAULT_MENUS : ALL_MODULE_KEYS;
  document.querySelectorAll('.sf-mod-cb').forEach((cb) => {
    cb.checked = cb.value === 'dashboard' || defaults.includes(cb.value);
    syncCheckboxLabelHighlight(cb, 'indigo');
  });
  refreshModuleCounters('sf');
}

let prevSekClassValue = '';

function filterSekClassOptions(selectedClassId = '') {
  const gEl = document.getElementById('sf-sek-grade');
  const cEl = document.getElementById('sf-sek-class');
  if (!gEl || !cEl) return;
  const gl = gEl.value;
  const list = gl ? PORTAL_CLASSES.filter((c) => (c.gradeLevel || 'Lainnya') === gl) : PORTAL_CLASSES;
  cEl.innerHTML = '<option value="">Semua Kelas (Bebas Pilih)</option>' +
    list.map((c) => `<option value="${escAdminHtml(c.id)}">${escAdminHtml(c.name)}</option>`).join('');
  if (selectedClassId && list.some((c) => c.id === selectedClassId)) {
    cEl.value = selectedClassId;
  } else {
    cEl.value = '';
  }
  prevSekClassValue = cEl.value;
}

function syncSekLockState() {
  const cEl = document.getElementById('sf-sek-class');
  const lockCb = document.getElementById('sf-sek-lock');
  const wrap = document.getElementById('sf-sek-lock-wrap');
  const hint = document.getElementById('sf-sek-lock-hint');
  if (!cEl || !lockCb || !wrap || !hint) return;
  const hasClass = !!cEl.value;
  lockCb.disabled = !hasClass;
  if (!hasClass) {
    lockCb.checked = false;
  }
  wrap.className = 'flex items-start gap-3 p-3 rounded-xl border transition-colors ' + (hasClass
    ? 'bg-white border-teal-200 cursor-pointer hover:bg-teal-50/40'
    : 'bg-slate-50/80 border-slate-200 opacity-75 cursor-not-allowed');
  hint.textContent = hasClass
    ? 'Jika dicentang, akun sekretaris kelas ini hanya bisa mengakses dan menginput data pada Tingkat & Kelas tersebut.'
    : 'Pilih kelas spesifik di atas terlebih dahulu untuk mengaktifkan penguncian Tingkat & Kelas.';
}

function handleSekGradeChange() {
  const cEl = document.getElementById('sf-sek-class');
  const currentClsId = cEl ? cEl.value : '';
  filterSekClassOptions(currentClsId);
  syncSekLockState();
}

function handleSekClassChange() {
  const gEl = document.getElementById('sf-sek-grade');
  const cEl = document.getElementById('sf-sek-class');
  const lockCb = document.getElementById('sf-sek-lock');
  if (!cEl) return;
  const nextClsId = cEl.value;
  if (!nextClsId) {
    if (lockCb) lockCb.checked = false;
  } else {
    const cls = PORTAL_CLASSES.find((c) => c.id === nextClsId);
    if (cls && gEl && cls.gradeLevel) {
      gEl.value = cls.gradeLevel;
      filterSekClassOptions(nextClsId);
    }
    if (!prevSekClassValue && lockCb) {
      lockCb.checked = true;
    }
  }
  prevSekClassValue = nextClsId;
  syncSekLockState();
}

function handleStaffRoleChange() {
  const role = document.getElementById('sf-role').value;
  document.getElementById('sf-modules-wrap').classList.toggle('hidden', role === 'admin');
  document.getElementById('sf-sekretaris-info').classList.toggle('hidden', role !== 'sekretaris');
  if (role !== 'sekretaris') {
    const gEl = document.getElementById('sf-sek-grade');
    const cEl = document.getElementById('sf-sek-class');
    const lockCb = document.getElementById('sf-sek-lock');
    if (gEl) gEl.value = '';
    filterSekClassOptions('');
    if (cEl) cEl.value = '';
    if (lockCb) lockCb.checked = false;
    prevSekClassValue = '';
    syncSekLockState();
  }
  const presetBtn = document.getElementById('sf-preset-btn');
  if (presetBtn) {
    presetBtn.textContent = role === 'sekretaris' ? 'Default Sekretaris' : 'Default Guru';
  }
  if (!document.getElementById('sf-id').value) {
    if (role === 'sekretaris') {
      document.querySelectorAll('.sf-mod-cb').forEach((cb) => {
        cb.checked = SEK_DEFAULT_MENUS.includes(cb.value);
        syncCheckboxLabelHighlight(cb, 'indigo');
      });
      if (!document.getElementById('sf-username').value.trim()) {
        const hasDefaultSekUsername = ADMIN_STAFF_USERS.some((u) => String(u.username || '').trim().toLowerCase() === 'sekretaris');
        document.getElementById('sf-username').value = hasDefaultSekUsername ? '' : 'sekretaris';
      }
      if (!document.getElementById('sf-name').value.trim()) {
        document.getElementById('sf-name').value = 'Sekretaris Kelas';
      }
      refreshModuleCounters('sf');
    } else if (role === 'guru') {
      toggleStaffModules(true);
    }
  }
  const titleEl = document.getElementById('staff-form-title');
  if (titleEl && !document.getElementById('sf-id').value) {
    titleEl.textContent = role === 'sekretaris'
      ? 'Tambah Akun Sekretaris Kelas'
      : 'Tambah Akun & Atur Akses Menu';
  }
}

function highlightEditingStaffRow(editingId) {
  document.querySelectorAll('.staff-user-row').forEach((tr) => {
    const isEditing = editingId && tr.getAttribute('data-staff-row') === editingId;
    tr.classList.toggle('bg-indigo-50/60', !!isEditing);
  });
}

function openStaffForm(item = null) {
  const form = document.getElementById('staff-user-form');
  const errEl = document.getElementById('staff-form-error');
  if (errEl) errEl.classList.add('hidden');
  document.getElementById('staff-notice')?.classList.add('hidden');

  const editingId = item ? item.id : '';
  const roleVal = item ? item.role : 'guru';
  document.getElementById('sf-id').value = editingId;
  document.getElementById('sf-username').value = item ? item.username : '';
  document.getElementById('sf-name').value = item ? item.name : '';
  document.getElementById('sf-password').value = item ? (item.password || '123456') : '123456';
  document.getElementById('sf-role').value = roleVal;
  highlightEditingStaffRow(editingId);

  const gEl = document.getElementById('sf-sek-grade');
  const lockCb = document.getElementById('sf-sek-lock');
  if (roleVal === 'sekretaris' && item && item.classId) {
    const cls = PORTAL_CLASSES.find((c) => c.id === item.classId);
    if (gEl) gEl.value = (cls && cls.gradeLevel) ? cls.gradeLevel : '';
    filterSekClassOptions(item.classId);
    if (lockCb) lockCb.checked = !!item.lockLoginSelection;
  } else {
    if (gEl) gEl.value = '';
    filterSekClassOptions('');
    if (lockCb) lockCb.checked = false;
  }
  syncSekLockState();

  const sekOpt = document.getElementById('sf-role-sekretaris');
  if (sekOpt) {
    sekOpt.disabled = false;
    sekOpt.textContent = 'Sekretaris Kelas';
  }

  document.getElementById('staff-form-title').textContent = item
    ? `Edit Akun: ${item.username || item.name}`
    : 'Tambah Akun & Atur Akses Menu';
  document.getElementById('sf-submit-btn').textContent = item ? 'Simpan Perubahan' : 'Simpan Akun';

  const normalized = normalizeModuleSelection(item ? item.allowedMenus : null);
  const allowed = normalized.length > 0
    ? normalized
    : (roleVal === 'sekretaris' ? SEK_DEFAULT_MENUS : ALL_MODULE_KEYS);

  document.querySelectorAll('.sf-mod-cb').forEach((cb) => {
    cb.checked = cb.value === 'dashboard' || allowed.includes(cb.value);
    syncCheckboxLabelHighlight(cb, 'indigo');
  });
  refreshModuleCounters('sf');

  handleStaffRoleChange();
  form.classList.remove('hidden');
  form.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function closeStaffForm() {
  document.getElementById('staff-user-form')?.classList.add('hidden');
  document.getElementById('sf-id').value = '';
  highlightEditingStaffRow('');
}

document.getElementById('staff-user-form').addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const id = document.getElementById('sf-id').value;
  const role = document.getElementById('sf-role').value;
  const username = document.getElementById('sf-username').value.trim();
  const name = document.getElementById('sf-name').value.trim();
  const password = document.getElementById('sf-password').value;
  const errEl = document.getElementById('staff-form-error');
  const btn = document.getElementById('sf-submit-btn');

  if (!id && !password.trim()) {
    errEl.textContent = 'Sandi / Password wajib diisi untuk akun baru.';
    errEl.classList.remove('hidden');
    return;
  }

  const rawSelectedStaffMenus = Array.from(document.querySelectorAll('.sf-mod-cb:checked')).map((cb) => cb.value);
  const allowedMenus = role === 'admin'
    ? null
    : (rawSelectedStaffMenus.includes('dashboard') ? rawSelectedStaffMenus : ['dashboard', ...rawSelectedStaffMenus]);

  if (role !== 'admin' && allowedMenus.length === 0) {
    const msg = 'Pilih minimal satu menu / modul yang boleh diakses.';
    errEl.textContent = msg;
    errEl.classList.remove('hidden');
    SKSD.toast(msg, 'warning');
    return;
  }

  const sekClassId = role === 'sekretaris'
    ? (document.getElementById('sf-sek-class')?.value || '').trim()
    : '';
  const sekLockSelection = role === 'sekretaris' && sekClassId !== ''
    ? !!document.getElementById('sf-sek-lock')?.checked
    : false;

  errEl.classList.add('hidden');
  btn.disabled = true;
  btn.textContent = 'Menyimpan...';

  try {
    await SKSD.post(id ? 'users_update' : 'users_create', {
      id,
      username,
      name,
      role,
      password,
      classId: sekClassId || null,
      studentId: null,
      lockLoginSelection: sekLockSelection,
      allowedMenus,
    });
    SKSD.toast(id ? 'Akun pengguna berhasil diperbarui.' : 'Akun pengguna baru berhasil ditambahkan.', 'success');
    SKSD.reloadWithMenu('users-admin');
  } catch (err) {
    errEl.textContent = err.message || 'Gagal menyimpan akun pengguna.';
    errEl.classList.remove('hidden');
    btn.disabled = false;
    btn.textContent = id ? 'Simpan Perubahan' : 'Simpan Akun';
  }
});

/* === BAGIAN 2: PENGATURAN LOGIN PAGE === */
function syncLoginOpacity(raw) {
  const val = Math.max(1, Math.min(100, Math.round(Number(raw) || 1)));
  document.getElementById('ls-opacity').value = val;
  document.getElementById('ls-opacity-num').value = val;
  document.getElementById('ls-clarity-val').textContent = (100 - val) + '%';
  document.getElementById('ls-preview-pct').textContent = String(val);
  updateLoginPreview();
}

function updateLoginPreview() {
  const name = document.getElementById('ls-name').value.trim() || DEFAULT_LOGIN_SETTINGS.schoolName;
  const websiteLogoUrl = normalizeClientMediaUrl(document.getElementById('ls-website-logo')?.value || '');
  const logoUrl = normalizeClientMediaUrl(document.getElementById('ls-logo').value);
  const bgUrl = normalizeClientMediaUrl(document.getElementById('ls-bg').value);
  const opPct = Math.max(1, Math.min(100, Math.round(Number(document.getElementById('ls-opacity').value) || 40)));
  const bgAlpha = ((100 - opPct) / 100).toFixed(2);

  document.getElementById('ls-live-school').textContent = name;

  const webLogoImg = document.getElementById('ls-website-logo-img');
  const webLogoEmpty = document.getElementById('ls-website-logo-empty');
  const clearWebLogoBtn = document.getElementById('ls-clear-website-logo');
  if (webLogoImg && webLogoEmpty && clearWebLogoBtn) {
    if (websiteLogoUrl) {
      webLogoImg.src = websiteLogoUrl;
      webLogoImg.classList.remove('hidden');
      webLogoEmpty.classList.add('hidden');
      clearWebLogoBtn.classList.remove('hidden');
    } else {
      webLogoImg.classList.add('hidden');
      webLogoEmpty.classList.remove('hidden');
      clearWebLogoBtn.classList.add('hidden');
    }
  }

  const logoImg = document.getElementById('ls-logo-img');
  const logoEmpty = document.getElementById('ls-logo-empty');
  const liveLogo = document.getElementById('ls-live-logo');
  const liveFallback = document.getElementById('ls-live-logo-fallback');
  const clearLogoBtn = document.getElementById('ls-clear-logo');
  if (logoUrl) {
    logoImg.src = logoUrl;
    logoImg.classList.remove('hidden');
    logoEmpty.classList.add('hidden');
    liveLogo.src = logoUrl;
    liveLogo.classList.remove('hidden');
    liveFallback.classList.add('hidden');
    clearLogoBtn.classList.remove('hidden');
  } else {
    logoImg.classList.add('hidden');
    logoEmpty.classList.remove('hidden');
    liveLogo.classList.add('hidden');
    liveFallback.classList.remove('hidden');
    clearLogoBtn.classList.add('hidden');
  }

  const bgImg = document.getElementById('ls-bg-img');
  const bgEmpty = document.getElementById('ls-bg-empty');
  const liveBg = document.getElementById('ls-live-bg');
  const clearBgBtn = document.getElementById('ls-clear-bg');
  if (bgUrl) {
    bgImg.src = bgUrl;
    bgImg.classList.remove('hidden');
    bgEmpty.classList.add('hidden');
    liveBg.src = bgUrl;
    liveBg.style.opacity = bgAlpha;
    liveBg.classList.remove('hidden');
    clearBgBtn.classList.remove('hidden');
  } else {
    bgImg.classList.add('hidden');
    bgEmpty.classList.remove('hidden');
    liveBg.classList.add('hidden');
    clearBgBtn.classList.add('hidden');
  }
}

function clearLoginImage(type) {
  const targetId = type === 'websiteLogo' ? 'ls-website-logo' : (type === 'logo' ? 'ls-logo' : 'ls-bg');
  const el = document.getElementById(targetId);
  if (el) el.value = '';
  updateLoginPreview();
}

function resetLoginSettings() {
  document.getElementById('ls-app-name').value = DEFAULT_LOGIN_SETTINGS.appName || 'RuangKelas';
  document.getElementById('ls-name').value = DEFAULT_LOGIN_SETTINGS.schoolName;
  document.getElementById('ls-tagline').value = DEFAULT_LOGIN_SETTINGS.schoolTagline;
  const webLogoEl = document.getElementById('ls-website-logo');
  if (webLogoEl) webLogoEl.value = DEFAULT_LOGIN_SETTINGS.websiteLogoUrl || '';
  document.getElementById('ls-logo').value = DEFAULT_LOGIN_SETTINGS.logoUrl;
  document.getElementById('ls-bg').value = DEFAULT_LOGIN_SETTINGS.backgroundUrl;
  syncLoginOpacity(DEFAULT_LOGIN_SETTINGS.backgroundOpacity);
  document.getElementById('ls-error')?.classList.add('hidden');
  const nEl = document.getElementById('ls-notice');
  const ntEl = document.getElementById('ls-notice-text');
  if (nEl && ntEl) {
    ntEl.textContent = 'Pratinjau dikembalikan ke setingan default. Klik "Simpan Tampilan Login" untuk menerapkan.';
    nEl.classList.remove('hidden');
  }
}

async function uploadImgToInput(ev, inputId, maxWidth, maxHeight, preserveAlpha) {
  const file = ev.target.files?.[0];
  ev.target.value = '';
  if (!file) return;
  const errEl = document.getElementById('ls-error');
  if (errEl) errEl.classList.add('hidden');
  try {
    document.getElementById(inputId).value = await SKSD.readAndResizeImage(file, { maxWidth, maxHeight, preserveAlpha });
    updateLoginPreview();
  } catch (err) {
    if (errEl) {
      errEl.textContent = err.message || 'Gagal membaca berkas gambar.';
      errEl.classList.remove('hidden');
    }
    SKSD.toast(err.message || 'Gagal membaca berkas gambar.', 'error');
  }
}

document.getElementById('login-settings-form').addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const nEl = document.getElementById('ls-notice');
  const ntEl = document.getElementById('ls-notice-text');
  const eEl = document.getElementById('ls-error');
  const btn = document.getElementById('ls-submit-btn');
  const lbl = document.getElementById('ls-submit-label');
  nEl?.classList.add('hidden');
  eEl?.classList.add('hidden');
  btn.disabled = true;
  lbl.textContent = 'Menyimpan...';

  try {
    const saved = await SKSD.post('login_settings_save', {
      appName: document.getElementById('ls-app-name').value,
      schoolName: document.getElementById('ls-name').value,
      schoolTagline: document.getElementById('ls-tagline').value,
      websiteLogoUrl: document.getElementById('ls-website-logo')?.value || '',
      logoUrl: document.getElementById('ls-logo').value,
      backgroundUrl: document.getElementById('ls-bg').value,
      backgroundOpacity: Number(document.getElementById('ls-opacity').value) || 40,
    });
    document.getElementById('ls-app-name').value = saved.appName || 'RuangKelas';
    const sidebarAppEl = document.getElementById('sksd-sidebar-app-name');
    if (sidebarAppEl) sidebarAppEl.textContent = saved.appName || 'RuangKelas';
    const webLogoNorm = normalizeClientMediaUrl(saved.websiteLogoUrl || '');
    const effectiveAdminLogo = webLogoNorm || normalizeClientMediaUrl(saved.logoUrl || '');
    const sidebarLogoImg = document.getElementById('sksd-sidebar-logo-img');
    if (sidebarLogoImg) {
      sidebarLogoImg.src = webLogoNorm;
      sidebarLogoImg.classList.toggle('hidden', !webLogoNorm);
    }
    const adminSidebarLogoImg = document.getElementById('sksd-admin-sidebar-logo-img');
    if (adminSidebarLogoImg && effectiveAdminLogo) {
      adminSidebarLogoImg.src = effectiveAdminLogo;
    }
    const adminHeaderLogoImg = document.getElementById('sksd-admin-header-logo-img');
    if (adminHeaderLogoImg && effectiveAdminLogo) {
      adminHeaderLogoImg.src = effectiveAdminLogo;
    }
    if (webLogoNorm) {
      let fav = document.getElementById('sksd-favicon');
      if (!fav) {
        fav = document.createElement('link');
        fav.id = 'sksd-favicon';
        fav.rel = 'icon';
        document.head.appendChild(fav);
      }
      fav.href = webLogoNorm;
    }
    const webLogoInput = document.getElementById('ls-website-logo');
    if (webLogoInput) webLogoInput.value = saved.websiteLogoUrl || '';
    document.getElementById('ls-name').value = saved.schoolName || '';
    document.getElementById('ls-tagline').value = saved.schoolTagline || '';
    document.getElementById('ls-logo').value = saved.logoUrl || '';
    document.getElementById('ls-bg').value = saved.backgroundUrl || '';
    syncLoginOpacity(saved.backgroundOpacity || 40);
    const okMsg = 'Tampilan Login Page, Logo Website & Nama Header berhasil disimpan.';
    if (nEl && ntEl) {
      ntEl.textContent = okMsg;
      nEl.classList.remove('hidden');
    }
    SKSD.toast(okMsg, 'success');
  } catch (err) {
    const errMsg = err.message || 'Gagal menyimpan pengaturan login page.';
    if (eEl) {
      eEl.textContent = errMsg;
      eEl.classList.remove('hidden');
    }
    SKSD.toast(errMsg, 'error');
  } finally {
    btn.disabled = false;
    lbl.textContent = 'Simpan Tampilan Login';
  }
});

/* === BAGIAN 4: BACKGROUND & TRANSPARANSI SEMUA TAMPILAN === */
function syncAppBgOpacity(val) {
  const clamped = Math.max(1, Math.min(100, Math.round(Number(val) || 1)));
  document.getElementById('abg-opacity').value = clamped;
  document.getElementById('abg-opacity-num').value = clamped;
  document.getElementById('abg-clarity-val').textContent = (100 - clamped) + '%';
  document.getElementById('abg-preview-pct').textContent = clamped;
  updateAppBgPreview();
}

function updateAppBgPreview() {
  const rawUrl = (document.getElementById('abg-url').value || '').trim();
  const bgUrl = normalizeClientMediaUrl(rawUrl);
  const clamped = Math.max(1, Math.min(100, Math.round(Number(document.getElementById('abg-opacity').value) || 80)));
  const bgAlpha = ((100 - clamped) / 100).toFixed(2);

  const thumbImg = document.getElementById('abg-thumb-img');
  const thumbEmpty = document.getElementById('abg-thumb-empty');
  const liveImg = document.getElementById('abg-live-img');
  const liveGrad = document.getElementById('abg-live-gradient');
  const clearBtn = document.getElementById('abg-clear-btn');

  if (bgUrl) {
    thumbImg.src = bgUrl;
    thumbImg.classList.remove('hidden');
    thumbEmpty.classList.add('hidden');
    liveImg.src = bgUrl;
    liveImg.style.opacity = bgAlpha;
    liveImg.classList.remove('hidden');
    liveGrad.classList.add('hidden');
    clearBtn.classList.remove('hidden');
  } else {
    thumbImg.classList.add('hidden');
    thumbEmpty.classList.remove('hidden');
    liveImg.classList.add('hidden');
    liveGrad.style.opacity = bgAlpha;
    liveGrad.classList.remove('hidden');
    clearBtn.classList.add('hidden');
  }
}

function applySavedAppBgToShell(savedUrl, savedOpacity) {
  const globalImg = document.getElementById('sksd-app-bg-img');
  const globalGrad = document.getElementById('sksd-app-bg-gradient');
  if (!globalImg || !globalGrad) return;
  const clamped = Math.max(1, Math.min(100, Math.round(Number(savedOpacity) || 80)));
  const alpha = ((100 - clamped) / 100).toFixed(2);
  const cleanUrl = normalizeClientMediaUrl(savedUrl || '');
  if (cleanUrl) {
    globalImg.src = cleanUrl;
    globalImg.style.opacity = alpha;
    globalImg.classList.remove('hidden');
    globalGrad.classList.add('hidden');
  } else {
    globalImg.classList.add('hidden');
    globalGrad.style.opacity = alpha;
    globalGrad.classList.remove('hidden');
  }
}

function useSchoolPhotoForAppBg() {
  document.getElementById('abg-url').value = DEFAULT_LOGIN_SETTINGS.backgroundUrl || '';
  updateAppBgPreview();
}

function clearAppBgImage() {
  document.getElementById('abg-url').value = '';
  updateAppBgPreview();
}

function resetAppBgSettings() {
  document.getElementById('abg-url').value = '';
  syncAppBgOpacity(80);
  document.getElementById('abg-error')?.classList.add('hidden');
  const nEl = document.getElementById('abg-notice');
  const ntEl = document.getElementById('abg-notice-text');
  if (nEl && ntEl) {
    ntEl.textContent = 'Pratinjau dikembalikan ke setingan default. Klik "Simpan Tampilan Semua Halaman" untuk menerapkan.';
    nEl.classList.remove('hidden');
  }
}

async function uploadAppBgImg(ev) {
  const file = ev.target.files?.[0];
  ev.target.value = '';
  if (!file) return;
  const errEl = document.getElementById('abg-error');
  if (errEl) errEl.classList.add('hidden');
  try {
    document.getElementById('abg-url').value = await SKSD.readAndResizeImage(file, { maxWidth: 1600, maxHeight: 1000, preserveAlpha: false });
    updateAppBgPreview();
  } catch (err) {
    if (errEl) {
      errEl.textContent = err.message || 'Gagal membaca berkas gambar.';
      errEl.classList.remove('hidden');
    }
    SKSD.toast(err.message || 'Gagal membaca berkas gambar.', 'error');
  }
}

document.getElementById('app-bg-settings-form').addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const nEl = document.getElementById('abg-notice');
  const ntEl = document.getElementById('abg-notice-text');
  const eEl = document.getElementById('abg-error');
  const btn = document.getElementById('abg-submit-btn');
  const lbl = document.getElementById('abg-submit-label');
  nEl?.classList.add('hidden');
  eEl?.classList.add('hidden');
  btn.disabled = true;
  lbl.textContent = 'Menyimpan...';

  try {
    const saved = await SKSD.post('login_settings_save', {
      appBackgroundUrl: document.getElementById('abg-url').value,
      appBackgroundOpacity: Number(document.getElementById('abg-opacity').value) || 80,
    });
    document.getElementById('abg-url').value = saved.appBackgroundUrl || '';
    syncAppBgOpacity(saved.appBackgroundOpacity || 80);
    applySavedAppBgToShell(saved.appBackgroundUrl || '', saved.appBackgroundOpacity || 80);
    const okMsg = 'Background & transparansi untuk semua tampilan aplikasi berhasil disimpan.';
    if (nEl && ntEl) {
      ntEl.textContent = okMsg;
      nEl.classList.remove('hidden');
    }
    SKSD.toast(okMsg, 'success');
  } catch (err) {
    const errMsg = err.message || 'Gagal menyimpan background semua tampilan.';
    if (eEl) {
      eEl.textContent = errMsg;
      eEl.classList.remove('hidden');
    }
    SKSD.toast(errMsg, 'error');
  } finally {
    btn.disabled = false;
    lbl.textContent = 'Simpan Tampilan Semua Halaman';
  }
});

/* === BAGIAN 3: AKUN PORTAL PESERTA DIDIK === */
function togglePortalModules(checked) {
  document.querySelectorAll('.pf-mod-cb').forEach((cb) => {
    if (cb.value === 'dashboard') {
      cb.checked = true;
    } else {
      cb.checked = checked;
      syncCheckboxLabelHighlight(cb, 'teal');
    }
  });
  refreshModuleCounters('pf');
}

function applyPortalDefaultPreset() {
  document.querySelectorAll('.pf-mod-cb').forEach((cb) => {
    cb.checked = cb.value === 'dashboard' || SIS_DEFAULT_MENUS.includes(cb.value);
    syncCheckboxLabelHighlight(cb, 'teal');
  });
  refreshModuleCounters('pf');
}

function filterPortalStudentOptions(selectedStuId = '') {
  const cid = document.getElementById('pf-class').value;
  const stuSel = document.getElementById('pf-student');
  const filtered = PORTAL_STUDENTS.filter((s) => !cid || s.classId === cid);
  stuSel.innerHTML = '<option value="">Semua Siswa (Akun Bersama)</option>' +
    filtered.map((s) => `<option value="${escAdminHtml(s.id)}">${escAdminHtml(s.name)} (${escAdminHtml(s.nis)})</option>`).join('');
  stuSel.value = (selectedStuId && filtered.some((s) => s.id === selectedStuId)) ? selectedStuId : '';
}

function handlePortalClassChange() {
  const cid = document.getElementById('pf-class').value;
  const id = document.getElementById('pf-id').value;
  filterPortalStudentOptions('');
  if (!id) {
    const cls = PORTAL_CLASSES.find((c) => c.id === cid);
    if (cls) {
      document.getElementById('pf-name').value = `Portal Peserta Didik · ${cls.name}`;
      const slug = cls.name.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
      document.getElementById('pf-username').value = `siswa_${slug}`;
    } else {
      document.getElementById('pf-name').value = 'Portal Peserta Didik';
      document.getElementById('pf-username').value = 'siswa';
    }
  }
}

function handlePortalStudentChange() {
  const sid = document.getElementById('pf-student').value;
  const stu = PORTAL_STUDENTS.find((s) => s.id === sid);
  if (stu) {
    document.getElementById('pf-class').value = stu.classId;
    document.getElementById('pf-username').value = stu.nis;
    document.getElementById('pf-name').value = stu.name;
  }
}

function highlightEditingPortalRow(editingId) {
  document.querySelectorAll('.portal-user-row').forEach((tr) => {
    const isEditing = editingId && tr.getAttribute('data-portal-row') === editingId;
    tr.classList.toggle('bg-teal-50/70', !!isEditing);
  });
}

function openPortalForm(item = null) {
  const form = document.getElementById('portal-user-form');
  document.getElementById('portal-form-error')?.classList.add('hidden');
  document.getElementById('portal-notice')?.classList.add('hidden');

  const editingId = item ? item.id : '';
  document.getElementById('pf-id').value = editingId;
  document.getElementById('pf-username').value = item ? item.username : 'siswa';
  document.getElementById('pf-password').value = item ? (item.password || '123456') : '123456';
  document.getElementById('pf-name').value = item ? item.name : 'Portal Peserta Didik';
  document.getElementById('pf-class').value = item ? (item.classId || '') : '';
  document.getElementById('pf-lock-login').checked = item ? !!item.lockLoginSelection : true;
  filterPortalStudentOptions(item ? (item.studentId || '') : '');
  highlightEditingPortalRow(editingId);

  document.getElementById('portal-form-title').textContent = item
    ? `Edit Akun Portal Peserta Didik: ${item.username || item.name}`
    : 'Tambah Akun Portal Peserta Didik';
  document.getElementById('pf-submit-btn').textContent = item ? 'Simpan Perubahan' : 'Simpan Akun Portal';

  const normalized = normalizeModuleSelection(item ? item.allowedMenus : null);
  const allowed = normalized.length > 0 ? normalized : SIS_DEFAULT_MENUS;

  document.querySelectorAll('.pf-mod-cb').forEach((cb) => {
    cb.checked = cb.value === 'dashboard' || allowed.includes(cb.value);
    syncCheckboxLabelHighlight(cb, 'teal');
  });
  refreshModuleCounters('pf');

  form.classList.remove('hidden');
  form.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function closePortalForm() {
  document.getElementById('portal-user-form')?.classList.add('hidden');
  document.getElementById('pf-id').value = '';
  highlightEditingPortalRow('');
}

document.getElementById('portal-user-form').addEventListener('submit', async (ev) => {
  ev.preventDefault();
  const id = document.getElementById('pf-id').value;
  const errEl = document.getElementById('portal-form-error');
  const btn = document.getElementById('pf-submit-btn');
  const cleanPortalPassword = (document.getElementById('pf-password')?.value || '').trim();

  if (!cleanPortalPassword) {
    const msg = 'Sandi / Password akun Portal Peserta Didik wajib diisi.';
    errEl.textContent = msg;
    errEl.classList.remove('hidden');
    SKSD.toast(msg, 'warning');
    return;
  }

  const rawPortalMenus = Array.from(document.querySelectorAll('.pf-mod-cb:checked')).map((cb) => cb.value);
  const allowedMenus = rawPortalMenus.includes('dashboard') ? rawPortalMenus : ['dashboard', ...rawPortalMenus];

  if (allowedMenus.length === 0) {
    const msg = 'Pilih minimal satu modul yang diizinkan untuk Portal Peserta Didik.';
    errEl.textContent = msg;
    errEl.classList.remove('hidden');
    SKSD.toast(msg, 'warning');
    return;
  }

  errEl.classList.add('hidden');
  btn.disabled = true;
  btn.textContent = 'Menyimpan...';

  try {
    await SKSD.post(id ? 'users_update' : 'users_create', {
      id,
      username: document.getElementById('pf-username').value.trim(),
      name: document.getElementById('pf-name').value.trim(),
      role: 'siswa',
      password: cleanPortalPassword,
      classId: document.getElementById('pf-class').value || null,
      studentId: document.getElementById('pf-student').value || null,
      lockLoginSelection: !!document.getElementById('pf-lock-login').checked,
      allowedMenus,
    });
    SKSD.toast(id ? 'Akun Portal Peserta Didik diperbarui.' : 'Akun Portal Peserta Didik ditambahkan.', 'success');
    SKSD.reloadWithMenu('users-admin');
  } catch (err) {
    errEl.textContent = err.message || 'Gagal menyimpan akun portal peserta didik.';
    errEl.classList.remove('hidden');
    btn.disabled = false;
    btn.textContent = id ? 'Simpan Perubahan' : 'Simpan Akun Portal';
  }
});

/* === HAPUS AKUN (INLINE KONFIRMASI TANPA NATIVE CONFIRM) === */
function toggleDeleteUserConfirm(group, id, showConfirm) {
  const act = document.getElementById(`${group}-actions-${id}`);
  const conf = document.getElementById(`${group}-confirm-${id}`);
  if (act) act.classList.toggle('hidden', showConfirm);
  if (conf) conf.classList.toggle('hidden', !showConfirm);
}

async function confirmDeleteUser(group, id, btn) {
  if (btn) {
    btn.disabled = true;
    btn.textContent = 'Menghapus...';
  }
  const errEl = document.getElementById(group === 'staff' ? 'staff-list-error' : 'portal-list-error');
  if (errEl) errEl.classList.add('hidden');
  try {
    await SKSD.post('users_delete', { id });
    SKSD.toast('Akun pengguna berhasil dihapus dan diarsipkan ke Recycle Bin.', 'success');
    SKSD.reloadWithMenu('users-admin');
  } catch (err) {
    const msg = err.message || 'Gagal menghapus akun pengguna.';
    if (errEl) {
      errEl.textContent = msg;
      errEl.classList.remove('hidden');
    }
    SKSD.toast(msg, 'error');
    if (btn) {
      btn.disabled = false;
      btn.textContent = 'Ya, Hapus';
    }
  }
}

/* === MODAL GALERI FOLDER TERSIMPAN (GOOGLE DRIVE) === */
let activeMediaTarget = null;
let mediaGalleryItems = [];

function showMediaModalError(msg) {
  const errEl = document.getElementById('media-modal-error');
  if (!errEl) return;
  if (msg) {
    errEl.textContent = msg;
    errEl.classList.remove('hidden');
  } else {
    errEl.classList.add('hidden');
  }
}

function showMediaModalNotice(msg) {
  const noticeEl = document.getElementById('media-modal-notice');
  if (!noticeEl) return;
  if (msg) {
    noticeEl.textContent = msg;
    noticeEl.classList.remove('hidden');
  } else {
    noticeEl.classList.add('hidden');
  }
}

function applyMediaUrlToTarget(target, url) {
  const cleanUrl = normalizeClientMediaUrl(url);
  if (target === 'websiteLogo') {
    const el = document.getElementById('ls-website-logo');
    if (el) el.value = cleanUrl;
    updateLoginPreview();
  } else if (target === 'logo') {
    document.getElementById('ls-logo').value = cleanUrl;
    updateLoginPreview();
  } else if (target === 'background') {
    document.getElementById('ls-bg').value = cleanUrl;
    updateLoginPreview();
  } else if (target === 'appBackground') {
    document.getElementById('abg-url').value = cleanUrl;
    updateAppBgPreview();
  }
}

function renderMediaLibraryGrid() {
  const statusEl = document.getElementById('media-modal-status');
  const gridEl = document.getElementById('media-modal-grid');
  if (!statusEl || !gridEl) return;

  if (!Array.isArray(mediaGalleryItems) || mediaGalleryItems.length === 0) {
    gridEl.innerHTML = '';
    gridEl.classList.add('hidden');
    statusEl.textContent = 'Belum ada file gambar terbaca di folder Google Drive ini.';
    statusEl.classList.remove('hidden');
    return;
  }

  statusEl.classList.add('hidden');
  gridEl.classList.remove('hidden');
  gridEl.innerHTML = mediaGalleryItems.map((item, idx) => {
    const imgUrl = escAdminHtml(normalizeClientMediaUrl(item.url));
    const fname = escAdminHtml(item.filename);
    const kb = (Number(item.sizeBytes || 0) / 1024).toFixed(1);
    const usedTitle = escAdminHtml(Array.isArray(item.usedBy) ? item.usedBy.join(', ') : '');
    const statusBadge = item.isInUse
      ? `<span class="text-indigo-600 font-semibold" title="${usedTitle}">Digunakan</span>`
      : `<span class="text-emerald-600 font-semibold">Tersedia</span>`;
    const delBtn = !item.isInUse
      ? `<button type="button" onclick="event.stopPropagation(); deleteMediaLibraryItem(${idx})" title="Hapus file" class="p-1 text-rose-600 hover:bg-rose-50 rounded-lg cursor-pointer"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>`
      : '';
    return `
      <div class="group relative rounded-xl border border-slate-200 bg-slate-50/70 p-3 flex flex-col gap-2 hover:border-indigo-400 hover:shadow-md transition-all cursor-pointer" onclick="selectMediaLibraryItem(${idx})">
        <div class="h-28 rounded-lg bg-white border border-slate-200 overflow-hidden flex items-center justify-center p-1">
          <img src="${imgUrl}" alt="${fname}" class="max-h-full max-w-full object-contain group-hover:scale-105 transition-transform">
        </div>
        <div class="min-w-0 space-y-0.5">
          <span class="text-xs font-bold text-slate-900 truncate block" title="${fname}">${fname}</span>
          <div class="flex items-center justify-between text-[10px] text-slate-500">
            <span>${kb} KB</span>
            ${statusBadge}
          </div>
        </div>
        <div class="flex items-center gap-1.5 pt-1 border-t border-slate-200/80">
          <button type="button" onclick="event.stopPropagation(); selectMediaLibraryItem(${idx})" class="flex-1 px-2.5 py-1 text-[11px] font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg text-center cursor-pointer">
            Pilih
          </button>
          ${delBtn}
        </div>
      </div>
    `;
  }).join('');

  if (window.lucide && typeof window.lucide.createIcons === 'function') {
    window.lucide.createIcons();
  }
}

async function loadMediaLibraryItems() {
  const statusEl = document.getElementById('media-modal-status');
  const gridEl = document.getElementById('media-modal-grid');
  if (statusEl) {
    statusEl.textContent = 'Memuat galeri dari Google Drive...';
    statusEl.classList.remove('hidden');
  }
  if (gridEl) gridEl.classList.add('hidden');
  showMediaModalError('');
  showMediaModalNotice('');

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
      const f1 = document.getElementById('media-drive-folder-label');
      const f2 = document.getElementById('media-drive-upload-folder-label');
      const lnk = document.getElementById('media-drive-open-link');
      if (f1) f1.textContent = res.driveFolderId;
      if (f2) f2.textContent = res.driveFolderId;
      if (lnk) lnk.href = 'https://drive.google.com/drive/folders/' + encodeURIComponent(res.driveFolderId);
    }
    if (res && res.message) {
      showMediaModalNotice(res.message);
    }
    mediaGalleryItems = Array.isArray(res.items) ? res.items : [];
    renderMediaLibraryGrid();
  } catch (err) {
    if (statusEl) statusEl.classList.add('hidden');
    showMediaModalError(err.message || 'Gagal memuat folder Google Drive tersimpan.');
  }
}

function openMediaModal(target) {
  activeMediaTarget = target;
  const modal = document.getElementById('media-library-modal');
  if (modal) modal.classList.remove('hidden');
  if (window.lucide && typeof window.lucide.createIcons === 'function') {
    window.lucide.createIcons();
  }
  loadMediaLibraryItems();
}

function closeMediaModal() {
  const modal = document.getElementById('media-library-modal');
  if (modal) modal.classList.add('hidden');
  activeMediaTarget = null;
}

function selectMediaLibraryItem(idx) {
  const item = mediaGalleryItems[idx];
  if (!item) return;
  applyMediaUrlToTarget(activeMediaTarget, item.url);
  closeMediaModal();
}

async function deleteMediaLibraryItem(idx) {
  const item = mediaGalleryItems[idx];
  if (!item || (!item.fileId && !item.filename)) return;
  showMediaModalError('');
  try {
    await SKSD.post('media_delete', { fileId: item.fileId || '', filename: item.filename || '' });
    await loadMediaLibraryItems();
    SKSD.toast('File gambar berhasil dihapus dari Google Drive.', 'success');
  } catch (err) {
    showMediaModalError(err.message || 'Gagal menghapus file gambar dari Google Drive.');
  }
}

async function handleMediaModalUpload(ev) {
  const file = ev.target.files && ev.target.files[0];
  ev.target.value = '';
  if (!file) return;
  showMediaModalError('');
  try {
    const isLogo = activeMediaTarget === 'logo' || activeMediaTarget === 'websiteLogo';
    const resized = await SKSD.readAndResizeImage(file, {
      maxWidth: activeMediaTarget === 'websiteLogo' ? 256 : (isLogo ? 420 : 1600),
      maxHeight: activeMediaTarget === 'websiteLogo' ? 256 : (isLogo ? 420 : 1000),
      preserveAlpha: isLogo,
    });
    const uploaded = await SKSD.post('media_upload', {
      filename: file.name,
      dataUrl: resized,
      category: isLogo ? 'logo' : 'background',
    });
    if (uploaded && uploaded.item && uploaded.item.url) {
      applyMediaUrlToTarget(activeMediaTarget, uploaded.item.url);
    }
    closeMediaModal();
    SKSD.toast('Gambar baru berhasil diunggah ke folder Google Drive.', 'success');
  } catch (err) {
    showMediaModalError(err.message || 'Gagal mengunggah file gambar ke Google Drive.');
  }
}
</script>
