<?php

declare(strict_types=1);

namespace Abeon\SDK\Mcp;

use Abeon\SDK\Audit\AuditLog;
use Illuminate\Container\Container;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use LogicException;

/**
 * A tool an application offers to agents (ADR-0046 §5). It names the permission and the level it needs;
 * both are checked when tools are listed and again on every call, and every call is recorded.
 *
 * Subclasses implement `run(...)`, whose dependencies are injected; the `Request` holds the arguments.
 * Requires `laravel/mcp` in the application.
 */
abstract class AgentTool extends Tool
{
    abstract public function permission(): string;

    abstract public function level(): AgentLevel;

    /**
     * What the audit log should say about this call, e.g. the site. Never content.
     *
     * @return array<string, scalar|null>
     */
    protected function auditContext(Request $request): array
    {
        return [];
    }

    final public function shouldRegister(): bool
    {
        $token = Container::getInstance()->make(AgentContext::class)->token();

        return $token?->level !== null
            && $token->level->covers($this->level())
            && $token->user->hasPermission($this->permission());
    }

    final public function handle(Request $request): Response|ResponseFactory
    {
        $container = Container::getInstance();
        $token = $container->make(AgentContext::class)->token();

        if ($token === null || ! $this->shouldRegister()) {
            return Response::error('Brak uprawnień do tego narzędzia.');
        }

        $container->make(AuditLog::class)->record('mcp.tool.called', 'mcp_tool', $this->name(), context: [
            ...$this->auditContext($request),
            'client' => $token->clientName,
            'client_id' => $token->clientId,
            'connection' => $token->connectionId,
        ]);

        $run = [$this, 'run'];

        if (! is_callable($run)) {
            throw new LogicException(static::class.' must define run().');
        }

        return $container->call($run, ['request' => $request]);
    }
}
