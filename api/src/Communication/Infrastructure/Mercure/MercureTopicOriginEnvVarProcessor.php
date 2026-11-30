<?php

namespace App\Communication\Infrastructure\Mercure;

use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;

/**
 * Derives the topic origin from MERCURE_PUBLIC_URL by dropping the reserved hub path.
 */
final class MercureTopicOriginEnvVarProcessor implements EnvVarProcessorInterface
{
    public function getEnv(string $prefix, string $name, \Closure $getEnv): string
    {
        return MercureTopicOrigin::fromPublicUrl((string) $getEnv($name));
    }

    public static function getProvidedTypes(): array
    {
        return [
            'mercure_topic_origin' => 'string',
        ];
    }
}
