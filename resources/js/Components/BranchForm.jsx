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

export default function BranchForm({ form, onSubmit, submitLabel, footer = null }) {
    const { data, setData, processing, errors } = form;

    return (
        <form onSubmit={onSubmit} className="space-y-6">
            <div className="grid gap-6 sm:grid-cols-2">
                <Field id="name" label="Nombre" error={errors.name}>
                    <Input id="name" value={data.name} required aria-invalid={Boolean(errors.name)} onChange={(e) => setData('name', e.target.value)} />
                </Field>

                <Field id="phone" label="Teléfono" error={errors.phone}>
                    <Input id="phone" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                </Field>

                <div className="sm:col-span-2">
                    <Field id="address" label="Dirección" error={errors.address}>
                        <Input id="address" value={data.address} onChange={(e) => setData('address', e.target.value)} />
                    </Field>
                </div>

                <div className="flex items-center gap-3">
                    <Switch id="is_active" checked={data.is_active} onCheckedChange={(v) => setData('is_active', v)} />
                    <Label htmlFor="is_active" className="font-normal">
                        Sucursal habilitada
                        <span className="block text-xs text-muted-foreground">Si está apagada, no se puede elegir para reabastecer ni cargar gastos.</span>
                    </Label>
                </div>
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
