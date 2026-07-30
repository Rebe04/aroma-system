import { Loader2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import SupplyImage from '@/Components/SupplyImage';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';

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

export default function ProductForm({ form, onSubmit, submitLabel, typeOptions, currentImageUrl = null, footer = null }) {
    const { data, setData, processing, errors } = form;
    const [preview, setPreview] = useState(null);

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
            {/* Container query, no viewport: el sidebar de 17rem hace que sm:
                mienta sobre el ancho real de esta tarjeta. */}
            <div className="@container">
                <div className="grid gap-6 @md:grid-cols-2">
                    <Field id="name" label="Nombre" error={errors.name}>
                        <Input id="name" value={data.name} required autoFocus aria-invalid={Boolean(errors.name)} onChange={(e) => setData('name', e.target.value)} />
                    </Field>

                    <Field id="sku" label="Código o SKU" error={errors.sku} hint="Opcional. Se puede buscar por él en el POS.">
                        <Input id="sku" value={data.sku} aria-invalid={Boolean(errors.sku)} onChange={(e) => setData('sku', e.target.value)} />
                    </Field>
                </div>
            </div>

            <Field id="product_type_id" label="Tipo de producto" error={errors.product_type_id}>
                <Select value={data.product_type_id ? String(data.product_type_id) : ''} onValueChange={(v) => setData('product_type_id', v)}>
                    <SelectTrigger id="product_type_id" aria-invalid={Boolean(errors.product_type_id)}><SelectValue placeholder="Elige un tipo" /></SelectTrigger>
                    <SelectContent>
                        {typeOptions.map((o) => <SelectItem key={o.value} value={String(o.value)}>{o.label}</SelectItem>)}
                    </SelectContent>
                </Select>
            </Field>

            <Field id="description" label="Descripción" error={errors.description}>
                <Textarea id="description" rows={3} value={data.description} aria-invalid={Boolean(errors.description)} onChange={(e) => setData('description', e.target.value)} />
            </Field>

            <div className="@container">
                <div className="grid gap-6 @md:grid-cols-2">
                    <Field id="price" label="Precio" error={errors.price}>
                        <Input id="price" type="number" min="0" step="0.01" inputMode="decimal" value={data.price} required aria-invalid={Boolean(errors.price)} onChange={(e) => setData('price', e.target.value)} />
                    </Field>

                    <Field
                        id="commission_per_unit"
                        label="Comisión por unidad"
                        error={errors.commission_per_unit}
                        hint="Solo se le paga a vendedores con salario fijo. En comisión pura ya va dentro del porcentaje sobre las ventas. Deja 0 si este producto no comisiona."
                    >
                        <Input id="commission_per_unit" type="number" min="0" step="0.01" inputMode="decimal" value={data.commission_per_unit} required aria-invalid={Boolean(errors.commission_per_unit)} onChange={(e) => setData('commission_per_unit', e.target.value)} />
                    </Field>
                </div>
            </div>

            <Field id="image" label="Imagen" error={errors.image} hint="JPG, PNG o WEBP hasta 2 MB.">
                <div className="flex items-center gap-3">
                    <SupplyImage url={preview ?? currentImageUrl} alt={data.name} className="size-16" />
                    <Input id="image" type="file" accept="image/jpeg,image/png,image/webp" onChange={(e) => setData('image', e.target.files?.[0] ?? null)} />
                </div>
            </Field>

            <div className="flex items-center gap-3">
                <Switch id="is_active" checked={data.is_active} onCheckedChange={(v) => setData('is_active', v)} />
                <Label htmlFor="is_active" className="font-normal">Producto activo</Label>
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
