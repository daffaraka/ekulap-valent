import { DataTable } from '@/components/ekulap/DataTable';
import type { DataTableColumn } from '@/components/ekulap/dataTableUtils';
import type { RekapanWorkerRow } from '@/pages/rekapan/types';
import { formatKg, formatNumber } from '@/services/formatters';

type RekapanWorkerTableProps = {
    rows: RekapanWorkerRow[];
    onSelectWorker: (row: RekapanWorkerRow) => void;
};

export function RekapanWorkerTable({
    rows,
    onSelectWorker,
}: RekapanWorkerTableProps) {
    const columns: DataTableColumn<RekapanWorkerRow>[] = [
        {
            key: 'worker_name',
            header: 'Pekerja',
            sortValue: (r) => r.worker_name,
            render: (row) => (
                <>
                    <div className="font-semibold text-[#102B26]">
                        {row.worker_name}
                    </div>
                    <div className="text-[11px] text-[#5A6C68]">
                        {row.worker_code} · {row.job_type}
                    </div>
                </>
            ),
        },
        {
            key: 'blocks',
            header: 'Divisi & Blok',
            sortValue: (r) => `${r.division_code} ${r.blocks.join(', ')}`,
            render: (row) => (
                <>
                    <div className="font-medium text-[#102B26]">
                        {row.division_code}
                    </div>
                    <div className="text-[11px] text-[#5A6C68]">
                        Blok: {row.blocks.join(', ') || '-'}
                    </div>
                </>
            ),
        },
        {
            key: 'weighers',
            header: 'Penimbang',
            sortValue: (r) => r.weighers.join(', '),
            render: (row) => (
                <div className="text-xs text-[#102B26]">
                    {row.weighers.join(', ') || '-'}
                </div>
            ),
        },
        {
            key: 'activity',
            header: 'Hari & Stasiun / TPH',
            cellClassName: 'whitespace-nowrap',
            sortValue: (r) => r.lot_count,
            render: (row) => (
                <>
                    <div className="font-medium text-[#102B26]">
                        {formatNumber(row.work_days_count)} Hari Kerja
                    </div>
                    <div className="text-[11px] text-[#5A6C68]">
                        {formatNumber(row.lot_count)} Stasiun ·{' '}
                        {formatNumber(row.tph_count)} TPH
                    </div>
                </>
            ),
        },
        {
            key: 'total_net_kg',
            header: 'Total Catatan Hasil',
            cellClassName: 'whitespace-nowrap',
            sortValue: (r) => r.total_net_kg,
            render: (row) => (
                <>
                    <div className="font-semibold text-[#102B26]">
                        {formatNumber(row.total_sacks)} Karung
                    </div>
                    <div className="text-[11px] font-semibold text-[#1C5143]">
                        {formatKg(row.total_net_kg)}
                    </div>
                </>
            ),
        },
        {
            key: 'actions',
            header: 'Rincian',
            align: 'right',
            cellClassName: 'whitespace-nowrap',
            render: (row) => (
                <button
                    type="button"
                    onClick={() => onSelectWorker(row)}
                    className="min-h-9 rounded-md border border-[#1C5143] px-3 text-xs font-semibold text-[#1C5143] hover:bg-[#E8F1EC]"
                >
                    Detail ({row.lot_count})
                </button>
            ),
        },
    ];

    return (
        <DataTable
            data={rows}
            columns={columns}
            getRowKey={(r) => r.worker_id}
            searchableText={(r) =>
                `${r.worker_name} ${r.worker_code} ${r.job_type} ${r.division_code} ${r.blocks.join(' ')} ${r.weighers.join(' ')}`
            }
            searchPlaceholder="Cari nama / kode pekerja / blok / penimbang..."
            emptyMessage="Belum ada data hasil kerja pekerja pada rentang filter ini."
        />
    );
}
