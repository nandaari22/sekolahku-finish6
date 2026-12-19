import express from 'express';
import crypto from 'crypto';
import fs from 'fs';
import path from 'path';
import type {
  AbsenceRecord,
  AcademicSemester,
  AcademicYearInitMode,
  AcademicYearMasterPreview,
  AcademicYearPeriod,
  AcademicYearStats,
  AutoBackupDayKey,
  AutoBackupSettings,
  BackupPayload,
  CalendarHoliday,
  ClassRoom,
  CurhatEntry,
  DeletedArchiveItem,
  DisciplineAttachment,
  DisciplineRecord,
  FullAttendanceRecord,
  GradeRecord,
  HolidayApiResponse,
  HomeroomTeacher,
  KatrolConfig,
  LoginAppearanceSettings,
  MaterialItem,
  MediaLibraryItem,
  MenuKey,
  PromotePullPayload,
  PromotePullResponse,
  SchoolState,
  SemesterScoreRecord,
  Student,
  StsAttendanceRecord,
  StsReportSettings,
  StsScoreRecord,
  StsSemester,
  SubjectGroup,
  SubjectItem,
  ScheduleItem,
  TeachingJournalItem,
  TeachingModuleItem,
  TkaPullPayload,
  TkaPullPreviewItem,
  TkaPullPreviewResponse,
  TkaPullResponse,
  TkaPullSourceOption,
  TkaPullSourcesResponse,
  TkaScoreRecord,
  TkaSemesterSlot,
  TkaSourceSemesterFilter,
  TkaSubjectKey,
  TkaSubjectSemesterScores,
  TruancyRecord,
  UserAccount,
  ViolationCategory,
  ViolationRule,
} from './src/types.ts';
import {
  DEFAULT_SEMESTER_SUBJECT_ORDER,
  createDefaultKeySubjects,
  createDefaultKopLines,
  createDefaultPrintPageSettings,
  normalizeKeySubjects,
  normalizePrintPageSettings,
  normalizeSemesterPakClassIds,
  normalizeSemesterSubjectOrder,
  resolveKopLines,
} from './src/utils/kopDefaults.ts';
import {
  createDefaultLoginSettings,
  normalizeLoginSettings,
} from './src/utils/loginDefaults.ts';

const PORT = Number(process.env.PORT) || 3000;
const DATA_DIR = path.resolve(process.cwd(), 'data');
const ACADEMIC_YEARS_DIR = path.join(DATA_DIR, 'academic-years');
const MEDIA_DIR = path.resolve(process.cwd(), 'assets', 'images');
const DRIVE_CACHE_DIR = path.join(DATA_DIR, 'drive-cache');
const LEGACY_DB_PATH = path.join(DATA_DIR, 'school-db.json');
const TRASH_PATH = path.join(DATA_DIR, 'trash.json');
const MAX_TRASH_ITEMS = 500;
const ALLOWED_MEDIA_EXTS = new Set(['.png', '.jpg', '.jpeg', '.webp', '.gif']);

function ensureMediaDir(): void {
  if (!fs.existsSync(MEDIA_DIR)) {
    fs.mkdirSync(MEDIA_DIR, { recursive: true });
  }
}

function ensureDriveCacheDir(): void {
  if (!fs.existsSync(DRIVE_CACHE_DIR)) {
    fs.mkdirSync(DRIVE_CACHE_DIR, { recursive: true });
  }
}

function isValidDriveFileId(raw: unknown): raw is string {
  return typeof raw === 'string' && /^[A-Za-z0-9_-]{10,120}$/.test(raw.trim());
}

function extractDriveFileIdFromUrl(rawUrl: unknown): string {
  if (typeof rawUrl !== 'string') return '';
  const trimmed = rawUrl.trim();
  if (!trimmed) return '';
  const expressMatch = trimmed.match(/\/api\/media-library\/drive\/([A-Za-z0-9_-]{10,120})/i);
  if (expressMatch && expressMatch[1]) return expressMatch[1];
  const phpMatch = trimmed.match(/api\.php\?[^#]*action=media_drive_file&id=([A-Za-z0-9_-]{10,120})/i);
  if (phpMatch && phpMatch[1]) return phpMatch[1];
  const driveMatch = trimmed.match(
    /(?:drive\.google\.com\/(?:file\/d\/|open\?id=|uc\?(?:[^#]*&)?id=|thumbnail\?(?:[^#]*&)?id=)|lh3\.googleusercontent\.com\/d\/)([A-Za-z0-9_-]{10,120})/i
  );
  if (driveMatch && driveMatch[1]) return driveMatch[1];
  return '';
}

function getDriveCachePaths(fileId: string): { binPath: string; metaPath: string } {
  return {
    binPath: path.join(DRIVE_CACHE_DIR, `${fileId}.bin`),
    metaPath: path.join(DRIVE_CACHE_DIR, `${fileId}.json`),
  };
}

function readCachedDriveMedia(fileId: string): { buffer: Buffer; mimeType: string } | null {
  if (!isValidDriveFileId(fileId)) return null;
  const { binPath, metaPath } = getDriveCachePaths(fileId);
  try {
    if (!fs.existsSync(binPath)) return null;
    const buffer = fs.readFileSync(binPath);
    if (buffer.length === 0) return null;
    let mimeType = 'image/jpeg';
    if (fs.existsSync(metaPath)) {
      const meta = JSON.parse(fs.readFileSync(metaPath, 'utf-8')) as { mimeType?: string };
      if (meta?.mimeType && /^image\/[a-z0-9.+-]+$/i.test(meta.mimeType)) {
        mimeType = meta.mimeType;
      }
    }
    return { buffer, mimeType };
  } catch {
    return null;
  }
}

function writeCachedDriveMedia(fileId: string, mimeType: string, buffer: Buffer): void {
  if (!isValidDriveFileId(fileId) || buffer.length === 0) return;
  try {
    ensureDriveCacheDir();
    const { binPath, metaPath } = getDriveCachePaths(fileId);
    const safeMime = /^image\/(png|jpeg|jpg|webp|gif|svg\+xml)$/i.test(mimeType)
      ? mimeType
      : 'image/jpeg';
    fs.writeFileSync(binPath, buffer);
    fs.writeFileSync(metaPath, JSON.stringify({ mimeType: safeMime }));
  } catch {
    // ignore cache write failures
  }
}

function removeCachedDriveMedia(fileId: string): void {
  if (!isValidDriveFileId(fileId)) return;
  const { binPath, metaPath } = getDriveCachePaths(fileId);
  try {
    if (fs.existsSync(binPath)) fs.unlinkSync(binPath);
  } catch {
    // ignore
  }
  try {
    if (fs.existsSync(metaPath)) fs.unlinkSync(metaPath);
  } catch {
    // ignore
  }
}

function normalizeStoredMediaPath(raw: unknown): string {
  if (typeof raw !== 'string') return '';
  let trimmed = raw.trim();
  if (!trimmed) return '';
  const phpDriveMatch = trimmed.match(/^(?:\.?\/?(?:sekolahku\/)?)api\.php\?[^#]*action=media_drive_file&id=([A-Za-z0-9_-]{10,120})$/i);
  if (phpDriveMatch && phpDriveMatch[1]) {
    return `/api/media-library/drive/${phpDriveMatch[1]}`;
  }
  trimmed = trimmed.replace(/^\/?sekolahku\/api\/media-library\/drive\//i, '/api/media-library/drive/');
  trimmed = trimmed.replace(/^\/?sekolahku\/assets\/images\//i, '/assets/images/');
  trimmed = trimmed.replace(/^\/?src\/assets\/images\//i, '/assets/images/');
  trimmed = trimmed.replace(/^\/?assets\/images\//i, '/assets/images/');
  trimmed = trimmed.replace(/^\/?data\s*gambar\//i, '/assets/images/');
  return trimmed;
}

function extractMediaFilename(rawUrl: unknown): string {
  const norm = normalizeStoredMediaPath(rawUrl);
  if (!norm) return '';
  if (norm.startsWith('/assets/images/')) {
    const base = path.basename(norm.slice('/assets/images/'.length));
    return /^[A-Za-z0-9._-]+$/.test(base) ? base : '';
  }
  const base = path.basename(norm);
  return /^[A-Za-z0-9._-]+$/.test(base) ? base : '';
}

function buildMediaUsageMap(state: SchoolState): Map<string, string[]> {
  const usage = new Map<string, string[]>();
  const addKey = (key: string, label: string) => {
    if (!key) return;
    const prev = usage.get(key) || [];
    if (!prev.includes(label)) prev.push(label);
    usage.set(key, prev);
  };
  const addRef = (url: unknown, label: string) => {
    const driveId = extractDriveFileIdFromUrl(url);
    if (driveId) {
      addKey(`drive:${driveId}`, label);
    }
    const fname = extractMediaFilename(url);
    if (fname) {
      addKey(fname, label);
    }
  };
  addRef(state.loginSettings?.logoUrl, 'Logo Login');
  addRef(state.loginSettings?.websiteLogoUrl, 'Logo Website (Header & Favicon)');
  addRef(state.loginSettings?.backgroundUrl, 'Background Login');
  addRef(state.loginSettings?.appBackgroundUrl, 'Background Semua Tampilan');
  addRef(state.stsSettings?.logoLeft, 'Logo Kiri Kop STS');
  addRef(state.stsSettings?.logoRight, 'Logo Kanan Kop STS');
  for (const m of state.materials || []) {
    if (m?.coverImage) {
      addRef(m.coverImage, `Akses Materi: ${m.title || 'Materi'}`);
    }
  }
  return usage;
}

function listMediaLibrary(state: SchoolState): MediaLibraryItem[] {
  ensureMediaDir();
  const usageMap = buildMediaUsageMap(state);
  const entries = fs.readdirSync(MEDIA_DIR, { withFileTypes: true });
  const items: MediaLibraryItem[] = [];
  for (const entry of entries) {
    if (!entry.isFile()) continue;
    const ext = path.extname(entry.name).toLowerCase();
    if (!ALLOWED_MEDIA_EXTS.has(ext)) continue;
    if (!/^[A-Za-z0-9._-]+$/.test(entry.name)) continue;
    const full = path.join(MEDIA_DIR, entry.name);
    try {
      const stat = fs.statSync(full);
      const usedBy = usageMap.get(entry.name) || [];
      items.push({
        filename: entry.name,
        url: `/assets/images/${entry.name}`,
        sizeBytes: stat.size,
        updatedAt: stat.mtime.toISOString(),
        usedBy,
        isInUse: usedBy.length > 0,
      });
    } catch {
      // ignore unreadable entries
    }
  }
  items.sort((a, b) => b.updatedAt.localeCompare(a.updatedAt) || a.filename.localeCompare(b.filename));
  return items;
}

type DbShard = 'master' | 'attendance' | 'grades' | 'learning' | 'sts' | 'settings';

const SHARD_FILES: Record<DbShard, string> = {
  master: path.join(DATA_DIR, 'master.json'),
  attendance: path.join(DATA_DIR, 'attendance.json'),
  grades: path.join(DATA_DIR, 'grades.json'),
  learning: path.join(DATA_DIR, 'learning.json'),
  sts: path.join(DATA_DIR, 'sts.json'),
  settings: path.join(DATA_DIR, 'settings.json'),
};

const ALL_SHARDS: DbShard[] = ['master', 'attendance', 'grades', 'learning', 'sts', 'settings'];
let cachedState: SchoolState | null = null;
let cachedShardsSig = '';

function getShardsSignature(): string {
  return ALL_SHARDS.map((shard) => {
    try {
      const st = fs.statSync(SHARD_FILES[shard]);
      return `${shard}:${st.mtimeMs}:${st.size}`;
    } catch {
      return `${shard}:missing`;
    }
  }).join('|');
}

function getTodayIso(): string {
  return new Date().toISOString().slice(0, 10);
}

function createInitialSeed(): SchoolState {
  const today = getTodayIso();
  const yesterday = new Date(Date.now() - 86400000).toISOString().slice(0, 10);
  const twoDaysAgo = new Date(Date.now() - 2 * 86400000).toISOString().slice(0, 10);

  const classes: ClassRoom[] = [
    {
      id: 'cls-xa',
      name: 'X-A Merdeka',
      gradeLevel: 'Kelas X',
      homeroomTeacher: 'Dra. Ratna Sari Dewi, M.Pd.',
      academicYear: '2026/2027',
      capacity: 32,
    },
    {
      id: 'cls-xb',
      name: 'X-B Merdeka',
      gradeLevel: 'Kelas X',
      homeroomTeacher: 'Budi Santoso, S.Pd.',
      academicYear: '2026/2027',
      capacity: 32,
    },
    {
      id: 'cls-xi1',
      name: 'XI-IPA 1',
      gradeLevel: 'Kelas XI',
      homeroomTeacher: 'Ahmad Fauzi, M.Si.',
      academicYear: '2026/2027',
      capacity: 30,
    },
  ];

  const students: Student[] = [
    { id: 'stu-01', nis: '20261001', name: 'Aisyah Putri Maharani', classId: 'cls-xa', gender: 'P', parentPhone: '0812-3456-7801', status: 'Aktif' },
    { id: 'stu-02', nis: '20261002', name: 'Bagas Pratama Wijaya', classId: 'cls-xa', gender: 'L', parentPhone: '0812-3456-7802', status: 'Aktif' },
    { id: 'stu-03', nis: '20261003', name: 'Citra Lestari Handayani', classId: 'cls-xa', gender: 'P', parentPhone: '0812-3456-7803', status: 'Aktif' },
    { id: 'stu-04', nis: '20261004', name: 'Dimas Aditya Nugroho', classId: 'cls-xa', gender: 'L', parentPhone: '0812-3456-7804', status: 'Aktif' },
    { id: 'stu-05', nis: '20261005', name: 'Eka Rahmawati', classId: 'cls-xa', gender: 'P', parentPhone: '0812-3456-7805', status: 'Aktif' },
    { id: 'stu-06', nis: '20261006', name: 'Fajar Ramadhan', classId: 'cls-xa', gender: 'L', parentPhone: '0812-3456-7806', status: 'Aktif' },
    { id: 'stu-07', nis: '20261007', name: 'Gita Puspita Sari', classId: 'cls-xa', gender: 'P', parentPhone: '0812-3456-7807', status: 'Aktif' },
    { id: 'stu-08', nis: '20261008', name: 'Hendra Kusuma', classId: 'cls-xa', gender: 'L', parentPhone: '0812-3456-7808', status: 'Aktif' },

    { id: 'stu-09', nis: '20261009', name: 'Intan Permata', classId: 'cls-xb', gender: 'P', parentPhone: '0813-4455-8801', status: 'Aktif' },
    { id: 'stu-10', nis: '20261010', name: 'Joko Susilo', classId: 'cls-xb', gender: 'L', parentPhone: '0813-4455-8802', status: 'Aktif' },
    { id: 'stu-11', nis: '20261011', name: 'Kartika Ayuningtyas', classId: 'cls-xb', gender: 'P', parentPhone: '0813-4455-8803', status: 'Aktif' },
    { id: 'stu-12', nis: '20261012', name: 'Lutfi Hakim', classId: 'cls-xb', gender: 'L', parentPhone: '0813-4455-8804', status: 'Aktif' },
    { id: 'stu-13', nis: '20261013', name: 'Mutiara Azzahra', classId: 'cls-xb', gender: 'P', parentPhone: '0813-4455-8805', status: 'Aktif' },

    { id: 'stu-14', nis: '20252001', name: 'Nadia Safitri', classId: 'cls-xi1', gender: 'P', parentPhone: '0856-7788-9901', status: 'Aktif' },
    { id: 'stu-15', nis: '20252002', name: 'Oki Setiawan', classId: 'cls-xi1', gender: 'L', parentPhone: '0856-7788-9902', status: 'Aktif' },
    { id: 'stu-16', nis: '20252003', name: 'Putri Wulandari', classId: 'cls-xi1', gender: 'P', parentPhone: '0856-7788-9903', status: 'Aktif' },
    { id: 'stu-17', nis: '20252004', name: 'Rizky Maulana', classId: 'cls-xi1', gender: 'L', parentPhone: '0856-7788-9904', status: 'Aktif' },
    { id: 'stu-18', nis: '20252005', name: 'Salsa Bila Khairunnisa', classId: 'cls-xi1', gender: 'P', parentPhone: '0856-7788-9905', status: 'Aktif' },
  ];

  const absences: AbsenceRecord[] = [
    {
      id: 'abs-01',
      date: today,
      classId: 'cls-xa',
      studentId: 'stu-04',
      status: 'Sakit',
      note: 'Demam, ada surat keterangan orang tua',
      createdAt: new Date().toISOString(),
    },
    {
      id: 'abs-02',
      date: today,
      classId: 'cls-xa',
      studentId: 'stu-06',
      status: 'Izin',
      note: 'Mengikuti lomba olimpiade tingkat kota',
      createdAt: new Date().toISOString(),
    },
    {
      id: 'abs-03',
      date: yesterday,
      classId: 'cls-xb',
      studentId: 'stu-10',
      status: 'Alpha',
      note: 'Belum ada keterangan hingga jam pelajaran ke-4',
      createdAt: new Date(Date.now() - 86400000).toISOString(),
    },
  ];

  const fullAttendance: FullAttendanceRecord[] = [
    {
      id: 'full-01',
      date: today,
      classId: 'cls-xi1',
      totalStudents: 5,
      note: 'Seluruh siswa hadir tepat waktu pada jam pertama',
      recordedBy: 'Ahmad Fauzi, M.Si.',
      createdAt: new Date().toISOString(),
    },
    {
      id: 'full-02',
      date: yesterday,
      classId: 'cls-xa',
      totalStudents: 8,
      note: 'Kehadiran penuh 100%, tidak ada sakit/izin/alpha',
      recordedBy: 'Dra. Ratna Sari Dewi, M.Pd.',
      createdAt: new Date(Date.now() - 86400000).toISOString(),
    },
    {
      id: 'full-03',
      date: twoDaysAgo,
      classId: 'cls-xb',
      totalStudents: 5,
      note: 'Masuk semua setelah upacara pagi',
      recordedBy: 'Budi Santoso, S.Pd.',
      createdAt: new Date(Date.now() - 2 * 86400000).toISOString(),
    },
  ];

  const subjects = [
    'Matematika',
    'Bahasa Indonesia',
    'IPA Terpadu',
    'Bahasa Inggris',
    'Informatika',
  ];

  const rawScoresXa: Array<[string, number[], number[], number, number, number[]]> = [
    ['stu-01', [88, 90, 86, 92, 91, 89, 94], [85, 88, 84, 90, 87, 91], 82, 86, [90, 92, 89]],
    ['stu-02', [78, 80, 76, 82, 79, 81, 84], [74, 76, 72, 78, 75, 79], 64, 68, [84, 86, 85]],
    ['stu-03', [92, 94, 90, 95, 93, 91, 96], [90, 92, 89, 93, 91, 94], 88, 91, [94, 93, 95]],
    ['stu-04', [72, 75, 70, 76, 74, 78, 75], [68, 70, 65, 72, 71, 74], 54, 58, [80, 82, 79]],
    ['stu-05', [84, 86, 85, 88, 87, 85, 89], [80, 82, 81, 84, 83, 85], 76, 79, [88, 87, 90]],
    ['stu-06', [68, 72, 70, 74, 71, 73, 75], [64, 68, 66, 70, 69, 71], 48, 52, [78, 80, 77]],
    ['stu-07', [86, 85, 88, 87, 89, 90, 88], [82, 84, 85, 86, 84, 87], 78, 82, [89, 90, 88]],
    ['stu-08', [80, 82, 79, 83, 81, 84, 82], [77, 75, 79, 80, 78, 81], 70, 74, [85, 84, 86]],
  ];

  const grades: GradeRecord[] = rawScoresXa.map(([studentId, tugas, ph, sts, sas, karakter]) => ({
    id: `cls-xa__Matematika__${studentId}`,
    studentId,
    classId: 'cls-xa',
    subject: 'Matematika',
    tugas,
    ph,
    sts,
    sas,
    karakter,
    updatedAt: new Date().toISOString(),
  }));

  const katrolConfigs: KatrolConfig[] = [
    {
      id: 'cls-xa__Matematika',
      classId: 'cls-xa',
      subject: 'Matematika',
      stsMin: 75,
      stsMax: 95,
      sasMin: 76,
      sasMax: 96,
      scaleBase: 'class',
    },
  ];

  const materials: MaterialItem[] = [
    {
      id: 'mat-01',
      title: 'Persamaan Linear Dua Variabel & Grafik Koordinat',
      subject: 'Matematika',
      classId: 'cls-xa',
      type: 'Modul',
      summary: 'Panduan lengkap menyelesaikan SPLDV dengan metode eliminasi, substitusi, dan interpretasi grafik Kartesius beserta latihan soal.',
      content:
        'Materi Pertemuan 1–3 Semester Genap:\n\n1. Konsep Dasar SPLDV: Bentuk umum ax + by = c dengan dua variabel berpangkat satu.\n2. Metode Grafik: Menentukan titik potong dua garis lurus pada bidang koordinat.\n3. Metode Substitusi & Eliminasi: Langkah sistematis menyederhanakan persamaan untuk memperoleh himpunan penyelesaian.\n\nLatihan Mandiri: Kerjakan 5 soal studi kasus pada halaman akhir sebelum Penilaian Harian 4.',
      resourceUrl: 'https://belajar.kemdikbud.go.id',
      coverImage: '/assets/images/materi_matematika_geometri_1796616998646.jpg',
      authorName: 'Dra. Ratna Sari Dewi, M.Pd.',
      publishedAt: yesterday,
    },
    {
      id: 'mat-02',
      title: 'Struktur Sel Tumbuhan, Klorofil & Ekosistem',
      subject: 'IPA Terpadu',
      classId: 'ALL',
      type: 'Ringkasan',
      summary: 'Ringkasan anatomi jaringan daun, proses fotosintesis pada tingkat molekuler, serta interaksi biotik-abiotik.',
      content:
        'Pokok Bahasan Biologi Terpadu:\n\n• Jaringan Epidermis & Mesofil: Peran stomata dalam pertukaran gas CO2 dan O2.\n• Reaksi Terang & Siklus Calvin: Konversi energi cahaya menjadi energi kimia pada kloroplas.\n• Rantai Makanan & Jaring Ekosistem: Aliran energi antar tingkat trofik.\n\nSiapkan laporan pengamatan mikroskop sederhana untuk dikumpulkan pada Tugas 5.',
      resourceUrl: 'https://rumah.belajar.go.id',
      coverImage: '/assets/images/materi_sains_ekosistem_1796617000659.jpg',
      authorName: 'Ahmad Fauzi, M.Si.',
      publishedAt: twoDaysAgo,
    },
    {
      id: 'mat-03',
      title: 'Kaidah Kebahasaan Teks Argumentasi & Resensi Buku',
      subject: 'Bahasa Indonesia',
      classId: 'cls-xb',
      type: 'Modul',
      summary: 'Struktur paragraf deduktif-induktif, penggunaan konjungsi kausalitas, dan teknik menyusun kritik sastra yang objektif.',
      content:
        'Panduan Literasi & Penulisan Akademik:\n\n1. Membedakan fakta empiris dan opini argumentatif dalam tajuk rencana.\n2. Menggunakan kalimat efektif serta ejaan PUEBI/EYD V yang tepat.\n3. Kerangka Resensi: Identitas karya, sinopsis ringkas, analisis keunggulan/kelemahan, dan rekomendasi pembaca.',
      resourceUrl: 'https://badanbahasa.kemdikbud.go.id',
      coverImage: '/assets/images/materi_bahasa_literasi_1796617001086.jpg',
      authorName: 'Budi Santoso, S.Pd.',
      publishedAt: today,
    },
    {
      id: 'mat-04',
      title: 'Algoritma Percabangan & Logika Dasar Pemrograman',
      subject: 'Informatika',
      classId: 'cls-xi1',
      type: 'Tautan',
      summary: 'Memahami flowchart if-else bersarang, operator logika boolean, serta studi kasus sistem penilaian otomatis.',
      content:
        'Topik Praktikum Lab Komputer:\n\n• Mengubah alur masalah sehari-hari menjadi diagram alir (flowchart).\n• Implementasi kondisi majemuk (AND, OR, NOT) tanpa kebocoran cabang.\n• Latihan membuat kalkulator predikat nilai siswa.',
      resourceUrl: 'https://informatika.belajar.id',
      authorName: 'Ahmad Fauzi, M.Si.',
      publishedAt: today,
    },
  ];

  const curhat: CurhatEntry[] = [
    {
      id: 'cur-01',
      studentName: 'Siswa Anonim',
      isAnonymous: true,
      classId: 'cls-xa',
      category: 'Akademik',
      mood: 'Cemas',
      message:
        'Bu/Pak, saya akhir-akhir ini merasa kewalahan membagi waktu antara latihan lomba ekstrakurikuler dan persiapan STS Matematika. Nilai PH terakhir saya turun dan saya takut mengecewakan orang tua.',
      status: 'Ditanggapi',
      teacherReply:
        'Terima kasih sudah berani bercerita dengan jujur. Tidak apa-apa merasa lelah saat jadwal padat. Besok setelah jam istirahat kedua kita atur jadwal belajar ringkas bersama dan membahas topik PH yang masih sulit, ya.',
      repliedAt: yesterday,
      createdAt: twoDaysAgo,
    },
    {
      id: 'cur-02',
      studentName: 'Citra Lestari Handayani',
      isAnonymous: false,
      classId: 'cls-xa',
      category: 'Pertemanan',
      mood: 'Sedih',
      message:
        'Saya merasa canggung di kelompok tugas proyek karena ide saya sering tidak didengarkan dan pembagian tugasnya terasa kurang adil.',
      status: 'Menunggu',
      teacherReply: '',
      repliedAt: '',
      createdAt: today,
    },
    {
      id: 'cur-03',
      studentName: 'Siswa Anonim',
      isAnonymous: true,
      classId: 'cls-xi1',
      category: 'Motivasi',
      mood: 'Lelah',
      message:
        'Akhir semester mulai terasa berat dan saya kehilangan fokus belajar di rumah karena suasana rumah cukup bising di sore hari.',
      status: 'Menunggu',
      teacherReply: '',
      repliedAt: '',
      createdAt: today,
    },
  ];

  const users: UserAccount[] = [
    { id: 'usr-1', username: 'admin', password: 'admin', name: 'Administrator Sistem', role: 'admin' },
    { id: 'usr-2', username: 'guru', password: 'guru123', name: 'Ahmad Fauzi, M.Si.', role: 'guru' },
    {
      id: 'usr-4',
      username: 'sekretaris',
      password: 'sekretaris123',
      name: 'Sekretaris Kelas',
      role: 'sekretaris',
      allowedMenus: ['dashboard', 'siswa', 'absensi-ketidakhadiran', 'kedisiplinan-point', 'materi'],
    },
  ];

  const homeroomTeachers: HomeroomTeacher[] = createDefaultHomeroomTeachers(classes);
  const violationRules: ViolationRule[] = createDefaultViolationRules();
  const disciplineRecords: DisciplineRecord[] = createDefaultDisciplineRecords(
    today,
    yesterday,
    twoDaysAgo
  );
  const stsSettings: StsReportSettings = createDefaultStsSettings(today);
  const loginSettings: LoginAppearanceSettings = createDefaultLoginSettings(stsSettings.schoolName);
  const stsScores: StsScoreRecord[] = createDefaultStsScores(rawScoresXa);
  const stsAttendance: StsAttendanceRecord[] = createDefaultStsAttendance();
  const semesterScores: SemesterScoreRecord[] = [];
  const tkaScores: TkaScoreRecord[] = createDefaultTkaScores();
  const subjectItems: SubjectItem[] = createDefaultSubjectItems(subjects);
  const schedules: ScheduleItem[] = [
    {
      id: 'sch-01',
      classId: 'cls-xa',
      day: 'Senin',
      timeSlot: '07:00 - 08:30',
      subject: 'Pendidikan Agama dan Budi Pekerti',
      teacherName: 'Drs. H. M. Amin, M.Pd.I.',
      room: 'Ruang X-A',
      note: 'Upacara bendera',
    },
    {
      id: 'sch-02',
      classId: 'cls-xa',
      day: 'Senin',
      timeSlot: '08:30 - 10:00',
      subject: 'Matematika',
      teacherName: 'Dra. Ratna Sari Dewi, M.Pd.',
      room: 'Ruang X-A',
      note: 'Materi SPLDV',
    },
  ];
  const journals: TeachingJournalItem[] = [
    {
      id: 'jrn-01',
      date: today,
      classId: 'cls-xa',
      subject: 'Matematika',
      teacherName: 'Dra. Ratna Sari Dewi, M.Pd.',
      hourNumber: 'Jam Ke 2-3',
      topic: 'Sistem Persamaan Linear Dua Variabel (SPLDV)',
      attendanceSummary: 'Hadir: 30, Sakit: 1, Izin: 1, Alpha: 0',
      notes: 'Siswa aktif berdiskusi dalam kelompok menyelesaikan soal cerita.',
      createdAt: new Date().toISOString(),
    },
  ];
  const teachingModules: TeachingModuleItem[] = [
    {
      id: 'mod-01',
      subject: 'Matematika',
      fileUrl: 'https://drive.google.com/drive/folders/contoh-modul-matematika',
      updatedAt: today,
    },
  ];

  return {
    users,
    homeroomTeachers,
    classes,
    students,
    absences,
    fullAttendance,
    truancies: [],
    grades,
    katrolConfigs,
    materials,
    curhat,
    violationRules,
    disciplineRecords,
    stsScores,
    stsAttendance,
    semesterScores,
    tkaScores,
    tkaCustomSubjects: createDefaultTkaCustomSubjects(),
    stsSettings,
    loginSettings,
    autoBackupSettings: createDefaultAutoBackupSettings(),
    subjectItems,
    subjects,
    schedules,
    journals,
    teachingModules,
  };
}

function extractDriveFolderId(raw: string): string {
  const trimmed = String(raw || '').trim();
  if (!trimmed) return '';
  const folderMatch = trimmed.match(/\/folders\/([a-zA-Z0-9_-]+)/);
  if (folderMatch?.[1]) return folderMatch[1];
  const idMatch = trimmed.match(/[?&]id=([a-zA-Z0-9_-]+)/);
  if (idMatch?.[1]) return idMatch[1];
  return trimmed;
}

function getTimerDurationMsServer(
  cfg: Pick<AutoBackupSettings, 'timerHours' | 'timerMinutes' | 'timerSeconds'>
): number {
  const h = Math.max(0, Math.min(99, Math.floor(Number(cfg.timerHours) || 0)));
  const m = Math.max(0, Math.min(59, Math.floor(Number(cfg.timerMinutes) || 0)));
  const s = Math.max(0, Math.min(59, Math.floor(Number(cfg.timerSeconds) || 0)));
  return Math.max(10, h * 3600 + m * 60 + s) * 1000;
}

const SERVER_DAY_INDEX_MAP: AutoBackupDayKey[] = [
  'minggu',
  'senin',
  'selasa',
  'rabu',
  'kamis',
  'jumat',
  'sabtu',
];

function isMatchingScheduleDayServer(scheduleDay: AutoBackupDayKey, date = new Date()): boolean {
  if (!scheduleDay || scheduleDay === 'everyday') return true;
  return SERVER_DAY_INDEX_MAP[date.getDay()] === scheduleDay;
}

const DEFAULT_DRIVE_FOLDER_ID = '1Yf1ufo1kgsUTmIzr50zOpP_CBhDYS9gE';
const DEFAULT_EVIDENCE_DRIVE_FOLDER_ID = '1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf';

function sanitizeDisciplineAttachments(raw: unknown): DisciplineAttachment[] {
  if (!Array.isArray(raw)) return [];
  const seen = new Set<string>();
  const cleaned: DisciplineAttachment[] = [];
  for (const item of raw) {
    if (!item || typeof item !== 'object') continue;
    const obj = item as Partial<DisciplineAttachment>;
    const id = String(obj.id || obj.driveFileId || '').trim();
    const driveFileId = String(obj.driveFileId || '').trim();
    const driveUrl = String(obj.driveUrl || '').trim();
    const name = String(obj.name || '').trim();
    if (!name || (!driveUrl && !driveFileId)) continue;
    const dedupeKey = driveFileId || id || driveUrl;
    if (seen.has(dedupeKey)) continue;
    seen.add(dedupeKey);
    cleaned.push({
      id: id || `att-${Date.now()}-${cleaned.length + 1}`,
      name: name.slice(0, 200),
      mimeType: String(obj.mimeType || 'application/octet-stream').trim().slice(0, 120),
      size: Math.max(0, Math.round(Number(obj.size) || 0)),
      driveFileId,
      driveUrl: driveUrl || (driveFileId ? `https://drive.google.com/file/d/${driveFileId}/view` : ''),
      folderId: String(obj.folderId || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID).trim(),
      uploadedAt: String(obj.uploadedAt || new Date().toISOString()),
    });
  }
  return cleaned;
}

function createDefaultAutoBackupSettings(): AutoBackupSettings {
  return {
    enabled: false,
    scheduleDay: 'everyday',
    timerHours: 0,
    timerMinutes: 30,
    timerSeconds: 0,
    autoDownloadFile: false,
    driveUrl: '',
    driveFolderId: DEFAULT_DRIVE_FOLDER_ID,
    connectionStatus: 'disconnected',
    lastStatusMessage: 'Belum terhubung ke URL Drive.',
    lastCheckedAt: null,
    lastBackupAt: null,
    lastBackupFileName: '',
    evidenceDriveUrl: '',
    evidenceDriveFolderId: DEFAULT_EVIDENCE_DRIVE_FOLDER_ID,
    evidenceConnectionStatus: 'disconnected',
    evidenceLastStatusMessage: 'Belum diuji koneksi ke folder Drive bukti kedisiplinan.',
    evidenceLastCheckedAt: null,
  };
}

function normalizeAutoBackupSettings(raw: unknown): AutoBackupSettings {
  const def = createDefaultAutoBackupSettings();
  if (!raw || typeof raw !== 'object') return def;
  const obj = raw as Partial<AutoBackupSettings> & { intervalMinutes?: unknown };
  const driveUrl = typeof obj.driveUrl === 'string' ? obj.driveUrl.trim() : '';
  const driveFolderId =
    typeof obj.driveFolderId === 'string' && obj.driveFolderId.trim()
      ? obj.driveFolderId.trim()
      : DEFAULT_DRIVE_FOLDER_ID;
  const evidenceDriveUrl = typeof obj.evidenceDriveUrl === 'string' ? obj.evidenceDriveUrl.trim() : '';
  const evidenceDriveFolderId =
    typeof obj.evidenceDriveFolderId === 'string' && obj.evidenceDriveFolderId.trim()
      ? obj.evidenceDriveFolderId.trim()
      : DEFAULT_EVIDENCE_DRIVE_FOLDER_ID;
  const validDays: readonly AutoBackupDayKey[] = [
    'everyday',
    'senin',
    'selasa',
    'rabu',
    'kamis',
    'jumat',
    'sabtu',
    'minggu',
  ];
  const scheduleDay = validDays.includes(obj.scheduleDay as AutoBackupDayKey)
    ? (obj.scheduleDay as AutoBackupDayKey)
    : 'everyday';

  let timerHours = obj.timerHours !== undefined ? Math.max(0, Math.min(99, Math.floor(Number(obj.timerHours) || 0))) : -1;
  let timerMinutes = obj.timerMinutes !== undefined ? Math.max(0, Math.min(59, Math.floor(Number(obj.timerMinutes) || 0))) : -1;
  let timerSeconds = obj.timerSeconds !== undefined ? Math.max(0, Math.min(59, Math.floor(Number(obj.timerSeconds) || 0))) : -1;

  if (timerHours < 0 || timerMinutes < 0 || timerSeconds < 0) {
    const legacyMin = Number(obj.intervalMinutes);
    if (Number.isFinite(legacyMin) && legacyMin > 0) {
      timerHours = Math.min(99, Math.floor(legacyMin / 60));
      timerMinutes = Math.floor(legacyMin % 60);
      timerSeconds = 0;
    } else {
      timerHours = def.timerHours;
      timerMinutes = def.timerMinutes;
      timerSeconds = def.timerSeconds;
    }
  }

  if (timerHours === 0 && timerMinutes === 0 && timerSeconds < 10) {
    timerSeconds = 10;
  }

  const effectiveEvidenceUrl = evidenceDriveUrl || driveUrl;

  return {
    enabled: Boolean(obj.enabled),
    scheduleDay,
    timerHours,
    timerMinutes,
    timerSeconds,
    autoDownloadFile: obj.autoDownloadFile === undefined ? true : Boolean(obj.autoDownloadFile),
    driveUrl,
    driveFolderId,
    connectionStatus: driveUrl && obj.connectionStatus === 'connected' ? 'connected' : 'disconnected',
    lastStatusMessage:
      typeof obj.lastStatusMessage === 'string' && obj.lastStatusMessage.trim()
        ? obj.lastStatusMessage.trim()
        : driveUrl
        ? 'Status koneksi belum diuji.'
        : def.lastStatusMessage,
    lastCheckedAt: typeof obj.lastCheckedAt === 'string' ? obj.lastCheckedAt : null,
    lastBackupAt: typeof obj.lastBackupAt === 'string' ? obj.lastBackupAt : null,
    lastBackupFileName: typeof obj.lastBackupFileName === 'string' ? obj.lastBackupFileName : '',
    evidenceDriveUrl,
    evidenceDriveFolderId,
    evidenceConnectionStatus:
      effectiveEvidenceUrl && obj.evidenceConnectionStatus === 'connected' ? 'connected' : 'disconnected',
    evidenceLastStatusMessage:
      typeof obj.evidenceLastStatusMessage === 'string' && obj.evidenceLastStatusMessage.trim()
        ? obj.evidenceLastStatusMessage.trim()
        : effectiveEvidenceUrl
        ? 'Status koneksi Drive bukti belum diuji.'
        : def.evidenceLastStatusMessage,
    evidenceLastCheckedAt:
      typeof obj.evidenceLastCheckedAt === 'string' ? obj.evidenceLastCheckedAt : null,
  };
}

function createDefaultHomeroomTeachers(classes: ClassRoom[]): HomeroomTeacher[] {
  const presets: Array<{
    nip: string;
    subjectSpecialty: string;
    phone: string;
    email: string;
  }> = [
    {
      nip: '198204152008012011',
      subjectSpecialty: 'Matematika',
      phone: '0812-2201-4401',
      email: 'ratna.dewi@ruangkelas.sch.id',
    },
    {
      nip: '198609212010011008',
      subjectSpecialty: 'Bahasa Indonesia',
      phone: '0813-3302-5502',
      email: 'budi.santoso@ruangkelas.sch.id',
    },
    {
      nip: '198401102009021004',
      subjectSpecialty: 'IPA Terpadu',
      phone: '0856-4403-6603',
      email: 'ahmad.fauzi@ruangkelas.sch.id',
    },
  ];
  return classes.map((cls, idx) => ({
    id: `wk-${String(idx + 1).padStart(2, '0')}`,
    nip: presets[idx]?.nip || `19890101201501100${idx + 1}`,
    name: cls.homeroomTeacher,
    subjectSpecialty: presets[idx]?.subjectSpecialty || 'Guru Kelas',
    phone: presets[idx]?.phone || '-',
    email: presets[idx]?.email || '-',
    classId: cls.id,
    status: 'Aktif',
  }));
}

function createDefaultViolationRules(): ViolationRule[] {
  return [
    {
      id: 'rule-01',
      code: 'P-01',
      name: 'Terlambat hadir melebihi 10 menit tanpa keterangan',
      category: 'Ringan',
      points: 5,
      sanctionGuide: 'Teguran lisan & mencatat alasan keterlambatan',
    },
    {
      id: 'rule-02',
      code: 'P-02',
      name: 'Atribut seragam sekolah tidak lengkap / tidak rapi',
      category: 'Ringan',
      points: 5,
      sanctionGuide: 'Teguran lisan & pembinaan kerapihan oleh wali kelas',
    },
    {
      id: 'rule-03',
      code: 'P-03',
      name: 'Menggunakan gawai saat pembelajaran tanpa izin guru',
      category: 'Sedang',
      points: 15,
      sanctionGuide: 'Penitipan gawai hingga jam pulang & pembinaan wali kelas',
    },
    {
      id: 'rule-04',
      code: 'P-04',
      name: 'Meninggalkan jam pelajaran / membolos',
      category: 'Sedang',
      points: 20,
      sanctionGuide: 'Konseling BK, tugas pembinaan & pemberitahuan orang tua',
    },
    {
      id: 'rule-05',
      code: 'P-05',
      name: 'Merusak sarana atau fasilitas kelas / sekolah',
      category: 'Berat',
      points: 35,
      sanctionGuide: 'Surat Peringatan 1, perbaikan fasilitas & panggilan orang tua',
    },
    {
      id: 'rule-06',
      code: 'P-06',
      name: 'Perundungan (bullying) atau perkelahian di lingkungan sekolah',
      category: 'Berat',
      points: 50,
      sanctionGuide: 'Konseling intensif BK, Surat Peringatan & panggilan orang tua',
    },
  ];
}

function createDefaultDisciplineRecords(
  today: string,
  yesterday: string,
  twoDaysAgo: string
): DisciplineRecord[] {
  return [
    {
      id: 'disc-01',
      date: twoDaysAgo,
      classId: 'cls-xa',
      studentId: 'stu-06',
      ruleId: 'rule-01',
      violationName: 'Terlambat hadir melebihi 10 menit tanpa keterangan',
      category: 'Ringan',
      points: 5,
      description: 'Hadir pukul 07.22 WIB saat jam pelajaran pertama sudah berlangsung.',
      reportedBy: 'Dra. Ratna Sari Dewi, M.Pd.',
      followUpStatus: 'Selesai',
      followUpAction: 'Teguran lisan dan membuat komitmen datang tepat waktu bersama wali kelas.',
      followUpDate: twoDaysAgo,
      followUpBy: 'Dra. Ratna Sari Dewi, M.Pd.',
      followUpAttachments: [],
      createdAt: new Date(Date.now() - 2 * 86400000).toISOString(),
    },
    {
      id: 'disc-02',
      date: yesterday,
      classId: 'cls-xb',
      studentId: 'stu-10',
      ruleId: 'rule-04',
      violationName: 'Meninggalkan jam pelajaran / membolos',
      category: 'Sedang',
      points: 20,
      description: 'Tidak berada di kelas setelah jam istirahat kedua hingga jam pelajaran terakhir.',
      reportedBy: 'Budi Santoso, S.Pd.',
      followUpStatus: 'Dalam Pembinaan',
      followUpAction: 'Dijadwalkan sesi konseling BK dan komunikasi awal dengan orang tua.',
      followUpDate: today,
      followUpBy: 'Guru BK & Budi Santoso, S.Pd.',
      followUpAttachments: [],
      createdAt: new Date(Date.now() - 86400000).toISOString(),
    },
    {
      id: 'disc-03',
      date: today,
      classId: 'cls-xa',
      studentId: 'stu-02',
      ruleId: 'rule-03',
      violationName: 'Menggunakan gawai saat pembelajaran tanpa izin guru',
      category: 'Sedang',
      points: 15,
      description: 'Bermain gim di ponsel saat diskusi kelompok berlangsung.',
      reportedBy: 'Dra. Ratna Sari Dewi, M.Pd.',
      followUpStatus: 'Belum Ditindak',
      followUpAction: '',
      followUpDate: '',
      followUpBy: '',
      followUpAttachments: [],
      createdAt: new Date().toISOString(),
    },
  ];
}

function createDefaultStsSettings(today: string): StsReportSettings {
  const kopLines = createDefaultKopLines();
  return {
    schoolName: kopLines.line3.text,
    schoolAddress: kopLines.line5.text,
    city: 'Tulungagung',
    reportDate: today,
    principalName: 'Drs. Hendra Wijaya, M.Pd.',
    principalNip: '197108141998021003',
    logoLeft: '',
    logoRight: '',
    kopLines,
    keySubjects: createDefaultKeySubjects(),
    semesterSubjectOrder: [...DEFAULT_SEMESTER_SUBJECT_ORDER, 'PAK'],
    semesterPakClassIds: [],
    showKkm: true,
    showDescription: true,
    printPage: createDefaultPrintPageSettings(),
  };
}

function createDefaultStsScores(
  rawScoresXa?: Array<[string, number[], number[], number, number, number[]]>
): StsScoreRecord[] {
  const academicYear = '2026/2027';
  const semester: StsSemester = 'Semester 1 (Ganjil)';
  const now = new Date().toISOString();
  const baseRows = rawScoresXa || [
    ['stu-01', [88, 90, 86, 92, 91, 89, 94], [85, 88, 84, 90, 87, 91], 82, 86, [90, 92, 89]],
    ['stu-02', [78, 80, 76, 82, 79, 81, 84], [74, 76, 72, 78, 75, 79], 64, 68, [84, 86, 85]],
    ['stu-03', [92, 94, 90, 95, 93, 91, 96], [90, 92, 89, 93, 91, 94], 88, 91, [94, 93, 95]],
    ['stu-04', [72, 75, 70, 76, 74, 78, 75], [68, 70, 65, 72, 71, 74], 54, 58, [80, 82, 79]],
    ['stu-05', [84, 86, 85, 88, 87, 85, 89], [80, 82, 81, 84, 83, 85], 76, 79, [88, 87, 90]],
    ['stu-06', [68, 72, 70, 74, 71, 73, 75], [64, 68, 66, 70, 69, 71], 48, 52, [78, 80, 77]],
    ['stu-07', [86, 85, 88, 87, 89, 90, 88], [82, 84, 85, 86, 84, 87], 78, 82, [89, 90, 88]],
    ['stu-08', [80, 82, 79, 83, 81, 84, 82], [77, 75, 79, 80, 78, 81], 70, 74, [85, 84, 86]],
  ];
  const result: StsScoreRecord[] = [];
  const otherSubjects: Array<{ subject: string; offset: number; kkm: number }> = [
    { subject: 'Bahasa Indonesia', offset: 4, kkm: 75 },
    { subject: 'IPA Terpadu', offset: 2, kkm: 75 },
    { subject: 'Bahasa Inggris', offset: 3, kkm: 75 },
    { subject: 'Informatika', offset: 5, kkm: 75 },
  ];

  for (const [stuId, tugasArr, phArr, stsVal] of baseRows) {
    const mathScore = Math.min(98, Math.max(75, stsVal + 10));
    const mathTp1 = tugasArr[0] ?? mathScore;
    const mathTp2 = phArr[0] ?? mathScore;
    const mathTp3 = phArr[1] ?? mathScore;
    result.push({
      id: `cls-xa__${academicYear}__${semester}__Matematika__${stuId}`,
      studentId: stuId,
      classId: 'cls-xa',
      academicYear,
      semester,
      subject: 'Matematika',
      tp1: mathTp1,
      tp2: mathTp2,
      tp3: mathTp3,
      kkm: 75,
      score: mathScore,
      competencyNote:
        mathScore >= 88
          ? 'Sangat baik dalam memahami persamaan linear dan pemecahan masalah aljabar.'
          : 'Mampu menyelesaikan konsep dasar persamaan linear dengan baik.',
      updatedAt: now,
    });

    for (const sub of otherSubjects) {
      const val = Math.min(98, Math.max(75, mathScore + sub.offset));
      result.push({
        id: `cls-xa__${academicYear}__${semester}__${sub.subject}__${stuId}`,
        studentId: stuId,
        classId: 'cls-xa',
        academicYear,
        semester,
        subject: sub.subject,
        tp1: Math.min(98, Math.max(75, val - 1)),
        tp2: Math.min(98, Math.max(75, val + 1)),
        tp3: val,
        kkm: sub.kkm,
        score: val,
        competencyNote:
          val >= 88
            ? `Menunjukkan penguasaan kompetensi ${sub.subject} sangat baik pada tengah semester.`
            : `Mencapai ketuntasan belajar ${sub.subject} dengan baik.`,
        updatedAt: now,
      });
    }
  }
  return result;
}

function createDefaultStsAttendance(): StsAttendanceRecord[] {
  const academicYear = '2026/2027';
  const semester: StsSemester = 'Semester 1 (Ganjil)';
  const now = new Date().toISOString();
  return [
    {
      id: `cls-xa__${academicYear}__${semester}__stu-01`,
      studentId: 'stu-01',
      classId: 'cls-xa',
      academicYear,
      semester,
      sakit: 0,
      izin: 0,
      alpha: 0,
      homeroomNote: 'Pertahankan kedisiplinan, keaktifan diskusi, dan prestasi belajarmu di kelas.',
      updatedAt: now,
    },
    {
      id: `cls-xa__${academicYear}__${semester}__stu-04`,
      studentId: 'stu-04',
      classId: 'cls-xa',
      academicYear,
      semester,
      sakit: 1,
      izin: 0,
      alpha: 0,
      homeroomNote: 'Terus tingkatkan ketelitian latihan soal agar capaian tengah semester semakin optimal.',
      updatedAt: now,
    },
    {
      id: `cls-xa__${academicYear}__${semester}__stu-06`,
      studentId: 'stu-06',
      classId: 'cls-xa',
      academicYear,
      semester,
      sakit: 0,
      izin: 1,
      alpha: 0,
      homeroomNote: 'Aktif berprestasi di kegiatan sekolah; tetap jaga keseimbangan dengan tugas harian.',
      updatedAt: now,
    },
  ];
}

const BASE_TKA_SUBJECT_KEYS: TkaSubjectKey[] = [
  'matematika',
  'bahasa_indonesia',
  'bahasa_inggris',
  'ipa',
  'ips',
  'ppkn',
  'agama',
];

const TKA_SUBJECT_KEYS: TkaSubjectKey[] = [...BASE_TKA_SUBJECT_KEYS, 'pak'];

function createEmptyTkaSubjectScores(): Record<TkaSubjectKey, TkaSubjectSemesterScores> {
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

function createDefaultTkaCustomSubjects(): import('./src/types.ts').TkaCustomSubject[] {
  return [
    { id: 'tka-mat', code: 'MAT', name: 'Matematika' },
    { id: 'tka-bin', code: 'BIN', name: 'Bahasa Indonesia' },
  ];
}

function createDefaultTkaScores(): TkaScoreRecord[] {
  const now = new Date().toISOString();
  const presets: Array<{ studentId: string; base: number; tkaMat: number; tkaBin: number }> = [
    { studentId: 'stu-01', base: 86, tkaMat: 89, tkaBin: 91 },
    { studentId: 'stu-02', base: 79, tkaMat: 78, tkaBin: 82 },
    { studentId: 'stu-03', base: 90, tkaMat: 94, tkaBin: 92 },
    { studentId: 'stu-04', base: 76, tkaMat: 74, tkaBin: 79 },
    { studentId: 'stu-05', base: 84, tkaMat: 85, tkaBin: 87 },
    { studentId: 'stu-06', base: 75, tkaMat: 72, tkaBin: 77 },
    { studentId: 'stu-07', base: 85, tkaMat: 86, tkaBin: 88 },
    { studentId: 'stu-08', base: 81, tkaMat: 80, tkaBin: 84 },
  ];
  const clamp = (v: number) => Math.max(60, Math.min(99, Math.round(v)));
  return presets.map((p, stuIdx) => {
    const subjects = createEmptyTkaSubjectScores();
    BASE_TKA_SUBJECT_KEYS.forEach((key, subIdx) => {
      const offset = (subIdx % 3) + ((stuIdx + subIdx) % 2);
      subjects[key] = {
        s1: clamp(p.base - 2 + offset),
        s2: clamp(p.base - 1 + offset),
        s3: clamp(p.base + offset),
        s4: clamp(p.base + 1 + offset),
        s5: clamp(p.base + 2 + offset),
      };
    });
    return {
      id: `cls-xa__${p.studentId}`,
      studentId: p.studentId,
      classId: 'cls-xa',
      subjects,
      tkaMat: p.tkaMat,
      tkaBin: p.tkaBin,
      updatedAt: now,
    };
  });
}

function createDefaultSubjectItems(subjectNames: string[]): SubjectItem[] {
  const presets: Record<
    string,
    { code: string; group: SubjectGroup; kkm: number; hoursPerWeek: number; teacherName: string }
  > = {
    Matematika: {
      code: 'MAT-01',
      group: 'MIPA & Teknologi',
      kkm: 75,
      hoursPerWeek: 4,
      teacherName: 'Dra. Ratna Sari Dewi, M.Pd.',
    },
    'Bahasa Indonesia': {
      code: 'BIN-02',
      group: 'Bahasa & Sastra',
      kkm: 75,
      hoursPerWeek: 4,
      teacherName: 'Budi Santoso, S.Pd.',
    },
    'IPA Terpadu': {
      code: 'IPA-03',
      group: 'MIPA & Teknologi',
      kkm: 75,
      hoursPerWeek: 4,
      teacherName: 'Ahmad Fauzi, M.Si.',
    },
    'Bahasa Inggris': {
      code: 'BIG-04',
      group: 'Bahasa & Sastra',
      kkm: 75,
      hoursPerWeek: 3,
      teacherName: 'Siti Nurhaliza, S.Pd.',
    },
    Informatika: {
      code: 'INF-05',
      group: 'MIPA & Teknologi',
      kkm: 75,
      hoursPerWeek: 3,
      teacherName: 'Ahmad Fauzi, M.Si.',
    },
  };
  return subjectNames.map((name, idx) => ({
    id: `sub-${String(idx + 1).padStart(2, '0')}`,
    code: presets[name]?.code || `MP-${String(idx + 1).padStart(2, '0')}`,
    name,
    group: presets[name]?.group || 'Umum',
    kkm: presets[name]?.kkm ?? 75,
    hoursPerWeek: presets[name]?.hoursPerWeek ?? 2,
    teacherName: presets[name]?.teacherName || 'Guru Mata Pelajaran',
    status: 'Aktif',
  }));
}

function syncSubjectsList(items: SubjectItem[]): string[] {
  const active = items.filter((s) => s.status === 'Aktif').map((s) => s.name);
  if (active.length > 0) return active;
  return items.map((s) => s.name);
}

function ensureDashboardMenu(menus: unknown): MenuKey[] {
  if (!Array.isArray(menus)) return ['dashboard'];
  const cleaned = menus.filter((m): m is MenuKey => typeof m === 'string' && m.trim() !== '');
  return cleaned.includes('dashboard') ? cleaned : ['dashboard', ...cleaned];
}

function normalizeSchoolState(parsed: Partial<SchoolState>): { state: SchoolState; dirty: boolean } {
  let dirty = false;
  const grades = (Array.isArray(parsed.grades) ? parsed.grades : [])
    .filter((g): g is GradeRecord => Boolean(g && typeof g === 'object'))
    .map((g) => {
      const tugasOk = Array.isArray(g.tugas) && g.tugas.length === 7;
      const phOk = Array.isArray(g.ph) && g.ph.length === 6;
      const karakterOk = Array.isArray(g.karakter) && g.karakter.length === 3;
      const hasId = typeof g.id === 'string' && g.id.trim() !== '';
      if (tugasOk && phOk && karakterOk && hasId) {
        return g;
      }
      dirty = true;
      const tugas = Array.from({ length: 7 }, (_, i) =>
        Array.isArray(g.tugas) && g.tugas[i] !== undefined ? g.tugas[i] : null
      ) as GradeRecord['tugas'];
      const ph = Array.from({ length: 6 }, (_, i) =>
        Array.isArray(g.ph) && g.ph[i] !== undefined ? g.ph[i] : null
      ) as GradeRecord['ph'];
      const karakter = Array.from({ length: 3 }, (_, i) =>
        Array.isArray(g.karakter) && g.karakter[i] !== undefined ? g.karakter[i] : null
      ) as [number | null, number | null, number | null];
      const fallbackId = `${g.classId || ''}__${g.subject || ''}__${g.studentId || ''}`;
      return {
        ...g,
        id: hasId ? g.id : fallbackId,
        tugas,
        ph,
        karakter,
      };
    });
  let homeroomTeachers = parsed.homeroomTeachers;
  if (!Array.isArray(homeroomTeachers)) {
    homeroomTeachers = createDefaultHomeroomTeachers(parsed.classes || []);
    dirty = true;
  }
  let violationRules = parsed.violationRules;
  if (!Array.isArray(violationRules)) {
    violationRules = createDefaultViolationRules();
    dirty = true;
  }
  let disciplineRecords = parsed.disciplineRecords;
  if (!Array.isArray(disciplineRecords)) {
    const today = getTodayIso();
    const yesterday = new Date(Date.now() - 86400000).toISOString().slice(0, 10);
    const twoDaysAgo = new Date(Date.now() - 2 * 86400000).toISOString().slice(0, 10);
    disciplineRecords = createDefaultDisciplineRecords(today, yesterday, twoDaysAgo);
    dirty = true;
  } else {
    disciplineRecords = disciplineRecords.map((r) => {
      const atts = sanitizeDisciplineAttachments(r?.followUpAttachments);
      if (!Array.isArray(r.followUpAttachments) || r.followUpAttachments.length !== atts.length) {
        dirty = true;
      }
      return {
        ...r,
        followUpAttachments: atts,
      };
    });
  }
  let stsScores = parsed.stsScores;
  if (!Array.isArray(stsScores)) {
    stsScores = createDefaultStsScores();
    dirty = true;
  } else {
    stsScores = stsScores.map((r) => {
      if (r.tp1 !== undefined && r.tp2 !== undefined && r.tp3 !== undefined) {
        return r;
      }
      dirty = true;
      return {
        ...r,
        tp1: r.tp1 !== undefined ? r.tp1 : r.score !== null ? Math.min(100, r.score + 1) : null,
        tp2: r.tp2 !== undefined ? r.tp2 : r.score ?? null,
        tp3: r.tp3 !== undefined ? r.tp3 : r.score !== null ? Math.max(0, r.score - 1) : null,
      };
    });
  }
  let stsAttendance = parsed.stsAttendance;
  if (!Array.isArray(stsAttendance)) {
    stsAttendance = createDefaultStsAttendance();
    dirty = true;
  }
  let semesterScores = parsed.semesterScores;
  if (!Array.isArray(semesterScores)) {
    semesterScores = [];
    dirty = true;
  } else {
    semesterScores = semesterScores
      .filter((sm): sm is SemesterScoreRecord => Boolean(sm && typeof sm === 'object'))
      .map((sm) => {
        const year = String(sm.academicYear || '2026/2027');
        const sem = sm.semester === 'Semester 2 (Genap)' ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)';
        const hasId = typeof sm.id === 'string' && sm.id.trim() !== '';
        const fallbackId = `${sm.classId || ''}__${year}__${sem}__${sm.studentId || ''}`;
        const scoresObj = sm.scores && typeof sm.scores === 'object' && !Array.isArray(sm.scores) ? sm.scores : {};
        if (!hasId || sm.semester !== sem || scoresObj !== sm.scores) {
          dirty = true;
        }
        return {
          ...sm,
          id: hasId ? sm.id : fallbackId,
          academicYear: year,
          semester: sem,
          scores: scoresObj,
          updatedAt: sm.updatedAt || new Date().toISOString(),
        };
      });
  }
  let tkaCustomSubjects = parsed.tkaCustomSubjects;
  if (!Array.isArray(tkaCustomSubjects) || tkaCustomSubjects.length === 0) {
    tkaCustomSubjects = createDefaultTkaCustomSubjects();
    dirty = true;
  }
  let tkaScores = parsed.tkaScores;
  if (!Array.isArray(tkaScores)) {
    tkaScores = createDefaultTkaScores();
    dirty = true;
  } else {
    const tkaKeys: TkaSubjectKey[] = [
      'matematika',
      'bahasa_indonesia',
      'bahasa_inggris',
      'ipa',
      'ips',
      'ppkn',
      'agama',
      'pak',
    ];
    tkaScores = tkaScores
      .filter((r): r is TkaScoreRecord => Boolean(r && typeof r === 'object'))
      .map((r) => {
        const rawSubj = (r.subjects && typeof r.subjects === 'object' ? r.subjects : {}) as Record<
          string,
          Partial<TkaSubjectSemesterScores> | undefined
        >;
        const cleanSubjects = {} as Record<TkaSubjectKey, TkaSubjectSemesterScores>;
        for (const k of tkaKeys) {
          const row = rawSubj[k] || {};
          cleanSubjects[k] = {
            s1: row.s1 ?? null,
            s2: row.s2 ?? null,
            s3: row.s3 ?? null,
            s4: row.s4 ?? null,
            s5: row.s5 ?? null,
          };
        }
        const customScores = {
          ...(r.customScores && typeof r.customScores === 'object' && !Array.isArray(r.customScores)
            ? r.customScores
            : {}),
        };
        let tkaMat = r.tkaMat ?? null;
        let tkaBin = r.tkaBin ?? null;
        if (tkaMat !== null && customScores['tka-mat'] === undefined) {
          customScores['tka-mat'] = tkaMat;
        } else if (tkaMat === null && customScores['tka-mat'] !== undefined && customScores['tka-mat'] !== null) {
          tkaMat = customScores['tka-mat'];
        }
        if (tkaBin !== null && customScores['tka-bin'] === undefined) {
          customScores['tka-bin'] = tkaBin;
        } else if (tkaBin === null && customScores['tka-bin'] !== undefined && customScores['tka-bin'] !== null) {
          tkaBin = customScores['tka-bin'];
        }
        const hasId = typeof r.id === 'string' && r.id.trim() !== '';
        return {
          ...r,
          id: hasId ? r.id : `${r.classId || ''}__${r.studentId || ''}`,
          subjects: cleanSubjects,
          tkaMat,
          tkaBin,
          customScores,
        };
      });
  }
  let stsSettings = parsed.stsSettings;
  if (!stsSettings) {
    stsSettings = createDefaultStsSettings(getTodayIso());
    dirty = true;
  } else {
    const normLeft = stsSettings.logoLeft ? normalizeStoredMediaPath(stsSettings.logoLeft) : '';
    const normRight = stsSettings.logoRight ? normalizeStoredMediaPath(stsSettings.logoRight) : '';
    const normOrder = normalizeSemesterSubjectOrder(stsSettings.semesterSubjectOrder);
    const normPakClasses = normalizeSemesterPakClassIds(stsSettings.semesterPakClassIds);
    if (
      normLeft !== (stsSettings.logoLeft || '') ||
      normRight !== (stsSettings.logoRight || '') ||
      !Array.isArray(stsSettings.semesterSubjectOrder) ||
      normOrder.length !== stsSettings.semesterSubjectOrder.length ||
      !Array.isArray(stsSettings.semesterPakClassIds) ||
      normPakClasses.length !== stsSettings.semesterPakClassIds.length
    ) {
      dirty = true;
    }
    if (!stsSettings.kopLines) {
      const defaultKop = createDefaultKopLines();
      stsSettings = {
        ...stsSettings,
        schoolName:
          stsSettings.schoolName === 'SMA Negeri Nusantara Digital'
            ? defaultKop.line3.text
            : stsSettings.schoolName,
        schoolAddress:
          stsSettings.schoolAddress === 'Jl. Pendidikan Merdeka No. 108, Kecamatan Cendekia'
            ? defaultKop.line5.text
            : stsSettings.schoolAddress,
        city: stsSettings.city === 'Yogyakarta' ? 'Tulungagung' : stsSettings.city,
        logoLeft: normLeft,
        logoRight: normRight,
        kopLines: defaultKop,
        semesterSubjectOrder: normOrder,
        semesterPakClassIds: normPakClasses,
      };
      dirty = true;
    } else {
      stsSettings = {
        ...stsSettings,
        logoLeft: normLeft,
        logoRight: normRight,
        semesterSubjectOrder: normOrder,
        semesterPakClassIds: normPakClasses,
      };
    }
  }
  let subjectItems = parsed.subjectItems;
  if (!Array.isArray(subjectItems)) {
    subjectItems = createDefaultSubjectItems(parsed.subjects || []);
    dirty = true;
  }
  let loginSettings = parsed.loginSettings;
  if (!loginSettings) {
    loginSettings = createDefaultLoginSettings(
      stsSettings?.schoolName || 'SMP NEGERI 4 TULUNGAGUNG'
    );
    dirty = true;
  } else {
    const normLogo = loginSettings.logoUrl ? normalizeStoredMediaPath(loginSettings.logoUrl) : '';
    const normWebsiteLogo = loginSettings.websiteLogoUrl ? normalizeStoredMediaPath(loginSettings.websiteLogoUrl) : '';
    const normBg = loginSettings.backgroundUrl ? normalizeStoredMediaPath(loginSettings.backgroundUrl) : '';
    const normAppBg = loginSettings.appBackgroundUrl ? normalizeStoredMediaPath(loginSettings.appBackgroundUrl) : '';
    if (
      normLogo !== (loginSettings.logoUrl || '') ||
      normWebsiteLogo !== (loginSettings.websiteLogoUrl || '') ||
      normBg !== (loginSettings.backgroundUrl || '') ||
      normAppBg !== (loginSettings.appBackgroundUrl || '')
    ) {
      loginSettings = {
        ...loginSettings,
        logoUrl: normLogo,
        websiteLogoUrl: normWebsiteLogo,
        backgroundUrl: normBg,
        appBackgroundUrl: normAppBg,
      };
      dirty = true;
    }
  }

  let autoBackupSettings = parsed.autoBackupSettings;
  if (!autoBackupSettings) {
    autoBackupSettings = createDefaultAutoBackupSettings();
    dirty = true;
  } else {
    autoBackupSettings = normalizeAutoBackupSettings(autoBackupSettings);
  }

  let schedules = parsed.schedules;
  if (!Array.isArray(schedules)) {
    schedules = [];
    dirty = true;
  }
  let journals = parsed.journals;
  if (!Array.isArray(journals)) {
    journals = [];
    dirty = true;
  }
  let teachingModules = parsed.teachingModules;
  if (!Array.isArray(teachingModules)) {
    teachingModules = [];
    dirty = true;
  } else {
    teachingModules = teachingModules
      .filter((m): m is TeachingModuleItem => Boolean(m && typeof m === 'object' && m.id))
      .map((m) => {
        const rawMod = m as unknown as Record<string, unknown>;
        const titleVal = String(rawMod.title || '').trim() || String(rawMod.subject || '');
        const createdVal = String(rawMod.createdAt || rawMod.updatedAt || getTodayIso());
        if (titleVal !== rawMod.title || createdVal !== rawMod.createdAt) {
          dirty = true;
          return {
            ...m,
            title: titleVal,
            createdAt: createdVal,
          } as TeachingModuleItem;
        }
        return m;
      });
  }

  const adminOnlyMenus = new Set<string>(['users-admin', 'backup-restore', 'daftar-akun-aktif']);
  const rawUsers = Array.isArray(parsed.users) ? parsed.users : [];
  const normalizedUsers: UserAccount[] = rawUsers
    .filter((u): u is UserAccount => Boolean(u && typeof u === 'object' && String(u.id || '').trim() !== '' && String(u.username || '').trim() !== ''))
    .map((u) => {
      const role: UserAccount['role'] =
        u.role === 'admin' || u.role === 'guru' || u.role === 'sekretaris' || u.role === 'siswa'
          ? u.role
          : 'guru';
      if (role !== u.role) dirty = true;
      const lockLoginSelection =
        (role === 'siswa' || (role === 'sekretaris' && Boolean(u.classId))) && Boolean(u.lockLoginSelection);
      if (role === 'admin') {
        const cleanedAdmin: UserAccount = {
          id: String(u.id),
          username: String(u.username).trim(),
          password: String(u.password ?? ''),
          name: String(u.name || u.username).trim(),
          role: 'admin',
          lockLoginSelection: false,
        };
        if (u.allowedMenus !== undefined) dirty = true;
        return cleanedAdmin;
      }
      const nextMenus = Array.isArray(u.allowedMenus)
        ? ensureDashboardMenu(u.allowedMenus.filter((m) => !adminOnlyMenus.has(String(m))))
        : undefined;
      if (
        Array.isArray(u.allowedMenus) &&
        (!u.allowedMenus.includes('dashboard') || u.allowedMenus.some((m) => adminOnlyMenus.has(String(m))))
      ) {
        dirty = true;
      }
      return {
        ...u,
        id: String(u.id),
        username: String(u.username).trim(),
        password: String(u.password ?? ''),
        name: String(u.name || u.username).trim(),
        role,
        lockLoginSelection,
        ...(nextMenus ? { allowedMenus: nextMenus } : {}),
      };
    });

  const classesArr = Array.isArray(parsed.classes) ? parsed.classes : [];
  const studentsArr = Array.isArray(parsed.students) ? parsed.students : [];
  const absencesArr = Array.isArray(parsed.absences) ? parsed.absences : [];
  const materialsArr = (Array.isArray(parsed.materials) ? parsed.materials : []).map((m) => {
    if (!m) return m;
    const rawList = Array.isArray(m.classIds)
      ? m.classIds
      : String(m.classId || 'ALL')
          .split(',')
          .map((s) => s.trim())
          .filter(Boolean);
    const uniqueIds = Array.from(new Set(rawList));
    const normIds = uniqueIds.length === 0 || uniqueIds.includes('ALL') ? ['ALL'] : uniqueIds;
    const normClassId = normIds.includes('ALL') ? 'ALL' : normIds.join(',');
    const normCover = m.coverImage ? normalizeStoredMediaPath(m.coverImage) : '';
    const nextClassIdsMismatch =
      !Array.isArray(m.classIds) ||
      m.classIds.length !== normIds.length ||
      m.classIds.some((v, idx) => v !== normIds[idx]);
    if ((normCover && normCover !== m.coverImage) || m.classId !== normClassId || nextClassIdsMismatch) {
      dirty = true;
      return {
        ...m,
        classId: normClassId,
        classIds: normIds,
        ...(normCover ? { coverImage: normCover } : {}),
      };
    }
    return m;
  });
  const baseStats: AcademicYearStats = {
    classes: classesArr.length,
    students: studentsArr.length,
    homeroomTeachers: homeroomTeachers.length,
    absences: absencesArr.length,
    grades: grades.length,
    disciplineRecords: disciplineRecords.length,
    journals: journals.length,
    materials: materialsArr.length,
  };

  const inferredYear =
    (typeof parsed.activeAcademicYear === 'string' && parsed.activeAcademicYear.trim()) ||
    classesArr.find((c) => c.academicYear?.trim())?.academicYear?.trim() ||
    '2026/2027';
  const line7Upper = String(stsSettings?.kopLines?.line7?.text || '').toUpperCase();
  const inferredSemester: AcademicSemester =
    parsed.activeSemester === 'Genap' || parsed.activeSemester === 'Ganjil'
      ? parsed.activeSemester
      : line7Upper.includes('GENAP')
      ? 'Genap'
      : 'Ganjil';

  let academicYears: AcademicYearPeriod[] = Array.isArray(parsed.academicYears)
    ? parsed.academicYears
        .filter((item): item is AcademicYearPeriod => Boolean(item && typeof item.id === 'string' && typeof item.year === 'string'))
        .map((item) => ({
          id: String(item.id).trim(),
          year: String(item.year).trim() || inferredYear,
          semester: item.semester === 'Genap' ? 'Genap' : 'Ganjil',
          isActive: Boolean(item.isActive),
          description: typeof item.description === 'string' ? item.description : '',
          createdAt: item.createdAt || new Date().toISOString(),
          updatedAt: item.updatedAt || new Date().toISOString(),
          stats: item.stats,
        }))
    : [];

  if (academicYears.length === 0) {
    const nowIso = new Date().toISOString();
    academicYears = [
      {
        id: `tp-${inferredYear.replace(/[^0-9A-Za-z]/g, '')}-${inferredSemester.toLowerCase()}`,
        year: inferredYear,
        semester: inferredSemester,
        isActive: true,
        description: 'Tahun Pelajaran aktif bawaan sistem',
        createdAt: nowIso,
        updatedAt: nowIso,
        stats: baseStats,
      },
    ];
    dirty = true;
  }

  let activeIdx = academicYears.findIndex((p) =>
    parsed.activeAcademicYearId ? p.id === parsed.activeAcademicYearId : p.isActive
  );
  if (activeIdx === -1) {
    activeIdx = academicYears.findIndex((p) => p.isActive);
  }
  if (activeIdx === -1) {
    activeIdx = 0;
  }
  academicYears = academicYears.map((p, idx) => {
    const shouldBeActive = idx === activeIdx;
    if (p.isActive !== shouldBeActive) dirty = true;
    return {
      ...p,
      isActive: shouldBeActive,
      stats: shouldBeActive ? baseStats : p.stats,
    };
  });
  const activePeriod = academicYears[activeIdx];
  if (
    parsed.activeAcademicYearId !== activePeriod.id ||
    parsed.activeAcademicYear !== activePeriod.year ||
    parsed.activeSemester !== activePeriod.semester
  ) {
    dirty = true;
  }

  return {
    dirty,
    state: {
      users: normalizedUsers,
      homeroomTeachers,
      classes: Array.isArray(parsed.classes) ? parsed.classes : [],
      students: Array.isArray(parsed.students) ? parsed.students : [],
      absences: Array.isArray(parsed.absences) ? parsed.absences : [],
      fullAttendance: Array.isArray(parsed.fullAttendance) ? parsed.fullAttendance : [],
      truancies: Array.isArray(parsed.truancies) ? parsed.truancies : [],
      grades,
      katrolConfigs: Array.isArray(parsed.katrolConfigs) ? parsed.katrolConfigs : [],
      materials: materialsArr,
      curhat: Array.isArray(parsed.curhat) ? parsed.curhat : [],
      violationRules,
      disciplineRecords,
      stsScores,
      stsAttendance,
      semesterScores,
      tkaScores,
      tkaCustomSubjects,
      stsSettings,
      loginSettings,
      autoBackupSettings,
      subjectItems,
      subjects: Array.isArray(parsed.subjects) ? parsed.subjects : syncSubjectsList(subjectItems),
      schedules,
      journals,
      teachingModules,
      academicYears,
      activeAcademicYearId: activePeriod.id,
      activeAcademicYear: activePeriod.year,
      activeSemester: activePeriod.semester,
    },
  };
}

function readShardJson<T>(filePath: string): Partial<T> | null {
  if (!fs.existsSync(filePath)) return null;
  try {
    return JSON.parse(fs.readFileSync(filePath, 'utf-8')) as Partial<T>;
  } catch {
    return null;
  }
}

function extractShardPayload(state: SchoolState, shard: DbShard): unknown {
  switch (shard) {
    case 'master':
      return {
        users: state.users,
        homeroomTeachers: state.homeroomTeachers,
        classes: state.classes,
        students: state.students,
        subjectItems: state.subjectItems,
        subjects: state.subjects,
      };
    case 'attendance':
      return {
        absences: state.absences,
        fullAttendance: state.fullAttendance,
        truancies: state.truancies || [],
      };
    case 'grades':
      return {
        grades: state.grades,
        katrolConfigs: state.katrolConfigs,
      };
    case 'learning':
      return {
        materials: state.materials,
        curhat: state.curhat,
        violationRules: state.violationRules,
        disciplineRecords: state.disciplineRecords,
        schedules: state.schedules,
        journals: state.journals,
        teachingModules: state.teachingModules,
      };
    case 'sts':
      return {
        stsScores: state.stsScores,
        stsAttendance: state.stsAttendance,
        semesterScores: state.semesterScores || [],
        tkaScores: state.tkaScores || [],
        tkaCustomSubjects: state.tkaCustomSubjects || createDefaultTkaCustomSubjects(),
      };
    case 'settings':
      return {
        stsSettings: state.stsSettings,
        loginSettings: state.loginSettings,
        autoBackupSettings: state.autoBackupSettings,
        academicYears: state.academicYears,
        activeAcademicYearId: state.activeAcademicYearId,
        activeAcademicYear: state.activeAcademicYear,
        activeSemester: state.activeSemester,
      };
  }
}

function sanitizeAcademicYearId(id: string): string {
  const clean = id.replace(/[^A-Za-z0-9._-]/g, '_');
  return clean || 'tp-default';
}

function computeAcademicYearStats(state: SchoolState): AcademicYearStats {
  return {
    classes: (state.classes || []).length,
    students: (state.students || []).length,
    homeroomTeachers: (state.homeroomTeachers || []).length,
    absences: (state.absences || []).length,
    grades: (state.grades || []).length,
    disciplineRecords: (state.disciplineRecords || []).length,
    journals: (state.journals || []).length,
    materials: (state.materials || []).length,
  };
}

function buildSnapshotPayloadFromState(state: SchoolState): SchoolState {
  const { academicYears: _ay, activeAcademicYearId: _ayId, activeAcademicYear: _ayName, activeSemester: _sem, ...rest } = state;
  return JSON.parse(JSON.stringify(rest)) as SchoolState;
}

function writePeriodSnapshot(periodId: string, state: SchoolState): void {
  const safeId = sanitizeAcademicYearId(periodId);
  if (!fs.existsSync(ACADEMIC_YEARS_DIR)) {
    fs.mkdirSync(ACADEMIC_YEARS_DIR, { recursive: true });
  }
  const payload = JSON.stringify(buildSnapshotPayloadFromState(state));
  fs.writeFileSync(path.join(ACADEMIC_YEARS_DIR, `${safeId}.json`), payload, 'utf-8');
}

function readPeriodSnapshot(periodId: string): Partial<SchoolState> | null {
  const safeId = sanitizeAcademicYearId(periodId);
  const filePath = path.join(ACADEMIC_YEARS_DIR, `${safeId}.json`);
  if (!fs.existsSync(filePath)) return null;
  try {
    return JSON.parse(fs.readFileSync(filePath, 'utf-8')) as Partial<SchoolState>;
  } catch {
    return null;
  }
}

function deletePeriodSnapshot(periodId: string): void {
  const safeId = sanitizeAcademicYearId(periodId);
  const filePath = path.join(ACADEMIC_YEARS_DIR, `${safeId}.json`);
  try {
    if (fs.existsSync(filePath)) fs.unlinkSync(filePath);
  } catch {}
}

function syncStsSettingsWithPeriod(
  stsSettings: StsReportSettings,
  year: string,
  semester: AcademicSemester
): StsReportSettings {
  const normalized = {
    ...stsSettings,
    kopLines: stsSettings.kopLines ? { ...stsSettings.kopLines } : createDefaultKopLines(),
  };
  const formattedYear = year.includes('/')
    ? year.replace(/\s*\/\s*/, ' / ')
    : year;
  if (normalized.kopLines) {
    const line7Text = String(normalized.kopLines.line7?.text || '');
    const semUpper = semester === 'Genap' ? 'GENAP' : 'GANJIL';
    if (!line7Text.trim() || /\b(GANJIL|GENAP)\b/i.test(line7Text)) {
      normalized.kopLines.line7 = {
        ...normalized.kopLines.line7,
        text: line7Text.trim()
          ? line7Text.replace(/\b(GANJIL|GENAP)\b/gi, semUpper)
          : `LAPORAN PENILAIAN TENGAH SEMESTER ${semUpper}`,
      };
    }
    const line8Text = String(normalized.kopLines.line8?.text || '');
    if (!line8Text.trim() || /^TAHUN\s+(PELAJARAN|AJARAN)/i.test(line8Text.trim())) {
      normalized.kopLines.line8 = {
        ...normalized.kopLines.line8,
        text: `TAHUN PELAJARAN ${formattedYear}`,
      };
    }
  }
  return normalized;
}

function buildInitialStateForNewPeriod(
  sourceState: SchoolState,
  targetYear: string,
  targetSemester: AcademicSemester,
  initMode: AcademicYearInitMode
): SchoolState {
  const cloned = JSON.parse(JSON.stringify(sourceState)) as SchoolState;
  const syncedStsSettings = syncStsSettingsWithPeriod(cloned.stsSettings, targetYear, targetSemester);
  const staffUsers = (cloned.users || []).filter((u) => u.role !== 'siswa');

  if (initMode === 'copy-all') {
    return {
      ...cloned,
      stsSettings: syncedStsSettings,
    };
  }

  if (initMode === 'copy-master') {
    return {
      ...cloned,
      classes: (cloned.classes || []).map((c) => ({
        ...c,
        academicYear: targetYear,
      })),
      absences: [],
      fullAttendance: [],
      truancies: [],
      grades: [],
      katrolConfigs: [],
      curhat: [],
      disciplineRecords: [],
      stsScores: [],
      stsAttendance: [],
      semesterScores: [],
      tkaScores: [],
      journals: [],
      stsSettings: syncedStsSettings,
    };
  }

  // initMode === 'empty'
  return {
    users: staffUsers,
    homeroomTeachers: [],
    classes: [],
    students: [],
    absences: [],
    fullAttendance: [],
    truancies: [],
    grades: [],
    katrolConfigs: [],
    materials: [],
    curhat: [],
    violationRules: cloned.violationRules || [],
    disciplineRecords: [],
    stsScores: [],
    stsAttendance: [],
    semesterScores: [],
    tkaScores: [],
    stsSettings: syncedStsSettings,
    loginSettings: cloned.loginSettings,
    autoBackupSettings: cloned.autoBackupSettings,
    subjectItems: cloned.subjectItems || [],
    schedules: [],
    journals: [],
    teachingModules: [],
    subjects: cloned.subjects || [],
  };
}

function activateAcademicPeriod(currentState: SchoolState, targetId: string): SchoolState {
  const periods = currentState.academicYears || [];
  const targetPeriod = periods.find((p) => p.id === targetId);
  if (!targetPeriod) {
    throw new Error('Periode tahun pelajaran tidak ditemukan.');
  }
  const currentActiveId = currentState.activeAcademicYearId;
  if (currentActiveId && currentActiveId !== targetId) {
    writePeriodSnapshot(currentActiveId, currentState);
  }

  const snapshot = readPeriodSnapshot(targetId);
  const staffUsers = (currentState.users || []).filter((u) => u.role !== 'siswa');
  let mergedBase: Partial<SchoolState>;

  if (snapshot) {
    const snapStudentUsers = (snapshot.users || []).filter((u) => u.role === 'siswa');
    mergedBase = {
      ...snapshot,
      users: [...staffUsers, ...snapStudentUsers],
      loginSettings: currentState.loginSettings,
      autoBackupSettings: currentState.autoBackupSettings,
    };
  } else {
    mergedBase = buildInitialStateForNewPeriod(
      currentState,
      targetPeriod.year,
      targetPeriod.semester,
      'copy-master'
    );
  }

  const nowIso = new Date().toISOString();
  const updatedPeriods = periods.map((p) => ({
    ...p,
    isActive: p.id === targetId,
    updatedAt: p.id === targetId || p.id === currentActiveId ? nowIso : p.updatedAt,
    stats:
      p.id === currentActiveId && currentActiveId !== targetId
        ? computeAcademicYearStats(currentState)
        : p.stats,
  }));

  const { state: normalized } = normalizeSchoolState({
    ...mergedBase,
    stsSettings: syncStsSettingsWithPeriod(
      (mergedBase.stsSettings || currentState.stsSettings) as StsReportSettings,
      targetPeriod.year,
      targetPeriod.semester
    ),
    academicYears: updatedPeriods,
    activeAcademicYearId: targetPeriod.id,
    activeAcademicYear: targetPeriod.year,
    activeSemester: targetPeriod.semester,
  });

  writeDb(normalized, ALL_SHARDS);
  return normalized;
}

function readDb(): SchoolState {
  const currentSig = getShardsSignature();
  if (cachedState && cachedShardsSig && currentSig === cachedShardsSig) {
    return cachedState;
  }
  if (!fs.existsSync(DATA_DIR)) {
    fs.mkdirSync(DATA_DIR, { recursive: true });
  }

  const hasAllShards = ALL_SHARDS.every((s) => fs.existsSync(SHARD_FILES[s]));
  if (hasAllShards) {
    const merged: Partial<SchoolState> = {};
    for (const shard of ALL_SHARDS) {
      const part = readShardJson<SchoolState>(SHARD_FILES[shard]);
      if (part) {
        Object.assign(merged, part);
      }
    }
    const { state, dirty } = normalizeSchoolState(merged);
    cachedState = state;
    cachedShardsSig = getShardsSignature();
    if (dirty) {
      writeDb(state, ALL_SHARDS);
    } else if (state.activeAcademicYearId) {
      const snapFile = path.join(
        ACADEMIC_YEARS_DIR,
        `${sanitizeAcademicYearId(state.activeAcademicYearId)}.json`
      );
      if (!fs.existsSync(snapFile)) {
        writePeriodSnapshot(state.activeAcademicYearId, state);
      }
    }
    return cachedState;
  }

  if (fs.existsSync(LEGACY_DB_PATH)) {
    const raw = fs.readFileSync(LEGACY_DB_PATH, 'utf-8');
    const parsed = JSON.parse(raw) as Partial<SchoolState>;
    const { state } = normalizeSchoolState(parsed);
    cachedState = state;
    writeDb(state, ALL_SHARDS);
    return cachedState;
  }

  const seed = createInitialSeed();
  const { state: normalizedSeed } = normalizeSchoolState(seed);
  cachedState = normalizedSeed;
  writeDb(normalizedSeed, ALL_SHARDS);
  return cachedState;
}

function writeDb(state: SchoolState, shards: DbShard[] = ALL_SHARDS): void {
  if (state.activeAcademicYearId && Array.isArray(state.academicYears)) {
    const nowIso = new Date().toISOString();
    const stats = computeAcademicYearStats(state);
    state.academicYears = state.academicYears.map((p) =>
      p.id === state.activeAcademicYearId
        ? { ...p, isActive: true, updatedAt: nowIso, stats }
        : { ...p, isActive: false }
    );
  }
  cachedState = state;
  if (!fs.existsSync(DATA_DIR)) {
    fs.mkdirSync(DATA_DIR, { recursive: true });
  }
  const shardsToWrite = shards.includes('settings') ? shards : [...shards, 'settings' as DbShard];
  for (const shard of shardsToWrite) {
    // Compact JSON saves ~40% memory & disk I/O compared to pretty-printed JSON
    const payload = JSON.stringify(extractShardPayload(state, shard));
    fs.writeFileSync(SHARD_FILES[shard], payload, 'utf-8');
  }
  if (state.activeAcademicYearId) {
    writePeriodSnapshot(state.activeAcademicYearId, state);
  }
  cachedShardsSig = getShardsSignature();
}

function uid(prefix: string): string {
  return `${prefix}-${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 6)}`;
}

function getActorName(req: express.Request): string {
  const raw = req.headers['x-actor-name'];
  const val = Array.isArray(raw) ? raw[0] : raw;
  return String(val || '').trim() || 'Admin / Staf';
}

function isStudentActor(req: express.Request): boolean {
  const raw = req.headers['x-actor-role'];
  const val = Array.isArray(raw) ? raw[0] : raw;
  return String(val || '').trim().toLowerCase() === 'siswa';
}

function readTrash(): DeletedArchiveItem[] {
  if (!fs.existsSync(TRASH_PATH)) return [];
  try {
    const parsed = JSON.parse(fs.readFileSync(TRASH_PATH, 'utf-8')) as { items?: DeletedArchiveItem[] };
    return Array.isArray(parsed?.items) ? parsed.items : [];
  } catch {
    return [];
  }
}

function writeTrash(items: DeletedArchiveItem[]): void {
  if (!fs.existsSync(DATA_DIR)) {
    fs.mkdirSync(DATA_DIR, { recursive: true });
  }
  const trimmed = items.slice(0, MAX_TRASH_ITEMS);
  const payload = JSON.stringify({ items: trimmed });
  fs.writeFileSync(TRASH_PATH, payload, 'utf-8');
}

function archiveDeletedItem(input: Omit<DeletedArchiveItem, 'id' | 'deletedAt'>): void {
  const items = readTrash();
  items.unshift({
    ...input,
    id: uid('arc'),
    deletedAt: new Date().toISOString(),
  });
  writeTrash(items);
}

function upsertById<T extends { id: string }>(existing: T[], incoming: T[], prepend = false): T[] {
  if (!Array.isArray(incoming) || incoming.length === 0) return existing;
  const map = new Map<string, T>();
  for (const row of existing) {
    if (row?.id) map.set(row.id, row);
  }
  const result = [...existing];
  for (const inc of incoming) {
    if (!inc?.id) continue;
    const idx = result.findIndex((r) => r.id === inc.id);
    if (idx >= 0) {
      result[idx] = inc;
    } else if (prepend) {
      result.unshift(inc);
    } else {
      result.push(inc);
    }
  }
  return result;
}

function restoreArchivePayload(
  state: SchoolState,
  item: DeletedArchiveItem
): { shards: DbShard[]; restoredTitle: string } {
  const p = (item.payload || {}) as Record<string, unknown>;
  const shards = new Set<DbShard>();

  switch (item.entityType) {
    case 'homeroom_teacher': {
      const teacher = p.teacher as HomeroomTeacher | undefined;
      if (teacher?.id) {
        state.homeroomTeachers = upsertById(state.homeroomTeachers, [teacher]);
        if (teacher.classId) {
          const cls = state.classes.find((c) => c.id === teacher.classId);
          if (cls && !cls.homeroomTeacher) {
            cls.homeroomTeacher = teacher.name;
          }
        }
        shards.add('master');
      }
      break;
    }
    case 'homeroom_teachers_bulk': {
      const teachers = (Array.isArray(p.teachers) ? p.teachers : []) as HomeroomTeacher[];
      const links = (Array.isArray(p.classTeacherLinks) ? p.classTeacherLinks : []) as Array<{
        classId: string;
        homeroomTeacher: string;
      }>;
      state.homeroomTeachers = upsertById(state.homeroomTeachers, teachers);
      for (const link of links) {
        const cls = state.classes.find((c) => c.id === link.classId);
        if (cls && !cls.homeroomTeacher && link.homeroomTeacher) {
          cls.homeroomTeacher = link.homeroomTeacher;
        }
      }
      shards.add('master');
      break;
    }
    case 'class': {
      const classroom = p.classroom as ClassRoom | undefined;
      if (classroom?.id) {
        state.classes = upsertById(state.classes, [classroom]);
        shards.add('master');
      }
      const students = (Array.isArray(p.students) ? p.students : []) as Student[];
      if (students.length) {
        state.students = upsertById(state.students, students);
        shards.add('master');
      }
      const teacherIds = (Array.isArray(p.homeroomTeacherIds) ? p.homeroomTeacherIds : []) as string[];
      if (classroom?.id && teacherIds.length) {
        state.homeroomTeachers = state.homeroomTeachers.map((t) =>
          teacherIds.includes(t.id) && !t.classId ? { ...t, classId: classroom.id } : t
        );
        shards.add('master');
      }
      const userLinks = (Array.isArray(p.userLinks) ? p.userLinks : []) as Array<{
        id: string;
        classId?: string;
        studentId?: string;
      }>;
      if (userLinks.length) {
        state.users = state.users.map((u) => {
          const link = userLinks.find((l) => l.id === u.id);
          if (!link) return u;
          return {
            ...u,
            classId: u.classId || link.classId,
            studentId: u.studentId || link.studentId,
          };
        });
        shards.add('master');
      }
      const absences = (Array.isArray(p.absences) ? p.absences : []) as AbsenceRecord[];
      const fullAtt = (Array.isArray(p.fullAttendance) ? p.fullAttendance : []) as FullAttendanceRecord[];
      const truancies = (Array.isArray(p.truancies) ? p.truancies : []) as TruancyRecord[];
      if (absences.length || fullAtt.length || truancies.length) {
        state.absences = upsertById(state.absences, absences, true);
        state.fullAttendance = upsertById(state.fullAttendance, fullAtt, true);
        state.truancies = upsertById(state.truancies || [], truancies, true);
        shards.add('attendance');
      }
      const grades = (Array.isArray(p.grades) ? p.grades : []) as GradeRecord[];
      const katrol = (Array.isArray(p.katrolConfigs) ? p.katrolConfigs : []) as KatrolConfig[];
      if (grades.length || katrol.length) {
        state.grades = upsertById(state.grades, grades);
        state.katrolConfigs = upsertById(state.katrolConfigs, katrol);
        shards.add('grades');
      }
      const disc = (Array.isArray(p.disciplineRecords) ? p.disciplineRecords : []) as DisciplineRecord[];
      if (disc.length) {
        state.disciplineRecords = upsertById(state.disciplineRecords, disc, true);
        shards.add('learning');
      }
      const stsScores = (Array.isArray(p.stsScores) ? p.stsScores : []) as StsScoreRecord[];
      const stsAtt = (Array.isArray(p.stsAttendance) ? p.stsAttendance : []) as StsAttendanceRecord[];
      const semesterScores = (Array.isArray(p.semesterScores) ? p.semesterScores : []) as SemesterScoreRecord[];
      const tkaScores = (Array.isArray(p.tkaScores) ? p.tkaScores : []) as TkaScoreRecord[];
      if (stsScores.length || stsAtt.length || semesterScores.length || tkaScores.length) {
        state.stsScores = upsertById(state.stsScores, stsScores);
        state.stsAttendance = upsertById(state.stsAttendance, stsAtt);
        state.semesterScores = upsertById(state.semesterScores || [], semesterScores);
        state.tkaScores = upsertById(state.tkaScores || [], tkaScores);
        shards.add('sts');
      }
      break;
    }
    case 'classes_bulk': {
      const classes = (Array.isArray(p.classes) ? p.classes : []) as ClassRoom[];
      const students = (Array.isArray(p.students) ? p.students : []) as Student[];
      const teacherLinks = (Array.isArray(p.homeroomTeacherLinks) ? p.homeroomTeacherLinks : []) as Array<{
        id: string;
        classId: string;
      }>;
      const userLinks = (Array.isArray(p.userLinks) ? p.userLinks : []) as Array<{
        id: string;
        classId?: string;
        studentId?: string;
      }>;
      state.classes = upsertById(state.classes, classes);
      state.students = upsertById(state.students, students);
      if (teacherLinks.length) {
        state.homeroomTeachers = state.homeroomTeachers.map((t) => {
          const link = teacherLinks.find((l) => l.id === t.id);
          return link && !t.classId ? { ...t, classId: link.classId } : t;
        });
      }
      if (userLinks.length) {
        state.users = state.users.map((u) => {
          const link = userLinks.find((l) => l.id === u.id);
          return link ? { ...u, classId: u.classId || link.classId, studentId: u.studentId || link.studentId } : u;
        });
      }
      shards.add('master');
      const absences = (Array.isArray(p.absences) ? p.absences : []) as AbsenceRecord[];
      const fullAtt = (Array.isArray(p.fullAttendance) ? p.fullAttendance : []) as FullAttendanceRecord[];
      const truancies = (Array.isArray(p.truancies) ? p.truancies : []) as TruancyRecord[];
      if (absences.length || fullAtt.length || truancies.length) {
        state.absences = upsertById(state.absences, absences, true);
        state.fullAttendance = upsertById(state.fullAttendance, fullAtt, true);
        state.truancies = upsertById(state.truancies || [], truancies, true);
        shards.add('attendance');
      }
      const grades = (Array.isArray(p.grades) ? p.grades : []) as GradeRecord[];
      const katrol = (Array.isArray(p.katrolConfigs) ? p.katrolConfigs : []) as KatrolConfig[];
      if (grades.length || katrol.length) {
        state.grades = upsertById(state.grades, grades);
        state.katrolConfigs = upsertById(state.katrolConfigs, katrol);
        shards.add('grades');
      }
      const disc = (Array.isArray(p.disciplineRecords) ? p.disciplineRecords : []) as DisciplineRecord[];
      if (disc.length) {
        state.disciplineRecords = upsertById(state.disciplineRecords, disc, true);
        shards.add('learning');
      }
      const stsScores = (Array.isArray(p.stsScores) ? p.stsScores : []) as StsScoreRecord[];
      const stsAtt = (Array.isArray(p.stsAttendance) ? p.stsAttendance : []) as StsAttendanceRecord[];
      const semesterScores = (Array.isArray(p.semesterScores) ? p.semesterScores : []) as SemesterScoreRecord[];
      const tkaScores = (Array.isArray(p.tkaScores) ? p.tkaScores : []) as TkaScoreRecord[];
      if (stsScores.length || stsAtt.length || semesterScores.length || tkaScores.length) {
        state.stsScores = upsertById(state.stsScores, stsScores);
        state.stsAttendance = upsertById(state.stsAttendance, stsAtt);
        state.semesterScores = upsertById(state.semesterScores || [], semesterScores);
        state.tkaScores = upsertById(state.tkaScores || [], tkaScores);
        shards.add('sts');
      }
      break;
    }
    case 'student': {
      const student = p.student as Student | undefined;
      if (student?.id) {
        state.students = upsertById(state.students, [student]);
        shards.add('master');
      }
      const userLinks = (Array.isArray(p.userLinks) ? p.userLinks : []) as Array<{ id: string; studentId?: string }>;
      if (userLinks.length) {
        state.users = state.users.map((u) => {
          const link = userLinks.find((l) => l.id === u.id);
          return link ? { ...u, studentId: u.studentId || link.studentId } : u;
        });
        shards.add('master');
      }
      const absences = (Array.isArray(p.absences) ? p.absences : []) as AbsenceRecord[];
      const truancies = (Array.isArray(p.truancies) ? p.truancies : []) as TruancyRecord[];
      if (absences.length || truancies.length) {
        state.absences = upsertById(state.absences, absences, true);
        state.truancies = upsertById(state.truancies || [], truancies, true);
        shards.add('attendance');
      }
      const grades = (Array.isArray(p.grades) ? p.grades : []) as GradeRecord[];
      if (grades.length) {
        state.grades = upsertById(state.grades, grades);
        shards.add('grades');
      }
      const disc = (Array.isArray(p.disciplineRecords) ? p.disciplineRecords : []) as DisciplineRecord[];
      if (disc.length) {
        state.disciplineRecords = upsertById(state.disciplineRecords, disc, true);
        shards.add('learning');
      }
      const stsScores = (Array.isArray(p.stsScores) ? p.stsScores : []) as StsScoreRecord[];
      const stsAtt = (Array.isArray(p.stsAttendance) ? p.stsAttendance : []) as StsAttendanceRecord[];
      const semesterScores = (Array.isArray(p.semesterScores) ? p.semesterScores : []) as SemesterScoreRecord[];
      const tkaScores = (Array.isArray(p.tkaScores) ? p.tkaScores : []) as TkaScoreRecord[];
      if (stsScores.length || stsAtt.length || semesterScores.length || tkaScores.length) {
        state.stsScores = upsertById(state.stsScores, stsScores);
        state.stsAttendance = upsertById(state.stsAttendance, stsAtt);
        state.semesterScores = upsertById(state.semesterScores || [], semesterScores);
        state.tkaScores = upsertById(state.tkaScores || [], tkaScores);
        shards.add('sts');
      }
      break;
    }
    case 'students_bulk': {
      const students = (Array.isArray(p.students) ? p.students : []) as Student[];
      const userLinks = (Array.isArray(p.userLinks) ? p.userLinks : []) as Array<{ id: string; studentId?: string }>;
      state.students = upsertById(state.students, students);
      if (userLinks.length) {
        state.users = state.users.map((u) => {
          const link = userLinks.find((l) => l.id === u.id);
          return link ? { ...u, studentId: u.studentId || link.studentId } : u;
        });
      }
      shards.add('master');
      const absences = (Array.isArray(p.absences) ? p.absences : []) as AbsenceRecord[];
      const truancies = (Array.isArray(p.truancies) ? p.truancies : []) as TruancyRecord[];
      if (absences.length || truancies.length) {
        state.absences = upsertById(state.absences, absences, true);
        state.truancies = upsertById(state.truancies || [], truancies, true);
        shards.add('attendance');
      }
      const grades = (Array.isArray(p.grades) ? p.grades : []) as GradeRecord[];
      if (grades.length) {
        state.grades = upsertById(state.grades, grades);
        shards.add('grades');
      }
      const disc = (Array.isArray(p.disciplineRecords) ? p.disciplineRecords : []) as DisciplineRecord[];
      if (disc.length) {
        state.disciplineRecords = upsertById(state.disciplineRecords, disc, true);
        shards.add('learning');
      }
      const stsScores = (Array.isArray(p.stsScores) ? p.stsScores : []) as StsScoreRecord[];
      const stsAtt = (Array.isArray(p.stsAttendance) ? p.stsAttendance : []) as StsAttendanceRecord[];
      const semesterScores = (Array.isArray(p.semesterScores) ? p.semesterScores : []) as SemesterScoreRecord[];
      const tkaScores = (Array.isArray(p.tkaScores) ? p.tkaScores : []) as TkaScoreRecord[];
      if (stsScores.length || stsAtt.length || semesterScores.length || tkaScores.length) {
        state.stsScores = upsertById(state.stsScores, stsScores);
        state.stsAttendance = upsertById(state.stsAttendance, stsAtt);
        state.semesterScores = upsertById(state.semesterScores || [], semesterScores);
        state.tkaScores = upsertById(state.tkaScores || [], tkaScores);
        shards.add('sts');
      }
      break;
    }
    case 'user': {
      const u = p.user as UserAccount | undefined;
      if (u?.id) {
        const dup = state.users.find(
          (ex) => ex.id !== u.id && ex.username.trim().toLowerCase() === u.username.trim().toLowerCase()
        );
        if (dup) {
          throw new Error(`Username "${u.username}" sudah digunakan oleh akun lain.`);
        }
        state.users = upsertById(state.users, [u]);
        shards.add('master');
      }
      break;
    }
    case 'absence': {
      const absence = p.absence as AbsenceRecord | undefined;
      if (absence?.id) {
        state.absences = upsertById(state.absences, [absence], true);
        shards.add('attendance');
      }
      break;
    }
    case 'absences_bulk': {
      const absences = (Array.isArray(p.absences) ? p.absences : []) as AbsenceRecord[];
      if (absences.length) {
        state.absences = upsertById(state.absences, absences, true);
        shards.add('attendance');
      }
      break;
    }
    case 'full_attendance': {
      const rec = p.fullAttendance as FullAttendanceRecord | undefined;
      if (rec?.id) {
        state.fullAttendance = upsertById(state.fullAttendance, [rec], true);
        shards.add('attendance');
      }
      break;
    }
    case 'full_attendance_bulk': {
      const list = (Array.isArray(p.fullAttendanceList) ? p.fullAttendanceList : []) as FullAttendanceRecord[];
      if (list.length) {
        state.fullAttendance = upsertById(state.fullAttendance, list, true);
        shards.add('attendance');
      }
      break;
    }
    case 'truancy': {
      const rec = p.truancy as TruancyRecord | undefined;
      if (rec?.id) {
        state.truancies = upsertById(state.truancies || [], [rec], true);
        shards.add('attendance');
      }
      break;
    }
    case 'truancies_bulk': {
      const list = (Array.isArray(p.truancies) ? p.truancies : []) as TruancyRecord[];
      if (list.length) {
        state.truancies = upsertById(state.truancies || [], list, true);
        shards.add('attendance');
      }
      break;
    }
    case 'material': {
      const mat = p.material as MaterialItem | undefined;
      if (mat?.id) {
        state.materials = upsertById(state.materials, [mat], true);
        shards.add('learning');
      }
      break;
    }
    case 'curhat': {
      const entry = p.curhat as CurhatEntry | undefined;
      if (entry?.id) {
        state.curhat = upsertById(state.curhat, [entry], true);
        shards.add('learning');
      }
      break;
    }
    case 'violation_rule': {
      const rule = p.rule as ViolationRule | undefined;
      if (rule?.id) {
        state.violationRules = upsertById(state.violationRules, [rule]);
        shards.add('learning');
      }
      break;
    }
    case 'violation_rules_bulk': {
      const rules = (Array.isArray(p.rules) ? p.rules : []) as ViolationRule[];
      if (rules.length) {
        state.violationRules = upsertById(state.violationRules, rules);
        shards.add('learning');
      }
      break;
    }
    case 'discipline_record': {
      const rec = p.record as DisciplineRecord | undefined;
      if (rec?.id) {
        const sanitized = {
          ...rec,
          followUpAttachments: sanitizeDisciplineAttachments(rec.followUpAttachments),
        };
        state.disciplineRecords = upsertById(state.disciplineRecords, [sanitized], true);
        shards.add('learning');
      }
      break;
    }
    case 'discipline_records_bulk': {
      const records = (Array.isArray(p.records) ? p.records : []) as DisciplineRecord[];
      if (records.length) {
        const sanitizedRecords = records.map((r) => ({
          ...r,
          followUpAttachments: sanitizeDisciplineAttachments(r?.followUpAttachments),
        }));
        state.disciplineRecords = upsertById(state.disciplineRecords, sanitizedRecords, true);
        shards.add('learning');
      }
      break;
    }
    case 'subject': {
      const sub = p.subjectItem as SubjectItem | undefined;
      if (sub?.id) {
        state.subjectItems = upsertById(state.subjectItems, [sub]);
        state.subjects = syncSubjectsList(state.subjectItems);
        shards.add('master');
      }
      break;
    }
    case 'schedule': {
      const sch = p.schedule as ScheduleItem | undefined;
      if (sch?.id) {
        state.schedules = upsertById(state.schedules, [sch], true);
        shards.add('learning');
      }
      break;
    }
    case 'schedules_bulk': {
      const schedules = (Array.isArray(p.schedules) ? p.schedules : []) as ScheduleItem[];
      if (schedules.length) {
        state.schedules = upsertById(state.schedules, schedules, true);
        shards.add('learning');
      }
      break;
    }
    case 'journal': {
      const jrn = p.journal as TeachingJournalItem | undefined;
      if (jrn?.id) {
        state.journals = upsertById(state.journals, [jrn], true);
        shards.add('learning');
      }
      break;
    }
    case 'teaching_module': {
      const mod = p.teachingModule as TeachingModuleItem | undefined;
      if (mod?.id) {
        state.teachingModules = upsertById(state.teachingModules, [mod], true);
        shards.add('learning');
      }
      break;
    }
    case 'tka_scores_bulk': {
      const tkaScores = (Array.isArray(p.tkaScores) ? p.tkaScores : []) as TkaScoreRecord[];
      if (tkaScores.length) {
        state.tkaScores = upsertById(state.tkaScores || [], tkaScores);
        shards.add('sts');
      }
      break;
    }
    case 'semester_scores_bulk': {
      const semesterScores = (Array.isArray(p.semesterScores) ? p.semesterScores : []) as SemesterScoreRecord[];
      if (semesterScores.length) {
        state.semesterScores = upsertById(state.semesterScores || [], semesterScores);
        shards.add('sts');
      }
      break;
    }
    case 'sts_scores_bulk': {
      const stsScores = (Array.isArray(p.stsScores) ? p.stsScores : []) as StsScoreRecord[];
      if (stsScores.length) {
        state.stsScores = upsertById(state.stsScores || [], stsScores);
        shards.add('sts');
      }
      break;
    }
  }

  return {
    shards: shards.size > 0 ? Array.from(shards) : ['master'],
    restoredTitle: item.title,
  };
}

const HOLIDAY_CACHE = new Map<number, { expiresAt: number; payload: HolidayApiResponse }>();
const HOLIDAY_CACHE_TTL_MS = 6 * 60 * 60 * 1000;

function unescapeIcsText(raw: string): string {
  return raw
    .replace(/\\n/gi, '\n')
    .replace(/\\,/g, ',')
    .replace(/\\;/g, ';')
    .replace(/\\\\/g, '\\')
    .trim();
}

function parseGoogleIndonesiaHolidaysIcs(icsText: string, year: number): CalendarHoliday[] {
  const unfolded = icsText.replace(/\r?\n[ \t]/g, '');
  const lines = unfolded.split(/\r?\n/);
  const byDate = new Map<string, { names: string[]; category: 'Libur Nasional' | 'Cuti Bersama' }>();

  let inEvent = false;
  let dtStart = '';
  let summary = '';
  let description = '';

  const flushEvent = () => {
    if (!dtStart || !summary) return;
    const match = dtStart.match(/^(\d{4})(\d{2})(\d{2})/);
    if (!match) return;
    const evYear = Number(match[1]);
    if (evYear !== year) return;

    const descLower = description.toLowerCase();
    // Only include official national holidays & cuti bersama (exclude non-holiday observances like 'Perayaan')
    if (!descLower.includes('hari libur nasional') && !descLower.includes('cuti bersama')) {
      return;
    }

    const isoDate = `${match[1]}-${match[2]}-${match[3]}`;
    const cleanName = summary.trim();
    const isCutiBersama =
      cleanName.toLowerCase().includes('cuti bersama') || descLower.includes('cuti bersama');
    const category: 'Libur Nasional' | 'Cuti Bersama' = isCutiBersama
      ? 'Cuti Bersama'
      : 'Libur Nasional';

    const existing = byDate.get(isoDate);
    if (existing) {
      if (!existing.names.includes(cleanName)) {
        existing.names.push(cleanName);
      }
      if (category === 'Libur Nasional') {
        existing.category = 'Libur Nasional';
      }
    } else {
      byDate.set(isoDate, { names: [cleanName], category });
    }
  };

  for (const line of lines) {
    if (line === 'BEGIN:VEVENT') {
      inEvent = true;
      dtStart = '';
      summary = '';
      description = '';
      continue;
    }
    if (line === 'END:VEVENT') {
      if (inEvent) flushEvent();
      inEvent = false;
      continue;
    }
    if (!inEvent) continue;

    if (line.startsWith('DTSTART')) {
      const idx = line.indexOf(':');
      if (idx >= 0) dtStart = line.slice(idx + 1).trim();
    } else if (line.startsWith('SUMMARY')) {
      const idx = line.indexOf(':');
      if (idx >= 0) summary = unescapeIcsText(line.slice(idx + 1));
    } else if (line.startsWith('DESCRIPTION')) {
      const idx = line.indexOf(':');
      if (idx >= 0) description = unescapeIcsText(line.slice(idx + 1));
    }
  }

  return Array.from(byDate.entries())
    .sort(([a], [b]) => a.localeCompare(b))
    .map(([date, info]) => ({
      date,
      name: info.names.join(' / '),
      category: info.category,
      source: 'Google Calendar Libur Nasional ID',
    }));
}

async function fetchIndonesianHolidays(
  year: number,
  forceRefresh = false
): Promise<HolidayApiResponse> {
  const cached = HOLIDAY_CACHE.get(year);
  if (!forceRefresh && cached && Date.now() < cached.expiresAt) {
    return cached.payload;
  }

  const holidayMap = new Map<string, CalendarHoliday>();
  const sources: string[] = [];

  // 1. Primary live feed: Google Calendar Indonesian Official Holidays (includes Libur Nasional & Cuti Bersama)
  try {
    const icsRes = await fetch(
      'https://calendar.google.com/calendar/ical/id.indonesian%23holiday%40group.v.calendar.google.com/public/basic.ics',
      { signal: AbortSignal.timeout(7000) }
    );
    if (icsRes.ok) {
      const icsText = await icsRes.text();
      const parsed = parseGoogleIndonesiaHolidaysIcs(icsText, year);
      for (const item of parsed) {
        holidayMap.set(item.date, item);
      }
      if (parsed.length > 0) {
        sources.push('Kalender Libur Nasional Indonesia');
      }
    }
  } catch {
    // Fallback to secondary API below
  }

  // 2. Secondary live feed: Nager.Date Public Holidays ID (supplements fixed/national dates or serves as fallback)
  try {
    const nagerRes = await fetch(`https://date.nager.at/api/v3/PublicHolidays/${year}/ID`, {
      signal: AbortSignal.timeout(6000),
    });
    if (nagerRes.ok) {
      const nagerData = (await nagerRes.json()) as Array<{
        date?: string;
        localName?: string;
        name?: string;
        global?: boolean;
      }>;
      if (Array.isArray(nagerData)) {
        for (const item of nagerData) {
          if (!item?.date || !item.date.startsWith(`${year}-`)) continue;
          if (!holidayMap.has(item.date)) {
            const label = String(item.localName || item.name || 'Hari Libur Nasional').trim();
            holidayMap.set(item.date, {
              date: item.date,
              name: label,
              category: label.toLowerCase().includes('cuti bersama')
                ? 'Cuti Bersama'
                : 'Libur Nasional',
              source: 'Nager.Date Public Holidays ID',
            });
          }
        }
        if (sources.length === 0 && nagerData.length > 0) {
          sources.push('Nager.Date ID');
        }
      }
    }
  } catch {
    // Handled below if both failed
  }

  if (holidayMap.size === 0 && sources.length === 0) {
    throw new Error('Tidak dapat terhubung ke layanan kalender tanggal merah online.');
  }

  const payload: HolidayApiResponse = {
    year,
    source: sources.join(' + ') || 'Kalender Pendidikan & Libur Nasional',
    fetchedAt: new Date().toISOString(),
    holidays: Array.from(holidayMap.values()).sort((a, b) => a.date.localeCompare(b.date)),
  };

  HOLIDAY_CACHE.set(year, {
    expiresAt: Date.now() + HOLIDAY_CACHE_TTL_MS,
    payload,
  });

  return payload;
}

async function startServer() {
  const app = express();
  app.use(express.json({ limit: '25mb' }));

  // Ensure DB exists on startup
  readDb();

  app.get('/api/state', (req, res) => {
    res.setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    const state = readDb();
    const scope = String(req.query.scope || '').trim();
    if (scope === 'login') {
      return res.json({
        classes: state.classes,
        students: state.students,
        users: state.users
          .filter((u) => u.role === 'siswa')
          .map(({ password, ...safe }) => ({
            ...safe,
            hasPassword: Boolean(password && String(password).trim() !== ''),
          })),
        loginSettings: state.loginSettings,
        schoolCity: state.stsSettings?.city || 'Tulungagung',
      });
    }
    const rawSections = String(req.query.sections || '').trim();
    if (rawSections) {
      const requested = new Set(rawSections.split(',').map((s) => s.trim()).filter(Boolean));
      const partial: Record<string, unknown> = {};
      for (const key of requested) {
        if (key in state) {
          partial[key] = state[key as keyof SchoolState];
        }
      }
      return res.json(partial);
    }
    return res.json(state);
  });

  app.get('/api/holidays', async (req, res) => {
    const rawYear = Number(req.query.year) || new Date().getFullYear();
    const year = Math.min(2099, Math.max(2000, Math.round(rawYear)));
    const forceRefresh = req.query.refresh === '1' || req.query.refresh === 'true';
    try {
      const result = await fetchIndonesianHolidays(year, forceRefresh);
      return res.json(result);
    } catch (err) {
      return res.status(502).json({
        error:
          err instanceof Error
            ? err.message
            : 'Gagal memuat data tanggal merah kalender pendidikan online.',
      });
    }
  });

  const weatherCache = new Map<string, { expiresAt: number; payload: unknown }>();

  function mapWeatherCodeToIndo(code: number, isDay: boolean): string {
    if (code === 0) return isDay ? 'Cerah' : 'Cerah Malam';
    if (code === 1 || code === 2) return 'Cerah Berawan';
    if (code === 3) return 'Berawan';
    if (code === 45 || code === 48) return 'Berkabut';
    if (code >= 51 && code <= 57) return 'Gerimis';
    if (code === 61 || code === 80) return 'Hujan Ringan';
    if (code === 63 || code === 81) return 'Hujan Sedang';
    if (code === 65 || code === 82 || code === 66 || code === 67) return 'Hujan Lebat';
    if (code >= 71 && code <= 77) return 'Hujan Es / Salju';
    if (code >= 95 && code <= 99) return 'Badai Petir';
    return 'Berawan';
  }

  app.get('/api/weather', async (req, res) => {
    const state = readDb();
    const defaultCity = (state.stsSettings?.city || 'Tulungagung').trim() || 'Tulungagung';
    const rawLat = req.query.lat !== undefined ? Number(req.query.lat) : NaN;
    const rawLon = req.query.lon !== undefined ? Number(req.query.lon) : NaN;
    const requestedCity = String(req.query.city || '').trim() || defaultCity;

    const hasCoords = Number.isFinite(rawLat) && Number.isFinite(rawLon) && Math.abs(rawLat) <= 90 && Math.abs(rawLon) <= 180;
    const cacheKey = hasCoords
      ? `coords:${rawLat.toFixed(2)},${rawLon.toFixed(2)}`
      : `city:${requestedCity.toLowerCase()}`;

    const cached = weatherCache.get(cacheKey);
    if (cached && cached.expiresAt > Date.now()) {
      return res.json(cached.payload);
    }

    try {
      let lat = hasCoords ? rawLat : -8.0657;
      let lon = hasCoords ? rawLon : 111.9025;
      let locationName = requestedCity;
      let region = '';

      if (!hasCoords) {
        const geoUrl = `https://geocoding-api.open-meteo.com/v1/search?name=${encodeURIComponent(
          requestedCity
        )}&count=1&language=id`;
        const geoResp = await fetch(geoUrl);
        if (geoResp.ok) {
          const geoData = (await geoResp.json()) as {
            results?: Array<{
              name?: string;
              latitude?: number;
              longitude?: number;
              admin1?: string;
              country?: string;
            }>;
          };
          const first = geoData.results?.[0];
          if (first && typeof first.latitude === 'number' && typeof first.longitude === 'number') {
            lat = first.latitude;
            lon = first.longitude;
            locationName = first.name || requestedCity;
            region = first.admin1 || first.country || '';
          }
        }
      } else {
        try {
          const revUrl = `https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lon}&zoom=10&accept-language=id`;
          const revResp = await fetch(revUrl, {
            headers: { 'User-Agent': 'RuangKelasDigital/1.0' },
          });
          if (revResp.ok) {
            const revData = (await revResp.json()) as {
              address?: {
                city?: string;
                town?: string;
                county?: string;
                regency?: string;
                municipality?: string;
                state?: string;
              };
            };
            const addr = revData.address;
            locationName =
              addr?.city ||
              addr?.town ||
              addr?.municipality ||
              addr?.county ||
              addr?.regency ||
              defaultCity;
            region = addr?.state || '';
          }
        } catch {
          locationName = 'Lokasi Saat Ini';
        }
      }

      const forecastUrl = `https://api.open-meteo.com/v1/forecast?latitude=${lat}&longitude=${lon}&current=temperature_2m,relative_humidity_2m,weather_code,is_day,wind_speed_10m&timezone=auto`;
      const forecastResp = await fetch(forecastUrl);
      if (!forecastResp.ok) {
        throw new Error(`Layanan cuaca tidak merespons (${forecastResp.status})`);
      }
      const forecastData = (await forecastResp.json()) as {
        timezone?: string;
        current?: {
          temperature_2m?: number;
          relative_humidity_2m?: number;
          weather_code?: number;
          is_day?: number;
          wind_speed_10m?: number;
        };
      };

      const cur = forecastData.current;
      const weatherCode = Number(cur?.weather_code ?? 0);
      const isDay = Number(cur?.is_day ?? 1) === 1;
      const payload = {
        locationName,
        region,
        temperature: Math.round(Number(cur?.temperature_2m ?? 28)),
        humidity: Math.round(Number(cur?.relative_humidity_2m ?? 70)),
        windSpeed: Math.round(Number(cur?.wind_speed_10m ?? 5)),
        weatherCode,
        conditionLabel: mapWeatherCodeToIndo(weatherCode, isDay),
        isDay,
        timezone: forecastData.timezone || 'Asia/Jakarta',
        updatedAt: new Date().toISOString(),
        source: 'Open-Meteo',
      };

      weatherCache.set(cacheKey, {
        expiresAt: Date.now() + 10 * 60 * 1000,
        payload,
      });

      return res.json(payload);
    } catch (err) {
      return res.status(502).json({
        error: err instanceof Error ? err.message : 'Gagal memuat data cuaca saat ini.',
      });
    }
  });

  // --- ONLINE PRESENCE TRACKER (PORTAL LOGIN WIDGET — TERKUNCI KE CANONICAL URL) ---
  const CANONICAL_APP_URL = (process.env.CANONICAL_APP_URL || 'https://sekolah.ayobelajarmandiri.my.id/').replace(/\/+$/, '') + '/';

  function normalizeClientIp(raw: string): string {
    let val = String(raw || '').trim();
    if (!val) return '';
    if (val.includes(',')) {
      val = val.split(',')[0].trim();
    }
    if (val.startsWith('::ffff:')) {
      val = val.slice(7);
    }
    if (val === '::1') {
      val = '127.0.0.1';
    }
    // Strip :port when formatted as IPv4:port
    const ipv4PortMatch = val.match(/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/);
    if (ipv4PortMatch) {
      val = ipv4PortMatch[1];
    }
    return val.slice(0, 64);
  }

  function extractClientIp(req: express.Request): string {
    const candidates = [
      req.headers['cf-connecting-ip'],
      req.headers['x-real-ip'],
      req.headers['x-forwarded-for'],
      req.ip,
      req.socket?.remoteAddress,
    ];
    for (const c of candidates) {
      const raw = Array.isArray(c) ? c[0] : c;
      if (typeof raw === 'string' && raw.trim()) {
        const cleaned = normalizeClientIp(raw);
        if (cleaned) return cleaned;
      }
    }
    return '';
  }

  interface InternalPresenceRecord {
    sessionId: string;
    portal: 'staff' | 'student';
    userId: string;
    username?: string;
    name: string;
    role: 'admin' | 'guru' | 'sekretaris' | 'siswa';
    className: string;
    activeMenuLabel: string;
    ipAddress: string;
    loggedInAtMs: number;
    lastSeenMs: number;
  }

  interface PublicPresenceItem {
    portal: 'staff' | 'student';
    userId?: string;
    username?: string;
    name: string;
    role: 'admin' | 'guru' | 'sekretaris' | 'siswa';
    className?: string;
    activeMenuLabel?: string;
    ipAddress?: string;
    loggedInAt?: string;
    lastSeenAt: string;
  }

  const PRESENCE_TTL_MS = 45_000;
  const PRESENCE_HISTORY_MAX_GAP_MS = 65_000;
  const PRESENCE_HISTORY_RETAIN_DAYS = 60;
  const PRESENCE_HISTORY_PATH = path.join(DATA_DIR, 'presence_history.json');

  interface InternalPresenceHistoryRecord {
    date: string;
    accountKey: string;
    portal: 'staff' | 'student';
    userId: string;
    username: string;
    name: string;
    role: 'admin' | 'guru' | 'sekretaris' | 'siswa';
    className: string;
    lastMenuLabel: string;
    firstLoginAtMs: number;
    lastSeenAtMs: number;
    lastAccountedAtMs: number;
    activeSeconds: number;
    loginCount: number;
    lastSessionId: string;
  }

  interface PublicDailyPresenceHistoryItem {
    date: string;
    accountKey: string;
    portal: 'staff' | 'student';
    userId: string;
    username: string;
    name: string;
    role: 'admin' | 'guru' | 'sekretaris' | 'siswa';
    className: string;
    lastMenuLabel: string;
    firstLoginAt: string;
    lastSeenAt: string;
    activeSeconds: number;
    loginCount: number;
    isOnline: boolean;
  }

  function getJakartaDateString(tsMs = Date.now()): string {
    try {
      return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
      }).format(new Date(tsMs));
    } catch {
      return new Date(tsMs + 7 * 3600 * 1000).toISOString().slice(0, 10);
    }
  }

  function buildPresenceDailyAccountKey(
    portal: 'staff' | 'student',
    userId: string,
    username: string,
    name: string,
    role: 'admin' | 'guru' | 'sekretaris' | 'siswa',
    className: string
  ): string {
    const accountId = (userId || username || name || '').trim().toLowerCase();
    return `${portal}::${accountId}::${name.trim().toLowerCase()}::${role}::${className.trim().toLowerCase()}`;
  }

  const presenceHistoryMap = new Map<string, InternalPresenceHistoryRecord>();

  function normalizeEpochMs(msCandidate: unknown, secCandidate: unknown, fallbackMs: number): number {
    const rawMs = Number(msCandidate);
    if (Number.isFinite(rawMs) && rawMs > 0) {
      return rawMs < 1e12 ? Math.floor(rawMs * 1000) : Math.floor(rawMs);
    }
    const rawSec = Number(secCandidate);
    if (Number.isFinite(rawSec) && rawSec > 0) {
      return rawSec < 1e12 ? Math.floor(rawSec * 1000) : Math.floor(rawSec);
    }
    return fallbackMs;
  }

  function loadPresenceHistoryFromDisk(): void {
    try {
      if (!fs.existsSync(PRESENCE_HISTORY_PATH)) return;
      const raw = fs.readFileSync(PRESENCE_HISTORY_PATH, 'utf8');
      const parsed = JSON.parse(raw);
      const list = Array.isArray(parsed)
        ? parsed
        : parsed && typeof parsed === 'object'
        ? Object.values(parsed as Record<string, unknown>)
        : [];
      const cutoffDate = getJakartaDateString(
        Date.now() - PRESENCE_HISTORY_RETAIN_DAYS * 86_400_000
      );
      const now = Date.now();
      for (const item of list) {
        if (!item || typeof item !== 'object') continue;
        const rec = item as Record<string, unknown>;
        const date = typeof rec.date === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(rec.date) ? rec.date : '';
        if (!date || date < cutoffDate) continue;
        const portal: 'staff' | 'student' = rec.portal === 'student' ? 'student' : 'staff';
        const role = (['admin', 'guru', 'sekretaris', 'siswa'].includes(String(rec.role))
          ? rec.role
          : portal === 'student'
          ? 'siswa'
          : 'guru') as InternalPresenceHistoryRecord['role'];
        const userId = String(rec.userId || '');
        const username = String(rec.username || '');
        const name = String(rec.name || '');
        const className = String(rec.className || '');
        const accountKey =
          typeof rec.accountKey === 'string' && rec.accountKey.trim()
            ? rec.accountKey.trim()
            : buildPresenceDailyAccountKey(portal, userId, username, name, role, className);
        if (!accountKey) continue;
        const firstLoginAtMs = normalizeEpochMs(rec.firstLoginAtMs, rec.firstLoginAt, now);
        const lastSeenAtMs = normalizeEpochMs(rec.lastSeenAtMs, rec.lastSeenAt, firstLoginAtMs);
        const lastAccountedAtMs = normalizeEpochMs(rec.lastAccountedAtMs, rec.lastAccountedAt, lastSeenAtMs);
        const compositeKey = `${date}::${accountKey}`;
        presenceHistoryMap.set(compositeKey, {
          date,
          accountKey,
          portal,
          userId,
          username,
          name,
          role,
          className,
          lastMenuLabel: String(rec.lastMenuLabel || ''),
          firstLoginAtMs,
          lastSeenAtMs,
          lastAccountedAtMs,
          activeSeconds: Math.max(0, Math.floor(Number(rec.activeSeconds || 0))),
          loginCount: Math.max(1, Math.floor(Number(rec.loginCount || 1))),
          lastSessionId: String(rec.lastSessionId || ''),
        });
      }
    } catch {
      // ignore corrupted history file
    }
  }

  let historyFlushTimer: ReturnType<typeof setTimeout> | null = null;
  function flushPresenceHistoryToDisk(immediate = false): void {
    const doWrite = () => {
      historyFlushTimer = null;
      try {
        if (!fs.existsSync(DATA_DIR)) {
          fs.mkdirSync(DATA_DIR, { recursive: true });
        }
        const cutoffDate = getJakartaDateString(
          Date.now() - PRESENCE_HISTORY_RETAIN_DAYS * 86_400_000
        );
        const rows: Array<InternalPresenceHistoryRecord & {
          id: string;
          firstLoginAt: number;
          lastSeenAt: number;
          lastAccountedAt: number;
        }> = [];
        for (const [k, v] of presenceHistoryMap.entries()) {
          if (v.date < cutoffDate) {
            presenceHistoryMap.delete(k);
            continue;
          }
          const recId = crypto
            .createHash('sha1')
            .update(`${v.date}|${v.accountKey}`)
            .digest('hex');
          rows.push({
            id: recId,
            ...v,
            firstLoginAt: Math.floor(v.firstLoginAtMs / 1000),
            lastSeenAt: Math.floor(v.lastSeenAtMs / 1000),
            lastAccountedAt: Math.floor(v.lastAccountedAtMs / 1000),
          });
        }
        const tmpPath = `${PRESENCE_HISTORY_PATH}.${process.pid}.tmp`;
        fs.writeFileSync(tmpPath, JSON.stringify(rows), 'utf8');
        fs.renameSync(tmpPath, PRESENCE_HISTORY_PATH);
      } catch {
        // ignore write failure
      }
    };
    if (immediate) {
      if (historyFlushTimer) {
        clearTimeout(historyFlushTimer);
        historyFlushTimer = null;
      }
      doWrite();
      return;
    }
    if (!historyFlushTimer) {
      historyFlushTimer = setTimeout(doWrite, 2000);
    }
  }

  loadPresenceHistoryFromDisk();

  function recordPresenceDailyActivity(params: {
    sessionId: string;
    portal: 'staff' | 'student';
    userId: string;
    username: string;
    name: string;
    role: 'admin' | 'guru' | 'sekretaris' | 'siswa';
    className: string;
    activeMenuLabel: string;
    nowMs: number;
    isLeave?: boolean;
  }): void {
    const cleanName = params.name.trim();
    if (!cleanName) return;
    const dateStr = getJakartaDateString(params.nowMs);
    const accountKey = buildPresenceDailyAccountKey(
      params.portal,
      params.userId,
      params.username,
      cleanName,
      params.role,
      params.className
    );
    const compositeKey = `${dateStr}::${accountKey}`;
    const existing = presenceHistoryMap.get(compositeKey);
    const cleanMenu = params.activeMenuLabel.trim().slice(0, 80);

    if (!existing) {
      presenceHistoryMap.set(compositeKey, {
        date: dateStr,
        accountKey,
        portal: params.portal,
        userId: params.userId,
        username: params.username,
        name: cleanName,
        role: params.role,
        className: params.className.trim(),
        lastMenuLabel: cleanMenu,
        firstLoginAtMs: params.nowMs,
        lastSeenAtMs: params.nowMs,
        lastAccountedAtMs: params.nowMs,
        activeSeconds: 0,
        loginCount: 1,
        lastSessionId: params.sessionId,
      });
    } else {
      let deltaSec = 0;
      const elapsedMs = params.nowMs - existing.lastAccountedAtMs;
      if (elapsedMs > 0 && elapsedMs <= PRESENCE_HISTORY_MAX_GAP_MS) {
        deltaSec = Math.floor(elapsedMs / 1000);
      }
      const gapFromLastSeenMs = params.nowMs - existing.lastSeenAtMs;
      const sessionChanged =
        Boolean(params.sessionId) &&
        Boolean(existing.lastSessionId) &&
        params.sessionId !== existing.lastSessionId;
      let loginCount = existing.loginCount;
      if (!params.isLeave) {
        if (gapFromLastSeenMs > PRESENCE_HISTORY_MAX_GAP_MS || (sessionChanged && gapFromLastSeenMs > 35_000)) {
          loginCount += 1;
        }
      }

      presenceHistoryMap.set(compositeKey, {
        ...existing,
        portal: params.portal,
        userId: params.userId || existing.userId,
        username: params.username || existing.username,
        name: cleanName,
        role: params.role,
        className: params.className.trim() || existing.className,
        lastMenuLabel: cleanMenu || existing.lastMenuLabel,
        lastSeenAtMs: Math.max(existing.lastSeenAtMs, params.nowMs),
        lastAccountedAtMs: Math.max(existing.lastAccountedAtMs, params.nowMs),
        activeSeconds: existing.activeSeconds + deltaSec,
        loginCount,
        lastSessionId: params.sessionId || existing.lastSessionId,
      });
    }

    flushPresenceHistoryToDisk(Boolean(params.isLeave));
  }

  const presenceStore = new Map<string, InternalPresenceRecord>();
  let remotePresenceCache: {
    expiresAt: number;
    staff: PublicPresenceItem[];
    student: PublicPresenceItem[];
    synced: boolean;
  } = { expiresAt: 0, staff: [], student: [], synced: false };

  let remoteHistoryCache = new Map<
    string,
    { expiresAt: number; availableDates: string[]; entries: PublicDailyPresenceHistoryItem[] }
  >();
  const suppressedHistoryMap = new Map<string, number>();

  async function fetchCanonicalRemotePresenceHistory(dateStr: string): Promise<{
    availableDates: string[];
    entries: PublicDailyPresenceHistoryItem[];
  } | null> {
    const now = Date.now();
    const cached = remoteHistoryCache.get(dateStr);
    if (cached && cached.expiresAt > now) {
      return { availableDates: cached.availableDates, entries: cached.entries };
    }
    const targets = [
      `${CANONICAL_APP_URL}api.php?action=presence_history&date=${encodeURIComponent(dateStr)}&_t=${now}`,
      `${CANONICAL_APP_URL}sekolahku/api.php?action=presence_history&date=${encodeURIComponent(dateStr)}&_t=${now}`,
    ];
    for (const url of targets) {
      const controller = new AbortController();
      const timeoutId = setTimeout(() => controller.abort(), 2500);
      try {
        const res = await fetch(url, {
          headers: { Accept: 'application/json', 'Cache-Control': 'no-cache' },
          signal: controller.signal,
        });
        clearTimeout(timeoutId);
        if (!res.ok) continue;
        const json = (await res.json()) as {
          availableDates?: string[];
          entries?: PublicDailyPresenceHistoryItem[];
        };
        if (json && Array.isArray(json.entries)) {
          const availableDates = Array.isArray(json.availableDates) ? json.availableDates : [];
          const entries = json.entries;
          remoteHistoryCache.set(dateStr, {
            expiresAt: Date.now() + 2500,
            availableDates,
            entries,
          });
          return { availableDates, entries };
        }
      } catch {
        clearTimeout(timeoutId);
      }
    }
    return null;
  }

  async function fetchCanonicalRemotePresence(): Promise<{
    staff: PublicPresenceItem[];
    student: PublicPresenceItem[];
    synced: boolean;
  }> {
    const now = Date.now();
    if (remotePresenceCache.expiresAt > now) {
      return {
        staff: remotePresenceCache.staff,
        student: remotePresenceCache.student,
        synced: remotePresenceCache.synced,
      };
    }

    const targets = [
      `${CANONICAL_APP_URL}api.php?action=presence_list&_t=${now}`,
      `${CANONICAL_APP_URL}sekolahku/api.php?action=presence_list&_t=${now}`,
    ];

    for (const url of targets) {
      const controller = new AbortController();
      const timeoutId = setTimeout(() => controller.abort(), 2500);
      try {
        const res = await fetch(url, {
          headers: { Accept: 'application/json', 'Cache-Control': 'no-cache' },
          signal: controller.signal,
        });
        clearTimeout(timeoutId);
        if (!res.ok) continue;
        const json = (await res.json()) as {
          staff?: PublicPresenceItem[];
          student?: PublicPresenceItem[];
        };
        if (json && (Array.isArray(json.staff) || Array.isArray(json.student))) {
          const staff = Array.isArray(json.staff) ? json.staff : [];
          const student = Array.isArray(json.student) ? json.student : [];
          remotePresenceCache = {
            expiresAt: Date.now() + 2000,
            staff,
            student,
            synced: true,
          };
          return { staff, student, synced: true };
        }
      } catch {
        clearTimeout(timeoutId);
      }
    }

    remotePresenceCache = {
      expiresAt: Date.now() + 2000,
      staff: [],
      student: [],
      synced: false,
    };
    return { staff: [], student: [], synced: false };
  }

  async function buildOnlinePresenceSummary(viewerIp = '') {
    const now = Date.now();
    for (const [sid, entry] of presenceStore.entries()) {
      if (now - entry.lastSeenMs > PRESENCE_TTL_MS) {
        presenceStore.delete(sid);
      }
    }

    const remote = await fetchCanonicalRemotePresence();
    const mergedMap = new Map<string, PublicPresenceItem>();

    const upsertPublic = (item: PublicPresenceItem) => {
      const portal: 'staff' | 'student' = item.portal === 'student' ? 'student' : 'staff';
      const name = String(item.name || '').trim();
      if (!name) return;
      const role = (['admin', 'guru', 'sekretaris', 'siswa'].includes(String(item.role))
        ? item.role
        : portal === 'student'
        ? 'siswa'
        : 'guru') as PublicPresenceItem['role'];
      const className = String(item.className || '').trim() || undefined;
      const ipAddress = normalizeClientIp(String(item.ipAddress || '')) || undefined;
      const accountPart = String(item.userId || item.username || name).trim().toLowerCase();
      const ipPart = (ipAddress || 'unknown').toLowerCase();
      const key = `${portal}::${accountPart}::${name.toLowerCase()}::${role}::${(className || '').toLowerCase()}::${ipPart}`;
      const existing = mergedMap.get(key);
      const nextTs = Date.parse(item.lastSeenAt || '') || 0;
      const prevTs = existing ? Date.parse(existing.lastSeenAt || '') || 0 : -1;
      if (!existing || nextTs >= prevTs) {
        mergedMap.set(key, {
          portal,
          userId: item.userId ? String(item.userId).trim() : existing?.userId,
          username: item.username ? String(item.username).trim() : existing?.username,
          name,
          role,
          className,
          activeMenuLabel: item.activeMenuLabel ? String(item.activeMenuLabel).trim() : undefined,
          ipAddress: ipAddress || existing?.ipAddress,
          loggedInAt: item.loggedInAt || existing?.loggedInAt,
          lastSeenAt: item.lastSeenAt || new Date(now).toISOString(),
        });
      }
    };

    for (const item of remote.staff) upsertPublic(item);
    for (const item of remote.student) upsertPublic(item);
    for (const entry of presenceStore.values()) {
      upsertPublic({
        portal: entry.portal,
        userId: entry.userId || undefined,
        username: entry.username || undefined,
        name: entry.name,
        role: entry.role,
        className: entry.className || undefined,
        activeMenuLabel: entry.activeMenuLabel || undefined,
        ipAddress: entry.ipAddress || undefined,
        loggedInAt: new Date(entry.loggedInAtMs).toISOString(),
        lastSeenAt: new Date(entry.lastSeenMs).toISOString(),
      });
    }

    const combined = Array.from(mergedMap.values()).sort(
      (a, b) => (Date.parse(b.lastSeenAt) || 0) - (Date.parse(a.lastSeenAt) || 0)
    );
    const staff = combined.filter((e) => e.portal === 'staff');
    const student = combined.filter((e) => e.portal === 'student');

    return {
      updatedAt: new Date(now).toISOString(),
      ttlSeconds: Math.round(PRESENCE_TTL_MS / 1000),
      siteUrl: CANONICAL_APP_URL,
      clientIp: viewerIp || undefined,
      syncedRemote: remote.synced,
      staff,
      student,
      totalOnline: staff.length + student.length,
    };
  }

  async function buildDailyPresenceHistory(requestedDate = '') {
    const now = Date.now();
    const todayStr = getJakartaDateString(now);
    const dateStr = /^\d{4}-\d{2}-\d{2}$/.test(requestedDate.trim())
      ? requestedDate.trim()
      : todayStr;

    const [onlineSummary, remoteHistory] = await Promise.all([
      buildOnlinePresenceSummary(),
      fetchCanonicalRemotePresenceHistory(dateStr),
    ]);

    const onlineByAccount = new Map<string, PublicPresenceItem>();
    for (const item of [...onlineSummary.staff, ...onlineSummary.student]) {
      const ak = buildPresenceDailyAccountKey(
        item.portal,
        String(item.userId || ''),
        String(item.username || ''),
        String(item.name || ''),
        item.role,
        String(item.className || '')
      );
      onlineByAccount.set(ak, item);
    }

    interface MergedHistoryAccumulator {
      date: string;
      accountKey: string;
      portal: 'staff' | 'student';
      userId: string;
      username: string;
      name: string;
      role: 'admin' | 'guru' | 'sekretaris' | 'siswa';
      className: string;
      lastMenuLabel: string;
      firstLoginMs: number;
      lastSeenMs: number;
      lastAccountedMs: number;
      activeSeconds: number;
      loginCount: number;
      fromRemote?: boolean;
    }

    const mergedByAcc = new Map<string, MergedHistoryAccumulator>();
    const dateSet = new Set<string>([todayStr, dateStr]);

    const upsertHistory = (acc: MergedHistoryAccumulator) => {
      if (acc.date !== dateStr || !acc.accountKey) return;
      const prev = mergedByAcc.get(acc.accountKey);
      if (!prev) {
        mergedByAcc.set(acc.accountKey, acc);
        return;
      }
      mergedByAcc.set(acc.accountKey, {
        date: dateStr,
        accountKey: acc.accountKey,
        portal: acc.portal,
        userId: acc.userId || prev.userId,
        username: acc.username || prev.username,
        name: acc.name || prev.name,
        role: acc.role || prev.role,
        className: acc.className || prev.className,
        lastMenuLabel:
          acc.lastSeenMs >= prev.lastSeenMs && acc.lastMenuLabel
            ? acc.lastMenuLabel
            : prev.lastMenuLabel,
        firstLoginMs: Math.min(prev.firstLoginMs, acc.firstLoginMs),
        lastSeenMs: Math.max(prev.lastSeenMs, acc.lastSeenMs),
        lastAccountedMs: Math.max(prev.lastAccountedMs, acc.lastAccountedMs),
        activeSeconds: Math.max(prev.activeSeconds, acc.activeSeconds),
        loginCount: Math.max(prev.loginCount, acc.loginCount),
        fromRemote: Boolean(prev.fromRemote || acc.fromRemote),
      });
    };

    for (const rec of presenceHistoryMap.values()) {
      if (rec.date) dateSet.add(rec.date);
      if (rec.date === dateStr) {
        upsertHistory({
          date: rec.date,
          accountKey: rec.accountKey,
          portal: rec.portal,
          userId: rec.userId,
          username: rec.username,
          name: rec.name,
          role: rec.role,
          className: rec.className,
          lastMenuLabel: rec.lastMenuLabel,
          firstLoginMs: rec.firstLoginAtMs,
          lastSeenMs: rec.lastSeenAtMs,
          lastAccountedMs: rec.lastAccountedAtMs,
          activeSeconds: rec.activeSeconds,
          loginCount: rec.loginCount,
        });
      }
    }

    if (remoteHistory) {
      for (const d of remoteHistory.availableDates) {
        if (/^\d{4}-\d{2}-\d{2}$/.test(d)) dateSet.add(d);
      }
      for (const r of remoteHistory.entries) {
        const firstMs = Date.parse(r.firstLoginAt || '') || now;
        const lastMs = Date.parse(r.lastSeenAt || '') || now;
        const ak =
          r.accountKey ||
          buildPresenceDailyAccountKey(
            r.portal,
            r.userId || '',
            r.username || '',
            r.name,
            r.role,
            r.className || ''
          );
        const supMs = suppressedHistoryMap.get(`${dateStr}::${ak}`) || 0;
        if (supMs > 0 && lastMs <= supMs) {
          continue;
        }
        upsertHistory({
          date: r.date || dateStr,
          accountKey: ak,
          portal: r.portal,
          userId: r.userId || '',
          username: r.username || '',
          name: r.name,
          role: r.role,
          className: r.className || '',
          lastMenuLabel: r.lastMenuLabel || '',
          firstLoginMs: firstMs,
          lastSeenMs: lastMs,
          lastAccountedMs: lastMs,
          activeSeconds: Math.max(0, Math.floor(Number(r.activeSeconds || 0))),
          loginCount: Math.max(1, Math.floor(Number(r.loginCount || 1))),
          fromRemote: true,
        });
      }
    }

    if (dateStr === todayStr) {
      for (const [ak, onlineItem] of onlineByAccount.entries()) {
        if (!mergedByAcc.has(ak)) {
          const loggedMs = Date.parse(onlineItem.loggedInAt || '') || now;
          const lastMs = Date.parse(onlineItem.lastSeenAt || '') || now;
          const supMs = suppressedHistoryMap.get(`${todayStr}::${ak}`) || 0;
          if (supMs > 0 && lastMs <= supMs) {
            continue;
          }
          mergedByAcc.set(ak, {
            date: todayStr,
            accountKey: ak,
            portal: onlineItem.portal,
            userId: String(onlineItem.userId || ''),
            username: String(onlineItem.username || ''),
            name: onlineItem.name,
            role: onlineItem.role,
            className: String(onlineItem.className || ''),
            lastMenuLabel: String(onlineItem.activeMenuLabel || ''),
            firstLoginMs: loggedMs,
            lastSeenMs: lastMs,
            lastAccountedMs: lastMs,
            activeSeconds: Math.max(0, Math.floor((lastMs - loggedMs) / 1000)),
            loginCount: 1,
          });
        }
      }
    }

    const entries: PublicDailyPresenceHistoryItem[] = [];
    let currentlyOnline = 0;
    let staffCount = 0;
    let studentCount = 0;
    let totalActiveSeconds = 0;

    for (const [ak, row] of mergedByAcc.entries()) {
      const isOnline = dateStr === todayStr && onlineByAccount.has(ak);
      let activeSec = row.activeSeconds;
      if (isOnline && !row.fromRemote) {
        const tailSec = Math.max(
          0,
          Math.min(Math.round(PRESENCE_TTL_MS / 1000), Math.floor((now - row.lastAccountedMs) / 1000))
        );
        activeSec += tailSec;
      }
      if (isOnline) currentlyOnline++;
      if (row.portal === 'student') studentCount++;
      else staffCount++;
      totalActiveSeconds += activeSec;
      const onlineMatch = isOnline ? onlineByAccount.get(ak) : undefined;

      entries.push({
        date: dateStr,
        accountKey: ak,
        portal: row.portal,
        userId: row.userId,
        username: row.username,
        name: row.name,
        role: row.role,
        className: row.className,
        lastMenuLabel: (onlineMatch?.activeMenuLabel || row.lastMenuLabel || '').trim(),
        firstLoginAt: new Date(row.firstLoginMs).toISOString(),
        lastSeenAt: new Date(isOnline ? now : row.lastSeenMs).toISOString(),
        activeSeconds: activeSec,
        loginCount: row.loginCount,
        isOnline,
      });
    }

    entries.sort((a, b) => {
      if (a.isOnline !== b.isOnline) return a.isOnline ? -1 : 1;
      return (Date.parse(b.lastSeenAt) || 0) - (Date.parse(a.lastSeenAt) || 0);
    });

    const availableDates = Array.from(dateSet).sort((a, b) => b.localeCompare(a));

    return {
      date: dateStr,
      today: todayStr,
      updatedAt: new Date(now).toISOString(),
      availableDates,
      summary: {
        totalAccounts: entries.length,
        currentlyOnline,
        staffCount,
        studentCount,
        totalActiveSeconds,
      },
      entries,
    };
  }

  app.get('/api/presence', async (req, res) => {
    res.setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    const viewerIp = extractClientIp(req);
    const summary = await buildOnlinePresenceSummary(viewerIp);
    return res.json(summary);
  });

  app.get('/api/presence/history', async (req, res) => {
    res.setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    const dateParam = typeof req.query.date === 'string' ? req.query.date : '';
    const history = await buildDailyPresenceHistory(dateParam);
    return res.json(history);
  });

  async function handleDeletePresenceHistory(
    rawDate: string,
    rawAccountKey: string
  ): Promise<{ deletedCount: number; dateStr: string }> {
    const now = Date.now();
    const dateStr = /^\d{4}-\d{2}-\d{2}$/.test(rawDate.trim())
      ? rawDate.trim()
      : getJakartaDateString(now);
    const accKey = rawAccountKey.trim();
    let deletedCount = 0;

    if (accKey) {
      const compositeKey = `${dateStr}::${accKey}`;
      if (presenceHistoryMap.delete(compositeKey)) {
        deletedCount += 1;
      }
      suppressedHistoryMap.set(compositeKey, now);
    } else {
      for (const [k, v] of presenceHistoryMap.entries()) {
        if (v.date === dateStr) {
          presenceHistoryMap.delete(k);
          suppressedHistoryMap.set(k, now);
          deletedCount += 1;
        }
      }
      if (dateStr === getJakartaDateString(now)) {
        for (const entry of presenceStore.values()) {
          const ak = buildPresenceDailyAccountKey(
            entry.portal,
            entry.userId,
            entry.username || '',
            entry.name,
            entry.role,
            entry.className
          );
          suppressedHistoryMap.set(`${dateStr}::${ak}`, now);
        }
      }
      const cachedRemote = remoteHistoryCache.get(dateStr);
      if (cachedRemote) {
        for (const re of cachedRemote.entries) {
          if (re.accountKey) {
            suppressedHistoryMap.set(`${dateStr}::${re.accountKey}`, now);
          }
        }
      }
    }

    remoteHistoryCache.delete(dateStr);
    flushPresenceHistoryToDisk(true);
    return { deletedCount: Math.max(1, deletedCount), dateStr };
  }

  app.delete('/api/presence/history', async (req, res) => {
    const dateParam = typeof req.query.date === 'string' ? req.query.date : '';
    const accountKeyParam = typeof req.query.accountKey === 'string' ? req.query.accountKey : '';
    const { deletedCount, dateStr } = await handleDeletePresenceHistory(dateParam, accountKeyParam);
    const history = await buildDailyPresenceHistory(dateStr);
    return res.json({ ok: true, deletedCount, history });
  });

  app.post('/api/presence/history/delete', async (req, res) => {
    const body = req.body && typeof req.body === 'object' ? req.body : {};
    const dateParam = String(body.date || '');
    const accountKeyParam = String(body.accountKey || '');
    const { deletedCount, dateStr } = await handleDeletePresenceHistory(dateParam, accountKeyParam);
    const history = await buildDailyPresenceHistory(dateStr);
    return res.json({ ok: true, deletedCount, history });
  });

  app.post('/api/presence/heartbeat', (req, res) => {
    const body = req.body && typeof req.body === 'object' ? req.body : {};
    const sessionId = String(body.sessionId || '').trim();
    if (!/^[A-Za-z0-9._-]{8,64}$/.test(sessionId)) {
      return res.status(400).json({ error: 'Session ID tidak valid.' });
    }
    const rawUser = body.user && typeof body.user === 'object' ? body.user : null;
    if (!rawUser) {
      return res.status(400).json({ error: 'Data pengguna wajib disertakan.' });
    }

    const rawRole = String(rawUser.role || '').trim();
    if (!['admin', 'guru', 'sekretaris', 'siswa'].includes(rawRole)) {
      return res.status(400).json({ error: 'Peran pengguna tidak valid.' });
    }
    const role = rawRole as 'admin' | 'guru' | 'sekretaris' | 'siswa';
    const state = readDb();

    let resolvedId = String(rawUser.id || '').trim().slice(0, 64);
    let resolvedUsername = String(rawUser.username || '').trim().slice(0, 64);
    let resolvedName = String(rawUser.name || '').trim().slice(0, 120);
    let resolvedRole = role;

    if (role !== 'siswa') {
      const staffAccount = state.users.find(
        (u) =>
          u.role !== 'siswa' &&
          ((resolvedId && u.id === resolvedId) ||
            (rawUser.username &&
              u.username.trim().toLowerCase() === String(rawUser.username).trim().toLowerCase()))
      );
      if (!staffAccount) {
        return res.status(401).json({ error: 'Akun pengajar/admin tidak dikenali.' });
      }
      resolvedId = staffAccount.id;
      resolvedUsername = staffAccount.username.slice(0, 64);
      resolvedName = staffAccount.name.slice(0, 120);
      resolvedRole = staffAccount.role;
    } else if (!resolvedName) {
      resolvedName = 'Peserta Didik';
    }

    const classId = String(rawUser.classId || '').trim();
    const className = classId
      ? state.classes.find((c) => c.id === classId)?.name || ''
      : '';
    const activeMenuLabel = String(body.activeMenuLabel || '').trim().slice(0, 80);
    const clientIp = extractClientIp(req);
    const prevEntry = presenceStore.get(sessionId);
    const nowMs = Date.now();
    const resolvedUserId = resolvedId || resolvedName;
    const portal: 'staff' | 'student' = resolvedRole === 'siswa' ? 'student' : 'staff';
    const loggedInAtMs =
      prevEntry &&
      prevEntry.userId === resolvedUserId &&
      (!clientIp || !prevEntry.ipAddress || prevEntry.ipAddress === clientIp)
        ? prevEntry.loggedInAtMs
        : nowMs;

    presenceStore.set(sessionId, {
      sessionId,
      portal,
      userId: resolvedUserId,
      username: resolvedUsername || undefined,
      name: resolvedName,
      role: resolvedRole,
      className: className.slice(0, 80),
      activeMenuLabel,
      ipAddress: clientIp,
      loggedInAtMs,
      lastSeenMs: nowMs,
    });

    recordPresenceDailyActivity({
      sessionId,
      portal,
      userId: resolvedUserId,
      username: resolvedUsername || '',
      name: resolvedName,
      role: resolvedRole,
      className: className.slice(0, 80),
      activeMenuLabel,
      nowMs,
      isLeave: false,
    });

    return res.json({ ok: true, clientIp: clientIp || undefined, siteUrl: CANONICAL_APP_URL });
  });

  app.post('/api/presence/leave', express.text({ type: 'text/plain' }), (req, res) => {
    let payload: Record<string, unknown> = {};
    if (typeof req.body === 'string') {
      try {
        const parsed = JSON.parse(req.body);
        if (parsed && typeof parsed === 'object') payload = parsed as Record<string, unknown>;
      } catch {
        // ignore invalid beacon text
      }
    } else if (req.body && typeof req.body === 'object') {
      payload = req.body as Record<string, unknown>;
    }
    const sessionId = String(payload.sessionId || '').trim();
    if (sessionId) {
      const existing = presenceStore.get(sessionId);
      if (existing) {
        recordPresenceDailyActivity({
          sessionId,
          portal: existing.portal,
          userId: existing.userId,
          username: existing.username || '',
          name: existing.name,
          role: existing.role,
          className: existing.className,
          activeMenuLabel: existing.activeMenuLabel,
          nowMs: Date.now(),
          isLeave: true,
        });
        presenceStore.delete(sessionId);
      }
    }
    return res.json({ ok: true });
  });

  // --- WALI KELAS ---
  app.post('/api/homeroom-teachers', (req, res) => {
    const state = readDb();
    const { nip, name, subjectSpecialty, phone, email, classId, status } = req.body;
    if (!name) {
      return res.status(400).json({ error: 'Nama wali kelas wajib diisi.' });
    }
    const assignedClassId = String(classId || '');
    const created: HomeroomTeacher = {
      id: uid('wk'),
      nip: String(nip || '-').trim(),
      name: String(name).trim(),
      subjectSpecialty: String(subjectSpecialty || 'Umum').trim(),
      phone: String(phone || '-').trim(),
      email: String(email || '-').trim(),
      classId: assignedClassId,
      status: status === 'Nonaktif' ? 'Nonaktif' : 'Aktif',
    };
    if (assignedClassId) {
      state.homeroomTeachers = state.homeroomTeachers.map((t) =>
        t.classId === assignedClassId ? { ...t, classId: '' } : t
      );
      const cls = state.classes.find((c) => c.id === assignedClassId);
      if (cls) {
        cls.homeroomTeacher = created.name;
      }
    }
    state.homeroomTeachers.push(created);
    writeDb(state, ['master']);
    return res.status(201).json(created);
  });

  app.put('/api/homeroom-teachers/:id', (req, res) => {
    const state = readDb();
    const idx = state.homeroomTeachers.findIndex((t) => t.id === req.params.id);
    if (idx === -1) return res.status(404).json({ error: 'Data wali kelas tidak ditemukan.' });
    const updated: HomeroomTeacher = {
      ...state.homeroomTeachers[idx],
      ...req.body,
      id: req.params.id,
    };
    if (updated.classId) {
      state.homeroomTeachers = state.homeroomTeachers.map((t) =>
        t.id !== req.params.id && t.classId === updated.classId ? { ...t, classId: '' } : t
      );
      const cls = state.classes.find((c) => c.id === updated.classId);
      if (cls) {
        cls.homeroomTeacher = updated.name;
      }
    }
    state.homeroomTeachers[idx] = updated;
    writeDb(state, ['master']);
    return res.json(updated);
  });

  app.delete('/api/homeroom-teachers/:id', (req, res) => {
    const state = readDb();
    const target = state.homeroomTeachers.find((t) => t.id === req.params.id);
    if (target) {
      archiveDeletedItem({
        entityType: 'homeroom_teacher',
        categoryLabel: 'Wali Kelas',
        title: target.name,
        detail: `NIP: ${target.nip || '-'} · Mapel: ${target.subjectSpecialty || 'Umum'}`,
        itemCount: 1,
        deletedBy: getActorName(req),
        payload: { teacher: target },
      });
      if (target.classId) {
        state.classes = state.classes.map((c) =>
          c.id === target.classId && c.homeroomTeacher === target.name ? { ...c, homeroomTeacher: '' } : c
        );
      }
    }
    state.homeroomTeachers = state.homeroomTeachers.filter((t) => t.id !== req.params.id);
    writeDb(state, ['master']);
    return res.json({ ok: true });
  });

  app.delete('/api/homeroom-teachers', (req, res) => {
    const state = readDb();
    const deletedCount = state.homeroomTeachers.length;
    if (deletedCount > 0) {
      const classTeacherLinks = state.classes
        .filter((c) => c.homeroomTeacher)
        .map((c) => ({ classId: c.id, homeroomTeacher: c.homeroomTeacher }));
      archiveDeletedItem({
        entityType: 'homeroom_teachers_bulk',
        categoryLabel: 'Wali Kelas (Massal)',
        title: `Hapus Semua Data Wali Kelas (${deletedCount} guru)`,
        detail: `${deletedCount} data wali kelas dihapus sekaligus`,
        itemCount: deletedCount,
        deletedBy: getActorName(req),
        payload: {
          teachers: state.homeroomTeachers,
          classTeacherLinks,
        },
      });
    }
    state.homeroomTeachers = [];
    state.classes = state.classes.map((c) => ({ ...c, homeroomTeacher: '' }));
    writeDb(state, ['master']);
    return res.json({ ok: true, deletedCount });
  });

  app.post('/api/homeroom-teachers/bulk', (req, res) => {
    const state = readDb();
    const { records } = req.body as {
      records?: Array<{
        nip?: string;
        name: string;
        subjectSpecialty?: string;
        phone?: string;
        email?: string;
        classId?: string;
        status?: 'Aktif' | 'Nonaktif';
      }>;
    };
    if (!Array.isArray(records) || records.length === 0) {
      return res.status(400).json({ error: 'Data impor wali kelas kosong atau tidak valid.' });
    }

    let createdCount = 0;
    let updatedCount = 0;

    for (const incoming of records) {
      const cleanName = String(incoming.name || '').trim();
      if (!cleanName) continue;

      const cleanNip = String(incoming.nip || '-').trim() || '-';
      const assignedClassId =
        incoming.classId && state.classes.some((c) => c.id === incoming.classId)
          ? String(incoming.classId)
          : '';
      const cleanStatus: 'Aktif' | 'Nonaktif' =
        incoming.status === 'Nonaktif' ? 'Nonaktif' : 'Aktif';

      const existingIdx = state.homeroomTeachers.findIndex((t) => {
        if (cleanNip !== '-' && t.nip.trim().toLowerCase() === cleanNip.toLowerCase()) {
          return true;
        }
        return t.name.trim().toLowerCase() === cleanName.toLowerCase();
      });

      const targetId =
        existingIdx >= 0 ? state.homeroomTeachers[existingIdx].id : uid('wk');

      if (assignedClassId) {
        state.homeroomTeachers = state.homeroomTeachers.map((t) =>
          t.id !== targetId && t.classId === assignedClassId ? { ...t, classId: '' } : t
        );
        const cls = state.classes.find((c) => c.id === assignedClassId);
        if (cls) {
          cls.homeroomTeacher = cleanName;
        }
      }

      const nextRecord: HomeroomTeacher = {
        id: targetId,
        nip: cleanNip,
        name: cleanName,
        subjectSpecialty: String(incoming.subjectSpecialty || 'Umum').trim() || 'Umum',
        phone: String(incoming.phone || '-').trim() || '-',
        email: String(incoming.email || '-').trim() || '-',
        classId:
          assignedClassId ||
          (existingIdx >= 0 ? state.homeroomTeachers[existingIdx].classId : ''),
        status: cleanStatus,
      };

      if (existingIdx >= 0) {
        state.homeroomTeachers[existingIdx] = nextRecord;
        updatedCount += 1;
      } else {
        state.homeroomTeachers.push(nextRecord);
        createdCount += 1;
      }
    }

    writeDb(state, ['master']);
    return res.status(201).json({
      ok: true,
      createdCount,
      updatedCount,
      total: createdCount + updatedCount,
    });
  });

  // --- CLASSES ---
  app.post('/api/classes', (req, res) => {
    const state = readDb();
    const { name, gradeLevel, homeroomTeacher, academicYear, capacity } = req.body;
    const cleanName = String(name || '').trim();
    if (!cleanName) {
      return res.status(400).json({ error: 'Nama kelas wajib diisi.' });
    }
    const created: ClassRoom = {
      id: uid('cls'),
      name: cleanName,
      gradeLevel: String(gradeLevel || 'Kelas X').trim(),
      homeroomTeacher: String(homeroomTeacher || '').trim(),
      academicYear: String(academicYear || '2026/2027').trim(),
      capacity: Number(capacity) || 32,
    };
    state.classes.push(created);
    writeDb(state, ['master']);
    return res.status(201).json(created);
  });

  app.post('/api/classes/bulk', (req, res) => {
    const state = readDb();
    const { records } = req.body as {
      records?: Array<{
        name: string;
        gradeLevel?: string;
        homeroomTeacher?: string;
        academicYear?: string;
        capacity?: number;
      }>;
    };
    if (!Array.isArray(records) || records.length === 0) {
      return res.status(400).json({ error: 'Data impor kelas kosong atau tidak valid.' });
    }

    const normText = (v: unknown) =>
      String(v ?? '')
        .trim()
        .toLowerCase()
        .replace(/\s+/g, ' ');

    let createdCount = 0;
    let updatedCount = 0;

    for (const incoming of records) {
      const cleanName = String(incoming.name || '').trim();
      if (!cleanName) continue;

      const cleanGrade = String(incoming.gradeLevel || 'Kelas X').trim() || 'Kelas X';
      const cleanYear = String(incoming.academicYear || '2026/2027').trim() || '2026/2027';
      const parsedCap = Number(incoming.capacity);
      const cleanCapacity =
        Number.isFinite(parsedCap) && parsedCap > 0
          ? Math.min(60, Math.max(1, Math.round(parsedCap)))
          : 32;
      const incomingTeacher =
        incoming.homeroomTeacher !== undefined ? String(incoming.homeroomTeacher || '').trim() : undefined;

      const existingIdx = state.classes.findIndex(
        (c) =>
          normText(c.name) === normText(cleanName) &&
          normText(c.academicYear) === normText(cleanYear)
      );

      if (existingIdx >= 0) {
        const prev = state.classes[existingIdx];
        state.classes[existingIdx] = {
          ...prev,
          name: cleanName,
          gradeLevel: cleanGrade,
          academicYear: cleanYear,
          capacity: cleanCapacity,
          homeroomTeacher:
            incomingTeacher !== undefined && incomingTeacher !== ''
              ? incomingTeacher
              : prev.homeroomTeacher,
        };
        updatedCount += 1;
      } else {
        state.classes.push({
          id: uid('cls'),
          name: cleanName,
          gradeLevel: cleanGrade,
          homeroomTeacher: incomingTeacher || '',
          academicYear: cleanYear,
          capacity: cleanCapacity,
        });
        createdCount += 1;
      }
    }

    writeDb(state, ['master']);
    return res.status(201).json({
      ok: true,
      createdCount,
      updatedCount,
      total: createdCount + updatedCount,
    });
  });

  app.put('/api/classes/:id', (req, res) => {
    const state = readDb();
    const idx = state.classes.findIndex((c) => c.id === req.params.id);
    if (idx === -1) return res.status(404).json({ error: 'Kelas tidak ditemukan.' });
    state.classes[idx] = { ...state.classes[idx], ...req.body, id: req.params.id };
    writeDb(state, ['master']);
    return res.json(state.classes[idx]);
  });

  app.delete('/api/classes/:id', (req, res) => {
    const state = readDb();
    const targetClass = state.classes.find((c) => c.id === req.params.id);
    if (targetClass) {
      const students = state.students.filter((s) => s.classId === req.params.id);
      const absences = state.absences.filter((a) => a.classId === req.params.id);
      const fullAttendance = state.fullAttendance.filter((f) => f.classId === req.params.id);
      const truancies = (state.truancies || []).filter((t) => t.classId === req.params.id);
      const grades = state.grades.filter((g) => g.classId === req.params.id);
      const katrolConfigs = state.katrolConfigs.filter((k) => k.classId === req.params.id);
      const disciplineRecords = state.disciplineRecords.filter((d) => d.classId === req.params.id);
      const stsScores = state.stsScores.filter((r) => r.classId === req.params.id);
      const stsAttendance = state.stsAttendance.filter((a) => a.classId === req.params.id);
      const semesterScores = (state.semesterScores || []).filter((r) => r.classId === req.params.id);
      const tkaScores = (state.tkaScores || []).filter((r) => r.classId === req.params.id);
      const homeroomTeacherIds = state.homeroomTeachers
        .filter((t) => t.classId === req.params.id)
        .map((t) => t.id);
      const userLinks = state.users
        .filter((u) => u.classId === req.params.id)
        .map((u) => ({ id: u.id, classId: u.classId, studentId: u.studentId }));

      archiveDeletedItem({
        entityType: 'class',
        categoryLabel: 'Data Kelas',
        title: `Kelas ${targetClass.name} (${targetClass.gradeLevel})`,
        detail: `${students.length} siswa · ${absences.length} absensi · ${grades.length} nilai terkait ikut diarsipkan`,
        itemCount: 1 + students.length,
        deletedBy: getActorName(req),
        payload: {
          classroom: targetClass,
          students,
          absences,
          fullAttendance,
          truancies,
          grades,
          katrolConfigs,
          disciplineRecords,
          stsScores,
          stsAttendance,
          semesterScores,
          tkaScores,
          homeroomTeacherIds,
          userLinks,
        },
      });
    }

    state.classes = state.classes.filter((c) => c.id !== req.params.id);
    state.homeroomTeachers = state.homeroomTeachers.map((t) =>
      t.classId === req.params.id ? { ...t, classId: '' } : t
    );
    state.users = state.users.map((u) =>
      u.classId === req.params.id ? { ...u, classId: undefined, studentId: undefined } : u
    );
    state.students = state.students.filter((s) => s.classId !== req.params.id);
    state.absences = state.absences.filter((a) => a.classId !== req.params.id);
    state.fullAttendance = state.fullAttendance.filter((f) => f.classId !== req.params.id);
    state.truancies = (state.truancies || []).filter((t) => t.classId !== req.params.id);
    state.grades = state.grades.filter((g) => g.classId !== req.params.id);
    state.katrolConfigs = state.katrolConfigs.filter((k) => k.classId !== req.params.id);
    state.disciplineRecords = state.disciplineRecords.filter((d) => d.classId !== req.params.id);
    state.stsScores = state.stsScores.filter((r) => r.classId !== req.params.id);
    state.stsAttendance = state.stsAttendance.filter((a) => a.classId !== req.params.id);
    state.semesterScores = (state.semesterScores || []).filter((r) => r.classId !== req.params.id);
    state.tkaScores = (state.tkaScores || []).filter((r) => r.classId !== req.params.id);
    writeDb(state, ['master', 'attendance', 'grades', 'learning', 'sts']);
    return res.json({ ok: true });
  });

  app.delete('/api/classes', (req, res) => {
    const state = readDb();
    const deletedCount = state.classes.length;
    if (deletedCount > 0) {
      const homeroomTeacherLinks = state.homeroomTeachers
        .filter((t) => t.classId)
        .map((t) => ({ id: t.id, classId: t.classId }));
      const userLinks = state.users
        .filter((u) => u.classId || u.studentId)
        .map((u) => ({ id: u.id, classId: u.classId, studentId: u.studentId }));

      archiveDeletedItem({
        entityType: 'classes_bulk',
        categoryLabel: 'Data Kelas (Massal)',
        title: `Hapus Semua Data Kelas (${deletedCount} kelas)`,
        detail: `${deletedCount} kelas & ${state.students.length} data siswa terkait diarsipkan`,
        itemCount: deletedCount + state.students.length,
        deletedBy: getActorName(req),
        payload: {
          classes: state.classes,
          students: state.students,
          absences: state.absences,
          fullAttendance: state.fullAttendance,
          truancies: state.truancies || [],
          grades: state.grades,
          katrolConfigs: state.katrolConfigs,
          disciplineRecords: state.disciplineRecords,
          stsScores: state.stsScores,
          stsAttendance: state.stsAttendance,
          semesterScores: state.semesterScores || [],
          tkaScores: state.tkaScores || [],
          homeroomTeacherLinks,
          userLinks,
        },
      });
    }

    state.classes = [];
    state.homeroomTeachers = state.homeroomTeachers.map((t) => ({ ...t, classId: '' }));
    state.users = state.users.map((u) => ({ ...u, classId: undefined, studentId: undefined }));
    state.students = [];
    state.absences = [];
    state.fullAttendance = [];
    state.truancies = [];
    state.grades = [];
    state.katrolConfigs = [];
    state.disciplineRecords = [];
    state.stsScores = [];
    state.stsAttendance = [];
    state.semesterScores = [];
    state.tkaScores = [];
    writeDb(state, ['master', 'attendance', 'grades', 'learning', 'sts']);
    return res.json({ ok: true, deletedCount });
  });

  // --- STUDENTS ---
  app.post('/api/students', (req, res) => {
    const state = readDb();
    const { nis, nisn, name, classId, gender, parentPhone, status } = req.body;
    if (!nis || !name || !classId) {
      return res.status(400).json({ error: 'NIS, nama siswa, dan kelas wajib diisi.' });
    }
    const created: Student = {
      id: uid('stu'),
      nis: String(nis).trim(),
      nisn: String(nisn || '').trim(),
      name: String(name).trim(),
      classId: String(classId),
      gender: gender === 'P' ? 'P' : 'L',
      parentPhone: String(parentPhone || '-').trim(),
      status: status === 'Pindah' || status === 'Lulus' ? status : 'Aktif',
    };
    state.students.push(created);
    writeDb(state, ['master']);
    return res.status(201).json(created);
  });

  app.put('/api/students/:id', (req, res) => {
    const state = readDb();
    const idx = state.students.findIndex((s) => s.id === req.params.id);
    if (idx === -1) return res.status(404).json({ error: 'Siswa tidak ditemukan.' });
    const nextNisn =
      req.body.nisn !== undefined
        ? String(req.body.nisn || '').trim()
        : state.students[idx].nisn;
    state.students[idx] = {
      ...state.students[idx],
      ...req.body,
      nisn: nextNisn,
      id: req.params.id,
    };
    writeDb(state, ['master']);
    return res.json(state.students[idx]);
  });

  app.delete('/api/students/:id', (req, res) => {
    const state = readDb();
    const targetStudent = state.students.find((s) => s.id === req.params.id);
    if (targetStudent) {
      const absences = state.absences.filter((a) => a.studentId === req.params.id);
      const truancies = (state.truancies || []).filter((t) => t.studentId === req.params.id);
      const grades = state.grades.filter((g) => g.studentId === req.params.id);
      const disciplineRecords = state.disciplineRecords.filter((d) => d.studentId === req.params.id);
      const stsScores = state.stsScores.filter((r) => r.studentId === req.params.id);
      const stsAttendance = state.stsAttendance.filter((a) => a.studentId === req.params.id);
      const semesterScores = (state.semesterScores || []).filter((r) => r.studentId === req.params.id);
      const tkaScores = (state.tkaScores || []).filter((r) => r.studentId === req.params.id);
      const userLinks = state.users
        .filter((u) => u.studentId === req.params.id)
        .map((u) => ({ id: u.id, studentId: u.studentId }));
      const clsName = state.classes.find((c) => c.id === targetStudent.classId)?.name || targetStudent.classId;
      archiveDeletedItem({
        entityType: 'student',
        categoryLabel: 'Data Siswa',
        title: `${targetStudent.name} (NIS ${targetStudent.nis})`,
        detail: `Kelas ${clsName} · ${absences.length} absensi & ${grades.length} nilai ikut diarsipkan`,
        itemCount: 1,
        deletedBy: getActorName(req),
        payload: {
          student: targetStudent,
          absences,
          truancies,
          grades,
          disciplineRecords,
          stsScores,
          stsAttendance,
          semesterScores,
          tkaScores,
          userLinks,
        },
      });
    }

    state.students = state.students.filter((s) => s.id !== req.params.id);
    state.users = state.users.map((u) => (u.studentId === req.params.id ? { ...u, studentId: undefined } : u));
    state.absences = state.absences.filter((a) => a.studentId !== req.params.id);
    state.truancies = (state.truancies || []).filter((t) => t.studentId !== req.params.id);
    state.grades = state.grades.filter((g) => g.studentId !== req.params.id);
    state.disciplineRecords = state.disciplineRecords.filter((d) => d.studentId !== req.params.id);
    state.stsScores = state.stsScores.filter((r) => r.studentId !== req.params.id);
    state.stsAttendance = state.stsAttendance.filter((a) => a.studentId !== req.params.id);
    state.semesterScores = (state.semesterScores || []).filter((r) => r.studentId !== req.params.id);
    state.tkaScores = (state.tkaScores || []).filter((r) => r.studentId !== req.params.id);
    writeDb(state, ['master', 'attendance', 'grades', 'learning', 'sts']);
    return res.json({ ok: true });
  });

  app.delete('/api/students', (req, res) => {
    const state = readDb();
    const deletedCount = state.students.length;
    if (deletedCount > 0) {
      const userLinks = state.users
        .filter((u) => u.studentId)
        .map((u) => ({ id: u.id, studentId: u.studentId }));
      archiveDeletedItem({
        entityType: 'students_bulk',
        categoryLabel: 'Data Siswa (Massal)',
        title: `Hapus Semua Data Siswa (${deletedCount} siswa)`,
        detail: `${deletedCount} siswa beserta seluruh catatan absensi, nilai & kedisiplinan diarsipkan`,
        itemCount: deletedCount,
        deletedBy: getActorName(req),
        payload: {
          students: state.students,
          absences: state.absences,
          truancies: state.truancies || [],
          grades: state.grades,
          disciplineRecords: state.disciplineRecords,
          stsScores: state.stsScores,
          stsAttendance: state.stsAttendance,
          semesterScores: state.semesterScores || [],
          tkaScores: state.tkaScores || [],
          userLinks,
        },
      });
    }
    state.students = [];
    state.users = state.users.map((u) => ({ ...u, studentId: undefined }));
    state.absences = [];
    state.truancies = [];
    state.grades = [];
    state.disciplineRecords = [];
    state.stsScores = [];
    state.stsAttendance = [];
    state.semesterScores = [];
    state.tkaScores = [];
    writeDb(state, ['master', 'attendance', 'grades', 'learning', 'sts']);
    return res.json({ ok: true, deletedCount });
  });

  app.post('/api/students/bulk', (req, res) => {
    const state = readDb();
    const { records } = req.body as {
      records?: Array<{
        nis: string;
        nisn?: string;
        name: string;
        classId: string;
        gender?: 'L' | 'P';
        parentPhone?: string;
        status?: 'Aktif' | 'Pindah' | 'Lulus';
      }>;
    };
    if (!Array.isArray(records) || records.length === 0) {
      return res.status(400).json({ error: 'Data impor siswa kosong atau tidak valid.' });
    }

    let createdCount = 0;
    let updatedCount = 0;

    for (const incoming of records) {
      const cleanNis = String(incoming.nis || '').trim();
      const cleanNisn =
        incoming.nisn !== undefined ? String(incoming.nisn || '').trim() : undefined;
      const cleanName = String(incoming.name || '').trim();
      const cleanClassId = String(incoming.classId || '').trim();
      if (!cleanNis || !cleanName || !state.classes.some((c) => c.id === cleanClassId)) {
        continue;
      }

      const cleanGender: 'L' | 'P' = incoming.gender === 'P' ? 'P' : 'L';
      const cleanStatus: 'Aktif' | 'Pindah' | 'Lulus' =
        incoming.status === 'Pindah' || incoming.status === 'Lulus'
          ? incoming.status
          : 'Aktif';
      const cleanPhone = String(incoming.parentPhone || '-').trim() || '-';

      const existingIdx = state.students.findIndex(
        (s) => s.nis.trim().toLowerCase() === cleanNis.toLowerCase()
      );

      if (existingIdx >= 0) {
        state.students[existingIdx] = {
          ...state.students[existingIdx],
          nis: cleanNis,
          nisn: cleanNisn !== undefined ? cleanNisn : state.students[existingIdx].nisn,
          name: cleanName,
          classId: cleanClassId,
          gender: cleanGender,
          parentPhone: cleanPhone,
          status: cleanStatus,
        };
        updatedCount += 1;
      } else {
        state.students.push({
          id: uid('stu'),
          nis: cleanNis,
          nisn: cleanNisn || '',
          name: cleanName,
          classId: cleanClassId,
          gender: cleanGender,
          parentPhone: cleanPhone,
          status: cleanStatus,
        });
        createdCount += 1;
      }
    }

    writeDb(state, ['master']);
    return res.status(201).json({
      ok: true,
      createdCount,
      updatedCount,
      total: createdCount + updatedCount,
    });
  });

  // --- AUTH & USERS ---
  app.post('/api/auth/login', (req, res) => {
    const state = readDb();
    if (!state.users || state.users.length === 0) {
      state.users = [
        { id: 'usr-1', username: 'admin', password: 'admin', name: 'Administrator Sistem', role: 'admin' },
        { id: 'usr-2', username: 'guru', password: 'guru123', name: 'Ahmad Fauzi, M.Si.', role: 'guru' },
        {
          id: 'usr-4',
          username: 'sekretaris',
          password: 'sekretaris123',
          name: 'Sekretaris Kelas',
          role: 'sekretaris',
          allowedMenus: ['dashboard', 'siswa', 'absensi-ketidakhadiran', 'kedisiplinan-point', 'materi'],
        },
      ];
      writeDb(state, ['master']);
    }
    const { username, password } = req.body;
    const found = state.users.find(
      (u) =>
        u.username.trim().toLowerCase() === String(username || '').trim().toLowerCase() &&
        (u.password === undefined || u.password === '' || u.password === String(password || ''))
    );
    if (!found) {
      return res.status(401).json({ error: 'Username atau password salah.' });
    }
    return res.json({ ok: true, user: found });
  });

  app.get('/api/users', (req, res) => {
    const state = readDb();
    if (!state.users) state.users = [];
    return res.json(state.users);
  });

  app.post('/api/users', (req, res) => {
    const state = readDb();
    if (!state.users) state.users = [];
    const { username, password, name, role, studentId, classId, allowedMenus, lockLoginSelection } = req.body;
    const cleanUsername = String(username || '').trim();
    const cleanName = String(name || '').trim();
    if (!cleanUsername || !cleanName || !role) {
      return res.status(400).json({ error: 'Username, nama, dan peran (role) wajib diisi.' });
    }
    const duplicate = state.users.some(
      (u) => u.username.trim().toLowerCase() === cleanUsername.toLowerCase()
    );
    if (duplicate) {
      return res.status(400).json({ error: `Username "${cleanUsername}" sudah digunakan.` });
    }
    const nextRole =
      role === 'admin' || role === 'siswa' || role === 'sekretaris' ? role : 'guru';
    const created: UserAccount = {
      id: uid('usr'),
      username: cleanUsername,
      password:
        password !== undefined
          ? String(password).trim() || (nextRole === 'siswa' ? '' : '123456')
          : '123456',
      name: cleanName,
      role: nextRole,
      studentId: nextRole === 'siswa' && studentId ? String(studentId) : undefined,
      classId:
        (nextRole === 'siswa' || nextRole === 'sekretaris') && classId
          ? String(classId)
          : undefined,
      ...(nextRole === 'siswa'
        ? { lockLoginSelection: Boolean(lockLoginSelection) }
        : nextRole === 'sekretaris'
        ? { lockLoginSelection: Boolean(classId && lockLoginSelection) }
        : {}),
      allowedMenus:
        nextRole !== 'admin' && Array.isArray(allowedMenus)
          ? ensureDashboardMenu(allowedMenus)
          : undefined,
    };
    state.users.push(created);
    writeDb(state, ['master']);
    return res.status(201).json(created);
  });

  app.put('/api/users/:id', (req, res) => {
    const state = readDb();
    if (!state.users) state.users = [];
    const idx = state.users.findIndex((u) => u.id === req.params.id);
    if (idx === -1) return res.status(404).json({ error: 'Pengguna tidak ditemukan.' });

    const prev = state.users[idx];
    const cleanUsername =
      req.body.username !== undefined ? String(req.body.username).trim() : prev.username;
    const cleanName = req.body.name !== undefined ? String(req.body.name).trim() : prev.name;
    if (!cleanUsername || !cleanName) {
      return res.status(400).json({ error: 'Username dan nama lengkap wajib diisi.' });
    }
    const duplicate = state.users.some(
      (u) =>
        u.id !== req.params.id &&
        u.username.trim().toLowerCase() === cleanUsername.toLowerCase()
    );
    if (duplicate) {
      return res.status(400).json({ error: `Username "${cleanUsername}" sudah digunakan.` });
    }

    const nextRole =
      req.body.role === 'admin' ||
      req.body.role === 'guru' ||
      req.body.role === 'sekretaris' ||
      req.body.role === 'siswa'
        ? req.body.role
        : prev.role;

    const nextPassword =
      req.body.password !== undefined && String(req.body.password).trim() !== ''
        ? String(req.body.password).trim()
        : prev.password;

    const nextClassId =
      nextRole !== 'siswa' && nextRole !== 'sekretaris'
        ? undefined
        : req.body.classId === null || req.body.classId === ''
        ? undefined
        : req.body.classId !== undefined
        ? String(req.body.classId)
        : prev.classId;

    const nextStudentId =
      nextRole !== 'siswa'
        ? undefined
        : req.body.studentId === null || req.body.studentId === ''
        ? undefined
        : req.body.studentId !== undefined
        ? String(req.body.studentId)
        : prev.studentId;

    const nextAllowedMenus =
      nextRole === 'admin'
        ? undefined
        : req.body.allowedMenus === null
        ? undefined
        : Array.isArray(req.body.allowedMenus)
        ? ensureDashboardMenu(req.body.allowedMenus)
        : Array.isArray(prev.allowedMenus)
        ? ensureDashboardMenu(prev.allowedMenus)
        : prev.allowedMenus;

    const nextLockLoginSelection =
      nextRole === 'siswa'
        ? req.body.lockLoginSelection !== undefined
          ? Boolean(req.body.lockLoginSelection)
          : Boolean(prev.lockLoginSelection)
        : nextRole === 'sekretaris'
        ? nextClassId
          ? req.body.lockLoginSelection !== undefined
            ? Boolean(req.body.lockLoginSelection)
            : Boolean(prev.lockLoginSelection)
          : false
        : undefined;

    const updated: UserAccount = {
      ...prev,
      username: cleanUsername,
      password: nextPassword,
      name: cleanName,
      role: nextRole,
      id: req.params.id,
    };
    if (nextClassId) {
      updated.classId = nextClassId;
    } else {
      delete updated.classId;
    }
    if (nextStudentId) {
      updated.studentId = nextStudentId;
    } else {
      delete updated.studentId;
    }
    if (nextLockLoginSelection !== undefined) {
      updated.lockLoginSelection = nextLockLoginSelection;
    } else {
      delete updated.lockLoginSelection;
    }
    if (nextAllowedMenus !== undefined) {
      updated.allowedMenus = nextAllowedMenus;
    } else {
      delete updated.allowedMenus;
    }

    state.users[idx] = updated;
    writeDb(state, ['master']);
    return res.json(updated);
  });

  app.delete('/api/users/:id', (req, res) => {
    const state = readDb();
    if (!state.users) state.users = [];
    const target = state.users.find((u) => u.id === req.params.id);
    if (!target) {
      return res.status(404).json({ error: 'Pengguna tidak ditemukan.' });
    }
    if (target.role === 'admin') {
      const adminCount = state.users.filter((u) => u.role === 'admin').length;
      if (adminCount <= 1) {
        return res.status(400).json({ error: 'Minimal harus tersisa satu akun Admin.' });
      }
    }
    archiveDeletedItem({
      entityType: 'user',
      categoryLabel: 'Akun Pengguna',
      title: `${target.name} (@${target.username})`,
      detail: `Peran: ${target.role}`,
      itemCount: 1,
      deletedBy: getActorName(req),
      payload: { user: target },
    });
    state.users = state.users.filter((u) => u.id !== req.params.id);
    writeDb(state, ['master']);
    return res.json({ ok: true });
  });

  // --- ABSENCES (Hanya Sakit, Izin, Alpha) ---
  app.post('/api/absences', (req, res) => {
    const state = readDb();
    const { date, classId, studentId, status, note, replaceId } = req.body;
    if (!date || !classId || !studentId || !['Sakit', 'Izin', 'Alpha'].includes(status)) {
      return res.status(400).json({ error: 'Data absensi tidak valid. Status harus Sakit, Izin, atau Alpha.' });
    }
    // Remove fullAttendance flag for same class+date if an absence is logged
    state.fullAttendance = state.fullAttendance.filter(
      (f) => !(f.classId === classId && f.date === date)
    );
    const existingIdx = state.absences.findIndex(
      (a) =>
        (replaceId && a.id === replaceId) ||
        (a.studentId === studentId && a.date === date)
    );
    const preservedId = existingIdx >= 0 ? state.absences[existingIdx].id : uid('abs');
    // Remove all previous records matching replaceId or same student+date so old data is overwritten cleanly
    state.absences = state.absences.filter(
      (a) =>
        !(replaceId && a.id === replaceId) &&
        !(a.studentId === studentId && a.date === date)
    );
    const record: AbsenceRecord = {
      id: preservedId,
      date: String(date),
      classId: String(classId),
      studentId: String(studentId),
      status,
      note: String(note || '').trim(),
      createdAt: new Date().toISOString(),
    };
    state.absences.unshift(record);
    writeDb(state, ['attendance']);
    return res.status(201).json(record);
  });

  app.delete('/api/absences/:id', (req, res) => {
    const state = readDb();
    const target = state.absences.find((a) => a.id === req.params.id);
    if (target) {
      const stuName = state.students.find((s) => s.id === target.studentId)?.name || target.studentId;
      const clsName = state.classes.find((c) => c.id === target.classId)?.name || target.classId;
      archiveDeletedItem({
        entityType: 'absence',
        categoryLabel: 'Absensi (S/I/A)',
        title: `${stuName} — ${target.status}`,
        detail: `Tanggal ${target.date} · Kelas ${clsName}${target.note ? ` · ${target.note}` : ''}`,
        itemCount: 1,
        deletedBy: getActorName(req),
        payload: { absence: target },
      });
    }
    state.absences = state.absences.filter((a) => a.id !== req.params.id);
    writeDb(state, ['attendance']);
    return res.json({ ok: true });
  });

  app.delete('/api/absences', (req, res) => {
    const state = readDb();
    const deletedCount = state.absences.length;
    if (deletedCount > 0) {
      archiveDeletedItem({
        entityType: 'absences_bulk',
        categoryLabel: 'Absensi (Massal)',
        title: `Hapus Semua Data Ketidakhadiran (${deletedCount} catatan)`,
        detail: `${deletedCount} catatan Sakit / Izin / Alpha dihapus sekaligus`,
        itemCount: deletedCount,
        deletedBy: getActorName(req),
        payload: { absences: state.absences },
      });
    }
    state.absences = [];
    writeDb(state, ['attendance']);
    return res.json({ ok: true, deletedCount });
  });

  // --- FULL ATTENDANCE (Kelas Masuk Semua / Nihil) ---
  app.post('/api/full-attendance', (req, res) => {
    const state = readDb();
    const { date, classId, note, recordedBy, replaceId } = req.body;
    if (!date || !classId) {
      return res.status(400).json({ error: 'Tanggal dan kelas wajib diisi.' });
    }
    // Directly overwrite any existing Sakit/Izin/Alpha records for the same class+date
    state.absences = state.absences.filter(
      (a) => !(a.classId === classId && a.date === date)
    );
    const totalStudents = state.students.filter(
      (s) => s.classId === classId && s.status === 'Aktif'
    ).length;
    const cls = state.classes.find((c) => c.id === classId);
    const existingIdx = state.fullAttendance.findIndex(
      (f) =>
        (replaceId && f.id === replaceId) ||
        (f.classId === classId && f.date === date)
    );
    const preservedId = existingIdx >= 0 ? state.fullAttendance[existingIdx].id : uid('full');
    state.fullAttendance = state.fullAttendance.filter(
      (f) =>
        !(replaceId && f.id === replaceId) &&
        !(f.classId === classId && f.date === date)
    );
    const record: FullAttendanceRecord = {
      id: preservedId,
      date: String(date),
      classId: String(classId),
      totalStudents,
      note: String(note || 'Seluruh siswa hadir 100% (Nihil ketidakhadiran)').trim(),
      recordedBy: String(recordedBy || cls?.homeroomTeacher || 'Guru Piket').trim(),
      createdAt: new Date().toISOString(),
    };
    state.fullAttendance.unshift(record);
    writeDb(state, ['attendance']);
    return res.status(201).json(record);
  });

  app.delete('/api/full-attendance/:id', (req, res) => {
    const state = readDb();
    const target = state.fullAttendance.find((f) => f.id === req.params.id);
    if (target) {
      const clsName = state.classes.find((c) => c.id === target.classId)?.name || target.classId;
      archiveDeletedItem({
        entityType: 'full_attendance',
        categoryLabel: 'Kelas Masuk Semua',
        title: `Kelas ${clsName} — Nihil (${target.date})`,
        detail: `${target.totalStudents} siswa hadir · ${target.note || '-'}`,
        itemCount: 1,
        deletedBy: getActorName(req),
        payload: { fullAttendance: target },
      });
    }
    state.fullAttendance = state.fullAttendance.filter((f) => f.id !== req.params.id);
    writeDb(state, ['attendance']);
    return res.json({ ok: true });
  });

  app.delete('/api/full-attendance', (req, res) => {
    const state = readDb();
    const deletedCount = state.fullAttendance.length;
    if (deletedCount > 0) {
      archiveDeletedItem({
        entityType: 'full_attendance_bulk',
        categoryLabel: 'Kelas Masuk Semua (Massal)',
        title: `Hapus Semua Arsip Kelas Masuk Semua (${deletedCount} catatan)`,
        detail: `${deletedCount} catatan kelas nihil ketidakhadiran dihapus sekaligus`,
        itemCount: deletedCount,
        deletedBy: getActorName(req),
        payload: { fullAttendanceList: state.fullAttendance },
      });
    }
    state.fullAttendance = [];
    writeDb(state, ['attendance']);
    return res.json({ ok: true, deletedCount });
  });

  // --- TRUANCIES (Siswa Mbolos) ---
  app.post('/api/truancies', (req, res) => {
    const state = readDb();
    const { date, classId, studentId, hourSlot, subject, note, recordedBy, replaceId } = req.body;
    const cleanDate = String(date || '').trim();
    const cleanClassId = String(classId || '').trim();
    const cleanStudentId = String(studentId || '').trim();
    const cleanHourSlot = String(hourSlot || '').trim();
    if (!cleanDate || !cleanClassId || !cleanStudentId || !cleanHourSlot) {
      return res.status(400).json({ error: 'Tanggal, kelas, siswa, dan jam pelajaran wajib diisi.' });
    }
    const existingList = state.truancies || [];
    const existingIdx = existingList.findIndex(
      (t) =>
        (replaceId && t.id === replaceId) ||
        (t.studentId === cleanStudentId &&
          t.date === cleanDate &&
          t.hourSlot.toLowerCase() === cleanHourSlot.toLowerCase())
    );
    const preservedId = existingIdx >= 0 ? existingList[existingIdx].id : uid('tru');
    state.truancies = existingList.filter(
      (t) =>
        !(replaceId && t.id === replaceId) &&
        !(
          t.studentId === cleanStudentId &&
          t.date === cleanDate &&
          t.hourSlot.toLowerCase() === cleanHourSlot.toLowerCase()
        )
    );
    const record: TruancyRecord = {
      id: preservedId,
      date: cleanDate,
      classId: cleanClassId,
      studentId: cleanStudentId,
      hourSlot: cleanHourSlot,
      subject: String(subject || '').trim(),
      note: String(note || '').trim(),
      recordedBy: String(recordedBy || getActorName(req) || 'Guru Piket').trim(),
      createdAt: new Date().toISOString(),
    };
    state.truancies.unshift(record);
    writeDb(state, ['attendance']);
    return res.status(201).json(record);
  });

  app.delete('/api/truancies/:id', (req, res) => {
    const state = readDb();
    const existingList = state.truancies || [];
    const target = existingList.find((t) => t.id === req.params.id);
    if (target) {
      const stuName = state.students.find((s) => s.id === target.studentId)?.name || target.studentId;
      const clsName = state.classes.find((c) => c.id === target.classId)?.name || target.classId;
      archiveDeletedItem({
        entityType: 'truancy',
        categoryLabel: 'Siswa Mbolos',
        title: `${stuName} — ${target.hourSlot}`,
        detail: `Tanggal ${target.date} · Kelas ${clsName}${target.subject ? ` · ${target.subject}` : ''}${target.note ? ` · ${target.note}` : ''}`,
        itemCount: 1,
        deletedBy: getActorName(req),
        payload: { truancy: target },
      });
    }
    state.truancies = existingList.filter((t) => t.id !== req.params.id);
    writeDb(state, ['attendance']);
    return res.json({ ok: true });
  });

  app.delete('/api/truancies', (req, res) => {
    const state = readDb();
    const existingList = state.truancies || [];
    const deletedCount = existingList.length;
    if (deletedCount > 0) {
      archiveDeletedItem({
        entityType: 'truancies_bulk',
        categoryLabel: 'Siswa Mbolos (Massal)',
        title: `Hapus Semua Catatan Siswa Mbolos (${deletedCount} catatan)`,
        detail: `${deletedCount} catatan siswa mbolos dihapus sekaligus`,
        itemCount: deletedCount,
        deletedBy: getActorName(req),
        payload: { truancies: existingList },
      });
    }
    state.truancies = [];
    writeDb(state, ['attendance']);
    return res.json({ ok: true, deletedCount });
  });

  // --- GRADES & KATROL CONFIG ---
  app.put('/api/grades/bulk', (req, res) => {
    const state = readDb();
    const { records } = req.body as { records: GradeRecord[] };
    if (!Array.isArray(records)) {
      return res.status(400).json({ error: 'Format data nilai tidak valid.' });
    }
    for (const incoming of records) {
      const id = `${incoming.classId}__${incoming.subject}__${incoming.studentId}`;
      const normalized: GradeRecord = {
        ...incoming,
        id,
        karakter:
          Array.isArray(incoming.karakter) && incoming.karakter.length === 3
            ? incoming.karakter
            : [null, null, null],
        updatedAt: new Date().toISOString(),
      };
      const idx = state.grades.findIndex((g) => g.id === id);
      if (idx >= 0) {
        state.grades[idx] = normalized;
      } else {
        state.grades.push(normalized);
      }
    }
    writeDb(state, ['grades']);
    return res.json({ ok: true, count: records.length });
  });

  app.put('/api/katrol', (req, res) => {
    const state = readDb();
    const config = req.body as KatrolConfig;
    if (!config?.classId || !config?.subject) {
      return res.status(400).json({ error: 'Kelas dan mata pelajaran wajib diisi.' });
    }
    const id = `${config.classId}__${config.subject}`;
    const normalized: KatrolConfig = {
      id,
      classId: config.classId,
      subject: config.subject,
      stsMin: Number(config.stsMin ?? 75),
      stsMax: Number(config.stsMax ?? 95),
      sasMin: Number(config.sasMin ?? 75),
      sasMax: Number(config.sasMax ?? 96),
      scaleBase: config.scaleBase === 'hundred' ? 'hundred' : 'class',
    };
    const idx = state.katrolConfigs.findIndex((k) => k.id === id);
    if (idx >= 0) {
      state.katrolConfigs[idx] = normalized;
    } else {
      state.katrolConfigs.push(normalized);
    }
    writeDb(state, ['grades']);
    return res.json(normalized);
  });

  // --- MATERIALS ---
  const ALLOWED_MATERIAL_TYPES = [
    'Modul',
    'Ringkasan',
    'Video',
    'Tautan',
    'Tugas / LKPD',
    'Video Penjelasan',
    'Latihan Soal',
  ] as const;

  const sanitizeMaterialUrl = (raw: unknown): { ok: boolean; url: string } => {
    const u = String(raw || '').trim();
    if (!u) return { ok: true, url: '' };
    try {
      const parsed = new URL(u);
      if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
        return { ok: false, url: '' };
      }
      return { ok: true, url: parsed.toString() };
    } catch {
      return { ok: false, url: '' };
    }
  };

  const normalizeMaterialTargets = (rawClassIds: unknown, rawClassId: unknown): { classId: string; classIds: string[] } => {
    const items: string[] = [];
    if (Array.isArray(rawClassIds)) {
      for (const v of rawClassIds) {
        const s = String(v ?? '').trim();
        if (s) items.push(s);
      }
    }
    if (items.length === 0 && rawClassId !== undefined && rawClassId !== null) {
      for (const part of String(rawClassId).split(',')) {
        const s = part.trim();
        if (s) items.push(s);
      }
    }
    const deduped = Array.from(new Set(items));
    if (deduped.length === 0 || deduped.includes('ALL')) {
      return { classId: 'ALL', classIds: ['ALL'] };
    }
    return { classId: deduped.join(','), classIds: deduped };
  };

  app.post('/api/materials', (req, res) => {
    const state = readDb();
    const { title, subject, classId, classIds, type, summary, content, resourceUrl, authorName, coverImage } = req.body;
    if (!title || !subject) {
      return res.status(400).json({ error: 'Judul materi dan mata pelajaran wajib diisi.' });
    }
    const cleanType = ALLOWED_MATERIAL_TYPES.includes(type) ? type : 'Modul';
    const urlCheck = sanitizeMaterialUrl(resourceUrl);
    if (!urlCheck.ok) {
      return res.status(400).json({ error: 'URL harus diawali http:// atau https:// dan berformat valid.' });
    }
    if ((cleanType === 'Video Penjelasan' || cleanType === 'Latihan Soal') && !urlCheck.url) {
      return res.status(400).json({ error: `URL tautan wajib diisi untuk ${cleanType}.` });
    }
    const targets = normalizeMaterialTargets(classIds, classId);
    const cleanCover = coverImage ? normalizeStoredMediaPath(coverImage) : '';
    const created: MaterialItem = {
      id: uid('mat'),
      title: String(title).trim(),
      subject: String(subject).trim(),
      classId: targets.classId,
      classIds: targets.classIds,
      type: cleanType,
      summary: String(summary || '').trim(),
      content: String(content || '').trim(),
      resourceUrl: urlCheck.url,
      coverImage: cleanCover || undefined,
      authorName: String(authorName || 'Guru Mata Pelajaran').trim(),
      publishedAt: getTodayIso(),
    };
    state.materials.unshift(created);
    writeDb(state, ['learning']);
    return res.status(201).json(created);
  });

  app.put('/api/materials/:id', (req, res) => {
    const state = readDb();
    const idx = state.materials.findIndex((m) => m.id === req.params.id);
    if (idx === -1) {
      return res.status(404).json({ error: 'Materi tidak ditemukan.' });
    }
    const { title, subject, classId, classIds, type, summary, content, resourceUrl, authorName, coverImage } = req.body;
    if (!title || !subject) {
      return res.status(400).json({ error: 'Judul materi dan mata pelajaran wajib diisi.' });
    }
    const prev = state.materials[idx];
    const cleanType = ALLOWED_MATERIAL_TYPES.includes(type) ? type : prev.type || 'Modul';
    const urlCheck = sanitizeMaterialUrl(resourceUrl);
    if (!urlCheck.ok) {
      return res.status(400).json({ error: 'URL harus diawali http:// atau https:// dan berformat valid.' });
    }
    if ((cleanType === 'Video Penjelasan' || cleanType === 'Latihan Soal') && !urlCheck.url) {
      return res.status(400).json({ error: `URL tautan wajib diisi untuk ${cleanType}.` });
    }
    const hasIncomingTargets = classIds !== undefined || classId !== undefined;
    const targets = hasIncomingTargets
      ? normalizeMaterialTargets(classIds, classId)
      : normalizeMaterialTargets(prev.classIds, prev.classId);
    const cleanCover = coverImage !== undefined ? normalizeStoredMediaPath(coverImage) : undefined;
    const updated: MaterialItem = {
      ...prev,
      title: String(title).trim(),
      subject: String(subject).trim(),
      classId: targets.classId,
      classIds: targets.classIds,
      type: cleanType,
      summary: String(summary || '').trim(),
      content: String(content || '').trim(),
      resourceUrl: urlCheck.url,
      coverImage: cleanCover !== undefined ? (cleanCover || undefined) : prev.coverImage,
      authorName: authorName !== undefined ? String(authorName || 'Guru Mata Pelajaran').trim() : prev.authorName,
    };
    state.materials[idx] = updated;
    writeDb(state, ['learning']);
    return res.json(updated);
  });

  app.delete('/api/materials/:id', (req, res) => {
    const state = readDb();
    const target = state.materials.find((m) => m.id === req.params.id);
    if (target) {
      archiveDeletedItem({
        entityType: 'material',
        categoryLabel: 'Materi Belajar',
        title: target.title,
        detail: `${target.subject} · ${target.type} · Oleh ${target.authorName}`,
        itemCount: 1,
        deletedBy: getActorName(req),
        payload: { material: target },
      });
    }
    state.materials = state.materials.filter((m) => m.id !== req.params.id);
    writeDb(state, ['learning']);
    return res.json({ ok: true });
  });

  // --- RUANG CURHAT ---
  app.post('/api/curhat', (req, res) => {
    const state = readDb();
    const { studentName, isAnonymous, classId, category, mood, message } = req.body;
    if (!message || !classId) {
      return res.status(400).json({ error: 'Isi curhat dan kelas wajib diisi.' });
    }
    const created: CurhatEntry = {
      id: uid('cur'),
      studentName: isAnonymous ? 'Siswa Anonim' : String(studentName || 'Siswa').trim(),
      isAnonymous: Boolean(isAnonymous),
      classId: String(classId),
      category: category || 'Lainnya',
      mood: mood || 'Berharap',
      message: String(message).trim(),
      status: 'Menunggu',
      teacherReply: '',
      repliedAt: '',
      createdAt: getTodayIso(),
    };
    state.curhat.unshift(created);
    writeDb(state, ['learning']);
    return res.status(201).json(created);
  });

  app.put('/api/curhat/:id/reply', (req, res) => {
    const state = readDb();
    const idx = state.curhat.findIndex((c) => c.id === req.params.id);
    if (idx === -1) return res.status(404).json({ error: 'Data curhat tidak ditemukan.' });
    const { teacherReply, status } = req.body;
    state.curhat[idx] = {
      ...state.curhat[idx],
      teacherReply: String(teacherReply ?? state.curhat[idx].teacherReply).trim(),
      status: status || (teacherReply ? 'Ditanggapi' : state.curhat[idx].status),
      repliedAt: teacherReply ? getTodayIso() : state.curhat[idx].repliedAt,
    };
    writeDb(state, ['learning']);
    return res.json(state.curhat[idx]);
  });

  app.delete('/api/curhat/:id', (req, res) => {
    const state = readDb();
    const target = state.curhat.find((c) => c.id === req.params.id);
    if (target) {
      archiveDeletedItem({
        entityType: 'curhat',
        categoryLabel: 'Ruang Curhat',
        title: `${target.studentName} — ${target.category}`,
        detail: target.message.slice(0, 110),
        itemCount: 1,
        deletedBy: getActorName(req),
        payload: { curhat: target },
      });
    }
    state.curhat = state.curhat.filter((c) => c.id !== req.params.id);
    writeDb(state, ['learning']);
    return res.json({ ok: true });
  });

  // --- SCHEDULES ---
  app.get('/api/schedules', (_req, res) => {
    const state = readDb();
    return res.json(state.schedules || []);
  });

  app.post('/api/schedules', (req, res) => {
    const state = readDb();
    const { classId, day, timeSlot, subject, teacherName, room, note } = req.body;
    if (!classId || !subject) {
      return res.status(400).json({ error: 'Kelas dan mata pelajaran wajib diisi.' });
    }
    const created: ScheduleItem = {
      id: uid('sch'),
      classId: String(classId),
      day: (day || 'Senin') as ScheduleItem['day'],
      timeSlot: String(timeSlot || '07:00 - 08:30'),
      subject: String(subject),
      teacherName: String(teacherName || 'Guru Pengampu'),
      room: String(room || 'Ruang Kelas'),
      note: String(note || ''),
    };
    state.schedules.unshift(created);
    writeDb(state, ['learning']);
    return res.status(201).json(created);
  });

  app.put('/api/schedules/:id', (req, res) => {
    const state = readDb();
    const idx = state.schedules.findIndex((s) => s.id === req.params.id);
    if (idx === -1) {
      return res.status(404).json({ error: 'Jadwal pelajaran tidak ditemukan.' });
    }
    const current = state.schedules[idx];
    const updated: ScheduleItem = {
      ...current,
      ...req.body,
      id: current.id,
    };
    state.schedules[idx] = updated;
    writeDb(state, ['learning']);
    return res.json(updated);
  });

  app.delete('/api/schedules/:id', (req, res) => {
    const state = readDb();
    const idx = state.schedules.findIndex((s) => s.id === req.params.id);
    if (idx === -1) {
      return res.status(404).json({ error: 'Jadwal pelajaran tidak ditemukan.' });
    }
    const target = state.schedules[idx];
    state.schedules.splice(idx, 1);
    archiveDeletedItem({
      entityType: 'schedule',
      categoryLabel: 'Jadwal Pelajaran',
      title: `${target.subject} (${target.day} ${target.timeSlot})`,
      detail: `Kelas ID: ${target.classId} · Guru: ${target.teacherName}`,
      itemCount: 1,
      deletedBy: getActorName(req),
      payload: { schedule: target },
    });
    writeDb(state, ['learning']);
    return res.json({ ok: true });
  });

  app.delete('/api/schedules', (req, res) => {
    const state = readDb();
    const deletedCount = state.schedules.length;
    if (deletedCount > 0) {
      archiveDeletedItem({
        entityType: 'schedules_bulk',
        categoryLabel: 'Jadwal Pelajaran (Massal)',
        title: `Hapus Semua Jadwal Pelajaran (${deletedCount} sesi)`,
        detail: `${deletedCount} sesi jadwal pelajaran KBM dihapus sekaligus`,
        itemCount: deletedCount,
        deletedBy: getActorName(req),
        payload: { schedules: state.schedules },
      });
    }
    state.schedules = [];
    writeDb(state, ['learning']);
    return res.json({ ok: true, deletedCount });
  });

  // --- TEACHING JOURNALS ---
  app.get('/api/teaching-journals', (_req, res) => {
    const state = readDb();
    return res.json(state.journals || []);
  });

  app.post('/api/teaching-journals', (req, res) => {
    const state = readDb();
    const { date, classId, subject, teacherName, hourNumber, topic, attendanceSummary, notes } = req.body;
    if (!classId || !subject || !topic) {
      return res.status(400).json({ error: 'Kelas, mata pelajaran, dan pokok bahasan wajib diisi.' });
    }
    const created: TeachingJournalItem = {
      id: uid('jrn'),
      date: String(date || getTodayIso()),
      classId: String(classId),
      subject: String(subject),
      teacherName: String(teacherName || 'Guru Pengampu'),
      hourNumber: String(hourNumber || 'Jam Ke 1-2'),
      topic: String(topic),
      attendanceSummary: String(attendanceSummary || 'Hadir: 30, Sakit: 0, Izin: 0, Alpha: 0'),
      notes: String(notes || ''),
      createdAt: new Date().toISOString(),
    };
    state.journals.unshift(created);
    writeDb(state, ['learning']);
    return res.status(201).json(created);
  });

  app.put('/api/teaching-journals/:id', (req, res) => {
    const state = readDb();
    const idx = state.journals.findIndex((j) => j.id === req.params.id);
    if (idx === -1) {
      return res.status(404).json({ error: 'Jurnal mengajar tidak ditemukan.' });
    }
    const current = state.journals[idx];
    const updated: TeachingJournalItem = {
      ...current,
      ...req.body,
      id: current.id,
    };
    state.journals[idx] = updated;
    writeDb(state, ['learning']);
    return res.json(updated);
  });

  app.delete('/api/teaching-journals/:id', (req, res) => {
    const state = readDb();
    const idx = state.journals.findIndex((j) => j.id === req.params.id);
    if (idx === -1) {
      return res.status(404).json({ error: 'Jurnal mengajar tidak ditemukan.' });
    }
    const target = state.journals[idx];
    state.journals.splice(idx, 1);
    archiveDeletedItem({
      entityType: 'journal',
      categoryLabel: 'Jurnal Mengajar',
      title: `${target.subject} - ${target.topic}`,
      detail: `Tanggal: ${target.date} · ${target.hourNumber} · Guru: ${target.teacherName}`,
      itemCount: 1,
      deletedBy: getActorName(req),
      payload: { journal: target },
    });
    writeDb(state, ['learning']);
    return res.json({ ok: true });
  });

  // --- TEACHING MODULES ---
  app.get('/api/teaching-modules', (_req, res) => {
    const state = readDb();
    return res.json(state.teachingModules || []);
  });

  app.put('/api/teaching-modules', (req, res) => {
    const state = readDb();
    const { subject, fileUrl } = req.body;
    if (!subject) {
      return res.status(400).json({ error: 'Mata pelajaran wajib diisi.' });
    }
    const subjName = String(subject).trim();
    const urlVal = String(fileUrl || '').trim();
    const idx = (state.teachingModules || []).findIndex((m) => m.subject === subjName);
    let record: TeachingModuleItem;
    if (idx !== -1) {
      state.teachingModules[idx] = {
        ...state.teachingModules[idx],
        fileUrl: urlVal,
        updatedAt: getTodayIso(),
      };
      record = state.teachingModules[idx];
    } else {
      record = {
        id: uid('mod'),
        subject: subjName,
        fileUrl: urlVal,
        updatedAt: getTodayIso(),
      };
      state.teachingModules.unshift(record);
    }
    writeDb(state, ['learning']);
    return res.json(record);
  });

  app.delete('/api/teaching-modules/:id', (req, res) => {
    const state = readDb();
    const idx = state.teachingModules.findIndex((m) => m.id === req.params.id);
    if (idx === -1) {
      return res.status(404).json({ error: 'Modul ajar tidak ditemukan.' });
    }
    const target = state.teachingModules[idx];
    state.teachingModules.splice(idx, 1);
    archiveDeletedItem({
      entityType: 'teaching_module',
      categoryLabel: 'Modul Ajar',
      title: `Modul Ajar — ${target.subject}`,
      detail: `Tautan URL: ${target.fileUrl || '—'}`,
      itemCount: 1,
      deletedBy: getActorName(req),
      payload: { teachingModule: target },
    });
    writeDb(state, ['learning']);
    return res.json({ ok: true });
  });

  // --- KEDISIPLINAN: MASTER DAFTAR PELANGGARAN & POINT ---
  app.post('/api/discipline/rules', (req, res) => {
    const state = readDb();
    const { code, name, category, points, sanctionGuide } = req.body;
    if (!name || points === undefined || Number(points) < 0) {
      return res.status(400).json({ error: 'Nama pelanggaran dan bobot poin wajib diisi.' });
    }
    const created: ViolationRule = {
      id: uid('rule'),
      code: String(code || `P-${String(state.violationRules.length + 1).padStart(2, '0')}`).trim(),
      name: String(name).trim(),
      category: category === 'Sedang' || category === 'Berat' ? category : 'Ringan',
      points: Math.max(0, Math.round(Number(points) || 0)),
      sanctionGuide: String(sanctionGuide || 'Teguran dan pembinaan wali kelas').trim(),
    };
    state.violationRules.push(created);
    writeDb(state, ['learning']);
    return res.status(201).json(created);
  });

  app.post('/api/discipline/rules/bulk', (req, res) => {
    const state = readDb();
    const { records } = req.body as {
      records?: Array<{
        code?: string;
        name: string;
        category?: ViolationCategory;
        points?: number;
        sanctionGuide?: string;
      }>;
    };
    if (!Array.isArray(records) || records.length === 0) {
      return res.status(400).json({ error: 'Data impor kategori pelanggaran kosong atau tidak valid.' });
    }

    let createdCount = 0;
    let updatedCount = 0;

    for (const incoming of records) {
      const cleanName = String(incoming.name || '').trim();
      if (!cleanName) continue;

      const rawCode = String(incoming.code || '').trim();
      const rawCat = String(incoming.category || '').trim().toLowerCase();
      const cleanCategory: ViolationCategory = rawCat.includes('berat')
        ? 'Berat'
        : rawCat.includes('sedang')
        ? 'Sedang'
        : 'Ringan';
      const cleanPoints = Math.max(0, Math.round(Number(incoming.points) || 0));
      const cleanSanction =
        String(incoming.sanctionGuide || '').trim() || 'Teguran dan pembinaan wali kelas';

      let existingIdx = -1;
      if (rawCode) {
        existingIdx = state.violationRules.findIndex(
          (r) => r.code.trim().toLowerCase() === rawCode.toLowerCase()
        );
      }
      if (existingIdx === -1) {
        existingIdx = state.violationRules.findIndex(
          (r) => r.name.trim().toLowerCase() === cleanName.toLowerCase()
        );
      }

      if (existingIdx >= 0) {
        const prev = state.violationRules[existingIdx];
        state.violationRules[existingIdx] = {
          ...prev,
          code: rawCode || prev.code,
          name: cleanName,
          category: cleanCategory,
          points: cleanPoints,
          sanctionGuide: cleanSanction,
        };
        updatedCount += 1;
      } else {
        let nextCode = rawCode;
        if (!nextCode) {
          let seq = state.violationRules.length + 1;
          nextCode = `P-${String(seq).padStart(2, '0')}`;
          while (
            state.violationRules.some((r) => r.code.trim().toLowerCase() === nextCode.toLowerCase())
          ) {
            seq += 1;
            nextCode = `P-${String(seq).padStart(2, '0')}`;
          }
        }
        state.violationRules.push({
          id: uid('rule'),
          code: nextCode,
          name: cleanName,
          category: cleanCategory,
          points: cleanPoints,
          sanctionGuide: cleanSanction,
        });
        createdCount += 1;
      }
    }

    if (createdCount === 0 && updatedCount === 0) {
      return res.status(400).json({ error: 'Tidak ada data kategori pelanggaran valid yang dapat diimpor.' });
    }

    writeDb(state, ['learning']);
    return res.json({
      ok: true,
      createdCount,
      updatedCount,
      total: createdCount + updatedCount,
    });
  });

  app.put('/api/discipline/rules/:id', (req, res) => {
    const state = readDb();
    const idx = state.violationRules.findIndex((r) => r.id === req.params.id);
    if (idx === -1) return res.status(404).json({ error: 'Aturan pelanggaran tidak ditemukan.' });
    const prev = state.violationRules[idx];
    const nextPoints =
      req.body.points !== undefined ? Math.max(0, Math.round(Number(req.body.points) || 0)) : prev.points;
    state.violationRules[idx] = {
      ...prev,
      ...req.body,
      points: nextPoints,
      id: req.params.id,
    };
    writeDb(state, ['learning']);
    return res.json(state.violationRules[idx]);
  });

  app.delete('/api/discipline/rules/:id', (req, res) => {
    const state = readDb();
    const target = state.violationRules.find((r) => r.id === req.params.id);
    if (target) {
      archiveDeletedItem({
        entityType: 'violation_rule',
        categoryLabel: 'Kategori Pelanggaran',
        title: `[${target.code}] ${target.name}`,
        detail: `Kategori ${target.category} · ${target.points} poin`,
        itemCount: 1,
        deletedBy: getActorName(req),
        payload: { rule: target },
      });
    }
    state.violationRules = state.violationRules.filter((r) => r.id !== req.params.id);
    writeDb(state, ['learning']);
    return res.json({ ok: true });
  });

  app.delete('/api/discipline/rules', (req, res) => {
    const state = readDb();
    const deletedCount = state.violationRules.length;
    if (deletedCount > 0) {
      archiveDeletedItem({
        entityType: 'violation_rules_bulk',
        categoryLabel: 'Kategori Pelanggaran (Massal)',
        title: `Hapus Semua Kategori Pelanggaran (${deletedCount} aturan)`,
        detail: `${deletedCount} jenis pelanggaran tata tertib dihapus sekaligus`,
        itemCount: deletedCount,
        deletedBy: getActorName(req),
        payload: { rules: state.violationRules },
      });
    }
    state.violationRules = [];
    writeDb(state, ['learning']);
    return res.json({ ok: true, deletedCount });
  });

  // --- KEDISIPLINAN: CATATAN PELANGGARAN & TINDAK LANJUT ---
  app.post('/api/discipline/records', (req, res) => {
    const state = readDb();
    const {
      date,
      classId,
      studentId,
      ruleId,
      ruleIds,
      violationName,
      category,
      points,
      description,
      reportedBy,
      followUpStatus,
      followUpAction,
    } = req.body;
    if (!date || !classId || !studentId) {
      return res.status(400).json({ error: 'Tanggal, kelas, dan siswa wajib diisi.' });
    }

    const status =
      followUpStatus === 'Dalam Pembinaan' || followUpStatus === 'Selesai'
        ? followUpStatus
        : 'Belum Ditindak';
    const cls = state.classes.find((c) => c.id === classId);
    const reporter = String(reportedBy || cls?.homeroomTeacher || 'Guru Piket').trim();
    const actionText = String(followUpAction || '').trim();
    const descText = String(description || '').trim();
    const nowIso = new Date().toISOString();

    const requestedRuleIds = Array.isArray(ruleIds)
      ? Array.from(new Set(ruleIds.map((id) => String(id || '').trim()).filter(Boolean)))
      : [];

    if (requestedRuleIds.length > 0) {
      const matchedRules = requestedRuleIds
        .map((id) => state.violationRules.find((r) => r.id === id))
        .filter((r): r is NonNullable<typeof r> => Boolean(r));

      if (matchedRules.length === 0) {
        return res.status(400).json({ error: 'Jenis pelanggaran yang dipilih tidak ditemukan.' });
      }

      const createdRecords: DisciplineRecord[] = matchedRules.map((rule) => ({
        id: uid('disc'),
        date: String(date),
        classId: String(classId),
        studentId: String(studentId),
        ruleId: rule.id,
        violationName: rule.name,
        category: rule.category,
        points: Math.max(0, Math.round(Number(rule.points) || 0)),
        description: descText,
        reportedBy: reporter,
        followUpStatus: status,
        followUpAction: actionText,
        followUpDate: status !== 'Belum Ditindak' ? String(date) : '',
        followUpBy: status !== 'Belum Ditindak' ? reporter : '',
        createdAt: nowIso,
      }));

      state.disciplineRecords.unshift(...createdRecords);
      writeDb(state, ['learning']);
      const totalPoints = createdRecords.reduce((sum, r) => sum + r.points, 0);
      return res.status(201).json({
        ...createdRecords[0],
        ok: true,
        count: createdRecords.length,
        totalPoints,
        records: createdRecords,
      });
    }

    const matchedRule = state.violationRules.find((r) => r.id === ruleId);
    const resolvedName = String(violationName || matchedRule?.name || '').trim();
    if (!resolvedName) {
      return res.status(400).json({ error: 'Jenis pelanggaran wajib dipilih atau diisi.' });
    }
    const resolvedCategory =
      category === 'Ringan' || category === 'Sedang' || category === 'Berat'
        ? category
        : matchedRule?.category || 'Ringan';
    const resolvedPoints = matchedRule
      ? Math.max(0, Math.round(Number(matchedRule.points) || 0))
      : points !== undefined && points !== ''
      ? Math.max(0, Math.round(Number(points) || 0))
      : 5;

    const created: DisciplineRecord = {
      id: uid('disc'),
      date: String(date),
      classId: String(classId),
      studentId: String(studentId),
      ruleId: String(ruleId || matchedRule?.id || ''),
      violationName: resolvedName,
      category: resolvedCategory,
      points: resolvedPoints,
      description: descText,
      reportedBy: reporter,
      followUpStatus: status,
      followUpAction: actionText,
      followUpDate: status !== 'Belum Ditindak' ? String(date) : '',
      followUpBy: status !== 'Belum Ditindak' ? reporter : '',
      createdAt: nowIso,
    };
    state.disciplineRecords.unshift(created);
    writeDb(state, ['learning']);
    return res.status(201).json({
      ...created,
      ok: true,
      count: 1,
      totalPoints: created.points,
      records: [created],
    });
  });

  app.put('/api/discipline/records/:id/followup', (req, res) => {
    const state = readDb();
    const idx = state.disciplineRecords.findIndex((d) => d.id === req.params.id);
    if (idx === -1) return res.status(404).json({ error: 'Catatan pelanggaran tidak ditemukan.' });
    const { followUpStatus, followUpAction, followUpDate, followUpBy, followUpAttachments } = req.body;
    const nextStatus =
      followUpStatus === 'Belum Ditindak' ||
      followUpStatus === 'Dalam Pembinaan' ||
      followUpStatus === 'Selesai'
        ? followUpStatus
        : state.disciplineRecords[idx].followUpStatus;
    const nextAttachments =
      followUpAttachments !== undefined
        ? sanitizeDisciplineAttachments(followUpAttachments)
        : sanitizeDisciplineAttachments(state.disciplineRecords[idx].followUpAttachments);
    state.disciplineRecords[idx] = {
      ...state.disciplineRecords[idx],
      followUpStatus: nextStatus,
      followUpAction: String(followUpAction ?? state.disciplineRecords[idx].followUpAction).trim(),
      followUpDate:
        nextStatus === 'Belum Ditindak'
          ? ''
          : String(followUpDate || state.disciplineRecords[idx].followUpDate || getTodayIso()),
      followUpBy:
        nextStatus === 'Belum Ditindak'
          ? ''
          : String(followUpBy || state.disciplineRecords[idx].followUpBy || 'Wali Kelas / Guru BK').trim(),
      followUpAttachments: nextAttachments,
    };
    writeDb(state, ['learning']);
    return res.json(state.disciplineRecords[idx]);
  });

  app.delete('/api/discipline/records/:id', (req, res) => {
    const state = readDb();
    const target = state.disciplineRecords.find((d) => d.id === req.params.id);
    if (target) {
      const stuName = state.students.find((s) => s.id === target.studentId)?.name || target.studentId;
      archiveDeletedItem({
        entityType: 'discipline_record',
        categoryLabel: 'Catatan Pelanggaran',
        title: `${stuName} — ${target.violationName}`,
        detail: `${target.date} · ${target.category} (${target.points} poin)`,
        itemCount: 1,
        deletedBy: getActorName(req),
        payload: { record: target },
      });
    }
    state.disciplineRecords = state.disciplineRecords.filter((d) => d.id !== req.params.id);
    writeDb(state, ['learning']);
    return res.json({ ok: true });
  });

  app.delete('/api/discipline/records', (req, res) => {
    const state = readDb();
    const deletedCount = state.disciplineRecords.length;
    if (deletedCount > 0) {
      archiveDeletedItem({
        entityType: 'discipline_records_bulk',
        categoryLabel: 'Catatan Pelanggaran (Massal)',
        title: `Hapus Semua Daftar Pelanggaran (${deletedCount} catatan)`,
        detail: `${deletedCount} catatan pelanggaran siswa dihapus sekaligus`,
        itemCount: deletedCount,
        deletedBy: getActorName(req),
        payload: { records: state.disciplineRecords },
      });
    }
    state.disciplineRecords = [];
    writeDb(state, ['learning']);
    return res.json({ ok: true, deletedCount });
  });

  // --- RAPORT STS: INPUT DATA NILAI STS ---
  app.put('/api/raport-sts/scores/bulk', (req, res) => {
    const state = readDb();
    const { records } = req.body as { records: StsScoreRecord[] };
    if (!Array.isArray(records)) {
      return res.status(400).json({ error: 'Format data nilai STS tidak valid.' });
    }
    const normalizeScore = (raw: unknown): number | null => {
      if (raw === null || raw === undefined || String(raw).trim() === '') return null;
      const num = Number(raw);
      if (Number.isNaN(num)) return null;
      return Math.max(0, Math.min(100, Math.round(num)));
    };
    for (const incoming of records) {
      if (!incoming?.classId || !incoming?.studentId || !incoming?.subject) continue;
      const semester: StsSemester =
        incoming.semester === 'Semester 2 (Genap)' ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)';
      const academicYear = String(incoming.academicYear || '2026/2027').trim();
      const subject = String(incoming.subject).trim();
      const id = `${incoming.classId}__${academicYear}__${semester}__${subject}__${incoming.studentId}`;
      const normalized: StsScoreRecord = {
        id,
        studentId: String(incoming.studentId),
        classId: String(incoming.classId),
        academicYear,
        semester,
        subject,
        tp1: normalizeScore(incoming.tp1),
        tp2: normalizeScore(incoming.tp2),
        tp3: normalizeScore(incoming.tp3),
        kkm:
          incoming.kkm !== null &&
          incoming.kkm !== undefined &&
          String(incoming.kkm).trim() !== '' &&
          Number.isFinite(Number(incoming.kkm)) &&
          Number(incoming.kkm) > 0
            ? Math.max(0, Math.min(100, Math.round(Number(incoming.kkm))))
            : 75,
        score: normalizeScore(incoming.score),
        competencyNote: String(incoming.competencyNote || '').trim(),
        updatedAt: new Date().toISOString(),
      };
      const idx = state.stsScores.findIndex((r) => r.id === id);
      if (idx >= 0) {
        state.stsScores[idx] = normalized;
      } else {
        state.stsScores.push(normalized);
      }
    }
    writeDb(state, ['sts']);
    return res.json({ ok: true, count: records.length });
  });

  function handleDeleteStsScoresBulk(
    req: express.Request,
    rawScope: string,
    rawClassId = '',
    rawAcademicYear = '',
    rawSemester = '',
    rawSubject = ''
  ) {
    if (isStudentActor(req)) {
      return {
        status: 403 as const,
        body: { error: 'Akses ditolak. Portal Siswa tidak diizinkan menghapus data nilai STS.' },
      };
    }
    const scope: 'subject' | 'class' | 'all' =
      rawScope === 'all' ? 'all' : rawScope === 'class' ? 'class' : 'subject';
    const classId = rawClassId.trim();
    const academicYear = rawAcademicYear.trim();
    const semester = rawSemester.trim();
    const subject = rawSubject.trim();

    if (scope === 'subject' && (!classId || !subject)) {
      return {
        status: 400 as const,
        body: { error: 'Kelas dan mata pelajaran wajib dipilih untuk menghapus data nilai STS.' },
      };
    }
    if (scope === 'class' && !classId) {
      return {
        status: 400 as const,
        body: { error: 'Kelas wajib dipilih untuk menghapus data nilai STS kelas.' },
      };
    }

    const state = readDb();
    const existing = Array.isArray(state.stsScores) ? state.stsScores : [];
    const matchesTarget = (r: StsScoreRecord) => {
      if (scope === 'all') return true;
      if (r.classId !== classId) return false;
      if (academicYear && r.academicYear !== academicYear) return false;
      if (semester && r.semester !== semester) return false;
      if (scope === 'subject' && r.subject !== subject) return false;
      return true;
    };

    const targetRecords = existing.filter(matchesTarget);
    const deletedCount = targetRecords.length;
    if (deletedCount > 0) {
      const clsObj = classId ? state.classes.find((c) => c.id === classId) : undefined;
      const className = clsObj?.name || classId;
      const periodNote = [academicYear, semester].filter(Boolean).join(' · ');
      let title = `Hapus Semua Data Nilai STS (${deletedCount} data)`;
      let detail = `${deletedCount} catatan nilai STS di seluruh kelas, semester, dan mata pelajaran diarsipkan`;
      if (scope === 'subject') {
        title = `Hapus Nilai STS ${subject} Kelas ${className}${periodNote ? ` (${periodNote})` : ''} (${deletedCount} siswa)`;
        detail = `${deletedCount} catatan nilai STS mata pelajaran ${subject} kelas ${className}${periodNote ? ` (${periodNote})` : ''} diarsipkan`;
      } else if (scope === 'class') {
        title = `Hapus Semua Nilai STS Kelas ${className}${periodNote ? ` (${periodNote})` : ''} (${deletedCount} data)`;
        detail = `${deletedCount} catatan nilai STS seluruh mata pelajaran pada kelas ${className}${periodNote ? ` (${periodNote})` : ''} diarsipkan`;
      }
      archiveDeletedItem({
        entityType: 'sts_scores_bulk',
        categoryLabel: 'Nilai STS',
        title,
        detail,
        itemCount: deletedCount,
        deletedBy: getActorName(req),
        payload: {
          stsScores: targetRecords,
        },
      });
    }

    state.stsScores = existing.filter((r) => !matchesTarget(r));
    writeDb(state, ['sts']);
    return { status: 200 as const, body: { ok: true, deletedCount } };
  }

  app.delete('/api/raport-sts/scores', (req, res) => {
    const scope = typeof req.query.scope === 'string' ? req.query.scope : 'subject';
    const classId = typeof req.query.classId === 'string' ? req.query.classId : '';
    const academicYear = typeof req.query.academicYear === 'string' ? req.query.academicYear : '';
    const semester = typeof req.query.semester === 'string' ? req.query.semester : '';
    const subject = typeof req.query.subject === 'string' ? req.query.subject : '';
    const result = handleDeleteStsScoresBulk(req, scope, classId, academicYear, semester, subject);
    return res.status(result.status).json(result.body);
  });

  app.post('/api/raport-sts/scores/delete-bulk', (req, res) => {
    const body = (req.body || {}) as {
      scope?: unknown;
      classId?: unknown;
      academicYear?: unknown;
      semester?: unknown;
      subject?: unknown;
    };
    const scope = typeof body.scope === 'string' ? body.scope : 'subject';
    const classId = typeof body.classId === 'string' ? body.classId : '';
    const academicYear = typeof body.academicYear === 'string' ? body.academicYear : '';
    const semester = typeof body.semester === 'string' ? body.semester : '';
    const subject = typeof body.subject === 'string' ? body.subject : '';
    const result = handleDeleteStsScoresBulk(req, scope, classId, academicYear, semester, subject);
    return res.status(result.status).json(result.body);
  });

  // --- RAPORT STS: INPUT KETIDAKHADIRAN & CATATAN WALI KELAS ---
  app.put('/api/raport-sts/attendance/bulk', (req, res) => {
    const state = readDb();
    const { records } = req.body as { records: StsAttendanceRecord[] };
    if (!Array.isArray(records)) {
      return res.status(400).json({ error: 'Format data ketidakhadiran STS tidak valid.' });
    }
    for (const incoming of records) {
      if (!incoming?.classId || !incoming?.studentId) continue;
      const semester: StsSemester =
        incoming.semester === 'Semester 2 (Genap)' ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)';
      const academicYear = String(incoming.academicYear || '2026/2027').trim();
      const id = `${incoming.classId}__${academicYear}__${semester}__${incoming.studentId}`;
      const normalized: StsAttendanceRecord = {
        id,
        studentId: String(incoming.studentId),
        classId: String(incoming.classId),
        academicYear,
        semester,
        sakit: Math.max(0, Math.round(Number(incoming.sakit) || 0)),
        izin: Math.max(0, Math.round(Number(incoming.izin) || 0)),
        alpha: Math.max(0, Math.round(Number(incoming.alpha) || 0)),
        homeroomNote: String(incoming.homeroomNote || '').trim(),
        updatedAt: new Date().toISOString(),
      };
      const idx = state.stsAttendance.findIndex((a) => a.id === id);
      if (idx >= 0) {
        state.stsAttendance[idx] = normalized;
      } else {
        state.stsAttendance.push(normalized);
      }
    }
    writeDb(state, ['sts']);
    return res.json({ ok: true, count: records.length });
  });

  // --- ANALISIS NILAI TKA: INPUT & REKAP NILAI SEMESTER 1-5 + TKA (MAT & BIN) ---
  app.put('/api/tka/scores/bulk', (req, res) => {
    const isStudent = isStudentActor(req);
    const actorStudentRaw = req.headers['x-actor-student-id'];
    const actorStudentId = String(Array.isArray(actorStudentRaw) ? actorStudentRaw[0] : actorStudentRaw || '').trim();
    const actorClassRaw = req.headers['x-actor-class-id'];
    const actorClassId = String(Array.isArray(actorClassRaw) ? actorClassRaw[0] : actorClassRaw || '').trim();
    const state = readDb();
    const { records } = req.body as { records: TkaScoreRecord[] };
    if (!Array.isArray(records)) {
      return res.status(400).json({ error: 'Format data nilai analisis TKA tidak valid.' });
    }
    const normalizeScore = (raw: unknown): number | null => {
      if (raw === null || raw === undefined || String(raw).trim() === '') return null;
      const num = Number(raw);
      if (Number.isNaN(num)) return null;
      return Math.max(0, Math.min(100, Math.round(num * 100) / 100));
    };
    const currentList = Array.isArray(state.tkaScores) ? [...state.tkaScores] : [];
    let savedCount = 0;
    for (const incoming of records) {
      if (!incoming?.classId || !incoming?.studentId) continue;
      const classId = String(incoming.classId).trim();
      const studentId = String(incoming.studentId).trim();
      if (isStudent) {
        if (actorStudentId && studentId !== actorStudentId) continue;
        if (actorClassId && classId !== actorClassId) continue;
      }
      const id = `${classId}__${studentId}`;
      const idx = currentList.findIndex((r) => r.id === id);
      const existingRec = idx >= 0 ? currentList[idx] : undefined;
      const subjects = createEmptyTkaSubjectScores();
      if (isStudent) {
        for (const key of TKA_SUBJECT_KEYS) {
          const prevSub = existingRec?.subjects?.[key];
          subjects[key] = {
            s1: normalizeScore(prevSub?.s1),
            s2: normalizeScore(prevSub?.s2),
            s3: normalizeScore(prevSub?.s3),
            s4: normalizeScore(prevSub?.s4),
            s5: normalizeScore(prevSub?.s5),
          };
        }
      } else {
        const incomingSubjects = (incoming.subjects || {}) as Partial<
          Record<TkaSubjectKey, Partial<TkaSubjectSemesterScores>>
        >;
        for (const key of TKA_SUBJECT_KEYS) {
          const sub = incomingSubjects[key];
          subjects[key] = {
            s1: normalizeScore(sub?.s1),
            s2: normalizeScore(sub?.s2),
            s3: normalizeScore(sub?.s3),
            s4: normalizeScore(sub?.s4),
            s5: normalizeScore(sub?.s5),
          };
        }
      }
      const incomingCustom =
        incoming.customScores && typeof incoming.customScores === 'object'
          ? incoming.customScores
          : {};
      const customScores: Record<string, number | null> = {};
      for (const [k, v] of Object.entries(incomingCustom)) {
        customScores[String(k)] = normalizeScore(v);
      }
      const normalizedTkaMat =
        customScores['tka-mat'] !== undefined
          ? customScores['tka-mat']
          : normalizeScore(incoming.tkaMat);
      const normalizedTkaBin =
        customScores['tka-bin'] !== undefined
          ? customScores['tka-bin']
          : normalizeScore(incoming.tkaBin);
      const normalized: TkaScoreRecord = {
        id,
        studentId,
        classId,
        subjects,
        tkaMat: normalizedTkaMat,
        tkaBin: normalizedTkaBin,
        customScores,
        updatedAt: new Date().toISOString(),
      };
      if (idx >= 0) {
        currentList[idx] = normalized;
      } else {
        currentList.push(normalized);
      }
      savedCount++;
    }
    state.tkaScores = currentList;
    writeDb(state, ['sts']);
    return res.json({ ok: true, count: savedCount });
  });

  function handleDeleteAllTkaScores(req: express.Request, rawClassId: string) {
    if (isStudentActor(req)) {
      return { status: 403 as const, body: { error: 'Akses ditolak. Portal Siswa tidak diizinkan menghapus semua data TKA.' } };
    }
    const classId = rawClassId.trim();
    const state = readDb();
    const existing = Array.isArray(state.tkaScores) ? state.tkaScores : [];
    const targetRecords = classId
      ? existing.filter((r) => r.classId === classId)
      : existing;
    const deletedCount = targetRecords.length;
    if (deletedCount > 0) {
      const clsObj = classId ? state.classes.find((c) => c.id === classId) : undefined;
      archiveDeletedItem({
        entityType: 'tka_scores_bulk',
        categoryLabel: 'Nilai Analisis TKA (Massal)',
        title: classId
          ? `Hapus Data Nilai TKA Kelas ${clsObj?.name || classId} (${deletedCount} siswa)`
          : `Hapus Semua Data Nilai Analisis TKA (${deletedCount} data)`,
        detail: classId
          ? `${deletedCount} catatan nilai Semester 1–5 & TKA pada kelas ${clsObj?.name || classId} diarsipkan`
          : `${deletedCount} catatan nilai Semester 1–5 & TKA di seluruh kelas diarsipkan`,
        itemCount: deletedCount,
        deletedBy: getActorName(req),
        payload: {
          tkaScores: targetRecords,
        },
      });
    }
    state.tkaScores = classId
      ? existing.filter((r) => r.classId !== classId)
      : [];
    writeDb(state, ['sts']);
    return { status: 200 as const, body: { ok: true, deletedCount } };
  }

  app.delete('/api/tka/scores', (req, res) => {
    const classId = typeof req.query.classId === 'string' ? req.query.classId : '';
    const result = handleDeleteAllTkaScores(req, classId);
    return res.status(result.status).json(result.body);
  });

  app.post('/api/tka/scores/delete-all', (req, res) => {
    const body = req.body && typeof req.body === 'object' ? req.body : {};
    const classId = typeof body.classId === 'string' ? body.classId : '';
    const result = handleDeleteAllTkaScores(req, classId);
    return res.status(result.status).json(result.body);
  });

  // --- RAPORT SEMESTER: INPUT & REKAP 11 MAPEL + PERINGKAT KELAS ---
  app.put('/api/raport-semester/scores/bulk', (req, res) => {
    const state = readDb();
    const { records } = req.body as { records: SemesterScoreRecord[] };
    if (!Array.isArray(records)) {
      return res.status(400).json({ error: 'Format data nilai raport semester tidak valid.' });
    }
    const normalizeScore = (raw: unknown): number | null => {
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
    };
    const currentList = Array.isArray(state.semesterScores) ? [...state.semesterScores] : [];
    for (const incoming of records) {
      if (!incoming?.classId || !incoming?.studentId) continue;
      const classId = String(incoming.classId).trim();
      const studentId = String(incoming.studentId).trim();
      const academicYear = String(incoming.academicYear || '2026/2027').trim() || '2026/2027';
      const semester: StsSemester =
        incoming.semester === 'Semester 2 (Genap)' ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)';
      const id = `${classId}__${academicYear}__${semester}__${studentId}`;
      const cleanScores: Record<string, number | null> = {};
      if (incoming.scores && typeof incoming.scores === 'object') {
        for (const [subjKey, rawVal] of Object.entries(incoming.scores)) {
          const name = String(subjKey || '').trim();
          if (!name) continue;
          cleanScores[name] = normalizeScore(rawVal);
        }
      }
      const normalized: SemesterScoreRecord = {
        id,
        studentId,
        classId,
        academicYear,
        semester,
        scores: cleanScores,
        updatedAt: new Date().toISOString(),
      };
      const idx = currentList.findIndex((r) => r.id === id);
      if (idx >= 0) {
        currentList[idx] = normalized;
      } else {
        currentList.push(normalized);
      }
    }
    state.semesterScores = currentList;
    writeDb(state, ['sts']);
    return res.json({ ok: true, count: records.length });
  });

  function handleDeleteAllSemesterScores(
    req: express.Request,
    rawClassId: string,
    rawAcademicYear = '',
    rawSemester = ''
  ) {
    if (isStudentActor(req)) {
      return {
        status: 403 as const,
        body: { error: 'Akses ditolak. Portal Siswa tidak diizinkan menghapus semua data Raport-Semester.' },
      };
    }
    const classId = rawClassId.trim();
    const academicYear = rawAcademicYear.trim();
    const semester = rawSemester.trim();
    const state = readDb();
    const existing = Array.isArray(state.semesterScores) ? state.semesterScores : [];
    const matchesTarget = (r: SemesterScoreRecord) => {
      if (!classId) return true;
      if (r.classId !== classId) return false;
      if (academicYear && r.academicYear !== academicYear) return false;
      if (semester && r.semester !== semester) return false;
      return true;
    };
    const targetRecords = existing.filter(matchesTarget);
    const deletedCount = targetRecords.length;
    if (deletedCount > 0) {
      const clsObj = classId ? state.classes.find((c) => c.id === classId) : undefined;
      const periodNote = [academicYear, semester].filter(Boolean).join(' · ');
      archiveDeletedItem({
        entityType: 'semester_scores_bulk',
        categoryLabel: 'Nilai Raport-Semester (Massal)',
        title: classId
          ? `Hapus Data Nilai Raport-Semester Kelas ${clsObj?.name || classId}${periodNote ? ` (${periodNote})` : ''} (${deletedCount} siswa)`
          : `Hapus Semua Data Nilai Raport-Semester (${deletedCount} data)`,
        detail: classId
          ? `${deletedCount} catatan nilai Raport-Semester pada kelas ${clsObj?.name || classId}${periodNote ? ` (${periodNote})` : ''} diarsipkan`
          : `${deletedCount} catatan nilai Raport-Semester di seluruh kelas & semester diarsipkan`,
        itemCount: deletedCount,
        deletedBy: getActorName(req),
        payload: {
          semesterScores: targetRecords,
        },
      });
    }
    state.semesterScores = existing.filter((r) => !matchesTarget(r));
    writeDb(state, ['sts']);
    return { status: 200 as const, body: { ok: true, deletedCount } };
  }

  app.delete('/api/raport-semester/scores', (req, res) => {
    const classId = typeof req.query.classId === 'string' ? req.query.classId : '';
    const academicYear = typeof req.query.academicYear === 'string' ? req.query.academicYear : '';
    const semester = typeof req.query.semester === 'string' ? req.query.semester : '';
    const result = handleDeleteAllSemesterScores(req, classId, academicYear, semester);
    return res.status(result.status).json(result.body);
  });

  app.post('/api/raport-semester/scores/delete-all', (req, res) => {
    const body = (req.body || {}) as {
      classId?: unknown;
      academicYear?: unknown;
      semester?: unknown;
    };
    const classId = typeof body.classId === 'string' ? body.classId : '';
    const academicYear = typeof body.academicYear === 'string' ? body.academicYear : '';
    const semester = typeof body.semester === 'string' ? body.semester : '';
    const result = handleDeleteAllSemesterScores(req, classId, academicYear, semester);
    return res.status(result.status).json(result.body);
  });

  app.put('/api/raport-semester/subject-order', (req, res) => {
    const state = readDb();
    const body = req.body as { order?: unknown };
    if (!Array.isArray(body?.order)) {
      return res.status(400).json({ error: 'Format urutan mata pelajaran tidak valid.' });
    }
    const nextOrder = normalizeSemesterSubjectOrder(body.order);
    state.stsSettings = {
      ...state.stsSettings,
      semesterSubjectOrder: nextOrder,
    };
    writeDb(state, ['settings']);
    return res.json({ ok: true, semesterSubjectOrder: nextOrder });
  });

  app.put('/api/raport-semester/pak-classes', (req, res) => {
    const state = readDb();
    const body = req.body as { classIds?: unknown };
    if (!Array.isArray(body?.classIds)) {
      return res.status(400).json({ error: 'Format daftar kelas aktif PAK tidak valid.' });
    }
    const nextClassIds = normalizeSemesterPakClassIds(body.classIds);
    state.stsSettings = {
      ...state.stsSettings,
      semesterPakClassIds: nextClassIds,
    };
    writeDb(state, ['settings']);
    return res.json({ ok: true, semesterPakClassIds: nextClassIds });
  });

  // --- RAPORT STS: PENGATURAN CETAK RAPOR ---
  app.put('/api/raport-sts/settings', (req, res) => {
    const state = readDb();
    const body = req.body as Partial<StsReportSettings>;

    const validateLogo = (value: unknown, fallback: string): string | null => {
      if (value === undefined) return fallback;
      if (value === '') return '';
      if (typeof value !== 'string') return null;
      const trimmed = normalizeStoredMediaPath(value);
      if (!trimmed) return '';
      if (
        trimmed.startsWith('/api/media-library/drive/') ||
        trimmed.startsWith('/data gambar/') ||
        trimmed.startsWith('/assets/images/') ||
        trimmed.startsWith('/src/assets/') ||
        /^https?:\/\//i.test(trimmed)
      ) {
        return trimmed;
      }
      if (trimmed.length > 1.8 * 1024 * 1024) return null;
      if (!/^data:image\/(png|jpeg|jpg|webp|gif);base64,[A-Za-z0-9+/=]+$/.test(trimmed)) {
        return null;
      }
      return trimmed;
    };

    const nextLogoLeft = validateLogo(body.logoLeft, state.stsSettings.logoLeft || '');
    const nextLogoRight = validateLogo(body.logoRight, state.stsSettings.logoRight || '');
    if (nextLogoLeft === null || nextLogoRight === null) {
      return res.status(400).json({
        error: 'Logo harus berupa gambar PNG, JPG, WEBP, atau GIF yang valid (maksimal 1,5 MB).',
      });
    }

    const existingKop = resolveKopLines(state.stsSettings.kopLines);
    const nextKop = body.kopLines ? resolveKopLines(body.kopLines) : existingKop;

    const updated: StsReportSettings = {
      schoolName: String(
        body.schoolName || nextKop.line3.text || state.stsSettings.schoolName || 'SMP NEGERI 4 TULUNGAGUNG'
      ).trim(),
      schoolAddress: String(
        body.schoolAddress !== undefined
          ? body.schoolAddress
          : nextKop.line5.text || state.stsSettings.schoolAddress || ''
      ).trim(),
      city: String(body.city || state.stsSettings.city || 'Tulungagung').trim(),
      reportDate: String(body.reportDate || state.stsSettings.reportDate || getTodayIso()).trim(),
      principalName: String(
        body.principalName !== undefined ? body.principalName : state.stsSettings.principalName || ''
      ).trim(),
      principalNip: String(
        body.principalNip !== undefined ? body.principalNip : state.stsSettings.principalNip || ''
      ).trim(),
      logoLeft: nextLogoLeft,
      logoRight: nextLogoRight,
      kopLines: nextKop,
      keySubjects: body.keySubjects
        ? normalizeKeySubjects(body.keySubjects)
        : normalizeKeySubjects(state.stsSettings.keySubjects),
      semesterSubjectOrder:
        body.semesterSubjectOrder !== undefined
          ? normalizeSemesterSubjectOrder(body.semesterSubjectOrder)
          : normalizeSemesterSubjectOrder(state.stsSettings.semesterSubjectOrder),
      semesterPakClassIds:
        body.semesterPakClassIds !== undefined
          ? normalizeSemesterPakClassIds(body.semesterPakClassIds)
          : normalizeSemesterPakClassIds(state.stsSettings.semesterPakClassIds),
      showKkm:
        body.showKkm !== undefined
          ? Boolean(body.showKkm)
          : (state.stsSettings.showKkm ?? true),
      showDescription:
        body.showDescription !== undefined
          ? Boolean(body.showDescription)
          : (state.stsSettings.showDescription ?? true),
      printPage: body.printPage
        ? normalizePrintPageSettings(body.printPage)
        : normalizePrintPageSettings(state.stsSettings.printPage),
    };
    state.stsSettings = updated;
    writeDb(state, ['settings']);
    return res.json(updated);
  });

  // --- LOGIN PAGE APPEARANCE SETTINGS ---
  app.put('/api/login-settings', (req, res) => {
    const state = readDb();
    const body = req.body as Partial<LoginAppearanceSettings>;

    const validateImage = (value: unknown, fallback: string): string | null => {
      if (value === undefined) return fallback;
      if (value === '') return '';
      if (typeof value !== 'string') return null;
      const trimmed = normalizeStoredMediaPath(value);
      if (!trimmed) return '';
      if (
        trimmed.startsWith('/api/media-library/drive/') ||
        trimmed.startsWith('/data gambar/') ||
        trimmed.startsWith('/assets/images/') ||
        trimmed.startsWith('/src/assets/') ||
        /^https?:\/\//i.test(trimmed)
      ) {
        return trimmed;
      }
      if (trimmed.length > 4.5 * 1024 * 1024) return null;
      if (!/^data:image\/(png|jpeg|jpg|webp|gif);base64,[A-Za-z0-9+/=]+$/.test(trimmed)) {
        return null;
      }
      return trimmed;
    };

    const current = normalizeLoginSettings(
      state.loginSettings,
      state.stsSettings?.schoolName || 'SMP NEGERI 4 TULUNGAGUNG'
    );
    const nextLogo = validateImage(body.logoUrl, current.logoUrl);
    const nextWebsiteLogo = validateImage(body.websiteLogoUrl, current.websiteLogoUrl || '');
    const nextBg = validateImage(body.backgroundUrl, current.backgroundUrl);
    const nextAppBg = validateImage(body.appBackgroundUrl, current.appBackgroundUrl || '');
    if (nextLogo === null || nextWebsiteLogo === null || nextBg === null || nextAppBg === null) {
      return res.status(400).json({
        error: 'Logo atau background harus berupa gambar PNG, JPG, WEBP, atau GIF yang valid (maksimal 4,5 MB).',
      });
    }

    const updated = normalizeLoginSettings(
      {
        schoolName: body.schoolName !== undefined ? String(body.schoolName) : current.schoolName,
        schoolTagline:
          body.schoolTagline !== undefined ? String(body.schoolTagline) : current.schoolTagline,
        appName: body.appName !== undefined ? String(body.appName).trim() : current.appName,
        logoUrl: nextLogo,
        websiteLogoUrl: nextWebsiteLogo,
        backgroundUrl: nextBg,
        backgroundOpacity:
          body.backgroundOpacity !== undefined
            ? Number(body.backgroundOpacity)
            : current.backgroundOpacity,
        appBackgroundUrl: nextAppBg,
        appBackgroundOpacity:
          body.appBackgroundOpacity !== undefined
            ? Number(body.appBackgroundOpacity)
            : current.appBackgroundOpacity,
      },
      state.stsSettings?.schoolName || 'SMP NEGERI 4 TULUNGAGUNG'
    );

    state.loginSettings = updated;
    writeDb(state, ['settings']);
    return res.json(updated);
  });

  // --- MEDIA LIBRARY (GOOGLE DRIVE FOLDER 1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf) ---
  app.get('/api/media-library/drive/:fileId', async (req, res) => {
    const fileId = String(req.params.fileId || '').trim();
    if (!isValidDriveFileId(fileId)) {
      return res.status(400).json({ error: 'ID file Google Drive tidak valid.' });
    }

    const cached = readCachedDriveMedia(fileId);
    if (cached) {
      res.setHeader('Content-Type', cached.mimeType);
      res.setHeader('Cache-Control', 'public, max-age=3600');
      return res.send(cached.buffer);
    }

    const state = readDb();
    const current = normalizeAutoBackupSettings(state.autoBackupSettings);
    const targetUrl = String(current.evidenceDriveUrl || current.driveUrl || '').trim();
    const folderId =
      extractDriveFolderId(current.evidenceDriveFolderId || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID) ||
      DEFAULT_EVIDENCE_DRIVE_FOLDER_ID;
    const check = validateDriveEndpointUrl(targetUrl);

    if (check.valid) {
      try {
        const fetchUrl = new URL(check.url);
        fetchUrl.searchParams.set('action', 'getFile');
        fetchUrl.searchParams.set('folderId', folderId);
        fetchUrl.searchParams.set('fileId', fileId);

        const driveRes = await fetch(fetchUrl.toString(), {
          method: 'GET',
          redirect: 'follow',
          signal: AbortSignal.timeout(22000),
        });
        const respText = await driveRes.text();
        if (driveRes.ok && !looksLikeHtmlResponse(respText)) {
          const parsed = JSON.parse(respText) as Record<string, unknown>;
          if (parsed && parsed.ok === true && typeof parsed.base64Data === 'string' && parsed.base64Data) {
            const mimeType = /^image\/(png|jpeg|jpg|webp|gif|svg\+xml)$/i.test(String(parsed.mimeType || ''))
              ? String(parsed.mimeType)
              : 'image/jpeg';
            const buffer = Buffer.from(parsed.base64Data.replace(/\s+/g, ''), 'base64');
            if (buffer.length > 0) {
              writeCachedDriveMedia(fileId, mimeType, buffer);
              res.setHeader('Content-Type', mimeType);
              res.setHeader('Cache-Control', 'public, max-age=3600');
              return res.send(buffer);
            }
          }
        }
      } catch {
        // fallback to public Google Drive direct thumbnail below
      }
    }

    try {
      const publicUrl = `https://lh3.googleusercontent.com/d/${encodeURIComponent(fileId)}=w1600`;
      const pubRes = await fetch(publicUrl, {
        method: 'GET',
        redirect: 'follow',
        signal: AbortSignal.timeout(15000),
      });
      const ct = String(pubRes.headers.get('content-type') || '').toLowerCase();
      if (pubRes.ok && ct.startsWith('image/')) {
        const buffer = Buffer.from(await pubRes.arrayBuffer());
        if (buffer.length > 0) {
          writeCachedDriveMedia(fileId, ct.split(';')[0].trim(), buffer);
          res.setHeader('Content-Type', ct.split(';')[0].trim());
          res.setHeader('Cache-Control', 'public, max-age=3600');
          return res.send(buffer);
        }
      }
    } catch {
      // ignore fallback errors
    }

    return res.status(404).json({ error: 'Gambar tidak dapat dimuat dari Google Drive.' });
  });

  app.get('/api/media-library', async (_req, res) => {
    const state = readDb();
    const current = normalizeAutoBackupSettings(state.autoBackupSettings);
    const targetUrl = String(current.evidenceDriveUrl || current.driveUrl || '').trim();
    const folderId =
      extractDriveFolderId(current.evidenceDriveFolderId || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID) ||
      DEFAULT_EVIDENCE_DRIVE_FOLDER_ID;
    const check = validateDriveEndpointUrl(targetUrl);

    if (!check.valid) {
      return res.json({
        folder: `Google Drive (${folderId})`,
        driveFolderId: folderId,
        driveConfigured: false,
        needsScriptUpdate: false,
        message: 'URL Web App Google Apps Script Drive belum diatur di menu Backup & Restore.',
        items: [],
      });
    }

    try {
      const listUrl = new URL(check.url);
      listUrl.searchParams.set('action', 'listFiles');
      listUrl.searchParams.set('folderId', folderId);

      const driveRes = await fetch(listUrl.toString(), {
        method: 'GET',
        redirect: 'follow',
        signal: AbortSignal.timeout(18000),
      });
      const finalUrl = driveRes.url || '';
      if (finalUrl.includes('accounts.google.com')) {
        return res.json({
          folder: `Google Drive (${folderId})`,
          driveFolderId: folderId,
          driveConfigured: true,
          needsScriptUpdate: false,
          message:
            'Web App Apps Script meminta login Google. Ubah "Who has access" menjadi "Anyone" pada menu Backup & Restore.',
          items: [],
        });
      }

      const respText = await driveRes.text();
      if (!driveRes.ok || looksLikeHtmlResponse(respText)) {
        return res.json({
          folder: `Google Drive (${folderId})`,
          driveFolderId: folderId,
          driveConfigured: true,
          needsScriptUpdate: false,
          message:
            'URL Apps Script tidak merespons JSON yang valid. Pastikan deployment aktif dengan akses "Anyone".',
          items: [],
        });
      }

      let parsedJson: Record<string, unknown> | null = null;
      try {
        parsedJson = JSON.parse(respText) as Record<string, unknown>;
      } catch {
        parsedJson = null;
      }

      if (!parsedJson || parsedJson.ok !== true) {
        const detail = parsedJson?.error ? String(parsedJson.error) : 'Respons Apps Script tidak valid.';
        return res.json({
          folder: `Google Drive (${folderId})`,
          driveFolderId: folderId,
          driveConfigured: true,
          needsScriptUpdate: false,
          message: `Gagal membaca isi folder Google Drive: ${detail}`,
          items: [],
        });
      }

      const supportsGallery =
        parsedJson.action === 'listFiles' ||
        parsedJson.supportsGallery === true ||
        Array.isArray(parsedJson.items);
      if (!supportsGallery) {
        return res.json({
          folder: `Google Drive (${folderId})`,
          driveFolderId: folderId,
          driveConfigured: true,
          needsScriptUpdate: true,
          message:
            'Skrip Google Apps Script perlu diperbarui agar isi folder Drive dapat dibaca. Buka menu Backup & Restore -> salin skrip terbaru -> Deploy -> Manage deployments -> Edit -> New version.',
          items: [],
        });
      }

      const usageMap = buildMediaUsageMap(state);
      const rawItems = Array.isArray(parsedJson.items) ? parsedJson.items : [];
      const items: MediaLibraryItem[] = [];
      for (const rawEntry of rawItems) {
        if (!rawEntry || typeof rawEntry !== 'object') continue;
        const entry = rawEntry as Record<string, unknown>;
        const fid = String(entry.fileId || '').trim();
        if (!isValidDriveFileId(fid)) continue;
        const fname = String(entry.filename || `${fid}.jpg`).trim();
        const usedBy = usageMap.get(`drive:${fid}`) || usageMap.get(fname) || [];
        items.push({
          filename: fname,
          fileId: fid,
          url: `/api/media-library/drive/${fid}`,
          driveUrl:
            typeof entry.fileUrl === 'string' && entry.fileUrl.trim()
              ? entry.fileUrl.trim()
              : `https://drive.google.com/file/d/${fid}/view`,
          sizeBytes: Math.max(0, Math.round(Number(entry.sizeBytes) || 0)),
          updatedAt: String(entry.updatedAt || new Date().toISOString()),
          usedBy,
          isInUse: usedBy.length > 0,
          source: 'drive',
        });
      }

      const folderName =
        typeof parsedJson.folderName === 'string' && parsedJson.folderName.trim()
          ? parsedJson.folderName.trim()
          : '';
      return res.json({
        folder: folderName ? `${folderName} (${folderId})` : `Google Drive (${folderId})`,
        driveFolderId: folderId,
        driveConfigured: true,
        needsScriptUpdate: false,
        items,
      });
    } catch (err) {
      const detail = err instanceof Error ? err.message : 'Koneksi gagal';
      return res.json({
        folder: `Google Drive (${folderId})`,
        driveFolderId: folderId,
        driveConfigured: true,
        needsScriptUpdate: false,
        message: `Gagal menghubungi folder Google Drive (${detail}).`,
        items: [],
      });
    }
  });

  app.post('/api/media-library', async (req, res) => {
    const { filename, dataUrl, category } = req.body as {
      filename?: string;
      dataUrl?: string;
      category?: string;
    };
    const rawData = typeof dataUrl === 'string' ? dataUrl.trim() : '';
    const match = rawData.match(/^data:image\/(png|jpeg|jpg|webp|gif);base64,([A-Za-z0-9+/=]+)$/i);
    if (!match) {
      return res.status(400).json({
        error: 'Berkas harus berupa gambar PNG, JPG, WEBP, atau GIF yang valid.',
      });
    }
    if (rawData.length > 4.8 * 1024 * 1024) {
      return res.status(400).json({
        error: 'Ukuran file gambar maksimal 4,5 MB.',
      });
    }
    const rawExt = match[1].toLowerCase();
    const ext = rawExt === 'jpeg' ? 'jpg' : rawExt;
    const mimeType = `image/${rawExt === 'jpg' ? 'jpeg' : rawExt}`;
    const prefix =
      category === 'logo' ? 'logo_' : category === 'background' ? 'bg_' : 'gambar_';
    const baseInput = path.basename(String(filename || ''), path.extname(String(filename || '')));
    const cleanSlug = baseInput
      .toLowerCase()
      .replace(/[^a-z0-9_-]+/g, '_')
      .replace(/^_+|_+$/g, '')
      .slice(0, 40);
    const stem = cleanSlug || `${prefix}upload`;
    const stamped = `${stem}_${Date.now().toString(36)}.${ext}`;
    const buffer = Buffer.from(match[2], 'base64');
    if (buffer.length === 0 || buffer.length > 4.5 * 1024 * 1024) {
      return res.status(400).json({ error: 'Data gambar kosong atau melebihi batas 4,5 MB.' });
    }

    const state = readDb();
    const current = normalizeAutoBackupSettings(state.autoBackupSettings);
    const targetUrl = String(current.evidenceDriveUrl || current.driveUrl || '').trim();
    const folderId =
      extractDriveFolderId(current.evidenceDriveFolderId || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID) ||
      DEFAULT_EVIDENCE_DRIVE_FOLDER_ID;
    const check = validateDriveEndpointUrl(targetUrl);
    if (!check.valid) {
      return res.status(400).json({
        error: `Konfigurasi Google Drive di menu Backup & Restore belum lengkap (${check.reason}).`,
      });
    }

    try {
      const uploadRes = await fetch(check.url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        redirect: 'follow',
        signal: AbortSignal.timeout(45000),
        body: JSON.stringify({
          filename: stamped,
          mimeType,
          encoding: 'base64',
          base64Data: match[2],
          folderId,
          makePublic: true,
          appName: 'RuangKelas-Galeri',
          triggerSource: 'media-library',
        }),
      });

      const finalUrl = uploadRes.url || '';
      if (finalUrl.includes('accounts.google.com')) {
        return res.status(502).json({
          error:
            'Web App Apps Script meminta login Google. Ubah "Who has access" menjadi "Anyone" pada menu Backup & Restore.',
        });
      }

      const respText = await uploadRes.text();
      if (!uploadRes.ok || looksLikeHtmlResponse(respText)) {
        return res.status(502).json({
          error:
            'Gagal mengunggah gambar ke Google Drive. Pastikan URL Web App Apps Script sudah benar.',
        });
      }

      let parsedJson: Record<string, unknown> | null = null;
      try {
        parsedJson = JSON.parse(respText) as Record<string, unknown>;
      } catch {
        parsedJson = null;
      }

      if (!parsedJson || parsedJson.ok !== true) {
        const detail = parsedJson?.error ? String(parsedJson.error) : 'Respons Apps Script tidak valid.';
        return res.status(502).json({ error: `Gagal menyimpan ke Google Drive: ${detail}` });
      }

      const confirmedFileId = String(parsedJson.fileId || parsedJson.id || '').trim();
      if (!isValidDriveFileId(confirmedFileId)) {
        return res.status(502).json({
          error: 'Apps Script tidak mengembalikan ID file Google Drive yang valid.',
        });
      }

      if (isAppsScriptHost(check.url) && parsedJson.encoding !== 'base64') {
        return res.status(502).json({
          error:
            'Skrip Google Apps Script masih versi lama. Salin skrip terbaru di Backup & Restore lalu Deploy -> Manage deployments -> Edit -> New version.',
        });
      }

      const returnedFolderId = String(parsedJson.folderId || '').trim();
      if (folderId && returnedFolderId && returnedFolderId !== folderId) {
        return res.status(502).json({
          error: `File tersimpan ke folder lain (${returnedFolderId}), bukan folder target (${folderId}).`,
        });
      }

      writeCachedDriveMedia(confirmedFileId, mimeType, buffer);

      const confirmedName = String(parsedJson.fileName || stamped).trim();
      const created: MediaLibraryItem = {
        filename: confirmedName,
        fileId: confirmedFileId,
        url: `/api/media-library/drive/${confirmedFileId}`,
        driveUrl:
          typeof parsedJson.fileUrl === 'string' && parsedJson.fileUrl.trim()
            ? parsedJson.fileUrl.trim()
            : `https://drive.google.com/file/d/${confirmedFileId}/view`,
        sizeBytes: buffer.length,
        updatedAt: new Date().toISOString(),
        usedBy: [],
        isInUse: false,
        source: 'drive',
      };
      return res.status(201).json({ ok: true, item: created });
    } catch (err) {
      const detail = err instanceof Error ? err.message : 'Koneksi gagal';
      return res.status(502).json({
        error: `Gagal mengunggah gambar ke Google Drive (${detail}).`,
      });
    }
  });

  app.delete('/api/media-library/:filename', async (req, res) => {
    const rawParam = String(req.params.filename || '').trim();
    if (!rawParam) {
      return res.status(400).json({ error: 'ID atau nama berkas gambar tidak valid.' });
    }

    const state = readDb();
    const usageMap = buildMediaUsageMap(state);

    // Check if param is a Google Drive fileId (doesn't have image file extension)
    const hasImageExt = /\.(png|jpe?g|webp|gif|svg)$/i.test(rawParam);
    if (!hasImageExt && isValidDriveFileId(rawParam)) {
      const usedBy = usageMap.get(`drive:${rawParam}`) || [];
      if (usedBy.length > 0) {
        return res.status(409).json({
          error: `Gambar ini masih sedang dipakai (${usedBy.join(', ')}). Ganti atau kosongkan penggunaannya terlebih dahulu sebelum menghapus.`,
        });
      }

      const current = normalizeAutoBackupSettings(state.autoBackupSettings);
      const targetUrl = String(current.evidenceDriveUrl || current.driveUrl || '').trim();
      const folderId =
        extractDriveFolderId(current.evidenceDriveFolderId || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID) ||
        DEFAULT_EVIDENCE_DRIVE_FOLDER_ID;
      const check = validateDriveEndpointUrl(targetUrl);
      if (!check.valid) {
        return res.status(400).json({
          error: `Konfigurasi Google Drive di menu Backup & Restore belum lengkap (${check.reason}).`,
        });
      }

      try {
        const delRes = await fetch(check.url, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          redirect: 'follow',
          signal: AbortSignal.timeout(20000),
          body: JSON.stringify({
            action: 'deleteFile',
            fileId: rawParam,
            folderId,
          }),
        });
        const respText = await delRes.text();
        if (!delRes.ok || looksLikeHtmlResponse(respText)) {
          return res.status(502).json({
            error: 'Gagal menghapus file di Google Drive. Pastikan skrip Apps Script sudah versi terbaru.',
          });
        }
        const parsed = JSON.parse(respText) as Record<string, unknown>;
        if (!parsed || parsed.ok !== true) {
          const detail = parsed?.error ? String(parsed.error) : 'Respons Apps Script tidak valid.';
          return res.status(502).json({
            error: `Gagal menghapus file di Google Drive: ${detail}`,
          });
        }
        removeCachedDriveMedia(rawParam);
        return res.json({ ok: true, deletedFilename: rawParam });
      } catch (err) {
        const detail = err instanceof Error ? err.message : 'Koneksi gagal';
        return res.status(502).json({
          error: `Gagal menghapus file di Google Drive (${detail}).`,
        });
      }
    }

    ensureMediaDir();
    const safeName = path.basename(rawParam);
    if (!safeName || safeName !== rawParam || !/^[A-Za-z0-9._-]+$/.test(safeName)) {
      return res.status(400).json({ error: 'Nama berkas gambar tidak valid.' });
    }
    const targetPath = path.join(MEDIA_DIR, safeName);
    if (!fs.existsSync(targetPath) || !fs.statSync(targetPath).isFile()) {
      return res.status(404).json({ error: 'File gambar tidak ditemukan.' });
    }
    const usedBy = usageMap.get(safeName) || [];
    if (usedBy.length > 0) {
      return res.status(409).json({
        error: `Gambar ini masih sedang dipakai (${usedBy.join(', ')}). Ganti atau kosongkan penggunaannya terlebih dahulu sebelum menghapus.`,
      });
    }
    fs.unlinkSync(targetPath);
    return res.json({ ok: true, deletedFilename: safeName });
  });

  // --- MATA PELAJARAN (SUBJECTS) ---
  app.post('/api/subjects', (req, res) => {
    const state = readDb();
    const { code, name, group, kkm, hoursPerWeek, teacherName, status } = req.body;
    const cleanName = String(name || '').trim();
    if (!cleanName) {
      return res.status(400).json({ error: 'Nama mata pelajaran wajib diisi.' });
    }
    const duplicate = state.subjectItems.some(
      (s) => s.name.toLowerCase() === cleanName.toLowerCase()
    );
    if (duplicate) {
      return res.status(409).json({ error: 'Mata pelajaran dengan nama tersebut sudah terdaftar.' });
    }
    const allowedGroups: SubjectGroup[] = [
      'Umum',
      'MIPA & Teknologi',
      'Bahasa & Sastra',
      'Keterampilan & Muatan Lokal',
    ];
    const resolvedGroup: SubjectGroup = allowedGroups.includes(group) ? group : 'Umum';
    const created: SubjectItem = {
      id: uid('sub'),
      code: String(code || `MP-${String(state.subjectItems.length + 1).padStart(2, '0')}`).trim(),
      name: cleanName,
      group: resolvedGroup,
      kkm: Math.max(0, Math.min(100, Math.round(Number(kkm ?? 75) || 75))),
      hoursPerWeek: Math.max(1, Math.min(20, Math.round(Number(hoursPerWeek ?? 2) || 2))),
      teacherName: String(teacherName || 'Guru Mata Pelajaran').trim(),
      status: status === 'Nonaktif' ? 'Nonaktif' : 'Aktif',
    };
    state.subjectItems.push(created);
    state.subjects = syncSubjectsList(state.subjectItems);
    writeDb(state, ['master']);
    return res.status(201).json(created);
  });

  app.put('/api/subjects/:id', (req, res) => {
    const state = readDb();
    const idx = state.subjectItems.findIndex((s) => s.id === req.params.id);
    if (idx === -1) return res.status(404).json({ error: 'Mata pelajaran tidak ditemukan.' });
    const prev = state.subjectItems[idx];
    const nextName = String(req.body.name ?? prev.name).trim();
    if (!nextName) {
      return res.status(400).json({ error: 'Nama mata pelajaran tidak boleh kosong.' });
    }
    const duplicate = state.subjectItems.some(
      (s) => s.id !== req.params.id && s.name.toLowerCase() === nextName.toLowerCase()
    );
    if (duplicate) {
      return res.status(409).json({ error: 'Nama mata pelajaran sudah digunakan.' });
    }
    const allowedGroups: SubjectGroup[] = [
      'Umum',
      'MIPA & Teknologi',
      'Bahasa & Sastra',
      'Keterampilan & Muatan Lokal',
    ];
    const resolvedGroup: SubjectGroup = allowedGroups.includes(req.body.group)
      ? req.body.group
      : prev.group;

    const updated: SubjectItem = {
      id: req.params.id,
      code: String(req.body.code ?? prev.code).trim(),
      name: nextName,
      group: resolvedGroup,
      kkm:
        req.body.kkm !== undefined
          ? Math.max(0, Math.min(100, Math.round(Number(req.body.kkm) || 0)))
          : prev.kkm,
      hoursPerWeek:
        req.body.hoursPerWeek !== undefined
          ? Math.max(1, Math.min(20, Math.round(Number(req.body.hoursPerWeek) || 1)))
          : prev.hoursPerWeek,
      teacherName: String(req.body.teacherName ?? prev.teacherName).trim(),
      status: req.body.status === 'Nonaktif' ? 'Nonaktif' : req.body.status === 'Aktif' ? 'Aktif' : prev.status,
    };

    // Propagate rename safely to grades, katrol, materials, stsScores, and homeroomTeachers
    if (prev.name !== updated.name) {
      state.grades = state.grades.map((g) =>
        g.subject === prev.name
          ? { ...g, subject: updated.name, id: `${g.classId}__${updated.name}__${g.studentId}` }
          : g
      );
      state.katrolConfigs = state.katrolConfigs.map((k) =>
        k.subject === prev.name
          ? { ...k, subject: updated.name, id: `${k.classId}__${updated.name}` }
          : k
      );
      state.materials = state.materials.map((m) =>
        m.subject === prev.name ? { ...m, subject: updated.name } : m
      );
      state.stsScores = state.stsScores.map((r) =>
        r.subject === prev.name
          ? {
              ...r,
              subject: updated.name,
              id: `${r.classId}__${r.academicYear}__${r.semester}__${updated.name}__${r.studentId}`,
            }
          : r
      );
      state.semesterScores = (state.semesterScores || []).map((rec) => {
        if (!rec.scores || !Object.prototype.hasOwnProperty.call(rec.scores, prev.name)) {
          return rec;
        }
        const nextScores = { ...rec.scores };
        if (!Object.prototype.hasOwnProperty.call(nextScores, updated.name)) {
          nextScores[updated.name] = nextScores[prev.name];
        }
        delete nextScores[prev.name];
        return { ...rec, scores: nextScores };
      });
      state.homeroomTeachers = state.homeroomTeachers.map((t) =>
        t.subjectSpecialty === prev.name ? { ...t, subjectSpecialty: updated.name } : t
      );
    }

    state.subjectItems[idx] = updated;
    state.subjects = syncSubjectsList(state.subjectItems);
    writeDb(state, ['master', 'grades', 'learning', 'sts']);
    return res.json(updated);
  });

  app.delete('/api/subjects/:id', (req, res) => {
    const state = readDb();
    const target = state.subjectItems.find((s) => s.id === req.params.id);
    if (target) {
      archiveDeletedItem({
        entityType: 'subject',
        categoryLabel: 'Mata Pelajaran',
        title: `${target.name} (${target.code})`,
        detail: `${target.group} · KKM ${target.kkm} · ${target.teacherName}`,
        itemCount: 1,
        deletedBy: getActorName(req),
        payload: { subjectItem: target },
      });
    }
    state.subjectItems = state.subjectItems.filter((s) => s.id !== req.params.id);
    state.subjects = syncSubjectsList(state.subjectItems);
    writeDb(state, ['master']);
    return res.json({ ok: true });
  });

  function sqlEscape(val: unknown): string {
    if (val === null || val === undefined) return 'NULL';
    if (typeof val === 'boolean') return val ? '1' : '0';
    if (typeof val === 'number') return Number.isFinite(val) ? String(val) : 'NULL';
    const str = String(val);
    return `'` + str.replace(/[\0\n\r\x1a\\']/g, (char) => {
      switch (char) {
        case '\0': return '\\0';
        case '\n': return '\\n';
        case '\r': return '\\r';
        case '\x1a': return '\\Z';
        case '\\': return '\\\\';
        case '\'': return '\\\'';
        default: return char;
      }
    }) + `'`;
  }

  function toMysqlDatetime(val: unknown): string | null {
    if (typeof val !== 'string' || !val.trim()) return null;
    const d = new Date(val);
    if (Number.isNaN(d.getTime())) {
      const m = val.trim().match(/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})/);
      if (m) return `${m[1]} ${m[2]}`;
      if (/^\d{4}-\d{2}-\d{2}$/.test(val.trim())) return `${val.trim()} 00:00:00`;
      return null;
    }
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())} ${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}:${pad(d.getUTCSeconds())}`;
  }

  function generateSqlDump(state: SchoolState): string {
    const trash = readTrash();
    const todayIso = new Date().toISOString().slice(0, 10);
    const lines: string[] = [];

    lines.push('-- ==========================================================================');
    lines.push('-- Sistem Kelas Sekolah Digital (RuangKelas) - Complete Live SQL Dump');
    lines.push(`-- Generated dynamically on ${new Date().toISOString()}`);
    lines.push('-- Target: MySQL / MariaDB / phpMyAdmin (PHP 8.0+)');
    lines.push('-- Target Database Name: sekolahku');
    lines.push('-- ==========================================================================');
    lines.push('');
    lines.push('SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";');
    lines.push('SET AUTOCOMMIT = 0;');
    lines.push('START TRANSACTION;');
    lines.push('SET time_zone = "+00:00";');
    lines.push('');
    lines.push('/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;');
    lines.push('/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;');
    lines.push('/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;');
    lines.push('/*!40101 SET NAMES utf8mb4 */;');
    lines.push('');
    lines.push('SET FOREIGN_KEY_CHECKS = 0;');
    lines.push('');

    // 1. users
    lines.push('DROP TABLE IF EXISTS `users`;');
    lines.push('CREATE TABLE `users` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `username` varchar(64) NOT NULL,');
    lines.push('  `password` varchar(255) NOT NULL,');
    lines.push('  `name` varchar(128) NOT NULL,');
    lines.push('  `role` varchar(32) NOT NULL,');
    lines.push('  `student_id` varchar(64) DEFAULT NULL,');
    lines.push('  `class_id` varchar(64) DEFAULT NULL,');
    lines.push('  `lock_login_selection` tinyint(1) NOT NULL DEFAULT 0,');
    lines.push('  `allowed_menus` text DEFAULT NULL,');
    lines.push('  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const u of state.users || []) {
      if (!u?.id) continue;
      const menus = Array.isArray(u.allowedMenus) ? JSON.stringify(u.allowedMenus) : null;
      const lockedFlag =
        (u.role === 'siswa' || (u.role === 'sekretaris' && u.classId)) && u.lockLoginSelection
          ? 1
          : 0;
      lines.push(
        `INSERT INTO \`users\` (\`id\`, \`username\`, \`password\`, \`name\`, \`role\`, \`student_id\`, \`class_id\`, \`lock_login_selection\`, \`allowed_menus\`) VALUES (${[
          sqlEscape(u.id),
          sqlEscape(u.username || ''),
          sqlEscape(u.password !== undefined ? u.password : 'admin'),
          sqlEscape(u.name || ''),
          sqlEscape(u.role || 'guru'),
          sqlEscape(u.studentId || null),
          sqlEscape(u.classId || null),
          String(lockedFlag),
          sqlEscape(menus),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 2. classes
    lines.push('DROP TABLE IF EXISTS `classes`;');
    lines.push('CREATE TABLE `classes` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `name` varchar(64) NOT NULL,');
    lines.push('  `grade_level` varchar(32) NOT NULL,');
    lines.push('  `homeroom_teacher` varchar(128) DEFAULT NULL,');
    lines.push('  `academic_year` varchar(32) NOT NULL,');
    lines.push('  `capacity` int(11) NOT NULL DEFAULT 32,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const c of state.classes || []) {
      if (!c?.id) continue;
      lines.push(
        `INSERT INTO \`classes\` (\`id\`, \`name\`, \`grade_level\`, \`homeroom_teacher\`, \`academic_year\`, \`capacity\`) VALUES (${[
          sqlEscape(c.id),
          sqlEscape(c.name || ''),
          sqlEscape(c.gradeLevel || 'Kelas X'),
          sqlEscape(c.homeroomTeacher || ''),
          sqlEscape(c.academicYear || '2026/2027'),
          Number(c.capacity ?? 32),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 3. homeroom_teachers
    lines.push('DROP TABLE IF EXISTS `homeroom_teachers`;');
    lines.push('CREATE TABLE `homeroom_teachers` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `nip` varchar(64) DEFAULT NULL,');
    lines.push('  `name` varchar(128) NOT NULL,');
    lines.push('  `subject_specialty` varchar(128) DEFAULT NULL,');
    lines.push('  `phone` varchar(32) DEFAULT NULL,');
    lines.push('  `email` varchar(128) DEFAULT NULL,');
    lines.push('  `class_id` varchar(64) NOT NULL,');
    lines.push("  `status` varchar(32) NOT NULL DEFAULT 'Aktif',");
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const t of state.homeroomTeachers || []) {
      if (!t?.id) continue;
      lines.push(
        `INSERT INTO \`homeroom_teachers\` (\`id\`, \`nip\`, \`name\`, \`subject_specialty\`, \`phone\`, \`email\`, \`class_id\`, \`status\`) VALUES (${[
          sqlEscape(t.id),
          sqlEscape(t.nip || ''),
          sqlEscape(t.name || ''),
          sqlEscape(t.subjectSpecialty || ''),
          sqlEscape(t.phone || ''),
          sqlEscape(t.email || ''),
          sqlEscape(t.classId || ''),
          sqlEscape(t.status === 'Nonaktif' ? 'Nonaktif' : 'Aktif'),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 4. students
    lines.push('DROP TABLE IF EXISTS `students`;');
    lines.push('CREATE TABLE `students` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `nis` varchar(32) NOT NULL,');
    lines.push('  `nisn` varchar(32) DEFAULT NULL,');
    lines.push('  `name` varchar(128) NOT NULL,');
    lines.push('  `class_id` varchar(64) NOT NULL,');
    lines.push("  `gender` enum('L','P') NOT NULL,");
    lines.push("  `parent_phone` varchar(64) DEFAULT '-',");
    lines.push("  `status` varchar(32) NOT NULL DEFAULT 'Aktif',");
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const s of state.students || []) {
      if (!s?.id) continue;
      lines.push(
        `INSERT INTO \`students\` (\`id\`, \`nis\`, \`nisn\`, \`name\`, \`class_id\`, \`gender\`, \`parent_phone\`, \`status\`) VALUES (${[
          sqlEscape(s.id),
          sqlEscape(s.nis || ''),
          sqlEscape(s.nisn || ''),
          sqlEscape(s.name || ''),
          sqlEscape(s.classId || ''),
          sqlEscape(s.gender === 'P' ? 'P' : 'L'),
          sqlEscape(s.parentPhone || '-'),
          sqlEscape(s.status || 'Aktif'),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 5. subject_items
    lines.push('DROP TABLE IF EXISTS `subject_items`;');
    lines.push('CREATE TABLE `subject_items` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `code` varchar(32) NOT NULL,');
    lines.push('  `name` varchar(128) NOT NULL,');
    lines.push("  `subject_group` varchar(64) NOT NULL DEFAULT 'Umum',");
    lines.push('  `kkm` int(11) NOT NULL DEFAULT 75,');
    lines.push('  `hours_per_week` int(11) NOT NULL DEFAULT 2,');
    lines.push('  `teacher_name` varchar(128) DEFAULT NULL,');
    lines.push("  `status` varchar(32) NOT NULL DEFAULT 'Aktif',");
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const sub of state.subjectItems || []) {
      if (!sub?.id) continue;
      lines.push(
        `INSERT INTO \`subject_items\` (\`id\`, \`code\`, \`name\`, \`subject_group\`, \`kkm\`, \`hours_per_week\`, \`teacher_name\`, \`status\`) VALUES (${[
          sqlEscape(sub.id),
          sqlEscape(sub.code || ''),
          sqlEscape(sub.name || ''),
          sqlEscape(sub.group || 'Umum'),
          Number(sub.kkm ?? 75),
          Number(sub.hoursPerWeek ?? 2),
          sqlEscape(sub.teacherName || ''),
          sqlEscape(sub.status === 'Nonaktif' ? 'Nonaktif' : 'Aktif'),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 6. grades
    lines.push('DROP TABLE IF EXISTS `grades`;');
    lines.push('CREATE TABLE `grades` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `student_id` varchar(64) NOT NULL,');
    lines.push('  `class_id` varchar(64) NOT NULL,');
    lines.push('  `subject` varchar(128) NOT NULL,');
    lines.push('  `tugas_json` text DEFAULT NULL,');
    lines.push('  `ph_json` text DEFAULT NULL,');
    lines.push('  `sts` int(11) DEFAULT NULL,');
    lines.push('  `sas` int(11) DEFAULT NULL,');
    lines.push('  `karakter_json` text DEFAULT NULL,');
    lines.push('  `updated_at` datetime DEFAULT NULL,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const g of state.grades || []) {
      if (!g) continue;
      const gid = g.id || `${g.classId}__${g.subject}__${g.studentId}`;
      lines.push(
        `INSERT INTO \`grades\` (\`id\`, \`student_id\`, \`class_id\`, \`subject\`, \`tugas_json\`, \`ph_json\`, \`sts\`, \`sas\`, \`karakter_json\`, \`updated_at\`) VALUES (${[
          sqlEscape(gid),
          sqlEscape(g.studentId || ''),
          sqlEscape(g.classId || ''),
          sqlEscape(g.subject || ''),
          sqlEscape(JSON.stringify(g.tugas ?? [null, null, null, null, null, null, null])),
          sqlEscape(JSON.stringify(g.ph ?? [null, null, null, null, null, null])),
          g.sts !== null && g.sts !== undefined ? Math.round(Number(g.sts)) : 'NULL',
          g.sas !== null && g.sas !== undefined ? Math.round(Number(g.sas)) : 'NULL',
          sqlEscape(JSON.stringify(g.karakter ?? [null, null, null])),
          sqlEscape(toMysqlDatetime(g.updatedAt)),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 7. katrol_configs
    lines.push('DROP TABLE IF EXISTS `katrol_configs`;');
    lines.push('CREATE TABLE `katrol_configs` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `class_id` varchar(64) NOT NULL,');
    lines.push('  `subject` varchar(128) NOT NULL,');
    lines.push('  `sts_min` int(11) NOT NULL DEFAULT 75,');
    lines.push('  `sts_max` int(11) NOT NULL DEFAULT 95,');
    lines.push('  `sas_min` int(11) NOT NULL DEFAULT 75,');
    lines.push('  `sas_max` int(11) NOT NULL DEFAULT 96,');
    lines.push("  `scale_base` varchar(32) NOT NULL DEFAULT 'class',");
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const k of state.katrolConfigs || []) {
      if (!k) continue;
      const kid = k.id || `${k.classId}__${k.subject}`;
      lines.push(
        `INSERT INTO \`katrol_configs\` (\`id\`, \`class_id\`, \`subject\`, \`sts_min\`, \`sts_max\`, \`sas_min\`, \`sas_max\`, \`scale_base\`) VALUES (${[
          sqlEscape(kid),
          sqlEscape(k.classId || ''),
          sqlEscape(k.subject || ''),
          Number(k.stsMin ?? 75),
          Number(k.stsMax ?? 95),
          Number(k.sasMin ?? 75),
          Number(k.sasMax ?? 96),
          sqlEscape((k.scaleBase as string) === 'global' ? 'global' : k.scaleBase === 'hundred' ? 'hundred' : 'class'),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 8. materials
    lines.push('DROP TABLE IF EXISTS `materials`;');
    lines.push('CREATE TABLE `materials` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `title` varchar(255) NOT NULL,');
    lines.push('  `subject` varchar(128) NOT NULL,');
    lines.push('  `class_id` varchar(255) NOT NULL,');
    lines.push('  `target_class_ids` text DEFAULT NULL,');
    lines.push('  `type` varchar(64) NOT NULL,');
    lines.push('  `summary` text DEFAULT NULL,');
    lines.push('  `content` longtext DEFAULT NULL,');
    lines.push('  `resource_url` text DEFAULT NULL,');
    lines.push('  `cover_image` text DEFAULT NULL,');
    lines.push('  `author_name` varchar(128) DEFAULT NULL,');
    lines.push('  `published_at` varchar(32) DEFAULT NULL,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const m of state.materials || []) {
      if (!m?.id) continue;
      const tIds = Array.isArray(m.classIds) && m.classIds.length > 0
        ? m.classIds
        : String(m.classId || 'ALL').split(',').map((s) => s.trim()).filter(Boolean);
      const normTIds = tIds.length === 0 || tIds.includes('ALL') ? ['ALL'] : Array.from(new Set(tIds));
      lines.push(
        `INSERT INTO \`materials\` (\`id\`, \`title\`, \`subject\`, \`class_id\`, \`target_class_ids\`, \`type\`, \`summary\`, \`content\`, \`resource_url\`, \`cover_image\`, \`author_name\`, \`published_at\`) VALUES (${[
          sqlEscape(m.id),
          sqlEscape(m.title || ''),
          sqlEscape(m.subject || ''),
          sqlEscape(normTIds.join(',')),
          sqlEscape(JSON.stringify(normTIds)),
          sqlEscape(m.type || 'Modul'),
          sqlEscape(m.summary || ''),
          sqlEscape(m.content || ''),
          sqlEscape(m.resourceUrl || ''),
          sqlEscape(m.coverImage ? normalizeStoredMediaPath(m.coverImage) : null),
          sqlEscape(m.authorName || ''),
          sqlEscape(m.publishedAt || todayIso),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 9. curhat_entries
    lines.push('DROP TABLE IF EXISTS `curhat_entries`;');
    lines.push('CREATE TABLE `curhat_entries` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `student_name` varchar(128) NOT NULL,');
    lines.push('  `is_anonymous` tinyint(1) NOT NULL DEFAULT 0,');
    lines.push('  `class_id` varchar(64) NOT NULL,');
    lines.push('  `category` varchar(64) NOT NULL,');
    lines.push('  `mood` varchar(64) NOT NULL,');
    lines.push('  `message` text NOT NULL,');
    lines.push("  `status` varchar(32) NOT NULL DEFAULT 'Menunggu',");
    lines.push('  `teacher_reply` text DEFAULT NULL,');
    lines.push('  `replied_at` varchar(32) DEFAULT NULL,');
    lines.push('  `created_at` varchar(32) DEFAULT NULL,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const c of state.curhat || []) {
      if (!c?.id) continue;
      lines.push(
        `INSERT INTO \`curhat_entries\` (\`id\`, \`student_name\`, \`is_anonymous\`, \`class_id\`, \`category\`, \`mood\`, \`message\`, \`status\`, \`teacher_reply\`, \`replied_at\`, \`created_at\`) VALUES (${[
          sqlEscape(c.id),
          sqlEscape(c.studentName || 'Siswa Anonim'),
          c.isAnonymous ? 1 : 0,
          sqlEscape(c.classId || ''),
          sqlEscape(c.category || 'Lainnya'),
          sqlEscape(c.mood || 'Netral'),
          sqlEscape(c.message || ''),
          sqlEscape(c.status || 'Menunggu'),
          sqlEscape(c.teacherReply || ''),
          sqlEscape(c.repliedAt || ''),
          sqlEscape(c.createdAt || todayIso),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 10. violation_rules
    lines.push('DROP TABLE IF EXISTS `violation_rules`;');
    lines.push('CREATE TABLE `violation_rules` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `code` varchar(32) NOT NULL,');
    lines.push('  `name` varchar(255) NOT NULL,');
    lines.push('  `category` varchar(32) NOT NULL,');
    lines.push('  `points` int(11) NOT NULL,');
    lines.push('  `sanction_guide` text DEFAULT NULL,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const r of state.violationRules || []) {
      if (!r?.id) continue;
      lines.push(
        `INSERT INTO \`violation_rules\` (\`id\`, \`code\`, \`name\`, \`category\`, \`points\`, \`sanction_guide\`) VALUES (${[
          sqlEscape(r.id),
          sqlEscape(r.code || ''),
          sqlEscape(r.name || ''),
          sqlEscape(r.category || 'Ringan'),
          Number(r.points ?? 5),
          sqlEscape(r.sanctionGuide || ''),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 11. discipline_records
    lines.push('DROP TABLE IF EXISTS `discipline_records`;');
    lines.push('CREATE TABLE `discipline_records` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `date` varchar(32) NOT NULL,');
    lines.push('  `class_id` varchar(64) NOT NULL,');
    lines.push('  `student_id` varchar(64) NOT NULL,');
    lines.push('  `rule_id` varchar(64) DEFAULT NULL,');
    lines.push('  `violation_name` varchar(255) NOT NULL,');
    lines.push('  `category` varchar(32) NOT NULL,');
    lines.push('  `points` int(11) NOT NULL,');
    lines.push('  `description` text DEFAULT NULL,');
    lines.push('  `reported_by` varchar(128) DEFAULT NULL,');
    lines.push("  `follow_up_status` varchar(64) NOT NULL DEFAULT 'Belum Ditindak',");
    lines.push('  `follow_up_action` text DEFAULT NULL,');
    lines.push('  `follow_up_date` varchar(32) DEFAULT NULL,');
    lines.push('  `follow_up_by` varchar(128) DEFAULT NULL,');
    lines.push('  `follow_up_attachments` longtext DEFAULT NULL,');
    lines.push('  `created_at` datetime DEFAULT NULL,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const d of state.disciplineRecords || []) {
      if (!d?.id) continue;
      const attachmentsJson = Array.isArray(d.followUpAttachments) && d.followUpAttachments.length > 0
        ? JSON.stringify(d.followUpAttachments)
        : '[]';
      lines.push(
        `INSERT INTO \`discipline_records\` (\`id\`, \`date\`, \`class_id\`, \`student_id\`, \`rule_id\`, \`violation_name\`, \`category\`, \`points\`, \`description\`, \`reported_by\`, \`follow_up_status\`, \`follow_up_action\`, \`follow_up_date\`, \`follow_up_by\`, \`follow_up_attachments\`, \`created_at\`) VALUES (${[
          sqlEscape(d.id),
          sqlEscape(d.date || todayIso),
          sqlEscape(d.classId || ''),
          sqlEscape(d.studentId || ''),
          sqlEscape(d.ruleId || ''),
          sqlEscape(d.violationName || ''),
          sqlEscape(d.category || 'Ringan'),
          Number(d.points ?? 5),
          sqlEscape(d.description || ''),
          sqlEscape(d.reportedBy || ''),
          sqlEscape(d.followUpStatus || 'Belum Ditindak'),
          sqlEscape(d.followUpAction || ''),
          sqlEscape(d.followUpDate || ''),
          sqlEscape(d.followUpBy || ''),
          sqlEscape(attachmentsJson),
          sqlEscape(toMysqlDatetime(d.createdAt)),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 12. absences
    lines.push('DROP TABLE IF EXISTS `absences`;');
    lines.push('CREATE TABLE `absences` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `date` varchar(32) NOT NULL,');
    lines.push('  `class_id` varchar(64) NOT NULL,');
    lines.push('  `student_id` varchar(64) NOT NULL,');
    lines.push('  `status` varchar(32) NOT NULL,');
    lines.push('  `note` text DEFAULT NULL,');
    lines.push('  `created_at` datetime DEFAULT NULL,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const a of state.absences || []) {
      if (!a?.id) continue;
      lines.push(
        `INSERT INTO \`absences\` (\`id\`, \`date\`, \`class_id\`, \`student_id\`, \`status\`, \`note\`, \`created_at\`) VALUES (${[
          sqlEscape(a.id),
          sqlEscape(a.date || todayIso),
          sqlEscape(a.classId || ''),
          sqlEscape(a.studentId || ''),
          sqlEscape(a.status || 'Sakit'),
          sqlEscape(a.note || ''),
          sqlEscape(toMysqlDatetime(a.createdAt)),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 13. full_attendance
    lines.push('DROP TABLE IF EXISTS `full_attendance`;');
    lines.push('CREATE TABLE `full_attendance` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `date` varchar(32) NOT NULL,');
    lines.push('  `class_id` varchar(64) NOT NULL,');
    lines.push('  `total_students` int(11) NOT NULL,');
    lines.push('  `note` text DEFAULT NULL,');
    lines.push('  `recorded_by` varchar(128) DEFAULT NULL,');
    lines.push('  `created_at` datetime DEFAULT NULL,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const fa of state.fullAttendance || []) {
      if (!fa?.id) continue;
      lines.push(
        `INSERT INTO \`full_attendance\` (\`id\`, \`date\`, \`class_id\`, \`total_students\`, \`note\`, \`recorded_by\`, \`created_at\`) VALUES (${[
          sqlEscape(fa.id),
          sqlEscape(fa.date || todayIso),
          sqlEscape(fa.classId || ''),
          Number(fa.totalStudents ?? 0),
          sqlEscape(fa.note || ''),
          sqlEscape(fa.recordedBy || ''),
          sqlEscape(toMysqlDatetime(fa.createdAt)),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 13b. truancies
    lines.push('DROP TABLE IF EXISTS `truancies`;');
    lines.push('CREATE TABLE `truancies` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `date` varchar(32) NOT NULL,');
    lines.push('  `class_id` varchar(64) NOT NULL,');
    lines.push('  `student_id` varchar(64) NOT NULL,');
    lines.push('  `hour_slot` varchar(64) NOT NULL,');
    lines.push('  `subject` varchar(128) DEFAULT NULL,');
    lines.push('  `note` text DEFAULT NULL,');
    lines.push('  `recorded_by` varchar(128) DEFAULT NULL,');
    lines.push('  `created_at` datetime DEFAULT NULL,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const t of state.truancies || []) {
      if (!t?.id) continue;
      lines.push(
        `INSERT INTO \`truancies\` (\`id\`, \`date\`, \`class_id\`, \`student_id\`, \`hour_slot\`, \`subject\`, \`note\`, \`recorded_by\`, \`created_at\`) VALUES (${[
          sqlEscape(t.id),
          sqlEscape(t.date || todayIso),
          sqlEscape(t.classId || ''),
          sqlEscape(t.studentId || ''),
          sqlEscape(t.hourSlot || ''),
          sqlEscape(t.subject || ''),
          sqlEscape(t.note || ''),
          sqlEscape(t.recordedBy || ''),
          sqlEscape(toMysqlDatetime(t.createdAt)),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 14. sts_scores
    lines.push('DROP TABLE IF EXISTS `sts_scores`;');
    lines.push('CREATE TABLE `sts_scores` (');
    lines.push('  `id` varchar(191) NOT NULL,');
    lines.push('  `student_id` varchar(64) NOT NULL,');
    lines.push('  `class_id` varchar(64) NOT NULL,');
    lines.push('  `academic_year` varchar(32) NOT NULL,');
    lines.push('  `semester` varchar(64) NOT NULL,');
    lines.push('  `subject` varchar(191) NOT NULL,');
    lines.push('  `tp1` int(11) DEFAULT NULL,');
    lines.push('  `tp2` int(11) DEFAULT NULL,');
    lines.push('  `tp3` int(11) DEFAULT NULL,');
    lines.push('  `kkm` int(11) NOT NULL DEFAULT 75,');
    lines.push('  `score` int(11) DEFAULT NULL,');
    lines.push('  `competency_note` text DEFAULT NULL,');
    lines.push('  `updated_at` datetime DEFAULT NULL,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const ss of state.stsScores || []) {
      if (!ss) continue;
      const ssid = ss.id || `${ss.classId}__${ss.academicYear || '2026/2027'}__${ss.semester || 'Semester 1 (Ganjil)'}__${ss.subject}__${ss.studentId}`;
      lines.push(
        `INSERT INTO \`sts_scores\` (\`id\`, \`student_id\`, \`class_id\`, \`academic_year\`, \`semester\`, \`subject\`, \`tp1\`, \`tp2\`, \`tp3\`, \`kkm\`, \`score\`, \`competency_note\`, \`updated_at\`) VALUES (${[
          sqlEscape(ssid),
          sqlEscape(ss.studentId || ''),
          sqlEscape(ss.classId || ''),
          sqlEscape(ss.academicYear || '2026/2027'),
          sqlEscape(ss.semester || 'Semester 1 (Ganjil)'),
          sqlEscape(ss.subject || ''),
          ss.tp1 !== null && ss.tp1 !== undefined ? Math.round(Number(ss.tp1)) : 'NULL',
          ss.tp2 !== null && ss.tp2 !== undefined ? Math.round(Number(ss.tp2)) : 'NULL',
          ss.tp3 !== null && ss.tp3 !== undefined ? Math.round(Number(ss.tp3)) : 'NULL',
          Number(ss.kkm ?? 75),
          ss.score !== null && ss.score !== undefined ? Math.round(Number(ss.score)) : 'NULL',
          sqlEscape(ss.competencyNote || ''),
          sqlEscape(toMysqlDatetime(ss.updatedAt)),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 15. sts_attendance
    lines.push('DROP TABLE IF EXISTS `sts_attendance`;');
    lines.push('CREATE TABLE `sts_attendance` (');
    lines.push('  `id` varchar(191) NOT NULL,');
    lines.push('  `student_id` varchar(64) NOT NULL,');
    lines.push('  `class_id` varchar(64) NOT NULL,');
    lines.push('  `academic_year` varchar(32) NOT NULL,');
    lines.push('  `semester` varchar(64) NOT NULL,');
    lines.push('  `sakit` int(11) NOT NULL DEFAULT 0,');
    lines.push('  `izin` int(11) NOT NULL DEFAULT 0,');
    lines.push('  `alpha` int(11) NOT NULL DEFAULT 0,');
    lines.push('  `homeroom_note` text DEFAULT NULL,');
    lines.push('  `updated_at` datetime DEFAULT NULL,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const sa of state.stsAttendance || []) {
      if (!sa) continue;
      const said = sa.id || `${sa.classId}__${sa.academicYear || '2026/2027'}__${sa.semester || 'Semester 1 (Ganjil)'}__${sa.studentId}`;
      lines.push(
        `INSERT INTO \`sts_attendance\` (\`id\`, \`student_id\`, \`class_id\`, \`academic_year\`, \`semester\`, \`sakit\`, \`izin\`, \`alpha\`, \`homeroom_note\`, \`updated_at\`) VALUES (${[
          sqlEscape(said),
          sqlEscape(sa.studentId || ''),
          sqlEscape(sa.classId || ''),
          sqlEscape(sa.academicYear || '2026/2027'),
          sqlEscape(sa.semester || 'Semester 1 (Ganjil)'),
          Number(sa.sakit ?? 0),
          Number(sa.izin ?? 0),
          Number(sa.alpha ?? 0),
          sqlEscape(sa.homeroomNote || ''),
          sqlEscape(toMysqlDatetime(sa.updatedAt)),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 16. tka_scores
    lines.push('DROP TABLE IF EXISTS `tka_scores`;');
    lines.push('CREATE TABLE `tka_scores` (');
    lines.push('  `id` varchar(128) NOT NULL,');
    lines.push('  `student_id` varchar(64) NOT NULL,');
    lines.push('  `class_id` varchar(64) NOT NULL,');
    lines.push('  `subjects_json` longtext NOT NULL,');
    lines.push('  `tka_mat` decimal(6,2) DEFAULT NULL,');
    lines.push('  `tka_bin` decimal(6,2) DEFAULT NULL,');
    lines.push('  `custom_scores_json` longtext DEFAULT NULL,');
    lines.push('  `updated_at` varchar(64) DEFAULT NULL,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const ts of state.tkaScores || []) {
      if (!ts) continue;
      const tsid = ts.id || `${ts.classId || ''}__${ts.studentId || ''}`;
      if (tsid === '__') continue;
      lines.push(
        `INSERT INTO \`tka_scores\` (\`id\`, \`student_id\`, \`class_id\`, \`subjects_json\`, \`tka_mat\`, \`tka_bin\`, \`custom_scores_json\`, \`updated_at\`) VALUES (${[
          sqlEscape(tsid),
          sqlEscape(ts.studentId || ''),
          sqlEscape(ts.classId || ''),
          sqlEscape(JSON.stringify(ts.subjects || {})),
          ts.tkaMat !== null && ts.tkaMat !== undefined ? Number(ts.tkaMat) : 'NULL',
          ts.tkaBin !== null && ts.tkaBin !== undefined ? Number(ts.tkaBin) : 'NULL',
          sqlEscape(JSON.stringify(ts.customScores || {})),
          sqlEscape(ts.updatedAt || new Date().toISOString()),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 17. semester_scores
    lines.push('DROP TABLE IF EXISTS `semester_scores`;');
    lines.push('CREATE TABLE `semester_scores` (');
    lines.push('  `id` varchar(191) NOT NULL,');
    lines.push('  `student_id` varchar(64) NOT NULL,');
    lines.push('  `class_id` varchar(64) NOT NULL,');
    lines.push('  `academic_year` varchar(32) NOT NULL,');
    lines.push('  `semester` varchar(64) NOT NULL,');
    lines.push('  `scores_json` longtext NOT NULL,');
    lines.push('  `updated_at` varchar(64) DEFAULT NULL,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const sm of state.semesterScores || []) {
      if (!sm?.id) continue;
      lines.push(
        `INSERT INTO \`semester_scores\` (\`id\`, \`student_id\`, \`class_id\`, \`academic_year\`, \`semester\`, \`scores_json\`, \`updated_at\`) VALUES (${[
          sqlEscape(sm.id),
          sqlEscape(sm.studentId || ''),
          sqlEscape(sm.classId || ''),
          sqlEscape(sm.academicYear || '2026/2027'),
          sqlEscape(sm.semester === 'Semester 2 (Genap)' ? 'Semester 2 (Genap)' : 'Semester 1 (Ganjil)'),
          sqlEscape(JSON.stringify(sm.scores || {})),
          sqlEscape(sm.updatedAt || new Date().toISOString()),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 18. app_settings
    lines.push('DROP TABLE IF EXISTS `app_settings`;');
    lines.push('CREATE TABLE `app_settings` (');
    lines.push('  `setting_key` varchar(128) NOT NULL,');
    lines.push('  `setting_value` longtext DEFAULT NULL,');
    lines.push('  PRIMARY KEY (`setting_key`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    if (state.stsSettings) {
      const normalizedStsSettings: StsReportSettings = {
        ...state.stsSettings,
        logoLeft: state.stsSettings.logoLeft ? normalizeStoredMediaPath(state.stsSettings.logoLeft) : '',
        logoRight: state.stsSettings.logoRight ? normalizeStoredMediaPath(state.stsSettings.logoRight) : '',
        showKkm: state.stsSettings.showKkm ?? true,
        showDescription: state.stsSettings.showDescription ?? true,
        kopLines: resolveKopLines(state.stsSettings.kopLines),
        keySubjects: normalizeKeySubjects(state.stsSettings.keySubjects),
        semesterSubjectOrder: normalizeSemesterSubjectOrder(state.stsSettings.semesterSubjectOrder),
        semesterPakClassIds: normalizeSemesterPakClassIds(state.stsSettings.semesterPakClassIds),
        printPage: normalizePrintPageSettings(state.stsSettings.printPage),
      };
      lines.push(`INSERT INTO \`app_settings\` (\`setting_key\`, \`setting_value\`) VALUES ('sts_settings', ${sqlEscape(JSON.stringify(normalizedStsSettings))});`);
    }
    if (state.loginSettings) {
      const normalizedLoginForSql: LoginAppearanceSettings = {
        ...state.loginSettings,
        logoUrl: state.loginSettings.logoUrl ? normalizeStoredMediaPath(state.loginSettings.logoUrl) : '',
        websiteLogoUrl: state.loginSettings.websiteLogoUrl ? normalizeStoredMediaPath(state.loginSettings.websiteLogoUrl) : '',
        backgroundUrl: state.loginSettings.backgroundUrl ? normalizeStoredMediaPath(state.loginSettings.backgroundUrl) : '',
        appBackgroundUrl: state.loginSettings.appBackgroundUrl ? normalizeStoredMediaPath(state.loginSettings.appBackgroundUrl) : '',
      };
      lines.push(`INSERT INTO \`app_settings\` (\`setting_key\`, \`setting_value\`) VALUES ('login_settings', ${sqlEscape(JSON.stringify(normalizedLoginForSql))});`);
    }
    if (state.autoBackupSettings) {
      lines.push(`INSERT INTO \`app_settings\` (\`setting_key\`, \`setting_value\`) VALUES ('auto_backup_settings', ${sqlEscape(JSON.stringify(state.autoBackupSettings))});`);
    }
    const tkaCustomSubjects = Array.isArray(state.tkaCustomSubjects) && state.tkaCustomSubjects.length > 0
      ? state.tkaCustomSubjects
      : createDefaultTkaCustomSubjects();
    lines.push(`INSERT INTO \`app_settings\` (\`setting_key\`, \`setting_value\`) VALUES ('tka_custom_subjects', ${sqlEscape(JSON.stringify(tkaCustomSubjects))});`);
    if (Array.isArray(state.academicYears)) {
      lines.push(`INSERT INTO \`app_settings\` (\`setting_key\`, \`setting_value\`) VALUES ('academic_years', ${sqlEscape(JSON.stringify(state.academicYears))});`);
    }
    if (state.activeAcademicYearId) {
      lines.push(`INSERT INTO \`app_settings\` (\`setting_key\`, \`setting_value\`) VALUES ('active_academic_year_id', ${sqlEscape(JSON.stringify(state.activeAcademicYearId))});`);
    }
    if (state.activeAcademicYear) {
      lines.push(`INSERT INTO \`app_settings\` (\`setting_key\`, \`setting_value\`) VALUES ('active_academic_year', ${sqlEscape(JSON.stringify(state.activeAcademicYear))});`);
    }
    if (state.activeSemester) {
      lines.push(`INSERT INTO \`app_settings\` (\`setting_key\`, \`setting_value\`) VALUES ('active_semester', ${sqlEscape(JSON.stringify(state.activeSemester))});`);
    }
    lines.push('');

    // 19. schedules
    lines.push('DROP TABLE IF EXISTS `schedules`;');
    lines.push('CREATE TABLE `schedules` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `class_id` varchar(64) NOT NULL,');
    lines.push('  `day` varchar(32) NOT NULL,');
    lines.push('  `time_slot` varchar(64) NOT NULL,');
    lines.push('  `subject` varchar(160) NOT NULL,');
    lines.push('  `teacher_name` varchar(160) DEFAULT NULL,');
    lines.push('  `room` varchar(100) DEFAULT NULL,');
    lines.push('  `note` text DEFAULT NULL,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const sch of state.schedules || []) {
      if (!sch?.id) continue;
      lines.push(
        `INSERT INTO \`schedules\` (\`id\`, \`class_id\`, \`day\`, \`time_slot\`, \`subject\`, \`teacher_name\`, \`room\`, \`note\`) VALUES (${[
          sqlEscape(sch.id),
          sqlEscape(sch.classId || ''),
          sqlEscape(sch.day || 'Senin'),
          sqlEscape(sch.timeSlot || ''),
          sqlEscape(sch.subject || ''),
          sqlEscape(sch.teacherName || ''),
          sqlEscape(sch.room || ''),
          sqlEscape(sch.note || ''),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 20. journals
    lines.push('DROP TABLE IF EXISTS `journals`;');
    lines.push('CREATE TABLE `journals` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `date` varchar(32) NOT NULL,');
    lines.push('  `class_id` varchar(64) NOT NULL,');
    lines.push('  `subject` varchar(160) NOT NULL,');
    lines.push('  `teacher_name` varchar(160) DEFAULT NULL,');
    lines.push('  `hour_number` varchar(64) DEFAULT NULL,');
    lines.push('  `topic` text NOT NULL,');
    lines.push('  `attendance_summary` text DEFAULT NULL,');
    lines.push('  `notes` text DEFAULT NULL,');
    lines.push('  `created_at` datetime DEFAULT NULL,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const j of state.journals || []) {
      if (!j?.id) continue;
      lines.push(
        `INSERT INTO \`journals\` (\`id\`, \`date\`, \`class_id\`, \`subject\`, \`teacher_name\`, \`hour_number\`, \`topic\`, \`attendance_summary\`, \`notes\`, \`created_at\`) VALUES (${[
          sqlEscape(j.id),
          sqlEscape(j.date || todayIso),
          sqlEscape(j.classId || ''),
          sqlEscape(j.subject || ''),
          sqlEscape(j.teacherName || 'Guru Pengampu'),
          sqlEscape(j.hourNumber || 'Jam Ke 1-2'),
          sqlEscape(j.topic || ''),
          sqlEscape(j.attendanceSummary || 'Hadir: 30, Sakit: 0, Izin: 0, Alpha: 0'),
          sqlEscape(j.notes || ''),
          sqlEscape(toMysqlDatetime(j.createdAt)),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 21. teaching_modules
    lines.push('DROP TABLE IF EXISTS `teaching_modules`;');
    lines.push('CREATE TABLE `teaching_modules` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `title` varchar(255) NOT NULL,');
    lines.push('  `subject` varchar(160) NOT NULL,');
    lines.push('  `grade_level` varchar(100) NOT NULL,');
    lines.push("  `semester` varchar(32) NOT NULL DEFAULT 'Genap',");
    lines.push('  `allocated_hours` varchar(64) DEFAULT NULL,');
    lines.push('  `topic` text NOT NULL,');
    lines.push('  `learning_objectives` text DEFAULT NULL,');
    lines.push('  `pancasila_dimensions` text DEFAULT NULL,');
    lines.push('  `learning_model` varchar(160) DEFAULT NULL,');
    lines.push('  `activities` text DEFAULT NULL,');
    lines.push('  `assessment` text DEFAULT NULL,');
    lines.push('  `file_url` text DEFAULT NULL,');
    lines.push('  `author_name` varchar(160) DEFAULT NULL,');
    lines.push('  `created_at` varchar(32) DEFAULT NULL,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const tmRaw of state.teachingModules || []) {
      const tm = tmRaw as unknown as Record<string, unknown>;
      if (!tm?.id) continue;
      const dims = Array.isArray(tm.pancasilaDimensions)
        ? JSON.stringify(tm.pancasilaDimensions.map((v) => String(v)))
        : '[]';
      lines.push(
        `INSERT INTO \`teaching_modules\` (\`id\`, \`title\`, \`subject\`, \`grade_level\`, \`semester\`, \`allocated_hours\`, \`topic\`, \`learning_objectives\`, \`pancasila_dimensions\`, \`learning_model\`, \`activities\`, \`assessment\`, \`file_url\`, \`author_name\`, \`created_at\`) VALUES (${[
          sqlEscape(tm.id),
          sqlEscape(tm.title || tm.subject || ''),
          sqlEscape(tm.subject || ''),
          sqlEscape(tm.gradeLevel || 'Kelas X (Fase E)'),
          sqlEscape(tm.semester === 'Ganjil' ? 'Ganjil' : 'Genap'),
          sqlEscape(tm.allocatedHours || '2 x 45 Menit'),
          sqlEscape(tm.topic || ''),
          sqlEscape(tm.learningObjectives || ''),
          sqlEscape(dims),
          sqlEscape(tm.learningModel || 'Problem Based Learning (PBL)'),
          sqlEscape(tm.activities || ''),
          sqlEscape(tm.assessment || ''),
          sqlEscape(tm.fileUrl || null),
          sqlEscape(tm.authorName || 'Guru Pengampu'),
          sqlEscape(tm.createdAt || tm.updatedAt || todayIso),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 22. deleted_archive
    lines.push('DROP TABLE IF EXISTS `deleted_archive`;');
    lines.push('CREATE TABLE `deleted_archive` (');
    lines.push('  `id` varchar(64) NOT NULL,');
    lines.push('  `entity_type` varchar(64) NOT NULL,');
    lines.push('  `category_label` varchar(64) NOT NULL,');
    lines.push('  `title` varchar(255) NOT NULL,');
    lines.push('  `detail` text DEFAULT NULL,');
    lines.push('  `item_count` int(11) NOT NULL DEFAULT 1,');
    lines.push('  `payload_json` longtext NOT NULL,');
    lines.push('  `deleted_by` varchar(128) DEFAULT NULL,');
    lines.push('  `deleted_at` varchar(64) NOT NULL,');
    lines.push('  PRIMARY KEY (`id`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const ti of trash) {
      if (!ti?.id) continue;
      lines.push(
        `INSERT INTO \`deleted_archive\` (\`id\`, \`entity_type\`, \`category_label\`, \`title\`, \`detail\`, \`item_count\`, \`payload_json\`, \`deleted_by\`, \`deleted_at\`) VALUES (${[
          sqlEscape(ti.id),
          sqlEscape(ti.entityType || ''),
          sqlEscape(ti.categoryLabel || ''),
          sqlEscape(ti.title || ''),
          sqlEscape(ti.detail || ''),
          Number(ti.itemCount ?? 1),
          sqlEscape(JSON.stringify(ti.payload || {})),
          sqlEscape(ti.deletedBy || 'Admin'),
          sqlEscape(ti.deletedAt || new Date().toISOString()),
        ].join(', ')});`
      );
    }
    lines.push('');

    // 23. online_presence
    lines.push('DROP TABLE IF EXISTS `online_presence`;');
    lines.push('CREATE TABLE `online_presence` (');
    lines.push('  `session_id` varchar(64) NOT NULL,');
    lines.push('  `portal` varchar(16) NOT NULL,');
    lines.push('  `user_id` varchar(64) NOT NULL,');
    lines.push("  `username` varchar(64) DEFAULT '',");
    lines.push('  `name` varchar(160) NOT NULL,');
    lines.push('  `role` varchar(32) NOT NULL,');
    lines.push("  `class_name` varchar(120) DEFAULT '',");
    lines.push("  `active_menu_label` varchar(120) DEFAULT '',");
    lines.push("  `ip_address` varchar(64) DEFAULT '',");
    lines.push('  `logged_in_at` int(11) DEFAULT NULL,');
    lines.push('  `last_seen` int(11) NOT NULL,');
    lines.push('  PRIMARY KEY (`session_id`),');
    lines.push('  KEY `idx_last_seen` (`last_seen`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');

    // 24. presence_daily_history
    lines.push('DROP TABLE IF EXISTS `presence_daily_history`;');
    lines.push('CREATE TABLE `presence_daily_history` (');
    lines.push('  `id` varchar(191) NOT NULL,');
    lines.push('  `history_date` varchar(16) NOT NULL,');
    lines.push('  `account_key` varchar(180) NOT NULL,');
    lines.push('  `portal` varchar(16) NOT NULL,');
    lines.push("  `user_id` varchar(64) DEFAULT '',");
    lines.push("  `username` varchar(64) DEFAULT '',");
    lines.push('  `name` varchar(160) NOT NULL,');
    lines.push('  `role` varchar(32) NOT NULL,');
    lines.push("  `class_name` varchar(120) DEFAULT '',");
    lines.push("  `last_menu_label` varchar(120) DEFAULT '',");
    lines.push('  `first_login_at` int(11) NOT NULL,');
    lines.push('  `last_seen_at` int(11) NOT NULL,');
    lines.push('  `last_accounted_at` int(11) NOT NULL,');
    lines.push('  `active_seconds` int(11) NOT NULL DEFAULT 0,');
    lines.push('  `login_count` int(11) NOT NULL DEFAULT 1,');
    lines.push("  `last_session_id` varchar(64) DEFAULT '',");
    lines.push('  PRIMARY KEY (`id`),');
    lines.push('  KEY `idx_history_date` (`history_date`),');
    lines.push('  KEY `idx_last_seen_at` (`last_seen_at`)');
    lines.push(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;');
    lines.push('');
    for (const h of presenceHistoryMap.values()) {
      const recId = crypto
        .createHash('sha1')
        .update(`${h.date}|${h.accountKey}`)
        .digest('hex');
      lines.push(
        `INSERT INTO \`presence_daily_history\` (\`id\`, \`history_date\`, \`account_key\`, \`portal\`, \`user_id\`, \`username\`, \`name\`, \`role\`, \`class_name\`, \`last_menu_label\`, \`first_login_at\`, \`last_seen_at\`, \`last_accounted_at\`, \`active_seconds\`, \`login_count\`, \`last_session_id\`) VALUES (${[
          sqlEscape(recId),
          sqlEscape(h.date),
          sqlEscape(h.accountKey),
          sqlEscape(h.portal),
          sqlEscape(h.userId || ''),
          sqlEscape(h.username || ''),
          sqlEscape(h.name || ''),
          sqlEscape(h.role || 'guru'),
          sqlEscape(h.className || ''),
          sqlEscape(h.lastMenuLabel || ''),
          Math.floor(h.firstLoginAtMs / 1000),
          Math.floor(h.lastSeenAtMs / 1000),
          Math.floor(h.lastAccountedAtMs / 1000),
          Math.max(0, Math.floor(h.activeSeconds)),
          Math.max(1, Math.floor(h.loginCount)),
          sqlEscape(h.lastSessionId || ''),
        ].join(', ')});`
      );
    }
    lines.push('');

    lines.push('SET FOREIGN_KEY_CHECKS = 1;');
    lines.push('COMMIT;');
    lines.push('');
    return lines.join('\n');
  }

  function buildFullBackupPayload(state: SchoolState): BackupPayload {
    const trash = readTrash();
    const academicYearSnapshots: Record<string, SchoolState> = {};
    for (const period of state.academicYears || []) {
      if (period.id === state.activeAcademicYearId) {
        academicYearSnapshots[period.id] = buildSnapshotPayloadFromState(state);
      } else {
        const snap = readPeriodSnapshot(period.id);
        if (snap) {
          academicYearSnapshots[period.id] = snap as SchoolState;
        }
      }
    }
    const presenceHistory = Array.from(presenceHistoryMap.values()).map((h) => ({
      id: crypto.createHash('sha1').update(`${h.date}|${h.accountKey}`).digest('hex'),
      ...h,
      firstLoginAt: Math.floor(h.firstLoginAtMs / 1000),
      lastSeenAt: Math.floor(h.lastSeenAtMs / 1000),
      lastAccountedAt: Math.floor(h.lastAccountedAtMs / 1000),
    }));
    return {
      format: 'sksd-backup-v1',
      appName: state.loginSettings?.appName || 'RuangKelas Digital',
      exportedAt: new Date().toISOString(),
      state,
      trash,
      academicYearSnapshots,
      presenceHistory,
    };
  }

  function formatBackupTimestamp(date = new Date()): string {
    const parts = new Intl.DateTimeFormat('en-GB', {
      timeZone: 'Asia/Jakarta',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
      hour12: false,
    }).formatToParts(date);
    const get = (t: string) => parts.find((p) => p.type === t)?.value || '00';
    const hh = get('hour') === '24' ? '00' : get('hour');
    return `${get('year')}-${get('month')}-${get('day')}_${hh}-${get('minute')}-${get('second')}`;
  }

  function formatBackupFileName(date = new Date()): string {
    return `backup-ruangkelas-${formatBackupTimestamp(date)}.json`;
  }

  function isAppsScriptHost(urlStr: string): boolean {
    try {
      const h = new URL(urlStr).hostname.toLowerCase();
      return h === 'script.google.com' || h.endsWith('.script.google.com') || h.endsWith('googleusercontent.com');
    } catch {
      return false;
    }
  }

  function looksLikeHtmlResponse(text: string): boolean {
    const trimmed = text.trim();
    return /^<!doctype/i.test(trimmed) || /<html[\s>]/i.test(trimmed) || /<title>.*error/i.test(trimmed);
  }

  function validateDriveEndpointUrl(rawUrl: string): { valid: boolean; url: string; reason?: string } {
    const trimmed = String(rawUrl || '').trim();
    if (!trimmed) {
      return { valid: false, url: '', reason: 'URL Drive masih kosong. Silakan masukkan URL Drive tujuan.' };
    }
    let parsed: URL;
    try {
      parsed = new URL(trimmed);
    } catch {
      return { valid: false, url: trimmed, reason: 'Format URL Drive tidak valid. Awali dengan https://.' };
    }
    if (parsed.protocol !== 'https:' && parsed.protocol !== 'http:') {
      return { valid: false, url: trimmed, reason: 'URL Drive harus menggunakan protokol https:// atau http://.' };
    }
    const host = parsed.hostname.toLowerCase();
    if (host === '169.254.169.254' || host === 'metadata.google.internal') {
      return { valid: false, url: trimmed, reason: 'Host URL tidak diizinkan.' };
    }
    if (host === 'drive.google.com' || host === 'docs.google.com') {
      return {
        valid: false,
        url: trimmed,
        reason:
          'Tautan folder Google Drive langsung tidak menerima unggahan otomatis tanpa OAuth. Tempel link folder tersebut di kolom ID/URL Folder Drive (opsional) dan gunakan URL Web App Google Apps Script (.../exec) di kolom URL Drive Tujuan.',
      };
    }
    if (host.includes('script.google.com') && /\/dev(\?|$)/i.test(parsed.pathname)) {
      return {
        valid: false,
        url: trimmed,
        reason:
          'URL berakhiran /dev adalah URL uji coba pribadi yang tidak bisa menerima backup otomatis. Gunakan URL Web App publik berakhiran /exec dari menu Deploy -> New deployment.',
      };
    }
    return { valid: true, url: parsed.toString() };
  }

  async function testDriveUrlConnection(
    rawUrl: string,
    rawFolderId?: string
  ): Promise<{
    connected: boolean;
    message: string;
    settings: AutoBackupSettings;
  }> {
    const state = readDb();
    const current = normalizeAutoBackupSettings(state.autoBackupSettings);
    const now = new Date().toISOString();
    const targetFolderRaw = rawFolderId !== undefined ? rawFolderId : current.driveFolderId || '';
    const folderId = extractDriveFolderId(targetFolderRaw);
    const check = validateDriveEndpointUrl(rawUrl);
    if (!check.valid) {
      const updated: AutoBackupSettings = {
        ...current,
        driveUrl: String(rawUrl || '').trim(),
        driveFolderId: String(targetFolderRaw || '').trim(),
        connectionStatus: 'disconnected',
        lastStatusMessage: `Terputus Hubungan — ${check.reason}`,
        lastCheckedAt: now,
      };
      state.autoBackupSettings = updated;
      writeDb(state, ['settings']);
      return { connected: false, message: updated.lastStatusMessage, settings: updated };
    }

    try {
      const testUrl = new URL(check.url);
      if (folderId) {
        testUrl.searchParams.set('folderId', folderId);
      }
      const response = await fetch(testUrl.toString(), {
        method: 'GET',
        redirect: 'follow',
        signal: AbortSignal.timeout(12000),
      });
      const finalUrl = response.url || '';
      if (finalUrl.includes('accounts.google.com')) {
        const msg =
          'Terputus Hubungan — Web App Apps Script masih meminta login Google. Ubah "Who has access" menjadi "Anyone" (Siapa saja).';
        const updated: AutoBackupSettings = {
          ...current,
          driveUrl: check.url,
          driveFolderId: String(targetFolderRaw || '').trim(),
          connectionStatus: 'disconnected',
          lastStatusMessage: msg,
          lastCheckedAt: now,
        };
        state.autoBackupSettings = updated;
        writeDb(state, ['settings']);
        return { connected: false, message: msg, settings: updated };
      }
      const respText = await response.text();
      if (!response.ok) {
        const msg = `Terputus Hubungan — Endpoint URL Drive merespons status HTTP ${response.status}.`;
        const updated: AutoBackupSettings = {
          ...current,
          driveUrl: check.url,
          driveFolderId: String(targetFolderRaw || '').trim(),
          connectionStatus: 'disconnected',
          lastStatusMessage: msg,
          lastCheckedAt: now,
        };
        state.autoBackupSettings = updated;
        writeDb(state, ['settings']);
        return { connected: false, message: msg, settings: updated };
      }

      if (looksLikeHtmlResponse(respText)) {
        const msg =
          'Terputus Hubungan — URL mengembalikan halaman HTML error/login, bukan respons Google Apps Script yang valid. Pastikan skrip sudah di-deploy (New deployment) dengan akses "Anyone".';
        const updated: AutoBackupSettings = {
          ...current,
          driveUrl: check.url,
          driveFolderId: String(targetFolderRaw || '').trim(),
          connectionStatus: 'disconnected',
          lastStatusMessage: msg,
          lastCheckedAt: now,
        };
        state.autoBackupSettings = updated;
        writeDb(state, ['settings']);
        return { connected: false, message: msg, settings: updated };
      }

      let parsedJson: Record<string, unknown> | null = null;
      try {
        parsedJson = JSON.parse(respText) as Record<string, unknown>;
      } catch {
        parsedJson = null;
      }

      if (parsedJson && parsedJson.ok === false) {
        const errDetail = String(parsedJson.error || 'Akses folder Drive gagal.');
        const msg = `Terputus Hubungan — Skrip Apps Script melaporkan error: ${errDetail}`;
        const updated: AutoBackupSettings = {
          ...current,
          driveUrl: check.url,
          driveFolderId: String(targetFolderRaw || '').trim(),
          connectionStatus: 'disconnected',
          lastStatusMessage: msg,
          lastCheckedAt: now,
        };
        state.autoBackupSettings = updated;
        writeDb(state, ['settings']);
        return { connected: false, message: msg, settings: updated };
      }

      if (isAppsScriptHost(check.url)) {
        if (!parsedJson || parsedJson.ok !== true) {
          const msg =
            'Terputus Hubungan — Respons Web App Apps Script tidak valid. Salin skrip terbaru di Panduan, tempel ke script.google.com, lalu pilih Deploy -> Manage deployments -> Edit -> New version.';
          const updated: AutoBackupSettings = {
            ...current,
            driveUrl: check.url,
            driveFolderId: String(targetFolderRaw || '').trim(),
            connectionStatus: 'disconnected',
            lastStatusMessage: msg,
            lastCheckedAt: now,
          };
          state.autoBackupSettings = updated;
          writeDb(state, ['settings']);
          return { connected: false, message: msg, settings: updated };
        }
        const returnedFolderId =
          typeof parsedJson.folderId === 'string' ? parsedJson.folderId.trim() : '';
        if (!returnedFolderId) {
          const msg =
            `Terputus Hubungan — Skrip Apps Script Anda masih versi lama dan belum terhubung ke folder Drive ID "${folderId || DEFAULT_DRIVE_FOLDER_ID}". Salin skrip terbaru pada Panduan di bawah ke script.google.com, lalu klik Deploy -> Manage deployments -> Edit -> pilih "New version" -> Deploy.`;
          const updated: AutoBackupSettings = {
            ...current,
            driveUrl: check.url,
            driveFolderId: String(targetFolderRaw || '').trim(),
            connectionStatus: 'disconnected',
            lastStatusMessage: msg,
            lastCheckedAt: now,
          };
          state.autoBackupSettings = updated;
          writeDb(state, ['settings']);
          return { connected: false, message: msg, settings: updated };
        }
        if (folderId && returnedFolderId !== folderId) {
          const msg = `Terputus Hubungan — Folder ID yang diakses Apps Script (${returnedFolderId}) berbeda dengan ID tujuan (${folderId}).`;
          const updated: AutoBackupSettings = {
            ...current,
            driveUrl: check.url,
            driveFolderId: String(targetFolderRaw || '').trim(),
            connectionStatus: 'disconnected',
            lastStatusMessage: msg,
            lastCheckedAt: now,
          };
          state.autoBackupSettings = updated;
          writeDb(state, ['settings']);
          return { connected: false, message: msg, settings: updated };
        }
      }

      const folderLabel =
        parsedJson && typeof parsedJson.folderName === 'string' && parsedJson.folderName.trim()
          ? ` (Folder Drive: "${parsedJson.folderName.trim()}")`
          : '';
      const msg = `Terhubung — URL Drive aktif dan siap menerima file backup otomatis${folderLabel}.`;
      const updated: AutoBackupSettings = {
        ...current,
        driveUrl: check.url,
        driveFolderId: String(targetFolderRaw || '').trim(),
        connectionStatus: 'connected',
        lastStatusMessage: msg,
        lastCheckedAt: now,
      };
      state.autoBackupSettings = updated;
      writeDb(state, ['settings']);
      return { connected: true, message: msg, settings: updated };
    } catch (err) {
      const detail = err instanceof Error ? err.message : 'Koneksi gagal dijangkau';
      const msg = `Terputus Hubungan — Gagal menghubungi URL Drive (${detail}).`;
      const updated: AutoBackupSettings = {
        ...current,
        driveUrl: check.url,
        driveFolderId: String(targetFolderRaw || '').trim(),
        connectionStatus: 'disconnected',
        lastStatusMessage: msg,
        lastCheckedAt: now,
      };
      state.autoBackupSettings = updated;
      writeDb(state, ['settings']);
      return { connected: false, message: msg, settings: updated };
    }
  }

  async function executeSendBackupToDrive(
    overrideUrl?: string,
    triggerSource: 'manual' | 'auto' = 'manual',
    overrideFolderId?: string
  ): Promise<{
    ok: boolean;
    connected: boolean;
    message: string;
    fileName: string;
    fileUrl?: string;
    folderName?: string;
    backupPayload: BackupPayload;
    settings: AutoBackupSettings;
  }> {
    const state = readDb();
    const current = normalizeAutoBackupSettings(state.autoBackupSettings);
    const nowDate = new Date();
    const nowIso = nowDate.toISOString();
    const targetUrl = String(overrideUrl !== undefined ? overrideUrl : current.driveUrl).trim();
    const targetFolderRaw = String(
      overrideFolderId !== undefined ? overrideFolderId : current.driveFolderId || ''
    ).trim();
    const folderId = extractDriveFolderId(targetFolderRaw);
    const backupPayload = buildFullBackupPayload(state);
    const fileName = formatBackupFileName(nowDate);

    const check = validateDriveEndpointUrl(targetUrl);
    if (!check.valid) {
      const msg = `Terputus Hubungan — ${check.reason}`;
      const updated: AutoBackupSettings = {
        ...current,
        driveUrl: targetUrl,
        driveFolderId: targetFolderRaw,
        connectionStatus: 'disconnected',
        lastStatusMessage: msg,
        lastCheckedAt: nowIso,
      };
      state.autoBackupSettings = updated;
      writeDb(state, ['settings']);
      return {
        ok: false,
        connected: false,
        message: msg,
        fileName,
        backupPayload,
        settings: updated,
      };
    }

    try {
      const uploadRes = await fetch(check.url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        redirect: 'follow',
        signal: AbortSignal.timeout(25000),
        body: JSON.stringify({
          filename: fileName,
          mimeType: 'application/json',
          folderId,
          exportedAt: backupPayload.exportedAt,
          appName: backupPayload.appName,
          triggerSource,
          payload: backupPayload,
        }),
      });
      const finalUrl = uploadRes.url || '';
      if (finalUrl.includes('accounts.google.com')) {
        const msg =
          'Terputus Hubungan — Web App Google Apps Script memerlukan izin akses publik "Anyone" agar backup dapat disimpan ke Drive.';
        const updated: AutoBackupSettings = {
          ...current,
          driveUrl: check.url,
          driveFolderId: targetFolderRaw,
          connectionStatus: 'disconnected',
          lastStatusMessage: msg,
          lastCheckedAt: nowIso,
        };
        state.autoBackupSettings = updated;
        writeDb(state, ['settings']);
        return {
          ok: false,
          connected: false,
          message: msg,
          fileName,
          backupPayload,
          settings: updated,
        };
      }

      const respText = await uploadRes.text();
      if (!uploadRes.ok) {
        const msg = `Terputus Hubungan — Pengiriman backup ke URL Drive ditolak (HTTP ${uploadRes.status}).`;
        const updated: AutoBackupSettings = {
          ...current,
          driveUrl: check.url,
          driveFolderId: targetFolderRaw,
          connectionStatus: 'disconnected',
          lastStatusMessage: msg,
          lastCheckedAt: nowIso,
        };
        state.autoBackupSettings = updated;
        writeDb(state, ['settings']);
        return {
          ok: false,
          connected: false,
          message: msg,
          fileName,
          backupPayload,
          settings: updated,
        };
      }

      if (looksLikeHtmlResponse(respText)) {
        const msg =
          'Terputus Hubungan — Google Apps Script mengembalikan halaman error HTML dan file TIDAK tersimpan ke Drive. Perbarui skrip dengan template terbaru, klik Deploy -> New deployment (Execute as: Me, Who has access: Anyone), dan berikan izin Google Drive saat diminta.';
        const updated: AutoBackupSettings = {
          ...current,
          driveUrl: check.url,
          driveFolderId: targetFolderRaw,
          connectionStatus: 'disconnected',
          lastStatusMessage: msg,
          lastCheckedAt: nowIso,
        };
        state.autoBackupSettings = updated;
        writeDb(state, ['settings']);
        return {
          ok: false,
          connected: false,
          message: msg,
          fileName,
          backupPayload,
          settings: updated,
        };
      }

      let parsedJson: Record<string, unknown> | null = null;
      try {
        parsedJson = JSON.parse(respText) as Record<string, unknown>;
      } catch {
        parsedJson = null;
      }

      if (parsedJson && parsedJson.ok === false) {
        const errDetail = String(parsedJson.error || 'Gagal menulis file ke Google Drive.');
        const msg = `Terputus Hubungan — Data gagal disimpan di Drive (${errDetail}).`;
        const updated: AutoBackupSettings = {
          ...current,
          driveUrl: check.url,
          driveFolderId: targetFolderRaw,
          connectionStatus: 'disconnected',
          lastStatusMessage: msg,
          lastCheckedAt: nowIso,
        };
        state.autoBackupSettings = updated;
        writeDb(state, ['settings']);
        return {
          ok: false,
          connected: false,
          message: msg,
          fileName,
          backupPayload,
          settings: updated,
        };
      }

      if (isAppsScriptHost(check.url)) {
        const confirmedFileId =
          parsedJson && typeof parsedJson.fileId === 'string'
            ? parsedJson.fileId
            : parsedJson && typeof parsedJson.id === 'string'
            ? parsedJson.id
            : '';
        if (!parsedJson || parsedJson.ok !== true || !confirmedFileId) {
          const msg =
            'Terputus Hubungan — Server Apps Script tidak mengonfirmasi ID file tersimpan di Google Drive. Salin skrip terbaru di Panduan, lalu klik Deploy -> Manage deployments -> Edit -> pilih "New version" -> Deploy.';
          const updated: AutoBackupSettings = {
            ...current,
            driveUrl: check.url,
            driveFolderId: targetFolderRaw,
            connectionStatus: 'disconnected',
            lastStatusMessage: msg,
            lastCheckedAt: nowIso,
          };
          state.autoBackupSettings = updated;
          writeDb(state, ['settings']);
          return {
            ok: false,
            connected: false,
            message: msg,
            fileName,
            backupPayload,
            settings: updated,
          };
        }
        const savedFolderId =
          typeof parsedJson.folderId === 'string' ? parsedJson.folderId.trim() : '';
        if (folderId && (!savedFolderId || savedFolderId !== folderId)) {
          const msg = savedFolderId
            ? `Terputus Hubungan — File tersimpan ke folder lain (${savedFolderId}), bukan folder tujuan (${folderId}). Perbarui skrip Apps Script dan Deploy "New version".`
            : `Terputus Hubungan — Skrip Apps Script masih versi lama sehingga belum memastikan file masuk ke folder Drive ID "${folderId}". Salin skrip terbaru di Panduan lalu klik Deploy -> Manage deployments -> Edit -> New version -> Deploy.`;
          const updated: AutoBackupSettings = {
            ...current,
            driveUrl: check.url,
            driveFolderId: targetFolderRaw,
            connectionStatus: 'disconnected',
            lastStatusMessage: msg,
            lastCheckedAt: nowIso,
          };
          state.autoBackupSettings = updated;
          writeDb(state, ['settings']);
          return {
            ok: false,
            connected: false,
            message: msg,
            fileName,
            backupPayload,
            settings: updated,
          };
        }
      }

      const savedFileName =
        parsedJson && typeof parsedJson.fileName === 'string' && parsedJson.fileName.trim()
          ? parsedJson.fileName.trim()
          : fileName;
      const folderName =
        parsedJson && typeof parsedJson.folderName === 'string' && parsedJson.folderName.trim()
          ? parsedJson.folderName.trim()
          : undefined;
      const fileUrl =
        parsedJson && typeof parsedJson.fileUrl === 'string' && parsedJson.fileUrl.trim()
          ? parsedJson.fileUrl.trim()
          : undefined;

      const msg = `Terhubung — File backup "${savedFileName}" berhasil disimpan di Google Drive${
        folderName ? ` (Folder: ${folderName})` : ''
      }.`;
      const updated: AutoBackupSettings = {
        ...current,
        driveUrl: check.url,
        driveFolderId: targetFolderRaw,
        connectionStatus: 'connected',
        lastStatusMessage: msg,
        lastCheckedAt: nowIso,
        lastBackupAt: nowIso,
        lastBackupFileName: savedFileName,
      };
      state.autoBackupSettings = updated;
      writeDb(state, ['settings']);
      return {
        ok: true,
        connected: true,
        message: msg,
        fileName: savedFileName,
        fileUrl,
        folderName,
        backupPayload,
        settings: updated,
      };
    } catch (err) {
      const detail = err instanceof Error ? err.message : 'Koneksi terputus';
      const msg = `Terputus Hubungan — Gagal mengirim backup ke URL Drive (${detail}).`;
      const updated: AutoBackupSettings = {
        ...current,
        driveUrl: check.url,
        driveFolderId: targetFolderRaw,
        connectionStatus: 'disconnected',
        lastStatusMessage: msg,
        lastCheckedAt: nowIso,
      };
      state.autoBackupSettings = updated;
      writeDb(state, ['settings']);
      return {
        ok: false,
        connected: false,
        message: msg,
        fileName,
        backupPayload,
        settings: updated,
      };
    }
  }

  async function testEvidenceDriveConnection(
    rawUrl: string,
    rawFolderId?: string
  ): Promise<{
    connected: boolean;
    message: string;
    settings: AutoBackupSettings;
  }> {
    const state = readDb();
    const current = normalizeAutoBackupSettings(state.autoBackupSettings);
    const now = new Date().toISOString();
    const enteredUrl = String(rawUrl || '').trim();
    const effectiveUrl = enteredUrl || String(current.driveUrl || '').trim();
    const targetFolderRaw =
      rawFolderId !== undefined && String(rawFolderId).trim()
        ? String(rawFolderId).trim()
        : current.evidenceDriveFolderId || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID;
    const folderId = extractDriveFolderId(targetFolderRaw) || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID;

    const check = validateDriveEndpointUrl(effectiveUrl);
    if (!check.valid) {
      const updated: AutoBackupSettings = {
        ...current,
        evidenceDriveUrl: enteredUrl,
        evidenceDriveFolderId: targetFolderRaw,
        evidenceConnectionStatus: 'disconnected',
        evidenceLastStatusMessage: `Terputus Hubungan — ${check.reason}`,
        evidenceLastCheckedAt: now,
      };
      state.autoBackupSettings = updated;
      writeDb(state, ['settings']);
      return {
        connected: false,
        message: updated.evidenceLastStatusMessage || '',
        settings: updated,
      };
    }

    try {
      const testUrl = new URL(check.url);
      testUrl.searchParams.set('folderId', folderId);
      const response = await fetch(testUrl.toString(), {
        method: 'GET',
        redirect: 'follow',
        signal: AbortSignal.timeout(12000),
      });
      const finalUrl = response.url || '';
      if (finalUrl.includes('accounts.google.com')) {
        const msg =
          'Terputus Hubungan — Web App Apps Script masih meminta login Google. Ubah "Who has access" menjadi "Anyone".';
        const updated: AutoBackupSettings = {
          ...current,
          evidenceDriveUrl: enteredUrl,
          evidenceDriveFolderId: targetFolderRaw,
          evidenceConnectionStatus: 'disconnected',
          evidenceLastStatusMessage: msg,
          evidenceLastCheckedAt: now,
        };
        state.autoBackupSettings = updated;
        writeDb(state, ['settings']);
        return { connected: false, message: msg, settings: updated };
      }

      const respText = await response.text();
      if (!response.ok || looksLikeHtmlResponse(respText)) {
        const msg =
          'Terputus Hubungan — URL Apps Script tidak merespons JSON yang valid. Pastikan deployment aktif dengan akses "Anyone".';
        const updated: AutoBackupSettings = {
          ...current,
          evidenceDriveUrl: enteredUrl,
          evidenceDriveFolderId: targetFolderRaw,
          evidenceConnectionStatus: 'disconnected',
          evidenceLastStatusMessage: msg,
          evidenceLastCheckedAt: now,
        };
        state.autoBackupSettings = updated;
        writeDb(state, ['settings']);
        return { connected: false, message: msg, settings: updated };
      }

      let parsedJson: Record<string, unknown> | null = null;
      try {
        parsedJson = JSON.parse(respText) as Record<string, unknown>;
      } catch {
        parsedJson = null;
      }

      if (parsedJson && parsedJson.ok === false) {
        const errDetail = String(parsedJson.error || 'Akses folder Drive gagal.');
        const msg = `Terputus Hubungan — Skrip Apps Script melaporkan error: ${errDetail}`;
        const updated: AutoBackupSettings = {
          ...current,
          evidenceDriveUrl: enteredUrl,
          evidenceDriveFolderId: targetFolderRaw,
          evidenceConnectionStatus: 'disconnected',
          evidenceLastStatusMessage: msg,
          evidenceLastCheckedAt: now,
        };
        state.autoBackupSettings = updated;
        writeDb(state, ['settings']);
        return { connected: false, message: msg, settings: updated };
      }

      if (isAppsScriptHost(check.url)) {
        if (!parsedJson || parsedJson.ok !== true) {
          const msg =
            'Terputus Hubungan — Respons Apps Script tidak valid. Salin skrip terbaru di Panduan lalu Deploy -> Manage deployments -> Edit -> New version.';
          const updated: AutoBackupSettings = {
            ...current,
            evidenceDriveUrl: enteredUrl,
            evidenceDriveFolderId: targetFolderRaw,
            evidenceConnectionStatus: 'disconnected',
            evidenceLastStatusMessage: msg,
            evidenceLastCheckedAt: now,
          };
          state.autoBackupSettings = updated;
          writeDb(state, ['settings']);
          return { connected: false, message: msg, settings: updated };
        }
        const returnedFolderId =
          typeof parsedJson.folderId === 'string' ? parsedJson.folderId.trim() : '';
        if (!returnedFolderId || (folderId && returnedFolderId !== folderId)) {
          const msg = !returnedFolderId
            ? `Terputus Hubungan — Skrip Apps Script masih versi lama dan belum terhubung ke folder Drive ID "${folderId}".`
            : `Terputus Hubungan — Folder ID yang diakses Apps Script (${returnedFolderId}) berbeda dengan ID tujuan (${folderId}).`;
          const updated: AutoBackupSettings = {
            ...current,
            evidenceDriveUrl: enteredUrl,
            evidenceDriveFolderId: targetFolderRaw,
            evidenceConnectionStatus: 'disconnected',
            evidenceLastStatusMessage: msg,
            evidenceLastCheckedAt: now,
          };
          state.autoBackupSettings = updated;
          writeDb(state, ['settings']);
          return { connected: false, message: msg, settings: updated };
        }
        if (parsedJson.supportsBase64 !== true) {
          const msg =
            'Terputus Hubungan — Skrip Apps Script Anda masih versi lama dan belum mendukung unggah foto/dokumen. Salin ulang skrip terbaru pada Panduan di Backup & Restore lalu Deploy -> Manage deployments -> Edit -> New version.';
          const updated: AutoBackupSettings = {
            ...current,
            evidenceDriveUrl: enteredUrl,
            evidenceDriveFolderId: targetFolderRaw,
            evidenceConnectionStatus: 'disconnected',
            evidenceLastStatusMessage: msg,
            evidenceLastCheckedAt: now,
          };
          state.autoBackupSettings = updated;
          writeDb(state, ['settings']);
          return { connected: false, message: msg, settings: updated };
        }
      }

      const folderLabel =
        parsedJson && typeof parsedJson.folderName === 'string' && parsedJson.folderName.trim()
          ? ` (Folder: "${parsedJson.folderName.trim()}")`
          : '';
      const msg = `Terhubung — Folder Drive bukti kedisiplinan siap menerima unggahan foto/dokumen${folderLabel}.`;
      const updated: AutoBackupSettings = {
        ...current,
        evidenceDriveUrl: enteredUrl,
        evidenceDriveFolderId: targetFolderRaw,
        evidenceConnectionStatus: 'connected',
        evidenceLastStatusMessage: msg,
        evidenceLastCheckedAt: now,
      };
      state.autoBackupSettings = updated;
      writeDb(state, ['settings']);
      return { connected: true, message: msg, settings: updated };
    } catch (err) {
      const detail = err instanceof Error ? err.message : 'Koneksi gagal dijangkau';
      const msg = `Terputus Hubungan — Gagal menghubungi Drive bukti (${detail}).`;
      const updated: AutoBackupSettings = {
        ...current,
        evidenceDriveUrl: enteredUrl,
        evidenceDriveFolderId: targetFolderRaw,
        evidenceConnectionStatus: 'disconnected',
        evidenceLastStatusMessage: msg,
        evidenceLastCheckedAt: now,
      };
      state.autoBackupSettings = updated;
      writeDb(state, ['settings']);
      return { connected: false, message: msg, settings: updated };
    }
  }

  // --- BACKUP, RESTORE & ARSIP DATA TERHAPUS (RECYCLE BIN) ---
  app.get('/api/backup', (_req, res) => {
    const state = readDb();
    return res.json(buildFullBackupPayload(state));
  });

  app.put('/api/backup/auto-config', (req, res) => {
    const state = readDb();
    const current = normalizeAutoBackupSettings(state.autoBackupSettings);
    const body = (req.body || {}) as Partial<AutoBackupSettings>;
    const nextUrl = typeof body.driveUrl === 'string' ? body.driveUrl.trim() : current.driveUrl;
    const nextFolderId =
      typeof body.driveFolderId === 'string' && body.driveFolderId.trim()
        ? body.driveFolderId.trim()
        : current.driveFolderId || DEFAULT_DRIVE_FOLDER_ID;
    const urlChanged = nextUrl !== current.driveUrl;
    const folderChanged = nextFolderId !== (current.driveFolderId || '');

    const nextEvidenceUrl =
      typeof body.evidenceDriveUrl === 'string'
        ? body.evidenceDriveUrl.trim()
        : current.evidenceDriveUrl || '';
    const nextEvidenceFolderId =
      typeof body.evidenceDriveFolderId === 'string'
        ? body.evidenceDriveFolderId.trim() || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID
        : current.evidenceDriveFolderId || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID;
    const evidenceUrlChanged =
      (nextEvidenceUrl || nextUrl) !== ((current.evidenceDriveUrl || '') || current.driveUrl);
    const evidenceFolderChanged =
      nextEvidenceFolderId !== (current.evidenceDriveFolderId || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID);

    const validDays: readonly AutoBackupDayKey[] = [
      'everyday',
      'senin',
      'selasa',
      'rabu',
      'kamis',
      'jumat',
      'sabtu',
      'minggu',
    ];
    const scheduleDay = validDays.includes(body.scheduleDay as AutoBackupDayKey)
      ? (body.scheduleDay as AutoBackupDayKey)
      : current.scheduleDay;

    let timerHours =
      body.timerHours !== undefined
        ? Math.max(0, Math.min(99, Math.floor(Number(body.timerHours) || 0)))
        : current.timerHours;
    let timerMinutes =
      body.timerMinutes !== undefined
        ? Math.max(0, Math.min(59, Math.floor(Number(body.timerMinutes) || 0)))
        : current.timerMinutes;
    let timerSeconds =
      body.timerSeconds !== undefined
        ? Math.max(0, Math.min(59, Math.floor(Number(body.timerSeconds) || 0)))
        : current.timerSeconds;
    if (timerHours === 0 && timerMinutes === 0 && timerSeconds < 10) {
      timerSeconds = 10;
    }

    const effectiveEvidenceUrl = nextEvidenceUrl || nextUrl;

    const updated: AutoBackupSettings = {
      ...current,
      enabled: body.enabled !== undefined ? Boolean(body.enabled) : current.enabled,
      scheduleDay,
      timerHours,
      timerMinutes,
      timerSeconds,
      autoDownloadFile:
        body.autoDownloadFile !== undefined ? Boolean(body.autoDownloadFile) : current.autoDownloadFile,
      driveUrl: nextUrl,
      driveFolderId: nextFolderId,
      connectionStatus: !nextUrl
        ? 'disconnected'
        : urlChanged || folderChanged
        ? 'disconnected'
        : current.connectionStatus,
      lastStatusMessage: !nextUrl
        ? 'Terputus Hubungan — URL Drive belum diisi.'
        : urlChanged || folderChanged
        ? 'Terputus Hubungan — Pengaturan URL/Folder Drive diperbarui, klik Uji Koneksi untuk menghubungkan.'
        : current.lastStatusMessage,
      evidenceDriveUrl: nextEvidenceUrl,
      evidenceDriveFolderId: nextEvidenceFolderId,
      evidenceConnectionStatus: !effectiveEvidenceUrl
        ? 'disconnected'
        : evidenceUrlChanged || evidenceFolderChanged
        ? 'disconnected'
        : current.evidenceConnectionStatus || 'disconnected',
      evidenceLastStatusMessage: !effectiveEvidenceUrl
        ? 'Terputus Hubungan — URL Web App Drive belum diisi.'
        : evidenceUrlChanged || evidenceFolderChanged
        ? 'Pengaturan Drive bukti diperbarui, klik Uji Koneksi Drive Bukti untuk memverifikasi.'
        : current.evidenceLastStatusMessage || 'Belum diuji.',
    };
    state.autoBackupSettings = updated;
    writeDb(state, ['settings']);
    return res.json({ ok: true, settings: updated });
  });

  app.post('/api/backup/check-drive', async (req, res) => {
    const body = (req.body || {}) as { driveUrl?: string; driveFolderId?: string };
    const state = readDb();
    const current = normalizeAutoBackupSettings(state.autoBackupSettings);
    const targetUrl = typeof body.driveUrl === 'string' ? body.driveUrl : current.driveUrl;
    const targetFolderId =
      typeof body.driveFolderId === 'string' ? body.driveFolderId : current.driveFolderId;
    const result = await testDriveUrlConnection(targetUrl, targetFolderId);
    return res.json({ ok: result.connected, ...result });
  });

  app.post('/api/discipline/evidence-drive/check', async (req, res) => {
    const body = (req.body || {}) as { evidenceDriveUrl?: string; evidenceDriveFolderId?: string };
    const state = readDb();
    const current = normalizeAutoBackupSettings(state.autoBackupSettings);
    const targetUrl =
      typeof body.evidenceDriveUrl === 'string' ? body.evidenceDriveUrl : current.evidenceDriveUrl || '';
    const targetFolderId =
      typeof body.evidenceDriveFolderId === 'string'
        ? body.evidenceDriveFolderId
        : current.evidenceDriveFolderId || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID;
    const result = await testEvidenceDriveConnection(targetUrl, targetFolderId);
    return res.json({ ok: result.connected, ...result });
  });

  app.post('/api/discipline/evidence-upload', async (req, res) => {
    const body = (req.body || {}) as {
      filename?: string;
      mimeType?: string;
      size?: number;
      base64Data?: string;
      studentName?: string;
      className?: string;
      date?: string;
    };

    const rawFilename = String(body.filename || '').trim();
    const rawMime = String(body.mimeType || 'application/octet-stream').trim();
    let base64Data = String(body.base64Data || '').trim();
    if (base64Data.includes(',')) {
      base64Data = base64Data.split(',').pop() || '';
    }
    base64Data = base64Data.replace(/\s+/g, '');

    if (!rawFilename || !base64Data) {
      return res.status(400).json({ error: 'File dokumen/foto wajib diisi sebelum diunggah.' });
    }

    const decodedSize = Buffer.byteLength(base64Data, 'base64');
    if (decodedSize <= 0 || decodedSize > 10 * 1024 * 1024) {
      return res.status(400).json({ error: 'Ukuran file maksimal 10 MB per unggahan.' });
    }

    const state = readDb();
    const current = normalizeAutoBackupSettings(state.autoBackupSettings);
    const targetUrl = String(current.evidenceDriveUrl || current.driveUrl || '').trim();
    const folderId =
      extractDriveFolderId(current.evidenceDriveFolderId || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID) ||
      DEFAULT_EVIDENCE_DRIVE_FOLDER_ID;

    const check = validateDriveEndpointUrl(targetUrl);
    if (!check.valid) {
      return res.status(400).json({
        error: `Konfigurasi Google Drive di menu Backup & Restore belum lengkap (${check.reason})`,
      });
    }

    const safeFilePrefix = [
      body.date ? String(body.date).replace(/[^0-9-]/g, '') : '',
      body.className ? String(body.className).replace(/[^a-zA-Z0-9_-]/g, '_') : '',
      body.studentName ? String(body.studentName).replace(/[^a-zA-Z0-9_-]/g, '_').slice(0, 24) : '',
    ]
      .filter(Boolean)
      .join('_');
    const cleanOrigName = rawFilename.replace(/[/\\:*?"<>|]/g, '_');
    const uploadFileName = safeFilePrefix ? `${safeFilePrefix}_${cleanOrigName}` : cleanOrigName;

    try {
      const uploadRes = await fetch(check.url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        redirect: 'follow',
        signal: AbortSignal.timeout(45000),
        body: JSON.stringify({
          filename: uploadFileName,
          mimeType: rawMime,
          encoding: 'base64',
          base64Data,
          folderId,
          appName: 'RuangKelas-Kedisiplinan',
          triggerSource: 'discipline-evidence',
        }),
      });

      const finalUrl = uploadRes.url || '';
      if (finalUrl.includes('accounts.google.com')) {
        return res.status(502).json({
          error:
            'Web App Apps Script meminta login Google. Ubah "Who has access" menjadi "Anyone" pada menu Backup & Restore.',
        });
      }

      const respText = await uploadRes.text();
      if (!uploadRes.ok || looksLikeHtmlResponse(respText)) {
        return res.status(502).json({
          error:
            'Gagal mengunggah ke Google Apps Script. Pastikan URL Web App & izin Drive di menu Backup & Restore sudah benar.',
        });
      }

      let parsedJson: Record<string, unknown> | null = null;
      try {
        parsedJson = JSON.parse(respText) as Record<string, unknown>;
      } catch {
        parsedJson = null;
      }

      if (!parsedJson || parsedJson.ok !== true) {
        const detail = parsedJson?.error ? String(parsedJson.error) : 'Respons Apps Script tidak valid.';
        return res.status(502).json({ error: `Gagal menyimpan ke Google Drive: ${detail}` });
      }

      const confirmedFileId = String(parsedJson.fileId || parsedJson.id || '').trim();
      if (!confirmedFileId) {
        return res.status(502).json({
          error:
            'Server Apps Script tidak mengembalikan ID file Google Drive. Perbarui skrip Apps Script di menu Backup & Restore.',
        });
      }

      if (isAppsScriptHost(check.url) && parsedJson.encoding !== 'base64') {
        return res.status(502).json({
          error:
            'Skrip Google Apps Script Anda masih versi lama dan belum mendukung unggah foto/dokumen. Salin ulang skrip terbaru di menu Backup & Restore -> Deploy -> Manage deployments -> Edit -> New version.',
        });
      }

      const returnedFolderId = String(parsedJson.folderId || '').trim();
      if (folderId && returnedFolderId && returnedFolderId !== folderId) {
        return res.status(502).json({
          error: `File tersimpan ke folder lain (${returnedFolderId}), bukan ke folder bukti (${folderId}).`,
        });
      }

      const nowIso = new Date().toISOString();
      const attachment: DisciplineAttachment = {
        id: `att-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
        name: rawFilename,
        mimeType: String(parsedJson.mimeType || rawMime),
        size: Math.max(0, Math.round(Number(body.size) || decodedSize)),
        driveFileId: confirmedFileId,
        driveUrl:
          typeof parsedJson.fileUrl === 'string' && parsedJson.fileUrl.trim()
            ? parsedJson.fileUrl.trim()
            : `https://drive.google.com/file/d/${confirmedFileId}/view`,
        folderId: returnedFolderId || folderId,
        uploadedAt: nowIso,
      };

      const updated: AutoBackupSettings = {
        ...current,
        evidenceConnectionStatus: 'connected',
        evidenceLastStatusMessage: `Terhubung — Bukti "${rawFilename}" berhasil tersimpan ke Drive.`,
        evidenceLastCheckedAt: nowIso,
      };
      state.autoBackupSettings = updated;
      writeDb(state, ['settings']);

      return res.json({ ok: true, attachment });
    } catch (err) {
      const detail = err instanceof Error ? err.message : 'Koneksi gagal';
      return res.status(502).json({
        error: `Gagal mengunggah bukti ke Google Drive (${detail}).`,
      });
    }
  });

  app.post('/api/backup/send-drive', async (req, res) => {
    const body = (req.body || {}) as {
      driveUrl?: string;
      driveFolderId?: string;
      triggerSource?: 'manual' | 'auto';
    };
    const result = await executeSendBackupToDrive(
      typeof body.driveUrl === 'string' ? body.driveUrl : undefined,
      body.triggerSource === 'auto' ? 'auto' : 'manual',
      typeof body.driveFolderId === 'string' ? body.driveFolderId : undefined
    );
    return res.json(result);
  });

  app.get('/api/database/sql', (_req, res) => {
    const state = readDb();
    const sqlContent = generateSqlDump(state);
    const sqlDir = path.resolve(process.cwd(), 'database');
    if (!fs.existsSync(sqlDir)) {
      fs.mkdirSync(sqlDir, { recursive: true });
    }
    const sqlPath = path.join(sqlDir, 'sistem_kelas_sekolah_digital.sql');
    try {
      fs.writeFileSync(sqlPath, sqlContent, 'utf-8');
    } catch {}

    const sqlDownloadName = `sistem_kelas_sekolah_digital-${formatBackupTimestamp()}.sql`;
    res.setHeader('Content-Type', 'application/sql; charset=utf-8');
    res.setHeader('Content-Disposition', `attachment; filename="${sqlDownloadName}"`);
    return res.send(sqlContent);
  });

  // --- TAHUN PELAJARAN & SEMESTER (PENGELOLAAN PERIODE DATA KESELURUHAN) ---
  app.get('/api/academic-years', (_req, res) => {
    const state = readDb();
    const stats = computeAcademicYearStats(state);
    const items = (state.academicYears || []).map((p) =>
      p.id === state.activeAcademicYearId ? { ...p, isActive: true, stats } : { ...p, isActive: false }
    );
    return res.json({
      activeAcademicYearId: state.activeAcademicYearId || items[0]?.id || '',
      activeAcademicYear: state.activeAcademicYear || items[0]?.year || '2026/2027',
      activeSemester: state.activeSemester || 'Ganjil',
      items,
    });
  });

  app.post('/api/academic-years', (req, res) => {
    const state = readDb();
    const body = (req.body || {}) as {
      year?: string;
      semester?: AcademicSemester;
      isActive?: boolean;
      description?: string;
      initMode?: AcademicYearInitMode;
      sourcePeriodId?: string;
    };
    const year = String(body.year || '').trim();
    if (!year) {
      return res.status(400).json({ error: 'Tahun Pelajaran wajib diisi (contoh: 2026/2027).' });
    }
    const semester: AcademicSemester = body.semester === 'Genap' ? 'Genap' : 'Ganjil';
    const existing = (state.academicYears || []).find(
      (p) => p.year.trim().toLowerCase() === year.toLowerCase() && p.semester === semester
    );
    if (existing) {
      return res.status(400).json({
        error: `Tahun Pelajaran ${year} Semester ${semester} sudah terdaftar.`,
      });
    }

    const initMode: AcademicYearInitMode =
      body.initMode === 'copy-all' || body.initMode === 'empty' ? body.initMode : 'copy-master';

    let sourceState: SchoolState = state;
    if (body.sourcePeriodId && body.sourcePeriodId !== state.activeAcademicYearId) {
      const snap = readPeriodSnapshot(body.sourcePeriodId);
      if (snap) {
        const { state: normSnap } = normalizeSchoolState({
          ...snap,
          loginSettings: state.loginSettings,
          autoBackupSettings: state.autoBackupSettings,
        });
        sourceState = normSnap;
      }
    }

    const snapshotState = buildInitialStateForNewPeriod(sourceState, year, semester, initMode);
    const nowIso = new Date().toISOString();
    const newPeriod: AcademicYearPeriod = {
      id: uid('tp'),
      year,
      semester,
      isActive: false,
      description: String(body.description || '').trim(),
      createdAt: nowIso,
      updatedAt: nowIso,
      stats: computeAcademicYearStats(snapshotState),
    };

    writePeriodSnapshot(newPeriod.id, snapshotState);
    state.academicYears = [...(state.academicYears || []), newPeriod];
    writeDb(state, ['settings']);

    if (body.isActive) {
      const nextState = activateAcademicPeriod(state, newPeriod.id);
      return res.status(201).json({
        ok: true,
        period: (nextState.academicYears || []).find((p) => p.id === newPeriod.id) || newPeriod,
        activeAcademicYearId: nextState.activeAcademicYearId,
        activeAcademicYear: nextState.activeAcademicYear,
        activeSemester: nextState.activeSemester,
        items: nextState.academicYears || [],
        state: nextState,
      });
    }

    return res.status(201).json({
      ok: true,
      period: newPeriod,
      activeAcademicYearId: state.activeAcademicYearId,
      activeAcademicYear: state.activeAcademicYear,
      activeSemester: state.activeSemester,
      items: state.academicYears || [],
      state,
    });
  });

  app.put('/api/academic-years/:id', (req, res) => {
    const state = readDb();
    const id = req.params.id;
    const periods = state.academicYears || [];
    const idx = periods.findIndex((p) => p.id === id);
    if (idx === -1) {
      return res.status(404).json({ error: 'Periode tahun pelajaran tidak ditemukan.' });
    }
    const current = periods[idx];
    const body = (req.body || {}) as {
      year?: string;
      semester?: AcademicSemester;
      isActive?: boolean;
      description?: string;
    };
    const nextYear = typeof body.year === 'string' && body.year.trim() ? body.year.trim() : current.year;
    const nextSemester: AcademicSemester =
      body.semester === 'Genap' || body.semester === 'Ganjil' ? body.semester : current.semester;
    const duplicate = periods.find(
      (p) =>
        p.id !== id &&
        p.year.trim().toLowerCase() === nextYear.toLowerCase() &&
        p.semester === nextSemester
    );
    if (duplicate) {
      return res.status(400).json({
        error: `Kombinasi Tahun Pelajaran ${nextYear} Semester ${nextSemester} sudah ada.`,
      });
    }

    const nowIso = new Date().toISOString();
    const updatedPeriod: AcademicYearPeriod = {
      ...current,
      year: nextYear,
      semester: nextSemester,
      description:
        typeof body.description === 'string' ? body.description.trim() : current.description || '',
      updatedAt: nowIso,
    };
    state.academicYears = periods.map((p) => (p.id === id ? updatedPeriod : p));

    if (id === state.activeAcademicYearId) {
      state.activeAcademicYear = nextYear;
      state.activeSemester = nextSemester;
      state.stsSettings = syncStsSettingsWithPeriod(state.stsSettings, nextYear, nextSemester);
      writeDb(state, ['settings']);
    } else {
      const snap = readPeriodSnapshot(id);
      if (snap) {
        const updatedSnap: SchoolState = {
          ...(snap as SchoolState),
          stsSettings: syncStsSettingsWithPeriod(
            (snap.stsSettings || state.stsSettings) as StsReportSettings,
            nextYear,
            nextSemester
          ),
        };
        writePeriodSnapshot(id, updatedSnap);
      }
      writeDb(state, ['settings']);
    }

    if (body.isActive && id !== state.activeAcademicYearId) {
      const nextState = activateAcademicPeriod(state, id);
      return res.json({
        ok: true,
        period: (nextState.academicYears || []).find((p) => p.id === id) || updatedPeriod,
        activeAcademicYearId: nextState.activeAcademicYearId,
        activeAcademicYear: nextState.activeAcademicYear,
        activeSemester: nextState.activeSemester,
        items: nextState.academicYears || [],
        state: nextState,
      });
    }

    return res.json({
      ok: true,
      period: (state.academicYears || []).find((p) => p.id === id) || updatedPeriod,
      activeAcademicYearId: state.activeAcademicYearId,
      activeAcademicYear: state.activeAcademicYear,
      activeSemester: state.activeSemester,
      items: state.academicYears || [],
      state,
    });
  });

  app.post('/api/academic-years/:id/activate', (req, res) => {
    const state = readDb();
    try {
      const nextState = activateAcademicPeriod(state, req.params.id);
      return res.json({
        ok: true,
        period: (nextState.academicYears || []).find((p) => p.id === req.params.id),
        activeAcademicYearId: nextState.activeAcademicYearId,
        activeAcademicYear: nextState.activeAcademicYear,
        activeSemester: nextState.activeSemester,
        items: nextState.academicYears || [],
        state: nextState,
      });
    } catch (err) {
      return res.status(404).json({
        error: err instanceof Error ? err.message : 'Gagal mengaktifkan tahun pelajaran.',
      });
    }
  });

  app.post('/api/academic-years/switch-semester', (req, res) => {
    const state = readDb();
    const body = (req.body || {}) as {
      semester?: AcademicSemester;
      initMode?: AcademicYearInitMode;
    };
    const targetSemester: AcademicSemester = body.semester === 'Genap' ? 'Genap' : 'Ganjil';
    const currentYear = state.activeAcademicYear || '2026/2027';
    const existing = (state.academicYears || []).find(
      (p) =>
        p.year.trim().toLowerCase() === currentYear.trim().toLowerCase() &&
        p.semester === targetSemester
    );

    if (existing) {
      if (existing.id === state.activeAcademicYearId) {
        return res.json({
          ok: true,
          created: false,
          period: existing,
          activeAcademicYearId: state.activeAcademicYearId,
          activeAcademicYear: state.activeAcademicYear,
          activeSemester: state.activeSemester,
          items: state.academicYears || [],
          state,
        });
      }
      const nextState = activateAcademicPeriod(state, existing.id);
      return res.json({
        ok: true,
        created: false,
        period: (nextState.academicYears || []).find((p) => p.id === existing.id) || existing,
        activeAcademicYearId: nextState.activeAcademicYearId,
        activeAcademicYear: nextState.activeAcademicYear,
        activeSemester: nextState.activeSemester,
        items: nextState.academicYears || [],
        state: nextState,
      });
    }

    const initMode: AcademicYearInitMode =
      body.initMode === 'copy-all' || body.initMode === 'empty' ? body.initMode : 'copy-master';
    const snapshotState = buildInitialStateForNewPeriod(
      state,
      currentYear,
      targetSemester,
      initMode
    );
    const nowIso = new Date().toISOString();
    const newPeriod: AcademicYearPeriod = {
      id: uid('tp'),
      year: currentYear,
      semester: targetSemester,
      isActive: false,
      description: `Semester ${targetSemester} Tahun Pelajaran ${currentYear}`,
      createdAt: nowIso,
      updatedAt: nowIso,
      stats: computeAcademicYearStats(snapshotState),
    };
    writePeriodSnapshot(newPeriod.id, snapshotState);
    state.academicYears = [...(state.academicYears || []), newPeriod];
    writeDb(state, ['settings']);
    const nextState = activateAcademicPeriod(state, newPeriod.id);
    return res.json({
      ok: true,
      created: true,
      period: (nextState.academicYears || []).find((p) => p.id === newPeriod.id) || newPeriod,
      activeAcademicYearId: nextState.activeAcademicYearId,
      activeAcademicYear: nextState.activeAcademicYear,
      activeSemester: nextState.activeSemester,
      items: nextState.academicYears || [],
      state: nextState,
    });
  });

  app.delete('/api/academic-years/:id', (req, res) => {
    const state = readDb();
    const id = req.params.id;
    const periods = state.academicYears || [];
    if (periods.length <= 1) {
      return res.status(400).json({ error: 'Minimal harus terdapat satu periode tahun pelajaran.' });
    }
    const target = periods.find((p) => p.id === id);
    if (!target) {
      return res.status(404).json({ error: 'Periode tahun pelajaran tidak ditemukan.' });
    }
    if (target.isActive || id === state.activeAcademicYearId) {
      return res.status(400).json({
        error: 'Periode yang sedang aktif tidak dapat dihapus. Aktifkan periode lain terlebih dahulu.',
      });
    }
    state.academicYears = periods.filter((p) => p.id !== id);
    deletePeriodSnapshot(id);
    writeDb(state, ['settings']);
    return res.json({
      ok: true,
      activeAcademicYearId: state.activeAcademicYearId,
      activeAcademicYear: state.activeAcademicYear,
      activeSemester: state.activeSemester,
      items: state.academicYears,
    });
  });

  app.get('/api/academic-years/:id/master-preview', (req, res) => {
    const state = readDb();
    const id = req.params.id;
    const period = (state.academicYears || []).find((p) => p.id === id);
    if (!period) {
      return res.status(404).json({ error: 'Periode tahun pelajaran tidak ditemukan.' });
    }
    let classes: ClassRoom[] = [];
    let students: Student[] = [];
    if (id === state.activeAcademicYearId) {
      classes = Array.isArray(state.classes) ? state.classes : [];
      students = Array.isArray(state.students) ? state.students : [];
    } else {
      const snap = readPeriodSnapshot(id);
      if (!snap) {
        return res.status(404).json({ error: 'Snapshot data periode tahun pelajaran tidak ditemukan.' });
      }
      classes = Array.isArray(snap.classes) ? (snap.classes as ClassRoom[]) : [];
      students = Array.isArray(snap.students) ? (snap.students as Student[]) : [];
    }
    const preview: AcademicYearMasterPreview = {
      periodId: period.id,
      year: period.year,
      semester: period.semester,
      classes,
      students,
    };
    return res.json(preview);
  });

  app.post('/api/classes/promote-pull', (req, res) => {
    const state = readDb();
    const body = (req.body || {}) as Partial<PromotePullPayload>;
    const sourcePeriodId = String(body.sourcePeriodId || '').trim();
    const mappings = Array.isArray(body.mappings) ? body.mappings : [];
    if (!sourcePeriodId) {
      return res.status(400).json({ error: 'Periode sumber wajib dipilih.' });
    }
    const sourcePeriod = (state.academicYears || []).find((p) => p.id === sourcePeriodId);
    if (!sourcePeriod) {
      return res.status(404).json({ error: 'Periode tahun pelajaran sumber tidak ditemukan.' });
    }
    if (mappings.length === 0) {
      return res.status(400).json({ error: 'Daftar pemetaan kelas tidak boleh kosong.' });
    }

    let sourceClasses: ClassRoom[] = [];
    let sourceStudents: Student[] = [];
    if (sourcePeriodId === state.activeAcademicYearId) {
      sourceClasses = Array.isArray(state.classes) ? state.classes.map((c) => ({ ...c })) : [];
      sourceStudents = Array.isArray(state.students) ? state.students.map((s) => ({ ...s })) : [];
    } else {
      const snap = readPeriodSnapshot(sourcePeriodId);
      if (!snap) {
        return res.status(404).json({ error: 'Snapshot data periode sumber tidak ditemukan.' });
      }
      sourceClasses = Array.isArray(snap.classes)
        ? (snap.classes as ClassRoom[]).map((c) => ({ ...c }))
        : [];
      sourceStudents = Array.isArray(snap.students)
        ? (snap.students as Student[]).map((s) => ({ ...s }))
        : [];
    }

    const effectiveMergeMode: 'replace' | 'merge' =
      sourcePeriodId === state.activeAcademicYearId
        ? 'replace'
        : body.mergeMode === 'merge'
        ? 'merge'
        : 'replace';

    const nextClasses: ClassRoom[] =
      effectiveMergeMode === 'merge' ? state.classes.map((c) => ({ ...c })) : [];
    const nextStudents: Student[] =
      effectiveMergeMode === 'merge' ? state.students.map((s) => ({ ...s })) : [];

    const usedClassIds = new Set(nextClasses.map((c) => c.id));
    const usedStudentIds = new Set(nextStudents.map((s) => s.id));
    const classIdMap = new Map<string, string>();
    const studentIdMap = new Map<string, string>();

    let promotedClassCount = 0;
    let deletedClassCount = 0;
    let promotedStudentCount = 0;
    let removedStudentCount = 0;

    const targetAcademicYear = state.activeAcademicYear || '2026/2027';

    for (const mapping of mappings) {
      if (!mapping || typeof mapping.sourceClassId !== 'string') continue;
      const srcCls = sourceClasses.find((c) => c.id === mapping.sourceClassId);
      if (!srcCls) continue;

      const classStudents = sourceStudents.filter((s) => s.classId === srcCls.id);

      if (mapping.action === 'delete') {
        deletedClassCount += 1;
        removedStudentCount += classStudents.length;
        continue;
      }

      const targetClassName = String(mapping.targetClassName || '').trim() || srcCls.name;
      const targetGradeLevel = String(mapping.targetGradeLevel || '').trim() || srcCls.gradeLevel;

      let targetClassId: string;
      const existingTargetClass =
        effectiveMergeMode === 'merge'
          ? nextClasses.find(
              (c) =>
                c.name.trim().toLowerCase() === targetClassName.toLowerCase() &&
                c.gradeLevel.trim().toLowerCase() === targetGradeLevel.toLowerCase()
            )
          : undefined;

      if (existingTargetClass) {
        targetClassId = existingTargetClass.id;
      } else {
        targetClassId = !usedClassIds.has(srcCls.id) ? srcCls.id : uid('cls');
        usedClassIds.add(targetClassId);
        nextClasses.push({
          ...srcCls,
          id: targetClassId,
          name: targetClassName,
          gradeLevel: targetGradeLevel,
          academicYear: targetAcademicYear,
        });
      }

      promotedClassCount += 1;
      classIdMap.set(srcCls.id, targetClassId);

      for (const stu of classStudents) {
        if (stu.status === 'Lulus') {
          removedStudentCount += 1;
          continue;
        }
        const normalizedNis = String(stu.nis || '').trim().toLowerCase();
        if (effectiveMergeMode === 'merge' && normalizedNis) {
          const existingIdx = nextStudents.findIndex(
            (x) => String(x.nis || '').trim().toLowerCase() === normalizedNis
          );
          if (existingIdx !== -1) {
            nextStudents[existingIdx] = {
              ...nextStudents[existingIdx],
              classId: targetClassId,
              name: stu.name || nextStudents[existingIdx].name,
              nisn: stu.nisn || nextStudents[existingIdx].nisn,
              gender: stu.gender || nextStudents[existingIdx].gender,
              parentPhone: stu.parentPhone || nextStudents[existingIdx].parentPhone,
              status: stu.status || nextStudents[existingIdx].status,
            };
            studentIdMap.set(stu.id, nextStudents[existingIdx].id);
            promotedStudentCount += 1;
            continue;
          }
        }

        const targetStuId = !usedStudentIds.has(stu.id) ? stu.id : uid('stu');
        usedStudentIds.add(targetStuId);
        nextStudents.push({
          ...stu,
          id: targetStuId,
          classId: targetClassId,
        });
        studentIdMap.set(stu.id, targetStuId);
        promotedStudentCount += 1;
      }
    }

    const validClassIds = new Set(nextClasses.map((c) => c.id));
    const validStudentIds = new Set(nextStudents.map((s) => s.id));

    state.classes = nextClasses;
    state.students = nextStudents;

    state.homeroomTeachers = (state.homeroomTeachers || []).map((t) => {
      if (!t.classId) return t;
      const mapped = classIdMap.get(t.classId);
      if (mapped && validClassIds.has(mapped)) {
        return { ...t, classId: mapped };
      }
      if (!validClassIds.has(t.classId)) {
        return { ...t, classId: '' };
      }
      return t;
    });

    state.users = (state.users || []).map((u) => {
      let nextClassId = u.classId;
      let nextStudentId = u.studentId;
      if (nextClassId) {
        const mappedCls = classIdMap.get(nextClassId);
        nextClassId = mappedCls && validClassIds.has(mappedCls)
          ? mappedCls
          : validClassIds.has(nextClassId)
          ? nextClassId
          : undefined;
      }
      if (nextStudentId) {
        const mappedStu = studentIdMap.get(nextStudentId);
        nextStudentId = mappedStu && validStudentIds.has(mappedStu)
          ? mappedStu
          : validStudentIds.has(nextStudentId)
          ? nextStudentId
          : undefined;
      }
      return {
        ...u,
        classId: nextClassId,
        studentId: nextStudentId,
      };
    });

    const shardsToWrite: DbShard[] = ['master'];
    if (effectiveMergeMode === 'replace') {
      state.absences = (state.absences || []).filter(
        (r) => validClassIds.has(r.classId) && validStudentIds.has(r.studentId)
      );
      state.fullAttendance = (state.fullAttendance || []).filter((r) =>
        validClassIds.has(r.classId)
      );
      state.truancies = (state.truancies || []).filter(
        (r) => validClassIds.has(r.classId) && validStudentIds.has(r.studentId)
      );
      state.grades = (state.grades || []).filter(
        (r) => validClassIds.has(r.classId) && validStudentIds.has(r.studentId)
      );
      state.katrolConfigs = (state.katrolConfigs || []).filter((r) =>
        validClassIds.has(r.classId)
      );
      state.disciplineRecords = (state.disciplineRecords || []).filter(
        (r) => validClassIds.has(r.classId) && validStudentIds.has(r.studentId)
      );
      state.stsScores = (state.stsScores || []).filter(
        (r) => validClassIds.has(r.classId) && validStudentIds.has(r.studentId)
      );
      state.stsAttendance = (state.stsAttendance || []).filter(
        (r) => validClassIds.has(r.classId) && validStudentIds.has(r.studentId)
      );
      state.semesterScores = (state.semesterScores || []).filter(
        (r) => validClassIds.has(r.classId) && validStudentIds.has(r.studentId)
      );
      state.tkaScores = (state.tkaScores || []).filter(
        (r) => validClassIds.has(r.classId) && validStudentIds.has(r.studentId)
      );
      shardsToWrite.push('attendance', 'grades', 'learning', 'sts');
    }

    writeDb(state, shardsToWrite);

    const parts: string[] = [
      `${promotedClassCount} kelas dan ${promotedStudentCount} siswa berhasil ditarik/diproses ke Tahun Pelajaran ${targetAcademicYear}`,
    ];
    if (deletedClassCount > 0) {
      parts.push(
        `${deletedClassCount} kelas tingkat akhir (${removedStudentCount} siswa) dihapus otomatis`
      );
    } else if (removedStudentCount > 0) {
      parts.push(`${removedStudentCount} siswa berstatus Lulus tidak disertakan`);
    }

    const response: PromotePullResponse = {
      ok: true,
      promotedClassCount,
      deletedClassCount,
      promotedStudentCount,
      removedStudentCount,
      message: `${parts.join(', ')}.`,
    };
    return res.json(response);
  });

  const TKA_SEMESTER_SUBJECT_ALIASES: Record<TkaSubjectKey, string[]> = {
    matematika: ['matematika (umum)', 'matematika', 'mtk', 'mat'],
    bahasa_indonesia: ['bahasa indonesia', 'b. indonesia', 'b indonesia', 'bindo', 'bin'],
    bahasa_inggris: ['bahasa inggris', 'b. inggris', 'b inggris', 'bing', 'big'],
    ipa: ['ilmu pengetahuan alam (ipa)', 'ilmu pengetahuan alam', 'ipa terpadu', 'ipa'],
    ips: ['ilmu pengetahuan sosial (ips)', 'ilmu pengetahuan sosial', 'ips terpadu', 'ips'],
    ppkn: ['pendidikan pancasila', 'ppkn', 'pkn', 'pancasila'],
    agama: [
      'pendidikan agama islam dan budi pekerti',
      'pendidikan agama dan budi pekerti',
      'pendidikan agama islam',
      'pendidikan agama',
      'paibp',
      'pai',
      'agama',
    ],
    pak: [
      'pendidikan agama kristen',
      'pendidikan agama kristen dan budi pekerti',
      'agama kristen',
      'pak',
    ],
  };

  function extractTkaSubjectsFromSemesterRecord(
    scores: Record<string, number | null> | undefined
  ): Record<TkaSubjectKey, number | null> {
    const result: Record<TkaSubjectKey, number | null> = {
      matematika: null,
      bahasa_indonesia: null,
      bahasa_inggris: null,
      ipa: null,
      ips: null,
      ppkn: null,
      agama: null,
      pak: null,
    };
    if (!scores || typeof scores !== 'object') return result;

    const lowerScoreMap = new Map<string, number>();
    for (const [key, rawVal] of Object.entries(scores)) {
      if (typeof rawVal === 'number' && Number.isFinite(rawVal)) {
        lowerScoreMap.set(key.trim().toLowerCase(), Math.max(0, Math.min(100, Math.round(rawVal * 100) / 100)));
      }
    }

    for (const subKey of TKA_SUBJECT_KEYS) {
      for (const alias of TKA_SEMESTER_SUBJECT_ALIASES[subKey]) {
        const val = lowerScoreMap.get(alias);
        if (val !== undefined) {
          result[subKey] = val;
          break;
        }
      }
    }
    return result;
  }

  function suggestTkaSemesterSlot(
    classObj: ClassRoom | undefined,
    periodSemester: AcademicSemester
  ): TkaSemesterSlot {
    const raw = `${classObj?.gradeLevel || ''} ${classObj?.name || ''}`.toUpperCase();
    const romanMatch = raw.match(/\b(XII|XI|X|IX|VIII|VII)\b/);
    const numMatch = raw.match(/\b(12|11|10|9|8|7)\b/);
    const token = romanMatch?.[1] || numMatch?.[1] || '';
    const isGenap = periodSemester === 'Genap';

    if (token === 'VII' || token === '7' || token === 'X' || token === '10') {
      return isGenap ? 's2' : 's1';
    }
    if (token === 'VIII' || token === '8' || token === 'XI' || token === '11') {
      return isGenap ? 's4' : 's3';
    }
    if (token === 'IX' || token === '9' || token === 'XII' || token === '12') {
      return 's5';
    }
    return isGenap ? 's2' : 's1';
  }

  function normalizeTkaPullGradeLevel(raw: unknown): '7' | '8' | '9' | '' {
    const s = String(raw ?? '').trim().toUpperCase();
    if (s === '7' || s === 'VII' || s === 'GRADE7') return '7';
    if (s === '8' || s === 'VIII' || s === 'GRADE8') return '8';
    if (s === '9' || s === 'IX' || s === 'GRADE9') return '9';
    return '';
  }

  function detectTkaClassGradeLevel(classObj: ClassRoom | undefined): '7' | '8' | '9' | null {
    if (!classObj) return null;
    const check = (raw?: string): '7' | '8' | '9' | 'OTHER' | null => {
      const s = String(raw || '').trim().toUpperCase();
      if (!s) return null;
      if (/\b(XII|XI|X|12|11|10)\b/.test(s)) return 'OTHER';
      if (/(?:^|[\s\-_/(])(IX|9)(?=[A-Z\s\-_/.)]|$)/.test(s) || /\bKELAS\s*(IX|9)\b/.test(s)) {
        return '9';
      }
      if (/(?:^|[\s\-_/(])(VIII|8)(?=[A-Z\s\-_/.)]|$)/.test(s) || /\bKELAS\s*(VIII|8)\b/.test(s)) {
        return '8';
      }
      if (/(?:^|[\s\-_/(])(VII|7)(?=[A-Z\s\-_/.)]|$)/.test(s) || /\bKELAS\s*(VII|7)\b/.test(s)) {
        return '7';
      }
      if (/\b(VI|V|IV|III|II|I|[1-6])\b/.test(s)) return 'OTHER';
      return null;
    };
    const fromGrade = check(classObj.gradeLevel);
    if (fromGrade === '7' || fromGrade === '8' || fromGrade === '9') return fromGrade;
    if (fromGrade === 'OTHER') return null;
    const fromName = check(classObj.name);
    if (fromName === '7' || fromName === '8' || fromName === '9') return fromName;
    return null;
  }

  function resolveSourceStudentIdsForTarget(
    targetStu: Student,
    sourceStudents: Student[]
  ): string[] {
    const ids: string[] = [targetStu.id];
    const normNis = String(targetStu.nis || '').trim().toLowerCase();
    const normNisn = String(targetStu.nisn || '').trim().toLowerCase();
    const normName = String(targetStu.name || '').trim().toLowerCase();

    for (const src of sourceStudents) {
      if (src.id === targetStu.id) continue;
      const srcNis = String(src.nis || '').trim().toLowerCase();
      const srcNisn = String(src.nisn || '').trim().toLowerCase();
      if (normNis && srcNis && normNis === srcNis) {
        ids.push(src.id);
        continue;
      }
      if (normNisn && srcNisn && normNisn === srcNisn) {
        ids.push(src.id);
        continue;
      }
      if (!normNis && normName && String(src.name || '').trim().toLowerCase() === normName) {
        ids.push(src.id);
      }
    }
    return Array.from(new Set(ids));
  }

  function normalizeTkaSemesterFilter(raw: unknown): TkaSourceSemesterFilter {
    const val = String(raw || '').trim().toLowerCase();
    if (val === 'ganjil' || val === 'semester 1 (ganjil)' || val === '1') return 'Ganjil';
    if (val === 'genap' || val === 'semester 2 (genap)' || val === '2') return 'Genap';
    return 'ALL';
  }

  function parseAcademicYearStart(year: string | undefined): number {
    const match = String(year || '').match(/(\d{4})/);
    return match ? Number(match[1]) : 0;
  }

  function stsSemToAcademicSem(sem: string | undefined): AcademicSemester | null {
    const lower = String(sem || '').trim().toLowerCase();
    if (!lower) return null;
    if (lower.includes('genap') || lower === '2') return 'Genap';
    if (lower.includes('ganjil') || lower === '1') return 'Ganjil';
    return null;
  }

  function countFilledSemesterScores(r: SemesterScoreRecord): number {
    return Object.values(r.scores || {}).filter(
      (v) => typeof v === 'number' && Number.isFinite(v)
    ).length;
  }

  function getAllKnownAcademicPeriods(state: SchoolState): AcademicYearPeriod[] {
    const known = [...(state.academicYears || [])];
    const knownIds = new Set(known.map((p) => p.id));

    if (fs.existsSync(ACADEMIC_YEARS_DIR)) {
      const files = fs.readdirSync(ACADEMIC_YEARS_DIR).filter((f) => f.endsWith('.json'));
      for (const file of files) {
        const pid = file.slice(0, -'.json'.length);
        if (!pid || knownIds.has(pid)) continue;
        const snap = readPeriodSnapshot(pid);
        if (!snap) continue;
        const snapYear =
          typeof snap.activeAcademicYear === 'string' && snap.activeAcademicYear.trim()
            ? snap.activeAcademicYear.trim()
            : pid;
        const snapSem: AcademicSemester =
          snap.activeSemester === 'Genap' ? 'Genap' : 'Ganjil';
        known.push({
          id: pid,
          year: snapYear,
          semester: snapSem,
          isActive: pid === state.activeAcademicYearId,
          createdAt: '',
          updatedAt: '',
        });
        knownIds.add(pid);
      }
    }

    return known.sort((a, b) => {
      const yearDiff = parseAcademicYearStart(b.year) - parseAcademicYearStart(a.year);
      if (yearDiff !== 0) return yearDiff;
      if (a.semester !== b.semester) return a.semester === 'Genap' ? -1 : 1;
      return a.id.localeCompare(b.id);
    });
  }

  interface TkaSourceDataset {
    period: AcademicYearPeriod;
    classes: ClassRoom[];
    students: Student[];
    semesterScores: SemesterScoreRecord[];
    tkaScores: TkaScoreRecord[];
    restrictYear?: string;
    restrictSemester?: AcademicSemester;
  }

  function loadTkaDatasetForPeriod(
    state: SchoolState,
    period: AcademicYearPeriod
  ): TkaSourceDataset | null {
    if (period.id === state.activeAcademicYearId) {
      return {
        period,
        classes: Array.isArray(state.classes) ? state.classes : [],
        students: Array.isArray(state.students) ? state.students : [],
        semesterScores: Array.isArray(state.semesterScores) ? state.semesterScores : [],
        tkaScores: Array.isArray(state.tkaScores) ? state.tkaScores : [],
      };
    }
    const snap = readPeriodSnapshot(period.id);
    if (!snap) return null;
    return {
      period,
      classes: Array.isArray(snap.classes) ? (snap.classes as ClassRoom[]) : [],
      students: Array.isArray(snap.students) ? (snap.students as Student[]) : [],
      semesterScores: Array.isArray(snap.semesterScores)
        ? (snap.semesterScores as SemesterScoreRecord[])
        : [],
      tkaScores: Array.isArray(snap.tkaScores) ? (snap.tkaScores as TkaScoreRecord[]) : [],
    };
  }

  function filterDatasetSemesterRecords(
    dataset: TkaSourceDataset,
    semesterFilter: TkaSourceSemesterFilter
  ): SemesterScoreRecord[] {
    return dataset.semesterScores.filter((rec) => {
      if (dataset.restrictYear && String(rec.academicYear || '').trim() !== dataset.restrictYear) {
        return false;
      }
      const recSem = stsSemToAcademicSem(rec.semester);
      if (dataset.restrictSemester && recSem !== dataset.restrictSemester) {
        return false;
      }
      if (semesterFilter !== 'ALL' && recSem !== semesterFilter) {
        return false;
      }
      return true;
    });
  }

  function findBestSemesterScoreRecord(
    records: SemesterScoreRecord[],
    candidateStudentIds: string[],
    preferredSemester?: StsSemester
  ): SemesterScoreRecord | undefined {
    const idSet = new Set(candidateStudentIds);
    const matching = records.filter((r) => idSet.has(r.studentId));
    if (matching.length === 0) return undefined;

    const sorted = [...matching].sort((a, b) => {
      const filledA = countFilledSemesterScores(a) > 0 ? 1 : 0;
      const filledB = countFilledSemesterScores(b) > 0 ? 1 : 0;
      if (filledA !== filledB) return filledB - filledA;
      if (preferredSemester) {
        const aPref = a.semester === preferredSemester ? 1 : 0;
        const bPref = b.semester === preferredSemester ? 1 : 0;
        if (aPref !== bPref) return bPref - aPref;
      }
      const countDiff = countFilledSemesterScores(b) - countFilledSemesterScores(a);
      if (countDiff !== 0) return countDiff;
      return String(b.updatedAt || '').localeCompare(String(a.updatedAt || ''));
    });
    return sorted[0];
  }

  function findBestTkaScoreRecord(
    records: TkaScoreRecord[],
    candidateStudentIds: string[]
  ): TkaScoreRecord | undefined {
    const idSet = new Set(candidateStudentIds);
    return records.find((r) => idSet.has(r.studentId));
  }

  function hasAnyTkaValues(tkaRec: TkaScoreRecord | undefined): boolean {
    if (!tkaRec) return false;
    return (
      (typeof tkaRec.tkaMat === 'number' && Number.isFinite(tkaRec.tkaMat)) ||
      (typeof tkaRec.tkaBin === 'number' && Number.isFinite(tkaRec.tkaBin)) ||
      TKA_SUBJECT_KEYS.some((subKey) => {
        const sub = tkaRec.subjects?.[subKey];
        return (
          sub &&
          (['s1', 's2', 's3', 's4', 's5'] as const).some(
            (slot) => typeof sub[slot] === 'number' && Number.isFinite(sub[slot])
          )
        );
      })
    );
  }

  function resolveTkaSourceDatasets(
    state: SchoolState,
    rawSourceKey: string,
    rawPeriodId: string,
    semesterFilter: TkaSourceSemesterFilter
  ):
    | {
        ok: true;
        datasets: TkaSourceDataset[];
        resolvedPeriodId: string;
        displayYear: string;
        displaySemester: AcademicSemester | 'Semua';
        isPreviousScope: boolean;
      }
    | { ok: false; status: number; error: string } {
    const allPeriods = getAllKnownAcademicPeriods(state);
    const activePeriodId = state.activeAcademicYearId || '';
    const activeYear = state.activeAcademicYear || '';
    const activeSem: AcademicSemester = state.activeSemester === 'Genap' ? 'Genap' : 'Ganjil';

    const sourceKey = rawSourceKey.trim();

    if (sourceKey === '__PREVIOUS_ALL__') {
      const datasets: TkaSourceDataset[] = [];
      for (const p of allPeriods) {
        if (p.id === activePeriodId) continue;
        const ds = loadTkaDatasetForPeriod(state, p);
        if (ds) datasets.push(ds);
      }

      const activePeriod = allPeriods.find((p) => p.id === activePeriodId);
      if (activePeriod) {
        const historicalRecs = (state.semesterScores || []).filter((rec) => {
          if (countFilledSemesterScores(rec) === 0) return false;
          const recYear = String(rec.academicYear || '').trim();
          const recSem = stsSemToAcademicSem(rec.semester);
          return (
            (recYear && recYear !== activeYear) ||
            (recSem && recSem !== activeSem)
          );
        });
        if (historicalRecs.length > 0) {
          datasets.push({
            period: activePeriod,
            classes: Array.isArray(state.classes) ? state.classes : [],
            students: Array.isArray(state.students) ? state.students : [],
            semesterScores: historicalRecs,
            tkaScores: [],
          });
        }
      }

      return {
        ok: true,
        datasets,
        resolvedPeriodId: datasets[0]?.period.id || activePeriodId,
        displayYear: 'Semua Tahun Sebelumnya',
        displaySemester: semesterFilter === 'ALL' ? 'Semua' : semesterFilter,
        isPreviousScope: true,
      };
    }

    if (sourceKey.startsWith('record:')) {
      const bodyPart = sourceKey.slice('record:'.length);
      const parts = bodyPart.split('__');
      const pid = parts[0] || activePeriodId;
      const recYear = parts[1] || '';
      const recSemRaw = parts[2] === 'Genap' ? 'Genap' : parts[2] === 'Ganjil' ? 'Ganjil' : undefined;
      const period = allPeriods.find((p) => p.id === pid);
      if (!period) {
        return { ok: false, status: 404, error: 'Periode sumber arsip nilai tidak ditemukan.' };
      }
      const ds = loadTkaDatasetForPeriod(state, period);
      if (!ds) {
        return { ok: false, status: 404, error: 'Snapshot data periode sumber tidak ditemukan.' };
      }
      return {
        ok: true,
        datasets: [
          {
            ...ds,
            restrictYear: recYear || undefined,
            restrictSemester: recSemRaw,
          },
        ],
        resolvedPeriodId: period.id,
        displayYear: recYear || period.year,
        displaySemester: semesterFilter !== 'ALL' ? semesterFilter : recSemRaw || period.semester,
        isPreviousScope:
          period.id !== activePeriodId ||
          (Boolean(recYear) && recYear !== activeYear) ||
          (Boolean(recSemRaw) && recSemRaw !== activeSem),
      };
    }

    const explicitPid = sourceKey.startsWith('period:')
      ? sourceKey.slice('period:'.length)
      : rawPeriodId.trim();
    const resolvedPid = explicitPid === 'active' || !explicitPid ? activePeriodId : explicitPid;
    const period = allPeriods.find((p) => p.id === resolvedPid);
    if (!period) {
      return { ok: false, status: 404, error: 'Periode tahun pelajaran sumber tidak ditemukan.' };
    }
    const ds = loadTkaDatasetForPeriod(state, period);
    if (!ds) {
      return { ok: false, status: 404, error: 'Snapshot data periode sumber tidak ditemukan.' };
    }
    return {
      ok: true,
      datasets: [ds],
      resolvedPeriodId: period.id,
      displayYear: period.year,
      displaySemester: semesterFilter !== 'ALL' ? semesterFilter : period.semester,
      isPreviousScope: period.id !== activePeriodId,
    };
  }

  app.get('/api/tka/subjects', (_req, res) => {
    const state = readDb();
    return res.json(state.tkaCustomSubjects || createDefaultTkaCustomSubjects());
  });

  app.put('/api/tka/subjects', (req, res) => {
    if (isStudentActor(req)) {
      return res.status(403).json({
        error: 'Akses ditolak. Portal Peserta Didik tidak memiliki izin mengubah data ini.',
      });
    }
    const state = readDb();
    const body = req.body || {};
    const rawSubjects = body.subjects;
    if (!Array.isArray(rawSubjects)) {
      return res.status(400).json({ error: 'Data mata pelajaran TKA tidak valid.' });
    }
    state.tkaCustomSubjects = rawSubjects.map((s: any) => ({
      id: String(s.id || uid('tka-sub')),
      code: String(s.code || '').trim().toUpperCase(),
      name: String(s.name || '').trim(),
    }));

    const validIds = new Set(state.tkaCustomSubjects.map((s) => s.id));
    if (Array.isArray(state.tkaScores)) {
      state.tkaScores = state.tkaScores.map((record) => {
        const newCustomScores = { ...(record.customScores || {}) };
        let modified = false;
        for (const k of Object.keys(newCustomScores)) {
          if (!validIds.has(k)) {
            delete newCustomScores[k];
            modified = true;
          }
        }
        const nextTkaMat = validIds.has('tka-mat') ? record.tkaMat ?? null : null;
        const nextTkaBin = validIds.has('tka-bin') ? record.tkaBin ?? null : null;
        if (nextTkaMat !== (record.tkaMat ?? null) || nextTkaBin !== (record.tkaBin ?? null)) {
          modified = true;
        }
        return modified
          ? { ...record, tkaMat: nextTkaMat, tkaBin: nextTkaBin, customScores: newCustomScores }
          : record;
      });
    }

    writeDb(state, ['sts']);
    return res.json({ ok: true, subjects: state.tkaCustomSubjects });
  });

  app.get('/api/tka/pull-sources', (_req, res) => {
    const state = readDb();
    const allPeriods = getAllKnownAcademicPeriods(state);
    const activePeriodId = state.activeAcademicYearId || '';
    const activeYearStart = parseAcademicYearStart(state.activeAcademicYear);
    const activeSem: AcademicSemester = state.activeSemester === 'Genap' ? 'Genap' : 'Ganjil';

    const periodOptions: TkaPullSourceOption[] = [];
    const seenYearSemester = new Set<string>();
    const discoveredArchiveOptions: TkaPullSourceOption[] = [];

    let nonActiveSemTotal = 0;
    let nonActiveTkaTotal = 0;
    let firstNonActivePeriodId = '';

    for (const p of allPeriods) {
      const ds = loadTkaDatasetForPeriod(state, p);
      if (!ds && p.id !== activePeriodId) continue;

      const isActive = p.id === activePeriodId;
      const pYearStart = parseAcademicYearStart(p.year);
      const isPreviousYear =
        !isActive &&
        (pYearStart < activeYearStart ||
          (pYearStart === activeYearStart && activeSem === 'Genap' && p.semester === 'Ganjil'));

      const semWithData = (ds?.semesterScores || []).filter(
        (r) => countFilledSemesterScores(r) > 0
      );
      const tkaWithData = (ds?.tkaScores || []).filter((r) => hasAnyTkaValues(r));

      if (!isActive) {
        if (!firstNonActivePeriodId) firstNonActivePeriodId = p.id;
        nonActiveSemTotal += semWithData.length;
        nonActiveTkaTotal += tkaWithData.length;
      }

      seenYearSemester.add(`${p.year}__${p.semester}`);

      const suffix = isActive
        ? 'Periode Aktif'
        : isPreviousYear
        ? 'Tahun Sebelumnya'
        : 'Periode Lain';

      periodOptions.push({
        key: `period:${p.id}`,
        periodId: p.id,
        year: p.year,
        semester: p.semester,
        label: `${p.year} · Semester ${p.semester} (${suffix})`,
        isActivePeriod: isActive,
        isPreviousYear: !isActive,
        semesterScoreCount: semWithData.length,
        tkaScoreCount: tkaWithData.length,
      });

      if (ds) {
        const groupedByYearSem = new Map<string, { year: string; sem: AcademicSemester; count: number }>();
        for (const rec of semWithData) {
          const recYear = String(rec.academicYear || '').trim() || p.year;
          const recSem = stsSemToAcademicSem(rec.semester) || p.semester;
          const pairKey = `${recYear}__${recSem}`;
          const existing = groupedByYearSem.get(pairKey);
          if (existing) {
            existing.count += 1;
          } else {
            groupedByYearSem.set(pairKey, { year: recYear, sem: recSem, count: 1 });
          }
        }

        for (const [pairKey, info] of groupedByYearSem.entries()) {
          if (seenYearSemester.has(pairKey)) continue;
          seenYearSemester.add(pairKey);
          discoveredArchiveOptions.push({
            key: `record:${p.id}__${info.year}__${info.sem}`,
            periodId: p.id,
            year: info.year,
            semester: info.sem,
            label: `${info.year} · Semester ${info.sem} (Arsip Nilai Tersimpan)`,
            isActivePeriod: false,
            isPreviousYear: true,
            semesterScoreCount: info.count,
            tkaScoreCount: 0,
          });
        }
      }
    }

    const combinedEntries = [
      ...periodOptions.filter((o) => !o.isActivePeriod),
      ...discoveredArchiveOptions.sort((a, b) => {
        const yd = parseAcademicYearStart(b.year) - parseAcademicYearStart(a.year);
        if (yd !== 0) return yd;
        return a.semester === 'Genap' ? -1 : 1;
      }),
      ...periodOptions.filter((o) => o.isActivePeriod),
    ];

    const hasPreviousEntries = combinedEntries.some((o) => !o.isActivePeriod);
    const sources: TkaPullSourceOption[] = [];
    if (hasPreviousEntries) {
      sources.push({
        key: '__PREVIOUS_ALL__',
        periodId: firstNonActivePeriodId || activePeriodId,
        year: 'Semua Tahun Sebelumnya',
        semester: 'Semua',
        label: 'Cari Semua Tahun Pelajaran Sebelumnya (Otomatis)',
        isActivePeriod: false,
        isPreviousYear: true,
        semesterScoreCount: nonActiveSemTotal + discoveredArchiveOptions.reduce((sum, d) => sum + d.semesterScoreCount, 0),
        tkaScoreCount: nonActiveTkaTotal,
      });
    }
    sources.push(...combinedEntries);

    const response: TkaPullSourcesResponse = { sources };
    return res.json(response);
  });

  app.get('/api/academic-years/:id/tka-pull-preview', (req, res) => {
    const state = readDb();
    const paramId = req.params.id;
    const sourceKey = String(req.query.sourceKey || '').trim();
    const semesterFilter = normalizeTkaSemesterFilter(req.query.sourceSemesterFilter);

    const resolved = resolveTkaSourceDatasets(state, sourceKey, paramId, semesterFilter);
    if (!resolved.ok) {
      return res.status(resolved.status).json({ error: resolved.error });
    }

    const classIdParam = String(req.query.classId || 'ALL').trim();
    const gradeLevelParam = normalizeTkaPullGradeLevel(req.query.gradeLevel);
    const classById = new Map(state.classes.map((c) => [c.id, c]));
    const matchingGradeClasses = gradeLevelParam
      ? state.classes.filter((c) => detectTkaClassGradeLevel(c) === gradeLevelParam)
      : [];
    const targetClassObj =
      classIdParam && classIdParam !== 'ALL'
        ? state.classes.find((c) => c.id === classIdParam)
        : gradeLevelParam
        ? matchingGradeClasses[0] || ({ gradeLevel: `Kelas ${gradeLevelParam}`, name: '' } as ClassRoom)
        : state.classes[0];

    const targetStudents = state.students
      .filter((s) => {
        if (s.status !== 'Aktif') return false;
        if (classIdParam && classIdParam !== 'ALL') {
          return s.classId === classIdParam;
        }
        if (gradeLevelParam) {
          return detectTkaClassGradeLevel(classById.get(s.classId)) === gradeLevelParam;
        }
        return true;
      })
      .sort((a, b) => a.name.localeCompare(b.name, 'id'));

    const classNameById = new Map(state.classes.map((c) => [c.id, c.name]));

    let detectedSourceClassObj: ClassRoom | undefined;
    let detectedSourceSem: AcademicSemester | undefined;
    let totalFilteredSemRecords = 0;
    let totalTkaRecords = 0;

    for (const ds of resolved.datasets) {
      totalFilteredSemRecords += filterDatasetSemesterRecords(ds, semesterFilter).length;
      totalTkaRecords += ds.tkaScores.length;
    }

    const activePakClassSet = new Set(
      normalizeSemesterPakClassIds(state.stsSettings?.semesterPakClassIds)
    );

    const items: TkaPullPreviewItem[] = targetStudents.map((stu) => {
      let bestSemRec: SemesterScoreRecord | undefined;
      let bestTkaRec: TkaScoreRecord | undefined;

      for (const ds of resolved.datasets) {
        const candidateIds = resolveSourceStudentIdsForTarget(stu, ds.students);
        const filteredSemList = filterDatasetSemesterRecords(ds, semesterFilter);
        if (!bestSemRec) {
          const preferredSem: StsSemester | undefined =
            semesterFilter === 'Genap'
              ? 'Semester 2 (Genap)'
              : semesterFilter === 'Ganjil'
              ? 'Semester 1 (Ganjil)'
              : ds.period.semester === 'Genap'
              ? 'Semester 2 (Genap)'
              : 'Semester 1 (Ganjil)';
          const candidateSemRec = findBestSemesterScoreRecord(
            filteredSemList,
            candidateIds,
            semesterFilter === 'ALL' && resolved.datasets.length === 1 ? preferredSem : undefined
          );
          if (candidateSemRec && countFilledSemesterScores(candidateSemRec) > 0) {
            bestSemRec = candidateSemRec;
            if (!detectedSourceSem) {
              detectedSourceSem = stsSemToAcademicSem(candidateSemRec.semester) || ds.period.semester;
            }
            if (!detectedSourceClassObj) {
              const srcStu = ds.students.find((s) => candidateIds.includes(s.id));
              if (srcStu) {
                detectedSourceClassObj = ds.classes.find((c) => c.id === srcStu.classId);
              }
            }
          }
        }
        if (!bestTkaRec) {
          const candidateTka = findBestTkaScoreRecord(ds.tkaScores, candidateIds);
          if (hasAnyTkaValues(candidateTka)) {
            bestTkaRec = candidateTka;
            if (!detectedSourceClassObj) {
              const srcStu = ds.students.find((s) => candidateIds.includes(s.id));
              if (srcStu) {
                detectedSourceClassObj = ds.classes.find((c) => c.id === srcStu.classId);
              }
            }
          }
        }
        if (bestSemRec && bestTkaRec) break;
      }

      const summary = extractTkaSubjectsFromSemesterRecord(bestSemRec?.scores);
      if (!activePakClassSet.has(stu.classId)) {
        summary.pak = null;
      }
      const hasSemesterScores = Object.values(summary).some(
        (v) => typeof v === 'number' && Number.isFinite(v)
      );
      const hasPreviousTka = hasAnyTkaValues(bestTkaRec);

      return {
        studentId: stu.id,
        nis: stu.nis,
        name: stu.name,
        classId: stu.classId,
        className: classNameById.get(stu.classId) || '-',
        hasSemesterScores,
        hasPreviousTka,
        semesterScoresSummary: summary,
      };
    });

    const suggestSem: AcademicSemester =
      semesterFilter !== 'ALL'
        ? semesterFilter
        : detectedSourceSem ||
          (resolved.displaySemester === 'Genap' ? 'Genap' : 'Ganjil');

    const response: TkaPullPreviewResponse = {
      periodId: resolved.resolvedPeriodId,
      year: resolved.displayYear,
      semester: resolved.displaySemester,
      totalSemesterRecords: totalFilteredSemRecords,
      totalTkaRecords,
      suggestedTargetSlot: suggestTkaSemesterSlot(
        detectedSourceClassObj || targetClassObj,
        suggestSem
      ),
      items,
    };
    return res.json(response);
  });

  app.post('/api/tka/pull-from-semester', (req, res) => {
    if (isStudentActor(req)) {
      return res.status(403).json({
        error: 'Akses ditolak. Portal Peserta Didik tidak memiliki izin mengubah data ini.',
      });
    }
    const state = readDb();
    const body = (req.body || {}) as Partial<TkaPullPayload>;
    const sourceKey = String(body.sourceKey || '').trim();
    const sourcePeriodId = String(body.sourcePeriodId || '').trim();
    const semesterFilter = normalizeTkaSemesterFilter(body.sourceSemesterFilter);

    if (!sourceKey && !sourcePeriodId) {
      return res.status(400).json({ error: 'Sumber tahun pelajaran wajib dipilih.' });
    }

    const resolved = resolveTkaSourceDatasets(state, sourceKey, sourcePeriodId, semesterFilter);
    if (!resolved.ok) {
      return res.status(resolved.status).json({ error: resolved.error });
    }

    const validSlots: TkaSemesterSlot[] = ['s1', 's2', 's3', 's4', 's5'];
    const targetSlot: TkaSemesterSlot = validSlots.includes(body.targetSlot as TkaSemesterSlot)
      ? (body.targetSlot as TkaSemesterSlot)
      : 's1';
    const rawScope = String(body.scope || 'class').trim();
    const gradeLevelParam = normalizeTkaPullGradeLevel(body.gradeLevel);
    const scope: 'class' | 'grade' | 'all' =
      rawScope === 'grade'
        ? 'grade'
        : rawScope === 'all'
        ? 'all'
        : 'class';
    const classId = String(body.classId || '').trim();
    if (scope === 'class' && !classId) {
      return res.status(400).json({ error: 'Kelas target wajib dipilih.' });
    }
    if (scope === 'grade' && !gradeLevelParam) {
      return res.status(400).json({ error: 'Tingkat kelas target (7, 8, atau 9) wajib dipilih.' });
    }

    const pullSemesterScores = body.pullSemesterScores !== false;
    const carryOverPreviousTka = Boolean(body.carryOverPreviousTka);
    if (!pullSemesterScores && !carryOverPreviousTka) {
      return res.status(400).json({
        error: 'Pilih minimal satu sumber data yang ingin ditarik (Raport-Semester atau riwayat TKA).',
      });
    }
    const overwrite = body.overwriteMode === 'overwrite';

    const classById = new Map(state.classes.map((c) => [c.id, c]));
    const targetStudents = state.students.filter((s) => {
      if (s.status !== 'Aktif') return false;
      if (scope === 'all') return true;
      if (scope === 'grade') {
        return detectTkaClassGradeLevel(classById.get(s.classId)) === gradeLevelParam;
      }
      return s.classId === classId;
    });
    if (targetStudents.length === 0) {
      return res.status(400).json({
        error:
          scope === 'grade'
            ? `Tidak ada siswa aktif pada kelas tingkat ${gradeLevelParam}.`
            : 'Tidak ada siswa aktif pada kelas/cakupan yang dipilih.',
      });
    }

    const activePakClassSet = new Set(
      normalizeSemesterPakClassIds(state.stsSettings?.semesterPakClassIds)
    );
    const currentList = Array.isArray(state.tkaScores) ? [...state.tkaScores] : [];
    const nowIso = new Date().toISOString();

    let updatedStudentCount = 0;
    let updatedCellCount = 0;
    let pulledSemesterStudentCount = 0;
    let carriedTkaStudentCount = 0;

    for (const stu of targetStudents) {
      const stuHasPak = activePakClassSet.has(stu.classId);
      const recId = `${stu.classId}__${stu.id}`;
      let existingIdx = currentList.findIndex((r) => r.id === recId);
      if (existingIdx === -1) {
        existingIdx = currentList.findIndex(
          (r) => r.classId === stu.classId && r.studentId === stu.id
        );
      }

      const nextSubjects = createEmptyTkaSubjectScores();
      if (existingIdx >= 0) {
        const prev = currentList[existingIdx];
        for (const subKey of TKA_SUBJECT_KEYS) {
          const prevSub = prev.subjects?.[subKey];
          nextSubjects[subKey] = {
            s1: prevSub?.s1 ?? null,
            s2: prevSub?.s2 ?? null,
            s3: prevSub?.s3 ?? null,
            s4: prevSub?.s4 ?? null,
            s5: prevSub?.s5 ?? null,
          };
        }
      }
      let nextTkaMat: number | null = existingIdx >= 0 ? currentList[existingIdx].tkaMat ?? null : null;
      let nextTkaBin: number | null = existingIdx >= 0 ? currentList[existingIdx].tkaBin ?? null : null;

      let studentTouched = false;
      let carriedForStudent = false;
      let pulledSemForStudent = false;

      if (carryOverPreviousTka) {
        for (const ds of resolved.datasets) {
          if (ds.period.id === state.activeAcademicYearId && !resolved.isPreviousScope) {
            continue;
          }
          const candidateIds = resolveSourceStudentIdsForTarget(stu, ds.students);
          const srcTka = findBestTkaScoreRecord(ds.tkaScores, candidateIds);
          if (!srcTka) continue;

          for (const subKey of TKA_SUBJECT_KEYS) {
            if (subKey === 'pak' && !stuHasPak) continue;
            const srcSub = srcTka.subjects?.[subKey];
            if (!srcSub) continue;
            for (const slot of ['s1', 's2', 's3', 's4', 's5'] as const) {
              const incomingVal = srcSub[slot];
              if (typeof incomingVal === 'number' && Number.isFinite(incomingVal)) {
                if (overwrite || nextSubjects[subKey][slot] === null) {
                  if (nextSubjects[subKey][slot] !== incomingVal) {
                    nextSubjects[subKey][slot] = incomingVal;
                    updatedCellCount += 1;
                    studentTouched = true;
                    carriedForStudent = true;
                  }
                }
              }
            }
          }
          if (typeof srcTka.tkaMat === 'number' && Number.isFinite(srcTka.tkaMat)) {
            if (overwrite || nextTkaMat === null) {
              if (nextTkaMat !== srcTka.tkaMat) {
                nextTkaMat = srcTka.tkaMat;
                updatedCellCount += 1;
                studentTouched = true;
                carriedForStudent = true;
              }
            }
          }
          if (typeof srcTka.tkaBin === 'number' && Number.isFinite(srcTka.tkaBin)) {
            if (overwrite || nextTkaBin === null) {
              if (nextTkaBin !== srcTka.tkaBin) {
                nextTkaBin = srcTka.tkaBin;
                updatedCellCount += 1;
                studentTouched = true;
                carriedForStudent = true;
              }
            }
          }
        }
      }

      if (pullSemesterScores) {
        let bestSemRec: SemesterScoreRecord | undefined;
        for (const ds of resolved.datasets) {
          const candidateIds = resolveSourceStudentIdsForTarget(stu, ds.students);
          const filteredSemList = filterDatasetSemesterRecords(ds, semesterFilter);
          const preferredSem: StsSemester | undefined =
            semesterFilter === 'Genap'
              ? 'Semester 2 (Genap)'
              : semesterFilter === 'Ganjil'
              ? 'Semester 1 (Ganjil)'
              : ds.period.semester === 'Genap'
              ? 'Semester 2 (Genap)'
              : 'Semester 1 (Ganjil)';
          const candidateSemRec = findBestSemesterScoreRecord(
            filteredSemList,
            candidateIds,
            semesterFilter === 'ALL' && resolved.datasets.length === 1 ? preferredSem : undefined
          );
          if (candidateSemRec && countFilledSemesterScores(candidateSemRec) > 0) {
            bestSemRec = candidateSemRec;
            break;
          }
        }

        if (bestSemRec) {
          const mapped = extractTkaSubjectsFromSemesterRecord(bestSemRec.scores);
          for (const subKey of TKA_SUBJECT_KEYS) {
            if (subKey === 'pak' && !stuHasPak) continue;
            const incomingVal = mapped[subKey];
            if (typeof incomingVal === 'number' && Number.isFinite(incomingVal)) {
              if (overwrite || nextSubjects[subKey][targetSlot] === null) {
                if (nextSubjects[subKey][targetSlot] !== incomingVal) {
                  nextSubjects[subKey][targetSlot] = incomingVal;
                  updatedCellCount += 1;
                  studentTouched = true;
                  pulledSemForStudent = true;
                }
              }
            }
          }
        }
      }

      if (carriedForStudent) carriedTkaStudentCount += 1;
      if (pulledSemForStudent) pulledSemesterStudentCount += 1;

      if (studentTouched) {
        updatedStudentCount += 1;
        const normalized: TkaScoreRecord = {
          id: recId,
          studentId: stu.id,
          classId: stu.classId,
          subjects: nextSubjects,
          tkaMat: nextTkaMat,
          tkaBin: nextTkaBin,
          updatedAt: nowIso,
        };
        if (existingIdx >= 0) {
          currentList[existingIdx] = normalized;
        } else {
          currentList.push(normalized);
        }
      }
    }

    state.tkaScores = currentList;
    writeDb(state, ['sts']);

    const slotLabel = targetSlot.toUpperCase();
    const semDesc =
      resolved.displaySemester === 'Semua'
        ? 'Semua Semester'
        : `Semester ${resolved.displaySemester}`;
    const parts: string[] = [];
    if (pulledSemesterStudentCount > 0) {
      parts.push(
        `nilai Raport-Semester (${resolved.displayYear} · ${semDesc}) untuk ${pulledSemesterStudentCount} siswa berhasil ditarik ke ${slotLabel}`
      );
    }
    if (carriedTkaStudentCount > 0) {
      parts.push(`riwayat nilai TKA (S1–S5) untuk ${carriedTkaStudentCount} siswa berhasil dilanjutkan`);
    }
    const message =
      parts.length > 0
        ? `${parts.join(' dan ')} (${updatedCellCount} nilai diperbarui).`
        : 'Tidak ada nilai baru yang berubah (semua kolom terisi atau belum ada nilai sesuai filter sumber).';

    const response: TkaPullResponse = {
      ok: true,
      updatedStudentCount,
      updatedCellCount,
      pulledSemesterStudentCount,
      carriedTkaStudentCount,
      message,
    };
    return res.json(response);
  });

  app.post('/api/backup/restore', (req, res) => {
    let rootBody = (req.body || {}) as Record<string, unknown>;
    if (!rootBody.state && !Array.isArray(rootBody.users)) {
      if (rootBody.payload && typeof rootBody.payload === 'object' && !Array.isArray(rootBody.payload)) {
        rootBody = rootBody.payload as Record<string, unknown>;
      } else if (rootBody.data && typeof rootBody.data === 'object' && !Array.isArray(rootBody.data)) {
        rootBody = rootBody.data as Record<string, unknown>;
      }
    }
    const rawBody = rootBody as Omit<Partial<BackupPayload>, 'state'> & { state?: unknown };
    let parsedState: unknown = rawBody?.state;
    if (typeof parsedState === 'string') {
      try {
        parsedState = JSON.parse(parsedState);
      } catch {
        parsedState = undefined;
      }
    }
    const candidateRaw = (parsedState && typeof parsedState === 'object' ? parsedState : rawBody) as Partial<SchoolState>;
    const hasClasses = Array.isArray(candidateRaw?.classes);
    const hasStudents = Array.isArray(candidateRaw?.students);
    if (
      !candidateRaw ||
      !Array.isArray(candidateRaw.users) ||
      (!hasClasses && !hasStudents)
    ) {
      return res.status(400).json({ error: 'Format file backup tidak valid atau data utama tidak lengkap.' });
    }
    const candidateState: Partial<SchoolState> = {
      ...candidateRaw,
      classes: hasClasses ? candidateRaw.classes : [],
      students: hasStudents ? candidateRaw.students : [],
    };
    const hasAdmin = candidateState.users!.some((u) => u && u.role === 'admin' && String(u.username || '').trim() !== '');
    if (!hasAdmin) {
      return res.status(400).json({ error: 'Backup ditolak: minimal harus memiliki satu akun Admin agar sistem tetap dapat diakses.' });
    }
    const { state: normalized } = normalizeSchoolState(candidateState);
    if (rawBody?.academicYearSnapshots && typeof rawBody.academicYearSnapshots === 'object' && !Array.isArray(rawBody.academicYearSnapshots)) {
      for (const [periodId, snap] of Object.entries(rawBody.academicYearSnapshots)) {
        if (snap && typeof snap === 'object' && !Array.isArray(snap) && periodId !== normalized.activeAcademicYearId) {
          writePeriodSnapshot(periodId, snap);
        }
      }
    }
    writeDb(normalized, ALL_SHARDS);
    if (Array.isArray(rawBody?.trash)) {
      writeTrash(rawBody.trash);
    }
    if (Array.isArray(rawBody?.presenceHistory)) {
      const nowMs = Date.now();
      for (const item of rawBody.presenceHistory) {
        if (!item || typeof item !== 'object') continue;
        const rec = item as Record<string, unknown>;
        const date = typeof rec.date === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(rec.date) ? rec.date : '';
        if (!date) continue;
        const portal: 'staff' | 'student' = rec.portal === 'student' ? 'student' : 'staff';
        const role = (['admin', 'guru', 'sekretaris', 'siswa'].includes(String(rec.role))
          ? rec.role
          : portal === 'student'
          ? 'siswa'
          : 'guru') as InternalPresenceHistoryRecord['role'];
        const userId = String(rec.userId || '');
        const username = String(rec.username || '');
        const name = String(rec.name || '');
        const className = String(rec.className || '');
        const accountKey =
          typeof rec.accountKey === 'string' && rec.accountKey.trim()
            ? rec.accountKey.trim()
            : buildPresenceDailyAccountKey(portal, userId, username, name, role, className);
        if (!accountKey) continue;
        const firstLoginAtMs = normalizeEpochMs(rec.firstLoginAtMs, rec.firstLoginAt, nowMs);
        const lastSeenAtMs = normalizeEpochMs(rec.lastSeenAtMs, rec.lastSeenAt, firstLoginAtMs);
        const lastAccountedAtMs = normalizeEpochMs(rec.lastAccountedAtMs, rec.lastAccountedAt, lastSeenAtMs);
        const compositeKey = `${date}::${accountKey}`;
        presenceHistoryMap.set(compositeKey, {
          date,
          accountKey,
          portal,
          userId,
          username,
          name,
          role,
          className,
          lastMenuLabel: String(rec.lastMenuLabel || ''),
          firstLoginAtMs,
          lastSeenAtMs,
          lastAccountedAtMs,
          activeSeconds: Math.max(0, Math.floor(Number(rec.activeSeconds || 0))),
          loginCount: Math.max(1, Math.floor(Number(rec.loginCount || 1))),
          lastSessionId: String(rec.lastSessionId || ''),
        });
      }
      flushPresenceHistoryToDisk(true);
    }
    return res.json({ ok: true, message: 'Seluruh data aplikasi berhasil dipulihkan dari berkas backup.' });
  });

  app.get('/api/trash', (_req, res) => {
    return res.json({ items: readTrash() });
  });

  app.post('/api/trash/:id/restore', (req, res) => {
    const trash = readTrash();
    const idx = trash.findIndex((t) => t.id === req.params.id);
    if (idx === -1) {
      return res.status(404).json({ error: 'Arsip data terhapus tidak ditemukan.' });
    }
    const target = trash[idx];
    const state = readDb();
    try {
      const { shards, restoredTitle } = restoreArchivePayload(state, target);
      writeDb(state, shards);
      const remaining = trash.filter((t) => t.id !== target.id);
      writeTrash(remaining);
      return res.json({ ok: true, restoredTitle });
    } catch (err) {
      return res.status(400).json({
        error: err instanceof Error ? err.message : 'Gagal memulihkan arsip data.',
      });
    }
  });

  app.delete('/api/trash/:id', (req, res) => {
    const trash = readTrash();
    const remaining = trash.filter((t) => t.id !== req.params.id);
    writeTrash(remaining);
    return res.json({ ok: true });
  });

  app.delete('/api/trash', (_req, res) => {
    const trash = readTrash();
    const deletedCount = trash.length;
    writeTrash([]);
    return res.json({ ok: true, deletedCount });
  });

  // Return JSON 404 for any unmatched /api routes before SPA HTML fallback
  app.use('/api', (_req, res) => {
    return res.status(404).json({ error: 'Endpoint API tidak ditemukan.' });
  });

  // Static serving for uploaded media and assets
  const appRoot = import.meta.dirname ? path.resolve(import.meta.dirname) : process.cwd();
  const distPath = path.join(appRoot, 'dist');
  const distIndexPath = path.join(distPath, 'index.html');
  app.use('/sekolahku/assets/images', express.static(MEDIA_DIR));
  app.use('/assets/images', express.static(MEDIA_DIR));
  app.use('/src/assets/images', express.static(MEDIA_DIR));
  app.use('/src/assets', express.static(path.join(appRoot, 'src', 'assets')));
  app.use('/src/assets', express.static(path.join(distPath, 'src', 'assets')));

  // Vite integration in development or static serving in production
  const isProd = process.env.NODE_ENV === 'production';

  if (!isProd) {
    const { createServer: createViteServer } = await import('vite');
    const vite = await createViteServer({
      server: { middlewareMode: true },
      appType: 'spa',
    });
    app.use(vite.middlewares);
  } else if (fs.existsSync(distIndexPath)) {
    app.use(express.static(distPath));
    app.get('*', (req, res) => {
      if (
        req.path.startsWith('/assets/') ||
        req.path.startsWith('/src/') ||
        req.path.startsWith('/data') ||
        /\.(js|mjs|css|map|png|jpe?g|webp|gif|svg|ico|woff2?)$/i.test(req.path)
      ) {
        return res.status(404).end();
      }
      return res.sendFile(distIndexPath);
    });
  } else {
    const { createServer: createViteServer } = await import('vite');
    const vite = await createViteServer({
      server: { middlewareMode: true },
      appType: 'spa',
    });
    app.use(vite.middlewares);
  }

  let serverAutoBackupRunning = false;
  setInterval(() => {
    if (serverAutoBackupRunning) return;
    try {
      const currentState = readDb();
      const cfg = normalizeAutoBackupSettings(currentState.autoBackupSettings);
      if (!cfg.enabled || !cfg.driveUrl) return;
      if (!isMatchingScheduleDayServer(cfg.scheduleDay)) return;
      const lastMs = cfg.lastBackupAt ? new Date(cfg.lastBackupAt).getTime() : 0;
      const timerMs = getTimerDurationMsServer(cfg);
      if (lastMs && Date.now() - lastMs < timerMs) return;
      serverAutoBackupRunning = true;
      void executeSendBackupToDrive(cfg.driveUrl, 'auto', cfg.driveFolderId)
        .catch(() => {})
        .finally(() => {
          serverAutoBackupRunning = false;
        });
    } catch {
      serverAutoBackupRunning = false;
    }
  }, 10 * 1000);

  app.listen(PORT, '0.0.0.0', () => {
    console.log(`RuangKelas Digital server running at http://localhost:${PORT}`);
  });
}

startServer().catch((err) => {
  console.error('Failed to start server:', err);
  process.exit(1);
});
