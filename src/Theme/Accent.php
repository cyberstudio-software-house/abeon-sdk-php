<?php

declare(strict_types=1);

namespace Abeon\SDK\Theme;

/**
 * The accent palette of the chrome (ADR-0009 amendment, 2026-11-16). An organisation picks one
 * for everybody, a user may override it for themselves; only these names are accepted, because
 * each one is a tested set of tokens in `@abeon/ui`, never a free colour.
 */
final class Accent
{
    public const DEFAULT = 'cyberstudio';

    /** @var list<string> */
    public const NAMES = ['cyberstudio', 'light', 'graphite', 'contrast', 'indigo', 'violet'];

    /**
     * Retired names (2026-12-02) and their successors, so values stored before keep working.
     *
     * @var array<string, string>
     */
    public const LEGACY = ['blue' => 'cyberstudio', 'emerald' => 'cyberstudio', 'orange' => 'cyberstudio', 'rose' => 'violet'];

    public static function isKnown(mixed $value): bool
    {
        return is_string($value) && in_array($value, self::NAMES, true);
    }

    public static function normalize(mixed $value): ?string
    {
        if (self::isKnown($value)) {
            return $value;
        }

        return is_string($value) ? (self::LEGACY[$value] ?? null) : null;
    }
}
