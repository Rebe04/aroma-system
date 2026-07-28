import { router } from '@inertiajs/react';
import { FileDown, ReceiptText, Sheet } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import Pagination from '@/Components/DataTable/Pagination';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Switch } from '@/Components/ui/switch';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatCurrency, formatDate } from '@/lib/format';

export default function Index({ payments, filters, sellers, isManager }) {
    const navigate = (overrides) =>
        router.get(route('payroll-payments.index'), { ...filters, ...overrides, page: 1 }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['payments', 'filters'],
        });

    return (
        <AppLayout
            title={isManager ? 'Pagos' : 'Mis pagos'}
            breadcrumbs={[{ label: 'Finanzas' }, { label: isManager ? 'Pagos' : 'Mis pagos' }]}
        >
            <PageHeader
                title={isManager ? 'Pagos' : 'Mis pagos'}
                description={isManager
                    ? 'Todo lo que se le ha pagado a cada vendedor.'
                    : 'Lo que has recibido, ciclo por ciclo.'}
                action={isManager ? (
                    <Button variant="outline" asChild>
                        <a href={route('payroll-payments.export', filters)}>
                            <Sheet className="size-4" />Exportar Excel
                        </a>
                    </Button>
                ) : null}
            />

            <Card className="rounded-lg">
                <CardContent className="flex flex-wrap items-end gap-3 p-6 pb-0">
                    {isManager && (
                        <div className="space-y-2">
                            <Label htmlFor="seller">Vendedor</Label>
                            <Select
                                value={filters.seller ? String(filters.seller) : 'todos'}
                                onValueChange={(value) => navigate({ seller: value === 'todos' ? null : value })}
                            >
                                <SelectTrigger id="seller" className="w-48"><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="todos">Todos los vendedores</SelectItem>
                                    {sellers.map((seller) => (
                                        <SelectItem key={seller.value} value={String(seller.value)}>{seller.label}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    )}

                    <div className="space-y-2">
                        <Label htmlFor="from">Desde</Label>
                        <Input
                            id="from"
                            type="month"
                            className="w-40"
                            value={filters.from}
                            onChange={(e) => navigate({ from: e.target.value })}
                        />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="to">Hasta</Label>
                        <Input
                            id="to"
                            type="month"
                            className="w-40"
                            value={filters.to}
                            onChange={(e) => navigate({ to: e.target.value })}
                        />
                    </div>

                    <div className="flex items-center gap-2 pb-2">
                        <Switch
                            id="voided"
                            checked={filters.voided}
                            onCheckedChange={(checked) => navigate({ voided: checked ? 1 : null })}
                        />
                        <Label htmlFor="voided">Incluir anulados</Label>
                    </div>
                </CardContent>

                {payments.data.length === 0 ? (
                    <EmptyState
                        icon={ReceiptText}
                        title="No hay pagos que coincidan"
                        description="Prueba con otros filtros."
                    />
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Folio</TableHead>
                                        {isManager && <TableHead>Vendedor</TableHead>}
                                        <TableHead>Ciclo</TableHead>
                                        <TableHead>Esquema</TableHead>
                                        <TableHead className="text-right">Ventas</TableHead>
                                        <TableHead className="text-right">Calculado</TableHead>
                                        <TableHead className="text-right">Pagado</TableHead>
                                        <TableHead className="text-right">Diferencia</TableHead>
                                        <TableHead>Fecha</TableHead>
                                        <TableHead className="w-12"><span className="sr-only">Desprendible</span></TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {payments.data.map((payment) => (
                                        <TableRow key={payment.id} className={payment.is_voided ? 'opacity-60' : undefined}>
                                            <TableCell className="font-mono text-xs">
                                                <span className={payment.is_voided ? 'line-through' : undefined}>{payment.folio}</span>
                                                {payment.is_voided && (
                                                    <Badge variant="outline" className="ml-2 bg-danger-soft text-danger">Anulado</Badge>
                                                )}
                                            </TableCell>
                                            {isManager && <TableCell>{payment.seller}</TableCell>}
                                            <TableCell>{payment.cycle_label}</TableCell>
                                            <TableCell className="text-muted-foreground">{payment.scheme}</TableCell>
                                            <TableCell className="text-right tabular-nums">{formatCurrency(payment.sales_total)}</TableCell>
                                            <TableCell className="text-right tabular-nums">{formatCurrency(payment.calculated_amount)}</TableCell>
                                            <TableCell className="text-right font-medium tabular-nums">{formatCurrency(payment.paid_amount)}</TableCell>
                                            <TableCell className={`text-right tabular-nums ${payment.difference < 0 ? 'text-danger' : payment.difference > 0 ? 'text-success' : 'text-muted-foreground'}`}>
                                                {payment.difference === 0 ? '—' : formatCurrency(payment.difference)}
                                                {payment.note && <span className="block text-xs text-muted-foreground">{payment.note}</span>}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {formatDate(payment.paid_at)}
                                                {payment.is_voided && payment.void_reason && (
                                                    <span className="block text-xs text-danger">Anulado: {payment.void_reason}</span>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <Button variant="ghost" size="icon" asChild aria-label={`Descargar el desprendible ${payment.folio}`}>
                                                    <a href={route('payroll-payments.stub', payment.id)} target="_blank" rel="noopener">
                                                        <FileDown className="size-4" />
                                                    </a>
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                        <Pagination meta={payments} />
                    </>
                )}
            </Card>
        </AppLayout>
    );
}
