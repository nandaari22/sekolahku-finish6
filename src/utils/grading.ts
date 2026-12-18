import type { GradeRecord, KatrolConfig } from '../types.ts';

export function calcAverage(values: (number | null | undefined)[]): number | null {
  const valid = values.filter(
    (v): v is number => typeof v === 'number' && !Number.isNaN(v)
  );
  if (valid.length === 0) return null;
  const sum = valid.reduce((acc, v) => acc + v, 0);
  return sum / valid.length;
}

export function getMinMax(values: (number | null | undefined)[]): {
  min: number | null;
  max: number | null;
} {
  const valid = values.filter(
    (v): v is number => typeof v === 'number' && !Number.isNaN(v)
  );
  if (valid.length === 0) return { min: null, max: null };
  return {
    min: Math.min(...valid),
    max: Math.max(...valid),
  };
}

/**
 * Menghitung nilai katrol linear berdasarkan pedoman Min & Max.
 * - scaleBase === 'class': Memetakan rentang nilai asli kelas [rawMin, rawMax] ke [targetMin, targetMax].
 * - scaleBase === 'hundred': Memetakan skala [0, 100] ke [targetMin, targetMax].
 */
export function calculateKatrolScore(
  rawScore: number | null,
  rawMin: number | null,
  rawMax: number | null,
  targetMin: number,
  targetMax: number,
  scaleBase: 'class' | 'hundred'
): number | null {
  if (typeof rawScore !== 'number' || Number.isNaN(rawScore)) return null;

  const low = Math.min(targetMin, targetMax);
  const high = Math.max(targetMin, targetMax);

  if (scaleBase === 'hundred') {
    const ratio = Math.max(0, Math.min(1, rawScore / 100));
    return Math.round(low + ratio * (high - low));
  }

  // scaleBase === 'class'
  if (rawMin === null || rawMax === null) return Math.round(rawScore);
  if (rawMax === rawMin) {
    // Semua siswa bernilai sama: jaga agar minimal mencapai targetMin dan tidak melebihi targetMax
    return Math.round(Math.max(low, Math.min(high, rawScore)));
  }

  const ratio = (rawScore - rawMin) / (rawMax - rawMin);
  const clampedRatio = Math.max(0, Math.min(1, ratio));
  return Math.round(low + clampedRatio * (high - low));
}

/**
 * Menghitung Nilai Akhir hanya dari kolom yang memiliki nilai (tidak kosong).
 * Kolom yang dihitung: Tugas 1–7, PH 1–6, STS Katrol, SAS Katrol, dan Sikap Karakter K1–K3.
 * Kolom kosong (null/undefined) diabaikan dan tidak ikut menjadi pembagi.
 */
export function calculateFinalScore(
  grade: GradeRecord,
  stsKatrol: number | null,
  sasKatrol: number | null
): number | null {
  const filledScores: number[] = [];

  for (const val of grade.tugas || []) {
    if (typeof val === 'number' && !Number.isNaN(val)) {
      filledScores.push(val);
    }
  }
  for (const val of grade.ph || []) {
    if (typeof val === 'number' && !Number.isNaN(val)) {
      filledScores.push(val);
    }
  }
  if (typeof stsKatrol === 'number' && !Number.isNaN(stsKatrol)) {
    filledScores.push(stsKatrol);
  }
  if (typeof sasKatrol === 'number' && !Number.isNaN(sasKatrol)) {
    filledScores.push(sasKatrol);
  }
  for (const val of grade.karakter || []) {
    if (typeof val === 'number' && !Number.isNaN(val)) {
      filledScores.push(val);
    }
  }

  if (filledScores.length === 0) return null;
  const total = filledScores.reduce((acc, v) => acc + v, 0);
  return Math.round(total / filledScores.length);
}

export function formatScore(val: number | null, decimals = 0): string {
  if (val === null || Number.isNaN(val)) return '—';
  return decimals > 0 ? val.toFixed(decimals) : String(Math.round(val));
}

export function getDefaultKatrolConfig(classId: string, subject: string): KatrolConfig {
  return {
    id: `${classId}__${subject}`,
    classId,
    subject,
    stsMin: 75,
    stsMax: 95,
    sasMin: 75,
    sasMax: 96,
    scaleBase: 'class',
  };
}
