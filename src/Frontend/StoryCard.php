<?php

declare(strict_types=1);

namespace YourStoryz\Frontend;

use WP_Post;
use WP_Term;
use YourStoryz\StoryMeta;

final class StoryCard
{
    /**
     * @return array{url: string, title: string, thumbnail_url: string, date: string, date_iso: string, lang: string, author: string, orientation: string}
     */
    public static function fromPost(WP_Post $post): array
    {
        return [
            'url' => (string) get_permalink($post),
            'title' => get_the_title($post),
            'thumbnail_url' => (string) get_the_post_thumbnail_url(
                $post,
                'medium_large',
            ),
            'date' => (string) get_the_date('', $post),
            'date_iso' => (string) get_the_date('c', $post),
            'lang' => strtoupper((string) get_post_meta($post->ID, StoryMeta::LANG, true)),
            'author' => (string) get_post_meta($post->ID, StoryMeta::AUTHOR, true),
            'orientation' => self::orientation($post->ID),
        ];
    }

    /**
     * The story's tags as links, without the language tag the importer adds: the language label shows that already.
     *
     * @return list<array{name: string, url: string}>
     */
    public static function tags(int $postId): array
    {
        $lang = (string) get_post_meta($postId, StoryMeta::LANG, true);
        $tags = array_filter(get_the_tags($postId) ?: [], fn (WP_Term $tag): bool => strcasecmp($tag->name, $lang) !== 0);

        return array_values(array_map(
            fn (WP_Term $tag): array => ['name' => $tag->name, 'url' => (string) get_tag_link($tag)],
            $tags,
        ));
    }

    /**
     * A real excerpt or a password-protected story keeps WordPress's excerpt. Otherwise the text comes from the content:
     * imported content opens with a block comment before the heading that repeats the title, so the comments go first.
     */
    public static function excerpt(WP_Post $post, int $words): string
    {
        $source = has_excerpt($post) || post_password_required($post)
            ? get_the_excerpt($post)
            : self::withoutRepeatedTitle(strip_shortcodes((string) preg_replace('#<!--.*?-->#s', '', $post->post_content)), get_the_title($post));

        return wp_trim_words(wp_strip_all_tags($source), $words);
    }

    /**
     * Imported stories often open with a heading that repeats the title, which the page already shows.
     */
    public static function withoutRepeatedTitle(string $content, string $title): string
    {
        if (preg_match('#^\s*<h[1-3][^>]*>(.*?)</h[1-3]>#is', $content, $match) !== 1) {
            return $content;
        }

        $heading = trim(html_entity_decode(wp_strip_all_tags($match[1]), ENT_QUOTES));

        return strcasecmp($heading, trim(html_entity_decode($title, ENT_QUOTES))) === 0
            ? substr($content, strlen($match[0]))
            : $content;
    }

    public static function orientation(int $postId): string
    {
        return get_post_meta($postId, StoryMeta::ORIENTATION, true) === 'vertical' ? 'vertical' : 'horizontal';
    }
}
