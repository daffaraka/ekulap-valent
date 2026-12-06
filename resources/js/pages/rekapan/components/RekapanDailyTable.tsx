import { useState } from 'react';
import type { RekapanDailyRow } from '@/pages/rekapan/types';
import { formatDateOnly, formatKg, formatNumber } from '@/services/formatters';

type RekapanDailyTableProps = {
    rows: RekapanDailyRow[];
    onSelectDate: (row: RekapanDailyRow) => void;
};

export function RekapanDailyTable({
    rows,
    onSelectDate,
}: RekapanDailyTableProps) {
    const [search, setSearch] = useState<string>('');

    const normalized = search.trim().toLowerCase();
    const filteredRows = normalized
        ? rows.filter((row) =>
              `${row.work_date} ${formatDateOnly(row.work_date)} ${row.divisions.join(' ')} ${row.blocks.join(' ')} ${row.workers.join(' ')} ${row.weighers.join(' ')}`
                  .toLowerCase()
                  .includes(normalized),
          )
        : rows;

    return (
        <div className="rounded-xl border border-[#102B26]/10 bg-white shadow-sm">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[#E9EEE9] p-4">
                <div className="text-xs font-medium text-[#5A6C68]">
                    Menampilkan {formatNumber(filteredRows.length)} tanggal
                    kerja (dikelompokkan per pekerja &amp; blok)
                </div>
                <input
                    type="search"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder="Cari tanggal / divisi / blok / pekerja / penimbang..."
                    className="min-h-10 w-full rounded-lg border border-[#C8D4C8] bg-[#F6F8F6] px-3 text-xs text-[#102B26] focus:border-[#1C5143] focus:bg-white focus:outline-none sm:max-w-xs"
                />
            </div>

            {filteredRows.length === 0 ? (
                <div className="p-8 text-center text-xs text-[#5A6C68]">
                    Belum ada catatan panen &amp; kutip lapis pada rentang
                    tanggal ini.
                </div>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full border-collapse text-left text-xs">
                        <thead className="border-b border-[#102B26]/12 bg-[#F6F8F6] text-[11px] font-semibold text-[#5A6C68]">
                            <tr>
                                <th className="px-3.5 py-3 whitespace-nowrap">
                                    Tanggal
                                </th>
                                <th className="px-3.5 py-3 whitespace-nowrap">
                                    Nama Pekerja
                                </th>
                                <th className="px-3.5 py-3 whitespace-nowrap">
                                    Blok &amp; Divisi
                                </th>
                                <th className="px-3.5 py-3 text-right whitespace-nowrap">
                                    Stasiun / TPH
                                </th>
                                <th className="px-3.5 py-3 text-right whitespace-nowrap">
                                    Karung
                                </th>
                                <th className="px-3.5 py-3 text-right whitespace-nowrap">
                                    Berat (Kg)
                                </th>
                                <th className="px-3.5 py-3 whitespace-nowrap">
                                    Penimbang
                                </th>
                                <th className="bg-[#E9EEE9]/55 px-3.5 py-3 text-right whitespace-nowrap text-[#102B26]">
                                    Subtotal Tanggal
                                </th>
                                <th className="px-3.5 py-3 text-right whitespace-nowrap">
                                    Rincian
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-[#E9EEE9]">
                            {filteredRows.map((dayRow) => {
                                const dateSpan = Math.max(
                                    1,
                                    dayRow.row_span || 1,
                                );
                                let renderedDateCells = false;

                                return dayRow.worker_groups.map(
                                    (workerGroup) => {
                                        const workerSpan = Math.max(
                                            1,
                                            workerGroup.blocks.length,
                                        );

                                        return workerGroup.blocks.map(
                                            (blockRow, blockIndex) => {
                                                const showDateCell =
                                                    !renderedDateCells;
                                                renderedDateCells = true;
                                                const showWorkerCell =
                                                    blockIndex === 0;

                                                return (
                                                    <tr
                                                        key={`${dayRow.work_date}-${workerGroup.worker_id}-${blockRow.block_code}`}
                                                        className="hover:bg-[#F6F8F6]/60"
                                                    >
                                                        {showDateCell && (
                                                            <td
                                                                rowSpan={
                                                                    dateSpan
                                                                }
                                                                className="border-r border-[#E9EEE9] bg-white px-3.5 py-3 align-top font-semibold whitespace-nowrap text-[#102B26]"
                                                            >
                                                                {formatDateOnly(
                                                                    dayRow.work_date,
                                                                )}
                                                            </td>
                                                        )}

                                                        {showWorkerCell && (
                                                            <td
                                                                rowSpan={
                                                                    workerSpan
                                                                }
                                                                className="border-r border-[#E9EEE9] bg-white px-3.5 py-3 align-top"
                                                            >
                                                                <div className="font-semibold text-[#102B26]">
                                                                    {
                                                                        workerGroup.worker_name
                                                                    }
                                                                </div>
                                                                <div className="text-[11px] text-[#5A6C68]">
                                                                    {
                                                                        workerGroup.worker_code
                                                                    }
                                                                </div>
                                                            </td>
                                                        )}

                                                        <td className="px-3.5 py-2.5">
                                                            <div className="font-semibold text-[#1C5143]">
                                                                Blok{' '}
                                                                {
                                                                    blockRow.block_code
                                                                }
                                                            </div>
                                                            <div className="text-[11px] text-[#5A6C68]">
                                                                {
                                                                    blockRow.division_code
                                                                }
                                                            </div>
                                                        </td>

                                                        <td className="px-3.5 py-2.5 text-right whitespace-nowrap text-[#102B26]">
                                                            <span className="font-semibold">
                                                                {formatNumber(
                                                                    blockRow.stasiun_count,
                                                                )}
                                                            </span>{' '}
                                                            Stasiun ·{' '}
                                                            {formatNumber(
                                                                blockRow.tph_count,
                                                            )}{' '}
                                                            TPH
                                                        </td>

                                                        <td className="px-3.5 py-2.5 text-right font-semibold whitespace-nowrap text-[#102B26]">
                                                            {formatNumber(
                                                                blockRow.sack_count,
                                                            )}{' '}
                                                            Krg
                                                        </td>

                                                        <td className="px-3.5 py-2.5 text-right font-semibold whitespace-nowrap text-[#1C5143]">
                                                            {formatKg(
                                                                blockRow.net_weight_kg,
                                                            )}
                                                        </td>

                                                        <td className="px-3.5 py-2.5 text-[#466059]">
                                                            {
                                                                blockRow.weigher_names
                                                            }
                                                        </td>

                                                        {showDateCell && (
                                                            <>
                                                                <td
                                                                    rowSpan={
                                                                        dateSpan
                                                                    }
                                                                    className="border-l border-[#E9EEE9] bg-[#F6F8F6]/70 px-3.5 py-3 text-right align-top whitespace-nowrap"
                                                                >
                                                                    <div className="font-bold text-[#102B26]">
                                                                        {formatNumber(
                                                                            dayRow.total_sacks,
                                                                        )}{' '}
                                                                        Karung
                                                                    </div>
                                                                    <div className="text-[11px] font-semibold text-[#1C5143]">
                                                                        {formatKg(
                                                                            dayRow.total_net_kg,
                                                                        )}
                                                                    </div>
                                                                    <div className="mt-0.5 text-[11px] text-[#5A6C68]">
                                                                        {formatNumber(
                                                                            dayRow.lot_count,
                                                                        )}{' '}
                                                                        Stasiun
                                                                        ·{' '}
                                                                        {formatNumber(
                                                                            dayRow.tph_count,
                                                                        )}{' '}
                                                                        TPH
                                                                    </div>
                                                                </td>

                                                                <td
                                                                    rowSpan={
                                                                        dateSpan
                                                                    }
                                                                    className="border-l border-[#E9EEE9] bg-white px-3.5 py-3 text-right align-top whitespace-nowrap"
                                                                >
                                                                    <button
                                                                        type="button"
                                                                        onClick={() =>
                                                                            onSelectDate(
                                                                                dayRow,
                                                                            )
                                                                        }
                                                                        className="min-h-9 rounded-md border border-[#1C5143] px-3 text-xs font-semibold text-[#1C5143] hover:bg-[#E8F1EC]"
                                                                    >
                                                                        Detail
                                                                        Stasiun
                                                                        (
                                                                        {
                                                                            dayRow.lot_count
                                                                        }
                                                                        )
                                                                    </button>
                                                                </td>
                                                            </>
                                                        )}
                                                    </tr>
                                                );
                                            },
                                        );
                                    },
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}
