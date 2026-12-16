<?php

use Illuminate\Support\Facades\DB;

test('sqlite-to-mysql command copies catalog relations with upsert', function () {
    $path = tempnam(sys_get_temp_dir(), 'srcdb_');

    $pdo = new PDO('sqlite:'.$path);
    $pdo->exec('CREATE TABLE categories (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, sort_order INTEGER)');
    $pdo->exec("INSERT INTO categories VALUES (1, 'zapchasti', 'Запчасти', 1)");
    $pdo->exec('CREATE TABLE carsrcs (id INTEGER PRIMARY KEY, bazon_id INTEGER, mark TEXT, model TEXT)');
    $pdo->exec("INSERT INTO carsrcs VALUES (7, 700, 'Toyota', 'Corolla')");
    $pdo->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, bazon_id INTEGER, name TEXT, type TEXT DEFAULT 'part', price REAL, amount REAL, carsrc_id INTEGER, category_slug TEXT)");
    $pdo->exec("INSERT INTO products VALUES (1, 101, 'Порог левый', 'part', 2500, 3, 7, 'zapchasti')");
    $pdo->exec("INSERT INTO products VALUES (2, 102, 'Арка правая', 'part', 3100, 1, 7, 'zapchasti')");
    $pdo = null;

    $this->artisan('bazon:sqlite-to-mysql', ['path' => $path, '--force' => true])->assertSuccessful();

    expect(DB::table('categories')->count())->toBe(1)
        ->and(DB::table('carsrcs')->count())->toBe(1)
        ->and(DB::table('products')->count())->toBe(2)
        ->and(DB::table('products')->find(2)->name)->toBe('Арка правая')
        ->and(DB::table('products')->find(2)->carsrc_id)->toBe(7)
        ->and(DB::table('products')->find(2)->category_slug)->toBe('zapchasti');

    $this->artisan('bazon:sqlite-to-mysql', ['path' => $path, '--force' => true])->assertSuccessful();

    expect(DB::table('categories')->count())->toBe(1)
        ->and(DB::table('carsrcs')->count())->toBe(1)
        ->and(DB::table('products')->count())->toBe(2);

    DB::purge('sqlite_src');
    @unlink($path);
});

test('sqlite-to-mysql refuses when source is the current database file', function () {
    // Имитируем файловое совпадение независимо от основной БД тестового запуска
    $path = tempnam(sys_get_temp_dir(), 'srcdb_');
    file_put_contents($path, 'x');

    $defaultConnection = config('database.default');

    config([
        'database.default' => 'sqlite',
        'database.connections.sqlite.database' => $path,
    ]);

    try {
        $this->artisan('bazon:sqlite-to-mysql', ['path' => $path, '--force' => true])
            ->assertFailed();
    } finally {
        config(['database.default' => $defaultConnection]);
        unlink($path);
    }
});
