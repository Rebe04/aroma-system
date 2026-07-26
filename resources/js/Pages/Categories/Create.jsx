import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import CategoryForm from '@/Components/CategoryForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Create() {
    const form = useForm({ name: '', price_per_oz: '', is_active: true });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('categories.store'));
    };

    return (
        <AppLayout title="Nueva categoría" breadcrumbs={[{ label: 'Inventario' }, { label: 'Categorías', href: route('categories.index') }]}>
            <PageHeader title="Nueva categoría" />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <CategoryForm form={form} onSubmit={submit} submitLabel="Crear categoría" footer={<Button asChild variant="ghost"><Link href={route('categories.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
