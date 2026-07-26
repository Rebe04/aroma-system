import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';

function Field({ id, label, error, children }) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {error && <p role="alert" className="text-sm text-danger">{error}</p>}
        </div>
    );
}

export default function CategoryForm({ form, onSubmit, submitLabel, footer = null }) {
    const { data, setData, processing, errors } = form;

    return (
        <form onSubmit={onSubmit} className="space-y-6">
            <Field id="name" label="Nombre de la categoría" error={errors.name}>
                <Input id="name" value={data.name} required autoFocus aria-invalid={Boolean(errors.name)} onChange={(e) => setData('name', e.target.value)} />
            </Field>

            <Field id="price_per_oz" label="Precio por onza" error={errors.price_per_oz}>
                <Input id="price_per_oz" type="number" step="0.01" min="0" inputMode="decimal" value={data.price_per_oz} required aria-invalid={Boolean(errors.price_per_oz)} onChange={(e) => setData('price_per_oz', e.target.value)} />
                <span className="text-xs text-muted-foreground">Se cobra multiplicado por las onzas servidas.</span>
            </Field>

            <div className="flex items-center gap-3">
                <Switch id="is_active" checked={data.is_active} onCheckedChange={(v) => setData('is_active', v)} />
                <Label htmlFor="is_active" className="font-normal">Categoría activa</Label>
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
