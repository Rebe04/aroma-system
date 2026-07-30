import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { MoreHorizontal, Pencil, Plus, Tags, Trash2 } from 'lucide-react';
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

export default function Index({ productTypes, filters, can }) {
    const [confirming, setConfirming] = useState(null);

    const del = () => {
        router.delete(route('product-types.destroy', confirming.id), { preserveScroll: true });
        setConfirming(null);
    };

    return (
        <AppLayout title="Tipos de producto" breadcrumbs={[{ label: 'Inventario' }]}>
            <PageHeader
                title="Tipos de producto"
                action={can.create ? <Button asChild><Link href={route('product-types.create')}><Plus className="size-4" />Nuevo tipo</Link></Button> : null}
            />

            <Card className="rounded-lg">
                <CardContent className="p-6 pb-0">
                    <ListSearch routeName="product-types.index" filters={filters} only={['productTypes', 'filters']} placeholder="Buscar por nombre" label="Buscar tipos de producto" />
                </CardContent>

                {productTypes.data.length === 0 ? (
                    <EmptyState icon={Tags} title="No hay tipos de producto que coincidan" description="Prueba con otros filtros o crea uno nuevo." />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Nombre</TableHead>
                                        <TableHead className="text-right">Productos</TableHead>
                                        <TableHead>Estado</TableHead>
                                        <TableHead className="w-12"><span className="sr-only">Acciones</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {productTypes.data.map((type) => (
                                        <TableRow key={type.id}>
                                            <TableCell className="font-medium">{type.name}</TableCell>
                                            <TableCell className="text-right tabular-nums">{type.products_count}</TableCell>
                                            <TableCell><StatusBadge isActive={type.is_active} deletedAt={null} /></TableCell>
                                            <TableCell>
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" aria-label={`Acciones para ${type.name}`}><MoreHorizontal className="size-4" /></Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="w-48">
                                                        <DropdownMenuItem asChild>
                                                            <Link href={route('product-types.edit', type.id)}><Pencil className="size-4" />Editar</Link>
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem className="text-danger focus:text-danger" onSelect={() => setConfirming(type)}>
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
                        <Pagination meta={productTypes} />
                    </>
                )}
            </Card>

            {confirming && (
                <ConfirmDialog
                    open
                    onOpenChange={() => setConfirming(null)}
                    title="¿Eliminar tipo de producto?"
                    description={`Se borra "${confirming.name}" del registro. Los productos que lo usaban quedan sin tipo.`}
                    confirmLabel="Eliminar"
                    variant="danger"
                    onConfirm={del}
                />
            )}
        </AppLayout>
    );
}
