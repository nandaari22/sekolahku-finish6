import {
  AlignmentType,
  BorderStyle,
  Document,
  HeightRule,
  ImageRun,
  Packer,
  Paragraph,
  ShadingType,
  Table,
  TableCell,
  TableLayoutType,
  TableRow,
  TextRun,
  UnderlineType,
  VerticalAlign,
  WidthType,
  convertMillimetersToTwip,
} from 'docx';
import type { KopLineConfig } from '../types.ts';
import { normalizePrintPageSettings } from './kopDefaults.ts';
import type { GenerateRaportPdfParams } from './raportPdf.ts';

interface ResolvedWordImage {
  data: Uint8Array;
  type: 'png' | 'jpg';
  widthPx: number;
  heightPx: number;
}

function pxToPt(px: number): number {
  return Math.max(6, Math.round(px * 0.75 * 100) / 100);
}

function ptToHalfPt(pt: number): number {
  return Math.round(pt * 2);
}

async function resolveWordImageData(
  src: string | undefined,
  maxBoxPx = 72
): Promise<ResolvedWordImage | undefined> {
  const trimmed = String(src || '').trim();
  if (!trimmed) return undefined;

  try {
    let dataUrl = trimmed;
    if (!trimmed.startsWith('data:image/')) {
      const res = await fetch(trimmed);
      if (!res.ok) return undefined;
      const blob = await res.blob();
      dataUrl = await new Promise<string>((resolve) => {
        const reader = new FileReader();
        reader.onload = () => resolve(typeof reader.result === 'string' ? reader.result : '');
        reader.onerror = () => resolve('');
        reader.readAsDataURL(blob);
      });
      if (!dataUrl) return undefined;
    }

    const img = await new Promise<HTMLImageElement | null>((resolve) => {
      const el = new Image();
      el.crossOrigin = 'anonymous';
      el.onload = () => resolve(el);
      el.onerror = () => resolve(null);
      el.src = dataUrl;
    });

    if (!img || !img.naturalWidth || !img.naturalHeight) return undefined;

    const ratio = Math.min(maxBoxPx / img.naturalWidth, maxBoxPx / img.naturalHeight);
    const widthPx = Math.max(12, Math.round(img.naturalWidth * ratio));
    const heightPx = Math.max(12, Math.round(img.naturalHeight * ratio));

    // Convert any image (including SVG/WebP/PNG/JPEG) cleanly via canvas to PNG bytes
    const canvas = document.createElement('canvas');
    canvas.width = img.naturalWidth;
    canvas.height = img.naturalHeight;
    const ctx = canvas.getContext('2d');
    if (ctx) {
      ctx.drawImage(img, 0, 0);
      const pngBlob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob((b) => resolve(b), 'image/png')
      );
      if (pngBlob) {
        const buf = await pngBlob.arrayBuffer();
        return {
          data: new Uint8Array(buf),
          type: 'png',
          widthPx,
          heightPx,
        };
      }
    }

    const base64Part = dataUrl.split(',')[1] || '';
    const binary = atob(base64Part);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i += 1) {
      bytes[i] = binary.charCodeAt(i);
    }
    const isJpeg =
      dataUrl.startsWith('data:image/jpeg') || dataUrl.startsWith('data:image/jpg');
    return {
      data: bytes,
      type: isJpeg ? 'jpg' : 'png',
      widthPx,
      heightPx,
    };
  } catch {
    return undefined;
  }
}

const NO_BORDER = {
  style: BorderStyle.NONE,
  size: 0,
  color: 'FFFFFF',
} as const;

const NO_TABLE_BORDERS = {
  top: NO_BORDER,
  bottom: NO_BORDER,
  left: NO_BORDER,
  right: NO_BORDER,
  insideHorizontal: NO_BORDER,
  insideVertical: NO_BORDER,
} as const;

const NO_CELL_BORDERS = {
  top: NO_BORDER,
  bottom: NO_BORDER,
  left: NO_BORDER,
  right: NO_BORDER,
} as const;

const SOLID_BLACK_BORDER = {
  style: BorderStyle.SINGLE,
  size: 4,
  color: '000000',
} as const;

const GRID_BORDERS = {
  top: SOLID_BLACK_BORDER,
  bottom: SOLID_BLACK_BORDER,
  left: SOLID_BLACK_BORDER,
  right: SOLID_BLACK_BORDER,
  insideHorizontal: SOLID_BLACK_BORDER,
  insideVertical: SOLID_BLACK_BORDER,
} as const;

function buildKopParagraph(cfg: KopLineConfig, afterSpacing = 12): Paragraph {
  const pt = pxToPt(cfg.fontSize);
  return new Paragraph({
    alignment: AlignmentType.CENTER,
    spacing: { before: 0, after: afterSpacing, line: 276 },
    children: [
      new TextRun({
        text: (cfg.text || '').trim(),
        font: 'Arial',
        size: ptToHalfPt(pt),
        bold: cfg.fontWeight === 'bold',
        italics: cfg.fontStyle === 'italic',
        color: '000000',
      }),
    ],
  });
}

function buildGridCell(
  text: string,
  options: {
    widthMm?: number;
    align?: (typeof AlignmentType)[keyof typeof AlignmentType];
    bold?: boolean;
    fontSizePt?: number;
    shadingFill?: string;
    padding?: { top?: number; bottom?: number; left?: number; right?: number };
  } = {}
): TableCell {
  const {
    widthMm,
    align = AlignmentType.LEFT,
    bold = false,
    fontSizePt = 8,
    shadingFill,
    padding = { top: 55, bottom: 55, left: 75, right: 75 },
  } = options;

  return new TableCell({
    width: widthMm ? { size: convertMillimetersToTwip(widthMm), type: WidthType.DXA } : undefined,
    verticalAlign: VerticalAlign.CENTER,
    shading: shadingFill
      ? {
          fill: shadingFill,
          type: ShadingType.CLEAR,
          color: 'auto',
        }
      : undefined,
    margins: {
      top: padding.top ?? 55,
      bottom: padding.bottom ?? 55,
      left: padding.left ?? 75,
      right: padding.right ?? 75,
    },
    children: [
      new Paragraph({
        alignment: align,
        spacing: { before: 0, after: 0, line: 264 },
        children: [
          new TextRun({
            text,
            font: 'Arial',
            size: ptToHalfPt(fontSizePt),
            bold,
            color: '000000',
          }),
        ],
      }),
    ],
  });
}

export async function generateRaportStsWord(params: GenerateRaportPdfParams): Promise<void> {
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

  const [logoLeftImg, logoRightImg] = await Promise.all([
    resolveWordImageData(settings.logoLeft, 72),
    resolveWordImageData(settings.logoRight, 72),
  ]);

  const printPage = normalizePrintPageSettings(settings.printPage);
  const pageW = paperSize === 'F4' ? 215 : 210;
  const pageH = paperSize === 'F4' ? 330 : 297;
  const marginTop = printPage.marginTop;
  const marginBottom = printPage.marginBottom;
  const marginLeft = printPage.marginLeft;
  const marginRight = printPage.marginRight;
  const contentW = Math.max(80, pageW - marginLeft - marginRight);

  const logoColW = 18.5;
  const kopMidColW = contentW - logoColW * 2;
  const showKkm = settings.showKkm !== false;
  const showDescription = settings.showDescription !== false;
  const identityFontPt = printPage.identityFontSize;
  const reportFontPt = printPage.tableFontSize;
  const kopAfterTwip = convertMillimetersToTwip(printPage.kopToTitleGap);
  const sigTopMarginTwip = convertMillimetersToTwip(printPage.signatureTopGap);
  const sigSpaceAfterTwip = convertMillimetersToTwip(printPage.signatureSpace);
  const principalBeforeTwip = convertMillimetersToTwip(printPage.principalTopGap);

  const sections = reports.map((item) => {
    const children: Array<Paragraph | Table> = [];

    // 1. KOP SURAT (Logo Kiri, Baris 1-6 Tengah, Logo Kanan)
    const kopMiddleChildren: Array<Paragraph | Table> = [];
    if (kopLines.line1.text.trim()) {
      kopMiddleChildren.push(
        buildKopParagraph(kopLines.line1, convertMillimetersToTwip(kopLines.line1.spacingAfter ?? 0.5))
      );
    }
    if (kopLines.line2.text.trim()) {
      kopMiddleChildren.push(
        buildKopParagraph(kopLines.line2, convertMillimetersToTwip(kopLines.line2.spacingAfter ?? 0.5))
      );
    }
    if (kopLines.line3.text.trim()) {
      kopMiddleChildren.push(
        buildKopParagraph(kopLines.line3, convertMillimetersToTwip(kopLines.line3.spacingAfter ?? 0.5))
      );
    }

    if (kopLines.line4.text.trim() || (kopLines.line4.secondaryText || '').trim()) {
      const pt4 = pxToPt(kopLines.line4.fontSize);
      const splitSpanMm = Math.min(kopMidColW, 108);
      const halfSpanTwip = convertMillimetersToTwip(splitSpanMm / 2);
      const line4BottomTwip = convertMillimetersToTwip(kopLines.line4.spacingAfter ?? 0.5);
      kopMiddleChildren.push(
        new Table({
          alignment: AlignmentType.CENTER,
          layout: TableLayoutType.FIXED,
          width: { size: convertMillimetersToTwip(splitSpanMm), type: WidthType.DXA },
          columnWidths: [halfSpanTwip, halfSpanTwip],
          borders: NO_TABLE_BORDERS,
          rows: [
            new TableRow({
              children: [
                new TableCell({
                  width: { size: halfSpanTwip, type: WidthType.DXA },
                  borders: NO_CELL_BORDERS,
                  margins: { top: 0, bottom: line4BottomTwip, left: 0, right: 40 },
                  children: [
                    new Paragraph({
                      alignment: AlignmentType.LEFT,
                      spacing: { before: 0, after: 0, line: 276 },
                      children: [
                        new TextRun({
                          text: (kopLines.line4.text || '').trim(),
                          font: 'Arial',
                          size: ptToHalfPt(pt4),
                          bold: kopLines.line4.fontWeight === 'bold',
                          italics: kopLines.line4.fontStyle === 'italic',
                          color: '000000',
                        }),
                      ],
                    }),
                  ],
                }),
                new TableCell({
                  width: { size: halfSpanTwip, type: WidthType.DXA },
                  borders: NO_CELL_BORDERS,
                  margins: { top: 0, bottom: line4BottomTwip, left: 40, right: 0 },
                  children: [
                    new Paragraph({
                      alignment: AlignmentType.RIGHT,
                      spacing: { before: 0, after: 0, line: 276 },
                      children: [
                        new TextRun({
                          text: (kopLines.line4.secondaryText || '').trim(),
                          font: 'Arial',
                          size: ptToHalfPt(pt4),
                          bold: kopLines.line4.fontWeight === 'bold',
                          italics: kopLines.line4.fontStyle === 'italic',
                          color: '000000',
                        }),
                      ],
                    }),
                  ],
                }),
              ],
            }),
          ],
        })
      );
    }

    if (kopLines.line5.text.trim()) {
      kopMiddleChildren.push(
        buildKopParagraph(kopLines.line5, convertMillimetersToTwip(kopLines.line5.spacingAfter ?? 0.5))
      );
    }
    if (kopLines.line6.text.trim()) kopMiddleChildren.push(buildKopParagraph(kopLines.line6, 0));
    if (kopMiddleChildren.length === 0) {
      kopMiddleChildren.push(new Paragraph({ text: '' }));
    }

    const buildLogoCell = (img?: ResolvedWordImage) =>
      new TableCell({
        width: { size: convertMillimetersToTwip(logoColW), type: WidthType.DXA },
        verticalAlign: VerticalAlign.CENTER,
        borders: NO_CELL_BORDERS,
        margins: { top: 0, bottom: 0, left: 0, right: 0 },
        children: [
          new Paragraph({
            alignment: AlignmentType.CENTER,
            spacing: { before: 0, after: 0 },
            children: img
              ? [
                  new ImageRun({
                    data: img.data,
                    type: img.type,
                    transformation: {
                      width: img.widthPx,
                      height: img.heightPx,
                    },
                  }),
                ]
              : [],
          }),
        ],
      });

    children.push(
      new Table({
        layout: TableLayoutType.FIXED,
        width: { size: convertMillimetersToTwip(contentW), type: WidthType.DXA },
        columnWidths: [
          convertMillimetersToTwip(logoColW),
          convertMillimetersToTwip(kopMidColW),
          convertMillimetersToTwip(logoColW),
        ],
        borders: NO_TABLE_BORDERS,
        rows: [
          new TableRow({
            cantSplit: true,
            children: [
              buildLogoCell(logoLeftImg),
              new TableCell({
                width: { size: convertMillimetersToTwip(kopMidColW), type: WidthType.DXA },
                verticalAlign: VerticalAlign.CENTER,
                borders: NO_CELL_BORDERS,
                margins: { top: 0, bottom: 0, left: 60, right: 60 },
                children: kopMiddleChildren,
              }),
              buildLogoCell(logoRightImg),
            ],
          }),
        ],
      })
    );

    // Garis Ganda Kop
    children.push(
      new Paragraph({
        spacing: {
          before: convertMillimetersToTwip(kopLines.line6.spacingAfter ?? 1.8),
          after: kopAfterTwip,
        },
        border: {
          bottom: {
            style: BorderStyle.THICK_THIN_SMALL_GAP,
            size: 12,
            space: 1,
            color: '000000',
          },
        },
        children: [new TextRun({ text: '', size: 4 })],
      })
    );

    // 2. BAWAH KOP (Baris 7 & Baris 8)
    if (kopLines.line7.text.trim()) {
      const line7AfterTwip = kopLines.line8.text.trim()
        ? convertMillimetersToTwip(kopLines.line7.spacingAfter ?? 0.6)
        : convertMillimetersToTwip(kopLines.line8.spacingAfter ?? 2.6);
      children.push(buildKopParagraph(kopLines.line7, line7AfterTwip));
    }
    if (kopLines.line8.text.trim()) {
      children.push(
        buildKopParagraph(kopLines.line8, convertMillimetersToTwip(kopLines.line8.spacingAfter ?? 2.6))
      );
    }

    // 3. IDENTITAS SISWA (2 kolom rapi sejajar tanda titik dua dalam satu kotak)
    const nisValue = item.student.nisn
      ? `${item.student.nis} / ${item.student.nisn}`
      : item.student.nis;

    const identityRowsData = [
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
    const usableIdW = Math.max(60, contentW - idColGapMm);
    const leftHalfW = Math.round(usableIdW * (printPage.identityLeftWidth / 100) * 10) / 10;
    const rightHalfW = Math.max(40, usableIdW - leftHalfW);
    const c1LabelW = 31;
    const c1ColonW = 2.8;
    const c1ValW = Math.max(14, leftHalfW - c1LabelW - c1ColonW);
    const c2LabelW = 26.5;
    const c2ColonW = 2.8;
    const c2ValW = Math.max(14, rightHalfW - c2LabelW - c2ColonW);

    const hasIdGapCol = idColGapMm > 0;
    const idColWidthsTwip = hasIdGapCol
      ? [
          convertMillimetersToTwip(c1LabelW),
          convertMillimetersToTwip(c1ColonW),
          convertMillimetersToTwip(c1ValW),
          convertMillimetersToTwip(idColGapMm),
          convertMillimetersToTwip(c2LabelW),
          convertMillimetersToTwip(c2ColonW),
          convertMillimetersToTwip(c2ValW),
        ]
      : [
          convertMillimetersToTwip(c1LabelW),
          convertMillimetersToTwip(c1ColonW),
          convertMillimetersToTwip(c1ValW),
          convertMillimetersToTwip(c2LabelW),
          convertMillimetersToTwip(c2ColonW),
          convertMillimetersToTwip(c2ValW),
        ];

    const makeIdCell = (
      text: string,
      widthTwip: number,
      opts: {
        bold?: boolean;
        top?: boolean;
        bottom?: boolean;
        left?: boolean;
        right?: boolean;
        padLeft?: number;
        padRight?: number;
        padTop?: number;
        padBottom?: number;
      }
    ) =>
      new TableCell({
        width: { size: widthTwip, type: WidthType.DXA },
        verticalAlign: VerticalAlign.TOP,
        shading: { fill: 'FFFFFF', type: ShadingType.CLEAR, color: 'auto' },
        borders: {
          top: opts.top ? SOLID_BLACK_BORDER : NO_BORDER,
          bottom: opts.bottom ? SOLID_BLACK_BORDER : NO_BORDER,
          left: opts.left ? SOLID_BLACK_BORDER : NO_BORDER,
          right: opts.right ? SOLID_BLACK_BORDER : NO_BORDER,
        },
        margins: {
          top: opts.padTop ?? 20,
          bottom: opts.padBottom ?? 20,
          left: opts.padLeft ?? 12,
          right: opts.padRight ?? 12,
        },
        children: [
          new Paragraph({
            alignment: AlignmentType.LEFT,
            spacing: { before: 0, after: 0, line: 248 },
            children: [
              new TextRun({
                text,
                font: 'Arial',
                size: ptToHalfPt(identityFontPt),
                bold: Boolean(opts.bold),
                color: '000000',
              }),
            ],
          }),
        ],
      });

    const idRowGapHalfTwip = Math.round(convertMillimetersToTwip(printPage.identityRowGap) / 2);

    children.push(
      new Table({
        layout: TableLayoutType.FIXED,
        width: { size: convertMillimetersToTwip(contentW), type: WidthType.DXA },
        columnWidths: idColWidthsTwip,
        borders: {
          top: SOLID_BLACK_BORDER,
          bottom: SOLID_BLACK_BORDER,
          left: SOLID_BLACK_BORDER,
          right: SOLID_BLACK_BORDER,
          insideHorizontal: NO_BORDER,
          insideVertical: NO_BORDER,
        },
        rows: identityRowsData.map((r, rIdx) => {
          const isTop = rIdx === 0;
          const isBottom = rIdx === identityRowsData.length - 1;
          const padTop = isTop ? 60 : idRowGapHalfTwip;
          const padBottom = isBottom ? 60 : idRowGapHalfTwip;
          const rowCells: TableCell[] = [
            makeIdCell(r.leftLabel, idColWidthsTwip[0], {
              top: isTop,
              bottom: isBottom,
              left: true,
              padLeft: 90,
              padTop,
              padBottom,
            }),
            makeIdCell(':', idColWidthsTwip[1], {
              top: isTop,
              bottom: isBottom,
              padLeft: 10,
              padRight: 10,
              padTop,
              padBottom,
            }),
            makeIdCell(r.leftVal, idColWidthsTwip[2], {
              bold: r.leftBold,
              top: isTop,
              bottom: isBottom,
              padRight: 30,
              padTop,
              padBottom,
            }),
          ];
          const rightOffset = hasIdGapCol ? 4 : 3;
          if (hasIdGapCol) {
            rowCells.push(
              makeIdCell('', idColWidthsTwip[3], {
                top: isTop,
                bottom: isBottom,
                padLeft: 0,
                padRight: 0,
                padTop,
                padBottom,
              })
            );
          }
          rowCells.push(
            makeIdCell(r.rightLabel, idColWidthsTwip[rightOffset], {
              top: isTop,
              bottom: isBottom,
              padTop,
              padBottom,
            }),
            makeIdCell(':', idColWidthsTwip[rightOffset + 1], {
              top: isTop,
              bottom: isBottom,
              padLeft: 10,
              padRight: 10,
              padTop,
              padBottom,
            }),
            makeIdCell(r.rightVal, idColWidthsTwip[rightOffset + 2], {
              bold: r.rightBold,
              top: isTop,
              bottom: isBottom,
              right: true,
              padRight: 90,
              padTop,
              padBottom,
            })
          );
          return new TableRow({
            cantSplit: true,
            children: rowCells,
          });
        }),
      })
    );

    // 4. A. CAPAIAN NILAI SUMATIF TENGAH SEMESTER (STS)
    children.push(
      new Paragraph({
        keepNext: true,
        spacing: {
          before: convertMillimetersToTwip(printPage.identityToTableGap),
          after: 45,
        },
        children: [
          new TextRun({
            text: 'A. CAPAIAN NILAI SUMATIF TENGAH SEMESTER (STS)',
            font: 'Arial',
            size: ptToHalfPt(reportFontPt),
            bold: true,
            color: '000000',
          }),
        ],
      })
    );

    const noColW = 8;
    const kkmColW = showKkm ? 11.5 : 0;
    const scoreFixedW = 10 + 10 + 10 + 10.5;
    const scoreColsMm: number[] = [noColW];
    if (showDescription) {
      scoreColsMm.push(46);
    } else {
      scoreColsMm.push(contentW - noColW - kkmColW - scoreFixedW);
    }
    if (showKkm) scoreColsMm.push(11.5);
    scoreColsMm.push(10, 10, 10, 10.5);
    if (showDescription) {
      const fixedSum = scoreColsMm.reduce((acc, w) => acc + w, 0);
      scoreColsMm.push(contentW - fixedSum);
    }

    const headLabels: string[] = ['No', 'Mata Pelajaran'];
    if (showKkm) headLabels.push('KKM');
    headLabels.push('TP1', 'TP2', 'TP3', 'STS');
    if (showDescription) headLabels.push('Deskripsi Capaian Kompetensi');

    const scoreColWidthsTwip = scoreColsMm.map((mm) => convertMillimetersToTwip(mm));

    const scoreRows: TableRow[] = [
      new TableRow({
        tableHeader: true,
        cantSplit: true,
        children: headLabels.map((lbl, cIdx) =>
          buildGridCell(lbl, {
            widthMm: scoreColsMm[cIdx],
            align: AlignmentType.CENTER,
            bold: true,
            fontSizePt: reportFontPt,
            shadingFill: 'F3F4F6',
            padding: { top: 48, bottom: 48, left: 65, right: 65 },
          })
        ),
      }),
      ...item.subjectRows.map((row, rIdx) => {
        const vals: Array<{
          text: string;
          align: (typeof AlignmentType)[keyof typeof AlignmentType];
        }> = [
          { text: String(rIdx + 1), align: AlignmentType.CENTER },
          { text: row.subject, align: AlignmentType.LEFT },
        ];
        if (showKkm) {
          vals.push({ text: String(row.kkm ?? 75), align: AlignmentType.CENTER });
        }
        vals.push(
          { text: row.tp1 !== null ? String(row.tp1) : '—', align: AlignmentType.CENTER },
          { text: row.tp2 !== null ? String(row.tp2) : '—', align: AlignmentType.CENTER },
          { text: row.tp3 !== null ? String(row.tp3) : '—', align: AlignmentType.CENTER },
          { text: row.score !== null ? String(row.score) : '—', align: AlignmentType.CENTER }
        );
        if (showDescription) {
          vals.push({
            text: row.competencyNote?.trim() ? row.competencyNote.trim() : '—',
            align: AlignmentType.LEFT,
          });
        }
        return new TableRow({
          cantSplit: true,
          children: vals.map((cellData, cIdx) =>
            buildGridCell(cellData.text, {
              widthMm: scoreColsMm[cIdx],
              align: cellData.align,
              bold: false,
              fontSizePt: reportFontPt,
              padding: { top: 44, bottom: 44, left: 65, right: 65 },
            })
          ),
        });
      }),
    ];

    children.push(
      new Table({
        layout: TableLayoutType.FIXED,
        width: { size: convertMillimetersToTwip(contentW), type: WidthType.DXA },
        columnWidths: scoreColWidthsTwip,
        borders: GRID_BORDERS,
        rows: scoreRows,
      })
    );

    // 5. B. KETIDAKHADIRAN & C. CATATAN WALI KELAS
    const leftBlockW = Math.round(contentW * 0.43 * 10) / 10;
    const gapW = 4.5;
    const rightBlockW = contentW - leftBlockW - gapW;
    const absLabelW = leftBlockW - 20;
    const absCountW = 20;

    const absTable = new Table({
      layout: TableLayoutType.FIXED,
      width: { size: convertMillimetersToTwip(leftBlockW), type: WidthType.DXA },
      columnWidths: [
        convertMillimetersToTwip(absLabelW),
        convertMillimetersToTwip(absCountW),
      ],
      borders: GRID_BORDERS,
      rows: [
        ['Sakit', `${item.sakitCount} hari`],
        ['Izin', `${item.izinCount} hari`],
        ['Tanpa Keterangan (Alpha)', `${item.alphaCount} hari`],
      ].map(
        ([label, count]) =>
          new TableRow({
            cantSplit: true,
            children: [
              buildGridCell(label, {
                widthMm: absLabelW,
                align: AlignmentType.LEFT,
                bold: false,
                fontSizePt: reportFontPt,
                padding: { top: 46, bottom: 46, left: 75, right: 75 },
              }),
              buildGridCell(count, {
                widthMm: absCountW,
                align: AlignmentType.RIGHT,
                bold: false,
                fontSizePt: reportFontPt,
                padding: { top: 46, bottom: 46, left: 75, right: 75 },
              }),
            ],
          })
      ),
    });

    const noteTable = new Table({
      layout: TableLayoutType.FIXED,
      width: { size: convertMillimetersToTwip(rightBlockW), type: WidthType.DXA },
      columnWidths: [convertMillimetersToTwip(rightBlockW)],
      borders: GRID_BORDERS,
      rows: [
        new TableRow({
          cantSplit: true,
          height: {
            value: convertMillimetersToTwip(19.5),
            rule: HeightRule.ATLEAST,
          },
          children: [
            new TableCell({
              width: { size: convertMillimetersToTwip(rightBlockW), type: WidthType.DXA },
              verticalAlign: VerticalAlign.TOP,
              margins: { top: 70, bottom: 70, left: 90, right: 90 },
              children: [
                new Paragraph({
                  alignment: AlignmentType.LEFT,
                  spacing: { before: 0, after: 0, line: 264 },
                  children: [
                    new TextRun({
                      text: item.homeroomNote || '—',
                      font: 'Arial',
                      size: ptToHalfPt(reportFontPt),
                      bold: false,
                      color: '000000',
                    }),
                  ],
                }),
              ],
            }),
          ],
        }),
      ],
    });

    const tableToAbsenceTwip = convertMillimetersToTwip(printPage.tableToAbsenceGap);

    children.push(
      new Table({
        layout: TableLayoutType.FIXED,
        width: { size: convertMillimetersToTwip(contentW), type: WidthType.DXA },
        columnWidths: [
          convertMillimetersToTwip(leftBlockW),
          convertMillimetersToTwip(gapW),
          convertMillimetersToTwip(rightBlockW),
        ],
        borders: NO_TABLE_BORDERS,
        rows: [
          new TableRow({
            cantSplit: true,
            children: [
              new TableCell({
                width: { size: convertMillimetersToTwip(leftBlockW), type: WidthType.DXA },
                borders: NO_CELL_BORDERS,
                margins: { top: tableToAbsenceTwip, bottom: 0, left: 0, right: 0 },
                children: [
                  new Paragraph({
                    keepNext: true,
                    spacing: { before: 0, after: 45 },
                    children: [
                      new TextRun({
                        text: 'B. KETIDAKHADIRAN',
                        font: 'Arial',
                        size: ptToHalfPt(reportFontPt),
                        bold: true,
                        color: '000000',
                      }),
                    ],
                  }),
                  absTable,
                ],
              }),
              new TableCell({
                width: { size: convertMillimetersToTwip(gapW), type: WidthType.DXA },
                borders: NO_CELL_BORDERS,
                margins: { top: tableToAbsenceTwip, bottom: 0, left: 0, right: 0 },
                children: [
                  new Paragraph({
                    spacing: { before: 0, after: 0, line: 100 },
                    children: [new TextRun({ text: '', size: 4 })],
                  }),
                ],
              }),
              new TableCell({
                width: { size: convertMillimetersToTwip(rightBlockW), type: WidthType.DXA },
                borders: NO_CELL_BORDERS,
                margins: { top: tableToAbsenceTwip, bottom: 0, left: 0, right: 0 },
                children: [
                  new Paragraph({
                    keepNext: true,
                    spacing: { before: 0, after: 45 },
                    children: [
                      new TextRun({
                        text: 'C. CATATAN WALI KELAS',
                        font: 'Arial',
                        size: ptToHalfPt(reportFontPt),
                        bold: true,
                        color: '000000',
                      }),
                    ],
                  }),
                  noteTable,
                ],
              }),
            ],
          }),
        ],
      })
    );

    // 6. TANDA TANGAN (Orang Tua Kiri & Wali Kelas Kanan, Kepala Sekolah Tengah Bawah)
    const halfW = contentW / 2;
    children.push(
      new Table({
        layout: TableLayoutType.FIXED,
        width: { size: convertMillimetersToTwip(contentW), type: WidthType.DXA },
        columnWidths: [
          convertMillimetersToTwip(halfW),
          convertMillimetersToTwip(halfW),
        ],
        borders: NO_TABLE_BORDERS,
        rows: [
          new TableRow({
            cantSplit: true,
            children: [
              new TableCell({
                width: { size: convertMillimetersToTwip(halfW), type: WidthType.DXA },
                borders: NO_CELL_BORDERS,
                margins: { top: sigTopMarginTwip, bottom: 0, left: 40, right: 40 },
                children: [
                  new Paragraph({
                    alignment: AlignmentType.CENTER,
                    keepNext: true,
                    spacing: { before: 0, after: 15 },
                    children: [
                      new TextRun({
                        text: 'Mengetahui,',
                        font: 'Arial',
                        size: ptToHalfPt(reportFontPt),
                        color: '000000',
                      }),
                    ],
                  }),
                  new Paragraph({
                    alignment: AlignmentType.CENTER,
                    keepNext: true,
                    spacing: { before: 0, after: sigSpaceAfterTwip },
                    children: [
                      new TextRun({
                        text: 'Orang Tua / Wali',
                        font: 'Arial',
                        size: ptToHalfPt(reportFontPt),
                        color: '000000',
                      }),
                    ],
                  }),
                  new Paragraph({
                    alignment: AlignmentType.CENTER,
                    spacing: { before: 0, after: 0 },
                    children: [
                      new TextRun({
                        text: '( ........................................ )',
                        font: 'Arial',
                        size: ptToHalfPt(reportFontPt),
                        color: '000000',
                      }),
                    ],
                  }),
                ],
              }),
              new TableCell({
                width: { size: convertMillimetersToTwip(halfW), type: WidthType.DXA },
                borders: NO_CELL_BORDERS,
                margins: { top: sigTopMarginTwip, bottom: 0, left: 40, right: 40 },
                children: [
                  new Paragraph({
                    alignment: AlignmentType.CENTER,
                    keepNext: true,
                    spacing: { before: 0, after: 15 },
                    children: [
                      new TextRun({
                        text: `${settings.city || 'Tulungagung'}, ${formattedReportDate}`,
                        font: 'Arial',
                        size: ptToHalfPt(reportFontPt),
                        color: '000000',
                      }),
                    ],
                  }),
                  new Paragraph({
                    alignment: AlignmentType.CENTER,
                    keepNext: true,
                    spacing: { before: 0, after: sigSpaceAfterTwip },
                    children: [
                      new TextRun({
                        text: 'Wali Kelas',
                        font: 'Arial',
                        size: ptToHalfPt(reportFontPt),
                        color: '000000',
                      }),
                    ],
                  }),
                  new Paragraph({
                    alignment: AlignmentType.CENTER,
                    keepNext: true,
                    spacing: { before: 0, after: 15 },
                    children: [
                      new TextRun({
                        text: homeroomTeacherName || 'Wali Kelas',
                        font: 'Arial',
                        size: ptToHalfPt(reportFontPt),
                        bold: true,
                        underline: { type: UnderlineType.SINGLE, color: '000000' },
                        color: '000000',
                      }),
                    ],
                  }),
                  new Paragraph({
                    alignment: AlignmentType.CENTER,
                    spacing: { before: 0, after: 0 },
                    children: [
                      new TextRun({
                        text: `NIP. ${homeroomTeacherNip || '—'}`,
                        font: 'Arial',
                        size: ptToHalfPt(reportFontPt),
                        color: '000000',
                      }),
                    ],
                  }),
                ],
              }),
            ],
          }),
        ],
      })
    );

    const principalName = settings.principalName || 'Kepala Sekolah';
    children.push(
      new Paragraph({
        alignment: AlignmentType.CENTER,
        keepNext: true,
        spacing: { before: principalBeforeTwip, after: 15 },
        children: [
          new TextRun({
            text: 'Mengetahui,',
            font: 'Arial',
            size: ptToHalfPt(reportFontPt),
            color: '000000',
          }),
        ],
      }),
      new Paragraph({
        alignment: AlignmentType.CENTER,
        keepNext: true,
        spacing: { before: 0, after: sigSpaceAfterTwip },
        children: [
          new TextRun({
            text: 'Kepala Sekolah',
            font: 'Arial',
            size: ptToHalfPt(reportFontPt),
            color: '000000',
          }),
        ],
      }),
      new Paragraph({
        alignment: AlignmentType.CENTER,
        keepNext: true,
        spacing: { before: 0, after: 15 },
        children: [
          new TextRun({
            text: principalName,
            font: 'Arial',
            size: ptToHalfPt(reportFontPt),
            bold: true,
            underline: { type: UnderlineType.SINGLE, color: '000000' },
            color: '000000',
          }),
        ],
      }),
      new Paragraph({
        alignment: AlignmentType.CENTER,
        spacing: { before: 0, after: 0 },
        children: [
          new TextRun({
            text: `NIP. ${settings.principalNip || '—'}`,
            font: 'Arial',
            size: ptToHalfPt(reportFontPt),
            color: '000000',
          }),
        ],
      })
    );

    return {
      properties: {
        page: {
          size: {
            width: convertMillimetersToTwip(pageW),
            height: convertMillimetersToTwip(pageH),
          },
          margin: {
            top: convertMillimetersToTwip(marginTop),
            bottom: convertMillimetersToTwip(marginBottom),
            left: convertMillimetersToTwip(marginLeft),
            right: convertMillimetersToTwip(marginRight),
          },
        },
      },
      children,
    };
  });

  const wordDoc = new Document({
    styles: {
      default: {
        document: {
          run: {
            font: 'Arial',
            color: '000000',
          },
        },
      },
    },
    sections,
  });

  const blob = await Packer.toBlob(wordDoc);
  const safeFileSlug =
    reports.length === 1
      ? `Rapor_STS_${reports[0].student.name}_${paperSize}.docx`
      : `Rapor_STS_Kelas_${className}_${paperSize}.docx`;
  const cleanFileName = safeFileSlug.replace(/[^a-zA-Z0-9._-]+/g, '_');

  const url = URL.createObjectURL(blob);
  const anchor = document.createElement('a');
  anchor.href = url;
  anchor.download = cleanFileName;
  document.body.appendChild(anchor);
  anchor.click();
  anchor.remove();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}
