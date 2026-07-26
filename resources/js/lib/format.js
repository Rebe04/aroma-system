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

const DATE = new Intl.DateTimeFormat('es-AR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
});

export function formatDate(iso) {
    return iso ? DATE.format(new Date(iso)) : null;
}

const CURRENCY = new Intl.NumberFormat('es-AR', {
    style: 'currency',
    currency: 'ARS',
    minimumFractionDigits: 2,
});

export function formatCurrency(value) {
    return CURRENCY.format(Number(value ?? 0));
}

const OUNCES = new Intl.NumberFormat('es-AR', {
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

const OZ2 = new Intl.NumberFormat('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export function formatMl(ml) {
    const value = Number(ml ?? 0);
    return `${value} ml (≈ ${OZ2.format(value / OZ_IN_ML)} oz)`;
}

const QTY = new Intl.NumberFormat('es-AR', { maximumFractionDigits: 3 });

export function formatQuantity(value, unitAbbr) {
    return `${QTY.format(Number(value ?? 0))}${unitAbbr ? ` ${unitAbbr}` : ''}`;
}
