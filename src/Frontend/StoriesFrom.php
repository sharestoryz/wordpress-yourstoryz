<?php

declare(strict_types=1);

namespace YourStoryz\Frontend;

use YourStoryz\PostType;

/**
 * The "Stories from" setting of the Latest stories and Reels blocks: all stories, only the company's own stories (those
 * without a department), or the stories of one department, given by its term slug.
 */
final class StoriesFrom
{
    public const ALL = 'all';

    public const COMPANY = 'company';

    public const DEPARTMENT = 'department';

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<array<string, mixed>> Empty for all stories.
     */
    public static function taxQuery(array $attributes): array
    {
        return match ($attributes['storiesFrom'] ?? self::ALL) {
            self::COMPANY => [['taxonomy' => PostType::DEPARTMENT, 'operator' => 'NOT EXISTS']],
            self::DEPARTMENT => [['taxonomy' => PostType::DEPARTMENT, 'field' => 'slug', 'terms' => sanitize_title((string) ($attributes['department'] ?? ''))]],
            default => [],
        };
    }

    /**
     * The page of the chosen department, otherwise the story overview. False when the department no longer exists.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function archiveLink(array $attributes): string|false
    {
        if (($attributes['storiesFrom'] ?? self::ALL) !== self::DEPARTMENT) {
            return get_post_type_archive_link(PostType::NAME);
        }

        $link = get_term_link(sanitize_title((string) ($attributes['department'] ?? '')), PostType::DEPARTMENT);

        return is_string($link) ? $link : false;
    }
}
