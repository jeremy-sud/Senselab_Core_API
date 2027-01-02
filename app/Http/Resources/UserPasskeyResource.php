<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\UserPasskey;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UserPasskey
 */
class UserPasskeyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'empresa_id' => $this->empresa_id,
            'usuario_id' => $this->usuario_id,
            'name' => $this->name,
            'credential_id' => $this->credential_id,
            'cose_algorithm' => $this->cose_algorithm,
            'sign_count' => $this->sign_count,
            'aaguid' => $this->aaguid,
            'transports' => $this->transports ?? [],
            'backup_eligible' => (bool) $this->backup_eligible,
            'backup_state' => (bool) $this->backup_state,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
