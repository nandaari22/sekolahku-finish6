import {
  CheckCircle2,
  Edit3,
  ExternalLink,
  FolderOpen,
  GraduationCap,
  ImagePlus,
  Lock,
  Palette,
  Plus,
  RefreshCw,
  RotateCcw,
  Save,
  Shield,
  SlidersHorizontal,
  Trash2,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { api } from '../api.ts';
import type {
  ClassRoom,
  LoginAppearanceSettings,
  MediaLibraryItem,
  MenuKey,
  Student,
  UserAccount,
  UserRole,
} from '../types.ts';
import {
  DEFAULT_LOGIN_BG_URL,
  createDefaultLoginSettings,
  normalizeLoginSettings,
  readAndResizeImageFile,
  resolveMediaAssetUrl,
} from '../utils/loginDefaults.ts';

interface UsersAdminViewProps {
  users: UserAccount[];
  classes?: ClassRoom[];
  students?: Student[];
  loginSettings?: LoginAppearanceSettings;
  currentUserId?: string;
  onCurrentUserUpdated?: (user: UserAccount) => void;
  onRefresh: () => Promise<void>;
}

interface ModuleItem {
  key: MenuKey;
  label: string;
}

interface ModuleGroup {
  id: string;
  title: string;
  items: ModuleItem[];
}

const MODULE_GROUPS: ModuleGroup[] = [
  {
    id: 'utama',
    title: 'Menu Utama',
    items: [
      { key: 'dashboard', label: 'Dashboard' },
      { key: 'tahun-pelajaran', label: 'Tahun Pelajaran' },
      { key: 'walikelas', label: 'Wali Kelas' },
      { key: 'kelas', label: 'Data Kelas' },
      { key: 'siswa', label: 'Data Siswa' },
    ],
  },
  {
    id: 'absensi',
    title: 'Absensi',
    items: [
      { key: 'absensi-ketidakhadiran', label: 'Sakit / Izin / Alpha' },
      { key: 'absensi-masuk-semua', label: 'Kelas Masuk Semua' },
      { key: 'absensi-status-hari-ini', label: 'Status Kelas Hari Ini' },
      { key: 'absensi-kalender', label: 'Tampilan Kalender' },
      { key: 'absensi-rekap', label: 'Rekap Per Siswa' },
      { key: 'absensi-rekap-bulanan', label: 'Rekap Bulanan' },
      { key: 'absensi-rekap-tahunan', label: 'Rekap Tahunan' },
      { key: 'absensi-mbolos-input', label: 'Input Siswa Mbolos' },
      { key: 'absensi-mbolos-harian', label: 'Rekap Mbolos Harian' },
      { key: 'absensi-mbolos-bulanan', label: 'Rekap Mbolos Bulanan' },
      { key: 'absensi-mbolos-tahunan', label: 'Rekap Mbolos Tahunan' },
    ],
  },
  {
    id: 'akademik',
    title: 'Akademik & Pembelajaran',
    items: [
      { key: 'mapel', label: 'Mata Pelajaran' },
      { key: 'jadwal', label: 'Jadwal Pelajaran' },
      { key: 'jurnal', label: 'Jurnal Mengajar' },
      { key: 'modul-ajar', label: 'Modul Ajar' },
    ],
  },
  {
    id: 'materi',
    title: 'Akses Materi',
    items: [
      { key: 'materi', label: 'Materi Pembelajaran' },
      { key: 'materi-tugas', label: 'Tugas / LKPD' },
      { key: 'materi-video', label: 'Video Penjelasan' },
      { key: 'materi-latihan', label: 'Latihan Soal' },
    ],
  },
  {
    id: 'penilaian',
    title: 'Penilaian Guru',
    items: [
      { key: 'penilaian-input', label: 'Input Data Nilai Guru' },
      { key: 'penilaian-rekap', label: 'Rekap Data Nilai' },
    ],
  },
  {
    id: 'curhat',
    title: 'Ruang Curhat',
    items: [
      { key: 'curhat-tulis', label: 'Tulis Curhat Baru' },
      { key: 'curhat-daftar', label: 'Daftar Ruang Curhat' },
    ],
  },
  {
    id: 'kedisiplinan',
    title: 'Kedisiplinan',
    items: [
      { key: 'kedisiplinan-kategori', label: 'Kategori Pelanggaran' },
      { key: 'kedisiplinan-catat', label: 'Catat Pelanggaran Siswa' },
      { key: 'kedisiplinan-harian', label: 'Rekap Pelanggaran Harian' },
      { key: 'kedisiplinan-bulanan', label: 'Rekap Pelanggaran Bulanan' },
      { key: 'kedisiplinan-tahunan', label: 'Rekap Pelanggaran Tahunan' },
      { key: 'kedisiplinan-tindak-lanjut', label: 'Tindak Lanjut' },
      { key: 'kedisiplinan-point', label: 'Data Point' },
    ],
  },
  {
    id: 'raport-sts',
    title: 'Raport-STS',
    items: [
      { key: 'raport-sts-nilai', label: 'Input Data Nilai STS' },
      { key: 'raport-sts-ketidakhadiran', label: 'Input Ketidakhadiran' },
      { key: 'raport-sts-cetak', label: 'Cetak Rapor STS' },
    ],
  },
  {
    id: 'raport-semester',
    title: 'Raport-Semester',
    items: [
      { key: 'raport-semester-input', label: 'Input Data Nilai' },
      { key: 'raport-semester-rekap', label: 'Rekap Nilai' },
      { key: 'raport-semester-peringkat', label: 'Data Peringkat Kelas' },
    ],
  },
  {
    id: 'analisis-tka',
    title: 'Analisis Nilai TKA',
    items: [
      { key: 'analisis-tka-input', label: 'Input Data Nilai' },
      { key: 'analisis-tka-tka', label: 'Input Nilai TKA' },
      { key: 'analisis-tka-rekap', label: 'Rekap Nilai' },
      { key: 'analisis-tka-peringkat', label: 'Peringkat Global' },
    ],
  },
];

const AVAILABLE_MODULES: Array<{ key: MenuKey; label: string; group: string }> = MODULE_GROUPS.flatMap(
  (g) => g.items.map((item) => ({ ...item, group: g.title }))
);

const ALL_MODULE_KEYS: MenuKey[] = AVAILABLE_MODULES.map((m) => m.key);

function normalizeAllowedMenuSelection(menus?: MenuKey[], ensureDashboard = true): MenuKey[] {
  const expanded = new Set<MenuKey>();
  if (ensureDashboard) {
    expanded.add('dashboard');
  }
  if (!menus || menus.length === 0) {
    return ensureDashboard ? ['dashboard'] : [];
  }
  for (const key of menus) {
    if (key === 'curhat') {
      expanded.add('curhat-tulis');
      expanded.add('curhat-daftar');
    } else if (key === 'penilaian') {
      expanded.add('penilaian-input');
      expanded.add('penilaian-rekap');
    } else if (key === 'kedisiplinan-pelanggaran') {
      expanded.add('kedisiplinan-catat');
      expanded.add('kedisiplinan-harian');
      expanded.add('kedisiplinan-bulanan');
      expanded.add('kedisiplinan-tahunan');
    } else if (ALL_MODULE_KEYS.includes(key)) {
      expanded.add(key);
    }
  }
  return ALL_MODULE_KEYS.filter((key) => expanded.has(key));
}

const SEKRETARIS_DEFAULT_MENUS: MenuKey[] = [
  'dashboard',
  'siswa',
  'absensi-ketidakhadiran',
  'absensi-masuk-semua',
  'kedisiplinan-point',
  'materi',
];

const SISWA_DEFAULT_MENUS: MenuKey[] = [
  'dashboard',
  'raport-sts-cetak',
  'analisis-tka-tka',
  'curhat-tulis',
  'curhat-daftar',
];

export function UsersAdminView({
  users,
  classes = [],
  students = [],
  loginSettings,
  currentUserId,
  onCurrentUserUpdated,
  onRefresh,
}: UsersAdminViewProps) {
  const formRef = useRef<HTMLFormElement | null>(null);
  const studentFormRef = useRef<HTMLFormElement | null>(null);
  const logoInputRef = useRef<HTMLInputElement | null>(null);
  const websiteLogoInputRef = useRef<HTMLInputElement | null>(null);
  const bgInputRef = useRef<HTMLInputElement | null>(null);

  // --- Bagian 1: Akun Pengelola & Pengajar (Admin, Guru, Sekretaris) ---
  const [showForm, setShowForm] = useState(false);
  const [editingId, setEditingId] = useState<string | null>(null);
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('123456');
  const [name, setName] = useState('');
  const [role, setRole] = useState<Exclude<UserRole, 'siswa'>>('guru');
  const [staffGradeLevel, setStaffGradeLevel] = useState('');
  const [staffClassId, setStaffClassId] = useState('');
  const [staffLockSelection, setStaffLockSelection] = useState(false);
  const [allowedMenus, setAllowedMenus] = useState<MenuKey[]>([]);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [listError, setListError] = useState('');
  const [confirmDeleteId, setConfirmDeleteId] = useState<string | null>(null);
  const [deletingId, setDeletingId] = useState<string | null>(null);

  // --- Bagian 2: Pengaturan Tampilan Login Page ---
  const [loginDraft, setLoginDraft] = useState<LoginAppearanceSettings>(() =>
    normalizeLoginSettings(loginSettings)
  );
  const [savingLoginSettings, setSavingLoginSettings] = useState(false);
  const [loginSettingsNotice, setLoginSettingsNotice] = useState('');
  const [loginSettingsError, setLoginSettingsError] = useState('');

  // --- Bagian 4: Pengaturan Background & Transparansi Semua Tampilan (1-100%) ---
  const appBgInputRef = useRef<HTMLInputElement | null>(null);
  const [appBgUrlDraft, setAppBgUrlDraft] = useState<string>(() =>
    normalizeLoginSettings(loginSettings).appBackgroundUrl || ''
  );
  const [appBgOpacityDraft, setAppBgOpacityDraft] = useState<number>(() =>
    normalizeLoginSettings(loginSettings).appBackgroundOpacity ?? 80
  );
  const [savingAppBg, setSavingAppBg] = useState(false);
  const [appBgNotice, setAppBgNotice] = useState('');
  const [appBgError, setAppBgError] = useState('');

  useEffect(() => {
    const normalized = normalizeLoginSettings(loginSettings);
    setLoginDraft(normalized);
    setAppBgUrlDraft(normalized.appBackgroundUrl || '');
    setAppBgOpacityDraft(normalized.appBackgroundOpacity ?? 80);
  }, [loginSettings]);

  // --- Bagian Media Library (Galeri Google Drive) ---
  const [mediaModalOpen, setMediaModalOpen] = useState(false);
  const [mediaModalTarget, setMediaModalTarget] = useState<
    'logo' | 'websiteLogo' | 'background' | 'appBackground' | null
  >(null);
  const [mediaLibraryItems, setMediaLibraryItems] = useState<MediaLibraryItem[]>([]);
  const [mediaLoading, setMediaLoading] = useState(false);
  const [mediaUploading, setMediaUploading] = useState(false);
  const [mediaError, setMediaError] = useState('');
  const [mediaNotice, setMediaNotice] = useState('');
  const [mediaDriveFolderId, setMediaDriveFolderId] = useState('1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf');

  async function refreshMediaLibrary() {
    setMediaLoading(true);
    setMediaError('');
    setMediaNotice('');
    try {
      const res = await api.getMediaLibrary();
      setMediaLibraryItems(res.items || []);
      if (res.driveFolderId) setMediaDriveFolderId(res.driveFolderId);
      if (res.message) setMediaNotice(res.message);
    } catch (err) {
      setMediaError(err instanceof Error ? err.message : 'Gagal memuat galeri folder Google Drive.');
    } finally {
      setMediaLoading(false);
    }
  }

  async function openMediaModal(target: 'logo' | 'websiteLogo' | 'background' | 'appBackground') {
    setMediaModalTarget(target);
    setMediaModalOpen(true);
    await refreshMediaLibrary();
  }

  async function handleSelectMediaItem(item: MediaLibraryItem) {
    if (!mediaModalTarget) return;
    if (mediaModalTarget === 'logo') {
      setLoginDraft((p) => ({ ...p, logoUrl: item.url }));
    } else if (mediaModalTarget === 'websiteLogo') {
      setLoginDraft((p) => ({ ...p, websiteLogoUrl: item.url }));
    } else if (mediaModalTarget === 'background') {
      setLoginDraft((p) => ({ ...p, backgroundUrl: item.url }));
    } else if (mediaModalTarget === 'appBackground') {
      setAppBgUrlDraft(item.url);
    }
    setMediaModalOpen(false);
    setMediaModalTarget(null);
  }

  async function handleDeleteMediaItem(item: MediaLibraryItem) {
    setMediaError('');
    try {
      await api.deleteMediaImage(item.fileId || item.filename);
      await refreshMediaLibrary();
      await onRefresh();
    } catch (err) {
      setMediaError(err instanceof Error ? err.message : 'Gagal menghapus file gambar dari Google Drive.');
    }
  }

  async function handleModalUpload(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    setMediaUploading(true);
    setMediaError('');
    try {
      const isLogoTarget = mediaModalTarget === 'logo' || mediaModalTarget === 'websiteLogo';
      const resized = await readAndResizeImageFile(file, {
        maxWidth: isLogoTarget ? 420 : 1600,
        maxHeight: isLogoTarget ? 420 : 1000,
        preserveAlpha: isLogoTarget,
      });
      const uploaded = await api.uploadMediaImage({
        filename: file.name,
        dataUrl: resized,
        category: isLogoTarget ? 'logo' : 'background',
      });
      if (mediaModalTarget === 'logo') {
        setLoginDraft((p) => ({ ...p, logoUrl: uploaded.item.url }));
      } else if (mediaModalTarget === 'websiteLogo') {
        setLoginDraft((p) => ({ ...p, websiteLogoUrl: uploaded.item.url }));
      } else if (mediaModalTarget === 'background') {
        setLoginDraft((p) => ({ ...p, backgroundUrl: uploaded.item.url }));
      } else if (mediaModalTarget === 'appBackground') {
        setAppBgUrlDraft(uploaded.item.url);
      }
      setMediaModalOpen(false);
      await onRefresh();
    } catch (err) {
      setMediaError(err instanceof Error ? err.message : 'Gagal mengunggah file gambar ke Google Drive.');
    } finally {
      setMediaUploading(false);
    }
  }

  // --- Bagian 3: Akun Portal Peserta Didik (Terpisah di bawah Pengaturan Login Page) ---
  const [showStudentForm, setShowStudentForm] = useState(false);
  const [editingStudentUserId, setEditingStudentUserId] = useState<string | null>(null);
  const [studentPortalUsername, setStudentPortalUsername] = useState('siswa');
  const [studentPortalPassword, setStudentPortalPassword] = useState('123456');
  const [studentPortalName, setStudentPortalName] = useState('Portal Peserta Didik');
  const [studentPortalClassId, setStudentPortalClassId] = useState('');
  const [studentPortalStudentId, setStudentPortalStudentId] = useState('');
  const [studentPortalLockLogin, setStudentPortalLockLogin] = useState(true);
  const [studentPortalMenus, setStudentPortalMenus] = useState<MenuKey[]>([...SISWA_DEFAULT_MENUS]);
  const [savingStudentPortal, setSavingStudentPortal] = useState(false);
  const [studentPortalError, setStudentPortalError] = useState('');
  const [studentPortalNotice, setStudentPortalNotice] = useState('');
  const [studentListError, setStudentListError] = useState('');
  const [confirmDeleteStudentUserId, setConfirmDeleteStudentUserId] = useState<string | null>(null);
  const [deletingStudentUserId, setDeletingStudentUserId] = useState<string | null>(null);

  const staffUsers = users.filter((u) => u.role !== 'siswa');
  const studentPortalUsers = users.filter((u) => u.role === 'siswa');

  const staffGradeLevels = useMemo(() => {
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

  const staffClassesByGrade = useMemo(() => {
    if (!staffGradeLevel) return classes;
    return classes.filter(
      (c) => (c.gradeLevel?.trim() || 'Lainnya') === staffGradeLevel
    );
  }, [classes, staffGradeLevel]);

  function scrollToForm() {
    requestAnimationFrame(() => {
      formRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }

  function scrollToStudentForm() {
    requestAnimationFrame(() => {
      studentFormRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  }

  function openAdd() {
    setEditingId(null);
    setUsername('');
    setPassword('123456');
    setName('');
    setRole('guru');
    setStaffGradeLevel('');
    setStaffClassId('');
    setStaffLockSelection(false);
    setAllowedMenus([...ALL_MODULE_KEYS]);
    setError('');
    setNotice('');
    setListError('');
    setConfirmDeleteId(null);
    setShowForm(true);
    scrollToForm();
  }

  function openEdit(usr: UserAccount) {
    if (usr.role === 'siswa') return;
    setEditingId(usr.id);
    setUsername(usr.username);
    setPassword(usr.password || '123456');
    setName(usr.name);
    setRole(usr.role);
    if (usr.role === 'sekretaris' && usr.classId) {
      const assignedCls = classes.find((c) => c.id === usr.classId);
      setStaffGradeLevel(assignedCls?.gradeLevel?.trim() || '');
      setStaffClassId(usr.classId);
      setStaffLockSelection(Boolean(usr.lockLoginSelection));
    } else {
      setStaffGradeLevel('');
      setStaffClassId('');
      setStaffLockSelection(false);
    }
    const hasCustom = Boolean(usr.allowedMenus && usr.allowedMenus.length > 0);
    const normalized = hasCustom ? normalizeAllowedMenuSelection(usr.allowedMenus, true) : [];
    setAllowedMenus(
      normalized.length > 0
        ? normalized
        : usr.role === 'sekretaris'
        ? [...SEKRETARIS_DEFAULT_MENUS]
        : [...ALL_MODULE_KEYS]
    );
    setError('');
    setNotice('');
    setListError('');
    setConfirmDeleteId(null);
    setShowForm(true);
    scrollToForm();
  }

  function handleRoleChange(nextRole: Exclude<UserRole, 'siswa'>) {
    setRole(nextRole);
    if (nextRole !== 'sekretaris') {
      setStaffGradeLevel('');
      setStaffClassId('');
      setStaffLockSelection(false);
    }
    if (!editingId) {
      if (nextRole === 'sekretaris') {
        setAllowedMenus([...SEKRETARIS_DEFAULT_MENUS]);
      } else if (nextRole === 'guru') {
        setAllowedMenus([...ALL_MODULE_KEYS]);
      }
    }
  }

  function toggleMenuPermission(menuKey: MenuKey) {
    if (menuKey === 'dashboard') return;
    if (allowedMenus.includes(menuKey)) {
      setAllowedMenus(
        normalizeAllowedMenuSelection(
          allowedMenus.filter((k) => k !== menuKey),
          true
        )
      );
    } else {
      setAllowedMenus(normalizeAllowedMenuSelection([...allowedMenus, menuKey], true));
    }
  }

  function toggleStaffGroupMenus(group: ModuleGroup) {
    const groupKeys = group.items.map((i) => i.key);
    const unlockableKeys = groupKeys.filter((k) => k !== 'dashboard');
    const allSelected = unlockableKeys.every((k) => allowedMenus.includes(k));
    if (allSelected) {
      setAllowedMenus(
        normalizeAllowedMenuSelection(
          allowedMenus.filter((k) => k === 'dashboard' || !groupKeys.includes(k)),
          true
        )
      );
    } else {
      setAllowedMenus(normalizeAllowedMenuSelection([...allowedMenus, ...groupKeys], true));
    }
  }

  function applyStaffDefaultPreset() {
    if (role === 'sekretaris') {
      setAllowedMenus([...SEKRETARIS_DEFAULT_MENUS]);
    } else {
      setAllowedMenus([...ALL_MODULE_KEYS]);
    }
  }

  function selectAllMenus() {
    setAllowedMenus([...ALL_MODULE_KEYS]);
  }

  function clearAllMenus() {
    setAllowedMenus(['dashboard']);
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setError('');
    setNotice('');
    setListError('');

    if (role !== 'admin' && allowedMenus.length === 0) {
      setError('Pilih minimal satu menu / modul yang boleh diakses.');
      return;
    }

    setSaving(true);
    try {
      const cleanMenus =
        role === 'admin' ? undefined : normalizeAllowedMenuSelection(allowedMenus, true);
      const effectiveStaffClassId = role === 'sekretaris' ? staffClassId.trim() : '';
      const effectiveStaffLock =
        role === 'sekretaris' && effectiveStaffClassId !== '' ? staffLockSelection : false;
      if (editingId) {
        const updated = await api.updateUser(editingId, {
          username: username.trim(),
          password,
          name: name.trim(),
          role,
          studentId: null,
          classId: effectiveStaffClassId || null,
          lockLoginSelection: effectiveStaffLock,
          allowedMenus: role === 'admin' ? null : cleanMenus,
        });
        if (editingId === currentUserId && onCurrentUserUpdated) {
          onCurrentUserUpdated(updated);
        }
        setNotice(`Akun "${updated.username}" berhasil diperbarui.`);
      } else {
        const created = await api.createUser({
          username: username.trim(),
          password,
          name: name.trim(),
          role,
          classId: effectiveStaffClassId || undefined,
          lockLoginSelection: effectiveStaffLock,
          allowedMenus: cleanMenus,
        });
        setNotice(`Akun "${created.username}" berhasil ditambahkan.`);
      }
      await onRefresh();
      setShowForm(false);
      setEditingId(null);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal menyimpan akun pengguna.');
    } finally {
      setSaving(false);
    }
  }

  async function handleConfirmDelete(usr: UserAccount) {
    setListError('');
    setNotice('');
    setDeletingId(usr.id);
    try {
      await api.deleteUser(usr.id);
      if (editingId === usr.id) {
        setShowForm(false);
        setEditingId(null);
      }
      setConfirmDeleteId(null);
      setNotice(`Akun "${usr.username}" berhasil dihapus.`);
      await onRefresh();
    } catch (err) {
      setListError(err instanceof Error ? err.message : 'Gagal menghapus akun pengguna.');
    } finally {
      setDeletingId(null);
    }
  }

  // --- Handlers Portal Peserta Didik ---
  function openAddStudentPortal() {
    setEditingStudentUserId(null);
    setStudentPortalUsername(studentPortalUsers.length === 0 ? 'siswa' : '');
    setStudentPortalPassword('123456');
    setStudentPortalName('Portal Peserta Didik');
    setStudentPortalClassId('');
    setStudentPortalStudentId('');
    setStudentPortalLockLogin(true);
    setStudentPortalMenus([...SISWA_DEFAULT_MENUS]);
    setStudentPortalError('');
    setStudentPortalNotice('');
    setStudentListError('');
    setConfirmDeleteStudentUserId(null);
    setShowStudentForm(true);
    scrollToStudentForm();
  }

  function openEditStudentPortal(usr: UserAccount) {
    setEditingStudentUserId(usr.id);
    setStudentPortalUsername(usr.username);
    setStudentPortalPassword(usr.password || '123456');
    setStudentPortalName(usr.name);
    setStudentPortalClassId(usr.classId || '');
    setStudentPortalStudentId(usr.studentId || '');
    setStudentPortalLockLogin(Boolean(usr.lockLoginSelection));
    const hasCustom = Boolean(usr.allowedMenus && usr.allowedMenus.length > 0);
    const normalized = hasCustom ? normalizeAllowedMenuSelection(usr.allowedMenus, true) : [];
    setStudentPortalMenus(
      normalized.length > 0 ? normalized : [...SISWA_DEFAULT_MENUS]
    );
    setStudentPortalError('');
    setStudentPortalNotice('');
    setStudentListError('');
    setConfirmDeleteStudentUserId(null);
    setShowStudentForm(true);
    scrollToStudentForm();
  }

  function handleStudentPortalClassChange(nextClassId: string) {
    setStudentPortalClassId(nextClassId);
    if (studentPortalStudentId) {
      const stu = students.find((s) => s.id === studentPortalStudentId);
      if (!stu || (nextClassId && stu.classId !== nextClassId)) {
        setStudentPortalStudentId('');
      }
    }
    if (!editingStudentUserId && !studentPortalStudentId) {
      const cls = classes.find((c) => c.id === nextClassId);
      if (cls) {
        setStudentPortalName(`Portal Peserta Didik · ${cls.name}`);
        if (!studentPortalUsername || studentPortalUsername.startsWith('siswa')) {
          const slug = cls.name
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '_')
            .replace(/^_|_$/g, '');
          setStudentPortalUsername(`siswa_${slug}`);
        }
      } else {
        setStudentPortalName('Portal Peserta Didik');
        if (!studentPortalUsername || studentPortalUsername.startsWith('siswa_')) {
          setStudentPortalUsername('siswa');
        }
      }
    }
  }

  function handleStudentPortalStudentSelect(sId: string) {
    setStudentPortalStudentId(sId);
    const foundStu = students.find((s) => s.id === sId);
    if (foundStu) {
      setStudentPortalClassId(foundStu.classId);
      setStudentPortalUsername(foundStu.nis);
      setStudentPortalName(foundStu.name);
    }
  }

  function toggleStudentPortalMenu(menuKey: MenuKey) {
    if (menuKey === 'dashboard') return;
    if (studentPortalMenus.includes(menuKey)) {
      setStudentPortalMenus(
        normalizeAllowedMenuSelection(
          studentPortalMenus.filter((k) => k !== menuKey),
          true
        )
      );
    } else {
      setStudentPortalMenus(normalizeAllowedMenuSelection([...studentPortalMenus, menuKey], true));
    }
  }

  function togglePortalGroupMenus(group: ModuleGroup) {
    const groupKeys = group.items.map((i) => i.key);
    const unlockableKeys = groupKeys.filter((k) => k !== 'dashboard');
    const allSelected = unlockableKeys.every((k) => studentPortalMenus.includes(k));
    if (allSelected) {
      setStudentPortalMenus(
        normalizeAllowedMenuSelection(
          studentPortalMenus.filter((k) => k === 'dashboard' || !groupKeys.includes(k)),
          true
        )
      );
    } else {
      setStudentPortalMenus(normalizeAllowedMenuSelection([...studentPortalMenus, ...groupKeys], true));
    }
  }

  async function handleSubmitStudentPortal(e: React.FormEvent) {
    e.preventDefault();
    setStudentPortalError('');
    setStudentPortalNotice('');
    setStudentListError('');

    const cleanPortalPassword = studentPortalPassword.trim();
    if (!cleanPortalPassword) {
      setStudentPortalError('Sandi / Password akun Portal Peserta Didik wajib diisi.');
      return;
    }

    const cleanPortalMenus = normalizeAllowedMenuSelection(studentPortalMenus, true);
    if (cleanPortalMenus.length === 0) {
      setStudentPortalError('Pilih minimal satu modul Portal Peserta Didik yang diizinkan.');
      return;
    }

    setSavingStudentPortal(true);
    try {
      if (editingStudentUserId) {
        const updated = await api.updateUser(editingStudentUserId, {
          username: studentPortalUsername.trim(),
          password: cleanPortalPassword,
          name: studentPortalName.trim(),
          role: 'siswa',
          classId: studentPortalClassId || null,
          studentId: studentPortalStudentId || null,
          lockLoginSelection: studentPortalLockLogin,
          allowedMenus: cleanPortalMenus,
        });
        setStudentPortalNotice(`Akun Portal Peserta Didik "${updated.username}" berhasil diperbarui.`);
      } else {
        const created = await api.createUser({
          username: studentPortalUsername.trim(),
          password: cleanPortalPassword,
          name: studentPortalName.trim(),
          role: 'siswa',
          classId: studentPortalClassId || undefined,
          studentId: studentPortalStudentId || undefined,
          lockLoginSelection: studentPortalLockLogin,
          allowedMenus: cleanPortalMenus,
        });
        setStudentPortalNotice(`Akun Portal Peserta Didik "${created.username}" berhasil ditambahkan.`);
      }
      await onRefresh();
      setShowStudentForm(false);
      setEditingStudentUserId(null);
    } catch (err) {
      setStudentPortalError(
        err instanceof Error ? err.message : 'Gagal menyimpan akun Portal Peserta Didik.'
      );
    } finally {
      setSavingStudentPortal(false);
    }
  }

  async function handleConfirmDeleteStudentPortal(usr: UserAccount) {
    setStudentListError('');
    setStudentPortalNotice('');
    setDeletingStudentUserId(usr.id);
    try {
      await api.deleteUser(usr.id);
      if (editingStudentUserId === usr.id) {
        setShowStudentForm(false);
        setEditingStudentUserId(null);
      }
      setConfirmDeleteStudentUserId(null);
      setStudentPortalNotice(`Akun Portal Peserta Didik "${usr.username}" berhasil dihapus.`);
      await onRefresh();
    } catch (err) {
      setStudentListError(
        err instanceof Error ? err.message : 'Gagal menghapus akun Portal Peserta Didik.'
      );
    } finally {
      setDeletingStudentUserId(null);
    }
  }

  // --- Handlers Login Appearance Settings ---
  async function handleAdminLogoUpload(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    setLoginSettingsError('');
    try {
      const resized = await readAndResizeImageFile(file, {
        maxWidth: 420,
        maxHeight: 420,
        preserveAlpha: true,
      });
      setLoginDraft((p) => ({ ...p, logoUrl: resized }));
    } catch (err) {
      setLoginSettingsError(err instanceof Error ? err.message : 'Gagal membaca logo sekolah.');
    }
  }

  async function handleAdminWebsiteLogoUpload(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    setLoginSettingsError('');
    try {
      const resized = await readAndResizeImageFile(file, {
        maxWidth: 420,
        maxHeight: 420,
        preserveAlpha: true,
      });
      setLoginDraft((p) => ({ ...p, websiteLogoUrl: resized }));
    } catch (err) {
      setLoginSettingsError(err instanceof Error ? err.message : 'Gagal membaca logo website.');
    }
  }

  async function handleAdminBgUpload(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    setLoginSettingsError('');
    try {
      const resized = await readAndResizeImageFile(file, {
        maxWidth: 1600,
        maxHeight: 1000,
        preserveAlpha: false,
      });
      setLoginDraft((p) => ({ ...p, backgroundUrl: resized }));
    } catch (err) {
      setLoginSettingsError(err instanceof Error ? err.message : 'Gagal membaca gambar background.');
    }
  }

  async function handleSaveLoginSettings(e: React.FormEvent) {
    e.preventDefault();
    setLoginSettingsError('');
    setLoginSettingsNotice('');
    setSavingLoginSettings(true);
    try {
      const saved = await api.saveLoginSettings({
        schoolName: loginDraft.schoolName,
        schoolTagline: loginDraft.schoolTagline,
        appName: loginDraft.appName,
        logoUrl: loginDraft.logoUrl,
        websiteLogoUrl: loginDraft.websiteLogoUrl || '',
        backgroundUrl: loginDraft.backgroundUrl,
        backgroundOpacity: loginDraft.backgroundOpacity,
      });
      setLoginDraft(saved);
      await onRefresh();
      setLoginSettingsNotice('Tampilan website, logo, background, & transparansi berhasil disimpan.');
    } catch (err) {
      setLoginSettingsError(
        err instanceof Error ? err.message : 'Gagal menyimpan pengaturan tampilan & logo.'
      );
    } finally {
      setSavingLoginSettings(false);
    }
  }

  async function handleAppBgUpload(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    setAppBgError('');
    try {
      const resized = await readAndResizeImageFile(file, {
        maxWidth: 1600,
        maxHeight: 1000,
        preserveAlpha: false,
      });
      setAppBgUrlDraft(resized);
    } catch (err) {
      setAppBgError(err instanceof Error ? err.message : 'Gagal membaca gambar background.');
    }
  }

  async function handleSaveAppBgSettings(e: React.FormEvent) {
    e.preventDefault();
    setAppBgError('');
    setAppBgNotice('');
    setSavingAppBg(true);
    try {
      const saved = await api.saveLoginSettings({
        appBackgroundUrl: appBgUrlDraft,
        appBackgroundOpacity: appBgOpacityDraft,
      });
      setAppBgUrlDraft(saved.appBackgroundUrl || '');
      setAppBgOpacityDraft(saved.appBackgroundOpacity ?? 80);
      await onRefresh();
      setAppBgNotice('Background & transparansi untuk semua tampilan aplikasi berhasil disimpan.');
    } catch (err) {
      setAppBgError(
        err instanceof Error ? err.message : 'Gagal menyimpan background semua tampilan.'
      );
    } finally {
      setSavingAppBg(false);
    }
  }

  const previewTransparency = Math.max(1, Math.min(100, Math.round(loginDraft.backgroundOpacity)));
  const previewBgOpacity = (100 - previewTransparency) / 100;
  const appPreviewTransparency = Math.max(1, Math.min(100, Math.round(appBgOpacityDraft)));
  const appPreviewBgOpacity = (100 - appPreviewTransparency) / 100;

  const normalizedLoginSettings = normalizeLoginSettings(loginSettings);
  const resolvedWebsiteLogoUrl = resolveMediaAssetUrl(
    normalizedLoginSettings.websiteLogoUrl || normalizedLoginSettings.logoUrl || ''
  );

  const filteredPortalStudents = students
    .filter((s) => s.status === 'Aktif' && (!studentPortalClassId || s.classId === studentPortalClassId))
    .sort((a, b) => a.name.localeCompare(b.name));

  return (
    <div className="space-y-6">
      {/* BAGIAN 1: AKUN PENGELOLA & PENGAJAR */}
      <div className="bg-gradient-to-r from-indigo-50/90 via-white to-violet-50/80 border border-indigo-200/70 rounded-2xl p-5 sm:px-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 shadow-xs">
        <div className="flex items-center gap-3.5 min-w-0">
          {resolvedWebsiteLogoUrl ? (
            <img
              src={resolvedWebsiteLogoUrl}
              alt="Logo Website"
              className="w-12 h-12 rounded-xl object-cover border border-indigo-200 shadow-xs shrink-0"
            />
          ) : (
            <div className="w-12 h-12 rounded-xl bg-indigo-100 text-indigo-700 flex items-center justify-center shrink-0 border border-indigo-200">
              <Shield className="w-6 h-6" />
            </div>
          )}
          <div>
            <h2 className="text-xl font-bold text-slate-900">Administrator Sistem &amp; Hak Akses Menu</h2>
            <p className="text-sm text-slate-600 mt-0.5">
              Kelola akun admin, pengajar, dan sekretaris kelas sesuai kebutuhan.
            </p>
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-2.5 shrink-0">
          <button
            type="button"
            onClick={openAdd}
            className="inline-flex items-center gap-2 px-4 py-2.5 text-sm font-semibold text-white bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer"
          >
            <Plus className="w-4 h-4" />
            Tambah Akun Baru
          </button>
        </div>
      </div>

      {notice && (
        <div className="flex items-center gap-2 text-sm font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3">
          <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
          <span>{notice}</span>
        </div>
      )}

      {listError && (
        <div className="text-sm font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3">
          {listError}
        </div>
      )}

      {showForm && (
        <form
          ref={formRef}
          onSubmit={handleSubmit}
          className="bg-white border border-indigo-200/80 rounded-2xl overflow-hidden shadow-xs"
        >
          <div className="h-1 w-full bg-gradient-to-r from-indigo-500 to-violet-500" />
          <div className="p-6 space-y-5">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <h3 className="text-base font-semibold text-slate-900">
                {editingId
                  ? `Edit Akun: ${username || name}`
                  : role === 'sekretaris'
                  ? 'Tambah Akun Sekretaris Kelas'
                  : 'Tambah Akun & Atur Akses Menu'}
              </h3>
              <button
                type="button"
                onClick={() => {
                  setShowForm(false);
                  setEditingId(null);
                }}
                className="text-xs font-medium text-slate-500 hover:text-slate-800 cursor-pointer"
              >
                Tutup
              </button>
            </div>
            {error && (
              <div className="text-sm text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-4 py-2.5">
                {error}
              </div>
            )}
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">Username Login</label>
                <input
                  type="text"
                  required
                  placeholder={role === 'sekretaris' ? 'Contoh: sekretaris' : 'Contoh: guru_matematika'}
                  value={username}
                  onChange={(e) => setUsername(e.target.value)}
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-indigo-600"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">Sandi / Password</label>
                <input
                  type="text"
                  required
                  placeholder="Sandi login"
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-indigo-600"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">Nama Lengkap</label>
                <input
                  type="text"
                  required
                  placeholder={role === 'sekretaris' ? 'Sekretaris Kelas' : 'Nama lengkap pengguna'}
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">Peran (Role)</label>
                <select
                  value={role}
                  onChange={(e) => handleRoleChange(e.target.value as Exclude<UserRole, 'siswa'>)}
                  className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-indigo-600 font-semibold"
                >
                  <option value="admin">Admin (Hak Total Akses)</option>
                  <option value="guru">Guru (Pengajaran)</option>
                  <option value="sekretaris">Sekretaris Kelas</option>
                </select>
              </div>
            </div>

            {role === 'sekretaris' && (
              <div className="rounded-2xl border border-teal-200 bg-teal-50/70 p-4 space-y-3">
                <div>
                  <h4 className="text-xs font-bold text-teal-950 uppercase tracking-wider">
                    Pengaturan Khusus Akun Sekretaris Kelas
                  </h4>
                  <p className="text-xs text-teal-800 mt-0.5">
                    Pilih kelas yang diampu dan aktifkan penguncian jika pilihan Tingkat &amp; Kelas harus dikunci setelah login.
                  </p>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div>
                    <label
                      htmlFor="sf-sek-grade"
                      className="block text-xs font-semibold text-teal-950 mb-1.5"
                    >
                      1. Tingkat Kelas
                    </label>
                    <select
                      id="sf-sek-grade"
                      value={staffGradeLevel}
                      onChange={(e) => {
                        const nextGrade = e.target.value;
                        setStaffGradeLevel(nextGrade);
                        if (
                          nextGrade &&
                          staffClassId &&
                          !classes.some(
                            (c) =>
                              c.id === staffClassId &&
                              (c.gradeLevel?.trim() || 'Lainnya') === nextGrade
                          )
                        ) {
                          setStaffClassId('');
                          setStaffLockSelection(false);
                        }
                      }}
                      className="w-full px-3 py-2 text-sm border border-teal-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-600"
                    >
                      <option value="">-- Pilih Tingkat Kelas --</option>
                      {staffGradeLevels.map((lvl) => (
                        <option key={lvl} value={lvl}>
                          {lvl}
                        </option>
                      ))}
                    </select>
                  </div>

                  <div>
                    <label
                      htmlFor="sf-sek-class"
                      className="block text-xs font-semibold text-teal-950 mb-1.5"
                    >
                      2. Kelas Akun Sekretaris
                    </label>
                    <select
                      id="sf-sek-class"
                      value={staffClassId}
                      onChange={(e) => {
                        const nextClsId = e.target.value;
                        setStaffClassId(nextClsId);
                        if (!nextClsId) {
                          setStaffLockSelection(false);
                        } else {
                          const clsObj = classes.find((c) => c.id === nextClsId);
                          if (clsObj?.gradeLevel?.trim()) {
                            setStaffGradeLevel(clsObj.gradeLevel.trim());
                          }
                          if (!staffClassId) {
                            setStaffLockSelection(true);
                          }
                        }
                      }}
                      className="w-full px-3 py-2 text-sm border border-teal-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-600"
                    >
                      <option value="">Semua Kelas (Bebas Pilih)</option>
                      {staffClassesByGrade.map((c) => (
                        <option key={c.id} value={c.id}>
                          {c.name}
                        </option>
                      ))}
                    </select>
                  </div>
                </div>

                <label
                  className={`flex items-start gap-3 p-3 rounded-xl border transition-colors ${
                    staffClassId
                      ? 'bg-white border-teal-200 cursor-pointer hover:bg-teal-50/40'
                      : 'bg-slate-50/80 border-slate-200 opacity-75 cursor-not-allowed'
                  }`}
                >
                  <input
                    type="checkbox"
                    checked={Boolean(staffClassId && staffLockSelection)}
                    disabled={!staffClassId}
                    onChange={(e) => setStaffLockSelection(e.target.checked)}
                    className="mt-0.5 w-4 h-4 rounded text-teal-600 focus:ring-teal-500 border-slate-300 cursor-pointer disabled:cursor-not-allowed"
                  />
                  <div>
                    <div className="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                      <Lock className="w-3.5 h-3.5 text-amber-600" />
                      <span>Kunci pilihan Tingkat &amp; Kelas saat login</span>
                    </div>
                    <p className="text-[11px] text-slate-600 mt-0.5">
                      {staffClassId
                        ? 'Jika dicentang, akun sekretaris kelas ini hanya bisa mengakses dan menginput data pada Tingkat & Kelas tersebut.'
                        : 'Pilih kelas spesifik di atas terlebih dahulu untuk mengaktifkan penguncian Tingkat & Kelas.'}
                    </p>
                  </div>
                </label>
              </div>
            )}

            {role !== 'admin' && (
              <div className="space-y-3.5 pt-3 border-t border-slate-100">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div className="flex items-center gap-2.5">
                    <span className="text-xs font-bold text-slate-800 uppercase tracking-wider">
                      Pilih Menu / Modul Yang Boleh Diakses
                    </span>
                    <span className="px-2 py-0.5 text-[11px] font-bold font-mono rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200">
                      {allowedMenus.length} / {AVAILABLE_MODULES.length} modul
                    </span>
                  </div>
                  <div className="flex flex-wrap items-center gap-2">
                    <button
                      type="button"
                      onClick={applyStaffDefaultPreset}
                      className="text-xs font-semibold text-teal-700 hover:text-teal-900 cursor-pointer"
                    >
                      {role === 'sekretaris' ? 'Default Sekretaris' : 'Default Guru'}
                    </button>
                    <span className="text-slate-300">|</span>
                    <button
                      type="button"
                      onClick={selectAllMenus}
                      className="text-xs font-semibold text-indigo-600 hover:text-indigo-800 cursor-pointer"
                    >
                      Pilih Semua
                    </button>
                    <span className="text-slate-300">|</span>
                    <button
                      type="button"
                      onClick={clearAllMenus}
                      className="text-xs font-semibold text-slate-500 hover:text-slate-700 cursor-pointer"
                    >
                      Hapus Semua
                    </button>
                  </div>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
                  {MODULE_GROUPS.map((group) => {
                    const selectedInGroup = group.items.filter((i) =>
                      allowedMenus.includes(i.key)
                    ).length;
                    const allGroupSelected = selectedInGroup === group.items.length;

                    return (
                      <div
                        key={group.id}
                        className="rounded-xl border border-slate-200 bg-slate-50/60 p-3 flex flex-col gap-2"
                      >
                        <div className="flex items-center justify-between gap-2 pb-1.5 border-b border-slate-200/80">
                          <div className="flex items-center gap-1.5 min-w-0">
                            <span className="text-xs font-bold text-slate-800 truncate">
                              {group.title}
                            </span>
                            <span className="text-[10px] font-mono font-semibold px-1.5 py-0.5 rounded bg-white border border-slate-200 text-slate-600 shrink-0">
                              {selectedInGroup}/{group.items.length}
                            </span>
                          </div>
                          <button
                            type="button"
                            onClick={() => toggleStaffGroupMenus(group)}
                            className="text-[11px] font-semibold text-indigo-600 hover:text-indigo-800 shrink-0 cursor-pointer"
                          >
                            {allGroupSelected ? 'Kosongkan' : 'Pilih Grup'}
                          </button>
                        </div>

                        <div className="space-y-1.5">
                          {group.items.map((mod) => {
                            const isLockedDashboard = mod.key === 'dashboard';
                            const checked = isLockedDashboard || allowedMenus.includes(mod.key);
                            return (
                              <label
                                key={mod.key}
                                className={`flex items-center justify-between gap-2 px-2.5 py-2 rounded-lg border transition-colors ${
                                  isLockedDashboard
                                    ? 'bg-indigo-100/80 border-indigo-300 text-indigo-950 font-semibold cursor-not-allowed'
                                    : checked
                                    ? 'bg-indigo-50/90 border-indigo-200 text-indigo-950 font-medium cursor-pointer'
                                    : 'bg-white border-slate-200/90 text-slate-600 hover:bg-slate-50 cursor-pointer'
                                }`}
                              >
                                <span className="flex items-center gap-2.5 min-w-0">
                                  <input
                                    type="checkbox"
                                    checked={checked}
                                    disabled={isLockedDashboard}
                                    onChange={() => toggleMenuPermission(mod.key)}
                                    className="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 border-slate-300 shrink-0 cursor-pointer disabled:opacity-80 disabled:cursor-not-allowed"
                                  />
                                  <span className="text-xs leading-tight">{mod.label}</span>
                                </span>
                                {isLockedDashboard && (
                                  <span className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-white/90 border border-indigo-200 text-[10px] font-bold text-indigo-700 shrink-0">
                                    <Lock className="w-2.5 h-2.5" />
                                    Terkunci
                                  </span>
                                )}
                              </label>
                            );
                          })}
                        </div>
                      </div>
                    );
                  })}
                </div>
              </div>
            )}

            <div className="flex items-center justify-end gap-3 pt-2">
              <button
                type="button"
                onClick={() => {
                  setShowForm(false);
                  setEditingId(null);
                }}
                className="px-4 py-2 text-sm font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors cursor-pointer"
              >
                Batal
              </button>
              <button
                type="submit"
                disabled={saving}
                className="px-4 py-2 text-sm font-semibold text-white bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 disabled:opacity-50 rounded-lg transition-colors cursor-pointer"
              >
                {saving ? 'Menyimpan...' : editingId ? 'Simpan Perubahan' : 'Simpan Akun'}
              </button>
            </div>
          </div>
        </form>
      )}

      <div className="bg-white border border-indigo-100 rounded-2xl overflow-hidden shadow-xs">
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-indigo-100 bg-gradient-to-r from-indigo-50/90 to-violet-50/60 text-left text-xs font-semibold text-indigo-950">
                <th className="py-3.5 px-6 w-14">No</th>
                <th className="py-3.5 px-4">Username</th>
                <th className="py-3.5 px-4">Nama Lengkap</th>
                <th className="py-3.5 px-4">Peran &amp; Akses</th>
                <th className="py-3.5 px-4 font-mono">Sandi / Password</th>
                <th className="py-3.5 px-6 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {staffUsers.map((usr, idx) => {
                const isSelf = usr.id === currentUserId;
                const isConfirmingDelete = confirmDeleteId === usr.id;

                return (
                  <tr
                    key={usr.id}
                    className={`transition-colors ${
                      editingId === usr.id
                        ? 'bg-indigo-50/60'
                        : 'hover:bg-indigo-50/35'
                    }`}
                  >
                    <td className="py-4 px-6 font-mono tabular-nums text-slate-500">
                      {idx + 1}
                    </td>
                    <td className="py-4 px-4 font-mono font-medium text-indigo-900">
                      {usr.username}
                      {isSelf && (
                        <span className="ml-2 text-[10px] font-sans font-semibold text-indigo-700 bg-indigo-100 px-1.5 py-0.5 rounded">
                          Aktif
                        </span>
                      )}
                    </td>
                    <td className="py-4 px-4 font-semibold text-slate-900">
                      {usr.name}
                    </td>
                    <td className="py-4 px-4">
                      <div className="space-y-1.5">
                        {(() => {
                          const assignedClass =
                            usr.role === 'sekretaris' && usr.classId
                              ? classes.find((c) => c.id === usr.classId)
                              : undefined;
                          return (
                            <>
                              <div className="flex flex-wrap items-center gap-1.5">
                                <span
                                  className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold ${
                                    usr.role === 'admin'
                                      ? 'bg-rose-50 text-rose-700 border border-rose-200'
                                      : usr.role === 'guru'
                                      ? 'bg-sky-50 text-sky-700 border border-sky-200'
                                      : 'bg-teal-50 text-teal-700 border border-teal-200'
                                  }`}
                                >
                                  <Shield className="w-3.5 h-3.5" />
                                  {usr.role === 'admin'
                                    ? 'Admin (Akses Penuh)'
                                    : usr.role === 'guru'
                                    ? 'Guru'
                                    : assignedClass
                                    ? `Sekretaris Kelas · ${assignedClass.name}`
                                    : 'Sekretaris Kelas (Semua Kelas)'}
                                </span>
                                {usr.role === 'sekretaris' && assignedClass && (
                                  usr.lockLoginSelection ? (
                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                      <Lock className="w-2.5 h-2.5" />
                                      Tingkat &amp; Kelas Terkunci
                                    </span>
                                  ) : (
                                    <span className="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-medium bg-slate-100 text-slate-600 border border-slate-200">
                                      Pilihan Fleksibel
                                    </span>
                                  )
                                )}
                              </div>
                              {usr.role !== 'admin' && (() => {
                                const hasCustom = Boolean(
                                  usr.allowedMenus && usr.allowedMenus.length > 0
                                );
                                const normalizedList = hasCustom
                                  ? normalizeAllowedMenuSelection(usr.allowedMenus, true)
                                  : [];
                                return (
                                  <div className="text-[11px] text-slate-500 font-medium">
                                    {normalizedList.length > 0
                                      ? `${normalizedList.length} dari ${AVAILABLE_MODULES.length} modul diizinkan`
                                      : 'Semua modul diizinkan'}
                                  </div>
                                );
                              })()}
                            </>
                          );
                        })()}
                      </div>
                    </td>
                    <td className="py-4 px-4 font-mono text-xs font-semibold text-slate-700">
                      {usr.password || 'admin'}
                    </td>
                    <td className="py-4 px-6 text-right">
                      {isConfirmingDelete ? (
                        <div className="inline-flex items-center justify-end gap-1.5">
                          <button
                            type="button"
                            disabled={deletingId === usr.id}
                            onClick={() => void handleConfirmDelete(usr)}
                            className="px-2.5 py-1 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-md transition-colors cursor-pointer"
                          >
                            {deletingId === usr.id ? 'Menghapus...' : 'Ya, Hapus'}
                          </button>
                          <button
                            type="button"
                            disabled={deletingId === usr.id}
                            onClick={() => setConfirmDeleteId(null)}
                            className="px-2.5 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-md transition-colors cursor-pointer"
                          >
                            Batal
                          </button>
                        </div>
                      ) : (
                        <div className="inline-flex items-center justify-end gap-1.5">
                          <button
                            type="button"
                            onClick={() => openEdit(usr)}
                            title="Edit Akun & Akses"
                            className="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-md transition-colors cursor-pointer"
                          >
                            <Edit3 className="w-3.5 h-3.5" />
                            Edit
                          </button>
                          {!isSelf && (
                            <button
                              type="button"
                              onClick={() => {
                                setListError('');
                                setConfirmDeleteId(usr.id);
                              }}
                              title="Hapus Akun"
                              className="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 rounded-md transition-colors cursor-pointer"
                            >
                              <Trash2 className="w-3.5 h-3.5" />
                              Hapus
                            </button>
                          )}
                        </div>
                      )}
                    </td>
                  </tr>
                );
              })}
              {staffUsers.length === 0 && (
                <tr>
                  <td colSpan={6} className="py-12 text-center text-sm text-slate-500">
                    Belum ada akun pengelola atau pengajar terdaftar.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* BAGIAN 2: PENGATURAN TAMPILAN LOGIN PAGE */}
      <form
        onSubmit={handleSaveLoginSettings}
        className="bg-white border border-indigo-100 rounded-2xl overflow-hidden shadow-xs"
      >
        <div className="h-1.5 w-full bg-gradient-to-r from-indigo-500 via-teal-500 to-emerald-500" />
        <div className="p-6 space-y-5">
          <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
            <div className="flex items-center gap-3">
              <div className="w-10 h-10 rounded-xl bg-indigo-50 border border-indigo-100 text-indigo-600 flex items-center justify-center shrink-0">
                <SlidersHorizontal className="w-5 h-5" />
              </div>
              <div>
                <h3 className="text-base font-bold text-slate-900">
                  Pengaturan Nama Header, Tampilan Login &amp; Logo
                </h3>
                <p className="text-xs text-slate-500">
                  Atur nama di atas menu Dashboard (header sidebar), logo sekolah, background login, dan transparansi.
                </p>
              </div>
            </div>
            <button
              type="button"
              onClick={() => {
                setLoginDraft(createDefaultLoginSettings());
                setLoginSettingsError('');
                setLoginSettingsNotice('');
              }}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer"
            >
              <RotateCcw className="w-3.5 h-3.5" />
              Reset Default
            </button>
          </div>

          {loginSettingsNotice && (
            <div className="flex items-center gap-2 text-xs font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-2.5">
              <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
              <span>{loginSettingsNotice}</span>
            </div>
          )}
          {loginSettingsError && (
            <div className="text-xs font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-4 py-2.5">
              {loginSettingsError}
            </div>
          )}

          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                Nama di Atas Menu Dashboard
              </label>
              <input
                type="text"
                required
                value={loginDraft.appName || 'RuangKelas'}
                onChange={(e) => setLoginDraft((p) => ({ ...p, appName: e.target.value }))}
                className="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-600 font-bold text-indigo-900"
              />
              <p className="text-[11px] text-slate-500 mt-1">
                Mengubah nama &quot;RuangKelas&quot; di pojok kiri atas (tepat di atas menu Dashboard).
              </p>
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                Nama Sekolah di Halaman Login
              </label>
              <input
                type="text"
                required
                value={loginDraft.schoolName}
                onChange={(e) => setLoginDraft((p) => ({ ...p, schoolName: e.target.value }))}
                className="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-600"
              />
            </div>
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                Subjudul / Tagline Login
              </label>
              <input
                type="text"
                value={loginDraft.schoolTagline}
                onChange={(e) => setLoginDraft((p) => ({ ...p, schoolTagline: e.target.value }))}
                className="w-full px-3 py-2 text-sm border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-600"
              />
            </div>
          </div>

          {/* Slider Transparansi Background 1-100% */}
          <div className="p-4 rounded-2xl bg-indigo-50/70 border border-indigo-200/70 space-y-2.5">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div>
                <label className="block text-xs font-bold text-indigo-950">
                  Transparansi Background Login (1% – 100%)
                </label>
                <p className="text-[11px] text-slate-600">
                  Geser dari 1% (hampir solid) hingga 100% (transparan penuh). Kejelasan gambar saat ini:{' '}
                  <strong className="font-mono">{100 - previewTransparency}%</strong>
                </p>
              </div>
              <div className="flex items-center gap-1.5">
                <input
                  type="number"
                  min={1}
                  max={100}
                  value={loginDraft.backgroundOpacity}
                  onChange={(e) => {
                    const val = Math.max(1, Math.min(100, Math.round(Number(e.target.value) || 1)));
                    setLoginDraft((p) => ({ ...p, backgroundOpacity: val }));
                  }}
                  className="w-16 px-2.5 py-1.5 text-xs font-mono font-bold text-center border border-indigo-300 rounded-lg bg-white"
                />
                <span className="text-xs font-bold text-indigo-900">%</span>
              </div>
            </div>
            <input
              type="range"
              min={1}
              max={100}
              value={loginDraft.backgroundOpacity}
              onChange={(e) =>
                setLoginDraft((p) => ({ ...p, backgroundOpacity: Number(e.target.value) }))
              }
              className="w-full accent-indigo-600 cursor-pointer"
            />
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
            {/* Logo Website (Header Sidebar & Favicon Tab Browser) */}
            <div className="p-4 rounded-2xl border border-indigo-200/80 bg-indigo-50/40 space-y-3">
              <div className="flex items-center justify-between">
                <div>
                  <span className="text-xs font-bold text-slate-800 block">Logo Website</span>
                  <span className="text-[10px] text-slate-500">Header Sidebar &amp; Ikon Tab Browser</span>
                </div>
                {loginDraft.websiteLogoUrl && (
                  <button
                    type="button"
                    onClick={() => setLoginDraft((p) => ({ ...p, websiteLogoUrl: '' }))}
                    className="inline-flex items-center gap-1 text-[11px] font-semibold text-rose-600 hover:text-rose-700 cursor-pointer"
                  >
                    <Trash2 className="w-3 h-3" />
                    Hapus
                  </button>
                )}
              </div>
              <div className="h-28 rounded-xl bg-white border border-slate-200 flex items-center justify-center p-2 overflow-hidden">
                {loginDraft.websiteLogoUrl ? (
                  <img
                    src={resolveMediaAssetUrl(loginDraft.websiteLogoUrl)}
                    alt="Logo website"
                    className="max-h-full max-w-full object-contain"
                  />
                ) : (
                  <span className="text-xs text-slate-400 text-center px-2">
                    Belum ada logo website
                  </span>
                )}
              </div>
              <div>
                <input
                  type="text"
                  value={loginDraft.websiteLogoUrl || ''}
                  onChange={(e) =>
                    setLoginDraft((p) => ({ ...p, websiteLogoUrl: e.target.value }))
                  }
                  placeholder="URL / path logo website (opsional)"
                  aria-label="Input URL Logo Website"
                  className="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-indigo-600 font-mono"
                />
              </div>
              <input
                ref={websiteLogoInputRef}
                type="file"
                accept="image/png,image/jpeg,image/webp,image/gif"
                onChange={handleAdminWebsiteLogoUpload}
                className="hidden"
              />
              <div className="space-y-2">
                <button
                  type="button"
                  onClick={() => openMediaModal('websiteLogo')}
                  className="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-indigo-900 bg-white hover:bg-indigo-50 border border-indigo-200 rounded-xl cursor-pointer shadow-2xs"
                >
                  <FolderOpen className="w-3.5 h-3.5 text-indigo-600" />
                  Pilih dari Folder Tersimpan
                </button>
                <button
                  type="button"
                  onClick={() => websiteLogoInputRef.current?.click()}
                  className="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-xl cursor-pointer"
                >
                  <ImagePlus className="w-3.5 h-3.5" />
                  Unggah Logo Website
                </button>
              </div>
            </div>

            {/* Logo Sekolah */}
            <div className="p-4 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-3">
              <div className="flex items-center justify-between">
                <div>
                  <span className="text-xs font-bold text-slate-800 block">Logo Sekolah</span>
                  <span className="text-[10px] text-slate-500">Tampil pada Kartu Halaman Login</span>
                </div>
                {loginDraft.logoUrl && (
                  <button
                    type="button"
                    onClick={() => setLoginDraft((p) => ({ ...p, logoUrl: '' }))}
                    className="inline-flex items-center gap-1 text-[11px] font-semibold text-rose-600 hover:text-rose-700 cursor-pointer"
                  >
                    <Trash2 className="w-3 h-3" />
                    Hapus
                  </button>
                )}
              </div>
              <div className="h-28 rounded-xl bg-white border border-slate-200 flex items-center justify-center p-2 overflow-hidden">
                {loginDraft.logoUrl ? (
                  <img
                    src={resolveMediaAssetUrl(loginDraft.logoUrl)}
                    alt="Logo sekolah"
                    className="max-h-full max-w-full object-contain"
                  />
                ) : (
                  <span className="text-xs text-slate-400">Menggunakan ikon default</span>
                )}
              </div>
              <input
                ref={logoInputRef}
                type="file"
                accept="image/png,image/jpeg,image/webp,image/gif"
                onChange={handleAdminLogoUpload}
                className="hidden"
              />
              <div className="space-y-2">
                <button
                  type="button"
                  onClick={() => openMediaModal('logo')}
                  className="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-indigo-900 bg-white hover:bg-indigo-50 border border-indigo-200 rounded-xl cursor-pointer shadow-2xs"
                >
                  <FolderOpen className="w-3.5 h-3.5 text-indigo-600" />
                  Pilih dari Folder Tersimpan
                </button>
                <button
                  type="button"
                  onClick={() => logoInputRef.current?.click()}
                  className="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-xl cursor-pointer"
                >
                  <ImagePlus className="w-3.5 h-3.5" />
                  Unggah Logo Sekolah
                </button>
              </div>
            </div>

            {/* Background Login */}
            <div className="p-4 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-3">
              <div className="flex items-center justify-between">
                <div>
                  <span className="text-xs font-bold text-slate-800 block">Background Login</span>
                  <span className="text-[10px] text-slate-500">Gambar Latar Halaman Masuk</span>
                </div>
                {loginDraft.backgroundUrl && (
                  <button
                    type="button"
                    onClick={() => setLoginDraft((p) => ({ ...p, backgroundUrl: '' }))}
                    className="inline-flex items-center gap-1 text-[11px] font-semibold text-rose-600 hover:text-rose-700 cursor-pointer"
                  >
                    <Trash2 className="w-3 h-3" />
                    Hapus
                  </button>
                )}
              </div>
              <div className="h-28 rounded-xl bg-gradient-to-br from-sky-50 via-indigo-50 to-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center">
                {loginDraft.backgroundUrl ? (
                  <img
                    src={resolveMediaAssetUrl(loginDraft.backgroundUrl)}
                    alt="Background login"
                    className="w-full h-full object-cover"
                  />
                ) : (
                  <span className="text-xs text-slate-500">Tanpa gambar latar</span>
                )}
              </div>
              <input
                ref={bgInputRef}
                type="file"
                accept="image/png,image/jpeg,image/webp,image/gif"
                onChange={handleAdminBgUpload}
                className="hidden"
              />
              <div className="space-y-2">
                <button
                  type="button"
                  onClick={() => openMediaModal('background')}
                  className="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-teal-900 bg-white hover:bg-teal-50 border border-teal-200 rounded-xl cursor-pointer shadow-2xs"
                >
                  <FolderOpen className="w-3.5 h-3.5 text-teal-600" />
                  Pilih dari Folder Tersimpan
                </button>
                <button
                  type="button"
                  onClick={() => bgInputRef.current?.click()}
                  className="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-teal-700 bg-teal-50 hover:bg-teal-100 border border-teal-200 rounded-xl cursor-pointer"
                >
                  <ImagePlus className="w-3.5 h-3.5" />
                  Unggah Background Baru
                </button>
              </div>
            </div>

            {/* Live Preview Login Page & Header Website */}
            <div className="p-4 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-3 flex flex-col justify-between">
              <div className="space-y-2.5">
                <span className="block text-xs font-bold text-slate-800">
                  Pratinjau Langsung ({previewTransparency}% Transparan)
                </span>
                {/* Mini Website Header Preview */}
                <div className="rounded-lg bg-white border border-indigo-100 px-2.5 py-1.5 flex items-center gap-2">
                  {loginDraft.websiteLogoUrl ? (
                    <img
                      src={resolveMediaAssetUrl(loginDraft.websiteLogoUrl)}
                      alt="Pratinjau logo website"
                      className="w-5 h-5 rounded object-contain shrink-0"
                    />
                  ) : (
                    <div className="w-5 h-5 rounded bg-indigo-50 border border-indigo-100 flex items-center justify-center shrink-0">
                      <Shield className="w-3 h-3 text-indigo-400" />
                    </div>
                  )}
                  <span className="text-[11px] font-extrabold text-indigo-800 truncate">
                    {loginDraft.appName || 'RuangKelas'}
                  </span>
                </div>
                <div className="relative h-24 rounded-xl bg-gradient-to-br from-sky-50 via-indigo-50 to-teal-50 overflow-hidden border border-indigo-200 flex flex-col items-center justify-center p-2.5 text-center">
                  {loginDraft.backgroundUrl && (
                    <img
                      src={resolveMediaAssetUrl(loginDraft.backgroundUrl)}
                      alt="Pratinjau background"
                      className="absolute inset-0 w-full h-full object-cover pointer-events-none"
                      style={{ opacity: previewBgOpacity }}
                    />
                  )}
                  <div className="relative z-10 flex flex-col items-center gap-1">
                    <div className="w-8 h-8 rounded-lg bg-white/95 p-1 shadow flex items-center justify-center overflow-hidden">
                      {loginDraft.logoUrl ? (
                        <img
                          src={resolveMediaAssetUrl(loginDraft.logoUrl)}
                          alt="Pratinjau logo"
                          className="w-full h-full object-contain"
                        />
                      ) : (
                        <Shield className="w-4 h-4 text-indigo-600" />
                      )}
                    </div>
                    <div className="px-2 py-0.5 rounded bg-white/90 border border-indigo-100 text-[10px] font-bold text-slate-900 truncate max-w-[160px]">
                      {loginDraft.schoolName}
                    </div>
                  </div>
                </div>
              </div>
              <button
                type="submit"
                disabled={savingLoginSettings}
                className="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 disabled:opacity-50 rounded-xl cursor-pointer"
              >
                <Save className="w-3.5 h-3.5" />
                {savingLoginSettings ? 'Menyimpan...' : 'Simpan Tampilan & Logo'}
              </button>
            </div>
          </div>
        </div>
      </form>

      {/* BAGIAN 3: AKUN PORTAL PESERTA DIDIK (TERPISAH DI BAWAH PENGATURAN TAMPILAN LOGIN PAGE) */}
      <div className="bg-white border border-teal-200/80 rounded-2xl overflow-hidden shadow-xs">
        <div className="h-1.5 w-full bg-gradient-to-r from-emerald-500 via-teal-500 to-cyan-500" />
        <div className="p-6 space-y-5">
          <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-100 pb-4">
            <div className="flex items-center gap-3">
              <div className="w-10 h-10 rounded-xl bg-teal-50 border border-teal-200 text-teal-600 flex items-center justify-center shrink-0">
                <GraduationCap className="w-5 h-5" />
              </div>
              <div>
                <h3 className="text-base font-bold text-slate-900">
                  Akun Portal Peserta Didik
                </h3>
                <p className="text-xs text-slate-500">
                  Pengaturan akun, kata sandi, dan hak akses modul khusus untuk Portal Peserta Didik di halaman login.
                </p>
              </div>
            </div>
            <button
              type="button"
              onClick={openAddStudentPortal}
              className="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer shrink-0"
            >
              <Plus className="w-4 h-4" />
              Tambah Akun Portal Siswa
            </button>
          </div>

          {studentPortalNotice && (
            <div className="flex items-center gap-2 text-xs font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-2.5">
              <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
              <span>{studentPortalNotice}</span>
            </div>
          )}

          {studentListError && (
            <div className="text-xs font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-4 py-2.5">
              {studentListError}
            </div>
          )}

          {showStudentForm && (
            <form
              ref={studentFormRef}
              onSubmit={handleSubmitStudentPortal}
              className="bg-teal-50/40 border border-teal-200 rounded-2xl p-5 space-y-4"
            >
              <div className="flex items-center justify-between border-b border-teal-200/70 pb-3">
                <h4 className="text-sm font-bold text-teal-950">
                  {editingStudentUserId
                    ? `Edit Akun Portal Peserta Didik: ${studentPortalUsername || studentPortalName}`
                    : 'Tambah Akun Portal Peserta Didik'}
                </h4>
                <button
                  type="button"
                  onClick={() => {
                    setShowStudentForm(false);
                    setEditingStudentUserId(null);
                  }}
                  className="text-xs font-medium text-slate-500 hover:text-slate-800 cursor-pointer"
                >
                  Tutup
                </button>
              </div>

              {studentPortalError && (
                <div className="text-xs font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-4 py-2.5">
                  {studentPortalError}
                </div>
              )}

              <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    Username / Kode Portal
                  </label>
                  <input
                    type="text"
                    required
                    placeholder="Contoh: siswa atau siswa_xa"
                    value={studentPortalUsername}
                    onChange={(e) => setStudentPortalUsername(e.target.value)}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white font-mono focus:outline-none focus:ring-2 focus:ring-teal-600"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    Sandi / Password
                  </label>
                  <input
                    type="text"
                    required
                    placeholder="Sandi login portal siswa"
                    value={studentPortalPassword}
                    onChange={(e) => setStudentPortalPassword(e.target.value)}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white font-mono focus:outline-none focus:ring-2 focus:ring-teal-600"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    Label / Nama Akun Portal
                  </label>
                  <input
                    type="text"
                    required
                    placeholder="Contoh: Portal Peserta Didik"
                    value={studentPortalName}
                    onChange={(e) => setStudentPortalName(e.target.value)}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-teal-600"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    Cakupan Kelas
                  </label>
                  <select
                    value={studentPortalClassId}
                    onChange={(e) => handleStudentPortalClassChange(e.target.value)}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-teal-600"
                  >
                    <option value="">Semua Kelas</option>
                    {classes.map((cls) => (
                      <option key={cls.id} value={cls.id}>
                        {cls.name} ({cls.gradeLevel})
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                    Peserta Didik Tertentu <span className="font-normal text-slate-400">(opsional)</span>
                  </label>
                  <select
                    value={studentPortalStudentId}
                    onChange={(e) => handleStudentPortalStudentSelect(e.target.value)}
                    className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-teal-600"
                  >
                    <option value="">Semua Siswa (Akun Bersama)</option>
                    {filteredPortalStudents.map((stu) => (
                      <option key={stu.id} value={stu.id}>
                        {stu.name} ({stu.nis})
                      </option>
                    ))}
                  </select>
                </div>
              </div>

              <label
                className={`flex items-start gap-3 p-3.5 rounded-xl border transition-colors cursor-pointer ${
                  studentPortalLockLogin
                    ? 'bg-amber-50/90 border-amber-300 text-amber-950'
                    : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50'
                }`}
              >
                <input
                  type="checkbox"
                  checked={studentPortalLockLogin}
                  onChange={(e) => setStudentPortalLockLogin(e.target.checked)}
                  className="mt-0.5 w-4 h-4 rounded text-amber-600 focus:ring-amber-500 border-slate-300 shrink-0 cursor-pointer"
                />
                <div className="min-w-0 flex-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="inline-flex items-center gap-1.5 text-xs font-bold">
                      <Lock className="w-3.5 h-3.5 text-amber-600 shrink-0" />
                      Kunci Pilihan Menu Login (Tingkat, Kelas &amp; Nama Siswa)
                    </span>
                    <span
                      className={`px-2 py-0.5 text-[10px] font-bold rounded-md border ${
                        studentPortalLockLogin
                          ? 'bg-amber-100 text-amber-800 border-amber-300'
                          : 'bg-slate-100 text-slate-600 border-slate-200'
                      }`}
                    >
                      {studentPortalLockLogin ? 'Terkunci Saat Masuk' : 'Fleksibel (Bebas Pilih)'}
                    </span>
                  </div>
                  <p className="text-[11px] text-slate-600 mt-1 leading-relaxed">
                    Jika diaktifkan, pilihan <strong>Kelas Tingkat</strong>, <strong>Kelas</strong>, dan <strong>Nama Peserta Didik</strong> (jika dipilih) di halaman login akan dikunci otomatis setelah masuk sehingga user tidak dapat mengganti kelas atau identitas siswa lain di dalam aplikasi.
                  </p>
                </div>
              </label>

              <div className="space-y-3.5 pt-3 border-t border-teal-200/70">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div className="flex items-center gap-2.5">
                    <span className="text-xs font-bold text-teal-950 uppercase tracking-wider">
                      Modul Portal Peserta Didik Yang Diizinkan
                    </span>
                    <span className="px-2 py-0.5 text-[11px] font-bold font-mono rounded-md bg-white text-teal-800 border border-teal-200">
                      {studentPortalMenus.length} / {AVAILABLE_MODULES.length} modul
                    </span>
                  </div>
                  <div className="flex flex-wrap items-center gap-2">
                    <button
                      type="button"
                      onClick={() => setStudentPortalMenus([...SISWA_DEFAULT_MENUS])}
                      className="text-xs font-semibold text-emerald-700 hover:text-emerald-900 cursor-pointer"
                    >
                      Default Siswa
                    </button>
                    <span className="text-slate-300">|</span>
                    <button
                      type="button"
                      onClick={() => setStudentPortalMenus([...ALL_MODULE_KEYS])}
                      className="text-xs font-semibold text-teal-700 hover:text-teal-900 cursor-pointer"
                    >
                      Pilih Semua
                    </button>
                    <span className="text-slate-300">|</span>
                    <button
                      type="button"
                      onClick={() => setStudentPortalMenus(['dashboard'])}
                      className="text-xs font-semibold text-slate-500 hover:text-slate-700 cursor-pointer"
                    >
                      Hapus Semua
                    </button>
                  </div>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
                  {MODULE_GROUPS.map((group) => {
                    const selectedInGroup = group.items.filter((i) =>
                      i.key === 'dashboard' || studentPortalMenus.includes(i.key)
                    ).length;
                    const allGroupSelected = selectedInGroup === group.items.length;

                    return (
                      <div
                        key={group.id}
                        className="rounded-xl border border-teal-200/80 bg-white/90 p-3 flex flex-col gap-2"
                      >
                        <div className="flex items-center justify-between gap-2 pb-1.5 border-b border-teal-100">
                          <div className="flex items-center gap-1.5 min-w-0">
                            <span className="text-xs font-bold text-teal-950 truncate">
                              {group.title}
                            </span>
                            <span className="text-[10px] font-mono font-semibold px-1.5 py-0.5 rounded bg-teal-50 border border-teal-200 text-teal-700 shrink-0">
                              {selectedInGroup}/{group.items.length}
                            </span>
                          </div>
                          <button
                            type="button"
                            onClick={() => togglePortalGroupMenus(group)}
                            className="text-[11px] font-semibold text-teal-700 hover:text-teal-900 shrink-0 cursor-pointer"
                          >
                            {allGroupSelected ? 'Kosongkan' : 'Pilih Grup'}
                          </button>
                        </div>

                        <div className="space-y-1.5">
                          {group.items.map((mod) => {
                            const isLockedDashboard = mod.key === 'dashboard';
                            const checked =
                              isLockedDashboard || studentPortalMenus.includes(mod.key);
                            return (
                              <label
                                key={mod.key}
                                className={`flex items-center justify-between gap-2 px-2.5 py-2 rounded-lg border transition-colors ${
                                  isLockedDashboard
                                    ? 'bg-teal-100/80 border-teal-300 text-teal-950 font-semibold cursor-not-allowed'
                                    : checked
                                    ? 'bg-teal-50/90 border-teal-300 text-teal-950 font-medium cursor-pointer'
                                    : 'bg-white border-slate-200/90 text-slate-600 hover:bg-slate-50 cursor-pointer'
                                }`}
                              >
                                <span className="flex items-center gap-2.5 min-w-0">
                                  <input
                                    type="checkbox"
                                    checked={checked}
                                    disabled={isLockedDashboard}
                                    onChange={() => toggleStudentPortalMenu(mod.key)}
                                    className="w-4 h-4 rounded text-teal-600 focus:ring-teal-500 border-slate-300 shrink-0 cursor-pointer disabled:opacity-80 disabled:cursor-not-allowed"
                                  />
                                  <span className="text-xs leading-tight">{mod.label}</span>
                                </span>
                                {isLockedDashboard && (
                                  <span className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-white/90 border border-teal-200 text-[10px] font-bold text-teal-700 shrink-0">
                                    <Lock className="w-2.5 h-2.5" />
                                    Terkunci
                                  </span>
                                )}
                              </label>
                            );
                          })}
                        </div>
                      </div>
                    );
                  })}
                </div>
              </div>

              <div className="flex items-center justify-between gap-3 pt-2">
                <span className="text-[11px] text-teal-800 font-medium">
                  Menu Dashboard terkunci aktif sebagai halaman awal login; kata sandi diperlukan saat masuk ke Portal Peserta Didik.
                </span>
                <div className="flex items-center gap-2 shrink-0">
                  <button
                    type="button"
                    onClick={() => {
                      setShowStudentForm(false);
                      setEditingStudentUserId(null);
                    }}
                    className="px-4 py-2 text-xs font-medium text-slate-700 bg-white border border-slate-200 hover:bg-slate-100 rounded-lg transition-colors cursor-pointer"
                  >
                    Batal
                  </button>
                  <button
                    type="submit"
                    disabled={savingStudentPortal}
                    className="px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 disabled:opacity-50 rounded-lg transition-colors cursor-pointer"
                  >
                    {savingStudentPortal
                      ? 'Menyimpan...'
                      : editingStudentUserId
                      ? 'Simpan Perubahan'
                      : 'Simpan Akun Portal'}
                  </button>
                </div>
              </div>
            </form>
          )}

          <div className="border border-teal-100 rounded-xl overflow-hidden">
            <div className="overflow-x-auto overflow-y-auto overscroll-contain portal-online-scroll max-h-[620px]">
              <table className="w-full text-sm">
                <thead className="sticky top-0 z-10 bg-emerald-50 shadow-[inset_0_-1px_0_0_#99f6e4]">
                  <tr className="text-left text-xs font-semibold text-teal-950">
                    <th className="py-3 px-5 w-14">No</th>
                    <th className="py-3 px-4">Username Portal</th>
                    <th className="py-3 px-4">Label / Nama Akun</th>
                    <th className="py-3 px-4">Cakupan Kelas &amp; Siswa</th>
                    <th className="py-3 px-4">Modul Diizinkan</th>
                    <th className="py-3 px-4 font-mono">Sandi / Password</th>
                    <th className="py-3 px-5 text-right">Aksi</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {studentPortalUsers.map((usr, idx) => {
                    const assignedClass = usr.classId
                      ? classes.find((c) => c.id === usr.classId)?.name
                      : undefined;
                    const assignedStudent = usr.studentId
                      ? students.find((s) => s.id === usr.studentId)
                      : undefined;
                    const isConfirming = confirmDeleteStudentUserId === usr.id;
                    const activeMenus =
                      usr.allowedMenus && usr.allowedMenus.length > 0
                        ? normalizeAllowedMenuSelection(usr.allowedMenus, true)
                        : SISWA_DEFAULT_MENUS;
                    const allowedLabels = activeMenus
                      .map((k) => AVAILABLE_MODULES.find((m) => m.key === k)?.label)
                      .filter((lbl): lbl is string => Boolean(lbl));

                    return (
                      <tr
                        key={usr.id}
                        className={`transition-colors ${
                          editingStudentUserId === usr.id
                            ? 'bg-teal-50/70'
                            : 'hover:bg-teal-50/35'
                        }`}
                      >
                        <td className="py-3 px-5 font-mono tabular-nums text-slate-500">
                          {idx + 1}
                        </td>
                        <td className="py-3 px-4 font-mono font-medium text-teal-900">
                          {usr.username}
                        </td>
                        <td className="py-3 px-4 font-semibold text-slate-900">
                          {usr.name}
                        </td>
                        <td className="py-3 px-4">
                          <div className="flex flex-col items-start gap-1.5">
                            <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
                              <GraduationCap className="w-3.5 h-3.5" />
                              {assignedStudent
                                ? `${assignedStudent.name} (${assignedClass || 'Kelas'})`
                                : assignedClass
                                ? `Kelas ${assignedClass}`
                                : 'Semua Kelas'}
                            </span>
                            {usr.lockLoginSelection ? (
                              <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                <Lock className="w-2.5 h-2.5" />
                                Pilihan Login Terkunci
                              </span>
                            ) : (
                              <span className="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-medium bg-slate-100 text-slate-600 border border-slate-200">
                                Pilihan Fleksibel
                              </span>
                            )}
                          </div>
                        </td>
                        <td className="py-3 px-4">
                          <div className="space-y-1">
                            <div className="text-xs font-semibold text-teal-900">
                              {activeMenus.length} dari {AVAILABLE_MODULES.length} modul diizinkan
                            </div>
                            <div className="flex flex-wrap gap-1">
                              {allowedLabels.slice(0, 3).map((lbl) => (
                                <span
                                  key={lbl}
                                  className="inline-block px-2 py-0.5 text-[11px] font-medium bg-slate-100 text-slate-700 rounded-md"
                                >
                                  {lbl}
                                </span>
                              ))}
                              {allowedLabels.length > 3 && (
                                <span className="inline-block px-2 py-0.5 text-[11px] font-medium bg-teal-50 text-teal-700 rounded-md">
                                  +{allowedLabels.length - 3} lainnya
                                </span>
                              )}
                            </div>
                          </div>
                        </td>
                        <td className="py-3 px-4 font-mono text-xs font-semibold text-slate-700">
                          {usr.password ? (
                            usr.password
                          ) : (
                            <span className="text-slate-400 italic font-sans font-normal">
                              Tanpa sandi
                            </span>
                          )}
                        </td>
                        <td className="py-3 px-5 text-right">
                          {isConfirming ? (
                            <div className="inline-flex items-center justify-end gap-1.5">
                              <button
                                type="button"
                                disabled={deletingStudentUserId === usr.id}
                                onClick={() => void handleConfirmDeleteStudentPortal(usr)}
                                className="px-2.5 py-1 text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-md transition-colors cursor-pointer"
                              >
                                {deletingStudentUserId === usr.id ? 'Menghapus...' : 'Ya, Hapus'}
                              </button>
                              <button
                                type="button"
                                disabled={deletingStudentUserId === usr.id}
                                onClick={() => setConfirmDeleteStudentUserId(null)}
                                className="px-2.5 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-md transition-colors cursor-pointer"
                              >
                                Batal
                              </button>
                            </div>
                          ) : (
                            <div className="inline-flex items-center justify-end gap-1.5">
                              <button
                                type="button"
                                onClick={() => openEditStudentPortal(usr)}
                                title="Edit Akun Portal Siswa"
                                className="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-teal-700 bg-teal-50 hover:bg-teal-100 rounded-md transition-colors cursor-pointer"
                              >
                                <Edit3 className="w-3.5 h-3.5" />
                                Edit
                              </button>
                              <button
                                type="button"
                                onClick={() => {
                                  setStudentListError('');
                                  setConfirmDeleteStudentUserId(usr.id);
                                }}
                                title="Hapus Akun Portal Siswa"
                                className="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 rounded-md transition-colors cursor-pointer"
                              >
                                <Trash2 className="w-3.5 h-3.5" />
                                Hapus
                              </button>
                            </div>
                          )}
                        </td>
                      </tr>
                    );
                  })}
                  {studentPortalUsers.length === 0 && (
                    <tr>
                      <td colSpan={7} className="py-8 px-4 text-center text-xs text-slate-500">
                        Belum ada akun Portal Peserta Didik khusus yang dibuat. Secara default sebelum akun dibuat, Portal Peserta Didik di halaman login dapat diakses dengan menu awal <strong>Dashboard</strong>, <strong>Cetak Rapor STS</strong>, <strong>Input Nilai TKA</strong>, dan <strong>Ruang Curhat</strong>. Klik <strong>Tambah Akun Portal Siswa</strong> untuk membuat akun portal dengan kata sandi serta mengatur hak akses per kelas atau umum.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
            {studentPortalUsers.length > 8 && (
              <div className="px-5 py-2.5 bg-emerald-50/70 border-t border-teal-100 flex flex-wrap items-center justify-between gap-2 text-xs text-teal-900">
                <span>Menampilkan maksimal 1–8 akun per tampilan tabel</span>
                <span className="font-medium text-teal-700">
                  Gulir tabel ke bawah untuk melihat total {studentPortalUsers.length} akun
                </span>
              </div>
            )}
          </div>
        </div>
      </div>

      {/* BAGIAN 4: PENGATURAN BACKGROUND & TRANSPARANSI SEMUA TAMPILAN (DI BAWAH AKUN PORTAL PESERTA DIDIK) */}
      <form
        onSubmit={handleSaveAppBgSettings}
        className="bg-white border border-sky-200/80 rounded-2xl overflow-hidden shadow-xs"
      >
        <div className="h-1.5 w-full bg-gradient-to-r from-sky-500 via-indigo-500 to-violet-500" />
        <div className="p-6 space-y-5">
          <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
            <div className="flex items-center gap-3">
              <div className="w-10 h-10 rounded-xl bg-sky-50 border border-sky-200 text-sky-600 flex items-center justify-center shrink-0">
                <Palette className="w-5 h-5" />
              </div>
              <div>
                <h3 className="text-base font-bold text-slate-900">
                  Pengaturan Background &amp; Transparansi Semua Tampilan
                </h3>
                <p className="text-xs text-slate-500">
                  Atur gambar background untuk seluruh tampilan menu aplikasi beserta tingkat transparansi (1%–100%).
                </p>
              </div>
            </div>
            <button
              type="button"
              onClick={() => {
                setAppBgUrlDraft('');
                setAppBgOpacityDraft(80);
                setAppBgError('');
                setAppBgNotice(
                  'Pratinjau dikembalikan ke setingan default. Klik "Simpan Tampilan Semua Halaman" untuk menerapkan.'
                );
              }}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer"
            >
              <RotateCcw className="w-3.5 h-3.5" />
              Reset Default
            </button>
          </div>

          {appBgNotice && (
            <div className="flex items-center gap-2 text-xs font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-2.5">
              <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
              <span>{appBgNotice}</span>
            </div>
          )}
          {appBgError && (
            <div className="text-xs font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-4 py-2.5">
              {appBgError}
            </div>
          )}

          {/* Slider Transparansi Background Semua Tampilan 1-100% */}
          <div className="p-4 rounded-2xl bg-sky-50/70 border border-sky-200/80 space-y-2.5">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div>
                <label className="block text-xs font-bold text-sky-950">
                  Transparansi Background Semua Tampilan (1% – 100%)
                </label>
                <p className="text-[11px] text-slate-600">
                  Geser dari 1% (latar paling jelas) hingga 100% (transparan penuh / putih bersih). Kejelasan latar saat ini:{' '}
                  <strong className="font-mono tabular-nums">{100 - appPreviewTransparency}%</strong>
                </p>
              </div>
              <div className="flex items-center gap-1.5">
                <input
                  type="number"
                  min={1}
                  max={100}
                  value={appBgOpacityDraft}
                  onChange={(e) => {
                    const val = Math.max(1, Math.min(100, Math.round(Number(e.target.value) || 1)));
                    setAppBgOpacityDraft(val);
                  }}
                  className="w-16 px-2.5 py-1.5 text-xs font-mono tabular-nums font-bold text-center border border-sky-300 rounded-lg bg-white"
                />
                <span className="text-xs font-bold text-sky-900">%</span>
              </div>
            </div>
            <input
              type="range"
              min={1}
              max={100}
              value={appBgOpacityDraft}
              onChange={(e) => setAppBgOpacityDraft(Number(e.target.value))}
              className="w-full accent-sky-600 cursor-pointer"
            />
          </div>

          <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
            {/* Unggah Background Semua Tampilan */}
            <div className="p-4 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-3">
              <div className="flex items-center justify-between">
                <span className="text-xs font-bold text-slate-800">
                  Gambar Background Semua Tampilan
                </span>
                <div className="flex items-center gap-2">
                  <button
                    type="button"
                    onClick={() => setAppBgUrlDraft(DEFAULT_LOGIN_BG_URL)}
                    className="text-[11px] font-semibold text-indigo-600 hover:text-indigo-700 cursor-pointer"
                  >
                    Foto Sekolah
                  </button>
                  {appBgUrlDraft && (
                    <button
                      type="button"
                      onClick={() => setAppBgUrlDraft('')}
                      className="inline-flex items-center gap-1 text-[11px] font-semibold text-rose-600 hover:text-rose-700 cursor-pointer"
                    >
                      <Trash2 className="w-3 h-3" />
                      Hapus
                    </button>
                  )}
                </div>
              </div>
              <div className="h-32 rounded-xl bg-gradient-to-br from-indigo-50 via-sky-50 to-emerald-50 border border-slate-200 overflow-hidden flex items-center justify-center">
                {appBgUrlDraft ? (
                  <img
                    src={appBgUrlDraft}
                    alt="Background semua tampilan"
                    className="w-full h-full object-cover"
                  />
                ) : (
                  <span className="text-xs text-slate-500 px-3 text-center">
                    Latar gradasi pastel cerah default (opsional: unggah foto sendiri)
                  </span>
                )}
              </div>
              <input
                ref={appBgInputRef}
                type="file"
                accept="image/png,image/jpeg,image/webp,image/gif"
                onChange={handleAppBgUpload}
                className="hidden"
              />
              <div className="space-y-2">
                <button
                  type="button"
                  onClick={() => openMediaModal('appBackground')}
                  className="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-sky-900 bg-white hover:bg-sky-50 border border-sky-200 rounded-xl cursor-pointer shadow-2xs"
                >
                  <FolderOpen className="w-3.5 h-3.5 text-sky-600" />
                  Lihat &amp; Pilih dari Folder Tersimpan
                </button>
                <button
                  type="button"
                  onClick={() => appBgInputRef.current?.click()}
                  className="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200 rounded-xl cursor-pointer"
                >
                  <ImagePlus className="w-3.5 h-3.5" />
                  Unggah Background Baru
                </button>
              </div>
            </div>

            {/* Pratinjau Langsung Semua Tampilan */}
            <div className="p-4 rounded-2xl border border-slate-200 bg-slate-50/70 space-y-3 flex flex-col justify-between">
              <div className="space-y-2.5">
                <span className="block text-xs font-bold text-slate-800">
                  Pratinjau Langsung ({appPreviewTransparency}% Transparan)
                </span>
                <div className="relative h-32 rounded-xl bg-[#f8fafc] overflow-hidden border border-sky-200 p-2.5 flex gap-2">
                  {appBgUrlDraft ? (
                    <img
                      src={appBgUrlDraft}
                      alt="Pratinjau background semua tampilan"
                      className="absolute inset-0 w-full h-full object-cover pointer-events-none"
                      style={{ opacity: appPreviewBgOpacity }}
                    />
                  ) : (
                    <div
                      className="absolute inset-0 w-full h-full pointer-events-none"
                      style={{
                        opacity: appPreviewBgOpacity,
                        backgroundImage:
                          'radial-gradient(at 0% 0%, rgba(99, 102, 241, 0.34) 0px, transparent 52%), radial-gradient(at 100% 0%, rgba(14, 165, 233, 0.32) 0px, transparent 50%), radial-gradient(at 100% 100%, rgba(244, 63, 94, 0.24) 0px, transparent 50%), radial-gradient(at 0% 100%, rgba(16, 185, 129, 0.26) 0px, transparent 50%)',
                      }}
                    />
                  )}
                  {/* Mini frosted sidebar */}
                  <div className="relative z-10 w-16 rounded-lg bg-white/90 border border-indigo-100 p-1.5 space-y-1 shrink-0">
                    <div className="h-2 w-10 rounded bg-indigo-500/80" />
                    <div className="h-1.5 w-full rounded bg-slate-200" />
                    <div className="h-1.5 w-11 rounded bg-sky-200" />
                    <div className="h-1.5 w-9 rounded bg-slate-200" />
                  </div>
                  {/* Mini dashboard cards */}
                  <div className="relative z-10 flex-1 flex flex-col gap-1.5 min-w-0">
                    <div className="h-5 rounded-md bg-white/90 border border-indigo-100 px-2 flex items-center justify-between">
                      <div className="h-1.5 w-16 rounded bg-slate-700/70" />
                      <div className="h-2.5 w-8 rounded bg-indigo-500/80" />
                    </div>
                    <div className="flex-1 grid grid-cols-2 gap-1.5">
                      <div className="rounded-lg bg-white/95 border border-slate-200/90 p-2 space-y-1 shadow-2xs">
                        <div className="h-1.5 w-10 rounded bg-sky-500/70" />
                        <div className="h-3 w-8 rounded bg-slate-800/80" />
                      </div>
                      <div className="rounded-lg bg-white/95 border border-slate-200/90 p-2 space-y-1 shadow-2xs">
                        <div className="h-1.5 w-10 rounded bg-emerald-500/70" />
                        <div className="h-3 w-8 rounded bg-slate-800/80" />
                      </div>
                    </div>
                  </div>
                </div>
              </div>
              <button
                type="submit"
                disabled={savingAppBg}
                className="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-sky-600 to-indigo-600 hover:from-sky-700 hover:to-indigo-700 disabled:opacity-50 rounded-xl cursor-pointer"
              >
                <Save className="w-3.5 h-3.5" />
                {savingAppBg ? 'Menyimpan...' : 'Simpan Tampilan Semua Halaman'}
              </button>
            </div>
          </div>
        </div>
      </form>

      {/* Modal Galeri Folder Tersimpan (Google Drive) */}
      {mediaModalOpen && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl shadow-2xl border border-indigo-100 max-w-3xl w-full overflow-hidden flex flex-col max-h-[85vh]">
            <div className="px-6 py-4 bg-gradient-to-r from-indigo-600 to-violet-600 text-white flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 className="text-base font-bold flex items-center gap-2">
                  <FolderOpen className="w-5 h-5" />
                  Galeri Folder Tersimpan (Google Drive)
                </h3>
                <p className="text-xs text-indigo-100 mt-0.5">
                  Folder ID: <span className="font-mono font-semibold">{mediaDriveFolderId}</span> — pilih atau unggah gambar langsung ke Drive.
                </p>
              </div>
              <div className="flex items-center gap-2 shrink-0">
                <a
                  href={`https://drive.google.com/drive/folders/${encodeURIComponent(mediaDriveFolderId)}`}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="inline-flex items-center gap-1 text-xs font-semibold px-2.5 py-1.5 rounded-lg bg-white/15 hover:bg-white/25 text-white"
                >
                  <ExternalLink className="w-3.5 h-3.5" />
                  Buka Drive
                </a>
                <button
                  type="button"
                  onClick={() => void refreshMediaLibrary()}
                  disabled={mediaLoading}
                  className="inline-flex items-center gap-1 text-xs font-semibold px-2.5 py-1.5 rounded-lg bg-white/15 hover:bg-white/25 text-white cursor-pointer disabled:opacity-60"
                >
                  <RefreshCw className={`w-3.5 h-3.5 ${mediaLoading ? 'animate-spin' : ''}`} />
                  Muat Ulang
                </button>
                <button
                  type="button"
                  onClick={() => setMediaModalOpen(false)}
                  className="text-xs font-semibold px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white cursor-pointer"
                >
                  Tutup
                </button>
              </div>
            </div>

            <div className="p-6 overflow-y-auto space-y-4 flex-1">
              {mediaNotice && (
                <div className="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 leading-relaxed">
                  {mediaNotice}
                </div>
              )}
              {mediaError && (
                <div className="text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3">
                  {mediaError}
                </div>
              )}

              {/* Upload baru button inside modal */}
              <div className="flex flex-wrap items-center justify-between gap-3 p-4 rounded-xl bg-indigo-50/70 border border-indigo-200/80">
                <div>
                  <span className="text-xs font-bold text-indigo-950 block">Unggah Gambar Baru ke Google Drive</span>
                  <span className="text-[11px] text-slate-600">
                    File akan otomatis disimpan ke folder Drive ID <span className="font-mono">{mediaDriveFolderId}</span>
                  </span>
                </div>
                <div>
                  <input
                    type="file"
                    accept="image/png,image/jpeg,image/webp,image/gif"
                    onChange={handleModalUpload}
                    disabled={mediaUploading}
                    className="hidden"
                    id="modal-upload-input"
                  />
                  <label
                    htmlFor="modal-upload-input"
                    className={`inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 rounded-xl shadow-xs cursor-pointer whitespace-nowrap ${
                      mediaUploading ? 'opacity-60 pointer-events-none' : ''
                    }`}
                  >
                    <ImagePlus className="w-4 h-4" />
                    {mediaUploading ? 'Mengunggah ke Drive...' : 'Pilih File & Unggah'}
                  </label>
                </div>
              </div>

              {mediaLoading ? (
                <div className="py-16 text-center text-sm text-slate-500">Memuat galeri dari Google Drive...</div>
              ) : mediaLibraryItems.length === 0 ? (
                <div className="py-16 text-center text-sm text-slate-500">
                  Belum ada file gambar terbaca di folder Google Drive ini.
                </div>
              ) : (
                <div className="grid grid-cols-2 sm:grid-cols-3 gap-3.5">
                  {mediaLibraryItems.map((item) => (
                    <div
                      key={item.fileId || item.filename}
                      className="group relative rounded-xl border border-slate-200 bg-slate-50/70 p-3 flex flex-col gap-2 hover:border-indigo-400 hover:shadow-md transition-all cursor-pointer"
                      onClick={() => handleSelectMediaItem(item)}
                    >
                      <div className="h-28 rounded-lg bg-white border border-slate-200 overflow-hidden flex items-center justify-center p-1">
                        <img
                          src={resolveMediaAssetUrl(item.url)}
                          alt={item.filename}
                          className="max-h-full max-w-full object-contain group-hover:scale-105 transition-transform"
                        />
                      </div>
                      <div className="min-w-0 space-y-0.5">
                        <span className="text-xs font-bold text-slate-900 truncate block" title={item.filename}>
                          {item.filename}
                        </span>
                        <div className="flex items-center justify-between text-[10px] text-slate-500">
                          <span>{(item.sizeBytes / 1024).toFixed(1)} KB</span>
                          {item.isInUse ? (
                            <span className="text-indigo-600 font-semibold" title={item.usedBy.join(', ')}>
                              Digunakan
                            </span>
                          ) : (
                            <span className="text-emerald-600 font-semibold">Tersedia</span>
                          )}
                        </div>
                      </div>
                      <div className="flex items-center gap-1.5 pt-1 border-t border-slate-200/80">
                        <button
                          type="button"
                          onClick={(e) => {
                            e.stopPropagation();
                            handleSelectMediaItem(item);
                          }}
                          className="flex-1 px-2.5 py-1 text-[11px] font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg text-center cursor-pointer"
                        >
                          Pilih
                        </button>
                        {!item.isInUse && (
                          <button
                            type="button"
                            onClick={(e) => {
                              e.stopPropagation();
                              void handleDeleteMediaItem(item);
                            }}
                            title="Hapus file"
                            className="p-1 text-rose-600 hover:bg-rose-50 rounded-lg cursor-pointer"
                          >
                            <Trash2 className="w-3.5 h-3.5" />
                          </button>
                        )}
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </div>

            <div className="px-6 py-3 bg-slate-50 border-t border-slate-200 flex items-center justify-end">
              <button
                type="button"
                onClick={() => setMediaModalOpen(false)}
                className="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-100 rounded-xl cursor-pointer"
              >
                Batal
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
