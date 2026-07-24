import { useForm, usePage } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export default function UpdateProfileInformationForm() {
    const { auth } = usePage().props;

    const { data, setData, patch, processing, errors } = useForm({
        name: auth.user.name,
        email: auth.user.email,
    });

    const submit = (event) => {
        event.preventDefault();

        patch(route('profile.update'));
    };

    return (
        <form onSubmit={submit} className="space-y-5">
            <div className="space-y-2">
                <Label htmlFor="profile-name">Nombre</Label>
                <Input
                    id="profile-name"
                    value={data.name}
                    autoComplete="name"
                    required
                    aria-invalid={Boolean(errors.name)}
                    onChange={(event) => setData('name', event.target.value)}
                />
                {errors.name && (
                    <p role="alert" className="text-sm text-danger">
                        {errors.name}
                    </p>
                )}
            </div>

            <div className="space-y-2">
                <Label htmlFor="profile-email">Correo electrónico</Label>
                <Input
                    id="profile-email"
                    type="email"
                    value={data.email}
                    autoComplete="email"
                    required
                    aria-invalid={Boolean(errors.email)}
                    onChange={(event) => setData('email', event.target.value)}
                />
                {errors.email && (
                    <p role="alert" className="text-sm text-danger">
                        {errors.email}
                    </p>
                )}
            </div>

            <Button type="submit" disabled={processing}>
                {processing && <Loader2 className="size-4 animate-spin" />}
                Guardar
            </Button>
        </form>
    );
}
