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

it('registers the menu', function () {
    Brain\Monkey\Actions\expectAdded('admin_menu')->once();

    yourstoryzMenu()->register();

    $this->addToAssertionCount(1);
});

it('opens the menu and its pages to administrators only', function () {
    $pages = [];
    Brain\Monkey\Functions\when('add_menu_page')->alias(function (string $title, string $label, string $capability, string $slug) use (&$pages) {
        $pages['top'] = [$slug, $capability];
    });
    Brain\Monkey\Functions\when('add_submenu_page')->alias(function (string $parent, string $title, string $label, string $capability, string $slug) use (&$pages) {
        $pages[$title] = [$slug, $capability];
    });

    yourstoryzMenu()->addMenu();

    expect($pages)->toBe([
        'top' => ['yourstoryz', 'manage_options'],
        'Settings' => ['yourstoryz', 'manage_options'],
        'Preview' => [PreviewPage::SLUG, 'manage_options'],
    ]);
});
