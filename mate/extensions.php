<?php

// This file is managed by Mate - use `discover` or `skills:*` commands
// over manual editing. Only changes to `mode` or `enabled` are kept,
// every other key is overwritten by Mate.

return [
    'sulu/sulu-mate-extension' => [
        'enabled' => true,
        'skills' => [
            'authoring-sulu-templates' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/sulu/sulu-mate-extension/skills/authoring-sulu-templates',
                'source_hash' => 'sha256:8e76185aeb05829a8476d8529b40903fc79f17b52ac4f48ec95460da18016d6c',
                'hash' => 'sha256:5b7a9eed082cd3159cd9acbb844149dbee5f247221057600b58ac271e5b21700',
                'targets' => [
                    '.agents/skills/mate-authoring-sulu-templates',
                    '.claude/skills/mate-authoring-sulu-templates',
                ],
            ],
            'sulu-dev' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/sulu/sulu-mate-extension/skills/sulu-dev',
                'source_hash' => 'sha256:f82d91963be8fbe3a18f429a0fb041294bc999e56a23eea0174e55b7c4b24c18',
                'hash' => 'sha256:01dcfcb75e8903518eea5fd9d57c1160938b680c9d7395d74675fa73fc0f024c',
                'targets' => [
                    '.agents/skills/mate-sulu-dev',
                    '.claude/skills/mate-sulu-dev',
                ],
            ],
        ],
    ],
    'symfony/ai-mate' => [
        'enabled' => true,
        'skills' => [
            'php-environment-check' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/symfony/ai-mate/skills/php-environment-check',
                'source_hash' => 'sha256:475400c87571d228335fb80f414c56a80110e182268df65f9f84bc9bfb2aa6f3',
                'hash' => 'sha256:56de92962de6233284c439de64b1cef66487c56c07e6c3357658139cf4d82527',
                'targets' => [
                    '.agents/skills/mate-php-environment-check',
                    '.claude/skills/mate-php-environment-check',
                ],
            ],
            'system-information' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/symfony/ai-mate/skills/system-information',
                'source_hash' => 'sha256:7249544b603ecd416fae22cd92b465257619306f88a50dc8efd9653606e9e460',
                'hash' => 'sha256:fcbfe6ea831b35299f5ba646bf63dbd761e184e7ad196087a350a060f9915973',
                'targets' => [
                    '.agents/skills/mate-system-information',
                    '.claude/skills/mate-system-information',
                ],
            ],
        ],
    ],
];
