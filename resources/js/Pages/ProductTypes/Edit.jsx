import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import ProductTypeForm from '@/Components/ProductTypeForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Edit({ productType }) {
    const form = useForm({ name: productType.name, is_active: productType.is_active });

    const submit = (e) => {
        e.preventDefault();
        form.patch(route('product-types.update', productType.id));
    };

    return (
        <AppLayout title="Editar tipo de producto" breadcrumbs={[{ label: 'Inventario' }, { label: 'Tipos de producto', href: route('product-types.index') }]}>
            <PageHeader title="Editar tipo de producto" description={productType.name} />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <ProductTypeForm form={form} onSubmit={submit} submitLabel="Guardar cambios" footer={<Button asChild variant="ghost"><Link href={route('product-types.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
