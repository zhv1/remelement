import { execFileSync } from 'node:child_process';
import { e2eEnvironment, phpBinary } from './environment';

export default function globalTeardown() {
  execFileSync(phpBinary, ['artisan', 'db:wipe', '--force', '--no-interaction'], {
    cwd: process.cwd(),
    env: e2eEnvironment,
    stdio: 'inherit',
  });
}
