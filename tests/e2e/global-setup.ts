import { execFileSync } from 'node:child_process';
import { rmSync, writeFileSync } from 'node:fs';
import { databasePath, e2eEnvironment, phpBinary } from './environment';

export default function globalSetup() {
  for (const suffix of ['', '-wal', '-shm']) {
    rmSync(`${databasePath}${suffix}`, { force: true });
  }
  writeFileSync(databasePath, '');

  const options = {
    cwd: process.cwd(),
    env: e2eEnvironment,
    stdio: 'inherit' as const,
  };

  execFileSync(phpBinary, ['artisan', 'migrate', '--force', '--no-interaction'], options);
  execFileSync(phpBinary, [
    'artisan',
    'tinker',
    "--execute=\\App\\Models\\Product::create(['bazon_id' => 990001, 'name' => 'E2E Тестовая арка', 'type' => 'part', 'price' => 2500, 'amount' => 5, 'reserved' => 0, 'pictures_urls' => [], 'partname_name' => 'Арка']);",
  ], options);
  execFileSync(phpBinary, [
    'artisan',
    'tinker',
    "--execute=\\App\\Models\\Product::create(['bazon_id' => 990002, 'name' => 'E2E Щётка стеклоочистителя', 'type' => 'part', 'price' => 1500, 'amount' => 5, 'reserved' => 0, 'pictures_urls' => [], 'partname_name' => 'Щётка стеклоочистителя']);",
  ], options);
}
