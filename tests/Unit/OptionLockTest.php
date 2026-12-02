<?php

use Brain\Monkey\Functions;
use YourStoryz\Support\OptionLock;

beforeEach(function () {
    $this->store = [];
    $test = $this;

    $GLOBALS['wpdb'] = new class($test)
    {
        public string $options = 'wp_options';

        private array $args = [];

        public function __construct(private $test) {}

        public function prepare(string $query, ...$args): string
        {
            $this->args = $args;

            return $query;
        }

        public function query(string $query): int
        {
            [$name, $value] = $this->args;
            $exists = array_key_exists($name, $this->test->store);

            if (str_starts_with($query, 'DELETE')) {
                if (! $exists || (string) $this->test->store[$name] !== (string) $value) {
                    return 0;
                }

                unset($this->test->store[$name]);

                return 1;
            }

            if ($exists) {
                return 0;
            }

            $this->test->store[$name] = $value;

            return 1;
        }

        public function get_var(string $query): ?string
        {
            $value = $this->test->store[$this->args[0]] ?? null;

            return $value === null ? null : (string) $value;
        }
    };

    Functions\when('delete_option')->alias(function (string $name): bool {
        unset($this->store[$name]);

        return true;
    });
});

afterEach(function () {
    unset($GLOBALS['wpdb']);
});

it('acquires a free lock and releases it', function () {
    $lock = new OptionLock('lock', 60);

    expect($lock->acquire())->toBeTrue()->and($this->store)->toHaveKey('lock');

    $lock->release();

    expect($this->store)->not->toHaveKey('lock');
});

it('refuses a fresh lock', function () {
    $this->store['lock'] = time() - 10;

    expect((new OptionLock('lock', 60))->acquire())->toBeFalse()->and($this->store['lock'])->toBe(time() - 10);
});

it('takes over a stale lock', function () {
    $this->store['lock'] = time() - 120;

    expect((new OptionLock('lock', 60))->acquire())->toBeTrue()->and((int) $this->store['lock'])->toBeGreaterThan(time() - 5);
});

it('does not delete the fresh lock of a request that took over the stale lock first', function () {
    $this->store['lock'] = time() - 120;
    $staleValue = (string) $this->store['lock'];

    expect((new OptionLock('lock', 60))->acquire())->toBeTrue();

    $freshValue = $this->store['lock'];
    $GLOBALS['wpdb']->prepare('DELETE', 'lock', $staleValue);

    expect($GLOBALS['wpdb']->query('DELETE'))->toBe(0)->and($this->store['lock'])->toBe($freshValue);
});
