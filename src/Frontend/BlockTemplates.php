<?php

declare(strict_types=1);

namespace YourStoryz\Frontend;

use YourStoryz\PostType;

final class BlockTemplates
{
    public function __construct(
        private readonly VideoRenderer $renderer = new VideoRenderer,
        private readonly string $directory = YOURSTORYZ_DIR,
        private readonly ?bool $templatesSupported = null,
    ) {}

    public function register(): void
    {
        add_action('init', [$this, 'registerTemplates']);
        add_filter('the_content', [$this, 'prependVideo'], 9);
    }

    public function registerTemplates(): void
    {
        if (! wp_is_block_theme() || ! $this->supportsTemplates()) {
            return;
        }

        register_block_template('yourstoryz//single-'.PostType::NAME, [
            'title' => __('Single story', 'yourstoryz'),
            'description' => __('Shows one story with its video, content and tags.', 'yourstoryz'),
            'content' => $this->markup('single-'.PostType::NAME),
        ]);

        register_block_template('yourstoryz//archive-'.PostType::NAME, [
            'title' => __('Story overview', 'yourstoryz'),
            'description' => __('Shows all stories in a grid.', 'yourstoryz'),
            'content' => $this->markup('archive-'.PostType::NAME),
        ]);

        register_block_template('yourstoryz//taxonomy-'.PostType::DEPARTMENT, [
            'title' => __('Department stories', 'yourstoryz'),
            'description' => __('Shows the stories of one department in a grid.', 'yourstoryz'),
            'content' => $this->markup('archive-'.PostType::NAME),
        ]);
    }

    public function prependVideo(string $content): string
    {
        if ($this->supportsTemplates() || ! wp_is_block_theme()) {
            return $content;
        }

        if (! is_singular(PostType::NAME) || ! in_the_loop() || ! is_main_query() || post_password_required()) {
            return $content;
        }

        return $this->renderer->renderPost((int) get_the_ID()).$content;
    }

    private function supportsTemplates(): bool
    {
        return $this->templatesSupported ?? function_exists('register_block_template');
    }

    private function markup(string $name): string
    {
        return (string) file_get_contents($this->directory.'templates/blocks/'.$name.'.html');
    }
}
