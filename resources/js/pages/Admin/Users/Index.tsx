import { router } from '@inertiajs/react';
import { Plus, Edit, Trash2, UserCheck, Search } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '@/components/common/AppLayout';
import { PageHeader } from '@/components/common/PageHeader';
import { Pagination, type PaginationLink } from '@/components/common/Pagination';
import { Button, ButtonLink } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { create, edit, pending, destroy as destroyUser, index } from '@/routes/admin/users';

interface UserItem {
    id: number;
    name: string;
    username: string;
    email: string;
    role: string;
    status: 'pending' | 'active' | 'rejected';
    unit: { nama: string; kode: string } | null;
}

interface Props {
    users: { data: UserItem[]; current_page: number; last_page: number; total: number; links: PaginationLink[] };
    filters: { search?: string };
    pendingCount: number;
}

const statusColor: Record<string, string> = {
    pending: 'bg-yellow-100 text-yellow-800',
    active: 'bg-green-100 text-green-800',
    rejected: 'bg-red-100 text-red-800',
};

const statusLabel: Record<string, string> = {
    pending: 'Pending',
    active: 'Active',
    rejected: 'Rejected',
};

const roleLabel: Record<string, string> = {
    superadmin: 'Superadmin',
    admin_tu: 'Admin TU',
    kepala_unit: 'Kepala Unit',
    staf: 'Staf',
};

export default function AdminUsersIndex({ users, filters, pendingCount }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const handleDelete = (id: number) => {
        if (confirm('Hapus user ini?')) {
            router.delete(destroyUser({ user: id }).url);
        }
    };

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(index.url(), { search: search || undefined }, { preserveState: true, replace: true });
    };

    return (
        <AppLayout>
            <PageHeader
                title="Manajemen User"
                description={`Total: ${users.total} user${pendingCount > 0 ? ` • ${pendingCount} pending` : ''}`}
                actions={
                    <>
                        {pendingCount > 0 && (
                            <ButtonLink href={pending.url()} variant="outline">
                                <UserCheck className="icon-nav" />
                                Pending ({pendingCount})
                            </ButtonLink>
                        )}
                        <ButtonLink href={create.url()}>
                            <Plus className="icon-nav" />
                            Tambah User
                        </ButtonLink>
                    </>
                }
            />

            <form onSubmit={handleSearch} className="mb-4 flex flex-wrap items-center gap-2">
                <div className="relative max-w-xs flex-1">
                    <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        type="text"
                        placeholder="Cari nama / username / email..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="pl-9"
                    />
                </div>
                <Button type="submit">Cari</Button>
            </form>

            <div className="overflow-hidden rounded-lg border bg-card">
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="bg-muted">
                            <tr>
                                <th className="p-3 text-left">Nama</th>
                                <th className="p-3 text-left">Username</th>
                                <th className="p-3 text-left">Email</th>
                                <th className="p-3 text-left">Unit</th>
                                <th className="p-3 text-left">Role</th>
                                <th className="p-3 text-left">Status</th>
                                <th className="p-3 text-left">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            {users.data.length === 0 ? (
                                <tr>
                                    <td colSpan={7} className="p-8 text-center text-muted-foreground">
                                        Tidak ada user.
                                    </td>
                                </tr>
                            ) : (
                                users.data.map((u) => (
                                    <tr key={u.id} className="border-t">
                                        <td className="p-3 font-medium">{u.name}</td>
                                        <td className="p-3">{u.username}</td>
                                        <td className="p-3">{u.email}</td>
                                        <td className="p-3 text-xs">{u.unit?.nama ?? '-'}</td>
                                        <td className="p-3 text-xs">{roleLabel[u.role]}</td>
                                        <td className="p-3">
                                            <span className={`rounded px-2 py-1 text-xs font-medium ${statusColor[u.status]}`}>
                                                {statusLabel[u.status] ?? u.status}
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            <div className="flex gap-1">
                                                <ButtonLink href={edit({ user: u.id }).url} size="icon" variant="ghost" aria-label="Edit">
                                                    <Edit className="icon-nav" />
                                                </ButtonLink>
                                                <Button size="icon" variant="ghost" onClick={() => handleDelete(u.id)}>
                                                    <Trash2 className="h-4 w-4 text-destructive" />
                                                </Button>
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
            <Pagination links={users.links} total={users.total} itemLabel="user" />
        </AppLayout>
    );
}
