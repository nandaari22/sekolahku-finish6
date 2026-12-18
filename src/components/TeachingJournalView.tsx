import { BookCheck, Download, Edit3, Plus, Printer, Search, Trash2, X, Check } from 'lucide-react';
import { useMemo, useState } from 'react';
import * as XLSX from 'xlsx';
import { api } from '../api.ts';
import type { ClassRoom, SubjectItem, TeachingJournalItem, UserRole } from '../types.ts';

interface TeachingJournalViewProps {
  classes: ClassRoom[];
  subjects: SubjectItem[];
  journals: TeachingJournalItem[];
  role: UserRole;
  isAdmin?: boolean;
  onRefresh: () => Promise<void>;
}

function getTodayIso(): string {
  const d = new Date();
  const y = d.getFullYear();
  const m = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${y}-${m}-${day}`;
}

export function TeachingJournalView({
  classes,
  subjects,
  journals,
  role,
  isAdmin = false,
  onRefresh,
}: TeachingJournalViewProps) {
  const [selectedClassId, setSelectedClassId] = useState<string>(classes[0]?.id || 'ALL');
  const [searchQuery, setSearchQuery] = useState('');

  const [showModal, setShowModal] = useState(false);
  const [editingId, setEditingId] = useState<string | null>(null);
  const [date, setDate] = useState(getTodayIso());
  const [classId, setClassId] = useState(classes[0]?.id || '');
  const [subjectName, setSubjectName] = useState(subjects[0]?.name || 'Matematika');
  const [teacherName, setTeacherName] = useState(subjects[0]?.teacherName || 'Guru Pengampu');
  const [hourNumber, setHourNumber] = useState('Jam Ke 1-2');
  const [topic, setTopic] = useState('');
  const [attendanceSummary, setAttendanceSummary] = useState('Hadir: 30, Sakit: 0, Izin: 0, Alpha: 0');
  const [notes, setNotes] = useState('Pembelajaran berjalan lancar, siswa aktif berdiskusi.');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const effectiveClassFilter = selectedClassId;

  const currentClass = useMemo(
    () => classes.find((c) => c.id === effectiveClassFilter),
    [classes, effectiveClassFilter]
  );

  const filteredJournals = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    return journals
      .filter((j) => {
        const matchClass = effectiveClassFilter === 'ALL' || j.classId === effectiveClassFilter;
        const matchQ =
          !q ||
          j.topic.toLowerCase().includes(q) ||
          j.subject.toLowerCase().includes(q) ||
          j.teacherName.toLowerCase().includes(q) ||
          j.notes.toLowerCase().includes(q) ||
          j.date.toLowerCase().includes(q);
        return matchClass && matchQ;
      })
      .sort((a, b) => b.date.localeCompare(a.date));
  }, [journals, effectiveClassFilter, searchQuery]);

  function openAdd() {
    setEditingId(null);
    setDate(getTodayIso());
    setClassId(classes[0]?.id || '');
    setSubjectName(subjects[0]?.name || 'Matematika');
    setTeacherName(subjects[0]?.teacherName || 'Guru Pengampu');
    setHourNumber('Jam Ke 1-2');
    setTopic('');
    setAttendanceSummary('Hadir: 30, Sakit: 0, Izin: 0, Alpha: 0');
    setNotes('Pembelajaran berjalan lancar, siswa aktif berdiskusi.');
    setError('');
    setShowModal(true);
  }

  function openEdit(item: TeachingJournalItem) {
    setEditingId(item.id);
    setDate(item.date);
    setClassId(item.classId);
    setSubjectName(item.subject);
    setTeacherName(item.teacherName);
    setHourNumber(item.hourNumber);
    setTopic(item.topic);
    setAttendanceSummary(item.attendanceSummary);
    setNotes(item.notes);
    setError('');
    setShowModal(true);
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError('');
    setSaving(true);
    try {
      const payload = {
        date,
        classId,
        subject: subjectName.trim() || 'Mata Pelajaran',
        teacherName: teacherName.trim() || 'Guru Pengampu',
        hourNumber: hourNumber.trim() || 'Jam Ke 1-2',
        topic: topic.trim() || 'Materi Pembelajaran',
        attendanceSummary: attendanceSummary.trim() || 'Hadir: 30, Sakit: 0, Izin: 0, Alpha: 0',
        notes: notes.trim() || '—',
      };
      if (editingId) {
        await api.updateTeachingJournal(editingId, payload);
      } else {
        await api.createTeachingJournal(payload);
      }
      setShowModal(false);
      await onRefresh();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal menyimpan jurnal mengajar.');
    } finally {
      setSaving(false);
    }
  }

  async function handleDelete(id: string) {
    await api.deleteTeachingJournal(id);
    await onRefresh();
  }

  function handleExportExcel() {
    const data = filteredJournals.map((j, idx) => {
      const cls = classes.find((c) => c.id === j.classId);
      return {
        No: idx + 1,
        Tanggal: j.date,
        Kelas: cls?.name || '-',
        'Mata Pelajaran': j.subject,
        'Guru Pengampu': j.teacherName,
        'Jam Ke': j.hourNumber,
        'Materi / Pokok Bahasan': j.topic,
        Kehadiran: j.attendanceSummary,
        Catatan: j.notes,
      };
    });
    const worksheet = XLSX.utils.json_to_sheet(data);
    const workbook = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(workbook, worksheet, 'Jurnal Mengajar');
    XLSX.writeFile(workbook, `Jurnal_Mengajar_${currentClass?.name || 'Semua_Kelas'}.xlsx`);
  }

  return (
    <div className="space-y-6">
      {/* Top Header */}
      <div className="bg-gradient-to-r from-orange-50/90 via-white to-amber-50/80 border border-orange-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-orange-200/60 pb-4">
          <div>
            <h2 className="text-xl font-bold text-slate-900">Jurnal Mengajar Guru</h2>
            <p className="text-sm text-slate-600 mt-0.5">
              Catatan harian pelaksanaan pembelajaran, pokok bahasan, kehadiran siswa, serta refleksi KBM guru di kelas.
            </p>
          </div>
          {(role === 'guru' || isAdmin) && (
            <button
              type="button"
              onClick={openAdd}
              className="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-orange-500 to-amber-500 hover:from-orange-600 hover:to-amber-600 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer"
            >
              <Plus className="w-4 h-4" />
              Catat Jurnal Mengajar
            </button>
          )}
        </div>

        {/* Filter Kelas & Pencarian */}
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="flex flex-wrap items-center gap-2">
            <select
              value={effectiveClassFilter}
              onChange={(e) => setSelectedClassId(e.target.value)}
              aria-label="Pilih Kelas Jurnal"
              className="px-3 py-1.5 text-xs font-semibold border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-orange-500"
            >
              <option value="ALL">Semua Kelas</option>
              {classes.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name} ({c.gradeLevel})
                </option>
              ))}
            </select>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <div className="relative w-60">
              <Search className="w-3.5 h-3.5 text-orange-500 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                placeholder="Cari materi, mapel, atau guru..."
                className="w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-orange-500"
              />
            </div>
            <button
              type="button"
              onClick={handleExportExcel}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg transition-colors whitespace-nowrap cursor-pointer"
            >
              <Download className="w-3.5 h-3.5" />
              Ekspor Excel
            </button>
            <button
              type="button"
              onClick={() => window.print()}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-lg transition-colors whitespace-nowrap cursor-pointer"
            >
              <Printer className="w-3.5 h-3.5" />
              Cetak
            </button>
          </div>
        </div>
      </div>

      {/* Jurnal Table */}
      <div className="bg-white border border-orange-100 rounded-2xl overflow-hidden shadow-xs">
        <div className="h-1.5 bg-gradient-to-r from-orange-500 to-amber-500" />
        <div className="px-6 py-4 bg-gradient-to-r from-orange-50/50 via-white to-amber-50/30 border-b border-orange-100 flex items-center justify-between">
          <div>
            <h3 className="text-base font-semibold text-slate-900">
              Daftar Jurnal Mengajar {effectiveClassFilter === 'ALL' ? '(Semua Kelas)' : `— ${currentClass?.name}`}
            </h3>
            <p className="text-xs text-slate-500 mt-0.5">
              Riwayat pencatatan agenda harian mengajar guru pengampu.
            </p>
          </div>
          <span className="text-xs font-mono font-semibold px-2.5 py-1 rounded-md bg-orange-50 text-orange-800 border border-orange-200">
            {filteredJournals.length} Catatan Jurnal
          </span>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-slate-100 bg-slate-50 text-left text-xs font-semibold text-slate-700">
                <th className="py-3 px-4 text-center w-12">No</th>
                <th className="py-3 px-4 w-28 whitespace-nowrap">Tanggal</th>
                <th className="py-3 px-4 w-28 whitespace-nowrap">Kelas</th>
                <th className="py-3 px-4 min-w-[180px]">Mata Pelajaran &amp; Jam</th>
                <th className="py-3 px-4 min-w-[240px]">Materi / Pokok Bahasan &amp; Catatan</th>
                <th className="py-3 px-4 min-w-[180px]">Kehadiran &amp; Guru</th>
                {(role === 'guru' || isAdmin) && (
                  <th className="py-3 px-4 text-center w-28">Aksi</th>
                )}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filteredJournals.map((item, idx) => {
                const cls = classes.find((c) => c.id === item.classId);
                return (
                  <tr key={item.id} className="hover:bg-orange-50/25 transition-colors">
                    <td className="py-3 px-4 text-center font-mono tabular-nums text-xs text-slate-500">
                      {idx + 1}
                    </td>
                    <td className="py-3 px-4 font-mono tabular-nums text-xs font-semibold text-slate-700 whitespace-nowrap">
                      {item.date}
                    </td>
                    <td className="py-3 px-4 font-semibold text-slate-900 whitespace-nowrap">
                      {cls?.name || '—'}
                    </td>
                    <td className="py-3 px-4">
                      <div className="font-bold text-slate-900">{item.subject}</div>
                      <div className="text-[11px] font-mono text-orange-700 font-semibold mt-0.5">{item.hourNumber}</div>
                    </td>
                    <td className="py-3 px-4 space-y-1">
                      <div className="text-xs font-semibold text-slate-900">{item.topic}</div>
                      <div className="text-[11px] text-slate-600 leading-relaxed">{item.notes}</div>
                    </td>
                    <td className="py-3 px-4 space-y-1">
                      <div className="text-[11px] font-mono font-medium text-slate-700">{item.attendanceSummary}</div>
                      <div className="text-[11px] text-slate-500 italic">Oleh: {item.teacherName}</div>
                    </td>
                    {(role === 'guru' || isAdmin) && (
                      <td className="py-3 px-4 text-center">
                        <div className="flex items-center justify-center gap-1.5">
                          <button
                            type="button"
                            onClick={() => openEdit(item)}
                            title="Edit Jurnal"
                            className="p-1 text-slate-600 hover:text-orange-600 hover:bg-orange-50 rounded-lg transition-colors cursor-pointer"
                          >
                            <Edit3 className="w-4 h-4" />
                          </button>
                          <button
                            type="button"
                            onClick={() => handleDelete(item.id)}
                            title="Hapus Jurnal"
                            className="p-1 text-slate-600 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer"
                          >
                            <Trash2 className="w-4 h-4" />
                          </button>
                        </div>
                      </td>
                    )}
                  </tr>
                );
              })}
              {filteredJournals.length === 0 && (
                <tr>
                  <td
                    colSpan={(role === 'guru' || isAdmin) ? 7 : 6}
                    className="py-12 text-center text-sm text-slate-500"
                  >
                    Belum ada catatan jurnal mengajar yang tersimpan.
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
          <div className="bg-white border border-slate-200 rounded-2xl max-w-xl w-full overflow-hidden shadow-xl animate-in fade-in zoom-in-95 duration-150">
            <div className="px-6 py-4 bg-gradient-to-r from-orange-500 to-amber-500 text-white flex items-center justify-between">
              <h3 className="text-base font-bold">
                {editingId ? 'Edit Jurnal Mengajar' : 'Catat Jurnal Mengajar Baru'}
              </h3>
              <button
                type="button"
                onClick={() => setShowModal(false)}
                className="p-1 text-white/80 hover:text-white rounded-lg transition-colors cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleSubmit} className="p-6 space-y-4 max-h-[80vh] overflow-y-auto">
              {error && (
                <div className="text-xs font-medium text-rose-800 bg-rose-50 border border-rose-200 rounded-xl px-3 py-2">
                  {error}
                </div>
              )}

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">
                    Tanggal KBM
                  </label>
                  <input
                    type="date"
                    required
                    value={date}
                    onChange={(e) => setDate(e.target.value)}
                    className="w-full px-3 py-2 text-xs font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-500"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">
                    Pilih Kelas
                  </label>
                  <select
                    value={classId}
                    onChange={(e) => setClassId(e.target.value)}
                    className="w-full px-3 py-2 text-xs font-semibold border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-orange-500"
                  >
                    {classes.map((c) => (
                      <option key={c.id} value={c.id}>
                        {c.name} ({c.gradeLevel})
                      </option>
                    ))}
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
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
                    className="w-full px-3 py-2 text-xs font-semibold border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-orange-500"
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
                    Jam Pelajaran (Ke-)
                  </label>
                  <input
                    type="text"
                    required
                    value={hourNumber}
                    onChange={(e) => setHourNumber(e.target.value)}
                    placeholder="Contoh: Jam Ke 1-2 (07:00 - 08:30)"
                    className="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-500"
                  />
                </div>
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
                  placeholder="Nama guru pengampu..."
                  className="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-500"
                />
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Materi / Pokok Bahasan
                </label>
                <input
                  type="text"
                  required
                  value={topic}
                  onChange={(e) => setTopic(e.target.value)}
                  placeholder="Contoh: Persamaan Linear Satu Variabel & Penerapannya..."
                  className="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-500"
                />
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Ringkasan Kehadiran Siswa
                </label>
                <input
                  type="text"
                  value={attendanceSummary}
                  onChange={(e) => setAttendanceSummary(e.target.value)}
                  placeholder="Contoh: Hadir: 31, Sakit: 1, Izin: 0, Alpha: 0"
                  className="w-full px-3 py-2 text-xs font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-500"
                />
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Catatan KBM / Hambatan &amp; Tindak Lanjut
                </label>
                <textarea
                  rows={3}
                  value={notes}
                  onChange={(e) => setNotes(e.target.value)}
                  placeholder="Tuliskan catatan pelaksanaan KBM, keaktifan siswa, atau penugasan..."
                  className="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-orange-500 resize-none"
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
                  className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-orange-600 hover:bg-orange-700 disabled:opacity-50 rounded-xl shadow-xs cursor-pointer"
                >
                  <Check className="w-4 h-4" />
                  {saving ? 'Menyimpan...' : 'Simpan Jurnal Mengajar'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
