<?php

declare(strict_types=1);

namespace Abeon\SDK\Auth\Endpoints;

use Abeon\SDK\Theme\Accent;
use Abeon\SDK\Auth\AuthContext;
use Abeon\SDK\Exceptions\AuthException;
use Abeon\SDK\Exceptions\InvalidQueryException;
use Abeon\SDK\Http\ApiResponse;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Base implementation of `/api/v1/auth/me/preferences` per ADR-0009.
 *
 * Stored in `user_preferences.preferences` as a JSON blob keyed by
 * `(user_id, org_id)` — preferences are per user **per organisation** (ADR-0009
 * as amended by ADR-0016). The blob is a versioned object whose top-level keys
 * are namespaces — `chrome` is the namespace owned by the federated chrome.
 *
 * The organisation comes from the caller's token, so the URL is unchanged;
 * switching organisation (ADR-0017) simply makes the same request resolve to a
 * different row.
 *
 * `GET`  → returns the blob (with defaults synthesised if no row exists).
 * `PATCH` → deep-merges top-level keys with the incoming body and persists.
 *
 * Auth service owns this endpoint canonically. Other services do NOT read the
 * `user_preferences` table directly — they go through the REST API or call
 * `ServiceClient::service('auth')->get('/api/v1/auth/me/preferences')`.
 *
 * Requires `abeon.auth` middleware.
 */
class PreferencesController
{
    /**
     * Hard cap to prevent runaway blobs. ADR-0009 §Consequences.
     */
    private const MAX_BLOB_BYTES = 65_536;

    public const TABLE = 'user_preferences';

    public function __construct(
        private readonly AuthContext $authContext,
        private readonly ConnectionInterface $db,
    ) {
    }

    public function show(): JsonResponse
    {
        $user = $this->authContext->user();
        if ($user === null) {
            throw AuthException::unauthenticated();
        }

        return ApiResponse::data($this->read((int) $user->id, $this->requireOrgId()));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->authContext->user();
        if ($user === null) {
            throw AuthException::unauthenticated();
        }

        $incoming = $request->all();
        if (! is_array($incoming)) {
            $incoming = [];
        }

        $this->assertChromeKeysAreKnown($incoming);

        if (is_array($incoming['chrome'] ?? null) && isset($incoming['chrome']['accent'])) {
            $incoming['chrome']['accent'] = Accent::normalize($incoming['chrome']['accent']);
        }

        $orgId   = $this->requireOrgId();
        $current = $this->read((int) $user->id, $orgId);
        $merged  = $this->mergeTopLevel($current, $incoming);

        $encoded = json_encode($merged, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (strlen($encoded) > self::MAX_BLOB_BYTES) {
            throw AuthException::forbidden('Preferences blob exceeds maximum size');
        }

        $this->write((int) $user->id, $orgId, $encoded);

        return ApiResponse::data($merged);
    }

    /**
     * @return array<string, mixed>
     */
    public function read(int $userId, int $orgId): array
    {
        $row = $this->db->table(self::TABLE)
            ->where('user_id', $userId)
            ->where('org_id', $orgId)
            ->first();

        if ($row === null) {
            return self::defaults();
        }

        $raw     = is_object($row) ? ($row->preferences ?? null) : ($row['preferences'] ?? null);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($decoded)) {
            return self::defaults();
        }

        if (is_array($decoded['chrome'] ?? null) && isset($decoded['chrome']['accent'])) {
            $decoded['chrome']['accent'] = Accent::normalize($decoded['chrome']['accent']);
        }

        return $decoded;
    }

    private function write(int $userId, int $orgId, string $json): void
    {
        $now = (string) (new \DateTimeImmutable())->format('Y-m-d H:i:s');

        $existing = $this->db->table(self::TABLE)
            ->where('user_id', $userId)
            ->where('org_id', $orgId)
            ->exists();

        if ($existing) {
            $this->db->table(self::TABLE)
                ->where('user_id', $userId)
                ->where('org_id', $orgId)
                ->update([
                    'preferences' => $json,
                    'updated_at'  => $now,
                ]);
        } else {
            $this->db->table(self::TABLE)->insert([
                'user_id'     => $userId,
                'org_id'      => $orgId,
                'preferences' => $json,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        }
    }

    /**
     * Organisation of the caller, or refuse.
     *
     * Preferences are organisation-scoped, so writing without one would either
     * collide across organisations or silently create an unreachable row
     * (ADR-0018: a missing tenant is an error, never a wildcard).
     */
    private function requireOrgId(): int
    {
        $orgId = $this->authContext->orgId();

        if ($orgId === null) {
            throw AuthException::noOrganisation('Preferences are scoped to an organisation.');
        }

        return $orgId;
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'version' => 1,
            'chrome'  => [
                'pinned'           => [],
                'pinnedSections'   => [],
                'theme'            => 'system',
                'accent'           => null,
                'sidebarCollapsed' => false,
                'recents'          => [],
                'shortcuts'        => true,
                'nextUi'           => false,
            ],
        ];
    }

    /**
     * ADR-0009 §Validation: unknown top-level namespaces are accepted, because a future
     * application may add one — unknown keys *inside* `chrome` are rejected.
     *
     * Nothing enforced the second half, so `chrome.sidebarColapsed` was stored, echoed back as
     * saved, and never applied: the chrome reads the correct spelling and finds nothing. A
     * setting that silently does not work is worse than one that refuses.
     *
     * @param  array<string, mixed>  $incoming
     */
    private function assertChromeKeysAreKnown(array $incoming): void
    {
        $chrome = $incoming['chrome'] ?? null;

        if (! is_array($chrome)) {
            return;
        }

        $unknown = array_diff(array_keys($chrome), array_keys(self::defaults()['chrome']));

        if ($unknown !== []) {
            throw InvalidQueryException::withErrors([
                'chrome' => array_map(
                    static fn (string $key): string => "Unknown chrome preference: {$key}.",
                    array_values($unknown),
                ),
            ]);
        }

        foreach (['shortcuts', 'nextUi'] as $flag) {
            if (array_key_exists($flag, $chrome) && ! is_bool($chrome[$flag])) {
                throw InvalidQueryException::withErrors(["chrome.{$flag}" => ['Must be true or false.']]);
            }
        }

        // `null` means "as my organisation"; anything else must be a palette entry or a retired name.
        if (array_key_exists('accent', $chrome) && $chrome['accent'] !== null && Accent::normalize($chrome['accent']) === null) {
            throw InvalidQueryException::withErrors([
                'chrome.accent' => ['Unknown accent. Use one of: '.implode(', ', Accent::NAMES).'.'],
            ]);
        }
    }

    /**
     * Deep-merge two top-level keys only — `chrome.*` is replaced wholesale per
     * key, not merged recursively, to keep behaviour predictable for clients.
     *
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    private function mergeTopLevel(array $base, array $incoming): array
    {
        foreach ($incoming as $namespace => $value) {
            if (! is_string($namespace)) {
                continue;
            }
            if ($namespace === 'version') {
                continue; // version is owned by the server
            }
            if (is_array($value) && isset($base[$namespace]) && is_array($base[$namespace])) {
                $base[$namespace] = array_replace($base[$namespace], $value);
            } else {
                $base[$namespace] = $value;
            }
        }

        $base['version'] = 1;

        return $base;
    }
}
