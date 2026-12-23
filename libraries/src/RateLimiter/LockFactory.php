<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\RateLimiter;

use Symfony\Component\Lock\LockFactory as SymfonyLockFactory;
use Symfony\Component\Lock\SharedLockInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Creates the locks for the rate limiters out of a fixed number of names.
 *
 * The file store of Symfony keeps one file for each name. The names contain request data, such as the
 * username of a failed login, so without this a client could fill the disk with files.
 *
 * @since  __DEPLOY_VERSION__
 */
class LockFactory extends SymfonyLockFactory
{
    /**
     * Create a lock for a resource.
     *
     * @param   string  $resource     The resource to lock.
     * @param   ?float  $ttl          Maximum expected lock duration in seconds.
     * @param   bool    $autoRelease  Whether to automatically release the lock or not when the lock instance is destroyed.
     *
     * @return  SharedLockInterface
     *
     * @since   __DEPLOY_VERSION__
     */
    public function createLock(string $resource, ?float $ttl = 300.0, bool $autoRelease = true): SharedLockInterface
    {
        return parent::createLock('rate-limiter-' . substr(hash('sha256', $resource), 0, 2), $ttl, $autoRelease);
    }
}
