import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';

function Field({ id, label, error, children }) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {error && <p role="alert" className="text-sm text-danger">{error}</p>}
        </div>
    );
}

export default function ExpenseForm({ form, branches, categories, onSubmit, submitLabel, footer = null }) {
    const { data, setData, processing, errors } = form;

    return (
        <form onSubmit={onSubmit} className="space-y-6">
            <div className="grid gap-6 sm:grid-cols-2">
                <Field id="branch_id" label="Sucursal" error={errors.branch_id}>
                    <Select value={data.branch_id ? String(data.branch_id) : undefined} onValueChange={(v) => setData('branch_id', Number(v))}>
                        <SelectTrigger id="branch_id" aria-invalid={Boolean(errors.branch_id)}><SelectValue placeholder="Elige una sucursal" /></SelectTrigger>
                        <SelectContent>{branches.map((b) => <SelectItem key={b.id} value={String(b.id)}>{b.name}</SelectItem>)}</SelectContent>
                    </Select>
                </Field>

                <Field id="category" label="Categoría" error={errors.category}>
                    <Select value={data.category} onValueChange={(v) => setData('category', v)}>
                        <SelectTrigger id="category" aria-invalid={Boolean(errors.category)}><SelectValue placeholder="Elige una categoría" /></SelectTrigger>
                        <SelectContent>{categories.map((c) => <SelectItem key={c.value} value={c.value}>{c.label}</SelectItem>)}</SelectContent>
                    </Select>
                </Field>

                <div className="sm:col-span-2">
                    <Field id="concept" label="Concepto" error={errors.concept}>
                        <Input id="concept" value={data.concept} required aria-invalid={Boolean(errors.concept)} onChange={(e) => setData('concept', e.target.value)} />
                    </Field>
                </div>

                <Field id="amount" label="Monto (COP)" error={errors.amount}>
                    <Input id="amount" type="number" step="0.01" min="0.01" inputMode="decimal" value={data.amount} required aria-invalid={Boolean(errors.amount)} onChange={(e) => setData('amount', e.target.value)} />
                </Field>

                <Field id="spent_at" label="Fecha" error={errors.spent_at}>
                    <Input id="spent_at" type="date" value={data.spent_at} required aria-invalid={Boolean(errors.spent_at)} onChange={(e) => setData('spent_at', e.target.value)} />
                </Field>

                <Field id="quantity" label="Cantidad (opcional)" error={errors.quantity}>
                    <Input id="quantity" type="number" step="0.01" min="0.01" inputMode="decimal" value={data.quantity} aria-invalid={Boolean(errors.quantity)} onChange={(e) => setData('quantity', e.target.value)} />
                </Field>

                <Field id="unit" label="Unidad (opcional)" error={errors.unit}>
                    <Input id="unit" value={data.unit} placeholder="L, ml, unidades…" aria-invalid={Boolean(errors.unit)} onChange={(e) => setData('unit', e.target.value)} />
                </Field>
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
