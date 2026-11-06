<?php

declare(strict_types=1);

namespace WebexCallingExtensionMcp;

final class HttpJsonClient
{
    /**
     * @param array<string, string> $headers
     * @return array{status:int, headers:array<string, string>, body:array<string, mixed>}
     */
    public function get(string $url, array $headers): array
    {
        $curl = curl_init($url);

        if ($curl === false) {
            throw new WebexException('Unable to initialize HTTP client.');
        }

        $responseHeaders = [];
        $httpHeaders = ['Accept: application/json'];

        foreach ($headers as $name => $value) {
            $httpHeaders[] = $name . ': ' . $value;
        }

        curl_setopt_array(
            $curl,
            [
                CURLOPT_CUSTOMREQUEST => 'GET',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $httpHeaders,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HEADERFUNCTION => static function ($curlHandle, string $headerLine) use (&$responseHeaders): int {
                    $trimmed = trim($headerLine);

                    if ($trimmed === '' || !str_contains($trimmed, ':')) {
                        return strlen($headerLine);
                    }

                    [$name, $value] = explode(':', $trimmed, 2);
                    $responseHeaders[strtolower(trim($name))] = trim($value);

                    return strlen($headerLine);
                },
            ]
        );

        $body = curl_exec($curl);
        $statusCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($body === false) {
            throw new WebexException('Webex request failed: ' . ($error ?: 'unknown cURL error'));
        }

        $decoded = $body === '' ? [] : json_decode($body, true);
        if ($body !== '' && !is_array($decoded)) {
            throw new WebexException('Webex returned a non-JSON response.', -32603, $statusCode ?: 502);
        }

        if ($statusCode < 200 || $statusCode >= 300) {
            $message = $this->errorMessage($decoded, $body);
            throw new WebexException('Webex request failed: ' . $message, -32603, $statusCode ?: 502);
        }

        return [
            'status' => $statusCode,
            'headers' => $responseHeaders,
            'body' => $decoded ?: [],
        ];
    }

    /**
     * @param array<string, mixed> $decoded
     */
    private function errorMessage(array $decoded, string $body): string
    {
        foreach (['message', 'error_description', 'error'] as $key) {
            if (isset($decoded[$key]) && is_string($decoded[$key])) {
                return substr($decoded[$key], 0, 800);
            }
        }

        if (isset($decoded['errors']) && is_array($decoded['errors'])) {
            $encoded = json_encode($decoded['errors'], JSON_UNESCAPED_SLASHES);
            if (is_string($encoded) && $encoded !== '') {
                return substr($encoded, 0, 800);
            }
        }

        return $body !== '' ? substr($body, 0, 800) : 'HTTP error';
    }
}
