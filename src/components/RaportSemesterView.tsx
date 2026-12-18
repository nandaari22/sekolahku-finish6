import {
  AlertCircle,
  AlertTriangle,
  ArrowDown,
  ArrowUp,
  Award,
  BookOpen,
  CheckCircle2,
  Download,
  FileSpreadsheet,
  FileText,
  GraduationCap,
  ListOrdered,
  Lock,
  Medal,
  RefreshCw,
  RotateCcw,
  Save,
  Settings2,
  Trash2,
  Trophy,
  Upload,
  X,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import jsPDF from 'jspdf';
import autoTable from 'jspdf-autotable';
import * as XLSX from 'xlsx';
import { api } from '../api.ts';
import {
  DEFAULT_SEMESTER_SUBJECT_ORDER,
  normalizeSemesterPakClassIds,
  normalizeSemesterSubjectOrder,
  OPTIONAL_PAK_SUBJECT_CODE,
} from '../utils/kopDefaults.ts';
import type {
  AcademicSemester,
  ClassRoom,
  HomeroomTeacher,
  MenuKey,
  SemesterScoreRecord,
  Student,
  StsReportSettings,
  StsSemester,
  SubjectItem,
  UserRole,
} from '../types.ts';

export type RaportSemesterSection = 'input' | 'rekap' | 'peringkat';

interface RaportSemesterViewProps {
  section: RaportSemesterSection;
  classes: ClassRoom[];
  students: Student[];
  subjectItems: SubjectItem[];
  subjects: string[];
  semesterScores: SemesterScoreRecord[];
  homeroomTeachers: HomeroomTeacher[];
  stsSettings: StsReportSettings;
  activeAcademicYear?: string;
  activeSemester?: AcademicSemester;
  role: UserRole;
  initialClassId?: string;
  initialStudentId?: string;
  lockSelection?: boolean;
  onNavigate?: (menu: MenuKey) => void;
  onRefresh: () => Promise<void>;
}

interface ResolvedSubject {
  key: string;
  code: string;
  name: string;
  kkm: number;
  teacherName: string;
  aliases: string[];
}

interface StudentRankSummary {
  student: Student;
  scores: Record<string, number | null>;
  filledCount: number;
  totalSubjects: number;
  total: number;
  average: number | null;
  passedKkmCount: number;
  belowKkmCount: number;
  predicate: 'A' | 'B' | 'C' | 'D' | '—';
  rank: number | null;
}

const CANONICAL_SEMESTER_SUBJECTS: ReadonlyArray<{
  code: string;
  name: string;
  aliases: string[];
}> = [
  {
    code: 'PAIBP',
    name: 'Pendidikan Agama Islam dan Budi Pekerti',
    aliases: [
      'pendidikan agama islam dan budi pekerti',
      'pendidikan agama dan budi pekerti',
      'pendidikan agama islam',
      'pendidikan agama',
      'paibp',
      'pai',
      'agama',
    ],
  },
  {
    code: 'PPKN',
    name: 'Pendidikan Pancasila',
    aliases: ['pendidikan pancasila', 'ppkn', 'pkn', 'pancasila'],
  },
  {
    code: 'BIN',
    name: 'Bahasa Indonesia',
    aliases: ['bahasa indonesia', 'b. indonesia', 'b indonesia', 'bindo', 'bin'],
  },
  {
    code: 'BIG',
    name: 'Bahasa Inggris',
    aliases: ['bahasa inggris', 'b. inggris', 'b inggris', 'bing', 'big'],
  },
  {
    code: 'MULOK',
    name: 'Muatan Lokal Bahasa Daerah',
    aliases: [
      'muatan lokal bahasa daerah',
      'bahasa daerah',
      'muatan lokal',
      'mulok',
      'bahasa jawa',
      'b. jawa',
      'b jawa',
      'basa jawa',
      'muatan lokal bahasa jawa',
    ],
  },
  {
    code: 'MTK',
    name: 'Matematika (Umum)',
    aliases: ['matematika (umum)', 'matematika', 'mtk', 'mat'],
  },
  {
    code: 'IPA',
    name: 'Ilmu Pengetahuan Alam (IPA)',
    aliases: ['ilmu pengetahuan alam (ipa)', 'ilmu pengetahuan alam', 'ipa terpadu', 'ipa'],
  },
  {
    code: 'IPS',
    name: 'Ilmu Pengetahuan Sosial (IPS)',
    aliases: ['ilmu pengetahuan sosial (ips)', 'ilmu pengetahuan sosial', 'ips terpadu', 'ips'],
  },
  {
    code: 'PJOK',
    name: 'Pendidikan Jasmani, Olahraga, dan Kesehatan',
    aliases: [
      'pendidikan jasmani, olahraga, dan kesehatan',
      'pendidikan jasmani, olah raga dan kesehatan',
      'pendidikan jasmani olahraga dan kesehatan',
      'pjok',
      'penjaskes',
      'penjasorkes',
      'olahraga',
    ],
  },
  {
    code: 'PSB',
    name: 'Prakarya / Seni budaya',
    aliases: [
      'prakarya / seni budaya',
      'seni budaya / prakarya',
      'seni budaya dan prakarya',
      'prakarya dan seni budaya',
      'seni budaya',
      'prakarya',
      'psb',
      'sbk',
      'sbp',
    ],
  },
  {
    code: 'INF',
    name: 'Informatika',
    aliases: ['informatika', 'tik', 'inf'],
  },
  {
    code: OPTIONAL_PAK_SUBJECT_CODE,
    name: 'Pendidikan Agama Kristen',
    aliases: [
      'pendidikan agama kristen (pak)',
      'pendidikan agama kristen',
      'pendidikan agama kristen dan budi pekerti',
      'agama kristen',
      'pak',
    ],
  },
];

function resolveSemesterSubjects(
  subjectItems: SubjectItem[],
  _fallbackSubjects: string[],
  subjectOrder?: string[],
  includePak = false
): { list: ResolvedSubject[]; totalConfigured: number } {
  const activeItems = subjectItems.filter((item) => item.status === 'Aktif');
  const sourceItems = activeItems.length > 0 ? activeItems : subjectItems;

  const normalizedOrder = normalizeSemesterSubjectOrder(subjectOrder);
  const visibleOrder = includePak
    ? normalizedOrder
    : normalizedOrder.filter((code) => code.toUpperCase() !== OPTIONAL_PAK_SUBJECT_CODE);
  const specByCode = new Map(
    CANONICAL_SEMESTER_SUBJECTS.map((spec) => [spec.code.toUpperCase(), spec])
  );
  const orderedSpecs = visibleOrder
    .map((code) => specByCode.get(code.toUpperCase()))
    .filter((spec): spec is (typeof CANONICAL_SEMESTER_SUBJECTS)[number] => Boolean(spec));

  const list: ResolvedSubject[] = orderedSpecs.map((spec) => {
    const aliasSet = new Set([spec.name.toLowerCase(), spec.code.toLowerCase(), ...spec.aliases]);
    const matched = sourceItems.find((item) => {
      const n = String(item.name || '').trim().toLowerCase();
      const c = String(item.code || '').trim().toLowerCase();
      return aliasSet.has(n) || (c && aliasSet.has(c));
    });
    const kkmNum = matched ? Number(matched.kkm) : NaN;
    const allAliases = [...spec.aliases];
    if (matched?.name) allAliases.push(matched.name.trim().toLowerCase());
    if (matched?.code) allAliases.push(matched.code.trim().toLowerCase());

    return {
      key: spec.name,
      code: spec.code,
      name: spec.name,
      kkm: Number.isFinite(kkmNum) && kkmNum > 0 ? Math.min(100, Math.round(kkmNum)) : 75,
      teacherName: String(matched?.teacherName || '').trim(),
      aliases: Array.from(new Set(allAliases)),
    };
  });

  return {
    list,
    totalConfigured: list.length,
  };
}

function parseScoreInput(raw: unknown): number | null {
  if (raw === null || raw === undefined || typeof raw === 'boolean' || typeof raw === 'object') {
    return null;
  }
  if (typeof raw === 'number') {
    if (!Number.isFinite(raw)) return null;
    return Math.max(0, Math.min(100, Math.round(raw * 100) / 100));
  }
  const trimmed = String(raw).trim().replace(',', '.');
  if (!trimmed) return null;
  const num = Number(trimmed);
  if (!Number.isFinite(num)) return null;
  return Math.max(0, Math.min(100, Math.round(num * 100) / 100));
}

function readSubjectScoreFromRecord(
  scores: Record<string, unknown> | undefined,
  subj: ResolvedSubject
): number | null {
  if (!scores || typeof scores !== 'object') return null;
  if (Object.prototype.hasOwnProperty.call(scores, subj.name) && scores[subj.name] !== undefined) {
    return parseScoreInput(scores[subj.name]);
  }
  const lowerMap = new Map<string, number>();
  for (const [k, v] of Object.entries(scores)) {
    const parsed = parseScoreInput(v);
    if (parsed !== null) {
      lowerMap.set(k.trim().toLowerCase(), parsed);
    }
  }
  for (const alias of subj.aliases) {
    const val = lowerMap.get(alias);
    if (val !== undefined) return val;
  }
  return null;
}

function formatScore(val: number | null | undefined, digits = 2): string {
  if (val === null || val === undefined || !Number.isFinite(val)) return '—';
  return Number.isInteger(val) ? String(val) : val.toFixed(digits);
}

function computePredicate(avg: number | null, avgKkm = 75): 'A' | 'B' | 'C' | 'D' | '—' {
  if (avg === null || !Number.isFinite(avg)) return '—';
  if (avg >= 90) return 'A';
  if (avg >= 80) return 'B';
  if (avg >= avgKkm) return 'C';
  return 'D';
}

function predicateBadgeClass(pred: 'A' | 'B' | 'C' | 'D' | '—'): string {
  switch (pred) {
    case 'A':
      return 'bg-emerald-50 text-emerald-700 border-emerald-200';
    case 'B':
      return 'bg-sky-50 text-sky-700 border-sky-200';
    case 'C':
      return 'bg-amber-50 text-amber-700 border-amber-200';
    case 'D':
      return 'bg-rose-50 text-rose-700 border-rose-200';
    default:
      return 'bg-slate-50 text-slate-400 border-slate-200';
  }
}

export function RaportSemesterView({
  section,
  classes,
  students,
  subjectItems,
  subjects,
  semesterScores,
  homeroomTeachers,
  stsSettings,
  activeAcademicYear,
  activeSemester,
  role,
  initialClassId,
  initialStudentId,
  lockSelection = false,
  onNavigate,
  onRefresh,
}: RaportSemesterViewProps) {
  const isReadOnly = role === 'siswa';

  const savedSubjectOrder = useMemo(
    () => normalizeSemesterSubjectOrder(stsSettings.semesterSubjectOrder),
    [stsSettings.semesterSubjectOrder]
  );
  const savedPakClassIds = useMemo(
    () => normalizeSemesterPakClassIds(stsSettings.semesterPakClassIds),
    [stsSettings.semesterPakClassIds]
  );
  const [pakClassIds, setPakClassIds] = useState<string[]>(savedPakClassIds);
  const [savingPakClassId, setSavingPakClassId] = useState<string | null>(null);
  const [showColumnSettings, setShowColumnSettings] = useState(false);
  const [draftSubjectOrder, setDraftSubjectOrder] = useState<string[]>(savedSubjectOrder);
  const [savingOrder, setSavingOrder] = useState(false);
  const columnSettingsRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    setPakClassIds(savedPakClassIds);
  }, [savedPakClassIds]);

  useEffect(() => {
    setDraftSubjectOrder(savedSubjectOrder);
  }, [savedSubjectOrder]);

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
    lockClassSelection
      ? lockedClassObj?.gradeLevel?.trim() || 'Lainnya'
      : initialClassObj?.gradeLevel?.trim() || gradeLevelOptions[0] || ''
  );
  const [selectedClassId, setSelectedClassId] = useState<string>(
    () => initialClassObj?.id || ''
  );

  const selectedAcademicYear: string =
    activeAcademicYear?.trim() ||
    initialClassObj?.academicYear?.trim() ||
    classes[0]?.academicYear?.trim() ||
    '2026/2027';
  const selectedSemester: StsSemester =
    activeSemester === 'Genap' ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)';
  const [selectedStudentId, setSelectedStudentId] = useState<string>(() =>
    lockStudentSelection && initialStudentId ? initialStudentId : 'ALL'
  );

  const effectiveGradeLevel = lockClassSelection
    ? lockedClassObj?.gradeLevel?.trim() || 'Lainnya'
    : gradeLevelOptions.includes(selectedGradeLevel)
    ? selectedGradeLevel
    : gradeLevelOptions[0] || '';

  const classesInGrade = useMemo(() => {
    if (!effectiveGradeLevel) return classes;
    return classes.filter((c) => (c.gradeLevel?.trim() || 'Lainnya') === effectiveGradeLevel);
  }, [classes, effectiveGradeLevel]);

  useEffect(() => {
    if (lockClassSelection && lockedClassObj) {
      const targetGrade = lockedClassObj.gradeLevel?.trim() || 'Lainnya';
      if (selectedGradeLevel !== targetGrade) setSelectedGradeLevel(targetGrade);
      if (selectedClassId !== lockedClassObj.id) setSelectedClassId(lockedClassObj.id);
      return;
    }
    if (classesInGrade.length === 0) {
      if (selectedClassId) setSelectedClassId('');
      return;
    }
    if (!classesInGrade.some((c) => c.id === selectedClassId)) {
      setSelectedClassId(classesInGrade[0].id);
    }
  }, [classesInGrade, lockClassSelection, lockedClassObj, selectedClassId, selectedGradeLevel]);

  useEffect(() => {
    if (lockStudentSelection && initialStudentId) {
      setSelectedStudentId(initialStudentId);
    }
  }, [initialStudentId, lockStudentSelection]);

  const currentClass = useMemo(
    () => classes.find((c) => c.id === selectedClassId),
    [classes, selectedClassId]
  );

  const isPakActiveForCurrentClass = Boolean(
    selectedClassId && pakClassIds.includes(selectedClassId)
  );
  const expectedSubjectCount = isPakActiveForCurrentClass ? 12 : 11;

  const visibleDraftOrder = useMemo(
    () =>
      isPakActiveForCurrentClass
        ? draftSubjectOrder
        : draftSubjectOrder.filter((code) => code.toUpperCase() !== OPTIONAL_PAK_SUBJECT_CODE),
    [draftSubjectOrder, isPakActiveForCurrentClass]
  );

  const isOrderDirty = useMemo(
    () => draftSubjectOrder.join(',') !== savedSubjectOrder.join(','),
    [draftSubjectOrder, savedSubjectOrder]
  );

  const isDefaultOrderSelected = useMemo(() => {
    const defCore = DEFAULT_SEMESTER_SUBJECT_ORDER.join(',');
    const curCore = draftSubjectOrder
      .filter((code) => code.toUpperCase() !== OPTIONAL_PAK_SUBJECT_CODE)
      .join(',');
    return curCore === defCore;
  }, [draftSubjectOrder]);

  const subjectSpecMap = useMemo(() => {
    const map = new Map<string, (typeof CANONICAL_SEMESTER_SUBJECTS)[number]>();
    for (const spec of CANONICAL_SEMESTER_SUBJECTS) {
      map.set(spec.code.toUpperCase(), spec);
    }
    return map;
  }, []);

  const { list: activeSubjects } = useMemo(
    () =>
      resolveSemesterSubjects(
        subjectItems,
        subjects,
        savedSubjectOrder,
        isPakActiveForCurrentClass
      ),
    [isPakActiveForCurrentClass, savedSubjectOrder, subjectItems, subjects]
  );

  const homeroomName = useMemo(() => {
    const matched = homeroomTeachers.find(
      (h) => h.classId === selectedClassId && h.status === 'Aktif'
    );
    return matched?.name || currentClass?.homeroomTeacher || '—';
  }, [currentClass?.homeroomTeacher, homeroomTeachers, selectedClassId]);

  const allClassStudents = useMemo(() => {
    const list = students
      .filter((s) => s.classId === selectedClassId && s.status === 'Aktif')
      .sort((a, b) => a.name.localeCompare(b.name, 'id'));
    if (lockStudentSelection && initialStudentId) {
      const own = list.filter((s) => s.id === initialStudentId);
      if (own.length > 0) return own;
    }
    return list;
  }, [initialStudentId, lockStudentSelection, selectedClassId, students]);

  useEffect(() => {
    if (lockStudentSelection && initialStudentId) {
      if (selectedStudentId !== initialStudentId) setSelectedStudentId(initialStudentId);
      return;
    }
    if (
      selectedStudentId !== 'ALL' &&
      !allClassStudents.some((s) => s.id === selectedStudentId)
    ) {
      setSelectedStudentId('ALL');
    }
  }, [allClassStudents, initialStudentId, lockStudentSelection, selectedStudentId]);

  const displayedStudents = useMemo(() => {
    if (selectedStudentId === 'ALL') return allClassStudents;
    return allClassStudents.filter((s) => s.id === selectedStudentId);
  }, [allClassStudents, selectedStudentId]);

  // Existing saved records indexed by studentId for selected class + academicYear + semester
  const savedScoreMap = useMemo(() => {
    const map: Record<string, SemesterScoreRecord> = {};
    for (const rec of semesterScores) {
      if (
        rec.classId === selectedClassId &&
        rec.academicYear === selectedAcademicYear &&
        rec.semester === selectedSemester
      ) {
        map[rec.studentId] = rec;
      }
    }
    return map;
  }, [selectedAcademicYear, selectedClassId, selectedSemester, semesterScores]);

  // Draft map for editable input mode
  const [draftScores, setDraftScores] = useState<Record<string, Record<string, number | null>>>({});
  const [dirtyStudentIds, setDirtyStudentIds] = useState<Set<string>>(new Set());
  const [saving, setSaving] = useState(false);
  const [showDeleteAllModal, setShowDeleteAllModal] = useState(false);
  const [deleteAllScope, setDeleteAllScope] = useState<'all' | 'class'>('all');
  const [deletingAll, setDeletingAll] = useState(false);
  const [feedback, setFeedback] = useState<{
    type: 'success' | 'error' | 'info';
    text: string;
  } | null>(null);
  const fileInputRef = useRef<HTMLInputElement>(null);
  const activeSubjectsRef = useRef(activeSubjects);
  activeSubjectsRef.current = activeSubjects;
  const dirtyStudentIdsRef = useRef(dirtyStudentIds);
  dirtyStudentIdsRef.current = dirtyStudentIds;
  const prevContextKeyRef = useRef('');
  const currentContextKey = `${selectedClassId}__${selectedAcademicYear}__${selectedSemester}`;

  useEffect(() => {
    const isContextSwitch = prevContextKeyRef.current !== currentContextKey;
    prevContextKeyRef.current = currentContextKey;

    setDraftScores((prev) => {
      const next: Record<string, Record<string, number | null>> = {};
      for (const stu of allClassStudents) {
        const rec = savedScoreMap[stu.id];
        if (!isContextSwitch && dirtyStudentIdsRef.current.has(stu.id) && prev[stu.id]) {
          const mergedRow: Record<string, number | null> = { ...prev[stu.id] };
          for (const subj of activeSubjectsRef.current) {
            if (mergedRow[subj.name] === undefined) {
              mergedRow[subj.name] = readSubjectScoreFromRecord(rec?.scores, subj);
            }
          }
          next[stu.id] = mergedRow;
          continue;
        }
        const row: Record<string, number | null> = {};
        for (const subj of activeSubjectsRef.current) {
          row[subj.name] = readSubjectScoreFromRecord(rec?.scores, subj);
        }
        next[stu.id] = row;
      }
      return next;
    });

    if (isContextSwitch) {
      setDirtyStudentIds(new Set());
    }
  }, [activeSubjects, allClassStudents, currentContextKey, isPakActiveForCurrentClass, savedScoreMap]);

  const avgKkmClass = useMemo(() => {
    if (activeSubjects.length === 0) return 75;
    const sum = activeSubjects.reduce((acc, s) => acc + s.kkm, 0);
    return Math.round(sum / activeSubjects.length);
  }, [activeSubjects]);

  // Build summaries for ALL active students in the selected class (so class ranks remain accurate!)
  // For 'input' view we reflect live draftScores; for 'rekap'/'peringkat' we reflect savedScoreMap
  const classStudentSummaries = useMemo<StudentRankSummary[]>(() => {
    const unranked: StudentRankSummary[] = allClassStudents.map((stu) => {
      const sourceRow =
        section === 'input' ? draftScores[stu.id] || {} : savedScoreMap[stu.id]?.scores || {};
      const rowScores: Record<string, number | null> = {};
      const numericValues: number[] = [];
      let passedKkmCount = 0;
      let belowKkmCount = 0;

      for (const subj of activeSubjects) {
        const cleanVal =
          section === 'input'
            ? parseScoreInput(sourceRow[subj.name])
            : readSubjectScoreFromRecord(sourceRow, subj);
        rowScores[subj.name] = cleanVal;
        if (cleanVal !== null) {
          numericValues.push(cleanVal);
          if (cleanVal >= subj.kkm) {
            passedKkmCount += 1;
          } else {
            belowKkmCount += 1;
          }
        }
      }

      const filledCount = numericValues.length;
      const sumNumeric = numericValues.reduce((acc, v) => acc + v, 0);
      const roundedTotal = filledCount > 0 ? Math.round(sumNumeric * 100) / 100 : 0;
      const average =
        filledCount > 0 ? Math.round((roundedTotal / filledCount) * 100) / 100 : null;

      return {
        student: stu,
        scores: rowScores,
        filledCount,
        totalSubjects: activeSubjects.length,
        total: roundedTotal,
        average,
        passedKkmCount,
        belowKkmCount,
        predicate: computePredicate(average, avgKkmClass),
        rank: null,
      };
    });

    // Compute true class rank across ALL students with at least 1 score
    const sortedForRank = [...unranked].sort((a, b) => {
      const aHas = a.average !== null ? 1 : 0;
      const bHas = b.average !== null ? 1 : 0;
      if (aHas !== bHas) return bHas - aHas;
      if (a.average !== null && b.average !== null && b.average !== a.average) {
        return b.average - a.average;
      }
      if (b.total !== a.total) return b.total - a.total;
      if (b.filledCount !== a.filledCount) return b.filledCount - a.filledCount;
      return a.student.name.localeCompare(b.student.name, 'id');
    });

    const rankByStudentId: Record<string, number | null> = {};
    let currentRank = 0;
    let prevKey = '';
    sortedForRank.forEach((item, idx) => {
      if (item.average === null) {
        rankByStudentId[item.student.id] = null;
        return;
      }
      const tieKey = `${item.average.toFixed(2)}__${item.total.toFixed(2)}`;
      if (idx === 0 || tieKey !== prevKey) {
        currentRank = idx + 1;
        prevKey = tieKey;
      }
      rankByStudentId[item.student.id] = currentRank;
    });

    return unranked.map((item) => ({
      ...item,
      rank: rankByStudentId[item.student.id] ?? null,
    }));
  }, [activeSubjects, allClassStudents, avgKkmClass, draftScores, savedScoreMap, section]);

  const summaryByStudentId = useMemo(() => {
    const map: Record<string, StudentRankSummary> = {};
    for (const s of classStudentSummaries) {
      map[s.student.id] = s;
    }
    return map;
  }, [classStudentSummaries]);

  const displayedSummaries = useMemo(() => {
    if (selectedStudentId === 'ALL') return classStudentSummaries;
    return classStudentSummaries.filter((s) => s.student.id === selectedStudentId);
  }, [classStudentSummaries, selectedStudentId]);

  const fullRankedList = useMemo(() => {
    return [...classStudentSummaries].sort((a, b) => {
      if (a.rank !== null && b.rank !== null && a.rank !== b.rank) {
        return a.rank - b.rank;
      }
      if (a.rank !== null && b.rank === null) return -1;
      if (a.rank === null && b.rank !== null) return 1;
      return a.student.name.localeCompare(b.student.name, 'id');
    });
  }, [classStudentSummaries]);

  const displayedRankedList = useMemo(() => {
    if (selectedStudentId === 'ALL') return fullRankedList;
    return fullRankedList.filter((s) => s.student.id === selectedStudentId);
  }, [fullRankedList, selectedStudentId]);

  // Subject averages across displayed students (or class)
  const subjectStats = useMemo(() => {
    const stats: Record<string, { avg: number | null; max: number | null; min: number | null; count: number }> = {};
    const targetList = selectedStudentId === 'ALL' ? classStudentSummaries : displayedSummaries;
    for (const subj of activeSubjects) {
      const vals = targetList
        .map((s) => s.scores[subj.name])
        .filter((v): v is number => typeof v === 'number' && Number.isFinite(v));
      if (vals.length === 0) {
        stats[subj.name] = { avg: null, max: null, min: null, count: 0 };
      } else {
        const sum = vals.reduce((acc, v) => acc + v, 0);
        stats[subj.name] = {
          avg: Math.round((sum / vals.length) * 100) / 100,
          max: Math.max(...vals),
          min: Math.min(...vals),
          count: vals.length,
        };
      }
    }
    return stats;
  }, [activeSubjects, classStudentSummaries, displayedSummaries, selectedStudentId]);

  const classOverview = useMemo(() => {
    const assessed = classStudentSummaries.filter((s) => s.filledCount > 0 && s.average !== null);
    const classAvg =
      assessed.length > 0
        ? Math.round(
            (assessed.reduce((acc, s) => acc + (s.average ?? 0), 0) / assessed.length) * 100
          ) / 100
        : null;
    const avgTotal =
      assessed.length > 0
        ? Math.round(
            (assessed.reduce((acc, s) => acc + s.total, 0) / assessed.length) * 100
          ) / 100
        : null;
    const topStudent = fullRankedList.find((s) => s.rank === 1) || null;
    return {
      totalStudents: classStudentSummaries.length,
      assessedCount: assessed.length,
      classAvg,
      avgTotal,
      topStudent,
    };
  }, [classStudentSummaries, fullRankedList]);

  const displayedOverview = useMemo(() => {
    const target = selectedStudentId === 'ALL' ? classStudentSummaries : displayedSummaries;
    const assessed = target.filter((s) => s.filledCount > 0 && s.average !== null);
    const classAvg =
      assessed.length > 0
        ? Math.round(
            (assessed.reduce((acc, s) => acc + (s.average ?? 0), 0) / assessed.length) * 100
          ) / 100
        : null;
    const avgTotal =
      assessed.length > 0
        ? Math.round(
            (assessed.reduce((acc, s) => acc + s.total, 0) / assessed.length) * 100
          ) / 100
        : null;
    return {
      totalStudents: target.length,
      assessedCount: assessed.length,
      classAvg,
      avgTotal,
    };
  }, [classStudentSummaries, displayedSummaries, selectedStudentId]);

  function handleScoreChange(studentId: string, subjectName: string, rawValue: string) {
    if (isReadOnly) return;
    const parsed = parseScoreInput(rawValue);
    setDraftScores((prev) => ({
      ...prev,
      [studentId]: {
        ...(prev[studentId] || {}),
        [subjectName]: parsed,
      },
    }));
    setDirtyStudentIds((prev) => {
      const next = new Set(prev);
      next.add(studentId);
      return next;
    });
  }

  function handleResetDrafts() {
    const next: Record<string, Record<string, number | null>> = {};
    for (const stu of allClassStudents) {
      const rec = savedScoreMap[stu.id];
      const row: Record<string, number | null> = {};
      for (const subj of activeSubjects) {
        row[subj.name] = readSubjectScoreFromRecord(rec?.scores, subj);
      }
      next[stu.id] = row;
    }
    setDraftScores(next);
    setDirtyStudentIds(new Set());
    setFeedback({ type: 'info', text: 'Perubahan nilai yang belum disimpan telah dikembalikan.' });
  }

  async function handleSaveAll() {
    if (isReadOnly || !selectedClassId) return;
    const targetStudents =
      dirtyStudentIds.size > 0
        ? allClassStudents.filter((s) => dirtyStudentIds.has(s.id))
        : displayedStudents;
    if (targetStudents.length === 0) {
      setFeedback({ type: 'info', text: 'Tidak ada siswa aktif untuk disimpan.' });
      return;
    }

    setSaving(true);
    setFeedback(null);
    try {
      const recordsToSave: SemesterScoreRecord[] = targetStudents.map((stu) => {
        const existingScores = savedScoreMap[stu.id]?.scores || {};
        const editedRow = draftScores[stu.id] || {};
        const mergedScores: Record<string, number | null> = { ...existingScores };
        for (const subj of activeSubjects) {
          mergedScores[subj.name] = editedRow[subj.name] ?? null;
        }
        return {
          id: `${selectedClassId}__${selectedAcademicYear}__${selectedSemester}__${stu.id}`,
          studentId: stu.id,
          classId: selectedClassId,
          academicYear: selectedAcademicYear,
          semester: selectedSemester,
          scores: mergedScores,
          updatedAt: new Date().toISOString(),
        };
      });

      await api.saveSemesterScoresBulk(recordsToSave);
      const nextDirty = new Set(dirtyStudentIds);
      for (const rec of recordsToSave) {
        nextDirty.delete(rec.studentId);
      }
      dirtyStudentIdsRef.current = nextDirty;
      setDirtyStudentIds(nextDirty);
      await onRefresh();
      setFeedback({
        type: 'success',
        text: `Berhasil menyimpan nilai Raport-Semester untuk ${recordsToSave.length} siswa kelas ${currentClass?.name || ''}.`,
      });
    } catch (err) {
      setFeedback({
        type: 'error',
        text: err instanceof Error ? err.message : 'Gagal menyimpan nilai Raport-Semester.',
      });
    } finally {
      setSaving(false);
    }
  }

  const savedClassSemesterScoreCount = useMemo(
    () => Object.keys(savedScoreMap).length,
    [savedScoreMap]
  );
  const savedTotalSemesterScoreCount = semesterScores.length;

  async function handleConfirmDeleteAll() {
    if (isReadOnly || deletingAll) return;
    const isClassScope = deleteAllScope === 'class' && Boolean(selectedClassId);
    setDeletingAll(true);
    setFeedback(null);
    try {
      const res = await api.deleteAllSemesterScores(
        isClassScope
          ? {
              classId: selectedClassId,
              academicYear: selectedAcademicYear,
              semester: selectedSemester,
            }
          : {}
      );
      const cleared: Record<string, Record<string, number | null>> = {};
      for (const stu of allClassStudents) {
        const emptyRow: Record<string, number | null> = {};
        for (const subj of activeSubjects) {
          emptyRow[subj.name] = null;
        }
        cleared[stu.id] = emptyRow;
      }
      setDraftScores(cleared);
      const emptyDirty = new Set<string>();
      dirtyStudentIdsRef.current = emptyDirty;
      setDirtyStudentIds(emptyDirty);
      setShowDeleteAllModal(false);
      await onRefresh();
      const deletedCount = Number(res?.deletedCount ?? 0);
      setFeedback({
        type: 'success',
        text:
          deletedCount > 0
            ? `Berhasil menghapus ${deletedCount} data nilai Raport-Semester${
                isClassScope
                  ? ` kelas ${currentClass?.name || ''} (${selectedAcademicYear} · ${selectedSemester})`
                  : ' di semua kelas'
              }.`
            : 'Data nilai Raport-Semester berhasil dibersihkan.',
      });
    } catch (err) {
      setFeedback({
        type: 'error',
        text:
          err instanceof Error
            ? err.message
            : 'Gagal menghapus semua data nilai Raport-Semester.',
      });
    } finally {
      setDeletingAll(false);
    }
  }

  async function handleTogglePakClass(targetClassId: string, enable: boolean) {
    if (isReadOnly || !targetClassId || savingPakClassId) return;
    const isCurrentlyActive = pakClassIds.includes(targetClassId);
    if (isCurrentlyActive === enable) return;

    const nextIds = enable
      ? Array.from(new Set([...pakClassIds, targetClassId]))
      : pakClassIds.filter((id) => id !== targetClassId);

    const targetClassName =
      classes.find((c) => c.id === targetClassId)?.name || targetClassId;

    setPakClassIds(nextIds);
    setSavingPakClassId(targetClassId);
    setFeedback(null);
    try {
      await api.saveSemesterPakClasses(nextIds);
      await onRefresh();
      setFeedback({
        type: 'success',
        text: enable
          ? `Kolom 12 (PAK - Pendidikan Agama Kristen) diaktifkan untuk kelas ${targetClassName}.`
          : `Kolom 12 (PAK - Pendidikan Agama Kristen) dinonaktifkan untuk kelas ${targetClassName}.`,
      });
    } catch (err) {
      setPakClassIds(savedPakClassIds);
      setFeedback({
        type: 'error',
        text:
          err instanceof Error
            ? err.message
            : 'Gagal memperbarui status Kolom 12 (PAK) untuk kelas tersebut.',
      });
    } finally {
      setSavingPakClassId(null);
    }
  }

  function handleMoveSubjectOrder(code: string, targetOneBasedPos: number) {
    if (isReadOnly) return;
    const upperCode = code.toUpperCase();
    const fromIdx = visibleDraftOrder.findIndex((c) => c.toUpperCase() === upperCode);
    if (fromIdx < 0) return;
    const toIdx = Math.max(0, Math.min(visibleDraftOrder.length - 1, targetOneBasedPos - 1));
    if (fromIdx === toIdx) return;
    const nextVisible = [...visibleDraftOrder];
    const [moved] = nextVisible.splice(fromIdx, 1);
    nextVisible.splice(toIdx, 0, moved);
    setDraftSubjectOrder(
      isPakActiveForCurrentClass
        ? nextVisible
        : [...nextVisible, OPTIONAL_PAK_SUBJECT_CODE]
    );
  }

  function handleResetSubjectOrder() {
    if (isReadOnly) return;
    setDraftSubjectOrder([...DEFAULT_SEMESTER_SUBJECT_ORDER, OPTIONAL_PAK_SUBJECT_CODE]);
  }

  async function handleSaveSubjectOrder() {
    if (isReadOnly || savingOrder) return;
    const normalized = normalizeSemesterSubjectOrder(draftSubjectOrder);
    setSavingOrder(true);
    setFeedback(null);
    try {
      await api.saveSemesterSubjectOrder(normalized);
      await onRefresh();
      setFeedback({
        type: 'success',
        text: `Urutan kolom 1–${isPakActiveForCurrentClass ? 12 : 11} mata pelajaran berhasil disimpan dan diterapkan.`,
      });
    } catch (err) {
      setFeedback({
        type: 'error',
        text:
          err instanceof Error
            ? err.message
            : 'Gagal menyimpan urutan kolom mata pelajaran.',
      });
    } finally {
      setSavingOrder(false);
    }
  }

  function openColumnSettingsPanel() {
    setShowColumnSettings(true);
    window.setTimeout(() => {
      columnSettingsRef.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }, 60);
  }

  function handleDownloadTemplate() {
    if (activeSubjects.length === 0 || allClassStudents.length === 0) {
      setFeedback({
        type: 'error',
        text: 'Pastikan kelas memiliki siswa aktif dan Data Mata Pelajaran tersedia.',
      });
      return;
    }
    const headers = ['No', 'NIS', 'NISN', 'Nama Siswa', ...activeSubjects.map((s) => s.name)];
    const rows = allClassStudents.map((stu, idx) => {
      const currentRow = draftScores[stu.id] || savedScoreMap[stu.id]?.scores || {};
      return [
        idx + 1,
        stu.nis,
        stu.nisn || '',
        stu.name,
        ...activeSubjects.map((s) => {
          const v = currentRow[s.name];
          return typeof v === 'number' && Number.isFinite(v) ? v : '';
        }),
      ];
    });
    const ws = XLSX.utils.aoa_to_sheet([headers, ...rows]);
    ws['!cols'] = [
      { wch: 5 },
      { wch: 15 },
      { wch: 16 },
      { wch: 30 },
      ...activeSubjects.map(() => ({ wch: 18 })),
    ];
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Nilai_Semester');
    const safeClass = (currentClass?.name || 'Kelas').replace(/[^A-Za-z0-9_-]/g, '_');
    const safeYear = selectedAcademicYear.replace(/[^0-9-]/g, '-');
    const semTag = selectedSemester.includes('2') ? 'Sem2' : 'Sem1';
    XLSX.writeFile(wb, `Template_Raport_Semester_${safeClass}_${safeYear}_${semTag}.xlsx`);
  }

  async function handleImportExcel(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file || isReadOnly) return;
    if (!selectedClassId) {
      setFeedback({ type: 'error', text: 'Pilih kelas terlebih dahulu sebelum mengimpor Excel.' });
      return;
    }

    try {
      const buffer = await file.arrayBuffer();
      const wb = XLSX.read(buffer, { type: 'array' });
      const firstSheet = wb.SheetNames[0];
      if (!firstSheet) throw new Error('File Excel tidak memiliki sheet yang valid.');
      const sheet = wb.Sheets[firstSheet];
      const aoa = XLSX.utils.sheet_to_json<Array<string | number | null>>(sheet, {
        header: 1,
        defval: '',
      });
      if (aoa.length < 2) {
        throw new Error('Isi sheet Excel kosong atau tidak memiliki baris data.');
      }

      const norm = (val: unknown) =>
        String(val ?? '')
          .trim()
          .toLowerCase()
          .replace(/^\d+\.\s*/, '')
          .replace(/\s*\(kkm\s*\d+\)\s*$/i, '')
          .replace(/\s+/g, ' ');

      // Locate header row (handles Template Excel on row 0 and exported Rekap Excel with title rows)
      let headerRowIdx = -1;
      for (let r = 0; r < Math.min(8, aoa.length); r++) {
        const normalizedCells = (aoa[r] || []).map((c) => norm(c));
        if (
          normalizedCells.includes('nis') ||
          normalizedCells.includes('nisn') ||
          normalizedCells.includes('nama siswa') ||
          normalizedCells.includes('nama')
        ) {
          headerRowIdx = r;
          break;
        }
      }
      if (headerRowIdx < 0 || headerRowIdx >= aoa.length - 1) {
        throw new Error(
          'Header kolom NIS / Nama Siswa tidak ditemukan. Gunakan Template Excel terbaru.'
        );
      }

      const headerRow = (aoa[headerRowIdx] || []).map((c) => norm(c));
      const colIndexMap = new Map<string, number>();
      headerRow.forEach((h, idx) => {
        if (h && !colIndexMap.has(h)) colIndexMap.set(h, idx);
      });

      const nisIdx = colIndexMap.get('nis') ?? -1;
      const nisnIdx = colIndexMap.get('nisn') ?? -1;
      const nameIdx = colIndexMap.get('nama siswa') ?? colIndexMap.get('nama') ?? -1;

      const matchedColBySubject = new Map<string, number>();
      for (const subj of activeSubjects) {
        const candidates = Array.from(
          new Set([norm(subj.name), norm(subj.code), ...subj.aliases.map(norm)])
        );
        for (const cand of candidates) {
          const foundIdx = colIndexMap.get(cand);
          if (foundIdx !== undefined) {
            matchedColBySubject.set(subj.name, foundIdx);
            break;
          }
        }
      }

      if (matchedColBySubject.size === 0) {
        throw new Error(
          'Tidak ada kolom mata pelajaran yang dikenali pada file Excel. Gunakan Template Excel (.xlsx).'
        );
      }

      const studentByNis = new Map<string, Student>();
      const studentByNisn = new Map<string, Student>();
      const studentByName = new Map<string, Student>();
      for (const s of allClassStudents) {
        if (s.nis) studentByNis.set(norm(s.nis), s);
        if (s.nisn) studentByNisn.set(norm(s.nisn), s);
        studentByName.set(norm(s.name), s);
      }

      const nextDraft = { ...draftScores };
      const touched = new Set(dirtyStudentIds);
      const recordsToSave: SemesterScoreRecord[] = [];
      let matchedStudents = 0;
      let filledCells = 0;

      for (let r = headerRowIdx + 1; r < aoa.length; r++) {
        const row = aoa[r];
        if (!row || row.every((cell) => String(cell ?? '').trim() === '')) continue;

        const nisVal = nisIdx >= 0 ? norm(row[nisIdx]) : '';
        const nisnVal = nisnIdx >= 0 ? norm(row[nisnIdx]) : '';
        const nameVal = nameIdx >= 0 ? norm(row[nameIdx]) : '';
        const stu =
          (nisVal ? studentByNis.get(nisVal) : undefined) ||
          (nisnVal ? studentByNisn.get(nisnVal) : undefined) ||
          (nameVal ? studentByName.get(nameVal) : undefined);
        if (!stu) continue;

        matchedStudents += 1;
        const existingScores = savedScoreMap[stu.id]?.scores || {};
        const rowDraft: Record<string, number | null> = {
          ...existingScores,
          ...(nextDraft[stu.id] || {}),
        };

        // Overwrite matched subject columns cleanly (including blank cells resetting old values to null)
        for (const subj of activeSubjects) {
          const colIdx = matchedColBySubject.get(subj.name);
          if (colIdx !== undefined) {
            const parsed = parseScoreInput(row[colIdx]);
            rowDraft[subj.name] = parsed;
            if (parsed !== null) {
              filledCells += 1;
            }
          }
        }

        nextDraft[stu.id] = rowDraft;
        touched.add(stu.id);

        const mergedToSave: Record<string, number | null> = { ...existingScores };
        for (const subj of activeSubjects) {
          mergedToSave[subj.name] = rowDraft[subj.name] ?? null;
        }
        recordsToSave.push({
          id: `${selectedClassId}__${selectedAcademicYear}__${selectedSemester}__${stu.id}`,
          studentId: stu.id,
          classId: selectedClassId,
          academicYear: selectedAcademicYear,
          semester: selectedSemester,
          scores: mergedToSave,
          updatedAt: new Date().toISOString(),
        });
      }

      if (matchedStudents === 0) {
        throw new Error(
          'Tidak ada siswa yang cocok dengan daftar siswa aktif kelas ini (cek kolom NIS / NISN / Nama Siswa).'
        );
      }

      setDraftScores(nextDraft);
      dirtyStudentIdsRef.current = touched;
      setDirtyStudentIds(touched);
      setSaving(true);
      setFeedback(null);

      try {
        await api.saveSemesterScoresBulk(recordsToSave);
        const clearedDirty = new Set(touched);
        for (const rec of recordsToSave) {
          clearedDirty.delete(rec.studentId);
        }
        dirtyStudentIdsRef.current = clearedDirty;
        setDirtyStudentIds(clearedDirty);
        await onRefresh();
        setFeedback({
          type: 'success',
          text: `Berhasil mengimpor & menimpa data nilai ${matchedStudents} siswa (${filledCells} nilai terisi) ke database.`,
        });
      } catch (saveErr) {
        setFeedback({
          type: 'error',
          text: `Data ${matchedStudents} siswa dimuat ke tabel, tetapi gagal langsung tersimpan (${
            saveErr instanceof Error ? saveErr.message : 'kesalahan jaringan'
          }). Klik "Simpan Nilai" untuk mencoba lagi.`,
        });
      } finally {
        setSaving(false);
      }
    } catch (err) {
      setFeedback({
        type: 'error',
        text: err instanceof Error ? err.message : 'Gagal membaca file Excel.',
      });
    }
  }

  function handleExportRekapExcel() {
    if (displayedSummaries.length === 0) return;
    const titleRows = [
      [`REKAP NILAI RAPORT SEMESTER — ${(stsSettings.schoolName || 'SEKOLAH').toUpperCase()}`],
      [
        `Kelas: ${currentClass?.name || '-'} | Wali Kelas: ${homeroomName} | Tahun Ajaran: ${selectedAcademicYear} | ${selectedSemester}`,
      ],
      [],
    ];
    const headers = [
      'No',
      'NIS',
      'NISN',
      'Nama Siswa',
      ...activeSubjects.map((s) => `${s.name} (KKM ${s.kkm})`),
      'Jumlah Nilai',
      'Rata-Rata',
      'Predikat',
    ];
    const bodyRows = displayedSummaries.map((item, idx) => [
      idx + 1,
      item.student.nis,
      item.student.nisn || '',
      item.student.name,
      ...activeSubjects.map((s) => {
        const val = item.scores[s.name];
        return val !== null ? val : '';
      }),
      item.filledCount > 0 ? item.total : '',
      item.average !== null ? item.average : '',
      item.predicate,
    ]);
    const avgFooter = [
      '',
      '',
      '',
      'Rata-Rata Kelas',
      ...activeSubjects.map((s) => subjectStats[s.name]?.avg ?? ''),
      displayedOverview.avgTotal ?? '',
      displayedOverview.classAvg ?? '',
      '',
    ];

    const ws = XLSX.utils.aoa_to_sheet([...titleRows, headers, ...bodyRows, avgFooter]);
    ws['!cols'] = [
      { wch: 5 },
      { wch: 14 },
      { wch: 15 },
      { wch: 28 },
      ...activeSubjects.map(() => ({ wch: 16 })),
      { wch: 13 },
      { wch: 12 },
      { wch: 10 },
    ];
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Rekap_Nilai_Semester');
    const safeClass = (currentClass?.name || 'Kelas').replace(/[^A-Za-z0-9_-]/g, '_');
    XLSX.writeFile(wb, `Rekap_Raport_Semester_${safeClass}.xlsx`);
  }

  function handleExportRekapPdf() {
    if (displayedSummaries.length === 0) return;
    const doc = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
    doc.setFontSize(13);
    doc.setFont('helvetica', 'bold');
    doc.text(
      `REKAP NILAI RAPORT SEMESTER — ${stsSettings.schoolName || 'Sekolah'}`,
      14,
      14
    );
    doc.setFontSize(9);
    doc.setFont('helvetica', 'normal');
    doc.text(
      `Kelas: ${currentClass?.name || '-'}   |   Wali Kelas: ${homeroomName}   |   Tahun Ajaran: ${selectedAcademicYear}   |   ${selectedSemester}`,
      14,
      20
    );

    const head = [
      [
        'No',
        'NIS',
        'NISN',
        'Nama Siswa',
        ...activeSubjects.map((s) => `${s.code}\n(${s.kkm})`),
        'Jml',
        'Rata2',
        'Pred',
      ],
    ];
    const body = displayedSummaries.map((item, idx) => [
      String(idx + 1),
      item.student.nis,
      item.student.nisn || '—',
      item.student.name,
      ...activeSubjects.map((s) => formatScore(item.scores[s.name])),
      item.filledCount > 0 ? formatScore(item.total) : '—',
      formatScore(item.average),
      item.predicate,
    ]);
    const foot = [
      [
        '',
        '',
        '',
        'Rata-Rata Kelas',
        ...activeSubjects.map((s) => formatScore(subjectStats[s.name]?.avg)),
        formatScore(displayedOverview.avgTotal),
        formatScore(displayedOverview.classAvg),
        '',
      ],
    ];

    autoTable(doc, {
      startY: 25,
      head,
      body,
      foot,
      theme: 'grid',
      styles: { fontSize: 7.2, cellPadding: 1.6, halign: 'center' },
      headStyles: { fillColor: [15, 118, 110], textColor: 255, fontStyle: 'bold' },
      footStyles: { fillColor: [241, 245, 249], textColor: [15, 23, 42], fontStyle: 'bold' },
      columnStyles: {
        0: { cellWidth: 7 },
        1: { cellWidth: 16, halign: 'left' },
        2: { cellWidth: 20, halign: 'left' },
        3: { cellWidth: 34, halign: 'left' },
      },
    });

    const safeClass = (currentClass?.name || 'Kelas').replace(/[^A-Za-z0-9_-]/g, '_');
    doc.save(`Rekap_Raport_Semester_${safeClass}.pdf`);
  }

  function handleExportPeringkatExcel() {
    if (displayedRankedList.length === 0) return;
    const titleRows = [
      [`DATA PERINGKAT KELAS RAPORT SEMESTER — ${(stsSettings.schoolName || 'SEKOLAH').toUpperCase()}`],
      [
        `Kelas: ${currentClass?.name || '-'} | Wali Kelas: ${homeroomName} | Tahun Ajaran: ${selectedAcademicYear} | ${selectedSemester}`,
      ],
      [],
    ];
    const headers = [
      'Peringkat',
      'NIS',
      'NISN',
      'Nama Siswa',
      'Jumlah Nilai',
      'Rata-Rata Nilai',
      'Predikat',
    ];
    const rows = displayedRankedList.map((item) => [
      item.rank !== null ? item.rank : '-',
      item.student.nis,
      item.student.nisn || '',
      item.student.name,
      item.filledCount > 0 ? item.total : '',
      item.average !== null ? item.average : '',
      item.predicate,
    ]);
    const ws = XLSX.utils.aoa_to_sheet([...titleRows, headers, ...rows]);
    ws['!cols'] = [
      { wch: 11 },
      { wch: 15 },
      { wch: 16 },
      { wch: 30 },
      { wch: 14 },
      { wch: 16 },
      { wch: 10 },
    ];
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Peringkat_Kelas');
    const safeClass = (currentClass?.name || 'Kelas').replace(/[^A-Za-z0-9_-]/g, '_');
    XLSX.writeFile(wb, `Peringkat_Kelas_${safeClass}.xlsx`);
  }

  function handleExportPeringkatPdf() {
    if (displayedRankedList.length === 0) return;
    const doc = new jsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4' });
    doc.setFontSize(13);
    doc.setFont('helvetica', 'bold');
    doc.text(
      `DATA PERINGKAT KELAS — ${stsSettings.schoolName || 'Sekolah'}`,
      14,
      15
    );
    doc.setFontSize(9);
    doc.setFont('helvetica', 'normal');
    doc.text(
      `Kelas: ${currentClass?.name || '-'}  |  Wali Kelas: ${homeroomName}  |  ${selectedAcademicYear} (${selectedSemester})`,
      14,
      21
    );

    autoTable(doc, {
      startY: 27,
      head: [['Peringkat', 'NIS', 'NISN', 'Nama Siswa', 'Jumlah Nilai', 'Rata-Rata', 'Predikat']],
      body: displayedRankedList.map((item) => [
        item.rank !== null ? `#${item.rank}` : '—',
        item.student.nis,
        item.student.nisn || '—',
        item.student.name,
        item.filledCount > 0 ? formatScore(item.total) : '—',
        formatScore(item.average),
        item.predicate,
      ]),
      theme: 'grid',
      styles: { fontSize: 8, cellPadding: 2, halign: 'center' },
      headStyles: { fillColor: [180, 83, 9], textColor: 255, fontStyle: 'bold' },
      columnStyles: {
        1: { halign: 'left' },
        2: { halign: 'left' },
        3: { halign: 'left' },
      },
    });

    const safeClass = (currentClass?.name || 'Kelas').replace(/[^A-Za-z0-9_-]/g, '_');
    doc.save(`Peringkat_Kelas_${safeClass}.pdf`);
  }

  const sectionTitle =
    section === 'input'
      ? 'Raport-Semester — Input Data Nilai'
      : section === 'rekap'
      ? 'Raport-Semester — Rekap Nilai'
      : 'Raport-Semester — Data Peringkat Kelas';

  const sectionDescription =
    section === 'input'
      ? `Pengisian nilai raport semester untuk ${activeSubjects.length} mata pelajaran sesuai urutan kurikulum.`
      : section === 'rekap'
      ? `Rekapitulasi nilai raport semester seluruh ${activeSubjects.length} mata pelajaran beserta jumlah nilai, rata-rata, dan ketuntasan KKM.`
      : `Pemeringkatan siswa dalam kelas berdasarkan rata-rata nilai dan jumlah nilai raport semester.`;

  const topThree = useMemo(
    () => fullRankedList.filter((item) => item.rank !== null && item.rank <= 3).slice(0, 3),
    [fullRankedList]
  );

  return (
    <div className="space-y-5">
      {/* Header + Filter Controls */}
      <div className="print:hidden bg-gradient-to-r from-teal-50/90 via-white to-emerald-50/80 border border-teal-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
        <div className="border-b border-teal-200/60 pb-4">
          <div className="flex flex-wrap items-center gap-2">
            <h2 className="text-xl font-bold text-slate-900">{sectionTitle}</h2>
            <span className="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded-lg bg-teal-50 text-teal-800 border border-teal-200 font-mono tabular-nums">
              <BookOpen className="w-3.5 h-3.5 text-teal-600" />
              {activeSubjects.length} Mata Pelajaran
            </span>
          </div>
          <p className="text-sm text-slate-600 mt-1">{sectionDescription}</p>
        </div>

        {/* Action buttons per section */}
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="text-xs text-slate-600 flex flex-wrap items-center gap-x-3 gap-y-1">
            <span>
              Kelas: <strong className="text-slate-900">{currentClass?.name || '—'}</strong>
            </span>
            <span>·</span>
            <span>
              Wali Kelas: <strong className="text-slate-900">{homeroomName}</strong>
            </span>
            <span>·</span>
            <span>
              Susunan Mapel:{' '}
              <strong className="text-teal-800">
                {activeSubjects.length} Mata Pelajaran{' '}
                {isPakActiveForCurrentClass ? '(Termasuk PAK)' : 'Standar'}
              </strong>
            </span>
            {!isReadOnly && selectedClassId && (
              <>
                <span>·</span>
                <button
                  type="button"
                  disabled={savingPakClassId !== null}
                  onClick={() => void handleTogglePakClass(selectedClassId, !isPakActiveForCurrentClass)}
                  title={
                    isPakActiveForCurrentClass
                      ? 'Klik untuk menonaktifkan Kolom 12 (PAK) pada kelas ini'
                      : 'Klik untuk mengaktifkan Kolom 12 (PAK) pada kelas ini'
                  }
                  className={`inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md border text-[11px] font-semibold transition-colors cursor-pointer disabled:opacity-60 ${
                    isPakActiveForCurrentClass
                      ? 'bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100'
                      : 'bg-amber-50 text-amber-800 border-amber-200 hover:bg-amber-100'
                  }`}
                >
                  <span>Kolom 12 (PAK): {isPakActiveForCurrentClass ? 'Aktif' : 'Tidak Aktif'}</span>
                  <span
                    className={`px-1.5 py-0.5 rounded text-[10px] font-bold text-white ${
                      isPakActiveForCurrentClass ? 'bg-emerald-600' : 'bg-teal-600'
                    }`}
                  >
                    {savingPakClassId === selectedClassId
                      ? '...'
                      : isPakActiveForCurrentClass
                      ? 'Nonaktifkan'
                      : 'Aktifkan'}
                  </span>
                </button>
              </>
            )}
          </div>

          <div className="flex flex-wrap items-center gap-2">
            {!isReadOnly && (
              <button
                type="button"
                onClick={() => setShowColumnSettings((prev) => !prev)}
                className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-teal-800 bg-teal-50 hover:bg-teal-100 border border-teal-200 rounded-xl cursor-pointer"
              >
                <Settings2 className="w-3.5 h-3.5" />
                Atur Kolom ({expectedSubjectCount} Mapel)
              </button>
            )}
            {section === 'input' && !isReadOnly && (
              <>
                <button
                  type="button"
                  onClick={handleDownloadTemplate}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-xl cursor-pointer"
                >
                  <Download className="w-3.5 h-3.5 text-teal-600" />
                  Template Excel (.xlsx)
                </button>
                <button
                  type="button"
                  onClick={() => fileInputRef.current?.click()}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-xl cursor-pointer"
                >
                  <Upload className="w-3.5 h-3.5 text-indigo-600" />
                  Import Excel
                </button>
                <input
                  ref={fileInputRef}
                  type="file"
                  accept=".xlsx,.xls,.csv"
                  onChange={handleImportExcel}
                  className="hidden"
                />
                {dirtyStudentIds.size > 0 && (
                  <button
                    type="button"
                    onClick={handleResetDrafts}
                    className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-xl cursor-pointer"
                  >
                    <RotateCcw className="w-3.5 h-3.5 text-amber-600" />
                    Reset ({dirtyStudentIds.size})
                  </button>
                )}
                <button
                  type="button"
                  disabled={saving || activeSubjects.length === 0 || allClassStudents.length === 0}
                  onClick={() => void handleSaveAll()}
                  className="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-teal-600 to-emerald-600 hover:from-teal-700 hover:to-emerald-700 rounded-xl shadow-xs disabled:opacity-50 cursor-pointer"
                >
                  {saving ? (
                    <RefreshCw className="w-3.5 h-3.5 animate-spin" />
                  ) : (
                    <Save className="w-3.5 h-3.5" />
                  )}
                  {saving ? 'Menyimpan...' : 'Simpan Nilai'}
                </button>
                <button
                  type="button"
                  disabled={deletingAll}
                  onClick={() => {
                    setDeleteAllScope('all');
                    setShowDeleteAllModal(true);
                  }}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-xl shadow-xs disabled:opacity-50 cursor-pointer"
                >
                  <Trash2 className="w-3.5 h-3.5" />
                  Hapus Data Semua
                </button>
              </>
            )}

            {section === 'rekap' && (
              <>
                <button
                  type="button"
                  disabled={displayedSummaries.length === 0}
                  onClick={handleExportRekapExcel}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl disabled:opacity-50 cursor-pointer"
                >
                  <FileSpreadsheet className="w-3.5 h-3.5" />
                  Export Excel (.xlsx)
                </button>
                <button
                  type="button"
                  disabled={displayedSummaries.length === 0}
                  onClick={handleExportRekapPdf}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-teal-600 to-emerald-600 hover:from-teal-700 hover:to-emerald-700 rounded-xl shadow-xs disabled:opacity-50 cursor-pointer"
                >
                  <FileText className="w-3.5 h-3.5" />
                  Export PDF
                </button>
              </>
            )}

            {section === 'peringkat' && (
              <>
                <button
                  type="button"
                  disabled={displayedRankedList.length === 0}
                  onClick={handleExportPeringkatExcel}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl disabled:opacity-50 cursor-pointer"
                >
                  <FileSpreadsheet className="w-3.5 h-3.5" />
                  Export Excel (.xlsx)
                </button>
                <button
                  type="button"
                  disabled={displayedRankedList.length === 0}
                  onClick={handleExportPeringkatPdf}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-amber-600 to-orange-600 hover:from-amber-700 hover:to-orange-700 rounded-xl shadow-xs disabled:opacity-50 cursor-pointer"
                >
                  <FileText className="w-3.5 h-3.5" />
                  Export PDF
                </button>
              </>
            )}
          </div>
        </div>

        {/* Panel Pengaturan Urutan Kolom 1-11 & Kolom 12 (PAK) */}
        {showColumnSettings && !isReadOnly && (
          <div
            ref={columnSettingsRef}
            className="bg-white/95 border border-teal-200 rounded-xl p-4 space-y-4 shadow-xs"
          >
            {/* Bagian 1: Pengaturan Urutan Kolom 1–11 */}
            <div className="space-y-3">
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                  <div className="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                    <ListOrdered className="w-4 h-4 text-teal-600" />
                    Atur Urutan Kolom Mata Pelajaran (1–{visibleDraftOrder.length})
                  </div>
                  <p className="text-[11px] text-slate-600 mt-0.5">
                    Pilih nomor posisi <strong>1–{visibleDraftOrder.length}</strong> atau gunakan tombol naik/turun untuk menyusun urutan kolom pada Tabel Input Nilai, Rekap Nilai, dan Export.
                  </p>
                </div>
                <div className="flex items-center gap-2">
                  {isOrderDirty && (
                    <span className="px-2 py-0.5 text-[11px] font-semibold rounded-md bg-amber-50 text-amber-800 border border-amber-200">
                      Urutan belum disimpan
                    </span>
                  )}
                  <button
                    type="button"
                    onClick={() => setShowColumnSettings(false)}
                    aria-label="Tutup pengaturan kolom"
                    className="p-1 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-lg cursor-pointer"
                  >
                    <X className="w-4 h-4" />
                  </button>
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-2">
                {visibleDraftOrder.map((code, idx) => {
                  const spec = subjectSpecMap.get(code.toUpperCase());
                  const pos = idx + 1;
                  const totalSlots = visibleDraftOrder.length;
                  return (
                    <div
                      key={code}
                      className="flex items-center justify-between gap-2 px-2.5 py-2 rounded-lg border border-slate-200 bg-slate-50/70"
                    >
                      <div className="flex items-center gap-2 min-w-0">
                        <span className="w-6 h-6 rounded-md bg-teal-600 text-white text-[11px] font-bold font-mono tabular-nums flex items-center justify-center shrink-0">
                          {pos}
                        </span>
                        <div className="min-w-0">
                          <div className="text-xs font-bold text-slate-900 truncate">
                            {spec?.code || code}
                          </div>
                          <div
                            className="text-[11px] text-slate-600 truncate"
                            title={spec?.name || code}
                          >
                            {spec?.name || code}
                          </div>
                        </div>
                      </div>

                      <div className="flex items-center gap-1 shrink-0">
                        <select
                          aria-label={`Urutan kolom ${spec?.name || code}`}
                          value={pos}
                          disabled={savingOrder}
                          onChange={(e) => handleMoveSubjectOrder(code, Number(e.target.value))}
                          className="px-1.5 py-1 text-[11px] font-mono font-bold bg-white border border-slate-300 rounded-md text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-500/30 cursor-pointer"
                        >
                          {Array.from({ length: totalSlots }, (_, slotIdx) => (
                            <option key={slotIdx + 1} value={slotIdx + 1}>
                              #{slotIdx + 1}
                            </option>
                          ))}
                        </select>
                        <button
                          type="button"
                          disabled={savingOrder || idx === 0}
                          onClick={() => handleMoveSubjectOrder(code, pos - 1)}
                          title="Geser ke posisi lebih awal"
                          aria-label={`Geser naik ${spec?.name || code}`}
                          className="p-1 rounded-md border border-slate-200 bg-white text-slate-600 hover:bg-teal-50 hover:text-teal-700 disabled:opacity-35 cursor-pointer"
                        >
                          <ArrowUp className="w-3.5 h-3.5" />
                        </button>
                        <button
                          type="button"
                          disabled={savingOrder || idx === totalSlots - 1}
                          onClick={() => handleMoveSubjectOrder(code, pos + 1)}
                          title="Geser ke posisi berikutnya"
                          aria-label={`Geser turun ${spec?.name || code}`}
                          className="p-1 rounded-md border border-slate-200 bg-white text-slate-600 hover:bg-teal-50 hover:text-teal-700 disabled:opacity-35 cursor-pointer"
                        >
                          <ArrowDown className="w-3.5 h-3.5" />
                        </button>
                      </div>
                    </div>
                  );
                })}
              </div>

              <div className="flex flex-wrap items-center justify-between gap-2 pt-1 border-t border-slate-200/80">
                <div className="text-[11px] text-slate-500 truncate">
                  Pratinjau urutan:{' '}
                  <span className="font-mono font-semibold text-teal-800">
                    {visibleDraftOrder.map((c, i) => `${i + 1}.${c}`).join(' · ')}
                  </span>
                </div>
                <div className="flex flex-wrap items-center gap-2 shrink-0">
                  <button
                    type="button"
                    disabled={savingOrder || isDefaultOrderSelected}
                    onClick={handleResetSubjectOrder}
                    className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 rounded-lg disabled:opacity-50 cursor-pointer"
                  >
                    <RotateCcw className="w-3.5 h-3.5" />
                    Reset Standar (1–11)
                  </button>
                  <button
                    type="button"
                    disabled={savingOrder || !isOrderDirty}
                    onClick={() => void handleSaveSubjectOrder()}
                    className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-teal-600 hover:bg-teal-700 rounded-lg shadow-xs disabled:opacity-50 cursor-pointer"
                  >
                    {savingOrder ? (
                      <RefreshCw className="w-3.5 h-3.5 animate-spin" />
                    ) : (
                      <Save className="w-3.5 h-3.5" />
                    )}
                    {savingOrder ? 'Menyimpan Urutan...' : 'Simpan Urutan Kolom'}
                  </button>
                </div>
              </div>
            </div>

            {/* Bagian 2: Pengaturan Kolom 12 (PAK) Per Kelas */}
            <div className="pt-3 border-t border-emerald-200/80 space-y-3">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <div className="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                    <BookOpen className="w-4 h-4 text-emerald-600" />
                    Fungsi Khusus Kolom 12: PAK — Pendidikan Agama Kristen
                  </div>
                  <p className="text-[11px] text-slate-600 mt-0.5">
                    Hanya kelas yang disetel <strong>Aktif</strong> yang akan menampilkan kolom ke-12 (<strong>PAK</strong>) pada tabel Raport-Semester dan ikut ditayangkan di Analisis Nilai TKA.
                  </p>
                </div>
                <span className="px-2.5 py-0.5 text-[11px] font-semibold rounded-md bg-emerald-50 text-emerald-800 border border-emerald-200 font-mono">
                  {pakClassIds.filter((id) => classes.some((c) => c.id === id)).length} / {classes.length} Kelas Aktif
                </span>
              </div>
              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                {classes.map((cls) => {
                  const isClsPakActive = pakClassIds.includes(cls.id);
                  const isCurrent = cls.id === selectedClassId;
                  const isUpdatingThis = savingPakClassId === cls.id;
                  return (
                    <div
                      key={cls.id}
                      className={`flex items-center justify-between gap-2 px-2.5 py-2 rounded-lg border text-xs ${
                        isCurrent
                          ? 'border-teal-300 bg-teal-50/50'
                          : 'border-slate-200 bg-slate-50/50'
                      }`}
                    >
                      <div className="min-w-0">
                        <div className="font-semibold text-slate-800 truncate">
                          {cls.name}
                          {isCurrent && (
                            <span className="ml-1 text-[10px] font-bold text-teal-700">
                              (Dipilih)
                            </span>
                          )}
                        </div>
                        <div className="text-[10px] text-slate-500">
                          {isClsPakActive ? '12 Kolom (PAK Aktif)' : '11 Kolom Standar'}
                        </div>
                      </div>
                      <div className="inline-flex rounded-lg bg-white p-0.5 border border-slate-200 shrink-0">
                        <button
                          type="button"
                          disabled={savingPakClassId !== null}
                          onClick={() => void handleTogglePakClass(cls.id, true)}
                          className={`px-2 py-0.5 text-[11px] font-bold rounded-md transition-colors cursor-pointer disabled:opacity-60 ${
                            isClsPakActive
                              ? 'bg-emerald-600 text-white'
                              : 'text-slate-600 hover:text-slate-900'
                          }`}
                        >
                          {isUpdatingThis && !isClsPakActive ? '...' : 'Aktif'}
                        </button>
                        <button
                          type="button"
                          disabled={savingPakClassId !== null}
                          onClick={() => void handleTogglePakClass(cls.id, false)}
                          className={`px-2 py-0.5 text-[11px] font-bold rounded-md transition-colors cursor-pointer disabled:opacity-60 ${
                            !isClsPakActive
                              ? 'bg-rose-600 text-white'
                              : 'text-slate-600 hover:text-slate-900'
                          }`}
                        >
                          {isUpdatingThis && isClsPakActive ? '...' : 'Nonaktif'}
                        </button>
                      </div>
                    </div>
                  );
                })}
              </div>
            </div>
          </div>
        )}

        {/* Filter Controls */}
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-1">
          <div>
            <label className="block text-[11px] font-semibold text-slate-600 mb-1">
              Tingkat {lockClassSelection && <Lock className="inline w-3 h-3 text-amber-600 ml-0.5" />}
            </label>
            <select
              value={effectiveGradeLevel}
              disabled={lockClassSelection}
              onChange={(e) => setSelectedGradeLevel(e.target.value)}
              className="w-full px-3 py-2 text-xs font-medium bg-white border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-500/30 disabled:bg-slate-100 disabled:text-slate-500"
            >
              {gradeLevelOptions.length === 0 ? (
                <option value="">Belum ada tingkat</option>
              ) : (
                gradeLevelOptions.map((lvl) => (
                  <option key={lvl} value={lvl}>
                    Tingkat {lvl}
                  </option>
                ))
              )}
            </select>
          </div>

          <div>
            <label className="block text-[11px] font-semibold text-slate-600 mb-1">
              Kelas {lockClassSelection && <Lock className="inline w-3 h-3 text-amber-600 ml-0.5" />}
            </label>
            <select
              value={selectedClassId}
              disabled={lockClassSelection}
              onChange={(e) => setSelectedClassId(e.target.value)}
              className="w-full px-3 py-2 text-xs font-medium bg-white border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-500/30 disabled:bg-slate-100 disabled:text-slate-500"
            >
              {classesInGrade.length === 0 ? (
                <option value="">Tidak ada kelas</option>
              ) : (
                classesInGrade.map((cls) => (
                  <option key={cls.id} value={cls.id}>
                    {cls.name}
                  </option>
                ))
              )}
            </select>
          </div>

          <div>
            <label className="block text-[11px] font-semibold text-slate-600 mb-1">
              Pilih Nama Siswa{' '}
              {lockStudentSelection && <Lock className="inline w-3 h-3 text-amber-600 ml-0.5" />}
            </label>
            <select
              value={selectedStudentId}
              disabled={lockStudentSelection}
              onChange={(e) => setSelectedStudentId(e.target.value)}
              className="w-full px-3 py-2 text-xs font-medium bg-white border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-500/30 disabled:bg-slate-100 disabled:text-slate-500"
            >
              {!lockStudentSelection && (
                <option value="ALL">Semua Siswa ({allClassStudents.length})</option>
              )}
              {allClassStudents.map((stu) => (
                <option key={stu.id} value={stu.id}>
                  {stu.name} ({stu.nis})
                </option>
              ))}
            </select>
          </div>
        </div>
      </div>

      {/* Feedback Banner */}
      {feedback && (
        <div
          className={`flex items-start gap-2.5 p-3.5 rounded-xl border text-xs font-medium ${
            feedback.type === 'success'
              ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
              : feedback.type === 'error'
              ? 'bg-rose-50 border-rose-200 text-rose-800'
              : 'bg-sky-50 border-sky-200 text-sky-800'
          }`}
        >
          {feedback.type === 'success' ? (
            <CheckCircle2 className="w-4 h-4 shrink-0 mt-0.5 text-emerald-600" />
          ) : (
            <AlertCircle className="w-4 h-4 shrink-0 mt-0.5" />
          )}
          <span className="flex-1">{feedback.text}</span>
          <button
            type="button"
            onClick={() => setFeedback(null)}
            className="text-xs font-semibold opacity-70 hover:opacity-100 cursor-pointer"
          >
            Tutup
          </button>
        </div>
      )}

      {/* Info when < expected subjects configured in Data Mata Pelajaran */}
      {activeSubjects.length > 0 && activeSubjects.length < expectedSubjectCount && !isReadOnly && (
        <div className="bg-amber-50/80 border border-amber-200 rounded-xl px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-xs text-amber-900">
          <div className="flex items-center gap-2">
            <AlertCircle className="w-4 h-4 text-amber-600 shrink-0" />
            <span>
              Saat ini terdapat <strong>{activeSubjects.length} dari {expectedSubjectCount}</strong> mata pelajaran aktif di menu{' '}
              <strong>Mata Pelajaran</strong>. Kolom nilai otomatis menyesuaikan daftar dari Data Mata Pelajaran.
            </span>
          </div>
          {onNavigate && (
            <button
              type="button"
              onClick={() => onNavigate('mapel')}
              className="px-3 py-1 font-semibold bg-white border border-amber-300 text-amber-800 hover:bg-amber-100 rounded-lg cursor-pointer"
            >
              Kelola Mata Pelajaran
            </button>
          )}
        </div>
      )}

      {/* Read-only notice for student portal on Input */}
      {isReadOnly && section === 'input' && (
        <div className="bg-sky-50 border border-sky-200 rounded-xl px-4 py-3 flex items-center gap-2.5 text-xs text-sky-900">
          <Lock className="w-4 h-4 text-sky-600 shrink-0" />
          <span>
            Mode lihat saja untuk Portal Peserta Didik. Anda dapat melihat nilai dan peringkat Anda pada menu{' '}
            <strong>Rekap Nilai</strong> atau <strong>Data Peringkat Kelas</strong>.
          </span>
        </div>
      )}

      {/* Empty states */}
      {activeSubjects.length === 0 ? (
        <div className="bg-white border border-slate-200 rounded-2xl p-10 text-center space-y-3">
          <BookOpen className="w-10 h-10 text-teal-500 mx-auto" />
          <h3 className="text-base font-bold text-slate-900">
            Data Mata Pelajaran Belum Tersedia
          </h3>
          <p className="text-xs text-slate-600 max-w-md mx-auto">
            Tambahkan hingga {expectedSubjectCount} mata pelajaran aktif di menu <strong>Mata Pelajaran</strong> agar tabel Raport-Semester menampilkan daftar mata pelajaran secara otomatis.
          </p>
          {!isReadOnly && onNavigate && (
            <button
              type="button"
              onClick={() => onNavigate('mapel')}
              className="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-white bg-teal-600 hover:bg-teal-700 rounded-xl cursor-pointer"
            >
              Buka Data Mata Pelajaran
            </button>
          )}
        </div>
      ) : allClassStudents.length === 0 ? (
        <div className="bg-white border border-slate-200 rounded-2xl p-10 text-center space-y-2">
          <GraduationCap className="w-10 h-10 text-slate-400 mx-auto" />
          <h3 className="text-base font-bold text-slate-900">Belum Ada Siswa Aktif di Kelas Ini</h3>
          <p className="text-xs text-slate-500">
            Pilih kelas lain atau tambahkan siswa aktif di menu Data Siswa.
          </p>
        </div>
      ) : (
        <>
          {/* SECTION 1: INPUT DATA NILAI */}
          {section === 'input' && (
            <div className="bg-white border border-slate-200/90 rounded-2xl shadow-xs overflow-hidden">
              <div className="px-5 py-3.5 bg-slate-50/80 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                <div>
                  <h3 className="text-sm font-bold text-slate-900">
                    Tabel Input Nilai Raport Semester ({activeSubjects.length} Mata Pelajaran)
                  </h3>
                  <p className="text-[11px] text-slate-500 mt-0.5">
                    Masukkan nilai rentang 0–100. Nilai di bawah KKM ditandai merah secara otomatis.
                  </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                  {!isReadOnly && (
                    <button
                      type="button"
                      onClick={openColumnSettingsPanel}
                      className="inline-flex items-center gap-1.5 px-2.5 py-1 text-[11px] font-semibold text-teal-800 bg-teal-50 hover:bg-teal-100 border border-teal-200 rounded-lg cursor-pointer"
                    >
                      <ListOrdered className="w-3.5 h-3.5" />
                      Atur Urutan Kolom (1–{activeSubjects.length})
                    </button>
                  )}
                  {dirtyStudentIds.size > 0 && (
                    <span className="px-2.5 py-1 text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 rounded-md">
                      {dirtyStudentIds.size} siswa belum disimpan
                    </span>
                  )}
                </div>
              </div>

              <div className="overflow-x-auto gradebook-scroll">
                <table className="w-full text-xs border-collapse">
                  <thead>
                    <tr className="bg-teal-50/80 border-b border-teal-200 text-slate-800">
                      <th className="px-3 py-2.5 text-center font-bold border-r border-teal-200 w-10">
                        No
                      </th>
                      <th className="px-3 py-2.5 text-left font-bold border-r border-teal-200 min-w-[95px] whitespace-nowrap">
                        NIS
                      </th>
                      <th className="px-3 py-2.5 text-left font-bold border-r border-teal-200 min-w-[115px] whitespace-nowrap">
                        NISN
                      </th>
                      <th className="px-3 py-2.5 text-left font-bold border-r border-teal-200 min-w-[190px] whitespace-nowrap">
                        Nama Siswa
                      </th>
                      {activeSubjects.map((subj, idx) => (
                        <th
                          key={subj.key}
                          className="px-2 py-2.5 text-center font-bold border-r border-slate-200 min-w-[78px] bg-slate-50/90"
                          title={`${idx + 1}. ${subj.name} (KKM ${subj.kkm})`}
                        >
                          <div className="text-[11px] font-mono font-bold text-teal-800 whitespace-nowrap">
                            {idx + 1}. {subj.code}
                          </div>
                          <div className="text-[10px] font-normal text-slate-500 mt-0.5 font-mono whitespace-nowrap">
                            KKM {subj.kkm}
                          </div>
                        </th>
                      ))}
                      <th className="px-3 py-2.5 text-center font-bold border-r border-slate-200 bg-indigo-50/70 text-indigo-900 min-w-[78px]">
                        Jumlah
                      </th>
                      <th className="px-3 py-2.5 text-center font-bold border-r border-slate-200 bg-emerald-50/70 text-emerald-900 min-w-[82px]">
                        Rata-Rata
                      </th>
                      <th className="px-3 py-2.5 text-center font-bold bg-slate-50 text-slate-800 min-w-[70px]">
                        Predikat
                      </th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-200">
                    {displayedStudents.map((stu, idx) => {
                      const summary = summaryByStudentId[stu.id];
                      const rowDraft = draftScores[stu.id] || {};
                      const isDirty = dirtyStudentIds.has(stu.id);
                      return (
                        <tr
                          key={stu.id}
                          className={`hover:bg-teal-50/30 transition-colors ${
                            isDirty ? 'bg-amber-50/30' : 'bg-white'
                          }`}
                        >
                          <td className="px-3 py-2 text-center font-mono tabular-nums text-slate-500 border-r border-slate-200">
                            {idx + 1}
                          </td>
                          <td className="px-3 py-2 font-mono tabular-nums text-slate-600 border-r border-slate-200 whitespace-nowrap">
                            {stu.nis}
                          </td>
                          <td className="px-3 py-2 font-mono tabular-nums text-slate-600 border-r border-slate-200 whitespace-nowrap">
                            {stu.nisn || '—'}
                          </td>
                          <td className="px-3 py-2 font-semibold text-slate-900 border-r border-slate-200 whitespace-nowrap">
                            {stu.name}
                          </td>
                          {activeSubjects.map((subj) => {
                            const val = rowDraft[subj.name];
                            const displayVal = val !== null && val !== undefined ? String(val) : '';
                            const isBelowKkm = typeof val === 'number' && val < subj.kkm;
                            const isHigh = typeof val === 'number' && val >= 90;
                            return (
                              <td key={subj.key} className="px-1.5 py-1.5 border-r border-slate-200 text-center">
                                <input
                                  type="number"
                                  min={0}
                                  max={100}
                                  step="0.01"
                                  disabled={isReadOnly}
                                  value={displayVal}
                                  onChange={(e) => handleScoreChange(stu.id, subj.name, e.target.value)}
                                  placeholder="—"
                                  className={`w-full max-w-[66px] mx-auto px-1.5 py-1.5 text-center font-mono tabular-nums text-xs rounded-lg border focus:outline-none focus:ring-2 focus:ring-teal-500/30 disabled:bg-slate-100 disabled:text-slate-500 ${
                                    isBelowKkm
                                      ? 'border-rose-300 bg-rose-50/70 text-rose-700 font-semibold'
                                      : isHigh
                                      ? 'border-emerald-300 bg-emerald-50/50 text-emerald-700 font-semibold'
                                      : 'border-slate-200 bg-white text-slate-800'
                                  }`}
                                />
                              </td>
                            );
                          })}
                          <td className="px-3 py-2 text-center font-mono tabular-nums font-semibold text-indigo-800 border-r border-slate-200 bg-indigo-50/20">
                            {summary && summary.filledCount > 0 ? formatScore(summary.total) : '—'}
                          </td>
                          <td className="px-3 py-2 text-center font-mono tabular-nums font-bold text-emerald-800 border-r border-slate-200 bg-emerald-50/20">
                            {summary ? formatScore(summary.average) : '—'}
                          </td>
                          <td className="px-3 py-2 text-center">
                            <span
                              className={`inline-block px-2 py-0.5 text-[11px] font-bold rounded-md border ${predicateBadgeClass(
                                summary?.predicate || '—'
                              )}`}
                            >
                              {summary?.predicate || '—'}
                            </span>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>

              <div className="px-5 py-3 bg-slate-50/70 border-t border-slate-200">
                <div className="text-[11px] font-semibold text-slate-600 mb-1.5">
                  Keterangan Kode Mata Pelajaran:
                </div>
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-4 gap-y-1 text-[11px] text-slate-700">
                  {activeSubjects.map((subj, idx) => (
                    <div key={subj.key} className="truncate" title={subj.name}>
                      <span className="font-mono font-bold text-teal-800">
                        {idx + 1}. {subj.code}
                      </span>{' '}
                      <span className="text-slate-400">—</span> {subj.name}
                    </div>
                  ))}
                </div>
              </div>
            </div>
          )}

          {/* SECTION 2: REKAP NILAI */}
          {section === 'rekap' && (
            <div className="space-y-5">
              {/* KPI Summary Cards */}
              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div className="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs">
                  <div className="text-xs font-medium text-slate-500">Siswa Sudah Dinilai</div>
                  <div className="mt-1.5 text-2xl font-bold text-slate-900 font-mono tabular-nums">
                    {classOverview.assessedCount}{' '}
                    <span className="text-sm font-medium text-slate-400">
                      / {classOverview.totalStudents}
                    </span>
                  </div>
                  <div className="mt-1 text-[11px] text-slate-500">
                    Kelas {currentClass?.name || '—'}
                  </div>
                </div>

                <div className="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs">
                  <div className="text-xs font-medium text-slate-500">Rata-Rata Kelas</div>
                  <div className="mt-1.5 text-2xl font-bold text-teal-700 font-mono tabular-nums">
                    {formatScore(classOverview.classAvg)}
                  </div>
                  <div className="mt-1 text-[11px] text-slate-500">
                    Predikat Kelas: <strong>{computePredicate(classOverview.classAvg, avgKkmClass)}</strong>
                  </div>
                </div>

                <div className="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs">
                  <div className="text-xs font-medium text-slate-500">Rata-Rata Tertinggi</div>
                  <div className="mt-1.5 text-2xl font-bold text-emerald-700 font-mono tabular-nums">
                    {formatScore(classOverview.topStudent?.average)}
                  </div>
                  <div className="mt-1 text-[11px] text-slate-600 truncate">
                    {classOverview.topStudent ? classOverview.topStudent.student.name : 'Belum ada nilai'}
                  </div>
                </div>

                <div className="bg-white border border-slate-200 rounded-2xl p-4 shadow-xs">
                  <div className="text-xs font-medium text-slate-500">Mata Pelajaran Aktif</div>
                  <div className="mt-1.5 text-2xl font-bold text-indigo-700 font-mono tabular-nums">
                    {activeSubjects.length}{' '}
                    <span className="text-sm font-medium text-slate-400">
                      / {activeSubjects.length}
                    </span>
                  </div>
                  <div className="mt-1 text-[11px] text-slate-500">
                    Rata-Rata KKM: <strong className="font-mono">{avgKkmClass}</strong>
                  </div>
                </div>
              </div>

              {/* Matrix Table */}
              <div className="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
                <div className="px-5 py-3.5 bg-slate-50/80 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <h3 className="text-sm font-bold text-slate-900">
                      Rekapitulasi Nilai Raport Semester ({activeSubjects.length} Mata Pelajaran)
                    </h3>
                    <p className="text-[11px] text-slate-500 mt-0.5">
                      Menampilkan nilai per mata pelajaran dari Data Mata Pelajaran, jumlah nilai, rata-rata, dan ketuntasan KKM.
                    </p>
                  </div>
                </div>

                <div className="overflow-x-auto gradebook-scroll">
                  <table className="w-full text-xs border-collapse">
                    <thead>
                      <tr className="bg-emerald-50/80 border-b border-emerald-200 text-slate-800">
                        <th className="px-3 py-2.5 text-center font-bold border-r border-emerald-200 w-10">
                          No
                        </th>
                        <th className="px-3 py-2.5 text-left font-bold border-r border-emerald-200 min-w-[95px] whitespace-nowrap">
                          NIS
                        </th>
                        <th className="px-3 py-2.5 text-left font-bold border-r border-emerald-200 min-w-[115px] whitespace-nowrap">
                          NISN
                        </th>
                        <th className="px-3 py-2.5 text-left font-bold border-r border-emerald-200 min-w-[185px] whitespace-nowrap">
                          Nama Siswa
                        </th>
                        {activeSubjects.map((subj, idx) => (
                          <th
                            key={subj.key}
                            className="px-2 py-2.5 text-center font-bold border-r border-slate-200 min-w-[74px] bg-slate-50/90"
                            title={`${idx + 1}. ${subj.name} (KKM ${subj.kkm})`}
                          >
                            <div className="text-[11px] font-mono font-bold text-emerald-800 whitespace-nowrap">
                              {idx + 1}. {subj.code}
                            </div>
                            <div className="text-[10px] font-normal text-slate-500 mt-0.5 font-mono whitespace-nowrap">
                              KKM {subj.kkm}
                            </div>
                          </th>
                        ))}
                        <th className="px-3 py-2.5 text-center font-bold border-r border-slate-200 bg-indigo-50/70 text-indigo-900 min-w-[82px]">
                          Jumlah Nilai
                        </th>
                        <th className="px-3 py-2.5 text-center font-bold border-r border-slate-200 bg-emerald-50/70 text-emerald-900 min-w-[82px]">
                          Rata-Rata
                        </th>
                        <th className="px-3 py-2.5 text-center font-bold border-r border-slate-200 bg-slate-50 min-w-[70px]">
                          Predikat
                        </th>
                        <th className="px-3 py-2.5 text-center font-bold bg-slate-50 min-w-[115px]">
                          Ketuntasan
                        </th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-200">
                      {displayedSummaries.map((item, idx) => {
                        const statusText =
                          item.filledCount === 0
                            ? 'Belum Ada Nilai'
                            : item.belowKkmCount === 0
                            ? 'Tuntas Semua'
                            : `${item.belowKkmCount} Mapel < KKM`;
                        const statusClass =
                          item.filledCount === 0
                            ? 'bg-slate-50 text-slate-500 border-slate-200'
                            : item.belowKkmCount === 0
                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                            : 'bg-rose-50 text-rose-700 border-rose-200';
                        return (
                          <tr key={item.student.id} className="bg-white hover:bg-emerald-50/30">
                            <td className="px-3 py-2.5 text-center font-mono tabular-nums text-slate-500 border-r border-slate-200">
                              {idx + 1}
                            </td>
                            <td className="px-3 py-2.5 font-mono tabular-nums text-slate-600 border-r border-slate-200 whitespace-nowrap">
                              {item.student.nis}
                            </td>
                            <td className="px-3 py-2.5 font-mono tabular-nums text-slate-600 border-r border-slate-200 whitespace-nowrap">
                              {item.student.nisn || '—'}
                            </td>
                            <td className="px-3 py-2.5 font-semibold text-slate-900 border-r border-slate-200 whitespace-nowrap">
                              {item.student.name}
                            </td>
                            {activeSubjects.map((subj) => {
                              const val = item.scores[subj.name];
                              const colorClass =
                                val === null
                                  ? 'text-slate-300'
                                  : val < subj.kkm
                                  ? 'text-rose-600 font-semibold bg-rose-50/40'
                                  : val >= 90
                                  ? 'text-emerald-700 font-semibold'
                                  : 'text-slate-800';
                              return (
                                <td
                                  key={subj.key}
                                  className={`px-2.5 py-2.5 text-center font-mono tabular-nums border-r border-slate-200 ${colorClass}`}
                                >
                                  {formatScore(val)}
                                </td>
                              );
                            })}
                            <td
                              className="px-3 py-2.5 text-center font-mono tabular-nums font-semibold text-indigo-800 border-r border-slate-200 bg-indigo-50/20"
                              title={
                                item.filledCount > 0
                                  ? `Jumlah dari ${item.filledCount} mapel bernilai angka`
                                  : 'Belum ada nilai angka'
                              }
                            >
                              {item.filledCount > 0 ? formatScore(item.total) : '—'}
                            </td>
                            <td
                              className="px-3 py-2.5 text-center font-mono tabular-nums font-bold text-emerald-800 border-r border-slate-200 bg-emerald-50/20"
                              title={
                                item.filledCount > 0
                                  ? `Rata-rata dari ${item.filledCount} mapel bernilai angka`
                                  : 'Belum ada nilai angka'
                              }
                            >
                              {formatScore(item.average)}
                            </td>
                            <td className="px-3 py-2.5 text-center border-r border-slate-200">
                              <span
                                className={`inline-block px-2 py-0.5 text-[11px] font-bold rounded-md border ${predicateBadgeClass(
                                  item.predicate
                                )}`}
                              >
                                {item.predicate}
                              </span>
                            </td>
                            <td className="px-3 py-2.5 text-center">
                              <span
                                className={`inline-block px-2 py-0.5 text-[11px] font-semibold rounded-md border whitespace-nowrap ${statusClass}`}
                              >
                                {statusText}
                              </span>
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                    <tfoot>
                      <tr className="bg-slate-100/90 border-t-2 border-slate-300 font-bold text-slate-800">
                        <td
                          colSpan={4}
                          className="px-3 py-2.5 text-right border-r border-slate-300"
                        >
                          Rata-Rata Per Mata Pelajaran
                        </td>
                        {activeSubjects.map((subj) => (
                          <td
                            key={subj.key}
                            className="px-2.5 py-2.5 text-center font-mono tabular-nums border-r border-slate-200 text-teal-800"
                          >
                            {formatScore(subjectStats[subj.name]?.avg)}
                          </td>
                        ))}
                        <td
                          className="px-3 py-2.5 text-center font-mono tabular-nums border-r border-slate-200 text-indigo-800"
                          title="Rata-rata Jumlah Nilai (hanya siswa yang memiliki data nilai angka)"
                        >
                          {formatScore(displayedOverview.avgTotal)}
                        </td>
                        <td
                          className="px-3 py-2.5 text-center font-mono tabular-nums border-r border-slate-200 text-emerald-800"
                          title="Rata-rata nilai seluruh baris yang memiliki data angka"
                        >
                          {formatScore(displayedOverview.classAvg)}
                        </td>
                        <td colSpan={2} className="px-3 py-2.5 text-center text-[11px] text-slate-500">
                          {displayedOverview.assessedCount} Siswa Dinilai
                        </td>
                      </tr>
                    </tfoot>
                  </table>
                </div>

                <div className="px-5 py-3 bg-slate-50/70 border-t border-slate-200">
                  <div className="text-[11px] font-semibold text-slate-600 mb-1.5">
                    Keterangan Kode Mata Pelajaran:
                  </div>
                  <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-4 gap-y-1 text-[11px] text-slate-700">
                    {activeSubjects.map((subj, idx) => (
                      <div key={subj.key} className="truncate" title={subj.name}>
                        <span className="font-mono font-bold text-emerald-800">
                          {idx + 1}. {subj.code}
                        </span>{' '}
                        <span className="text-slate-400">—</span> {subj.name}
                      </div>
                    ))}
                  </div>
                </div>
              </div>
            </div>
          )}

          {/* SECTION 3: DATA PERINGKAT KELAS */}
          {section === 'peringkat' && (
            <div className="space-y-5">
              {/* Top 3 Spotlight */}
              {topThree.length > 0 && (
                <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                  {topThree.map((item) => {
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
                          <div className="flex items-center gap-2">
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
                              Peringkat {item.rank}
                            </span>
                            <span
                              className={`px-2 py-0.5 text-[11px] font-bold rounded-md border ${predicateBadgeClass(
                                item.predicate
                              )}`}
                            >
                              Predikat {item.predicate}
                            </span>
                          </div>
                          <div className="text-base font-bold text-slate-900 truncate pt-1">
                            {item.student.name}
                          </div>
                          <div className="text-xs text-slate-500 font-mono">
                            NIS: {item.student.nis} · NISN: {item.student.nisn || '—'}
                          </div>
                        </div>
                        <div className="text-right shrink-0">
                          <div className="text-[11px] text-slate-500">Rata-Rata</div>
                          <div className="text-2xl font-extrabold text-slate-900 font-mono tabular-nums">
                            {formatScore(item.average)}
                          </div>
                          <div className="text-[11px] text-slate-600 font-mono tabular-nums">
                            Total: {formatScore(item.total)}
                          </div>
                        </div>
                      </div>
                    );
                  })}
                </div>
              )}

              {/* Full Ranking Table */}
              <div className="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
                <div className="px-5 py-3.5 bg-slate-50/80 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <h3 className="text-sm font-bold text-slate-900">
                      Daftar Peringkat Kelas {currentClass?.name || ''} — {selectedAcademicYear} ({selectedSemester})
                    </h3>
                    <p className="text-[11px] text-slate-500 mt-0.5">
                      Peringkat diurutkan berdasarkan Rata-Rata Nilai tertinggi (jika sama, dilanjutkan dengan Jumlah Nilai tertinggi).
                    </p>
                  </div>
                  <div className="text-xs text-slate-600 font-mono tabular-nums">
                    Rata-Rata Kelas: <strong className="text-slate-900">{formatScore(classOverview.classAvg)}</strong>
                  </div>
                </div>

                <div className="overflow-x-auto">
                  <table className="w-full text-xs border-collapse">
                    <thead>
                      <tr className="bg-amber-50/80 border-b border-amber-200 text-slate-800">
                        <th className="px-4 py-3 text-center font-bold border-r border-amber-200/70 w-24">
                          Peringkat
                        </th>
                        <th className="px-4 py-3 text-left font-bold border-r border-slate-200 min-w-[100px] whitespace-nowrap">
                          NIS
                        </th>
                        <th className="px-4 py-3 text-left font-bold border-r border-slate-200 min-w-[115px] whitespace-nowrap">
                          NISN
                        </th>
                        <th className="px-4 py-3 text-left font-bold border-r border-slate-200 min-w-[200px] whitespace-nowrap">
                          Nama Siswa
                        </th>
                        <th className="px-4 py-3 text-center font-bold border-r border-slate-200 bg-indigo-50/60 text-indigo-900">
                          Jumlah Nilai
                        </th>
                        <th className="px-4 py-3 text-center font-bold border-r border-slate-200 bg-emerald-50/60 text-emerald-900">
                          Rata-Rata Nilai
                        </th>
                        <th className="px-4 py-3 text-center font-bold">Predikat</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-200">
                      {displayedRankedList.map((item) => {
                        const rankBadgeClass =
                          item.rank === 1
                            ? 'bg-amber-500 text-white border-amber-600'
                            : item.rank === 2
                            ? 'bg-slate-600 text-white border-slate-700'
                            : item.rank === 3
                            ? 'bg-orange-500 text-white border-orange-600'
                            : item.rank !== null
                            ? 'bg-slate-100 text-slate-700 border-slate-200'
                            : 'bg-slate-50 text-slate-400 border-slate-200';
                        return (
                          <tr
                            key={item.student.id}
                            className={`hover:bg-amber-50/30 ${
                              item.rank && item.rank <= 3 ? 'bg-amber-50/15' : 'bg-white'
                            }`}
                          >
                            <td className="px-4 py-2.5 text-center border-r border-slate-200">
                              <span
                                className={`inline-flex items-center justify-center min-w-[36px] px-2.5 py-1 text-xs font-bold rounded-md border font-mono tabular-nums ${rankBadgeClass}`}
                              >
                                {item.rank !== null ? `#${item.rank}` : '—'}
                              </span>
                            </td>
                            <td className="px-4 py-2.5 font-mono tabular-nums text-slate-600 border-r border-slate-200 whitespace-nowrap">
                              {item.student.nis}
                            </td>
                            <td className="px-4 py-2.5 font-mono tabular-nums text-slate-600 border-r border-slate-200 whitespace-nowrap">
                              {item.student.nisn || '—'}
                            </td>
                            <td className="px-4 py-2.5 font-semibold text-slate-900 border-r border-slate-200 whitespace-nowrap">
                              {item.student.name}
                            </td>
                            <td className="px-4 py-2.5 text-center font-mono tabular-nums font-semibold text-indigo-800 border-r border-slate-200 bg-indigo-50/20">
                              {item.filledCount > 0 ? formatScore(item.total) : '—'}
                            </td>
                            <td className="px-4 py-2.5 text-center font-mono tabular-nums font-bold text-emerald-800 border-r border-slate-200 bg-emerald-50/20">
                              {formatScore(item.average)}
                            </td>
                            <td className="px-4 py-2.5 text-center">
                              <span
                                className={`inline-block px-2 py-0.5 text-[11px] font-bold rounded-md border ${predicateBadgeClass(
                                  item.predicate
                                )}`}
                              >
                                {item.predicate}
                              </span>
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          )}
        </>
      )}

      {/* Modal Konfirmasi Hapus Data Semua Nilai Raport-Semester */}
      {showDeleteAllModal && section === 'input' && !isReadOnly && (
        <div className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[1px] flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-md overflow-hidden">
            <div className="px-5 py-4 border-b border-rose-100 bg-rose-50/70 flex items-center justify-between gap-3">
              <div className="flex items-center gap-2.5">
                <div className="w-9 h-9 rounded-xl bg-rose-100 text-rose-700 flex items-center justify-center shrink-0">
                  <AlertTriangle className="w-5 h-5" />
                </div>
                <div>
                  <h3 className="text-sm font-bold text-slate-900">
                    Hapus Data Nilai Raport-Semester
                  </h3>
                  <p className="text-[11px] text-rose-700">
                    Data yang dihapus dipindahkan ke Sampah dan dapat dipulihkan Admin.
                  </p>
                </div>
              </div>
              <button
                type="button"
                disabled={deletingAll}
                onClick={() => setShowDeleteAllModal(false)}
                className="text-slate-400 hover:text-slate-600 p-1 rounded-lg cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <div className="p-5 space-y-3 text-xs text-slate-700">
              <p className="leading-relaxed">
                Pilih cakupan data nilai Raport-Semester yang ingin dihapus:
              </p>
              <label className="flex items-start gap-2.5 p-3 rounded-xl border border-rose-200 bg-rose-50/50 hover:bg-rose-50 cursor-pointer">
                <input
                  type="radio"
                  name="rsemDeleteAllScope"
                  checked={deleteAllScope === 'all'}
                  onChange={() => setDeleteAllScope('all')}
                  className="mt-0.5 accent-rose-600"
                />
                <div>
                  <div className="font-bold text-slate-900">Seluruh Data Semua Kelas</div>
                  <div className="text-[11px] text-slate-600 mt-0.5">
                    Menghapus seluruh catatan nilai Raport-Semester tersimpan (
                    {savedTotalSemesterScoreCount} catatan) di semua kelas &amp; semester.
                  </div>
                </div>
              </label>

              {selectedClassId && (
                <label className="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer">
                  <input
                    type="radio"
                    name="rsemDeleteAllScope"
                    checked={deleteAllScope === 'class'}
                    onChange={() => setDeleteAllScope('class')}
                    className="mt-0.5 accent-rose-600"
                  />
                  <div>
                    <div className="font-bold text-slate-900">
                      Khusus Kelas {currentClass?.name || 'Terpilih'} Saja
                    </div>
                    <div className="text-[11px] text-slate-600 mt-0.5">
                      Hanya menghapus data nilai kelas terpilih pada {selectedAcademicYear} ·{' '}
                      {selectedSemester} ({savedClassSemesterScoreCount} catatan tersimpan).
                    </div>
                  </div>
                </label>
              )}
            </div>

            <div className="px-5 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-2">
              <button
                type="button"
                disabled={deletingAll}
                onClick={() => setShowDeleteAllModal(false)}
                className="px-3.5 py-2 text-xs font-semibold text-slate-600 bg-white hover:bg-slate-100 border border-slate-300 rounded-xl cursor-pointer disabled:opacity-50"
              >
                Batal
              </button>
              <button
                type="button"
                disabled={deletingAll}
                onClick={() => void handleConfirmDeleteAll()}
                className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 rounded-xl shadow-xs cursor-pointer disabled:opacity-50"
              >
                <Trash2 className="w-3.5 h-3.5" />
                {deletingAll ? 'Menghapus...' : 'Ya, Hapus Data'}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
