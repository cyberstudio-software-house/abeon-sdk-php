<?php

declare(strict_types=1);

namespace Abeon\SDK\Mcp;

/** How far a person let an agent go in one application (ADR-0046 §4). Ordered; absence means no access. */
enum AgentLevel: string
{
    case Read = 'read';
    case Write = 'write';
    case Publish = 'publish';

    public function rank(): int
    {
        return match ($this) {
            self::Read => 1,
            self::Write => 2,
            self::Publish => 3,
        };
    }

    public function covers(self $required): bool
    {
        return $this->rank() >= $required->rank();
    }

    public static function lowest(self $a, self $b): self
    {
        return $a->rank() <= $b->rank() ? $a : $b;
    }
}
