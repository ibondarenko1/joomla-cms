<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  RateLimiter
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\RateLimiter;

use Joomla\CMS\RateLimiter\LockFactory;
use Joomla\CMS\RateLimiter\RateLimiterFactory;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\Lock\PersistingStoreInterface;
use Symfony\Component\RateLimiter\LimiterStateInterface;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\RateLimiter\Storage\StorageInterface;

/**
 * Test class for \Joomla\CMS\RateLimiter\RateLimiterFactory
 *
 * @package     Joomla.UnitTest
 * @subpackage  RateLimiter
 *
 * @since       __DEPLOY_VERSION__
 */
class RateLimiterFactoryTest extends UnitTestCase
{
    /**
     * The limit for the tests
     *
     * @var    array
     * @since  __DEPLOY_VERSION__
     */
    private const LIMIT = ['policy' => 'sliding_window', 'limit' => 2, 'interval' => '1 minute'];

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('Actions and sources have their own counters')]
    public function testSeparateCounters()
    {
        $factory = new RateLimiterFactory(new InMemoryStorage(), null, 'secret');

        $this->assertSame(1, $factory->createRateLimiter('search', 'a', self::LIMIT)->consume()->getRemainingTokens());
        $this->assertSame(0, $factory->createRateLimiter('search', 'a', self::LIMIT)->consume()->getRemainingTokens());
        $this->assertFalse($factory->createRateLimiter('search', 'a', self::LIMIT)->consume()->isAccepted());
        $this->assertTrue($factory->createRateLimiter('search', 'b', self::LIMIT)->consume()->isAccepted());
        $this->assertTrue($factory->createRateLimiter('contact', 'a', self::LIMIT)->consume()->isAccepted());
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('The storage gets a hash of the source which depends on the secret')]
    public function testSourceIsHashed()
    {
        $ids     = [];
        $storage = $this->createStub(StorageInterface::class);
        $storage->method('save')->willReturnCallback(function (LimiterStateInterface $state) use (&$ids) {
            $ids[] = $state->getId();
        });

        (new RateLimiterFactory($storage, null, 'one'))->createRateLimiter('search', '192.0.2.1', self::LIMIT)->consume();
        (new RateLimiterFactory($storage, null, 'two'))->createRateLimiter('search', '192.0.2.1', self::LIMIT)->consume();

        $this->assertSame('search-' . hash_hmac('sha256', '192.0.2.1', 'one'), $ids[0]);
        $this->assertNotSame($ids[0], $ids[1]);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('The number of different locks is limited')]
    public function testNumberOfLocks()
    {
        $keys  = [];
        $store = $this->createStub(PersistingStoreInterface::class);
        $store->method('save')->willReturnCallback(function ($key) use (&$keys) {
            $keys[(string) $key] = true;
        });

        $factory = new LockFactory($store);

        for ($i = 0; $i < 5000; $i++) {
            $factory->createLock('name-' . $i, null)->acquire();
        }

        $this->assertCount(256, $keys);
    }
}
