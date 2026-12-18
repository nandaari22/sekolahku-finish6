import { DatabaseZap, Download, Edit3, FileSpreadsheet, Plus, Trash2, Users, X } from 'lucide-react';
import { useMemo, useState } from 'react';
import * as XLSX from 'xlsx';
import { api } from '../api.ts';
import type { AcademicYearPeriod, ClassRoom, Student } from '../types.ts';
import { PromotePullModal } from './PromotePullModal.tsx';

const STANDARD_GRADE_LEVELS = [
  'Kelas VII',
  'Kelas VIII',
  'Kelas IX',
  'Kelas X',
  'Kelas XI',
  'Kelas XII',
];

function normalizeGradeLevel(rawGrade: string, className: string): string {
  const map: Record<string, string> = {
    '7': 'Kelas VII',
    vii: 'Kelas VII',
    '8': 'Kelas VIII',
    viii: 'Kelas VIII',
    '9': 'Kelas IX',
    ix: 'Kelas IX',
    '10': 'Kelas X',
    x: 'Kelas X',
    '11': 'Kelas XI',
    xi: 'Kelas XI',
    '12': 'Kelas XII',
    xii: 'Kelas XII',
  };
  const clean = rawGrade.trim();
  if (clean) {
    const m = clean.match(/^(?:kelas\s+)?(vii|viii|ix|x|xi|xii|7|8|9|10|11|12)$/i);
    if (m) {
      return map[m[1].toLowerCase()] || clean;
    }
    return clean;
  }
  const clsMatch = className.trim().match(/^(xii|xi|x|ix|viii|vii|12|11|10|9|8|7)\b/i);
  if (clsMatch) {
    return map[clsMatch[1].toLowerCase()] || 'Kelas X';
  }
  return 'Kelas X';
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
  return a.academicYear.localeCompare(b.academicYear, 'id', { numeric: true, sensitivity: 'base' });
}

interface ClassesViewProps {
  classes: ClassRoom[];
  students: Student[];
  activeAcademicYear?: string;
  academicYears?: AcademicYearPeriod[];
  activeAcademicYearId?: string;
  isAdmin?: boolean;
  onRefresh: () => Promise<void>;
  onSelectClassForStudents: (classId: string) => void;
}

export function ClassesView({
  classes,
  students,
  activeAcademicYear = '2026/2027',
  academicYears = [],
  activeAcademicYearId,
  isAdmin = false,
  onRefresh,
  onSelectClassForStudents,
}: ClassesViewProps) {
  const [showForm, setShowForm] = useState(false);
  const [editingId, setEditingId] = useState<string | null>(null);
  const [name, setName] = useState('');
  const [gradeLevel, setGradeLevel] = useState('Kelas X');
  const [academicYear, setAcademicYear] = useState(activeAcademicYear);
  const [capacity, setCapacity] = useState('32');
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [confirmDeleteAll, setConfirmDeleteAll] = useState(false);
  const [deletingAll, setDeletingAll] = useState(false);
  const [importing, setImporting] = useState(false);
  const [notice, setNotice] = useState('');
  const [noticeTone, setNoticeTone] = useState<'success' | 'warning'>('success');
  const [showPromoteModal, setShowPromoteModal] = useState(false);

  const sortedClasses = useMemo(
    () => [...classes].sort(compareClassSmallestFirst),
    [classes]
  );

  function openAdd() {
    setEditingId(null);
    setName('');
    setGradeLevel('Kelas X');
    setAcademicYear(activeAcademicYear);
    setCapacity('32');
    setError('');
    setShowForm(true);
  }

  function openEdit(cls: ClassRoom) {
    setEditingId(cls.id);
    setName(cls.name);
    setGradeLevel(cls.gradeLevel);
    setAcademicYear(cls.academicYear);
    setCapacity(String(cls.capacity));
    setError('');
    setShowForm(true);
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError('');
    setSaving(true);
    try {
      if (editingId) {
        await api.updateClass(editingId, {
          name,
          gradeLevel,
          academicYear,
          capacity: Number(capacity) || 32,
        });
      } else {
        await api.createClass({
          name,
          gradeLevel,
          homeroomTeacher: '',
          academicYear,
          capacity: Number(capacity) || 32,
        });
      }
      await onRefresh();
      setShowForm(false);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal menyimpan kelas.');
    } finally {
      setSaving(false);
    }
  }

  async function handleDelete(cls: ClassRoom) {
    await api.deleteClass(cls.id);
    await onRefresh();
  }

  async function handleDeleteAll() {
    setDeletingAll(true);
    try {
      const res = await api.deleteAllClasses();
      await onRefresh();
      setConfirmDeleteAll(false);
      setShowForm(false);
      setNoticeTone('success');
      setNotice(`Berhasil menghapus semua data kelas (${res.deletedCount} kelas).`);
    } catch (err) {
      setNoticeTone('warning');
      setNotice(err instanceof Error ? err.message : 'Gagal menghapus semua data kelas.');
    } finally {
      setDeletingAll(false);
    }
  }

  function handleDownloadTemplate() {
    const sampleRows = [
      {
        'Nama Kelas': 'X-A Merdeka',
        Tingkat: 'Kelas X',
        'Tahun Ajaran': '2026/2027',
        'Kapasitas Maksimal': 32,
      },
      {
        'Nama Kelas': 'X-B Merdeka',
        Tingkat: 'Kelas X',
        'Tahun Ajaran': '2026/2027',
        'Kapasitas Maksimal': 32,
      },
      {
        'Nama Kelas': 'XI-A Merdeka',
        Tingkat: 'Kelas XI',
        'Tahun Ajaran': '2026/2027',
        'Kapasitas Maksimal': 34,
      },
    ];
    const ws = XLSX.utils.json_to_sheet(sampleRows);
    ws['!cols'] = [{ wch: 20 }, { wch: 16 }, { wch: 16 }, { wch: 20 }];
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Template Data Kelas');
    XLSX.writeFile(wb, 'template-data-kelas.xlsx');
  }

  async function handleImportExcel(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;

    const ext = file.name.split('.').pop()?.toLowerCase() || '';
    if (!['xlsx', 'xls', 'csv'].includes(ext)) {
      setNoticeTone('warning');
      setNotice('Format file harus berupa Excel (.xlsx, .xls) atau CSV (.csv).');
      return;
    }

    if (file.size > 5 * 1024 * 1024) {
      setNoticeTone('warning');
      setNotice('Ukuran file maksimal 5 MB.');
      return;
    }

    setImporting(true);
    setNotice('');
    try {
      const buffer = await file.arrayBuffer();
      const workbook = XLSX.read(buffer, { type: 'array' });
      const firstSheet = workbook.SheetNames[0];
      if (!firstSheet) {
        setNoticeTone('warning');
        setNotice('File Excel tidak memiliki lembar kerja (sheet).');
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
      let colName = -1;
      let colGrade = -1;
      let colYear = -1;
      let colCapacity = -1;
      let colHomeroom = -1;

      const scanLimit = Math.min(rows.length, 15);
      for (let i = 0; i < scanLimit; i++) {
        const row = rows[i];
        if (!Array.isArray(row)) continue;
        const headers = row.map(norm);

        const nameIdx = headers.findIndex(
          (h) =>
            h === 'nama kelas' ||
            h === 'kelas' ||
            h === 'rombongan belajar' ||
            h === 'rombel' ||
            h === 'nama rombel' ||
            h === 'kode kelas' ||
            h === 'nama'
        );
        if (nameIdx !== -1) {
          headerIdx = i;
          colName = nameIdx;
          colGrade = headers.findIndex(
            (h) =>
              h === 'tingkat' ||
              h === 'jenjang' ||
              h === 'tingkatan' ||
              h === 'tingkat kelas' ||
              h === 'kelas tingkat' ||
              h === 'level' ||
              h === 'fase'
          );
          colYear = headers.findIndex(
            (h) =>
              h === 'tahun ajaran' ||
              h === 'thn ajaran' ||
              h === 'tapel' ||
              h === 'ta' ||
              h === 'tahun' ||
              h === 'academic year' ||
              h === 'periode'
          );
          colCapacity = headers.findIndex(
            (h) =>
              h === 'kapasitas maksimal' ||
              h === 'kapasitas' ||
              h === 'kuota' ||
              h === 'daya tampung' ||
              h === 'maksimal siswa' ||
              h === 'jumlah maksimal' ||
              h === 'max siswa' ||
              h === 'capacity'
          );
          colHomeroom = headers.findIndex(
            (h) =>
              h === 'wali kelas' ||
              h === 'nama wali kelas' ||
              h === 'walikelas' ||
              h === 'homeroom teacher'
          );
          break;
        }
      }

      if (headerIdx === -1 || colName === -1) {
        setNoticeTone('warning');
        setNotice(
          'Header kolom tidak dikenali. Pastikan ada kolom "Nama Kelas". Gunakan tombol Template Excel sebagai acuan.'
        );
        return;
      }

      const records: Array<Omit<ClassRoom, 'id'>> = [];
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

        const rawGrade = colGrade !== -1 ? String(row[colGrade] ?? '').trim() : '';
        const rawYear = colYear !== -1 ? String(row[colYear] ?? '').trim() : '';
        const rawCap = colCapacity !== -1 ? String(row[colCapacity] ?? '').trim() : '';
        const rawHomeroom = colHomeroom !== -1 ? String(row[colHomeroom] ?? '').trim() : '';

        const numericCap = Number(rawCap.replace(/[^\d.-]/g, ''));
        const parsedCap =
          Number.isFinite(numericCap) && numericCap > 0
            ? Math.min(60, Math.max(1, Math.round(numericCap)))
            : 32;

        records.push({
          name: rawName,
          gradeLevel: normalizeGradeLevel(rawGrade, rawName),
          homeroomTeacher: rawHomeroom,
          academicYear: rawYear || '2026/2027',
          capacity: parsedCap,
        });
      }

      if (records.length === 0) {
        setNoticeTone('warning');
        setNotice(`Tidak ditemukan baris data kelas yang valid pada file "${file.name}".`);
        return;
      }

      const result = await api.importClassesBulk(records);
      await onRefresh();
      setNoticeTone('success');
      setNotice(
        `Berhasil mengimpor ${result.total} data kelas (${result.createdCount} baru, ${result.updatedCount} diperbarui${
          skippedCount > 0 ? `, ${skippedCount} baris dilewati` : ''
        }).`
      );
    } catch (err) {
      setNoticeTone('warning');
      setNotice(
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
      <div className="bg-gradient-to-r from-indigo-50/90 via-white to-violet-50/80 border border-indigo-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
        <div>
          <h2 className="text-xl font-bold text-slate-900">Data Kelas</h2>
          <p className="text-sm text-slate-600 mt-0.5">
            Kelola daftar rombongan belajar dan kapasitas ruang kelas.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2.5 pt-3.5 border-t border-indigo-200/60">
          <button
            type="button"
            onClick={handleDownloadTemplate}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-indigo-900 bg-white hover:bg-indigo-50 border border-indigo-200 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer"
          >
            <Download className="w-4 h-4" />
            Template Excel
          </button>
          <label
            className={`inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 ${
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
          {academicYears.length > 0 && (
            <button
              type="button"
              onClick={() => setShowPromoteModal(true)}
              className="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-amber-900 bg-amber-50 hover:bg-amber-100 border border-amber-300 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer"
            >
              <DatabaseZap className="w-4 h-4 text-amber-700" />
              Tarik Data
            </button>
          )}
          <button
            onClick={openAdd}
            className="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 rounded-xl shadow-xs transition-all whitespace-nowrap shrink-0 cursor-pointer"
          >
            <Plus className="w-4 h-4" />
            Tambah Kelas
          </button>
          {isAdmin && (
            <button
              type="button"
              onClick={() => setConfirmDeleteAll(true)}
              disabled={classes.length === 0 || deletingAll}
              className="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer"
            >
              <Trash2 className="w-4 h-4" />
              Hapus Semua
            </button>
          )}
        </div>
      </div>

      {confirmDeleteAll && isAdmin && (
        <div className="bg-rose-50 border border-rose-200 rounded-2xl p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-xs">
          <div className="text-xs text-rose-900">
            <span className="font-bold">Konfirmasi Hapus Semua Data Kelas: </span>
            Seluruh {classes.length} data kelas akan dihapus beserta data siswa, absensi, nilai, pelanggaran, dan rapor STS yang terhubung ke kelas tersebut. Tindakan ini tidak dapat dibatalkan.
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
              : 'bg-amber-50 border-amber-200 text-amber-900'
          }`}
        >
          <span className="font-medium">{notice}</span>
          <button
            type="button"
            onClick={() => setNotice('')}
            aria-label="Tutup pemberitahuan"
            className="p-1 hover:bg-black/5 rounded-md cursor-pointer shrink-0"
          >
            <X className="w-3.5 h-3.5" />
          </button>
        </div>
      )}

      {showForm && (
        <form
          onSubmit={handleSubmit}
          className="bg-white border border-indigo-200/80 rounded-2xl overflow-hidden shadow-xs"
        >
          <div className="h-1 w-full bg-gradient-to-r from-indigo-500 to-violet-500" />
          <div className="p-6 space-y-4">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="text-base font-semibold text-slate-900">
                {editingId ? 'Ubah Data Kelas' : 'Tambah Kelas Baru'}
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
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  Nama Kelas
                </label>
                <input
                  type="text"
                  required
                  placeholder="Contoh: X-C Merdeka"
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  Tingkat
                </label>
                <select
                  value={gradeLevel}
                  onChange={(e) => setGradeLevel(e.target.value)}
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-indigo-600"
                >
                  {STANDARD_GRADE_LEVELS.map((lvl) => (
                    <option key={lvl} value={lvl}>
                      {lvl}
                    </option>
                  ))}
                  {!STANDARD_GRADE_LEVELS.includes(gradeLevel) && gradeLevel && (
                    <option value={gradeLevel}>{gradeLevel}</option>
                  )}
                </select>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  Tahun Ajaran
                </label>
                <input
                  type="text"
                  value={academicYear}
                  onChange={(e) => setAcademicYear(e.target.value)}
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-indigo-600"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  Kapasitas Maksimal
                </label>
                <input
                  type="number"
                  min={1}
                  max={60}
                  value={capacity}
                  onChange={(e) => setCapacity(e.target.value)}
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-indigo-600"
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
                className="px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 disabled:opacity-50 rounded-lg transition-colors cursor-pointer"
              >
                {saving ? 'Menyimpan...' : editingId ? 'Simpan Perubahan' : 'Simpan Kelas'}
              </button>
            </div>
          </div>
        </form>
      )}

      {/* Clean Data Table */}
      <div className="bg-white border border-indigo-100 rounded-2xl overflow-hidden shadow-xs">
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-indigo-100 bg-gradient-to-r from-indigo-50/90 to-violet-50/60 text-left text-xs font-semibold text-indigo-950">
                <th className="py-3.5 px-6">Nama Kelas</th>
                <th className="py-3.5 px-4">Tingkat</th>
                <th className="py-3.5 px-4">Tahun Ajaran</th>
                <th className="py-3.5 px-4 text-right">Jumlah Siswa</th>
                <th className="py-3.5 px-6 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {sortedClasses.map((cls) => {
                const count = students.filter(
                  (s) => s.classId === cls.id && s.status === 'Aktif'
                ).length;
                const fillPct = Math.min(100, Math.round((count / Math.max(1, cls.capacity)) * 100));
                const fillWidthClass =
                  fillPct >= 95
                    ? 'w-full'
                    : fillPct >= 75
                    ? 'w-3/4'
                    : fillPct >= 50
                    ? 'w-1/2'
                    : fillPct >= 25
                    ? 'w-1/4'
                    : fillPct > 0
                    ? 'w-3'
                    : 'w-0';
                return (
                  <tr key={cls.id} className="hover:bg-indigo-50/35 transition-colors">
                    <td className="py-4 px-6 font-semibold text-slate-900 whitespace-nowrap">
                      {cls.name}
                    </td>
                    <td className="py-4 px-4 text-violet-700 font-medium whitespace-nowrap">
                      {cls.gradeLevel}
                    </td>
                    <td className="py-4 px-4 font-mono tabular-nums text-slate-600">
                      {cls.academicYear}
                    </td>
                    <td className="py-4 px-4 text-right font-mono tabular-nums text-slate-900">
                      <div className="inline-flex flex-col items-end gap-1">
                        <span>
                          {count} / {cls.capacity}
                        </span>
                        <span className="w-20 h-1.5 bg-slate-100 rounded-full overflow-hidden">
                          <span
                            className={`block h-full bg-gradient-to-r from-indigo-500 to-violet-500 rounded-full ${fillWidthClass}`}
                          />
                        </span>
                      </div>
                    </td>
                    <td className="py-4 px-6 text-right">
                      <div className="inline-flex items-center justify-end gap-2">
                        <button
                          onClick={() => onSelectClassForStudents(cls.id)}
                          title="Lihat Siswa"
                          className="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition-colors cursor-pointer"
                        >
                          <Users className="w-3.5 h-3.5" />
                          Siswa
                        </button>
                        <button
                          onClick={() => openEdit(cls)}
                          title="Edit Kelas"
                          className="p-1.5 text-slate-600 hover:text-indigo-900 hover:bg-indigo-50 rounded-md transition-colors cursor-pointer"
                        >
                          <Edit3 className="w-4 h-4" />
                        </button>
                        {isAdmin && (
                          <button
                            onClick={() => handleDelete(cls)}
                            title="Hapus Kelas"
                            className="p-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded-md transition-colors cursor-pointer"
                          >
                            <Trash2 className="w-4 h-4" />
                          </button>
                        )}
                      </div>
                    </td>
                  </tr>
                );
              })}
              {classes.length === 0 && (
                <tr>
                  <td colSpan={5} className="py-12 text-center text-sm text-slate-500">
                    Belum ada data kelas terdaftar. Klik "Tambah Kelas" untuk memulai.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>

      <PromotePullModal
        open={showPromoteModal}
        onClose={() => setShowPromoteModal(false)}
        academicYears={academicYears}
        activeAcademicYearId={activeAcademicYearId}
        activeAcademicYear={activeAcademicYear}
        currentClassCount={classes.length}
        currentStudentCount={students.length}
        onSuccess={(message) => {
          setNoticeTone('success');
          setNotice(message);
        }}
        onRefresh={onRefresh}
      />
    </div>
  );
}
