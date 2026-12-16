<?php

namespace App\Http\Controllers;

use App\Models\Deal;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DealController extends Controller
{
    public const TABS = ['active', 'issued', 'cancelled', 'all'];

    /**
     * Личный кабинет: сделки авторизованного пользователя.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $tab = in_array($request->query('tab'), self::TABS, true)
            ? (string) $request->query('tab')
            : 'active';

        $query = Deal::query()->where('user_id', $user->id);

        match ($tab) {
            'issued' => $query->issued(),
            'cancelled' => $query->cancelled(),
            'all' => null,
            default => $query->active(),
        };

        $deals = $query
            ->with(['items' => fn ($q) => $q->orderBy('id')])
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $counts = [
            'active' => Deal::query()->where('user_id', $user->id)->active()->count(),
            'issued' => Deal::query()->where('user_id', $user->id)->issued()->count(),
            'cancelled' => Deal::query()->where('user_id', $user->id)->cancelled()->count(),
            'all' => Deal::query()->where('user_id', $user->id)->count(),
        ];

        $stats = [
            'active_total' => (float) Deal::query()->where('user_id', $user->id)->active()->sum('total'),
            'active_paid' => (float) Deal::query()->where('user_id', $user->id)->active()->sum('paid_total'),
        ];

        return Inertia::render('Deals/Index', [
            'deals' => $deals,
            'tab' => $tab,
            'counts' => $counts,
            'stats' => $stats,
        ]);
    }

    /**
     * Карточка сделки. Доступна только владельцу.
     */
    public function show(Request $request, Deal $deal)
    {
        abort_unless($deal->user_id === $request->user()->id, 403);

        $deal->load([
            'items.product',
            'payments',
            'events.user',
        ]);

        return Inertia::render('Deals/Show', [
            'deal' => $deal,
        ]);
    }
}
