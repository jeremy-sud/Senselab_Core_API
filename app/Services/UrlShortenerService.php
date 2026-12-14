<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\UrlShortener;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * Servicio para Acortador de URLs (Regla 2).
 */
class UrlShortenerService
{
    /**
     * @param array<string, mixed> $filtros
     * @return LengthAwarePaginator<int, UrlShortener>
     */
    public function listar(array $filtros = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = UrlShortener::with(['empresa', 'usuario'])
            ->where('eliminado', false);

        if (!empty($filtros['empresa_id'])) {
            $query->where('empresa_id', $filtros['empresa_id']);
        }
        if (!empty($filtros['usuario_id'])) {
            $query->where('usuario_id', $filtros['usuario_id']);
        }
        if (array_key_exists('activo', $filtros) && $filtros['activo'] !== null) {
            $query->where('activo', filter_var($filtros['activo'], FILTER_VALIDATE_BOOLEAN));
        }
        if (!empty($filtros['no_expirados']) && filter_var($filtros['no_expirados'], FILTER_VALIDATE_BOOLEAN)) {
            $query->noExpirados();
        }

        return $query->orderBy('id', 'desc')->paginate($perPage);
    }

    /**
     * @param array<string, mixed> $validated
     */
    public function crear(array $validated): UrlShortener
    {
        if (empty($validated['slug'])) {
            $validated['slug'] = $this->generateUniqueSlug();
        }

        $validated['url_corta'] = url('/s/' . $validated['slug']);

        return UrlShortener::create($validated);
    }

    public function obtener(string|int $id): UrlShortener
    {
        return UrlShortener::with(['empresa', 'usuario'])->findOrFail($id);
    }

    /**
     * @param array<string, mixed> $validated
     */
    public function actualizar(UrlShortener $url, array $validated): UrlShortener
    {
        if (isset($validated['slug'])) {
            $validated['url_corta'] = url('/s/' . $validated['slug']);
        }

        $url->update($validated);

        return $url->fresh() ?? $url;
    }

    public function eliminar(UrlShortener $url): void
    {
        $url->update(['eliminado' => true]);
    }

    public function resolveAndTrackRedirect(string $slug): UrlShortener
    {
        $url = UrlShortener::withoutGlobalScopes()
            ->where('slug', $slug)
            ->activos()
            ->noEliminados()
            ->noExpirados()
            ->firstOrFail();

        $url->incrementClicks();

        return $url;
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenerEstadisticas(string|int $id): array
    {
        $url = UrlShortener::findOrFail($id);

        return [
            'id' => $url->id,
            'slug' => $url->slug,
            'url_original' => $url->url_original,
            'url_corta' => $url->url_corta,
            'clicks' => $url->clicks,
            'is_expired' => $url->isExpired(),
            'is_available' => $url->isAvailable(),
            'creado_en' => $url->creado_en,
            'expira_en' => $url->expira_en,
        ];
    }

    private function generateUniqueSlug(int $length = 6): string
    {
        do {
            $slug = Str::random($length);
        } while (UrlShortener::withoutGlobalScopes()->where('slug', $slug)->exists());

        return $slug;
    }
}
