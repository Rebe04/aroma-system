import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { AlertTriangle, Ban, FileDown, HandCoins, Settings2, Wallet } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import PayrollPayDialog from '@/Components/PayrollPayDialog';
import PayrollVoidDialog from '@/Components/PayrollVoidDialog';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatCurrency } from '@/lib/format';

const STATUS = {
    en_curso: { label: 'En curso', className: 'bg-info-soft text-info' },
    pendiente: { label: 'Pendiente', className: 'bg-warning-soft text-warning' },
    pagado: { label: 'Pagado', className: 'bg-success-soft text-success' },
    sin_actividad: { label: 'Sin actividad', className: 'bg-muted text-muted-foreground' },
    sin_esquema: { label: 'Antes del esquema', className: 'bg-muted text-muted-foreground' },
    sin_configurar: { label: 'Sin configurar', className: 'bg-muted text-muted-foreground' },
};

const TONE_CLASS = {
    primary: 'bg-primary-soft text-primary',
    secondary: 'bg-secondary-soft text-secondary',
    info: 'bg-info-soft text-info',
    warning: 'bg-warning-soft text-warning',
};

export default function Index({ cycle, cycleOptions, rows, pendingCycles }) {
    const chooseCycle = (value) =>
        router.get(route('payroll.index'), { cycle: value }, { preserveState: true, preserveScroll: true, replace: true });

    const pendingLabels = pendingCycles.map((pending) => pending.label).join(', ');

    const [paying, setPaying] = useState(null);
    const [voiding, setVoiding] = useState(null);

    return (
        <AppLayout title="Nómina" breadcrumbs={[{ label: 'Finanzas' }, { label: 'Nómina' }]}>
            <PageHeader
                title="Nómina"
                description="Lo que se le debe a cada vendedor en el ciclo seleccionado."
            />

            {pendingCycles.length > 0 && (
                <div className="mb-4 flex items-start gap-3 rounded-lg border border-warning/40 bg-warning-soft p-4 text-sm text-warning">
                    <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    <p>
                        <strong>
                            {pendingCycles.length === 1 ? '1 ciclo sin liquidar' : `${pendingCycles.length} ciclos sin liquidar`}
                        </strong>
                        : {pendingLabels}.
                    </p>
                </div>
            )}

            <Card className="rounded-lg">
                <CardContent className="flex flex-wrap items-center gap-3 p-6 pb-0">
                    <Select value={cycle.value} onValueChange={chooseCycle}>
                        <SelectTrigger className="w-56" aria-label="Elegir ciclo"><SelectValue /></SelectTrigger>
                        <SelectContent>
                            {cycleOptions.map((option) => (
                                <SelectItem key={option.value} value={option.value}>{option.label}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    {cycle.is_open && (
                        <p className="text-xs text-muted-foreground">
                            Este mes todavía está abierto. Vas a poder liquidarlo cuando cierre.
                        </p>
                    )}
                </CardContent>

                {rows.length === 0 ? (
                    <EmptyState
                        icon={HandCoins}
                        title="No hay vendedores"
                        description="Crea usuarios con rol Vendedor para poder liquidarles el mes."
                    />
                ) : (
                    <div className="mt-4 overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Vendedor</TableHead>
                                    <TableHead>Esquema</TableHead>
                                    <TableHead className="text-right">Ventas del ciclo</TableHead>
                                    <TableHead className="text-right">Calculado</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead className="text-right">Acciones</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell>
                                            <p className="font-medium">{row.name}</p>
                                            <p className="text-xs text-muted-foreground">
                                                {row.branch ?? 'Sin sucursal'}
                                                {!row.is_active && ' · Inactivo'}
                                            </p>
                                        </TableCell>
                                        <TableCell>
                                            {row.scheme ? (
                                                <Badge variant="outline" className={TONE_CLASS[row.scheme_tone] ?? TONE_CLASS.primary}>
                                                    {row.scheme}
                                                </Badge>
                                            ) : (
                                                <span className="text-muted-foreground">—</span>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">{formatCurrency(row.sales_total)}</TableCell>
                                        <TableCell className="text-right font-medium tabular-nums">
                                            {row.calculated === null ? '—' : formatCurrency(row.calculated)}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline" className={STATUS[row.status].className}>
                                                {STATUS[row.status].label}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {row.can_pay && (
                                                <Button variant="ghost" size="sm" onClick={() => setPaying(row)}>
                                                    <Wallet className="size-4" />Pagar
                                                </Button>
                                            )}
                                            {row.status === 'pagado' && (
                                                <Button variant="ghost" size="sm" asChild>
                                                    <a href={route('payroll-payments.stub', row.payment.id)} target="_blank" rel="noopener">
                                                        <FileDown className="size-4" />Desprendible
                                                    </a>
                                                </Button>
                                            )}
                                            {row.status === 'pagado' && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-danger focus:text-danger"
                                                    onClick={() => setVoiding(row)}
                                                >
                                                    <Ban className="size-4" />Anular
                                                </Button>
                                            )}
                                            <Button variant="ghost" size="sm" asChild>
                                                <Link href={route('compensation.edit', { user: row.id, cycle: cycle.value })}>
                                                    <Settings2 className="size-4" />Configurar
                                                </Link>
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </Card>

            {paying && (
                <PayrollPayDialog
                    open
                    row={paying}
                    cycle={cycle}
                    onOpenChange={(next) => !next && setPaying(null)}
                />
            )}

            {voiding && (
                <PayrollVoidDialog
                    open
                    payment={voiding.payment}
                    sellerName={voiding.name}
                    onOpenChange={(next) => !next && setVoiding(null)}
                />
            )}
        </AppLayout>
    );
}
