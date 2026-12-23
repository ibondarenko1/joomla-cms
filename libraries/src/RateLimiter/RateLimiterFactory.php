<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\RateLimiter;

use Symfony\Component\Lock\LockFactory;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory as SymfonyRateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\StorageInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Creates Symfony rate limiters which share one storage and one lock.
 *
 * @since  __DEPLOY_VERSION__
 */
class RateLimiterFactory implements RateLimiterFactoryInterface
{
    /**
     * Constructor.
     *
     * @param   StorageInterface  $storage      The storage for the counters.
     * @param   ?LockFactory      $lockFactory  The lock which makes parallel requests count one after the other.
     * @param   string            $secret       The key for hashing the sources.
     *
     * @since   __DEPLOY_VERSION__
     */
    public function __construct(
        private readonly StorageInterface $storage,
        private readonly ?LockFactory $lockFactory,
        #[\SensitiveParameter]
        private readonly string $secret
    ) {
    }

    /**
     * Get the limiter which counts one action for one source.
     *
     * @param   string  $name    The unique name of the action, for example "com_example.search".
     * @param   string  $source  Who is limited, for example an IP address or a user id. It is stored as a keyed hash only.
     * @param   array   $config  The limit in the format of the Symfony Rate Limiter,
     *                           for example ['policy' => 'sliding_window', 'limit' => 5, 'interval' => '15 minutes'].
     *
     * @return  LimiterInterface
     *
     * @since   __DEPLOY_VERSION__
     */
    public function createRateLimiter(string $name, string $source, array $config): LimiterInterface
    {
        $factory = new SymfonyRateLimiterFactory(['id' => $name] + $config, $this->storage, $this->lockFactory);

        return $factory->create(hash_hmac('sha256', $source, $this->secret));
    }
}
