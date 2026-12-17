<?php

use YourStoryz\Api\SourceContent;
use YourStoryz\Api\SourceStory;
use YourStoryz\Api\SourceVideo;
use YourStoryz\Api\StoryMapper;
use YourStoryz\Import\MarkdownToBlocks;
use YourStoryz\Import\PostDraft;
use YourStoryz\Import\PostPlanner;

function plannerFixture(int $id): array
{
    foreach (json_decode(file_get_contents(__DIR__.'/../Fixtures/stories.json'), true) as $story) {
        if ($story['id'] === $id) {
            return $story;
        }
    }

    throw new RuntimeException("Fixture {$id} missing");
}

function plannerStory(array $contents, string $description = "Eerste alinea.\n\nTweede <b>alinea</b>\nmet regeleinde."): SourceStory
{
    return new SourceStory(
        id: 7,
        title: 'Algemene titel',
        description: $description,
        video: new SourceVideo(3, null, 'https://example.com/v.mp4', 'https://example.com/t.jpg', $contents),
        author: null,
        createdAt: '2025-01-01T00:00:00.000000Z',
        updatedAt: '2025-01-02T00:00:00.000000Z',
    );
}

function plannerContent(int $id, string $lang, string $type, array $selected = [], string $content = 'Tekst'): SourceContent
{
    return new SourceContent($id, $lang, $type, "Titel {$id}", $content, [], $selected, '2025-02-0'.$id.'T00:00:00.000000Z');
}

function plannedStory(int $id, string $siteLang = 'nl'): PostDraft
{
    return (new PostPlanner)->plan((new StoryMapper)->map(plannerFixture($id)), $siteLang);
}

it('plans the story title and description as English for a story without contents', function () {
    $draft = plannedStory(1023, 'de');

    expect($draft->lang)->toBe('en')
        ->and($draft->tags)->toBe(['en'])
        ->and($draft->contentId)->toBeNull()
        ->and($draft->title)->toBe('Voorbeeldverhaal 1023')
        ->and($draft->meta['_ysz_lang'])->toBe('en')
        ->and($draft->meta['_ysz_content_id'])->toBe('');
});

it('plans the news text in the site language', function (string $siteLang, int $contentId) {
    $draft = plannedStory(1313, $siteLang);

    expect($draft->lang)->toBe($siteLang)
        ->and($draft->contentId)->toBe($contentId);
})->with([
    'Dutch' => ['nl', 1211],
    'English' => ['en', 1210],
]);

it('falls back to the English news text when the site language has none', function () {
    $draft = plannedStory(1313, 'de');

    expect($draft->lang)->toBe('en')
        ->and($draft->contentId)->toBe(1210);
});

it('plans the only news text when it is neither in the site language nor in English', function () {
    $draft = (new PostPlanner)->plan(plannerStory([plannerContent(1, 'fr', 'news'), plannerContent(2, 'nl', 'social')]), 'nl');

    expect($draft->lang)->toBe('fr')
        ->and($draft->contentId)->toBe(1);
});

it('plans the story itself when several news texts match neither the site language nor English', function () {
    $draft = (new PostPlanner)->plan(plannerStory([plannerContent(1, 'fr', 'news'), plannerContent(2, 'de', 'news')]), 'nl');

    expect($draft->contentId)->toBeNull()
        ->and($draft->lang)->toBe('en')
        ->and($draft->title)->toBe('Algemene titel');
});

it('ignores social contents', function () {
    $draft = (new PostPlanner)->plan(plannerStory([plannerContent(1, 'nl', 'social'), plannerContent(2, 'en', 'news')]), 'nl');

    expect($draft->contentId)->toBe(2);
});

it('plans the story itself when there are only social contents', function () {
    $draft = (new PostPlanner)->plan(plannerStory([plannerContent(1, 'nl', 'social'), plannerContent(2, 'en', 'social')]), 'nl');

    expect($draft->contentId)->toBeNull()
        ->and($draft->date)->toBe('2025-01-01T00:00:00.000000Z');
});

it('matches the language case-insensitively and takes the first news text of a language', function () {
    $draft = (new PostPlanner)->plan(plannerStory([
        plannerContent(1, 'en', 'news'),
        plannerContent(2, 'NL', 'news'),
        plannerContent(3, 'nl', 'news'),
    ]), 'nl');

    expect($draft->contentId)->toBe(2);
});

it('builds tags from the language and the cleaned selected hashtags', function () {
    $draft = (new PostPlanner)->plan(plannerStory([
        plannerContent(1, 'nl', 'news', ['#een', ' #twee ', '#een', '#', '', 'drie']),
    ]), 'nl');

    expect($draft->tags)->toBe(['nl', 'een', 'twee', 'drie']);
});

it('does not use hashtags and keeps the draft fields from the content', function () {
    $content = new SourceContent(9, 'nl', 'news', 'Nieuws', 'Tekst', ['#nietgebruikt'], ['#wel'], '2025-03-03T00:00:00.000000Z');
    $draft = (new PostPlanner)->plan(plannerStory([$content]), 'nl');

    expect($draft->tags)->toBe(['nl', 'wel'])
        ->and($draft->title)->toBe('Nieuws')
        ->and($draft->date)->toBe('2025-03-03T00:00:00.000000Z')
        ->and($draft->contentId)->toBe(9);
});

it('fills the source meta', function () {
    $story = (new StoryMapper)->map(plannerFixture(1313));
    $draft = (new PostPlanner)->plan($story, 'nl');

    expect($draft->meta)->toBe([
        '_ysz_source_id' => '1313',
        '_ysz_lang' => 'nl',
        '_ysz_content_id' => '1211',
        '_ysz_video_id' => '1802',
        '_ysz_video_url' => 'https://example.com/video_url/1313.jpg',
        '_ysz_orientation' => 'horizontal',
        '_ysz_author' => 'Voorbeeldauteur',
        '_ysz_updated_at' => $story->updatedAt,
    ]);
});

it('uses empty meta values for a missing orientation and author', function () {
    $draft = (new PostPlanner)->plan(plannerStory([]), 'nl');

    expect($draft->meta['_ysz_orientation'])->toBe('')
        ->and($draft->meta['_ysz_author'])->toBe('');
});

it('writes the description as escaped paragraph blocks', function () {
    $draft = (new PostPlanner)->plan(plannerStory([]), 'nl');

    expect($draft->content)->toBe(
        "<!-- wp:paragraph -->\n<p>Eerste alinea.</p>\n<!-- /wp:paragraph -->\n\n"
        ."<!-- wp:paragraph -->\n<p>Tweede &lt;b&gt;alinea&lt;/b&gt;<br>met regeleinde.</p>\n<!-- /wp:paragraph -->"
    );
});

it('converts markdown paragraphs from the fixture to blocks', function () {
    $draft = plannedStory(1313);

    expect($draft->content)->toStartWith(
        "<!-- wp:paragraph -->\n<p>Lorem <strong>ipsum</strong> dolor sit amet.</p>\n<!-- /wp:paragraph -->\n\n"
        ."<!-- wp:paragraph -->\n<p>Consectetur adipiscing elit.</p>\n<!-- /wp:paragraph -->"
    );
});

it('adds the other news texts below the chosen one, each in its own section', function () {
    $draft = (new PostPlanner)->plan(plannerStory([
        plannerContent(1, 'en', 'news', [], 'English text.'),
        plannerContent(2, 'nl', 'social', [], 'Social text.'),
        plannerContent(3, 'nl', 'news', [], 'Dutch text.'),
        plannerContent(4, 'de', 'news', [], 'German text.'),
    ]), 'nl');

    expect($draft->contentId)->toBe(3)
        ->and($draft->content)->toBe(
            "<!-- wp:paragraph -->\n<p>Dutch text.</p>\n<!-- /wp:paragraph -->\n\n"
            ."<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->\n\n"
            ."<!-- wp:group {\"tagName\":\"section\",\"className\":\"ys-translation\"} -->\n<section class=\"wp-block-group ys-translation\">"
            ."<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Titel 1</h2>\n<!-- /wp:heading -->\n\n"
            ."<!-- wp:paragraph -->\n<p>English text.</p>\n<!-- /wp:paragraph --></section>\n<!-- /wp:group -->\n\n"
            ."<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->\n\n"
            ."<!-- wp:group {\"tagName\":\"section\",\"className\":\"ys-translation\"} -->\n<section class=\"wp-block-group ys-translation\">"
            ."<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Titel 4</h2>\n<!-- /wp:heading -->\n\n"
            ."<!-- wp:paragraph -->\n<p>German text.</p>\n<!-- /wp:paragraph --></section>\n<!-- /wp:group -->"
        );
});

it('adds every news text below the story itself when none is chosen', function () {
    $draft = (new PostPlanner)->plan(plannerStory([
        plannerContent(1, 'fr', 'news', [], 'French text.'),
        plannerContent(2, 'de', 'news', [], 'German text.'),
    ], 'Description.'), 'nl');

    expect($draft->contentId)->toBeNull()
        ->and($draft->content)->toStartWith("<!-- wp:paragraph -->\n<p>Description.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:separator -->")
        ->and(substr_count($draft->content, '<section class="wp-block-group ys-translation">'))->toBe(2)
        ->and($draft->content)->toContain('French text.')
        ->and($draft->content)->toContain('German text.');
});

it('adds no sections for a story with one news text', function () {
    $draft = (new PostPlanner)->plan(plannerStory([plannerContent(1, 'nl', 'news', [], 'Dutch text.')]), 'nl');

    expect($draft->content)->toBe("<!-- wp:paragraph -->\n<p>Dutch text.</p>\n<!-- /wp:paragraph -->");
});

it('drops the opening heading of a translation when it repeats the title', function (string $markdown) {
    $blocks = (new MarkdownToBlocks)->translation(' My story ', $markdown);

    expect(substr_count($blocks, 'My story'))->toBe(1)
        ->and($blocks)->toContain('<h2 class="wp-block-heading">My story</h2>')
        ->and($blocks)->toContain('<p>Text.</p>');
})->with([
    'h1' => ["# My story\n\nText."],
    'h2 with closing hashes and other case' => ["## my STORY ##\nText."],
    'leading blank lines' => ["\n\n# My story\n\nText."],
]);

it('keeps an opening heading of a translation that differs from the title', function () {
    $blocks = (new MarkdownToBlocks)->translation('My story', "# My story continues\n\nText.");

    expect($blocks)->toContain('<h1 class="wp-block-heading">My story continues</h1>')
        ->and($blocks)->toContain('<h2 class="wp-block-heading">My story</h2>');
});

it('escapes the translation title and leaves the heading out without a title', function () {
    expect((new MarkdownToBlocks)->translation('<b>A & B</b>', 'Text.'))->toContain('<h2 class="wp-block-heading">&lt;b&gt;A &amp; B&lt;/b&gt;</h2>')
        ->and((new MarkdownToBlocks)->translation(' ', 'Text.'))->not->toContain('wp:heading');
});

it('converts headings, lists and other elements', function () {
    $blocks = (new MarkdownToBlocks)->fromMarkdown(
        "# Een\n\n## Twee\n\n### Drie\n\n- a\n- b\n  - c\n\n1. x\n2. y\n\n> quote\n\n---"
    );

    expect($blocks)
        ->toContain("<!-- wp:heading {\"level\":1} -->\n<h1 class=\"wp-block-heading\">Een</h1>\n<!-- /wp:heading -->")
        ->toContain("<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Twee</h2>\n<!-- /wp:heading -->")
        ->toContain('<!-- wp:heading {"level":3} -->')
        ->toContain("<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>a</li>\n<!-- /wp:list-item -->")
        ->toContain("<li>b<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>c</li>")
        ->toContain('<!-- wp:list {"ordered":true} -->')
        ->toContain('<ol class="wp-block-list">')
        ->toContain('<!-- wp:html -->')
        ->toContain('<blockquote>')
        ->toContain('<hr>');
});

it('escapes raw html in markdown and blocks unsafe links', function () {
    $blocks = (new MarkdownToBlocks)->fromMarkdown("<script>alert(1)</script>\n\n[x](javascript:alert(1))");

    expect($blocks)->not->toContain('<script>')
        ->and($blocks)->not->toContain('href="javascript:');
});

it('keeps non-ascii characters intact', function () {
    expect((new MarkdownToBlocks)->fromMarkdown('Één café – “quote” €'))->toContain('Één café – “quote” €');
});

it('returns no blocks for empty input', function () {
    expect((new MarkdownToBlocks)->fromMarkdown(''))->toBe('')
        ->and((new MarkdownToBlocks)->fromPlainText(" \n"))->toBe('');
});
