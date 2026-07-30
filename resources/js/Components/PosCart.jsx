import { Trash2, ShoppingCart } from 'lucide-react';
import EmptyState from '@/Components/EmptyState';
import { Button } from '@/Components/ui/button';
import { formatCurrency, formatOunces } from '@/lib/format';

export default function PosCart({ lines, onRemove, onCheckout, processing }) {
    const total = lines.reduce((sum, l) => sum + l.lineTotal, 0);

    if (lines.length === 0) {
        return <EmptyState icon={ShoppingCart} title="Carrito vacío" description="Agrega líneas desde el panel de la izquierda." />;
    }

    return (
        <div className="space-y-4">
            <ul className="divide-y divide-border/60">
                {lines.map((l) => (
                    <li key={l.id} className="flex items-start justify-between gap-3 py-3">
                        <div className="min-w-0">
                            {l.kind === 'product' ? (
                                <>
                                    <p className="truncate font-medium">{l.product.name}</p>
                                    <p className="text-xs text-muted-foreground">
                                        Producto · {l.quantity} u.{l.product.sku ? ` · ${l.product.sku}` : ''}
                                    </p>
                                </>
                            ) : (
                                <>
                                    <p className="truncate font-medium">{l.perfume.name}</p>
                                    <p className="text-xs text-muted-foreground">
                                        Decantado · {l.container.name} · {formatOunces(l.ounces)}{l.drops > 0 ? ` · ${l.drops} gotas` : ''}
                                    </p>
                                </>
                            )}
                        </div>
                        <div className="flex items-center gap-2">
                            <span className="tabular-nums font-medium">{formatCurrency(l.lineTotal)}</span>
                            <Button variant="ghost" size="icon" aria-label="Quitar línea" onClick={() => onRemove(l.id)}><Trash2 className="size-4" /></Button>
                        </div>
                    </li>
                ))}
            </ul>
            <div className="flex items-center justify-between border-t border-border/60 pt-4">
                <span className="text-sm text-muted-foreground">Total</span>
                <span className="text-2xl font-bold tabular-nums">{formatCurrency(total)}</span>
            </div>
            <Button type="button" className="w-full" size="lg" disabled={processing} onClick={onCheckout}>Cobrar</Button>
        </div>
    );
}
