import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export default function RestockProductDialog({ branchId, product, onClose }) {
    const form = useForm({ branch_id: branchId, product_id: product?.product_id, quantity: '' });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('product-inventory.restock'), { preserveScroll: true, onSuccess: () => onClose() });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Reabastecer</DialogTitle>
                    <DialogDescription>{product?.name} — actual {product?.quantity} unidades.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4" id="restock-product-form">
                    <div className="space-y-2">
                        <Label htmlFor="quantity">Unidades a sumar</Label>
                        <Input id="quantity" type="number" step="1" min="1" inputMode="numeric" value={form.data.quantity} autoFocus required aria-invalid={Boolean(form.errors.quantity)} onChange={(e) => form.setData('quantity', e.target.value)} />
                        {form.errors.quantity && <p role="alert" className="text-sm text-danger">{form.errors.quantity}</p>}
                    </div>
                </form>
                <DialogFooter>
                    <Button variant="ghost" type="button" onClick={onClose} disabled={form.processing}>Cancelar</Button>
                    <Button type="submit" form="restock-product-form" disabled={form.processing}>
                        {form.processing && <Loader2 className="size-4 animate-spin" />}Sumar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
