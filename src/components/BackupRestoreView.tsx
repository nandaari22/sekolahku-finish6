import {
  AlertTriangle,
  ArchiveRestore,
  Check,
  CheckCircle2,
  ChevronDown,
  ChevronUp,
  Clock,
  CloudUpload,
  Copy,
  DatabaseBackup,
  Download,
  FileCheck2,
  FolderOpen,
  History,
  Link2,
  RefreshCw,
  RotateCcw,
  Save,
  Search,
  Trash2,
  Upload,
  Wifi,
  WifiOff,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { api } from '../api.ts';
import type {
  AutoBackupDayKey,
  AutoBackupSettings,
  BackupPayload,
  DeletedArchiveItem,
  SchoolState,
} from '../types.ts';
import {
  AUTO_BACKUP_DAYS_OPTIONS,
  DEFAULT_DRIVE_FOLDER_ID,
  DEFAULT_EVIDENCE_DRIVE_FOLDER_ID,
  buildAppsScriptTemplate,
  buildSqlBackupFileName,
  formatCountdownMs,
  formatTimerDisplay,
  getScheduleDayLabel,
  getStoredNextAutoBackupAt,
  getTimerDurationMs,
  isMatchingScheduleDay,
  setStoredNextAutoBackupAt,
  triggerBackupJsonDownload,
} from '../utils/backupDownload.ts';

interface BackupRestoreViewProps {
  state: SchoolState;
  onRefresh: () => Promise<void>;
}

function formatDateTimeIndo(iso: string | null | undefined): string {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

const DEFAULT_AUTO_SETTINGS: AutoBackupSettings = {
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

export function BackupRestoreView({
  state,
  onRefresh,
}: BackupRestoreViewProps) {
  const fileInputRef = useRef<HTMLInputElement | null>(null);
  const previewBoxRef = useRef<HTMLDivElement | null>(null);

  const [trashItems, setTrashItems] = useState<DeletedArchiveItem[]>([]);
  const [loadingTrash, setLoadingTrash] = useState(true);
  const [downloadingBackup, setDownloadingBackup] = useState(false);
  const [downloadingSql, setDownloadingSql] = useState(false);

  const [pendingBackup, setPendingBackup] = useState<BackupPayload | null>(null);
  const [pendingFileName, setPendingFileName] = useState('');
  const [pendingFileSize, setPendingFileSize] = useState(0);
  const [restoringBackup, setRestoringBackup] = useState(false);

  const [searchQuery, setSearchQuery] = useState('');
  const [categoryFilter, setCategoryFilter] = useState('ALL');

  const [restoringId, setRestoringId] = useState<string | null>(null);
  const [confirmDeleteId, setConfirmDeleteId] = useState<string | null>(null);
  const [deletingId, setDeletingId] = useState<string | null>(null);
  const [confirmClearAll, setConfirmClearAll] = useState(false);
  const [clearingAll, setClearingAll] = useState(false);

  const [notice, setNotice] = useState('');
  const [error, setError] = useState('');

  // Auto-Backup & URL Drive States
  const initialAuto = state.autoBackupSettings || DEFAULT_AUTO_SETTINGS;
  const [autoSettings, setAutoSettings] = useState<AutoBackupSettings>(initialAuto);
  const [enabledDraft, setEnabledDraft] = useState<boolean>(initialAuto.enabled);
  const [scheduleDayDraft, setScheduleDayDraft] = useState<AutoBackupDayKey>(
    initialAuto.scheduleDay || 'everyday'
  );
  const [timerHoursDraft, setTimerHoursDraft] = useState<number>(initialAuto.timerHours ?? 0);
  const [timerMinutesDraft, setTimerMinutesDraft] = useState<number>(initialAuto.timerMinutes ?? 30);
  const [timerSecondsDraft, setTimerSecondsDraft] = useState<number>(initialAuto.timerSeconds ?? 0);
  const [driveUrlDraft, setDriveUrlDraft] = useState<string>(initialAuto.driveUrl || '');
  const [driveFolderIdDraft, setDriveFolderIdDraft] = useState<string>(
    initialAuto.driveFolderId || DEFAULT_DRIVE_FOLDER_ID
  );
  const [evidenceDriveUrlDraft, setEvidenceDriveUrlDraft] = useState<string>(
    initialAuto.evidenceDriveUrl || ''
  );
  const [evidenceDriveFolderIdDraft, setEvidenceDriveFolderIdDraft] = useState<string>(
    initialAuto.evidenceDriveFolderId || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID
  );

  const [savingAutoConfig, setSavingAutoConfig] = useState(false);
  const [checkingDrive, setCheckingDrive] = useState(false);
  const [sendingDriveNow, setSendingDriveNow] = useState(false);
  const [showDriveGuide, setShowDriveGuide] = useState(false);
  const [copiedScript, setCopiedScript] = useState(false);
  const [savingEvidenceConfig, setSavingEvidenceConfig] = useState(false);
  const [checkingEvidenceDrive, setCheckingEvidenceDrive] = useState(false);
  const [showEvidenceGuide, setShowEvidenceGuide] = useState(false);
  const [copiedEvidenceScript, setCopiedEvidenceScript] = useState(false);
  const [countdownText, setCountdownText] = useState<string>('—');

  const generatedAppsScript = useMemo(
    () => buildAppsScriptTemplate(driveFolderIdDraft),
    [driveFolderIdDraft]
  );

  const generatedEvidenceAppsScript = useMemo(
    () => buildAppsScriptTemplate(evidenceDriveFolderIdDraft || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID),
    [evidenceDriveFolderIdDraft]
  );

  useEffect(() => {
    if (!state.autoBackupSettings) return;
    setAutoSettings(state.autoBackupSettings);
    setEnabledDraft(state.autoBackupSettings.enabled);
    setScheduleDayDraft(state.autoBackupSettings.scheduleDay || 'everyday');
    setTimerHoursDraft(state.autoBackupSettings.timerHours ?? 0);
    setTimerMinutesDraft(state.autoBackupSettings.timerMinutes ?? 30);
    setTimerSecondsDraft(state.autoBackupSettings.timerSeconds ?? 0);
    setDriveUrlDraft(state.autoBackupSettings.driveUrl || '');
    setDriveFolderIdDraft(state.autoBackupSettings.driveFolderId || DEFAULT_DRIVE_FOLDER_ID);
    setEvidenceDriveUrlDraft(state.autoBackupSettings.evidenceDriveUrl || '');
    setEvidenceDriveFolderIdDraft(
      state.autoBackupSettings.evidenceDriveFolderId || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID
    );
  }, [state.autoBackupSettings]);

  // Countdown tick toward next scheduled backup based on Day + Timer
  useEffect(() => {
    if (!autoSettings.enabled) {
      setCountdownText('Nonaktif');
      return;
    }

    const updateTick = () => {
      if (!isMatchingScheduleDay(autoSettings.scheduleDay)) {
        setCountdownText(
          `Menunggu hari ${getScheduleDayLabel(autoSettings.scheduleDay)} (${formatTimerDisplay(
            autoSettings
          )})`
        );
        return;
      }
      const stored = getStoredNextAutoBackupAt();
      const timerMs = getTimerDurationMs(autoSettings);
      const fallbackNext =
        autoSettings.lastBackupAt && !Number.isNaN(new Date(autoSettings.lastBackupAt).getTime())
          ? new Date(autoSettings.lastBackupAt).getTime() + timerMs
          : Date.now() + timerMs;
      const targetAt = stored ?? fallbackNext;
      if (!stored) {
        setStoredNextAutoBackupAt(targetAt);
      }
      const remaining = Math.max(0, targetAt - Date.now());
      setCountdownText(formatCountdownMs(remaining));
    };

    updateTick();
    const timer = window.setInterval(updateTick, 1000);
    return () => window.clearInterval(timer);
  }, [
    autoSettings,
    autoSettings.enabled,
    autoSettings.scheduleDay,
    autoSettings.timerHours,
    autoSettings.timerMinutes,
    autoSettings.timerSeconds,
    autoSettings.lastBackupAt,
  ]);

  const loadTrash = useCallback(async () => {
    setLoadingTrash(true);
    try {
      const res = await api.getTrash();
      setTrashItems(Array.isArray(res.items) ? res.items : []);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal memuat arsip data terhapus.');
    } finally {
      setLoadingTrash(false);
    }
  }, []);

  useEffect(() => {
    void loadTrash();
  }, [loadTrash]);

  const categories = useMemo(() => {
    const set = new Set<string>();
    for (const item of trashItems) {
      if (item.categoryLabel) set.add(item.categoryLabel);
    }
    return Array.from(set).sort((a, b) => a.localeCompare(b, 'id'));
  }, [trashItems]);

  const filteredTrash = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    return trashItems.filter((item) => {
      if (categoryFilter !== 'ALL' && item.categoryLabel !== categoryFilter) {
        return false;
      }
      if (!q) return true;
      return (
        item.title.toLowerCase().includes(q) ||
        item.detail.toLowerCase().includes(q) ||
        item.categoryLabel.toLowerCase().includes(q) ||
        item.deletedBy.toLowerCase().includes(q)
      );
    });
  }, [trashItems, searchQuery, categoryFilter]);

  async function handleDownloadBackup() {
    setError('');
    setNotice('');
    setDownloadingBackup(true);
    try {
      const payload = await api.getBackup();
      const fileName = triggerBackupJsonDownload(payload);
      setNotice(`File backup lengkap "${fileName}" berhasil diunduh ke perangkat Anda (di luar Google Drive).`);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal mengunduh file backup.');
    } finally {
      setDownloadingBackup(false);
    }
  }

  async function handleDownloadSql() {
    setError('');
    setNotice('');
    setDownloadingSql(true);
    try {
      const res = await fetch('/api/database/sql');
      if (!res.ok) {
        throw new Error('Gagal mengunduh file SQL backup.');
      }
      const sqlText = await res.text();
      const fileName = buildSqlBackupFileName();
      const blob = new Blob([sqlText], { type: 'application/sql;charset=utf-8;' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = fileName;
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
      setNotice(`File SQL backup "${fileName}" berhasil diunduh ke perangkat Anda.`);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal mengunduh file SQL backup.');
    } finally {
      setDownloadingSql(false);
    }
  }

  async function handleSaveAutoConfig(
    nextEnabled = enabledDraft,
    nextDay = scheduleDayDraft,
    nextH = timerHoursDraft,
    nextM = timerMinutesDraft,
    nextS = timerSecondsDraft
  ) {
    setError('');
    setNotice('');
    setSavingAutoConfig(true);
    try {
      let cleanH = Math.max(0, Math.min(99, Math.floor(Number(nextH) || 0)));
      let cleanM = Math.max(0, Math.min(59, Math.floor(Number(nextM) || 0)));
      let cleanS = Math.max(0, Math.min(59, Math.floor(Number(nextS) || 0)));
      if (cleanH === 0 && cleanM === 0 && cleanS < 10) {
        cleanS = 10;
        setTimerSecondsDraft(10);
      }
      const res = await api.saveAutoBackupConfig({
        enabled: nextEnabled,
        scheduleDay: nextDay,
        timerHours: cleanH,
        timerMinutes: cleanM,
        timerSeconds: cleanS,
        autoDownloadFile: false,
        driveUrl: driveUrlDraft.trim(),
        driveFolderId: driveFolderIdDraft.trim(),
        evidenceDriveUrl: evidenceDriveUrlDraft.trim(),
        evidenceDriveFolderId: evidenceDriveFolderIdDraft.trim() || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID,
      });
      setAutoSettings(res.settings);
      if (res.settings.enabled) {
        setStoredNextAutoBackupAt(Date.now() + getTimerDurationMs(res.settings));
      } else {
        setStoredNextAutoBackupAt(null);
      }
      await onRefresh();
      setNotice(
        res.settings.enabled
          ? `Pengaturan backup otomatis disimpan (Hari: ${getScheduleDayLabel(
              res.settings.scheduleDay
            )}, Timer: ${formatTimerDisplay(res.settings)}).`
          : 'Pengaturan backup otomatis disimpan (status: nonaktif).'
      );
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal menyimpan pengaturan backup otomatis.');
    } finally {
      setSavingAutoConfig(false);
    }
  }

  async function handleSaveEvidenceConfig() {
    setError('');
    setNotice('');
    setSavingEvidenceConfig(true);
    try {
      const res = await api.saveAutoBackupConfig({
        enabled: enabledDraft,
        scheduleDay: scheduleDayDraft,
        timerHours: timerHoursDraft,
        timerMinutes: timerMinutesDraft,
        timerSeconds: timerSecondsDraft,
        autoDownloadFile: false,
        driveUrl: driveUrlDraft.trim(),
        driveFolderId: driveFolderIdDraft.trim(),
        evidenceDriveUrl: evidenceDriveUrlDraft.trim(),
        evidenceDriveFolderId: evidenceDriveFolderIdDraft.trim() || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID,
      });
      setAutoSettings(res.settings);
      await onRefresh();
      setNotice('Pengaturan Google Drive Bukti Kedisiplinan berhasil disimpan.');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal menyimpan pengaturan Drive bukti kedisiplinan.');
    } finally {
      setSavingEvidenceConfig(false);
    }
  }

  async function handleCheckEvidenceDriveConnection() {
    setError('');
    setNotice('');
    setCheckingEvidenceDrive(true);
    try {
      await api.saveAutoBackupConfig({
        enabled: enabledDraft,
        scheduleDay: scheduleDayDraft,
        timerHours: timerHoursDraft,
        timerMinutes: timerMinutesDraft,
        timerSeconds: timerSecondsDraft,
        autoDownloadFile: false,
        driveUrl: driveUrlDraft.trim(),
        driveFolderId: driveFolderIdDraft.trim(),
        evidenceDriveUrl: evidenceDriveUrlDraft.trim(),
        evidenceDriveFolderId: evidenceDriveFolderIdDraft.trim() || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID,
      });
      const res = await api.checkEvidenceDriveConnection(
        evidenceDriveUrlDraft.trim(),
        evidenceDriveFolderIdDraft.trim() || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID
      );
      setAutoSettings(res.settings);
      if (res.connected) {
        setNotice(res.message);
      } else {
        setError(res.message);
      }
      await onRefresh();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal menguji koneksi folder Drive bukti.');
    } finally {
      setCheckingEvidenceDrive(false);
    }
  }

  async function handleCheckDriveConnection() {
    setError('');
    setNotice('');
    setCheckingDrive(true);
    try {
      await api.saveAutoBackupConfig({
        enabled: enabledDraft,
        scheduleDay: scheduleDayDraft,
        timerHours: timerHoursDraft,
        timerMinutes: timerMinutesDraft,
        timerSeconds: timerSecondsDraft,
        autoDownloadFile: false,
        driveUrl: driveUrlDraft.trim(),
        driveFolderId: driveFolderIdDraft.trim(),
        evidenceDriveUrl: evidenceDriveUrlDraft.trim(),
        evidenceDriveFolderId: evidenceDriveFolderIdDraft.trim() || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID,
      });
      const res = await api.checkDriveConnection(driveUrlDraft.trim(), driveFolderIdDraft.trim());
      setAutoSettings(res.settings);
      if (res.connected) {
        setNotice(res.message);
      } else {
        setError(res.message);
      }
      await onRefresh();
    } catch (err) {
      const msg = err instanceof Error ? err.message : 'Gagal menguji koneksi URL Drive.';
      setError(msg);
    } finally {
      setCheckingDrive(false);
    }
  }

  async function handleRunBackupAndSendNow() {
    setError('');
    setNotice('');
    setSendingDriveNow(true);
    try {
      await api.saveAutoBackupConfig({
        enabled: enabledDraft,
        scheduleDay: scheduleDayDraft,
        timerHours: timerHoursDraft,
        timerMinutes: timerMinutesDraft,
        timerSeconds: timerSecondsDraft,
        autoDownloadFile: false,
        driveUrl: driveUrlDraft.trim(),
        driveFolderId: driveFolderIdDraft.trim(),
        evidenceDriveUrl: evidenceDriveUrlDraft.trim(),
        evidenceDriveFolderId: evidenceDriveFolderIdDraft.trim() || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID,
      });
      const res = await api.sendBackupToDrive({
        driveUrl: driveUrlDraft.trim(),
        driveFolderId: driveFolderIdDraft.trim(),
        triggerSource: 'manual',
      });
      setAutoSettings(res.settings);
      if (enabledDraft) {
        setStoredNextAutoBackupAt(Date.now() + getTimerDurationMs(res.settings));
      }
      if (res.connected) {
        setNotice(res.message);
      } else {
        setError(res.message);
      }
      await onRefresh();
    } catch (err) {
      const msg = err instanceof Error ? err.message : 'Gagal menjalankan backup ke URL Drive.';
      setError(msg);
    } finally {
      setSendingDriveNow(false);
    }
  }

  async function handleCopyAppsScript() {
    try {
      await navigator.clipboard.writeText(generatedAppsScript);
      setCopiedScript(true);
      window.setTimeout(() => setCopiedScript(false), 2500);
    } catch {
      setError('Gagal menyalin kode ke clipboard. Silakan blok dan salin kode secara manual.');
    }
  }

  async function handleCopyEvidenceAppsScript() {
    try {
      await navigator.clipboard.writeText(generatedEvidenceAppsScript);
      setCopiedEvidenceScript(true);
      window.setTimeout(() => setCopiedEvidenceScript(false), 2500);
    } catch {
      setError('Gagal menyalin kode ke clipboard. Silakan blok dan salin kode secara manual.');
    }
  }

  function formatFileSizeBytes(bytes: number): string {
    if (!Number.isFinite(bytes) || bytes <= 0) return '0 B';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
  }

  async function handleFileSelected(file: File | null) {
    if (!file) return;
    setError('');
    setNotice('');
    try {
      const rawText = await file.text();
      const cleanedText = rawText.replace(/^\uFEFF/, '').trim();
      if (!cleanedText) {
        throw new Error('File backup kosong dan tidak berisi data JSON.');
      }
      if (/^(--\s*Sistem|CREATE\s+TABLE|DROP\s+TABLE|INSERT\s+INTO|SET\s+SQL_MODE)/i.test(cleanedText)) {
        throw new Error('Berkas yang dipilih adalah file SQL (.sql). Untuk memulihkan di menu ini, silakan pilih file backup berformat JSON (.json).');
      }

      let parsedUnknown: unknown;
      try {
        parsedUnknown = JSON.parse(cleanedText);
      } catch {
        throw new Error('Isi berkas bukan format JSON yang valid. Pastikan Anda memilih file backup (.json) RuangKelas.');
      }

      if (!parsedUnknown || typeof parsedUnknown !== 'object' || Array.isArray(parsedUnknown)) {
        throw new Error('Struktur berkas tidak dikenali sebagai file backup RuangKelas yang valid.');
      }

      let rootObj = parsedUnknown as Record<string, unknown>;
      // Unwrap jika file berasal dari payload wrapper Google Apps Script / API
      if (!rootObj.state && !Array.isArray(rootObj.users)) {
        if (rootObj.payload && typeof rootObj.payload === 'object' && !Array.isArray(rootObj.payload)) {
          rootObj = rootObj.payload as Record<string, unknown>;
        } else if (rootObj.data && typeof rootObj.data === 'object' && !Array.isArray(rootObj.data)) {
          rootObj = rootObj.data as Record<string, unknown>;
        }
      }

      let rawStateCandidate: unknown =
        rootObj.state !== undefined ? rootObj.state : rootObj;
      if (typeof rawStateCandidate === 'string') {
        try {
          rawStateCandidate = JSON.parse(rawStateCandidate);
        } catch {
          throw new Error('Data "state" di dalam berkas backup rusak dan tidak dapat dibaca.');
        }
      }

      if (!rawStateCandidate || typeof rawStateCandidate !== 'object' || Array.isArray(rawStateCandidate)) {
        throw new Error('Struktur berkas tidak dikenali sebagai file backup RuangKelas yang valid.');
      }

      const st = rawStateCandidate as Partial<SchoolState> & Record<string, unknown>;
      if (!Array.isArray(st.users)) {
        throw new Error('Struktur berkas backup tidak lengkap (daftar akun pengguna tidak ditemukan).');
      }
      if (!st.users.some((u) => u && typeof u === 'object' && u.role === 'admin' && String(u.username || '').trim() !== '')) {
        throw new Error('File backup tidak memiliki akun Administrator yang valid.');
      }
      if (!Array.isArray(st.classes) && !Array.isArray(st.students)) {
        throw new Error('Struktur berkas tidak dikenali sebagai file backup RuangKelas yang valid (data kelas/siswa tidak ditemukan).');
      }

      const safeState: SchoolState = {
        ...(st as SchoolState),
        users: st.users,
        classes: Array.isArray(st.classes) ? st.classes : [],
        students: Array.isArray(st.students) ? st.students : [],
        homeroomTeachers: Array.isArray(st.homeroomTeachers) ? st.homeroomTeachers : [],
        subjectItems: Array.isArray(st.subjectItems) ? st.subjectItems : [],
        absences: Array.isArray(st.absences) ? st.absences : [],
        fullAttendance: Array.isArray(st.fullAttendance) ? st.fullAttendance : [],
        truancies: Array.isArray(st.truancies) ? st.truancies : [],
        grades: Array.isArray(st.grades) ? st.grades : [],
        stsScores: Array.isArray(st.stsScores) ? st.stsScores : [],
        semesterScores: Array.isArray(st.semesterScores) ? st.semesterScores : [],
        tkaScores: Array.isArray(st.tkaScores) ? st.tkaScores : [],
      };

      const rawSnapshots =
        rootObj.academicYearSnapshots &&
        typeof rootObj.academicYearSnapshots === 'object' &&
        !Array.isArray(rootObj.academicYearSnapshots)
          ? (rootObj.academicYearSnapshots as Record<string, SchoolState>)
          : undefined;

      setPendingBackup({
        format: 'sksd-backup-v1',
        appName:
          (typeof rootObj.appName === 'string' && rootObj.appName.trim()) ||
          safeState.loginSettings?.appName ||
          'RuangKelas Digital',
        exportedAt:
          (typeof rootObj.exportedAt === 'string' && rootObj.exportedAt.trim()) ||
          new Date(file.lastModified || Date.now()).toISOString(),
        state: safeState,
        trash: Array.isArray(rootObj.trash) ? (rootObj.trash as DeletedArchiveItem[]) : undefined,
        academicYearSnapshots: rawSnapshots,
      });
      setPendingFileName(file.name);
      setPendingFileSize(file.size || rawText.length);
      window.setTimeout(() => {
        previewBoxRef.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }, 60);
    } catch (err) {
      setPendingBackup(null);
      setPendingFileName('');
      setPendingFileSize(0);
      if (fileInputRef.current) fileInputRef.current.value = '';
      setError(err instanceof Error ? err.message : 'Gagal membaca file backup JSON.');
    }
  }

  async function handleRestoreBackupConfirm() {
    if (!pendingBackup) return;
    setError('');
    setNotice('');
    setRestoringBackup(true);
    try {
      const res = await api.restoreBackup(pendingBackup);
      setPendingBackup(null);
      setPendingFileName('');
      setPendingFileSize(0);
      if (fileInputRef.current) fileInputRef.current.value = '';
      await Promise.all([onRefresh(), loadTrash()]);
      setNotice(res.message || 'Data aplikasi berhasil dipulihkan dari berkas backup.');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal memulihkan data backup.');
    } finally {
      setRestoringBackup(false);
    }
  }

  async function handleRestoreTrashItem(item: DeletedArchiveItem) {
    setError('');
    setNotice('');
    setRestoringId(item.id);
    try {
      const res = await api.restoreTrashItem(item.id);
      await Promise.all([onRefresh(), loadTrash()]);
      setNotice(`Data "${res.restoredTitle || item.title}" berhasil dipulihkan ke aplikasi.`);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal memulihkan data terhapus.');
    } finally {
      setRestoringId(null);
    }
  }

  async function handleDeleteTrashPermanent(id: string) {
    setError('');
    setNotice('');
    setDeletingId(id);
    try {
      await api.deleteTrashItem(id);
      setConfirmDeleteId(null);
      await loadTrash();
      setNotice('Arsip data terhapus telah dihapus secara permanen.');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal menghapus arsip.');
    } finally {
      setDeletingId(null);
    }
  }

  async function handleClearAllTrash() {
    setError('');
    setNotice('');
    setClearingAll(true);
    try {
      const res = await api.clearTrash();
      setConfirmClearAll(false);
      await loadTrash();
      setNotice(`${res.deletedCount} arsip data terhapus telah dikosongkan permanen.`);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Gagal mengosongkan arsip.');
    } finally {
      setClearingAll(false);
    }
  }

  const isConnected = autoSettings.connectionStatus === 'connected';

  return (
    <div className="space-y-6">
      {notice && (
        <div className="flex items-start gap-2.5 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-medium">
          <CheckCircle2 className="w-4 h-4 shrink-0 mt-0.5 text-emerald-600" />
          <span>{notice}</span>
        </div>
      )}

      {error && (
        <div className="flex items-start gap-2.5 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium">
          <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5 text-rose-600" />
          <span>{error}</span>
        </div>
      )}

      {/* BAGIAN 1: BACKUP & RESTORE DATABASE */}
      <div className="bg-white border border-indigo-100 rounded-2xl p-6 shadow-xs space-y-5">
        <div className="space-y-4">
          <div className="flex items-start gap-3">
            <div className="w-10 h-10 rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white flex items-center justify-center shrink-0 shadow-xs">
              <DatabaseBackup className="w-5 h-5" />
            </div>
            <div>
              <h2 className="text-lg font-bold text-slate-900">Backup &amp; Restore Database Sekolah</h2>
              <p className="text-xs text-slate-500 mt-0.5">
                Simpan salinan cadangan seluruh data aplikasi ke berkas JSON, atur jadwal hari &amp; waktu otomatis ke URL Drive, atau pulihkan kembali kapan saja.
              </p>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-2.5 pt-3 border-t border-slate-100">
            <button
              type="button"
              disabled={downloadingBackup}
              onClick={() => void handleDownloadBackup()}
              title="Unduh file backup (.json) langsung ke perangkat Anda di luar Google Drive"
              className="inline-flex items-center gap-2 px-4 py-2.5 text-xs font-semibold text-white bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-700 hover:to-blue-700 disabled:opacity-60 rounded-xl shadow-xs cursor-pointer"
            >
              <Download className="w-4 h-4" />
              {downloadingBackup ? 'Menyiapkan Backup...' : 'Unduh Backup Lengkap (.json)'}
            </button>

            <button
              type="button"
              disabled={downloadingSql}
              onClick={() => void handleDownloadSql()}
              className="inline-flex items-center gap-2 px-4 py-2.5 text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 disabled:opacity-60 rounded-xl cursor-pointer transition-colors"
              title="Unduh dump database SQL untuk MySQL / phpMyAdmin / MariaDB"
            >
              <Download className="w-4 h-4" />
              <span>{downloadingSql ? 'Menyiapkan SQL...' : 'Unduh SQL Dump (MySQL)'}</span>
            </button>

            <label className="inline-flex items-center gap-2 px-4 py-2.5 text-xs font-semibold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-xl cursor-pointer transition-colors">
              <Upload className="w-4 h-4" />
              <span>{pendingFileName ? `File dipilih: ${pendingFileName}` : 'Pilih File Backup (.json)'}</span>
              <input
                ref={fileInputRef}
                type="file"
                accept=".json,application/json"
                className="hidden"
                onClick={(e) => {
                  (e.currentTarget as HTMLInputElement).value = '';
                }}
                onChange={(e) => void handleFileSelected(e.target.files?.[0] || null)}
              />
            </label>
          </div>
        </div>

        {pendingBackup && (() => {
          const st = pendingBackup.state;
          const totalClasses = Array.isArray(st.classes) ? st.classes.length : 0;
          const totalStudents = Array.isArray(st.students) ? st.students.length : 0;
          const totalTeachers = Array.isArray(st.homeroomTeachers) ? st.homeroomTeachers.length : 0;
          const totalSubjects = Array.isArray(st.subjectItems) ? st.subjectItems.length : 0;
          const totalUsers = Array.isArray(st.users) ? st.users.length : 0;
          const totalAbsences =
            (Array.isArray(st.absences) ? st.absences.length : 0) +
            (Array.isArray(st.fullAttendance) ? st.fullAttendance.length : 0) +
            (Array.isArray(st.truancies) ? st.truancies.length : 0);
          const totalGrades =
            (Array.isArray(st.grades) ? st.grades.length : 0) +
            (Array.isArray(st.stsScores) ? st.stsScores.length : 0) +
            (Array.isArray(st.semesterScores) ? st.semesterScores.length : 0) +
            (Array.isArray(st.tkaScores) ? st.tkaScores.length : 0);
          const totalSnapshots = pendingBackup.academicYearSnapshots
            ? Object.keys(pendingBackup.academicYearSnapshots).length
            : 0;
          const totalTrash = Array.isArray(pendingBackup.trash) ? pendingBackup.trash.length : 0;
          const backupPeriod = [st.activeAcademicYear, st.activeSemester].filter(Boolean).join(' · ');

          return (
            <div
              ref={previewBoxRef}
              role="region"
              aria-label="Pratinjau File Backup Siap Dipulihkan"
              className="rounded-2xl border-2 border-amber-300 bg-amber-50/90 p-4 sm:p-5 space-y-3.5 shadow-xs"
            >
              <div className="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                <div className="space-y-1 min-w-0">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="inline-flex items-center gap-1.5 text-xs font-bold text-amber-950 uppercase tracking-wide">
                      <CheckCircle2 className="w-4 h-4 text-amber-600 shrink-0" />
                      Pratinjau File Backup Siap Dipulihkan
                    </span>
                    <span className="px-2 py-0.5 rounded-md bg-white/90 border border-amber-200 text-[10px] font-mono font-semibold text-amber-900">
                      {formatFileSizeBytes(pendingFileSize)}
                    </span>
                  </div>
                  <div className="text-xs text-amber-900 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                    <span>
                      Berkas: <span className="font-semibold break-all">{pendingFileName}</span>
                    </span>
                    <span className="text-amber-400">·</span>
                    <span>
                      Diekspor: <span className="font-semibold">{formatDateTimeIndo(pendingBackup.exportedAt)}</span>
                    </span>
                    {backupPeriod && (
                      <>
                        <span className="text-amber-400">·</span>
                        <span>
                          Periode: <span className="font-semibold">{backupPeriod}</span>
                        </span>
                      </>
                    )}
                  </div>
                </div>

                <div className="flex flex-wrap items-center gap-2 shrink-0">
                  <button
                    type="button"
                    onClick={() => {
                      setPendingBackup(null);
                      setPendingFileName('');
                      setPendingFileSize(0);
                      if (fileInputRef.current) fileInputRef.current.value = '';
                    }}
                    className="px-3 py-1.5 text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 rounded-lg cursor-pointer"
                  >
                    Batal
                  </button>
                  <button
                    type="button"
                    disabled={restoringBackup}
                    onClick={() => void handleRestoreBackupConfirm()}
                    className="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 disabled:opacity-60 rounded-lg cursor-pointer shadow-xs"
                  >
                    <RotateCcw className="w-3.5 h-3.5" />
                    {restoringBackup ? 'Memulihkan...' : 'Pulihkan Semua Data Sekarang'}
                  </button>
                </div>
              </div>

              <div className="text-[11px] text-amber-950 grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-2 pt-2.5 border-t border-amber-200/80">
                <div className="bg-white/75 rounded-lg px-2.5 py-1.5 border border-amber-200/60">
                  <div className="text-[10px] text-amber-700">Kelas</div>
                  <div className="font-bold font-mono">{totalClasses}</div>
                </div>
                <div className="bg-white/75 rounded-lg px-2.5 py-1.5 border border-amber-200/60">
                  <div className="text-[10px] text-amber-700">Siswa</div>
                  <div className="font-bold font-mono">{totalStudents}</div>
                </div>
                <div className="bg-white/75 rounded-lg px-2.5 py-1.5 border border-amber-200/60">
                  <div className="text-[10px] text-amber-700">Wali &amp; Mapel</div>
                  <div className="font-bold font-mono">{totalTeachers} / {totalSubjects}</div>
                </div>
                <div className="bg-white/75 rounded-lg px-2.5 py-1.5 border border-amber-200/60">
                  <div className="text-[10px] text-amber-700">Akun</div>
                  <div className="font-bold font-mono">{totalUsers}</div>
                </div>
                <div className="bg-white/75 rounded-lg px-2.5 py-1.5 border border-amber-200/60">
                  <div className="text-[10px] text-amber-700">Absensi</div>
                  <div className="font-bold font-mono">{totalAbsences}</div>
                </div>
                <div className="bg-white/75 rounded-lg px-2.5 py-1.5 border border-amber-200/60">
                  <div className="text-[10px] text-amber-700">Total Nilai</div>
                  <div className="font-bold font-mono">{totalGrades}</div>
                </div>
                <div className="bg-white/75 rounded-lg px-2.5 py-1.5 border border-amber-200/60">
                  <div className="text-[10px] text-amber-700">Snapshot Thn</div>
                  <div className="font-bold font-mono">{totalSnapshots}</div>
                </div>
                <div className="bg-white/75 rounded-lg px-2.5 py-1.5 border border-amber-200/60">
                  <div className="text-[10px] text-amber-700">Arsip Hapus</div>
                  <div className="font-bold font-mono">{totalTrash}</div>
                </div>
              </div>

              <p className="text-[11px] text-amber-800 leading-relaxed">
                Pastikan data di atas sesuai. Menekan <strong>Pulihkan Semua Data Sekarang</strong> akan menggantikan data aktif saat ini dengan isi berkas backup.
              </p>
            </div>
          );
        })()}

        <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
          <div className="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5">
            <div className="text-[11px] font-medium text-slate-500">Data Kelas</div>
            <div className="text-base font-bold text-slate-900 mt-0.5">{state.classes.length}</div>
          </div>
          <div className="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5">
            <div className="text-[11px] font-medium text-slate-500">Data Siswa</div>
            <div className="text-base font-bold text-slate-900 mt-0.5">{state.students.length}</div>
          </div>
          <div className="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5">
            <div className="text-[11px] font-medium text-slate-500">Wali Kelas</div>
            <div className="text-base font-bold text-slate-900 mt-0.5">{(state.homeroomTeachers || []).length}</div>
          </div>
          <div className="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5">
            <div className="text-[11px] font-medium text-slate-500">Catatan Absensi</div>
            <div className="text-base font-bold text-slate-900 mt-0.5">
              {state.absences.length + state.fullAttendance.length + (state.truancies || []).length}
            </div>
          </div>
          <div className="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5">
            <div className="text-[11px] font-medium text-slate-500">Data Nilai &amp; Raport</div>
            <div className="text-base font-bold text-slate-900 mt-0.5">
              {state.grades.length + (state.stsScores || []).length + (state.semesterScores || []).length + (state.tkaScores || []).length}
            </div>
          </div>
          <div className="rounded-xl border border-slate-200 bg-slate-50/70 px-3.5 py-2.5">
            <div className="text-[11px] font-medium text-slate-500">Arsip Terhapus</div>
            <div className="text-base font-bold text-amber-700 mt-0.5">{trashItems.length}</div>
          </div>
        </div>

        {/* PANEL BACKUP OTOMATIS & KIRIM KE URL DRIVE */}
        <div className="rounded-2xl border border-slate-200 bg-slate-50/50 p-5 space-y-4">
          <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div className="flex items-start gap-3">
              <div className="w-9 h-9 rounded-xl bg-gradient-to-br from-sky-500 to-indigo-600 text-white flex items-center justify-center shrink-0">
                <Clock className="w-4 h-4" />
              </div>
              <div>
                <h3 className="text-sm font-bold text-slate-900">
                  Backup Otomatis Terjadwal Pilihan Hari &amp; Waktu (Setel Sendiri)
                </h3>
                <p className="text-xs text-slate-500 mt-0.5">
                  Pilih hari pelaksanaan dan setel timer hitung mundur (Jam : Menit : Detik) untuk mengirim data backup otomatis langsung ke Google Drive tanpa mengunduh file ke perangkat.
                </p>
              </div>
            </div>

            <label className="inline-flex items-center gap-2.5 px-3.5 py-2 rounded-xl bg-white border border-slate-200 shadow-2xs cursor-pointer select-none self-start sm:self-auto">
              <input
                type="checkbox"
                checked={enabledDraft}
                onChange={(e) => {
                  const next = e.target.checked;
                  setEnabledDraft(next);
                  void handleSaveAutoConfig(
                    next,
                    scheduleDayDraft,
                    timerHoursDraft,
                    timerMinutesDraft,
                    timerSecondsDraft
                  );
                }}
                className="w-4 h-4 accent-indigo-600 rounded cursor-pointer"
              />
              <span className="text-xs font-semibold text-slate-800">
                {enabledDraft ? 'Backup Otomatis Aktif' : 'Aktifkan Backup Otomatis'}
              </span>
            </label>
          </div>

          {/* NOTIFIKASI STATUS KONEKSI: TERHUBUNG (HIJAU) / TERPUTUS HUBUNGAN (KUNING) */}
          <div
            role="status"
            className={`flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 p-4 rounded-xl border transition-colors ${
              isConnected
                ? 'bg-emerald-50 border-emerald-300 text-emerald-900'
                : 'bg-yellow-50 border-yellow-300 text-yellow-950'
            }`}
          >
            <div className="flex items-start gap-3">
              <div
                className={`w-8 h-8 rounded-lg flex items-center justify-center shrink-0 ${
                  isConnected
                    ? 'bg-emerald-600 text-white'
                    : 'bg-yellow-400 text-yellow-950'
                }`}
              >
                {isConnected ? <Wifi className="w-4 h-4" /> : <WifiOff className="w-4 h-4" />}
              </div>
              <div className="space-y-0.5">
                <div className="flex flex-wrap items-center gap-2">
                  <span
                    className={`inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-[11px] font-bold uppercase tracking-wide ${
                      isConnected
                        ? 'bg-emerald-600 text-white'
                        : 'bg-yellow-400 text-yellow-950'
                    }`}
                  >
                    <span
                      className={`w-2 h-2 rounded-full ${
                        isConnected ? 'bg-emerald-200 animate-pulse' : 'bg-yellow-800'
                      }`}
                    />
                    {isConnected ? 'Terhubung' : 'Terputus Hubungan'}
                  </span>
                  {autoSettings.enabled && (
                    <span className="text-[11px] font-semibold text-slate-700 font-mono tabular-nums">
                      Timer berikutnya ({getScheduleDayLabel(autoSettings.scheduleDay)}): {countdownText}
                    </span>
                  )}
                </div>
                <p className="text-xs font-medium leading-relaxed">
                  {autoSettings.lastStatusMessage ||
                    (isConnected
                      ? 'Terhubung — Backup siap dikirim otomatis ke URL Drive.'
                      : 'Terputus Hubungan — Belum terhubung ke URL Drive.')}
                </p>
              </div>
            </div>

            <div className="text-[11px] space-y-0.5 sm:text-right shrink-0 opacity-85">
              <div>
                Cek Terakhir:{' '}
                <span className="font-semibold">{formatDateTimeIndo(autoSettings.lastCheckedAt)}</span>
              </div>
              <div>
                Backup Terakhir:{' '}
                <span className="font-semibold">{formatDateTimeIndo(autoSettings.lastBackupAt)}</span>
              </div>
            </div>
          </div>

          {/* PENGATURAN PILIHAN HARI & TIMER (SETEL SENDIRI) + URL DRIVE */}
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-4 bg-white border border-slate-200 rounded-xl p-4">
            <div className="lg:col-span-6 space-y-3">
              <div className="flex items-center justify-between">
                <span className="block text-xs font-bold text-slate-700">
                  Pilihan Hari &amp; Timer Backup (Setel Sendiri)
                </span>
                <span className="text-[11px] font-mono font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-2 py-0.5 rounded-md">
                  {getScheduleDayLabel(scheduleDayDraft)} ·{' '}
                  {formatTimerDisplay({
                    timerHours: timerHoursDraft,
                    timerMinutes: timerMinutesDraft,
                    timerSeconds: timerSecondsDraft,
                  })}
                </span>
              </div>

              <div className="space-y-3">
                <div className="space-y-1.5">
                  <label htmlFor="auto-backup-day" className="block text-[11px] font-bold text-slate-700">
                    Pilih Hari Pelaksanaan
                  </label>
                  <select
                    id="auto-backup-day"
                    value={scheduleDayDraft}
                    onChange={(e) => setScheduleDayDraft(e.target.value as AutoBackupDayKey)}
                    className="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500"
                  >
                    {AUTO_BACKUP_DAYS_OPTIONS.map((d) => (
                      <option key={d.key} value={d.key}>
                        {d.label}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="space-y-1.5">
                  <span className="block text-[11px] font-bold text-slate-700">
                    Setel Timer Otomatis (Jam : Menit : Detik)
                  </span>
                  <div className="grid grid-cols-3 gap-2.5">
                    <div className="rounded-xl border border-slate-200 bg-slate-50 p-2.5">
                      <label htmlFor="auto-backup-timer-h" className="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                        Jam
                      </label>
                      <input
                        id="auto-backup-timer-h"
                        type="number"
                        min={0}
                        max={99}
                        value={timerHoursDraft}
                        onChange={(e) =>
                          setTimerHoursDraft(Math.max(0, Math.min(99, Math.floor(Number(e.target.value) || 0))))
                        }
                        className="w-full px-2.5 py-1.5 text-sm font-mono font-bold text-center text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500"
                      />
                    </div>
                    <div className="rounded-xl border border-slate-200 bg-slate-50 p-2.5">
                      <label htmlFor="auto-backup-timer-m" className="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                        Menit
                      </label>
                      <input
                        id="auto-backup-timer-m"
                        type="number"
                        min={0}
                        max={59}
                        value={timerMinutesDraft}
                        onChange={(e) =>
                          setTimerMinutesDraft(Math.max(0, Math.min(59, Math.floor(Number(e.target.value) || 0))))
                        }
                        className="w-full px-2.5 py-1.5 text-sm font-mono font-bold text-center text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500"
                      />
                    </div>
                    <div className="rounded-xl border border-slate-200 bg-slate-50 p-2.5">
                      <label htmlFor="auto-backup-timer-s" className="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                        Detik
                      </label>
                      <input
                        id="auto-backup-timer-s"
                        type="number"
                        min={0}
                        max={59}
                        value={timerSecondsDraft}
                        onChange={(e) =>
                          setTimerSecondsDraft(Math.max(0, Math.min(59, Math.floor(Number(e.target.value) || 0))))
                        }
                        className="w-full px-2.5 py-1.5 text-sm font-mono font-bold text-center text-slate-900 bg-white border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500"
                      />
                    </div>
                  </div>
                  <p className="text-[11px] text-slate-500">
                    Minimal total timer 10 detik. Saat hitungan mundur habis di hari terpilih, backup langsung dijalankan dan timer otomatis mengulang.
                  </p>
                </div>
              </div>

              <div className="rounded-xl border border-sky-200 bg-sky-50/70 px-3 py-2 text-[11px] text-sky-900 leading-relaxed">
                Saat <strong>Backup Otomatis Aktif</strong>, sistem hanya mengirim data backup langsung ke Google Drive tanpa mengunduh file ke perangkat. Untuk mengunduh file ke perangkat, gunakan tombol <strong>Unduh Backup Lengkap (.json)</strong> di atas.
              </div>
            </div>

            <div className="lg:col-span-6 space-y-2.5">
              <div className="space-y-1.5">
                <label htmlFor="auto-backup-drive-url" className="block text-xs font-bold text-slate-700">
                  URL Drive Tujuan Pengiriman Backup (Web App Apps Script)
                </label>
                <div className="relative">
                  <Link2 className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                  <input
                    id="auto-backup-drive-url"
                    type="url"
                    value={driveUrlDraft}
                    onChange={(e) => setDriveUrlDraft(e.target.value)}
                    placeholder="https://script.google.com/macros/s/.../exec"
                    className="w-full pl-10 pr-3.5 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500"
                  />
                </div>
              </div>

              <div className="space-y-1.5">
                <label htmlFor="auto-backup-folder-id" className="block text-[11px] font-bold text-slate-700">
                  URL / ID Folder Google Drive Tujuan (Opsional)
                </label>
                <input
                  id="auto-backup-folder-id"
                  type="text"
                  value={driveFolderIdDraft}
                  onChange={(e) => setDriveFolderIdDraft(e.target.value)}
                  placeholder="Tempel link folder Drive (https://drive.google.com/drive/folders/...) atau ID folder"
                  className="w-full px-3.5 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-indigo-500/30 focus:border-indigo-500"
                />
              </div>

              <p className="text-[11px] text-slate-500 leading-relaxed">
                Tempel URL Web App Google Apps Script (<code className="px-1 bg-slate-100 rounded">.../exec</code>) pada kolom URL Drive Tujuan, dan opsional tempel tautan folder Drive Anda agar file tersimpan tepat ke folder tersebut.
              </p>

              {/* TOMBOL FUNGSI DI BAWAH KETERANGAN */}
              <div className="flex flex-wrap items-center gap-2 pt-1">
                <button
                  type="button"
                  disabled={savingAutoConfig}
                  onClick={() =>
                    void handleSaveAutoConfig(
                      enabledDraft,
                      scheduleDayDraft,
                      timerHoursDraft,
                      timerMinutesDraft,
                      timerSecondsDraft
                    )
                  }
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 rounded-xl cursor-pointer"
                >
                  <Save className="w-3.5 h-3.5" />
                  {savingAutoConfig ? 'Menyimpan...' : 'Simpan Pengaturan'}
                </button>

                <button
                  type="button"
                  disabled={checkingDrive}
                  onClick={() => void handleCheckDriveConnection()}
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 disabled:opacity-60 rounded-xl cursor-pointer"
                >
                  <RefreshCw className={`w-3.5 h-3.5 ${checkingDrive ? 'animate-spin' : ''}`} />
                  {checkingDrive ? 'Menguji Koneksi...' : 'Uji Koneksi URL Drive'}
                </button>

                <button
                  type="button"
                  disabled={sendingDriveNow}
                  onClick={() => void handleRunBackupAndSendNow()}
                  title="Kirim data backup langsung ke Google Drive saja (tanpa mengunduh ke perangkat)"
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-sky-700 bg-sky-50 hover:bg-sky-100 border border-sky-200 disabled:opacity-60 rounded-xl cursor-pointer"
                >
                  <CloudUpload className="w-3.5 h-3.5" />
                  {sendingDriveNow ? 'Mengirim Backup...' : 'Backup & Kirim ke URL Drive Sekarang'}
                </button>
              </div>
            </div>
          </div>

          {/* PANDUAN INTEGRASI URL GOOGLE DRIVE TANPA OAUTH */}
          <div className="bg-white border border-slate-200 rounded-xl overflow-hidden">
            <button
              type="button"
              onClick={() => setShowDriveGuide((prev) => !prev)}
              className="w-full flex items-center justify-between px-4 py-3 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
            >
              <span>Panduan Menghubungkan URL Folder Google Drive (Google Apps Script)</span>
              {showDriveGuide ? (
                <ChevronUp className="w-4 h-4 text-slate-400" />
              ) : (
                <ChevronDown className="w-4 h-4 text-slate-400" />
              )}
            </button>

            {showDriveGuide && (
              <div className="px-4 pb-4 pt-2 border-t border-slate-100 space-y-3 text-xs text-slate-600">
                <ol className="list-decimal pl-5 space-y-1">
                  <li>
                    Buka <strong>script.google.com</strong> lalu buat proyek baru (atau buka proyek yang sudah ada) dan tempel skrip terbaru di bawah ini. Skrip sudah otomatis mengisi ID Folder Drive{' '}
                    <code className="px-1 py-0.5 bg-slate-100 rounded text-slate-800">{DEFAULT_DRIVE_FOLDER_ID}</code>.
                  </li>
                  <li>
                    Pastikan kolom <strong>URL / ID Folder Google Drive Tujuan</strong> di atas berisi ID atau link folder Drive Anda agar setiap backup tersimpan langsung ke folder tersebut.
                  </li>
                  <li>
                    Jika membuat deployment baru, klik <strong>Deploy &rarr; New deployment &rarr; Web app</strong> (<em>Execute as</em>: <strong>Me</strong>, <em>Who has access</em>: <strong>Anyone</strong>). <strong>Penting saat memperbarui skrip lama:</strong> setelah menyimpan kode, klik <strong>Deploy &rarr; Manage deployments &rarr; ikon Edit (pensil) &rarr; Version: New version &rarr; Deploy</strong> agar URL <code className="px-1 bg-slate-100 rounded">/exec</code> menjalankan skrip terbaru.
                  </li>
                  <li>
                    Salin URL Web App (<code className="px-1 py-0.5 bg-slate-100 rounded">https://script.google.com/macros/s/.../exec</code>), tempel di kolom <strong>URL Drive Tujuan</strong>, lalu klik <strong>Uji Koneksi URL Drive</strong>.
                  </li>
                </ol>

                <div className="relative">
                  <button
                    type="button"
                    onClick={() => void handleCopyAppsScript()}
                    className="absolute right-2.5 top-2.5 inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold bg-white/90 hover:bg-white text-slate-700 border border-slate-300 rounded-lg cursor-pointer"
                  >
                    {copiedScript ? (
                      <>
                        <Check className="w-3.5 h-3.5 text-emerald-600" />
                        Tersalin
                      </>
                    ) : (
                      <>
                        <Copy className="w-3.5 h-3.5" />
                        Salin Skrip
                      </>
                    )}
                  </button>
                  <pre className="p-3.5 rounded-xl bg-slate-900 text-slate-100 text-[11px] overflow-x-auto leading-relaxed">
                    <code>{generatedAppsScript}</code>
                  </pre>
                </div>
              </div>
            )}
          </div>
        </div>

        {/* PANEL INTEGRASI GOOGLE DRIVE - BUKTI TINDAK LANJUT KEDISIPLINAN */}
        {(() => {
          const isEvidenceConnected = autoSettings.evidenceConnectionStatus === 'connected';
          return (
            <div className="rounded-2xl border border-amber-200/80 bg-amber-50/40 p-5 space-y-4">
              <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div className="flex items-start gap-3">
                  <div className="w-9 h-9 rounded-xl bg-gradient-to-br from-amber-500 to-orange-600 text-white flex items-center justify-center shrink-0">
                    <FileCheck2 className="w-4 h-4" />
                  </div>
                  <div>
                    <h3 className="text-sm font-bold text-slate-900">
                      Integrasi Google Drive — Bukti Dokumen &amp; Foto Tindak Lanjut Kedisiplinan
                    </h3>
                    <p className="text-xs text-slate-600 mt-0.5">
                      Menyimpan unggahan bukti dokumen atau foto pembinaan pada menu Kedisiplinan — Tindak Lanjut langsung ke folder Google Drive sekolah.
                    </p>
                  </div>
                </div>
                <a
                  href={`https://drive.google.com/drive/folders/${encodeURIComponent(
                    (evidenceDriveFolderIdDraft || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID).trim()
                  )}`}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-amber-200 text-xs font-semibold text-amber-800 hover:bg-amber-50 shrink-0 self-start sm:self-auto"
                >
                  <FolderOpen className="w-3.5 h-3.5" />
                  Buka Folder Drive Bukti
                </a>
              </div>

              <div
                role="status"
                className={`flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 p-4 rounded-xl border transition-colors ${
                  isEvidenceConnected
                    ? 'bg-emerald-50 border-emerald-300 text-emerald-900'
                    : 'bg-yellow-50 border-yellow-300 text-yellow-950'
                }`}
              >
                <div className="flex items-start gap-3">
                  <div
                    className={`w-8 h-8 rounded-lg flex items-center justify-center shrink-0 ${
                      isEvidenceConnected ? 'bg-emerald-600 text-white' : 'bg-yellow-400 text-yellow-950'
                    }`}
                  >
                    {isEvidenceConnected ? <Wifi className="w-4 h-4" /> : <WifiOff className="w-4 h-4" />}
                  </div>
                  <div className="space-y-0.5">
                    <span
                      className={`inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-[11px] font-bold uppercase tracking-wide ${
                        isEvidenceConnected
                          ? 'bg-emerald-600 text-white'
                          : 'bg-yellow-400 text-yellow-950'
                      }`}
                    >
                      <span
                        className={`w-2 h-2 rounded-full ${
                          isEvidenceConnected ? 'bg-emerald-200 animate-pulse' : 'bg-yellow-800'
                        }`}
                      />
                      {isEvidenceConnected ? 'Terhubung' : 'Terputus Hubungan'}
                    </span>
                    <p className="text-xs font-medium leading-relaxed">
                      {autoSettings.evidenceLastStatusMessage ||
                        (isEvidenceConnected
                          ? 'Terhubung — Folder Drive siap menerima bukti tindak lanjut kedisiplinan.'
                          : 'Belum diuji koneksi ke folder Drive bukti kedisiplinan.')}
                    </p>
                  </div>
                </div>
                <div className="text-[11px] sm:text-right shrink-0 opacity-85">
                  <div>
                    Cek Terakhir:{' '}
                    <span className="font-semibold">
                      {formatDateTimeIndo(autoSettings.evidenceLastCheckedAt)}
                    </span>
                  </div>
                </div>
              </div>

              <div className="grid grid-cols-1 lg:grid-cols-12 gap-4 bg-white border border-amber-200/70 rounded-xl p-4">
                <div className="lg:col-span-6 space-y-1.5">
                  <label htmlFor="evidence-drive-url" className="block text-xs font-bold text-slate-700">
                    URL Web App Apps Script — Bukti Kedisiplinan (Opsional jika sama dengan Backup)
                  </label>
                  <div className="relative">
                    <Link2 className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input
                      id="evidence-drive-url"
                      type="url"
                      value={evidenceDriveUrlDraft}
                      onChange={(e) => setEvidenceDriveUrlDraft(e.target.value)}
                      placeholder="Kosongkan untuk memakai URL Drive Backup di atas, atau tempel .../exec"
                      className="w-full pl-10 pr-3.5 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-amber-500/30 focus:border-amber-500"
                    />
                  </div>
                  <p className="text-[11px] text-slate-500 leading-relaxed">
                    Jika dikosongkan, sistem otomatis memakai <strong>URL Drive Tujuan Backup</strong> di atas. Gunakan skrip Apps Script terbaru agar mendukung upload foto/dokumen.
                  </p>
                </div>

                <div className="lg:col-span-6 space-y-2.5">
                  <div className="space-y-1.5">
                    <label htmlFor="evidence-drive-folder-id" className="block text-xs font-bold text-slate-700">
                      ID / URL Folder Google Drive Bukti Kedisiplinan
                    </label>
                    <input
                      id="evidence-drive-folder-id"
                      type="text"
                      value={evidenceDriveFolderIdDraft}
                      onChange={(e) => setEvidenceDriveFolderIdDraft(e.target.value)}
                      placeholder={DEFAULT_EVIDENCE_DRIVE_FOLDER_ID}
                      className="w-full px-3.5 py-2 text-xs font-mono bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-amber-500/30 focus:border-amber-500"
                    />
                  </div>

                  <div className="flex flex-wrap items-center gap-2 pt-0.5">
                    <button
                      type="button"
                      disabled={savingEvidenceConfig}
                      onClick={() => void handleSaveEvidenceConfig()}
                      className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 disabled:opacity-60 rounded-xl cursor-pointer"
                    >
                      <Save className="w-3.5 h-3.5" />
                      {savingEvidenceConfig ? 'Menyimpan...' : 'Simpan Pengaturan Drive Bukti'}
                    </button>

                    <button
                      type="button"
                      disabled={checkingEvidenceDrive}
                      onClick={() => void handleCheckEvidenceDriveConnection()}
                      className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 disabled:opacity-60 rounded-xl cursor-pointer"
                    >
                      <RefreshCw
                        className={`w-3.5 h-3.5 ${checkingEvidenceDrive ? 'animate-spin' : ''}`}
                      />
                      {checkingEvidenceDrive ? 'Menguji Koneksi...' : 'Uji Koneksi Drive Bukti'}
                    </button>
                  </div>
                </div>
              </div>

              <div className="bg-white border border-amber-200/70 rounded-xl overflow-hidden">
                <button
                  type="button"
                  onClick={() => setShowEvidenceGuide((prev) => !prev)}
                  className="w-full flex items-center justify-between px-4 py-3 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                >
                  <span>
                    Panduan &amp; Skrip Google Apps Script Khusus Folder Bukti (ID:{' '}
                    <code className="px-1 bg-amber-50 text-amber-800 rounded">
                      {evidenceDriveFolderIdDraft || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID}
                    </code>
                    )
                  </span>
                  {showEvidenceGuide ? (
                    <ChevronUp className="w-4 h-4 text-slate-400" />
                  ) : (
                    <ChevronDown className="w-4 h-4 text-slate-400" />
                  )}
                </button>
                {showEvidenceGuide && (
                  <div className="px-4 pb-4 pt-2 border-t border-slate-100 space-y-3 text-xs text-slate-600">
                    <p>
                      Jika Anda sudah memasang skrip terbaru di atas, cukup pastikan deployment sudah memakai <strong>New version</strong>. Jika ingin menggunakan proyek Apps Script terpisah untuk folder bukti{' '}
                      <code className="px-1 py-0.5 bg-slate-100 rounded text-slate-800">
                        {evidenceDriveFolderIdDraft || DEFAULT_EVIDENCE_DRIVE_FOLDER_ID}
                      </code>
                      , salin skrip di bawah ini ke <strong>script.google.com</strong> lalu deploy sebagai Web App (<em>Execute as</em>: <strong>Me</strong>, <em>Who has access</em>: <strong>Anyone</strong>).
                    </p>
                    <div className="relative">
                      <button
                        type="button"
                        onClick={() => void handleCopyEvidenceAppsScript()}
                        className="absolute right-2.5 top-2.5 inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold bg-white/90 hover:bg-white text-slate-700 border border-slate-300 rounded-lg cursor-pointer"
                      >
                        {copiedEvidenceScript ? (
                          <>
                            <Check className="w-3.5 h-3.5 text-emerald-600" />
                            Tersalin
                          </>
                        ) : (
                          <>
                            <Copy className="w-3.5 h-3.5" />
                            Salin Skrip
                          </>
                        )}
                      </button>
                      <pre className="p-3.5 rounded-xl bg-slate-900 text-slate-100 text-[11px] overflow-x-auto leading-relaxed">
                        <code>{generatedEvidenceAppsScript}</code>
                      </pre>
                    </div>
                  </div>
                )}
              </div>
            </div>
          );
        })()}
      </div>

      {/* BAGIAN 2: ARSIP DATA TERHAPUS (RECYCLE BIN) */}
      <div className="bg-white border border-emerald-100 rounded-2xl p-6 shadow-xs space-y-5">
        <div className="space-y-4">
          <div className="flex items-start gap-3">
            <div className="w-10 h-10 rounded-xl bg-gradient-to-br from-emerald-500 to-teal-600 text-white flex items-center justify-center shrink-0 shadow-xs">
              <ArchiveRestore className="w-5 h-5" />
            </div>
            <div>
              <h2 className="text-lg font-bold text-slate-900">Arsip Data Terhapus (Recycle Bin)</h2>
              <p className="text-xs text-slate-500 mt-0.5">
                Setiap data yang terhapus di dalam aplikasi otomatis disimpan di sini agar dapat di-restore ulang jika tidak sengaja terhapus.
              </p>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-2 pt-3 border-t border-slate-100">
            <button
              type="button"
              onClick={() => void loadTrash()}
              className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl cursor-pointer"
            >
              <RefreshCw className={`w-3.5 h-3.5 ${loadingTrash ? 'animate-spin' : ''}`} />
              Muat Ulang
            </button>

            {trashItems.length > 0 && (
              confirmClearAll ? (
                <div className="inline-flex items-center gap-1.5 bg-rose-50 border border-rose-200 rounded-xl px-2.5 py-1.5">
                  <span className="text-[11px] font-semibold text-rose-700">Hapus permanen semua?</span>
                  <button
                    type="button"
                    disabled={clearingAll}
                    onClick={() => void handleClearAllTrash()}
                    className="px-2.5 py-1 text-[11px] font-bold text-white bg-rose-600 hover:bg-rose-700 rounded-lg cursor-pointer"
                  >
                    {clearingAll ? 'Menghapus...' : 'Ya, Kosongkan'}
                  </button>
                  <button
                    type="button"
                    onClick={() => setConfirmClearAll(false)}
                    className="px-2 py-1 text-[11px] font-semibold text-slate-600 hover:text-slate-900 cursor-pointer"
                  >
                    Batal
                  </button>
                </div>
              ) : (
                <button
                  type="button"
                  onClick={() => setConfirmClearAll(true)}
                  className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-xl cursor-pointer"
                >
                  <Trash2 className="w-3.5 h-3.5" />
                  Kosongkan Arsip
                </button>
              )
            )}
          </div>
        </div>

        {/* Filter & Pencarian */}
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1">
            <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              type="text"
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              placeholder="Cari nama data, detail, atau pelaku penghapusan..."
              className="w-full pl-10 pr-3.5 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500"
            />
          </div>
          <select
            value={categoryFilter}
            onChange={(e) => setCategoryFilter(e.target.value)}
            className="px-3.5 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500 font-medium text-slate-700"
          >
            <option value="ALL">Semua Kategori ({trashItems.length})</option>
            {categories.map((cat) => (
              <option key={cat} value={cat}>
                {cat}
              </option>
            ))}
          </select>
        </div>

        {/* Daftar Arsip Data Terhapus */}
        {loadingTrash ? (
          <div className="py-12 text-center text-xs text-slate-500">Memuat arsip data terhapus...</div>
        ) : filteredTrash.length === 0 ? (
          <div className="py-12 text-center border border-dashed border-slate-200 rounded-xl bg-slate-50/50 space-y-2">
            <History className="w-8 h-8 text-slate-300 mx-auto" />
            <div className="text-sm font-semibold text-slate-700">
              {trashItems.length === 0
                ? 'Belum ada data terhapus di dalam arsip'
                : 'Tidak ada arsip yang cocok dengan filter pencarian'}
            </div>
            <p className="text-xs text-slate-500 max-w-md mx-auto">
              Jika ada data siswa, kelas, absensi, materi, pelanggaran, atau akun yang dihapus, arsipnya akan otomatis muncul di sini untuk dipulihkan.
            </p>
          </div>
        ) : (
          <div className="overflow-x-auto border border-slate-200 rounded-xl">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold text-slate-700">
                  <th className="py-3 px-4">Waktu Dihapus</th>
                  <th className="py-3 px-4">Kategori</th>
                  <th className="py-3 px-4">Data &amp; Keterangan</th>
                  <th className="py-3 px-4">Dihapus Oleh</th>
                  <th className="py-3 px-4 text-right">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {filteredTrash.map((item) => (
                  <tr key={item.id} className="hover:bg-emerald-50/25">
                    <td className="py-3 px-4 text-xs text-slate-600 whitespace-nowrap">
                      {formatDateTimeIndo(item.deletedAt)}
                    </td>
                    <td className="py-3 px-4 whitespace-nowrap">
                      <span className="inline-flex items-center px-2.5 py-0.5 rounded-lg text-[11px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
                        {item.categoryLabel}
                      </span>
                    </td>
                    <td className="py-3 px-4">
                      <div className="font-semibold text-slate-900 text-xs flex items-center gap-2">
                        <span>{item.title}</span>
                        {item.itemCount > 1 && (
                          <span className="text-[10px] font-bold px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">
                            {item.itemCount} item
                          </span>
                        )}
                      </div>
                      {item.detail && <div className="text-[11px] text-slate-500 mt-0.5">{item.detail}</div>}
                    </td>
                    <td className="py-3 px-4 text-xs text-slate-600 whitespace-nowrap">{item.deletedBy || 'Admin'}</td>
                    <td className="py-3 px-4 text-right whitespace-nowrap">
                      <div className="inline-flex items-center gap-1.5">
                        <button
                          type="button"
                          disabled={restoringId === item.id}
                          onClick={() => void handleRestoreTrashItem(item)}
                          className="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 rounded-lg cursor-pointer"
                        >
                          <RotateCcw className="w-3.5 h-3.5" />
                          {restoringId === item.id ? 'Memulihkan...' : 'Pulihkan'}
                        </button>

                        {confirmDeleteId === item.id ? (
                          <span className="inline-flex items-center gap-1 ml-1">
                            <button
                              type="button"
                              disabled={deletingId === item.id}
                              onClick={() => void handleDeleteTrashPermanent(item.id)}
                              className="px-2.5 py-1.5 text-[11px] font-bold text-white bg-rose-600 hover:bg-rose-700 rounded-lg cursor-pointer"
                            >
                              {deletingId === item.id ? '...' : 'Hapus'}
                            </button>
                            <button
                              type="button"
                              onClick={() => setConfirmDeleteId(null)}
                              className="px-2 py-1.5 text-[11px] font-semibold text-slate-600 hover:text-slate-900 cursor-pointer"
                            >
                              Batal
                            </button>
                          </span>
                        ) : (
                          <button
                            type="button"
                            onClick={() => setConfirmDeleteId(item.id)}
                            title="Hapus permanen dari arsip"
                            className="p-1.5 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg cursor-pointer"
                          >
                            <Trash2 className="w-4 h-4" />
                          </button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </div>
  );
}
