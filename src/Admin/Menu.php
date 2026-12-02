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

    public function register(): void
    {
        // Priority 9: WordPress adds post type submenus at 10 and the first submenu becomes the top-level link.
        // The top level is open to editors; Settings and Preview stay manage_options, so editors land on Stories.
        add_action('admin_menu', [$this, 'addMenu'], 9);
        add_action('admin_menu', [$this, 'hideEditorLanding'], 11);
    }

    /** Without Settings access WordPress adds a bare top-level submenu that opens the Settings page; drop it so editors land on Stories. */
    public function hideEditorLanding(): void
    {
        if (! current_user_can('manage_options')) {
            remove_submenu_page(self::SLUG, self::SLUG);
        }
    }

    public function addMenu(): void
    {
        add_menu_page(
            'YourStoryz',
            'YourStoryz',
            'edit_posts',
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
