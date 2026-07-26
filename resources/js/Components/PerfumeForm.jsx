import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';
import { Textarea } from '@/Components/ui/textarea';

function Field({ id, label, error, children }) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {error && <p role="alert" className="text-sm text-danger">{error}</p>}
        </div>
    );
}

export default function PerfumeForm({ form, onSubmit, submitLabel, branchOptions = null, categoryOptions = null, footer = null }) {
    const { data, setData, processing, errors } = form;

    return (
        <form onSubmit={onSubmit} className="space-y-6">
            <Field id="name" label="Nombre del extracto" error={errors.name}>
                <Input id="name" value={data.name} required aria-invalid={Boolean(errors.name)} onChange={(e) => setData('name', e.target.value)} />
            </Field>

            {categoryOptions && (
                <Field id="category_id" label="Categoría" error={errors.category_id}>
                    <Select value={data.category_id ? String(data.category_id) : ''} onValueChange={(v) => setData('category_id', v)}>
                        <SelectTrigger id="category_id" aria-invalid={Boolean(errors.category_id)}>
                            <SelectValue placeholder="Elegí una categoría" />
                        </SelectTrigger>
                        <SelectContent>
                            {categoryOptions.map((o) => (
                                <SelectItem key={o.value} value={String(o.value)}>{o.label}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </Field>
            )}

            <Field id="description" label="Descripción" error={errors.description}>
                <Textarea id="description" value={data.description} rows={3} aria-invalid={Boolean(errors.description)} onChange={(e) => setData('description', e.target.value)} />
            </Field>

            <div className="flex items-center gap-3">
                <Switch id="is_active" checked={data.is_active} onCheckedChange={(v) => setData('is_active', v)} />
                <Label htmlFor="is_active" className="font-normal">
                    Perfume activo
                    <span className="block text-xs text-muted-foreground">Solo los activos se pueden reabastecer.</span>
                </Label>
            </div>

            {branchOptions && (
                <div className="space-y-6 rounded-lg border border-border/60 bg-muted/40 p-4">
                    <div>
                        <h3 className="text-sm font-medium">Stock inicial (opcional)</h3>
                        <p className="text-xs text-muted-foreground">Si cargás onzas, se registran como el primer movimiento en la sucursal elegida.</p>
                    </div>
                    <Field id="branch_id" label="Sucursal" error={errors.branch_id}>
                        <Select value={data.branch_id ? String(data.branch_id) : ''} onValueChange={(v) => setData('branch_id', v)}>
                            <SelectTrigger id="branch_id" aria-invalid={Boolean(errors.branch_id)}>
                                <SelectValue placeholder="Elegí una sucursal" />
                            </SelectTrigger>
                            <SelectContent>
                                {branchOptions.map((b) => (
                                    <SelectItem key={b.value} value={String(b.value)}>{b.label}</SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </Field>
                    <Field id="ounces" label="Onzas" error={errors.ounces}>
                        <Input id="ounces" type="number" step="0.01" min="0" value={data.ounces} aria-invalid={Boolean(errors.ounces)} onChange={(e) => setData('ounces', e.target.value)} />
                    </Field>
                </div>
            )}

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
