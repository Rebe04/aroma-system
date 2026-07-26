import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import SupplyForm from '@/Components/SupplyForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Create({ typeOptions, unitOptions }) {
    const form = useForm({ type: typeOptions[0]?.value ?? 'envase', unit: unitOptions[0]?.value ?? 'unidad', name: '', price: '', capacity_ml: '', image: null, is_active: true });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('supplies.store'), { forceFormData: true });
    };

    return (
        <AppLayout title="Nuevo insumo" breadcrumbs={[{ label: 'Inventario' }, { label: 'Insumos', href: route('supplies.index') }]}>
            <PageHeader title="Nuevo insumo" />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <SupplyForm form={form} typeOptions={typeOptions} unitOptions={unitOptions} onSubmit={submit} submitLabel="Crear insumo" footer={<Button asChild variant="ghost"><Link href={route('supplies.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
