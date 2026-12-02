<?php

declare(strict_types=1);

namespace YourStoryz\Import;

use Throwable;
use YourStoryz\Api\ApiException;
use YourStoryz\Settings;
use YourStoryz\Source;
use YourStoryz\SourceSettings;
use YourStoryz\StoryCatalog;

/**
 * Single entry point for imports: the cron event and the "Nu importeren" button both run through here,
 * so the lock and the token/source checks apply to both.
 */
final class ImportRunner
{
    public const HOOK = 'yourstoryz_import';

    public const LOCK = 'yourstoryz_import_lock';

    public const LOCK_TTL = 900;

    public const OPTION_LAST_IMPORT = 'yourstoryz_last_import';

    public const STATUS_DONE = 'done';

    public const STATUS_LOCKED = 'locked';

    public const STATUS_NO_TOKEN = 'no_token';

    public const STATUS_NO_SOURCE = 'no_source';

    public const STATUS_ERROR = 'error';

    public function __construct(
        private readonly Settings $settings,
        private readonly SourceSettings $source,
        private readonly StoryCatalog $catalog,
        private readonly Importer $importer = new Importer,
    ) {}

    public static function schedule(): void
    {
        $settings = new Settings;

        if ($settings->autoImport() && ! wp_next_scheduled(self::HOOK)) {
            $interval = $settings->importInterval();

            // The first run is one interval away, so saving settings or upgrading never starts an import right away.
            wp_schedule_event(time() + (int) (wp_get_schedules()[$interval]['interval'] ?? 0), $interval, self::HOOK);
        }
    }

    public static function reschedule(): void
    {
        self::unschedule();
        self::schedule();
    }

    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(self::HOOK);
    }

    /**
     * @return array{status: string, result: ImportResult|null, message: string}
     */
    public function run(): array
    {
        if (! $this->settings->hasToken()) {
            return $this->outcome(self::STATUS_NO_TOKEN);
        }

        $source = $this->source->source();

        if (! $source instanceof Source) {
            return $this->outcome(self::STATUS_NO_SOURCE);
        }

        if (! $this->acquireLock()) {
            return $this->outcome(self::STATUS_LOCKED);
        }

        try {
            if (function_exists('wp_raise_memory_limit')) {
                wp_raise_memory_limit('admin');
            }

            if (function_exists('set_time_limit')) {
                @set_time_limit(0);
            }

            // The catalog is cached for 10 minutes; an import must see the current API state, so drop the cache first.
            $this->catalog->refresh($source);
            $stories = $this->catalog->load($source)['stories'];

            $result = $this->importer->import($stories);
            update_option(self::OPTION_LAST_IMPORT, ['time' => time(), 'created' => $result->created, 'failed' => $result->failed], false);

            return $this->outcome(self::STATUS_DONE, $result);
        } catch (ApiException $exception) {
            return $this->outcome(self::STATUS_ERROR, null, $exception->userMessage());
        } catch (Throwable $throwable) {
            return $this->outcome(self::STATUS_ERROR, null, $throwable->getMessage());
        } finally {
            delete_option(self::LOCK);
        }
    }

    /**
     * Mirrors WP_Upgrader::create_lock(): INSERT IGNORE on the unique option_name is atomic, so only one request
     * inserts the row; it reports 0 affected rows when the lock exists. A lock older than LOCK_TTL belongs to a run
     * that died without releasing it: it is deleted and acquired once more, which is again a single winner.
     */
    private function acquireLock(bool $retry = true): bool
    {
        global $wpdb;

        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO `{$wpdb->options}` ( `option_name`, `option_value`, `autoload` ) VALUES (%s, %s, 'off') /* LOCK */",
            self::LOCK,
            time()
        ));

        if ($inserted) {
            return true;
        }

        // Read the row itself: the INSERT bypasses the object cache, so get_option() may still serve a cached "missing".
        $lockedAt = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM `{$wpdb->options}` WHERE option_name = %s",
            self::LOCK
        ));

        if (! $retry || $lockedAt === 0 || time() - $lockedAt < self::LOCK_TTL) {
            return false;
        }

        delete_option(self::LOCK);

        return $this->acquireLock(false);
    }

    /**
     * @return array{status: string, result: ImportResult|null, message: string}
     */
    private function outcome(string $status, ?ImportResult $result = null, string $message = ''): array
    {
        return ['status' => $status, 'result' => $result, 'message' => $message];
    }
}
