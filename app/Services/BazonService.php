<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use UnexpectedValueException;

class BazonService
{
    protected string $baseUrl;

    protected BazonAuthService $authService;

    public function __construct(BazonAuthService $authService)
    {
        $this->baseUrl = rtrim(config('services.bazon.api_url'), '/');
        $this->authService = $authService;
    }

    public function getProductsWithChars(int $offset = 0, int $limit = 500, array $filters = []): array
    {
        $params = array_merge(['order_by' => 'id', 'order' => 'asc', 'limit' => $limit, 'with' => 'chars_full'], $filters);
        foreach ($params as $key => $value) {
            if (is_bool($value)) {
                $params[$key] = $value ? 'true' : 'false';
            }
        }
        if ($offset > 0) {
            $params['offset'] = $offset;
        }

        $data = $this->get('getProducts', $params);

        if (! isset($data['products']) || ! is_array($data['products'])) {
            throw new UnexpectedValueException('Bazon getProducts: отсутствует список products');
        }

        $data['products_with_chars'] = array_map(
            fn (array $product) => $this->normalizeProduct($product),
            $data['products']
        );
        unset($data['products']);

        return $data;
    }

    public function getProduct(int $id): array
    {
        $data = $this->get('getProduct', ['id' => $id, 'with' => 'chars_full']);

        if (! isset($data['product']) || ! is_array($data['product'])) {
            throw new UnexpectedValueException("Bazon getProduct: отсутствует товар {$id}");
        }

        return $this->normalizeProduct($data['product']);
    }

    public function getCarsrcs(int $offset = 0, int $limit = 500, array $filters = []): array
    {
        $params = array_merge(['order' => 'asc', 'limit' => $limit], $filters);
        if ($offset > 0) {
            $params['offset'] = $offset;
        }

        return $this->get('getCarsrcs', $params);
    }

    public function getSaleDocuments(int $offset = 0, int $limit = 500, array $filters = []): array
    {
        $params = array_merge(['order_by' => 'id', 'order' => 'desc', 'limit' => $limit], $filters);
        if ($offset > 0) {
            $params['offset'] = $offset;
        }

        return $this->get('getSales', $params);
    }

    public function getStorages(): array
    {
        return $this->get('getStorages');
    }

    public function getSaleSources(): array
    {
        return $this->get('getSaleSources');
    }

    public function getContractors(int $offset = 0, int $limit = 500): array
    {
        $params = ['order' => 'asc', 'limit' => $limit];
        if ($offset > 0) {
            $params['offset'] = $offset;
        }

        return $this->get('getContractors', $params);
    }

    public function createSale(array $payload): array
    {
        return $this->request('POST', 'saleCreate', $payload);
    }

    protected function get(string $method, array $params = []): array
    {
        return $this->request('GET', $method, $params);
    }

    protected function request(string $httpMethod, string $method, array $params): array
    {
        $isRead = $httpMethod === 'GET';
        $maxAttempts = $isRead ? 3 : 1;
        $attempt = 1;
        $refreshed = false;

        while ($attempt <= $maxAttempts) {
            $token = $this->authService->getAccessToken();
            if (! $token) {
                throw new RuntimeException('Не удалось получить токен Bazon');
            }

            try {
                $response = $this->send($httpMethod, $method, $params, $token);
            } catch (ConnectionException $exception) {
                if (! $isRead || $attempt === $maxAttempts) {
                    throw new RuntimeException("Bazon {$method}: ошибка соединения", previous: $exception);
                }

                $this->waitBeforeRetry($attempt);
                $attempt++;

                continue;
            }

            if ($response->status() === 401 && ! $refreshed) {
                $refreshed = true;
                $this->authService->forgetTokens();

                continue;
            }

            if ($isRead && in_array($response->status(), [429, 503], true) && $attempt < $maxAttempts) {
                $this->waitBeforeRetry($attempt, $response);
                $attempt++;

                continue;
            }

            if ($response->failed()) {
                $error = $response->json('error');
                $errorCode = is_array($error) ? ($error['code'] ?? null) : $error;
                $errorMessage = is_array($error) ? ($error['message'] ?? null) : null;
                $errorDetails = is_array($error) ? ($error['details'] ?? null) : null;
                Log::error('Bazon API error', [
                    'method' => $method,
                    'status' => $response->status(),
                    'error' => $errorCode,
                ]);

                $description = array_filter([
                    $errorMessage,
                    $errorDetails ? json_encode($errorDetails, JSON_UNESCAPED_UNICODE) : null,
                ]);
                $suffix = $description ? ': '.implode('; ', $description) : '';

                throw new RuntimeException("Ошибка API Bazon {$method}: {$response->status()}{$suffix}");
            }

            $data = $response->json();
            if (! is_array($data)) {
                throw new UnexpectedValueException("Bazon {$method}: некорректный JSON-ответ");
            }

            return $data;
        }

        throw new RuntimeException("Bazon {$method}: исчерпаны попытки запроса");
    }

    protected function send(string $httpMethod, string $method, array $params, string $token): Response
    {
        $request = Http::withToken($token)->timeout(60);
        $url = "{$this->baseUrl}/{$method}";

        return $httpMethod === 'GET'
            ? $request->get($url, $params)
            : $request->post($url, $params);
    }

    protected function waitBeforeRetry(int $attempt, ?Response $response = null): void
    {
        $retryAfter = $response?->header('Retry-After');
        $milliseconds = is_numeric($retryAfter)
            ? max(0, (int) $retryAfter * 1000)
            : (250 * (2 ** ($attempt - 1))) + random_int(0, 100);

        usleep($milliseconds * 1000);
    }

    protected function normalizeProduct(array $product): array
    {
        $chars = $product['chars'] ?? [];
        $part = $chars['chars_part'] ?? [];
        $wheel = $chars['chars_wheel'] ?? [];

        unset($product['chars'], $chars['chars_part'], $chars['chars_wheel']);

        $normalized = array_merge($product, $chars, $part, $wheel);
        $normalized['carsrc_id'] = $part['carsrc'] ?? null;
        $normalized['left_right_rus'] = $part['left_right'] ?? null;
        $normalized['front_back_rus'] = $part['front_back'] ?? null;
        $normalized['tire_season_rus'] = $wheel['tire_season'] ?? null;

        $crossnumbers = $part['crossnumbers'] ?? [];
        $normalized['crossnumbers'] = is_string($crossnumbers)
            ? array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $crossnumbers) ?: [])))
            : $crossnumbers;

        return $normalized;
    }
}
