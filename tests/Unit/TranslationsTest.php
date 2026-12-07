<?php

use Brain\Monkey\Functions;
use YourStoryz\Translations;

if (! class_exists('WP_Block_Type')) {
    class WP_Block_Type
    {
        /**
         * @param  array<int, string>  $editor_script_handles
         */
        public function __construct(public string $name = '', public array $editor_script_handles = []) {}
    }
}

if (! class_exists('WP_Block_Type_Registry')) {
    final class WP_Block_Type_Registry
    {
        /** @var array<string, WP_Block_Type> */
        public static array $registered = [];

        public static function get_instance(): self
        {
            return new self;
        }

        /**
         * @return array<string, WP_Block_Type>
         */
        public function get_all_registered(): array
        {
            return self::$registered;
        }
    }
}

function yourstoryzTranslations(): Translations
{
    return new Translations('/plugins/yourstoryz/', '/plugins/yourstoryz/YourStoryz.php');
}

beforeEach(function () {
    WP_Block_Type_Registry::$registered = [];
});

it('loads the text domain before anything else on init and the script translations after the blocks', function () {
    $translations = yourstoryzTranslations();

    $translations->register();

    expect(has_action('init', [$translations, 'loadTextDomain']))->toBe(1)
        ->and(has_action('init', [$translations, 'setScriptTranslations']))->toBe(20);
});

it('loads the bundled translations from the languages folder', function () {
    Functions\when('plugin_basename')->justReturn('yourstoryz/YourStoryz.php');
    Functions\expect('load_plugin_textdomain')->once()->with('yourstoryz', false, 'yourstoryz/languages');

    yourstoryzTranslations()->loadTextDomain();
});

it('points only the editor scripts of its own blocks to the bundled JSON translations', function () {
    WP_Block_Type_Registry::$registered = [
        'yourstoryz/latest-stories' => new WP_Block_Type('yourstoryz/latest-stories', ['yourstoryz-latest-stories-editor-script']),
        'yourstoryz/video' => new WP_Block_Type('yourstoryz/video'),
        'core/paragraph' => new WP_Block_Type('core/paragraph', ['wp-block-paragraph-editor']),
    ];
    Functions\expect('wp_set_script_translations')
        ->once()
        ->with('yourstoryz-latest-stories-editor-script', 'yourstoryz', '/plugins/yourstoryz/languages');

    yourstoryzTranslations()->setScriptTranslations();
});
