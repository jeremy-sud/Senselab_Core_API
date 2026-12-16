<?php

declare(strict_types=1);

namespace App\Multitenancy\TenantFinder;

use App\Models\Empresa;
use Illuminate\Http\Request;
use Spatie\Multitenancy\TenantFinder\TenantFinder;

class HeaderSubdomainTenantFinder extends TenantFinder
{
    public function findForRequest(Request $request): ?Empresa
    {
        $identifier = $this->resolveIdentifier($request);

        if ($identifier === null) {
            return null;
        }

        return $this->locateTenant($identifier);
    }

    protected function resolveIdentifier(Request $request): ?string
    {
        foreach ($this->headerKeys() as $header) {
            $value = $request->header($header);

            if ($value !== null && $value !== '') {
                return trim((string) $value);
            }
        }

        return $this->resolveFromSubdomain($request);
    }

    /**
     * @return array<int, string>
     */
    protected function headerKeys(): array
    {
        return config('multitenancy.identification.header_keys', [
            'X-Empresa-Id',
            'X-Tenant-Id',
            'X-Tenant',
            'X-Senselab-Tenant-Id',
        ]);
    }

    protected function resolveFromSubdomain(Request $request): ?string
    {
        $host = $request->getHost();

        if (! $host) {
            return null;
        }

        $baseDomain = config('multitenancy.identification.base_domain');
        $subdomain = null;

        if ($baseDomain && str_ends_with($host, $baseDomain)) {
            $subdomain = trim(substr($host, 0, -strlen($baseDomain)), '.');
        } elseif (str_contains($host, '.')) {
            $parts = explode('.', $host);
            $subdomain = array_shift($parts);
        }

        if (! $subdomain) {
            return null;
        }

        $subdomain = strtolower($subdomain);

        if (in_array($subdomain, config('multitenancy.identification.ignore_subdomains', ['www', 'api', 'app', 'portal', 'mobile', 'blog', 'admin', 'mail']), true)) {
            return null;
        }

        return $subdomain;
    }

    protected function locateTenant(string $identifier): ?Empresa
    {
        $normalized = strtolower(trim($identifier));
        if ($normalized === '') {
            return null;
        }

        $cacheKey = 'tenant_finder:' . hash('sha256', $normalized);

        try {
            $tenantId = \Illuminate\Support\Facades\Cache::remember($cacheKey, 60, static function () use ($normalized): ?int {
                if (str_starts_with($normalized, 'sl_tenant_')) {
                    $id = (int) substr($normalized, 10);

                    return Empresa::query()
                        ->where('id', $id)
                        ->where('activo', true)
                        ->value('id');
                }

                if (is_numeric($normalized)) {
                    return Empresa::query()
                        ->where('id', (int) $normalized)
                        ->where('activo', true)
                        ->value('id');
                }

                return Empresa::query()
                    ->where('subdominio', $normalized)
                    ->where('activo', true)
                    ->value('id');
            });

            if (! is_numeric($tenantId)) {
                return null;
            }

            return Empresa::query()
                ->where('id', (int) $tenantId)
                ->where('activo', true)
                ->first();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[Multitenancy] Fallo de conexión de base de datos en locateTenant: ' . $e->getMessage());

            return null;
        }
    }
}
