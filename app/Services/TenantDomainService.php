<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Empresa;
use App\Models\TenantDomain;

/**
 * Servicio de gestión y verificación DNS de dominios personalizados por inquilino.
 *
 * También alimenta el hook `on_demand_tls` de Caddy (`ask`) para autorizar la emisión
 * automática de certificados TLS solo a dominios verificados o subdominios activos.
 */
class TenantDomainService
{
    /**
     * Lista los dominios registrados para una empresa.
     *
     * @return list<array<string, mixed>>
     */
    public function listarPorEmpresa(int $empresaId): array
    {
        return array_values(TenantDomain::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (TenantDomain $domain): array => $this->formatDomain($domain))
            ->all());
    }

    /**
     * Registra un dominio personalizado en estado pendiente para una empresa.
     *
     * @return array<string, mixed>
     */
    public function registrar(int $empresaId, string $rawDomain): array
    {
        $cleanDomain = $this->normalizeDomain($rawDomain);

        $domain = TenantDomain::withoutGlobalScopes()
            ->where('domain', $cleanDomain)
            ->first();

        if (! $domain) {
            $domain = TenantDomain::withoutGlobalScopes()->forceCreate([
                'domain' => $cleanDomain,
                'empresa_id' => $empresaId,
                'status' => 'pending',
                'ssl_enabled' => false,
                'type' => 'custom',
                'cname_target' => null,
            ]);
        }

        if ((int) $domain->empresa_id !== $empresaId) {
            throw new \App\Exceptions\MultiTenancyException('El dominio ya se encuentra registrado por otra organización.');
        }

        return $this->formatDomain($domain);
    }

    /**
     * Elimina un dominio personalizado perteneciente a la empresa.
     */
    public function eliminar(int $empresaId, int $domainId): bool
    {
        $domain = TenantDomain::withoutGlobalScopes()
            ->where('empresa_id', $empresaId)
            ->find($domainId);

        if (! $domain) {
            return false;
        }

        return (bool) $domain->delete();
    }

    /**
     * Verifica el registro DNS CNAME de un dominio y actualiza su estado persistido.
     *
     * @return array<string, mixed>
     */
    public function verificar(int $empresaId, string $rawDomain): array
    {
        $cleanDomain = $this->normalizeDomain($rawDomain);
        $expectedTarget = (string) config('trustedproxy.custom_domain_cname_target', 'cname.scisenselab.com');

        $verified = false;
        $target = null;

        try {
            $records = @dns_get_record($cleanDomain, DNS_CNAME);
            if (is_array($records)) {
                foreach ($records as $record) {
                    if (isset($record['target']) && is_string($record['target'])) {
                        $target = strtolower(trim($record['target'], '.'));
                        if ($target === $expectedTarget) {
                            $verified = true;
                            break;
                        }
                    }
                }
            }
        } catch (\Throwable) {
            $verified = false;
        }

        $existing = TenantDomain::withoutGlobalScopes()->where('domain', $cleanDomain)->first();
        if ($existing && (int) $existing->empresa_id !== $empresaId) {
            throw new \App\Exceptions\MultiTenancyException('El dominio ya se encuentra reclamado por otra organización.');
        }

        $attributes = [
            'status' => $verified ? 'verified' : 'pending',
            'ssl_enabled' => $verified,
            'type' => 'custom',
            'cname_target' => $target,
            'verified_at' => $verified ? now() : null,
        ];

        if ($existing) {
            $existing->update($attributes);
            $domainModel = $existing;
        } else {
            $domainModel = TenantDomain::withoutGlobalScopes()->forceCreate(array_merge($attributes, [
                'domain' => $cleanDomain,
                'empresa_id' => $empresaId,
            ]));
        }

        return [
            'success' => true,
            'id' => (string) $domainModel->id,
            'domain' => $cleanDomain,
            'verified' => $verified,
            'status' => $domainModel->status,
            'target' => $target,
            'expected_target' => $expectedTarget,
            'message' => $verified
                ? "El dominio está correctamente configurado apuntando a {$expectedTarget}."
                : "La verificación falló. Configure un registro CNAME hacia {$expectedTarget}.",
        ];
    }

    /**
     * Determina si Caddy está autorizado a emitir un certificado TLS bajo demanda (On-Demand TLS)
     * para el dominio solicitado.
     */
    public function isAllowedForOnDemandTls(string $rawDomain): bool
    {
        $cleanDomain = $this->normalizeDomain($rawDomain);
        if ($cleanDomain === '' || ! str_contains($cleanDomain, '.')) {
            return false;
        }

        // 1. Verificar si existe como dominio personalizado verificado en tenant_domains
        $isCustomVerified = TenantDomain::withoutGlobalScopes()
            ->where('domain', $cleanDomain)
            ->where('status', 'verified')
            ->exists();

        if ($isCustomVerified) {
            return true;
        }

        // 2. Verificar si es un subdominio activo de la plataforma (*.scisenselab.com)
        $baseDomain = strtolower(trim((string) config('multitenancy.identification.base_domain', 'scisenselab.com'), '.'));
        if ($baseDomain !== '' && str_ends_with($cleanDomain, '.' . $baseDomain)) {
            $subdomain = substr($cleanDomain, 0, -strlen('.' . $baseDomain));

            if ($subdomain === '' || str_contains($subdomain, '.')) {
                return false;
            }

            $systemSubdomains = config('multitenancy.identification.ignore_subdomains', [
                'www', 'api', 'app', 'portal', 'mobile', 'blog', 'admin', 'mail',
            ]);
            if (is_array($systemSubdomains) && in_array($subdomain, $systemSubdomains, true)) {
                return true;
            }

            return Empresa::query()
                ->where('subdominio', $subdomain)
                ->where('activo', true)
                ->exists();
        }

        return false;
    }

    private function normalizeDomain(string $domain): string
    {
        $clean = strtolower(trim($domain));
        $clean = preg_replace('#^https?://#', '', $clean) ?? $clean;
        $clean = explode('/', $clean)[0];

        return trim($clean, '.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDomain(TenantDomain $domain): array
    {
        return [
            'id' => (string) $domain->id,
            'domain' => $domain->domain,
            'status' => $domain->status,
            'ssl' => $domain->ssl_enabled,
            'type' => $domain->type,
            'cname_target' => $domain->cname_target,
            'verified_at' => $domain->verified_at?->toISOString(),
            'created_at' => $domain->created_at?->toISOString(),
        ];
    }
}
