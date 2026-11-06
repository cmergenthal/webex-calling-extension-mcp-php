<?php

declare(strict_types=1);

namespace WebexCallingExtensionMcp;

final class HeaderBag
{
    public function get(string $headerName): ?string
    {
        $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $headerName));
        $value = $_SERVER[$serverKey] ?? null;

        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
