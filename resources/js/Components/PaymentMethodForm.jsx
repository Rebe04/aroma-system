import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';

function Field({ id, label, error, hint, children }) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <span className="block text-xs text-muted-foreground">{hint}</span>}
            {error && <p role="alert" className="text-sm text-danger">{error}</p>}
        </div>
    );
}

function Toggle({ id, label, checked, disabled = false, hint, onChange }) {
    return (
        <div className="space-y-1">
            <div className="flex items-center gap-3">
                <Switch id={id} checked={checked} disabled={disabled} onCheckedChange={onChange} />
                <Label htmlFor={id} className={`font-normal ${disabled ? 'text-muted-foreground' : ''}`}>{label}</Label>
            </div>
            {hint && <p className="pl-11 text-xs text-muted-foreground">{hint}</p>}
        </div>
    );
}

export default function PaymentMethodForm({ form, surchargeTypes, onSubmit, submitLabel, footer = null }) {
    const { data, setData, processing, errors } = form;

    // "Genera recargo" no es un campo propio: se deriva del tipo. Un booleano
    // aparte podría quedar en desacuerdo con el tipo guardado, y así es
    // imposible que pase.
    const hasSurcharge = Boolean(data.surcharge_type);
    const isPercent = data.surcharge_type === 'porcentual';

    const setCollectsReference = (checked) => {
        // Apagar "pide recibo" tiene que apagar también "es obligatorio": si no,
        // queda marcada una exigencia sin control visible en pantalla, y el
        // servidor la rechaza sin que el usuario sepa por qué.
        setData((current) => ({
            ...current,
            collects_reference: checked,
            reference_required: checked ? current.reference_required : false,
        }));
    };

    const setHasSurcharge = (checked) => {
        setData((current) => ({
            ...current,
            surcharge_type: checked ? (current.surcharge_type || 'porcentual') : null,
            surcharge_value: checked ? current.surcharge_value : '',
        }));
    };

    return (
        <form onSubmit={onSubmit} className="space-y-6">
            <Field id="name" label="Nombre del medio de pago" error={errors.name}>
                <Input id="name" value={data.name} required autoFocus aria-invalid={Boolean(errors.name)} onChange={(e) => setData('name', e.target.value)} />
            </Field>

            <Field id="sort_order" label="Orden" error={errors.sort_order} hint="Define el orden en que aparecen en el cobro. El primero se precarga.">
                <Input id="sort_order" type="number" step="1" min="0" inputMode="numeric" value={data.sort_order} required aria-invalid={Boolean(errors.sort_order)} onChange={(e) => setData('sort_order', e.target.value)} />
            </Field>

            <div className="space-y-4">
                <Toggle id="is_active" label="Medio activo" checked={data.is_active} onChange={(v) => setData('is_active', v)} hint="Solo los medios activos aparecen al cobrar una venta." />
                <Toggle id="counts_as_cash" label="Cuenta como efectivo en caja" checked={data.counts_as_cash} onChange={(v) => setData('counts_as_cash', v)} hint="Su dinero entra al efectivo que se espera contar al cerrar el turno." />
                <Toggle id="collects_reference" label="Pide número de recibo" checked={data.collects_reference} onChange={setCollectsReference} />
                <Toggle id="reference_required" label="El número de recibo es obligatorio" checked={data.reference_required} disabled={!data.collects_reference} onChange={(v) => setData('reference_required', v)} />
                {errors.reference_required && <p role="alert" className="text-sm text-danger">{errors.reference_required}</p>}
            </div>

            <div className="space-y-4 rounded-lg border p-4">
                <Toggle id="has_surcharge" label="Genera recargo" checked={hasSurcharge} onChange={setHasSurcharge} hint="El recargo se cobra sobre lo que se pague con este medio, no sobre el total de la venta." />

                {hasSurcharge && (
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field id="surcharge_type" label="Tipo de recargo" error={errors.surcharge_type}>
                            <Select value={data.surcharge_type} onValueChange={(v) => setData('surcharge_type', v)}>
                                <SelectTrigger id="surcharge_type" aria-invalid={Boolean(errors.surcharge_type)}><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    {surchargeTypes.map((t) => <SelectItem key={t.value} value={t.value}>{t.label}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        </Field>
                        <Field id="surcharge_value" label={isPercent ? 'Porcentaje (%)' : 'Valor fijo'} error={errors.surcharge_value}>
                            <Input
                                id="surcharge_value" type="number" step="0.01" min="0" max={isPercent ? '100' : undefined}
                                inputMode="decimal" value={data.surcharge_value} required
                                aria-invalid={Boolean(errors.surcharge_value)}
                                onChange={(e) => setData('surcharge_value', e.target.value)}
                            />
                        </Field>
                    </div>
                )}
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
