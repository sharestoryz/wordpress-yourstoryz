<?php

declare(strict_types=1);

namespace YourStoryz\Admin;

final class Menu
{
    public const SLUG = 'yourstoryz';

    public function __construct(
        private readonly SettingsPage $settingsPage,
        private readonly PreviewPage $previewPage,
    ) {}

    /**
     * The stories have their own top-level menu (see PostType); this one holds the administrator pages.
     */
    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenu']);
    }

    public function addMenu(): void
    {
        add_menu_page(
            'YourStoryz',
            'YourStoryz',
            'manage_options',
            self::SLUG,
            [$this->settingsPage, 'render'],
            'dashicons-video-alt3',
        );

        add_submenu_page(
            self::SLUG,
            __('Settings', 'yourstoryz'),
            __('Settings', 'yourstoryz'),
            'manage_options',
            self::SLUG,
            [$this->settingsPage, 'render'],
        );

        add_submenu_page(
            self::SLUG,
            __('Preview', 'yourstoryz'),
            __('Preview', 'yourstoryz'),
            'manage_options',
            PreviewPage::SLUG,
            [$this->previewPage, 'render'],
        );
    }
}
