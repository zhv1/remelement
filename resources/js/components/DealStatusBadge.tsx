import { formatDateShort } from '@/lib/format';
import type { Deal } from '@/types/deal';

const STATUS_CLASS: Record<string, string> = {
    new: 'badge-info',
    reserved: 'badge-warning',
    paid: 'badge-success',
    ready: 'badge-success',
    issued: 'badge-neutral',
    cancelled: 'badge-error',
};

export default function DealStatusBadge({ deal }: { deal: Deal }) {
    const label = deal.is_overdue ? 'Срок истёк' : deal.status_label;
    const className = deal.is_overdue
        ? 'badge-error'
        : (STATUS_CLASS[deal.status] ?? 'badge-ghost');

    return (
        <div className="flex flex-col items-start gap-0.5">
            <span className={`badge badge-sm ${className}`}>{label}</span>
            {deal.status === 'reserved' && deal.reserve_until && (
                <span className="text-xs text-base-content/50">
                    до {formatDateShort(deal.reserve_until)}
                </span>
            )}
        </div>
    );
}
