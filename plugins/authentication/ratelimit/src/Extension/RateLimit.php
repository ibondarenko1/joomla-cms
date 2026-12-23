<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Authentication.ratelimit
 *
 * @copyright   (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\Authentication\RateLimit\Extension;

use Joomla\CMS\Authentication\Authentication;
use Joomla\CMS\Event\User\AfterLoginEvent;
use Joomla\CMS\Event\User\AuthenticationEvent;
use Joomla\CMS\Event\User\LoginFailureEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\RateLimiter\RateLimiterFactoryInterface;
use Joomla\CMS\User\UserFactoryAwareTrait;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use Joomla\Utilities\IpHelper;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimit as Limit;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Limits how often a wrong password can be sent.
 *
 * @since  __DEPLOY_VERSION__
 */
final class RateLimit extends CMSPlugin implements SubscriberInterface
{
    use UserFactoryAwareTrait;

    /**
     * The type of an authentication response which was refused by this plugin.
     *
     * @var    string
     * @since  __DEPLOY_VERSION__
     */
    private const RESPONSE_TYPE = 'RateLimit';

    /**
     * The limiter which counted the current login, for the reset after a success.
     *
     * @var    ?LimiterInterface
     * @since  __DEPLOY_VERSION__
     */
    private ?LimiterInterface $accountLimiter = null;

    /**
     * Constructor.
     *
     * @param   RateLimiterFactoryInterface  $rateLimiterFactory  The factory for the limiters.
     * @param   array                        $config              An optional associative array of configuration settings.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function __construct(private readonly RateLimiterFactoryInterface $rateLimiterFactory, array $config = [])
    {
        parent::__construct($config);
    }

    /**
     * Returns an array of events this subscriber will listen to.
     *
     * @return  array
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function getSubscribedEvents(): array
    {
        return [
            // Before the plugins which check the password
            'onUserAuthenticate' => ['onUserAuthenticate', Priority::HIGH],
            'onUserLoginFailure' => 'onUserLoginFailure',
            'onUserAfterLogin'   => 'onUserAfterLogin',
        ];
    }

    /**
     * Refuse the login without a look at the password when there were too many failures.
     *
     * @param   AuthenticationEvent  $event  The event.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onUserAuthenticate(AuthenticationEvent $event): void
    {
        $credentials          = $event->getCredentials();
        $this->accountLimiter = null;

        // A login without a password, for example with the remember me cookie, guesses nothing
        if (empty($credentials['password'])) {
            return;
        }

        try {
            $limit = $this->getAddressLimiter()->consume(0);

            // Asking for no token is always accepted
            if ($limit->getRemainingTokens() > 0) {
                // Counted before the password check, so parallel requests can't get more attempts
                $limiter = $this->getAccountLimiter((string) ($credentials['username'] ?? ''));
                $limit   = $limiter->consume();

                if ($limit->isAccepted()) {
                    $this->accountLimiter = $limiter;

                    return;
                }
            }
        } catch (\Exception $e) {
            $this->logError($e);

            return;
        }

        $this->loadLanguage();

        $response                = $event->getAuthenticationResponse();
        $response->type          = self::RESPONSE_TYPE;
        $response->status        = Authentication::STATUS_FAILURE;
        $response->error_message = Text::plural('PLG_AUTHENTICATION_RATELIMIT_ERROR_TOO_MANY_ATTEMPTS_N', $this->getMinutes($limit));

        $event->stopPropagation();
    }

    /**
     * Count a wrong password for the network address.
     *
     * @param   LoginFailureEvent  $event  The event.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onUserLoginFailure(LoginFailureEvent $event): void
    {
        $response = $event->getAuthenticationResponse();

        if (
            empty($response['password'])
            || $response['type'] === self::RESPONSE_TYPE
            || $response['status'] === Authentication::STATUS_SUCCESS
        ) {
            return;
        }

        try {
            $this->getAddressLimiter()->consume();
        } catch (\Exception $e) {
            $this->logError($e);
        }
    }

    /**
     * Forget the failures for the account after a login with the right password.
     *
     * @param   AfterLoginEvent  $event  The event.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onUserAfterLogin(AfterLoginEvent $event): void
    {
        try {
            $this->accountLimiter?->reset();
        } catch (\Exception $e) {
            $this->logError($e);
        }

        $this->accountLimiter = null;
    }

    /**
     * Get the limiter for one account from one network address.
     *
     * The address is part of the source, so nobody can lock out the owner of an account from somewhere else.
     *
     * @param   string  $username  The username from the login form.
     *
     * @return  LimiterInterface
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getAccountLimiter(string $username): LimiterInterface
    {
        // The database can find the same account for different spellings of the username
        $userId  = (int) $this->getUserFactory()->loadUserByUsername($username)->id;
        $account = $userId ? 'id:' . $userId : 'name:' . mb_strtolower($username);

        return $this->createLimiter('account', $this->getNetwork() . '|' . $account, (int) $this->params->get('account_limit', 5));
    }

    /**
     * Get the limiter for all accounts from one network address.
     *
     * @return  LimiterInterface
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getAddressLimiter(): LimiterInterface
    {
        return $this->createLimiter('address', $this->getNetwork(), (int) $this->params->get('address_limit', 25));
    }

    /**
     * Create a limiter with the interval from the plugin options.
     *
     * @param   string  $name    The name of the limiter.
     * @param   string  $source  Who is limited.
     * @param   int     $limit   The number of attempts.
     *
     * @return  LimiterInterface
     *
     * @since   __DEPLOY_VERSION__
     */
    private function createLimiter(string $name, string $source, int $limit): LimiterInterface
    {
        return $this->rateLimiterFactory->createRateLimiter('plg_authentication_ratelimit.' . $name, $source, [
            'policy'   => 'sliding_window',
            'limit'    => max(1, $limit),
            'interval' => max(1, (int) $this->params->get('interval', 15)) . ' minutes',
        ]);
    }

    /**
     * Get the address of the client. For IPv6 this is the /64 network, because one client can use all of it.
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getNetwork(): string
    {
        $ip     = IpHelper::getIp();
        $packed = @inet_pton($ip);

        if ($packed === false) {
            return $ip;
        }

        // An IPv4 address which is written as an IPv6 address
        if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff") && \strlen($packed) === 16) {
            $packed = substr($packed, 12);
        }

        return \strlen($packed) === 16 ? inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64' : inet_ntop($packed);
    }

    /**
     * Get the number of minutes until the next attempt.
     *
     * @param   Limit  $limit  The result of the limiter.
     *
     * @return  int
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getMinutes(Limit $limit): int
    {
        // Symfony rounds the time up to the next second, which must not add a minute here
        return max(1, (int) ceil(($limit->getRetryAfter()->getTimestamp() - time() - 1) / 60));
    }

    /**
     * Log that the limits do not work. The login goes on, otherwise nobody could log in to repair the site.
     *
     * @param   \Exception  $e  The error.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function logError(\Exception $e): void
    {
        Log::add('The login rate limit does not work: ' . $e->getMessage(), Log::ERROR, 'system');
    }
}
