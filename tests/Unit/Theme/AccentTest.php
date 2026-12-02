<?php

declare(strict_types=1);

namespace Abeon\SDK\Tests\Unit\Theme;

use Abeon\SDK\DTO\Tenant;
use Abeon\SDK\Theme\Accent;
use PHPUnit\Framework\TestCase;

final class AccentTest extends TestCase
{
    public function test_the_palette_is_six_profiles_with_cyberstudio_as_default(): void
    {
        $this->assertSame(['cyberstudio', 'light', 'graphite', 'contrast', 'indigo', 'violet'], Accent::NAMES);
        $this->assertContains(Accent::DEFAULT, Accent::NAMES);
    }

    public function test_known_names_stay_and_retired_ones_map_to_their_successor(): void
    {
        foreach (Accent::NAMES as $name) {
            $this->assertSame($name, Accent::normalize($name));
        }

        $this->assertSame('cyberstudio', Accent::normalize('blue'));
        $this->assertSame('cyberstudio', Accent::normalize('emerald'));
        $this->assertSame('cyberstudio', Accent::normalize('orange'));
        $this->assertSame('violet', Accent::normalize('rose'));
    }

    public function test_retired_names_are_not_known_and_everything_else_is_refused(): void
    {
        $this->assertFalse(Accent::isKnown('rose'));

        foreach (['magenta', '', 'Violet', '#ff00ff', null, 3, ['violet']] as $value) {
            $this->assertNull(Accent::normalize($value));
        }
    }

    public function test_every_retired_name_maps_into_the_palette(): void
    {
        foreach (Accent::LEGACY as $retired => $successor) {
            $this->assertNotContains($retired, Accent::NAMES);
            $this->assertContains($successor, Accent::NAMES);
        }
    }

    public function test_a_tenant_reads_a_retired_accent_as_its_successor(): void
    {
        $this->assertSame('violet', Tenant::fromArray(['accent' => 'rose'])->accent);
        $this->assertSame('contrast', Tenant::fromArray(['accent' => 'contrast'])->accent);
        $this->assertNull(Tenant::fromArray(['accent' => 'magenta'])->accent);
        $this->assertNull(Tenant::fromArray([])->accent);
    }
}
