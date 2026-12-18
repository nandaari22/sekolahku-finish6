import type { AutoBackupDayKey, AutoBackupSettings, BackupPayload } from '../types.ts';

export const AUTO_BACKUP_DAYS_OPTIONS: Array<{
  key: AutoBackupDayKey;
  label: string;
}> = [
  { key: 'everyday', label: 'Setiap Hari' },
  { key: 'senin', label: 'Senin' },
  { key: 'selasa', label: 'Selasa' },
  { key: 'rabu', label: 'Rabu' },
  { key: 'kamis', label: 'Kamis' },
  { key: 'jumat', label: 'Jumat' },
  { key: 'sabtu', label: 'Sabtu' },
  { key: 'minggu', label: 'Minggu' },
];

export const AUTO_BACKUP_NEXT_AT_KEY = 'sksd_auto_backup_next_at';

const DAY_INDEX_TO_KEY: AutoBackupDayKey[] = [
  'minggu',
  'senin',
  'selasa',
  'rabu',
  'kamis',
  'jumat',
  'sabtu',
];

export function isMatchingScheduleDay(scheduleDay: AutoBackupDayKey, date = new Date()): boolean {
  if (!scheduleDay || scheduleDay === 'everyday') return true;
  return DAY_INDEX_TO_KEY[date.getDay()] === scheduleDay;
}

export function getScheduleDayLabel(scheduleDay: AutoBackupDayKey): string {
  return AUTO_BACKUP_DAYS_OPTIONS.find((d) => d.key === scheduleDay)?.label || 'Setiap Hari';
}

export function getTimerDurationMs(
  cfg: Pick<AutoBackupSettings, 'timerHours' | 'timerMinutes' | 'timerSeconds'>
): number {
  const h = Math.max(0, Math.min(99, Math.floor(Number(cfg.timerHours) || 0)));
  const m = Math.max(0, Math.min(59, Math.floor(Number(cfg.timerMinutes) || 0)));
  const s = Math.max(0, Math.min(59, Math.floor(Number(cfg.timerSeconds) || 0)));
  const totalSec = h * 3600 + m * 60 + s;
  return Math.max(10, totalSec) * 1000;
}

export function formatTimerDisplay(
  cfg: Pick<AutoBackupSettings, 'timerHours' | 'timerMinutes' | 'timerSeconds'>
): string {
  const totalSec = Math.floor(getTimerDurationMs(cfg) / 1000);
  const h = Math.floor(totalSec / 3600);
  const m = Math.floor((totalSec % 3600) / 60);
  const s = totalSec % 60;
  return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
}

export function extractDriveFolderId(raw: string): string {
  const trimmed = String(raw || '').trim();
  if (!trimmed) return '';
  const folderMatch = trimmed.match(/\/folders\/([a-zA-Z0-9_-]+)/);
  if (folderMatch?.[1]) return folderMatch[1];
  const idParamMatch = trimmed.match(/[?&]id=([a-zA-Z0-9_-]+)/);
  if (idParamMatch?.[1]) return idParamMatch[1];
  return trimmed;
}

export function formatBackupTimestamp(date = new Date()): string {
  const yyyy = date.getFullYear();
  const mm = String(date.getMonth() + 1).padStart(2, '0');
  const dd = String(date.getDate()).padStart(2, '0');
  const hh = String(date.getHours()).padStart(2, '0');
  const min = String(date.getMinutes()).padStart(2, '0');
  const ss = String(date.getSeconds()).padStart(2, '0');
  return `${yyyy}-${mm}-${dd}_${hh}-${min}-${ss}`;
}

export function buildBackupFileName(date = new Date()): string {
  return `backup-ruangkelas-${formatBackupTimestamp(date)}.json`;
}

export function buildSqlBackupFileName(date = new Date()): string {
  return `sistem_kelas_sekolah_digital-${formatBackupTimestamp(date)}.sql`;
}

export function triggerBackupJsonDownload(payload: BackupPayload, customFileName?: string): string {
  const fileName = customFileName || buildBackupFileName();
  const json = JSON.stringify(payload, null, 2);
  const blob = new Blob([json], { type: 'application/json;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = fileName;
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  return fileName;
}

export function formatCountdownMs(ms: number): string {
  if (!Number.isFinite(ms) || ms <= 0) return '00:00:00';
  const totalSec = Math.floor(ms / 1000);
  const hours = Math.floor(totalSec / 3600);
  const mins = Math.floor((totalSec % 3600) / 60);
  const secs = totalSec % 60;
  return `${String(hours).padStart(2, '0')}:${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}

export function getStoredNextAutoBackupAt(): number | null {
  try {
    const raw = localStorage.getItem(AUTO_BACKUP_NEXT_AT_KEY);
    if (!raw) return null;
    const num = Number(raw);
    return Number.isFinite(num) && num > 0 ? num : null;
  } catch {
    return null;
  }
}

export function setStoredNextAutoBackupAt(tsMs: number | null): void {
  try {
    if (tsMs === null || !Number.isFinite(tsMs) || tsMs <= 0) {
      localStorage.removeItem(AUTO_BACKUP_NEXT_AT_KEY);
    } else {
      localStorage.setItem(AUTO_BACKUP_NEXT_AT_KEY, String(Math.round(tsMs)));
    }
  } catch {
    // ignore storage quota errors
  }
}

export const DEFAULT_DRIVE_FOLDER_ID = '1Yf1ufo1kgsUTmIzr50zOpP_CBhDYS9gE';
export const DEFAULT_EVIDENCE_DRIVE_FOLDER_ID = '1pva09Oxkjqdni4xorx6DF5vox6Hv3XIf';

export function buildAppsScriptTemplate(folderIdInput?: string): string {
  const cleanId = extractDriveFolderId(folderIdInput || '') || DEFAULT_DRIVE_FOLDER_ID;
  return `function extractFolderId_(raw) {
  if (!raw) return '';
  var s = String(raw).trim();
  if (!s || s === 'TEMPEL_ID_FOLDER_GOOGLE_DRIVE_ANDA') return '';
  var m = s.match(/\\/folders\\/([a-zA-Z0-9_-]+)/);
  if (m && m[1]) return m[1];
  return s;
}

function getTargetFolder_(overrideFolder) {
  var defaultId = '${cleanId}';
  var id = extractFolderId_(overrideFolder) || extractFolderId_(defaultId);
  if (id) {
    return DriveApp.getFolderById(id);
  }
  return DriveApp.getRootFolder();
}

function jsonOut_(obj) {
  return ContentService
    .createTextOutput(JSON.stringify(obj))
    .setMimeType(ContentService.MimeType.JSON);
}

function doGet(e) {
  try {
    var params = (e && e.parameter) ? e.parameter : {};
    var folderIdParam = params.folderId || '';
    var folder = getTargetFolder_(folderIdParam);
    var action = String(params.action || '').trim();

    if (action === 'listFiles') {
      var files = folder.getFiles();
      var items = [];
      var imageMimeRe = /^image\\/(png|jpe?g|webp|gif|svg\\+xml)$/i;
      var imageExtRe = /\\.(png|jpe?g|webp|gif|svg)$/i;
      while (files.hasNext()) {
        var f = files.next();
        if (f.isTrashed && f.isTrashed()) continue;
        var mime = String(f.getMimeType() || '');
        var fname = String(f.getName() || '');
        if (!imageMimeRe.test(mime) && !imageExtRe.test(fname)) continue;
        items.push({
          fileId: f.getId(),
          filename: fname,
          mimeType: mime || 'image/jpeg',
          sizeBytes: f.getSize(),
          updatedAt: f.getLastUpdated() ? f.getLastUpdated().toISOString() : '',
          fileUrl: f.getUrl()
        });
        if (items.length >= 300) break;
      }
      items.sort(function(a, b) {
        return String(b.updatedAt || '').localeCompare(String(a.updatedAt || ''));
      });
      return jsonOut_({
        ok: true,
        action: 'listFiles',
        supportsGallery: true,
        folderId: folder.getId(),
        folderName: folder.getName(),
        items: items
      });
    }

    if (action === 'getFile') {
      var fileId = String(params.fileId || '').trim();
      if (!fileId) {
        return jsonOut_({ ok: false, error: 'fileId wajib diisi.' });
      }
      var targetFile = DriveApp.getFileById(fileId);
      var blob = targetFile.getBlob();
      var bytes = blob.getBytes();
      if (bytes.length > 6 * 1024 * 1024) {
        return jsonOut_({ ok: false, error: 'Ukuran gambar terlalu besar (>6 MB).' });
      }
      return jsonOut_({
        ok: true,
        action: 'getFile',
        fileId: targetFile.getId(),
        filename: targetFile.getName(),
        mimeType: blob.getContentType() || targetFile.getMimeType() || 'image/jpeg',
        base64Data: Utilities.base64Encode(bytes)
      });
    }

    return jsonOut_({
      ok: true,
      status: 'Terhubung',
      supportsBase64: true,
      supportsGallery: true,
      folderId: folder.getId(),
      folderName: folder.getName()
    });
  } catch (err) {
    return jsonOut_({
      ok: false,
      error: err && err.message ? err.message : String(err)
    });
  }
}

function doPost(e) {
  try {
    var rawBody = (e && e.postData && e.postData.contents) ? e.postData.contents : '{}';
    var data = JSON.parse(rawBody);
    var folder = getTargetFolder_(data.folderId || '');

    if (data.action === 'deleteFile') {
      var delId = String(data.fileId || '').trim();
      if (!delId) {
        return jsonOut_({ ok: false, error: 'fileId wajib diisi.' });
      }
      var delFile = DriveApp.getFileById(delId);
      var parents = delFile.getParents();
      var inFolder = false;
      while (parents.hasNext()) {
        if (parents.next().getId() === folder.getId()) {
          inFolder = true;
          break;
        }
      }
      if (!inFolder) {
        return jsonOut_({ ok: false, error: 'File tidak berada di folder target.' });
      }
      delFile.setTrashed(true);
      return jsonOut_({
        ok: true,
        action: 'deleteFile',
        deletedFileId: delId,
        folderId: folder.getId()
      });
    }

    var fileName = data.filename || ('backup-ruangkelas-' + Utilities.formatDate(new Date(), 'Asia/Jakarta', 'yyyy-MM-dd_HH-mm-ss') + '.json');
    var mimeType = data.mimeType || 'application/json';
    var blob;
    var isBase64 = (data.encoding === 'base64' && data.base64Data);
    if (isBase64) {
      var decodedBytes = Utilities.base64Decode(String(data.base64Data));
      blob = Utilities.newBlob(decodedBytes, mimeType, fileName);
    } else {
      var content = typeof data.payload === 'object'
        ? JSON.stringify(data.payload, null, 2)
        : String(data.payload || rawBody);
      blob = Utilities.newBlob(content, mimeType, fileName);
    }
    var file = folder.createFile(blob);
    if (data.makePublic) {
      try {
        file.setSharing(DriveApp.Access.ANYONE_WITH_LINK, DriveApp.Permission.VIEW);
      } catch (_shareErr) {}
    }
    return jsonOut_({
      ok: true,
      encoding: isBase64 ? 'base64' : 'json',
      fileId: file.getId(),
      fileName: file.getName(),
      mimeType: file.getMimeType(),
      folderId: folder.getId(),
      folderName: folder.getName(),
      fileUrl: file.getUrl()
    });
  } catch (err) {
    return jsonOut_({
      ok: false,
      error: err && err.message ? err.message : String(err)
    });
  }
}`;
}

export const APPS_SCRIPT_DRIVE_TEMPLATE = buildAppsScriptTemplate(DEFAULT_DRIVE_FOLDER_ID);
