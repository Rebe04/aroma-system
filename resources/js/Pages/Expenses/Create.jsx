import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import ExpenseForm from '@/Components/ExpenseForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Create({ branches, categories }) {
    const today = new Date().toISOString().slice(0, 10);
    const form = useForm({ branch_id: branches[0]?.id ?? '', category: categories[0]?.value ?? '', concept: '', amount: '', quantity: '', unit: '', spent_at: today });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('expenses.store'));
    };

    return (
        <AppLayout title="Nuevo gasto" breadcrumbs={[{ label: 'Finanzas' }, { label: 'Gastos', href: route('expenses.index') }]}>
            <PageHeader title="Nuevo gasto" description="Registra un gasto o insumo de la sucursal." />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <ExpenseForm form={form} branches={branches} categories={categories} onSubmit={submit} submitLabel="Registrar gasto" footer={<Button asChild variant="ghost"><Link href={route('expenses.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
