import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { MoreHorizontal, Pencil, Plus, Store, Trash2 } from 'lucide-react';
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
import { Tabs, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';

const STATUSES = [
    { value: 'activos', label: 'Activas' },
    { value: 'inactivos', label: 'Inactivas' },
    { value: 'todos', label: 'Todas' },
];

export default function Index({ branches, filters }) {
    const [confirming, setConfirming] = useState(null);

    const navigate = (overrides) =>
        router.get(route('branches.index'), { ...filters, ...overrides, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['branches', 'filters'] });

    const del = () => {
        router.delete(route('branches.destroy', confirming.id), { preserveScroll: true });
        setConfirming(null);
    };

    return (
        <AppLayout title="Sucursales" breadcrumbs={[{ label: 'Administración' }]}>
            <PageHeader
                title="Sucursales"
                description="Los locales donde se guarda el stock y se registran los gastos."
                action={
                    <Button asChild>
                        <Link href={route('branches.create')}><Plus className="size-4" />Nueva sucursal</Link>
                    </Button>
                }
            />

            <Card className="rounded-lg">
                <CardContent className="space-y-4 p-6 pb-0">
                    <div className="flex flex-wrap items-center gap-3">
                        <ListSearch routeName="branches.index" filters={filters} only={['branches', 'filters']} placeholder="Buscar por nombre" label="Buscar sucursales" />
                        <Tabs value={filters.status} onValueChange={(v) => navigate({ status: v })}>
                            <TabsList>
                                {STATUSES.map((s) => <TabsTrigger key={s.value} value={s.value}>{s.label}</TabsTrigger>)}
                            </TabsList>
                        </Tabs>
                    </div>
                </CardContent>

                {branches.data.length === 0 ? (
                    <EmptyState icon={Store} title="No hay sucursales que coincidan" description="Prueba con otro término o crea una nueva." />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Sucursal</TableHead>
                                        <TableHead>Teléfono</TableHead>
                                        <TableHead>Usuarios</TableHead>
                                        <TableHead>Estado</TableHead>
                                        <TableHead className="w-12"><span className="sr-only">Acciones</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {branches.data.map((branch) => (
                                        <TableRow key={branch.id}>
                                            <TableCell>
                                                <p className="font-medium">{branch.name}</p>
                                                {branch.address && <p className="truncate text-xs text-muted-foreground">{branch.address}</p>}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">{branch.phone ?? '—'}</TableCell>
                                            <TableCell className="tabular-nums text-muted-foreground">{branch.users_count}</TableCell>
                                            <TableCell><StatusBadge isActive={branch.is_active} deletedAt={null} /></TableCell>
                                            <TableCell>
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" aria-label={`Acciones para ${branch.name}`}><MoreHorizontal className="size-4" /></Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="w-48">
                                                        <DropdownMenuItem asChild>
                                                            <Link href={route('branches.edit', branch.id)}><Pencil className="size-4" />Editar</Link>
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem className="text-danger focus:text-danger" onSelect={() => setConfirming(branch)}>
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
                        <Pagination meta={branches} />
                    </>
                )}
            </Card>

            {confirming && (
                <ConfirmDialog
                    open
                    onOpenChange={() => setConfirming(null)}
                    title="¿Eliminar sucursal?"
                    description={`${confirming.name} sale del listado. El stock y los gastos históricos se conservan.`}
                    confirmLabel="Eliminar"
                    variant="danger"
                    onConfirm={del}
                />
            )}
        </AppLayout>
    );
}
