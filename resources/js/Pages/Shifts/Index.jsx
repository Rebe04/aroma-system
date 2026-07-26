import { Link, router } from '@inertiajs/react';
import { ClipboardList } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import Pagination from '@/Components/DataTable/Pagination';
import { Badge } from '@/Components/ui/badge';
import { Card, CardContent } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatCurrency, formatDate } from '@/lib/format';

export default function Index({ shifts, filters, branches, canFilterBranch }) {
    const changeBranch = (value) => router.get(route('shifts.index'), { branch: value }, { preserveState: false });

    const getStateBadge = (isOpen) => {
        return isOpen
            ? <Badge className="bg-success-soft text-success">Abierto</Badge>
            : <Badge variant="outline">Cerrado</Badge>;
    };

    const getDifferenceTone = (difference) => {
        if (difference === null || difference === undefined) return 'text-muted-foreground';
        if (difference > 0) return 'text-success';
        if (difference < 0) return 'text-danger';
        return 'text-muted-foreground';
    };

    const getDifferenceLabel = (difference) => {
        if (difference === null || difference === undefined) return '—';
        if (difference > 0) return `Sobrante ${formatCurrency(difference)}`;
        if (difference < 0) return `Faltante ${formatCurrency(Math.abs(difference))}`;
        return formatCurrency(0);
    };

    return (
        <AppLayout title="Turnos" breadcrumbs={[{ label: 'Turnos' }]}>
            <PageHeader
                title="Turnos"
                description="Historial de aperturas y cierres de caja."
                action={
                    canFilterBranch && branches.length > 0 && (
                        <Select value={filters.branch ? String(filters.branch) : ''} onValueChange={changeBranch}>
                            <SelectTrigger className="w-52" aria-label="Elegir sucursal">
                                <SelectValue placeholder="Todas las sucursales" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="">Todas las sucursales</SelectItem>
                                {branches.map((b) => (
                                    <SelectItem key={b.id} value={String(b.id)}>
                                        {b.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )
                }
            />

            <Card className="rounded-lg">
                {shifts.data.length === 0 ? (
                    <EmptyState icon={ClipboardList} title="No hay turnos" description="No hay turnos registrados con los filtros seleccionados." />
                ) : (
                    <>
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Fecha</TableHead>
                                        <TableHead>Usuario</TableHead>
                                        <TableHead>Sucursal</TableHead>
                                        <TableHead>Estado</TableHead>
                                        <TableHead className="text-right">Ventas</TableHead>
                                        <TableHead className="text-right">Facturado</TableHead>
                                        <TableHead className="text-right">Diferencia</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {shifts.data.map((shift) => (
                                        <TableRow key={shift.id} className="cursor-pointer hover:bg-muted/50">
                                            <TableCell>
                                                <Link href={route('shifts.show', shift.id)} className="hover:underline">
                                                    {formatDate(shift.opened_at)}
                                                </Link>
                                            </TableCell>
                                            <TableCell>
                                                <Link href={route('shifts.show', shift.id)} className="hover:underline">
                                                    {shift.user}
                                                </Link>
                                            </TableCell>
                                            <TableCell>
                                                <Link href={route('shifts.show', shift.id)} className="hover:underline">
                                                    {shift.branch}
                                                </Link>
                                            </TableCell>
                                            <TableCell>
                                                <Link href={route('shifts.show', shift.id)}>
                                                    {getStateBadge(shift.is_open)}
                                                </Link>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Link href={route('shifts.show', shift.id)} className="hover:underline">
                                                    {shift.sales_count ?? '—'}
                                                </Link>
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                <Link href={route('shifts.show', shift.id)} className="hover:underline">
                                                    {shift.sales_total != null ? formatCurrency(shift.sales_total) : '—'}
                                                </Link>
                                            </TableCell>
                                            <TableCell className={`text-right tabular-nums ${getDifferenceTone(shift.difference)}`}>
                                                <Link href={route('shifts.show', shift.id)} className="hover:underline">
                                                    {shift.difference != null ? getDifferenceLabel(shift.difference) : '—'}
                                                </Link>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                        <Pagination meta={shifts} />
                    </>
                )}
            </Card>
        </AppLayout>
    );
}
