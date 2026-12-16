<?php

declare(strict_types=1);

namespace YourStoryz\Import;

use WP_Post;
use YourStoryz\PostType;
use YourStoryz\StoryMeta;

/**
 * Remembers the source story id of permanently deleted story posts, so the importer does not recreate them once the
 * trash is emptied. Older versions saved a source|lang key per language post; such a key counts for its whole story.
 */
final class DeletedStories
{
    public const OPTION = 'yourstoryz_deleted_stories';

    public function register(): void
    {
        add_action('before_delete_post', [$this, 'record'], 10, 2);
    }

    public function record(int $postId, WP_Post $post): void
    {
        if ($post->post_type !== PostType::NAME) {
            return;
        }

        $sourceId = (string) get_post_meta($postId, StoryMeta::SOURCE_ID, true);

        if ($sourceId === '') {
            return;
        }

        $storyIds = $this->storyIds();

        if (in_array($sourceId, $storyIds, true)) {
            return;
        }

        $storyIds[] = $sourceId;

        update_option(self::OPTION, $storyIds, false);
    }

    /**
     * @return list<string>
     */
    public function storyIds(): array
    {
        $keys = get_option(self::OPTION, []);

        if (! is_array($keys)) {
            return [];
        }

        return array_values(array_unique(array_map(
            fn (string $key): string => explode('|', $key)[0],
            array_filter($keys, 'is_string'),
        )));
    }
}
