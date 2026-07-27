import { useMemo, useState } from 'react';
import { Plus } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { formatCurrency, formatMl, formatOunces, mlToOz, round2 } from '@/lib/format';

export default function PosLineBuilder({ containers, perfumes, pheromonePricePerDrop, onAdd }) {
    const [containerId, setContainerId] = useState('');
    const [perfumeId, setPerfumeId] = useState('');
    const [ounces, setOunces] = useState('');
    const [drops, setDrops] = useState('0');
    const [search, setSearch] = useState('');

    const container = containers.find((c) => String(c.id) === containerId) ?? null;
    const perfume = perfumes.find((p) => String(p.id) === perfumeId) ?? null;

    const filteredPerfumes = useMemo(
        () => perfumes.filter((p) => p.name.toLowerCase().includes(search.trim().toLowerCase())),
        [perfumes, search],
    );

    const chooseContainer = (value) => {
        setContainerId(value);
        const c = containers.find((x) => String(x.id) === value);
        if (c && !ounces) {
            setOunces(mlToOz(c.capacity_ml).toFixed(2));
        }
    };

    const oz = Number(ounces) || 0;
    const nDrops = Number(drops) || 0;
    const lineTotal = perfume ? oz * Number(perfume.price_per_oz ?? 0) + Number(container?.price ?? 0) + nDrops * Number(pheromonePricePerDrop) : 0;
    const canAdd = container && perfume && oz > 0;

    const add = () => {
        if (!canAdd) return;
        // Coerce at the point of entry: the native step="0.01"/step="1" only
        // constrains a real form submit, and Agregar is a plain button, so a
        // typed "1.125" or "2.5" drops would otherwise reach the cart looking
        // fine and only fail server-side validation (decimal:0,2 / integer)
        // with no recourse for the cashier.
        const roundedOz = Number(oz.toFixed(2));
        const wholeDrops = Math.trunc(nDrops);
        // Redondeado aqui, no solo al sumar el carrito: price_per_oz es
        // decimal(12,2), asi que una linea puede dar en crudo 30000.015.
        // RegisterSale redondea cada line_total antes de sumarlos, asi que si
        // el carrito no hace lo mismo por linea, dos lineas asi dan un
        // subtotal de cliente que difiere del subtotal del servidor por un
        // centavo — y el monto precargado en PosPaymentDialog queda rechazado
        // sin que el cajero tenga forma de corregirlo a mano.
        const total = perfume
            ? round2(roundedOz * Number(perfume.price_per_oz ?? 0) + Number(container?.price ?? 0) + wholeDrops * Number(pheromonePricePerDrop))
            : 0;
        // crypto.randomUUID only exists in a secure context, and this POS is
        // expected to run over plain http on the shop's LAN — there it would be
        // undefined and throw, disabling the cart entirely. The fallback keeps
        // ids unique enough for a client-side cart: onRemove filters by
        // equality, so two lines added in the same millisecond must not collide.
        const lineId = crypto.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`;
        onAdd({ id: lineId, container, perfume, ounces: roundedOz, drops: wholeDrops, lineTotal: total });
        setPerfumeId('');
        // Re-prefill from the still-selected container instead of clearing
        // to '' — chooseContainer only re-runs on a Select value *change*, so
        // without this the prefill only ever worked for the first line after
        // picking a container (e.g. two different extracts in the same 100ml
        // bottle would leave Onzas empty and Agregar disabled on the second).
        setOunces(container ? mlToOz(container.capacity_ml).toFixed(2) : '');
        setDrops('0'); setSearch('');
    };

    return (
        <div className="space-y-4">
            <div className="space-y-2">
                <Label htmlFor="pos-container">Envase</Label>
                <Select value={containerId} onValueChange={chooseContainer}>
                    <SelectTrigger id="pos-container"><SelectValue placeholder="Elige un envase" /></SelectTrigger>
                    <SelectContent>
                        {containers.map((c) => (
                            <SelectItem key={c.id} value={String(c.id)}>
                                {c.name} · {formatMl(c.capacity_ml)}{c.price > 0 ? ` · ${formatCurrency(c.price)}` : ''}{c.quantity <= 0 ? ' · sin stock' : ` · ${c.quantity} u`}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>

            <div className="space-y-2">
                <Label htmlFor="pos-search">Extracto</Label>
                <Input id="pos-search" value={search} placeholder="Buscar extracto…" onChange={(e) => setSearch(e.target.value)} />
                <Select value={perfumeId} onValueChange={setPerfumeId}>
                    <SelectTrigger id="pos-perfume" aria-label="Extracto"><SelectValue placeholder="Elige un extracto" /></SelectTrigger>
                    <SelectContent>
                        {filteredPerfumes.map((p) => (
                            <SelectItem key={p.id} value={String(p.id)}>
                                {p.name} · {p.category ?? 'Sin categoría'} · {formatCurrency(p.price_per_oz)}/oz · {formatOunces(p.quantity_oz)}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>

            <div className="grid grid-cols-2 gap-4">
                <div className="space-y-2">
                    <Label htmlFor="pos-ounces">Onzas</Label>
                    <Input id="pos-ounces" type="number" step="0.01" min="0.01" inputMode="decimal" value={ounces} onChange={(e) => setOunces(e.target.value)} />
                </div>
                <div className="space-y-2">
                    <Label htmlFor="pos-drops">Feromonas (gotas)</Label>
                    <Input id="pos-drops" type="number" step="1" min="0" inputMode="numeric" value={drops} onChange={(e) => setDrops(e.target.value)} />
                </div>
            </div>

            <div className="flex items-center justify-between rounded-lg bg-muted/50 px-4 py-3">
                <span className="text-sm text-muted-foreground">Total de la línea</span>
                <span className="text-lg font-semibold tabular-nums">{formatCurrency(lineTotal)}</span>
            </div>

            <Button type="button" className="w-full" disabled={!canAdd} onClick={add}>
                <Plus className="size-4" />Agregar al carrito
            </Button>
        </div>
    );
}
