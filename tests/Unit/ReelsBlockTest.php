<?php

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use YourStoryz\Frontend\ReelsBlock;
use YourStoryz\Frontend\TemplateLoader;

function yourstoryzReelsBlock(): ReelsBlock
{
    $directory = dirname(__DIR__, 2).'/';

    return new ReelsBlock(new TemplateLoader($directory), $directory);
}

function yourstoryzReel(int $id, string $title): WP_Post
{
    $post = new WP_Post;
    $post->ID = $id;
    $post->post_title = $title;

    return $post;
}

/**
 * @param  list<string>  $names
 */
function yourstoryzReelTags(int $postId, array $names): void
{
    $GLOBALS['yourstoryz_reel_tags'][$postId] = $names;
}

/**
 * @return list<string>
 */
function yourstoryzChipLabels(string $html): array
{
    preg_match_all('/<button type="button" class="ys-reels__chip"[^>]*>([^<]*)<\/button>/', $html, $matches);

    return $matches[1];
}

beforeEach(function () {
    WP_Query::$lastArgs = [];
    WP_Query::$stories = [yourstoryzReel(1, 'Eerste reel')];
    yourstoryzWpState(['thumbnail' => 'https://cdn.test/p.jpg', 'meta' => ['_ysz_video_url' => 'https://cdn.test/a.mp4', '_ysz_orientation' => 'vertical', '_ysz_lang' => 'nl']]);
    $GLOBALS['yourstoryz_reel_tags'] = [];
    $GLOBALS['yourstoryz_styles'] = [];
    $GLOBALS['yourstoryz_scripts'] = [];
    Functions\when('esc_html')->alias(fn (string $text): string => htmlspecialchars($text));
    Functions\when('esc_html__')->returnArg();
    Functions\when('esc_url_raw')->returnArg();
    Functions\when('wp_json_encode')->alias(fn (mixed $data, int $flags = 0): string|false => json_encode($data, $flags));
    Functions\when('wp_unique_id')->alias(fn (string $prefix = ''): string => $prefix.'1');
    Functions\when('sanitize_title')->alias(fn (string $title): string => strtolower(trim((string) preg_replace('/[^A-Za-z0-9-]+/', '-', $title), '-')));
    Functions\when('wp_enqueue_style')->alias(function (string $handle): void {
        $GLOBALS['yourstoryz_styles'][] = $handle;
    });
    Functions\when('wp_enqueue_script')->alias(function (string $handle): void {
        $GLOBALS['yourstoryz_scripts'][] = $handle;
    });
    Functions\when('locate_template')->justReturn('');
    Functions\when('get_permalink')->alias(fn (WP_Post $post): string => 'https://example.test/story/'.$post->ID);
    Functions\when('get_the_title')->alias(fn (WP_Post $post): string => $post->post_title);
    Functions\when('get_the_excerpt')->alias(fn (WP_Post $post): string => 'Excerpt of '.$post->ID);
    Functions\when('has_excerpt')->justReturn(true);
    Functions\when('post_password_required')->justReturn(false);
    Functions\when('strip_shortcodes')->returnArg();
    Functions\when('wp_strip_all_tags')->alias(fn (string $text): string => trim(strip_tags($text)));
    Functions\when('wp_trim_words')->returnArg();
    Functions\when('get_the_tags')->alias(fn (int $id): array => array_map(function (string $name): WP_Term {
        $tag = new WP_Term;
        $tag->name = $name;

        return $tag;
    }, $GLOBALS['yourstoryz_reel_tags'][$id] ?? []));
    Functions\when('get_tag_link')->alias(fn (WP_Term $tag): string => 'https://example.test/tag/'.strtolower($tag->name));
    Functions\when('get_post_type_archive_link')->justReturn('https://example.test/stories/');
    Functions\when('get_block_wrapper_attributes')->alias(function (array $extra = []): string {
        $attributes = ['class' => 'wp-block-yourstoryz-reels '.($extra['class'] ?? '')] + $extra;

        return implode(' ', array_map(fn (string $name, string $value): string => $name.'="'.$value.'"', array_keys($attributes), $attributes));
    });
    Functions\when('load_template')->alias(function (string $file, bool $once, array $args): void {
        require $file;
    });
});

it('hooks the block registration on init', function () {
    Actions\expectAdded('init')->once();

    yourstoryzReelsBlock()->register();

    $this->addToAssertionCount(1);
});

it('registers the block from its directory with a render callback', function () {
    $registrations = yourstoryzCaptureBlockRegistrations();

    yourstoryzReelsBlock()->registerBlock();

    expect($registrations)->toHaveCount(1)
        ->and($registrations[0][0])->toEndWith('/blocks/reels')
        ->and($registrations[0][1])->toBe(['render_callback']);
});

it('offers wide and full alignment so the stage can run as a full-width band', function () {
    $block = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/blocks/reels/block.json'), true);

    expect($block['supports']['align'])->toBe(['wide', 'full']);
});

it('queries the newest published vertical stories without a password', function () {
    yourstoryzReelsBlock()->render();

    expect(WP_Query::$lastArgs)->toMatchArray([
        'post_type' => 'yourstoryz_story',
        'post_status' => 'publish',
        'has_password' => false,
        'meta_query' => [['key' => '_ysz_orientation', 'value' => 'vertical']],
        'orderby' => 'date',
        'order' => 'DESC',
        'posts_per_page' => 8,
    ]);
});

it('filters by tag slug only when a tag is set', function () {
    yourstoryzReelsBlock()->render(['tag' => 'NL Nieuws']);

    expect(WP_Query::$lastArgs['tag'])->toBe('nl-nieuws');

    yourstoryzReelsBlock()->render(['tag' => '']);

    expect(WP_Query::$lastArgs)->not->toHaveKey('tag');
});

it('clamps the count between 3 and 20', function (int $given, int $expected) {
    yourstoryzReelsBlock()->render(['count' => $given]);

    expect(WP_Query::$lastArgs['posts_per_page'])->toBe($expected);
})->with([[0, 3], [-5, 3], [3, 3], [10, 10], [20, 20], [99, 20]]);

it('enqueues the style and the script only when it outputs reels', function () {
    yourstoryzReelsBlock()->render();

    expect($GLOBALS['yourstoryz_styles'])->toBe(['yourstoryz-frontend'])
        ->and($GLOBALS['yourstoryz_scripts'])->toBe(['yourstoryz-reels']);

    $GLOBALS['yourstoryz_styles'] = [];
    $GLOBALS['yourstoryz_scripts'] = [];
    WP_Query::$stories = [];
    yourstoryzReelsBlock()->render();

    expect($GLOBALS['yourstoryz_styles'])->toBe([])
        ->and($GLOBALS['yourstoryz_scripts'])->toBe([]);
});

it('renders an empty text without reels', function () {
    WP_Query::$stories = [];

    expect(yourstoryzReelsBlock()->render())
        ->toContain('<p>There are no stories yet.</p>')
        ->not->toContain('<li')
        ->not->toContain('data-ys-reels');
});

it('renders a linked card with the preview video source in data-src only', function () {
    WP_Query::$stories = [yourstoryzReel(1, 'Eerste'), yourstoryzReel(2, 'Tweede')];

    $html = yourstoryzReelsBlock()->render();

    expect(substr_count($html, 'data-ys-reel '))->toBe(2)
        ->and($html)->toContain('href="https://example.test/story/2"')
        ->toContain('src="https://cdn.test/p.jpg"')
        ->toContain('>Tweede</span>')
        ->toContain('data-src="https://cdn.test/a.mp4"')
        ->not->toMatch('/<video[^>]* src=/');
});

it('shows the language chip, the date and the index of each card', function () {
    $html = yourstoryzReelsBlock()->render();

    expect($html)->toContain('<span class="ys-reel__lang ys:absolute ys:left-3 ys:top-3">NL</span>')
        ->toContain('datetime="2025-01-07T10:00:00+00:00">7 januari 2025</time>')
        ->toContain('data-index="0"');
});

it('leaves the preview video out when the preview is off', function () {
    $html = yourstoryzReelsBlock()->render(['preview' => false]);

    expect($html)->not->toContain('<video class="ys-reel__video')
        ->toContain('data-ys-preview="0"');
});

it('flags the wrapper for the script', function () {
    expect(yourstoryzReelsBlock()->render())
        ->toStartWith('<div class="wp-block-yourstoryz-reels ys-reels" data-ys-reels="" data-ys-preview="1" data-ys-player="1">');
});

it('omits the player when opening in the player is off', function () {
    $html = yourstoryzReelsBlock()->render(['openInPlayer' => false]);

    expect($html)->not->toContain('<dialog')
        ->not->toContain('data-ys-reels-data')
        ->toContain('data-ys-player="0"')
        ->toContain('href="https://example.test/story/1"');
});

it('shows tag chips only when the reels carry two different tags', function () {
    WP_Query::$stories = [yourstoryzReel(1, 'Eerste'), yourstoryzReel(2, 'Tweede')];
    yourstoryzReelTags(1, ['Events']);

    expect(yourstoryzChipLabels(yourstoryzReelsBlock()->render()))->toBe([]);

    yourstoryzReelTags(2, ['events']);

    expect(yourstoryzChipLabels(yourstoryzReelsBlock()->render()))->toBe([]);

    yourstoryzReelTags(2, ['Zorg']);

    expect(yourstoryzChipLabels(yourstoryzReelsBlock()->render()))->toBe(['All', '#Events', '#Zorg']);
});

it('never shows the language tag as a chip', function () {
    WP_Query::$stories = [yourstoryzReel(1, 'Eerste'), yourstoryzReel(2, 'Tweede')];
    yourstoryzReelTags(1, ['nl', 'Events']);
    yourstoryzReelTags(2, ['NL', 'Zorg']);

    $html = yourstoryzReelsBlock()->render();

    expect(yourstoryzChipLabels($html))->toBe(['All', '#Events', '#Zorg'])
        ->and($html)->not->toContain('#nl')
        ->not->toContain('#NL');
});

it('leaves the chips out when the tag filter is off', function () {
    WP_Query::$stories = [yourstoryzReel(1, 'Eerste'), yourstoryzReel(2, 'Tweede')];
    yourstoryzReelTags(1, ['Events']);
    yourstoryzReelTags(2, ['Zorg']);

    expect(yourstoryzChipLabels(yourstoryzReelsBlock()->render(['showTagFilter' => false])))->toBe([]);
});

it('decodes tag names so the filter and the attributes escape them once', function () {
    WP_Query::$stories = [yourstoryzReel(1, 'Eerste'), yourstoryzReel(2, 'Tweede')];
    yourstoryzReelTags(1, ['Rock &amp; Roll']);
    yourstoryzReelTags(2, ['Zorg']);

    $html = yourstoryzReelsBlock()->render();

    expect(yourstoryzChipLabels($html))->toBe(['All', '#Rock &amp; Roll', '#Zorg'])
        ->and($html)->toContain('data-tag="Rock & Roll"')
        ->toContain('data-ys-tags="["Rock & Roll"]"');
});

it('stores the tags of a card as JSON for the filter', function () {
    yourstoryzReelTags(1, ['Events', 'Zorg']);

    expect(yourstoryzReelsBlock()->render())->toContain('data-ys-tags="["Events","Zorg"]"');
});

it('links to the archive when enabled', function () {
    expect(yourstoryzReelsBlock()->render())->toContain('<a class="ys-reels__all" href="https://example.test/stories/">');
});

it('omits the archive link when disabled or unavailable', function () {
    expect(yourstoryzReelsBlock()->render(['showArchiveLink' => false]))->not->toContain('ys-reels__all');

    Functions\when('get_post_type_archive_link')->justReturn(false);

    expect(yourstoryzReelsBlock()->render())->not->toContain('ys-reels__all');
});

it('shows only the reels of one department and links to its page', function () {
    Functions\when('get_term_link')->justReturn('https://example.test/stories/department/ibc-2025/');

    $html = yourstoryzReelsBlock()->render(['storiesFrom' => 'department', 'department' => 'ibc-2025']);

    expect(WP_Query::$lastArgs['tax_query'])->toBe([['taxonomy' => 'yourstoryz_department', 'field' => 'slug', 'terms' => 'ibc-2025']])
        ->and(WP_Query::$lastArgs['meta_query'])->toBe([['key' => '_ysz_orientation', 'value' => 'vertical']])
        ->and($html)->toContain('<a class="ys-reels__all" href="https://example.test/stories/department/ibc-2025/">');
});

it('escapes story titles in the cards', function () {
    WP_Query::$stories = [yourstoryzReel(1, '<script>alert(1)</script> & co')];

    $html = yourstoryzReelsBlock()->render();

    expect($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt; &amp; co')
        ->not->toContain('<script>alert');
});

it('hands the player a valid, escaped JSON list that cannot close the script element', function () {
    WP_Query::$stories = [yourstoryzReel(1, '</script><b>"Tom" & Jerry\'s &#8217;</b>')];
    yourstoryzReelTags(1, ['Events']);

    $html = yourstoryzReelsBlock()->render();
    preg_match('/<script type="application\/json" data-ys-reels-data>(.*?)<\/script>/s', $html, $match);
    $reels = json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);

    expect(substr_count($html, '</script>'))->toBe(1)
        ->and($match[1])->not->toContain('<')
        ->and($reels)->toHaveCount(1)
        ->and($reels[0])->toMatchArray([
            'url' => 'https://example.test/story/1',
            'title' => '</script><b>"Tom" & Jerry\'s ’</b>',
            'excerpt' => 'Excerpt of 1',
            'video_url' => 'https://cdn.test/a.mp4',
            'thumbnail_url' => 'https://cdn.test/p.jpg',
            'lang' => 'NL',
            'tags' => [['name' => 'Events', 'url' => 'https://example.test/tag/events']],
        ]);
});

it('builds the player excerpt from the content without the heading that repeats the title', function () {
    Functions\when('has_excerpt')->justReturn(false);
    $story = yourstoryzReel(1, 'Hyperloop');
    $story->post_content = '<!-- wp:heading --><h1>Hyperloop</h1><!-- /wp:heading --><p>A look at the test track.</p>';
    WP_Query::$stories = [$story];

    $html = yourstoryzReelsBlock()->render();

    expect($html)->toContain('"excerpt":"A look at the test track."')
        ->and($html)->not->toContain('"excerpt":"Hyperloop');
});
