<?php

declare(strict_types=1);

namespace YourStoryz\Frontend;

use WP_Post;
use WP_Query;
use YourStoryz\PostType;
use YourStoryz\StoryMeta;

final class ReelsBlock
{
    private const DEFAULT_COUNT = 8;

    private const MIN_COUNT = 3;

    private const MAX_COUNT = 20;

    private const EXCERPT_WORDS = 30;

    public function __construct(
        private readonly TemplateLoader $loader = new TemplateLoader,
        private readonly string $directory = YOURSTORYZ_DIR,
    ) {}

    public function register(): void
    {
        add_action('init', [$this, 'registerBlock']);
    }

    public function registerBlock(): void
    {
        register_block_type($this->directory.'blocks/reels', [
            'render_callback' => [$this, 'render'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function render(array $attributes = []): string
    {
        $count = max(self::MIN_COUNT, min(self::MAX_COUNT, (int) ($attributes['count'] ?? self::DEFAULT_COUNT)));
        $tag = sanitize_title((string) ($attributes['tag'] ?? ''));
        $showTagFilter = (bool) ($attributes['showTagFilter'] ?? true);
        $showArchiveLink = (bool) ($attributes['showArchiveLink'] ?? true);
        $preview = (bool) ($attributes['preview'] ?? true);
        $openInPlayer = (bool) ($attributes['openInPlayer'] ?? true);

        $queryArgs = [
            'post_type' => PostType::NAME,
            'post_status' => 'publish',
            'has_password' => false,
            'meta_query' => [
                ['key' => StoryMeta::ORIENTATION, 'value' => 'vertical'],
            ],
            'orderby' => 'date',
            'order' => 'DESC',
            'posts_per_page' => $count,
            'no_found_rows' => true,
        ];

        if ($tag !== '') {
            $queryArgs['tag'] = $tag;
        }

        $taxQuery = StoriesFrom::taxQuery($attributes);

        if ($taxQuery !== []) {
            $queryArgs['tax_query'] = $taxQuery;
        }

        $reels = array_map($this->reel(...), (new WP_Query($queryArgs))->posts);

        if ($reels === []) {
            return sprintf('<div %s><p>%s</p></div>', get_block_wrapper_attributes(['class' => 'ys-reels']), esc_html__('There are no stories yet.', 'yourstoryz'));
        }

        $archiveLink = $showArchiveLink ? StoriesFrom::archiveLink($attributes) : false;
        $filterTags = $showTagFilter ? $this->filterTags($reels) : [];

        ob_start();

        $this->loader->part('reels', [
            'reels' => $reels,
            'filter_tags' => count($filterTags) >= 2 ? $filterTags : [],
            'archive_url' => $archiveLink === false ? '' : $archiveLink,
            'preview' => $preview,
            'open_in_player' => $openInPlayer,
            'json' => $this->payload($reels),
        ]);

        wp_enqueue_style(Assets::HANDLE);
        wp_enqueue_script(Assets::REELS_HANDLE);

        return sprintf('<div %s>%s</div>', get_block_wrapper_attributes([
            'class' => 'ys-reels',
            'data-ys-reels' => '',
            'data-ys-preview' => $preview ? '1' : '0',
            'data-ys-player' => $openInPlayer ? '1' : '0',
        ]), (string) ob_get_clean());
    }

    /**
     * Tag names arrive HTML-encoded from WordPress, so they are decoded here for the filter to compare and for the attributes and the player to escape once.
     *
     * @return array<string, mixed>
     */
    private function reel(WP_Post $post): array
    {
        return StoryCard::fromPost($post) + [
            'video_url' => (string) get_post_meta($post->ID, StoryMeta::VIDEO_URL, true),
            'excerpt' => StoryCard::excerpt($post, self::EXCERPT_WORDS),
            'tags' => array_map(
                fn (array $tag): array => ['name' => html_entity_decode($tag['name'], ENT_QUOTES, 'UTF-8')] + $tag,
                StoryCard::tags($post->ID),
            ),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $reels
     * @return list<string>
     */
    private function filterTags(array $reels): array
    {
        $names = [];

        foreach ($reels as $reel) {
            foreach ($reel['tags'] as $tag) {
                $names[strtolower($tag['name'])] ??= $tag['name'];
            }
        }

        return array_values($names);
    }

    /**
     * The player reads this list as JSON, so the text is decoded once here and set as text in the browser.
     * The hex flags keep a story title from closing the script element.
     *
     * @param  list<array<string, mixed>>  $reels
     */
    private function payload(array $reels): string
    {
        return (string) wp_json_encode(array_map(fn (array $reel): array => [
            'url' => $reel['url'],
            'title' => html_entity_decode($reel['title'], ENT_QUOTES, 'UTF-8'),
            'excerpt' => html_entity_decode($reel['excerpt'], ENT_QUOTES, 'UTF-8'),
            'thumbnail_url' => $reel['thumbnail_url'],
            'video_url' => esc_url_raw($reel['video_url']),
            'date' => $reel['date'],
            'date_iso' => $reel['date_iso'],
            'lang' => $reel['lang'],
            'tags' => $reel['tags'],
        ], $reels), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }
}
