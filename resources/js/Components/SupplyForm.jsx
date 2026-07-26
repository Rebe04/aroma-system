import { Loader2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import SupplyImage from '@/Components/SupplyImage';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';

const CONTAINER = 'envase';

function Field({ id, label, error, hint, children }) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            {error && <p role="alert" className="text-sm text-danger">{error}</p>}
        </div>
    );
}

export default function SupplyForm({ form, onSubmit, submitLabel, typeOptions, unitOptions, currentImageUrl = null, footer = null }) {
    const { data, setData, processing, errors } = form;
    const [preview, setPreview] = useState(null);
    const isContainer = data.type === CONTAINER;

    // Switching away from envase must not leave capacity_ml/price/image
    // populated: they'd still be submitted even though the fields are
    // hidden, so a stray image could attach to e.g. an Alcohol supply and
    // later render in a thumbnail column meant for envases.
    const chooseType = (value) => {
        setData((current) => ({
            ...current,
            type: value,
            ...(value !== CONTAINER ? { capacity_ml: '', price: '', image: null } : {}),
        }));
    };

    useEffect(() => {
        if (!data.image) {
            setPreview(null);
            return;
        }
        const url = URL.createObjectURL(data.image);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [data.image]);

    return (
        <form onSubmit={onSubmit} className="space-y-6">
            <div className="grid gap-6 sm:grid-cols-2">
                <Field id="type" label="Tipo" error={errors.type}>
                    <Select value={data.type} onValueChange={chooseType}>
                        <SelectTrigger id="type" aria-invalid={Boolean(errors.type)}><SelectValue placeholder="Elegí un tipo" /></SelectTrigger>
                        <SelectContent>
                            {typeOptions.map((o) => <SelectItem key={o.value} value={o.value}>{o.label}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </Field>

                <Field id="unit" label="Unidad" error={errors.unit}>
                    <Select value={data.unit} onValueChange={(v) => setData('unit', v)}>
                        <SelectTrigger id="unit" aria-invalid={Boolean(errors.unit)}><SelectValue placeholder="Elegí una unidad" /></SelectTrigger>
                        <SelectContent>
                            {unitOptions.map((o) => <SelectItem key={o.value} value={o.value}>{o.label}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </Field>
            </div>

            <Field id="name" label="Nombre" error={errors.name}>
                <Input id="name" value={data.name} required aria-invalid={Boolean(errors.name)} onChange={(e) => setData('name', e.target.value)} />
            </Field>

            {isContainer && (
                <div className="space-y-6 rounded-lg border border-border/60 bg-muted/40 p-4">
                    <p className="text-sm font-medium">Datos del envase</p>
                    <div className="grid gap-6 sm:grid-cols-2">
                        <Field id="capacity_ml" label="Capacidad (ml)" error={errors.capacity_ml} hint="Se usa para calcular el relleno de alcohol.">
                            <Input id="capacity_ml" type="number" min="1" step="1" inputMode="numeric" value={data.capacity_ml} aria-invalid={Boolean(errors.capacity_ml)} onChange={(e) => setData('capacity_ml', e.target.value)} />
                        </Field>
                        <Field id="price" label="Precio" error={errors.price} hint="0 = sin cargo (se cobra solo la loción).">
                            <Input id="price" type="number" min="0" step="0.01" inputMode="decimal" value={data.price} aria-invalid={Boolean(errors.price)} onChange={(e) => setData('price', e.target.value)} />
                        </Field>
                    </div>
                    <Field id="image" label="Imagen" error={errors.image} hint="JPG, PNG o WEBP hasta 2 MB.">
                        <div className="flex items-center gap-3">
                            <SupplyImage url={preview ?? currentImageUrl} alt={data.name} className="size-16" />
                            <Input id="image" type="file" accept="image/jpeg,image/png,image/webp" onChange={(e) => setData('image', e.target.files?.[0] ?? null)} />
                        </div>
                    </Field>
                </div>
            )}

            <div className="flex items-center gap-3">
                <Switch id="is_active" checked={data.is_active} onCheckedChange={(v) => setData('is_active', v)} />
                <Label htmlFor="is_active" className="font-normal">Insumo activo</Label>
            </div>

            <div className="flex flex-wrap items-center gap-3">
                <Button type="submit" disabled={processing}>
                    {processing && <Loader2 className="size-4 animate-spin" />}
                    {submitLabel}
                </Button>
                {footer}
            </div>
        </form>
    );
}
