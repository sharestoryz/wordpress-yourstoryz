<?php

declare(strict_types=1);

namespace YourStoryz\Frontend;

final class Shortcodes
{
    public function register(): void
    {
        add_action('init', [$this, 'registerShortcodes']);
    }

    public function registerShortcodes(): void
    {
        add_shortcode('yourstoryz_stories', [$this, 'stories']);
        add_shortcode('yourstoryz_story', [$this, 'story']);
    }

    /**
     * @param  array<string, mixed>|string  $attributes
     */
    public function stories(array|string $attributes = []): string
    {
        $shortcodeAttributes = shortcode_atts([
            'count' => null,
            'columns' => null,
            'tag' => null,
            'from' => null,
            'department' => null,
            'archive_link' => null,
        ], (array) $attributes, 'yourstoryz_stories');

        $blockAttributes = [];

        if (isset($shortcodeAttributes['count'])) {
            $blockAttributes['count'] = (int) $shortcodeAttributes['count'];
        }

        if (isset($shortcodeAttributes['columns'])) {
            $blockAttributes['columns'] = (int) $shortcodeAttributes['columns'];
        }

        if (isset($shortcodeAttributes['tag'])) {
            $blockAttributes['tag'] = (string) $shortcodeAttributes['tag'];
        }

        if (isset($shortcodeAttributes['department'])) {
            $blockAttributes['storiesFrom'] = StoriesFrom::DEPARTMENT;
            $blockAttributes['department'] = (string) $shortcodeAttributes['department'];
        } elseif (isset($shortcodeAttributes['from'])) {
            $blockAttributes['storiesFrom'] = (string) $shortcodeAttributes['from'];
        }

        if (isset($shortcodeAttributes['archive_link'])) {
            $blockAttributes['showArchiveLink'] = filter_var(
                $shortcodeAttributes['archive_link'],
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE,
            ) ?? true;
        }

        return $this->renderBlock('yourstoryz/latest-stories', $blockAttributes);
    }

    /**
     * @param  array<string, mixed>|string  $attributes
     */
    public function story(array|string $attributes = []): string
    {
        $shortcodeAttributes = shortcode_atts(['id' => 0], (array) $attributes, 'yourstoryz_story');
        $storyId = absint($shortcodeAttributes['id']);

        if ($storyId === 0) {
            return '';
        }

        return $this->renderBlock('yourstoryz/selected-story', ['storyId' => $storyId]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function renderBlock(string $name, array $attributes): string
    {
        return render_block([
            'blockName' => $name,
            'attrs' => $attributes,
            'innerBlocks' => [],
            'innerHTML' => '',
            'innerContent' => [],
        ]);
    }
}
