<?php

declare(strict_types=1);

namespace YourStoryz\Import;

use DateTimeZone;
use Throwable;
use WP_Error;
use YourStoryz\Api\SourceStory;
use YourStoryz\PostType;
use YourStoryz\Settings;
use YourStoryz\StoryMeta;

/**
 * Writes one post per source story, in the site language (see PostPlanner). Takes stories (not the catalog) so the
 * caller decides which stories to import. A story that already has a post is skipped, also when older versions gave it
 * one post per language. Keeps per-run state: not re-entrant. Only a post whose first thumbnail download failed is
 * flagged and retried on later imports, so a featured image an editor removed is not added back. A story from a
 * department gets that department's term (see DepartmentTerms).
 */
final class Importer
{
    /** @var array<string, list<int>> source story id => its post ids, none for a permanently deleted story */
    private array $existing = [];

    /** @var array<int, int|null> video id => attachment id, null when the sideload failed */
    private array $attachments = [];

    private int $created = 0;

    private int $skipped = 0;

    private int $failed = 0;

    /** @var list<string> */
    private array $messages = [];

    public function __construct(
        private readonly PostPlanner $planner = new PostPlanner,
        private readonly Settings $settings = new Settings,
        private readonly DeletedStories $deletedStories = new DeletedStories,
        private readonly LegacyImports $legacyImports = new LegacyImports,
        private readonly DepartmentTerms $departmentTerms = new DepartmentTerms,
    ) {}

    /**
     * Trashed posts count as existing, so a story an editor trashed is not recreated.
     *
     * @param  list<SourceStory>  $stories
     */
    public function import(array $stories): ImportResult
    {
        $this->created = 0;
        $this->skipped = 0;
        $this->failed = 0;
        $this->messages = [];

        $siteLang = strtolower(explode('_', get_locale())[0]);

        global $wpdb;

        $postRows = $wpdb->get_results($wpdb->prepare(
            "SELECT posts.ID AS post_id, source.meta_value AS source_id
            FROM {$wpdb->posts} AS posts
            INNER JOIN {$wpdb->postmeta} AS source ON source.post_id = posts.ID AND source.meta_key = %s
            WHERE posts.post_type = %s AND posts.post_status != 'auto-draft'",
            StoryMeta::SOURCE_ID,
            PostType::NAME,
        ));

        $existing = [];

        foreach ((array) $postRows as $row) {
            $existing[(string) $row->source_id][] = (int) $row->post_id;
        }

        $this->existing = $existing + array_fill_keys($this->deletedStories->storyIds(), []);

        $attachmentRows = $wpdb->get_results($wpdb->prepare(
            "SELECT video.meta_value AS video_id, MIN(posts.ID) AS attachment_id
            FROM {$wpdb->posts} AS posts
            INNER JOIN {$wpdb->postmeta} AS video ON video.post_id = posts.ID AND video.meta_key = %s
            WHERE posts.post_type = 'attachment'
            GROUP BY video.meta_value",
            StoryMeta::VIDEO_ID,
        ));

        $this->attachments = [];

        foreach ((array) $attachmentRows as $row) {
            $this->attachments[(int) $row->video_id] = (int) $row->attachment_id;
        }

        foreach ($stories as $story) {
            try {
                $draft = $this->planner->plan($story, $siteLang);
            } catch (Throwable $throwable) {
                $this->fail(sprintf(/* translators: 1: Story ID, 2: Error message. */ __('Story %1$d: %2$s', 'yourstoryz'), $story->id, $throwable->getMessage()));

                continue;
            }

            $this->importDraft($story, $draft);
        }

        return new ImportResult($this->created, $this->skipped, $this->failed, $this->messages);
    }

    /**
     * Looks up the department of every story, also a skipped one, so a renamed department gets its new name.
     */
    private function importDraft(SourceStory $story, PostDraft $draft): void
    {
        $key = (string) $story->id;
        $departmentTermId = $story->departmentId === null ? null : $this->departmentTerms->termId($story->departmentId, $story->departmentName);

        if (isset($this->existing[$key]) || $this->legacyImports->contains($story->id, $story->video->id, $draft->contentId)) {
            $this->skipped++;

            foreach ($this->existing[$key] ?? [] as $existingPostId) {
                if (
                    $story->video->thumbnailUrl !== ''
                    && get_post_meta($existingPostId, StoryMeta::THUMBNAIL_FAILED, true) !== ''
                    && get_post_status($existingPostId) !== 'trash'
                    && ! has_post_thumbnail($existingPostId)
                ) {
                    $this->attachThumbnail($story, $draft, $existingPostId);
                }

                if ($departmentTermId !== null && get_post_meta($existingPostId, StoryMeta::DEPARTMENT_ID, true) === '') {
                    $this->assignDepartment($story, $draft, $departmentTermId, $existingPostId);
                }
            }

            return;
        }

        try {
            $postArguments = [
                'post_type' => PostType::NAME,
                'post_status' => $this->settings->importStatus(),
                'post_title' => wp_strip_all_tags($draft->title),
                'post_content' => wp_kses_post($draft->content),
                'meta_input' => $draft->meta,
            ];

            $date = $draft->date === '' ? false : date_create_immutable($draft->date);

            if ($date !== false) {
                $postArguments['post_date'] = $date->setTimezone(wp_timezone())->format('Y-m-d H:i:s');
                $postArguments['post_date_gmt'] = $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            }

            $postId = wp_insert_post(wp_slash($postArguments), true);

            if ($postId instanceof WP_Error) {
                $this->fail(sprintf(/* translators: 1: Story ID, 2: Language code, 3: Error message. */ __('Story %1$d (%2$s): %3$s', 'yourstoryz'), $story->id, $draft->lang, $postId->get_error_message()));

                return;
            }

            $this->existing[$key] = [$postId];
            $this->created++;

            $termResult = wp_set_post_terms($postId, $draft->tags, 'post_tag');

            if ($termResult instanceof WP_Error) {
                $this->messages[] = sprintf(/* translators: 1: Story ID, 2: Language code, 3: Error message. */ __('Story %1$d (%2$s): tags not saved: %3$s', 'yourstoryz'), $story->id, $draft->lang, $termResult->get_error_message());
            }

            if ($departmentTermId !== null) {
                $this->assignDepartment($story, $draft, $departmentTermId, $postId);
            }

            $this->attachThumbnail($story, $draft, $postId);
        } catch (Throwable $throwable) {
            $this->fail(sprintf(/* translators: 1: Story ID, 2: Language code, 3: Error message. */ __('Story %1$d (%2$s): %3$s', 'yourstoryz'), $story->id, $draft->lang, $throwable->getMessage()));
        }
    }

    /**
     * Also gives a post imported before departments existed its department. The post remembers that it got one, so a
     * department an editor removes is not added back.
     */
    private function assignDepartment(SourceStory $story, PostDraft $draft, int|WP_Error $termId, int $postId): void
    {
        $termResult = $termId instanceof WP_Error ? $termId : wp_set_object_terms($postId, [$termId], PostType::DEPARTMENT);

        if ($termResult instanceof WP_Error) {
            $this->messages[] = sprintf(/* translators: 1: Story ID, 2: Language code, 3: Error message. */ __('Story %1$d (%2$s): department not saved: %3$s', 'yourstoryz'), $story->id, $draft->lang, $termResult->get_error_message());

            return;
        }

        update_post_meta($postId, StoryMeta::DEPARTMENT_ID, (string) $story->departmentId);
    }

    private function attachThumbnail(SourceStory $story, PostDraft $draft, int $postId): void
    {
        $videoId = $story->video->id;

        if (! array_key_exists($videoId, $this->attachments)) {
            if (! function_exists('media_sideload_image')) {
                require_once ABSPATH.'wp-admin/includes/media.php';
                require_once ABSPATH.'wp-admin/includes/file.php';
                require_once ABSPATH.'wp-admin/includes/image.php';
            }

            try {
                $attachmentId = media_sideload_image($story->video->thumbnailUrl, $postId, $draft->title, 'id');
            } catch (Throwable $throwable) {
                $attachmentId = new WP_Error('sideload_exception', $throwable->getMessage());
            }

            if ($attachmentId instanceof WP_Error) {
                $this->messages[] = sprintf(/* translators: 1: Story ID, 2: Language code, 3: Error message. */ __('Story %1$d (%2$s): thumbnail not downloaded: %3$s', 'yourstoryz'), $story->id, $draft->lang, $attachmentId->get_error_message());
                $this->attachments[$videoId] = null;
            } else {
                update_post_meta($attachmentId, StoryMeta::VIDEO_ID, (string) $videoId);
                $this->attachments[$videoId] = (int) $attachmentId;
            }
        }

        if ($this->attachments[$videoId] === null) {
            update_post_meta($postId, StoryMeta::THUMBNAIL_FAILED, '1');
        } else {
            set_post_thumbnail($postId, $this->attachments[$videoId]);
            delete_post_meta($postId, StoryMeta::THUMBNAIL_FAILED);
        }
    }

    private function fail(string $message): void
    {
        $this->failed++;
        $this->messages[] = $message;
    }
}
