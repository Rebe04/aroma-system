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
