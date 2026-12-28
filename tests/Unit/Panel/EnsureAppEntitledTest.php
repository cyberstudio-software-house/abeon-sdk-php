<?php

declare(strict_types=1);

namespace Abeon\SDK\Tests\Unit\Panel;

use Abeon\SDK\Panel\AppNotEntitled;
use PHPUnit\Framework\TestCase;

final class EnsureAppEntitledTest extends TestCase
{
    public function test_the_refusal_names_the_application_and_answers_403(): void
    {
        $refusal = new AppNotEntitled('cms');

        $this->assertSame('cms', $refusal->app);
        $this->assertSame(403, $refusal->getStatusCode());
    }
}
