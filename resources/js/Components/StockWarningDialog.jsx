import { AlertTriangle } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/Components/ui/dialog';

export default function StockWarningDialog({ shortages, onConfirm, onCancel, processing }) {
    return (
        <Dialog open onOpenChange={(open) => !open && onCancel()}>
            <DialogContent>
                <DialogHeader>
                    <div className="mx-auto grid size-12 place-items-center rounded-full bg-warning-soft text-warning"><AlertTriangle className="size-6" /></div>
                    <DialogTitle className="text-center">Sin existencias en el sistema</DialogTitle>
                    <DialogDescription className="text-center">
                        Estos componentes no tienen stock cargado. Puede que quede en físico; si continúas, el sistema quedará en negativo (recuerda reabastecer).
                    </DialogDescription>
                </DialogHeader>
                <ul className="rounded-lg bg-muted/50 p-4 text-sm">
                    {shortages.map((name) => <li key={name} className="py-0.5">• {name}</li>)}
                </ul>
                <DialogFooter>
                    <Button variant="ghost" onClick={onCancel} disabled={processing}>Cancelar venta</Button>
                    <Button onClick={onConfirm} disabled={processing}>Continuar al cobro</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
