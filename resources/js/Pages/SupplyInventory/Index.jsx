import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Package, PackageX, Plus } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import StatCard from '@/Components/StatCard';
import StockTabs from '@/Components/StockTabs';
import SupplyImage from '@/Components/SupplyImage';
import RestockSupplyDialog from '@/Components/RestockSupplyDialog';
import AdjustStockDialog from '@/Components/AdjustStockDialog';
import Pagination from '@/Components/DataTable/Pagination';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatQuantity } from '@/lib/format';

export default function Index({ branches, selectedBranchId, items, stats, filters, typeOptions, canSwitchBranch, can }) {
    const [restocking, setRestocking] = useState(null);
    const [adjusting, setAdjusting] = useState(null);

    const changeBranch = (value) => router.get(route('supply-inventory.index'), { branch: value }, { preserveState: false });
    const changeType = (value) => router.get(route('supply-inventory.index'), { ...filters, type: value === 'todos' ? '' : value, branch: selectedBranchId }, { preserveState: true, preserveScroll: true, replace: true, only: ['items', 'stats', 'filters'] });

    return (
        <AppLayout title="Stock de Insumos" breadcrumbs={[{ label: 'Inventario' }]}>
            <PageHeader
                title="Stock de Insumos"
                description="Cantidad de cada insumo en la sucursal."
                action={
                    canSwitchBranch && branches.length > 0 && (
                        <Select value={selectedBranchId ? String(selectedBranchId) : undefined} onValueChange={changeBranch}>
                            <SelectTrigger className="w-52" aria-label="Elegir sucursal"><SelectValue placeholder="Elige una sucursal" /></SelectTrigger>
                            <SelectContent>
                                {branches.map((b) => <SelectItem key={b.id} value={String(b.id)}>{b.name}</SelectItem>)}
                            </SelectContent>
                        </Select>
                    )
                }
            />

            {selectedBranchId == null ? (
                <Card className="rounded-lg">
                    <EmptyState icon={Package} title="Sin sucursal" description="No tienes una sucursal asignada. Pídele a un administrador que te asigne una para ver y cargar stock." />
                </Card>
            ) : (
                <>
                    <StockTabs active="insumos" branchId={selectedBranchId} />

                    <div className="grid gap-4 sm:grid-cols-3">
                        <StatCard label="Insumos" value={stats.supplies} icon={Package} tone="primary" />
                        <StatCard label="Sin stock" value={stats.out_of_stock} icon={PackageX} tone="warning" />
                        <StatCard label="Negativos" value={stats.negative} icon={PackageX} tone="danger" />
                    </div>

                    <Card className="rounded-lg">
                        <CardContent className="flex flex-wrap items-center gap-3 p-6 pb-0">
                            <Select value={filters.type || 'todos'} onValueChange={changeType}>
                                <SelectTrigger className="w-48" aria-label="Filtrar por tipo"><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="todos">Todos los tipos</SelectItem>
                                    {typeOptions.map((t) => <SelectItem key={t.value} value={t.value}>{t.label}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        </CardContent>

                        {items.data.length === 0 ? (
                            <EmptyState icon={Package} title="No hay insumos" description="No hay insumos para esta sucursal o filtros seleccionados." />
                        ) : (
                            <>
                                <div className="mt-4 overflow-x-auto">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead></TableHead>
                                                <TableHead>Nombre</TableHead>
                                                <TableHead>Tipo</TableHead>
                                                <TableHead className="text-right">Cantidad</TableHead>
                                                <TableHead className="w-40 text-right"><span className="sr-only">Acciones</span></TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {items.data.map((item) => (
                                            <TableRow key={item.supply_id}>
                                                <TableCell>
                                                    <SupplyImage url={item.image_url} alt={item.name} />
                                                </TableCell>
                                                <TableCell className="font-medium">{item.name}</TableCell>
                                                <TableCell>
                                                    <Badge variant="outline">{item.type_label}</Badge>
                                                </TableCell>
                                                <TableCell className="text-right tabular-nums">
                                                    <span className={item.is_negative ? 'text-danger' : ''}>
                                                        {formatQuantity(item.quantity, item.unit_abbr)}
                                                    </span>
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <div className="flex justify-end gap-2">
                                                        {can.restock && (
                                                            <Button size="sm" variant="outline" onClick={() => setRestocking(item)}>
                                                                <Plus className="size-4" />Reabastecer
                                                            </Button>
                                                        )}
                                                        {can.adjust && (
                                                            <Button size="sm" variant="outline" onClick={() => setAdjusting(item)}>
                                                                Ajustar
                                                            </Button>
                                                        )}
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </div>
                                <Pagination meta={items} />
                            </>
                        )}
                    </Card>
                </>
            )}

            {restocking && <RestockSupplyDialog branchId={selectedBranchId} supply={restocking} onClose={() => setRestocking(null)} />}
            {adjusting && <AdjustStockDialog kind="supply" branchId={selectedBranchId} item={{ name: adjusting.name, supply_id: adjusting.supply_id, unit_abbr: adjusting.unit_abbr }} onClose={() => setAdjusting(null)} />}
        </AppLayout>
    );
}
