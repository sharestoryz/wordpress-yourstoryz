<?php
/**
 * Settings page: four steps (connection, source, import, display) in one form with one save bar.
 * Actions that are not "save" post their own hidden form at the bottom through the button's form attribute,
 * because forms cannot nest.
 *
 * @var array<string, mixed> $view  See SettingsPage::view().
 * @var Notices $notices
 */

use YourStoryz\Admin\Menu;
use YourStoryz\Admin\Notices;
use YourStoryz\Admin\PreviewPage;
use YourStoryz\Admin\SettingsPage;
use YourStoryz\Settings;
use YourStoryz\Source;

defined('ABSPATH') || exit;

$connected = $view['connected'];
$source = $view['source'];
$urls = $view['urls'];
$statusLabels = ['draft' => __('Draft', 'yourstoryz'), 'publish' => __('Published', 'yourstoryz')];

$companyName = '';

foreach ($source['companies'] ?? [] as $company) {
    $companyName = $company['id'] === $source['company'] ? $company['name'] : $companyName;
}

$departmentCount = count(array_intersect(array_column($source['departments'] ?? [], 'id'), $source['department_ids'] ?? []));
$sourceParts = array_filter([
    ($source['include_company'] ?? false) ? __('company', 'yourstoryz') : '',
    match ($source['department_mode'] ?? Source::DEPARTMENTS_NONE) {
        Source::DEPARTMENTS_ALL => __('all departments', 'yourstoryz'),
        Source::DEPARTMENTS_SELECTED => sprintf(/* translators: %d: Number of selected departments. */ _n('%d department', '%d departments', $departmentCount, 'yourstoryz'), $departmentCount),
        default => '',
    },
]);

$sourceDone = $companyName !== '' && $source['notice'] === null;

$steps = [
    'verbinding' => [
        __('Connection', 'yourstoryz'),
        $connected ? ($view['account'] !== '' ? $view['account'] : __('Token set', 'yourstoryz')) : __('Enter token', 'yourstoryz'),
        $connected ? 'done' : 'active',
    ],
    'bron' => [
        __('Source', 'yourstoryz'),
        $connected ? ($sourceDone ? $companyName.' · '.implode(' + ', $sourceParts) : __('Not chosen yet', 'yourstoryz')) : __('After connecting', 'yourstoryz'),
        $sourceDone ? 'done' : ($connected ? 'active' : 'todo'),
    ],
    'import' => [
        __('Import', 'yourstoryz'),
        $connected ? ($view['auto_import'] ? $view['intervals'][$view['interval']] : __('Manual', 'yourstoryz')).' · '.strtolower($statusLabels[$view['import_status']]) : __('After connecting', 'yourstoryz'),
        $connected ? 'done' : 'todo',
    ],
    'weergave' => [
        __('Display', 'yourstoryz'),
        $connected ? '/'.$view['slug'].'/ · '.($view['autoplay'] ? __('autoplay on', 'yourstoryz') : __('autoplay off', 'yourstoryz')) : __('After connecting', 'yourstoryz'),
        $connected ? 'done' : 'todo',
    ],
];
?>
<div class="wrap yourstoryz-settings">
    <header class="ys-card ys-header">
        <img class="ys-header__logo" src="<?php echo esc_url($urls['logo']); ?>" alt="YourStoryz" width="143" height="32">
        <h1 class="ys-header__title"><?php esc_html_e('Settings', 'yourstoryz'); ?></h1>
        <?php if (! $connected) { ?>
            <span class="ys-badge ys-badge--neutral"><?php esc_html_e('Not connected yet', 'yourstoryz'); ?></span>
        <?php } elseif ($view['account'] !== '') { ?>
            <span class="ys-badge ys-badge--success"><?php echo esc_html(sprintf(/* translators: %s: Name or email address of the connected YourStoryz account. */ __('Connected as %s', 'yourstoryz'), $view['account'])); ?></span>
        <?php } else { ?>
            <span class="ys-badge ys-badge--warning"><?php esc_html_e('Connection not confirmed', 'yourstoryz'); ?></span>
        <?php } ?>
        <nav class="ys-header__links">
            <a href="<?php echo esc_url($urls['preview']); ?>"><?php esc_html_e('Preview', 'yourstoryz'); ?></a>
            <a href="<?php echo esc_url($urls['contact']); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Support', 'yourstoryz'); ?></a>
        </nav>
    </header>
    <hr class="wp-header-end">
    <?php $notices->render(); ?>

    <div class="ys-layout">
        <nav class="ys-card ys-steps" aria-label="<?php esc_attr_e('Overview', 'yourstoryz'); ?>">
            <p class="ys-steps__heading"><?php esc_html_e('Overview', 'yourstoryz'); ?></p>
            <ol>
                <?php $number = 0; ?>
                <?php foreach ($steps as $anchor => [$title, $meta, $state]) { ?>
                    <li>
                        <a class="ys-step ys-step--<?php echo esc_attr($state); ?>" href="#ys-<?php echo esc_attr($anchor); ?>">
                            <span class="ys-step__number" aria-hidden="true"><?php echo esc_html((string) ++$number); ?></span>
                            <span class="ys-step__text">
                                <span class="ys-step__title"><?php echo esc_html($title); ?></span>
                                <span class="ys-step__meta"><?php echo esc_html($meta); ?></span>
                            </span>
                        </a>
                    </li>
                <?php } ?>
            </ol>
            <?php if ($view['last_import'] !== null) { ?>
                <p class="ys-steps__footer">
                    <?php echo esc_html(sprintf(/* translators: %s: Date and time of the last import. */ __('Last import: %s', 'yourstoryz'), $view['last_import']['date'])); ?><br>
                    <?php echo esc_html(sprintf(/* translators: 1: Number of stories in the last import, 2: Number of new stories. */ __('%1$d stories · %2$d new', 'yourstoryz'), $view['last_import']['total'], $view['last_import']['created'])); ?>
                </p>
            <?php } ?>
        </nav>

        <form class="ys-sections" id="ys-settings-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr(SettingsPage::ACTION_SAVE); ?>">
            <?php wp_nonce_field(SettingsPage::ACTION_SAVE); ?>

            <?php if (! $connected) { ?>
                <section class="ys-card ys-card--focus ys-onboarding" id="ys-verbinding">
                    <div class="ys-onboarding__intro">
                        <h2><?php esc_html_e('Connect your YourStoryz account', 'yourstoryz'); ?></h2>
                        <p><?php esc_html_e('Your video stories can be on this site within a few minutes. All you need is an API token.', 'yourstoryz'); ?></p>
                    </div>
                    <div class="ys-onboarding__body">
                        <ol class="ys-onboarding__steps">
                            <li>
                                <strong><?php esc_html_e('Create an account', 'yourstoryz'); ?></strong>
                                <span><?php esc_html_e('On the website or in the app.', 'yourstoryz'); ?> <a href="<?php echo esc_url($urls['site']); ?>" target="_blank" rel="noopener noreferrer">yourstoryz.com</a></span>
                            </li>
                            <li>
                                <strong><?php esc_html_e('Create an API token', 'yourstoryz'); ?></strong>
                                <span><?php esc_html_e('Log in to the dashboard and go to Authentication → Personal Access Tokens.', 'yourstoryz'); ?></span>
                            </li>
                            <li>
                                <strong><?php esc_html_e('Paste the token here', 'yourstoryz'); ?></strong>
                                <span><?php esc_html_e('Then choose which stories to import.', 'yourstoryz'); ?></span>
                            </li>
                        </ol>
                        <div class="ys-onboarding__form">
                            <div class="ys-field">
                                <label class="ys-field__label" for="yourstoryz_token"><?php esc_html_e('API token', 'yourstoryz'); ?></label>
                                <input class="ys-input" type="password" id="yourstoryz_token" name="yourstoryz_token" value="" autocomplete="new-password" data-1p-ignore data-lpignore="true" spellcheck="false" required>
                                <p class="ys-field__hint"><?php esc_html_e('We test the connection right after saving.', 'yourstoryz'); ?></p>
                            </div>
                            <button type="submit" class="button button-primary ys-button"><?php esc_html_e('Connect', 'yourstoryz'); ?></button>
                        </div>
                    </div>
                    <div class="ys-onboarding__footer">
                        <span><?php esc_html_e('No app yet?', 'yourstoryz'); ?></span>
                        <a href="<?php echo esc_url($urls['app_store']); ?>" target="_blank" rel="noopener noreferrer"><img src="<?php echo esc_url($urls['app_store_badge']); ?>" alt="<?php esc_attr_e('Download on the App Store', 'yourstoryz'); ?>" height="34"></a>
                        <a href="<?php echo esc_url($urls['play_store']); ?>" target="_blank" rel="noopener noreferrer"><img src="<?php echo esc_url($urls['play_store_badge']); ?>" alt="<?php esc_attr_e('Get it on Google Play', 'yourstoryz'); ?>" height="34"></a>
                        <a class="ys-onboarding__help" href="<?php echo esc_url($urls['contact']); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Need help? Get in touch', 'yourstoryz'); ?></a>
                    </div>
                </section>

                <?php foreach ([['bron', __('2. Source', 'yourstoryz'), __('Choose a company and its departments once you are connected.', 'yourstoryz')], ['import', __('3. Import', 'yourstoryz'), __('Status, automatic import and interval.', 'yourstoryz')], ['weergave', __('4. Display', 'yourstoryz'), __('Autoplay and URL slug.', 'yourstoryz')]] as [$anchor, $title, $description]) { ?>
                    <section class="ys-card ys-card--locked" id="ys-<?php echo esc_attr($anchor); ?>">
                        <span class="dashicons dashicons-lock" aria-hidden="true"></span>
                        <div>
                            <h2 class="ys-card__title"><?php echo esc_html($title); ?></h2>
                            <p class="ys-card__description"><?php echo esc_html($description); ?></p>
                        </div>
                    </section>
                <?php } ?>
                <p class="ys-footnote"><?php esc_html_e('Thumbnails are saved in the media library. Videos are not stored locally and play from YourStoryz.', 'yourstoryz'); ?></p>
            <?php } else { ?>
                <section class="ys-card" id="ys-verbinding">
                    <div class="ys-card__head">
                        <div>
                            <h2 class="ys-card__title"><?php esc_html_e('1. Connection', 'yourstoryz'); ?></h2>
                            <p class="ys-card__description"><?php esc_html_e('The API token links this site to your YourStoryz account.', 'yourstoryz'); ?></p>
                        </div>
                    </div>
                    <div class="ys-row ys-row--end">
                        <div class="ys-field ys-grow">
                            <label class="ys-field__label" for="yourstoryz_token"><?php esc_html_e('API token', 'yourstoryz'); ?></label>
                            <input class="ys-input" type="password" id="yourstoryz_token" name="yourstoryz_token" value="" placeholder="<?php echo esc_attr($view['masked']); ?>" autocomplete="new-password" data-1p-ignore data-lpignore="true" spellcheck="false">
                            <p class="ys-field__hint"><?php esc_html_e('Token saved. Paste a new token to replace it.', 'yourstoryz'); ?></p>
                        </div>
                        <button type="submit" class="button ys-button ys-button--secondary" form="ys-test-form"><?php esc_html_e('Test connection', 'yourstoryz'); ?></button>
                    </div>
                    <div class="ys-row ys-card__foot">
                        <span class="ys-muted"><?php esc_html_e('Lost your token or has it expired? Create a new token on the YourStoryz dashboard.', 'yourstoryz'); ?></span>
                        <button type="submit" class="ys-link-danger" form="ys-disconnect-form" data-ys-confirm><?php esc_html_e('Disconnect', 'yourstoryz'); ?></button>
                    </div>
                </section>

                <section class="ys-card" id="ys-bron">
                    <div class="ys-card__head">
                        <div>
                            <h2 class="ys-card__title"><?php esc_html_e('2. Source', 'yourstoryz'); ?></h2>
                            <p class="ys-card__description"><?php esc_html_e('Which stories are imported.', 'yourstoryz'); ?></p>
                        </div>
                        <button type="submit" class="ys-link" form="ys-refresh-form"><span class="dashicons dashicons-update" aria-hidden="true"></span><?php esc_html_e('Refresh lists', 'yourstoryz'); ?></button>
                    </div>
                    <?php if ($source['notice'] !== null) { ?>
                        <div class="notice notice-<?php echo esc_attr($source['notice']['type']); ?> inline"><p><?php echo esc_html($source['notice']['message']); ?></p></div>
                    <?php } ?>
                    <?php if ($source['companies'] !== [] && ! $source['departments_failed']) { ?>
                        <div class="ys-field">
                            <label class="ys-field__label" for="yourstoryz_company_id"><?php esc_html_e('Company', 'yourstoryz'); ?></label>
                            <select class="ys-input" id="yourstoryz_company_id" name="yourstoryz_company_id">
                                <?php if ($source['company'] === 0) { ?>
                                    <option value=""><?php esc_html_e('Choose a company', 'yourstoryz'); ?></option>
                                <?php } ?>
                                <?php foreach ($source['companies'] as $company) { ?>
                                    <option value="<?php echo esc_attr((string) $company['id']); ?>"<?php selected($company['id'], $source['company']); ?>><?php echo esc_html($company['name']); ?></option>
                                <?php } ?>
                            </select>
                            <p class="ys-field__hint"><?php esc_html_e('The departments load as soon as you choose.', 'yourstoryz'); ?></p>
                        </div>
                        <div class="ys-divider"></div>
                        <label class="ys-toggle">
                            <span class="ys-toggle__text">
                                <span class="ys-toggle__label"><?php esc_html_e("Import the company's own stories", 'yourstoryz'); ?></span>
                                <span class="ys-toggle__hint"><?php esc_html_e('Stories posted on the company itself, not in one of its departments.', 'yourstoryz'); ?></span>
                            </span>
                            <input type="checkbox" class="ys-toggle__input" id="yourstoryz_include_company" name="yourstoryz_include_company" value="1"<?php checked($source['include_company']); ?>>
                            <span class="ys-toggle__switch" aria-hidden="true"></span>
                        </label>
                        <div class="ys-divider"></div>
                        <fieldset class="ys-field">
                            <legend class="ys-field__label"><?php esc_html_e('Departments', 'yourstoryz'); ?></legend>
                            <div class="ys-segmented">
                                <?php foreach ([Source::DEPARTMENTS_NONE => __('None', 'yourstoryz'), Source::DEPARTMENTS_ALL => __('All', 'yourstoryz'), Source::DEPARTMENTS_SELECTED => __('Selected', 'yourstoryz')] as $value => $label) { ?>
                                    <label>
                                        <input type="radio" name="yourstoryz_departments" value="<?php echo esc_attr($value); ?>"<?php checked($source['department_mode'], $value); ?>>
                                        <span><?php echo esc_html($label); ?></span>
                                    </label>
                                <?php } ?>
                            </div>
                            <p class="ys-field__hint" data-ys-departments-hint><?php esc_html_e('With "All", departments added later are imported too. Each department gets its own page.', 'yourstoryz'); ?></p>
                        </fieldset>
                        <fieldset class="ys-checklist" data-ys-department-list<?php echo $source['department_mode'] === Source::DEPARTMENTS_SELECTED ? '' : ' hidden'; ?>>
                            <legend class="screen-reader-text"><?php esc_html_e('Selected departments', 'yourstoryz'); ?></legend>
                            <?php foreach ($source['departments'] as $department) { ?>
                                <label>
                                    <input type="checkbox" name="yourstoryz_department_ids[]" value="<?php echo esc_attr((string) $department['id']); ?>"<?php checked(in_array($department['id'], $source['department_ids'], true)); ?>>
                                    <span><?php echo esc_html($department['name']); ?></span>
                                </label>
                            <?php } ?>
                            <p class="ys-muted" data-ys-no-departments<?php echo $source['departments'] === [] ? '' : ' hidden'; ?>><?php esc_html_e('This company has no departments.', 'yourstoryz'); ?></p>
                        </fieldset>
                    <?php } ?>
                </section>

                <section class="ys-card" id="ys-import">
                    <div class="ys-card__head">
                        <div>
                            <h2 class="ys-card__title"><?php esc_html_e('3. Import', 'yourstoryz'); ?></h2>
                            <p class="ys-card__description"><?php esc_html_e('How and when new stories come in.', 'yourstoryz'); ?></p>
                        </div>
                    </div>
                    <fieldset class="ys-field">
                        <legend class="ys-field__label"><?php esc_html_e('Status of new stories', 'yourstoryz'); ?></legend>
                        <div class="ys-segmented">
                            <?php foreach (['draft' => __('Draft, review first', 'yourstoryz'), 'publish' => __('Publish immediately', 'yourstoryz')] as $value => $label) { ?>
                                <label>
                                    <input type="radio" name="yourstoryz_import_status" value="<?php echo esc_attr($value); ?>"<?php checked($view['import_status'], $value); ?>>
                                    <span><?php echo esc_html($label); ?></span>
                                </label>
                            <?php } ?>
                        </div>
                        <p class="ys-field__hint"><?php esc_html_e('As a draft, you can check each story before it goes live.', 'yourstoryz'); ?></p>
                    </fieldset>
                    <div class="ys-divider"></div>
                    <label class="ys-toggle">
                        <span class="ys-toggle__text">
                            <span class="ys-toggle__label"><?php esc_html_e('Import automatically', 'yourstoryz'); ?></span>
                            <span class="ys-toggle__hint"><?php esc_html_e('New stories are fetched in the background.', 'yourstoryz'); ?></span>
                        </span>
                        <input type="checkbox" class="ys-toggle__input" id="yourstoryz_auto_import" name="yourstoryz_auto_import" value="1"<?php checked($view['auto_import']); ?>>
                        <span class="ys-toggle__switch" aria-hidden="true"></span>
                    </label>
                    <div class="ys-inset" data-ys-interval<?php echo $view['auto_import'] ? '' : ' hidden'; ?>>
                        <div class="ys-field">
                            <label class="ys-field__label" for="yourstoryz_import_interval"><?php esc_html_e('How often', 'yourstoryz'); ?></label>
                            <select class="ys-input" id="yourstoryz_import_interval" name="yourstoryz_import_interval">
                                <?php foreach ($view['intervals'] as $value => $label) { ?>
                                    <option value="<?php echo esc_attr($value); ?>"<?php selected($view['interval'], $value); ?>><?php echo esc_html($label); ?></option>
                                <?php } ?>
                            </select>
                        </div>
                        <?php if ($view['next_import'] !== null) { ?>
                            <p class="ys-muted"><?php esc_html_e('Next import:', 'yourstoryz'); ?> <strong><?php echo esc_html($view['next_import']); ?></strong></p>
                        <?php } ?>
                    </div>
                    <div class="ys-row ys-card__foot">
                        <button type="submit" class="button ys-button ys-button--secondary" form="ys-import-form"><?php esc_html_e('Import now', 'yourstoryz'); ?></button>
                        <span class="ys-muted"><?php esc_html_e('Fetches new stories right away, regardless of the schedule.', 'yourstoryz'); ?></span>
                    </div>
                </section>

                <section class="ys-card" id="ys-weergave">
                    <div class="ys-card__head">
                        <div>
                            <h2 class="ys-card__title"><?php esc_html_e('4. Display', 'yourstoryz'); ?></h2>
                            <p class="ys-card__description"><?php esc_html_e('How stories appear on your site.', 'yourstoryz'); ?></p>
                        </div>
                    </div>
                    <label class="ys-toggle">
                        <span class="ys-toggle__text">
                            <span class="ys-toggle__label"><?php esc_html_e('Play videos automatically', 'yourstoryz'); ?></span>
                            <span class="ys-toggle__hint"><?php esc_html_e('Videos start muted as soon as the story comes into view.', 'yourstoryz'); ?></span>
                        </span>
                        <input type="checkbox" class="ys-toggle__input" id="yourstoryz_autoplay" name="yourstoryz_autoplay" value="1"<?php checked($view['autoplay']); ?>>
                        <span class="ys-toggle__switch" aria-hidden="true"></span>
                    </label>
                    <div class="ys-divider"></div>
                    <div class="ys-field">
                        <label class="ys-field__label" for="yourstoryz_slug"><?php esc_html_e('URL slug', 'yourstoryz'); ?></label>
                        <div class="ys-affix">
                            <span class="ys-affix__prefix"><?php echo esc_html(preg_replace('#^https?://#', '', $view['archive_prefix'] ?? home_url('/'))); ?></span>
                            <input class="ys-affix__input" type="text" id="yourstoryz_slug" name="yourstoryz_slug" value="<?php echo esc_attr($view['slug']); ?>" placeholder="<?php echo esc_attr(Settings::DEFAULT_SLUG); ?>" spellcheck="false">
                            <?php if ($view['archive_suffix'] !== '') { ?>
                                <span class="ys-affix__suffix"><?php echo esc_html($view['archive_suffix']); ?></span>
                            <?php } ?>
                        </div>
                        <p class="ys-field__hint">
                            <?php esc_html_e('Stories are at', 'yourstoryz'); ?>
                            <a href="<?php echo esc_url($view['archive_url']); ?>" target="_blank" rel="noopener noreferrer" data-ys-slug-preview<?php echo $view['archive_prefix'] !== null ? ' data-ys-prefix="'.esc_attr($view['archive_prefix']).'" data-ys-suffix="'.esc_attr($view['archive_suffix']).'"' : ''; ?>><?php echo esc_html($view['archive_url']); ?></a>.
                            <?php esc_html_e('Links to the old slug stop working after a change.', 'yourstoryz'); ?>
                        </p>
                    </div>
                </section>
            <?php } ?>

            <?php if ($connected) { ?>
                <div class="ys-savebar">
                    <span class="ys-badge ys-badge--warning ys-savebar__dirty"><?php esc_html_e('Unsaved changes', 'yourstoryz'); ?></span>
                    <a class="ys-savebar__cancel" href="<?php echo esc_url(add_query_arg('page', Menu::SLUG, admin_url('admin.php'))); ?>"><?php esc_html_e('Cancel', 'yourstoryz'); ?></a>
                    <button type="submit" class="button button-primary ys-button"><?php esc_html_e('Save changes', 'yourstoryz'); ?></button>
                </div>
            <?php } ?>
        </form>
    </div>

    <?php if ($connected) { ?>
        <div hidden>
            <?php foreach (['ys-test-form' => SettingsPage::ACTION_TEST, 'ys-disconnect-form' => SettingsPage::ACTION_DISCONNECT, 'ys-refresh-form' => SettingsPage::ACTION_REFRESH, 'ys-import-form' => PreviewPage::ACTION_IMPORT] as $formId => $action) { ?>
                <form id="<?php echo esc_attr($formId); ?>" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="<?php echo esc_attr($action); ?>">
                    <input type="hidden" name="yourstoryz_return" value="<?php echo esc_attr(Menu::SLUG); ?>">
                    <?php wp_nonce_field($action, '_wpnonce', true, true); ?>
                </form>
            <?php } ?>
        </div>
    <?php } ?>
</div>
