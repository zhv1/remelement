export function formatMoney(value: string | number | null | undefined): string {
    return Number(value ?? 0).toLocaleString('ru-RU', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    });
}

function parseDate(value: string): Date {
    // Дата без времени (YYYY-MM-DD) — разбираем как локальную, чтобы не сдвигать день.
    if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        const [year, month, day] = value.split('-').map(Number);
        return new Date(year, month - 1, day);
    }

    return new Date(value);
}

export function formatDate(value: string | null | undefined): string {
    if (!value) return '—';

    return parseDate(value).toLocaleDateString('ru-RU', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

export function formatDateShort(value: string | null | undefined): string {
    if (!value) return '—';

    return parseDate(value).toLocaleDateString('ru-RU', {
        day: '2-digit',
        month: 'short',
    });
}

export function formatDateTime(value: string | null | undefined): string {
    if (!value) return '—';

    return parseDate(value).toLocaleString('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

export const PAYMENT_METHODS: Record<string, string> = {
    cash: 'Наличные',
    card: 'Карта',
    transfer: 'Перевод',
    account: 'Безналичный расчёт',
};
