<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Usuario;

/**
 * Servicio de preferencias persistidas por usuario autenticado (Regla 2).
 */
class UserPreferenceService
{
    /**
     * Obtiene las preferencias actuales del usuario autenticado.
     *
     * @return array{newsletter: bool, subscribe_newsletter: bool}
     */
    public function getPreferences(Usuario $user): array
    {
        /** @var mixed $raw */
        $raw = $user->getAttribute('preferences');
        $prefs = is_array($raw) ? $raw : [];

        $newsletter = (bool) ($prefs['newsletter'] ?? $prefs['subscribe_newsletter'] ?? false);

        return [
            'newsletter' => $newsletter,
            'subscribe_newsletter' => $newsletter,
        ];
    }

    /**
     * Actualiza y persiste las preferencias del usuario autenticado.
     *
     * @param  array{newsletter?: bool, subscribe_newsletter?: bool}  $data
     * @return array{newsletter: bool, subscribe_newsletter: bool}
     */
    public function updatePreferences(Usuario $user, array $data): array
    {
        /** @var mixed $raw */
        $raw = $user->getAttribute('preferences');
        $prefs = is_array($raw) ? $raw : [];

        if (array_key_exists('newsletter', $data)) {
            $newsletter = (bool) $data['newsletter'];
        } elseif (array_key_exists('subscribe_newsletter', $data)) {
            $newsletter = (bool) $data['subscribe_newsletter'];
        } else {
            $newsletter = (bool) ($prefs['newsletter'] ?? $prefs['subscribe_newsletter'] ?? false);
        }

        $prefs['newsletter'] = $newsletter;

        $user->forceFill(['preferences' => $prefs])->save();

        return [
            'newsletter' => $newsletter,
            'subscribe_newsletter' => $newsletter,
        ];
    }
}
