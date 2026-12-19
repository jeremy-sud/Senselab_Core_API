<?php

declare(strict_types=1);

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTenantDomainRequest;
use App\Models\Usuario;
use App\Services\TenantDomainService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Controlador de dominios personalizados por inquilino e integración On-Demand TLS con Caddy.
 */
class TenantDomainController extends Controller
{
    public function __construct(
        private readonly TenantDomainService $domainService
    ) {
    }

    #[OA\Get(
        path: '/api/v5/tenant/domains',
        operationId: 'portalListTenantDomains',
        summary: 'Listar dominios personalizados registrados del inquilino',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        responses: [
            new OA\Response(response: 200, description: 'Dominios registrados del inquilino'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        return response()->json($this->domainService->listarPorEmpresa((int) $user->empresa_id));
    }

    #[OA\Post(
        path: '/api/v5/tenant/domains',
        operationId: 'portalStoreTenantDomain',
        summary: 'Registrar un dominio personalizado para el inquilino',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['domain'],
                properties: [
                    new OA\Property(property: 'domain', type: 'string', example: 'erp.miempresa.com'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Dominio registrado en estado pendiente'),
            new OA\Response(response: 403, description: 'Sin permiso editar-configuracion'),
            new OA\Response(response: 422, description: 'Dominio inválido'),
        ]
    )]
    public function store(StoreTenantDomainRequest $request): JsonResponse
    {
        $validated = $request->validated();

        /** @var Usuario $user */
        $user = $request->user();

        $record = $this->domainService->registrar((int) $user->empresa_id, (string) $validated['domain']);

        return response()->json($record, 201);
    }

    #[OA\Delete(
        path: '/api/v5/tenant/domains/{id}',
        operationId: 'portalDeleteTenantDomain',
        summary: 'Eliminar un dominio personalizado del inquilino',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Dominio eliminado'),
            new OA\Response(response: 404, description: 'Dominio no encontrado'),
        ]
    )]
    public function destroy(Request $request, string $id): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        if (! $this->domainService->eliminar((int) $user->empresa_id, (int) $id)) {
            return response()->json(['success' => false, 'message' => 'Dominio no encontrado.'], 404);
        }

        return response()->json(['success' => true, 'message' => 'Dominio eliminado correctamente.']);
    }

    #[OA\Post(
        path: '/api/v5/tenant/domains/{domain}/verify',
        operationId: 'portalVerifyTenantDomain',
        summary: 'Verificar registro DNS CNAME de un dominio personalizado',
        security: [['sanctum' => []]],
        tags: ['Portal B2B'],
        parameters: [
            new OA\Parameter(name: 'domain', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'erp.miempresa.com')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Resultado de verificación DNS'),
            new OA\Response(response: 403, description: 'Sin permiso editar-configuracion'),
        ]
    )]
    public function verify(Request $request, string $domain): JsonResponse
    {
        /** @var Usuario $user */
        $user = $request->user();

        return response()->json($this->domainService->verificar((int) $user->empresa_id, $domain));
    }

    #[OA\Get(
        path: '/api/internal/caddy/ask',
        operationId: 'caddyOnDemandTlsAsk',
        summary: 'Hook interno de validación On-Demand TLS para Caddy',
        description: 'Retorna HTTP 200 si el dominio pertenece a un tenant verificado o subdominio activo del ecosistema, o HTTP 403 en caso contrario. Accesible únicamente desde la red interna de Caddy o con token CADDY_ASK_TOKEN.',
        tags: ['Sistema'],
        parameters: [
            new OA\Parameter(name: 'domain', in: 'query', required: true, schema: new OA\Schema(type: 'string', example: 'erp.miempresa.com')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Dominio autorizado para emisión de certificado TLS'),
            new OA\Response(response: 403, description: 'Dominio no autorizado, token inválido u origen no confiable'),
            new OA\Response(response: 503, description: 'CADDY_ASK_TOKEN no configurado (fail-closed)'),
        ]
    )]
    public function caddyAsk(Request $request): Response
    {
        $configuredToken = config('trustedproxy.caddy_ask_token');
        if (! is_string($configuredToken) || trim($configuredToken) === '') {
            return response('On-Demand TLS ask token is not configured', 503);
        }

        if (! $this->isAuthorizedCaddyRequest($request, trim($configuredToken))) {
            return response('Forbidden', 403);
        }

        $domain = trim((string) $request->query('domain', ''));
        if ($domain === '' || ! $this->domainService->isAllowedForOnDemandTls($domain)) {
            return response('Domain not allowed', 403);
        }

        return response('OK', 200);
    }

    private function isAuthorizedCaddyRequest(Request $request, string $configuredToken): bool
    {
        // Bloquear tráfico proveniente de proxies externos/Cloudflare
        if ($request->headers->has('CF-Connecting-IP') || $request->headers->has('CF-Ray')) {
            return false;
        }

        // 1. Verificar peer TCP inmediato (ORIG_REMOTE_ADDR preservado por TrustCloudflareProxy)
        $allowedIps = config('trustedproxy.caddy_allowed_ips', ['127.0.0.1', '::1', '172.16.0.0/12', '10.0.0.0/8', '192.168.0.0/16']);
        $originalPeerIp = (string) $request->server->get('ORIG_REMOTE_ADDR', (string) $request->server->get('REMOTE_ADDR', ''));

        if (! is_array($allowedIps) || $originalPeerIp === '' || filter_var($originalPeerIp, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        /** @var list<string> $ipList */
        $ipList = array_values(array_filter($allowedIps, static fn (mixed $ip): bool => is_string($ip) && $ip !== ''));
        if ($ipList === [] || ! IpUtils::checkIp($originalPeerIp, $ipList)) {
            return false;
        }

        // 2. Exigir token criptográfico CADDY_ASK_TOKEN obligatorio (cabecera, Bearer o query token de Caddy)
        $provided = (string) ($request->header('X-Caddy-Ask-Token') ?? $request->bearerToken() ?? $request->query('token', ''));

        return $provided !== '' && hash_equals($configuredToken, $provided);
    }
}
