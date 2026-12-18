<?php
declare(strict_types=1);
$jakartaNow = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
$todayJakartaStr = $jakartaNow->format('Y-m-d');
?>
<div class="space-y-6">
  <!-- Bagian 1: Pemberitahuan Akun Sedang Aktif Saat Ini — Khusus Admin -->
  <section aria-label="Notifikasi Akun Sedang Login (Aktif Saat Ini)" class="bg-white border border-emerald-200/80 rounded-2xl overflow-hidden shadow-xs">
    <div class="px-5 py-3.5 bg-gradient-to-r from-emerald-50/85 via-teal-50/50 to-white border-b border-emerald-100 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-start gap-3 min-w-0 flex-1">
        <span class="inline-flex items-center justify-center p-2 rounded-xl bg-emerald-100 text-emerald-700 shrink-0 mt-0.5 relative">
          <i data-lucide="user-check" class="w-4 h-4"></i>
          <span class="absolute -top-0.5 -right-0.5 flex h-2.5 w-2.5">
            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
            <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500 border border-white"></span>
          </span>
        </span>
        <div class="min-w-0 flex-1">
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-sm sm:text-base font-semibold text-slate-900">
              Pemberitahuan Akun Sedang Aktif Saat Ini
            </h2>
            <span id="dash-presence-total-badge" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-100/90 border border-emerald-200 text-[11px] font-bold font-mono tabular-nums text-emerald-800">
              <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
              <span id="dash-presence-total-num">1</span> Aktif
            </span>
          </div>
          <p id="dash-presence-subtitle" class="text-xs text-slate-600 mt-0.5 truncate">
            Anda login sebagai <?= e((string)($user['name'] ?? 'Pengguna')) ?> · Memeriksa sesi aktif...
          </p>
          <div class="mt-2 flex flex-wrap items-center gap-2">
            <button type="button" id="dash-presence-toggle-btn" onclick="dashPresenceToggleExpand()"
                    aria-label="Tampilkan daftar akun aktif"
                    class="inline-flex items-center gap-1.5 px-3 py-1 text-xs font-semibold text-emerald-800 bg-emerald-100/90 hover:bg-emerald-200 border border-emerald-300/80 rounded-lg transition-colors cursor-pointer shadow-xs">
              <i data-lucide="user-check" class="w-3.5 h-3.5 shrink-0"></i>
              <span id="dash-presence-toggle-label">Lihat Rincian Akun Aktif</span>
            </button>
            <button type="button" onclick="if (typeof window.showActiveUsersNotif === 'function') window.showActiveUsersNotif(true, window.__SKSD_NEWLY_JOINED || []);"
                    class="inline-flex items-center gap-1.5 px-3 py-1 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 rounded-lg transition-colors cursor-pointer shadow-xs">
              <i data-lucide="bell" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
              <span>Buka Pemberitahuan Sesi</span>
            </button>
            <span id="dash-presence-countdown" title="Membaca ulang data akun aktif otomatis setiap 5 detik"
                  class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-emerald-200/90 text-[11px] font-mono tabular-nums font-semibold text-emerald-700">
              <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse shrink-0"></span>
              <span>Auto <span id="dash-presence-countdown-num">5</span>d</span>
            </span>
          </div>
        </div>
      </div>
    </div>

    <div id="dash-presence-summary-bar" class="px-5 py-3 bg-emerald-50/35 space-y-2">
      <div id="dash-presence-joined-banner" role="status" class="hidden"></div>
      <div id="dash-presence-chips" class="flex flex-wrap items-center gap-1.5 text-xs">
        <span class="font-semibold text-slate-700 mr-1">Sedang aktif saat ini:</span>
        <span class="text-xs text-slate-500 italic">Memeriksa akun yang sedang aktif...</span>
      </div>
    </div>

    <div id="dash-presence-body" class="hidden p-4 sm:p-5 space-y-3.5">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
        <div class="inline-flex items-center gap-1 bg-slate-100 p-1 rounded-xl self-start">
          <button type="button" data-dash-ptab="all" onclick="dashPresenceSetTab('all')" class="px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer bg-white text-slate-900 shadow-2xs">
            Semua (<span id="dash-ptab-all-cnt">1</span>)
          </button>
          <button type="button" data-dash-ptab="staff" onclick="dashPresenceSetTab('staff')" class="px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer text-slate-600 hover:text-indigo-700">
            Pengajar &amp; Admin (<span id="dash-ptab-staff-cnt">0</span>)
          </button>
          <button type="button" data-dash-ptab="student" onclick="dashPresenceSetTab('student')" class="px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer text-slate-600 hover:text-teal-700">
            Peserta Didik (<span id="dash-ptab-student-cnt">0</span>)
          </button>
        </div>

        <div id="dash-presence-search-wrap" class="hidden relative sm:w-64">
          <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
          <input type="text" id="dash-presence-search" oninput="dashPresenceSetSearch(this.value)" placeholder="Cari nama, peran, kelas, menu..." aria-label="Cari akun sedang aktif"
                 class="w-full pl-8 pr-7 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500 text-slate-800">
          <button type="button" id="dash-presence-search-clear" onclick="dashPresenceClearSearch()" aria-label="Bersihkan pencarian akun aktif"
                  class="hidden absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 cursor-pointer">
            <i data-lucide="x" class="w-3.5 h-3.5"></i>
          </button>
        </div>
      </div>

      <div id="dash-presence-grid">
        <div class="py-4 text-center text-xs text-slate-500 bg-slate-50/60 rounded-xl border border-slate-200/70">
          Memuat daftar akun yang sedang aktif...
        </div>
      </div>
    </div>
  </section>

  <!-- Bagian 2: Riwayat Harian Login & Lama Aktif -->
  <section aria-label="Riwayat Harian Login dan Lama Aktif" class="bg-white border border-slate-200/90 rounded-2xl overflow-hidden shadow-xs">
    <div class="px-5 py-4 bg-gradient-to-r from-indigo-50/70 via-slate-50/80 to-white border-b border-slate-200/80 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
      <div class="flex items-start gap-3 min-w-0">
        <span class="inline-flex items-center justify-center p-2 rounded-xl bg-indigo-100 text-indigo-700 shrink-0 mt-0.5">
          <i data-lucide="history" class="w-4 h-4"></i>
        </span>
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-sm sm:text-base font-semibold text-slate-900">
              Riwayat Harian Login &amp; Lama Aktif
            </h2>
            <span id="history-mode-badge" class="inline-flex items-center px-2 py-0.5 rounded-md bg-indigo-50 border border-indigo-200 text-[11px] font-semibold text-indigo-700">
              Hari Ini
            </span>
          </div>
          <p id="history-date-subtitle" class="text-xs text-slate-600 mt-0.5">
            Catatan akun yang telah login beserta total lama waktu aktifnya
          </p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <div class="inline-flex items-center gap-1.5 bg-white border border-slate-200 rounded-lg px-2.5 py-1.5 shadow-2xs">
          <i data-lucide="calendar" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
          <input type="date" id="history-date-input" value="<?= e($todayJakartaStr) ?>" max="<?= e($todayJakartaStr) ?>"
                 onchange="dashHistoryChangeDate(this.value)" aria-label="Pilih tanggal riwayat login"
                 class="text-xs font-medium text-slate-800 bg-transparent focus:outline-none cursor-pointer">
        </div>

        <select id="history-date-select" onchange="dashHistoryChangeDate(this.value)" aria-label="Pilih tanggal tersedia"
                class="hidden text-xs font-medium text-slate-700 bg-white border border-slate-200 rounded-lg px-2.5 py-1.5 shadow-2xs focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer">
        </select>

        <button type="button" id="history-today-btn" onclick="dashHistoryGoToday()"
                class="hidden px-2.5 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg transition-colors cursor-pointer">
          Hari Ini
        </button>

        <button type="button" id="history-refresh-btn" onclick="dashHistoryRefresh()" aria-label="Muat ulang riwayat harian"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 rounded-lg transition-colors cursor-pointer">
          <i data-lucide="refresh-cw" id="history-refresh-icon" class="w-3.5 h-3.5"></i>
          <span>Perbarui</span>
        </button>

        <button type="button" id="history-clear-day-btn" onclick="dashHistoryPromptDelete('', '')" aria-label="Hapus seluruh riwayat pada tanggal ini"
                class="hidden inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg transition-colors cursor-pointer">
          <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
          <span>Hapus Riwayat</span>
        </button>
      </div>
    </div>

    <!-- Ringkasan Angka Harian -->
    <div class="px-5 py-3.5 bg-slate-50/60 border-b border-slate-200/70 grid grid-cols-2 lg:grid-cols-4 gap-3">
      <div class="bg-white border border-slate-200/80 rounded-xl px-3.5 py-2.5">
        <div class="text-[11px] font-medium text-slate-500 flex items-center gap-1.5">
          <i data-lucide="users" class="w-3.5 h-3.5 text-indigo-600"></i>
          <span>Sudah Login Hari Ini</span>
        </div>
        <div class="mt-1 text-lg font-bold text-slate-900 font-mono tabular-nums">
          <span id="history-kpi-total">0</span> <span class="text-xs font-medium text-slate-500">akun</span>
        </div>
      </div>

      <div class="bg-white border border-slate-200/80 rounded-xl px-3.5 py-2.5">
        <div class="text-[11px] font-medium text-slate-500 flex items-center gap-1.5">
          <i data-lucide="user-check" class="w-3.5 h-3.5 text-emerald-600"></i>
          <span>Sedang Aktif Saat Ini</span>
        </div>
        <div class="mt-1 text-lg font-bold text-emerald-700 font-mono tabular-nums">
          <span id="history-kpi-online">0</span> <span class="text-xs font-medium text-slate-500">akun</span>
        </div>
      </div>

      <div class="bg-white border border-slate-200/80 rounded-xl px-3.5 py-2.5">
        <div class="text-[11px] font-medium text-slate-500 flex items-center gap-1.5">
          <i data-lucide="shield-check" class="w-3.5 h-3.5 text-slate-600"></i>
          <span>Pengajar &amp; Admin / Siswa</span>
        </div>
        <div class="mt-1 text-lg font-bold text-slate-900 font-mono tabular-nums">
          <span id="history-kpi-staff">0</span> <span class="text-xs font-normal text-slate-400">/</span>
          <span id="history-kpi-student" class="text-teal-700">0</span>
        </div>
      </div>

      <div class="bg-white border border-slate-200/80 rounded-xl px-3.5 py-2.5">
        <div class="text-[11px] font-medium text-slate-500 flex items-center gap-1.5">
          <i data-lucide="clock" class="w-3.5 h-3.5 text-indigo-600"></i>
          <span>Total Waktu Aktif</span>
        </div>
        <div id="history-kpi-duration" class="mt-1 text-base font-bold text-indigo-700 truncate">
          0 detik
        </div>
      </div>
    </div>

    <!-- Filter & Pencarian Riwayat -->
    <div class="p-4 sm:p-5 space-y-3.5">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
        <div class="inline-flex items-center gap-1 bg-slate-100 p-1 rounded-xl self-start">
          <button type="button" data-history-tab="all" onclick="dashHistorySetTab('all')"
                  class="px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer bg-white text-slate-900 shadow-2xs">
            Semua (<span id="history-tab-all-cnt">0</span>)
          </button>
          <button type="button" data-history-tab="staff" onclick="dashHistorySetTab('staff')"
                  class="px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer text-slate-600 hover:text-indigo-700">
            Pengajar &amp; Admin (<span id="history-tab-staff-cnt">0</span>)
          </button>
          <button type="button" data-history-tab="student" onclick="dashHistorySetTab('student')"
                  class="px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer text-slate-600 hover:text-teal-700">
            Peserta Didik (<span id="history-tab-student-cnt">0</span>)
          </button>
        </div>

        <div class="relative sm:w-72">
          <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
          <input type="text" id="history-search-input" oninput="dashHistorySetSearch(this.value)" placeholder="Cari nama, username, peran, kelas..."
                 aria-label="Cari riwayat login harian"
                 class="w-full pl-8 pr-7 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-800">
          <button type="button" id="history-search-clear" onclick="dashHistoryClearSearch()" aria-label="Bersihkan pencarian riwayat"
                  class="hidden absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 cursor-pointer">
            <i data-lucide="x" class="w-3.5 h-3.5"></i>
          </button>
        </div>
      </div>

      <div id="history-error-box" class="hidden px-3.5 py-2.5 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700"></div>

      <div id="history-table-wrap">
        <div class="py-8 text-center text-xs text-slate-500 bg-slate-50/60 rounded-xl border border-slate-200/70">
          Memuat riwayat login harian...
        </div>
      </div>
    </div>
  </section>

  <!-- Modal Konfirmasi Hapus Riwayat Harian -->
  <div id="history-delete-modal" role="dialog" aria-modal="true" aria-labelledby="history-delete-title"
       class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/45 backdrop-blur-xs">
    <div class="w-full max-w-md bg-white border border-slate-200 rounded-2xl shadow-xl overflow-hidden">
      <div class="px-5 py-4 border-b border-slate-100 flex items-start gap-3">
        <span class="inline-flex items-center justify-center p-2 rounded-xl bg-rose-100 text-rose-700 shrink-0">
          <i data-lucide="trash-2" class="w-4 h-4"></i>
        </span>
        <div class="min-w-0">
          <h3 id="history-delete-title" class="text-sm font-semibold text-slate-900">Hapus Riwayat Login?</h3>
          <p id="history-delete-desc" class="text-xs text-slate-600 mt-1 leading-relaxed"></p>
        </div>
      </div>
      <div class="px-5 py-3 bg-slate-50/70 flex items-center justify-end gap-2">
        <button type="button" id="history-delete-cancel" onclick="dashHistoryCloseDeleteModal()"
                class="px-3.5 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-200 rounded-lg transition-colors cursor-pointer">
          Batal
        </button>
        <button type="button" id="history-delete-confirm" onclick="dashHistoryConfirmDelete()"
                class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 rounded-lg transition-colors cursor-pointer disabled:opacity-60">
          <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
          <span id="history-delete-confirm-label">Ya, Hapus</span>
        </button>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  var dashPresenceTab = 'all';
  var dashPresenceSearch = '';
  var dashPresenceExpanded = false;

  var dashHistoryDate = <?= json_encode($todayJakartaStr) ?>;
  var dashHistoryToday = <?= json_encode($todayJakartaStr) ?>;
  var dashHistoryData = null;
  var dashHistoryTab = 'all';
  var dashHistorySearch = '';
  var dashHistoryLoading = false;
  var dashHistoryDeleteTarget = null;
  var dashHistoryDeleting = false;

  function renderDashPresence(summary) {
    var ui = window.SKSD_PRESENCE_UI;
    var me = window.__SKSD_CURRENT_USER || {};
    if (!ui || !summary) return;

    var staff = Array.isArray(summary.staff) ? summary.staff : [];
    var student = Array.isArray(summary.student) ? summary.student : [];
    var combined = staff.concat(student).sort(function (a, b) {
      var aSelf = ui.isSelf(a, me, summary) ? 1 : 0;
      var bSelf = ui.isSelf(b, me, summary) ? 1 : 0;
      if (aSelf !== bSelf) return bSelf - aSelf;
      return (Date.parse(b.lastSeenAt || '') || 0) - (Date.parse(a.lastSeenAt || '') || 0);
    });

    var accSessionCounts = {};
    combined.forEach(function (entry) {
      var ak = ui.accountKey(entry);
      accSessionCounts[ak] = (accSessionCounts[ak] || 0) + 1;
    });

    var totalCount = typeof summary.totalOnline === 'number' ? summary.totalOnline : combined.length;
    var newlyJoined = Array.isArray(window.__SKSD_NEWLY_JOINED) ? window.__SKSD_NEWLY_JOINED : [];
    var newKeySet = new Set(newlyJoined.map(function (e) { return ui.entryKey(e); }));

    var totalNumEl = document.getElementById('dash-presence-total-num');
    if (totalNumEl) totalNumEl.textContent = String(totalCount);

    var subEl = document.getElementById('dash-presence-subtitle');
    if (subEl) {
      var myLabel = me.name ? ('Anda login sebagai ' + me.name + ' (' + ui.formatRole(me.role) + ') · ') : '';
      subEl.textContent = myLabel + staff.length + ' Pengajar/Admin · ' + student.length + ' Peserta Didik · Status aktif terpantau';
    }

    var allCntEl = document.getElementById('dash-ptab-all-cnt');
    var staffCntEl = document.getElementById('dash-ptab-staff-cnt');
    var stuCntEl = document.getElementById('dash-ptab-student-cnt');
    if (allCntEl) allCntEl.textContent = String(totalCount);
    if (staffCntEl) staffCntEl.textContent = String(staff.length);
    if (stuCntEl) stuCntEl.textContent = String(student.length);

    var joinedEl = document.getElementById('dash-presence-joined-banner');
    if (joinedEl) {
      if (newlyJoined.length > 0) {
        joinedEl.className = 'flex flex-wrap items-center gap-2 px-3 py-2 rounded-xl bg-emerald-100/80 border border-emerald-200 text-xs text-emerald-950';
        joinedEl.innerHTML = '<i data-lucide="bell" class="w-3.5 h-3.5 text-emerald-700 shrink-0"></i>' +
          '<span class="font-semibold">Akun baru aktif:</span>' +
          '<span>' + newlyJoined.map(function (u) {
            return ui.escText(u.name) + ' (' + ui.escText(ui.formatRole(u.role)) + (u.className ? ' · ' + ui.escText(u.className) : '') + (u.activeMenuLabel ? ' · Membuka ' + ui.escText(u.activeMenuLabel) : '') + ')';
          }).join(', ') + '</span>';
      } else {
        joinedEl.className = 'hidden';
        joinedEl.innerHTML = '';
      }
    }

    var chipsEl = document.getElementById('dash-presence-chips');
    if (chipsEl) {
      if (combined.length === 0) {
        chipsEl.innerHTML = '<span class="font-semibold text-slate-700 mr-1">Sedang aktif saat ini:</span>' +
          '<span class="text-xs text-slate-500 italic">Belum ada akun aktif terdeteksi.</span>';
      } else {
        chipsEl.innerHTML = '<span class="font-semibold text-slate-700 mr-1">Sedang aktif saat ini:</span>' +
          combined.map(function (entry) {
            var isSelf = ui.isSelf(entry, me, summary);
            var isSameAccOtherSession = !isSelf && ui.isSameAccount(entry, me);
            var isMultiSession = (accSessionCounts[ui.accountKey(entry)] || 1) > 1;
            var roleTag = ui.formatRole(entry.role);
            var cls = isSelf
              ? 'bg-indigo-50 border-indigo-200 text-indigo-900 font-semibold'
              : ((isMultiSession || isSameAccOtherSession)
                ? 'bg-amber-50/80 border-amber-300 text-amber-950 font-semibold'
                : (entry.portal === 'staff'
                  ? 'bg-white border-emerald-200/80 text-slate-800'
                  : 'bg-teal-50/70 border-teal-200/80 text-teal-950'));
            var dotCls = entry.portal === 'staff' ? 'bg-emerald-500' : 'bg-teal-500';
            var statusNote = isSelf
              ? 'Sesi Anda'
              : (isSameAccOtherSession
                ? 'Sesi lain'
                : (entry.activeMenuLabel ? 'Membuka ' + ui.escText(entry.activeMenuLabel) : 'Sedang aktif'));
            return '<span title="Keterangan: ' + statusNote + '" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-[11px] font-medium ' + cls + '">' +
              '<span class="w-1.5 h-1.5 rounded-full shrink-0 ' + dotCls + '"></span>' +
              '<span class="truncate max-w-[140px]">' + ui.escText(entry.name) + '</span>' +
              '<span class="text-[10px] text-slate-500">(' + ui.escText(roleTag) + (entry.className ? ' · ' + ui.escText(entry.className) : '') + ')</span>' +
              (isSelf ? '<span class="px-1 py-0.5 rounded bg-indigo-600 text-white text-[9px] font-bold">Anda</span>' : '') +
              (!isSelf && (isMultiSession || isSameAccOtherSession) ? '<span class="px-1 py-0.5 rounded bg-amber-600 text-white text-[9px] font-bold">Sesi Lain</span>' : '') +
            '</span>';
          }).join('');
      }
    }

    var searchWrap = document.getElementById('dash-presence-search-wrap');
    if (searchWrap) {
      searchWrap.classList.toggle('hidden', combined.length < 4 && dashPresenceSearch.trim() === '');
    }

    var base = dashPresenceTab === 'staff'
      ? combined.filter(function (e) { return e.portal === 'staff'; })
      : (dashPresenceTab === 'student'
        ? combined.filter(function (e) { return e.portal === 'student'; })
        : combined);
    var q = dashPresenceSearch.trim().toLowerCase();
    var filtered = q ? base.filter(function (e) {
      return String(e.name || '').toLowerCase().includes(q)
        || ui.formatRole(e.role).toLowerCase().includes(q)
        || String(e.className || '').toLowerCase().includes(q)
        || String(e.activeMenuLabel || '').toLowerCase().includes(q);
    }) : base;

    var gridEl = document.getElementById('dash-presence-grid');
    var prevScrollBox = gridEl ? gridEl.querySelector('.overflow-y-auto') : null;
    var savedGridScrollTop = prevScrollBox ? prevScrollBox.scrollTop : 0;
    if (gridEl) {
      if (filtered.length === 0) {
        gridEl.innerHTML = '<div class="py-5 text-center text-xs text-slate-500 bg-slate-50/60 rounded-xl border border-slate-200/70">' +
          (q ? 'Tidak ada akun aktif yang cocok dengan pencarian.' : 'Belum ada pengguna yang aktif pada kategori ini.') +
        '</div>';
      } else {
        gridEl.innerHTML = '<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-2.5 max-h-72 overflow-y-auto pr-1">' +
          filtered.map(function (entry) {
            var key = ui.entryKey(entry);
            var sessionCount = accSessionCounts[ui.accountKey(entry)] || 1;
            var isMultiSession = sessionCount > 1;
            var isSelf = ui.isSelf(entry, me, summary);
            var isSameAccOtherSession = !isSelf && ui.isSameAccount(entry, me);
            var isNew = !isSelf && newKeySet.has(key);
            var isStaff = entry.portal === 'staff';
            var roleTag = ui.formatRole(entry.role);
            var loginClock = ui.formatClock(entry.loggedInAt);
            var seenText = ui.formatRelSeen(entry.lastSeenAt);
            var loginTs = entry.loggedInAt ? Date.parse(entry.loggedInAt) : NaN;
            var sessionSec = (Number.isFinite(loginTs) && loginTs > 0) ? Math.max(0, Math.floor((Date.now() - loginTs) / 1000)) : null;
            var keteranganText = isSelf
              ? 'Sesi aktif Anda saat ini'
              : (isSameAccOtherSession
                ? 'Akun aktif di sesi/perangkat lain'
                : (isNew
                  ? 'Baru saja masuk dan aktif'
                  : (isStaff
                    ? 'Sedang aktif di portal pengajar/admin'
                    : 'Sedang aktif di portal siswa')));
            var cardCls = isSelf
              ? 'bg-indigo-50/60 border-indigo-200'
              : ((isMultiSession || isSameAccOtherSession)
                ? 'bg-amber-50/60 border-amber-300'
                : (isNew ? 'bg-emerald-50/70 border-emerald-300' : 'bg-slate-50/50 border-slate-200/80 hover:border-emerald-200'));
            var iconCls = isStaff
              ? 'bg-indigo-100/80 text-indigo-700 border-indigo-200'
              : 'bg-teal-100/80 text-teal-700 border-teal-200';
            var roleCls = isStaff
              ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
              : 'bg-teal-50 text-teal-700 border-teal-200';
            return '<div class="rounded-xl border p-3 flex items-start justify-between gap-2.5 transition-colors ' + cardCls + '">' +
              '<div class="flex items-start gap-2.5 min-w-0">' +
                '<div class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 border ' + iconCls + '">' +
                  '<i data-lucide="' + (isStaff ? 'shield-check' : 'graduation-cap') + '" class="w-4 h-4"></i>' +
                '</div>' +
                '<div class="min-w-0">' +
                  '<div class="flex flex-wrap items-center gap-1.5">' +
                    '<span class="text-xs font-bold text-slate-900 truncate max-w-[140px]">' + ui.escText(entry.name) + '</span>' +
                    (isSelf ? '<span class="px-1.5 py-0.5 rounded bg-indigo-600 text-white text-[9px] font-bold">Anda</span>' : '') +
                    (!isSelf && (isMultiSession || isSameAccOtherSession) ? '<span class="px-1.5 py-0.5 rounded bg-amber-600 text-white text-[9px] font-bold">Sesi Lain</span>' : '') +
                    (isNew ? '<span class="px-1.5 py-0.5 rounded bg-emerald-600 text-white text-[9px] font-bold">Baru</span>' : '') +
                  '</div>' +
                  '<div class="text-[11px] text-slate-600 truncate mt-0.5">Menu: <span class="font-medium text-slate-800">' + ui.escText(entry.activeMenuLabel || 'Dashboard') + '</span></div>' +
                  '<div class="flex flex-wrap items-center gap-1.5 text-[10px] text-slate-600 mt-1">' +
                    '<span class="font-medium text-slate-700 bg-white/90 border border-slate-200 px-1.5 py-0.5 rounded">Ket: ' + ui.escText(keteranganText) + '</span>' +
                    (isMultiSession ? '<span class="text-[9px] font-semibold text-amber-800 bg-amber-100 px-1.5 py-0.5 rounded border border-amber-200">' + sessionCount + ' Sesi Aktif</span>' : '') +
                  '</div>' +
                  '<div class="flex flex-wrap items-center gap-1.5 text-[10px] text-slate-500 mt-1">' +
                    '<i data-lucide="clock" class="w-3 h-3 shrink-0"></i>' +
                    '<span>' + ui.escText(seenText) + '</span>' +
                    (loginClock ? '<span>· Login ' + ui.escText(loginClock) + '</span>' : '') +
                    (sessionSec !== null ? '<span class="font-semibold text-emerald-700">· Aktif ' + ui.escText(ui.formatDuration(sessionSec)) + '</span>' : '') +
                  '</div>' +
                '</div>' +
              '</div>' +
              '<div class="flex flex-col items-end gap-1 shrink-0">' +
                '<span class="px-2 py-0.5 rounded-md text-[10px] font-semibold border ' + roleCls + '">' + ui.escText(roleTag) + '</span>' +
                (entry.className ? '<span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-mono">' + ui.escText(entry.className) + '</span>' : '') +
              '</div>' +
            '</div>';
          }).join('') +
        '</div>';
        var newScrollBox = gridEl.querySelector('.overflow-y-auto');
        if (newScrollBox && savedGridScrollTop > 0) {
          newScrollBox.scrollTop = savedGridScrollTop;
        }
      }
    }

    try {
      if (window.lucide && typeof window.lucide.createIcons === 'function') {
        window.lucide.createIcons();
      }
    } catch (e) {}
  }

  function renderDashHistory(data) {
    var ui = window.SKSD_PRESENCE_UI;
    if (!ui || !data) return;
    dashHistoryData = data;
    if (data.today) dashHistoryToday = data.today;

    var isToday = dashHistoryDate === dashHistoryToday;
    var badgeEl = document.getElementById('history-mode-badge');
    if (badgeEl) badgeEl.textContent = isToday ? 'Hari Ini' : 'Arsip Harian';

    var subEl = document.getElementById('history-date-subtitle');
    if (subEl) {
      subEl.textContent = ui.formatShortDate(dashHistoryDate) + ' · Catatan akun yang telah login beserta total lama waktu aktifnya';
    }

    var todayBtn = document.getElementById('history-today-btn');
    if (todayBtn) todayBtn.classList.toggle('hidden', isToday);

    var dateInput = document.getElementById('history-date-input');
    if (dateInput) {
      dateInput.value = dashHistoryDate;
      dateInput.max = dashHistoryToday;
    }

    var availDates = Array.isArray(data.availableDates) ? data.availableDates : [];
    var dateSelect = document.getElementById('history-date-select');
    if (dateSelect) {
      if (availDates.length > 1) {
        dateSelect.classList.remove('hidden');
        dateSelect.innerHTML = availDates.map(function (d) {
          return '<option value="' + ui.escText(d) + '"' + (d === dashHistoryDate ? ' selected' : '') + '>' +
            ui.escText(d === dashHistoryToday ? (d + ' (Hari Ini)') : d) +
          '</option>';
        }).join('');
      } else {
        dateSelect.classList.add('hidden');
      }
    }

    var summary = data.summary || {};
    var kpiTotal = document.getElementById('history-kpi-total');
    var kpiOnline = document.getElementById('history-kpi-online');
    var kpiStaff = document.getElementById('history-kpi-staff');
    var kpiStudent = document.getElementById('history-kpi-student');
    var kpiDur = document.getElementById('history-kpi-duration');
    if (kpiTotal) kpiTotal.textContent = String(summary.totalAccounts || 0);
    if (kpiOnline) kpiOnline.textContent = String(summary.currentlyOnline || 0);
    if (kpiStaff) kpiStaff.textContent = String(summary.staffCount || 0);
    if (kpiStudent) kpiStudent.textContent = String(summary.studentCount || 0);
    if (kpiDur) kpiDur.textContent = ui.formatDuration(summary.totalActiveSeconds || 0);

    var entries = Array.isArray(data.entries) ? data.entries : [];
    var clearDayBtn = document.getElementById('history-clear-day-btn');
    if (clearDayBtn) clearDayBtn.classList.toggle('hidden', entries.length === 0);
    var staffEntries = entries.filter(function (e) { return e.portal === 'staff'; });
    var studentEntries = entries.filter(function (e) { return e.portal === 'student'; });

    var allTabCnt = document.getElementById('history-tab-all-cnt');
    var staffTabCnt = document.getElementById('history-tab-staff-cnt');
    var stuTabCnt = document.getElementById('history-tab-student-cnt');
    if (allTabCnt) allTabCnt.textContent = String(entries.length);
    if (staffTabCnt) staffTabCnt.textContent = String(staffEntries.length);
    if (stuTabCnt) stuTabCnt.textContent = String(studentEntries.length);

    var base = dashHistoryTab === 'staff'
      ? staffEntries
      : (dashHistoryTab === 'student' ? studentEntries : entries);
    var q = dashHistorySearch.trim().toLowerCase();
    var filtered = q ? base.filter(function (e) {
      return String(e.name || '').toLowerCase().includes(q)
        || String(e.username || '').toLowerCase().includes(q)
        || ui.formatRole(e.role).toLowerCase().includes(q)
        || String(e.className || '').toLowerCase().includes(q)
        || String(e.lastMenuLabel || '').toLowerCase().includes(q);
    }) : base;

    var wrapEl = document.getElementById('history-table-wrap');
    if (wrapEl) {
      if (filtered.length === 0) {
        wrapEl.innerHTML = '<div class="py-8 text-center text-xs text-slate-500 bg-slate-50/60 rounded-xl border border-slate-200/70">' +
          (q ? 'Tidak ada catatan login yang cocok dengan pencarian pada tanggal ini.' : 'Belum ada catatan akun yang login pada tanggal ini.') +
        '</div>';
      } else {
        wrapEl.innerHTML = '<div class="overflow-x-auto border border-slate-200/80 rounded-xl">' +
          '<table class="w-full text-left border-collapse text-xs">' +
            '<thead>' +
              '<tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-semibold text-slate-600 uppercase tracking-wider">' +
                '<th class="py-2.5 px-3.5">Akun &amp; Peran</th>' +
                '<th class="py-2.5 px-3.5">Status</th>' +
                '<th class="py-2.5 px-3.5">Waktu Login</th>' +
                '<th class="py-2.5 px-3.5">Lama Aktif</th>' +
                '<th class="py-2.5 px-3.5">Keterangan Waktu</th>' +
                '<th class="py-2.5 px-3.5 text-right">Aksi</th>' +
              '</tr>' +
            '</thead>' +
            '<tbody class="divide-y divide-slate-100">' +
              filtered.map(function (item) {
                var isStaff = item.portal === 'staff';
                var roleTag = ui.formatRole(item.role);
                var firstClock = ui.formatClock(item.firstLoginAt) || '-';
                var lastClock = ui.formatClock(item.lastSeenAt) || '-';
                var durationText = ui.formatDuration(item.activeSeconds);
                var loginCount = Number(item.loginCount || 1);
                var countSuffix = loginCount > 1 ? (', ' + loginCount + 'x login') : '';
                var timeNote = item.isOnline
                  ? ('Sedang aktif selama ' + durationText + ' (masuk pukul ' + firstClock + ' WIB' + countSuffix + ')')
                  : ('Telah aktif selama ' + durationText + ' (masuk ' + firstClock + ' WIB – terakhir ' + lastClock + ' WIB' + countSuffix + ')');
                var iconWrap = isStaff
                  ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                  : 'bg-teal-50 text-teal-700 border-teal-200';
                var roleBadge = isStaff
                  ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                  : 'bg-teal-50 text-teal-700 border-teal-200';

                return '<tr class="' + (item.isOnline ? 'bg-emerald-50/35 hover:bg-emerald-50/60' : 'hover:bg-slate-50/70') + '">' +
                  '<td class="py-2.5 px-3.5 align-top">' +
                    '<div class="flex items-start gap-2.5">' +
                      '<div class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0 border mt-0.5 ' + iconWrap + '">' +
                        '<i data-lucide="' + (isStaff ? 'shield-check' : 'graduation-cap') + '" class="w-3.5 h-3.5"></i>' +
                      '</div>' +
                      '<div class="min-w-0">' +
                        '<div class="font-semibold text-slate-900 truncate max-w-[200px]">' + ui.escText(item.name) + '</div>' +
                        '<div class="flex flex-wrap items-center gap-1.5 mt-0.5">' +
                          '<span class="px-1.5 py-0.5 rounded text-[10px] font-semibold border ' + roleBadge + '">' + ui.escText(roleTag) + '</span>' +
                          (item.className ? '<span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-mono">' + ui.escText(item.className) + '</span>' : '') +
                          (item.username ? '<span class="text-[10px] text-slate-500 font-mono">@' + ui.escText(item.username) + '</span>' : '') +
                        '</div>' +
                      '</div>' +
                    '</div>' +
                  '</td>' +
                  '<td class="py-2.5 px-3.5 align-top whitespace-nowrap">' +
                    (item.isOnline
                      ? '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 border border-emerald-200 text-[11px] font-semibold"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>Sedang Aktif</span>'
                      : '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 border border-slate-200 text-[11px] font-medium"><span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>Sudah Keluar</span>') +
                    (item.lastMenuLabel ? '<div class="text-[10px] text-slate-500 mt-1 truncate max-w-[140px]">Menu: ' + ui.escText(item.lastMenuLabel) + '</div>' : '') +
                  '</td>' +
                  '<td class="py-2.5 px-3.5 align-top whitespace-nowrap font-mono tabular-nums text-[11px] text-slate-700">' +
                    '<div>Masuk: ' + ui.escText(firstClock) + '</div>' +
                    '<div class="text-slate-500 mt-0.5">' + (item.isOnline ? 'Aktif sekarang' : ('Keluar: ' + ui.escText(lastClock))) + '</div>' +
                  '</td>' +
                  '<td class="py-2.5 px-3.5 align-top whitespace-nowrap">' +
                    '<div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-800 font-semibold text-xs">' +
                      '<i data-lucide="clock" class="w-3.5 h-3.5 shrink-0"></i>' +
                      '<span>' + ui.escText(durationText) + '</span>' +
                    '</div>' +
                    '<div class="text-[10px] text-slate-500 mt-1">' + loginCount + 'x sesi login</div>' +
                  '</td>' +
                  '<td class="py-2.5 px-3.5 align-top text-slate-700 min-w-[230px]">' +
                    '<p class="text-xs leading-relaxed">' + ui.escText(timeNote) + '</p>' +
                  '</td>' +
                  '<td class="py-2.5 px-3.5 align-top text-right whitespace-nowrap">' +
                    '<button type="button" data-del-acc="' + ui.escText(item.accountKey || '') + '" data-del-name="' + ui.escText(item.name || '') + '" ' +
                      'onclick="dashHistoryPromptDelete(this.getAttribute(\'data-del-acc\'), this.getAttribute(\'data-del-name\'))" ' +
                      'aria-label="Hapus riwayat ' + ui.escText(item.name || '') + '" ' +
                      'class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition-colors cursor-pointer">' +
                      '<i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0"></i>' +
                      '<span>Hapus</span>' +
                    '</button>' +
                  '</td>' +
                '</tr>';
              }).join('') +
            '</tbody>' +
          '</table>' +
        '</div>';
      }
    }

    try {
      if (window.lucide && typeof window.lucide.createIcons === 'function') {
        window.lucide.createIcons();
      }
    } catch (e) {}
  }

  function loadDashHistory(silent) {
    if (!window.SKSD || typeof window.SKSD.getPresenceHistory !== 'function') return Promise.resolve();
    if (!silent) {
      dashHistoryLoading = true;
      var iconEl = document.getElementById('history-refresh-icon');
      if (iconEl) iconEl.classList.add('animate-spin');
    }
    var errEl = document.getElementById('history-error-box');
    if (errEl && !silent) {
      errEl.classList.add('hidden');
      errEl.textContent = '';
    }
    return window.SKSD.getPresenceHistory(dashHistoryDate)
      .then(function (res) {
        renderDashHistory(res);
      })
      .catch(function (err) {
        if (!silent && errEl) {
          errEl.textContent = (err && err.message) ? err.message : 'Gagal memuat riwayat login harian.';
          errEl.classList.remove('hidden');
        }
      })
      .finally(function () {
        if (!silent) {
          dashHistoryLoading = false;
          var iconEl = document.getElementById('history-refresh-icon');
          if (iconEl) iconEl.classList.remove('animate-spin');
        }
      });
  }

  window.__SKSD_RENDER_DASH_PRESENCE = renderDashPresence;

  window.dashPresenceSetTab = function (tab) {
    dashPresenceTab = tab || 'all';
    document.querySelectorAll('[data-dash-ptab]').forEach(function (btn) {
      var val = btn.getAttribute('data-dash-ptab');
      var active = val === dashPresenceTab;
      if (active) {
        btn.className = 'px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer bg-white shadow-2xs ' +
          (val === 'staff' ? 'text-indigo-700' : (val === 'student' ? 'text-teal-700' : 'text-slate-900'));
      } else {
        btn.className = 'px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer text-slate-600 ' +
          (val === 'staff' ? 'hover:text-indigo-700' : (val === 'student' ? 'hover:text-teal-700' : 'hover:text-slate-900'));
      }
    });
    if (window.__SKSD_PRESENCE) renderDashPresence(window.__SKSD_PRESENCE);
  };

  window.dashPresenceSetSearch = function (val) {
    dashPresenceSearch = String(val || '');
    var clearBtn = document.getElementById('dash-presence-search-clear');
    if (clearBtn) clearBtn.classList.toggle('hidden', dashPresenceSearch.trim() === '');
    if (window.__SKSD_PRESENCE) renderDashPresence(window.__SKSD_PRESENCE);
  };

  window.dashPresenceClearSearch = function () {
    var inp = document.getElementById('dash-presence-search');
    if (inp) inp.value = '';
    window.dashPresenceSetSearch('');
  };

  window.dashPresenceToggleExpand = function () {
    dashPresenceExpanded = !dashPresenceExpanded;
    var body = document.getElementById('dash-presence-body');
    var summaryBar = document.getElementById('dash-presence-summary-bar');
    var btn = document.getElementById('dash-presence-toggle-btn');
    var lbl = document.getElementById('dash-presence-toggle-label');
    if (body) body.classList.toggle('hidden', !dashPresenceExpanded);
    if (summaryBar) summaryBar.classList.toggle('border-b', dashPresenceExpanded);
    if (summaryBar) summaryBar.classList.toggle('border-emerald-100/70', dashPresenceExpanded);
    if (btn) btn.setAttribute('aria-label', dashPresenceExpanded ? 'Sembunyikan daftar akun aktif' : 'Tampilkan daftar akun aktif');
    if (lbl) lbl.textContent = dashPresenceExpanded ? 'Sembunyikan Rincian Akun Aktif' : 'Lihat Rincian Akun Aktif';
  };

  window.dashHistoryChangeDate = function (dateStr) {
    if (!dateStr || !/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) return;
    dashHistoryDate = dateStr;
    loadDashHistory(false);
  };

  window.dashHistoryGoToday = function () {
    dashHistoryDate = dashHistoryToday;
    loadDashHistory(false);
  };

  window.dashHistoryRefresh = function () {
    loadDashHistory(false);
  };

  window.dashHistorySetTab = function (tab) {
    dashHistoryTab = tab || 'all';
    document.querySelectorAll('[data-history-tab]').forEach(function (btn) {
      var val = btn.getAttribute('data-history-tab');
      var active = val === dashHistoryTab;
      if (active) {
        btn.className = 'px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer bg-white shadow-2xs ' +
          (val === 'staff' ? 'text-indigo-700' : (val === 'student' ? 'text-teal-700' : 'text-slate-900'));
      } else {
        btn.className = 'px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer text-slate-600 ' +
          (val === 'staff' ? 'hover:text-indigo-700' : (val === 'student' ? 'hover:text-teal-700' : 'hover:text-slate-900'));
      }
    });
    if (dashHistoryData) renderDashHistory(dashHistoryData);
  };

  window.dashHistorySetSearch = function (val) {
    dashHistorySearch = String(val || '');
    var clearBtn = document.getElementById('history-search-clear');
    if (clearBtn) clearBtn.classList.toggle('hidden', dashHistorySearch.trim() === '');
    if (dashHistoryData) renderDashHistory(dashHistoryData);
  };

  window.dashHistoryClearSearch = function () {
    var inp = document.getElementById('history-search-input');
    if (inp) inp.value = '';
    window.dashHistorySetSearch('');
  };

  window.dashHistoryPromptDelete = function (accountKey, displayName) {
    if (dashHistoryDeleting) return;
    var ui = window.SKSD_PRESENCE_UI;
    var modal = document.getElementById('history-delete-modal');
    var titleEl = document.getElementById('history-delete-title');
    var descEl = document.getElementById('history-delete-desc');
    var accKey = String(accountKey || '');
    var nameStr = String(displayName || '');
    dashHistoryDeleteTarget = { accountKey: accKey, name: nameStr };

    var dateLabel = ui ? ui.formatShortDate(dashHistoryDate) : dashHistoryDate;
    var entryCount = (dashHistoryData && Array.isArray(dashHistoryData.entries)) ? dashHistoryData.entries.length : 0;

    if (titleEl) {
      titleEl.textContent = accKey ? 'Hapus Riwayat Login Akun?' : 'Hapus Semua Riwayat Tanggal Ini?';
    }
    if (descEl) {
      descEl.textContent = accKey
        ? ('Catatan riwayat login untuk "' + (nameStr || 'akun ini') + '" pada tanggal ' + dateLabel + ' akan dihapus permanen.')
        : ('Seluruh ' + entryCount + ' catatan riwayat login pada tanggal ' + dateLabel + ' akan dihapus permanen.');
    }
    if (modal) modal.classList.remove('hidden');
    try {
      if (window.lucide && typeof window.lucide.createIcons === 'function') {
        window.lucide.createIcons();
      }
    } catch (e) {}
  };

  window.dashHistoryCloseDeleteModal = function () {
    if (dashHistoryDeleting) return;
    dashHistoryDeleteTarget = null;
    var modal = document.getElementById('history-delete-modal');
    if (modal) modal.classList.add('hidden');
  };

  window.dashHistoryConfirmDelete = function () {
    if (!dashHistoryDeleteTarget || dashHistoryDeleting) return;
    if (!window.SKSD || typeof window.SKSD.deletePresenceHistory !== 'function') return;

    dashHistoryDeleting = true;
    var confirmBtn = document.getElementById('history-delete-confirm');
    var cancelBtn = document.getElementById('history-delete-cancel');
    var confirmLbl = document.getElementById('history-delete-confirm-label');
    if (confirmBtn) confirmBtn.disabled = true;
    if (cancelBtn) cancelBtn.disabled = true;
    if (confirmLbl) confirmLbl.textContent = 'Menghapus...';

    var errEl = document.getElementById('history-error-box');
    if (errEl) {
      errEl.classList.add('hidden');
      errEl.textContent = '';
    }

    window.SKSD.deletePresenceHistory(dashHistoryDate, dashHistoryDeleteTarget.accountKey || '')
      .then(function (res) {
        dashHistoryDeleting = false;
        dashHistoryDeleteTarget = null;
        var modal = document.getElementById('history-delete-modal');
        if (modal) modal.classList.add('hidden');
        if (res && res.history) {
          renderDashHistory(res.history);
        } else {
          loadDashHistory(true);
        }
      })
      .catch(function (err) {
        dashHistoryDeleting = false;
        dashHistoryDeleteTarget = null;
        var modal = document.getElementById('history-delete-modal');
        if (modal) modal.classList.add('hidden');
        if (errEl) {
          errEl.textContent = (err && err.message) ? err.message : 'Gagal menghapus riwayat login harian.';
          errEl.classList.remove('hidden');
        }
      })
      .finally(function () {
        if (confirmBtn) confirmBtn.disabled = false;
        if (cancelBtn) cancelBtn.disabled = false;
        if (confirmLbl) confirmLbl.textContent = 'Ya, Hapus';
      });
  };

  var dashPresenceCountdown = 5;

  function updateDashCountdownDom() {
    var el = document.getElementById('dash-presence-countdown-num');
    if (el) el.textContent = String(dashPresenceCountdown);
  }

  window.addEventListener('sksd:presence-rendered', function (ev) {
    dashPresenceCountdown = 5;
    updateDashCountdownDom();
    if (ev && ev.detail && ev.detail.summary) {
      if (Array.isArray(ev.detail.newlyJoined)) {
        window.__SKSD_NEWLY_JOINED = ev.detail.newlyJoined;
      }
      renderDashPresence(ev.detail.summary);
    }
  });

  window.addEventListener('sksd:presence-updated', function (ev) {
    dashPresenceCountdown = 5;
    updateDashCountdownDom();
    if (!window.__SKSD_LAYOUT_PRESENCE_READY && ev && ev.detail) {
      renderDashPresence(ev.detail);
    }
  });

  if (window.__SKSD_DASH_COUNTDOWN_TIMER) {
    window.clearInterval(window.__SKSD_DASH_COUNTDOWN_TIMER);
  }
  window.__SKSD_DASH_COUNTDOWN_TIMER = window.setInterval(function () {
    if (dashPresenceCountdown <= 1) {
      dashPresenceCountdown = 5;
      updateDashCountdownDom();
      var lastAt = Number(window.__SKSD_LAST_PRESENCE_AT || 0);
      if (Date.now() - lastAt >= 4800 && window.SKSD) {
        if (typeof window.SKSD.triggerPresenceSync === 'function') {
          window.SKSD.triggerPresenceSync().catch(function () {});
        } else if (typeof window.SKSD.refreshPresence === 'function') {
          window.SKSD.refreshPresence().catch(function () {});
        }
      }
      if (dashHistoryDate === dashHistoryToday) {
        loadDashHistory(true);
      }
      return;
    }
    dashPresenceCountdown -= 1;
    updateDashCountdownDom();
  }, 1000);

  if (window.__SKSD_PRESENCE) {
    renderDashPresence(window.__SKSD_PRESENCE);
  } else if (window.SKSD && typeof window.SKSD.refreshPresence === 'function') {
    window.SKSD.refreshPresence().catch(function () {});
  }
  loadDashHistory(false);
})();
</script>
