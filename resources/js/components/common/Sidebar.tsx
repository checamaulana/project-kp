import { Link, usePage } from '@inertiajs/react';
import { LayoutDashboard, FileInput, FileOutput, Inbox, Wrench, HelpCircle, Bell, BarChart3, Settings, Building2, ScrollText } from 'lucide-react';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as auditLogsIndex } from '@/routes/admin/audit-logs';
import { index as adminUnitsIndex } from '@/routes/admin/units';
import { index as adminUsersIndex } from '@/routes/admin/users';
import { index as disposisiIndex } from '@/routes/disposisi';
import { index as helpdeskIndex, create as helpdeskCreate } from '@/routes/helpdesk';
import { index as notificationsIndex } from '@/routes/notifications';
import { index as rekapIndex } from '@/routes/rekap';
import { index as suratKeluarIndex } from '@/routes/surat-keluar';
import { index as suratMasukIndex } from '@/routes/surat-masuk';
import type { User } from '@/types';

interface NavItem {
    href: string;
    label: string;
    icon: React.ComponentType<{ className?: string }>;
    roles?: string[];
}

interface NavSection {
    label?: string;
    items: NavItem[];
}

const navSections: NavSection[] = [
    {
        items: [{ href: dashboard.url(), label: 'Dashboard', icon: LayoutDashboard }],
    },
    {
        label: 'Surat & Disposisi',
        items: [
            { href: suratMasukIndex.url(), label: 'Surat Masuk', icon: FileInput },
            { href: suratKeluarIndex.url(), label: 'Surat Keluar', icon: FileOutput },
            { href: disposisiIndex.url(), label: 'Disposisi', icon: Inbox },
        ],
    },
    {
        label: 'Operasional IT',
        items: [
            { href: helpdeskIndex.url(), label: 'IT Helpdesk', icon: Wrench },
            { href: helpdeskCreate.url(), label: 'Lapor Kendala', icon: HelpCircle },
        ],
    },
    {
        label: 'Laporan',
        items: [
            { href: notificationsIndex.url(), label: 'Notifikasi', icon: Bell },
            {
                href: rekapIndex.url(),
                label: 'Rekap & Laporan',
                icon: BarChart3,
                roles: ['superadmin', 'admin_tu', 'kepala_unit'],
            },
        ],
    },
    {
        label: 'Sistem',
        items: [
            { href: adminUsersIndex.url(), label: 'Manajemen User', icon: Settings, roles: ['superadmin'] },
            { href: adminUnitsIndex.url(), label: 'Manajemen Unit', icon: Building2, roles: ['superadmin'] },
            { href: auditLogsIndex.url(), label: 'Audit Log', icon: ScrollText, roles: ['superadmin'] },
        ],
    },
];

interface SidebarProps {
    currentPath?: string;
    className?: string;
    onNavigate?: () => void;
}

export function Sidebar({ currentPath, className, onNavigate }: SidebarProps) {
    const { props, url } = usePage<{ auth?: { user?: User } }>();
    const user = props.auth?.user;
    const path = currentPath ?? url.split('?')[0].split('#')[0];

    if (!user) {
        return <aside className={cn('flex h-screen w-64 shrink-0 flex-col border-r border-[#E2E8E0] bg-white', className)} />;
    }

    const matchesPath = (href: string) => {
        if (href === dashboard.url()) return path === dashboard.url();
        return path === href || path.startsWith(href + '/');
    };

    const visibleSections = navSections
        .map((section) => ({
            ...section,
            items: section.items.filter((item) => !item.roles || item.roles.includes(user.role)),
        }))
        .filter((section) => section.items.length > 0);

    const activeHref = visibleSections
        .flatMap((section) => section.items)
        .map((item) => item.href)
        .filter(matchesPath)
        .sort((a, b) => b.length - a.length)[0];

    const isActive = (href: string) => href === activeHref;

    return (
        <aside className={cn('flex h-screen w-64 shrink-0 flex-col border-r border-[#E2E8E0] bg-white', className)}>
            {/* Hospital Logo */}
            <div className="flex items-center gap-3 border-b border-[#E2E8E0] px-5 py-4 pr-12">
                <div className="min-w-0 flex-1">
                    <div className="truncate text-sm font-semibold text-[#17201A]">RSGM Unimus</div>
                    <div className="truncate text-xs text-muted-foreground">Sistem Manajemen Surat</div>
                </div>
            </div>

            {/* Navigation */}
            <nav className="flex-1 overflow-y-auto px-3 py-3">
                {visibleSections.map((section, idx) => (
                    <div key={idx} className="mb-1">
                        {section.label && <div className="nav-section-label">{section.label}</div>}
                        <div className="space-y-0.5">
                            {section.items.map((item) => {
                                const Icon = item.icon;
                                const active = isActive(item.href);
                                return (
                                    <Link key={item.href} href={item.href} onClick={onNavigate} className={cn('nav-link', active && 'nav-link-active')}>
                                        <Icon className={cn('icon-nav', active ? 'text-[#166534]' : 'text-[#647067]')} />
                                        <span className="flex-1 truncate">{item.label}</span>
                                    </Link>
                                );
                            })}
                        </div>
                    </div>
                ))}
            </nav>
        </aside>
    );
}
