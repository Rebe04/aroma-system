import { router } from '@inertiajs/react';
import { useState } from 'react';
import { DoorClosed } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@/Components/PageHeader';
import OpenShiftPanel from '@/Components/OpenShiftPanel';
import PosLineBuilder from '@/Components/PosLineBuilder';
import PosCart from '@/Components/PosCart';
import StockWarningDialog from '@/Components/StockWarningDialog';
import CloseShiftDialog from '@/Components/CloseShiftDialog';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { formatCurrency, relativeTime } from '@/lib/format';

function detectShortages(lines, designated) {
    const short = new Set();
    const ozByPerfume = {}; const unitsByContainer = {}; let drops = 0;
    for (const l of lines) {
        ozByPerfume[l.perfume.id] = (ozByPerfume[l.perfume.id] ?? 0) + l.ounces;
        unitsByContainer[l.container.id] = (unitsByContainer[l.container.id] ?? 0) + 1;
        drops += l.drops;
    }
    for (const l of lines) {
        if (ozByPerfume[l.perfume.id] > Number(l.perfume.quantity_oz)) short.add(l.perfume.name);
        if (unitsByContainer[l.container.id] > Number(l.container.quantity)) short.add(l.container.name);
    }
    if (designated?.pheromone && drops > Number(designated.pheromone.quantity)) short.add('Feromonas');
    return [...short];
}

export default function Index({ openShift, canOpen, catalog }) {
    const [lines, setLines] = useState([]);
    const [warning, setWarning] = useState(null);
    const [closing, setClosing] = useState(false);
    const [processing, setProcessing] = useState(false);

    if (!openShift) {
        return (
            <AppLayout title="Ventas" breadcrumbs={[{ label: 'Ventas' }]}>
                <PageHeader title="Ventas" description="Abrí tu turno para empezar a vender." />
                <OpenShiftPanel canOpen={canOpen} />
            </AppLayout>
        );
    }

    const submit = () => {
        setProcessing(true);
        router.post(route('sales.store'), {
            items: lines.map((l) => ({ container_id: l.container.id, perfume_id: l.perfume.id, ounces: l.ounces, pheromone_drops: l.drops })),
        }, {
            preserveScroll: true,
            onSuccess: () => { setLines([]); setWarning(null); },
            onFinish: () => setProcessing(false),
        });
    };

    const checkout = () => {
        const shortages = detectShortages(lines, catalog.designated);
        if (shortages.length > 0) { setWarning(shortages); return; }
        submit();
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
                    <CardContent><PosLineBuilder containers={catalog.containers} perfumes={catalog.perfumes} pheromonePricePerDrop={catalog.pheromonePricePerDrop} onAdd={(line) => setLines((prev) => [...prev, line])} /></CardContent>
                </Card>
                <Card className="rounded-lg"><CardHeader><CardTitle>Carrito</CardTitle></CardHeader>
                    <CardContent><PosCart lines={lines} onRemove={(id) => setLines((prev) => prev.filter((l) => l.id !== id))} onCheckout={checkout} processing={processing} /></CardContent>
                </Card>
            </div>

            {warning && <StockWarningDialog shortages={warning} onConfirm={submit} onCancel={() => setWarning(null)} processing={processing} />}
            {closing && <CloseShiftDialog shift={openShift} onClose={() => setClosing(false)} />}
        </AppLayout>
    );
}
