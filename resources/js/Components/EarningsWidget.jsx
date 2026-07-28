import { Link } from '@inertiajs/react';
import { Check, ReceiptText, TrendingUp } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { formatCurrency } from '@/lib/format';

export default function EarningsWidget({ earnings, userName }) {
    const { next_tier: nextTier, pending } = earnings;

    return (
        <Card className="rounded-lg">
            <CardHeader className="flex-row items-center justify-between gap-4">
                <div>
                    <CardTitle>Hola, {userName}</CardTitle>
                    <p className="text-sm text-muted-foreground">Lo que llevas ganado en {earnings.cycle_label}.</p>
                </div>
                <TrendingUp className="size-5 text-primary" aria-hidden="true" />
            </CardHeader>

            <CardContent className="space-y-6">
                <div className="@container">
                    <div className="grid gap-4 @md:grid-cols-3">
                        <div>
                            <p className="text-xs text-muted-foreground">Ventas del mes</p>
                            <p className="text-lg font-semibold tabular-nums">{formatCurrency(earnings.sales_total)}</p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">
                                {earnings.type === 'comision' ? 'Comisión acumulada' : 'Salario base'}
                            </p>
                            <p className="text-lg font-semibold tabular-nums">
                                {formatCurrency(earnings.type === 'comision' ? earnings.commission_total : earnings.base_salary)}
                            </p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">Vas ganando</p>
                            <p className="text-lg font-semibold tabular-nums text-primary">{formatCurrency(earnings.total)}</p>
                        </div>
                    </div>
                </div>

                {earnings.breakdown.length > 0 && (
                    <ul className="space-y-1.5 text-sm">
                        {earnings.breakdown.map((line, index) => (
                            <li key={index} className="flex items-center justify-between gap-4">
                                <span className="flex items-center gap-2 text-muted-foreground">
                                    {line.concepto === 'Tope alcanzado' && <Check className="size-4 text-success" aria-hidden="true" />}
                                    {line.concepto}
                                    {line.detalle && <span className="text-xs">· {line.detalle}</span>}
                                </span>
                                <span className="tabular-nums">{formatCurrency(line.monto)}</span>
                            </li>
                        ))}
                    </ul>
                )}

                {nextTier && (
                    <div className="space-y-2">
                        <div className="flex items-center justify-between gap-4 text-sm">
                            <span className="text-muted-foreground">
                                Siguiente tope: {formatCurrency(nextTier.threshold)} → {formatCurrency(nextTier.reward)}
                            </span>
                            <span className="tabular-nums">{Math.round(nextTier.progress * 100)}%</span>
                        </div>
                        <div
                            className="h-2 overflow-hidden rounded-full bg-muted"
                            role="progressbar"
                            aria-valuenow={Math.round(nextTier.progress * 100)}
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-label="Avance hacia el siguiente tope"
                        >
                            <div className="h-full rounded-full bg-primary" style={{ width: `${nextTier.progress * 100}%` }} />
                        </div>
                    </div>
                )}

                {pending.length > 0 && (
                    <div className="space-y-1.5 rounded-lg border border-warning/40 bg-warning-soft p-3 text-sm text-warning">
                        {pending.map((cycle) => (
                            <p key={cycle.cycle_label}>
                                {cycle.cycle_label} · {formatCurrency(cycle.total)} · pendiente
                            </p>
                        ))}
                    </div>
                )}

                <Button variant="outline" size="sm" asChild>
                    <Link href={route('payroll-payments.index')}>
                        <ReceiptText className="size-4" />Ver mis pagos
                    </Link>
                </Button>
            </CardContent>
        </Card>
    );
}
