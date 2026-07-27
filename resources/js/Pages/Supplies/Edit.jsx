import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import SupplyForm from '@/Components/SupplyForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Edit({ supply, typeOptions, unitOptions }) {
    const form = useForm({ type: supply.type, unit: supply.unit, name: supply.name, price: supply.price ?? '', capacity_ml: supply.capacity_ml ?? '', image: null, is_active: supply.is_active });

    const submit = (e) => {
        e.preventDefault();
        // transform() sets a ref and returns undefined in @inertiajs/react — it is not chainable like Vue's.
        form.transform((d) => ({ ...d, _method: 'put' }));
        form.post(route('supplies.update', supply.id), { forceFormData: true });
    };

    return (
        <AppLayout title="Editar insumo" breadcrumbs={[{ label: 'Inventario' }, { label: 'Insumos', href: route('supplies.index') }]}>
            <PageHeader title="Editar insumo" description={supply.name} />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <SupplyForm form={form} typeOptions={typeOptions} unitOptions={unitOptions} onSubmit={submit} submitLabel="Guardar cambios" currentImageUrl={supply.image_url} footer={<Button asChild variant="ghost"><Link href={route('supplies.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
