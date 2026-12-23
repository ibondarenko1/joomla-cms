<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\RateLimiter;

use Symfony\Component\RateLimiter\LimiterInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Interface defining a factory which can create Symfony rate limiters.
 *
 * @since  __DEPLOY_VERSION__
 */
interface RateLimiterFactoryInterface
{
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
    public function createRateLimiter(string $name, string $source, array $config): LimiterInterface;
}
