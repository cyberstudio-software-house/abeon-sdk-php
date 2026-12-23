<?php

declare(strict_types=1);

namespace Abeon\SDK\Tests\Integration\Mcp;

use Abeon\SDK\AbeonServiceProvider;
use Abeon\SDK\Auth\JwksClient;
use Abeon\SDK\Auth\JwtValidator;
use Abeon\SDK\Http\ProblemDetailsRenderer;
use Abeon\SDK\Mcp\AgentLevel;
use Abeon\SDK\Mcp\AgentToken;
use Abeon\SDK\Mcp\AgentTool;
use Firebase\JWT\JWT;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\McpServiceProvider;
use Laravel\Mcp\Server\Registrar;
use Orchestra\Testbench\TestCase;

final class AgentToolTest extends TestCase
{
    private static string $pem = '';

    /** @var array<string, string> */
    private static array $jwk = [];

    protected function getPackageProviders($app): array
    {
        return [AbeonServiceProvider::class, McpServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $setting = static fn (string $name, string $default): string => (string) (getenv('ABEON_TEST_DB_'.$name) ?: $default);
        $app['config']->set('database.default', 'mariadb');
        $app['config']->set('database.connections.mariadb', [
            'driver' => 'mariadb', 'host' => $setting('HOST', '127.0.0.1'), 'port' => $setting('PORT', '3306'),
            'database' => $setting('DATABASE', 'abeon_sdk_test'), 'username' => $setting('USERNAME', 'abeon_sdk'), 'password' => $setting('PASSWORD', 'abeon_sdk'),
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true, 'timezone' => '+00:00',
        ]);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('abeon.service.name', 'cms');
        $app['config']->set('abeon.service.org_id', 2);
        $app['config']->set('abeon.mcp.calls_per_minute', 5);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->app['db']->connection()->getSchemaBuilder()->dropAllTables();
        $this->loadMigrationsFrom(__DIR__.'/../../../database/audit-migrations');
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (self::$pem === '') {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($key, self::$pem);
            $rsa = openssl_pkey_get_details($key)['rsa'];
            $b64 = static fn (string $b): string => rtrim(strtr(base64_encode($b), '+/', '-_'), '=');
            self::$jwk = ['kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => 'k', 'n' => $b64($rsa['n']), 'e' => $b64($rsa['e']), JwtValidator::JWK_OWNER => 'abeon-auth'];
        }

        $jwks = $this->createMock(JwksClient::class);
        $jwks->method('findKey')->willReturn(self::$jwk);
        $this->app->instance(JwksClient::class, $jwks);
        ProblemDetailsRenderer::register(new Exceptions($this->app->make(ExceptionHandler::class)));

        $this->app->make(Registrar::class)->web('/mcp', ThingServer::class)->middleware('abeon.agent');
        Route::get('/panel', fn () => 'ok')->middleware('abeon.auth');
        Cache::flush();
    }

    public function test_only_a_token_for_this_application_and_organisation_opens_it(): void
    {
        $this->call_('things_read')->assertOk()->assertSee('things of 7');

        foreach ([
            'the gateway' => ['aud' => 'https://app.test/mcp'],
            'another application' => ['aud' => AgentToken::audience('crm', 2)],
            'another organisation' => ['aud' => AgentToken::audience('cms', 3), 'org_id' => 3],
            'a person' => ['aud' => 'abeon', 'type' => 'user'],
            'a person with this audience' => ['type' => 'user'],
        ] as $who => $claims) {
            $this->assertSame(401, $this->call_('things_read', $claims)->status(), $who);
        }

        $this->call_('things_read', ['org_id' => 3])->assertForbidden();
        $this->postJson('/mcp', [])->assertUnauthorized();
    }

    public function test_an_agent_token_never_opens_the_panel(): void
    {
        $this->getJson('/panel', ['Authorization' => 'Bearer '.$this->token([])])->assertUnauthorized();
        $this->getJson('/panel', ['Authorization' => 'Bearer '.$this->token(['aud' => 'abeon'])])->assertUnauthorized();
    }

    public function test_a_tool_needs_both_the_permission_and_the_level(): void
    {
        $this->assertSame(['things_read'], $this->tools(['level' => 'read']));
        $this->assertSame(['things_read', 'things_write'], $this->tools(['level' => 'publish']));
        $this->assertSame([], $this->tools(['level' => 'publish', 'permissions' => []]));

        $this->call_('things_write', ['level' => 'read'])->assertDontSee('written');
        $this->call_('things_read', ['level' => null])->assertForbidden();
    }

    public function test_every_call_is_recorded_with_the_person_and_the_agent(): void
    {
        $this->call_('things_read', arguments: ['q' => 'secret words'])->assertOk();

        $entry = DB::table('abeon_audit_log')->sole();
        $this->assertSame(['mcp.tool.called', 'things_read', '7', 'Anna'], [$entry->action, $entry->subject_id, $entry->actor_id, $entry->actor_name]);
        $this->assertSame(['site' => 4, 'client' => 'Claude Code', 'client_id' => 'https://client.test/c.json', 'connection' => 'c-1'], json_decode($entry->context, true));
        $this->assertStringNotContainsString('secret words', json_encode($entry));
    }

    public function test_calls_are_limited_per_connection(): void
    {
        foreach (range(1, 5) as $_) {
            $this->call_('things_read')->assertOk();
        }

        $this->call_('things_read')->assertStatus(429)->assertHeader('Retry-After');
        $this->call_('things_read', ['connection' => 'c-2'])->assertOk();
    }

    /** @return list<string> */
    private function tools(array $claims): array
    {
        return array_column((array) $this->rpc('tools/list', [], $claims)->assertOk()->json('result.tools'), 'name');
    }

    private function call_(string $tool, array $claims = [], array $arguments = []): TestResponse
    {
        return $this->rpc('tools/call', ['name' => $tool, 'arguments' => (object) $arguments], $claims);
    }

    private function rpc(string $method, array $params, array $claims): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params], ['Authorization' => 'Bearer '.$this->token($claims)]);
    }

    private function token(array $claims): string
    {
        return JWT::encode(array_filter([
            'iss' => 'abeon-auth', 'aud' => AgentToken::audience('cms', 2), 'type' => 'agent', 'sub' => '7', 'name' => 'Anna', 'email' => 'anna@acme.test',
            'org_id' => 2, 'client_id' => 'https://client.test/c.json', 'client_name' => 'Claude Code', 'connection' => 'c-1',
            'level' => 'read', 'permissions' => ['cms.things.read', 'cms.things.write'], 'iat' => time(), 'exp' => time() + 300, ...$claims,
        ], static fn ($v) => $v !== null), self::$pem, 'RS256', 'k');
    }
}

final class ThingServer extends Server
{
    protected array $tools = [ReadThings::class, WriteThings::class];
}

final class ReadThings extends AgentTool
{
    protected string $name = 'things_read';

    public function permission(): string
    {
        return 'cms.things.read';
    }

    public function level(): AgentLevel
    {
        return AgentLevel::Read;
    }

    protected function auditContext(Request $request): array
    {
        return ['site' => 4];
    }

    public function run(Request $request, \Abeon\SDK\Auth\AuthContext $auth): Response
    {
        return Response::text('things of '.$auth->user()?->id);
    }
}

final class WriteThings extends AgentTool
{
    protected string $name = 'things_write';

    public function permission(): string
    {
        return 'cms.things.write';
    }

    public function level(): AgentLevel
    {
        return AgentLevel::Write;
    }

    public function run(): Response
    {
        return Response::text('written');
    }
}
