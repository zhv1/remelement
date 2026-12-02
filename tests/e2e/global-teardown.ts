import { rmSync } from 'node:fs';
import { databasePath } from './environment';

export default function globalTeardown() {
  for (const suffix of ['', '-wal', '-shm']) {
    rmSync(`${databasePath}${suffix}`, { force: true });
  }
}
