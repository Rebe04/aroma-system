import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';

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

export default function Edit({ settings, alcoholOptions, pheromoneOptions, logoUrl }) {
    const form = useForm({
        pheromone_price_per_drop: settings.pheromone_price_per_drop ?? '0',
        alcohol_supply_id: settings.alcohol_supply_id ?? '',
        pheromone_supply_id: settings.pheromone_supply_id ?? '',
        business_name: settings.business_name ?? '',
        business_nit: settings.business_nit ?? '',
        show_earnings_widget: settings.show_earnings_widget ?? true,
        logo: null,
        remove_logo: false,
    });

    const { data, setData, processing, errors } = form;

    const submit = (e) => {
        e.preventDefault();
        // transform() no devuelve el formulario, asi que se configura aparte
        // del envio. La ruta es PATCH, pero el logo obliga a mandar
        // multipart, y eso solo viaja por POST con el metodo suplantado.
        form.transform((payload) => ({ ...payload, _method: 'patch' }));

        form.post(route('settings.update'), { preserveScroll: true, forceFormData: true });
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
            <form onSubmit={submit} className="space-y-6">
                <Card className="rounded-lg">
                    <CardHeader><CardTitle>Datos del negocio</CardTitle></CardHeader>
                    <CardContent className="space-y-6">
                        <Field
                            id="business_name"
                            label="Nombre del negocio"
                            error={errors.business_name}
                            hint="Encabeza los desprendibles de pago y los informes."
                        >
                            <Input
                                id="business_name"
                                value={data.business_name}
                                maxLength={100}
                                onChange={(e) => setData('business_name', e.target.value)}
                            />
                        </Field>

                        <Field id="business_nit" label="NIT" error={errors.business_nit}>
                            <Input
                                id="business_nit"
                                value={data.business_nit}
                                maxLength={30}
                                onChange={(e) => setData('business_nit', e.target.value)}
                            />
                        </Field>

                        <Field
                            id="logo"
                            label="Logo"
                            error={errors.logo}
                            hint="JPG o PNG, máximo 1 MB. No se admite WebP porque el generador de PDF no sabe leerlo."
                        >
                            <div className="flex flex-wrap items-center gap-3">
                                {logoUrl && !data.remove_logo && (
                                    <img src={logoUrl} alt="Logo del negocio" className="size-14 rounded border object-contain" />
                                )}
                                <Input
                                    id="logo"
                                    type="file"
                                    accept="image/jpeg,image/png"
                                    className="max-w-xs"
                                    onChange={(e) => setData('logo', e.target.files[0] ?? null)}
                                />
                                {logoUrl && (
                                    <label className="flex items-center gap-2 text-sm text-muted-foreground">
                                        <input
                                            type="checkbox"
                                            checked={data.remove_logo}
                                            onChange={(e) => setData('remove_logo', e.target.checked)}
                                        />
                                        Quitar logo
                                    </label>
                                )}
                            </div>
                        </Field>

                        <div className="flex items-center justify-between gap-4 rounded-lg border p-4">
                            <div className="space-y-1">
                                <Label htmlFor="show_earnings_widget">Mostrar el widget de ganancias a los vendedores</Label>
                                <p className="text-xs text-muted-foreground">
                                    Apagarlo lo oculta para todos. Cada vendedor tiene además su propio
                                    interruptor en su esquema de pago. El historial de pagos recibidos se
                                    les sigue mostrando siempre.
                                </p>
                            </div>
                            <Switch
                                id="show_earnings_widget"
                                checked={data.show_earnings_widget}
                                onCheckedChange={(checked) => setData('show_earnings_widget', checked)}
                            />
                        </div>
                    </CardContent>
                </Card>

                <Card className="rounded-lg">
                    <CardContent className="p-6 space-y-6">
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
                                    <SelectValue placeholder="Elige una opción" />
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
                                    <SelectValue placeholder="Elige una opción" />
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
                    </CardContent>
                </Card>
            </form>
        </AppLayout>
    );
}
