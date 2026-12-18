import type { LoginAppearanceSettings } from '../types.ts';

export const DEFAULT_LOGIN_LOGO_URL = '/assets/images/school_logo_1796660079827.jpg';
export const DEFAULT_LOGIN_BG_URL = '/assets/images/login_school_bg_1796660080821.jpg';

export function createDefaultLoginSettings(schoolName = 'SMP NEGERI 4 TULUNGAGUNG'): LoginAppearanceSettings {
  return {
    schoolName,
    schoolTagline: 'RuangKelas — Sistem Kelas Sekolah Digital & Manajemen Akademik',
    logoUrl: DEFAULT_LOGIN_LOGO_URL,
    websiteLogoUrl: '',
    backgroundUrl: DEFAULT_LOGIN_BG_URL,
    backgroundOpacity: 40, // 40% transparan (60% kejelasan gambar)
    appBackgroundUrl: '',
    appBackgroundOpacity: 80, // 80% transparan (20% kejelasan latar semua tampilan)
    appName: 'RuangKelas',
  };
}

export function normalizeLoginSettings(
  settings?: Partial<LoginAppearanceSettings> | null,
  fallbackSchoolName = 'SMP NEGERI 4 TULUNGAGUNG'
): LoginAppearanceSettings {
  const defaults = createDefaultLoginSettings(fallbackSchoolName);
  const rawOpacity = Number(settings?.backgroundOpacity);
  const clampedOpacity = Number.isFinite(rawOpacity)
    ? Math.max(1, Math.min(100, Math.round(rawOpacity)))
    : defaults.backgroundOpacity;
  const rawAppOpacity = Number(settings?.appBackgroundOpacity);
  const clampedAppOpacity = Number.isFinite(rawAppOpacity)
    ? Math.max(1, Math.min(100, Math.round(rawAppOpacity)))
    : (defaults.appBackgroundOpacity ?? 80);

  return {
    schoolName: settings?.schoolName?.trim() || defaults.schoolName,
    schoolTagline: settings?.schoolTagline?.trim() || defaults.schoolTagline,
    logoUrl: settings?.logoUrl !== undefined ? settings.logoUrl : defaults.logoUrl,
    websiteLogoUrl:
      settings?.websiteLogoUrl !== undefined
        ? settings.websiteLogoUrl
        : (defaults.websiteLogoUrl ?? ''),
    backgroundUrl: settings?.backgroundUrl !== undefined ? settings.backgroundUrl : defaults.backgroundUrl,
    backgroundOpacity: clampedOpacity,
    appBackgroundUrl: settings?.appBackgroundUrl !== undefined ? settings.appBackgroundUrl : (defaults.appBackgroundUrl ?? ''),
    appBackgroundOpacity: clampedAppOpacity,
    appName: settings?.appName?.trim() || defaults.appName || 'RuangKelas',
  };
}

export function resolveMediaAssetUrl(raw?: string | null): string {
  const trimmed = String(raw || '').trim();
  if (!trimmed) return '';
  if (/^(data:|blob:|https?:\/\/)/i.test(trimmed)) {
    return trimmed;
  }
  const phpDriveMatch = trimmed.match(/(?:^|\/)api\.php\?[^#]*action=media_drive_file&id=([A-Za-z0-9_-]{10,120})/i);
  if (phpDriveMatch && phpDriveMatch[1]) {
    return `/api/media-library/drive/${phpDriveMatch[1]}`;
  }
  if (/^\/?(?:sekolahku\/)?api\/media-library\/drive\/([A-Za-z0-9_-]{10,120})$/i.test(trimmed)) {
    const id = trimmed.split('/').pop() || '';
    return `/api/media-library/drive/${id}`;
  }
  if (trimmed.startsWith('/sekolahku/assets/images/')) {
    return `./assets/images/${trimmed.slice('/sekolahku/assets/images/'.length)}`;
  }
  if (trimmed.startsWith('sekolahku/assets/images/')) {
    return `./assets/images/${trimmed.slice('sekolahku/assets/images/'.length)}`;
  }
  if (trimmed.startsWith('/assets/')) {
    return `.${trimmed}`;
  }
  if (trimmed.startsWith('assets/')) {
    return `./${trimmed}`;
  }
  if (trimmed.startsWith('/src/assets/')) {
    return `.${trimmed}`;
  }
  if (trimmed.startsWith('src/assets/')) {
    return `./${trimmed}`;
  }
  return trimmed;
}

export async function readAndResizeImageFile(
  file: File,
  options: { maxWidth: number; maxHeight: number; preserveAlpha?: boolean }
): Promise<string> {
  const dataUrl = await new Promise<string>((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(String(reader.result || ''));
    reader.onerror = () => reject(new Error('Gagal membaca berkas gambar.'));
    reader.readAsDataURL(file);
  });

  return await new Promise<string>((resolve, reject) => {
    const img = new Image();
    img.onload = () => {
      let { width, height } = img;
      const ratio = Math.min(options.maxWidth / width, options.maxHeight / height, 1);
      width = Math.max(1, Math.round(width * ratio));
      height = Math.max(1, Math.round(height * ratio));

      const canvas = document.createElement('canvas');
      canvas.width = width;
      canvas.height = height;
      const ctx = canvas.getContext('2d');
      if (!ctx) {
        resolve(dataUrl);
        return;
      }
      ctx.drawImage(img, 0, 0, width, height);
      const mime = options.preserveAlpha ? 'image/png' : 'image/jpeg';
      resolve(canvas.toDataURL(mime, options.preserveAlpha ? undefined : 0.86));
    };
    img.onerror = () => reject(new Error('Format gambar tidak valid atau rusak.'));
    img.src = dataUrl;
  });
}
