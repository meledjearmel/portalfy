<?php

namespace App\Console\Commands;

use App\Actions\UpdateHotspotProfileLogoutScriptAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Formatter\OutputFormatter;
use ZillEAli\MikrotikLaravel\Facades\MikroTik;

#[Signature('hotspot:sync-profiles {--dry-run : Affiche ce qui serait modifié, sans rien changer sur le routeur}')]
#[Description('Applique le script de fin de session (hotspot.on_logout_script) à tous les profils Hotspot du routeur.')]
class SyncHotspotProfiles extends Command
{
    /**
     * Un profil en échec n'empêche pas de traiter les suivants, mais la
     * commande se termine alors en erreur.
     */
    public function handle(UpdateHotspotProfileLogoutScriptAction $updateLogoutScript): int
    {
        $script = config('hotspot.on_logout_script');

        if (blank($script)) {
            $this->error('Aucun script configuré (HOTSPOT_ON_LOGOUT_SCRIPT est vide) : rien à appliquer.');

            return self::FAILURE;
        }

        try {
            $profiles = MikroTik::hotspot()->getProfiles();
        } catch (\Throwable $e) {
            Log::error('RouterOS: lecture des profils Hotspot impossible', ['error' => $e->getMessage()]);
            $this->error('Impossible de lire les profils du routeur : '.OutputFormatter::escape($e->getMessage()));

            return self::FAILURE;
        }

        $isDryRun = (bool) $this->option('dry-run');
        $changed = 0;
        $failed = 0;

        foreach ($profiles as $profile) {
            $name = OutputFormatter::escape($profile['name'] ?? '?');

            if (! $updateLogoutScript->isNeeded($profile)) {
                $this->line("{$name} : déjà à jour");

                continue;
            }

            if ($isDryRun) {
                $this->line("{$name} : serait modifié");
                $this->line('  avant : '.OutputFormatter::escape(($profile['on-logout'] ?? '') ?: '(aucun)'));
                $this->line('  après : '.OutputFormatter::escape($script));
                $changed++;

                continue;
            }

            try {
                $updateLogoutScript->handle($profile);
                $this->line("{$name} : modifié");
                $changed++;
            } catch (\Throwable $e) {
                Log::error('RouterOS: script de fin de session non appliqué au profil Hotspot', [
                    'profile' => $profile['name'] ?? null,
                    'error' => $e->getMessage(),
                ]);
                $this->error("{$name} : échec, ".OutputFormatter::escape($e->getMessage()));
                $failed++;
            }
        }

        $this->info($isDryRun
            ? "Simulation : {$changed} profil(s) à modifier sur ".count($profiles).'. Rien n\'a été changé.'
            : "{$changed} profil(s) modifié(s) sur ".count($profiles).", {$failed} échec(s).");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
