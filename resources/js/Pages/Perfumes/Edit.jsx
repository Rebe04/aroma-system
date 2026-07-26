import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import PerfumeForm from '@/Components/PerfumeForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Edit({ perfume, categoryOptions }) {
    const form = useForm({
        name: perfume.name,
        description: perfume.description ?? '',
        category_id: perfume.category_id ?? '',
        is_active: perfume.is_active,
    });

    const submit = (e) => {
        e.preventDefault();
        form.patch(route('perfumes.update', perfume.id));
    };

    return (
        <AppLayout title="Editar perfume" breadcrumbs={[{ label: 'Inventario' }, { label: 'Perfumes', href: route('perfumes.index') }]}>
            <PageHeader title="Editar perfume" description={`Código ${perfume.uuid}`} />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <PerfumeForm form={form} onSubmit={submit} submitLabel="Guardar cambios" categoryOptions={categoryOptions} footer={<Button asChild variant="ghost"><Link href={route('perfumes.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
