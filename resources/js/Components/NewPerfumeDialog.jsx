import { router, useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';

export default function NewPerfumeDialog({ branchId, categoryOptions, onClose }) {
    const form = useForm({ name: '', description: '', category_id: '', is_active: true });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('perfumes.store'), {
            // perfumes.store redirects to the catalog; bounce back to the stock
            // screen (same branch) so the new extract shows at 0 oz, ready to
            // restock.
            onSuccess: () => {
                onClose();
                router.get(route('inventory.index'), branchId ? { branch: branchId } : {}, { preserveScroll: true });
            },
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Nuevo perfume</DialogTitle>
                    <DialogDescription>Se agrega al catálogo con un código único.</DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4" id="new-perfume-form">
                    <div className="space-y-2">
                        <Label htmlFor="np-name">Nombre</Label>
                        <Input id="np-name" value={form.data.name} autoFocus required aria-invalid={Boolean(form.errors.name)} onChange={(e) => form.setData('name', e.target.value)} />
                        {form.errors.name && <p role="alert" className="text-sm text-danger">{form.errors.name}</p>}
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="np-category">Categoría</Label>
                        <Select value={form.data.category_id ? String(form.data.category_id) : ''} onValueChange={(v) => form.setData('category_id', v)}>
                            <SelectTrigger id="np-category" aria-invalid={Boolean(form.errors.category_id)}>
                                <SelectValue placeholder="Elegí una categoría" />
                            </SelectTrigger>
                            <SelectContent>
                                {categoryOptions.map((o) => (
                                    <SelectItem key={o.value} value={String(o.value)}>{o.label}</SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {form.errors.category_id && <p role="alert" className="text-sm text-danger">{form.errors.category_id}</p>}
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="np-desc">Descripción</Label>
                        <Textarea id="np-desc" rows={3} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                    </div>
                </form>

                <DialogFooter>
                    <Button variant="ghost" type="button" onClick={onClose} disabled={form.processing}>Cancelar</Button>
                    <Button type="submit" form="new-perfume-form" disabled={form.processing}>
                        {form.processing && <Loader2 className="size-4 animate-spin" />}
                        Crear perfume
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
