<?php

/**
 * @license GNU General Public License version 2 or later
 */

namespace Joomla\CMS\RateLimit;

\defined('_JEXEC') or die;

/** Integer-second windows. Only accepted events consume capacity. */
final readonly class Window
{
    public function __construct(
        public int $limit,
        public int $seconds,
        public bool $rolling = false
    ) {
        if ($limit < 1 || $limit > 1000 || $seconds < 1 || $seconds > 86400) {
            throw new \InvalidArgumentException('Invalid window bounds');
        }
    }

    /** Return the next state, or null when the operation should be refused. */
    public function advance(array $accepted, int $now): ?array
    {
        $start = $this->rolling ? $now - $this->seconds + 1 : $now - ($now % $this->seconds);
        $kept  = [];

        foreach ($accepted as $stamp) {
            if (!\is_int($stamp)) {
                throw new \UnexpectedValueException('Invalid quota timestamp');
            }

            if ($stamp >= $start) {
                $kept[] = $stamp;
            }
        }

        if (\count($kept) >= $this->limit) {
            return null;
        }

        $kept[] = $now;

        return $kept;
    }
}
