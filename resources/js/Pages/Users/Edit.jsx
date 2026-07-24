import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { KeyRound } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import UserForm from '@/Components/UserForm';
import ResetPasswordDialog from '@/Components/ResetPasswordDialog';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Edit({ user, roleOptions, branchOptions, canResetPassword, isSelf }) {
    const [resetting, setResetting] = useState(false);

    const form = useForm({
        name: user.name,
        email: user.email,
        role: user.role,
        branch_id: user.branch_id ?? null,
        is_active: user.is_active,
    });

    const submit = (event) => {
        event.preventDefault();

        form.patch(route('users.update', user.id));
    };

    return (
        <AppLayout
            title={user.name}
            breadcrumbs={[
                { label: 'Administración' },
                { label: 'Usuarios', href: route('users.index') },
            ]}
        >
            <PageHeader
                title="Editar usuario"
                description="Los cambios se aplican en el próximo ingreso del usuario."
                action={
                    canResetPassword && (
                        <Button variant="outline" onClick={() => setResetting(true)}>
                            <KeyRound className="size-4" />
                            Restablecer contraseña
                        </Button>
                    )
                }
            />

            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <UserForm
                        form={form}
                        roleOptions={roleOptions}
                        branchOptions={branchOptions}
                        mode="edit"
                        isSelf={isSelf}
                        onSubmit={submit}
                        submitLabel="Guardar cambios"
                        footer={
                            <Button asChild variant="ghost">
                                <Link href={route('users.index')}>Cancelar</Link>
                            </Button>
                        }
                    />
                </CardContent>
            </Card>

            {resetting && (
                <ResetPasswordDialog user={user} onClose={() => setResetting(false)} />
            )}
        </AppLayout>
    );
}
