export type MenuKey =
  | 'dashboard'
  | 'daftar-akun-aktif'
  | 'tahun-pelajaran'
  | 'walikelas'
  | 'kelas'
  | 'siswa'
  | 'absensi-ketidakhadiran'
  | 'absensi-masuk-semua'
  | 'absensi-status-hari-ini'
  | 'absensi-kalender'
  | 'absensi-rekap'
  | 'absensi-rekap-bulanan'
  | 'absensi-rekap-tahunan'
  | 'absensi-mbolos-input'
  | 'absensi-mbolos-harian'
  | 'absensi-mbolos-bulanan'
  | 'absensi-mbolos-tahunan'
  | 'mapel'
  | 'jadwal'
  | 'jurnal'
  | 'modul-ajar'
  | 'penilaian'
  | 'penilaian-input'
  | 'penilaian-rekap'
  | 'materi'
  | 'materi-tugas'
  | 'materi-video'
  | 'materi-latihan'
  | 'curhat'
  | 'curhat-tulis'
  | 'curhat-daftar'
  | 'kedisiplinan-kategori'
  | 'kedisiplinan-catat'
  | 'kedisiplinan-harian'
  | 'kedisiplinan-bulanan'
  | 'kedisiplinan-tahunan'
  | 'kedisiplinan-pelanggaran'
  | 'kedisiplinan-tindak-lanjut'
  | 'kedisiplinan-point'
  | 'raport-sts-nilai'
  | 'raport-sts-ketidakhadiran'
  | 'raport-sts-cetak'
  | 'raport-semester-input'
  | 'raport-semester-rekap'
  | 'raport-semester-peringkat'
  | 'analisis-tka-input'
  | 'analisis-tka-tka'
  | 'analisis-tka-rekap'
  | 'analisis-tka-peringkat'
  | 'backup-restore'
  | 'users-admin';

export type UserRole = 'admin' | 'guru' | 'sekretaris' | 'siswa';

export interface UserAccount {
  id: string;
  username: string;
  password?: string;
  hasPassword?: boolean;
  name: string;
  role: UserRole;
  studentId?: string;
  classId?: string;
  lockLoginSelection?: boolean;
  allowedMenus?: MenuKey[];
}

export interface ClassRoom {
  id: string;
  name: string;
  gradeLevel: string;
  homeroomTeacher: string;
  academicYear: string;
  capacity: number;
}

export interface Student {
  id: string;
  nis: string;
  nisn?: string;
  name: string;
  classId: string;
  gender: 'L' | 'P';
  parentPhone: string;
  status: 'Aktif' | 'Pindah' | 'Lulus';
}

export type AbsenceStatus = 'Sakit' | 'Izin' | 'Alpha';

export interface AbsenceRecord {
  id: string;
  date: string; // YYYY-MM-DD
  classId: string;
  studentId: string;
  status: AbsenceStatus;
  note: string;
  createdAt: string;
}

export interface FullAttendanceRecord {
  id: string;
  date: string; // YYYY-MM-DD
  classId: string;
  totalStudents: number;
  note: string;
  recordedBy: string;
  createdAt: string;
}

export interface TruancyRecord {
  id: string;
  date: string; // YYYY-MM-DD
  classId: string;
  studentId: string;
  hourSlot: string; // Jam pelajaran saat mbolos, misal: 'Jam ke 1-2'
  subject: string; // Mata pelajaran saat mbolos (opsional)
  note: string; // Keterangan / lokasi ditemukan
  recordedBy: string; // Guru piket / guru mapel / sekretaris
  createdAt: string;
}

export interface GradeRecord {
  id: string; // `${classId}__${subject}__${studentId}`
  studentId: string;
  classId: string;
  subject: string;
  tugas: (number | null)[]; // length 7: Tugas 1..7
  ph: (number | null)[]; // length 6: PH 1..6
  sts: number | null;
  sas: number | null;
  karakter: (number | null)[]; // length 3: K1..K3 (Sikap Karakter)
  updatedAt: string;
}

export interface KatrolConfig {
  id: string; // `${classId}__${subject}`
  classId: string;
  subject: string;
  stsMin: number;
  stsMax: number;
  sasMin: number;
  sasMax: number;
  scaleBase: 'class' | 'hundred';
}

export type MaterialType =
  | 'Modul'
  | 'Ringkasan'
  | 'Video'
  | 'Tautan'
  | 'Tugas / LKPD'
  | 'Video Penjelasan'
  | 'Latihan Soal';

export interface MaterialItem {
  id: string;
  title: string;
  subject: string;
  classId: string; // 'ALL', single classId, or comma-separated classIds
  classIds?: string[]; // ['ALL'] or multiple target class IDs
  type: MaterialType;
  summary: string;
  content: string;
  resourceUrl: string;
  coverImage?: string;
  authorName: string;
  publishedAt: string;
}

export type CurhatCategory =
  | 'Akademik'
  | 'Pertemanan'
  | 'Keluarga'
  | 'Motivasi'
  | 'Lainnya';

export type CurhatMood = 'Cemas' | 'Sedih' | 'Lelah' | 'Bingung' | 'Berharap';

export type CurhatStatus = 'Menunggu' | 'Ditanggapi' | 'Selesai';

export interface CurhatEntry {
  id: string;
  studentName: string;
  isAnonymous: boolean;
  classId: string;
  category: CurhatCategory;
  mood: CurhatMood;
  message: string;
  status: CurhatStatus;
  teacherReply: string;
  repliedAt: string;
  createdAt: string;
}

export type ViolationCategory = 'Ringan' | 'Sedang' | 'Berat';

export type FollowUpStatus = 'Belum Ditindak' | 'Dalam Pembinaan' | 'Selesai';

export interface ViolationRule {
  id: string;
  code: string;
  name: string;
  category: ViolationCategory;
  points: number;
  sanctionGuide: string;
}

export interface DisciplineAttachment {
  id: string;
  name: string;
  mimeType: string;
  size: number;
  driveFileId: string;
  driveUrl: string;
  folderId: string;
  uploadedAt: string;
}

export interface DisciplineRecord {
  id: string;
  date: string; // YYYY-MM-DD
  classId: string;
  studentId: string;
  ruleId: string;
  violationName: string;
  category: ViolationCategory;
  points: number;
  description: string;
  reportedBy: string;
  followUpStatus: FollowUpStatus;
  followUpAction: string;
  followUpDate: string;
  followUpBy: string;
  followUpAttachments?: DisciplineAttachment[];
  createdAt: string;
}

export interface HomeroomTeacher {
  id: string;
  nip: string;
  name: string;
  subjectSpecialty: string;
  phone: string;
  email: string;
  classId: string;
  status: 'Aktif' | 'Nonaktif';
}

export type StsSemester = 'Semester 1 (Ganjil)' | 'Semester 2 (Genap)';

export interface StsScoreRecord {
  id: string; // `${classId}__${academicYear}__${semester}__${subject}__${studentId}`
  studentId: string;
  classId: string;
  academicYear: string;
  semester: StsSemester;
  subject: string;
  tp1: number | null;
  tp2: number | null;
  tp3: number | null;
  kkm: number;
  score: number | null;
  competencyNote: string;
  updatedAt: string;
}

export interface StsAttendanceRecord {
  id: string; // `${classId}__${academicYear}__${semester}__${studentId}`
  studentId: string;
  classId: string;
  academicYear: string;
  semester: StsSemester;
  sakit: number;
  izin: number;
  alpha: number;
  homeroomNote: string;
  updatedAt: string;
}

export type TkaSubjectKey =
  | 'matematika'
  | 'bahasa_indonesia'
  | 'bahasa_inggris'
  | 'ipa'
  | 'ips'
  | 'ppkn'
  | 'agama'
  | 'pak';

export interface TkaSubjectSemesterScores {
  s1: number | null;
  s2: number | null;
  s3: number | null;
  s4: number | null;
  s5: number | null;
}

export interface TkaCustomSubject {
  id: string;
  code: string;
  name: string;
}

export interface TkaScoreRecord {
  id: string; // `${classId}__${studentId}`
  studentId: string;
  classId: string;
  subjects: Record<TkaSubjectKey, TkaSubjectSemesterScores>;
  tkaMat: number | null;
  tkaBin: number | null;
  customScores?: Record<string, number | null>;
  updatedAt: string;
}

export interface SemesterScoreRecord {
  id: string; // `${classId}__${academicYear}__${semester}__${studentId}`
  studentId: string;
  classId: string;
  academicYear: string;
  semester: StsSemester;
  scores: Record<string, number | null>;
  updatedAt: string;
}

export type KopFontWeight = 'normal' | 'bold';
export type KopFontStyle = 'normal' | 'italic';

export interface KopLineConfig {
  text: string;
  secondaryText?: string;
  fontWeight: KopFontWeight;
  fontStyle: KopFontStyle;
  fontSize: number;
  spacingAfter?: number; // mm
}

export interface StsKopLines {
  line1: KopLineConfig;
  line2: KopLineConfig;
  line3: KopLineConfig;
  line4: KopLineConfig;
  line5: KopLineConfig;
  line6: KopLineConfig;
  line7: KopLineConfig;
  line8: KopLineConfig;
}

export interface StsKeySubjectConfig {
  order: number;
  label: string;
  sourceSubject?: string;
  enabled: boolean;
}

export interface StsPrintPageSettings {
  marginTop: number; // mm
  marginBottom: number; // mm
  marginLeft: number; // mm
  marginRight: number; // mm
  kopToTitleGap: number; // mm
  identityFontSize: number; // pt
  tableFontSize: number; // pt
  identityLeftWidth: number; // %
  identityRowGap: number; // mm
  identityToTableGap: number; // mm
  tableToAbsenceGap: number; // mm
  signatureTopGap: number; // mm
  signatureSpace: number; // mm
  principalTopGap: number; // mm
}

export interface StsReportSettings {
  schoolName: string;
  schoolAddress: string;
  city: string;
  reportDate: string;
  principalName: string;
  principalNip: string;
  logoLeft?: string;
  logoRight?: string;
  kopLines?: StsKopLines;
  keySubjects?: StsKeySubjectConfig[];
  semesterSubjectOrder?: string[];
  semesterPakClassIds?: string[];
  showKkm?: boolean;
  showDescription?: boolean;
  printPage?: StsPrintPageSettings;
}

export interface LoginAppearanceSettings {
  schoolName: string;
  schoolTagline: string;
  logoUrl: string;
  websiteLogoUrl?: string; // Logo website (header sidebar & favicon tab browser)
  backgroundUrl: string;
  backgroundOpacity: number; // Persentase transparansi 1-100%
  appBackgroundUrl?: string;
  appBackgroundOpacity?: number; // Persentase transparansi background semua tampilan 1-100%
  appName?: string; // Nama aplikasi / header start menu
}

export interface MediaLibraryItem {
  filename: string;
  url: string;
  sizeBytes: number;
  updatedAt: string;
  usedBy: string[];
  isInUse: boolean;
  fileId?: string;
  driveUrl?: string;
  source?: 'drive' | 'local';
}

export type SubjectGroup =
  | 'Umum'
  | 'MIPA & Teknologi'
  | 'Bahasa & Sastra'
  | 'Keterampilan & Muatan Lokal';

export interface SubjectItem {
  id: string;
  code: string;
  name: string;
  group?: SubjectGroup;
  kkm: number;
  hoursPerWeek: number;
  teacherName: string;
  status: 'Aktif' | 'Nonaktif';
}

export interface ScheduleItem {
  id: string;
  classId: string;
  day: 'Senin' | 'Selasa' | 'Rabu' | 'Kamis' | 'Jumat' | 'Sabtu';
  timeSlot: string; // e.g. '07:00 - 08:30'
  subject: string;
  teacherName: string;
  room: string;
  note?: string;
}

export interface TeachingJournalItem {
  id: string;
  date: string; // YYYY-MM-DD
  classId: string;
  subject: string;
  teacherName: string;
  hourNumber: string; // e.g. 'Jam Ke 1-2'
  topic: string; // Materi / pokok bahasan
  attendanceSummary: string; // e.g. 'Hadir: 30, Sakit: 0, Izin: 0, Alpha: 0'
  notes: string; // Catatan kegiatan / hambatan
  createdAt: string;
}

export interface TeachingModuleItem {
  id: string; // subject name or uuid
  subject: string;
  fileUrl: string;
  updatedAt: string;
}

export interface CalendarHoliday {
  date: string; // YYYY-MM-DD
  name: string;
  category: 'Libur Nasional' | 'Cuti Bersama';
  source: string;
}

export interface HolidayApiResponse {
  year: number;
  source: string;
  fetchedAt: string;
  holidays: CalendarHoliday[];
}

export type AutoBackupConnectionStatus = 'connected' | 'disconnected';

export type AutoBackupDayKey =
  | 'everyday'
  | 'senin'
  | 'selasa'
  | 'rabu'
  | 'kamis'
  | 'jumat'
  | 'sabtu'
  | 'minggu';

export interface AutoBackupSettings {
  enabled: boolean;
  scheduleDay: AutoBackupDayKey;
  timerHours: number;
  timerMinutes: number;
  timerSeconds: number;
  autoDownloadFile: boolean;
  driveUrl: string;
  driveFolderId?: string;
  connectionStatus: AutoBackupConnectionStatus;
  lastStatusMessage: string;
  lastCheckedAt: string | null;
  lastBackupAt: string | null;
  lastBackupFileName: string;
  evidenceDriveUrl?: string;
  evidenceDriveFolderId?: string;
  evidenceConnectionStatus?: AutoBackupConnectionStatus;
  evidenceLastStatusMessage?: string;
  evidenceLastCheckedAt?: string | null;
}

export type AcademicSemester = 'Ganjil' | 'Genap';

export type AcademicYearInitMode = 'copy-master' | 'copy-all' | 'empty';

export interface AcademicYearStats {
  classes: number;
  students: number;
  homeroomTeachers: number;
  absences: number;
  grades: number;
  disciplineRecords: number;
  journals: number;
  materials: number;
}

export interface AcademicYearPeriod {
  id: string;
  year: string;
  semester: AcademicSemester;
  isActive: boolean;
  description?: string;
  createdAt: string;
  updatedAt: string;
  stats?: AcademicYearStats;
}

export type PromoteClassAction = 'promote' | 'keep' | 'delete';

export interface PromoteClassMappingItem {
  sourceClassId: string;
  action: PromoteClassAction;
  targetGradeLevel: string;
  targetClassName: string;
}

export interface PromotePullPayload {
  sourcePeriodId: string;
  mergeMode: 'replace' | 'merge';
  mappings: PromoteClassMappingItem[];
}

export interface PromotePullResponse {
  ok: boolean;
  promotedClassCount: number;
  deletedClassCount: number;
  promotedStudentCount: number;
  removedStudentCount: number;
  message: string;
}

export interface AcademicYearMasterPreview {
  periodId: string;
  year: string;
  semester: AcademicSemester;
  classes: ClassRoom[];
  students: Student[];
}

export type TkaSemesterSlot = keyof TkaSubjectSemesterScores;

export type TkaSourceSemesterFilter = 'ALL' | AcademicSemester;

export interface TkaPullSourceOption {
  key: string;
  periodId: string;
  year: string;
  semester: AcademicSemester | 'Semua';
  label: string;
  isActivePeriod: boolean;
  isPreviousYear: boolean;
  semesterScoreCount: number;
  tkaScoreCount: number;
}

export interface TkaPullSourcesResponse {
  sources: TkaPullSourceOption[];
}

export interface TkaPullPreviewItem {
  studentId: string;
  nis: string;
  name: string;
  classId: string;
  className: string;
  hasSemesterScores: boolean;
  hasPreviousTka: boolean;
  semesterScoresSummary: Record<TkaSubjectKey, number | null>;
}

export interface TkaPullPreviewResponse {
  periodId: string;
  year: string;
  semester: AcademicSemester | 'Semua';
  totalSemesterRecords: number;
  totalTkaRecords: number;
  suggestedTargetSlot: TkaSemesterSlot;
  items: TkaPullPreviewItem[];
}

export type TkaPullScope = 'class' | 'grade' | 'all';

export interface TkaPullPayload {
  sourcePeriodId: string;
  sourceKey?: string;
  sourceSemesterFilter?: TkaSourceSemesterFilter;
  targetSlot: TkaSemesterSlot;
  scope: TkaPullScope;
  classId?: string;
  gradeLevel?: '7' | '8' | '9';
  pullSemesterScores: boolean;
  carryOverPreviousTka: boolean;
  overwriteMode: 'fill-empty' | 'overwrite';
}

export interface TkaPullResponse {
  ok: boolean;
  updatedStudentCount: number;
  updatedCellCount: number;
  pulledSemesterStudentCount: number;
  carriedTkaStudentCount: number;
  message: string;
}

export interface SchoolState {
  users: UserAccount[];
  homeroomTeachers: HomeroomTeacher[];
  classes: ClassRoom[];
  students: Student[];
  absences: AbsenceRecord[];
  fullAttendance: FullAttendanceRecord[];
  truancies?: TruancyRecord[];
  grades: GradeRecord[];
  katrolConfigs: KatrolConfig[];
  materials: MaterialItem[];
  curhat: CurhatEntry[];
  violationRules: ViolationRule[];
  disciplineRecords: DisciplineRecord[];
  stsScores: StsScoreRecord[];
  stsAttendance: StsAttendanceRecord[];
  semesterScores?: SemesterScoreRecord[];
  tkaScores?: TkaScoreRecord[];
  tkaCustomSubjects?: TkaCustomSubject[];
  stsSettings: StsReportSettings;
  loginSettings?: LoginAppearanceSettings;
  autoBackupSettings?: AutoBackupSettings;
  subjectItems: SubjectItem[];
  schedules: ScheduleItem[];
  journals: TeachingJournalItem[];
  teachingModules: TeachingModuleItem[];
  subjects: string[];
  academicYears?: AcademicYearPeriod[];
  activeAcademicYearId?: string;
  activeAcademicYear?: string;
  activeSemester?: AcademicSemester;
}

export type TrashEntityType =
  | 'homeroom_teacher'
  | 'homeroom_teachers_bulk'
  | 'class'
  | 'classes_bulk'
  | 'student'
  | 'students_bulk'
  | 'user'
  | 'absence'
  | 'absences_bulk'
  | 'full_attendance'
  | 'full_attendance_bulk'
  | 'truancy'
  | 'truancies_bulk'
  | 'material'
  | 'curhat'
  | 'violation_rule'
  | 'violation_rules_bulk'
  | 'discipline_record'
  | 'discipline_records_bulk'
  | 'subject'
  | 'schedule'
  | 'schedules_bulk'
  | 'journal'
  | 'teaching_module'
  | 'tka_scores_bulk'
  | 'semester_scores_bulk'
  | 'sts_scores_bulk';

export interface DeletedArchiveItem {
  id: string;
  entityType: TrashEntityType;
  categoryLabel: string;
  title: string;
  detail: string;
  itemCount: number;
  deletedBy: string;
  deletedAt: string;
  payload: Record<string, unknown>;
}

export interface BackupPayload {
  format: 'sksd-backup-v1';
  appName?: string;
  exportedAt: string;
  state: SchoolState;
  trash?: DeletedArchiveItem[];
  academicYearSnapshots?: Record<string, SchoolState>;
  presenceHistory?: Array<Record<string, unknown>>;
}

export interface WeatherApiResponse {
  locationName: string;
  region?: string;
  temperature: number;
  humidity: number;
  windSpeed: number;
  weatherCode: number;
  conditionLabel: string;
  isDay: boolean;
  timezone: string;
  updatedAt: string;
  source: string;
}

export interface OnlinePresenceEntry {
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

export interface OnlinePresenceResponse {
  updatedAt: string;
  ttlSeconds: number;
  siteUrl?: string;
  clientIp?: string;
  syncedRemote?: boolean;
  staff: OnlinePresenceEntry[];
  student: OnlinePresenceEntry[];
  totalOnline: number;
}

export interface DailyPresenceHistoryEntry {
  date: string;
  accountKey: string;
  portal: 'staff' | 'student';
  userId?: string;
  username?: string;
  name: string;
  role: 'admin' | 'guru' | 'sekretaris' | 'siswa';
  className?: string;
  lastMenuLabel?: string;
  firstLoginAt: string;
  lastSeenAt: string;
  activeSeconds: number;
  loginCount: number;
  isOnline: boolean;
}

export interface DailyPresenceHistoryResponse {
  date: string;
  today: string;
  updatedAt: string;
  availableDates: string[];
  summary: {
    totalAccounts: number;
    currentlyOnline: number;
    staffCount: number;
    studentCount: number;
    totalActiveSeconds: number;
  };
  entries: DailyPresenceHistoryEntry[];
}

