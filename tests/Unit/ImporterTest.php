<?php

use Brain\Monkey\Functions;
use YourStoryz\Api\SourceContent;
use YourStoryz\Api\SourceStory;
use YourStoryz\Api\SourceVideo;
use YourStoryz\Import\Importer;

function importerStory(int $id, int $videoId, array $langs = ['nl'], ?int $departmentId = null): SourceStory
{
    $contents = array_map(
        fn (string $lang): SourceContent => new SourceContent($id * 10, $lang, 'news', "Titel {$id} {$lang}", 'Tekst', [], [], '2025-02-01T10:00:00.000000Z'),
        $langs,
    );

    return new SourceStory(
        id: $id,
        title: 'Algemeen',
        description: 'Omschrijving',
        video: new SourceVideo($videoId, null, 'https://example.com/v.mp4', "https://example.com/{$videoId}.jpg", $contents),
        author: null,
        createdAt: '2025-01-01T00:00:00.000000Z',
        updatedAt: '2025-01-02T00:00:00.000000Z',
        departmentId: $departmentId,
        departmentName: $departmentId === null ? '' : 'IBC 2025',
    );
}

beforeEach(function () {
    $this->queries = 0;
    $this->postRows = [];
    $this->attachmentRows = [];
    $this->inserted = [];
    $this->thumbnails = [];
    $this->attachmentMeta = [];
    $this->sideloads = [];
    $this->status = 'draft';
    $this->deleted = [];
    $this->terms = [];
    $this->legacy = [];
    $this->thumbnailed = [];
    $this->failedFlags = [];
    $this->postStatuses = [];
    $this->locale = 'nl_NL';
    $this->departmentFlags = [];
    $this->departmentTerms = [];
    $this->departmentResult = null;

    $test = $this;
    $GLOBALS['wpdb'] = new class($test)
    {
        public string $posts = 'wp_posts';

        public string $postmeta = 'wp_postmeta';

        public function __construct(private $test) {}

        public function prepare(string $query, ...$args): string
        {
            return $query;
        }

        public function get_results(string $query): array
        {
            $this->test->queries++;

            return str_contains($query, "'attachment'") ? $this->test->attachmentRows : $this->test->postRows;
        }
    };

    Functions\when('__')->returnArg(1);
    Functions\when('get_locale')->alias(fn () => $this->locale);
    Functions\when('wp_slash')->returnArg(1);
    Functions\when('wp_strip_all_tags')->alias(fn ($text) => strip_tags($text));
    Functions\when('wp_kses_post')->returnArg(1);
    Functions\when('wp_timezone')->alias(fn () => new DateTimeZone('Europe/Amsterdam'));
    Functions\when('get_option')->alias(fn ($key, $default = false) => match ($key) {
        'yourstoryz_deleted_stories' => $this->deleted,
        'yourstoryz_legacy_imports' => $this->legacy,
        default => $this->status,
    });
    Functions\when('wp_set_post_terms')->alias(function (int $postId, array $tags, string $taxonomy) {
        $this->terms[$postId] = [$tags, $taxonomy];

        return [];
    });
    Functions\when('wp_insert_post')->alias(function (array $arguments, bool $wpError = false) {
        $this->inserted[] = $arguments;

        return 100 + count($this->inserted);
    });
    Functions\when('set_post_thumbnail')->alias(function (int $postId, int $attachmentId) {
        $this->thumbnails[$postId] = $attachmentId;

        return true;
    });
    Functions\when('has_post_thumbnail')->alias(fn (int $postId) => isset($this->thumbnails[$postId]) || in_array($postId, $this->thumbnailed, true));
    Functions\when('update_post_meta')->alias(function (int $id, string $key, string $value) {
        if ($key === '_ysz_thumbnail_failed') {
            $this->failedFlags[$id] = $value;

            return true;
        }

        if ($key === '_ysz_department_id') {
            $this->departmentFlags[$id] = $value;

            return true;
        }

        $this->attachmentMeta[$id] = [$key, $value];

        return true;
    });
    Functions\when('get_post_meta')->alias(fn (int $id, string $key) => match ($key) {
        '_ysz_department_id' => $this->departmentFlags[$id] ?? '',
        default => $this->failedFlags[$id] ?? '',
    });
    Functions\when('delete_post_meta')->alias(function (int $id) {
        unset($this->failedFlags[$id]);

        return true;
    });
    Functions\when('get_post_status')->alias(fn (int $id) => $this->postStatuses[$id] ?? 'publish');
    Functions\when('sanitize_title')->alias(fn (string $title): string => strtolower(str_replace(' ', '-', $title)));
    Functions\when('get_terms')->justReturn([]);
    Functions\when('wp_insert_term')->justReturn(['term_id' => 40, 'term_taxonomy_id' => 41]);
    Functions\when('add_term_meta')->justReturn(1);
    Functions\when('wp_set_object_terms')->alias(function (int $postId, array $terms, string $taxonomy) {
        $this->departmentTerms[$postId] = [$terms, $taxonomy];

        return $this->departmentResult ?? [41];
    });
    Functions\when('media_sideload_image')->alias(function (string $url, int $postId, string $title, string $return) {
        $this->sideloads[] = [$url, $postId, $return];

        return 500 + count($this->sideloads);
    });
});

it('creates a post per planned draft with type, status, dates and meta', function () {
    $result = (new Importer)->import([importerStory(7, 3, ['nl'])]);

    expect($result->created)->toBe(1)
        ->and($result->skipped)->toBe(0)
        ->and($result->failed)->toBe(0)
        ->and($this->inserted)->toHaveCount(1);

    $arguments = $this->inserted[0];

    expect($arguments['post_type'])->toBe('yourstoryz_story')
        ->and($arguments['post_status'])->toBe('draft')
        ->and($arguments['post_title'])->toBe('Titel 7 nl')
        ->and($arguments['post_date_gmt'])->toBe('2025-02-01 10:00:00')
        ->and($arguments['post_date'])->toBe('2025-02-01 11:00:00')
        ->and($arguments['meta_input']['_ysz_source_id'])->toBe('7')
        ->and($arguments['meta_input']['_ysz_lang'])->toBe('nl');
});

it('sets terms on the post_tag taxonomy', function () {
    (new Importer)->import([importerStory(7, 3)]);

    expect($this->terms)->toBe([101 => [['nl'], 'post_tag']]);
});

it('leaves the date out when it is empty or invalid', function (string $createdAt) {
    $story = importerStory(7, 3, []);

    (new Importer)->import([new SourceStory($story->id, $story->title, $story->description, $story->video, null, $createdAt, $story->updatedAt)]);

    expect($this->inserted[0])->not->toHaveKey('post_date')
        ->and($this->inserted[0])->not->toHaveKey('post_date_gmt');
})->with(['', 'geen datum']);

it('uses the configured status and falls back to draft for unknown values', function (string $configured, string $expected) {
    $this->status = $configured;

    (new Importer)->import([importerStory(7, 3)]);

    expect($this->inserted[0]['post_status'])->toBe($expected);
})->with([
    ['publish', 'publish'],
    ['pending', 'draft'],
    ['private', 'draft'],
    ['', 'draft'],
]);

it('skips existing posts without writing and reads existing posts and attachments in two queries', function () {
    $this->postRows = [(object) ['post_id' => '55', 'source_id' => '7']];

    $result = (new Importer)->import([importerStory(7, 3), importerStory(8, 4), importerStory(9, 5)]);

    expect($result->created)->toBe(2)
        ->and($result->skipped)->toBe(1)
        ->and($this->inserted)->toHaveCount(2)
        ->and($this->queries)->toBe(2);
});

it('creates one post per story with the news text in the site language', function (string $locale, string $lang) {
    $this->locale = $locale;

    $result = (new Importer)->import([importerStory(7, 3, ['nl', 'en'])]);

    expect($result->created)->toBe(1)
        ->and($this->inserted)->toHaveCount(1)
        ->and($this->inserted[0]['meta_input']['_ysz_lang'])->toBe($lang)
        ->and($this->inserted[0]['post_title'])->toBe("Titel 7 {$lang}");
})->with([
    'Dutch site' => ['nl_NL', 'nl'],
    'English site' => ['en_GB', 'en'],
    'German site falls back to English' => ['de_DE_formal', 'en'],
]);

it('skips a story that already has a post, also in another language', function () {
    $this->locale = 'en_US';
    $this->postRows = [(object) ['post_id' => '55', 'source_id' => '7']];

    $result = (new Importer)->import([importerStory(7, 3, ['nl', 'en'])]);

    expect($result->created)->toBe(0)
        ->and($result->skipped)->toBe(1)
        ->and($this->inserted)->toBe([]);
});

it('creates nothing on a second run over the same stories', function () {
    $stories = [importerStory(7, 3, ['nl', 'en']), importerStory(8, 4)];

    (new Importer)->import($stories);
    $this->postRows = array_map(
        fn (array $arguments) => (object) ['post_id' => '1', 'source_id' => $arguments['meta_input']['_ysz_source_id']],
        $this->inserted,
    );
    $second = (new Importer)->import($stories);

    expect($second->created)->toBe(0)
        ->and($second->skipped)->toBe(2);
});

it('does not create the same story twice within one run', function () {
    $result = (new Importer)->import([importerStory(7, 3), importerStory(7, 3)]);

    expect($result->created)->toBe(1)
        ->and($result->skipped)->toBe(1);
});

it('sideloads the thumbnail and marks the attachment with the video id', function () {
    $result = (new Importer)->import([importerStory(7, 3, ['nl', 'en'])]);

    expect($result->created)->toBe(1)
        ->and($this->sideloads)->toBe([['https://example.com/3.jpg', 101, 'id']])
        ->and($this->attachmentMeta[501])->toBe(['_ysz_video_id', '3'])
        ->and($this->thumbnails)->toBe([101 => 501]);
});

it('reuses an attachment that already exists for the video', function () {
    $this->attachmentRows = [(object) ['video_id' => '3', 'attachment_id' => '42']];

    (new Importer)->import([importerStory(7, 3)]);

    expect($this->sideloads)->toBe([])
        ->and($this->thumbnails)->toBe([101 => 42]);
});

it('does not sideload for a story whose posts all exist and have a thumbnail', function () {
    $this->thumbnailed = [55];
    $this->postRows = [(object) ['post_id' => '55', 'source_id' => '7']];

    (new Importer)->import([importerStory(7, 3)]);

    expect($this->sideloads)->toBe([]);
});

it('gives a skipped post without thumbnail one, reusing the attachment of the video', function () {
    $this->failedFlags = [55 => '1'];
    $this->postRows = [(object) ['post_id' => '55', 'source_id' => '7']];
    $this->attachmentRows = [(object) ['video_id' => '3', 'attachment_id' => '42']];

    $result = (new Importer)->import([importerStory(7, 3)]);

    expect($result->created)->toBe(0)
        ->and($result->skipped)->toBe(1)
        ->and($this->inserted)->toBe([])
        ->and($this->sideloads)->toBe([])
        ->and($this->thumbnails)->toBe([55 => 42])
        ->and($this->failedFlags)->toBe([]);
});

it('leaves a skipped post without the failure flag alone, even when it has no thumbnail', function () {
    $this->postRows = [(object) ['post_id' => '55', 'source_id' => '7']];

    (new Importer)->import([importerStory(7, 3)]);

    expect($this->sideloads)->toBe([])->and($this->thumbnails)->toBe([]);
});

it('does not retry the thumbnail of a trashed post', function () {
    $this->failedFlags = [55 => '1'];
    $this->postStatuses = [55 => 'trash'];
    $this->postRows = [(object) ['post_id' => '55', 'source_id' => '7']];

    (new Importer)->import([importerStory(7, 3)]);

    expect($this->sideloads)->toBe([])->and($this->thumbnails)->toBe([]);
});

it('does not retry the thumbnail when the story has no thumbnail url', function () {
    $this->failedFlags = [55 => '1'];
    $this->postRows = [(object) ['post_id' => '55', 'source_id' => '7']];
    $story = importerStory(7, 3);
    $video = $story->video;

    (new Importer)->import([new SourceStory($story->id, $story->title, $story->description, new SourceVideo($video->id, null, $video->videoUrl, '', $video->contents), null, $story->createdAt, $story->updatedAt)]);

    expect($this->sideloads)->toBe([])->and($this->thumbnails)->toBe([]);
});

it('sideloads once for skipped posts of one video that have no thumbnail yet', function () {
    $this->failedFlags = [55 => '1', 56 => '1'];
    $this->postRows = [
        (object) ['post_id' => '55', 'source_id' => '7'],
        (object) ['post_id' => '56', 'source_id' => '7'],
    ];

    (new Importer)->import([importerStory(7, 3, ['nl', 'en'])]);

    expect($this->sideloads)->toHaveCount(1)
        ->and($this->thumbnails)->toBe([55 => 501, 56 => 501]);
});

it('leaves the thumbnail of a skipped post that already has one untouched', function () {
    $this->thumbnailed = [55];
    $this->postRows = [(object) ['post_id' => '55', 'source_id' => '7']];

    $result = (new Importer)->import([importerStory(7, 3)]);

    expect($result->skipped)->toBe(1)
        ->and($this->sideloads)->toBe([])
        ->and($this->thumbnails)->toBe([]);
});

it('keeps the post without featured image and reports a message when the sideload fails', function () {
    Functions\when('media_sideload_image')->alias(function () {
        $this->sideloads[] = true;

        return new WP_Error('http', 'Download mislukt');
    });

    $result = (new Importer)->import([importerStory(7, 3, ['nl', 'en']), importerStory(8, 3)]);

    expect($result->created)->toBe(2)
        ->and($result->failed)->toBe(0)
        ->and($this->thumbnails)->toBe([])
        ->and($this->failedFlags)->toBe([101 => '1', 102 => '1'])
        ->and($this->sideloads)->toHaveCount(1)
        ->and($result->messages)->toHaveCount(1)
        ->and($result->messages[0])->toContain('Download mislukt');
});

it('counts a WP_Error on insert as failed and continues with the next story', function () {
    Functions\when('wp_insert_post')->alias(function (array $arguments) {
        if ($arguments['meta_input']['_ysz_source_id'] === '7') {
            return new WP_Error('db', 'Kon niet opslaan');
        }
        $this->inserted[] = $arguments;

        return 100 + count($this->inserted);
    });

    $result = (new Importer)->import([importerStory(7, 3), importerStory(8, 4)]);

    expect($result->created)->toBe(1)
        ->and($result->failed)->toBe(1)
        ->and($result->messages[0])->toContain('Kon niet opslaan')
        ->and($this->inserted)->toHaveCount(1);
});

it('counts an exception as failed and continues', function () {
    Functions\when('wp_insert_post')->alias(function (array $arguments) {
        if ($arguments['meta_input']['_ysz_source_id'] === '7') {
            throw new RuntimeException('Boom');
        }
        $this->inserted[] = $arguments;

        return 100 + count($this->inserted);
    });

    $result = (new Importer)->import([importerStory(7, 3), importerStory(8, 4)]);

    expect($result->created)->toBe(1)
        ->and($result->failed)->toBe(1)
        ->and($result->messages[0])->toContain('Boom');
});

it('skips a story that is in the deleted list', function (array $deleted) {
    $this->deleted = $deleted;

    $result = (new Importer)->import([importerStory(7, 3, ['nl', 'en']), importerStory(8, 4)]);

    expect($result->created)->toBe(1)
        ->and($result->skipped)->toBe(1)
        ->and($this->queries)->toBe(2)
        ->and(array_column($this->sideloads, 1))->toBe([101])
        ->and(array_map(fn (array $arguments) => $arguments['meta_input']['_ysz_source_id'], $this->inserted))->toBe(['8']);
})->with([
    'story id' => [['7']],
    'language key of an older version' => [['7|en']],
]);

it('skips a story whose story id or video id is in the legacy registry', function (array $legacy) {
    $this->legacy = $legacy;

    $result = (new Importer)->import([importerStory(7, 3, ['nl', 'en']), importerStory(8, 4)]);

    expect($result->created)->toBe(1)
        ->and($result->skipped)->toBe(1)
        ->and($this->inserted)->toHaveCount(1)
        ->and($this->inserted[0]['meta_input']['_ysz_source_id'])->toBe('8')
        ->and($this->sideloads)->toHaveCount(1);
})->with([
    'story id' => [['story_ids' => [7]]],
    'video id' => [['video_ids' => [3]]],
]);

it('skips a story whose chosen content id is in the legacy registry', function () {
    $this->legacy = ['content_ids' => [70]];

    $result = (new Importer)->import([importerStory(7, 3, ['nl']), importerStory(8, 4)]);

    expect($result->created)->toBe(1)
        ->and($result->skipped)->toBe(1)
        ->and($this->inserted[0]['meta_input']['_ysz_source_id'])->toBe('8');
});

it('gives a new post from a department its department and remembers that', function () {
    $result = (new Importer)->import([importerStory(7, 3, ['nl'], 5), importerStory(8, 4)]);

    expect($result->created)->toBe(2)
        ->and($this->departmentTerms)->toBe([101 => [[40], 'yourstoryz_department']])
        ->and($this->departmentFlags)->toBe([101 => '5']);
});

it('gives a post imported before departments existed its department once', function (array $flags, array $expected) {
    $this->postRows = [(object) ['post_id' => '55', 'source_id' => '7']];
    $this->departmentFlags = $flags;

    $result = (new Importer)->import([importerStory(7, 3, ['nl'], 5)]);

    expect($result->skipped)->toBe(1)
        ->and($this->inserted)->toBe([])
        ->and($this->departmentTerms)->toBe($expected);
})->with([
    'not assigned yet' => [[], [55 => [[40], 'yourstoryz_department']]],
    'assigned before, maybe removed by an editor' => [[55 => '5'], []],
]);

it('renames the department of a story that is skipped', function () {
    $this->postRows = [(object) ['post_id' => '55', 'source_id' => '7']];
    $this->departmentFlags = [55 => '5'];
    $renamed = [];
    Functions\when('get_terms')->justReturn([40]);
    Functions\when('get_term')->alias(function (int $id) {
        $term = new WP_Term;
        $term->term_id = $id;
        $term->name = 'IBC 2024';

        return $term;
    });
    Functions\when('wp_update_term')->alias(function (int $id, string $taxonomy, array $arguments) use (&$renamed) {
        $renamed[] = [$id, $arguments['name']];

        return ['term_id' => $id];
    });

    (new Importer)->import([importerStory(7, 3, ['nl'], 5)]);

    expect($renamed)->toBe([[40, 'IBC 2025']])
        ->and($this->departmentTerms)->toBe([]);
});

it('reports a department that could not be saved, keeps the post and tries again next time', function () {
    $this->departmentResult = new WP_Error('invalid_taxonomy', 'Invalid taxonomy.');

    $result = (new Importer)->import([importerStory(7, 3, ['nl'], 5)]);

    expect($result->created)->toBe(1)
        ->and($result->failed)->toBe(0)
        ->and($result->messages)->toContain('Story 7 (nl): department not saved: Invalid taxonomy.')
        ->and($this->departmentFlags)->toBe([]);
});
