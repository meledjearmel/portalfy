<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Script de fin de session
    |--------------------------------------------------------------------------
    |
    | Script RouterOS posé dans `on-logout` sur les profils Hotspot. Sans lui,
    | un téléphone dont le temps est écoulé reste connecté au wifi sans
    | internet. Le script supprime son cookie et l'éjecte du wifi : il se
    | reconnecte, détecte le portail captif et affiche PortalFy.
    |
    | Une valeur vide désactive l'envoi du script.
    |
    */
    'on_logout_script' => env(
        'HOTSPOT_ON_LOGOUT_SCRIPT',
        ':local m $"mac-address"; /ip hotspot cookie remove [find mac-address=$m]; /interface wifi registration-table remove [find mac-address=$m]',
    ),
];
