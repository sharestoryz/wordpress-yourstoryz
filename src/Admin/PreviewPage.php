<?php

declare(strict_types=1);

namespace YourStoryz\Admin;

use YourStoryz\Api\ApiException;
use YourStoryz\Api\SourceStory;
use YourStoryz\Import\ImportResult;
use YourStoryz\Import\ImportRunner;
use YourStoryz\Source;
use YourStoryz\SourceSettings;
use YourStoryz\StoryCatalog;

final class PreviewPage
{
    public const SLUG = 'yourstoryz-preview';

    public const ACTION_REFRESH = 'yourstoryz_refresh_preview';

    public const ACTION_IMPORT = 'yourstoryz_import_now';

    private const MAX_MESSAGES = 5;

    public function __construct(
        private readonly SourceSettings $source,
        private readonly StoryCatalog $catalog,
        private readonly ImportRunner $runner,
        private readonly Notices $notices = new Notices,
        private readonly AdminAction $adminAction = new AdminAction,
    ) {}

    public function register(): void
    {
        add_action('admin_post_'.self::ACTION_REFRESH, [$this, 'handleRefresh']);
        add_action('admin_post_'.self::ACTION_IMPORT, [$this, 'handleImport']);
    }

    public function handleRefresh(): void
    {
        $this->adminAction->authorize(self::ACTION_REFRESH);

        $source = $this->source->source();

        if ($source instanceof Source) {
            $this->catalog->refresh($source);
            $this->notices->flash('success', __('Preview refreshed.', 'yourstoryz'));
        }

        $this->adminAction->redirect(self::SLUG);
    }

    public function handleImport(): void
    {
        $this->adminAction->authorize(self::ACTION_IMPORT);

        $outcome = $this->runner->run();
        $result = $outcome['result'];

        if ($result instanceof ImportResult) {
            $summary = sprintf(
                /* translators: 1: Number of created stories, 2: Number of skipped stories, 3: Number of failed stories. */ __('%1$d created, %2$d skipped, %3$d failed', 'yourstoryz'),
                $result->created,
                $result->skipped,
                $result->failed,
            );
            $messages = array_slice($result->messages, 0, self::MAX_MESSAGES);

            $this->notices->flash(
                $result->failed > 0 ? 'error' : 'success',
                implode(' · ', array_merge([$summary], $messages)),
            );
        } else {
            $this->notices->flash('error', match ($outcome['status']) {
                ImportRunner::STATUS_LOCKED => __('An import is already running', 'yourstoryz'),
                ImportRunner::STATUS_NO_TOKEN => __('No token is set; nothing was imported.', 'yourstoryz'),
                ImportRunner::STATUS_NO_SOURCE => __('No source has been chosen yet; nothing was imported.', 'yourstoryz'),
                default => sprintf(/* translators: %s: Error message. */ __('Import failed: %s', 'yourstoryz'), $outcome['message']),
            });
        }

        $returnTo = ($_POST['yourstoryz_return'] ?? '') === Menu::SLUG ? Menu::SLUG : self::SLUG;
        $this->adminAction->redirect($returnTo);
    }

    public function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap"><h1>'.esc_html__('Preview', 'yourstoryz').'</h1>';
        $this->notices->render();

        $source = $this->source->source();

        if (! $source instanceof Source) {
            printf(
                '<p>%s <a href="%s">%s</a></p></div>',
                esc_html__('No source has been chosen yet.', 'yourstoryz'),
                esc_url(add_query_arg('page', Menu::SLUG, admin_url('admin.php'))),
                esc_html__('Choose a source under Settings', 'yourstoryz'),
            );

            return;
        }

        try {
            $result = $this->catalog->load($source);
        } catch (ApiException $exception) {
            printf('<div class="notice notice-error inline"><p>%s</p></div></div>', esc_html($exception->userMessage()));

            return;
        }

        printf(
            '<p>%s</p>',
            esc_html(sprintf(
                /* translators: 1: Number of video stories, 2: Number of skipped media stories. */ __('%1$d video stories · %2$d media stories skipped', 'yourstoryz'),
                count($result['stories']),
                $result['skipped'],
            )),
        );

        $this->adminAction->formOpen(self::ACTION_REFRESH);
        submit_button(__('Refresh', 'yourstoryz'), 'secondary');
        echo '</form>';

        $this->adminAction->formOpen(self::ACTION_IMPORT);
        submit_button(__('Import now', 'yourstoryz'));
        echo '</form>';

        echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr>';

        $headings = [
            '',
            __('Title', 'yourstoryz'),
            __('Department', 'yourstoryz'),
            __('Orientation', 'yourstoryz'),
            __('Languages', 'yourstoryz'),
            __('Author', 'yourstoryz'),
            __('Updated', 'yourstoryz'),
        ];

        foreach ($headings as $heading) {
            echo '<th>'.esc_html($heading).'</th>';
        }

        echo '</tr></thead><tbody>';

        foreach ($result['stories'] as $story) {
            $this->row($story);
        }

        echo '</tbody></table></div></div>';
    }

    private function row(SourceStory $story): void
    {
        $thumbnail = $story->video->thumbnailUrl === ''
            ? ''
            : sprintf(
                '<img src="%s" alt="" width="64" loading="lazy">',
                esc_url($story->video->thumbnailUrl),
            );

        $languages = implode(', ', array_map(
            fn ($content): string => $content->lang.'·'.$content->type,
            $story->video->contents,
        ));

        $orientation = match ($story->video->orientation) {
            'horizontal' => __('horizontal', 'yourstoryz'),
            'vertical' => __('vertical', 'yourstoryz'),
            null => __('unknown', 'yourstoryz'),
            default => $story->video->orientation,
        };

        $timestamp = strtotime($story->updatedAt);

        printf(
            '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
            $thumbnail,
            esc_html($story->title),
            esc_html($story->departmentId === null ? __('Company', 'yourstoryz') : $story->departmentName),
            esc_html($orientation),
            esc_html($languages === '' ? __('no texts', 'yourstoryz') : $languages),
            esc_html($story->author ?? __('unknown', 'yourstoryz')),
            esc_html($timestamp ? wp_date('d-m-Y H:i', $timestamp) : $story->updatedAt),
        );
    }
}
