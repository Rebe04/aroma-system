import { useState } from 'react';
import { Plus } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/Components/ui/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/Components/ui/tabs';
import PerfumeCombobox from '@/Components/PerfumeCombobox';
import ProductCombobox from '@/Components/ProductCombobox';
import SupplyImage from '@/Components/SupplyImage';
import { formatCurrency, formatMlShort, round2 } from '@/lib/format';

export default function PosLineBuilder({ containers, perfumes, products, pheromonePricePerDrop, onAdd }) {
    const [containerId, setContainerId] = useState('');
    const [perfumeId, setPerfumeId] = useState('');
    const [ounces, setOunces] = useState('0');
    const [drops, setDrops] = useState('0');

    const [productId, setProductId] = useState('');
    const [units, setUnits] = useState('1');

    const container = containers.find((c) => String(c.id) === containerId) ?? null;
    const perfume = perfumes.find((p) => String(p.id) === perfumeId) ?? null;

    const oz = Number(ounces) || 0;
    const nDrops = Number(drops) || 0;
    // Redondeado igual que el total que se guarda al agregar (ver el
    // comentario en add()): si esta previsualizacion se queda en crudo, el
    // cajero puede leer un numero antes de agregar que no coincide con el
    // que termina en el carrito.
    const lineTotal = perfume ? round2(oz * Number(perfume.price_per_oz ?? 0) + Number(container?.price ?? 0) + nDrops * Number(pheromonePricePerDrop)) : 0;
    const canAdd = container && perfume && oz > 0;

    const product = products.find((p) => String(p.id) === productId) ?? null;
    const nUnits = Number(units) || 0;
    const productLineTotal = product ? round2(nUnits * Number(product.price ?? 0)) : 0;
    const canAddProduct = Boolean(product) && nUnits > 0;

    const add = () => {
        if (!canAdd) return;
        // Coerce at the point of entry: the native step="0.01"/step="1" only
        // constrains a real form submit, and Agregar is a plain button, so a
        // typed "1.125" or "2.5" drops would otherwise reach the cart looking
        // fine and only fail server-side validation (decimal:0,2 / integer)
        // with no recourse for the cashier.
        const roundedOz = Number(oz.toFixed(2));
        const wholeDrops = Math.trunc(nDrops);
        // Redondeado aqui, no solo al sumar el carrito: price_per_oz es
        // decimal(12,2), asi que una linea puede dar en crudo 30000.015.
        // RegisterSale redondea cada line_total antes de sumarlos, asi que si
        // el carrito no hace lo mismo por linea, dos lineas asi dan un
        // subtotal de cliente que difiere del subtotal del servidor por un
        // centavo — y el monto precargado en PosPaymentDialog queda rechazado
        // sin que el cajero tenga forma de corregirlo a mano.
        const total = perfume
            ? round2(roundedOz * Number(perfume.price_per_oz ?? 0) + Number(container?.price ?? 0) + wholeDrops * Number(pheromonePricePerDrop))
            : 0;
        // crypto.randomUUID only exists in a secure context, and this POS is
        // expected to run over plain http on the shop's LAN — there it would be
        // undefined and throw, disabling the cart entirely. The fallback keeps
        // ids unique enough for a client-side cart: onRemove filters by
        // equality, so two lines added in the same millisecond must not collide.
        const lineId = crypto.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`;
        onAdd({ id: lineId, kind: 'decant', container, perfume, ounces: roundedOz, drops: wholeDrops, lineTotal: total });
        setPerfumeId('');
        setOunces('0');
        setDrops('0');
    };

    const addProduct = () => {
        if (!canAddProduct) return;
        // Se trunca aqui igual que las gotas: el step="1" solo restringe un
        // submit nativo, y Agregar es un boton simple, asi que un "2,5"
        // escrito a mano llegaria al carrito con buena cara y solo fallaria
        // contra la validacion del servidor, sin recurso para el cajero.
        const wholeUnits = Math.trunc(nUnits);
        const total = round2(wholeUnits * Number(product.price ?? 0));
        const lineId = crypto.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`;
        onAdd({ id: lineId, kind: 'product', product, quantity: wholeUnits, lineTotal: total });
        setProductId('');
        setUnits('1');
    };

    return (
        <Tabs defaultValue="decantado">
            <TabsList className="grid w-full grid-cols-2">
                <TabsTrigger value="decantado">Decantado</TabsTrigger>
                <TabsTrigger value="producto">Producto</TabsTrigger>
            </TabsList>

            <TabsContent value="decantado" className="space-y-4 pt-4">
                <div className="space-y-2">
                    <Label htmlFor="pos-container">Envase</Label>
                    <Select value={containerId} onValueChange={setContainerId}>
                        <SelectTrigger id="pos-container"><SelectValue placeholder="Elige un envase" /></SelectTrigger>
                        <SelectContent>
                            {containers.map((c) => (
                                <SelectItem key={c.id} value={String(c.id)}>
                                    <span className="flex items-center gap-2">
                                        {c.quantity <= 0 && (
                                            <>
                                                <span className="size-2 shrink-0 rounded-full bg-danger" aria-hidden="true" />
                                                <span className="sr-only">Sin stock:</span>
                                            </>
                                        )}
                                        {c.name} · {formatMlShort(c.capacity_ml)}{c.price > 0 ? ` · ${formatCurrency(c.price)}` : ''}
                                    </span>
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {container && container.quantity <= 0 && (
                        <p role="status" className="text-sm text-danger">Este envase no tiene stock en el sistema.</p>
                    )}
                </div>

                <div className="space-y-2">
                    <Label htmlFor="pos-perfume">Extracto</Label>
                    <PerfumeCombobox id="pos-perfume" perfumes={perfumes} value={perfumeId} onChange={setPerfumeId} />
                </div>

                <div className="grid grid-cols-2 gap-4">
                    <div className="space-y-2">
                        <Label htmlFor="pos-ounces">Onzas</Label>
                        <Input id="pos-ounces" type="number" step="0.01" min="0.01" inputMode="decimal" value={ounces} onChange={(e) => setOunces(e.target.value)} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="pos-drops">Feromonas (gotas)</Label>
                        <Input id="pos-drops" type="number" step="1" min="0" inputMode="numeric" value={drops} onChange={(e) => setDrops(e.target.value)} />
                    </div>
                </div>

                <div className="flex items-center justify-between rounded-lg bg-muted/50 px-4 py-3">
                    <span className="text-sm text-muted-foreground">Total de la línea</span>
                    <span className="text-lg font-semibold tabular-nums">{formatCurrency(lineTotal)}</span>
                </div>

                <Button type="button" className="w-full" disabled={!canAdd} onClick={add}>
                    <Plus className="size-4" />Agregar al carrito
                </Button>
            </TabsContent>

            <TabsContent value="producto" className="space-y-4 pt-4">
                <div className="space-y-2">
                    <Label htmlFor="pos-product">Producto</Label>
                    <ProductCombobox id="pos-product" products={products} value={productId} onChange={setProductId} />
                </div>

                {product && (
                    <div className="flex items-center gap-3 rounded-lg bg-muted/50 px-4 py-3">
                        <SupplyImage url={product.image_url} alt={product.name} className="size-12" />
                        <div className="min-w-0 flex-1">
                            <p className="truncate text-sm font-medium">{product.name}</p>
                            <p className="text-xs text-muted-foreground">
                                {formatCurrency(product.price)} · {product.quantity} u. disponibles
                            </p>
                        </div>
                    </div>
                )}

                {product && product.quantity <= 0 && (
                    <p role="status" className="text-sm text-danger">Este producto no tiene stock en el sistema.</p>
                )}

                <div className="space-y-2">
                    <Label htmlFor="pos-units">Cantidad</Label>
                    <Input id="pos-units" type="number" step="1" min="1" inputMode="numeric" value={units} onChange={(e) => setUnits(e.target.value)} />
                </div>

                <div className="flex items-center justify-between rounded-lg bg-muted/50 px-4 py-3">
                    <span className="text-sm text-muted-foreground">Total de la línea</span>
                    <span className="text-lg font-semibold tabular-nums">{formatCurrency(productLineTotal)}</span>
                </div>

                <Button type="button" className="w-full" disabled={!canAddProduct} onClick={addProduct}>
                    <Plus className="size-4" />Agregar al carrito
                </Button>
            </TabsContent>
        </Tabs>
    );
}
