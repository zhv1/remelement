import type { ReactNode } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/AppLayout';
import DealStatusBadge from '@/components/DealStatusBadge';
import { formatMoney, formatDate } from '@/lib/format';
import type { Deal, Paginated } from '@/types/deal';

type TabKey = 'active' | 'issued' | 'cancelled' | 'all';

interface Props {
    deals: Paginated<Deal>;
    tab: TabKey;
    counts: Record<TabKey, number>;
    stats: { active_total: number; active_paid: number };
}

const TABS: { key: TabKey; label: string }[] = [
    { key: 'active', label: 'В работе' },
    { key: 'issued', label: 'Выданные' },
    { key: 'cancelled', label: 'Отменённые' },
    { key: 'all', label: 'Все сделки' },
];

const PAYMENT_CLASS: Record<string, string> = {
    paid: 'text-success',
    partial: 'text-warning',
    overpaid: 'text-error',
    unpaid: 'text-base-content/50',
};

const decodeLabel = (label: string) =>
    label
        .replace(/&laquo;/g, '«')
        .replace(/&raquo;/g, '»')
        .replace(/&hellip;/g, '…')
        .replace(/&amp;/g, '&');

export default function DealsIndex({ deals, tab, counts, stats }: Props) {
    const switchTab = (key: TabKey) => {
        router.get('/my-deals', key === 'active' ? {} : { tab: key }, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title="Мои сделки" />
            <div className="p-6 space-y-6 max-w-6xl mx-auto">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">Мои сделки</h1>
                        <p className="text-sm text-base-content/60">
                            Резервы, оплаты и выдача запчастей
                        </p>
                    </div>
                    <div className="flex gap-6 text-sm">
                        <div>
                            <div className="text-base-content/50">В работе</div>
                            <div className="font-semibold">{counts.active}</div>
                        </div>
                        <div>
                            <div className="text-base-content/50">Сумма в работе</div>
                            <div className="font-semibold">{formatMoney(stats.active_total)} ₽</div>
                        </div>
                        <div>
                            <div className="text-base-content/50">Оплачено</div>
                            <div className="font-semibold text-success">
                                {formatMoney(stats.active_paid)} ₽
                            </div>
                        </div>
                    </div>
                </div>

                <div role="tablist" className="tabs tabs-boxed w-fit">
                    {TABS.map((item) => (
                        <button
                            key={item.key}
                            type="button"
                            role="tab"
                            aria-selected={tab === item.key}
                            className={`tab ${tab === item.key ? 'tab-active' : ''}`}
                            onClick={() => switchTab(item.key)}
                        >
                            {item.label}
                            {counts[item.key] > 0 && (
                                <span className="ml-2 text-xs text-base-content/50">
                                    {counts[item.key]}
                                </span>
                            )}
                        </button>
                    ))}
                </div>

                {deals.data.length === 0 ? (
                    <div className="card bg-base-100 shadow">
                        <div className="card-body items-center text-center text-base-content/60">
                            <p>Сделок в этой категории пока нет.</p>
                            <Link href="/catalog" className="btn btn-primary btn-sm mt-2">
                                Перейти в каталог
                            </Link>
                        </div>
                    </div>
                ) : (
                    <div className="card bg-base-100 shadow overflow-hidden">
                        <div className="overflow-x-auto">
                            <table className="table">
                                <thead>
                                    <tr>
                                        <th>Сделка</th>
                                        <th className="hidden md:table-cell">Склад выдачи</th>
                                        <th>Сумма</th>
                                        <th>Статус</th>
                                        <th className="hidden lg:table-cell">Комментарий</th>
                                        <th />
                                    </tr>
                                </thead>
                                <tbody>
                                    {deals.data.map((deal) => (
                                        <tr
                                            key={deal.id}
                                            className="hover cursor-pointer"
                                            onClick={() => router.visit(`/my-deals/${deal.id}`)}
                                        >
                                            <td>
                                                <Link
                                                    href={`/my-deals/${deal.id}`}
                                                    onClick={(e) => e.stopPropagation()}
                                                    className="link link-hover font-semibold"
                                                >
                                                    {deal.number}
                                                </Link>
                                                <div className="text-xs text-base-content/50">
                                                    {formatDate(deal.created_at)}
                                                </div>
                                            </td>
                                            <td className="hidden md:table-cell">{deal.storage}</td>
                                            <td>
                                                <div className="font-semibold">
                                                    {formatMoney(deal.total)} ₽
                                                </div>
                                                <div
                                                    className={`text-xs ${PAYMENT_CLASS[deal.payment_state] ?? ''}`}
                                                >
                                                    {deal.payment_state_label}
                                                </div>
                                            </td>
                                            <td>
                                                <DealStatusBadge deal={deal} />
                                            </td>
                                            <td className="hidden lg:table-cell max-w-[16rem]">
                                                <span className="line-clamp-2 text-sm text-base-content/70">
                                                    {deal.comment || '—'}
                                                </span>
                                            </td>
                                            <td className="text-right text-base-content/40">›</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-base-200 px-4 py-3 text-sm text-base-content/60">
                            <span>Всего: {deals.total}</span>
                            {deals.last_page > 1 && (
                                <div className="join">
                                    {deals.links.map((link, i) => (
                                        <Link
                                            key={i}
                                            href={link.url ?? '#'}
                                            preserveScroll
                                            className={`join-item btn btn-sm ${link.active ? 'btn-active' : ''} ${!link.url ? 'btn-disabled' : ''}`}
                                        >
                                            {decodeLabel(link.label)}
                                        </Link>
                                    ))}
                                </div>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

DealsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
