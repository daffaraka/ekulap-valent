import { DataTable } from '@/components/ekulap/DataTable';
import type { DataTableColumn } from '@/components/ekulap/dataTableUtils';
import { StatusBadge } from '@/components/ekulap/StatusBadge';
import type {
    RekapanWorkerDetailItem,
    RekapanWorkerRow,
} from '@/pages/rekapan/types';
import { formatDateOnly, formatKg, formatNumber } from '@/services/formatters';

type RekapanWorkerModalProps = {
    worker: RekapanWorkerRow | null;
    exportWorkerHref?: string;
    onClose: () => void;
};

const workerDetailColumns: DataTableColumn<RekapanWorkerDetailItem>[] = [
    {
        key: 'work_date',
        header: 'Tgl & Stasiun',
        cellClassName: 'whitespace-nowrap',
        sortValue: (i) => `${i.work_date} ${i.lot_number}`,
        render: (item) => (
            <>
                <div className="font-semibold text-[#102B26]">
                    {formatDateOnly(item.work_date)}
                </div>
                <div className="text-[11px] text-[#5A6C68]">
                    {item.lot_number} · {item.harvest_type}
                </div>
            </>
        ),
    },
    {
        key: 'location',
        header: 'Blok / Titik TPH',
        sortValue: (i) => `${i.block_code} ${i.tph_code}`,
        render: (item) => (
            <>
                <div className="font-medium text-[#102B26]">
                    {item.division_code} · Blok {item.block_code}
                </div>
                <div className="text-[11px] text-[#5A6C68]">
                    {item.tph_code} ({item.tph_count} TPH)
                </div>
            </>
        ),
    },
    {
        key: 'weigher',
        header: 'Penimbang & Tim',
        sortValue: (i) => i.weigher_name,
        render: (item) => (
            <>
                <div className="text-[#102B26]">{item.weigher_name}</div>
                <div className="text-[11px] text-[#5A6C68]">
                    {item.team_size > 1
                        ? `Tim ${item.team_size} org (${item.team_mates})`
                        : 'Mandiri (1 org)'}
                </div>
            </>
        ),
    },
    {
        key: 'weight',
        header: 'Karung & Netto',
        cellClassName: 'whitespace-nowrap',
        sortValue: (i) => i.net_weight_kg,
        render: (item) => (
            <>
                <div className="font-semibold text-[#102B26]">
                    {formatNumber(item.sack_count)} Krg
                </div>
                <div className="text-[11px] font-semibold text-[#1C5143]">
                    {formatKg(item.net_weight_kg)}
                </div>
            </>
        ),
    },
    {
        key: 'status',
        header: 'Status Angkut',
        cellClassName: 'whitespace-nowrap',
        sortValue: (i) => i.transport_status,
        render: (item) => <StatusBadge status={item.transport_status} />,
    },
];

export function RekapanWorkerModal({
    worker,
    exportWorkerHref,
    onClose,
}: RekapanWorkerModalProps) {
    if (!worker) {
        return null;
    }

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div className="flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
                <div className="flex items-start justify-between border-b border-[#102B26]/10 px-5 py-4">
                    <div>
                        <h3 className="text-base font-semibold text-[#102B26]">
                            Rincian Hasil Kerja — {worker.worker_name} (
                            {worker.worker_code})
                        </h3>
                        <p className="mt-0.5 text-xs text-[#5A6C68]">
                            {worker.job_type} ·{' '}
                            {formatNumber(worker.work_days_count)} Hari ·{' '}
                            {formatNumber(worker.lot_count)} Stasiun ·{' '}
                            {formatNumber(worker.total_sacks)} Karung ·{' '}
                            {formatKg(worker.total_net_kg)}
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="rounded-md px-2.5 py-1 text-sm font-semibold text-[#5A6C68] hover:bg-[#F6F8F6] hover:text-[#102B26]"
                    >
                        ✕
                    </button>
                </div>

                <div className="overflow-y-auto p-4">
                    <DataTable
                        data={worker.records}
                        columns={workerDetailColumns}
                        getRowKey={(i) => `${i.worker_id}-${i.id}`}
                        searchableText={(i) =>
                            `${i.work_date} ${formatDateOnly(i.work_date)} ${i.lot_number} ${i.block_code} ${i.tph_code} ${i.weigher_name} ${i.team_mates}`
                        }
                        searchPlaceholder="Cari tanggal / stasiun / blok / penimbang..."
                        defaultPageSize={10}
                    />
                </div>

                <div className="flex flex-wrap items-center justify-between gap-2 border-t border-[#102B26]/10 px-5 py-3">
                    {exportWorkerHref ? (
                        <a
                            href={exportWorkerHref}
                            className="inline-flex min-h-10 items-center rounded-md border border-[#1C5143] px-4 text-xs font-semibold text-[#1C5143] hover:bg-[#E8F1EC]"
                        >
                            Ekspor Excel Pekerja Ini (.xlsx)
                        </a>
                    ) : (
                        <span />
                    )}
                    <button
                        type="button"
                        onClick={onClose}
                        className="min-h-10 rounded-md bg-[#1C5143] px-4 text-xs font-semibold text-white hover:bg-[#102B26]"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    );
}
