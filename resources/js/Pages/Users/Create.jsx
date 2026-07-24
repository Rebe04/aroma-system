import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import UserForm from '@/Components/UserForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Create({ roleOptions, branchOptions }) {
    const form = useForm({
        name: '',
        email: '',
        role: roleOptions.at(-1)?.value ?? '',
        branch_id: null,
        password: '',
        password_confirmation: '',
        is_active: true,
    });

    const submit = (event) => {
        event.preventDefault();

        form.post(route('users.store'));
    };

    return (
        <AppLayout
            title="Nuevo usuario"
            breadcrumbs={[
                { label: 'Administración' },
                { label: 'Usuarios', href: route('users.index') },
            ]}
        >
            <PageHeader
                title="Nuevo usuario"
                description="La cuenta queda lista para ingresar apenas la creás."
            />

            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <UserForm
                        form={form}
                        roleOptions={roleOptions}
                        branchOptions={branchOptions}
                        mode="create"
                        onSubmit={submit}
                        submitLabel="Crear usuario"
                        footer={
                            <Button asChild variant="ghost">
                                <Link href={route('users.index')}>Cancelar</Link>
                            </Button>
                        }
                    />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
