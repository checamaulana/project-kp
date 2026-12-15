import { router, usePage } from '@inertiajs/react';
import { FileSpreadsheet } from 'lucide-react';
import AppLayout from '@/components/common/AppLayout';
import { PageHeader } from '@/components/common/PageHeader';
import { Pagination, type PaginationLink } from '@/components/common/Pagination';
import { Button, ButtonAnchor } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { formatTanggalWaktu } from '@/lib/format';
import { disposisi } from '@/routes/rekap';
import { exportMethod as exportDisposisi } from '@/routes/rekap/disposisi';
import type { AuthCan } from '@/types';

type DisposisiStatus = 'pending' | 'selesai';
type DisposisiAksi = 'di_disposisi' | 'di_arsipkan';

interface DisposisiRow {
    id: number;
    aksi: DisposisiAksi;
    status: DisposisiStatus;
    created_at: string;
    selesai_at: string | null;
    isi: string;
    surat_masuk: { nomor_surat: string; perihal: string } | null;
    dari_user: { name: string } | null;
    kepada_user: { name: string } | null;
    kepada_unit: { nama: string } | null;
}

interface Props {
    data: {
        data: DisposisiRow[];
        current_page: number;
        last_page: number;
        total: number;
        per_page: number;
        links: PaginationLink[];
    };
    filters: { tahun?: number; status?: DisposisiStatus; per_page?: number };
}

const statusLabel: Record<DisposisiStatus, string> = {
    pending: 'Pending',
    selesai: 'Selesai',
};

const statusBadge: Record<DisposisiStatus, string> = {
    pending: 'bg-yellow-100 text-yellow-800',
    selesai: 'bg-green-100 text-green-800',
};

const aksiLabel: Record<DisposisiAksi, string> = {
    di_disposisi: 'Diteruskan',
    di_arsipkan: 'Diarsipkan',
};

export default function RekapDisposisi({ data, filters }: Props) {
    const { auth } = usePage<{ auth: { can: AuthCan } }>().props;

    const handleFilter = (e: React.FormEvent) => {
        e.preventDefault();
        const fd = new FormData(e.target as HTMLFormElement);
        router.get(
            disposisi.url(),
            {
                tahun: fd.get('tahun'),
                status: filters.status,
                per_page: filters.per_page,
            },
            { preserveState: true },
        );
    };

    const handleStatusChange = (value: string | null) => {
        router.get(
            disposisi.url(),
            {
                tahun: filters.tahun,
                status: value === 'semua' ? undefined : (value ?? undefined),
                per_page: filters.per_page,
            },
            { preserveState: true },
        );
    };

    const exportUrl = `${exportDisposisi.url()}?tahun=${filters.tahun ?? ''}${filters.status ? `&status=${filters.status}` : ''}`;

    return (
        <AppLayout>
            <PageHeader
                title="Rekap Disposisi"
                description={`Total: ${data.total} disposisi`}
                actions={
                    auth.can.export_rekap ? (
                        <ButtonAnchor href={exportUrl}>
                            <FileSpreadsheet className="icon-nav" />
                            Export Excel
                        </ButtonAnchor>
                    ) : undefined
                }
            />

            <form onSubmit={handleFilter} className="mb-4 flex flex-wrap items-center gap-2">
                <Input type="number" name="tahun" placeholder="Tahun" defaultValue={filters.tahun} className="max-w-[150px]" />
                <Select value={filters.status ?? 'semua'} onValueChange={handleStatusChange}>
                    <SelectTrigger className="w-[160px]">
                        <SelectValue placeholder="Semua Status" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="semua">Semua Status</SelectItem>
                        <SelectItem value="pending">Pending</SelectItem>
                        <SelectItem value="selesai">Selesai</SelectItem>
                    </SelectContent>
                </Select>
                <Button type="submit" variant="secondary">
                    Filter
                </Button>
            </form>

            <div className="overflow-hidden rounded-lg border bg-card">
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="bg-muted">
                            <tr>
                                <th className="p-3 text-left">No</th>
                                <th className="p-3 text-left">Tanggal</th>
                                <th className="p-3 text-left">Surat</th>
                                <th className="p-3 text-left">Dari</th>
                                <th className="p-3 text-left">Kepada</th>
                                <th className="p-3 text-left">Isi</th>
                                <th className="p-3 text-left">Aksi</th>
                                <th className="p-3 text-left">Status</th>
                                <th className="p-3 text-left">Selesai</th>
                            </tr>
                        </thead>
                        <tbody>
                            {data.data.length === 0 ? (
                                <tr>
                                    <td colSpan={9} className="p-8 text-center text-muted-foreground">
                                        Tidak ada data.
                                    </td>
                                </tr>
                            ) : (
                                data.data.map((d, idx) => (
                                    <tr key={d.id} className="border-t">
                                        <td className="p-3">{(data.current_page - 1) * data.per_page + idx + 1}</td>
                                        <td className="p-3 whitespace-nowrap">{formatTanggalWaktu(d.created_at)}</td>
                                        <td className="p-3">
                                            <div className="font-mono text-xs">{d.surat_masuk?.nomor_surat ?? '-'}</div>
                                            <div className="text-muted-foreground">{d.surat_masuk?.perihal ?? '-'}</div>
                                        </td>
                                        <td className="p-3">{d.dari_user?.name ?? '-'}</td>
                                        <td className="p-3">{d.kepada_user?.name ?? d.kepada_unit?.nama ?? '-'}</td>
                                        <td className="p-3">{d.isi}</td>
                                        <td className="p-3">{aksiLabel[d.aksi] ?? d.aksi}</td>
                                        <td className="p-3">
                                            <span className={`rounded px-2 py-1 text-xs ${statusBadge[d.status] ?? 'bg-muted'}`}>
                                                {statusLabel[d.status] ?? d.status}
                                            </span>
                                        </td>
                                        <td className="p-3 whitespace-nowrap">{formatTanggalWaktu(d.selesai_at)}</td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            <Pagination links={data.links} total={data.total} itemLabel="disposisi" />
        </AppLayout>
    );
}
