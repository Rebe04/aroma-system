import { useForm } from '@inertiajs/react';
import { useRef } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export default function UpdatePasswordForm({ className = '' }) {
    const passwordInput = useRef();
    const currentPasswordInput = useRef();

    const { data, setData, errors, put, reset, processing, recentlySuccessful } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const updatePassword = (e) => {
        e.preventDefault();

        put(route('password.update'), {
            preserveScroll: true,
            onSuccess: () => reset(),
            onError: (errors) => {
                if (errors.password) {
                    reset('password', 'password_confirmation');
                    passwordInput.current.focus();
                }

                if (errors.current_password) {
                    reset('current_password');
                    currentPasswordInput.current.focus();
                }
            },
        });
    };

    return (
        <section className={className}>
            <header>
                <h2 className="text-lg font-medium text-foreground">Actualizar contraseña</h2>

                <p className="mt-1 text-sm text-muted-foreground">
                    Usá una contraseña larga y aleatoria para mantener tu cuenta segura.
                </p>
            </header>

            <form onSubmit={updatePassword} className="mt-6 space-y-6">
                <div>
                    <Label htmlFor="current_password">Contraseña actual</Label>

                    <Input
                        id="current_password"
                        ref={currentPasswordInput}
                        value={data.current_password}
                        onChange={(e) => setData('current_password', e.target.value)}
                        type="password"
                        className="mt-1 block w-full"
                        autoComplete="current-password"
                    />

                    {errors.current_password && (
                        <p className="mt-2 text-sm text-danger">{errors.current_password}</p>
                    )}
                </div>

                <div>
                    <Label htmlFor="password">Nueva contraseña</Label>

                    <Input
                        id="password"
                        ref={passwordInput}
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                        type="password"
                        className="mt-1 block w-full"
                        autoComplete="new-password"
                    />

                    {errors.password && <p className="mt-2 text-sm text-danger">{errors.password}</p>}
                </div>

                <div>
                    <Label htmlFor="password_confirmation">Confirmar contraseña</Label>

                    <Input
                        id="password_confirmation"
                        value={data.password_confirmation}
                        onChange={(e) => setData('password_confirmation', e.target.value)}
                        type="password"
                        className="mt-1 block w-full"
                        autoComplete="new-password"
                    />

                    {errors.password_confirmation && (
                        <p className="mt-2 text-sm text-danger">{errors.password_confirmation}</p>
                    )}
                </div>

                <div className="flex items-center gap-4">
                    <Button disabled={processing}>Guardar</Button>

                    {recentlySuccessful && (
                        <p className="text-sm text-muted-foreground">Guardado.</p>
                    )}
                </div>
            </form>
        </section>
    );
}
