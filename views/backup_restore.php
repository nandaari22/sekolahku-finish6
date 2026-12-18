<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/trash_backup.php';

$trashItems = sksdListTrash(false);
$categories = [];
foreach ($trashItems as $ti) {
    $cat = (string)($ti['categoryLabel'] ?? '');
    if ($cat !== '' && !in_array($cat, $categories, true)) {
        $categories[] = $cat;
    }
}
sort($categories);

$totalClasses = count($state['classes'] ?? []);
$totalStudents = count($state['students'] ?? []);
$totalTeachers = count($state['homeroomTeachers'] ?? []);
$totalAttendance = count($state['absences'] ?? []) + count($state['fullAttendance'] ?? []) + count($state['truancies'] ?? []);
$totalGrades = count($state['grades'] ?? []) + count($state['stsScores'] ?? []) + count($state['semesterScores'] ?? []) + count($state['tkaScores'] ?? []);
$autoBackup = SchoolRepository::normalizeAutoBackupSettings(
    is_array($state['autoBackupSettings'] ?? null) ? $state['autoBackupSettings'] : null
);
$isDriveConnected = ($autoBackup['connectionStatus'] ?? 'disconnected') === 'connected';
$dayOptions = [
    ['key' => 'everyday', 'label' => 'Setiap Hari'],
    ['key' => 'senin', 'label' => 'Senin'],
    ['key' => 'selasa', 'label' => 'Selasa'],
    ['key' => 'rabu', 'label' => 'Rabu'],
    ['key' => 'kamis', 'label' => 'Kamis'],
    ['key' => 'jumat', 'label' => 'Jumat'],
    ['key' => 'sabtu', 'label' => 'Sabtu'],
    ['key' => 'minggu', 'label' => 'Minggu'],
];
$selectedDayKey = (string)($autoBackup['scheduleDay'] ?? 'everyday');
$selectedDayLabel = 'Setiap Hari';
foreach ($dayOptions as $dOpt) {
    if ($dOpt['key'] === $selectedDayKey) {
        $selectedDayLabel = $dOpt['label'];
        break;
    }
}
$timerH = (int)($autoBackup['timerHours'] ?? 0);
$timerM = (int)($autoBackup['timerMinutes'] ?? 30);
$timerS = (int)($autoBackup['timerSeconds'] ?? 0);
$timerDisplayStr = sprintf('%02d:%02d:%02d', $timerH, $timerM, $timerS);
$defaultDriveFolderId = SchoolRepository::DEFAULT_DRIVE_FOLDER_ID;
$defaultEvidenceFolderId = SchoolRepository::DEFAULT_EVIDENCE_FOLDER_ID;
$activeFolderIdRaw = trim((string)($autoBackup['driveFolderId'] ?? '')) ?: $defaultDriveFolderId;
$cleanFolderIdForScript = sksdExtractDriveFolderId($activeFolderIdRaw) ?: $defaultDriveFolderId;
$activeEvidenceUrl = trim((string)($autoBackup['evidenceDriveUrl'] ?? ''));
$activeEvidenceFolderRaw = trim((string)($autoBackup['evidenceDriveFolderId'] ?? '')) ?: $defaultEvidenceFolderId;
$cleanEvidenceFolderForScript = sksdExtractDriveFolderId($activeEvidenceFolderRaw) ?: $defaultEvidenceFolderId;
$isEvidenceDriveConnected = ($autoBackup['evidenceConnectionStatus'] ?? 'disconnected') === 'connected';
?>

<div class="space-y-6">
  <!-- Notice & Error Banners -->
  <div id="backup-notice-banner" class="hidden flex items-start gap-2.5 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-medium">
    <i data-lucide="check-circle-2" class="w-4 h-4 shrink-0 mt-0.5 text-emerald-600"></i>
    <span id="backup-notice-text" class="flex-1"></span>
    <button type="button" onclick="hideBackupBanners()" class="text-[11px] font-semibold opacity-70 hover:opacity-100 cursor-pointer">Tutup</button>
  </div>

  <div id="backup-error-banner" class="hidden flex items-start gap-2.5 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium">
    <i data-lucide="alert-triangle" class="w-4 h-4 shrink-0 mt-0.5 text-rose-600"></i>
    <span id="backup-error-text" class="flex-1"></span>
    <button type="button" onclick="hideBackupBanners()" class="text-[11px] font-semibold opacity-70 hover:opacity-100 cursor-pointer">Tutup</button>
  </div>

  <!-- BAGIAN 1: BACKUP & RESTORE DATABASE -->
  <div class="bg-white border border-indigo-100 rounded-2xl p-6 shadow-xs space-y-5">
    <div class="space-y-4">
      <div class="flex items-start gap-3">
        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white flex items-center justify-center shrink-0 shadow-xs">
          <i data-lucide="database-backup" class="w-5 h-5"></i>
        </div>
        <div>
          <h2 class="text-lg font-bold text-slate-900">Backup &amp; Restore Database Sekolah</h2>
          <p class="text-xs text-slate-500 mt-0.5">
            Simpan salinan cadangan seluruh data aplikasi ke berkas JSON atau pulihkan kembali kapan saja.
          </p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2.5 pt-3 border-t border-slate-100">
        <button
          type="button"
          id="btn-download-backup"
          onclick="handleDownloadBackup()"
          title="Unduh file backup (.json) langsung ke perangkat Anda di luar Google Drive"
          class="inline-flex items-center gap-2 px-4 py-2.5 text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-700 hover:to-blue-700 disabled:opacity-60 rounded-xl shadow-xs cursor-pointer"
        >
          <i data-lucide="download" class="w-4 h-4"></i>
          <span id="btn-download-backup-label">Unduh Backup Lengkap (.json)</span>
        </button>

        <button
          type="button"
          id="btn-download-sql"
          onclick="handleDownloadSql()"
          title="Unduh dump database SQL untuk MySQL / phpMyAdmin / MariaDB"
          class="inline-flex items-center gap-2 px-4 py-2.5 text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 disabled:opacity-60 rounded-xl transition-colors cursor-pointer"
        >
          <i data-lucide="download" class="w-4 h-4"></i>
          <span id="btn-download-sql-label">Unduh SQL Dump (MySQL)</span>
        </button>

        <label class="inline-flex items-center gap-2 px-4 py-2.5 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-xl cursor-pointer transition-colors">
          <i data-lucide="upload" class="w-4 h-4"></i>
          <span id="backup-file-label">Pilih File Backup (.json)</span>
          <input
            type="file"
            id="backup-file-input"
            accept=".json,application/json"
            class="hidden"
            onclick="this.value=''"
            onchange="handleBackupFileSelected(this)"
          >
        </label>
      </div>
    </div>

    <!-- Pratinjau File Backup Siap Dipulihkan -->
    <div id="backup-preview-box" role="region" aria-label="Pratinjau File Backup Siap Dipulihkan" class="hidden rounded-2xl border-2 border-amber-300 bg-amber-50/90 p-4 sm:p-5 space-y-3.5 shadow-xs">
      <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
        <div class="space-y-1 min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <span class="inline-flex items-center gap-1.5 text-xs font-bold text-amber-950 uppercase tracking-wide">
              <i data-lucide="check-circle-2" class="w-4 h-4 text-amber-600 shrink-0"></i>
              Pratinjau File Backup Siap Dipulihkan
            </span>
            <span id="backup-preview-size" class="px-2 py-0.5 rounded-md bg-white/90 border border-amber-200 text-[10px] font-mono font-semibold text-amber-900">0 B</span>
          </div>
          <div class="text-xs text-amber-900 flex flex-wrap items-center gap-x-2 gap-y-0.5" id="backup-preview-meta"></div>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
          <button
            type="button"
            onclick="cancelBackupPreview()"
            class="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-lg cursor-pointer"
          >
            Batal
          </button>
          <button
            type="button"
            id="btn-confirm-restore-backup"
            onclick="confirmRestoreBackup()"
            class="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 disabled:opacity-60 rounded-lg cursor-pointer shadow-xs"
          >
            <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
            <span id="btn-confirm-restore-label">Pulihkan Semua Data Sekarang</span>
          </button>
        </div>
      </div>
      <div id="backup-preview-details" class="text-[11px] text-amber-950 grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-2 pt-2.5 border-t border-amber-200/80"></div>
      <p class="text-[11px] text-amber-800 leading-relaxed">
        Pastikan data di atas sesuai. Menekan <strong>Pulihkan Semua Data Sekarang</strong> akan menggantikan data aktif saat ini dengan isi berkas backup.
      </p>
    </div>

    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
      <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5">
        <div class="text-[11px] font-medium text-slate-500">Data Kelas</div>
        <div class="text-base font-bold text-slate-900 mt-0.5 font-mono tabular-nums"><?= $totalClasses ?></div>
      </div>
      <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5">
        <div class="text-[11px] font-medium text-slate-500">Data Siswa</div>
        <div class="text-base font-bold text-slate-900 mt-0.5 font-mono tabular-nums"><?= $totalStudents ?></div>
      </div>
      <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5">
        <div class="text-[11px] font-medium text-slate-500">Wali Kelas</div>
        <div class="text-base font-bold text-slate-900 mt-0.5 font-mono tabular-nums"><?= $totalTeachers ?></div>
      </div>
      <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5">
        <div class="text-[11px] font-medium text-slate-500">Catatan Absensi</div>
        <div class="text-base font-bold text-slate-900 mt-0.5 font-mono tabular-nums"><?= $totalAttendance ?></div>
      </div>
      <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5">
        <div class="text-[11px] font-medium text-slate-500">Data Nilai &amp; Raport</div>
        <div class="text-base font-bold text-slate-900 mt-0.5 font-mono tabular-nums"><?= $totalGrades ?></div>
      </div>
      <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5">
        <div class="text-[11px] font-medium text-slate-500">Arsip Terhapus</div>
        <div id="kpi-trash-count" class="text-base font-bold text-amber-700 mt-0.5 font-mono tabular-nums"><?= count($trashItems) ?></div>
      </div>
    </div>

    <!-- PANEL BACKUP OTOMATIS & KIRIM KE URL DRIVE -->
    <div class="rounded-2xl border border-slate-200 bg-slate-50/50 p-5 space-y-4">
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div class="flex items-start gap-3">
          <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-sky-500 to-indigo-600 text-white flex items-center justify-center shrink-0">
            <i data-lucide="clock" class="w-4 h-4"></i>
          </div>
          <div>
            <h3 class="text-sm font-bold text-slate-900">
              Backup Otomatis Terjadwal Pilihan Hari &amp; Waktu (Setel Sendiri)
            </h3>
            <p class="text-xs text-slate-500 mt-0.5">
              Pilih hari pelaksanaan dan setel timer hitung mundur (Jam : Menit : Detik) untuk mengirim data backup otomatis langsung ke Google Drive tanpa mengunduh file ke perangkat.
            </p>
          </div>
        </div>

        <label class="inline-flex items-center gap-2.5 px-3.5 py-2 rounded-xl bg-white border border-slate-200 shadow-2xs cursor-pointer select-none self-start sm:self-auto">
          <input
            type="checkbox"
            id="auto-backup-enabled"
            <?= !empty($autoBackup['enabled']) ? 'checked' : '' ?>
            onchange="handleToggleAutoBackup(this.checked)"
            class="w-4 h-4 accent-indigo-600 rounded cursor-pointer"
          >
          <span id="auto-backup-enabled-label" class="text-xs font-semibold text-slate-800">
            <?= !empty($autoBackup['enabled']) ? 'Backup Otomatis Aktif' : 'Aktifkan Backup Otomatis' ?>
          </span>
        </label>
      </div>

      <!-- NOTIFIKASI STATUS KONEKSI: TERHUBUNG (HIJAU) / TERPUTUS HUBUNGAN (KUNING) -->
      <div
        id="drive-status-card"
        role="status"
        class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 p-4 rounded-xl border transition-colors <?= $isDriveConnected ? 'bg-emerald-50 border-emerald-300 text-emerald-900' : 'bg-yellow-50 border-yellow-300 text-yellow-950' ?>"
      >
        <div class="flex items-start gap-3">
          <div
            id="drive-status-icon-box"
            class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 <?= $isDriveConnected ? 'bg-emerald-600 text-white' : 'bg-yellow-400 text-yellow-950' ?>"
          >
            <i data-lucide="<?= $isDriveConnected ? 'wifi' : 'wifi-off' ?>" class="w-4 h-4"></i>
          </div>
          <div class="space-y-0.5">
            <div class="flex flex-wrap items-center gap-2">
              <span
                id="drive-status-badge"
                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-[11px] font-bold uppercase tracking-wide <?= $isDriveConnected ? 'bg-emerald-600 text-white' : 'bg-yellow-400 text-yellow-950' ?>"
              >
                <span id="drive-status-dot" class="w-2 h-2 rounded-full <?= $isDriveConnected ? 'bg-emerald-200 animate-pulse' : 'bg-yellow-800' ?>"></span>
                <span id="drive-status-label"><?= $isDriveConnected ? 'Terhubung' : 'Terputus Hubungan' ?></span>
              </span>
              <span
                id="auto-backup-countdown-wrap"
                class="<?= empty($autoBackup['enabled']) ? 'hidden ' : '' ?>text-[11px] font-semibold text-slate-700 font-mono tabular-nums"
              >
                Timer berikutnya (<span id="auto-backup-day-badge"><?= e($selectedDayLabel) ?></span>): <span id="auto-backup-countdown">—</span>
              </span>
            </div>
            <p id="drive-status-message" class="text-xs font-medium leading-relaxed">
              <?= e((string)($autoBackup['lastStatusMessage'] ?? 'Belum terhubung ke URL Drive.')) ?>
            </p>
          </div>
        </div>

        <div class="text-[11px] space-y-0.5 sm:text-right shrink-0 opacity-85">
          <div>
            Cek Terakhir:
            <span id="drive-last-checked" class="font-semibold">—</span>
          </div>
          <div>
            Backup Terakhir:
            <span id="drive-last-backup" class="font-semibold">—</span>
          </div>
        </div>
      </div>

      <!-- PENGATURAN PILIHAN HARI & TIMER (SETEL SENDIRI) + URL DRIVE -->
      <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 bg-white border border-slate-200 rounded-xl p-4">
        <div class="lg:col-span-6 space-y-3">
          <div class="flex items-center justify-between">
            <span class="block text-xs font-bold text-slate-700">
              Pilihan Hari &amp; Timer Backup (Setel Sendiri)
            </span>
            <span id="auto-backup-summary-chip" class="text-[11px] font-mono font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-2 py-0.5 rounded-md">
              <?= e($selectedDayLabel) ?> · <?= e($timerDisplayStr) ?>
            </span>
          </div>

          <div class="space-y-3">
            <div class="space-y-1.5">
              <label for="auto-backup-day" class="block text-[11px] font-bold text-slate-700">
                Pilih Hari Pelaksanaan
              </label>
              <select
                id="auto-backup-day"
                onchange="updateTimerSummaryChipPhp()"
                class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500"
              >
                <?php foreach ($dayOptions as $dOpt): ?>
                  <option value="<?= e($dOpt['key']) ?>" <?= $selectedDayKey === $dOpt['key'] ? 'selected' : '' ?>>
                    <?= e($dOpt['label']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="space-y-1.5">
              <span class="block text-[11px] font-bold text-slate-700">
                Setel Timer Otomatis (Jam : Menit : Detik)
              </span>
              <div class="grid grid-cols-3 gap-2.5">
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-2.5">
                  <label for="auto-backup-timer-h" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                    Jam
                  </label>
                  <input
                    id="auto-backup-timer-h"
                    type="number"
                    min="0"
                    max="99"
                    value="<?= $timerH ?>"
                    oninput="updateTimerSummaryChipPhp()"
                    class="w-full px-2.5 py-1.5 text-sm font-mono font-bold text-center text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500"
                  >
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-2.5">
                  <label for="auto-backup-timer-m" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                    Menit
                  </label>
                  <input
                    id="auto-backup-timer-m"
                    type="number"
                    min="0"
                    max="59"
                    value="<?= $timerM ?>"
                    oninput="updateTimerSummaryChipPhp()"
                    class="w-full px-2.5 py-1.5 text-sm font-mono font-bold text-center text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500"
                  >
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-2.5">
                  <label for="auto-backup-timer-s" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                    Detik
                  </label>
                  <input
                    id="auto-backup-timer-s"
                    type="number"
                    min="0"
                    max="59"
                    value="<?= $timerS ?>"
                    oninput="updateTimerSummaryChipPhp()"
                    class="w-full px-2.5 py-1.5 text-sm font-mono font-bold text-center text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500"
                  >
                </div>
              </div>
              <p class="text-[11px] text-slate-500">
                Minimal total timer 10 detik. Saat hitungan mundur habis di hari terpilih, backup langsung dijalankan dan timer otomatis mengulang.
              </p>
            </div>
          </div>

          <div class="rounded-xl border border-sky-200 bg-sky-50/70 px-3 py-2 text-[11px] text-sky-900 leading-relaxed">
            Saat <strong>Backup Otomatis Aktif</strong>, sistem hanya mengirim data backup langsung ke Google Drive tanpa mengunduh file ke perangkat. Untuk mengunduh file ke perangkat, gunakan tombol <strong>Unduh Backup Lengkap (.json)</strong> di atas.
          </div>
        </div>

        <div class="lg:col-span-6 space-y-2.5">
          <div class="space-y-1.5">
            <label for="auto-backup-drive-url" class="block text-xs font-bold text-slate-700">
              URL Drive Tujuan Pengiriman Backup (Web App Apps Script)
            </label>
            <div class="relative">
              <i data-lucide="link-2" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
              <input
                id="auto-backup-drive-url"
                type="url"
                value="<?= e((string)($autoBackup['driveUrl'] ?? '')) ?>"
                placeholder="https://script.google.com/macros/s/.../exec"
                class="w-full pl-10 pr-3.5 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500"
              >
            </div>
          </div>

          <div class="space-y-1.5">
            <label for="auto-backup-folder-id" class="block text-[11px] font-bold text-slate-700">
              URL / ID Folder Google Drive Tujuan (Opsional)
            </label>
            <input
              id="auto-backup-folder-id"
              type="text"
              value="<?= e($activeFolderIdRaw) ?>"
              oninput="syncAppsScriptPreviewPhp()"
              placeholder="Tempel link folder Drive (https://drive.google.com/drive/folders/...) atau ID folder"
              class="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500"
            >
          </div>

          <p class="text-[11px] text-slate-500 leading-relaxed">
            Tempel URL Web App Google Apps Script (<code class="px-1 bg-slate-100 rounded">.../exec</code>) pada kolom URL Drive Tujuan, dan opsional tempel tautan folder Drive Anda agar file tersimpan tepat ke folder tersebut.
          </p>

          <div class="flex flex-wrap items-center gap-2 pt-1">
            <button
              type="button"
              id="btn-save-auto-backup"
              onclick="saveAutoBackupConfig()"
              class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 rounded-xl cursor-pointer"
            >
              <i data-lucide="save" class="w-3.5 h-3.5"></i>
              <span id="btn-save-auto-backup-label">Simpan Pengaturan</span>
            </button>

            <button
              type="button"
              id="btn-check-drive"
              onclick="checkDriveConnectionPhp()"
              class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 disabled:opacity-60 rounded-xl cursor-pointer"
            >
              <i data-lucide="refresh-cw" id="icon-check-drive" class="w-3.5 h-3.5"></i>
              <span id="btn-check-drive-label">Uji Koneksi URL Drive</span>
            </button>

            <button
              type="button"
              id="btn-send-drive-now"
              onclick="runBackupAndSendNowPhp('manual')"
              title="Kirim data backup langsung ke Google Drive saja (tanpa mengunduh ke perangkat)"
              class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200 disabled:opacity-60 rounded-xl cursor-pointer"
            >
              <i data-lucide="cloud-upload" class="w-3.5 h-3.5"></i>
              <span id="btn-send-drive-now-label">Backup &amp; Kirim ke URL Drive Sekarang</span>
            </button>
          </div>
        </div>
      </div>

      <!-- PANDUAN APPS SCRIPT -->
      <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
        <button
          type="button"
          onclick="toggleDriveGuide()"
          class="w-full flex items-center justify-between px-4 py-3 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
        >
          <span>Panduan Menghubungkan URL Folder Google Drive (Google Apps Script)</span>
          <i data-lucide="chevron-down" id="drive-guide-chevron" class="w-4 h-4 text-slate-400"></i>
        </button>
        <div id="drive-guide-body" class="hidden px-4 pb-4 pt-2 border-t border-slate-100 space-y-3 text-xs text-slate-600">
          <ol class="list-decimal pl-5 space-y-1">
            <li>Buka <strong>script.google.com</strong> lalu buat proyek baru (atau buka proyek yang sudah ada) dan tempel skrip terbaru di bawah ini. Skrip sudah otomatis mengisi ID Folder Drive <code class="px-1 py-0.5 bg-slate-100 rounded text-slate-800"><?= e($defaultDriveFolderId) ?></code>.</li>
            <li>Pastikan kolom <strong>URL / ID Folder Google Drive Tujuan</strong> di atas berisi ID atau link folder Drive Anda agar setiap backup tersimpan langsung ke folder tersebut.</li>
            <li>Jika membuat deployment baru, klik <strong>Deploy &rarr; New deployment &rarr; Web app</strong> (<em>Execute as</em>: <strong>Me</strong>, <em>Who has access</em>: <strong>Anyone</strong>). <strong>Penting saat memperbarui skrip lama:</strong> setelah menyimpan kode, klik <strong>Deploy &rarr; Manage deployments &rarr; ikon Edit (pensil) &rarr; Version: New version &rarr; Deploy</strong> agar URL <code class="px-1 bg-slate-100 rounded">/exec</code> menjalankan skrip terbaru.</li>
            <li>Salin URL Web App (<code class="px-1 py-0.5 bg-slate-100 rounded">https://script.google.com/macros/s/.../exec</code>), tempel di kolom <strong>URL Drive Tujuan</strong>, lalu klik <strong>Uji Koneksi URL Drive</strong>.</li>
          </ol>
          <div class="relative">
            <button
              type="button"
              id="btn-copy-apps-script"
              onclick="copyAppsScriptPhp()"
              class="absolute right-2.5 top-2.5 inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold bg-white/90 hover:bg-white text-slate-700 border border-slate-300 rounded-lg cursor-pointer"
            >
              Salin Skrip
            </button>
            <pre class="p-3.5 rounded-xl bg-slate-900 text-slate-100 text-[11px] overflow-x-auto leading-relaxed"><code id="apps-script-code-block">function extractFolderId_(raw) {
  if (!raw) return '';
  var s = String(raw).trim();
  if (!s || s === 'TEMPEL_ID_FOLDER_GOOGLE_DRIVE_ANDA') return '';
  var m = s.match(/\/folders\/([a-zA-Z0-9_-]+)/);
  if (m &amp;&amp; m[1]) return m[1];
  return s;
}

function getTargetFolder_(overrideFolder) {
  var defaultId = '<?= e($cleanFolderIdForScript) ?>';
  var id = extractFolderId_(overrideFolder) || extractFolderId_(defaultId);
  if (id) {
    return DriveApp.getFolderById(id);
  }
  return DriveApp.getRootFolder();
}

function jsonOut_(obj) {
  return ContentService
    .createTextOutput(JSON.stringify(obj))
    .setMimeType(ContentService.MimeType.JSON);
}

function doGet(e) {
  try {
    var folderIdParam = e &amp;&amp; e.parameter ? e.parameter.folderId : '';
    var folder = getTargetFolder_(folderIdParam);
    return jsonOut_({
      ok: true,
      status: 'Terhubung',
      supportsBase64: true,
      folderId: folder.getId(),
      folderName: folder.getName()
    });
  } catch (err) {
    return jsonOut_({
      ok: false,
      error: err &amp;&amp; err.message ? err.message : String(err)
    });
  }
}

function doPost(e) {
  try {
    var rawBody = (e &amp;&amp; e.postData &amp;&amp; e.postData.contents) ? e.postData.contents : '{}';
    var data = JSON.parse(rawBody);
    var folder = getTargetFolder_(data.folderId || '');
    var fileName = data.filename || ('backup-ruangkelas-' + Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyyy-MM-dd_HH-mm-ss') + '.json');
    var mimeType = data.mimeType || 'application/json';
    var blob;
    if (data.encoding === 'base64' &amp;&amp; data.base64Data) {
      var decodedBytes = Utilities.base64Decode(String(data.base64Data));
      blob = Utilities.newBlob(decodedBytes, mimeType, fileName);
    } else {
      var content = typeof data.payload === 'object'
        ? JSON.stringify(data.payload, null, 2)
        : String(data.payload || rawBody);
      blob = Utilities.newBlob(content, mimeType, fileName);
    }
    var file = folder.createFile(blob);
    return jsonOut_({
      ok: true,
      encoding: data.encoding === 'base64' ? 'base64' : 'text',
      fileId: file.getId(),
      fileName: file.getName(),
      mimeType: file.getMimeType(),
      folderId: folder.getId(),
      folderName: folder.getName(),
      fileUrl: file.getUrl()
    });
  } catch (err) {
    return jsonOut_({
      ok: false,
      error: err &amp;&amp; err.message ? err.message : String(err)
    });
  }
}</code></pre>
          </div>
        </div>
      </div>
    </div>

    <!-- PANEL INTEGRASI GOOGLE DRIVE - BUKTI TINDAK LANJUT KEDISIPLINAN -->
    <div class="rounded-2xl border border-amber-200/80 bg-amber-50/40 p-5 space-y-4">
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div class="flex items-start gap-3">
          <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-amber-500 to-orange-600 text-white flex items-center justify-center shrink-0">
            <i data-lucide="file-check-2" class="w-4 h-4"></i>
          </div>
          <div>
            <h3 class="text-sm font-bold text-slate-900">
              Integrasi Google Drive — Bukti Dokumen &amp; Foto Tindak Lanjut Kedisiplinan
            </h3>
            <p class="text-xs text-slate-600 mt-0.5">
              Menyimpan unggahan bukti dokumen atau foto pembinaan pada menu Kedisiplinan — Tindak Lanjut langsung ke folder Google Drive sekolah.
            </p>
          </div>
        </div>
        <a
          id="evidence-drive-open-folder"
          href="https://drive.google.com/drive/folders/<?= e(rawurlencode($cleanEvidenceFolderForScript)) ?>"
          target="_blank"
          rel="noopener noreferrer"
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-amber-200 text-xs font-semibold text-amber-800 hover:bg-amber-50 shrink-0 self-start sm:self-auto"
        >
          <i data-lucide="folder-open" class="w-3.5 h-3.5"></i>
          Buka Folder Drive Bukti
        </a>
      </div>

      <div
        id="evidence-drive-status-card"
        role="status"
        class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 p-4 rounded-xl border transition-colors <?= $isEvidenceDriveConnected ? 'bg-emerald-50 border-emerald-300 text-emerald-900' : 'bg-yellow-50 border-yellow-300 text-yellow-950' ?>"
      >
        <div class="flex items-start gap-3">
          <div
            id="evidence-drive-status-icon-box"
            class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 <?= $isEvidenceDriveConnected ? 'bg-emerald-600 text-white' : 'bg-yellow-400 text-yellow-950' ?>"
          >
            <i data-lucide="<?= $isEvidenceDriveConnected ? 'wifi' : 'wifi-off' ?>" class="w-4 h-4"></i>
          </div>
          <div class="space-y-0.5">
            <span
              id="evidence-drive-status-badge"
              class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-[11px] font-bold uppercase tracking-wide <?= $isEvidenceDriveConnected ? 'bg-emerald-600 text-white' : 'bg-yellow-400 text-yellow-950' ?>"
            >
              <span id="evidence-drive-status-dot" class="w-2 h-2 rounded-full <?= $isEvidenceDriveConnected ? 'bg-emerald-200 animate-pulse' : 'bg-yellow-800' ?>"></span>
              <span id="evidence-drive-status-label"><?= $isEvidenceDriveConnected ? 'Terhubung' : 'Terputus Hubungan' ?></span>
            </span>
            <p id="evidence-drive-status-message" class="text-xs font-medium leading-relaxed">
              <?= e((string)($autoBackup['evidenceLastStatusMessage'] ?? 'Belum diuji koneksi ke folder Drive bukti kedisiplinan.')) ?>
            </p>
          </div>
        </div>
        <div class="text-[11px] sm:text-right shrink-0 opacity-85">
          <div>
            Cek Terakhir:
            <span id="evidence-drive-last-checked" class="font-semibold">—</span>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 bg-white border border-amber-200/70 rounded-xl p-4">
        <div class="lg:col-span-6 space-y-1.5">
          <label for="evidence-drive-url" class="block text-xs font-bold text-slate-700">
            URL Web App Apps Script — Bukti Kedisiplinan (Opsional jika sama dengan Backup)
          </label>
          <div class="relative">
            <i data-lucide="link-2" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
            <input
              id="evidence-drive-url"
              type="url"
              value="<?= e($activeEvidenceUrl) ?>"
              placeholder="Kosongkan untuk memakai URL Drive Backup di atas, atau tempel .../exec"
              class="w-full pl-10 pr-3.5 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-amber-500/30 focus:border-amber-500"
            >
          </div>
          <p class="text-[11px] text-slate-500 leading-relaxed">
            Jika dikosongkan, sistem otomatis memakai <strong>URL Drive Tujuan Backup</strong> di atas. Gunakan skrip Apps Script terbaru agar mendukung upload foto/dokumen.
          </p>
        </div>

        <div class="lg:col-span-6 space-y-2.5">
          <div class="space-y-1.5">
            <label for="evidence-drive-folder-id" class="block text-xs font-bold text-slate-700">
              ID / URL Folder Google Drive Bukti Kedisiplinan
            </label>
            <input
              id="evidence-drive-folder-id"
              type="text"
              value="<?= e($activeEvidenceFolderRaw) ?>"
              oninput="syncEvidenceAppsScriptPreviewPhp()"
              placeholder="<?= e($defaultEvidenceFolderId) ?>"
              class="w-full px-3.5 py-2 text-xs font-mono bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-amber-500/30 focus:border-amber-500"
            >
          </div>

          <div class="flex flex-wrap items-center gap-2 pt-0.5">
            <button
              type="button"
              id="btn-save-evidence-drive"
              onclick="saveEvidenceDriveConfigPhp()"
              class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 disabled:opacity-60 rounded-xl cursor-pointer"
            >
              <i data-lucide="save" class="w-3.5 h-3.5"></i>
              <span id="btn-save-evidence-drive-label">Simpan Pengaturan Drive Bukti</span>
            </button>

            <button
              type="button"
              id="btn-check-evidence-drive"
              onclick="checkEvidenceDriveConnectionPhp()"
              class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 disabled:opacity-60 rounded-xl cursor-pointer"
            >
              <i data-lucide="refresh-cw" id="icon-check-evidence-drive" class="w-3.5 h-3.5"></i>
              <span id="btn-check-evidence-drive-label">Uji Koneksi Drive Bukti</span>
            </button>
          </div>
        </div>
      </div>

      <div class="bg-white border border-amber-200/70 rounded-xl overflow-hidden">
        <button
          type="button"
          onclick="toggleEvidenceDriveGuide()"
          class="w-full flex items-center justify-between px-4 py-3 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
        >
          <span>Panduan &amp; Skrip Google Apps Script Khusus Folder Bukti (ID: <code id="evidence-folder-badge-id" class="px-1 bg-amber-50 text-amber-800 rounded"><?= e($activeEvidenceFolderRaw) ?></code>)</span>
          <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400"></i>
        </button>
        <div id="evidence-drive-guide-body" class="hidden px-4 pb-4 pt-2 border-t border-slate-100 space-y-3 text-xs text-slate-600">
          <p>
            Jika Anda sudah memasang skrip terbaru di atas, cukup pastikan deployment sudah memakai <strong>New version</strong>. Jika ingin menggunakan proyek Apps Script terpisah untuk folder bukti <code class="px-1 py-0.5 bg-slate-100 rounded text-slate-800"><?= e($defaultEvidenceFolderId) ?></code>, salin skrip di bawah ini ke <strong>script.google.com</strong> lalu deploy sebagai Web App (<em>Execute as</em>: <strong>Me</strong>, <em>Who has access</em>: <strong>Anyone</strong>).
          </p>
          <div class="relative">
            <button
              type="button"
              id="btn-copy-evidence-apps-script"
              onclick="copyEvidenceAppsScriptPhp()"
              class="absolute right-2.5 top-2.5 inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold bg-white/90 hover:bg-white text-slate-700 border border-slate-300 rounded-lg cursor-pointer"
            >
              Salin Skrip
            </button>
            <pre class="p-3.5 rounded-xl bg-slate-900 text-slate-100 text-[11px] overflow-x-auto leading-relaxed"><code id="evidence-apps-script-code-block"></code></pre>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- BAGIAN 2: ARSIP DATA TERHAPUS (RECYCLE BIN) -->
  <div class="bg-white border border-emerald-100 rounded-2xl p-6 shadow-xs space-y-5">
    <div class="space-y-4">
      <div class="flex items-start gap-3">
        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center shrink-0 shadow-xs">
          <i data-lucide="archive-restore" class="w-5 h-5"></i>
        </div>
        <div>
          <h2 class="text-lg font-bold text-slate-900">Arsip Data Terhapus (Recycle Bin)</h2>
          <p class="text-xs text-slate-500 mt-0.5">
            Setiap data yang terhapus di dalam aplikasi otomatis disimpan di sini agar dapat di-restore ulang jika tidak sengaja terhapus.
          </p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-slate-100">
        <button
          type="button"
          id="btn-reload-trash"
          onclick="reloadTrashList()"
          class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl cursor-pointer"
        >
          <i data-lucide="refresh-cw" id="reload-trash-icon" class="w-3.5 h-3.5"></i>
          Muat Ulang
        </button>

        <div id="clear-trash-actions" class="<?= count($trashItems) === 0 ? 'hidden' : '' ?>">
          <button
            type="button"
            id="btn-clear-trash-ask"
            onclick="toggleClearTrashConfirm(true)"
            class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-xl cursor-pointer"
          >
            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
            Kosongkan Arsip
          </button>
          <div id="clear-trash-confirm" class="hidden inline-flex items-center gap-1.5 bg-rose-50 border border-rose-200 rounded-xl px-2.5 py-1.5">
            <span class="text-[11px] font-semibold text-rose-700">Hapus permanen semua?</span>
            <button
              type="button"
              id="btn-clear-trash-yes"
              onclick="clearAllTrash()"
              class="px-2.5 py-1 text-[11px] font-bold text-white bg-rose-600 hover:bg-rose-700 rounded-lg cursor-pointer"
            >
              Ya, Kosongkan
            </button>
            <button
              type="button"
              onclick="toggleClearTrashConfirm(false)"
              class="px-2 py-1 text-[11px] font-semibold text-slate-600 hover:text-slate-900 cursor-pointer"
            >
              Batal
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Filter & Pencarian -->
    <div class="flex flex-col sm:flex-row gap-3">
      <div class="relative flex-1">
        <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
        <input
          type="text"
          id="trash-search"
          oninput="renderTrashTable()"
          placeholder="Cari nama data, detail, atau pelaku penghapusan..."
          class="w-full pl-10 pr-3.5 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500"
        >
      </div>
      <select
        id="trash-category-filter"
        onchange="renderTrashTable()"
        class="px-3.5 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500 font-medium text-slate-700"
      >
        <option value="ALL">Semua Kategori (<?= count($trashItems) ?>)</option>
        <?php foreach ($categories as $cat): ?>
          <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Daftar Arsip Data Terhapus -->
    <div id="trash-empty-state" class="<?= count($trashItems) > 0 ? 'hidden ' : '' ?>py-12 text-center border border-dashed border-slate-200 rounded-xl bg-slate-50/50 space-y-2">
      <i data-lucide="history" class="w-8 h-8 text-slate-300 mx-auto"></i>
      <div id="trash-empty-title" class="text-sm font-semibold text-slate-700">
        Belum ada data terhapus di dalam arsip
      </div>
      <p class="text-xs text-slate-500 max-w-md mx-auto">
        Jika ada data siswa, kelas, absensi, materi, pelanggaran, atau akun yang dihapus, arsipnya akan otomatis muncul di sini untuk dipulihkan.
      </p>
    </div>

    <div id="trash-table-wrap" class="<?= count($trashItems) === 0 ? 'hidden ' : '' ?>overflow-x-auto border border-slate-200 rounded-xl">
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold text-slate-700">
            <th class="py-3 px-4">Waktu Dihapus</th>
            <th class="py-3 px-4">Kategori</th>
            <th class="py-3 px-4">Data &amp; Keterangan</th>
            <th class="py-3 px-4">Dihapus Oleh</th>
            <th class="py-3 px-4 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody id="trash-tbody" class="divide-y divide-slate-100"></tbody>
      </table>
    </div>
  </div>
</div>

<script>
const DEFAULT_DRIVE_FOLDER_ID_PHP = <?= json_encode($defaultDriveFolderId, JSON_UNESCAPED_SLASHES) ?>;
const DEFAULT_EVIDENCE_FOLDER_ID_PHP = <?= json_encode($defaultEvidenceFolderId, JSON_UNESCAPED_SLASHES) ?>;
const BACKUP_INITIAL_TRASH = <?= json_encode(array_values($trashItems), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
const BACKUP_INITIAL_AUTO = <?= json_encode($autoBackup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
let trashItemsState = Array.isArray(BACKUP_INITIAL_TRASH) ? BACKUP_INITIAL_TRASH : [];
let autoBackupState = BACKUP_INITIAL_AUTO || { enabled: false, scheduleDay: 'everyday', timerHours: 0, timerMinutes: 30, timerSeconds: 0, autoDownloadFile: false, driveUrl: '', driveFolderId: DEFAULT_DRIVE_FOLDER_ID_PHP, connectionStatus: 'disconnected', lastStatusMessage: 'Belum terhubung ke URL Drive.', evidenceDriveUrl: '', evidenceDriveFolderId: DEFAULT_EVIDENCE_FOLDER_ID_PHP, evidenceConnectionStatus: 'disconnected', evidenceLastStatusMessage: 'Belum diuji koneksi ke folder Drive bukti kedisiplinan.' };
let autoBackupRunningPhp = false;
let pendingBackupPayload = null;
let pendingBackupFileName = '';
let confirmDeleteItemId = null;

function escBackup(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function formatDateTimeIndoClient(iso) {
  if (!iso) return '—';
  const normalized = String(iso).includes(' ') && !String(iso).includes('T')
    ? String(iso).replace(' ', 'T')
    : String(iso);
  const d = new Date(normalized);
  if (Number.isNaN(d.getTime())) return String(iso);
  return d.toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

function hideBackupBanners() {
  document.getElementById('backup-notice-banner')?.classList.add('hidden');
  document.getElementById('backup-error-banner')?.classList.add('hidden');
}

function showBackupNotice(msg) {
  const nb = document.getElementById('backup-notice-banner');
  const nt = document.getElementById('backup-notice-text');
  const eb = document.getElementById('backup-error-banner');
  if (eb) eb.classList.add('hidden');
  if (nb && nt) {
    nt.textContent = msg;
    nb.classList.remove('hidden');
  }
  SKSD.toast(msg, 'success');
}

function showBackupError(msg) {
  const nb = document.getElementById('backup-notice-banner');
  const eb = document.getElementById('backup-error-banner');
  const et = document.getElementById('backup-error-text');
  if (nb) nb.classList.add('hidden');
  if (eb && et) {
    et.textContent = msg;
    eb.classList.remove('hidden');
  }
  SKSD.toast(msg, 'error');
}

function syncCategoryFilterOptions() {
  const sel = document.getElementById('trash-category-filter');
  if (!sel) return;
  const current = sel.value || 'ALL';
  const set = new Set();
  trashItemsState.forEach((item) => {
    if (item && item.categoryLabel) set.add(item.categoryLabel);
  });
  const cats = Array.from(set).sort((a, b) => a.localeCompare(b, 'id'));
  sel.innerHTML = `<option value="ALL">Semua Kategori (${trashItemsState.length})</option>` +
    cats.map((c) => `<option value="${escBackup(c)}">${escBackup(c)}</option>`).join('');
  sel.value = (current === 'ALL' || cats.includes(current)) ? current : 'ALL';
}

function renderTrashTable() {
  const kpiEl = document.getElementById('kpi-trash-count');
  if (kpiEl) kpiEl.textContent = String(trashItemsState.length);

  const clearWrap = document.getElementById('clear-trash-actions');
  if (clearWrap) clearWrap.classList.toggle('hidden', trashItemsState.length === 0);

  const q = (document.getElementById('trash-search')?.value || '').trim().toLowerCase();
  const cat = document.getElementById('trash-category-filter')?.value || 'ALL';

  const filtered = trashItemsState.filter((item) => {
    if (cat !== 'ALL' && item.categoryLabel !== cat) return false;
    if (!q) return true;
    return (
      String(item.title || '').toLowerCase().includes(q) ||
      String(item.detail || '').toLowerCase().includes(q) ||
      String(item.categoryLabel || '').toLowerCase().includes(q) ||
      String(item.deletedBy || '').toLowerCase().includes(q)
    );
  });

  const emptyState = document.getElementById('trash-empty-state');
  const emptyTitle = document.getElementById('trash-empty-title');
  const tableWrap = document.getElementById('trash-table-wrap');
  const tbody = document.getElementById('trash-tbody');

  if (!tbody || !emptyState || !tableWrap) return;

  if (filtered.length === 0) {
    tableWrap.classList.add('hidden');
    emptyState.classList.remove('hidden');
    if (emptyTitle) {
      emptyTitle.textContent = trashItemsState.length === 0
        ? 'Belum ada data terhapus di dalam arsip'
        : 'Tidak ada arsip yang cocok dengan filter pencarian';
    }
    tbody.innerHTML = '';
    if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons();
    return;
  }

  emptyState.classList.add('hidden');
  tableWrap.classList.remove('hidden');

  tbody.innerHTML = filtered.map((item) => {
    const idAttr = escBackup(item.id);
    const isConf = confirmDeleteItemId === item.id;
    const itemCount = Number(item.itemCount || 1);
    return `
      <tr class="hover:bg-emerald-50/25">
        <td class="py-3 px-4 text-xs text-slate-600 whitespace-nowrap">${escBackup(formatDateTimeIndoClient(item.deletedAt))}</td>
        <td class="py-3 px-4 whitespace-nowrap">
          <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg text-[11px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
            ${escBackup(item.categoryLabel)}
          </span>
        </td>
        <td class="py-3 px-4">
          <div class="font-semibold text-slate-900 text-xs flex items-center gap-2">
            <span>${escBackup(item.title)}</span>
            ${itemCount > 1 ? `<span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">${itemCount} item</span>` : ''}
          </div>
          ${item.detail ? `<div class="text-[11px] text-slate-500 mt-0.5">${escBackup(item.detail)}</div>` : ''}
        </td>
        <td class="py-3 px-4 text-xs text-slate-600 whitespace-nowrap">${escBackup(item.deletedBy || 'Admin')}</td>
        <td class="py-3 px-4 text-right whitespace-nowrap">
          <div class="inline-flex items-center gap-1.5">
            <button
              type="button"
              onclick="restoreTrashItem('${idAttr}', this)"
              class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 rounded-lg cursor-pointer"
            >
              <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
              Pulihkan
            </button>
            ${isConf ? `
              <span class="inline-flex items-center gap-1 ml-1">
                <button type="button" onclick="deleteTrashItem('${idAttr}', this)" class="px-2.5 py-1.5 text-[11px] font-bold text-white bg-rose-600 hover:bg-rose-700 rounded-lg cursor-pointer">Hapus</button>
                <button type="button" onclick="setConfirmDeleteItem(null)" class="px-2 py-1.5 text-[11px] font-semibold text-slate-600 hover:text-slate-900 cursor-pointer">Batal</button>
              </span>
            ` : `
              <button
                type="button"
                onclick="setConfirmDeleteItem('${idAttr}')"
                title="Hapus permanen dari arsip"
                class="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg cursor-pointer"
              >
                <i data-lucide="trash-2" class="w-4 h-4"></i>
              </button>
            `}
          </div>
        </td>
      </tr>
    `;
  }).join('');

  if (window.lucide && typeof window.lucide.createIcons === 'function') {
    window.lucide.createIcons();
  }
}

function setConfirmDeleteItem(id) {
  confirmDeleteItemId = id;
  renderTrashTable();
}

async function reloadTrashList(silent = false) {
  const icon = document.getElementById('reload-trash-icon');
  if (icon) icon.classList.add('animate-spin');
  try {
    const res = await SKSD.get('trash_list');
    trashItemsState = Array.isArray(res.items) ? res.items : [];
    confirmDeleteItemId = null;
    syncCategoryFilterOptions();
    renderTrashTable();
    if (!silent) {
      SKSD.toast('Daftar arsip data terhapus berhasil diperbarui.', 'info');
    }
  } catch (err) {
    showBackupError(err.message || 'Gagal memuat arsip data terhapus.');
  } finally {
    if (icon) icon.classList.remove('animate-spin');
  }
}

async function handleDownloadBackup() {
  const btn = document.getElementById('btn-download-backup');
  const lbl = document.getElementById('btn-download-backup-label');
  hideBackupBanners();
  if (btn) btn.disabled = true;
  if (lbl) lbl.textContent = 'Menyiapkan Backup...';
  try {
    const payload = await SKSD.post('backup_export', {});
    const jsonText = JSON.stringify(payload, null, 2);
    const blob = new Blob([jsonText], { type: 'application/json;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const fileName = `backup-ruangkelas-${formatBackupTimestampPhp()}.json`;
    const a = document.createElement('a');
    a.href = url;
    a.download = fileName;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    showBackupNotice(`File backup lengkap "${fileName}" berhasil diunduh ke perangkat Anda (di luar Google Drive).`);
  } catch (err) {
    showBackupError(err.message || 'Gagal mengunduh file backup.');
  } finally {
    if (btn) btn.disabled = false;
    if (lbl) lbl.textContent = 'Unduh Backup Lengkap (.json)';
  }
}

async function handleDownloadSql() {
  const btn = document.getElementById('btn-download-sql');
  const lbl = document.getElementById('btn-download-sql-label');
  hideBackupBanners();
  if (btn) btn.disabled = true;
  if (lbl) lbl.textContent = 'Menyiapkan SQL...';
  try {
    const res = await SKSD.get('database_sql');
    if (!res || !res.sql) {
      throw new Error('Berkas SQL database tidak tersedia.');
    }
    const blob = new Blob([String(res.sql)], { type: 'application/sql;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const fileName = `sistem_kelas_sekolah_digital-${formatBackupTimestampPhp()}.sql`;
    const a = document.createElement('a');
    a.href = url;
    a.download = fileName;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    showBackupNotice(`Berkas skema SQL "${fileName}" berhasil diunduh ke perangkat Anda.`);
  } catch (err) {
    showBackupError(err.message || 'Gagal mengunduh SQL dump database.');
  } finally {
    if (btn) btn.disabled = false;
    if (lbl) lbl.textContent = 'Unduh SQL Dump (MySQL)';
  }
}

function formatFileSizeBytesPhp(bytes) {
  const num = Number(bytes || 0);
  if (!Number.isFinite(num) || num <= 0) return '0 B';
  if (num < 1024) return num + ' B';
  if (num < 1024 * 1024) return (num / 1024).toFixed(1) + ' KB';
  return (num / (1024 * 1024)).toFixed(2) + ' MB';
}

function handleBackupFileSelected(input) {
  const file = input.files && input.files[0];
  if (!file) return;
  hideBackupBanners();
  const reader = new FileReader();
  reader.onerror = () => {
    cancelBackupPreview();
    showBackupError('Gagal membaca berkas dari perangkat Anda. Silakan pilih ulang file backup (.json).');
  };
  reader.onload = () => {
    try {
      const rawText = String(reader.result || '');
      const cleanedText = rawText.replace(/^\uFEFF/, '').trim();
      if (!cleanedText) {
        throw new Error('File backup kosong dan tidak berisi data JSON.');
      }
      if (/^(--\s*Sistem|CREATE\s+TABLE|DROP\s+TABLE|INSERT\s+INTO|SET\s+SQL_MODE)/i.test(cleanedText)) {
        throw new Error('Berkas yang dipilih adalah file SQL (.sql). Untuk memulihkan di menu ini, silakan pilih file backup berformat JSON (.json).');
      }

      let parsedUnknown;
      try {
        parsedUnknown = JSON.parse(cleanedText);
      } catch {
        throw new Error('Isi berkas bukan format JSON yang valid. Pastikan Anda memilih file backup (.json) RuangKelas.');
      }
      if (!parsedUnknown || typeof parsedUnknown !== 'object' || Array.isArray(parsedUnknown)) {
        throw new Error('Struktur berkas tidak dikenali sebagai file backup RuangKelas yang valid.');
      }

      let rootObj = parsedUnknown;
      if (!rootObj.state && !Array.isArray(rootObj.users)) {
        if (rootObj.payload && typeof rootObj.payload === 'object' && !Array.isArray(rootObj.payload)) {
          rootObj = rootObj.payload;
        } else if (rootObj.data && typeof rootObj.data === 'object' && !Array.isArray(rootObj.data)) {
          rootObj = rootObj.data;
        }
      }

      let rawStateCandidate = rootObj.state !== undefined ? rootObj.state : rootObj;
      if (typeof rawStateCandidate === 'string') {
        try {
          rawStateCandidate = JSON.parse(rawStateCandidate);
        } catch {
          throw new Error('Data "state" di dalam berkas backup rusak dan tidak dapat dibaca.');
        }
      }
      if (!rawStateCandidate || typeof rawStateCandidate !== 'object' || Array.isArray(rawStateCandidate)) {
        throw new Error('Struktur berkas tidak dikenali sebagai file backup RuangKelas yang valid.');
      }

      const st = rawStateCandidate;
      if (!Array.isArray(st.users)) {
        throw new Error('Struktur berkas backup tidak lengkap (daftar akun pengguna tidak ditemukan).');
      }
      if (!st.users.some((u) => u && typeof u === 'object' && u.role === 'admin' && String(u.username || '').trim() !== '')) {
        throw new Error('File backup tidak memiliki akun Administrator yang valid.');
      }
      if (!Array.isArray(st.classes) && !Array.isArray(st.students)) {
        throw new Error('Struktur berkas tidak dikenali sebagai file backup RuangKelas yang valid (data kelas/siswa tidak ditemukan).');
      }

      const safeState = Object.assign({}, st, {
        users: st.users,
        classes: Array.isArray(st.classes) ? st.classes : [],
        students: Array.isArray(st.students) ? st.students : [],
        homeroomTeachers: Array.isArray(st.homeroomTeachers) ? st.homeroomTeachers : [],
        subjectItems: Array.isArray(st.subjectItems) ? st.subjectItems : [],
        absences: Array.isArray(st.absences) ? st.absences : [],
        fullAttendance: Array.isArray(st.fullAttendance) ? st.fullAttendance : [],
        truancies: Array.isArray(st.truancies) ? st.truancies : [],
        grades: Array.isArray(st.grades) ? st.grades : [],
        stsScores: Array.isArray(st.stsScores) ? st.stsScores : [],
        semesterScores: Array.isArray(st.semesterScores) ? st.semesterScores : [],
        tkaScores: Array.isArray(st.tkaScores) ? st.tkaScores : [],
      });

      const rawSnapshots = (rootObj.academicYearSnapshots && typeof rootObj.academicYearSnapshots === 'object' && !Array.isArray(rootObj.academicYearSnapshots))
        ? rootObj.academicYearSnapshots
        : undefined;

      pendingBackupPayload = {
        format: 'sksd-backup-v1',
        appName: (typeof rootObj.appName === 'string' && rootObj.appName.trim()) || (safeState.loginSettings && safeState.loginSettings.appName) || 'RuangKelas Digital',
        exportedAt: (typeof rootObj.exportedAt === 'string' && rootObj.exportedAt.trim()) || new Date(file.lastModified || Date.now()).toISOString(),
        state: safeState,
        trash: Array.isArray(rootObj.trash) ? rootObj.trash : undefined,
        academicYearSnapshots: rawSnapshots,
      };
      pendingBackupFileName = file.name;
      const lbl = document.getElementById('backup-file-label');
      if (lbl) lbl.textContent = 'File dipilih: ' + file.name;

      const sizeEl = document.getElementById('backup-preview-size');
      if (sizeEl) sizeEl.textContent = formatFileSizeBytesPhp(file.size || rawText.length);

      const backupPeriod = [safeState.activeAcademicYear, safeState.activeSemester].filter(Boolean).join(' · ');
      const meta = document.getElementById('backup-preview-meta');
      if (meta) {
        meta.innerHTML =
          '<span>Berkas: <span class="font-semibold break-all">' + escBackup(pendingBackupFileName) + '</span></span>' +
          '<span class="text-amber-400">·</span>' +
          '<span>Diekspor: <span class="font-semibold">' + escBackup(formatDateTimeIndoClient(pendingBackupPayload.exportedAt)) + '</span></span>' +
          (backupPeriod ? '<span class="text-amber-400">·</span><span>Periode: <span class="font-semibold">' + escBackup(backupPeriod) + '</span></span>' : '');
      }

      const details = document.getElementById('backup-preview-details');
      if (details) {
        const absencesCount = safeState.absences.length + safeState.fullAttendance.length + safeState.truancies.length;
        const gradesCount = safeState.grades.length + safeState.stsScores.length + safeState.semesterScores.length + safeState.tkaScores.length;
        const snapshotsCount = rawSnapshots ? Object.keys(rawSnapshots).length : 0;
        const trashCount = Array.isArray(pendingBackupPayload.trash) ? pendingBackupPayload.trash.length : 0;
        const cards = [
          ['Kelas', String(safeState.classes.length)],
          ['Siswa', String(safeState.students.length)],
          ['Wali &amp; Mapel', safeState.homeroomTeachers.length + ' / ' + safeState.subjectItems.length],
          ['Akun', String(safeState.users.length)],
          ['Absensi', String(absencesCount)],
          ['Total Nilai', String(gradesCount)],
          ['Snapshot Thn', String(snapshotsCount)],
          ['Arsip Hapus', String(trashCount)],
        ];
        details.innerHTML = cards.map((c) => (
          '<div class="bg-white/75 rounded-lg px-2.5 py-1.5 border border-amber-200/60">' +
            '<div class="text-[10px] text-amber-700">' + c[0] + '</div>' +
            '<div class="font-bold font-mono">' + escBackup(c[1]) + '</div>' +
          '</div>'
        )).join('');
      }

      const box = document.getElementById('backup-preview-box');
      if (box) {
        box.classList.remove('hidden');
        if (window.lucide && typeof window.lucide.createIcons === 'function') {
          window.lucide.createIcons();
        }
        setTimeout(() => {
          box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }, 60);
      }
    } catch (err) {
      cancelBackupPreview();
      showBackupError(err.message || 'Gagal membaca file backup JSON.');
    }
  };
  reader.readAsText(file);
}

function cancelBackupPreview() {
  pendingBackupPayload = null;
  pendingBackupFileName = '';
  document.getElementById('backup-preview-box')?.classList.add('hidden');
  const input = document.getElementById('backup-file-input');
  if (input) input.value = '';
  const lbl = document.getElementById('backup-file-label');
  if (lbl) lbl.textContent = 'Pilih File Backup (.json)';
}

async function confirmRestoreBackup() {
  if (!pendingBackupPayload) return;
  const btn = document.getElementById('btn-confirm-restore-backup');
  const lbl = document.getElementById('btn-confirm-restore-label');
  if (btn) btn.disabled = true;
  if (lbl) lbl.textContent = 'Memulihkan...';
  try {
    await SKSD.post('backup_restore', pendingBackupPayload);
    showBackupNotice('Data aplikasi berhasil dipulihkan dari berkas backup.');
    setTimeout(() => SKSD.reloadWithMenu('backup-restore'), 850);
  } catch (err) {
    showBackupError(err.message || 'Gagal memulihkan data backup.');
    if (btn) btn.disabled = false;
    if (lbl) lbl.textContent = 'Pulihkan Semua Data Sekarang';
  }
}

async function restoreTrashItem(id, btn) {
  if (btn) {
    btn.disabled = true;
    btn.textContent = 'Memulihkan...';
  }
  try {
    const res = await SKSD.post('trash_restore', { id });
    showBackupNotice(`Data "${res.restoredTitle || 'Arsip'}" berhasil dipulihkan ke aplikasi.`);
    await reloadTrashList(true);
    setTimeout(() => SKSD.reloadWithMenu('backup-restore'), 700);
  } catch (err) {
    showBackupError(err.message || 'Gagal memulihkan data terhapus.');
    if (btn) {
      btn.disabled = false;
      btn.innerHTML = '<i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i> Pulihkan';
      if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons();
    }
  }
}

async function deleteTrashItem(id, btn) {
  if (btn) {
    btn.disabled = true;
    btn.textContent = '...';
  }
  try {
    await SKSD.post('trash_delete', { id });
    confirmDeleteItemId = null;
    await reloadTrashList(true);
    showBackupNotice('Arsip data terhapus telah dihapus secara permanen.');
  } catch (err) {
    showBackupError(err.message || 'Gagal menghapus arsip.');
  }
}

function toggleClearTrashConfirm(showConfirm) {
  document.getElementById('btn-clear-trash-ask')?.classList.toggle('hidden', showConfirm);
  document.getElementById('clear-trash-confirm')?.classList.toggle('hidden', !showConfirm);
}

async function clearAllTrash() {
  const yesBtn = document.getElementById('btn-clear-trash-yes');
  if (yesBtn) {
    yesBtn.disabled = true;
    yesBtn.textContent = 'Menghapus...';
  }
  try {
    const res = await SKSD.post('trash_clear', {});
    toggleClearTrashConfirm(false);
    await reloadTrashList(true);
    showBackupNotice(`${res.deletedCount || 0} arsip data terhapus telah dikosongkan permanen.`);
  } catch (err) {
    showBackupError(err.message || 'Gagal mengosongkan arsip.');
  } finally {
    if (yesBtn) {
      yesBtn.disabled = false;
      yesBtn.textContent = 'Ya, Kosongkan';
    }
  }
}

const AUTO_BACKUP_NEXT_KEY_PHP = 'sksd_auto_backup_next_at';

function formatBackupTimestampPhp(now = new Date()) {
  const yyyy = now.getFullYear();
  const mm = String(now.getMonth() + 1).padStart(2, '0');
  const dd = String(now.getDate()).padStart(2, '0');
  const hh = String(now.getHours()).padStart(2, '0');
  const min = String(now.getMinutes()).padStart(2, '0');
  const ss = String(now.getSeconds()).padStart(2, '0');
  return `${yyyy}-${mm}-${dd}_${hh}-${min}-${ss}`;
}

function triggerJsonDownloadPhp(payload, customFileName) {
  const fileName = customFileName || `backup-ruangkelas-${formatBackupTimestampPhp()}.json`;
  const jsonText = JSON.stringify(payload, null, 2);
  const blob = new Blob([jsonText], { type: 'application/json;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = fileName;
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  setTimeout(() => URL.revokeObjectURL(url), 1000);
  return fileName;
}

function formatCountdownPhp(ms) {
  if (!Number.isFinite(ms) || ms <= 0) return '00:00:00';
  const totalSec = Math.floor(ms / 1000);
  const hrs = Math.floor(totalSec / 3600);
  const mins = Math.floor((totalSec % 3600) / 60);
  const secs = totalSec % 60;
  return `${String(hrs).padStart(2, '0')}:${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}

const PHP_DAY_INDEX_MAP = ['minggu', 'senin', 'selasa', 'rabu', 'kamis', 'jumat', 'sabtu'];
const PHP_DAY_LABELS = {
  everyday: 'Setiap Hari',
  senin: 'Senin',
  selasa: 'Selasa',
  rabu: 'Rabu',
  kamis: 'Kamis',
  jumat: 'Jumat',
  sabtu: 'Sabtu',
  minggu: 'Minggu',
};

function isMatchingScheduleDayPhp(dayKey, date = new Date()) {
  if (!dayKey || dayKey === 'everyday') return true;
  return PHP_DAY_INDEX_MAP[date.getDay()] === dayKey;
}

function getTimerDraftValuesPhp() {
  const scheduleDay = String(document.getElementById('auto-backup-day')?.value || 'everyday');
  let timerHours = Math.max(0, Math.min(99, Math.floor(Number(document.getElementById('auto-backup-timer-h')?.value) || 0)));
  let timerMinutes = Math.max(0, Math.min(59, Math.floor(Number(document.getElementById('auto-backup-timer-m')?.value) || 0)));
  let timerSeconds = Math.max(0, Math.min(59, Math.floor(Number(document.getElementById('auto-backup-timer-s')?.value) || 0)));
  if (timerHours === 0 && timerMinutes === 0 && timerSeconds < 10) {
    timerSeconds = 10;
  }
  return { scheduleDay, timerHours, timerMinutes, timerSeconds };
}

function getTimerDurationMsPhp(cfg) {
  const h = Math.max(0, Math.min(99, Math.floor(Number(cfg?.timerHours) || 0)));
  const m = Math.max(0, Math.min(59, Math.floor(Number(cfg?.timerMinutes) || 0)));
  const s = Math.max(0, Math.min(59, Math.floor(Number(cfg?.timerSeconds) || 0)));
  return Math.max(10, h * 3600 + m * 60 + s) * 1000;
}

function updateTimerSummaryChipPhp() {
  const d = getTimerDraftValuesPhp();
  const chip = document.getElementById('auto-backup-summary-chip');
  if (chip) {
    const label = PHP_DAY_LABELS[d.scheduleDay] || 'Setiap Hari';
    chip.textContent = `${label} · ${String(d.timerHours).padStart(2, '0')}:${String(d.timerMinutes).padStart(2, '0')}:${String(d.timerSeconds).padStart(2, '0')}`;
  }
}

function renderAutoBackupStatusCard() {
  const st = autoBackupState || {};
  const connected = st.connectionStatus === 'connected';
  const card = document.getElementById('drive-status-card');
  const iconBox = document.getElementById('drive-status-icon-box');
  const badge = document.getElementById('drive-status-badge');
  const dot = document.getElementById('drive-status-dot');
  const lbl = document.getElementById('drive-status-label');
  const msg = document.getElementById('drive-status-message');
  const checkedEl = document.getElementById('drive-last-checked');
  const backupEl = document.getElementById('drive-last-backup');
  const cdWrap = document.getElementById('auto-backup-countdown-wrap');
  const dayBadgeEl = document.getElementById('auto-backup-day-badge');
  const enabledLbl = document.getElementById('auto-backup-enabled-label');

  if (card) {
    card.className = `flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 p-4 rounded-xl border transition-colors ${
      connected ? 'bg-emerald-50 border-emerald-300 text-emerald-900' : 'bg-yellow-50 border-yellow-300 text-yellow-950'
    }`;
  }
  if (iconBox) {
    iconBox.className = `w-8 h-8 rounded-lg flex items-center justify-center shrink-0 ${
      connected ? 'bg-emerald-600 text-white' : 'bg-yellow-400 text-yellow-950'
    }`;
    iconBox.innerHTML = `<i data-lucide="${connected ? 'wifi' : 'wifi-off'}" class="w-4 h-4"></i>`;
  }
  if (badge) {
    badge.className = `inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-[11px] font-bold uppercase tracking-wide ${
      connected ? 'bg-emerald-600 text-white' : 'bg-yellow-400 text-yellow-950'
    }`;
  }
  if (dot) {
    dot.className = `w-2 h-2 rounded-full ${connected ? 'bg-emerald-200 animate-pulse' : 'bg-yellow-800'}`;
  }
  if (lbl) lbl.textContent = connected ? 'Terhubung' : 'Terputus Hubungan';
  if (msg) msg.textContent = st.lastStatusMessage || (connected ? 'Terhubung' : 'Terputus Hubungan — Belum terhubung ke URL Drive.');
  if (checkedEl) checkedEl.textContent = formatDateTimeIndoClient(st.lastCheckedAt);
  if (backupEl) backupEl.textContent = formatDateTimeIndoClient(st.lastBackupAt);
  if (cdWrap) cdWrap.classList.toggle('hidden', !st.enabled);
  if (dayBadgeEl) dayBadgeEl.textContent = PHP_DAY_LABELS[st.scheduleDay || 'everyday'] || 'Setiap Hari';
  if (enabledLbl) enabledLbl.textContent = st.enabled ? 'Backup Otomatis Aktif' : 'Aktifkan Backup Otomatis';

  // Render status card Drive Bukti Kedisiplinan
  const evConnected = st.evidenceConnectionStatus === 'connected';
  const evCard = document.getElementById('evidence-drive-status-card');
  const evIconBox = document.getElementById('evidence-drive-status-icon-box');
  const evBadge = document.getElementById('evidence-drive-status-badge');
  const evDot = document.getElementById('evidence-drive-status-dot');
  const evLbl = document.getElementById('evidence-drive-status-label');
  const evMsg = document.getElementById('evidence-drive-status-message');
  const evChecked = document.getElementById('evidence-drive-last-checked');
  if (evCard) {
    evCard.className = `flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 p-4 rounded-xl border transition-colors ${
      evConnected ? 'bg-emerald-50 border-emerald-300 text-emerald-900' : 'bg-yellow-50 border-yellow-300 text-yellow-950'
    }`;
  }
  if (evIconBox) {
    evIconBox.className = `w-8 h-8 rounded-lg flex items-center justify-center shrink-0 ${
      evConnected ? 'bg-emerald-600 text-white' : 'bg-yellow-400 text-yellow-950'
    }`;
    evIconBox.innerHTML = `<i data-lucide="${evConnected ? 'wifi' : 'wifi-off'}" class="w-4 h-4"></i>`;
  }
  if (evBadge) {
    evBadge.className = `inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-[11px] font-bold uppercase tracking-wide ${
      evConnected ? 'bg-emerald-600 text-white' : 'bg-yellow-400 text-yellow-950'
    }`;
  }
  if (evDot) {
    evDot.className = `w-2 h-2 rounded-full ${evConnected ? 'bg-emerald-200 animate-pulse' : 'bg-yellow-800'}`;
  }
  if (evLbl) evLbl.textContent = evConnected ? 'Terhubung' : 'Terputus Hubungan';
  if (evMsg) evMsg.textContent = st.evidenceLastStatusMessage || (evConnected ? 'Terhubung' : 'Belum diuji koneksi ke folder Drive bukti kedisiplinan.');
  if (evChecked) evChecked.textContent = formatDateTimeIndoClient(st.evidenceLastCheckedAt);

  if (window.lucide && typeof window.lucide.createIcons === 'function') {
    window.lucide.createIcons();
  }
}

function getAllDriveDraftPayloadPhp() {
  const enabled = Boolean(document.getElementById('auto-backup-enabled')?.checked);
  const driveUrl = String(document.getElementById('auto-backup-drive-url')?.value || '').trim();
  const driveFolderId = String(document.getElementById('auto-backup-folder-id')?.value || '').trim();
  const evidenceDriveUrl = String(document.getElementById('evidence-drive-url')?.value || '').trim();
  const evidenceDriveFolderId = String(document.getElementById('evidence-drive-folder-id')?.value || '').trim() || DEFAULT_EVIDENCE_FOLDER_ID_PHP;
  const { scheduleDay, timerHours, timerMinutes, timerSeconds } = getTimerDraftValuesPhp();
  return {
    enabled,
    scheduleDay,
    timerHours,
    timerMinutes,
    timerSeconds,
    autoDownloadFile: false,
    driveUrl,
    driveFolderId,
    evidenceDriveUrl,
    evidenceDriveFolderId,
  };
}

function handleToggleAutoBackup(isChecked) {
  autoBackupState.enabled = Boolean(isChecked);
  void saveAutoBackupConfig();
}

async function saveAutoBackupConfig() {
  const btn = document.getElementById('btn-save-auto-backup');
  const lbl = document.getElementById('btn-save-auto-backup-label');
  const payload = getAllDriveDraftPayloadPhp();

  if (btn) btn.disabled = true;
  if (lbl) lbl.textContent = 'Menyimpan...';
  try {
    const res = await SKSD.post('auto_backup_save', payload);
    autoBackupState = res.settings || autoBackupState;
    const sEl = document.getElementById('auto-backup-timer-s');
    if (sEl && autoBackupState.timerSeconds !== undefined) sEl.value = String(autoBackupState.timerSeconds);
    updateTimerSummaryChipPhp();
    if (autoBackupState.enabled) {
      localStorage.setItem(AUTO_BACKUP_NEXT_KEY_PHP, String(Date.now() + getTimerDurationMsPhp(autoBackupState)));
    } else {
      localStorage.removeItem(AUTO_BACKUP_NEXT_KEY_PHP);
    }
    renderAutoBackupStatusCard();
    showBackupNotice(autoBackupState.enabled ? 'Pengaturan backup otomatis (Hari & Timer) berhasil disimpan dan diaktifkan.' : 'Pengaturan backup otomatis disimpan (nonaktif).');
  } catch (err) {
    showBackupError(err.message || 'Gagal menyimpan pengaturan backup otomatis.');
  } finally {
    if (btn) btn.disabled = false;
    if (lbl) lbl.textContent = 'Simpan Pengaturan';
  }
}

async function saveEvidenceDriveConfigPhp() {
  const btn = document.getElementById('btn-save-evidence-drive');
  const lbl = document.getElementById('btn-save-evidence-drive-label');
  const payload = getAllDriveDraftPayloadPhp();

  if (btn) btn.disabled = true;
  if (lbl) lbl.textContent = 'Menyimpan...';
  try {
    const res = await SKSD.post('auto_backup_save', payload);
    autoBackupState = res.settings || autoBackupState;
    renderAutoBackupStatusCard();
    showBackupNotice('Pengaturan Google Drive Bukti Kedisiplinan berhasil disimpan.');
  } catch (err) {
    showBackupError(err.message || 'Gagal menyimpan pengaturan Drive bukti.');
  } finally {
    if (btn) btn.disabled = false;
    if (lbl) lbl.textContent = 'Simpan Pengaturan Drive Bukti';
  }
}

async function checkEvidenceDriveConnectionPhp() {
  const btn = document.getElementById('btn-check-evidence-drive');
  const lbl = document.getElementById('btn-check-evidence-drive-label');
  const icon = document.getElementById('icon-check-evidence-drive');
  const payload = getAllDriveDraftPayloadPhp();

  if (btn) btn.disabled = true;
  if (lbl) lbl.textContent = 'Menguji Koneksi...';
  if (icon) icon.classList.add('animate-spin');
  try {
    await SKSD.post('auto_backup_save', payload);
    const res = await SKSD.post('discipline_evidence_drive_check', {
      evidenceDriveUrl: payload.evidenceDriveUrl,
      evidenceDriveFolderId: payload.evidenceDriveFolderId,
    });
    autoBackupState = res.settings || autoBackupState;
    renderAutoBackupStatusCard();
    if (res.connected) {
      showBackupNotice(res.message || 'Terhubung ke folder Drive bukti kedisiplinan.');
    } else {
      showBackupError(res.message || 'Terputus Hubungan dengan folder Drive bukti.');
    }
  } catch (err) {
    showBackupError(err.message || 'Gagal menguji koneksi Drive bukti.');
  } finally {
    if (btn) btn.disabled = false;
    if (lbl) lbl.textContent = 'Uji Koneksi Drive Bukti';
    if (icon) icon.classList.remove('animate-spin');
  }
}

async function checkDriveConnectionPhp() {
  const btn = document.getElementById('btn-check-drive');
  const lbl = document.getElementById('btn-check-drive-label');
  const icon = document.getElementById('icon-check-drive');
  const payload = getAllDriveDraftPayloadPhp();

  if (btn) btn.disabled = true;
  if (lbl) lbl.textContent = 'Menguji Koneksi...';
  if (icon) icon.classList.add('animate-spin');
  try {
    await SKSD.post('auto_backup_save', payload);
    const res = await SKSD.post('auto_backup_check_drive', {
      driveUrl: payload.driveUrl,
      driveFolderId: payload.driveFolderId,
    });
    autoBackupState = res.settings || autoBackupState;
    renderAutoBackupStatusCard();
    if (res.connected) {
      SKSD.toast('Terhubung: ' + (res.message || 'URL Drive aktif.'), 'success');
    } else {
      SKSD.toast('Terputus Hubungan: ' + (res.message || 'URL Drive tidak terhubung.'), 'warning');
    }
  } catch (err) {
    showBackupError(err.message || 'Gagal menguji koneksi URL Drive.');
  } finally {
    if (btn) btn.disabled = false;
    if (lbl) lbl.textContent = 'Uji Koneksi URL Drive';
    if (icon) icon.classList.remove('animate-spin');
  }
}

async function runBackupAndSendNowPhp(source = 'manual') {
  if (autoBackupRunningPhp) return;
  autoBackupRunningPhp = true;
  const btn = document.getElementById('btn-send-drive-now');
  const lbl = document.getElementById('btn-send-drive-now-label');
  const payload = getAllDriveDraftPayloadPhp();

  if (source === 'manual') {
    if (btn) btn.disabled = true;
    if (lbl) lbl.textContent = 'Mengirim Backup...';
  }
  try {
    await SKSD.post('auto_backup_save', payload);
    const res = await SKSD.post('auto_backup_send_drive', {
      driveUrl: payload.driveUrl,
      driveFolderId: payload.driveFolderId,
      triggerSource: source,
    });
    autoBackupState = res.settings || autoBackupState;
    if (autoBackupState.enabled) {
      localStorage.setItem(AUTO_BACKUP_NEXT_KEY_PHP, String(Date.now() + getTimerDurationMsPhp(autoBackupState)));
    }
    renderAutoBackupStatusCard();
    if (res.connected) {
      showBackupNotice(res.message || 'Terhubung — Backup berhasil disimpan ke Google Drive.');
    } else {
      showBackupError(res.message || 'Terputus Hubungan dengan URL Drive.');
    }
  } catch (err) {
    showBackupError(err.message || 'Gagal menjalankan pengiriman backup ke URL Drive.');
  } finally {
    autoBackupRunningPhp = false;
    if (source === 'manual') {
      if (btn) btn.disabled = false;
      if (lbl) lbl.textContent = 'Backup & Kirim ke URL Drive Sekarang';
    }
  }
}

function extractDriveFolderIdPhp(raw) {
  const s = String(raw || '').trim();
  if (!s) return '';
  const m = s.match(/\/folders\/([a-zA-Z0-9_-]+)/);
  if (m && m[1]) return m[1];
  const m2 = s.match(/[?&]id=([a-zA-Z0-9_-]+)/);
  if (m2 && m2[1]) return m2[1];
  return s;
}

function buildAppsScriptPhp(folderIdInput, fallbackDefaultId = DEFAULT_DRIVE_FOLDER_ID_PHP) {
  const cleanId = extractDriveFolderIdPhp(folderIdInput) || fallbackDefaultId;
  return `function extractFolderId_(raw) {
  if (!raw) return '';
  var s = String(raw).trim();
  if (!s || s === 'TEMPEL_ID_FOLDER_GOOGLE_DRIVE_ANDA') return '';
  var m = s.match(/\\/folders\\/([a-zA-Z0-9_-]+)/);
  if (m && m[1]) return m[1];
  return s;
}

function getTargetFolder_(overrideFolder) {
  var defaultId = '${cleanId}';
  var id = extractFolderId_(overrideFolder) || extractFolderId_(defaultId);
  if (id) {
    return DriveApp.getFolderById(id);
  }
  return DriveApp.getRootFolder();
}

function jsonOut_(obj) {
  return ContentService
    .createTextOutput(JSON.stringify(obj))
    .setMimeType(ContentService.MimeType.JSON);
}

function doGet(e) {
  try {
    var params = (e && e.parameter) ? e.parameter : {};
    var folderIdParam = params.folderId || '';
    var folder = getTargetFolder_(folderIdParam);
    var action = String(params.action || '').trim();

    if (action === 'listFiles') {
      var files = folder.getFiles();
      var items = [];
      var imageMimeRe = /^image\\/(png|jpe?g|webp|gif|svg\\+xml)$/i;
      var imageExtRe = /\\.(png|jpe?g|webp|gif|svg)$/i;
      while (files.hasNext()) {
        var f = files.next();
        if (f.isTrashed && f.isTrashed()) continue;
        var mime = String(f.getMimeType() || '');
        var fname = String(f.getName() || '');
        if (!imageMimeRe.test(mime) && !imageExtRe.test(fname)) continue;
        items.push({
          fileId: f.getId(),
          filename: fname,
          mimeType: mime || 'image/jpeg',
          sizeBytes: f.getSize(),
          updatedAt: f.getLastUpdated() ? f.getLastUpdated().toISOString() : '',
          fileUrl: f.getUrl()
        });
        if (items.length >= 300) break;
      }
      items.sort(function(a, b) {
        return String(b.updatedAt || '').localeCompare(String(a.updatedAt || ''));
      });
      return jsonOut_({
        ok: true,
        action: 'listFiles',
        supportsGallery: true,
        folderId: folder.getId(),
        folderName: folder.getName(),
        items: items
      });
    }

    if (action === 'getFile') {
      var fileId = String(params.fileId || '').trim();
      if (!fileId) {
        return jsonOut_({ ok: false, error: 'fileId wajib diisi.' });
      }
      var targetFile = DriveApp.getFileById(fileId);
      var blob = targetFile.getBlob();
      var bytes = blob.getBytes();
      if (bytes.length > 6 * 1024 * 1024) {
        return jsonOut_({ ok: false, error: 'Ukuran gambar terlalu besar (>6 MB).' });
      }
      return jsonOut_({
        ok: true,
        action: 'getFile',
        fileId: targetFile.getId(),
        filename: targetFile.getName(),
        mimeType: blob.getContentType() || targetFile.getMimeType() || 'image/jpeg',
        base64Data: Utilities.base64Encode(bytes)
      });
    }

    return jsonOut_({
      ok: true,
      status: 'Terhubung',
      supportsBase64: true,
      supportsGallery: true,
      folderId: folder.getId(),
      folderName: folder.getName()
    });
  } catch (err) {
    return jsonOut_({
      ok: false,
      error: err && err.message ? err.message : String(err)
    });
  }
}

function doPost(e) {
  try {
    var rawBody = (e && e.postData && e.postData.contents) ? e.postData.contents : '{}';
    var data = JSON.parse(rawBody);
    var folder = getTargetFolder_(data.folderId || '');

    if (data.action === 'deleteFile') {
      var delId = String(data.fileId || '').trim();
      if (!delId) {
        return jsonOut_({ ok: false, error: 'fileId wajib diisi.' });
      }
      var delFile = DriveApp.getFileById(delId);
      var parents = delFile.getParents();
      var inFolder = false;
      while (parents.hasNext()) {
        if (parents.next().getId() === folder.getId()) {
          inFolder = true;
          break;
        }
      }
      if (!inFolder) {
        return jsonOut_({ ok: false, error: 'File tidak berada di folder target.' });
      }
      delFile.setTrashed(true);
      return jsonOut_({
        ok: true,
        action: 'deleteFile',
        deletedFileId: delId,
        folderId: folder.getId()
      });
    }

    var fileName = data.filename || ('backup-ruangkelas-' + Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyyy-MM-dd_HH-mm-ss') + '.json');
    var mimeType = data.mimeType || 'application/json';
    var blob;
    var isBase64 = (data.encoding === 'base64' && data.base64Data);
    if (isBase64) {
      var decodedBytes = Utilities.base64Decode(String(data.base64Data));
      blob = Utilities.newBlob(decodedBytes, mimeType, fileName);
    } else {
      var content = typeof data.payload === 'object'
        ? JSON.stringify(data.payload, null, 2)
        : String(data.payload || rawBody);
      blob = Utilities.newBlob(content, mimeType, fileName);
    }
    var file = folder.createFile(blob);
    if (data.makePublic) {
      try {
        file.setSharing(DriveApp.Access.ANYONE_WITH_LINK, DriveApp.Permission.VIEW);
      } catch (_shareErr) {}
    }
    return jsonOut_({
      ok: true,
      encoding: isBase64 ? 'base64' : 'text',
      fileId: file.getId(),
      fileName: file.getName(),
      mimeType: file.getMimeType(),
      folderId: folder.getId(),
      folderName: folder.getName(),
      fileUrl: file.getUrl()
    });
  } catch (err) {
    return jsonOut_({
      ok: false,
      error: err && err.message ? err.message : String(err)
    });
  }
}`;
}

function syncAppsScriptPreviewPhp() {
  const block = document.getElementById('apps-script-code-block');
  const raw = document.getElementById('auto-backup-folder-id')?.value || '';
  if (block) block.textContent = buildAppsScriptPhp(raw, DEFAULT_DRIVE_FOLDER_ID_PHP);
}

function syncEvidenceAppsScriptPreviewPhp() {
  const block = document.getElementById('evidence-apps-script-code-block');
  const raw = document.getElementById('evidence-drive-folder-id')?.value || '';
  const cleanId = extractDriveFolderIdPhp(raw) || DEFAULT_EVIDENCE_FOLDER_ID_PHP;
  const openLink = document.getElementById('evidence-drive-open-folder');
  const badgeId = document.getElementById('evidence-folder-badge-id');
  if (block) block.textContent = buildAppsScriptPhp(raw, DEFAULT_EVIDENCE_FOLDER_ID_PHP);
  if (openLink) openLink.href = 'https://drive.google.com/drive/folders/' + encodeURIComponent(cleanId);
  if (badgeId) badgeId.textContent = cleanId;
}

function toggleDriveGuide() {
  const body = document.getElementById('drive-guide-body');
  if (body) body.classList.toggle('hidden');
}

function toggleEvidenceDriveGuide() {
  const body = document.getElementById('evidence-drive-guide-body');
  if (body) {
    body.classList.toggle('hidden');
    if (!body.classList.contains('hidden')) {
      syncEvidenceAppsScriptPreviewPhp();
    }
  }
}

async function copyAppsScriptPhp() {
  syncAppsScriptPreviewPhp();
  const code = document.getElementById('apps-script-code-block')?.textContent || '';
  const btn = document.getElementById('btn-copy-apps-script');
  try {
    await navigator.clipboard.writeText(code);
    if (btn) {
      btn.textContent = 'Tersalin';
      setTimeout(() => { btn.textContent = 'Salin Skrip'; }, 2500);
    }
  } catch {
    showBackupError('Gagal menyalin skrip. Silakan salin secara manual.');
  }
}

async function copyEvidenceAppsScriptPhp() {
  syncEvidenceAppsScriptPreviewPhp();
  const code = document.getElementById('evidence-apps-script-code-block')?.textContent || '';
  const btn = document.getElementById('btn-copy-evidence-apps-script');
  try {
    await navigator.clipboard.writeText(code);
    if (btn) {
      btn.textContent = 'Tersalin';
      setTimeout(() => { btn.textContent = 'Salin Skrip'; }, 2500);
    }
  } catch {
    showBackupError('Gagal menyalin skrip. Silakan salin secara manual.');
  }
}

setInterval(() => {
  if (!autoBackupState || !autoBackupState.enabled) return;
  const cdEl = document.getElementById('auto-backup-countdown');
  if (!isMatchingScheduleDayPhp(autoBackupState.scheduleDay)) {
    const label = PHP_DAY_LABELS[autoBackupState.scheduleDay] || 'Setiap Hari';
    if (cdEl) cdEl.textContent = `Menunggu hari ${label}`;
    return;
  }
  const timerMs = getTimerDurationMsPhp(autoBackupState);
  let nextAt = Number(localStorage.getItem(AUTO_BACKUP_NEXT_KEY_PHP) || 0);
  if (!nextAt) {
    nextAt = Date.now() + timerMs;
    localStorage.setItem(AUTO_BACKUP_NEXT_KEY_PHP, String(nextAt));
  }
  const remaining = Math.max(0, nextAt - Date.now());
  if (cdEl) cdEl.textContent = formatCountdownPhp(remaining);
  if (remaining <= 0 && !autoBackupRunningPhp) {
    localStorage.setItem(AUTO_BACKUP_NEXT_KEY_PHP, String(Date.now() + timerMs));
    void runBackupAndSendNowPhp('auto');
  }
}, 1000);

renderAutoBackupStatusCard();
syncEvidenceAppsScriptPreviewPhp();
syncCategoryFilterOptions();
renderTrashTable();
</script>
