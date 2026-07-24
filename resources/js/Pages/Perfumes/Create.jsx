import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import PerfumeForm from '@/Components/PerfumeForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Create() {
    const form = useForm({ name: '', description: '', is_active: true });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('perfumes.store'));
    };

    return (
        <AppLayout title="Nuevo perfume" breadcrumbs={[{ label: 'Inventario' }, { label: 'Perfumes', href: route('perfumes.index') }]}>
            <PageHeader title="Nuevo perfume" description="El código único se genera solo." />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <PerfumeForm form={form} onSubmit={submit} submitLabel="Crear perfume" footer={<Button asChild variant="ghost"><Link href={route('perfumes.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
