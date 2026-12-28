<?php

declare(strict_types=1);

namespace Abeon\SDK\Config;

use Abeon\SDK\Exceptions\ContractViolationException;
use Illuminate\Contracts\Config\Repository;

class AbeonConfig
{
    public function __construct(private readonly Repository $config)
    {
    }

    public function serviceName(): string
    {
        $name = $this->config->get('abeon.service.name');
        if (! is_string($name) || $name === '') {
            throw new \RuntimeException('abeon.service.name is required (set ABEON_SERVICE_NAME)');
        }

        return $name;
    }

    /**
     * The organisation this instance is bound to, or null for a service that serves every
     * organisation (ADR-0031 §4). See docs/notes/config.md.
     */
    public function instanceOrgId(): ?int
    {
        $value = $this->config->get('abeon.service.org_id');

        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) && $value > 0) {
            return $value;
        }

        if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }

        throw new \RuntimeException('abeon.service.org_id must be a positive integer (ABEON_ORG_ID)');
    }

    public function authUrl(): string
    {
        return (string) $this->config->get('abeon.auth.url');
    }

    public function authJwksUrl(): string
    {
        $explicit = $this->config->get('abeon.auth.jwks_url');
        if (is_string($explicit) && $explicit !== '') {
            return $explicit;
        }

        return rtrim($this->authUrl(), '/').'/.well-known/jwks.json';
    }

    public function authIssuer(): string
    {
        return (string) $this->config->get('abeon.auth.issuer', 'abeon-auth');
    }

    /**
     * Services whose keys may sign without an organisation binding (ADR-0039): the
     * platform services that act for many organisations. Every other key must be bound.
     *
     * @return list<string>
     */
    public function unboundServices(): array
    {
        $value = $this->config->get('abeon.auth.unbound_services', ['auth', 'unified', 'auth-ui', 'provisioner', 'mcp']);
        $list = is_string($value) ? explode(',', $value) : (array) $value;

        return array_values(array_filter(array_map(fn ($name) => trim((string) $name), $list), fn ($name) => $name !== ''));
    }

    /**
     * Backstop against a token that never expires or expires in a decade. Not a TTL
     * policy — issuers set their own, far shorter (ADR-0001: 15 minutes for users,
     * ADR-0005: 5 for services). This only bounds what a *validator* will believe.
     */
    public function authMaxTokenLifetime(): int
    {
        return (int) $this->config->get('abeon.auth.max_token_lifetime', 86400);
    }

    public function agentCallsPerMinute(): int
    {
        return max(1, (int) $this->config->get('abeon.mcp.calls_per_minute', 120));
    }

    public function authAudience(): string
    {
        return (string) $this->config->get('abeon.auth.audience', 'abeon');
    }

    /**
     * Clock-skew tolerance when validating `exp` / `nbf`, in seconds (ADR-0001 rule 5).
     * See docs/notes/config.md.
     */
    public function authLeewaySeconds(): int
    {
        return (int) $this->config->get('abeon.auth.leeway', 60);
    }

    /**
     * How long a consumer caches the JWKS document, in seconds.
     * It bounds key rotation (ADR-0005 as amended by ADR-0025) — see docs/notes/config.md.
     */
    public function authJwksCacheTtl(): int
    {
        return (int) $this->config->get('abeon.auth.jwks_cache_ttl', 3600);
    }

    public function authAccessCookieName(): string
    {
        return (string) $this->config->get('abeon.auth.cookies.access', 'abeon_token');
    }

    public function authRefreshCookieName(): string
    {
        return (string) $this->config->get('abeon.auth.cookies.refresh', 'abeon_refresh');
    }

    public function serviceJwtPrivateKey(): string
    {
        $key = (string) $this->config->get('abeon.auth.service_jwt.private_key', '');
        if ($key === '') {
            throw new \RuntimeException(
                'abeon.auth.service_jwt.private_key is required for outbound service calls (set ABEON_SERVICE_JWT_PRIVATE_KEY).',
            );
        }

        return $key;
    }

    public function hasServiceJwtKey(): bool
    {
        return (string) $this->config->get('abeon.auth.service_jwt.private_key', '') !== ''
            && (string) $this->config->get('abeon.auth.service_jwt.kid', '') !== '';
    }

    public function eventsRequireSignature(): bool
    {
        return filter_var($this->config->get('abeon.events.require_signature', false), FILTER_VALIDATE_BOOLEAN);
    }

    public function serviceJwtKid(): string
    {
        $kid = (string) $this->config->get('abeon.auth.service_jwt.kid', '');
        if ($kid === '') {
            throw new \RuntimeException(
                'abeon.auth.service_jwt.kid is required (set ABEON_SERVICE_JWT_KID).',
            );
        }

        return $kid;
    }

    public function rabbitMqDsn(): ?string
    {
        $dsn = $this->config->get('abeon.events.dsn');

        return is_string($dsn) && $dsn !== '' ? $dsn : null;
    }

    public function rabbitMqExchange(): string
    {
        return (string) $this->config->get('abeon.events.exchange', 'abeon.events');
    }

    public function rabbitMqDeadLetterExchange(): string
    {
        return (string) $this->config->get('abeon.events.dlx_exchange', 'abeon.events.dlx');
    }

    public function rabbitMqConnectionTimeout(): float
    {
        return max(0.1, (float) $this->config->get('abeon.events.connection_timeout', 3.0));
    }

    public function rabbitMqReadWriteTimeout(): float
    {
        return max(0.1, (float) $this->config->get('abeon.events.read_write_timeout', 3.0));
    }

    public function rabbitMqHealthProbeTimeout(): float
    {
        return max(0.1, (float) $this->config->get('abeon.events.health_probe_timeout', 2.0));
    }

    public function clientTimeoutSeconds(): float
    {
        return max(0.1, (float) $this->config->get('abeon.client.timeout', 10.0));
    }

    public function clientConnectTimeoutSeconds(): float
    {
        return max(0.1, (float) $this->config->get('abeon.client.connect_timeout', 3.0));
    }

    public function clientMaxRetries(): int
    {
        return max(0, (int) $this->config->get('abeon.client.max_retries', 2));
    }

    public function clientRetryDelayMs(): int
    {
        return max(0, (int) $this->config->get('abeon.client.retry_delay_ms', 500));
    }

    public function outboxConnection(): ?string
    {
        $name = $this->config->get('abeon.events.outbox.connection');

        return is_string($name) && $name !== '' ? $name : null;
    }

    public function outboxBatchSize(): int
    {
        return max(1, (int) $this->config->get('abeon.events.outbox.batch_size', 100));
    }

    public function outboxPollInterval(): int
    {
        return max(1, (int) $this->config->get('abeon.events.outbox.poll_interval', 1));
    }

    public function outboxMaxAttempts(): int
    {
        return max(1, (int) $this->config->get('abeon.events.outbox.max_attempts', 5));
    }

    /**
     * How long a processed outbox row, or a recorded processed event, is kept.
     * A floor of one day rather than zero — see docs/notes/config.md.
     */
    public function outboxRetentionDays(): int
    {
        return max(1, (int) $this->config->get('abeon.events.outbox.retention_days', 30));
    }

    public function outboxLagThreshold(): int
    {
        return max(1, (int) $this->config->get('abeon.events.outbox.lag_threshold', 60));
    }

    /**
     * When true, the drainer claims rows with `FOR UPDATE SKIP LOCKED` so a second replica
     * skips locked rows instead of blocking. See docs/notes/config.md.
     */
    public function outboxSkipLocked(): bool
    {
        return (bool) $this->config->get('abeon.events.outbox.skip_locked', false);
    }

    /**
     * Instances of one application bound to different organisations get different queues by
     * default (ADR-0031 §6). Sharing the service name would make them competing consumers,
     * each silently receiving about half of what it subscribed to.
     */
    public function consumerQueuePrefix(): string
    {
        $prefix = $this->config->get('abeon.events.consumer.queue_prefix');

        if (is_string($prefix) && $prefix !== '') {
            return $prefix;
        }

        $orgId = $this->instanceOrgId();

        return $orgId === null ? $this->serviceName() : $this->serviceName().'-org'.$orgId;
    }

    /**
     * How long one handler may take before the consumer says so.
     * Not a limit — nothing is interrupted. See docs/notes/config.md.
     */
    public function consumerSlowHandlerSeconds(): float
    {
        return max(0.1, (float) $this->config->get('abeon.events.consumer.slow_handler_seconds', 5.0));
    }

    /**
     * @return list<string>
     */
    public function consumerSubscriptions(): array
    {
        $subs = $this->config->get('abeon.events.consumer.subscriptions', []);
        if (! is_array($subs)) {
            return [];
        }

        return array_values(array_filter($subs, 'is_string'));
    }

    public function consumerPrefetchCount(): int
    {
        return max(1, (int) $this->config->get('abeon.events.consumer.prefetch_count', 10));
    }

    /**
     * @return list<string>
     */
    public function healthChecks(): array
    {
        $checks = $this->config->get('abeon.health.checks', []);
        if (is_string($checks)) {
            $checks = array_filter(array_map('trim', explode(',', $checks)));
        }
        if (! is_array($checks)) {
            return [];
        }

        return array_values(array_filter($checks, 'is_string'));
    }

    public function correlationField(): string
    {
        return (string) $this->config->get('abeon.logging.correlation_field', 'correlation_id');
    }

    public function isProduction(): bool
    {
        return $this->config->get('app.env') === 'production';
    }

    /**
     * @return list<string>
     */
    public function corsAllowedOrigins(): array
    {
        $raw = $this->config->get('abeon.cors.allowed_origins', []);
        if (is_string($raw)) {
            $raw = array_map('trim', explode(',', $raw));
        }
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter(
            $raw,
            fn ($v) => is_string($v) && $v !== '',
        ));
    }

    /**
     * @return array<string, array{url: string}>
     */
    public function services(): array
    {
        $services = $this->config->get('abeon.services', []);

        return is_array($services) ? $services : [];
    }

    public function serviceUrl(string $name): string
    {
        $services = $this->services();
        if (! isset($services[$name]['url']) || ! is_string($services[$name]['url'])) {
            throw ContractViolationException::unknownService($name);
        }

        return $services[$name]['url'];
    }

    /**
     * Base address of this instance's object container, for public files (ADR-0034).
     * Required rather than defaulted — see docs/notes/config.md.
     */
    public function storagePublicBaseUrl(): string
    {
        $url = $this->config->get('abeon.storage.public_base_url');

        if (! is_string($url) || $url === '') {
            throw new \RuntimeException('abeon.storage.public_base_url is required to address public files (set ABEON_STORAGE_PUBLIC_BASE_URL)');
        }

        return $url;
    }

    /**
     * @return list<string>
     */
    public function declaredPermissions(): array
    {
        $perms = $this->config->get('abeon.permissions', []);
        if (! is_array($perms)) {
            return [];
        }

        return array_values(array_filter($perms, 'is_string'));
    }

    /**
     * @return array<string, mixed>
     */
    public function appDescriptor(): array
    {
        $descriptor = $this->config->get('abeon.app_descriptor', []);

        return is_array($descriptor) ? $descriptor : [];
    }
}
