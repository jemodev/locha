const amountFormatter = new Intl.NumberFormat('es-VE', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

const rateFormatter = new Intl.NumberFormat('es-VE', {
    minimumFractionDigits: 4,
    maximumFractionDigits: 4,
});

const percentFormatter = new Intl.NumberFormat('es-VE', {
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
});

export function formatVePercent(value: number): string {
    return `${percentFormatter.format(value)}%`;
}

export const rateSourceLabels: Record<string, string> = {
    bcv: 'BCV',
    fallback: 'Fuente alternativa',
    manual: 'Manual',
};

export function parseVeNumber(input: string): string {
    const trimmed = input.trim();

    if (trimmed === '') {
        return '';
    }

    let normalized = trimmed;

    if (normalized.includes(',') && normalized.includes('.')) {
        normalized = normalized.replace(/\./g, '');
    }

    return normalized.replace(',', '.');
}

export function formatVeAmount(value: number): string {
    return amountFormatter.format(value);
}

export function formatVeRate(value: number): string {
    return rateFormatter.format(value);
}

export function estimateUsd(
    amount: string,
    currency: 'VES' | 'USD',
    rate: string,
): number | null {
    const parsedAmount = Number(parseVeNumber(amount));
    const parsedRate = Number(parseVeNumber(rate));

    if (!Number.isFinite(parsedAmount) || parsedAmount <= 0) {
        return null;
    }

    if (currency === 'USD') {
        return parsedAmount;
    }

    if (!Number.isFinite(parsedRate) || parsedRate <= 0) {
        return null;
    }

    return parsedAmount / parsedRate;
}