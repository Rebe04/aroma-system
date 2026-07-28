import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Label } from '@/Components/ui/label';
import { Textarea } from '@/Components/ui/textarea';

export default function PayrollVoidDialog({ payment, sellerName, open, onOpenChange }) {
    const form = useForm({ void_reason: '' });
    const { data, setData, processing, errors } = form;

    const submit = (e) => {
        e.preventDefault();
        form.patch(route('payroll-payments.void', payment.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>¿Anular el pago {payment.folio}?</DialogTitle>
                    <DialogDescription>
                        El pago de {sellerName} queda sin efecto y el ciclo vuelve a estar pendiente.
                        El desprendible se sigue pudiendo descargar, marcado como anulado.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="void_reason">Motivo</Label>
                        <Textarea
                            id="void_reason"
                            rows={2}
                            maxLength={500}
                            value={data.void_reason}
                            onChange={(e) => setData('void_reason', e.target.value)}
                            aria-invalid={Boolean(errors.void_reason)}
                        />
                        {errors.void_reason && <p role="alert" className="text-sm text-danger">{errors.void_reason}</p>}
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>Cancelar</Button>
                        <Button type="submit" variant="destructive" disabled={processing || data.void_reason.trim() === ''}>
                            {processing && <Loader2 className="size-4 animate-spin" />}
                            Anular pago
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
