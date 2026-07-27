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

// Redondea a 2 decimales igual que round(x, 2) de PHP, incluso justo en un
// borde de medio centavo (p. ej. 0.15 oz x $33,70 = 5.055). x*100 en punto
// flotante puede caer un pelo por debajo del entero.5 exacto (505.5 se
// almacena como 505.49999999999994), y Math.round de eso da 505 en vez de
// 506 — un centavo menos que PHP, que sí corrige ese ruido antes de
// redondear. toPrecision(15) recorta ese ruido de los últimos bits (un
// double da ~15-17 dígitos significativos fiables) para recuperar el 505.5
// exacto antes de redondear. El signo se maneja aparte porque Math.round
// redondea los .5 hacia +Infinito, no lejos de cero como PHP: sin eso,
// round2(-5.055) daría -5.05 en vez de -5.06. Con todo esto el servidor
// sigue siendo quien recalcula y guarda la cifra autoritativa; esto es la
// aproximación que le muestra al cajero antes de esa validación final.
export function round2(n) {
    const x = Number(n) || 0;
    const sign = x < 0 ? -1 : 1;
    const scaled = Number((Math.abs(x) * 100).toPrecision(15));
    return (sign * Math.round(scaled)) / 100;
}
