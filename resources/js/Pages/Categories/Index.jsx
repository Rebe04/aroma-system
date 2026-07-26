import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Layers, MoreHorizontal, Pencil, Plus, Trash2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import StatusBadge from '@/Components/StatusBadge';
import ConfirmDialog from '@/Components/ConfirmDialog';
import ListSearch from '@/Components/ListSearch';
import Pagination from '@/Components/DataTable/Pagination';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatCurrency } from '@/lib/format';

export default function Index({ categories, filters, can }) {
    const [confirming, setConfirming] = useState(null);

    const navigate = (overrides) =>
        router.get(route('categories.index'), { ...filters, ...overrides, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['categories', 'filters'] });

    const del = () => {
        router.delete(route('categories.destroy', confirming.id), { preserveScroll: true });
        setConfirming(null);
    };

    return (
        <AppLayout title="Categorías" breadcrumbs={[{ label: 'Inventario' }]}>
            <PageHeader
                title="Categorías"
                action={can.create ? <Button asChild><Link href={route('categories.create')}><Plus className="size-4" />Nueva categoría</Link></Button> : null}
            />

            <Card className="rounded-lg">
                <CardContent className="p-6 pb-0">
                    <ListSearch routeName="categories.index" filters={filters} only={['categories', 'filters']} placeholder="Buscar por nombre" label="Buscar categorías" />
                </CardContent>

                {categories.data.length === 0 ? (
                    <EmptyState icon={Layers} title="No hay categorías que coincidan" description="Probá con otros filtros o creá una nueva." />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Nombre</TableHead>
                                        <TableHead className="text-right">Precio/oz</TableHead>
                                        <TableHead className="text-right">Perfumes</TableHead>
                                        <TableHead>Estado</TableHead>
                                        <TableHead className="w-12"><span className="sr-only">Acciones</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {categories.data.map((category) => (
                                        <TableRow key={category.id}>
                                            <TableCell className="font-medium">{category.name}</TableCell>
                                            <TableCell className="text-right font-medium tabular-nums">{formatCurrency(category.price_per_oz)}</TableCell>
                                            <TableCell className="text-right tabular-nums">{category.perfumes_count}</TableCell>
                                            <TableCell><StatusBadge isActive={category.is_active} deletedAt={null} /></TableCell>
                                            <TableCell>
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" aria-label={`Acciones para ${category.name}`}><MoreHorizontal className="size-4" /></Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="w-48">
                                                        <DropdownMenuItem asChild>
                                                            <Link href={route('categories.edit', category.id)}><Pencil className="size-4" />Editar</Link>
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem className="text-danger focus:text-danger" onSelect={() => setConfirming(category)}>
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
                        <Pagination meta={categories} />
                    </>
                )}
            </Card>

            {confirming && (
                <ConfirmDialog
                    open
                    onOpenChange={() => setConfirming(null)}
                    title="¿Eliminar categoría?"
                    description={`Se borra "${confirming.name}" del registro.`}
                    confirmLabel="Eliminar"
                    variant="danger"
                    onConfirm={del}
                />
            )}
        </AppLayout>
    );
}
