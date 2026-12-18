import { BookMarked, Edit3, Plus, Search, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { api } from '../api.ts';
import type {
  GradeRecord,
  MaterialItem,
  MenuKey,
  SubjectItem,
  UserRole,
} from '../types.ts';

interface SubjectsViewProps {
  subjectItems: SubjectItem[];
  materials: MaterialItem[];
  grades: GradeRecord[];
  role: UserRole;
  isAdmin?: boolean;
  onRefresh: () => Promise<void>;
  onNavigate: (menu: MenuKey) => void;
}

export function SubjectsView({
  subjectItems,
  role,
  isAdmin = false,
  onRefresh,
  onNavigate,
}: SubjectsViewProps) {
  const [searchQuery, setSearchQuery] = useState('');

  const [showForm, setShowForm] = useState(false);
  const [editingId, setEditingId] = useState<string | null>(null);
  const [code, setCode] = useState('');
  const [name, setName] = useState('');
  const [kkm, setKkm] = useState('75');
  const [hoursPerWeek, setHoursPerWeek] = useState('3');
  const [teacherName, setTeacherName] = useState('');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  const filteredSubjects = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    return subjectItems.filter((item) => {
      return (
        !q ||
        item.code.toLowerCase().includes(q) ||
        item.name.toLowerCase().includes(q) ||
        item.teacherName.toLowerCase().includes(q)
      );
    });
  }, [subjectItems, searchQuery]);

  const totalWeeklyHours = subjectItems.reduce((acc, s) => acc + s.hoursPerWeek, 0);

  function openAdd() {
    setEditingId(null);
    setCode(`MP-${String(subjectItems.length + 1).padStart(2, '0')}`);
    setName('');
    setKkm('75');
    setHoursPerWeek('3');
    setTeacherName('');
    setError('');
    setShowForm(true);
  }

  function openEdit(item: SubjectItem) {
    setEditingId(item.id);
    setCode(item.code);
    setName(item.name);
    setKkm(String(item.kkm));
    setHoursPerWeek(String(item.hoursPerWeek));
    setTeacherName(item.teacherName);
    setError('');
    setShowForm(true);
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError('');
    setSaving(true);
    try {
      const existingItem = editingId
        ? subjectItems.find((s) => s.id === editingId)
        : undefined;
      const payload = {
        code: code.trim() || `MP-${String(subjectItems.length + 1).padStart(2, '0')}`,
        name: name.trim(),
        group: existingItem?.group || 'Umum',
        kkm: Math.max(0, Math.min(100, Number(kkm) || 75)),
        hoursPerWeek: Math.max(1, Math.min(20, Number(hoursPerWeek) || 2)),
        teacherName: teacherName.trim() || 'Guru Mata Pelajaran',
        status: existingItem?.status || ('Aktif' as const),
      };
      if (editingId) {
        await api.updateSubject(editingId, payload);
      } else {
        await api.createSubject(payload);
      }
      await onRefresh();
      setShowForm(false);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal menyimpan mata pelajaran.');
    } finally {
      setSaving(false);
    }
  }

  async function handleDelete(item: SubjectItem) {
    await api.deleteSubject(item.id);
    await onRefresh();
  }

  return (
    <div className="space-y-6">
      {/* Top Header: Keterangan di atas, Tombol & Kontrol di bawah */}
      <div className="bg-gradient-to-r from-sky-50/90 via-white to-indigo-50/80 border border-sky-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
        <div className="border-b border-sky-200/60 pb-4">
          <h2 className="text-xl font-bold text-slate-900">Data Mata Pelajaran</h2>
          <p className="text-sm text-slate-600 mt-1">
            Kelola daftar mata pelajaran, standar KKTP, jam pelajaran mingguan, serta guru pengampu yang terhubung ke Penilaian Guru dan Raport-STS.
          </p>
        </div>

        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="relative w-full sm:w-72">
            <Search className="w-3.5 h-3.5 text-sky-600 absolute left-3 top-1/2 -translate-y-1/2" />
            <input
              type="text"
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              placeholder="Cari kode, nama mapel, atau guru..."
              className="w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-sky-500"
            />
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              onClick={() => onNavigate('penilaian-input')}
              className="px-3.5 py-2 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl transition-colors whitespace-nowrap cursor-pointer"
            >
              Ke Penilaian Guru →
            </button>
            {role === 'guru' && (
              <button
                type="button"
                onClick={openAdd}
                className="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-sky-600 to-indigo-600 hover:from-sky-700 hover:to-indigo-700 rounded-xl shadow-xs transition-all whitespace-nowrap shrink-0 cursor-pointer"
              >
                <Plus className="w-4 h-4" />
                Tambah Mata Pelajaran
              </button>
            )}
          </div>
        </div>
      </div>

      {/* 2-Column Summary Strip */}
      <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div className="bg-gradient-to-br from-sky-50/90 via-white to-blue-50/60 border border-sky-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div className="h-1.5 bg-gradient-to-r from-sky-500 to-blue-500" />
          <div className="px-5 py-4">
            <div className="text-xs font-semibold text-sky-800">Total Mata Pelajaran</div>
            <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
              {subjectItems.length}
            </div>
          </div>
        </div>
        <div className="bg-gradient-to-br from-indigo-50/90 via-white to-violet-50/60 border border-indigo-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div className="h-1.5 bg-gradient-to-r from-indigo-500 to-violet-500" />
          <div className="px-5 py-4">
            <div className="text-xs font-semibold text-indigo-800">Total Beban JP / Minggu</div>
            <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
              {totalWeeklyHours} JP
            </div>
          </div>
        </div>
      </div>

      {/* Add / Edit Form */}
      {showForm && role === 'guru' && (
        <form
          onSubmit={handleSubmit}
          className="bg-white border border-sky-200/80 rounded-2xl overflow-hidden shadow-xs"
        >
          <div className="h-1.5 w-full bg-gradient-to-r from-sky-500 to-indigo-500" />
          <div className="p-6 space-y-4">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <div className="flex items-center gap-2.5">
                <span className="p-2 rounded-lg bg-sky-100 text-sky-700">
                  <BookMarked className="w-4 h-4" />
                </span>
                <h3 className="text-base font-semibold text-slate-900">
                  {editingId ? 'Ubah Mata Pelajaran' : 'Tambah Mata Pelajaran Baru'}
                </h3>
              </div>
              <button
                type="button"
                onClick={() => setShowForm(false)}
                className="text-xs font-medium text-slate-500 hover:text-slate-800 cursor-pointer"
              >
                Tutup
              </button>
            </div>

            {error && (
              <div className="text-sm text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-4 py-2.5">
                {error}
              </div>
            )}

            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-4">
              <div className="lg:col-span-3">
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  Kode Mapel
                </label>
                <input
                  type="text"
                  required
                  placeholder="Contoh: FIS-06"
                  value={code}
                  onChange={(e) => setCode(e.target.value)}
                  className="w-full px-3 py-2 text-sm font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-sky-600"
                />
              </div>

              <div className="lg:col-span-9">
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  Nama Mata Pelajaran
                </label>
                <input
                  type="text"
                  required
                  placeholder="Contoh: Sejarah Indonesia"
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-sky-600"
                />
              </div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-4">
              <div className="lg:col-span-6">
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  Guru Pengampu Utama
                </label>
                <input
                  type="text"
                  placeholder="Nama lengkap & gelar guru"
                  value={teacherName}
                  onChange={(e) => setTeacherName(e.target.value)}
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-sky-600"
                />
              </div>

              <div className="lg:col-span-3">
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  Standar KKTP / KKM
                </label>
                <input
                  type="number"
                  min={0}
                  max={100}
                  required
                  value={kkm}
                  onChange={(e) => setKkm(e.target.value)}
                  className="w-full px-3 py-2 text-sm font-mono tabular-nums border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-sky-600"
                />
              </div>

              <div className="lg:col-span-3">
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  Jam Pelajaran / Minggu
                </label>
                <input
                  type="number"
                  min={1}
                  max={20}
                  required
                  value={hoursPerWeek}
                  onChange={(e) => setHoursPerWeek(e.target.value)}
                  className="w-full px-3 py-2 text-sm font-mono tabular-nums border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-sky-600"
                />
              </div>
            </div>

            <div className="flex items-center justify-end gap-3 pt-2">
              <button
                type="button"
                onClick={() => setShowForm(false)}
                className="px-4 py-2 text-sm font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors cursor-pointer"
              >
                Batal
              </button>
              <button
                type="submit"
                disabled={saving}
                className="px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-sky-600 to-indigo-600 hover:from-sky-700 hover:to-indigo-700 disabled:opacity-50 rounded-lg transition-colors cursor-pointer"
              >
                {saving
                  ? 'Menyimpan...'
                  : editingId
                  ? 'Simpan Perubahan'
                  : 'Simpan Mata Pelajaran'}
              </button>
            </div>
          </div>
        </form>
      )}

      {/* Data Table */}
      <div className="bg-white border border-sky-100 rounded-2xl overflow-hidden shadow-xs">
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-sky-100 bg-gradient-to-r from-sky-50/90 to-indigo-50/60 text-left text-xs font-semibold text-sky-950">
                <th className="py-3.5 px-6 w-28">Kode</th>
                <th className="py-3.5 px-4">Mata Pelajaran</th>
                <th className="py-3.5 px-4">Guru Pengampu</th>
                <th className="py-3.5 px-4 text-right">KKTP</th>
                <th className="py-3.5 px-4 text-right">JP / Minggu</th>
                {role === 'guru' && <th className="py-3.5 px-6 text-right">Aksi</th>}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filteredSubjects.map((item) => (
                <tr key={item.id} className="hover:bg-sky-50/35 transition-colors">
                  <td className="py-4 px-6 font-mono tabular-nums text-xs font-semibold text-sky-800 whitespace-nowrap">
                    {item.code}
                  </td>
                  <td className="py-4 px-4 font-semibold text-slate-900 whitespace-nowrap">
                    {item.name}
                  </td>
                  <td className="py-4 px-4 text-slate-700">{item.teacherName}</td>
                  <td className="py-4 px-4 text-right font-mono tabular-nums font-semibold text-slate-900">
                    {item.kkm}
                  </td>
                  <td className="py-4 px-4 text-right font-mono tabular-nums text-slate-700 whitespace-nowrap">
                    {item.hoursPerWeek} JP
                  </td>
                  {role === 'guru' && (
                    <td className="py-4 px-6 text-right whitespace-nowrap">
                      <div className="inline-flex items-center justify-end gap-1.5">
                        <button
                          type="button"
                          onClick={() => openEdit(item)}
                          title="Edit Mata Pelajaran"
                          className="p-1.5 text-slate-600 hover:text-sky-900 hover:bg-sky-50 rounded-md transition-colors cursor-pointer"
                        >
                          <Edit3 className="w-4 h-4" />
                        </button>
                        {isAdmin && (
                          <button
                            type="button"
                            onClick={() => handleDelete(item)}
                            title="Hapus Mata Pelajaran"
                            className="p-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded-md transition-colors cursor-pointer"
                          >
                            <Trash2 className="w-4 h-4" />
                          </button>
                        )}
                      </div>
                    </td>
                  )}
                </tr>
              ))}

              {filteredSubjects.length === 0 && (
                <tr>
                  <td
                    colSpan={role === 'guru' ? 6 : 5}
                    className="py-12 text-center text-sm text-slate-500"
                  >
                    Belum ada mata pelajaran yang sesuai dengan filter.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
}
