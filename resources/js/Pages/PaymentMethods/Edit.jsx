import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import PaymentMethodForm from '@/Components/PaymentMethodForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Edit({ method, surchargeTypes }) {
    const form = useForm({
        name: method.name,
        sort_order: method.sort_order,
        is_active: method.is_active,
        counts_as_cash: method.counts_as_cash,
        collects_reference: method.collects_reference,
        reference_required: method.reference_required,
        surcharge_type: method.surcharge_type,
        surcharge_value: method.surcharge_value ?? '',
    });

    const submit = (e) => {
        e.preventDefault();
        form.put(route('payment-methods.update', method.id));
    };

    return (
        <AppLayout title="Editar medio de pago" breadcrumbs={[{ label: 'Administración' }, { label: 'Medios de pago', href: route('payment-methods.index') }]}>
            <PageHeader title="Editar medio de pago" description={method.name} />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <PaymentMethodForm form={form} surchargeTypes={surchargeTypes} onSubmit={submit} submitLabel="Guardar cambios" footer={<Button asChild variant="ghost"><Link href={route('payment-methods.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
