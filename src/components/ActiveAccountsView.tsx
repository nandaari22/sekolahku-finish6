import { useCallback, useEffect, useMemo, useState } from 'react';
import {
  Bell,
  Calendar,
  Clock,
  GraduationCap,
  History,
  RefreshCw,
  Search,
  ShieldCheck,
  Trash2,
  UserCheck,
  Users,
  X,
} from 'lucide-react';
import { api } from '../api.ts';
import type {
  ClassRoom,
  DailyPresenceHistoryResponse,
  OnlinePresenceEntry,
  OnlinePresenceResponse,
  UserAccount,
} from '../types.ts';
import {
  formatClockTime,
  formatDurationIndo,
  formatIndoDateShort,
  formatPresenceRoleLabel,
  formatRelativeSeen,
  getPresenceAccountKey,
  getPresenceEntryKey,
  isSamePresenceAccount,
  isSelfPresenceEntry,
} from '../utils/presenceHelpers.ts';

interface ActiveAccountsViewProps {
  classes?: ClassRoom[];
  currentUser?: UserAccount | null;
  presence?: OnlinePresenceResponse | null;
  presenceLoading?: boolean;
  onShowActiveUsersNotif?: () => void;
  newlyJoinedUsers?: OnlinePresenceEntry[];
}

function getTodayJakartaDateStr(): string {
  try {
    return new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Jakarta',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
    }).format(new Date());
  } catch {
    return new Date(Date.now() + 7 * 3600 * 1000).toISOString().slice(0, 10);
  }
}

export function ActiveAccountsView({
  classes = [],
  currentUser,
  presence,
  presenceLoading = false,
  onShowActiveUsersNotif,
  newlyJoinedUsers = [],
}: ActiveAccountsViewProps) {
  const [presenceTab, setPresenceTab] = useState<'all' | 'staff' | 'student'>('all');
  const [presenceSearch, setPresenceSearch] = useState('');
  const [presenceExpanded, setPresenceExpanded] = useState(false);
  const [presenceCountdown, setPresenceCountdown] = useState(5);

  const [selectedDate, setSelectedDate] = useState<string>(() => getTodayJakartaDateStr());
  const [historyData, setHistoryData] = useState<DailyPresenceHistoryResponse | null>(null);
  const [historyLoading, setHistoryLoading] = useState(false);
  const [historyError, setHistoryError] = useState('');
  const [historyTab, setHistoryTab] = useState<'all' | 'staff' | 'student'>('all');
  const [historySearch, setHistorySearch] = useState('');
  const [deleteTarget, setDeleteTarget] = useState<{ accountKey?: string; name?: string } | null>(null);
  const [deletingHistory, setDeletingHistory] = useState(false);

  useEffect(() => {
    setPresenceCountdown(5);
  }, [presence?.updatedAt]);

  useEffect(() => {
    const timer = window.setInterval(() => {
      setPresenceCountdown((prev) => (prev <= 1 ? 5 : prev - 1));
    }, 1000);
    return () => window.clearInterval(timer);
  }, []);

  const loadHistory = useCallback(async (dateStr: string, silent = false) => {
    if (!silent) setHistoryLoading(true);
    setHistoryError('');
    try {
      const res = await api.getPresenceHistory(dateStr);
      setHistoryData(res);
    } catch (err) {
      if (!silent) {
        setHistoryError(err instanceof Error ? err.message : 'Gagal memuat riwayat login harian.');
      }
    } finally {
      if (!silent) setHistoryLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadHistory(selectedDate);
  }, [selectedDate, loadHistory]);

  const handleConfirmDeleteHistory = useCallback(async () => {
    if (!deleteTarget || deletingHistory) return;
    setDeletingHistory(true);
    setHistoryError('');
    try {
      const res = await api.deletePresenceHistory({
        date: selectedDate,
        accountKey: deleteTarget.accountKey,
      });
      if (res.history) {
        setHistoryData(res.history);
      } else {
        await loadHistory(selectedDate, true);
      }
      setDeleteTarget(null);
    } catch (err) {
      setHistoryError(err instanceof Error ? err.message : 'Gagal menghapus riwayat login harian.');
      setDeleteTarget(null);
    } finally {
      setDeletingHistory(false);
    }
  }, [deleteTarget, deletingHistory, selectedDate, loadHistory]);

  const todayStr = historyData?.today || getTodayJakartaDateStr();
  const isViewingToday = selectedDate === todayStr;

  useEffect(() => {
    if (!isViewingToday) return;
    const timer = window.setInterval(() => {
      void loadHistory(selectedDate, true);
    }, 5000);
    return () => window.clearInterval(timer);
  }, [isViewingToday, selectedDate, loadHistory]);

  const newlyJoinedKeySet = useMemo(
    () => new Set(newlyJoinedUsers.map((entry) => getPresenceEntryKey(entry))),
    [newlyJoinedUsers]
  );

  const allActiveAccounts = useMemo(() => {
    const combined = [...(presence?.staff || []), ...(presence?.student || [])];
    return combined.sort((a, b) => {
      const aSelf = isSelfPresenceEntry(a, currentUser, classes, presence?.clientIp) ? 1 : 0;
      const bSelf = isSelfPresenceEntry(b, currentUser, classes, presence?.clientIp) ? 1 : 0;
      if (aSelf !== bSelf) return bSelf - aSelf;
      return (Date.parse(b.lastSeenAt || '') || 0) - (Date.parse(a.lastSeenAt || '') || 0);
    });
  }, [presence?.staff, presence?.student, presence?.clientIp, currentUser, classes]);

  const accountSessionCountMap = useMemo(() => {
    const counts = new Map<string, number>();
    for (const entry of allActiveAccounts) {
      const accKey = getPresenceAccountKey(entry);
      counts.set(accKey, (counts.get(accKey) || 0) + 1);
    }
    return counts;
  }, [allActiveAccounts]);

  const activeStaffCount = presence?.staff.length ?? 0;
  const activeStudentCount = presence?.student.length ?? 0;
  const totalActiveCount = presence?.totalOnline ?? allActiveAccounts.length;

  const filteredActiveAccounts = useMemo(() => {
    const base =
      presenceTab === 'staff'
        ? allActiveAccounts.filter((e) => e.portal === 'staff')
        : presenceTab === 'student'
        ? allActiveAccounts.filter((e) => e.portal === 'student')
        : allActiveAccounts;
    const q = presenceSearch.trim().toLowerCase();
    if (!q) return base;
    return base.filter((e) => {
      const roleLabel = formatPresenceRoleLabel(e.role).toLowerCase();
      return (
        e.name.toLowerCase().includes(q) ||
        roleLabel.includes(q) ||
        (e.className || '').toLowerCase().includes(q) ||
        (e.activeMenuLabel || '').toLowerCase().includes(q)
      );
    });
  }, [allActiveAccounts, presenceTab, presenceSearch]);

  const historyEntries = historyData?.entries || [];
  const historyStaffCount = useMemo(
    () => historyEntries.filter((e) => e.portal === 'staff').length,
    [historyEntries]
  );
  const historyStudentCount = useMemo(
    () => historyEntries.filter((e) => e.portal === 'student').length,
    [historyEntries]
  );

  const filteredHistoryEntries = useMemo(() => {
    const base =
      historyTab === 'staff'
        ? historyEntries.filter((e) => e.portal === 'staff')
        : historyTab === 'student'
        ? historyEntries.filter((e) => e.portal === 'student')
        : historyEntries;
    const q = historySearch.trim().toLowerCase();
    if (!q) return base;
    return base.filter((e) => {
      const roleLabel = formatPresenceRoleLabel(e.role).toLowerCase();
      return (
        e.name.toLowerCase().includes(q) ||
        (e.username || '').toLowerCase().includes(q) ||
        roleLabel.includes(q) ||
        (e.className || '').toLowerCase().includes(q) ||
        (e.lastMenuLabel || '').toLowerCase().includes(q)
      );
    });
  }, [historyEntries, historyTab, historySearch]);

  const availableDates = historyData?.availableDates || [todayStr];

  return (
    <div className="space-y-6">
      {/* Bagian 1: Pemberitahuan Akun Sedang Aktif Saat Ini */}
      <section
        aria-label="Notifikasi Akun Sedang Login (Aktif Saat Ini)"
        className="bg-white border border-emerald-200/80 rounded-2xl overflow-hidden shadow-xs"
      >
        <div className="px-5 py-3.5 bg-gradient-to-r from-emerald-50/85 via-teal-50/50 to-white border-b border-emerald-100 flex flex-wrap items-center justify-between gap-3">
          <div className="flex items-start gap-3 min-w-0">
            <span className="p-2 rounded-xl bg-emerald-100 text-emerald-700 shrink-0 mt-0.5 relative">
              <UserCheck className="w-4 h-4" />
              <span className="absolute -top-0.5 -right-0.5 flex h-2.5 w-2.5">
                <span className="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75" />
                <span className="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500 border border-white" />
              </span>
            </span>
            <div className="min-w-0">
              <div className="flex flex-wrap items-center gap-2">
                <h2 className="text-sm sm:text-base font-semibold text-slate-900">
                  Pemberitahuan Akun Sedang Aktif Saat Ini
                </h2>
                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-100/90 border border-emerald-200 text-[11px] font-bold font-mono tabular-nums text-emerald-800">
                  <span className="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse" />
                  {totalActiveCount} Aktif
                </span>
              </div>
              <p className="text-xs text-slate-600 mt-0.5 truncate">
                {currentUser
                  ? `Anda login sebagai ${currentUser.name} (${formatPresenceRoleLabel(currentUser.role)}) · `
                  : ''}
                {activeStaffCount} Pengajar/Admin · {activeStudentCount} Peserta Didik · Status aktif terpantau
              </p>
              <div className="mt-2 flex flex-wrap items-center gap-2">
                <button
                  type="button"
                  onClick={() => setPresenceExpanded((prev) => !prev)}
                  className="inline-flex items-center gap-1.5 px-3 py-1 text-xs font-semibold text-emerald-800 bg-emerald-100/90 hover:bg-emerald-200 border border-emerald-300/80 rounded-lg transition-colors cursor-pointer shadow-xs"
                >
                  <UserCheck className="w-3.5 h-3.5 shrink-0" />
                  <span>{presenceExpanded ? 'Sembunyikan Rincian Akun Aktif' : 'Lihat Rincian Akun Aktif'}</span>
                </button>
                {onShowActiveUsersNotif && (
                  <button
                    type="button"
                    onClick={onShowActiveUsersNotif}
                    className="inline-flex items-center gap-1.5 px-3 py-1 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 rounded-lg transition-colors cursor-pointer shadow-xs"
                  >
                    <Bell className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                    <span>Buka Pemberitahuan Sesi</span>
                  </button>
                )}
                <span
                  title="Membaca ulang data akun aktif otomatis setiap 5 detik"
                  className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-emerald-200/90 text-[11px] font-mono tabular-nums font-semibold text-emerald-700"
                >
                  <span className="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse shrink-0" />
                  <span>Auto {presenceCountdown}d</span>
                </span>
              </div>
            </div>
          </div>
        </div>

        {/* Ringkasan Cepat Siapa Saja yang Aktif */}
        <div className={`px-5 py-3 bg-emerald-50/35 space-y-2 ${presenceExpanded ? 'border-b border-emerald-100/70' : ''}`}>
          {newlyJoinedUsers.length > 0 && (
            <div
              role="status"
              className="flex flex-wrap items-center gap-2 px-3 py-2 rounded-xl bg-emerald-100/80 border border-emerald-200 text-xs text-emerald-950"
            >
              <Bell className="w-3.5 h-3.5 text-emerald-700 shrink-0" />
              <span className="font-semibold">Akun baru aktif:</span>
              <span>
                {newlyJoinedUsers
                  .map(
                    (u) =>
                      `${u.name} (${formatPresenceRoleLabel(u.role)}${u.className ? ` · ${u.className}` : ''}${u.activeMenuLabel ? ` · Membuka ${u.activeMenuLabel}` : ''})`
                  )
                  .join(', ')}
              </span>
            </div>
          )}

          <div className="flex flex-wrap items-center gap-1.5 text-xs">
            <span className="font-semibold text-slate-700 mr-1">Sedang aktif saat ini:</span>
            {allActiveAccounts.length > 0 ? (
              allActiveAccounts.map((entry, idx) => {
                const isSelf = isSelfPresenceEntry(entry, currentUser, classes, presence?.clientIp);
                const isSameAccOtherSession =
                  !isSelf && isSamePresenceAccount(entry, currentUser, classes);
                const sessionCount = accountSessionCountMap.get(getPresenceAccountKey(entry)) || 1;
                const isMultiSession = sessionCount > 1;
                const roleTag = formatPresenceRoleLabel(entry.role);
                const statusNote = isSelf
                  ? 'Sesi Anda'
                  : isSameAccOtherSession
                  ? 'Sesi lain'
                  : entry.activeMenuLabel
                  ? `Membuka ${entry.activeMenuLabel}`
                  : 'Sedang aktif';
                return (
                  <span
                    key={`summary-chip-${getPresenceEntryKey(entry)}-${idx}`}
                    title={`Keterangan: ${statusNote}`}
                    className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-[11px] font-medium ${
                      isSelf
                        ? 'bg-indigo-50 border-indigo-200 text-indigo-900 font-semibold'
                        : isMultiSession || isSameAccOtherSession
                        ? 'bg-amber-50/80 border-amber-300 text-amber-950 font-semibold'
                        : entry.portal === 'staff'
                        ? 'bg-white border-emerald-200/80 text-slate-800'
                        : 'bg-teal-50/70 border-teal-200/80 text-teal-950'
                    }`}
                  >
                    <span
                      className={`w-1.5 h-1.5 rounded-full shrink-0 ${
                        entry.portal === 'staff' ? 'bg-emerald-500' : 'bg-teal-500'
                      }`}
                    />
                    <span className="truncate max-w-[140px]">{entry.name}</span>
                    <span className="text-[10px] text-slate-500">
                      ({roleTag}
                      {entry.className ? ` · ${entry.className}` : ''})
                    </span>
                    {isSelf && (
                      <span className="px-1 py-0.5 rounded bg-indigo-600 text-white text-[9px] font-bold">
                        Anda
                      </span>
                    )}
                    {!isSelf && (isMultiSession || isSameAccOtherSession) && (
                      <span className="px-1 py-0.5 rounded bg-amber-600 text-white text-[9px] font-bold">
                        Sesi Lain
                      </span>
                    )}
                  </span>
                );
              })
            ) : (
              <span className="text-xs text-slate-500 italic">
                {presenceLoading ? 'Memeriksa akun yang sedang aktif...' : 'Belum ada akun aktif terdeteksi.'}
              </span>
            )}
          </div>
        </div>

        {presenceExpanded && (
          <div className="p-4 sm:p-5 space-y-3.5">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
              <div className="inline-flex items-center gap-1 bg-slate-100 p-1 rounded-xl self-start">
                <button
                  type="button"
                  onClick={() => setPresenceTab('all')}
                  className={`px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer ${
                    presenceTab === 'all'
                      ? 'bg-white text-slate-900 shadow-2xs'
                      : 'text-slate-600 hover:text-slate-900'
                  }`}
                >
                  Semua ({totalActiveCount})
                </button>
                <button
                  type="button"
                  onClick={() => setPresenceTab('staff')}
                  className={`px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer ${
                    presenceTab === 'staff'
                      ? 'bg-white text-indigo-700 shadow-2xs'
                      : 'text-slate-600 hover:text-indigo-700'
                  }`}
                >
                  Pengajar &amp; Admin ({activeStaffCount})
                </button>
                <button
                  type="button"
                  onClick={() => setPresenceTab('student')}
                  className={`px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer ${
                    presenceTab === 'student'
                      ? 'bg-white text-teal-700 shadow-2xs'
                      : 'text-slate-600 hover:text-teal-700'
                  }`}
                >
                  Peserta Didik ({activeStudentCount})
                </button>
              </div>

              {(allActiveAccounts.length >= 4 || presenceSearch.trim() !== '') && (
                <div className="relative sm:w-64">
                  <Search className="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                  <input
                    type="text"
                    value={presenceSearch}
                    onChange={(e) => setPresenceSearch(e.target.value)}
                    placeholder="Cari nama, peran, kelas, menu..."
                    aria-label="Cari akun sedang aktif"
                    className="w-full pl-8 pr-7 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-500 text-slate-800"
                  />
                  {presenceSearch && (
                    <button
                      type="button"
                      onClick={() => setPresenceSearch('')}
                      aria-label="Bersihkan pencarian akun aktif"
                      className="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 cursor-pointer"
                    >
                      <X className="w-3.5 h-3.5" />
                    </button>
                  )}
                </div>
              )}
            </div>

            {filteredActiveAccounts.length > 0 ? (
              <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-2.5 max-h-72 overflow-y-auto pr-1">
                {filteredActiveAccounts.map((entry, idx) => {
                  const key = getPresenceEntryKey(entry);
                  const sessionCount = accountSessionCountMap.get(getPresenceAccountKey(entry)) || 1;
                  const isMultiSession = sessionCount > 1;
                  const isSelf = isSelfPresenceEntry(entry, currentUser, classes, presence?.clientIp);
                  const isSameAccOtherSession =
                    !isSelf && isSamePresenceAccount(entry, currentUser, classes);
                  const isNew = !isSelf && newlyJoinedKeySet.has(key);
                  const isStaff = entry.portal === 'staff';
                  const roleTag = formatPresenceRoleLabel(entry.role);
                  const loginClock = formatClockTime(entry.loggedInAt);
                  const seenText = formatRelativeSeen(entry.lastSeenAt);
                  const loginTs = entry.loggedInAt ? Date.parse(entry.loggedInAt) : NaN;
                  const sessionActiveSec =
                    !Number.isNaN(loginTs) && loginTs > 0
                      ? Math.max(0, Math.floor((Date.now() - loginTs) / 1000))
                      : null;
                  const keteranganText = isSelf
                    ? 'Sesi aktif Anda saat ini'
                    : isSameAccOtherSession
                    ? 'Akun aktif di sesi/perangkat lain'
                    : isNew
                    ? 'Baru saja masuk dan aktif'
                    : isStaff
                    ? 'Sedang aktif di portal pengajar/admin'
                    : 'Sedang aktif di portal siswa';

                  return (
                    <div
                      key={`dash-active-${key}-${idx}`}
                      className={`rounded-xl border p-3 flex items-start justify-between gap-2.5 transition-colors ${
                        isSelf
                          ? 'bg-indigo-50/60 border-indigo-200'
                          : isMultiSession || isSameAccOtherSession
                          ? 'bg-amber-50/60 border-amber-300'
                          : isNew
                          ? 'bg-emerald-50/70 border-emerald-300'
                          : 'bg-slate-50/50 border-slate-200/80 hover:border-emerald-200'
                      }`}
                    >
                      <div className="flex items-start gap-2.5 min-w-0">
                        <div
                          className={`w-8 h-8 rounded-lg flex items-center justify-center shrink-0 border ${
                            isStaff
                              ? 'bg-indigo-100/80 text-indigo-700 border-indigo-200'
                              : 'bg-teal-100/80 text-teal-700 border-teal-200'
                          }`}
                        >
                          {isStaff ? (
                            <ShieldCheck className="w-4 h-4" />
                          ) : (
                            <GraduationCap className="w-4 h-4" />
                          )}
                        </div>
                        <div className="min-w-0">
                          <div className="flex flex-wrap items-center gap-1.5">
                            <span className="text-xs font-bold text-slate-900 truncate max-w-[140px]">
                              {entry.name}
                            </span>
                            {isSelf && (
                              <span className="px-1.5 py-0.5 rounded bg-indigo-600 text-white text-[9px] font-bold">
                                Anda
                              </span>
                            )}
                            {!isSelf && (isMultiSession || isSameAccOtherSession) && (
                              <span className="px-1.5 py-0.5 rounded bg-amber-600 text-white text-[9px] font-bold">
                                Sesi Lain
                              </span>
                            )}
                            {isNew && (
                              <span className="px-1.5 py-0.5 rounded bg-emerald-600 text-white text-[9px] font-bold">
                                Baru
                              </span>
                            )}
                          </div>
                          <div className="text-[11px] text-slate-600 truncate mt-0.5">
                            Menu: <span className="font-medium text-slate-800">{entry.activeMenuLabel || 'Dashboard'}</span>
                          </div>
                          <div className="flex flex-wrap items-center gap-1.5 text-[10px] text-slate-600 mt-1">
                            <span className="font-medium text-slate-700 bg-white/90 border border-slate-200 px-1.5 py-0.5 rounded">
                              Ket: {keteranganText}
                            </span>
                            {isMultiSession && (
                              <span className="text-[9px] font-semibold text-amber-800 bg-amber-100 px-1.5 py-0.5 rounded border border-amber-200">
                                {sessionCount} Sesi Aktif
                              </span>
                            )}
                          </div>
                          <div className="flex flex-wrap items-center gap-1.5 text-[10px] text-slate-500 mt-1">
                            <Clock className="w-3 h-3 shrink-0" />
                            <span>{seenText}</span>
                            {loginClock && <span>· Login {loginClock}</span>}
                            {sessionActiveSec !== null && (
                              <span className="font-semibold text-emerald-700">
                                · Aktif {formatDurationIndo(sessionActiveSec)}
                              </span>
                            )}
                          </div>
                        </div>
                      </div>

                      <div className="flex flex-col items-end gap-1 shrink-0">
                        <span
                          className={`px-2 py-0.5 rounded-md text-[10px] font-semibold border ${
                            isStaff
                              ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                              : 'bg-teal-50 text-teal-700 border-teal-200'
                          }`}
                        >
                          {roleTag}
                        </span>
                        {entry.className && (
                          <span className="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-mono">
                            {entry.className}
                          </span>
                        )}
                      </div>
                    </div>
                  );
                })}
              </div>
            ) : (
              <div className="py-5 text-center text-xs text-slate-500 bg-slate-50/60 rounded-xl border border-slate-200/70">
                {presenceSearch.trim()
                  ? 'Tidak ada akun aktif yang cocok dengan pencarian.'
                  : 'Belum ada pengguna yang aktif pada kategori ini.'}
              </div>
            )}
          </div>
        )}
      </section>

      {/* Bagian 2: Riwayat Harian Login & Lama Aktif */}
      <section
        aria-label="Riwayat Harian Login dan Lama Aktif"
        className="bg-white border border-slate-200/90 rounded-2xl overflow-hidden shadow-xs"
      >
        <div className="px-5 py-4 bg-gradient-to-r from-indigo-50/70 via-slate-50/80 to-white border-b border-slate-200/80 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
          <div className="flex items-start gap-3 min-w-0">
            <span className="p-2 rounded-xl bg-indigo-100 text-indigo-700 shrink-0 mt-0.5">
              <History className="w-4 h-4" />
            </span>
            <div className="min-w-0">
              <div className="flex flex-wrap items-center gap-2">
                <h2 className="text-sm sm:text-base font-semibold text-slate-900">
                  Riwayat Harian Login &amp; Lama Aktif
                </h2>
                <span className="inline-flex items-center px-2 py-0.5 rounded-md bg-indigo-50 border border-indigo-200 text-[11px] font-semibold text-indigo-700">
                  {isViewingToday ? 'Hari Ini' : 'Arsip Harian'}
                </span>
              </div>
              <p className="text-xs text-slate-600 mt-0.5">
                {formatIndoDateShort(selectedDate)} · Catatan akun yang telah login beserta total lama waktu aktifnya
              </p>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <div className="inline-flex items-center gap-1.5 bg-white border border-slate-200 rounded-lg px-2.5 py-1.5 shadow-2xs">
              <Calendar className="w-3.5 h-3.5 text-slate-500 shrink-0" />
              <input
                type="date"
                value={selectedDate}
                max={todayStr}
                onChange={(e) => {
                  if (e.target.value) setSelectedDate(e.target.value);
                }}
                aria-label="Pilih tanggal riwayat login"
                className="text-xs font-medium text-slate-800 bg-transparent focus:outline-none cursor-pointer"
              />
            </div>

            {availableDates.length > 1 && (
              <select
                value={selectedDate}
                onChange={(e) => setSelectedDate(e.target.value)}
                aria-label="Pilih tanggal tersedia"
                className="text-xs font-medium text-slate-700 bg-white border border-slate-200 rounded-lg px-2.5 py-1.5 shadow-2xs focus:outline-none focus:ring-2 focus:ring-indigo-500 cursor-pointer"
              >
                {availableDates.map((d) => (
                  <option key={d} value={d}>
                    {d === todayStr ? `${d} (Hari Ini)` : d}
                  </option>
                ))}
              </select>
            )}

            {!isViewingToday && (
              <button
                type="button"
                onClick={() => setSelectedDate(todayStr)}
                className="px-2.5 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg transition-colors cursor-pointer"
              >
                Hari Ini
              </button>
            )}

            <button
              type="button"
              onClick={() => void loadHistory(selectedDate)}
              disabled={historyLoading || deletingHistory}
              aria-label="Muat ulang riwayat harian"
              className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-200 rounded-lg transition-colors cursor-pointer disabled:opacity-60"
            >
              <RefreshCw className={`w-3.5 h-3.5 ${historyLoading ? 'animate-spin' : ''}`} />
              <span>Perbarui</span>
            </button>

            {historyEntries.length > 0 && (
              <button
                type="button"
                onClick={() => setDeleteTarget({})}
                disabled={historyLoading || deletingHistory}
                aria-label="Hapus seluruh riwayat pada tanggal ini"
                className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg transition-colors cursor-pointer disabled:opacity-60"
              >
                <Trash2 className="w-3.5 h-3.5" />
                <span>Hapus Riwayat</span>
              </button>
            )}
          </div>
        </div>

        {/* Ringkasan Angka Harian */}
        <div className="px-5 py-3.5 bg-slate-50/60 border-b border-slate-200/70 grid grid-cols-2 lg:grid-cols-4 gap-3">
          <div className="bg-white border border-slate-200/80 rounded-xl px-3.5 py-2.5">
            <div className="text-[11px] font-medium text-slate-500 flex items-center gap-1.5">
              <Users className="w-3.5 h-3.5 text-indigo-600" />
              <span>Sudah Login Hari Ini</span>
            </div>
            <div className="mt-1 text-lg font-bold text-slate-900 font-mono tabular-nums">
              {historyData?.summary.totalAccounts ?? 0} <span className="text-xs font-medium text-slate-500">akun</span>
            </div>
          </div>

          <div className="bg-white border border-slate-200/80 rounded-xl px-3.5 py-2.5">
            <div className="text-[11px] font-medium text-slate-500 flex items-center gap-1.5">
              <UserCheck className="w-3.5 h-3.5 text-emerald-600" />
              <span>Sedang Aktif Saat Ini</span>
            </div>
            <div className="mt-1 text-lg font-bold text-emerald-700 font-mono tabular-nums">
              {historyData?.summary.currentlyOnline ?? 0} <span className="text-xs font-medium text-slate-500">akun</span>
            </div>
          </div>

          <div className="bg-white border border-slate-200/80 rounded-xl px-3.5 py-2.5">
            <div className="text-[11px] font-medium text-slate-500 flex items-center gap-1.5">
              <ShieldCheck className="w-3.5 h-3.5 text-slate-600" />
              <span>Pengajar &amp; Admin / Siswa</span>
            </div>
            <div className="mt-1 text-lg font-bold text-slate-900 font-mono tabular-nums">
              {historyData?.summary.staffCount ?? 0} <span className="text-xs font-normal text-slate-400">/</span>{' '}
              <span className="text-teal-700">{historyData?.summary.studentCount ?? 0}</span>
            </div>
          </div>

          <div className="bg-white border border-slate-200/80 rounded-xl px-3.5 py-2.5">
            <div className="text-[11px] font-medium text-slate-500 flex items-center gap-1.5">
              <Clock className="w-3.5 h-3.5 text-indigo-600" />
              <span>Total Waktu Aktif</span>
            </div>
            <div className="mt-1 text-base font-bold text-indigo-700 truncate" title={formatDurationIndo(historyData?.summary.totalActiveSeconds ?? 0)}>
              {formatDurationIndo(historyData?.summary.totalActiveSeconds ?? 0)}
            </div>
          </div>
        </div>

        {/* Filter & Pencarian Riwayat */}
        <div className="p-4 sm:p-5 space-y-3.5">
          <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
            <div className="inline-flex items-center gap-1 bg-slate-100 p-1 rounded-xl self-start">
              <button
                type="button"
                onClick={() => setHistoryTab('all')}
                className={`px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer ${
                  historyTab === 'all'
                    ? 'bg-white text-slate-900 shadow-2xs'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                Semua ({historyEntries.length})
              </button>
              <button
                type="button"
                onClick={() => setHistoryTab('staff')}
                className={`px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer ${
                  historyTab === 'staff'
                    ? 'bg-white text-indigo-700 shadow-2xs'
                    : 'text-slate-600 hover:text-indigo-700'
                }`}
              >
                Pengajar &amp; Admin ({historyStaffCount})
              </button>
              <button
                type="button"
                onClick={() => setHistoryTab('student')}
                className={`px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer ${
                  historyTab === 'student'
                    ? 'bg-white text-teal-700 shadow-2xs'
                    : 'text-slate-600 hover:text-teal-700'
                }`}
              >
                Peserta Didik ({historyStudentCount})
              </button>
            </div>

            <div className="relative sm:w-72">
              <Search className="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                type="text"
                value={historySearch}
                onChange={(e) => setHistorySearch(e.target.value)}
                placeholder="Cari nama, username, peran, kelas..."
                aria-label="Cari riwayat login harian"
                className="w-full pl-8 pr-7 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500 text-slate-800"
              />
              {historySearch && (
                <button
                  type="button"
                  onClick={() => setHistorySearch('')}
                  aria-label="Bersihkan pencarian riwayat"
                  className="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 cursor-pointer"
                >
                  <X className="w-3.5 h-3.5" />
                </button>
              )}
            </div>
          </div>

          {historyError && (
            <div className="px-3.5 py-2.5 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700">
              {historyError}
            </div>
          )}

          {filteredHistoryEntries.length > 0 ? (
            <div className="overflow-x-auto border border-slate-200/80 rounded-xl">
              <table className="w-full text-left border-collapse text-xs">
                <thead>
                  <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-semibold text-slate-600 uppercase tracking-wider">
                    <th className="py-2.5 px-3.5">Akun &amp; Peran</th>
                    <th className="py-2.5 px-3.5">Status</th>
                    <th className="py-2.5 px-3.5">Waktu Login</th>
                    <th className="py-2.5 px-3.5">Lama Aktif</th>
                    <th className="py-2.5 px-3.5">Keterangan Waktu</th>
                    <th className="py-2.5 px-3.5 text-right">Aksi</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {filteredHistoryEntries.map((item) => {
                    const isStaff = item.portal === 'staff';
                    const roleTag = formatPresenceRoleLabel(item.role);
                    const firstClock = formatClockTime(item.firstLoginAt) || '-';
                    const lastClock = formatClockTime(item.lastSeenAt) || '-';
                    const durationText = formatDurationIndo(item.activeSeconds);
                    const timeNote = item.isOnline
                      ? `Sedang aktif selama ${durationText} (masuk pukul ${firstClock} WIB${
                          item.loginCount > 1 ? `, ${item.loginCount}x login` : ''
                        })`
                      : `Telah aktif selama ${durationText} (masuk ${firstClock} WIB – terakhir ${lastClock} WIB${
                          item.loginCount > 1 ? `, ${item.loginCount}x login` : ''
                        })`;

                    return (
                      <tr
                        key={`${item.date}-${item.accountKey}`}
                        className={item.isOnline ? 'bg-emerald-50/35 hover:bg-emerald-50/60' : 'hover:bg-slate-50/70'}
                      >
                        <td className="py-2.5 px-3.5 align-top">
                          <div className="flex items-start gap-2.5">
                            <div
                              className={`w-7 h-7 rounded-lg flex items-center justify-center shrink-0 border mt-0.5 ${
                                isStaff
                                  ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                                  : 'bg-teal-50 text-teal-700 border-teal-200'
                              }`}
                            >
                              {isStaff ? (
                                <ShieldCheck className="w-3.5 h-3.5" />
                              ) : (
                                <GraduationCap className="w-3.5 h-3.5" />
                              )}
                            </div>
                            <div className="min-w-0">
                              <div className="font-semibold text-slate-900 truncate max-w-[200px]">
                                {item.name}
                              </div>
                              <div className="flex flex-wrap items-center gap-1.5 mt-0.5">
                                <span
                                  className={`px-1.5 py-0.5 rounded text-[10px] font-semibold border ${
                                    isStaff
                                      ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                                      : 'bg-teal-50 text-teal-700 border-teal-200'
                                  }`}
                                >
                                  {roleTag}
                                </span>
                                {item.className && (
                                  <span className="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-mono">
                                    {item.className}
                                  </span>
                                )}
                                {item.username && (
                                  <span className="text-[10px] text-slate-500 font-mono">
                                    @{item.username}
                                  </span>
                                )}
                              </div>
                            </div>
                          </div>
                        </td>

                        <td className="py-2.5 px-3.5 align-top whitespace-nowrap">
                          {item.isOnline ? (
                            <span className="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 border border-emerald-200 text-[11px] font-semibold">
                              <span className="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse" />
                              Sedang Aktif
                            </span>
                          ) : (
                            <span className="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 border border-slate-200 text-[11px] font-medium">
                              <span className="w-1.5 h-1.5 rounded-full bg-slate-400" />
                              Sudah Keluar
                            </span>
                          )}
                          {item.lastMenuLabel && (
                            <div className="text-[10px] text-slate-500 mt-1 truncate max-w-[140px]">
                              Menu: {item.lastMenuLabel}
                            </div>
                          )}
                        </td>

                        <td className="py-2.5 px-3.5 align-top whitespace-nowrap font-mono tabular-nums text-[11px] text-slate-700">
                          <div>Masuk: {firstClock}</div>
                          <div className="text-slate-500 mt-0.5">
                            {item.isOnline ? 'Aktif sekarang' : `Keluar: ${lastClock}`}
                          </div>
                        </td>

                        <td className="py-2.5 px-3.5 align-top whitespace-nowrap">
                          <div className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-800 font-semibold text-xs">
                            <Clock className="w-3.5 h-3.5 shrink-0" />
                            <span>{durationText}</span>
                          </div>
                          <div className="text-[10px] text-slate-500 mt-1">
                            {item.loginCount}x sesi login
                          </div>
                        </td>

                        <td className="py-2.5 px-3.5 align-top text-slate-700 min-w-[230px]">
                          <p className="text-xs leading-relaxed">{timeNote}</p>
                        </td>

                        <td className="py-2.5 px-3.5 align-top text-right whitespace-nowrap">
                          <button
                            type="button"
                            onClick={() =>
                              setDeleteTarget({
                                accountKey: item.accountKey,
                                name: item.name,
                              })
                            }
                            disabled={deletingHistory}
                            aria-label={`Hapus riwayat ${item.name}`}
                            className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition-colors cursor-pointer disabled:opacity-60"
                          >
                            <Trash2 className="w-3.5 h-3.5 shrink-0" />
                            <span>Hapus</span>
                          </button>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          ) : (
            <div className="py-8 text-center text-xs text-slate-500 bg-slate-50/60 rounded-xl border border-slate-200/70">
              {historyLoading
                ? 'Memuat riwayat login harian...'
                : historySearch.trim()
                ? 'Tidak ada catatan login yang cocok dengan pencarian pada tanggal ini.'
                : 'Belum ada catatan akun yang login pada tanggal ini.'}
            </div>
          )}
        </div>
      </section>

      {deleteTarget !== null && (
        <div
          role="dialog"
          aria-modal="true"
          aria-labelledby="history-delete-modal-title"
          className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/45 backdrop-blur-xs"
        >
          <div className="w-full max-w-md bg-white border border-slate-200 rounded-2xl shadow-xl overflow-hidden">
            <div className="px-5 py-4 border-b border-slate-100 flex items-start gap-3">
              <span className="p-2 rounded-xl bg-rose-100 text-rose-700 shrink-0">
                <Trash2 className="w-4 h-4" />
              </span>
              <div className="min-w-0">
                <h3 id="history-delete-modal-title" className="text-sm font-semibold text-slate-900">
                  {deleteTarget.accountKey
                    ? 'Hapus Riwayat Login Akun?'
                    : 'Hapus Semua Riwayat Tanggal Ini?'}
                </h3>
                <p className="text-xs text-slate-600 mt-1 leading-relaxed">
                  {deleteTarget.accountKey
                    ? `Catatan riwayat login untuk "${deleteTarget.name || 'akun ini'}" pada tanggal ${formatIndoDateShort(
                        selectedDate
                      )} akan dihapus permanen.`
                    : `Seluruh ${historyEntries.length} catatan riwayat login pada tanggal ${formatIndoDateShort(
                        selectedDate
                      )} akan dihapus permanen.`}
                </p>
              </div>
            </div>
            <div className="px-5 py-3 bg-slate-50/70 flex items-center justify-end gap-2">
              <button
                type="button"
                onClick={() => setDeleteTarget(null)}
                disabled={deletingHistory}
                className="px-3.5 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-200 rounded-lg transition-colors cursor-pointer disabled:opacity-60"
              >
                Batal
              </button>
              <button
                type="button"
                onClick={() => void handleConfirmDeleteHistory()}
                disabled={deletingHistory}
                className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 rounded-lg transition-colors cursor-pointer disabled:opacity-60"
              >
                <Trash2 className="w-3.5 h-3.5" />
                <span>{deletingHistory ? 'Menghapus...' : 'Ya, Hapus'}</span>
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
