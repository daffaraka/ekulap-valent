<?php

namespace App\Http\Controllers;

use App\Models\Division;
use App\Models\TphHarvestRecord;
use App\Models\Worker;
use App\Services\RekapanExcelExportService;
use App\Services\RestanAnalyticsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RekapanController extends Controller
{
    public function __construct(
        private readonly RestanAnalyticsService $restanService,
        private readonly RekapanExcelExportService $excelExportService,
    ) {}

    public function index(Request $request): Response
    {
        $dateFrom = trim((string) $request->string('date_from'));
        $dateTo = trim((string) $request->string('date_to'));
        $divisionId = $request->integer('division_id') ?: null;
        $activeTab = trim((string) $request->string('tab', 'daily'));
        if (! in_array($activeTab, ['daily', 'station', 'worker'], true)) {
            $activeTab = 'daily';
        }

        $records = $this->buildFilteredQuery($dateFrom, $dateTo, $divisionId)->get();
        $dailyRows = $this->groupDailyRecap($records);
        $workerRows = $this->groupWorkerRecap($records);
        $analytics = $this->restanService->computeSummary($divisionId, $dateTo !== '' ? $dateTo : null, $dateFrom !== '' ? $dateFrom : null);

        $totals = [
            'days_count' => count($dailyRows),
            'lot_count' => $records->count(),
            'tph_count' => (int) $records->sum('tph_count'),
            'total_sacks' => (int) $records->sum('sack_count'),
            'total_net_kg' => round((float) $records->sum('net_weight_kg'), 2),
            'loaded_sacks' => (int) $records->sum('loaded_sack_count'),
            'remaining_sacks' => $analytics['remaining_sacks'],
            'belum_muat_spb_sacks' => $analytics['belum_muat_spb_sacks'],
            'max_restan_days' => $analytics['max_restan_days'],
            'cumulative_restan_days' => $analytics['cumulative_restan_days'],
            'pending_station_count' => $analytics['pending_station_count'],
        ];

        return Inertia::render('rekapan/RekapanIndex', [
            'dailyRows' => $dailyRows,
            'stationRows' => $analytics['station_recap'],
            'workerRows' => $workerRows,
            'totals' => $totals,
            'filters' => [
                'tab' => $activeTab,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'division_id' => $divisionId,
            ],
            'divisions' => Division::query()->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $dateFrom = trim((string) $request->string('date_from'));
        $dateTo = trim((string) $request->string('date_to'));
        $divisionId = $request->integer('division_id') ?: null;
        $workerId = $request->integer('worker_id') ?: null;
        $tab = trim((string) $request->string('tab', 'daily'));
        $format = trim((string) $request->string('format', 'xlsx'));

        if ($tab === 'station') {
            $analytics = $this->restanService->computeSummary($divisionId, $dateTo !== '' ? $dateTo : null, $dateFrom !== '' ? $dateFrom : null);

            return $format === 'csv'
                ? $this->streamStationCsv($analytics['station_recap'])
                : $this->excelExportService->streamStationWorkbook($analytics['station_recap']);
        }

        $records = $this->buildFilteredQuery($dateFrom, $dateTo, $divisionId)->get();

        if ($tab === 'worker') {
            $workerDetailRows = $this->buildWorkerDetailRows($records, $workerId);

            return $format === 'csv'
                ? $this->streamWorkerCsv($workerDetailRows)
                : $this->excelExportService->streamWorkerDetailWorkbook($workerDetailRows);
        }

        $dailyRows = $this->groupDailyRecap($records);

        if ($format !== 'csv') {
            return $this->excelExportService->streamDailyWorkbook($dailyRows);
        }

        return response()->streamDownload(function () use ($dailyRows): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'Tanggal Kerja',
                'Nama Pekerja',
                'Blok',
                'Divisi',
                'Jumlah Stasiun',
                'Jumlah TPH',
                'Karung',
                'Berat (Kg)',
                'Penimbang',
                'Subtotal Karung Tanggal',
                'Subtotal Berat Tanggal (Kg)',
                'Subtotal Stasiun Tanggal',
                'Subtotal TPH Tanggal',
            ]);

            foreach ($dailyRows as $row) {
                $isFirstRowOfDate = true;

                foreach ($row['worker_groups'] as $workerGroup) {
                    $isFirstRowOfWorker = true;

                    foreach ($workerGroup['blocks'] as $blockRow) {
                        fputcsv($handle, [
                            $isFirstRowOfDate ? $row['work_date'] : '',
                            $isFirstRowOfWorker ? $workerGroup['worker_name'] : '',
                            $blockRow['block_code'],
                            $blockRow['division_code'],
                            $blockRow['stasiun_count'],
                            $blockRow['tph_count'],
                            $blockRow['sack_count'],
                            $blockRow['net_weight_kg'],
                            $blockRow['weigher_names'],
                            $isFirstRowOfDate ? $row['total_sacks'] : '',
                            $isFirstRowOfDate ? $row['total_net_kg'] : '',
                            $isFirstRowOfDate ? $row['lot_count'] : '',
                            $isFirstRowOfDate ? $row['tph_count'] : '',
                        ]);
                        $isFirstRowOfDate = false;
                        $isFirstRowOfWorker = false;
                    }
                }
            }

            fclose($handle);
        }, 'rekapan-kutip-lapis-ekulap.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $stationRows
     */
    private function streamStationCsv(array $stationRows): StreamedResponse
    {
        return response()->streamDownload(function () use ($stationRows): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'Stasiun TPH',
                'Lokasi',
                'Divisi',
                'Blok',
                'Nama Pekerja',
                'Penimbang',
                'Jumlah Stasiun Restan',
                'Total Restan (Karung)',
                'Masih di TPH (Karung)',
                'SPB Belum Muat (Karung)',
                'Estimasi Netto Restan (Kg)',
                'Tanggal Panen Tertua',
                'Restan Terlama (Hari)',
            ]);

            foreach ($stationRows as $row) {
                fputcsv($handle, [
                    $row['tph_code'],
                    $row['location_label'],
                    implode(', ', $row['division_codes']),
                    implode(', ', $row['block_codes']),
                    implode(', ', $row['worker_names'] ?? []) ?: '-',
                    implode(', ', $row['weigher_names'] ?? []) ?: '-',
                    $row['lot_count'],
                    $row['restan_sacks'],
                    $row['unloaded_sacks'],
                    $row['belum_muat_sacks'],
                    $row['restan_net_kg'],
                    $row['oldest_work_date'],
                    $row['max_restan_days'],
                ]);
            }

            fclose($handle);
        }, 'rekapan-restan-stasiun-ekulap.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $workerDetailRows
     */
    private function streamWorkerCsv(array $workerDetailRows): StreamedResponse
    {
        return response()->streamDownload(function () use ($workerDetailRows): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'Kode Pekerja',
                'Nama Pekerja',
                'Jenis Pekerjaan',
                'Tanggal Kerja',
                'No. Stasiun',
                'Divisi',
                'Blok',
                'Titik TPH',
                'Jenis Hasil',
                'Penimbang',
                'Jumlah Pekerja Tim',
                'Rekan Tim',
                'Jumlah TPH',
                'Jumlah Karung',
                'Berat Netto (Kg)',
                'Sudah Muat/Kirim (Karung)',
                'Sisa Restan (Karung)',
                'Status Angkut',
            ]);

            foreach ($workerDetailRows as $row) {
                fputcsv($handle, [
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
                ]);
            }

            fclose($handle);
        }, 'rekapan-detail-pekerja-ekulap.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return Builder<TphHarvestRecord>
     */
    private function buildFilteredQuery(string $dateFrom, string $dateTo, ?int $divisionId): Builder
    {
        return TphHarvestRecord::query()
            ->with(['division', 'block', 'blocks', 'tphPoint', 'worker.division', 'workers.division', 'weigher', 'recorder', 'deliveryOrderItems.deliveryOrder'])
            ->when($dateFrom !== '', fn ($q) => $q->whereDate('work_date', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($q) => $q->whereDate('work_date', '<=', $dateTo))
            ->when($divisionId, fn ($q) => $q->where('division_id', $divisionId))
            ->orderByDesc('work_date')
            ->orderByDesc('weighed_at');
    }

    /**
     * @param  Collection<int, TphHarvestRecord>  $records
     * @return list<array<string, mixed>>
     */
    private function groupDailyRecap(Collection $records): array
    {
        $todayStart = now()->startOfDay();

        return array_values(
            $records
                ->groupBy(fn (TphHarvestRecord $record): string => $record->work_date->toDateString())
                ->map(function (Collection $dayRecords, string $workDate) use ($todayStart): array {
                    $totalSacks = (int) $dayRecords->sum('sack_count');
                    $loadedSacks = (int) $dayRecords->sum('loaded_sack_count');

                    $detailRecords = $dayRecords->map(function (TphHarvestRecord $record) use ($todayStart): array {
                        $workerNames = implode(', ', $record->resolvedWorkerNamesList());
                        $belumMuat = $this->restanService->belumMuatSpbSacksForRecord($record);
                        $restanSacks = min($record->sack_count, $record->remainingSacks() + $belumMuat);
                        $restanDays = $restanSacks > 0
                            ? $this->restanService->restanDaysForDate($record->work_date, $todayStart)
                            : 0;

                        return [
                            'id' => $record->id,
                            'lot_number' => $record->lot_number,
                            'division_code' => $record->division->code,
                            'block_code' => $record->formattedBlockCodes(),
                            'tph_code' => $record->tphPoint->code,
                            'harvest_type' => $record->harvest_type->value,
                            'worker_names' => $workerNames !== '' ? $workerNames : '-',
                            'weigher_name' => $record->resolvedWeigherName(),
                            'sack_count' => $record->sack_count,
                            'tph_count' => $record->tph_count,
                            'net_weight_kg' => $record->net_weight_kg,
                            'loaded_sack_count' => $record->loaded_sack_count,
                            'remaining_sacks' => $restanSacks,
                            'restan_days' => $restanDays,
                            'transport_status' => $record->transport_status->value,
                        ];
                    })->values()->all();

                    $remainingSacks = (int) collect($detailRecords)->sum('remaining_sacks');
                    $firstRecord = $dayRecords->first();
                    $dayRestanDays = $remainingSacks > 0 && $firstRecord !== null
                        ? $this->restanService->restanDaysForDate($firstRecord->work_date, $todayStart)
                        : 0;

                    $workers = $dayRecords
                        ->flatMap(static fn (TphHarvestRecord $record): array => $record->resolvedWorkerNamesList())
                        ->unique()
                        ->values()
                        ->all();

                    $weighers = $dayRecords
                        ->map(static fn (TphHarvestRecord $record): string => $record->resolvedWeigherName())
                        ->filter(static fn (string $name): bool => $name !== '' && $name !== '-')
                        ->unique()
                        ->values()
                        ->all();

                    $blocks = $dayRecords
                        ->flatMap(static fn (TphHarvestRecord $record): array => $record->resolvedBlockCodesList())
                        ->unique()
                        ->values()
                        ->all();

                    $workerGroups = $this->buildDailyWorkerGroups($dayRecords);
                    $rowSpan = array_sum(array_map(
                        static fn (array $group): int => count($group['blocks']),
                        $workerGroups,
                    ));

                    return [
                        'work_date' => $workDate,
                        'lot_count' => $dayRecords->count(),
                        'tph_count' => (int) $dayRecords->sum('tph_count'),
                        'total_sacks' => $totalSacks,
                        'total_net_kg' => round((float) $dayRecords->sum('net_weight_kg'), 2),
                        'loaded_sacks' => $loadedSacks,
                        'remaining_sacks' => $remainingSacks,
                        'restan_days' => $dayRestanDays,
                        'divisions' => $dayRecords->pluck('division.code')->unique()->values()->all(),
                        'blocks' => $blocks,
                        'workers' => $workers,
                        'weighers' => $weighers,
                        'row_span' => max(1, $rowSpan),
                        'worker_groups' => $workerGroups,
                        'records' => $detailRecords,
                    ];
                })
                ->values()
                ->all()
        );
    }

    /**
     * @param  Collection<int, TphHarvestRecord>  $records
     * @return list<array<string, mixed>>
     */
    private function buildWorkerDetailRows(Collection $records, ?int $workerIdFilter = null): array
    {
        $rows = [];

        foreach ($records as $record) {
            $workers = $record->workers->isNotEmpty()
                ? $record->workers
                : collect([$record->worker]);

            $teamSize = $workers->count();
            $belumMuat = $this->restanService->belumMuatSpbSacksForRecord($record);
            $restanSacks = min($record->sack_count, $record->remainingSacks() + $belumMuat);

            /** @var Worker $worker */
            foreach ($workers as $worker) {
                if ($workerIdFilter !== null && $worker->id !== $workerIdFilter) {
                    continue;
                }

                $otherNames = $workers
                    ->filter(static fn (Worker $member): bool => $member->id !== $worker->id)
                    ->pluck('name')
                    ->values()
                    ->all();

                $rows[] = [
                    'id' => $record->id,
                    'worker_id' => $worker->id,
                    'worker_code' => $worker->worker_code,
                    'worker_name' => $worker->name,
                    'job_type' => $worker->job_type->value,
                    'worker_division_code' => $worker->division->code,
                    'work_date' => $record->work_date->toDateString(),
                    'lot_number' => $record->lot_number,
                    'division_code' => $record->division->code,
                    'block_code' => $record->formattedBlockCodes(),
                    'block_codes_list' => $record->resolvedBlockCodesList(),
                    'tph_code' => $record->tphPoint->code,
                    'harvest_type' => $record->harvest_type->value,
                    'weigher_name' => $record->resolvedWeigherName(),
                    'team_size' => $teamSize,
                    'team_mates' => $otherNames !== [] ? implode(', ', $otherNames) : '-',
                    'tph_count' => $record->tph_count,
                    'sack_count' => $record->sack_count,
                    'net_weight_kg' => $record->net_weight_kg,
                    'loaded_sack_count' => $record->loaded_sack_count,
                    'remaining_sacks' => $restanSacks,
                    'transport_status' => $record->transport_status->value,
                ];
            }
        }

        usort($rows, static function (array $a, array $b): int {
            $nameCmp = strcmp((string) $a['worker_name'], (string) $b['worker_name']);
            if ($nameCmp !== 0) {
                return $nameCmp;
            }

            $dateCmp = strcmp((string) $b['work_date'], (string) $a['work_date']);
            if ($dateCmp !== 0) {
                return $dateCmp;
            }

            return strcmp((string) $b['lot_number'], (string) $a['lot_number']);
        });

        return $rows;
    }

    /**
     * @param  Collection<int, TphHarvestRecord>  $records
     * @return list<array<string, mixed>>
     */
    private function groupWorkerRecap(Collection $records): array
    {
        $detailRows = $this->buildWorkerDetailRows($records);

        return array_values(
            collect($detailRows)
                ->groupBy(static fn (array $row): int => (int) $row['worker_id'])
                ->map(function (Collection $workerItems, int $workerId): array {
                    /** @var array<string, mixed> $first */
                    $first = $workerItems->first();

                    $blocks = $workerItems
                        ->flatMap(static fn (array $row): array => is_array($row['block_codes_list'] ?? null) ? $row['block_codes_list'] : [])
                        ->filter(static fn (mixed $code): bool => is_string($code) && trim($code) !== '')
                        ->unique()
                        ->values()
                        ->all();

                    $weighers = $workerItems
                        ->pluck('weigher_name')
                        ->filter(static fn (mixed $name): bool => is_string($name) && trim($name) !== '' && $name !== '-')
                        ->unique()
                        ->values()
                        ->all();

                    $cleanedRecords = $workerItems
                        ->map(static function (array $row): array {
                            unset($row['block_codes_list']);

                            return $row;
                        })
                        ->values()
                        ->all();

                    return [
                        'worker_id' => $workerId,
                        'worker_code' => (string) ($first['worker_code'] ?? '-'),
                        'worker_name' => (string) ($first['worker_name'] ?? '-'),
                        'job_type' => (string) ($first['job_type'] ?? '-'),
                        'division_code' => (string) ($first['worker_division_code'] ?? $first['division_code'] ?? '-'),
                        'work_days_count' => $workerItems->pluck('work_date')->unique()->count(),
                        'lot_count' => $workerItems->count(),
                        'tph_count' => (int) $workerItems->sum('tph_count'),
                        'total_sacks' => (int) $workerItems->sum('sack_count'),
                        'total_net_kg' => round((float) $workerItems->sum('net_weight_kg'), 2),
                        'blocks' => $blocks,
                        'weighers' => $weighers,
                        'records' => $cleanedRecords,
                    ];
                })
                ->sortBy('worker_name')
                ->values()
                ->all()
        );
    }

    /**
     * @param  Collection<int, TphHarvestRecord>  $dayRecords
     * @return list<array{
     *     worker_id: int,
     *     worker_code: string,
     *     worker_name: string,
     *     blocks: list<array{
     *         block_code: string,
     *         division_code: string,
     *         stasiun_count: int,
     *         tph_count: int,
     *         sack_count: int,
     *         net_weight_kg: float,
     *         weigher_names: string,
     *     }>,
     * }>
     */
    private function buildDailyWorkerGroups(Collection $dayRecords): array
    {
        /** @var array<int, array{worker_id: int, worker_code: string, worker_name: string, blocks: array<string, array{block_code: string, divisions: list<string>, stasiun_count: int, tph_count: int, sack_count: int, net_weight_kg: float, weighers: list<string>}>}> $grouped */
        $grouped = [];

        foreach ($dayRecords as $record) {
            $workers = $record->workers->isNotEmpty()
                ? $record->workers
                : collect([$record->worker]);

            $blockCode = $record->formattedBlockCodes();
            $divisionCode = $record->division->code;
            $weigherName = $record->resolvedWeigherName();

            /** @var Worker $worker */
            foreach ($workers as $worker) {
                if (! isset($grouped[$worker->id])) {
                    $grouped[$worker->id] = [
                        'worker_id' => $worker->id,
                        'worker_code' => $worker->worker_code,
                        'worker_name' => $worker->name,
                        'blocks' => [],
                    ];
                }

                if (! isset($grouped[$worker->id]['blocks'][$blockCode])) {
                    $grouped[$worker->id]['blocks'][$blockCode] = [
                        'block_code' => $blockCode,
                        'divisions' => [],
                        'stasiun_count' => 0,
                        'tph_count' => 0,
                        'sack_count' => 0,
                        'net_weight_kg' => 0.0,
                        'weighers' => [],
                    ];
                }

                $entry = &$grouped[$worker->id]['blocks'][$blockCode];
                $entry['stasiun_count']++;
                $entry['tph_count'] += $record->tph_count;
                $entry['sack_count'] += $record->sack_count;
                $entry['net_weight_kg'] = round($entry['net_weight_kg'] + $record->net_weight_kg, 2);

                if (! in_array($divisionCode, $entry['divisions'], true)) {
                    $entry['divisions'][] = $divisionCode;
                }
                if ($weigherName !== '' && $weigherName !== '-' && ! in_array($weigherName, $entry['weighers'], true)) {
                    $entry['weighers'][] = $weigherName;
                }
            }
        }

        usort($grouped, static fn (array $a, array $b): int => strcmp($a['worker_name'], $b['worker_name']));

        $result = [];
        foreach ($grouped as $workerGroup) {
            ksort($workerGroup['blocks']);
            $blocksList = [];
            foreach ($workerGroup['blocks'] as $blockEntry) {
                $blocksList[] = [
                    'block_code' => $blockEntry['block_code'],
                    'division_code' => implode(', ', $blockEntry['divisions']) ?: '-',
                    'stasiun_count' => $blockEntry['stasiun_count'],
                    'tph_count' => $blockEntry['tph_count'],
                    'sack_count' => $blockEntry['sack_count'],
                    'net_weight_kg' => $blockEntry['net_weight_kg'],
                    'weigher_names' => implode(', ', $blockEntry['weighers']) ?: '-',
                ];
            }

            $result[] = [
                'worker_id' => $workerGroup['worker_id'],
                'worker_code' => $workerGroup['worker_code'],
                'worker_name' => $workerGroup['worker_name'],
                'blocks' => $blocksList,
            ];
        }

        return $result;
    }
}
