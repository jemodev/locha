const longDay = new Intl.DateTimeFormat('es-VE', {
    weekday: 'long',
    day: 'numeric',
    month: 'short',
});

const monthYear = new Intl.DateTimeFormat('es-VE', {
    month: 'long',
    year: 'numeric',
});

function capitalize(value: string): string {
    return value.charAt(0).toUpperCase() + value.slice(1);
}

export function asDate(value: string): Date {
    return new Date(`${value}T12:00:00`);
}

export function formatLongDay(value: string): string {
    return capitalize(longDay.format(asDate(value)).replace(' de ', ' '));
}

export function formatMonthYear(value: string): string {
    return capitalize(monthYear.format(asDate(value)).replace(' de ', ' '));
}

export function localToday(): string {
    const now = new Date();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');

    return `${now.getFullYear()}-${month}-${day}`;
}
