<?php

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use YourStoryz\PostType;

beforeEach(function () {
    Functions\when('__')->returnArg(1);
    Functions\when('sanitize_title')->returnArg();
    Functions\when('get_option')->alias(fn (string $key, mixed $default = false): mixed => $GLOBALS['yourstoryz_options'][$key] ?? $default);
    $GLOBALS['yourstoryz_options'] = [];
    $this->taxonomies = [];
    Functions\when('register_taxonomy')->alias(function (string $name, string $objectType, array $args) {
        $this->taxonomies[$name] = [$objectType, $args];
    });
});

it('registers the post type on init', function () {
    Actions\expectAdded('init')->twice();

    (new PostType)->register();

    $this->addToAssertionCount(1);
});

it('uses the stored slug for the rewrite rules', function () {
    $GLOBALS['yourstoryz_options']['yourstoryz_slug'] = 'verhalen';
    $arguments = null;
    Functions\expect('register_post_type')->once()->andReturnUsing(function (string $name, array $args) use (&$arguments) {
        $arguments = $args;
    });
    Functions\expect('register_taxonomy_for_object_type')->once();

    (new PostType)->registerPostType();

    expect($arguments['rewrite'])->toBe(['slug' => 'verhalen']);
});

it('flushes the rewrite rules only when a flush is pending', function () {
    Functions\when('delete_option')->justReturn(true);
    $flushes = 0;
    Functions\expect('flush_rewrite_rules')->once()->andReturnUsing(function () use (&$flushes) {
        $flushes++;
    });

    (new PostType)->flushPendingRewrite();

    expect($flushes)->toBe(0);

    $GLOBALS['yourstoryz_options']['yourstoryz_flush_rewrite'] = '1';
    (new PostType)->flushPendingRewrite();

    expect($flushes)->toBe(1);
});

it('registers the story type with the expected arguments', function () {
    $arguments = null;
    Functions\expect('register_post_type')
        ->once()
        ->andReturnUsing(function (string $name, array $args) use (&$arguments) {
            $arguments = [$name, $args];
        });
    Functions\expect('register_taxonomy_for_object_type')->once();

    (new PostType)->registerPostType();

    [$name, $args] = $arguments;

    expect($name)->toBe('yourstoryz_story')
        ->and($args['public'])->toBeTrue()
        ->and($args['has_archive'])->toBeTrue()
        ->and($args['show_in_rest'])->toBeTrue()
        ->and($args['show_in_menu'])->toBeTrue()
        ->and($args['menu_position'])->toBe(6)
        ->and($args['menu_icon'])->toBe('dashicons-format-video')
        ->and($args['capabilities'])->toBe(['create_posts' => 'do_not_allow'])
        ->and($args['map_meta_cap'])->toBeTrue()
        ->and($args['rewrite'])->toBe(['slug' => 'stories'])
        ->and($args['supports'])->toBe(['title', 'editor', 'excerpt', 'thumbnail'])
        ->and($args['labels']['name'])->toBe('Stories');
});

it('attaches post_tag to the story type', function () {
    $attached = [];
    Functions\expect('register_post_type')->once();
    Functions\expect('register_taxonomy_for_object_type')
        ->once()
        ->andReturnUsing(function (string $taxonomy, string $postType) use (&$attached) {
            $attached = [$taxonomy, $postType];
        });

    (new PostType)->registerPostType();

    expect($attached)->toBe(['post_tag', 'yourstoryz_story']);
});

it('registers the department taxonomy before the story type, under the story slug', function () {
    $GLOBALS['yourstoryz_options']['yourstoryz_slug'] = 'verhalen';
    $calls = [];
    Functions\when('register_taxonomy')->alias(function (string $name, string $objectType, array $args) use (&$calls) {
        $calls[] = [$name, $objectType, $args];
    });
    Functions\expect('register_post_type')->once()->andReturnUsing(function (string $name, array $args) use (&$calls) {
        $calls[] = [$name, $args['taxonomies']];
    });
    Functions\expect('register_taxonomy_for_object_type')->once();

    (new PostType)->registerPostType();

    [$taxonomy, $postType] = $calls;

    expect($taxonomy[0])->toBe('yourstoryz_department')
        ->and($taxonomy[1])->toBe('yourstoryz_story')
        ->and($taxonomy[2]['public'])->toBeTrue()
        ->and($taxonomy[2]['show_in_rest'])->toBeTrue()
        ->and($taxonomy[2]['show_admin_column'])->toBeTrue()
        ->and($taxonomy[2]['rewrite'])->toBe(['slug' => 'verhalen/department'])
        ->and($taxonomy[2]['labels']['name'])->toBe('Departments')
        ->and($postType)->toBe(['yourstoryz_story', ['post_tag', 'yourstoryz_department']]);
});

it('registers the type before flushing rewrite rules on activation', function () {
    $calls = [];
    Functions\when('register_taxonomy')->alias(function () use (&$calls) {
        $calls[] = 'taxonomy';
    });
    Functions\expect('register_post_type')->once()->andReturnUsing(function () use (&$calls) {
        $calls[] = 'register';
    });
    Functions\expect('register_taxonomy_for_object_type')->once();
    Functions\expect('flush_rewrite_rules')->once()->andReturnUsing(function () use (&$calls) {
        $calls[] = 'flush';
    });

    PostType::activate();

    expect($calls)->toBe(['taxonomy', 'register', 'flush']);
});

it('unregisters the type and flushes rewrite rules on deactivation', function () {
    $calls = [];
    Functions\expect('unregister_post_type')->once()->andReturnUsing(function (string $name) use (&$calls) {
        $calls[] = 'unregister:'.$name;
    });
    Functions\when('unregister_taxonomy')->alias(function (string $name) use (&$calls) {
        $calls[] = 'unregister:'.$name;
    });
    Functions\expect('flush_rewrite_rules')->once()->andReturnUsing(function () use (&$calls) {
        $calls[] = 'flush';
    });

    PostType::deactivate();

    expect($calls)->toBe(['unregister:yourstoryz_story', 'unregister:yourstoryz_department', 'flush']);
});

function yourstoryzQuery(bool $main, bool $tag, mixed $postType = ''): WP_Query
{
    $query = Mockery::mock(WP_Query::class);
    $query->shouldReceive('is_main_query')->andReturn($main);
    $query->shouldReceive('is_tag')->andReturn($tag);
    $query->shouldReceive('get')->with('post_type')->andReturn($postType);

    return $query;
}

it('hooks the tag archive query on pre_get_posts', function () {
    Actions\expectAdded('pre_get_posts')->once();

    (new PostType)->register();

    $this->addToAssertionCount(1);
});

it('adds stories next to posts on the main tag archive query', function (mixed $existing, array $expected) {
    Functions\when('is_admin')->justReturn(false);
    $query = yourstoryzQuery(true, true, $existing);
    $query->shouldReceive('set')->once()->with('post_type', $expected);

    (new PostType)->includeStoriesInTagArchive($query);

    $this->addToAssertionCount(1);
})->with([
    'empty' => ['', ['post', 'yourstoryz_story']],
    'single type' => ['page', ['page', 'yourstoryz_story']],
    'list' => [['post', 'page'], ['post', 'page', 'yourstoryz_story']],
    'already there' => [['post', 'yourstoryz_story'], ['post', 'yourstoryz_story']],
]);

it('leaves a tag archive that already queries any post type alone', function () {
    Functions\when('is_admin')->justReturn(false);
    $query = yourstoryzQuery(true, true, 'any');
    $query->shouldNotReceive('set');

    (new PostType)->includeStoriesInTagArchive($query);

    $this->addToAssertionCount(1);
});

it('leaves admin, secondary and non-tag queries untouched', function (bool $admin, bool $main, bool $tag) {
    Functions\when('is_admin')->justReturn($admin);
    $query = yourstoryzQuery($main, $tag);
    $query->shouldNotReceive('set');

    (new PostType)->includeStoriesInTagArchive($query);

    $this->addToAssertionCount(1);
})->with([
    'admin' => [true, true, true],
    'secondary query' => [false, false, true],
    'not a tag archive' => [false, true, false],
]);
