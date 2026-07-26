import { router } from '@inertiajs/react';
import { ArrowRight, ScrollText } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import MovementTabs from '@/Components/MovementTabs';
import Pagination from '@/Components/DataTable/Pagination';
import { Card, CardContent } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatDate } from '@/lib/format';

export default function Logs({ logs, filters, branches, perfumes }) {
    const navigate = (overrides) =>
        router.get(route('inventory-logs.index'), { ...filters, ...overrides, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['logs', 'filters'] });

    const val = (v) => (v ? String(v) : 'todos');

    return (
        <AppLayout title="Movimientos" breadcrumbs={[{ label: 'Inventario' }]}>
            <PageHeader title="Movimientos de stock" description="Cada reabastecimiento: quién, cuándo y cuánto. Solo lectura." />

            <div className="mb-4">
                <MovementTabs active="extractos" />
            </div>

            <Card className="rounded-lg">
                <CardContent className="flex flex-wrap items-center gap-3 p-6 pb-0">
                    <Select value={val(filters.branch)} onValueChange={(v) => navigate({ branch: v === 'todos' ? null : v })}>
                        <SelectTrigger className="w-52" aria-label="Filtrar por sucursal"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="todos">Todas las sucursales</SelectItem>
                            {branches.map((b) => <SelectItem key={b.id} value={String(b.id)}>{b.name}</SelectItem>)}
                        </SelectContent>
                    </Select>
                    <Select value={val(filters.perfume)} onValueChange={(v) => navigate({ perfume: v === 'todos' ? null : v })}>
                        <SelectTrigger className="w-52" aria-label="Filtrar por perfume"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="todos">Todos los perfumes</SelectItem>
                            {perfumes.map((p) => <SelectItem key={p.id} value={String(p.id)}>{p.name}</SelectItem>)}
                        </SelectContent>
                    </Select>
                </CardContent>

                {logs.data.length === 0 ? (
                    <EmptyState icon={ScrollText} title="Sin movimientos" description="Todavía no se registraron reabastecimientos con estos filtros." />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Fecha</TableHead>
                                        <TableHead>Usuario</TableHead>
                                        <TableHead>Sucursal</TableHead>
                                        <TableHead>Perfume</TableHead>
                                        <TableHead>Antes → Después</TableHead>
                                        <TableHead className="text-right">Δ</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {logs.data.map((log) => (
                                        <TableRow key={log.id}>
                                            <TableCell className="tabular-nums text-muted-foreground">{formatDate(log.created_at)}</TableCell>
                                            <TableCell>{log.user}</TableCell>
                                            <TableCell className="text-muted-foreground">{log.branch}</TableCell>
                                            <TableCell>
                                                <span className="font-medium">{log.perfume}</span>
                                                {log.uuid && <code className="ml-2 rounded bg-muted px-1.5 py-0.5 text-xs text-muted-foreground">{log.uuid.slice(0, 8)}</code>}
                                            </TableCell>
                                            <TableCell className="tabular-nums text-muted-foreground">
                                                <span className="inline-flex items-center gap-1">
                                                    {log.quantity_before}
                                                    <ArrowRight className="size-3" aria-hidden="true" />
                                                    {log.quantity_after}
                                                </span>
                                            </TableCell>
                                            <TableCell className="text-right font-medium tabular-nums text-success">+{log.delta}</TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                        <Pagination meta={logs} />
                    </>
                )}
            </Card>
        </AppLayout>
    );
}
