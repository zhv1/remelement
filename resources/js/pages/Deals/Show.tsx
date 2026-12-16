import type { ReactNode } from 'react';
import { Head, Link } from '@inertiajs/react';
import AppLayout from '@/layouts/AppLayout';
import DealStatusBadge from '@/components/DealStatusBadge';
import { formatDate, formatDateTime, formatMoney, PAYMENT_METHODS } from '@/lib/format';
import type { Deal } from '@/types/deal';

const PAYMENT_CLASS: Record<string, string> = {
    paid: 'badge-success',
    partial: 'badge-warning',
    overpaid: 'badge-error',
    unpaid: 'badge-ghost',
};

function InfoRow({ label, children }: { label: string; children: ReactNode }) {
    if (!children) return null;

    return (
        <div>
            <dt className="text-xs uppercase tracking-wide text-base-content/50">{label}</dt>
            <dd className="text-sm">{children}</dd>
        </div>
    );
}

export default function DealShow({ deal }: { deal: Deal }) {
    const items = deal.items ?? [];
    const payments = deal.payments ?? [];
    const events = deal.events ?? [];

    return (
        <>
            <Head title={`Сделка ${deal.number}`} />
            <div className="p-6 space-y-5 max-w-6xl mx-auto">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Link href="/my-deals" className="btn btn-ghost btn-sm">
                        ← Все сделки
                    </Link>
                    <DealStatusBadge deal={deal} />
                </div>

                <div className="card bg-base-100 shadow">
                    <div className="card-body gap-4">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h1 className="text-2xl font-semibold">Сделка {deal.number}</h1>
                                <p className="text-sm text-base-content/60">
                                    Создана {formatDate(deal.created_at)}
                                    {deal.responsible ? ` · ${deal.responsible}` : ''}
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-2 text-sm">
                                {deal.source && (
                                    <span className="badge badge-outline">{deal.source}</span>
                                )}
                                <span
                                    className={`badge ${PAYMENT_CLASS[deal.payment_state] ?? 'badge-ghost'}`}
                                >
                                    {deal.payment_state_label}
                                </span>
                            </div>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-3">
                            <div className="rounded-box bg-base-200/60 p-4">
                                <div className="text-xs text-base-content/50">Сумма сделки</div>
                                <div className="text-xl font-semibold">
                                    {formatMoney(deal.total)} ₽
                                </div>
                            </div>
                            <div className="rounded-box bg-base-200/60 p-4">
                                <div className="text-xs text-base-content/50">Оплачено</div>
                                <div className="text-xl font-semibold text-success">
                                    {formatMoney(deal.paid_total)} ₽
                                </div>
                            </div>
                            <div className="rounded-box bg-base-200/60 p-4">
                                <div className="text-xs text-base-content/50">
                                    {deal.balance >= 0 ? 'Осталось оплатить' : 'Переплата'}
                                </div>
                                <div
                                    className={`text-xl font-semibold ${deal.balance > 0 ? 'text-warning' : ''}`}
                                >
                                    {formatMoney(Math.abs(deal.balance))} ₽
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div className="grid gap-5 lg:grid-cols-3">
                    <div className="space-y-5 lg:col-span-2">
                        <div className="card bg-base-100 shadow">
                            <div className="card-body gap-3">
                                <h2 className="card-title text-lg">Позиции</h2>
                                {items.length === 0 ? (
                                    <p className="text-sm text-base-content/60">
                                        В сделке нет позиций.
                                    </p>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="table table-sm">
                                            <thead>
                                                <tr>
                                                    <th>Наименование</th>
                                                    <th className="text-right">Кол-во</th>
                                                    <th className="text-right">Цена</th>
                                                    <th className="text-right">Сумма</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {items.map((item) => (
                                                    <tr key={item.id}>
                                                        <td>
                                                            <div className="font-medium">
                                                                {item.name}
                                                            </div>
                                                            {(item.product?.manufacturer ||
                                                                item.product?.mfrnumber) && (
                                                                <div className="text-xs text-base-content/50">
                                                                    {[
                                                                        item.product?.manufacturer,
                                                                        item.product?.mfrnumber,
                                                                    ]
                                                                        .filter(Boolean)
                                                                        .join(' · ')}
                                                                </div>
                                                            )}
                                                        </td>
                                                        <td className="text-right">
                                                            {item.quantity}
                                                        </td>
                                                        <td className="text-right">
                                                            {formatMoney(item.price)} ₽
                                                        </td>
                                                        <td className="text-right font-medium">
                                                            {formatMoney(item.subtotal)} ₽
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                            <tfoot>
                                                <tr>
                                                    <th colSpan={3} className="text-right">
                                                        Итого
                                                    </th>
                                                    <th className="text-right">
                                                        {formatMoney(deal.total)} ₽
                                                    </th>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                )}
                            </div>
                        </div>

                        <div className="card bg-base-100 shadow">
                            <div className="card-body gap-3">
                                <h2 className="card-title text-lg">Платежи</h2>
                                {payments.length === 0 ? (
                                    <p className="text-sm text-base-content/60">
                                        Оплат по сделке пока нет.
                                    </p>
                                ) : (
                                    <ul className="divide-y divide-base-200 text-sm">
                                        {payments.map((payment) => (
                                            <li
                                                key={payment.id}
                                                className="flex items-start justify-between gap-3 py-2"
                                            >
                                                <div>
                                                    <div className="font-medium">
                                                        {formatDateTime(payment.paid_at)}
                                                    </div>
                                                    <div className="text-xs text-base-content/50">
                                                        {PAYMENT_METHODS[payment.method] ??
                                                            payment.method}
                                                        {payment.comment
                                                            ? ` · ${payment.comment}`
                                                            : ''}
                                                    </div>
                                                </div>
                                                <div className="font-semibold text-success">
                                                    +{formatMoney(payment.amount)} ₽
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </div>

                        <div className="card bg-base-100 shadow">
                            <div className="card-body gap-3">
                                <h2 className="card-title text-lg">История сделки</h2>
                                {events.length === 0 ? (
                                    <p className="text-sm text-base-content/60">История пуста.</p>
                                ) : (
                                    <ul className="space-y-3">
                                        {events.map((event) => (
                                            <li key={event.id} className="flex gap-3 text-sm">
                                                <span className="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-primary" />
                                                <div>
                                                    <div>{event.message}</div>
                                                    <div className="text-xs text-base-content/50">
                                                        {formatDateTime(event.created_at)}
                                                        {event.user?.name
                                                            ? ` · ${event.user.name}`
                                                            : ''}
                                                    </div>
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </div>
                    </div>

                    <div className="card bg-base-100 shadow h-fit">
                        <div className="card-body gap-4">
                            <h2 className="card-title text-lg">Детали</h2>
                            <dl className="space-y-3">
                                <InfoRow label="Клиент">{deal.client_name}</InfoRow>
                                <InfoRow label="Телефон">
                                    {deal.client_phone && (
                                        <a
                                            href={`tel:${deal.client_phone}`}
                                            className="link link-hover"
                                        >
                                            {deal.client_phone}
                                        </a>
                                    )}
                                </InfoRow>
                                <InfoRow label="Email">{deal.client_email}</InfoRow>
                                <InfoRow label="Склад выдачи">{deal.storage}</InfoRow>
                                {deal.status === 'reserved' && deal.reserve_until && (
                                    <InfoRow label="Резерв до">
                                        {formatDate(deal.reserve_until)}
                                    </InfoRow>
                                )}
                                <InfoRow label="Ответственный">{deal.responsible}</InfoRow>
                                <InfoRow label="Источник">{deal.source}</InfoRow>
                                <InfoRow label="Комментарий к доставке">
                                    {deal.delivery_comment && (
                                        <span className="whitespace-pre-line">
                                            {deal.delivery_comment}
                                        </span>
                                    )}
                                </InfoRow>
                                <InfoRow label="Комментарий к сделке">
                                    {deal.comment && (
                                        <span className="whitespace-pre-line">{deal.comment}</span>
                                    )}
                                </InfoRow>
                                {deal.issued_at && (
                                    <InfoRow label="Выдана">
                                        {formatDateTime(deal.issued_at)}
                                    </InfoRow>
                                )}
                                {deal.cancelled_at && (
                                    <InfoRow label="Отменена">
                                        {formatDateTime(deal.cancelled_at)}
                                    </InfoRow>
                                )}
                            </dl>

                            <div className="rounded-box bg-base-200/60 p-4 text-sm text-base-content/70">
                                Вопросы по сделке? Позвоните{' '}
                                <a
                                    href="tel:+79513860392"
                                    className="link link-hover font-medium text-accent"
                                >
                                    +7 951 386-03-92
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

DealShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
