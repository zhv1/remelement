<?php

use App\Services\BazonAuthService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('services.bazon.auth_url', 'https://auth.bazon.test');
    config()->set('services.bazon.login', 'api-user');
    config()->set('services.bazon.password', 'secret');
    Carbon::setTestNow('2026-12-26 12:00:00');
});

afterEach(fn () => Carbon::setTestNow());

test('login caches access token using the ttl returned by bazon', function () {
    Http::fake([
        'https://auth.bazon.test/login/user' => Http::response([
            'success' => true,
            'AT' => 'access-token',
            'RT' => 'refresh-token',
            'access_token_ttl' => 1200,
        ]),
    ]);

    expect(app(BazonAuthService::class)->getAccessToken())->toBe('access-token')
        ->and(Cache::get('bazon_refresh_token'))->toBe('refresh-token');

    Carbon::setTestNow(now()->addSeconds(1139));
    expect(Cache::get('bazon_access_token'))->toBe('access-token');

    Carbon::setTestNow(now()->addSeconds(2));
    expect(Cache::get('bazon_access_token'))->toBeNull();

    Http::assertSent(fn ($request) => $request->url() === 'https://auth.bazon.test/login/user'
        && $request->data() === ['login' => 'api-user', 'password' => 'secret']);
    Http::assertSentCount(1);
});

test('refresh rotates both tokens and honors the new access token ttl', function () {
    Cache::put('bazon_refresh_token', 'old-refresh-token', now()->addDays(30));
    Http::fake([
        'https://auth.bazon.test/refresh/user' => Http::response([
            'success' => true,
            'AT' => 'new-access-token',
            'RT' => 'new-refresh-token',
            'access_token_ttl' => 1800,
        ]),
    ]);

    expect(app(BazonAuthService::class)->getAccessToken())->toBe('new-access-token')
        ->and(Cache::get('bazon_refresh_token'))->toBe('new-refresh-token');

    Carbon::setTestNow(now()->addSeconds(1739));
    expect(Cache::get('bazon_access_token'))->toBe('new-access-token');

    Carbon::setTestNow(now()->addSeconds(2));
    expect(Cache::get('bazon_access_token'))->toBeNull();

    Http::assertSent(fn ($request) => $request->url() === 'https://auth.bazon.test/refresh/user'
        && $request->hasHeader('Authorization', 'Bearer old-refresh-token')
        && $request->data() === ['RT' => 'old-refresh-token']);
    Http::assertSentCount(1);
});

test('revoke uses the documented logout endpoint and clears cached tokens', function () {
    Cache::put('bazon_access_token', 'access-token', now()->addMinutes(10));
    Cache::put('bazon_refresh_token', 'refresh-token', now()->addDays(30));
    Http::fake([
        'https://auth.bazon.test/revoke/user/logout' => Http::response(['success' => true]),
    ]);

    expect(app(BazonAuthService::class)->revokeTokens())->toBeTrue()
        ->and(Cache::get('bazon_access_token'))->toBeNull()
        ->and(Cache::get('bazon_refresh_token'))->toBeNull();

    Http::assertSent(fn ($request) => $request->url() === 'https://auth.bazon.test/revoke/user/logout'
        && $request->hasHeader('Authorization', 'Bearer refresh-token')
        && $request->data() === ['RT' => 'refresh-token']);
    Http::assertSentCount(1);
});
