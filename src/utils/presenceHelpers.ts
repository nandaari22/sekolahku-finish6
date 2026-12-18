import type { ClassRoom, OnlinePresenceEntry, UserAccount } from '../types.ts';

export function getPresenceAccountKey(entry: OnlinePresenceEntry): string {
  const portal = entry.portal === 'student' ? 'student' : 'staff';
  const accountId = (entry.userId || entry.username || entry.name || '').trim().toLowerCase();
  const name = (entry.name || '').trim().toLowerCase();
  const role = entry.role || (portal === 'student' ? 'siswa' : 'guru');
  const className = (entry.className || '').trim().toLowerCase();
  return `${portal}::${accountId}::${name}::${role}::${className}`;
}

export function getPresenceEntryKey(entry: OnlinePresenceEntry): string {
  const ip = (entry.ipAddress || '').trim().toLowerCase() || 'unknown';
  return `${getPresenceAccountKey(entry)}::${ip}`;
}

export function isSamePresenceAccount(
  entry: OnlinePresenceEntry,
  user?: UserAccount | null,
  classes?: ClassRoom[]
): boolean {
  if (!user) return false;
  if (entry.userId && user.id && entry.userId === user.id) return true;
  if (
    entry.username &&
    user.username &&
    entry.username.trim().toLowerCase() === user.username.trim().toLowerCase()
  ) {
    return true;
  }
  const sameName = entry.name.trim().toLowerCase() === user.name.trim().toLowerCase();
  const sameRole = entry.role === user.role;
  if (!sameName || !sameRole) return false;
  if (user.role === 'siswa' && user.classId && classes) {
    const clsName = classes.find((c) => c.id === user.classId)?.name;
    if (clsName && entry.className) {
      return clsName.trim().toLowerCase() === entry.className.trim().toLowerCase();
    }
  }
  return true;
}

export function isSelfPresenceEntry(
  entry: OnlinePresenceEntry,
  user?: UserAccount | null,
  classes?: ClassRoom[],
  viewerIp?: string
): boolean {
  if (!isSamePresenceAccount(entry, user, classes)) return false;
  const entryIp = (entry.ipAddress || '').trim().toLowerCase();
  const currentIp = (viewerIp || '').trim().toLowerCase();
  if (entryIp && currentIp && entryIp !== currentIp) {
    return false;
  }
  return true;
}

export function formatPresenceRoleLabel(role: OnlinePresenceEntry['role']): string {
  if (role === 'admin') return 'Admin';
  if (role === 'sekretaris') return 'Sekretaris';
  if (role === 'siswa') return 'Siswa';
  return 'Guru';
}

export function formatRelativeSeen(iso?: string): string {
  if (!iso) return 'Aktif';
  const ts = Date.parse(iso);
  if (Number.isNaN(ts)) return 'Aktif';
  const diffSec = Math.max(0, Math.floor((Date.now() - ts) / 1000));
  if (diffSec < 10) return 'Aktif sekarang';
  if (diffSec < 60) return `${diffSec}d lalu`;
  const mins = Math.floor(diffSec / 60);
  return `${mins}m lalu`;
}

export function formatClockTime(iso?: string): string {
  if (!iso) return '';
  const ts = Date.parse(iso);
  if (Number.isNaN(ts)) return '';
  return new Date(ts).toLocaleTimeString('id-ID', {
    hour: '2-digit',
    minute: '2-digit',
  });
}

export function formatDurationIndo(totalSeconds: number): string {
  const sec = Math.max(0, Math.floor(Number(totalSeconds) || 0));
  if (sec < 60) {
    return `${sec} detik`;
  }
  const hours = Math.floor(sec / 3600);
  const mins = Math.floor((sec % 3600) / 60);
  const remSec = sec % 60;
  if (hours > 0) {
    if (mins > 0) return `${hours} jam ${mins} menit`;
    return `${hours} jam`;
  }
  if (remSec > 0 && mins < 10) {
    return `${mins} menit ${remSec} detik`;
  }
  return `${mins} menit`;
}

export function formatIndoDateShort(dateStr?: string): string {
  if (!dateStr || !/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) return dateStr || '';
  const [y, m, d] = dateStr.split('-').map(Number);
  const dt = new Date(Date.UTC(y, m - 1, d, 12, 0, 0));
  return dt.toLocaleDateString('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'Asia/Jakarta',
  });
}

