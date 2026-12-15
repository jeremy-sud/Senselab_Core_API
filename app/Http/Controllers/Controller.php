<?php

namespace App\Http\Controllers;

use App\Traits\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Routing\Controller as BaseController;
use OpenApi\Attributes as OA;

#[OA\Info(
    version: '5.10.0',
    title: 'Senselab Core API — Open Source ERP System',
    description: 'API completa de ERP multi-inquilino para empresas costarricenses y globales: contabilidad NIIF, facturación electrónica DGT v4.4, inventario multi-almacén, compras, ventas, nómina, transporte TIG, integraciones públicas CR (Hacienda, RECOPE, ARESEP, BCCR) y Eón AI.',
    contact: new OA\Contact(
        name: 'Senselab Engineering Team',
        url: 'https://github.com/jeremy-sud/Senselab_Core_API',
        email: 'contacto@scisenselab.com'
    )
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
}
