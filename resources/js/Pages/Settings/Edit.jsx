import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';

function Field({ id, label, error, children, hint = null }) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && !error && <p className="text-xs text-muted-foreground">{hint}</p>}
            {error && (
                <p role="alert" className="text-sm text-danger">
                    {error}
                </p>
            )}
        </div>
    );
}

export default function Edit({ settings, alcoholOptions, pheromoneOptions }) {
    const form = useForm({
        pheromone_price_per_drop: settings.pheromone_price_per_drop ?? '0',
        alcohol_supply_id: settings.alcohol_supply_id ?? '',
        pheromone_supply_id: settings.pheromone_supply_id ?? '',
    });

    const { data, setData, processing, errors } = form;

    const submit = (e) => {
        e.preventDefault();
        form.patch(route('settings.update'), { preserveScroll: true });
    };

    return (
        <AppLayout
            title="Ajustes"
            breadcrumbs={[
                { label: 'Administración' },
                { label: 'Ajustes' },
            ]}
        >
            <PageHeader title="Ajustes" />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <form onSubmit={submit} className="space-y-6">
                        <Field
                            id="pheromone_price_per_drop"
                            label="Precio de feromonas por gota"
                            error={errors.pheromone_price_per_drop}
                            hint="Se suma por cada gota agregada a una loción."
                        >
                            <Input
                                id="pheromone_price_per_drop"
                                type="number"
                                step="0.01"
                                min="0"
                                inputMode="decimal"
                                value={data.pheromone_price_per_drop}
                                required
                                aria-invalid={Boolean(errors.pheromone_price_per_drop)}
                                onChange={(e) =>
                                    setData('pheromone_price_per_drop', e.target.value)
                                }
                            />
                        </Field>

                        <Field
                            id="alcohol_supply_id"
                            label="Alcohol de relleno"
                            error={errors.alcohol_supply_id}
                            hint="El sistema descuenta este insumo para completar cada envase."
                        >
                            <Select
                                value={
                                    data.alcohol_supply_id
                                        ? String(data.alcohol_supply_id)
                                        : 'none'
                                }
                                onValueChange={(value) =>
                                    setData(
                                        'alcohol_supply_id',
                                        value === 'none' ? '' : value
                                    )
                                }
                            >
                                <SelectTrigger
                                    id="alcohol_supply_id"
                                    aria-invalid={Boolean(
                                        errors.alcohol_supply_id
                                    )}
                                >
                                    <SelectValue placeholder="Elegí una opción" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">
                                        — Ninguno —
                                    </SelectItem>
                                    {alcoholOptions.map((option) => (
                                        <SelectItem
                                            key={option.value}
                                            value={String(option.value)}
                                        >
                                            {option.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>

                        <Field
                            id="pheromone_supply_id"
                            label="Feromona de consumo"
                            error={errors.pheromone_supply_id}
                            hint="El sistema descuenta este insumo para completar cada envase."
                        >
                            <Select
                                value={
                                    data.pheromone_supply_id
                                        ? String(data.pheromone_supply_id)
                                        : 'none'
                                }
                                onValueChange={(value) =>
                                    setData(
                                        'pheromone_supply_id',
                                        value === 'none' ? '' : value
                                    )
                                }
                            >
                                <SelectTrigger
                                    id="pheromone_supply_id"
                                    aria-invalid={Boolean(
                                        errors.pheromone_supply_id
                                    )}
                                >
                                    <SelectValue placeholder="Elegí una opción" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">
                                        — Ninguno —
                                    </SelectItem>
                                    {pheromoneOptions.map((option) => (
                                        <SelectItem
                                            key={option.value}
                                            value={String(option.value)}
                                        >
                                            {option.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>

                        <div className="flex flex-wrap items-center gap-3">
                            <Button type="submit" disabled={processing}>
                                {processing && (
                                    <Loader2 className="size-4 animate-spin" />
                                )}
                                Guardar ajustes
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </AppLayout>
    );
}
