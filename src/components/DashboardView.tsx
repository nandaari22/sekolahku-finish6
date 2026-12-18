import { useMemo } from 'react';
import {
  Award,
  BarChart3,
  CheckCircle2,
  GraduationCap,
  MessageSquareHeart,
  ShieldAlert,
  Users,
  Wifi,
  WifiOff,
} from 'lucide-react';
import type {
  MenuKey,
  SchoolState,
  Student,
  UserRole,
} from '../types.ts';

interface DashboardViewProps {
  state: SchoolState;
  role: UserRole;
  isAdmin?: boolean;
  onNavigate: (menu: MenuKey) => void;
  canNavigate?: (menu: MenuKey) => boolean;
}

export function DashboardView({
  state,
  role,
  isAdmin = false,
  onNavigate,
}: DashboardViewProps) {
  const today = new Date().toISOString().slice(0, 10);
  const formattedToday = new Date().toLocaleDateString('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  });

  const students = state?.students || [];
  const absences = state?.absences || [];
  const fullAttendance = state?.fullAttendance || [];
  const curhat = state?.curhat || [];
  const homeroomTeachers = state?.homeroomTeachers || [];
  const classes = state?.classes || [];
  const disciplineRecords = state?.disciplineRecords || [];

  const activeStudents = students.filter((s) => s.status === 'Aktif');
  const todayAbsences = absences.filter((a) => a.date === today);
  const todayFullClasses = fullAttendance.filter((f) => f.date === today);
  const pendingCurhat = curhat.filter((c) => c.status === 'Menunggu');

  const sakitCount = todayAbsences.filter((a) => a.status === 'Sakit').length;
  const izinCount = todayAbsences.filter((a) => a.status === 'Izin').length;
  const alphaCount = todayAbsences.filter((a) => a.status === 'Alpha').length;

  const teacherByClassId = new Map<string, string>();
  for (const t of homeroomTeachers) {
    if (t.classId) teacherByClassId.set(t.classId, t.name);
  }

  const classStats = classes.map((cls) => {
    const classStudents = activeStudents.filter((s) => s.classId === cls.id);
    const absToday = todayAbsences.filter((a) => a.classId === cls.id);
    const sCount = absToday.filter((a) => a.status === 'Sakit').length;
    const iCount = absToday.filter((a) => a.status === 'Izin').length;
    const aCount = absToday.filter((a) => a.status === 'Alpha').length;
    const isFullToday = todayFullClasses.some((f) => f.classId === cls.id);
    const studentCount = classStudents.length;
    const absTodayCount = absToday.length;
    const absentPct =
      studentCount > 0 ? Math.round((absTodayCount / studentCount) * 1000) / 10 : 0;
    const waliName =
      teacherByClassId.get(cls.id) || cls.homeroomTeacher?.trim() || '—';

    return {
      cls,
      waliName,
      studentCount,
      absTodayCount,
      sCount,
      iCount,
      aCount,
      isFullToday,
      absentPct,
    };
  });

  const classesWithAbsences = classStats
    .filter((c) => c.absTodayCount > 0)
    .sort((a, b) => {
      if (b.absTodayCount !== a.absTodayCount) return b.absTodayCount - a.absTodayCount;
      if (b.aCount !== a.aCount) return b.aCount - a.aCount;
      return a.cls.name.localeCompare(b.cls.name, 'id', {
        numeric: true,
        sensitivity: 'base',
      });
    });

  const top6AbsenceClasses = classesWithAbsences.slice(0, 6);
  const maxTopAbsence = top6AbsenceClasses[0]?.absTodayCount || 1;
  const recordedClassesCount = classStats.filter(
    (c) => c.absTodayCount > 0 || c.isFullToday
  ).length;
  const unrecordedClassesCount = Math.max(0, classes.length - recordedClassesCount);

  const studentSemAvgMap = useMemo(() => {
    const map = new Map<string, number>();
    for (const sc of (state?.semesterScores || [])) {
      const vals = Object.values(sc.scores).filter((v): v is number => typeof v === 'number' && !Number.isNaN(v));
      if (vals.length > 0) {
        map.set(sc.studentId, vals.reduce((a, b) => a + b, 0) / vals.length);
      }
    }
    return map;
  }, [state?.semesterScores]);

  const gradeLevelRankings = useMemo(() => {
    const levels = Array.from(new Set(classes.map((c) => c.gradeLevel?.trim() || 'Lainnya')));
    const result: Array<{ level: string; topStudents: Array<{ stu: Student; clsName: string; avg: number; rank: number }> }> = [];
    
    for (const lvl of levels) {
      const lvlClassIds = new Set(classes.filter((c) => (c.gradeLevel?.trim() || 'Lainnya') === lvl).map((c) => c.id));
      const lvlStudents = activeStudents.filter((s) => lvlClassIds.has(s.classId));
      const ranked = lvlStudents
        .map((stu) => ({
          stu,
          clsName: classes.find((c) => c.id === stu.classId)?.name || 'Kelas',
          avg: studentSemAvgMap.get(stu.id) ?? 0,
        }))
        .filter((item) => item.avg > 0)
        .sort((a, b) => b.avg - a.avg)
        .slice(0, 5)
        .map((item, idx) => ({ ...item, rank: idx + 1 }));
      
      if (ranked.length > 0) {
        result.push({ level: lvl, topStudents: ranked });
      }
    }
    return result;
  }, [classes, activeStudents, studentSemAvgMap]);

  const topViolationByGradeLevel = useMemo(() => {
    const parseGradeOrder = (label: string): number => {
      const upper = label.toUpperCase();
      const romanMatch = upper.match(/\b(XII|XI|X|IX|VIII|VII)\b/);
      if (romanMatch) {
        const map: Record<string, number> = { VII: 7, VIII: 8, IX: 9, X: 10, XI: 11, XII: 12 };
        return map[romanMatch[1]] ?? 99;
      }
      const numMatch = upper.match(/\b(12|11|10|9|8|7)\b/);
      if (numMatch) return Number(numMatch[1]);
      return 999;
    };

    const pointMap = new Map<string, number>();
    const incidentMap = new Map<string, number>();
    for (const rec of disciplineRecords) {
      const cur = pointMap.get(rec.studentId) || 0;
      pointMap.set(rec.studentId, cur + (Number(rec.points) || 0));
      incidentMap.set(rec.studentId, (incidentMap.get(rec.studentId) || 0) + 1);
    }

    const classById = new Map(classes.map((c) => [c.id, c]));
    const levels = Array.from(
      new Set(classes.map((c) => c.gradeLevel?.trim() || 'Lainnya'))
    ).sort((a, b) => {
      const orderDiff = parseGradeOrder(a) - parseGradeOrder(b);
      if (orderDiff !== 0) return orderDiff;
      return a.localeCompare(b, 'id', { numeric: true });
    });

    return levels.map((level) => {
      const levelClassIds = new Set(
        classes
          .filter((c) => (c.gradeLevel?.trim() || 'Lainnya') === level)
          .map((c) => c.id)
      );
      const levelStudents = activeStudents.filter((s) => levelClassIds.has(s.classId));
      const rankedAll = levelStudents
        .map((stu) => ({
          stu,
          clsName: classById.get(stu.classId)?.name || 'Kelas',
          points: pointMap.get(stu.id) || 0,
          incidents: incidentMap.get(stu.id) || 0,
        }))
        .filter((item) => item.points > 0)
        .sort((a, b) => {
          if (b.points !== a.points) return b.points - a.points;
          if (b.incidents !== a.incidents) return b.incidents - a.incidents;
          return a.stu.name.localeCompare(b.stu.name, 'id');
        });

      const totalPoints = rankedAll.reduce((sum, item) => sum + item.points, 0);
      const topStudents = rankedAll.slice(0, 5).map((item, idx) => ({
        ...item,
        rank: idx + 1,
      }));

      return {
        level,
        totalPoints,
        violatorCount: rankedAll.length,
        topStudents,
      };
    });
  }, [disciplineRecords, activeStudents, classes]);

  const hasAnyViolations = topViolationByGradeLevel.some((g) => g.topStudents.length > 0);

  return (
    <div className="space-y-6">
      {/* Top Hero Summary Band */}
      <section className="relative overflow-hidden bg-gradient-to-r from-indigo-700 via-blue-700 to-teal-600 text-white rounded-2xl p-6 lg:px-8 lg:py-7 flex flex-col gap-5 shadow-sm">
        <div
          aria-hidden="true"
          className="pointer-events-none absolute -right-16 -top-16 w-64 h-64 rounded-full bg-white/10 blur-2xl"
        />
        <div
          aria-hidden="true"
          className="pointer-events-none absolute right-40 -bottom-20 w-56 h-56 rounded-full bg-rose-400/20 blur-2xl"
        />

        <div className="relative space-y-2">
          <div className="flex flex-wrap items-center gap-2.5">
            <p className="text-xs font-medium text-sky-100">
              {role === 'guru' ? 'Workspace Administrasi Guru' : 'Portal Belajar Siswa'} ·{' '}
              {formattedToday}
            </p>
            {isAdmin && state.autoBackupSettings?.enabled && (
              state.autoBackupSettings.connectionStatus === 'connected' ? (
                <span
                  role="status"
                  title={state.autoBackupSettings.lastStatusMessage || 'Backup Otomatis Terhubung'}
                  className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-emerald-500 text-white text-[11px] font-bold shadow-xs"
                >
                  <Wifi className="w-3.5 h-3.5 shrink-0" />
                  <span>Terhubung</span>
                </span>
              ) : (
                <span
                  role="status"
                  title={state.autoBackupSettings.lastStatusMessage || 'Backup Otomatis Terputus Hubungan'}
                  className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-yellow-400 text-yellow-950 text-[11px] font-bold shadow-xs"
                >
                  <WifiOff className="w-3.5 h-3.5 shrink-0" />
                  <span>Terputus Hubungan</span>
                </span>
              )
            )}
          </div>
          <h2 className="text-2xl font-bold text-white tracking-tight text-balance">
            {role === 'guru'
              ? 'Ringkasan Operasional Kelas, Absensi & Penilaian'
              : 'Selamat Datang di Portal Belajar & Ruang Aman Siswa'}
          </h2>
          <p className="text-sm text-indigo-100 leading-relaxed">
            {role === 'guru'
              ? 'Pantau ketidakhadiran harian, arsip kelas masuk penuh, rekap nilai Tugas 1–7, PH 1–6, katrol STS/SAS, sikap karakter, kedisiplinan siswa, serta aspirasi siswa dalam satu tampilan.'
              : 'Akses modul pembelajaran terbaru dari guru mata pelajaran dan sampaikan cerita atau kendala belajarmu secara aman melalui Ruang Curhat Siswa.'}
          </p>
        </div>
      </section>

      {/* 4-Column Colorful KPI Row */}
      <section className="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
        <button
          onClick={() => onNavigate('kelas')}
          className="text-left bg-gradient-to-br from-indigo-50/90 via-white to-blue-50/60 border border-indigo-200/80 hover:border-indigo-300 rounded-xl overflow-hidden flex flex-col justify-between transition-all duration-150 hover:-translate-y-0.5 cursor-pointer"
        >
          <div className="h-1 w-full bg-gradient-to-r from-indigo-500 to-blue-500" />
          <div className="px-3.5 py-3 flex-1 flex flex-col justify-between">
            <div className="flex items-center justify-between gap-2 text-indigo-900 text-[11px] font-semibold leading-tight">
              <span>Total Rombongan Belajar</span>
              <span className="p-1.5 rounded-lg bg-indigo-100 text-indigo-700 shrink-0">
                <GraduationCap className="w-3.5 h-3.5" />
              </span>
            </div>
            <div className="mt-1.5">
              <div className="text-xl sm:text-2xl font-bold text-slate-900 font-mono tabular-nums leading-tight">
                {classes.length}
              </div>
              <p className="text-[11px] text-slate-600 mt-0.5 leading-snug">
                {activeStudents.length} siswa aktif terdaftar
              </p>
            </div>
          </div>
        </button>

        <button
          onClick={() => onNavigate('absensi-ketidakhadiran')}
          className="text-left bg-gradient-to-br from-amber-50/90 via-white to-orange-50/60 border border-amber-200/80 hover:border-amber-300 rounded-xl overflow-hidden flex flex-col justify-between transition-all duration-150 hover:-translate-y-0.5 cursor-pointer"
        >
          <div className="h-1 w-full bg-gradient-to-r from-amber-500 to-orange-500" />
          <div className="px-3.5 py-3 flex-1 flex flex-col justify-between">
            <div className="flex items-center justify-between gap-2 text-amber-900 text-[11px] font-semibold leading-tight">
              <span>Ketidakhadiran Hari Ini</span>
              <span className="p-1.5 rounded-lg bg-amber-100 text-amber-700 shrink-0">
                <Users className="w-3.5 h-3.5" />
              </span>
            </div>
            <div className="mt-1.5">
              <div className="text-xl sm:text-2xl font-bold text-slate-900 font-mono tabular-nums leading-tight">
                {todayAbsences.length}
              </div>
              <p className="text-[11px] text-slate-600 mt-0.5 leading-snug">
                Sakit {sakitCount} · Izin {izinCount} · Alpha {alphaCount}
              </p>
            </div>
          </div>
        </button>

        <button
          onClick={() => onNavigate('absensi-masuk-semua')}
          className="text-left bg-gradient-to-br from-emerald-50/90 via-white to-teal-50/60 border border-emerald-200/80 hover:border-emerald-300 rounded-xl overflow-hidden flex flex-col justify-between transition-all duration-150 hover:-translate-y-0.5 cursor-pointer"
        >
          <div className="h-1 w-full bg-gradient-to-r from-emerald-500 to-teal-500" />
          <div className="px-3.5 py-3 flex-1 flex flex-col justify-between">
            <div className="flex items-center justify-between gap-2 text-emerald-900 text-[11px] font-semibold leading-tight">
              <span>Kelas Masuk Semua</span>
              <span className="p-1.5 rounded-lg bg-emerald-100 text-emerald-700 shrink-0">
                <CheckCircle2 className="w-3.5 h-3.5" />
              </span>
            </div>
            <div className="mt-1.5">
              <div className="text-xl sm:text-2xl font-bold text-slate-900 font-mono tabular-nums leading-tight">
                {fullAttendance.length}
              </div>
              <p className="text-[11px] text-slate-600 mt-0.5 leading-snug">
                {todayFullClasses.length} kelas hadir 100% hari ini
              </p>
            </div>
          </div>
        </button>

        <button
          onClick={() => onNavigate('curhat-daftar')}
          className="text-left bg-gradient-to-br from-rose-50/90 via-white to-pink-50/60 border border-rose-200/80 hover:border-rose-300 rounded-xl overflow-hidden flex flex-col justify-between transition-all duration-150 hover:-translate-y-0.5 cursor-pointer"
        >
          <div className="h-1 w-full bg-gradient-to-r from-rose-500 to-pink-500" />
          <div className="px-3.5 py-3 flex-1 flex flex-col justify-between">
            <div className="flex items-center justify-between gap-2 text-rose-900 text-[11px] font-semibold leading-tight">
              <span>Antrean Ruang Curhat</span>
              <span className="p-1.5 rounded-lg bg-rose-100 text-rose-700 shrink-0">
                <MessageSquareHeart className="w-3.5 h-3.5" />
              </span>
            </div>
            <div className="mt-1.5">
              <div className="text-xl sm:text-2xl font-bold text-slate-900 font-mono tabular-nums leading-tight">
                {pendingCurhat.length}
              </div>
              <p className="text-[11px] text-slate-600 mt-0.5 leading-snug">
                Menunggu balasan · {curhat.length} total pesan
              </p>
            </div>
          </div>
        </button>
      </section>

      {/* 1. Status Kelas Hari Ini — Statistik 6 Besar Ketidakhadiran Terbanyak */}
      <section className="bg-white border border-indigo-100 rounded-2xl overflow-hidden shadow-xs">
        <div className="px-6 py-4 bg-gradient-to-r from-indigo-50/80 via-blue-50/50 to-white border-b border-indigo-100 flex flex-wrap items-center justify-between gap-3">
          <div className="flex items-start gap-3">
            <span className="p-2 rounded-lg bg-indigo-100 text-indigo-700 shrink-0 mt-0.5">
              <BarChart3 className="w-4 h-4" />
            </span>
            <div>
              <h3 className="text-base font-semibold text-slate-900">Status Kelas Hari Ini</h3>
              <p className="text-xs text-slate-500 mt-0.5">
                Statistik 6 besar kelas dengan jumlah ketidakhadiran terbanyak · {today}
              </p>
            </div>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <button
              onClick={() => onNavigate('absensi-status-hari-ini')}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-indigo-800 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200/80 rounded-lg transition-colors whitespace-nowrap cursor-pointer"
            >
              Detail Status Kelas →
            </button>
            <button
              onClick={() => onNavigate('absensi-ketidakhadiran')}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200/80 rounded-lg transition-colors whitespace-nowrap cursor-pointer"
            >
              Catat Absensi →
            </button>
          </div>
        </div>

        <div className="p-6 space-y-5">
          {/* Ringkasan Statistik Harian */}
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div className="rounded-xl border border-amber-200/80 bg-amber-50/50 px-4 py-3">
              <div className="text-[11px] font-semibold text-amber-800">Total Tidak Hadir</div>
              <div className="mt-1 text-2xl font-bold text-slate-900 font-mono tabular-nums">
                {todayAbsences.length}
                <span className="ml-1 text-xs font-normal text-slate-500">siswa</span>
              </div>
              <div className="mt-1 text-[11px] text-slate-600">
                S:{sakitCount} · I:{izinCount} · A:{alphaCount}
              </div>
            </div>

            <div className="rounded-xl border border-rose-200/80 bg-rose-50/50 px-4 py-3">
              <div className="text-[11px] font-semibold text-rose-800">Kelas Ada Absen</div>
              <div className="mt-1 text-2xl font-bold text-slate-900 font-mono tabular-nums">
                {classesWithAbsences.length}
                <span className="ml-1 text-xs font-normal text-slate-500">
                  / {classes.length} kelas
                </span>
              </div>
              <div className="mt-1 text-[11px] text-slate-600">
                {classes.length > 0
                  ? `${Math.round((classesWithAbsences.length / classes.length) * 100)}% dari rombel`
                  : 'Belum ada rombel'}
              </div>
            </div>

            <div className="rounded-xl border border-emerald-200/80 bg-emerald-50/50 px-4 py-3">
              <div className="text-[11px] font-semibold text-emerald-800">Masuk Semua (100%)</div>
              <div className="mt-1 text-2xl font-bold text-slate-900 font-mono tabular-nums">
                {todayFullClasses.length}
                <span className="ml-1 text-xs font-normal text-slate-500">kelas</span>
              </div>
              <div className="mt-1 text-[11px] text-slate-600">
                {classes.length > 0
                  ? `${Math.round((todayFullClasses.length / classes.length) * 100)}% hadir penuh`
                  : 'Belum ada data'}
              </div>
            </div>

            <div className="rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3">
              <div className="text-[11px] font-semibold text-slate-700">Belum Dicatat</div>
              <div className="mt-1 text-2xl font-bold text-slate-900 font-mono tabular-nums">
                {unrecordedClassesCount}
                <span className="ml-1 text-xs font-normal text-slate-500">kelas</span>
              </div>
              <div className="mt-1 text-[11px] text-slate-500">
                Menunggu input hari ini
              </div>
            </div>
          </div>

          {/* Grafik Batang Statistik 6 Besar */}
          <div className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h4 className="text-xs font-semibold uppercase tracking-wider text-slate-600">
                6 Besar Kelas Tidak Hadir Terbanyak
              </h4>
              <div className="flex items-center gap-4 text-[11px] font-medium text-slate-600">
                <span className="inline-flex items-center gap-1.5">
                  <span className="w-2.5 h-2.5 rounded-xs bg-amber-400" />
                  Sakit
                </span>
                <span className="inline-flex items-center gap-1.5">
                  <span className="w-2.5 h-2.5 rounded-xs bg-sky-500" />
                  Izin
                </span>
                <span className="inline-flex items-center gap-1.5">
                  <span className="w-2.5 h-2.5 rounded-xs bg-rose-500" />
                  Alpha
                </span>
              </div>
            </div>

            {top6AbsenceClasses.length > 0 ? (
              <div className="space-y-3">
                {top6AbsenceClasses.map((item, idx) => {
                  const totalBarPct = Math.max(
                    4,
                    Math.round((item.absTodayCount / maxTopAbsence) * 1000) / 10
                  );
                  const sBar = (item.sCount / item.absTodayCount) * totalBarPct;
                  const iBar = (item.iCount / item.absTodayCount) * totalBarPct;
                  const aBar = (item.aCount / item.absTodayCount) * totalBarPct;

                  return (
                    <div
                      key={item.cls.id}
                      className="rounded-xl border border-slate-200/80 bg-slate-50/40 px-4 py-3 hover:border-indigo-200 transition-colors"
                    >
                      <div className="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <div className="flex items-center gap-2.5 min-w-0">
                          <span
                            className={`w-6 h-6 rounded-lg text-xs font-bold font-mono tabular-nums inline-flex items-center justify-center shrink-0 ${
                              idx === 0
                                ? 'bg-rose-100 text-rose-800 border border-rose-200'
                                : idx === 1
                                ? 'bg-amber-100 text-amber-800 border border-amber-200'
                                : idx === 2
                                ? 'bg-orange-100 text-orange-800 border border-orange-200'
                                : 'bg-indigo-50 text-indigo-700 border border-indigo-200'
                            }`}
                          >
                            {idx + 1}
                          </span>
                          <div className="min-w-0">
                            <div className="text-sm font-semibold text-slate-900 truncate">
                              {item.cls.name}
                              <span className="ml-2 text-xs font-medium text-slate-500">
                                {item.cls.gradeLevel}
                              </span>
                            </div>
                            <div className="text-[11px] text-slate-500 truncate">
                              Wali: {item.waliName} · {item.studentCount} siswa aktif
                            </div>
                          </div>
                        </div>

                        <div className="text-right shrink-0">
                          <div className="text-sm font-bold text-slate-900 font-mono tabular-nums">
                            {item.absTodayCount} tidak hadir
                            <span className="ml-1.5 text-xs font-medium text-amber-700">
                              ({item.absentPct}%)
                            </span>
                          </div>
                          <div className="text-[11px] font-mono tabular-nums text-slate-600">
                            S:{item.sCount} · I:{item.iCount} · A:{item.aCount}
                          </div>
                        </div>
                      </div>

                      <div
                        className="w-full h-3 bg-slate-200/75 rounded-full overflow-hidden flex"
                        title={`${item.cls.name}: Sakit ${item.sCount}, Izin ${item.iCount}, Alpha ${item.aCount}`}
                        aria-label={`${item.cls.name} ${item.absTodayCount} tidak hadir`}
                      >
                        {sBar > 0 && (
                          <div
                            className="h-full bg-amber-400 transition-all duration-300"
                            style={{ width: `${sBar}%` }}
                          />
                        )}
                        {iBar > 0 && (
                          <div
                            className="h-full bg-sky-500 transition-all duration-300"
                            style={{ width: `${iBar}%` }}
                          />
                        )}
                        {aBar > 0 && (
                          <div
                            className="h-full bg-rose-500 transition-all duration-300"
                            style={{ width: `${aBar}%` }}
                          />
                        )}
                      </div>
                    </div>
                  );
                })}
              </div>
            ) : (
              <div className="rounded-xl border border-emerald-200/80 bg-emerald-50/40 py-8 px-4 text-center">
                <CheckCircle2 className="w-8 h-8 text-emerald-600 mx-auto mb-2" />
                <div className="text-sm font-semibold text-slate-900">
                  Belum ada siswa tidak hadir yang tercatat hari ini
                </div>
                <p className="text-xs text-slate-500 mt-1">
                  {classes.length > 0
                    ? `${todayFullClasses.length} dari ${classes.length} kelas telah ditandai masuk semua (100%).`
                    : 'Belum ada data kelas terdaftar.'}
                </p>
              </div>
            )}
          </div>

          {/* Proporsi Komposisi Ketidakhadiran Hari Ini */}
          {todayAbsences.length > 0 && (
            <div className="pt-3 border-t border-slate-100 space-y-2">
              <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                <span className="font-semibold text-slate-700">
                  Proporsi Ketidakhadiran Sekolah Hari Ini
                </span>
                <span className="font-mono tabular-nums">
                  Sakit {Math.round((sakitCount / todayAbsences.length) * 100)}% · Izin{' '}
                  {Math.round((izinCount / todayAbsences.length) * 100)}% · Alpha{' '}
                  {Math.round((alphaCount / todayAbsences.length) * 100)}%
                </span>
              </div>
              <div className="w-full h-2.5 bg-slate-100 rounded-full overflow-hidden flex">
                {sakitCount > 0 && (
                  <div
                    className="h-full bg-amber-400"
                    style={{ width: `${(sakitCount / todayAbsences.length) * 100}%` }}
                  />
                )}
                {izinCount > 0 && (
                  <div
                    className="h-full bg-sky-500"
                    style={{ width: `${(izinCount / todayAbsences.length) * 100}%` }}
                  />
                )}
                {alphaCount > 0 && (
                  <div
                    className="h-full bg-rose-500"
                    style={{ width: `${(alphaCount / todayAbsences.length) * 100}%` }}
                  />
                )}
              </div>
            </div>
          )}
        </div>
      </section>

      {/* 2. Statistik Peringkat 1-5 Setiap Semester per Jenjang Tingkat Kelas */}
      <section className="bg-white border border-amber-200/80 rounded-2xl overflow-hidden shadow-xs">
        <div className="px-5 py-3.5 bg-gradient-to-r from-amber-50/80 via-yellow-50/40 to-white border-b border-amber-200/80 flex flex-wrap items-center justify-between gap-3">
          <div className="flex items-start gap-2.5">
            <span className="p-1.5 rounded-lg bg-amber-100 text-amber-800 shrink-0 mt-0.5">
              <Award className="w-4 h-4" />
            </span>
            <div>
              <h3 className="text-sm font-bold text-slate-900">
                Statistik Peringkat 1–5 Setiap Semester (Per Jenjang Tingkat Kelas)
              </h3>
              <p className="text-xs text-slate-500 mt-0.5">
                Daftar 5 besar peringkat siswa berdasarkan rerata nilai raport semester tiap jenjang tingkat kelas.
              </p>
            </div>
          </div>
          <div>
            <button
              onClick={() => onNavigate('raport-semester-peringkat' as MenuKey)}
              className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-amber-900 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg transition-colors whitespace-nowrap cursor-pointer"
            >
              Lihat Data Peringkat →
            </button>
          </div>
        </div>

        <div className="p-3 space-y-3">
          {gradeLevelRankings.length > 0 ? (
            gradeLevelRankings.map((group: { level: string; topStudents: Array<{ stu: Student; clsName: string; avg: number; rank: number }> }) => (
              <div key={group.level} className="space-y-1.5">
                <div className="flex items-center justify-between pb-1 border-b border-slate-100">
                  <div className="flex items-center gap-2">
                    <span className="px-2 py-0.5 text-[11px] font-bold text-indigo-900 bg-indigo-50 border border-indigo-200 rounded-md">
                      Jenjang {group.level}
                    </span>
                    <span className="text-[11px] text-slate-500">· Top 5 Peringkat Semester</span>
                  </div>
                </div>
                <div className="grid grid-cols-5 gap-2 overflow-x-auto pb-0.5">
                  {group.topStudents.map((item: { stu: Student; clsName: string; avg: number; rank: number }) => (
                    <div
                      key={item.stu.id}
                      className="rounded-xl border border-slate-200/80 bg-gradient-to-br from-slate-50/60 to-white p-2 flex flex-col justify-between gap-1 shadow-2xs hover:border-amber-300 transition-colors min-w-0"
                    >
                      <div className="flex items-start justify-between gap-1">
                        <span className="inline-flex items-center justify-center w-5 h-5 rounded-md bg-amber-100 text-amber-900 font-bold font-mono text-[11px] border border-amber-200 shrink-0">
                          #{item.rank}
                        </span>
                        <span className="text-[9px] font-medium text-slate-500 bg-slate-100 px-1 py-0.2 rounded truncate max-w-[60px]" title={item.clsName}>
                          {item.clsName}
                        </span>
                      </div>
                      <div className="min-w-0">
                        <div className="text-[11px] font-bold text-slate-900 truncate" title={item.stu.name}>
                          {item.stu.name}
                        </div>
                        <div className="text-[9px] font-mono text-slate-500 truncate">
                          NIS: {item.stu.nis}
                        </div>
                      </div>
                      <div className="pt-1 border-t border-slate-100 flex items-center justify-between text-[10px] font-mono font-bold text-amber-900">
                        <span>Rerata:</span>
                        <span>{item.avg.toFixed(1)}</span>
                      </div>
                    </div>
                  ))}
                </div>
              </div>
            ))
          ) : (
            <div className="p-6 text-center text-xs text-slate-500">
              Belum ada data nilai raport semester atau peringkat yang tercatat.
            </div>
          )}
        </div>
      </section>

      {/* 3. Statistik Poin Pelanggaran Terbanyak (Top 1-5) per Tingkat Kelas */}
      <section className="bg-white border border-rose-200/80 rounded-2xl overflow-hidden shadow-xs">
        <div className="px-4 py-3 bg-gradient-to-r from-rose-50/80 via-orange-50/40 to-white border-b border-rose-200/80 flex flex-wrap items-center justify-between gap-2">
          <div className="flex items-center gap-2.5">
            <span className="p-1.5 rounded-lg bg-rose-100 text-rose-800 shrink-0">
              <ShieldAlert className="w-4 h-4" />
            </span>
            <div>
              <h3 className="text-sm font-semibold text-slate-900">
                Statistik Poin Pelanggaran Terbanyak (Top 1–5) · Per Tingkat Kelas
              </h3>
              <p className="text-[11px] text-slate-500">
                Daftar 5 besar akumulasi poin pelanggaran tertinggi di tiap tingkat kelas.
              </p>
            </div>
          </div>
          <button
            onClick={() => onNavigate('kedisiplinan-point' as MenuKey)}
            className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-rose-900 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg transition-colors whitespace-nowrap cursor-pointer"
          >
            Lihat Rekap Poin →
          </button>
        </div>

        <div className="p-3.5 sm:p-4">
          {topViolationByGradeLevel.length > 0 && hasAnyViolations ? (
            <div
              className={`grid grid-cols-1 gap-2.5 ${
                topViolationByGradeLevel.length === 2
                  ? 'md:grid-cols-2'
                  : topViolationByGradeLevel.length >= 3
                  ? 'md:grid-cols-2 xl:grid-cols-3'
                  : ''
              }`}
            >
              {topViolationByGradeLevel.map((group) => (
                <div
                  key={group.level}
                  className="rounded-xl border border-rose-200/80 bg-white overflow-hidden flex flex-col"
                >
                  <div className="px-3 py-2 bg-rose-50/70 border-b border-rose-200/60 flex items-center justify-between gap-2">
                    <span className="px-2 py-0.5 text-[11px] font-bold text-rose-900 bg-white border border-rose-200 rounded-md">
                      {group.level}
                    </span>
                    <span className="text-[11px] font-medium text-slate-600 font-mono tabular-nums">
                      {group.topStudents.length > 0
                        ? `${group.violatorCount} siswa · ${group.totalPoints} pt`
                        : '0 pelanggaran'}
                    </span>
                  </div>

                  {group.topStudents.length > 0 ? (
                    <div className="divide-y divide-rose-100/70">
                      {group.topStudents.map((item) => (
                        <div
                          key={item.stu.id}
                          className="px-3 py-1.5 flex items-center justify-between gap-2 hover:bg-rose-50/40 transition-colors"
                        >
                          <div className="flex items-center gap-2 min-w-0">
                            <span
                              className={`w-5 h-5 rounded-md text-[10px] font-bold font-mono tabular-nums inline-flex items-center justify-center shrink-0 ${
                                item.rank === 1
                                  ? 'bg-rose-600 text-white'
                                  : item.rank === 2
                                  ? 'bg-rose-100 text-rose-900 border border-rose-200'
                                  : item.rank === 3
                                  ? 'bg-amber-100 text-amber-900 border border-amber-200'
                                  : 'bg-slate-100 text-slate-700 border border-slate-200'
                              }`}
                            >
                              {item.rank}
                            </span>
                            <div className="min-w-0 leading-tight">
                              <div className="text-xs font-semibold text-slate-900 truncate">
                                {item.stu.name}
                              </div>
                              <div className="text-[10px] font-mono text-slate-500 truncate">
                                {item.clsName} · NIS {item.stu.nis}
                              </div>
                            </div>
                          </div>
                          <span className="shrink-0 px-1.5 py-0.5 bg-rose-100 text-rose-800 rounded text-[11px] font-bold font-mono tabular-nums">
                            +{item.points} pt
                          </span>
                        </div>
                      ))}
                    </div>
                  ) : (
                    <div className="px-3 py-4 text-center text-[11px] text-emerald-700 bg-emerald-50/30 flex-1 flex items-center justify-center">
                      Bersih · Belum ada poin pelanggaran pada {group.level}.
                    </div>
                  )}
                </div>
              ))}
            </div>
          ) : (
            <div className="p-4 text-center text-xs text-emerald-700 bg-emerald-50/40 rounded-xl border border-emerald-200">
              Bersih! Belum ada siswa yang tercatat memiliki poin pelanggaran tata tertib.
            </div>
          )}
        </div>
      </section>
    </div>
  );
}
