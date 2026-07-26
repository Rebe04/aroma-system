import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import CategoryForm from '@/Components/CategoryForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Edit({ category }) {
    const form = useForm({ name: category.name, price_per_oz: category.price_per_oz, is_active: category.is_active });

    const submit = (e) => {
        e.preventDefault();
        form.put(route('categories.update', category.id));
    };

    return (
        <AppLayout title="Editar categoría" breadcrumbs={[{ label: 'Inventario' }, { label: 'Categorías', href: route('categories.index') }]}>
            <PageHeader title="Editar categoría" description={category.name} />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <CategoryForm form={form} onSubmit={submit} submitLabel="Guardar cambios" footer={<Button asChild variant="ghost"><Link href={route('categories.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
