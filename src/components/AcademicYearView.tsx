import {
  BookOpen,
  CalendarCheck2,
  CalendarRange,
  CheckCircle2,
  ClipboardCheck,
  Copy,
  Database,
  Edit3,
  FileSpreadsheet,
  GraduationCap,
  Layers,
  Plus,
  ShieldAlert,
  Sparkles,
  Trash2,
  UserCheck,
  Users,
  X,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { api } from '../api.ts';
import type {
  AcademicSemester,
  AcademicYearInitMode,
  AcademicYearPeriod,
  SchoolState,
} from '../types.ts';

interface AcademicYearViewProps {
  state: SchoolState;
  isAdmin: boolean;
  onRefresh: () => Promise<void>;
  onStateUpdated?: (nextState: SchoolState) => void;
}

const SUGGESTED_YEARS = ['2024/2025', '2025/2026', '2026/2027', '2027/2028', '2028/2029'];

function getInitModeLabel(mode: AcademicYearInitMode): string {
  switch (mode) {
    case 'copy-master':
      return 'Salin Data Master (Rekomendasi)';
    case 'copy-all':
      return 'Salin Seluruh Data Aplikasi';
    case 'empty':
      return 'Mulai Kosong (Akun & Pengaturan Tetap)';
  }
}

export function AcademicYearView({
  state,
  isAdmin,
  onRefresh,
  onStateUpdated,
}: AcademicYearViewProps) {
  const periods = useMemo(() => {
    const list = [...(state.academicYears || [])];
    list.sort((a, b) => {
      if (a.isActive !== b.isActive) return a.isActive ? -1 : 1;
      const yearCmp = b.year.localeCompare(a.year, 'id', { numeric: true, sensitivity: 'base' });
      if (yearCmp !== 0) return yearCmp;
      if (a.semester === b.semester) return 0;
      return a.semester === 'Ganjil' ? -1 : 1;
    });
    return list;
  }, [state.academicYears]);

  const activePeriod = useMemo(
    () =>
      periods.find((p) => p.id === state.activeAcademicYearId) ||
      periods.find((p) => p.isActive) ||
      periods[0],
    [periods, state.activeAcademicYearId]
  );

  const activeYear = activePeriod?.year || state.activeAcademicYear || '2026/2027';
  const activeSemester: AcademicSemester =
    activePeriod?.semester || state.activeSemester || 'Ganjil';

  const [busyId, setBusyId] = useState<string>('');
  const [notice, setNotice] = useState('');
  const [error, setError] = useState('');

  // Modal Create / Edit state
  const [showModal, setShowModal] = useState(false);
  const [editingId, setEditingId] = useState<string | null>(null);
  const [formYear, setFormYear] = useState('2026/2027');
  const [formSemester, setFormSemester] = useState<AcademicSemester>('Ganjil');
  const [formIsActive, setFormIsActive] = useState<boolean>(true);
  const [formDescription, setFormDescription] = useState('');
  const [formInitMode, setFormInitMode] = useState<AcademicYearInitMode>('copy-master');
  const [formSourcePeriodId, setFormSourcePeriodId] = useState<string>('');
  const [saving, setSaving] = useState(false);

  // Confirm delete state
  const [confirmDeleteId, setConfirmDeleteId] = useState<string | null>(null);

  const activeLiveStats = useMemo(
    () => ({
      classes: (state.classes || []).length,
      students: (state.students || []).filter((s) => s.status === 'Aktif').length,
      totalStudents: (state.students || []).length,
      homeroomTeachers: (state.homeroomTeachers || []).length,
      absences: (state.absences || []).length,
      grades: (state.grades || []).length,
      disciplineRecords: (state.disciplineRecords || []).length,
      journals: (state.journals || []).length,
      materials: (state.materials || []).length,
    }),
    [state]
  );

  function suggestNextYear(baseYear: string): string {
    const match = baseYear.match(/^(\d{4})\s*\/\s*(\d{4})$/);
    if (!match) return '2027/2028';
    const y1 = Number(match[1]) + 1;
    const y2 = Number(match[2]) + 1;
    return `${y1}/${y2}`;
  }

  function openCreateModal(preset?: {
    year?: string;
    semester?: AcademicSemester;
    isActive?: boolean;
    initMode?: AcademicYearInitMode;
    sourcePeriodId?: string;
    description?: string;
  }) {
    const defaultNextSem: AcademicSemester = activeSemester === 'Ganjil' ? 'Genap' : 'Ganjil';
    const defaultNextYear =
      activeSemester === 'Genap' ? suggestNextYear(activeYear) : activeYear;
    const targetYear = preset?.year ?? defaultNextYear;
    const targetSem = preset?.semester ?? defaultNextSem;
    setEditingId(null);
    setFormYear(targetYear);
    setFormSemester(targetSem);
    setFormIsActive(preset?.isActive ?? true);
    setFormInitMode(preset?.initMode ?? 'copy-master');
    setFormSourcePeriodId(preset?.sourcePeriodId ?? activePeriod?.id ?? '');
    setFormDescription(
      preset?.description ?? `Semester ${targetSem} Tahun Pelajaran ${targetYear}`
    );
    setError('');
    setShowModal(true);
  }

  function openEditModal(period: AcademicYearPeriod) {
    setEditingId(period.id);
    setFormYear(period.year);
    setFormSemester(period.semester);
    setFormIsActive(period.isActive);
    setFormDescription(period.description || '');
    setError('');
    setShowModal(true);
  }

  async function applyServerStateUpdate(nextState?: SchoolState) {
    if (nextState && onStateUpdated) {
      onStateUpdated(nextState);
    } else {
      await onRefresh();
    }
  }

  async function handleQuickSwitchSemester(targetSemester: AcademicSemester) {
    if (!isAdmin) return;
    if (targetSemester === activeSemester) return;
    setError('');
    setNotice('');

    const existingTarget = periods.find(
      (p) =>
        p.year.trim().toLowerCase() === activeYear.trim().toLowerCase() &&
        p.semester === targetSemester
    );

    if (existingTarget) {
      setBusyId(existingTarget.id);
      try {
        const res = await api.activateAcademicYear(existingTarget.id);
        await applyServerStateUpdate(res.state);
        setNotice(
          `Seluruh data aplikasi beralih ke Tahun Pelajaran ${res.activeAcademicYear} Semester ${res.activeSemester}.`
        );
      } catch (err) {
        setError(err instanceof Error ? err.message : 'Gagal mengganti semester aktif.');
      } finally {
        setBusyId('');
      }
      return;
    }

    // Jika semester tujuan belum ada di tahun pelajaran aktif, buka modal konfirmasi pembuatan cepat
    openCreateModal({
      year: activeYear,
      semester: targetSemester,
      isActive: true,
      initMode: 'copy-master',
      sourcePeriodId: activePeriod?.id,
      description: `Semester ${targetSemester} Tahun Pelajaran ${activeYear}`,
    });
  }

  async function handleActivatePeriod(period: AcademicYearPeriod) {
    if (!isAdmin || period.isActive) return;
    setError('');
    setNotice('');
    setBusyId(period.id);
    try {
      const res = await api.activateAcademicYear(period.id);
      await applyServerStateUpdate(res.state);
      setNotice(
        `Tahun Pelajaran ${period.year} (${period.semester}) kini Aktif dan membawa seluruh data periodenya.`
      );
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal mengaktifkan tahun pelajaran.');
    } finally {
      setBusyId('');
    }
  }

  async function handleSubmitModal(e: React.FormEvent) {
    e.preventDefault();
    const cleanYear = formYear.trim();
    if (!cleanYear) {
      setError('Tahun Pelajaran wajib diisi (misal 2026/2027).');
      return;
    }
    setError('');
    setNotice('');
    setSaving(true);
    try {
      if (editingId) {
        const res = await api.updateAcademicYear(editingId, {
          year: cleanYear,
          semester: formSemester,
          isActive: formIsActive,
          description: formDescription.trim(),
        });
        await applyServerStateUpdate(res.state);
        setShowModal(false);
        setNotice(
          `Periode Tahun Pelajaran ${cleanYear} (${formSemester}) berhasil diperbarui${
            formIsActive ? ' dan diaktifkan.' : '.'
          }`
        );
      } else {
        const res = await api.createAcademicYear({
          year: cleanYear,
          semester: formSemester,
          isActive: formIsActive,
          description: formDescription.trim(),
          initMode: formInitMode,
          sourcePeriodId: formSourcePeriodId || undefined,
        });
        await applyServerStateUpdate(res.state);
        setShowModal(false);
        setNotice(
          `Tahun Pelajaran ${cleanYear} (${formSemester}) berhasil ditambahkan${
            formIsActive ? ' dan langsung diaktifkan untuk seluruh aplikasi.' : '.'
          }`
        );
      }
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal menyimpan Tahun Pelajaran.');
    } finally {
      setSaving(false);
    }
  }

  async function handleDeletePeriod(period: AcademicYearPeriod) {
    if (!isAdmin || period.isActive) return;
    setError('');
    setNotice('');
    setBusyId(period.id);
    try {
      await api.deleteAcademicYear(period.id);
      await onRefresh();
      setConfirmDeleteId(null);
      setNotice(`Periode ${period.year} (${period.semester}) telah dihapus.`);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal menghapus periode tahun pelajaran.');
    } finally {
      setBusyId('');
    }
  }

  return (
    <div className="space-y-6">
      {/* Hero Banner: Status Tahun Pelajaran Aktif & Pilihan Semester Ganjil / Genap */}
      <section className="relative overflow-hidden bg-gradient-to-r from-indigo-700 via-blue-700 to-teal-600 text-white rounded-2xl p-6 lg:px-8 lg:py-7 shadow-sm">
        <div
          aria-hidden="true"
          className="pointer-events-none absolute -right-16 -top-16 w-64 h-64 rounded-full bg-white/10 blur-2xl"
        />
        <div
          aria-hidden="true"
          className="pointer-events-none absolute right-36 -bottom-20 w-56 h-56 rounded-full bg-emerald-400/20 blur-2xl"
        />

        <div className="relative z-10 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
          <div className="space-y-2.5 max-w-2xl">
            <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/15 border border-white/25 text-xs font-semibold backdrop-blur-xs">
              <CheckCircle2 className="w-3.5 h-3.5 text-emerald-300" />
              <span>Status Periode: AKTIF</span>
            </div>
            <h2 className="text-2xl sm:text-3xl font-extrabold tracking-tight">
              Tahun Pelajaran {activeYear} · Semester {activeSemester}
            </h2>
            <p className="text-sm text-indigo-100 leading-relaxed">
              Menu Tahun Pelajaran mengendalikan dan membawa seluruh data aplikasi (Wali Kelas,
              Data Kelas, Data Siswa, Absensi, Nilai Guru, Materi, Kedisiplinan, Jadwal, Jurnal,
              Rapor STS, Rapor Semester, hingga Analisis TKA) sesuai periode aktif.
            </p>
          </div>

          {/* Kontrol Cepat Semester Ganjil / Genap + Tombol Tambah */}
          <div className="flex flex-col sm:flex-row lg:flex-col items-stretch sm:items-center lg:items-end gap-3 shrink-0">
            <div className="bg-white/15 backdrop-blur-md border border-white/25 rounded-2xl p-2 space-y-1.5">
              <div className="px-2 text-[11px] font-semibold uppercase tracking-wider text-indigo-100">
                Pilihan Semester ({activeYear})
              </div>
              <div className="grid grid-cols-2 gap-1.5">
                {(['Ganjil', 'Genap'] as AcademicSemester[]).map((sem) => {
                  const selected = activeSemester === sem;
                  const existsForSem = periods.some(
                    (p) =>
                      p.year.trim().toLowerCase() === activeYear.trim().toLowerCase() &&
                      p.semester === sem
                  );
                  return (
                    <button
                      key={sem}
                      type="button"
                      disabled={!isAdmin || Boolean(busyId)}
                      onClick={() => void handleQuickSwitchSemester(sem)}
                      className={`px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center justify-center gap-1.5 cursor-pointer disabled:cursor-default ${
                        selected
                          ? 'bg-white text-indigo-800 shadow-sm'
                          : 'bg-white/10 text-white hover:bg-white/20 border border-white/15'
                      }`}
                      title={
                        !isAdmin
                          ? 'Hanya Admin yang dapat mengganti semester aktif'
                          : selected
                          ? `Semester ${sem} sedang aktif`
                          : existsForSem
                          ? `Aktifkan Semester ${sem} untuk ${activeYear}`
                          : `Buat & aktifkan Semester ${sem} untuk ${activeYear}`
                      }
                    >
                      <span>Semester {sem}</span>
                      {selected && <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600" />}
                    </button>
                  );
                })}
              </div>
            </div>

            {isAdmin && (
              <button
                type="button"
                onClick={() => openCreateModal()}
                className="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-white text-indigo-800 hover:bg-indigo-50 text-xs font-bold shadow-sm transition-colors cursor-pointer"
              >
                <Plus className="w-4 h-4" />
                <span>Tambah Tahun Pelajaran</span>
              </button>
            )}
          </div>
        </div>
      </section>

      {/* Alerts */}
      {notice && (
        <div className="flex items-center justify-between gap-3 px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">
          <span className="flex items-center gap-2">
            <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
            <span>{notice}</span>
          </span>
          <button
            type="button"
            onClick={() => setNotice('')}
            className="p-1 text-emerald-600 hover:text-emerald-900 cursor-pointer"
          >
            <X className="w-4 h-4" />
          </button>
        </div>
      )}

      {error && (
        <div className="flex items-center justify-between gap-3 px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm font-medium">
          <span>{error}</span>
          <button
            type="button"
            onClick={() => setError('')}
            className="p-1 text-rose-600 hover:text-rose-900 cursor-pointer"
          >
            <X className="w-4 h-4" />
          </button>
        </div>
      )}

      {/* Ringkasan Cakupan Data Periode Aktif */}
      <section className="bg-white/90 backdrop-blur-sm border border-indigo-100 rounded-2xl p-5 shadow-xs space-y-4">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
          <div>
            <h3 className="text-sm font-bold text-slate-900 flex items-center gap-2">
              <Database className="w-4 h-4 text-indigo-600" />
              <span>Data Terbawa pada Periode Aktif ({activeYear} · Semester {activeSemester})</span>
            </h3>
            <p className="text-xs text-slate-500 mt-0.5">
              Seluruh modul aplikasi di bawah ini otomatis menyimpan dan memuat data milik periode aktif saat ini.
            </p>
          </div>
          {activePeriod?.description && (
            <span className="text-xs font-medium text-indigo-700 bg-indigo-50 border border-indigo-100 px-3 py-1 rounded-lg">
              {activePeriod.description}
            </span>
          )}
        </div>

        <div className="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-3">
          {[
            { label: 'Kelas', val: activeLiveStats.classes, icon: GraduationCap, color: 'text-indigo-600 bg-indigo-50 border-indigo-100' },
            { label: 'Siswa Aktif', val: activeLiveStats.students, icon: Users, color: 'text-teal-600 bg-teal-50 border-teal-100' },
            { label: 'Wali Kelas', val: activeLiveStats.homeroomTeachers, icon: UserCheck, color: 'text-cyan-600 bg-cyan-50 border-cyan-100' },
            { label: 'Absensi', val: activeLiveStats.absences, icon: ClipboardCheck, color: 'text-amber-600 bg-amber-50 border-amber-100' },
            { label: 'Data Nilai', val: activeLiveStats.grades, icon: FileSpreadsheet, color: 'text-emerald-600 bg-emerald-50 border-emerald-100' },
            { label: 'Kedisiplinan', val: activeLiveStats.disciplineRecords, icon: ShieldAlert, color: 'text-rose-600 bg-rose-50 border-rose-100' },
            { label: 'Jurnal', val: activeLiveStats.journals, icon: CalendarCheck2, color: 'text-orange-600 bg-orange-50 border-orange-100' },
            { label: 'Materi', val: activeLiveStats.materials, icon: BookOpen, color: 'text-violet-600 bg-violet-50 border-violet-100' },
          ].map((stat) => {
            const Icon = stat.icon;
            return (
              <div
                key={stat.label}
                className="rounded-xl border border-slate-200/80 bg-slate-50/60 p-3 flex flex-col gap-1.5"
              >
                <div className={`w-7 h-7 rounded-lg border flex items-center justify-center ${stat.color}`}>
                  <Icon className="w-3.5 h-3.5" />
                </div>
                <div className="text-lg font-extrabold text-slate-900 leading-none">{stat.val}</div>
                <div className="text-[11px] font-medium text-slate-500">{stat.label}</div>
              </div>
            );
          })}
        </div>
      </section>

      {/* Daftar Semua Periode Tahun Pelajaran & Semester (Ringkas & Rapi) */}
      <section className="bg-white/90 backdrop-blur-sm border border-indigo-100 rounded-2xl p-4 sm:p-5 shadow-xs space-y-3">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
          <div>
            <h3 className="text-sm font-bold text-slate-900 flex items-center gap-2">
              <CalendarRange className="w-4 h-4 text-indigo-600" />
              <span>Daftar Tahun Pelajaran &amp; Semester</span>
            </h3>
            <p className="text-[11px] text-slate-500 mt-0.5">
              Klik <strong>Aktifkan</strong> untuk mengalihkan seluruh data aplikasi ke periode tersebut.
            </p>
          </div>
          {!isAdmin && (
            <span className="text-[11px] font-medium text-amber-800 bg-amber-50 border border-amber-200 px-2.5 py-1 rounded-lg">
              Mode Lihat · Khusus Administrator
            </span>
          )}
        </div>

        <div className="overflow-x-auto border border-slate-200/80 rounded-xl bg-white">
          <table className="w-full text-left border-collapse">
            <thead>
              <tr className="bg-slate-50/90 border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                <th className="py-2.5 px-3.5">Tahun Pelajaran</th>
                <th className="py-2.5 px-3">Semester</th>
                <th className="py-2.5 px-3">Status</th>
                <th className="py-2.5 px-3">Ringkasan Data</th>
                <th className="py-2.5 px-3 hidden md:table-cell">Diperbarui</th>
                {isAdmin && <th className="py-2.5 px-3.5 text-right">Aksi</th>}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 text-xs">
              {periods.map((period) => {
                const stats = period.isActive
                  ? {
                      classes: activeLiveStats.classes,
                      students: activeLiveStats.totalStudents,
                      homeroomTeachers: activeLiveStats.homeroomTeachers,
                      absences: activeLiveStats.absences,
                      grades: activeLiveStats.grades,
                      disciplineRecords: activeLiveStats.disciplineRecords,
                      journals: activeLiveStats.journals,
                      materials: activeLiveStats.materials,
                    }
                  : period.stats;
                const isBusy = busyId === period.id;

                return (
                  <tr
                    key={period.id}
                    className={
                      period.isActive
                        ? 'bg-indigo-50/45 hover:bg-indigo-50/70 transition-colors'
                        : 'hover:bg-slate-50/80 transition-colors'
                    }
                  >
                    <td className="py-2.5 px-3.5 align-middle">
                      <div className="font-bold text-slate-900 font-mono">{period.year}</div>
                      {period.description && (
                        <div className="text-[11px] text-slate-500 truncate max-w-[220px]">
                          {period.description}
                        </div>
                      )}
                    </td>
                    <td className="py-2.5 px-3 align-middle whitespace-nowrap">
                      <span
                        className={`inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border ${
                          period.semester === 'Ganjil'
                            ? 'bg-sky-50 text-sky-800 border-sky-200'
                            : 'bg-violet-50 text-violet-800 border-violet-200'
                        }`}
                      >
                        {period.semester}
                      </span>
                    </td>
                    <td className="py-2.5 px-3 align-middle whitespace-nowrap">
                      <span
                        className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-bold border ${
                          period.isActive
                            ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                            : 'bg-slate-100 text-slate-600 border-slate-200'
                        }`}
                      >
                        {period.isActive && <CheckCircle2 className="w-3 h-3 text-emerald-600" />}
                        {period.isActive ? 'Aktif' : 'Nonaktif'}
                      </span>
                    </td>
                    <td className="py-2.5 px-3 align-middle whitespace-nowrap">
                      {stats ? (
                        <span className="text-[11px] text-slate-600 font-mono tabular-nums">
                          {stats.classes} Kls · {stats.students} Sis · {stats.grades} Nil
                        </span>
                      ) : (
                        <span className="text-[11px] text-slate-400">—</span>
                      )}
                    </td>
                    <td className="py-2.5 px-3 align-middle whitespace-nowrap text-[11px] text-slate-500 hidden md:table-cell">
                      {new Date(period.updatedAt).toLocaleDateString('id-ID', {
                        day: 'numeric',
                        month: 'short',
                        year: 'numeric',
                      })}
                    </td>
                    {isAdmin && (
                      <td className="py-2.5 px-3.5 align-middle whitespace-nowrap">
                        <div className="flex items-center justify-end gap-1">
                          {!period.isActive && (
                            <button
                              type="button"
                              disabled={Boolean(busyId)}
                              onClick={() => void handleActivatePeriod(period)}
                              className="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-indigo-600 hover:bg-indigo-700 text-white transition-colors cursor-pointer disabled:opacity-50 mr-1"
                            >
                              {isBusy ? 'Memuat...' : 'Aktifkan'}
                            </button>
                          )}
                          <button
                            type="button"
                            onClick={() =>
                              openCreateModal({
                                year:
                                  period.semester === 'Ganjil'
                                    ? period.year
                                    : suggestNextYear(period.year),
                                semester: period.semester === 'Ganjil' ? 'Genap' : 'Ganjil',
                                isActive: false,
                                initMode: 'copy-all',
                                sourcePeriodId: period.id,
                              })
                            }
                            title="Duplikat periode ini ke periode baru"
                            className="p-1.5 rounded-lg text-slate-500 hover:text-indigo-700 hover:bg-indigo-50 transition-colors cursor-pointer"
                          >
                            <Copy className="w-3.5 h-3.5" />
                          </button>
                          <button
                            type="button"
                            onClick={() => openEditModal(period)}
                            title="Edit tahun pelajaran / semester / status"
                            className="p-1.5 rounded-lg text-slate-500 hover:text-blue-700 hover:bg-blue-50 transition-colors cursor-pointer"
                          >
                            <Edit3 className="w-3.5 h-3.5" />
                          </button>
                          {!period.isActive && periods.length > 1 && (
                            confirmDeleteId === period.id ? (
                              <div className="flex items-center gap-1 ml-1">
                                <button
                                  type="button"
                                  disabled={isBusy}
                                  onClick={() => void handleDeletePeriod(period)}
                                  className="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-600 text-white hover:bg-rose-700 cursor-pointer"
                                >
                                  Hapus
                                </button>
                                <button
                                  type="button"
                                  onClick={() => setConfirmDeleteId(null)}
                                  className="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 cursor-pointer"
                                >
                                  Batal
                                </button>
                              </div>
                            ) : (
                              <button
                                type="button"
                                onClick={() => setConfirmDeleteId(period.id)}
                                title="Hapus periode"
                                className="p-1.5 rounded-lg text-slate-400 hover:text-rose-700 hover:bg-rose-50 transition-colors cursor-pointer"
                              >
                                <Trash2 className="w-3.5 h-3.5" />
                              </button>
                            )
                          )}
                        </div>
                      </td>
                    )}
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </section>

      {/* Modal Tambah / Edit Tahun Pelajaran */}
      {showModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/45 backdrop-blur-xs">
          <div className="w-full max-w-xl bg-white rounded-2xl border border-indigo-100 shadow-xl overflow-hidden max-h-[90vh] flex flex-col">
            <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-indigo-50/80 to-blue-50/70">
              <div className="flex items-center gap-2.5">
                <div className="w-9 h-9 rounded-xl bg-indigo-600 text-white flex items-center justify-center">
                  <CalendarRange className="w-4 h-4" />
                </div>
                <div>
                  <h3 className="text-base font-bold text-slate-900">
                    {editingId ? 'Edit Periode Tahun Pelajaran' : 'Tambah Tahun Pelajaran & Semester'}
                  </h3>
                  <p className="text-xs text-slate-500">
                    Atur tahun pelajaran, pilihan semester Ganjil/Genap, dan status aktif aplikasi.
                  </p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => setShowModal(false)}
                className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-white cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleSubmitModal} className="p-6 space-y-5 overflow-y-auto">
              {/* Tahun Pelajaran */}
              <div className="space-y-2">
                <label className="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                  Tahun Pelajaran
                </label>
                <input
                  type="text"
                  value={formYear}
                  onChange={(e) => setFormYear(e.target.value)}
                  placeholder="Contoh: 2026/2027"
                  className="w-full px-3.5 py-2.5 text-sm font-semibold rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                  required
                />
                <div className="flex flex-wrap gap-1.5">
                  {SUGGESTED_YEARS.map((yr) => (
                    <button
                      key={yr}
                      type="button"
                      onClick={() => setFormYear(yr)}
                      className={`px-2.5 py-1 rounded-lg text-xs font-semibold border transition-colors cursor-pointer ${
                        formYear.trim() === yr
                          ? 'bg-indigo-50 text-indigo-800 border-indigo-300'
                          : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'
                      }`}
                    >
                      {yr}
                    </button>
                  ))}
                </div>
              </div>

              {/* Pilihan Semester: Ganjil / Genap */}
              <div className="space-y-2">
                <label className="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                  Pilihan Semester
                </label>
                <div className="grid grid-cols-2 gap-3">
                  {(['Ganjil', 'Genap'] as AcademicSemester[]).map((sem) => {
                    const selected = formSemester === sem;
                    return (
                      <button
                        key={sem}
                        type="button"
                        onClick={() => setFormSemester(sem)}
                        className={`p-3.5 rounded-xl border text-left transition-all cursor-pointer ${
                          selected
                            ? 'border-indigo-500 bg-indigo-50/70 ring-1 ring-indigo-300'
                            : 'border-slate-200 bg-white hover:border-indigo-200'
                        }`}
                      >
                        <div className="flex items-center justify-between">
                          <span className="text-sm font-bold text-slate-900">
                            Semester {sem}
                          </span>
                          {selected && <CheckCircle2 className="w-4 h-4 text-indigo-600" />}
                        </div>
                        <p className="text-[11px] text-slate-500 mt-0.5">
                          {sem === 'Ganjil' ? 'Periode Juli – Desember (Sem. 1)' : 'Periode Januari – Juni (Sem. 2)'}
                        </p>
                      </button>
                    );
                  })}
                </div>
              </div>

              {/* Pilihan Status Aktif / Nonaktif */}
              <div className="space-y-2">
                <label className="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                  Status Aktivasi Periode
                </label>
                <div className="grid grid-cols-2 gap-3">
                  <button
                    type="button"
                    onClick={() => setFormIsActive(true)}
                    className={`p-3.5 rounded-xl border text-left transition-all cursor-pointer ${
                      formIsActive
                        ? 'border-emerald-500 bg-emerald-50/70 ring-1 ring-emerald-300'
                        : 'border-slate-200 bg-white hover:border-emerald-200'
                    }`}
                  >
                    <div className="flex items-center justify-between">
                      <span className="text-sm font-bold text-emerald-900">Aktif</span>
                      {formIsActive && <CheckCircle2 className="w-4 h-4 text-emerald-600" />}
                    </div>
                    <p className="text-[11px] text-slate-600 mt-0.5">
                      Langsung gunakan seluruh data periode ini sekarang
                    </p>
                  </button>

                  <button
                    type="button"
                    disabled={Boolean(editingId && editingId === activePeriod?.id)}
                    onClick={() => setFormIsActive(false)}
                    className={`p-3.5 rounded-xl border text-left transition-all cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed ${
                      !formIsActive
                        ? 'border-slate-500 bg-slate-100 ring-1 ring-slate-300'
                        : 'border-slate-200 bg-white hover:border-slate-300'
                    }`}
                  >
                    <div className="flex items-center justify-between">
                      <span className="text-sm font-bold text-slate-900">Nonaktif</span>
                      {!formIsActive && <CheckCircle2 className="w-4 h-4 text-slate-600" />}
                    </div>
                    <p className="text-[11px] text-slate-600 mt-0.5">
                      {editingId && editingId === activePeriod?.id
                        ? 'Periode aktif tidak bisa dinonaktifkan langsung'
                        : 'Simpan sebagai arsip atau persiapan periode berikutnya'}
                    </p>
                  </button>
                </div>
              </div>

              {/* Sumber & Mode Pembawaan Data Awal (Khusus Buat Baru) */}
              {!editingId && (
                <div className="space-y-3 p-4 rounded-xl bg-slate-50 border border-slate-200">
                  <div className="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                    <Layers className="w-3.5 h-3.5 text-indigo-600" />
                    <span>Pengaturan Data yang Dibawa</span>
                  </div>

                  <div className="space-y-2">
                    {(
                      [
                        {
                          key: 'copy-master',
                          desc: 'Membawa Wali Kelas, Kelas, Siswa, Mata Pelajaran, Jadwal, Materi & Aturan Kedisiplinan. Absensi, Nilai, Jurnal & Rapor dimulai bersih.',
                          icon: Sparkles,
                        },
                        {
                          key: 'copy-all',
                          desc: 'Mendukung duplikasi penuh: seluruh data tanpa terkecuali disalin ke periode baru.',
                          icon: Copy,
                        },
                        {
                          key: 'empty',
                          desc: 'Memulai data akademik dari kosong. Akun pengguna dan identitas sekolah tetap dipertahankan.',
                          icon: Database,
                        },
                      ] as const
                    ).map((opt) => {
                      const Icon = opt.icon;
                      const selected = formInitMode === opt.key;
                      return (
                        <button
                          key={opt.key}
                          type="button"
                          onClick={() => setFormInitMode(opt.key)}
                          className={`w-full p-3 rounded-xl border text-left transition-all flex items-start gap-3 cursor-pointer ${
                            selected
                              ? 'border-indigo-500 bg-white ring-1 ring-indigo-200'
                              : 'border-slate-200 bg-white/70 hover:border-indigo-200'
                          }`}
                        >
                          <Icon
                            className={`w-4 h-4 mt-0.5 shrink-0 ${
                              selected ? 'text-indigo-600' : 'text-slate-400'
                            }`}
                          />
                          <div className="min-w-0 flex-1">
                            <div className="text-xs font-bold text-slate-900">
                              {getInitModeLabel(opt.key)}
                            </div>
                            <div className="text-[11px] text-slate-500 mt-0.5 leading-relaxed">
                              {opt.desc}
                            </div>
                          </div>
                        </button>
                      );
                    })}
                  </div>

                  {formInitMode !== 'empty' && periods.length > 0 && (
                    <div className="pt-1">
                      <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                        Sumber Data Awal
                      </label>
                      <select
                        value={formSourcePeriodId}
                        onChange={(e) => setFormSourcePeriodId(e.target.value)}
                        className="w-full px-3 py-2 text-xs font-medium rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500"
                      >
                        {periods.map((p) => (
                          <option key={p.id} value={p.id}>
                            {p.year} — Semester {p.semester}
                            {p.isActive ? ' (Sedang Aktif)' : ''}
                          </option>
                        ))}
                      </select>
                    </div>
                  )}
                </div>
              )}

              {/* Keterangan */}
              <div className="space-y-1.5">
                <label className="block text-xs font-bold text-slate-700 uppercase tracking-wide">
                  Keterangan (Opsional)
                </label>
                <input
                  type="text"
                  value={formDescription}
                  onChange={(e) => setFormDescription(e.target.value)}
                  placeholder="Contoh: Semester Genap Kurikulum Merdeka"
                  className="w-full px-3.5 py-2 text-sm rounded-xl border border-slate-300 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                />
              </div>

              {error && (
                <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700">
                  {error}
                </div>
              )}

              <div className="flex items-center justify-end gap-2.5 pt-2 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setShowModal(false)}
                  className="px-4 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={saving}
                  className="px-5 py-2 rounded-xl text-xs font-bold text-white bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-700 hover:to-blue-700 shadow-xs cursor-pointer disabled:opacity-60"
                >
                  {saving
                    ? 'Menyimpan...'
                    : editingId
                    ? 'Simpan Perubahan'
                    : formIsActive
                    ? 'Simpan & Aktifkan'
                    : 'Simpan Periode'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
