<?php

declare(strict_types=1);

namespace ClientMode;

// Shared by both CMSs. The adapters provide Audience and guard the routes, the preview and the database.
return [
    'events' => [
        'builder.type' => [Listener\ElementTypes::class => ['@handle', -10]],
        'customizer.init' => [Listener\EditorAssets::class => ['@handle', -10], Translations::class => ['@handle', -10]],
        'theme.head' => [Listener\EditorAssets::class => ['@preview', -10]],
    ],
];
