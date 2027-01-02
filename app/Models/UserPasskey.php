<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Credencial WebAuthn / Passkey (FIDO2) registrada para un usuario (FASE 70.3).
 *
 * @property int $id
 * @property int $empresa_id
 * @property int $usuario_id
 * @property string $name
 * @property string $credential_id
 * @property string $credential_id_hash
 * @property string $public_key_pem
 * @property int $cose_algorithm
 * @property int $sign_count
 * @property string|null $aaguid
 * @property array<int, string>|null $transports
 * @property bool $backup_eligible
 * @property bool $backup_state
 * @property \Carbon\Carbon|null $last_used_at
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 * @property-read Usuario|null $usuario
 * @property-read Empresa|null $empresa
 */
class UserPasskey extends Model
{
    /** @use HasFactory<\Database\Factories\UserPasskeyFactory> */
    use HasFactory;
    use BelongsToTenant;

    protected $table = 'user_passkeys';

    protected $fillable = [
        'usuario_id',
        'name',
        'credential_id',
        'credential_id_hash',
        'public_key_pem',
        'cose_algorithm',
        'sign_count',
        'aaguid',
        'transports',
        'backup_eligible',
        'backup_state',
        'last_used_at',
    ];

    protected $hidden = [
        'public_key_pem',
        'credential_id_hash',
    ];

    protected $casts = [
        'cose_algorithm' => 'integer',
        'sign_count' => 'integer',
        'transports' => 'array',
        'backup_eligible' => 'boolean',
        'backup_state' => 'boolean',
        'last_used_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * @return BelongsTo<Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /**
     * Calcular hash SHA-256 indexable para búsqueda segura por credential_id.
     */
    public static function hashCredentialId(string $credentialId): string
    {
        return hash('sha256', $credentialId);
    }
}
