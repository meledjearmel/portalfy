<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * RouterOS renvoie ici (paramètre `dst`) après une connexion réussie. En cas
 * d'échec, il renvoie vers l'accueil avec `error`, affiché par pages::home.
 */
new #[Layout('layouts.public')] #[Title('Connecté au WiFi')] class extends Component {};
?>

<div class="mx-auto flex min-h-[60vh] w-full max-w-md flex-col items-center justify-center">
    <div class="glass-card flex w-full flex-col items-center gap-4 p-8 text-center">
        <flux:icon name="check-circle" class="glass-text size-12" />
        <flux:heading size="xl" class="glass-text text-3xl font-extrabold">Vous êtes connecté !</flux:heading>
        <flux:text class="glass-text opacity-90">
            Votre appareil a maintenant accès à internet. Vous pouvez fermer cette page et naviguer.
        </flux:text>
    </div>
</div>
