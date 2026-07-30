import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import ProductForm from '@/Components/ProductForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Edit({ product, typeOptions }) {
    const form = useForm({
        _method: 'patch', // multipart no admite PATCH nativo; Laravel lo lee del cuerpo
        sku: product.sku ?? '',
        product_type_id: product.product_type_id ? String(product.product_type_id) : '',
        name: product.name,
        description: product.description ?? '',
        price: String(product.price),
        commission_per_unit: String(product.commission_per_unit),
        image: null,
        is_active: product.is_active,
    });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('products.update', product.id), { forceFormData: true });
    };

    return (
        <AppLayout title="Editar producto" breadcrumbs={[{ label: 'Inventario' }, { label: 'Productos', href: route('products.index') }]}>
            <PageHeader title="Editar producto" />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <ProductForm
                        form={form}
                        typeOptions={typeOptions}
                        onSubmit={submit}
                        submitLabel="Guardar cambios"
                        currentImageUrl={product.image_url}
                        footer={<Button asChild variant="ghost"><Link href={route('products.index')}>Cancelar</Link></Button>}
                    />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
