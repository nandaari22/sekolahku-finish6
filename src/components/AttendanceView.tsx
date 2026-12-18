import {
  AlertCircle,
  AlertTriangle,
  Award,
  CalendarDays,
  Check,
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  ClipboardCheck,
  Clock,
  Download,
  Edit3,
  FileSpreadsheet,
  Filter,
  Info,
  Lock,
  PartyPopper,
  Plus,
  Printer,
  RefreshCw,
  School,
  Search,
  Sparkles,
  Sun,
  Trash2,
  Users,
  UserX,
  Wifi,
  WifiOff,
  X,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import * as XLSX from 'xlsx';
import { api } from '../api.ts';
import type {
  AbsenceRecord,
  AbsenceStatus,
  CalendarHoliday,
  ClassRoom,
  FullAttendanceRecord,
  HomeroomTeacher,
  Student,
  SubjectItem,
  TruancyRecord,
} from '../types.ts';

export type AttendanceSection =
  | 'ketidakhadiran'
  | 'masuk-semua'
  | 'status-hari-ini'
  | 'kalender'
  | 'rekap'
  | 'rekap-bulanan'
  | 'rekap-tahunan'
  | 'mbolos-input'
  | 'mbolos-harian'
  | 'mbolos-bulanan'
  | 'mbolos-tahunan';

interface AttendanceViewProps {
  section: AttendanceSection;
  classes: ClassRoom[];
  students: Student[];
  homeroomTeachers?: HomeroomTeacher[];
  absences: AbsenceRecord[];
  fullAttendance: FullAttendanceRecord[];
  truancies?: TruancyRecord[];
  subjects?: string[];
  subjectItems?: SubjectItem[];
  isAdmin?: boolean;
  initialClassId?: string;
  initialStudentId?: string;
  lockSelection?: boolean;
  onNavigateSection?: (sec: AttendanceSection) => void;
  onRefresh: () => Promise<void>;
}

const CLASS_ROMAN_RANK: Record<string, number> = {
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

function getAttendanceClassRank(cls: ClassRoom): number {
  const sources = [cls.gradeLevel || '', cls.name || ''];
  for (const src of sources) {
    const upper = src.toUpperCase();
    const roman = upper.match(/\b(XII|XI|X|IX|VIII|VII|VI|V|IV|III|II|I)\b/);
    if (roman && CLASS_ROMAN_RANK[roman[1]]) {
      return CLASS_ROMAN_RANK[roman[1]];
    }
    const num = upper.match(/\d+/);
    if (num) return parseInt(num[0], 10);
  }
  return 999;
}

function compareAttendanceClassSmallest(a: ClassRoom, b: ClassRoom): number {
  const diff = getAttendanceClassRank(a) - getAttendanceClassRank(b);
  if (diff !== 0) return diff;
  return a.name.localeCompare(b.name, 'id', { numeric: true, sensitivity: 'base' });
}

type SemesterFilter = 'all' | 'sem1' | 'sem2';

const INDONESIAN_MONTHS = [
  'Januari',
  'Februari',
  'Maret',
  'April',
  'Mei',
  'Juni',
  'Juli',
  'Agustus',
  'September',
  'Oktober',
  'November',
  'Desember',
];

const INDONESIAN_DAYS_FULL = [
  'Minggu',
  'Senin',
  'Selasa',
  'Rabu',
  'Kamis',
  'Jumat',
  'Sabtu',
];

const CALENDAR_WEEKDAYS = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

function formatMonthLabel(ym: string): string {
  const [yStr, mStr] = ym.split('-');
  const y = Number(yStr);
  const m = Number(mStr);
  if (!y || !m || m < 1 || m > 12) return ym;
  return `${INDONESIAN_MONTHS[m - 1]} ${y}`;
}

function shiftMonth(ym: string, delta: number): string {
  const [yStr, mStr] = ym.split('-');
  const y = Number(yStr) || 2026;
  const m = Number(mStr) || 1;
  const d = new Date(y, m - 1 + delta, 1);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
}

function formatFullIndoDate(isoDate: string): string {
  const parts = isoDate.split('-');
  if (parts.length !== 3) return isoDate;
  const y = Number(parts[0]);
  const m = Number(parts[1]);
  const d = Number(parts[2]);
  if (!y || !m || !d || m < 1 || m > 12) return isoDate;
  const dt = new Date(y, m - 1, d);
  return `${INDONESIAN_DAYS_FULL[dt.getDay()]}, ${d} ${INDONESIAN_MONTHS[m - 1]} ${y}`;
}

function getAcademicYearFromDate(dateStr: string): string {
  const [yStr, mStr] = dateStr.split('-');
  const y = Number(yStr);
  const m = Number(mStr);
  if (!y || !m) return '2026/2027';
  const startYear = m >= 7 ? y : y - 1;
  return `${startYear}/${startYear + 1}`;
}

function getSemesterRange(academicYear: string) {
  const [y1Str, y2Str] = academicYear.split('/');
  const startYear = Number(y1Str) || 2026;
  const endYear = Number(y2Str) || startYear + 1;
  return {
    startYear,
    endYear,
    sem1Start: `${startYear}-07-01`,
    sem1End: `${startYear}-12-31`,
    sem2Start: `${endYear}-01-01`,
    sem2End: `${endYear}-06-30`,
  };
}

const MBOLOS_HOUR_PRESETS = [
  'Jam ke 1-2',
  'Jam ke 3-4',
  'Jam ke 5-6',
  'Jam ke 7-8',
  'Setelah Istirahat',
  'Seharian',
];

export function AttendanceView({
  section,
  classes,
  students,
  homeroomTeachers = [],
  absences,
  fullAttendance,
  truancies = [],
  subjects = [],
  subjectItems = [],
  isAdmin = false,
  initialClassId,
  initialStudentId: _initialStudentId,
  lockSelection = false,
  onNavigateSection,
  onRefresh,
}: AttendanceViewProps) {
  const lockedClassObj = useMemo(
    () => (initialClassId ? classes.find((c) => c.id === initialClassId) : undefined),
    [classes, initialClassId]
  );
  const lockClassSelection = Boolean(lockSelection && lockedClassObj);

  const today = new Date().toISOString().slice(0, 10);
  const defaultMonth = today.slice(0, 7);
  const defaultAcademicYear = getAcademicYearFromDate(today);

  const [filterClassId, setFilterClassId] = useState<string>(
    lockedClassObj?.id || 'ALL'
  );
  const [rekapGradeLevel, setRekapGradeLevel] = useState<string>(
    lockedClassObj?.gradeLevel?.trim() || classes[0]?.gradeLevel?.trim() || ''
  );
  const [filterDate, setFilterDate] = useState<string>('');
  const [statusDate, setStatusDate] = useState<string>(today);
  const [recapSearch, setRecapSearch] = useState<string>('');
  const [selectedMonth, setSelectedMonth] = useState<string>(defaultMonth);
  const [selectedCalendarDate, setSelectedCalendarDate] = useState<string>(today);
  const [calendarMode, setCalendarMode] = useState<'online' | 'offline'>(() => {
    try {
      const saved = localStorage.getItem('ruangkelas_calendar_mode');
      return saved === 'offline' ? 'offline' : 'online';
    } catch {
      return 'online';
    }
  });
  const [holidaysByYear, setHolidaysByYear] = useState<
    Record<number, { source: string; fetchedAt: string; holidays: CalendarHoliday[] }>
  >({});
  const [holidayLoading, setHolidayLoading] = useState(false);
  const [holidayError, setHolidayError] = useState('');
  const [selectedAcademicYear, setSelectedAcademicYear] = useState<string>(defaultAcademicYear);
  const [semesterFilter, setSemesterFilter] = useState<SemesterFilter>('all');
  const [dailyAbsenceFilter, setDailyAbsenceFilter] = useState<'ALL' | 'Sakit' | 'Izin' | 'Alpha'>('ALL');
  const [dailySearchQuery, setDailySearchQuery] = useState<string>('');
  const [calendarFillFilter, setCalendarFillFilter] = useState<'ALL' | 'FILLED' | 'EMPTY'>('ALL');
  const [dailyClassStatusTab, setDailyClassStatusTab] = useState<'ALL' | 'FILLED' | 'EMPTY'>('ALL');
  const [calAutoSyncEnabled, setCalAutoSyncEnabled] = useState<boolean>(true);
  const [calSyncCountdown, setCalSyncCountdown] = useState<number>(10);
  const [calIsSyncing, setCalIsSyncing] = useState<boolean>(false);
  const [calLastSyncedTime, setCalLastSyncedTime] = useState<string>(() =>
    new Date().toTimeString().slice(0, 8)
  );
  const calIsSyncingRef = useRef<boolean>(false);

  const handleManualCalendarSync = useCallback(async () => {
    if (calIsSyncingRef.current) return;
    calIsSyncingRef.current = true;
    setCalIsSyncing(true);
    setCalSyncCountdown(10);
    try {
      await onRefresh?.();
      setCalLastSyncedTime(new Date().toTimeString().slice(0, 8));
    } catch {
      // Abaikan kegagalan refresh silent
    } finally {
      calIsSyncingRef.current = false;
      setCalIsSyncing(false);
    }
  }, [onRefresh]);

  useEffect(() => {
    if (section !== 'kalender' || !calAutoSyncEnabled) return;

    const timer = window.setInterval(() => {
      if (typeof document !== 'undefined' && document.visibilityState !== 'visible') {
        return;
      }

      setCalSyncCountdown((prev) => {
        if (prev <= 1) {
          if (!calIsSyncingRef.current) {
            calIsSyncingRef.current = true;
            setCalIsSyncing(true);
            void (async () => {
              try {
                await onRefresh?.();
                setCalLastSyncedTime(new Date().toTimeString().slice(0, 8));
              } catch {
                // Abaikan kegagalan refresh silent
              } finally {
                calIsSyncingRef.current = false;
                setCalIsSyncing(false);
              }
            })();
          }
          return 10;
        }
        return prev - 1;
      });
    }, 1000);

    return () => window.clearInterval(timer);
  }, [section, calAutoSyncEnabled, onRefresh]);

  // Form Sakit / Izin / Alpha
  const [absDate, setAbsDate] = useState<string>(today);
  const [absGradeLevel, setAbsGradeLevel] = useState<string>(
    lockedClassObj?.gradeLevel?.trim() || ''
  );
  const [absClassId, setAbsClassId] = useState<string>(
    lockedClassObj?.id || classes[0]?.id || ''
  );
  const [absStudentId, setAbsStudentId] = useState<string>('');
  const [absStatus, setAbsStatus] = useState<AbsenceStatus>('Sakit');
  const [absNote, setAbsNote] = useState<string>('');
  const [editingAbsenceId, setEditingAbsenceId] = useState<string | null>(null);
  const [absSaving, setAbsSaving] = useState(false);
  const [absError, setAbsError] = useState('');
  const [absSuccess, setAbsSuccess] = useState('');
  const [confirmDeleteAbsenceId, setConfirmDeleteAbsenceId] = useState<string | null>(null);
  const [deletingAbsenceId, setDeletingAbsenceId] = useState<string | null>(null);
  const [confirmDeleteAllAbsences, setConfirmDeleteAllAbsences] = useState(false);
  const [deletingAllAbsences, setDeletingAllAbsences] = useState(false);
  const [recapNotice, setRecapNotice] = useState('');
  const [recapNoticeTone, setRecapNoticeTone] = useState<'success' | 'error'>('success');

  // Filter khusus untuk Daftar Siswa Tidak Hadir (Sakit, Izin, Alpha)
  const [listAbsGradeLevel, setListAbsGradeLevel] = useState<string>(
    lockedClassObj?.gradeLevel?.trim() || classes[0]?.gradeLevel?.trim() || ''
  );
  const [listAbsClassId, setListAbsClassId] = useState<string>(
    lockedClassObj?.id || 'ALL'
  );
  const [listAbsStatus, setListAbsStatus] = useState<string>('ALL');
  const [listAbsDate, setListAbsDate] = useState<string>('');
  const [listAbsSearch, setListAbsSearch] = useState<string>('');
  const [listFullSearch, setListFullSearch] = useState<string>('');

  // Form & Filter Siswa Mbolos (Membolos Jam Pelajaran)
  const [mbolosDate, setMbolosDate] = useState<string>(today);
  const [mbolosGradeLevel, setMbolosGradeLevel] = useState<string>(
    lockedClassObj?.gradeLevel?.trim() || ''
  );
  const [mbolosClassId, setMbolosClassId] = useState<string>(
    lockedClassObj?.id || classes[0]?.id || ''
  );
  const [mbolosStudentId, setMbolosStudentId] = useState<string>('');
  const [mbolosHourSlot, setMbolosHourSlot] = useState<string>('Jam ke 1-2');
  const [mbolosSubject, setMbolosSubject] = useState<string>('');
  const [mbolosNote, setMbolosNote] = useState<string>('');
  const [mbolosRecordedBy, setMbolosRecordedBy] = useState<string>('');
  const [editingTruancyId, setEditingTruancyId] = useState<string | null>(null);
  const [mbolosSaving, setMbolosSaving] = useState(false);
  const [mbolosError, setMbolosError] = useState('');
  const [mbolosSuccess, setMbolosSuccess] = useState('');
  const [confirmDeleteTruancyId, setConfirmDeleteTruancyId] = useState<string | null>(null);
  const [deletingTruancyId, setDeletingTruancyId] = useState<string | null>(null);
  const [confirmDeleteAllTruancies, setConfirmDeleteAllTruancies] = useState(false);
  const [deletingAllTruancies, setDeletingAllTruancies] = useState(false);
  const [listMbolosGradeLevel, setListMbolosGradeLevel] = useState<string>(
    lockedClassObj?.gradeLevel?.trim() || classes[0]?.gradeLevel?.trim() || ''
  );
  const [listMbolosClassId, setListMbolosClassId] = useState<string>(
    lockedClassObj?.id || 'ALL'
  );
  const [listMbolosDate, setListMbolosDate] = useState<string>('');
  const [listMbolosSearch, setListMbolosSearch] = useState<string>('');
  const [mbolosOnlyWithIncidents, setMbolosOnlyWithIncidents] = useState<boolean>(true);

  // Form Kelas Masuk Semua (Tempat Tersendiri)
  const [fullDate, setFullDate] = useState<string>(today);
  const [fullGradeLevel, setFullGradeLevel] = useState<string>('');
  const [fullClassId, setFullClassId] = useState<string>('');
  const [editingFullId, setEditingFullId] = useState<string | null>(null);
  const [fullSaving, setFullSaving] = useState(false);
  const [fullError, setFullError] = useState('');
  const [fullSuccess, setFullSuccess] = useState('');
  const [confirmDeleteFullId, setConfirmDeleteFullId] = useState<string | null>(null);
  const [deletingFullId, setDeletingFullId] = useState<string | null>(null);
  const [confirmDeleteAllFull, setConfirmDeleteAllFull] = useState(false);
  const [deletingAllFull, setDeletingAllFull] = useState(false);
  const [quickGradeLevel, setQuickGradeLevel] = useState<string>('');
  const [quickClassId, setQuickClassId] = useState<string>('ALL');

  const gradeLevelOptions = useMemo(() => {
    const levels = Array.from(
      new Set(classes.map((c) => c.gradeLevel?.trim() || 'Lainnya'))
    );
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

  const effectiveFullGradeLevel =
    lockClassSelection && lockedClassObj
      ? lockedClassObj.gradeLevel?.trim() || 'Lainnya'
      : fullGradeLevel === '' || gradeLevelOptions.includes(fullGradeLevel)
      ? fullGradeLevel
      : '';

  const fullClassesByGrade = useMemo(() => {
    if (!effectiveFullGradeLevel) return [];
    return classes.filter(
      (c) => (c.gradeLevel?.trim() || 'Lainnya') === effectiveFullGradeLevel
    );
  }, [classes, effectiveFullGradeLevel]);

  const effectiveFullClassId =
    lockClassSelection && lockedClassObj
      ? lockedClassObj.id
      : effectiveFullGradeLevel && fullClassesByGrade.some((c) => c.id === fullClassId)
      ? fullClassId
      : '';

  const effectiveQuickGradeLevel =
    lockClassSelection && lockedClassObj
      ? lockedClassObj.gradeLevel?.trim() || 'Lainnya'
      : gradeLevelOptions.includes(quickGradeLevel)
      ? quickGradeLevel
      : gradeLevelOptions[0] || '';

  const quickClassesByGrade = useMemo(() => {
    if (!effectiveQuickGradeLevel) return classes;
    return classes.filter(
      (c) => (c.gradeLevel?.trim() || 'Lainnya') === effectiveQuickGradeLevel
    );
  }, [classes, effectiveQuickGradeLevel]);

  const effectiveQuickClassId =
    lockClassSelection && lockedClassObj
      ? lockedClassObj.id
      : quickClassId === 'ALL' || quickClassesByGrade.some((c) => c.id === quickClassId)
      ? quickClassId
      : 'ALL';

  const quickDisplayClasses = useMemo(() => {
    if (effectiveQuickClassId === 'ALL') return quickClassesByGrade;
    return quickClassesByGrade.filter((c) => c.id === effectiveQuickClassId);
  }, [quickClassesByGrade, effectiveQuickClassId]);

  const sortedClasses = useMemo(
    () => [...classes].sort(compareAttendanceClassSmallest),
    [classes]
  );

  const usesTieredClassFilter =
    section === 'rekap' ||
    section === 'status-hari-ini' ||
    section === 'kalender' ||
    section === 'rekap-bulanan' ||
    section === 'rekap-tahunan' ||
    section === 'masuk-semua' ||
    section === 'mbolos-harian' ||
    section === 'mbolos-bulanan' ||
    section === 'mbolos-tahunan';

  const effectiveRekapGradeLevel = lockClassSelection && lockedClassObj
    ? lockedClassObj.gradeLevel?.trim() || 'Lainnya'
    : gradeLevelOptions.includes(rekapGradeLevel)
    ? rekapGradeLevel
    : gradeLevelOptions[0] || '';

  const rekapClassesByGrade = useMemo(() => {
    if (!effectiveRekapGradeLevel) return sortedClasses;
    return sortedClasses.filter(
      (c) => (c.gradeLevel?.trim() || 'Lainnya') === effectiveRekapGradeLevel
    );
  }, [sortedClasses, effectiveRekapGradeLevel]);

  const effectiveRekapClassId = lockClassSelection && lockedClassObj
    ? lockedClassObj.id
    : filterClassId === 'ALL' || rekapClassesByGrade.some((c) => c.id === filterClassId)
    ? filterClassId
    : 'ALL';

  const tieredAllowedClassIds = useMemo(() => {
    if (effectiveRekapClassId !== 'ALL') {
      return new Set([effectiveRekapClassId]);
    }
    if (effectiveRekapGradeLevel) {
      return new Set(rekapClassesByGrade.map((c) => c.id));
    }
    return null;
  }, [effectiveRekapClassId, effectiveRekapGradeLevel, rekapClassesByGrade]);

  const matchesTieredClass = useCallback(
    (classId: string) => !tieredAllowedClassIds || tieredAllowedClassIds.has(classId),
    [tieredAllowedClassIds]
  );

  const effectiveAbsGradeLevel =
    lockClassSelection && lockedClassObj
      ? lockedClassObj.gradeLevel?.trim() || 'Lainnya'
      : gradeLevelOptions.includes(absGradeLevel)
      ? absGradeLevel
      : gradeLevelOptions[0] || '';

  const absClassesByGrade = useMemo(() => {
    if (!effectiveAbsGradeLevel) return classes;
    return classes.filter(
      (c) => (c.gradeLevel?.trim() || 'Lainnya') === effectiveAbsGradeLevel
    );
  }, [classes, effectiveAbsGradeLevel]);

  const effectiveAbsClassId =
    lockClassSelection && lockedClassObj
      ? lockedClassObj.id
      : absClassesByGrade.some((c) => c.id === absClassId)
      ? absClassId
      : absClassesByGrade[0]?.id || '';

  const studentsInSelectedClass = useMemo(
    () => students.filter((s) => s.classId === effectiveAbsClassId && s.status === 'Aktif'),
    [students, effectiveAbsClassId]
  );

  const effectiveStudentId = studentsInSelectedClass.some((s) => s.id === absStudentId)
    ? absStudentId
    : studentsInSelectedClass[0]?.id || '';

  const existingAbsenceForSelection = useMemo(
    () =>
      absences.find(
        (a) => a.studentId === effectiveStudentId && a.date === absDate
      ) || null,
    [absences, effectiveStudentId, absDate]
  );

  const existingFullForAbsSelection = useMemo(
    () =>
      fullAttendance.find(
        (f) => f.classId === effectiveAbsClassId && f.date === absDate
      ) || null,
    [fullAttendance, effectiveAbsClassId, absDate]
  );

  const existingFullForSelection = useMemo(
    () =>
      effectiveFullClassId
        ? fullAttendance.find(
            (f) => f.classId === effectiveFullClassId && f.date === fullDate
          ) || null
        : null,
    [fullAttendance, effectiveFullClassId, fullDate]
  );

  const existingAbsencesForFullSelection = useMemo(
    () =>
      effectiveFullClassId
        ? absences.filter(
            (a) => a.classId === effectiveFullClassId && a.date === fullDate
          )
        : [],
    [absences, effectiveFullClassId, fullDate]
  );

  const effectiveListAbsGradeLevel = lockClassSelection && lockedClassObj
    ? lockedClassObj.gradeLevel?.trim() || 'Lainnya'
    : gradeLevelOptions.includes(listAbsGradeLevel)
    ? listAbsGradeLevel
    : gradeLevelOptions[0] || '';

  const listClassesByGrade = useMemo(() => {
    if (!effectiveListAbsGradeLevel) return classes;
    return classes.filter(
      (c) => (c.gradeLevel?.trim() || 'Lainnya') === effectiveListAbsGradeLevel
    );
  }, [classes, effectiveListAbsGradeLevel]);

  const effectiveListAbsClassId = lockClassSelection && lockedClassObj
    ? lockedClassObj.id
    : listAbsClassId === 'ALL' || listClassesByGrade.some((c) => c.id === listAbsClassId)
    ? listAbsClassId
    : 'ALL';

  const isListFiltered =
    (!lockClassSelection &&
      (effectiveListAbsGradeLevel !== (gradeLevelOptions[0] || '') ||
        effectiveListAbsClassId !== 'ALL')) ||
    listAbsStatus !== 'ALL' ||
    listAbsDate !== '' ||
    listAbsSearch.trim() !== '';

  const filteredAbsences = useMemo(() => {
    if (section === 'ketidakhadiran') {
      return absences.filter((a) => {
        if (effectiveListAbsGradeLevel) {
          const cls = classes.find((c) => c.id === a.classId);
          const lvl = cls?.gradeLevel?.trim() || 'Lainnya';
          if (lvl !== effectiveListAbsGradeLevel) return false;
        }
        if (effectiveListAbsClassId !== 'ALL' && a.classId !== effectiveListAbsClassId) {
          return false;
        }
        if (listAbsStatus !== 'ALL' && a.status !== listAbsStatus) {
          return false;
        }
        if (listAbsDate && a.date !== listAbsDate) {
          return false;
        }
        if (listAbsSearch.trim()) {
          const q = listAbsSearch.trim().toLowerCase();
          const stu = students.find((s) => s.id === a.studentId);
          const cls = classes.find((c) => c.id === a.classId);
          const nameMatch = (stu?.name || '').toLowerCase().includes(q);
          const nisMatch = (stu?.nis || '').toLowerCase().includes(q);
          const classMatch = (cls?.name || '').toLowerCase().includes(q);
          const noteMatch = (a.note || '').toLowerCase().includes(q);
          if (!nameMatch && !nisMatch && !classMatch && !noteMatch) return false;
        }
        return true;
      });
    }
    return absences.filter((a) => {
      const matchClass = matchesTieredClass(a.classId);
      const matchDate = !filterDate || a.date === filterDate;
      return matchClass && matchDate;
    });
  }, [
    section,
    absences,
    effectiveListAbsGradeLevel,
    effectiveListAbsClassId,
    listAbsStatus,
    listAbsDate,
    listAbsSearch,
    classes,
    students,
    matchesTieredClass,
    filterDate,
  ]);

  const isFullArchiveFiltered =
    (!lockClassSelection &&
      (effectiveRekapGradeLevel !== (gradeLevelOptions[0] || '') ||
        effectiveRekapClassId !== 'ALL')) ||
    filterDate !== '' ||
    listFullSearch.trim() !== '';

  const filteredFullAttendance = useMemo(() => {
    return fullAttendance.filter((f) => {
      const matchClass = matchesTieredClass(f.classId);
      const matchDate = !filterDate || f.date === filterDate;
      if (!matchClass || !matchDate) return false;
      if (section === 'masuk-semua' && listFullSearch.trim()) {
        const q = listFullSearch.trim().toLowerCase();
        const cls = classes.find((c) => c.id === f.classId);
        const clsMatch = (cls?.name || '').toLowerCase().includes(q);
        const lvlMatch = (cls?.gradeLevel || '').toLowerCase().includes(q);
        const recMatch = (f.recordedBy || '').toLowerCase().includes(q);
        const noteMatch = (f.note || '').toLowerCase().includes(q);
        if (!clsMatch && !lvlMatch && !recMatch && !noteMatch) return false;
      }
      return true;
    });
  }, [fullAttendance, matchesTieredClass, filterDate, section, listFullSearch, classes]);

  const academicYearOptions = useMemo(() => {
    const years = new Set<string>([defaultAcademicYear]);
    const [curStart] = defaultAcademicYear.split('/').map(Number);
    if (curStart) {
      years.add(`${curStart - 1}/${curStart}`);
      years.add(`${curStart + 1}/${curStart + 2}`);
    }
    for (const a of absences) years.add(getAcademicYearFromDate(a.date));
    for (const f of fullAttendance) years.add(getAcademicYearFromDate(f.date));
    for (const t of truancies) years.add(getAcademicYearFromDate(t.date));
    return Array.from(years).sort((a, b) => b.localeCompare(a));
  }, [absences, fullAttendance, truancies, defaultAcademicYear]);

  // Memo khusus untuk Siswa Mbolos (Input, Harian, Bulanan, Tahunan)
  const effectiveMbolosGradeLevel =
    lockClassSelection && lockedClassObj
      ? lockedClassObj.gradeLevel?.trim() || 'Lainnya'
      : gradeLevelOptions.includes(mbolosGradeLevel)
      ? mbolosGradeLevel
      : gradeLevelOptions[0] || '';

  const mbolosClassesByGrade = useMemo(() => {
    if (!effectiveMbolosGradeLevel) return sortedClasses;
    return sortedClasses.filter(
      (c) => (c.gradeLevel?.trim() || 'Lainnya') === effectiveMbolosGradeLevel
    );
  }, [sortedClasses, effectiveMbolosGradeLevel]);

  const effectiveMbolosClassId =
    lockClassSelection && lockedClassObj
      ? lockedClassObj.id
      : mbolosClassesByGrade.some((c) => c.id === mbolosClassId)
      ? mbolosClassId
      : mbolosClassesByGrade[0]?.id || '';

  const mbolosStudentsInClass = useMemo(
    () =>
      students
        .filter((s) => s.classId === effectiveMbolosClassId && s.status === 'Aktif')
        .sort((a, b) => a.name.localeCompare(b.name, 'id')),
    [students, effectiveMbolosClassId]
  );

  const effectiveMbolosStudentId = mbolosStudentsInClass.some((s) => s.id === mbolosStudentId)
    ? mbolosStudentId
    : mbolosStudentsInClass[0]?.id || '';

  const mbolosSubjectOptions = useMemo(() => {
    const seen = new Set<string>();
    const options: Array<{ key: string; name: string; label: string }> = [];
    for (const item of subjectItems) {
      if ((item.status || 'Aktif').toLowerCase() !== 'aktif') continue;
      const cleanName = (item.name || '').trim();
      if (!cleanName) continue;
      const lower = cleanName.toLowerCase();
      if (seen.has(lower)) continue;
      seen.add(lower);
      options.push({
        key: item.id || lower,
        name: cleanName,
        label: item.group ? `${cleanName} (${item.group})` : cleanName,
      });
    }
    if (options.length === 0) {
      for (const sub of subjects) {
        const cleanName = (sub || '').trim();
        if (!cleanName) continue;
        const lower = cleanName.toLowerCase();
        if (seen.has(lower)) continue;
        seen.add(lower);
        options.push({ key: lower, name: cleanName, label: cleanName });
      }
    }
    return options;
  }, [subjectItems, subjects]);

  const existingTruancyForSelection = useMemo(() => {
    const slotNorm = mbolosHourSlot.trim().toLowerCase();
    if (!effectiveMbolosStudentId || !mbolosDate || !slotNorm) return null;
    return (
      truancies.find(
        (t) =>
          t.studentId === effectiveMbolosStudentId &&
          t.date === mbolosDate &&
          (t.hourSlot || '').trim().toLowerCase() === slotNorm
      ) || null
    );
  }, [truancies, effectiveMbolosStudentId, mbolosDate, mbolosHourSlot]);

  const effectiveListMbolosGradeLevel =
    lockClassSelection && lockedClassObj
      ? lockedClassObj.gradeLevel?.trim() || 'Lainnya'
      : gradeLevelOptions.includes(listMbolosGradeLevel)
      ? listMbolosGradeLevel
      : gradeLevelOptions[0] || '';

  const listMbolosClassesByGrade = useMemo(() => {
    if (!effectiveListMbolosGradeLevel) return sortedClasses;
    return sortedClasses.filter(
      (c) => (c.gradeLevel?.trim() || 'Lainnya') === effectiveListMbolosGradeLevel
    );
  }, [sortedClasses, effectiveListMbolosGradeLevel]);

  const effectiveListMbolosClassId =
    lockClassSelection && lockedClassObj
      ? lockedClassObj.id
      : listMbolosClassId === 'ALL' || listMbolosClassesByGrade.some((c) => c.id === listMbolosClassId)
      ? listMbolosClassId
      : 'ALL';

  const isMbolosListFiltered =
    (!lockClassSelection &&
      (effectiveListMbolosGradeLevel !== (gradeLevelOptions[0] || '') ||
        effectiveListMbolosClassId !== 'ALL')) ||
    listMbolosDate !== '' ||
    listMbolosSearch.trim() !== '';

  const filteredTruanciesList = useMemo(() => {
    return truancies
      .filter((t) => {
        if (effectiveListMbolosGradeLevel) {
          const cls = classes.find((c) => c.id === t.classId);
          const lvl = cls?.gradeLevel?.trim() || 'Lainnya';
          if (lvl !== effectiveListMbolosGradeLevel) return false;
        }
        if (effectiveListMbolosClassId !== 'ALL' && t.classId !== effectiveListMbolosClassId) {
          return false;
        }
        if (listMbolosDate && t.date !== listMbolosDate) return false;
        if (listMbolosSearch.trim()) {
          const q = listMbolosSearch.trim().toLowerCase();
          const stu = students.find((s) => s.id === t.studentId);
          const cls = classes.find((c) => c.id === t.classId);
          const match =
            (stu?.name || '').toLowerCase().includes(q) ||
            (stu?.nis || '').toLowerCase().includes(q) ||
            (cls?.name || '').toLowerCase().includes(q) ||
            (t.hourSlot || '').toLowerCase().includes(q) ||
            (t.subject || '').toLowerCase().includes(q) ||
            (t.note || '').toLowerCase().includes(q) ||
            (t.recordedBy || '').toLowerCase().includes(q);
          if (!match) return false;
        }
        return true;
      })
      .sort((a, b) => b.date.localeCompare(a.date) || (b.createdAt || '').localeCompare(a.createdAt || ''));
  }, [
    truancies,
    effectiveListMbolosGradeLevel,
    effectiveListMbolosClassId,
    listMbolosDate,
    listMbolosSearch,
    classes,
    students,
  ]);

  const dailyTruancies = useMemo(() => {
    const q = recapSearch.trim().toLowerCase();
    return truancies
      .filter((t) => {
        if (t.date !== statusDate) return false;
        if (!matchesTieredClass(t.classId)) return false;
        if (q) {
          const stu = students.find((s) => s.id === t.studentId);
          const cls = classes.find((c) => c.id === t.classId);
          const match =
            (stu?.name || '').toLowerCase().includes(q) ||
            (stu?.nis || '').toLowerCase().includes(q) ||
            (cls?.name || '').toLowerCase().includes(q) ||
            (t.hourSlot || '').toLowerCase().includes(q) ||
            (t.subject || '').toLowerCase().includes(q) ||
            (t.note || '').toLowerCase().includes(q);
          if (!match) return false;
        }
        return true;
      })
      .sort((a, b) => {
        const clsA = classes.find((c) => c.id === a.classId)?.name || '';
        const clsB = classes.find((c) => c.id === b.classId)?.name || '';
        return clsA.localeCompare(clsB, 'id', { numeric: true }) || (a.hourSlot || '').localeCompare(b.hourSlot || '');
      });
  }, [truancies, statusDate, matchesTieredClass, recapSearch, students, classes]);

  const dailyMbolosStats = useMemo(() => {
    const uniqueStudents = new Set(dailyTruancies.map((t) => t.studentId)).size;
    const uniqueClasses = new Set(dailyTruancies.map((t) => t.classId)).size;
    const subjectCounts = new Map<string, number>();
    dailyTruancies.forEach((t) => {
      const subj = (t.subject || '').trim() || 'Tidak disebut';
      subjectCounts.set(subj, (subjectCounts.get(subj) || 0) + 1);
    });
    let topSubject = '—';
    let topSubjectCount = 0;
    subjectCounts.forEach((cnt, subj) => {
      if (cnt > topSubjectCount) {
        topSubjectCount = cnt;
        topSubject = subj;
      }
    });
    return {
      totalEvents: dailyTruancies.length,
      uniqueStudents,
      uniqueClasses,
      topSubject,
      topSubjectCount,
    };
  }, [dailyTruancies]);

  const dailyMbolosByClass = useMemo(() => {
    return sortedClasses
      .filter((c) => matchesTieredClass(c.id))
      .map((cls) => {
        const rows = dailyTruancies.filter((t) => t.classId === cls.id);
        const activeCount = students.filter((s) => s.classId === cls.id && s.status === 'Aktif').length;
        const uniqueStudents = new Set(rows.map((r) => r.studentId)).size;
        return {
          cls,
          activeCount,
          eventCount: rows.length,
          uniqueStudents,
          rows,
        };
      });
  }, [sortedClasses, matchesTieredClass, dailyTruancies, students]);

  const monthlyTruancies = useMemo(
    () =>
      truancies.filter(
        (t) => t.date.startsWith(selectedMonth) && matchesTieredClass(t.classId)
      ),
    [truancies, selectedMonth, matchesTieredClass]
  );

  const monthlyMbolosStudentRecap = useMemo(() => {
    const q = recapSearch.trim().toLowerCase();
    const activeStudents = students.filter((s) => {
      if (s.status !== 'Aktif') return false;
      if (!matchesTieredClass(s.classId)) return false;
      if (q && !s.name.toLowerCase().includes(q) && !s.nis.toLowerCase().includes(q)) {
        return false;
      }
      return true;
    });
    const rows = activeStudents.map((stu) => {
      const items = monthlyTruancies
        .filter((t) => t.studentId === stu.id)
        .sort((a, b) => b.date.localeCompare(a.date));
      const uniqueDates = new Set(items.map((it) => it.date)).size;
      return {
        student: stu,
        className: classes.find((c) => c.id === stu.classId)?.name || '—',
        count: items.length,
        uniqueDates,
        items,
      };
    });
    const filtered = mbolosOnlyWithIncidents ? rows.filter((r) => r.count > 0) : rows;
    return filtered.sort(
      (a, b) => b.count - a.count || a.student.name.localeCompare(b.student.name, 'id')
    );
  }, [students, matchesTieredClass, recapSearch, monthlyTruancies, classes, mbolosOnlyWithIncidents]);

  const monthlyMbolosStats = useMemo(() => {
    const involvedIds = new Set(monthlyTruancies.map((t) => t.studentId));
    const perStu = new Map<string, number>();
    const perClass = new Map<string, number>();
    monthlyTruancies.forEach((t) => {
      perStu.set(t.studentId, (perStu.get(t.studentId) || 0) + 1);
      perClass.set(t.classId, (perClass.get(t.classId) || 0) + 1);
    });
    let repeatStudents = 0;
    perStu.forEach((cnt) => {
      if (cnt >= 2) repeatStudents++;
    });
    let topClassName = '—';
    let topClassCount = 0;
    perClass.forEach((cnt, cid) => {
      if (cnt > topClassCount) {
        topClassCount = cnt;
        topClassName = classes.find((c) => c.id === cid)?.name || '—';
      }
    });
    return {
      totalEvents: monthlyTruancies.length,
      involvedStudents: involvedIds.size,
      repeatStudents,
      topClassName,
      topClassCount,
    };
  }, [monthlyTruancies, classes]);

  const semesterRange = useMemo(
    () => getSemesterRange(selectedAcademicYear),
    [selectedAcademicYear]
  );

  // Monthly filtered data
  const monthlyAbsences = useMemo(
    () =>
      absences.filter((a) => {
        const matchClass = matchesTieredClass(a.classId);
        const matchMonth = a.date.startsWith(selectedMonth);
        return matchClass && matchMonth;
      }),
    [absences, matchesTieredClass, selectedMonth]
  );

  const monthlyFullAttendance = useMemo(
    () =>
      fullAttendance.filter((f) => {
        const matchClass = matchesTieredClass(f.classId);
        const matchMonth = f.date.startsWith(selectedMonth);
        return matchClass && matchMonth;
      }),
    [fullAttendance, matchesTieredClass, selectedMonth]
  );

  // Yearly / semester filtered data
  const yearlyAbsencesSem1 = useMemo(
    () =>
      absences.filter((a) => {
        const matchClass = matchesTieredClass(a.classId);
        return matchClass && a.date >= semesterRange.sem1Start && a.date <= semesterRange.sem1End;
      }),
    [absences, matchesTieredClass, semesterRange]
  );

  const yearlyAbsencesSem2 = useMemo(
    () =>
      absences.filter((a) => {
        const matchClass = matchesTieredClass(a.classId);
        return matchClass && a.date >= semesterRange.sem2Start && a.date <= semesterRange.sem2End;
      }),
    [absences, matchesTieredClass, semesterRange]
  );

  const yearlyFullSem1 = useMemo(
    () =>
      fullAttendance.filter((f) => {
        const matchClass = matchesTieredClass(f.classId);
        return matchClass && f.date >= semesterRange.sem1Start && f.date <= semesterRange.sem1End;
      }),
    [fullAttendance, matchesTieredClass, semesterRange]
  );

  const yearlyFullSem2 = useMemo(
    () =>
      fullAttendance.filter((f) => {
        const matchClass = matchesTieredClass(f.classId);
        return matchClass && f.date >= semesterRange.sem2Start && f.date <= semesterRange.sem2End;
      }),
    [fullAttendance, matchesTieredClass, semesterRange]
  );

  const yearlyTruanciesSem1 = useMemo(
    () =>
      truancies.filter(
        (t) =>
          matchesTieredClass(t.classId) &&
          t.date >= semesterRange.sem1Start &&
          t.date <= semesterRange.sem1End
      ),
    [truancies, matchesTieredClass, semesterRange]
  );

  const yearlyTruanciesSem2 = useMemo(
    () =>
      truancies.filter(
        (t) =>
          matchesTieredClass(t.classId) &&
          t.date >= semesterRange.sem2Start &&
          t.date <= semesterRange.sem2End
      ),
    [truancies, matchesTieredClass, semesterRange]
  );

  const yearlyMbolosStudentRecap = useMemo(() => {
    const q = recapSearch.trim().toLowerCase();
    const activeStudents = students.filter((s) => {
      if (s.status !== 'Aktif') return false;
      if (!matchesTieredClass(s.classId)) return false;
      if (q && !s.name.toLowerCase().includes(q) && !s.nis.toLowerCase().includes(q)) {
        return false;
      }
      return true;
    });
    const rows = activeStudents.map((stu) => {
      const s1Items = yearlyTruanciesSem1.filter((t) => t.studentId === stu.id);
      const s2Items = yearlyTruanciesSem2.filter((t) => t.studentId === stu.id);
      const allItems = [
        ...(semesterFilter !== 'sem2' ? s1Items : []),
        ...(semesterFilter !== 'sem1' ? s2Items : []),
      ].sort((a, b) => b.date.localeCompare(a.date));
      const sem1Count = s1Items.length;
      const sem2Count = s2Items.length;
      const totalCount =
        semesterFilter === 'sem1'
          ? sem1Count
          : semesterFilter === 'sem2'
          ? sem2Count
          : sem1Count + sem2Count;
      return {
        student: stu,
        className: classes.find((c) => c.id === stu.classId)?.name || '—',
        sem1Count,
        sem2Count,
        totalCount,
        items: allItems,
      };
    });
    const filtered = mbolosOnlyWithIncidents ? rows.filter((r) => r.totalCount > 0) : rows;
    return filtered.sort(
      (a, b) => b.totalCount - a.totalCount || a.student.name.localeCompare(b.student.name, 'id')
    );
  }, [
    students,
    matchesTieredClass,
    recapSearch,
    yearlyTruanciesSem1,
    yearlyTruanciesSem2,
    semesterFilter,
    classes,
    mbolosOnlyWithIncidents,
  ]);

  const yearlyMbolosByClass = useMemo(() => {
    return sortedClasses
      .filter((c) => matchesTieredClass(c.id))
      .map((cls) => {
        const s1 = yearlyTruanciesSem1.filter((t) => t.classId === cls.id);
        const s2 = yearlyTruanciesSem2.filter((t) => t.classId === cls.id);
        const all = [
          ...(semesterFilter !== 'sem2' ? s1 : []),
          ...(semesterFilter !== 'sem1' ? s2 : []),
        ];
        return {
          cls,
          sem1Count: s1.length,
          sem2Count: s2.length,
          totalCount:
            semesterFilter === 'sem1'
              ? s1.length
              : semesterFilter === 'sem2'
              ? s2.length
              : s1.length + s2.length,
          uniqueStudents: new Set(all.map((t) => t.studentId)).size,
        };
      });
  }, [sortedClasses, matchesTieredClass, yearlyTruanciesSem1, yearlyTruanciesSem2, semesterFilter]);

  const statusDailyAbsences = useMemo(
    () =>
      absences.filter((a) => matchesTieredClass(a.classId) && a.date === statusDate),
    [absences, matchesTieredClass, statusDate]
  );

  const statusDailyFullAttendance = useMemo(
    () =>
      fullAttendance.filter((f) => matchesTieredClass(f.classId) && f.date === statusDate),
    [fullAttendance, matchesTieredClass, statusDate]
  );

  const activeSummaryAbsences = useMemo(() => {
    if (section === 'status-hari-ini') return statusDailyAbsences;
    if (section === 'rekap-bulanan' || section === 'kalender') return monthlyAbsences;
    if (section === 'rekap-tahunan') {
      if (semesterFilter === 'sem1') return yearlyAbsencesSem1;
      if (semesterFilter === 'sem2') return yearlyAbsencesSem2;
      return [...yearlyAbsencesSem1, ...yearlyAbsencesSem2];
    }
    if (section === 'rekap') {
      return absences.filter((a) => matchesTieredClass(a.classId));
    }
    return filteredAbsences;
  }, [
    section,
    statusDailyAbsences,
    monthlyAbsences,
    semesterFilter,
    yearlyAbsencesSem1,
    yearlyAbsencesSem2,
    absences,
    matchesTieredClass,
    filteredAbsences,
  ]);

  const activeSummaryFullAttendance = useMemo(() => {
    if (section === 'status-hari-ini') return statusDailyFullAttendance;
    if (section === 'rekap-bulanan' || section === 'kalender') return monthlyFullAttendance;
    if (section === 'rekap-tahunan') {
      if (semesterFilter === 'sem1') return yearlyFullSem1;
      if (semesterFilter === 'sem2') return yearlyFullSem2;
      return [...yearlyFullSem1, ...yearlyFullSem2];
    }
    if (section === 'rekap') {
      return fullAttendance.filter((f) => matchesTieredClass(f.classId));
    }
    return filteredFullAttendance;
  }, [
    section,
    statusDailyFullAttendance,
    monthlyFullAttendance,
    semesterFilter,
    yearlyFullSem1,
    yearlyFullSem2,
    fullAttendance,
    matchesTieredClass,
    filteredFullAttendance,
  ]);

  // Calendar grid & daily aggregation for Tampilan Kalender
  const effectiveCalendarDate = selectedCalendarDate.startsWith(selectedMonth)
    ? selectedCalendarDate
    : today.startsWith(selectedMonth)
    ? today
    : `${selectedMonth}-01`;

  const calendarCells = useMemo(() => {
    const [yStr, mStr] = selectedMonth.split('-');
    const year = Number(yStr) || 2026;
    const monthNum = Number(mStr) || 1;
    const firstDay = new Date(year, monthNum - 1, 1);
    const leadingBlanks = (firstDay.getDay() + 6) % 7; // Monday = 0
    const daysInMonth = new Date(year, monthNum, 0).getDate();

    const cells: Array<{
      dateStr: string | null;
      dayNum: number | null;
      isSaturday: boolean;
      isSunday: boolean;
    }> = [];
    for (let i = 0; i < leadingBlanks; i++) {
      cells.push({
        dateStr: null,
        dayNum: null,
        isSaturday: i === 5,
        isSunday: i === 6,
      });
    }
    for (let d = 1; d <= daysInMonth; d++) {
      const dateStr = `${year}-${String(monthNum).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
      const colIdx = (leadingBlanks + d - 1) % 7;
      cells.push({
        dateStr,
        dayNum: d,
        isSaturday: colIdx === 5,
        isSunday: colIdx === 6,
      });
    }
    while (cells.length % 7 !== 0) {
      const colIdx = cells.length % 7;
      cells.push({
        dateStr: null,
        dayNum: null,
        isSaturday: colIdx === 5,
        isSunday: colIdx === 6,
      });
    }
    return cells;
  }, [selectedMonth]);

  const scopedCalendarClasses = useMemo(
    () => sortedClasses.filter((c) => matchesTieredClass(c.id)),
    [sortedClasses, matchesTieredClass]
  );

  const scopedCalendarClassIdSet = useMemo(
    () => new Set(scopedCalendarClasses.map((c) => c.id)),
    [scopedCalendarClasses]
  );

  const calendarDailyMap = useMemo(() => {
    const map: Record<
      string,
      {
        sakit: number;
        izin: number;
        alpha: number;
        absences: AbsenceRecord[];
        fullList: FullAttendanceRecord[];
        recordedClassIds: Set<string>;
      }
    > = {};

    const ensure = (date: string) => {
      if (!map[date]) {
        map[date] = {
          sakit: 0,
          izin: 0,
          alpha: 0,
          absences: [],
          fullList: [],
          recordedClassIds: new Set<string>(),
        };
      }
      return map[date];
    };

    for (const a of monthlyAbsences) {
      const entry = ensure(a.date);
      entry.absences.push(a);
      if (scopedCalendarClassIdSet.has(a.classId)) {
        entry.recordedClassIds.add(a.classId);
      }
      if (a.status === 'Sakit') entry.sakit += 1;
      else if (a.status === 'Izin') entry.izin += 1;
      else if (a.status === 'Alpha') entry.alpha += 1;
    }

    for (const f of monthlyFullAttendance) {
      const entry = ensure(f.date);
      entry.fullList.push(f);
      if (scopedCalendarClassIdSet.has(f.classId)) {
        entry.recordedClassIds.add(f.classId);
      }
    }

    return map;
  }, [monthlyAbsences, monthlyFullAttendance, scopedCalendarClassIdSet]);

  const calendarYear = Number(selectedMonth.split('-')[0]) || new Date().getFullYear();

  const loadHolidaysForYear = useCallback(
    async (year: number, forceRefresh = false) => {
      if (!forceRefresh && holidaysByYear[year]) {
        return;
      }
      setHolidayLoading(true);
      setHolidayError('');
      try {
        const res = await api.getHolidays(year, forceRefresh);
        setHolidaysByYear((prev) => ({
          ...prev,
          [year]: {
            source: res.source,
            fetchedAt: res.fetchedAt,
            holidays: res.holidays,
          },
        }));
      } catch (err) {
        setHolidayError(
          err instanceof Error
            ? err.message
            : 'Gagal memuat data tanggal merah kalender pendidikan online.'
        );
      } finally {
        setHolidayLoading(false);
      }
    },
    [holidaysByYear]
  );

  useEffect(() => {
    try {
      localStorage.setItem('ruangkelas_calendar_mode', calendarMode);
    } catch {
      // ignore storage failure
    }
  }, [calendarMode]);

  useEffect(() => {
    if (section === 'kalender' && calendarMode === 'online') {
      void loadHolidaysForYear(calendarYear, false);
    }
  }, [section, calendarMode, calendarYear, loadHolidaysForYear]);

  const activeHolidayMap = useMemo(() => {
    const map: Record<string, CalendarHoliday> = {};
    if (calendarMode !== 'online') return map;
    const yearData = holidaysByYear[calendarYear];
    if (!yearData) return map;
    for (const h of yearData.holidays) {
      map[h.date] = h;
    }
    return map;
  }, [calendarMode, holidaysByYear, calendarYear]);

  const monthHolidays = useMemo(() => {
    if (calendarMode !== 'online') return [];
    const yearData = holidaysByYear[calendarYear];
    if (!yearData) return [];
    return yearData.holidays.filter((h) => h.date.startsWith(selectedMonth));
  }, [calendarMode, holidaysByYear, calendarYear, selectedMonth]);

  const calendarMonthlyStats = useMemo(() => {
    let sakit = 0;
    let izin = 0;
    let alpha = 0;
    let fullClassCount = 0;
    let datesWithAbsence = 0;
    let datesWithFull = 0;
    let filledDatesCount = 0;
    let fullFilledDatesCount = 0;
    let partialFilledDatesCount = 0;
    let emptyEffectiveDatesCount = 0;

    for (const cell of calendarCells) {
      if (!cell.dateStr) continue;
      const entry = calendarDailyMap[cell.dateStr];
      const holiday = activeHolidayMap[cell.dateStr];
      const isEffectiveSchoolDay = !cell.isSunday && !cell.isSaturday && !holiday;
      const recordedCount = entry ? entry.recordedClassIds.size : 0;

      if (entry) {
        sakit += entry.sakit;
        izin += entry.izin;
        alpha += entry.alpha;
        fullClassCount += entry.fullList.length;
        if (entry.sakit > 0 || entry.izin > 0 || entry.alpha > 0) {
          datesWithAbsence += 1;
        }
        if (entry.fullList.length > 0) {
          datesWithFull += 1;
        }
      }

      if (recordedCount > 0) {
        filledDatesCount += 1;
        if (scopedCalendarClasses.length > 0 && recordedCount >= scopedCalendarClasses.length) {
          fullFilledDatesCount += 1;
        } else {
          partialFilledDatesCount += 1;
        }
      } else if (isEffectiveSchoolDay) {
        emptyEffectiveDatesCount += 1;
      }
    }

    return {
      sakit,
      izin,
      alpha,
      totalAbsen: sakit + izin + alpha,
      fullClassCount,
      datesWithAbsence,
      datesWithFull,
      filledDatesCount,
      fullFilledDatesCount,
      partialFilledDatesCount,
      emptyEffectiveDatesCount,
      holidayCount: monthHolidays.length,
    };
  }, [
    calendarCells,
    calendarDailyMap,
    activeHolidayMap,
    scopedCalendarClasses.length,
    monthHolidays,
  ]);

  // Summary counters matching active tab & filter
  const totalSakit = activeSummaryAbsences.filter((a) => a.status === 'Sakit').length;
  const totalIzin = activeSummaryAbsences.filter((a) => a.status === 'Izin').length;
  const totalAlpha = activeSummaryAbsences.filter((a) => a.status === 'Alpha').length;

  async function handleAddAbsence(e: React.FormEvent) {
    e.preventDefault();
    if (!effectiveStudentId) {
      setAbsError('Pilih siswa terlebih dahulu.');
      return;
    }
    setAbsError('');
    setAbsSuccess('');
    setAbsSaving(true);
    const isOverwriting = Boolean(
      editingAbsenceId || existingAbsenceForSelection || existingFullForAbsSelection
    );
    try {
      await api.createAbsence({
        date: absDate,
        classId: effectiveAbsClassId,
        studentId: effectiveStudentId,
        status: absStatus,
        note: absNote,
        replaceId: editingAbsenceId || undefined,
      });
      setAbsNote('');
      setEditingAbsenceId(null);
      setAbsSuccess(
        isOverwriting
          ? `Data lama berhasil ditimpa dengan catatan ${absStatus} terbaru.`
          : `Catatan ${absStatus} berhasil disimpan.`
      );
      await onRefresh();
    } catch (err) {
      setAbsError(err instanceof Error ? err.message : 'Gagal mencatat ketidakhadiran.');
    } finally {
      setAbsSaving(false);
    }
  }

  function handleEditAbsence(item: AbsenceRecord) {
    const targetClass = classes.find((c) => c.id === item.classId);
    if (targetClass) {
      setAbsGradeLevel(targetClass.gradeLevel?.trim() || 'Lainnya');
    }
    setAbsDate(item.date);
    setAbsClassId(item.classId);
    setAbsStudentId(item.studentId);
    setAbsStatus(item.status);
    setAbsNote(item.note || '');
    setEditingAbsenceId(item.id);
    setAbsError('');
    setAbsSuccess('');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async function handleAddFullAttendance(e: React.FormEvent) {
    e.preventDefault();
    if (!effectiveFullGradeLevel) {
      setFullError('Pilih kelas tingkat terlebih dahulu.');
      return;
    }
    if (!effectiveFullClassId) {
      setFullError('Pilih kelas terlebih dahulu.');
      return;
    }
    setFullError('');
    setFullSuccess('');
    setFullSaving(true);
    const isOverwriting = Boolean(
      editingFullId ||
        existingFullForSelection ||
        existingAbsencesForFullSelection.length > 0
    );
    try {
      await api.createFullAttendance({
        date: fullDate,
        classId: effectiveFullClassId,
        note: 'Seluruh siswa hadir 100% (Nihil ketidakhadiran)',
        replaceId: editingFullId || undefined,
      });
      setEditingFullId(null);
      setFullSuccess(
        isOverwriting
          ? 'Data lama berhasil ditimpa dengan data kelas masuk semua terbaru.'
          : 'Data kelas masuk semua (100% hadir) berhasil dicatat.'
      );
      await onRefresh();
    } catch (err) {
      setFullError(err instanceof Error ? err.message : 'Gagal menyimpan kelas masuk semua.');
    } finally {
      setFullSaving(false);
    }
  }

  function handleEditFullAttendance(item: FullAttendanceRecord) {
    const targetClass = classes.find((c) => c.id === item.classId);
    if (targetClass) {
      setFullGradeLevel(targetClass.gradeLevel?.trim() || 'Lainnya');
    }
    setFullDate(item.date);
    setFullClassId(item.classId);
    setEditingFullId(item.id);
    setFullError('');
    setFullSuccess('');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async function handleQuickFullToday(targetClassId: string) {
    setFullError('');
    setFullSuccess('');
    const hadPrevious =
      fullAttendance.some((f) => f.classId === targetClassId && f.date === today) ||
      absences.some((a) => a.classId === targetClassId && a.date === today);
    try {
      await api.createFullAttendance({
        date: today,
        classId: targetClassId,
        note: 'Seluruh siswa hadir 100% (Nihil ketidakhadiran)',
      });
      setFullSuccess(
        hadPrevious
          ? 'Data hari ini berhasil dikirim ulang dan menimpa catatan sebelumnya.'
          : 'Status masuk semua hari ini berhasil disimpan.'
      );
      await onRefresh();
    } catch (err) {
      setFullError(err instanceof Error ? err.message : 'Tidak dapat menandai masuk semua.');
    }
  }

  async function handleDeleteAbsence(id: string) {
    setDeletingAbsenceId(id);
    setAbsError('');
    try {
      await api.deleteAbsence(id);
      if (editingAbsenceId === id) {
        setEditingAbsenceId(null);
      }
      setConfirmDeleteAbsenceId(null);
      setAbsSuccess('Catatan ketidakhadiran berhasil dihapus.');
      await onRefresh();
    } catch (err) {
      setAbsSuccess('');
      setAbsError(err instanceof Error ? err.message : 'Gagal menghapus catatan ketidakhadiran.');
    } finally {
      setDeletingAbsenceId(null);
    }
  }

  async function handleDeleteFullAttendance(id: string) {
    setDeletingFullId(id);
    setFullError('');
    try {
      await api.deleteFullAttendance(id);
      if (editingFullId === id) {
        setEditingFullId(null);
      }
      setConfirmDeleteFullId(null);
      setFullSuccess('Catatan kelas masuk semua berhasil dihapus.');
      await onRefresh();
    } catch (err) {
      setFullSuccess('');
      setFullError(err instanceof Error ? err.message : 'Gagal menghapus catatan kelas masuk semua.');
    } finally {
      setDeletingFullId(null);
    }
  }

  async function handleDeleteAllFullAttendance() {
    setDeletingAllFull(true);
    setFullError('');
    setFullSuccess('');
    try {
      const res = await api.deleteAllFullAttendance();
      setConfirmDeleteAllFull(false);
      setConfirmDeleteFullId(null);
      setEditingFullId(null);
      await onRefresh();
      setFullSuccess(
        res.deletedCount > 0
          ? `Berhasil menghapus semua (${res.deletedCount}) arsip kelas masuk semua.`
          : 'Tidak ada arsip kelas masuk semua yang dihapus.'
      );
    } catch (err) {
      setFullError(
        err instanceof Error ? err.message : 'Gagal menghapus semua arsip kelas masuk semua.'
      );
    } finally {
      setDeletingAllFull(false);
    }
  }

  const filteredRecapStudents = useMemo(() => {
    const q = recapSearch.trim().toLowerCase();
    return students.filter((s) => {
      if (s.status !== 'Aktif') return false;
      const matchClass = usesTieredClassFilter
        ? matchesTieredClass(s.classId)
        : filterClassId === 'ALL' || s.classId === filterClassId;
      const matchSearch =
        !q || s.name.toLowerCase().includes(q) || s.nis.toLowerCase().includes(q);
      return matchClass && matchSearch;
    });
  }, [students, usesTieredClassFilter, matchesTieredClass, filterClassId, recapSearch]);

  const studentRecap = useMemo(() => {
    return filteredRecapStudents.map((stu) => {
      const stuAbs = absences.filter((a) => a.studentId === stu.id);
      const sakit = stuAbs.filter((a) => a.status === 'Sakit').length;
      const izin = stuAbs.filter((a) => a.status === 'Izin').length;
      const alpha = stuAbs.filter((a) => a.status === 'Alpha').length;
      return {
        student: stu,
        className: classes.find((c) => c.id === stu.classId)?.name || '—',
        sakit,
        izin,
        alpha,
        total: sakit + izin + alpha,
      };
    });
  }, [filteredRecapStudents, absences, classes]);

  const recapTotals = useMemo(
    () =>
      studentRecap.reduce(
        (acc, r) => ({
          sakit: acc.sakit + r.sakit,
          izin: acc.izin + r.izin,
          alpha: acc.alpha + r.alpha,
          total: acc.total + r.total,
        }),
        { sakit: 0, izin: 0, alpha: 0, total: 0 }
      ),
    [studentRecap]
  );

  // Rekap Bulanan per siswa
  const monthlyRecap = useMemo(() => {
    return filteredRecapStudents.map((stu) => {
      const stuAbs = monthlyAbsences.filter((a) => a.studentId === stu.id);
      const sakit = stuAbs.filter((a) => a.status === 'Sakit').length;
      const izin = stuAbs.filter((a) => a.status === 'Izin').length;
      const alpha = stuAbs.filter((a) => a.status === 'Alpha').length;
      return {
        student: stu,
        className: classes.find((c) => c.id === stu.classId)?.name || '—',
        sakit,
        izin,
        alpha,
        total: sakit + izin + alpha,
      };
    });
  }, [filteredRecapStudents, monthlyAbsences, classes]);

  const monthlyTotals = useMemo(
    () =>
      monthlyRecap.reduce(
        (acc, r) => ({
          sakit: acc.sakit + r.sakit,
          izin: acc.izin + r.izin,
          alpha: acc.alpha + r.alpha,
          total: acc.total + r.total,
        }),
        { sakit: 0, izin: 0, alpha: 0, total: 0 }
      ),
    [monthlyRecap]
  );

  // Rekap Tahunan (Semester 1 = Juli-Desember, Semester 2 = Januari-Juni) per siswa
  const yearlyRecap = useMemo(() => {
    return filteredRecapStudents.map((stu) => {
      const s1 = yearlyAbsencesSem1.filter((a) => a.studentId === stu.id);
      const s2 = yearlyAbsencesSem2.filter((a) => a.studentId === stu.id);

      const s1Sakit = s1.filter((a) => a.status === 'Sakit').length;
      const s1Izin = s1.filter((a) => a.status === 'Izin').length;
      const s1Alpha = s1.filter((a) => a.status === 'Alpha').length;
      const s1Total = s1Sakit + s1Izin + s1Alpha;

      const s2Sakit = s2.filter((a) => a.status === 'Sakit').length;
      const s2Izin = s2.filter((a) => a.status === 'Izin').length;
      const s2Alpha = s2.filter((a) => a.status === 'Alpha').length;
      const s2Total = s2Sakit + s2Izin + s2Alpha;

      return {
        student: stu,
        className: classes.find((c) => c.id === stu.classId)?.name || '—',
        sem1: { sakit: s1Sakit, izin: s1Izin, alpha: s1Alpha, total: s1Total },
        sem2: { sakit: s2Sakit, izin: s2Izin, alpha: s2Alpha, total: s2Total },
        total: {
          sakit: s1Sakit + s2Sakit,
          izin: s1Izin + s2Izin,
          alpha: s1Alpha + s2Alpha,
          total: s1Total + s2Total,
        },
      };
    });
  }, [filteredRecapStudents, yearlyAbsencesSem1, yearlyAbsencesSem2, classes]);

  const yearlyTotals = useMemo(
    () =>
      yearlyRecap.reduce(
        (acc, r) => ({
          sem1: {
            sakit: acc.sem1.sakit + r.sem1.sakit,
            izin: acc.sem1.izin + r.sem1.izin,
            alpha: acc.sem1.alpha + r.sem1.alpha,
            total: acc.sem1.total + r.sem1.total,
          },
          sem2: {
            sakit: acc.sem2.sakit + r.sem2.sakit,
            izin: acc.sem2.izin + r.sem2.izin,
            alpha: acc.sem2.alpha + r.sem2.alpha,
            total: acc.sem2.total + r.sem2.total,
          },
          total: {
            sakit: acc.total.sakit + r.total.sakit,
            izin: acc.total.izin + r.total.izin,
            alpha: acc.total.alpha + r.total.alpha,
            total: acc.total.total + r.total.total,
          },
        }),
        {
          sem1: { sakit: 0, izin: 0, alpha: 0, total: 0 },
          sem2: { sakit: 0, izin: 0, alpha: 0, total: 0 },
          total: { sakit: 0, izin: 0, alpha: 0, total: 0 },
        }
      ),
    [yearlyRecap]
  );

  const yearlyFullByClass = useMemo(() => {
    const relevantClasses = classes.filter((c) => matchesTieredClass(c.id));
    return relevantClasses.map((cls) => {
      const sem1Count = yearlyFullSem1.filter((f) => f.classId === cls.id).length;
      const sem2Count = yearlyFullSem2.filter((f) => f.classId === cls.id).length;
      return {
        cls,
        sem1Count,
        sem2Count,
        totalCount: sem1Count + sem2Count,
      };
    });
  }, [classes, matchesTieredClass, yearlyFullSem1, yearlyFullSem2]);

  function exportCsv(filename: string, headers: string[], rows: (string | number)[][]) {
    const csvLines = [
      headers.join(','),
      ...rows.map((row) =>
        row.map((cell) => `"${String(cell).replace(/"/g, '""')}"`).join(',')
      ),
    ];
    const blob = new Blob([csvLines.join('\n')], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    URL.revokeObjectURL(url);
  }

  function handleExportMonthlyCsv() {
    exportCsv(
      `rekap-absensi-bulanan-${selectedMonth}.csv`,
      ['No', 'NIS', 'Nama Siswa', 'Kelas', 'Sakit', 'Izin', 'Alpha', 'Total Tidak Hadir'],
      monthlyRecap.map((r, i) => [
        i + 1,
        r.student.nis,
        r.student.name,
        r.className,
        r.sakit,
        r.izin,
        r.alpha,
        r.total,
      ])
    );
  }

  function handleExportRecapExcel() {
    const wb = XLSX.utils.book_new();
    const sheetRows: Array<Record<string, string | number>> = studentRecap.map((r, idx) => ({
      No: idx + 1,
      NIS: r.student.nis,
      'Nama Siswa': r.student.name,
      Kelas: r.className,
      Sakit: r.sakit,
      Izin: r.izin,
      Alpha: r.alpha,
      'Total Tidak Hadir': r.total,
    }));
    if (studentRecap.length > 0) {
      sheetRows.push({
        No: '',
        NIS: '',
        'Nama Siswa': 'Total Keseluruhan',
        Kelas: '',
        Sakit: recapTotals.sakit,
        Izin: recapTotals.izin,
        Alpha: recapTotals.alpha,
        'Total Tidak Hadir': recapTotals.total,
      });
    }
    const ws = XLSX.utils.json_to_sheet(
      sheetRows.length > 0
        ? sheetRows
        : [{ Info: 'Tidak ada data siswa yang sesuai dengan filter.' }]
    );
    ws['!cols'] = [
      { wch: 6 },
      { wch: 16 },
      { wch: 30 },
      { wch: 18 },
      { wch: 10 },
      { wch: 10 },
      { wch: 10 },
      { wch: 18 },
    ];
    XLSX.utils.book_append_sheet(wb, ws, 'Rekap Per Siswa');
    XLSX.writeFile(wb, `rekap-absensi-per-siswa-${today}.xlsx`);
  }

  async function handleDeleteAllAbsences() {
    setDeletingAllAbsences(true);
    setRecapNotice('');
    setAbsError('');
    setAbsSuccess('');
    try {
      const res = await api.deleteAllAbsences();
      setConfirmDeleteAllAbsences(false);
      setConfirmDeleteAbsenceId(null);
      setEditingAbsenceId(null);
      await onRefresh();
      setRecapNoticeTone('success');
      setRecapNotice(
        res.deletedCount > 0
          ? `Berhasil menghapus semua (${res.deletedCount}) catatan ketidakhadiran siswa.`
          : 'Tidak ada catatan ketidakhadiran yang dihapus.'
      );
    } catch (err) {
      setRecapNoticeTone('error');
      setRecapNotice(
        err instanceof Error ? err.message : 'Gagal menghapus semua data ketidakhadiran.'
      );
    } finally {
      setDeletingAllAbsences(false);
    }
  }

  function handleExportYearlyCsv() {
    exportCsv(
      `rekap-absensi-tahunan-${selectedAcademicYear.replace('/', '-')}.csv`,
      [
        'No',
        'NIS',
        'Nama Siswa',
        'Kelas',
        `Sem 1 Sakit (Jul-Des ${semesterRange.startYear})`,
        `Sem 1 Izin (Jul-Des ${semesterRange.startYear})`,
        `Sem 1 Alpha (Jul-Des ${semesterRange.startYear})`,
        'Sem 1 Total',
        `Sem 2 Sakit (Jan-Jun ${semesterRange.endYear})`,
        `Sem 2 Izin (Jan-Jun ${semesterRange.endYear})`,
        `Sem 2 Alpha (Jan-Jun ${semesterRange.endYear})`,
        'Sem 2 Total',
        'Tahunan Sakit',
        'Tahunan Izin',
        'Tahunan Alpha',
        'Total 1 Tahun',
      ],
      yearlyRecap.map((r, i) => [
        i + 1,
        r.student.nis,
        r.student.name,
        r.className,
        r.sem1.sakit,
        r.sem1.izin,
        r.sem1.alpha,
        r.sem1.total,
        r.sem2.sakit,
        r.sem2.izin,
        r.sem2.alpha,
        r.sem2.total,
        r.total.sakit,
        r.total.izin,
        r.total.alpha,
        r.total.total,
      ])
    );
  }

  async function handleSaveTruancy(e: React.FormEvent) {
    e.preventDefault();
    if (!effectiveMbolosClassId || !effectiveMbolosStudentId) {
      setMbolosError('Pilih kelas dan siswa terlebih dahulu.');
      return;
    }
    const cleanSlot = mbolosHourSlot.trim();
    if (!cleanSlot) {
      setMbolosError('Jam pelajaran wajib diisi (misal: Jam ke 1-2).');
      return;
    }
    setMbolosError('');
    setMbolosSuccess('');
    setMbolosSaving(true);
    const isOverwriting = Boolean(editingTruancyId || existingTruancyForSelection);
    try {
      await api.createTruancy({
        date: mbolosDate,
        classId: effectiveMbolosClassId,
        studentId: effectiveMbolosStudentId,
        hourSlot: cleanSlot,
        subject: mbolosSubject.trim(),
        note: mbolosNote.trim(),
        recordedBy: mbolosRecordedBy.trim() || undefined,
        replaceId: editingTruancyId || undefined,
      });
      setMbolosNote('');
      setEditingTruancyId(null);
      setMbolosSuccess(
        isOverwriting
          ? `Catatan siswa mbolos pada ${cleanSlot} berhasil diperbarui.`
          : `Catatan siswa mbolos pada ${cleanSlot} berhasil disimpan.`
      );
      await onRefresh();
    } catch (err) {
      setMbolosError(err instanceof Error ? err.message : 'Gagal menyimpan catatan siswa mbolos.');
    } finally {
      setMbolosSaving(false);
    }
  }

  function handleEditTruancy(item: TruancyRecord) {
    const targetClass = classes.find((c) => c.id === item.classId);
    if (targetClass) {
      setMbolosGradeLevel(targetClass.gradeLevel?.trim() || 'Lainnya');
    }
    setMbolosDate(item.date);
    setMbolosClassId(item.classId);
    setMbolosStudentId(item.studentId);
    setMbolosHourSlot(item.hourSlot || 'Jam ke 1-2');
    setMbolosSubject(item.subject || '');
    setMbolosNote(item.note || '');
    setMbolosRecordedBy(item.recordedBy || '');
    setEditingTruancyId(item.id);
    setMbolosError('');
    setMbolosSuccess('');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async function handleDeleteTruancy(id: string) {
    setDeletingTruancyId(id);
    setMbolosError('');
    try {
      await api.deleteTruancy(id);
      if (editingTruancyId === id) {
        setEditingTruancyId(null);
      }
      setConfirmDeleteTruancyId(null);
      setMbolosSuccess('Catatan siswa mbolos berhasil dihapus.');
      await onRefresh();
    } catch (err) {
      setMbolosSuccess('');
      setMbolosError(err instanceof Error ? err.message : 'Gagal menghapus catatan siswa mbolos.');
    } finally {
      setDeletingTruancyId(null);
    }
  }

  async function handleDeleteAllTruancies() {
    setDeletingAllTruancies(true);
    setMbolosError('');
    setMbolosSuccess('');
    try {
      const res = await api.deleteAllTruancies();
      setConfirmDeleteAllTruancies(false);
      setConfirmDeleteTruancyId(null);
      setEditingTruancyId(null);
      await onRefresh();
      setMbolosSuccess(
        res.deletedCount > 0
          ? `Berhasil menghapus semua (${res.deletedCount}) catatan siswa mbolos.`
          : 'Tidak ada catatan siswa mbolos yang dihapus.'
      );
    } catch (err) {
      setMbolosError(err instanceof Error ? err.message : 'Gagal menghapus semua catatan mbolos.');
    } finally {
      setDeletingAllTruancies(false);
    }
  }

  function handleExportMbolosDailyCsv() {
    exportCsv(
      `rekap-mbolos-harian-${statusDate}.csv`,
      ['No', 'Tanggal', 'NIS', 'Nama Siswa', 'Kelas', 'Jam Pelajaran', 'Mata Pelajaran', 'Keterangan', 'Pelapor'],
      dailyTruancies.map((item, idx) => {
        const stu = students.find((s) => s.id === item.studentId);
        const cls = classes.find((c) => c.id === item.classId);
        return [
          idx + 1,
          item.date,
          stu?.nis || '-',
          stu?.name || 'Siswa Dihapus',
          cls?.name || '-',
          item.hourSlot,
          item.subject || '-',
          item.note || '-',
          item.recordedBy || '-',
        ];
      })
    );
  }

  function handleExportMbolosDailyExcel() {
    const wb = XLSX.utils.book_new();
    const rows: Array<Record<string, string | number>> = dailyTruancies.map((item, idx) => {
      const stu = students.find((s) => s.id === item.studentId);
      const cls = classes.find((c) => c.id === item.classId);
      return {
        No: idx + 1,
        Tanggal: item.date,
        NIS: stu?.nis || '-',
        'Nama Siswa': stu?.name || 'Siswa Dihapus',
        Kelas: cls?.name || '-',
        'Jam Pelajaran': item.hourSlot,
        'Mata Pelajaran': item.subject || '-',
        Keterangan: item.note || '-',
        Pelapor: item.recordedBy || '-',
      };
    });
    const ws = XLSX.utils.json_to_sheet(
      rows.length > 0 ? rows : [{ Info: 'Tidak ada data siswa mbolos pada tanggal ini.' }]
    );
    ws['!cols'] = [
      { wch: 6 },
      { wch: 13 },
      { wch: 15 },
      { wch: 28 },
      { wch: 14 },
      { wch: 18 },
      { wch: 22 },
      { wch: 30 },
      { wch: 22 },
    ];
    XLSX.utils.book_append_sheet(wb, ws, 'Rekap Mbolos Harian');
    XLSX.writeFile(wb, `rekap-mbolos-harian-${statusDate}.xlsx`);
  }

  function handleExportMbolosMonthlyCsv() {
    exportCsv(
      `rekap-mbolos-bulanan-${selectedMonth}.csv`,
      ['No', 'NIS', 'Nama Siswa', 'Kelas', 'Jumlah Kejadian', 'Jumlah Hari', 'Rincian Tanggal & Jam'],
      monthlyMbolosStudentRecap.map((r, i) => [
        i + 1,
        r.student.nis,
        r.student.name,
        r.className,
        r.count,
        r.uniqueDates,
        r.items.map((it) => `${it.date} (${it.hourSlot}${it.subject ? ' · ' + it.subject : ''})`).join('; ') || '-',
      ])
    );
  }

  function handleExportMbolosMonthlyExcel() {
    const wb = XLSX.utils.book_new();
    const rows: Array<Record<string, string | number>> = monthlyMbolosStudentRecap.map((r, idx) => ({
      No: idx + 1,
      NIS: r.student.nis,
      'Nama Siswa': r.student.name,
      Kelas: r.className,
      'Jumlah Kejadian': r.count,
      'Jumlah Hari': r.uniqueDates,
      'Rincian Tanggal & Jam':
        r.items.map((it) => `${it.date} (${it.hourSlot}${it.subject ? ' · ' + it.subject : ''})`).join('; ') || '-',
    }));
    const ws = XLSX.utils.json_to_sheet(
      rows.length > 0 ? rows : [{ Info: 'Tidak ada data siswa mbolos pada bulan ini.' }]
    );
    ws['!cols'] = [
      { wch: 6 },
      { wch: 15 },
      { wch: 28 },
      { wch: 15 },
      { wch: 16 },
      { wch: 14 },
      { wch: 52 },
    ];
    XLSX.utils.book_append_sheet(wb, ws, 'Rekap Mbolos Bulanan');
    XLSX.writeFile(wb, `rekap-mbolos-bulanan-${selectedMonth}.xlsx`);
  }

  function handleExportMbolosYearlyCsv() {
    exportCsv(
      `rekap-mbolos-tahunan-${selectedAcademicYear.replace('/', '-')}.csv`,
      [
        'No',
        'NIS',
        'Nama Siswa',
        'Kelas',
        `Semester 1 (Jul-Des ${semesterRange.startYear})`,
        `Semester 2 (Jan-Jun ${semesterRange.endYear})`,
        'Total 1 Tahun',
        'Rincian Kejadian',
      ],
      yearlyMbolosStudentRecap.map((r, i) => [
        i + 1,
        r.student.nis,
        r.student.name,
        r.className,
        r.sem1Count,
        r.sem2Count,
        r.totalCount,
        r.items.map((it) => `${it.date} (${it.hourSlot}${it.subject ? ' · ' + it.subject : ''})`).join('; ') || '-',
      ])
    );
  }

  function handleExportMbolosYearlyExcel() {
    const wb = XLSX.utils.book_new();
    const rows: Array<Record<string, string | number>> = yearlyMbolosStudentRecap.map((r, idx) => ({
      No: idx + 1,
      NIS: r.student.nis,
      'Nama Siswa': r.student.name,
      Kelas: r.className,
      [`Semester 1 (Jul-Des ${semesterRange.startYear})`]: r.sem1Count,
      [`Semester 2 (Jan-Jun ${semesterRange.endYear})`]: r.sem2Count,
      'Total 1 Tahun': r.totalCount,
      'Rincian Kejadian':
        r.items.map((it) => `${it.date} (${it.hourSlot}${it.subject ? ' · ' + it.subject : ''})`).join('; ') || '-',
    }));
    const ws = XLSX.utils.json_to_sheet(
      rows.length > 0 ? rows : [{ Info: 'Tidak ada data siswa mbolos pada tahun ajaran ini.' }]
    );
    ws['!cols'] = [
      { wch: 6 },
      { wch: 15 },
      { wch: 28 },
      { wch: 15 },
      { wch: 24 },
      { wch: 24 },
      { wch: 16 },
      { wch: 52 },
    ];
    XLSX.utils.book_append_sheet(wb, ws, 'Rekap Mbolos Tahunan');
    XLSX.writeFile(wb, `rekap-mbolos-tahunan-${selectedAcademicYear.replace('/', '-')}.xlsx`);
  }

  const sectionMeta: Record<AttendanceSection, { title: string; description: string }> = {
    ketidakhadiran: {
      title: 'Absensi — Sakit / Izin / Alpha',
      description:
        'Pencatatan khusus siswa yang tidak hadir beserta riwayat keterangan harian per kelas.',
    },
    'masuk-semua': {
      title: 'Absensi — Kelas Masuk Semua',
      description:
        'Arsip tersendiri untuk menandai dan mencatat kelas dengan kehadiran penuh 100% setiap hari.',
    },
    'status-hari-ini': {
      title: 'Absensi — Status Kelas Hari Ini',
      description:
        'Pantau ringkasan kehadiran harian seluruh kelas secara langsung berdasarkan tingkat dan kelas.',
    },
    kalender: {
      title: 'Absensi — Tampilan Kalender',
      description:
        'Visualisasi kalender bulanan untuk memantau distribusi Sakit, Izin, Alpha, dan Kelas Masuk Semua per tanggal.',
    },
    rekap: {
      title: 'Absensi — Rekap Per Siswa',
      description:
        'Akumulasi total ketidakhadiran Sakit, Izin, dan Alpha per siswa sepanjang tahun berjalan.',
    },
    'rekap-bulanan': {
      title: 'Absensi — Rekap Bulanan',
      description:
        'Ringkasan ketidakhadiran siswa dan hari kelas masuk penuh pada bulan terpilih beserta ekspor CSV.',
    },
    'rekap-tahunan': {
      title: 'Absensi — Rekap Tahunan',
      description:
        'Akumulasi ketidakhadiran Semester 1 (Juli–Desember) dan Semester 2 (Januari–Juni) dalam satu tahun ajaran.',
    },
    'mbolos-input': {
      title: 'Absensi — Input Siswa Mbolos',
      description:
        'Catat siswa yang meninggalkan jam pelajaran tanpa izin (mbolos) per jam pelajaran tanpa mengubah absensi pagi.',
    },
    'mbolos-harian': {
      title: 'Absensi — Rekap Mbolos Harian',
      description:
        'Pantau kejadian siswa membolos jam pelajaran pada tanggal tertentu beserta ringkasan per kelas.',
    },
    'mbolos-bulanan': {
      title: 'Absensi — Rekap Mbolos Bulanan',
      description:
        'Akumulasi frekuensi siswa mbolos dalam satu bulan terpilih beserta rincian jam dan ekspor CSV/Excel.',
    },
    'mbolos-tahunan': {
      title: 'Absensi — Rekap Mbolos Tahunan',
      description:
        'Rekap siswa mbolos Semester 1 (Juli–Desember) dan Semester 2 (Januari–Juni) dalam satu tahun ajaran.',
    },
  };

  const isMbolosSection = section.startsWith('mbolos-');

  return (
    <div className="space-y-6">
      {/* Header Top (Keterangan di atas) & Tombol/Filter Fungsi di bawah (kecuali Sakit / Izin / Alpha dan Input Siswa Mbolos) */}
      <div className="bg-gradient-to-r from-amber-50/90 via-white to-sky-50/80 border border-amber-200/70 rounded-2xl p-5 sm:px-6 shadow-xs flex flex-col gap-4">
        <div className={section !== 'ketidakhadiran' && section !== 'mbolos-input' ? 'border-b border-amber-200/60 pb-4' : ''}>
          <h2 className="text-xl font-bold text-slate-900">{sectionMeta[section].title}</h2>
          <p className="text-sm text-slate-600 mt-1">{sectionMeta[section].description}</p>
        </div>

        {section !== 'ketidakhadiran' && section !== 'mbolos-input' && (
        <div className="flex flex-wrap items-end justify-between gap-3">
          <div className="flex flex-wrap items-end gap-2.5">
            {usesTieredClassFilter ? (
              <>
                <div className="flex flex-col gap-1">
                  <label
                    htmlFor="rekap-grade-level"
                    className="text-[11px] font-semibold text-slate-600 inline-flex items-center gap-1"
                  >
                    <span>1. Pilih Kelas Tingkat</span>
                    {lockClassSelection && (
                      <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                        <Lock className="w-2.5 h-2.5" />
                        Terkunci
                      </span>
                    )}
                  </label>
                  <select
                    id="rekap-grade-level"
                    value={effectiveRekapGradeLevel}
                    disabled={lockClassSelection}
                    onChange={(e) => {
                      setRekapGradeLevel(e.target.value);
                      setFilterClassId('ALL');
                    }}
                    className="px-3 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-amber-500 min-w-[155px]"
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
                    htmlFor="rekap-class-choice"
                    className="text-[11px] font-semibold text-slate-600 inline-flex items-center gap-1"
                  >
                    <span>2. Pilih Kelas</span>
                    {lockClassSelection && (
                      <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                        <Lock className="w-2.5 h-2.5" />
                        Terkunci
                      </span>
                    )}
                  </label>
                  <select
                    id="rekap-class-choice"
                    value={effectiveRekapClassId}
                    onChange={(e) => setFilterClassId(e.target.value)}
                    disabled={lockClassSelection || rekapClassesByGrade.length === 0}
                    className="px-3 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-amber-500 min-w-[175px]"
                  >
                    {!lockClassSelection && (
                      <option value="ALL">
                        {effectiveRekapGradeLevel === 'ALL'
                          ? 'Semua Kelas'
                          : `Semua Kelas (${effectiveRekapGradeLevel})`}
                      </option>
                    )}
                    {rekapClassesByGrade.map((c) => (
                      <option key={c.id} value={c.id}>
                        {c.name}
                      </option>
                    ))}
                  </select>
                </div>
              </>
            ) : (
              <div className="inline-flex items-center gap-1.5">
                <select
                  value={effectiveRekapClassId}
                  disabled={lockClassSelection}
                  onChange={(e) => setFilterClassId(e.target.value)}
                  aria-label="Filter Kelas"
                  className="px-3 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-amber-500"
                >
                  {!lockClassSelection && <option value="ALL">Semua Kelas</option>}
                  {classes.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.name}
                    </option>
                  ))}
                </select>
                {lockClassSelection && (
                  <span className="inline-flex items-center gap-1 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-2 py-1 rounded-md whitespace-nowrap">
                    <Lock className="w-3 h-3" />
                    Terkunci
                  </span>
                )}
              </div>
            )}

            {(section === 'status-hari-ini' || section === 'mbolos-harian') && (
              <div className="flex flex-col gap-1">
                <label
                  htmlFor="status-kelas-date-filter"
                  className="text-[11px] font-semibold text-slate-600"
                >
                  Tanggal Pantauan
                </label>
                <div className="flex items-center gap-2">
                  <input
                    id="status-kelas-date-filter"
                    type="date"
                    value={statusDate}
                    onChange={(e) => setStatusDate(e.target.value || today)}
                    aria-label="Tanggal Pantauan"
                    className="px-3 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500"
                  />
                  {statusDate !== today && (
                    <button
                      type="button"
                      onClick={() => setStatusDate(today)}
                      className="px-2.5 py-1.5 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg cursor-pointer whitespace-nowrap"
                    >
                      Hari Ini
                    </button>
                  )}
                </div>
              </div>
            )}

            {section === 'masuk-semua' && (
              <div className="flex flex-col gap-1">
                <label
                  htmlFor="masuk-semua-date-filter"
                  className="text-[11px] font-semibold text-slate-600"
                >
                  Filter Tanggal
                </label>
                <div className="flex items-center gap-2">
                  <input
                    id="masuk-semua-date-filter"
                    type="date"
                    value={filterDate}
                    onChange={(e) => setFilterDate(e.target.value)}
                    aria-label="Filter Tanggal"
                    className="px-3 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500"
                  />
                  {filterDate && (
                    <button
                      type="button"
                      onClick={() => setFilterDate('')}
                      className="text-xs font-semibold text-amber-700 hover:text-amber-800 hover:underline cursor-pointer whitespace-nowrap"
                    >
                      Reset Tanggal
                    </button>
                  )}
                </div>
              </div>
            )}

            {(section === 'rekap-bulanan' || section === 'kalender' || section === 'mbolos-bulanan') && (
              <div className="flex flex-col gap-1">
                <span className="text-[11px] font-semibold text-slate-600">Pilih Bulan</span>
                <div className="flex flex-wrap items-center gap-1.5">
                  {(section === 'kalender' || section === 'mbolos-bulanan') && (
                    <button
                      type="button"
                      onClick={() => setSelectedMonth((m) => shiftMonth(m, -1))}
                      aria-label="Bulan Sebelumnya"
                      className="p-1.5 border border-slate-300 rounded-lg bg-white hover:bg-slate-50 text-slate-700 cursor-pointer"
                    >
                      <ChevronLeft className="w-3.5 h-3.5" />
                    </button>
                  )}
                  <input
                    type="month"
                    value={selectedMonth}
                    onChange={(e) => setSelectedMonth(e.target.value || defaultMonth)}
                    aria-label="Pilih Bulan"
                    className="px-3 py-1.5 text-xs font-mono border border-sky-200 rounded-lg bg-sky-50/40 text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-500"
                  />
                  {(section === 'kalender' || section === 'mbolos-bulanan') && (
                    <>
                      <button
                        type="button"
                        onClick={() => setSelectedMonth((m) => shiftMonth(m, 1))}
                        aria-label="Bulan Berikutnya"
                        className="p-1.5 border border-slate-300 rounded-lg bg-white hover:bg-slate-50 text-slate-700 cursor-pointer"
                      >
                        <ChevronRight className="w-3.5 h-3.5" />
                      </button>
                      <button
                        type="button"
                        onClick={() => {
                          setSelectedMonth(defaultMonth);
                          setSelectedCalendarDate(today);
                        }}
                        className="px-2.5 py-1.5 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg cursor-pointer whitespace-nowrap"
                      >
                        Bulan Ini
                      </button>
                    </>
                  )}
                  <span className="text-xs font-semibold text-sky-800 whitespace-nowrap ml-1">
                    {formatMonthLabel(selectedMonth)}
                  </span>
                </div>
              </div>
            )}

            {(section === 'rekap-tahunan' || section === 'mbolos-tahunan') && (
              <>
                <div className="flex flex-col gap-1">
                  <label
                    htmlFor="rekap-academic-year"
                    className="text-[11px] font-semibold text-slate-600"
                  >
                    Tahun Ajaran
                  </label>
                  <select
                    id="rekap-academic-year"
                    value={selectedAcademicYear}
                    onChange={(e) => setSelectedAcademicYear(e.target.value)}
                    aria-label="Pilih Tahun Ajaran"
                    className="px-3 py-1.5 text-xs font-semibold border border-violet-200 rounded-lg bg-violet-50/40 text-violet-900 focus:outline-none focus:ring-2 focus:ring-violet-500"
                  >
                    {academicYearOptions.map((ay) => (
                      <option key={ay} value={ay}>
                        Tahun Ajaran {ay}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="flex flex-col gap-1">
                  <label
                    htmlFor="rekap-semester-filter"
                    className="text-[11px] font-semibold text-slate-600"
                  >
                    Semester
                  </label>
                  <select
                    id="rekap-semester-filter"
                    value={semesterFilter}
                    onChange={(e) => setSemesterFilter(e.target.value as SemesterFilter)}
                    aria-label="Filter Semester"
                    className="px-3 py-1.5 text-xs font-medium border border-violet-200 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-violet-500"
                  >
                    <option value="all">Semua (Semester 1 &amp; 2)</option>
                    <option value="sem1">Semester 1 (Juli – Desember)</option>
                    <option value="sem2">Semester 2 (Januari – Juni)</option>
                  </select>
                </div>
              </>
            )}

            {(section === 'rekap' ||
              section === 'rekap-bulanan' ||
              section === 'rekap-tahunan' ||
              section === 'mbolos-harian' ||
              section === 'mbolos-bulanan' ||
              section === 'mbolos-tahunan') && (
              <div className="flex flex-col gap-1 w-full sm:w-60">
                <label
                  htmlFor="rekap-search-input"
                  className="text-[11px] font-semibold text-slate-600"
                >
                  Cari Siswa
                </label>
                <div className="relative">
                  <Search className="w-3.5 h-3.5 text-amber-500 absolute left-3 top-1/2 -translate-y-1/2" />
                  <input
                    id="rekap-search-input"
                    type="text"
                    value={recapSearch}
                    onChange={(e) => setRecapSearch(e.target.value)}
                    placeholder="Cari nama atau NIS..."
                    className="w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                  />
                </div>
              </div>
            )}
          </div>

          {section !== 'masuk-semua' && (
            <div className="text-xs text-slate-500">
              {section === 'mbolos-harian'
                ? `Pantauan siswa mbolos tanggal ${formatFullIndoDate(statusDate)} (terpisah dari absensi S/I/A)`
                : section === 'mbolos-bulanan'
                ? `Akumulasi siswa meninggalkan jam pelajaran pada ${formatMonthLabel(selectedMonth)}`
                : section === 'mbolos-tahunan'
                ? 'Akumulasi siswa mbolos Semester 1 (Juli–Desember) • Semester 2 (Januari–Juni)'
                : section === 'rekap-tahunan'
                ? 'Semester 1 (Juli–Desember) • Semester 2 (Januari–Juni)'
                : section === 'status-hari-ini'
                ? `Status kehadiran tanggal ${formatFullIndoDate(statusDate)}`
                : section === 'kalender'
                ? 'Klik tanggal di kalender untuk melihat detail kehadiran hari tersebut.'
                : 'Siswa di luar daftar Sakit, Izin, atau Alpha otomatis terhitung hadir.'}
            </div>
          )}
        </div>
        )}
      </div>

      {/* 4-Column Summary Strip (Disembunyikan pada Sakit / Izin / Alpha & sub-menu Siswa Mbolos) */}
      {section !== 'ketidakhadiran' && !isMbolosSection && (
        <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
          <div className="bg-gradient-to-br from-sky-50/90 via-white to-blue-50/60 border border-sky-200/80 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1.5 bg-gradient-to-r from-sky-500 to-blue-500" />
            <div className="px-5 py-4">
              <div className="text-xs font-semibold text-sky-700">Total Sakit</div>
              <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
                {totalSakit}
              </div>
            </div>
          </div>
          <div className="bg-gradient-to-br from-amber-50/90 via-white to-orange-50/60 border border-amber-200/80 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1.5 bg-gradient-to-r from-amber-500 to-orange-500" />
            <div className="px-5 py-4">
              <div className="text-xs font-semibold text-amber-700">Total Izin</div>
              <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
                {totalIzin}
              </div>
            </div>
          </div>
          <div className="bg-gradient-to-br from-rose-50/90 via-white to-pink-50/60 border border-rose-200/80 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1.5 bg-gradient-to-r from-rose-500 to-pink-500" />
            <div className="px-5 py-4">
              <div className="text-xs font-semibold text-rose-700">Total Alpha</div>
              <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
                {totalAlpha}
              </div>
            </div>
          </div>
          <div className="bg-gradient-to-br from-emerald-50/90 via-white to-teal-50/60 border border-emerald-200/80 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1.5 bg-gradient-to-r from-emerald-500 to-teal-500" />
            <div className="px-5 py-4">
              <div className="text-xs font-semibold text-emerald-700">Kelas Masuk Semua</div>
              <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
                {activeSummaryFullAttendance.length}
              </div>
            </div>
          </div>
        </div>
      )}

      {/* TAB 1: INPUT & DATA SAKIT, IZIN, ALPHA */}
      {section === 'ketidakhadiran' && (
        <div className="space-y-6">
          {/* 1. Form Catat Sakit, Izin, atau Alpha */}
          <form
            onSubmit={handleAddAbsence}
            className="bg-white border border-amber-100 rounded-2xl overflow-hidden shadow-xs"
          >
            <div className="h-1.5 bg-gradient-to-r from-amber-500 via-orange-500 to-rose-500" />
            <div className="p-6 space-y-4">
              <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div className="flex items-center gap-2.5">
                  <div className="w-8 h-8 rounded-lg bg-amber-100/80 text-amber-700 flex items-center justify-center shrink-0">
                    <UserX className="w-4 h-4" />
                  </div>
                  <h3 className="text-base font-semibold text-slate-900">
                    Catat Sakit, Izin, atau Alpha
                  </h3>
                </div>
                <span className="text-xs text-slate-500">
                  Khusus pencatatan siswa yang tidak hadir
                </span>
              </div>

              {absError && (
                <div className="text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg p-3">
                  {absError}
                </div>
              )}
              {absSuccess && (
                <div className="text-xs text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-lg p-3">
                  {absSuccess}
                </div>
              )}
              {(editingAbsenceId || existingAbsenceForSelection || existingFullForAbsSelection) && (
                <div className="text-xs text-amber-900 bg-amber-50 border border-amber-200 rounded-lg p-3 flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <span className="font-semibold">
                      {editingAbsenceId
                        ? 'Mode Perbaikan / Kirim Ulang: '
                        : 'Data sudah tersimpan: '}
                    </span>
                    {existingAbsenceForSelection ? (
                      <>
                        Siswa ini sudah tercatat{' '}
                        <span className="font-semibold">{existingAbsenceForSelection.status}</span>{' '}
                        pada tanggal <span className="font-mono">{absDate}</span>
                        {existingAbsenceForSelection.note
                          ? ` (${existingAbsenceForSelection.note})`
                          : ''}
                        . Mengirim ulang akan langsung menimpa data lama.
                      </>
                    ) : existingFullForAbsSelection ? (
                      <>
                        Kelas ini tercatat <span className="font-semibold">Masuk Semua (100%)</span>{' '}
                        pada tanggal <span className="font-mono">{absDate}</span>. Mengirim
                        ketidakhadiran akan langsung menimpa status Masuk Semua.
                      </>
                    ) : (
                      <>
                        Mengirim ulang akan mengganti catatan lama yang dipilih dengan data terbaru.
                      </>
                    )}
                  </div>
                  <div className="flex items-center gap-2 shrink-0">
                    {existingAbsenceForSelection && !editingAbsenceId && (
                      <button
                        type="button"
                        onClick={() => handleEditAbsence(existingAbsenceForSelection)}
                        className="px-2.5 py-1 text-xs font-semibold text-amber-900 bg-white border border-amber-300 hover:bg-amber-100 rounded-md cursor-pointer"
                      >
                        Muat Data Lama
                      </button>
                    )}
                    {editingAbsenceId && (
                      <button
                        type="button"
                        onClick={() => {
                          setEditingAbsenceId(null);
                          setAbsNote('');
                        }}
                        className="px-2.5 py-1 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-md cursor-pointer"
                      >
                        Batal Edit
                      </button>
                    )}
                  </div>
                </div>
              )}

              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-4">
                <div className="lg:col-span-2">
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    Tanggal
                  </label>
                  <input
                    type="date"
                    required
                    value={absDate}
                    onChange={(e) => setAbsDate(e.target.value)}
                    className="w-full px-3 py-2 text-sm font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
                  />
                </div>

                <div className="lg:col-span-2">
                  <label
                    htmlFor="abs-grade-level"
                    className="block text-xs font-semibold text-slate-700 mb-1.5"
                  >
                    <span className="inline-flex items-center gap-1.5">
                      <span>Kelas Tingkat</span>
                      {lockClassSelection && (
                        <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                          <Lock className="w-2.5 h-2.5" />
                          Terkunci
                        </span>
                      )}
                    </span>
                  </label>
                  <select
                    id="abs-grade-level"
                    value={effectiveAbsGradeLevel}
                    disabled={lockClassSelection}
                    onChange={(e) => {
                      setAbsGradeLevel(e.target.value);
                      setAbsClassId('');
                      setAbsStudentId('');
                    }}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-amber-500"
                  >
                    {lockClassSelection ? (
                      <option value={effectiveAbsGradeLevel}>{effectiveAbsGradeLevel}</option>
                    ) : (
                      <>
                        {gradeLevelOptions.map((lvl) => (
                          <option key={lvl} value={lvl}>
                            {lvl}
                          </option>
                        ))}
                      </>
                    )}
                  </select>
                </div>

                <div className="lg:col-span-2">
                  <label
                    htmlFor="abs-class-select"
                    className="block text-xs font-semibold text-slate-700 mb-1.5"
                  >
                    <span className="inline-flex items-center gap-1.5">
                      <span>Kelas</span>
                      {lockClassSelection && (
                        <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                          <Lock className="w-2.5 h-2.5" />
                          Terkunci
                        </span>
                      )}
                    </span>
                  </label>
                  <select
                    id="abs-class-select"
                    value={effectiveAbsClassId}
                    onChange={(e) => {
                      setAbsClassId(e.target.value);
                      setAbsStudentId('');
                    }}
                    disabled={lockClassSelection || absClassesByGrade.length === 0}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-amber-500"
                  >
                    {lockClassSelection && lockedClassObj ? (
                      <option value={lockedClassObj.id}>{lockedClassObj.name}</option>
                    ) : (
                      <>
                        {absClassesByGrade.map((c) => (
                          <option key={c.id} value={c.id}>
                            {c.name}
                          </option>
                        ))}
                        {absClassesByGrade.length === 0 && (
                          <option value="">Belum ada kelas</option>
                        )}
                      </>
                    )}
                  </select>
                </div>

                <div className="lg:col-span-3">
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    Nama Siswa
                  </label>
                  <select
                    value={effectiveStudentId}
                    onChange={(e) => setAbsStudentId(e.target.value)}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-amber-500"
                  >
                    {studentsInSelectedClass.map((s) => (
                      <option key={s.id} value={s.id}>
                        {s.name} ({s.nis})
                      </option>
                    ))}
                    {studentsInSelectedClass.length === 0 && (
                      <option value="">Belum ada siswa aktif di kelas ini</option>
                    )}
                  </select>
                </div>

                <div className="sm:col-span-2 lg:col-span-3">
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    Status Ketidakhadiran
                  </label>
                  <div className="grid grid-cols-3 gap-1.5">
                    {(['Sakit', 'Izin', 'Alpha'] as AbsenceStatus[]).map((st) => (
                      <button
                        key={st}
                        type="button"
                        onClick={() => setAbsStatus(st)}
                        className={`py-2 px-2 text-xs font-semibold rounded-lg border transition-all cursor-pointer ${
                          absStatus === st
                            ? st === 'Sakit'
                              ? 'bg-sky-50 border-sky-500 text-sky-800 shadow-xs'
                              : st === 'Izin'
                              ? 'bg-amber-50 border-amber-500 text-amber-800 shadow-xs'
                              : 'bg-rose-50 border-rose-500 text-rose-800 shadow-xs'
                            : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'
                        }`}
                      >
                        {st}
                      </button>
                    ))}
                  </div>
                </div>
              </div>

              <div className="grid grid-cols-1 lg:grid-cols-12 gap-4 items-end">
                <div className="lg:col-span-9">
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    Keterangan / Catatan
                  </label>
                  <input
                    type="text"
                    value={absNote}
                    onChange={(e) => setAbsNote(e.target.value)}
                    placeholder="Misal: Surat dokter, izin acara keluarga, atau belum ada keterangan..."
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
                  />
                </div>

                <div className="lg:col-span-3">
                  <button
                    type="submit"
                    disabled={absSaving || !effectiveStudentId}
                    className={`w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer ${
                      editingAbsenceId || existingAbsenceForSelection || existingFullForAbsSelection
                        ? 'bg-gradient-to-r from-indigo-600 to-amber-600 hover:from-indigo-700 hover:to-amber-700'
                        : 'bg-gradient-to-r from-amber-600 to-orange-600 hover:from-amber-700 hover:to-orange-700'
                    }`}
                  >
                    {editingAbsenceId || existingAbsenceForSelection || existingFullForAbsSelection ? (
                      <RefreshCw className="w-4 h-4" />
                    ) : (
                      <Plus className="w-4 h-4" />
                    )}
                    {absSaving
                      ? 'Menyimpan...'
                      : editingAbsenceId ||
                        existingAbsenceForSelection ||
                        existingFullForAbsSelection
                      ? 'Kirim Ulang & Timpa Data'
                      : 'Simpan Ketidakhadiran'}
                  </button>
                </div>
              </div>
            </div>
          </form>

          {/* 2. Daftar Siswa Tidak Hadir (Sakit, Izin, Alpha) */}
          <div className="bg-white border border-amber-100 rounded-2xl overflow-hidden shadow-xs">
            <div className="px-6 py-4 bg-gradient-to-r from-amber-50/70 via-white to-rose-50/50 border-b border-amber-100 flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 className="text-base font-semibold text-slate-900">
                  Daftar Siswa Tidak Hadir (Sakit, Izin, Alpha)
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Menampilkan {filteredAbsences.length} catatan ketidakhadiran
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-2.5">
                <button
                  type="button"
                  onClick={() => onNavigateSection?.('masuk-semua')}
                  className="text-xs font-semibold text-emerald-700 hover:text-emerald-800 hover:underline whitespace-nowrap shrink-0 cursor-pointer"
                >
                  Buka Arsip Kelas Masuk Semua →
                </button>
                {isAdmin && (
                  <button
                    type="button"
                    onClick={() => {
                      setRecapNotice('');
                      setConfirmDeleteAllAbsences(true);
                    }}
                    disabled={absences.length === 0 || deletingAllAbsences}
                    className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                    Hapus Semua
                  </button>
                )}
              </div>
            </div>

            {/* Filter Tingkat, Kelas, Status, Tanggal & Pencarian */}
            <div className="p-4 sm:px-6 bg-slate-50/80 border-b border-amber-100/80">
              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                {/* 1. Pilih Kelas Tingkat */}
                <div className="lg:col-span-3">
                  <label
                    htmlFor="list-abs-grade-level"
                    className="block text-xs font-semibold text-slate-700 mb-1"
                  >
                    <span className="inline-flex items-center gap-1.5">
                      <span>1. Pilih Kelas Tingkat</span>
                      {lockClassSelection && (
                        <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                          <Lock className="w-2.5 h-2.5" />
                          Terkunci
                        </span>
                      )}
                    </span>
                  </label>
                  <select
                    id="list-abs-grade-level"
                    value={effectiveListAbsGradeLevel}
                    disabled={lockClassSelection}
                    onChange={(e) => {
                      setListAbsGradeLevel(e.target.value);
                      setListAbsClassId('ALL');
                    }}
                    className="w-full px-3 py-2 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-amber-500"
                  >
                    {gradeLevelOptions.map((lvl) => (
                      <option key={lvl} value={lvl}>
                        {lvl}
                      </option>
                    ))}
                  </select>
                </div>

                {/* 2. Pilih Kelas */}
                <div className="lg:col-span-3">
                  <label
                    htmlFor="list-abs-class-id"
                    className="block text-xs font-semibold text-slate-700 mb-1"
                  >
                    <span className="inline-flex items-center gap-1.5">
                      <span>2. Pilih Kelas</span>
                      {lockClassSelection && (
                        <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                          <Lock className="w-2.5 h-2.5" />
                          Terkunci
                        </span>
                      )}
                    </span>
                  </label>
                  <select
                    id="list-abs-class-id"
                    value={effectiveListAbsClassId}
                    onChange={(e) => setListAbsClassId(e.target.value)}
                    disabled={lockClassSelection || listClassesByGrade.length === 0}
                    className="w-full px-3 py-2 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-amber-500"
                  >
                    {!lockClassSelection && (
                      <option value="ALL">
                        {effectiveListAbsGradeLevel === 'ALL'
                          ? 'Semua Kelas'
                          : `Semua Kelas (${effectiveListAbsGradeLevel})`}
                      </option>
                    )}
                    {listClassesByGrade.map((c) => (
                      <option key={c.id} value={c.id}>
                        {c.name}
                      </option>
                    ))}
                  </select>
                </div>

                {/* 3. Filter Status */}
                <div className="lg:col-span-2">
                  <label
                    htmlFor="list-abs-status"
                    className="block text-xs font-semibold text-slate-700 mb-1"
                  >
                    Status
                  </label>
                  <select
                    id="list-abs-status"
                    value={listAbsStatus}
                    onChange={(e) => setListAbsStatus(e.target.value)}
                    className="w-full px-3 py-2 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-500"
                  >
                    <option value="ALL">Semua Status</option>
                    <option value="Sakit">Sakit</option>
                    <option value="Izin">Izin</option>
                    <option value="Alpha">Alpha</option>
                  </select>
                </div>

                {/* 4. Filter Tanggal */}
                <div className="lg:col-span-2">
                  <label
                    htmlFor="list-abs-date"
                    className="block text-xs font-semibold text-slate-700 mb-1"
                  >
                    Tanggal
                  </label>
                  <input
                    id="list-abs-date"
                    type="date"
                    value={listAbsDate}
                    onChange={(e) => setListAbsDate(e.target.value)}
                    className="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-500"
                  />
                </div>

                {/* 5. Cari Siswa / Reset */}
                <div className="lg:col-span-2 flex items-center gap-1.5">
                  <div className="relative flex-1">
                    <Search className="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                    <input
                      type="text"
                      value={listAbsSearch}
                      onChange={(e) => setListAbsSearch(e.target.value)}
                      placeholder="Cari nama/NIS..."
                      className="w-full pl-8 pr-2.5 py-2 text-xs border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-500"
                    />
                  </div>
                  {isListFiltered && (
                    <button
                      type="button"
                      onClick={() => {
                        if (!lockClassSelection) {
                          setListAbsGradeLevel(gradeLevelOptions[0] || '');
                          setListAbsClassId('ALL');
                        }
                        setListAbsStatus('ALL');
                        setListAbsDate('');
                        setListAbsSearch('');
                      }}
                      title="Reset semua filter"
                      className="p-2 text-xs font-medium text-slate-500 hover:text-slate-800 hover:bg-slate-200/70 border border-slate-300 rounded-lg bg-white transition-colors cursor-pointer shrink-0"
                    >
                      <X className="w-3.5 h-3.5" />
                    </button>
                  )}
                </div>
              </div>

              {/* Status pill info if filtered */}
              {isListFiltered && (
                <div className="mt-2.5 pt-2 border-t border-slate-200/60 flex flex-wrap items-center gap-2 text-xs text-slate-600">
                  <span className="font-semibold text-slate-700">Filter aktif:</span>
                  {effectiveListAbsGradeLevel && (
                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-100 text-amber-800 font-medium">
                      Tingkat: {effectiveListAbsGradeLevel}
                    </span>
                  )}
                  {effectiveListAbsClassId !== 'ALL' && (
                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-indigo-100 text-indigo-800 font-medium">
                      Kelas: {classes.find((c) => c.id === effectiveListAbsClassId)?.name || effectiveListAbsClassId}
                    </span>
                  )}
                  {listAbsStatus !== 'ALL' && (
                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-sky-100 text-sky-800 font-medium">
                      Status: {listAbsStatus}
                    </span>
                  )}
                  {listAbsDate && (
                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 font-medium">
                      Tanggal: {listAbsDate}
                    </span>
                  )}
                  {listAbsSearch.trim() && (
                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-200 text-slate-800 font-medium">
                      Pencarian: &quot;{listAbsSearch.trim()}&quot;
                    </span>
                  )}
                  <button
                    type="button"
                    onClick={() => {
                      setListAbsGradeLevel(gradeLevelOptions[0] || '');
                      setListAbsClassId('ALL');
                      setListAbsStatus('ALL');
                      setListAbsDate('');
                      setListAbsSearch('');
                    }}
                    className="ml-auto text-amber-700 hover:text-amber-800 hover:underline font-semibold cursor-pointer"
                  >
                    Hapus Semua Filter
                  </button>
                </div>
              )}
            </div>
            {confirmDeleteAllAbsences && isAdmin && (
              <div className="m-4 mb-0 bg-rose-50 border border-rose-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div className="text-xs text-rose-900">
                  <span className="font-bold">Konfirmasi Hapus Semua Data Sakit / Izin / Alpha: </span>
                  Seluruh {absences.length} catatan ketidakhadiran siswa akan dihapus. Tindakan ini
                  dapat dipulihkan melalui Arsip Data Terhapus.
                </div>
                <div className="flex items-center gap-2 shrink-0">
                  <button
                    type="button"
                    onClick={() => setConfirmDeleteAllAbsences(false)}
                    disabled={deletingAllAbsences}
                    className="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer"
                  >
                    Batal
                  </button>
                  <button
                    type="button"
                    onClick={() => void handleDeleteAllAbsences()}
                    disabled={deletingAllAbsences}
                    className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-lg cursor-pointer"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                    {deletingAllAbsences ? 'Menghapus...' : 'Ya, Hapus Semua'}
                  </button>
                </div>
              </div>
            )}
            {recapNotice && (
              <div
                className={`m-4 mb-0 rounded-xl border px-4 py-3 text-xs flex items-center justify-between gap-3 ${
                  recapNoticeTone === 'success'
                    ? 'bg-emerald-50 border-emerald-200 text-emerald-900'
                    : 'bg-rose-50 border-rose-200 text-rose-900'
                }`}
              >
                <span className="font-medium">{recapNotice}</span>
                <button
                  type="button"
                  onClick={() => setRecapNotice('')}
                  className="text-xs font-semibold underline cursor-pointer shrink-0"
                >
                  Tutup
                </button>
              </div>
            )}
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-amber-100 bg-gradient-to-r from-amber-50/80 via-white to-rose-50/50 text-left text-xs font-semibold text-slate-700">
                    <th className="py-3 px-6">Tanggal</th>
                    <th className="py-3 px-4">Siswa</th>
                    <th className="py-3 px-4">Kelas</th>
                    <th className="py-3 px-4">Status</th>
                    <th className="py-3 px-4">Keterangan</th>
                    <th className="py-3 px-6 text-right">Aksi</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {filteredAbsences.map((item) => {
                    const stu = students.find((s) => s.id === item.studentId);
                    const cls = classes.find((c) => c.id === item.classId);
                    return (
                      <tr key={item.id} className="hover:bg-amber-50/40 transition-colors">
                        <td className="py-3.5 px-6 font-mono tabular-nums text-xs text-slate-600 whitespace-nowrap">
                          {item.date}
                        </td>
                        <td className="py-3.5 px-4">
                          <div className="font-semibold text-slate-900">
                            {stu?.name || 'Siswa Dihapus'}
                          </div>
                          <div className="text-xs font-mono text-slate-500">{stu?.nis || '—'}</div>
                        </td>
                        <td className="py-3.5 px-4 text-slate-600 whitespace-nowrap">
                          {cls?.name || '—'}
                        </td>
                        <td className="py-3.5 px-4 whitespace-nowrap">
                          <span
                            className={`text-xs font-semibold ${
                              item.status === 'Sakit'
                                ? 'text-sky-700'
                                : item.status === 'Izin'
                                ? 'text-amber-700'
                                : 'text-rose-700'
                            }`}
                          >
                            {item.status}
                          </span>
                        </td>
                        <td className="py-3.5 px-4 text-xs text-slate-600">
                          {item.note || '—'}
                        </td>
                        <td className="py-3.5 px-6 text-right">
                          {isAdmin && confirmDeleteAbsenceId === item.id ? (
                            <div className="inline-flex items-center justify-end gap-1.5">
                              <button
                                type="button"
                                disabled={deletingAbsenceId === item.id}
                                onClick={() => void handleDeleteAbsence(item.id)}
                                className="px-2.5 py-1 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-md transition-colors cursor-pointer whitespace-nowrap"
                              >
                                {deletingAbsenceId === item.id ? 'Menghapus...' : 'Ya, Hapus'}
                              </button>
                              <button
                                type="button"
                                disabled={deletingAbsenceId === item.id}
                                onClick={() => setConfirmDeleteAbsenceId(null)}
                                className="px-2.5 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 disabled:opacity-50 rounded-md transition-colors cursor-pointer"
                              >
                                Batal
                              </button>
                            </div>
                          ) : (
                            <div className="inline-flex items-center justify-end gap-1">
                              <button
                                type="button"
                                onClick={() => {
                                  setConfirmDeleteAbsenceId(null);
                                  handleEditAbsence(item);
                                }}
                                title="Edit / Kirim Ulang untuk Menimpa"
                                className="p-1.5 text-amber-700 hover:bg-amber-50 rounded-lg transition-colors cursor-pointer"
                              >
                                <Edit3 className="w-4 h-4" />
                              </button>
                              {isAdmin && (
                                <button
                                  type="button"
                                  onClick={() => {
                                    setAbsError('');
                                    setConfirmDeleteAbsenceId(item.id);
                                  }}
                                  title="Hapus catatan"
                                  className="p-1.5 text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer"
                                >
                                  <Trash2 className="w-4 h-4" />
                                </button>
                              )}
                            </div>
                          )}
                        </td>
                      </tr>
                    );
                  })}
                  {filteredAbsences.length === 0 && (
                    <tr>
                      <td colSpan={6} className="py-12 text-center text-sm text-slate-500">
                        Belum ada catatan Sakit, Izin, atau Alpha untuk filter ini.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* TAB 2: TEMPAT TERSENDIRI UNTUK KELAS MASUK SEMUA */}
      {section === 'masuk-semua' && (
        <div className="space-y-6">
          {/* Quick Status Hari Ini Per Kelas */}
          <div className="bg-white border border-emerald-100 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1 bg-gradient-to-r from-emerald-500 to-teal-500" />
            <div className="p-5 space-y-4">
              <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                  <h3 className="text-sm font-bold text-slate-900">
                    Cek Cepat Kehadiran Penuh Hari Ini ({today})
                  </h3>
                  <p className="text-xs text-slate-500 mt-0.5">
                    Pilih tingkat kelas terlebih dahulu lalu tentukan kelas pilihan agar tampilan tetap rapi.
                  </p>
                </div>
                <span className="text-xs font-mono tabular-nums font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200/80 px-2.5 py-1 rounded-lg self-start sm:self-auto whitespace-nowrap">
                  {
                    quickDisplayClasses.filter((cls) =>
                      fullAttendance.some((f) => f.classId === cls.id && f.date === today)
                    ).length
                  }{' '}
                  / {quickDisplayClasses.length} kelas 100%
                </span>
              </div>

              {/* Filter Bertingkat: 1. Tingkat Kelas -> 2. Kelas Pilihan */}
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-emerald-50/45 border border-emerald-100 rounded-xl p-3.5">
                <div>
                  <label
                    htmlFor="quick-grade-level"
                    className="block text-xs font-semibold text-slate-700 mb-1.5"
                  >
                    <span className="inline-flex items-center gap-1.5">
                      <span>1. Pilih Tingkat Kelas</span>
                      {lockClassSelection && (
                        <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                          <Lock className="w-2.5 h-2.5" />
                          Terkunci
                        </span>
                      )}
                    </span>
                  </label>
                  <select
                    id="quick-grade-level"
                    value={effectiveQuickGradeLevel}
                    disabled={lockClassSelection}
                    onChange={(e) => {
                      setQuickGradeLevel(e.target.value);
                      setQuickClassId('ALL');
                    }}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-emerald-600"
                  >
                    {lockClassSelection ? (
                      <option value={effectiveQuickGradeLevel}>{effectiveQuickGradeLevel}</option>
                    ) : (
                      <>
                        {gradeLevelOptions.map((lvl) => (
                          <option key={lvl} value={lvl}>
                            {lvl}
                          </option>
                        ))}
                      </>
                    )}
                  </select>
                </div>

                <div>
                  <label
                    htmlFor="quick-class-choice"
                    className="block text-xs font-semibold text-slate-700 mb-1.5"
                  >
                    <span className="inline-flex items-center gap-1.5">
                      <span>2. Pilih Kelas</span>
                      {lockClassSelection && (
                        <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                          <Lock className="w-2.5 h-2.5" />
                          Terkunci
                        </span>
                      )}
                    </span>
                  </label>
                  <select
                    id="quick-class-choice"
                    value={effectiveQuickClassId}
                    onChange={(e) => setQuickClassId(e.target.value)}
                    disabled={lockClassSelection || quickClassesByGrade.length === 0}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-emerald-600"
                  >
                    {lockClassSelection && lockedClassObj ? (
                      <option value={lockedClassObj.id}>{lockedClassObj.name}</option>
                    ) : (
                      <>
                        <option value="ALL">
                          Semua Kelas ({effectiveQuickGradeLevel || 'Semua'})
                        </option>
                        {quickClassesByGrade.map((cls) => (
                          <option key={cls.id} value={cls.id}>
                            {cls.name}
                          </option>
                        ))}
                      </>
                    )}
                  </select>
                </div>
              </div>

              {quickDisplayClasses.length === 0 ? (
                <div className="py-8 text-center text-xs text-slate-500 border border-dashed border-slate-200 rounded-xl">
                  Belum ada data kelas untuk pilihan tingkat ini.
                </div>
              ) : (
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                  {quickDisplayClasses.map((cls) => {
                    const isFull = fullAttendance.some(
                      (f) => f.classId === cls.id && f.date === today
                    );
                    const absCount = absences.filter(
                      (a) => a.classId === cls.id && a.date === today
                    ).length;

                    return (
                      <div
                        key={cls.id}
                        className={`border rounded-xl p-3.5 flex items-center justify-between gap-3 transition-colors ${
                          isFull
                            ? 'bg-emerald-50/70 border-emerald-200'
                            : 'bg-gradient-to-br from-slate-50/80 to-emerald-50/30 border-slate-200'
                        }`}
                      >
                        <div className="min-w-0">
                          <div className="flex items-center gap-2">
                            <span className="text-sm font-semibold text-slate-900 truncate">
                              {cls.name}
                            </span>
                            <span className="text-[11px] font-medium text-slate-500 shrink-0">
                              {cls.gradeLevel}
                            </span>
                          </div>
                          <div className="text-xs text-slate-500 mt-0.5">
                            {isFull
                              ? 'Tercatat masuk semua'
                              : absCount > 0
                              ? `${absCount} siswa tidak hadir`
                              : 'Belum dicatat hari ini'}
                          </div>
                        </div>
                        {isFull ? (
                          <div className="flex items-center gap-2 shrink-0">
                            <span className="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 font-mono tabular-nums">
                              <CheckCircle2 className="w-4 h-4" />
                              100%
                            </span>
                            <button
                              type="button"
                              onClick={() => handleQuickFullToday(cls.id)}
                              title="Kirim ulang & timpa data masuk semua hari ini"
                              className="px-2.5 py-1 text-[11px] font-semibold text-emerald-800 bg-white hover:bg-emerald-100 border border-emerald-300 rounded-lg whitespace-nowrap cursor-pointer"
                            >
                              Kirim Ulang
                            </button>
                          </div>
                        ) : (
                          <button
                            type="button"
                            onClick={() => handleQuickFullToday(cls.id)}
                            title={
                              absCount > 0
                                ? 'Kirim & timpa catatan ketidakhadiran hari ini menjadi Masuk Semua'
                                : 'Tandai kelas masuk semua hari ini'
                            }
                            className={`px-3 py-1.5 text-xs font-semibold text-white rounded-lg shadow-xs whitespace-nowrap shrink-0 cursor-pointer ${
                              absCount > 0
                                ? 'bg-gradient-to-r from-amber-600 to-emerald-600 hover:from-amber-700 hover:to-emerald-700'
                                : 'bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700'
                            }`}
                          >
                            {absCount > 0 ? 'Timpa Masuk Semua' : 'Masuk Semua'}
                          </button>
                        )}
                      </div>
                    );
                  })}
                </div>
              )}
            </div>
          </div>

          {/* 1. Form Catat Kelas Masuk Semua */}
          <form
            onSubmit={handleAddFullAttendance}
            className="bg-white border border-emerald-100 rounded-2xl overflow-hidden shadow-xs"
          >
            <div className="h-1.5 bg-gradient-to-r from-emerald-500 via-teal-500 to-sky-500" />
            <div className="p-6 space-y-4">
              <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div className="flex items-center gap-2.5">
                  <div className="w-8 h-8 rounded-lg bg-emerald-100/80 text-emerald-700 flex items-center justify-center shrink-0">
                    <CheckCircle2 className="w-4 h-4" />
                  </div>
                  <h3 className="text-base font-semibold text-slate-900">
                    Catat Kelas Masuk Semua
                  </h3>
                </div>
                <span className="text-xs text-slate-500">
                  Arsip khusus hari dengan kehadiran kelas 100% (nihil Sakit/Izin/Alpha)
                </span>
              </div>

              {fullError && (
                <div className="text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg p-3">
                  {fullError}
                </div>
              )}
              {fullSuccess && (
                <div className="text-xs text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-lg p-3">
                  {fullSuccess}
                </div>
              )}
              {(editingFullId ||
                existingFullForSelection ||
                existingAbsencesForFullSelection.length > 0) && (
                <div className="text-xs text-amber-900 bg-amber-50 border border-amber-200 rounded-lg p-3 flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <span className="font-semibold">
                      {editingFullId
                        ? 'Mode Perbaikan / Kirim Ulang: '
                        : 'Data sudah tersimpan: '}
                    </span>
                    {existingFullForSelection ? (
                      <>
                        Kelas ini sudah tercatat <span className="font-semibold">Masuk Semua</span>{' '}
                        pada tanggal <span className="font-mono">{fullDate}</span>. Mengirim ulang
                        akan langsung menimpa data lama.
                      </>
                    ) : existingAbsencesForFullSelection.length > 0 ? (
                      <>
                        Terdapat{' '}
                        <span className="font-semibold">
                          {existingAbsencesForFullSelection.length} catatan Sakit/Izin/Alpha
                        </span>{' '}
                        pada tanggal <span className="font-mono">{fullDate}</span>. Mengirim Kelas
                        Masuk Semua akan langsung menimpa data ketidakhadiran tersebut.
                      </>
                    ) : (
                      <>
                        Mengirim ulang akan mengganti catatan lama yang dipilih dengan data terbaru.
                      </>
                    )}
                  </div>
                  <div className="flex items-center gap-2 shrink-0">
                    {existingFullForSelection && !editingFullId && (
                      <button
                        type="button"
                        onClick={() => handleEditFullAttendance(existingFullForSelection)}
                        className="px-2.5 py-1 text-xs font-semibold text-amber-900 bg-white border border-amber-300 hover:bg-amber-100 rounded-md cursor-pointer"
                      >
                        Muat Data Lama
                      </button>
                    )}
                    {editingFullId && (
                      <button
                        type="button"
                        onClick={() => {
                          setEditingFullId(null);
                        }}
                        className="px-2.5 py-1 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-md cursor-pointer"
                      >
                        Batal Edit
                      </button>
                    )}
                  </div>
                </div>
              )}

              <div className="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                <div className="md:col-span-3">
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    Tanggal
                  </label>
                  <input
                    type="date"
                    required
                    value={fullDate}
                    onChange={(e) => setFullDate(e.target.value)}
                    className="w-full px-3 py-2 text-sm font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-600"
                  />
                </div>

                <div className="md:col-span-3">
                  <label
                    htmlFor="full-grade-level"
                    className="block text-xs font-semibold text-slate-700 mb-1.5"
                  >
                    <span className="inline-flex items-center gap-1.5">
                      <span>1. Pilih Kelas Tingkat</span>
                      {lockClassSelection && (
                        <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                          <Lock className="w-2.5 h-2.5" />
                          Terkunci
                        </span>
                      )}
                    </span>
                  </label>
                  <select
                    id="full-grade-level"
                    value={effectiveFullGradeLevel}
                    disabled={lockClassSelection}
                    onChange={(e) => {
                      setFullGradeLevel(e.target.value);
                      setFullClassId('');
                    }}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-emerald-600"
                  >
                    {lockClassSelection ? (
                      <option value={effectiveFullGradeLevel}>{effectiveFullGradeLevel}</option>
                    ) : (
                      <>
                        <option value="">-- Pilih Kelas Tingkat --</option>
                        {gradeLevelOptions.map((lvl) => (
                          <option key={lvl} value={lvl}>
                            {lvl}
                          </option>
                        ))}
                      </>
                    )}
                  </select>
                </div>

                <div className="md:col-span-3">
                  <label
                    htmlFor="full-class-select"
                    className="block text-xs font-semibold text-slate-700 mb-1.5"
                  >
                    <span className="inline-flex items-center gap-1.5">
                      <span>2. Pilih Kelas</span>
                      {lockClassSelection && (
                        <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                          <Lock className="w-2.5 h-2.5" />
                          Terkunci
                        </span>
                      )}
                    </span>
                  </label>
                  <select
                    id="full-class-select"
                    value={effectiveFullClassId}
                    onChange={(e) => setFullClassId(e.target.value)}
                    disabled={lockClassSelection || !effectiveFullGradeLevel || fullClassesByGrade.length === 0}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-emerald-600"
                  >
                    {lockClassSelection && lockedClassObj ? (
                      <option value={lockedClassObj.id}>{lockedClassObj.name}</option>
                    ) : !effectiveFullGradeLevel ? (
                      <option value="">-- Pilih Kelas Tingkat Dulu --</option>
                    ) : fullClassesByGrade.length === 0 ? (
                      <option value="">Belum ada kelas</option>
                    ) : (
                      <>
                        <option value="">-- Pilih Kelas --</option>
                        {fullClassesByGrade.map((c) => (
                          <option key={c.id} value={c.id}>
                            {c.name}
                          </option>
                        ))}
                      </>
                    )}
                  </select>
                </div>

                <div className="md:col-span-3">
                  <button
                    type="submit"
                    disabled={fullSaving || !effectiveFullGradeLevel || !effectiveFullClassId}
                    className={`w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer ${
                      editingFullId ||
                      existingFullForSelection ||
                      existingAbsencesForFullSelection.length > 0
                        ? 'bg-gradient-to-r from-amber-600 to-emerald-600 hover:from-amber-700 hover:to-emerald-700'
                        : 'bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700'
                    }`}
                  >
                    {editingFullId ||
                    existingFullForSelection ||
                    existingAbsencesForFullSelection.length > 0 ? (
                      <RefreshCw className="w-4 h-4" />
                    ) : (
                      <ClipboardCheck className="w-4 h-4" />
                    )}
                    {fullSaving
                      ? 'Menyimpan...'
                      : editingFullId ||
                        existingFullForSelection ||
                        existingAbsencesForFullSelection.length > 0
                      ? 'Kirim Ulang & Timpa'
                      : 'Simpan'}
                  </button>
                </div>
              </div>
            </div>
          </form>

          {/* 2. Arsip Data Kelas Masuk Semua */}
          <div className="bg-white border border-emerald-100 rounded-2xl overflow-hidden shadow-xs">
            <div className="px-6 py-4 bg-gradient-to-r from-emerald-50/70 via-white to-teal-50/50 border-b border-emerald-100 flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 className="text-base font-semibold text-slate-900">
                  Arsip Data Kelas Masuk Semua (Nihil Ketidakhadiran)
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Penyimpanan terpisah khusus untuk hari dengan kehadiran kelas 100%
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-2.5">
                <span className="text-xs font-mono tabular-nums font-semibold text-emerald-700">
                  {filteredFullAttendance.length} catatan
                </span>
                {isAdmin && (
                  <button
                    type="button"
                    onClick={() => {
                      setFullError('');
                      setConfirmDeleteAllFull(true);
                    }}
                    disabled={fullAttendance.length === 0 || deletingAllFull}
                    className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                    Hapus Semua
                  </button>
                )}
              </div>
            </div>

            {/* Filter Tingkat, Kelas, Tanggal & Pencarian */}
            <div className="p-4 sm:px-6 bg-slate-50/80 border-b border-emerald-100/80">
              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                {/* 1. Pilih Kelas Tingkat */}
                <div className="lg:col-span-3">
                  <label
                    htmlFor="list-full-grade-level"
                    className="block text-xs font-semibold text-slate-700 mb-1"
                  >
                    <span className="inline-flex items-center gap-1.5">
                      <span>1. Pilih Kelas Tingkat</span>
                      {lockClassSelection && (
                        <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                          <Lock className="w-2.5 h-2.5" />
                          Terkunci
                        </span>
                      )}
                    </span>
                  </label>
                  <select
                    id="list-full-grade-level"
                    value={effectiveRekapGradeLevel}
                    disabled={lockClassSelection}
                    onChange={(e) => {
                      setRekapGradeLevel(e.target.value);
                      setFilterClassId('ALL');
                    }}
                    className="w-full px-3 py-2 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                  >
                    {gradeLevelOptions.map((lvl) => (
                      <option key={lvl} value={lvl}>
                        {lvl}
                      </option>
                    ))}
                  </select>
                </div>

                {/* 2. Pilih Kelas */}
                <div className="lg:col-span-3">
                  <label
                    htmlFor="list-full-class-id"
                    className="block text-xs font-semibold text-slate-700 mb-1"
                  >
                    <span className="inline-flex items-center gap-1.5">
                      <span>2. Pilih Kelas</span>
                      {lockClassSelection && (
                        <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                          <Lock className="w-2.5 h-2.5" />
                          Terkunci
                        </span>
                      )}
                    </span>
                  </label>
                  <select
                    id="list-full-class-id"
                    value={effectiveRekapClassId}
                    onChange={(e) => setFilterClassId(e.target.value)}
                    disabled={lockClassSelection || rekapClassesByGrade.length === 0}
                    className="w-full px-3 py-2 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                  >
                    {!lockClassSelection && (
                      <option value="ALL">
                        {effectiveRekapGradeLevel === 'ALL'
                          ? 'Semua Kelas'
                          : `Semua Kelas (${effectiveRekapGradeLevel})`}
                      </option>
                    )}
                    {rekapClassesByGrade.map((c) => (
                      <option key={c.id} value={c.id}>
                        {c.name}
                      </option>
                    ))}
                  </select>
                </div>

                {/* 3. Filter Tanggal */}
                <div className="lg:col-span-3">
                  <label
                    htmlFor="list-full-date"
                    className="block text-xs font-semibold text-slate-700 mb-1"
                  >
                    Tanggal
                  </label>
                  <input
                    id="list-full-date"
                    type="date"
                    value={filterDate}
                    onChange={(e) => setFilterDate(e.target.value)}
                    className="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                  />
                </div>

                {/* 4. Cari Kelas / Pencatat & Reset */}
                <div className="lg:col-span-3 flex items-center gap-1.5">
                  <div className="relative flex-1">
                    <Search className="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                    <input
                      type="text"
                      value={listFullSearch}
                      onChange={(e) => setListFullSearch(e.target.value)}
                      placeholder="Cari kelas / pencatat..."
                      className="w-full pl-8 pr-2.5 py-2 text-xs border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                    />
                  </div>
                  {isFullArchiveFiltered && (
                    <button
                      type="button"
                      onClick={() => {
                        if (!lockClassSelection) {
                          setRekapGradeLevel(gradeLevelOptions[0] || '');
                          setFilterClassId('ALL');
                        }
                        setFilterDate('');
                        setListFullSearch('');
                      }}
                      title="Reset semua filter"
                      className="p-2 text-xs font-medium text-slate-500 hover:text-slate-800 hover:bg-slate-200/70 border border-slate-300 rounded-lg bg-white transition-colors cursor-pointer shrink-0"
                    >
                      <X className="w-3.5 h-3.5" />
                    </button>
                  )}
                </div>
              </div>

              {isFullArchiveFiltered && (
                <div className="mt-2.5 pt-2 border-t border-slate-200/60 flex flex-wrap items-center gap-2 text-xs text-slate-600">
                  <span className="font-semibold text-slate-700">Filter aktif:</span>
                  {effectiveRekapGradeLevel && (
                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 font-medium">
                      Tingkat: {effectiveRekapGradeLevel}
                    </span>
                  )}
                  {effectiveRekapClassId !== 'ALL' && (
                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-indigo-100 text-indigo-800 font-medium">
                      Kelas: {classes.find((c) => c.id === effectiveRekapClassId)?.name || effectiveRekapClassId}
                    </span>
                  )}
                  {filterDate && (
                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-sky-100 text-sky-800 font-medium">
                      Tanggal: {filterDate}
                    </span>
                  )}
                  {listFullSearch.trim() && (
                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-200 text-slate-800 font-medium">
                      Pencarian: &quot;{listFullSearch.trim()}&quot;
                    </span>
                  )}
                  <button
                    type="button"
                    onClick={() => {
                      setRekapGradeLevel(gradeLevelOptions[0] || '');
                      setFilterClassId('ALL');
                      setFilterDate('');
                      setListFullSearch('');
                    }}
                    className="ml-auto text-emerald-700 hover:text-emerald-800 hover:underline font-semibold cursor-pointer"
                  >
                    Hapus Semua Filter
                  </button>
                </div>
              )}
            </div>
            {confirmDeleteAllFull && isAdmin && (
              <div className="m-4 mb-0 bg-rose-50 border border-rose-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div className="text-xs text-rose-900">
                  <span className="font-bold">Konfirmasi Hapus Semua Arsip Kelas Masuk Semua: </span>
                  Seluruh {fullAttendance.length} arsip kelas masuk semua (Nihil Ketidakhadiran) akan
                  dihapus permanen. Tindakan ini tidak dapat dibatalkan.
                </div>
                <div className="flex items-center gap-2 shrink-0">
                  <button
                    type="button"
                    onClick={() => setConfirmDeleteAllFull(false)}
                    disabled={deletingAllFull}
                    className="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer"
                  >
                    Batal
                  </button>
                  <button
                    type="button"
                    onClick={() => void handleDeleteAllFullAttendance()}
                    disabled={deletingAllFull}
                    className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-lg cursor-pointer"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                    {deletingAllFull ? 'Menghapus...' : 'Ya, Hapus Semua'}
                  </button>
                </div>
              </div>
            )}
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-emerald-100 bg-gradient-to-r from-emerald-50/80 via-white to-teal-50/50 text-left text-xs font-semibold text-emerald-950">
                    <th className="py-3 px-6">Tanggal</th>
                    <th className="py-3 px-4">Kelas</th>
                    <th className="py-3 px-4 text-right">Total Hadir</th>
                    <th className="py-3 px-4">Pencatat</th>
                    <th className="py-3 px-6 text-right">Aksi</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {filteredFullAttendance.map((item) => {
                    const cls = classes.find((c) => c.id === item.classId);
                    return (
                      <tr key={item.id} className="hover:bg-emerald-50/35 transition-colors">
                        <td className="py-3.5 px-6 font-mono tabular-nums text-xs text-slate-600 whitespace-nowrap">
                          {item.date}
                        </td>
                        <td className="py-3.5 px-4 font-semibold text-slate-900 whitespace-nowrap">
                          {cls?.name || '—'}
                        </td>
                        <td className="py-3.5 px-4 text-right font-mono tabular-nums font-semibold text-emerald-700 whitespace-nowrap">
                          {item.totalStudents} / {item.totalStudents} (100%)
                        </td>
                        <td className="py-3.5 px-4 text-xs text-slate-700">{item.recordedBy}</td>
                        <td className="py-3.5 px-6 text-right">
                          {isAdmin && confirmDeleteFullId === item.id ? (
                            <div className="inline-flex items-center justify-end gap-1.5">
                              <button
                                type="button"
                                disabled={deletingFullId === item.id}
                                onClick={() => void handleDeleteFullAttendance(item.id)}
                                className="px-2.5 py-1 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-md transition-colors cursor-pointer whitespace-nowrap"
                              >
                                {deletingFullId === item.id ? 'Menghapus...' : 'Ya, Hapus'}
                              </button>
                              <button
                                type="button"
                                disabled={deletingFullId === item.id}
                                onClick={() => setConfirmDeleteFullId(null)}
                                className="px-2.5 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 disabled:opacity-50 rounded-md transition-colors cursor-pointer"
                              >
                                Batal
                              </button>
                            </div>
                          ) : (
                            <div className="inline-flex items-center justify-end gap-1">
                              <button
                                type="button"
                                onClick={() => {
                                  setConfirmDeleteFullId(null);
                                  handleEditFullAttendance(item);
                                }}
                                title="Edit / Kirim Ulang untuk Menimpa"
                                className="p-1.5 text-emerald-700 hover:bg-emerald-50 rounded-lg transition-colors cursor-pointer"
                              >
                                <Edit3 className="w-4 h-4" />
                              </button>
                              {isAdmin && (
                                <button
                                  type="button"
                                  onClick={() => {
                                    setFullError('');
                                    setConfirmDeleteFullId(item.id);
                                  }}
                                  title="Hapus catatan"
                                  className="p-1.5 text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer"
                                >
                                  <Trash2 className="w-4 h-4" />
                                </button>
                              )}
                            </div>
                          )}
                        </td>
                      </tr>
                    );
                  })}
                  {filteredFullAttendance.length === 0 && (
                    <tr>
                      <td colSpan={5} className="py-12 text-center text-sm text-slate-500">
                        Belum ada catatan kelas masuk semua untuk filter ini.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* TAB: STATUS KELAS HARI INI */}
      {section === 'status-hari-ini' && (() => {
        const displayClasses =
          effectiveRekapClassId !== 'ALL'
            ? rekapClassesByGrade.filter((c) => c.id === effectiveRekapClassId)
            : rekapClassesByGrade;

        const teacherByClassId = new Map<string, string>();
        for (const t of homeroomTeachers) {
          if (t.classId) teacherByClassId.set(t.classId, t.name);
        }

        const rows = displayClasses.map((cls) => {
          const activeClassStudents = students.filter(
            (s) => s.classId === cls.id && s.status === 'Aktif'
          );
          const absOnDate = absences.filter(
            (a) => a.classId === cls.id && a.date === statusDate
          );
          const sCount = absOnDate.filter((a) => a.status === 'Sakit').length;
          const iCount = absOnDate.filter((a) => a.status === 'Izin').length;
          const aCount = absOnDate.filter((a) => a.status === 'Alpha').length;
          const isFull = fullAttendance.some(
            (f) => f.classId === cls.id && f.date === statusDate
          );
          const waliName =
            teacherByClassId.get(cls.id) || cls.homeroomTeacher?.trim() || '—';

          return {
            cls,
            waliName,
            studentCount: activeClassStudents.length,
            absCount: absOnDate.length,
            sCount,
            iCount,
            aCount,
            isFull,
          };
        });

        return (
          <div className="bg-white border border-indigo-100 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1.5 bg-gradient-to-r from-indigo-500 via-sky-500 to-emerald-500" />
            <div className="px-6 py-4 bg-gradient-to-r from-indigo-50/75 via-sky-50/40 to-white border-b border-indigo-100 flex flex-wrap items-center justify-between gap-3">
              <div className="flex items-start gap-3">
                <span className="p-2 rounded-lg bg-indigo-100 text-indigo-700 shrink-0 mt-0.5">
                  <School className="w-4 h-4" />
                </span>
                <div>
                  <h3 className="text-base font-semibold text-slate-900">
                    Status Kelas {statusDate === today ? 'Hari Ini' : `Tanggal ${statusDate}`}
                  </h3>
                  <p className="text-xs text-slate-500 mt-0.5">
                    {formatFullIndoDate(statusDate)} · Menampilkan {rows.length} kelas
                  </p>
                </div>
              </div>
            </div>

            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-slate-200 bg-slate-50/80 text-left text-xs font-semibold text-slate-600">
                    <th className="py-3 px-6">Kelas</th>
                    <th className="py-3 px-4">Tingkat</th>
                    <th className="py-3 px-4">Wali Kelas</th>
                    <th className="py-3 px-4 text-right">Siswa Aktif</th>
                    <th className="py-3 px-6">Kehadiran</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {rows.map(
                    ({
                      cls,
                      waliName,
                      studentCount,
                      absCount,
                      sCount,
                      iCount,
                      aCount,
                      isFull,
                    }) => (
                      <tr key={cls.id} className="hover:bg-indigo-50/30 transition-colors">
                        <td className="py-3.5 px-6 font-semibold text-slate-900 whitespace-nowrap">
                          {cls.name}
                        </td>
                        <td className="py-3.5 px-4 text-xs font-medium text-violet-700 whitespace-nowrap">
                          {cls.gradeLevel}
                        </td>
                        <td className="py-3.5 px-4 text-slate-600 whitespace-nowrap">
                          {waliName}
                        </td>
                        <td className="py-3.5 px-4 text-right font-mono tabular-nums text-slate-700 whitespace-nowrap">
                          {studentCount}
                        </td>
                        <td className="py-3.5 px-6 whitespace-nowrap">
                          {isFull ? (
                            <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-700">
                              <CheckCircle2 className="w-3.5 h-3.5" />
                              Masuk Semua (100%)
                            </span>
                          ) : absCount > 0 ? (
                            <span className="text-xs font-medium text-amber-800">
                              {absCount} tidak hadir (S:{sCount} · I:{iCount} · A:{aCount})
                            </span>
                          ) : (
                            <span className="text-xs text-slate-500">Belum dicatat hari ini</span>
                          )}
                        </td>
                      </tr>
                    )
                  )}
                  {rows.length === 0 && (
                    <tr>
                      <td
                        colSpan={5}
                        className="py-12 text-center text-sm text-slate-500"
                      >
                        Belum ada data kelas yang sesuai dengan filter tingkat atau kelas.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>
        );
      })()}

      {/* TAB: TAMPILAN KALENDER */}
      {section === 'kalender' && (() => {
        const selectedDayData = calendarDailyMap[effectiveCalendarDate] || {
          sakit: 0,
          izin: 0,
          alpha: 0,
          absences: [],
          fullList: [],
          recordedClassIds: new Set<string>(),
        };
        const selectedHoliday = activeHolidayMap[effectiveCalendarDate] || null;
        const selectedDateObj = (() => {
          const [y, m, d] = effectiveCalendarDate.split('-').map(Number);
          return y && m && d ? new Date(y, m - 1, d) : null;
        })();
        const isSelectedSunday = selectedDateObj ? selectedDateObj.getDay() === 0 : false;
        const isSelectedSaturday = selectedDateObj ? selectedDateObj.getDay() === 6 : false;

        // Per-class breakdown (Sudah Terisi vs Masih Kosong) on the selected date
        const dayClassStatusList = scopedCalendarClasses.map((cls) => {
          const fullRec = selectedDayData.fullList.find((f) => f.classId === cls.id) || null;
          const clsAbsences = selectedDayData.absences.filter((a) => a.classId === cls.id);
          const sCount = clsAbsences.filter((a) => a.status === 'Sakit').length;
          const iCount = clsAbsences.filter((a) => a.status === 'Izin').length;
          const aCount = clsAbsences.filter((a) => a.status === 'Alpha').length;
          const isFilled = Boolean(fullRec) || clsAbsences.length > 0;
          const waliName =
            homeroomTeachers.find((t) => t.classId === cls.id)?.name ||
            cls.homeroomTeacher?.trim() ||
            '';
          return {
            cls,
            waliName,
            fullRec,
            clsAbsences,
            sCount,
            iCount,
            aCount,
            isFilled,
          };
        });
        const filledDayClasses = dayClassStatusList.filter((item) => item.isFilled);
        const emptyDayClasses = dayClassStatusList.filter((item) => !item.isFilled);
        const displayedDayClasses =
          dailyClassStatusTab === 'FILLED'
            ? filledDayClasses
            : dailyClassStatusTab === 'EMPTY'
            ? emptyDayClasses
            : dayClassStatusList;
        const dayFillPct =
          scopedCalendarClasses.length > 0
            ? Math.round((filledDayClasses.length / scopedCalendarClasses.length) * 100)
            : 0;

        // Filter absences for the selected day
        const dayAbsencesFiltered = selectedDayData.absences.filter((a) => {
          if (dailyAbsenceFilter !== 'ALL' && a.status !== dailyAbsenceFilter) {
            return false;
          }
          if (dailySearchQuery.trim()) {
            const q = dailySearchQuery.toLowerCase();
            const stu = students.find((s) => s.id === a.studentId);
            const cls = classes.find((c) => c.id === a.classId);
            const nameMatch = stu?.name?.toLowerCase().includes(q);
            const nisMatch = stu?.nis?.toLowerCase().includes(q);
            const classMatch = cls?.name?.toLowerCase().includes(q);
            const noteMatch = a.note?.toLowerCase().includes(q);
            return Boolean(nameMatch || nisMatch || classMatch || noteMatch);
          }
          return true;
        });

        const getInitials = (name: string) => {
          const parts = name.trim().split(/\s+/);
          if (!parts[0]) return 'S';
          if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
          return (parts[0][0] + parts[1][0]).toUpperCase();
        };

        const activeClassName =
          effectiveRekapClassId !== 'ALL'
            ? `Kelas ${classes.find((c) => c.id === effectiveRekapClassId)?.name || '—'}`
            : effectiveRekapGradeLevel !== 'ALL'
            ? `Semua Kelas (${effectiveRekapGradeLevel})`
            : 'Semua Kelas';

        const WEEKDAY_HEADER_STYLES = [
          'bg-indigo-100/90 text-indigo-900 border-indigo-200/80',
          'bg-sky-100/90 text-sky-900 border-sky-200/80',
          'bg-teal-100/90 text-teal-900 border-teal-200/80',
          'bg-emerald-100/90 text-emerald-900 border-emerald-200/80',
          'bg-amber-100/90 text-amber-900 border-amber-200/80',
          'bg-violet-100/90 text-violet-900 border-violet-200/80',
          'bg-rose-100 text-rose-800 border-rose-200',
        ];

        const selectedHeaderGradient =
          selectedHoliday || isSelectedSunday
            ? 'from-rose-600 via-pink-600 to-orange-500'
            : effectiveCalendarDate === today
            ? 'from-amber-500 via-orange-500 to-rose-500'
            : scopedCalendarClasses.length > 0 &&
              filledDayClasses.length === scopedCalendarClasses.length
            ? 'from-emerald-600 via-teal-600 to-cyan-600'
            : 'from-indigo-600 via-blue-600 to-sky-600';

        return (
          <div className="space-y-4">
            {/* RINGKASAN STATISTIK BULANAN BERWARNA */}
            <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
              <div className="rounded-2xl border border-emerald-200 bg-gradient-to-br from-emerald-50 via-white to-teal-50/70 overflow-hidden shadow-xs">
                <div className="h-1.5 bg-gradient-to-r from-emerald-500 to-teal-500" />
                <div className="p-3.5 flex items-center justify-between gap-2">
                  <div>
                    <div className="text-[11px] font-semibold text-emerald-800">100% Hadir</div>
                    <div className="text-2xl font-extrabold text-emerald-950 font-mono tabular-nums mt-0.5">
                      {calendarMonthlyStats.fullClassCount}
                    </div>
                    <div className="text-[10px] text-emerald-700/80 mt-0.5">
                      {calendarMonthlyStats.datesWithFull} hari tercatat
                    </div>
                  </div>
                  <div className="w-9 h-9 rounded-xl bg-emerald-500/15 text-emerald-700 flex items-center justify-center shrink-0">
                    <CheckCircle2 className="w-5 h-5" />
                  </div>
                </div>
              </div>

              <div className="rounded-2xl border border-sky-200 bg-gradient-to-br from-sky-50 via-white to-cyan-50/70 overflow-hidden shadow-xs">
                <div className="h-1.5 bg-gradient-to-r from-sky-500 to-cyan-500" />
                <div className="p-3.5 flex items-center justify-between gap-2">
                  <div>
                    <div className="text-[11px] font-semibold text-sky-800">Total Sakit</div>
                    <div className="text-2xl font-extrabold text-sky-950 font-mono tabular-nums mt-0.5">
                      {calendarMonthlyStats.sakit}
                    </div>
                    <div className="text-[10px] text-sky-700/80 mt-0.5">Siswa bulan ini</div>
                  </div>
                  <div className="w-9 h-9 rounded-xl bg-sky-500/15 text-sky-700 flex items-center justify-center shrink-0 font-mono font-bold text-sm">
                    S
                  </div>
                </div>
              </div>

              <div className="rounded-2xl border border-amber-200 bg-gradient-to-br from-amber-50 via-white to-orange-50/70 overflow-hidden shadow-xs">
                <div className="h-1.5 bg-gradient-to-r from-amber-500 to-orange-500" />
                <div className="p-3.5 flex items-center justify-between gap-2">
                  <div>
                    <div className="text-[11px] font-semibold text-amber-800">Total Izin</div>
                    <div className="text-2xl font-extrabold text-amber-950 font-mono tabular-nums mt-0.5">
                      {calendarMonthlyStats.izin}
                    </div>
                    <div className="text-[10px] text-amber-700/80 mt-0.5">Siswa bulan ini</div>
                  </div>
                  <div className="w-9 h-9 rounded-xl bg-amber-500/15 text-amber-700 flex items-center justify-center shrink-0 font-mono font-bold text-sm">
                    I
                  </div>
                </div>
              </div>

              <div className="rounded-2xl border border-rose-200 bg-gradient-to-br from-rose-50 via-white to-pink-50/70 overflow-hidden shadow-xs">
                <div className="h-1.5 bg-gradient-to-r from-rose-500 to-pink-500" />
                <div className="p-3.5 flex items-center justify-between gap-2">
                  <div>
                    <div className="text-[11px] font-semibold text-rose-800">Total Alpha</div>
                    <div className="text-2xl font-extrabold text-rose-950 font-mono tabular-nums mt-0.5">
                      {calendarMonthlyStats.alpha}
                    </div>
                    <div className="text-[10px] text-rose-700/80 mt-0.5">Siswa bulan ini</div>
                  </div>
                  <div className="w-9 h-9 rounded-xl bg-rose-500/15 text-rose-700 flex items-center justify-center shrink-0 font-mono font-bold text-sm">
                    A
                  </div>
                </div>
              </div>

              <div className="col-span-2 sm:col-span-1 rounded-2xl border border-violet-200 bg-gradient-to-br from-indigo-50 via-white to-fuchsia-50/70 overflow-hidden shadow-xs">
                <div className="h-1.5 bg-gradient-to-r from-indigo-500 via-violet-500 to-fuchsia-500" />
                <div className="p-3.5 flex items-center justify-between gap-2">
                  <div>
                    <div className="text-[11px] font-semibold text-indigo-800">
                      Hari Terisi &amp; Libur
                    </div>
                    <div className="text-2xl font-extrabold text-indigo-950 font-mono tabular-nums mt-0.5">
                      {calendarMonthlyStats.filledDatesCount}
                      <span className="text-xs font-semibold text-fuchsia-700 ml-1.5">
                        / {monthHolidays.length} libur
                      </span>
                    </div>
                    <div className="text-[10px] text-indigo-700/80 mt-0.5">
                      {calendarMonthlyStats.emptyEffectiveDatesCount} hari belum terisi
                    </div>
                  </div>
                  <div className="w-9 h-9 rounded-xl bg-violet-500/15 text-violet-700 flex items-center justify-center shrink-0">
                    <Sun className="w-5 h-5" />
                  </div>
                </div>
              </div>
            </div>

            {calendarMode === 'online' && holidayError && (
              <div className="px-4 py-2.5 rounded-xl border border-rose-200 bg-rose-50 text-xs text-rose-800 flex items-center justify-between gap-2">
                <div className="flex items-center gap-2">
                  <AlertCircle className="w-4 h-4 text-rose-600 shrink-0" />
                  <span>{holidayError}</span>
                </div>
                <button
                  type="button"
                  onClick={() => void loadHolidaysForYear(calendarYear, true)}
                  className="px-2.5 py-1 rounded-lg bg-white border border-rose-200 text-rose-700 font-semibold hover:bg-rose-100 cursor-pointer shrink-0"
                >
                  Coba Lagi
                </button>
              </div>
            )}

            <div className="grid grid-cols-1 xl:grid-cols-12 gap-4 items-start">
              {/* 1. KARTU KALENDER PRESENSI BULANAN BERWARNA */}
              <div className="xl:col-span-7 bg-white border border-indigo-200/80 rounded-2xl overflow-hidden shadow-xs">
                {/* Header Kalender Gradien Cerah */}
                <div className="bg-gradient-to-r from-indigo-600 via-blue-600 to-teal-500 px-4 py-3.5 text-white flex flex-wrap items-center justify-between gap-3">
                  <div className="flex items-center gap-3 min-w-0">
                    <div className="w-10 h-10 rounded-xl bg-white/15 border border-white/25 flex items-center justify-center shrink-0">
                      <CalendarDays className="w-5 h-5 text-white" />
                    </div>
                    <div className="min-w-0">
                      <h3 className="text-base sm:text-lg font-extrabold tracking-tight text-white truncate">
                        {formatMonthLabel(selectedMonth)}
                      </h3>
                      <div className="text-[11px] text-sky-100 flex items-center gap-1.5 truncate">
                        <span>{activeClassName}</span>
                        <span aria-hidden="true">·</span>
                        <span className="font-mono tabular-nums">
                          {scopedCalendarClasses.length} kelas aktif
                        </span>
                      </div>
                    </div>
                  </div>

                  {/* Kontrol Navigasi & Mode */}
                  <div className="flex flex-wrap items-center gap-1.5">
                    <div className="inline-flex items-center rounded-xl bg-white/15 border border-white/20 p-0.5">
                      <button
                        type="button"
                        onClick={() => setSelectedMonth((m) => shiftMonth(m, -1))}
                        title="Bulan Sebelumnya"
                        aria-label="Bulan Sebelumnya"
                        className="p-1.5 hover:bg-white/20 text-white rounded-lg transition-colors cursor-pointer"
                      >
                        <ChevronLeft className="w-4 h-4" />
                      </button>
                      <button
                        type="button"
                        onClick={() => {
                          setSelectedMonth(defaultMonth);
                          setSelectedCalendarDate(today);
                        }}
                        className={`px-2.5 py-1 text-[11px] font-bold rounded-lg transition-colors cursor-pointer whitespace-nowrap ${
                          selectedMonth === defaultMonth
                            ? 'bg-amber-400 text-amber-950 shadow-xs'
                            : 'text-white hover:bg-white/20'
                        }`}
                      >
                        Hari Ini
                      </button>
                      <button
                        type="button"
                        onClick={() => setSelectedMonth((m) => shiftMonth(m, 1))}
                        title="Bulan Berikutnya"
                        aria-label="Bulan Berikutnya"
                        className="p-1.5 hover:bg-white/20 text-white rounded-lg transition-colors cursor-pointer"
                      >
                        <ChevronRight className="w-4 h-4" />
                      </button>
                    </div>

                    {/* Mode Online / Offline */}
                    <div className="inline-flex items-center rounded-xl bg-white/15 border border-white/20 p-0.5">
                      <button
                        type="button"
                        onClick={() => setCalendarMode('online')}
                        title="Mode Online (Tanggal Merah Nasional)"
                        className={`inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-bold rounded-lg transition-colors cursor-pointer whitespace-nowrap ${
                          calendarMode === 'online'
                            ? 'bg-emerald-400 text-emerald-950 shadow-xs'
                            : 'text-white/90 hover:bg-white/15'
                        }`}
                      >
                        <Wifi className="w-3 h-3" />
                        <span>Online</span>
                      </button>
                      <button
                        type="button"
                        onClick={() => setCalendarMode('offline')}
                        title="Mode Offline"
                        className={`inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-bold rounded-lg transition-colors cursor-pointer whitespace-nowrap ${
                          calendarMode === 'offline'
                            ? 'bg-slate-900 text-white shadow-xs'
                            : 'text-white/90 hover:bg-white/15'
                        }`}
                      >
                        <WifiOff className="w-3 h-3" />
                        <span>Offline</span>
                      </button>
                    </div>

                    {calendarMode === 'online' && (
                      <button
                        type="button"
                        onClick={() => void loadHolidaysForYear(calendarYear, true)}
                        disabled={holidayLoading}
                        title="Perbarui Tanggal Merah"
                        aria-label="Perbarui Tanggal Merah"
                        className="p-2 text-white bg-white/15 hover:bg-white/25 border border-white/25 rounded-xl transition-colors cursor-pointer disabled:opacity-50"
                      >
                        <RefreshCw
                          className={`w-3.5 h-3.5 ${holidayLoading ? 'animate-spin' : ''}`}
                        />
                      </button>
                    )}
                  </div>
                </div>

                {/* Strip Filter Terisi / Kosong */}
                <div className="px-4 py-2.5 bg-gradient-to-r from-indigo-50/70 via-sky-50/60 to-emerald-50/70 border-b border-slate-200/80 flex flex-wrap items-center justify-between gap-2 text-[11px]">
                  <div className="flex flex-wrap items-center gap-1.5">
                    <button
                      type="button"
                      onClick={() => setCalendarFillFilter('ALL')}
                      className={`px-2.5 py-1 rounded-lg font-bold border transition-colors cursor-pointer whitespace-nowrap ${
                        calendarFillFilter === 'ALL'
                          ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                          : 'bg-white text-slate-700 border-slate-200 hover:bg-indigo-50'
                      }`}
                    >
                      Semua Tanggal
                    </button>
                    <button
                      type="button"
                      onClick={() => setCalendarFillFilter('FILLED')}
                      className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg font-bold border transition-colors cursor-pointer whitespace-nowrap ${
                        calendarFillFilter === 'FILLED'
                          ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs'
                          : 'bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100'
                      }`}
                    >
                      <CheckCircle2 className="w-3.5 h-3.5" />
                      Sudah Terisi ({calendarMonthlyStats.filledDatesCount})
                    </button>
                    <button
                      type="button"
                      onClick={() => setCalendarFillFilter('EMPTY')}
                      className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg font-bold border transition-colors cursor-pointer whitespace-nowrap ${
                        calendarFillFilter === 'EMPTY'
                          ? 'bg-amber-500 text-white border-amber-500 shadow-xs'
                          : 'bg-amber-50 text-amber-900 border-amber-200 hover:bg-amber-100'
                      }`}
                    >
                      <Clock className="w-3.5 h-3.5" />
                      Belum Terisi ({calendarMonthlyStats.emptyEffectiveDatesCount})
                    </button>
                  </div>
                  <div className="text-[11px] font-medium text-slate-600 font-mono tabular-nums">
                    Lengkap: <strong className="text-emerald-700">{calendarMonthlyStats.fullFilledDatesCount}</strong>{' '}
                    · Sebagian: <strong className="text-indigo-700">{calendarMonthlyStats.partialFilledDatesCount}</strong>
                  </div>
                </div>

                {/* GRID KALENDER BERWARNA */}
                <div className="p-3 sm:p-4 bg-gradient-to-b from-white via-slate-50/35 to-indigo-50/20">
                  {/* Header Hari 7 Warna */}
                  <div className="grid grid-cols-7 gap-1.5 mb-2">
                    {CALENDAR_WEEKDAYS.map((day, idx) => (
                      <div
                        key={day}
                        className={`text-center py-1.5 rounded-xl text-xs font-extrabold border shadow-2xs ${WEEKDAY_HEADER_STYLES[idx]}`}
                      >
                        {day}
                      </div>
                    ))}
                  </div>

                  {/* Sel Kalender */}
                  <div className="grid grid-cols-7 gap-1.5">
                    {calendarCells.map((cell, idx) => {
                      if (!cell.dateStr || cell.dayNum === null) {
                        return (
                          <div
                            key={`empty-${idx}`}
                            className={`min-h-[78px] sm:min-h-[88px] rounded-xl border border-dashed border-slate-200/60 ${
                              cell.isSunday ? 'bg-rose-50/20' : 'bg-slate-50/40'
                            }`}
                          />
                        );
                      }

                      const info = calendarDailyMap[cell.dateStr];
                      const holiday = activeHolidayMap[cell.dateStr] || null;
                      const isRedDate = cell.isSunday || Boolean(holiday);
                      const isToday = cell.dateStr === today;
                      const isSelected = cell.dateStr === effectiveCalendarDate;
                      const recordedCount = info ? info.recordedClassIds.size : 0;
                      const totalScoped = scopedCalendarClasses.length;
                      const isFilled = recordedCount > 0;
                      const isFullyFilled = totalScoped > 0 && recordedCount >= totalScoped;
                      const isEffectiveSchoolDay = !isRedDate && !cell.isSaturday;
                      const isEmptyEffective = !isFilled && isEffectiveSchoolDay;

                      const isDimmedByFilter =
                        (calendarFillFilter === 'FILLED' && !isFilled) ||
                        (calendarFillFilter === 'EMPTY' && !isEmptyEffective);

                      const fullCount = info ? info.fullList.length : 0;
                      const sakitCount = info ? info.sakit : 0;
                      const izinCount = info ? info.izin : 0;
                      const alphaCount = info ? info.alpha : 0;
                      const metricSum = fullCount + sakitCount + izinCount + alphaCount;
                      const wFull = metricSum > 0 ? (fullCount / metricSum) * 100 : 0;
                      const wSakit = metricSum > 0 ? (sakitCount / metricSum) * 100 : 0;
                      const wIzin = metricSum > 0 ? (izinCount / metricSum) * 100 : 0;
                      const wAlpha = metricSum > 0 ? (alphaCount / metricSum) * 100 : 0;

                      const cellSurfaceClass = isSelected
                        ? holiday
                          ? 'border-rose-500 bg-gradient-to-br from-rose-100 via-pink-50 to-white ring-2 ring-rose-500 ring-offset-1 shadow-md z-10'
                          : isToday
                          ? 'border-amber-500 bg-gradient-to-br from-amber-100 via-yellow-50 to-white ring-2 ring-amber-500 ring-offset-1 shadow-md z-10'
                          : 'border-indigo-600 bg-gradient-to-br from-indigo-100 via-sky-50 to-white ring-2 ring-indigo-600 ring-offset-1 shadow-md z-10'
                        : holiday
                        ? 'border-rose-300 bg-gradient-to-br from-rose-50 via-pink-50/90 to-rose-100/60 hover:border-rose-400 hover:shadow-sm'
                        : isToday
                        ? 'border-amber-400 bg-gradient-to-br from-amber-50 via-yellow-50/90 to-orange-50/80 hover:border-amber-500 hover:shadow-sm'
                        : cell.isSunday
                        ? 'border-rose-200/80 bg-rose-50/45 hover:border-rose-300'
                        : isFullyFilled && (!info || (sakitCount === 0 && izinCount === 0 && alphaCount === 0))
                        ? 'border-emerald-300 bg-gradient-to-br from-emerald-50 via-teal-50/70 to-white hover:border-emerald-400 hover:shadow-sm'
                        : isFullyFilled
                        ? 'border-teal-300 bg-gradient-to-br from-teal-50/90 via-emerald-50/40 to-sky-50/50 hover:border-teal-400 hover:shadow-sm'
                        : isFilled
                        ? 'border-sky-300 bg-gradient-to-br from-sky-50/90 via-indigo-50/50 to-white hover:border-indigo-400 hover:shadow-sm'
                        : isEmptyEffective
                        ? 'border-dashed border-slate-300/90 bg-white/85 hover:border-amber-400 hover:bg-amber-50/35'
                        : 'border-violet-200/60 bg-violet-50/25 hover:border-violet-300';

                      return (
                        <button
                          key={cell.dateStr}
                          type="button"
                          onClick={() => setSelectedCalendarDate(cell.dateStr!)}
                          title={
                            holiday
                              ? `${holiday.name} (${holiday.category})`
                              : isFilled
                              ? `Terisi ${recordedCount}/${totalScoped} kelas`
                              : isEmptyEffective
                              ? 'Belum ada data absensi'
                              : undefined
                          }
                          className={`min-h-[78px] sm:min-h-[88px] p-1.5 rounded-xl border text-left flex flex-col justify-between transition-transform duration-150 cursor-pointer relative overflow-hidden hover:-translate-y-0.5 ${
                            isDimmedByFilter ? 'opacity-30' : ''
                          } ${cellSurfaceClass}`}
                        >
                          {/* Baris Atas: Nomor Tanggal & Indikator Warna */}
                          <div className="flex items-center justify-between gap-1 w-full">
                            <span
                              className={`font-mono font-extrabold text-xs sm:text-sm tabular-nums leading-none ${
                                isSelected
                                  ? holiday
                                    ? 'text-rose-900'
                                    : isToday
                                    ? 'text-amber-950'
                                    : 'text-indigo-950'
                                  : isRedDate
                                  ? 'text-rose-600'
                                  : isToday
                                  ? 'text-amber-800'
                                  : isFullyFilled
                                  ? 'text-emerald-900'
                                  : isFilled
                                  ? 'text-indigo-900'
                                  : 'text-slate-700'
                              }`}
                            >
                              {cell.dayNum}
                            </span>

                            {isToday ? (
                              <span className="px-1 py-0.5 rounded bg-amber-500 text-white text-[8px] font-extrabold uppercase leading-none">
                                Kini
                              </span>
                            ) : holiday ? (
                              <Sun className="w-3.5 h-3.5 text-rose-500 shrink-0" />
                            ) : isFullyFilled ? (
                              <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                            ) : isFilled && totalScoped > 0 ? (
                              <span className="text-[9px] font-mono font-bold text-indigo-700 leading-none">
                                {recordedCount}/{totalScoped}
                              </span>
                            ) : null}
                          </div>

                          {/* Baris Tengah: Info Libur & Detail S / I / A Berwarna */}
                          <div className="space-y-1 mt-1 w-full">
                            {holiday && (
                              <div
                                className="px-1 py-0.5 rounded-md bg-rose-500/15 border border-rose-300/70 text-rose-900 text-[9px] font-bold leading-tight truncate"
                                title={holiday.name}
                              >
                                {holiday.name}
                              </div>
                            )}

                            {isFilled && (
                              <div className="space-y-1">
                                {fullCount > 0 && (
                                  <div className="px-1 py-0.5 rounded-md bg-emerald-500 text-white text-[9px] font-bold font-mono tabular-nums leading-none truncate shadow-2xs">
                                    ✓ {fullCount} kls
                                  </div>
                                )}

                                {(sakitCount > 0 || izinCount > 0 || alphaCount > 0) && (
                                  <div className="flex flex-wrap items-center gap-0.5">
                                    {sakitCount > 0 && (
                                      <span
                                        title={`Sakit: ${sakitCount}`}
                                        className="px-1 py-0.5 rounded bg-sky-500 text-white text-[9px] font-extrabold font-mono tabular-nums leading-none"
                                      >
                                        S{sakitCount}
                                      </span>
                                    )}
                                    {izinCount > 0 && (
                                      <span
                                        title={`Izin: ${izinCount}`}
                                        className="px-1 py-0.5 rounded bg-amber-500 text-white text-[9px] font-extrabold font-mono tabular-nums leading-none"
                                      >
                                        I{izinCount}
                                      </span>
                                    )}
                                    {alphaCount > 0 && (
                                      <span
                                        title={`Alpha: ${alphaCount}`}
                                        className="px-1 py-0.5 rounded bg-rose-500 text-white text-[9px] font-extrabold font-mono tabular-nums leading-none"
                                      >
                                        A{alphaCount}
                                      </span>
                                    )}
                                  </div>
                                )}
                              </div>
                            )}
                          </div>

                          {/* Baris Bawah: Garis Proporsi Kehadiran SVG */}
                          {metricSum > 0 && (
                            <svg
                              viewBox="0 0 100 4"
                              preserveAspectRatio="none"
                              aria-hidden="true"
                              className="w-full h-1 rounded-full overflow-hidden mt-1.5 bg-slate-200/70 shrink-0"
                            >
                              <rect x={0} y={0} width={wFull} height={4} fill="#10b981" />
                              <rect x={wFull} y={0} width={wSakit} height={4} fill="#0ea5e9" />
                              <rect x={wFull + wSakit} y={0} width={wIzin} height={4} fill="#f59e0b" />
                              <rect
                                x={wFull + wSakit + wIzin}
                                y={0}
                                width={wAlpha}
                                height={4}
                                fill="#f43f5e"
                              />
                            </svg>
                          )}
                        </button>
                      );
                    })}
                  </div>
                </div>

                {/* Footer Legenda Berwarna + Daftar Hari Libur */}
                <div className="px-4 py-3 bg-slate-50/90 border-t border-slate-200/80 space-y-2.5">
                  <div className="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-700 font-medium">
                    <div className="flex flex-wrap items-center gap-x-3.5 gap-y-1.5">
                      <span className="inline-flex items-center gap-1.5">
                        <span className="w-2.5 h-2.5 rounded-xs bg-emerald-500" />
                        100% Hadir / Lengkap
                      </span>
                      <span className="inline-flex items-center gap-1.5">
                        <span className="w-2.5 h-2.5 rounded-xs bg-indigo-500" />
                        Terisi Sebagian
                      </span>
                      <span className="inline-flex items-center gap-1.5">
                        <span className="w-2.5 h-2.5 rounded-xs bg-sky-500" />
                        Sakit (S)
                      </span>
                      <span className="inline-flex items-center gap-1.5">
                        <span className="w-2.5 h-2.5 rounded-xs bg-amber-500" />
                        Izin (I)
                      </span>
                      <span className="inline-flex items-center gap-1.5">
                        <span className="w-2.5 h-2.5 rounded-xs bg-rose-500" />
                        Alpha / Tanggal Merah
                      </span>
                      <span className="inline-flex items-center gap-1.5">
                        <span className="w-2.5 h-2.5 rounded-xs border border-dashed border-slate-400 bg-white" />
                        Belum Terisi
                      </span>
                    </div>
                    <span className="text-[10px] text-slate-500">Klik tanggal untuk detail</span>
                  </div>

                  {calendarMode === 'online' && monthHolidays.length > 0 && (
                    <div className="pt-2 border-t border-slate-200/70 flex flex-wrap items-center gap-1.5">
                      <span className="text-[11px] font-bold text-rose-700 shrink-0">
                        Hari Libur Bulan Ini:
                      </span>
                      {monthHolidays.map((h) => (
                        <button
                          key={h.date}
                          type="button"
                          onClick={() => setSelectedCalendarDate(h.date)}
                          className={`inline-flex items-center gap-1 px-2.5 py-0.5 rounded-lg text-[11px] font-semibold border transition-colors cursor-pointer ${
                            effectiveCalendarDate === h.date
                              ? 'bg-rose-600 text-white border-rose-700 shadow-xs'
                              : 'bg-white text-rose-800 border-rose-200 hover:bg-rose-50'
                          }`}
                        >
                          <span className="font-mono tabular-nums">{h.date.slice(8)}</span>
                          <span aria-hidden="true">·</span>
                          <span className="truncate max-w-[160px]">{h.name}</span>
                        </button>
                      ))}
                    </div>
                  )}
                </div>
              </div>

              {/* 2. PANEL DETAIL TANGGAL TERPILIH (SAMPING KANAN PADA DESKTOP) */}
              <div className="xl:col-span-5 bg-white border border-slate-200/90 rounded-2xl overflow-hidden shadow-xs">
                {/* Header Tanggal Terpilih dengan Gradien Kontekstual */}
                <div className={`p-4 bg-gradient-to-r ${selectedHeaderGradient} text-white space-y-3`}>
                  <div className="flex items-start justify-between gap-2">
                    <div>
                      <div className="flex items-center gap-2">
                        <div className="text-[11px] font-semibold text-white/85">
                          Detail Tanggal Terpilih
                        </div>
                        {/* Live Auto-sync 10s pill */}
                        <button
                          type="button"
                          onClick={() => setCalAutoSyncEnabled((v) => !v)}
                          title={
                            calAutoSyncEnabled
                              ? `Pembaruan data otomatis aktif setiap 10 detik. Terakhir diperbarui ${calLastSyncedTime}. Klik untuk menjeda.`
                              : 'Pembaruan data otomatis sedang dijeda. Klik untuk mengaktifkan kembali.'
                          }
                          className={`inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-mono font-bold transition-all cursor-pointer border ${
                            calAutoSyncEnabled
                              ? 'bg-white/20 hover:bg-white/30 border-white/30 text-white shadow-2xs'
                              : 'bg-black/25 hover:bg-black/35 border-white/20 text-white/70'
                          }`}
                        >
                          <RefreshCw
                            className={`w-2.5 h-2.5 shrink-0 ${calIsSyncing ? 'animate-spin' : ''}`}
                          />
                          <span>{calAutoSyncEnabled ? `Auto-sync ${calSyncCountdown}d` : 'Sync Dijeda'}</span>
                          <span
                            className={`w-1.5 h-1.5 rounded-full ${
                              calAutoSyncEnabled ? 'bg-emerald-300' : 'bg-slate-400'
                            }`}
                          />
                        </button>
                      </div>
                      <h3 className="text-base sm:text-lg font-extrabold tracking-tight text-white mt-0.5">
                        {formatFullIndoDate(effectiveCalendarDate)}
                      </h3>
                    </div>
                    <div className="flex items-center gap-1.5 shrink-0">
                      <button
                        type="button"
                        onClick={() => void handleManualCalendarSync()}
                        disabled={calIsSyncing}
                        title={`Segarkan data sekarang (terakhir: ${calLastSyncedTime})`}
                        aria-label="Segarkan data sekarang"
                        className="p-1 hover:bg-white/20 text-white rounded-lg transition-colors cursor-pointer disabled:opacity-50"
                      >
                        <RefreshCw className={`w-3.5 h-3.5 ${calIsSyncing ? 'animate-spin' : ''}`} />
                      </button>
                      <span className="text-[11px] text-white font-mono tabular-nums bg-white/15 border border-white/25 px-2 py-0.5 rounded-lg shrink-0">
                        {effectiveCalendarDate}
                      </span>
                    </div>
                  </div>

                  {/* Metadata Hari Tanpa Pill Bertumpuk */}
                  <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-white/95 font-medium">
                    <div className="flex flex-wrap items-center gap-2">
                      <span className="inline-flex items-center gap-1.5">
                        {selectedHoliday ? (
                          <>
                            <Sun className="w-3.5 h-3.5" />
                            {selectedHoliday.name}
                          </>
                        ) : isSelectedSunday ? (
                          <>
                            <Sun className="w-3.5 h-3.5" />
                            Hari Minggu (Libur)
                          </>
                        ) : isSelectedSaturday ? (
                          <>Hari Sabtu</>
                        ) : (
                          <>
                            <School className="w-3.5 h-3.5" />
                            Hari Efektif Belajar
                          </>
                        )}
                      </span>
                      {scopedCalendarClasses.length > 0 && (
                        <>
                          <span aria-hidden="true">·</span>
                          <span className="font-mono tabular-nums">
                            {filledDayClasses.length}/{scopedCalendarClasses.length} Kelas Terisi
                          </span>
                        </>
                      )}
                    </div>
                    <span className="text-[10px] text-white/80 font-mono tabular-nums shrink-0">
                      Sync: {calLastSyncedTime}
                    </span>
                  </div>

                  {/* Tombol Aksi Cepat */}
                  <div className="grid grid-cols-2 gap-2 pt-0.5">
                    <button
                      type="button"
                      onClick={() => {
                        setAbsDate(effectiveCalendarDate);
                        onNavigateSection?.('ketidakhadiran');
                      }}
                      className="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-bold text-amber-950 bg-amber-300 hover:bg-amber-200 rounded-xl shadow-xs transition-colors cursor-pointer"
                    >
                      <Plus className="w-3.5 h-3.5 shrink-0" />
                      <span className="truncate">Catat S / I / A</span>
                    </button>
                    <button
                      type="button"
                      onClick={() => {
                        setFullDate(effectiveCalendarDate);
                        onNavigateSection?.('masuk-semua');
                      }}
                      className="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-bold text-emerald-950 bg-emerald-300 hover:bg-emerald-200 rounded-xl shadow-xs transition-colors cursor-pointer"
                    >
                      <CheckCircle2 className="w-3.5 h-3.5 shrink-0" />
                      <span className="truncate">Masuk Semua</span>
                    </button>
                  </div>
                </div>

                {/* Ringkasan & Rincian Harian */}
                <div className="p-4 space-y-4">
                  {/* 4 KPI Mini Berwarna */}
                  <div className="grid grid-cols-4 gap-2">
                    <div className="p-2.5 rounded-xl bg-gradient-to-br from-emerald-50 to-teal-50/80 border border-emerald-200 text-center">
                      <div className="text-[10px] font-bold text-emerald-800">100%</div>
                      <div className="text-base font-extrabold text-emerald-950 font-mono tabular-nums">
                        {selectedDayData.fullList.length}
                      </div>
                    </div>
                    <div className="p-2.5 rounded-xl bg-gradient-to-br from-sky-50 to-cyan-50/80 border border-sky-200 text-center">
                      <div className="text-[10px] font-bold text-sky-800">Sakit</div>
                      <div className="text-base font-extrabold text-sky-950 font-mono tabular-nums">
                        {selectedDayData.sakit}
                      </div>
                    </div>
                    <div className="p-2.5 rounded-xl bg-gradient-to-br from-amber-50 to-orange-50/80 border border-amber-200 text-center">
                      <div className="text-[10px] font-bold text-amber-800">Izin</div>
                      <div className="text-base font-extrabold text-amber-950 font-mono tabular-nums">
                        {selectedDayData.izin}
                      </div>
                    </div>
                    <div className="p-2.5 rounded-xl bg-gradient-to-br from-rose-50 to-pink-50/80 border border-rose-200 text-center">
                      <div className="text-[10px] font-bold text-rose-800">Alpha</div>
                      <div className="text-base font-extrabold text-rose-950 font-mono tabular-nums">
                        {selectedDayData.alpha}
                      </div>
                    </div>
                  </div>

                  {/* Status Pengisian Kelas: Sudah Terisi vs Masih Kosong */}
                  {scopedCalendarClasses.length > 0 && (
                    <div className="rounded-xl border border-slate-200/90 bg-slate-50/60 p-3 space-y-2.5">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <h4 className="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                          <ClipboardCheck className="w-3.5 h-3.5 text-indigo-600" />
                          Status Data Kelas
                        </h4>
                        <span className="text-[11px] font-mono font-bold text-indigo-700 tabular-nums">
                          {dayFillPct}% terisi
                        </span>
                      </div>

                      <svg
                        viewBox="0 0 100 6"
                        preserveAspectRatio="none"
                        aria-label={`Persentase pengisian kelas ${dayFillPct}%`}
                        className="w-full h-2 bg-slate-200 rounded-full overflow-hidden"
                      >
                        <rect
                          x={0}
                          y={0}
                          width={dayFillPct}
                          height={6}
                          fill={dayFillPct === 100 ? '#10b981' : dayFillPct > 0 ? '#4f46e5' : '#cbd5e1'}
                        />
                      </svg>

                      <div className="grid grid-cols-3 gap-1">
                        <button
                          type="button"
                          onClick={() => setDailyClassStatusTab('ALL')}
                          className={`px-2 py-1 rounded-lg text-[11px] font-bold border transition-colors cursor-pointer ${
                            dailyClassStatusTab === 'ALL'
                              ? 'bg-indigo-600 text-white border-indigo-600'
                              : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'
                          }`}
                        >
                          Semua ({dayClassStatusList.length})
                        </button>
                        <button
                          type="button"
                          onClick={() => setDailyClassStatusTab('FILLED')}
                          className={`px-2 py-1 rounded-lg text-[11px] font-bold border transition-colors cursor-pointer ${
                            dailyClassStatusTab === 'FILLED'
                              ? 'bg-emerald-600 text-white border-emerald-600'
                              : 'bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100'
                          }`}
                        >
                          Terisi ({filledDayClasses.length})
                        </button>
                        <button
                          type="button"
                          onClick={() => setDailyClassStatusTab('EMPTY')}
                          className={`px-2 py-1 rounded-lg text-[11px] font-bold border transition-colors cursor-pointer ${
                            dailyClassStatusTab === 'EMPTY'
                              ? 'bg-amber-500 text-white border-amber-500'
                              : 'bg-amber-50 text-amber-800 border-amber-200 hover:bg-amber-100'
                          }`}
                        >
                          Belum Terisi ({emptyDayClasses.length})
                        </button>
                      </div>

                      {displayedDayClasses.length === 0 ? (
                        <div className="py-3 text-center text-[11px] text-slate-500 bg-white rounded-lg border border-dashed border-slate-200">
                          {dailyClassStatusTab === 'FILLED'
                            ? 'Belum ada kelas yang terisi data absensi pada tanggal ini.'
                            : 'Semua kelas pada tanggal ini sudah terisi data absensi.'}
                        </div>
                      ) : (
                        <div className="space-y-1.5 max-h-48 overflow-y-auto pr-0.5 portal-online-scroll">
                          {displayedDayClasses.map((row) => (
                            <div
                              key={row.cls.id}
                              className={`px-2.5 py-2 rounded-xl border flex items-center justify-between gap-2 ${
                                row.isFilled
                                  ? row.fullRec
                                    ? 'border-emerald-200 bg-emerald-50/70'
                                    : 'border-sky-200 bg-sky-50/60'
                                  : 'border-dashed border-amber-300/80 bg-white'
                              }`}
                            >
                              <div className="min-w-0">
                                <div className="flex items-center gap-1.5 text-xs">
                                  <span className="font-bold text-slate-900 truncate">
                                    {row.cls.name}
                                  </span>
                                  <span aria-hidden="true" className="text-slate-300">
                                    ·
                                  </span>
                                  <span className="text-[11px] text-slate-500 shrink-0">
                                    {row.cls.gradeLevel}
                                  </span>
                                </div>
                                {!row.isFilled && row.waliName && (
                                  <div className="text-[10px] text-slate-500 truncate">
                                    Wali: {row.waliName}
                                  </div>
                                )}
                              </div>

                              {row.isFilled ? (
                                <div className="flex items-center gap-1 shrink-0 flex-wrap justify-end">
                                  {row.fullRec && (
                                    <span className="px-2 py-0.5 rounded-md bg-emerald-600 text-white text-[10px] font-bold">
                                      100% Hadir
                                    </span>
                                  )}
                                  {row.clsAbsences.length > 0 && (
                                    <span className="px-2 py-0.5 rounded-md bg-sky-100 text-sky-900 border border-sky-200 text-[10px] font-mono font-bold">
                                      S:{row.sCount} I:{row.iCount} A:{row.aCount}
                                    </span>
                                  )}
                                </div>
                              ) : (
                                <div className="flex items-center gap-1 shrink-0">
                                  <button
                                    type="button"
                                    title={`Catat S/I/A untuk ${row.cls.name}`}
                                    onClick={() => {
                                      setAbsDate(effectiveCalendarDate);
                                      setAbsGradeLevel(row.cls.gradeLevel?.trim() || 'ALL');
                                      setAbsClassId(row.cls.id);
                                      onNavigateSection?.('ketidakhadiran');
                                    }}
                                    className="px-2 py-0.5 rounded-md bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-300 text-[10px] font-bold cursor-pointer"
                                  >
                                    +S/I/A
                                  </button>
                                  <button
                                    type="button"
                                    title={`Tandai Masuk Semua 100% untuk ${row.cls.name}`}
                                    onClick={() => {
                                      setFullDate(effectiveCalendarDate);
                                      setFullGradeLevel(row.cls.gradeLevel?.trim() || 'ALL');
                                      setFullClassId(row.cls.id);
                                      onNavigateSection?.('masuk-semua');
                                    }}
                                    className="px-2 py-0.5 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-900 border border-emerald-300 text-[10px] font-bold cursor-pointer"
                                  >
                                    ✓100%
                                  </button>
                                </div>
                              )}
                            </div>
                          ))}
                        </div>
                      )}
                    </div>
                  )}

                  {/* Bagian 1: Kelas Masuk Semua */}
                  <div className="space-y-2">
                    <div className="flex items-center justify-between">
                      <h4 className="text-xs font-bold text-emerald-900 flex items-center gap-1.5">
                        <Check className="w-3.5 h-3.5 text-emerald-600" />
                        Kelas Masuk Semua ({selectedDayData.fullList.length})
                      </h4>
                    </div>

                    {selectedDayData.fullList.length === 0 ? (
                      <div className="px-3 py-2.5 rounded-xl border border-dashed border-slate-200 bg-slate-50/50 text-[11px] text-slate-500 text-center">
                        Belum ada catatan kelas masuk semua.
                      </div>
                    ) : (
                      <div className="space-y-1.5 max-h-40 overflow-y-auto pr-0.5 portal-online-scroll">
                        {selectedDayData.fullList.map((item) => {
                          const cls = classes.find((c) => c.id === item.classId);
                          return (
                            <div
                              key={item.id}
                              className="p-2.5 rounded-xl border border-emerald-200 bg-gradient-to-r from-emerald-50/80 to-teal-50/40 flex items-start justify-between gap-2"
                            >
                              <div className="min-w-0">
                                <div className="flex items-center gap-2 text-xs">
                                  <span className="font-bold text-emerald-950">
                                    {cls?.name || '—'}
                                  </span>
                                  <span aria-hidden="true" className="text-emerald-400">
                                    ·
                                  </span>
                                  <span className="font-mono font-bold text-emerald-700 text-[11px]">
                                    100% Hadir
                                  </span>
                                </div>
                                {item.note && (
                                  <div className="text-[11px] text-slate-600 mt-0.5 truncate">
                                    {item.note}
                                  </div>
                                )}
                              </div>

                              {isAdmin && (
                                confirmDeleteFullId === item.id ? (
                                  <div className="inline-flex items-center gap-1 shrink-0">
                                    <button
                                      type="button"
                                      disabled={deletingFullId === item.id}
                                      onClick={() => void handleDeleteFullAttendance(item.id)}
                                      className="px-2 py-0.5 text-[10px] font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded cursor-pointer"
                                    >
                                      Hapus
                                    </button>
                                    <button
                                      type="button"
                                      disabled={deletingFullId === item.id}
                                      onClick={() => setConfirmDeleteFullId(null)}
                                      className="px-2 py-0.5 text-[10px] font-medium text-slate-700 bg-white border border-slate-200 rounded cursor-pointer"
                                    >
                                      Batal
                                    </button>
                                  </div>
                                ) : (
                                  <button
                                    type="button"
                                    onClick={() => setConfirmDeleteFullId(item.id)}
                                    title="Hapus Catatan"
                                    className="p-1 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded cursor-pointer shrink-0"
                                  >
                                    <Trash2 className="w-3.5 h-3.5" />
                                  </button>
                                )
                              )}
                            </div>
                          );
                        })}
                      </div>
                    )}
                  </div>

                  {/* Bagian 2: Siswa Tidak Hadir */}
                  <div className="space-y-2 pt-2 border-t border-slate-100">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <h4 className="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                        <UserX className="w-3.5 h-3.5 text-rose-600" />
                        Tidak Hadir ({selectedDayData.absences.length})
                      </h4>

                      {selectedDayData.absences.length > 0 && (
                        <div className="inline-flex rounded-lg border border-slate-200 bg-slate-100/80 p-0.5">
                          {(['ALL', 'Sakit', 'Izin', 'Alpha'] as const).map((st) => {
                            const count =
                              st === 'ALL'
                                ? selectedDayData.absences.length
                                : st === 'Sakit'
                                ? selectedDayData.sakit
                                : st === 'Izin'
                                ? selectedDayData.izin
                                : selectedDayData.alpha;
                            return (
                              <button
                                key={st}
                                type="button"
                                onClick={() => setDailyAbsenceFilter(st)}
                                className={`px-2 py-0.5 text-[10px] font-bold rounded-md transition-colors cursor-pointer ${
                                  dailyAbsenceFilter === st
                                    ? st === 'Sakit'
                                      ? 'bg-sky-600 text-white'
                                      : st === 'Izin'
                                      ? 'bg-amber-500 text-white'
                                      : st === 'Alpha'
                                      ? 'bg-rose-600 text-white'
                                      : 'bg-indigo-600 text-white'
                                    : 'text-slate-600 hover:text-slate-900'
                                }`}
                              >
                                {st === 'ALL' ? 'Semua' : st} ({count})
                              </button>
                            );
                          })}
                        </div>
                      )}
                    </div>

                    {selectedDayData.absences.length > 4 && (
                      <div className="relative">
                        <Search className="w-3 h-3 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                        <input
                          type="text"
                          value={dailySearchQuery}
                          onChange={(e) => setDailySearchQuery(e.target.value)}
                          placeholder="Cari siswa..."
                          className="w-full pl-7 pr-2.5 py-1.5 text-xs border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        />
                      </div>
                    )}

                    {selectedDayData.absences.length === 0 ? (
                      <div className="px-3 py-3 rounded-xl border border-dashed border-emerald-200 bg-emerald-50/30 text-center">
                        <div className="text-[11px] font-bold text-emerald-800">
                          Nihil Ketidakhadiran
                        </div>
                        <div className="text-[10px] text-slate-500">
                          Tidak ada siswa Sakit, Izin, atau Alpha.
                        </div>
                      </div>
                    ) : dayAbsencesFiltered.length === 0 ? (
                      <div className="px-3 py-3 rounded-xl border border-dashed border-slate-200 text-center text-[11px] text-slate-500">
                        Tidak ada siswa berstatus &ldquo;{dailyAbsenceFilter}&rdquo;.
                      </div>
                    ) : (
                      <div className="space-y-1.5 max-h-64 overflow-y-auto pr-0.5 portal-online-scroll">
                        {dayAbsencesFiltered.map((item) => {
                          const stu = students.find((s) => s.id === item.studentId);
                          const cls = classes.find((c) => c.id === item.classId);
                          const initials = getInitials(stu?.name || 'Siswa');

                          return (
                            <div
                              key={item.id}
                              className={`p-2.5 rounded-xl border flex items-start justify-between gap-2 ${
                                item.status === 'Sakit'
                                  ? 'border-sky-200/80 bg-sky-50/35 hover:border-sky-300'
                                  : item.status === 'Izin'
                                  ? 'border-amber-200/80 bg-amber-50/35 hover:border-amber-300'
                                  : 'border-rose-200/80 bg-rose-50/35 hover:border-rose-300'
                              }`}
                            >
                              <div className="flex items-start gap-2.5 min-w-0">
                                <div
                                  className={`w-8 h-8 rounded-xl flex items-center justify-center text-[11px] font-extrabold shrink-0 text-white shadow-2xs ${
                                    item.status === 'Sakit'
                                      ? 'bg-gradient-to-br from-sky-500 to-cyan-600'
                                      : item.status === 'Izin'
                                      ? 'bg-gradient-to-br from-amber-500 to-orange-500'
                                      : 'bg-gradient-to-br from-rose-500 to-pink-600'
                                  }`}
                                >
                                  {initials}
                                </div>

                                <div className="min-w-0">
                                  <div className="flex flex-wrap items-center gap-1.5 text-xs">
                                    <span
                                      className={`font-extrabold ${
                                        item.status === 'Sakit'
                                          ? 'text-sky-700'
                                          : item.status === 'Izin'
                                          ? 'text-amber-700'
                                          : 'text-rose-700'
                                      }`}
                                    >
                                      {item.status}
                                    </span>
                                    <span aria-hidden="true" className="text-slate-300">
                                      ·
                                    </span>
                                    <span className="font-bold text-slate-900 truncate">
                                      {stu?.name || 'Siswa'}
                                    </span>
                                  </div>

                                  <div className="text-[11px] text-slate-500 mt-0.5 font-mono tabular-nums">
                                    {cls?.name || '—'} · NIS {stu?.nis || '—'}
                                  </div>

                                  {item.note && (
                                    <div className="text-[11px] text-slate-600 mt-1 italic">
                                      &ldquo;{item.note}&rdquo;
                                    </div>
                                  )}
                                </div>
                              </div>

                              {isAdmin && (
                                confirmDeleteAbsenceId === item.id ? (
                                  <div className="inline-flex items-center gap-1 shrink-0">
                                    <button
                                      type="button"
                                      disabled={deletingAbsenceId === item.id}
                                      onClick={() => void handleDeleteAbsence(item.id)}
                                      className="px-2 py-0.5 text-[10px] font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded cursor-pointer"
                                    >
                                      Hapus
                                    </button>
                                    <button
                                      type="button"
                                      disabled={deletingAbsenceId === item.id}
                                      onClick={() => setConfirmDeleteAbsenceId(null)}
                                      className="px-2 py-0.5 text-[10px] font-medium text-slate-700 bg-white border border-slate-200 rounded cursor-pointer"
                                    >
                                      Batal
                                    </button>
                                  </div>
                                ) : (
                                  <button
                                    type="button"
                                    onClick={() => setConfirmDeleteAbsenceId(item.id)}
                                    title="Hapus Catatan"
                                    className="p-1 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded cursor-pointer shrink-0"
                                  >
                                    <Trash2 className="w-3.5 h-3.5" />
                                  </button>
                                )
                              )}
                            </div>
                          );
                        })}
                      </div>
                    )}
                  </div>
                </div>
              </div>
            </div>
          </div>
        );
      })()}

      {/* TAB 3: REKAP AKUMULASI PER SISWA */}
      {section === 'rekap' && (
        <div className="space-y-4">
          {confirmDeleteAllAbsences && isAdmin && (
            <div className="bg-rose-50 border border-rose-200 rounded-2xl p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-xs">
              <div className="text-xs text-rose-900">
                <span className="font-bold">Konfirmasi Hapus Semua Data Absensi: </span>
                Seluruh {absences.length} catatan ketidakhadiran siswa (Sakit, Izin, Alpha) akan
                dihapus sehingga rekapitulasi kembali ke 0. Tindakan ini tidak dapat dibatalkan.
              </div>
              <div className="flex items-center gap-2 shrink-0">
                <button
                  type="button"
                  onClick={() => setConfirmDeleteAllAbsences(false)}
                  disabled={deletingAllAbsences}
                  className="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="button"
                  onClick={() => void handleDeleteAllAbsences()}
                  disabled={deletingAllAbsences}
                  className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-lg cursor-pointer"
                >
                  <Trash2 className="w-3.5 h-3.5" />
                  {deletingAllAbsences ? 'Menghapus...' : 'Ya, Hapus Semua'}
                </button>
              </div>
            </div>
          )}

          {recapNotice && (
            <div
              className={`rounded-xl border px-4 py-3 text-xs flex items-center justify-between gap-3 ${
                recapNoticeTone === 'success'
                  ? 'bg-emerald-50 border-emerald-200 text-emerald-900'
                  : 'bg-rose-50 border-rose-200 text-rose-900'
              }`}
            >
              <span className="font-medium">{recapNotice}</span>
              <button
                type="button"
                onClick={() => setRecapNotice('')}
                className="text-xs font-semibold underline cursor-pointer shrink-0"
              >
                Tutup
              </button>
            </div>
          )}

          <div className="bg-white border border-indigo-100 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1.5 bg-gradient-to-r from-indigo-500 via-blue-500 to-sky-500" />
            <div className="px-6 py-4 bg-gradient-to-r from-indigo-50/70 via-white to-blue-50/50 border-b border-indigo-100 flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 className="text-base font-semibold text-slate-900">
                  Rekapitulasi Sakit, Izin & Alpha Per Siswa
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Akumulasi total ketidakhadiran {studentRecap.length} siswa aktif
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-2">
                <button
                  type="button"
                  onClick={handleExportRecapExcel}
                  disabled={studentRecap.length === 0}
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer"
                >
                  <FileSpreadsheet className="w-4 h-4 text-emerald-700" />
                  Unduh Excel
                </button>
                {isAdmin && (
                  <button
                    type="button"
                    onClick={() => setConfirmDeleteAllAbsences(true)}
                    disabled={absences.length === 0 || deletingAllAbsences}
                    className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                    Hapus Semua
                  </button>
                )}
              </div>
            </div>
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-indigo-100 bg-gradient-to-r from-indigo-50/80 via-white to-sky-50/60 text-left text-xs font-semibold text-indigo-950">
                  <th className="py-3 px-6 w-14">No</th>
                  <th className="py-3 px-4">NIS</th>
                  <th className="py-3 px-4">Nama Siswa</th>
                  <th className="py-3 px-4">Kelas</th>
                  <th className="py-3 px-4 text-right text-sky-700">Sakit</th>
                  <th className="py-3 px-4 text-right text-amber-700">Izin</th>
                  <th className="py-3 px-4 text-right text-rose-700">Alpha</th>
                  <th className="py-3 px-6 text-right text-indigo-900">Total Tidak Hadir</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {studentRecap.map((row, idx) => (
                  <tr key={row.student.id} className="hover:bg-indigo-50/35 transition-colors">
                    <td className="py-3 px-6 font-mono tabular-nums text-slate-500">{idx + 1}</td>
                    <td className="py-3 px-4 font-mono tabular-nums text-slate-600">
                      {row.student.nis}
                    </td>
                    <td className="py-3 px-4 font-semibold text-slate-900">{row.student.name}</td>
                    <td className="py-3 px-4 text-slate-600">{row.className}</td>
                    <td className="py-3 px-4 text-right font-mono tabular-nums text-sky-700 font-medium">
                      {row.sakit}
                    </td>
                    <td className="py-3 px-4 text-right font-mono tabular-nums text-amber-700 font-medium">
                      {row.izin}
                    </td>
                    <td className="py-3 px-4 text-right font-mono tabular-nums text-rose-700 font-medium">
                      {row.alpha}
                    </td>
                    <td className="py-3 px-6 text-right font-mono tabular-nums font-bold text-indigo-900">
                      {row.total}
                    </td>
                  </tr>
                ))}
                {studentRecap.length === 0 && (
                  <tr>
                    <td colSpan={8} className="py-12 text-center text-sm text-slate-500">
                      Tidak ada data siswa yang sesuai dengan filter.
                    </td>
                  </tr>
                )}
              </tbody>
              {studentRecap.length > 0 && (
                <tfoot>
                  <tr className="border-t border-indigo-100 bg-indigo-50/60 font-semibold text-xs text-slate-800">
                    <td colSpan={4} className="py-3 px-6 text-right">
                      Total Keseluruhan
                    </td>
                    <td className="py-3 px-4 text-right font-mono tabular-nums text-sky-700">
                      {recapTotals.sakit}
                    </td>
                    <td className="py-3 px-4 text-right font-mono tabular-nums text-amber-700">
                      {recapTotals.izin}
                    </td>
                    <td className="py-3 px-4 text-right font-mono tabular-nums text-rose-700">
                      {recapTotals.alpha}
                    </td>
                    <td className="py-3 px-6 text-right font-mono tabular-nums text-indigo-950">
                      {recapTotals.total}
                    </td>
                  </tr>
                </tfoot>
              )}
            </table>
          </div>
          </div>
        </div>
      )}

      {/* TAB 4: REKAP BULANAN */}
      {section === 'rekap-bulanan' && (
        <div className="space-y-6">
          <div className="bg-white border border-sky-100 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1.5 bg-gradient-to-r from-sky-500 via-cyan-500 to-indigo-500" />
            <div className="px-6 py-4 bg-gradient-to-r from-sky-50/70 via-white to-cyan-50/50 border-b border-sky-100 flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 className="text-base font-semibold text-slate-900">
                  Rekap Absensi Bulanan — {formatMonthLabel(selectedMonth)}
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Ringkasan ketidakhadiran (Sakit, Izin, Alpha) untuk {monthlyRecap.length} siswa aktif
                </p>
              </div>
              <button
                type="button"
                onClick={handleExportMonthlyCsv}
                className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-sky-800 bg-sky-50 hover:bg-sky-100 border border-sky-200 rounded-xl transition-colors whitespace-nowrap shrink-0 cursor-pointer"
              >
                <Download className="w-3.5 h-3.5" />
                Unduh CSV Bulanan
              </button>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-sky-100 bg-gradient-to-r from-sky-50/80 via-white to-cyan-50/60 text-left text-xs font-semibold text-sky-950">
                    <th className="py-3 px-6 w-14">No</th>
                    <th className="py-3 px-4">NIS</th>
                    <th className="py-3 px-4">Nama Siswa</th>
                    <th className="py-3 px-4">Kelas</th>
                    <th className="py-3 px-4 text-right text-sky-700">Sakit</th>
                    <th className="py-3 px-4 text-right text-amber-700">Izin</th>
                    <th className="py-3 px-4 text-right text-rose-700">Alpha</th>
                    <th className="py-3 px-6 text-right text-sky-900">Total Tidak Hadir</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {monthlyRecap.map((row, idx) => (
                    <tr key={row.student.id} className="hover:bg-sky-50/35 transition-colors">
                      <td className="py-3 px-6 font-mono tabular-nums text-slate-500">{idx + 1}</td>
                      <td className="py-3 px-4 font-mono tabular-nums text-slate-600">
                        {row.student.nis}
                      </td>
                      <td className="py-3 px-4 font-semibold text-slate-900">{row.student.name}</td>
                      <td className="py-3 px-4 text-slate-600">{row.className}</td>
                      <td className="py-3 px-4 text-right font-mono tabular-nums text-sky-700 font-medium">
                        {row.sakit}
                      </td>
                      <td className="py-3 px-4 text-right font-mono tabular-nums text-amber-700 font-medium">
                        {row.izin}
                      </td>
                      <td className="py-3 px-4 text-right font-mono tabular-nums text-rose-700 font-medium">
                        {row.alpha}
                      </td>
                      <td className="py-3 px-6 text-right font-mono tabular-nums font-bold text-sky-950">
                        {row.total}
                      </td>
                    </tr>
                  ))}
                  {monthlyRecap.length === 0 && (
                    <tr>
                      <td colSpan={8} className="py-12 text-center text-sm text-slate-500">
                        Tidak ada data siswa yang sesuai dengan filter.
                      </td>
                    </tr>
                  )}
                </tbody>
                {monthlyRecap.length > 0 && (
                  <tfoot>
                    <tr className="border-t border-sky-100 bg-sky-50/60 font-semibold text-xs text-slate-800">
                      <td colSpan={4} className="py-3 px-6 text-right">
                        Total Bulan {formatMonthLabel(selectedMonth)}
                      </td>
                      <td className="py-3 px-4 text-right font-mono tabular-nums text-sky-700">
                        {monthlyTotals.sakit}
                      </td>
                      <td className="py-3 px-4 text-right font-mono tabular-nums text-amber-700">
                        {monthlyTotals.izin}
                      </td>
                      <td className="py-3 px-4 text-right font-mono tabular-nums text-rose-700">
                        {monthlyTotals.alpha}
                      </td>
                      <td className="py-3 px-6 text-right font-mono tabular-nums text-sky-950">
                        {monthlyTotals.total}
                      </td>
                    </tr>
                  </tfoot>
                )}
              </table>
            </div>
          </div>

          {/* Catatan Kelas Masuk Semua di Bulan Terpilih */}
          <div className="bg-white border border-emerald-100 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1 bg-gradient-to-r from-emerald-500 to-teal-500" />
            <div className="px-6 py-4 bg-gradient-to-r from-emerald-50/70 via-white to-teal-50/50 border-b border-emerald-100 flex items-center justify-between">
              <div>
                <h3 className="text-base font-semibold text-slate-900">
                  Arsip Kelas Masuk Semua — {formatMonthLabel(selectedMonth)}
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Catatan hari dengan kehadiran 100% pada bulan terpilih
                </p>
              </div>
              <span className="text-xs font-mono tabular-nums font-semibold text-emerald-700">
                {monthlyFullAttendance.length} catatan
              </span>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-emerald-100 bg-gradient-to-r from-emerald-50/80 via-white to-teal-50/50 text-left text-xs font-semibold text-emerald-950">
                    <th className="py-3 px-6">Tanggal</th>
                    <th className="py-3 px-4">Kelas</th>
                    <th className="py-3 px-4 text-right">Total Hadir</th>
                    <th className="py-3 px-6">Keterangan</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {monthlyFullAttendance.map((item) => {
                    const cls = classes.find((c) => c.id === item.classId);
                    return (
                      <tr key={item.id} className="hover:bg-emerald-50/35 transition-colors">
                        <td className="py-3 px-6 font-mono tabular-nums text-xs text-slate-600 whitespace-nowrap">
                          {item.date}
                        </td>
                        <td className="py-3 px-4 font-semibold text-slate-900 whitespace-nowrap">
                          {cls?.name || '—'}
                        </td>
                        <td className="py-3 px-4 text-right font-mono tabular-nums font-semibold text-emerald-700 whitespace-nowrap">
                          {item.totalStudents} / {item.totalStudents} (100%)
                        </td>
                        <td className="py-3 px-6 text-xs text-slate-600">{item.note}</td>
                      </tr>
                    );
                  })}
                  {monthlyFullAttendance.length === 0 && (
                    <tr>
                      <td colSpan={4} className="py-10 text-center text-sm text-slate-500">
                        Belum ada catatan kelas masuk semua pada {formatMonthLabel(selectedMonth)}.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* TAB 5: REKAP TAHUNAN (SEMESTER 1 = JULI-DESEMBER, SEMESTER 2 = JANUARI-JUNI) */}
      {section === 'rekap-tahunan' && (
        <div className="space-y-6">
          {/* Ringkasan Semester 1 & Semester 2 */}
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div className="bg-gradient-to-br from-blue-50/90 via-white to-indigo-50/60 border border-blue-200/80 rounded-2xl overflow-hidden shadow-xs">
              <div className="h-1.5 bg-gradient-to-r from-blue-500 to-indigo-500" />
              <div className="p-5">
                <div className="flex items-center justify-between gap-2 pb-3 border-b border-blue-100">
                  <div>
                    <h4 className="text-sm font-bold text-slate-900">
                      Semester 1 (Juli – Desember {semesterRange.startYear})
                    </h4>
                    <p className="text-xs text-slate-500 mt-0.5">
                      Periode {semesterRange.sem1Start} s/d {semesterRange.sem1End}
                    </p>
                  </div>
                  <span className="text-xs font-mono tabular-nums font-semibold text-emerald-700 whitespace-nowrap">
                    {yearlyFullSem1.length}x Masuk Semua
                  </span>
                </div>
                <div className="grid grid-cols-4 gap-3 pt-3">
                  <div>
                    <div className="text-xs text-sky-700 font-semibold">Sakit</div>
                    <div className="text-lg font-bold font-mono tabular-nums text-slate-900">
                      {yearlyAbsencesSem1.filter((a) => a.status === 'Sakit').length}
                    </div>
                  </div>
                  <div>
                    <div className="text-xs text-amber-700 font-semibold">Izin</div>
                    <div className="text-lg font-bold font-mono tabular-nums text-slate-900">
                      {yearlyAbsencesSem1.filter((a) => a.status === 'Izin').length}
                    </div>
                  </div>
                  <div>
                    <div className="text-xs text-rose-700 font-semibold">Alpha</div>
                    <div className="text-lg font-bold font-mono tabular-nums text-slate-900">
                      {yearlyAbsencesSem1.filter((a) => a.status === 'Alpha').length}
                    </div>
                  </div>
                  <div>
                    <div className="text-xs text-indigo-700 font-semibold">Total</div>
                    <div className="text-lg font-bold font-mono tabular-nums text-indigo-950">
                      {yearlyAbsencesSem1.length}
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div className="bg-gradient-to-br from-emerald-50/90 via-white to-teal-50/60 border border-emerald-200/80 rounded-2xl overflow-hidden shadow-xs">
              <div className="h-1.5 bg-gradient-to-r from-emerald-500 to-teal-500" />
              <div className="p-5">
                <div className="flex items-center justify-between gap-2 pb-3 border-b border-emerald-100">
                  <div>
                    <h4 className="text-sm font-bold text-slate-900">
                      Semester 2 (Januari – Juni {semesterRange.endYear})
                    </h4>
                    <p className="text-xs text-slate-500 mt-0.5">
                      Periode {semesterRange.sem2Start} s/d {semesterRange.sem2End}
                    </p>
                  </div>
                  <span className="text-xs font-mono tabular-nums font-semibold text-emerald-700 whitespace-nowrap">
                    {yearlyFullSem2.length}x Masuk Semua
                  </span>
                </div>
                <div className="grid grid-cols-4 gap-3 pt-3">
                  <div>
                    <div className="text-xs text-sky-700 font-semibold">Sakit</div>
                    <div className="text-lg font-bold font-mono tabular-nums text-slate-900">
                      {yearlyAbsencesSem2.filter((a) => a.status === 'Sakit').length}
                    </div>
                  </div>
                  <div>
                    <div className="text-xs text-amber-700 font-semibold">Izin</div>
                    <div className="text-lg font-bold font-mono tabular-nums text-slate-900">
                      {yearlyAbsencesSem2.filter((a) => a.status === 'Izin').length}
                    </div>
                  </div>
                  <div>
                    <div className="text-xs text-rose-700 font-semibold">Alpha</div>
                    <div className="text-lg font-bold font-mono tabular-nums text-slate-900">
                      {yearlyAbsencesSem2.filter((a) => a.status === 'Alpha').length}
                    </div>
                  </div>
                  <div>
                    <div className="text-xs text-emerald-700 font-semibold">Total</div>
                    <div className="text-lg font-bold font-mono tabular-nums text-emerald-950">
                      {yearlyAbsencesSem2.length}
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          {/* Tabel Rekap Tahunan Per Siswa */}
          <div className="bg-white border border-violet-100 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1.5 bg-gradient-to-r from-violet-500 via-indigo-500 to-emerald-500" />
            <div className="px-6 py-4 bg-gradient-to-r from-violet-50/70 via-white to-indigo-50/50 border-b border-violet-100 flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 className="text-base font-semibold text-slate-900">
                  Rekap Absensi Tahunan — Tahun Ajaran {selectedAcademicYear}
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Semester 1 (Juli–Desember {semesterRange.startYear}) & Semester 2 (Januari–Juni{' '}
                  {semesterRange.endYear}) • {yearlyRecap.length} siswa aktif
                </p>
              </div>
              <button
                type="button"
                onClick={handleExportYearlyCsv}
                className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-violet-800 bg-violet-50 hover:bg-violet-100 border border-violet-200 rounded-xl transition-colors whitespace-nowrap shrink-0 cursor-pointer"
              >
                <Download className="w-3.5 h-3.5" />
                Unduh CSV Tahunan
              </button>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-violet-100 bg-slate-50/80 text-xs font-semibold text-slate-700">
                    <th rowSpan={2} className="py-2.5 px-4 text-left border-r border-slate-200 w-12">
                      No
                    </th>
                    <th rowSpan={2} className="py-2.5 px-4 text-left border-r border-slate-200">
                      NIS
                    </th>
                    <th rowSpan={2} className="py-2.5 px-4 text-left border-r border-slate-200">
                      Nama Siswa
                    </th>
                    <th rowSpan={2} className="py-2.5 px-4 text-left border-r border-slate-200">
                      Kelas
                    </th>
                    {semesterFilter !== 'sem2' && (
                      <th
                        colSpan={4}
                        className="py-2 px-3 text-center border-r border-slate-200 bg-blue-100/70 text-blue-950"
                      >
                        Semester 1 (Jul–Des {semesterRange.startYear})
                      </th>
                    )}
                    {semesterFilter !== 'sem1' && (
                      <th
                        colSpan={4}
                        className="py-2 px-3 text-center border-r border-slate-200 bg-emerald-100/70 text-emerald-950"
                      >
                        Semester 2 (Jan–Jun {semesterRange.endYear})
                      </th>
                    )}
                    {semesterFilter === 'all' && (
                      <th colSpan={4} className="py-2 px-3 text-center bg-indigo-600 text-white">
                        Total Tahunan ({selectedAcademicYear})
                      </th>
                    )}
                  </tr>
                  <tr className="border-b border-slate-200 bg-slate-50 text-xs font-semibold text-slate-600">
                    {semesterFilter !== 'sem2' && (
                      <>
                        <th className="py-2 px-2.5 text-right bg-blue-50/60 text-sky-700">S</th>
                        <th className="py-2 px-2.5 text-right bg-blue-50/60 text-amber-700">I</th>
                        <th className="py-2 px-2.5 text-right bg-blue-50/60 text-rose-700">A</th>
                        <th className="py-2 px-3 text-right border-r border-slate-200 bg-blue-50/90 text-blue-950">
                          Jml
                        </th>
                      </>
                    )}
                    {semesterFilter !== 'sem1' && (
                      <>
                        <th className="py-2 px-2.5 text-right bg-emerald-50/60 text-sky-700">S</th>
                        <th className="py-2 px-2.5 text-right bg-emerald-50/60 text-amber-700">I</th>
                        <th className="py-2 px-2.5 text-right bg-emerald-50/60 text-rose-700">A</th>
                        <th className="py-2 px-3 text-right border-r border-slate-200 bg-emerald-50/90 text-emerald-950">
                          Jml
                        </th>
                      </>
                    )}
                    {semesterFilter === 'all' && (
                      <>
                        <th className="py-2 px-2.5 text-right bg-indigo-50/80 text-sky-700">S</th>
                        <th className="py-2 px-2.5 text-right bg-indigo-50/80 text-amber-700">I</th>
                        <th className="py-2 px-2.5 text-right bg-indigo-50/80 text-rose-700">A</th>
                        <th className="py-2 px-4 text-right bg-indigo-100/80 text-indigo-950">
                          Total
                        </th>
                      </>
                    )}
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {yearlyRecap.map((row, idx) => (
                    <tr key={row.student.id} className="hover:bg-violet-50/30 transition-colors">
                      <td className="py-3 px-4 font-mono tabular-nums text-slate-500 border-r border-slate-100">
                        {idx + 1}
                      </td>
                      <td className="py-3 px-4 font-mono tabular-nums text-slate-600 border-r border-slate-100">
                        {row.student.nis}
                      </td>
                      <td className="py-3 px-4 font-semibold text-slate-900 border-r border-slate-100 whitespace-nowrap">
                        {row.student.name}
                      </td>
                      <td className="py-3 px-4 text-slate-600 border-r border-slate-100 whitespace-nowrap">
                        {row.className}
                      </td>
                      {semesterFilter !== 'sem2' && (
                        <>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-sky-700">
                            {row.sem1.sakit}
                          </td>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-amber-700">
                            {row.sem1.izin}
                          </td>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-rose-700">
                            {row.sem1.alpha}
                          </td>
                          <td className="py-3 px-3 text-right font-mono tabular-nums font-semibold text-blue-900 bg-blue-50/30 border-r border-slate-100">
                            {row.sem1.total}
                          </td>
                        </>
                      )}
                      {semesterFilter !== 'sem1' && (
                        <>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-sky-700">
                            {row.sem2.sakit}
                          </td>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-amber-700">
                            {row.sem2.izin}
                          </td>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-rose-700">
                            {row.sem2.alpha}
                          </td>
                          <td className="py-3 px-3 text-right font-mono tabular-nums font-semibold text-emerald-900 bg-emerald-50/30 border-r border-slate-100">
                            {row.sem2.total}
                          </td>
                        </>
                      )}
                      {semesterFilter === 'all' && (
                        <>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-sky-700 font-medium">
                            {row.total.sakit}
                          </td>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-amber-700 font-medium">
                            {row.total.izin}
                          </td>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-rose-700 font-medium">
                            {row.total.alpha}
                          </td>
                          <td className="py-3 px-4 text-right font-mono tabular-nums font-bold text-indigo-950 bg-indigo-50/40">
                            {row.total.total}
                          </td>
                        </>
                      )}
                    </tr>
                  ))}
                  {yearlyRecap.length === 0 && (
                    <tr>
                      <td
                        colSpan={semesterFilter === 'all' ? 16 : 8}
                        className="py-12 text-center text-sm text-slate-500"
                      >
                        Tidak ada data siswa yang sesuai dengan filter.
                      </td>
                    </tr>
                  )}
                </tbody>
                {yearlyRecap.length > 0 && (
                  <tfoot>
                    <tr className="border-t border-violet-200 bg-violet-50/50 font-semibold text-xs text-slate-800">
                      <td colSpan={4} className="py-3 px-4 text-right border-r border-slate-200">
                        Total Keseluruhan
                      </td>
                      {semesterFilter !== 'sem2' && (
                        <>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-sky-700">
                            {yearlyTotals.sem1.sakit}
                          </td>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-amber-700">
                            {yearlyTotals.sem1.izin}
                          </td>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-rose-700">
                            {yearlyTotals.sem1.alpha}
                          </td>
                          <td className="py-3 px-3 text-right font-mono tabular-nums text-blue-950 border-r border-slate-200">
                            {yearlyTotals.sem1.total}
                          </td>
                        </>
                      )}
                      {semesterFilter !== 'sem1' && (
                        <>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-sky-700">
                            {yearlyTotals.sem2.sakit}
                          </td>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-amber-700">
                            {yearlyTotals.sem2.izin}
                          </td>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-rose-700">
                            {yearlyTotals.sem2.alpha}
                          </td>
                          <td className="py-3 px-3 text-right font-mono tabular-nums text-emerald-950 border-r border-slate-200">
                            {yearlyTotals.sem2.total}
                          </td>
                        </>
                      )}
                      {semesterFilter === 'all' && (
                        <>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-sky-700">
                            {yearlyTotals.total.sakit}
                          </td>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-amber-700">
                            {yearlyTotals.total.izin}
                          </td>
                          <td className="py-3 px-2.5 text-right font-mono tabular-nums text-rose-700">
                            {yearlyTotals.total.alpha}
                          </td>
                          <td className="py-3 px-4 text-right font-mono tabular-nums font-bold text-indigo-950">
                            {yearlyTotals.total.total}
                          </td>
                        </>
                      )}
                    </tr>
                  </tfoot>
                )}
              </table>
            </div>
          </div>

          {/* Ringkasan Kelas Masuk Semua Per Semester */}
          <div className="bg-white border border-emerald-100 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1 bg-gradient-to-r from-blue-500 to-emerald-500" />
            <div className="px-6 py-4 bg-gradient-to-r from-blue-50/60 via-white to-emerald-50/60 border-b border-emerald-100">
              <h3 className="text-base font-semibold text-slate-900">
                Rekap Kelas Masuk Semua Per Semester — Tahun Ajaran {selectedAcademicYear}
              </h3>
              <p className="text-xs text-slate-500 mt-0.5">
                Jumlah hari kelas tercatat hadir 100% pada Semester 1 dan Semester 2
              </p>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-emerald-100 bg-gradient-to-r from-blue-50/60 via-white to-emerald-50/60 text-left text-xs font-semibold text-slate-700">
                    <th className="py-3 px-6">Kelas</th>
                    <th className="py-3 px-4 text-right text-blue-900">
                      Semester 1 (Jul–Des {semesterRange.startYear})
                    </th>
                    <th className="py-3 px-4 text-right text-emerald-900">
                      Semester 2 (Jan–Jun {semesterRange.endYear})
                    </th>
                    <th className="py-3 px-6 text-right text-indigo-950">Total Setahun</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {yearlyFullByClass.map((row) => (
                    <tr key={row.cls.id} className="hover:bg-emerald-50/30 transition-colors">
                      <td className="py-3 px-6 font-semibold text-slate-900">{row.cls.name}</td>
                      <td className="py-3 px-4 text-right font-mono tabular-nums text-blue-700 font-medium">
                        {row.sem1Count} hari
                      </td>
                      <td className="py-3 px-4 text-right font-mono tabular-nums text-emerald-700 font-medium">
                        {row.sem2Count} hari
                      </td>
                      <td className="py-3 px-6 text-right font-mono tabular-nums font-bold text-indigo-950">
                        {row.totalCount} hari
                      </td>
                    </tr>
                  ))}
                  {yearlyFullByClass.length === 0 && (
                    <tr>
                      <td colSpan={4} className="py-10 text-center text-sm text-slate-500">
                        Belum ada data kelas.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* TAB 8: INPUT SISWA MBOLOS */}
      {section === 'mbolos-input' && (
        <div className="space-y-6">
          <form
            onSubmit={handleSaveTruancy}
            className="bg-white border border-rose-100 rounded-2xl overflow-hidden shadow-xs"
          >
            <div className="h-1.5 bg-gradient-to-r from-rose-500 via-red-500 to-orange-500" />
            <div className="p-6 space-y-4">
              <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div className="flex items-center gap-2.5">
                  <div className="w-8 h-8 rounded-lg bg-rose-100/80 text-rose-700 flex items-center justify-center shrink-0">
                    <AlertTriangle className="w-4 h-4" />
                  </div>
                  <h3 className="text-base font-semibold text-slate-900">
                    {editingTruancyId ? 'Edit Catatan Siswa Mbolos' : 'Catat Siswa Mbolos Jam Pelajaran'}
                  </h3>
                </div>
                <span className="text-xs text-slate-500">
                  Tidak menimpa data Sakit / Izin / Alpha pagi
                </span>
              </div>

              {mbolosError && (
                <div className="text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg p-3">
                  {mbolosError}
                </div>
              )}
              {mbolosSuccess && (
                <div className="text-xs text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-lg p-3">
                  {mbolosSuccess}
                </div>
              )}
              {(editingTruancyId || existingTruancyForSelection) && (
                <div className="text-xs text-amber-900 bg-amber-50 border border-amber-200 rounded-lg p-3 flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <span className="font-semibold">
                      {editingTruancyId ? 'Mode Perbaikan: ' : 'Catatan Jam Sama Sudah Ada: '}
                    </span>
                    {existingTruancyForSelection ? (
                      <>
                        Siswa ini sudah tercatat mbolos pada{' '}
                        <span className="font-semibold">{existingTruancyForSelection.hourSlot}</span>{' '}
                        tanggal <span className="font-mono">{mbolosDate}</span>. Menyimpan akan memperbarui catatan lama tersebut.
                      </>
                    ) : (
                      'Menyimpan akan memperbarui data mbolos yang sedang diedit.'
                    )}
                  </div>
                  <div className="flex items-center gap-2 shrink-0">
                    {existingTruancyForSelection && !editingTruancyId && (
                      <button
                        type="button"
                        onClick={() => handleEditTruancy(existingTruancyForSelection)}
                        className="px-2.5 py-1 text-xs font-semibold text-amber-900 bg-white border border-amber-300 hover:bg-amber-100 rounded-md cursor-pointer"
                      >
                        Muat Data Lama
                      </button>
                    )}
                    {editingTruancyId && (
                      <button
                        type="button"
                        onClick={() => {
                          setEditingTruancyId(null);
                          setMbolosNote('');
                        }}
                        className="px-2.5 py-1 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-md cursor-pointer"
                      >
                        Batal Edit
                      </button>
                    )}
                  </div>
                </div>
              )}

              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-4">
                <div className="lg:col-span-2">
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    Tanggal
                  </label>
                  <input
                    type="date"
                    required
                    value={mbolosDate}
                    onChange={(e) => setMbolosDate(e.target.value)}
                    className="w-full px-3 py-2 text-sm font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-rose-500"
                  />
                </div>

                <div className="lg:col-span-2">
                  <label
                    htmlFor="mbolos-grade-level"
                    className="block text-xs font-semibold text-slate-700 mb-1.5"
                  >
                    <span className="inline-flex items-center gap-1.5">
                      <span>Kelas Tingkat</span>
                      {lockClassSelection && (
                        <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                          <Lock className="w-2.5 h-2.5" />
                          Terkunci
                        </span>
                      )}
                    </span>
                  </label>
                  <select
                    id="mbolos-grade-level"
                    value={effectiveMbolosGradeLevel}
                    disabled={lockClassSelection}
                    onChange={(e) => {
                      setMbolosGradeLevel(e.target.value);
                      setMbolosClassId('');
                      setMbolosStudentId('');
                    }}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-rose-500"
                  >
                    {gradeLevelOptions.map((lvl) => (
                      <option key={lvl} value={lvl}>
                        {lvl}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="lg:col-span-3">
                  <label
                    htmlFor="mbolos-class-id"
                    className="block text-xs font-semibold text-slate-700 mb-1.5"
                  >
                    <span className="inline-flex items-center gap-1.5">
                      <span>Pilih Kelas</span>
                      {lockClassSelection && (
                        <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                          <Lock className="w-2.5 h-2.5" />
                          Terkunci
                        </span>
                      )}
                    </span>
                  </label>
                  <select
                    id="mbolos-class-id"
                    value={effectiveMbolosClassId}
                    disabled={lockClassSelection || mbolosClassesByGrade.length === 0}
                    onChange={(e) => {
                      setMbolosClassId(e.target.value);
                      setMbolosStudentId('');
                    }}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-rose-500"
                  >
                    {mbolosClassesByGrade.map((c) => (
                      <option key={c.id} value={c.id}>
                        {c.name}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="lg:col-span-5">
                  <label
                    htmlFor="mbolos-student-id"
                    className="block text-xs font-semibold text-slate-700 mb-1.5"
                  >
                    Nama Siswa
                  </label>
                  <select
                    id="mbolos-student-id"
                    value={effectiveMbolosStudentId}
                    onChange={(e) => setMbolosStudentId(e.target.value)}
                    disabled={mbolosStudentsInClass.length === 0}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-rose-500"
                  >
                    {mbolosStudentsInClass.length === 0 ? (
                      <option value="">Belum ada siswa aktif di kelas ini</option>
                    ) : (
                      mbolosStudentsInClass.map((s) => (
                        <option key={s.id} value={s.id}>
                          {s.name} ({s.nis})
                        </option>
                      ))
                    )}
                  </select>
                </div>
              </div>

              <div className="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
                <div className="lg:col-span-5 space-y-2">
                  <label
                    htmlFor="mbolos-hour-slot"
                    className="block text-xs font-semibold text-slate-700"
                  >
                    Jam Pelajaran yang Ditinggalkan
                  </label>
                  <input
                    id="mbolos-hour-slot"
                    type="text"
                    required
                    value={mbolosHourSlot}
                    onChange={(e) => setMbolosHourSlot(e.target.value)}
                    placeholder="Contoh: Jam ke 3-4, Setelah Istirahat..."
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-rose-500"
                  />
                  <div className="flex flex-wrap gap-1.5">
                    {MBOLOS_HOUR_PRESETS.map((preset) => (
                      <button
                        key={preset}
                        type="button"
                        onClick={() => setMbolosHourSlot(preset)}
                        className={`px-2.5 py-1 text-[11px] font-semibold rounded-lg border transition-colors cursor-pointer ${
                          mbolosHourSlot.trim().toLowerCase() === preset.toLowerCase()
                            ? 'bg-rose-600 text-white border-rose-600'
                            : 'bg-rose-50/70 text-rose-800 border-rose-200 hover:bg-rose-100'
                        }`}
                      >
                        {preset}
                      </button>
                    ))}
                  </div>
                </div>

                <div className="lg:col-span-3">
                  <label
                    htmlFor="mbolos-subject"
                    className="block text-xs font-semibold text-slate-700 mb-1.5"
                  >
                    Mata Pelajaran
                  </label>
                  <select
                    id="mbolos-subject"
                    value={mbolosSubject}
                    onChange={(e) => setMbolosSubject(e.target.value)}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-rose-500"
                  >
                    <option value="">-- Pilih Mata Pelajaran (Opsional) --</option>
                    {mbolosSubjectOptions.map((sub) => (
                      <option key={sub.key} value={sub.name}>
                        {sub.label}
                      </option>
                    ))}
                    {mbolosSubject &&
                      !mbolosSubjectOptions.some(
                        (sub) => sub.name.toLowerCase() === mbolosSubject.trim().toLowerCase()
                      ) && <option value={mbolosSubject}>{mbolosSubject}</option>}
                  </select>
                </div>

                <div className="lg:col-span-4">
                  <label
                    htmlFor="mbolos-recorded-by"
                    className="block text-xs font-semibold text-slate-700 mb-1.5"
                  >
                    Pelapor / Guru Pengajar
                  </label>
                  <input
                    id="mbolos-recorded-by"
                    type="text"
                    value={mbolosRecordedBy}
                    onChange={(e) => setMbolosRecordedBy(e.target.value)}
                    placeholder="Kosongkan untuk memakai nama akun login"
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-rose-500"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 lg:grid-cols-12 gap-4 items-end">
                <div className="lg:col-span-9">
                  <label
                    htmlFor="mbolos-note"
                    className="block text-xs font-semibold text-slate-700 mb-1.5"
                  >
                    Lokasi Ditemukan / Keterangan
                  </label>
                  <input
                    id="mbolos-note"
                    type="text"
                    value={mbolosNote}
                    onChange={(e) => setMbolosNote(e.target.value)}
                    placeholder="Misal: Ditemukan di kantin saat KBM berlangsung, keluar area sekolah..."
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-rose-500"
                  />
                </div>

                <div className="lg:col-span-3">
                  <button
                    type="submit"
                    disabled={mbolosSaving || !effectiveMbolosStudentId}
                    className="w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-700 hover:to-red-700 disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer"
                  >
                    {editingTruancyId || existingTruancyForSelection ? (
                      <RefreshCw className="w-4 h-4" />
                    ) : (
                      <Plus className="w-4 h-4" />
                    )}
                    {mbolosSaving
                      ? 'Menyimpan...'
                      : editingTruancyId || existingTruancyForSelection
                      ? 'Perbarui Catatan Mbolos'
                      : 'Simpan Siswa Mbolos'}
                  </button>
                </div>
              </div>
            </div>
          </form>

          {/* Daftar Riwayat Siswa Mbolos */}
          <div className="bg-white border border-rose-100 rounded-2xl overflow-hidden shadow-xs">
            <div className="px-6 py-4 bg-gradient-to-r from-rose-50/70 via-white to-orange-50/50 border-b border-rose-100 flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 className="text-base font-semibold text-slate-900">
                  Riwayat Catatan Siswa Mbolos
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Menampilkan {filteredTruanciesList.length} catatan kejadian mbolos jam pelajaran
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-2.5">
                <button
                  type="button"
                  onClick={() => onNavigateSection?.('mbolos-harian')}
                  className="text-xs font-semibold text-rose-700 hover:text-rose-800 hover:underline whitespace-nowrap shrink-0 cursor-pointer"
                >
                  Buka Rekap Harian →
                </button>
                {isAdmin && (
                  <button
                    type="button"
                    onClick={() => {
                      setMbolosError('');
                      setConfirmDeleteAllTruancies(true);
                    }}
                    disabled={truancies.length === 0 || deletingAllTruancies}
                    className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-xl shadow-xs transition-colors whitespace-nowrap shrink-0 cursor-pointer"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                    Hapus Semua
                  </button>
                )}
              </div>
            </div>

            <div className="p-4 sm:px-6 bg-slate-50/80 border-b border-rose-100/80">
              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                <div className="lg:col-span-3">
                  <label
                    htmlFor="list-mbolos-grade"
                    className="block text-xs font-semibold text-slate-700 mb-1"
                  >
                    <span className="inline-flex items-center gap-1.5">
                      <span>1. Pilih Kelas Tingkat</span>
                      {lockClassSelection && (
                        <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                          <Lock className="w-2.5 h-2.5" />
                          Terkunci
                        </span>
                      )}
                    </span>
                  </label>
                  <select
                    id="list-mbolos-grade"
                    value={effectiveListMbolosGradeLevel}
                    disabled={lockClassSelection}
                    onChange={(e) => {
                      setListMbolosGradeLevel(e.target.value);
                      setListMbolosClassId('ALL');
                    }}
                    className="w-full px-3 py-2 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-rose-500"
                  >
                    {gradeLevelOptions.map((lvl) => (
                      <option key={lvl} value={lvl}>
                        {lvl}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="lg:col-span-3">
                  <label
                    htmlFor="list-mbolos-class"
                    className="block text-xs font-semibold text-slate-700 mb-1"
                  >
                    <span className="inline-flex items-center gap-1.5">
                      <span>2. Pilih Kelas</span>
                      {lockClassSelection && (
                        <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                          <Lock className="w-2.5 h-2.5" />
                          Terkunci
                        </span>
                      )}
                    </span>
                  </label>
                  <select
                    id="list-mbolos-class"
                    value={effectiveListMbolosClassId}
                    disabled={lockClassSelection || listMbolosClassesByGrade.length === 0}
                    onChange={(e) => setListMbolosClassId(e.target.value)}
                    className="w-full px-3 py-2 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-rose-500"
                  >
                    {!lockClassSelection && <option value="ALL">Semua Kelas</option>}
                    {listMbolosClassesByGrade.map((c) => (
                      <option key={c.id} value={c.id}>
                        {c.name}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="lg:col-span-2">
                  <label
                    htmlFor="list-mbolos-date"
                    className="block text-xs font-semibold text-slate-700 mb-1"
                  >
                    Tanggal
                  </label>
                  <input
                    id="list-mbolos-date"
                    type="date"
                    value={listMbolosDate}
                    onChange={(e) => setListMbolosDate(e.target.value)}
                    className="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-rose-500"
                  />
                </div>

                <div className="lg:col-span-4 flex items-center gap-1.5">
                  <div className="relative flex-1">
                    <Search className="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                    <input
                      type="text"
                      value={listMbolosSearch}
                      onChange={(e) => setListMbolosSearch(e.target.value)}
                      placeholder="Cari nama, NIS, jam pelajaran, mapel..."
                      className="w-full pl-8 pr-2.5 py-2 text-xs border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-rose-500"
                    />
                  </div>
                  {isMbolosListFiltered && (
                    <button
                      type="button"
                      onClick={() => {
                        if (!lockClassSelection) {
                          setListMbolosGradeLevel(gradeLevelOptions[0] || '');
                          setListMbolosClassId('ALL');
                        }
                        setListMbolosDate('');
                        setListMbolosSearch('');
                      }}
                      title="Reset semua filter"
                      className="p-2 text-xs font-medium text-slate-500 hover:text-slate-800 hover:bg-slate-200/70 border border-slate-300 rounded-lg bg-white transition-colors cursor-pointer shrink-0"
                    >
                      <X className="w-3.5 h-3.5" />
                    </button>
                  )}
                </div>
              </div>
            </div>

            {confirmDeleteAllTruancies && isAdmin && (
              <div className="m-4 mb-0 bg-rose-50 border border-rose-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div className="text-xs text-rose-900">
                  <span className="font-bold">Konfirmasi Hapus Semua Catatan Mbolos: </span>
                  Seluruh {truancies.length} catatan siswa mbolos akan dihapus dan dapat dipulihkan dari Arsip Data Terhapus.
                </div>
                <div className="flex items-center gap-2 shrink-0">
                  <button
                    type="button"
                    onClick={() => setConfirmDeleteAllTruancies(false)}
                    disabled={deletingAllTruancies}
                    className="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer"
                  >
                    Batal
                  </button>
                  <button
                    type="button"
                    onClick={() => void handleDeleteAllTruancies()}
                    disabled={deletingAllTruancies}
                    className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-lg cursor-pointer"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                    {deletingAllTruancies ? 'Menghapus...' : 'Ya, Hapus Semua'}
                  </button>
                </div>
              </div>
            )}

            <div className="overflow-x-auto max-h-[540px] overflow-y-auto">
              <table className="w-full text-sm">
                <thead className="sticky top-0 z-10">
                  <tr className="border-b border-rose-100 bg-gradient-to-r from-rose-50 via-white to-orange-50 text-left text-xs font-semibold text-slate-700">
                    <th className="py-3 px-6">Tanggal</th>
                    <th className="py-3 px-4">Siswa</th>
                    <th className="py-3 px-4">Kelas</th>
                    <th className="py-3 px-4">Jam Pelajaran</th>
                    <th className="py-3 px-4">Mata Pelajaran</th>
                    <th className="py-3 px-4">Keterangan & Pelapor</th>
                    <th className="py-3 px-6 text-right">Aksi</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {filteredTruanciesList.map((item) => {
                    const stu = students.find((s) => s.id === item.studentId);
                    const cls = classes.find((c) => c.id === item.classId);
                    return (
                      <tr key={item.id} className="hover:bg-rose-50/40 transition-colors">
                        <td className="py-3.5 px-6 font-mono tabular-nums text-xs text-slate-600 whitespace-nowrap">
                          {item.date}
                        </td>
                        <td className="py-3.5 px-4">
                          <div className="font-semibold text-slate-900">
                            {stu?.name || 'Siswa Dihapus'}
                          </div>
                          <div className="text-xs font-mono text-slate-500">{stu?.nis || '—'}</div>
                        </td>
                        <td className="py-3.5 px-4 text-slate-600 whitespace-nowrap">
                          {cls?.name || '—'}
                        </td>
                        <td className="py-3.5 px-4 whitespace-nowrap">
                          <span className="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-rose-50 text-rose-800 border border-rose-200">
                            {item.hourSlot}
                          </span>
                        </td>
                        <td className="py-3.5 px-4 text-xs font-medium text-slate-700 whitespace-nowrap">
                          {item.subject || '—'}
                        </td>
                        <td className="py-3.5 px-4 text-xs text-slate-600">
                          <div>{item.note || '—'}</div>
                          {item.recordedBy && (
                            <div className="text-[11px] text-slate-400 mt-0.5">
                              Pelapor: {item.recordedBy}
                            </div>
                          )}
                        </td>
                        <td className="py-3.5 px-6 text-right">
                          {confirmDeleteTruancyId === item.id ? (
                            <div className="inline-flex items-center justify-end gap-1.5">
                              <button
                                type="button"
                                disabled={deletingTruancyId === item.id}
                                onClick={() => void handleDeleteTruancy(item.id)}
                                className="px-2.5 py-1 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-md transition-colors cursor-pointer whitespace-nowrap"
                              >
                                {deletingTruancyId === item.id ? 'Menghapus...' : 'Ya, Hapus'}
                              </button>
                              <button
                                type="button"
                                disabled={deletingTruancyId === item.id}
                                onClick={() => setConfirmDeleteTruancyId(null)}
                                className="px-2.5 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 disabled:opacity-50 rounded-md transition-colors cursor-pointer"
                              >
                                Batal
                              </button>
                            </div>
                          ) : (
                            <div className="inline-flex items-center justify-end gap-1">
                              <button
                                type="button"
                                onClick={() => {
                                  setConfirmDeleteTruancyId(null);
                                  handleEditTruancy(item);
                                }}
                                title="Edit catatan mbolos"
                                className="p-1.5 text-amber-700 hover:bg-amber-50 rounded-lg transition-colors cursor-pointer"
                              >
                                <Edit3 className="w-4 h-4" />
                              </button>
                              <button
                                type="button"
                                onClick={() => {
                                  setMbolosError('');
                                  setConfirmDeleteTruancyId(item.id);
                                }}
                                title="Hapus catatan"
                                className="p-1.5 text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer"
                              >
                                <Trash2 className="w-4 h-4" />
                              </button>
                            </div>
                          )}
                        </td>
                      </tr>
                    );
                  })}
                  {filteredTruanciesList.length === 0 && (
                    <tr>
                      <td colSpan={7} className="py-12 text-center text-sm text-slate-500">
                        Belum ada catatan siswa mbolos untuk filter ini.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* TAB 9: REKAP MBOLOS HARIAN */}
      {section === 'mbolos-harian' && (
        <div className="space-y-6">
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div className="bg-gradient-to-br from-rose-50/90 via-white to-red-50/60 border border-rose-200/80 rounded-2xl overflow-hidden shadow-xs">
              <div className="h-1.5 bg-gradient-to-r from-rose-500 to-red-500" />
              <div className="px-5 py-4">
                <div className="text-xs font-semibold text-rose-700">Total Kejadian Hari Ini</div>
                <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
                  {dailyMbolosStats.totalEvents}
                </div>
              </div>
            </div>
            <div className="bg-gradient-to-br from-orange-50/90 via-white to-amber-50/60 border border-orange-200/80 rounded-2xl overflow-hidden shadow-xs">
              <div className="h-1.5 bg-gradient-to-r from-orange-500 to-amber-500" />
              <div className="px-5 py-4">
                <div className="text-xs font-semibold text-orange-700">Siswa Terlibat</div>
                <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
                  {dailyMbolosStats.uniqueStudents}
                </div>
              </div>
            </div>
            <div className="bg-gradient-to-br from-sky-50/90 via-white to-indigo-50/60 border border-sky-200/80 rounded-2xl overflow-hidden shadow-xs">
              <div className="h-1.5 bg-gradient-to-r from-sky-500 to-indigo-500" />
              <div className="px-5 py-4">
                <div className="text-xs font-semibold text-sky-700">Kelas Terdampak</div>
                <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
                  {dailyMbolosStats.uniqueClasses}
                </div>
              </div>
            </div>
            <div className="bg-gradient-to-br from-violet-50/90 via-white to-fuchsia-50/60 border border-violet-200/80 rounded-2xl overflow-hidden shadow-xs">
              <div className="h-1.5 bg-gradient-to-r from-violet-500 to-fuchsia-500" />
              <div className="px-5 py-4">
                <div className="text-xs font-semibold text-violet-700">Mapel Terbanyak</div>
                <div className="text-sm font-bold text-slate-900 mt-1.5 truncate" title={dailyMbolosStats.topSubject}>
                  {dailyMbolosStats.topSubjectCount > 0
                    ? `${dailyMbolosStats.topSubject} (${dailyMbolosStats.topSubjectCount}x)`
                    : '—'}
                </div>
              </div>
            </div>
          </div>

          <div className="bg-white border border-rose-100 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1.5 bg-gradient-to-r from-rose-500 via-red-500 to-orange-500" />
            <div className="px-6 py-4 bg-gradient-to-r from-rose-50/70 via-white to-orange-50/50 border-b border-rose-100 flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 className="text-base font-semibold text-slate-900">
                  Daftar Siswa Mbolos — {formatFullIndoDate(statusDate)}
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  {dailyTruancies.length} kejadian tercatat pada tanggal pantauan ini
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-2 print:hidden">
                <button
                  type="button"
                  onClick={handleExportMbolosDailyCsv}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-rose-800 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-xl transition-colors cursor-pointer"
                >
                  <Download className="w-3.5 h-3.5" />
                  Unduh CSV
                </button>
                <button
                  type="button"
                  onClick={handleExportMbolosDailyExcel}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl transition-colors cursor-pointer"
                >
                  <FileSpreadsheet className="w-3.5 h-3.5" />
                  Unduh Excel
                </button>
                <button
                  type="button"
                  onClick={() => window.print()}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-xl transition-colors cursor-pointer"
                >
                  <Printer className="w-3.5 h-3.5" />
                  Cetak
                </button>
              </div>
            </div>
            <div className="overflow-x-auto max-h-[520px] overflow-y-auto">
              <table className="w-full text-sm">
                <thead className="sticky top-0 z-10">
                  <tr className="border-b border-rose-100 bg-slate-50 text-left text-xs font-semibold text-slate-700">
                    <th className="py-3 px-4 w-12">No</th>
                    <th className="py-3 px-4">NIS</th>
                    <th className="py-3 px-4">Nama Siswa</th>
                    <th className="py-3 px-4">Kelas</th>
                    <th className="py-3 px-4">Jam Pelajaran</th>
                    <th className="py-3 px-4">Mata Pelajaran</th>
                    <th className="py-3 px-4">Keterangan</th>
                    <th className="py-3 px-4">Pelapor</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {dailyTruancies.map((item, idx) => {
                    const stu = students.find((s) => s.id === item.studentId);
                    const cls = classes.find((c) => c.id === item.classId);
                    return (
                      <tr key={item.id} className="hover:bg-rose-50/30 transition-colors">
                        <td className="py-3 px-4 font-mono tabular-nums text-slate-500">{idx + 1}</td>
                        <td className="py-3 px-4 font-mono tabular-nums text-slate-600">{stu?.nis || '—'}</td>
                        <td className="py-3 px-4 font-semibold text-slate-900 whitespace-nowrap">
                          {stu?.name || 'Siswa Dihapus'}
                        </td>
                        <td className="py-3 px-4 text-slate-600 whitespace-nowrap">{cls?.name || '—'}</td>
                        <td className="py-3 px-4 whitespace-nowrap">
                          <span className="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-rose-50 text-rose-800 border border-rose-200">
                            {item.hourSlot}
                          </span>
                        </td>
                        <td className="py-3 px-4 text-xs text-slate-700">{item.subject || '—'}</td>
                        <td className="py-3 px-4 text-xs text-slate-600">{item.note || '—'}</td>
                        <td className="py-3 px-4 text-xs text-slate-500 whitespace-nowrap">{item.recordedBy || '—'}</td>
                      </tr>
                    );
                  })}
                  {dailyTruancies.length === 0 && (
                    <tr>
                      <td colSpan={8} className="py-12 text-center text-sm text-slate-500">
                        Nihil kejadian siswa mbolos pada tanggal {formatFullIndoDate(statusDate)}.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>

          {/* Ringkasan Mbolos Harian Per Kelas */}
          <div className="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
            <div className="px-6 py-4 bg-slate-50/80 border-b border-slate-200">
              <h3 className="text-base font-semibold text-slate-900">
                Ringkasan Mbolos Per Kelas ({formatFullIndoDate(statusDate)})
              </h3>
            </div>
            <div className="overflow-x-auto max-h-[420px] overflow-y-auto">
              <table className="w-full text-sm">
                <thead className="sticky top-0 z-10">
                  <tr className="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold text-slate-700">
                    <th className="py-3 px-6">Kelas</th>
                    <th className="py-3 px-4 text-right">Siswa Aktif</th>
                    <th className="py-3 px-4 text-right">Jumlah Kejadian</th>
                    <th className="py-3 px-4 text-right">Siswa Terlibat</th>
                    <th className="py-3 px-6">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {dailyMbolosByClass.map((row) => (
                    <tr key={row.cls.id} className="hover:bg-slate-50/70 transition-colors">
                      <td className="py-3 px-6 font-semibold text-slate-900">{row.cls.name}</td>
                      <td className="py-3 px-4 text-right font-mono tabular-nums text-slate-600">{row.activeCount}</td>
                      <td className="py-3 px-4 text-right font-mono tabular-nums font-bold text-rose-700">{row.eventCount}</td>
                      <td className="py-3 px-4 text-right font-mono tabular-nums text-orange-700 font-semibold">{row.uniqueStudents}</td>
                      <td className="py-3 px-6 text-xs">
                        {row.eventCount === 0 ? (
                          <span className="font-semibold text-emerald-700">Aman / Nihil Mbolos</span>
                        ) : (
                          <span className="font-semibold text-rose-700">Terdapat {row.eventCount} catatan</span>
                        )}
                      </td>
                    </tr>
                  ))}
                  {dailyMbolosByClass.length === 0 && (
                    <tr>
                      <td colSpan={5} className="py-10 text-center text-sm text-slate-500">
                        Tidak ada kelas yang sesuai dengan filter.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* TAB 10: REKAP MBOLOS BULANAN */}
      {section === 'mbolos-bulanan' && (
        <div className="space-y-6">
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div className="bg-gradient-to-br from-orange-50/90 via-white to-rose-50/60 border border-orange-200/80 rounded-2xl overflow-hidden shadow-xs">
              <div className="h-1.5 bg-gradient-to-r from-orange-500 to-rose-500" />
              <div className="px-5 py-4">
                <div className="text-xs font-semibold text-orange-700">Total Kejadian Bulan Ini</div>
                <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
                  {monthlyMbolosStats.totalEvents}
                </div>
              </div>
            </div>
            <div className="bg-gradient-to-br from-rose-50/90 via-white to-pink-50/60 border border-rose-200/80 rounded-2xl overflow-hidden shadow-xs">
              <div className="h-1.5 bg-gradient-to-r from-rose-500 to-pink-500" />
              <div className="px-5 py-4">
                <div className="text-xs font-semibold text-rose-700">Siswa Pernah Mbolos</div>
                <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
                  {monthlyMbolosStats.involvedStudents}
                </div>
              </div>
            </div>
            <div className="bg-gradient-to-br from-amber-50/90 via-white to-yellow-50/60 border border-amber-200/80 rounded-2xl overflow-hidden shadow-xs">
              <div className="h-1.5 bg-gradient-to-r from-amber-500 to-yellow-500" />
              <div className="px-5 py-4">
                <div className="text-xs font-semibold text-amber-700">Mbolos Berulang (≥ 2x)</div>
                <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
                  {monthlyMbolosStats.repeatStudents}
                </div>
              </div>
            </div>
            <div className="bg-gradient-to-br from-sky-50/90 via-white to-indigo-50/60 border border-sky-200/80 rounded-2xl overflow-hidden shadow-xs">
              <div className="h-1.5 bg-gradient-to-r from-sky-500 to-indigo-500" />
              <div className="px-5 py-4">
                <div className="text-xs font-semibold text-sky-700">Kelas Tertinggi</div>
                <div className="text-sm font-bold text-slate-900 mt-1.5 truncate">
                  {monthlyMbolosStats.topClassCount > 0
                    ? `${monthlyMbolosStats.topClassName} (${monthlyMbolosStats.topClassCount}x)`
                    : '—'}
                </div>
              </div>
            </div>
          </div>

          <div className="bg-white border border-orange-100 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1.5 bg-gradient-to-r from-orange-500 via-rose-500 to-red-500" />
            <div className="px-6 py-4 bg-gradient-to-r from-orange-50/70 via-white to-rose-50/50 border-b border-orange-100 flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 className="text-base font-semibold text-slate-900">
                  Rekap Mbolos Bulanan — {formatMonthLabel(selectedMonth)}
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Menampilkan {monthlyMbolosStudentRecap.length} siswa • {monthlyTruancies.length} total kejadian
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-3 print:hidden">
                <label className="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer select-none">
                  <input
                    type="checkbox"
                    checked={mbolosOnlyWithIncidents}
                    onChange={(e) => setMbolosOnlyWithIncidents(e.target.checked)}
                    className="rounded border-slate-300 text-rose-600 focus:ring-rose-500"
                  />
                  Hanya siswa pernah mbolos
                </label>
                <div className="flex flex-wrap items-center gap-2">
                  <button
                    type="button"
                    onClick={handleExportMbolosMonthlyCsv}
                    className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-orange-800 bg-orange-50 hover:bg-orange-100 border border-orange-200 rounded-xl transition-colors cursor-pointer"
                  >
                    <Download className="w-3.5 h-3.5" />
                    Unduh CSV
                  </button>
                  <button
                    type="button"
                    onClick={handleExportMbolosMonthlyExcel}
                    className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl transition-colors cursor-pointer"
                  >
                    <FileSpreadsheet className="w-3.5 h-3.5" />
                    Unduh Excel
                  </button>
                  <button
                    type="button"
                    onClick={() => window.print()}
                    className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-xl transition-colors cursor-pointer"
                  >
                    <Printer className="w-3.5 h-3.5" />
                    Cetak
                  </button>
                </div>
              </div>
            </div>
            <div className="overflow-x-auto max-h-[560px] overflow-y-auto">
              <table className="w-full text-sm">
                <thead className="sticky top-0 z-10">
                  <tr className="border-b border-orange-100 bg-slate-50 text-left text-xs font-semibold text-slate-700">
                    <th className="py-3 px-4 w-12">No</th>
                    <th className="py-3 px-4">NIS</th>
                    <th className="py-3 px-4">Nama Siswa</th>
                    <th className="py-3 px-4">Kelas</th>
                    <th className="py-3 px-4 text-right">Jumlah Kejadian</th>
                    <th className="py-3 px-4 text-right">Jumlah Hari</th>
                    <th className="py-3 px-6">Rincian Tanggal & Jam Pelajaran</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {monthlyMbolosStudentRecap.map((row, idx) => (
                    <tr key={row.student.id} className="hover:bg-orange-50/30 transition-colors align-top">
                      <td className="py-3 px-4 font-mono tabular-nums text-slate-500">{idx + 1}</td>
                      <td className="py-3 px-4 font-mono tabular-nums text-slate-600">{row.student.nis}</td>
                      <td className="py-3 px-4 font-semibold text-slate-900 whitespace-nowrap">
                        {row.student.name}
                      </td>
                      <td className="py-3 px-4 text-slate-600 whitespace-nowrap">{row.className}</td>
                      <td className="py-3 px-4 text-right font-mono tabular-nums font-bold text-rose-700">
                        {row.count}x
                      </td>
                      <td className="py-3 px-4 text-right font-mono tabular-nums text-orange-700 font-semibold">
                        {row.uniqueDates} hari
                      </td>
                      <td className="py-3 px-6 text-xs text-slate-600">
                        {row.items.length === 0 ? (
                          '—'
                        ) : (
                          <div className="space-y-1">
                            {row.items.map((it) => (
                              <div key={it.id} className="flex flex-wrap items-center gap-1.5">
                                <span className="font-mono text-slate-700 font-semibold">{it.date}</span>
                                <span className="text-rose-700 font-medium">({it.hourSlot})</span>
                                {it.subject && <span className="text-slate-600">· {it.subject}</span>}
                                {it.note && <span className="text-slate-400">— {it.note}</span>}
                              </div>
                            ))}
                          </div>
                        )}
                      </td>
                    </tr>
                  ))}
                  {monthlyMbolosStudentRecap.length === 0 && (
                    <tr>
                      <td colSpan={7} className="py-12 text-center text-sm text-slate-500">
                        Tidak ada catatan siswa mbolos pada bulan {formatMonthLabel(selectedMonth)}.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* TAB 11: REKAP MBOLOS TAHUNAN */}
      {section === 'mbolos-tahunan' && (
        <div className="space-y-6">
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div className="bg-gradient-to-br from-fuchsia-50/90 via-white to-rose-50/60 border border-fuchsia-200/80 rounded-2xl overflow-hidden shadow-xs">
              <div className="h-1.5 bg-gradient-to-r from-fuchsia-500 to-rose-500" />
              <div className="p-5 flex items-center justify-between gap-4">
                <div>
                  <h4 className="text-sm font-bold text-slate-900">
                    Semester 1 (Juli – Desember {semesterRange.startYear})
                  </h4>
                  <p className="text-xs text-slate-500 mt-0.5">
                    Periode {semesterRange.sem1Start} s/d {semesterRange.sem1End}
                  </p>
                </div>
                <div className="text-right">
                  <div className="text-2xl font-bold font-mono tabular-nums text-fuchsia-900">
                    {yearlyTruanciesSem1.length}
                  </div>
                  <div className="text-[11px] font-semibold text-fuchsia-700">
                    {new Set(yearlyTruanciesSem1.map((t) => t.studentId)).size} siswa
                  </div>
                </div>
              </div>
            </div>

            <div className="bg-gradient-to-br from-orange-50/90 via-white to-rose-50/60 border border-orange-200/80 rounded-2xl overflow-hidden shadow-xs">
              <div className="h-1.5 bg-gradient-to-r from-orange-500 to-rose-500" />
              <div className="p-5 flex items-center justify-between gap-4">
                <div>
                  <h4 className="text-sm font-bold text-slate-900">
                    Semester 2 (Januari – Juni {semesterRange.endYear})
                  </h4>
                  <p className="text-xs text-slate-500 mt-0.5">
                    Periode {semesterRange.sem2Start} s/d {semesterRange.sem2End}
                  </p>
                </div>
                <div className="text-right">
                  <div className="text-2xl font-bold font-mono tabular-nums text-rose-900">
                    {yearlyTruanciesSem2.length}
                  </div>
                  <div className="text-[11px] font-semibold text-rose-700">
                    {new Set(yearlyTruanciesSem2.map((t) => t.studentId)).size} siswa
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div className="bg-white border border-fuchsia-100 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1.5 bg-gradient-to-r from-fuchsia-500 via-rose-500 to-orange-500" />
            <div className="px-6 py-4 bg-gradient-to-r from-fuchsia-50/70 via-white to-rose-50/50 border-b border-fuchsia-100 flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 className="text-base font-semibold text-slate-900">
                  Rekap Mbolos Tahunan Per Siswa — Tahun Ajaran {selectedAcademicYear}
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Menampilkan {yearlyMbolosStudentRecap.length} siswa sesuai filter
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-3 print:hidden">
                <label className="inline-flex items-center gap-2 text-xs font-medium text-slate-700 cursor-pointer select-none">
                  <input
                    type="checkbox"
                    checked={mbolosOnlyWithIncidents}
                    onChange={(e) => setMbolosOnlyWithIncidents(e.target.checked)}
                    className="rounded border-slate-300 text-fuchsia-600 focus:ring-fuchsia-500"
                  />
                  Hanya siswa pernah mbolos
                </label>
                <div className="flex flex-wrap items-center gap-2">
                  <button
                    type="button"
                    onClick={handleExportMbolosYearlyCsv}
                    className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-fuchsia-800 bg-fuchsia-50 hover:bg-fuchsia-100 border border-fuchsia-200 rounded-xl transition-colors cursor-pointer"
                  >
                    <Download className="w-3.5 h-3.5" />
                    Unduh CSV
                  </button>
                  <button
                    type="button"
                    onClick={handleExportMbolosYearlyExcel}
                    className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl transition-colors cursor-pointer"
                  >
                    <FileSpreadsheet className="w-3.5 h-3.5" />
                    Unduh Excel
                  </button>
                  <button
                    type="button"
                    onClick={() => window.print()}
                    className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-xl transition-colors cursor-pointer"
                  >
                    <Printer className="w-3.5 h-3.5" />
                    Cetak
                  </button>
                </div>
              </div>
            </div>
            <div className="overflow-x-auto max-h-[540px] overflow-y-auto">
              <table className="w-full text-sm">
                <thead className="sticky top-0 z-10">
                  <tr className="border-b border-fuchsia-100 bg-slate-50 text-left text-xs font-semibold text-slate-700">
                    <th className="py-3 px-4 w-12">No</th>
                    <th className="py-3 px-4">NIS</th>
                    <th className="py-3 px-4">Nama Siswa</th>
                    <th className="py-3 px-4">Kelas</th>
                    {semesterFilter !== 'sem2' && (
                      <th className="py-3 px-4 text-right text-fuchsia-900">
                        Sem 1 (Jul–Des {semesterRange.startYear})
                      </th>
                    )}
                    {semesterFilter !== 'sem1' && (
                      <th className="py-3 px-4 text-right text-orange-900">
                        Sem 2 (Jan–Jun {semesterRange.endYear})
                      </th>
                    )}
                    <th className="py-3 px-4 text-right text-rose-900">Total</th>
                    <th className="py-3 px-6">Rincian Kejadian Terbaru</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {yearlyMbolosStudentRecap.map((row, idx) => (
                    <tr key={row.student.id} className="hover:bg-fuchsia-50/30 transition-colors align-top">
                      <td className="py-3 px-4 font-mono tabular-nums text-slate-500">{idx + 1}</td>
                      <td className="py-3 px-4 font-mono tabular-nums text-slate-600">{row.student.nis}</td>
                      <td className="py-3 px-4 font-semibold text-slate-900 whitespace-nowrap">
                        {row.student.name}
                      </td>
                      <td className="py-3 px-4 text-slate-600 whitespace-nowrap">{row.className}</td>
                      {semesterFilter !== 'sem2' && (
                        <td className="py-3 px-4 text-right font-mono tabular-nums text-fuchsia-700 font-semibold">
                          {row.sem1Count}x
                        </td>
                      )}
                      {semesterFilter !== 'sem1' && (
                        <td className="py-3 px-4 text-right font-mono tabular-nums text-orange-700 font-semibold">
                          {row.sem2Count}x
                        </td>
                      )}
                      <td className="py-3 px-4 text-right font-mono tabular-nums font-bold text-rose-700">
                        {row.totalCount}x
                      </td>
                      <td className="py-3 px-6 text-xs text-slate-600">
                        {row.items.length === 0 ? (
                          '—'
                        ) : (
                          <div className="space-y-0.5">
                            {row.items.slice(0, 5).map((it) => (
                              <div key={it.id}>
                                <span className="font-mono font-semibold text-slate-700">{it.date}</span>{' '}
                                <span className="text-rose-700">({it.hourSlot})</span>
                                {it.subject ? ` · ${it.subject}` : ''}
                              </div>
                            ))}
                            {row.items.length > 5 && (
                              <div className="text-[11px] text-slate-400">
                                +{row.items.length - 5} kejadian lainnya
                              </div>
                            )}
                          </div>
                        )}
                      </td>
                    </tr>
                  ))}
                  {yearlyMbolosStudentRecap.length === 0 && (
                    <tr>
                      <td
                        colSpan={semesterFilter === 'all' ? 8 : 7}
                        className="py-12 text-center text-sm text-slate-500"
                      >
                        Tidak ada catatan siswa mbolos pada tahun ajaran {selectedAcademicYear}.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>

          <div className="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
            <div className="px-6 py-4 bg-slate-50/80 border-b border-slate-200">
              <h3 className="text-base font-semibold text-slate-900">
                Rekap Mbolos Per Kelas — Tahun Ajaran {selectedAcademicYear}
              </h3>
            </div>
            <div className="overflow-x-auto max-h-[420px] overflow-y-auto">
              <table className="w-full text-sm">
                <thead className="sticky top-0 z-10">
                  <tr className="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold text-slate-700">
                    <th className="py-3 px-6">Kelas</th>
                    <th className="py-3 px-4 text-right text-fuchsia-900">
                      Sem 1 (Jul–Des {semesterRange.startYear})
                    </th>
                    <th className="py-3 px-4 text-right text-orange-900">
                      Sem 2 (Jan–Jun {semesterRange.endYear})
                    </th>
                    <th className="py-3 px-4 text-right text-rose-900">Total Kejadian</th>
                    <th className="py-3 px-6 text-right text-slate-700">Siswa Terlibat</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {yearlyMbolosByClass.map((row) => (
                    <tr key={row.cls.id} className="hover:bg-slate-50/70 transition-colors">
                      <td className="py-3 px-6 font-semibold text-slate-900">{row.cls.name}</td>
                      <td className="py-3 px-4 text-right font-mono tabular-nums text-fuchsia-700 font-medium">
                        {row.sem1Count}x
                      </td>
                      <td className="py-3 px-4 text-right font-mono tabular-nums text-orange-700 font-medium">
                        {row.sem2Count}x
                      </td>
                      <td className="py-3 px-4 text-right font-mono tabular-nums font-bold text-rose-700">
                        {row.totalCount}x
                      </td>
                      <td className="py-3 px-6 text-right font-mono tabular-nums text-slate-700">
                        {row.uniqueStudents} siswa
                      </td>
                    </tr>
                  ))}
                  {yearlyMbolosByClass.length === 0 && (
                    <tr>
                      <td colSpan={5} className="py-10 text-center text-sm text-slate-500">
                        Belum ada data kelas.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
