import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Boxes, PackageX, Plus, SprayCan } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import EmptyState from '@/Components/EmptyState';
import StatCard from '@/Components/StatCard';
import ListSearch from '@/Components/ListSearch';
import RestockDialog from '@/Components/RestockDialog';
import NewPerfumeDialog from '@/Components/NewPerfumeDialog';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { formatOunces } from '@/lib/format';

export default function Index({ branches, selectedBranchId, items, stats, filters, canSwitchBranch, canManagePerfumes, restock, categoryOptions }) {
    const [restocking, setRestocking] = useState(null);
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
                                <SelectTrigger className="w-52" aria-label="Elegir sucursal"><SelectValue placeholder="Elegí una sucursal" /></SelectTrigger>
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
                    <EmptyState icon={Boxes} title="Sin sucursal" description="No tenés una sucursal asignada. Pedí a un administrador que te asigne una para ver y cargar stock." />
                </Card>
            ) : (
                <>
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
                            <EmptyState icon={SprayCan} title="No hay extractos" description="Creá un perfume para empezar a cargar onzas." />
                        ) : (
                            <div className="mt-4 overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Código</TableHead>
                                            <TableHead>Perfume</TableHead>
                                            <TableHead className="text-right">Onzas</TableHead>
                                            {restock && <TableHead className="w-32 text-right"><span className="sr-only">Reabastecer</span></TableHead>}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {items.map((item) => (
                                            <TableRow key={item.perfume_id}>
                                                <TableCell><code className="rounded bg-muted px-1.5 py-0.5 text-xs text-muted-foreground">{item.uuid.slice(0, 8)}</code></TableCell>
                                                <TableCell className="font-medium">{item.name}</TableCell>
                                                <TableCell className="text-right tabular-nums">{formatOunces(item.quantity_oz)}</TableCell>
                                                {restock && (
                                                    <TableCell className="text-right">
                                                        <Button size="sm" variant="outline" onClick={() => setRestocking(item)}>
                                                            <Plus className="size-4" />Reabastecer
                                                        </Button>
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
            {creating && <NewPerfumeDialog branchId={selectedBranchId} categoryOptions={categoryOptions} onClose={() => setCreating(false)} />}
        </AppLayout>
    );
}
