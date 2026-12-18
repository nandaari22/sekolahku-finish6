import { jsPDF } from 'jspdf';
import autoTable from 'jspdf-autotable';
import type {
  KopLineConfig,
  Student,
  StsKopLines,
  StsReportSettings,
  StsSemester,
} from '../types.ts';
import { normalizePrintPageSettings } from './kopDefaults.ts';

export interface PdfStudentReportData {
  student: Student;
  subjectRows: Array<{
    subject: string;
    tp1: number | null;
    tp2: number | null;
    tp3: number | null;
    kkm: number;
    score: number | null;
    competencyNote: string;
  }>;
  sakitCount: number;
  izinCount: number;
  alphaCount: number;
  homeroomNote: string;
}

export interface GenerateRaportPdfParams {
  paperSize: 'A4' | 'F4';
  className: string;
  gradeLevel: string;
  academicYear: string;
  semester: StsSemester;
  homeroomTeacherName: string;
  homeroomTeacherNip: string;
  settings: StsReportSettings;
  kopLines: StsKopLines;
  formattedReportDate: string;
  reports: PdfStudentReportData[];
}

function getJsPdfFontStyle(cfg: KopLineConfig): 'normal' | 'bold' | 'italic' | 'bolditalic' {
  if (cfg.fontWeight === 'bold' && cfg.fontStyle === 'italic') return 'bolditalic';
  if (cfg.fontWeight === 'bold') return 'bold';
  if (cfg.fontStyle === 'italic') return 'italic';
  return 'normal';
}

function pxToPt(px: number): number {
  return Math.max(6, Math.round(px * 0.75 * 100) / 100);
}

async function resolvePdfImageData(src: string | undefined): Promise<string | undefined> {
  const trimmed = String(src || '').trim();
  if (!trimmed) return undefined;
  if (trimmed.startsWith('data:image/')) return trimmed;
  try {
    const res = await fetch(trimmed);
    if (!res.ok) return undefined;
    const blob = await res.blob();
    return await new Promise<string>((resolve) => {
      const reader = new FileReader();
      reader.onload = () => resolve(typeof reader.result === 'string' ? reader.result : '');
      reader.onerror = () => resolve('');
      reader.readAsDataURL(blob);
    });
  } catch {
    return undefined;
  }
}

function drawLogoFitted(
  doc: jsPDF,
  dataUrl: string | undefined,
  boxX: number,
  boxY: number,
  boxW: number,
  boxH: number
) {
  if (!dataUrl) return;
  try {
    const props = doc.getImageProperties(dataUrl);
    const ratio = Math.min(boxW / (props.width || 1), boxH / (props.height || 1));
    const drawW = (props.width || boxW) * ratio;
    const drawH = (props.height || boxH) * ratio;
    const offsetX = boxX + (boxW - drawW) / 2;
    const offsetY = boxY + (boxH - drawH) / 2;
    const format = dataUrl.startsWith('data:image/jpeg') || dataUrl.startsWith('data:image/jpg')
      ? 'JPEG'
      : 'PNG';
    doc.addImage(dataUrl, format, offsetX, offsetY, drawW, drawH);
  } catch {
    // Ignore invalid image data gracefully
  }
}

export async function generateRaportStsPdf(params: GenerateRaportPdfParams): Promise<void> {
  const {
    paperSize,
    className,
    gradeLevel,
    academicYear,
    semester,
    homeroomTeacherName,
    homeroomTeacherNip,
    settings,
    kopLines,
    formattedReportDate,
    reports,
  } = params;

  if (reports.length === 0) return;

  const [resolvedLogoLeft, resolvedLogoRight] = await Promise.all([
    resolvePdfImageData(settings.logoLeft),
    resolvePdfImageData(settings.logoRight),
  ]);

  const printPage = normalizePrintPageSettings(settings.printPage);
  const pageW = paperSize === 'F4' ? 215 : 210;
  const pageH = paperSize === 'F4' ? 330 : 297;
  const marginTop = printPage.marginTop;
  const marginBottom = printPage.marginBottom;
  const marginLeft = printPage.marginLeft;
  const marginRight = printPage.marginRight;
  const contentW = Math.max(80, pageW - marginLeft - marginRight);

  const doc = new jsPDF({
    orientation: 'portrait',
    unit: 'mm',
    format: [pageW, pageH],
  });

  type FitTier = {
    bodyPt: number;
    tableFontPt: number;
    cellPadY: number;
    idFontPt: number;
    gapAfterKop: number;
    gapAfterId: number;
    gapBeforeBC: number;
    gapBeforeSig: number;
    sigSpaceMm: number;
    ksGapMm: number;
  };

  const baseBodyPt = printPage.tableFontSize;
  const baseIdPt = printPage.identityFontSize;
  const baseSigSpaceMm = 4.0 + printPage.signatureSpace;
  const baseKsGapMm = 4.2 + printPage.principalTopGap;

  const fitTiers: FitTier[] = [
    {
      bodyPt: baseBodyPt,
      tableFontPt: baseBodyPt,
      cellPadY: 1.15,
      idFontPt: baseIdPt,
      gapAfterKop: 3.2,
      gapAfterId: printPage.identityToTableGap + 2.2,
      gapBeforeBC: printPage.tableToAbsenceGap + 2.2,
      gapBeforeSig: printPage.signatureTopGap + 2.5,
      sigSpaceMm: baseSigSpaceMm,
      ksGapMm: baseKsGapMm,
    },
    {
      bodyPt: Math.max(6, baseBodyPt - 0.5),
      tableFontPt: Math.max(6, baseBodyPt - 0.5),
      cellPadY: 0.9,
      idFontPt: Math.max(6, baseIdPt - 0.5),
      gapAfterKop: 2.6,
      gapAfterId: Math.max(2.5, printPage.identityToTableGap + 1.0),
      gapBeforeBC: Math.max(2.5, printPage.tableToAbsenceGap + 1.0),
      gapBeforeSig: Math.max(3, printPage.signatureTopGap + 1.0),
      sigSpaceMm: Math.max(8, baseSigSpaceMm - 2.0),
      ksGapMm: Math.max(5.5, baseKsGapMm - 1.5),
    },
    {
      bodyPt: Math.max(6, baseBodyPt - 1.0),
      tableFontPt: Math.max(6, baseBodyPt - 1.25),
      cellPadY: 0.7,
      idFontPt: Math.max(6, baseIdPt - 0.75),
      gapAfterKop: 2.2,
      gapAfterId: Math.max(2.2, printPage.identityToTableGap + 0.4),
      gapBeforeBC: Math.max(2.2, printPage.tableToAbsenceGap + 0.4),
      gapBeforeSig: Math.max(2.5, printPage.signatureTopGap),
      sigSpaceMm: Math.max(7, baseSigSpaceMm - 3.5),
      ksGapMm: Math.max(4.8, baseKsGapMm - 2.2),
    },
  ];

  const renderStudentToDoc = (targetDoc: jsPDF, item: PdfStudentReportData, tier: FitTier): boolean => {
    let y = marginTop;

    // 1. KOP SURAT (Logo Kiri, Baris 1-6 Tengah, Logo Kanan)
    const logoBoxSize = 18.5;
    const textColLeft = marginLeft + logoBoxSize + 3.5;
    const textColRight = pageW - marginRight - logoBoxSize - 3.5;
    const textColW = textColRight - textColLeft;
    const centerX = marginLeft + contentW / 2;

    const kopStartY = y;
    let kopTextY = y + 3.0;

    const drawCenteredKopLine = (cfg: KopLineConfig, isLast = false) => {
      const rawText = (cfg.text || '').trim();
      if (!rawText) return;
      const pt = pxToPt(cfg.fontSize);
      targetDoc.setFont('helvetica', getJsPdfFontStyle(cfg));
      targetDoc.setFontSize(pt);
      targetDoc.setTextColor(0, 0, 0);
      const lines = targetDoc.splitTextToSize(rawText, textColW) as string[];
      const lineHeightMm = pt * 0.3528 * 1.2;
      lines.forEach((line, lIdx) => {
        targetDoc.text(line, centerX, kopTextY, { align: 'center' });
        if (lIdx < lines.length - 1) {
          kopTextY += lineHeightMm;
        }
      });
      const gapMm = cfg.spacingAfter ?? (isLast ? 1.8 : 0.5);
      kopTextY += isLast ? gapMm : lineHeightMm + gapMm;
    };

    drawCenteredKopLine(kopLines.line1);
    drawCenteredKopLine(kopLines.line2);
    drawCenteredKopLine(kopLines.line3);

    if (kopLines.line4.text || kopLines.line4.secondaryText) {
      const pt4 = pxToPt(kopLines.line4.fontSize);
      targetDoc.setFont('helvetica', getJsPdfFontStyle(kopLines.line4));
      targetDoc.setFontSize(pt4);
      targetDoc.setTextColor(0, 0, 0);
      const splitSpan = Math.min(textColW, 108);
      const leftEdge = centerX - splitSpan / 2;
      const rightEdge = centerX + splitSpan / 2;
      if (kopLines.line4.text) {
        targetDoc.text(kopLines.line4.text, leftEdge, kopTextY, { align: 'left' });
      }
      if (kopLines.line4.secondaryText) {
        targetDoc.text(kopLines.line4.secondaryText, rightEdge, kopTextY, { align: 'right' });
      }
      kopTextY += pt4 * 0.3528 * 1.2 + (kopLines.line4.spacingAfter ?? 0.5);
    }

    drawCenteredKopLine(kopLines.line5);
    drawCenteredKopLine(kopLines.line6, true);

    const kopContentBottom = Math.max(kopTextY, kopStartY + logoBoxSize + 1.2);
    const logoY = kopStartY + Math.max(0, (kopContentBottom - kopStartY - logoBoxSize) / 2);

    drawLogoFitted(targetDoc, resolvedLogoLeft, marginLeft, logoY, logoBoxSize, logoBoxSize);
    drawLogoFitted(
      targetDoc,
      resolvedLogoRight,
      pageW - marginRight - logoBoxSize,
      logoY,
      logoBoxSize,
      logoBoxSize
    );

    // Double divider under kop
    y = kopContentBottom + 0.4;
    targetDoc.setDrawColor(0, 0, 0);
    targetDoc.setLineWidth(0.75);
    targetDoc.line(marginLeft, y, pageW - marginRight, y);
    targetDoc.setLineWidth(0.25);
    targetDoc.line(marginLeft, y + 0.85, pageW - marginRight, y + 0.85);
    y += 1.3 + printPage.kopToTitleGap;

    // 2. BAWAH KOP (Baris 7 & Baris 8)
    const drawSubKop = (cfg: KopLineConfig, isLast = false) => {
      const rawText = (cfg.text || '').trim();
      if (!rawText) return;
      const pt = pxToPt(cfg.fontSize);
      targetDoc.setFont('helvetica', getJsPdfFontStyle(cfg));
      targetDoc.setFontSize(pt);
      targetDoc.setTextColor(0, 0, 0);
      const lines = targetDoc.splitTextToSize(rawText, contentW) as string[];
      const lineHeightMm = pt * 0.3528 * 1.2;
      lines.forEach((line, lIdx) => {
        targetDoc.text(line, centerX, y, { align: 'center' });
        if (lIdx < lines.length - 1) {
          y += lineHeightMm;
        }
      });
      if (isLast) {
        const line8Gap = cfg.spacingAfter ?? 2.6;
        const tierAdjust = tier.gapAfterKop - 3.2;
        y += Math.max(1.2, line8Gap + 0.6 + tierAdjust);
      } else {
        y += lineHeightMm + (cfg.spacingAfter ?? 0.6);
      }
    };
    drawSubKop(kopLines.line7);
    drawSubKop(kopLines.line8, true);

    // 3. IDENTITAS SISWA (2 kolom rapi dengan tanda titik dua sejajar, 9pt)
    const nisValue = item.student.nisn ? `${item.student.nis} / ${item.student.nisn}` : item.student.nis;
    const identityRows: Array<{
      leftLabel: string;
      leftVal: string;
      leftBold: boolean;
      rightLabel: string;
      rightVal: string;
      rightBold: boolean;
    }> = [
      {
        leftLabel: 'Nama Peserta Didik',
        leftVal: item.student.name || '—',
        leftBold: true,
        rightLabel: 'Kelas',
        rightVal: `${className || '—'} (${gradeLevel || '—'})`,
        rightBold: false,
      },
      {
        leftLabel: 'NIS / NISN',
        leftVal: nisValue || '—',
        leftBold: false,
        rightLabel: 'Semester',
        rightVal: semester || '—',
        rightBold: false,
      },
      {
        leftLabel: 'Wali Kelas',
        leftVal: homeroomTeacherName || '—',
        leftBold: true,
        rightLabel: 'Tahun Pelajaran',
        rightVal: academicYear || '—',
        rightBold: false,
      },
    ];

    const idColGapMm = 2;
    const usableIdW = Math.max(60, contentW - 6.4 - idColGapMm);
    const leftIdColW = usableIdW * (printPage.identityLeftWidth / 100);

    const col1LabelX = marginLeft + 3.2;
    const col1ColonX = col1LabelX + 30.3;
    const col1ValX = col1ColonX + 2.5;
    const col1ValMaxW = Math.max(15, leftIdColW - 32.8);

    const col2LabelX = col1LabelX + leftIdColW + idColGapMm;
    const col2ColonX = col2LabelX + 25.5;
    const col2ValX = col2ColonX + 2.5;
    const col2ValMaxW = Math.max(15, pageW - marginRight - 3.2 - col2ValX);

    targetDoc.setFontSize(tier.idFontPt);
    const idLineHeight = Math.max(3.4, tier.idFontPt * 0.43);
    const idRowGapMm = printPage.identityRowGap;
    const preparedIdRows = identityRows.map((row) => {
      targetDoc.setFont('helvetica', row.leftBold ? 'bold' : 'normal');
      const leftLines = targetDoc.splitTextToSize(row.leftVal, col1ValMaxW) as string[];
      targetDoc.setFont('helvetica', row.rightBold ? 'bold' : 'normal');
      const rightLines = targetDoc.splitTextToSize(row.rightVal, col2ValMaxW) as string[];
      const lineCount = Math.max(1, leftLines.length, rightLines.length);
      return {
        ...row,
        leftLines,
        rightLines,
        rowHeight: lineCount * idLineHeight + idRowGapMm,
      };
    });

    const idTopPad = Math.max(3.8, tier.idFontPt * 0.5);
    const idBottomPad = 2.0;
    const totalIdContentH = preparedIdRows.reduce((acc, r) => acc + r.rowHeight, 0);
    const boxH = idTopPad + totalIdContentH - idRowGapMm + idBottomPad;

    targetDoc.setFillColor(255, 255, 255);
    targetDoc.setDrawColor(0, 0, 0);
    targetDoc.setLineWidth(0.25);
    targetDoc.roundedRect(marginLeft, y, contentW, boxH, 1.5, 1.5, 'FD');

    let curIdY = y + idTopPad;
    targetDoc.setTextColor(0, 0, 0);
    preparedIdRows.forEach((row) => {
      targetDoc.setFont('helvetica', 'normal');
      targetDoc.text(row.leftLabel, col1LabelX, curIdY);
      targetDoc.text(':', col1ColonX, curIdY);
      targetDoc.text(row.rightLabel, col2LabelX, curIdY);
      targetDoc.text(':', col2ColonX, curIdY);

      targetDoc.setFont('helvetica', row.leftBold ? 'bold' : 'normal');
      row.leftLines.forEach((line, lIdx) => {
        targetDoc.text(line, col1ValX, curIdY + lIdx * idLineHeight);
      });

      targetDoc.setFont('helvetica', row.rightBold ? 'bold' : 'normal');
      row.rightLines.forEach((line, lIdx) => {
        targetDoc.text(line, col2ValX, curIdY + lIdx * idLineHeight);
      });

      curIdY += row.rowHeight;
    });

    y += boxH + tier.gapAfterId;

    // 4. A. CAPAIAN NILAI SUMATIF TENGAH SEMESTER (STS)
    targetDoc.setFont('helvetica', 'bold');
    targetDoc.setFontSize(tier.bodyPt);
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.text('A. CAPAIAN NILAI SUMATIF TENGAH SEMESTER (STS)', marginLeft, y);
    y += 2.2;

    const showKkm = settings.showKkm !== false;
    const showDescription = settings.showDescription !== false;

    const headRow: string[] = ['No', 'Mata Pelajaran'];
    if (showKkm) headRow.push('KKM');
    headRow.push('TP1', 'TP2', 'TP3', 'STS');
    if (showDescription) headRow.push('Deskripsi Capaian Kompetensi');

    const noColW = 8;
    const kkmColW = showKkm ? 11.5 : 0;
    const scoreColsW = 10 + 10 + 10 + 10.5; // TP1, TP2, TP3, STS
    const mapelColW = showDescription ? 46 : contentW - (noColW + kkmColW + scoreColsW);
    const descColW = Math.max(40, contentW - (noColW + mapelColW + kkmColW + scoreColsW));

    const columnStyles: Record<number, { halign?: 'left' | 'center' | 'right'; cellWidth?: number; fontStyle?: 'normal' | 'bold' | 'italic' }> = {
      0: { halign: 'center', cellWidth: noColW, fontStyle: 'normal' },
      1: {
        halign: 'left',
        fontStyle: 'normal',
        cellWidth: mapelColW,
      },
    };
    let colIdx = 2;
    if (showKkm) {
      columnStyles[colIdx] = { halign: 'center', cellWidth: kkmColW, fontStyle: 'normal' };
      colIdx += 1;
    }
    columnStyles[colIdx] = { halign: 'center', cellWidth: 10, fontStyle: 'normal' };
    columnStyles[colIdx + 1] = { halign: 'center', cellWidth: 10, fontStyle: 'normal' };
    columnStyles[colIdx + 2] = { halign: 'center', cellWidth: 10, fontStyle: 'normal' };
    columnStyles[colIdx + 3] = { halign: 'center', cellWidth: 10.5, fontStyle: 'normal' };
    colIdx += 4;
    if (showDescription) {
      columnStyles[colIdx] = {
        halign: 'left',
        cellWidth: descColW,
        fontStyle: 'normal',
      };
    }

    const startPageCount = targetDoc.getNumberOfPages();
    autoTable(targetDoc, {
      startY: y,
      margin: { left: marginLeft, right: marginRight, bottom: marginBottom },
      tableWidth: contentW,
      rowPageBreak: 'avoid',
      theme: 'grid',
      styles: {
        font: 'helvetica',
        fontStyle: 'normal',
        fontSize: tier.tableFontPt,
        cellPadding: { top: tier.cellPadY, right: 1.3, bottom: tier.cellPadY, left: 1.3 },
        textColor: [0, 0, 0],
        lineColor: [0, 0, 0],
        lineWidth: 0.25,
        valign: 'middle',
        overflow: 'linebreak',
      },
      headStyles: {
        fillColor: [243, 244, 246],
        textColor: [0, 0, 0],
        fontStyle: 'bold',
        halign: 'center',
        valign: 'middle',
        lineColor: [0, 0, 0],
        lineWidth: 0.25,
      },
      columnStyles,
      head: [headRow],
      body: item.subjectRows.map((r, rIdx) => {
        const row: string[] = [String(rIdx + 1), r.subject];
        if (showKkm) row.push(String(r.kkm ?? 75));
        row.push(
          r.tp1 !== null ? String(r.tp1) : '—',
          r.tp2 !== null ? String(r.tp2) : '—',
          r.tp3 !== null ? String(r.tp3) : '—',
          r.score !== null ? String(r.score) : '—'
        );
        if (showDescription) {
          row.push(r.competencyNote?.trim() ? r.competencyNote.trim() : '—');
        }
        return row;
      }),
    });

    if (targetDoc.getNumberOfPages() > startPageCount) {
      return false;
    }

    const tableEndY =
      (targetDoc as unknown as { lastAutoTable?: { finalY: number } }).lastAutoTable?.finalY ?? y + 60;
    y = tableEndY + tier.gapBeforeBC;

    // 5. B. KETIDAKHADIRAN & C. CATATAN WALI KELAS
    const leftBlockW = Math.round(contentW * 0.43 * 10) / 10;
    const rightBlockX = marginLeft + leftBlockW + 4.5;
    const rightBlockW = contentW - leftBlockW - 4.5;

    targetDoc.setFont('helvetica', 'bold');
    targetDoc.setFontSize(tier.bodyPt);
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.text('B. KETIDAKHADIRAN', marginLeft, y);
    targetDoc.text('C. CATATAN WALI KELAS', rightBlockX, y);
    const sectionHeadingY = y + 2.2;

    autoTable(targetDoc, {
      startY: sectionHeadingY,
      margin: { left: marginLeft, right: pageW - marginLeft - leftBlockW, bottom: marginBottom },
      tableWidth: leftBlockW,
      rowPageBreak: 'avoid',
      theme: 'grid',
      styles: {
        font: 'helvetica',
        fontStyle: 'normal',
        fontSize: tier.bodyPt,
        cellPadding: { top: tier.cellPadY, right: 1.6, bottom: tier.cellPadY, left: 1.6 },
        textColor: [0, 0, 0],
        lineColor: [0, 0, 0],
        lineWidth: 0.25,
        valign: 'middle',
      },
      columnStyles: {
        0: { halign: 'left', cellWidth: leftBlockW - 20, fontStyle: 'normal' },
        1: { halign: 'right', cellWidth: 20, fontStyle: 'normal' },
      },
      body: [
        ['Sakit', `${item.sakitCount} hari`],
        ['Izin', `${item.izinCount} hari`],
        ['Tanpa Keterangan (Alpha)', `${item.alphaCount} hari`],
      ],
    });

    if (targetDoc.getNumberOfPages() > startPageCount) {
      return false;
    }

    const absEndY =
      (targetDoc as unknown as { lastAutoTable?: { finalY: number } }).lastAutoTable?.finalY ??
      sectionHeadingY + 19.5;

    targetDoc.setFont('helvetica', 'normal');
    targetDoc.setFontSize(tier.bodyPt);
    targetDoc.setTextColor(0, 0, 0);
    const noteText = item.homeroomNote || '—';
    const noteLines = targetDoc.splitTextToSize(noteText, rightBlockW - 6) as string[];
    const neededNoteH = noteLines.length * 4.0 + 4.8;
    const noteBoxH = Math.max(19.5, absEndY - sectionHeadingY, neededNoteH);

    targetDoc.setDrawColor(0, 0, 0);
    targetDoc.setLineWidth(0.25);
    targetDoc.rect(rightBlockX, sectionHeadingY, rightBlockW, noteBoxH);
    targetDoc.text(noteLines, rightBlockX + 3, sectionHeadingY + 4.6, {
      lineHeightFactor: 1.28,
    });

    y = Math.max(absEndY, sectionHeadingY + noteBoxH) + tier.gapBeforeSig;

    const totalSigHeight = tier.sigSpaceMm + 4.2 + tier.ksGapMm + tier.sigSpaceMm + 4.4;
    if (y + totalSigHeight > pageH - marginBottom) {
      return false;
    }

    // 6. TANDA TANGAN (Orang Tua Kiri & Wali Kelas Kanan, Kepala Sekolah Tengah Bawah)
    const leftSigX = marginLeft + contentW * 0.25;
    const rightSigX = marginLeft + contentW * 0.75;

    targetDoc.setFontSize(tier.bodyPt);
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.setFont('helvetica', 'normal');
    targetDoc.text('Mengetahui,', leftSigX, y, { align: 'center' });
    targetDoc.text(`${settings.city || 'Tulungagung'}, ${formattedReportDate}`, rightSigX, y, {
      align: 'center',
    });

    targetDoc.text('Orang Tua / Wali', leftSigX, y + 4.0, { align: 'center' });
    targetDoc.text('Wali Kelas', rightSigX, y + 4.0, { align: 'center' });

    const sigNameY = y + tier.sigSpaceMm;
    targetDoc.setFont('helvetica', 'normal');
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.text('( ........................................ )', leftSigX, sigNameY, {
      align: 'center',
    });

    targetDoc.setFont('helvetica', 'bold');
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.text(homeroomTeacherName, rightSigX, sigNameY, { align: 'center' });

    const wkWidth = targetDoc.getTextWidth(homeroomTeacherName);
    targetDoc.setDrawColor(0, 0, 0);
    targetDoc.setLineWidth(0.25);
    targetDoc.line(rightSigX - wkWidth / 2, sigNameY + 0.9, rightSigX + wkWidth / 2, sigNameY + 0.9);

    targetDoc.setFont('helvetica', 'normal');
    targetDoc.setFontSize(tier.bodyPt);
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.text(`NIP. ${homeroomTeacherNip || '—'}`, rightSigX, sigNameY + 4.2, {
      align: 'center',
    });

    // Kepala Sekolah centered at bottom
    const ksY = sigNameY + tier.ksGapMm;
    targetDoc.setFont('helvetica', 'normal');
    targetDoc.setFontSize(tier.bodyPt);
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.text('Mengetahui,', centerX, ksY, { align: 'center' });
    targetDoc.text('Kepala Sekolah', centerX, ksY + 4.0, { align: 'center' });

    const ksNameY = ksY + tier.sigSpaceMm;
    const principalName = settings.principalName || 'Kepala Sekolah';
    targetDoc.setFont('helvetica', 'bold');
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.text(principalName, centerX, ksNameY, { align: 'center' });
    const ksWidth = targetDoc.getTextWidth(principalName);
    targetDoc.setDrawColor(0, 0, 0);
    targetDoc.line(centerX - ksWidth / 2, ksNameY + 0.9, centerX + ksWidth / 2, ksNameY + 0.9);

    targetDoc.setFont('helvetica', 'normal');
    targetDoc.setFontSize(tier.bodyPt);
    targetDoc.setTextColor(0, 0, 0);
    targetDoc.text(`NIP. ${settings.principalNip || '—'}`, centerX, ksNameY + 4.2, {
      align: 'center',
    });

    return targetDoc.getNumberOfPages() === startPageCount;
  };

  reports.forEach((item, index) => {
    if (index > 0) {
      doc.addPage([pageW, pageH], 'portrait');
    }

    let chosenTier = fitTiers[fitTiers.length - 1];
    for (const candidate of fitTiers) {
      const probe = new jsPDF({
        orientation: 'portrait',
        unit: 'mm',
        format: [pageW, pageH],
      });
      if (renderStudentToDoc(probe, item, candidate)) {
        chosenTier = candidate;
        break;
      }
    }

    renderStudentToDoc(doc, item, chosenTier);
  });

  const safeFileSlug =
    reports.length === 1
      ? `Rapor_STS_${reports[0].student.name}_${paperSize}.pdf`
      : `Rapor_STS_Kelas_${className}_${paperSize}.pdf`;
  doc.save(safeFileSlug.replace(/[^a-zA-Z0-9._-]+/g, '_'));
}
