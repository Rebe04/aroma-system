import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Eye, EyeOff, Loader2 } from 'lucide-react';
import GuestLayout from '@/Layouts/GuestLayout';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Switch } from '@/Components/ui/switch';

export default function Login({ status }) {
    const [visible, setVisible] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const submit = (event) => {
        event.preventDefault();

        post(route('login'), { onFinish: () => reset('password') });
    };

    return (
        <GuestLayout title="Ingresar">
            <div className="space-y-1.5">
                <h1 className="text-2xl font-semibold text-foreground">Bienvenido</h1>
                <p className="text-sm text-muted-foreground">
                    Ingresa con tu cuenta para continuar.
                </p>
            </div>

            {status && (
                <p className="mt-4 rounded-md bg-success-soft px-3 py-2 text-sm text-success">
                    {status}
                </p>
            )}

            <form onSubmit={submit} className="mt-8 space-y-5">
                <div className="space-y-2">
                    <Label htmlFor="email">Correo electrónico</Label>
                    <Input
                        id="email"
                        type="email"
                        name="email"
                        value={data.email}
                        autoComplete="username"
                        autoFocus
                        required
                        aria-invalid={Boolean(errors.email)}
                        aria-describedby={errors.email ? 'email-error' : undefined}
                        onChange={(event) => setData('email', event.target.value)}
                    />
                    {errors.email && (
                        <p id="email-error" role="alert" className="text-sm text-danger">
                            {errors.email}
                        </p>
                    )}
                </div>

                <div className="space-y-2">
                    <Label htmlFor="password">Contraseña</Label>
                    <div className="relative">
                        <Input
                            id="password"
                            type={visible ? 'text' : 'password'}
                            name="password"
                            value={data.password}
                            autoComplete="current-password"
                            required
                            className="pr-10"
                            aria-invalid={Boolean(errors.password)}
                            aria-describedby={errors.password ? 'password-error' : undefined}
                            onChange={(event) => setData('password', event.target.value)}
                        />
                        <button
                            type="button"
                            onClick={() => setVisible((current) => !current)}
                            aria-label={visible ? 'Ocultar contraseña' : 'Mostrar contraseña'}
                            className="absolute inset-y-0 right-0 grid w-10 place-items-center text-muted-foreground hover:text-foreground"
                        >
                            {visible ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                        </button>
                    </div>
                    {errors.password && (
                        <p id="password-error" role="alert" className="text-sm text-danger">
                            {errors.password}
                        </p>
                    )}
                </div>

                <div className="flex items-center gap-2">
                    <Switch
                        id="remember"
                        checked={data.remember}
                        onCheckedChange={(checked) => setData('remember', checked)}
                    />
                    <Label htmlFor="remember" className="font-normal text-muted-foreground">
                        Mantener la sesión iniciada
                    </Label>
                </div>

                <Button type="submit" className="w-full" disabled={processing}>
                    {processing && <Loader2 className="size-4 animate-spin" />}
                    Ingresar
                </Button>
            </form>

            <p className="mt-6 text-center text-xs text-muted-foreground">
                ¿No tienes cuenta? Pídele a un administrador que te cree una.
            </p>
        </GuestLayout>
    );
}
