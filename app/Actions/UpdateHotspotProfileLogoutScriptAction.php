<?php

namespace App\Actions;

use RuntimeException;
use ZillEAli\MikrotikLaravel\Facades\MikroTik;

/**
 * Pose le script de fin de session (`hotspot.on_logout_script`) sur un profil
 * Hotspot déjà présent sur le routeur.
 *
 * mikrotik-laravel ne propose pas de modification de profil : la commande
 * `set` passe donc par sa méthode publique diagnostics()->getRaw().
 */
class UpdateHotspotProfileLogoutScriptAction
{
    /**
     * Faux si aucun script n'est configuré, ou si le profil porte déjà le bon.
     *
     * @param  array<string, string>  $profile  Ligne renvoyée par getProfiles()
     */
    public function isNeeded(array $profile): bool
    {
        $script = config('hotspot.on_logout_script');

        return filled($script) && ($profile['on-logout'] ?? '') !== $script;
    }

    /**
     * Laisse remonter les erreurs du routeur : à l'appelant de décider si
     * elles sont bloquantes.
     *
     * @param  array<string, string>  $profile  Ligne renvoyée par getProfiles()
     */
    public function handle(array $profile): void
    {
        if (! $this->isNeeded($profile)) {
            return;
        }

        if (blank($profile['.id'] ?? null)) {
            throw new RuntimeException('Profil Hotspot sans identifiant RouterOS : '.($profile['name'] ?? '?'));
        }

        MikroTik::diagnostics()->getRaw('/ip/hotspot/user/profile/set', [
            '.id' => $profile['.id'],
            'on-logout' => config('hotspot.on_logout_script'),
        ]);
    }
}
