<?php

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use YourStoryz\Frontend\LatestStoriesBlock;
use YourStoryz\Frontend\TemplateLoader;

function yourstoryzLatestStoriesBlock(): LatestStoriesBlock
{
    $directory = dirname(__DIR__, 2).'/';

    return new LatestStoriesBlock(new TemplateLoader($directory), $directory);
}

function yourstoryzStory(int $id, string $title): WP_Post
{
    $post = new WP_Post;
    $post->ID = $id;
    $post->post_title = $title;

    return $post;
}

beforeEach(function () {
    WP_Query::$lastArgs = [];
    WP_Query::$stories = [yourstoryzStory(1, 'Eerste story')];
    yourstoryzWpState(['thumbnail' => 'https://cdn.test/p.jpg']);
    Functions\when('esc_html')->alias(fn (string $text): string => htmlspecialchars($text));
    Functions\when('esc_html__')->returnArg();
    Functions\when('sanitize_title')->alias(fn (string $title): string => strtolower(trim((string) preg_replace('/[^A-Za-z0-9-]+/', '-', $title), '-')));
    $GLOBALS['yourstoryz_styles'] = [];
    Functions\when('wp_enqueue_style')->alias(function (string $handle): void {
        $GLOBALS['yourstoryz_styles'][] = $handle;
    });
    Functions\when('locate_template')->justReturn('');
    Functions\when('get_permalink')->alias(fn (WP_Post $post): string => 'https://example.test/story/'.$post->ID);
    Functions\when('get_the_title')->alias(fn (WP_Post $post): string => $post->post_title);
    Functions\when('get_post_type_archive_link')->justReturn('https://example.test/stories/');
    Functions\when('get_term_link')->justReturn('https://example.test/stories/department/ibc-2025/');
    Functions\when('get_block_wrapper_attributes')->justReturn('class="wp-block-yourstoryz-latest-stories"');
    Functions\when('load_template')->alias(function (string $file, bool $once, array $args): void {
        require $file;
    });
});

it('hooks the block registration on init', function () {
    Actions\expectAdded('init')->once();

    yourstoryzLatestStoriesBlock()->register();

    $this->addToAssertionCount(1);
});

it('registers the block from its directory with a render callback', function () {
    $registrations = yourstoryzCaptureBlockRegistrations();

    yourstoryzLatestStoriesBlock()->registerBlock();

    expect($registrations)->toHaveCount(1)
        ->and($registrations[0][0])->toEndWith('/blocks/latest-stories')
        ->and($registrations[0][1])->toBe(['render_callback']);
});

it('queries the newest published stories with the default count', function () {
    yourstoryzLatestStoriesBlock()->render();

    expect(WP_Query::$lastArgs)->toMatchArray([
        'post_type' => 'yourstoryz_story',
        'post_status' => 'publish',
        'posts_per_page' => 6,
    ]);
});

it('filters by tag slug only when a tag is set', function () {
    yourstoryzLatestStoriesBlock()->render(['tag' => 'NL Nieuws']);

    expect(WP_Query::$lastArgs['tag'])->toBe('nl-nieuws');

    yourstoryzLatestStoriesBlock()->render(['tag' => '']);

    expect(WP_Query::$lastArgs)->not->toHaveKey('tag');
});

it('shows all stories, only the stories of the company itself or those of one department', function (array $attributes, ?array $expected) {
    yourstoryzLatestStoriesBlock()->render($attributes);

    expect(WP_Query::$lastArgs['tax_query'] ?? null)->toBe($expected);
})->with([
    'all by default' => [[], null],
    'all' => [['storiesFrom' => 'all', 'department' => 'ibc-2025'], null],
    'company' => [['storiesFrom' => 'company'], [['taxonomy' => 'yourstoryz_department', 'operator' => 'NOT EXISTS']]],
    'department' => [['storiesFrom' => 'department', 'department' => 'IBC 2025'], [['taxonomy' => 'yourstoryz_department', 'field' => 'slug', 'terms' => 'ibc-2025']]],
]);

it('links to the page of the chosen department, and to nothing when it no longer exists', function () {
    Functions\when('get_term_link')->alias(fn (string $slug, string $taxonomy) => $slug === 'ibc-2025' && $taxonomy === 'yourstoryz_department'
        ? 'https://example.test/stories/department/ibc-2025/'
        : new WP_Error('invalid_term', 'Empty Term.'));

    expect(yourstoryzLatestStoriesBlock()->render(['storiesFrom' => 'department', 'department' => 'ibc-2025']))
        ->toContain('href="https://example.test/stories/department/ibc-2025/"')
        ->and(yourstoryzLatestStoriesBlock()->render(['storiesFrom' => 'department', 'department' => 'gone']))
        ->not->toContain('View all stories');
});

it('clamps the count between 1 and 24', function (int $given, int $expected) {
    yourstoryzLatestStoriesBlock()->render(['count' => $given]);

    expect(WP_Query::$lastArgs['posts_per_page'])->toBe($expected);
})->with([[0, 1], [-5, 1], [10, 10], [99, 24]]);

it('clamps the columns between 1 and 4', function (int $given, string $expected) {
    expect(yourstoryzLatestStoriesBlock()->render(['columns' => $given]))
        ->toContain('ys:grid-cols-1 ys:gap-x-8 ys:gap-y-12 '.$expected);
})->with([
    [0, 'ys:md:grid-cols-1'],
    [2, 'ys:sm:grid-cols-2 ys:md:grid-cols-2'],
    [4, 'ys:sm:grid-cols-2 ys:md:grid-cols-4'],
    [9, 'ys:sm:grid-cols-2 ys:md:grid-cols-4'],
]);

it('does not add a small-screen column class for a single column', function () {
    expect(yourstoryzLatestStoriesBlock()->render(['columns' => 1]))->not->toContain('ys:sm:grid-cols-2');
});

it('enqueues the stylesheet only when it outputs stories', function () {
    yourstoryzLatestStoriesBlock()->render();

    expect($GLOBALS['yourstoryz_styles'])->toBe(['yourstoryz-frontend']);

    $GLOBALS['yourstoryz_styles'] = [];
    WP_Query::$stories = [];
    yourstoryzLatestStoriesBlock()->render();

    expect($GLOBALS['yourstoryz_styles'])->toBe([]);
});

it('renders a card for each story inside the wrapper', function () {
    WP_Query::$stories = [yourstoryzStory(1, 'Eerste'), yourstoryzStory(2, 'Tweede')];

    $html = yourstoryzLatestStoriesBlock()->render();

    expect($html)->toStartWith('<div class="wp-block-yourstoryz-latest-stories">')
        ->and(substr_count($html, '<article'))->toBe(2)
        ->and($html)->toContain('href="https://example.test/story/2"')
        ->toContain('src="https://cdn.test/p.jpg"');
});

it('renders an empty text without stories', function () {
    WP_Query::$stories = [];

    expect(yourstoryzLatestStoriesBlock()->render())
        ->toContain('<p>There are no stories yet.</p>')
        ->not->toContain('<article')
        ->not->toContain('ys:grid ');
});

it('escapes story titles', function () {
    WP_Query::$stories = [yourstoryzStory(1, '<script>alert(1)</script> & co')];

    expect(yourstoryzLatestStoriesBlock()->render())
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt; &amp; co')
        ->not->toContain('<script>');
});

it('links to the archive when enabled', function () {
    expect(yourstoryzLatestStoriesBlock()->render())->toContain('<a href="https://example.test/stories/">');
});

it('omits the archive link when disabled or unavailable', function () {
    expect(yourstoryzLatestStoriesBlock()->render(['showArchiveLink' => false]))->not->toContain('https://example.test/stories/');

    Functions\when('get_post_type_archive_link')->justReturn(false);

    expect(yourstoryzLatestStoriesBlock()->render())->not->toContain('<a href="https://example.test/stories/');
});
