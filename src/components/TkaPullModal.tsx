import {
  AlertCircle,
  CheckCircle2,
  DatabaseZap,
  History,
  Loader2,
  Search,
  X,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { api } from '../api.ts';
import type {
  AcademicYearPeriod,
  ClassRoom,
  TkaPullPreviewResponse,
  TkaPullSourceOption,
  TkaSemesterSlot,
  TkaSourceSemesterFilter,
  TkaSubjectKey,
} from '../types.ts';

interface TkaPullModalProps {
  open: boolean;
  onClose: () => void;
  academicYears: AcademicYearPeriod[];
  activeAcademicYearId?: string;
  activeAcademicYear?: string;
  selectedClass?: ClassRoom;
  isPakActiveForSelectedClass?: boolean;
  hasAnyPakClass?: boolean;
  onSuccess: (message: string) => void;
  onRefresh: () => Promise<void>;
}

const SLOT_OPTIONS: Array<{ value: TkaSemesterSlot; label: string }> = [
  { value: 's1', label: 'Semester 1 (S1 — Kelas VII Ganjil)' },
  { value: 's2', label: 'Semester 2 (S2 — Kelas VII Genap)' },
  { value: 's3', label: 'Semester 3 (S3 — Kelas VIII Ganjil)' },
  { value: 's4', label: 'Semester 4 (S4 — Kelas VIII Genap)' },
  { value: 's5', label: 'Semester 5 (S5 — Kelas IX Ganjil)' },
];

const SEMESTER_FILTER_OPTIONS: Array<{ value: TkaSourceSemesterFilter; label: string }> = [
  { value: 'ALL', label: 'Semua Semester' },
  { value: 'Ganjil', label: 'Semester 1 (Ganjil)' },
  { value: 'Genap', label: 'Semester 2 (Genap)' },
];

const BASE_PREVIEW_SUBJECT_COLUMNS: Array<{ key: TkaSubjectKey; code: string; label: string }> = [
  { key: 'matematika', code: 'MTK', label: 'Matematika' },
  { key: 'bahasa_indonesia', code: 'BIN', label: 'B. Indonesia' },
  { key: 'bahasa_inggris', code: 'BIG', label: 'B. Inggris' },
  { key: 'ipa', code: 'IPA', label: 'IPA' },
  { key: 'ips', code: 'IPS', label: 'IPS' },
  { key: 'ppkn', code: 'PPKN', label: 'PPKn' },
  { key: 'agama', code: 'PAIBP', label: 'Pend. Agama' },
];

const PAK_PREVIEW_COLUMN: { key: TkaSubjectKey; code: string; label: string } = {
  key: 'pak',
  code: 'PAK',
  label: 'Pend. Agama Kristen',
};

function buildFallbackSources(
  academicYears: AcademicYearPeriod[],
  activeAcademicYearId?: string
): TkaPullSourceOption[] {
  const nonActive = academicYears.filter((p) => p.id !== activeAcademicYearId);
  const options: TkaPullSourceOption[] = [];
  if (nonActive.length > 0) {
    options.push({
      key: '__PREVIOUS_ALL__',
      periodId: nonActive[0].id,
      year: 'Semua Tahun Sebelumnya',
      semester: 'Semua',
      label: 'Cari Semua Tahun Pelajaran Sebelumnya (Otomatis)',
      isActivePeriod: false,
      isPreviousYear: true,
      semesterScoreCount: 0,
      tkaScoreCount: 0,
    });
  }
  for (const p of academicYears) {
    const isActive = p.id === activeAcademicYearId;
    options.push({
      key: `period:${p.id}`,
      periodId: p.id,
      year: p.year,
      semester: p.semester,
      label: `${p.year} · Semester ${p.semester}${isActive ? ' (Periode Aktif)' : ' (Tahun Sebelumnya)'}`,
      isActivePeriod: isActive,
      isPreviousYear: !isActive,
      semesterScoreCount: 0,
      tkaScoreCount: 0,
    });
  }
  return options;
}

export function TkaPullModal({
  open,
  onClose,
  academicYears,
  activeAcademicYearId,
  activeAcademicYear,
  selectedClass,
  isPakActiveForSelectedClass = false,
  hasAnyPakClass = false,
  onSuccess,
  onRefresh,
}: TkaPullModalProps) {
  const fallbackSources = useMemo(
    () => buildFallbackSources(academicYears, activeAcademicYearId),
    [academicYears, activeAcademicYearId]
  );

  const [sources, setSources] = useState<TkaPullSourceOption[]>(fallbackSources);
  const [loadingSources, setLoadingSources] = useState(false);
  const [sourceSearch, setSourceSearch] = useState('');
  const [sourceKey, setSourceKey] = useState<string>('');
  const [sourceSemesterFilter, setSourceSemesterFilter] =
    useState<TkaSourceSemesterFilter>('ALL');

  const [scope, setScope] = useState<'class' | 'grade7' | 'grade8' | 'grade9'>('class');
  const [targetSlot, setTargetSlot] = useState<TkaSemesterSlot>('s1');
  const [slotEditedManually, setSlotEditedManually] = useState(false);
  const [pullSemesterScores, setPullSemesterScores] = useState(true);
  const [carryOverPreviousTka, setCarryOverPreviousTka] = useState(true);
  const [overwriteMode, setOverwriteMode] = useState<'fill-empty' | 'overwrite'>('overwrite');
  const [loadingPreview, setLoadingPreview] = useState(false);
  const [preview, setPreview] = useState<TkaPullPreviewResponse | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    if (!open) return;
    let cancelled = false;
    setLoadingSources(true);
    setSourceSearch('');
    setSourceSemesterFilter('ALL');
    setScope(selectedClass?.id ? 'class' : 'grade7');
    setSlotEditedManually(false);
    setPullSemesterScores(true);
    setOverwriteMode('overwrite');
    setError('');

    const pickDefault = (list: TkaPullSourceOption[]): TkaPullSourceOption | undefined => {
      const prevWithData = list.find(
        (s) => s.key !== '__PREVIOUS_ALL__' && !s.isActivePeriod && s.semesterScoreCount > 0
      );
      if (prevWithData) return prevWithData;
      const prevAll = list.find((s) => s.key === '__PREVIOUS_ALL__');
      if (prevAll) return prevAll;
      const firstPrev = list.find((s) => !s.isActivePeriod);
      return firstPrev || list[0];
    };

    const initialPick = pickDefault(fallbackSources);
    setSources(fallbackSources);
    setSourceKey(initialPick?.key || '');
    setCarryOverPreviousTka(Boolean(initialPick && !initialPick.isActivePeriod));

    api
      .getTkaPullSources()
      .then((res) => {
        if (cancelled) return;
        const list = res.sources && res.sources.length > 0 ? res.sources : fallbackSources;
        setSources(list);
        const chosen = pickDefault(list);
        if (chosen) {
          setSourceKey(chosen.key);
          setCarryOverPreviousTka(!chosen.isActivePeriod);
        }
      })
      .catch(() => {
        if (cancelled) return;
        setSources(fallbackSources);
      })
      .finally(() => {
        if (!cancelled) setLoadingSources(false);
      });

    return () => {
      cancelled = true;
    };
  }, [open, fallbackSources, selectedClass?.id]);

  const filteredSources = useMemo(() => {
    const q = sourceSearch.trim().toLowerCase();
    if (!q) return sources;
    return sources.filter((opt) => {
      const hay = `${opt.label} ${opt.year} ${opt.semester}`.toLowerCase();
      return hay.includes(q);
    });
  }, [sources, sourceSearch]);

  const selectedSource = useMemo(
    () => sources.find((s) => s.key === sourceKey) || sources[0],
    [sources, sourceKey]
  );

  useEffect(() => {
    if (!open || !sourceKey) return;
    let cancelled = false;
    setLoadingPreview(true);
    setError('');
    const selectedGradeLevel: '7' | '8' | '9' | undefined =
      scope === 'grade7'
        ? '7'
        : scope === 'grade8'
        ? '8'
        : scope === 'grade9'
        ? '9'
        : undefined;
    const classQuery = scope === 'class' && selectedClass?.id ? selectedClass.id : 'ALL';
    const targetPeriodId = selectedSource?.periodId || activeAcademicYearId || 'active';

    api
      .getTkaPullPreview(targetPeriodId, classQuery, {
        sourceKey,
        sourceSemesterFilter,
        gradeLevel: selectedGradeLevel,
      })
      .then((res) => {
        if (cancelled) return;
        setPreview(res);
        if (!slotEditedManually && res.suggestedTargetSlot) {
          setTargetSlot(res.suggestedTargetSlot);
        }
      })
      .catch((err) => {
        if (cancelled) return;
        setPreview(null);
        setError(err instanceof Error ? err.message : 'Gagal memuat pratinjau data periode sumber.');
      })
      .finally(() => {
        if (!cancelled) setLoadingPreview(false);
      });
    return () => {
      cancelled = true;
    };
  }, [
    open,
    sourceKey,
    sourceSemesterFilter,
    selectedSource?.periodId,
    activeAcademicYearId,
    scope,
    selectedClass?.id,
    slotEditedManually,
  ]);

  const showPakPreviewColumn =
    scope === 'class' ? isPakActiveForSelectedClass : hasAnyPakClass;
  const previewSubjectColumns = useMemo(
    () =>
      showPakPreviewColumn
        ? [...BASE_PREVIEW_SUBJECT_COLUMNS, PAK_PREVIEW_COLUMN]
        : BASE_PREVIEW_SUBJECT_COLUMNS,
    [showPakPreviewColumn]
  );

  if (!open) return null;

  const isSameAsActive = Boolean(selectedSource?.isActivePeriod);
  const hasAnyPreviousSource = sources.some((s) => !s.isActivePeriod);
  const items = preview?.items || [];
  const semCount = items.filter((i) => i.hasSemesterScores).length;
  const tkaCount = items.filter((i) => i.hasPreviousTka).length;

  async function handleSubmit() {
    if (!sourceKey) return;
    if (!pullSemesterScores && (!carryOverPreviousTka || isSameAsActive)) {
      setError('Pilih minimal satu sumber data yang akan ditarik.');
      return;
    }
    setSubmitting(true);
    setError('');
    try {
      const selectedGradeLevel: '7' | '8' | '9' | undefined =
        scope === 'grade7'
          ? '7'
          : scope === 'grade8'
          ? '8'
          : scope === 'grade9'
          ? '9'
          : undefined;
      const res = await api.pullTkaFromSemester({
        sourcePeriodId: selectedSource?.periodId || activeAcademicYearId || 'active',
        sourceKey,
        sourceSemesterFilter,
        targetSlot,
        scope: scope === 'class' ? 'class' : 'grade',
        classId: scope === 'class' ? selectedClass?.id : undefined,
        gradeLevel: selectedGradeLevel,
        pullSemesterScores,
        carryOverPreviousTka: !isSameAsActive && carryOverPreviousTka,
        overwriteMode,
      });
      await onRefresh();
      onSuccess(res.message);
      onClose();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal menarik data nilai dari Raport-Semester.');
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
      <div className="w-full max-w-4xl bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">
        <div className="px-6 py-4 bg-gradient-to-r from-blue-50 via-white to-indigo-50 border-b border-slate-200 flex items-center justify-between gap-3">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-xl bg-blue-600 text-white flex items-center justify-center shrink-0">
              <DatabaseZap className="w-5 h-5" />
            </div>
            <div>
              <h3 className="text-base font-bold text-slate-900">
                Tarik Data dari Raport-Semester — Rekap Nilai
              </h3>
              <p className="text-xs text-slate-600 mt-0.5">
                Tarik nilai {showPakPreviewColumn ? '8 mapel utama (+PAK)' : '7 mapel utama'} dari tahun pelajaran sebelumnya maupun semester non-aktif ke analisis TKA aktif{' '}
                <span className="font-semibold text-blue-700">
                  {activeAcademicYear || '2026/2027'}
                </span>
                .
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
            <div className="bg-slate-50 border border-slate-200 rounded-xl p-3.5 space-y-3">
              <div className="space-y-2">
                <div className="flex items-center justify-between gap-2">
                  <label className="block text-xs font-semibold text-slate-700">
                    1. Sumber Tahun Pelajaran &amp; Semester
                  </label>
                  {loadingSources && (
                    <span className="inline-flex items-center gap-1 text-[10px] text-slate-500">
                      <Loader2 className="w-3 h-3 animate-spin" />
                      Memindai arsip...
                    </span>
                  )}
                </div>

                <div className="relative">
                  <Search className="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                  <input
                    type="text"
                    value={sourceSearch}
                    onChange={(e) => {
                      const nextQ = e.target.value;
                      setSourceSearch(nextQ);
                      const lower = nextQ.trim().toLowerCase();
                      if (lower) {
                        const firstMatch = sources.find((opt) =>
                          `${opt.label} ${opt.year} ${opt.semester}`.toLowerCase().includes(lower)
                        );
                        if (firstMatch && firstMatch.key !== sourceKey) {
                          setSourceKey(firstMatch.key);
                          setSlotEditedManually(false);
                          setCarryOverPreviousTka(!firstMatch.isActivePeriod);
                        }
                      }
                    }}
                    placeholder="Cari tahun pelajaran sebelumnya (mis. 2025/2026, Genap)..."
                    disabled={submitting}
                    className="w-full rounded-lg border border-slate-300 bg-white pl-8 pr-3 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-500"
                  />
                </div>

                <select
                  value={sourceKey}
                  onChange={(e) => {
                    const nextKey = e.target.value;
                    setSourceKey(nextKey);
                    setSlotEditedManually(false);
                    const picked = sources.find((s) => s.key === nextKey);
                    setCarryOverPreviousTka(Boolean(picked && !picked.isActivePeriod));
                  }}
                  disabled={submitting || filteredSources.length === 0}
                  className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500"
                >
                  {filteredSources.length === 0 ? (
                    <option value="">Tidak ada tahun pelajaran yang cocok</option>
                  ) : (
                    filteredSources.map((opt) => (
                      <option key={opt.key} value={opt.key}>
                        {opt.label}
                        {opt.semesterScoreCount > 0 ? ` — ${opt.semesterScoreCount} nilai` : ''}
                      </option>
                    ))
                  )}
                </select>

                <div>
                  <span className="block text-[11px] font-semibold text-slate-600 mb-1">
                    Filter Semester Sumber (tidak harus semester aktif):
                  </span>
                  <div className="grid grid-cols-3 gap-1.5">
                    {SEMESTER_FILTER_OPTIONS.map((opt) => {
                      const active = sourceSemesterFilter === opt.value;
                      return (
                        <button
                          key={opt.value}
                          type="button"
                          disabled={submitting}
                          onClick={() => {
                            setSourceSemesterFilter(opt.value);
                            setSlotEditedManually(false);
                          }}
                          className={`px-2 py-1.5 rounded-lg border text-[11px] font-semibold transition cursor-pointer ${
                            active
                              ? 'bg-blue-600 text-white border-blue-600 shadow-xs'
                              : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-100'
                          }`}
                        >
                          {opt.label}
                        </button>
                      );
                    })}
                  </div>
                </div>

                {!loadingSources && !hasAnyPreviousSource && (
                  <p className="text-[11px] text-slate-500 leading-relaxed">
                    Tips: Anda bebas memilih <span className="font-semibold">Semester 1 (Ganjil)</span>,{' '}
                    <span className="font-semibold">Semester 2 (Genap)</span>, atau{' '}
                    <span className="font-semibold">Semua Semester</span> tanpa terikat semester aktif, serta mencari periode tahun pelajaran sebelumnya bila tersedia.
                  </p>
                )}
              </div>

              <div className="pt-2 border-t border-slate-200">
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  2. Cakupan Siswa Target
                </label>
                <div className="flex flex-wrap gap-3 text-xs">
                  {selectedClass && (
                    <label className="inline-flex items-center gap-1.5 cursor-pointer">
                      <input
                        type="radio"
                        name="tkaPullScope"
                        checked={scope === 'class'}
                        onChange={() => {
                          setScope('class');
                          setSlotEditedManually(false);
                        }}
                        className="text-blue-600"
                      />
                      <span className="font-medium text-slate-800">
                        Kelas {selectedClass.name}
                      </span>
                    </label>
                  )}
                  {(['7', '8', '9'] as const).map((lvl) => {
                    const scopeVal = (`grade${lvl}` as 'grade7' | 'grade8' | 'grade9');
                    return (
                      <label key={lvl} className="inline-flex items-center gap-1.5 cursor-pointer">
                        <input
                          type="radio"
                          name="tkaPullScope"
                          checked={scope === scopeVal}
                          onChange={() => {
                            setScope(scopeVal);
                            setSlotEditedManually(false);
                          }}
                          className="text-blue-600"
                        />
                        <span className="font-medium text-slate-800">Kelas Tingkat {lvl}</span>
                      </label>
                    );
                  })}
                </div>
              </div>
            </div>

            <div className="bg-slate-50 border border-slate-200 rounded-xl p-3.5 space-y-2.5">
              <label className="flex items-start gap-2.5 cursor-pointer select-none">
                <input
                  type="checkbox"
                  checked={pullSemesterScores}
                  onChange={(e) => setPullSemesterScores(e.target.checked)}
                  disabled={submitting}
                  className="mt-0.5 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                />
                <span className="text-xs text-slate-800 flex-1">
                  <span className="font-semibold block">
                    Tarik Nilai dari Raport-Semester — Rekap Nilai
                  </span>
                  <span className="text-[11px] text-slate-500 block">
                    Mengisi kolom S1–S5 pada {showPakPreviewColumn ? '8 mapel TKA (MTK, BIN, BIG, IPA, IPS, PPKN, PAIBP, PAK)' : '7 mapel TKA (MTK, BIN, BIG, IPA, IPS, PPKN, PAIBP)'}.
                  </span>
                </span>
              </label>

              {pullSemesterScores && (
                <div className="pl-6">
                  <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                    Simpan ke Kolom Semester TKA:
                  </label>
                  <select
                    value={targetSlot}
                    onChange={(e) => {
                      setTargetSlot(e.target.value as TkaSemesterSlot);
                      setSlotEditedManually(true);
                    }}
                    disabled={submitting}
                    className="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-blue-900 focus:outline-none focus:ring-2 focus:ring-blue-500"
                  >
                    {SLOT_OPTIONS.map((opt) => (
                      <option key={opt.value} value={opt.value}>
                        {opt.label}
                      </option>
                    ))}
                  </select>
                </div>
              )}

              {!isSameAsActive && (
                <label className="flex items-start gap-2.5 cursor-pointer select-none pt-1.5 border-t border-slate-200">
                  <input
                    type="checkbox"
                    checked={carryOverPreviousTka}
                    onChange={(e) => setCarryOverPreviousTka(e.target.checked)}
                    disabled={submitting}
                    className="mt-0.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                  />
                  <span className="text-xs text-slate-800">
                    <span className="font-semibold inline-flex items-center gap-1">
                      <History className="w-3.5 h-3.5 text-indigo-600" />
                      Lanjutkan riwayat nilai TKA (S1–S5) dari tahun/periode sebelumnya
                    </span>
                    <span className="text-[11px] text-slate-500 block">
                      Menjaga keberlanjutan nilai S1–S5 siswa yang sudah terisi sebelumnya.
                    </span>
                  </span>
                </label>
              )}

              <div className="pt-1.5 border-t border-slate-200 flex flex-wrap items-center gap-3 text-[11px]">
                <span className="font-semibold text-slate-600">Aturan Isi:</span>
                <label className="inline-flex items-center gap-1 cursor-pointer">
                  <input
                    type="radio"
                    name="tkaOverwriteMode"
                    checked={overwriteMode === 'overwrite'}
                    onChange={() => setOverwriteMode('overwrite')}
                    className="text-blue-600"
                  />
                  <span className="text-slate-700 font-medium">Timpa data lama menjadi baru</span>
                </label>
                <label className="inline-flex items-center gap-1 cursor-pointer">
                  <input
                    type="radio"
                    name="tkaOverwriteMode"
                    checked={overwriteMode === 'fill-empty'}
                    onChange={() => setOverwriteMode('fill-empty')}
                    className="text-blue-600"
                  />
                  <span className="text-slate-700 font-medium">Isi yang kosong saja</span>
                </label>
              </div>
            </div>
          </div>

          {error && (
            <div className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs text-rose-800 flex items-center gap-2">
              <AlertCircle className="w-4 h-4 shrink-0" />
              <span>{error}</span>
            </div>
          )}

          <div className="border border-slate-200 rounded-xl overflow-hidden">
            <div className="px-4 py-2.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
              <span className="text-xs font-bold text-slate-800">
                Pratinjau Data Sumber ({preview ? `${preview.year} · ${preview.semester}` : '...'})
              </span>
              {!loadingPreview && preview && (
                <div className="flex flex-wrap items-center gap-2 text-[11px]">
                  <span className="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-800 border border-emerald-200 font-medium">
                    {semCount} siswa punya Rekap Nilai Semester
                  </span>
                  {!isSameAsActive && (
                    <span className="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-800 border border-indigo-200 font-medium">
                      {tkaCount} siswa punya riwayat TKA
                    </span>
                  )}
                </div>
              )}
            </div>

            {loadingPreview ? (
              <div className="py-10 flex items-center justify-center gap-2 text-xs text-slate-500">
                <Loader2 className="w-4 h-4 animate-spin text-blue-600" />
                Memuat nilai Raport-Semester &amp; riwayat TKA...
              </div>
            ) : items.length === 0 ? (
              <div className="py-10 text-center text-xs text-slate-500">
                {scope === 'class'
                  ? 'Tidak ada siswa aktif pada kelas yang dipilih.'
                  : `Tidak ada siswa aktif pada kelas tingkat ${scope.replace('grade', '')}.`}
              </div>
            ) : (
              <div className="overflow-x-auto max-h-[300px]">
                <table className="w-full text-left text-xs border-collapse">
                  <thead className="bg-slate-50 text-slate-600 font-semibold border-b border-slate-200 sticky top-0 z-10">
                    <tr>
                      <th className="py-2 px-3 w-10 text-center">No</th>
                      <th className="py-2 px-3 min-w-[165px]">Nama Siswa</th>
                      <th className="py-2 px-2.5">Kelas</th>
                      {previewSubjectColumns.map((col) => (
                        <th key={col.key} className="py-2 px-2 text-center font-mono" title={col.label}>
                          {col.code}
                        </th>
                      ))}
                      <th className="py-2 px-3 text-center">Status</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {items.map((item, idx) => (
                      <tr key={item.studentId} className="hover:bg-slate-50/70">
                        <td className="py-2 px-3 text-center font-mono text-slate-500">{idx + 1}</td>
                        <td className="py-2 px-3">
                          <div className="font-semibold text-slate-900">{item.name}</div>
                          <div className="text-[10px] font-mono text-slate-500">NIS {item.nis}</div>
                        </td>
                        <td className="py-2 px-2.5 text-slate-600 whitespace-nowrap">{item.className}</td>
                        {previewSubjectColumns.map((col) => {
                          const val = item.semesterScoresSummary[col.key];
                          return (
                            <td
                              key={col.key}
                              className={`py-2 px-2 text-center font-mono tabular-nums ${
                                val !== null ? 'font-semibold text-slate-800' : 'text-slate-300'
                              }`}
                            >
                              {val !== null ? val : '—'}
                            </td>
                          );
                        })}
                        <td className="py-2 px-3 text-center whitespace-nowrap">
                          {item.hasSemesterScores || item.hasPreviousTka ? (
                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-semibold">
                              <CheckCircle2 className="w-3 h-3" />
                              Siap Tarik
                            </span>
                          ) : (
                            <span className="text-[10px] text-slate-400">Belum ada nilai</span>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </div>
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
            disabled={submitting || loadingPreview || items.length === 0}
            className="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 disabled:opacity-50 rounded-xl shadow-xs cursor-pointer"
          >
            {submitting ? (
              <>
                <Loader2 className="w-4 h-4 animate-spin" />
                Menarik Data...
              </>
            ) : (
              <>
                <DatabaseZap className="w-4 h-4" />
                Tarik Data ke {targetSlot.toUpperCase()}
              </>
            )}
          </button>
        </div>
      </div>
    </div>
  );
}
