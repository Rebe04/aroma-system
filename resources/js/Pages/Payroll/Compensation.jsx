import { useForm } from '@inertiajs/react';
import { AlertTriangle, Loader2, Plus, Trash2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';

// Radix Select no admite el string vacio como valor, asi que "sin topes"
// viaja con un centinela y se convierte en null al enviar.
const NO_TIERS = 'ninguno';
const EMPTY_TIER = { threshold_amount: '', reward_value: '' };

// "mayo 2026 y junio 2026"; con tres o mas, "mayo 2026, junio 2026 y julio 2026".
const joinLabels = (labels) =>
    labels.length < 2 ? labels.join('') : `${labels.slice(0, -1).join(', ')} y ${labels.at(-1)}`;

function Field({ id, label, error, hint = null, children }) {
    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && !error && <p className="text-xs text-muted-foreground">{hint}</p>}
            {error && <p role="alert" className="text-sm text-danger">{error}</p>}
        </div>
    );
}

export default function Compensation({ seller, profile, arrears, cycle, typeOptions, tierTypeOptions, widgetGloballyOn }) {
    const form = useForm({
        type: profile?.type ?? 'comision',
        commission_rate: profile?.commission_rate ?? '',
        base_salary: profile?.base_salary ?? '',
        tier_type: profile?.tier_type ?? NO_TIERS,
        tiers: profile?.tiers?.length ? profile.tiers.map((t) => ({ ...t })) : [{ ...EMPTY_TIER }],
        shows_widget: profile?.shows_widget ?? true,
    });

    const { data, setData, processing, errors } = form;

    const isCommission = data.type === 'comision';
    const isPercentTier = data.tier_type === 'porcentual';
    const hasTiers = data.tier_type !== NO_TIERS;

    const setTier = (index, key, value) =>
        setData('tiers', data.tiers.map((tier, i) => (i === index ? { ...tier, [key]: value } : tier)));

    const addTier = () => setData('tiers', [...data.tiers, { ...EMPTY_TIER }]);
    const removeTier = (index) => setData('tiers', data.tiers.filter((_, i) => i !== index));

    const chooseTierType = (value) => {
        // Un tope porcentual lleva exactamente uno: al cambiar de tipo se
        // recorta la lista en vez de dejar filas que el servidor rechazaria.
        form.setData((current) => ({
            ...current,
            tier_type: value,
            tiers: value === 'porcentual' ? current.tiers.slice(0, 1) : current.tiers,
        }));
    };

    const submit = (e) => {
        e.preventDefault();
        // transform() guarda la funcion y no devuelve el formulario, asi que
        // no se puede encadenar el envio: hay que configurarlo y despues
        // llamar a put por separado.
        form.transform((payload) => ({
            ...payload,
            tier_type: payload.tier_type === NO_TIERS ? null : payload.tier_type,
        }));

        form.put(route('compensation.update', { user: seller.id, cycle }), { preserveScroll: true });
    };

    return (
        <AppLayout
            title={`Esquema de pago · ${seller.name}`}
            breadcrumbs={[{ label: 'Finanzas' }, { label: 'Nómina', href: route('payroll.index') }, { label: seller.name }]}
        >
            <PageHeader
                title={`Esquema de pago de ${seller.name}`}
                description={seller.branch ? `Sucursal ${seller.branch}` : 'Sin sucursal asignada'}
            />

            {arrears.length > 0 && (
                <div className="mb-4 flex items-start gap-3 rounded-lg border border-warning/40 bg-warning-soft p-4 text-sm text-warning">
                    <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    <p>
                        <strong>
                            {seller.name} tiene {arrears.length === 1 ? '1 ciclo' : `${arrears.length} ciclos`} sin liquidar
                        </strong>
                        : {joinLabels(arrears.map((month) => month.label.toLowerCase()))}. Si cambias el esquema
                        ahora, {arrears.length === 1 ? 'ese mes se va' : 'esos meses se van'} a liquidar con el
                        esquema nuevo.
                    </p>
                </div>
            )}

            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <form onSubmit={submit} className="space-y-6">
                        <Field id="type" label="Cómo se le paga" error={errors.type}>
                            <Select value={data.type} onValueChange={(value) => setData('type', value)}>
                                <SelectTrigger id="type"><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    {typeOptions.map((option) => (
                                        <SelectItem key={option.value} value={option.value}>{option.label}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>

                        {isCommission ? (
                            <Field
                                id="commission_rate"
                                label="Porcentaje de comisión"
                                error={errors.commission_rate}
                                hint="Se calcula sobre el subtotal de sus ventas del mes, sin los recargos de los medios de pago."
                            >
                                <Input
                                    id="commission_rate"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    max="100"
                                    inputMode="decimal"
                                    value={data.commission_rate}
                                    onChange={(e) => setData('commission_rate', e.target.value)}
                                    aria-invalid={Boolean(errors.commission_rate)}
                                />
                            </Field>
                        ) : (
                            <>
                                <Field id="base_salary" label="Salario base mensual" error={errors.base_salary}>
                                    <Input
                                        id="base_salary"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        inputMode="decimal"
                                        value={data.base_salary}
                                        onChange={(e) => setData('base_salary', e.target.value)}
                                        aria-invalid={Boolean(errors.base_salary)}
                                    />
                                </Field>

                                <Field
                                    id="tier_type"
                                    label="Comisión por topes"
                                    error={errors.tier_type}
                                    hint="Los topes fijos son acumulables: quien alcanza el segundo cobra también el primero."
                                >
                                    <Select value={data.tier_type} onValueChange={chooseTierType}>
                                        <SelectTrigger id="tier_type"><SelectValue /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value={NO_TIERS}>— Sin topes —</SelectItem>
                                            {tierTypeOptions.map((option) => (
                                                <SelectItem key={option.value} value={option.value}>{option.label}</SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </Field>

                                {hasTiers && (
                                    <div className="space-y-3">
                                        <p className="text-sm font-medium">
                                            {isPercentTier ? 'Tope y porcentaje sobre el excedente' : 'Topes y su comisión'}
                                        </p>

                                        {data.tiers.map((tier, index) => (
                                            <div key={index} className="@container">
                                                <div className="grid gap-3 @md:grid-cols-[1fr_1fr_auto] @md:items-end">
                                                    <Field
                                                        id={`tier-${index}-threshold`}
                                                        label="Tope de ventas"
                                                        error={errors[`tiers.${index}.threshold_amount`]}
                                                    >
                                                        <Input
                                                            id={`tier-${index}-threshold`}
                                                            type="number"
                                                            step="0.01"
                                                            min="1"
                                                            inputMode="decimal"
                                                            value={tier.threshold_amount}
                                                            onChange={(e) => setTier(index, 'threshold_amount', e.target.value)}
                                                        />
                                                    </Field>

                                                    <Field
                                                        id={`tier-${index}-reward`}
                                                        label={isPercentTier ? 'Porcentaje del excedente' : 'Comisión'}
                                                        error={errors[`tiers.${index}.reward_value`]}
                                                    >
                                                        <Input
                                                            id={`tier-${index}-reward`}
                                                            type="number"
                                                            step="0.01"
                                                            min={isPercentTier ? '0.01' : '1'}
                                                            max={isPercentTier ? '100' : undefined}
                                                            inputMode="decimal"
                                                            value={tier.reward_value}
                                                            onChange={(e) => setTier(index, 'reward_value', e.target.value)}
                                                        />
                                                    </Field>

                                                    {!isPercentTier && data.tiers.length > 1 && (
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`Quitar el tope ${index + 1}`}
                                                            onClick={() => removeTier(index)}
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </Button>
                                                    )}
                                                </div>
                                            </div>
                                        ))}

                                        {errors.tiers && <p role="alert" className="text-sm text-danger">{errors.tiers}</p>}

                                        {!isPercentTier && data.tiers.length < 10 && (
                                            <Button type="button" variant="outline" size="sm" onClick={addTier}>
                                                <Plus className="size-4" />Agregar tope
                                            </Button>
                                        )}
                                    </div>
                                )}
                            </>
                        )}

                        <div className="flex items-center justify-between gap-4 rounded-lg border p-4">
                            <div className="space-y-1">
                                <Label htmlFor="shows_widget">Mostrarle su widget de ganancias</Label>
                                <p className="text-xs text-muted-foreground">
                                    {widgetGloballyOn
                                        ? 'Verá en su dashboard cuánto lleva ganado en el mes en curso.'
                                        : 'El interruptor general de Ajustes está apagado, así que ahora mismo ningún vendedor ve su widget.'}
                                </p>
                            </div>
                            <Switch
                                id="shows_widget"
                                checked={data.shows_widget}
                                onCheckedChange={(checked) => setData('shows_widget', checked)}
                            />
                        </div>

                        <div className="space-y-3">
                            <Button type="submit" disabled={processing}>
                                {processing && <Loader2 className="size-4 animate-spin" />}
                                Guardar esquema
                            </Button>
                            <p className="text-xs text-muted-foreground">
                                Lo que guardes rige de aquí en adelante. Los meses ya pagados conservan el esquema con
                                el que se liquidaron.
                            </p>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </AppLayout>
    );
}
