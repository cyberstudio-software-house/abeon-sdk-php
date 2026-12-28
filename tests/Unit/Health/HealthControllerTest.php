<?php

declare(strict_types=1);

namespace Abeon\SDK\Tests\Unit\Health;

use Abeon\SDK\Health\Check;
use Abeon\SDK\Health\CheckResult;
use Abeon\SDK\Health\HealthController;
use Illuminate\Support\Facades\Log;
use Orchestra\Testbench\TestCase;

final class HealthControllerTest extends TestCase
{
    public function test_readiness_reports_status_per_check_without_error_details(): void
    {
        Log::spy();

        $response = (new HealthController([
            $this->check('db', CheckResult::down('SQLSTATE[HY000] [2002] db.internal:3306 refused')),
            $this->check('outbox_lag', CheckResult::degraded('3 outbox event(s) gave up')),
            $this->check('rabbitmq', CheckResult::ok(4)),
        ]))->readiness();

        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame([
            'status' => 'down',
            'checks' => ['db' => 'down', 'outbox_lag' => 'degraded', 'rabbitmq' => 'up'],
        ], $response->getData(true));
        $this->assertStringNotContainsString('SQLSTATE', (string) $response->getContent());

        Log::shouldHaveReceived('warning')->with('abeon.health.check-failed', \Mockery::on(
            fn (array $context): bool => $context['check'] === 'db' && str_contains($context['message'], 'SQLSTATE'),
        ))->once();
    }

    private function check(string $name, CheckResult $result): Check
    {
        return new class ($name, $result) implements Check {
            public function __construct(private readonly string $name, private readonly CheckResult $result)
            {
            }

            public function name(): string
            {
                return $this->name;
            }

            public function run(): CheckResult
            {
                return $this->result;
            }
        };
    }
}
