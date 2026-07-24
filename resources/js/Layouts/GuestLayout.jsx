import { Head } from '@inertiajs/react';
import ThemeToggle from '@/Components/ThemeToggle';

export default function GuestLayout({ title, children }) {
    return (
        <div className="grid min-h-dvh lg:grid-cols-2">
            <Head title={title} />

            {/* Brand panel. Hidden below lg so the form owns small screens. */}
            <aside
                className="hidden flex-col justify-between p-10 text-white lg:flex"
                style={{ background: 'var(--brand-gradient)' }}
            >
                <span className="text-2xl font-bold">
                    Aroma<span className="opacity-70">.</span>
                </span>

                <div className="max-w-sm space-y-3">
                    <p className="text-3xl font-semibold leading-tight">
                        El sistema de tu perfumería, ordenado.
                    </p>
                    <p className="text-sm text-white/80">
                        Productos, ventas, stock y caja en un solo lugar.
                    </p>
                </div>

                <p className="text-xs text-white/60">
                    &copy; {new Date().getFullYear()} Aroma System
                </p>
            </aside>

            <main className="relative grid place-items-center bg-background p-6">
                <div className="absolute right-4 top-4">
                    <ThemeToggle />
                </div>

                <div className="w-full max-w-sm">{children}</div>
            </main>
        </div>
    );
}
