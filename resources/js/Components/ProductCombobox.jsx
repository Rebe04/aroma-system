import { useMemo, useState } from 'react';
import { Check, ChevronsUpDown } from 'lucide-react';
import SupplyImage from '@/Components/SupplyImage';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { formatCurrency } from '@/lib/format';
import { matches } from '@/lib/search';

// Mismo tope que PerfumeCombobox: quien tenga que ver mas de 50 coincidencias
// necesita escribir dos letras mas, no una lista mas larga.
const MAX_RESULTS = 50;

export default function ProductCombobox({ id, products, value, onChange }) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');

    const selected = products.find((p) => String(p.id) === value) ?? null;

    const results = useMemo(() => {
        const q = query.trim();
        const pool = q === ''
            ? products
            // El SKU es el codigo que mira una persona y el que queda
            // impreso: buscar por el tiene que funcionar igual que por nombre.
            : products.filter((p) => matches(p.name, q) || matches(p.sku, q));
        return pool.slice(0, MAX_RESULTS);
    }, [products, query]);

    const choose = (product) => {
        onChange(String(product.id));
        setQuery('');
        setOpen(false);
    };

    return (
        <Popover open={open} onOpenChange={(next) => { setOpen(next); if (!next) setQuery(''); }}>
            <PopoverTrigger asChild>
                <Button
                    id={id}
                    type="button" variant="outline" role="combobox" aria-expanded={open}
                    aria-label={selected ? `Producto: ${selected.name}` : 'Producto'}
                    className="w-full justify-between font-normal"
                >
                    <span className={selected ? 'truncate' : 'truncate text-muted-foreground'}>
                        {selected ? selected.name : 'Busca por nombre o código'}
                    </span>
                    <ChevronsUpDown className="size-4 shrink-0 opacity-50" />
                </Button>
            </PopoverTrigger>

            <PopoverContent className="w-(--radix-popover-trigger-width) p-0">
                <div className="border-b p-2">
                    <Input
                        autoFocus value={query} placeholder="Nombre o código…" aria-label="Buscar producto"
                        onChange={(e) => setQuery(e.target.value)}
                    />
                </div>

                {results.length === 0 ? (
                    <p className="p-4 text-center text-sm text-muted-foreground">Ningún producto coincide.</p>
                ) : (
                    <ul role="listbox" className="max-h-72 overflow-y-auto p-1">
                        {results.map((product) => {
                            const isSelected = String(product.id) === value;
                            return (
                                <li key={product.id}>
                                    <button
                                        type="button" role="option" aria-selected={isSelected}
                                        className="flex w-full items-start gap-2 rounded-sm px-2 py-2 text-left text-sm hover:bg-accent focus:bg-accent focus:outline-none"
                                        onClick={() => choose(product)}
                                    >
                                        <Check className={`mt-0.5 size-4 shrink-0 ${isSelected ? 'opacity-100' : 'opacity-0'}`} />
                                        <SupplyImage url={product.image_url} alt={product.name} className="size-8 shrink-0" />
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate font-medium">{product.name}</span>
                                            <span className="block truncate text-xs text-muted-foreground">
                                                {product.type ?? 'Sin tipo'} · {formatCurrency(product.price)} · {product.quantity} u.
                                                {product.sku && ` · ${product.sku}`}
                                            </span>
                                        </span>
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </PopoverContent>
        </Popover>
    );
}
