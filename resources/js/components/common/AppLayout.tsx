import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Header } from '@/components/common/Header';
import { Sidebar } from '@/components/common/Sidebar';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet';

interface AppLayoutProps {
    children: React.ReactNode;
    title?: string;
    breadcrumb?: { label: string; href?: string }[];
}

export default function AppLayout({ children, title, breadcrumb }: AppLayoutProps) {
    const { url } = usePage();
    const [mobileNavOpen, setMobileNavOpen] = useState(false);

    useEffect(() => {
        setMobileNavOpen(false);
    }, [url]);

    return (
        <div className="flex min-h-screen bg-[#F7F9F7]">
            <Sidebar className="hidden lg:sticky lg:top-0 lg:flex" />

            <Sheet open={mobileNavOpen} onOpenChange={setMobileNavOpen}>
                <SheetContent side="left" className="w-72 max-w-[85vw] p-0 lg:hidden">
                    <SheetTitle className="sr-only">Menu navigasi</SheetTitle>
                    <SheetDescription className="sr-only">Navigasi utama aplikasi</SheetDescription>
                    <Sidebar
                        className="h-full w-full border-r-0"
                        onNavigate={() => setMobileNavOpen(false)}
                    />
                </SheetContent>
            </Sheet>

            <div className="flex min-w-0 flex-1 flex-col">
                <Header
                    title={title}
                    breadcrumb={breadcrumb}
                    onMenuClick={() => setMobileNavOpen(true)}
                />
                <main className="flex-1 px-4 py-4 sm:px-6 sm:py-6">{children}</main>
            </div>
        </div>
    );
}
