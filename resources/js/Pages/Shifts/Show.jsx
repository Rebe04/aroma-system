import { useState } from 'react';
import { Banknote, DollarSign, Home, Receipt, ShoppingCart } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import StatCard from '@/Components/StatCard';
import CloseShiftDialog from '@/Components/CloseShiftDialog';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { formatCurrency, formatDate, formatOunces } from '@/lib/format';

export default function Show({ shift }) {
    const [closeDialogOpen, setCloseDialogOpen] = useState(false);

    const getDifferenceTone = (difference) => {
        if (difference === null || difference === undefined) return 'primary';
        if (difference > 0) return 'success';
        if (difference < 0) return 'danger';
        return 'primary';
    };

    const getDifferenceLabel = (difference) => {
        if (difference === null || difference === undefined) return '—';
        if (difference > 0) return `Sobrante ${formatCurrency(difference)}`;
        if (difference < 0) return `Faltante ${formatCurrency(Math.abs(difference))}`;
        return formatCurrency(0);
    };

    return (
        <AppLayout title="Detalle del turno" breadcrumbs={[{ label: 'Turnos', href: route('shifts.index') }, { label: `${shift.user} - ${formatDate(shift.opened_at)}` }]}>
            <PageHeader
                title="Arqueo de caja"
                description={`${shift.user} • ${shift.branch} • ${formatDate(shift.opened_at)}`}
                action={
                    shift.can_close && (
                        <Button onClick={() => setCloseDialogOpen(true)}>Cerrar turno</Button>
                    )
                }
            />

            {/* Columns key off this wrapper's width, not the viewport's, so the sidebar's 17rem
                is already discounted. Each step keeps cards wide enough for a COP amount. */}
            <div className="@container">
                <div className="grid gap-4 @md:grid-cols-2 @3xl:grid-cols-3 @6xl:grid-cols-4 @min-[86rem]:grid-cols-5">
                    <StatCard label="Fondo inicial" value={formatCurrency(shift.opening_float)} icon={Home} tone="primary" />
                    <StatCard label="Ventas" value={shift.sales_count} icon={ShoppingCart} tone="secondary" />
                    <StatCard label="Facturado" value={formatCurrency(shift.sales_total)} icon={Receipt} tone="secondary" />
                    {shift.cash_total != null && <StatCard label="Efectivo esperado" value={formatCurrency(shift.cash_total)} icon={Banknote} tone="secondary" />}
                    {shift.counted_amount != null && <StatCard label="Contado" value={formatCurrency(shift.counted_amount)} icon={DollarSign} tone="secondary" />}
                    {shift.difference != null && <StatCard label="Diferencia" value={getDifferenceLabel(shift.difference)} icon={DollarSign} tone={getDifferenceTone(shift.difference)} />}
                </div>
            </div>

            {shift.breakdown.length > 0 && (
                <Card className="rounded-lg">
                    <CardHeader>
                        <CardTitle className="text-base">Recaudo por medio de pago</CardTitle>
                        <CardDescription>Solo los medios marcados como efectivo entran al conteo de caja.</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-2">
                        {shift.breakdown.map((row) => (
                            <div key={row.name} className="flex items-center justify-between text-sm">
                                <span className={row.counts_as_cash ? 'font-medium' : 'text-muted-foreground'}>
                                    {row.name}
                                    {row.surcharge > 0 && <span className="ml-2 text-xs text-muted-foreground">incluye {formatCurrency(row.surcharge)} de recargo</span>}
                                </span>
                                <span className="tabular-nums">{formatCurrency(row.total)}</span>
                            </div>
                        ))}
                    </CardContent>
                </Card>
            )}

            {shift.note && (
                <Card className="rounded-lg">
                    <CardHeader>
                        <CardTitle className="text-base">Nota</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p className="whitespace-pre-wrap text-sm text-muted-foreground">{shift.note}</p>
                    </CardContent>
                </Card>
            )}

            <Card className="rounded-lg">
                <CardHeader>
                    <CardTitle>Comprobantes</CardTitle>
                    <CardDescription>Listado de ventas del turno</CardDescription>
                </CardHeader>
                <CardContent>
                    {shift.sales.length === 0 ? (
                        <div className="py-12 text-center text-muted-foreground">
                            <p>No hay ventas en este turno.</p>
                        </div>
                    ) : (
                        <div className="space-y-4">
                            {shift.sales.map((sale) => (
                                <div key={sale.id} className="rounded-lg border p-4">
                                    <div className="mb-3 flex items-center justify-between">
                                        <div>
                                            <p className="font-medium">Comprobante {sale.uuid.slice(0, 8)}</p>
                                            <p className="text-xs text-muted-foreground">{formatDate(sale.created_at)}</p>
                                        </div>
                                        <p className="text-lg font-semibold tabular-nums">{formatCurrency(sale.total)}</p>
                                    </div>

                                    {(sale.items.length > 0 || sale.product_items.length > 0) && (
                                        <div className="space-y-2 border-t pt-3 text-sm">
                                            {sale.items.map((item, idx) => (
                                                <div key={`d-${idx}`} className="flex items-center justify-between text-xs text-muted-foreground">
                                                    <span>
                                                        {item.perfume} • {item.container} • {formatOunces(item.ounces)}
                                                        {item.pheromone_drops > 0 && ` • ${item.pheromone_drops} gotas`}
                                                    </span>
                                                    <span className="tabular-nums">{formatCurrency(item.line_total)}</span>
                                                </div>
                                            ))}
                                            {sale.product_items.map((item, idx) => (
                                                <div key={`p-${idx}`} className="flex items-center justify-between text-xs text-muted-foreground">
                                                    <span>{item.product} • {item.quantity} u. × {formatCurrency(item.unit_price)}</span>
                                                    <span className="tabular-nums">{formatCurrency(item.line_total)}</span>
                                                </div>
                                            ))}
                                        </div>
                                    )}

                                    <div className="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 border-t pt-3 text-xs text-muted-foreground">
                                        {sale.payments.map((p, idx) => (
                                            <span key={idx}>
                                                {p.method} {formatCurrency(p.amount)}
                                                {p.reference && ` · recibo ${p.reference}`}
                                            </span>
                                        ))}
                                        {sale.surcharge_total > 0 && <span className="text-danger">recargo {formatCurrency(sale.surcharge_total)}</span>}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </CardContent>
            </Card>

            {closeDialogOpen && <CloseShiftDialog shift={shift} onClose={() => setCloseDialogOpen(false)} />}
        </AppLayout>
    );
}
