import { useMemo, useState } from 'react';
import { Check, ChevronsUpDown } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/Components/ui/popover';
import { formatCurrency, formatOunces } from '@/lib/format';
import { matches } from '@/lib/search';

// Un catalogo grande dentro de un popover se vuelve inmanejable de scrollear y
// lento de renderizar. Quien tenga que ver mas de 50 coincidencias necesita
// escribir dos letras mas, no una lista mas larga.
const MAX_RESULTS = 50;

export default function PerfumeCombobox({ id, perfumes, value, onChange }) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');

    const selected = perfumes.find((p) => String(p.id) === value) ?? null;

    const results = useMemo(() => {
        const q = query.trim();
        const pool = q === ''
            ? perfumes
            // El codigo es el uuid, que es lo que muestran los movimientos y lo
            // que queda impreso: buscar por el tiene que funcionar igual que
            // buscar por nombre.
            : perfumes.filter((p) => matches(p.name, q) || matches(p.uuid, q));
        return pool.slice(0, MAX_RESULTS);
    }, [perfumes, query]);

    const choose = (perfume) => {
        onChange(String(perfume.id));
        setQuery('');
        setOpen(false);
    };

    return (
        <Popover open={open} onOpenChange={(next) => { setOpen(next); if (!next) setQuery(''); }}>
            <PopoverTrigger asChild>
                <Button
                    id={id}
                    type="button" variant="outline" role="combobox" aria-expanded={open}
                    aria-label={selected ? `Extracto: ${selected.name}` : 'Extracto'}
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
                        autoFocus value={query} placeholder="Nombre o código…" aria-label="Buscar extracto"
                        onChange={(e) => setQuery(e.target.value)}
                    />
                </div>

                {results.length === 0 ? (
                    <p className="p-4 text-center text-sm text-muted-foreground">Ningún extracto coincide.</p>
                ) : (
                    <ul role="listbox" className="max-h-72 overflow-y-auto p-1">
                        {results.map((perfume) => {
                            const isSelected = String(perfume.id) === value;
                            return (
                                <li key={perfume.id}>
                                    <button
                                        type="button" role="option" aria-selected={isSelected}
                                        className="flex w-full items-start gap-2 rounded-sm px-2 py-2 text-left text-sm hover:bg-accent focus:bg-accent focus:outline-none"
                                        onClick={() => choose(perfume)}
                                    >
                                        <Check className={`mt-0.5 size-4 shrink-0 ${isSelected ? 'opacity-100' : 'opacity-0'}`} />
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate font-medium">{perfume.name}</span>
                                            <span className="block truncate text-xs text-muted-foreground">
                                                {perfume.category ?? 'Sin categoría'} · {formatCurrency(perfume.price_per_oz)}/oz · {formatOunces(perfume.quantity_oz)}
                                                {perfume.uuid && ` · ${perfume.uuid.slice(0, 8)}`}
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
