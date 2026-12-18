import { Check, Download, Edit3, Lock, Plus, Printer, Trash2, X } from 'lucide-react';
import { useMemo, useState } from 'react';
import * as XLSX from 'xlsx';
import { api } from '../api.ts';
import type { ClassRoom, ScheduleItem, SubjectItem, UserRole } from '../types.ts';

interface ScheduleViewProps {
  classes: ClassRoom[];
  subjects: SubjectItem[];
  schedules: ScheduleItem[];
  role: UserRole;
  isAdmin?: boolean;
  initialClassId?: string;
  lockSelection?: boolean;
  onRefresh: () => Promise<void>;
}

const DAYS: Array<'Senin' | 'Selasa' | 'Rabu' | 'Kamis' | 'Jumat' | 'Sabtu'> = [
  'Senin',
  'Selasa',
  'Rabu',
  'Kamis',
  'Jumat',
  'Sabtu',
];

export function ScheduleView({
  classes,
  subjects,
  schedules,
  role,
  isAdmin = false,
  initialClassId,
  lockSelection = false,
  onRefresh,
}: ScheduleViewProps) {
  const gradeLevelOptions = useMemo(() => {
    const levels = Array.from(
      new Set(classes.map((c) => c.gradeLevel?.trim() || 'Lainnya'))
    );
    const rank = (lvl: string) => {
      const upper = lvl.toUpperCase();
      const romanMatch = upper.match(/\b(XII|XI|X|IX|VIII|VII|VI|V|IV|III|II|I)\b/);
      if (romanMatch) {
        const map: Record<string, number> = {
          I: 1,
          II: 2,
          III: 3,
          IV: 4,
          V: 5,
          VI: 6,
          VII: 7,
          VIII: 8,
          IX: 9,
          X: 10,
          XI: 11,
          XII: 12,
        };
        return map[romanMatch[1]] ?? 99;
      }
      const numMatch = upper.match(/\d+/);
      if (numMatch) return Number(numMatch[0]);
      return 999;
    };
    return levels.sort((a, b) => rank(a) - rank(b) || a.localeCompare(b, 'id'));
  }, [classes]);

  const lockedClassObj = useMemo(
    () => (initialClassId ? classes.find((c) => c.id === initialClassId) : undefined),
    [classes, initialClassId]
  );
  const lockClassSelection = Boolean(lockSelection && lockedClassObj);

  const [selectedGradeLevel, setSelectedGradeLevel] = useState<string>(
    () =>
      lockedClassObj?.gradeLevel?.trim() ||
      classes[0]?.gradeLevel?.trim() ||
      gradeLevelOptions[0] ||
      ''
  );
  const [selectedClassId, setSelectedClassId] = useState<string>(
    lockedClassObj?.id || classes[0]?.id || ''
  );
  const [selectedDay, setSelectedDay] = useState<'Senin' | 'Selasa' | 'Rabu' | 'Kamis' | 'Jumat' | 'Sabtu'>('Senin');

  const [showModal, setShowModal] = useState(false);
  const [editingId, setEditingId] = useState<string | null>(null);
  const [timeSlot, setTimeSlot] = useState('07:00 - 08:30');
  const [subjectName, setSubjectName] = useState(subjects[0]?.name || 'Matematika');
  const [teacherName, setTeacherName] = useState(subjects[0]?.teacherName || 'Guru Pengampu');
  const [room, setRoom] = useState('');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [confirmDeleteAll, setConfirmDeleteAll] = useState(false);
  const [deletingAll, setDeletingAll] = useState(false);
  const [notice, setNotice] = useState('');
  const [noticeTone, setNoticeTone] = useState<'success' | 'error'>('success');

  const effectiveGradeLevel = lockClassSelection
    ? lockedClassObj?.gradeLevel?.trim() || 'Lainnya'
    : gradeLevelOptions.includes(selectedGradeLevel)
    ? selectedGradeLevel
    : gradeLevelOptions[0] || '';

  const classesByGrade = useMemo(() => {
    if (!effectiveGradeLevel) return classes;
    return classes.filter(
      (c) => (c.gradeLevel?.trim() || 'Lainnya') === effectiveGradeLevel
    );
  }, [classes, effectiveGradeLevel]);

  const effectiveClassId = lockClassSelection && lockedClassObj
    ? lockedClassObj.id
    : classesByGrade.some((c) => c.id === selectedClassId)
    ? selectedClassId
    : classesByGrade[0]?.id || '';

  const currentClass = useMemo(
    () => classes.find((c) => c.id === effectiveClassId),
    [classes, effectiveClassId]
  );

  const filteredSchedules = useMemo(() => {
    return schedules
      .filter((s) => s.classId === effectiveClassId && s.day === selectedDay)
      .sort((a, b) => a.timeSlot.localeCompare(b.timeSlot));
  }, [schedules, effectiveClassId, selectedDay]);

  function openAdd() {
    setEditingId(null);
    setTimeSlot('07:00 - 08:30');
    setSubjectName(subjects[0]?.name || 'Matematika');
    setTeacherName(subjects[0]?.teacherName || 'Guru Pengampu');
    setRoom(currentClass ? `Ruang ${currentClass.name}` : 'Ruang Kelas');
    setError('');
    setShowModal(true);
  }

  function openEdit(item: ScheduleItem) {
    setEditingId(item.id);
    setTimeSlot(item.timeSlot);
    setSubjectName(item.subject);
    setTeacherName(item.teacherName);
    setRoom(item.room);
    setError('');
    setShowModal(true);
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError('');
    setSaving(true);
    try {
      const payload = {
        classId: effectiveClassId,
        day: selectedDay,
        timeSlot: timeSlot.trim() || '07:00 - 08:30',
        subject: subjectName.trim() || 'Mata Pelajaran',
        teacherName: teacherName.trim() || 'Guru Pengampu',
        room: room.trim() || (currentClass ? `Ruang ${currentClass.name}` : 'Ruang Kelas'),
      };
      if (editingId) {
        await api.updateSchedule(editingId, payload);
      } else {
        await api.createSchedule(payload);
      }
      setShowModal(false);
      await onRefresh();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal menyimpan jadwal pelajaran.');
    } finally {
      setSaving(false);
    }
  }

  async function handleDelete(id: string) {
    await api.deleteSchedule(id);
    await onRefresh();
  }

  async function handleDeleteAll() {
    setDeletingAll(true);
    setNotice('');
    try {
      const res = await api.deleteAllSchedules();
      setConfirmDeleteAll(false);
      await onRefresh();
      setNoticeTone('success');
      setNotice(
        res.deletedCount > 0
          ? `Berhasil menghapus semua (${res.deletedCount}) sesi jadwal pelajaran KBM.`
          : 'Tidak ada jadwal pelajaran yang dihapus.'
      );
    } catch (err) {
      setNoticeTone('error');
      setNotice(err instanceof Error ? err.message : 'Gagal menghapus semua jadwal pelajaran.');
    } finally {
      setDeletingAll(false);
    }
  }

  function handleExportExcel() {
    const data = filteredSchedules.map((s, idx) => ({
      No: idx + 1,
      Hari: s.day,
      Kelas: currentClass?.name || '-',
      Waktu: s.timeSlot,
      'Mata Pelajaran': s.subject,
      'Guru Pengampu': s.teacherName,
      Ruangan: s.room,
    }));
    const worksheet = XLSX.utils.json_to_sheet(data);
    const workbook = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(workbook, worksheet, 'Jadwal Pelajaran');
    XLSX.writeFile(workbook, `Jadwal_${currentClass?.name || 'Kelas'}_${selectedDay}.xlsx`);
  }

  return (
    <div className="space-y-4">
      {/* Top Header & Controls */}
      <div className="bg-gradient-to-r from-teal-50/90 via-white to-emerald-50/80 border border-teal-200/70 rounded-2xl p-4 sm:px-5 flex flex-col gap-3.5 shadow-xs">
        <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 pb-3.5 border-b border-teal-200/60">
          <div>
            <h2 className="text-lg sm:text-xl font-bold text-slate-900">Jadwal Pelajaran KBM</h2>
            <p className="text-xs sm:text-sm text-slate-600 mt-0.5">
              Kelola jadwal pelajaran mingguan per kelas, waktu KBM, guru pengampu, dan ruang belajar.
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-2 shrink-0">
            {(role === 'guru' || isAdmin) && (
              <button
                type="button"
                onClick={openAdd}
                disabled={!effectiveClassId}
                className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-white bg-gradient-to-r from-teal-600 to-emerald-600 hover:from-teal-700 hover:to-emerald-700 disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap shrink-0 cursor-pointer"
              >
                <Plus className="w-4 h-4" />
                Tambah Jadwal
              </button>
            )}
            <button
              type="button"
              onClick={handleExportExcel}
              className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl transition-colors whitespace-nowrap shrink-0 cursor-pointer"
            >
              <Download className="w-3.5 h-3.5 text-emerald-600" />
              Ekspor Excel
            </button>
            <button
              type="button"
              onClick={() => window.print()}
              className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-xl transition-colors whitespace-nowrap shrink-0 cursor-pointer"
            >
              <Printer className="w-3.5 h-3.5 text-slate-600" />
              Cetak
            </button>
            {isAdmin && (
              <button
                type="button"
                onClick={() => {
                  setNotice('');
                  setConfirmDeleteAll(true);
                }}
                disabled={schedules.length === 0 || deletingAll}
                className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer"
              >
                <Trash2 className="w-3.5 h-3.5" />
                Hapus Semua
              </button>
            )}
          </div>
        </div>

        {/* Filter Kelas Tingkat -> Kelas & Pilihan Hari */}
        <div className="flex flex-col xl:flex-row xl:items-end justify-between gap-3">
          <div className="flex flex-wrap items-end gap-2.5">
            <div className="flex flex-col gap-1">
              <label
                htmlFor="schedule-grade-level"
                className="text-[11px] font-semibold text-slate-600 inline-flex items-center gap-1"
              >
                <span>Tingkat Kelas</span>
                {lockClassSelection && (
                  <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                    <Lock className="w-2.5 h-2.5" />
                    Terkunci
                  </span>
                )}
              </label>
              <select
                id="schedule-grade-level"
                value={effectiveGradeLevel}
                disabled={lockClassSelection}
                onChange={(e) => {
                  const nextGrade = e.target.value;
                  setSelectedGradeLevel(nextGrade);
                  const nextList = classes.filter(
                    (c) => (c.gradeLevel?.trim() || 'Lainnya') === nextGrade
                  );
                  if (nextList.length > 0 && !nextList.some((c) => c.id === selectedClassId)) {
                    setSelectedClassId(nextList[0].id);
                  }
                }}
                aria-label="Pilih Kelas Tingkat Jadwal"
                className="px-3 py-1.5 text-xs font-semibold border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-teal-500 min-w-[145px]"
              >
                {gradeLevelOptions.map((lvl) => (
                  <option key={lvl} value={lvl}>
                    {lvl}
                  </option>
                ))}
              </select>
            </div>

            <div className="flex flex-col gap-1">
              <label
                htmlFor="schedule-class-choice"
                className="text-[11px] font-semibold text-slate-600 inline-flex items-center gap-1"
              >
                <span>Pilih Kelas</span>
                {lockClassSelection && (
                  <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                    <Lock className="w-2.5 h-2.5" />
                    Terkunci
                  </span>
                )}
              </label>
              <select
                id="schedule-class-choice"
                value={effectiveClassId}
                onChange={(e) => setSelectedClassId(e.target.value)}
                disabled={lockClassSelection || classesByGrade.length === 0}
                aria-label="Pilih Kelas Jadwal"
                className="px-3 py-1.5 text-xs font-semibold border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-teal-500 min-w-[165px]"
              >
                {classesByGrade.length === 0 && <option value="">Belum ada kelas</option>}
                {classesByGrade.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name} ({c.gradeLevel})
                  </option>
                ))}
              </select>
            </div>
          </div>

          <div className="flex flex-col gap-1">
            <span className="text-[11px] font-semibold text-slate-600">Hari KBM</span>
            <div className="inline-flex flex-wrap items-center gap-1 bg-white/90 border border-teal-200/80 p-1 rounded-xl">
              {DAYS.map((day) => {
                const isSelected = selectedDay === day;
                return (
                  <button
                    key={day}
                    type="button"
                    onClick={() => setSelectedDay(day)}
                    className={`px-3.5 py-1.5 text-xs font-bold rounded-lg transition-all whitespace-nowrap shrink-0 cursor-pointer ${
                      isSelected
                        ? 'bg-gradient-to-r from-teal-600 to-emerald-600 text-white shadow-xs'
                        : 'text-slate-700 hover:bg-teal-50'
                    }`}
                  >
                    {day}
                  </button>
                );
              })}
            </div>
          </div>
        </div>
      </div>

      {confirmDeleteAll && isAdmin && (
        <div className="bg-rose-50 border border-rose-200 rounded-2xl p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-xs">
          <div className="text-xs text-rose-900">
            <span className="font-bold">Konfirmasi Hapus Semua Jadwal Pelajaran KBM: </span>
            Seluruh {schedules.length} sesi jadwal pelajaran di semua kelas dan hari akan dihapus.
            Tindakan ini dapat dipulihkan melalui Arsip Data Terhapus.
          </div>
          <div className="flex items-center gap-2 shrink-0">
            <button
              type="button"
              onClick={() => setConfirmDeleteAll(false)}
              disabled={deletingAll}
              className="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer"
            >
              Batal
            </button>
            <button
              type="button"
              onClick={() => void handleDeleteAll()}
              disabled={deletingAll}
              className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-lg cursor-pointer"
            >
              <Trash2 className="w-3.5 h-3.5" />
              {deletingAll ? 'Menghapus...' : 'Ya, Hapus Semua'}
            </button>
          </div>
        </div>
      )}

      {notice && (
        <div
          className={`rounded-xl border px-4 py-3 text-xs flex items-center justify-between gap-3 ${
            noticeTone === 'success'
              ? 'bg-emerald-50 border-emerald-200 text-emerald-900'
              : 'bg-rose-50 border-rose-200 text-rose-900'
          }`}
        >
          <span className="font-medium">{notice}</span>
          <button
            type="button"
            onClick={() => setNotice('')}
            className="text-xs font-semibold underline cursor-pointer shrink-0"
          >
            Tutup
          </button>
        </div>
      )}

      {/* Jadwal Table */}
      <div className="bg-white border border-teal-100 rounded-2xl overflow-hidden shadow-xs">
        <div className="h-1.5 bg-gradient-to-r from-teal-500 to-emerald-500" />
        <div className="px-5 py-3.5 bg-gradient-to-r from-teal-50/50 via-white to-emerald-50/30 border-b border-teal-100 flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 className="text-sm sm:text-base font-semibold text-slate-900">
              Jadwal Hari {selectedDay} — {currentClass?.name || 'Kelas'}
            </h3>
            <p className="text-xs text-slate-500 mt-0.5">
              Daftar jam pelajaran dan guru pengampu yang bertugas pada hari {selectedDay}.
            </p>
          </div>
          <span className="text-xs font-mono font-semibold px-2.5 py-1 rounded-md bg-teal-50 text-teal-800 border border-teal-200 whitespace-nowrap">
            {filteredSchedules.length} Sesi Pelajaran
          </span>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-slate-100 bg-slate-50 text-left text-xs font-semibold text-slate-700">
                <th className="py-2.5 px-4 text-center w-12">No</th>
                <th className="py-2.5 px-4 w-36 whitespace-nowrap">Waktu (Jam)</th>
                <th className="py-2.5 px-4 min-w-[180px]">Mata Pelajaran</th>
                <th className="py-2.5 px-4 min-w-[180px]">Guru Pengampu</th>
                <th className="py-2.5 px-4 w-32 whitespace-nowrap">Ruangan</th>
                {(role === 'guru' || isAdmin) && (
                  <th className="py-2.5 px-4 text-center w-24">Aksi</th>
                )}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filteredSchedules.map((item, idx) => (
                <tr key={item.id} className="hover:bg-teal-50/25 transition-colors">
                  <td className="py-3 px-4 text-center font-mono tabular-nums text-xs text-slate-500">
                    {idx + 1}
                  </td>
                  <td className="py-3 px-4 font-mono tabular-nums text-xs font-bold text-teal-800 whitespace-nowrap">
                    {item.timeSlot}
                  </td>
                  <td className="py-3 px-4 font-semibold text-slate-900">
                    {item.subject}
                  </td>
                  <td className="py-3 px-4 text-slate-700">
                    {item.teacherName}
                  </td>
                  <td className="py-3 px-4 font-mono text-xs text-slate-600 whitespace-nowrap">
                    {item.room}
                  </td>
                  {(role === 'guru' || isAdmin) && (
                    <td className="py-3 px-4 text-center">
                      <div className="flex items-center justify-center gap-1.5">
                        <button
                          type="button"
                          onClick={() => openEdit(item)}
                          title="Edit Jadwal"
                          className="p-1 text-slate-600 hover:text-teal-600 hover:bg-teal-50 rounded-lg transition-colors cursor-pointer"
                        >
                          <Edit3 className="w-4 h-4" />
                        </button>
                        <button
                          type="button"
                          onClick={() => handleDelete(item.id)}
                          title="Hapus Jadwal"
                          className="p-1 text-slate-600 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer"
                        >
                          <Trash2 className="w-4 h-4" />
                        </button>
                      </div>
                    </td>
                  )}
                </tr>
              ))}
              {filteredSchedules.length === 0 && (
                <tr>
                  <td
                    colSpan={(role === 'guru' || isAdmin) ? 6 : 5}
                    className="py-12 text-center text-sm text-slate-500"
                  >
                    Belum ada jadwal pelajaran untuk hari {selectedDay} di kelas {currentClass?.name || ''}.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Modal Add / Edit */}
      {showModal && (
        <div className="fixed inset-0 z-50 bg-slate-900/25 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white border border-slate-200 rounded-2xl max-w-lg w-full overflow-hidden shadow-xl animate-in fade-in zoom-in-95 duration-150">
            <div className="px-6 py-4 bg-gradient-to-r from-teal-600 to-emerald-600 text-white flex items-center justify-between">
              <h3 className="text-base font-bold">
                {editingId ? 'Edit Jadwal Pelajaran' : 'Tambah Jadwal Pelajaran'} — {selectedDay} ({currentClass?.name})
              </h3>
              <button
                type="button"
                onClick={() => setShowModal(false)}
                className="p-1 text-white/80 hover:text-white rounded-lg transition-colors cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleSubmit} className="p-6 space-y-4">
              {error && (
                <div className="text-xs font-medium text-rose-800 bg-rose-50 border border-rose-200 rounded-xl px-3 py-2">
                  {error}
                </div>
              )}

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Waktu / Jam Pelajaran
                </label>
                <input
                  type="text"
                  required
                  value={timeSlot}
                  onChange={(e) => setTimeSlot(e.target.value)}
                  placeholder="Contoh: 07:00 - 08:30 (Jam Ke 1-2)"
                  className="w-full px-3 py-2 text-xs font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-500"
                />
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Mata Pelajaran
                </label>
                <select
                  value={subjectName}
                  onChange={(e) => {
                    const val = e.target.value;
                    setSubjectName(val);
                    const matchedSubj = subjects.find((s) => s.name === val);
                    if (matchedSubj?.teacherName) {
                      setTeacherName(matchedSubj.teacherName);
                    }
                  }}
                  className="w-full px-3 py-2 text-xs font-semibold border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-teal-500"
                >
                  {subjects.map((s) => (
                    <option key={s.id} value={s.name}>
                      {s.name} ({s.group})
                    </option>
                  ))}
                  {!subjects.some((s) => s.name === subjectName) && (
                    <option value={subjectName}>{subjectName}</option>
                  )}
                </select>
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Guru Pengampu
                </label>
                <input
                  type="text"
                  required
                  value={teacherName}
                  onChange={(e) => setTeacherName(e.target.value)}
                  placeholder="Nama lengkap guru pengampu..."
                  className="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-500"
                />
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Ruangan
                </label>
                <input
                  type="text"
                  required
                  value={room}
                  onChange={(e) => setRoom(e.target.value)}
                  placeholder="Contoh: Ruang X-A / Lab Komputer"
                  className="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-teal-500"
                />
              </div>

              <div className="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setShowModal(false)}
                  className="px-4 py-2 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={saving}
                  className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-teal-600 hover:bg-teal-700 disabled:opacity-50 rounded-xl shadow-xs cursor-pointer"
                >
                  <Check className="w-4 h-4" />
                  {saving ? 'Menyimpan...' : 'Simpan Jadwal'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
