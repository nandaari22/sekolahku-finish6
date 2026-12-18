import {
  BookOpen,
  Check,
  ClipboardList,
  Edit3,
  ExternalLink,
  FileText,
  FolderOpen,
  ImagePlus,
  Link2,
  ListChecks,
  Lock,
  PlayCircle,
  Plus,
  RefreshCw,
  Search,
  Trash2,
  Video,
  X,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { api } from '../api.ts';
import type {
  ClassRoom,
  MaterialItem,
  MaterialType,
  MediaLibraryItem,
  SubjectItem,
  UserRole,
} from '../types.ts';
import { readAndResizeImageFile, resolveMediaAssetUrl } from '../utils/loginDefaults.ts';

export type MaterialsSection = 'materi' | 'tugas' | 'video' | 'latihan';

interface MaterialsViewProps {
  section?: MaterialsSection;
  classes: ClassRoom[];
  subjects: string[];
  subjectItems?: SubjectItem[];
  materials: MaterialItem[];
  role: UserRole;
  isAdmin?: boolean;
  initialClassId?: string;
  lockSelection?: boolean;
  onRefresh: () => Promise<void>;
}

const GENERAL_MATERIAL_TYPES: MaterialType[] = ['Modul', 'Ringkasan', 'Video', 'Tautan'];

function getSafeHttpUrl(raw?: string): string {
  const trimmed = String(raw || '').trim();
  if (!trimmed) return '';
  try {
    const parsed = new URL(trimmed);
    if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') return '';
    return parsed.toString();
  } catch {
    return '';
  }
}

function extractYoutubeId(raw?: string): string | null {
  const safe = getSafeHttpUrl(raw);
  if (!safe) return null;
  try {
    const parsed = new URL(safe);
    const host = parsed.hostname.replace(/^www\./i, '').toLowerCase();
    let candidate = '';
    if (host === 'youtu.be') {
      candidate = parsed.pathname.split('/').filter(Boolean)[0] || '';
    } else if (
      host === 'youtube.com' ||
      host === 'm.youtube.com' ||
      host === 'youtube-nocookie.com'
    ) {
      if (parsed.pathname === '/watch') {
        candidate = parsed.searchParams.get('v') || '';
      } else if (
        parsed.pathname.startsWith('/embed/') ||
        parsed.pathname.startsWith('/shorts/') ||
        parsed.pathname.startsWith('/live/')
      ) {
        candidate = parsed.pathname.split('/')[2] || '';
      }
    }
    return /^[A-Za-z0-9_-]{11}$/.test(candidate) ? candidate : null;
  } catch {
    return null;
  }
}

function formatUrlHost(raw: string): string {
  const safe = getSafeHttpUrl(raw);
  if (!safe) return '';
  try {
    const parsed = new URL(safe);
    const shortPath =
      parsed.pathname && parsed.pathname !== '/'
        ? `${parsed.pathname.slice(0, 26)}${parsed.pathname.length > 26 ? '...' : ''}`
        : '';
    return `${parsed.hostname.replace(/^www\./i, '')}${shortPath}`;
  } catch {
    return safe;
  }
}

function defaultTypeForSection(section: MaterialsSection): MaterialType {
  if (section === 'tugas') return 'Tugas / LKPD';
  if (section === 'video') return 'Video Penjelasan';
  if (section === 'latihan') return 'Latihan Soal';
  return 'Modul';
}

function matchesSection(item: MaterialItem, section: MaterialsSection): boolean {
  if (section === 'tugas') return item.type === 'Tugas / LKPD';
  if (section === 'video') return item.type === 'Video Penjelasan';
  if (section === 'latihan') return item.type === 'Latihan Soal';
  return (
    item.type !== 'Tugas / LKPD' &&
    item.type !== 'Video Penjelasan' &&
    item.type !== 'Latihan Soal'
  );
}

function getGradeRank(lvl: string): number {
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
  if (numMatch) {
    return parseInt(numMatch[0], 10);
  }
  return 999;
}

function normalizeMaterialTargetIds(rawClassIds?: string[], rawClassId?: string): string[] {
  const list: string[] = [];
  if (Array.isArray(rawClassIds)) {
    for (const token of rawClassIds) {
      const t = String(token || '').trim();
      if (t) list.push(t);
    }
  }
  if (list.length === 0 && rawClassId) {
    for (const part of String(rawClassId).split(',')) {
      const t = part.trim();
      if (t) list.push(t);
    }
  }
  const unique = Array.from(new Set(list));
  if (unique.length === 0 || unique.includes('ALL')) {
    return ['ALL'];
  }
  return unique;
}

function formatMaterialClassNames(
  targetIds: string[],
  classById: Map<string, ClassRoom>
): string {
  if (targetIds.length === 0 || targetIds.includes('ALL')) {
    return 'Semua Kelas';
  }
  const names = targetIds
    .map((id) => classById.get(id)?.name || '')
    .filter(Boolean);
  return names.length > 0 ? names.join(', ') : 'Kelas';
}

const SECTION_CONFIG: Record<
  MaterialsSection,
  {
    title: string;
    subtitle: string;
    addBtn: string;
    formTitleNew: string;
    formTitleEdit: string;
    submitNew: string;
    submitEdit: string;
    titleLabel: string;
    titlePlaceholder: string;
    urlLabel: string;
    urlPlaceholder: string;
    urlRequired: boolean;
    summaryLabel: string;
    summaryPlaceholder: string;
    contentLabel: string;
    contentPlaceholder: string;
    contentRequired: boolean;
    cardActionLabel: string;
    externalActionLabel: string;
    doneLabelOn: string;
    doneLabelOff: string;
    emptyText: string;
    headerClass: string;
    filterBorderClass: string;
    btnGradient: string;
    topBarGradient: string;
    ringClass: string;
    badgeLabel: string;
  }
> = {
  materi: {
    title: 'Materi Pembelajaran',
    subtitle:
      'Kumpulan modul, ringkasan pelajaran, dan tautan belajar yang dapat dibaca siswa kapan saja.',
    addBtn: 'Unggah Materi Baru',
    formTitleNew: 'Publikasikan Materi Pembelajaran',
    formTitleEdit: 'Edit Materi Pembelajaran',
    submitNew: 'Publikasikan Materi',
    submitEdit: 'Simpan Perubahan',
    titleLabel: 'Judul Materi',
    titlePlaceholder: 'Misal: Bab 3 Fungsi Kuadrat dan Grafik Parabola',
    urlLabel: 'Tautan Eksternal / PDF (Opsional)',
    urlPlaceholder: 'https://...',
    urlRequired: false,
    summaryLabel: 'Ringkasan Singkat',
    summaryPlaceholder: 'Deskripsi singkat 1–2 kalimat agar siswa cepat memahami isi materi.',
    contentLabel: 'Isi / Catatan Materi Lengkap',
    contentPlaceholder:
      'Tulis poin-poin inti materi, langkah pengerjaan, atau instruksi belajar siswa...',
    contentRequired: true,
    cardActionLabel: 'Baca Materi',
    externalActionLabel: 'Buka Tautan Pendukung',
    doneLabelOn: 'Ditandai Sudah Dipelajari',
    doneLabelOff: 'Tandai Sudah Dipelajari',
    emptyText: 'Belum ada materi yang cocok dengan filter kelas atau pencarian Anda.',
    headerClass: 'from-violet-50/90 via-white to-fuchsia-50/80 border-violet-200/70',
    filterBorderClass: 'border-violet-100',
    btnGradient: 'from-violet-600 to-fuchsia-600 hover:from-violet-700 hover:to-fuchsia-700',
    topBarGradient: 'from-violet-500 to-fuchsia-500',
    ringClass: 'focus:ring-violet-600',
    badgeLabel: 'Materi',
  },
  tugas: {
    title: 'Tugas / LKPD',
    subtitle:
      'Lembar Kerja Peserta Didik (LKPD) dan daftar tugas belajar lengkap dengan instruksi pengerjaan dan tautan lampiran.',
    addBtn: 'Tambah Tugas / LKPD',
    formTitleNew: 'Buat Tugas / LKPD Baru',
    formTitleEdit: 'Edit Tugas / LKPD',
    submitNew: 'Simpan Tugas / LKPD',
    submitEdit: 'Simpan Perubahan',
    titleLabel: 'Judul Tugas / LKPD',
    titlePlaceholder: 'Misal: LKPD 2 Eksplorasi Grafik Fungsi Kuadrat',
    urlLabel: 'URL Dokumen / Lampiran LKPD (Opsional)',
    urlPlaceholder: 'https://drive.google.com/... atau tautan berkas LKPD',
    urlRequired: false,
    summaryLabel: 'Deskripsi Singkat Tugas',
    summaryPlaceholder: 'Ringkasan tujuan LKPD, target capaian, atau batas pengumpulan.',
    contentLabel: 'Instruksi & Langkah Pengerjaan Tugas / LKPD',
    contentPlaceholder:
      'Tuliskan langkah pengerjaan, ketentuan pengumpulan, atau daftar soal LKPD...',
    contentRequired: true,
    cardActionLabel: 'Lihat Tugas',
    externalActionLabel: 'Buka Tautan LKPD',
    doneLabelOn: 'Ditandai Sudah Dikerjakan',
    doneLabelOff: 'Tandai Sudah Dikerjakan',
    emptyText: 'Belum ada Tugas / LKPD yang cocok dengan filter kelas atau pencarian Anda.',
    headerClass: 'from-emerald-50/90 via-white to-teal-50/80 border-emerald-200/70',
    filterBorderClass: 'border-emerald-100',
    btnGradient: 'from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700',
    topBarGradient: 'from-emerald-500 to-teal-500',
    ringClass: 'focus:ring-emerald-600',
    badgeLabel: 'Tugas / LKPD',
  },
  video: {
    title: 'Video Penjelasan',
    subtitle:
      'Kumpulan tautan video pembelajaran dan pembahasan materi dari guru melalui YouTube, Google Drive, atau platform video lainnya.',
    addBtn: 'Tambah Video Penjelasan',
    formTitleNew: 'Publikasikan Video Penjelasan',
    formTitleEdit: 'Edit Video Penjelasan',
    submitNew: 'Simpan Video Penjelasan',
    submitEdit: 'Simpan Perubahan',
    titleLabel: 'Judul Video Penjelasan',
    titlePlaceholder: 'Misal: Video Pembahasan Soal Persamaan Linear Dua Variabel',
    urlLabel: 'URL Video Penjelasan (Wajib)',
    urlPlaceholder: 'https://www.youtube.com/watch?v=... atau https://drive.google.com/...',
    urlRequired: true,
    summaryLabel: 'Ringkasan Topik Video',
    summaryPlaceholder: 'Jelaskan singkat konsep atau contoh soal yang dibahas dalam video.',
    contentLabel: 'Catatan Tambahan / Poin Penting Video (Opsional)',
    contentPlaceholder:
      'Tulis rangkuman menit penting, catatan pendamping, atau arahan menonton video...',
    contentRequired: false,
    cardActionLabel: 'Detail Video',
    externalActionLabel: 'Tonton Video',
    doneLabelOn: 'Ditandai Sudah Ditonton',
    doneLabelOff: 'Tandai Sudah Ditonton',
    emptyText: 'Belum ada Video Penjelasan yang cocok dengan filter kelas atau pencarian Anda.',
    headerClass: 'from-rose-50/90 via-white to-pink-50/80 border-rose-200/70',
    filterBorderClass: 'border-rose-100',
    btnGradient: 'from-rose-600 to-pink-600 hover:from-rose-700 hover:to-pink-700',
    topBarGradient: 'from-rose-500 to-pink-500',
    ringClass: 'focus:ring-rose-600',
    badgeLabel: 'Video Penjelasan',
  },
  latihan: {
    title: 'Latihan Soal',
    subtitle:
      'Daftar tautan kuis interaktif, Google Form, Quizizz, Wordwall, atau bank soal latihan mandiri untuk siswa.',
    addBtn: 'Tambah Latihan Soal',
    formTitleNew: 'Publikasikan Latihan Soal',
    formTitleEdit: 'Edit Latihan Soal',
    submitNew: 'Simpan Latihan Soal',
    submitEdit: 'Simpan Perubahan',
    titleLabel: 'Judul Latihan Soal',
    titlePlaceholder: 'Misal: Latihan Soal Persiapan Penilaian Harian Bab 2',
    urlLabel: 'URL Latihan Soal (Wajib)',
    urlPlaceholder: 'https://forms.gle/... atau tautan Quizizz / Wordwall',
    urlRequired: true,
    summaryLabel: 'Ringkasan Cakupan Latihan',
    summaryPlaceholder: 'Misal: 20 soal pilihan ganda & uraian tentang materi semester genap.',
    contentLabel: 'Petunjuk Pengerjaan Latihan Soal (Opsional)',
    contentPlaceholder:
      'Tulis aturan pengerjaan, target nilai minimum, atau catatan sebelum mengerjakan soal...',
    contentRequired: false,
    cardActionLabel: 'Detail Latihan',
    externalActionLabel: 'Kerjakan Latihan',
    doneLabelOn: 'Ditandai Sudah Dikerjakan',
    doneLabelOff: 'Tandai Sudah Dikerjakan',
    emptyText: 'Belum ada Latihan Soal yang cocok dengan filter kelas atau pencarian Anda.',
    headerClass: 'from-amber-50/90 via-white to-orange-50/80 border-amber-200/70',
    filterBorderClass: 'border-amber-100',
    btnGradient: 'from-amber-600 to-orange-600 hover:from-amber-700 hover:to-orange-700',
    topBarGradient: 'from-amber-500 to-orange-500',
    ringClass: 'focus:ring-amber-600',
    badgeLabel: 'Latihan Soal',
  },
};

export function MaterialsView({
  section = 'materi',
  classes,
  subjects,
  subjectItems = [],
  materials,
  role,
  isAdmin = false,
  initialClassId,
  lockSelection = false,
  onRefresh,
}: MaterialsViewProps) {
  const cfg = SECTION_CONFIG[section];

  const availableSubjects = useMemo(() => {
    const fromItems = subjectItems
      .filter((s) => s.status === 'Aktif')
      .map((s) => s.name.trim())
      .filter(Boolean);
    const base = fromItems.length > 0 ? fromItems : subjects.filter(Boolean);
    const seen = new Set<string>();
    const list: string[] = [];
    for (const s of base) {
      if (!seen.has(s)) {
        seen.add(s);
        list.push(s);
      }
    }
    return list;
  }, [subjectItems, subjects]);

  const filterSubjectOptions = useMemo(() => {
    const seen = new Set<string>(availableSubjects);
    const list = [...availableSubjects];
    for (const m of materials) {
      if (matchesSection(m, section) && m.subject && !seen.has(m.subject)) {
        seen.add(m.subject);
        list.push(m.subject);
      }
    }
    return list;
  }, [availableSubjects, materials, section]);

  const lockedClassObj = useMemo(
    () => (initialClassId ? classes.find((c) => c.id === initialClassId) : undefined),
    [classes, initialClassId]
  );
  const lockClassSelection = Boolean(lockSelection && lockedClassObj);

  const classById = useMemo(() => {
    const map = new Map<string, ClassRoom>();
    for (const c of classes) {
      map.set(c.id, c);
    }
    return map;
  }, [classes]);

  const gradeLevelOptions = useMemo(() => {
    const set = new Set<string>();
    for (const c of classes) {
      const lvl = (c.gradeLevel || '').trim() || 'Lainnya';
      set.add(lvl);
    }
    return Array.from(set).sort(
      (a, b) => getGradeRank(a) - getGradeRank(b) || a.localeCompare(b)
    );
  }, [classes]);

  const lockedGradeLevel = lockedClassObj
    ? (lockedClassObj.gradeLevel || '').trim() || 'Lainnya'
    : 'ALL';

  const [gradeFilter, setGradeFilter] = useState(lockClassSelection ? lockedGradeLevel : 'ALL');
  const [classFilter, setClassFilter] = useState(lockedClassObj ? lockedClassObj.id : 'ALL');
  const [subjectFilter, setSubjectFilter] = useState('ALL');
  const [search, setSearch] = useState('');
  const [selectedMaterial, setSelectedMaterial] = useState<MaterialItem | null>(null);
  const [completedIds, setCompletedIds] = useState<Record<string, boolean>>(() => {
    try {
      const saved = localStorage.getItem('sksd_mat_done');
      return saved ? (JSON.parse(saved) as Record<string, boolean>) : {};
    } catch {
      return {};
    }
  });
  const [failedImages, setFailedImages] = useState<Record<string, boolean>>({});
  const [confirmDeleteId, setConfirmDeleteId] = useState<string | null>(null);
  const [deletingId, setDeletingId] = useState<string | null>(null);

  // Form Add / Edit
  const [showForm, setShowForm] = useState(false);
  const [editingId, setEditingId] = useState<string | null>(null);
  const [title, setTitle] = useState('');
  const [subject, setSubject] = useState(availableSubjects[0] || 'Matematika');
  const [formGradeFilter, setFormGradeFilter] = useState('ALL');
  const [selectedClassIds, setSelectedClassIds] = useState<string[]>(['ALL']);
  const [type, setType] = useState<MaterialType>(defaultTypeForSection(section));
  const [summary, setSummary] = useState('');
  const [content, setContent] = useState('');
  const [resourceUrl, setResourceUrl] = useState('');
  const [coverImage, setCoverImage] = useState('');
  const [authorName, setAuthorName] = useState('Guru Mata Pelajaran');
  const [formError, setFormError] = useState('');
  const [saving, setSaving] = useState(false);

  // Galeri Folder Tersimpan (Google Drive)
  const [mediaModalOpen, setMediaModalOpen] = useState(false);
  const [mediaItems, setMediaItems] = useState<MediaLibraryItem[]>([]);
  const [mediaLoading, setMediaLoading] = useState(false);
  const [mediaUploading, setMediaUploading] = useState(false);
  const [mediaError, setMediaError] = useState('');
  const [mediaNotice, setMediaNotice] = useState('');
  const [mediaDriveFolderId, setMediaDriveFolderId] = useState('1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf');

  useEffect(() => {
    setShowForm(false);
    setEditingId(null);
    setSelectedMaterial(null);
    setConfirmDeleteId(null);
    setMediaModalOpen(false);
    setMediaError('');
    setFormError('');
    setTitle('');
    setSummary('');
    setContent('');
    setResourceUrl('');
    setCoverImage('');
    setType(defaultTypeForSection(section));
    setSubject(availableSubjects[0] || 'Matematika');
  }, [section, availableSubjects]);

  const effectiveGradeFilter = lockClassSelection ? lockedGradeLevel : gradeFilter;
  const visibleFilterClasses = useMemo(() => {
    if (effectiveGradeFilter === 'ALL') return classes;
    return classes.filter(
      (c) => ((c.gradeLevel || '').trim() || 'Lainnya') === effectiveGradeFilter
    );
  }, [classes, effectiveGradeFilter]);

  const effectiveClassFilter = useMemo(() => {
    if (lockClassSelection && lockedClassObj) return lockedClassObj.id;
    if (classFilter === 'ALL') return 'ALL';
    if (
      effectiveGradeFilter !== 'ALL' &&
      !visibleFilterClasses.some((c) => c.id === classFilter)
    ) {
      return 'ALL';
    }
    return classFilter;
  }, [lockClassSelection, lockedClassObj, classFilter, effectiveGradeFilter, visibleFilterClasses]);

  const visibleFormClasses = useMemo(() => {
    if (formGradeFilter === 'ALL') return classes;
    return classes.filter(
      (c) => ((c.gradeLevel || '').trim() || 'Lainnya') === formGradeFilter
    );
  }, [classes, formGradeFilter]);

  const effectiveFormClassIds = useMemo(
    () =>
      lockClassSelection && lockedClassObj
        ? [lockedClassObj.id]
        : normalizeMaterialTargetIds(selectedClassIds),
    [lockClassSelection, lockedClassObj, selectedClassIds]
  );

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    return materials.filter((m) => {
      if (!matchesSection(m, section)) return false;
      const targetIds = normalizeMaterialTargetIds(m.classIds, m.classId);
      const isAllTargets = targetIds.includes('ALL');
      const matchGrade =
        effectiveGradeFilter === 'ALL' ||
        isAllTargets ||
        targetIds.some((tid) => {
          const cls = classById.get(tid);
          return cls && ((cls.gradeLevel || '').trim() || 'Lainnya') === effectiveGradeFilter;
        });
      const matchClass =
        effectiveClassFilter === 'ALL' ||
        isAllTargets ||
        targetIds.includes(effectiveClassFilter);
      const matchSubject = subjectFilter === 'ALL' || m.subject === subjectFilter;
      const matchSearch =
        !q ||
        m.title.toLowerCase().includes(q) ||
        m.summary.toLowerCase().includes(q) ||
        m.subject.toLowerCase().includes(q) ||
        (m.resourceUrl || '').toLowerCase().includes(q);
      return matchGrade && matchClass && matchSubject && matchSearch;
    });
  }, [
    materials,
    section,
    effectiveGradeFilter,
    effectiveClassFilter,
    classById,
    subjectFilter,
    search,
  ]);

  function handleGradeFilterChange(nextGrade: string) {
    setGradeFilter(nextGrade);
    if (nextGrade !== 'ALL' && classFilter !== 'ALL') {
      const stillValid = classes.some(
        (c) => c.id === classFilter && ((c.gradeLevel || '').trim() || 'Lainnya') === nextGrade
      );
      if (!stillValid) {
        setClassFilter('ALL');
      }
    }
  }

  function openNewForm() {
    setEditingId(null);
    setTitle('');
    setSubject(availableSubjects[0] || 'Matematika');
    setFormGradeFilter(lockClassSelection ? lockedGradeLevel : 'ALL');
    setSelectedClassIds(lockedClassObj ? [lockedClassObj.id] : ['ALL']);
    setType(defaultTypeForSection(section));
    setSummary('');
    setContent('');
    setResourceUrl('');
    setCoverImage('');
    setAuthorName('Guru Mata Pelajaran');
    setFormError('');
    setShowForm(true);
  }

  function openEditForm(item: MaterialItem) {
    const targetIds = normalizeMaterialTargetIds(item.classIds, item.classId);
    setEditingId(item.id);
    setTitle(item.title);
    setSubject(item.subject || availableSubjects[0] || 'Matematika');
    setFormGradeFilter(lockClassSelection ? lockedGradeLevel : 'ALL');
    setSelectedClassIds(lockedClassObj ? [lockedClassObj.id] : targetIds);
    setType(item.type || defaultTypeForSection(section));
    setSummary(item.summary || '');
    setContent(item.content || '');
    setResourceUrl(item.resourceUrl || '');
    setCoverImage(item.coverImage || '');
    setAuthorName(item.authorName || 'Guru Mata Pelajaran');
    setFormError('');
    setShowForm(true);
  }

  function handleToggleAllTargets() {
    if (lockClassSelection) return;
    setSelectedClassIds((prev) => (prev.includes('ALL') ? [] : ['ALL']));
  }

  function handleToggleTargetClass(targetId: string) {
    if (lockClassSelection) return;
    setSelectedClassIds((prev) => {
      const withoutAll = prev.filter((id) => id !== 'ALL');
      if (withoutAll.includes(targetId)) {
        return withoutAll.filter((id) => id !== targetId);
      }
      return [...withoutAll, targetId];
    });
  }

  function handleToggleVisibleGradeClasses() {
    if (lockClassSelection || visibleFormClasses.length === 0) return;
    const visibleIds = visibleFormClasses.map((c) => c.id);
    const currentSpecific = selectedClassIds.filter((id) => id !== 'ALL');
    const allVisibleChecked = visibleIds.every((id) => currentSpecific.includes(id));
    if (allVisibleChecked) {
      setSelectedClassIds(currentSpecific.filter((id) => !visibleIds.includes(id)));
    } else {
      setSelectedClassIds(Array.from(new Set([...currentSpecific, ...visibleIds])));
    }
  }

  async function loadMediaLibrary() {
    setMediaLoading(true);
    setMediaError('');
    setMediaNotice('');
    try {
      const res = await api.getMediaLibrary();
      setMediaItems(res.items || []);
      if (res.driveFolderId) setMediaDriveFolderId(res.driveFolderId);
      if (res.message) setMediaNotice(res.message);
    } catch (err) {
      setMediaError(
        err instanceof Error ? err.message : 'Gagal memuat folder Google Drive tersimpan.'
      );
    } finally {
      setMediaLoading(false);
    }
  }

  function openMediaModal() {
    setMediaModalOpen(true);
    void loadMediaLibrary();
  }

  function handleSelectMediaItem(item: MediaLibraryItem) {
    setCoverImage(item.url);
    setMediaModalOpen(false);
  }

  async function handleDeleteMediaItem(item: MediaLibraryItem) {
    setMediaError('');
    try {
      const targetKey = item.fileId || item.filename;
      await api.deleteMediaImage(targetKey);
      if (coverImage && (coverImage.endsWith(`/${targetKey}`) || coverImage.includes(targetKey))) {
        setCoverImage('');
      }
      await loadMediaLibrary();
    } catch (err) {
      setMediaError(err instanceof Error ? err.message : 'Gagal menghapus gambar dari Google Drive.');
    }
  }

  async function handleMediaUpload(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    setMediaUploading(true);
    setMediaError('');
    try {
      const resized = await readAndResizeImageFile(file, {
        maxWidth: 1280,
        maxHeight: 960,
        preserveAlpha: false,
      });
      const uploaded = await api.uploadMediaImage({
        filename: file.name,
        dataUrl: resized,
        category: 'umum',
      });
      if (uploaded?.item?.url) {
        setCoverImage(uploaded.item.url);
        setMediaModalOpen(false);
      } else {
        await loadMediaLibrary();
      }
    } catch (err) {
      setMediaError(err instanceof Error ? err.message : 'Gagal mengunggah gambar.');
    } finally {
      setMediaUploading(false);
    }
  }

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    setFormError('');

    const trimmedUrl = resourceUrl.trim();
    const safeUrl = getSafeHttpUrl(trimmedUrl);
    if (trimmedUrl && !safeUrl) {
      setFormError('URL harus diawali http:// atau https:// dan berformat valid.');
      return;
    }
    if (cfg.urlRequired && !safeUrl) {
      setFormError(`${cfg.urlLabel} wajib diisi dengan tautan https:// atau http:// yang valid.`);
      return;
    }

    if (!lockClassSelection && selectedClassIds.length === 0) {
      setFormError('Pilih minimal satu kelas tujuan atau pilih Semua Kelas.');
      return;
    }

    const finalTargetIds = lockClassSelection
      ? effectiveFormClassIds
      : normalizeMaterialTargetIds(selectedClassIds);

    const effectiveType =
      section === 'materi'
        ? GENERAL_MATERIAL_TYPES.includes(type)
          ? type
          : 'Modul'
        : defaultTypeForSection(section);

    setSaving(true);
    try {
      const payload = {
        title: title.trim(),
        subject,
        classId: finalTargetIds.join(','),
        classIds: finalTargetIds,
        type: effectiveType,
        summary: summary.trim(),
        content: content.trim(),
        resourceUrl: safeUrl,
        authorName: authorName.trim() || 'Guru Mata Pelajaran',
        coverImage: coverImage.trim(),
      };

      if (editingId) {
        await api.updateMaterial(editingId, payload);
      } else {
        await api.createMaterial(payload);
      }

      setEditingId(null);
      setTitle('');
      setSummary('');
      setContent('');
      setResourceUrl('');
      setCoverImage('');
      setShowForm(false);
      await onRefresh();
    } catch (err) {
      setFormError(err instanceof Error ? err.message : 'Gagal menyimpan data.');
    } finally {
      setSaving(false);
    }
  }

  async function handleDelete(id: string) {
    setDeletingId(id);
    try {
      await api.deleteMaterial(id);
      if (selectedMaterial?.id === id) setSelectedMaterial(null);
      setConfirmDeleteId(null);
      await onRefresh();
    } finally {
      setDeletingId(null);
    }
  }

  function toggleCompleted(id: string) {
    setCompletedIds((prev) => {
      const next = { ...prev, [id]: !prev[id] };
      try {
        localStorage.setItem('sksd_mat_done', JSON.stringify(next));
      } catch {
        // ignore storage quota errors
      }
      return next;
    });
  }

  function getSubjectAccent(subj: string) {
    if (section === 'tugas') {
      return {
        bar: 'from-emerald-500 to-teal-500',
        text: 'text-emerald-700',
        fallback: 'from-emerald-50 via-teal-50 to-cyan-100',
        btn: 'text-emerald-700 bg-emerald-50 hover:bg-emerald-100',
      };
    }
    if (section === 'video') {
      return {
        bar: 'from-rose-500 to-pink-500',
        text: 'text-rose-700',
        fallback: 'from-rose-50 via-pink-50 to-orange-100',
        btn: 'text-rose-700 bg-rose-50 hover:bg-rose-100',
      };
    }
    if (section === 'latihan') {
      return {
        bar: 'from-amber-500 to-orange-500',
        text: 'text-amber-700',
        fallback: 'from-amber-50 via-orange-50 to-yellow-100',
        btn: 'text-amber-700 bg-amber-50 hover:bg-amber-100',
      };
    }
    if (subj.includes('Matematika')) {
      return {
        bar: 'from-blue-500 to-indigo-500',
        text: 'text-indigo-700',
        fallback: 'from-blue-50 via-indigo-50 to-sky-100',
        btn: 'text-indigo-700 bg-indigo-50 hover:bg-indigo-100',
      };
    }
    if (subj.includes('IPA')) {
      return {
        bar: 'from-emerald-500 to-teal-500',
        text: 'text-teal-700',
        fallback: 'from-emerald-50 via-teal-50 to-cyan-100',
        btn: 'text-teal-700 bg-teal-50 hover:bg-teal-100',
      };
    }
    if (subj.includes('Bahasa')) {
      return {
        bar: 'from-amber-500 to-rose-500',
        text: 'text-rose-700',
        fallback: 'from-amber-50 via-rose-50 to-orange-100',
        btn: 'text-rose-700 bg-rose-50 hover:bg-rose-100',
      };
    }
    return {
      bar: 'from-violet-500 to-fuchsia-500',
      text: 'text-violet-700',
      fallback: 'from-violet-50 via-fuchsia-50 to-purple-100',
      btn: 'text-violet-700 bg-violet-50 hover:bg-violet-100',
    };
  }

  function renderSectionIcon(className: string) {
    if (section === 'tugas') return <ClipboardList className={className} />;
    if (section === 'video') return <Video className={className} />;
    if (section === 'latihan') return <ListChecks className={className} />;
    return <FileText className={className} />;
  }

  const selectedSafeUrl = selectedMaterial ? getSafeHttpUrl(selectedMaterial.resourceUrl) : '';
  const selectedYoutubeId = selectedMaterial ? extractYoutubeId(selectedMaterial.resourceUrl) : null;

  return (
    <div className="space-y-4">
      <div
        className={`bg-gradient-to-r ${cfg.headerClass} border rounded-xl p-3.5 sm:px-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3`}
      >
        <div className="min-w-0">
          <div className="text-[10px] font-bold uppercase tracking-wider text-slate-500">
            Akses Materi
          </div>
          <h2 className="text-base sm:text-lg font-bold text-slate-900 leading-tight">{cfg.title}</h2>
          <p className="text-xs text-slate-600 mt-0.5 line-clamp-2">{cfg.subtitle}</p>
        </div>
        {role === 'guru' && (
          <button
            type="button"
            onClick={() => {
              if (showForm && !editingId) {
                setShowForm(false);
              } else {
                openNewForm();
              }
            }}
            className={`inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-white bg-gradient-to-r ${cfg.btnGradient} rounded-lg shadow-xs transition-all whitespace-nowrap shrink-0 cursor-pointer`}
          >
            <Plus className="w-3.5 h-3.5" />
            {cfg.addBtn}
          </button>
        )}
      </div>

      {/* Filters */}
      <div
        className={`bg-white border ${cfg.filterBorderClass} rounded-xl p-2.5 sm:px-3.5 flex flex-col md:flex-row md:items-center justify-between gap-2.5 shadow-xs`}
      >
        <div className="flex flex-wrap items-center gap-2">
          <select
            value={effectiveGradeFilter}
            disabled={lockClassSelection}
            onChange={(e) => handleGradeFilterChange(e.target.value)}
            aria-label="Filter Tingkat Kelas Materi"
            className={`px-2.5 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 ${cfg.ringClass}`}
          >
            {!lockClassSelection && <option value="ALL">Semua Tingkat</option>}
            {gradeLevelOptions.map((lvl) => (
              <option key={lvl} value={lvl}>
                Tingkat {lvl}
              </option>
            ))}
          </select>
          <div className="inline-flex items-center gap-1.5">
            <select
              value={effectiveClassFilter}
              disabled={lockClassSelection}
              onChange={(e) => setClassFilter(e.target.value)}
              aria-label="Filter Kelas Materi"
              className={`px-2.5 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 ${cfg.ringClass}`}
            >
              {!lockClassSelection && <option value="ALL">Semua Kelas</option>}
              {visibleFilterClasses.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
            {lockClassSelection && (
              <span className="inline-flex items-center gap-1 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-md whitespace-nowrap">
                <Lock className="w-2.5 h-2.5" />
                Terkunci
              </span>
            )}
          </div>
          <select
            value={subjectFilter}
            onChange={(e) => setSubjectFilter(e.target.value)}
            className={`px-2.5 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 ${cfg.ringClass}`}
          >
            <option value="ALL">Semua Mata Pelajaran</option>
            {filterSubjectOptions.map((s) => (
              <option key={s} value={s}>
                {s}
              </option>
            ))}
          </select>
        </div>

        <div className="relative w-full md:w-64">
          <Search className="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder={`Cari ${cfg.title.toLowerCase()}...`}
            className={`w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 ${cfg.ringClass}`}
          />
        </div>
      </div>

      {/* Add / Edit Form (Guru & Admin & Sekretaris) */}
      {showForm && role === 'guru' && (
        <form
          onSubmit={handleSubmit}
          className="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-xs"
        >
          <div className={`h-1 w-full bg-gradient-to-r ${cfg.topBarGradient}`} />
          <div className="p-4 space-y-3">
            <div className="flex items-center justify-between border-b border-slate-100 pb-2.5">
              <h3 className="text-sm font-semibold text-slate-900">
                {editingId ? cfg.formTitleEdit : cfg.formTitleNew}
              </h3>
              <button
                type="button"
                onClick={() => {
                  setShowForm(false);
                  setEditingId(null);
                  setFormError('');
                }}
                className="text-xs font-medium text-slate-500 hover:text-slate-800 cursor-pointer"
              >
                Tutup
              </button>
            </div>

            {formError && (
              <div className="text-xs font-medium text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-3.5 py-2.5">
                {formError}
              </div>
            )}

            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
              <div className="md:col-span-2">
                <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                  {cfg.titleLabel}
                </label>
                <input
                  type="text"
                  required
                  placeholder={cfg.titlePlaceholder}
                  value={title}
                  onChange={(e) => setTitle(e.target.value)}
                  className={`w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 ${cfg.ringClass}`}
                />
              </div>
              <div>
                <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                  Mata Pelajaran
                </label>
                <select
                  value={subject}
                  onChange={(e) => setSubject(e.target.value)}
                  className={`w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 ${cfg.ringClass}`}
                >
                  {availableSubjects.map((s) => (
                    <option key={s} value={s}>
                      {s}
                    </option>
                  ))}
                </select>
              </div>
              {section === 'materi' ? (
                <div>
                  <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                    Jenis Materi
                  </label>
                  <select
                    value={type}
                    onChange={(e) => setType(e.target.value as MaterialType)}
                    className={`w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 ${cfg.ringClass}`}
                  >
                    <option value="Modul">Modul</option>
                    <option value="Ringkasan">Ringkasan</option>
                    <option value="Video">Video</option>
                    <option value="Tautan">Tautan</option>
                  </select>
                </div>
              ) : (
                <div>
                  <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                    Kategori
                  </label>
                  <div className="px-2.5 py-1.5 text-xs font-semibold text-slate-700 bg-slate-50 border border-slate-200 rounded-lg">
                    {cfg.badgeLabel}
                  </div>
                </div>
              )}

              <div>
                <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                  Nama Guru Penyusun
                </label>
                <input
                  type="text"
                  value={authorName}
                  onChange={(e) => setAuthorName(e.target.value)}
                  className={`w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 ${cfg.ringClass}`}
                />
              </div>

              <div className="md:col-span-2 lg:col-span-3">
                <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                  {cfg.urlLabel}
                </label>
                <input
                  type="url"
                  required={cfg.urlRequired}
                  placeholder={cfg.urlPlaceholder}
                  value={resourceUrl}
                  onChange={(e) => setResourceUrl(e.target.value)}
                  className={`w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 ${cfg.ringClass}`}
                />
              </div>

              <div className="md:col-span-2 lg:col-span-4 p-3 rounded-lg border border-slate-200 bg-slate-50/70 space-y-2.5">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="text-[11px] font-semibold text-slate-800">
                      Target Kelas (Bisa Pilih Lebih dari Satu)
                    </span>
                    {lockClassSelection && lockedClassObj ? (
                      <span className="inline-flex items-center gap-1 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-md">
                        <Lock className="w-2.5 h-2.5" />
                        Terkunci: {lockedClassObj.name}
                      </span>
                    ) : (
                      <span className="text-[11px] font-semibold text-indigo-700 bg-indigo-50 border border-indigo-200 px-2 py-0.5 rounded-md">
                        {selectedClassIds.includes('ALL')
                          ? 'Semua Kelas'
                          : selectedClassIds.length === 0
                            ? 'Belum ada kelas dipilih'
                            : `${selectedClassIds.length} Kelas dipilih`}
                      </span>
                    )}
                  </div>

                  {!lockClassSelection && (
                    <div className="flex flex-wrap items-center gap-2">
                      <select
                        value={formGradeFilter}
                        onChange={(e) => setFormGradeFilter(e.target.value)}
                        aria-label="Filter Tingkat Target Kelas"
                        className={`px-2.5 py-1 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 focus:outline-none focus:ring-2 ${cfg.ringClass}`}
                      >
                        <option value="ALL">Semua Tingkat</option>
                        {gradeLevelOptions.map((lvl) => (
                          <option key={lvl} value={lvl}>
                            Tingkat {lvl}
                          </option>
                        ))}
                      </select>
                      <button
                        type="button"
                        onClick={handleToggleVisibleGradeClasses}
                        className="px-2.5 py-1 text-[11px] font-semibold text-indigo-700 bg-white hover:bg-indigo-50 border border-indigo-200 rounded-lg transition-colors cursor-pointer"
                      >
                        {formGradeFilter === 'ALL'
                          ? 'Pilih Semua Kelas'
                          : `Pilih Semua Tingkat ${formGradeFilter}`}
                      </button>
                      {selectedClassIds.length > 0 && !selectedClassIds.includes('ALL') && (
                        <button
                          type="button"
                          onClick={() => setSelectedClassIds([])}
                          className="px-2 py-1 text-[11px] font-medium text-slate-600 hover:text-rose-700 bg-white border border-slate-200 rounded-lg cursor-pointer"
                        >
                          Reset
                        </button>
                      )}
                    </div>
                  )}
                </div>

                {!lockClassSelection && (
                  <>
                    <div className="flex flex-wrap gap-1.5">
                      <label
                        className={`inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs font-semibold cursor-pointer transition-colors ${
                          selectedClassIds.includes('ALL')
                            ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                            : 'bg-white text-slate-700 border-slate-300 hover:border-indigo-300'
                        }`}
                      >
                        <input
                          type="checkbox"
                          checked={selectedClassIds.includes('ALL')}
                          onChange={handleToggleAllTargets}
                          className="sr-only"
                        />
                        <span>Semua Kelas</span>
                      </label>

                      {visibleFormClasses.map((c) => {
                        const checked =
                          !selectedClassIds.includes('ALL') && selectedClassIds.includes(c.id);
                        return (
                          <label
                            key={c.id}
                            className={`inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs font-medium cursor-pointer transition-colors ${
                              checked
                                ? 'bg-indigo-50 text-indigo-800 border-indigo-400 font-semibold'
                                : 'bg-white text-slate-700 border-slate-300 hover:border-slate-400'
                            }`}
                          >
                            <input
                              type="checkbox"
                              checked={checked}
                              onChange={() => handleToggleTargetClass(c.id)}
                              className="w-3.5 h-3.5 accent-indigo-600 rounded cursor-pointer"
                            />
                            <span>{c.name}</span>
                          </label>
                        );
                      })}
                    </div>
                    {!selectedClassIds.includes('ALL') && selectedClassIds.length > 0 && (
                      <div className="text-[11px] text-slate-600">
                        Dipilih:{' '}
                        <span className="font-semibold text-slate-800">
                          {formatMaterialClassNames(selectedClassIds, classById)}
                        </span>
                      </div>
                    )}
                  </>
                )}
              </div>
            </div>

            <div>
              <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                {cfg.summaryLabel}
              </label>
              <input
                type="text"
                required
                placeholder={cfg.summaryPlaceholder}
                value={summary}
                onChange={(e) => setSummary(e.target.value)}
                className={`w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 ${cfg.ringClass}`}
              />
            </div>

            <div>
              <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                {cfg.contentLabel}
              </label>
              <textarea
                rows={section === 'video' || section === 'latihan' ? 2 : 3}
                required={cfg.contentRequired}
                placeholder={cfg.contentPlaceholder}
                value={content}
                onChange={(e) => setContent(e.target.value)}
                className={`w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 ${cfg.ringClass}`}
              />
            </div>

            {/* Gambar dari Galeri Folder Tersimpan (Google Drive) */}
            <div className="p-3 rounded-lg border border-slate-200 bg-slate-50/70 space-y-2.5">
              <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                  <div className="text-xs font-bold text-slate-800">
                    Gambar Sampul / Ilustrasi (Opsional)
                  </div>
                  <div className="text-[11px] text-slate-500">
                    Pilih dari <span className="font-semibold">Galeri Folder Tersimpan (Google Drive)</span> atau unggah gambar baru.
                  </div>
                </div>
                <div className="flex flex-wrap items-center gap-1.5 shrink-0">
                  <button
                    type="button"
                    onClick={openMediaModal}
                    className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg transition-colors cursor-pointer"
                  >
                    <FolderOpen className="w-3.5 h-3.5" />
                    Pilih dari Galeri Drive
                  </button>
                  {coverImage && (
                    <button
                      type="button"
                      onClick={() => setCoverImage('')}
                      className="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg transition-colors cursor-pointer"
                    >
                      <X className="w-3 h-3" />
                      Hapus Gambar
                    </button>
                  )}
                </div>
              </div>

              <div className="flex items-center gap-3">
                <div className="w-20 h-12 rounded-md border border-slate-200 bg-white overflow-hidden flex items-center justify-center shrink-0">
                  {coverImage ? (
                    <img
                      src={resolveMediaAssetUrl(coverImage)}
                      alt="Preview Gambar"
                      className="w-full h-full object-cover"
                    />
                  ) : (
                    <ImagePlus className="w-4 h-4 text-slate-400" />
                  )}
                </div>
                <div className="min-w-0 flex-1">
                  <div className="text-xs font-semibold text-slate-700 truncate">
                    {coverImage ? coverImage.split('/').pop() : 'Belum ada gambar dipilih'}
                  </div>
                  <div className="text-[11px] text-slate-500 truncate font-mono">
                    {coverImage || `Google Drive: ${mediaDriveFolderId}`}
                  </div>
                </div>
              </div>
            </div>

            <div className="flex items-center justify-end gap-2">
              <button
                type="button"
                onClick={() => {
                  setShowForm(false);
                  setEditingId(null);
                  setFormError('');
                }}
                className="px-3.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer"
              >
                Batal
              </button>
              <button
                type="submit"
                disabled={saving}
                className={`px-3.5 py-1.5 text-xs font-semibold text-white bg-gradient-to-r ${cfg.btnGradient} disabled:opacity-50 rounded-lg cursor-pointer`}
              >
                {saving ? 'Menyimpan...' : editingId ? cfg.submitEdit : cfg.submitNew}
              </button>
            </div>
          </div>
        </form>
      )}

      {/* Grid Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3.5">
        {filtered.map((item) => {
          const itemTargetIds = normalizeMaterialTargetIds(item.classIds, item.classId);
          const targetClassName = formatMaterialClassNames(itemTargetIds, classById);
          const isCompleted = Boolean(completedIds[item.id]);
          const safeUrl = getSafeHttpUrl(item.resourceUrl);
          const ytId = section === 'video' ? extractYoutubeId(item.resourceUrl) : null;
          const rawCover = (item.coverImage || '').trim();
          const imgSrc =
            (rawCover ? resolveMediaAssetUrl(rawCover) : '') ||
            (ytId ? `https://i.ytimg.com/vi/${ytId}/hqdefault.jpg` : '');
          const showImg = Boolean(imgSrc) && !failedImages[item.id];
          const accent = getSubjectAccent(item.subject);
          const isConfirmingDelete = confirmDeleteId === item.id;

          return (
            <article
              key={item.id}
              className="bg-white border border-slate-200/90 hover:border-slate-300 rounded-xl overflow-hidden flex flex-col justify-between shadow-xs hover:shadow-md hover:-translate-y-0.5 transition-all duration-150"
            >
              <div>
                <div className={`h-1 w-full bg-gradient-to-r ${accent.bar}`} />
                <div className="h-28 bg-slate-100 border-b border-slate-100 overflow-hidden relative">
                  {showImg ? (
                    <>
                      <img
                        src={imgSrc}
                        alt={`Ilustrasi ${item.title}`}
                        referrerPolicy="no-referrer"
                        onError={() =>
                          setFailedImages((prev) => ({ ...prev, [item.id]: true }))
                        }
                        className="w-full h-full object-cover"
                      />
                      {ytId && (
                        <div className="absolute inset-0 bg-slate-900/20 flex items-center justify-center pointer-events-none">
                          <div className="w-9 h-9 rounded-full bg-rose-600/90 text-white flex items-center justify-center shadow-md">
                            <PlayCircle className="w-4 h-4" />
                          </div>
                        </div>
                      )}
                    </>
                  ) : (
                    <div
                      className={`w-full h-full bg-gradient-to-br ${accent.fallback} flex flex-col items-center justify-center p-3 text-center`}
                    >
                      {renderSectionIcon(`w-6 h-6 ${accent.text} mb-1`)}
                      <span className="text-[11px] font-semibold text-slate-700 line-clamp-1">
                        {item.subject} · {item.type}
                      </span>
                    </div>
                  )}
                </div>

                <div className="p-3.5 space-y-1.5">
                  <div className="text-[11px] text-slate-500 truncate">
                    <span className={`font-semibold ${accent.text}`}>{item.subject}</span> ·{' '}
                    {targetClassName} · {item.type}
                  </div>
                  <h3 className="text-sm font-bold text-slate-900 leading-snug line-clamp-2">
                    {item.title}
                  </h3>
                  <p className="text-xs text-slate-600 line-clamp-2 leading-relaxed">
                    {item.summary}
                  </p>
                  {safeUrl && (section === 'video' || section === 'latihan' || section === 'tugas') && (
                    <a
                      href={safeUrl}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="inline-flex items-center gap-1 max-w-full px-2 py-0.5 rounded-md bg-slate-50 hover:bg-slate-100 border border-slate-200 text-[10px] font-medium text-slate-700 transition-colors"
                    >
                      <Link2 className="w-2.5 h-2.5 shrink-0 text-slate-500" />
                      <span className="truncate">{formatUrlHost(safeUrl)}</span>
                      <ExternalLink className="w-2.5 h-2.5 shrink-0 text-slate-400" />
                    </a>
                  )}
                </div>
              </div>

              <div className="px-3.5 py-2.5 border-t border-slate-100 bg-slate-50/40 space-y-2">
                <div className="flex items-center justify-between gap-2 text-[11px]">
                  <span className="text-slate-500 truncate">{item.authorName}</span>
                  {isCompleted && (
                    <span className="inline-flex items-center gap-0.5 font-semibold text-emerald-700 shrink-0">
                      <Check className="w-3 h-3" />
                      Selesai
                    </span>
                  )}
                </div>

                <div className="flex items-center justify-between gap-1.5">
                  <div className="flex items-center gap-1.5 min-w-0">
                    {safeUrl && (section === 'video' || section === 'latihan') && (
                      <a
                        href={safeUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        className={`inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold text-white bg-gradient-to-r ${cfg.btnGradient} rounded-md transition-colors whitespace-nowrap`}
                      >
                        <ExternalLink className="w-3 h-3" />
                        {cfg.externalActionLabel}
                      </a>
                    )}
                    <button
                      type="button"
                      onClick={() => setSelectedMaterial(item)}
                      className={`inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer ${accent.btn}`}
                    >
                      <BookOpen className="w-3 h-3" />
                      {cfg.cardActionLabel}
                    </button>
                  </div>
                  {(role === 'guru' || isAdmin) && (
                    <div className="flex items-center gap-0.5 shrink-0">
                      {role === 'guru' && (
                        <button
                          type="button"
                          onClick={() => openEditForm(item)}
                          title="Edit"
                          className="p-1 text-indigo-600 hover:bg-indigo-50 rounded-md transition-colors cursor-pointer"
                        >
                          <Edit3 className="w-3.5 h-3.5" />
                        </button>
                      )}
                      {isAdmin && (
                        <button
                          type="button"
                          onClick={() =>
                            setConfirmDeleteId((prev) => (prev === item.id ? null : item.id))
                          }
                          title="Hapus"
                          className="p-1 text-rose-600 hover:bg-rose-50 rounded-md transition-colors cursor-pointer"
                        >
                          <Trash2 className="w-3.5 h-3.5" />
                        </button>
                      )}
                    </div>
                  )}
                </div>

                {isConfirmingDelete && isAdmin && (
                  <div className="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-rose-50 border border-rose-200 text-[11px]">
                    <span className="font-medium text-rose-800">Hapus item ini?</span>
                    <div className="flex items-center gap-1">
                      <button
                        type="button"
                        onClick={() => setConfirmDeleteId(null)}
                        className="px-2 py-0.5 text-slate-600 bg-white border border-slate-200 rounded-md hover:bg-slate-100 cursor-pointer"
                      >
                        Batal
                      </button>
                      <button
                        type="button"
                        disabled={deletingId === item.id}
                        onClick={() => handleDelete(item.id)}
                        className="px-2 py-0.5 font-semibold text-white bg-rose-600 hover:bg-rose-700 disabled:opacity-50 rounded-md cursor-pointer"
                      >
                        {deletingId === item.id ? '...' : 'Hapus'}
                      </button>
                    </div>
                  </div>
                )}
              </div>
            </article>
          );
        })}

        {filtered.length === 0 && (
          <div className="sm:col-span-2 lg:col-span-3 xl:col-span-4 bg-white border border-slate-200 rounded-xl p-8 text-center text-xs text-slate-500">
            {cfg.emptyText}
          </div>
        )}
      </div>

      {/* Modal Reader for Selected Item */}
      {selectedMaterial && (
        <div className="fixed inset-0 z-50 bg-slate-900/25 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white border border-slate-200 rounded-xl max-w-xl w-full max-h-[86vh] flex flex-col overflow-hidden shadow-xl">
            <div className={`h-1 w-full bg-gradient-to-r ${cfg.topBarGradient}`} />
            <div className="px-5 py-3.5 border-b border-slate-200 flex items-start justify-between gap-3">
              <div className="min-w-0">
                <div className="text-[11px] text-slate-500 mb-0.5">
                  <span className="font-semibold text-indigo-700">
                    {selectedMaterial.subject}
                  </span>{' '}
                  ·{' '}
                  {formatMaterialClassNames(
                    normalizeMaterialTargetIds(
                      selectedMaterial.classIds,
                      selectedMaterial.classId
                    ),
                    classById
                  )}{' '}
                  · {selectedMaterial.type} · {selectedMaterial.publishedAt}
                </div>
                <h3 className="text-base font-bold text-slate-900 leading-snug">{selectedMaterial.title}</h3>
              </div>
              <button
                type="button"
                onClick={() => setSelectedMaterial(null)}
                aria-label="Tutup"
                className="p-1 text-slate-500 hover:text-slate-900 hover:bg-slate-100 rounded-lg cursor-pointer shrink-0"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            <div className="p-5 overflow-y-auto space-y-3 text-xs sm:text-sm text-slate-700 leading-relaxed">
              {selectedYoutubeId && (
                <div className="aspect-video w-full rounded-lg overflow-hidden border border-slate-200 bg-slate-900">
                  <iframe
                    src={`https://www.youtube-nocookie.com/embed/${selectedYoutubeId}`}
                    title={selectedMaterial.title}
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                    allowFullScreen
                    className="w-full h-full"
                  />
                </div>
              )}

              {!selectedYoutubeId &&
                selectedMaterial.coverImage &&
                !failedImages[selectedMaterial.id] && (
                  <div className="rounded-lg overflow-hidden border border-slate-200 bg-slate-100">
                    <img
                      src={resolveMediaAssetUrl(selectedMaterial.coverImage)}
                      alt={`Ilustrasi ${selectedMaterial.title}`}
                      onError={() =>
                        setFailedImages((prev) => ({
                          ...prev,
                          [selectedMaterial.id]: true,
                        }))
                      }
                      className="w-full max-h-56 object-cover"
                    />
                  </div>
                )}

              <p className="font-medium text-slate-900">{selectedMaterial.summary}</p>

              {selectedSafeUrl && (
                <div className="flex items-center justify-between gap-2.5 p-2.5 rounded-lg bg-slate-50 border border-slate-200">
                  <div className="min-w-0 flex items-center gap-2 text-xs text-slate-700">
                    <Link2 className="w-3.5 h-3.5 text-indigo-600 shrink-0" />
                    <span className="truncate font-mono text-[11px]">{selectedSafeUrl}</span>
                  </div>
                  <a
                    href={selectedSafeUrl}
                    target="_blank"
                    rel="noopener noreferrer"
                    className={`inline-flex items-center gap-1 px-2.5 py-1.5 text-[11px] font-semibold text-white bg-gradient-to-r ${cfg.btnGradient} rounded-md shrink-0`}
                  >
                    {cfg.externalActionLabel}
                    <ExternalLink className="w-3 h-3" />
                  </a>
                </div>
              )}

              {selectedMaterial.content && (
                <div className="whitespace-pre-line bg-gradient-to-br from-slate-50 to-indigo-50/30 border border-slate-200 rounded-lg p-3.5 text-xs sm:text-sm text-slate-800">
                  {selectedMaterial.content}
                </div>
              )}

              <div className="text-[11px] text-slate-500">
                Disusun oleh: {selectedMaterial.authorName}
              </div>
            </div>

            <div className="px-5 py-3 border-t border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2.5">
              <button
                type="button"
                onClick={() => toggleCompleted(selectedMaterial.id)}
                className={`inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg border transition-colors cursor-pointer ${
                  completedIds[selectedMaterial.id]
                    ? 'bg-emerald-50 border-emerald-600 text-emerald-800'
                    : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-100'
                }`}
              >
                <Check className="w-3.5 h-3.5" />
                {completedIds[selectedMaterial.id] ? cfg.doneLabelOn : cfg.doneLabelOff}
              </button>

              <div className="flex items-center gap-2">
                {selectedSafeUrl && (
                  <a
                    href={selectedSafeUrl}
                    target="_blank"
                    rel="noopener noreferrer"
                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-gradient-to-r ${cfg.btnGradient} rounded-lg transition-colors`}
                  >
                    {cfg.externalActionLabel}
                    <ExternalLink className="w-3.5 h-3.5" />
                  </a>
                )}
                <button
                  type="button"
                  onClick={() => setSelectedMaterial(null)}
                  className="px-3.5 py-1.5 text-xs font-semibold text-slate-700 bg-slate-200/70 hover:bg-slate-200 rounded-lg cursor-pointer"
                >
                  Tutup
                </button>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Modal Galeri Folder Tersimpan (Google Drive) */}
      {mediaModalOpen && (
        <div
          className="fixed inset-0 z-[60] bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
          onClick={(e) => {
            if (e.target === e.currentTarget) setMediaModalOpen(false);
          }}
        >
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
                  onClick={() => void loadMediaLibrary()}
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

              <div className="flex flex-wrap items-center justify-between gap-3 p-4 rounded-xl bg-indigo-50/70 border border-indigo-200/80">
                <div>
                  <span className="text-xs font-bold text-indigo-950 block">
                    Unggah Gambar Baru ke Google Drive
                  </span>
                  <span className="text-[11px] text-slate-600">
                    File akan otomatis disimpan ke folder Drive ID <span className="font-mono">{mediaDriveFolderId}</span>
                  </span>
                </div>
                <div>
                  <input
                    type="file"
                    accept="image/png,image/jpeg,image/webp,image/gif"
                    onChange={handleMediaUpload}
                    disabled={mediaUploading}
                    className="hidden"
                    id="mat-media-upload-input"
                  />
                  <label
                    htmlFor="mat-media-upload-input"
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
                <div className="py-16 text-center text-sm text-slate-500">
                  Memuat galeri dari Google Drive...
                </div>
              ) : mediaItems.length === 0 ? (
                <div className="py-16 text-center text-sm text-slate-500">
                  Belum ada file gambar terbaca di folder Google Drive ini.
                </div>
              ) : (
                <div className="grid grid-cols-2 sm:grid-cols-3 gap-3.5">
                  {mediaItems.map((item) => {
                    const isSelected = coverImage === item.url;
                    return (
                      <div
                        key={item.fileId || item.filename}
                        onClick={() => handleSelectMediaItem(item)}
                        className={`group relative rounded-xl border p-3 flex flex-col gap-2 hover:shadow-md transition-all cursor-pointer ${
                          isSelected
                            ? 'border-indigo-500 bg-indigo-50/50 ring-2 ring-indigo-200'
                            : 'border-slate-200 bg-slate-50/70 hover:border-indigo-400'
                        }`}
                      >
                        <div className="h-28 rounded-lg bg-white border border-slate-200 overflow-hidden flex items-center justify-center p-1">
                          <img
                            src={resolveMediaAssetUrl(item.url)}
                            alt={item.filename}
                            className="max-h-full max-w-full object-contain group-hover:scale-105 transition-transform"
                          />
                        </div>
                        <div className="min-w-0 space-y-0.5">
                          <span
                            className="text-xs font-bold text-slate-900 truncate block"
                            title={item.filename}
                          >
                            {item.filename}
                          </span>
                          <div className="flex items-center justify-between text-[10px] text-slate-500">
                            <span>{(item.sizeBytes / 1024).toFixed(1)} KB</span>
                            {item.isInUse ? (
                              <span
                                className="text-indigo-600 font-semibold"
                                title={item.usedBy.join(', ')}
                              >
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
                            {isSelected ? 'Terpilih' : 'Pilih'}
                          </button>
                          {isAdmin && !item.isInUse && (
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
                    );
                  })}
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
