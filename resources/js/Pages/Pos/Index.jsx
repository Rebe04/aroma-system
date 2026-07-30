import { router } from '@inertiajs/react';
import { useState } from 'react';
import { DoorClosed } from 'lucide-react';
import { toast } from 'sonner';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import OpenShiftPanel from '@/Components/OpenShiftPanel';
import PosLineBuilder from '@/Components/PosLineBuilder';
import PosCart from '@/Components/PosCart';
import StockWarningDialog from '@/Components/StockWarningDialog';
import PosPaymentDialog from '@/Components/PosPaymentDialog';
import CloseShiftDialog from '@/Components/CloseShiftDialog';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { formatCurrency, ozToMl, relativeTime } from '@/lib/format';

// Mirrors the serialized ->value strings of App\Enums\SupplyUnit (see
// app/Enums/SupplyUnit.php) — not new literals, just the same wire values
// PosController sends for a designated supply's unit.
const SUPPLY_UNIT = { DROP: 'gota', LITER: 'litro', MILLILITER: 'ml' };

function detectShortages(lines, designated) {
    const short = new Set();
    const decants = lines.filter((l) => l.kind !== 'product');
    const productLines = lines.filter((l) => l.kind === 'product');
    const ozByPerfume = {}; const unitsByContainer = {}; const unitsByProduct = {};
    let drops = 0; let fillMl = 0;

    for (const l of decants) {
        ozByPerfume[l.perfume.id] = (ozByPerfume[l.perfume.id] ?? 0) + l.ounces;
        unitsByContainer[l.container.id] = (unitsByContainer[l.container.id] ?? 0) + 1;
        drops += l.drops;
        fillMl += Math.max(0, Number(l.container.capacity_ml) - ozToMl(l.ounces));
    }
    for (const l of decants) {
        if (ozByPerfume[l.perfume.id] > Number(l.perfume.quantity_oz)) short.add(l.perfume.name);
        if (unitsByContainer[l.container.id] > Number(l.container.quantity)) short.add(l.container.name);
    }

    // El mismo producto en dos lineas se suma antes de comparar: el servidor
    // tambien lo agrega antes de descontar.
    for (const l of productLines) {
        unitsByProduct[l.product.id] = (unitsByProduct[l.product.id] ?? 0) + l.quantity;
    }
    for (const l of productLines) {
        if (unitsByProduct[l.product.id] > Number(l.product.quantity)) short.add(l.product.name);
    }

    // Only warn when the designated supply is stocked in a unit the server
    // actually consumes from — RegisterSale.php deducts pheromone drops only
    // when the supply's unit is Drop, and alcohol fill only when it's
    // Liter/Milliliter, silently skipping (with a logged warning) anything
    // else. Warning here about a unit the server would never touch would be
    // a guaranteed-false alarm that trains cashiers to click through it.
    if (designated?.pheromone && designated.pheromone.unit === SUPPLY_UNIT.DROP && drops > Number(designated.pheromone.quantity)) {
        short.add('Feromonas');
    }
    if (designated?.alcohol) {
        const unit = designated.alcohol.unit;
        const amount = unit === SUPPLY_UNIT.LITER ? fillMl / 1000 : unit === SUPPLY_UNIT.MILLILITER ? fillMl : null;
        if (amount !== null && amount > Number(designated.alcohol.quantity)) short.add('Alcohol');
    }
    return [...short];
}

export default function Index({ openShift, canOpen, catalog }) {
    const [lines, setLines] = useState([]);
    const [warning, setWarning] = useState(null);
    const [paying, setPaying] = useState(false);
    const [closing, setClosing] = useState(false);
    const [processing, setProcessing] = useState(false);

    if (!openShift) {
        return (
            <AppLayout title="Ventas" breadcrumbs={[{ label: 'Ventas' }]}>
                <PageHeader title="Ventas" description="Abre tu turno para empezar a vender." />
                <OpenShiftPanel canOpen={canOpen} />
            </AppLayout>
        );
    }

    const subtotal = lines.reduce((sum, l) => sum + l.lineTotal, 0);

    const submit = (payments) => {
        setProcessing(true);
        router.post(route('sales.store'), {
            items: lines.filter((l) => l.kind !== 'product').map((l) => ({ container_id: l.container.id, perfume_id: l.perfume.id, ounces: l.ounces, pheromone_drops: l.drops })),
            products: lines.filter((l) => l.kind === 'product').map((l) => ({ product_id: l.product.id, quantity: l.quantity })),
            payments,
        }, {
            preserveScroll: true,
            onSuccess: () => { setLines([]); setWarning(null); setPaying(false); },
            onError: (errors) => {
                const message = Object.values(errors)[0];
                if (message) toast.error(message);
            },
            onFinish: () => setProcessing(false),
        });
    };

    const checkout = () => {
        const shortages = detectShortages(lines, catalog.designated);
        if (shortages.length > 0) { setWarning(shortages); return; }
        setPaying(true);
    };

    return (
        <AppLayout title="Ventas" breadcrumbs={[{ label: 'Ventas' }]}>
            <PageHeader
                title="Ventas"
                description={`Turno abierto ${relativeTime(openShift.opened_at)} · ${openShift.sales_count} ventas · ${formatCurrency(openShift.sales_total)}`}
                action={<Button variant="outline" onClick={() => setClosing(true)}><DoorClosed className="size-4" />Cerrar turno</Button>}
            />
            <div className="grid gap-6 lg:grid-cols-2">
                <Card className="rounded-lg"><CardHeader><CardTitle>Nueva línea</CardTitle></CardHeader>
                    <CardContent><PosLineBuilder containers={catalog.containers} perfumes={catalog.perfumes} products={catalog.products} pheromonePricePerDrop={catalog.pheromonePricePerDrop} onAdd={(line) => setLines((prev) => [...prev, line])} /></CardContent>
                </Card>
                <Card className="rounded-lg"><CardHeader><CardTitle>Carrito</CardTitle></CardHeader>
                    <CardContent><PosCart lines={lines} onRemove={(id) => setLines((prev) => prev.filter((l) => l.id !== id))} onCheckout={checkout} processing={processing} /></CardContent>
                </Card>
            </div>

            {warning && (
                <StockWarningDialog
                    shortages={warning}
                    onConfirm={() => { setWarning(null); setPaying(true); }}
                    onCancel={() => setWarning(null)}
                    processing={processing}
                />
            )}
            {paying && (
                <PosPaymentDialog
                    subtotal={subtotal}
                    methods={catalog.paymentMethods}
                    processing={processing}
                    onConfirm={submit}
                    onCancel={() => setPaying(false)}
                />
            )}
            {closing && <CloseShiftDialog shift={openShift} onClose={() => setClosing(false)} />}
        </AppLayout>
    );
}
