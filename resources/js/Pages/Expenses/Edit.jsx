import { Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import ExpenseForm from '@/Components/ExpenseForm';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';

export default function Edit({ expense, branches, categories }) {
    const form = useForm({
        branch_id: expense.branch_id,
        category: expense.category,
        concept: expense.concept,
        amount: expense.amount,
        quantity: expense.quantity ?? '',
        unit: expense.unit ?? '',
        spent_at: expense.spent_at,
    });

    const submit = (e) => {
        e.preventDefault();
        form.patch(route('expenses.update', expense.id));
    };

    return (
        <AppLayout title="Editar gasto" breadcrumbs={[{ label: 'Finanzas' }, { label: 'Gastos', href: route('expenses.index') }]}>
            <PageHeader title="Editar gasto" description={expense.concept} />
            <Card className="rounded-lg">
                <CardContent className="p-6">
                    <ExpenseForm form={form} branches={branches} categories={categories} onSubmit={submit} submitLabel="Guardar cambios" footer={<Button asChild variant="ghost"><Link href={route('expenses.index')}>Cancelar</Link></Button>} />
                </CardContent>
            </Card>
        </AppLayout>
    );
}
