import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import ProductTypeForm from '@/Components/ProductTypeForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Create() {
    const form = useForm({ name: '', is_active: true });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('product-types.store'));
    };

    return (
        <AppLayout title="Nuevo tipo de producto" breadcrumbs={[{ label: 'Inventario' }, { label: 'Tipos de producto', href: route('product-types.index') }]}>
            <PageHeader title="Nuevo tipo de producto" />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <ProductTypeForm form={form} onSubmit={submit} submitLabel="Crear tipo" footer={<Button asChild variant="ghost"><Link href={route('product-types.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
