<?php

declare(strict_types=1);

namespace WebexCallingExtensionMcp;

final class WebexCallingClient
{
    public function __construct(
        private readonly HttpJsonClient $httpClient,
        private readonly string $accessToken,
        private readonly string $baseUrl = 'https://webexapis.com/v1'
    ) {
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function listPeopleWithExtensions(array $filters = []): array
    {
        $people = $this->listPeople($filters);

        $results = [];
        foreach ($people as $person) {
            $extension = $this->extractExtension($person);
            if ($extension === null) {
                continue;
            }

            $results[] = $this->mapPerson($person, $extension);
        }

        return $results;
    }

    /**
     * @param array<string, mixed> $lookup
     * @return array<string, mixed>
     */
    public function findUserExtension(array $lookup): array
    {
        $personId = $lookup['person_id'] ?? null;
        if (is_string($personId) && trim($personId) !== '') {
            $person = $this->getPerson(trim($personId));
            $extension = $this->extractExtension($person);

            if ($extension === null) {
                throw new WebexException('The requested user was found, but no extension was present in the Webex People response.', -32603, 404);
            }

            return $this->mapPerson($person, $extension);
        }

        $email = $lookup['email'] ?? null;
        $displayName = $lookup['display_name'] ?? null;

        if (!is_string($email) && !is_string($displayName)) {
            throw new WebexException('Provide person_id, email, or display_name.', -32602, 400);
        }

        $matches = $this->listPeopleWithExtensions(
            array_filter(
                [
                    'email' => is_string($email) ? trim($email) : null,
                    'displayName' => is_string($displayName) ? trim($displayName) : null,
                ],
                static fn (mixed $value): bool => is_string($value) && $value !== ''
            )
        );

        if ($matches === []) {
            throw new WebexException('No Webex Calling user with an extension matched the supplied lookup.', -32603, 404);
        }

        if (count($matches) > 1) {
            throw new WebexException('Multiple users matched. Refine the lookup with person_id or email.', -32603, 409);
        }

        return $matches[0];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    private function listPeople(array $filters): array
    {
        $query = [
            'max' => isset($filters['max']) && is_int($filters['max']) ? min(max($filters['max'], 1), 100) : 100,
            'callingData' => 'true',
        ];

        foreach (['email', 'displayName', 'locationId', 'orgId'] as $key) {
            if (isset($filters[$key]) && is_string($filters[$key]) && trim($filters[$key]) !== '') {
                $query[$key] = trim($filters[$key]);
            }
        }

        $results = [];
        $nextUrl = $this->buildUrl('/people', $query);

        while ($nextUrl !== null) {
            $response = $this->request($nextUrl);
            $items = $response['body']['items'] ?? [];

            if (is_array($items)) {
                foreach ($items as $item) {
                    if (is_array($item)) {
                        $results[] = $item;
                    }
                }
            }

            $nextUrl = $this->parseNextLink($response['headers']['link'] ?? null);
        }

        return $results;
    }

    /**
     * @return array<string, mixed>
     */
    private function getPerson(string $personId): array
    {
        $response = $this->request($this->buildUrl('/people/' . rawurlencode($personId), ['callingData' => 'true']));

        return $response['body'];
    }

    /**
     * @return array{status:int, headers:array<string, string>, body:array<string, mixed>}
     */
    private function request(string $url): array
    {
        return $this->httpClient->get(
            $url,
            [
                'Authorization' => 'Bearer ' . $this->accessToken,
            ]
        );
    }

    /**
     * @param array<string, scalar> $query
     */
    private function buildUrl(string $path, array $query = []): string
    {
        $base = rtrim($this->baseUrl, '/');
        $qs = $query === [] ? '' : '?' . http_build_query($query);

        return $base . $path . $qs;
    }

    private function parseNextLink(?string $header): ?string
    {
        if (!is_string($header) || $header === '') {
            return null;
        }

        foreach (explode(',', $header) as $part) {
            if (!str_contains($part, 'rel="next"')) {
                continue;
            }

            if (preg_match('/<([^>]+)>/', $part, $matches) === 1) {
                return $matches[1];
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $person
     * @return array<string, mixed>
     */
    private function mapPerson(array $person, string $extension): array
    {
        return [
            'id' => $person['id'] ?? null,
            'displayName' => $person['displayName'] ?? null,
            'firstName' => $person['firstName'] ?? null,
            'lastName' => $person['lastName'] ?? null,
            'emails' => isset($person['emails']) && is_array($person['emails']) ? array_values(array_filter($person['emails'], 'is_string')) : [],
            'extension' => $extension,
            'phoneNumber' => $this->extractPhoneNumber($person),
            'locationId' => $person['locationId'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $person
     */
    private function extractExtension(array $person): ?string
    {
        $candidates = [];

        foreach (['extension', 'extensionNumber', 'esn'] as $key) {
            if (isset($person[$key]) && is_scalar($person[$key])) {
                $candidates[] = (string) $person[$key];
            }
        }

        foreach (['phoneNumbers', 'numbers'] as $listKey) {
            $numbers = $person[$listKey] ?? null;
            if (!is_array($numbers)) {
                continue;
            }

            foreach ($numbers as $number) {
                if (!is_array($number)) {
                    continue;
                }

                foreach (['extension', 'extensionNumber', 'esn'] as $key) {
                    if (isset($number[$key]) && is_scalar($number[$key])) {
                        $candidates[] = (string) $number[$key];
                    }
                }
            }
        }

        foreach ($candidates as $candidate) {
            $trimmed = trim($candidate);
            if ($trimmed !== '') {
                return $trimmed;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $person
     */
    private function extractPhoneNumber(array $person): ?string
    {
        $numbers = $person['phoneNumbers'] ?? null;
        if (!is_array($numbers)) {
            return null;
        }

        foreach ($numbers as $number) {
            if (!is_array($number)) {
                continue;
            }

            $value = $number['value'] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}
