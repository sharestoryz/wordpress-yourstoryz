<?php

use YourStoryz\Admin\Menu;
use YourStoryz\Admin\PreviewPage;
use YourStoryz\Admin\SettingsPage;

function yourstoryzMenu(): Menu
{
    return new Menu(
        (new ReflectionClass(SettingsPage::class))->newInstanceWithoutConstructor(),
        (new ReflectionClass(PreviewPage::class))->newInstanceWithoutConstructor(),
    );
}

beforeEach(function () {
    Brain\Monkey\Functions\when('__')->returnArg(1);
});

it('registers the menu before the post type submenus', function () {
    Brain\Monkey\Actions\expectAdded('admin_menu')->twice();

    yourstoryzMenu()->register();

    $this->addToAssertionCount(1);
});

it('opens the top-level page to editors and keeps the subpages for administrators', function () {
    $pages = [];
    Brain\Monkey\Functions\when('add_menu_page')->alias(function (string $title, string $label, string $capability, string $slug) use (&$pages) {
        $pages['top'] = [$slug, $capability];
    });
    Brain\Monkey\Functions\when('add_submenu_page')->alias(function (string $parent, string $title, string $label, string $capability, string $slug) use (&$pages) {
        $pages[$title] = [$slug, $capability];
    });

    yourstoryzMenu()->addMenu();

    expect($pages)->toBe([
        'top' => ['yourstoryz', 'edit_posts'],
        'Settings' => ['yourstoryz', 'manage_options'],
        'Preview' => [PreviewPage::SLUG, 'manage_options'],
    ]);
});

it('drops the Settings landing item for users who cannot manage options', function (bool $canManage, int $removed) {
    Brain\Monkey\Functions\when('current_user_can')->alias(fn (string $capability): bool => $canManage && $capability === 'manage_options');
    $calls = 0;
    Brain\Monkey\Functions\when('remove_submenu_page')->alias(function (string $parent, string $slug) use (&$calls) {
        expect([$parent, $slug])->toBe(['yourstoryz', 'yourstoryz']);
        $calls++;
    });

    yourstoryzMenu()->hideEditorLanding();

    expect($calls)->toBe($removed);
})->with([
    'editor' => [false, 1],
    'administrator' => [true, 0],
]);
