<?php

declare(strict_types=1);

namespace Abeon\SDK\Events;

use Abeon\SDK\Auth\JwtValidator;
use Abeon\SDK\Config\AbeonConfig;
use Abeon\SDK\Exceptions\AuthException;
use Firebase\JWT\JWT;

class EventSignature
{
    public const FIELD = 'signature';

    public const SIGNED_FIELDS = ['event_id', 'event_type', 'timestamp', 'source', 'version', 'org_id', 'actor', 'data'];

    public function __construct(
        private readonly AbeonConfig $config,
        private readonly ?JwtValidator $validator = null,
    ) {
    }

    /**
     * @param  array<string, mixed>  $envelope
     * @return array<string, mixed>
     */
    public function sign(array $envelope): array
    {
        unset($envelope[self::FIELD]);

        if (! $this->config->hasServiceJwtKey()) {
            return $envelope;
        }

        $serviceName = $this->config->serviceName();
        $orgId = $envelope['org_id'] ?? null;

        $claims = array_filter([
            'iss'            => $serviceName,
            'aud'            => JwtValidator::EVENT_AUDIENCE,
            'type'           => JwtValidator::EVENT_TYPE,
            'service_name'   => $serviceName,
            'org_id'         => $orgId,
            'event_id'       => $envelope['event_id'] ?? null,
            'event_type'     => $envelope['event_type'] ?? null,
            'iat'            => time(),
            'envelope_sha256' => self::digest($envelope),
        ], static fn (mixed $value): bool => $value !== null);

        $envelope[self::FIELD] = JWT::encode(
            $claims,
            $this->config->serviceJwtPrivateKey(),
            'RS256',
            $this->config->serviceJwtKid(),
        );

        return $envelope;
    }

    /**
     * @param  array<string, mixed>  $envelope
     * @return array{source: string, org_id: int|null}|null
     *
     * @throws AuthException
     */
    public function verify(array $envelope): ?array
    {
        $signature = $envelope[self::FIELD] ?? null;

        if ($signature === null) {
            return null;
        }

        if (! is_string($signature) || $signature === '') {
            throw AuthException::unauthenticated('signature is not a compact JWS');
        }

        if ($this->validator === null) {
            throw AuthException::unauthenticated('no validator to check the signature with');
        }

        $claims = $this->validator->decodeEventSignature($signature);

        $source = $claims['service_name'];
        $orgId = $claims['org_id'] ?? null;

        if (! is_string($source) || ($orgId !== null && ! is_int($orgId))) {
            throw AuthException::unauthenticated('signature claims are malformed');
        }

        foreach ([
            'source'     => [$source, $envelope['source'] ?? null],
            'org_id'     => [$orgId, $envelope['org_id'] ?? null],
            'event_id'   => [$claims['event_id'] ?? null, $envelope['event_id'] ?? null],
            'event_type' => [$claims['event_type'] ?? null, $envelope['event_type'] ?? null],
        ] as $field => [$signed, $sent]) {
            if ($signed !== $sent) {
                throw AuthException::unauthenticated("envelope {$field} disagrees with its signature");
            }
        }

        if (! hash_equals(self::digest($envelope), (string) ($claims['envelope_sha256'] ?? ''))) {
            throw AuthException::unauthenticated('envelope content disagrees with its signature');
        }

        return ['source' => $source, 'org_id' => $orgId];
    }

    /**
     * @param  array<string, mixed>  $envelope
     */
    public static function digest(array $envelope): string
    {
        $signed = [];
        foreach (self::SIGNED_FIELDS as $field) {
            $signed[$field] = $envelope[$field] ?? null;
        }

        return hash('sha256', json_encode(
            self::canonical($signed),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR,
        ));
    }

    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::canonical(...), $value);
    }
}
