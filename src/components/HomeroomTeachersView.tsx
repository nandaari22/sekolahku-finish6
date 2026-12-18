import {
  Download,
  Edit3,
  FileSpreadsheet,
  Mail,
  Phone,
  Plus,
  Search,
  Trash2,
  Users,
  X,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import * as XLSX from 'xlsx';
import { api } from '../api.ts';
import type { ClassRoom, HomeroomTeacher, Student, UserRole } from '../types.ts';

interface HomeroomTeachersViewProps {
  homeroomTeachers: HomeroomTeacher[];
  classes: ClassRoom[];
  students: Student[];
  subjects: string[];
  role: UserRole;
  isAdmin?: boolean;
  onRefresh: () => Promise<void>;
  onSelectClassForStudents: (classId: string) => void;
}

const ROMAN_GRADE_RANK: Record<string, number> = {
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

function getClassSortRank(cls: ClassRoom): number {
  const sources = [cls.gradeLevel || '', cls.name || ''];
  for (const src of sources) {
    const upper = src.toUpperCase();
    const roman = upper.match(/\b(XII|XI|X|IX|VIII|VII|VI|V|IV|III|II|I)\b/);
    if (roman && ROMAN_GRADE_RANK[roman[1]]) {
      return ROMAN_GRADE_RANK[roman[1]];
    }
    const num = upper.match(/\d+/);
    if (num) {
      return parseInt(num[0], 10);
    }
  }
  return 999;
}

function compareClassSmallestFirst(a: ClassRoom, b: ClassRoom): number {
  const rankDiff = getClassSortRank(a) - getClassSortRank(b);
  if (rankDiff !== 0) return rankDiff;
  const nameDiff = a.name.localeCompare(b.name, 'id', { numeric: true, sensitivity: 'base' });
  if (nameDiff !== 0) return nameDiff;
  return a.gradeLevel.localeCompare(b.gradeLevel, 'id', { numeric: true, sensitivity: 'base' });
}

export function HomeroomTeachersView({
  homeroomTeachers,
  classes,
  students,
  subjects,
  role,
  isAdmin = false,
  onRefresh,
  onSelectClassForStudents,
}: HomeroomTeachersViewProps) {
  const [searchQuery, setSearchQuery] = useState('');
  const [statusFilter, setStatusFilter] = useState<'ALL' | 'Aktif' | 'Nonaktif'>('ALL');
  const [showForm, setShowForm] = useState(false);
  const [editingId, setEditingId] = useState<string | null>(null);

  const [nip, setNip] = useState('');
  const [name, setName] = useState('');
  const [subjectSpecialty, setSubjectSpecialty] = useState(subjects[0] || 'Matematika');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');
  const [classId, setClassId] = useState('');
  const [status, setStatus] = useState<'Aktif' | 'Nonaktif'>('Aktif');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [importing, setImporting] = useState(false);
  const [importNotice, setImportNotice] = useState('');
  const [importTone, setImportTone] = useState<'success' | 'warning'>('success');
  const [confirmDeleteAll, setConfirmDeleteAll] = useState(false);
  const [deletingAll, setDeletingAll] = useState(false);

  const sortedClasses = useMemo(
    () => [...classes].sort(compareClassSmallestFirst),
    [classes]
  );

  const filteredTeachers = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    const classById = new Map(classes.map((c) => [c.id, c]));
    return homeroomTeachers
      .filter((t) => {
        const clsName = classById.get(t.classId)?.name || '';
        const matchStatus = statusFilter === 'ALL' || t.status === statusFilter;
        const matchSearch =
          !q ||
          t.name.toLowerCase().includes(q) ||
          t.nip.toLowerCase().includes(q) ||
          t.subjectSpecialty.toLowerCase().includes(q) ||
          clsName.toLowerCase().includes(q);
        return matchStatus && matchSearch;
      })
      .sort((a, b) => {
        const clsA = classById.get(a.classId);
        const clsB = classById.get(b.classId);
        if (clsA && clsB) {
          const clsDiff = compareClassSmallestFirst(clsA, clsB);
          if (clsDiff !== 0) return clsDiff;
        } else if (clsA && !clsB) {
          return -1;
        } else if (!clsA && clsB) {
          return 1;
        }
        return a.name.localeCompare(b.name, 'id', { numeric: true, sensitivity: 'base' });
      });
  }, [homeroomTeachers, classes, searchQuery, statusFilter]);

  const activeCount = homeroomTeachers.filter((t) => t.status === 'Aktif').length;
  const assignedCount = homeroomTeachers.filter((t) => Boolean(t.classId)).length;
  const mentoredStudentsCount = useMemo(() => {
    const assignedClassIds = new Set(
      homeroomTeachers.map((t) => t.classId).filter((id) => Boolean(id))
    );
    return students.filter((s) => s.status === 'Aktif' && assignedClassIds.has(s.classId)).length;
  }, [homeroomTeachers, students]);

  function openAdd() {
    setEditingId(null);
    setNip('');
    setName('');
    setSubjectSpecialty(subjects[0] || 'Matematika');
    setPhone('');
    setEmail('');
    setClassId('');
    setStatus('Aktif');
    setError('');
    setShowForm(true);
  }

  function openEdit(teacher: HomeroomTeacher) {
    setEditingId(teacher.id);
    setNip(teacher.nip);
    setName(teacher.name);
    setSubjectSpecialty(teacher.subjectSpecialty);
    setPhone(teacher.phone);
    setEmail(teacher.email);
    setClassId(teacher.classId);
    setStatus(teacher.status);
    setError('');
    setShowForm(true);
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError('');
    setSaving(true);
    try {
      const payload = {
        nip: nip.trim() || '-',
        name: name.trim(),
        subjectSpecialty: subjectSpecialty.trim() || 'Umum',
        phone: phone.trim() || '-',
        email: email.trim() || '-',
        classId,
        status,
      };
      if (editingId) {
        await api.updateHomeroomTeacher(editingId, payload);
      } else {
        await api.createHomeroomTeacher(payload);
      }
      await onRefresh();
      setShowForm(false);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal menyimpan data wali kelas.');
    } finally {
      setSaving(false);
    }
  }

  async function handleDelete(teacher: HomeroomTeacher) {
    await api.deleteHomeroomTeacher(teacher.id);
    await onRefresh();
  }

  async function handleDeleteAll() {
    setDeletingAll(true);
    try {
      const res = await api.deleteAllHomeroomTeachers();
      await onRefresh();
      setConfirmDeleteAll(false);
      setImportTone('success');
      setImportNotice(`Berhasil menghapus semua data wali kelas (${res.deletedCount} data).`);
    } catch (err) {
      setImportTone('warning');
      setImportNotice(
        err instanceof Error ? err.message : 'Gagal menghapus semua data wali kelas.'
      );
    } finally {
      setDeletingAll(false);
    }
  }

  function handleDownloadTemplate() {
    const sampleClass1 = classes[0]?.name || 'X-A Merdeka';
    const sampleClass2 = classes[1]?.name || 'X-B Merdeka';
    const sampleRows = [
      {
        'NIP / NUPTK': '198506122010011005',
        'Nama Lengkap & Gelar': 'Siti Aminah, S.Pd.',
        'Mata Pelajaran Ampu': subjects[0] || 'Matematika',
        'No. Telepon / WhatsApp': '0812-3456-7890',
        'Email Sekolah': 'siti.aminah@ruangkelas.sch.id',
        'Kelas Binaan': sampleClass1,
        Status: 'Aktif',
      },
      {
        'NIP / NUPTK': '198809142014021003',
        'Nama Lengkap & Gelar': 'Hendra Wijaya, M.Pd.',
        'Mata Pelajaran Ampu': subjects[1] || 'Bahasa Indonesia',
        'No. Telepon / WhatsApp': '0813-9876-5432',
        'Email Sekolah': 'hendra.wijaya@ruangkelas.sch.id',
        'Kelas Binaan': sampleClass2,
        Status: 'Aktif',
      },
    ];
    const ws = XLSX.utils.json_to_sheet(sampleRows);
    ws['!cols'] = [
      { wch: 22 },
      { wch: 28 },
      { wch: 22 },
      { wch: 22 },
      { wch: 28 },
      { wch: 18 },
      { wch: 12 },
    ];
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Template Wali Kelas');
    XLSX.writeFile(wb, 'template-wali-kelas.xlsx');
  }

  async function handleImportExcel(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;

    const ext = file.name.split('.').pop()?.toLowerCase() || '';
    if (!['xlsx', 'xls', 'csv'].includes(ext)) {
      setImportTone('warning');
      setImportNotice('Format file harus berupa Excel (.xlsx, .xls) atau CSV (.csv).');
      return;
    }

    if (file.size > 5 * 1024 * 1024) {
      setImportTone('warning');
      setImportNotice('Ukuran file maksimal 5 MB.');
      return;
    }

    setImporting(true);
    setImportNotice('');
    try {
      const buffer = await file.arrayBuffer();
      const workbook = XLSX.read(buffer, { type: 'array' });
      const firstSheet = workbook.SheetNames[0];
      if (!firstSheet) {
        setImportTone('warning');
        setImportNotice('File Excel tidak memiliki lembar kerja (sheet).');
        return;
      }

      const sheet = workbook.Sheets[firstSheet];
      const rows = XLSX.utils.sheet_to_json<unknown[]>(sheet, {
        header: 1,
        defval: '',
      });

      const norm = (val: unknown) =>
        String(val ?? '')
          .trim()
          .toLowerCase()
          .replace(/\s+/g, ' ');

      let headerIdx = -1;
      let colNip = -1;
      let colName = -1;
      let colSubject = -1;
      let colPhone = -1;
      let colEmail = -1;
      let colClass = -1;
      let colStatus = -1;

      const scanLimit = Math.min(rows.length, 15);
      for (let i = 0; i < scanLimit; i++) {
        const row = rows[i];
        if (!Array.isArray(row)) continue;
        const headers = row.map(norm);

        const nameIdx = headers.findIndex(
          (h) =>
            h === 'nama' ||
            h === 'nama lengkap' ||
            h === 'nama lengkap & gelar' ||
            h === 'nama wali kelas' ||
            h === 'wali kelas' ||
            h === 'nama guru'
        );
        if (nameIdx !== -1) {
          headerIdx = i;
          colName = nameIdx;
          colNip = headers.findIndex(
            (h) => h === 'nip' || h === 'nip / nuptk' || h === 'nip/nuptk' || h === 'nuptk'
          );
          colSubject = headers.findIndex(
            (h) =>
              h === 'mapel' ||
              h === 'mata pelajaran' ||
              h === 'mata pelajaran ampu' ||
              h === 'bidang studi'
          );
          colPhone = headers.findIndex(
            (h) =>
              h === 'no. telepon / whatsapp' ||
              h === 'no telepon' ||
              h === 'no. telepon' ||
              h === 'telepon' ||
              h === 'no hp' ||
              h === 'hp' ||
              h === 'whatsapp' ||
              h === 'kontak'
          );
          colEmail = headers.findIndex(
            (h) => h === 'email' || h === 'email sekolah' || h === 'surel'
          );
          colClass = headers.findIndex(
            (h) =>
              h === 'kelas' ||
              h === 'kelas binaan' ||
              h === 'rombel' ||
              h === 'nama kelas'
          );
          colStatus = headers.findIndex(
            (h) => h === 'status' || h === 'status tugas'
          );
          break;
        }
      }

      if (headerIdx === -1 || colName === -1) {
        setImportTone('warning');
        setImportNotice(
          'Header kolom tidak dikenali. Pastikan ada kolom "Nama Lengkap & Gelar" (atau "Nama Wali Kelas"). Gunakan tombol Template Excel sebagai acuan.'
        );
        return;
      }

      const classByName = new Map<string, ClassRoom>();
      for (const cls of classes) {
        classByName.set(cls.name.trim().toLowerCase().replace(/\s+/g, ' '), cls);
      }

      const records: Array<Omit<HomeroomTeacher, 'id'>> = [];
      let skippedCount = 0;

      for (let i = headerIdx + 1; i < rows.length; i++) {
        const row = rows[i];
        if (!Array.isArray(row)) continue;
        const rawName = String(row[colName] ?? '').trim();
        if (!rawName) {
          const hasOtherData = row.some((cell) => String(cell ?? '').trim() !== '');
          if (hasOtherData) skippedCount += 1;
          continue;
        }

        const rawNip = colNip !== -1 ? String(row[colNip] ?? '').trim() : '';
        const rawSubject = colSubject !== -1 ? String(row[colSubject] ?? '').trim() : '';
        const rawPhone = colPhone !== -1 ? String(row[colPhone] ?? '').trim() : '';
        const rawEmail = colEmail !== -1 ? String(row[colEmail] ?? '').trim() : '';
        const rawClass = colClass !== -1 ? norm(row[colClass]) : '';
        const rawStatus = colStatus !== -1 ? norm(row[colStatus]) : '';

        const matchedClass = rawClass ? classByName.get(rawClass) : undefined;
        const parsedStatus: 'Aktif' | 'Nonaktif' =
          rawStatus === 'nonaktif' || rawStatus === 'tidak aktif' ? 'Nonaktif' : 'Aktif';

        records.push({
          nip: rawNip || '-',
          name: rawName,
          subjectSpecialty: rawSubject || subjects[0] || 'Umum',
          phone: rawPhone || '-',
          email: rawEmail || '-',
          classId: matchedClass?.id || '',
          status: parsedStatus,
        });
      }

      if (records.length === 0) {
        setImportTone('warning');
        setImportNotice(`Tidak ditemukan baris data wali kelas yang valid pada file "${file.name}".`);
        return;
      }

      const result = await api.importHomeroomTeachersBulk(records);
      await onRefresh();
      setImportTone('success');
      setImportNotice(
        `Berhasil mengimpor ${result.total} data wali kelas (${result.createdCount} baru, ${result.updatedCount} diperbarui${
          skippedCount > 0 ? `, ${skippedCount} baris dilewati` : ''
        }).`
      );
    } catch (err) {
      setImportTone('warning');
      setImportNotice(
        err instanceof Error
          ? err.message
          : 'Gagal membaca file Excel. Pastikan format file .xlsx, .xls, atau .csv valid.'
      );
    } finally {
      setImporting(false);
    }
  }

  return (
    <div className="space-y-6">
      {/* Top Header: Keterangan di bagian atas, Tombol & Kontrol di bawah */}
      <div className="bg-gradient-to-r from-cyan-50/90 via-white to-sky-50/80 border border-cyan-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
        <div className="border-b border-cyan-200/60 pb-4">
          <h2 className="text-xl font-bold text-slate-900">Data Wali Kelas</h2>
          <p className="text-sm text-slate-600 mt-1">
            Kelola profil wali kelas, mata pelajaran ampu, kontak resmi, serta penugasan kelas binaan yang terhubung langsung ke Data Kelas.
          </p>
        </div>

        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="flex flex-wrap items-center gap-2.5">
            <div className="inline-flex items-center gap-1 p-1 bg-white/85 border border-cyan-200/70 rounded-xl shadow-xs">
              {(['ALL', 'Aktif', 'Nonaktif'] as const).map((st) => (
                <button
                  key={st}
                  type="button"
                  onClick={() => setStatusFilter(st)}
                  className={`px-3 py-1.5 text-xs font-semibold rounded-lg transition-all whitespace-nowrap cursor-pointer ${
                    statusFilter === st
                      ? 'bg-gradient-to-r from-cyan-600 to-blue-600 text-white shadow-sm'
                      : 'text-slate-600 hover:text-cyan-800 hover:bg-cyan-50/70'
                  }`}
                >
                  {st === 'ALL' ? `Semua (${homeroomTeachers.length})` : st}
                </button>
              ))}
            </div>

            <div className="relative w-64">
              <Search className="w-3.5 h-3.5 text-cyan-600 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                placeholder="Cari nama, NIP, mapel, atau kelas..."
                className="w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-cyan-500"
              />
            </div>
          </div>

          {role === 'guru' && (
            <div className="flex flex-wrap items-center gap-2">
              <button
                type="button"
                onClick={handleDownloadTemplate}
                className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-cyan-900 bg-white hover:bg-cyan-50 border border-cyan-200 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer"
              >
                <Download className="w-3.5 h-3.5" />
                Template Excel
              </button>
              <label
                className={`inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 ${
                  importing ? 'opacity-60 pointer-events-none' : 'cursor-pointer'
                }`}
              >
                <FileSpreadsheet className="w-4 h-4 text-emerald-700" />
                <span>{importing ? 'Mengimpor...' : 'Impor Excel'}</span>
                <input
                  type="file"
                  accept=".xlsx,.xls,.csv"
                  disabled={importing}
                  onChange={handleImportExcel}
                  className="hidden"
                />
              </label>
              <button
                type="button"
                onClick={openAdd}
                className="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-cyan-600 to-blue-600 hover:from-cyan-700 hover:to-blue-700 rounded-xl shadow-xs transition-all whitespace-nowrap shrink-0 cursor-pointer"
              >
                <Plus className="w-4 h-4" />
                Tambah Wali Kelas
              </button>
              {isAdmin && (
                <button
                  type="button"
                  onClick={() => setConfirmDeleteAll(true)}
                  disabled={homeroomTeachers.length === 0 || deletingAll}
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer"
                >
                  <Trash2 className="w-3.5 h-3.5" />
                  Hapus Semua
                </button>
              )}
            </div>
          )}
        </div>
      </div>

      {confirmDeleteAll && isAdmin && (
        <div className="bg-rose-50 border border-rose-200 rounded-2xl p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-xs">
          <div className="text-xs text-rose-900">
            <span className="font-bold">Konfirmasi Hapus Semua Data Wali Kelas: </span>
            Seluruh {homeroomTeachers.length} data wali kelas akan dihapus dan penugasan wali kelas pada setiap kelas akan dikosongkan. Tindakan ini tidak dapat dibatalkan.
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

      {importNotice && (
        <div
          className={`rounded-xl border px-4 py-3 text-xs flex items-center justify-between gap-3 ${
            importTone === 'success'
              ? 'bg-emerald-50 border-emerald-200 text-emerald-900'
              : 'bg-amber-50 border-amber-200 text-amber-900'
          }`}
        >
          <span className="font-medium">{importNotice}</span>
          <button
            type="button"
            onClick={() => setImportNotice('')}
            aria-label="Tutup pemberitahuan"
            className="p-1 hover:bg-black/5 rounded-md cursor-pointer shrink-0"
          >
            <X className="w-3.5 h-3.5" />
          </button>
        </div>
      )}

      {/* 3-Column Summary Strip */}
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-gradient-to-br from-cyan-50/90 via-white to-sky-50/60 border border-cyan-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div className="h-1.5 bg-gradient-to-r from-cyan-500 to-blue-500" />
          <div className="px-5 py-4">
            <div className="text-xs font-semibold text-cyan-800">Wali Kelas Aktif</div>
            <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
              {activeCount}
            </div>
          </div>
        </div>
        <div className="bg-gradient-to-br from-emerald-50/90 via-white to-teal-50/60 border border-emerald-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div className="h-1.5 bg-gradient-to-r from-emerald-500 to-teal-500" />
          <div className="px-5 py-4">
            <div className="text-xs font-semibold text-emerald-800">Memegang Kelas Binaan</div>
            <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
              {assignedCount}
            </div>
          </div>
        </div>
        <div className="bg-gradient-to-br from-indigo-50/90 via-white to-violet-50/60 border border-indigo-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div className="h-1.5 bg-gradient-to-r from-indigo-500 to-violet-500" />
          <div className="px-5 py-4">
            <div className="text-xs font-semibold text-indigo-800">Total Siswa Binaan</div>
            <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
              {mentoredStudentsCount}
            </div>
          </div>
        </div>
      </div>

      {/* Add / Edit Form */}
      {showForm && role === 'guru' && (
        <form
          onSubmit={handleSubmit}
          className="bg-white border border-cyan-200/80 rounded-2xl overflow-hidden shadow-xs"
        >
          <div className="h-1.5 w-full bg-gradient-to-r from-cyan-500 to-blue-500" />
          <div className="p-6 space-y-4">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="text-base font-semibold text-slate-900">
                {editingId ? 'Ubah Data Wali Kelas' : 'Tambah Wali Kelas Baru'}
              </h3>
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
            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  NIP / NUPTK
                </label>
                <input
                  type="text"
                  placeholder="Contoh: 198506122010011005"
                  value={nip}
                  onChange={(e) => setNip(e.target.value)}
                  className="w-full px-3 py-2 text-sm font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-600"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  Nama Lengkap &amp; Gelar
                </label>
                <input
                  type="text"
                  required
                  placeholder="Contoh: Siti Aminah, S.Pd."
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-600"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  Mata Pelajaran Ampu
                </label>
                <input
                  type="text"
                  list="wali-kelas-subject-options"
                  value={subjectSpecialty}
                  onChange={(e) => setSubjectSpecialty(e.target.value)}
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-600"
                />
                <datalist id="wali-kelas-subject-options">
                  {subjects.map((subj) => (
                    <option key={subj} value={subj} />
                  ))}
                </datalist>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  No. Telepon / WhatsApp
                </label>
                <input
                  type="text"
                  placeholder="0812-xxxx-xxxx"
                  value={phone}
                  onChange={(e) => setPhone(e.target.value)}
                  className="w-full px-3 py-2 text-sm font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-600"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  Email Sekolah
                </label>
                <input
                  type="email"
                  placeholder="nama@ruangkelas.sch.id"
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-600"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  Kelas Binaan
                </label>
                <select
                  value={classId}
                  onChange={(e) => setClassId(e.target.value)}
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-cyan-600"
                >
                  <option value="">Belum Ditugaskan</option>
                  {sortedClasses.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.name} ({c.gradeLevel})
                    </option>
                  ))}
                </select>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  Status Tugas
                </label>
                <select
                  value={status}
                  onChange={(e) => setStatus(e.target.value as 'Aktif' | 'Nonaktif')}
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-cyan-600"
                >
                  <option value="Aktif">Aktif</option>
                  <option value="Nonaktif">Nonaktif</option>
                </select>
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
                className="px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-cyan-600 to-blue-600 hover:from-cyan-700 hover:to-blue-700 disabled:opacity-50 rounded-lg transition-colors cursor-pointer"
              >
                {saving ? 'Menyimpan...' : editingId ? 'Simpan Perubahan' : 'Simpan Wali Kelas'}
              </button>
            </div>
          </div>
        </form>
      )}

      {/* Wali Kelas Data Table */}
      <div className="bg-white border border-cyan-100 rounded-2xl overflow-hidden shadow-xs">
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-cyan-100 bg-gradient-to-r from-cyan-50/90 to-sky-50/60 text-left text-xs font-semibold text-cyan-950">
                <th className="py-3.5 px-6">NIP</th>
                <th className="py-3.5 px-4">Nama Wali Kelas &amp; Mapel</th>
                <th className="py-3.5 px-4">Kelas Binaan</th>
                <th className="py-3.5 px-4">Kontak</th>
                <th className="py-3.5 px-4">Status</th>
                <th className="py-3.5 px-6 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filteredTeachers.map((teacher) => {
                const cls = classes.find((c) => c.id === teacher.classId);
                const studentCount = cls
                  ? students.filter((s) => s.classId === cls.id && s.status === 'Aktif').length
                  : 0;
                return (
                  <tr key={teacher.id} className="hover:bg-cyan-50/35 transition-colors">
                    <td className="py-4 px-6 font-mono tabular-nums text-xs text-slate-600 whitespace-nowrap">
                      {teacher.nip}
                    </td>
                    <td className="py-4 px-4">
                      <div className="font-semibold text-slate-900">{teacher.name}</div>
                      <div className="text-xs text-cyan-700 font-medium mt-0.5">
                        Mapel: {teacher.subjectSpecialty}
                      </div>
                    </td>
                    <td className="py-4 px-4 whitespace-nowrap">
                      {cls ? (
                        <div>
                          <div className="font-semibold text-indigo-900">{cls.name}</div>
                          <div className="text-xs font-mono tabular-nums text-slate-500">
                            {studentCount} siswa aktif
                          </div>
                        </div>
                      ) : (
                        <span className="text-xs text-slate-400">Belum ditugaskan</span>
                      )}
                    </td>
                    <td className="py-4 px-4 text-xs text-slate-600">
                      <div className="flex items-center gap-1.5 font-mono">
                        <Phone className="w-3.5 h-3.5 text-cyan-600 shrink-0" />
                        <span>{teacher.phone}</span>
                      </div>
                      {teacher.email && teacher.email !== '-' && (
                        <div className="flex items-center gap-1.5 mt-0.5 text-slate-500">
                          <Mail className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                          <span>{teacher.email}</span>
                        </div>
                      )}
                    </td>
                    <td className="py-4 px-4 whitespace-nowrap">
                      <span
                        className={`text-xs font-semibold ${
                          teacher.status === 'Aktif' ? 'text-emerald-700' : 'text-slate-500'
                        }`}
                      >
                        {teacher.status}
                      </span>
                    </td>
                    <td className="py-4 px-6 text-right whitespace-nowrap">
                      <div className="inline-flex items-center justify-end gap-2">
                        {cls && (
                          <button
                            type="button"
                            onClick={() => onSelectClassForStudents(cls.id)}
                            title="Lihat Siswa Binaan"
                            className="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-cyan-800 bg-cyan-50 hover:bg-cyan-100 rounded-lg transition-colors cursor-pointer"
                          >
                            <Users className="w-3.5 h-3.5" />
                            Siswa
                          </button>
                        )}
                        {role === 'guru' && (
                          <>
                            <button
                              type="button"
                              onClick={() => openEdit(teacher)}
                              title="Edit Wali Kelas"
                              className="p-1.5 text-slate-600 hover:text-cyan-900 hover:bg-cyan-50 rounded-md transition-colors cursor-pointer"
                            >
                              <Edit3 className="w-4 h-4" />
                            </button>
                            {isAdmin && (
                              <button
                                type="button"
                                onClick={() => handleDelete(teacher)}
                                title="Hapus Wali Kelas"
                                className="p-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded-md transition-colors cursor-pointer"
                              >
                                <Trash2 className="w-4 h-4" />
                              </button>
                            )}
                          </>
                        )}
                      </div>
                    </td>
                  </tr>
                );
              })}
              {filteredTeachers.length === 0 && (
                <tr>
                  <td colSpan={6} className="py-12 text-center text-sm text-slate-500">
                    Belum ada data wali kelas yang sesuai dengan filter.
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
