import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Boxes, PackageX, Plus, SprayCan } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import StatCard from '@/Components/StatCard';
import ListSearch from '@/Components/ListSearch';
import RestockDialog from '@/Components/RestockDialog';
import AdjustStockDialog from '@/Components/AdjustStockDialog';
import StockTabs from '@/Components/StockTabs';
import NewPerfumeDialog from '@/Components/NewPerfumeDialog';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatOunces } from '@/lib/format';

export default function Index({ branches, selectedBranchId, items, stats, filters, canSwitchBranch, canManagePerfumes, canAdjust, restock, categoryOptions }) {
    const [restocking, setRestocking] = useState(null);
    const [adjusting, setAdjusting] = useState(null);
    const [creating, setCreating] = useState(false);

    const changeBranch = (value) => router.get(route('inventory.index'), { branch: value }, { preserveState: false });

    return (
        <AppLayout title="Stock" breadcrumbs={[{ label: 'Inventario' }]}>
            <PageHeader
                title="Stock"
                description="Onzas de cada extracto en la sucursal."
                action={
                    <div className="flex flex-wrap items-center gap-3">
                        {canSwitchBranch && branches.length > 0 && (
                            <Select value={selectedBranchId ? String(selectedBranchId) : undefined} onValueChange={changeBranch}>
                                <SelectTrigger className="w-52" aria-label="Elegir sucursal"><SelectValue placeholder="Elige una sucursal" /></SelectTrigger>
                                <SelectContent>
                                    {branches.map((b) => <SelectItem key={b.id} value={String(b.id)}>{b.name}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        )}
                        {canManagePerfumes && (
                            <Button onClick={() => setCreating(true)}><Plus className="size-4" />Nuevo perfume</Button>
                        )}
                    </div>
                }
            />

            {selectedBranchId == null ? (
                <Card className="rounded-lg">
                    <EmptyState icon={Boxes} title="Sin sucursal" description="No tienes una sucursal asignada. Pídele a un administrador que te asigne una para ver y cargar stock." />
                </Card>
            ) : (
                <>
                    <StockTabs active="extractos" branchId={selectedBranchId} />

                    <div className="grid gap-4 sm:grid-cols-3">
                        <StatCard label="Extractos" value={stats.perfumes} icon={SprayCan} tone="primary" />
                        <StatCard label="Total en onzas" value={formatOunces(stats.total_oz)} icon={Boxes} tone="info" />
                        <StatCard label="Sin stock" value={stats.out_of_stock} icon={PackageX} tone="warning" />
                    </div>

                    <Card className="rounded-lg">
                        <CardContent className="space-y-4 p-6 pb-0">
                            <ListSearch routeName="inventory.index" filters={{ search: filters.search, branch: selectedBranchId }} only={['items', 'stats', 'filters']} placeholder="Buscar por nombre o código" label="Buscar en el stock" />
                        </CardContent>

                        {items.length === 0 ? (
                            <EmptyState icon={SprayCan} title="No hay extractos" description="Crea un perfume para empezar a cargar onzas." />
                        ) : (
                            <div className="mt-4 overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Código</TableHead>
                                            <TableHead>Perfume</TableHead>
                                            <TableHead className="text-right">Onzas</TableHead>
                                            {(restock || canAdjust) && <TableHead className="w-40 text-right"><span className="sr-only">Acciones</span></TableHead>}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {items.map((item) => (
                                            <TableRow key={item.perfume_id}>
                                                <TableCell><code className="rounded bg-muted px-1.5 py-0.5 text-xs text-muted-foreground">{item.uuid.slice(0, 8)}</code></TableCell>
                                                <TableCell className="font-medium">{item.name}</TableCell>
                                                <TableCell className="text-right tabular-nums">{formatOunces(item.quantity_oz)}</TableCell>
                                                {(restock || canAdjust) && (
                                                    <TableCell className="text-right">
                                                        <div className="flex justify-end gap-2">
                                                            {restock && (
                                                                <Button size="sm" variant="outline" onClick={() => setRestocking(item)}>
                                                                    <Plus className="size-4" />Reabastecer
                                                                </Button>
                                                            )}
                                                            {canAdjust && (
                                                                <Button size="sm" variant="outline" onClick={() => setAdjusting(item)}>
                                                                    Ajustar
                                                                </Button>
                                                            )}
                                                        </div>
                                                    </TableCell>
                                                )}
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </Card>
                </>
            )}

            {restocking && <RestockDialog branchId={selectedBranchId} perfume={restocking} onClose={() => setRestocking(null)} />}
            {adjusting && <AdjustStockDialog kind="extract" branchId={selectedBranchId} item={{ name: adjusting.name, perfume_id: adjusting.perfume_id }} onClose={() => setAdjusting(null)} />}
            {creating && <NewPerfumeDialog branchId={selectedBranchId} categoryOptions={categoryOptions} onClose={() => setCreating(false)} />}
        </AppLayout>
    );
}
