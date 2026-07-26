import { useForm } from '@inertiajs/react';
import { Loader2, PlayCircle } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export default function OpenShiftPanel({ canOpen }) {
    const form = useForm({ opening_float: '' });
    const submit = (e) => {
        e.preventDefault();
        form.post(route('shifts.open'), { preserveScroll: true });
    };

    return (
        <Card className="mx-auto max-w-md rounded-lg">
            <CardContent className="space-y-6 p-8 text-center">
                <span className="mx-auto grid size-14 place-items-center rounded-2xl bg-primary-soft text-primary"><PlayCircle className="size-7" /></span>
                <div>
                    <h2 className="text-lg font-semibold">Abre tu turno</h2>
                    <p className="text-sm text-muted-foreground">Registra el fondo inicial de la caja para empezar a vender.</p>
                </div>
                {canOpen ? (
                    <form onSubmit={submit} className="space-y-4 text-left">
                        <div className="space-y-2">
                            <Label htmlFor="opening_float">Fondo inicial</Label>
                            <Input id="opening_float" type="number" step="0.01" min="0" inputMode="decimal" value={form.data.opening_float} autoFocus required aria-invalid={Boolean(form.errors.opening_float)} onChange={(e) => form.setData('opening_float', e.target.value)} />
                            {form.errors.opening_float && <p role="alert" className="text-sm text-danger">{form.errors.opening_float}</p>}
                        </div>
                        <Button type="submit" className="w-full" disabled={form.processing}>
                            {form.processing && <Loader2 className="size-4 animate-spin" />}Abrir turno
                        </Button>
                    </form>
                ) : (
                    <p className="text-sm text-danger">Necesitas una sucursal asignada para abrir turno. Pídesela a un administrador.</p>
                )}
            </CardContent>
        </Card>
    );
}
