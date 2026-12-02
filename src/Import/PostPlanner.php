<?php

declare(strict_types=1);

namespace YourStoryz\Import;

use YourStoryz\Api\SourceContent;
use YourStoryz\Api\SourceStory;
use YourStoryz\StoryMeta;

final class PostPlanner
{
    private const DEFAULT_LANG = 'nl';

    public function __construct(private readonly MarkdownToBlocks $markdown = new MarkdownToBlocks) {}

    /**
     * @return list<PostDraft>
     */
    public function plan(SourceStory $story): array
    {
        $news = array_values(array_filter(
            $story->video->contents,
            fn (SourceContent $content): bool => $content->type === 'news',
        ));

        $drafts = array_map(
            function (SourceContent $content) use ($story): PostDraft {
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
            },
            $news,
        );

        $hasDutchNews = array_filter(
            $news,
            fn (SourceContent $content): bool => $content->lang === self::DEFAULT_LANG,
        ) !== [];

        if (! $hasDutchNews) {
            array_unshift($drafts, new PostDraft(
                title: $story->title,
                content: $this->markdown->fromPlainText($story->description),
                tags: [self::DEFAULT_LANG],
                meta: $this->meta($story, self::DEFAULT_LANG, ''),
                date: $story->createdAt,
                lang: self::DEFAULT_LANG,
                contentId: null,
            ));
        }

        return $drafts;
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
