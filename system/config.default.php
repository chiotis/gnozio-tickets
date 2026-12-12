<?php

declare(strict_types=1);

// Defaults. storage/config.local.php overrides any of these keys.
// Keys may be added in a MINOR release but never renamed or removed (docs/RELEASES_AND_UPDATES.md).

return [
    'app' => [
        'name' => 'GnozioTickets',
        'url' => '',                    // e.g. https://tickets.example.com (no trailing slash)
        'key' => '',                    // random secret, base64; written by the installer
        'timezone' => 'Europe/Athens',  // display timezone; storage is always UTC
        'locale' => 'en',               // default language: en | el (Settings → General changes it)
        'debug' => false,
    ],
    'db' => [
        'path' => 'db/app.sqlite',      // relative to storage/
    ],
    'session' => [
        'name' => 'gt_session',
        'lifetime' => 7200,             // seconds of inactivity
    ],
    'viva' => [
        'fake_base' => '',              // tests and local development only: send every Viva call to this base URL
    ],
    'auth' => [
        'max_attempts' => 5,            // failed logins per email + IP ...
        'decay_minutes' => 15,          // ... within this window
    ],
];
