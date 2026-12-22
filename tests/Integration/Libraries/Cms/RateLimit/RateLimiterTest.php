<?php

/**
 * @license GNU General Public License version 2 or later
 */

namespace Joomla\Tests\Integration\Libraries\Cms\RateLimit;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Event\Contact\ValidateContactEvent;
use Joomla\CMS\RateLimit\RateLimiter;
use Joomla\CMS\RateLimit\Window;
use Joomla\CMS\Service\Provider\RateLimiter as Provider;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Input\Input;
use Joomla\Plugin\System\ContactQuota\Extension\ContactQuota;
use Joomla\Registry\Registry;
use Joomla\Tests\Integration\DBTestInterface;
use Joomla\Tests\Integration\DBTestTrait;
use Joomla\Tests\Integration\IntegrationTestCase;

final class RateLimiterTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    public function getSchemasToLoad(): array
    {
        return ['ratelimit.sql'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->getDBDriver()->setQuery('DELETE FROM #__rate_limit')->execute();
    }

    public function testSharedServiceUsesOneBudgetAcrossInstances(): void
    {
        $db        = $this->getDBDriver();
        $container = new Container();
        $container->share(DatabaseInterface::class, $db);
        $container->registerServiceProvider(new Provider());
        $limiter = $container->get(RateLimiter::class);
        $window  = new Window(2, 60, true);

        self::assertSame($limiter, $container->get(RateLimiter::class));
        self::assertTrue($limiter->consume('form', 'a', $window));
        self::assertTrue((new RateLimiter($db))->consume('form', 'a', $window));
        self::assertFalse($limiter->consume('form', 'a', $window));
        self::assertTrue($limiter->consume('form', 'b', $window));
        self::assertTrue($limiter->consume('search', 'a', $window));
        self::assertSame(3, (int) $db->setQuery('SELECT COUNT(*) FROM #__rate_limit')->loadResult());
    }

    public function testOuterTransactionCanRollBackReservation(): void
    {
        $db      = $this->getDBDriver();
        $limiter = new RateLimiter($db);
        $rule    = new Window(1, 60, true);
        $db->transactionStart();

        try {
            self::assertTrue($limiter->consume('form', 'a', $rule));
            self::assertFalse($limiter->consume('form', 'a', $rule));
        } finally {
            $db->transactionRollback();
        }

        self::assertTrue($limiter->consume('form', 'a', $rule));
    }

    public function testPruneKeepsActiveReservations(): void
    {
        $db      = $this->getDBDriver();
        $limiter = new RateLimiter($db);
        $window  = new Window(1, 60, true);

        self::assertTrue($limiter->consume('form', 'expired', $window));
        $db->setQuery('UPDATE #__rate_limit SET expires_at = 1')->execute();
        self::assertTrue($limiter->consume('form', 'current', $window));
        $limiter->prune();

        self::assertSame(1, (int) $db->setQuery('SELECT COUNT(*) FROM #__rate_limit')->loadResult());
        self::assertFalse($limiter->consume('form', 'current', $window));
        self::assertTrue($limiter->consume('form', 'expired', $window));
    }

    public function testContactValidationReservesOnlyTheSelectedContactAndPeer(): void
    {
        $dispatcher = $this->contactDispatcher('192.0.2.1');
        self::assertSame([], $this->validateContact($dispatcher, 3));
        self::assertSame([], $this->validateContact($dispatcher, 4));
        $result = $this->validateContact($dispatcher, 3);
        self::assertCount(1, $result);
        self::assertInstanceOf(\RuntimeException::class, $result[0]);
        self::assertSame([], $this->validateContact($this->contactDispatcher('192.0.2.2'), 3));

        $rows = $this->getDBDriver()->setQuery('SELECT * FROM #__rate_limit')->loadAssocList();
        self::assertCount(3, $rows);
        self::assertStringNotContainsString('192.0.2.', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    public function testUnavailablePeerCannotCreateAnAnonymousBucket(): void
    {
        $result = $this->validateContact($this->contactDispatcher(''), 1);
        self::assertCount(1, $result);
        self::assertInstanceOf(\RuntimeException::class, $result[0]);
        self::assertSame(0, (int) $this->getDBDriver()->setQuery('SELECT COUNT(*) FROM #__rate_limit')->loadResult());
    }

    public function testOtherClientsDoNotConsumeAnyQuota(): void
    {
        $server = $_SERVER;

        try {
            $_SERVER['HTTP_HOST'] = 'example.org';
            $dispatcher           = $this->contactDispatcher('192.0.2.3', false);
            self::assertSame([], $this->validateContact($dispatcher, 1));
            self::assertSame(0, (int) $this->getDBDriver()->setQuery('SELECT COUNT(*) FROM #__rate_limit')->loadResult());
        } finally {
            Uri::reset();
            $_SERVER = $server;
        }
    }

    public function testReadErrorDoesNotCommitAnOuterTransaction(): void
    {
        $db      = $this->getDBDriver();
        $limiter = new RateLimiter($db);
        $window  = new Window(1, 60, true);

        $db->transactionStart();

        try {
            self::assertTrue($limiter->consume('form', 'a', $window));
            $db->setQuery("UPDATE #__rate_limit SET stamps = 'not-json'")->execute();

            try {
                $limiter->consume('form', 'a', $window);
                self::fail('Invalid state should reject a reservation');
            } catch (\JsonException) {
                self::assertSame('not-json', $db->setQuery('SELECT stamps FROM #__rate_limit')->loadResult());
            }
        } finally {
            $db->transactionRollback();
        }

        self::assertSame(0, (int) $db->setQuery('SELECT COUNT(*) FROM #__rate_limit')->loadResult());
    }

    private function contactDispatcher(string $peer, bool $site = true): Dispatcher
    {
        $input = new Input();
        $input->server->set('REMOTE_ADDR', $peer);
        $config = new Registry(['secret' => 'test-only', 'session' => false]);
        $app    = $site ? new SiteApplication($input, $config) : new AdministratorApplication($input, $config);
        $plugin = new ContactQuota(['type' => 'system', 'name' => 'contactquota', 'params' => '{"limit":1}']);
        $plugin->setApplication($app);
        $plugin->setLimiter(new RateLimiter($this->getDBDriver()));

        $dispatcher = new Dispatcher();
        $dispatcher->addSubscriber($plugin);

        return $dispatcher;
    }

    private function validateContact(Dispatcher $dispatcher, int $id): array
    {
        $event = new ValidateContactEvent('onValidateContact', ['subject' => (object) ['id' => $id], 'data' => []]);

        return $dispatcher->dispatch('onValidateContact', $event)->getArgument('result', []);
    }
}
