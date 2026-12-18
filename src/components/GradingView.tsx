import {
  Award,
  BookOpen,
  Calculator,
  Download,
  FileSpreadsheet,
  FileText,
  Lock,
  Save,
  TrendingUp,
  Upload,
  Users,
} from 'lucide-react';
import jsPDF from 'jspdf';
import autoTable from 'jspdf-autotable';
import { useEffect, useMemo, useRef, useState } from 'react';
import * as XLSX from 'xlsx';
import { api } from '../api.ts';
import type {
  ClassRoom,
  GradeRecord,
  KatrolConfig,
  Student,
  StsReportSettings,
  SubjectItem,
  UserRole,
} from '../types.ts';
import {
  calcAverage,
  calculateFinalScore,
  calculateKatrolScore,
  formatScore,
  getDefaultKatrolConfig,
  getMinMax,
} from '../utils/grading.ts';

export type GradingSection = 'input' | 'rekap';

interface GradingViewProps {
  section?: GradingSection;
  classes: ClassRoom[];
  students: Student[];
  subjects: string[];
  subjectItems?: SubjectItem[];
  grades: GradeRecord[];
  katrolConfigs: KatrolConfig[];
  stsSettings?: StsReportSettings;
  role?: UserRole;
  initialClassId?: string;
  initialStudentId?: string;
  lockSelection?: boolean;
  onRefresh: () => Promise<void>;
}

interface ComputedSubjectDetail {
  avgTugas: number | null;
  avgPh: number | null;
  sts: number | null;
  stsKatrol: number | null;
  sas: number | null;
  sasKatrol: number | null;
  avgKarakter: number | null;
  finalScore: number | null;
}

interface RekapStudentMatrixRow {
  stu: Student;
  subjectScores: Record<string, number | null>;
  filledCount: number;
  total: number | null;
  average: number | null;
  rank: number | null;
}

export function GradingView({
  section = 'input',
  classes,
  students,
  subjects,
  subjectItems = [],
  grades,
  katrolConfigs,
  stsSettings,
  role = 'guru',
  initialClassId,
  initialStudentId,
  lockSelection = false,
  onRefresh,
}: GradingViewProps) {
  const isReadOnly = role === 'siswa';
  const isLockClass = Boolean(lockSelection && initialClassId);
  const isLockStudent = Boolean(lockSelection && initialStudentId);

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

  const [selectedGradeLevel, setSelectedGradeLevel] = useState<string>(() => {
    if (isLockClass && initialClassId) {
      const matched = classes.find((c) => c.id === initialClassId);
      if (matched) return matched.gradeLevel?.trim() || 'Lainnya';
    }
    return classes[0]?.gradeLevel?.trim() || gradeLevelOptions[0] || '';
  });
  const [selectedClassId, setSelectedClassId] = useState<string>(() => {
    if (isLockClass && initialClassId && classes.some((c) => c.id === initialClassId)) {
      return initialClassId;
    }
    return classes[0]?.id || '';
  });
  const [selectedSubject, setSelectedSubject] = useState<string>(subjects[0] || 'Matematika');
  const [selectedRekapSubject, setSelectedRekapSubject] = useState<string>('ALL');
  const [selectedStudentId, setSelectedStudentId] = useState<string>(() =>
    isLockStudent && initialStudentId ? initialStudentId : 'ALL'
  );

  const effectiveGradeLevel =
    isLockClass && initialClassId
      ? classes.find((c) => c.id === initialClassId)?.gradeLevel?.trim() || 'Lainnya'
      : gradeLevelOptions.includes(selectedGradeLevel)
      ? selectedGradeLevel
      : gradeLevelOptions[0] || '';

  const classesByGrade = useMemo(() => {
    if (!effectiveGradeLevel) return classes;
    return classes.filter(
      (c) => (c.gradeLevel?.trim() || 'Lainnya') === effectiveGradeLevel
    );
  }, [classes, effectiveGradeLevel]);

  const effectiveClassId =
    isLockClass && initialClassId && classes.some((c) => c.id === initialClassId)
      ? initialClassId
      : classesByGrade.some((c) => c.id === selectedClassId)
      ? selectedClassId
      : classesByGrade[0]?.id || '';

  const currentClass = useMemo(
    () => classes.find((c) => c.id === effectiveClassId) || null,
    [classes, effectiveClassId]
  );

  const effectiveSubject = subjects.includes(selectedSubject)
    ? selectedSubject
    : subjects[0] || 'Matematika';

  const effectiveRekapSubject =
    selectedRekapSubject === 'ALL' || subjects.includes(selectedRekapSubject)
      ? selectedRekapSubject
      : 'ALL';

  const classStudents = useMemo(
    () =>
      students
        .filter((s) => s.classId === effectiveClassId && s.status === 'Aktif')
        .sort((a, b) => a.name.localeCompare(b.name, 'id')),
    [students, effectiveClassId]
  );

  const effectiveStudentId =
    isLockStudent && initialStudentId && classStudents.some((s) => s.id === initialStudentId)
      ? initialStudentId
      : selectedStudentId === 'ALL' || classStudents.some((s) => s.id === selectedStudentId)
      ? selectedStudentId
      : 'ALL';

  const displayedClassStudents = useMemo(() => {
    if (effectiveStudentId === 'ALL') return classStudents;
    return classStudents.filter((s) => s.id === effectiveStudentId);
  }, [classStudents, effectiveStudentId]);

  const kkmBySubject = useMemo(() => {
    const map: Record<string, number> = {};
    for (const item of subjectItems) {
      map[item.name] = Number.isFinite(item.kkm) ? item.kkm : 75;
    }
    return map;
  }, [subjectItems]);

  // =====================================================================
  // BAGIAN 1: INPUT DATA NILAI GURU
  // =====================================================================
  const [draftRows, setDraftRows] = useState<Record<string, GradeRecord>>({});
  const [katrolDraft, setKatrolDraft] = useState<KatrolConfig>(() =>
    getDefaultKatrolConfig(effectiveClassId, effectiveSubject)
  );
  const [dirty, setDirty] = useState(false);
  const [saving, setSaving] = useState(false);
  const [saveMessage, setSaveMessage] = useState('');
  const [inputFeedbackType, setInputFeedbackType] = useState<'success' | 'error' | 'info'>('success');
  const importInputRef = useRef<HTMLInputElement | null>(null);

  useEffect(() => {
    const nextRows: Record<string, GradeRecord> = {};
    for (const stu of classStudents) {
      const id = `${effectiveClassId}__${effectiveSubject}__${stu.id}`;
      const existing = grades.find((g) => g.id === id);
      nextRows[stu.id] = existing
        ? {
            ...existing,
            tugas: [...existing.tugas],
            ph: [...existing.ph],
            karakter:
              Array.isArray(existing.karakter) && existing.karakter.length === 3
                ? [...existing.karakter]
                : [null, null, null],
          }
        : {
            id,
            studentId: stu.id,
            classId: effectiveClassId,
            subject: effectiveSubject,
            tugas: [null, null, null, null, null, null, null],
            ph: [null, null, null, null, null, null],
            sts: null,
            sas: null,
            karakter: [null, null, null],
            updatedAt: '',
          };
    }
    setDraftRows(nextRows);

    const existingKatrol = katrolConfigs.find(
      (k) => k.classId === effectiveClassId && k.subject === effectiveSubject
    );
    setKatrolDraft(
      existingKatrol
        ? { ...existingKatrol }
        : getDefaultKatrolConfig(effectiveClassId, effectiveSubject)
    );
    setDirty(false);
    setSaveMessage('');
  }, [effectiveClassId, effectiveSubject, classStudents, grades, katrolConfigs]);

  const rowList = useMemo(
    () =>
      displayedClassStudents
        .map((stu) => ({ stu, grade: draftRows[stu.id] }))
        .filter((r) => Boolean(r.grade)),
    [displayedClassStudents, draftRows]
  );

  // Use all active students in the class for min/max katrol calculation so locking to 1 student doesn't distort class katrol curve
  const allClassDraftGrades = useMemo(
    () => classStudents.map((stu) => draftRows[stu.id]).filter((g): g is GradeRecord => Boolean(g)),
    [classStudents, draftRows]
  );

  const stsObservedRange = useMemo(
    () => getMinMax(allClassDraftGrades.map((g) => g.sts)),
    [allClassDraftGrades]
  );
  const sasObservedRange = useMemo(
    () => getMinMax(allClassDraftGrades.map((g) => g.sas)),
    [allClassDraftGrades]
  );

  function parseScoreInput(raw: string): number | null {
    if (raw.trim() === '') return null;
    const num = Number(raw);
    if (Number.isNaN(num)) return null;
    return Math.max(0, Math.min(100, Math.round(num)));
  }

  function updateTugas(studentId: string, index: number, raw: string) {
    if (isReadOnly) return;
    const val = parseScoreInput(raw);
    setDraftRows((prev) => {
      const current = prev[studentId];
      if (!current) return prev;
      const nextTugas = [...current.tugas];
      nextTugas[index] = val;
      return { ...prev, [studentId]: { ...current, tugas: nextTugas } };
    });
    setDirty(true);
    setSaveMessage('');
  }

  function updatePh(studentId: string, index: number, raw: string) {
    if (isReadOnly) return;
    const val = parseScoreInput(raw);
    setDraftRows((prev) => {
      const current = prev[studentId];
      if (!current) return prev;
      const nextPh = [...current.ph];
      nextPh[index] = val;
      return { ...prev, [studentId]: { ...current, ph: nextPh } };
    });
    setDirty(true);
    setSaveMessage('');
  }

  function updateExam(studentId: string, field: 'sts' | 'sas', raw: string) {
    if (isReadOnly) return;
    const val = parseScoreInput(raw);
    setDraftRows((prev) => {
      const current = prev[studentId];
      if (!current) return prev;
      return { ...prev, [studentId]: { ...current, [field]: val } };
    });
    setDirty(true);
    setSaveMessage('');
  }

  function updateKarakter(studentId: string, index: number, raw: string) {
    if (isReadOnly) return;
    const val = parseScoreInput(raw);
    setDraftRows((prev) => {
      const current = prev[studentId];
      if (!current) return prev;
      const nextKarakter = [...(current.karakter || [null, null, null])];
      nextKarakter[index] = val;
      return { ...prev, [studentId]: { ...current, karakter: nextKarakter } };
    });
    setDirty(true);
    setSaveMessage('');
  }

  function updateKatrolField(
    field: 'stsMin' | 'stsMax' | 'sasMin' | 'sasMax' | 'scaleBase',
    value: number | 'class' | 'hundred'
  ) {
    if (isReadOnly) return;
    setKatrolDraft((prev) => ({
      ...prev,
      [field]:
        typeof value === 'number'
          ? Math.max(0, Math.min(100, Number.isNaN(value) ? 0 : value))
          : value,
    }));
    setDirty(true);
    setSaveMessage('');
  }

  async function handleSaveAll() {
    if (isReadOnly) return;
    setSaving(true);
    setSaveMessage('');
    try {
      const records = Object.values(draftRows);
      await api.saveGradesBulk(records);
      await api.saveKatrolConfig(katrolDraft);
      await onRefresh();
      setDirty(false);
      setInputFeedbackType('success');
      setSaveMessage('Semua nilai & pedoman katrol berhasil disimpan.');
    } finally {
      setSaving(false);
    }
  }

  function handleDownloadInputTemplate() {
    if (classStudents.length === 0) {
      setInputFeedbackType('error');
      setSaveMessage('Belum ada siswa aktif pada kelas ini untuk dibuatkan templat Excel.');
      return;
    }
    const headers = [
      'No',
      'NIS',
      'NISN',
      'Nama Siswa',
      'Tugas 1',
      'Tugas 2',
      'Tugas 3',
      'Tugas 4',
      'Tugas 5',
      'Tugas 6',
      'Tugas 7',
      'PH 1',
      'PH 2',
      'PH 3',
      'PH 4',
      'PH 5',
      'PH 6',
      'STS Asli',
      'SAS Asli',
      'Sikap K1',
      'Sikap K2',
      'Sikap K3',
    ];
    const rows = classStudents.map((stu, idx) => {
      const g = draftRows[stu.id];
      return [
        idx + 1,
        stu.nis,
        stu.nisn || '',
        stu.name,
        ...(g ? g.tugas : Array(7).fill(null)).map((v) => v ?? ''),
        ...(g ? g.ph : Array(6).fill(null)).map((v) => v ?? ''),
        g?.sts ?? '',
        g?.sas ?? '',
        ...(g?.karakter || [null, null, null]).map((v) => v ?? ''),
      ];
    });
    const ws = XLSX.utils.aoa_to_sheet([headers, ...rows]);
    ws['!cols'] = [
      { wch: 5 },
      { wch: 14 },
      { wch: 15 },
      { wch: 28 },
      ...Array(7).fill({ wch: 9 }),
      ...Array(6).fill({ wch: 8 }),
      { wch: 10 },
      { wch: 10 },
      ...Array(3).fill({ wch: 10 }),
    ];
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Template_Nilai');
    const safeClass = (currentClass?.name || 'Kelas').replace(/[^A-Za-z0-9_-]/g, '_');
    const safeSubject = effectiveSubject.replace(/[^A-Za-z0-9_-]/g, '_');
    XLSX.writeFile(wb, `Template_Nilai_Guru_${safeClass}_${safeSubject}.xlsx`);
    setInputFeedbackType('info');
    setSaveMessage(
      `Templat Excel untuk ${currentClass?.name || 'Kelas'} — ${effectiveSubject} berhasil diunduh.`
    );
  }

  async function handleImportInputExcel(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file || isReadOnly) return;

    try {
      const buffer = await file.arrayBuffer();
      const wb = XLSX.read(buffer, { type: 'array' });
      const firstSheet = wb.SheetNames[0];
      if (!firstSheet) throw new Error('File Excel tidak memiliki sheet yang valid.');
      const sheet = wb.Sheets[firstSheet];
      const matrix = XLSX.utils.sheet_to_json<unknown[]>(sheet, { header: 1, defval: '' });
      if (matrix.length < 2) {
        throw new Error('Isi file Excel kosong atau tidak memiliki baris data.');
      }

      const norm = (val: unknown) =>
        String(val ?? '')
          .trim()
          .toLowerCase()
          .replace(/\s+/g, ' ');

      // Locate header row (supports both Template Excel and exported files with title rows)
      let headerRowIdx = -1;
      for (let r = 0; r < Math.min(matrix.length, 15); r++) {
        const rowCells = (matrix[r] || []).map(norm);
        if (
          rowCells.includes('nis') ||
          rowCells.includes('nisn') ||
          rowCells.includes('nama siswa') ||
          rowCells.includes('nama')
        ) {
          headerRowIdx = r;
          break;
        }
      }
      if (headerRowIdx === -1) {
        throw new Error(
          'Header kolom tidak dikenali. Pastikan file memiliki kolom NIS / NISN / Nama Siswa.'
        );
      }

      const headerMap = new Map<string, number>();
      (matrix[headerRowIdx] || []).forEach((cell, colIdx) => {
        const key = norm(cell);
        if (key && !headerMap.has(key)) {
          headerMap.set(key, colIdx);
        }
      });

      const findCol = (aliases: string[]): number => {
        for (const a of aliases) {
          const idx = headerMap.get(a);
          if (idx !== undefined) return idx;
        }
        return -1;
      };

      const nisCol = findCol(['nis']);
      const nisnCol = findCol(['nisn']);
      const nameCol = findCol(['nama siswa', 'nama']);

      const tugasCols = [1, 2, 3, 4, 5, 6, 7].map((n) =>
        findCol([`tugas ${n}`, `tugas${n}`, `t${n}`, `t ${n}`])
      );
      const phCols = [1, 2, 3, 4, 5, 6].map((n) =>
        findCol([`ph ${n}`, `ph${n}`, `uh ${n}`, `uh${n}`])
      );
      const stsCol = findCol(['sts asli', 'sts']);
      const sasCol = findCol(['sas asli', 'sas']);
      const karakterCols = [1, 2, 3].map((n) =>
        findCol([`sikap k${n}`, `k${n}`, `karakter ${n}`, `sikap ${n}`])
      );

      const studentByNis = new Map<string, Student>();
      const studentByNisn = new Map<string, Student>();
      const studentByName = new Map<string, Student>();
      for (const s of classStudents) {
        if (s.nis) studentByNis.set(norm(s.nis), s);
        if (s.nisn) studentByNisn.set(norm(s.nisn), s);
        studentByName.set(norm(s.name), s);
      }

      const nextRows: Record<string, GradeRecord> = { ...draftRows };
      let matchedStudents = 0;
      let updatedCells = 0;

      for (let r = headerRowIdx + 1; r < matrix.length; r++) {
        const row = matrix[r] || [];
        const nisVal = nisCol >= 0 ? norm(row[nisCol]) : '';
        const nisnVal = nisnCol >= 0 ? norm(row[nisnCol]) : '';
        const nameVal = nameCol >= 0 ? norm(row[nameCol]) : '';
        if (!nisVal && !nisnVal && !nameVal) continue;

        const stu =
          (nisVal ? studentByNis.get(nisVal) : undefined) ||
          (nisnVal ? studentByNisn.get(nisnVal) : undefined) ||
          (nameVal ? studentByName.get(nameVal) : undefined);
        if (!stu) continue;

        matchedStudents += 1;
        const current = nextRows[stu.id] || {
          id: `${effectiveClassId}__${effectiveSubject}__${stu.id}`,
          studentId: stu.id,
          classId: effectiveClassId,
          subject: effectiveSubject,
          tugas: [null, null, null, null, null, null, null],
          ph: [null, null, null, null, null, null],
          sts: null,
          sas: null,
          karakter: [null, null, null],
          updatedAt: '',
        };

        const nextTugas = [...current.tugas];
        tugasCols.forEach((colIdx, idx) => {
          if (colIdx >= 0 && row[colIdx] !== undefined && String(row[colIdx]).trim() !== '') {
            const parsed = parseScoreInput(String(row[colIdx]));
            if (parsed !== null) {
              nextTugas[idx] = parsed;
              updatedCells += 1;
            }
          }
        });

        const nextPh = [...current.ph];
        phCols.forEach((colIdx, idx) => {
          if (colIdx >= 0 && row[colIdx] !== undefined && String(row[colIdx]).trim() !== '') {
            const parsed = parseScoreInput(String(row[colIdx]));
            if (parsed !== null) {
              nextPh[idx] = parsed;
              updatedCells += 1;
            }
          }
        });

        let nextSts = current.sts;
        if (stsCol >= 0 && row[stsCol] !== undefined && String(row[stsCol]).trim() !== '') {
          const parsed = parseScoreInput(String(row[stsCol]));
          if (parsed !== null) {
            nextSts = parsed;
            updatedCells += 1;
          }
        }

        let nextSas = current.sas;
        if (sasCol >= 0 && row[sasCol] !== undefined && String(row[sasCol]).trim() !== '') {
          const parsed = parseScoreInput(String(row[sasCol]));
          if (parsed !== null) {
            nextSas = parsed;
            updatedCells += 1;
          }
        }

        const nextKarakter = [...(current.karakter || [null, null, null])];
        karakterCols.forEach((colIdx, idx) => {
          if (colIdx >= 0 && row[colIdx] !== undefined && String(row[colIdx]).trim() !== '') {
            const parsed = parseScoreInput(String(row[colIdx]));
            if (parsed !== null) {
              nextKarakter[idx] = parsed;
              updatedCells += 1;
            }
          }
        });

        nextRows[stu.id] = {
          ...current,
          tugas: nextTugas,
          ph: nextPh,
          sts: nextSts,
          sas: nextSas,
          karakter: nextKarakter,
        };
      }

      if (matchedStudents === 0) {
        throw new Error(
          'Tidak ada siswa yang cocok dengan daftar siswa aktif kelas ini (cek kolom NIS / NISN / Nama Siswa).'
        );
      }

      setDraftRows(nextRows);
      setDirty(true);
      setInputFeedbackType('success');
      setSaveMessage(
        `Berhasil mengimpor ${updatedCells} nilai untuk ${matchedStudents} siswa. Klik "Simpan Perubahan*" untuk menyimpan ke sistem.`
      );
    } catch (err) {
      setInputFeedbackType('error');
      setSaveMessage(err instanceof Error ? err.message : 'Gagal membaca file Excel.');
    }
  }

  function handleExportInputExcel() {
    if (rowList.length === 0) return;
    const clsName = currentClass?.name || 'Kelas';
    const titleRows = [
      [`DAFTAR NILAI GURU — ${(stsSettings?.schoolName || 'SEKOLAH').toUpperCase()}`],
      [
        `Kelas: ${clsName} | Mata Pelajaran: ${effectiveSubject} | Basis Katrol: ${
          katrolDraft.scaleBase === 'hundred' ? 'Skala 0–100' : 'Min–Max Kelas'
        } (STS ${katrolDraft.stsMin}–${katrolDraft.stsMax}, SAS ${katrolDraft.sasMin}–${katrolDraft.sasMax})`,
      ],
      [],
    ];
    const headers = [
      'No',
      'NIS',
      'NISN',
      'Nama Siswa',
      'Tugas 1',
      'Tugas 2',
      'Tugas 3',
      'Tugas 4',
      'Tugas 5',
      'Tugas 6',
      'Tugas 7',
      'Rata Tugas',
      'PH 1',
      'PH 2',
      'PH 3',
      'PH 4',
      'PH 5',
      'PH 6',
      'Rata PH',
      'STS Asli',
      'STS Katrol',
      'SAS Asli',
      'SAS Katrol',
      'Sikap K1',
      'Sikap K2',
      'Sikap K3',
      'Rata Sikap',
      'Nilai Akhir',
    ];
    const body = rowList.map(({ stu, grade }, idx) => {
      const avgTugas = calcAverage(grade.tugas);
      const avgPh = calcAverage(grade.ph);
      const avgKarakter = calcAverage(grade.karakter || []);
      const stsK = calculateKatrolScore(
        grade.sts,
        stsObservedRange.min,
        stsObservedRange.max,
        katrolDraft.stsMin,
        katrolDraft.stsMax,
        katrolDraft.scaleBase
      );
      const sasK = calculateKatrolScore(
        grade.sas,
        sasObservedRange.min,
        sasObservedRange.max,
        katrolDraft.sasMin,
        katrolDraft.sasMax,
        katrolDraft.scaleBase
      );
      const finalScore = calculateFinalScore(grade, stsK, sasK);
      return [
        idx + 1,
        stu.nis,
        stu.nisn || '',
        stu.name,
        ...grade.tugas.map((v) => v ?? ''),
        avgTugas !== null ? Number(avgTugas.toFixed(1)) : '',
        ...grade.ph.map((v) => v ?? ''),
        avgPh !== null ? Number(avgPh.toFixed(1)) : '',
        grade.sts ?? '',
        stsK ?? '',
        grade.sas ?? '',
        sasK ?? '',
        ...(grade.karakter || [null, null, null]).map((v) => v ?? ''),
        avgKarakter !== null ? Number(avgKarakter.toFixed(1)) : '',
        finalScore ?? '',
      ];
    });
    const ws = XLSX.utils.aoa_to_sheet([...titleRows, headers, ...body]);
    ws['!cols'] = [
      { wch: 5 },
      { wch: 14 },
      { wch: 15 },
      { wch: 28 },
      ...Array(7).fill({ wch: 9 }),
      { wch: 11 },
      ...Array(6).fill({ wch: 8 }),
      { wch: 10 },
      { wch: 10 },
      { wch: 11 },
      { wch: 10 },
      { wch: 11 },
      ...Array(3).fill({ wch: 9 }),
      { wch: 11 },
      { wch: 12 },
    ];
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Input_Nilai_Guru');
    const safeClass = clsName.replace(/[^A-Za-z0-9_-]/g, '_');
    const safeSubject = effectiveSubject.replace(/[^A-Za-z0-9_-]/g, '_');
    XLSX.writeFile(wb, `Nilai_Guru_${safeClass}_${safeSubject}.xlsx`);
  }

  // =====================================================================
  // BAGIAN 2: REKAP DATA NILAI (LINTAS MAPEL & RINCIAN PER MAPEL)
  // =====================================================================
  const gradeMapByKey = useMemo(() => {
    const map: Record<string, GradeRecord> = {};
    for (const g of grades) {
      map[g.id] = g;
    }
    return map;
  }, [grades]);

  const katrolMapBySubject = useMemo(() => {
    const map: Record<string, KatrolConfig> = {};
    for (const subj of subjects) {
      const found = katrolConfigs.find(
        (k) => k.classId === effectiveClassId && k.subject === subj
      );
      map[subj] = found || getDefaultKatrolConfig(effectiveClassId, subj);
    }
    return map;
  }, [katrolConfigs, effectiveClassId, subjects]);

  // Compute component details for every (subject, student) in the active class
  const computedBySubjectAndStudent = useMemo(() => {
    const result: Record<string, Record<string, ComputedSubjectDetail>> = {};
    for (const subj of subjects) {
      const cfg = katrolMapBySubject[subj] || getDefaultKatrolConfig(effectiveClassId, subj);
      const classRecordsForSubject = classStudents.map((stu) => {
        const id = `${effectiveClassId}__${subj}__${stu.id}`;
        return gradeMapByKey[id] || null;
      });
      const stsObs = getMinMax(classRecordsForSubject.map((r) => r?.sts ?? null));
      const sasObs = getMinMax(classRecordsForSubject.map((r) => r?.sas ?? null));

      const stuMap: Record<string, ComputedSubjectDetail> = {};
      for (const stu of classStudents) {
        const rec = gradeMapByKey[`${effectiveClassId}__${subj}__${stu.id}`];
        if (!rec) {
          stuMap[stu.id] = {
            avgTugas: null,
            avgPh: null,
            sts: null,
            stsKatrol: null,
            sas: null,
            sasKatrol: null,
            avgKarakter: null,
            finalScore: null,
          };
          continue;
        }
        const avgTugas = calcAverage(rec.tugas || []);
        const avgPh = calcAverage(rec.ph || []);
        const avgKarakter = calcAverage(rec.karakter || []);
        const stsKatrol = calculateKatrolScore(
          rec.sts,
          stsObs.min,
          stsObs.max,
          cfg.stsMin,
          cfg.stsMax,
          cfg.scaleBase
        );
        const sasKatrol = calculateKatrolScore(
          rec.sas,
          sasObs.min,
          sasObs.max,
          cfg.sasMin,
          cfg.sasMax,
          cfg.scaleBase
        );
        const finalScore = calculateFinalScore(rec, stsKatrol, sasKatrol);
        stuMap[stu.id] = {
          avgTugas,
          avgPh,
          sts: rec.sts,
          stsKatrol,
          sas: rec.sas,
          sasKatrol,
          avgKarakter,
          finalScore,
        };
      }
      result[subj] = stuMap;
    }
    return result;
  }, [subjects, katrolMapBySubject, effectiveClassId, classStudents, gradeMapByKey]);

  const classMatrixRows = useMemo<RekapStudentMatrixRow[]>(() => {
    const raw = classStudents.map((stu) => {
      const subjectScores: Record<string, number | null> = {};
      const validScores: number[] = [];
      for (const subj of subjects) {
        const val = computedBySubjectAndStudent[subj]?.[stu.id]?.finalScore ?? null;
        subjectScores[subj] = val;
        if (typeof val === 'number' && !Number.isNaN(val)) {
          validScores.push(val);
        }
      }
      const total =
        validScores.length > 0 ? validScores.reduce((acc, v) => acc + v, 0) : null;
      const average =
        validScores.length > 0 && total !== null
          ? Math.round((total / validScores.length) * 10) / 10
          : null;
      return {
        stu,
        subjectScores,
        filledCount: validScores.length,
        total,
        average,
        rank: null as number | null,
      };
    });

    // Calculate class rank across all active students
    const rankCandidates = [...raw]
      .filter((r) => r.average !== null)
      .sort((a, b) => {
        const avgDiff = (b.average ?? 0) - (a.average ?? 0);
        if (Math.abs(avgDiff) > 0.001) return avgDiff;
        const totDiff = (b.total ?? 0) - (a.total ?? 0);
        if (Math.abs(totDiff) > 0.001) return totDiff;
        return a.stu.name.localeCompare(b.stu.name, 'id');
      });

    const rankMap: Record<string, number> = {};
    let currentRank = 0;
    let prevKey = '';
    rankCandidates.forEach((item, idx) => {
      const key = `${(item.average ?? 0).toFixed(2)}__${item.total ?? 0}`;
      if (idx === 0 || key !== prevKey) {
        currentRank = idx + 1;
        prevKey = key;
      }
      rankMap[item.stu.id] = currentRank;
    });

    return raw.map((item) => ({
      ...item,
      rank: rankMap[item.stu.id] ?? null,
    }));
  }, [classStudents, subjects, computedBySubjectAndStudent]);

  const displayedMatrixRows = useMemo(() => {
    if (effectiveStudentId === 'ALL') return classMatrixRows;
    return classMatrixRows.filter((r) => r.stu.id === effectiveStudentId);
  }, [classMatrixRows, effectiveStudentId]);

  const matrixSubjectAverages = useMemo(() => {
    const map: Record<string, number | null> = {};
    for (const subj of subjects) {
      const vals = displayedMatrixRows
        .map((r) => r.subjectScores[subj])
        .filter((v): v is number => typeof v === 'number' && !Number.isNaN(v));
      map[subj] =
        vals.length > 0
          ? Math.round((vals.reduce((acc, v) => acc + v, 0) / vals.length) * 10) / 10
          : null;
    }
    return map;
  }, [subjects, displayedMatrixRows]);

  const rekapOverview = useMemo(() => {
    if (effectiveRekapSubject === 'ALL') {
      const allAverages = displayedMatrixRows
        .map((r) => r.average)
        .filter((v): v is number => typeof v === 'number' && !Number.isNaN(v));
      const classAvg =
        allAverages.length > 0
          ? Math.round((allAverages.reduce((a, b) => a + b, 0) / allAverages.length) * 10) / 10
          : null;
      const sortedTop = [...displayedMatrixRows]
        .filter((r) => r.average !== null)
        .sort((a, b) => (b.average ?? 0) - (a.average ?? 0));
      const topRow = sortedTop[0] || null;
      const filledSubjectsCount = subjects.filter(
        (subj) => matrixSubjectAverages[subj] !== null
      ).length;
      return {
        studentCount: displayedMatrixRows.length,
        secondaryLabel: 'Mapel Terisi Nilai',
        secondaryValue: `${filledSubjectsCount} / ${subjects.length}`,
        secondarySub: 'Mata pelajaran memiliki nilai akhir',
        avgLabel: 'Rata-rata Nilai Akhir',
        avgValue: classAvg !== null ? classAvg.toFixed(1) : '—',
        avgSub: `${allAverages.length} siswa memiliki nilai`,
        topLabel: 'Capaian Tertinggi',
        topValue: topRow && topRow.average !== null ? topRow.average.toFixed(1) : '—',
        topSub: topRow ? topRow.stu.name : 'Belum ada data nilai',
      };
    }

    const subjMap = computedBySubjectAndStudent[effectiveRekapSubject] || {};
    const details = displayedClassStudents.map((stu) => ({
      stu,
      detail: subjMap[stu.id],
    }));
    const validFinals = details
      .map((d) => d.detail?.finalScore ?? null)
      .filter((v): v is number => typeof v === 'number' && !Number.isNaN(v));
    const avgFinal =
      validFinals.length > 0
        ? Math.round((validFinals.reduce((a, b) => a + b, 0) / validFinals.length) * 10) / 10
        : null;
    const subjKkm = kkmBySubject[effectiveRekapSubject] ?? 75;
    const tuntasCount = validFinals.filter((v) => v >= subjKkm).length;
    const sortedBest = details
      .filter((d) => d.detail?.finalScore !== null && d.detail?.finalScore !== undefined)
      .sort((a, b) => (b.detail?.finalScore ?? 0) - (a.detail?.finalScore ?? 0));
    const best = sortedBest[0] || null;
    return {
      studentCount: displayedClassStudents.length,
      secondaryLabel: 'Ketuntasan (KKM ' + subjKkm + ')',
      secondaryValue: `${tuntasCount} / ${validFinals.length}`,
      secondarySub: `${validFinals.length > 0 ? Math.round((tuntasCount / validFinals.length) * 100) : 0}% tuntas dari siswa ternilai`,
      avgLabel: `Rata-rata ${effectiveRekapSubject}`,
      avgValue: avgFinal !== null ? avgFinal.toFixed(1) : '—',
      avgSub: `${validFinals.length} siswa memiliki nilai akhir`,
      topLabel: 'Nilai Akhir Tertinggi',
      topValue: best?.detail?.finalScore !== null && best?.detail?.finalScore !== undefined ? String(best.detail.finalScore) : '—',
      topSub: best ? best.stu.name : 'Belum ada data nilai',
    };
  }, [
    effectiveRekapSubject,
    displayedMatrixRows,
    subjects,
    matrixSubjectAverages,
    computedBySubjectAndStudent,
    displayedClassStudents,
    kkmBySubject,
  ]);

  const singleSubjectFooter = useMemo(() => {
    if (effectiveRekapSubject === 'ALL') return null;
    const subjMap = computedBySubjectAndStudent[effectiveRekapSubject] || {};
    const list = displayedClassStudents.map((s) => subjMap[s.id]).filter(Boolean);
    return {
      avgTugas: calcAverage(list.map((d) => d.avgTugas)),
      avgPh: calcAverage(list.map((d) => d.avgPh)),
      sts: calcAverage(list.map((d) => d.sts)),
      stsKatrol: calcAverage(list.map((d) => d.stsKatrol)),
      sas: calcAverage(list.map((d) => d.sas)),
      sasKatrol: calcAverage(list.map((d) => d.sasKatrol)),
      avgKarakter: calcAverage(list.map((d) => d.avgKarakter)),
      finalScore: calcAverage(list.map((d) => d.finalScore)),
    };
  }, [effectiveRekapSubject, computedBySubjectAndStudent, displayedClassStudents]);

  function handleExportRekapExcel() {
    const clsName = currentClass?.name || 'Kelas';
    if (effectiveRekapSubject === 'ALL') {
      const headers = [
        'No',
        'NIS',
        'Nama Siswa',
        ...subjects,
        'Total Nilai',
        'Rata-rata',
        'Peringkat',
      ];
      const body = displayedMatrixRows.map((row, idx) => [
        idx + 1,
        row.stu.nis,
        row.stu.name,
        ...subjects.map((s) => row.subjectScores[s] ?? ''),
        row.total ?? '',
        row.average !== null ? Number(row.average.toFixed(1)) : '',
        row.rank ?? '',
      ]);
      const avgRow = [
        '',
        '',
        'Rata-rata Kelas',
        ...subjects.map((s) => {
          const v = matrixSubjectAverages[s];
          return v !== null ? Number(v.toFixed(1)) : '';
        }),
        '',
        rekapOverview.avgValue !== '—' ? Number(rekapOverview.avgValue) : '',
        '',
      ];
      const ws = XLSX.utils.aoa_to_sheet([
        [`REKAP DATA NILAI GURU — KELAS ${clsName.toUpperCase()}`],
        [`Tingkat: ${currentClass?.gradeLevel || '-'} | Wali Kelas: ${currentClass?.homeroomTeacher || '-'}`],
        [],
        headers,
        ...body,
        avgRow,
      ]);
      ws['!cols'] = [
        { wch: 5 },
        { wch: 15 },
        { wch: 28 },
        ...subjects.map(() => ({ wch: 15 })),
        { wch: 12 },
        { wch: 12 },
        { wch: 11 },
      ];
      const wb = XLSX.utils.book_new();
      XLSX.utils.book_append_sheet(wb, ws, 'Rekap_Nilai');
      XLSX.writeFile(
        wb,
        `Rekap_Nilai_Semua_Mapel_${clsName}.xlsx`.replace(/\s+/g, '_')
      );
      return;
    }

    const subjMap = computedBySubjectAndStudent[effectiveRekapSubject] || {};
    const subjKkm = kkmBySubject[effectiveRekapSubject] ?? 75;
    const headers = [
      'No',
      'NIS',
      'Nama Siswa',
      'Rata Tugas',
      'Rata PH',
      'STS Asli',
      'STS Katrol',
      'SAS Asli',
      'SAS Katrol',
      'Rata Sikap',
      'Nilai Akhir',
      'Keterangan',
    ];
    const body = displayedClassStudents.map((stu, idx) => {
      const d = subjMap[stu.id];
      const statusText =
        d?.finalScore === null || d?.finalScore === undefined
          ? 'Belum Dinilai'
          : d.finalScore >= subjKkm
          ? 'Tuntas'
          : 'Perlu Bimbingan';
      return [
        idx + 1,
        stu.nis,
        stu.name,
        d?.avgTugas !== null && d?.avgTugas !== undefined ? Number(d.avgTugas.toFixed(1)) : '',
        d?.avgPh !== null && d?.avgPh !== undefined ? Number(d.avgPh.toFixed(1)) : '',
        d?.sts ?? '',
        d?.stsKatrol ?? '',
        d?.sas ?? '',
        d?.sasKatrol ?? '',
        d?.avgKarakter !== null && d?.avgKarakter !== undefined ? Number(d.avgKarakter.toFixed(1)) : '',
        d?.finalScore ?? '',
        statusText,
      ];
    });
    const ws = XLSX.utils.aoa_to_sheet([
      [`REKAP DATA NILAI ${effectiveRekapSubject.toUpperCase()} — KELAS ${clsName.toUpperCase()}`],
      [`KKM: ${subjKkm} | Wali Kelas: ${currentClass?.homeroomTeacher || '-'}`],
      [],
      headers,
      ...body,
    ]);
    ws['!cols'] = [
      { wch: 5 },
      { wch: 15 },
      { wch: 28 },
      { wch: 12 },
      { wch: 11 },
      { wch: 11 },
      { wch: 12 },
      { wch: 11 },
      { wch: 12 },
      { wch: 12 },
      { wch: 12 },
      { wch: 16 },
    ];
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, 'Rekap_Mapel');
    XLSX.writeFile(
      wb,
      `Rekap_Nilai_${effectiveRekapSubject}_${clsName}.xlsx`.replace(/\s+/g, '_')
    );
  }

  function handleExportRekapPdf() {
    const clsName = currentClass?.name || 'Kelas';
    const doc = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
    doc.setFontSize(13);
    doc.setFont('helvetica', 'bold');
    doc.text(
      stsSettings?.schoolName || 'Laporan Rekap Data Nilai Penilaian Guru',
      14,
      14
    );
    doc.setFontSize(10);
    doc.setFont('helvetica', 'normal');
    doc.text(
      `Kelas: ${clsName} (${currentClass?.gradeLevel || '-'})  |  Mata Pelajaran: ${
        effectiveRekapSubject === 'ALL' ? 'Semua Mata Pelajaran' : effectiveRekapSubject
      }  |  Wali Kelas: ${currentClass?.homeroomTeacher || '-'}`,
      14,
      21
    );

    if (effectiveRekapSubject === 'ALL') {
      const head = [
        ['No', 'NIS', 'Nama Siswa', ...subjects, 'Total', 'Rata', 'Rank'],
      ];
      const body = displayedMatrixRows.map((row, idx) => [
        String(idx + 1),
        row.stu.nis,
        row.stu.name,
        ...subjects.map((s) =>
          row.subjectScores[s] !== null && row.subjectScores[s] !== undefined
            ? String(row.subjectScores[s])
            : '—'
        ),
        row.total !== null ? String(row.total) : '—',
        row.average !== null ? row.average.toFixed(1) : '—',
        row.rank !== null ? `#${row.rank}` : '—',
      ]);
      autoTable(doc, {
        head,
        body,
        startY: 26,
        styles: { fontSize: 7.5, cellPadding: 2 },
        headStyles: { fillColor: [13, 148, 136], textColor: 255, halign: 'center' },
      });
      doc.save(`Rekap_Nilai_Semua_Mapel_${clsName}.pdf`.replace(/\s+/g, '_'));
      return;
    }

    const subjMap = computedBySubjectAndStudent[effectiveRekapSubject] || {};
    const subjKkm = kkmBySubject[effectiveRekapSubject] ?? 75;
    const head = [
      [
        'No',
        'NIS',
        'Nama Siswa',
        'Rata Tugas',
        'Rata PH',
        'STS Asli',
        'STS Katrol',
        'SAS Asli',
        'SAS Katrol',
        'Rata Sikap',
        'Nilai Akhir',
        'Status',
      ],
    ];
    const body = displayedClassStudents.map((stu, idx) => {
      const d = subjMap[stu.id];
      const statusText =
        d?.finalScore === null || d?.finalScore === undefined
          ? 'Belum Dinilai'
          : d.finalScore >= subjKkm
          ? 'Tuntas'
          : 'Perlu Bimbingan';
      return [
        String(idx + 1),
        stu.nis,
        stu.name,
        d?.avgTugas !== null && d?.avgTugas !== undefined ? d.avgTugas.toFixed(1) : '—',
        d?.avgPh !== null && d?.avgPh !== undefined ? d.avgPh.toFixed(1) : '—',
        d?.sts !== null && d?.sts !== undefined ? String(d.sts) : '—',
        d?.stsKatrol !== null && d?.stsKatrol !== undefined ? String(d.stsKatrol) : '—',
        d?.sas !== null && d?.sas !== undefined ? String(d.sas) : '—',
        d?.sasKatrol !== null && d?.sasKatrol !== undefined ? String(d.sasKatrol) : '—',
        d?.avgKarakter !== null && d?.avgKarakter !== undefined ? d.avgKarakter.toFixed(1) : '—',
        d?.finalScore !== null && d?.finalScore !== undefined ? String(d.finalScore) : '—',
        statusText,
      ];
    });
    autoTable(doc, {
      head,
      body,
      startY: 26,
      styles: { fontSize: 8, cellPadding: 2.2 },
      headStyles: { fillColor: [13, 148, 136], textColor: 255, halign: 'center' },
    });
    doc.save(`Rekap_Nilai_${effectiveRekapSubject}_${clsName}.pdf`.replace(/\s+/g, '_'));
  }

  // =====================================================================
  // RENDER: REKAP DATA NILAI
  // =====================================================================
  if (section === 'rekap') {
    const selectedSubjectKkm =
      effectiveRekapSubject !== 'ALL' ? (kkmBySubject[effectiveRekapSubject] ?? 75) : 75;

    return (
      <div className="space-y-6">
        {/* Header & Filter Controls */}
        <div className="bg-gradient-to-r from-teal-50/90 via-white to-sky-50/80 border border-teal-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
          <div className="border-b border-teal-200/60 pb-4 flex flex-wrap items-start justify-between gap-3">
            <div>
              <h2 className="text-xl font-bold text-slate-900">
                Penilaian Guru — Rekap Data Nilai
              </h2>
              <p className="text-sm text-slate-600 mt-1">
                Rekapitulasi Nilai Akhir lintas semua mata pelajaran dan rincian komponen penilaian (Tugas, PH, STS Katrol, SAS Katrol, Sikap Karakter) per kelas.
              </p>
            </div>
            {isLockClass && (
              <span className="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-lg">
                <Lock className="w-3.5 h-3.5" />
                Pilihan Terkunci
              </span>
            )}
          </div>

          <div className="flex flex-wrap items-end justify-between gap-3">
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5 flex-1">
              <div className="flex flex-col gap-1">
                <label
                  htmlFor="rekap-grade-level"
                  className="text-[11px] font-semibold text-slate-600"
                >
                  1. Pilih Kelas Tingkat {isLockClass ? '(Terkunci)' : ''}
                </label>
                <select
                  id="rekap-grade-level"
                  value={effectiveGradeLevel}
                  disabled={isLockClass}
                  onChange={(e) => {
                    const nextGrade = e.target.value;
                    setSelectedGradeLevel(nextGrade);
                    const nextList = classes.filter(
                      (c) => (c.gradeLevel?.trim() || 'Lainnya') === nextGrade
                    );
                    if (nextList.length > 0 && !nextList.some((c) => c.id === selectedClassId)) {
                      setSelectedClassId(nextList[0].id);
                      if (!isLockStudent) setSelectedStudentId('ALL');
                    }
                  }}
                  className="px-3 py-2 text-sm font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-500 focus:outline-none focus:ring-2 focus:ring-teal-600"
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
                  className="text-[11px] font-semibold text-slate-600"
                >
                  2. Pilih Kelas {isLockClass ? '(Terkunci)' : ''}
                </label>
                <select
                  id="rekap-class-choice"
                  value={effectiveClassId}
                  onChange={(e) => {
                    setSelectedClassId(e.target.value);
                    if (!isLockStudent) setSelectedStudentId('ALL');
                  }}
                  disabled={isLockClass || classesByGrade.length === 0}
                  className="px-3 py-2 text-sm font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-500 focus:outline-none focus:ring-2 focus:ring-teal-600"
                >
                  {classesByGrade.length === 0 && <option value="">Belum ada kelas</option>}
                  {classesByGrade.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.name}
                    </option>
                  ))}
                </select>
              </div>

              <div className="flex flex-col gap-1">
                <label
                  htmlFor="rekap-student-choice"
                  className="text-[11px] font-semibold text-slate-600"
                >
                  3. Pilih Nama Siswa {isLockStudent ? '(Terkunci)' : ''}
                </label>
                <select
                  id="rekap-student-choice"
                  value={effectiveStudentId}
                  onChange={(e) => setSelectedStudentId(e.target.value)}
                  disabled={isLockStudent || classStudents.length === 0}
                  className="px-3 py-2 text-sm font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-500 focus:outline-none focus:ring-2 focus:ring-teal-600"
                >
                  {!isLockStudent && (
                    <option value="ALL">Semua Siswa ({classStudents.length})</option>
                  )}
                  {classStudents.map((stu) => (
                    <option key={stu.id} value={stu.id}>
                      {stu.name} ({stu.nis})
                    </option>
                  ))}
                </select>
              </div>

              <div className="flex flex-col gap-1">
                <label
                  htmlFor="rekap-subject-choice"
                  className="text-[11px] font-semibold text-slate-600"
                >
                  4. Mata Pelajaran
                </label>
                <select
                  id="rekap-subject-choice"
                  value={effectiveRekapSubject}
                  onChange={(e) => setSelectedRekapSubject(e.target.value)}
                  className="px-3 py-2 text-sm font-medium border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-600"
                >
                  <option value="ALL">Semua Mata Pelajaran (Ringkasan)</option>
                  {subjects.map((subj) => (
                    <option key={subj} value={subj}>
                      {subj}
                    </option>
                  ))}
                </select>
              </div>
            </div>

            <div className="flex flex-wrap items-center gap-2 shrink-0">
              <button
                type="button"
                onClick={handleExportRekapExcel}
                disabled={displayedClassStudents.length === 0}
                className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-emerald-800 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 disabled:opacity-50 rounded-xl transition-colors whitespace-nowrap cursor-pointer"
              >
                <FileSpreadsheet className="w-3.5 h-3.5" />
                Export Excel
              </button>
              <button
                type="button"
                onClick={handleExportRekapPdf}
                disabled={displayedClassStudents.length === 0}
                className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-white bg-gradient-to-r from-teal-600 to-sky-600 hover:from-teal-700 hover:to-sky-700 disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer"
              >
                <FileText className="w-3.5 h-3.5" />
                Export PDF
              </button>
            </div>
          </div>
        </div>

        {/* 4 Summary KPI Cards */}
        <section className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <div className="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1 bg-gradient-to-r from-teal-500 to-emerald-500" />
            <div className="p-4">
              <div className="flex items-center justify-between text-xs font-semibold text-teal-800">
                <span>Siswa Ditampilkan</span>
                <Users className="w-4 h-4 text-teal-600" />
              </div>
              <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-2">
                {rekapOverview.studentCount}
              </div>
              <div className="text-xs text-slate-500 mt-1">
                Kelas {currentClass?.name || '—'}
              </div>
            </div>
          </div>

          <div className="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1 bg-gradient-to-r from-indigo-500 to-blue-500" />
            <div className="p-4">
              <div className="flex items-center justify-between text-xs font-semibold text-indigo-800">
                <span>{rekapOverview.secondaryLabel}</span>
                <BookOpen className="w-4 h-4 text-indigo-600" />
              </div>
              <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-2">
                {rekapOverview.secondaryValue}
              </div>
              <div className="text-xs text-slate-500 mt-1">
                {rekapOverview.secondarySub}
              </div>
            </div>
          </div>

          <div className="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1 bg-gradient-to-r from-sky-500 to-cyan-500" />
            <div className="p-4">
              <div className="flex items-center justify-between text-xs font-semibold text-sky-800">
                <span>{rekapOverview.avgLabel}</span>
                <TrendingUp className="w-4 h-4 text-sky-600" />
              </div>
              <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-2">
                {rekapOverview.avgValue}
              </div>
              <div className="text-xs text-slate-500 mt-1">{rekapOverview.avgSub}</div>
            </div>
          </div>

          <div className="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1 bg-gradient-to-r from-amber-500 to-orange-500" />
            <div className="p-4">
              <div className="flex items-center justify-between text-xs font-semibold text-amber-800">
                <span>{rekapOverview.topLabel}</span>
                <Award className="w-4 h-4 text-amber-600" />
              </div>
              <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-2">
                {rekapOverview.topValue}
              </div>
              <div className="text-xs text-slate-500 mt-1 truncate">
                {rekapOverview.topSub}
              </div>
            </div>
          </div>
        </section>

        {/* Tabel Rekap */}
        {effectiveRekapSubject === 'ALL' ? (
          <section className="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
            <div className="px-5 py-3.5 bg-gradient-to-r from-slate-50 via-teal-50/40 to-sky-50/40 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
              <div>
                <h3 className="text-sm font-bold text-slate-900">
                  Rekapitulasi Nilai Akhir Semua Mata Pelajaran — {currentClass?.name || 'Kelas'}
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Nilai dihitung dari data Input Data Nilai Guru beserta pedoman Katrol STS &amp; SAS masing-masing mata pelajaran. Geser tabel ke kanan jika kolom mapel banyak.
                </p>
              </div>
              <span className="text-xs font-medium text-slate-500">
                Total {subjects.length} mata pelajaran
              </span>
            </div>

            <div className="overflow-x-auto gradebook-scroll">
              <table className="w-full border-collapse text-xs">
                <thead>
                  <tr className="bg-slate-100/90 border-b border-slate-200 text-slate-700 font-semibold">
                    <th className="py-2.5 px-3 text-center border-r border-slate-200 w-10">
                      No
                    </th>
                    <th className="py-2.5 px-3 text-left border-r border-slate-200 min-w-[110px]">
                      NIS
                    </th>
                    <th className="py-2.5 px-3 text-left border-r border-slate-200 min-w-[190px]">
                      Nama Siswa
                    </th>
                    {subjects.map((subj) => (
                      <th
                        key={subj}
                        className="py-2.5 px-2.5 text-center border-r border-slate-200 bg-teal-50/60 text-teal-950 min-w-[110px]"
                      >
                        <div className="leading-snug">{subj}</div>
                        <div className="text-[10px] font-normal text-teal-700 mt-0.5">
                          KKM {kkmBySubject[subj] ?? 75}
                        </div>
                      </th>
                    ))}
                    <th className="py-2.5 px-3 text-center border-r border-slate-200 bg-indigo-50/80 text-indigo-950 min-w-[82px]">
                      Total
                    </th>
                    <th className="py-2.5 px-3 text-center border-r border-slate-200 bg-sky-100/70 text-sky-950 min-w-[86px]">
                      Rata-rata
                    </th>
                    <th className="py-2.5 px-3 text-center bg-amber-100/80 text-amber-950 min-w-[84px]">
                      Peringkat
                    </th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-200">
                  {displayedMatrixRows.map((row, idx) => (
                    <tr key={row.stu.id} className="hover:bg-slate-50/80 transition-colors">
                      <td className="py-2.5 px-3 text-center font-mono tabular-nums text-slate-500 border-r border-slate-200">
                        {idx + 1}
                      </td>
                      <td className="py-2.5 px-3 font-mono tabular-nums text-slate-600 border-r border-slate-200 whitespace-nowrap">
                        {row.stu.nis}
                      </td>
                      <td className="py-2.5 px-3 font-semibold text-slate-900 border-r border-slate-200 whitespace-nowrap">
                        {row.stu.name}
                      </td>
                      {subjects.map((subj) => {
                        const val = row.subjectScores[subj];
                        const kkm = kkmBySubject[subj] ?? 75;
                        const cellCls =
                          val === null
                            ? 'text-slate-400'
                            : val < kkm
                            ? 'text-rose-700 bg-rose-50/50 font-bold'
                            : 'text-slate-900 font-semibold';
                        return (
                          <td
                            key={`${row.stu.id}-${subj}`}
                            className={`py-2.5 px-2.5 text-center font-mono tabular-nums border-r border-slate-200 ${cellCls}`}
                          >
                            {val !== null ? val : '—'}
                          </td>
                        );
                      })}
                      <td className="py-2.5 px-3 text-center font-mono tabular-nums font-bold text-indigo-900 border-r border-slate-200 bg-indigo-50/40">
                        {row.total !== null ? row.total : '—'}
                      </td>
                      <td className="py-2.5 px-3 text-center font-mono tabular-nums font-bold text-sky-900 border-r border-slate-200 bg-sky-50/50">
                        {row.average !== null ? row.average.toFixed(1) : '—'}
                      </td>
                      <td className="py-2.5 px-3 text-center font-mono tabular-nums font-bold text-amber-900 bg-amber-50/50">
                        {row.rank !== null ? `#${row.rank}` : '—'}
                      </td>
                    </tr>
                  ))}

                  {displayedMatrixRows.length === 0 && (
                    <tr>
                      <td
                        colSpan={subjects.length + 6}
                        className="py-12 text-center text-sm text-slate-500"
                      >
                        Belum ada siswa aktif pada kelas ini.
                      </td>
                    </tr>
                  )}
                </tbody>
                {displayedMatrixRows.length > 0 && (
                  <tfoot>
                    <tr className="bg-slate-100 border-t-2 border-slate-300 font-bold text-slate-800">
                      <td colSpan={3} className="py-2.5 px-3 text-right border-r border-slate-200">
                        Rata-rata Per Mata Pelajaran
                      </td>
                      {subjects.map((subj) => {
                        const avgVal = matrixSubjectAverages[subj];
                        return (
                          <td
                            key={`avg-${subj}`}
                            className="py-2.5 px-2.5 text-center font-mono tabular-nums text-teal-900 border-r border-slate-200 bg-teal-50/50"
                          >
                            {avgVal !== null ? avgVal.toFixed(1) : '—'}
                          </td>
                        );
                      })}
                      <td className="py-2.5 px-3 text-center font-mono tabular-nums text-slate-500 border-r border-slate-200">
                        —
                      </td>
                      <td className="py-2.5 px-3 text-center font-mono tabular-nums text-sky-900 border-r border-slate-200 bg-sky-100/60">
                        {rekapOverview.avgValue}
                      </td>
                      <td className="py-2.5 px-3 text-center text-slate-500">—</td>
                    </tr>
                  </tfoot>
                )}
              </table>
            </div>
          </section>
        ) : (
          <section className="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
            <div className="px-5 py-3.5 bg-gradient-to-r from-slate-50 via-indigo-50/40 to-emerald-50/40 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
              <div>
                <h3 className="text-sm font-bold text-slate-900">
                  Rekap Rincian Komponen Nilai — {effectiveRekapSubject} ({currentClass?.name || 'Kelas'})
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Menampilkan rata-rata Tugas, PH, nilai asli &amp; hasil katrol STS/SAS, rata-rata Sikap Karakter, serta status ketuntasan terhadap KKM ({selectedSubjectKkm}).
                </p>
              </div>
              <span className="text-xs font-semibold px-2.5 py-1 bg-white border border-slate-200 rounded-lg text-slate-700 font-mono tabular-nums">
                KKM: {selectedSubjectKkm}
              </span>
            </div>

            <div className="overflow-x-auto gradebook-scroll">
              <table className="w-full border-collapse text-xs">
                <thead>
                  <tr className="bg-slate-100/90 border-b border-slate-200 text-slate-700 font-semibold">
                    <th className="py-2.5 px-3 text-center border-r border-slate-200 w-10">
                      No
                    </th>
                    <th className="py-2.5 px-3 text-left border-r border-slate-200 min-w-[110px]">
                      NIS
                    </th>
                    <th className="py-2.5 px-3 text-left border-r border-slate-200 min-w-[190px]">
                      Nama Siswa
                    </th>
                    <th className="py-2.5 px-2.5 text-center border-r border-slate-200 bg-indigo-50/80 text-indigo-900 min-w-[82px]">
                      Rata Tugas
                    </th>
                    <th className="py-2.5 px-2.5 text-center border-r border-slate-200 bg-violet-50/80 text-violet-900 min-w-[78px]">
                      Rata PH
                    </th>
                    <th className="py-2.5 px-2.5 text-center border-r border-slate-200 bg-sky-50/60 text-sky-900 min-w-[78px]">
                      STS Asli
                    </th>
                    <th className="py-2.5 px-2.5 text-center border-r border-slate-200 bg-sky-100/70 text-sky-950 min-w-[86px]">
                      STS Katrol
                    </th>
                    <th className="py-2.5 px-2.5 text-center border-r border-slate-200 bg-emerald-50/60 text-emerald-900 min-w-[78px]">
                      SAS Asli
                    </th>
                    <th className="py-2.5 px-2.5 text-center border-r border-slate-200 bg-emerald-100/70 text-emerald-950 min-w-[86px]">
                      SAS Katrol
                    </th>
                    <th className="py-2.5 px-2.5 text-center border-r border-slate-200 bg-amber-50/80 text-amber-900 min-w-[84px]">
                      Rata Sikap
                    </th>
                    <th className="py-2.5 px-3 text-center border-r border-slate-200 bg-indigo-600 text-white min-w-[88px]">
                      Nilai Akhir
                    </th>
                    <th className="py-2.5 px-3 text-center bg-slate-100 text-slate-800 min-w-[120px]">
                      Keterangan
                    </th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-200">
                  {displayedClassStudents.map((stu, idx) => {
                    const detail =
                      computedBySubjectAndStudent[effectiveRekapSubject]?.[stu.id];
                    const finalVal = detail?.finalScore ?? null;
                    const isTuntas =
                      finalVal !== null ? finalVal >= selectedSubjectKkm : null;

                    return (
                      <tr key={stu.id} className="hover:bg-slate-50/80 transition-colors">
                        <td className="py-2.5 px-3 text-center font-mono tabular-nums text-slate-500 border-r border-slate-200">
                          {idx + 1}
                        </td>
                        <td className="py-2.5 px-3 font-mono tabular-nums text-slate-600 border-r border-slate-200 whitespace-nowrap">
                          {stu.nis}
                        </td>
                        <td className="py-2.5 px-3 font-semibold text-slate-900 border-r border-slate-200 whitespace-nowrap">
                          {stu.name}
                        </td>
                        <td className="py-2.5 px-2.5 text-center font-mono tabular-nums text-indigo-900 border-r border-slate-200 bg-indigo-50/30">
                          {detail?.avgTugas !== null && detail?.avgTugas !== undefined
                            ? detail.avgTugas.toFixed(1)
                            : '—'}
                        </td>
                        <td className="py-2.5 px-2.5 text-center font-mono tabular-nums text-violet-900 border-r border-slate-200 bg-violet-50/30">
                          {detail?.avgPh !== null && detail?.avgPh !== undefined
                            ? detail.avgPh.toFixed(1)
                            : '—'}
                        </td>
                        <td className="py-2.5 px-2.5 text-center font-mono tabular-nums text-slate-700 border-r border-slate-200">
                          {formatScore(detail?.sts ?? null)}
                        </td>
                        <td className="py-2.5 px-2.5 text-center font-mono tabular-nums font-bold text-sky-800 border-r border-slate-200 bg-sky-50/50">
                          {formatScore(detail?.stsKatrol ?? null)}
                        </td>
                        <td className="py-2.5 px-2.5 text-center font-mono tabular-nums text-slate-700 border-r border-slate-200">
                          {formatScore(detail?.sas ?? null)}
                        </td>
                        <td className="py-2.5 px-2.5 text-center font-mono tabular-nums font-bold text-emerald-800 border-r border-slate-200 bg-emerald-50/50">
                          {formatScore(detail?.sasKatrol ?? null)}
                        </td>
                        <td className="py-2.5 px-2.5 text-center font-mono tabular-nums text-amber-900 border-r border-slate-200 bg-amber-50/40">
                          {detail?.avgKarakter !== null && detail?.avgKarakter !== undefined
                            ? detail.avgKarakter.toFixed(1)
                            : '—'}
                        </td>
                        <td className="py-2.5 px-3 text-center font-mono tabular-nums font-bold text-indigo-950 border-r border-slate-200 bg-indigo-50/60">
                          {formatScore(finalVal)}
                        </td>
                        <td className="py-2.5 px-3 text-center whitespace-nowrap">
                          {isTuntas === null ? (
                            <span className="inline-block px-2 py-0.5 text-[11px] font-medium text-slate-500 bg-slate-100 rounded-md">
                              Belum Dinilai
                            </span>
                          ) : isTuntas ? (
                            <span className="inline-block px-2 py-0.5 text-[11px] font-semibold text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-md">
                              Tuntas
                            </span>
                          ) : (
                            <span className="inline-block px-2 py-0.5 text-[11px] font-semibold text-rose-800 bg-rose-50 border border-rose-200 rounded-md">
                              Perlu Bimbingan
                            </span>
                          )}
                        </td>
                      </tr>
                    );
                  })}

                  {displayedClassStudents.length === 0 && (
                    <tr>
                      <td colSpan={12} className="py-12 text-center text-sm text-slate-500">
                        Belum ada siswa aktif pada kelas ini.
                      </td>
                    </tr>
                  )}
                </tbody>
                {displayedClassStudents.length > 0 && singleSubjectFooter && (
                  <tfoot>
                    <tr className="bg-slate-100 border-t-2 border-slate-300 font-bold text-slate-800">
                      <td colSpan={3} className="py-2.5 px-3 text-right border-r border-slate-200">
                        Rata-rata Kelas
                      </td>
                      <td className="py-2.5 px-2.5 text-center font-mono tabular-nums text-indigo-900 border-r border-slate-200">
                        {singleSubjectFooter.avgTugas !== null
                          ? singleSubjectFooter.avgTugas.toFixed(1)
                          : '—'}
                      </td>
                      <td className="py-2.5 px-2.5 text-center font-mono tabular-nums text-violet-900 border-r border-slate-200">
                        {singleSubjectFooter.avgPh !== null
                          ? singleSubjectFooter.avgPh.toFixed(1)
                          : '—'}
                      </td>
                      <td className="py-2.5 px-2.5 text-center font-mono tabular-nums border-r border-slate-200">
                        {singleSubjectFooter.sts !== null
                          ? singleSubjectFooter.sts.toFixed(1)
                          : '—'}
                      </td>
                      <td className="py-2.5 px-2.5 text-center font-mono tabular-nums text-sky-900 border-r border-slate-200">
                        {singleSubjectFooter.stsKatrol !== null
                          ? singleSubjectFooter.stsKatrol.toFixed(1)
                          : '—'}
                      </td>
                      <td className="py-2.5 px-2.5 text-center font-mono tabular-nums border-r border-slate-200">
                        {singleSubjectFooter.sas !== null
                          ? singleSubjectFooter.sas.toFixed(1)
                          : '—'}
                      </td>
                      <td className="py-2.5 px-2.5 text-center font-mono tabular-nums text-emerald-900 border-r border-slate-200">
                        {singleSubjectFooter.sasKatrol !== null
                          ? singleSubjectFooter.sasKatrol.toFixed(1)
                          : '—'}
                      </td>
                      <td className="py-2.5 px-2.5 text-center font-mono tabular-nums text-amber-900 border-r border-slate-200">
                        {singleSubjectFooter.avgKarakter !== null
                          ? singleSubjectFooter.avgKarakter.toFixed(1)
                          : '—'}
                      </td>
                      <td className="py-2.5 px-3 text-center font-mono tabular-nums text-indigo-950 border-r border-slate-200 bg-indigo-100/70">
                        {singleSubjectFooter.finalScore !== null
                          ? singleSubjectFooter.finalScore.toFixed(1)
                          : '—'}
                      </td>
                      <td className="py-2.5 px-3 text-center text-slate-500">—</td>
                    </tr>
                  </tfoot>
                )}
              </table>
            </div>
          </section>
        )}
      </div>
    );
  }

  // =====================================================================
  // RENDER: INPUT DATA NILAI GURU
  // =====================================================================
  return (
    <div className="space-y-6">
      {/* Header & Main Actions */}
      <div className="bg-gradient-to-r from-emerald-50/90 via-white to-teal-50/80 border border-emerald-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
        <div className="border-b border-emerald-200/60 pb-4 flex flex-wrap items-start justify-between gap-3">
          <div>
            <h2 className="text-xl font-bold text-slate-900">
              Penilaian Guru — Input Data Nilai Guru
            </h2>
            <p className="text-sm text-slate-600 mt-1">
              Tabel nilai lengkap Tugas 1–7, PH 1–6, STS, SAS beserta kolom tersendiri STS Katrol, SAS Katrol, dan Sikap Karakter (K1–K3).
            </p>
          </div>
          {isLockClass && (
            <span className="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-lg">
              <Lock className="w-3.5 h-3.5" />
              Pilihan Terkunci
            </span>
          )}
        </div>

        <div className="flex flex-wrap items-end justify-between gap-3">
          <div className="flex flex-wrap items-end gap-2.5">
            <div className="flex flex-col gap-1">
              <label
                htmlFor="grading-grade-level"
                className="text-[11px] font-semibold text-slate-600"
              >
                1. Pilih Kelas Tingkat {isLockClass ? '(Terkunci)' : ''}
              </label>
              <select
                id="grading-grade-level"
                value={effectiveGradeLevel}
                disabled={isLockClass}
                onChange={(e) => {
                  const nextGrade = e.target.value;
                  setSelectedGradeLevel(nextGrade);
                  const nextList = classes.filter(
                    (c) => (c.gradeLevel?.trim() || 'Lainnya') === nextGrade
                  );
                  if (nextList.length > 0 && !nextList.some((c) => c.id === selectedClassId)) {
                    setSelectedClassId(nextList[0].id);
                  }
                }}
                aria-label="Pilih Kelas Tingkat"
                className="px-3 py-2 text-sm font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-500 focus:outline-none focus:ring-2 focus:ring-emerald-600 min-w-[160px]"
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
                htmlFor="grading-class-choice"
                className="text-[11px] font-semibold text-slate-600"
              >
                2. Pilih Kelas {isLockClass ? '(Terkunci)' : ''}
              </label>
              <select
                id="grading-class-choice"
                value={effectiveClassId}
                onChange={(e) => setSelectedClassId(e.target.value)}
                disabled={isLockClass || classesByGrade.length === 0}
                aria-label="Pilih Kelas"
                className="px-3 py-2 text-sm font-medium border border-slate-300 rounded-lg bg-white text-slate-800 disabled:bg-slate-100 disabled:text-slate-500 focus:outline-none focus:ring-2 focus:ring-emerald-600 min-w-[170px]"
              >
                {classesByGrade.length === 0 && <option value="">Belum ada kelas</option>}
                {classesByGrade.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name}
                  </option>
                ))}
              </select>
            </div>

            <div className="flex flex-col gap-1">
              <label
                htmlFor="grading-subject-choice"
                className="text-[11px] font-semibold text-slate-600"
              >
                Mata Pelajaran
              </label>
              <select
                id="grading-subject-choice"
                value={effectiveSubject}
                onChange={(e) => setSelectedSubject(e.target.value)}
                aria-label="Pilih Mata Pelajaran"
                className="px-3 py-2 text-sm font-medium border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-600 min-w-[170px]"
              >
                {subjects.map((subj) => (
                  <option key={subj} value={subj}>
                    {subj}
                  </option>
                ))}
              </select>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            {!isReadOnly && (
              <>
                <button
                  type="button"
                  onClick={handleDownloadInputTemplate}
                  disabled={!effectiveClassId || classStudents.length === 0}
                  className="inline-flex items-center gap-1.5 px-3 py-2 text-xs sm:text-sm font-semibold text-teal-800 bg-teal-50 border border-teal-200 hover:bg-teal-100 disabled:opacity-50 rounded-xl transition-colors whitespace-nowrap shrink-0 cursor-pointer"
                >
                  <Download className="w-4 h-4" />
                  Templat Excel
                </button>

                <input
                  ref={importInputRef}
                  type="file"
                  accept=".xlsx,.xls,.csv"
                  onChange={handleImportInputExcel}
                  className="hidden"
                />
                <button
                  type="button"
                  onClick={() => importInputRef.current?.click()}
                  disabled={!effectiveClassId || classStudents.length === 0}
                  className="inline-flex items-center gap-1.5 px-3 py-2 text-xs sm:text-sm font-semibold text-indigo-800 bg-indigo-50 border border-indigo-200 hover:bg-indigo-100 disabled:opacity-50 rounded-xl transition-colors whitespace-nowrap shrink-0 cursor-pointer"
                >
                  <Upload className="w-4 h-4" />
                  Import Excel
                </button>
              </>
            )}

            <button
              type="button"
              onClick={handleExportInputExcel}
              disabled={rowList.length === 0}
              className="inline-flex items-center gap-1.5 px-3 py-2 text-xs sm:text-sm font-semibold text-emerald-800 bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 disabled:opacity-50 rounded-xl transition-colors whitespace-nowrap shrink-0 cursor-pointer"
            >
              <FileSpreadsheet className="w-4 h-4" />
              Export Excel
            </button>

            {!isReadOnly && (
              <button
                type="button"
                onClick={handleSaveAll}
                disabled={saving || !effectiveClassId}
                className="inline-flex items-center gap-1.5 px-4 py-2 text-xs sm:text-sm font-semibold text-white bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap shrink-0 cursor-pointer"
              >
                <Save className="w-4 h-4" />
                {saving ? 'Menyimpan...' : dirty ? 'Simpan Perubahan*' : 'Simpan Nilai'}
              </button>
            )}
          </div>
        </div>
      </div>

      {saveMessage && (
        <div
          className={`text-xs font-medium rounded-xl px-4 py-3 border ${
            inputFeedbackType === 'error'
              ? 'text-rose-800 bg-rose-50 border-rose-200'
              : inputFeedbackType === 'info'
              ? 'text-sky-800 bg-sky-50 border-sky-200'
              : 'text-emerald-800 bg-emerald-50 border-emerald-200'
          }`}
        >
          {saveMessage}
        </div>
      )}

      {/* PEDOMAN KATROL NILAI STS & SAS (MIN & MAX) */}
      <section className="bg-white border border-emerald-100 rounded-2xl p-5 space-y-4 shadow-xs">
        <div className="flex flex-col gap-3 border-b border-slate-100 pb-4">
          <div className="flex items-start gap-2.5">
            <span className="p-2 rounded-lg bg-emerald-100 text-emerald-700 shrink-0 mt-0.5">
              <Calculator className="w-4 h-4" />
            </span>
            <div>
              <h3 className="text-sm font-bold text-slate-900">
                Pedoman Katrol Nilai STS &amp; SAS (Batas Min &amp; Max)
              </h3>
              <p className="text-xs text-slate-500 mt-0.5">
                Atur nilai Min dan Max tujuan katrol untuk STS dan SAS; kolom STS Katrol &amp; SAS Katrol terhitung otomatis.
              </p>
            </div>
          </div>

          <div className="inline-flex flex-wrap items-center gap-1 p-1 bg-slate-100 rounded-lg self-start">
            <button
              type="button"
              disabled={isReadOnly}
              onClick={() => updateKatrolField('scaleBase', 'class')}
              className={`px-3 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer disabled:cursor-default ${
                katrolDraft.scaleBase === 'class'
                  ? 'bg-gradient-to-r from-emerald-600 to-teal-600 text-white shadow-xs'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Basis Min–Max Kelas
            </button>
            <button
              type="button"
              disabled={isReadOnly}
              onClick={() => updateKatrolField('scaleBase', 'hundred')}
              className={`px-3 py-1.5 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer disabled:cursor-default ${
                katrolDraft.scaleBase === 'hundred'
                  ? 'bg-gradient-to-r from-emerald-600 to-teal-600 text-white shadow-xs'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Basis Skala 0–100
            </button>
          </div>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
          {/* Pedoman STS */}
          <div className="bg-gradient-to-br from-sky-50/80 via-white to-blue-50/50 border border-sky-200 rounded-xl overflow-hidden">
            <div className="h-1 w-full bg-gradient-to-r from-sky-500 to-blue-500" />
            <div className="p-4 space-y-3">
              <div className="flex items-center justify-between gap-2">
                <span className="text-xs font-bold text-sky-950">
                  Pedoman Katrol STS (Sumatif Tengah Semester)
                </span>
                <span className="text-xs font-mono tabular-nums text-sky-700 font-medium">
                  Asli Kelas: Min {formatScore(stsObservedRange.min)} · Max{' '}
                  {formatScore(stsObservedRange.max)}
                </span>
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-medium text-slate-600 mb-1">
                    Nilai Min Katrol STS
                  </label>
                  <input
                    type="number"
                    min={0}
                    max={100}
                    disabled={isReadOnly}
                    value={katrolDraft.stsMin}
                    onChange={(e) => updateKatrolField('stsMin', Number(e.target.value))}
                    className="w-full px-3 py-2 text-sm font-mono tabular-nums font-semibold bg-white border border-sky-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-sky-600 disabled:bg-slate-50"
                  />
                </div>
                <div>
                  <label className="block text-xs font-medium text-slate-600 mb-1">
                    Nilai Max Katrol STS
                  </label>
                  <input
                    type="number"
                    min={0}
                    max={100}
                    disabled={isReadOnly}
                    value={katrolDraft.stsMax}
                    onChange={(e) => updateKatrolField('stsMax', Number(e.target.value))}
                    className="w-full px-3 py-2 text-sm font-mono tabular-nums font-semibold bg-white border border-sky-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-sky-600 disabled:bg-slate-50"
                  />
                </div>
              </div>
            </div>
          </div>

          {/* Pedoman SAS */}
          <div className="bg-gradient-to-br from-emerald-50/80 via-white to-teal-50/50 border border-emerald-200 rounded-xl overflow-hidden">
            <div className="h-1 w-full bg-gradient-to-r from-emerald-500 to-teal-500" />
            <div className="p-4 space-y-3">
              <div className="flex items-center justify-between gap-2">
                <span className="text-xs font-bold text-emerald-950">
                  Pedoman Katrol SAS (Sumatif Akhir Semester)
                </span>
                <span className="text-xs font-mono tabular-nums text-emerald-700 font-medium">
                  Asli Kelas: Min {formatScore(sasObservedRange.min)} · Max{' '}
                  {formatScore(sasObservedRange.max)}
                </span>
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-medium text-slate-600 mb-1">
                    Nilai Min Katrol SAS
                  </label>
                  <input
                    type="number"
                    min={0}
                    max={100}
                    disabled={isReadOnly}
                    value={katrolDraft.sasMin}
                    onChange={(e) => updateKatrolField('sasMin', Number(e.target.value))}
                    className="w-full px-3 py-2 text-sm font-mono tabular-nums font-semibold bg-white border border-emerald-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-600 disabled:bg-slate-50"
                  />
                </div>
                <div>
                  <label className="block text-xs font-medium text-slate-600 mb-1">
                    Nilai Max Katrol SAS
                  </label>
                  <input
                    type="number"
                    min={0}
                    max={100}
                    disabled={isReadOnly}
                    value={katrolDraft.sasMax}
                    onChange={(e) => updateKatrolField('sasMax', Number(e.target.value))}
                    className="w-full px-3 py-2 text-sm font-mono tabular-nums font-semibold bg-white border border-emerald-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-600 disabled:bg-slate-50"
                  />
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>

      {/* SPREADSHEET TABEL PENILAIAN GURU */}
      <section className="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
        <div className="px-5 py-3.5 bg-gradient-to-r from-slate-50 via-indigo-50/40 to-emerald-50/40 border-b border-slate-200 flex flex-col gap-1.5">
          <div className="text-xs text-slate-500">
            Nilai Akhir dihitung otomatis dari kolom yang terisi nilai saja (kolom kosong tidak dihitung).
          </div>
          <div className="text-xs text-slate-600">
            Kolom: <span className="font-semibold text-indigo-700">Tugas 1–7</span> ·{' '}
            <span className="font-semibold text-violet-700">PH 1–6</span> ·{' '}
            <span className="font-semibold text-sky-700">STS &amp; STS Katrol</span> ·{' '}
            <span className="font-semibold text-emerald-700">SAS &amp; SAS Katrol</span> ·{' '}
            <span className="font-semibold text-amber-700">Sikap Karakter (K1–K3)</span> ·{' '}
            <span className="font-semibold text-slate-900">Nilai Akhir</span>
          </div>
        </div>

        <div className="overflow-x-auto gradebook-scroll">
          <table className="w-full border-collapse text-xs">
            <thead>
              <tr className="bg-slate-100/90 border-b border-slate-200 text-slate-700 font-semibold">
                <th className="py-2.5 px-3 text-center border-r border-slate-200 sticky left-0 z-20 bg-slate-100 w-10">
                  No
                </th>
                <th className="py-2.5 px-3 text-left border-r border-slate-200 sticky left-10 z-20 bg-slate-100 min-w-[180px]">
                  Nama Siswa
                </th>
                <th colSpan={8} className="py-2 px-2 text-center border-r border-slate-200 bg-indigo-50/90 text-indigo-950">
                  Penugasan (Tugas 1 – 7)
                </th>
                <th colSpan={7} className="py-2 px-2 text-center border-r border-slate-200 bg-violet-50/90 text-violet-950">
                  Penilaian Harian (PH 1 – 6)
                </th>
                <th colSpan={2} className="py-2 px-2 text-center border-r border-slate-200 bg-sky-100/80 text-sky-950">
                  STS
                </th>
                <th colSpan={2} className="py-2 px-2 text-center border-r border-slate-200 bg-emerald-100/80 text-emerald-950">
                  SAS
                </th>
                <th colSpan={4} className="py-2 px-2 text-center border-r border-slate-200 bg-amber-100/80 text-amber-950">
                  Sikap Karakter (K1 – K3)
                </th>
                <th className="py-2 px-3 text-center bg-indigo-600 text-white min-w-[78px]">
                  Nilai Akhir
                </th>
              </tr>
              <tr className="bg-slate-50 border-b border-slate-200 text-[11px] font-semibold text-slate-600">
                <th className="py-2 px-3 border-r border-slate-200 sticky left-0 z-20 bg-slate-50">
                  #
                </th>
                <th className="py-2 px-3 text-left border-r border-slate-200 sticky left-10 z-20 bg-slate-50">
                  NIS &amp; Nama
                </th>
                {[1, 2, 3, 4, 5, 6, 7].map((n) => (
                  <th key={`t-${n}`} className="py-2 px-1.5 text-center border-r border-slate-100 bg-indigo-50/40 min-w-[54px]">
                    T{n}
                  </th>
                ))}
                <th className="py-2 px-2 text-center border-r border-slate-200 bg-indigo-100/70 text-indigo-900 min-w-[56px]">
                  Rata
                </th>
                {[1, 2, 3, 4, 5, 6].map((n) => (
                  <th key={`ph-${n}`} className="py-2 px-1.5 text-center border-r border-slate-100 bg-violet-50/40 min-w-[54px]">
                    PH{n}
                  </th>
                ))}
                <th className="py-2 px-2 text-center border-r border-slate-200 bg-violet-100/70 text-violet-900 min-w-[56px]">
                  Rata
                </th>
                <th className="py-2 px-2 text-center border-r border-slate-200 bg-sky-50/60 min-w-[60px]">
                  STS Asli
                </th>
                <th className="py-2 px-2 text-center border-r border-slate-200 bg-sky-100/80 text-sky-900 min-w-[74px]">
                  STS Katrol
                </th>
                <th className="py-2 px-2 text-center border-r border-slate-200 bg-emerald-50/60 min-w-[60px]">
                  SAS Asli
                </th>
                <th className="py-2 px-2 text-center border-r border-slate-200 bg-emerald-100/80 text-emerald-900 min-w-[74px]">
                  SAS Katrol
                </th>
                {[1, 2, 3].map((n) => (
                  <th key={`k-${n}`} className="py-2 px-1.5 text-center border-r border-slate-100 bg-amber-50/40 min-w-[54px]">
                    K{n}
                  </th>
                ))}
                <th className="py-2 px-2 text-center border-r border-slate-200 bg-amber-100/70 text-amber-900 min-w-[64px]">
                  Rata Sikap
                </th>
                <th className="py-2 px-3 text-center bg-indigo-700 text-white">
                  Rapor
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-200">
              {rowList.map(({ stu, grade }, idx) => {
                const avgTugas = calcAverage(grade.tugas);
                const avgPh = calcAverage(grade.ph);
                const avgKarakter = calcAverage(grade.karakter || [null, null, null]);
                const stsKatrol = calculateKatrolScore(
                  grade.sts,
                  stsObservedRange.min,
                  stsObservedRange.max,
                  katrolDraft.stsMin,
                  katrolDraft.stsMax,
                  katrolDraft.scaleBase
                );
                const sasKatrol = calculateKatrolScore(
                  grade.sas,
                  sasObservedRange.min,
                  sasObservedRange.max,
                  katrolDraft.sasMin,
                  katrolDraft.sasMax,
                  katrolDraft.scaleBase
                );
                const finalScore = calculateFinalScore(grade, stsKatrol, sasKatrol);

                return (
                  <tr key={stu.id} className="hover:bg-slate-50/80 transition-colors">
                    <td className="py-2 px-3 text-center font-mono tabular-nums text-slate-500 border-r border-slate-200 sticky left-0 z-10 bg-white">
                      {idx + 1}
                    </td>
                    <td className="py-2 px-3 border-r border-slate-200 sticky left-10 z-10 bg-white">
                      <div className="font-semibold text-slate-900 whitespace-nowrap">
                        {stu.name}
                      </div>
                      <div className="text-[11px] font-mono text-slate-500">{stu.nis}</div>
                    </td>

                    {/* Tugas 1-7 */}
                    {grade.tugas.map((val, tIdx) => (
                      <td key={`t-cell-${tIdx}`} className="p-1 border-r border-slate-100">
                        <input
                          type="number"
                          min={0}
                          max={100}
                          disabled={isReadOnly}
                          value={val ?? ''}
                          onChange={(e) => updateTugas(stu.id, tIdx, e.target.value)}
                          placeholder="—"
                          aria-label={`Tugas ${tIdx + 1} ${stu.name}`}
                          className="w-12 px-1 py-1.5 text-center font-mono tabular-nums text-xs border border-transparent hover:border-indigo-300 focus:border-indigo-600 focus:bg-white rounded bg-transparent focus:outline-none disabled:cursor-default"
                        />
                      </td>
                    ))}
                    <td className="py-2 px-2 text-center font-mono tabular-nums font-semibold text-indigo-800 border-r border-slate-200 bg-indigo-50/40">
                      {avgTugas !== null ? avgTugas.toFixed(1) : '—'}
                    </td>

                    {/* PH 1-6 */}
                    {grade.ph.map((val, pIdx) => (
                      <td key={`ph-cell-${pIdx}`} className="p-1 border-r border-slate-100">
                        <input
                          type="number"
                          min={0}
                          max={100}
                          disabled={isReadOnly}
                          value={val ?? ''}
                          onChange={(e) => updatePh(stu.id, pIdx, e.target.value)}
                          placeholder="—"
                          aria-label={`PH ${pIdx + 1} ${stu.name}`}
                          className="w-12 px-1 py-1.5 text-center font-mono tabular-nums text-xs border border-transparent hover:border-violet-300 focus:border-violet-600 focus:bg-white rounded bg-transparent focus:outline-none disabled:cursor-default"
                        />
                      </td>
                    ))}
                    <td className="py-2 px-2 text-center font-mono tabular-nums font-semibold text-violet-800 border-r border-slate-200 bg-violet-50/40">
                      {avgPh !== null ? avgPh.toFixed(1) : '—'}
                    </td>

                    {/* STS Asli & STS Katrol */}
                    <td className="p-1 border-r border-slate-200 bg-sky-50/20">
                      <input
                        type="number"
                        min={0}
                        max={100}
                        disabled={isReadOnly}
                        value={grade.sts ?? ''}
                        onChange={(e) => updateExam(stu.id, 'sts', e.target.value)}
                        placeholder="—"
                        aria-label={`STS Asli ${stu.name}`}
                        className="w-14 px-1 py-1.5 text-center font-mono tabular-nums text-xs font-medium border border-sky-200 focus:border-sky-600 rounded bg-white focus:outline-none disabled:bg-slate-50"
                      />
                    </td>
                    <td className="py-2 px-2 text-center font-mono tabular-nums font-bold text-sky-800 border-r border-slate-200 bg-sky-50/70">
                      {formatScore(stsKatrol)}
                    </td>

                    {/* SAS Asli & SAS Katrol */}
                    <td className="p-1 border-r border-slate-200 bg-emerald-50/20">
                      <input
                        type="number"
                        min={0}
                        max={100}
                        disabled={isReadOnly}
                        value={grade.sas ?? ''}
                        onChange={(e) => updateExam(stu.id, 'sas', e.target.value)}
                        placeholder="—"
                        aria-label={`SAS Asli ${stu.name}`}
                        className="w-14 px-1 py-1.5 text-center font-mono tabular-nums text-xs font-medium border border-emerald-200 focus:border-emerald-600 rounded bg-white focus:outline-none disabled:bg-slate-50"
                      />
                    </td>
                    <td className="py-2 px-2 text-center font-mono tabular-nums font-bold text-emerald-800 border-r border-slate-200 bg-emerald-50/70">
                      {formatScore(sasKatrol)}
                    </td>

                    {/* Sikap Karakter K1-K3 */}
                    {(grade.karakter || [null, null, null]).map((val, kIdx) => (
                      <td key={`k-cell-${kIdx}`} className="p-1 border-r border-slate-100 bg-amber-50/20">
                        <input
                          type="number"
                          min={0}
                          max={100}
                          disabled={isReadOnly}
                          value={val ?? ''}
                          onChange={(e) => updateKarakter(stu.id, kIdx, e.target.value)}
                          placeholder="—"
                          aria-label={`Sikap Karakter K${kIdx + 1} ${stu.name}`}
                          className="w-12 px-1 py-1.5 text-center font-mono tabular-nums text-xs border border-transparent hover:border-amber-300 focus:border-amber-600 focus:bg-white rounded bg-transparent focus:outline-none disabled:cursor-default"
                        />
                      </td>
                    ))}
                    <td className="py-2 px-2 text-center font-mono tabular-nums font-bold text-amber-900 border-r border-slate-200 bg-amber-50/60">
                      {avgKarakter !== null ? avgKarakter.toFixed(1) : '—'}
                    </td>

                    {/* Nilai Akhir (Kolom Terakhir) */}
                    <td className="py-2 px-3 text-center font-mono tabular-nums font-bold text-indigo-950 bg-indigo-50/70">
                      {formatScore(finalScore)}
                    </td>
                  </tr>
                );
              })}

              {rowList.length === 0 && (
                <tr>
                  <td colSpan={26} className="py-12 text-center text-sm text-slate-500">
                    Belum ada siswa aktif pada kelas ini. Tambahkan siswa di menu Data Siswa.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </section>
    </div>
  );
}
