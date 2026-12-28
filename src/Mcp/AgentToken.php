<?php

declare(strict_types=1);

namespace Abeon\SDK\Mcp;

use Abeon\SDK\DTO\User;
use Abeon\SDK\Exceptions\AuthException;

/** The verified claims of an `agent` token (ADR-0046 §3). */
final readonly class AgentToken
{
    /**
     * @param  array<string, AgentLevel>  $levels  per application; only in the gateway's token
     */
    public function __construct(
        public User $user,
        public int $orgId,
        public string $clientId,
        public string $clientName,
        public string $connectionId,
        public int $expiresAt,
        public array $levels = [],
        public ?AgentLevel $level = null,
    ) {}

    /** The audience of the token one application of one organisation accepts. */
    public static function audience(string $app, int $orgId): string
    {
        return "urn:abeon:app:{$app}:{$orgId}";
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    public static function fromClaims(array $claims): self
    {
        foreach (['sub', 'client_id', 'connection'] as $name) {
            if (! is_string($claims[$name] ?? null) || $claims[$name] === '') {
                throw AuthException::unauthenticated("Agent JWT is missing {$name}");
            }
        }

        if (! is_int($claims['org_id'] ?? null)) {
            throw AuthException::unauthenticated('Agent JWT is missing org_id');
        }

        $levels = [];
        foreach ((array) ($claims['levels'] ?? []) as $app => $level) {
            $parsed = is_string($level) ? AgentLevel::tryFrom($level) : null;
            if ($parsed !== null) {
                $levels[(string) $app] = $parsed;
            }
        }

        return new self(
            user: User::fromArray([
                'id' => $claims['sub'],
                'email' => (string) ($claims['email'] ?? ''),
                'name' => $claims['name'] ?? null,
                'roles' => [],
                'permissions' => $claims['permissions'] ?? [],
                'org_id' => $claims['org_id'],
            ]),
            orgId: $claims['org_id'],
            clientId: $claims['client_id'],
            clientName: (string) ($claims['client_name'] ?? $claims['client_id']),
            connectionId: $claims['connection'],
            expiresAt: (int) $claims['exp'],
            levels: $levels,
            level: is_string($claims['level'] ?? null) ? AgentLevel::tryFrom($claims['level']) : null,
        );
    }
}
