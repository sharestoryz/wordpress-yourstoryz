<?php

declare(strict_types=1);

namespace YourStoryz\Frontend;

/**
 * Groups all YourStoryz blocks in their own category of the block inserter.
 */
final class BlockCategory
{
    public function register(): void
    {
        add_filter('block_categories_all', [$this, 'addCategory']);
    }

    /**
     * @param  list<array{slug: string, title: string, icon?: string|null}>  $categories
     * @return list<array{slug: string, title: string, icon?: string|null}>
     */
    public function addCategory(array $categories): array
    {
        return [
            ...$categories,
            [
                'slug' => 'yourstoryz',
                'title' => 'YourStoryz',
                'icon' => null,
            ],
        ];
    }
}
