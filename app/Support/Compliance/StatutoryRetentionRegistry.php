<?php

declare(strict_types=1);

namespace App\Support\Compliance;

use App\Exceptions\BusinessException;

/**
 * Registro estatutario de retención documental bajo el Código de Normas y Procedimientos
 * Tributarios de Costa Rica (CNPT Art. 109 y 128 — mínimo 5 años = 1,826 días;
 * extensible hasta 10 años = 3,653 días bajo fiscalización o prescripción ampliada).
 *
 * Previene la destrucción prematura de registros fiscales, contables, laborales y de auditoría
 * por políticas de retención o solicitudes GDPR (excepción legal Art. 17(3)(b) GDPR).
 */
final class StatutoryRetentionRegistry
{
    /**
     * Piso legal mínimo de retención en Costa Rica (5 años incluyendo año bisiesto).
     */
    public const int MIN_STATUTORY_RETENTION_DAYS = 1826;

    /**
     * Plazo ampliado bajo fiscalización tributaria o ausencia de declaración (10 años).
     */
    public const int EXTENDED_AUDIT_RETENTION_DAYS = 3653;

    /**
     * Tablas fiscales, contables, bancarias, de planilla y auditoría sujetas a Legal Hold CNPT.
     *
     * @var list<string>
     */
    public const array STATUTORY_TABLES = [
        'comprobantes_electronicos_fe',
        'comprobantes_recibidos_electronicos',
        'ventas',
        'detalle_ventas',
        'asientos_contables',
        'detalle_asientos',
        'pagos',
        'pagos_cuentas_cobrar',
        'pagos_cuentas_pagar',
        'cuentas_por_cobrar',
        'cuentas_por_pagar',
        'movimientos_bancarios',
        'declaraciones_tributarias',
        'retenciones_impuestos',
        'planillas_ccss',
        'pagos_nomina',
        'nomina_empleados',
        'auditoria_actividades',
        'auditoria_actividad',
        'audit_logs',
    ];

    /**
     * Lista blanca estática de tablas sobre las cuales se permite configurar DataRetentionPolicy.
     *
     * @var list<string>
     */
    public const array ALLOWED_POLICY_TABLES = [
        // Operativas / técnicas (sin legal hold CNPT)
        'sesiones_usuarios',
        'log_acceso_sistema',
        'notificaciones',
        'webhook_deliveries',
        'failed_jobs',
        'password_reset_tokens',
        'personal_access_tokens',
        'url_shorteners',
        'gdpr_deletion_requests',
        // Estatutarias (solo archive/anonymize/soft_delete tras >= 1,826 días; hard_delete prohibido)
        ...self::STATUTORY_TABLES,
    ];

    public static function isStatutoryTable(string $table): bool
    {
        return in_array(strtolower(trim($table)), self::STATUTORY_TABLES, true);
    }

    public static function isAllowedPolicyTable(string $table): bool
    {
        return in_array(strtolower(trim($table)), self::ALLOWED_POLICY_TABLES, true);
    }

    /**
     * Devuelve el piso mínimo obligatorio de retención en días para la tabla.
     */
    public static function minRetentionDays(string $table): int
    {
        if (!self::isStatutoryTable($table)) {
            return 0;
        }

        $configured = (int) config('compliance.cnpt_retention_days', self::MIN_STATUTORY_RETENTION_DAYS);

        return max(self::MIN_STATUTORY_RETENTION_DAYS, $configured);
    }

    /**
     * Valida que una política de retención respete la lista blanca y el legal hold CNPT.
     *
     * @throws BusinessException
     */
    public static function assertPolicyAllowed(string $table, int $retentionDays, string $actionOnExpiry): void
    {
        $normalizedTable = strtolower(trim($table));
        $normalizedAction = strtolower(trim($actionOnExpiry));

        if (!self::isAllowedPolicyTable($normalizedTable)) {
            throw BusinessException::withCode(
                "La tabla '{$normalizedTable}' no está autorizada para políticas automáticas de retención.",
                'RETENTION_TABLE_NOT_ALLOWED',
                422
            );
        }

        if (!self::isStatutoryTable($normalizedTable)) {
            return;
        }

        if ($normalizedAction === 'hard_delete') {
            throw BusinessException::withCode(
                "La eliminación física (hard_delete) está prohibida sobre la tabla fiscal/auditoría '{$normalizedTable}' por retención legal CNPT Costa Rica (Art. 109 y 128).",
                'CNPT_HARD_DELETE_FORBIDDEN',
                422
            );
        }

        $minDays = self::minRetentionDays($normalizedTable);
        if ($retentionDays < $minDays) {
            throw BusinessException::withCode(
                "La tabla fiscal/auditoría '{$normalizedTable}' exige una retención mínima de {$minDays} días (5 años CNPT Costa Rica). Valor recibido: {$retentionDays}.",
                'CNPT_MIN_RETENTION_VIOLATION',
                422
            );
        }
    }

    /**
     * Construye el aviso legal formal de retención estatutaria GDPR Art. 17(3)(b) + CNPT CR.
     *
     * @return array<string, mixed>
     */
    public static function buildLegalHoldNotice(): array
    {
        $minDays = max(self::MIN_STATUTORY_RETENTION_DAYS, (int) config('compliance.cnpt_retention_days', self::MIN_STATUTORY_RETENTION_DAYS));

        return [
            'legal_basis' => 'GDPR Art. 17(3)(b) / Código de Normas y Procedimientos Tributarios de Costa Rica (CNPT Art. 109 y 128)',
            'retention_days' => $minDays,
            'extended_audit_retention_days' => self::EXTENDED_AUDIT_RETENTION_DAYS,
            'retained_categories' => [
                'comprobantes_electronicos_fe',
                'ventas',
                'asientos_contables',
                'pagos',
                'declaraciones_tributarias',
                'planillas_ccss',
                'auditoria_actividades',
                'audit_logs',
            ],
            'notice' => "Los datos personales no estatutarios fueron anonimizados/eliminados. Los documentos fiscales, contables, de planilla y bitácoras de auditoría permanecen bajo retención legal obligatoria por un mínimo de {$minDays} días (5 años CNPT, ampliable a 10 años bajo fiscalización).",
            'applied_at' => now()->toIso8601String(),
        ];
    }
}
