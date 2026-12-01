<?php

declare(strict_types=1);

namespace YourStoryz;

use WP_Block_Type;
use WP_Block_Type_Registry;

/**
 * Loads the Dutch, German and French translations bundled in languages/.
 *
 * Language packs from translate.wordpress.org in wp-content/languages/plugins take precedence;
 * WordPress loads those first and only falls back to the bundled files.
 */
final class Translations
{
    public const DOMAIN = 'yourstoryz';

    public function __construct(
        private readonly string $directory = YOURSTORYZ_DIR,
        private readonly string $pluginFile = YOURSTORYZ_FILE,
    ) {}

    public function register(): void
    {
        add_action('init', [$this, 'loadTextDomain'], 1);
        add_action('init', [$this, 'setScriptTranslations'], 20);
    }

    public function loadTextDomain(): void
    {
        load_plugin_textdomain(self::DOMAIN, false, dirname(plugin_basename($this->pluginFile)).'/languages');
    }

    /**
     * Points the editor scripts of the plugin's blocks to the bundled JSON translations.
     * WordPress already sets the text domain from block.json, but only looks in wp-content/languages.
     */
    public function setScriptTranslations(): void
    {
        $blockTypes = array_filter(
            WP_Block_Type_Registry::get_instance()->get_all_registered(),
            fn (WP_Block_Type $blockType): bool => str_starts_with($blockType->name, self::DOMAIN.'/'),
        );

        foreach ($blockTypes as $blockType) {
            foreach ($blockType->editor_script_handles as $handle) {
                wp_set_script_translations($handle, self::DOMAIN, $this->directory.'languages');
            }
        }
    }
}
