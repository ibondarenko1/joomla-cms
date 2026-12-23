<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Authentication.ratelimit
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Plugin\Authentication\RateLimit;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Authentication\Authentication;
use Joomla\CMS\Authentication\AuthenticationResponse;
use Joomla\CMS\Event\User\AfterLoginEvent;
use Joomla\CMS\Event\User\AuthenticationEvent;
use Joomla\CMS\Event\User\LoginFailureEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\RateLimiter\RateLimiterFactory;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Event\Dispatcher;
use Joomla\Event\Priority;
use Joomla\Plugin\Authentication\RateLimit\Extension\RateLimit;
use Joomla\Tests\Unit\UnitTestCase;
use Joomla\Utilities\IpHelper;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\RateLimiter\Storage\StorageInterface;

/**
 * Test class for the login rate limit plugin
 *
 * @package     Joomla.UnitTest
 * @subpackage  Authentication.ratelimit
 *
 * @since       __DEPLOY_VERSION__
 */
#[TestDox('The login rate limit plugin')]
class RateLimitPluginTest extends UnitTestCase
{
    /**
     * The number of password checks
     *
     * @var    int
     * @since  __DEPLOY_VERSION__
     */
    private int $checks = 0;

    /**
     * The storage for the counters
     *
     * @var    StorageInterface
     * @since  __DEPLOY_VERSION__
     */
    private StorageInterface $storage;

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

        $this->storage = new InMemoryStorage();
        IpHelper::setIp('192.0.2.1');
    }

    /**
     * Cleanup
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        IpHelper::setIp(null);

        parent::tearDown();
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('refuses the login after too many wrong passwords, also with the right password')]
    public function testAccountLimit()
    {
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame('Joomla', $this->login('admin', 'wrong')->type);
        }

        $response = $this->login('admin', 'right');

        $this->assertSame('RateLimit', $response->type);
        $this->assertSame(Authentication::STATUS_FAILURE, $response->status);
        $this->assertNotEmpty($response->error_message);
        $this->assertSame(3, $this->checks);

        // Other accounts and other addresses are not affected
        $this->assertSame(Authentication::STATUS_SUCCESS, $this->login('editor', 'right')->status);
        IpHelper::setIp('192.0.2.2');
        $this->assertSame(Authentication::STATUS_SUCCESS, $this->login('admin', 'right')->status);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('counts from zero after a successful login')]
    public function testReset()
    {
        for ($i = 0; $i < 3; $i++) {
            $this->login('admin', 'wrong');
            $this->login('admin', 'wrong');
            $this->assertSame(Authentication::STATUS_SUCCESS, $this->login('admin', 'right')->status);
        }
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('counts different spellings of an account together')]
    public function testSpelling()
    {
        $this->login('admin', 'wrong');
        $this->login('Admin', 'wrong');
        $this->login('ádmin', 'wrong');

        $this->assertSame('RateLimit', $this->login('admin', 'right')->type);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('behaves the same for accounts which do not exist')]
    public function testUnknownAccount()
    {
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame('Joomla', $this->login('nobody', 'wrong')->type);
        }

        $this->assertSame('RateLimit', $this->login('Nobody', 'wrong')->type);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('refuses the login after too many wrong passwords for different accounts')]
    public function testAddressLimit()
    {
        for ($i = 0; $i < 10; $i++) {
            $this->assertSame('Joomla', $this->login('user' . $i, 'wrong')->type);
        }

        $this->assertSame('RateLimit', $this->login('admin', 'right')->type);
        $this->assertSame(10, $this->checks);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('does not count successful logins and refused logins for the address')]
    public function testAddressLimitCountsFailuresOnly()
    {
        for ($i = 0; $i < 20; $i++) {
            $this->assertSame(Authentication::STATUS_SUCCESS, $this->login('editor', 'right')->status);
            $this->login('admin', 'wrong');
        }

        $this->assertSame('Joomla', $this->login('nobody', 'wrong')->type);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('counts all addresses of an IPv6 network together')]
    public function testIpv6()
    {
        for ($i = 1; $i < 4; $i++) {
            IpHelper::setIp('2001:db8::' . $i);
            $this->login('admin', 'wrong');
        }

        IpHelper::setIp('2001:db8::9');
        $this->assertSame('RateLimit', $this->login('admin', 'right')->type);
        IpHelper::setIp('2001:db8:0:1::9');
        $this->assertSame(Authentication::STATUS_SUCCESS, $this->login('admin', 'right')->status);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('does not count IPv4 addresses together which are written as IPv6 addresses')]
    public function testMappedIpv4()
    {
        for ($i = 0; $i < 3; $i++) {
            IpHelper::setIp('::ffff:192.0.2.1');
            $this->login('admin', 'wrong');
        }

        IpHelper::setIp('::ffff:192.0.2.2');
        $this->assertSame(Authentication::STATUS_SUCCESS, $this->login('admin', 'right')->status);
        IpHelper::setIp('192.0.2.1');
        $this->assertSame('RateLimit', $this->login('admin', 'right')->type);
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('ignores logins without a password')]
    public function testNoPassword()
    {
        for ($i = 0; $i < 20; $i++) {
            $this->assertSame('Joomla', $this->login('', '')->type);
        }
    }

    /**
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[TestDox('does not stop the login when the storage does not work')]
    public function testStorageError()
    {
        $this->storage = $this->createStub(StorageInterface::class);
        $this->storage->method('fetch')->willThrowException(new \RuntimeException('Table does not exist'));

        $this->assertSame(Authentication::STATUS_FAILURE, $this->login('admin', 'wrong')->status);
        $this->assertSame(Authentication::STATUS_SUCCESS, $this->login('admin', 'right')->status);
    }

    /**
     * Do the same as CMSApplication::login() in a new request.
     *
     * @param   string  $username  The username
     * @param   string  $password  The password
     *
     * @return  AuthenticationResponse
     *
     * @since   __DEPLOY_VERSION__
     */
    private function login(string $username, string $password): AuthenticationResponse
    {
        $language = $this->createStub(Language::class);
        $language->method('load')->willReturn(true);
        $language->method('getPluralSuffixes')->willReturn(['OTHER']);
        $language->method('_')->willReturnArgument(0);
        Factory::$language = $language;

        $app = $this->createStub(CMSApplicationInterface::class);
        $app->method('getLanguage')->willReturn($language);

        $userFactory = $this->createStub(UserFactoryInterface::class);
        $userFactory->method('loadUserByUsername')->willReturnCallback(function ($username) {
            $user     = $this->createStub(User::class);
            $user->id = ['admin' => 1, 'Admin' => 1, 'ádmin' => 1, 'editor' => 2][$username] ?? 0;

            return $user;
        });

        $plugin = new RateLimit(
            new RateLimiterFactory($this->storage, null, 'secret'),
            ['params' => ['account_limit' => 3, 'address_limit' => 10, 'interval' => 15]]
        );
        $plugin->setApplication($app);
        $plugin->setUserFactory($userFactory);

        $dispatcher = new Dispatcher();
        $dispatcher->addListener('onUserAuthenticate', function (AuthenticationEvent $event) {
            $response         = $event->getAuthenticationResponse();
            $response->type   = 'Joomla';
            $response->status = $event->getCredentials()['password'] === 'right' ? Authentication::STATUS_SUCCESS : Authentication::STATUS_FAILURE;

            $this->checks++;
        }, Priority::NORMAL);
        $dispatcher->addSubscriber($plugin);

        $response = new AuthenticationResponse();
        $dispatcher->dispatch('onUserAuthenticate', new AuthenticationEvent('onUserAuthenticate', [
            'credentials' => ['username' => $username, 'password' => $password],
            'options'     => [],
            'subject'     => $response,
        ]));
        $response->username = $username;
        $response->password = $password;

        if ($response->status === Authentication::STATUS_SUCCESS) {
            $dispatcher->dispatch('onUserAfterLogin', new AfterLoginEvent('onUserAfterLogin', ['subject' => (array) $response, 'options' => []]));
        } else {
            $dispatcher->dispatch('onUserLoginFailure', new LoginFailureEvent('onUserLoginFailure', ['subject' => (array) $response, 'options' => []]));
        }

        return $response;
    }
}
