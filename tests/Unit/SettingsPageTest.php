<?php

use Brain\Monkey\Functions;
use YourStoryz\Admin\SettingsPage;
use YourStoryz\Api\Gateway;
use YourStoryz\Api\GatewayProvider;
use YourStoryz\Settings;
use YourStoryz\SourceSettings;
use YourStoryz\Vendor\Saloon\Exceptions\Request\FatalRequestException;
use YourStoryz\Vendor\Saloon\Http\Faking\MockClient;
use YourStoryz\Vendor\Saloon\Http\Faking\MockResponse;
use YourStoryz\Vendor\Saloon\Http\PendingRequest;
use YourStoryz\Vendor\YourStoryz\PhpSdk\Requests\Companies\GetDepartments;
use YourStoryz\Vendor\YourStoryz\PhpSdk\Requests\Users\Me;
use YourStoryz\Vendor\YourStoryz\PhpSdk\YourStoryz;

function yourstoryzSettingsPage(?GatewayProvider $gateways = null): SettingsPage
{
    $settings = new Settings;
    $gateways ??= new GatewayProvider($settings);

    return new SettingsPage(
        $settings,
        new SourceSettings($gateways),
        $gateways,
        pluginFile: '/plugin/YourStoryz.php',
        template: dirname(__DIR__, 2).'/templates/admin/settings.php',
    );
}

function yourstoryzRenderSettings(?GatewayProvider $gateways = null): string
{
    ob_start();
    yourstoryzSettingsPage($gateways)->render();

    return (string) ob_get_clean();
}

function yourstoryzSaveSettings(array $post, ?GatewayProvider $gateways = null): void
{
    $_POST = $post;

    try {
        yourstoryzSettingsPage($gateways)->handleSave();
    } catch (RuntimeException) {
    }
}

beforeEach(function () {
    $this->store = ['yourstoryz_slug' => 'verhalen'];
    $this->flashed = [];

    Functions\when('__')->returnArg();
    Functions\when('esc_html__')->returnArg();
    Functions\when('esc_html')->alias(fn (string $text): string => htmlspecialchars($text));
    Functions\when('esc_url')->returnArg();
    Functions\when('esc_attr')->alias(fn (string $text): string => htmlspecialchars($text));
    Functions\when('sanitize_title')->alias(fn (string $title): string => strtolower(trim((string) preg_replace('/[^A-Za-z0-9-]+/', '-', $title), '-')));
    Functions\when('sanitize_text_field')->returnArg();
    Functions\when('wp_unslash')->returnArg();
    Functions\when('get_option')->alias(fn (string $key, mixed $default = false): mixed => $this->store[$key] ?? $default);
    Functions\when('update_option')->alias(function (string $key, mixed $value): bool {
        $this->store[$key] = $value;

        return true;
    });
    Functions\when('delete_option')->alias(function (string $key): bool {
        unset($this->store[$key]);

        return true;
    });
    Functions\when('get_page_by_path')->alias(fn (string $path): ?object => $path === 'sample-page' ? (object) ['ID' => 2] : null);
    Functions\when('get_post_types')->justReturn([]);
    Functions\when('get_taxonomies')->justReturn([]);
    Functions\when('current_user_can')->justReturn(true);
    Functions\when('check_admin_referer')->justReturn(1);
    Functions\when('get_current_user_id')->justReturn(1);
    Functions\when('get_transient')->alias(fn (): array|false => $this->flashed ?: false);
    Functions\when('set_transient')->alias(function (string $key, array $notices): bool {
        $this->flashed = $notices;

        return true;
    });
    $this->rescheduled = 0;
    Functions\when('wp_clear_scheduled_hook')->alias(function (): int {
        $this->rescheduled++;

        return 1;
    });
    $this->nextScheduled = false;
    $this->scheduledEvents = 0;
    Functions\when('wp_next_scheduled')->alias(fn (): int|false => $this->nextScheduled);
    Functions\when('wp_schedule_event')->alias(function (): bool {
        $this->scheduledEvents++;

        return true;
    });
    Functions\when('wp_get_schedules')->justReturn([
        'hourly' => ['interval' => 3600],
        'twicedaily' => ['interval' => 43200],
        'daily' => ['interval' => 86400],
        'weekly' => ['interval' => 604800],
    ]);
    Functions\when('admin_url')->returnArg();
    Functions\when('add_query_arg')->justReturn('/redirect');
    Functions\when('wp_safe_redirect')->alias(function (): never {
        throw new RuntimeException('redirect');
    });
});

it('shows only the onboarding with store and support links while no token is set', function () {
    yourstoryzStubRender();

    $html = yourstoryzRenderSettings();

    foreach ([
        'https://yourstoryz.com/contact/',
        'https://apps.apple.com/nl/app/yourstoryz/id1544965290',
        'https://play.google.com/store/apps/details?id=com.yourstoryz.storyz&pcampaignid=web_share',
    ] as $url) {
        expect($html)->toContain('href="'.$url.'" target="_blank" rel="noopener noreferrer"');
    }

    expect($html)->toContain('Connect your YourStoryz account')
        ->toContain('Not connected yet')
        ->toContain('name="yourstoryz_token"')
        ->toContain('https://site.test/plugin/assets/images/download-on-the-appstore.svg')
        ->not->toContain('name="yourstoryz_slug"')
        ->not->toContain('name="yourstoryz_auto_import"');
});

it('shows the four steps with the source, the slug preview and the account once connected', function () {
    yourstoryzStubRender();
    $this->store += ['yourstoryz_token' => 'secret-token', 'yourstoryz_account' => 'Concept7', 'yourstoryz_source' => ['company_id' => 116, 'department_id' => 7]];
    Functions\when('get_transient')->alias(fn (string $key): array|false => match (true) {
        str_starts_with($key, 'yourstoryz_companies_') => [['id' => 116, 'name' => 'Concept7']],
        str_starts_with($key, 'yourstoryz_departments_116_') => [['id' => 7, 'name' => 'Marketing']],
        default => false,
    });

    $html = yourstoryzRenderSettings();

    expect($html)->toContain('Connected as Concept7')
        ->toContain('Concept7 · 1 department')
        ->toContain('<option value="116" selected=\'selected\'>Concept7</option>')
        ->toContain('name="yourstoryz_include_company" value="1">')
        ->toContain('<input type="radio" name="yourstoryz_departments" value="selected" checked=\'checked\'>')
        ->toContain('<input type="checkbox" name="yourstoryz_department_ids[]" value="7" checked=\'checked\'>')
        ->toContain('<fieldset class="ys-checklist" data-ys-department-list>')
        ->toContain('id="yourstoryz_slug" name="yourstoryz_slug" value="verhalen"')
        ->toContain('>https://site.test/verhalen/</a>')
        ->toContain('data-ys-prefix="https://site.test/"')
        ->toContain('autocomplete="new-password" data-1p-ignore data-lpignore="true"')
        ->toContain('form="ys-disconnect-form"')
        ->toContain('<input type="hidden" name="action" value="yourstoryz_disconnect">')
        ->not->toContain('Connect your YourStoryz account');
});

it('flashes a success notice for a valid slug and still saves the other fields', function () {
    yourstoryzSaveSettings(['yourstoryz_slug' => 'Nieuws', 'yourstoryz_autoplay' => '1']);

    expect($this->flashed)->toBe([['type' => 'success', 'message' => 'Settings saved.']])
        ->and($this->store['yourstoryz_slug'])->toBe('nieuws')
        ->and($this->store['yourstoryz_autoplay'])->toBe('1');
});

it('flashes an error and keeps the previous slug for an empty slug', function () {
    yourstoryzSaveSettings(['yourstoryz_slug' => '', 'yourstoryz_autoplay' => '1']);

    expect($this->flashed)->toBe([
        ['type' => 'success', 'message' => 'Settings saved.'],
        ['type' => 'error', 'message' => 'The URL slug is empty or invalid; the previous URL slug was kept.'],
    ])
        ->and($this->store['yourstoryz_slug'])->toBe('verhalen')
        ->and($this->store['yourstoryz_autoplay'])->toBe('1');
});

it('flashes an error and keeps the previous slug for a reserved slug', function () {
    yourstoryzSaveSettings(['yourstoryz_slug' => 'sample-page', 'yourstoryz_autoplay' => '1']);

    expect($this->flashed)->toBe([
        ['type' => 'success', 'message' => 'Settings saved.'],
        ['type' => 'error', 'message' => 'This URL slug is already in use or reserved; the previous URL slug was kept.'],
    ])
        ->and($this->store['yourstoryz_slug'])->toBe('verhalen')
        ->and($this->store['yourstoryz_autoplay'])->toBe('1');
});

it('looks up the account once for a site that has a token but no verified account yet', function () {
    yourstoryzStubRender();
    $this->store += ['yourstoryz_token' => 'secret-token'];
    Functions\when('get_transient')->alias(fn (string $key): array|false => str_starts_with($key, 'yourstoryz_companies_') ? [] : false);
    $gateways = new GatewayProvider(new Settings, fn (string $token) => yourstoryzGatewayReturning(['data' => ['name' => 'Concept7']]));

    $html = yourstoryzRenderSettings($gateways);

    expect($html)->toContain('Connected as Concept7')
        ->not->toContain('Connection not confirmed')
        ->and($this->store['yourstoryz_account'])->toBe('Concept7');
});

it('keeps the warning when the account lookup fails and remembers the failure for an hour', function () {
    yourstoryzStubRender();
    $this->store += ['yourstoryz_token' => 'secret-token'];
    $this->transients = [];
    Functions\when('get_transient')->alias(fn (string $key): mixed => $this->transients[$key] ?? (str_starts_with($key, 'yourstoryz_companies_') ? [] : false));
    Functions\when('set_transient')->alias(function (string $key, mixed $value, int $ttl): bool {
        $this->transients[$key] = [$value, $ttl];

        return true;
    });
    $calls = 0;
    $gateways = new GatewayProvider(new Settings, function (string $token) use (&$calls) {
        $calls++;

        return yourstoryzGatewayReturning(['message' => 'Unauthenticated.'], 401);
    });
    $failedKey = 'yourstoryz_account_failed_'.$gateways->tokenHash();

    $html = yourstoryzRenderSettings($gateways);
    yourstoryzRenderSettings($gateways);

    expect($html)->toContain('Connection not confirmed')
        ->and($this->store)->not->toHaveKey('yourstoryz_account')
        ->and($this->transients[$failedKey][1])->toBe(3600)
        ->and($calls)->toBe(1);

    $this->store['yourstoryz_token'] = 'another-token';
    $other = new GatewayProvider(new Settings, function (string $token) use (&$calls) {
        $calls++;

        return yourstoryzGatewayReturning(['data' => ['name' => 'Concept7']]);
    });

    yourstoryzRenderSettings($other);

    expect($calls)->toBe(2)
        ->and($this->store['yourstoryz_account'])->toBe('Concept7');
});

it('clears the verified account when the connection test gets a 401', function () {
    $this->store += ['yourstoryz_token' => 'secret-token', 'yourstoryz_account' => 'Concept7'];
    $gateways = new GatewayProvider(new Settings, fn (string $token) => yourstoryzGatewayReturning(['message' => 'Unauthenticated.'], 401));
    $_POST = [];

    try {
        yourstoryzSettingsPage($gateways)->handleTest();
    } catch (RuntimeException) {
    }

    expect($this->store)->not->toHaveKey('yourstoryz_account')
        ->and($this->flashed)->toBe([['type' => 'error', 'message' => 'Invalid token']]);
});

it('keeps the verified account when the connection test cannot reach YourStoryz', function (int|string $failure) {
    $this->store += ['yourstoryz_token' => 'secret-token', 'yourstoryz_account' => 'Concept7'];
    $gateways = new GatewayProvider(new Settings, fn (string $token) => $failure === 'unreachable'
        ? new Gateway('token', fn (string $token) => (new YourStoryz($token))->withMockClient(new MockClient([
            Me::class => MockResponse::make()->throw(fn (PendingRequest $pendingRequest) => new FatalRequestException(new RuntimeException('timed out'), $pendingRequest)),
        ])))
        : yourstoryzGatewayReturning([], $failure));

    try {
        yourstoryzSettingsPage($gateways)->handleTest();
    } catch (RuntimeException) {
    }

    expect($this->store['yourstoryz_account'])->toBe('Concept7')
        ->and($this->flashed)->toHaveCount(1);
})->with([500, 503, 'unreachable']);

it('leaves out the source fields when the departments cannot be loaded and keeps the saved source on a save without them', function () {
    yourstoryzStubRender();
    $this->store += ['yourstoryz_token' => 'secret-token', 'yourstoryz_account' => 'Concept7', 'yourstoryz_source' => ['company_id' => 116, 'department_id' => 7]];
    Functions\when('get_transient')->alias(fn (string $key): array|false => str_starts_with($key, 'yourstoryz_companies_') ? [['id' => 116, 'name' => 'Concept7']] : false);
    $gateways = new GatewayProvider(new Settings, fn (string $token) => new Gateway('token', fn (string $token) => (new YourStoryz($token))->withMockClient(new MockClient([
        GetDepartments::class => MockResponse::make([], 500),
    ]))));

    $html = yourstoryzRenderSettings($gateways);

    expect($html)->toContain('Departments could not be loaded; the source was not changed.')
        ->not->toContain('name="yourstoryz_company_id"')
        ->not->toContain('name="yourstoryz_departments"');

    yourstoryzSaveSettings(['yourstoryz_slug' => 'verhalen', 'yourstoryz_autoplay' => '1'], $gateways);

    expect($this->store['yourstoryz_source'])->toBe(['company_id' => 116, 'department_id' => 7])
        ->and($this->store['yourstoryz_autoplay'])->toBe('1');
});

it('shows the plain archive link without a live preview prefix when permalinks are plain', function () {
    yourstoryzStubRender();
    Functions\when('get_post_type_archive_link')->justReturn('https://site.test/?post_type=yourstoryz_story');
    $this->store += ['yourstoryz_token' => 'secret-token', 'yourstoryz_account' => 'Concept7'];
    Functions\when('get_transient')->alias(fn (string $key): array|false => str_starts_with($key, 'yourstoryz_companies_') ? [] : false);

    $html = yourstoryzRenderSettings();

    expect($html)->toContain('>https://site.test/?post_type=yourstoryz_story</a>')
        ->not->toContain('data-ys-prefix');
});

it('leaves the import and display settings alone when the onboarding posts only a token', function () {
    $this->store += ['yourstoryz_auto_import' => '1', 'yourstoryz_autoplay' => '1'];
    $gateways = new GatewayProvider(new Settings, fn (string $token) => yourstoryzGatewayReturning(['data' => ['name' => 'Concept7']]));

    yourstoryzSaveSettings(['yourstoryz_token' => 'new-token'], $gateways);

    expect($this->store['yourstoryz_token'])->toBe('new-token')
        ->and($this->store['yourstoryz_auto_import'])->toBe('1')
        ->and($this->store['yourstoryz_autoplay'])->toBe('1')
        ->and($this->store['yourstoryz_account'])->toBe('Concept7')
        ->and($this->flashed)->toBe([
            ['type' => 'success', 'message' => 'Settings saved.'],
            ['type' => 'success', 'message' => 'Connected as Concept7'],
        ]);
});

it('saves the chosen source together with the other settings', function () {
    $this->store['yourstoryz_token'] = 'secret-token';
    Functions\when('get_transient')->alias(fn (string $key): array|false => match (true) {
        str_starts_with($key, 'yourstoryz_companies_') => [['id' => 116, 'name' => 'Concept7']],
        str_starts_with($key, 'yourstoryz_departments_116_') => [['id' => 7, 'name' => 'Marketing']],
        default => $this->flashed ?: false,
    });

    yourstoryzSaveSettings([
        'yourstoryz_slug' => 'verhalen',
        'yourstoryz_company_id' => '116',
        'yourstoryz_include_company' => '1',
        'yourstoryz_departments' => 'selected',
        'yourstoryz_department_ids' => ['7'],
    ]);

    expect($this->store['yourstoryz_source'])->toBe(['company_id' => 116, 'include_company' => true, 'departments' => 'selected', 'department_ids' => [7]])
        ->and($this->flashed)->toBe([['type' => 'success', 'message' => 'Settings saved.']]);
});

it('refuses a source without the company and without departments', function () {
    $this->store += ['yourstoryz_token' => 'secret-token', 'yourstoryz_source' => ['company_id' => 116, 'department_id' => 7]];

    yourstoryzSaveSettings(['yourstoryz_slug' => 'verhalen', 'yourstoryz_company_id' => '116', 'yourstoryz_departments' => 'none']);

    expect($this->store['yourstoryz_source'])->toBe(['company_id' => 116, 'department_id' => 7])
        ->and($this->flashed[1])->toBe(['type' => 'error', 'message' => "Choose the company's own stories, departments or both; the saved source was not changed."]);
});

it('keeps the saved source when the form posts a company without the department choice', function () {
    $this->store += ['yourstoryz_token' => 'secret-token', 'yourstoryz_source' => ['company_id' => 116, 'department_id' => 7]];

    yourstoryzSaveSettings(['yourstoryz_slug' => 'verhalen', 'yourstoryz_company_id' => '200']);

    expect($this->store['yourstoryz_source'])->toBe(['company_id' => 116, 'department_id' => 7]);
});

it('derives the slug prefix and suffix from the archive link with and without a trailing slash', function (string $link, ?string $prefix, string $suffix) {
    yourstoryzStubRender();
    Functions\when('get_post_type_archive_link')->justReturn($link);
    $this->store += ['yourstoryz_token' => 'secret-token', 'yourstoryz_account' => 'Concept7', 'yourstoryz_slug' => 'verhalen'];
    Functions\when('get_transient')->alias(fn (string $key): array|false => str_starts_with($key, 'yourstoryz_companies_') ? [] : false);

    $view = yourstoryzSettingsPage()->view();

    expect($view['archive_prefix'])->toBe($prefix)->and($view['archive_suffix'])->toBe($suffix);
})->with([
    'trailing slash' => ['https://site.test/verhalen/', 'https://site.test/', '/'],
    'no trailing slash' => ['https://site.test/verhalen', 'https://site.test/', ''],
    'permalink front' => ['https://site.test/blog/verhalen/', 'https://site.test/blog/', '/'],
    'plain permalinks' => ['https://site.test/?post_type=yourstoryz_story', null, '/'],
]);

it('removes the token and the verified account on disconnect', function () {
    $this->store += ['yourstoryz_token' => 'secret-token', 'yourstoryz_account' => 'Concept7'];

    try {
        yourstoryzSettingsPage()->handleDisconnect();
    } catch (RuntimeException) {
    }

    expect($this->store)->not->toHaveKey('yourstoryz_token')
        ->and($this->store)->not->toHaveKey('yourstoryz_account');
});

function yourstoryzGatewayReturning(array $me, int $status = 200): Gateway
{
    return new Gateway('token', fn (string $token) => (new YourStoryz($token))->withMockClient(new MockClient([
        Me::class => MockResponse::make($me, $status),
    ])));
}

function yourstoryzStubRender(): void
{
    Functions\when('esc_html_e')->echoArg();
    Functions\when('esc_attr_e')->echoArg();
    // An expectation, not a stub: AssetsTest expects plugins_url and Brain Monkey refuses a stub next to one.
    // Brain Monkey keeps the first closure for the whole run, so AssetsTest uses this same closure.
    Functions\expect('plugins_url')->zeroOrMoreTimes()->andReturnUsing(fn (string $path): string => 'https://site.test/plugin/'.$path);
    Functions\when('get_post_type_archive_link')->alias(fn (): string => 'https://site.test/verhalen/');
    Functions\when('home_url')->alias(fn (string $path): string => 'https://site.test'.$path);
    Functions\when('wp_nonce_field')->justReturn('');
    Functions\when('selected')->alias(function (mixed $a, mixed $b): void {
        echo (string) $a === (string) $b ? " selected='selected'" : '';
    });
    Functions\when('checked')->alias(function (mixed $checked, mixed $current = true): void {
        echo (string) $checked === (string) $current ? " checked='checked'" : '';
    });
    Functions\when('_n')->alias(fn (string $single, string $plural, int $number): string => $number === 1 ? $single : $plural);
    Functions\when('absint')->alias(fn (mixed $value): int => abs((int) $value));
    Functions\when('wp_date')->justReturn('25 november, 03:00');
}

it('restores a missing import event on a save that changed nothing', function (int|false $next, int $expected) {
    $this->store += ['yourstoryz_token' => 'secret', 'yourstoryz_auto_import' => '1', 'yourstoryz_import_interval' => 'daily'];
    $this->nextScheduled = $next;

    yourstoryzSaveSettings(['yourstoryz_slug' => 'verhalen', 'yourstoryz_auto_import' => '1', 'yourstoryz_import_interval' => 'daily']);

    expect($this->scheduledEvents)->toBe($expected)->and($this->rescheduled)->toBe(0);
})->with([
    'event missing' => [false, 1],
    'event present' => [1700000000, 0],
]);

it('reschedules only when auto-import or the interval changed', function (array $stored, array $post, int $expected) {
    $this->store += ['yourstoryz_token' => 'secret'] + $stored;

    yourstoryzSaveSettings(['yourstoryz_slug' => 'verhalen'] + $post);

    expect($this->rescheduled)->toBe($expected);
})->with([
    'autoplay ticked, schedule untouched' => [['yourstoryz_auto_import' => '1', 'yourstoryz_import_interval' => 'daily'], ['yourstoryz_auto_import' => '1', 'yourstoryz_import_interval' => 'daily', 'yourstoryz_autoplay' => '1'], 0],
    'defaults, nothing posted for the schedule' => [[], ['yourstoryz_auto_import' => '1', 'yourstoryz_autoplay' => '1'], 0],
    'interval changed' => [['yourstoryz_import_interval' => 'daily'], ['yourstoryz_auto_import' => '1', 'yourstoryz_import_interval' => 'weekly'], 1],
    'auto-import switched off' => [['yourstoryz_auto_import' => '1'], ['yourstoryz_import_interval' => 'daily'], 1],
    'auto-import switched on' => [['yourstoryz_auto_import' => '0'], ['yourstoryz_auto_import' => '1'], 1],
]);
