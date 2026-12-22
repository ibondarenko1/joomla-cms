<?php

/**
 * @license GNU General Public License version 2 or later
 */

namespace Joomla\Tests\Unit\Libraries\Cms\RateLimit;

use Joomla\CMS\RateLimit\Window;
use PHPUnit\Framework\TestCase;

final class WindowTest extends TestCase
{
    public function testCalendarAndExactRollingIntervals(): void
    {
        $fixed   = new Window(3, 60);
        $rolling = new Window(3, 60, true);

        self::assertNull($fixed->advance([1, 2, 3], 59));
        self::assertSame([60], $fixed->advance([1, 2, 3], 60));
        self::assertNull($rolling->advance([1, 2, 3], 60));
        self::assertSame([2, 3, 61], $rolling->advance([1, 2, 3], 61));
        self::assertSame([124], $rolling->advance([62, 63, 64], 124));
    }

    public function testSimultaneousEventsConsumeSeparateSlots(): void
    {
        $rule = new Window(2, 60, true);
        self::assertSame([13, 13], $rule->advance([13], 13));
        self::assertNull($rule->advance([13, 13], 13));
    }

    public function testInvalidInterval(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Window(3, 0);
    }

    public function testInvalidState(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        (new Window(1, 1))->advance(['wrong'], 100);
    }
}
