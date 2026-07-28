import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { formatCurrency, round2 } from '@/lib/format';

export default function PayrollPayDialog({ row, cycle, open, onOpenChange }) {
    const form = useForm({ cycle: cycle.value, paid_amount: '', note: '' });
    const { data, setData, processing, errors } = form;

    // El monto arranca igual al calculado: el caso comun es confirmar sin
    // tocar nada.
    useEffect(() => {
        if (open) {
            form.setDefaults({ cycle: cycle.value, paid_amount: String(row.calculated), note: '' });
            form.reset();
            form.clearErrors();
        }
    }, [open, row.id, cycle.value]);

    const difference = round2(Number(data.paid_amount || 0) - row.calculated);
    const needsNote = difference !== 0;
    const canSubmit = data.paid_amount !== '' && (!needsNote || data.note.trim() !== '');

    const submit = (e) => {
        e.preventDefault();
        form.post(route('payroll-payments.store', row.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Pagar a {row.name} — {cycle.label}</DialogTitle>
                    <DialogDescription>
                        El monto sale de su esquema de pago y de lo que vendió en el ciclo.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4">
                    <dl className="space-y-1.5 rounded-lg border p-4 text-sm">
                        <div className="flex justify-between gap-4">
                            <dt className="text-muted-foreground">Ventas del ciclo</dt>
                            <dd className="tabular-nums">{formatCurrency(row.sales_total)}</dd>
                        </div>
                        {row.breakdown.map((line, index) => (
                            <div key={index} className="flex justify-between gap-4">
                                <dt className="text-muted-foreground">
                                    {line.concepto}
                                    {line.detalle && <span className="block text-xs">{line.detalle}</span>}
                                </dt>
                                <dd className="tabular-nums">{formatCurrency(line.monto)}</dd>
                            </div>
                        ))}
                        <div className="flex justify-between gap-4 border-t pt-1.5 font-medium">
                            <dt>Calculado</dt>
                            <dd className="tabular-nums">{formatCurrency(row.calculated)}</dd>
                        </div>
                    </dl>

                    <div className="space-y-2">
                        <Label htmlFor="paid_amount">Monto a pagar</Label>
                        <Input
                            id="paid_amount"
                            type="number"
                            step="0.01"
                            min="0"
                            inputMode="decimal"
                            value={data.paid_amount}
                            onChange={(e) => setData('paid_amount', e.target.value)}
                            aria-invalid={Boolean(errors.paid_amount)}
                        />
                        {errors.paid_amount && <p role="alert" className="text-sm text-danger">{errors.paid_amount}</p>}
                        {errors.cycle && <p role="alert" className="text-sm text-danger">{errors.cycle}</p>}
                    </div>

                    {needsNote && (
                        <p className={`text-sm tabular-nums ${difference < 0 ? 'text-danger' : 'text-success'}`}>
                            Diferencia {difference < 0 ? '−' : '+'} {formatCurrency(Math.abs(difference))}
                        </p>
                    )}

                    <div className="space-y-2">
                        <Label htmlFor="note">
                            Justificación{needsNote ? '' : ' (opcional)'}
                        </Label>
                        <Textarea
                            id="note"
                            rows={2}
                            maxLength={500}
                            placeholder="Descuento por loción personal, adelanto del 15…"
                            value={data.note}
                            onChange={(e) => setData('note', e.target.value)}
                            aria-invalid={Boolean(errors.note)}
                        />
                        {errors.note && <p role="alert" className="text-sm text-danger">{errors.note}</p>}
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Cancelar</Button>
                        <Button type="submit" disabled={processing || !canSubmit}>
                            {processing && <Loader2 className="size-4 animate-spin" />}
                            Marcar como pagado
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
