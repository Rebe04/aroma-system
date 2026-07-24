import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { formatOunces } from '@/lib/format';

export default function RestockDialog({ branchId, perfume, onClose }) {
    const form = useForm({ branch_id: branchId, perfume_id: perfume?.perfume_id, ounces: '' });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('inventory.restock'), {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Reabastecer</DialogTitle>
                    <DialogDescription>
                        {perfume?.name} — stock actual {formatOunces(perfume?.quantity_oz)}.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4" id="restock-form">
                    <div className="space-y-2">
                        <Label htmlFor="ounces">Onzas a sumar</Label>
                        <Input
                            id="ounces"
                            type="number"
                            step="0.01"
                            min="0.01"
                            inputMode="decimal"
                            value={form.data.ounces}
                            autoFocus
                            required
                            aria-invalid={Boolean(form.errors.ounces)}
                            onChange={(e) => form.setData('ounces', e.target.value)}
                        />
                        {form.errors.ounces && <p role="alert" className="text-sm text-danger">{form.errors.ounces}</p>}
                    </div>
                </form>

                <DialogFooter>
                    <Button variant="ghost" type="button" onClick={onClose} disabled={form.processing}>Cancelar</Button>
                    <Button type="submit" form="restock-form" disabled={form.processing}>
                        {form.processing && <Loader2 className="size-4 animate-spin" />}
                        Sumar onzas
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
