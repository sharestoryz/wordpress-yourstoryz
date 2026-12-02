<?php

declare(strict_types=1);

namespace YourStoryz;

use WP_Query;
use YourStoryz\Admin\Menu;

final class PostType
{
    public const NAME = 'yourstoryz_story';

    public function __construct(
        private readonly Settings $settings = new Settings,
    ) {}

    public static function activate(): void
    {
        (new self)->registerPostType();

        flush_rewrite_rules();
    }

    public static function deactivate(): void
    {
        unregister_post_type(self::NAME);

        flush_rewrite_rules();
    }

    public function register(): void
    {
        add_action('init', [$this, 'registerPostType']);
        add_action('init', [$this, 'flushPendingRewrite'], 20);
        add_action('pre_get_posts', [$this, 'includeStoriesInTagArchive']);
    }

    public function includeStoriesInTagArchive(WP_Query $query): void
    {
        if (is_admin() || ! $query->is_main_query() || ! $query->is_tag()) {
            return;
        }

        $postTypes = (array) ($query->get('post_type') ?: 'post');

        if (in_array('any', $postTypes, true)) {
            return;
        }

        $query->set('post_type', array_values(array_unique([...$postTypes, self::NAME])));
    }

    public function flushPendingRewrite(): void
    {
        if ($this->settings->consumeFlushRewrite()) {
            flush_rewrite_rules();
        }
    }

    public function registerPostType(): void
    {
        register_post_type(self::NAME, [
            'labels' => [
                'name' => __('Stories', 'yourstoryz'),
                'singular_name' => __('Story', 'yourstoryz'),
                'add_new_item' => __('Add new story', 'yourstoryz'),
                'edit_item' => __('Edit story', 'yourstoryz'),
                'new_item' => __('New story', 'yourstoryz'),
                'view_item' => __('View story', 'yourstoryz'),
                'search_items' => __('Search stories', 'yourstoryz'),
                'not_found' => __('No stories found', 'yourstoryz'),
                'not_found_in_trash' => __('No stories found in Trash', 'yourstoryz'),
                'all_items' => __('All stories', 'yourstoryz'),
                'menu_name' => __('Stories', 'yourstoryz'),
            ],
            'public' => true,
            'has_archive' => true,
            'show_in_rest' => true,
            'show_in_menu' => Menu::SLUG,
            'rewrite' => ['slug' => $this->settings->slug()],
            'supports' => ['title', 'editor', 'excerpt', 'thumbnail'],
            'taxonomies' => ['post_tag'],
        ]);

        register_taxonomy_for_object_type('post_tag', self::NAME);
    }
}
