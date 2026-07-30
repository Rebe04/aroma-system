import { Link } from '@inertiajs/react';

const TABS = [
    { key: 'extractos', label: 'Extractos', route: 'inventory.index' },
    { key: 'insumos', label: 'Insumos', route: 'supply-inventory.index' },
    { key: 'productos', label: 'Productos', route: 'product-inventory.index' },
];

export default function StockTabs({ active, branchId }) {
    return (
        <div className="inline-flex rounded-lg border border-border/60 bg-muted/40 p-1" role="tablist">
            {TABS.map((t) => (
                <Link
                    key={t.key}
                    href={route(t.route, branchId ? { branch: branchId } : {})}
                    role="tab"
                    aria-selected={active === t.key}
                    className={`rounded-md px-4 py-1.5 text-sm font-medium transition ${active === t.key ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'}`}
                >
                    {t.label}
                </Link>
            ))}
        </div>
    );
}
