<?php

declare(strict_types=1);

namespace YourStoryz\Import;

use Throwable;
use YourStoryz\Api\ApiException;
use YourStoryz\Settings;
use YourStoryz\Source;
use YourStoryz\SourceSettings;
use YourStoryz\StoryCatalog;
use YourStoryz\Support\OptionLock;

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

    /**
     * The first run is one interval away, so saving settings or upgrading never starts an import right away.
     */
    public static function schedule(): void
    {
        $settings = new Settings;

        if ($settings->autoImport() && ! wp_next_scheduled(self::HOOK)) {
            $interval = $settings->importInterval();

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

        $lock = new OptionLock(self::LOCK, self::LOCK_TTL);

        if (! $lock->acquire()) {
            return $this->outcome(self::STATUS_LOCKED);
        }

        try {
            if (function_exists('wp_raise_memory_limit')) {
                wp_raise_memory_limit('admin');
            }

            if (function_exists('set_time_limit')) {
                @set_time_limit(0);
            }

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
            $lock->release();
        }
    }

    /**
     * @return array{status: string, result: ImportResult|null, message: string}
     */
    private function outcome(string $status, ?ImportResult $result = null, string $message = ''): array
    {
        return ['status' => $status, 'result' => $result, 'message' => $message];
    }
}
