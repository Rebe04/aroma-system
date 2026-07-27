import { router } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

export default function LogFilters({ routeName, only, filters, today, selects, errors = {} }) {
    const navigate = (overrides) =>
        router.get(route(routeName), { ...filters, ...overrides, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only });

    const val = (v) => (v ? String(v) : 'todos');

    return (
        <div className="flex flex-wrap items-end gap-3">
            {selects.map((s) => (
                <Select key={s.key} value={val(filters[s.key])} onValueChange={(v) => navigate({ [s.key]: v === 'todos' ? null : v })}>
                    <SelectTrigger className="w-52" aria-label={s.label}><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="todos">{s.allLabel}</SelectItem>
                        {s.options.map((o) => <SelectItem key={o.id} value={String(o.id)}>{o.name}</SelectItem>)}
                    </SelectContent>
                </Select>
            ))}

            <div className="space-y-1">
                <Label htmlFor="filter-from" className="text-xs text-muted-foreground">Desde</Label>
                <Input id="filter-from" type="date" className="w-40" value={filters.from ?? ''} aria-invalid={Boolean(errors.from)} onChange={(e) => navigate({ from: e.target.value || null })} />
                {errors.from && <p role="alert" className="text-sm text-danger">{errors.from}</p>}
            </div>

            <div className="space-y-1">
                <Label htmlFor="filter-to" className="text-xs text-muted-foreground">Hasta</Label>
                <Input id="filter-to" type="date" className="w-40" value={filters.to ?? ''} aria-invalid={Boolean(errors.to)} onChange={(e) => navigate({ to: e.target.value || null })} />
                {errors.to && <p role="alert" className="text-sm text-danger">{errors.to}</p>}
            </div>

            {/* Un dia exacto se consigue poniendo la misma fecha en los dos
                campos; este boton lo hace de una para el caso mas comun. */}
            <Button type="button" variant="outline" onClick={() => navigate({ from: today, to: today })}>
                <CalendarDays className="size-4" />Hoy
            </Button>
        </div>
    );
}
