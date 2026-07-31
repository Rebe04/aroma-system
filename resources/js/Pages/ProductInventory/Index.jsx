import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Package, PackageX, Plus } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import StatCard from '@/Components/StatCard';
import StockTabs from '@/Components/StockTabs';
import SupplyImage from '@/Components/SupplyImage';
import RestockProductDialog from '@/Components/RestockProductDialog';
import AdjustStockDialog from '@/Components/AdjustStockDialog';
import Pagination from '@/Components/DataTable/Pagination';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';

export default function Index({ branches, selectedBranchId, items, stats, filters, typeOptions, canSwitchBranch, can }) {
    const [restocking, setRestocking] = useState(null);
    const [adjusting, setAdjusting] = useState(null);

    const changeBranch = (value) => router.get(route('product-inventory.index'), { branch: value }, { preserveState: false });
    const changeType = (value) => router.get(route('product-inventory.index'), { ...filters, type: value === 'todos' ? '' : value, branch: selectedBranchId }, { preserveState: true, preserveScroll: true, replace: true, only: ['items', 'stats', 'filters'] });

    return (
        <AppLayout title="Stock de Productos" breadcrumbs={[{ label: 'Inventario' }]}>
            <PageHeader
                title="Stock de Productos"
                description="Unidades de cada producto terminado en la sucursal."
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
                    <StockTabs active="productos" branchId={selectedBranchId} />

                    <div className="@container">
                        <div className="grid gap-4 @md:grid-cols-2 @3xl:grid-cols-3">
                            <StatCard label="Productos" value={stats.products} icon={Package} tone="primary" />
                            <StatCard label="Sin stock" value={stats.out_of_stock} icon={PackageX} tone="warning" />
                            <StatCard label="Negativos" value={stats.negative} icon={PackageX} tone="danger" />
                        </div>
                    </div>

                    <Card className="rounded-lg">
                        <CardContent className="flex flex-wrap items-center gap-3 p-6 pb-0">
                            <Select value={filters.type ? String(filters.type) : 'todos'} onValueChange={changeType}>
                                <SelectTrigger className="w-48" aria-label="Filtrar por tipo"><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="todos">Todos los tipos</SelectItem>
                                    {typeOptions.map((t) => <SelectItem key={t.value} value={String(t.value)}>{t.label}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        </CardContent>

                        {items.data.length === 0 ? (
                            <EmptyState icon={Package} title="No hay productos" description="No hay productos para esta sucursal o filtros seleccionados." />
                        ) : (
                            <>
                                <div className="mt-4 overflow-x-auto">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead></TableHead>
                                                <TableHead>Nombre</TableHead>
                                                <TableHead>SKU</TableHead>
                                                <TableHead>Tipo</TableHead>
                                                <TableHead className="text-right">Unidades</TableHead>
                                                <TableHead className="w-40 text-right"><span className="sr-only">Acciones</span></TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {items.data.map((item) => (
                                            <TableRow key={item.product_id}>
                                                <TableCell>
                                                    <SupplyImage url={item.image_url} alt={item.name} />
                                                </TableCell>
                                                <TableCell className="font-medium">{item.name}</TableCell>
                                                <TableCell className="text-muted-foreground">{item.sku ?? '—'}</TableCell>
                                                <TableCell>{item.type}</TableCell>
                                                <TableCell className="text-right tabular-nums">
                                                    <span className={item.is_negative ? 'text-danger' : ''}>{item.quantity}</span>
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

            {restocking && <RestockProductDialog branchId={selectedBranchId} product={restocking} onClose={() => setRestocking(null)} />}
            {adjusting && <AdjustStockDialog kind="product" branchId={selectedBranchId} item={{ name: adjusting.name, product_id: adjusting.product_id }} onClose={() => setAdjusting(null)} />}
        </AppLayout>
    );
}
