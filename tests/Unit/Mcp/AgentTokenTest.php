<?php

declare(strict_types=1);

namespace Abeon\SDK\Tests\Unit\Mcp;

use Abeon\SDK\Exceptions\AuthException;
use Abeon\SDK\Mcp\AgentLevel;
use Abeon\SDK\Mcp\AgentToken;
use PHPUnit\Framework\TestCase;

final class AgentTokenTest extends TestCase
{
    private const CLAIMS = ['sub' => '7', 'org_id' => 2, 'client_id' => 'https://client.test/c.json', 'connection' => 'c-1', 'exp' => 2_000_000_000];

    public function test_levels_are_ordered(): void
    {
        $this->assertTrue(AgentLevel::Publish->covers(AgentLevel::Read));
        $this->assertTrue(AgentLevel::Write->covers(AgentLevel::Write));
        $this->assertFalse(AgentLevel::Read->covers(AgentLevel::Write));
        $this->assertSame(AgentLevel::Read, AgentLevel::lowest(AgentLevel::Publish, AgentLevel::Read));
    }

    public function test_an_unknown_level_gives_no_access(): void
    {
        $token = AgentToken::fromClaims([...self::CLAIMS, 'level' => 'root', 'levels' => ['cms' => 'root', 'crm' => 'read', 'pm' => 3]]);

        $this->assertNull($token->level);
        $this->assertSame(['crm' => AgentLevel::Read], $token->levels);
    }

    public function test_every_identifying_claim_is_required(): void
    {
        foreach (['sub', 'org_id', 'client_id', 'connection'] as $claim) {
            try {
                AgentToken::fromClaims(array_diff_key(self::CLAIMS, [$claim => true]));
                $this->fail("{$claim} was not required");
            } catch (AuthException $e) {
                $this->assertStringContainsString($claim, $e->getMessage());
            }
        }
    }
}
