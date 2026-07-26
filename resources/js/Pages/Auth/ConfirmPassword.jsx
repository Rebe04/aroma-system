import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import GuestLayout from '@/Layouts/GuestLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export default function ConfirmPassword() {
    const { data, setData, post, processing, errors, reset } = useForm({ password: '' });

    const submit = (event) => {
        event.preventDefault();

        post(route('password.confirm'), { onFinish: () => reset('password') });
    };

    return (
        <GuestLayout title="Confirmar contraseña">
            <h1 className="text-2xl font-semibold text-foreground">Confirma tu contraseña</h1>
            <p className="mt-1.5 text-sm text-muted-foreground">
                Es una zona segura. Vuelve a ingresar tu contraseña para continuar.
            </p>

            <form onSubmit={submit} className="mt-8 space-y-5">
                <div className="space-y-2">
                    <Label htmlFor="password">Contraseña</Label>
                    <Input
                        id="password"
                        type="password"
                        name="password"
                        value={data.password}
                        autoComplete="current-password"
                        autoFocus
                        required
                        aria-invalid={Boolean(errors.password)}
                        aria-describedby={errors.password ? 'password-error' : undefined}
                        onChange={(event) => setData('password', event.target.value)}
                    />
                    {errors.password && (
                        <p id="password-error" role="alert" className="text-sm text-danger">
                            {errors.password}
                        </p>
                    )}
                </div>

                <Button type="submit" className="w-full" disabled={processing}>
                    {processing && <Loader2 className="size-4 animate-spin" />}
                    Confirmar
                </Button>
            </form>
        </GuestLayout>
    );
}
