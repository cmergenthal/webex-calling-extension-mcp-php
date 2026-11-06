<?php

declare(strict_types=1);

$config = [];
$configPath = __DIR__ . '/../config.php';

if (is_file($configPath)) {
    $loaded = require $configPath;
    if (is_array($loaded)) {
        $config = $loaded;
    }
}

require_once __DIR__ . '/../src/WebexException.php';
require_once __DIR__ . '/../src/HeaderBag.php';
require_once __DIR__ . '/../src/HttpJsonClient.php';
require_once __DIR__ . '/../src/TokenServiceClient.php';
require_once __DIR__ . '/../src/WebexCallingClient.php';
require_once __DIR__ . '/../src/McpServer.php';

use WebexCallingExtensionMcp\HeaderBag;
use WebexCallingExtensionMcp\HttpJsonClient;
use WebexCallingExtensionMcp\McpServer;
use WebexCallingExtensionMcp\TokenServiceClient;
use WebexCallingExtensionMcp\WebexException;
use WebexCallingExtensionMcp\WebexCallingClient;

$expectedToken = getenv('WEBEX_EXTENSION_MCP_API_TOKEN') ?: ($config['server']['api_token'] ?? 'change-me');
$tokenHeaderName = getenv('WEBEX_EXTENSION_MCP_TOKEN_HEADER') ?: ($config['server']['token_header'] ?? 'X-Webex-Extension-MCP-Token');
$webexAccessToken = getenv('WEBEX_ACCESS_TOKEN') ?: ($config['webex']['access_token'] ?? '');
$webexBaseUrl = getenv('WEBEX_API_BASE_URL') ?: ($config['webex']['base_url'] ?? 'https://webexapis.com/v1');
$tokenServiceUrl = getenv('WEBEX_TOKEN_SERVICE_URL') ?: ($config['webex']['token_service']['url'] ?? '');
$tokenServiceHeader = getenv('WEBEX_TOKEN_SERVICE_HEADER') ?: ($config['webex']['token_service']['header'] ?? 'x-token-passphrase');
$tokenServicePassphrase = getenv('WEBEX_TOKEN_SERVICE_PASSPHRASE') ?: ($config['webex']['token_service']['passphrase'] ?? '');
$tokenServiceName = getenv('WEBEX_TOKEN_SERVICE_NAME') ?: ($config['webex']['token_service']['name'] ?? 'sampleTwo');
$httpClient = new HttpJsonClient();

if (is_string($webexAccessToken) && trim($webexAccessToken) === '' && is_string($tokenServiceUrl) && trim($tokenServiceUrl) !== '') {
    if (!is_string($tokenServicePassphrase) || trim($tokenServicePassphrase) === '') {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode(
            [
                'error' => 'Missing token service passphrase. Set WEBEX_TOKEN_SERVICE_PASSPHRASE or add webex.token_service.passphrase to config.php.',
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        ) . PHP_EOL;
        exit(1);
    }

    try {
        $webexAccessToken = (new TokenServiceClient(
            $httpClient,
            trim((string) $tokenServiceUrl),
            (string) $tokenServiceHeader,
            trim((string) $tokenServicePassphrase),
            (string) $tokenServiceName
        ))->fetchAccessToken();
    } catch (WebexException $exception) {
        http_response_code($exception->httpStatusCode());
        header('Content-Type: application/json');
        echo json_encode(
            [
                'error' => $exception->getMessage(),
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        ) . PHP_EOL;
        exit(1);
    }
}

if (!is_string($webexAccessToken) || trim($webexAccessToken) === '') {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(
        [
            'error' => 'Missing Webex access token. Set WEBEX_ACCESS_TOKEN or configure webex.token_service in config.php.',
        ],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    ) . PHP_EOL;
    exit(1);
}

$server = new McpServer(
    (string) $expectedToken,
    (string) $tokenHeaderName,
    new HeaderBag(),
    new WebexCallingClient($httpClient, trim((string) $webexAccessToken), (string) $webexBaseUrl)
);

$server->handleHttpRequest();
