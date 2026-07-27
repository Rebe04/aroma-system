import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { CreditCard, MoreHorizontal, Pencil, Plus, Trash2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import StatusBadge from '@/Components/StatusBadge';
import ConfirmDialog from '@/Components/ConfirmDialog';
import { Button } from '@/Components/ui/button';
import { Card } from '@/Components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/Components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatCurrency } from '@/lib/format';

function surchargeLabel(method) {
    if (!method.surcharge_type) return '—';
    return method.surcharge_type === 'porcentual' ? `${method.surcharge_value} %` : formatCurrency(method.surcharge_value);
}

function referenceLabel(method) {
    if (!method.collects_reference) return '—';
    return method.reference_required ? 'Obligatorio' : 'Opcional';
}

export default function Index({ methods, can }) {
    const [confirming, setConfirming] = useState(null);

    const del = () => {
        router.delete(route('payment-methods.destroy', confirming.id), { preserveScroll: true });
        setConfirming(null);
    };

    return (
        <AppLayout title="Medios de pago" breadcrumbs={[{ label: 'Administración' }]}>
            <PageHeader
                title="Medios de pago"
                description="Cómo puede pagar un cliente. El orden define cuál se precarga al cobrar."
                action={can.create ? <Button asChild><Link href={route('payment-methods.create')}><Plus className="size-4" />Nuevo medio</Link></Button> : null}
            />

            <Card className="rounded-lg">
                {methods.length === 0 ? (
                    <EmptyState icon={CreditCard} title="No hay medios de pago" description="Crea al menos uno para poder cobrar una venta." />
                ) : (
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="text-right">Orden</TableHead>
                                    <TableHead>Nombre</TableHead>
                                    <TableHead>Estado</TableHead>
                                    <TableHead>Efectivo en caja</TableHead>
                                    <TableHead>Nº de recibo</TableHead>
                                    <TableHead className="text-right">Recargo</TableHead>
                                    <TableHead className="w-12"><span className="sr-only">Acciones</span></TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {methods.map((method) => (
                                    <TableRow key={method.id}>
                                        <TableCell className="text-right tabular-nums text-muted-foreground">{method.sort_order}</TableCell>
                                        <TableCell className="font-medium">{method.name}</TableCell>
                                        <TableCell><StatusBadge isActive={method.is_active} deletedAt={null} /></TableCell>
                                        <TableCell className="text-muted-foreground">{method.counts_as_cash ? 'Sí' : 'No'}</TableCell>
                                        <TableCell className="text-muted-foreground">{referenceLabel(method)}</TableCell>
                                        <TableCell className="text-right tabular-nums">{surchargeLabel(method)}</TableCell>
                                        <TableCell>
                                            <DropdownMenu>
                                                <DropdownMenuTrigger asChild>
                                                    <Button variant="ghost" size="icon" aria-label={`Acciones para ${method.name}`}><MoreHorizontal className="size-4" /></Button>
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent align="end" className="w-48">
                                                    <DropdownMenuItem asChild>
                                                        <Link href={route('payment-methods.edit', method.id)}><Pencil className="size-4" />Editar</Link>
                                                    </DropdownMenuItem>
                                                    <DropdownMenuSeparator />
                                                    <DropdownMenuItem className="text-danger focus:text-danger" onSelect={() => setConfirming(method)}>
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
                )}
            </Card>

            {confirming && (confirming.payments_count > 0 ? (
                <ConfirmDialog
                    open
                    onOpenChange={() => setConfirming(null)}
                    title="No se puede eliminar"
                    description={`"${confirming.name}" ya tiene ${confirming.payments_count} pagos registrados y no se puede eliminar. Desactívalo para dejar de usarlo.`}
                    confirmLabel="Entendido"
                    onConfirm={() => setConfirming(null)}
                />
            ) : (
                <ConfirmDialog
                    open
                    onOpenChange={() => setConfirming(null)}
                    title="¿Eliminar medio de pago?"
                    description={`Se borra "${confirming.name}" del registro.`}
                    confirmLabel="Eliminar"
                    variant="danger"
                    onConfirm={del}
                />
            ))}
        </AppLayout>
    );
}
