import { useForm, usePage } from '@inertiajs/react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export default function UpdateProfileInformation({ className = '' }) {
    const user = usePage().props.auth.user;

    const { data, setData, patch, errors, processing, recentlySuccessful } = useForm({
        name: user.name,
        email: user.email,
    });

    const submit = (e) => {
        e.preventDefault();

        patch(route('profile.update'));
    };

    return (
        <section className={className}>
            <header>
                <h2 className="text-lg font-medium text-foreground">Información del perfil</h2>

                <p className="mt-1 text-sm text-muted-foreground">
                    Actualizá el nombre y el correo electrónico de tu cuenta.
                </p>
            </header>

            <form onSubmit={submit} className="mt-6 space-y-6">
                <div>
                    <Label htmlFor="name">Nombre</Label>

                    <Input
                        id="name"
                        className="mt-1 block w-full"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        required
                        autoFocus
                        autoComplete="name"
                    />

                    {errors.name && <p className="mt-2 text-sm text-danger">{errors.name}</p>}
                </div>

                <div>
                    <Label htmlFor="email">Correo electrónico</Label>

                    <Input
                        id="email"
                        type="email"
                        className="mt-1 block w-full"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        required
                        autoComplete="username"
                    />

                    {errors.email && <p className="mt-2 text-sm text-danger">{errors.email}</p>}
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
