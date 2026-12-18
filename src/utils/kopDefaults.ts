import type {
  KopFontStyle,
  KopFontWeight,
  KopLineConfig,
  StsKeySubjectConfig,
  StsKopLines,
  StsPrintPageSettings,
  StsReportSettings,
} from '../types.ts';

export const STS_KEY_SUBJECT_NAMES: readonly string[] = [
  'Pendidikan Agama dan Budi Pekerti',
  'Pendidikan Pancasila',
  'Bahasa Indonesia',
  'Matematika',
  'Ilmu Pengetahuan Alam',
  'Ilmu Pengetahuan Sosial',
  'Bahasa Inggris',
  'Pendidikan Jasmani, Olah Raga dan Kesehatan',
  'Informatika',
  'Seni Budaya / Prakarya',
  'Bahasa Jawa',
];

export const DEFAULT_SEMESTER_SUBJECT_ORDER: readonly string[] = [
  'PAIBP',
  'PPKN',
  'BIN',
  'BIG',
  'MULOK',
  'MTK',
  'IPA',
  'IPS',
  'PJOK',
  'PSB',
  'INF',
];

export const OPTIONAL_PAK_SUBJECT_CODE = 'PAK';

export const ALL_SEMESTER_SUBJECT_CODES: readonly string[] = [
  ...DEFAULT_SEMESTER_SUBJECT_ORDER,
  OPTIONAL_PAK_SUBJECT_CODE,
];

export function normalizeSemesterSubjectOrder(raw?: unknown): string[] {
  const validSet = new Set(ALL_SEMESTER_SUBJECT_CODES);
  const result: string[] = [];
  if (Array.isArray(raw)) {
    for (const entry of raw) {
      const code = String(entry ?? '').trim().toUpperCase();
      if (validSet.has(code) && !result.includes(code)) {
        result.push(code);
      }
    }
  }
  for (const code of ALL_SEMESTER_SUBJECT_CODES) {
    if (!result.includes(code)) {
      result.push(code);
    }
  }
  return result;
}

export function normalizeSemesterPakClassIds(raw?: unknown): string[] {
  if (!Array.isArray(raw)) return [];
  const result: string[] = [];
  for (const entry of raw) {
    const id = String(entry ?? '').trim();
    if (id && !result.includes(id)) {
      result.push(id);
    }
  }
  return result;
}

const KEY_SUBJECT_ALIASES: Record<string, string[]> = {
  'pendidikan agama dan budi pekerti': [
    'pendidikan agama dan budi pekerti',
    'pendidikan agama',
    'pai',
    'paibp',
    'agama',
  ],
  'pendidikan pancasila': [
    'pendidikan pancasila',
    'ppkn',
    'pkn',
    'pancasila',
  ],
  'bahasa indonesia': [
    'bahasa indonesia',
    'b. indonesia',
    'b indonesia',
    'bindo',
  ],
  matematika: ['matematika', 'mtk'],
  'ilmu pengetahuan alam': [
    'ilmu pengetahuan alam',
    'ipa terpadu',
    'ipa',
  ],
  'ilmu pengetahuan sosial': [
    'ilmu pengetahuan sosial',
    'ips terpadu',
    'ips',
  ],
  'bahasa inggris': [
    'bahasa inggris',
    'b. inggris',
    'b inggris',
    'bing',
  ],
  'pendidikan jasmani, olah raga dan kesehatan': [
    'pendidikan jasmani, olah raga dan kesehatan',
    'pendidikan jasmani, olahraga dan kesehatan',
    'pjok',
    'penjaskes',
    'penjasorkes',
    'olahraga',
  ],
  informatika: ['informatika', 'tik'],
  'seni budaya / prakarya': [
    'seni budaya / prakarya',
    'seni budaya dan prakarya',
    'seni budaya',
    'prakarya',
    'sbk',
    'sbp',
  ],
  'bahasa jawa': [
    'bahasa jawa',
    'b. jawa',
    'b jawa',
    'basa jawa',
    'muatan lokal bahasa jawa',
  ],
};

export function createDefaultKeySubjects(): StsKeySubjectConfig[] {
  return STS_KEY_SUBJECT_NAMES.map((label, idx) => ({
    order: idx + 1,
    label,
    sourceSubject: '',
    enabled: true,
  }));
}

export function normalizeKeySubjects(
  raw?: Array<Partial<StsKeySubjectConfig>> | null
): StsKeySubjectConfig[] {
  const defaults = createDefaultKeySubjects();
  if (!Array.isArray(raw) || raw.length === 0) return defaults;

  const cleaned: StsKeySubjectConfig[] = [];
  raw.forEach((item, idx) => {
    const fallback = defaults[idx];
    const label = String(item?.label ?? fallback?.label ?? '')
      .trim()
      .slice(0, 120);
    if (!label) return;
    cleaned.push({
      order: cleaned.length + 1,
      label,
      sourceSubject: String(item?.sourceSubject ?? '').trim().slice(0, 120),
      enabled: item?.enabled !== undefined ? Boolean(item.enabled) : true,
    });
  });

  return cleaned.length > 0 ? cleaned : defaults;
}

export function getCandidateSubjectsForKey(
  item: StsKeySubjectConfig,
  availableSubjects: string[]
): string[] {
  const candidates: string[] = [];
  const pushUnique = (val: string | undefined) => {
    const t = String(val ?? '').trim();
    if (t && !candidates.includes(t)) candidates.push(t);
  };

  if (item.sourceSubject) {
    pushUnique(item.sourceSubject);
  }
  pushUnique(item.label);

  const lowerLabel = item.label.trim().toLowerCase();
  const aliases = KEY_SUBJECT_ALIASES[lowerLabel] || [lowerLabel];

  for (const subj of availableSubjects) {
    const sl = subj.trim().toLowerCase();
    if (sl === lowerLabel || aliases.includes(sl)) {
      pushUnique(subj);
    }
  }
  for (const alias of aliases) {
    const matched = availableSubjects.find((s) => s.trim().toLowerCase() === alias);
    if (matched) pushUnique(matched);
  }

  return candidates;
}

export function resolveAutoSourceSubjectLabel(
  item: StsKeySubjectConfig,
  availableSubjects: string[]
): string {
  const lowerLabel = item.label.trim().toLowerCase();
  const exact = availableSubjects.find((s) => s.trim().toLowerCase() === lowerLabel);
  if (exact) return exact;
  const aliases = KEY_SUBJECT_ALIASES[lowerLabel] || [];
  for (const alias of aliases) {
    const matched = availableSubjects.find((s) => s.trim().toLowerCase() === alias);
    if (matched) return matched;
  }
  return item.label;
}

export function createDefaultKopLines(): StsKopLines {
  return {
    line1: {
      text: 'PEMERINTAH DAERAH KABUPATEN TULUNGAGUNG',
      fontWeight: 'bold',
      fontStyle: 'normal',
      fontSize: 13,
      spacingAfter: 0.5,
    },
    line2: {
      text: 'DINAS PENDIDIKAN',
      fontWeight: 'bold',
      fontStyle: 'normal',
      fontSize: 14,
      spacingAfter: 0.5,
    },
    line3: {
      text: 'SMP NEGERI 4 TULUNGAGUNG',
      fontWeight: 'bold',
      fontStyle: 'normal',
      fontSize: 18,
      spacingAfter: 0.5,
    },
    line4: {
      text: 'NPSN: 205155498',
      secondaryText: 'NSS: 201051601080',
      fontWeight: 'normal',
      fontStyle: 'normal',
      fontSize: 11,
      spacingAfter: 0.5,
    },
    line5: {
      text: 'JL. KH ABDUL FATAH IV/1 TLP. (0355)322519',
      fontWeight: 'normal',
      fontStyle: 'normal',
      fontSize: 11,
      spacingAfter: 0.5,
    },
    line6: {
      text: 'T U L U N G A G U N G',
      fontWeight: 'bold',
      fontStyle: 'normal',
      fontSize: 12,
      spacingAfter: 1.8,
    },
    line7: {
      text: 'LAPORAN PENILAIAN TENGAH SEMESTER GANJIL',
      fontWeight: 'bold',
      fontStyle: 'normal',
      fontSize: 13,
      spacingAfter: 0.6,
    },
    line8: {
      text: 'TAHUN PELAJARAN 2026 / 2027',
      fontWeight: 'bold',
      fontStyle: 'normal',
      fontSize: 12,
      spacingAfter: 2.6,
    },
  };
}

export function normalizeKopLine(
  input: Partial<KopLineConfig> | undefined,
  fallback: KopLineConfig,
  hasSecondary = false
): KopLineConfig {
  const rawSize = Number(input?.fontSize);
  const fontSize =
    Number.isFinite(rawSize) && rawSize > 0
      ? Math.max(8, Math.min(36, Math.round(rawSize)))
      : fallback.fontSize;
  const fontWeight: KopFontWeight = input?.fontWeight === 'normal' ? 'normal' : input?.fontWeight === 'bold' ? 'bold' : fallback.fontWeight;
  const fontStyle: KopFontStyle = input?.fontStyle === 'italic' ? 'italic' : input?.fontStyle === 'normal' ? 'normal' : fallback.fontStyle;
  const text =
    input?.text !== undefined ? String(input.text).slice(0, 200) : fallback.text;
  const rawSpacing = Number(input?.spacingAfter);
  const fallbackSpacing = fallback.spacingAfter ?? 0.5;
  const hasSpacingInput =
    input?.spacingAfter !== undefined &&
    input?.spacingAfter !== null &&
    String(input.spacingAfter).trim() !== '' &&
    Number.isFinite(rawSpacing);
  const spacingAfter = hasSpacingInput
    ? Math.max(0, Math.min(25, Math.round(rawSpacing * 10) / 10))
    : fallbackSpacing;

  const result: KopLineConfig = {
    text,
    fontWeight,
    fontStyle,
    fontSize,
    spacingAfter,
  };
  if (hasSecondary) {
    result.secondaryText =
      input?.secondaryText !== undefined
        ? String(input.secondaryText).slice(0, 200)
        : fallback.secondaryText || '';
  }
  return result;
}

export function resolveKopLines(
  partial?: Partial<StsKopLines> | null
): StsKopLines {
  const defaults = createDefaultKopLines();
  if (!partial) return defaults;
  return {
    line1: normalizeKopLine(partial.line1, defaults.line1),
    line2: normalizeKopLine(partial.line2, defaults.line2),
    line3: normalizeKopLine(partial.line3, defaults.line3),
    line4: normalizeKopLine(partial.line4, defaults.line4, true),
    line5: normalizeKopLine(partial.line5, defaults.line5),
    line6: normalizeKopLine(partial.line6, defaults.line6),
    line7: normalizeKopLine(partial.line7, defaults.line7),
    line8: normalizeKopLine(partial.line8, defaults.line8),
  };
}

export function createDefaultPrintPageSettings(): StsPrintPageSettings {
  return {
    marginTop: 9,
    marginBottom: 9,
    marginLeft: 14,
    marginRight: 14,
    kopToTitleGap: 3.5,
    identityFontSize: 9,
    tableFontSize: 9,
    identityLeftWidth: 52,
    identityRowGap: 1.2,
    identityToTableGap: 4,
    tableToAbsenceGap: 4,
    signatureTopGap: 4.5,
    signatureSpace: 10,
    principalTopGap: 4.8,
  };
}

function clampPrintMetric(
  value: unknown,
  fallback: number,
  min: number,
  max: number
): number {
  const num = Number(value);
  if (!Number.isFinite(num)) return fallback;
  const clamped = Math.max(min, Math.min(max, num));
  return Math.round(clamped * 10) / 10;
}

export function normalizePrintPageSettings(
  raw?: Partial<StsPrintPageSettings> | null
): StsPrintPageSettings {
  const d = createDefaultPrintPageSettings();
  if (!raw) return d;
  return {
    marginTop: clampPrintMetric(raw.marginTop, d.marginTop, 2, 40),
    marginBottom: clampPrintMetric(raw.marginBottom, d.marginBottom, 2, 40),
    marginLeft: clampPrintMetric(raw.marginLeft, d.marginLeft, 2, 40),
    marginRight: clampPrintMetric(raw.marginRight, d.marginRight, 2, 40),
    kopToTitleGap: clampPrintMetric(raw.kopToTitleGap, d.kopToTitleGap, 0, 30),
    identityFontSize: clampPrintMetric(raw.identityFontSize, d.identityFontSize, 6, 16),
    tableFontSize: clampPrintMetric(raw.tableFontSize, d.tableFontSize, 6, 16),
    identityLeftWidth: clampPrintMetric(raw.identityLeftWidth, d.identityLeftWidth, 35, 70),
    identityRowGap: clampPrintMetric(raw.identityRowGap, d.identityRowGap, 0, 10),
    identityToTableGap: clampPrintMetric(raw.identityToTableGap, d.identityToTableGap, 0, 25),
    tableToAbsenceGap: clampPrintMetric(raw.tableToAbsenceGap, d.tableToAbsenceGap, 0, 25),
    signatureTopGap: clampPrintMetric(raw.signatureTopGap, d.signatureTopGap, 0, 30),
    signatureSpace: clampPrintMetric(raw.signatureSpace, d.signatureSpace, 3, 35),
    principalTopGap: clampPrintMetric(raw.principalTopGap, d.principalTopGap, 0, 30),
  };
}

export function withNormalizedSettings(
  raw: Partial<StsReportSettings> | undefined,
  today: string
): StsReportSettings {
  const kopLines = resolveKopLines(raw?.kopLines);
  return {
    schoolName: String(raw?.schoolName || kopLines.line3.text || 'SMP NEGERI 4 TULUNGAGUNG').trim(),
    schoolAddress: String(raw?.schoolAddress || kopLines.line5.text || '').trim(),
    city: String(raw?.city || 'Tulungagung').trim(),
    reportDate: String(raw?.reportDate || today).trim(),
    principalName: String(raw?.principalName || 'Drs. Hendra Wijaya, M.Pd.').trim(),
    principalNip: String(raw?.principalNip || '197108141998021003').trim(),
    logoLeft: typeof raw?.logoLeft === 'string' ? raw.logoLeft : '',
    logoRight: typeof raw?.logoRight === 'string' ? raw.logoRight : '',
    kopLines,
    keySubjects: normalizeKeySubjects(raw?.keySubjects),
    semesterSubjectOrder: normalizeSemesterSubjectOrder(raw?.semesterSubjectOrder),
    semesterPakClassIds: normalizeSemesterPakClassIds(raw?.semesterPakClassIds),
    showKkm: raw?.showKkm !== undefined ? Boolean(raw.showKkm) : true,
    showDescription: raw?.showDescription !== undefined ? Boolean(raw.showDescription) : true,
    printPage: normalizePrintPageSettings(raw?.printPage),
  };
}
