import { Lock, MessageSquareHeart, Search, Send, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { api } from '../api.ts';
import type {
  ClassRoom,
  CurhatCategory,
  CurhatEntry,
  CurhatMood,
  CurhatStatus,
  Student,
  UserRole,
} from '../types.ts';

export type CurhatSection = 'tulis' | 'daftar';

interface CurhatViewProps {
  section: CurhatSection;
  classes: ClassRoom[];
  students: Student[];
  curhatList: CurhatEntry[];
  role: UserRole;
  isAdmin?: boolean;
  defaultClassId?: string;
  defaultStudentName?: string;
  lockSelection?: boolean;
  onNavigateSection?: (section: CurhatSection) => void;
  onRefresh: () => Promise<void>;
}

const CATEGORIES: CurhatCategory[] = ['Akademik', 'Pertemanan', 'Keluarga', 'Motivasi', 'Lainnya'];
const MOODS: CurhatMood[] = ['Cemas', 'Sedih', 'Lelah', 'Bingung', 'Berharap'];

export function CurhatView({
  section,
  classes,
  students,
  curhatList,
  role,
  isAdmin = false,
  defaultClassId,
  defaultStudentName,
  lockSelection = false,
  onNavigateSection,
  onRefresh,
}: CurhatViewProps) {
  const defaultClassObjPre = defaultClassId
    ? classes.find((c) => c.id === defaultClassId)
    : undefined;
  const lockClassSelection = Boolean(lockSelection && defaultClassObjPre);
  const lockStudentIdentity = Boolean(
    lockSelection && defaultStudentName && defaultStudentName.trim() !== ''
  );

  const [statusFilter, setStatusFilter] = useState<'ALL' | CurhatStatus>('ALL');
  const [classFilter, setClassFilter] = useState<string>(
    lockClassSelection && defaultClassObjPre ? defaultClassObjPre.id : 'ALL'
  );
  const [searchQuery, setSearchQuery] = useState<string>('');

  const gradeLevelOptions = useMemo(() => {
    const levels = Array.from(
      new Set(classes.map((c) => c.gradeLevel?.trim() || 'Lainnya'))
    );
    const rank = (lvl: string) => {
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

  const defaultClassObj = useMemo(
    () => (defaultClassId ? classes.find((c) => c.id === defaultClassId) : undefined),
    [classes, defaultClassId]
  );

  // Form Kirim Curhat (Siswa)
  const [isAnonymous, setIsAnonymous] = useState(true);
  const [selectedGradeLevel, setSelectedGradeLevel] = useState<string>(
    () => defaultClassObj?.gradeLevel?.trim() || ''
  );
  const [classId, setClassId] = useState(defaultClassObj?.id || '');
  const [studentName, setStudentName] = useState(defaultStudentName || '');
  const [category, setCategory] = useState<CurhatCategory>('Akademik');
  const [mood, setMood] = useState<CurhatMood>('Berharap');
  const [message, setMessage] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [submitSuccess, setSubmitSuccess] = useState('');

  // Teacher reply accordion state (hanya 1 kartu terbuka saat dibalas agar daftar tetap rapi)
  const [activeReplyId, setActiveReplyId] = useState<string | null>(null);
  const [replyDrafts, setReplyDrafts] = useState<Record<string, string>>({});
  const [savingReplyId, setSavingReplyId] = useState<string | null>(null);

  const effectiveGradeLevel = lockClassSelection && defaultClassObj
    ? defaultClassObj.gradeLevel?.trim() || 'Lainnya'
    : selectedGradeLevel === '' || gradeLevelOptions.includes(selectedGradeLevel)
    ? selectedGradeLevel
    : '';

  const classesByGrade = useMemo(() => {
    if (!effectiveGradeLevel) return [];
    return classes.filter(
      (c) => (c.gradeLevel?.trim() || 'Lainnya') === effectiveGradeLevel
    );
  }, [classes, effectiveGradeLevel]);

  const effectiveClassId = lockClassSelection && defaultClassObj
    ? defaultClassObj.id
    : classesByGrade.some((c) => c.id === classId)
    ? classId
    : '';

  const effectiveStudentName = lockStudentIdentity
    ? (defaultStudentName || '').trim()
    : studentName;

  const effectiveListClassFilter = lockClassSelection && defaultClassObj
    ? defaultClassObj.id
    : classFilter;

  const studentsInClass = useMemo(
    () =>
      effectiveClassId
        ? students.filter((s) => s.classId === effectiveClassId && s.status === 'Aktif')
        : [],
    [students, effectiveClassId]
  );

  const waitingCount = curhatList.filter((c) => c.status === 'Menunggu').length;
  const repliedCount = curhatList.filter((c) => c.status === 'Ditanggapi').length;
  const doneCount = curhatList.filter((c) => c.status === 'Selesai').length;

  const filteredCurhat = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    return curhatList.filter((c) => {
      const matchStatus = statusFilter === 'ALL' || c.status === statusFilter;
      const matchClass =
        effectiveListClassFilter === 'ALL' || c.classId === effectiveListClassFilter;
      const matchSearch =
        !q ||
        c.message.toLowerCase().includes(q) ||
        c.studentName.toLowerCase().includes(q) ||
        c.category.toLowerCase().includes(q);
      return matchStatus && matchClass && matchSearch;
    });
  }, [curhatList, statusFilter, effectiveListClassFilter, searchQuery]);

  async function handleSubmitCurhat(e: React.FormEvent) {
    e.preventDefault();
    if (!effectiveClassId || !message.trim()) return;
    setSubmitting(true);
    setSubmitSuccess('');
    try {
      await api.createCurhat({
        studentName: isAnonymous ? 'Siswa Anonim' : effectiveStudentName || 'Siswa',
        isAnonymous,
        classId: effectiveClassId,
        category,
        mood,
        message,
      });
      setMessage('');
      setSubmitSuccess(
        'Ceritamu berhasil dikirim ke ruang aman wali kelas & konselor. Terima kasih sudah berani bercerita.'
      );
      await onRefresh();
    } finally {
      setSubmitting(false);
    }
  }

  async function handleSendReply(entry: CurhatEntry, nextStatus: CurhatStatus) {
    const replyText = replyDrafts[entry.id] ?? entry.teacherReply;
    setSavingReplyId(entry.id);
    try {
      await api.replyCurhat(entry.id, {
        teacherReply: replyText,
        status: nextStatus,
      });
      setActiveReplyId(null);
      await onRefresh();
    } finally {
      setSavingReplyId(null);
    }
  }

  async function handleDelete(id: string) {
    await api.deleteCurhat(id);
    if (activeReplyId === id) setActiveReplyId(null);
    await onRefresh();
  }

  const sectionMeta: Record<CurhatSection, { title: string; description: string }> = {
    tulis: {
      title: 'Ruang Curhat — Tulis Curhat Baru',
      description:
        'Saluran komunikasi aman bagi siswa untuk menyampaikan kendala belajar, pertemanan, maupun perasaan secara terbuka atau anonim.',
    },
    daftar: {
      title: 'Ruang Curhat — Daftar Ruang Curhat',
      description:
        'Daftar pesan curhat siswa beserta status pemantauan, pencarian kelas, dan tanggapan dari wali kelas atau konselor BK.',
    },
  };

  return (
    <div className="space-y-6">
      {/* Header Top */}
      <div className="bg-gradient-to-r from-rose-50/90 via-white to-pink-50/80 border border-rose-200/70 rounded-2xl p-5 sm:px-6 flex flex-col gap-4 shadow-xs">
        <div
          className={`flex flex-wrap items-start justify-between gap-3 ${
            section === 'daftar' ? 'border-b border-rose-200/60 pb-4' : ''
          }`}
        >
          <div>
            <h2 className="text-xl font-bold text-slate-900">{sectionMeta[section].title}</h2>
            <p className="text-sm text-slate-600 mt-1">{sectionMeta[section].description}</p>
          </div>

          {onNavigateSection && (
            <button
              type="button"
              onClick={() => onNavigateSection(section === 'tulis' ? 'daftar' : 'tulis')}
              className="text-xs font-semibold text-rose-700 hover:text-rose-800 hover:underline whitespace-nowrap shrink-0 cursor-pointer pt-1"
            >
              {section === 'tulis' ? 'Buka Daftar Ruang Curhat →' : '+ Tulis Curhat Baru'}
            </button>
          )}
        </div>

        {section === 'daftar' && (
          <div className="inline-flex flex-wrap items-center gap-1 p-1 bg-rose-100/70 rounded-xl self-start">
            {(['ALL', 'Menunggu', 'Ditanggapi', 'Selesai'] as const).map((st) => (
              <button
                key={st}
                type="button"
                onClick={() => setStatusFilter(st)}
                className={`px-3 py-1.5 text-xs font-semibold rounded-lg transition-colors whitespace-nowrap shrink-0 cursor-pointer ${
                  statusFilter === st
                    ? 'bg-gradient-to-r from-rose-600 to-pink-600 text-white shadow-xs'
                    : 'text-rose-900 hover:bg-white/70'
                }`}
              >
                {st === 'ALL' ? `Semua (${curhatList.length})` : st}
              </button>
            ))}
          </div>
        )}
      </div>

      {/* SECTION 1: TULIS CURHAT BARU */}
      {section === 'tulis' && (
      <form
        onSubmit={handleSubmitCurhat}
        className="bg-white border border-rose-200/80 rounded-2xl overflow-hidden shadow-xs"
      >
        <div className="h-1.5 w-full bg-gradient-to-r from-rose-500 via-pink-500 to-indigo-500" />
        <div className="p-6 space-y-4">
          <div className="flex flex-col gap-1.5 border-b border-slate-100 pb-3">
            <div className="flex items-center gap-2.5">
              <span className="p-2 rounded-lg bg-rose-100 text-rose-700 shrink-0">
                <MessageSquareHeart className="w-4 h-4" />
              </span>
              <h3 className="text-base font-semibold text-slate-900">Tulis Curhat Baru</h3>
            </div>
            <div className="flex items-center gap-1.5 text-xs text-slate-500">
              <Lock className="w-3.5 h-3.5 text-rose-500 shrink-0" />
              <span>Identitas dapat dirahasiakan (Anonim) &amp; dijaga wali kelas/BK</span>
            </div>
          </div>

          {submitSuccess && (
            <div className="text-xs text-emerald-800 bg-emerald-50 border border-emerald-200 rounded-xl p-3 leading-relaxed">
              {submitSuccess}
            </div>
          )}

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label
                htmlFor="curhat-grade-level"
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
                id="curhat-grade-level"
                value={effectiveGradeLevel}
                disabled={lockClassSelection}
                onChange={(e) => {
                  setSelectedGradeLevel(e.target.value);
                  setClassId('');
                }}
                aria-label="Pilih Kelas Tingkat"
                className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-rose-500"
              >
                {!lockClassSelection && <option value="">-- Pilih Kelas Tingkat --</option>}
                {gradeLevelOptions.map((lvl) => (
                  <option key={lvl} value={lvl}>
                    {lvl}
                  </option>
                ))}
              </select>
            </div>

            <div>
              <label
                htmlFor="curhat-class-select"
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
                id="curhat-class-select"
                value={effectiveClassId}
                onChange={(e) => setClassId(e.target.value)}
                disabled={lockClassSelection || !effectiveGradeLevel || classesByGrade.length === 0}
                aria-label="Pilih Kelas"
                className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-rose-500"
              >
                {!effectiveGradeLevel ? (
                  <option value="">-- Pilih Kelas Tingkat Dulu --</option>
                ) : classesByGrade.length === 0 ? (
                  <option value="">Belum ada kelas</option>
                ) : (
                  <>
                    {!lockClassSelection && <option value="">-- Pilih Kelas --</option>}
                    {classesByGrade.map((c) => (
                      <option key={c.id} value={c.id}>
                        {c.name}
                      </option>
                    ))}
                  </>
                )}
              </select>
            </div>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                Privasi Pengirim
              </label>
              <div className="grid grid-cols-2 gap-1.5 p-1 bg-rose-50 rounded-lg">
                <button
                  type="button"
                  onClick={() => setIsAnonymous(true)}
                  className={`py-1.5 px-2 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer ${
                    isAnonymous
                      ? 'bg-gradient-to-r from-rose-600 to-pink-600 text-white shadow-xs'
                      : 'text-rose-900 hover:bg-white/70'
                  }`}
                >
                  Kirim Anonim
                </button>
                <button
                  type="button"
                  onClick={() => setIsAnonymous(false)}
                  className={`py-1.5 px-2 text-xs font-semibold rounded-md transition-colors whitespace-nowrap cursor-pointer ${
                    !isAnonymous
                      ? 'bg-gradient-to-r from-rose-600 to-pink-600 text-white shadow-xs'
                      : 'text-rose-900 hover:bg-white/70'
                  }`}
                >
                  Tampilkan Nama
                </button>
              </div>
            </div>

            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1.5">Topik</label>
              <select
                value={category}
                onChange={(e) => setCategory(e.target.value as CurhatCategory)}
                className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-rose-500"
              >
                {CATEGORIES.map((cat) => (
                  <option key={cat} value={cat}>
                    {cat}
                  </option>
                ))}
              </select>
            </div>

            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1.5">Perasaan</label>
              <select
                value={mood}
                onChange={(e) => setMood(e.target.value as CurhatMood)}
                className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-rose-500"
              >
                {MOODS.map((m) => (
                  <option key={m} value={m}>
                    {m}
                  </option>
                ))}
              </select>
            </div>
          </div>

          {!isAnonymous && (
            <div>
              <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                <span className="inline-flex items-center gap-1.5">
                  <span>Nama Siswa</span>
                  {lockStudentIdentity && (
                    <span className="inline-flex items-center gap-0.5 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded-md">
                      <Lock className="w-2.5 h-2.5" />
                      Terkunci
                    </span>
                  )}
                </span>
              </label>
              <input
                type="text"
                list={lockStudentIdentity ? undefined : 'curhat-student-options'}
                required={!isAnonymous}
                readOnly={lockStudentIdentity}
                disabled={lockStudentIdentity}
                placeholder="Ketik atau pilih nama kamu..."
                value={effectiveStudentName}
                onChange={(e) => {
                  if (!lockStudentIdentity) setStudentName(e.target.value);
                }}
                className="w-full sm:max-w-md px-3 py-2 text-sm border border-slate-300 rounded-lg disabled:bg-slate-100 disabled:text-slate-600 focus:outline-none focus:ring-2 focus:ring-rose-500"
              />
              {!lockStudentIdentity && (
                <datalist id="curhat-student-options">
                  {studentsInClass.map((s) => (
                    <option key={s.id} value={s.name} />
                  ))}
                </datalist>
              )}
            </div>
          )}

          <div>
            <label className="block text-xs font-semibold text-slate-700 mb-1.5">
              Cerita atau Keluh Kesah
            </label>
            <textarea
              rows={3}
              required
              value={message}
              onChange={(e) => setMessage(e.target.value)}
              placeholder="Ceritakan apa yang sedang kamu alami atau rasakan di kelas maupun di rumah..."
              className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-rose-500"
            />
          </div>

          <div className="flex justify-end">
            <button
              type="submit"
              disabled={submitting || !effectiveGradeLevel || !effectiveClassId || !message.trim()}
              className="inline-flex items-center justify-center gap-2 px-5 py-2.5 text-sm font-semibold text-white bg-gradient-to-r from-rose-600 to-pink-600 hover:from-rose-700 hover:to-pink-700 disabled:opacity-50 rounded-xl shadow-xs transition-all whitespace-nowrap cursor-pointer"
            >
              <Send className="w-4 h-4" />
              {submitting ? 'Mengirim...' : 'Kirim ke Ruang Curhat'}
            </button>
          </div>
        </div>
      </form>
      )}

      {/* SECTION 2: DAFTAR RUANG CURHAT */}
      {section === 'daftar' && (
      <div className="space-y-6">
        {/* 3-Column Summary Strip */}
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div className="bg-gradient-to-br from-amber-50/90 via-white to-orange-50/50 border border-amber-200/80 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1.5 w-full bg-gradient-to-r from-amber-500 to-orange-500" />
            <div className="px-5 py-4">
              <div className="text-xs font-semibold text-amber-800">Menunggu Tanggapan</div>
              <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
                {waitingCount}
              </div>
            </div>
          </div>
          <div className="bg-gradient-to-br from-sky-50/90 via-white to-blue-50/50 border border-sky-200/80 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1.5 w-full bg-gradient-to-r from-sky-500 to-blue-500" />
            <div className="px-5 py-4">
              <div className="text-xs font-semibold text-sky-800">Sudah Ditanggapi</div>
              <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
                {repliedCount}
              </div>
            </div>
          </div>
          <div className="bg-gradient-to-br from-emerald-50/90 via-white to-teal-50/50 border border-emerald-200/80 rounded-2xl overflow-hidden shadow-xs">
            <div className="h-1.5 w-full bg-gradient-to-r from-emerald-500 to-teal-500" />
            <div className="px-5 py-4">
              <div className="text-xs font-semibold text-emerald-800">Selesai</div>
              <div className="text-2xl font-bold text-slate-900 font-mono tabular-nums mt-1">
                {doneCount}
              </div>
            </div>
          </div>
        </div>

      <div className="space-y-4">
        {/* Filter & Pencarian Kotak Masuk */}
        <div className="bg-white border border-rose-100 rounded-2xl p-4 sm:px-5 flex flex-col gap-3 shadow-xs">
          <div className="border-b border-rose-100 pb-3">
            <h3 className="text-base font-semibold text-slate-900">Daftar Ruang Curhat</h3>
            <p className="text-xs text-slate-500 mt-0.5">
              Menampilkan {filteredCurhat.length} pesan curhat siswa
            </p>
          </div>

          <div className="flex flex-wrap items-center gap-3">
            <div className="inline-flex items-center gap-1.5">
              <select
                value={effectiveListClassFilter}
                disabled={lockClassSelection}
                onChange={(e) => setClassFilter(e.target.value)}
                aria-label="Filter kelas curhat"
                className="px-3 py-1.5 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-700 disabled:bg-slate-100 disabled:text-slate-600 disabled:opacity-80 focus:outline-none focus:ring-2 focus:ring-rose-500"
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

            <div className="relative w-full sm:w-64">
              <Search className="w-3.5 h-3.5 text-rose-500 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                placeholder="Cari topik atau isi curhat..."
                className="w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-rose-500"
              />
            </div>
          </div>
        </div>

        {/* Curhat Cards */}
        {filteredCurhat.map((entry) => {
          const clsName = classes.find((c) => c.id === entry.classId)?.name || 'Kelas';
          const draftValue = replyDrafts[entry.id] ?? entry.teacherReply;
          const isReplying = activeReplyId === entry.id;
          const topBar =
            entry.status === 'Menunggu'
              ? 'from-amber-400 to-orange-500'
              : entry.status === 'Ditanggapi'
              ? 'from-sky-500 to-blue-600'
              : 'from-emerald-500 to-teal-500';

          return (
            <article
              key={entry.id}
              className="bg-white border border-slate-200/90 rounded-2xl overflow-hidden shadow-xs"
            >
              <div className={`h-1 w-full bg-gradient-to-r ${topBar}`} />
              <div className="p-6 space-y-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                  <div>
                    <div className="text-xs text-slate-500">
                      <span className="font-semibold text-rose-700">{entry.category}</span> ·
                      Perasaan: {entry.mood} · {clsName} · {entry.createdAt}
                    </div>
                    <h4 className="text-base font-bold text-slate-900 mt-1">
                      {entry.isAnonymous ? 'Siswa Anonim' : entry.studentName}
                    </h4>
                  </div>

                  <div className="flex items-center gap-2 shrink-0">
                    <span
                      className={`text-xs font-semibold ${
                        entry.status === 'Menunggu'
                          ? 'text-amber-700'
                          : entry.status === 'Ditanggapi'
                          ? 'text-blue-700'
                          : 'text-emerald-700'
                      }`}
                    >
                      {entry.status === 'Menunggu'
                        ? 'Menunggu Tanggapan'
                        : entry.status === 'Ditanggapi'
                        ? 'Sudah Ditanggapi'
                        : 'Selesai'}
                    </span>
                    {isAdmin && (
                      <button
                        onClick={() => handleDelete(entry.id)}
                        title="Hapus curhat"
                        className="p-1.5 text-rose-600 hover:bg-rose-50 rounded-md transition-colors cursor-pointer"
                      >
                        <Trash2 className="w-4 h-4" />
                      </button>
                    )}
                  </div>
                </div>

                <p className="text-sm text-slate-800 leading-relaxed whitespace-pre-line">
                  {entry.message}
                </p>

                {/* Existing Teacher Reply Display */}
                {entry.teacherReply && !isReplying && (
                  <div className="bg-gradient-to-br from-indigo-50/70 to-sky-50/50 border border-indigo-100 rounded-xl p-4 space-y-1">
                    <div className="text-xs font-semibold text-indigo-800">
                      Tanggapan Wali Kelas / Konselor{entry.repliedAt ? ` · ${entry.repliedAt}` : ''}
                    </div>
                    <p className="text-sm text-slate-700 leading-relaxed whitespace-pre-line">
                      {entry.teacherReply}
                    </p>
                  </div>
                )}

                {/* Teacher Action Bar & Expandable Reply Editor */}
                {role === 'guru' && (
                  <div className="border-t border-slate-100 pt-3">
                    {!isReplying ? (
                      <div className="flex flex-wrap items-center justify-end gap-2">
                        <button
                          type="button"
                          onClick={() => setActiveReplyId(entry.id)}
                          className="px-3.5 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-lg transition-colors cursor-pointer"
                        >
                          {entry.teacherReply ? 'Ubah Tanggapan' : 'Tulis Tanggapan'}
                        </button>
                        {entry.status !== 'Selesai' && (
                          <button
                            type="button"
                            disabled={savingReplyId === entry.id}
                            onClick={() => handleSendReply(entry, 'Selesai')}
                            className="px-3.5 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg transition-colors cursor-pointer"
                          >
                            Tandai Selesai
                          </button>
                        )}
                      </div>
                    ) : (
                      <div className="space-y-3 pt-1">
                        <label className="block text-xs font-semibold text-slate-700">
                          Tanggapan Guru / Konselor BK
                        </label>
                        <textarea
                          rows={3}
                          value={draftValue}
                          onChange={(e) =>
                            setReplyDrafts((prev) => ({
                              ...prev,
                              [entry.id]: e.target.value,
                            }))
                          }
                          placeholder="Tulis respons yang suportif, solutif, dan menjaga kerahasiaan siswa..."
                          className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-600"
                        />
                        <div className="flex flex-wrap items-center justify-end gap-2">
                          <button
                            type="button"
                            onClick={() => setActiveReplyId(null)}
                            className="px-3.5 py-1.5 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer"
                          >
                            Batal
                          </button>
                          <button
                            type="button"
                            disabled={savingReplyId === entry.id}
                            onClick={() => handleSendReply(entry, 'Ditanggapi')}
                            className="px-3.5 py-1.5 text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-700 hover:to-blue-700 disabled:opacity-50 rounded-lg transition-colors cursor-pointer"
                          >
                            {savingReplyId === entry.id ? 'Menyimpan...' : 'Kirim Tanggapan'}
                          </button>
                          <button
                            type="button"
                            disabled={savingReplyId === entry.id}
                            onClick={() => handleSendReply(entry, 'Selesai')}
                            className="px-3.5 py-1.5 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg transition-colors cursor-pointer"
                          >
                            Kirim &amp; Selesai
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

        {filteredCurhat.length === 0 && (
          <div className="bg-white border border-slate-200 rounded-2xl p-12 text-center text-sm text-slate-500">
            Belum ada pesan curhat yang sesuai dengan filter.
          </div>
        )}
      </div>
      </div>
      )}
    </div>
  );
}
