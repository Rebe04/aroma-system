import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { MoreHorizontal, Pencil, Plus, SprayCan, Trash2 } from 'lucide-react';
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
    { value: 'activos', label: 'Activos' },
    { value: 'inactivos', label: 'Inactivos' },
    { value: 'todos', label: 'Todos' },
];

export default function Index({ perfumes, filters }) {
    const [confirming, setConfirming] = useState(null);

    const navigate = (overrides) =>
        router.get(route('perfumes.index'), { ...filters, ...overrides, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['perfumes', 'filters'] });

    const del = () => {
        router.delete(route('perfumes.destroy', confirming.id), { preserveScroll: true });
        setConfirming(null);
    };

    return (
        <AppLayout title="Perfumes" breadcrumbs={[{ label: 'Inventario' }]}>
            <PageHeader
                title="Perfumes"
                description="El catálogo de extractos. Cada uno lleva un código único."
                action={
                    <Button asChild>
                        <Link href={route('perfumes.create')}><Plus className="size-4" />Nuevo perfume</Link>
                    </Button>
                }
            />

            <Card className="rounded-lg">
                <CardContent className="space-y-4 p-6 pb-0">
                    <div className="flex flex-wrap items-center gap-3">
                        <ListSearch routeName="perfumes.index" filters={filters} only={['perfumes', 'filters']} placeholder="Buscar por nombre o código" label="Buscar perfumes" />
                        <Tabs value={filters.status} onValueChange={(v) => navigate({ status: v })}>
                            <TabsList>{STATUSES.map((s) => <TabsTrigger key={s.value} value={s.value}>{s.label}</TabsTrigger>)}</TabsList>
                        </Tabs>
                    </div>
                </CardContent>

                {perfumes.data.length === 0 ? (
                    <EmptyState icon={SprayCan} title="No hay perfumes que coincidan" description="Prueba con otro término o crea uno nuevo." />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Código</TableHead>
                                        <TableHead>Perfume</TableHead>
                                        <TableHead>Estado</TableHead>
                                        <TableHead className="w-12"><span className="sr-only">Acciones</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {perfumes.data.map((perfume) => (
                                        <TableRow key={perfume.id}>
                                            <TableCell><code className="rounded bg-muted px-1.5 py-0.5 text-xs text-muted-foreground">{perfume.uuid.slice(0, 8)}</code></TableCell>
                                            <TableCell>
                                                <p className="font-medium">{perfume.name}</p>
                                                {perfume.description && <p className="max-w-md truncate text-xs text-muted-foreground">{perfume.description}</p>}
                                            </TableCell>
                                            <TableCell><StatusBadge isActive={perfume.is_active} deletedAt={null} /></TableCell>
                                            <TableCell>
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" aria-label={`Acciones para ${perfume.name}`}><MoreHorizontal className="size-4" /></Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="w-48">
                                                        <DropdownMenuItem asChild>
                                                            <Link href={route('perfumes.edit', perfume.id)}><Pencil className="size-4" />Editar</Link>
                                                        </DropdownMenuItem>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem className="text-danger focus:text-danger" onSelect={() => setConfirming(perfume)}>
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
                        <Pagination meta={perfumes} />
                    </>
                )}
            </Card>

            {confirming && (
                <ConfirmDialog
                    open
                    onOpenChange={() => setConfirming(null)}
                    title="¿Eliminar perfume?"
                    description={`${confirming.name} sale del catálogo. El stock histórico se conserva.`}
                    confirmLabel="Eliminar"
                    variant="danger"
                    onConfirm={del}
                />
            )}
        </AppLayout>
    );
}
