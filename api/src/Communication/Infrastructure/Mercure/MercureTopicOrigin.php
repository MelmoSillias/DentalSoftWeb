<?php

namespace App\Communication\Infrastructure\Mercure;

/**
 * Topics must not resolve under the hub path. Mercure rejects them with HTTP 400.
 *
 * @see https://mercure.rocks/spec#publication
 */
final class MercureTopicOrigin
{
    public const RESERVED_HUB_PATH = '/.well-known/mercure';

    public static function fromPublicUrl(string $publicHubUrl): string
    {
        $url = rtrim(trim($publicHubUrl), '/');
        $reserved = self::RESERVED_HUB_PATH;

        if ($url !== '' && str_ends_with(strtolower($url), $reserved)) {
            $url = rtrim(substr($url, 0, -\strlen($reserved)), '/');
        }

        return $url;
    }
}
