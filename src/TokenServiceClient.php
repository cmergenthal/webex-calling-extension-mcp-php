<?php

declare(strict_types=1);

namespace WebexCallingExtensionMcp;

final class TokenServiceClient
{
    public function __construct(
        private readonly HttpJsonClient $httpClient,
        private readonly string $serviceUrl,
        private readonly string $passphraseHeaderName,
        private readonly string $passphrase,
        private readonly string $tokenName
    ) {
    }

    public function fetchAccessToken(): string
    {
        $url = $this->buildUrl();
        $response = $this->httpClient->get(
            $url,
            [
                $this->passphraseHeaderName => $this->passphrase,
            ]
        );

        $body = $response['body'];
        $token = $body['token'] ?? null;

        if (!is_string($token) || trim($token) === '') {
            throw new WebexException('Token service response did not include a usable token.', -32603, 502);
        }

        return trim($token);
    }

    private function buildUrl(): string
    {
        $separator = str_contains($this->serviceUrl, '?') ? '&' : '?';

        return $this->serviceUrl . $separator . http_build_query(['name' => $this->tokenName]);
    }
}
