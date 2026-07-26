import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { MoreHorizontal, Pencil, Plus, Trash2, Wallet } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import ConfirmDialog from '@/Components/ConfirmDialog';
import ListSearch from '@/Components/ListSearch';
import Pagination from '@/Components/DataTable/Pagination';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatCurrency, formatDate } from '@/lib/format';

const TONE_CLASS = {
    primary: 'bg-primary-soft text-primary',
    secondary: 'bg-secondary-soft text-secondary',
    info: 'bg-info-soft text-info',
    warning: 'bg-warning-soft text-warning',
};

export default function Index({ expenses, filters, branches, categories }) {
    const [confirming, setConfirming] = useState(null);

    const navigate = (overrides) =>
        router.get(route('expenses.index'), { ...filters, ...overrides, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['expenses', 'filters'] });

    const del = () => {
        router.delete(route('expenses.destroy', confirming.id), { preserveScroll: true });
        setConfirming(null);
    };

    return (
        <AppLayout title="Gastos" breadcrumbs={[{ label: 'Finanzas' }]}>
            <PageHeader
                title="Gastos"
                description="Alcohol, feromonas, insumos y otros gastos por sucursal."
                action={<Button asChild><Link href={route('expenses.create')}><Plus className="size-4" />Nuevo gasto</Link></Button>}
            />

            <Card className="rounded-lg">
                <CardContent className="flex flex-wrap items-center gap-3 p-6 pb-0">
                    <ListSearch routeName="expenses.index" filters={filters} only={['expenses', 'filters']} placeholder="Buscar por concepto" label="Buscar gastos" />
                    <Select value={filters.branch ? String(filters.branch) : 'todos'} onValueChange={(v) => navigate({ branch: v === 'todos' ? null : v })}>
                        <SelectTrigger className="w-48" aria-label="Filtrar por sucursal"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="todos">Todas las sucursales</SelectItem>
                            {branches.map((b) => <SelectItem key={b.id} value={String(b.id)}>{b.name}</SelectItem>)}
                        </SelectContent>
                    </Select>
                    <Select value={filters.category || 'todos'} onValueChange={(v) => navigate({ category: v === 'todos' ? '' : v })}>
                        <SelectTrigger className="w-44" aria-label="Filtrar por categoría"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="todos">Todas las categorías</SelectItem>
                            {categories.map((c) => <SelectItem key={c.value} value={c.value}>{c.label}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </CardContent>

                {expenses.data.length === 0 ? (
                    <EmptyState icon={Wallet} title="No hay gastos que coincidan" description="Prueba con otros filtros o registra uno nuevo." />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Fecha</TableHead>
                                        <TableHead>Concepto</TableHead>
                                        <TableHead>Categoría</TableHead>
                                        <TableHead>Sucursal</TableHead>
                                        <TableHead className="text-right">Monto</TableHead>
                                        <TableHead className="w-12"><span className="sr-only">Acciones</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {expenses.data.map((expense) => (
                                        <TableRow key={expense.id}>
                                            <TableCell className="tabular-nums text-muted-foreground">{formatDate(expense.spent_at)}</TableCell>
                                            <TableCell>
                                                <p className="font-medium">{expense.concept}</p>
                                                {expense.quantity && <p className="text-xs text-muted-foreground">{expense.quantity} {expense.unit}</p>}
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant="outline" className={TONE_CLASS[expense.category_tone] ?? TONE_CLASS.primary}>{expense.category_label}</Badge>
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">{expense.branch}</TableCell>
                                            <TableCell className="text-right font-medium tabular-nums">{formatCurrency(expense.amount)}</TableCell>
                                            <TableCell>
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" aria-label={`Acciones para ${expense.concept}`}><MoreHorizontal className="size-4" /></Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="w-48">
                                                        <DropdownMenuItem asChild>
                                                            <Link href={route('expenses.edit', expense.id)}><Pencil className="size-4" />Editar</Link>
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem className="text-danger focus:text-danger" onSelect={() => setConfirming(expense)}>
                                                            <Trash2 className="size-4" />Eliminar
                                                        </DropdownMenuItem>
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                        <Pagination meta={expenses} />
                    </>
                )}
            </Card>

            {confirming && (
                <ConfirmDialog
                    open
                    onOpenChange={() => setConfirming(null)}
                    title="¿Eliminar gasto?"
                    description={`Se borra "${confirming.concept}" del registro.`}
                    confirmLabel="Eliminar"
                    variant="danger"
                    onConfirm={del}
                />
            )}
        </AppLayout>
    );
}
