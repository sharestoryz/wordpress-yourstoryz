<?php

use Brain\Monkey\Functions;
use YourStoryz\Frontend\VideoRenderer;
use YourStoryz\StoryMeta;

beforeEach(function () {
    Functions\when('esc_url')->alias(fn (string $url): string => str_replace(' ', '%20', $url));
    Functions\when('esc_attr')->alias(fn (string $value): string => htmlspecialchars($value, ENT_QUOTES));
    Functions\when('get_option')->justReturn('0');
});

it('renders a video with the expected attributes', function () {
    $html = (new VideoRenderer)->render('https://cdn.test/a.mp4', 'horizontal', 'https://cdn.test/p.jpg');

    expect($html)
        ->toContain('<video ')
        ->toContain(' controls preload="none" playsinline')
        ->toContain('poster="https://cdn.test/p.jpg"')
        ->toContain('src="https://cdn.test/a.mp4"');
});

it('uses 16:9 for horizontal and unknown orientation', function (?string $orientation) {
    $html = (new VideoRenderer)->render('https://cdn.test/a.mp4', $orientation);

    expect($html)->toContain('ys:aspect-video')->not->toContain('ys:aspect-9/16');
})->with(['horizontal', null, '']);

it('uses 9:16 and a capped width for vertical', function () {
    $html = (new VideoRenderer)->render('https://cdn.test/a.mp4', 'vertical');

    expect($html)->toContain('ys:aspect-9/16')->toContain('ys:max-w-sm!')->not->toContain('ys:aspect-video');
});

it('omits the poster when there is none', function () {
    expect((new VideoRenderer)->render('https://cdn.test/a.mp4', null))->not->toContain('poster');
});

it('renders nothing without a video url', function () {
    expect((new VideoRenderer)->render('', 'horizontal', 'https://cdn.test/p.jpg'))->toBe('');
});

it('renders nothing when the url is rejected by esc_url', function () {
    Functions\when('esc_url')->justReturn('');

    expect((new VideoRenderer)->render('javascript:alert(1)', null))->toBe('');
});

it('escapes the url and the poster', function () {
    $html = (new VideoRenderer)->render('https://cdn.test/a b.mp4?x="><script>', null, 'https://cdn.test/p q.jpg?y="onerror="x');

    expect($html)
        ->toContain('src="https://cdn.test/a%20b.mp4?x=&quot;&gt;&lt;script&gt;"')
        ->toContain('poster="https://cdn.test/p%20q.jpg?y=&quot;onerror=&quot;x"')
        ->not->toContain('<script>');
});

it('renders the video of a post from its meta and featured image', function () {
    yourstoryzWpState([
        'meta' => [StoryMeta::VIDEO_URL => 'https://cdn.test/a.mp4', StoryMeta::ORIENTATION => 'vertical'],
        'thumbnail' => 'https://cdn.test/p.jpg',
    ]);

    expect((new VideoRenderer)->renderPost(12))
        ->toContain('src="https://cdn.test/a.mp4"')
        ->toContain('ys:aspect-9/16')
        ->toContain('poster="https://cdn.test/p.jpg"');
});

it('renders nothing for a post without a video url', function () {
    yourstoryzWpState(['meta' => []]);

    expect((new VideoRenderer)->renderPost(12))->toBe('');
});

it('builds one identity key per source story and language', function () {
    expect(StoryMeta::identity('42', 'nl'))->toBe('42|nl')
        ->and(StoryMeta::identity('42', 'en'))->not->toBe(StoryMeta::identity('42', 'nl'));
});

it('renders no autoplay or muted attributes by default', function () {
    Functions\when('get_option')->justReturn('0');

    expect((new VideoRenderer)->render('https://cdn.test/a.mp4', null))
        ->not->toContain('autoplay')
        ->not->toContain('muted');
});

function yourstoryzAutoplayPost(bool $singular, int $queried): VideoRenderer
{
    Functions\when('get_option')->justReturn('1');
    yourstoryzWpState(['singular' => $singular]);
    Functions\when('get_queried_object_id')->justReturn($queried);

    return new VideoRenderer;
}

it('renders autoplay muted playsinline for the queried story when the setting is on', function () {
    expect(yourstoryzAutoplayPost(true, 12)->renderPost(12))
        ->toContain(' controls preload="none" playsinline autoplay muted');
});

it('does not autoplay a story card, block or shortcode that is not the queried story', function (bool $singular, int $queried) {
    Functions\when('wp_enqueue_script')->justReturn(null);

    expect(yourstoryzAutoplayPost($singular, $queried)->renderPost(12))
        ->not->toContain('autoplay')
        ->not->toContain('muted')
        ->toContain('data-ys-play');
})->with([
    'archive or other page' => [false, 12],
    'another story is queried' => [true, 99],
]);

it('adds a play button and loads its script while autoplay is off', function () {
    $scripts = [];
    Functions\when('wp_enqueue_script')->alias(function (string $handle) use (&$scripts): void {
        $scripts[] = $handle;
    });

    $html = (new VideoRenderer)->render('https://cdn.test/a.mp4', null);

    expect($html)->toStartWith('<div class="ys-video ys:relative" data-ys-video><video ')
        ->toContain('<button type="button" class="ys-video__play" data-ys-play hidden aria-label="Play video">')
        ->and($scripts)->toBe(['yourstoryz-video']);
});

it('loads the frontend stylesheet itself so the play button is styled outside story pages', function () {
    $styles = [];
    Functions\when('wp_enqueue_style')->alias(function (string $handle) use (&$styles): void {
        $styles[] = $handle;
    });

    (new VideoRenderer)->render('https://cdn.test/a.mp4', null);

    expect($styles)->toBe(['yourstoryz-frontend']);
});

it('leaves the play button and its script out when the video autoplays', function () {
    Functions\expect('wp_enqueue_script')->never();
    Functions\expect('wp_enqueue_style')->never();

    expect(yourstoryzAutoplayPost(true, 12)->renderPost(12))
        ->toStartWith('<video ')
        ->not->toContain('data-ys-play');
});
