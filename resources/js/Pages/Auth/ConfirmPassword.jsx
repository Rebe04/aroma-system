import { useForm } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import GuestLayout from '@/Layouts/GuestLayout';

export default function ConfirmPassword() {
    const { data, setData, post, processing, errors, reset } = useForm({
        password: '',
    });

    const submit = (e) => {
        e.preventDefault();

        post(route('password.confirm'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <GuestLayout title="Confirmar contraseña">
            <div className="mb-4 text-sm text-muted-foreground">
                Esta es un área segura de la aplicación. Confirmá tu contraseña antes de continuar.
            </div>

            <form onSubmit={submit} className="space-y-4">
                <div>
                    <Label htmlFor="password">Contraseña</Label>

                    <Input
                        id="password"
                        type="password"
                        name="password"
                        value={data.password}
                        className="mt-1 block w-full"
                        autoFocus
                        onChange={(e) => setData('password', e.target.value)}
                    />

                    {errors.password && <p className="mt-2 text-sm text-danger">{errors.password}</p>}
                </div>

                <div className="flex items-center justify-end">
                    <Button disabled={processing}>Confirmar</Button>
                </div>
            </form>
        </GuestLayout>
    );
}
