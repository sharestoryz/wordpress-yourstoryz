<?php

declare(strict_types=1);

namespace YourStoryz;

use YourStoryz\Admin\Menu;
use YourStoryz\Admin\PreviewPage;
use YourStoryz\Admin\SettingsPage;
use YourStoryz\Api\GatewayProvider;
use YourStoryz\Frontend\Assets;
use YourStoryz\Frontend\BlockCategory;
use YourStoryz\Frontend\BlockTemplates;
use YourStoryz\Frontend\LatestStoriesBlock;
use YourStoryz\Frontend\ReelsBlock;
use YourStoryz\Frontend\SelectedStoryBlock;
use YourStoryz\Frontend\Shortcodes;
use YourStoryz\Frontend\StoryPage;
use YourStoryz\Frontend\TemplateLoader;
use YourStoryz\Frontend\VideoBlock;
use YourStoryz\Import\DeletedStories;
use YourStoryz\Import\ImportRunner;
use YourStoryz\Upgrade\Upgrader;

final class Plugin
{
    public function boot(): void
    {
        add_action('plugins_loaded', [$this, 'register']);
    }

    public function register(): void
    {
        $settings = new Settings;
        $gateways = new GatewayProvider($settings);
        $source = new SourceSettings($gateways);
        $settingsPage = new SettingsPage($settings, $source, $gateways);
        $catalog = new StoryCatalog($gateways, $source);
        $runner = new ImportRunner($settings, $source, $catalog);
        $previewPage = new PreviewPage($source, $catalog, $runner);

        (new Translations)->register();
        (new Upgrader($settings, $source))->register();
        (new PostType)->register();
        (new DeletedStories)->register();
        (new Assets)->register();
        (new TemplateLoader)->register();
        (new BlockCategory)->register();
        (new VideoBlock)->register();
        (new LatestStoriesBlock)->register();
        (new ReelsBlock)->register();
        (new SelectedStoryBlock)->register();
        (new StoryPage)->register();
        (new Shortcodes)->register();
        (new BlockTemplates)->register();
        $settingsPage->register();
        $previewPage->register();
        add_action(ImportRunner::HOOK, [$runner, 'run']);
        (new Menu($settingsPage, $previewPage))->register();
    }
}
