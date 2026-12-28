<?php

declare(strict_types=1);

namespace Abeon\SDK\Panel;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class AppNotEntitled extends HttpException
{
    public function __construct(public readonly string $app)
    {
        parent::__construct(403, 'You are not entitled to this application.');
    }
}
