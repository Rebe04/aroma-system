import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export default function ResetPasswordDialog({ user, onClose }) {
    const { data, setData, patch, processing, errors, reset } = useForm({
        password: '',
        password_confirmation: '',
    });

    const submit = (event) => {
        event.preventDefault();

        patch(route('users.password', user.id), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    };

    return (
        <Dialog open onOpenChange={onClose}>
            <DialogContent>
                <form onSubmit={submit}>
                    <DialogHeader>
                        <DialogTitle>Restablecer contraseña</DialogTitle>
                        <DialogDescription>
                            Definí una contraseña nueva para {user.name}. Avisale por un canal
                            seguro; el sistema no envía correos.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="space-y-4 py-4">
                        <div className="space-y-2">
                            <Label htmlFor="new-password">Nueva contraseña</Label>
                            <Input
                                id="new-password"
                                type="password"
                                value={data.password}
                                autoComplete="new-password"
                                required
                                aria-invalid={Boolean(errors.password)}
                                onChange={(event) => setData('password', event.target.value)}
                            />
                            {errors.password && (
                                <p role="alert" className="text-sm text-danger">
                                    {errors.password}
                                </p>
                            )}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="new-password-confirmation">Repetir contraseña</Label>
                            <Input
                                id="new-password-confirmation"
                                type="password"
                                value={data.password_confirmation}
                                autoComplete="new-password"
                                required
                                onChange={(event) =>
                                    setData('password_confirmation', event.target.value)
                                }
                            />
                        </div>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose} disabled={processing}>
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <Loader2 className="size-4 animate-spin" />}
                            Restablecer
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
