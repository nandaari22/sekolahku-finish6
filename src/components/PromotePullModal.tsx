import {
  AlertTriangle,
  ArrowRight,
  ArrowUpCircle,
  CheckCircle2,
  DatabaseZap,
  Loader2,
  Trash2,
  Users,
  X,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { api } from '../api.ts';
import type {
  AcademicYearMasterPreview,
  AcademicYearPeriod,
  ClassRoom,
  PromoteClassAction,
  PromoteClassMappingItem,
  Student,
} from '../types.ts';

interface PromotePullModalProps {
  open: boolean;
  onClose: () => void;
  academicYears: AcademicYearPeriod[];
  activeAcademicYearId?: string;
  activeAcademicYear?: string;
  currentClassCount: number;
  currentStudentCount: number;
  onSuccess: (message: string) => void;
  onRefresh: () => Promise<void>;
}

const RANK_TO_GRADE_LABEL: Record<number, string> = {
  1: 'Kelas I',
  2: 'Kelas II',
  3: 'Kelas III',
  4: 'Kelas IV',
  5: 'Kelas V',
  6: 'Kelas VI',
  7: 'Kelas VII',
  8: 'Kelas VIII',
  9: 'Kelas IX',
  10: 'Kelas X',
  11: 'Kelas XI',
  12: 'Kelas XII',
};

const RANK_TO_ROMAN: Record<number, string> = {
  1: 'I',
  2: 'II',
  3: 'III',
  4: 'IV',
  5: 'V',
  6: 'VI',
  7: 'VII',
  8: 'VIII',
  9: 'IX',
  10: 'X',
  11: 'XI',
  12: 'XII',
};

const TOKEN_TO_RANK: Record<string, number> = {
  '1': 1,
  i: 1,
  '2': 2,
  ii: 2,
  '3': 3,
  iii: 3,
  '4': 4,
  iv: 4,
  '5': 5,
  v: 5,
  '6': 6,
  vi: 6,
  '7': 7,
  vii: 7,
  '8': 8,
  viii: 8,
  '9': 9,
  ix: 9,
  '10': 10,
  x: 10,
  '11': 11,
  xi: 11,
  '12': 12,
  xii: 12,
};

function detectGradeRank(gradeLevel: string, className: string): number | null {
  const fromGrade = gradeLevel
    .trim()
    .match(/^(?:kelas\s+)?(xii|xi|ix|viii|vii|iii|iv|vi|ii|x|v|i|12|11|10|9|8|7|6|5|4|3|2|1)\b/i);
  if (fromGrade) {
    return TOKEN_TO_RANK[fromGrade[1].toLowerCase()] ?? null;
  }
  const fromName = className
    .trim()
    .match(/^(?:kelas\s+)?(xii|xi|ix|viii|vii|iii|iv|vi|ii|x|v|i|12|11|10|9|8|7|6|5|4|3|2|1)(?=[\s\-._/A-Za-z]|$)/i);
  if (fromName) {
    return TOKEN_TO_RANK[fromName[1].toLowerCase()] ?? null;
  }
  return null;
}

function isTerminalRank(rank: number | null, allRanks: number[]): boolean {
  if (rank === null) return false;
  if (rank === 9 || rank === 12) return true;
  if (rank === 6 && !allRanks.some((r) => r >= 7)) return true;
  return false;
}

function promoteClassName(className: string, currentRank: number, nextRank: number): string {
  const currentRoman = RANK_TO_ROMAN[currentRank];
  const nextRoman = RANK_TO_ROMAN[nextRank];
  if (currentRoman && nextRoman) {
    const romanRegex = new RegExp(`(^|[\\s\\-._/])${currentRoman}(?=[\\s\\-._/A-Za-z]|$)`, 'i');
    if (romanRegex.test(className)) {
      return className.replace(romanRegex, (_, prefix: string) => `${prefix}${nextRoman}`);
    }
  }
  const numRegex = new RegExp(`(^|[\\s\\-._/])${currentRank}(?=[\\s\\-._/A-Za-z]|$)`);
  if (numRegex.test(className)) {
    return className.replace(numRegex, (_, prefix: string) => `${prefix}${nextRank}`);
  }
  return className;
}

interface EditableRow extends PromoteClassMappingItem {
  sourceClassName: string;
  sourceGradeLevel: string;
  studentCount: number;
  detectedRank: number | null;
  isTerminal: boolean;
}

function buildInitialRows(
  classes: ClassRoom[],
  students: Student[],
  autoDeleteTerminal: boolean
): EditableRow[] {
  const ranks = classes
    .map((c) => detectGradeRank(c.gradeLevel, c.name))
    .filter((r): r is number => r !== null);

  const countByClass = new Map<string, number>();
  for (const stu of students) {
    if (stu.status === 'Lulus') continue;
    countByClass.set(stu.classId, (countByClass.get(stu.classId) || 0) + 1);
  }

  return classes.map((cls) => {
    const rank = detectGradeRank(cls.gradeLevel, cls.name);
    const terminal = isTerminalRank(rank, ranks);
    let action: PromoteClassAction = 'keep';
    let targetGradeLevel = cls.gradeLevel;
    let targetClassName = cls.name;

    if (terminal) {
      action = autoDeleteTerminal ? 'delete' : 'keep';
    } else if (rank !== null && RANK_TO_GRADE_LABEL[rank + 1]) {
      const nextRank = rank + 1;
      action = 'promote';
      targetGradeLevel = RANK_TO_GRADE_LABEL[nextRank];
      targetClassName = promoteClassName(cls.name, rank, nextRank);
    }

    return {
      sourceClassId: cls.id,
      sourceClassName: cls.name,
      sourceGradeLevel: cls.gradeLevel,
      studentCount: countByClass.get(cls.id) || 0,
      detectedRank: rank,
      isTerminal: terminal,
      action,
      targetGradeLevel,
      targetClassName,
    };
  });
}

export function PromotePullModal({
  open,
  onClose,
  academicYears,
  activeAcademicYearId,
  activeAcademicYear,
  currentClassCount,
  currentStudentCount,
  onSuccess,
  onRefresh,
}: PromotePullModalProps) {
  const defaultSourceId = useMemo(() => {
    if (academicYears.length === 0) return activeAcademicYearId || '';
    const nonActive = academicYears.filter((p) => p.id !== activeAcademicYearId);
    const withData = nonActive.find(
      (p) => (p.stats?.classes || 0) > 0 || (p.stats?.students || 0) > 0
    );
    return withData?.id || nonActive[0]?.id || activeAcademicYearId || academicYears[0].id;
  }, [academicYears, activeAcademicYearId]);

  const [sourcePeriodId, setSourcePeriodId] = useState(defaultSourceId);
  const [autoDeleteTerminal, setAutoDeleteTerminal] = useState(true);
  const [mergeMode, setMergeMode] = useState<'replace' | 'merge'>('replace');
  const [loadingPreview, setLoadingPreview] = useState(false);
  const [preview, setPreview] = useState<AcademicYearMasterPreview | null>(null);
  const [rows, setRows] = useState<EditableRow[]>([]);
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState('');
  const autoDeleteRef = useRef(autoDeleteTerminal);
  autoDeleteRef.current = autoDeleteTerminal;

  useEffect(() => {
    if (open) {
      setSourcePeriodId(defaultSourceId);
      setAutoDeleteTerminal(true);
      autoDeleteRef.current = true;
      setMergeMode('replace');
      setError('');
    }
  }, [open, defaultSourceId]);

  useEffect(() => {
    if (!open || !sourcePeriodId) return;
    let cancelled = false;
    setLoadingPreview(true);
    setError('');
    api
      .getAcademicYearMasterPreview(sourcePeriodId)
      .then((res) => {
        if (cancelled) return;
        setPreview(res);
        setRows(buildInitialRows(res.classes || [], res.students || [], autoDeleteRef.current));
      })
      .catch((err) => {
        if (cancelled) return;
        setPreview(null);
        setRows([]);
        setError(err instanceof Error ? err.message : 'Gagal memuat data periode sumber.');
      })
      .finally(() => {
        if (!cancelled) setLoadingPreview(false);
      });
    return () => {
      cancelled = true;
    };
  }, [open, sourcePeriodId]);

  if (!open) return null;

  const isSameAsActive = sourcePeriodId === activeAcademicYearId;

  function handleToggleAutoDelete(checked: boolean) {
    setAutoDeleteTerminal(checked);
    setRows((prev) =>
      prev.map((row) => {
        if (!row.isTerminal) return row;
        return {
          ...row,
          action: checked ? 'delete' : 'keep',
        };
      })
    );
  }

  function updateRow(sourceClassId: string, patch: Partial<EditableRow>) {
    setRows((prev) =>
      prev.map((row) => {
        if (row.sourceClassId !== sourceClassId) return row;
        const updated = { ...row, ...patch };
        if (patch.action === 'promote' && row.detectedRank !== null && !row.isTerminal) {
          const nextRank = row.detectedRank + 1;
          if (RANK_TO_GRADE_LABEL[nextRank]) {
            updated.targetGradeLevel = RANK_TO_GRADE_LABEL[nextRank];
            updated.targetClassName = promoteClassName(
              row.sourceClassName,
              row.detectedRank,
              nextRank
            );
          }
        } else if (patch.action === 'keep') {
          updated.targetGradeLevel = row.sourceGradeLevel;
          updated.targetClassName = row.sourceClassName;
        }
        return updated;
      })
    );
  }

  const summary = rows.reduce(
    (acc, row) => {
      if (row.action === 'delete') {
        acc.deletedClasses += 1;
        acc.deletedStudents += row.studentCount;
      } else {
        acc.keptOrPromotedClasses += 1;
        if (row.action === 'promote') acc.promotedClasses += 1;
        acc.movedStudents += row.studentCount;
      }
      return acc;
    },
    {
      promotedClasses: 0,
      keptOrPromotedClasses: 0,
      deletedClasses: 0,
      movedStudents: 0,
      deletedStudents: 0,
    }
  );

  async function handleSubmit() {
    if (rows.length === 0) return;
    setSubmitting(true);
    setError('');
    try {
      const res = await api.promotePullClassesAndStudents({
        sourcePeriodId,
        mergeMode: isSameAsActive ? 'replace' : mergeMode,
        mappings: rows.map((r) => ({
          sourceClassId: r.sourceClassId,
          action: r.action,
          targetGradeLevel: r.targetGradeLevel.trim() || r.sourceGradeLevel,
          targetClassName: r.targetClassName.trim() || r.sourceClassName,
        })),
      });
      await onRefresh();
      onSuccess(res.message);
      onClose();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal memproses tarik data naik kelas.');
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
      <div className="w-full max-w-4xl bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">
        <div className="px-6 py-4 bg-gradient-to-r from-indigo-50 via-white to-teal-50 border-b border-slate-200 flex items-center justify-between gap-3">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center shrink-0">
              <DatabaseZap className="w-5 h-5" />
            </div>
            <div>
              <h3 className="text-base font-bold text-slate-900">
                Tarik Data Kelas &amp; Siswa (Naik Kelas Otomatis)
              </h3>
              <p className="text-xs text-slate-600 mt-0.5">
                Tarik data dari periode sebelumnya ke tahun pelajaran aktif{' '}
                <span className="font-semibold text-indigo-700">
                  {activeAcademicYear || '2026/2027'}
                </span>
                . Kelas VII → VIII, VIII → IX, dan kelas IX terhapus otomatis.
              </p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Tutup"
            className="p-1.5 text-slate-400 hover:text-slate-600 hover:bg-slate-100 rounded-lg cursor-pointer"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        <div className="p-5 sm:p-6 overflow-y-auto space-y-4">
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div className="bg-slate-50 border border-slate-200 rounded-xl p-3.5">
              <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                Ambil Data Dari Periode Tahun Pelajaran
              </label>
              <select
                value={sourcePeriodId}
                onChange={(e) => setSourcePeriodId(e.target.value)}
                disabled={submitting}
                className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500"
              >
                {academicYears.map((p) => (
                  <option key={p.id} value={p.id}>
                    {p.year} · Semester {p.semester}
                    {p.id === activeAcademicYearId ? ' (Periode Aktif Saat Ini)' : ''}
                    {p.stats
                      ? ` — ${p.stats.classes} kelas, ${p.stats.students} siswa`
                      : ''}
                  </option>
                ))}
              </select>
              <p className="text-[11px] text-slate-500 mt-1.5">
                {isSameAsActive
                  ? 'Memproses kenaikan tingkat langsung pada data periode aktif.'
                  : 'Menarik kelas & siswa dari snapshot periode terpilih ke periode aktif.'}
              </p>
            </div>

            <div className="bg-slate-50 border border-slate-200 rounded-xl p-3.5 space-y-2.5">
              <label className="flex items-start gap-2.5 cursor-pointer select-none">
                <input
                  type="checkbox"
                  checked={autoDeleteTerminal}
                  onChange={(e) => handleToggleAutoDelete(e.target.checked)}
                  disabled={submitting}
                  className="mt-0.5 rounded border-slate-300 text-rose-600 focus:ring-rose-500"
                />
                <span className="text-xs text-slate-800">
                  <span className="font-semibold block">
                    Hapus otomatis kelas tingkat akhir (Kelas IX / XII / VI)
                  </span>
                  <span className="text-[11px] text-slate-500">
                    Kelas tingkat akhir beserta siswa di dalamnya otomatis tidak dibawa ke tahun baru.
                  </span>
                </span>
              </label>

              {!isSameAsActive && (currentClassCount > 0 || currentStudentCount > 0) && (
                <div className="pt-2 border-t border-slate-200">
                  <div className="text-[11px] font-semibold text-slate-700 mb-1">
                    Mode Penarikan ke Periode Aktif ({currentClassCount} kelas, {currentStudentCount} siswa saat ini):
                  </div>
                  <div className="flex flex-wrap gap-3 text-xs">
                    <label className="inline-flex items-center gap-1.5 cursor-pointer">
                      <input
                        type="radio"
                        name="promoteMergeMode"
                        checked={mergeMode === 'replace'}
                        onChange={() => setMergeMode('replace')}
                        className="text-indigo-600"
                      />
                      <span className="text-slate-700 font-medium">Ganti Data Aktif</span>
                    </label>
                    <label className="inline-flex items-center gap-1.5 cursor-pointer">
                      <input
                        type="radio"
                        name="promoteMergeMode"
                        checked={mergeMode === 'merge'}
                        onChange={() => setMergeMode('merge')}
                        className="text-indigo-600"
                      />
                      <span className="text-slate-700 font-medium">Gabungkan</span>
                    </label>
                  </div>
                </div>
              )}
            </div>
          </div>

          {error && (
            <div className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs text-rose-800 flex items-center gap-2">
              <AlertTriangle className="w-4 h-4 shrink-0" />
              <span>{error}</span>
            </div>
          )}

          <div className="border border-slate-200 rounded-xl overflow-hidden">
            <div className="px-4 py-2.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2">
              <span className="text-xs font-bold text-slate-800">
                Pratinjau Pemetaan Kenaikan Kelas
                {preview ? ` (${preview.year} · ${preview.semester})` : ''}
              </span>
              <span className="text-[11px] text-slate-500">
                Nama kelas dan tingkat tujuan dapat disesuaikan langsung di tabel
              </span>
            </div>

            {loadingPreview ? (
              <div className="py-10 flex items-center justify-center gap-2 text-xs text-slate-500">
                <Loader2 className="w-4 h-4 animate-spin text-indigo-600" />
                Memuat daftar kelas dan siswa...
              </div>
            ) : rows.length === 0 ? (
              <div className="py-10 text-center text-xs text-slate-500">
                Tidak ada data kelas pada periode sumber yang dipilih.
              </div>
            ) : (
              <div className="overflow-x-auto max-h-[340px]">
                <table className="w-full text-left text-xs">
                  <thead className="bg-slate-50 text-slate-500 font-semibold border-b border-slate-200 sticky top-0 z-10">
                    <tr>
                      <th className="py-2.5 px-3">Kelas Sumber</th>
                      <th className="py-2.5 px-3 text-center">Siswa</th>
                      <th className="py-2.5 px-3">Aksi</th>
                      <th className="py-2.5 px-3">Tingkat Tujuan</th>
                      <th className="py-2.5 px-3">Nama Kelas Tujuan</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {rows.map((row) => {
                      const isDeleted = row.action === 'delete';
                      return (
                        <tr
                          key={row.sourceClassId}
                          className={
                            isDeleted
                              ? 'bg-rose-50/60'
                              : row.action === 'promote'
                              ? 'bg-emerald-50/30'
                              : 'bg-white'
                          }
                        >
                          <td className="py-2.5 px-3">
                            <div className="font-semibold text-slate-900">
                              {row.sourceClassName}
                            </div>
                            <div className="text-[11px] text-slate-500">{row.sourceGradeLevel}</div>
                          </td>
                          <td className="py-2.5 px-3 text-center">
                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-mono font-medium">
                              <Users className="w-3 h-3" />
                              {row.studentCount}
                            </span>
                          </td>
                          <td className="py-2.5 px-3">
                            <select
                              value={row.action}
                              onChange={(e) =>
                                updateRow(row.sourceClassId, {
                                  action: e.target.value as PromoteClassAction,
                                })
                              }
                              disabled={submitting}
                              className={`rounded-lg border px-2.5 py-1.5 text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-indigo-500 ${
                                isDeleted
                                  ? 'border-rose-300 bg-rose-50 text-rose-800'
                                  : row.action === 'promote'
                                  ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                  : 'border-slate-300 bg-white text-slate-700'
                              }`}
                            >
                              {!row.isTerminal && row.detectedRank !== null && (
                                <option value="promote">Naik Tingkat</option>
                              )}
                              <option value="keep">Tetap / Pertahankan</option>
                              <option value="delete">Hapus Otomatis</option>
                            </select>
                          </td>
                          <td className="py-2.5 px-3">
                            {isDeleted ? (
                              <span className="inline-flex items-center gap-1 text-[11px] font-semibold text-rose-700">
                                <Trash2 className="w-3.5 h-3.5" />
                                Dihapus otomatis (Tingkat Akhir)
                              </span>
                            ) : (
                              <input
                                type="text"
                                value={row.targetGradeLevel}
                                onChange={(e) =>
                                  updateRow(row.sourceClassId, {
                                    targetGradeLevel: e.target.value,
                                  })
                                }
                                disabled={submitting}
                                className="w-32 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                              />
                            )}
                          </td>
                          <td className="py-2.5 px-3">
                            {isDeleted ? (
                              <span className="text-[11px] text-rose-600 line-through">
                                {row.sourceClassName}
                              </span>
                            ) : (
                              <div className="flex items-center gap-1.5">
                                <ArrowRight className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                                <input
                                  type="text"
                                  value={row.targetClassName}
                                  onChange={(e) =>
                                    updateRow(row.sourceClassId, {
                                      targetClassName: e.target.value,
                                    })
                                  }
                                  disabled={submitting}
                                  className="w-36 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                />
                              </div>
                            )}
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            )}
          </div>

          {rows.length > 0 && (
            <div className="rounded-xl bg-indigo-50/70 border border-indigo-200 px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-xs">
              <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-indigo-950 font-medium">
                <span className="inline-flex items-center gap-1 text-emerald-800">
                  <ArrowUpCircle className="w-3.5 h-3.5" />
                  {summary.promotedClasses} kelas naik tingkat
                </span>
                <span className="inline-flex items-center gap-1 text-indigo-800">
                  <CheckCircle2 className="w-3.5 h-3.5" />
                  {summary.keptOrPromotedClasses} kelas aktif &amp; {summary.movedStudents} siswa ditarik
                </span>
                {summary.deletedClasses > 0 && (
                  <span className="inline-flex items-center gap-1 text-rose-700">
                    <Trash2 className="w-3.5 h-3.5" />
                    {summary.deletedClasses} kelas akhir ({summary.deletedStudents} siswa) terhapus otomatis
                  </span>
                )}
              </div>
            </div>
          )}
        </div>

        <div className="px-6 py-4 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2.5">
          <button
            type="button"
            onClick={onClose}
            disabled={submitting}
            className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-xl cursor-pointer"
          >
            Batal
          </button>
          <button
            type="button"
            onClick={() => void handleSubmit()}
            disabled={submitting || loadingPreview || rows.length === 0}
            className="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 to-teal-600 hover:from-indigo-700 hover:to-teal-700 disabled:opacity-50 rounded-xl shadow-xs cursor-pointer"
          >
            {submitting ? (
              <>
                <Loader2 className="w-4 h-4 animate-spin" />
                Memproses...
              </>
            ) : (
              <>
                <DatabaseZap className="w-4 h-4" />
                Tarik &amp; Proses Naik Kelas
              </>
            )}
          </button>
        </div>
      </div>
    </div>
  );
}
