import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';
import { formatCurrency } from '@/lib/format';

export default function CloseShiftDialog({ shift, onClose }) {
    const form = useForm({ counted_amount: '', note: '' });

    // El cajon solo tiene lo que entro en efectivo. Sumar aqui la parte del
    // desglose que cuenta como efectivo mantiene esta previsualizacion en el
    // mismo criterio que CloseShift usa al guardar.
    const breakdown = shift.breakdown ?? [];
    const cashTotal = breakdown.filter((row) => row.counts_as_cash).reduce((sum, row) => sum + row.total, 0);
    const expected = Number(shift.opening_float ?? 0) + cashTotal;
    const difference = form.data.counted_amount === '' ? null : Number(form.data.counted_amount) - expected;

    const submit = (e) => {
        e.preventDefault();
        form.patch(route('shifts.close', shift.id), {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Cerrar turno</DialogTitle>
                    <DialogDescription>Cuenta solo el efectivo de la caja. Los demás medios no entran en el conteo.</DialogDescription>
                </DialogHeader>

                <div className="space-y-1 rounded-lg bg-muted/50 px-4 py-3 text-sm">
                    <div className="flex items-center justify-between">
                        <span className="text-muted-foreground">Fondo inicial</span>
                        <span className="tabular-nums">{formatCurrency(shift.opening_float)}</span>
                    </div>

                    {breakdown.length === 0 ? (
                        <div className="flex items-center justify-between">
                            <span className="text-muted-foreground">Ventas ({shift.sales_count})</span>
                            <span className="tabular-nums">{formatCurrency(shift.sales_total)}</span>
                        </div>
                    ) : (
                        breakdown.map((row) => (
                            <div key={row.name} className="flex items-center justify-between">
                                <span className={row.counts_as_cash ? '' : 'text-muted-foreground'}>
                                    {row.name}
                                    {!row.counts_as_cash && <span className="ml-1 text-xs">(no entra a la caja)</span>}
                                </span>
                                <span className={`tabular-nums ${row.counts_as_cash ? '' : 'text-muted-foreground'}`}>{formatCurrency(row.total)}</span>
                            </div>
                        ))
                    )}

                    <div className="flex items-center justify-between border-t pt-1 font-medium">
                        <span>Efectivo esperado</span>
                        <span className="tabular-nums">{formatCurrency(expected)}</span>
                    </div>
                </div>

                <form onSubmit={submit} className="space-y-4" id="close-shift-form">
                    <div className="space-y-2">
                        <Label htmlFor="counted_amount">Efectivo contado</Label>
                        <Input id="counted_amount" type="number" step="0.01" min="0" inputMode="decimal" value={form.data.counted_amount} autoFocus required aria-invalid={Boolean(form.errors.counted_amount)} onChange={(e) => form.setData('counted_amount', e.target.value)} />
                        {form.errors.counted_amount && <p role="alert" className="text-sm text-danger">{form.errors.counted_amount}</p>}
                        {difference !== null && (
                            <p className={`text-sm ${difference === 0 ? 'text-muted-foreground' : difference > 0 ? 'text-success' : 'text-danger'}`}>
                                Diferencia: {formatCurrency(difference)}
                            </p>
                        )}
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="note">Nota (opcional)</Label>
                        <Textarea id="note" rows={2} value={form.data.note} placeholder="Observaciones del cierre…" aria-invalid={Boolean(form.errors.note)} onChange={(e) => form.setData('note', e.target.value)} />
                        {form.errors.note && <p role="alert" className="text-sm text-danger">{form.errors.note}</p>}
                    </div>
                </form>

                <DialogFooter>
                    <Button variant="ghost" type="button" onClick={onClose} disabled={form.processing}>Cancelar</Button>
                    <Button type="submit" form="close-shift-form" disabled={form.processing}>
                        {form.processing && <Loader2 className="size-4 animate-spin" />}Cerrar turno
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
