<?php

use Brain\Monkey\Filters;
use YourStoryz\Frontend\BlockCategory;

it('hooks the category into the block inserter', function () {
    Filters\expectAdded('block_categories_all')->once();

    (new BlockCategory)->register();

    $this->addToAssertionCount(1);
});

it('adds the YourStoryz category after the existing categories', function () {
    $categories = (new BlockCategory)->addCategory([['slug' => 'text', 'title' => 'Text', 'icon' => null]]);

    expect($categories)->toBe([
        ['slug' => 'text', 'title' => 'Text', 'icon' => null],
        ['slug' => 'yourstoryz', 'title' => 'YourStoryz', 'icon' => null],
    ]);
});

it('puts every block in the YourStoryz category', function () {
    $categories = [];

    foreach (glob(dirname(__DIR__, 2).'/blocks/*/block.json') as $blockFile) {
        $block = json_decode(file_get_contents($blockFile), true);
        $categories[$block['name']] = $block['category'];
    }

    expect($categories)->toBe([
        'yourstoryz/all-stories' => 'yourstoryz',
        'yourstoryz/current-story' => 'yourstoryz',
        'yourstoryz/latest-stories' => 'yourstoryz',
        'yourstoryz/reels' => 'yourstoryz',
        'yourstoryz/selected-story' => 'yourstoryz',
        'yourstoryz/video' => 'yourstoryz',
    ]);
});
