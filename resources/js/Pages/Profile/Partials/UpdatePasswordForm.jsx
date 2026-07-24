import { useForm } from '@inertiajs/react';
import { useRef } from 'react';
import { Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

export default function UpdatePasswordForm() {
    const currentRef = useRef(null);
    const newRef = useRef(null);

    const { data, setData, put, processing, errors, reset } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const submit = (event) => {
        event.preventDefault();

        put(route('password.update'), {
            preserveScroll: true,
            onSuccess: () => reset(),
            onError: (bag) => {
                // Send focus to whichever field the server rejected.
                if (bag.password) {
                    reset('password', 'password_confirmation');
                    newRef.current?.focus();
                }

                if (bag.current_password) {
                    reset('current_password');
                    currentRef.current?.focus();
                }
            },
        });
    };

    const fields = [
        {
            id: 'current_password',
            label: 'Contraseña actual',
            ref: currentRef,
            autoComplete: 'current-password',
        },
        { id: 'password', label: 'Nueva contraseña', ref: newRef, autoComplete: 'new-password' },
        {
            id: 'password_confirmation',
            label: 'Repetir nueva contraseña',
            ref: null,
            autoComplete: 'new-password',
        },
    ];

    return (
        <form onSubmit={submit} className="space-y-5">
            {fields.map((field) => (
                <div key={field.id} className="space-y-2">
                    <Label htmlFor={field.id}>{field.label}</Label>
                    <Input
                        id={field.id}
                        ref={field.ref}
                        type="password"
                        value={data[field.id]}
                        autoComplete={field.autoComplete}
                        required
                        aria-invalid={Boolean(errors[field.id])}
                        onChange={(event) => setData(field.id, event.target.value)}
                    />
                    {errors[field.id] && (
                        <p role="alert" className="text-sm text-danger">
                            {errors[field.id]}
                        </p>
                    )}
                </div>
            ))}

            <Button type="submit" disabled={processing}>
                {processing && <Loader2 className="size-4 animate-spin" />}
                Cambiar contraseña
            </Button>
        </form>
    );
}
