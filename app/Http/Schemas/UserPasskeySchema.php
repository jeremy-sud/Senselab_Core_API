<?php

declare(strict_types=1);

namespace App\Http\Schemas;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'UserPasskey',
    description: 'Credencial WebAuthn / Passkey (FIDO2) registrada por un usuario (tabla `user_passkeys`).',
    required: ['name', 'credential_id'],
    properties: [
        new OA\Property(property: 'id', type: 'integer', readOnly: true),
        new OA\Property(property: 'empresa_id', type: 'integer', readOnly: true),
        new OA\Property(property: 'usuario_id', type: 'integer', readOnly: true),
        new OA\Property(property: 'name', type: 'string', example: 'MacBook Touch ID'),
        new OA\Property(property: 'credential_id', type: 'string'),
        new OA\Property(property: 'cose_algorithm', type: 'integer', example: -7),
        new OA\Property(property: 'sign_count', type: 'integer', example: 3),
        new OA\Property(property: 'aaguid', type: 'string', nullable: true, example: '00000000-0000-0000-0000-000000000000'),
        new OA\Property(property: 'transports', type: 'array', items: new OA\Items(type: 'string'), nullable: true),
        new OA\Property(property: 'backup_eligible', type: 'boolean'),
        new OA\Property(property: 'backup_state', type: 'boolean'),
        new OA\Property(property: 'last_used_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true, readOnly: true),
    ]
)]
class UserPasskeySchema
{
}
