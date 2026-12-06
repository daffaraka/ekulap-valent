<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RekapanExcelExportService
{
    /**
     * @param  list<array<string, mixed>>  $dailyRows
     */
    public function streamDailyWorkbook(array $dailyRows): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rekap Harian');

        $headers = [
            'Tanggal',
            'Nama Pekerja',
            'Blok',
            'Divisi',
            'Jml Stasiun',
            'Jml TPH',
            'Karung',
            'Berat (Kg)',
            'Penimbang',
            'Subtotal Karung',
            'Subtotal (Kg)',
            'Subtotal Stasiun',
            'Subtotal TPH',
        ];
        $this->writeHeaderRow($sheet, $headers);

        $rowIndex = 2;
        foreach ($dailyRows as $dayRow) {
            $dateStartRow = $rowIndex;
            $workerGroups = is_array($dayRow['worker_groups'] ?? null) ? $dayRow['worker_groups'] : [];

            foreach ($workerGroups as $workerGroup) {
                $workerStartRow = $rowIndex;
                $blocks = is_array($workerGroup['blocks'] ?? null) ? $workerGroup['blocks'] : [];

                foreach ($blocks as $blockRow) {
                    $sheet->setCellValue("C{$rowIndex}", (string) ($blockRow['block_code'] ?? '-'));
                    $sheet->setCellValue("D{$rowIndex}", (string) ($blockRow['division_code'] ?? '-'));
                    $sheet->setCellValue("E{$rowIndex}", (int) ($blockRow['stasiun_count'] ?? 0));
                    $sheet->setCellValue("F{$rowIndex}", (int) ($blockRow['tph_count'] ?? 0));
                    $sheet->setCellValue("G{$rowIndex}", (int) ($blockRow['sack_count'] ?? 0));
                    $sheet->setCellValue("H{$rowIndex}", (float) ($blockRow['net_weight_kg'] ?? 0));
                    $sheet->setCellValue("I{$rowIndex}", (string) ($blockRow['weigher_names'] ?? '-'));
                    $rowIndex++;
                }

                $workerEndRow = $rowIndex - 1;
                if ($workerEndRow >= $workerStartRow) {
                    $sheet->setCellValue("B{$workerStartRow}", (string) ($workerGroup['worker_name'] ?? '-'));
                    if ($workerEndRow > $workerStartRow) {
                        $sheet->mergeCells("B{$workerStartRow}:B{$workerEndRow}");
                    }
                }
            }

            $dateEndRow = $rowIndex - 1;
            if ($dateEndRow >= $dateStartRow) {
                $sheet->setCellValue("A{$dateStartRow}", (string) ($dayRow['work_date'] ?? '-'));
                $sheet->setCellValue("J{$dateStartRow}", (int) ($dayRow['total_sacks'] ?? 0));
                $sheet->setCellValue("K{$dateStartRow}", (float) ($dayRow['total_net_kg'] ?? 0));
                $sheet->setCellValue("L{$dateStartRow}", (int) ($dayRow['lot_count'] ?? 0));
                $sheet->setCellValue("M{$dateStartRow}", (int) ($dayRow['tph_count'] ?? 0));

                if ($dateEndRow > $dateStartRow) {
                    foreach (['A', 'J', 'K', 'L', 'M'] as $col) {
                        $sheet->mergeCells("{$col}{$dateStartRow}:{$col}{$dateEndRow}");
                    }
                }
            }
        }

        $lastRow = max(1, $rowIndex - 1);
        $this->styleBodyAndColumns($sheet, 'M', $lastRow, ['E', 'F', 'G', 'J', 'L', 'M'], ['H', 'K']);

        return $this->streamSpreadsheet($spreadsheet, 'rekapan-kutip-lapis-ekulap.xlsx');
    }

    /**
     * @param  list<array<string, mixed>>  $stationRows
     */
    public function streamStationWorkbook(array $stationRows): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Restan Stasiun');

        $headers = [
            'Stasiun TPH',
            'Lokasi',
            'Divisi',
            'Blok',
            'Nama Pekerja',
            'Penimbang',
            'Jml Stasiun',
            'Restan (Krg)',
            'Di TPH',
            'Belum Muat',
            'Netto (Kg)',
            'Tgl Tertua',
            'Restan (Hari)',
        ];
        $this->writeHeaderRow($sheet, $headers);

        $rowIndex = 2;
        foreach ($stationRows as $row) {
            $sheet->fromArray([
                $row['tph_code'],
                $row['location_label'],
                implode(', ', is_array($row['division_codes'] ?? null) ? $row['division_codes'] : []),
                implode(', ', is_array($row['block_codes'] ?? null) ? $row['block_codes'] : []),
                implode(', ', is_array($row['worker_names'] ?? null) ? $row['worker_names'] : []) ?: '-',
                implode(', ', is_array($row['weigher_names'] ?? null) ? $row['weigher_names'] : []) ?: '-',
                $row['lot_count'],
                $row['restan_sacks'],
                $row['unloaded_sacks'],
                $row['belum_muat_sacks'],
                $row['restan_net_kg'],
                $row['oldest_work_date'],
                $row['max_restan_days'],
            ], null, "A{$rowIndex}");
            $rowIndex++;
        }

        $lastRow = max(1, $rowIndex - 1);
        $this->styleBodyAndColumns($sheet, 'M', $lastRow, ['G', 'H', 'I', 'J', 'M'], ['K']);

        return $this->streamSpreadsheet($spreadsheet, 'rekapan-restan-stasiun-ekulap.xlsx');
    }

    /**
     * @param  list<array<string, mixed>>  $workerDetailRows
     */
    public function streamWorkerDetailWorkbook(array $workerDetailRows): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Detail Pekerja');

        $headers = [
            'Kode Pekerja',
            'Nama Pekerja',
            'Jenis Kerja',
            'Tanggal',
            'No. Stasiun',
            'Divisi',
            'Blok',
            'Titik TPH',
            'Jenis Hasil',
            'Penimbang',
            'Jml Tim',
            'Rekan Tim',
            'Jml TPH',
            'Karung',
            'Netto (Kg)',
            'Muat (Krg)',
            'Sisa (Krg)',
            'Status Angkut',
        ];
        $this->writeHeaderRow($sheet, $headers);

        $rowIndex = 2;
        foreach ($workerDetailRows as $row) {
            $sheet->fromArray([
                $row['worker_code'],
                $row['worker_name'],
                $row['job_type'],
                $row['work_date'],
                $row['lot_number'],
                $row['division_code'],
                $row['block_code'],
                $row['tph_code'],
                $row['harvest_type'],
                $row['weigher_name'],
                $row['team_size'],
                $row['team_mates'],
                $row['tph_count'],
                $row['sack_count'],
                $row['net_weight_kg'],
                $row['loaded_sack_count'],
                $row['remaining_sacks'],
                $row['transport_status'],
            ], null, "A{$rowIndex}");
            $rowIndex++;
        }

        $lastRow = max(1, $rowIndex - 1);
        $this->styleBodyAndColumns($sheet, 'R', $lastRow, ['K', 'M', 'N', 'P', 'Q'], ['O']);

        return $this->streamSpreadsheet($spreadsheet, 'rekapan-detail-pekerja-ekulap.xlsx');
    }

    /**
     * @param  list<string>  $headers
     */
    private function writeHeaderRow(Worksheet $sheet, array $headers): void
    {
        $sheet->fromArray($headers, null, 'A1');
        $lastCol = $sheet->getHighestColumn();

        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size' => 10,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1C5143'],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
                'horizontal' => Alignment::HORIZONTAL_LEFT,
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->freezePane('A2');
    }

    /**
     * @param  list<string>  $integerCols
     * @param  list<string>  $decimalCols
     */
    private function styleBodyAndColumns(
        Worksheet $sheet,
        string $lastCol,
        int $lastRow,
        array $integerCols,
        array $decimalCols,
    ): void {
        if ($lastRow >= 2) {
            $sheet->getStyle("A2:{$lastCol}{$lastRow}")->applyFromArray([
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_TOP,
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'CFD9CF'],
                    ],
                ],
            ]);

            foreach ($integerCols as $col) {
                $sheet->getStyle("{$col}2:{$col}{$lastRow}")
                    ->getNumberFormat()
                    ->setFormatCode('#,##0');
            }

            foreach ($decimalCols as $col) {
                $sheet->getStyle("{$col}2:{$col}{$lastRow}")
                    ->getNumberFormat()
                    ->setFormatCode('#,##0.##');
            }
        }

        foreach (range('A', $lastCol) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $sheet->calculateColumnWidths();
        foreach (range('A', $lastCol) as $col) {
            $dimension = $sheet->getColumnDimension($col);
            if ($dimension->getWidth() > 26) {
                $dimension->setAutoSize(false);
                $dimension->setWidth(26);
                $sheet->getStyle("{$col}2:{$col}{$lastRow}")
                    ->getAlignment()
                    ->setWrapText(true);
            }
        }
    }

    private function streamSpreadsheet(Spreadsheet $spreadsheet, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
