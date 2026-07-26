import { ScrollText } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import MovementTabs from '@/Components/MovementTabs';
import Pagination from '@/Components/DataTable/Pagination';
import { Card, CardContent } from '@/Components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatDate, formatQuantity } from '@/lib/format';

export default function Logs({ logs }) {
    return (
        <AppLayout title="Movimientos" breadcrumbs={[{ label: 'Inventario' }]}>
            <PageHeader title="Movimientos de insumos" description="Cada reabastecimiento, ajuste y venta deducida: quién, cuándo y cuánto. Solo lectura." />

            <div className="mb-4">
                <MovementTabs active="insumos" />
            </div>

            <Card className="rounded-lg">
                {logs.data.length === 0 ? (
                    <EmptyState icon={ScrollText} title="Sin movimientos" description="Todavía no se registraron movimientos de insumos." />
                ) : (
                    <>
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Fecha</TableHead>
                                        <TableHead>Insumo</TableHead>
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
                                                <span className="font-medium">{log.supply}</span>
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">{log.branch}</TableCell>
                                            <TableCell>{log.user}</TableCell>
                                            <TableCell className="tabular-nums text-muted-foreground">{formatQuantity(log.quantity_before)}</TableCell>
                                            <TableCell className={`tabular-nums font-medium ${Number(log.quantity_after) < 0 ? 'text-danger' : 'text-muted-foreground'}`}>
                                                {formatQuantity(log.quantity_after)}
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
