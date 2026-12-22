<?php

/**
 * @license GNU General Public License version 2 or later
 */

namespace Joomla\CMS\RateLimit;

use Joomla\Database\DatabaseInterface;

\defined('_JEXEC') or die;

/** Shared by all workers that write to the same Joomla database. */
final class RateLimiter
{
    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /** The subject must be an opaque, application-scoped key. */
    public function consume(string $operation, string $subject, Window $window): bool
    {
        if ($operation === '' || $subject === '') {
            throw new \InvalidArgumentException('A quota requires an operation and a subject');
        }

        $db   = $this->db;
        $id   = hash('sha256', json_encode([$operation, $subject, $window->limit, $window->seconds, $window->rolling], JSON_THROW_ON_ERROR));
        $key  = $db->quote($id);
        $seed = "INSERT INTO #__rate_limit (bucket_id, stamps, expires_at) VALUES ($key, '[]', 0)";
        $seed .= match ($db->getServerType()) {
            'mysql'               => ' ON DUPLICATE KEY UPDATE bucket_id = bucket_id',
            'postgresql', 'pgsql' => ' ON CONFLICT (bucket_id) DO NOTHING',
            default               => throw new \RuntimeException('Unsupported database for rate limits'),
        };

        $db->transactionStart(true);

        try {
            $db->setQuery($seed)->execute();
            $stored = $db->setQuery("SELECT stamps FROM #__rate_limit WHERE bucket_id = $key FOR UPDATE")->loadResult();

            if (!\is_string($stored)) {
                throw new \RuntimeException('Missing quota row');
            }

            $now  = time();
            $next = $window->advance(json_decode($stored, true, 4, JSON_THROW_ON_ERROR), $now);

            if ($next !== null) {
                $value   = $db->quote(json_encode($next, JSON_THROW_ON_ERROR));
                $expires = max($next) + $window->seconds;
                $db->setQuery("UPDATE #__rate_limit SET stamps = $value, expires_at = $expires WHERE bucket_id = $key")->execute();
            }

            $db->transactionCommit(true);

            return $next !== null;
        } catch (\Throwable $e) {
            $db->transactionRollback(true);
            throw $e;
        }
    }

    public function prune(): void
    {
        $this->db->setQuery('DELETE FROM #__rate_limit WHERE expires_at < ' . time())->execute();
    }
}
