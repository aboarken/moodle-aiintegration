<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_aiintegration\ratelimit;

/**
 * Fixed-window rate limiter on Moodle's cache API.
 *
 * The counter is read and written without a lock, so under heavy concurrency a few requests more than
 * the limit can pass. That is acceptable for abuse protection and avoids a database write per request.
 *
 * @package    local_aiintegration
 * @copyright  2026 Moodle AI Integration contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class limiter {
    /** @var int Length of a window in seconds. */
    public const WINDOW = 60;

    /**
     * Count one request against a bucket.
     *
     * @param string $bucket What is being limited, for example "token:12".
     * @param int $limit Requests allowed per window. Zero or less disables the limit.
     * @param int|null $now Current time, for tests.
     * @return int Zero when the request is allowed, otherwise the number of seconds to wait.
     */
    public static function hit(string $bucket, int $limit, ?int $now = null): int {
        if ($limit <= 0) {
            return 0;
        }
        $now = $now ?? time();
        $cache = \cache::make('local_aiintegration', 'ratelimit');
        $key = self::key($bucket, $now);
        $count = (int) $cache->get($key) + 1;
        $cache->set($key, $count);
        return $count > $limit ? self::retry_after($now) : 0;
    }

    /**
     * Check a bucket without counting a request.
     *
     * @param string $bucket What is being limited.
     * @param int $limit Requests allowed per window. Zero or less disables the limit.
     * @param int|null $now Current time, for tests.
     * @return int Zero when another request would be allowed, otherwise the number of seconds to wait.
     */
    public static function peek(string $bucket, int $limit, ?int $now = null): int {
        if ($limit <= 0) {
            return 0;
        }
        $now = $now ?? time();
        $count = (int) \cache::make('local_aiintegration', 'ratelimit')->get(self::key($bucket, $now));
        return $count >= $limit ? self::retry_after($now) : 0;
    }

    /**
     * Seconds until the current window ends.
     *
     * @param int $now Current time.
     * @return int
     */
    private static function retry_after(int $now): int {
        return self::WINDOW - ($now % self::WINDOW);
    }

    /**
     * Cache key of a bucket in the window containing a time.
     *
     * @param string $bucket What is being limited.
     * @param int $now Current time.
     * @return string
     */
    private static function key(string $bucket, int $now): string {
        return sha1($bucket) . '_' . intdiv($now, self::WINDOW);
    }
}
