<?php

declare(strict_types=1);

namespace WebexCallingExtensionMcp;

final class McpServer
{
    public function __construct(
        private readonly string $expectedToken,
        private readonly string $tokenHeaderName,
        private readonly HeaderBag $headers,
        private readonly WebexCallingClient $webexClient
    ) {
    }

    public function handleHttpRequest(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->sendJson(
                [
                    'error' => 'Method not allowed. Send MCP JSON-RPC requests with POST.',
                ],
                405
            );
            return;
        }

        if (!$this->isAuthorized()) {
            $this->sendJson(
                [
                    'jsonrpc' => '2.0',
                    'error' => [
                        'code' => -32001,
                        'message' => sprintf('Unauthorized. Supply the token in the %s header.', $this->tokenHeaderName),
                    ],
                ],
                401
            );
            return;
        }

        $rawBody = file_get_contents('php://input');
        $request = json_decode($rawBody ?: '', true);

        if (!is_array($request)) {
            $this->sendJson(
                [
                    'jsonrpc' => '2.0',
                    'error' => [
                        'code' => -32700,
                        'message' => 'Parse error',
                    ],
                ],
                400
            );
            return;
        }

        $response = $this->dispatch($request);

        if ($response === null) {
            http_response_code(202);
            return;
        }

        $this->sendJson($response, 200);
    }

    private function isAuthorized(): bool
    {
        $header = $this->headers->get($this->tokenHeaderName);

        if ($header === null) {
            return false;
        }

        return hash_equals($this->expectedToken, $header);
    }

    /**
     * @param array<string, mixed> $request
     * @return array<string, mixed>|null
     */
    private function dispatch(array $request): ?array
    {
        $method = $request['method'] ?? null;
        $id = $request['id'] ?? null;
        $params = $request['params'] ?? [];

        if (!is_string($method)) {
            return $this->errorResponse($id, -32600, 'Invalid Request');
        }

        try {
            return match ($method) {
                'initialize' => $this->initializeResponse($id),
                'ping' => $this->successResponse($id, ['pong' => true]),
                'notifications/initialized' => null,
                'tools/list' => $this->toolsListResponse($id),
                'tools/call' => $this->toolsCallResponse($id, is_array($params) ? $params : []),
                default => $this->errorResponse($id, -32601, 'Method not found'),
            };
        } catch (WebexException $exception) {
            return $this->errorResponse($id, $exception->jsonRpcCode(), $exception->getMessage(), $exception->httpStatusCode());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function initializeResponse(mixed $id): array
    {
        return $this->successResponse(
            $id,
            [
                'protocolVersion' => '2025-03-26',
                'serverInfo' => [
                    'name' => 'webex-calling-extension-mcp-php',
                    'version' => '1.0.0',
                ],
                'capabilities' => [
                    'tools' => new \stdClass(),
                ],
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function toolsListResponse(mixed $id): array
    {
        return $this->successResponse(
            $id,
            [
                'tools' => [
                    [
                        'name' => 'list_webex_calling_extensions',
                        'title' => 'List Webex Calling Extensions',
                        'description' => 'Lists Webex users that have an extension visible in the Webex People API response.',
                        'inputSchema' => [
                            'type' => 'object',
                            'properties' => [
                                'email' => [
                                    'type' => 'string',
                                    'description' => 'Optional exact email filter.',
                                ],
                                'display_name' => [
                                    'type' => 'string',
                                    'description' => 'Optional display name filter.',
                                ],
                                'location_id' => [
                                    'type' => 'string',
                                    'description' => 'Optional Webex location id.',
                                ],
                                'org_id' => [
                                    'type' => 'string',
                                    'description' => 'Optional org id for partner admin use.',
                                ],
                                'max' => [
                                    'type' => 'integer',
                                    'description' => 'Optional page size for the upstream Webex request, from 1 to 100.',
                                    'minimum' => 1,
                                    'maximum' => 100,
                                ],
                            ],
                            'additionalProperties' => false,
                        ],
                    ],
                    [
                        'name' => 'get_webex_user_extension',
                        'title' => 'Get Webex User Extension',
                        'description' => 'Returns the extension for one Webex user by person id, email, or display name.',
                        'inputSchema' => [
                            'type' => 'object',
                            'properties' => [
                                'person_id' => [
                                    'type' => 'string',
                                    'description' => 'Preferred lookup. Webex person id.',
                                ],
                                'email' => [
                                    'type' => 'string',
                                    'description' => 'Exact user email.',
                                ],
                                'display_name' => [
                                    'type' => 'string',
                                    'description' => 'Fallback display name lookup. Can be ambiguous.',
                                ],
                            ],
                            'additionalProperties' => false,
                        ],
                    ],
                ],
            ]
        );
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function toolsCallResponse(mixed $id, array $params): array
    {
        $toolName = $params['name'] ?? '';
        $arguments = $params['arguments'] ?? [];

        if (!is_string($toolName) || !is_array($arguments)) {
            return $this->errorResponse($id, -32602, 'Invalid tool call');
        }

        return match ($toolName) {
            'list_webex_calling_extensions' => $this->listExtensionsResponse($id, $arguments),
            'get_webex_user_extension' => $this->getUserExtensionResponse($id, $arguments),
            default => $this->errorResponse($id, -32602, 'Unknown tool'),
        };
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function listExtensionsResponse(mixed $id, array $arguments): array
    {
        $filters = [];

        foreach (['email', 'display_name', 'location_id', 'org_id'] as $inputKey) {
            $value = $arguments[$inputKey] ?? null;
            if ($value !== null && !is_string($value)) {
                return $this->errorResponse($id, -32602, sprintf('%s must be a string', $inputKey));
            }

            if (is_string($value) && trim($value) !== '') {
                $targetKey = match ($inputKey) {
                    'display_name' => 'displayName',
                    'location_id' => 'locationId',
                    'org_id' => 'orgId',
                    default => $inputKey,
                };
                $filters[$targetKey] = trim($value);
            }
        }

        if (isset($arguments['max']) && !is_int($arguments['max'])) {
            return $this->errorResponse($id, -32602, 'max must be an integer');
        }

        if (isset($arguments['max']) && is_int($arguments['max'])) {
            $filters['max'] = $arguments['max'];
        }

        $results = $this->webexClient->listPeopleWithExtensions($filters);

        return $this->successResponse(
            $id,
            [
                'content' => [
                    [
                        'type' => 'text',
                        'text' => sprintf('Found %d Webex Calling users with visible extensions.', count($results)),
                    ],
                ],
                'structuredContent' => [
                    'count' => count($results),
                    'items' => $results,
                ],
            ]
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function getUserExtensionResponse(mixed $id, array $arguments): array
    {
        foreach (['person_id', 'email', 'display_name'] as $key) {
            if (isset($arguments[$key]) && !is_string($arguments[$key])) {
                return $this->errorResponse($id, -32602, sprintf('%s must be a string', $key));
            }
        }

        $result = $this->webexClient->findUserExtension($arguments);

        $summaryParts = array_filter(
            [
                is_string($result['displayName'] ?? null) ? $result['displayName'] : null,
                is_string($result['extension'] ?? null) ? 'extension ' . $result['extension'] : null,
            ]
        );

        return $this->successResponse(
            $id,
            [
                'content' => [
                    [
                        'type' => 'text',
                        'text' => implode(' - ', $summaryParts),
                    ],
                ],
                'structuredContent' => $result,
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function successResponse(mixed $id, array $result): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function errorResponse(mixed $id, int $code, string $message, int $httpStatusCode = 200): array
    {
        http_response_code($httpStatusCode);

        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function sendJson(array $payload, int $statusCode): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    }
}
