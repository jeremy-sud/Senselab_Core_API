<?php

declare(strict_types=1);

/**
 * Controlador para asignaciones `RolUsuario`.
 *
 * Proporciona endpoints para asignar roles a usuarios, listarlos y remover
 * asignaciones con control estricto de tenant y prevención de escalada de privilegios.
 */

namespace App\Http\Controllers;

use App\Http\Requests\AsignarRolesUsuarioRequest;
use App\Http\Requests\StoreRolUsuarioRequest;
use App\Http\Requests\UpdateRolUsuarioRequest;
use App\Http\Resources\RolUsuarioResource;
use App\Models\RolUsuario;
use App\Models\Usuario;
use App\Services\RolUsuarioService;
use App\Traits\HasEmpresaContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Rol-Usuario',
    description: 'Gestión de roles asignados a usuarios'
)]
class RolUsuarioController extends Controller
{
    use HasEmpresaContext;

    public function __construct(
        private readonly RolUsuarioService $service,
    ) {
    }

    #[OA\Get(
        path: '/api/usuarios/{usuario}/roles',
        summary: 'Listar roles de usuarios',
        security: [['sanctum' => []]],
        tags: ['Rol-Usuario'],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', RolUsuario::class);

        $filtros = $request->only(['usuario_id', 'rol_id']);
        $routeUsuario = $request->route('usuario');
        if ($routeUsuario !== null && is_numeric($routeUsuario)) {
            $filtros['usuario_id'] = (int) $routeUsuario;
        }

        $rolesUsuarios = $this->service->listar(
            $this->resolveEmpresaOrFail(),
            $filtros,
            (int) $request->get('per_page', 15)
        );

        return response()->json([
            'success' => true,
            'data' => RolUsuarioResource::collection($rolesUsuarios),
            'meta' => [
                'current_page' => $rolesUsuarios->currentPage(),
                'last_page' => $rolesUsuarios->lastPage(),
                'per_page' => $rolesUsuarios->perPage(),
                'total' => $rolesUsuarios->total(),
            ],
        ]);
    }

    #[OA\Post(
        path: '/api/usuarios/{usuario}/roles',
        summary: 'Asignar rol a usuario',
        security: [['sanctum' => []]],
        tags: ['Rol-Usuario'],
        responses: [
            new OA\Response(response: 201, description: 'Recurso creado'),
            new OA\Response(response: 403, description: 'No autorizado o intento de escalada de privilegios'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]
    public function store(StoreRolUsuarioRequest $request): JsonResponse
    {
        $this->authorize('create', RolUsuario::class);

        /** @var Usuario $actor */
        $actor = $request->user();
        $rolUsuario = $this->service->asignar($request->validated(), $actor);

        return response()->json([
            'success' => true,
            'message' => 'Rol asignado al usuario exitosamente',
            'data' => new RolUsuarioResource($rolUsuario),
        ], 201);
    }

    public function show(RolUsuario $rolUsuario): JsonResponse
    {
        $this->authorize('view', $rolUsuario);

        return response()->json([
            'success' => true,
            'data' => new RolUsuarioResource($rolUsuario),
        ]);
    }

    public function update(UpdateRolUsuarioRequest $request, RolUsuario $rolUsuario): JsonResponse
    {
        $this->authorize('update', $rolUsuario);

        /** @var Usuario $actor */
        $actor = $request->user();
        $this->service->actualizar($rolUsuario, $request->validated(), $actor);

        return response()->json([
            'success' => true,
            'message' => 'Asignación de rol actualizada exitosamente',
            'data' => new RolUsuarioResource($rolUsuario),
        ]);
    }

    #[OA\Delete(
        path: '/api/usuarios/{usuario}/roles/{rol}',
        summary: 'Quitar rol de usuario',
        security: [['sanctum' => []]],
        tags: ['Rol-Usuario'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Operación exitosa'),
            new OA\Response(response: 403, description: 'No autorizado'),
            new OA\Response(response: 404, description: 'No encontrado'),
        ]
    )]
    public function destroy(Request $request, int $usuario, ?int $rol = null): JsonResponse
    {
        $rolUsuario = $rol !== null
            ? RolUsuario::where('usuario_id', $usuario)
                ->where('rol_id', $rol)
                ->where('eliminado', 0)
                ->firstOrFail()
            : RolUsuario::findOrFail($usuario);

        $this->authorize('delete', $rolUsuario);

        /** @var Usuario $actor */
        $actor = $request->user();
        $this->service->eliminar($rolUsuario, $actor);

        return response()->json([
            'success' => true,
            'message' => 'Asignación de rol eliminada exitosamente',
        ]);
    }

    public function rolesPorUsuario(int $usuarioId): JsonResponse
    {
        $this->authorize('viewAny', RolUsuario::class);

        $roles = $this->service->rolesPorUsuario($this->resolveEmpresaOrFail(), $usuarioId);

        return response()->json([
            'success' => true,
            'data' => RolUsuarioResource::collection($roles),
        ]);
    }

    public function usuariosPorRol(int $rolId): JsonResponse
    {
        $this->authorize('viewAny', RolUsuario::class);

        $usuarios = $this->service->usuariosPorRol($this->resolveEmpresaOrFail(), $rolId);

        return response()->json([
            'success' => true,
            'data' => RolUsuarioResource::collection($usuarios),
        ]);
    }

    public function asignarRoles(AsignarRolesUsuarioRequest $request): JsonResponse
    {
        $this->authorize('create', RolUsuario::class);

        /** @var Usuario $actor */
        $actor = $request->user();
        $rolesAsignados = $this->service->asignarRoles(
            $this->resolveEmpresaOrFail(),
            (int) $request->usuario_id,
            $request->roles,
            $actor
        );

        return response()->json([
            'success' => true,
            'message' => 'Roles asignados exitosamente',
            'data' => RolUsuarioResource::collection($rolesAsignados),
        ]);
    }
}
