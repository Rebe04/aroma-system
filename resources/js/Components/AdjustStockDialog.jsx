import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';

// kind: 'extract' | 'supply' | 'product'
export default function AdjustStockDialog({ kind, branchId, item, onClose }) {
    const CONFIG = {
        extract: { routeName: 'inventory.adjust', idField: 'perfume_id', step: '0.01', unit: 'oz' },
        supply: { routeName: 'supply-inventory.adjust', idField: 'supply_id', step: '0.001', unit: item.unit_abbr },
        // Las unidades no se parten: step entero y sin abreviatura de unidad.
        product: { routeName: 'product-inventory.adjust', idField: 'product_id', step: '1', unit: 'unidades' },
    };

    const { routeName, idField, step, unit } = CONFIG[kind];
    const idValue = item[idField];

    const form = useForm({ branch_id: branchId, [idField]: idValue, quantity: '', reason: '' });

    const submit = (e) => {
        e.preventDefault();
        form.post(route(routeName), { preserveScroll: true, onSuccess: () => onClose() });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Ajustar stock</DialogTitle>
                    <DialogDescription>{item.name} — fija la cantidad real que hay en la sucursal.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4" id="adjust-stock-form">
                    <div className="space-y-2">
                        <Label htmlFor="quantity">Cantidad real ({unit})</Label>
                        <Input id="quantity" type="number" step={step} min="0" inputMode="decimal" value={form.data.quantity} autoFocus required aria-invalid={Boolean(form.errors.quantity)} onChange={(e) => form.setData('quantity', e.target.value)} />
                        {form.errors.quantity && <p role="alert" className="text-sm text-danger">{form.errors.quantity}</p>}
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="reason">Motivo</Label>
                        <Textarea id="reason" rows={2} value={form.data.reason} required placeholder="Merma, reconciliación de conteo físico…" aria-invalid={Boolean(form.errors.reason)} onChange={(e) => form.setData('reason', e.target.value)} />
                        {form.errors.reason && <p role="alert" className="text-sm text-danger">{form.errors.reason}</p>}
                    </div>
                </form>
                <DialogFooter>
                    <Button variant="ghost" type="button" onClick={onClose} disabled={form.processing}>Cancelar</Button>
                    <Button type="submit" form="adjust-stock-form" disabled={form.processing}>
                        {form.processing && <Loader2 className="size-4 animate-spin" />}Guardar ajuste
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
