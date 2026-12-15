<?php

declare(strict_types=1);

namespace App\Http\Controllers\Testing;

use App\Http\Controllers\Controller;
use App\Services\Testing\PactProviderStateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controlador exclusivo para entorno `testing` (Pact Provider State handler).
 * Nunca se registra fuera de `APP_ENV=testing` y delega toda la lógica al servicio (Regla 2).
 */
class PactProviderStateController extends Controller
{
    public function __construct(
        private readonly PactProviderStateService $service
    ) {
    }

    public function handle(Request $request): JsonResponse
    {
        if (! app()->environment('testing')) {
            abort(404);
        }

        $state = (string) $request->input('state', '');
        $action = (string) $request->input('action', 'setup');
        /** @var array<string, mixed> $params */
        $params = is_array($request->input('params')) ? $request->input('params') : [];

        return response()->json($this->service->applyState($state, $action, $params));
    }
}
