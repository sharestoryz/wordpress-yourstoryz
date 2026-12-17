<?php

declare(strict_types=1);

namespace YourStoryz\Frontend;

use WP_Post;
use WP_Query;
use YourStoryz\PostType;
use YourStoryz\StoryMeta;

/**
 * Renders the single story page and the story overview, which also serves as the page of one department. Classic
 * themes call it from the PHP templates, block themes through the yourstoryz/current-story and yourstoryz/all-stories
 * blocks in the plugin's block templates, so both get the same markup.
 */
final class StoryPage
{
    private const RELATED_COUNT = 3;

    private const EXCERPT_WORDS = 28;

    public function __construct(
        private readonly TemplateLoader $loader = new TemplateLoader,
        private readonly string $directory = YOURSTORYZ_DIR,
        private readonly ?bool $editing = null,
    ) {}

    public function register(): void
    {
        add_action('init', [$this, 'registerBlocks']);
    }

    public function registerBlocks(): void
    {
        register_block_type($this->directory.'blocks/current-story', [
            'render_callback' => [$this, 'renderCurrentStory'],
        ]);

        register_block_type($this->directory.'blocks/all-stories', [
            'render_callback' => [$this, 'renderAllStories'],
        ]);
    }

    public function renderCurrentStory(): string
    {
        if ($this->isEditing()) {
            return $this->placeholder(__('Current story', 'yourstoryz'));
        }

        $story = get_queried_object();

        return $story instanceof WP_Post ? $this->single($story) : '';
    }

    public function renderAllStories(): string
    {
        if ($this->isEditing()) {
            return $this->placeholder(__('All stories', 'yourstoryz'));
        }

        return $this->archive();
    }

    public function single(WP_Post $story): string
    {
        if ($story->post_type !== PostType::NAME) {
            return '';
        }

        if (post_password_required($story)) {
            return $this->wrap(get_the_password_form($story));
        }

        $archiveUrl = (string) get_post_type_archive_link(PostType::NAME);
        $lang = (string) get_post_meta($story->ID, StoryMeta::LANG, true);

        $related = (new WP_Query([
            'post_type' => PostType::NAME,
            'post_status' => 'publish',
            'posts_per_page' => self::RELATED_COUNT,
            'post__not_in' => [$story->ID],
            'no_found_rows' => true,
        ] + ($lang === '' ? [] : ['meta_query' => [['key' => StoryMeta::LANG, 'value' => $lang]]])))->posts;

        ob_start();
        echo $this->article($story, 1, $archiveUrl);
        $this->loader->part('story-related', [
            'stories' => array_map(StoryCard::fromPost(...), array_values(array_filter($related, fn (mixed $post): bool => $post instanceof WP_Post))),
            'archive_url' => $archiveUrl,
        ]);

        return $this->wrap((string) ob_get_clean());
    }

    /**
     * The featured excerpt skips the opening heading that repeats the title, which WordPress would otherwise start its
     * auto-excerpt with. A password-protected story never exposes its content, so its excerpt is the one WordPress
     * returns for it.
     */
    public function archive(): string
    {
        if (! PostType::isArchive()) {
            return '';
        }

        $query = $GLOBALS['wp_query'];

        /** @var list<WP_Post> $posts */
        $posts = array_values(array_filter($query->posts, fn (mixed $post): bool => $post instanceof WP_Post));
        $firstPage = max(1, (int) get_query_var('paged')) === 1;
        $featured = $firstPage && $posts !== [] ? array_shift($posts) : null;
        $total = (int) $query->found_posts;

        ob_start();
        $this->loader->part('story-archive', [
            'title' => (is_tax(PostType::DEPARTMENT) ? single_term_title('', false) : post_type_archive_title('', false)) ?: __('Stories', 'yourstoryz'),
            'count_label' => sprintf(/* translators: %d: Number of stories. */ _n('%d story', '%d stories', $total, 'yourstoryz'), $total),
            'feature' => $featured === null ? null : StoryCard::fromPost($featured) + [
                'excerpt' => StoryCard::excerpt($featured, self::EXCERPT_WORDS),
                'tags' => StoryCard::tags($featured->ID),
            ],
            'stories' => array_map(StoryCard::fromPost(...), $posts),
            'pagination' => (array) paginate_links([
                'type' => 'array',
                'prev_text' => '<span aria-hidden="true">&larr;</span><span class="ys-pagination__label">'.esc_html__('Previous', 'yourstoryz').'</span>',
                'next_text' => '<span class="ys-pagination__label">'.esc_html__('Next', 'yourstoryz').'</span><span aria-hidden="true">&rarr;</span>',
            ]),
        ]);

        return $this->wrap((string) ob_get_clean());
    }

    /**
     * One story as an article; the selected story block uses this too, with a level-2 heading and no back link.
     */
    public function article(WP_Post $story, int $headingLevel, string $backUrl = ''): string
    {
        $outerPost = $GLOBALS['post'] ?? null;
        $GLOBALS['post'] = $story;
        setup_postdata($story);

        try {
            $content = apply_filters('the_content', $story->post_content);
        } finally {
            $GLOBALS['post'] = $outerPost;

            if ($outerPost instanceof WP_Post) {
                setup_postdata($outerPost);
            }
        }

        $title = get_the_title($story);

        ob_start();
        $this->loader->part('story-article', [
            'post_id' => $story->ID,
            'title' => $title,
            'content' => StoryCard::withoutRepeatedTitle((string) $content, $title),
            'heading_level' => $headingLevel,
            'back_url' => $backUrl,
        ]);

        return (string) ob_get_clean();
    }

    private function placeholder(string $title): string
    {
        return '<div style="padding:2rem;border:2px dashed currentColor;text-align:center">'.esc_html($title).'</div>';
    }

    private function wrap(string $html): string
    {
        return '<div class="yourstoryz ys:mx-auto ys:w-full ys:max-w-6xl ys:px-4 ys:py-12 ys:box-border ys:md:py-16">'.$html.'</div>';
    }

    private function isEditing(): bool
    {
        return $this->editing ?? EditorContext::isBlockRenderer();
    }
}
