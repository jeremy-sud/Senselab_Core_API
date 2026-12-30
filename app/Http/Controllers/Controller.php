<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Support\AppVersion;
use App\Traits\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Auth;
use OpenApi\Attributes as OA;

#[OA\Info(
    version: AppVersion::CURRENT,
    title: 'Senselab Core API — Enterprise ERP System (Costa Rica & Global)',
    description: 'API REST multi-inquilino empresarial certificada GA (63 modelos BelongsToTenant fail-closed, 391 permisos RBAC, 82 Policies, FrankenPHP + Laravel Octane, Kubernetes endurecido, 0 N+1 en Resources): contabilidad NIIF con partida doble inmutable, facturación electrónica DGT Costa Rica v4.4 (XSD + XAdES-EPES + Nota de Crédito tipo 03), inventario multi-almacén, compras B2B, ventas atómicas, planilla regulatoria CR (CCSS/LISR/SICERE en bcmath), transporte TIG con bloqueo pesimista de asientos, integraciones públicas CR con Circuit Breaker (Hacienda, RECOPE, ARESEP, BCCR), compliance GDPR/CNPT (5 años) e Inteligencia Artificial con Google Gemini y redacción PII.',
    contact: new OA\Contact(
        name: 'Senselab Engineering Team',
        url: 'https://github.com/jeremy-sud/Senselab_Core_API',
        email: 'contacto@scisenselab.com'
    ),
    license: new OA\License(
        name: 'Apache License 2.0',
        url: 'https://www.apache.org/licenses/LICENSE-2.0'
    )
)]
#[OA\ExternalDocumentation(
    description: 'Glosario Completo, Guías Técnicas y Contratos TypeScript de Senselab Core API',
    url: 'https://github.com/jeremy-sud/Senselab_Core_API/blob/main/docs/GLOSARIO_COMPLETO_SENSELAB_CORE_API.md'
)]
#[OA\Server(
    url: 'https://api.scisenselab.com',
    description: 'Servidor de Producción (api.scisenselab.com)'
)]
#[OA\Server(
    url: 'http://localhost:8000',
    description: 'Servidor de Desarrollo Local'
)]
#[OA\SecurityScheme(
    securityScheme: 'sanctum',
    type: 'http',
    description: 'Laravel Sanctum Bearer Token. Obtén el token mediante POST /api/login',
    bearerFormat: 'JWT',
    scheme: 'bearer'
)]
#[OA\SecurityScheme(
    securityScheme: 'apiKey',
    type: 'apiKey',
    description: 'API Key B2B por tenant enviada en la cabecera X-API-Key',
    name: 'X-API-Key',
    in: 'header'
)]
abstract class Controller extends BaseController
{
    use AuthorizesRequests;
    use ApiResponse;

    protected function authenticatedUser(?Request $request = null): Usuario
    {
        $user = $request?->user()
            ?? Auth::guard('sanctum')->user()
            ?? Auth::user();

        if (! $user instanceof Usuario) {
            throw new AuthenticationException('Unauthenticated.');
        }

        return $user;
    }
}
