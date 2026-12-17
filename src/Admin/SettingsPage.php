<?php

declare(strict_types=1);

namespace YourStoryz\Admin;

use YourStoryz\Api\ApiException;
use YourStoryz\Api\GatewayProvider;
use YourStoryz\Import\ImportRunner;
use YourStoryz\PostType;
use YourStoryz\Settings;
use YourStoryz\Source;
use YourStoryz\SourceSettings;

final class SettingsPage
{
    public const ACTION_SAVE = 'yourstoryz_save_settings';

    public const ACTION_TEST = 'yourstoryz_test_connection';

    public const ACTION_DISCONNECT = 'yourstoryz_disconnect';

    public const ACTION_REFRESH = 'yourstoryz_refresh_lists';

    public const AJAX_DEPARTMENTS = 'yourstoryz_departments';

    public const HOOK_SUFFIX = 'toplevel_page_'.Menu::SLUG;

    private const ACCOUNT_FAILED_TRANSIENT = 'yourstoryz_account_failed_';

    private const ACCOUNT_RETRY_DELAY = 60 * 60;

    private const ASSET_HANDLE = 'yourstoryz-settings';

    private const SITE_URL = 'https://yourstoryz.com';

    private const CONTACT_URL = 'https://yourstoryz.com/contact/';

    private const APP_STORE_URL = 'https://apps.apple.com/nl/app/yourstoryz/id1544965290';

    private const PLAY_STORE_URL = 'https://play.google.com/store/apps/details?id=com.yourstoryz.storyz&pcampaignid=web_share';

    public function __construct(
        private readonly Settings $settings,
        private readonly SourceSettings $source,
        private readonly GatewayProvider $gateways,
        private readonly Notices $notices = new Notices,
        private readonly AdminAction $adminAction = new AdminAction,
        private readonly string $pluginFile = YOURSTORYZ_FILE,
        private readonly string $template = YOURSTORYZ_DIR.'templates/admin/settings.php',
    ) {}

    public function register(): void
    {
        add_action('admin_post_'.self::ACTION_SAVE, [$this, 'handleSave']);
        add_action('admin_post_'.self::ACTION_TEST, [$this, 'handleTest']);
        add_action('admin_post_'.self::ACTION_DISCONNECT, [$this, 'handleDisconnect']);
        add_action('admin_post_'.self::ACTION_REFRESH, [$this, 'handleRefresh']);
        add_action('wp_ajax_'.self::AJAX_DEPARTMENTS, [$this, 'handleDepartments']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
    }

    /**
     * The onboarding form posts only the token; the other fields, the slug among them, appear once connected, so
     * without the slug check the missing checkboxes would read as "off".
     */
    public function handleSave(): void
    {
        $this->adminAction->authorize(self::ACTION_SAVE);

        $input = isset($_POST['yourstoryz_token']) ? sanitize_text_field(wp_unslash($_POST['yourstoryz_token'])) : '';
        $tokenChanged = $this->settings->save($input);

        if (isset($_POST['yourstoryz_import_status'])) {
            $this->settings->saveImportStatus(sanitize_text_field(wp_unslash($_POST['yourstoryz_import_status'])));
        }

        $slugResult = Settings::SLUG_UNCHANGED;
        $schedule = [$this->settings->autoImport(), $this->settings->importInterval()];

        if (isset($_POST['yourstoryz_slug'])) {
            $this->settings->saveAutoImport(! empty($_POST['yourstoryz_auto_import']));
            $this->settings->saveAutoplay(! empty($_POST['yourstoryz_autoplay']));
            $slugResult = $this->settings->saveSlug(sanitize_text_field(wp_unslash($_POST['yourstoryz_slug'])));
        }

        if (isset($_POST['yourstoryz_import_interval'])) {
            $this->settings->saveImportInterval(sanitize_text_field(wp_unslash($_POST['yourstoryz_import_interval'])));
        }

        if ($schedule !== [$this->settings->autoImport(), $this->settings->importInterval()]) {
            ImportRunner::reschedule();
        } else {
            ImportRunner::schedule();
        }

        $this->notices->flash('success', __('Settings saved.', 'yourstoryz'));

        if (! $tokenChanged && isset($_POST['yourstoryz_company_id'], $_POST['yourstoryz_departments']) && $_POST['yourstoryz_company_id'] !== '') {
            $source = new Source(
                absint(wp_unslash($_POST['yourstoryz_company_id'])),
                isset($_POST['yourstoryz_include_company']),
                sanitize_text_field(wp_unslash($_POST['yourstoryz_departments'])),
                array_values(array_map(intval(...), (array) wp_unslash($_POST['yourstoryz_department_ids'] ?? []))),
            );

            try {
                if ($source->importsNothing()) {
                    $this->notices->flash('error', __("Choose the company's own stories, departments or both; the saved source was not changed.", 'yourstoryz'));
                } elseif (! $this->source->save($source)) {
                    $this->notices->flash('error', __('Invalid source; the saved source was not changed.', 'yourstoryz'));
                }
            } catch (ApiException $exception) {
                $this->notices->flash('error', $exception->userMessage());
            }
        }

        $slugError = match ($slugResult) {
            Settings::SLUG_INVALID => __('The URL slug is empty or invalid; the previous URL slug was kept.', 'yourstoryz'),
            Settings::SLUG_RESERVED => __('This URL slug is already in use or reserved; the previous URL slug was kept.', 'yourstoryz'),
            default => null,
        };

        if ($slugError !== null) {
            $this->notices->flash('error', $slugError);
        }

        if ($tokenChanged) {
            $this->verifyConnection();
        }

        $this->adminAction->redirect(Menu::SLUG);
    }

    public function handleTest(): void
    {
        $this->adminAction->authorize(self::ACTION_TEST);

        if (! $this->settings->hasToken()) {
            $this->notices->flash('error', __('Save a token first.', 'yourstoryz'));
            $this->adminAction->redirect(Menu::SLUG);
        }

        $this->verifyConnection();
        $this->adminAction->redirect(Menu::SLUG);
    }

    public function handleDisconnect(): void
    {
        $this->adminAction->authorize(self::ACTION_DISCONNECT);

        $this->settings->save('', true);
        $this->notices->flash('success', __('Disconnected. The token has been removed.', 'yourstoryz'));
        $this->adminAction->redirect(Menu::SLUG);
    }

    public function handleRefresh(): void
    {
        $this->adminAction->authorize(self::ACTION_REFRESH);

        $this->source->refresh();
        $this->notices->flash('success', __('Lists refreshed.', 'yourstoryz'));
        $this->adminAction->redirect(Menu::SLUG);
    }

    public function handleDepartments(): void
    {
        if (! current_user_can('manage_options')) {
            wp_send_json_error(null, 403);
        }

        check_ajax_referer(self::AJAX_DEPARTMENTS);

        try {
            wp_send_json_success($this->source->departments(absint(wp_unslash($_GET['company'] ?? 0))));
        } catch (ApiException $exception) {
            wp_send_json_error(['message' => $exception->userMessage()]);
        }
    }

    public function enqueue(string $hookSuffix): void
    {
        if ($hookSuffix !== self::HOOK_SUFFIX) {
            return;
        }

        wp_enqueue_style(self::ASSET_HANDLE, plugins_url('assets/admin/settings.css', $this->pluginFile), [], YOURSTORYZ_VERSION);
        wp_enqueue_script(self::ASSET_HANDLE, plugins_url('assets/admin/settings.js', $this->pluginFile), [], YOURSTORYZ_VERSION, true);
        wp_localize_script(self::ASSET_HANDLE, 'yourstoryzSettings', [
            'departmentsUrl' => add_query_arg(
                ['action' => self::AJAX_DEPARTMENTS, '_wpnonce' => wp_create_nonce(self::AJAX_DEPARTMENTS)],
                admin_url('admin-ajax.php'),
            ),
            'departmentsFailed' => __('Departments could not be loaded; the source was not changed.', 'yourstoryz'),
            'confirmDisconnect' => __('Disconnect? The token will be removed and no new stories will be imported.', 'yourstoryz'),
        ]);
    }

    public function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $view = $this->view();
        $notices = $this->notices;

        require $this->template;
    }

    /**
     * Resolved up front so the template makes no API calls. Sites that had a token before the account was stored get
     * it looked up here. With plain permalinks the archive link does not end in the slug, so the prefix is null and the
     * preview stays static.
     *
     * @return array{
     *     connected: bool,
     *     account: string,
     *     masked: string,
     *     source: array{
     *         companies: list<array{id: int, name: string}>,
     *         departments: list<array{id: int, name: string}>,
     *         company: int,
     *         include_company: bool,
     *         department_mode: string,
     *         department_ids: list<int>,
     *         notice: array{type: string, message: string}|null,
     *         departments_failed: bool,
     *     }|null,
     *     import_status: string,
     *     auto_import: bool,
     *     interval: string,
     *     intervals: array<string, string>,
     *     next_import: string|null,
     *     last_import: array{date: string, created: int, total: int}|null,
     *     autoplay: bool,
     *     slug: string,
     *     archive_url: string,
     *     archive_prefix: string|null,
     *     archive_suffix: string,
     *     urls: array{site: string, contact: string, preview: string, app_store: string, play_store: string, logo: string, app_store_badge: string, play_store_badge: string},
     * }
     */
    public function view(): array
    {
        $connected = $this->settings->hasToken();
        $slug = $this->settings->slug();
        $intervals = Settings::importIntervals();
        $archive = get_post_type_archive_link(PostType::NAME) ?: home_url('/').$slug.'/';
        $account = '';
        $lastImport = null;
        $last = get_option(ImportRunner::OPTION_LAST_IMPORT);
        $trimmedArchive = rtrim($archive, '/');
        $slugSuffix = '/'.$slug;
        $prettyArchive = str_ends_with($trimmedArchive, $slugSuffix);
        $nextImport = wp_next_scheduled(ImportRunner::HOOK);

        if ($connected) {
            $account = $this->settings->account();
            $failedKey = self::ACCOUNT_FAILED_TRANSIENT.$this->gateways->tokenHash();

            if ($account === '' && get_transient($failedKey) === false) {
                try {
                    $account = $this->accountName();
                    $this->settings->saveAccount($account);
                } catch (ApiException) {
                    set_transient($failedKey, 1, self::ACCOUNT_RETRY_DELAY);
                }
            }
        }

        if (is_array($last) && isset($last['time'])) {
            $counts = wp_count_posts(PostType::NAME);

            $lastImport = [
                'date' => wp_date('j F, H:i', (int) $last['time']),
                'created' => (int) ($last['created'] ?? 0),
                'total' => (int) ($counts->publish ?? 0) + (int) ($counts->draft ?? 0),
            ];
        }

        return [
            'connected' => $connected,
            'account' => $account,
            'masked' => $this->settings->maskedToken(),
            'source' => $connected ? (new SourceSection($this->source))->view() : null,
            'import_status' => $this->settings->importStatus(),
            'auto_import' => $this->settings->autoImport(),
            'interval' => $this->settings->importInterval(),
            'intervals' => $intervals,
            'next_import' => $nextImport === false ? null : wp_date('j F, H:i', $nextImport),
            'last_import' => $lastImport,
            'autoplay' => $this->settings->autoplay(),
            'slug' => $slug,
            'archive_url' => $archive,
            'archive_prefix' => $prettyArchive ? substr($trimmedArchive, 0, -strlen($slug)) : null,
            'archive_suffix' => $prettyArchive && ! str_ends_with($archive, '/') ? '' : '/',
            'urls' => [
                'site' => self::SITE_URL,
                'contact' => self::CONTACT_URL,
                'preview' => add_query_arg('page', PreviewPage::SLUG, admin_url('admin.php')),
                'app_store' => self::APP_STORE_URL,
                'play_store' => self::PLAY_STORE_URL,
                'logo' => plugins_url('assets/images/logo.svg', $this->pluginFile),
                'app_store_badge' => plugins_url('assets/images/download-on-the-appstore.svg', $this->pluginFile),
                'play_store_badge' => plugins_url('assets/images/get-it-on-google.png', $this->pluginFile),
            ],
        ];
    }

    /**
     * @throws ApiException
     */
    private function accountName(): string
    {
        $me = $this->gateways->gateway()->me();
        $data = is_array($me['data'] ?? null) ? $me['data'] : $me;

        return (string) ($data['name'] ?? $data['email'] ?? '');
    }

    private function verifyConnection(): void
    {
        try {
            $name = $this->accountName();

            $this->settings->saveAccount($name);
            $this->notices->flash('success', $name !== '' ? sprintf(/* translators: %s: Name or email address of the connected YourStoryz account. */ __('Connected as %s', 'yourstoryz'), $name) : __('Connected.', 'yourstoryz'));
        } catch (ApiException $exception) {
            if ($exception->kind === ApiException::KIND_UNAUTHORIZED) {
                $this->settings->forgetAccount();
            }

            $this->notices->flash('error', $exception->userMessage());
        }
    }
}
