<?php

declare(strict_types=1);

return [
    'server' => [
        'api_token' => 'change-me',
        'token_header' => 'X-Webex-Extension-MCP-Token',
    ],
    'webex' => [
        'access_token' => '',
        'base_url' => 'https://webexapis.com/v1',
        'token_service' => [
            'url' => '',
            'header' => 'x-token-passphrase',
            'passphrase' => '',
            'name' => 'your-token-name',
        ],
    ],
];
