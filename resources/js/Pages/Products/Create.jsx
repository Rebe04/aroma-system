import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import ProductForm from '@/Components/ProductForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Create({ typeOptions }) {
    const form = useForm({
        sku: '',
        product_type_id: typeOptions[0] ? String(typeOptions[0].value) : '',
        name: '',
        description: '',
        price: '',
        commission_per_unit: '0',
        image: null,
        is_active: true,
    });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('products.store'), { forceFormData: true });
    };

    return (
        <AppLayout title="Nuevo producto" breadcrumbs={[{ label: 'Inventario' }, { label: 'Productos', href: route('products.index') }]}>
            <PageHeader title="Nuevo producto" />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <ProductForm form={form} typeOptions={typeOptions} onSubmit={submit} submitLabel="Crear producto" footer={<Button asChild variant="ghost"><Link href={route('products.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
