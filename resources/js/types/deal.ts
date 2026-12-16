export interface DealItem {
    id: number;
    name: string;
    price: string | number;
    quantity: number;
    subtotal: string | number;
    bazon_id: number | null;
    product?: {
        id: number;
        name: string;
        mfrnumber?: string | null;
        manufacturer?: string | null;
    } | null;
}

export interface DealPayment {
    id: number;
    amount: string | number;
    method: string;
    comment: string | null;
    paid_at: string;
    user?: { id: number; name: string } | null;
}

export interface DealEvent {
    id: number;
    type: string;
    message: string;
    created_at: string;
    user?: { id: number; name: string } | null;
}

export type DealStatus = 'new' | 'reserved' | 'paid' | 'ready' | 'issued' | 'cancelled';

export type PaymentState = 'unpaid' | 'partial' | 'paid' | 'overpaid';

export interface Deal {
    id: number;
    number: string;
    status: DealStatus;
    status_label: string;
    payment_state: PaymentState;
    payment_state_label: string;
    is_overdue: boolean;
    total: string | number;
    paid_total: string | number;
    balance: number;
    reserve_until: string | null;
    issued_at: string | null;
    cancelled_at: string | null;
    created_at: string;
    client_name: string;
    client_phone: string | null;
    client_email: string | null;
    storage: string;
    delivery_comment: string | null;
    comment: string | null;
    source: string | null;
    responsible: string | null;
    items_count?: number;
    items?: DealItem[];
    payments?: DealPayment[];
    events?: DealEvent[];
}

export interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
}
