<?php

declare(strict_types=1);

namespace App\Services\Http;

use App\Models\ApiIdempotencyKey;
use App\Models\Empresa;
use App\Models\Usuario;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Servicio de idempotencia HTTP multi-inquilino (`Idempotency-Key` — FASE 68.1).
 *
 * Garantiza replays deterministas durante 24h por `(empresa_id, idempotency_key, method, route_hash)`,
 * lock distribuido en caché/Redis para peticiones concurrentes y detección `409 Conflict`
 * cuando una llave se reutiliza con distinto payload (`request_hash`).
 */
class IdempotencyService
{
    private const KEY_PATTERN = '/^[A-Za-z0-9._:-]{1,128}$/';

    /** @var list<string> */
    private const PRESERVED_HEADERS = ['Content-Type', 'X-API-Version'];

    public function isValidKey(string $key): bool
    {
        return preg_match(self::KEY_PATTERN, $key) === 1;
    }

    public function resolveTenantId(Request $request): ?int
    {
        $user = $request->user();
        if ($user instanceof Usuario && (int) $user->empresa_id > 0) {
            return (int) $user->empresa_id;
        }

        $attrTenant = $request->attributes->get('tenant_empresa_id');
        if (is_numeric($attrTenant) && (int) $attrTenant > 0) {
            return (int) $attrTenant;
        }

        $current = Empresa::current();
        if ($current instanceof Empresa && (int) $current->getKey() > 0) {
            return (int) $current->getKey();
        }

        return null;
    }

    public function computeRouteHash(Request $request): string
    {
        $method = strtoupper($request->method());
        $path = '/' . ltrim($request->path(), '/');

        return hash('sha256', "{$method}|{$path}");
    }

    public function computeRequestHash(Request $request): string
    {
        $rawContent = $request->getContent();
        $payload = null;

        if ($rawContent !== '') {
            $decoded = json_decode($rawContent, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $payload = $this->canonicalizeArray($decoded);
            }
        }

        if ($payload === null) {
            $payload = $this->canonicalizeArray($request->all());
        }

        $serialized = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return hash('sha256', is_string($serialized) ? $serialized : $rawContent);
    }

    /**
     * Ejecuta la petición bajo lock distribuido aplicando semántica estricta de `Idempotency-Key`.
     *
     * @param  \Closure(Request): Response  $next
     */
    public function execute(Request $request, string $key, int $empresaId, \Closure $next): Response
    {
        $method = strtoupper($request->method());
        $routeHash = $this->computeRouteHash($request);
        $requestHash = $this->computeRequestHash($request);
        $lockKey = sprintf('idempotency:%d:%s:%s', $empresaId, $routeHash, hash('sha256', $key));
        $lockSeconds = max(5, (int) config('idempotency.lock_seconds', 30));

        $lock = Cache::lock($lockKey, $lockSeconds);

        try {
            if (! $lock->get()) {
                return response()->json([
                    'success' => false,
                    'code' => 409,
                    'error_code' => 'IDEMPOTENCY_IN_PROGRESS',
                    'message' => 'Ya existe una operación en curso con esta llave Idempotency-Key. Reintente en unos segundos.',
                ], 409, [
                    'Retry-After' => '2',
                    'Idempotency-Key' => $key,
                ]);
            }
        } catch (LockTimeoutException) {
            return response()->json([
                'success' => false,
                'code' => 409,
                'error_code' => 'IDEMPOTENCY_IN_PROGRESS',
                'message' => 'Ya existe una operación en curso con esta llave Idempotency-Key.',
            ], 409, [
                'Retry-After' => '2',
                'Idempotency-Key' => $key,
            ]);
        }

        try {
            /** @var ApiIdempotencyKey|null $existing */
            $existing = ApiIdempotencyKey::withoutGlobalScopes()
                ->where('empresa_id', $empresaId)
                ->where('idempotency_key', $key)
                ->where('method', $method)
                ->where('route_hash', $routeHash)
                ->first();

            if ($existing instanceof ApiIdempotencyKey) {
                if ($existing->isExpired()) {
                    $existing->delete();
                } else {
                    if (! hash_equals((string) $existing->request_hash, $requestHash)) {
                        return response()->json([
                            'success' => false,
                            'code' => 409,
                            'error_code' => 'IDEMPOTENCY_PAYLOAD_MISMATCH',
                            'message' => 'La llave Idempotency-Key ya fue utilizada con un payload diferente.',
                        ], 409, [
                            'Idempotency-Key' => $key,
                        ]);
                    }

                    return $this->buildReplayedResponse($existing, $key);
                }
            }

            $response = $next($request);

            $this->storeIfEligible($response, $empresaId, $key, $method, $routeHash, $requestHash);
            $response->headers->set('Idempotency-Key', $key);
            $response->headers->set('Idempotency-Replayed', 'false');

            return $response;
        } finally {
            try {
                $lock->release();
            } catch (\Throwable $e) {
                Log::debug('IdempotencyService: No se pudo liberar lock distribuido', [
                    'lock_key' => $lockKey,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Purga llaves expiradas de la tabla `api_idempotency_keys`.
     */
    public function pruneExpired(): int
    {
        return (int) ApiIdempotencyKey::withoutGlobalScopes()
            ->where('expires_at', '<=', now())
            ->delete();
    }

    private function buildReplayedResponse(ApiIdempotencyKey $record, string $key): Response
    {
        /** @var array<string, string> $storedHeaders */
        $storedHeaders = is_array($record->response_headers) ? $record->response_headers : [];
        $headers = array_merge(
            ['Content-Type' => 'application/json'],
            $storedHeaders,
            [
                'Idempotency-Key' => $key,
                'Idempotency-Replayed' => 'true',
            ]
        );

        return response((string) $record->response_body, (int) $record->status_code, $headers);
    }

    private function storeIfEligible(
        Response $response,
        int $empresaId,
        string $key,
        string $method,
        string $routeHash,
        string $requestHash
    ): void {
        $status = $response->getStatusCode();
        if ($status >= 500 || $response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            return;
        }

        $body = (string) $response->getContent();
        $maxBytes = max(1024, (int) config('idempotency.max_body_bytes', 262144));
        if (strlen($body) > $maxBytes) {
            return;
        }

        $headersToPersist = [];
        foreach (self::PRESERVED_HEADERS as $headerName) {
            $val = $response->headers->get($headerName);
            if (is_string($val) && $val !== '') {
                $headersToPersist[$headerName] = $val;
            }
        }

        $ttlHours = max(1, (int) config('idempotency.ttl_hours', 24));

        ApiIdempotencyKey::withoutGlobalScopes()->updateOrCreate(
            [
                'empresa_id' => $empresaId,
                'idempotency_key' => $key,
                'method' => $method,
                'route_hash' => $routeHash,
            ],
            [
                'request_hash' => $requestHash,
                'status_code' => $status,
                'response_headers' => $headersToPersist,
                'response_body' => $body,
                'expires_at' => now()->addHours($ttlHours),
            ]
        );
    }

    /**
     * @param  array<mixed, mixed>  $data
     * @return array<mixed, mixed>
     */
    private function canonicalizeArray(array $data): array
    {
        if (array_is_list($data)) {
            return array_map(
                fn (mixed $item): mixed => is_array($item) ? $this->canonicalizeArray($item) : $item,
                $data
            );
        }

        ksort($data);
        foreach ($data as $k => $value) {
            if (is_array($value)) {
                $data[$k] = $this->canonicalizeArray($value);
            }
        }

        return $data;
    }
}
