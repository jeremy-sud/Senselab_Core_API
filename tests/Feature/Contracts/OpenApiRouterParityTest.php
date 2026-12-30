<?php

declare(strict_types=1);

namespace Tests\Feature\Contracts;

use App\Http\Middleware\SunsetMonitorMiddleware;
use App\Support\AppVersion;
use Dotenv\Repository\Adapter\PutenvAdapter;
use Dotenv\Repository\RepositoryBuilder;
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
            ->assertSee('api-docs.json', false)
            ->assertDontSee('supportedSubmitMethods: []', false);

        $this->get('/docs?api-docs.json')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('openapi', '3.0.0')
            ->assertJsonPath('info.version', AppVersion::CURRENT)
            ->assertJsonPath('servers.0.url', 'https://api.scisenselab.com');

        $this->get('/docs/asset/swagger-ui.css')->assertOk();
        $this->get('/docs/asset/swagger-ui-bundle.js')->assertOk();
        $this->get('/docs/asset/swagger-ui-standalone-preset.js')->assertOk();
    }

    #[Test]
    public function swagger_ui_enforces_read_only_mode_in_production_and_respects_l5_swagger_public_flag(): void
    {
        // 1. En producción, Swagger UI debe deshabilitar "Try it out" vía supportedSubmitMethods: []
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';
        try {
            $this->get('/api/documentation')
                ->assertOk()
                ->assertSee('supportedSubmitMethods: []', false);
        } finally {
            $this->app['env'] = $originalEnv;
        }

        // 2. El flag explícito L5_SWAGGER_PUBLIC controla el middleware independientemente de APP_ENV
        $repository = RepositoryBuilder::createWithDefaultAdapters()
            ->addAdapter(PutenvAdapter::class)
            ->make();
        $originalAppEnv = $repository->get('APP_ENV');
        $originalSwaggerPublic = $repository->get('L5_SWAGGER_PUBLIC');

        try {
            // Producción + L5_SWAGGER_PUBLIC=true => público sin auth:sanctum
            $repository->set('APP_ENV', 'production');
            $repository->set('L5_SWAGGER_PUBLIC', 'true');
            /** @var array<string, mixed> $cfgProdPublic */
            $cfgProdPublic = require base_path('config/l5-swagger.php');
            $this->assertTrue($cfgProdPublic['defaults']['routes']['public']);
            $this->assertSame([], $cfgProdPublic['defaults']['routes']['middleware']['api']);
            $this->assertSame([], $cfgProdPublic['defaults']['routes']['middleware']['docs']);

            // Local + L5_SWAGGER_PUBLIC=false => protegido con auth:sanctum
            $repository->set('APP_ENV', 'local');
            $repository->set('L5_SWAGGER_PUBLIC', 'false');
            /** @var array<string, mixed> $cfgLocalPrivate */
            $cfgLocalPrivate = require base_path('config/l5-swagger.php');
            $this->assertFalse($cfgLocalPrivate['defaults']['routes']['public']);
            $this->assertSame(['auth:sanctum'], $cfgLocalPrivate['defaults']['routes']['middleware']['api']);
            $this->assertSame(['auth:sanctum'], $cfgLocalPrivate['defaults']['routes']['middleware']['docs']);

            // Producción sin L5_SWAGGER_PUBLIC => fail-closed (auth:sanctum)
            $repository->set('APP_ENV', 'production');
            $repository->clear('L5_SWAGGER_PUBLIC');
            /** @var array<string, mixed> $cfgProdDefault */
            $cfgProdDefault = require base_path('config/l5-swagger.php');
            $this->assertFalse($cfgProdDefault['defaults']['routes']['public']);
            $this->assertSame(['auth:sanctum'], $cfgProdDefault['defaults']['routes']['middleware']['api']);
        } finally {
            if (is_string($originalAppEnv)) {
                $repository->set('APP_ENV', $originalAppEnv);
            } else {
                $repository->clear('APP_ENV');
            }

            if (is_string($originalSwaggerPublic)) {
                $repository->set('L5_SWAGGER_PUBLIC', $originalSwaggerPublic);
            } else {
                $repository->clear('L5_SWAGGER_PUBLIC');
            }
        }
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
