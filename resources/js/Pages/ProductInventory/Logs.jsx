import { ScrollText } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import MovementTabs from '@/Components/MovementTabs';
import LogFilters from '@/Components/LogFilters';
import Pagination from '@/Components/DataTable/Pagination';
import { Card, CardContent } from '@/Components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatDate } from '@/lib/format';

export default function Logs({ logs, filters, branches, products, users, today, filterErrors }) {
    return (
        <AppLayout title="Movimientos" breadcrumbs={[{ label: 'Inventario' }]}>
            <PageHeader title="Movimientos de productos" description="Cada reabastecimiento, ajuste y venta deducida: quién, cuándo y cuánto. Solo lectura." />

            <div className="mb-4">
                <MovementTabs active="productos" />
            </div>

            <Card className="rounded-lg">
                <CardContent className="p-6 pb-0">
                    <LogFilters
                        routeName="product-inventory-logs.index"
                        only={['logs', 'filters']}
                        filters={filters}
                        today={today}
                        errors={filterErrors}
                        selects={[
                            { key: 'branch', label: 'Filtrar por sucursal', allLabel: 'Todas las sucursales', options: branches },
                            { key: 'product', label: 'Filtrar por producto', allLabel: 'Todos los productos', options: products },
                            { key: 'user', label: 'Filtrar por usuario', allLabel: 'Todos los usuarios', options: users },
                        ]}
                    />
                </CardContent>

                {logs.data.length === 0 ? (
                    <EmptyState icon={ScrollText} title="Sin movimientos" description="Todavía no se registraron movimientos con estos filtros." />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Fecha</TableHead>
                                        <TableHead>Producto</TableHead>
                                        <TableHead>Sucursal</TableHead>
                                        <TableHead>Usuario</TableHead>
                                        <TableHead>Antes</TableHead>
                                        <TableHead>Después</TableHead>
                                        <TableHead>Nota</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {logs.data.map((log) => (
                                        <TableRow key={log.id}>
                                            <TableCell className="tabular-nums text-muted-foreground">{formatDate(log.created_at)}</TableCell>
                                            <TableCell>
                                                <span className="font-medium">{log.product}</span>
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">{log.branch}</TableCell>
                                            <TableCell>{log.user}</TableCell>
                                            <TableCell className="tabular-nums text-muted-foreground">{log.quantity_before}</TableCell>
                                            <TableCell className={`tabular-nums font-medium ${Number(log.quantity_after) < 0 ? 'text-danger' : 'text-muted-foreground'}`}>
                                                {log.quantity_after}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">{log.note || '—'}</TableCell>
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
