import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import BranchForm from '@/Components/BranchForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Edit({ branch }) {
    const form = useForm({
        name: branch.name,
        address: branch.address ?? '',
        phone: branch.phone ?? '',
        is_active: branch.is_active,
    });

    const submit = (e) => {
        e.preventDefault();
        form.patch(route('branches.update', branch.id));
    };

    return (
        <AppLayout title="Editar sucursal" breadcrumbs={[{ label: 'Administración' }, { label: 'Sucursales', href: route('branches.index') }]}>
            <PageHeader title="Editar sucursal" description={branch.name} />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <BranchForm
                        form={form}
                        onSubmit={submit}
                        submitLabel="Guardar cambios"
                        footer={<Button asChild variant="ghost"><Link href={route('branches.index')}>Cancelar</Link></Button>}
                    />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
