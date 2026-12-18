import {
  CheckCircle2,
  Download,
  ExternalLink,
  Eye,
  FileSpreadsheet,
  FileText,
  Loader2,
  Lock,
  Paperclip,
  Pencil,
  Plus,
  RotateCcw,
  Search,
  ShieldAlert,
  Trash2,
  Upload,
  X,
} from 'lucide-react';
import { useCallback, useMemo, useState } from 'react';
import * as XLSX from 'xlsx';
import { api } from '../api.ts';
import type {
  ClassRoom,
  DisciplineAttachment,
  DisciplineRecord,
  FollowUpStatus,
  Student,
  UserRole,
  ViolationCategory,
  ViolationRule,
} from '../types.ts';
import { DEFAULT_EVIDENCE_DRIVE_FOLDER_ID } from '../utils/backupDownload.ts';

export type DisciplineSection =
  | 'kategori'
  | 'catat'
  | 'harian'
  | 'bulanan'
  | 'tahunan'
  | 'tindak-lanjut'
  | 'point';

interface DisciplineViewProps {
  section: DisciplineSection;
  classes: ClassRoom[];
  students: Student[];
  violationRules: ViolationRule[];
  disciplineRecords: DisciplineRecord[];
  role: UserRole;
  isAdmin?: boolean;
  initialClassId?: string;
  initialStudentId?: string;
  lockSelection?: boolean;
  hasEvidenceDriveConfig?: boolean;
  evidenceFolderId?: string;
  onNavigateSection: (section: DisciplineSection) => void;
  onRefresh: () => Promise<void>;
}

const QUICK_ACTIONS = [
  'Teguran lisan & komitmen tertulis',
  'Pembinaan khusus oleh Wali Kelas',
  'Konseling lanjutan dengan Guru BK',
  'Surat Peringatan (SP) & pemberitahuan orang tua',
  'Pemanggilan orang tua / wali siswa ke sekolah',
];

type YearlyPeriodFilter = 'all' | 'sem1' | 'sem2';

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

function formatMonthLabel(ym: string): string {
  const [yStr, mStr] = ym.split('-');
  const y = Number(yStr);
  const m = Number(mStr);
  if (!y || !m || m < 1 || m > 12) return ym;
  return `${INDONESIAN_MONTHS[m - 1]} ${y}`;
}

function getTodayIso(): string {
  return new Date().toISOString().slice(0, 10);
}

function truncateText(text: string, maxLength: number): string {
  const trimmed = text.trim();
  if (trimmed.length <= maxLength) return trimmed;
  return `${trimmed.slice(0, maxLength).trimEnd()}...`;
}

function getPointGuidance(points: number): {
  label: string;
  textClass: string;
} {
  if (points === 0) {
    return { label: 'Bersih / Baik', textClass: 'text-emerald-700' };
  }
  if (points <= 15) {
    return { label: 'Pembinaan Ringan', textClass: 'text-sky-700' };
  }
  if (points <= 40) {
    return { label: 'Pembinaan Wali Kelas', textClass: 'text-amber-700' };
  }
  if (points <= 75) {
    return { label: 'Konseling BK & SP', textClass: 'text-orange-700' };
  }
  return { label: 'Panggilan Orang Tua / Berat', textClass: 'text-rose-700' };
}

interface MergedDisciplineRecord extends DisciplineRecord {
  recordIds: string[];
  items: DisciplineRecord[];
  categories: ViolationCategory[];
  categoryLabel: string;
  studentName: string;
  studentNis: string;
  className: string;
  rawPoints: number;
  isCompleted: boolean;
}

function combineViolationNames(items: DisciplineRecord[]): string {
  const counts = new Map<string, number>();
  const order: string[] = [];
  for (const item of items) {
    const name = (item.violationName || '').trim();
    if (!name) continue;
    if (!counts.has(name)) {
      counts.set(name, 1);
      order.push(name);
    } else {
      counts.set(name, (counts.get(name) || 1) + 1);
    }
  }
  return order
    .map((name) => {
      const cnt = counts.get(name) || 1;
      return cnt > 1 ? `${name} (${cnt}x)` : name;
    })
    .join(', ');
}

function getHighestCategory(categories: ViolationCategory[]): ViolationCategory {
  if (categories.includes('Berat')) return 'Berat';
  if (categories.includes('Sedang')) return 'Sedang';
  return 'Ringan';
}

function formatAttachmentSize(bytes?: number): string {
  const n = Number(bytes) || 0;
  if (n <= 0) return '';
  if (n < 1024) return `${n} B`;
  if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`;
  return `${(n / (1024 * 1024)).toFixed(2)} MB`;
}

function dedupeDisciplineAttachments(items: DisciplineRecord[]): DisciplineAttachment[] {
  const seen = new Set<string>();
  const result: DisciplineAttachment[] = [];
  for (const item of items) {
    const list = Array.isArray(item.followUpAttachments) ? item.followUpAttachments : [];
    for (const att of list) {
      if (!att || (!att.driveUrl && !att.name)) continue;
      const key = String(att.driveFileId || att.id || att.driveUrl || att.name).trim();
      if (!key || seen.has(key)) continue;
      seen.add(key);
      result.push(att);
    }
  }
  return result;
}

function readFileAsBase64(file: File): Promise<string> {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => {
      const result = typeof reader.result === 'string' ? reader.result : '';
      const commaIdx = result.indexOf(',');
      if (commaIdx === -1) {
        reject(new Error(`Gagal membaca isi file "${file.name}".`));
        return;
      }
      resolve(result.slice(commaIdx + 1));
    };
    reader.onerror = () => reject(new Error(`Gagal membaca file "${file.name}".`));
    reader.readAsDataURL(file);
  });
}

export function DisciplineView({
  section,
  classes,
  students,
  violationRules,
  disciplineRecords,
  role,
  isAdmin = false,
  initialClassId,
  initialStudentId,
  lockSelection = false,
  hasEvidenceDriveConfig = false,
  evidenceFolderId,
  onNavigateSection,
  onRefresh,
}: DisciplineViewProps) {
  const lockedClassObj = useMemo(
    () => (initialClassId ? classes.find((c) => c.id === initialClassId) : undefined),
    [classes, initialClassId]
  );
  const lockClassSelection = Boolean(lockSelection && lockedClassObj);
  const lockStudentSelection = Boolean(
    lockSelection && initialStudentId && students.some((s) => s.id === initialStudentId)
  );

  const todayIso = getTodayIso();
  const [filterGradeLevel, setFilterGradeLevel] = useState<string>(
    lockedClassObj?.gradeLevel?.trim() || classes[0]?.gradeLevel?.trim() || ''
  );
  const [filterClassId, setFilterClassId] = useState<string>(
    lockedClassObj?.id || 'ALL'
  );
  const [filterStudentId, setFilterStudentId] = useState<string>(
    lockStudentSelection && initialStudentId ? initialStudentId : 'ALL'
  );
  const [categoryFilter, setCategoryFilter] = useState<'ALL' | ViolationCategory>('ALL');
  const [followUpFilter, setFollowUpFilter] = useState<'ALL' | FollowUpStatus>('ALL');
  const [recapDailyDate, setRecapDailyDate] = useState<string>('');
  const [recapMonth, setRecapMonth] = useState<string>(todayIso.slice(0, 7));
  const [recapYear, setRecapYear] = useState<string>(todayIso.slice(0, 4));
  const [yearlyPeriod, setYearlyPeriod] = useState<YearlyPeriodFilter>('all');

  // Form Catat Pelanggaran (Pilih Kelas Tingkat dulu baru Pilih Kelas)
  const [recDate, setRecDate] = useState<string>(getTodayIso);
  const [recGradeLevel, setRecGradeLevel] = useState<string>('');
  const [recClassId, setRecClassId] = useState<string>('');
  const [recStudentId, setRecStudentId] = useState<string>('');
  const [selectedRuleIds, setSelectedRuleIds] = useState<string[]>([]);
  const [rulePickerCategory, setRulePickerCategory] = useState<'ALL' | ViolationCategory>('ALL');
  const [rulePickerSearch, setRulePickerSearch] = useState<string>('');
  const [recDescription, setRecDescription] = useState<string>('');
  const [recReporter, setRecReporter] = useState<string>('');
  const [recSaving, setRecSaving] = useState(false);
  const [recNotice, setRecNotice] = useState('');
  const [recError, setRecError] = useState('');
  const [confirmDeleteRecordId, setConfirmDeleteRecordId] = useState<string | null>(null);
  const [deletingRecordId, setDeletingRecordId] = useState<string | null>(null);
  const [confirmDeleteAllRecords, setConfirmDeleteAllRecords] = useState(false);
  const [deletingAllRecords, setDeletingAllRecords] = useState(false);
  const [recListNotice, setRecListNotice] = useState('');
  const [recListTone, setRecListTone] = useState<'success' | 'error'>('success');

  // Master Rule Editor
  const [showRuleForm, setShowRuleForm] = useState(false);
  const [editingRuleId, setEditingRuleId] = useState<string | null>(null);
  const [ruleCode, setRuleCode] = useState('');
  const [ruleName, setRuleName] = useState('');
  const [ruleCategory, setRuleCategory] = useState<ViolationCategory>('Ringan');
  const [rulePoints, setRulePoints] = useState<number>(5);
  const [ruleSanction, setRuleSanction] = useState('');
  const [ruleSaving, setRuleSaving] = useState(false);
  const [confirmDeleteRuleId, setConfirmDeleteRuleId] = useState<string | null>(null);
  const [deletingRuleId, setDeletingRuleId] = useState<string | null>(null);
  const [confirmDeleteAllRules, setConfirmDeleteAllRules] = useState(false);
  const [deletingAllRules, setDeletingAllRules] = useState(false);
  const [importingRules, setImportingRules] = useState(false);
  const [ruleImportNotice, setRuleImportNotice] = useState('');
  const [ruleImportTone, setRuleImportTone] = useState<'success' | 'warning'>('success');

  // Follow-up editor state
  const [activeFollowUpId, setActiveFollowUpId] = useState<string | null>(null);
  const [followUpDrafts, setFollowUpDrafts] = useState<
    Record<
      string,
      {
        status: FollowUpStatus;
        action: string;
        date: string;
        by: string;
        attachments: DisciplineAttachment[];
      }
    >
  >({});
  const [savingFollowUpId, setSavingFollowUpId] = useState<string | null>(null);
  const [uploadingEvidenceId, setUploadingEvidenceId] = useState<string | null>(null);
  const [evidenceUploadError, setEvidenceUploadError] = useState<Record<string, string>>({});
  const effectiveEvidenceFolderId =
    (evidenceFolderId || '').trim() || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID;
  const [readingRecord, setReadingRecord] = useState<MergedDisciplineRecord | null>(null);
  const [readingSummaryRow, setReadingSummaryRow] = useState<{
    title: string;
    studentName: string;
    className: string;
    totalPoints: number;
    totalCount: number;
    records: MergedDisciplineRecord[];
  } | null>(null);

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

  const effectiveFilterGradeLevel = lockClassSelection && lockedClassObj
    ? lockedClassObj.gradeLevel?.trim() || 'Lainnya'
    : gradeLevelOptions.includes(filterGradeLevel)
    ? filterGradeLevel
    : gradeLevelOptions[0] || '';

  const filterClassesByGrade = useMemo(() => {
    if (!effectiveFilterGradeLevel) return classes;
    return classes.filter(
      (c) => (c.gradeLevel?.trim() || 'Lainnya') === effectiveFilterGradeLevel
    );
  }, [classes, effectiveFilterGradeLevel]);

  const effectiveFilterClassId = lockClassSelection && lockedClassObj
    ? lockedClassObj.id
    : filterClassId === 'ALL' || filterClassesByGrade.some((c) => c.id === filterClassId)
    ? filterClassId
    : 'ALL';

  const allowedFilterClassIds = useMemo(() => {
    if (section === 'kategori' || section === 'catat') {
      return null;
    }
    if (effectiveFilterClassId !== 'ALL') {
      return new Set([effectiveFilterClassId]);
    }
    if (effectiveFilterGradeLevel) {
      return new Set(filterClassesByGrade.map((c) => c.id));
    }
    return null;
  }, [section, effectiveFilterClassId, effectiveFilterGradeLevel, filterClassesByGrade]);

  const matchesTieredClass = useCallback(
    (classId: string) => !allowedFilterClassIds || allowedFilterClassIds.has(classId),
    [allowedFilterClassIds]
  );

  const filterStudentsOptions = useMemo(() => {
    const recordStudentIds = new Set(disciplineRecords.map((r) => r.studentId));
    return students
      .filter((s) => {
        if (allowedFilterClassIds && !allowedFilterClassIds.has(s.classId)) return false;
        return s.status === 'Aktif' || recordStudentIds.has(s.id);
      })
      .sort((a, b) => a.name.localeCompare(b.name, 'id'));
  }, [students, disciplineRecords, allowedFilterClassIds]);

  const effectiveFilterStudentId =
    lockStudentSelection &&
    initialStudentId &&
    filterStudentsOptions.some((s) => s.id === initialStudentId)
      ? initialStudentId
      : filterStudentId === 'ALL' || filterStudentsOptions.some((s) => s.id === filterStudentId)
      ? filterStudentId
      : 'ALL';

  const selectedFilterStudent = useMemo(
    () =>
      effectiveFilterStudentId === 'ALL'
        ? null
        : filterStudentsOptions.find((s) => s.id === effectiveFilterStudentId) || null,
    [effectiveFilterStudentId, filterStudentsOptions]
  );

  const effectiveRecGradeLevel =
    lockClassSelection && lockedClassObj
      ? lockedClassObj.gradeLevel?.trim() || 'Lainnya'
      : gradeLevelOptions.includes(recGradeLevel)
      ? recGradeLevel
      : '';

  const recClassesByGrade = useMemo(() => {
    if (!effectiveRecGradeLevel) return [];
    return classes.filter(
      (c) => (c.gradeLevel?.trim() || 'Lainnya') === effectiveRecGradeLevel
    );
  }, [classes, effectiveRecGradeLevel]);

  const effectiveClassId =
    lockClassSelection && lockedClassObj
      ? lockedClassObj.id
      : effectiveRecGradeLevel && recClassesByGrade.some((c) => c.id === recClassId)
      ? recClassId
      : '';

  const studentsInSelectedClass = useMemo(
    () =>
      effectiveClassId
        ? students.filter((s) => s.classId === effectiveClassId && s.status === 'Aktif')
        : [],
    [students, effectiveClassId]
  );

  const effectiveStudentId =
    effectiveClassId && studentsInSelectedClass.some((s) => s.id === recStudentId)
      ? recStudentId
      : '';

  const effectiveSelectedRuleIds = useMemo(
    () =>
      selectedRuleIds.filter((id) => violationRules.some((r) => r.id === id)),
    [selectedRuleIds, violationRules]
  );

  const selectedRules = useMemo(
    () =>
      effectiveSelectedRuleIds
        .map((id) => violationRules.find((r) => r.id === id))
        .filter((r): r is ViolationRule => Boolean(r)),
    [effectiveSelectedRuleIds, violationRules]
  );

  const totalSelectedPoints = useMemo(
    () =>
      selectedRules.reduce(
        (sum, r) => sum + Math.max(0, Math.round(Number(r.points) || 0)),
        0
      ),
    [selectedRules]
  );

  const filteredPickerRules = useMemo(() => {
    const q = rulePickerSearch.trim().toLowerCase();
    return violationRules.filter((rule) => {
      const matchCat =
        rulePickerCategory === 'ALL' || rule.category === rulePickerCategory;
      const matchSearch =
        !q ||
        rule.name.toLowerCase().includes(q) ||
        rule.code.toLowerCase().includes(q) ||
        rule.category.toLowerCase().includes(q);
      return matchCat && matchSearch;
    });
  }, [violationRules, rulePickerCategory, rulePickerSearch]);

  const toggleRuleSelection = useCallback((ruleId: string) => {
    setSelectedRuleIds((prev) =>
      prev.includes(ruleId) ? prev.filter((id) => id !== ruleId) : [...prev, ruleId]
    );
  }, []);

  const mergedDisciplineRecords = useMemo<MergedDisciplineRecord[]>(() => {
    const grouped = new Map<
      string,
      {
        key: string;
        date: string;
        classId: string;
        className: string;
        studentId: string;
        studentName: string;
        studentNis: string;
        items: DisciplineRecord[];
      }
    >();

    for (const rec of disciplineRecords) {
      const stu = students.find((s) => s.id === rec.studentId);
      const cls = classes.find((c) => c.id === rec.classId);
      const studentName = stu?.name || 'Siswa Dihapus';
      const className = cls?.name || '—';
      const nameNorm = (stu?.name || rec.studentId || '').trim().toLowerCase();
      const classNorm = (cls?.name || rec.classId || '').trim().toLowerCase();
      const key = `${nameNorm}__${classNorm}__${rec.date}`;

      const existing = grouped.get(key);
      if (existing) {
        existing.items.push(rec);
      } else {
        grouped.set(key, {
          key,
          date: rec.date,
          classId: rec.classId,
          className,
          studentId: rec.studentId,
          studentName,
          studentNis: stu?.nis || '',
          items: [rec],
        });
      }
    }

    return Array.from(grouped.values()).map((g) => {
      const uniqueCategories: ViolationCategory[] = [];
      for (const item of g.items) {
        if (!uniqueCategories.includes(item.category)) {
          uniqueCategories.push(item.category);
        }
      }
      const primaryCategory = getHighestCategory(uniqueCategories);
      const rawPoints = g.items.reduce(
        (sum, item) => sum + Math.max(0, Number(item.points) || 0),
        0
      );
      const activePoints = g.items.reduce(
        (sum, item) =>
          sum + (item.followUpStatus === 'Selesai' ? 0 : Math.max(0, Number(item.points) || 0)),
        0
      );
      const descriptions = Array.from(
        new Set(g.items.map((item) => item.description?.trim()).filter(Boolean))
      );
      const reporters = Array.from(
        new Set(g.items.map((item) => item.reportedBy?.trim()).filter(Boolean))
      );
      const allSelesai = g.items.every((item) => item.followUpStatus === 'Selesai');
      const allBelum = g.items.every((item) => item.followUpStatus === 'Belum Ditindak');
      const mergedStatus: FollowUpStatus = allSelesai
        ? 'Selesai'
        : allBelum
        ? 'Belum Ditindak'
        : 'Dalam Pembinaan';
      const followUpActions = Array.from(
        new Set(g.items.map((item) => item.followUpAction?.trim()).filter(Boolean))
      );
      const followUpDates = g.items
        .map((item) => item.followUpDate?.trim())
        .filter(Boolean)
        .sort();
      const followUpBys = Array.from(
        new Set(g.items.map((item) => item.followUpBy?.trim()).filter(Boolean))
      );

      return {
        id: g.key,
        date: g.date,
        classId: g.classId,
        studentId: g.studentId,
        ruleId: g.items.map((item) => item.ruleId).filter(Boolean).join(','),
        violationName: combineViolationNames(g.items),
        category: primaryCategory,
        categories: uniqueCategories,
        categoryLabel: uniqueCategories.join(', '),
        points: allSelesai ? 0 : activePoints,
        rawPoints,
        isCompleted: allSelesai,
        description: descriptions.join(' · '),
        reportedBy: reporters.join(', ') || 'Guru Piket',
        followUpStatus: mergedStatus,
        followUpAction: followUpActions.join(' · '),
        followUpDate: followUpDates[followUpDates.length - 1] || '',
        followUpBy: followUpBys.join(', '),
        followUpAttachments: dedupeDisciplineAttachments(g.items),
        createdAt: g.items[0]?.createdAt || '',
        recordIds: g.items.map((item) => item.id),
        items: g.items,
        studentName: g.studentName,
        studentNis: g.studentNis,
        className: g.className,
      };
    });
  }, [disciplineRecords, students, classes]);

  const filteredRecords = useMemo(() => {
    const selectedStuNameNorm = selectedFilterStudent?.name.trim().toLowerCase() || '';
    const selectedStuClsNorm = selectedFilterStudent
      ? (classes.find((c) => c.id === selectedFilterStudent.classId)?.name || '—')
          .trim()
          .toLowerCase()
      : '';
    return mergedDisciplineRecords.filter((rec) => {
      const matchClass = matchesTieredClass(rec.classId);
      const matchCategory =
        categoryFilter === 'ALL' || rec.categories.includes(categoryFilter);
      const matchFollowUp =
        followUpFilter === 'ALL' || rec.followUpStatus === followUpFilter;
      const matchStudent =
        !selectedFilterStudent ||
        rec.studentId === selectedFilterStudent.id ||
        (rec.studentName.trim().toLowerCase() === selectedStuNameNorm &&
          rec.className.trim().toLowerCase() === selectedStuClsNorm);
      return matchClass && matchCategory && matchFollowUp && matchStudent;
    });
  }, [
    mergedDisciplineRecords,
    matchesTieredClass,
    categoryFilter,
    followUpFilter,
    selectedFilterStudent,
    classes,
  ]);

  const recapYearOptions = useMemo(() => {
    const set = new Set<string>([todayIso.slice(0, 4)]);
    for (const r of disciplineRecords) {
      const yr = r.date?.slice(0, 4);
      if (yr && /^\d{4}$/.test(yr)) set.add(yr);
    }
    return Array.from(set).sort((a, b) => b.localeCompare(a));
  }, [disciplineRecords, todayIso]);

  const dailyRecapRecords = useMemo(() => {
    const list = recapDailyDate
      ? filteredRecords.filter((r) => r.date === recapDailyDate)
      : filteredRecords;
    return [...list].sort((a, b) => b.date.localeCompare(a.date));
  }, [filteredRecords, recapDailyDate]);

  const monthlyRecapRecords = useMemo(
    () => filteredRecords.filter((r) => r.date.startsWith(recapMonth)),
    [filteredRecords, recapMonth]
  );

  const yearlyRecapRecords = useMemo(
    () =>
      filteredRecords.filter((r) => {
        if (!r.date.startsWith(`${recapYear}-`)) return false;
        if (yearlyPeriod === 'all') return true;
        const monthNum = Number(r.date.slice(5, 7));
        if (yearlyPeriod === 'sem1') return monthNum >= 7 && monthNum <= 12;
        return monthNum >= 1 && monthNum <= 6;
      }),
    [filteredRecords, recapYear, yearlyPeriod]
  );

  const aggregateStudentViolations = useMemo(() => {
    return (records: MergedDisciplineRecord[]) => {
      const grouped = new Map<
        string,
        {
          studentId: string;
          studentName: string;
          className: string;
          ringan: number;
          sedang: number;
          berat: number;
          count: number;
          points: number;
          allCompleted: boolean;
          latestDate: string;
          details: string[];
          records: MergedDisciplineRecord[];
        }
      >();

      for (const rec of records) {
        const key = `${rec.studentName.trim().toLowerCase()}__${rec.className.trim().toLowerCase()}`;
        const existing = grouped.get(key) || {
          studentId: rec.studentId,
          studentName: rec.studentName,
          className: rec.className,
          ringan: 0,
          sedang: 0,
          berat: 0,
          count: 0,
          points: 0,
          allCompleted: true,
          latestDate: rec.date,
          details: [],
          records: [],
        };
        if (!rec.isCompleted) {
          existing.allCompleted = false;
          if (rec.category === 'Ringan') existing.ringan += 1;
          else if (rec.category === 'Sedang') existing.sedang += 1;
          else if (rec.category === 'Berat') existing.berat += 1;
          existing.count += 1;
          existing.points += rec.points;
        }
        if (rec.date > existing.latestDate) existing.latestDate = rec.date;
        existing.details.push(
          rec.isCompleted
            ? `${rec.date}: ${rec.violationName} (Selesai · Terkunci - 0 pt)`
            : `${rec.date}: ${rec.violationName}${rec.description ? ` — ${rec.description}` : ''} (+${rec.points} pt)`
        );
        existing.records.push(rec);
        grouped.set(key, existing);
      }

      for (const item of grouped.values()) {
        item.records.sort((a, b) => b.date.localeCompare(a.date));
      }

      return Array.from(grouped.values()).sort(
        (a, b) => b.points - a.points || b.count - a.count || a.studentName.localeCompare(b.studentName, 'id')
      );
    };
  }, []);

  const monthlyRecapRows = useMemo(
    () => aggregateStudentViolations(monthlyRecapRecords),
    [aggregateStudentViolations, monthlyRecapRecords]
  );

  const yearlyRecapRows = useMemo(
    () => aggregateStudentViolations(yearlyRecapRecords),
    [aggregateStudentViolations, yearlyRecapRecords]
  );

  // Summary metrics scoped by class filter (catatan Selesai terkunci tidak dihitung lagi)
  const classScopedRecords = useMemo(
    () => mergedDisciplineRecords.filter((r) => matchesTieredClass(r.classId)),
    [mergedDisciplineRecords, matchesTieredClass]
  );

  const totalViolations = classScopedRecords.filter((r) => !r.isCompleted).length;
  const pendingFollowUpCount = classScopedRecords.filter(
    (r) => r.followUpStatus === 'Belum Ditindak'
  ).length;
  const handledFollowUpCount = classScopedRecords.filter(
    (r) => r.followUpStatus === 'Dalam Pembinaan' || r.followUpStatus === 'Selesai'
  ).length;
  const totalPointsRecorded = classScopedRecords.reduce((acc, r) => acc + r.points, 0);

  // Student points accumulation table (catatan Selesai terkunci tidak dihitung lagi, nama siswa tetap tampil)
  const studentPointRows = useMemo(() => {
    const activeStudents = students.filter((s) => {
      if (s.status !== 'Aktif') return false;
      if (!matchesTieredClass(s.classId)) return false;
      if (effectiveFilterStudentId !== 'ALL' && s.id !== effectiveFilterStudentId) return false;
      return true;
    });

    return activeStudents
      .map((stu) => {
        const clsName = classes.find((c) => c.id === stu.classId)?.name || '—';
        const stuNameNorm = stu.name.trim().toLowerCase();
        const clsNameNorm = clsName.trim().toLowerCase();
        const stuRecs = mergedDisciplineRecords.filter(
          (r) =>
            !r.isCompleted &&
            (r.studentId === stu.id ||
              (r.studentName.trim().toLowerCase() === stuNameNorm &&
                r.className.trim().toLowerCase() === clsNameNorm))
        );
        const ringanCount = stuRecs.filter((r) => r.category === 'Ringan').length;
        const sedangCount = stuRecs.filter((r) => r.category === 'Sedang').length;
        const beratCount = stuRecs.filter((r) => r.category === 'Berat').length;
        const totalPoints = stuRecs.reduce((sum, r) => sum + r.points, 0);
        return {
          student: stu,
          className: clsName,
          ringanCount,
          sedangCount,
          beratCount,
          violationCount: stuRecs.length,
          totalPoints,
        };
      })
      .sort((a, b) => b.totalPoints - a.totalPoints || a.student.name.localeCompare(b.student.name));
  }, [students, classes, mergedDisciplineRecords, matchesTieredClass, effectiveFilterStudentId]);

  async function handleCreateRecord(e: React.FormEvent) {
    e.preventDefault();
    if (!effectiveRecGradeLevel || !effectiveClassId || !effectiveStudentId || selectedRules.length === 0) {
      setRecError('Pilih kelas tingkat, kelas, siswa, dan minimal 1 jenis pelanggaran terlebih dahulu.');
      return;
    }
    setRecSaving(true);
    setRecError('');
    setRecNotice('');
    try {
      const cls = classes.find((c) => c.id === effectiveClassId);
      const countSaved = selectedRules.length;
      const totalPtsSaved = totalSelectedPoints;
      await api.createDisciplineRecord({
        date: recDate,
        classId: effectiveClassId,
        studentId: effectiveStudentId,
        ruleIds: selectedRules.map((r) => r.id),
        description: recDescription,
        reportedBy: recReporter.trim() || cls?.homeroomTeacher || 'Guru Piket',
      });
      setRecStudentId('');
      setSelectedRuleIds([]);
      setRecDescription('');
      setRecNotice(
        countSaved > 1
          ? `Berhasil menyimpan ${countSaved} catatan pelanggaran siswa (+${totalPtsSaved} point kedisiplinan).`
          : `Catatan pelanggaran (+${totalPtsSaved} point) berhasil disimpan.`
      );
      await onRefresh();
    } catch (err) {
      setRecError(err instanceof Error ? err.message : 'Gagal menyimpan catatan pelanggaran.');
    } finally {
      setRecSaving(false);
    }
  }

  async function handleDeleteRecord(rec: MergedDisciplineRecord) {
    setDeletingRecordId(rec.id);
    setRecError('');
    try {
      for (const targetId of rec.recordIds) {
        await api.deleteDisciplineRecord(targetId);
      }
      if (activeFollowUpId === rec.id) setActiveFollowUpId(null);
      setConfirmDeleteRecordId(null);
      setRecNotice(
        rec.recordIds.length > 1
          ? `Berhasil menghapus ${rec.recordIds.length} catatan pelanggaran tergabung.`
          : 'Catatan pelanggaran berhasil dihapus.'
      );
      await onRefresh();
    } catch (err) {
      setRecNotice('');
      setRecError(err instanceof Error ? err.message : 'Gagal menghapus catatan pelanggaran.');
    } finally {
      setDeletingRecordId(null);
    }
  }

  async function handleDeleteAllRecords() {
    setDeletingAllRecords(true);
    setRecError('');
    setRecNotice('');
    setRecListNotice('');
    try {
      const res = await api.deleteAllDisciplineRecords();
      setConfirmDeleteAllRecords(false);
      setConfirmDeleteRecordId(null);
      setActiveFollowUpId(null);
      await onRefresh();
      setRecListTone('success');
      setRecListNotice(
        res.deletedCount > 0
          ? `Berhasil menghapus semua (${res.deletedCount}) catatan pelanggaran siswa.`
          : 'Tidak ada catatan pelanggaran yang dihapus.'
      );
    } catch (err) {
      setRecListTone('error');
      setRecListNotice(
        err instanceof Error ? err.message : 'Gagal menghapus semua daftar pelanggaran.'
      );
    } finally {
      setDeletingAllRecords(false);
    }
  }

  function startCreateRule() {
    setEditingRuleId(null);
    setRuleCode(`P-${String(violationRules.length + 1).padStart(2, '0')}`);
    setRuleName('');
    setRuleCategory('Ringan');
    setRulePoints(5);
    setRuleSanction('');
    setShowRuleForm(true);
  }

  function startEditRule(rule: ViolationRule) {
    setEditingRuleId(rule.id);
    setRuleCode(rule.code);
    setRuleName(rule.name);
    setRuleCategory(rule.category);
    setRulePoints(rule.points);
    setRuleSanction(rule.sanctionGuide);
    setShowRuleForm(true);
  }

  async function handleSaveRule(e: React.FormEvent) {
    e.preventDefault();
    if (!ruleName.trim()) return;
    setRuleSaving(true);
    try {
      if (editingRuleId) {
        await api.updateViolationRule(editingRuleId, {
          code: ruleCode,
          name: ruleName,
          category: ruleCategory,
          points: rulePoints,
          sanctionGuide: ruleSanction,
        });
      } else {
        await api.createViolationRule({
          code: ruleCode,
          name: ruleName,
          category: ruleCategory,
          points: rulePoints,
          sanctionGuide: ruleSanction,
        });
      }
      setShowRuleForm(false);
      setEditingRuleId(null);
      await onRefresh();
    } finally {
      setRuleSaving(false);
    }
  }

  async function handleDeleteRule(id: string) {
    setDeletingRuleId(id);
    try {
      await api.deleteViolationRule(id);
      if (editingRuleId === id) {
        setShowRuleForm(false);
        setEditingRuleId(null);
      }
      setConfirmDeleteRuleId(null);
      await onRefresh();
    } finally {
      setDeletingRuleId(null);
    }
  }

  async function handleDeleteAllRules() {
    setDeletingAllRules(true);
    setRuleImportNotice('');
    try {
      const res = await api.deleteAllViolationRules();
      setConfirmDeleteAllRules(false);
      setConfirmDeleteRuleId(null);
      setShowRuleForm(false);
      setEditingRuleId(null);
      await onRefresh();
      setRuleImportTone('success');
      setRuleImportNotice(
        res.deletedCount > 0
          ? `Berhasil menghapus semua (${res.deletedCount}) kategori & jenis pelanggaran.`
          : 'Tidak ada kategori pelanggaran yang dihapus.'
      );
    } catch (err) {
      setRuleImportTone('warning');
      setRuleImportNotice(
        err instanceof Error ? err.message : 'Gagal menghapus semua kategori pelanggaran.'
      );
    } finally {
      setDeletingAllRules(false);
    }
  }

  function handleDownloadRuleTemplate() {
    const nextNum = violationRules.length + 1;
    const sampleRows = [
      {
        Kode: `P-${String(nextNum).padStart(2, '0')}`,
        Kategori: 'Ringan',
        'Jenis Pelanggaran': 'Terlambat masuk kelas lebih dari 10 menit',
        'Bobot Point': 5,
        'Pedoman Tindak Lanjut': 'Teguran lisan & catatan guru piket',
      },
      {
        Kode: `P-${String(nextNum + 1).padStart(2, '0')}`,
        Kategori: 'Sedang',
        'Jenis Pelanggaran': 'Tidak mengikuti upacara bendera tanpa keterangan',
        'Bobot Point': 15,
        'Pedoman Tindak Lanjut': 'Pembinaan wali kelas & surat pernyataan',
      },
      {
        Kode: `P-${String(nextNum + 2).padStart(2, '0')}`,
        Kategori: 'Berat',
        'Jenis Pelanggaran': 'Merusak fasilitas atau inventaris sekolah dengan sengaja',
        'Bobot Point': 40,
        'Pedoman Tindak Lanjut': 'Pemanggilan orang tua & penggantian kerusakan',
      },
    ];
    const ws = XLSX.utils.json_to_sheet(sampleRows);
    ws['!cols'] = [
      { wch: 10 },
      { wch: 14 },
      { wch: 46 },
      { wch: 14 },
      { wch: 44 },
    ];
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Template Kategori Pelanggaran');
    XLSX.writeFile(wb, 'template-kategori-pelanggaran.xlsx');
  }

  async function handleImportRulesExcel(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;

    const ext = file.name.split('.').pop()?.toLowerCase() || '';
    if (!['xlsx', 'xls', 'csv'].includes(ext)) {
      setRuleImportTone('warning');
      setRuleImportNotice('Format file harus berupa Excel (.xlsx, .xls) atau CSV (.csv).');
      return;
    }

    if (file.size > 5 * 1024 * 1024) {
      setRuleImportTone('warning');
      setRuleImportNotice('Ukuran file maksimal 5 MB.');
      return;
    }

    setImportingRules(true);
    setRuleImportNotice('');
    try {
      const buffer = await file.arrayBuffer();
      const workbook = XLSX.read(buffer, { type: 'array' });
      const firstSheet = workbook.SheetNames[0];
      if (!firstSheet) {
        setRuleImportTone('warning');
        setRuleImportNotice('File Excel tidak memiliki lembar kerja (sheet).');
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
      let colCode = -1;
      let colCategory = -1;
      let colName = -1;
      let colPoints = -1;
      let colSanction = -1;

      const scanLimit = Math.min(rows.length, 15);
      for (let i = 0; i < scanLimit; i++) {
        const row = rows[i];
        if (!Array.isArray(row)) continue;
        const headers = row.map(norm);

        const nameIdx = headers.findIndex(
          (h) =>
            h === 'jenis pelanggaran' ||
            h === 'nama pelanggaran' ||
            h === 'pelanggaran' ||
            h === 'nama aturan' ||
            h === 'aturan' ||
            h === 'uraian pelanggaran' ||
            h === 'name'
        );

        if (nameIdx !== -1) {
          headerIdx = i;
          colName = nameIdx;
          colCode = headers.findIndex(
            (h) =>
              h === 'kode' ||
              h === 'kode aturan' ||
              h === 'kode pelanggaran' ||
              h === 'code'
          );
          colCategory = headers.findIndex(
            (h) =>
              h === 'kategori' ||
              h === 'kategori pelanggaran' ||
              h === 'tingkat' ||
              h === 'level' ||
              h === 'category'
          );
          colPoints = headers.findIndex(
            (h) =>
              h === 'bobot point' ||
              h === 'bobot poin' ||
              h === 'poin' ||
              h === 'point' ||
              h === 'bobot' ||
              h === 'skor' ||
              h === 'nilai poin' ||
              h === 'points'
          );
          colSanction = headers.findIndex(
            (h) =>
              h === 'pedoman tindak lanjut' ||
              h === 'pedoman sanksi' ||
              h === 'tindak lanjut' ||
              h === 'sanksi' ||
              h === 'pedoman' ||
              h === 'keterangan' ||
              h === 'sanction'
          );
          break;
        }
      }

      if (headerIdx === -1 || colName === -1) {
        setRuleImportTone('warning');
        setRuleImportNotice(
          'Header kolom tidak dikenali. Pastikan file Excel memiliki kolom "Jenis Pelanggaran" (atau "Nama Pelanggaran"). Gunakan Template Excel sebagai acuan.'
        );
        return;
      }

      const records: Array<Omit<ViolationRule, 'id'>> = [];
      let skippedCount = 0;

      for (let i = headerIdx + 1; i < rows.length; i++) {
        const row = rows[i];
        if (!Array.isArray(row)) continue;

        const rawName = String(row[colName] ?? '').trim();
        const rawCode = colCode !== -1 ? String(row[colCode] ?? '').trim() : '';
        const rawCat = colCategory !== -1 ? norm(row[colCategory]) : '';
        const rawPointsVal = colPoints !== -1 ? row[colPoints] : '';
        const rawSanction = colSanction !== -1 ? String(row[colSanction] ?? '').trim() : '';

        if (!rawName && !rawCode && !rawCat && !String(rawPointsVal ?? '').trim()) {
          continue;
        }
        if (!rawName) {
          skippedCount += 1;
          continue;
        }

        const parsedCategory: ViolationCategory = rawCat.includes('berat')
          ? 'Berat'
          : rawCat.includes('sedang')
          ? 'Sedang'
          : 'Ringan';

        const numericPoints = Number(String(rawPointsVal ?? '').replace(/[^\d.-]/g, ''));
        const defaultPoints =
          parsedCategory === 'Berat' ? 30 : parsedCategory === 'Sedang' ? 15 : 5;
        const parsedPoints =
          String(rawPointsVal ?? '').trim() !== '' && Number.isFinite(numericPoints)
            ? Math.max(0, Math.round(numericPoints))
            : defaultPoints;

        records.push({
          code: rawCode,
          name: rawName,
          category: parsedCategory,
          points: parsedPoints,
          sanctionGuide: rawSanction || 'Teguran dan pembinaan wali kelas',
        });
      }

      if (records.length === 0) {
        setRuleImportTone('warning');
        setRuleImportNotice(
          `Tidak ditemukan baris data kategori pelanggaran yang valid pada file "${file.name}"${
            skippedCount > 0 ? ` (${skippedCount} baris dilewati karena Nama/Jenis Pelanggaran kosong)` : ''
          }.`
        );
        return;
      }

      const result = await api.importViolationRulesBulk(records);
      await onRefresh();
      setRuleImportTone('success');
      setRuleImportNotice(
        `Berhasil mengimpor ${result.total} jenis pelanggaran (${result.createdCount} baru, ${result.updatedCount} diperbarui${
          skippedCount > 0 ? `, ${skippedCount} baris dilewati` : ''
        }).`
      );
    } catch (err) {
      setRuleImportTone('warning');
      setRuleImportNotice(
        err instanceof Error
          ? err.message
          : 'Gagal membaca file Excel. Pastikan format file .xlsx, .xls, atau .csv valid.'
      );
    } finally {
      setImportingRules(false);
    }
  }

  function openFollowUpEditor(rec: MergedDisciplineRecord) {
    setFollowUpDrafts((prev) => ({
      ...prev,
      [rec.id]: prev[rec.id] || {
        status: rec.followUpStatus === 'Belum Ditindak' ? 'Dalam Pembinaan' : rec.followUpStatus,
        action: rec.followUpAction || '',
        date: rec.followUpDate || getTodayIso(),
        by: rec.followUpBy || 'Wali Kelas / Guru BK',
        attachments: rec.followUpAttachments ? [...rec.followUpAttachments] : [],
      },
    }));
    setEvidenceUploadError((prev) => {
      if (!prev[rec.id]) return prev;
      const next = { ...prev };
      delete next[rec.id];
      return next;
    });
    setActiveFollowUpId(rec.id);
  }

  async function handleUploadEvidenceFiles(
    rec: MergedDisciplineRecord,
    fileList: FileList | null
  ) {
    if (!fileList || fileList.length === 0) return;
    if (!hasEvidenceDriveConfig) {
      setEvidenceUploadError((prev) => ({
        ...prev,
        [rec.id]:
          'Web App Google Apps Script Drive belum diatur. Buka menu Backup & Restore untuk menghubungkan Google Drive.',
      }));
      return;
    }

    const files = Array.from(fileList);
    setUploadingEvidenceId(rec.id);
    setEvidenceUploadError((prev) => {
      const next = { ...prev };
      delete next[rec.id];
      return next;
    });

    try {
      const uploaded: DisciplineAttachment[] = [];
      for (const file of files) {
        if (file.size > 10 * 1024 * 1024) {
          throw new Error(
            `Ukuran file "${file.name}" melebihi batas maksimal 10 MB untuk unggahan Drive.`
          );
        }
        const base64Data = await readFileAsBase64(file);
        const res = await api.uploadDisciplineEvidence({
          filename: file.name,
          mimeType: file.type || 'application/octet-stream',
          size: file.size,
          base64Data,
          studentName: rec.studentName,
          className: rec.className,
          date: rec.date,
        });
        if (res.attachment) {
          uploaded.push(res.attachment);
        }
      }

      if (uploaded.length > 0) {
        setFollowUpDrafts((prev) => {
          const cur = prev[rec.id] || {
            status: rec.followUpStatus === 'Belum Ditindak' ? 'Dalam Pembinaan' : rec.followUpStatus,
            action: rec.followUpAction || '',
            date: rec.followUpDate || getTodayIso(),
            by: rec.followUpBy || 'Wali Kelas / Guru BK',
            attachments: rec.followUpAttachments ? [...rec.followUpAttachments] : [],
          };
          const combined = [...(cur.attachments || [])];
          for (const att of uploaded) {
            const key = att.driveFileId || att.id || att.driveUrl;
            if (!combined.some((x) => (x.driveFileId || x.id || x.driveUrl) === key)) {
              combined.push(att);
            }
          }
          return {
            ...prev,
            [rec.id]: {
              ...cur,
              attachments: combined,
            },
          };
        });
      }
    } catch (err) {
      setEvidenceUploadError((prev) => ({
        ...prev,
        [rec.id]:
          err instanceof Error
            ? err.message
            : 'Gagal mengunggah bukti dokumen/foto ke Google Drive.',
      }));
    } finally {
      setUploadingEvidenceId(null);
    }
  }

  function handleRemoveDraftAttachment(recId: string, idx: number) {
    setFollowUpDrafts((prev) => {
      const cur = prev[recId];
      if (!cur) return prev;
      return {
        ...prev,
        [recId]: {
          ...cur,
          attachments: (cur.attachments || []).filter((_, i) => i !== idx),
        },
      };
    });
  }

  async function handleSaveFollowUp(
    rec: MergedDisciplineRecord,
    overrideStatus?: FollowUpStatus
  ) {
    const draft = followUpDrafts[rec.id];
    const nextStatus = overrideStatus || draft?.status || 'Dalam Pembinaan';
    const nextAction =
      draft?.action ??
      (rec.followUpAction || 'Telah dilakukan pembinaan & pencatatan tindak lanjut oleh guru.');
    const nextAttachments = draft?.attachments ?? rec.followUpAttachments ?? [];
    setSavingFollowUpId(rec.id);
    try {
      for (const targetId of rec.recordIds) {
        await api.updateDisciplineFollowUp(targetId, {
          followUpStatus: nextStatus,
          followUpAction: nextAction,
          followUpDate: draft?.date || getTodayIso(),
          followUpBy: draft?.by || 'Wali Kelas / Guru BK',
          followUpAttachments: nextAttachments,
        });
      }
      setActiveFollowUpId(null);
      await onRefresh();
    } finally {
      setSavingFollowUpId(null);
    }
  }

  function handleExportPointsCsv() {
    const headers = [
      'No',
      'NIS',
      'Nama Siswa',
      'Kelas',
      'Ringan',
      'Sedang',
      'Berat',
      'Total Pelanggaran',
      'Total Point',
      'Status Pembinaan',
    ];
    const rows = [
      headers.join(','),
      ...studentPointRows.map((row, idx) =>
        [
          idx + 1,
          row.student.nis,
          `"${row.student.name}"`,
          `"${row.className}"`,
          row.ringanCount,
          row.sedangCount,
          row.beratCount,
          row.violationCount,
          row.totalPoints,
          `"${getPointGuidance(row.totalPoints).label}"`,
        ].join(',')
      ),
    ];
    const blob = new Blob([rows.join('\n')], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `Data_Point_Kedisiplinan.csv`;
    a.click();
    URL.revokeObjectURL(url);
  }

  function handleExportViolationsExcel(mode: 'harian' | 'bulanan' | 'tahunan') {
    const wb = XLSX.utils.book_new();

    if (mode === 'harian') {
      const sheetRows = dailyRecapRecords.map((rec, idx) => ({
        No: idx + 1,
        Tanggal: rec.date,
        'Nama Siswa': rec.studentName,
        Kelas: rec.className,
        Kategori: rec.categoryLabel,
        'Jenis Pelanggaran': rec.violationName,
        'Kronologi / Catatan': rec.description || '-',
        Pelapor: rec.reportedBy || '-',
        Point: rec.points,
        'Tindak Lanjut': rec.isCompleted ? 'Selesai (Terkunci)' : rec.followUpStatus,
      }));
      const ws = XLSX.utils.json_to_sheet(
        sheetRows.length > 0
          ? sheetRows
          : [{ Info: 'Tidak ada data pelanggaran untuk filter harian ini.' }]
      );
      ws['!cols'] = [
        { wch: 5 },
        { wch: 13 },
        { wch: 28 },
        { wch: 16 },
        { wch: 16 },
        { wch: 42 },
        { wch: 34 },
        { wch: 24 },
        { wch: 8 },
        { wch: 18 },
      ];
      XLSX.utils.book_append_sheet(wb, ws, 'Rekap Harian');
      XLSX.writeFile(
        wb,
        `rekap-pelanggaran-harian-${recapDailyDate || 'semua-tanggal'}.xlsx`
      );
      return;
    }

    if (mode === 'bulanan') {
      const monthLabel = formatMonthLabel(recapMonth);
      const summaryRows = monthlyRecapRows.map((row, idx) => ({
        No: idx + 1,
        Bulan: monthLabel,
        'Nama Siswa': row.studentName,
        Kelas: row.className,
        Ringan: row.ringan,
        Sedang: row.sedang,
        Berat: row.berat,
        'Total Pelanggaran': row.count,
        'Total Point': row.points,
        'Rincian Kejadian': row.details.join(' | '),
      }));
      const wsSummary = XLSX.utils.json_to_sheet(
        summaryRows.length > 0
          ? summaryRows
          : [{ Info: `Tidak ada pelanggaran tercatat pada ${monthLabel}.` }]
      );
      wsSummary['!cols'] = [
        { wch: 5 },
        { wch: 18 },
        { wch: 28 },
        { wch: 16 },
        { wch: 9 },
        { wch: 9 },
        { wch: 9 },
        { wch: 17 },
        { wch: 12 },
        { wch: 48 },
      ];
      XLSX.utils.book_append_sheet(wb, wsSummary, 'Rekap Bulanan');

      const detailRows = monthlyRecapRecords.map((rec, idx) => ({
        No: idx + 1,
        Tanggal: rec.date,
        'Nama Siswa': rec.studentName,
        Kelas: rec.className,
        Kategori: rec.categoryLabel,
        'Jenis Pelanggaran': rec.violationName,
        Point: rec.points,
        'Tindak Lanjut': rec.followUpStatus,
      }));
      if (detailRows.length > 0) {
        const wsDetail = XLSX.utils.json_to_sheet(detailRows);
        wsDetail['!cols'] = [
          { wch: 5 },
          { wch: 13 },
          { wch: 28 },
          { wch: 16 },
          { wch: 16 },
          { wch: 42 },
          { wch: 8 },
          { wch: 18 },
        ];
        XLSX.utils.book_append_sheet(wb, wsDetail, 'Detail Kejadian');
      }

      XLSX.writeFile(wb, `rekap-pelanggaran-bulanan-${recapMonth}.xlsx`);
      return;
    }

    const periodLabel =
      yearlyPeriod === 'sem1'
        ? 'Semester 1 (Jul–Des)'
        : yearlyPeriod === 'sem2'
        ? 'Semester 2 (Jan–Jun)'
        : '1 Tahun Penuh (Jan–Des)';
    const summaryRows = yearlyRecapRows.map((row, idx) => ({
      No: idx + 1,
      Tahun: recapYear,
      Periode: periodLabel,
      'Nama Siswa': row.studentName,
      Kelas: row.className,
      Ringan: row.ringan,
      Sedang: row.sedang,
      Berat: row.berat,
      'Total Pelanggaran': row.count,
      'Total Point': row.points,
      'Status Pembinaan': getPointGuidance(row.points).label,
    }));
    const wsSummary = XLSX.utils.json_to_sheet(
      summaryRows.length > 0
        ? summaryRows
        : [{ Info: `Tidak ada pelanggaran tercatat pada tahun ${recapYear}.` }]
    );
    wsSummary['!cols'] = [
      { wch: 5 },
      { wch: 8 },
      { wch: 24 },
      { wch: 28 },
      { wch: 16 },
      { wch: 9 },
      { wch: 9 },
      { wch: 9 },
      { wch: 17 },
      { wch: 12 },
      { wch: 24 },
    ];
    XLSX.utils.book_append_sheet(wb, wsSummary, 'Rekap Tahunan');

    const detailRows = yearlyRecapRecords.map((rec, idx) => ({
      No: idx + 1,
      Tanggal: rec.date,
      'Nama Siswa': rec.studentName,
      Kelas: rec.className,
      Kategori: rec.categoryLabel,
      'Jenis Pelanggaran': rec.violationName,
      Point: rec.points,
      'Tindak Lanjut': rec.followUpStatus,
    }));
    if (detailRows.length > 0) {
      const wsDetail = XLSX.utils.json_to_sheet(detailRows);
      wsDetail['!cols'] = [
        { wch: 5 },
        { wch: 13 },
        { wch: 28 },
        { wch: 16 },
        { wch: 11 },
        { wch: 36 },
        { wch: 8 },
        { wch: 18 },
      ];
      XLSX.utils.book_append_sheet(wb, wsDetail, 'Detail Kejadian');
    }

    XLSX.writeFile(wb, `rekap-pelanggaran-tahunan-${recapYear}.xlsx`);
  }

  const sectionMeta: Record<
    DisciplineSection,
    { title: string; description: string }
  > = {
    kategori: {
      title: 'Kedisiplinan — Kategori Pelanggaran',
      description:
        'Pengelolaan kategori pelanggaran (Ringan, Sedang, Berat), jenis pelanggaran tata tertib, bobot poin, dan pedoman sanksinya.',
    },
    catat: {
      title: 'Kedisiplinan — Catat Pelanggaran Siswa',
      description:
        'Pencatatan pelanggaran tata tertib siswa berdasarkan kelas tingkat dan kelas, beserta akumulasi poin kedisiplinan otomatis.',
    },
    harian: {
      title: 'Kedisiplinan — Rekap Pelanggaran Harian',
      description:
        'Daftar dan rekapitulasi pelanggaran siswa per hari yang dapat disaring menurut tingkat, kelas, tanggal, dan kategori.',
    },
    bulanan: {
      title: 'Kedisiplinan — Rekap Pelanggaran Bulanan',
      description:
        'Ringkasan akumulasi kasus dan poin pelanggaran siswa dalam satu bulan berdasarkan tingkat, kelas, dan kategori.',
    },
    tahunan: {
      title: 'Kedisiplinan — Rekap Pelanggaran Tahunan',
      description:
        'Rekapitulasi tahunan dan per semester atas catatan pelanggaran siswa beserta status pembinaannya.',
    },
    'tindak-lanjut': {
      title: 'Kedisiplinan — Tindak Lanjut',
      description:
        'Pemantauan proses pembinaan, konseling BK, surat peringatan, dan penyelesaian tindak lanjut pelanggaran siswa.',
    },
    point: {
      title: 'Kedisiplinan — Data Point',
      description:
        'Rekap akumulasi poin pelanggaran per siswa beserta kategori ambang batas pembinaan kedisiplinan.',
    },
  };

  const filteredRules = useMemo(() => {
    return violationRules.filter((rule) => {
      return categoryFilter === 'ALL' || rule.category === categoryFilter;
    });
  }, [violationRules, categoryFilter]);

  const showTopFilterBar = section !== 'kategori' && section !== 'catat';

  return (
    <div className="space-y-6">
      {/* Top Header: Keterangan di atas, Filter Tingkat & Kelas di bawah (untuk Rekap, Tindak Lanjut, Data Point) */}
      <div className="bg-gradient-to-r from-red-50/90 via-white to-orange-50/80 border border-red-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
        <div className={showTopFilterBar ? 'border-b border-red-200/60 pb-4' : ''}>
          <h2 className="text-xl font-bold text-slate-900">{sectionMeta[section].title}</h2>
          <p className="text-sm text-slate-600 mt-1">{sectionMeta[section].description}</p>
        </div>

        {showTopFilterBar && (
          <div className="flex flex-wrap items-end justify-between gap-3">
            {/* Filter & Action Controls */}
            <div className="flex flex-wrap items-end gap-2.5">
              <div className="flex flex-col gap-1">
                <label
                  htmlFor="discipline-grade-level"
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
                  id="discipline-grade-level"
                  value={effectiveFilterGradeLevel}
                  disabled={lockClassSelection}
                  onChange={(e) => {
                    setFilterGradeLevel(e.target.value);
                    setFilterClassId('ALL');
                    setFilterStudentId('ALL');
                  }}
                  aria-label="Filter Kelas Tingkat Kedisiplinan"
                  className="px-3 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-red-500 min-w-[155px]"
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
                  htmlFor="discipline-class-choice"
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
                  id="discipline-class-choice"
                  value={effectiveFilterClassId}
                  onChange={(e) => {
                    setFilterClassId(e.target.value);
                    setFilterStudentId('ALL');
                  }}
                  disabled={lockClassSelection || filterClassesByGrade.length === 0}
                  aria-label="Filter Kelas Kedisiplinan"
                  className="px-3 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-red-500 min-w-[175px]"
                >
                  {!lockClassSelection && (
                    <option value="ALL">
                      {!effectiveFilterGradeLevel
                        ? 'Semua Kelas'
                        : `Semua Kelas (${effectiveFilterGradeLevel})`}
                    </option>
                  )}
                  {filterClassesByGrade.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.name}
                    </option>
                  ))}
                </select>
              </div>

              <div className="flex flex-col gap-1">
                <label
                  htmlFor="discipline-student-choice"
                  className="text-[11px] font-semibold text-slate-600 inline-flex items-center gap-1"
                >
                  <span>3. Pilih Nama Siswa</span>
                  {lockStudentSelection && (
                    <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                      <Lock className="w-2.5 h-2.5" />
                      Terkunci
                    </span>
                  )}
                </label>
                <select
                  id="discipline-student-choice"
                  value={effectiveFilterStudentId}
                  onChange={(e) => setFilterStudentId(e.target.value)}
                  disabled={lockStudentSelection || filterStudentsOptions.length === 0}
                  aria-label="Filter Nama Siswa Kedisiplinan"
                  className="px-3 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-red-500 min-w-[210px] max-w-[260px]"
                >
                  {!lockStudentSelection && <option value="ALL">Semua Siswa</option>}
                  {(lockStudentSelection
                    ? filterStudentsOptions.filter((stu) => stu.id === effectiveFilterStudentId)
                    : filterStudentsOptions
                  ).map((stu) => {
                    const clsName = classes.find((c) => c.id === stu.classId)?.name;
                    return (
                      <option key={stu.id} value={stu.id}>
                        {stu.name}
                        {effectiveFilterClassId === 'ALL' && clsName ? ` — ${clsName}` : ''}
                        {stu.nis ? ` (${stu.nis})` : ''}
                      </option>
                    );
                  })}
                </select>
              </div>

              {section === 'point' && (
                <button
                  type="button"
                  onClick={handleExportPointsCsv}
                  className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-indigo-800 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg transition-colors whitespace-nowrap cursor-pointer"
                >
                  <Download className="w-3.5 h-3.5" />
                  Unduh CSV Point
                </button>
              )}
            </div>
          </div>
        )}
      </div>

      {/* 4-Column Summary Strip */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-gradient-to-br from-rose-50/90 via-white to-red-50/60 border border-rose-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div className="h-1.5 bg-gradient-to-r from-red-500 to-rose-500" />
          <div className="px-5 py-4">
            <div className="text-xs font-semibold text-rose-700">Total Pelanggaran</div>
            <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
              {totalViolations}
            </div>
          </div>
        </div>
        <div className="bg-gradient-to-br from-amber-50/90 via-white to-orange-50/60 border border-amber-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div className="h-1.5 bg-gradient-to-r from-amber-500 to-orange-500" />
          <div className="px-5 py-4">
            <div className="text-xs font-semibold text-amber-800">Belum Ditindak</div>
            <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
              {pendingFollowUpCount}
            </div>
          </div>
        </div>
        <div className="bg-gradient-to-br from-emerald-50/90 via-white to-teal-50/60 border border-emerald-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div className="h-1.5 bg-gradient-to-r from-emerald-500 to-teal-500" />
          <div className="px-5 py-4">
            <div className="text-xs font-semibold text-emerald-800">Ditangani / Selesai</div>
            <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
              {handledFollowUpCount}
            </div>
          </div>
        </div>
        <div className="bg-gradient-to-br from-indigo-50/90 via-white to-violet-50/60 border border-indigo-200/80 rounded-2xl overflow-hidden shadow-xs">
          <div className="h-1.5 bg-gradient-to-r from-indigo-500 to-violet-500" />
          <div className="px-5 py-4">
            <div className="text-xs font-semibold text-indigo-800">Total Point Tercatat</div>
            <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
              {totalPointsRecorded}
            </div>
          </div>
        </div>
      </div>

      {/* SECTION: CATAT PELANGGARAN SISWA */}
      {section === 'catat' && (
        role === 'guru' ? (
          <form
            onSubmit={handleCreateRecord}
            className="bg-white border border-red-100 rounded-2xl overflow-hidden shadow-xs"
          >
            <div className="h-1.5 bg-gradient-to-r from-red-500 via-orange-500 to-amber-500" />
            <div className="p-6 space-y-4">
              <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
                <div>
                  <div className="flex items-center gap-2.5">
                    <span className="p-2 rounded-lg bg-red-100 text-red-700 shrink-0">
                      <ShieldAlert className="w-4 h-4" />
                    </span>
                    <h3 className="text-base font-semibold text-slate-900">
                      Formulir Catat Pelanggaran Siswa
                    </h3>
                  </div>
                  <p className="text-xs text-slate-500 mt-1">
                    Pilih kelas tingkat terlebih dahulu baru pilih kelas dan siswa; poin akan otomatis terakumulasi di Data Point dan masuk ke Rekap serta Tindak Lanjut.
                  </p>
                </div>
                <button
                  type="button"
                  onClick={() => onNavigateSection('kategori')}
                  className="text-xs font-semibold text-fuchsia-700 hover:text-fuchsia-800 hover:underline whitespace-nowrap cursor-pointer px-2 py-1"
                >
                  Kelola Kategori →
                </button>
              </div>

              {recError && (
                <div className="text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg p-3">
                  {recError}
                </div>
              )}
              {recNotice && (
                <div className="text-xs text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-lg p-3 flex flex-wrap items-center justify-between gap-2">
                  <span>{recNotice}</span>
                  <button
                    type="button"
                    onClick={() => onNavigateSection('harian')}
                    className="font-semibold text-emerald-900 underline cursor-pointer"
                  >
                    Lihat di Rekap Harian →
                  </button>
                </div>
              )}

              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    Tanggal Kejadian
                  </label>
                  <input
                    type="date"
                    required
                    value={recDate}
                    onChange={(e) => setRecDate(e.target.value)}
                    className="w-full px-3 py-2 text-sm font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500"
                  />
                </div>

                <div>
                  <label
                    htmlFor="rec-grade-level"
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
                    id="rec-grade-level"
                    value={effectiveRecGradeLevel}
                    disabled={lockClassSelection}
                    onChange={(e) => {
                      setRecGradeLevel(e.target.value);
                      setRecClassId('');
                      setRecStudentId('');
                    }}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-red-500"
                  >
                    {lockClassSelection ? (
                      <option value={effectiveRecGradeLevel}>{effectiveRecGradeLevel}</option>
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

                <div>
                  <label
                    htmlFor="rec-class-choice"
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
                    id="rec-class-choice"
                    value={effectiveClassId}
                    onChange={(e) => {
                      setRecClassId(e.target.value);
                      setRecStudentId('');
                    }}
                    disabled={lockClassSelection || !effectiveRecGradeLevel || recClassesByGrade.length === 0}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 disabled:cursor-not-allowed focus:outline-none focus:ring-2 focus:ring-red-500"
                  >
                    {lockClassSelection && lockedClassObj ? (
                      <option value={lockedClassObj.id}>{lockedClassObj.name}</option>
                    ) : !effectiveRecGradeLevel ? (
                      <option value="">-- Pilih Kelas Tingkat Dulu --</option>
                    ) : recClassesByGrade.length === 0 ? (
                      <option value="">Belum ada kelas</option>
                    ) : (
                      <>
                        <option value="">-- Pilih Kelas --</option>
                        {recClassesByGrade.map((c) => (
                          <option key={c.id} value={c.id}>
                            {c.name}
                          </option>
                        ))}
                      </>
                    )}
                  </select>
                </div>

                <div>
                  <label
                    htmlFor="rec-student-choice"
                    className="block text-xs font-semibold text-slate-700 mb-1.5"
                  >
                    Nama Siswa
                  </label>
                  <select
                    id="rec-student-choice"
                    value={effectiveStudentId}
                    onChange={(e) => setRecStudentId(e.target.value)}
                    disabled={!effectiveClassId || studentsInSelectedClass.length === 0}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-50 disabled:text-slate-400 disabled:opacity-75 focus:outline-none focus:ring-2 focus:ring-red-500"
                  >
                    {!effectiveClassId ? (
                      <option value="">-- Pilih Kelas Dulu --</option>
                    ) : studentsInSelectedClass.length === 0 ? (
                      <option value="">Belum ada siswa aktif di kelas ini</option>
                    ) : (
                      <>
                        <option value="">-- Pilih Siswa --</option>
                        {studentsInSelectedClass.map((s) => (
                          <option key={s.id} value={s.id}>
                            {s.name} ({s.nis})
                          </option>
                        ))}
                      </>
                    )}
                  </select>
                </div>

                <div>
                  <label
                    htmlFor="rec-total-points"
                    className="flex items-center gap-1 text-xs font-semibold text-slate-700 mb-1.5"
                  >
                    <span>Point Pelanggaran</span>
                    <Lock className="w-3 h-3 text-slate-400" />
                  </label>
                  <div className="relative">
                    <input
                      id="rec-total-points"
                      type="text"
                      readOnly
                      disabled
                      aria-readonly="true"
                      value={totalSelectedPoints}
                      className="w-full px-3 py-2 pr-10 text-sm font-mono tabular-nums font-bold text-rose-700 bg-slate-100 border border-slate-300 rounded-lg cursor-not-allowed select-none"
                    />
                    <span className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-xs font-semibold text-slate-500">
                      pt
                    </span>
                  </div>
                  <p className="text-[11px] text-slate-500 mt-1">
                    Total otomatis (tidak bisa diedit)
                  </p>
                </div>
              </div>

              <div className="space-y-2.5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <label className="block text-xs font-semibold text-slate-700">
                      Jenis Pelanggaran{' '}
                      <span className="font-normal text-slate-500">
                        (Bisa pilih lebih dari satu)
                      </span>
                    </label>
                  </div>
                  <div className="flex flex-wrap items-center gap-2">
                    <span
                      className={`px-2.5 py-1 text-xs font-semibold rounded-md font-mono tabular-nums ${
                        selectedRules.length > 0
                          ? 'bg-rose-50 text-rose-700 border border-rose-200'
                          : 'bg-slate-100 text-slate-600 border border-slate-200'
                      }`}
                    >
                      {selectedRules.length} dipilih · Total +{totalSelectedPoints} pt
                    </span>
                    {selectedRules.length > 0 && (
                      <button
                        type="button"
                        onClick={() => setSelectedRuleIds([])}
                        className="px-2.5 py-1 text-xs font-semibold text-slate-600 hover:text-rose-700 bg-white hover:bg-rose-50 border border-slate-200 rounded-md transition-colors cursor-pointer"
                      >
                        Reset Pilihan
                      </button>
                    )}
                  </div>
                </div>

                <div className="border border-slate-300 rounded-xl bg-slate-50/70 overflow-hidden">
                  <div className="px-3 py-2.5 bg-white border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                    <div className="inline-flex flex-wrap items-center gap-1 p-0.5 bg-slate-100 rounded-lg">
                      {(['ALL', 'Ringan', 'Sedang', 'Berat'] as const).map((cat) => (
                        <button
                          key={cat}
                          type="button"
                          onClick={() => setRulePickerCategory(cat)}
                          className={`px-2.5 py-1 text-xs font-semibold rounded-md transition-colors cursor-pointer ${
                            rulePickerCategory === cat
                              ? 'bg-red-600 text-white shadow-2xs'
                              : 'text-slate-600 hover:bg-white'
                          }`}
                        >
                          {cat === 'ALL' ? 'Semua' : cat}
                        </button>
                      ))}
                    </div>
                    <div className="relative w-full sm:w-64">
                      <Search className="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                      <input
                        type="text"
                        value={rulePickerSearch}
                        onChange={(e) => setRulePickerSearch(e.target.value)}
                        placeholder="Cari jenis pelanggaran..."
                        className="w-full pl-8 pr-3 py-1 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-red-500"
                      />
                    </div>
                  </div>

                  {violationRules.length === 0 ? (
                    <div className="p-6 text-center text-xs text-slate-500">
                      Belum ada daftar jenis pelanggaran. Tambahkan terlebih dahulu di menu Kategori Pelanggaran.
                    </div>
                  ) : filteredPickerRules.length === 0 ? (
                    <div className="p-6 text-center text-xs text-slate-500">
                      Tidak ada jenis pelanggaran yang cocok dengan pencarian/kategori ini.
                    </div>
                  ) : (
                    <div className="max-h-64 overflow-y-auto p-2.5 grid grid-cols-1 md:grid-cols-2 gap-2">
                      {filteredPickerRules.map((rule) => {
                        const isChecked = effectiveSelectedRuleIds.includes(rule.id);
                        const catBadgeClass =
                          rule.category === 'Berat'
                            ? 'bg-rose-100 text-rose-800'
                            : rule.category === 'Sedang'
                            ? 'bg-amber-100 text-amber-800'
                            : 'bg-sky-100 text-sky-800';
                        return (
                          <label
                            key={rule.id}
                            className={`flex items-start gap-2.5 p-2.5 rounded-lg border transition-colors cursor-pointer select-none ${
                              isChecked
                                ? 'bg-rose-50/90 border-rose-400 ring-1 ring-rose-300'
                                : 'bg-white border-slate-200 hover:border-red-300 hover:bg-red-50/20'
                            }`}
                          >
                            <input
                              type="checkbox"
                              checked={isChecked}
                              onChange={() => toggleRuleSelection(rule.id)}
                              className="mt-0.5 h-4 w-4 rounded border-slate-300 text-red-600 focus:ring-red-500 cursor-pointer shrink-0"
                            />
                            <div className="min-w-0 flex-1">
                              <div className="flex flex-wrap items-center gap-1.5 mb-0.5">
                                {rule.code && (
                                  <span className="font-mono text-[10px] font-semibold text-slate-500">
                                    {rule.code}
                                  </span>
                                )}
                                <span
                                  className={`px-1.5 py-0.5 rounded-md text-[10px] font-bold ${catBadgeClass}`}
                                >
                                  {rule.category}
                                </span>
                              </div>
                              <div className="text-xs font-medium text-slate-900 leading-snug">
                                {rule.name}
                              </div>
                            </div>
                            <span className="font-mono tabular-nums text-xs font-bold text-rose-700 whitespace-nowrap shrink-0">
                              +{rule.points} pt
                            </span>
                          </label>
                        );
                      })}
                    </div>
                  )}
                </div>

                {selectedRules.length > 0 && (
                  <div className="flex flex-wrap items-center gap-1.5 pt-0.5">
                    <span className="text-[11px] font-semibold text-slate-500 mr-1">
                      Dipilih:
                    </span>
                    {selectedRules.map((rule) => (
                      <button
                        key={rule.id}
                        type="button"
                        onClick={() => toggleRuleSelection(rule.id)}
                        title="Klik untuk membatalkan pilihan ini"
                        className="inline-flex items-center gap-1.5 px-2 py-1 text-[11px] font-medium text-rose-900 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-md transition-colors cursor-pointer"
                      >
                        <span className="truncate max-w-[220px]">{rule.name}</span>
                        <span className="font-mono tabular-nums font-bold text-rose-700">
                          +{rule.points}
                        </span>
                        <X className="w-3 h-3 text-rose-500 shrink-0" />
                      </button>
                    ))}
                  </div>
                )}
              </div>

              <div className="grid grid-cols-1 lg:grid-cols-12 gap-4 items-end">
                <div className="lg:col-span-4">
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    Guru Pelapor
                  </label>
                  <input
                    type="text"
                    value={recReporter}
                    onChange={(e) => setRecReporter(e.target.value)}
                    placeholder="Kosongkan untuk memakai Wali Kelas"
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500"
                  />
                </div>

                <div className="lg:col-span-5">
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    Kronologi / Catatan Kejadian
                  </label>
                  <input
                    type="text"
                    value={recDescription}
                    onChange={(e) => setRecDescription(e.target.value)}
                    placeholder="Jelaskan waktu, tempat, atau detail singkat kejadian..."
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-red-500"
                  />
                </div>

                <div className="lg:col-span-3">
                  <button
                    type="submit"
                    disabled={
                      recSaving ||
                      !effectiveRecGradeLevel ||
                      !effectiveClassId ||
                      !effectiveStudentId ||
                      selectedRules.length === 0
                    }
                    className="w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-red-600 to-orange-600 hover:from-red-700 hover:to-orange-700 disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer"
                  >
                    <Plus className="w-4 h-4" />
                    {recSaving
                      ? 'Menyimpan...'
                      : selectedRules.length > 1
                      ? `Simpan (${selectedRules.length} Pelanggaran)`
                      : 'Simpan Pelanggaran'}
                  </button>
                </div>
              </div>
            </div>
          </form>
        ) : (
          <div className="bg-amber-50 border border-amber-200 rounded-2xl p-5 text-sm text-amber-900">
            Fitur pencatatan pelanggaran baru hanya tersedia untuk akun Pengajar / Admin.
          </div>
        )
      )}

      {/* SECTION 0: KATEGORI PELANGGARAN */}
      {section === 'kategori' && (
        <div className="space-y-6">
          {/* 3-Column Ringkasan Kategori */}
          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            {(['Ringan', 'Sedang', 'Berat'] as ViolationCategory[]).map((cat) => {
              const rulesInCat = violationRules.filter((r) => r.category === cat);
              const incidentsInCat = disciplineRecords.filter(
                (d) => d.category === cat && d.followUpStatus !== 'Selesai'
              ).length;
              const minPt = rulesInCat.length > 0 ? Math.min(...rulesInCat.map((r) => r.points)) : 0;
              const maxPt = rulesInCat.length > 0 ? Math.max(...rulesInCat.map((r) => r.points)) : 0;
              const styleMap: Record<
                ViolationCategory,
                { card: string; bar: string; title: string; accent: string }
              > = {
                Ringan: {
                  card: 'from-sky-50/90 via-white to-blue-50/60 border-sky-200/80',
                  bar: 'from-sky-500 to-blue-500',
                  title: 'text-sky-800',
                  accent: 'text-sky-700',
                },
                Sedang: {
                  card: 'from-amber-50/90 via-white to-orange-50/60 border-amber-200/80',
                  bar: 'from-amber-500 to-orange-500',
                  title: 'text-amber-800',
                  accent: 'text-amber-700',
                },
                Berat: {
                  card: 'from-rose-50/90 via-white to-red-50/60 border-rose-200/80',
                  bar: 'from-rose-500 to-red-600',
                  title: 'text-rose-800',
                  accent: 'text-rose-700',
                },
              };
              const st = styleMap[cat];

              return (
                <div
                  key={cat}
                  className={`bg-gradient-to-br ${st.card} border rounded-2xl overflow-hidden shadow-xs`}
                >
                  <div className={`h-1.5 bg-gradient-to-r ${st.bar}`} />
                  <div className="p-5 flex items-start justify-between gap-3">
                    <div>
                      <div className={`text-xs font-bold uppercase tracking-wide ${st.title}`}>
                        Kategori {cat}
                      </div>
                      <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
                        {rulesInCat.length} jenis
                      </div>
                      <div className="text-xs text-slate-500 mt-1 font-mono tabular-nums">
                        Rentang Bobot: {minPt}–{maxPt} pt
                      </div>
                    </div>
                    <div className={`text-xs font-semibold font-mono tabular-nums ${st.accent}`}>
                      {incidentsInCat} kasus
                    </div>
                  </div>
                </div>
              );
            })}
          </div>

          {/* Master Daftar Kategori & Jenis Pelanggaran */}
          <div className="bg-white border border-fuchsia-100 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1.5 bg-gradient-to-r from-fuchsia-500 via-rose-500 to-amber-500" />
            <div className="px-6 py-4 bg-gradient-to-r from-fuchsia-50/70 via-white to-rose-50/50 border-b border-fuchsia-100 flex flex-col gap-3">
              <div>
                <h3 className="text-base font-semibold text-slate-900">
                  Master Kategori &amp; Jenis Pelanggaran Tata Tertib
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Menampilkan {filteredRules.length} dari {violationRules.length} aturan pelanggaran yang digunakan saat pencatatan.
                </p>
              </div>
              <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="inline-flex flex-wrap items-center gap-1 p-1 bg-white border border-fuchsia-100 rounded-lg self-start">
                  {(['ALL', 'Ringan', 'Sedang', 'Berat'] as const).map((cat) => (
                    <button
                      key={cat}
                      type="button"
                      onClick={() => setCategoryFilter(cat)}
                      className={`px-3 py-1 text-xs font-semibold rounded-md transition-colors cursor-pointer ${
                        categoryFilter === cat
                          ? 'bg-gradient-to-r from-fuchsia-600 to-rose-600 text-white shadow-xs'
                          : 'text-slate-600 hover:bg-fuchsia-50'
                      }`}
                    >
                      {cat === 'ALL' ? 'Semua Kategori' : cat}
                    </button>
                  ))}
                </div>

                {(role === 'guru' || isAdmin) && (
                  <div className="flex flex-wrap items-center gap-2">
                    {role === 'guru' && (
                      <>
                        <button
                          type="button"
                          onClick={handleDownloadRuleTemplate}
                          className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-fuchsia-900 bg-white hover:bg-fuchsia-50 border border-fuchsia-200 rounded-lg shadow-2xs transition-colors whitespace-nowrap cursor-pointer"
                        >
                          <Download className="w-3.5 h-3.5" />
                          Template Excel
                        </button>
                        <label
                          className={`inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 rounded-lg shadow-2xs transition-colors whitespace-nowrap ${
                            importingRules ? 'opacity-50 pointer-events-none' : 'cursor-pointer'
                          }`}
                        >
                          <FileSpreadsheet className="w-3.5 h-3.5 text-emerald-700" />
                          <span>{importingRules ? 'Mengimpor...' : 'Impor Excel'}</span>
                          <input
                            type="file"
                            accept=".xlsx,.xls,.csv"
                            disabled={importingRules}
                            onChange={handleImportRulesExcel}
                            className="hidden"
                          />
                        </label>
                        <button
                          type="button"
                          onClick={startCreateRule}
                          className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-fuchsia-600 to-rose-600 hover:from-fuchsia-700 hover:to-rose-700 rounded-lg shadow-xs transition-all whitespace-nowrap cursor-pointer"
                        >
                          <Plus className="w-3.5 h-3.5" />
                          Tambah Jenis Pelanggaran
                        </button>
                      </>
                    )}
                    {isAdmin && (
                      <button
                        type="button"
                        onClick={() => {
                          setRuleImportNotice('');
                          setConfirmDeleteAllRules(true);
                        }}
                        disabled={violationRules.length === 0 || deletingAllRules}
                        className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-lg shadow-2xs transition-colors whitespace-nowrap cursor-pointer"
                      >
                        <Trash2 className="w-3.5 h-3.5" />
                        Hapus Semua
                      </button>
                    )}
                  </div>
                )}
              </div>
            </div>

            {confirmDeleteAllRules && isAdmin && (
              <div className="mx-6 mt-4 bg-rose-50 border border-rose-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div className="text-xs text-rose-900">
                  <span className="font-bold">Konfirmasi Hapus Semua Kategori Pelanggaran: </span>
                  Seluruh {violationRules.length} jenis aturan pelanggaran tata tertib akan dihapus.
                  Tindakan ini dapat dipulihkan melalui Arsip Data Terhapus.
                </div>
                <div className="flex items-center gap-2 shrink-0">
                  <button
                    type="button"
                    onClick={() => setConfirmDeleteAllRules(false)}
                    disabled={deletingAllRules}
                    className="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer"
                  >
                    Batal
                  </button>
                  <button
                    type="button"
                    onClick={() => void handleDeleteAllRules()}
                    disabled={deletingAllRules}
                    className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-lg cursor-pointer"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                    {deletingAllRules ? 'Menghapus...' : 'Ya, Hapus Semua'}
                  </button>
                </div>
              </div>
            )}

            {ruleImportNotice && (
              <div
                className={`mx-6 mt-4 rounded-xl border px-4 py-3 text-xs flex items-center justify-between gap-3 ${
                  ruleImportTone === 'success'
                    ? 'bg-emerald-50 border-emerald-200 text-emerald-900'
                    : 'bg-amber-50 border-amber-200 text-amber-900'
                }`}
              >
                <span className="font-medium">{ruleImportNotice}</span>
                <button
                  type="button"
                  onClick={() => setRuleImportNotice('')}
                  aria-label="Tutup pemberitahuan"
                  className="p-1 hover:bg-black/5 rounded-md cursor-pointer shrink-0"
                >
                  <X className="w-3.5 h-3.5" />
                </button>
              </div>
            )}

            {showRuleForm && role === 'guru' && (
              <form
                onSubmit={handleSaveRule}
                className="p-6 bg-fuchsia-50/40 border-b border-fuchsia-100 space-y-4"
              >
                <div className="text-sm font-bold text-slate-900">
                  {editingRuleId ? 'Edit Kategori & Aturan Pelanggaran' : 'Tambah Kategori & Aturan Pelanggaran Baru'}
                </div>
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3">
                  <div className="lg:col-span-2">
                    <label className="block text-xs font-semibold text-slate-700 mb-1">Kode</label>
                    <input
                      type="text"
                      required
                      value={ruleCode}
                      onChange={(e) => setRuleCode(e.target.value)}
                      className="w-full px-3 py-1.5 text-sm font-mono border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-fuchsia-500"
                    />
                  </div>
                  <div className="lg:col-span-5">
                    <label className="block text-xs font-semibold text-slate-700 mb-1">
                      Nama Pelanggaran
                    </label>
                    <input
                      type="text"
                      required
                      value={ruleName}
                      onChange={(e) => setRuleName(e.target.value)}
                      placeholder="Misal: Tidak membawa buku pelajaran wajib"
                      className="w-full px-3 py-1.5 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-fuchsia-500"
                    />
                  </div>
                  <div className="lg:col-span-3">
                    <label className="block text-xs font-semibold text-slate-700 mb-1">
                      Kategori
                    </label>
                    <select
                      value={ruleCategory}
                      onChange={(e) => setRuleCategory(e.target.value as ViolationCategory)}
                      className="w-full px-3 py-1.5 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-fuchsia-500"
                    >
                      <option value="Ringan">Ringan</option>
                      <option value="Sedang">Sedang</option>
                      <option value="Berat">Berat</option>
                    </select>
                  </div>
                  <div className="lg:col-span-2">
                    <label className="block text-xs font-semibold text-slate-700 mb-1">
                      Bobot Point
                    </label>
                    <input
                      type="number"
                      min={0}
                      max={100}
                      required
                      value={rulePoints}
                      onChange={(e) => setRulePoints(Number(e.target.value))}
                      className="w-full px-3 py-1.5 text-sm font-mono border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-fuchsia-500"
                    />
                  </div>
                </div>
                <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
                  <div className="flex-1">
                    <label className="block text-xs font-semibold text-slate-700 mb-1">
                      Pedoman Tindak Lanjut / Sanksi
                    </label>
                    <input
                      type="text"
                      value={ruleSanction}
                      onChange={(e) => setRuleSanction(e.target.value)}
                      placeholder="Misal: Teguran lisan & catatan wali kelas"
                      className="w-full px-3 py-1.5 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-fuchsia-500"
                    />
                  </div>
                  <div className="flex items-center gap-2 shrink-0">
                    <button
                      type="button"
                      onClick={() => setShowRuleForm(false)}
                      className="px-3.5 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-lg cursor-pointer"
                    >
                      Batal
                    </button>
                    <button
                      type="submit"
                      disabled={ruleSaving}
                      className="px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-fuchsia-600 to-rose-600 hover:from-fuchsia-700 hover:to-rose-700 disabled:opacity-50 rounded-lg cursor-pointer"
                    >
                      {ruleSaving ? 'Menyimpan...' : 'Simpan Aturan'}
                    </button>
                  </div>
                </div>
              </form>
            )}

            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-fuchsia-100 bg-gradient-to-r from-fuchsia-50/70 via-white to-rose-50/50 text-left text-xs font-semibold text-slate-700">
                    <th className="py-3 px-6 w-20">Kode</th>
                    <th className="py-3 px-4">Kategori</th>
                    <th className="py-3 px-4">Jenis Pelanggaran</th>
                    <th className="py-3 px-4 text-right">Bobot Point</th>
                    <th className="py-3 px-4">Pedoman Tindak Lanjut</th>
                    {role === 'guru' && <th className="py-3 px-6 text-right">Aksi</th>}
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {filteredRules.map((rule) => (
                    <tr key={rule.id} className="hover:bg-fuchsia-50/30 transition-colors">
                      <td className="py-3.5 px-6 font-mono tabular-nums text-xs font-semibold text-slate-600">
                        {rule.code}
                      </td>
                      <td className="py-3.5 px-4 whitespace-nowrap">
                        <span
                          className={`text-xs font-bold ${
                            rule.category === 'Berat'
                              ? 'text-rose-700'
                              : rule.category === 'Sedang'
                              ? 'text-amber-700'
                              : 'text-sky-700'
                          }`}
                        >
                          {rule.category}
                        </span>
                      </td>
                      <td className="py-3.5 px-4 font-medium text-slate-900">{rule.name}</td>
                      <td className="py-3.5 px-4 text-right font-mono tabular-nums font-bold text-indigo-800 whitespace-nowrap">
                        {rule.points} pt
                      </td>
                      <td className="py-3.5 px-4 text-xs text-slate-600">{rule.sanctionGuide}</td>
                      {role === 'guru' && (
                        <td className="py-3.5 px-6 text-right whitespace-nowrap">
                          {isAdmin && confirmDeleteRuleId === rule.id ? (
                            <div className="inline-flex items-center justify-end gap-1.5">
                              <button
                                type="button"
                                disabled={deletingRuleId === rule.id}
                                onClick={() => void handleDeleteRule(rule.id)}
                                className="px-2.5 py-1 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-md transition-colors cursor-pointer whitespace-nowrap"
                              >
                                {deletingRuleId === rule.id ? 'Menghapus...' : 'Ya, Hapus'}
                              </button>
                              <button
                                type="button"
                                disabled={deletingRuleId === rule.id}
                                onClick={() => setConfirmDeleteRuleId(null)}
                                className="px-2.5 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 disabled:opacity-50 rounded-md transition-colors cursor-pointer"
                              >
                                Batal
                              </button>
                            </div>
                          ) : (
                            <div className="inline-flex items-center gap-1">
                              <button
                                type="button"
                                onClick={() => {
                                  setConfirmDeleteRuleId(null);
                                  startEditRule(rule);
                                }}
                                title="Edit aturan"
                                className="p-1.5 text-indigo-600 hover:bg-indigo-50 rounded-lg cursor-pointer"
                              >
                                <Pencil className="w-3.5 h-3.5" />
                              </button>
                              {isAdmin && (
                                <button
                                  type="button"
                                  onClick={() => setConfirmDeleteRuleId(rule.id)}
                                  title="Hapus aturan"
                                  className="p-1.5 text-rose-600 hover:bg-rose-50 rounded-lg cursor-pointer"
                                >
                                  <Trash2 className="w-3.5 h-3.5" />
                                </button>
                              )}
                            </div>
                          )}
                        </td>
                      )}
                    </tr>
                  ))}
                  {filteredRules.length === 0 && (
                    <tr>
                      <td
                        colSpan={role === 'guru' ? 6 : 5}
                        className="py-12 text-center text-sm text-slate-500"
                      >
                        Belum ada aturan kategori pelanggaran yang sesuai dengan filter.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* SECTION 1: REKAP PELANGGARAN HARIAN */}
      {section === 'harian' && (
        <div className="bg-white border border-red-100 rounded-2xl overflow-hidden shadow-xs">
          <div className="h-1.5 bg-gradient-to-r from-rose-500 via-red-500 to-orange-500" />
          <div className="px-6 py-4 bg-gradient-to-r from-red-50/70 via-white to-orange-50/50 border-b border-red-100 flex flex-col gap-3">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div>
                <h3 className="text-base font-semibold text-slate-900">
                  Rekap Pelanggaran Harian
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Menampilkan {dailyRecapRecords.length} catatan pelanggaran kedisiplinan
                  {recapDailyDate ? ` pada tanggal ${recapDailyDate}` : ' (semua tanggal)'}
                </p>
              </div>

              <div className="flex flex-wrap items-center gap-2">
                {role === 'guru' && (
                  <button
                    type="button"
                    onClick={() => onNavigateSection('catat')}
                    className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-red-600 to-orange-600 hover:from-red-700 hover:to-orange-700 rounded-lg shadow-xs transition-all whitespace-nowrap cursor-pointer"
                  >
                    <Plus className="w-3.5 h-3.5" />
                    Catat Pelanggaran
                  </button>
                )}
                <button
                  type="button"
                  onClick={() => handleExportViolationsExcel('harian')}
                  className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 rounded-lg shadow-2xs transition-colors whitespace-nowrap cursor-pointer"
                >
                  <FileSpreadsheet className="w-3.5 h-3.5 text-emerald-700" />
                  Unduh Excel
                </button>
                {isAdmin && (
                  <button
                    type="button"
                    onClick={() => {
                      setRecError('');
                      setRecNotice('');
                      setRecListNotice('');
                      setConfirmDeleteAllRecords(true);
                    }}
                    disabled={disciplineRecords.length === 0 || deletingAllRecords}
                    className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 disabled:opacity-50 rounded-lg shadow-2xs transition-colors whitespace-nowrap cursor-pointer"
                  >
                    <Trash2 className="w-3.5 h-3.5" />
                    Hapus Semua
                  </button>
                )}
                <button
                  type="button"
                  onClick={() => onNavigateSection('kategori')}
                  className="text-xs font-semibold text-fuchsia-700 hover:text-fuchsia-800 hover:underline whitespace-nowrap cursor-pointer px-2 py-1"
                >
                  Kelola Kategori →
                </button>
              </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
              <div className="flex items-center gap-1.5">
                <input
                  type="date"
                  value={recapDailyDate}
                  onChange={(e) => setRecapDailyDate(e.target.value)}
                  aria-label="Filter Tanggal Rekap Harian"
                  className="px-2.5 py-1 text-xs font-mono border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-red-500"
                />
                <button
                  type="button"
                  onClick={() => setRecapDailyDate(todayIso)}
                  className="px-2.5 py-1 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg cursor-pointer whitespace-nowrap"
                >
                  Hari Ini
                </button>
                {recapDailyDate && (
                  <button
                    type="button"
                    onClick={() => setRecapDailyDate('')}
                    className="px-2.5 py-1 text-xs font-semibold text-slate-600 bg-white hover:bg-slate-100 border border-slate-200 rounded-lg cursor-pointer whitespace-nowrap"
                  >
                    Semua
                  </button>
                )}
              </div>

              <div className="inline-flex flex-wrap items-center gap-1 p-1 bg-white border border-red-100 rounded-lg">
                {(['ALL', 'Ringan', 'Sedang', 'Berat'] as const).map((cat) => (
                  <button
                    key={cat}
                    type="button"
                    onClick={() => setCategoryFilter(cat)}
                    className={`px-2.5 py-1 text-xs font-semibold rounded-md transition-colors cursor-pointer ${
                      categoryFilter === cat
                        ? 'bg-rose-600 text-white shadow-2xs'
                        : 'text-slate-600 hover:bg-red-50'
                    }`}
                  >
                    {cat === 'ALL' ? 'Semua' : cat}
                  </button>
                ))}
              </div>
            </div>
          </div>

          {confirmDeleteAllRecords && isAdmin && (
            <div className="mx-6 mt-4 bg-rose-50 border border-rose-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
              <div className="text-xs text-rose-900">
                <span className="font-bold">Konfirmasi Hapus Semua Daftar Pelanggaran: </span>
                Seluruh {disciplineRecords.length} catatan pelanggaran siswa akan dihapus
                sehingga poin kedisiplinan kembali ke 0. Tindakan ini dapat dipulihkan melalui
                Arsip Data Terhapus.
              </div>
              <div className="flex items-center gap-2 shrink-0">
                <button
                  type="button"
                  onClick={() => setConfirmDeleteAllRecords(false)}
                  disabled={deletingAllRecords}
                  className="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-100 border border-slate-300 rounded-lg cursor-pointer"
                >
                  Batal
                </button>
                <button
                  type="button"
                  onClick={() => void handleDeleteAllRecords()}
                  disabled={deletingAllRecords}
                  className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-lg cursor-pointer"
                >
                  <Trash2 className="w-3.5 h-3.5" />
                  {deletingAllRecords ? 'Menghapus...' : 'Ya, Hapus Semua'}
                </button>
              </div>
            </div>
          )}

          {recListNotice && (
            <div
              className={`mx-6 mt-4 rounded-xl border px-4 py-3 text-xs flex items-center justify-between gap-3 ${
                recListTone === 'success'
                  ? 'bg-emerald-50 border-emerald-200 text-emerald-900'
                  : 'bg-rose-50 border-rose-200 text-rose-900'
              }`}
            >
              <span className="font-medium">{recListNotice}</span>
              <button
                type="button"
                onClick={() => setRecListNotice('')}
                className="text-xs font-semibold underline cursor-pointer shrink-0"
              >
                Tutup
              </button>
            </div>
          )}

          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-red-100 bg-gradient-to-r from-red-50/80 via-white to-orange-50/50 text-left text-xs font-semibold text-slate-700 whitespace-nowrap">
                  <th className="py-3 px-6">Tanggal</th>
                  <th className="py-3 px-4">Nama Siswa</th>
                  <th className="py-3 px-4">Kelas</th>
                  <th className="py-3 px-4">Jenis Pelanggaran</th>
                  <th className="py-3 px-4 text-right">Point</th>
                  <th className="py-3 px-4">Tindak Lanjut</th>
                  <th className="py-3 px-4 text-center">Baca</th>
                  <th className="py-3 px-6 text-right">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {dailyRecapRecords.map((rec) => {
                  const catColor =
                    rec.category === 'Berat'
                      ? 'text-rose-700'
                      : rec.category === 'Sedang'
                      ? 'text-amber-700'
                      : 'text-sky-700';
                  const statusColor =
                    rec.followUpStatus === 'Selesai'
                      ? 'text-emerald-700'
                      : rec.followUpStatus === 'Dalam Pembinaan'
                      ? 'text-sky-700'
                      : 'text-rose-700';

                  return (
                    <tr
                      key={rec.id}
                      className={`transition-colors ${
                        rec.isCompleted
                          ? 'bg-emerald-50/20 hover:bg-emerald-50/40'
                          : 'hover:bg-red-50/30'
                      }`}
                    >
                      <td className="py-3.5 px-6 font-mono tabular-nums text-xs text-slate-600 whitespace-nowrap">
                        {rec.date}
                      </td>
                      <td className="py-3.5 px-4 font-semibold text-slate-900 whitespace-nowrap">
                        {rec.studentName}
                      </td>
                      <td className="py-3.5 px-4 text-slate-600 whitespace-nowrap">
                        {rec.className}
                      </td>
                      <td className="py-3.5 px-4 max-w-[280px] sm:max-w-[340px] whitespace-nowrap">
                        <div
                          className="truncate text-slate-900"
                          title={`${rec.violationName} · ${rec.categoryLabel}${
                            rec.description ? ` · ${rec.description}` : ''
                          }`}
                        >
                          <span className="font-medium">{rec.violationName}</span>
                          <span className={`ml-1.5 text-xs font-semibold ${catColor}`}>
                            · {rec.categoryLabel}
                          </span>
                          {rec.description && (
                            <span className="text-xs text-slate-500">
                              {' · '}
                              {truncateText(rec.description, 45)}
                            </span>
                          )}
                        </div>
                      </td>
                      <td
                        className={`py-3.5 px-4 text-right font-mono tabular-nums font-bold whitespace-nowrap ${
                          rec.isCompleted
                            ? 'bg-emerald-50/80 text-emerald-700'
                            : 'text-rose-700'
                        }`}
                        title={
                          rec.isCompleted
                            ? `Terkunci & selesai (+${rec.rawPoints} pt tidak dihitung lagi)`
                            : undefined
                        }
                      >
                        {rec.isCompleted ? (
                          <span className="inline-flex items-center justify-end gap-1.5">
                            <Lock className="w-3.5 h-3.5 shrink-0" />
                            <span className="line-through opacity-60 text-xs font-normal">
                              +{rec.rawPoints}
                            </span>
                            <span>0 pt</span>
                          </span>
                        ) : (
                          `+${rec.points} pt`
                        )}
                      </td>
                      <td className="py-3.5 px-4 whitespace-nowrap">
                        <div className={`text-xs font-semibold ${statusColor}`}>
                          {rec.followUpStatus}
                        </div>
                      </td>
                      <td className="py-3.5 px-4 text-center whitespace-nowrap">
                        <button
                          type="button"
                          onClick={() => setReadingRecord(rec)}
                          className="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg transition-colors cursor-pointer whitespace-nowrap"
                        >
                          <Eye className="w-3.5 h-3.5 shrink-0" />
                          <span>Baca</span>
                        </button>
                      </td>
                      <td className="py-3.5 px-6 text-right whitespace-nowrap">
                        {rec.isCompleted ? (
                          <span
                            className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg"
                            title="Sudah ditandai selesai dan terkunci"
                          >
                            <Lock className="w-3 h-3 shrink-0" />
                            <span>Terkunci</span>
                          </span>
                        ) : isAdmin && confirmDeleteRecordId === rec.id ? (
                          <div className="inline-flex items-center justify-end gap-1.5">
                            <button
                              type="button"
                              disabled={deletingRecordId === rec.id}
                              onClick={() => void handleDeleteRecord(rec)}
                              className="px-2.5 py-1 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-md transition-colors cursor-pointer whitespace-nowrap"
                            >
                              {deletingRecordId === rec.id ? 'Menghapus...' : 'Ya, Hapus'}
                            </button>
                            <button
                              type="button"
                              disabled={deletingRecordId === rec.id}
                              onClick={() => setConfirmDeleteRecordId(null)}
                              className="px-2.5 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 disabled:opacity-50 rounded-md transition-colors cursor-pointer"
                            >
                              Batal
                            </button>
                          </div>
                        ) : (
                          <div className="inline-flex items-center gap-1.5">
                            <button
                              type="button"
                              onClick={() => {
                                setConfirmDeleteRecordId(null);
                                onNavigateSection('tindak-lanjut');
                              }}
                              className="px-2.5 py-1 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 rounded-lg transition-colors cursor-pointer"
                            >
                              Tindak Lanjut
                            </button>
                            {isAdmin && (
                              <button
                                type="button"
                                onClick={() => {
                                  setRecError('');
                                  setConfirmDeleteRecordId(rec.id);
                                }}
                                title="Hapus catatan pelanggaran"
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
                {dailyRecapRecords.length === 0 && (
                  <tr>
                    <td colSpan={8} className="py-12 text-center text-sm text-slate-500">
                      Belum ada catatan pelanggaran harian untuk filter ini.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* SECTION 2: REKAP PELANGGARAN BULANAN */}
      {section === 'bulanan' && (
        <div className="bg-white border border-orange-100 rounded-2xl overflow-hidden shadow-xs">
          <div className="h-1.5 bg-gradient-to-r from-orange-500 via-amber-500 to-rose-500" />
          <div className="px-6 py-4 bg-gradient-to-r from-orange-50/70 via-white to-amber-50/50 border-b border-orange-100 flex flex-col gap-3">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div>
                <h3 className="text-base font-semibold text-slate-900">
                  Rekap Pelanggaran Bulanan — {formatMonthLabel(recapMonth)}
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Menampilkan {monthlyRecapRows.length} siswa (
                  {monthlyRecapRecords.filter((r) => !r.isCompleted).length} kasus aktif, +
                  {monthlyRecapRecords.reduce((s, r) => s + r.points, 0)} pt) pada{' '}
                  {formatMonthLabel(recapMonth)}
                </p>
              </div>

              <div className="flex flex-wrap items-center gap-2">
                {role === 'guru' && (
                  <button
                    type="button"
                    onClick={() => onNavigateSection('catat')}
                    className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-red-600 to-orange-600 hover:from-red-700 hover:to-orange-700 rounded-lg shadow-xs transition-all whitespace-nowrap cursor-pointer"
                  >
                    <Plus className="w-3.5 h-3.5" />
                    Catat Pelanggaran
                  </button>
                )}
                <button
                  type="button"
                  onClick={() => handleExportViolationsExcel('bulanan')}
                  className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 rounded-lg shadow-2xs transition-colors whitespace-nowrap cursor-pointer"
                >
                  <FileSpreadsheet className="w-3.5 h-3.5 text-emerald-700" />
                  Unduh Excel
                </button>
                <button
                  type="button"
                  onClick={() => onNavigateSection('kategori')}
                  className="text-xs font-semibold text-fuchsia-700 hover:text-fuchsia-800 hover:underline whitespace-nowrap cursor-pointer px-2 py-1"
                >
                  Kelola Kategori →
                </button>
              </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
              <div className="flex items-center gap-2">
                <label
                  htmlFor="disc-recap-month"
                  className="text-xs font-semibold text-slate-600"
                >
                  Pilih Bulan:
                </label>
                <input
                  id="disc-recap-month"
                  type="month"
                  value={recapMonth}
                  onChange={(e) => setRecapMonth(e.target.value || todayIso.slice(0, 7))}
                  aria-label="Pilih Bulan Rekap Bulanan"
                  className="px-2.5 py-1 text-xs font-mono border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-orange-500"
                />
              </div>

              <div className="inline-flex flex-wrap items-center gap-1 p-1 bg-white border border-orange-100 rounded-lg">
                {(['ALL', 'Ringan', 'Sedang', 'Berat'] as const).map((cat) => (
                  <button
                    key={cat}
                    type="button"
                    onClick={() => setCategoryFilter(cat)}
                    className={`px-2.5 py-1 text-xs font-semibold rounded-md transition-colors cursor-pointer ${
                      categoryFilter === cat
                        ? 'bg-orange-600 text-white shadow-2xs'
                        : 'text-slate-600 hover:bg-orange-50'
                    }`}
                  >
                    {cat === 'ALL' ? 'Semua' : cat}
                  </button>
                ))}
              </div>
            </div>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-orange-100 bg-gradient-to-r from-orange-50/80 via-white to-amber-50/50 text-left text-xs font-semibold text-slate-700 whitespace-nowrap">
                  <th className="py-3 px-6 w-14">No</th>
                  <th className="py-3 px-4">Nama Siswa</th>
                  <th className="py-3 px-4">Kelas</th>
                  <th className="py-3 px-4 text-right text-sky-700">Ringan</th>
                  <th className="py-3 px-4 text-right text-amber-700">Sedang</th>
                  <th className="py-3 px-4 text-right text-rose-700">Berat</th>
                  <th className="py-3 px-4 text-right">Total Kasus</th>
                  <th className="py-3 px-4 text-right text-rose-700">Total Point</th>
                  <th className="py-3 px-4">Rincian Pelanggaran</th>
                  <th className="py-3 px-6 text-center">Baca</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {monthlyRecapRows.map((row, idx) => (
                  <tr key={row.studentId} className="hover:bg-orange-50/30 transition-colors">
                    <td className="py-3.5 px-6 font-mono tabular-nums text-slate-500 whitespace-nowrap">
                      {idx + 1}
                    </td>
                    <td className="py-3.5 px-4 font-semibold text-slate-900 whitespace-nowrap">
                      {row.studentName}
                    </td>
                    <td className="py-3.5 px-4 text-slate-600 whitespace-nowrap">
                      {row.className}
                    </td>
                    <td className="py-3.5 px-4 text-right font-mono tabular-nums text-sky-700 font-semibold whitespace-nowrap">
                      {row.ringan}
                    </td>
                    <td className="py-3.5 px-4 text-right font-mono tabular-nums text-amber-700 font-semibold whitespace-nowrap">
                      {row.sedang}
                    </td>
                    <td className="py-3.5 px-4 text-right font-mono tabular-nums text-rose-700 font-semibold whitespace-nowrap">
                      {row.berat}
                    </td>
                    <td className="py-3.5 px-4 text-right font-mono tabular-nums font-bold text-slate-900 whitespace-nowrap">
                      {row.count}
                    </td>
                    <td
                      className={`py-3.5 px-4 text-right font-mono tabular-nums font-bold whitespace-nowrap ${
                        row.allCompleted
                          ? 'bg-emerald-50/80 text-emerald-700'
                          : 'text-rose-700'
                      }`}
                    >
                      {row.allCompleted ? (
                        <span className="inline-flex items-center justify-end gap-1">
                          <Lock className="w-3.5 h-3.5 shrink-0" />
                          <span>0 pt</span>
                        </span>
                      ) : (
                        `+${row.points} pt`
                      )}
                    </td>
                    <td className="py-3.5 px-4 text-xs text-slate-600 max-w-[240px] sm:max-w-[300px] whitespace-nowrap">
                      <div className="truncate" title={row.details.join(' · ')}>
                        {truncateText(row.details.join(' · '), 55)}
                      </div>
                    </td>
                    <td className="py-3.5 px-6 text-center whitespace-nowrap">
                      <button
                        type="button"
                        onClick={() =>
                          setReadingSummaryRow({
                            title: `Rincian Pelanggaran Bulanan — ${formatMonthLabel(recapMonth)}`,
                            studentName: row.studentName,
                            className: row.className,
                            totalPoints: row.points,
                            totalCount: row.count,
                            records: row.records,
                          })
                        }
                        className="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg transition-colors cursor-pointer whitespace-nowrap"
                      >
                        <Eye className="w-3.5 h-3.5 shrink-0" />
                        <span>Baca</span>
                      </button>
                    </td>
                  </tr>
                ))}
                {monthlyRecapRows.length === 0 && (
                  <tr>
                    <td colSpan={10} className="py-12 text-center text-sm text-slate-500">
                      Belum ada pelanggaran tercatat pada bulan {formatMonthLabel(recapMonth)}.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* SECTION 3: REKAP PELANGGARAN TAHUNAN */}
      {section === 'tahunan' && (
        <div className="bg-white border border-amber-100 rounded-2xl overflow-hidden shadow-xs">
          <div className="h-1.5 bg-gradient-to-r from-amber-500 via-orange-500 to-rose-500" />
          <div className="px-6 py-4 bg-gradient-to-r from-amber-50/70 via-white to-rose-50/50 border-b border-amber-100 flex flex-col gap-3">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div>
                <h3 className="text-base font-semibold text-slate-900">
                  Rekap Pelanggaran Tahunan — {recapYear}
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Menampilkan {yearlyRecapRows.length} siswa (
                  {yearlyRecapRecords.filter((r) => !r.isCompleted).length} kasus aktif, +
                  {yearlyRecapRecords.reduce((s, r) => s + r.points, 0)} pt) pada tahun {recapYear}
                </p>
              </div>

              <div className="flex flex-wrap items-center gap-2">
                {role === 'guru' && (
                  <button
                    type="button"
                    onClick={() => onNavigateSection('catat')}
                    className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-red-600 to-orange-600 hover:from-red-700 hover:to-orange-700 rounded-lg shadow-xs transition-all whitespace-nowrap cursor-pointer"
                  >
                    <Plus className="w-3.5 h-3.5" />
                    Catat Pelanggaran
                  </button>
                )}
                <button
                  type="button"
                  onClick={() => handleExportViolationsExcel('tahunan')}
                  className="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 rounded-lg shadow-2xs transition-colors whitespace-nowrap cursor-pointer"
                >
                  <FileSpreadsheet className="w-3.5 h-3.5 text-emerald-700" />
                  Unduh Excel
                </button>
                <button
                  type="button"
                  onClick={() => onNavigateSection('kategori')}
                  className="text-xs font-semibold text-fuchsia-700 hover:text-fuchsia-800 hover:underline whitespace-nowrap cursor-pointer px-2 py-1"
                >
                  Kelola Kategori →
                </button>
              </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
              <div className="flex flex-wrap items-center gap-1.5">
                <select
                  value={recapYear}
                  onChange={(e) => setRecapYear(e.target.value)}
                  aria-label="Pilih Tahun Rekap Tahunan"
                  className="px-2.5 py-1 text-xs font-mono font-semibold border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500"
                >
                  {recapYearOptions.map((yr) => (
                    <option key={yr} value={yr}>
                      Tahun {yr}
                    </option>
                  ))}
                </select>
                <select
                  value={yearlyPeriod}
                  onChange={(e) =>
                    setYearlyPeriod(e.target.value as YearlyPeriodFilter)
                  }
                  aria-label="Periode Tahunan"
                  className="px-2.5 py-1 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 focus:ring-amber-500"
                >
                  <option value="all">Semua (Jan–Des)</option>
                  <option value="sem1">Semester 1 (Jul–Des)</option>
                  <option value="sem2">Semester 2 (Jan–Jun)</option>
                </select>
              </div>

              <div className="inline-flex flex-wrap items-center gap-1 p-1 bg-white border border-amber-100 rounded-lg">
                {(['ALL', 'Ringan', 'Sedang', 'Berat'] as const).map((cat) => (
                  <button
                    key={cat}
                    type="button"
                    onClick={() => setCategoryFilter(cat)}
                    className={`px-2.5 py-1 text-xs font-semibold rounded-md transition-colors cursor-pointer ${
                      categoryFilter === cat
                        ? 'bg-amber-600 text-white shadow-2xs'
                        : 'text-slate-600 hover:bg-amber-50'
                    }`}
                  >
                    {cat === 'ALL' ? 'Semua' : cat}
                  </button>
                ))}
              </div>
            </div>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-amber-100 bg-gradient-to-r from-amber-50/80 via-white to-rose-50/50 text-left text-xs font-semibold text-slate-700">
                  <th className="py-3 px-6 w-14">No</th>
                  <th className="py-3 px-4">Nama Siswa</th>
                  <th className="py-3 px-4">Kelas</th>
                  <th className="py-3 px-4 text-right text-sky-700">Ringan</th>
                  <th className="py-3 px-4 text-right text-amber-700">Sedang</th>
                  <th className="py-3 px-4 text-right text-rose-700">Berat</th>
                  <th className="py-3 px-4 text-right">Total Kasus</th>
                  <th className="py-3 px-4 text-right text-rose-700">Total Point</th>
                  <th className="py-3 px-6">Status Pembinaan</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {yearlyRecapRows.map((row, idx) => {
                  const guide = getPointGuidance(row.points);
                  return (
                    <tr key={row.studentId} className="hover:bg-amber-50/30 transition-colors">
                      <td className="py-3.5 px-6 font-mono tabular-nums text-slate-500">
                        {idx + 1}
                      </td>
                      <td className="py-3.5 px-4 font-semibold text-slate-900 whitespace-nowrap">
                        {row.studentName}
                      </td>
                      <td className="py-3.5 px-4 text-slate-600 whitespace-nowrap">
                        {row.className}
                      </td>
                      <td className="py-3.5 px-4 text-right font-mono tabular-nums text-sky-700 font-semibold">
                        {row.ringan}
                      </td>
                      <td className="py-3.5 px-4 text-right font-mono tabular-nums text-amber-700 font-semibold">
                        {row.sedang}
                      </td>
                      <td className="py-3.5 px-4 text-right font-mono tabular-nums text-rose-700 font-semibold">
                        {row.berat}
                      </td>
                      <td className="py-3.5 px-4 text-right font-mono tabular-nums font-bold text-slate-900">
                        {row.count}
                      </td>
                      <td
                        className={`py-3.5 px-4 text-right font-mono tabular-nums font-bold whitespace-nowrap ${
                          row.allCompleted
                            ? 'bg-emerald-50/80 text-emerald-700'
                            : 'text-rose-700'
                        }`}
                      >
                        {row.allCompleted ? (
                          <span className="inline-flex items-center justify-end gap-1">
                            <Lock className="w-3.5 h-3.5 shrink-0" />
                            <span>0 pt</span>
                          </span>
                        ) : (
                          `+${row.points} pt`
                        )}
                      </td>
                      <td className="py-3.5 px-6 whitespace-nowrap">
                        <span className={`text-xs font-bold ${guide.textClass}`}>
                          {guide.label}
                        </span>
                      </td>
                    </tr>
                  );
                })}
                {yearlyRecapRows.length === 0 && (
                  <tr>
                    <td colSpan={9} className="py-12 text-center text-sm text-slate-500">
                      Belum ada pelanggaran tercatat pada tahun {recapYear}.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* SECTION 2: TINDAK LANJUT */}
      {section === 'tindak-lanjut' && (
        <div className="space-y-2.5">
          {/* Toolbar Status Filter */}
          <div className="bg-white border border-amber-100 rounded-xl p-3 sm:px-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 shadow-xs">
            <div>
              <h3 className="text-sm sm:text-base font-semibold text-slate-900">
                Daftar Tindak Lanjut Pembinaan Siswa
              </h3>
              <p className="text-xs text-slate-500 mt-0.5">
                Menampilkan {filteredRecords.length} catatan pelanggaran untuk ditindaklanjuti
              </p>
            </div>
            <div className="inline-flex flex-wrap items-center gap-1 p-1 bg-amber-50/70 rounded-lg self-start sm:self-auto">
              {(['ALL', 'Belum Ditindak', 'Dalam Pembinaan', 'Selesai'] as const).map((st) => (
                <button
                  key={st}
                  type="button"
                  onClick={() => setFollowUpFilter(st)}
                  className={`px-2.5 py-1 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer ${
                    followUpFilter === st
                      ? 'bg-gradient-to-r from-amber-500 to-orange-500 text-white shadow-xs'
                      : 'text-amber-950 hover:bg-white/80'
                  }`}
                >
                  {st === 'ALL' ? `Semua (${mergedDisciplineRecords.length})` : st}
                </button>
              ))}
            </div>
          </div>

          {/* Vertical Follow-Up Cards */}
          {filteredRecords.map((rec) => {
            const isEditing = activeFollowUpId === rec.id;
            const draft = followUpDrafts[rec.id];
            const topBar =
              rec.followUpStatus === 'Belum Ditindak'
                ? 'from-rose-500 to-orange-500'
                : rec.followUpStatus === 'Dalam Pembinaan'
                ? 'from-amber-400 to-sky-500'
                : 'from-emerald-500 to-teal-500';
            const statusTextClass =
              rec.followUpStatus === 'Belum Ditindak'
                ? 'text-rose-700'
                : rec.followUpStatus === 'Dalam Pembinaan'
                ? 'text-sky-700'
                : 'text-emerald-700';

            return (
              <article
                key={rec.id}
                className="bg-white border border-slate-200/90 rounded-xl overflow-hidden shadow-xs"
              >
                <div className={`h-1 w-full bg-gradient-to-r ${topBar}`} />
                <div className="p-3.5 sm:px-4 space-y-2">
                  <div className="flex flex-wrap items-start justify-between gap-2">
                    <div className="min-w-0">
                      <div className="text-xs text-slate-500 leading-snug">
                        <span className="font-semibold text-rose-700">{rec.categoryLabel}</span> ·{' '}
                        {rec.isCompleted ? (
                          <span className="inline-flex items-center gap-1 font-mono tabular-nums font-semibold text-emerald-700">
                            <Lock className="w-3 h-3 shrink-0" />
                            <span>0 Point (Terkunci · sebelumnya +{rec.rawPoints})</span>
                          </span>
                        ) : (
                          <span className="font-mono tabular-nums font-semibold text-indigo-700">
                            +{rec.points} Point
                          </span>
                        )}{' '}
                        · {rec.className} · {rec.date} · Pelapor: {rec.reportedBy}
                      </div>
                      <h4 className="text-sm sm:text-base font-bold text-slate-900 mt-0.5 leading-snug">
                        {rec.studentName}{' '}
                        <span className="text-xs font-mono font-normal text-slate-500">
                          ({rec.studentNis || '—'})
                        </span>
                      </h4>
                    </div>
                    <span className={`text-xs font-bold shrink-0 ${statusTextClass}`}>
                      {rec.followUpStatus}
                    </span>
                  </div>

                  <div>
                    <div className="text-sm font-semibold text-slate-900 leading-snug">
                      {rec.violationName}
                    </div>
                    {rec.description && (
                      <p className="text-xs sm:text-sm text-slate-600 mt-0.5 leading-snug">
                        {rec.description}
                      </p>
                    )}
                  </div>

                  {(rec.followUpAction || (rec.followUpAttachments && rec.followUpAttachments.length > 0)) && !isEditing && (
                    <div className="bg-gradient-to-br from-indigo-50/70 to-sky-50/50 border border-indigo-100 rounded-lg px-3 py-2 space-y-1.5">
                      <div className="text-xs font-semibold text-indigo-800">
                        Tindak Lanjut: {rec.followUpBy || 'Wali Kelas / Guru BK'}
                        {rec.followUpDate ? ` · ${rec.followUpDate}` : ''}
                      </div>
                      {rec.followUpAction && (
                        <p className="text-xs sm:text-sm text-slate-700 leading-snug">
                          {rec.followUpAction}
                        </p>
                      )}
                      {rec.followUpAttachments && rec.followUpAttachments.length > 0 && (
                        <div className="pt-1 flex flex-wrap items-center gap-1.5">
                          {rec.followUpAttachments.map((att, idx) => (
                            <a
                              key={att.id || att.driveFileId || idx}
                              href={att.driveUrl}
                              target="_blank"
                              rel="noopener noreferrer"
                              className="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium text-emerald-900 bg-white hover:bg-emerald-50 border border-emerald-200 rounded-md transition-colors"
                            >
                              <Paperclip className="w-3 h-3 text-emerald-700 shrink-0" />
                              <span className="truncate max-w-[190px]">{att.name}</span>
                              {att.size ? (
                                <span className="text-[10px] font-mono text-slate-500">
                                  ({formatAttachmentSize(att.size)})
                                </span>
                              ) : null}
                              <ExternalLink className="w-3 h-3 text-emerald-700 shrink-0" />
                            </a>
                          ))}
                        </div>
                      )}
                    </div>
                  )}

                  {role === 'guru' && (
                    <div className="border-t border-slate-100 pt-2">
                      {!isEditing ? (
                        <div className="flex flex-wrap items-center justify-end gap-1.5">
                          <button
                            type="button"
                            onClick={() => openFollowUpEditor(rec)}
                            className="px-3 py-1 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition-colors cursor-pointer"
                          >
                            {rec.followUpAction ? 'Ubah Tindak Lanjut' : 'Catat Tindak Lanjut'}
                          </button>
                          {rec.followUpStatus !== 'Selesai' && (
                            <button
                              type="button"
                              disabled={savingFollowUpId === rec.id}
                              onClick={() => handleSaveFollowUp(rec, 'Selesai')}
                              className="inline-flex items-center gap-1 px-3 py-1 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg transition-colors cursor-pointer"
                            >
                              <CheckCircle2 className="w-3.5 h-3.5" />
                              Tandai Selesai
                            </button>
                          )}
                          {isAdmin && rec.followUpStatus === 'Selesai' && (
                            <button
                              type="button"
                              disabled={savingFollowUpId === rec.id}
                              onClick={() => handleSaveFollowUp(rec, 'Dalam Pembinaan')}
                              className="inline-flex items-center gap-1 px-3 py-1 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg transition-colors cursor-pointer"
                              title="Batalkan status selesai khusus Administrator"
                            >
                              <RotateCcw className="w-3.5 h-3.5" />
                              Batalkan Selesai
                            </button>
                          )}
                        </div>
                      ) : (
                        <div className="space-y-2.5 pt-0.5">
                          <div>
                            <div className="text-xs font-semibold text-slate-700 mb-1">
                              Pilihan Cepat Tindakan Pembinaan
                            </div>
                            <div className="flex flex-wrap gap-1">
                              {QUICK_ACTIONS.map((qa) => (
                                <button
                                  key={qa}
                                  type="button"
                                  onClick={() =>
                                    setFollowUpDrafts((prev) => ({
                                      ...prev,
                                      [rec.id]: {
                                        ...(prev[rec.id] || {
                                          status: 'Dalam Pembinaan',
                                          date: getTodayIso(),
                                          by: 'Wali Kelas / Guru BK',
                                          attachments: rec.followUpAttachments
                                            ? [...rec.followUpAttachments]
                                            : [],
                                        }),
                                        action: qa,
                                      },
                                    }))
                                  }
                                  className="px-2 py-0.5 text-xs font-medium text-indigo-800 bg-indigo-50/80 hover:bg-indigo-100 border border-indigo-200/70 rounded-md cursor-pointer"
                                >
                                  + {qa}
                                </button>
                              ))}
                            </div>
                          </div>

                          <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                            <div>
                              <label className="block text-xs font-semibold text-slate-700 mb-1">
                                Status Tindak Lanjut
                              </label>
                              <select
                                value={draft?.status || 'Dalam Pembinaan'}
                                onChange={(e) =>
                                  setFollowUpDrafts((prev) => ({
                                    ...prev,
                                    [rec.id]: {
                                      ...prev[rec.id],
                                      status: e.target.value as FollowUpStatus,
                                    },
                                  }))
                                }
                                className="w-full px-2.5 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-indigo-600"
                              >
                                <option value="Belum Ditindak">Belum Ditindak</option>
                                <option value="Dalam Pembinaan">Dalam Pembinaan</option>
                                <option value="Selesai">Selesai</option>
                              </select>
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-700 mb-1">
                                Tanggal Tindak Lanjut
                              </label>
                              <input
                                type="date"
                                value={draft?.date || getTodayIso()}
                                onChange={(e) =>
                                  setFollowUpDrafts((prev) => ({
                                    ...prev,
                                    [rec.id]: { ...prev[rec.id], date: e.target.value },
                                  }))
                                }
                                className="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600"
                              />
                            </div>
                            <div>
                              <label className="block text-xs font-semibold text-slate-700 mb-1">
                                Penanggung Jawab
                              </label>
                              <input
                                type="text"
                                value={draft?.by || ''}
                                onChange={(e) =>
                                  setFollowUpDrafts((prev) => ({
                                    ...prev,
                                    [rec.id]: { ...prev[rec.id], by: e.target.value },
                                  }))
                                }
                                placeholder="Wali Kelas / Guru BK"
                                className="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600"
                              />
                            </div>
                          </div>

                          <div>
                            <label className="block text-xs font-semibold text-slate-700 mb-1">
                              Catatan Tindak Lanjut &amp; Pembinaan
                            </label>
                            <textarea
                              rows={2}
                              value={draft?.action || ''}
                              onChange={(e) =>
                                setFollowUpDrafts((prev) => ({
                                  ...prev,
                                  [rec.id]: { ...prev[rec.id], action: e.target.value },
                                }))
                              }
                              placeholder="Tuliskan langkah pembinaan, hasil konseling, atau kesepakatan dengan siswa/orang tua..."
                              className="w-full px-3 py-1.5 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600"
                            />
                          </div>

                          {/* Upload Bukti Dokumen / Foto (Google Drive) */}
                          <div className="bg-emerald-50/40 border border-emerald-200/80 rounded-lg p-3 space-y-2">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                              <div>
                                <div className="text-xs font-semibold text-slate-800 flex items-center gap-1.5">
                                  <Paperclip className="w-3.5 h-3.5 text-emerald-700" />
                                  <span>Bukti Dokumen / Foto (Google Drive)</span>
                                </div>
                                <p className="text-[11px] text-slate-500 mt-0.5">
                                  File otomatis diunggah ke Folder Drive ID:{' '}
                                  <span className="font-mono text-slate-700">
                                    {effectiveEvidenceFolderId}
                                  </span>{' '}
                                  (Maks. 10 MB per file: foto, PDF, Word, Excel).
                                </p>
                              </div>
                              <label
                                className={`inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg border transition-colors ${
                                  uploadingEvidenceId === rec.id || !hasEvidenceDriveConfig
                                    ? 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed'
                                    : 'bg-white text-emerald-800 border-emerald-300 hover:bg-emerald-50 cursor-pointer'
                                }`}
                              >
                                {uploadingEvidenceId === rec.id ? (
                                  <Loader2 className="w-3.5 h-3.5 animate-spin" />
                                ) : (
                                  <Upload className="w-3.5 h-3.5" />
                                )}
                                <span>
                                  {uploadingEvidenceId === rec.id
                                    ? 'Mengunggah ke Drive...'
                                    : 'Unggah Bukti Dokumen / Foto'}
                                </span>
                                <input
                                  type="file"
                                  multiple
                                  accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt"
                                  disabled={
                                    uploadingEvidenceId === rec.id || !hasEvidenceDriveConfig
                                  }
                                  onChange={(e) => {
                                    const files = e.target.files;
                                    void handleUploadEvidenceFiles(rec, files);
                                    e.target.value = '';
                                  }}
                                  className="hidden"
                                />
                              </label>
                            </div>

                            {!hasEvidenceDriveConfig && (
                              <div className="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 rounded-md px-2.5 py-1.5">
                                Koneksi Web App Google Apps Script Drive belum diatur. Silakan buka menu{' '}
                                <span className="font-semibold">Backup &amp; Restore</span> untuk
                                mengisi URL Web App Apps Script Google Drive agar bukti dokumen/foto
                                dapat diunggah.
                              </div>
                            )}

                            {evidenceUploadError[rec.id] && (
                              <div className="text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-md px-2.5 py-1.5">
                                {evidenceUploadError[rec.id]}
                              </div>
                            )}

                            {draft?.attachments && draft.attachments.length > 0 && (
                              <div className="space-y-1.5 pt-1">
                                {draft.attachments.map((att, idx) => (
                                  <div
                                    key={att.id || att.driveFileId || idx}
                                    className="flex flex-wrap items-center justify-between gap-2 bg-white border border-emerald-200 rounded-md px-2.5 py-1.5 text-xs"
                                  >
                                    <div className="flex items-center gap-2 min-w-0">
                                      <FileText className="w-3.5 h-3.5 text-emerald-700 shrink-0" />
                                      <span className="font-medium text-slate-800 truncate">
                                        {att.name}
                                      </span>
                                      {att.size ? (
                                        <span className="text-[11px] font-mono text-slate-500 shrink-0">
                                          {formatAttachmentSize(att.size)}
                                        </span>
                                      ) : null}
                                    </div>
                                    <div className="flex items-center gap-1.5 shrink-0">
                                      {att.driveUrl && (
                                        <a
                                          href={att.driveUrl}
                                          target="_blank"
                                          rel="noopener noreferrer"
                                          className="inline-flex items-center gap-1 px-2 py-0.5 text-[11px] font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded border border-indigo-200"
                                        >
                                          <span>Lihat di Drive</span>
                                          <ExternalLink className="w-3 h-3" />
                                        </a>
                                      )}
                                      <button
                                        type="button"
                                        onClick={() => handleRemoveDraftAttachment(rec.id, idx)}
                                        title="Hapus lampiran ini"
                                        className="p-1 text-rose-600 hover:bg-rose-50 rounded cursor-pointer"
                                      >
                                        <Trash2 className="w-3.5 h-3.5" />
                                      </button>
                                    </div>
                                  </div>
                                ))}
                              </div>
                            )}
                          </div>

                          <div className="flex flex-wrap items-center justify-end gap-1.5">
                            <button
                              type="button"
                              onClick={() => setActiveFollowUpId(null)}
                              className="px-3 py-1.5 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer"
                            >
                              Batal
                            </button>
                            <button
                              type="button"
                              disabled={
                                savingFollowUpId === rec.id || uploadingEvidenceId === rec.id
                              }
                              onClick={() => handleSaveFollowUp(rec)}
                              className="px-3.5 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-700 hover:to-blue-700 disabled:opacity-50 rounded-lg cursor-pointer"
                            >
                              {savingFollowUpId === rec.id ? 'Menyimpan...' : 'Simpan Tindak Lanjut'}
                            </button>
                          </div>
                        </div>
                      )}
                    </div>
                  )}
                </div>
              </article>
            );
          })}

          {filteredRecords.length === 0 && (
            <div className="bg-white border border-slate-200 rounded-xl p-8 text-center text-sm text-slate-500">
              Tidak ada catatan pelanggaran yang sesuai dengan filter tindak lanjut.
            </div>
          )}
        </div>
      )}

      {/* SECTION 3: DATA POINT */}
      {section === 'point' && (
        <div className="space-y-6">
          {/* Pedoman Ambang Point */}
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div className="bg-gradient-to-br from-emerald-50/80 via-white to-teal-50/50 border border-emerald-200 rounded-2xl overflow-hidden shadow-xs">
              <div className="h-1 bg-gradient-to-r from-emerald-500 to-teal-500" />
              <div className="p-4">
                <div className="text-xs font-mono font-bold text-emerald-800">0 – 15 Poin</div>
                <div className="text-xs font-semibold text-slate-800 mt-1">
                  Baik / Pembinaan Ringan
                </div>
                <div className="text-xs text-slate-500 mt-0.5">Teguran lisan &amp; pengingat</div>
              </div>
            </div>
            <div className="bg-gradient-to-br from-sky-50/80 via-white to-blue-50/50 border border-sky-200 rounded-2xl overflow-hidden shadow-xs">
              <div className="h-1 bg-gradient-to-r from-sky-500 to-blue-500" />
              <div className="p-4">
                <div className="text-xs font-mono font-bold text-sky-800">16 – 40 Poin</div>
                <div className="text-xs font-semibold text-slate-800 mt-1">
                  Pembinaan Wali Kelas
                </div>
                <div className="text-xs text-slate-500 mt-0.5">
                  Komitmen tertulis &amp; pantauan
                </div>
              </div>
            </div>
            <div className="bg-gradient-to-br from-amber-50/80 via-white to-orange-50/50 border border-amber-200 rounded-2xl overflow-hidden shadow-xs">
              <div className="h-1 bg-gradient-to-r from-amber-500 to-orange-500" />
              <div className="p-4">
                <div className="text-xs font-mono font-bold text-amber-800">41 – 75 Poin</div>
                <div className="text-xs font-semibold text-slate-800 mt-1">
                  Konseling BK &amp; SP
                </div>
                <div className="text-xs text-slate-500 mt-0.5">
                  Surat peringatan &amp; pemberitahuan wali
                </div>
              </div>
            </div>
            <div className="bg-gradient-to-br from-rose-50/80 via-white to-red-50/50 border border-rose-200 rounded-2xl overflow-hidden shadow-xs">
              <div className="h-1 bg-gradient-to-r from-rose-500 to-red-500" />
              <div className="p-4">
                <div className="text-xs font-mono font-bold text-rose-800">&gt; 75 Poin</div>
                <div className="text-xs font-semibold text-slate-800 mt-1">
                  Panggilan Orang Tua
                </div>
                <div className="text-xs text-slate-500 mt-0.5">
                  Pembinaan khusus &amp; sanksi berat
                </div>
              </div>
            </div>
          </div>

          {/* Tabel Akumulasi Point Per Siswa */}
          <div className="bg-white border border-indigo-100 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1.5 bg-gradient-to-r from-indigo-500 via-violet-500 to-rose-500" />
            <div className="px-6 py-4 bg-gradient-to-r from-indigo-50/70 via-white to-violet-50/50 border-b border-indigo-100">
              <h3 className="text-base font-semibold text-slate-900">
                Rekap Akumulasi Point Kedisiplinan Siswa
              </h3>
              <p className="text-xs text-slate-500 mt-0.5">
                Menampilkan {studentPointRows.length} siswa aktif, diurutkan dari total point tertinggi
              </p>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-indigo-100 bg-gradient-to-r from-indigo-50/80 via-white to-violet-50/50 text-left text-xs font-semibold text-indigo-950">
                    <th className="py-3 px-6 w-14">No</th>
                    <th className="py-3 px-4">NIS</th>
                    <th className="py-3 px-4">NISN</th>
                    <th className="py-3 px-4">Nama Siswa</th>
                    <th className="py-3 px-4">Kelas</th>
                    <th className="py-3 px-4 text-right text-sky-700">Ringan</th>
                    <th className="py-3 px-4 text-right text-amber-700">Sedang</th>
                    <th className="py-3 px-4 text-right text-rose-700">Berat</th>
                    <th className="py-3 px-4 text-right">Jml Kasus</th>
                    <th className="py-3 px-4 text-right text-indigo-900">Total Point</th>
                    <th className="py-3 px-6">Status Pembinaan</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {studentPointRows.map((row, idx) => {
                    const guide = getPointGuidance(row.totalPoints);
                    return (
                      <tr key={row.student.id} className="hover:bg-indigo-50/35 transition-colors">
                        <td className="py-3 px-6 font-mono tabular-nums text-slate-500">
                          {idx + 1}
                        </td>
                        <td className="py-3 px-4 font-mono tabular-nums text-slate-600">
                          {row.student.nis}
                        </td>
                        <td className="py-3 px-4 font-mono tabular-nums text-slate-600">
                          {row.student.nisn || '—'}
                        </td>
                        <td className="py-3 px-4 font-semibold text-slate-900">
                          {row.student.name}
                        </td>
                        <td className="py-3 px-4 text-slate-600 whitespace-nowrap">
                          {row.className}
                        </td>
                        <td className="py-3 px-4 text-right font-mono tabular-nums text-sky-700">
                          {row.ringanCount}
                        </td>
                        <td className="py-3 px-4 text-right font-mono tabular-nums text-amber-700">
                          {row.sedangCount}
                        </td>
                        <td className="py-3 px-4 text-right font-mono tabular-nums text-rose-700">
                          {row.beratCount}
                        </td>
                        <td className="py-3 px-4 text-right font-mono tabular-nums text-slate-700">
                          {row.violationCount}
                        </td>
                        <td className="py-3 px-4 text-right font-mono tabular-nums font-bold text-indigo-950">
                          {row.totalPoints} pt
                        </td>
                        <td className="py-3 px-6 whitespace-nowrap">
                          <span className={`text-xs font-semibold ${guide.textClass}`}>
                            {guide.label}
                          </span>
                        </td>
                      </tr>
                    );
                  })}
                  {studentPointRows.length === 0 && (
                    <tr>
                      <td colSpan={11} className="py-12 text-center text-sm text-slate-500">
                        Tidak ada data siswa yang sesuai dengan filter.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}

      {/* Modal Detail Baca Kelengkapan Pelanggaran */}
      {readingRecord && (
        <div
          className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
          onClick={() => setReadingRecord(null)}
        >
          <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="discipline-read-modal-title"
            className="w-full max-w-xl bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="h-1.5 bg-gradient-to-r from-rose-500 via-red-500 to-indigo-500" />
            <div className="px-6 py-4 border-b border-slate-100 flex items-start justify-between gap-4">
              <div>
                <h3
                  id="discipline-read-modal-title"
                  className="text-base font-bold text-slate-900"
                >
                  Detail Catatan Pelanggaran
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  <span className="font-mono tabular-nums">{readingRecord.date}</span>
                  {' · '}
                  <span
                    className={`font-semibold ${
                      readingRecord.category === 'Berat'
                        ? 'text-rose-700'
                        : readingRecord.category === 'Sedang'
                        ? 'text-amber-700'
                        : 'text-sky-700'
                    }`}
                  >
                    Kategori {readingRecord.categoryLabel}
                  </span>
                  {' · '}
                  {readingRecord.isCompleted ? (
                    <span className="inline-flex items-center gap-1 font-mono tabular-nums font-bold text-emerald-700">
                      <Lock className="w-3 h-3 shrink-0" />
                      <span>0 pt (Terkunci · sebelumnya +{readingRecord.rawPoints} pt)</span>
                    </span>
                  ) : (
                    <span className="font-mono tabular-nums font-bold text-rose-700">
                      +{readingRecord.points} pt
                    </span>
                  )}
                </p>
              </div>
              <button
                type="button"
                onClick={() => setReadingRecord(null)}
                aria-label="Tutup detail pelanggaran"
                className="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-lg transition-colors cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            {(() => {
              const statusColor =
                readingRecord.followUpStatus === 'Selesai'
                  ? 'text-emerald-700'
                  : readingRecord.followUpStatus === 'Dalam Pembinaan'
                  ? 'text-sky-700'
                  : 'text-rose-700';

              return (
                <div className="p-6 space-y-4 max-h-[75vh] overflow-y-auto text-sm">
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50 border border-slate-200/80 rounded-xl p-3.5">
                    <div>
                      <div className="text-[11px] font-semibold text-slate-500">Nama Siswa</div>
                      <div className="font-semibold text-slate-900 mt-0.5">
                        {readingRecord.studentName}
                      </div>
                      {readingRecord.studentNis && (
                        <div className="text-xs font-mono tabular-nums text-slate-500">
                          NIS {readingRecord.studentNis}
                        </div>
                      )}
                    </div>
                    <div>
                      <div className="text-[11px] font-semibold text-slate-500">Kelas &amp; Pelapor</div>
                      <div className="font-semibold text-slate-900 mt-0.5">{readingRecord.className}</div>
                      <div className="text-xs text-slate-500">
                        Dicatat oleh: {readingRecord.reportedBy || 'Guru / Petugas'}
                      </div>
                    </div>
                  </div>

                  <div>
                    <div className="text-xs font-semibold text-slate-500 mb-1">
                      Jenis Pelanggaran
                    </div>
                    <div className="font-semibold text-slate-900 leading-relaxed">
                      {readingRecord.violationName}
                    </div>
                    {readingRecord.items.length > 1 && (
                      <ul className="mt-2 space-y-1 bg-slate-50 border border-slate-200/80 rounded-xl p-3 text-xs">
                        {readingRecord.items.map((item, idx) => (
                          <li key={item.id} className="flex items-center justify-between gap-2 text-slate-700">
                            <span>
                              {idx + 1}. {item.violationName}{' '}
                              <span className="text-slate-500">({item.category})</span>
                            </span>
                            <span className="font-mono tabular-nums font-semibold text-rose-700 shrink-0">
                              +{item.points} pt
                            </span>
                          </li>
                        ))}
                      </ul>
                    )}
                  </div>

                  <div>
                    <div className="text-xs font-semibold text-slate-500 mb-1">
                      Keterangan / Deskripsi Lengkap
                    </div>
                    <div className="p-3.5 bg-red-50/40 border border-red-100 rounded-xl text-slate-700 text-xs sm:text-sm leading-relaxed whitespace-pre-wrap">
                      {readingRecord.description?.trim()
                        ? readingRecord.description
                        : 'Tidak ada keterangan tambahan.'}
                    </div>
                  </div>

                  <div className="border-t border-slate-100 pt-3.5 space-y-1.5">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <span className="text-xs font-semibold text-slate-500">
                        Status Tindak Lanjut
                      </span>
                      <span className={`text-xs font-bold ${statusColor}`}>
                        {readingRecord.followUpStatus}
                      </span>
                    </div>
                    {(readingRecord.followUpAction ||
                      (readingRecord.followUpAttachments &&
                        readingRecord.followUpAttachments.length > 0)) && (
                      <div className="text-xs text-slate-700 bg-amber-50/60 border border-amber-100 rounded-xl p-3 space-y-1.5 whitespace-pre-wrap">
                        {readingRecord.followUpAction && (
                          <div>
                            <span className="font-semibold text-slate-900">
                              Catatan Pembinaan:{' '}
                            </span>
                            {readingRecord.followUpAction}
                          </div>
                        )}
                        {(readingRecord.followUpBy || readingRecord.followUpDate) && (
                          <div className="text-[11px] text-slate-500">
                            {readingRecord.followUpBy || 'Wali Kelas / Guru BK'}
                            {readingRecord.followUpDate ? ` · ${readingRecord.followUpDate}` : ''}
                          </div>
                        )}
                        {readingRecord.followUpAttachments &&
                          readingRecord.followUpAttachments.length > 0 && (
                            <div className="pt-1 flex flex-wrap items-center gap-1.5">
                              {readingRecord.followUpAttachments.map((att, idx) => (
                                <a
                                  key={att.id || att.driveFileId || idx}
                                  href={att.driveUrl}
                                  target="_blank"
                                  rel="noopener noreferrer"
                                  className="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium text-emerald-900 bg-white hover:bg-emerald-50 border border-emerald-200 rounded-md"
                                >
                                  <Paperclip className="w-3 h-3 text-emerald-700 shrink-0" />
                                  <span className="truncate max-w-[200px]">{att.name}</span>
                                  <ExternalLink className="w-3 h-3 text-emerald-700 shrink-0" />
                                </a>
                              ))}
                            </div>
                          )}
                      </div>
                    )}
                  </div>
                </div>
              );
            })()}

            <div className="px-6 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-2">
              <button
                type="button"
                onClick={() => {
                  setReadingRecord(null);
                  onNavigateSection('tindak-lanjut');
                }}
                className="px-3.5 py-2 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg transition-colors cursor-pointer whitespace-nowrap"
              >
                Kelola Tindak Lanjut
              </button>
              <button
                type="button"
                onClick={() => setReadingRecord(null)}
                className="px-4 py-2 text-xs font-semibold text-white bg-slate-900 hover:bg-slate-800 rounded-lg transition-colors cursor-pointer whitespace-nowrap"
              >
                Tutup
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Modal Detail Baca Rincian Pelanggaran Bulanan */}
      {readingSummaryRow && (
        <div
          className="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
          onClick={() => setReadingSummaryRow(null)}
        >
          <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="discipline-summary-read-modal-title"
            className="w-full max-w-2xl bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="h-1.5 bg-gradient-to-r from-orange-500 via-amber-500 to-rose-500" />
            <div className="px-6 py-4 border-b border-slate-100 flex items-start justify-between gap-4">
              <div>
                <h3
                  id="discipline-summary-read-modal-title"
                  className="text-base font-bold text-slate-900"
                >
                  {readingSummaryRow.title}
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  <span className="font-semibold text-slate-800">
                    {readingSummaryRow.studentName}
                  </span>
                  {' · '}
                  <span>{readingSummaryRow.className}</span>
                  {' · '}
                  <span className="font-mono tabular-nums font-semibold">
                    {readingSummaryRow.totalCount} kasus
                  </span>
                  {' · '}
                  <span className="font-mono tabular-nums font-bold text-rose-700">
                    +{readingSummaryRow.totalPoints} pt
                  </span>
                </p>
              </div>
              <button
                type="button"
                onClick={() => setReadingSummaryRow(null)}
                aria-label="Tutup rincian pelanggaran"
                className="p-1.5 text-slate-400 hover:text-slate-700 hover:bg-slate-100 rounded-lg transition-colors cursor-pointer"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <div className="p-6 space-y-3 max-h-[70vh] overflow-y-auto">
              {readingSummaryRow.records.map((rec, i) => {
                const catColor =
                  rec.category === 'Berat'
                    ? 'text-rose-700'
                    : rec.category === 'Sedang'
                    ? 'text-amber-700'
                    : 'text-sky-700';
                const statusColor =
                  rec.followUpStatus === 'Selesai'
                    ? 'text-emerald-700'
                    : rec.followUpStatus === 'Dalam Pembinaan'
                    ? 'text-sky-700'
                    : 'text-rose-700';

                return (
                  <div
                    key={rec.id}
                    className="p-4 rounded-xl border border-slate-200 bg-slate-50/70 space-y-2"
                  >
                    <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                      <div className="flex flex-wrap items-center gap-2 text-slate-600">
                        <span className="font-mono tabular-nums font-semibold text-slate-800">
                          #{i + 1} · {rec.date}
                        </span>
                        <span aria-hidden="true">·</span>
                        <span className={`font-semibold ${catColor}`}>{rec.categoryLabel}</span>
                        <span aria-hidden="true">·</span>
                        <span className={`font-semibold ${statusColor}`}>
                          {rec.followUpStatus}
                        </span>
                      </div>
                      {rec.isCompleted ? (
                        <span className="inline-flex items-center gap-1 font-mono tabular-nums font-bold text-emerald-700">
                          <Lock className="w-3 h-3 shrink-0" />
                          <span className="line-through opacity-60 text-[11px] font-normal">
                            +{rec.rawPoints}
                          </span>
                          <span>0 pt</span>
                        </span>
                      ) : (
                        <span className="font-mono tabular-nums font-bold text-rose-700">
                          +{rec.points} pt
                        </span>
                      )}
                    </div>

                    <div className="text-sm font-semibold text-slate-900 leading-snug">
                      {rec.violationName}
                    </div>
                    {rec.items.length > 1 && (
                      <ul className="space-y-0.5 bg-white/80 border border-slate-200/80 rounded-lg px-3 py-2 text-xs">
                        {rec.items.map((item, idx) => (
                          <li key={item.id} className="flex items-center justify-between gap-2 text-slate-700">
                            <span>
                              {idx + 1}. {item.violationName}{' '}
                              <span className="text-slate-500">({item.category})</span>
                            </span>
                            <span className="font-mono tabular-nums font-semibold text-rose-700 shrink-0">
                              +{item.points} pt
                            </span>
                          </li>
                        ))}
                      </ul>
                    )}

                    <div className="text-xs text-slate-700 bg-white border border-slate-200/80 rounded-lg p-3 leading-relaxed whitespace-pre-wrap">
                      {rec.description?.trim()
                        ? rec.description
                        : 'Tidak ada keterangan tambahan.'}
                    </div>

                    <div className="text-[11px] text-slate-500 flex flex-wrap items-center justify-between gap-2">
                      <span>Dicatat oleh: {rec.reportedBy || 'Guru / Petugas'}</span>
                      {rec.followUpAction && (
                        <span className="text-slate-600">
                          Tindak lanjut: {rec.followUpAction}
                        </span>
                      )}
                    </div>
                    {rec.followUpAttachments && rec.followUpAttachments.length > 0 && (
                      <div className="pt-1 flex flex-wrap items-center gap-1.5">
                        {rec.followUpAttachments.map((att, idx) => (
                          <a
                            key={att.id || att.driveFileId || idx}
                            href={att.driveUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex items-center gap-1 px-2 py-0.5 text-[11px] font-medium text-emerald-900 bg-white hover:bg-emerald-50 border border-emerald-200 rounded"
                          >
                            <Paperclip className="w-3 h-3 text-emerald-700 shrink-0" />
                            <span className="truncate max-w-[180px]">{att.name}</span>
                            <ExternalLink className="w-3 h-3 text-emerald-700 shrink-0" />
                          </a>
                        ))}
                      </div>
                    )}
                  </div>
                );
              })}
            </div>

            <div className="px-6 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-2">
              <button
                type="button"
                onClick={() => {
                  setReadingSummaryRow(null);
                  onNavigateSection('tindak-lanjut');
                }}
                className="px-3.5 py-2 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg transition-colors cursor-pointer whitespace-nowrap"
              >
                Kelola Tindak Lanjut
              </button>
              <button
                type="button"
                onClick={() => setReadingSummaryRow(null)}
                className="px-4 py-2 text-xs font-semibold text-white bg-slate-900 hover:bg-slate-800 rounded-lg transition-colors cursor-pointer whitespace-nowrap"
              >
                Tutup
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
