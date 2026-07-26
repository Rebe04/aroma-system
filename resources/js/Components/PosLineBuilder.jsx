import { useMemo, useState } from 'react';
import { Plus } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { formatCurrency, formatMl, formatOunces, mlToOz } from '@/lib/format';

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
        onAdd({ id: `${Date.now()}-${Math.round(oz * 100)}`, container, perfume, ounces: oz, drops: nDrops, lineTotal });
        setPerfumeId(''); setOunces(''); setDrops('0'); setSearch('');
    };

    return (
        <div className="space-y-4">
            <div className="space-y-2">
                <Label htmlFor="pos-container">Envase</Label>
                <Select value={containerId} onValueChange={chooseContainer}>
                    <SelectTrigger id="pos-container"><SelectValue placeholder="Elegí un envase" /></SelectTrigger>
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
                    <SelectTrigger><SelectValue placeholder="Elegí un extracto" /></SelectTrigger>
                    <SelectContent>
                        {filteredPerfumes.map((p) => (
                            <SelectItem key={p.id} value={String(p.id)}>
                                {p.name} · {formatCurrency(p.price_per_oz)}/oz · {formatOunces(p.quantity_oz)}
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
