<?php

declare(strict_types=1);

namespace Tests\Feature\Contracts;

use App\Http\Middleware\SunsetMonitorMiddleware;
use App\Support\AppVersion;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

/**
 * Paridad estricta entre el Router vivo de Laravel y `storage/api-docs/api-docs.json` (FASE 52 — API-02).
 *
 * Falla en CI si existen:
 * - Operaciones OpenAPI fantasma (documentadas en Swagger pero inexistentes en Route::getRoutes())
 * - Colisiones de plantillas de ruta OpenAPI §4.7.9 (ej. `/api/cabys/{codigo}` vs `/api/cabys/{id}`)
 * - Rutas vivas canónicas no-PATCH sin documentar en OpenAPI
 * - Artefacto obsoleto `public/docs/api-docs.json` congelado en v1.0.0
 */
class OpenApiRouterParityTest extends TestCase
{
    private const array SWAGGER_UI_EXEMPTIONS = [
        'GET /api/documentation',
        'GET /api/oauth2-callback',
    ];

    #[Test]
    public function openapi_spec_has_zero_ghost_ops_zero_collisions_and_zero_undocumented_canonical_routes(): void
    {
        // 1. Verificar que no exista el directorio estático public/docs ni api-docs.json obsoleto
        //    (public/docs/ provoca 301 /docs/ -> 403 Forbidden en Nginx sombreando L5-Swagger)
        $this->assertFileDoesNotExist(
            public_path('docs/api-docs.json'),
            'public/docs/api-docs.json (v1.0.0) no debe existir porque sombrea /docs de L5-Swagger.'
        );
        $this->assertDirectoryDoesNotExist(
            public_path('docs'),
            'public/docs no debe existir en disco porque Nginx intercepta /docs con 301 /docs/ -> 403 Forbidden.'
        );

        $specPath = storage_path('api-docs/api-docs.json');
        $this->assertFileExists($specPath);

        /** @var array<string, mixed> $spec */
        $spec = json_decode((string) file_get_contents($specPath), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(AppVersion::CURRENT, $spec['info']['version'] ?? null);

        // 2. Construir mapa de operaciones vivas del Router
        $liveOps = [];
        $liveActions = [];
        foreach (Route::getRoutes() as $route) {
            $uri = '/' . ltrim($route->uri(), '/');
            if (! str_starts_with($uri, '/api')) {
                continue;
            }

            $methods = array_diff($route->methods(), ['HEAD', 'OPTIONS']);
            $norm = $this->normalizePath($uri);
            foreach ($methods as $method) {
                $key = "{$method} {$norm}";
                $liveOps[$key] = ['method' => $method, 'uri' => $uri, 'action' => $route->getActionName()];
                $liveActions[$route->getActionName()][] = $key;
            }
        }

        // 3. Construir mapa de operaciones OpenAPI y detectar colisiones §4.7.9
        $specOps = [];
        $normPaths = [];
        /** @var array<string, array<string, mixed>> $paths */
        $paths = is_array($spec['paths'] ?? null) ? $spec['paths'] : [];

        foreach ($paths as $path => $ops) {
            $norm = $this->normalizePath($path);
            $normPaths[$norm][] = $path;

            foreach ($ops as $method => $meta) {
                $upper = strtoupper($method);
                if (! in_array($upper, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    continue;
                }

                $specOps["{$upper} {$norm}"] = ['method' => $upper, 'path' => $path, 'meta' => $meta];
            }
        }

        // Aserción A: 0 colisiones de plantillas OpenAPI §4.7.9
        $collisions = [];
        foreach ($normPaths as $norm => $rawPaths) {
            if (count($rawPaths) > 1) {
                $collisions[$norm] = $rawPaths;
            }
        }
        $this->assertSame([], $collisions, 'Se detectaron colisiones de plantillas OpenAPI §4.7.9.');

        // Aserción B: 0 operaciones fantasma (specOps que no existen en Route::getRoutes())
        $ghosts = array_keys(array_diff_key($specOps, $liveOps));
        $this->assertSame([], $ghosts, 'Se detectaron operaciones OpenAPI fantasma sin ruta viva.');

        // Aserción C: 0 rutas vivas canónicas no-PATCH sin documentar
        // (solo se excluyen las 2 rutas UI de L5-Swagger y alias deprecados RFC 8594 cuyo destino canónico SÍ está documentado)
        $deprecatedPatterns = $this->deprecatedAliasPatterns();
        $undocumented = [];

        foreach ($liveOps as $key => $info) {
            if ($info['method'] === 'PATCH') {
                continue;
            }

            if (in_array($key, self::SWAGGER_UI_EXEMPTIONS, true)) {
                continue;
            }

            if (isset($specOps[$key])) {
                continue;
            }

            if ($this->isDeprecatedAliasWithDocumentedCanonical($info['uri'], $info['action'], $liveActions, $specOps, $deprecatedPatterns)) {
                continue;
            }

            $undocumented[] = "{$info['method']} {$info['uri']} ({$info['action']})";
        }

        $this->assertSame([], $undocumented, 'Se detectaron rutas vivas canónicas no-PATCH sin documentar en OpenAPI.');

        // Aserción D: GET /api/v5/api-keys/verify declara esquema de seguridad apiKey
        $verifyMeta = $spec['paths']['/api/v5/api-keys/verify']['get'] ?? null;
        $this->assertIsArray($verifyMeta);
        $this->assertSame([['apiKey' => []]], $verifyMeta['security'] ?? null);
    }

    #[Test]
    public function swagger_ui_docs_json_and_assets_respond_200_ok(): void
    {
        $this->get('/api/documentation')
            ->assertOk()
            ->assertSee('SwaggerUIBundle', false)
            ->assertSee('api-docs.json', false);

        $this->get('/docs?api-docs.json')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('openapi', '3.0.0')
            ->assertJsonPath('info.version', AppVersion::CURRENT);

        $this->get('/docs/asset/swagger-ui.css')->assertOk();
        $this->get('/docs/asset/swagger-ui-bundle.js')->assertOk();
        $this->get('/docs/asset/swagger-ui-standalone-preset.js')->assertOk();
    }

    private function normalizePath(string $path): string
    {
        $trimmed = rtrim($path, '/') ?: '/';

        return (string) preg_replace('/\{[^}]+\}/', '{param}', $trimmed);
    }

    /**
     * @return list<string>
     */
    private function deprecatedAliasPatterns(): array
    {
        $rc = new ReflectionClass(SunsetMonitorMiddleware::class);
        /** @var array<string, string> $aliases */
        $aliases = $rc->getConstant('DEPRECATED_ALIASES');

        return array_keys($aliases);
    }

    /**
     * @param array<string, list<string>> $liveActions
     * @param array<string, mixed> $specOps
     * @param list<string> $deprecatedPatterns
     */
    private function isDeprecatedAliasWithDocumentedCanonical(
        string $uri,
        string $action,
        array $liveActions,
        array $specOps,
        array $deprecatedPatterns,
    ): bool {
        $trimmed = ltrim($uri, '/');
        $matchedAlias = false;

        foreach ($deprecatedPatterns as $pattern) {
            $regex = '#^' . str_replace(['\*', '/'], ['[^/]+', '/'], preg_quote($pattern, '#')) . '$#';
            if (str_ends_with($pattern, '/*')) {
                $prefix = substr($pattern, 0, -1);
                if (str_starts_with($trimmed, $prefix)) {
                    $matchedAlias = true;
                    break;
                }
            } elseif (preg_match($regex, $trimmed) === 1) {
                $matchedAlias = true;
                break;
            }
        }

        if (! $matchedAlias) {
            return false;
        }

        // Confirmar que la misma acción de controlador SÍ está documentada en su URI canónica
        foreach ($liveActions[$action] ?? [] as $siblingKey) {
            if (isset($specOps[$siblingKey])) {
                return true;
            }
        }

        return false;
    }
}
