<?php

declare(strict_types=1);

namespace Abeon\SDK\Mcp;

/** Request-scoped: the agent behind the current call, or null when a person is calling. */
final class AgentContext
{
    private ?AgentToken $token = null;

    public function set(AgentToken $token): void
    {
        $this->token = $token;
    }

    public function token(): ?AgentToken
    {
        return $this->token;
    }
}
