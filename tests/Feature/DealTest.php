<?php

use App\Filament\Resources\Deals\Pages\CreateDeal;
use App\Filament\Resources\Deals\Pages\EditDeal;
use App\Models\Deal;
use App\Models\Product;
use App\Models\User;
use App\Services\DealService;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function createDealProduct(array $attrs = []): Product
{
    static $bazonId = 7000;

    return Product::create(array_merge([
        'bazon_id' => $bazonId++,
        'name' => 'Тестовая деталь',
        'type' => 'part',
        'price' => 1000,
        'amount' => 10,
        'reserved' => 0,
    ], $attrs));
}

/**
 * @param  array<int, array{product_id: int, quantity?: int, price?: float}>  $items
 */
function createTestDeal(array $overrides = [], array $items = [], ?CarbonInterface $reserveUntil = null): Deal
{
    if ($items === []) {
        $items = $overrides['items'] ?? [];
    }

    unset($overrides['items']);

    return app(DealService::class)->create(array_merge([
        'client_name' => 'Иван Иванов',
        'client_phone' => '+7 (999) 000-00-00',
        'storage' => 'Софийская',
        'source' => 'Сайт',
        'responsible' => 'Менеджер',
    ], $overrides), $items, $reserveUntil);
}

function dealPayload(Product $product, int $quantity = 1, array $overrides = []): array
{
    return array_merge([
        'client_name' => 'Иван Иванов',
        'client_phone' => '+7 (999) 000-00-00',
        'storage' => 'Софийская',
        'items' => [
            ['product_id' => $product->id, 'quantity' => $quantity],
        ],
    ], $overrides);
}

test('deal is created with number, items and totals', function () {
    $product = createDealProduct(['price' => 1500, 'amount' => 10]);

    $deal = createTestDeal(dealPayload($product, 2));

    expect($deal->number)->toBe(Deal::generateNumber($deal->id))
        ->and((float) $deal->total)->toBe(3000.0)
        ->and((float) $deal->items->first()->subtotal)->toBe(3000.0)
        ->and($deal->status)->toBe(Deal::STATUS_NEW)
        ->and($deal->events()->where('type', 'created')->exists())->toBeTrue()
        // черновик не удерживает склад
        ->and((float) $product->refresh()->reserved)->toBe(0.0);
});

test('reserving a deal holds stock and sets a deadline', function () {
    $product = createDealProduct(['amount' => 10]);

    $deal = createTestDeal(dealPayload($product, 2));
    $deal = app(DealService::class)->reserve($deal);

    expect($deal->status)->toBe(Deal::STATUS_RESERVED)
        ->and($deal->reserve_until)->not->toBeNull()
        ->and((float) $product->refresh()->reserved)->toBe(2.0)
        ->and((float) $product->amount)->toBe(10.0);
});

test('reserve fails when stock is not enough and keeps the deal unchanged', function () {
    $product = createDealProduct(['amount' => 1]);

    $deal = createTestDeal(dealPayload($product, 5));

    expect(fn () => app(DealService::class)->reserve($deal))
        ->toThrow(ValidationException::class);

    expect($deal->refresh()->status)->toBe(Deal::STATUS_NEW)
        ->and((float) $product->refresh()->reserved)->toBe(0.0);
});

test('items added to a reserved deal are reserved immediately, removed items release stock', function () {
    $product = createDealProduct(['amount' => 10]);

    $deal = createTestDeal(dealPayload($product, 1));
    $service = app(DealService::class);
    $deal = $service->reserve($deal);

    $item = $service->addItem($deal, ['product_id' => $product->id, 'quantity' => 2]);
    expect((float) $product->refresh()->reserved)->toBe(3.0);

    $service->removeItem($item);
    expect((float) $product->refresh()->reserved)->toBe(1.0)
        ->and((float) $deal->refresh()->total)->toBe(1000.0);
});

test('payments recalculate totals and move the deal to paid', function () {
    $product = createDealProduct(['price' => 1000]);

    $deal = createTestDeal(dealPayload($product, 2));
    $service = app(DealService::class);
    $deal = $service->reserve($deal);

    $service->addPayment($deal, ['amount' => 1000, 'method' => 'cash']);
    expect((float) $deal->refresh()->paid_total)->toBe(1000.0)
        ->and($deal->payment_state)->toBe(Deal::PAYMENT_PARTIAL)
        ->and($deal->status)->toBe(Deal::STATUS_RESERVED);

    $service->addPayment($deal, ['amount' => 1200, 'method' => 'card']);
    expect((float) $deal->refresh()->paid_total)->toBe(2200.0)
        ->and($deal->payment_state)->toBe(Deal::PAYMENT_OVERPAID)
        ->and($deal->status)->toBe(Deal::STATUS_PAID);
});

test('refunding a payment returns the deal to reserve status', function () {
    $product = createDealProduct(['price' => 1000]);

    $deal = createTestDeal(dealPayload($product, 1));
    $service = app(DealService::class);
    $deal = $service->reserve($deal);

    $payment = $service->addPayment($deal, ['amount' => 1000]);
    expect($deal->refresh()->status)->toBe(Deal::STATUS_PAID);

    $service->removePayment($payment);

    expect((float) $deal->refresh()->paid_total)->toBe(0.0)
        ->and($deal->status)->toBe(Deal::STATUS_RESERVED);
});

test('ready status requires full payment', function () {
    $product = createDealProduct(['price' => 1000]);

    $deal = createTestDeal(dealPayload($product, 1));
    $service = app(DealService::class);
    $deal = $service->reserve($deal);

    expect(fn () => $service->changeStatus($deal, Deal::STATUS_READY))
        ->toThrow(ValidationException::class);

    $service->addPayment($deal, ['amount' => 1000]);

    expect($service->changeStatus($deal->refresh(), Deal::STATUS_READY)->status)
        ->toBe(Deal::STATUS_READY);
});

test('issuing a deal writes off stock and locks terminal state', function () {
    $product = createDealProduct(['price' => 1000, 'amount' => 10]);

    $deal = createTestDeal(dealPayload($product, 2));
    $service = app(DealService::class);
    $deal = $service->reserve($deal);
    $deal = $service->issue($deal);

    expect($deal->status)->toBe(Deal::STATUS_ISSUED)
        ->and($deal->issued_at)->not->toBeNull()
        ->and((float) $product->refresh()->amount)->toBe(8.0)
        ->and((float) $product->reserved)->toBe(0.0);

    expect(fn () => $service->changeStatus($deal, Deal::STATUS_NEW))
        ->toThrow(ValidationException::class);
});

test('cancelling a deal releases its stock reserve', function () {
    $product = createDealProduct(['amount' => 10]);

    $deal = createTestDeal(dealPayload($product, 3));
    $service = app(DealService::class);
    $deal = $service->reserve($deal);

    expect((float) $product->refresh()->reserved)->toBe(3.0);

    $deal = $service->cancel($deal);

    expect($deal->status)->toBe(Deal::STATUS_CANCELLED)
        ->and($deal->cancelled_at)->not->toBeNull()
        ->and((float) $product->refresh()->reserved)->toBe(0.0)
        ->and((float) $product->amount)->toBe(10.0);
});

test('overdue scope only includes expired active deals', function () {
    $product = createDealProduct(['amount' => 30]);

    $expired = createTestDeal(dealPayload($product, 1), [], now()->subDay());
    $active = createTestDeal(dealPayload($product, 1), [], now()->addDays(3));
    $draft = createTestDeal(dealPayload($product, 1));

    $ids = Deal::query()->overdue()->pluck('id')->all();

    expect($ids)->toContain($expired->id)
        ->and($ids)->not->toContain($active->id)
        ->and($ids)->not->toContain($draft->id)
        ->and($expired->refresh()->is_overdue)->toBeTrue();
});

test('client sees only own deals in the cabinet', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $product = createDealProduct(['amount' => 10]);

    $own = createTestDeal(dealPayload($product));
    $own->update(['user_id' => $user->id]);

    $foreign = createTestDeal(dealPayload($product));
    $foreign->update(['user_id' => $other->id]);

    $response = $this->actingAs($user)->get('/my-deals');

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Deals/Index')
            ->has('deals.data', 1)
            ->where('deals.data.0.id', $own->id)
            ->where('counts.all', 1)
        );

    $this->actingAs($user)->get("/my-deals/{$own->id}")->assertOk();
    $this->actingAs($user)->get("/my-deals/{$foreign->id}")->assertForbidden();
});

test('guest is redirected from deals to login', function () {
    $this->get('/my-deals')->assertRedirect('/login');
});

test('cabinet tabs filter deals by status group', function () {
    $user = User::factory()->create();
    $product = createDealProduct(['price' => 100, 'amount' => 50]);
    $service = app(DealService::class);

    $active = createTestDeal(dealPayload($product, 1), [], now()->addDays(3));
    $active->update(['user_id' => $user->id]);

    $issued = createTestDeal(dealPayload($product, 1), [], now()->addDays(3));
    $issued->update(['user_id' => $user->id]);
    $service->issue($issued->refresh());

    $this->actingAs($user)
        ->get('/my-deals?tab=issued')
        ->assertInertia(fn ($page) => $page
            ->has('deals.data', 1)
            ->where('deals.data.0.id', $issued->id)
            ->where('tab', 'issued')
        );
});

test('deal history records status changes and payments', function () {
    $product = createDealProduct(['price' => 500]);

    $deal = createTestDeal(dealPayload($product, 1));
    $service = app(DealService::class);
    $deal = $service->reserve($deal);
    $service->addPayment($deal, ['amount' => 500]);
    $deal = $service->issue($deal->refresh());

    $types = $deal->events()->pluck('type')->all();

    expect($types)->toContain('created')
        ->and($types)->toContain('status_changed')
        ->and($types)->toContain('payment')
        ->and($deal->events()->where('type', 'payment')->where('message', 'like', '%Внесена оплата%')->exists())->toBeTrue();
});

test('paying a draft keeps it in draft and does not hold stock', function () {
    $product = createDealProduct(['price' => 1000, 'amount' => 10]);

    $service = app(DealService::class);
    $deal = createTestDeal(dealPayload($product, 2));

    $service->addPayment($deal, ['amount' => 2000]);
    $deal->refresh();

    expect($deal->status)->toBe(Deal::STATUS_NEW)
        ->and($deal->payment_state)->toBe(Deal::PAYMENT_PAID)
        ->and($deal->hasStockReserved())->toBeFalse()
        ->and((float) $product->refresh()->reserved)->toBe(0.0);

    // Резерв оплаченного черновика сразу делает сделку оплаченной.
    $deal = $service->reserve($deal);

    expect($deal->status)->toBe(Deal::STATUS_PAID)
        ->and($deal->hasStockReserved())->toBeTrue()
        ->and((float) $product->refresh()->reserved)->toBe(2.0);
});

test('issuing a paid deal without a stock reserve keeps other reserves intact', function () {
    $product = createDealProduct(['price' => 1000, 'amount' => 10]);
    $service = app(DealService::class);

    // Сделка А удерживает 2 шт. на складе.
    $reservedDeal = $service->reserve(createTestDeal(dealPayload($product, 2)));

    // Сделка Б оплачена, но резерв не создавался.
    $paidDeal = createTestDeal(dealPayload($product, 1));
    $service->addPayment($paidDeal, ['amount' => 1000]);
    $paidDeal = $paidDeal->refresh();
    $paidDeal->update(['status' => Deal::STATUS_PAID]);

    expect($paidDeal->hasStockReserved())->toBeFalse();

    $service->issue($paidDeal);

    expect((float) $product->refresh()->reserved)->toBe(2.0)
        ->and((float) $product->amount)->toBe(9.0)
        ->and($reservedDeal->refresh()->status)->toBe(Deal::STATUS_RESERVED);
});

test('cancelling a paid deal without a stock reserve keeps other reserves intact', function () {
    $product = createDealProduct(['price' => 1000, 'amount' => 10]);
    $service = app(DealService::class);

    $reservedDeal = $service->reserve(createTestDeal(dealPayload($product, 3)));

    $paidDeal = createTestDeal(dealPayload($product, 1));
    $service->addPayment($paidDeal, ['amount' => 1000]);
    $paidDeal = $paidDeal->refresh();
    $paidDeal->update(['status' => Deal::STATUS_PAID]);

    $service->cancel($paidDeal);

    expect((float) $product->refresh()->reserved)->toBe(3.0)
        ->and((float) $product->amount)->toBe(10.0)
        ->and($paidDeal->refresh()->status)->toBe(Deal::STATUS_CANCELLED)
        ->and($reservedDeal->refresh()->status)->toBe(Deal::STATUS_RESERVED);
});

test('admin can open deals resource, regular user cannot', function () {
    config()->set('admin.emails', ['admin@example.com']);

    $admin = User::factory()->create(['email' => 'admin@example.com']);
    $regular = User::factory()->create(['email' => 'user@example.com']);

    $this->actingAs($admin)->get('/admin/deals')->assertOk();
    $this->actingAs($admin)->get('/admin/deals/create')->assertOk();

    $deal = createTestDeal(dealPayload(createDealProduct()));

    $this->actingAs($admin)->get("/admin/deals/{$deal->id}/edit")->assertOk();
    $this->actingAs($regular)->get('/admin/deals')->assertForbidden();
});

test('product picker adds products to the create form', function () {
    config()->set('admin.emails', ['admin@example.com']);

    $this->actingAs(User::factory()->create(['email' => 'admin@example.com']));

    $product = createDealProduct(['price' => 1200, 'amount' => 5]);

    $component = Livewire::test(CreateDeal::class)
        ->call('pickProduct', $product->id)
        ->call('pickProduct', $product->id)
        ->assertSet('productPickerPicked', [$product->id => 2])
        ->call('applyPickedProducts')
        ->assertHasNoErrors();

    $items = array_values($component->get('data.items'));

    expect($items)->toHaveCount(1)
        ->and($items[0]['product_id'])->toBe($product->id)
        ->and((int) $items[0]['quantity'])->toBe(2)
        ->and((float) $items[0]['price'])->toBe(1200.0);

    // Черновик не удерживает склад.
    expect((float) $product->refresh()->reserved)->toBe(0.0);
});

test('product picker adds an item to a reserved deal and holds stock', function () {
    config()->set('admin.emails', ['admin@example.com']);

    $this->actingAs(User::factory()->create(['email' => 'admin@example.com']));

    $product = createDealProduct(['price' => 800, 'amount' => 5]);

    $deal = app(DealService::class)->reserve(
        createTestDeal(dealPayload($product, 1)),
        now()->addDays(3),
    );

    expect((float) $product->refresh()->reserved)->toBe(1.0);

    Livewire::test(EditDeal::class, ['record' => $deal->getRouteKey()])
        ->call('pickProduct', $product->id)
        ->call('applyPickedProducts')
        ->assertHasNoErrors();

    expect($deal->refresh()->items)->toHaveCount(2)
        ->and((float) $deal->total)->toBe(1600.0)
        // Новая позиция сразу попала в резерв.
        ->and((float) $product->refresh()->reserved)->toBe(2.0);
});
