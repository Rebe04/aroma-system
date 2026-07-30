import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { HandCoins, MoreHorizontal, Package, PackageX, Pencil, Plus, Trash2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import ConfirmDialog from '@/Components/ConfirmDialog';
import ListSearch from '@/Components/ListSearch';
import Pagination from '@/Components/DataTable/Pagination';
import StatCard from '@/Components/StatCard';
import StatusBadge from '@/Components/StatusBadge';
import SupplyImage from '@/Components/SupplyImage';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatCurrency } from '@/lib/format';

export default function Index({ products, filters, typeOptions, stats, can }) {
    const [confirming, setConfirming] = useState(null);

    const navigate = (overrides) =>
        router.get(route('products.index'), { ...filters, ...overrides, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['products', 'filters'] });

    const del = () => {
        router.delete(route('products.destroy', confirming.id), { preserveScroll: true });
        setConfirming(null);
    };

    return (
        <AppLayout title="Productos" breadcrumbs={[{ label: 'Inventario' }]}>
            <PageHeader
                title="Productos"
                action={can.create ? <Button asChild><Link href={route('products.create')}><Plus className="size-4" />Nuevo producto</Link></Button> : null}
            />

            <div className="@container">
                <div className="grid gap-4 @md:grid-cols-2 @3xl:grid-cols-3">
                    <StatCard label="Productos" value={stats.products} icon={Package} tone="primary" />
                    <StatCard label="Con comisión" value={stats.commissioned} icon={HandCoins} tone="secondary" />
                    <StatCard label="Inactivos" value={stats.inactive} icon={PackageX} tone="warning" />
                </div>
            </div>

            <Card className="rounded-lg">
                <CardContent className="flex flex-wrap items-center gap-3 p-6 pb-0">
                    <ListSearch routeName="products.index" filters={filters} only={['products', 'filters']} placeholder="Buscar por nombre o código" label="Buscar productos" />
                    <Select value={filters.type ? String(filters.type) : 'todos'} onValueChange={(v) => navigate({ type: v === 'todos' ? '' : v })}>
                        <SelectTrigger className="w-48" aria-label="Filtrar por tipo"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="todos">Todos los tipos</SelectItem>
                            {typeOptions.map((t) => <SelectItem key={t.value} value={String(t.value)}>{t.label}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </CardContent>

                {products.data.length === 0 ? (
                    <EmptyState icon={Package} title="No hay productos que coincidan" description="Prueba con otros filtros o crea uno nuevo." />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead><span className="sr-only">Imagen</span></TableHead>
                                        <TableHead>Nombre</TableHead>
                                        <TableHead>SKU</TableHead>
                                        <TableHead>Tipo</TableHead>
                                        <TableHead className="text-right">Precio</TableHead>
                                        <TableHead className="text-right">Comisión/u</TableHead>
                                        <TableHead>Estado</TableHead>
                                        <TableHead className="w-12"><span className="sr-only">Acciones</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {products.data.map((product) => (
                                        <TableRow key={product.id}>
                                            <TableCell>
                                                <SupplyImage url={product.image_url} alt={product.name} />
                                            </TableCell>
                                            <TableCell className="font-medium">{product.name}</TableCell>
                                            <TableCell className="text-muted-foreground">{product.sku ?? '—'}</TableCell>
                                            <TableCell>{product.type}</TableCell>
                                            <TableCell className="text-right font-medium tabular-nums">{formatCurrency(product.price)}</TableCell>
                                            <TableCell className="text-right font-medium tabular-nums">
                                                {product.commission_per_unit > 0 ? formatCurrency(product.commission_per_unit) : '—'}
                                            </TableCell>
                                            <TableCell><StatusBadge isActive={product.is_active} deletedAt={null} /></TableCell>
                                            <TableCell>
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" aria-label={`Acciones para ${product.name}`}><MoreHorizontal className="size-4" /></Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="w-48">
                                                        <DropdownMenuItem asChild>
                                                            <Link href={route('products.edit', product.id)}><Pencil className="size-4" />Editar</Link>
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem className="text-danger focus:text-danger" onSelect={() => setConfirming(product)}>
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
                        <Pagination meta={products} />
                    </>
                )}
            </Card>

            {confirming && (
                <ConfirmDialog
                    open
                    onOpenChange={() => setConfirming(null)}
                    title="¿Eliminar producto?"
                    description={`Se borra "${confirming.name}" del catálogo. Las ventas que ya lo incluyen no cambian.`}
                    confirmLabel="Eliminar"
                    variant="danger"
                    onConfirm={del}
                />
            )}
        </AppLayout>
    );
}
