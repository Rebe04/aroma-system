import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { MoreHorizontal, Package, Pencil, Plus, Trash2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import ConfirmDialog from '@/Components/ConfirmDialog';
import ListSearch from '@/Components/ListSearch';
import Pagination from '@/Components/DataTable/Pagination';
import StatusBadge from '@/Components/StatusBadge';
import SupplyImage from '@/Components/SupplyImage';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatCurrency, formatMl } from '@/lib/format';

const TONE_CLASS = {
    primary: 'bg-primary-soft text-primary',
    secondary: 'bg-secondary-soft text-secondary',
    info: 'bg-info-soft text-info',
    warning: 'bg-warning-soft text-warning',
};

export default function Index({ supplies, filters, typeOptions, can }) {
    const [confirming, setConfirming] = useState(null);

    const navigate = (overrides) =>
        router.get(route('supplies.index'), { ...filters, ...overrides, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['supplies', 'filters'] });

    const del = () => {
        router.delete(route('supplies.destroy', confirming.id), { preserveScroll: true });
        setConfirming(null);
    };

    return (
        <AppLayout title="Insumos" breadcrumbs={[{ label: 'Inventario' }]}>
            <PageHeader
                title="Insumos"
                action={can.create ? <Button asChild><Link href={route('supplies.create')}><Plus className="size-4" />Nuevo insumo</Link></Button> : null}
            />

            <Card className="rounded-lg">
                <CardContent className="flex flex-wrap items-center gap-3 p-6 pb-0">
                    <ListSearch routeName="supplies.index" filters={filters} only={['supplies', 'filters']} placeholder="Buscar por nombre" label="Buscar insumos" />
                    <Select value={filters.type || 'todos'} onValueChange={(v) => navigate({ type: v === 'todos' ? '' : v })}>
                        <SelectTrigger className="w-48" aria-label="Filtrar por tipo"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="todos">Todos los tipos</SelectItem>
                            {typeOptions.map((t) => <SelectItem key={t.value} value={t.value}>{t.label}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </CardContent>

                {supplies.data.length === 0 ? (
                    <EmptyState icon={Package} title="No hay insumos que coincidan" description="Prueba con otros filtros o crea uno nuevo." />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead><span className="sr-only">Imagen</span></TableHead>
                                        <TableHead>Nombre</TableHead>
                                        <TableHead>Tipo</TableHead>
                                        <TableHead>Unidad</TableHead>
                                        <TableHead className="text-right">Precio</TableHead>
                                        <TableHead>Capacidad</TableHead>
                                        <TableHead>Estado</TableHead>
                                        <TableHead className="w-12"><span className="sr-only">Acciones</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {supplies.data.map((supply) => (
                                        <TableRow key={supply.id}>
                                            <TableCell>
                                                <SupplyImage url={supply.image_url} alt={supply.name} />
                                            </TableCell>
                                            <TableCell className="font-medium">{supply.name}</TableCell>
                                            <TableCell>
                                                <Badge variant="outline" className={TONE_CLASS[supply.type_tone] ?? TONE_CLASS.primary}>{supply.type_label}</Badge>
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">{supply.unit_label}</TableCell>
                                            <TableCell className="text-right font-medium tabular-nums">{supply.price != null ? formatCurrency(supply.price) : '—'}</TableCell>
                                            <TableCell className="tabular-nums">{supply.capacity_ml ? formatMl(supply.capacity_ml) : '—'}</TableCell>
                                            <TableCell><StatusBadge isActive={supply.is_active} deletedAt={null} /></TableCell>
                                            <TableCell>
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" aria-label={`Acciones para ${supply.name}`}><MoreHorizontal className="size-4" /></Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="w-48">
                                                        <DropdownMenuItem asChild>
                                                            <Link href={route('supplies.edit', supply.id)}><Pencil className="size-4" />Editar</Link>
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem className="text-danger focus:text-danger" onSelect={() => setConfirming(supply)}>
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
                        <Pagination meta={supplies} />
                    </>
                )}
            </Card>

            {confirming && (
                <ConfirmDialog
                    open
                    onOpenChange={() => setConfirming(null)}
                    title="¿Eliminar insumo?"
                    description={`Se borra "${confirming.name}" del registro.`}
                    confirmLabel="Eliminar"
                    variant="danger"
                    onConfirm={del}
                />
            )}
        </AppLayout>
    );
}
