import { Head } from '@inertiajs/react';

export default function GuestLayout({ title, children }) {
    return (
        <div className="grid min-h-dvh place-items-center bg-background p-6">
            <Head title={title} />
            <div className="w-full max-w-md">{children}</div>
        </div>
    );
}
