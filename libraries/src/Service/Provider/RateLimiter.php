<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\Service\Provider;

use Joomla\CMS\RateLimiter\DatabaseStorage;
use Joomla\CMS\RateLimiter\LockFactory;
use Joomla\CMS\RateLimiter\RateLimiterFactory;
use Joomla\CMS\RateLimiter\RateLimiterFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Symfony\Component\Lock\Exception\InvalidArgumentException;
use Symfony\Component\Lock\Store\FlockStore;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Service provider for the rate limiter dependency
 *
 * @since  __DEPLOY_VERSION__
 */
class RateLimiter implements ServiceProviderInterface
{
    /**
     * Registers the service provider with a DI container.
     *
     * @param   Container  $container  The DI container.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function register(Container $container)
    {
        $container->alias(RateLimiterFactory::class, RateLimiterFactoryInterface::class)
            ->share(
                RateLimiterFactoryInterface::class,
                function (Container $container) {
                    $config = $container->get('config');

                    try {
                        $path = (string) $config->get('tmp_path');

                        // Without a path the store uses the temporary directory of the system
                        $lockFactory = new LockFactory(new FlockStore(is_writable($path) ? $path : null));
                    } catch (InvalidArgumentException) {
                        // The limits still work without a lock, but parallel requests can get a few more attempts
                        $lockFactory = null;
                    }

                    return new RateLimiterFactory(
                        new DatabaseStorage($container->get(DatabaseInterface::class)),
                        $lockFactory,
                        (string) $config->get('secret')
                    );
                },
                true
            );
    }
}
