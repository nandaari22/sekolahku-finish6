import {
  ExternalLink,
  FileCheck2,
  Save,
  Search,
  Sparkles,
  Trash2,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { api } from '../api.ts';
import type { SubjectItem, TeachingModuleItem, UserRole } from '../types.ts';

interface TeachingModuleViewProps {
  subjects: SubjectItem[];
  teachingModules: TeachingModuleItem[];
  role: UserRole;
  isAdmin?: boolean;
  onRefresh: () => Promise<void>;
}

export function TeachingModuleView({
  subjects,
  teachingModules,
  role,
  onRefresh,
}: TeachingModuleViewProps) {
  const [selectedSubjectFilter, setSelectedSubjectFilter] = useState<string>('ALL');
  const [searchQuery, setSearchQuery] = useState('');

  const [urlDrafts, setUrlDrafts] = useState<Record<string, string>>({});
  const [savingSubject, setSavingSubject] = useState<string | null>(null);

  const modulesMap = useMemo(() => {
    const map = new Map<string, TeachingModuleItem>();
    teachingModules.forEach((m) => {
      map.set(m.subject, m);
    });
    return map;
  }, [teachingModules]);

  const filteredSubjects = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    return subjects.filter((subj) => {
      const matchSubj = selectedSubjectFilter === 'ALL' || subj.name === selectedSubjectFilter;
      const matchQ =
        !q ||
        subj.name.toLowerCase().includes(q) ||
        subj.code.toLowerCase().includes(q) ||
        subj.teacherName.toLowerCase().includes(q);
      return matchSubj && matchQ;
    });
  }, [subjects, selectedSubjectFilter, searchQuery]);

  function getDraftUrl(subjectName: string): string {
    if (urlDrafts[subjectName] !== undefined) {
      return urlDrafts[subjectName];
    }
    const existing = modulesMap.get(subjectName);
    return existing?.fileUrl || '';
  }

  function handleUrlChange(subjectName: string, val: string) {
    setUrlDrafts((prev) => ({ ...prev, [subjectName]: val }));
  }

  async function handleSaveUrl(subjectName: string) {
    const urlVal = getDraftUrl(subjectName).trim();
    setSavingSubject(subjectName);
    try {
      await api.saveTeachingModuleUrl({ subject: subjectName, fileUrl: urlVal });
      await onRefresh();
    } catch {
      // safe fallback
    } finally {
      setSavingSubject(null);
    }
  }

  async function handleClearUrl(subjectName: string) {
    setUrlDrafts((prev) => ({ ...prev, [subjectName]: '' }));
    setSavingSubject(subjectName);
    try {
      await api.saveTeachingModuleUrl({ subject: subjectName, fileUrl: '' });
      await onRefresh();
    } catch {
      // safe fallback
    } finally {
      setSavingSubject(null);
    }
  }

  return (
    <div className="space-y-4">
      {/* Top Header — Compact */}
      <div className="bg-gradient-to-r from-indigo-50/80 via-white to-purple-50/60 border border-indigo-200/60 rounded-xl p-3.5 sm:px-4 flex flex-col gap-3 shadow-2xs">
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-indigo-100 pb-2.5">
          <div className="flex items-center gap-2">
            <span className="p-1.5 rounded-lg bg-indigo-100 text-indigo-700">
              <Sparkles className="w-4 h-4" />
            </span>
            <div>
              <h2 className="text-sm font-bold text-slate-900">Perangkat Modul Ajar per Mata Pelajaran</h2>
              <p className="text-[11px] text-slate-500">
                Lampirkan tautan URL dokumen Modul Ajar / RPP Digital untuk setiap mata pelajaran.
              </p>
            </div>
          </div>
        </div>

        {/* Filters — Compact */}
        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
          <select
            value={selectedSubjectFilter}
            onChange={(e) => setSelectedSubjectFilter(e.target.value)}
            className="px-2.5 py-1 text-xs font-medium border border-slate-300 rounded-lg bg-white text-slate-800 focus:outline-none focus:ring-1 focus:ring-indigo-600"
          >
            <option value="ALL">Semua Mata Pelajaran ({subjects.length})</option>
            {subjects.map((s) => (
              <option key={s.id} value={s.name}>
                {s.name}
              </option>
            ))}
          </select>

          <div className="relative w-full sm:w-64">
            <Search className="w-3.5 h-3.5 text-indigo-500 absolute left-2.5 top-1/2 -translate-y-1/2" />
            <input
              type="text"
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              placeholder="Cari mapel atau guru..."
              className="w-full pl-8 pr-2.5 py-1 text-xs border border-slate-300 rounded-lg bg-white focus:outline-none focus:ring-1 focus:ring-indigo-600"
            />
          </div>
        </div>
      </div>

      {/* Subject Modules List — Compact Grid */}
      {filteredSubjects.length === 0 ? (
        <div className="bg-white border border-indigo-100 rounded-xl p-8 text-center shadow-2xs">
          <div className="w-10 h-10 rounded-full bg-indigo-50 text-indigo-600 mx-auto flex items-center justify-center mb-2">
            <FileCheck2 className="w-5 h-5" />
          </div>
          <h3 className="text-xs font-semibold text-slate-900">Tidak Ada Mata Pelajaran</h3>
          <p className="text-[11px] text-slate-500 max-w-sm mx-auto mt-0.5">
            Belum ada mata pelajaran yang terdaftar atau sesuai dengan kriteria pencarian Anda.
          </p>
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
          {filteredSubjects.map((subj) => {
            const mod = modulesMap.get(subj.name);
            const currentUrl = getDraftUrl(subj.name);
            const isSaving = savingSubject === subj.name;

            return (
              <div
                key={subj.id}
                className="bg-white border border-slate-200/80 hover:border-indigo-300 rounded-xl overflow-hidden shadow-2xs hover:shadow-xs transition-all flex flex-col justify-between"
              >
                <div>
                  <div className="h-1 w-full bg-gradient-to-r from-indigo-500 to-purple-500" />
                  <div className="p-3.5 space-y-2">
                    <div className="flex items-center justify-between text-[11px] text-slate-500">
                      <span className="font-semibold text-indigo-700 bg-indigo-50 px-1.5 py-0.5 rounded font-mono">
                        {subj.code}
                      </span>
                      <span className="font-mono text-slate-500">
                        KKTP: <strong className="text-slate-800">{subj.kkm}</strong> • {subj.hoursPerWeek} JP
                      </span>
                    </div>

                    <div>
                      <h3 className="text-xs font-bold text-slate-900 line-clamp-1">{subj.name}</h3>
                      <p className="text-[11px] text-slate-500 truncate mt-0.5">
                        <strong className="text-slate-700">Guru:</strong> {subj.teacherName || '—'}
                      </p>
                    </div>

                    {/* URL Input Form — Compact */}
                    <div className="pt-1 space-y-1">
                      <label className="block text-[10px] font-semibold text-slate-600">
                        URL Modul Ajar (Google Drive / PDF):
                      </label>
                      <div className="flex items-center gap-1.5">
                        <input
                          type="url"
                          disabled={role !== 'guru'}
                          value={currentUrl}
                          onChange={(e) => handleUrlChange(subj.name, e.target.value)}
                          placeholder="https://drive.google.com/..."
                          className="w-full px-2.5 py-1 text-[11px] border border-slate-300 rounded-md bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-1 focus:ring-indigo-600 disabled:opacity-60"
                        />
                        {role === 'guru' && (
                          <button
                            type="button"
                            onClick={() => void handleSaveUrl(subj.name)}
                            disabled={isSaving}
                            className="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 rounded-md shadow-2xs whitespace-nowrap cursor-pointer"
                            title="Simpan Tautan URL"
                          >
                            <Save className="w-3 h-3" />
                            {isSaving ? '...' : 'Simpan'}
                          </button>
                        )}
                      </div>
                    </div>
                  </div>
                </div>

                <div className="px-3.5 py-2 border-t border-slate-100 bg-slate-50/50 flex items-center justify-between gap-2 text-[11px]">
                  <div>
                    {mod?.fileUrl ? (
                      <span className="inline-flex items-center gap-1 text-emerald-700 font-medium">
                        <span className="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        Tersimpan
                      </span>
                    ) : (
                      <span className="text-slate-400 italic">Belum ada tautan</span>
                    )}
                  </div>

                  <div className="inline-flex items-center gap-1.5">
                    {mod?.fileUrl && (
                      <a
                        href={mod.fileUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="inline-flex items-center gap-1 px-2 py-0.5 text-[11px] font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded transition-colors"
                      >
                        Buka <ExternalLink className="w-3 h-3" />
                      </a>
                    )}
                    {role === 'guru' && mod?.fileUrl && (
                      <button
                        type="button"
                        onClick={() => void handleClearUrl(subj.name)}
                        className="p-1 text-rose-500 hover:text-rose-700 hover:bg-rose-50 rounded transition-colors cursor-pointer"
                        title="Hapus Tautan"
                      >
                        <Trash2 className="w-3.5 h-3.5" />
                      </button>
                    )}
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      )}
    </div>
  );
}
