<?php

declare(strict_types=1);

namespace Abeon\SDK\Mcp;

use Abeon\SDK\Auth\AuthContext;
use Abeon\SDK\Auth\BearerToken;
use Abeon\SDK\Auth\JwtValidator;
use Abeon\SDK\Config\AbeonConfig;
use Abeon\SDK\Exceptions\AuthException;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards an application's internal `/mcp` (`abeon.agent`). Accepts only an agent token issued for this
 * application of this organisation, so neither a panel session nor the gateway's own token opens it.
 */
final class AuthenticateAgent
{
    public function __construct(
        private readonly JwtValidator $validator,
        private readonly AuthContext $auth,
        private readonly AgentContext $agent,
        private readonly AbeonConfig $config,
        private readonly RateLimiter $limiter,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = BearerToken::from($request) ?? throw AuthException::unauthenticated();
        $orgId = $this->config->instanceOrgId() ?? throw AuthException::unauthenticated('This instance is not bound to an organisation, so it accepts no agents');

        $agent = $this->validator->decodeAgent($token, AgentToken::audience($this->config->serviceName(), $orgId));

        if ($agent->orgId !== $orgId) {
            throw AuthException::wrongOrganisation($agent->orgId, $orgId);
        }

        if ($agent->level === null) {
            throw AuthException::forbidden('The agent has no access to this application');
        }

        $key = 'abeon-agent:'.$agent->connectionId;

        if ($this->limiter->tooManyAttempts($key, $this->config->agentCallsPerMinute())) {
            return new JsonResponse(['error' => 'rate_limited'], 429, ['Retry-After' => (string) $this->limiter->availableIn($key)]);
        }

        $this->limiter->hit($key);
        $this->auth->set($agent->user);
        $this->agent->set($agent);

        return $next($request);
    }
}
