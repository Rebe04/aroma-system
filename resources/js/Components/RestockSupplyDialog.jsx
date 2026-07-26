import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { formatQuantity } from '@/lib/format';

export default function RestockSupplyDialog({ branchId, supply, onClose }) {
    const form = useForm({ branch_id: branchId, supply_id: supply?.supply_id, quantity: '' });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('supply-inventory.restock'), { preserveScroll: true, onSuccess: () => onClose() });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Reabastecer</DialogTitle>
                    <DialogDescription>{supply?.name} — actual {formatQuantity(supply?.quantity, supply?.unit_abbr)}.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4" id="restock-supply-form">
                    <div className="space-y-2">
                        <Label htmlFor="quantity">Cantidad a sumar ({supply?.unit_abbr})</Label>
                        <Input id="quantity" type="number" step="0.001" min="0.001" inputMode="decimal" value={form.data.quantity} autoFocus required aria-invalid={Boolean(form.errors.quantity)} onChange={(e) => form.setData('quantity', e.target.value)} />
                        {form.errors.quantity && <p role="alert" className="text-sm text-danger">{form.errors.quantity}</p>}
                    </div>
                </form>
                <DialogFooter>
                    <Button variant="ghost" type="button" onClick={onClose} disabled={form.processing}>Cancelar</Button>
                    <Button type="submit" form="restock-supply-form" disabled={form.processing}>
                        {form.processing && <Loader2 className="size-4 animate-spin" />}Sumar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
