import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import PaymentMethodForm from '@/Components/PaymentMethodForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Create({ surchargeTypes }) {
    const form = useForm({
        name: '', sort_order: 0, is_active: true, counts_as_cash: false,
        collects_reference: false, reference_required: false,
        surcharge_type: null, surcharge_value: '',
    });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('payment-methods.store'));
    };

    return (
        <AppLayout title="Nuevo medio de pago" breadcrumbs={[{ label: 'Administración' }, { label: 'Medios de pago', href: route('payment-methods.index') }]}>
            <PageHeader title="Nuevo medio de pago" />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <PaymentMethodForm form={form} surchargeTypes={surchargeTypes} onSubmit={submit} submitLabel="Crear medio de pago" footer={<Button asChild variant="ghost"><Link href={route('payment-methods.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
