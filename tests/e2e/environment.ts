export const phpBinary = process.env.PHP_BINARY ?? 'php';

export const e2eEnvironment = Object.fromEntries(
  Object.entries({
    ...process.env,
    APP_ENV: 'testing',
    APP_DEBUG: 'false',
    APP_KEY: 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
    APP_URL: 'http://127.0.0.1:8001',
    DB_CONNECTION: 'mysql',
    DB_HOST: '127.0.0.1',
    DB_PORT: '3306',
    DB_DATABASE: 'remelement_test',
    CACHE_STORE: 'array',
    SESSION_DRIVER: 'cookie',
    QUEUE_CONNECTION: 'sync',
    MAIL_MAILER: 'array',
    INERTIA_SSR_ENABLED: 'false',
    BCRYPT_ROUNDS: '4',
    PHP_CLI_SERVER_WORKERS: '1',
  }).filter((entry): entry is [string, string] => typeof entry[1] === 'string'),
);
