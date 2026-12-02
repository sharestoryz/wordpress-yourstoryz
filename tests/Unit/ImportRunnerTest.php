<?php

use Brain\Monkey\Functions;
use YourStoryz\Api\GatewayProvider;
use YourStoryz\Import\ImportRunner;
use YourStoryz\Settings;
use YourStoryz\SourceSettings;
use YourStoryz\StoryCatalog;

beforeEach(function () {
    $this->store = ['yourstoryz_token' => 'secret', 'yourstoryz_source' => ['company_id' => 116, 'department_id' => null]];
    $this->transients = [];
    $this->deletedTransients = [];

    Functions\when('get_option')->alias(fn ($key, $default = false) => $this->store[$key] ?? $default);
    Functions\when('wp_get_schedules')->justReturn([
        'hourly' => ['interval' => 3600],
        'twicedaily' => ['interval' => 43200],
        'daily' => ['interval' => 86400],
        'weekly' => ['interval' => 604800],
    ]);
    Functions\when('add_option')->alias(function ($key, $value) {
        if (array_key_exists($key, $this->store)) {
            return false;
        }

        $this->store[$key] = $value;

        return true;
    });
    Functions\when('update_option')->alias(function ($key, $value) {
        $this->store[$key] = $value;

        return true;
    });
    Functions\when('delete_option')->alias(function ($key) {
        unset($this->store[$key]);

        return true;
    });
    Functions\when('get_transient')->alias(fn ($key) => $this->transients[$key] ?? false);
    Functions\when('set_transient')->alias(function ($key, $value) {
        $this->transients[$key] = $value;

        return true;
    });
    Functions\when('delete_transient')->alias(function ($key) {
        $this->deletedTransients[] = $key;

        return true;
    });
    Functions\when('__')->returnArg(1);

    $this->lockQueries = [];

    // INSERT IGNORE semantics for the lock row: 1 affected row when inserted, 0 when the option already exists.
    $GLOBALS['wpdb'] = new class($this->store, $this->lockQueries)
    {
        public string $posts = 'wp_posts';

        public string $postmeta = 'wp_postmeta';

        public string $options = 'wp_options';

        private array $args = [];

        public function __construct(private array &$store, private array &$queries) {}

        public function prepare(string $query, ...$args): string
        {
            $this->args = $args;

            return $query;
        }

        public function query(string $query): int
        {
            $this->queries[] = $query;
            [$name, $value] = $this->args;

            if (str_starts_with($query, 'DELETE')) {
                if (! array_key_exists($name, $this->store) || (string) $this->store[$name] !== $value) {
                    return 0;
                }

                unset($this->store[$name]);

                return 1;
            }

            if (array_key_exists($name, $this->store)) {
                return 0;
            }

            $this->store[$name] = $value;

            return 1;
        }

        public function get_var(string $query): ?string
        {
            [$name] = $this->args;

            return isset($this->store[$name]) ? (string) $this->store[$name] : null;
        }

        public function get_results(string $query): array
        {
            return [];
        }
    };

    $settings = new Settings;
    $gateways = new GatewayProvider($settings);
    $this->runner = new ImportRunner($settings, new SourceSettings($gateways), new StoryCatalog($gateways));
});

afterEach(function () {
    unset($GLOBALS['wpdb']);
});

it('imports nothing without a token', function () {
    unset($this->store['yourstoryz_token']);

    expect($this->runner->run()['status'])->toBe(ImportRunner::STATUS_NO_TOKEN);
});

it('imports nothing without a source', function () {
    unset($this->store['yourstoryz_source']);

    expect($this->runner->run()['status'])->toBe(ImportRunner::STATUS_NO_SOURCE);
});

it('refuses to start while a fresh lock is held and leaves it alone', function () {
    $this->store[ImportRunner::LOCK] = time() - 60;
    $lockedAt = $this->store[ImportRunner::LOCK];

    expect($this->runner->run()['status'])->toBe(ImportRunner::STATUS_LOCKED)
        ->and($this->store[ImportRunner::LOCK])->toBe($lockedAt);
});

it('takes over a stale lock left behind by a dead run', function () {
    $this->store[ImportRunner::LOCK] = time() - ImportRunner::LOCK_TTL - 1;
    $this->transients['yourstoryz_stories_v2_'.substr(md5('secret'), 0, 8).'_116_0'] = [];

    expect($this->runner->run()['status'])->toBe(ImportRunner::STATUS_DONE)
        ->and($this->lockQueries)->toHaveCount(3)
        ->and($this->store)->not->toHaveKey(ImportRunner::LOCK);
});

it('takes over a stale lock even when get_option serves a cached miss', function () {
    $this->store[ImportRunner::LOCK] = time() - ImportRunner::LOCK_TTL - 1;
    $this->transients['yourstoryz_stories_v2_'.substr(md5('secret'), 0, 8).'_116_0'] = [];
    Functions\when('get_option')->alias(fn ($key, $default = false) => $key === ImportRunner::LOCK ? $default : ($this->store[$key] ?? $default));

    expect($this->runner->run()['status'])->toBe(ImportRunner::STATUS_DONE)
        ->and($this->lockQueries)->toHaveCount(3);
});

it('takes the lock with one atomic INSERT IGNORE and releases it afterwards', function () {
    $this->transients['yourstoryz_stories_v2_'.substr(md5('secret'), 0, 8).'_116_0'] = [];

    $outcome = $this->runner->run();

    expect($outcome['status'])->toBe(ImportRunner::STATUS_DONE)
        ->and($outcome['result']->created)->toBe(0)
        ->and($this->lockQueries)->toHaveCount(1)
        ->and($this->lockQueries[0])->toContain('INSERT IGNORE INTO `wp_options`')->toContain("'off'")
        ->and($this->store)->not->toHaveKey(ImportRunner::LOCK);
});

it('reports the lock as taken when the row already exists', function () {
    $this->store[ImportRunner::LOCK] = time() - 60;

    expect($this->runner->run()['status'])->toBe(ImportRunner::STATUS_LOCKED)
        ->and($this->lockQueries)->toHaveCount(1);
});

it('does not take over a lock whose time cannot be read', function () {
    $this->store[ImportRunner::LOCK] = 0;

    expect($this->runner->run()['status'])->toBe(ImportRunner::STATUS_LOCKED)
        ->and($this->lockQueries)->toHaveCount(1);
});

it('records when the last import ran and what it created, and nothing when it fails', function () {
    $this->transients['yourstoryz_stories_v2_'.substr(md5('secret'), 0, 8).'_116_0'] = [];

    $this->runner->run();

    expect($this->store[ImportRunner::OPTION_LAST_IMPORT])->toMatchArray(['created' => 0, 'failed' => 0])
        ->and($this->store[ImportRunner::OPTION_LAST_IMPORT]['time'])->toBeInt();

    unset($this->store[ImportRunner::OPTION_LAST_IMPORT]);
    $this->transients['yourstoryz_stories_v2_'.substr(md5('secret'), 0, 8).'_116_0'] = ['not a story'];

    $this->runner->run();

    expect($this->store)->not->toHaveKey(ImportRunner::OPTION_LAST_IMPORT);
});

it('releases the lock when the import fails', function () {
    $this->transients['yourstoryz_stories_v2_'.substr(md5('secret'), 0, 8).'_116_0'] = ['not a story'];

    $outcome = $this->runner->run();

    expect($outcome['status'])->toBe(ImportRunner::STATUS_ERROR)
        ->and($this->store)->not->toHaveKey(ImportRunner::LOCK);
});

it('drops the catalog cache before loading so the import sees fresh data', function () {
    $this->transients['yourstoryz_stories_v2_'.substr(md5('secret'), 0, 8).'_116_0'] = [];

    $this->runner->run();

    expect($this->deletedTransients)->toContain('yourstoryz_stories_v2_'.substr(md5('secret'), 0, 8).'_116_0');
});

it('schedules the daily event only once', function () {
    $scheduled = [];
    Functions\when('wp_next_scheduled')->alias(fn ($hook) => false);
    Functions\when('wp_schedule_event')->alias(function ($time, $recurrence, $hook) use (&$scheduled) {
        $scheduled[] = [$recurrence, $hook];

        return true;
    });

    ImportRunner::schedule();

    expect($scheduled)->toBe([['daily', 'yourstoryz_import']]);
});

it('does not schedule a second event', function () {
    $scheduled = [];
    Functions\when('wp_next_scheduled')->alias(fn ($hook) => 1234567890);
    Functions\when('wp_schedule_event')->alias(function ($time, $recurrence, $hook) use (&$scheduled) {
        $scheduled[] = $hook;

        return true;
    });

    ImportRunner::schedule();

    expect($scheduled)->toBe([]);
});

it('clears the event on unschedule', function () {
    $cleared = [];
    Functions\when('wp_clear_scheduled_hook')->alias(function ($hook) use (&$cleared) {
        $cleared[] = $hook;

        return 1;
    });

    ImportRunner::unschedule();

    expect($cleared)->toBe(['yourstoryz_import']);
});

it('schedules with the stored interval', function () {
    $this->store['yourstoryz_import_interval'] = 'hourly';
    $scheduled = [];
    Functions\when('wp_next_scheduled')->justReturn(false);
    Functions\when('wp_schedule_event')->alias(function ($time, $recurrence, $hook) use (&$scheduled) {
        $scheduled[] = [$recurrence, $hook];

        return true;
    });

    ImportRunner::schedule();

    expect($scheduled)->toBe([['hourly', 'yourstoryz_import']]);
});

it('reschedules with the new interval after clearing the old event', function () {
    $this->store['yourstoryz_import_interval'] = 'weekly';
    $calls = [];
    Functions\when('wp_clear_scheduled_hook')->alias(function ($hook) use (&$calls) {
        $calls[] = ['clear', $hook];

        return 1;
    });
    Functions\when('wp_next_scheduled')->justReturn(false);
    Functions\when('wp_schedule_event')->alias(function ($time, $recurrence, $hook) use (&$calls) {
        $calls[] = [$recurrence, $hook];

        return true;
    });

    ImportRunner::reschedule();

    expect($calls)->toBe([['clear', 'yourstoryz_import'], ['weekly', 'yourstoryz_import']]);
});

it('schedules no event when auto import is off', function () {
    $this->store['yourstoryz_auto_import'] = '0';
    $calls = [];
    Functions\when('wp_clear_scheduled_hook')->justReturn(1);
    Functions\when('wp_next_scheduled')->justReturn(false);
    Functions\when('wp_schedule_event')->alias(function () use (&$calls) {
        $calls[] = true;

        return true;
    });

    ImportRunner::reschedule();
    ImportRunner::schedule();

    expect($calls)->toBe([]);
});

it('still runs a manual import when auto import is off', function () {
    $this->store['yourstoryz_auto_import'] = '0';
    $this->transients['yourstoryz_stories_v2_'.substr(md5('secret'), 0, 8).'_116_0'] = [];

    expect($this->runner->run()['status'])->toBe(ImportRunner::STATUS_DONE);
});

it('plans the first run one interval from now instead of immediately', function () {
    $this->store['yourstoryz_import_interval'] = 'weekly';
    $times = [];
    Functions\when('wp_clear_scheduled_hook')->justReturn(1);
    Functions\when('wp_next_scheduled')->justReturn(false);
    Functions\when('wp_schedule_event')->alias(function ($time) use (&$times) {
        $times[] = $time;

        return true;
    });

    $before = time();
    ImportRunner::reschedule();

    expect($times)->toHaveCount(1)
        ->and($times[0])->toBeGreaterThanOrEqual($before + 604800)
        ->and($times[0])->toBeLessThanOrEqual(time() + 604800);
});
