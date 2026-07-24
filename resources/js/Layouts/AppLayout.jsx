import { Head, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import { SidebarInset, SidebarProvider } from '@/Components/ui/sidebar';
import AppSidebar from '@/Components/AppSidebar';
import AppTopbar from '@/Components/AppTopbar';

export default function AppLayout({ title, breadcrumbs = [], children }) {
    const { flash } = usePage().props;

    // Laravel talks to the interface through the session flash bag.
    useEffect(() => {
        if (flash?.success) {
            toast.success(flash.success);
        }

        if (flash?.error) {
            toast.error(flash.error);
        }
    }, [flash]);

    return (
        <SidebarProvider>
            <Head title={title} />
            <AppSidebar />
            <SidebarInset>
                <AppTopbar title={title} breadcrumbs={breadcrumbs} />
                <main className="flex-1 space-y-6 p-4 sm:p-6">{children}</main>
            </SidebarInset>
        </SidebarProvider>
    );
}
