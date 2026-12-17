<?php

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use YourStoryz\Frontend\StoryPage;
use YourStoryz\Frontend\TemplateLoader;
use YourStoryz\StoryMeta;

function yourstoryzStoryPage(bool $editing = false): StoryPage
{
    $directory = dirname(__DIR__, 2).'/';

    return new StoryPage(new TemplateLoader($directory), $directory, $editing);
}

function yourstoryzPagePost(int $id, string $title): WP_Post
{
    $post = new WP_Post;
    $post->ID = $id;
    $post->post_type = 'yourstoryz_story';
    $post->post_title = $title;
    $post->post_content = '<p>Inhoud '.$id.'</p>';

    return $post;
}

/**
 * @param  list<WP_Post>  $posts
 */
function yourstoryzArchiveQuery(array $posts, int $found): WP_Query
{
    $query = new WP_Query([]);
    $query->posts = $posts;
    $query->found_posts = $found;

    return $query;
}

function yourstoryzTag(string $name): WP_Term
{
    $tag = new WP_Term;
    $tag->name = $name;

    return $tag;
}

beforeEach(function () {
    yourstoryzWpState([
        'archive' => true,
        'thumbnail' => 'https://cdn.test/p.jpg',
        'meta' => [
            StoryMeta::VIDEO_URL => 'https://cdn.test/a.mp4',
            StoryMeta::ORIENTATION => 'vertical',
            StoryMeta::LANG => 'en',
            StoryMeta::AUTHOR => 'John Wittmaekers',
        ],
    ]);
    WP_Query::$stories = [];
    $GLOBALS['yourstoryz_page_posts'] = [12 => yourstoryzPagePost(12, 'Day Three at IBC')];
    $GLOBALS['yourstoryz_paged'] = 0;
    Functions\when('esc_html')->alias(fn (string $text): string => htmlspecialchars($text));
    Functions\when('esc_html__')->returnArg();
    Functions\when('_n')->alias(fn (string $single, string $plural, int $count): string => $count === 1 ? $single : $plural);
    Functions\when('get_option')->justReturn('0');
    Functions\when('locate_template')->justReturn('');
    Functions\when('load_template')->alias(function (string $file, bool $once, array $args): void {
        require $file;
    });
    Functions\when('get_post')->alias(fn (int $id): ?WP_Post => $GLOBALS['yourstoryz_page_posts'][$id] ?? null);
    Functions\when('get_permalink')->alias(fn (WP_Post $post): string => 'https://example.test/stories/'.$post->ID.'/');
    Functions\when('get_the_title')->alias(fn (WP_Post $post): string => $post->post_title);
    Functions\when('get_the_tags')->justReturn([yourstoryzTag('en'), yourstoryzTag('IBC2025')]);
    Functions\when('get_tag_link')->alias(fn (WP_Term $tag): string => 'https://example.test/tag/'.strtolower($tag->name).'/');
    Functions\when('get_post_type_archive_link')->justReturn('https://example.test/stories/');
    Functions\when('setup_postdata')->justReturn(true);
    Functions\when('get_query_var')->alias(fn (): int => $GLOBALS['yourstoryz_paged']);
    Functions\when('post_type_archive_title')->justReturn('Stories');
    Functions\when('get_the_excerpt')->justReturn('Visitors experienced live demos.');
    Functions\when('has_excerpt')->justReturn(true);
    Functions\when('wp_strip_all_tags')->alias(fn (string $text): string => trim(strip_tags($text)));
    Functions\when('strip_shortcodes')->alias(fn (string $text): string => preg_replace('#\[[^\]]+\]#', '', $text));
    Functions\when('wp_trim_words')->returnArg();
    Functions\when('paginate_links')->justReturn(['<span class="page-numbers current">1</span>', '<a class="page-numbers" href="/stories/page/2/">2</a>']);
    Functions\when('wp_kses_post')->returnArg();
    Functions\when('post_password_required')->alias(fn (WP_Post $post): bool => $post->post_password !== '');
    Functions\when('get_the_password_form')->justReturn('<form class="post-password-form"></form>');
});

it('registers the current story and all stories blocks from their directories', function () {
    Actions\expectAdded('init')->once();
    $registrations = yourstoryzCaptureBlockRegistrations();

    yourstoryzStoryPage()->register();
    yourstoryzStoryPage()->registerBlocks();

    expect($registrations)->toHaveCount(2)
        ->and($registrations[0][0])->toEndWith('/blocks/current-story')
        ->and($registrations[0][1])->toBe(['render_callback'])
        ->and($registrations[1][0])->toEndWith('/blocks/all-stories')
        ->and($registrations[1][1])->toBe(['render_callback']);
});

it('shows a placeholder with the block title in the editor instead of querying', function () {
    expect(yourstoryzStoryPage(true)->renderCurrentStory())->toContain('>Current story</div>')
        ->and(yourstoryzStoryPage(true)->renderAllStories())->toContain('>All stories</div>');
});

it('renders nothing for the archive view outside the story archive', function () {
    yourstoryzWpState(['archive' => false]);
    $GLOBALS['wp_query'] = yourstoryzArchiveQuery([yourstoryzPagePost(1, 'Nieuwste')], 1);

    expect(yourstoryzStoryPage()->renderAllStories())->toBe('');
});

it('renders a story with a back link, its meta, the video and related stories', function () {
    WP_Query::$stories = [yourstoryzPagePost(20, 'An Inside Look at SES')];

    $html = yourstoryzStoryPage()->single($GLOBALS['yourstoryz_page_posts'][12]);

    expect($html)->toContain('href="https://example.test/stories/"')
        ->toContain('>Day Three at IBC</h1>')
        ->toContain('Video by John Wittmaekers')
        ->toContain('<time datetime="2025-01-07T10:00:00+00:00">7 januari 2025</time>')
        ->toContain('<span class="ys-lang">EN</span>')
        ->toContain('data-ys-video')
        ->toContain('<p>Inhoud 12</p>')
        ->toContain('More stories')
        ->toContain('>An Inside Look at SES</h3>')
        ->and(WP_Query::$lastArgs)->toMatchArray(['post__not_in' => [12], 'posts_per_page' => 3, 'post_status' => 'publish'])
        ->and(WP_Query::$lastArgs['meta_query'])->toBe([['key' => StoryMeta::LANG, 'value' => 'en']]);
});

it('keeps the related stories unfiltered when the story has no language', function () {
    yourstoryzWpState(['meta' => []]);

    yourstoryzStoryPage()->single($GLOBALS['yourstoryz_page_posts'][12]);

    expect(WP_Query::$lastArgs)->not->toHaveKey('meta_query');
});

it('shows the password form instead of the content for a password protected story', function () {
    $GLOBALS['yourstoryz_page_posts'][12]->post_password = 'geheim';

    $html = yourstoryzStoryPage()->single($GLOBALS['yourstoryz_page_posts'][12]);

    expect($html)->toContain('post-password-form')
        ->not->toContain('Inhoud 12')
        ->not->toContain('data-ys-video')
        ->not->toContain('More stories');
});

it('puts a vertical video in its own column', function () {
    expect(yourstoryzStoryPage()->single($GLOBALS['yourstoryz_page_posts'][12]))->toContain('ys:@3xl:grid-cols-[minmax(0,26rem)_minmax(0,1fr)]');
});

it('shows the tags without the language tag', function () {
    $html = yourstoryzStoryPage()->single($GLOBALS['yourstoryz_page_posts'][12]);

    expect($html)->toContain('>#IBC2025</a>')->not->toContain('>#en</a>');
});

it('renders nothing for a post that is not a story', function () {
    $GLOBALS['yourstoryz_page_posts'][5] = yourstoryzPagePost(5, 'Pagina');
    $GLOBALS['yourstoryz_page_posts'][5]->post_type = 'page';

    expect(yourstoryzStoryPage()->single($GLOBALS['yourstoryz_page_posts'][5]))->toBe('');
});

it('features the newest story on the first page of the overview', function () {
    $GLOBALS['wp_query'] = yourstoryzArchiveQuery([yourstoryzPagePost(1, 'Nieuwste'), yourstoryzPagePost(2, 'Tweede')], 63);

    $html = yourstoryzStoryPage()->archive();

    expect($html)->toContain('>Stories</h1>')
        ->toContain('63 stories')
        ->toContain('Nieuwste</a>')
        ->toContain('Latest</span>')
        ->toContain('Visitors experienced live demos.')
        ->toContain('>Tweede</h2>')
        ->toContain('<span class="page-numbers current">1</span>');
});

it('shows the department name as the title of a department page', function () {
    yourstoryzWpState(['department' => true]);
    Functions\when('single_term_title')->justReturn('IBC 2025');
    $GLOBALS['wp_query'] = yourstoryzArchiveQuery([yourstoryzPagePost(1, 'Nieuwste')], 1);

    expect(yourstoryzStoryPage()->renderAllStories())->toContain('>IBC 2025</h1>')
        ->toContain('1 story');
});

it('builds the featured excerpt without the repeated title when there is no hand-written excerpt', function () {
    Functions\when('has_excerpt')->justReturn(false);
    $story = yourstoryzPagePost(1, 'Nieuwste');
    $story->post_content = "<!-- wp:heading -->\n<h1>Nieuwste</h1>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>Eerste zin.</p>\n<!-- /wp:paragraph -->";

    $GLOBALS['wp_query'] = yourstoryzArchiveQuery([$story], 1);

    $html = yourstoryzStoryPage()->archive();

    expect($html)->toContain('Eerste zin.')->not->toContain('Visitors experienced live demos.')->not->toContain('>Nieuwste</h1>');
});

it('strips shortcodes from the featured excerpt built from the content', function () {
    Functions\when('has_excerpt')->justReturn(false);
    $story = yourstoryzPagePost(1, 'Nieuwste');
    $story->post_content = '<p>Eerste zin [gallery ids="1,2"] en verder.</p>';

    $GLOBALS['wp_query'] = yourstoryzArchiveQuery([$story], 1);

    expect(yourstoryzStoryPage()->archive())->toContain('Eerste zin  en verder.')->not->toContain('[gallery');
});

it('never builds the featured excerpt from the content of a password-protected story', function () {
    Functions\when('has_excerpt')->justReturn(false);
    $story = yourstoryzPagePost(1, 'Nieuwste');
    $story->post_password = 'secret';
    $story->post_content = '<p>Geheime tekst.</p>';

    $GLOBALS['wp_query'] = yourstoryzArchiveQuery([$story], 1);

    expect(yourstoryzStoryPage()->archive())->toContain('Visitors experienced live demos.')->not->toContain('Geheime tekst.');
});

it('shows every story as a card after the first page', function () {
    $GLOBALS['yourstoryz_paged'] = 2;
    $GLOBALS['wp_query'] = yourstoryzArchiveQuery([yourstoryzPagePost(8, 'Achtste')], 9);

    $html = yourstoryzStoryPage()->archive();

    expect($html)->toContain('>Achtste</h2>')->not->toContain('Latest');
});

it('says so when there are no stories', function () {
    $GLOBALS['wp_query'] = yourstoryzArchiveQuery([], 0);

    expect(yourstoryzStoryPage()->archive())->toContain('No stories found.');
});

it('drops an opening heading that repeats the title', function () {
    $GLOBALS['yourstoryz_page_posts'][12]->post_content = "\n<h2 class=\"wp-block-heading\">Day Three at IBC</h2>\n<p>Inhoud</p>";
    Functions\when('wp_strip_all_tags')->alias(fn (string $text): string => strip_tags($text));

    expect(yourstoryzStoryPage()->single($GLOBALS['yourstoryz_page_posts'][12]))->not->toContain('wp-block-heading')->toContain('<p>Inhoud</p>');
});

it('keeps an opening heading that differs from the title', function () {
    $GLOBALS['yourstoryz_page_posts'][12]->post_content = '<h2>Een andere kop</h2><p>Inhoud</p>';
    Functions\when('wp_strip_all_tags')->alias(fn (string $text): string => strip_tags($text));

    expect(yourstoryzStoryPage()->single($GLOBALS['yourstoryz_page_posts'][12]))->toContain('<h2>Een andere kop</h2>');
});
