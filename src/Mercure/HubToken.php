<?php

namespace App\Mercure;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mercure\Jwt\TokenProviderInterface;

/**
 * The pass shown to the Mercure hub: a JWT signed with the key shared by Symfony and the hub.
 * Written by hand because the usual library needs the PHP extension "sodium", which XAMPP does not enable.
 */
final class HubToken implements TokenProviderInterface
{
    public function __construct(#[Autowire('%env(MERCURE_JWT_SECRET)%')] private readonly string $secret)
    {
    }

    /** JWT = header.payload.signature, each part in URL-safe base64. */
    public function getJwt(): string
    {
        $content = self::encode(['typ' => 'JWT', 'alg' => 'HS256'])
            .'.'.self::encode(['mercure' => ['publish' => [LiveUpdates::TOPIC]], 'exp' => time() + 60]);

        return $content.'.'.self::base64(hash_hmac('sha256', $content, $this->secret, true));
    }

    /** @param array<string, mixed> $data */
    private static function encode(array $data): string
    {
        return self::base64(json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));
    }

    private static function base64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
