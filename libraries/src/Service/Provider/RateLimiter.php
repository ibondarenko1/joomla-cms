<?php

/**
 * @license GNU General Public License version 2 or later
 */

namespace Joomla\CMS\Service\Provider;

use Joomla\CMS\RateLimit\RateLimiter as Limiter;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

\defined('_JEXEC') or die;

final class RateLimiter implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->share(
            Limiter::class,
            static fn (Container $container) => new Limiter($container->get(DatabaseInterface::class)),
            true
        );
    }
}
