import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import BranchForm from '@/Components/BranchForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Create() {
    const form = useForm({ name: '', address: '', phone: '', is_active: true });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('branches.store'));
    };

    return (
        <AppLayout title="Nueva sucursal" breadcrumbs={[{ label: 'Administración' }, { label: 'Sucursales', href: route('branches.index') }]}>
            <PageHeader title="Nueva sucursal" description="Cargá los datos del local." />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <BranchForm
                        form={form}
                        onSubmit={submit}
                        submitLabel="Crear sucursal"
                        footer={<Button asChild variant="ghost"><Link href={route('branches.index')}>Cancelar</Link></Button>}
                    />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
