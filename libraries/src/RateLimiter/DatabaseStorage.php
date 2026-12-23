<?php

/**
 * Joomla! Content Management System
 *
 * @copyright  (C) 2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\CMS\RateLimiter;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Symfony\Component\RateLimiter\LimiterStateInterface;
use Symfony\Component\RateLimiter\Policy\SlidingWindow;
use Symfony\Component\RateLimiter\Policy\TokenBucket;
use Symfony\Component\RateLimiter\Policy\Window;
use Symfony\Component\RateLimiter\Storage\StorageInterface;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Stores the state of the Symfony rate limiters in the Joomla database.
 *
 * @since  __DEPLOY_VERSION__
 */
class DatabaseStorage implements StorageInterface
{
    /**
     * The classes a stored state can have.
     *
     * @var    string[]
     * @since  __DEPLOY_VERSION__
     */
    private const STATE_CLASSES = [SlidingWindow::class, TokenBucket::class, Window::class];

    /**
     * Constructor.
     *
     * @param   DatabaseInterface  $db             The database.
     * @param   int                $gcProbability  Expired states are deleted in one of this many calls of save().
     *
     * @since   __DEPLOY_VERSION__
     */
    public function __construct(private readonly DatabaseInterface $db, private readonly int $gcProbability = 100)
    {
    }

    /**
     * Store the state of a limiter.
     *
     * @param   LimiterStateInterface  $limiterState  The state.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function save(LimiterStateInterface $limiterState): void
    {
        $id      = $this->hash($limiterState->getId());
        $state   = base64_encode(serialize($limiterState));
        $expires = time() + ($limiterState->getExpirationTime() ?? 86400);

        $query = 'INSERT INTO ' . $this->db->quoteName('#__rate_limits')
            . ' (' . implode(', ', $this->db->quoteName(['id', 'state', 'expires'])) . ')'
            . ' VALUES (' . $this->db->quote($id) . ', ' . $this->db->quote($state) . ', ' . $expires . ')';

        // The query builder has no portable way to insert or update a row
        if ($this->db->getServerType() === 'postgresql') {
            $query .= ' ON CONFLICT (' . $this->db->quoteName('id') . ') DO UPDATE SET ';
        } else {
            $query .= ' ON DUPLICATE KEY UPDATE ';
        }

        $query .= $this->db->quoteName('state') . ' = ' . $this->db->quote($state)
            . ', ' . $this->db->quoteName('expires') . ' = ' . $expires;

        $this->db->setQuery($query)->execute();

        if (random_int(1, $this->gcProbability) === 1) {
            $this->deleteExpired();
        }
    }

    /**
     * Load the state of a limiter.
     *
     * @param   string  $limiterStateId  The id of the state.
     *
     * @return  ?LimiterStateInterface
     *
     * @since   __DEPLOY_VERSION__
     */
    public function fetch(string $limiterStateId): ?LimiterStateInterface
    {
        $id    = $this->hash($limiterStateId);
        $now   = time();
        $query = $this->db->createQuery()
            ->select($this->db->quoteName('state'))
            ->from($this->db->quoteName('#__rate_limits'))
            ->where($this->db->quoteName('id') . ' = :id')
            ->where($this->db->quoteName('expires') . ' > :now')
            ->bind(':id', $id)
            ->bind(':now', $now, ParameterType::INTEGER);

        $state = $this->db->setQuery($query)->loadResult();

        if ($state === null) {
            return null;
        }

        $state = unserialize(base64_decode($state), ['allowed_classes' => self::STATE_CLASSES]);

        return $state instanceof LimiterStateInterface ? $state : null;
    }

    /**
     * Delete the state of a limiter.
     *
     * @param   string  $limiterStateId  The id of the state.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function delete(string $limiterStateId): void
    {
        $id    = $this->hash($limiterStateId);
        $query = $this->db->createQuery()
            ->delete($this->db->quoteName('#__rate_limits'))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $id);

        $this->db->setQuery($query)->execute();
    }

    /**
     * Delete the states which do not limit anything any more.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function deleteExpired(): void
    {
        $now   = time();
        $query = $this->db->createQuery()
            ->delete($this->db->quoteName('#__rate_limits'))
            ->where($this->db->quoteName('expires') . ' <= :now')
            ->bind(':now', $now, ParameterType::INTEGER);

        $this->db->setQuery($query)->execute();
    }

    /**
     * Get the primary key for the id of a state.
     *
     * @param   string  $limiterStateId  The id of the state.
     *
     * @return  string
     *
     * @since   __DEPLOY_VERSION__
     */
    private function hash(string $limiterStateId): string
    {
        return hash('sha256', $limiterStateId);
    }
}
