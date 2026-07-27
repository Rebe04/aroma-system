import { useState } from 'react';
import { Loader2, Plus, X } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { formatCurrency } from '@/lib/format';

// Espeja round(x, 2) de PHP. El servidor recalcula el recargo al confirmar; si
// esta previsualizacion no coincide al centavo, el cajero cobra un numero y el
// sistema guarda otro.
const round2 = (n) => Math.round((Number(n) || 0) * 100) / 100;

function surchargeOn(method, amount) {
    if (!method?.surcharge_type) return 0;
    return method.surcharge_type === 'porcentual'
        ? round2((amount * Number(method.surcharge_value)) / 100)
        : round2(method.surcharge_value);
}

export default function PosPaymentDialog({ subtotal, methods, processing, onConfirm, onCancel }) {
    const [rows, setRows] = useState(() => [
        { key: 'row-0', methodId: String(methods[0]?.id ?? ''), amount: String(round2(subtotal)), reference: '' },
    ]);

    const methodOf = (row) => methods.find((m) => String(m.id) === row.methodId) ?? null;

    const patch = (key, changes) => setRows((prev) => prev.map((r) => (r.key === key ? { ...r, ...changes } : r)));
    const removeRow = (key) => setRows((prev) => prev.filter((r) => r.key !== key));
    const addRow = () => setRows((prev) => {
        const assigned = prev.reduce((sum, r) => sum + (Number(r.amount) || 0), 0);
        const remaining = round2(subtotal - assigned);
        return [...prev, {
            // El indice no sirve como key: borrar una fila del medio reusaria
            // la key de la siguiente y React conservaria su estado de input.
            key: `row-${prev.length}-${prev[prev.length - 1]?.key ?? 'x'}`,
            methodId: String(methods[0]?.id ?? ''),
            amount: remaining > 0 ? String(remaining) : '',
            reference: '',
        }];
    });

    const assigned = round2(rows.reduce((sum, r) => sum + (Number(r.amount) || 0), 0));
    const unassigned = round2(subtotal - assigned);
    const surchargeTotal = round2(rows.reduce((sum, r) => sum + surchargeOn(methodOf(r), Number(r.amount) || 0), 0));
    const total = round2(subtotal + surchargeTotal);

    const missingReference = rows.some((r) => methodOf(r)?.reference_required && r.reference.trim() === '');
    const canConfirm = rows.length > 0
        && Math.abs(unassigned) < 0.005
        && rows.every((r) => (Number(r.amount) || 0) > 0)
        && !missingReference
        && !processing;

    const confirm = () => {
        if (!canConfirm) return;
        // Se redondea aqui, no al escribir: el input permite "12.345" y la
        // regla decimal:0,2 del servidor lo rechazaria sin recurso para el
        // cajero. Mismo criterio que PosLineBuilder aplica a las onzas.
        onConfirm(rows.map((r) => ({
            payment_method_id: Number(r.methodId),
            amount: round2(r.amount),
            reference: r.reference.trim() || null,
        })));
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onCancel()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Cobrar venta</DialogTitle>
                    <DialogDescription>Reparte el subtotal entre los medios de pago que use el cliente.</DialogDescription>
                </DialogHeader>

                <div className="flex items-center justify-between rounded-lg bg-muted/50 px-4 py-3 text-sm">
                    <span className="text-muted-foreground">Subtotal</span>
                    <span className="text-lg font-semibold tabular-nums">{formatCurrency(subtotal)}</span>
                </div>

                <div className="space-y-4">
                    {rows.map((row, index) => {
                        const method = methodOf(row);
                        const amount = Number(row.amount) || 0;
                        const surcharge = surchargeOn(method, amount);

                        return (
                            <div key={row.key} className="space-y-2 rounded-lg border p-3">
                                <div className="flex items-center gap-2">
                                    <Select value={row.methodId} onValueChange={(v) => patch(row.key, { methodId: v, reference: '' })}>
                                        <SelectTrigger className="flex-1" aria-label={`Medio de pago ${index + 1}`}><SelectValue /></SelectTrigger>
                                        <SelectContent>
                                            {methods.map((m) => <SelectItem key={m.id} value={String(m.id)}>{m.name}</SelectItem>)}
                                        </SelectContent>
                                    </Select>
                                    <Input
                                        type="number" step="0.01" min="0" inputMode="decimal" className="w-32 text-right"
                                        aria-label={`Monto ${index + 1}`} value={row.amount}
                                        onChange={(e) => patch(row.key, { amount: e.target.value })}
                                    />
                                    {rows.length > 1 && (
                                        <Button type="button" variant="ghost" size="icon" aria-label={`Quitar el pago ${index + 1}`} onClick={() => removeRow(row.key)}>
                                            <X className="size-4" />
                                        </Button>
                                    )}
                                </div>

                                {surcharge > 0 && (
                                    <p className="text-xs text-muted-foreground">
                                        Recargo {method.surcharge_type === 'porcentual' ? `${method.surcharge_value} %` : 'fijo'} · +{formatCurrency(surcharge)} ·
                                        <span className="ml-1 font-medium text-foreground">se cobran {formatCurrency(round2(amount + surcharge))}</span>
                                    </p>
                                )}

                                {method?.collects_reference && (
                                    <div className="space-y-1">
                                        <Label htmlFor={`reference-${row.key}`} className="text-xs">
                                            Nº de recibo {method.reference_required ? '' : '(opcional)'}
                                        </Label>
                                        <Input
                                            id={`reference-${row.key}`} maxLength={50} value={row.reference}
                                            aria-invalid={method.reference_required && row.reference.trim() === ''}
                                            onChange={(e) => patch(row.key, { reference: e.target.value })}
                                        />
                                    </div>
                                )}
                            </div>
                        );
                    })}

                    <Button type="button" variant="outline" className="w-full" onClick={addRow}>
                        <Plus className="size-4" />Agregar medio
                    </Button>
                </div>

                <div className="space-y-1 rounded-lg bg-muted/50 px-4 py-3 text-sm">
                    <div className="flex items-center justify-between">
                        <span className={Math.abs(unassigned) < 0.005 ? 'text-muted-foreground' : 'font-medium text-danger'}>Sin asignar</span>
                        <span className={`tabular-nums ${Math.abs(unassigned) < 0.005 ? 'text-muted-foreground' : 'font-medium text-danger'}`}>{formatCurrency(unassigned)}</span>
                    </div>
                    {surchargeTotal > 0 && (
                        <div className="flex items-center justify-between">
                            <span className="text-muted-foreground">Recargos</span>
                            <span className="tabular-nums">+{formatCurrency(surchargeTotal)}</span>
                        </div>
                    )}
                    <div className="flex items-center justify-between border-t pt-1 text-base font-semibold">
                        <span>Total a cobrar</span>
                        <span className="tabular-nums">{formatCurrency(total)}</span>
                    </div>
                </div>

                {missingReference && <p role="alert" className="text-sm text-danger">Ingresa el número de recibo para continuar.</p>}

                <DialogFooter>
                    <Button variant="ghost" type="button" onClick={onCancel} disabled={processing}>Cancelar</Button>
                    <Button type="button" disabled={!canConfirm} onClick={confirm}>
                        {processing && <Loader2 className="size-4 animate-spin" />}Confirmar venta
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
