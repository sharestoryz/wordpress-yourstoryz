<?php

declare(strict_types=1);

namespace YourStoryz\Support;

/**
 * Mirrors WP_Upgrader::create_lock(): INSERT IGNORE on the unique option_name is atomic, so only one request inserts
 * the row; it reports 0 affected rows when the lock exists. add_option() is not used because the object cache can
 * report a missing row that exists. A lock older than the TTL belongs to a run that died without releasing it: it is
 * deleted only while it still holds the stale value that was read, so a request that lost the race cannot delete the
 * fresh lock of the winner, and is then inserted once more, which is again a single winner.
 */
final class OptionLock
{
    public function __construct(
        private readonly string $name,
        private readonly int $ttl,
    ) {}

    public function acquire(): bool
    {
        global $wpdb;

        if ($this->insert()) {
            return true;
        }

        $staleValue = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM `{$wpdb->options}` WHERE option_name = %s",
            $this->name
        ));
        $lockedAt = (int) $staleValue;

        if ($lockedAt === 0 || time() - $lockedAt < $this->ttl) {
            return false;
        }

        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM `{$wpdb->options}` WHERE option_name = %s AND option_value = %s",
            $this->name,
            $staleValue
        ));

        return (bool) $deleted && $this->insert();
    }

    public function release(): void
    {
        delete_option($this->name);
    }

    private function insert(): bool
    {
        global $wpdb;

        return (bool) $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO `{$wpdb->options}` ( `option_name`, `option_value`, `autoload` ) VALUES (%s, %s, 'off') /* LOCK */",
            $this->name,
            time()
        ));
    }
}
