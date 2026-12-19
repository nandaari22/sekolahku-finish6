import type {
  AbsenceRecord,
  AbsenceStatus,
  AcademicSemester,
  AcademicYearInitMode,
  AcademicYearMasterPreview,
  AcademicYearPeriod,
  AutoBackupSettings,
  BackupPayload,
  ClassRoom,
  PromotePullPayload,
  PromotePullResponse,
  CurhatCategory,
  CurhatEntry,
  CurhatMood,
  CurhatStatus,
  DailyPresenceHistoryResponse,
  DeletedArchiveItem,
  DisciplineAttachment,
  DisciplineRecord,
  FollowUpStatus,
  FullAttendanceRecord,
  GradeRecord,
  HolidayApiResponse,
  HomeroomTeacher,
  KatrolConfig,
  LoginAppearanceSettings,
  MaterialItem,
  MaterialType,
  MediaLibraryItem,
  OnlinePresenceResponse,
  SchoolState,
  SemesterScoreRecord,
  Student,
  StsAttendanceRecord,
  StsReportSettings,
  StsScoreRecord,
  SubjectItem,
  TkaPullPayload,
  TkaPullPreviewResponse,
  TkaPullResponse,
  TkaPullSourcesResponse,
  TkaScoreRecord,
  TkaSourceSemesterFilter,
  TruancyRecord,
  UserAccount,
  ViolationCategory,
  ViolationRule,
  WeatherApiResponse,
} from './types.ts';

function getCurrentActorHeader(): Record<string, string> {
  try {
    const raw = localStorage.getItem('ruangkelas_user');
    if (!raw) return {};
    const parsed = JSON.parse(raw) as {
      name?: string;
      username?: string;
      role?: string;
      classId?: string;
      studentId?: string;
    };
    const actor = String(parsed?.name || parsed?.username || '').trim();
    const role = String(parsed?.role || '').trim();
    const classId = String(parsed?.classId || '').trim();
    const studentId = String(parsed?.studentId || '').trim();
    const headers: Record<string, string> = {};
    if (actor) headers['X-Actor-Name'] = actor;
    if (role) headers['X-Actor-Role'] = role;
    if (classId) headers['X-Actor-Class-Id'] = classId;
    if (studentId) headers['X-Actor-Student-Id'] = studentId;
    return headers;
  } catch {
    return {};
  }
}

async function request<T>(url: string, options?: RequestInit): Promise<T> {
  const res = await fetch(url, {
    cache: 'no-store',
    ...options,
    headers: {
      'Content-Type': 'application/json',
      ...getCurrentActorHeader(),
      ...(options?.headers || {}),
    },
  });
  const contentType = res.headers.get('content-type') || '';
  const text = await res.text();
  let data: any = {};
  if (text) {
    try {
      data = JSON.parse(text);
    } catch {
      if (!contentType.includes('application/json')) {
        throw new Error(`Respons server tidak valid (${res.status})`);
      }
      data = {};
    }
  }
  if (!res.ok) {
    throw new Error(data.error || `Permintaan gagal (${res.status})`);
  }
  return data as T;
}

export const api = {
  getLoginState: () =>
    request<{
      classes: ClassRoom[];
      students: Student[];
      users: UserAccount[];
      loginSettings: LoginAppearanceSettings;
      schoolCity?: string;
    }>(`/api/state?scope=login&_t=${Date.now()}`),
  getState: () => request<SchoolState>(`/api/state?_t=${Date.now()}`),
  getHolidays: (year: number, forceRefresh = false) =>
    request<HolidayApiResponse>(
      `/api/holidays?year=${encodeURIComponent(String(year))}${forceRefresh ? '&refresh=1' : ''}`
    ),
  getWeather: (params?: { lat?: number; lon?: number; city?: string }) => {
    const qs = new URLSearchParams();
    if (params?.lat !== undefined && params?.lon !== undefined) {
      qs.set('lat', String(params.lat));
      qs.set('lon', String(params.lon));
    } else if (params?.city) {
      qs.set('city', params.city);
    }
    const queryStr = qs.toString();
    return request<WeatherApiResponse>(`/api/weather${queryStr ? `?${queryStr}` : ''}`);
  },
  getPresence: async (): Promise<OnlinePresenceResponse> => {
    const bust = Date.now();
    try {
      const res = await fetch(`/api/presence?_t=${bust}`, { cache: 'no-store' });
      if (res.ok) {
        return (await res.json()) as OnlinePresenceResponse;
      }
    } catch {
      // fallback langsung ke server kanonik jika server lokal tidak tersedia
    }
    const directEndpoints = [
      `https://sekolah.ayobelajarmandiri.my.id/api.php?action=presence_list&_t=${bust}`,
      `https://sekolah.ayobelajarmandiri.my.id/sekolahku/api.php?action=presence_list&_t=${bust}`,
    ];
    for (const url of directEndpoints) {
      try {
        const res = await fetch(url, { cache: 'no-store' });
        if (res.ok) {
          return (await res.json()) as OnlinePresenceResponse;
        }
      } catch {
        // lanjut endpoint berikutnya
      }
    }
    throw new Error('Gagal memuat status online portal.');
  },
  getPresenceHistory: async (date?: string): Promise<DailyPresenceHistoryResponse> => {
    const bust = Date.now();
    const qs = new URLSearchParams();
    if (date && /^\d{4}-\d{2}-\d{2}$/.test(date)) {
      qs.set('date', date);
    }
    qs.set('_t', String(bust));
    const queryStr = qs.toString();
    try {
      const res = await fetch(`/api/presence/history?${queryStr}`, { cache: 'no-store' });
      if (res.ok) {
        return (await res.json()) as DailyPresenceHistoryResponse;
      }
    } catch {
      // fallback langsung ke server kanonik jika server lokal tidak tersedia
    }
    const directEndpoints = [
      `https://sekolah.ayobelajarmandiri.my.id/api.php?action=presence_history&${queryStr}`,
      `https://sekolah.ayobelajarmandiri.my.id/sekolahku/api.php?action=presence_history&${queryStr}`,
    ];
    for (const url of directEndpoints) {
      try {
        const res = await fetch(url, { cache: 'no-store' });
        if (res.ok) {
          return (await res.json()) as DailyPresenceHistoryResponse;
        }
      } catch {
        // lanjut endpoint berikutnya
      }
    }
    throw new Error('Gagal memuat riwayat login harian.');
  },
  deletePresenceHistory: async (params: {
    date: string;
    accountKey?: string;
  }): Promise<{ ok: boolean; deletedCount: number; history?: DailyPresenceHistoryResponse }> => {
    try {
      const res = await fetch('/api/presence/history/delete', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          date: params.date,
          accountKey: params.accountKey || '',
        }),
      });
      if (res.ok) {
        return (await res.json()) as {
          ok: boolean;
          deletedCount: number;
          history?: DailyPresenceHistoryResponse;
        };
      }
      const errBody = (await res.json().catch(() => null)) as { error?: string } | null;
      if (res.status >= 400 && res.status < 500 && errBody?.error) {
        throw new Error(errBody.error);
      }
    } catch (err) {
      if (err instanceof Error && !err.message.includes('fetch')) {
        // lanjut fallback hanya jika network error / server lokal tidak tersedia
      }
    }
    const directEndpoints = [
      'https://sekolah.ayobelajarmandiri.my.id/api.php?action=presence_history_delete',
      'https://sekolah.ayobelajarmandiri.my.id/sekolahku/api.php?action=presence_history_delete',
    ];
    for (const url of directEndpoints) {
      try {
        const res = await fetch(url, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            date: params.date,
            accountKey: params.accountKey || '',
          }),
        });
        if (res.ok) {
          return (await res.json()) as {
            ok: boolean;
            deletedCount: number;
            history?: DailyPresenceHistoryResponse;
          };
        }
      } catch {
        // lanjut endpoint berikutnya
      }
    }
    throw new Error('Gagal menghapus riwayat login harian.');
  },
  sendPresenceHeartbeat: (payload: {
    sessionId: string;
    user: {
      id: string;
      username?: string;
      name: string;
      role: UserAccount['role'];
      classId?: string;
      studentId?: string;
    };
    activeMenuLabel?: string;
  }) =>
    request<{ ok: boolean }>('/api/presence/heartbeat', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),
  leavePresence: (sessionId: string) =>
    request<{ ok: boolean }>('/api/presence/leave', {
      method: 'POST',
      body: JSON.stringify({ sessionId }),
    }),

  login: (payload: { username: string; password: string }) =>
    request<{ ok: boolean; user: UserAccount }>('/api/auth/login', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),
  getUsers: () => request<UserAccount[]>('/api/users'),
  createUser: (payload: Omit<UserAccount, 'id'>) =>
    request<UserAccount>('/api/users', { method: 'POST', body: JSON.stringify(payload) }),
  updateUser: (
    id: string,
    payload: Omit<Partial<UserAccount>, 'classId' | 'studentId' | 'allowedMenus'> & {
      classId?: string | null;
      studentId?: string | null;
      allowedMenus?: UserAccount['allowedMenus'] | null;
    }
  ) => request<UserAccount>(`/api/users/${id}`, { method: 'PUT', body: JSON.stringify(payload) }),
  deleteUser: (id: string) =>
    request<{ ok: boolean }>(`/api/users/${id}`, { method: 'DELETE' }),

  createHomeroomTeacher: (payload: Omit<HomeroomTeacher, 'id'>) =>
    request<HomeroomTeacher>('/api/homeroom-teachers', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),
  updateHomeroomTeacher: (id: string, payload: Partial<HomeroomTeacher>) =>
    request<HomeroomTeacher>(`/api/homeroom-teachers/${id}`, {
      method: 'PUT',
      body: JSON.stringify(payload),
    }),
  deleteHomeroomTeacher: (id: string) =>
    request<{ ok: boolean }>(`/api/homeroom-teachers/${id}`, { method: 'DELETE' }),
  deleteAllHomeroomTeachers: () =>
    request<{ ok: boolean; deletedCount: number }>('/api/homeroom-teachers', { method: 'DELETE' }),
  importHomeroomTeachersBulk: (records: Array<Omit<HomeroomTeacher, 'id'>>) =>
    request<{ ok: boolean; createdCount: number; updatedCount: number; total: number }>(
      '/api/homeroom-teachers/bulk',
      { method: 'POST', body: JSON.stringify({ records }) }
    ),

  createClass: (payload: Omit<ClassRoom, 'id'>) =>
    request<ClassRoom>('/api/classes', { method: 'POST', body: JSON.stringify(payload) }),
  updateClass: (id: string, payload: Partial<ClassRoom>) =>
    request<ClassRoom>(`/api/classes/${id}`, { method: 'PUT', body: JSON.stringify(payload) }),
  deleteClass: (id: string) =>
    request<{ ok: boolean }>(`/api/classes/${id}`, { method: 'DELETE' }),
  deleteAllClasses: () =>
    request<{ ok: boolean; deletedCount: number }>('/api/classes', { method: 'DELETE' }),
  importClassesBulk: (records: Array<Omit<ClassRoom, 'id'>>) =>
    request<{ ok: boolean; createdCount: number; updatedCount: number; total: number }>(
      '/api/classes/bulk',
      { method: 'POST', body: JSON.stringify({ records }) }
    ),

  createStudent: (payload: Omit<Student, 'id'>) =>
    request<Student>('/api/students', { method: 'POST', body: JSON.stringify(payload) }),
  updateStudent: (id: string, payload: Partial<Student>) =>
    request<Student>(`/api/students/${id}`, { method: 'PUT', body: JSON.stringify(payload) }),
  deleteStudent: (id: string) =>
    request<{ ok: boolean }>(`/api/students/${id}`, { method: 'DELETE' }),
  deleteAllStudents: () =>
    request<{ ok: boolean; deletedCount: number }>('/api/students', { method: 'DELETE' }),
  importStudentsBulk: (records: Array<Omit<Student, 'id'>>) =>
    request<{ ok: boolean; createdCount: number; updatedCount: number; total: number }>(
      '/api/students/bulk',
      { method: 'POST', body: JSON.stringify({ records }) }
    ),

  createAbsence: (payload: {
    date: string;
    classId: string;
    studentId: string;
    status: AbsenceStatus;
    note: string;
    replaceId?: string;
  }) => request<AbsenceRecord>('/api/absences', { method: 'POST', body: JSON.stringify(payload) }),
  deleteAbsence: (id: string) =>
    request<{ ok: boolean }>(`/api/absences/${id}`, { method: 'DELETE' }),
  deleteAllAbsences: () =>
    request<{ ok: boolean; deletedCount: number }>('/api/absences', { method: 'DELETE' }),

  createFullAttendance: (payload: {
    date: string;
    classId: string;
    note: string;
    recordedBy?: string;
    replaceId?: string;
  }) =>
    request<FullAttendanceRecord>('/api/full-attendance', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),
  deleteFullAttendance: (id: string) =>
    request<{ ok: boolean }>(`/api/full-attendance/${id}`, { method: 'DELETE' }),
  deleteAllFullAttendance: () =>
    request<{ ok: boolean; deletedCount: number }>('/api/full-attendance', { method: 'DELETE' }),

  createTruancy: (payload: {
    date: string;
    classId: string;
    studentId: string;
    hourSlot: string;
    subject?: string;
    note?: string;
    recordedBy?: string;
    replaceId?: string;
  }) => request<TruancyRecord>('/api/truancies', { method: 'POST', body: JSON.stringify(payload) }),
  deleteTruancy: (id: string) =>
    request<{ ok: boolean }>(`/api/truancies/${id}`, { method: 'DELETE' }),
  deleteAllTruancies: () =>
    request<{ ok: boolean; deletedCount: number }>('/api/truancies', { method: 'DELETE' }),

  saveGradesBulk: (records: GradeRecord[]) =>
    request<{ ok: boolean; count: number }>('/api/grades/bulk', {
      method: 'PUT',
      body: JSON.stringify({ records }),
    }),
  saveKatrolConfig: (config: KatrolConfig) =>
    request<KatrolConfig>('/api/katrol', { method: 'PUT', body: JSON.stringify(config) }),

  createMaterial: (payload: {
    title: string;
    subject: string;
    classId: string;
    classIds?: string[];
    type: MaterialType;
    summary: string;
    content: string;
    resourceUrl: string;
    authorName: string;
    coverImage?: string;
  }) => request<MaterialItem>('/api/materials', { method: 'POST', body: JSON.stringify(payload) }),
  updateMaterial: (
    id: string,
    payload: {
      title: string;
      subject: string;
      classId: string;
      classIds?: string[];
      type: MaterialType;
      summary: string;
      content: string;
      resourceUrl: string;
      authorName?: string;
      coverImage?: string;
    }
  ) =>
    request<MaterialItem>(`/api/materials/${encodeURIComponent(id)}`, {
      method: 'PUT',
      body: JSON.stringify(payload),
    }),
  deleteMaterial: (id: string) =>
    request<{ ok: boolean }>(`/api/materials/${id}`, { method: 'DELETE' }),

  createCurhat: (payload: {
    studentName: string;
    isAnonymous: boolean;
    classId: string;
    category: CurhatCategory;
    mood: CurhatMood;
    message: string;
  }) => request<CurhatEntry>('/api/curhat', { method: 'POST', body: JSON.stringify(payload) }),
  replyCurhat: (id: string, payload: { teacherReply: string; status: CurhatStatus }) =>
    request<CurhatEntry>(`/api/curhat/${id}/reply`, {
      method: 'PUT',
      body: JSON.stringify(payload),
    }),
  deleteCurhat: (id: string) =>
    request<{ ok: boolean }>(`/api/curhat/${id}`, { method: 'DELETE' }),

  createViolationRule: (payload: {
    code: string;
    name: string;
    category: ViolationCategory;
    points: number;
    sanctionGuide: string;
  }) =>
    request<ViolationRule>('/api/discipline/rules', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),
  updateViolationRule: (id: string, payload: Partial<ViolationRule>) =>
    request<ViolationRule>(`/api/discipline/rules/${id}`, {
      method: 'PUT',
      body: JSON.stringify(payload),
    }),
  deleteViolationRule: (id: string) =>
    request<{ ok: boolean }>(`/api/discipline/rules/${id}`, { method: 'DELETE' }),
  deleteAllViolationRules: () =>
    request<{ ok: boolean; deletedCount: number }>('/api/discipline/rules', { method: 'DELETE' }),
  importViolationRulesBulk: (records: Array<Omit<ViolationRule, 'id'>>) =>
    request<{ ok: boolean; createdCount: number; updatedCount: number; total: number }>(
      '/api/discipline/rules/bulk',
      { method: 'POST', body: JSON.stringify({ records }) }
    ),

  createDisciplineRecord: (payload: {
    date: string;
    classId: string;
    studentId: string;
    ruleId?: string;
    ruleIds?: string[];
    violationName?: string;
    category?: ViolationCategory;
    points?: number;
    description: string;
    reportedBy: string;
    followUpStatus?: FollowUpStatus;
    followUpAction?: string;
  }) =>
    request<
      {
        ok?: boolean;
        count?: number;
        totalPoints?: number;
        records?: DisciplineRecord[];
      } & Partial<DisciplineRecord>
    >('/api/discipline/records', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),
  updateDisciplineFollowUp: (
    id: string,
    payload: {
      followUpStatus: FollowUpStatus;
      followUpAction: string;
      followUpDate?: string;
      followUpBy?: string;
      followUpAttachments?: DisciplineAttachment[];
    }
  ) =>
    request<DisciplineRecord>(`/api/discipline/records/${id}/followup`, {
      method: 'PUT',
      body: JSON.stringify(payload),
    }),
  deleteDisciplineRecord: (id: string) =>
    request<{ ok: boolean }>(`/api/discipline/records/${id}`, { method: 'DELETE' }),
  deleteAllDisciplineRecords: () =>
    request<{ ok: boolean; deletedCount: number }>('/api/discipline/records', { method: 'DELETE' }),

  saveStsScoresBulk: (records: StsScoreRecord[]) =>
    request<{ ok: boolean; count: number }>('/api/raport-sts/scores/bulk', {
      method: 'PUT',
      body: JSON.stringify({ records }),
    }),
  deleteStsScoresBulk: (params: {
    scope: 'subject' | 'class' | 'all';
    classId?: string;
    academicYear?: string;
    semester?: string;
    subject?: string;
  }) =>
    request<{ ok: boolean; deletedCount: number }>('/api/raport-sts/scores/delete-bulk', {
      method: 'POST',
      body: JSON.stringify(params),
    }),
  saveStsAttendanceBulk: (records: StsAttendanceRecord[]) =>
    request<{ ok: boolean; count: number }>('/api/raport-sts/attendance/bulk', {
      method: 'PUT',
      body: JSON.stringify({ records }),
    }),
  saveStsSettings: (settings: StsReportSettings) =>
    request<StsReportSettings>('/api/raport-sts/settings', {
      method: 'PUT',
      body: JSON.stringify(settings),
    }),
  saveLoginSettings: (settings: Partial<LoginAppearanceSettings>) =>
    request<LoginAppearanceSettings>('/api/login-settings', {
      method: 'PUT',
      body: JSON.stringify(settings),
    }),
  getMediaLibrary: () =>
    request<{
      folder: string;
      driveFolderId?: string;
      driveConfigured?: boolean;
      needsScriptUpdate?: boolean;
      message?: string;
      items: MediaLibraryItem[];
    }>('/api/media-library'),
  uploadMediaImage: (payload: {
    filename?: string;
    dataUrl: string;
    category?: 'logo' | 'background' | 'umum';
  }) =>
    request<{ ok: boolean; item: MediaLibraryItem }>('/api/media-library', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),
  deleteMediaImage: (fileIdOrName: string) =>
    request<{ ok: boolean; deletedFilename: string }>(
      `/api/media-library/${encodeURIComponent(fileIdOrName)}`,
      { method: 'DELETE' }
    ),

  createSubject: (payload: Omit<SubjectItem, 'id'>) =>
    request<SubjectItem>('/api/subjects', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),
  updateSubject: (id: string, payload: Partial<SubjectItem>) =>
    request<SubjectItem>(`/api/subjects/${id}`, {
      method: 'PUT',
      body: JSON.stringify(payload),
    }),
  deleteSubject: (id: string) =>
    request<{ ok: boolean }>(`/api/subjects/${id}`, { method: 'DELETE' }),

  createSchedule: (payload: {
    classId: string;
    day: 'Senin' | 'Selasa' | 'Rabu' | 'Kamis' | 'Jumat' | 'Sabtu';
    timeSlot: string;
    subject: string;
    teacherName: string;
    room: string;
  }) => request<import('./types.ts').ScheduleItem>('/api/schedules', { method: 'POST', body: JSON.stringify(payload) }),
  updateSchedule: (id: string, payload: Partial<import('./types.ts').ScheduleItem>) =>
    request<import('./types.ts').ScheduleItem>(`/api/schedules/${id}`, { method: 'PUT', body: JSON.stringify(payload) }),
  deleteSchedule: (id: string) =>
    request<{ ok: boolean }>(`/api/schedules/${id}`, { method: 'DELETE' }),
  deleteAllSchedules: () =>
    request<{ ok: boolean; deletedCount: number }>('/api/schedules', { method: 'DELETE' }),

  createTeachingJournal: (payload: {
    date: string;
    classId: string;
    subject: string;
    teacherName: string;
    hourNumber: string;
    topic: string;
    attendanceSummary: string;
    notes: string;
  }) => request<import('./types.ts').TeachingJournalItem>('/api/teaching-journals', { method: 'POST', body: JSON.stringify(payload) }),
  updateTeachingJournal: (id: string, payload: Partial<import('./types.ts').TeachingJournalItem>) =>
    request<import('./types.ts').TeachingJournalItem>(`/api/teaching-journals/${id}`, { method: 'PUT', body: JSON.stringify(payload) }),
  deleteTeachingJournal: (id: string) =>
    request<{ ok: boolean }>(`/api/teaching-journals/${id}`, { method: 'DELETE' }),

  saveTeachingModuleUrl: (payload: { subject: string; fileUrl: string }) =>
    request<import('./types.ts').TeachingModuleItem>('/api/teaching-modules', { method: 'PUT', body: JSON.stringify(payload) }),
  deleteTeachingModule: (id: string) =>
    request<{ ok: boolean }>(`/api/teaching-modules/${id}`, { method: 'DELETE' }),

  saveTkaScoresBulk: (records: TkaScoreRecord[]) =>
    request<{ ok: boolean; count: number }>('/api/tka/scores/bulk', {
      method: 'PUT',
      body: JSON.stringify({ records }),
    }),
  deleteAllTkaScores: (classId?: string) =>
    request<{ ok: boolean; deletedCount: number }>('/api/tka/scores/delete-all', {
      method: 'POST',
      body: JSON.stringify({ classId: classId || '' }),
    }),
  saveTkaSubjects: (subjects: import('./types.ts').TkaCustomSubject[]) =>
    request<{ ok: boolean; subjects: import('./types.ts').TkaCustomSubject[] }>('/api/tka/subjects', {
      method: 'PUT',
      body: JSON.stringify({ subjects }),
    }),
  saveSemesterScoresBulk: (records: SemesterScoreRecord[]) =>
    request<{ ok: boolean; count: number }>('/api/raport-semester/scores/bulk', {
      method: 'PUT',
      body: JSON.stringify({ records }),
    }),
  deleteAllSemesterScores: (payload?: {
    classId?: string;
    academicYear?: string;
    semester?: string;
  }) =>
    request<{ ok: boolean; deletedCount: number }>('/api/raport-semester/scores/delete-all', {
      method: 'POST',
      body: JSON.stringify(payload || {}),
    }),
  saveSemesterSubjectOrder: (order: string[]) =>
    request<{ ok: boolean; semesterSubjectOrder: string[] }>(
      '/api/raport-semester/subject-order',
      {
        method: 'PUT',
        body: JSON.stringify({ order }),
      }
    ),
  saveSemesterPakClasses: (classIds: string[]) =>
    request<{ ok: boolean; semesterPakClassIds: string[] }>(
      '/api/raport-semester/pak-classes',
      {
        method: 'PUT',
        body: JSON.stringify({ classIds }),
      }
    ),

  getBackup: () => request<BackupPayload>('/api/backup'),
  restoreBackup: (payload: BackupPayload | { state: SchoolState; trash?: DeletedArchiveItem[] }) =>
    request<{ ok: boolean; message: string }>('/api/backup/restore', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),
  saveAutoBackupConfig: (payload: {
    enabled: boolean;
    scheduleDay: import('./types.ts').AutoBackupDayKey;
    timerHours: number;
    timerMinutes: number;
    timerSeconds: number;
    autoDownloadFile: boolean;
    driveUrl: string;
    driveFolderId?: string;
    evidenceDriveUrl?: string;
    evidenceDriveFolderId?: string;
  }) =>
    request<{ ok: boolean; settings: AutoBackupSettings }>('/api/backup/auto-config', {
      method: 'PUT',
      body: JSON.stringify(payload),
    }),
  checkDriveConnection: (driveUrl: string, driveFolderId?: string) =>
    request<{ ok: boolean; connected: boolean; message: string; settings: AutoBackupSettings }>(
      '/api/backup/check-drive',
      {
        method: 'POST',
        body: JSON.stringify({ driveUrl, driveFolderId }),
      }
    ),
  checkEvidenceDriveConnection: (evidenceDriveUrl: string, evidenceDriveFolderId?: string) =>
    request<{ ok: boolean; connected: boolean; message: string; settings: AutoBackupSettings }>(
      '/api/discipline/evidence-drive/check',
      {
        method: 'POST',
        body: JSON.stringify({ evidenceDriveUrl, evidenceDriveFolderId }),
      }
    ),
  uploadDisciplineEvidence: (payload: {
    filename: string;
    mimeType: string;
    size: number;
    base64Data: string;
    studentName?: string;
    className?: string;
    date?: string;
  }) =>
    request<{
      ok: boolean;
      message?: string;
      attachment: DisciplineAttachment;
    }>('/api/discipline/evidence-upload', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),
  sendBackupToDrive: (payload?: {
    driveUrl?: string;
    driveFolderId?: string;
    triggerSource?: 'manual' | 'auto';
  }) =>
    request<{
      ok: boolean;
      connected: boolean;
      message: string;
      fileName: string;
      fileUrl?: string;
      folderName?: string;
      backupPayload?: BackupPayload;
      settings: AutoBackupSettings;
    }>('/api/backup/send-drive', {
      method: 'POST',
      body: JSON.stringify(payload || {}),
    }),
  getTrash: () => request<{ items: DeletedArchiveItem[] }>('/api/trash'),
  restoreTrashItem: (id: string) =>
    request<{ ok: boolean; restoredTitle: string }>(`/api/trash/${encodeURIComponent(id)}/restore`, {
      method: 'POST',
    }),
  deleteTrashItem: (id: string) =>
    request<{ ok: boolean }>(`/api/trash/${encodeURIComponent(id)}`, { method: 'DELETE' }),
  clearTrash: () => request<{ ok: boolean; deletedCount: number }>('/api/trash', { method: 'DELETE' }),

  getAcademicYears: () =>
    request<{
      activeAcademicYearId: string;
      activeAcademicYear: string;
      activeSemester: AcademicSemester;
      items: AcademicYearPeriod[];
    }>('/api/academic-years'),
  createAcademicYear: (payload: {
    year: string;
    semester: AcademicSemester;
    isActive?: boolean;
    description?: string;
    initMode?: AcademicYearInitMode;
    sourcePeriodId?: string;
  }) =>
    request<{
      ok: boolean;
      period: AcademicYearPeriod;
      activeAcademicYearId: string;
      activeAcademicYear: string;
      activeSemester: AcademicSemester;
      items: AcademicYearPeriod[];
      state: SchoolState;
    }>('/api/academic-years', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),
  updateAcademicYear: (
    id: string,
    payload: {
      year?: string;
      semester?: AcademicSemester;
      isActive?: boolean;
      description?: string;
    }
  ) =>
    request<{
      ok: boolean;
      period: AcademicYearPeriod;
      activeAcademicYearId: string;
      activeAcademicYear: string;
      activeSemester: AcademicSemester;
      items: AcademicYearPeriod[];
      state: SchoolState;
    }>(`/api/academic-years/${encodeURIComponent(id)}`, {
      method: 'PUT',
      body: JSON.stringify(payload),
    }),
  activateAcademicYear: (id: string) =>
    request<{
      ok: boolean;
      period: AcademicYearPeriod;
      activeAcademicYearId: string;
      activeAcademicYear: string;
      activeSemester: AcademicSemester;
      items: AcademicYearPeriod[];
      state: SchoolState;
    }>(`/api/academic-years/${encodeURIComponent(id)}/activate`, {
      method: 'POST',
    }),
  switchAcademicSemester: (payload: {
    semester: AcademicSemester;
    initMode?: AcademicYearInitMode;
  }) =>
    request<{
      ok: boolean;
      created: boolean;
      period: AcademicYearPeriod;
      activeAcademicYearId: string;
      activeAcademicYear: string;
      activeSemester: AcademicSemester;
      items: AcademicYearPeriod[];
      state: SchoolState;
    }>('/api/academic-years/switch-semester', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),
  deleteAcademicYear: (id: string) =>
    request<{
      ok: boolean;
      activeAcademicYearId: string;
      activeAcademicYear: string;
      activeSemester: AcademicSemester;
      items: AcademicYearPeriod[];
    }>(`/api/academic-years/${encodeURIComponent(id)}`, {
      method: 'DELETE',
    }),
  getAcademicYearMasterPreview: (periodId: string) =>
    request<AcademicYearMasterPreview>(
      `/api/academic-years/${encodeURIComponent(periodId)}/master-preview`
    ),
  promotePullClassesAndStudents: (payload: PromotePullPayload) =>
    request<PromotePullResponse>('/api/classes/promote-pull', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),
  getTkaPullSources: () => request<TkaPullSourcesResponse>('/api/tka/pull-sources'),
  getTkaPullPreview: (
    periodId: string,
    classId?: string,
    options?: {
      sourceKey?: string;
      sourceSemesterFilter?: TkaSourceSemesterFilter;
      gradeLevel?: '7' | '8' | '9';
    }
  ) => {
    const qs = new URLSearchParams();
    if (classId) qs.set('classId', classId);
    if (options?.sourceKey) qs.set('sourceKey', options.sourceKey);
    if (options?.sourceSemesterFilter) qs.set('sourceSemesterFilter', options.sourceSemesterFilter);
    if (options?.gradeLevel) qs.set('gradeLevel', options.gradeLevel);
    const queryStr = qs.toString();
    const targetPeriodId = periodId || 'active';
    return request<TkaPullPreviewResponse>(
      `/api/academic-years/${encodeURIComponent(targetPeriodId)}/tka-pull-preview${
        queryStr ? `?${queryStr}` : ''
      }`
    );
  },
  pullTkaFromSemester: (payload: TkaPullPayload) =>
    request<TkaPullResponse>('/api/tka/pull-from-semester', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),
};
