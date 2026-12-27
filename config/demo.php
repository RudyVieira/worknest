<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mode démo
    |--------------------------------------------------------------------------
    |
    | Chaque visiteur travaille sur sa propre copie temporaire d'une base SQLite
    | d'exemple. La base configurée dans DB_CONNECTION n'est jamais utilisée,
    | aucun e-mail n'est envoyé et seules des clés Stripe de test sont acceptées.
    |
    */

    'enabled' => (bool) env('DEMO_MODE', false),

    // Dossier de la base modèle et des copies des visiteurs
    'path' => env('DEMO_PATH', storage_path('app/demo')),

    // Une copie est supprimée après ce délai sans activité (en minutes)
    'lifetime' => (int) env('DEMO_LIFETIME', 120),

    // Nombre maximal de copies simultanées (environ 1 Mo chacune)
    'max_sandboxes' => (int) env('DEMO_MAX_SANDBOXES', 300),

    // Nombre de copies qu'une même adresse IP peut créer par heure
    'max_per_hour' => (int) env('DEMO_MAX_PER_HOUR', 20),

    // Comptes proposés en connexion directe
    'accounts' => [
        'client' => ['email' => 'test@example.com', 'label' => 'Client'],
        'proprietaire' => ['email' => 'owner@worknest.com', 'label' => 'Propriétaire'],
        'administrateur' => ['email' => 'admin@worknest.com', 'label' => 'Administrateur'],
    ],

];
