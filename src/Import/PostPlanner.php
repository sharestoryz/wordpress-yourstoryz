<?php

declare(strict_types=1);

namespace YourStoryz\Import;

use YourStoryz\Api\SourceContent;
use YourStoryz\Api\SourceStory;
use YourStoryz\StoryMeta;

final class PostPlanner
{
    private const FALLBACK_LANG = 'en';

    public function __construct(private readonly MarkdownToBlocks $markdown = new MarkdownToBlocks) {}

    /**
     * One post per story: the news text in the site language, else the English one, else the only news text. A story
     * without such a text gets a post from its own title and description, labelled English.
     */
    public function plan(SourceStory $story, string $siteLang): PostDraft
    {
        $news = array_values(array_filter(
            $story->video->contents,
            fn (SourceContent $content): bool => $content->type === 'news',
        ));

        $newsByLang = [];

        foreach ($news as $content) {
            $newsByLang[strtolower($content->lang)] ??= $content;
        }

        $content = $newsByLang[$siteLang] ?? $newsByLang[self::FALLBACK_LANG] ?? (count($news) === 1 ? $news[0] : null);

        if ($content === null) {
            return new PostDraft(
                title: $story->title,
                content: $this->markdown->fromPlainText($story->description),
                tags: [self::FALLBACK_LANG],
                meta: $this->meta($story, self::FALLBACK_LANG, ''),
                date: $story->createdAt,
                lang: self::FALLBACK_LANG,
                contentId: null,
            );
        }

        $hashtags = array_map(
            fn (string $hashtag): string => trim(ltrim(trim($hashtag), '#')),
            $content->selectedHashtags,
        );

        return new PostDraft(
            title: $content->title,
            content: $this->markdown->fromMarkdown($content->content),
            tags: array_values(array_unique(array_filter([$content->lang, ...$hashtags]))),
            meta: $this->meta($story, $content->lang, (string) $content->id),
            date: $content->createdAt,
            lang: $content->lang,
            contentId: $content->id,
        );
    }

    /**
     * @return array<string, string>
     */
    private function meta(SourceStory $story, string $lang, string $contentId): array
    {
        return [
            StoryMeta::SOURCE_ID => (string) $story->id,
            StoryMeta::LANG => $lang,
            StoryMeta::CONTENT_ID => $contentId,
            StoryMeta::VIDEO_ID => (string) $story->video->id,
            StoryMeta::VIDEO_URL => $story->video->videoUrl,
            StoryMeta::ORIENTATION => $story->video->orientation ?? '',
            StoryMeta::AUTHOR => $story->author ?? '',
            StoryMeta::UPDATED_AT => $story->updatedAt,
        ];
    }
}
