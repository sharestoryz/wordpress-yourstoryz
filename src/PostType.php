<?php

declare(strict_types=1);

namespace YourStoryz;

use WP_Query;

final class PostType
{
    public const NAME = 'yourstoryz_story';

    /**
     * The YourStoryz department a story came from; its page lives at /<story slug>/department/<department>/.
     */
    public const DEPARTMENT = 'yourstoryz_department';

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
        unregister_taxonomy(self::DEPARTMENT);

        flush_rewrite_rules();
    }

    public function register(): void
    {
        add_action('init', [$this, 'registerPostType']);
        add_action('init', [$this, 'flushPendingRewrite'], 20);
        add_action('pre_get_posts', [$this, 'includeStoriesInTagArchive']);
    }

    /**
     * The story overview or the page of one department; both show stories through StoryPage::archive().
     */
    public static function isArchive(): bool
    {
        return is_post_type_archive(self::NAME) || is_tax(self::DEPARTMENT);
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

    /**
     * Registers the department taxonomy first: rewrite rules are matched in registration order, and the story's
     * attachment rule (<slug>/<story>/<attachment>/) would otherwise claim /<slug>/department/<department>/.
     *
     * Stories come only from the import, so nobody may create one. Passing capabilities switches map_meta_cap off
     * unless it is set, and then nobody could edit a story either.
     */
    public function registerPostType(): void
    {
        register_taxonomy(self::DEPARTMENT, self::NAME, [
            'labels' => [
                'name' => __('Departments', 'yourstoryz'),
                'singular_name' => __('Department', 'yourstoryz'),
                'search_items' => __('Search departments', 'yourstoryz'),
                'all_items' => __('All departments', 'yourstoryz'),
                'edit_item' => __('Edit department', 'yourstoryz'),
                'view_item' => __('View department', 'yourstoryz'),
                'update_item' => __('Update department', 'yourstoryz'),
                'add_new_item' => __('Add new department', 'yourstoryz'),
                'new_item_name' => __('New department name', 'yourstoryz'),
                'not_found' => __('No departments found', 'yourstoryz'),
                'back_to_items' => __('Go to departments', 'yourstoryz'),
                'menu_name' => __('Departments', 'yourstoryz'),
            ],
            'public' => true,
            'hierarchical' => false,
            'show_in_rest' => true,
            'show_admin_column' => true,
            'rewrite' => ['slug' => $this->settings->slug().'/department'],
        ]);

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
            'show_in_menu' => true,
            'menu_position' => 6,
            'menu_icon' => 'dashicons-format-video',
            'capabilities' => ['create_posts' => 'do_not_allow'],
            'map_meta_cap' => true,
            'rewrite' => ['slug' => $this->settings->slug()],
            'supports' => ['title', 'editor', 'excerpt', 'thumbnail'],
            'taxonomies' => ['post_tag', self::DEPARTMENT],
        ]);

        register_taxonomy_for_object_type('post_tag', self::NAME);
    }
}
