import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';

export default function Pagination({ meta }) {
    if (meta.last_page <= 1) {
        return null;
    }

    return (
        <nav
            aria-label="Paginación"
            className="flex flex-wrap items-center justify-between gap-3 border-t border-border px-6 py-3"
        >
            <p className="text-sm text-muted-foreground">
                Mostrando {meta.from}–{meta.to} de {meta.total}
            </p>

            <ul className="flex flex-wrap gap-1">
                {meta.links.map((link, index) => (
                    <li key={index}>
                        {link.url ? (
                            <Link
                                href={link.url}
                                preserveScroll
                                aria-current={link.active ? 'page' : undefined}
                                className={cn(
                                    'inline-flex h-8 min-w-8 items-center justify-center rounded-md px-2 text-sm',
                                    link.active
                                        ? 'bg-primary text-primary-foreground'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                                )}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ) : (
                            <span
                                className="inline-flex h-8 min-w-8 items-center justify-center px-2 text-sm text-muted-foreground opacity-50"
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        )}
                    </li>
                ))}
            </ul>
        </nav>
    );
}
