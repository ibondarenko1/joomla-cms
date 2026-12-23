<?php

/**
 * @package     Joomla.IntegrationTest
 * @subpackage  RateLimiter
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Integration\Libraries\Cms\RateLimiter;

use Joomla\CMS\RateLimiter\DatabaseStorage;
use Joomla\CMS\RateLimiter\LockFactory;
use Joomla\CMS\RateLimiter\RateLimiterFactory;
use Joomla\Tests\Integration\DBTestInterface;
use Joomla\Tests\Integration\DBTestTrait;
use Joomla\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Component\RateLimiter\Policy\SlidingWindow;

/**
 * Test class for \Joomla\CMS\RateLimiter\DatabaseStorage
 *
 * @package     Joomla.IntegrationTest
 * @subpackage  RateLimiter
 *
 * @since       __DEPLOY_VERSION__
 */
class DatabaseStorageTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    /**
     * @var    DatabaseStorage
     * @since  __DEPLOY_VERSION__
     */
    private DatabaseStorage $storage;

    /**
     * Setup
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function setUp(): void
    {
        parent::setUp();

        $db = $this->getDBDriver();
        $db->truncateTable('#__rate_limits');

        // Without random deletes of expired rows
        $this->storage = new DatabaseStorage($db, PHP_INT_MAX);
    }

    /**
     * Retrieve a list of schemas to load for this testcase
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public function getSchemasToLoad(): array
    {
        return ['ratelimits.sql'];
    }

    /**
     * @param   array  $config  The limit
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('All policies of Symfony count in the database until the limit is reached')]
    #[DataProvider('dataPolicies')]
    public function testPolicies(array $config)
    {
        for ($i = 0; $i < 3; $i++) {
            $this->assertTrue($this->getFactory()->createRateLimiter('test', 'a', $config)->consume()->isAccepted());
        }

        $this->assertFalse($this->getFactory()->createRateLimiter('test', 'a', $config)->consume()->isAccepted());
        $this->assertTrue($this->getFactory()->createRateLimiter('test', 'b', $config)->consume()->isAccepted());
        $this->assertTrue($this->getFactory()->createRateLimiter('other', 'a', $config)->consume()->isAccepted());

        $this->getFactory()->createRateLimiter('test', 'a', $config)->reset();

        $this->assertTrue($this->getFactory()->createRateLimiter('test', 'a', $config)->consume()->isAccepted());
    }

    /**
     * The limits for the test above
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function dataPolicies(): array
    {
        return [
            'sliding_window' => [['policy' => 'sliding_window', 'limit' => 3, 'interval' => '1 hour']],
            'fixed_window'   => [['policy' => 'fixed_window', 'limit' => 3, 'interval' => '1 hour']],
            'token_bucket'   => [['policy' => 'token_bucket', 'limit' => 3, 'rate' => ['interval' => '1 hour']]],
        ];
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('The source is not stored')]
    public function testSourceIsNotStored()
    {
        $this->getFactory()->createRateLimiter('test', '192.0.2.1', ['policy' => 'sliding_window', 'limit' => 3, 'interval' => '1 hour'])->consume();

        $db  = $this->getDBDriver();
        $row = $db->setQuery($db->createQuery()->select('*')->from('#__rate_limits'))->loadObject();

        $this->assertStringNotContainsString('192.0.2.1', $row->id . base64_decode($row->state));
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('Expired states are ignored and can be deleted')]
    public function testExpired()
    {
        $this->storage->save(new SlidingWindow('old', 60));
        $this->storage->save(new SlidingWindow('new', 60));

        $db = $this->getDBDriver();
        $db->setQuery('UPDATE ' . $db->quoteName('#__rate_limits') . ' SET ' . $db->quoteName('expires') . ' = ' . time()
            . ' WHERE ' . $db->quoteName('id') . ' = ' . $db->quote(hash('sha256', 'old')))->execute();

        $this->assertNull($this->storage->fetch('old'));
        $this->assertInstanceOf(SlidingWindow::class, $this->storage->fetch('new'));

        $this->storage->deleteExpired();

        $this->assertEquals(1, $db->setQuery($db->createQuery()->select('COUNT(*)')->from('#__rate_limits'))->loadResult());
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('Only the states of the limiters are read from the database')]
    public function testOtherClassesAreNotCreated()
    {
        $this->storage->save(new SlidingWindow('test', 60));

        $db = $this->getDBDriver();
        $db->setQuery('UPDATE ' . $db->quoteName('#__rate_limits') . ' SET ' . $db->quoteName('state') . ' = ' . $db->quote(base64_encode(serialize(new \ArrayObject()))))->execute();

        $this->assertNull($this->storage->fetch('test'));
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('Parallel requests do not get more attempts than the limit')]
    public function testParallelRequests()
    {
        if (!\function_exists('pcntl_fork')) {
            $this->markTestSkipped('The pcntl extension is not available.');
        }

        $file     = tempnam(sys_get_temp_dir(), 'ratelimit');
        $children = [];

        // The processes can't share a connection, each one opens its own
        $this->getDBDriver()->disconnect();

        for ($i = 0; $i < 8; $i++) {
            $pid = pcntl_fork();

            if ($pid === 0) {
                $limiter = $this->getFactory()
                    ->createRateLimiter('test', 'a', ['policy' => 'sliding_window', 'limit' => 20, 'interval' => '1 hour']);

                for ($j = 0; $j < 10; $j++) {
                    if ($limiter->consume()->isAccepted()) {
                        file_put_contents($file, '.', FILE_APPEND);
                    }
                }

                // Without the output of PHPUnit at the end of the process
                posix_kill(getmypid(), SIGKILL);
            }

            $children[] = $pid;
        }

        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $accepted = filesize($file);
        unlink($file);

        $this->assertSame(20, $accepted);
    }

    /**
     * Get a factory as in a new request.
     *
     * @return  RateLimiterFactory
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getFactory(): RateLimiterFactory
    {
        return new RateLimiterFactory($this->storage, new LockFactory(new FlockStore()), 'secret');
    }
}
