import {
  AlertCircle,
  Award,
  BarChart3,
  BookOpen,
  Calculator,
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  DatabaseZap,
  Download,
  FileSpreadsheet,
  FileText,
  Lock,
  Medal,
  Pencil,
  Plus,
  RefreshCw,
  Save,
  Table2,
  Trash2,
  Trophy,
  Upload,
} from 'lucide-react';
import { Fragment, useEffect, useMemo, useRef, useState } from 'react';
import jsPDF from 'jspdf';
import autoTable from 'jspdf-autotable';
import * as XLSX from 'xlsx';
import { api } from '../api.ts';
import type {
  AcademicYearPeriod,
  ClassRoom,
  Student,
  StsReportSettings,
  TkaCustomSubject,
  TkaScoreRecord,
  TkaSubjectKey,
  TkaSubjectSemesterScores,
  UserRole,
} from '../types.ts';
import { normalizeSemesterPakClassIds } from '../utils/kopDefaults.ts';
import { TkaPullModal } from './TkaPullModal.tsx';

export type TkaSection = 'input' | 'tka' | 'rekap' | 'peringkat';

interface TkaAnalysisViewProps {
  section: TkaSection;
  classes: ClassRoom[];
  students: Student[];
  tkaScores: TkaScoreRecord[];
  tkaCustomSubjects?: TkaCustomSubject[];
  stsSettings: StsReportSettings;
  academicYears?: AcademicYearPeriod[];
  activeAcademicYearId?: string;
  activeAcademicYear?: string;
  role: UserRole;
  initialClassId?: string;
  initialStudentId?: string;
  lockSelection?: boolean;
  onRefresh: () => Promise<void>;
}

export interface TkaSubjectMeta {
  key: TkaSubjectKey;
  label: string;
  shortLabel: string;
  code: string;
  headerBg: string;
  headerText: string;
  subHeaderBg: string;
}

export const TKA_SUBJECTS: TkaSubjectMeta[] = [
  {
    key: 'matematika',
    label: 'Matematika',
    shortLabel: 'Matematika',
    code: 'MAT',
    headerBg: 'bg-sky-50',
    headerText: 'text-sky-900',
    subHeaderBg: 'bg-sky-50/70',
  },
  {
    key: 'bahasa_indonesia',
    label: 'Bahasa Indonesia',
    shortLabel: 'B. Indonesia',
    code: 'BIN',
    headerBg: 'bg-emerald-50',
    headerText: 'text-emerald-900',
    subHeaderBg: 'bg-emerald-50/70',
  },
  {
    key: 'bahasa_inggris',
    label: 'Bahasa Inggris',
    shortLabel: 'B. Inggris',
    code: 'BIG',
    headerBg: 'bg-violet-50',
    headerText: 'text-violet-900',
    subHeaderBg: 'bg-violet-50/70',
  },
  {
    key: 'ipa',
    label: 'Ilmu Pengetahuan Alam (IPA)',
    shortLabel: 'IPA',
    code: 'IPA',
    headerBg: 'bg-teal-50',
    headerText: 'text-teal-900',
    subHeaderBg: 'bg-teal-50/70',
  },
  {
    key: 'ips',
    label: 'Ilmu Pengetahuan Sosial (IPS)',
    shortLabel: 'IPS',
    code: 'IPS',
    headerBg: 'bg-amber-50',
    headerText: 'text-amber-900',
    subHeaderBg: 'bg-amber-50/70',
  },
  {
    key: 'ppkn',
    label: 'Pendidikan Pancasila / PPKn',
    shortLabel: 'PPKn',
    code: 'PKN',
    headerBg: 'bg-rose-50',
    headerText: 'text-rose-900',
    subHeaderBg: 'bg-rose-50/70',
  },
  {
    key: 'agama',
    label: 'Pendidikan Agama dan Budi Pekerti',
    shortLabel: 'Pend. Agama',
    code: 'PAI',
    headerBg: 'bg-indigo-50',
    headerText: 'text-indigo-900',
    subHeaderBg: 'bg-indigo-50/70',
  },
];

export const TKA_PAK_SUBJECT: TkaSubjectMeta = {
  key: 'pak',
  label: 'Pendidikan Agama Kristen (PAK)',
  shortLabel: 'PAK',
  code: 'PAK',
  headerBg: 'bg-cyan-50',
  headerText: 'text-cyan-900',
  subHeaderBg: 'bg-cyan-50/70',
};

export const ALL_TKA_SUBJECTS: TkaSubjectMeta[] = [...TKA_SUBJECTS, TKA_PAK_SUBJECT];

const SEMESTER_FIELDS: Array<{ key: keyof TkaSubjectSemesterScores; label: string; fullLabel: string }> = [
  { key: 's1', label: 'S1', fullLabel: 'Sem 1' },
  { key: 's2', label: 'S2', fullLabel: 'Sem 2' },
  { key: 's3', label: 'S3', fullLabel: 'Sem 3' },
  { key: 's4', label: 'S4', fullLabel: 'Sem 4' },
  { key: 's5', label: 'S5', fullLabel: 'Sem 5' },
];

function createEmptySubjects(): Record<TkaSubjectKey, TkaSubjectSemesterScores> {
  return {
    matematika: { s1: null, s2: null, s3: null, s4: null, s5: null },
    bahasa_indonesia: { s1: null, s2: null, s3: null, s4: null, s5: null },
    bahasa_inggris: { s1: null, s2: null, s3: null, s4: null, s5: null },
    ipa: { s1: null, s2: null, s3: null, s4: null, s5: null },
    ips: { s1: null, s2: null, s3: null, s4: null, s5: null },
    ppkn: { s1: null, s2: null, s3: null, s4: null, s5: null },
    agama: { s1: null, s2: null, s3: null, s4: null, s5: null },
    pak: { s1: null, s2: null, s3: null, s4: null, s5: null },
  };
}

function createEmptyRecord(classId: string, studentId: string): TkaScoreRecord {
  return {
    id: `${classId}__${studentId}`,
    classId,
    studentId,
    subjects: createEmptySubjects(),
    tkaMat: null,
    tkaBin: null,
    customScores: {},
    updatedAt: '',
  };
}

function cloneRecord(rec: TkaScoreRecord): TkaScoreRecord {
  const base = createEmptySubjects();
  for (const sub of ALL_TKA_SUBJECTS) {
    const src = rec.subjects?.[sub.key];
    if (src) {
      base[sub.key] = {
        s1: src.s1 ?? null,
        s2: src.s2 ?? null,
        s3: src.s3 ?? null,
        s4: src.s4 ?? null,
        s5: src.s5 ?? null,
      };
    }
  }
  const customScores = { ...(rec.customScores || {}) };
  if (rec.tkaMat !== null && customScores['tka-mat'] === undefined) {
    customScores['tka-mat'] = rec.tkaMat;
  }
  if (rec.tkaBin !== null && customScores['tka-bin'] === undefined) {
    customScores['tka-bin'] = rec.tkaBin;
  }
  return {
    id: rec.id,
    classId: rec.classId,
    studentId: rec.studentId,
    subjects: base,
    tkaMat: rec.tkaMat ?? null,
    tkaBin: rec.tkaBin ?? null,
    customScores,
    updatedAt: rec.updatedAt || '',
  };
}

function parseScoreInput(raw: string | number | null | undefined): number | null {
  if (raw === null || raw === undefined) return null;
  const trimmed = String(raw).trim().replace(',', '.');
  if (!trimmed) return null;
  const num = Number(trimmed);
  if (!Number.isFinite(num)) return null;
  return Math.max(0, Math.min(100, Math.round(num * 100) / 100));
}

function avgNums(values: Array<number | null | undefined>): number | null {
  const valid = values.filter((v): v is number => typeof v === 'number' && Number.isFinite(v));
  if (valid.length === 0) return null;
  const sum = valid.reduce((acc, v) => acc + v, 0);
  return Math.round((sum / valid.length) * 100) / 100;
}

function formatNum(val: number | null | undefined, digits = 2): string {
  if (val === null || val === undefined || !Number.isFinite(val)) return '—';
  return Number.isInteger(val) ? String(val) : val.toFixed(digits);
}

function scoreColorClass(val: number | null | undefined): string {
  if (val === null || val === undefined || !Number.isFinite(val)) return 'text-slate-300';
  if (val >= 90) return 'text-emerald-700 font-semibold';
  if (val >= 75) return 'text-slate-800';
  return 'text-rose-600 font-semibold';
}

export function TkaAnalysisView({
  section,
  classes,
  students,
  tkaScores,
  tkaCustomSubjects = [],
  stsSettings,
  academicYears = [],
  activeAcademicYearId,
  activeAcademicYear,
  role,
  initialClassId,
  initialStudentId,
  lockSelection = false,
  onRefresh,
}: TkaAnalysisViewProps) {
  const isStudentRole = role === 'siswa';

  const [customSubjects, setCustomSubjects] = useState<TkaCustomSubject[]>(
    () => tkaCustomSubjects && tkaCustomSubjects.length > 0
      ? tkaCustomSubjects
      : [
          { id: 'tka-mat', code: 'MAT', name: 'Matematika' },
          { id: 'tka-bin', code: 'BIN', name: 'Bahasa Indonesia' },
        ]
  );
  useEffect(() => {
    if (tkaCustomSubjects && tkaCustomSubjects.length > 0) {
      setCustomSubjects(tkaCustomSubjects);
    }
  }, [tkaCustomSubjects]);

  const [showSubjectModal, setShowSubjectModal] = useState(false);
  const [editingSubject, setEditingSubject] = useState<TkaCustomSubject | null>(null);
  const [subjectFormCode, setSubjectFormCode] = useState('');
  const [subjectFormName, setSubjectFormName] = useState('');
  const [subjectSaving, setSubjectSaving] = useState(false);
  const [deleteConfirmSubject, setDeleteConfirmSubject] = useState<TkaCustomSubject | null>(null);
  const [subjectDeleting, setSubjectDeleting] = useState(false);

  const handleOpenAddSubject = () => {
    if (isStudentRole) return;
    setEditingSubject(null);
    setSubjectFormCode('');
    setSubjectFormName('');
    setShowSubjectModal(true);
  };

  const handleOpenEditSubject = (sub: TkaCustomSubject) => {
    if (isStudentRole) return;
    setEditingSubject(sub);
    setSubjectFormCode(sub.code);
    setSubjectFormName(sub.name);
    setShowSubjectModal(true);
  };

  const handleSaveSubject = async (e: React.FormEvent) => {
    e.preventDefault();
    if (isStudentRole) return;
    const code = subjectFormCode.trim().toUpperCase();
    const name = subjectFormName.trim();
    if (!code || !name) {
      setToast({ type: 'err', text: 'Kode dan Nama Mata Pelajaran TKA wajib diisi.' });
      return;
    }
    setSubjectSaving(true);
    try {
      let nextList = [...customSubjects];
      if (editingSubject) {
        nextList = nextList.map((s) => (s.id === editingSubject.id ? { ...s, code, name } : s));
      } else {
        const newId = `tka-${Date.now().toString(36)}`;
        nextList.push({ id: newId, code, name });
      }
      const res = await api.saveTkaSubjects(nextList);
      setCustomSubjects(res.subjects);
      await onRefresh();
      setShowSubjectModal(false);
      setToast({ type: 'ok', text: `Mata Pelajaran TKA "${name}" berhasil disimpan.` });
    } catch (err) {
      setToast({ type: 'err', text: err instanceof Error ? err.message : 'Gagal menyimpan mata pelajaran TKA.' });
    } finally {
      setSubjectSaving(false);
    }
  };

  const handleRequestDeleteSubject = (sub: TkaCustomSubject) => {
    if (isStudentRole) return;
    if (customSubjects.length <= 1) {
      setToast({ type: 'err', text: 'Minimal harus ada 1 mata pelajaran TKA.' });
      return;
    }
    setDeleteConfirmSubject(sub);
  };

  const handleConfirmDeleteSubject = async () => {
    if (isStudentRole || !deleteConfirmSubject) return;
    const targetSub = deleteConfirmSubject;
    const nextList = customSubjects.filter((s) => s.id !== targetSub.id);
    if (nextList.length === 0) {
      setToast({ type: 'err', text: 'Minimal harus ada 1 mata pelajaran TKA.' });
      setDeleteConfirmSubject(null);
      return;
    }
    setSubjectDeleting(true);
    try {
      const res = await api.saveTkaSubjects(nextList);
      setCustomSubjects(res.subjects);
      await onRefresh();
      setDeleteConfirmSubject(null);
      setToast({ type: 'ok', text: `Mata pelajaran TKA "${targetSub.name}" berhasil dihapus.` });
    } catch (err) {
      setToast({ type: 'err', text: err instanceof Error ? err.message : 'Gagal menghapus mata pelajaran TKA.' });
    } finally {
      setSubjectDeleting(false);
    }
  };

  const updateCustomScore = (studentId: string, subjectId: string, raw: string) => {
    const parsed = parseScoreInput(raw);
    setDraftMap((prev) => {
      const current = prev[studentId] || createEmptyRecord(selectedClassId, studentId);
      const customScores = { ...(current.customScores || {}) };
      customScores[subjectId] = parsed;
      return {
        ...prev,
        [studentId]: {
          ...current,
          ...(subjectId === 'tka-mat' ? { tkaMat: parsed } : {}),
          ...(subjectId === 'tka-bin' ? { tkaBin: parsed } : {}),
          customScores,
        },
      };
    });
    setDirtyStudentIds((prev) => new Set(prev).add(studentId));
  };
  const lockedClassObj = useMemo(
    () => (initialClassId ? classes.find((c) => c.id === initialClassId) : undefined),
    [classes, initialClassId]
  );
  const lockClassSelection = Boolean(lockSelection && lockedClassObj);
  const lockStudentSelection = Boolean(
    lockSelection && initialStudentId && students.some((s) => s.id === initialStudentId)
  );

  const gradeLevelOptions = useMemo(() => {
    const levels = Array.from(new Set(classes.map((c) => c.gradeLevel?.trim() || 'Lainnya')));
    const rank = (lvl: string): number => {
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

  const initialClassObj = classes.find((c) => c.id === initialClassId) || classes[0];
  const [selectedGradeLevel, setSelectedGradeLevel] = useState<string>(() =>
    initialClassObj?.gradeLevel?.trim() || gradeLevelOptions[0] || ''
  );
  const [selectedClassId, setSelectedClassId] = useState<string>(
    initialClassId || classes[0]?.id || ''
  );
  const [selectedStudentId, setSelectedStudentId] = useState<string>(
    initialStudentId || 'ALL'
  );

  // Input subject selector (7 Mata Pelajaran Semester 1-5)
  const [selectedTarget, setSelectedTarget] = useState<TkaSubjectKey>('matematika');

  // Rekap view state & editable percentage weights (default 60% Rapor + 40% TKA)
  const [rekapMode, setRekapMode] = useState<'detail' | 'summary'>('detail');
  const [raporWeight, setRaporWeight] = useState<number>(() => {
    try {
      const saved = window.localStorage.getItem('sksd_tka_weights');
      if (saved) {
        const parsed = JSON.parse(saved);
        if (typeof parsed?.rapor === 'number' && Number.isFinite(parsed.rapor)) {
          return Math.max(0, Math.min(100, parsed.rapor));
        }
      }
    } catch {
      // ignore storage errors
    }
    return 60;
  });
  const [tkaWeight, setTkaWeight] = useState<number>(() => {
    try {
      const saved = window.localStorage.getItem('sksd_tka_weights');
      if (saved) {
        const parsed = JSON.parse(saved);
        if (typeof parsed?.tka === 'number' && Number.isFinite(parsed.tka)) {
          return Math.max(0, Math.min(100, parsed.tka));
        }
      }
    } catch {
      // ignore storage errors
    }
    return 40;
  });

  useEffect(() => {
    try {
      window.localStorage.setItem(
        'sksd_tka_weights',
        JSON.stringify({ rapor: raporWeight, tka: tkaWeight })
      );
    } catch {
      // ignore storage errors
    }
  }, [raporWeight, tkaWeight]);

  const handleWeightChange = (which: 'rapor' | 'tka', raw: string) => {
    if (isStudentRole) return;
    const cleaned = raw.trim().replace(',', '.');
    const num = cleaned === '' ? 0 : Number(cleaned);
    const clamped = Number.isFinite(num)
      ? Math.max(0, Math.min(100, Math.round(num * 100) / 100))
      : 0;
    if (which === 'rapor') {
      setRaporWeight(clamped);
    } else {
      setTkaWeight(clamped);
    }
  };

  // Draft map & feedback
  const [draftMap, setDraftMap] = useState<Record<string, TkaScoreRecord>>({});
  const [dirtyStudentIds, setDirtyStudentIds] = useState<Set<string>>(new Set());
  const [saving, setSaving] = useState(false);
  const [toast, setToast] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);
  const importInputRef = useRef<HTMLInputElement | null>(null);
  const [showPullModal, setShowPullModal] = useState(false);
  const [showDeleteAllModal, setShowDeleteAllModal] = useState(false);
  const [deleteAllScope, setDeleteAllScope] = useState<'all' | 'class'>('all');
  const [deletingAll, setDeletingAll] = useState(false);
  const rekapScrollRef = useRef<HTMLDivElement | null>(null);
  const dragScrollStateRef = useRef<{
    active: boolean;
    startX: number;
    scrollLeft: number;
    moved: boolean;
  }>({ active: false, startX: 0, scrollLeft: 0, moved: false });
  const [isDraggingRekap, setIsDraggingRekap] = useState(false);

  const handleRekapMouseDown = (e: React.MouseEvent<HTMLDivElement>) => {
    if (e.button !== 0) return;
    const target = e.target as HTMLElement | null;
    if (target && target.closest('input, button, select, textarea, a')) return;
    const el = rekapScrollRef.current;
    if (!el) return;
    dragScrollStateRef.current = {
      active: true,
      startX: e.pageX,
      scrollLeft: el.scrollLeft,
      moved: false,
    };
  };

  useEffect(() => {
    const handleMouseMove = (e: MouseEvent) => {
      const state = dragScrollStateRef.current;
      if (!state.active) return;
      const el = rekapScrollRef.current;
      if (!el) return;
      const dx = e.pageX - state.startX;
      if (!state.moved && Math.abs(dx) > 4) {
        state.moved = true;
        setIsDraggingRekap(true);
      }
      if (state.moved) {
        e.preventDefault();
        el.scrollLeft = state.scrollLeft - dx;
      }
    };
    const handleMouseUp = () => {
      if (!dragScrollStateRef.current.active) return;
      dragScrollStateRef.current.active = false;
      dragScrollStateRef.current.moved = false;
      setIsDraggingRekap(false);
    };
    window.addEventListener('mousemove', handleMouseMove);
    window.addEventListener('mouseup', handleMouseUp);
    return () => {
      window.removeEventListener('mousemove', handleMouseMove);
      window.removeEventListener('mouseup', handleMouseUp);
    };
  }, []);

  const scrollRekapBy = (delta: number) => {
    const el = rekapScrollRef.current;
    if (!el) return;
    el.scrollBy({ left: delta, behavior: 'smooth' });
  };

  const effectiveGradeLevel = lockClassSelection && lockedClassObj
    ? lockedClassObj.gradeLevel?.trim() || 'Lainnya'
    : gradeLevelOptions.includes(selectedGradeLevel)
    ? selectedGradeLevel
    : gradeLevelOptions[0] || '';

  const filteredClassesByGrade = useMemo(() => {
    if (!effectiveGradeLevel) return classes;
    return classes.filter((c) => (c.gradeLevel?.trim() || 'Lainnya') === effectiveGradeLevel);
  }, [classes, effectiveGradeLevel]);

  const effectiveClassId = lockClassSelection && lockedClassObj
    ? lockedClassObj.id
    : selectedClassId;

  useEffect(() => {
    if (lockClassSelection && initialClassId) {
      setSelectedClassId(initialClassId);
      if (lockedClassObj) {
        setSelectedGradeLevel(lockedClassObj.gradeLevel?.trim() || 'Lainnya');
      }
      return;
    }
    if (
      filteredClassesByGrade.length > 0 &&
      !filteredClassesByGrade.some((c) => c.id === selectedClassId)
    ) {
      setSelectedClassId(filteredClassesByGrade[0].id);
    }
  }, [filteredClassesByGrade, selectedClassId, lockClassSelection, initialClassId, lockedClassObj]);

  const selectedClass = useMemo(
    () => classes.find((c) => c.id === effectiveClassId) || classes[0],
    [classes, effectiveClassId]
  );

  const activePakClassIds = useMemo(
    () => normalizeSemesterPakClassIds(stsSettings?.semesterPakClassIds),
    [stsSettings?.semesterPakClassIds]
  );
  const activePakClassSet = useMemo(
    () => new Set(activePakClassIds),
    [activePakClassIds]
  );
  const isPakActiveForCurrentClass = Boolean(
    effectiveClassId && activePakClassSet.has(effectiveClassId)
  );
  const activeTkaSubjects = useMemo(
    () => (isPakActiveForCurrentClass ? ALL_TKA_SUBJECTS : TKA_SUBJECTS),
    [isPakActiveForCurrentClass]
  );

  useEffect(() => {
    if (!isPakActiveForCurrentClass && selectedTarget === 'pak') {
      setSelectedTarget('matematika');
    }
  }, [isPakActiveForCurrentClass, selectedTarget]);

  const classStudents = useMemo(() => {
    let list = students.filter((s) => s.classId === effectiveClassId && s.status === 'Aktif');
    if (lockStudentSelection && initialStudentId) {
      list = list.filter((s) => s.id === initialStudentId);
    }
    return [...list].sort((a, b) => a.name.localeCompare(b.name, 'id'));
  }, [students, effectiveClassId, lockStudentSelection, initialStudentId]);

  // Sync draft state when class or backend data updates
  useEffect(() => {
    const next: Record<string, TkaScoreRecord> = {};
    for (const stu of classStudents) {
      const id = `${effectiveClassId}__${stu.id}`;
      const existing =
        tkaScores.find((r) => r.id === id) ||
        tkaScores.find((r) => r.classId === effectiveClassId && r.studentId === stu.id);
      next[stu.id] = existing ? cloneRecord(existing) : createEmptyRecord(effectiveClassId, stu.id);
    }
    setDraftMap(next);
    setDirtyStudentIds(new Set());
  }, [effectiveClassId, classStudents, tkaScores]);

  useEffect(() => {
    if (!toast) return;
    const timer = window.setTimeout(() => setToast(null), 4200);
    return () => window.clearTimeout(timer);
  }, [toast]);

  const globalScopeStudents = useMemo(() => {
    const classMap = new Map(classes.map((c) => [c.id, c]));
    const list = students.filter((s) => {
      if (s.status !== 'Aktif') return false;
      if (effectiveGradeLevel === 'ALL') return true;
      const cls = classMap.get(s.classId);
      return (cls?.gradeLevel?.trim() || 'Lainnya') === effectiveGradeLevel;
    });
    return [...list].sort((a, b) => a.name.localeCompare(b.name, 'id'));
  }, [students, classes, effectiveGradeLevel]);

  const effectiveGlobalStudentOptions = useMemo(() => {
    if (lockStudentSelection && initialStudentId) {
      const own = globalScopeStudents.filter((s) => s.id === initialStudentId);
      if (own.length > 0) return own;
    }
    return globalScopeStudents;
  }, [globalScopeStudents, lockStudentSelection, initialStudentId]);

  useEffect(() => {
    if (section !== 'peringkat') return;
    if (lockStudentSelection && initialStudentId) {
      setSelectedStudentId(initialStudentId);
      return;
    }
    if (
      selectedStudentId !== 'ALL' &&
      !globalScopeStudents.some((s) => s.id === selectedStudentId)
    ) {
      setSelectedStudentId('ALL');
    }
  }, [section, globalScopeStudents, selectedStudentId, lockStudentSelection, initialStudentId]);

  useEffect(() => {
    if (section === 'peringkat') return;
    if (lockStudentSelection && initialStudentId) {
      setSelectedStudentId(initialStudentId);
    } else if (!initialStudentId || effectiveClassId !== initialClassId) {
      setSelectedStudentId('ALL');
    }
  }, [section, effectiveClassId, lockStudentSelection, initialStudentId, initialClassId]);

  const effectiveStudentFilterId =
    section === 'peringkat'
      ? lockStudentSelection &&
        initialStudentId &&
        globalScopeStudents.some((s) => s.id === initialStudentId)
        ? initialStudentId
        : selectedStudentId
      : lockStudentSelection &&
        initialStudentId &&
        classStudents.some((s) => s.id === initialStudentId)
      ? initialStudentId
      : selectedStudentId;

  const displayedStudents = useMemo(() => {
    if (effectiveStudentFilterId === 'ALL') return classStudents;
    return classStudents.filter((s) => s.id === effectiveStudentFilterId);
  }, [classStudents, effectiveStudentFilterId]);

  const updateSubjectScore = (
    studentId: string,
    subjectKey: TkaSubjectKey,
    semKey: keyof TkaSubjectSemesterScores,
    raw: string
  ) => {
    if (isStudentRole) return;
    const parsed = parseScoreInput(raw);
    setDraftMap((prev) => {
      const current = prev[studentId] || createEmptyRecord(selectedClassId, studentId);
      return {
        ...prev,
        [studentId]: {
          ...current,
          subjects: {
            ...current.subjects,
            [subjectKey]: {
              ...current.subjects[subjectKey],
              [semKey]: parsed,
            },
          },
        },
      };
    });
    setDirtyStudentIds((prev) => {
      const next = new Set(prev);
      next.add(studentId);
      return next;
    });
  };

  const updateTkaField = (studentId: string, field: 'tkaMat' | 'tkaBin', raw: string) => {
    if (isStudentRole) return;
    const parsed = parseScoreInput(raw);
    setDraftMap((prev) => {
      const current = prev[studentId] || createEmptyRecord(selectedClassId, studentId);
      return {
        ...prev,
        [studentId]: {
          ...current,
          [field]: parsed,
        },
      };
    });
    setDirtyStudentIds((prev) => {
      const next = new Set(prev);
      next.add(studentId);
      return next;
    });
  };

  const handleSave = async () => {
    if (isStudentRole && section !== 'tka') return;
    if (!selectedClassId) return;
    const targetIds =
      dirtyStudentIds.size > 0 ? Array.from(dirtyStudentIds) : classStudents.map((s) => s.id);
    const payload: TkaScoreRecord[] = targetIds
      .map((stuId) => draftMap[stuId])
      .filter((r): r is TkaScoreRecord => Boolean(r));
    if (payload.length === 0) {
      setToast({ type: 'err', text: 'Belum ada data siswa di kelas terpilih.' });
      return;
    }
    setSaving(true);
    try {
      await api.saveTkaScoresBulk(payload);
      await onRefresh();
      setDirtyStudentIds(new Set());
      setToast({
        type: 'ok',
        text: `Nilai Analisis TKA & Semester 1–5 untuk ${payload.length} siswa berhasil disimpan.`,
      });
    } catch (err) {
      setToast({
        type: 'err',
        text: err instanceof Error ? err.message : 'Gagal menyimpan nilai Analisis TKA.',
      });
    } finally {
      setSaving(false);
    }
  };

  const handleConfirmDeleteAll = async () => {
    if (isStudentRole || deletingAll) return;
    setDeletingAll(true);
    try {
      const targetClassId = deleteAllScope === 'class' ? effectiveClassId : '';
      const res = await api.deleteAllTkaScores(targetClassId);
      const cleared: Record<string, TkaScoreRecord> = {};
      for (const stu of classStudents) {
        cleared[stu.id] = createEmptyRecord(effectiveClassId, stu.id);
      }
      setDraftMap(cleared);
      setDirtyStudentIds(new Set());
      await onRefresh();
      setShowDeleteAllModal(false);
      const deletedCnt = Number(res?.deletedCount ?? 0);
      setToast({
        type: 'ok',
        text:
          deleteAllScope === 'class'
            ? deletedCnt > 0
              ? `Berhasil menghapus ${deletedCnt} data nilai Analisis TKA pada kelas ${selectedClass?.name || '-'}.`
              : `Data nilai kelas ${selectedClass?.name || '-'} berhasil dikosongkan.`
            : deletedCnt > 0
            ? `Berhasil menghapus semua data nilai Analisis TKA (${deletedCnt} data siswa).`
            : 'Semua data nilai Analisis TKA berhasil dikosongkan.',
      });
    } catch (err) {
      setToast({
        type: 'err',
        text: err instanceof Error ? err.message : 'Gagal menghapus data nilai Analisis TKA.',
      });
    } finally {
      setDeletingAll(false);
    }
  };

  // Compute aggregated Rekap rows + rankings
  const rekapData = useMemo(() => {
    const rawRows = classStudents.map((student) => {
      const existingRaw =
        draftMap[student.id] ||
        tkaScores.find((r) => r.classId === selectedClassId && r.studentId === student.id);
      const rec = existingRaw ? cloneRecord(existingRaw) : createEmptyRecord(selectedClassId, student.id);

      const subjectAvgs: Record<TkaSubjectKey, number | null> = {
        matematika: null,
        bahasa_indonesia: null,
        bahasa_inggris: null,
        ipa: null,
        ips: null,
        ppkn: null,
        agama: null,
        pak: null,
      };
      for (const sub of ALL_TKA_SUBJECTS) {
        const sc = rec.subjects[sub.key];
        subjectAvgs[sub.key] = avgNums([sc.s1, sc.s2, sc.s3, sc.s4, sc.s5]);
      }
      const raporAvg = avgNums(activeTkaSubjects.map((s) => subjectAvgs[s.key]));
      const tkaAvg = avgNums([rec.tkaMat, rec.tkaBin]);
      const raporWeighted =
        raporAvg !== null ? Math.round(raporAvg * (raporWeight / 100) * 100) / 100 : null;
      const tkaWeighted =
        tkaAvg !== null ? Math.round(tkaAvg * (tkaWeight / 100) * 100) / 100 : null;
      const finalAvg =
        raporWeighted !== null || tkaWeighted !== null
          ? Math.round(((raporWeighted ?? 0) + (tkaWeighted ?? 0)) * 100) / 100
          : null;

      return {
        student,
        record: rec,
        subjectAvgs,
        raporAvg,
        tkaAvg,
        raporWeighted,
        tkaWeighted,
        finalAvg,
        rank: null as number | null,
      };
    });

    // Rank by finalAvg descending
    const ranked = [...rawRows]
      .filter((r) => r.finalAvg !== null)
      .sort((a, b) => (b.finalAvg ?? -1) - (a.finalAvg ?? -1));
    const rankMap = new Map<string, number>();
    ranked.forEach((item, idx) => {
      rankMap.set(item.student.id, idx + 1);
    });
    for (const row of rawRows) {
      row.rank = rankMap.get(row.student.id) ?? null;
    }

    const filteredRows =
      selectedStudentId === 'ALL'
        ? rawRows
        : rawRows.filter((r) => r.student.id === selectedStudentId);

    // Class-wide column averages
    const colSemesterAvgs: Record<TkaSubjectKey, Record<keyof TkaSubjectSemesterScores, number | null>> = {
      matematika: { s1: null, s2: null, s3: null, s4: null, s5: null },
      bahasa_indonesia: { s1: null, s2: null, s3: null, s4: null, s5: null },
      bahasa_inggris: { s1: null, s2: null, s3: null, s4: null, s5: null },
      ipa: { s1: null, s2: null, s3: null, s4: null, s5: null },
      ips: { s1: null, s2: null, s3: null, s4: null, s5: null },
      ppkn: { s1: null, s2: null, s3: null, s4: null, s5: null },
      agama: { s1: null, s2: null, s3: null, s4: null, s5: null },
      pak: { s1: null, s2: null, s3: null, s4: null, s5: null },
    };
    const colSubjectAvgs: Record<TkaSubjectKey, number | null> = {
      matematika: null,
      bahasa_indonesia: null,
      bahasa_inggris: null,
      ipa: null,
      ips: null,
      ppkn: null,
      agama: null,
      pak: null,
    };

    for (const sub of ALL_TKA_SUBJECTS) {
      for (const sem of SEMESTER_FIELDS) {
        colSemesterAvgs[sub.key][sem.key] = avgNums(
          filteredRows.map((r) => r.record.subjects[sub.key][sem.key])
        );
      }
      colSubjectAvgs[sub.key] = avgNums(filteredRows.map((r) => r.subjectAvgs[sub.key]));
    }

    const tkaMatValues = filteredRows
      .map((r) => r.record.tkaMat)
      .filter((v): v is number => typeof v === 'number');
    const tkaBinValues = filteredRows
      .map((r) => r.record.tkaBin)
      .filter((v): v is number => typeof v === 'number');

    return {
      rows: filteredRows,
      allCount: rawRows.length,
      colSemesterAvgs,
      colSubjectAvgs,
      classRaporAvg: avgNums(filteredRows.map((r) => r.raporAvg)),
      classTkaMatAvg: avgNums(tkaMatValues),
      classTkaMatMin: tkaMatValues.length ? Math.min(...tkaMatValues) : null,
      classTkaMatMax: tkaMatValues.length ? Math.max(...tkaMatValues) : null,
      classTkaBinAvg: avgNums(tkaBinValues),
      classTkaBinMin: tkaBinValues.length ? Math.min(...tkaBinValues) : null,
      classTkaBinMax: tkaBinValues.length ? Math.max(...tkaBinValues) : null,
      classTkaAvg: avgNums(filteredRows.map((r) => r.tkaAvg)),
      classRaporWeightedAvg: avgNums(filteredRows.map((r) => r.raporWeighted)),
      classTkaWeightedAvg: avgNums(filteredRows.map((r) => r.tkaWeighted)),
      classFinalAvg: avgNums(filteredRows.map((r) => r.finalAvg)),
      filledStudentsCount: rawRows.filter((r) => r.raporAvg !== null || r.tkaAvg !== null).length,
    };
  }, [classStudents, draftMap, tkaScores, selectedClassId, selectedStudentId, raporWeight, tkaWeight, activeTkaSubjects]);

  // Compute Peringkat Global (data dari Rekap Nilai, abaikan filter kelas, hanya tingkat & pilih nama)
  const globalRankingData = useMemo(() => {
    const classMap = new Map(classes.map((c) => [c.id, c]));
    const scoreByClassStudent = new Map<string, TkaScoreRecord>();
    const scoreByStudent = new Map<string, TkaScoreRecord>();
    for (const r of tkaScores) {
      if (r.id) scoreByClassStudent.set(r.id, r);
      if (r.classId && r.studentId) {
        scoreByClassStudent.set(`${r.classId}__${r.studentId}`, r);
      }
      if (r.studentId && !scoreByStudent.has(r.studentId)) {
        scoreByStudent.set(r.studentId, r);
      }
    }

    const rawRows = globalScopeStudents.map((student) => {
      const cls = classMap.get(student.classId);
      const rawRec =
        scoreByClassStudent.get(`${student.classId}__${student.id}`) ||
        scoreByStudent.get(student.id) ||
        createEmptyRecord(student.classId, student.id);
      const rec = cloneRecord(rawRec);
      const tkaMatVal = rec.tkaMat ?? rec.customScores?.['tka-mat'] ?? null;
      const tkaBinVal = rec.tkaBin ?? rec.customScores?.['tka-bin'] ?? null;

      const subjectAvgs: Record<TkaSubjectKey, number | null> = {
        matematika: null,
        bahasa_indonesia: null,
        bahasa_inggris: null,
        ipa: null,
        ips: null,
        ppkn: null,
        agama: null,
        pak: null,
      };
      for (const sub of ALL_TKA_SUBJECTS) {
        const sc = rec.subjects[sub.key];
        subjectAvgs[sub.key] = avgNums([sc.s1, sc.s2, sc.s3, sc.s4, sc.s5]);
      }
      const stuSubjects = activePakClassSet.has(student.classId)
        ? ALL_TKA_SUBJECTS
        : TKA_SUBJECTS;
      const raporAvg = avgNums(stuSubjects.map((s) => subjectAvgs[s.key]));
      const tkaAvg = avgNums([tkaMatVal, tkaBinVal]);
      const raporWeighted =
        raporAvg !== null ? Math.round(raporAvg * (raporWeight / 100) * 100) / 100 : null;
      const tkaWeighted =
        tkaAvg !== null ? Math.round(tkaAvg * (tkaWeight / 100) * 100) / 100 : null;
      const finalAvg =
        raporWeighted !== null || tkaWeighted !== null
          ? Math.round(((raporWeighted ?? 0) + (tkaWeighted ?? 0)) * 100) / 100
          : null;

      return {
        student,
        className: cls?.name || '—',
        gradeLevel: cls?.gradeLevel?.trim() || 'Lainnya',
        tkaMat: tkaMatVal,
        tkaBin: tkaBinVal,
        subjectAvgs,
        raporAvg,
        tkaAvg,
        raporWeighted,
        tkaWeighted,
        finalAvg,
        rank: null as number | null,
      };
    });

    const ranked = rawRows
      .filter((r) => r.finalAvg !== null)
      .sort((a, b) => {
        const diffFinal = (b.finalAvg ?? -1) - (a.finalAvg ?? -1);
        if (diffFinal !== 0) return diffFinal;
        const diffTka = (b.tkaAvg ?? -1) - (a.tkaAvg ?? -1);
        if (diffTka !== 0) return diffTka;
        const diffRapor = (b.raporAvg ?? -1) - (a.raporAvg ?? -1);
        if (diffRapor !== 0) return diffRapor;
        return a.student.name.localeCompare(b.student.name, 'id');
      });

    const rankMap = new Map<string, number>();
    ranked.forEach((item, idx) => {
      item.rank = idx + 1;
      rankMap.set(item.student.id, idx + 1);
    });

    const unranked = rawRows
      .filter((r) => r.finalAvg === null)
      .sort((a, b) => a.student.name.localeCompare(b.student.name, 'id'));

    const orderedAll = [...ranked, ...unranked];
    const visibleRows =
      effectiveStudentFilterId === 'ALL'
        ? orderedAll
        : orderedAll.filter((r) => r.student.id === effectiveStudentFilterId);

    const colSubjectAvgs: Record<TkaSubjectKey, number | null> = {
      matematika: null,
      bahasa_indonesia: null,
      bahasa_inggris: null,
      ipa: null,
      ips: null,
      ppkn: null,
      agama: null,
      pak: null,
    };
    for (const sub of ALL_TKA_SUBJECTS) {
      colSubjectAvgs[sub.key] = avgNums(visibleRows.map((r) => r.subjectAvgs[sub.key]));
    }

    return {
      rows: visibleRows,
      allRanked: ranked,
      topThree: ranked.slice(0, 3),
      allCount: orderedAll.length,
      filledCount: ranked.length,
      colSubjectAvgs,
      globalRaporAvg: avgNums(visibleRows.map((r) => r.raporAvg)),
      globalTkaMatAvg: avgNums(visibleRows.map((r) => r.tkaMat)),
      globalTkaBinAvg: avgNums(visibleRows.map((r) => r.tkaBin)),
      globalTkaAvg: avgNums(visibleRows.map((r) => r.tkaAvg)),
      globalRaporWeightedAvg: avgNums(visibleRows.map((r) => r.raporWeighted)),
      globalTkaWeightedAvg: avgNums(visibleRows.map((r) => r.tkaWeighted)),
      globalFinalAvg: avgNums(visibleRows.map((r) => r.finalAvg)),
      highestRow: ranked[0] || null,
    };
  }, [
    classes,
    globalScopeStudents,
    tkaScores,
    effectiveStudentFilterId,
    raporWeight,
    tkaWeight,
    activePakClassSet,
  ]);

  // Excel Download (both Template for Input & Formatted Report for Rekap)
  const handleDownloadExcel = (isTemplate = false) => {
    if (isTemplate && isStudentRole && section !== 'tka') return;
    const clsName = selectedClass?.name || 'Kelas';
    const wb = XLSX.utils.book_new();

    // Sheet 1: Full Semester 1-5 + TKA (with grouped headers)
    const groupRow: string[] = ['No', 'NIS', 'NISN', 'Nama Siswa'];
    const subRow: string[] = ['', '', '', ''];
    const merges: XLSX.Range[] = [
      { s: { r: 0, c: 0 }, e: { r: 1, c: 0 } },
      { s: { r: 0, c: 1 }, e: { r: 1, c: 1 } },
      { s: { r: 0, c: 2 }, e: { r: 1, c: 2 } },
      { s: { r: 0, c: 3 }, e: { r: 1, c: 3 } },
    ];

    let colIdx = 4;
    for (const sub of activeTkaSubjects) {
      const span = isTemplate ? 5 : 6;
      groupRow.push(sub.label, ...Array(span - 1).fill(''));
      merges.push({ s: { r: 0, c: colIdx }, e: { r: 0, c: colIdx + span - 1 } });
      for (const sem of SEMESTER_FIELDS) {
        subRow.push(sem.label);
      }
      if (!isTemplate) subRow.push('Rata²');
      colIdx += span;
    }

    groupRow.push('Nilai TKA', isTemplate ? '' : '', ...(isTemplate ? [] : ['']));
    merges.push({
      s: { r: 0, c: colIdx },
      e: { r: 0, c: colIdx + (isTemplate ? 1 : 2) },
    });
    subRow.push('TKA MAT', 'TKA BIN');
    if (!isTemplate) {
      subRow.push('Rata² TKA');
    }
    colIdx += isTemplate ? 2 : 3;

    if (!isTemplate) {
      groupRow.push(
        'Rata² Rapor',
        `Persentase Nilai Akhir`,
        '',
        'Nilai Akhir',
        'Rank'
      );
      subRow.push(
        '',
        `Rapor (${raporWeight}%)`,
        `TKA (${tkaWeight}%)`,
        '',
        ''
      );
      merges.push(
        { s: { r: 0, c: colIdx }, e: { r: 1, c: colIdx } },
        { s: { r: 0, c: colIdx + 1 }, e: { r: 0, c: colIdx + 2 } },
        { s: { r: 0, c: colIdx + 3 }, e: { r: 1, c: colIdx + 3 } },
        { s: { r: 0, c: colIdx + 4 }, e: { r: 1, c: colIdx + 4 } }
      );
    }

    const aoa: Array<Array<string | number>> = [groupRow, subRow];

    rekapData.rows.forEach((row, idx) => {
      const cells: Array<string | number> = [
        idx + 1,
        row.student.nis,
        row.student.nisn || '',
        row.student.name,
      ];
      for (const sub of activeTkaSubjects) {
        const sc = row.record.subjects[sub.key];
        cells.push(
          sc.s1 ?? '',
          sc.s2 ?? '',
          sc.s3 ?? '',
          sc.s4 ?? '',
          sc.s5 ?? ''
        );
        if (!isTemplate) {
          cells.push(row.subjectAvgs[sub.key] ?? '');
        }
      }
      cells.push(row.record.tkaMat ?? '', row.record.tkaBin ?? '');
      if (!isTemplate) {
        cells.push(
          row.tkaAvg ?? '',
          row.raporAvg ?? '',
          row.raporWeighted ?? '',
          row.tkaWeighted ?? '',
          row.finalAvg ?? '',
          row.rank ?? ''
        );
      }
      aoa.push(cells);
    });

    if (!isTemplate && rekapData.rows.length > 0) {
      const avgCells: Array<string | number> = ['', '', '', 'Rata-rata Kelas'];
      for (const sub of activeTkaSubjects) {
        for (const sem of SEMESTER_FIELDS) {
          avgCells.push(rekapData.colSemesterAvgs[sub.key][sem.key] ?? '');
        }
        avgCells.push(rekapData.colSubjectAvgs[sub.key] ?? '');
      }
      avgCells.push(
        rekapData.classTkaMatAvg ?? '',
        rekapData.classTkaBinAvg ?? '',
        rekapData.classTkaAvg ?? '',
        rekapData.classRaporAvg ?? '',
        rekapData.classRaporWeightedAvg ?? '',
        rekapData.classTkaWeightedAvg ?? '',
        rekapData.classFinalAvg ?? '',
        ''
      );
      aoa.push(avgCells);
    }

    const ws1 = XLSX.utils.aoa_to_sheet(aoa);
    ws1['!merges'] = merges;
    ws1['!cols'] = [
      { wch: 5 },
      { wch: 12 },
      { wch: 14 },
      { wch: 28 },
      ...Array(aoa[1].length - 4).fill({ wch: 9 }),
    ];
    XLSX.utils.book_append_sheet(wb, ws1, isTemplate ? 'Template Input TKA' : 'Rekap Sem 1-5 & TKA');

    if (!isTemplate) {
      const summaryHeader = [
        'No',
        'NIS',
        'NISN',
        'Nama Siswa',
        ...activeTkaSubjects.map((s) => s.label),
        'Rata² Rapor (S1-S5)',
        'TKA MAT',
        'TKA BIN',
        'Rata² TKA',
        `Rata² Rapor (${raporWeight}%)`,
        `Rata² TKA (${tkaWeight}%)`,
        'Nilai Akhir',
        'Rank',
      ];
      const summaryAoa: Array<Array<string | number>> = [summaryHeader];
      rekapData.rows.forEach((row, idx) => {
        summaryAoa.push([
          idx + 1,
          row.student.nis,
          row.student.nisn || '',
          row.student.name,
          ...activeTkaSubjects.map((s) => row.subjectAvgs[s.key] ?? ''),
          row.raporAvg ?? '',
          row.record.tkaMat ?? '',
          row.record.tkaBin ?? '',
          row.tkaAvg ?? '',
          row.raporWeighted ?? '',
          row.tkaWeighted ?? '',
          row.finalAvg ?? '',
          row.rank ?? '',
        ]);
      });
      const ws2 = XLSX.utils.aoa_to_sheet(summaryAoa);
      ws2['!cols'] = [
        { wch: 5 },
        { wch: 12 },
        { wch: 14 },
        { wch: 28 },
        ...activeTkaSubjects.map(() => ({ wch: 14 })),
        { wch: 16 },
        { wch: 10 },
        { wch: 10 },
        { wch: 12 },
        { wch: 14 },
        { wch: 14 },
        { wch: 12 },
        { wch: 8 },
      ];
      XLSX.utils.book_append_sheet(wb, ws2, 'Ringkasan Rata-rata');
    }

    const safeClass = clsName.replace(/[^a-zA-Z0-9_-]+/g, '_');
    XLSX.writeFile(
      wb,
      isTemplate
        ? `Template_Input_Nilai_TKA_${safeClass}.xlsx`
        : `Rekap_Analisis_Nilai_TKA_${safeClass}.xlsx`
    );
  };

  // Import Excel into Draft State & Overwrite Old Data Immediately
  const handleImportExcel = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    e.target.value = '';
    if ((isStudentRole && section !== 'tka') || !file) return;
    try {
      const buf = await file.arrayBuffer();
      const wb = XLSX.read(buf, { type: 'array' });
      const sheet = wb.Sheets[wb.SheetNames[0]];
      const rows = XLSX.utils.sheet_to_json<Array<string | number | null>>(sheet, {
        header: 1,
        defval: '',
      });
      if (rows.length < 2) {
        setToast({ type: 'err', text: 'File Excel tidak memiliki baris data yang valid.' });
        return;
      }

      const normalizeHeader = (s: string) => s.toLowerCase().replace(/[^a-z0-9]/g, '');
      const row0 = (rows[0] || []).map((v) => String(v ?? '').trim());
      const row1 = (rows[1] || []).map((v) => String(v ?? '').trim());

      const isSubHeaderToken = (normStr: string) =>
        ['s1', 's2', 's3', 's4', 's5', 'tkamat', 'tkabin', 'mat', 'bin', 'rata2'].includes(normStr);
      const isFlatHeaderToken = (normStr: string) =>
        /^(mat|bin|big|ipa|ips|pkn|ppkn|pai|pak)s[1-5]$/.test(normStr) ||
        normStr.endsWith('s1') ||
        normStr.endsWith('s2') ||
        normStr.endsWith('s3') ||
        normStr.endsWith('s4') ||
        normStr.endsWith('s5');

      const row1SubMatches = row1.filter((cell) => isSubHeaderToken(normalizeHeader(cell))).length;
      const row0FlatMatches = row0.filter((cell) => isFlatHeaderToken(normalizeHeader(cell))).length;
      const isTwoRowHeader = rows.length >= 3 && row1SubMatches >= 2 && row0FlatMatches === 0;
      const dataStartRow = isTwoRowHeader ? 2 : 1;

      if (rows.length <= dataStartRow) {
        setToast({ type: 'err', text: 'File Excel tidak memiliki baris data siswa.' });
        return;
      }

      // Carry forward merged group titles across Row 0 when 2-row header is used
      const resolvedGroups: string[] = [];
      let lastGroup = '';
      const totalCols = Math.max(row0.length, row1.length);
      for (let c = 0; c < totalCols; c++) {
        if (isTwoRowHeader) {
          if (row0[c]) lastGroup = row0[c];
          resolvedGroups[c] = lastGroup;
        } else {
          resolvedGroups[c] = row0[c] || '';
        }
      }

      const matchSubjectKey = (groupStr: string): TkaSubjectKey | null => {
        const g = normalizeHeader(groupStr);
        if (!g) return null;
        if (g.includes('matematika') || g === 'mat' || g.startsWith('mats')) return 'matematika';
        if (g.includes('indonesia') || g === 'bin' || g.startsWith('bins')) return 'bahasa_indonesia';
        if (g.includes('inggris') || g === 'big' || g.startsWith('bigs')) return 'bahasa_inggris';
        if (g.includes('alam') || g === 'ipa' || g.startsWith('ipas')) return 'ipa';
        if (g.includes('sosial') || g === 'ips' || g.startsWith('ipss')) return 'ips';
        if (g.includes('pancasila') || g.includes('ppkn') || g === 'pkn' || g.startsWith('pkns') || g.startsWith('ppkns')) return 'ppkn';
        if (g.includes('kristen') || g === 'pak' || g.startsWith('paks')) {
          return isPakActiveForCurrentClass ? 'pak' : null;
        }
        if (g.includes('agama') || g.includes('pekerti') || g === 'pai' || g.startsWith('pais')) return 'agama';
        return null;
      };

      const nisMap = new Map<string, Student>();
      const nisnMap = new Map<string, Student>();
      const nameMap = new Map<string, Student>();
      for (const stu of classStudents) {
        nisMap.set(stu.nis.trim().toLowerCase(), stu);
        if (stu.nisn) nisnMap.set(stu.nisn.trim().toLowerCase(), stu);
        nameMap.set(stu.name.trim().toLowerCase(), stu);
      }

      const nisColIdx = row0.findIndex((h) => normalizeHeader(h) === 'nis');
      const nisnColIdx = row0.findIndex((h) => normalizeHeader(h) === 'nisn');
      const nameColIdx = row0.findIndex((h) => normalizeHeader(h).includes('nama'));
      const resolvedNisIdx = nisColIdx >= 0 ? nisColIdx : isTwoRowHeader ? 1 : 0;
      const resolvedNisnIdx = nisnColIdx >= 0 ? nisnColIdx : -1;
      const resolvedNameIdx = nameColIdx >= 0 ? nameColIdx : resolvedNisnIdx >= 0 ? resolvedNisnIdx + 1 : resolvedNisIdx + 1;
      const dataStartCol = Math.max(resolvedNisIdx, resolvedNisnIdx, resolvedNameIdx) + 1;

      // Determine column mappings once so we know which fields exist in the Excel file
      type ColTarget =
        | { type: 'tkaMat' }
        | { type: 'tkaBin' }
        | { type: 'custom'; subjectId: string }
        | { type: 'subjectSem'; subjectKey: TkaSubjectKey; semKey: keyof TkaSubjectSemesterScores }
        | null;

      const colTargets: ColTarget[] = [];
      let hasAnySubjectCol = false;
      let hasTkaMatCol = false;
      let hasTkaBinCol = false;

      for (let c = dataStartCol; c < totalCols; c++) {
        const rawHdr = row0[c] || '';
        const normHdr = normalizeHeader(rawHdr);
        const subLabel = isTwoRowHeader ? normalizeHeader(row1[c] || '') : normHdr;
        const grpLabel = resolvedGroups[c] || '';
        const normGrp = normalizeHeader(grpLabel);

        if (
          subLabel === 'tkamat' ||
          normHdr === 'tkamat' ||
          (isTwoRowHeader && grpLabel.toLowerCase().includes('tka') && subLabel === 'mat')
        ) {
          colTargets[c] = { type: 'tkaMat' };
          hasTkaMatCol = true;
          continue;
        }
        if (
          subLabel === 'tkabin' ||
          normHdr === 'tkabin' ||
          (isTwoRowHeader && grpLabel.toLowerCase().includes('tka') && subLabel === 'bin')
        ) {
          colTargets[c] = { type: 'tkaBin' };
          hasTkaBinCol = true;
          continue;
        }

        // Check custom TKA subjects by code/name when on TKA tab or matching code header
        const matchedCustom = customSubjects.find((cs) => {
          const codeN = normalizeHeader(cs.code);
          const nameN = normalizeHeader(cs.name);
          return normHdr === codeN || normHdr === nameN || subLabel === codeN || subLabel === nameN;
        });
        if (matchedCustom && (section === 'tka' || normGrp.includes('tka'))) {
          colTargets[c] = { type: 'custom', subjectId: matchedCustom.id };
          continue;
        }

        if (isTwoRowHeader) {
          const subjectKey = matchSubjectKey(grpLabel);
          if (subjectKey && ['s1', 's2', 's3', 's4', 's5'].includes(subLabel)) {
            colTargets[c] = {
              type: 'subjectSem',
              subjectKey,
              semKey: subLabel as keyof TkaSubjectSemesterScores,
            };
            hasAnySubjectCol = true;
            continue;
          }
        } else {
          const semMatch = normHdr.match(/^(.+?)(s[1-5])$/);
          if (semMatch) {
            const subjectKey = matchSubjectKey(semMatch[1]);
            if (subjectKey) {
              colTargets[c] = {
                type: 'subjectSem',
                subjectKey,
                semKey: semMatch[2] as keyof TkaSubjectSemesterScores,
              };
              hasAnySubjectCol = true;
              continue;
            }
          }
        }
        colTargets[c] = null;
      }

      let importedCount = 0;
      const nextDraft = { ...draftMap };
      const touched = new Set(dirtyStudentIds);
      const importedRecords: TkaScoreRecord[] = [];

      for (let r = dataStartRow; r < rows.length; r++) {
        const row = rows[r];
        if (!row || row.every((cell) => String(cell ?? '').trim() === '')) continue;
        const nisCandidate = String(row[resolvedNisIdx] ?? '').trim().toLowerCase();
        const nisnCandidate =
          resolvedNisnIdx >= 0 ? String(row[resolvedNisnIdx] ?? '').trim().toLowerCase() : '';
        const nameCandidate = String(row[resolvedNameIdx] ?? '').trim().toLowerCase();
        const stu =
          nisMap.get(nisCandidate) ||
          (nisnCandidate ? nisnMap.get(nisnCandidate) : undefined) ||
          nameMap.get(nameCandidate);
        if (!stu) continue;

        const existingRec = nextDraft[stu.id] || createEmptyRecord(effectiveClassId, stu.id);
        const rec = cloneRecord(existingRec);

        // Overwrite old Semester 1-5 scores completely with new imported data when importing in Input Data Nilai
        if (section === 'input' && hasAnySubjectCol && !(isStudentRole && section !== 'input')) {
          rec.subjects = createEmptySubjects();
        }
        if (hasTkaMatCol) {
          rec.tkaMat = null;
          rec.customScores = { ...(rec.customScores || {}), 'tka-mat': null };
        }
        if (hasTkaBinCol) {
          rec.tkaBin = null;
          rec.customScores = { ...(rec.customScores || {}), 'tka-bin': null };
        }

        for (let c = dataStartCol; c < Math.min(row.length, colTargets.length); c++) {
          const target = colTargets[c];
          if (!target) continue;
          const val = parseScoreInput(row[c]);
          if (target.type === 'tkaMat') {
            rec.tkaMat = val;
            rec.customScores = { ...(rec.customScores || {}), 'tka-mat': val };
          } else if (target.type === 'tkaBin') {
            rec.tkaBin = val;
            rec.customScores = { ...(rec.customScores || {}), 'tka-bin': val };
          } else if (target.type === 'custom') {
            rec.customScores = { ...(rec.customScores || {}), [target.subjectId]: val };
            if (target.subjectId === 'tka-mat') rec.tkaMat = val;
            if (target.subjectId === 'tka-bin') rec.tkaBin = val;
          } else if (target.type === 'subjectSem' && !(isStudentRole && section === 'tka')) {
            rec.subjects[target.subjectKey][target.semKey] = val;
          }
        }

        nextDraft[stu.id] = rec;
        touched.add(stu.id);
        importedRecords.push(rec);
        importedCount++;
      }

      if (importedCount === 0) {
        setToast({
          type: 'err',
          text: 'Tidak ada siswa yang cocok dengan NIS/Nama pada file Excel. Gunakan template terbaru.',
        });
        return;
      }

      setDraftMap(nextDraft);
      setDirtyStudentIds(touched);
      setSaving(true);
      try {
        await api.saveTkaScoresBulk(importedRecords);
        await onRefresh();
        setDirtyStudentIds(new Set());
        setToast({
          type: 'ok',
          text: `Berhasil mengimpor & menimpa data nilai ${importedCount} siswa dari Excel ke database.`,
        });
      } catch (saveErr) {
        setToast({
          type: 'err',
          text: `Data ${importedCount} siswa berhasil dimuat ke tabel, tetapi gagal langsung tersimpan (${
            saveErr instanceof Error ? saveErr.message : 'kesalahan jaringan'
          }). Klik "Simpan Nilai" untuk mencoba lagi.`,
        });
      } finally {
        setSaving(false);
      }
    } catch (err) {
      setToast({
        type: 'err',
        text: err instanceof Error ? err.message : 'Gagal membaca berkas Excel.',
      });
    }
  };

  // Export Landscape PDF via jsPDF + autoTable
  const handleExportPdf = () => {
    const doc = new jsPDF({
      orientation: 'landscape',
      unit: 'mm',
      format: rekapMode === 'detail' ? 'a3' : 'a4',
    });
    const pageWidth = doc.internal.pageSize.getWidth();
    const schoolTitle = stsSettings.schoolName || 'SEKOLAH DIGITAL';
    const clsName = selectedClass ? `${selectedClass.name} (${selectedClass.gradeLevel})` : '-';

    doc.setFontSize(13);
    doc.setFont('helvetica', 'bold');
    doc.text(schoolTitle, pageWidth / 2, 12, { align: 'center' });
    doc.setFontSize(11);
    doc.text(
      `REKAP ANALISIS NILAI SEMESTER 1–5 DAN TKA (MATEMATIKA & BAHASA INDONESIA)`,
      pageWidth / 2,
      18,
      { align: 'center' }
    );
    doc.setFontSize(9);
    doc.setFont('helvetica', 'normal');
    doc.text(
      `Kelas: ${clsName}  |  Jumlah Siswa: ${rekapData.rows.length}  |  Wali Kelas: ${selectedClass?.homeroomTeacher || '-'}`,
      pageWidth / 2,
      24,
      { align: 'center' }
    );

    if (rekapMode === 'detail') {
      const headRow1: any[] = [
        { content: 'No', rowSpan: 2, styles: { halign: 'center', valign: 'middle' } },
        { content: 'NIS', rowSpan: 2, styles: { halign: 'center', valign: 'middle' } },
        { content: 'NISN', rowSpan: 2, styles: { halign: 'center', valign: 'middle' } },
        { content: 'Nama Siswa', rowSpan: 2, styles: { halign: 'left', valign: 'middle' } },
        ...activeTkaSubjects.map((s) => ({
          content: s.shortLabel,
          colSpan: 6,
          styles: { halign: 'center' },
        })),
        { content: 'Nilai TKA', colSpan: 3, styles: { halign: 'center' } },
        { content: 'Rata²\nRapor', rowSpan: 2, styles: { halign: 'center', valign: 'middle' } },
        { content: 'Persentase', colSpan: 2, styles: { halign: 'center' } },
        { content: 'Nilai\nAkhir', rowSpan: 2, styles: { halign: 'center', valign: 'middle' } },
        { content: 'Rank', rowSpan: 2, styles: { halign: 'center', valign: 'middle' } },
      ];
      const headRow2: any[] = [];
      for (let i = 0; i < activeTkaSubjects.length; i++) {
        headRow2.push('S1', 'S2', 'S3', 'S4', 'S5', 'R');
      }
      headRow2.push('MAT', 'BIN', 'Rata²', `Rapor\n${raporWeight}%`, `TKA\n${tkaWeight}%`);

      const body = rekapData.rows.map((row, idx) => {
        const line: string[] = [
          String(idx + 1),
          row.student.nis,
          row.student.nisn || '—',
          row.student.name,
        ];
        for (const sub of activeTkaSubjects) {
          const sc = row.record.subjects[sub.key];
          line.push(
            formatNum(sc.s1, 0),
            formatNum(sc.s2, 0),
            formatNum(sc.s3, 0),
            formatNum(sc.s4, 0),
            formatNum(sc.s5, 0),
            formatNum(row.subjectAvgs[sub.key], 1)
          );
        }
        line.push(
          formatNum(row.record.tkaMat, 1),
          formatNum(row.record.tkaBin, 1),
          formatNum(row.tkaAvg, 1),
          formatNum(row.raporAvg, 2),
          formatNum(row.raporWeighted, 2),
          formatNum(row.tkaWeighted, 2),
          formatNum(row.finalAvg, 2),
          row.rank ? String(row.rank) : '—'
        );
        return line;
      });

      const footLine: string[] = ['', '', '', 'Rata-rata Kelas'];
      for (const sub of activeTkaSubjects) {
        for (const sem of SEMESTER_FIELDS) {
          footLine.push(formatNum(rekapData.colSemesterAvgs[sub.key][sem.key], 1));
        }
        footLine.push(formatNum(rekapData.colSubjectAvgs[sub.key], 1));
      }
      footLine.push(
        formatNum(rekapData.classTkaMatAvg, 1),
        formatNum(rekapData.classTkaBinAvg, 1),
        formatNum(rekapData.classTkaAvg, 1),
        formatNum(rekapData.classRaporAvg, 2),
        formatNum(rekapData.classRaporWeightedAvg, 2),
        formatNum(rekapData.classTkaWeightedAvg, 2),
        formatNum(rekapData.classFinalAvg, 2),
        ''
      );

      autoTable(doc, {
        startY: 28,
        head: [headRow1, headRow2],
        body,
        foot: [footLine],
        theme: 'grid',
        styles: { fontSize: 5.8, cellPadding: 0.85, halign: 'center' },
        headStyles: { fillColor: [30, 58, 138], textColor: 255, fontSize: 5.8 },
        footStyles: { fillColor: [241, 245, 249], textColor: [15, 23, 42], fontStyle: 'bold' },
        columnStyles: {
          0: { cellWidth: 6.5 },
          1: { cellWidth: 13 },
          2: { cellWidth: 16 },
          3: { halign: 'left', cellWidth: 31 },
        },
        margin: { left: 6, right: 6 },
      });
    } else {
      const head = [
        [
          'No',
          'NIS',
          'NISN',
          'Nama Siswa',
          ...activeTkaSubjects.map((s) => s.shortLabel),
          'Rata² Rapor',
          'TKA MAT',
          'TKA BIN',
          'Rata² TKA',
          `Rapor (${raporWeight}%)`,
          `TKA (${tkaWeight}%)`,
          'Nilai Akhir',
          'Rank',
        ],
      ];
      const body = rekapData.rows.map((row, idx) => [
        String(idx + 1),
        row.student.nis,
        row.student.nisn || '—',
        row.student.name,
        ...activeTkaSubjects.map((s) => formatNum(row.subjectAvgs[s.key], 1)),
        formatNum(row.raporAvg, 2),
        formatNum(row.record.tkaMat, 1),
        formatNum(row.record.tkaBin, 1),
        formatNum(row.tkaAvg, 2),
        formatNum(row.raporWeighted, 2),
        formatNum(row.tkaWeighted, 2),
        formatNum(row.finalAvg, 2),
        row.rank ? String(row.rank) : '—',
      ]);
      autoTable(doc, {
        startY: 28,
        head,
        body,
        theme: 'grid',
        styles: { fontSize: 7.0, cellPadding: 1.3, halign: 'center' },
        headStyles: { fillColor: [30, 58, 138], textColor: 255 },
        columnStyles: { 3: { halign: 'left', cellWidth: 38 } },
        margin: { left: 8, right: 8 },
      });
    }

    const safeClass = (selectedClass?.name || 'kelas').replace(/[^a-zA-Z0-9_-]+/g, '_');
    doc.save(`Rekap_Analisis_Nilai_TKA_${safeClass}.pdf`);
  };

  const handleDownloadGlobalExcel = () => {
    const gradeLabel = effectiveGradeLevel === 'ALL' ? 'Semua_Tingkat' : `Tingkat_${effectiveGradeLevel}`;
    const safeGrade = gradeLabel.replace(/[^a-zA-Z0-9_-]+/g, '_');
    const wb = XLSX.utils.book_new();
    const hasAnyPakInGlobal = globalRankingData.rows.some((r) => activePakClassSet.has(r.student.classId));
    const exportSubjects = hasAnyPakInGlobal ? ALL_TKA_SUBJECTS : TKA_SUBJECTS;
    const headers = [
      'Peringkat Global',
      'NIS',
      'NISN',
      'Nama Siswa',
      'Tingkat',
      'Kelas',
      ...exportSubjects.map((s) => s.label),
      'Rata² Rapor (S1-S5)',
      'TKA MAT',
      'TKA BIN',
      'Rata² TKA',
      `Rapor (${raporWeight}%)`,
      `TKA (${tkaWeight}%)`,
      'Nilai Akhir',
    ];
    const aoa: Array<Array<string | number>> = [headers];
    for (const row of globalRankingData.rows) {
      const stuHasPak = activePakClassSet.has(row.student.classId);
      aoa.push([
        row.rank ?? '—',
        row.student.nis,
        row.student.nisn || '',
        row.student.name,
        row.gradeLevel,
        row.className,
        ...exportSubjects.map((s) =>
          s.key === 'pak' && !stuHasPak ? '' : row.subjectAvgs[s.key] ?? ''
        ),
        row.raporAvg ?? '',
        row.tkaMat ?? '',
        row.tkaBin ?? '',
        row.tkaAvg ?? '',
        row.raporWeighted ?? '',
        row.tkaWeighted ?? '',
        row.finalAvg ?? '',
      ]);
    }
    if (globalRankingData.rows.length > 0) {
      aoa.push([
        '',
        '',
        '',
        'Rata-rata Global',
        '',
        '',
        ...exportSubjects.map((s) => globalRankingData.colSubjectAvgs[s.key] ?? ''),
        globalRankingData.globalRaporAvg ?? '',
        globalRankingData.globalTkaMatAvg ?? '',
        globalRankingData.globalTkaBinAvg ?? '',
        globalRankingData.globalTkaAvg ?? '',
        globalRankingData.globalRaporWeightedAvg ?? '',
        globalRankingData.globalTkaWeightedAvg ?? '',
        globalRankingData.globalFinalAvg ?? '',
      ]);
    }
    const ws = XLSX.utils.aoa_to_sheet(aoa);
    ws['!cols'] = [
      { wch: 16 },
      { wch: 12 },
      { wch: 14 },
      { wch: 28 },
      { wch: 12 },
      { wch: 16 },
      ...exportSubjects.map(() => ({ wch: 13 })),
      { wch: 16 },
      { wch: 10 },
      { wch: 10 },
      { wch: 12 },
      { wch: 14 },
      { wch: 14 },
      { wch: 13 },
    ];
    XLSX.utils.book_append_sheet(wb, ws, 'Peringkat Global TKA');
    XLSX.writeFile(wb, `Peringkat_Global_TKA_${safeGrade}.xlsx`);
  };

  const handleExportGlobalPdf = () => {
    const doc = new jsPDF({
      orientation: 'landscape',
      unit: 'mm',
      format: 'a4',
    });
    const pageWidth = doc.internal.pageSize.getWidth();
    const schoolTitle = stsSettings.schoolName || 'SEKOLAH DIGITAL';
    const gradeLabel = (!effectiveGradeLevel || effectiveGradeLevel === 'ALL') ? 'Lintas Kelas' : `Tingkat ${effectiveGradeLevel}`;

    doc.setFontSize(13);
    doc.setFont('helvetica', 'bold');
    doc.text(schoolTitle, pageWidth / 2, 12, { align: 'center' });
    doc.setFontSize(11);
    doc.text('PERINGKAT GLOBAL — ANALISIS NILAI SEMESTER 1–5 & TKA', pageWidth / 2, 18, {
      align: 'center',
    });
    doc.setFontSize(9);
    doc.setFont('helvetica', 'normal');
    doc.text(
      `Cakupan: ${gradeLabel} (Lintas Kelas)  |  Jumlah Siswa: ${globalRankingData.rows.length}  |  Bobot: Rapor ${raporWeight}% + TKA ${tkaWeight}%`,
      pageWidth / 2,
      24,
      { align: 'center' }
    );

    const head = [
      [
        'Rank',
        'NIS',
        'NISN',
        'Nama Siswa',
        'Tingkat',
        'Kelas',
        'Rata² Rapor',
        'TKA MAT',
        'TKA BIN',
        'Rata² TKA',
        `Rapor (${raporWeight}%)`,
        `TKA (${tkaWeight}%)`,
        'Nilai Akhir',
      ],
    ];
    const body = globalRankingData.rows.map((row) => [
      row.rank ? `#${row.rank}` : '—',
      row.student.nis,
      row.student.nisn || '—',
      row.student.name,
      row.gradeLevel,
      row.className,
      formatNum(row.raporAvg, 2),
      formatNum(row.tkaMat, 1),
      formatNum(row.tkaBin, 1),
      formatNum(row.tkaAvg, 2),
      formatNum(row.raporWeighted, 2),
      formatNum(row.tkaWeighted, 2),
      formatNum(row.finalAvg, 2),
    ]);
    const foot = [
      [
        '',
        '',
        '',
        'Rata-rata Global',
        '',
        '',
        formatNum(globalRankingData.globalRaporAvg, 2),
        formatNum(globalRankingData.globalTkaMatAvg, 1),
        formatNum(globalRankingData.globalTkaBinAvg, 1),
        formatNum(globalRankingData.globalTkaAvg, 2),
        formatNum(globalRankingData.globalRaporWeightedAvg, 2),
        formatNum(globalRankingData.globalTkaWeightedAvg, 2),
        formatNum(globalRankingData.globalFinalAvg, 2),
      ],
    ];

    autoTable(doc, {
      startY: 28,
      head,
      body,
      foot,
      theme: 'grid',
      styles: { fontSize: 7.5, cellPadding: 1.5, halign: 'center' },
      headStyles: { fillColor: [180, 83, 9], textColor: 255 },
      footStyles: { fillColor: [241, 245, 249], textColor: [15, 23, 42], fontStyle: 'bold' },
      columnStyles: {
        3: { halign: 'left', cellWidth: 44 },
        5: { halign: 'left', cellWidth: 26 },
      },
      margin: { left: 8, right: 8 },
    });

    const gradeSlug = (effectiveGradeLevel === 'ALL' ? 'Semua_Tingkat' : `Tingkat_${effectiveGradeLevel}`).replace(
      /[^a-zA-Z0-9_-]+/g,
      '_'
    );
    doc.save(`Peringkat_Global_TKA_${gradeSlug}.pdf`);
  };

  const activeSubjectMeta = activeTkaSubjects.find((s) => s.key === selectedTarget) || activeTkaSubjects[0];
  const isInputOrTka = section === 'input' || section === 'tka';

  return (
    <div className="space-y-5 pb-10">
      {/* Header Banner */}
      <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-5">
        <div className="flex flex-col gap-3.5">
          <div className="flex items-start gap-3.5">
            <div
              className={`w-11 h-11 rounded-xl text-white flex items-center justify-center shrink-0 shadow-sm ${
                section === 'peringkat'
                  ? 'bg-gradient-to-br from-amber-500 to-orange-600'
                  : 'bg-gradient-to-br from-blue-600 to-indigo-700'
              }`}
            >
              {section === 'input' ? (
                <Calculator size={22} />
              ) : section === 'tka' ? (
                <Award size={22} />
              ) : section === 'peringkat' ? (
                <Trophy size={22} />
              ) : (
                <BarChart3 size={22} />
              )}
            </div>
            <div>
              <h2 className="text-lg font-bold text-slate-900">
                {section === 'input'
                  ? 'Input Data Nilai — Analisis Nilai TKA'
                  : section === 'tka'
                  ? 'Input Nilai TKA'
                  : section === 'peringkat'
                  ? 'Peringkat Global — Analisis Nilai TKA'
                  : 'Rekap Nilai Semester 1–5 & TKA'}
              </h2>
              <p className="text-xs text-slate-500 mt-0.5">
                {section === 'input'
                  ? `Kelola nilai rapor Semester 1–5 untuk ${activeTkaSubjects.length} mata pelajaran utama${
                      isPakActiveForCurrentClass ? ' (termasuk Pendidikan Agama Kristen / PAK)' : ''
                    } sebagai dasar analisis TKA.`
                  : section === 'tka'
                  ? 'Kelola nilai Tes Kemampuan Akademik siswa secara langsung.'
                  : section === 'peringkat'
                  ? 'Pemeringkatan global peserta didik lintas kelas berdasarkan Rekap Nilai Semester 1–5 dan Nilai TKA.'
                  : `Rekapitulasi nilai Semester 1–5 pada ${activeTkaSubjects.length} mata pelajaran utama${
                      isPakActiveForCurrentClass ? ' (termasuk PAK)' : ''
                    } beserta perbandingan capaian nilai TKA.`}
              </p>
            </div>
          </div>

          {isInputOrTka || section === 'rekap' || section === 'peringkat' ? (() => {
            const isActionBarLocked = isInputOrTka && isStudentRole && section !== 'tka';
            return (
            <div className="flex flex-wrap items-center gap-2">
              {isInputOrTka && !isActionBarLocked && (
                <>
                  {dirtyStudentIds.size > 0 ? (
                    <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-300 shadow-xs">
                      <span className="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                      Data Belum Tersimpan
                    </span>
                  ) : (
                    <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-emerald-100 text-emerald-800 border border-emerald-300 shadow-xs">
                      <span className="w-2 h-2 rounded-full bg-emerald-500"></span>
                      Tersimpan
                    </span>
                  )}
                </>
              )}

              {isActionBarLocked && (
                <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200 shadow-xs">
                  <Lock size={13} className="text-amber-600" />
                  Tombol Fungsi Terkunci (Portal Siswa)
                </span>
              )}

              {isInputOrTka && (
                <>
                  {!isActionBarLocked && (
                    <input
                      ref={importInputRef}
                      type="file"
                      accept=".xlsx,.xls,.csv"
                      onChange={handleImportExcel}
                      className="hidden"
                    />
                  )}
                  <button
                    type="button"
                    onClick={() => handleDownloadExcel(true)}
                    disabled={isActionBarLocked || classStudents.length === 0}
                    title={isActionBarLocked ? 'Dikunci untuk Portal Peserta Didik' : 'Unduh Template Excel'}
                    className={`inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold border transition whitespace-nowrap ${
                      isActionBarLocked
                        ? 'border-slate-200 bg-slate-100 text-slate-400 cursor-not-allowed opacity-75'
                        : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-50 cursor-pointer'
                    }`}
                  >
                    {isActionBarLocked ? <Lock size={13} /> : <Download size={14} />}
                    Template Excel
                  </button>
                  <button
                    type="button"
                    onClick={() => !isActionBarLocked && importInputRef.current?.click()}
                    disabled={isActionBarLocked || classStudents.length === 0}
                    title={isActionBarLocked ? 'Dikunci untuk Portal Peserta Didik' : 'Impor Excel'}
                    className={`inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold border transition whitespace-nowrap ${
                      isActionBarLocked
                        ? 'border-slate-200 bg-slate-100 text-slate-400 cursor-not-allowed opacity-75'
                        : 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 disabled:opacity-50 cursor-pointer'
                    }`}
                  >
                    {isActionBarLocked ? <Lock size={13} /> : <Upload size={14} />}
                    Impor Excel
                  </button>
                  {section === 'input' && academicYears.length > 0 && (
                    <button
                      type="button"
                      onClick={() => !isActionBarLocked && setShowPullModal(true)}
                      disabled={isActionBarLocked || classes.length === 0}
                      title={isActionBarLocked ? 'Dikunci untuk Portal Peserta Didik' : 'Tarik Data Raport-Semester'}
                      className={`inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold border transition whitespace-nowrap ${
                        isActionBarLocked
                          ? 'border-slate-200 bg-slate-100 text-slate-400 cursor-not-allowed opacity-75'
                          : 'border-amber-300 bg-amber-50 text-amber-900 hover:bg-amber-100 disabled:opacity-50 cursor-pointer'
                      }`}
                    >
                      {isActionBarLocked ? <Lock size={13} /> : <DatabaseZap size={14} className="text-amber-700" />}
                      Tarik Data Raport-Semester
                    </button>
                  )}
                </>
              )}

              {isInputOrTka && (
                <>
                  <button
                    type="button"
                    onClick={handleSave}
                    disabled={isActionBarLocked || saving || deletingAll || classStudents.length === 0}
                    title={isActionBarLocked ? 'Dikunci untuk Portal Peserta Didik' : 'Simpan Nilai'}
                    className={`inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-semibold shadow-xs transition whitespace-nowrap ${
                      isActionBarLocked
                        ? 'bg-slate-200 text-slate-500 border border-slate-300 cursor-not-allowed opacity-80'
                        : 'bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 cursor-pointer'
                    }`}
                  >
                    {isActionBarLocked ? (
                      <Lock size={14} />
                    ) : saving ? (
                      <RefreshCw size={14} className="animate-spin" />
                    ) : (
                      <Save size={14} />
                    )}
                    Simpan Nilai
                    {!isActionBarLocked && dirtyStudentIds.size > 0 && (
                      <span className="ml-1 px-1.5 py-0.5 rounded bg-white/20 text-[10px]">
                        {dirtyStudentIds.size} diubah
                      </span>
                    )}
                  </button>

                  {section === 'input' && !isActionBarLocked && (
                    <button
                      type="button"
                      onClick={() => {
                        setDeleteAllScope('all');
                        setShowDeleteAllModal(true);
                      }}
                      disabled={deletingAll || saving}
                      title="Hapus semua data nilai Analisis TKA"
                      className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100 disabled:opacity-50 shadow-xs transition whitespace-nowrap cursor-pointer"
                    >
                      <Trash2 size={14} />
                      Hapus Data Semua
                    </button>
                  )}
                </>
              )}

              {section === 'rekap' && (
                <>
                  <button
                    type="button"
                    onClick={() => handleDownloadExcel(false)}
                    disabled={rekapData.rows.length === 0}
                    className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-emerald-600 text-white hover:bg-emerald-700 shadow-xs transition disabled:opacity-50 whitespace-nowrap"
                  >
                    <FileSpreadsheet size={14} />
                    Export Excel
                  </button>
                  <button
                    type="button"
                    onClick={handleExportPdf}
                    disabled={rekapData.rows.length === 0}
                    className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-rose-600 text-white hover:bg-rose-700 shadow-xs transition disabled:opacity-50 whitespace-nowrap"
                  >
                    <FileText size={14} />
                    Export PDF
                  </button>
                </>
              )}

              {section === 'peringkat' && (
                <>
                  <button
                    type="button"
                    onClick={handleDownloadGlobalExcel}
                    disabled={globalRankingData.rows.length === 0}
                    className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-emerald-600 text-white hover:bg-emerald-700 shadow-xs transition disabled:opacity-50 whitespace-nowrap cursor-pointer"
                  >
                    <FileSpreadsheet size={14} />
                    Export Excel
                  </button>
                  <button
                    type="button"
                    onClick={handleExportGlobalPdf}
                    disabled={globalRankingData.rows.length === 0}
                    className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold bg-rose-600 text-white hover:bg-rose-700 shadow-xs transition disabled:opacity-50 whitespace-nowrap cursor-pointer"
                  >
                    <FileText size={14} />
                    Export PDF
                  </button>
                </>
              )}
            </div>
            );
          })() : null}
        </div>

        {/* Filter Bar */}
        {section === 'peringkat' ? (
          <div className="mt-4 pt-4 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            <div>
              <label
                htmlFor="tka-global-grade-filter"
                className="block text-[11px] font-semibold uppercase tracking-wide text-slate-500 mb-1"
              >
                <span className="inline-flex items-center gap-1.5">
                  <span>Tingkat Kelas</span>
                  {lockClassSelection && (
                    <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold normal-case tracking-normal text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                      <Lock className="w-2.5 h-2.5" />
                      Terkunci
                    </span>
                  )}
                </span>
              </label>
              <select
                id="tka-global-grade-filter"
                value={effectiveGradeLevel}
                disabled={lockClassSelection}
                onChange={(e) => setSelectedGradeLevel(e.target.value)}
                className="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2 text-xs font-medium text-slate-800 focus:border-amber-500 focus:bg-white focus:outline-none disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80"
              >
                {gradeLevelOptions.map((lvl) => (
                  <option key={lvl} value={lvl}>
                    Tingkat {lvl}
                  </option>
                ))}
              </select>
            </div>

            <div className="lg:col-span-2">
              <label
                htmlFor="tka-global-student-filter"
                className="block text-[11px] font-semibold uppercase tracking-wide text-slate-500 mb-1"
              >
                <span className="inline-flex items-center gap-1.5">
                  <span>Pilih Nama</span>
                  {lockStudentSelection && (
                    <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold normal-case tracking-normal text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                      <Lock className="w-2.5 h-2.5" />
                      Terkunci
                    </span>
                  )}
                </span>
              </label>
              <select
                id="tka-global-student-filter"
                value={effectiveStudentFilterId}
                disabled={lockStudentSelection}
                onChange={(e) => setSelectedStudentId(e.target.value)}
                className="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2 text-xs font-medium text-slate-800 focus:border-amber-500 focus:bg-white focus:outline-none disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80"
              >
                {!lockStudentSelection && (
                  <option value="ALL">Semua Siswa ({effectiveGlobalStudentOptions.length})</option>
                )}
                {effectiveGlobalStudentOptions.map((stu, idx) => {
                  const stuClsName = classes.find((c) => c.id === stu.classId)?.name || '';
                  return (
                    <option key={stu.id} value={stu.id}>
                      {idx + 1}. {stu.name}
                      {stuClsName ? ` — ${stuClsName}` : ''} ({stu.nis})
                    </option>
                  );
                })}
              </select>
            </div>
          </div>
        ) : (
          <div className="mt-4 pt-4 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <div>
              <label className="block text-[11px] font-semibold uppercase tracking-wide text-slate-500 mb-1">
                <span className="inline-flex items-center gap-1.5">
                  <span>Tingkat / Jenjang</span>
                  {lockClassSelection && (
                    <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold normal-case tracking-normal text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                      <Lock className="w-2.5 h-2.5" />
                      Terkunci
                    </span>
                  )}
                </span>
              </label>
              <select
                value={effectiveGradeLevel}
                disabled={lockClassSelection}
                onChange={(e) => setSelectedGradeLevel(e.target.value)}
                className="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2 text-xs font-medium text-slate-800 focus:border-blue-500 focus:bg-white focus:outline-none disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80"
              >
                {gradeLevelOptions.map((lvl) => (
                  <option key={lvl} value={lvl}>
                    Tingkat {lvl}
                  </option>
                ))}
              </select>
            </div>

            <div>
              <label className="block text-[11px] font-semibold uppercase tracking-wide text-slate-500 mb-1">
                <span className="inline-flex items-center gap-1.5">
                  <span>Kelas</span>
                  {lockClassSelection && (
                    <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold normal-case tracking-normal text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                      <Lock className="w-2.5 h-2.5" />
                      Terkunci
                    </span>
                  )}
                </span>
              </label>
              <select
                value={effectiveClassId}
                disabled={lockClassSelection}
                onChange={(e) => setSelectedClassId(e.target.value)}
                className="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2 text-xs font-medium text-slate-800 focus:border-blue-500 focus:bg-white focus:outline-none disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80"
              >
                {filteredClassesByGrade.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name} — {c.gradeLevel}
                  </option>
                ))}
              </select>
            </div>

            <div className="lg:col-span-2">
              <label
                htmlFor="tka-student-filter"
                className="block text-[11px] font-semibold uppercase tracking-wide text-slate-500 mb-1"
              >
                <span className="inline-flex items-center gap-1.5">
                  <span>Pilih Nama Siswa</span>
                  {lockStudentSelection && (
                    <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold normal-case tracking-normal text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                      <Lock className="w-2.5 h-2.5" />
                      Terkunci
                    </span>
                  )}
                </span>
              </label>
              <select
                id="tka-student-filter"
                value={effectiveStudentFilterId}
                disabled={lockStudentSelection}
                onChange={(e) => setSelectedStudentId(e.target.value)}
                className="w-full rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2 text-xs font-medium text-slate-800 focus:border-blue-500 focus:bg-white focus:outline-none disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80"
              >
                {!lockStudentSelection && (
                  <option value="ALL">Semua Siswa ({classStudents.length})</option>
                )}
                {classStudents.map((stu, idx) => (
                  <option key={stu.id} value={stu.id}>
                    {idx + 1}. {stu.name} ({stu.nis})
                  </option>
                ))}
              </select>
            </div>
          </div>
        )}
      </div>

      {/* Feedback Toast */}
      {toast && (
        <div
          className={`flex items-center gap-2.5 px-4 py-3 rounded-xl border text-xs font-medium shadow-xs ${
            toast.type === 'ok'
              ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
              : 'bg-rose-50 border-rose-200 text-rose-800'
          }`}
        >
          {toast.type === 'ok' ? <CheckCircle2 size={16} /> : <AlertCircle size={16} />}
          <span>{toast.text}</span>
        </div>
      )}


      {/* ==================== SECTION 1: INPUT DATA NILAI (SEMESTER 1-5) ==================== */}
      {section === 'input' && (
        <div className="space-y-4">
          {/* Subject Dropdown Selector (7 Mata Pelajaran Semester 1-5 + PAK jika aktif di kelas ini) */}
          <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4">
            <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
              <div className="w-full sm:max-w-md">
                <label
                  htmlFor="tka-subject-select"
                  className="block text-[11px] font-semibold uppercase tracking-wide text-slate-500 mb-1.5"
                >
                  Pilih Mata Pelajaran ({activeTkaSubjects.length} Mapel)
                </label>
                <select
                  id="tka-subject-select"
                  value={selectedTarget}
                  onChange={(e) => setSelectedTarget(e.target.value as TkaSubjectKey)}
                  className="w-full rounded-xl border border-slate-300 bg-slate-50/80 px-3.5 py-2.5 text-xs font-semibold text-slate-900 focus:border-blue-500 focus:bg-white focus:outline-none"
                >
                  {activeTkaSubjects.map((sub) => (
                    <option key={sub.key} value={sub.key}>
                      {sub.label}
                    </option>
                  ))}
                </select>
              </div>

              <div className="text-xs text-slate-500 sm:pb-2 flex flex-wrap items-center gap-2">
                <span>
                  Kelas <span className="font-semibold text-slate-800">{selectedClass?.name || '-'}</span> •{' '}
                  <span className="font-mono font-semibold text-slate-800">{classStudents.length}</span> siswa aktif
                </span>
                {isPakActiveForCurrentClass && (
                  <span className="px-2 py-0.5 rounded-md bg-cyan-50 border border-cyan-200 text-[11px] font-semibold text-cyan-800">
                    Kolom 12 (PAK) Aktif
                  </span>
                )}
              </div>
            </div>
          </div>

          {/* Input Table Semester 1-5 */}
          <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div className="px-5 py-3.5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2 bg-slate-50/70">
              <div className="flex items-center gap-2">
                <BookOpen size={16} className="text-blue-600" />
                <h3 className="text-sm font-bold text-slate-900">
                  Input Nilai Semester 1–5 — {activeSubjectMeta.label}
                </h3>
              </div>
              <span className="text-[11px] text-slate-500">
                Rentang nilai 0 – 100 (kosongkan jika belum ada nilai)
              </span>
            </div>

            {displayedStudents.length === 0 ? (
              <div className="p-10 text-center text-sm text-slate-500">
                Tidak ada siswa aktif yang sesuai filter pada kelas ini.
              </div>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-xs border-collapse">
                  <thead>
                    <tr className="bg-slate-100/90 text-slate-700 border-b border-slate-200">
                      <th className="px-3 py-3 text-center font-semibold w-12">No</th>
                      <th className="px-3 py-3 text-left font-semibold w-28">NIS</th>
                      <th className="px-3 py-3 text-left font-semibold w-28">NISN</th>
                      <th className="px-3 py-3 text-left font-semibold min-w-[220px]">Nama Siswa</th>
                      {SEMESTER_FIELDS.map((sem) => (
                        <th key={sem.key} className="px-2.5 py-3 text-center font-semibold w-28">
                          {sem.fullLabel}
                        </th>
                      ))}
                      <th className="px-3 py-3 text-center font-semibold w-28 bg-blue-50/80 text-blue-900">
                        Rata²
                      </th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {displayedStudents.map((stu, idx) => {
                      const rec = draftMap[stu.id] || createEmptyRecord(selectedClassId, stu.id);
                      const subScores = rec.subjects[selectedTarget];
                      const avgVal = avgNums([
                        subScores.s1,
                        subScores.s2,
                        subScores.s3,
                        subScores.s4,
                        subScores.s5,
                      ]);
                      const isDirty = dirtyStudentIds.has(stu.id);
                      return (
                        <tr
                          key={stu.id}
                          className={`hover:bg-blue-50/30 transition ${isDirty ? 'bg-amber-50/30' : ''}`}
                        >
                          <td className="px-3 py-2.5 text-center font-mono text-slate-500">{idx + 1}</td>
                          <td className="px-3 py-2.5 font-mono text-slate-600">{stu.nis}</td>
                          <td className="px-3 py-2.5 font-mono text-slate-600">{stu.nisn || '—'}</td>
                          <td className="px-3 py-2.5 font-semibold text-slate-800">{stu.name}</td>
                          {SEMESTER_FIELDS.map((sem) => (
                            <td key={sem.key} className="px-2 py-2 text-center">
                              <input
                                type="number"
                                min={0}
                                max={100}
                                step="0.01"
                                disabled={isStudentRole}
                                value={subScores[sem.key] ?? ''}
                                onChange={(e) =>
                                  updateSubjectScore(stu.id, selectedTarget, sem.key, e.target.value)
                                }
                                placeholder="—"
                                className="w-20 text-center font-mono rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-slate-900 focus:border-blue-500 focus:outline-none disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed"
                              />
                            </td>
                          ))}
                          <td
                            className={`px-3 py-2.5 text-center font-mono tabular-nums bg-blue-50/30 ${scoreColorClass(
                              avgVal
                            )}`}
                          >
                            {formatNum(avgVal, 2)}
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                  <tfoot>
                    <tr className="border-t-2 border-slate-200 bg-slate-50 font-bold text-slate-800">
                      <td colSpan={4} className="px-3 py-2.5 text-right">
                        Rata-rata Kelas
                      </td>
                      {SEMESTER_FIELDS.map((sem) => (
                        <td key={`cls-avg-${sem.key}`} className="px-2.5 py-2.5 text-center font-mono tabular-nums">
                          {formatNum(
                            avgNums(
                              displayedStudents.map(
                                (s) =>
                                  (draftMap[s.id] || createEmptyRecord(selectedClassId, s.id)).subjects[
                                    selectedTarget
                                  ][sem.key]
                              )
                            ),
                            2
                          )}
                        </td>
                      ))}
                      <td className="px-3 py-2.5 text-center font-mono tabular-nums bg-blue-100/70 text-blue-950">
                        {formatNum(
                          avgNums(
                            displayedStudents.map((s) => {
                              const sc = (
                                draftMap[s.id] || createEmptyRecord(selectedClassId, s.id)
                              ).subjects[selectedTarget];
                              return avgNums([sc.s1, sc.s2, sc.s3, sc.s4, sc.s5]);
                            })
                          ),
                          2
                        )}
                      </td>
                    </tr>
                  </tfoot>
                </table>
              </div>
            )}
          </div>
        </div>
      )}

      {/* ==================== SECTION 1B: INPUT NILAI TKA (MAT & BIN) ==================== */}
      {section === 'tka' && (
        <div className="space-y-4">
          {isStudentRole && (
            <div className="bg-sky-50 border border-sky-200 rounded-xl px-4 py-3 flex items-center gap-2.5 text-xs text-sky-900">
              <Lock className="w-4 h-4 text-sky-600 shrink-0" />
              <span>
                <strong>Hak Akses Portal Peserta Didik:</strong> Tombol pengelolaan{' '}
                <strong>Daftar Mata Pelajaran TKA (Mandiri)</strong> dikunci, sedangkan kolom{' '}
                <strong>Input Nilai TKA</strong> dan tombol <strong>Simpan Nilai</strong> tetap aktif untuk diisi.
              </span>
            </div>
          )}

          {/* TKA Subjects Management Toolbar */}
          <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div>
                <div className="flex flex-wrap items-center gap-2">
                  <h3 className="text-sm font-bold text-slate-900">
                    Daftar Mata Pelajaran TKA (Mandiri)
                  </h3>
                  {isStudentRole && (
                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-50 border border-amber-200 text-[10px] font-bold text-amber-800">
                      <Lock size={11} />
                      Terkunci
                    </span>
                  )}
                </div>
                <p className="text-xs text-slate-500 mt-0.5">
                  Mata pelajaran TKA berdiri sendiri dan tidak terhubung ke menu Data Rapor / Mata Pelajaran Sekolah.
                </p>
              </div>
              <button
                type="button"
                onClick={handleOpenAddSubject}
                disabled={isStudentRole}
                title={isStudentRole ? 'Dikunci untuk Portal Peserta Didik' : 'Tambah Mata Pelajaran TKA'}
                className={`inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold shadow-xs transition whitespace-nowrap ${
                  isStudentRole
                    ? 'bg-slate-100 text-slate-400 border border-slate-200 cursor-not-allowed opacity-80'
                    : 'bg-sky-600 text-white hover:bg-sky-700 cursor-pointer'
                }`}
              >
                {isStudentRole ? <Lock size={14} /> : <Plus size={14} />}
                Tambah Mata Pelajaran TKA
              </button>
            </div>

            <div className="mt-3.5 flex flex-wrap items-center gap-2 pt-3 border-t border-slate-100">
              {customSubjects.map((sub, index) => (
                <div
                  key={sub.id}
                  className="inline-flex items-center gap-2 rounded-xl border border-sky-200 bg-sky-50/70 px-3 py-1.5 text-xs text-sky-950 font-medium"
                >
                  <span className="font-mono font-bold bg-sky-200/80 px-1.5 py-0.5 rounded text-[10px]">
                    {sub.code || `MAPEL ${index + 1}`}
                  </span>
                  <span>{sub.name}</span>
                  <div className="flex items-center gap-1 ml-1 pl-2 border-l border-sky-200">
                    <button
                      type="button"
                      onClick={() => handleOpenEditSubject(sub)}
                      disabled={isStudentRole}
                      title={isStudentRole ? 'Dikunci untuk Portal Peserta Didik' : 'Edit Mata Pelajaran'}
                      className={`p-1 rounded transition ${
                        isStudentRole
                          ? 'text-slate-400 cursor-not-allowed opacity-55'
                          : 'hover:bg-sky-200/60 text-sky-700 cursor-pointer'
                      }`}
                    >
                      <Pencil size={12} />
                    </button>
                    <button
                      type="button"
                      onClick={() => handleRequestDeleteSubject(sub)}
                      disabled={isStudentRole}
                      title={isStudentRole ? 'Dikunci untuk Portal Peserta Didik' : 'Hapus Mata Pelajaran'}
                      className={`p-1 rounded transition ${
                        isStudentRole
                          ? 'text-slate-400 cursor-not-allowed opacity-55'
                          : 'hover:bg-rose-200/70 text-rose-700 cursor-pointer'
                      }`}
                    >
                      <Trash2 size={12} />
                    </button>
                  </div>
                </div>
              ))}
            </div>
          </div>

          {/* TKA Scores Input Table */}
          <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div className="px-5 py-3.5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2 bg-slate-50/70">
              <div className="flex items-center gap-2">
                <Award size={16} className="text-sky-600" />
                <h3 className="text-sm font-bold text-slate-900">
                  Input Nilai TKA — Kelas {selectedClass?.name || '-'} ({classStudents.length} siswa)
                </h3>
              </div>
              <span className="text-[11px] text-slate-500">
                Rentang nilai 0 – 100 (kosongkan jika belum ada nilai)
              </span>
            </div>

            {displayedStudents.length === 0 ? (
              <div className="p-10 text-center text-sm text-slate-500">
                Tidak ada siswa aktif yang sesuai filter pada kelas ini.
              </div>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-xs border-collapse">
                  <thead>
                    <tr className="bg-slate-100/90 text-slate-700 border-b border-slate-200">
                      <th className="px-3 py-3 text-center font-semibold w-12">No</th>
                      <th className="px-3 py-3 text-left font-semibold w-28">NIS</th>
                      <th className="px-3 py-3 text-left font-semibold w-28">NISN</th>
                      <th className="px-3 py-3 text-left font-semibold min-w-[220px]">Nama Siswa</th>
                      {customSubjects.map((sub, sidx) => (
                        <th
                          key={sub.id}
                          className={`px-3 py-3 text-center font-semibold w-36 ${
                            sidx % 2 === 0
                              ? 'bg-sky-50 text-sky-900'
                              : 'bg-emerald-50 text-emerald-900'
                          }`}
                        >
                          <div>{sub.name}</div>
                          <div className="text-[10px] opacity-75 font-mono">({sub.code})</div>
                        </th>
                      ))}
                      <th className="px-3 py-3 text-center font-semibold bg-indigo-50 text-indigo-900 w-32">
                        Rata² TKA
                      </th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {displayedStudents.map((stu, idx) => {
                      const rec = draftMap[stu.id] || createEmptyRecord(selectedClassId, stu.id);
                      const customScores = rec.customScores || {};
                      const studentScores = customSubjects.map((sub) => customScores[sub.id] ?? null);
                      const tkaAvg = avgNums(studentScores);
                      const isDirty = dirtyStudentIds.has(stu.id);
                      return (
                        <tr
                          key={stu.id}
                          className={`hover:bg-blue-50/30 transition ${isDirty ? 'bg-amber-50/30' : ''}`}
                        >
                          <td className="px-3 py-2.5 text-center font-mono text-slate-500">{idx + 1}</td>
                          <td className="px-3 py-2.5 font-mono text-slate-600">{stu.nis}</td>
                          <td className="px-3 py-2.5 font-mono text-slate-600">{stu.nisn || '—'}</td>
                          <td className="px-3 py-2.5 font-semibold text-slate-800">{stu.name}</td>
                          {customSubjects.map((sub) => (
                            <td key={sub.id} className="px-3 py-2 text-center bg-slate-50/20">
                              <input
                                type="number"
                                min={0}
                                max={100}
                                step="0.01"
                                value={customScores[sub.id] ?? ''}
                                onChange={(e) => updateCustomScore(stu.id, sub.id, e.target.value)}
                                placeholder="0–100"
                                className="w-24 text-center font-mono font-semibold rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-slate-900 focus:border-sky-500 focus:outline-none"
                              />
                            </td>
                          ))}
                          <td
                            className={`px-3 py-2.5 text-center font-mono tabular-nums bg-indigo-50/30 ${scoreColorClass(
                              tkaAvg
                            )}`}
                          >
                            {formatNum(tkaAvg, 2)}
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                  <tfoot>
                    <tr className="border-t-2 border-slate-200 bg-slate-50 font-bold text-slate-800">
                      <td colSpan={4} className="px-3 py-2.5 text-right">
                        Rata-rata Kelas
                      </td>
                      {customSubjects.map((sub) => {
                        const colAvg = avgNums(
                          displayedStudents.map((s) => {
                            const rec = draftMap[s.id] || createEmptyRecord(selectedClassId, s.id);
                            return rec.customScores?.[sub.id] ?? null;
                          })
                        );
                        return (
                          <td
                            key={`cls-avg-${sub.id}`}
                            className="px-3 py-2.5 text-center font-mono tabular-nums bg-sky-50/60 text-sky-900"
                          >
                            {formatNum(colAvg, 2)}
                          </td>
                        );
                      })}
                      <td className="px-3 py-2.5 text-center font-mono tabular-nums bg-indigo-100/70 text-indigo-950">
                        {formatNum(
                          avgNums(
                            displayedStudents.map((s) => {
                              const rec = draftMap[s.id] || createEmptyRecord(selectedClassId, s.id);
                              const scores = customSubjects.map((sub) => rec.customScores?.[sub.id] ?? null);
                              return avgNums(scores);
                            })
                          ),
                          2
                        )}
                      </td>
                    </tr>
                  </tfoot>
                </table>
              </div>
            )}
          </div>

          {/* Modal Add / Edit TKA Subject */}
          {!isStudentRole && showSubjectModal && (
            <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
              <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl border border-slate-200">
                <h3 className="text-base font-bold text-slate-900 mb-1">
                  {editingSubject ? 'Edit Mata Pelajaran TKA' : 'Tambah Mata Pelajaran TKA Baru'}
                </h3>
                <p className="text-xs text-slate-500 mb-4">
                  Masukkan kode singkat dan nama mata pelajaran untuk tes kemampuan akademik.
                </p>

                <form onSubmit={handleSaveSubject} className="space-y-4">
                  <div>
                    <label className="block text-xs font-semibold uppercase text-slate-600 mb-1">
                      Kode Mata Pelajaran (mis. MAT, BIN, BIG)
                    </label>
                    <input
                      type="text"
                      required
                      maxLength={10}
                      value={subjectFormCode}
                      onChange={(e) => setSubjectFormCode(e.target.value.toUpperCase())}
                      placeholder="Contoh: MAT"
                      className="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-mono font-bold uppercase text-slate-900 focus:border-sky-500 focus:outline-none"
                    />
                  </div>

                  <div>
                    <label className="block text-xs font-semibold uppercase text-slate-600 mb-1">
                      Nama Mata Pelajaran TKA
                    </label>
                    <input
                      type="text"
                      required
                      value={subjectFormName}
                      onChange={(e) => setSubjectFormName(e.target.value)}
                      placeholder="Contoh: Matematika Lanjutan"
                      className="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs text-slate-900 focus:border-sky-500 focus:outline-none"
                    />
                  </div>

                  <div className="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                    <button
                      type="button"
                      onClick={() => setShowSubjectModal(false)}
                      className="px-4 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition"
                    >
                      Batal
                    </button>
                    <button
                      type="submit"
                      disabled={subjectSaving}
                      className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-semibold bg-sky-600 text-white hover:bg-sky-700 transition disabled:opacity-50"
                    >
                      {subjectSaving && <RefreshCw size={14} className="animate-spin" />}
                      Simpan
                    </button>
                  </div>
                </form>
              </div>
            </div>
          )}

          {/* Modal Confirm Delete TKA Subject */}
          {!isStudentRole && deleteConfirmSubject && (
            <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
              <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl border border-slate-200">
                <h3 className="text-base font-bold text-slate-900 mb-1.5">
                  Hapus Mata Pelajaran TKA?
                </h3>
                <p className="text-xs text-slate-600 leading-relaxed mb-5">
                  Mata pelajaran{' '}
                  <span className="font-semibold text-slate-900">
                    {deleteConfirmSubject.name} ({deleteConfirmSubject.code})
                  </span>{' '}
                  akan dihapus dari daftar. Nilai siswa untuk mata pelajaran ini juga akan dihapus.
                </p>
                <div className="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                  <button
                    type="button"
                    disabled={subjectDeleting}
                    onClick={() => setDeleteConfirmSubject(null)}
                    className="px-4 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition disabled:opacity-50 cursor-pointer"
                  >
                    Batal
                  </button>
                  <button
                    type="button"
                    disabled={subjectDeleting}
                    onClick={handleConfirmDeleteSubject}
                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-semibold bg-rose-600 text-white hover:bg-rose-700 transition disabled:opacity-50 cursor-pointer"
                  >
                    {subjectDeleting ? (
                      <RefreshCw size={14} className="animate-spin" />
                    ) : (
                      <Trash2 size={14} />
                    )}
                    Ya, Hapus
                  </button>
                </div>
              </div>
            </div>
          )}
        </div>
      )}

      {/* ==================== SECTION 2: REKAP NILAI ==================== */}
      {section === 'rekap' && (
        <div className="space-y-4">
          {/* KPI Summary Cards */}
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
            <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4">
              <div className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                Peserta Didik Terdata
              </div>
              <div className="mt-1.5 flex items-baseline justify-between">
                <span className="text-2xl font-bold font-mono tabular-nums text-slate-900">
                  {rekapData.rows.length}
                </span>
                <span className="text-xs text-slate-500">
                  {rekapData.filledStudentsCount} terisi nilai
                </span>
              </div>
            </div>

            <div className="bg-white rounded-2xl border border-blue-200/80 shadow-xs p-4">
              <div className="text-[11px] font-semibold uppercase tracking-wide text-blue-700">
                Rata-rata Rapor (Sem 1–5)
              </div>
              <div className="mt-1.5 flex items-baseline justify-between">
                <span className="text-2xl font-bold font-mono tabular-nums text-blue-900">
                  {formatNum(rekapData.classRaporAvg, 2)}
                </span>
                <span className="text-xs text-slate-500">
                  {activeTkaSubjects.length} Mapel utama{isPakActiveForCurrentClass ? ' (+PAK)' : ''}
                </span>
              </div>
            </div>

            <div className="bg-white rounded-2xl border border-indigo-200/80 shadow-xs p-4">
              <div className="text-[11px] font-semibold uppercase tracking-wide text-indigo-700">
                Rata-rata TKA MAT
              </div>
              <div className="mt-1.5 flex items-baseline justify-between">
                <span className="text-2xl font-bold font-mono tabular-nums text-indigo-900">
                  {formatNum(rekapData.classTkaMatAvg, 2)}
                </span>
                <span className="text-xs font-mono text-slate-500">
                  Min {formatNum(rekapData.classTkaMatMin, 0)} · Maks{' '}
                  {formatNum(rekapData.classTkaMatMax, 0)}
                </span>
              </div>
            </div>

            <div className="bg-white rounded-2xl border border-emerald-200/80 shadow-xs p-4">
              <div className="text-[11px] font-semibold uppercase tracking-wide text-emerald-700">
                Rata-rata TKA BIN
              </div>
              <div className="mt-1.5 flex items-baseline justify-between">
                <span className="text-2xl font-bold font-mono tabular-nums text-emerald-900">
                  {formatNum(rekapData.classTkaBinAvg, 2)}
                </span>
                <span className="text-xs font-mono text-slate-500">
                  Min {formatNum(rekapData.classTkaBinMin, 0)} · Maks{' '}
                  {formatNum(rekapData.classTkaBinMax, 0)}
                </span>
              </div>
            </div>
          </div>

          {/* Rekap Table Card */}
          <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div className="px-5 py-3.5 border-b border-slate-100 flex flex-col gap-3 bg-slate-50/70">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-2">
                  <Table2 size={16} className="text-blue-600 shrink-0" />
                  <h3 className="text-sm font-bold text-slate-900">
                    Tabel Rekap Nilai — Semester 1–5 ({activeTkaSubjects.length} Mapel) &amp; TKA (MAT &amp; BIN)
                  </h3>
                  {isPakActiveForCurrentClass && (
                    <span className="px-2 py-0.5 rounded-md bg-cyan-50 border border-cyan-200 text-[11px] font-semibold text-cyan-800">
                      Khusus Kelas {selectedClass?.name}: Termasuk PAK
                    </span>
                  )}
                </div>
                {rekapData.rows.length > 0 && (
                  <div className="flex items-center gap-1.5 text-[11px] text-slate-500">
                    <span className="hidden sm:inline">Seret tabel atau klik panah untuk menggeser:</span>
                    <button
                      type="button"
                      onClick={() => scrollRekapBy(-360)}
                      title="Geser tabel ke kiri"
                      className="inline-flex items-center gap-0.5 rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100 transition cursor-pointer"
                    >
                      <ChevronLeft size={14} />
                      <span className="hidden md:inline">Kiri</span>
                    </button>
                    <button
                      type="button"
                      onClick={() => scrollRekapBy(360)}
                      title="Geser tabel ke kanan"
                      className="inline-flex items-center gap-0.5 rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100 transition cursor-pointer"
                    >
                      <span className="hidden md:inline">Kanan</span>
                      <ChevronRight size={14} />
                    </button>
                  </div>
                )}
              </div>

              <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="inline-flex rounded-xl bg-slate-200/70 p-1">
                  <button
                    type="button"
                    onClick={() => setRekapMode('detail')}
                    className={`px-3 py-1.5 rounded-lg text-xs font-semibold transition whitespace-nowrap ${
                      rekapMode === 'detail'
                        ? 'bg-white text-blue-700 shadow-xs'
                        : 'text-slate-600 hover:text-slate-900'
                    }`}
                  >
                    Lengkap Sem 1–5 + TKA
                  </button>
                  <button
                    type="button"
                    onClick={() => setRekapMode('summary')}
                    className={`px-3 py-1.5 rounded-lg text-xs font-semibold transition whitespace-nowrap ${
                      rekapMode === 'summary'
                        ? 'bg-white text-blue-700 shadow-xs'
                        : 'text-slate-600 hover:text-slate-900'
                    }`}
                  >
                    Ringkasan Mapel + TKA
                  </button>
                </div>

                {/* Editable Percentage Weight Controls */}
                <div className="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs">
                  <span className="font-semibold text-slate-600">Bobot Nilai Akhir:</span>
                  <label className="inline-flex items-center gap-1.5 text-slate-700">
                    <span>Rapor</span>
                    <input
                      type="number"
                      min={0}
                      max={100}
                      step="1"
                      disabled={isStudentRole}
                      value={raporWeight}
                      onChange={(e) => handleWeightChange('rapor', e.target.value)}
                      className="w-14 rounded-lg border border-blue-200 bg-blue-50/50 px-1.5 py-0.5 text-center font-mono font-bold text-blue-900 focus:border-blue-500 focus:bg-white focus:outline-none disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed"
                    />
                    <span className="font-semibold text-slate-500">%</span>
                  </label>
                  <span className="text-slate-300">+</span>
                  <label className="inline-flex items-center gap-1.5 text-slate-700">
                    <span>TKA</span>
                    <input
                      type="number"
                      min={0}
                      max={100}
                      step="1"
                      disabled={isStudentRole}
                      value={tkaWeight}
                      onChange={(e) => handleWeightChange('tka', e.target.value)}
                      className="w-14 rounded-lg border border-indigo-200 bg-indigo-50/50 px-1.5 py-0.5 text-center font-mono font-bold text-indigo-900 focus:border-indigo-500 focus:bg-white focus:outline-none disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed"
                    />
                    <span className="font-semibold text-slate-500">%</span>
                  </label>
                  <span
                    className={`font-mono text-[11px] font-bold px-2 py-0.5 rounded-md ${
                      Math.round((raporWeight + tkaWeight) * 100) / 100 === 100
                        ? 'bg-emerald-50 text-emerald-700'
                        : 'bg-amber-50 text-amber-700'
                    }`}
                  >
                    = {Math.round((raporWeight + tkaWeight) * 100) / 100}%
                  </span>
                  {!isStudentRole && (raporWeight !== 60 || tkaWeight !== 40) && (
                    <button
                      type="button"
                      onClick={() => {
                        setRaporWeight(60);
                        setTkaWeight(40);
                      }}
                      className="text-[11px] font-semibold text-blue-600 hover:text-blue-800 underline cursor-pointer"
                    >
                      Reset 60/40
                    </button>
                  )}
                </div>
              </div>
            </div>

            {rekapData.rows.length === 0 ? (
              <div className="p-10 text-center text-sm text-slate-500">
                Belum ada data siswa pada kelas terpilih.
              </div>
            ) : rekapMode === 'detail' ? (
              <div
                ref={rekapScrollRef}
                onMouseDown={handleRekapMouseDown}
                className={`overflow-x-auto ${
                  isDraggingRekap ? 'cursor-grabbing select-none' : 'cursor-grab'
                }`}
              >
                <table className="w-full text-[11px] border-collapse">
                  <thead>
                    <tr className="border-b border-slate-200 bg-slate-100 text-slate-800">
                      <th
                        rowSpan={2}
                        className="bg-slate-100 px-2.5 py-2.5 text-center font-bold border-r border-slate-200 min-w-[40px]"
                      >
                        No
                      </th>
                      <th
                        rowSpan={2}
                        className="bg-slate-100 px-2.5 py-2.5 text-left font-bold border-r border-slate-200 min-w-[84px] whitespace-nowrap"
                      >
                        NIS
                      </th>
                      <th
                        rowSpan={2}
                        className="bg-slate-100 px-2.5 py-2.5 text-left font-bold border-r border-slate-200 min-w-[104px] whitespace-nowrap"
                      >
                        NISN
                      </th>
                      <th
                        rowSpan={2}
                        className="bg-slate-100 px-3 py-2.5 text-left font-bold border-r border-slate-300 min-w-[180px]"
                      >
                        Nama Siswa
                      </th>
                      {activeTkaSubjects.map((sub) => (
                        <th
                          key={sub.key}
                          colSpan={6}
                          className={`px-2 py-2 text-center font-bold border-r border-slate-200 whitespace-nowrap ${sub.headerBg} ${sub.headerText}`}
                        >
                          {sub.label}
                        </th>
                      ))}
                      <th
                        colSpan={3}
                        className="px-2 py-2 text-center font-bold border-r border-indigo-200 bg-indigo-100 text-indigo-950 whitespace-nowrap"
                      >
                        TKA
                      </th>
                      <th
                        rowSpan={2}
                        className="px-2.5 py-2 text-center font-bold border-r border-slate-200 bg-blue-50 text-blue-950 whitespace-nowrap"
                      >
                        Rata²
                        <br />
                        Rapor
                      </th>
                      <th
                        colSpan={2}
                        className="px-2 py-2 text-center font-bold border-r border-slate-300 bg-amber-100/80 text-amber-950 whitespace-nowrap"
                      >
                        Persentase Nilai Akhir
                      </th>
                      <th
                        rowSpan={2}
                        className="px-2.5 py-2 text-center font-bold border-r border-slate-200 bg-slate-800 text-white whitespace-nowrap"
                      >
                        Nilai
                        <br />
                        Akhir
                      </th>
                      <th
                        rowSpan={2}
                        className="px-2.5 py-2 text-center font-bold bg-slate-800 text-white whitespace-nowrap"
                      >
                        Rank
                      </th>
                    </tr>
                    <tr className="border-b border-slate-300 text-slate-700">
                      {activeTkaSubjects.map((sub) => (
                        <Fragment key={`hdr-${sub.key}`}>
                          {SEMESTER_FIELDS.map((sem) => (
                            <th
                              key={`${sub.key}-${sem.key}`}
                              className={`px-1.5 py-1.5 text-center font-semibold border-r border-slate-200 min-w-[36px] ${sub.subHeaderBg}`}
                            >
                              {sem.label}
                            </th>
                          ))}
                          <th
                            key={`${sub.key}-avg`}
                            className={`px-2 py-1.5 text-center font-bold border-r border-slate-300 min-w-[44px] ${sub.headerBg} ${sub.headerText}`}
                          >
                            Rata²
                          </th>
                        </Fragment>
                      ))}
                      <th className="px-2 py-1.5 text-center font-bold border-r border-indigo-200 bg-indigo-50 text-indigo-900 min-w-[48px]">
                        MAT
                      </th>
                      <th className="px-2 py-1.5 text-center font-bold border-r border-indigo-200 bg-indigo-50 text-indigo-900 min-w-[48px]">
                        BIN
                      </th>
                      <th className="px-2 py-1.5 text-center font-bold border-r border-slate-300 bg-indigo-100/80 text-indigo-950 min-w-[50px]">
                        Rata²
                      </th>
                      <th className="px-2 py-1.5 text-center font-bold border-r border-amber-200 bg-amber-50 text-amber-950 min-w-[68px] whitespace-nowrap">
                        Rapor ({raporWeight}%)
                      </th>
                      <th className="px-2 py-1.5 text-center font-bold border-r border-slate-300 bg-amber-50 text-amber-950 min-w-[68px] whitespace-nowrap">
                        TKA ({tkaWeight}%)
                      </th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {rekapData.rows.map((row, idx) => (
                      <tr key={row.student.id} className="hover:bg-blue-50/35 transition group">
                        <td className="px-2.5 py-2 text-center font-mono text-slate-500 border-r border-slate-200">
                          {idx + 1}
                        </td>
                        <td className="px-2.5 py-2 font-mono text-slate-600 border-r border-slate-200 whitespace-nowrap">
                          {row.student.nis}
                        </td>
                        <td className="px-2.5 py-2 font-mono text-slate-600 border-r border-slate-200 whitespace-nowrap">
                          {row.student.nisn || '—'}
                        </td>
                        <td className="px-3 py-2 font-semibold text-slate-800 border-r border-slate-300 whitespace-nowrap">
                          {row.student.name}
                        </td>
                        {activeTkaSubjects.map((sub) => {
                          const sc = row.record.subjects[sub.key];
                          const avgVal = row.subjectAvgs[sub.key];
                          return (
                            <Fragment key={`${row.student.id}-${sub.key}`}>
                              {SEMESTER_FIELDS.map((sem) => (
                                <td
                                  key={`${row.student.id}-${sub.key}-${sem.key}`}
                                  className={`px-1.5 py-2 text-center font-mono tabular-nums border-r border-slate-100 ${scoreColorClass(
                                    sc[sem.key]
                                  )}`}
                                >
                                  {formatNum(sc[sem.key], 0)}
                                </td>
                              ))}
                              <td
                                key={`${row.student.id}-${sub.key}-avg`}
                                className={`px-2 py-2 text-center font-mono tabular-nums font-bold border-r border-slate-200 ${sub.subHeaderBg} ${scoreColorClass(
                                  avgVal
                                )}`}
                              >
                                {formatNum(avgVal, 1)}
                              </td>
                            </Fragment>
                          );
                        })}
                        <td
                          className={`px-2 py-2 text-center font-mono tabular-nums font-bold border-r border-indigo-100 bg-indigo-50/40 ${scoreColorClass(
                            row.record.tkaMat
                          )}`}
                        >
                          {formatNum(row.record.tkaMat, 1)}
                        </td>
                        <td
                          className={`px-2 py-2 text-center font-mono tabular-nums font-bold border-r border-indigo-100 bg-indigo-50/40 ${scoreColorClass(
                            row.record.tkaBin
                          )}`}
                        >
                          {formatNum(row.record.tkaBin, 1)}
                        </td>
                        <td
                          className={`px-2 py-2 text-center font-mono tabular-nums font-bold border-r border-slate-200 bg-indigo-50/70 ${scoreColorClass(
                            row.tkaAvg
                          )}`}
                        >
                          {formatNum(row.tkaAvg, 1)}
                        </td>
                        <td className="px-2.5 py-2 text-center font-mono tabular-nums font-bold border-r border-slate-200 bg-blue-50/40 text-blue-900">
                          {formatNum(row.raporAvg, 2)}
                        </td>
                        <td className="px-2.5 py-2 text-center font-mono tabular-nums font-semibold border-r border-amber-100 bg-amber-50/40 text-amber-950">
                          {formatNum(row.raporWeighted, 2)}
                        </td>
                        <td className="px-2.5 py-2 text-center font-mono tabular-nums font-semibold border-r border-slate-200 bg-amber-50/40 text-amber-950">
                          {formatNum(row.tkaWeighted, 2)}
                        </td>
                        <td className="px-2.5 py-2 text-center font-mono tabular-nums font-bold border-r border-slate-200 bg-slate-50 text-slate-900">
                          {formatNum(row.finalAvg, 2)}
                        </td>
                        <td className="px-2.5 py-2 text-center font-mono font-bold text-slate-800">
                          {row.rank ? row.rank : '—'}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                  <tfoot>
                    <tr className="border-t-2 border-slate-300 bg-slate-100 font-bold text-slate-900">
                      <td
                        colSpan={4}
                        className="bg-slate-100 px-3 py-2.5 text-right border-r border-slate-300"
                      >
                        Rata-rata Kelas
                      </td>
                      {activeTkaSubjects.map((sub) => (
                        <Fragment key={`ftr-${sub.key}`}>
                          {SEMESTER_FIELDS.map((sem) => (
                            <td
                              key={`avg-${sub.key}-${sem.key}`}
                              className="px-1.5 py-2.5 text-center font-mono tabular-nums border-r border-slate-200"
                            >
                              {formatNum(rekapData.colSemesterAvgs[sub.key][sem.key], 1)}
                            </td>
                          ))}
                          <td
                            key={`avg-${sub.key}-total`}
                            className={`px-2 py-2.5 text-center font-mono tabular-nums border-r border-slate-300 ${sub.headerBg}`}
                          >
                            {formatNum(rekapData.colSubjectAvgs[sub.key], 1)}
                          </td>
                        </Fragment>
                      ))}
                      <td className="px-2 py-2.5 text-center font-mono tabular-nums border-r border-indigo-200 bg-indigo-100/70">
                        {formatNum(rekapData.classTkaMatAvg, 1)}
                      </td>
                      <td className="px-2 py-2.5 text-center font-mono tabular-nums border-r border-indigo-200 bg-indigo-100/70">
                        {formatNum(rekapData.classTkaBinAvg, 1)}
                      </td>
                      <td className="px-2 py-2.5 text-center font-mono tabular-nums border-r border-slate-300 bg-indigo-100">
                        {formatNum(rekapData.classTkaAvg, 1)}
                      </td>
                      <td className="px-2.5 py-2.5 text-center font-mono tabular-nums border-r border-slate-200 bg-blue-100/70 text-blue-950">
                        {formatNum(rekapData.classRaporAvg, 2)}
                      </td>
                      <td className="px-2.5 py-2.5 text-center font-mono tabular-nums border-r border-amber-200 bg-amber-100/70 text-amber-950">
                        {formatNum(rekapData.classRaporWeightedAvg, 2)}
                      </td>
                      <td className="px-2.5 py-2.5 text-center font-mono tabular-nums border-r border-slate-300 bg-amber-100/70 text-amber-950">
                        {formatNum(rekapData.classTkaWeightedAvg, 2)}
                      </td>
                      <td className="px-2.5 py-2.5 text-center font-mono tabular-nums border-r border-slate-200">
                        {formatNum(rekapData.classFinalAvg, 2)}
                      </td>
                      <td className="px-2.5 py-2.5 text-center">—</td>
                    </tr>
                  </tfoot>
                </table>
              </div>
            ) : (
              /* SUMMARY COMPACT VIEW */
              <div
                ref={rekapScrollRef}
                onMouseDown={handleRekapMouseDown}
                className={`overflow-x-auto ${
                  isDraggingRekap ? 'cursor-grabbing select-none' : 'cursor-grab'
                }`}
              >
                <table className="w-full text-xs border-collapse">
                  <thead>
                    <tr className="border-b border-slate-200 bg-slate-100 text-slate-800">
                      <th rowSpan={2} className="px-3 py-2.5 text-center font-bold border-r border-slate-200 w-10">
                        No
                      </th>
                      <th rowSpan={2} className="px-3 py-2.5 text-left font-bold border-r border-slate-200 w-24 whitespace-nowrap">
                        NIS
                      </th>
                      <th rowSpan={2} className="px-3 py-2.5 text-left font-bold border-r border-slate-200 w-28 whitespace-nowrap">
                        NISN
                      </th>
                      <th rowSpan={2} className="px-3 py-2.5 text-left font-bold border-r border-slate-300 min-w-[190px]">
                        Nama Siswa
                      </th>
                      <th colSpan={activeTkaSubjects.length} className="px-3 py-2 text-center font-bold border-r border-slate-300 bg-blue-50 text-blue-950">
                        Rata-rata Nilai Semester 1–5 ({activeTkaSubjects.length} Mata Pelajaran)
                      </th>
                      <th rowSpan={2} className="px-2.5 py-2 text-center font-bold border-r border-slate-300 bg-blue-100/70 text-blue-950">
                        Rata²<br />Rapor
                      </th>
                      <th colSpan={3} className="px-2.5 py-2 text-center font-bold border-r border-slate-300 bg-indigo-100 text-indigo-950">
                        Nilai TKA
                      </th>
                      <th colSpan={2} className="px-2.5 py-2 text-center font-bold border-r border-slate-300 bg-amber-100/80 text-amber-950">
                        Persentase Nilai Akhir
                      </th>
                      <th rowSpan={2} className="px-2.5 py-2 text-center font-bold border-r border-slate-200 bg-slate-800 text-white">
                        Nilai<br />Akhir
                      </th>
                      <th rowSpan={2} className="px-2.5 py-2 text-center font-bold bg-slate-800 text-white">
                        Rank
                      </th>
                    </tr>
                    <tr className="border-b border-slate-300 text-slate-700 bg-slate-50">
                      {activeTkaSubjects.map((sub) => (
                        <th
                          key={sub.key}
                          className={`px-2.5 py-2 text-center font-semibold border-r border-slate-200 ${sub.subHeaderBg}`}
                          title={sub.label}
                        >
                          {sub.shortLabel}
                        </th>
                      ))}
                      <th className="px-2.5 py-2 text-center font-bold border-r border-indigo-200 bg-indigo-50 text-indigo-900">
                        MAT
                      </th>
                      <th className="px-2.5 py-2 text-center font-bold border-r border-indigo-200 bg-indigo-50 text-indigo-900">
                        BIN
                      </th>
                      <th className="px-2.5 py-2 text-center font-bold border-r border-slate-300 bg-indigo-100/80 text-indigo-950">
                        Rata² TKA
                      </th>
                      <th className="px-2.5 py-2 text-center font-bold border-r border-amber-200 bg-amber-50 text-amber-950 whitespace-nowrap">
                        Rapor ({raporWeight}%)
                      </th>
                      <th className="px-2.5 py-2 text-center font-bold border-r border-slate-300 bg-amber-50 text-amber-950 whitespace-nowrap">
                        TKA ({tkaWeight}%)
                      </th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {rekapData.rows.map((row, idx) => (
                      <tr key={row.student.id} className="hover:bg-blue-50/35 transition">
                        <td className="px-3 py-2.5 text-center font-mono text-slate-500 border-r border-slate-100">
                          {idx + 1}
                        </td>
                        <td className="px-3 py-2.5 font-mono text-slate-600 border-r border-slate-100 whitespace-nowrap">
                          {row.student.nis}
                        </td>
                        <td className="px-3 py-2.5 font-mono text-slate-600 border-r border-slate-100 whitespace-nowrap">
                          {row.student.nisn || '—'}
                        </td>
                        <td className="px-3 py-2.5 font-semibold text-slate-800 border-r border-slate-200 whitespace-nowrap">
                          {row.student.name}
                        </td>
                        {activeTkaSubjects.map((sub) => (
                          <td
                            key={sub.key}
                            className={`px-2.5 py-2.5 text-center font-mono tabular-nums border-r border-slate-100 ${scoreColorClass(
                              row.subjectAvgs[sub.key]
                            )}`}
                          >
                            {formatNum(row.subjectAvgs[sub.key], 1)}
                          </td>
                        ))}
                        <td className="px-2.5 py-2.5 text-center font-mono tabular-nums font-bold border-r border-slate-200 bg-blue-50/40 text-blue-900">
                          {formatNum(row.raporAvg, 2)}
                        </td>
                        <td
                          className={`px-2.5 py-2.5 text-center font-mono tabular-nums font-bold border-r border-indigo-100 bg-indigo-50/30 ${scoreColorClass(
                            row.record.tkaMat
                          )}`}
                        >
                          {formatNum(row.record.tkaMat, 1)}
                        </td>
                        <td
                          className={`px-2.5 py-2.5 text-center font-mono tabular-nums font-bold border-r border-indigo-100 bg-indigo-50/30 ${scoreColorClass(
                            row.record.tkaBin
                          )}`}
                        >
                          {formatNum(row.record.tkaBin, 1)}
                        </td>
                        <td className="px-2.5 py-2.5 text-center font-mono tabular-nums font-bold border-r border-slate-200 bg-indigo-50/60 text-indigo-950">
                          {formatNum(row.tkaAvg, 2)}
                        </td>
                        <td className="px-2.5 py-2.5 text-center font-mono tabular-nums font-semibold border-r border-amber-100 bg-amber-50/40 text-amber-950">
                          {formatNum(row.raporWeighted, 2)}
                        </td>
                        <td className="px-2.5 py-2.5 text-center font-mono tabular-nums font-semibold border-r border-slate-200 bg-amber-50/40 text-amber-950">
                          {formatNum(row.tkaWeighted, 2)}
                        </td>
                        <td className="px-2.5 py-2.5 text-center font-mono tabular-nums font-bold border-r border-slate-200 text-slate-900">
                          {formatNum(row.finalAvg, 2)}
                        </td>
                        <td className="px-2.5 py-2.5 text-center font-mono font-bold text-slate-800">
                          {row.rank ? row.rank : '—'}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                  <tfoot>
                    <tr className="border-t-2 border-slate-300 bg-slate-100 font-bold text-slate-900">
                      <td colSpan={4} className="px-3 py-2.5 text-right border-r border-slate-300">
                        Rata-rata Kelas
                      </td>
                      {activeTkaSubjects.map((sub) => (
                        <td
                          key={`sum-avg-${sub.key}`}
                          className="px-2.5 py-2.5 text-center font-mono tabular-nums border-r border-slate-200"
                        >
                          {formatNum(rekapData.colSubjectAvgs[sub.key], 1)}
                        </td>
                      ))}
                      <td className="px-2.5 py-2.5 text-center font-mono tabular-nums border-r border-slate-300 bg-blue-100/70 text-blue-950">
                        {formatNum(rekapData.classRaporAvg, 2)}
                      </td>
                      <td className="px-2.5 py-2.5 text-center font-mono tabular-nums border-r border-indigo-200 bg-indigo-100/70">
                        {formatNum(rekapData.classTkaMatAvg, 1)}
                      </td>
                      <td className="px-2.5 py-2.5 text-center font-mono tabular-nums border-r border-indigo-200 bg-indigo-100/70">
                        {formatNum(rekapData.classTkaBinAvg, 1)}
                      </td>
                      <td className="px-2.5 py-2.5 text-center font-mono tabular-nums border-r border-slate-300 bg-indigo-100">
                        {formatNum(rekapData.classTkaAvg, 2)}
                      </td>
                      <td className="px-2.5 py-2.5 text-center font-mono tabular-nums border-r border-amber-200 bg-amber-100/70 text-amber-950">
                        {formatNum(rekapData.classRaporWeightedAvg, 2)}
                      </td>
                      <td className="px-2.5 py-2.5 text-center font-mono tabular-nums border-r border-slate-300 bg-amber-100/70 text-amber-950">
                        {formatNum(rekapData.classTkaWeightedAvg, 2)}
                      </td>
                      <td className="px-2.5 py-2.5 text-center font-mono tabular-nums border-r border-slate-200">
                        {formatNum(rekapData.classFinalAvg, 2)}
                      </td>
                      <td className="px-2.5 py-2.5 text-center">—</td>
                    </tr>
                  </tfoot>
                </table>
              </div>
            )}
          </div>
        </div>
      )}

      {/* ==================== SECTION 3: PERINGKAT GLOBAL ==================== */}
      {section === 'peringkat' && (
        <div className="space-y-5">
          {/* KPI Global Cards */}
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
            <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4">
              <div className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                Total Peserta Didik
              </div>
              <div className="mt-1.5 flex items-baseline justify-between">
                <span className="text-2xl font-bold font-mono tabular-nums text-slate-900">
                  {globalRankingData.rows.length}
                </span>
                <span className="text-xs text-slate-500">
                  {(!effectiveGradeLevel || effectiveGradeLevel === 'ALL') ? 'Lintas Kelas' : `Tingkat ${effectiveGradeLevel}`}
                </span>
              </div>
            </div>

            <div className="bg-white rounded-2xl border border-amber-200/80 shadow-xs p-4">
              <div className="text-[11px] font-semibold uppercase tracking-wide text-amber-700">
                Nilai Akhir Tertinggi
              </div>
              <div className="mt-1.5 flex items-baseline justify-between gap-2">
                <span className="text-2xl font-bold font-mono tabular-nums text-amber-900">
                  {formatNum(globalRankingData.highestRow?.finalAvg, 2)}
                </span>
                <span className="text-xs text-slate-600 truncate">
                  {globalRankingData.highestRow?.student.name || 'Belum ada nilai'}
                </span>
              </div>
            </div>

            <div className="bg-white rounded-2xl border border-blue-200/80 shadow-xs p-4">
              <div className="text-[11px] font-semibold uppercase tracking-wide text-blue-700">
                Rata-rata Rapor Global
              </div>
              <div className="mt-1.5 flex items-baseline justify-between">
                <span className="text-2xl font-bold font-mono tabular-nums text-blue-900">
                  {formatNum(globalRankingData.globalRaporAvg, 2)}
                </span>
                <span className="text-xs text-slate-500">
                  {(() => {
                    const anyPak = globalScopeStudents.some((s) => activePakClassSet.has(s.classId));
                    const allPak =
                      globalScopeStudents.length > 0 &&
                      globalScopeStudents.every((s) => activePakClassSet.has(s.classId));
                    if (allPak) return 'Sem 1–5 (8 Mapel)';
                    if (anyPak) return 'Sem 1–5 (7–8 Mapel)';
                    return 'Sem 1–5 (7 Mapel)';
                  })()}
                </span>
              </div>
            </div>

            <div className="bg-white rounded-2xl border border-indigo-200/80 shadow-xs p-4">
              <div className="text-[11px] font-semibold uppercase tracking-wide text-indigo-700">
                Rata-rata Nilai Akhir Global
              </div>
              <div className="mt-1.5 flex items-baseline justify-between">
                <span className="text-2xl font-bold font-mono tabular-nums text-indigo-900">
                  {formatNum(globalRankingData.globalFinalAvg, 2)}
                </span>
                <span className="text-xs font-mono text-slate-500">
                  TKA {formatNum(globalRankingData.globalTkaAvg, 2)}
                </span>
              </div>
            </div>
          </div>

          {/* Top 3 Global Spotlight */}
          {globalRankingData.topThree.length > 0 && effectiveStudentFilterId === 'ALL' && (
            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              {globalRankingData.topThree.map((item) => {
                const isFirst = item.rank === 1;
                const isSecond = item.rank === 2;
                const cardTone = isFirst
                  ? 'bg-gradient-to-br from-amber-50 via-white to-yellow-50 border-amber-300'
                  : isSecond
                  ? 'bg-gradient-to-br from-slate-50 via-white to-indigo-50/40 border-slate-300'
                  : 'bg-gradient-to-br from-orange-50/70 via-white to-amber-50/40 border-orange-200';
                const badgeTone = isFirst
                  ? 'bg-amber-500 text-white'
                  : isSecond
                  ? 'bg-slate-600 text-white'
                  : 'bg-orange-500 text-white';
                return (
                  <div
                    key={item.student.id}
                    className={`rounded-2xl border p-4 shadow-xs flex items-start justify-between gap-3 ${cardTone}`}
                  >
                    <div className="min-w-0 space-y-1">
                      <div className="flex flex-wrap items-center gap-2">
                        <span
                          className={`inline-flex items-center gap-1 px-2 py-0.5 text-xs font-bold rounded-md font-mono tabular-nums ${badgeTone}`}
                        >
                          {isFirst ? (
                            <Trophy className="w-3.5 h-3.5" />
                          ) : isSecond ? (
                            <Medal className="w-3.5 h-3.5" />
                          ) : (
                            <Award className="w-3.5 h-3.5" />
                          )}
                          Peringkat #{item.rank}
                        </span>
                        <span className="px-2 py-0.5 text-[11px] font-semibold rounded-md bg-white/90 border border-slate-200 text-slate-700">
                          {item.gradeLevel} · {item.className}
                        </span>
                      </div>
                      <div className="text-base font-bold text-slate-900 truncate pt-1">
                        {item.student.name}
                      </div>
                      <div className="text-xs text-slate-500 font-mono">
                        NIS: {item.student.nis} · Rapor {formatNum(item.raporAvg, 2)} · TKA {formatNum(item.tkaAvg, 2)}
                      </div>
                    </div>
                    <div className="text-right shrink-0">
                      <div className="text-[11px] text-slate-500">Nilai Akhir</div>
                      <div className="text-2xl font-extrabold text-slate-900 font-mono tabular-nums">
                        {formatNum(item.finalAvg, 2)}
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
          )}

          {/* Global Ranking Table Card */}
          <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div className="px-5 py-3.5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3 bg-slate-50/70">
              <div className="flex items-center gap-2">
                <Trophy size={16} className="text-amber-600 shrink-0" />
                <div>
                  <h3 className="text-sm font-bold text-slate-900">
                    Tabel Peringkat Global ({(!effectiveGradeLevel || effectiveGradeLevel === 'ALL') ? 'Lintas Kelas' : `Tingkat ${effectiveGradeLevel}`})
                  </h3>
                  <p className="text-[11px] text-slate-500">
                    Data diambil dari Rekap Nilai Semester 1–5 &amp; Nilai TKA lintas seluruh kelas pada tingkat terpilih.
                    {globalRankingData.rows.length > 20 && (
                      <span className="ml-1 text-amber-700 font-medium">
                        (Tampilan dibatasi 1–20 baris, gulir ke bawah untuk melihat {globalRankingData.rows.length} peserta didik)
                      </span>
                    )}
                  </p>
                </div>
              </div>

              {/* Editable Weight Controls */}
              <div className="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs">
                <span className="font-semibold text-slate-600">Bobot Nilai Akhir:</span>
                <label className="inline-flex items-center gap-1.5 text-slate-700">
                  <span>Rapor</span>
                  <input
                    type="number"
                    min={0}
                    max={100}
                    step="1"
                    disabled={isStudentRole}
                    value={raporWeight}
                    onChange={(e) => handleWeightChange('rapor', e.target.value)}
                    className="w-14 rounded-lg border border-blue-200 bg-blue-50/50 px-1.5 py-0.5 text-center font-mono font-bold text-blue-900 focus:border-blue-500 focus:bg-white focus:outline-none disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed"
                  />
                  <span className="font-semibold text-slate-500">%</span>
                </label>
                <span className="text-slate-300">+</span>
                <label className="inline-flex items-center gap-1.5 text-slate-700">
                  <span>TKA</span>
                  <input
                    type="number"
                    min={0}
                    max={100}
                    step="1"
                    disabled={isStudentRole}
                    value={tkaWeight}
                    onChange={(e) => handleWeightChange('tka', e.target.value)}
                    className="w-14 rounded-lg border border-indigo-200 bg-indigo-50/50 px-1.5 py-0.5 text-center font-mono font-bold text-indigo-900 focus:border-indigo-500 focus:bg-white focus:outline-none disabled:bg-slate-100 disabled:text-slate-600 disabled:cursor-not-allowed"
                  />
                  <span className="font-semibold text-slate-500">%</span>
                </label>
                <span
                  className={`font-mono text-[11px] font-bold px-2 py-0.5 rounded-md ${
                    Math.round((raporWeight + tkaWeight) * 100) / 100 === 100
                      ? 'bg-emerald-50 text-emerald-700'
                      : 'bg-amber-50 text-amber-700'
                  }`}
                >
                  = {Math.round((raporWeight + tkaWeight) * 100) / 100}%
                </span>
                {!isStudentRole && (raporWeight !== 60 || tkaWeight !== 40) && (
                  <button
                    type="button"
                    onClick={() => {
                      setRaporWeight(60);
                      setTkaWeight(40);
                    }}
                    className="text-[11px] font-semibold text-blue-600 hover:text-blue-800 underline cursor-pointer"
                  >
                    Reset 60/40
                  </button>
                )}
              </div>
            </div>

            {globalRankingData.rows.length === 0 ? (
              <div className="p-10 text-center text-sm text-slate-500">
                Belum ada data peserta didik aktif pada tingkat kelas terpilih.
              </div>
            ) : (
              <div className="overflow-x-auto overflow-y-auto overscroll-contain portal-online-scroll max-h-[965px] print:max-h-none print:overflow-visible">
                <table className="w-full text-xs border-collapse">
                  <thead className="sticky top-0 z-10 bg-amber-50 shadow-[inset_0_-1px_0_0_#fde68a]">
                    <tr className="bg-amber-50 border-b border-amber-200 text-slate-800">
                      <th className="px-3 py-3 text-center font-bold border-r border-amber-200/70 w-24 whitespace-nowrap bg-amber-50">
                        Peringkat
                      </th>
                      <th className="px-3 py-3 text-left font-bold border-r border-slate-200 w-24 whitespace-nowrap bg-amber-50">
                        NIS
                      </th>
                      <th className="px-3 py-3 text-left font-bold border-r border-slate-200 w-28 whitespace-nowrap bg-amber-50">
                        NISN
                      </th>
                      <th className="px-3 py-3 text-left font-bold border-r border-slate-200 min-w-[200px] whitespace-nowrap bg-amber-50">
                        Nama Peserta Didik
                      </th>
                      <th className="px-3 py-3 text-center font-bold border-r border-slate-200 whitespace-nowrap bg-amber-50">
                        Tingkat
                      </th>
                      <th className="px-3 py-3 text-left font-bold border-r border-slate-300 whitespace-nowrap bg-amber-50">
                        Asal Kelas
                      </th>
                      <th className="px-3 py-3 text-center font-bold border-r border-slate-200 bg-blue-50 text-blue-950 whitespace-nowrap">
                        Rata² Rapor
                      </th>
                      <th className="px-3 py-3 text-center font-bold border-r border-indigo-200 bg-indigo-50 text-indigo-900 whitespace-nowrap">
                        TKA MAT
                      </th>
                      <th className="px-3 py-3 text-center font-bold border-r border-indigo-200 bg-indigo-50 text-indigo-900 whitespace-nowrap">
                        TKA BIN
                      </th>
                      <th className="px-3 py-3 text-center font-bold border-r border-slate-300 bg-indigo-100 text-indigo-950 whitespace-nowrap">
                        Rata² TKA
                      </th>
                      <th className="px-3 py-3 text-center font-bold border-r border-amber-200 bg-amber-50 text-amber-950 whitespace-nowrap">
                        Rapor ({raporWeight}%)
                      </th>
                      <th className="px-3 py-3 text-center font-bold border-r border-slate-300 bg-amber-50 text-amber-950 whitespace-nowrap">
                        TKA ({tkaWeight}%)
                      </th>
                      <th className="px-3 py-3 text-center font-bold bg-slate-800 text-white whitespace-nowrap">
                        Nilai Akhir
                      </th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {globalRankingData.rows.map((row) => {
                      const rankBadgeClass =
                        row.rank === 1
                          ? 'bg-amber-500 text-white border-amber-600'
                          : row.rank === 2
                          ? 'bg-slate-600 text-white border-slate-700'
                          : row.rank === 3
                          ? 'bg-orange-500 text-white border-orange-600'
                          : row.rank !== null
                          ? 'bg-slate-100 text-slate-700 border-slate-200'
                          : 'bg-slate-50 text-slate-400 border-slate-200';
                      return (
                        <tr
                          key={row.student.id}
                          className={`hover:bg-amber-50/30 transition ${
                            row.rank && row.rank <= 3 ? 'bg-amber-50/15' : 'bg-white'
                          }`}
                        >
                          <td className="px-3 py-2.5 text-center border-r border-slate-200">
                            <span
                              className={`inline-flex items-center justify-center min-w-[38px] px-2.5 py-1 text-xs font-bold rounded-md border font-mono tabular-nums ${rankBadgeClass}`}
                            >
                              {row.rank !== null ? `#${row.rank}` : '—'}
                            </span>
                          </td>
                          <td className="px-3 py-2.5 font-mono text-slate-600 border-r border-slate-200 whitespace-nowrap">
                            {row.student.nis}
                          </td>
                          <td className="px-3 py-2.5 font-mono text-slate-600 border-r border-slate-200 whitespace-nowrap">
                            {row.student.nisn || '—'}
                          </td>
                          <td className="px-3 py-2.5 font-semibold text-slate-900 border-r border-slate-200 whitespace-nowrap">
                            {row.student.name}
                          </td>
                          <td className="px-3 py-2.5 text-center text-slate-600 border-r border-slate-200 whitespace-nowrap">
                            {row.gradeLevel}
                          </td>
                          <td className="px-3 py-2.5 text-slate-600 border-r border-slate-300 whitespace-nowrap">
                            {row.className}
                          </td>
                          <td className="px-3 py-2.5 text-center font-mono tabular-nums font-bold border-r border-slate-200 bg-blue-50/30 text-blue-900">
                            {formatNum(row.raporAvg, 2)}
                          </td>
                          <td
                            className={`px-3 py-2.5 text-center font-mono tabular-nums font-bold border-r border-indigo-100 bg-indigo-50/30 ${scoreColorClass(
                              row.tkaMat
                            )}`}
                          >
                            {formatNum(row.tkaMat, 1)}
                          </td>
                          <td
                            className={`px-3 py-2.5 text-center font-mono tabular-nums font-bold border-r border-indigo-100 bg-indigo-50/30 ${scoreColorClass(
                              row.tkaBin
                            )}`}
                          >
                            {formatNum(row.tkaBin, 1)}
                          </td>
                          <td className="px-3 py-2.5 text-center font-mono tabular-nums font-bold border-r border-slate-300 bg-indigo-50/60 text-indigo-950">
                            {formatNum(row.tkaAvg, 2)}
                          </td>
                          <td className="px-3 py-2.5 text-center font-mono tabular-nums font-semibold border-r border-amber-100 bg-amber-50/40 text-amber-950">
                            {formatNum(row.raporWeighted, 2)}
                          </td>
                          <td className="px-3 py-2.5 text-center font-mono tabular-nums font-semibold border-r border-slate-300 bg-amber-50/40 text-amber-950">
                            {formatNum(row.tkaWeighted, 2)}
                          </td>
                          <td className="px-3 py-2.5 text-center font-mono tabular-nums font-extrabold text-slate-900 bg-slate-50">
                            {formatNum(row.finalAvg, 2)}
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                  <tfoot className="sticky bottom-0 z-10 shadow-[inset_0_1px_0_0_#cbd5e1]">
                    <tr className="border-t-2 border-slate-300 bg-slate-100 font-bold text-slate-900">
                      <td colSpan={6} className="px-3 py-2.5 text-right border-r border-slate-300 bg-slate-100">
                        Rata-rata Global
                      </td>
                      <td className="px-3 py-2.5 text-center font-mono tabular-nums border-r border-slate-200 bg-blue-100 text-blue-950">
                        {formatNum(globalRankingData.globalRaporAvg, 2)}
                      </td>
                      <td className="px-3 py-2.5 text-center font-mono tabular-nums border-r border-indigo-200 bg-indigo-100">
                        {formatNum(globalRankingData.globalTkaMatAvg, 1)}
                      </td>
                      <td className="px-3 py-2.5 text-center font-mono tabular-nums border-r border-indigo-200 bg-indigo-100">
                        {formatNum(globalRankingData.globalTkaBinAvg, 1)}
                      </td>
                      <td className="px-3 py-2.5 text-center font-mono tabular-nums border-r border-slate-300 bg-indigo-100">
                        {formatNum(globalRankingData.globalTkaAvg, 2)}
                      </td>
                      <td className="px-3 py-2.5 text-center font-mono tabular-nums border-r border-amber-200 bg-amber-100 text-amber-950">
                        {formatNum(globalRankingData.globalRaporWeightedAvg, 2)}
                      </td>
                      <td className="px-3 py-2.5 text-center font-mono tabular-nums border-r border-slate-300 bg-amber-100 text-amber-950">
                        {formatNum(globalRankingData.globalTkaWeightedAvg, 2)}
                      </td>
                      <td className="px-3 py-2.5 text-center font-mono tabular-nums text-slate-950 bg-slate-100">
                        {formatNum(globalRankingData.globalFinalAvg, 2)}
                      </td>
                    </tr>
                  </tfoot>
                </table>
              </div>
            )}
          </div>
        </div>
      )}

      {!isStudentRole && (
        <TkaPullModal
          open={showPullModal}
          onClose={() => setShowPullModal(false)}
          academicYears={academicYears}
          activeAcademicYearId={activeAcademicYearId}
          activeAcademicYear={activeAcademicYear}
          selectedClass={selectedClass}
          isPakActiveForSelectedClass={isPakActiveForCurrentClass}
          hasAnyPakClass={activePakClassIds.length > 0}
          onSuccess={(message) => setToast({ type: 'ok', text: message })}
          onRefresh={onRefresh}
        />
      )}

      {!isStudentRole && showDeleteAllModal && (
        <div
          role="dialog"
          aria-modal="true"
          aria-labelledby="tka-delete-all-title"
          className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
        >
          <div className="w-full max-w-md bg-white border border-slate-200 rounded-2xl shadow-2xl overflow-hidden">
            <div className="px-5 py-4 border-b border-slate-100 flex items-start gap-3">
              <span className="p-2 rounded-xl bg-rose-100 text-rose-700 shrink-0">
                <Trash2 className="w-4 h-4" />
              </span>
              <div className="min-w-0">
                <h3 id="tka-delete-all-title" className="text-sm font-bold text-slate-900">
                  Hapus Semua Data Nilai Analisis TKA?
                </h3>
                <p className="text-xs text-slate-600 mt-1 leading-relaxed">
                  Data nilai Semester 1–5 dan TKA yang dihapus akan diarsipkan ke menu{' '}
                  <span className="font-semibold text-slate-800">Arsip Data Terhapus (Trash)</span>{' '}
                  sehingga tetap dapat dipulihkan oleh Admin.
                </p>
              </div>
            </div>

            <div className="px-5 py-4 space-y-2.5 text-xs">
              <div className="font-semibold text-slate-700">Pilih Cakupan Penghapusan:</div>
              <label
                className={`flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition ${
                  deleteAllScope === 'all'
                    ? 'bg-rose-50/70 border-rose-300 text-rose-950'
                    : 'bg-slate-50/60 border-slate-200 text-slate-700 hover:bg-slate-50'
                }`}
              >
                <input
                  type="radio"
                  name="tkaDeleteAllScope"
                  checked={deleteAllScope === 'all'}
                  onChange={() => setDeleteAllScope('all')}
                  disabled={deletingAll}
                  className="mt-0.5 text-rose-600"
                />
                <div>
                  <div className="font-semibold">Seluruh Data Semua Kelas</div>
                  <div className="text-[11px] opacity-80 mt-0.5">
                    Menghapus {tkaScores.length} catatan nilai yang tersimpan di seluruh kelas.
                  </div>
                </div>
              </label>

              {selectedClass && (
                <label
                  className={`flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition ${
                    deleteAllScope === 'class'
                      ? 'bg-rose-50/70 border-rose-300 text-rose-950'
                      : 'bg-slate-50/60 border-slate-200 text-slate-700 hover:bg-slate-50'
                  }`}
                >
                  <input
                    type="radio"
                    name="tkaDeleteAllScope"
                    checked={deleteAllScope === 'class'}
                    onChange={() => setDeleteAllScope('class')}
                    disabled={deletingAll}
                    className="mt-0.5 text-rose-600"
                  />
                  <div>
                    <div className="font-semibold">Khusus Kelas {selectedClass.name} Saja</div>
                    <div className="text-[11px] opacity-80 mt-0.5">
                      Menghapus{' '}
                      {tkaScores.filter((r) => r.classId === effectiveClassId).length} catatan nilai
                      tersimpan pada kelas ini.
                    </div>
                  </div>
                </label>
              )}
            </div>

            <div className="px-5 py-3 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-2">
              <button
                type="button"
                onClick={() => setShowDeleteAllModal(false)}
                disabled={deletingAll}
                className="px-3.5 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-200 rounded-lg transition cursor-pointer disabled:opacity-60"
              >
                Batal
              </button>
              <button
                type="button"
                onClick={() => void handleConfirmDeleteAll()}
                disabled={deletingAll}
                className="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 rounded-lg transition cursor-pointer disabled:opacity-60"
              >
                {deletingAll ? (
                  <RefreshCw className="w-3.5 h-3.5 animate-spin" />
                ) : (
                  <Trash2 className="w-3.5 h-3.5" />
                )}
                <span>{deletingAll ? 'Menghapus...' : 'Ya, Hapus Data'}</span>
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
