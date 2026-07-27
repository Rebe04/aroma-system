const RELATIVE = new Intl.RelativeTimeFormat('es', { numeric: 'auto' });

const UNITS = [
    ['year', 31536000],
    ['month', 2592000],
    ['day', 86400],
    ['hour', 3600],
    ['minute', 60],
];

export function relativeTime(iso) {
    if (!iso) {
        return null;
    }

    const seconds = (new Date(iso).getTime() - Date.now()) / 1000;

    for (const [unit, size] of UNITS) {
        if (Math.abs(seconds) >= size) {
            return RELATIVE.format(Math.round(seconds / size), unit);
        }
    }

    return RELATIVE.format(Math.round(seconds), 'second');
}

const DATE = new Intl.DateTimeFormat('es-CO', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
});

export function formatDate(iso) {
    return iso ? DATE.format(new Date(iso)) : null;
}

const CURRENCY = new Intl.NumberFormat('es-CO', {
    style: 'currency',
    currency: 'COP',
    minimumFractionDigits: 2,
});

export function formatCurrency(value) {
    return CURRENCY.format(Number(value ?? 0));
}

const OUNCES = new Intl.NumberFormat('es-CO', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

export function formatOunces(value) {
    return `${OUNCES.format(Number(value ?? 0))} oz`;
}

export const OZ_IN_ML = 29.5735;

export function ozToMl(oz) {
    return Number(oz ?? 0) * OZ_IN_ML;
}

export function mlToOz(ml) {
    return Number(ml ?? 0) / OZ_IN_ML;
}

const OZ2 = new Intl.NumberFormat('es-CO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export function formatMl(ml) {
    const value = Number(ml ?? 0);
    return `${value} ml (≈ ${OZ2.format(value / OZ_IN_ML)} oz)`;
}

const QTY = new Intl.NumberFormat('es-CO', { maximumFractionDigits: 3 });

/** Capacidad sin la conversion a onzas: en el POS solo agrega ruido. */
export function formatMlShort(ml) {
    return `${QTY.format(Number(ml ?? 0))} ml`;
}

export function formatQuantity(value, unitAbbr) {
    return `${QTY.format(Number(value ?? 0))}${unitAbbr ? ` ${unitAbbr}` : ''}`;
}

// Se acerca a round(x, 2) de PHP para redondear plata en el cliente (POS:
// líneas del carrito, montos y recargos del diálogo de cobro). JS y PHP
// redondean distinto justo en el borde binario exacto, así que en el peor
// caso una previsualización puede diferir del servidor por un centavo — el
// servidor siempre recalcula y es quien guarda la cifra autoritativa; esto
// es solo una aproximación para mostrarle algo consistente al cajero.
export function round2(n) {
    return Math.round((Number(n) || 0) * 100) / 100;
}
